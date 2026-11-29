<?php

declare(strict_types=1);

namespace App\Domain\Writings;

/**
 * Okuma sayfasındaki "← Önceki" / "Sonraki →" geçişleri (İG §7): listedeki sıraya göre bir önceki ve bir sonraki
 * öğe. Eski sitedeki gibi "önceki" listede üstteki öğedir. Öğe listede yoksa (önizlenen taslak) ikisi de null.
 *
 * @template T
 */
final readonly class Neighbours
{
    /**
     * @param  T|null  $previous
     * @param  T|null  $next
     */
    public function __construct(
        public mixed $previous = null,
        public mixed $next = null,
    ) {}

    /**
     * @template TItem
     *
     * @param  list<TItem>  $items  liste sırasıyla
     * @param  callable(TItem): bool  $isCurrent
     * @return self<TItem>
     */
    public static function find(array $items, callable $isCurrent): self
    {
        foreach ($items as $index => $item) {
            if ($isCurrent($item)) {
                return new self($items[$index - 1] ?? null, $items[$index + 1] ?? null);
            }
        }

        return new self;
    }
}
