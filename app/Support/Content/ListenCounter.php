<?php

declare(strict_types=1);

namespace App\Support\Content;

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sesli dinleme sayacı (TG-APP-25, plan §4.7, K-C0-03). Oynatıcı (<x-site.sesli-dinle>) sayfa başına ilk
 * oynatmada GET /i/dinle/{tür}/{id} gönderir; burada gün (İstanbul) toplamı tek bir
 * INSERT … ON DUPLICATE KEY UPDATE ile atomik olarak artırılır. IP, çerez veya kullanıcı saklanmaz.
 */
final readonly class ListenCounter
{
    public function __construct(
        private ContentModels $models,
        private ConnectionInterface $db,
    ) {}

    /**
     * Kayıt dinlenebilir türdeyse, ziyaretçiye görünüyorsa ve yayımlanmış bir ses dosyası varsa sayar.
     *
     * @return bool false: sayılmadı (rota 404 döner)
     */
    public function record(ContentType $type, int $id): bool
    {
        if (! $type->listenable()) {
            return false;
        }

        $record = $this->models->find($type, $id);

        if (! $record instanceof Model || (method_exists($record, 'hasMediaFor') && ! $record->hasMediaFor(MediaRole::Audio))) {
            return false;
        }

        $this->increment($type, $id);

        return true;
    }

    public function increment(ContentType $type, int $id, ?CarbonInterface $at = null): void
    {
        $timezone = config('app.display_timezone');
        $day = ($at ?? Carbon::now())->copy()->setTimezone(is_string($timezone) ? $timezone : 'Europe/Istanbul')->toDateString();

        $this->db->table('listen_counts')->upsert(
            [['content_type' => $type->value, 'content_id' => $id, 'day' => $day, 'count' => 1]],
            ['content_type', 'content_id', 'day'],
            ['count' => $this->db->raw('count + 1')],
        );
    }
}
