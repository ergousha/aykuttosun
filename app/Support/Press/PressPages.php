<?php

declare(strict_types=1);

namespace App\Support\Press;

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\RenderOptions;
use App\Domain\Blocks\TableOfContents;
use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Press\PressMedium;
use App\Models\PressPublication;
use Illuminate\Contracts\View\View;

/**
 * Basında Yayımlananlar sayfalarının görünümleri (/basinda, /basinda/dergiler, /basinda/gazeteler, /basinda/{slug}).
 */
final readonly class PressPages
{
    /** İçindekiler en az bu kadar bölüm başlığında gösterilir (TG-APP-12). */
    public const int TOC_MIN_HEADINGS = 2;

    public function __construct(
        private PressCatalog $catalog,
        private PressMeta $meta,
    ) {}

    public function list(?PressMedium $medium = null): View
    {
        $publications = $this->catalog->list($medium);

        return view('site.basinda.index', [
            'meta' => $this->meta->list($medium, $publications),
            'medium' => $medium,
            'publications' => $publications,
            'manualOrder' => PressPublication::listOrder() === ContentOrder::Manual,
        ]);
    }

    public function show(string $slug): View
    {
        $publication = $this->catalog->findVisible($slug);

        abort_unless($publication instanceof PressPublication, 404);

        return $this->detail($publication, preview: false);
    }

    public function preview(int $id): View
    {
        $publication = $this->catalog->findForPreview($id);

        abort_unless($publication instanceof PressPublication, 404);

        return $this->detail($publication, preview: true);
    }

    private function detail(PressPublication $publication, bool $preview): View
    {
        $hasBody = $publication->hasBodyContent();
        $toc = $hasBody ? TableOfContents::fromBlocks($publication->body) : [];

        return view('site.basinda.show', [
            'meta' => $this->meta->show($publication, $preview),
            'publication' => $publication,
            'cover' => $publication->firstMedia(MediaRole::Cover),
            'externalUrl' => $publication->safeExternalUrl(),
            'hasBody' => $hasBody,
            'bodyHtml' => $hasBody ? new BlockRenderer()->render($publication->body, RenderOptions::article()) : '',
            'toc' => count($toc) >= self::TOC_MIN_HEADINGS ? $toc : [],
            'neighbours' => $this->catalog->neighbours($publication),
            'preview' => $preview,
        ]);
    }
}
