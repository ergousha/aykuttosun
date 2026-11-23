<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Zamanlanmış işler (TG-ENV-10): sunucuda tek bir cron her dakika `php artisan schedule:run` çalıştırır.
| İşler yalnızca Schedule::call / Schedule::job ile tanımlanır; harici süreç başlatan
| Schedule::command/exec kullanılmaz (TG-ARC-01, TG-ARC-02). Mimari test bunu zorlar
| (tests/Arch/ArchTest.php, tests/Feature/Altyapi/ScheduleTest.php).
*/

// Kuyruk (TG-ARC-02): sürekli çalışan işçi yoktur. Her dakika aynı süreç içinde kuyruk boşalana kadar
// (en çok 50 saniye) işlenir. Artisan::call yeni süreç başlatmaz; Schedule::command başlatırdı.
Schedule::call(static function (): void {
    Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--max-time' => 50,
        '--tries' => 3,
    ]);
})->name('queue-work')->everyMinute()->withoutOverlapping(5);
