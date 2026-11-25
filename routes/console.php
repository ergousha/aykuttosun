<?php

declare(strict_types=1);

use App\Support\Backups\BackupScheduler;
use App\Support\Deployment\PostDeploy;
use App\Support\Events\ParticipantAnonymizer;
use App\Support\Trash\TrashBin;
use App\Support\WhatsApp\ScheduledSends;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

/*
| Zamanlanmış işler (TG-ENV-10): sunucuda tek bir cron her dakika `php artisan schedule:run` çalıştırır.
| İşler yalnızca Schedule::call / Schedule::job ile tanımlanır; harici süreç başlatan
| Schedule::command/exec kullanılmaz (TG-ARC-01, TG-ARC-02). Mimari test bunu zorlar
| (tests/Arch/ArchTest.php, tests/Feature/Altyapi/ScheduleTest.php).
*/

// Deploy sonrası adımlar (TG §10.3 adım 5): RELEASE değiştiyse bakım modu, migrate, önbellekler, tam sayfa
// önbelleği. Kuyruktan ÖNCE tanımlıdır (aynı schedule:run içinde önce o çalışır) ve bakım modunda da çalışır
// ki yarıda kalan bir deneme bir sonraki dakikada tamamlanabilsin. Ayrıntı: App\Support\Deployment\PostDeploy.
Schedule::call(static function (PostDeploy $postDeploy): void {
    $postDeploy->run();
})->name('post-deploy')->everyMinute()->withoutOverlapping(PostDeploy::LOCK_SECONDS / 60)->evenInMaintenanceMode();

// Zamanlanmış WhatsApp gönderimleri (TG-APP-17, İG §4.7.4): anı gelen emirler alıcı başına kuyruğa verilir; kuyruk
// hemen ardından aynı çalışmada boşaltılır. Gönderim kapalıyken emirler bekler (App\Support\WhatsApp\ScheduledSends).
Schedule::call(static function (ScheduledSends $sends): void {
    $sends->dispatchDue();
})->name('whatsapp-scheduled-sends')->everyMinute()->withoutOverlapping(5);

// WhatsApp webhook kayıtlarının saklama süresi (90 gün; kişisel veri içermez).
Schedule::call(static function (ScheduledSends $sends): void {
    $sends->pruneWebhookEvents();
})->name('whatsapp-prune-webhooks')->dailyAt('03:40');

// Kuyruk (TG-ARC-02): sürekli çalışan işçi yoktur. Her dakika aynı süreç içinde kuyruk boşalana kadar
// (en çok 50 saniye) işlenir. Artisan::call yeni süreç başlatmaz; Schedule::command başlatırdı.
Schedule::call(static function (): void {
    Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--max-time' => 50,
        '--tries' => 3,
    ]);
})->name('queue-work')->everyMinute()->withoutOverlapping(5);

// Katılımcı verisinin anonimleştirilmesi (TG-SEC-15, docs/kararlar.md K-D1-09): son etkinliğinden
// participants.anonymize_after_months ay (varsayılan 12) geçen kişilerin adı, telefonu ve e-postası silinir; sayısal
// özet kalır. Her gece İstanbul saatiyle 03:15; tekrar çalışması zararsızdır (anonim kişi atlanır). Günlüğe yalnızca
// sayı yazılır (kişisel veri yok).
Schedule::call(static function (ParticipantAnonymizer $anonymizer): void {
    $count = $anonymizer->anonymizeDue();

    if ($count > 0) {
        Log::info('Katılımcı verisi anonimleştirildi (saklama süresi doldu).', ['count' => $count]);
    }
})->name('participant-anonymization')->dailyAt('03:15')->timezone('Europe/Istanbul')->withoutOverlapping(30);
// Yedek (TG-DB-11, docs/kararlar.md K-D3-04): her dakika; süren yedek varsa ilerletir, yoksa İstanbul saatiyle
// 03:00'ten sonra günün yedeğini başlatır. Adım bu sürecin başından en çok 45 sn sonrasına kadar sürer (kuyruk
// süreyi kullandıysa daha kısa); yedek aşamalara bölünmüştür, kalan bir sonraki dakikada sürer (BackupScheduler).
Schedule::call(static function (BackupScheduler $scheduler): void {
    $scheduler->tick();
})->name('backup')->everyMinute()->withoutOverlapping(15);

// Çöp kutusu (TG-DB-10, K-D3-03): saklama süresi (trash.retention_days) dolan kayıtlar model üzerinden kalıcı silinir
// (medya bağları ve dosyalar dahil, denetim kaydıyla). Saatte bir; süre sınırına takılırsa kalanı sonraki saatte.
Schedule::call(static function (TrashBin $trash): void {
    $trash->purgeExpired(deadline: BackupScheduler::deadline());
})->name('trash-purge')->hourlyAt(30)->withoutOverlapping(30);
