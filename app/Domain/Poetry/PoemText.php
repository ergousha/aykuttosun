<?php

declare(strict_types=1);

namespace App\Domain\Poetry;

/**
 * Ayrıştırılmış şiir metni (TG-APP-10): kıtalar ve her kıtanın mısraları. PoemParser üretir; boş kıta ve boş
 * mısra içermez. Metin (toText) kıtaları bir boş satırla, mısraları satır sonuyla birleştirir.
 */
final readonly class PoemText
{
    /**
     * @param  list<list<string>>  $stanzas
     */
    public function __construct(public array $stanzas) {}

    public function isEmpty(): bool
    {
        return $this->stanzas === [];
    }

    public function stanzaCount(): int
    {
        return count($this->stanzas);
    }

    public function lineCount(): int
    {
        return array_sum(array_map(count(...), $this->stanzas));
    }

    /**
     * Tüm mısralar sırasıyla.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        return array_merge(...$this->stanzas);
    }

    /**
     * Normalleştirilmiş metin: mısralar "\n", kıtalar "\n\n" ile.
     */
    public function toText(): string
    {
        return implode("\n\n", array_map(static fn (array $lines): string => implode("\n", $lines), $this->stanzas));
    }

    /**
     * Bu metnin ardına başka bir metnin kıtalarını ekler (ör. imza; eski sitede şiirin son kıtasıydı).
     */
    public function append(self $other): self
    {
        return new self([...$this->stanzas, ...$other->stanzas]);
    }

    /**
     * Panelde gösterilen özet: "3 kıta, 12 mısra".
     */
    public function summary(): string
    {
        return $this->stanzaCount().' kıta, '.$this->lineCount().' mısra';
    }
}
