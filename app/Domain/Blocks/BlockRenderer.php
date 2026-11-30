<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use Closure;

/**
 * Blok JSON'unu güvenli HTML'e çevirir. Tüm kullanıcı metni kaçışlanır; çıktıdaki etiketlerin tamamı bu
 * sınıfın ürettiği sabit işaretlemedir. Sınıf adları eski sitenin (assets/style.css → resources/css/site.css)
 * stillerini kullanır:
 *
 *   heading 2   <h2 id="…" [class="r-h"]>      heading 3  <h3>
 *   paragraph   <p>, ilk paragraf "dropcap"; tamamı *italik* ilk blok <p class="subtitle">
 *   arabic      <p class="ar" dir="rtl" lang="ar">
 *   quote       <blockquote class="r-q"><p>…</p><cite>…</cite></blockquote>
 *   couplet     <p class="r-v"> (white-space: pre-line ile mısra sonları korunur)
 *   signature   <p class="r-sign">
 *   list        <ul class="r-list"><li class="r-li"> · <ol class="r-list r-list-ol"><li>
 *   footnote    metinde <sup class="fn-ref">, sonda <section class="footnotes">
 *   image       <figure class="r-fig"><picture>…</picture>[<figcaption>…</figcaption>]</figure>
 *
 * Not: ul.r-list, .fn-ref, .footnotes ve .r-fig için site-extra.css kuralları kullanılır.
 */
final class BlockRenderer
{
    public const string FOOTNOTE_ID = 'dipnot-';

    public const string FOOTNOTE_REF_ID = 'dipnot-ref-';

    private const string IMAGE_SIZES = '(min-width: 768px) 720px, 100vw';

    /** @var array<int, int> geçerli kapsamda editörün numarası → yayın numarası */
    private array $footnoteMap = [];

    /** @var array<int, int> yayın numarası → kaç kez gönderildi */
    private array $referenceCounts = [];

    /**
     * @param  (Closure(list<int>): array<int, BlockImage>)|null  $imageResolver
     */
    public function __construct(
        private readonly ?Closure $imageResolver = null,
    ) {}

    public function render(mixed $blocks, ?RenderOptions $options = null): string
    {
        $options ??= new RenderOptions;
        $blocks = BlockDocument::parse($blocks);

        $footnotes = FootnoteNumberer::number($blocks, $options->sectionFootnotes);
        $this->referenceCounts = [];

        $imageIds = BlockMediaResolver::mediaIds($blocks);
        $images = $imageIds === []
            ? []
            : ($this->imageResolver instanceof Closure
                ? ($this->imageResolver)($imageIds)
                : BlockMediaResolver::resolve($imageIds));

        $anchors = [];

        foreach (TableOfContents::fromBlocks($blocks) as $entry) {
            $anchors[$entry->blockIndex] = $entry->id;
        }

        $html = '';
        $dropcapPending = $options->dropcap;

        foreach ($blocks as $index => $block) {
            $this->footnoteMap = $footnotes['map'][$footnotes['scopes'][$index]] ?? [];
            $html .= match ($block->type) {
                BlockType::Heading => $this->heading($block, $anchors[$index] ?? null, $options),
                BlockType::Paragraph => $this->paragraph($block, $index, $dropcapPending),
                BlockType::List => $this->list($block),
                BlockType::Arabic => $this->arabic($block),
                BlockType::Quote => $this->quote($block),
                BlockType::Couplet => $this->couplet($block),
                BlockType::Signature => $this->signature($block),
                BlockType::Image => $this->image($block, $images),
                BlockType::Footnote => '',
            };
        }

        return $html.$this->footnotes($footnotes['notes']);
    }

    private function heading(Block $block, ?string $anchor, RenderOptions $options): string
    {
        $text = $block->text();

        if ($text === '') {
            return '';
        }

        if ($block->headingLevel() === 3) {
            return '<h3>'.$this->inline($text).'</h3>';
        }

        $attributes = $anchor === null ? '' : ' id="'.InlineMarkup::escape($anchor).'"';

        if ($options->headingClass !== null) {
            $attributes .= ' class="'.InlineMarkup::escape($options->headingClass).'"';
        }

        return '<h2'.$attributes.'>'.$this->inline($text).'</h2>';
    }

    private function paragraph(Block $block, int $index, bool &$dropcapPending): string
    {
        $text = $block->text();

        if ($text === '') {
            return '';
        }

        // Eski site: tamamı italik olan ilk paragraf alt başlıktır.
        if ($index === 0 && preg_match('/^\*[^*].*[^*]\*$/u', $text) === 1) {
            return '<p class="subtitle">'.$this->inline($text).'</p>';
        }

        $class = $dropcapPending ? ' class="dropcap"' : '';
        $dropcapPending = false;

        return '<p'.$class.'>'.$this->inline($text).'</p>';
    }

    private function list(Block $block): string
    {
        $items = $block->items();

        if ($items === []) {
            return '';
        }

        $ordered = $block->isOrderedList();
        $html = $ordered ? '<ol class="r-list r-list-ol">' : '<ul class="r-list">';

        foreach ($items as $item) {
            $html .= ($ordered ? '<li>' : '<li class="r-li">').$this->inline($item).'</li>';
        }

        return $html.($ordered ? '</ol>' : '</ul>');
    }

    private function arabic(Block $block): string
    {
        $text = $block->text();

        return $text === '' ? '' : '<p class="ar" dir="rtl" lang="ar">'.$this->lines($text).'</p>';
    }

    private function quote(Block $block): string
    {
        $text = $block->text();

        if ($text === '') {
            return '';
        }

        $source = $block->text('source');
        $cite = $source === '' ? '' : '<cite>'.InlineMarkup::escape($source).'</cite>';

        return '<blockquote class="r-q"><p>'.$this->inline($text).'</p>'.$cite.'</blockquote>';
    }

    private function couplet(Block $block): string
    {
        $text = $block->text();

        return $text === '' ? '' : '<p class="r-v">'.InlineMarkup::escape($text).'</p>';
    }

    private function signature(Block $block): string
    {
        $author = $block->text('author');
        $date = $block->text('date');

        if ($author === '' && $date === '') {
            return '';
        }

        $parts = array_filter([
            $author === '' ? '' : InlineMarkup::escape($author),
            $date === '' ? '' : '<span class="r-sign-date">'.InlineMarkup::escape($date).'</span>',
        ]);

        return '<p class="r-sign">'.implode('<br>', $parts).'</p>';
    }

    /**
     * @param  array<int, BlockImage>  $images
     */
    private function image(Block $block, array $images): string
    {
        $mediaId = $block->int('media_id');
        $image = $images[$mediaId] ?? null;

        if (! $image instanceof BlockImage || $image->url === '') {
            return '';
        }

        $alt = $block->text('alt');

        if ($alt === '') {
            $alt = $image->alt;
        }

        $source = $image->webpSrcset !== ''
            ? '<source type="image/webp" srcset="'.InlineMarkup::escape($image->webpSrcset).'" sizes="'.self::IMAGE_SIZES.'">'
            : '';

        $dimensions = '';

        if ($image->width !== null && $image->width > 0) {
            $dimensions .= ' width="'.$image->width.'"';
        }

        if ($image->height !== null && $image->height > 0) {
            $dimensions .= ' height="'.$image->height.'"';
        }

        $img = '<img src="'.InlineMarkup::escape($image->url).'" alt="'.InlineMarkup::escape($alt).'"'.$dimensions.' loading="lazy" decoding="async" data-test="icerik-gorsel-img">';
        $caption = $block->text('caption');
        $figcaption = $caption === '' ? '' : '<figcaption>'.InlineMarkup::escape($caption).'</figcaption>';

        return '<figure class="r-fig" data-test="icerik-gorsel"><picture>'.$source.$img.'</picture>'.$figcaption.'</figure>';
    }

    /**
     * @param  list<array{number: int, original: int, text: string}>  $notes
     */
    private function footnotes(array $notes): string
    {
        if ($notes === []) {
            return '';
        }

        $html = '<section class="footnotes" aria-label="Dipnotlar"><ol>';

        foreach ($notes as $note) {
            $number = $note['number'];
            $back = isset($this->referenceCounts[$number])
                ? ' <a class="fn-back" href="#'.self::FOOTNOTE_REF_ID.$number.'" aria-label="Metne dön">↩</a>'
                : '';

            $html .= '<li id="'.self::FOOTNOTE_ID.$number.'">'.InlineMarkup::render($note['text']).$back.'</li>';
        }

        return $html.'</ol></section>';
    }

    /**
     * Satır içi biçim + dipnot göndermeleri + satır sonları.
     */
    private function inline(string $text): string
    {
        $html = (string) preg_replace_callback(
            FootnoteNumberer::REFERENCE_PATTERN,
            fn (array $match): string => $this->reference((int) $match[1]) ?? $match[0],
            InlineMarkup::render($text),
        );

        return str_replace("\n", '<br>', $html);
    }

    private function reference(int $original): ?string
    {
        $number = $this->footnoteMap[$original] ?? null;

        if ($number === null) {
            return null;
        }

        $count = $this->referenceCounts[$number] = ($this->referenceCounts[$number] ?? 0) + 1;
        $id = self::FOOTNOTE_REF_ID.$number.($count > 1 ? '-'.$count : '');

        return '<sup class="fn-ref"><a id="'.$id.'" href="#'.self::FOOTNOTE_ID.$number.'">'.$number.'</a></sup>';
    }

    private function lines(string $text): string
    {
        return str_replace("\n", '<br>', InlineMarkup::escape($text));
    }
}
