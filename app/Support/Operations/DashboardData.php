<?php

declare(strict_types=1);

namespace App\Support\Operations;

use App\Domain\Backups\BackupPolicy;
use App\Domain\Content\ContentType;
use App\Domain\Events\EventMedium;
use App\Domain\Events\ParticipantRetention;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Domain\Statistics\StatsPeriod;
use App\Domain\WhatsApp\TemplateType;
use App\Models\Concerns\HasPublication;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Participant;
use App\Models\ScheduledTaskRun;
use App\Support\Backups\BackupRun;
use App\Support\Backups\BackupRunner;
use App\Support\Backups\BackupStore;
use App\Support\Content\ContentModels;
use App\Support\Statistics\ContentStatsReport;
use App\Support\Trash\TrashBin;
use App\Support\WhatsApp\EventMessaging;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Özet ekranının sayıları ve listeleri (TG-APP-05, İG §3 "Özet Kontrol Ekranı"; docs/kararlar.md K-D3-06). Her değer
 * CACHE_TTL saniye önbellektedir (B1'in OverviewStats'ıyla aynı süre); bileşenler yalnızca bu sınıfı okur.
 * Dönen değerler düz dizilerdir (önbelleğe model nesnesi konmaz).
 */
final readonly class DashboardData
{
    public const int CACHE_TTL = 60;

    /** Özette sayısı gösterilen türler, İG §3'teki sırayla (risale, makale, deneme, şiir, söz, sohbet serisi). */
    public const array COUNTED_TYPES = ['eser', 'makale', 'deneme', 'siir', 'soz', 'sohbet'];

    public function __construct(
        private CacheRepository $cache,
        private ContentModels $models,
        private ContentStatsReport $stats,
        private TrashBin $trash,
        private BackupStore $backups,
        private BackupRunner $runner,
        private ScheduledTaskRuns $taskRuns,
        private Settings $settings,
    ) {}

    /**
     * Tür başına yayında / zamanlanmış / taslak / arşiv sayısı (çöp kutusu hariç; "yayında" tarihi gelmiş olanlardır).
     *
     * @return array<string, array{label: string, published: int, scheduled: int, draft: int, archived: int}>
     */
    public function contentCounts(): array
    {
        return $this->remember('content-counts', function (): array {
            $counts = [];
            $now = Carbon::now();

            foreach (self::COUNTED_TYPES as $value) {
                $type = ContentType::from($value);
                $class = $this->models->classFor($type);

                if ($class === null || ! in_array(HasPublication::class, class_uses_recursive($class), true)) {
                    continue;
                }

                $visible = array_map(static fn (ContentStatus $status): string => $status->value, [ContentStatus::Published, ContentStatus::Scheduled]);
                $row = $class::query()->toBase()->selectRaw(
                    'SUM(CASE WHEN status IN (?, ?) AND published_at IS NOT NULL AND published_at <= ? THEN 1 ELSE 0 END) AS published, '
                    .'SUM(CASE WHEN status IN (?, ?) AND (published_at IS NULL OR published_at > ?) THEN 1 ELSE 0 END) AS scheduled, '
                    .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS draft, '
                    .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS archived',
                    [...$visible, $now, ...$visible, $now, ContentStatus::Draft->value, ContentStatus::Archived->value],
                )->first();

                $counts[$value] = [
                    'label' => $type->pluralLabel(),
                    'published' => (int) ($row->published ?? 0),
                    'scheduled' => (int) ($row->scheduled ?? 0),
                    'draft' => (int) ($row->draft ?? 0),
                    'archived' => (int) ($row->archived ?? 0),
                ];
            }

            return $counts;
        });
    }

    /**
     * Yayın anı gelecekte olan (zamanlanmış) içerikler, en yakın önce.
     *
     * @return list<array{key: string, type: string, type_label: string, id: int, title: string, published_at: string}>
     */
    public function scheduledItems(int $limit = 10): array
    {
        return $this->remember('scheduled-items', function () use ($limit): array {
            $items = [];
            $now = Carbon::now();

            foreach (ContentType::cases() as $type) {
                $class = $this->models->classFor($type);

                if ($class === null || ! in_array(HasPublication::class, class_uses_recursive($class), true)) {
                    continue;
                }

                $records = $class::query()
                    ->whereIn('status', [ContentStatus::Published->value, ContentStatus::Scheduled->value])
                    ->where('published_at', '>', $now)
                    ->orderBy('published_at')
                    ->limit($limit)
                    ->get([...RecordLabels::columns($type), 'published_at']);

                foreach ($records as $record) {
                    $publishedAt = $record->getAttribute('published_at');
                    $id = $this->id($record);
                    $items[] = [
                        'key' => $type->value.':'.$id,
                        'type' => $type->value,
                        'type_label' => $type->label(),
                        'id' => $id,
                        'title' => RecordLabels::title($record),
                        'published_at' => $publishedAt instanceof \DateTimeInterface ? CarbonImmutable::instance($publishedAt)->toIso8601String() : '',
                    ];
                }
            }

            usort($items, static fn (array $a, array $b): int => strcmp($a['published_at'], $b['published_at']));

            return array_slice($items, 0, $limit);
        });
    }

    /**
     * Yaklaşan etkinlikler: onaylı, bekleyen başvuru ve kontenjan; Zoom etkinliğinde onaylılara giden Zoom bağlantısı
     * mesajlarının durumu (İG §3 "yaklaşan Zoom dersinin WhatsApp bağlantı gönderim durumu"; K-D2-09, K-DE-04).
     *
     * @return list<array{key: string, id: int, title: string, starts_at: string, status: string, cancelled: bool, approved: int, pending: int, capacity: int|null, registration_required: bool, whatsapp: array{delivered: int, failed: int, in_progress: int, not_sent: int}|null}>
     */
    public function upcomingEvents(int $limit = 5): array
    {
        return $this->remember('upcoming-events', static function () use ($limit): array {
            $messaging = app(EventMessaging::class);
            $events = Event::query()
                ->upcoming()
                ->ordered()
                ->withApprovedCount()
                ->withCount(['registrations as pending_registrations_count' => static function (Builder $registrations): void {
                    $registrations->where('status', RegistrationStatus::Pending->value);
                }])
                ->limit($limit)
                ->get(['id', 'title', 'slug', 'status', 'published_at', 'starts_at', 'ends_at', 'medium', 'capacity', 'registration_required', 'cancelled_at']);

            $zoomEventIds = array_values(array_map(
                static fn (Event $event): int => $event->id,
                array_filter($events->all(), static fn (Event $event): bool => $event->medium === EventMedium::Zoom && $event->cancelled_at === null),
            ));
            $summaries = $messaging->summaries($zoomEventIds, TemplateType::ZoomLink);
            $rows = [];

            foreach ($events as $event) {
                $summary = $summaries[$event->id] ?? null;
                $whatsapp = $summary === null ? null : [
                    'delivered' => $summary->delivered(),
                    'failed' => $summary->failed(),
                    'in_progress' => $summary->inProgress(),
                    'not_sent' => $summary->notSent(),
                ];

                $rows[] = [
                    'key' => 'etkinlik:'.$event->id,
                    'id' => $event->id,
                    'title' => $event->title,
                    'starts_at' => $event->starts_at->toIso8601String(),
                    'status' => $event->effectiveStatus()->getLabel(),
                    'cancelled' => $event->cancelled_at !== null,
                    'approved' => (int) $event->getAttribute('approved_registrations_count'),
                    'pending' => (int) $event->getAttribute('pending_registrations_count'),
                    'capacity' => $event->capacity,
                    'registration_required' => (bool) $event->registration_required,
                    'whatsapp' => $whatsapp,
                ];
            }

            return $rows;
        });
    }

    /**
     * Onay bekleyen başvuru sayısı (geçmiş ve silinmiş etkinlikler hariç).
     */
    public function pendingRegistrations(): int
    {
        return $this->remember('pending-registrations', static fn (): int => EventRegistration::query()
            ->where('status', RegistrationStatus::Pending->value)
            ->whereHas('event', static function (Builder $events): void {
                $events->upcoming();
            })
            ->count());
    }

    /**
     * Son 7 günün en çok okunan içerikleri.
     *
     * @return list<array{key: string, title: string, type_label: string, views: int, listens: int}>
     */
    public function topContent(int $limit = 5): array
    {
        return $this->remember('top-content', function () use ($limit): array {
            $rows = [];

            foreach ($this->stats->top(StatsPeriod::Last7Days, ContentType::cases(), 'views', $limit) as $row) {
                $rows[] = [
                    'key' => $row->key(),
                    'title' => $row->title,
                    'type_label' => $row->type->label(),
                    'views' => $row->views,
                    'listens' => $row->listens,
                ];
            }

            return $rows;
        });
    }

    /**
     * Yönetici bakım durumu: son yedek, indirme uyarısı, çöp kutusu, anonimleştirme.
     *
     * @return array{backup: array{name: string|null, at: string|null, size: int, failed: string|null, running: string|null}, download: array{at: string|null, due: bool}, trash: int, anonymization: array{last_run: string|null, failed: string|null, due: int}}
     */
    public function operations(): array
    {
        return $this->remember('operations', function (): array {
            $latest = $this->backups->latest();
            $run = $this->runner->current();
            $lastDownload = $this->backups->lastDownloadedAt();
            $anonymization = $this->taskRuns->findMatching('anonim', 'anonymi');
            $months = ParticipantRetention::months($this->settings->get(ParticipantRetention::SETTING));

            return [
                'backup' => [
                    'name' => $latest?->name,
                    'at' => $latest?->createdAt->toIso8601String(),
                    'size' => $latest->size ?? 0,
                    'failed' => $run instanceof BackupRun && $run->phase === BackupRun::PHASE_FAILED ? (string) $run->error : null,
                    'running' => $run instanceof BackupRun && $run->isActive() ? $run->phaseLabel() : null,
                ],
                'download' => [
                    'at' => $lastDownload?->toIso8601String(),
                    'due' => BackupPolicy::downloadReminderDue($lastDownload, CarbonImmutable::now()),
                ],
                'trash' => $this->trash->count(),
                'anonymization' => [
                    'last_run' => $anonymization?->last_succeeded_at?->toIso8601String(),
                    'failed' => $anonymization instanceof ScheduledTaskRun && $anonymization->last_failed_at !== null
                        && ($anonymization->last_succeeded_at === null || $anonymization->last_failed_at->greaterThan($anonymization->last_succeeded_at))
                        ? (string) $anonymization->last_error : null,
                    'due' => Participant::query()->dueForAnonymization(ParticipantRetention::cutoff(CarbonImmutable::now(), $months))->count(),
                ],
            ];
        });
    }

    /**
     * Önbellekteki özet değerlerini siler (testler ve "Yenile").
     */
    public function forget(): void
    {
        foreach (['content-counts', 'scheduled-items', 'upcoming-events', 'pending-registrations', 'top-content', 'operations'] as $key) {
            $this->cache->forget('dashboard:d3:'.$key);
        }
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $value
     * @return TValue
     */
    private function remember(string $key, Closure $value): mixed
    {
        return $this->cache->remember('dashboard:d3:'.$key, self::CACHE_TTL, $value);
    }

    private function id(Model $record): int
    {
        $key = $record->getKey();

        return is_numeric($key) ? (int) $key : 0;
    }
}
