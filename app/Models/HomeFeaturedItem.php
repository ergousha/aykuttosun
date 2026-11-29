<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\ShowcaseReference;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BumpsPageCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Ana sayfa vitrini "Okuma Köşesi"nde öne çıkarılan içerik (C1, İG §4.1): ContentType takma adı + kimlikle
 * başka bir modülün kaydına başvuru, sırasıyla. Ziyaretçi tarafında App\Support\DailyWisdom\ShowcaseItems
 * türe göre toplu yükler; sınıfı olmayan tür, silinen veya görünmeyen kayıt sessizce atlanır.
 *
 * @property int $id
 * @property ContentType $content_type
 * @property int $content_id
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['content_type', 'content_id', 'sort_order'])]
class HomeFeaturedItem extends Model
{
    use Auditable;
    use BumpsPageCache;

    #[\Override]
    protected $attributes = [
        'sort_order' => 0,
    ];

    public function reference(): ShowcaseReference
    {
        return new ShowcaseReference($this->content_type, $this->content_id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content_type' => ContentType::class,
            'content_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
