<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Content\ContentType;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Günlük içerik istatistiği (TG-APP-25, plan §4.7): içerik + gün (İstanbul) başına okunma ve sesli dinleme
 * toplamı. Yazma yalnızca App\Support\Statistics\ContentStatsRecorder ile (atomik artırma); okuma
 * App\Support\Statistics\ContentStatsReport ile. Dinleme sayacı (K-C0-03) da buraya yazar (K-D3-02).
 *
 * @property int $id
 * @property ContentType $content_type
 * @property int $content_id
 * @property Carbon $day
 * @property int $views
 * @property int $listens
 * @property int $likes
 */
#[Table(name: 'content_stats_daily')]
#[WithoutTimestamps]
class ContentStat extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content_type' => ContentType::class,
            'content_id' => 'integer',
            'day' => 'date',
            'views' => 'integer',
            'listens' => 'integer',
            'likes' => 'integer',
        ];
    }
}
