<?php

declare(strict_types=1);

namespace Tests\Senaryo;

use App\Domain\Audit\AuditLogger;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\DatabaseManager;
use RuntimeException;

/**
 * Senaryo veritabanını sıfırlar (TG-TST-05): migrations dışındaki tüm tabloların satırları silinir, önbellek
 * (saat, ayarlar, tam sayfa önbelleği, giriş denemeleri) temizlenir ve başvuru verisi (roller, ayarlar)
 * yeniden tohumlanır. Şema korunur; migration'lar senaryo çalıştırması başında bir kez koşar (bin/senaryo).
 *
 * TRUNCATE yerine DELETE kullanılır: TRUNCATE MariaDB'de örtük commit yapar ve Pest testlerindeki
 * RefreshDatabase işlemini bozar. Otomatik artan kimlikler sıfırlanmaz; senaryolar kimliğe güvenmez.
 */
final readonly class ScenarioDatabase
{
    /** Yalnızca bu öneklerle başlayan veritabanları sıfırlanabilir (yanlış ortamda veri kaybını önler). */
    public const array ALLOWED_PREFIXES = ['senaryo_', 'test_'];

    public function __construct(
        private DatabaseManager $db,
        private CacheFactory $cache,
        private Config $config,
    ) {}

    public function databaseName(): string
    {
        $name = $this->db->connection()->getDatabaseName();

        return is_string($name) ? $name : '';
    }

    public function assertResettable(): void
    {
        $name = $this->databaseName();

        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return;
            }
        }

        throw new RuntimeException(sprintf(
            'Senaryo veritabanı "%s" sıfırlanmaz: adı %s ile başlamalıdır.',
            $name,
            implode(' veya ', self::ALLOWED_PREFIXES),
        ));
    }

    public function reset(): void
    {
        $this->assertResettable();

        $connection = $this->db->connection();
        $schema = $connection->getSchemaBuilder();

        $schema->withoutForeignKeyConstraints(function () use ($connection, $schema): void {
            foreach ($schema->getTables($connection->getDatabaseName()) as $table) {
                if ($table['name'] !== 'migrations') {
                    $connection->table($table['name'])->delete();
                }
            }
        });

        $this->cache->store()->flush();

        $pageCacheStore = $this->config->get('page-cache.store');
        $this->cache->store(is_string($pageCacheStore) ? $pageCacheStore : null)->flush();

        AuditLogger::withoutLogging(function (): void {
            foreach ([RoleSeeder::class, SettingsSeeder::class] as $seeder) {
                app($seeder)->setContainer(app())->__invoke();
            }
        });
    }
}
