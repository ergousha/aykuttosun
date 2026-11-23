<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use JsonException;

/**
 * Kayıtlı blok verisini (JSON dizgisi veya Filament Builder dizisi) Block listesine çevirir.
 * Bilinmeyen türler ve bozuk öğeler atlanır; Builder'ın UUID anahtarlı durumu da kabul edilir.
 */
final class BlockDocument
{
    /**
     * @return list<Block>
     */
    public static function parse(mixed $blocks): array
    {
        if (is_string($blocks)) {
            try {
                $blocks = json_decode($blocks, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return [];
            }
        }

        if ($blocks instanceof Block) {
            return [$blocks];
        }

        if (! is_array($blocks)) {
            return [];
        }

        $result = [];

        foreach ($blocks as $item) {
            if ($item instanceof Block) {
                $result[] = $item;

                continue;
            }

            if (! is_array($item) || ! is_string($item['type'] ?? null)) {
                continue;
            }

            $type = BlockType::tryFrom($item['type']);
            $data = $item['data'] ?? [];

            if ($type instanceof BlockType && is_array($data)) {
                /** @var array<string, mixed> $data */
                $result[] = new Block($type, $data);
            }
        }

        return $result;
    }
}
