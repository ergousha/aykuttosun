<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\WorkQueue\WorkQueueIssue;
use App\Domain\WorkQueue\WorkQueueIssueState;
use App\Domain\WorkQueue\WorkQueueLabel;
use App\Domain\WorkQueue\WorkQueueSnapshot;
use App\Filament\NavigationGroup;
use App\Models\User;
use App\Support\WorkQueue\GitHubWorkQueueClient;
use App\Support\WorkQueue\WorkQueueMarkdown;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use UnitEnum;

/**
 * Yönetim › İş Kuyruğu: GitHub deposundaki issue kayıtlarının salt okunur listesi ve özet detayı.
 * Yönetici ve Editör erişir (Çöp Kutusu ve İstatistikler ile aynı yetki modeli).
 */
class WorkQueue extends Page implements HasTable
{
    use InteractsWithTable;

    public const int PER_PAGE = 15;

    public string $activeTab = WorkQueueIssueState::Open->value;

    private ?WorkQueueSnapshot $cachedSnapshot = null;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Administration;

    #[\Override]
    protected static ?int $navigationSort = 60;

    #[\Override]
    protected static ?string $navigationLabel = 'İş Kuyruğu';

    #[\Override]
    protected static ?string $title = 'İş Kuyruğu';

    #[\Override]
    protected static ?string $slug = 'is-kuyrugu';

    #[\Override]
    protected string $view = 'filament.pages.is-kuyrugu';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canManageContent();
    }

    public function updatedActiveTab(): void
    {
        $this->resetPage();
        $this->resetTable();
    }

    public function content(Schema $schema): Schema
    {
        $snapshot = $this->snapshot();
        $stats = $snapshot->stats();
        $client = app(GitHubWorkQueueClient::class);
        $repository = $client->repository() ?? '—';
        $cacheMinutes = max(1, (int) round($client->cacheTtlSeconds() / 60));

        $summaryLine = $snapshot->fetchedAt instanceof CarbonImmutable
            ? sprintf(
                'Kaynak: %s · Son güncelleme: %s (%d dk önbellekli)',
                $repository,
                $this->formatDate($snapshot->fetchedAt),
                $cacheMinutes,
            )
            : sprintf('Kaynak: %s · Veriler GitHub API üzerinden önbellekli olarak getirilir.', $repository);

        return $schema->components([
            Callout::make($snapshot->stale ? 'Önbellekteki veriler gösteriliyor' : 'GitHub verisi alınamadı')
                ->description((string) $snapshot->warning)
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($snapshot->stale ? 'warning' : 'danger')
                ->visible($snapshot->warning !== null)
                ->extraAttributes(['data-test' => 'is-kuyrugu-uyari']),
            Text::make($summaryLine)
                ->extraAttributes(['data-test' => 'is-kuyrugu-ozet']),
            Tabs::make('Durum')
                ->key('workQueueTabs')
                ->livewireProperty('activeTab')
                ->tabPanels(false)
                ->contained(false)
                ->tabs([
                    WorkQueueIssueState::Open->value => Tab::make('Açık')
                        ->badge($stats->openCount)
                        ->badgeColor('warning'),
                    WorkQueueIssueState::Closed->value => Tab::make('Kapalı')
                        ->badge($stats->closedCount)
                        ->badgeColor('success'),
                    WorkQueueIssueState::All->value => Tab::make('Tümü')
                        ->badge($stats->totalCount())
                        ->badgeColor('gray'),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Yenile')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->extraAttributes(['data-test' => 'is-kuyrugu-yenile'])
                ->action(function (): void {
                    $client = app(GitHubWorkQueueClient::class);
                    $remaining = $client->refreshCooldownRemaining();

                    if ($remaining > 0) {
                        Notification::make()
                            ->warning()
                            ->title(sprintf('Yenileme için %d saniye bekleyin', $remaining))
                            ->body('GitHub saatlik istek sınırını korumak için sık yenileme sınırlandırılmıştır.')
                            ->send();

                        return;
                    }

                    $snapshot = $client->refresh();
                    $this->cachedSnapshot = $snapshot;
                    $this->resetPage();
                    $this->resetTable();

                    if ($snapshot->warning !== null) {
                        Notification::make()
                            ->warning()
                            ->title('Güncel veri alınamadı')
                            ->body($snapshot->warning)
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('İş kuyruğu güncellendi')
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, array $filters, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->records($search, $filters, (int) $page, (int) $recordsPerPage))
            ->recordAction('view')
            ->searchable()
            ->searchPlaceholder('Başlık, #no veya etiketle ara')
            ->paginated([self::PER_PAGE, 25, 50])
            ->defaultPaginationPageOption(self::PER_PAGE)
            ->emptyStateIcon(Heroicon::OutlinedQueueList)
            ->emptyStateHeading('İş kaydı bulunamadı')
            ->emptyStateDescription('Seçili sekme ve filtrelere uyan GitHub issue kaydı yok.')
            ->extraAttributes(['data-test' => 'is-kuyrugu-tablo'])
            ->columns([
                TextColumn::make('title')
                    ->label('Başlık')
                    ->wrap()
                    ->formatStateUsing(static fn (string $state, array $record): string => sprintf('#%d · %s', (int) $record['number'], $state))
                    ->description(fn (array $record): string => $this->rowDescription($record))
                    ->extraAttributes(['data-test' => 'is-kuyrugu-satir']),
                ViewColumn::make('labels')
                    ->label('Etiketler')
                    ->view('filament.pages.partials.is-kuyrugu-etiketler'),
                TextColumn::make('created_at')
                    ->label('Açılma')
                    ->dateTime('d.m.Y H:i')
                    ->visibleFrom('md'),
                TextColumn::make('closed_at')
                    ->label('Kapanma')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->visibleFrom('lg'),
                TextColumn::make('duration')
                    ->label('Kapanma süresi')
                    ->placeholder('—')
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('label')
                    ->label('Etiket')
                    ->options(fn (): array => $this->snapshot()->labelOptions()),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Detay')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->labeledFrom('md')
                    ->color('gray')
                    ->extraAttributes(['data-test' => 'is-kuyrugu-detay-ac'])
                    ->modalHeading(static fn (array $record): string => sprintf('#%d · %s', (int) $record['number'], (string) $record['title']))
                    ->modalWidth(Width::ThreeExtraLarge)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Kapat')
                    ->modalContent(fn (array $record): View => view('filament.pages.partials.is-kuyrugu-detay', [
                        'record' => $record,
                        'createdFormatted' => $this->formatDate($record['created_at']),
                        'closedFormatted' => $record['closed_at'] instanceof CarbonImmutable ? $this->formatDate($record['closed_at']) : null,
                        'bodyHtml' => app(WorkQueueMarkdown::class)->toSafeHtml((string) $record['body']),
                    ])),
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{
     *     key: string,
     *     number: int,
     *     title: string,
     *     state: string,
     *     state_label: string,
     *     created_at: CarbonImmutable,
     *     closed_at: CarbonImmutable|null,
     *     duration: string|null,
     *     body: string,
     *     html_url: string,
     *     author: string,
     *     labels: list<array{name: string, label: string, bg: string, text: string, border: string}>
     * }>
     */
    private function records(?string $search, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $state = WorkQueueIssueState::fromFilter($this->activeTab);
        $rawLabel = $filters['label']['value'] ?? null;
        $label = is_string($rawLabel) && trim($rawLabel) !== '' ? trim($rawLabel) : null;

        $filtered = $this->snapshot()->filter($state, $label, $search);
        $perPage = max(1, $perPage);
        $page = max(1, $page);
        $total = count($filtered);
        $slice = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $rows = [];
        foreach ($slice as $issue) {
            $rows[$issue->number] = $this->serializeRow($issue);
        }

        return new LengthAwarePaginator($rows, $total, $perPage, $page);
    }

    /**
     * @return array{
     *     key: string,
     *     number: int,
     *     title: string,
     *     state: string,
     *     state_label: string,
     *     created_at: CarbonImmutable,
     *     closed_at: CarbonImmutable|null,
     *     duration: string|null,
     *     body: string,
     *     html_url: string,
     *     author: string,
     *     labels: list<array{name: string, label: string, bg: string, text: string, border: string}>
     * }
     */
    private function serializeRow(WorkQueueIssue $issue): array
    {
        return [
            'key' => (string) $issue->number,
            'number' => $issue->number,
            'title' => $issue->title,
            'state' => $issue->state->value,
            'state_label' => $issue->state->label(),
            'created_at' => $issue->createdAt,
            'closed_at' => $issue->closedAt,
            'duration' => $issue->formattedDuration(),
            'body' => $issue->body,
            'html_url' => $issue->htmlUrl,
            'author' => $issue->author,
            'labels' => array_map(
                static fn (WorkQueueLabel $label): array => [
                    'name' => $label->name,
                    'label' => $label->translatedName(),
                    'bg' => $label->backgroundHex(),
                    'text' => $label->textHex(),
                    'border' => $label->borderColorCss(),
                ],
                $issue->labels,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function rowDescription(array $record): string
    {
        $parts = [(string) $record['state_label']];

        if ($record['created_at'] instanceof CarbonImmutable) {
            $parts[] = 'Açılma: '.$this->formatDate($record['created_at']);
        }

        if (is_string($record['duration']) && $record['duration'] !== '') {
            $parts[] = 'Kapanma süresi: '.$record['duration'];
        }

        return implode(' · ', $parts);
    }

    private function snapshot(): WorkQueueSnapshot
    {
        return $this->cachedSnapshot ??= app(GitHubWorkQueueClient::class)->snapshot();
    }

    private function formatDate(CarbonImmutable $at): string
    {
        $timezone = config('app.display_timezone');

        return $at->setTimezone(is_string($timezone) ? $timezone : 'Europe/Istanbul')->format('d.m.Y H:i');
    }
}
