<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Yedek indirme adresi: imzalı ve EXPIRES_MINUTES dakika geçerli (routes/site/yedek.php).
 */
final class BackupDownloads
{
    public const string ROUTE = 'panel.yedek.indir';

    public const string NAME_PATTERN = 'aykuttosun-yedek-[0-9]{4}-[0-9]{2}-[0-9]{2}-[0-9]{6}(?:-[0-9]+)?';

    public const int EXPIRES_MINUTES = 10;

    public static function url(BackupInfo $backup): string
    {
        return URL::temporarySignedRoute(self::ROUTE, Carbon::now()->addMinutes(self::EXPIRES_MINUTES), ['yedek' => $backup->name], absolute: false);
    }
}
