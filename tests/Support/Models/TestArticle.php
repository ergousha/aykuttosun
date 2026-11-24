<?php

declare(strict_types=1);

namespace Tests\Support\Models;

use App\Domain\Blocks\BlockText;
use App\Domain\Pdf\PdfDraft;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\DraftableFromPdf;
use App\Models\Media;
use App\Models\User;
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
class TestArticle extends Model implements DraftableFromPdf
{
    use Auditable;
    use HasMedia;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    /**
     * PDF'ten taslak sözleşmesinin örneği (K-C0-09). Test, "status" seçeneğiyle Yayında istese bile iş taslağa
     * zorlar.
     *
     * @param  array<string, mixed>  $options
     */
    public static function createDraftFromPdf(PdfDraft $draft, Media $pdf, User $user, array $options): Model
    {
        return static::query()->create([
            'title' => $draft->title,
            'body' => $draft->blocks,
            'status' => is_string($options['status'] ?? null) ? $options['status'] : 'draft',
        ]);
    }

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
