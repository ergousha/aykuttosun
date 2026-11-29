<?php

declare(strict_types=1);

namespace App\Domain\Pages;

/**
 * Uygulama rehberinde bir platformun sekmesi: sekme adı, kart başlığı ve numaralı adımlar (StepMarkup biçiminde).
 */
final readonly class AppGuidePlatform
{
    /**
     * @param  list<string>  $steps
     */
    public function __construct(
        public string $key,
        public string $tab = '',
        public string $heading = '',
        public array $steps = [],
    ) {}

    /**
     * Senaryo testlerinin data-test adı eki (Türkçe, K-BE-02); anahtar ("desktop") eski betiğin data-os-pane
     * değeri olduğu için değişmez.
     */
    public static function testName(string $key): string
    {
        return match ($key) {
            'desktop' => 'bilgisayar',
            default => $key,
        };
    }

    public function testSuffix(): string
    {
        return self::testName($this->key);
    }

    /**
     * @param  array<mixed>  $values
     */
    public static function fromArray(string $key, array $values): self
    {
        return new self(
            key: $key,
            tab: FieldValues::text($values, 'tab'),
            heading: FieldValues::text($values, 'heading'),
            steps: FieldValues::lines($values, 'steps'),
        );
    }

    /**
     * @return array{tab: string, heading: string, steps: list<string>}
     */
    public function toArray(): array
    {
        return ['tab' => $this->tab, 'heading' => $this->heading, 'steps' => $this->steps];
    }

    public function plainText(): string
    {
        return FieldValues::join([
            $this->tab,
            $this->heading,
            array_map(StepMarkup::plain(...), $this->steps),
        ]);
    }
}
