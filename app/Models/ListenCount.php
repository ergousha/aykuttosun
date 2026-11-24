<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Content\ContentType;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Günlük sesli dinleme toplamı (TG-APP-25, K-C0-03). Yazma yalnızca App\Support\Content\ListenCounter ile
 * (atomik artırma); istatistik ekranı (D3) bu modeli okur.
 *
 * @property int $id
 * @property ContentType $content_type
 * @property int $content_id
 * @property Carbon $day
 * @property int $count
 */
#[Table(name: 'listen_counts')]
#[WithoutTimestamps]
class ListenCount extends Model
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
            'count' => 'integer',
        ];
    }
}
