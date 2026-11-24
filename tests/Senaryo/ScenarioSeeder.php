<?php

declare(strict_types=1);

namespace Tests\Senaryo;

use Illuminate\Database\Seeder;

/**
 * Senaryo tohumlarının tabanı. Her senaryo kendi verisini `POST /_test/seed/{senaryo}` ile kurar
 * (TG-TST-05); `{senaryo}` kebab-case addır ve Tests\Senaryo\Seeders\<Ad>Seeder sınıfına karşılık gelir
 * (`panel-user` → PanelUserSeeder). İstek gövdesindeki JSON parametre olarak gelir; `remember()` ile
 * kaydedilen değerler yanıtta `veri` altında Cypress'e döner.
 *
 * Tohumdan önce veritabanı sıfırlanır ve roller/ayarlar yeniden kurulur (ScenarioDatabase).
 * Gerçek telefon numarası kullanılmaz: +90 555 000 00 0X (TG-TST-06).
 */
abstract class ScenarioSeeder extends Seeder
{
    /** @var array<string, mixed> */
    protected array $parameters = [];

    /** @var array<string, mixed> */
    private array $facts = [];

    abstract public function run(): void;

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function withParameters(array $parameters): static
    {
        $this->parameters = $parameters;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        return $this->facts;
    }

    protected function remember(string $key, mixed $value): void
    {
        $this->facts[$key] = $value;
    }

    protected function string(string $key, string $default): string
    {
        $value = $this->parameters[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    protected function bool(string $key, bool $default): bool
    {
        $value = $this->parameters[$key] ?? null;

        return is_bool($value) ? $value : $default;
    }
}
