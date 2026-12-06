<?php

declare(strict_types=1);

use App\Domain\Pages\PageTemplate;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Models\ContactChannel;
use App\Models\Page;
use App\Providers\SecurityServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| WhatsApp Business Cloud API temizliği (#63 / K-ED-16; TG-DB-01..03, TG-SEC-07, TG-SEC-16):
| gönderim tabloları, whatsapp.* ayarları, webhook rotaları ve dış izin listesi kayıtları kaldırılmış;
| /iletisim ve /etkinlikler/tevhidhane sayfalarındaki herkese açık ContactChannelType::WhatsApp (wa.me) bağlantısı korunmuştur.
*/

test('WhatsApp Cloud API tabloları, rotaları, yapılandırması ve izin listesi kayıtları kaldırılmıştır', function (): void {
    foreach (['message_templates', 'message_sends', 'message_deliveries', 'webhook_events'] as $table) {
        expect(Schema::hasTable($table))->toBeFalse($table);
    }

    expect(config('services.whatsapp'))->toBeNull()
        ->and(config('services.outbound_allowlist'))->not->toContain('graph.facebook.com')
        ->not->toContain('http://whatsapp-mock:8090')
        ->and(SecurityServiceProvider::RATE_LIMITS)->not->toHaveKey('whatsapp-webhook');

    $this->get('/whatsapp/webhook')->assertNotFound();
    $this->post('/whatsapp/webhook')->assertNotFound();
})->group('TG-DB-03', 'TG-SEC-07', 'TG-SEC-16', 'TG-TST-10');

test('ileri yönlü WhatsApp temizlik migration\'ı eski tabloları, whatsapp.* ayarlarını ve görev kayıtlarını siler', function (): void {
    $path = 'database/migrations/2026_12_04_090000_drop_whatsapp_tables_and_settings.php';
    $tables = ['message_templates', 'message_sends', 'message_deliveries', 'webhook_events'];

    try {
        Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);

        foreach ($tables as $table) {
            expect(Schema::hasTable($table))->toBeTrue($table);
        }

        DB::table('settings')->insert([
            ['key' => 'whatsapp.enabled', 'value' => 'false', 'is_encrypted' => false, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'whatsapp.access_token', 'value' => '"encrypted-placeholder"', 'is_encrypted' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'test.keep_setting', 'value' => '"korunur"', 'is_encrypted' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('scheduled_task_runs')->insert([
            ['name' => 'whatsapp-scheduled-sends', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'whatsapp-prune-webhooks', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'test-keep-task', 'created_at' => now(), 'updated_at' => now()],
        ]);

        Artisan::call('migrate', ['--path' => $path, '--force' => true]);

        foreach ($tables as $table) {
            expect(Schema::hasTable($table))->toBeFalse($table);
        }

        expect(DB::table('settings')->where('key', 'like', 'whatsapp.%')->count())->toBe(0)
            ->and(DB::table('settings')->where('key', 'test.keep_setting')->count())->toBe(1)
            ->and(DB::table('scheduled_task_runs')->whereIn('name', ['whatsapp-scheduled-sends', 'whatsapp-prune-webhooks'])->count())->toBe(0)
            ->and(DB::table('scheduled_task_runs')->where('name', 'test-keep-task')->count())->toBe(1);
    } finally {
        Artisan::call('migrate', ['--path' => $path, '--force' => true]);
        DB::table('settings')->where('key', 'test.keep_setting')->delete();
        DB::table('scheduled_task_runs')->where('name', 'test-keep-task')->delete();
    }
})->group('TG-DB-02', 'TG-DB-03', 'TG-TST-10');

test('/iletisim ve /etkinlikler/tevhidhane sayfalarında herkese açık WhatsApp (wa.me) iletişim bağlantısı korunur', function (): void {
    Page::factory()->system(PageTemplate::Contact)->published()->create();
    ContactChannel::query()->create([
        'group' => ContactGroup::School,
        'type' => ContactChannelType::WhatsApp,
        'label' => 'WhatsApp',
        'handle' => '+90 555 000 00 09',
    ]);

    $this->get('/iletisim')->assertOk()->assertSee('https://wa.me/905550000009', false);
    $this->get('/etkinlikler/tevhidhane')->assertOk()->assertSee('https://wa.me/905550000009', false);
})->group('TG-APP-20', 'TG-TST-10');
