<?php

declare(strict_types=1);

namespace App\Domain\Pages;

/**
 * Biyografi alanları (İG §4.8): uzmanlık etiketleri, öne çıkan giriş paragrafı, biyografi paragrafları,
 * biyografi içi âyet/alıntı kutusu (metin, kaynak, kapanış değerlendirmesi) ve arama motorları için uzmanlık
 * alanları (Person "knowsAbout"). Unvan satırı sayfanın alt başlığıdır (pages.subtitle); portre ve ses medya
 * bağlarıdır (MediaRole::Portrait, MediaRole::Audio).
 */
final readonly class BiographyFields implements PageFields
{
    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paragraphs
     * @param  list<string>  $knowsAbout
     */
    public function __construct(
        public array $tags = [],
        public string $lead = '',
        public array $paragraphs = [],
        public string $quoteText = '',
        public string $quoteSource = '',
        public string $quoteClosing = '',
        public array $knowsAbout = [],
    ) {}

    /**
     * @param  array<mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        return new self(
            tags: FieldValues::lines($values, 'tags'),
            lead: FieldValues::text($values, 'lead'),
            paragraphs: FieldValues::lines($values, 'paragraphs'),
            quoteText: FieldValues::text($values, 'quote_text'),
            quoteSource: FieldValues::text($values, 'quote_source'),
            quoteClosing: FieldValues::text($values, 'quote_closing'),
            knowsAbout: FieldValues::lines($values, 'knows_about'),
        );
    }

    /**
     * @return array{tags: list<string>, lead: string, paragraphs: list<string>, quote_text: string, quote_source: string, quote_closing: string, knows_about: list<string>}
     */
    public function toArray(): array
    {
        return [
            'tags' => $this->tags,
            'lead' => $this->lead,
            'paragraphs' => $this->paragraphs,
            'quote_text' => $this->quoteText,
            'quote_source' => $this->quoteSource,
            'quote_closing' => $this->quoteClosing,
            'knows_about' => $this->knowsAbout,
        ];
    }

    public function hasQuote(): bool
    {
        return $this->quoteText !== '';
    }

    public function plainText(): string
    {
        return FieldValues::join([
            $this->tags,
            $this->lead,
            $this->paragraphs,
            $this->quoteText,
            $this->quoteSource,
            $this->quoteClosing,
            $this->knowsAbout,
        ]);
    }
}
