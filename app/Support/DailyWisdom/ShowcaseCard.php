<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Text\ExcerptGenerator;
use App\Models\Contracts\ShowcaseContent;
use App\Models\Media;
use App\Models\Poem;
use App\Models\PressPublication;
use App\Support\Site\LinkUrl;
use Illuminate\Database\Eloquent\Model;

/**
 * Ana sayfa kartı: başka bir modülün kaydından tür etiketi, başlık, kısa metin, adres ve (varsa) kapak.
 *
 * Model App\Models\Contracts\ShowcaseContent uygularsa onun yöntemleri, uygulamazsa şu sıra kullanılır:
 *   başlık  title → name → label
 *   metin   summary → excerpt → short_description → subtitle → description → searchableText() (özet)
 *   adres   ContentType'a göre eski adres düzeni: /makale/{slug}, /deneme/{slug}, /siir/{slug}, /risale/{slug},
 *           /sohbet/{slug}, /sayfa/{slug}, /kitaplar (külliyat serisi)
 *
 * Dalga C'nin bütün içerik modelleri ShowcaseContent'i uygular (docs/kararlar.md K-CE-03); yedek kurallar
 * yalnızca sözleşmeyi uygulamayan (ör. test) modeller içindir.
 */
final readonly class ShowcaseCard
{
    /** Eski adres düzeni (plan §4.12); {slug} kaydın slug'ıyla değişir. */
    public const array PATHS = [
        'makale' => '/makale/{slug}',
        'deneme' => '/deneme/{slug}',
        'siir' => '/siir/{slug}',
        'basinda' => '/basinda/{slug}',
        'eser' => '/risale/{slug}',
        'sohbet' => '/sohbet/{slug}',
        'kulliyat-serisi' => '/kitaplar/{slug}',
        'sayfa' => '/sayfa/{slug}',
    ];

    private const array EXCERPT_ATTRIBUTES = ['summary', 'excerpt', 'short_description', 'subtitle', 'description'];

    public function __construct(
        public ContentType $type,
        public string $title,
        public string $excerpt,
        public string $url,
        public Model $record,
    ) {}

    public static function fromModel(ContentType $type, Model $record, int $excerptLength = 130): ?self
    {
        if ($record instanceof ShowcaseContent) {
            // Model kendi özetini kendi kuralıyla kısaltır (ör. şiirde eski excerpt()); yeniden kırpılmaz.
            $title = $record->showcaseTitle();
            $excerpt = trim($record->showcaseExcerpt($excerptLength));
            $url = $record->showcaseUrl();
        } else {
            $title = self::firstString($record, ['title', 'name', 'label']);
            $excerpt = ExcerptGenerator::generate(self::fallbackExcerpt($record, $excerptLength), $excerptLength);
            $url = self::fallbackUrl($type, $record);
        }

        if (trim($title) === '' || $url === null || ! LinkUrl::isSafe($url)) {
            return null;
        }

        return new self($type, trim($title), $excerpt, $url, $record);
    }

    public function label(): string
    {
        if ($this->record instanceof Poem) {
            return $this->record->category->singularLabel();
        }

        if ($this->record instanceof PressPublication) {
            return $this->record->medium->label();
        }

        return $this->type->label();
    }

    /**
     * Kaydın yayımlanmış kapak görseli (HasMedia kullanıyorsa).
     */
    public function cover(): ?Media
    {
        if (! method_exists($this->record, 'firstMedia')) {
            return null;
        }

        $media = $this->record->firstMedia(MediaRole::Cover);

        return $media instanceof Media ? $media : null;
    }

    public function attribute(string $name): string
    {
        $value = $this->record->getAttribute($name);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param  list<string>  $attributes
     */
    private static function firstString(Model $record, array $attributes): string
    {
        foreach ($attributes as $attribute) {
            $value = $record->getAttribute($attribute);

            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return '';
    }

    private static function fallbackExcerpt(Model $record, int $length): string
    {
        $text = self::firstString($record, self::EXCERPT_ATTRIBUTES);

        if ($text === '' && method_exists($record, 'searchableText')) {
            $title = self::firstString($record, ['title', 'name', 'label']);
            $searchable = $record->searchableText();
            $text = is_string($searchable) ? trim(str_starts_with($searchable, $title) ? substr($searchable, strlen($title)) : $searchable) : '';
        }

        return ExcerptGenerator::generate($text, $length);
    }

    private static function fallbackUrl(ContentType $type, Model $record): ?string
    {
        $pattern = self::PATHS[$type->value] ?? null;
        $slug = $record->getAttribute('slug');

        if ($pattern === null) {
            return null;
        }

        if (! str_contains($pattern, '{slug}')) {
            return $pattern;
        }

        return is_string($slug) && $slug !== '' ? str_replace('{slug}', rawurlencode($slug), $pattern) : null;
    }
}
