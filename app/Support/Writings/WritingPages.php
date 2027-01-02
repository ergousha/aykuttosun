<?php

declare(strict_types=1);

namespace App\Support\Writings;

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\RenderOptions;
use App\Domain\Blocks\TableOfContents;
use App\Domain\Content\ContentType;
use App\Domain\Writings\WritingOrder;
use App\Models\Writing;
use Illuminate\Contracts\View\View;

/**
 * Yazılar sayfalarının görünümleri (C2). Görünüm eski sitenin işaretlemesidir (assets/app.js P.yazilar, rows(),
 * reader()); sorgular WritingCatalog'da, <head> bilgileri WritingMeta'dadır.
 */
final readonly class WritingPages
{
    /** İçindekiler en az bu kadar bölüm başlığında gösterilir (TG-APP-12). */
    public const int TOC_MIN_HEADINGS = 2;

    public function __construct(
        private WritingCatalog $catalog,
        private WritingMeta $meta,
    ) {}

    /**
     * Rota değerinden yazı türü; makale ve deneme dışındaki her değer 404.
     */
    public static function type(string $value): ContentType
    {
        $type = ContentType::tryFrom($value);

        abort_unless($type === ContentType::Makale || $type === ContentType::Deneme, 404);

        return $type;
    }

    public function hub(): View
    {
        return view('site.yazilar.hub', [
            'meta' => $this->meta->hub(),
            'articleCount' => $this->catalog->count(ContentType::Makale),
            'essayCount' => $this->catalog->count(ContentType::Deneme),
            'poemCount' => $this->catalog->poemCount(),
            'pressCount' => $this->catalog->pressCount(),
        ]);
    }

    public function list(ContentType $type): View
    {
        $writings = $this->catalog->list($type);
        $model = WritingCatalog::modelFor($type);

        return view('site.yazilar.list', [
            'meta' => $this->meta->list($type, $writings),
            'type' => $type,
            'writings' => $writings,
            'manualOrder' => $model::listOrder() === WritingOrder::Manual,
        ]);
    }

    /**
     * Ziyaretçiye görünen yazı; yoksa 404.
     */
    public function show(ContentType $type, string $slug): View
    {
        $writing = $this->catalog->findVisible($type, $slug);

        abort_unless($writing instanceof Writing, 404);

        return $this->reader($type, $writing, preview: false);
    }

    /**
     * Önizleme: taslak, zamanlanmış, arşiv ve çöp kutusundaki yazı da açılır; sayfa noindex'tir.
     */
    public function preview(ContentType $type, int $id): View
    {
        $writing = $this->catalog->findForPreview($type, $id);

        abort_unless($writing instanceof Writing, 404);

        return $this->reader($type, $writing, preview: true);
    }

    private function reader(ContentType $type, Writing $writing, bool $preview): View
    {
        $toc = TableOfContents::fromBlocks($writing->body);

        return view('site.yazilar.reader', [
            'meta' => $this->meta->reader($type, $writing, $preview),
            'type' => $type,
            'writing' => $writing,
            'bodyHtml' => new BlockRenderer()->render($writing->body, RenderOptions::article()),
            'toc' => count($toc) >= self::TOC_MIN_HEADINGS ? $toc : [],
            'neighbours' => $this->catalog->neighbours($writing),
            'preview' => $preview,
        ]);
    }
}
