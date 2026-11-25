<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Ifsnop\Mysqldump\Mysqldump;
use Illuminate\Contracts\Config\Repository as Config;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Veritabanı dökümü (TG-DB-11, TG-ARC-01: saf PHP, ifsnop/mysqldump-php; mysqldump komutu çağrılmaz).
 *
 * - Tek tutarlı anlık görüntü: START TRANSACTION WITH CONSISTENT SNAPSHOT (single-transaction); tablo kilidi yok.
 * - Döküm gzip'li dosyaya akarak yazılır (satırlar arabelleğe alınmadan okunur; bellek tablo boyutundan bağımsız).
 * - Üretimdeki veritabanı kullanıcısının yetkileriyle geri yüklenebilsin diye (TG-CFG-07: LOCK TABLES yok) dökümde
 *   LOCK TABLES satırı yazılmaz; DROP TABLE IF EXISTS yazılır (geri yükleme tabloları yeniden kurar).
 * - Oturum, önbellek ve kuyruk tablolarının yalnızca yapısı alınır (verisi geçicidir; geri yüklenen ortamda eski
 *   oturumlar açılmasın).
 */
final readonly class DatabaseDumper
{
    /** Yalnızca yapısı dökülen tablolar. */
    public const array SCHEMA_ONLY = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    public function __construct(private Config $config) {}

    /**
     * @return array<string, int> tablo → dökülen satır sayısı
     */
    public function dump(string $target, ?string $connection = null): array
    {
        $settings = $this->connectionSettings($connection);
        $rows = [];

        try {
            $dumper = new Mysqldump(
                $this->dsn($settings),
                (string) ($settings['username'] ?? ''),
                (string) ($settings['password'] ?? ''),
                [
                    'compress' => Mysqldump::GZIP,
                    'default-character-set' => Mysqldump::UTF8MB4,
                    'single-transaction' => true,
                    'lock-tables' => false,
                    'add-locks' => false,
                    'add-drop-table' => true,
                    'skip-definer' => true,
                    'routines' => false,
                    'events' => false,
                    'skip-triggers' => true,
                    'no-data' => self::SCHEMA_ONLY,
                    'hex-blob' => true,
                ],
                [PDO::ATTR_PERSISTENT => false],
            );

            $dumper->setInfoHook(static function (string $object, array $info) use (&$rows): void {
                if ($object === 'table' && is_string($info['name'] ?? null)) {
                    $rows[$info['name']] = (int) ($info['rowCount'] ?? 0);
                }
            });

            $dumper->start($target);
        } catch (Throwable $exception) {
            // Kitaplığın iletisi bağlantı bilgisini içerebilir; ayrıntı günlükte, kullanıcıya sade ileti.
            report($exception);

            throw new RuntimeException('Veritabanı dökümü alınamadı.', $exception->getCode(), previous: $exception);
        }

        ksort($rows);

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionSettings(?string $connection): array
    {
        $name = $connection ?? $this->config->get('database.default');
        $settings = $this->config->get('database.connections.'.(is_string($name) ? $name : ''));

        if (! is_array($settings) || ! in_array($settings['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Yedek yalnızca MySQL/MariaDB veritabanından alınabilir.');
        }

        /** @var array<string, mixed> $settings */
        return $settings;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function dsn(array $settings): string
    {
        $socket = $settings['unix_socket'] ?? '';
        $location = is_string($socket) && $socket !== ''
            ? 'unix_socket='.$socket
            : 'host='.$this->scalar($settings['host'] ?? '127.0.0.1').';port='.$this->scalar($settings['port'] ?? '3306');

        return 'mysql:'.$location.';dbname='.$this->scalar($settings['database'] ?? '');
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
