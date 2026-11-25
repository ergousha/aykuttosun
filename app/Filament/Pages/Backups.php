<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Backups\BackupPolicy;
use App\Filament\NavigationGroup;
use App\Models\User;
use App\Support\Backups\BackupDownloads;
use App\Support\Backups\BackupInfo;
use App\Support\Backups\BackupRun;
use App\Support\Backups\BackupRunner;
use App\Support\Backups\BackupStore;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use RuntimeException;
use UnitEnum;

/**
 * Yönetim › Yedekler (TG-DB-11, İG §8 "Düzenli Yedekleme", plan §6; docs/kararlar.md K-D3-04). Yalnızca Admin:
 * yedek listesi (son 14 gün), "Şimdi yedek al", indirme (imzalı adres) ve silme. Son indirmenin üzerinden 7 günden
 * fazla geçtiyse uyarı gösterilir: sunucu dışı kopya Admin'in indirdiği dosyadır.
 */
class Backups extends Page implements HasTable
{
    use InteractsWithTable;

    /** Panelden başlatılan yedeğin bu istekte ilerleyeceği en uzun süre (saniye; kalanı zamanlayıcı sürdürür). */
    public const int WEB_STEP_SECONDS = 20;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Administration;

    #[\Override]
    protected static ?int $navigationSort = 30;

    #[\Override]
    protected static ?string $navigationLabel = 'Yedekler';

    #[\Override]
    protected static ?string $title = 'Yedekler';

    #[\Override]
    protected static ?string $slug = 'yedekler';

    #[\Override]
    protected string $view = 'filament.pages.yedekler';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isActiveAdmin();
    }

    public function content(Schema $schema): Schema
    {
        $store = app(BackupStore::class);
        $run = app(BackupRunner::class)->current();
        $lastDownload = $store->lastDownloadedAt();

        return $schema->components([
            Callout::make(fn (): string => $lastDownload === null ? 'Yedekler henüz hiç indirilmedi' : 'Son yedek indirmenin üzerinden 7 günden fazla geçti')
                ->description(sprintf(
                    'Sunucu dışındaki tek kopya, buradan kendi bilgisayarınıza indirdiğiniz yedektir. Son yedeği indirip güvenli bir yerde saklayın.%s',
                    $lastDownload === null ? '' : ' Son indirme: '.$this->formatDate($lastDownload).($store->lastDownloadedBy() !== null ? ' ('.$store->lastDownloadedBy().')' : '').'.',
                ))
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('warning')
                ->visible(BackupPolicy::downloadReminderDue($lastDownload, CarbonImmutable::now()))
                ->extraAttributes(['data-test' => 'yedek-indirme-uyarisi']),
            Callout::make('Yedek alınıyor')
                ->description(fn (): string => ($run?->phaseLabel() ?? '').'. Kalanı zamanlayıcı her dakika kendiliğinden sürdürür; "Sürdür" ile hemen ilerletebilirsiniz.')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('info')
                ->visible($run?->isActive() ?? false)
                ->extraAttributes(['data-test' => 'yedek-suruyor']),
            Callout::make('Son yedek alınamadı')
                ->description(fn (): string => (string) $run?->error)
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible($run !== null && $run->phase === BackupRun::PHASE_FAILED)
                ->extraAttributes(['data-test' => 'yedek-hatasi']),
            Text::make(sprintf(
                'Yedek her gece %02d:00\'te kendiliğinden alınır ve son %d gün saklanır. Bir yedek veritabanının tamamını ve medya kütüphanesindeki bütün dosyaları içerir. Geri yükleme adımları: docs/gecis.md "Yedekten geri yükleme".',
                BackupPolicy::SCHEDULED_HOUR,
                BackupPolicy::KEEP_DAYS,
            )),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createBackup')
                ->label('Şimdi yedek al')
                ->icon(Heroicon::OutlinedPlus)
                ->extraAttributes(['data-test' => 'yedek-al'])
                ->authorize(static fn (): bool => static::canAccess())
                ->disabled(fn (): bool => app(BackupRunner::class)->active() !== null)
                ->action(function (): void {
                    try {
                        $run = app(BackupRunner::class)->start(BackupRun::TRIGGER_MANUAL, $this->user());
                    } catch (RuntimeException $exception) {
                        Notification::make()->warning()->title($exception->getMessage())->send();

                        return;
                    }

                    app(AuditLogger::class)->log(AuditAction::Create, summary: ['backup' => $run->name]);
                    $this->advance();
                }),
            Action::make('resumeBackup')
                ->label('Sürdür')
                ->icon(Heroicon::OutlinedPlay)
                ->color('gray')
                ->extraAttributes(['data-test' => 'yedek-surdur'])
                ->authorize(static fn (): bool => static::canAccess())
                ->visible(fn (): bool => app(BackupRunner::class)->active() !== null)
                ->action(function (): void {
                    $this->advance();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->emptyStateIcon(Heroicon::OutlinedArchiveBox)
            ->emptyStateHeading('Henüz yedek yok')
            ->emptyStateDescription('İlk yedek bu gece kendiliğinden alınır; hemen almak için "Şimdi yedek al".')
            ->extraAttributes(['data-test' => 'yedek-listesi'])
            ->columns([
                TextColumn::make('created_at')
                    ->label('Alınma')
                    ->dateTime('d.m.Y H:i')
                    ->wrap()
                    // Dar ekranda boyut ve son indirme de burada; ayrı kolonlar geniş ekranda.
                    ->description(fn (array $record): string => $record['trigger'].' · '.$record['size'].' · '.($record['downloaded'] === null ? 'İndirilmedi' : 'İndirildi: '.$record['downloaded']))
                    ->extraAttributes(['data-test' => 'yedek-satiri']),
                TextColumn::make('size')->label('Boyut')->visibleFrom('lg'),
                TextColumn::make('contents')->label('İçerik')->wrap()->visibleFrom('md'),
                TextColumn::make('downloaded')
                    ->label('Son indirme')
                    ->placeholder('İndirilmedi')
                    ->visibleFrom('md')
                    ->extraAttributes(['data-test' => 'yedek-son-indirme']),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('İndir')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->iconButton()
                    ->labeledFrom('md')
                    ->url(fn (array $record): string => (string) $record['download_url'])
                    ->extraAttributes(['data-test' => 'yedek-indir', 'download' => '']),
                Action::make('delete')
                    ->label('Sil')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->labeledFrom('md')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Yedek silinsin mi?')
                    ->modalDescription('Dosya sunucudan kalıcı olarak silinir. Bilgisayarınıza indirdiğiniz kopyalar etkilenmez.')
                    ->modalSubmitActionLabel('Sil')
                    ->authorize(static fn (): bool => static::canAccess())
                    ->action(function (array $record): void {
                        app(BackupStore::class)->delete((string) $record['key']);
                        app(AuditLogger::class)->log(AuditAction::Delete, summary: ['backup' => (string) $record['key']]);
                        Notification::make()->success()->title('Yedek silindi')->send();
                    }),
            ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $rows = [];

        foreach (app(BackupStore::class)->all() as $backup) {
            $rows[$backup->name] = [
                'key' => $backup->name,
                'created_at' => $backup->createdAt,
                'trigger' => $backup->triggerLabel().($backup->createdBy !== null ? ' · '.$backup->createdBy : ''),
                'size' => Number::fileSize($backup->size, precision: 1),
                'contents' => $this->contents($backup),
                'downloaded' => $backup->downloadedAt === null ? null : $this->formatDate($backup->downloadedAt).($backup->downloadedBy !== null ? ' · '.$backup->downloadedBy : ''),
                'download_url' => BackupDownloads::url($backup),
            ];
        }

        return $rows;
    }

    private function contents(BackupInfo $backup): string
    {
        return sprintf(
            'Veritabanı: %d tablo, %s satır (%s) · Medya: %s dosya (%s)',
            count($backup->tables),
            Number::format($backup->rowCount(), locale: 'tr'),
            Number::fileSize($backup->databaseBytes, precision: 1),
            Number::format($backup->mediaCount, locale: 'tr'),
            Number::fileSize($backup->mediaBytes, precision: 1),
        );
    }

    private function advance(): void
    {
        ignore_user_abort(true);

        $run = app(BackupRunner::class)->step(microtime(true) + self::WEB_STEP_SECONDS);

        match (true) {
            $run === null => null,
            $run->phase === BackupRun::PHASE_DONE => Notification::make()->success()->title('Yedek alındı')->send(),
            $run->phase === BackupRun::PHASE_FAILED => Notification::make()->danger()->title('Yedek alınamadı')->body($run->error)->persistent()->send(),
            default => Notification::make()->info()->title('Yedek alınıyor')->body($run->phaseLabel().'. Kalanı zamanlayıcı her dakika sürdürür.')->send(),
        };

        $this->resetTable();
    }

    private function formatDate(CarbonImmutable $at): string
    {
        $timezone = config('app.display_timezone');

        return $at->setTimezone(is_string($timezone) ? $timezone : 'Europe/Istanbul')->format('d.m.Y H:i');
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
