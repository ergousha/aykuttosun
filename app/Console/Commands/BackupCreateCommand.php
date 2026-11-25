<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Backups\BackupRun;
use App\Support\Backups\BackupRunner;
use App\Support\Backups\BackupStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
use RuntimeException;

/**
 * Yedeği sonuna kadar tek seferde alır (SSH veya yerel deneme). Normalde yedeği zamanlayıcı her gün 03:00'te adım
 * adım alır (routes/console.php "backup"); panelde Yönetim › Yedekler › "Şimdi yedek al" da vardır.
 */
#[Signature('yedek:al')]
#[Description('Veritabanı dökümü ve medya arşiviyle tam yedek alır (app-data/backups)')]
final class BackupCreateCommand extends Command
{
    public function handle(BackupRunner $runner, BackupStore $store): int
    {
        try {
            $run = $runner->runToCompletion(BackupRun::TRIGGER_MANUAL);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($run->phase !== BackupRun::PHASE_DONE) {
            $this->components->error('Yedek alınamadı: '.($run->error ?? 'bilinmeyen hata'));

            return self::FAILURE;
        }

        $backup = $store->named($run->name);
        $this->components->info(sprintf(
            'Yedek alındı: %s (%s; %d tablo, %d medya dosyası).',
            $store->archivePath($run->name),
            Number::fileSize($backup->size ?? $run->tarSize, precision: 1),
            count($run->tables),
            $run->mediaNext - $run->mediaSkipped,
        ));

        return self::SUCCESS;
    }
}
