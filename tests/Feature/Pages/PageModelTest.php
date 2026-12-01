<?php

declare(strict_types=1);

use App\Domain\Media\MediaRole;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\SystemPageProtected;
use App\Domain\Publishing\ContentStatus;
use App\Models\Page;
use App\Models\Revision;
use App\Support\PageCache\PageCache;
use Database\Seeders\Modules\PageSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

test('sistem sayfasının kısa adı her zaman eski adresidir; değiştirilse de geri yazılır', function (): void {
    $page = Page::factory()->system(PageTemplate::Biography)->create(['slug' => 'baska-adres']);

    expect($page->slug)->toBe('aykut-tosun')
        ->and($page->path())->toBe('/aykut-tosun');

    $page->update(['slug' => 'yeni-biyografi', 'title' => 'Yeni başlık']);

    expect($page->refresh()->slug)->toBe('aykut-tosun')
        ->and($page->title)->toBe('Yeni başlık');
});

test('sistem sayfası şablon başına tektir; şablon sonradan değişmez', function (): void {
    $contact = Page::factory()->system(PageTemplate::Contact)->create();

    expect(fn () => Page::factory()->system(PageTemplate::Contact)->create())
        ->toThrow(ValidationException::class, 'zaten var');

    expect(fn () => $contact->update(['template' => PageTemplate::General]))
        ->toThrow(ValidationException::class, 'şablonu sonradan değiştirilemez');

    $general = Page::factory()->create();

    expect(fn () => $general->update(['template' => PageTemplate::AppGuide]))
        ->toThrow(ValidationException::class);

    expect(Page::query()->ofTemplate(PageTemplate::Contact)->count())->toBe(1)
        ->and($general->refresh()->template)->toBe(PageTemplate::General);
});

test('sistem sayfası çöp kutusuna atılamaz ve kalıcı silinemez; eski adres açık kalır', function (): void {
    $guide = Page::factory()->system(PageTemplate::AppGuide)->published()->create();

    expect(fn () => $guide->delete())->toThrow(SystemPageProtected::class)
        ->and(fn () => $guide->forceDelete())->toThrow(SystemPageProtected::class);

    expect(Page::query()->whereKey($guide->id)->exists())->toBeTrue();

    $this->get('/uygulama')->assertOk()->assertSee('Telefona Uygulama Olarak Ekleyin');
});

test('genel sayfa sistem sayfalarının kısa adını alamaz; Türkçe kısa ad üretilir', function (): void {
    $page = Page::factory()->create(['title' => 'İletişim']);
    $other = Page::factory()->create(['title' => 'Sık Sorulan Sorular', 'slug' => 'aykut-tosun']);
    $reservedTefekkurilik = Page::factory()->create(['title' => 'Tefekkürîlik']);

    expect($page->slug)->toBe('iletisim-2')
        ->and($page->path())->toBe('/sayfa/iletisim-2')
        ->and($other->slug)->toBe('aykut-tosun-2')
        ->and($reservedTefekkurilik->slug)->toBe('tefekkurilik-2')
        ->and(Page::factory()->create(['title' => 'Şükür ve Çile'])->slug)->toBe('sukur-ve-cile');
});

test('şablon alanları tipli nesneden geçirilerek kaydedilir; sistem sayfasının gövdesi, genel sayfanın alanları tutulmaz', function (): void {
    $bio = Page::factory()->system(PageTemplate::Biography)->create([
        'body' => [['type' => 'paragraph', 'data' => ['text' => 'atılır']]],
    ]);
    $bio->update(['fields' => [...$bio->fields, 'tags' => [' Ney ', '', 'Tasavvuf'], 'bilinmeyen' => 'atılır']]);

    $general = Page::factory()->create(['fields' => ['lead' => 'atılır']]);

    expect($bio->refresh()->body)->toBeNull()
        ->and($bio->fields)->not->toHaveKey('bilinmeyen')
        ->and($bio->biography()->tags)->toBe(['Ney', 'Tasavvuf'])
        ->and($general->refresh()->fields)->toBeNull()
        ->and($general->body)->toHaveCount(1)
        ->and($general->templateFields())->toBeNull()
        ->and($bio->navLabel())->toBe('Aykut Tosun')
        ->and(Page::factory()->make(['title' => 'Başlık', 'nav_label' => '  '])->navLabel())->toBe('Başlık');
});

test('yayın durumları: taslak, zamanlanmış ve arşiv ziyaretçiye görünmez; zamanlanmış sayfa saati gelince açılır', function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');

    $draft = Page::factory()->create(['title' => 'Taslak Sayfa']);
    $scheduled = Page::factory()->create(['title' => 'Yarın Açılacak', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::parse('2026-11-25 09:00:00')]);
    $biography = Page::factory()->system(PageTemplate::Biography)->create(['status' => ContentStatus::Archived]);

    $this->get('/sayfa/'.$draft->slug)->assertNotFound();
    $this->get('/sayfa/'.$scheduled->slug)->assertNotFound();
    $this->get('/aykut-tosun')->assertNotFound();

    Carbon::setTestNow('2026-11-25 09:01:00');
    app()->forgetScopedInstances();

    $this->get('/sayfa/'.$scheduled->slug)->assertOk()->assertSee('Yarın Açılacak');

    $biography->update(['status' => ContentStatus::Published]);

    $this->get('/aykut-tosun')->assertOk();
})->group('TG-APP-02');

test('sürüm geçmişi: her düzenleme sürüm yazar; eski sürüme dönmek alanları geri getirir, adres ve durum korunur', function (): void {
    $page = Page::factory()->system(PageTemplate::Biography)->published()->create();
    $first = $page->fields;
    $page->update(['fields' => [...$first, 'lead' => 'Değişmiş giriş'], 'subtitle' => 'Neyzen']);

    expect($page->revisions()->count())->toBe(2);

    $page->restoreRevision($page->revisions()->firstOrFail());

    expect($page->refresh()->biography()->lead)->toBe('Aykut Tosun, eğitimci ve neyzendir.')
        ->and($page->subtitle)->toBe('Eğitimci · Neyzen · Müzisyen · Araştırmacı · Mutasavvıf')
        ->and($page->slug)->toBe('aykut-tosun')
        ->and($page->status)->toBe(ContentStatus::Published)
        ->and($page->revisions()->count())->toBe(3)
        ->and($page->latestRevision()?->event)->toBe(Revision::EVENT_RESTORED)
        ->and($page->latestRevision()?->revisionable_type)->toBe('sayfa');
})->group('TG-APP-04');

test('sayfa kaydedilince, silinince ve geri yüklenince tam sayfa önbelleği boşalır', function (): void {
    $page = Page::factory()->published()->create(['title' => 'Önbellek Sayfası']);
    $cache = app(PageCache::class);

    foreach ([fn () => $page->update(['title' => 'Yeni']), fn () => $page->delete(), fn () => $page->restore()] as $change) {
        $before = $cache->version();
        $change();
        expect($cache->version())->toBeGreaterThan($before);
    }
})->group('TG-APP-24');

test('tohum: dört sistem sayfası ve Tefekkürîlik alt sekmeleri yayında kurulur; ikinci çalıştırma kopya üretmez ve editörün değişikliğini ezmez', function (): void {
    $this->seed(PageSeeder::class);

    $biography = Page::query()->ofTemplate(PageTemplate::Biography)->sole();
    $biography->update(['subtitle' => 'Editörün unvan satırı']);
    $tefekkurilik = Page::query()->ofTemplate(PageTemplate::Tefekkurilik)->sole();
    $tefekkurilik->update(['subtitle' => 'Editörün girişi']);

    $this->seed(PageSeeder::class);

    expect(Page::query()->count())->toBe(6)
        ->and(Page::query()->pluck('slug')->sort()->values()->all())->toBe([
            'aykut-tosun',
            'iletisim',
            'tefekkur-denizi-irfan-okulu',
            'tefekkuriligin-sembolu',
            'tefekkurilik',
            'uygulama',
        ])
        ->and(Page::query()->visible()->count())->toBe(6)
        ->and($biography->refresh()->subtitle)->toBe('Editörün unvan satırı')
        ->and($biography->biography()->paragraphs)->toHaveCount(8)
        ->and($biography->getMedia(MediaRole::Portrait))->toBeEmpty()
        ->and($tefekkurilik->refresh()->subtitle)->toBe('Editörün girişi')
        ->and($tefekkurilik->body)->toHaveCount(3)
        ->and(Page::query()->tefekkurilikTabs()->pluck('slug')->all())->toBe([
            'tefekkurilik',
            'tefekkuriligin-sembolu',
            'tefekkur-denizi-irfan-okulu',
        ])
        ->and(Page::query()->bySlug(PageSeeder::SAMPLE_SLUG)->exists())->toBeFalse();
});

test('Tefekkürîlik alt sekmeleri çoğaltılabilir, sort_order sırasıyla gelir, silinip geri yüklenebilir', function (): void {
    $root = Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();
    $later = Page::factory()->published()->create([
        'template' => PageTemplate::TefekkurilikAlt,
        'title' => 'İkinci Alt Başlık',
        'sort_order' => 30,
    ]);
    $earlier = Page::factory()->published()->create([
        'template' => PageTemplate::TefekkurilikAlt,
        'title' => 'Birinci Alt Başlık',
        'sort_order' => 5,
    ]);

    expect($earlier->isSystem())->toBeFalse()
        ->and($earlier->path())->toBe('/tefekkurilik/birinci-alt-baslik')
        ->and(Page::query()->tefekkurilikTabs()->pluck('id')->all())->toBe([$root->id, $earlier->id, $later->id]);

    $earlier->delete();
    expect($earlier->trashed())->toBeTrue();

    $earlier->restore();
    expect($earlier->refresh()->trashed())->toBeFalse();
})->group('TG-APP-20', 'TG-TST-10');
