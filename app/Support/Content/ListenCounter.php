<?php

declare(strict_types=1);

namespace App\Support\Content;

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Support\Statistics\ContentStatsRecorder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Sesli dinleme sayacı (TG-APP-25, plan §4.7, K-C0-03). Oynatıcı (<x-site.sesli-dinle>) sayfa başına ilk
 * oynatmada GET /i/dinle/{tür}/{id} gönderir; burada gün (İstanbul) toplamı tek bir
 * INSERT … ON DUPLICATE KEY UPDATE ile atomik olarak artırılır. IP, çerez veya kullanıcı saklanmaz.
 * Toplam, okunma sayısıyla aynı satırda (content_stats_daily.listens) tutulur (D3, docs/kararlar.md K-D3-02).
 */
final readonly class ListenCounter
{
    public function __construct(
        private ContentModels $models,
        private ContentStatsRecorder $stats,
    ) {}

    /**
     * Kayıt dinlenebilir türdeyse, ziyaretçiye görünüyorsa ve yayımlanmış bir ses dosyası varsa sayar. $count false
     * ise (bot veya önceden getirme isteği, K-DD-04) yalnızca denetler, saymaz.
     *
     * @return bool false: dinlenebilir kayıt yok (rota 404 döner)
     */
    public function record(ContentType $type, int $id, bool $count = true): bool
    {
        if (! $type->listenable()) {
            return false;
        }

        $record = $this->models->find($type, $id);

        if (! $record instanceof Model || (method_exists($record, 'hasMediaFor') && ! $record->hasMediaFor(MediaRole::Audio))) {
            return false;
        }

        if ($count) {
            $this->increment($type, $id);
        }

        return true;
    }

    public function increment(ContentType $type, int $id, ?CarbonInterface $at = null): void
    {
        $this->stats->recordListen($type, $id, $at);
    }
}
