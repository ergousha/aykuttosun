<?php

declare(strict_types=1);

namespace App\Support\Statistics;

use App\Domain\Content\ContentType;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * İçerik istatistiğinin tek yazma yolu (TG-APP-25, plan §4.7, docs/kararlar.md K-D3-01/02): content_stats_daily'de
 * içerik + gün (İstanbul) satırının sayacı tek bir INSERT … ON DUPLICATE KEY UPDATE ile atomik olarak artırılır
 * (eşzamanlı isteklerde kayıp yok, satır kilidi yok). IP, çerez, kullanıcı aracısı saklanmaz.
 *
 * Okunma: App\Http\Middleware\CountPageView (önbellekten sunulan sayfalar dahil). Dinleme:
 * App\Support\Content\ListenCounter (GET /i/dinle/{tür}/{id}).
 */
final readonly class ContentStatsRecorder
{
    public const string TABLE = 'content_stats_daily';

    public function __construct(private ConnectionInterface $db) {}

    public function recordView(ContentType $type, int $id, ?CarbonInterface $at = null): void
    {
        $this->increment('views', $type, $id, $at);
    }

    public function recordListen(ContentType $type, int $id, ?CarbonInterface $at = null): void
    {
        $this->increment('listens', $type, $id, $at);
    }

    public function recordLike(ContentType $type, int $id, ?CarbonInterface $at = null): void
    {
        $this->increment('likes', $type, $id, $at);
    }

    /**
     * Anın gösterim saat dilimindeki (Europe/Istanbul) günü: istatistik ekranındaki "bugün" ile aynı.
     */
    public static function dayOf(?CarbonInterface $at = null): string
    {
        return ($at ?? Carbon::now())->copy()->setTimezone(self::timezone())->toDateString();
    }

    public static function timezone(): string
    {
        $timezone = config('app.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Europe/Istanbul';
    }

    /**
     * @param  'views'|'listens'|'likes'  $column
     */
    private function increment(string $column, ContentType $type, int $id, ?CarbonInterface $at): void
    {
        if ($id < 1) {
            return;
        }

        $this->db->table(self::TABLE)->upsert(
            [[
                'content_type' => $type->value,
                'content_id' => $id,
                'day' => self::dayOf($at),
                'views' => $column === 'views' ? 1 : 0,
                'listens' => $column === 'listens' ? 1 : 0,
                'likes' => $column === 'likes' ? 1 : 0,
            ]],
            ['content_type', 'content_id', 'day'],
            [$column => $this->db->raw($column.' + 1')],
        );
    }
}
