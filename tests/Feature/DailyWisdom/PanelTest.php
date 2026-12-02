<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\ShowcaseReference;
use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Domain\Settings\Settings;
use App\Filament\Actions\PreviewAction;
use App\Filament\Pages\HomeShowcaseSettings;
use App\Filament\Resources\DailyWisdomEntries\DailyWisdomEntryResource;
use App\Filament\Resources\DailyWisdomEntries\Pages\CreateDailyWisdomEntry;
use App\Filament\Resources\DailyWisdomEntries\Pages\ListDailyWisdomEntries;
use App\Filament\Resources\Hadiths\HadithResource;
use App\Filament\Resources\Hadiths\Pages\CreateHadith;
use App\Filament\Resources\Verses\Pages\CreateVerse;
use App\Filament\Resources\Verses\Pages\EditVerse;
use App\Filament\Resources\Verses\Pages\ListVerses;
use App\Filament\Resources\Verses\VerseResource;
use App\Models\AuditLog;
use App\Models\DailyWisdomEntry;
use App\Models\Hadith;
use App\Models\HomeFeaturedItem;
use App\Models\User;
use App\Models\Verse;
use App\Support\Content\ContentModels;
use App\Support\DailyWisdom\HomeShowcase;
use App\Support\DailyWisdom\ShowcaseItems;
use App\Support\DailyWisdom\WisdomCalendar;
use App\Support\PageCache\PageCache;
use App\Support\Site\SiteShell;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\DailyWisdom\WisdomFactory;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-11-24 10:00:00', 'Europe/Istanbul'));
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
});

test('Günlük Hikmet ekranları editöre ve admine açılır, rolsüz/pasif kullanıcıya kapalıdır', function (): void {
    $verse = WisdomFactory::verse();
    $hadith = WisdomFactory::hadith();
    $entry = app(WisdomCalendar::class)->assign(WisdomKind::Verse, $verse->id, '2026-11-24');

    $urls = [
        VerseResource::getUrl('index'), VerseResource::getUrl('create'), VerseResource::getUrl('edit', ['record' => $verse]),
        HadithResource::getUrl('index'), HadithResource::getUrl('create'), HadithResource::getUrl('edit', ['record' => $hadith]),
        DailyWisdomEntryResource::getUrl('index'), DailyWisdomEntryResource::getUrl('create'), DailyWisdomEntryResource::getUrl('edit', ['record' => $entry]),
        HomeShowcaseSettings::getUrl(),
    ];

    foreach ([$this->editor, $this->admin] as $user) {
        $this->actingAs($user);

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }

    $this->actingAs(User::factory()->editor()->create(['is_active' => false]));
    $this->get(VerseResource::getUrl('index'))->assertForbidden();
    $this->get(HomeShowcaseSettings::getUrl())->assertForbidden();
})->group('TG-APP-01');

test('policy: editör ve admin yönetir, kalıcı silme yalnızca admin', function (string $model): void {
    $record = match ($model) {
        Verse::class => WisdomFactory::verse(),
        Hadith::class => WisdomFactory::hadith(),
        DailyWisdomEntry::class => DailyWisdomEntry::query()->create(['date' => '2026-12-01']),
        HomeFeaturedItem::class => HomeFeaturedItem::query()->create(['content_type' => ContentType::Makale, 'content_id' => 1]),
    };

    foreach (['viewAny', 'create', 'reorder', 'deleteAny', 'restoreAny'] as $ability) {
        expect($this->editor->can($ability, $model))->toBeTrue($ability)->and($this->admin->can($ability, $model))->toBeTrue($ability);
    }

    foreach (['view', 'update', 'delete', 'restore'] as $ability) {
        expect($this->editor->can($ability, $record))->toBeTrue($ability)->and($this->admin->can($ability, $record))->toBeTrue($ability);
    }

    expect($this->editor->can('forceDelete', $record))->toBeFalse()
        ->and($this->editor->can('forceDeleteAny', $model))->toBeFalse()
        ->and($this->admin->can('forceDelete', $record))->toBeTrue()
        ->and(User::factory()->editor()->create(['is_active' => false])->can('viewAny', $model))->toBeFalse();
})->with([Verse::class, Hadith::class, DailyWisdomEntry::class, HomeFeaturedItem::class])->group('TG-APP-01');

test('âyet sûre adı, sûre no ve âyet no ayrı alanlarla eklenir; kaynak eski biçimde gösterilir', function (): void {
    $this->actingAs($this->editor);

    Livewire::test(CreateVerse::class)
        ->fillForm(['text' => 'De ki: Hiç bilenlerle bilmeyenler bir olur mu?', 'surah_name' => 'Zümer Sûresi', 'surah_number' => 39, 'ayah' => '9', 'status' => 'published'])
        ->assertSee('Sitede görünecek kaynak: Zümer Sûresi, 39/9')
        ->call('create')
        ->assertHasNoFormErrors();

    $verse = Verse::query()->sole();

    expect($verse->source_label)->toBe('Zümer Sûresi, 39/9')
        ->and($verse->slug)->toBe('zumer-suresi-39-9')
        ->and($verse->created_by)->toBe($this->editor->id)
        ->and($verse->status)->toBe(ContentStatus::Published)
        ->and($verse->search_text)->toContain('zümer suresi 39 9');

    Livewire::test(CreateVerse::class)
        ->fillForm(['text' => 'x', 'surah_name' => 'Bakara Sûresi', 'ayah' => 'yüz', 'surah_number' => 200])
        ->call('create')
        ->assertHasFormErrors(['ayah', 'surah_number']);
})->group('TG-APP-06', 'TG-DB-06');

test('hadis giriş, metin ve kaynak alanlarıyla eklenir', function (): void {
    $this->actingAs($this->editor);

    Livewire::test(CreateHadith::class)
        ->fillForm(['intro' => 'Ebû Hüreyre’den rivayet edildiğine göre:', 'text' => "“Birinci satır\nikinci satır.”", 'source' => 'M4487 Müslim, Akdiye, 15'])
        ->call('create')
        ->assertHasNoFormErrors();

    $hadith = Hadith::query()->sole();

    expect($hadith->text)->toBe("“Birinci satır\nikinci satır.”")
        ->and($hadith->status)->toBe(ContentStatus::Draft)
        ->and($hadith->introExcerpt())->toBe('Ebû Hüreyre’den rivayet edildiğine göre:');
})->group('TG-APP-06');

test('âyet düzenleme sayfasında önizleme, sürüm geçmişi ve geri alma vardır', function (): void {
    $this->actingAs($this->editor);
    $verse = WisdomFactory::verse('İlk meal.');
    $verse->update(['text' => 'İkinci meal.']);

    $page = Livewire::test(EditVerse::class, ['record' => $verse->getRouteKey()])
        ->assertActionVisible('preview')
        ->assertActionVisible('revisionHistory');

    expect(PreviewAction::make()->previewType(ContentType::Ayet)->getPreviewUrl($verse))->toContain('/onizleme/ayet/'.$verse->id.'?');

    $first = $verse->revisions()->first();
    $page->callAction(TestAction::make('revisionHistory'), data: ['revision' => $first->id])->assertHasNoFormErrors();

    expect($verse->refresh()->text)->toBe('İlk meal.')
        ->and($verse->revisions()->count())->toBe(3)
        ->and($verse->revisions()->reorder()->latest('version')->first()->event)->toBe('restored');
})->group('TG-APP-03', 'TG-APP-04');

test('tarihi gelmiş zamanlanmış âyet hem listede hem düzenleme sayfasında Yayında görünür', function (): void {
    $this->actingAs($this->editor);
    $verse = WisdomFactory::verse('Zamanlanmış âyet meali.', 'Bakara Sûresi, 255', [
        'status' => ContentStatus::Scheduled,
        'published_at' => Carbon::now()->addHour(),
    ]);

    $this->travel(2)->hours();

    Livewire::test(ListVerses::class)
        ->assertTableColumnStateSet('status', ContentStatus::Published, $verse);

    Livewire::test(EditVerse::class, ['record' => $verse->getRouteKey()])
        ->assertFormSet(['status' => ContentStatus::Published->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($verse->refresh()->status)->toBe(ContentStatus::Published);
})->group('TG-APP-02', 'TG-TST-10');

test('âyet ve hadis önizlemesi imzalıdır; taslak da önizlenir, çöp kutusundaki 404', function (): void {
    $draft = WisdomFactory::verse('Taslak meal.', 'Bakara Suresi, 255', ['status' => ContentStatus::Draft, 'published_at' => null]);
    $hadith = WisdomFactory::hadith('Önizlenen hadis.');
    $previews = app(PreviewUrl::class);

    $this->get('/onizleme/ayet/'.$draft->id)->assertForbidden();
    $this->get($previews->generate('ayet', $draft->id))
        ->assertOk()
        ->assertSee('Taslak meal.')
        ->assertSee('Bakara Suresi, 255')
        ->assertSee('<meta name="robots" content="noindex,follow">', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get($previews->generate('hadis', $hadith->id))->assertOk()->assertSee('Önizlenen hadis.');
    $this->get($previews->generate('hadis', $draft->id))->assertNotFound();

    $draft->delete();
    $this->get($previews->generate('ayet', $draft->id))->assertNotFound();
})->group('TG-APP-03');

test('âyet listesinden "Günün Âyeti Olarak Ata" takvime yazar', function (): void {
    $this->actingAs($this->editor);
    $verse = WisdomFactory::verse();

    Livewire::test(ListVerses::class)
        ->callTableAction('assignToCalendar', $verse, data: ['date' => '2026-11-30'])
        ->assertHasNoTableActionErrors()
        ->assertNotified();

    expect(DailyWisdomEntry::query()->whereDate('date', '2026-11-30')->value('verse_id'))->toBe($verse->id);
})->group('TG-APP-06');

test('takvim: aynı gün iki kez eklenemez; toplu planlama seçim sırasıyla boş günleri doldurur', function (): void {
    $this->actingAs($this->editor);
    [$a, $b, $c] = [WisdomFactory::saying('A sözü.'), WisdomFactory::saying('B sözü.'), WisdomFactory::saying('C sözü.')];
    app(WisdomCalendar::class)->assign(WisdomKind::Saying, $a->id, '2026-12-02');

    Livewire::test(CreateDailyWisdomEntry::class)
        ->fillForm(['date' => '2026-12-02', 'saying_id' => $b->id])
        ->call('create')
        ->assertHasFormErrors(['date' => 'unique']);

    Livewire::test(ListDailyWisdomEntries::class)
        ->assertSee('Bugün (24.11.2026) ana sayfada')
        ->callAction('plan', data: ['kind' => 'soz', 'start' => '2026-12-01', 'days' => 7, 'ids' => [$c->id, $b->id], 'overwrite' => false])
        ->assertNotified('2 gün planlandı');

    expect(DailyWisdomEntry::query()->orderBy('date')->get()->mapWithKeys(fn (DailyWisdomEntry $entry): array => [$entry->dateString() => $entry->saying_id])->all())
        ->toBe(['2026-12-01' => $c->id, '2026-12-02' => $a->id, '2026-12-03' => $b->id]);

    expect(app(WisdomCalendar::class)->plan(WisdomKind::Saying, [$c->id], '2026-12-02', 1, overwrite: true))->toBe(1)
        ->and(DailyWisdomEntry::query()->whereDate('date', '2026-12-02')->value('saying_id'))->toBe($c->id)
        ->and(app(WisdomCalendar::class)->plan(WisdomKind::Saying, [], '2026-12-02', 3))->toBe(0);
})->group('TG-APP-06');

test('takvim listesi varsayılan olarak bugünden başlar ve tarih aralığıyla süzülür', function (): void {
    $this->actingAs($this->editor);
    $verse = WisdomFactory::verse();
    $past = app(WisdomCalendar::class)->assign(WisdomKind::Verse, $verse->id, '2026-11-01');
    $today = app(WisdomCalendar::class)->assign(WisdomKind::Verse, $verse->id, '2026-11-24');
    $later = app(WisdomCalendar::class)->assign(WisdomKind::Verse, $verse->id, '2026-12-20');

    Livewire::test(ListDailyWisdomEntries::class)
        ->assertCanSeeTableRecords([$today, $later])
        ->assertCanNotSeeTableRecords([$past])
        ->filterTable('range', ['from' => '2026-10-01', 'until' => '2026-11-30'])
        ->assertCanSeeTableRecords([$past, $today])
        ->assertCanNotSeeTableRecords([$later]);
})->group('TG-APP-06');

test('takvim satırı kaydedilince önbellek yenilenir; ileri gün için o günün gece yarısı işlenir', function (): void {
    $version = app(PageCache::class)->version();
    $entry = DailyWisdomEntry::query()->create(['date' => '2026-12-05']);

    expect(app(PageCache::class)->version())->toBeGreaterThan($version)
        ->and(app(PageCache::class)->scheduledTimes())->toContain(Carbon::parse('2026-12-05 00:00', 'Europe/Istanbul')->getTimestamp())
        ->and($entry->isEmpty())->toBeTrue();
})->group('TG-APP-24');

test('ana sayfa vitrini: özdeyiş, düğmeler ve öne çıkarmalar kaydedilir ve ana sayfada görünür', function (): void {
    app(ContentModels::class)->use(ContentType::Makale, TestArticle::class);
    $article = TestArticle::query()->create(['title' => 'Tevbe ve Rahmet', 'summary' => 'İlâhî rahmet üzerine.', 'status' => ContentStatus::Published]);
    $this->actingAs($this->editor);

    Livewire::test(HomeShowcaseSettings::class)
        ->assertSet('data.motto', SiteShell::DEFAULTS[SiteShell::MOTTO])
        ->assertDontSee('Kardeş site')
        ->set('data.motto', 'Vitrinden gelen özdeyiş.')
        ->set('data.ctas', [
            ['label' => 'Sözler', 'url' => '/sozler', 'icon' => 'quote', 'style' => 'gold'],
            ['label' => 'Kötü', 'url' => 'javascript:alert(1)', 'icon' => null, 'style' => 'plain'],
        ])
        ->call('save')
        ->assertHasFormErrors(['ctas.1.url']);

    Livewire::test(HomeShowcaseSettings::class)
        ->set('data.motto', 'Vitrinden gelen özdeyiş.')
        ->set('data.ctas', [['label' => 'Sözler', 'url' => '/sozler', 'icon' => 'quote', 'style' => 'gold']])
        ->set('data.featured', [['type' => 'makale', 'item' => 'makale:'.$article->id]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Ana sayfa vitrini kaydedildi');

    expect(settings(SiteShell::MOTTO))->toBe('Vitrinden gelen özdeyiş.')
        ->and(HomeFeaturedItem::query()->sole()->reference()->key())->toBe('makale:'.$article->id)
        ->and(AuditLog::query()->where('action', AuditAction::Update->value)->latest('id')->value('summary'))
        ->toMatchArray(['featured' => ['makale:'.$article->id]]);

    auth()->logout();

    $this->get('/')
        ->assertSee('“Vitrinden gelen özdeyiş.”', false)
        ->assertSee('href="/sozler"', false)
        ->assertSee('Tevbe ve Rahmet')
        ->assertSee('href="/makale/'.$article->slug.'"', false)
        ->assertSee('İlâhî rahmet üzerine.')
        ->assertDontSee('data-test="kardes-site"', false)
        ->assertDontSee('Sohbetleri İzle');
})->group('TG-APP-06', 'TG-APP-24');

test('vitrin: güvensiz düğme adresi ziyaretçiye çizilmez', function (): void {
    app(Settings::class)->set(HomeShowcase::CTAS, [['label' => 'X', 'url' => '//kotu.example', 'style' => 'gold'], ['label' => 'Dış', 'url' => 'https://example.org/', 'style' => 'plain']]);

    $html = (string) $this->get('/')->getContent();

    expect($html)->not->toContain('javascript:')
        ->not->toContain('//kotu.example')
        ->not->toContain('data-test="kardes-site"')
        ->toMatch('#href="https://example.org/"\s+target="_blank" rel="noopener"\s+data-test="vitrin-dugmesi"#');
})->group('TG-APP-06');

test('kardeş site ayar temizleme migrationı eski anahtarları siler ve idempotent çalışır', function (): void {
    $settings = app(Settings::class);
    $settings->set('home.partner', ['visible' => true, 'title' => 'Tefekkür Denizi']);
    $settings->set('brand.partner_logo', '/icons/tefekkur-denizi-yatay.png');

    $migration = require database_path('migrations/2026_11_29_190000_remove_partner_settings.php');
    $migration->up();
    $migration->up();
    $settings->flush();

    expect($settings->has('home.partner'))->toBeFalse()
        ->and($settings->has('brand.partner_logo'))->toBeFalse();
})->group('TG-APP-06', 'TG-DB-03');

test('okuma köşesi: silinen, görünmeyen ve modülü olmayan başvurular sessizce atlanır; türler tek sorguyla yüklenir', function (): void {
    app(ContentModels::class)->use(ContentType::Makale, TestArticle::class);
    app(ContentModels::class)->use(ContentType::Deneme, TestArticle::class);
    $visible = collect(range(1, 3))->map(fn (int $i) => TestArticle::query()->create(['title' => 'Görünen '.$i, 'status' => ContentStatus::Published]));
    $draft = TestArticle::query()->create(['title' => 'Taslak yazı']);
    $deleted = TestArticle::query()->create(['title' => 'Silinen yazı', 'status' => ContentStatus::Published]);
    $deleted->delete();

    $order = 1;
    foreach ([['makale', $visible[2]->id], ['makale', $draft->id], ['siir', 5], ['makale', 99999], ['deneme', $visible[0]->id], ['makale', $deleted->id], ['makale', $visible[1]->id]] as [$type, $id]) {
        HomeFeaturedItem::query()->create(['content_type' => $type, 'content_id' => $id, 'sort_order' => $order++]);
    }

    app(PageCache::class)->invalidate();
    DB::enableQueryLog();
    $html = (string) $this->get('/')->assertOk()->getContent();
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from `test_articles`'))->count();
    DB::disableQueryLog();

    preg_match_all('/data-test="okuma-kosesi-karti">\s*<span class="eyebrow">([^<]+)<\/span>\s*<h3>([^<]+)<\/h3>/', $html, $cards, PREG_SET_ORDER);

    expect(array_map(fn (array $card): string => $card[1].': '.$card[2], $cards))->toBe(['Makale: Görünen 3', 'Deneme: Görünen 1', 'Makale: Görünen 2'])
        ->and($queries)->toBe(2);
})->group('TG-APP-06');

test('öne çıkarma yoksa okuma köşesi en yeni yazıyı gösterir (eski site)', function (): void {
    app(ContentModels::class)->use(ContentType::Makale, TestArticle::class);
    TestArticle::query()->create(['title' => 'Eski makale', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDays(3)]);
    TestArticle::query()->create(['title' => 'Yeni makale', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);

    $this->get('/')->assertSee('Yeni makale')->assertDontSee('Eski makale');
})->group('TG-APP-06');

test('vitrin sayfası öne çıkarılacak içeriği türüne göre arar ve adını gösterir', function (): void {
    app(ContentModels::class)->use(ContentType::Makale, TestArticle::class);
    $article = TestArticle::query()->create(['title' => 'Sabır ve Şükür']);
    $items = app(ShowcaseItems::class);

    expect($items->availableTypes())->toMatchArray(['makale' => 'Makale', 'deneme' => 'Deneme'])
        ->and($items->searchOptions(ContentType::Makale, ''))->toBe(['makale:'.$article->id => 'Sabır ve Şükür'])
        ->and($items->searchOptions(ContentType::Siir, 'x'))->toBe([])
        ->and($items->label(new ShowcaseReference(ContentType::Makale, $article->id)))->toBe('Makale: Sabır ve Şükür')
        ->and($items->label(new ShowcaseReference(ContentType::Makale, 999)))->toBe('Makale: (bulunamadı #999)');
});
