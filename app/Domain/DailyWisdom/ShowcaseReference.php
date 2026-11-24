<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

use App\Domain\Content\ContentType;

/**
 * Ana sayfa vitrinindeki ("Okuma Köşesi") bir öne çıkarma: başka bir modülün içeriğine tür (ContentType
 * takma adı) + kimlikle çok biçimli başvuru (docs/kararlar.md K-C1-06). Panel seçim listesinde "makale:12"
 * anahtarıyla taşınır.
 */
final readonly class ShowcaseReference
{
    public function __construct(
        public ContentType $type,
        public int $id,
    ) {}

    public static function fromKey(string $key): ?self
    {
        if (preg_match('/^([a-z-]+):(\d{1,18})$/', trim($key), $match) !== 1) {
            return null;
        }

        $type = ContentType::tryFrom($match[1]);
        $id = (int) $match[2];

        return $type instanceof ContentType && $id > 0 ? new self($type, $id) : null;
    }

    public function key(): string
    {
        return $this->type->value.':'.$this->id;
    }

    /**
     * Türlere göre gruplanmış kimlikler (tür başına tek sorgu için), ilk görülme sırasıyla.
     *
     * @param  iterable<self>  $references
     * @return array<string, list<int>>
     */
    public static function idsByType(iterable $references): array
    {
        $groups = [];

        foreach ($references as $reference) {
            $groups[$reference->type->value] ??= [];

            if (! in_array($reference->id, $groups[$reference->type->value], true)) {
                $groups[$reference->type->value][] = $reference->id;
            }
        }

        return $groups;
    }
}
