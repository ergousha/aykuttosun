<?php

declare(strict_types=1);

namespace Tests\Support\Models;

use App\Domain\Blocks\BlockText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Yalnızca test: bir içerik modülünün çekirdek sözleşmeleri nasıl kullanacağının örneği.
 *
 * @property int $id
 * @property string $title
 * @property string|null $summary
 * @property list<array<string, mixed>>|null $body
 * @property string $slug
 * @property string|null $search_text
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 */
#[Unguarded]
#[Table(name: 'test_articles')]
class TestArticle extends Model
{
    use Auditable;
    use HasMedia;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    public function searchableText(): string
    {
        return $this->title."\n".$this->summary."\n".BlockText::plain($this->body);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => 'array',
        ];
    }
}
