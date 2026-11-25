<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Backups\BackupInfo;
use App\Support\Backups\BackupStore;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * GET /panel/yedekler/indir/{yedek} (TG-DB-11): yedeğin Admin'in bilgisayarına indirilmesi (sunucu dışı kopya).
 * "web" grubunda (oturum) ve imzalı, süreli adresle; yalnızca etkin Admin. Dosya PHP belleğine alınmadan parça parça
 * gönderilir (BinaryFileResponse, Range destekli). İndirme anı yedeğin bilgisine ve genel duruma yazılır (7 gün
 * uyarısı) ve denetim kaydına "İndirme" düşer.
 */
final class BackupDownloadController extends Controller
{
    public function __invoke(Request $request, BackupStore $store, AuditLogger $audit, string $yedek): BinaryFileResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isActiveAdmin(), 403);

        $backup = $store->named($yedek);

        abort_if(! $backup instanceof BackupInfo, 404);

        $store->markDownloaded($backup, $user);
        $audit->log(AuditAction::Download, summary: ['backup' => $backup->name], user: $user);

        $response = new BinaryFileResponse($backup->path, 200, [
            'Content-Type' => 'application/x-tar',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $backup->fileName());

        return $response;
    }
}
