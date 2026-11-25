<?php

declare(strict_types=1);

namespace Tests\Support\Backups;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Yedek testleri (TG-DB-11): döküm ayrı bir veritabanı bağlantısıyla alındığından RefreshDatabase işlemindeki
 * satırları göremez. Testin verisi COMMIT edilir; test sonunda bütün tablolar (migrations ve migration'la gelen roles
 * hariç) boşaltılır, geçici yedek dizini ve geri yükleme veritabanı (<test_db>_geri, bin/test kurar) temizlenir.
 */
trait BackupTesting
{
    protected string $backupDirectory = '';

    protected function useCommittedDataForBackups(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }

        $this->backupDirectory = storage_path('framework/testing/yedekler-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->backupDirectory);
        config(['backups.path' => $this->backupDirectory]);

        $this->beforeApplicationDestroyed(function (): void {
            Schema::withoutForeignKeyConstraints(function (): void {
                foreach (Schema::getTables(DB::getDatabaseName()) as $table) {
                    if (! in_array($table['name'], ['migrations', 'roles'], true)) {
                        DB::table($table['name'])->truncate();
                    }
                }
            });

            $this->dropRestoreTables();
            File::deleteDirectory($this->backupDirectory);
        });
    }

    protected function restoreDatabaseName(): string
    {
        return DB::getDatabaseName().'_geri';
    }

    protected function dropRestoreTables(): void
    {
        $connection = 'yedek_test_geri';
        config(['database.connections.'.$connection => [...config('database.connections.'.config('database.default')), 'database' => $this->restoreDatabaseName()]]);
        DB::purge($connection);
        $schema = DB::connection($connection)->getSchemaBuilder();
        $schema->withoutForeignKeyConstraints(function () use ($schema): void {
            foreach ($schema->getTables($this->restoreDatabaseName()) as $table) {
                $schema->dropIfExists($table['name']);
            }
        });
        DB::purge($connection);
    }
}
