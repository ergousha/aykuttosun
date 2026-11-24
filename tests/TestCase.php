<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

/**
 * Feature (komponent) testlerinin tabanı. RefreshDatabase burada kullanılır (tests/Pest.php'de değil); trait
 * Pest'in ürettiği sınıfa eklenseydi aşağıdaki migrateFreshUsing() geçersiz kalırdı.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * Yalnızca testlerde kullanılan tablolar (ör. çekirdek trait'leri deneyen test_articles). Gerçek
     * migration'lara sahte tablo konmaz; RefreshDatabase bunları da migrate:fresh ile kurar.
     */
    public const string TEST_MIGRATIONS = 'tests/Support/Database/Migrations';

    protected function setUp(): void
    {
        parent::setUp();

        // Testler derlenmiş ön yüz dosyalarına (public/build) veya çalışan Vite sunucusuna bağlı olmasın.
        $this->withoutVite();

        // Testler gerçek dış servise istek atmaz (TG-TST-06); her dış çağrı Http::fake ile taklit edilmelidir.
        Http::preventStrayRequests();
    }

    /**
     * Tüm takım tek süreçte, üretimdeki 256M bellek sınırıyla koşar (K-A1-01). Her testin uygulama örneği döngüsel
     * başvurularla tutulur; PHP'nin çöp toplayıcısı eşiğe kadar beklediği için bellek birikip sınırı aşıyordu
     * (docs/kararlar.md K-C2-11).
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        gc_collect_cycles();
    }

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        return [
            '--drop-views' => $this->shouldDropViews(),
            '--drop-types' => $this->shouldDropTypes(),
            '--seed' => $this->shouldSeed(),
            '--path' => [database_path('migrations'), base_path(self::TEST_MIGRATIONS)],
            '--realpath' => true,
        ];
    }
}
