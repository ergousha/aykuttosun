<?php

declare(strict_types=1);

namespace App\Support\Content;

use App\Domain\Content\ContentType;
use App\Support\Statistics\ContentStatsRecorder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Söz beğeni sayacı (TG-APP-25, docs/kararlar.md K-ED-11). Söz kartındaki kalp düğmesi aynı cihazdan ilk
 * beğenide POST /i/begen/soz/{id} gönderir; burada gün (İstanbul) toplamı content_stats_daily.likes sütununda
 * atomik artırılır. IP, çerez veya kullanıcı saklanmaz.
 */
final readonly class SayingLikeCounter
{
    public function __construct(
        private ContentModels $models,
        private ContentStatsRecorder $stats,
    ) {}

    /**
     * Yayında (visible) bir sözse sayar. $count false ise (bot/prefetch, HumanVisit) yalnızca varlığını doğrular.
     *
     * @return bool false: görünür söz yok (rota 404 döner)
     */
    public function record(int $id, bool $count = true): bool
    {
        $record = $this->models->find(ContentType::Soz, $id);

        if (! $record instanceof Model) {
            return false;
        }

        if ($count) {
            $this->increment($id);
        }

        return true;
    }

    public function increment(int $id, ?CarbonInterface $at = null): void
    {
        $this->stats->recordLike(ContentType::Soz, $id, $at);
    }
}
