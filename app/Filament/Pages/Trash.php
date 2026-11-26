<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Operations\OperationSettings;
use App\Domain\Settings\Settings;
use App\Exceptions\TrashActionFailed;
use App\Filament\NavigationGroup;
use App\Models\User;
use App\Support\Trash\TrashBin;
use App\Support\Trash\TrashItem;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Yönetim › Çöp Kutusu (İG §3 "Çöp Kutusu Koruması", TG-DB-10, plan §6; docs/kararlar.md K-D3-03): bütün içerik
 * türlerinin ve medyanın silinen kayıtları tek listede. Geri yükleme Editör ve Admin'e, kalıcı silme yalnızca Admin'e
 * açıktır (kaydın policy'si; ContentPolicy). Kayıtlar ayardaki gün sayısı dolunca kendiliğinden kalıcı silinir;
 * Admin süreyi buradan değiştirir.
 */
class Trash extends Page implements HasTable
{
    use InteractsWithTable;

    public const int PER_PAGE = 25;

    /** @var array<string, Model|null> istek boyunca bulunan kayıtlar (satır işlemlerinin görünürlüğü) */
    private array $resolved = [];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Administration;

    #[\Override]
    protected static ?int $navigationSort = 40;

    #[\Override]
    protected static ?string $navigationLabel = 'Çöp Kutusu';

    #[\Override]
    protected static ?string $title = 'Çöp Kutusu';

    #[\Override]
    protected static ?string $slug = 'cop-kutusu';

    #[\Override]
    protected string $view = 'filament.pages.cop-kutusu';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canManageContent();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = app(TrashBin::class)->count();

        return $count > 0 ? (string) $count : null;
    }

    public function content(Schema $schema): Schema
    {
        $days = app(TrashBin::class)->retentionDays();

        return $schema->components([
            Text::make(sprintf('Silinen içerikler burada %d gün tutulur, sonra kendiliğinden kalıcı olarak silinir. Süre dolmadan geri yükleyebilirsiniz.', $days))
                ->extraAttributes(['data-test' => 'cop-kutusu-suresi']),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('retention')
                ->label('Saklama süresi')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->authorize(fn (): bool => $this->user()->isActiveAdmin())
                ->visible(fn (): bool => $this->user()->isActiveAdmin())
                ->fillForm(fn (): array => ['days' => app(TrashBin::class)->retentionDays()])
                ->schema([
                    TextInput::make('days')
                        ->label('Kalıcı silinmeden önce beklenecek gün')
                        ->integer()
                        ->required()
                        ->minValue(OperationSettings::MIN_TRASH_RETENTION_DAYS)
                        ->maxValue(OperationSettings::MAX_TRASH_RETENTION_DAYS)
                        ->suffix('gün')
                        ->extraInputAttributes(['data-test' => 'cop-kutusu-gun']),
                ])
                ->modalSubmitActionLabel('Kaydet')
                ->action(function (array $data): void {
                    abort_unless($this->user()->isActiveAdmin(), 403);

                    $days = OperationSettings::clampRetentionDays($data['days'] ?? null);
                    app(Settings::class)->set(OperationSettings::TRASH_RETENTION_DAYS, $days);
                    app(AuditLogger::class)->log(AuditAction::Update, summary: ['settings' => [OperationSettings::TRASH_RETENTION_DAYS]]);

                    Notification::make()->success()->title(sprintf('Saklama süresi %d gün olarak kaydedildi', $days))->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, array $filters, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->records($search, $filters, (int) $page, (int) $recordsPerPage))
            ->searchable()
            ->searchPlaceholder('Adla ara')
            ->paginated([self::PER_PAGE, 50, 100])
            ->defaultPaginationPageOption(self::PER_PAGE)
            ->emptyStateIcon(Heroicon::OutlinedTrash)
            ->emptyStateHeading('Çöp kutusu boş')
            ->emptyStateDescription('Silinen içerik ve medya burada görünür.')
            ->extraAttributes(['data-test' => 'cop-kutusu'])
            ->columns([
                // Dar ekranda (telefon) tür ve tarihler adın altında; ayrı kolonlar md'den itibaren.
                TextColumn::make('type_label')->label('Tür')->badge()->color('gray')->visibleFrom('md'),
                TextColumn::make('title')->label('Ad')->wrap()
                    ->description(fn (array $record): string => $record['type_label'].' · '.$record['deleted_at']->setTimezone($this->timezone())->format('d.m.Y H:i'))
                    ->extraAttributes(['data-test' => 'cop-kutusu-kaydi']),
                TextColumn::make('deleted_at')->label('Silinme')->dateTime('d.m.Y H:i')->visibleFrom('md'),
                TextColumn::make('purge_at')->label('Kalıcı silinecek')->date('d.m.Y')->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tür')
                    ->options(fn (): array => app(TrashBin::class)->typeOptions()),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Aç')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->labeledFrom('md')
                    ->color('gray')
                    ->url(fn (array $record): ?string => $this->editUrl((string) $record['key']))
                    ->visible(fn (array $record): bool => $this->editUrl((string) $record['key']) !== null),
                Action::make('restore')
                    ->label('Geri yükle')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->iconButton()
                    ->labeledFrom('md')
                    ->color('warning')
                    ->extraAttributes(['data-test' => 'cop-kutusu-geri-yukle'])
                    ->visible(fn (array $record): bool => $this->can('restore', (string) $record['key']))
                    ->action(function (array $record): void {
                        $this->restoreKeys([(string) $record['key']]);
                    }),
                Action::make('forceDelete')
                    ->label('Kalıcı sil')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->labeledFrom('md')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => '"'.$record['title'].'" kalıcı olarak silinsin mi?')
                    ->modalDescription('Bu işlem geri alınamaz. Bağlı medya bağlantıları da kaldırılır.')
                    ->modalSubmitActionLabel('Kalıcı sil')
                    ->extraAttributes(['data-test' => 'cop-kutusu-kalici-sil'])
                    ->authorize(fn (array $record): bool => $this->can('forceDelete', (string) $record['key']))
                    ->visible(fn (array $record): bool => $this->can('forceDelete', (string) $record['key']))
                    ->action(function (array $record): void {
                        $this->forceDeleteKeys([(string) $record['key']]);
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('restoreSelected')
                    ->label('Seçilenleri geri yükle')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('warning')
                    ->action(function (Collection $records): void {
                        $this->restoreKeys(array_values($records->map(static fn (array $record): string => (string) $record['key'])->all()));
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('forceDeleteSelected')
                    ->label('Seçilenleri kalıcı sil')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Seçilen kayıtlar kalıcı olarak silinir. Bu işlem geri alınamaz.')
                    ->authorize(fn (): bool => $this->user()->isActiveAdmin())
                    ->visible(fn (): bool => $this->user()->isActiveAdmin())
                    ->action(function (Collection $records): void {
                        $this->forceDeleteKeys(array_values($records->map(static fn (array $record): string => (string) $record['key'])->all()));
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<string, array{key: string, type_label: string, title: string, deleted_at: CarbonImmutable, purge_at: CarbonImmutable}>
     */
    private function records(?string $search, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $type = $filters['type']['value'] ?? null;
        $items = app(TrashBin::class)->items(is_string($type) ? $type : null, $search);
        $perPage = max(1, $perPage);
        $page = max(1, $page);

        $rows = $items->forPage($page, $perPage)->mapWithKeys(static fn (TrashItem $item): array => [$item->key() => [
            'key' => $item->key(),
            'type_label' => $item->type->label,
            'title' => $item->title,
            'deleted_at' => $item->deletedAt,
            'purge_at' => $item->purgeAt,
        ]]);

        return new LengthAwarePaginator($rows, $items->count(), $perPage, $page);
    }

    /**
     * @param  list<string>  $keys
     */
    private function restoreKeys(array $keys): void
    {
        $this->apply($keys, static fn (TrashBin $bin, User $user, Model $record) => $bin->restore($user, $record), 'geri yüklendi');
    }

    /**
     * @param  list<string>  $keys
     */
    private function forceDeleteKeys(array $keys): void
    {
        abort_unless($this->user()->isActiveAdmin(), 403);

        $this->apply($keys, static fn (TrashBin $bin, User $user, Model $record) => $bin->forceDelete($user, $record), 'kalıcı olarak silindi');
    }

    /**
     * @param  list<string>  $keys
     * @param  callable(TrashBin, User, Model): void  $operation
     */
    private function apply(array $keys, callable $operation, string $verb): void
    {
        $bin = app(TrashBin::class);
        $user = $this->user();
        $done = 0;
        $errors = [];

        foreach ($keys as $key) {
            $record = $bin->find($key);

            if ($record === null) {
                continue;
            }

            try {
                $operation($bin, $user, $record);
                $done++;
            } catch (TrashActionFailed $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        if ($done > 0) {
            Notification::make()->success()->title(sprintf('%d kayıt %s', $done, $verb))->send();
        }

        if ($errors !== []) {
            Notification::make()->danger()->title('Bazı kayıtlar işlenemedi')->body(implode(' ', array_unique($errors)))->persistent()->send();
        }

        $this->resolved = [];
        $this->resetTable();
    }

    private function resolve(string $key): ?Model
    {
        if (! array_key_exists($key, $this->resolved)) {
            $this->resolved[$key] = app(TrashBin::class)->find($key);
        }

        return $this->resolved[$key];
    }

    private function can(string $ability, string $key): bool
    {
        $record = $this->resolve($key);

        return $record instanceof Model && $this->user()->can($ability, $record);
    }

    private function editUrl(string $key): ?string
    {
        $record = $this->resolve($key);

        if (! $record instanceof Model) {
            return null;
        }

        $resource = Filament::getModelResource($record);

        if ($resource === null || ! $resource::hasPage('edit') || ! $this->user()->can('update', $record)) {
            return null;
        }

        return $resource::getUrl('edit', ['record' => $record]);
    }

    private function timezone(): string
    {
        $timezone = config('app.display_timezone');

        return is_string($timezone) ? $timezone : 'Europe/Istanbul';
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
