<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\ImportReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/**
 * Aktarım raporunu komut çıktısına (tablo, hatalar, uyarılar) ve istenirse Markdown dosyasına yazar.
 */
final class ReportPrinter
{
    public static function print(Command $command, ImportReport $report, ?string $markdownPath, string $title): int
    {
        $command->table(ImportReport::headers(), $report->rows());
        $messages = $report->messages();

        foreach ($messages['warnings'] as $warning) {
            $command->warn('  ! '.$warning);
        }

        foreach ($messages['failures'] as $failure) {
            $command->error('  ✗ '.$failure);
        }

        if ($markdownPath !== null && $markdownPath !== '') {
            File::ensureDirectoryExists(dirname($markdownPath));
            File::put($markdownPath, $report->toMarkdown($title, Carbon::now()->setTimezone((string) config('app.display_timezone', 'Europe/Istanbul'))->format('d.m.Y H:i')));
            $command->info('Rapor yazıldı: '.$markdownPath);
        }

        if ($report->ok()) {
            $command->info('Kaynak ve hedef kayıt sayıları tür bazında eşit; içerik ve biçim denetimleri geçti.');

            return Command::SUCCESS;
        }

        $command->error('Aktarım raporu BAŞARISIZ: '.count($messages['failures']).' hata.');

        return Command::FAILURE;
    }
}
