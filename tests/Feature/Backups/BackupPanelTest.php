<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Filament\Pages\Backups;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Backups\BackupDownloads;
use App\Support\Backups\BackupRun;
use App\Support\Backups\BackupRunner;
use App\Support\Backups\BackupStore;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Backups\BackupTesting;

/*
| Yönetim › Yedekler (TG-DB-11, plan §6): yalnızca Admin; "Şimdi yedek al", imzalı indirme, son indirme anı ve
| 7 gün uyarısı, silme.
*/

uses(BackupTesting::class);

beforeEach(function (): void {
    Storage::fake('media');
    $this->useCommittedDataForBackups();
    Filament::setCurrentPanel('panel');
});

test('Yedekler ekranı yalnızca etkin Admin içindir', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get(Backups::getUrl())->assertOk()->assertSee('data-test="yedekler"', false);
    $this->actingAs(User::factory()->editor()->create())->get(Backups::getUrl())->assertForbidden();
    $this->actingAs(User::factory()->admin()->inactive()->create())->get(Backups::getUrl())->assertForbidden();
})->group('TG-DB-11', 'TG-APP-01');

test('Admin panelden yedek alır; hiç indirilmediyse uyarı görünür', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Backups::class)
        ->assertSee('Yedekler henüz hiç indirilmedi')
        ->assertSee('Henüz yedek yok')
        ->callAction('createBackup')
        ->assertNotified('Yedek alındı');

    $backup = app(BackupStore::class)->latest();

    expect($backup)->not->toBeNull()
        ->and($backup->trigger)->toBe(BackupRun::TRIGGER_MANUAL)
        ->and($backup->createdBy)->toBe($admin->name)
        ->and(AuditLog::query()->where('action', AuditAction::Create)->latest('id')->value('summary'))->toBe(['backup' => $backup->name]);

    Livewire::test(Backups::class)->assertSee($backup->createdAt->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'))->assertSee('İndirilmedi');
})->group('TG-DB-11');

test('indirme imzalı adresle, yalnızca Admin; son indirme kaydedilir ve uyarı kalkar', function (): void {
    $admin = User::factory()->admin()->create();
    $run = app(BackupRunner::class)->runToCompletion();
    $backup = app(BackupStore::class)->named($run->name);
    $url = BackupDownloads::url($backup);

    $this->get($url)->assertForbidden();
    $this->actingAs(User::factory()->editor()->create())->get($url)->assertForbidden();
    $this->actingAs($admin)->get('/panel/yedekler/indir/'.$backup->name)->assertForbidden();

    $response = $this->actingAs($admin)->get($url)->assertOk()
        ->assertHeader('Content-Type', 'application/x-tar')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertDownload($backup->fileName());

    expect($response->baseResponse->getFile()->getPathname())->toBe($backup->path)
        ->and(app(BackupStore::class)->named($run->name)->downloadedBy)->toBe($admin->name)
        ->and(app(BackupStore::class)->lastDownloadedAt())->not->toBeNull()
        ->and(AuditLog::query()->where('action', AuditAction::Download)->sole()->summary)->toBe(['backup' => $backup->name]);

    $this->actingAs($admin);
    Livewire::test(Backups::class)->assertDontSee('henüz hiç indirilmedi')->assertDontSee('7 günden fazla geçti');

    $this->travel(8)->days();
    Livewire::test(Backups::class)->assertSee('Son yedek indirmenin üzerinden 7 günden fazla geçti');
})->group('TG-DB-11', 'TG-SEC-06');

test('süresi dolan imza ve bilinmeyen yedek reddedilir', function (): void {
    $admin = User::factory()->admin()->create();
    $run = app(BackupRunner::class)->runToCompletion();
    $url = BackupDownloads::url(app(BackupStore::class)->named($run->name));

    $this->travel(BackupDownloads::EXPIRES_MINUTES + 1)->minutes();
    $this->actingAs($admin)->get($url)->assertForbidden();

    $this->travelBack();
    app(BackupStore::class)->delete($run->name);
    $this->actingAs($admin)->get($url)->assertNotFound();
})->group('TG-DB-11');

test('Admin yedeği siler; Editör Yedekler ekranındaki işlemleri çağıramaz', function (): void {
    $run = app(BackupRunner::class)->runToCompletion();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(Backups::class)
        ->callTableAction('delete', $run->name)
        ->assertNotified('Yedek silindi');

    expect(app(BackupStore::class)->all())->toBe([]);

    $this->actingAs(User::factory()->editor()->create());
    Livewire::test(Backups::class)->assertForbidden();
})->group('TG-DB-11', 'TG-APP-01');

test('süren yedek ekranda görünür ve Sürdür ile ilerletilir', function (): void {
    app(BackupRunner::class)->start(BackupRun::TRIGGER_SCHEDULED);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(Backups::class)
        ->assertSee('Yedek alınıyor')
        ->assertActionDisabled('createBackup')
        ->callAction('resumeBackup')
        ->assertNotified('Yedek alındı');

    expect(app(BackupStore::class)->all())->toHaveCount(1);
})->group('TG-DB-11');
