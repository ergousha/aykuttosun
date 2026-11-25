<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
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

        // Hiçbir test gerçek yedek deposuna (storage/backups) yazmaz: schedule:run çağıran bir test İstanbul 03:00'ten
        // sonraki bir saatte gerçek "backup" işini de çalıştırır; yedek test başına geçici dizine gider ve silinir
        // (docs/kararlar.md K-DD-03). BackupTesting kendi dizinini ayrıca kurar.
        $backups = storage_path('framework/testing/yedekler-'.bin2hex(random_bytes(4)));
        config(['backups.path' => $backups]);
        $this->beforeApplicationDestroyed(static function () use ($backups): void {
            File::deleteDirectory($backups);
        });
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
