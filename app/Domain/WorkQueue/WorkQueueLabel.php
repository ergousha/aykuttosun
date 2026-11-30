<?php

declare(strict_types=1);

namespace App\Domain\WorkQueue;

/**
 * GitHub etiketinin değer nesnesi: ham ad, Türkçe görünen ad ve kontrastlı renk değerleri.
 */
final readonly class WorkQueueLabel
{
    public string $color;

    public function __construct(
        public string $name,
        ?string $color = null,
    ) {
        $this->color = WorkQueueLabelCatalog::normalizeColor($color);
    }

    public function translatedName(): string
    {
        return WorkQueueLabelCatalog::translate($this->name);
    }

    public function backgroundHex(): string
    {
        return '#'.$this->color;
    }

    public function textHex(): string
    {
        return WorkQueueLabelCatalog::contrastTextHex($this->color);
    }

    public function borderColorCss(): string
    {
        return WorkQueueLabelCatalog::borderColorCss($this->color);
    }

    /**
     * @return array{name: string, color: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'color' => $this->color,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $name = isset($data['name']) && is_string($data['name']) ? trim($data['name']) : '';

        if ($name === '') {
            return null;
        }

        $color = isset($data['color']) && is_string($data['color']) ? $data['color'] : null;

        return new self($name, $color);
    }
}
