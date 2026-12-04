<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Operations\OperationSettings;
use App\Filament\Resources\AuditLogs\AuditLogPresenter;
use App\Models\AuditLog;
use App\Models\ScheduledTaskRun;
use App\Support\Operations\ScheduledTaskRuns;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Modules\OperasyonSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

/*
| Zamanlanmış işlerin son çalışması (TG-APP-05 özet; plan §4.11; docs/kararlar.md K-D3-06), yedek zamanlaması,
| operasyon tohumu ve denetim kaydı özetleri.
*/

function namedEvent(string $name): CallbackEvent
{
    return new CallbackEvent(app(CacheEventMutex::class), static fn (): null => null)->name($name);
}

test('adı olan zamanlanmış işin başlama, başarı ve hata anları kaydedilir', function (): void {
    event(new ScheduledTaskStarting(namedEvent('backup')));
    event(new ScheduledTaskFinished(namedEvent('backup'), 1.25));

    $run = app(ScheduledTaskRuns::class)->find('backup');

    expect($run->last_started_at)->not->toBeNull()
        ->and($run->last_succeeded_at)->not->toBeNull()
        ->and($run->last_runtime_ms)->toBe(1250)
        ->and($run->last_failed_at)->toBeNull();

    event(new ScheduledTaskFailed(namedEvent('backup'), new RuntimeException('disk dolu')));

    expect(app(ScheduledTaskRuns::class)->find('backup')->last_error)->toBe('RuntimeException: disk dolu')
        ->and(ScheduledTaskRuns::label('backup'))->toBe('Yedek')
        ->and(ScheduledTaskRuns::label('participants-anonymize'))->toBe('Katılımcı anonimleştirme')
        ->and(ScheduledTaskRuns::label('baska-is'))->toBe('baska-is');

    // routes/console.php'deki her adlı işin Türkçe adı var; kaldırılan WhatsApp işleri zamanlayıcıda yoktur.
    $names = collect(app(Schedule::class)->events())->map(static fn ($event): ?string => $event->description)->filter()->values()->all();
    expect($names)->toContain('participant-anonymization', 'backup', 'trash-purge')
        ->not->toContain('whatsapp-scheduled-sends', 'whatsapp-prune-webhooks')
        ->and(array_diff($names, array_keys(ScheduledTaskRuns::LABELS)))->toBe([]);

    // Adsız iş kaydedilmez.
    event(new ScheduledTaskStarting(new CallbackEvent(app(CacheEventMutex::class), static fn (): null => null)));
    expect(ScheduledTaskRun::query()->count())->toBe(1);
})->group('TG-APP-05');

test('schedule:run gerçek işleri kaydeder', function (): void {
    // İstanbul 02:31: yedek henüz başlamaz (yalnızca adım denetlenir); çöp kutusu temizliği :30'da değil.
    config(['backups.path' => storage_path('framework/testing/yedekler-zamanlayici')]);
    $this->travelTo(CarbonImmutable::parse('2026-11-25 02:31:00', 'Europe/Istanbul'));
    Artisan::call('schedule:run');

    expect(ScheduledTaskRun::query()->pluck('name')->all())->toContain('queue-work', 'backup')
        ->and(glob(storage_path('framework/testing/yedekler-zamanlayici/*.tar')))->toBe([]);
})->group('TG-APP-05', 'TG-ARC-02');

test('yedek her dakika, çakışmadan, süreç başlatmadan zamanlanır', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => $event->description === 'backup');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->getExpression())->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
})->group('TG-DB-11', 'TG-ARC-01');

test('operasyon tohumu varsayılanları yazar, var olanı değiştirmez; DatabaseSeeder çalıştırır', function (): void {
    settings()->set(OperationSettings::TRASH_RETENTION_DAYS, 60);

    $this->seed(OperasyonSeeder::class);
    $this->seed(OperasyonSeeder::class);

    expect(settings(OperationSettings::PAGE_CACHE_ENABLED))->toBeTrue()
        ->and(settings(OperationSettings::TRASH_RETENTION_DAYS))->toBe(60)
        ->and(DatabaseSeeder::moduleSeeders())->toContain(OperasyonSeeder::class);
})->group('TG-DB-10', 'TG-APP-24');

test('denetim kaydında operasyon özetleri Türkçe', function (): void {
    $log = fn (array $summary): AuditLog => tap(new AuditLog, fn (AuditLog $log) => $log->forceFill(['action' => AuditAction::Update, 'summary' => $summary]));

    expect(AuditLogPresenter::summary($log(['settings' => ['page_cache.enabled']])))->toBe('Ayarlar: page_cache.enabled')
        ->and(AuditLogPresenter::summary($log(['backup' => 'aykuttosun-yedek-2026-11-25-030000'])))->toBe('Yedek: aykuttosun-yedek-2026-11-25-030000')
        ->and(AuditLogPresenter::summary($log(['page_cache' => 'cleared'])))->toBe('Sayfa önbelleği temizlendi')
        ->and(AuditAction::Download->getLabel())->toBe('İndirme');
})->group('TG-SEC-06');
