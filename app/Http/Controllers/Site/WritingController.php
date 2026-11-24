<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\RenderOptions;
use App\Domain\Blocks\TableOfContents;
use App\Domain\Content\ContentType;
use App\Domain\Writings\Neighbours;
use App\Http\Controllers\Controller;
use App\Models\Writing;
use App\Support\Writings\WritingCatalog;
use App\Support\Writings\WritingMeta;
use Illuminate\Contracts\View\View;

/**
 * Yazılar (C2): /yazilar, /makaleler, /makale/{slug}, /denemeler, /deneme/{slug} ve önizleme
 * /onizleme/makale|deneme/{id}. Görünüm eski sitenin işaretlemesidir (assets/app.js P.yazilar, rows(), reader()).
 * Taslak, zamanlanmış (vakti gelmemiş), arşiv ve çöp kutusundaki yazı 404'tür.
 *
 * Tür rotada varsayılan değerdir (->defaults('tur', 'makale')); Laravel denetleyiciye parametreleri konumla verir ve
 * varsayılanlar yol parametrelerinden sonra gelir, bu yüzden tür her metotta son parametredir.
 */
final class WritingController extends Controller
{
    /** İçindekiler en az bu kadar bölüm başlığında gösterilir (TG-APP-12). */
    public const int TOC_MIN_HEADINGS = 2;

    public function __construct(
        private readonly WritingCatalog $catalog,
        private readonly WritingMeta $meta,
    ) {}

    public function hub(): View
    {
        return view('site.yazilar.hub', [
            'meta' => $this->meta->hub(),
            'articleCount' => $this->catalog->count(ContentType::Makale),
            'essayCount' => $this->catalog->count(ContentType::Deneme),
            'poemCount' => $this->catalog->poemCount(),
        ]);
    }

    public function index(string $tur): View
    {
        $type = $this->type($tur);
        $writings = $this->catalog->list($type);

        return view('site.yazilar.list', [
            'meta' => $this->meta->list($type, $writings),
            'type' => $type,
            'writings' => $writings,
        ]);
    }

    public function show(string $slug, string $tur): View
    {
        $type = $this->type($tur);
        $writing = $this->catalog->findVisible($type, $slug);

        abort_unless($writing instanceof Writing, 404);

        return $this->reader($type, $writing, $this->catalog->neighbours($writing), preview: false);
    }

    public function preview(string $id, string $type): View
    {
        $contentType = $this->type($type);
        $writing = ctype_digit($id) ? $this->catalog->findForPreview($contentType, (int) $id) : null;

        abort_unless($writing instanceof Writing, 404);

        return $this->reader($contentType, $writing, $this->catalog->neighbours($writing), preview: true);
    }

    /**
     * @param  Neighbours<Writing>  $neighbours
     */
    private function reader(ContentType $type, Writing $writing, Neighbours $neighbours, bool $preview): View
    {
        $toc = TableOfContents::fromBlocks($writing->body);

        return view('site.yazilar.reader', [
            'meta' => $this->meta->reader($type, $writing, $preview),
            'type' => $type,
            'writing' => $writing,
            'bodyHtml' => new BlockRenderer()->render($writing->body, RenderOptions::article()),
            'toc' => count($toc) >= self::TOC_MIN_HEADINGS ? $toc : [],
            'neighbours' => $neighbours,
            'preview' => $preview,
        ]);
    }

    private function type(string $value): ContentType
    {
        $type = ContentType::tryFrom($value);

        abort_unless($type === ContentType::Makale || $type === ContentType::Deneme, 404);

        return $type;
    }
}
