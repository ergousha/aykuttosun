<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\SitePages\PageResource;
use App\Filament\Resources\SitePages\Pages\CreatePage;
use App\Filament\Resources\SitePages\Pages\EditPage;
use App\Filament\Resources\SitePages\Pages\ListPages;
use App\Models\ContactChannel;
use App\Models\Page;
use App\Models\Revision;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
});

/**
 * @return array<string, mixed> panel isteklerinde statik CSP sorunları (nonce'suz betik, satır içi işleyici)
 */
function pagesPanelProblems(string $html): array
{
    preg_match('/<script[^>]*\snonce="([^"]+)"/', $html, $nonce);
    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);
    preg_match_all('/<[a-z][^>]*\son[a-z]+\s*=\s*["\'][^>]*>/i', $html, $handlers);

    return [
        ...array_values(array_filter($scripts[0], static fn (string $tag): bool => ! str_contains($tag, 'nonce="'.($nonce[1] ?? '-').'"'))),
        ...$handlers[0],
    ];
}

test('Editör sayfaları yönetir ama iletişim kanallarını yönetemez; kalıcı silme yalnızca Admin', function (): void {
    $general = Page::factory()->create();
    $system = Page::factory()->system(PageTemplate::Contact)->create();
    $inactive = User::factory()->editor()->inactive()->create();

    foreach (['viewAny', 'create', 'deleteAny', 'restoreAny'] as $ability) {
        expect(Gate::forUser($this->editor)->allows($ability, Page::class))->toBeTrue()
            ->and(Gate::forUser($inactive)->allows($ability, Page::class))->toBeFalse();
    }

    expect(Gate::forUser($this->editor)->allows('update', $system))->toBeTrue()
        ->and(Gate::forUser($this->editor)->allows('delete', $general))->toBeTrue()
        ->and(Gate::forUser($this->editor)->allows('restore', $general))->toBeTrue()
        ->and(Gate::forUser($this->editor)->allows('forceDelete', $general))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('forceDelete', $general))->toBeTrue()
        ->and(Gate::forUser($this->editor)->allows('forceDeleteAny', Page::class))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('delete', $system))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('forceDelete', $system))->toBeFalse()
        ->and(Gate::forUser($this->editor)->allows('viewAny', ContactChannel::class))->toBeFalse()
        ->and(Gate::forUser($this->editor)->allows('create', ContactChannel::class))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('viewAny', ContactChannel::class))->toBeTrue();

    $this->get(PageResource::getUrl('index'))->assertOk()->assertSee('Sayfalar')->assertSee('İletişim');
    $this->get(PageResource::getUrl('edit', ['record' => $system]))->assertOk();
    $this->get('/panel/iletisim-kanallari')->assertForbidden();
    $this->get('/panel')->assertOk()->assertSee('Sayfalar')->assertDontSee('İletişim Kanalları');
})->group('TG-APP-01');

test('panel sayfaları açılır; nonce\'suz betik ve satır içi işleyici yoktur', function (): void {
    $pages = [
        Page::factory()->system(PageTemplate::Biography)->create(),
        Page::factory()->system(PageTemplate::Tefekkurilik)->create(),
        Page::factory()->system(PageTemplate::Contact)->create(),
        Page::factory()->system(PageTemplate::AppGuide)->create(),
        Page::factory()->create(),
    ];

    foreach ([$this->editor, $this->admin] as $user) {
        $this->actingAs($user);
        $urls = [PageResource::getUrl('index'), PageResource::getUrl('create'), ...array_map(static fn (Page $page): string => PageResource::getUrl('edit', ['record' => $page]), $pages)];

        foreach ($urls as $url) {
            expect(pagesPanelProblems((string) $this->get($url)->assertOk()->getContent()))->toBe([]);
        }
    }
})->group('TG-SEC-09');

test('panelden genel sayfa ve Tefekkürîlik alt sekmesi oluşturulur; sistem şablonu oluşturulamaz', function (): void {
    Livewire::test(CreatePage::class)
        ->assertFormFieldExists('template')
        ->assertFormFieldExists('body')
        ->assertFormFieldExists('audio')
        ->fillForm([
            'template' => PageTemplate::Biography->value,
            'title' => 'Geçersiz Sistem Sayfası',
        ])
        ->call('create')
        ->assertHasFormErrors(['template']);

    Livewire::test(CreatePage::class)
        ->fillForm([
            'template' => PageTemplate::General->value,
            'title' => 'Bağış ve Destek',
            'subtitle' => 'Okulumuza nasıl destek olabilirsiniz?',
            'status' => ContentStatus::Published->value,
            'body' => [
                ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => 'Gönüllülük']],
                ['type' => BlockType::Paragraph->value, 'data' => ['text' => 'Etkinliklerde **gönüllü** olabilirsiniz.']],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = Page::query()->where('title', 'Bağış ve Destek')->sole();

    expect($page->template)->toBe(PageTemplate::General)
        ->and($page->slug)->toBe('bagis-ve-destek')
        ->and($page->created_by)->toBe($this->editor->id)
        ->and($page->isVisible())->toBeTrue();

    $this->get('/sayfa/bagis-ve-destek')->assertOk()
        ->assertSee('Okulumuza nasıl destek olabilirsiniz?')
        ->assertSee('<h2 id="gonulluluk">Gönüllülük</h2>', false)
        ->assertSee('<strong>gönüllü</strong>', false);

    // Yeni Tefekkürîlik alt sekmesi oluşturma, düzenleme ve silme.
    Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();

    Livewire::test(CreatePage::class)
        ->fillForm([
            'template' => PageTemplate::TefekkurilikAlt->value,
            'title' => 'Tefekkürîlik İlkeleri',
            'nav_label' => 'İlkeler',
            'sort_order' => 15,
            'status' => ContentStatus::Published->value,
            'body' => [
                ['type' => BlockType::Paragraph->value, 'data' => ['text' => 'İhlâs ve **edeb** esastır.']],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $sub = Page::query()->where('title', 'Tefekkürîlik İlkeleri')->sole();

    expect($sub->template)->toBe(PageTemplate::TefekkurilikAlt)
        ->and($sub->slug)->toBe('tefekkurilik-ilkeleri')
        ->and($sub->sort_order)->toBe(15)
        ->and($sub->path())->toBe('/tefekkurilik/tefekkurilik-ilkeleri');

    $this->get('/tefekkurilik/tefekkurilik-ilkeleri')->assertOk()
        ->assertSee('data-test="tefekkurilik-sekmeler"', false)
        ->assertSee('İlkeler')
        ->assertSee('<strong>edeb</strong>', false);

    Livewire::test(EditPage::class, ['record' => $sub->getRouteKey()])
        ->assertFormFieldDoesNotExist('template')
        ->assertFormFieldExists('sort_order')
        ->assertActionVisible('delete')
        ->fillForm(['sort_order' => 25])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($sub->refresh()->sort_order)->toBe(25);
});

test('biyografi alanları panelde ayrı ayrı düzenlenir ve siteye yansır; portre ve ses medya kütüphanesinden', function (): void {
    $page = Page::factory()->system(PageTemplate::Biography)->published()->create();
    $portrait = CreatesMedia::make(MediaType::Image, MediaStatus::Ready);
    $audio = CreatesMedia::make(MediaType::Audio, MediaStatus::Ready, ['duration' => 61]);

    $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertFormFieldExists('fields.lead')
        ->assertFormFieldExists('fields.tags')
        ->assertFormFieldExists('fields.paragraphs')
        ->assertFormFieldExists('fields.quote_text')
        ->assertFormFieldExists('portrait')
        ->assertFormFieldExists('audio')
        ->assertFormFieldDoesNotExist('body')
        ->assertFormFieldIsDisabled('slug')
        ->assertFormSet(['subtitle' => 'Eğitimci · Neyzen · Müzisyen · Araştırmacı · Mutasavvıf'])
        ->assertActionHidden('delete')
        ->assertActionHidden('forceDelete')
        ->assertActionVisible('preview')
        ->assertActionVisible('revisionHistory');

    $component->fillForm([
        'subtitle' => 'Neyzen · Mutasavvıf',
        'fields' => [
            'tags' => ['Ney', 'Kudüm'],
            'lead' => 'Yeni giriş paragrafı.',
            'quote_text' => '“Yeni âyet.”',
            'quote_source' => 'Bakara, 2/152',
            'quote_closing' => 'Yeni kapanış.',
            'knows_about' => ['Ney'],
        ],
        'portrait' => $portrait->id,
        'audio' => $audio->id,
        'slug' => 'degisemez',
    ])
        // Basit tekrarlayıcının form içi durumu {anahtar: {text: değer}}; kayıtta düz liste olur.
        ->set('data.fields.paragraphs', ['p1' => ['text' => 'Birinci paragraf.'], 'p2' => ['text' => 'İkinci paragraf.']])
        ->call('save')
        ->assertHasNoFormErrors();

    $page->refresh();

    expect($page->slug)->toBe('aykut-tosun')
        ->and($page->biography()->toArray())->toBe([
            'tags' => ['Ney', 'Kudüm'],
            'lead' => 'Yeni giriş paragrafı.',
            'paragraphs' => ['Birinci paragraf.', 'İkinci paragraf.'],
            'quote_text' => '“Yeni âyet.”',
            'quote_source' => 'Bakara, 2/152',
            'quote_closing' => 'Yeni kapanış.',
            'knows_about' => ['Ney'],
        ])
        ->and($page->mediaIdsFor(MediaRole::Portrait))->toBe([$portrait->id])
        ->and($page->mediaIdsFor(MediaRole::Audio))->toBe([$audio->id]);

    $this->get('/aykut-tosun')->assertOk()
        ->assertSeeInOrder(['Neyzen · Mutasavvıf', '<picture>', 'Yeni giriş paragrafı.', '<span class="tag">Kudüm</span>', 'data-test="sesli-dinle"', 'Birinci paragraf.', 'İkinci paragraf.', '“Yeni âyet.”', 'Bakara, 2/152', 'Yeni kapanış.'], false);
});

test('Tefekkürîlik sistem sayfası panelde içerik bloklarıyla düzenlenir; adresi sabit kalır ve silinemez', function (): void {
    $page = Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();
    $audio = CreatesMedia::make(MediaType::Audio, MediaStatus::Ready, ['duration' => 90]);

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertFormFieldExists('body')
        ->assertFormFieldExists('audio')
        ->assertFormFieldIsDisabled('slug')
        ->assertFormSet([
            'title' => 'Tefekkürîlik',
            'nav_label' => 'Tefekkürîlik',
        ])
        ->assertActionHidden('delete')
        ->assertActionHidden('forceDelete')
        ->assertActionVisible('preview')
        ->assertActionVisible('revisionHistory')
        ->fillForm([
            'subtitle' => 'İrfan ve tefekkür mektebi.',
            'body' => [
                ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => 'Okulumuz']],
                ['type' => BlockType::Paragraph->value, 'data' => ['text' => 'Güncellenen **Tefekkürîlik** metni.']],
            ],
            'audio' => $audio->id,
            'slug' => 'degisemez',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $page->refresh();

    expect($page->slug)->toBe('tefekkurilik')
        ->and($page->subtitle)->toBe('İrfan ve tefekkür mektebi.')
        ->and($page->mediaIdsFor(MediaRole::Audio))->toBe([$audio->id]);

    $this->get('/tefekkurilik')->assertOk()
        ->assertSeeInOrder([
            '<h1>Tefekkürîlik</h1>',
            '<p>İrfan ve tefekkür mektebi.</p>',
            'data-test="sesli-dinle"',
            '<h2 id="okulumuz">Okulumuz</h2>',
            'Güncellenen <strong>Tefekkürîlik</strong> metni.',
        ], false);
})->group('TG-APP-01', 'TG-APP-07');

test('uygulama rehberi adımları panelde tekrarlayıcıyla düzenlenir ve siteye yansır', function (): void {
    $page = Page::factory()->system(PageTemplate::AppGuide)->published()->create();

    $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertFormFieldExists('fields.platforms.android.steps')
        ->assertFormFieldExists('fields.install_title');

    $state = $component->get('data.fields');
    $state['platforms']['android']['steps'] = [
        'a' => ['text' => 'Chrome’u açın.'],
        'b' => ['text' => 'Menüden [[{dots}Ana ekrana ekle]] seçin.'],
        'c' => ['text' => 'Onaylayın.'],
    ];
    $state['platforms']['ios']['tab'] = 'iPhone';

    $component->set('data.fields', $state)->call('save')->assertHasNoFormErrors();

    expect($page->refresh()->appGuide()->platforms['android']->steps)->toBe(['Chrome’u açın.', 'Menüden [[{dots}Ana ekrana ekle]] seçin.', 'Onaylayın.'])
        ->and($page->appGuide()->platforms['ios']->tab)->toBe('iPhone')
        ->and($page->appGuide()->platforms['desktop']->steps)->toHaveCount(3);

    $this->get('/uygulama')->assertOk()
        ->assertSeeInOrder(['data-os-tab="ios"', 'iPhone</button>', 'data-os-pane="android"', '<li>Chrome’u açın.</li>', '<span class="kbd"><svg', 'Ana ekrana ekle</span> seçin.', '<li>Onaylayın.</li>'], false)
        ->assertDontSee('Samsung Internet');
});

test('uygulama rehberinin data-test adları Türkçedir (bilgisayar), platform anahtarı eski betik için "desktop" kalır', function (): void {
    $page = Page::factory()->system(PageTemplate::AppGuide)->published()->create();

    $panel = (string) $this->get(PageResource::getUrl('edit', ['record' => $page]))->assertOk()->getContent();
    $site = (string) $this->get('/uygulama')->assertOk()->getContent();

    expect($panel)->toContain('data-test="uygulama-adim-bilgisayar"')->not->toContain('uygulama-adim-desktop')
        ->and($site)->toContain('data-test="uygulama-adimlari-bilgisayar"', 'data-os-pane="desktop"')->not->toContain('uygulama-adimlari-desktop');
})->group('TG-TST-10', 'TG-TST-04');

test('iletişim sayfasında yalnızca başlıklar düzenlenir; zorunlu alanlar boş bırakılamaz', function (): void {
    $page = Page::factory()->system(PageTemplate::Contact)->published()->create();

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertFormFieldExists('fields.school_heading')
        ->assertFormFieldDoesNotExist('audio')
        ->fillForm(['fields' => ['school_heading' => '', 'author_heading' => 'Aykut Tosun']])
        ->call('save')
        ->assertHasFormErrors(['fields.school_heading' => 'required'])
        ->fillForm(['title' => 'Bize Ulaşın', 'fields' => ['school_heading' => 'Okul', 'author_heading' => 'Aykut Tosun']])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->get('/iletisim')->assertOk()->assertSee('<h1>Bize Ulaşın</h1>', false)->assertSee('<h2>Okul</h2>', false);
});

test('sürüm geçmişinden önceki biyografi sürümüne dönülür', function (): void {
    $page = Page::factory()->system(PageTemplate::Biography)->published()->create();
    $first = $page->latestRevision();
    $page->update(['fields' => [...$page->fields, 'lead' => 'Hatalı düzenleme']]);

    $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertFormSet(['fields.lead' => 'Hatalı düzenleme']);
    $action = $component->instance()->getAction('revisionHistory');

    expect($action)->toBeInstanceOf(RevisionHistoryAction::class)
        ->and($action->descriptions($page)[$first?->id])->toBe('Şu anki hâlinden farklı: Sayfa alanları.');

    $component->callAction('revisionHistory', data: ['revision' => $first?->id])
        ->assertHasNoActionErrors()
        ->assertFormSet(['fields.lead' => 'Aykut Tosun, eğitimci ve neyzendir.']);

    expect($page->refresh()->biography()->lead)->toBe('Aykut Tosun, eğitimci ve neyzendir.')
        ->and($page->latestRevision()?->event)->toBe(Revision::EVENT_RESTORED);
})->group('TG-APP-04');

test('önizleme işlemi her şablonda imzalı /onizleme/sayfa/{id} adresini açar', function (): void {
    $page = Page::factory()->system(PageTemplate::Contact)->create(['status' => ContentStatus::Draft]);

    $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertActionVisible('preview')
        ->assertActionHidden('openOnSite');
    $url = (string) $component->instance()->getAction('preview')?->getPreviewUrl($page);

    expect($url)->toContain('/onizleme/sayfa/'.$page->id.'?expires=');

    $this->get($url)->assertOk()->assertSee('<h1>İletişim</h1>', false);
})->group('TG-APP-03');

test('liste: sistem sayfaları silinemez ve toplu seçilemez; genel sayfa çöp kutusuna atılır, geri yüklenir, Admin kalıcı siler', function (): void {
    $system = Page::factory()->system(PageTemplate::Biography)->create();
    $general = Page::factory()->create(['title' => 'Geçici Sayfa']);

    Livewire::test(ListPages::class)
        ->assertCanSeeTableRecords([$system, $general])
        ->assertActionHidden(TestAction::make('delete')->table($system))
        ->assertActionVisible(TestAction::make('delete')->table($general))
        ->assertTableColumnFormattedStateSet('template', 'Biyografi', $system)
        ->filterTable('template', PageTemplate::General->value)
        ->assertCanSeeTableRecords([$general])
        ->assertCanNotSeeTableRecords([$system])
        ->resetTableFilters()
        ->selectTableRecords([$system->id, $general->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(Page::query()->whereKey($system->id)->exists())->toBeTrue()
        ->and($general->refresh()->trashed())->toBeTrue();

    Livewire::test(ListPages::class)
        ->filterTable('trashed', false)
        ->assertActionHidden(TestAction::make('forceDelete')->table($general))
        ->callAction(TestAction::make('restore')->table($general));

    expect($general->refresh()->trashed())->toBeFalse();

    $general->delete();
    $this->actingAs($this->admin);

    Livewire::test(ListPages::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('forceDelete')->table($general));

    expect(Page::withTrashed()->find($general->id))->toBeNull();
})->group('TG-APP-01');

test('çöp kutusundaki genel sayfa düzenleme ekranında açılır; geri yükle görünür', function (): void {
    $general = Page::factory()->create();
    $general->delete();

    Livewire::test(EditPage::class, ['record' => $general->getRouteKey()])
        ->assertActionVisible('restore')
        ->assertActionHidden('forceDelete')
        ->assertActionHidden('openOnSite');
})->group('TG-APP-01');
