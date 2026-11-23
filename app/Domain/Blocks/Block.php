<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

/**
 * Doğrulanmış tek bir içerik bloğu. Alan erişimi tip güvenlidir; eksik veya hatalı alanlar boş değer döner.
 */
final readonly class Block
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public BlockType $type,
        public array $data = [],
    ) {}

    public function text(string $key = 'text'): string
    {
        $value = $this->data[$key] ?? '';

        return is_scalar($value) ? trim(str_replace(["\r\n", "\r"], "\n", (string) $value)) : '';
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->data[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function headingLevel(): int
    {
        return $this->int('level', 2) === 3 ? 3 : 2;
    }

    public function isOrderedList(): bool
    {
        return ($this->data['style'] ?? null) === 'ordered';
    }

    /**
     * @return list<string> boş olmayan liste maddeleri (düz dizgi veya ['text' => …] kabul edilir)
     */
    public function items(): array
    {
        $items = $this->data['items'] ?? [];
        $result = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $value = is_array($item) ? ($item['text'] ?? $item['item'] ?? '') : $item;
            $value = is_scalar($value) ? trim((string) $value) : '';

            if ($value !== '') {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * @return array{type: string, data: array<string, mixed>} Filament Builder biçimi
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'data' => $this->data];
    }
}
