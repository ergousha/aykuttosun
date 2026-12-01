<?php

declare(strict_types=1);

namespace App\Support\Statistics;

use App\Domain\Content\ContentType;
use App\Domain\Statistics\StatsPeriod;
use App\Support\Content\ContentModels;
use App\Support\Operations\RecordLabels;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * İstatistik ekranı ve özetin sorguları (TG-APP-25, İG §8 "Sade İstatistik"): dönemin en çok okunan / dinlenen
 * içerikleri, günlük seri ve toplamlar. Yalnızca content_stats_daily'nin günlük toplamlarını okur; adlar tür başına
 * tek sorguyla (RecordLabels kolonları) yüklenir. Kalıcı silinen içeriğin satırları "Silinmiş içerik" olarak kalır.
 */
final readonly class ContentStatsReport
{
    /** Ekrandaki gruplar: anahtar → [başlık, türler, ölçü]. */
    public const array GROUPS = [
        'yazilar' => ['En çok okunan yazılar', ['makale', 'deneme'], 'views'],
        'siirler' => ['En çok okunan şiirler', ['siir'], 'views'],
        'risaleler' => ['En çok okunan risaleler', ['eser'], 'views'],
        'dinlenenler' => ['En çok dinlenenler', ['makale', 'deneme', 'siir', 'soz', 'eser', 'sayfa'], 'listens'],
        'begenilen_sozler' => ['En çok beğenilen sözler', ['soz'], 'likes'],
        'diger' => ['Diğer sayfalar', ['sohbet', 'sayfa', 'etkinlik'], 'views'],
    ];

    public function __construct(
        private ConnectionInterface $db,
        private ContentModels $models,
    ) {}

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(ContentStatsRecorder::timezone())->startOfDay();
    }

    /**
     * @param  list<ContentType>  $types
     * @param  'views'|'listens'|'likes'  $metric
     * @return list<StatsRow>
     */
    public function top(StatsPeriod $period, array $types, string $metric = 'views', int $limit = 10): array
    {
        if ($types === []) {
            return [];
        }

        $rows = $this->periodQuery($period)
            ->whereIn('content_type', array_map(static fn (ContentType $type): string => $type->value, $types))
            ->groupBy('content_type', 'content_id')
            ->havingRaw('SUM('.$metric.') > 0')
            ->orderByRaw('SUM('.$metric.') DESC')
            ->orderBy('content_type')
            ->orderBy('content_id')
            ->limit($limit)
            ->get([
                'content_type',
                'content_id',
                $this->db->raw('SUM(views) AS views'),
                $this->db->raw('SUM(listens) AS listens'),
                $this->db->raw('SUM(likes) AS likes'),
            ]);

        $ids = [];

        foreach ($rows as $row) {
            $ids[(string) $row->content_type][] = (int) $row->content_id;
        }

        $records = $this->loadRecords($ids);
        $result = [];

        foreach ($rows as $row) {
            $type = ContentType::tryFrom((string) $row->content_type);

            if ($type === null) {
                continue;
            }

            $record = $records[$type->value][(int) $row->content_id] ?? null;
            $trashed = $record !== null && in_array(SoftDeletes::class, class_uses_recursive($record), true)
                && $record->getAttribute('deleted_at') !== null;

            $result[] = new StatsRow(
                type: $type,
                id: (int) $row->content_id,
                title: $record instanceof Model ? RecordLabels::title($record) : 'Silinmiş içerik',
                views: (int) $row->views,
                listens: (int) $row->listens,
                likes: (int) $row->likes,
                trashed: $trashed,
                missing: ! $record instanceof Model,
            );
        }

        return $result;
    }

    /**
     * @return list<StatsRow>
     */
    public function topForGroup(string $group, StatsPeriod $period, int $limit = 10): array
    {
        $definition = self::GROUPS[$group] ?? null;

        if ($definition === null) {
            return [];
        }

        [, $types, $metric] = $definition;

        return $this->top($period, array_map(ContentType::from(...), $types), $metric, $limit);
    }

    /**
     * @return array{views: int, listens: int, likes: int, contents: int}
     */
    public function totals(StatsPeriod $period): array
    {
        $row = $this->periodQuery($period)->first([
            $this->db->raw('COALESCE(SUM(views), 0) AS views'),
            $this->db->raw('COALESCE(SUM(listens), 0) AS listens'),
            $this->db->raw('COALESCE(SUM(likes), 0) AS likes'),
            $this->db->raw('COUNT(DISTINCT content_type, content_id) AS contents'),
        ]);

        return [
            'views' => (int) ($row->views ?? 0),
            'listens' => (int) ($row->listens ?? 0),
            'likes' => (int) ($row->likes ?? 0),
            'contents' => (int) ($row->contents ?? 0),
        ];
    }

    /**
     * Günlük seri: dönemin her günü (boş günler 0), en çok StatsPeriod::chartDays() gün.
     *
     * @return array<string, array{views: int, listens: int, likes: int}> gün (Y-m-d) → toplamlar
     */
    public function daily(StatsPeriod $period): array
    {
        $today = self::today();
        $first = $today->subDays($period->chartDays() - 1);

        $rows = $this->db->table(ContentStatsRecorder::TABLE)
            ->where('day', '>=', $first->toDateString())
            ->where('day', '<=', $today->toDateString())
            ->groupBy('day')
            ->orderBy('day')
            ->get([
                'day',
                $this->db->raw('SUM(views) AS views'),
                $this->db->raw('SUM(listens) AS listens'),
                $this->db->raw('SUM(likes) AS likes'),
            ])
            ->keyBy(static fn (object $row): string => Carbon::parse((string) $row->day)->toDateString());

        $series = [];

        for ($day = $first; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $series[$day->toDateString()] = [
                'views' => (int) ($row->views ?? 0),
                'listens' => (int) ($row->listens ?? 0),
                'likes' => (int) ($row->likes ?? 0),
            ];
        }

        return $series;
    }

    private function periodQuery(StatsPeriod $period): Builder
    {
        $query = $this->db->table(ContentStatsRecorder::TABLE);
        $first = $period->firstDay(self::today());

        if ($first instanceof CarbonImmutable) {
            $query->where('day', '>=', $first->toDateString());
        }

        return $query;
    }

    /**
     * @param  array<string, list<int>>  $ids  tür değeri → kimlikler
     * @return array<string, array<int, Model>>
     */
    private function loadRecords(array $ids): array
    {
        $records = [];

        foreach ($ids as $value => $keys) {
            $type = ContentType::tryFrom($value);
            $class = $type === null ? null : $this->models->classFor($type);

            if ($type === null || $class === null) {
                continue;
            }

            $query = $class::query();

            if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                $query->withoutGlobalScope(SoftDeletingScope::class);
            }

            foreach ($query->whereKey($keys)->get(RecordLabels::columns($type)) as $record) {
                $key = $record->getKey();
                $records[$value][is_numeric($key) ? (int) $key : 0] = $record;
            }
        }

        return $records;
    }
}
