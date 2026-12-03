<?php

declare(strict_types=1);

use App\Domain\Events\EventMedium;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\TefekkurilikPage;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Pages\EventMessagesPage;
use App\Filament\WhatsApp\WhatsAppColumns;
use App\Models\BookSeries;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Page;
use App\Models\TalkSeries;
use App\Models\User;
use Database\Seeders\Modules\SiteShellSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| Erişilebilirlik gerileme testleri (Dalga E3, TG-TST-10, TG-APP-20):
| başlık hiyerarşisi (h1 -> h2), kontrast belirteçleri, dipnot geri dönüş bağlantısı,
| alt sekme menü düğmesi aria-expanded özniteliği ve panel WhatsApp rozeti.
*/

test('ziyaretçi sayfalarında başlık sırası h1 ardından h2 olarak ilerler (atlanan h3 yok)', function (): void {
    config(['page-cache.enabled' => false]);
    $this->seed([RoleSeeder::class, SettingsSeeder::class, SiteShellSeeder::class]);

    TalkSeries::query()->create([
        'title' => 'Mesnevî-i Şerîf Sohbetleri',
        'slug' => 'mesnevi',
        'summary' => 'Özet',
        'description' => ['Açıklama'],
        'spotify_url' => 'https://open.spotify.com/show/test',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);

    Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();
    Page::factory()->published()->create([
        'template' => PageTemplate::TefekkurilikAlt,
        'title' => 'Tefekkürîliğin Sembolü',
        'slug' => 'tefekkuriligin-sembolu',
        'body' => null,
        'sort_order' => 10,
    ]);
    Page::factory()->published()->create([
        'template' => PageTemplate::TefekkurilikAlt,
        'title' => 'Tefekkür Denizi İrfân Okulu',
        'slug' => 'tefekkur-denizi-irfan-okulu',
        'body' => TefekkurilikPage::schoolBody(),
        'sort_order' => 20,
    ]);
    Page::factory()->system(PageTemplate::Contact)->published()->create();
    Page::factory()->system(PageTemplate::AppGuide)->published()->create();
    Event::factory()->published()->startingAt(Carbon::now()->addDays(2))->create([
        'medium' => EventMedium::Zoom,
    ]);
    BookSeries::query()->create([
        'title' => 'İrfan Risaleleri',
        'slug' => 'irfan-risaleleri',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        'sort_order' => 1,
    ]);
    BookSeries::query()->create([
        'title' => 'İlmî ve Tasavvufî Eserler',
        'slug' => 'ilmi-ve-tasavvufi-eserler',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        'sort_order' => 2,
    ]);

    foreach (['/kitaplar', '/kitaplar/ilmi-ve-tasavvufi-eserler', '/yazilar', '/sohbetler', '/podcastler', '/etkinlikler', '/tefekkurilik', '/tefekkurilik/tefekkuriligin-sembolu', '/tefekkurilik/tefekkur-denizi-irfan-okulu', '/iletisim', '/uygulama'] as $path) {
        $html = (string) $this->get($path)->assertOk()->getContent();

        preg_match_all('/<h([1-6])\b/i', $html, $matches);
        $levels = array_map(intval(...), $matches[1]);

        expect($levels)->not->toBeEmpty()
            ->and($levels[0])->toBe(1);

        $previous = 1;
        foreach ($levels as $level) {
            expect($level)->toBeLessThanOrEqual($previous + 1);
            $previous = $level;
        }
    }
})->group('TG-TST-10', 'TG-APP-20');

test('alt sekme menü düğmesi aria-expanded taşır ve ek CSS kuralları kontrast ile dipnot alt çizgisini korur', function (): void {
    config(['page-cache.enabled' => false]);
    $this->seed([RoleSeeder::class, SettingsSeeder::class, SiteShellSeeder::class]);

    $html = (string) $this->get('/')->assertOk()->getContent();
    expect($html)->toMatch('/<button[^>]*id="tabMenu"[^>]*aria-expanded="false"[^>]*aria-controls="drawer"/');

    $extraCss = (string) file_get_contents(resource_path('css/site-extra.css'));
    $sesliCss = (string) file_get_contents(resource_path('css/moduller/sesli-dinle.css'));
    $yazilarCss = (string) file_get_contents(resource_path('css/moduller/yazilar.css'));

    expect($extraCss)
        ->toContain('--gold-text: color-mix(in srgb, var(--gold) 55%, var(--ink));')
        ->toContain('.tabbar .on')
        ->toContain('text-decoration: underline;')
        ->toContain('.fade {')
        ->and($sesliCss)->toContain('color: var(--gold-text);')
        ->and($yazilarCss)->toContain('color: var(--gold-text);');
})->group('TG-TST-10', 'TG-APP-20');

test('WhatsApp gönderimi tablosu gönderilmemiş satırları düşük karşıtlıklı yer tutucu yerine rozetle gösterir', function (): void {
    $this->seed([RoleSeeder::class, SettingsSeeder::class]);
    $admin = User::factory()->admin()->create();
    Filament::setCurrentPanel('panel');
    $this->actingAs($admin);

    $event = Event::factory()->published()->startingAt(Carbon::now()->addDays(2))->create([
        'medium' => EventMedium::Zoom,
    ]);
    EventRegistration::factory()->for($event)->phone(1)->approved()->create();

    $html = Livewire::test(EventMessagesPage::class, ['eventId' => $event->id])
        ->assertSee(WhatsAppColumns::NOT_SENT_LABEL)
        ->html();

    expect($html)
        ->toMatch('/data-test="whatsapp-durumu"[^>]*>(?:(?!<\/td>).)*?fi-badge(?:(?!<\/td>).)*?'.preg_quote(WhatsAppColumns::NOT_SENT_LABEL, '/').'/s')
        ->not->toMatch('/data-test="whatsapp-durumu"[^>]*>(?:(?!<\/td>).)*?fi-ta-placeholder/s');
})->group('TG-TST-10', 'TG-APP-18');
