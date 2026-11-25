<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Filesystem\Filesystem;
use JsonException;
use RuntimeException;

/**
 * Yedekten geri yükleme (TG-DB-11 "geri yükleme ayda bir yerel ortamda denenir"; docs/gecis.md "Yedekten geri
 * yükleme"). Saf PHP: arşiv TarReader ile, döküm gzip akışından satır satır okunur, ifadeler tek tek çalıştırılır;
 * medya dosyaları hedef dizine açılır. Sonunda tabloların satır sayıları manifestle karşılaştırılır.
 *
 * Hedef veritabanı boş olmalıdır; değilse $wipe ile önce bütün tabloları silinir. Arşivdeki yollar hedef dizinin
 * dışına çıkamaz ("..", mutlak yol reddedilir).
 */
final readonly class BackupRestorer
{
    public function __construct(
        private DatabaseManager $databases,
        private Filesystem $files,
    ) {}

    public function restore(string $archive, string $connection, ?string $mediaDirectory = null, bool $wipe = false): RestoreReport
    {
        if (! is_file($archive)) {
            throw new RuntimeException('Yedek dosyası bulunamadı.');
        }

        $report = new RestoreReport;
        $report->manifest = $this->manifest($archive);
        $db = $this->databases->connection($connection);

        if (! $db instanceof Connection) {
            throw new RuntimeException('Hedef veritabanı bağlantısı kurulamadı.');
        }

        $this->prepareTarget($db, $wipe);

        $temporary = tempnam(sys_get_temp_dir(), 'yedek-sql-');

        if ($temporary === false) {
            throw new RuntimeException('Geçici dosya oluşturulamadı.');
        }

        try {
            TarReader::each($archive, function (string $name, int $size, \Closure $copy) use ($temporary, $mediaDirectory, $report): void {
                if ($name === BackupRunner::DUMP_FILE) {
                    $target = fopen($temporary, 'wb');

                    if ($target === false) {
                        throw new RuntimeException('Geçici dosya yazılamadı.');
                    }

                    $copy($target);
                    fclose($target);

                    return;
                }

                if ($mediaDirectory !== null && str_starts_with($name, BackupRunner::MEDIA_PREFIX)) {
                    $this->extractMedia($mediaDirectory, substr($name, strlen(BackupRunner::MEDIA_PREFIX)), $copy);
                    $report->mediaFiles++;
                    $report->mediaBytes += $size;
                }
            });

            $report->statements = $this->import($db, $temporary);
        } finally {
            @unlink($temporary);
        }

        $this->verify($db, $report);

        return $report;
    }

    /**
     * @return array<string, mixed>
     */
    public function manifest(string $archive): array
    {
        $json = TarReader::read($archive, BackupRunner::MANIFEST);

        if ($json === null) {
            throw new RuntimeException('Yedekte manifest.json yok; dosya eksik veya yarıda kalmış.');
        }

        try {
            $manifest = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('Yedeğin manifest.json dosyası okunamadı.');
        }

        if (! is_array($manifest) || ($manifest['format'] ?? null) !== BackupRunner::FORMAT) {
            throw new RuntimeException('Yedek biçimi tanınmadı.');
        }

        return $manifest;
    }

    private function prepareTarget(Connection $db, bool $wipe): void
    {
        $tables = $this->tables($db);

        if ($tables === []) {
            return;
        }

        if (! $wipe) {
            throw new RuntimeException('Hedef veritabanı boş değil. Önce boşaltın veya --bosalt seçeneğini kullanın.');
        }

        $schema = $db->getSchemaBuilder();
        $schema->withoutForeignKeyConstraints(static function () use ($schema, $tables): void {
            foreach ($tables as $table) {
                $schema->dropIfExists($table);
            }
        });
    }

    /**
     * gzip'li dökümü ifade ifade çalıştırır: satır ";" ile bitince ifade tamamlanmıştır (mysqldump-php değerlerdeki
     * satır sonlarını kaçışlar; her INSERT tek satırdır). "DELIMITER" yönergesi de desteklenir.
     */
    private function import(Connection $db, string $dump): int
    {
        $handle = gzopen($dump, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Veritabanı dökümü açılamadı.');
        }

        $statements = 0;
        $buffer = '';
        $delimiter = ';';

        try {
            while (! gzeof($handle)) {
                $line = gzgets($handle);

                if ($line === false) {
                    break;
                }

                $trimmed = trim($line);

                if ($buffer === '' && ($trimmed === '' || str_starts_with($trimmed, '-- ') || $trimmed === '--')) {
                    continue;
                }

                if ($buffer === '' && preg_match('/^DELIMITER\s+(\S+)$/i', $trimmed, $match) === 1) {
                    $delimiter = $match[1];

                    continue;
                }

                $buffer .= $line;

                if (str_ends_with($trimmed, $delimiter)) {
                    $statement = trim(substr(rtrim($buffer), 0, -strlen($delimiter)));
                    $buffer = '';

                    if ($statement !== '') {
                        // Döküm ifadeleri olduğu gibi çalıştırılır (parametre yok; kaynak uygulamanın kendi yedeği).
                        $db->getPdo()->exec($statement);
                        $statements++;
                    }
                }
            }
        } finally {
            gzclose($handle);
        }

        if (trim($buffer) !== '') {
            throw new RuntimeException('Veritabanı dökümü yarıda kesilmiş.');
        }

        return $statements;
    }

    /**
     * @param  \Closure(resource): void  $copy
     */
    private function extractMedia(string $directory, string $relative, \Closure $copy): void
    {
        $relative = str_replace('\\', '/', $relative);

        if ($relative === '' || str_starts_with($relative, '/') || preg_match('#(^|/)\.\.(/|$)#', $relative) === 1 || str_contains($relative, "\0")) {
            throw new RuntimeException('Yedekte geçersiz medya yolu.');
        }

        $target = rtrim($directory, '/').'/'.$relative;
        $this->files->ensureDirectoryExists(dirname($target), 0755);
        $handle = fopen($target, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Medya dosyası yazılamadı.');
        }

        try {
            $copy($handle);
        } finally {
            fclose($handle);
        }
    }

    private function verify(Connection $db, RestoreReport $report): void
    {
        $expected = $report->manifest['database']['tables'] ?? [];

        if (! is_array($expected)) {
            return;
        }

        foreach ($expected as $table => $rows) {
            $table = (string) $table;
            $actual = (int) $db->table($table)->count();
            $report->tables[$table] = $actual;

            if (in_array($table, DatabaseDumper::SCHEMA_ONLY, true)) {
                continue;
            }

            if ($actual !== (int) $rows) {
                $report->mismatches[$table] = ['expected' => (int) $rows, 'actual' => $actual];
            }
        }
    }

    /**
     * @return list<string>
     */
    private function tables(Connection $db): array
    {
        $schema = $db->getSchemaBuilder();

        return array_values(array_map(static fn (array $table): string => (string) $table['name'], $schema->getTables($db->getDatabaseName())));
    }
}
