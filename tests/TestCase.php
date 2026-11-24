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

    /** Bu kullanımın üzerinde her testten sonra döngüsel çöp toplanır (bayt). */
    private const int COLLECT_GARBAGE_ABOVE = 128 * 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();

        // Testler derlenmiş ön yüz dosyalarına (public/build) veya çalışan Vite sunucusuna bağlı olmasın.
        $this->withoutVite();

        // Testler gerçek dış servise istek atmaz (TG-TST-06); her dış çağrı Http::fake ile taklit edilmelidir.
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // Her test kendi uygulama örneğini kurup bırakır; bu döngüsel çöp PHP'nin otomatik toplama eşiğine kadar
        // birikiyor ve tek süreçte koşan tam takımı üretimdeki 256M sınırına dayatıyordu (docs/kararlar.md K-C7-10).
        if (memory_get_usage() > self::COLLECT_GARBAGE_ABOVE) {
            gc_collect_cycles();
        }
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
