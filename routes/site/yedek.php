<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\BackupDownloadController;
use App\Support\Backups\BackupDownloads;
use Illuminate\Support\Facades\Route;

/*
| Yedek indirme (TG-DB-11, docs/kararlar.md K-D3-04): Yönetim › Yedekler ekranının "İndir" bağlantısı. Oturumlu
| "web" grubunda, imzalı ve süreli adresle (signed); yetki denetleyicide (yalnızca etkin Admin). Tam sayfa önbelleğine
| girmez (web grubu) ve service worker /panel isteklerini saklamaz (K-BD-07).
*/
Route::middleware(['web', 'signed:relative'])->group(static function (): void {
    Route::get('/panel/yedekler/indir/{yedek}', BackupDownloadController::class)
        ->where('yedek', BackupDownloads::NAME_PATTERN)
        ->name(BackupDownloads::ROUTE);
});
