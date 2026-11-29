<?php

declare(strict_types=1);

namespace App\Support\Health;

use App\Support\Deployment\ReleaseState;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Migrations\Migrator;
use Throwable;

/**
 * /health yanıtının içeriği (TG-ENV-06): yayındaki sürümün commit kimliği, veritabanı bağlantısı ve bekleyen
 * migration olmadığı. Gizli bilgi, hata iletisi, sürüm numarası veya migration adı içermez.
 *
 * Sürüm: deploy (deploy.yml) commit kimliğini uygulama kökündeki RELEASE dosyasına yazar; dosya deploy sonrası
 * adımlarla aynı okuyucudan (App\Support\Deployment\ReleaseState) okunur. Dosya yoksa veya içerik commit
 * kimliği biçiminde değilse "dev" döner.
 */
final readonly class HealthCheck
{
    public function __construct(
        private Application $app,
        private DatabaseManager $db,
        private Migrator $migrator,
        private ReleaseState $releases,
    ) {}

    /**
     * @return array{status: 'ok'|'error', release: string, checks: array{database: 'ok'|'error', migrations: 'ok'|'pending'|'unknown'}}
     */
    public function run(): array
    {
        $database = $this->databaseStatus();
        $migrations = $database === 'ok' ? $this->migrationStatus() : 'unknown';

        return [
            'status' => $database === 'ok' && $migrations === 'ok' ? 'ok' : 'error',
            'release' => $this->release(),
            'checks' => [
                'database' => $database,
                'migrations' => $migrations,
            ],
        ];
    }

    public function release(): string
    {
        $release = $this->releases->currentRelease() ?? '';

        // Yalnızca commit kimliği biçimindeki değer yansıtılır.
        return preg_match('/^[0-9a-f]{7,64}$/i', $release) === 1 ? strtolower($release) : 'dev';
    }

    /**
     * @return 'ok'|'error'
     */
    private function databaseStatus(): string
    {
        try {
            $this->db->connection()->getPdo();
            $this->db->connection()->select('select 1');

            return 'ok';
        } catch (Throwable $exception) {
            report($exception);

            return 'error';
        }
    }

    /**
     * @return 'ok'|'pending'|'unknown'
     */
    private function migrationStatus(): string
    {
        try {
            if (! $this->migrator->repositoryExists()) {
                return 'pending';
            }

            $files = $this->migrator->getMigrationFiles([...$this->migrator->paths(), $this->app->databasePath('migrations')]);
            $ran = $this->migrator->getRepository()->getRan();

            return array_diff(array_keys($files), $ran) === [] ? 'ok' : 'pending';
        } catch (Throwable $exception) {
            report($exception);

            return 'unknown';
        }
    }
}
