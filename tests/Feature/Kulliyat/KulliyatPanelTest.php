<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\TocEntry;
use App\Domain\Content\ContentType;
use App\Domain\Kulliyat\BookSections;
use App\Domain\Kulliyat\KulliyatCatalog;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Books\BookResource;
use App\Filament\Resources\Books\Pages\CreateBook;
use App\Filament\Resources\Books\Pages\EditBook;
use App\Filament\Resources\Books\Pages\EditBookSection;
use App\Filament\Resources\Books\Pages\ListBooks;
use App\Filament\Resources\BookSeries\BookSeriesResource;
use App\Filament\Resources\BookSeries\Pages\CreateBookSeries;
use App\Filament\Resources\BookSeries\Pages\EditBookSeries;
use App\Filament\Resources\BookSeries\Pages\ListBookSeries;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\User;
use App\Support\PageCache\PageCache;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Kulliyat\KulliyatFixtures;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
});

test('Külliyat menü grubunda Seriler ve Eserler ekranları Editör ve Admin için açılır', function (User $user): void {
    $this->actingAs($user);
    $book = KulliyatFixtures::book();

    expect(BookSeriesResource::getNavigationGroup())->toBe(NavigationGroup::Collection)
        ->and(BookResource::getNavigationGroup())->toBe(NavigationGroup::Collection)
        ->and(BookSeriesResource::getNavigationLabel())->toBe('Seriler')
        ->and(BookResource::getNavigationLabel())->toBe('Eserler');

    $this->get(BookSeriesResource::getUrl('index'))->assertOk()->assertSee('İrfan Risaleleri');
    $this->get(BookSeriesResource::getUrl('create'))->assertOk();
    $this->get(BookSeriesResource::getUrl('edit', ['record' => $book->series]))->assertOk()->assertSee('Sürüm geçmişi');
    $this->get(BookResource::getUrl('index'))->assertOk()->assertSee('İhsan')->assertSee('PDF\'ten bölümlü taslak');
    $this->get(BookResource::getUrl('create'))->assertOk()->assertSee('Seri sıra no');
    $this->get(BookResource::getUrl('edit', ['record' => $book]))->assertOk()->assertSee('Bölüm ekle')->assertSee('Giriş');
    $this->get(BookResource::getUrl('section', ['record' => $book, 'section' => 0]))->assertOk()->assertSee('Bölüm metni');
})->with([
    'editör' => fn (): User => User::factory()->editor()->create(),
    'yönetici' => fn (): User => User::factory()->admin()->create(),
])->group('TG-APP-01');

test('panel kullanıcısı olmayan veya pasif hesap ekranlara erişemez', function (): void {
    $book = KulliyatFixtures::book();
    $this->actingAs(User::factory()->editor()->create(['is_active' => false]));

    $this->get(BookResource::getUrl('index'))->assertForbidden();
    $this->get(BookSeriesResource::getUrl('edit', ['record' => $book->series]))->assertForbidden();
})->group('TG-APP-01');

test('yeni eser formu ilk seriyi ve sıradaki numarayı önerir; seri değişince numara yeniden önerilir', function (): void {
    $series = KulliyatFixtures::series();
    $other = KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler']);
    KulliyatFixtures::book($series, ['title' => 'İnsan']);
    KulliyatFixtures::book($series, ['title' => 'Hakiki Tevhid']);

    Livewire::test(CreateBook::class)
        ->assertFormSet(['series_id' => $series->id, 'series_number' => 3])
        ->fillForm(['series_id' => $other->id])
        ->assertFormSet(['series_number' => 1])
        ->fillForm(['series_id' => $series->id, 'title' => 'İhsan', 'subtitle' => 'Allah\'ı Görüyormuşçasına Yaşamak', 'status' => 'published'])
        ->assertFormSet(['series_number' => 3])
        ->call('create')
        ->assertHasNoFormErrors();

    $book = Book::query()->where('title', 'İhsan')->sole();

    expect($book->series_number)->toBe(3)
        ->and($book->slug)->toBe('ihsan')
        ->and($book->status)->toBe(ContentStatus::Published)
        ->and($book->created_by)->toBe($this->editor->id);
})->group('TG-APP-07');

test('seride dolu numara (çöp kutusundakiler dahil) Türkçe iletiyle reddedilir', function (): void {
    $series = KulliyatFixtures::series();
    KulliyatFixtures::book($series, ['title' => 'İnsan']);
    KulliyatFixtures::book($series, ['title' => 'Silinen'])->delete();
    $third = KulliyatFixtures::book($series, ['title' => 'İhsan']);

    Livewire::test(CreateBook::class)
        ->fillForm(['series_id' => $series->id, 'series_number' => 2, 'title' => 'Kopya'])
        ->call('create')
        ->assertHasFormErrors(['series_number'])
        ->assertSee('Bu seride 2 numaralı bir eser zaten var');

    Livewire::test(EditBook::class, ['record' => $third->getRouteKey()])
        ->fillForm(['series_number' => 3, 'title' => 'İhsan (düzeltilmiş)'])
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::test(CreateBook::class)
        ->fillForm(['series_id' => $series->id, 'series_number' => 0, 'title' => 'Sıfır'])
        ->call('create')
        ->assertHasFormErrors(['series_number']);

    expect(Book::query()->where('title', 'Kopya')->exists())->toBeFalse()
        ->and($third->refresh()->title)->toBe('İhsan (düzeltilmiş)');
})->group('TG-APP-07');

test('kapak, PDF ve ses medya seçicilerle bağlanır; yayın kuralı ihlali alanın altında görünür', function (): void {
    $book = KulliyatFixtures::book();
    $cover = CreatesMedia::make(MediaType::Image);
    $pdf = CreatesMedia::make(MediaType::Pdf);
    $audio = CreatesMedia::make(MediaType::Audio);

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
        ->fillForm(['cover' => $cover->id, 'pdf' => $pdf->id, 'audio' => $audio->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($book->mediaIdsFor(MediaRole::Cover))->toBe([$cover->id])
        ->and($book->mediaIdsFor(MediaRole::Pdf))->toBe([$pdf->id])
        ->and($book->mediaIdsFor(MediaRole::Audio))->toBe([$audio->id]);

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
        ->fillForm(['status' => 'scheduled', 'published_at' => Carbon::now()->subDay()])
        ->call('save')
        ->assertHasFormErrors(['published_at']);
})->group('TG-APP-02', 'TG-APP-21');

test('"Bölüm ekle" metnin sonuna bölüm başlığı ve paragraf ekler, kaydeder ve bölüm sayfasını açar', function (): void {
    $book = KulliyatFixtures::book();
    $version = app(PageCache::class)->version();

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
        ->assertActionVisible('addSection')
        ->callAction('addSection', data: ['heading' => 'Kaynakça', 'text' => 'Kur\'ân-ı Kerîm'])
        ->assertHasNoActionErrors()
        ->assertNotified('Bölüm eklendi: Kaynakça')
        ->assertRedirect(BookResource::getUrl('section', ['record' => $book, 'section' => 3]));

    $book->refresh();

    expect(array_map(static fn (TocEntry $entry): string => $entry->text, $book->tableOfContents()))->toBe(['Giriş', '1. İmanın Ufku: İhsan', 'Son Söz', 'Kaynakça'])
        ->and(array_slice($book->body ?? [], -2))->toBe([
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Kaynakça']],
            ['type' => 'paragraph', 'data' => ['text' => 'Kur\'ân-ı Kerîm']],
        ])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version)
        ->and($book->latestRevision()?->version)->toBe(2);

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
        ->callAction('addSection', data: ['heading' => ''])
        ->assertHasActionErrors(['heading' => 'required']);
})->group('TG-APP-12');

test('düzenleme sayfası bölümleri listeler; bölüm sayfası yalnızca o bölümü düzenler (TG-APP-07 blokları)', function (): void {
    $book = KulliyatFixtures::book(attributes: ['body' => [
        ['type' => 'paragraph', 'data' => ['text' => 'Takdim.']],
        ...KulliyatFixtures::body(),
    ]]);

    $this->get(BookResource::getUrl('edit', ['record' => $book]))->assertOk()
        ->assertSee('data-test="eser-icindekiler"', false)
        ->assertSee('Giriş (başlıksız)')
        ->assertSee(BookResource::getUrl('section', ['record' => $book, 'section' => 2]), false);
    $this->get(BookResource::getUrl('section', ['record' => $book, 'section' => 2]))->assertOk()->assertSee('Bölüm: 1. İmanın Ufku: İhsan');
    $this->get(BookResource::getUrl('section', ['record' => $book, 'section' => 9]))->assertNotFound();

    Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 2])
        ->assertFormSet(['heading' => '1. İmanın Ufku: İhsan'])
        ->fillForm([
            'heading' => '1. İmanın Ufku',
            'blocks' => [
                ['type' => 'quote', 'data' => ['text' => 'Kulluk etmendir.', 'source' => 'Müslim, Îmân, 1']],
                ['type' => 'couplet', 'data' => ['text' => "Birinci mısra\nİkinci mısra"]],
                ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Yeni bölüm']],
                ['type' => 'list', 'data' => ['style' => 'ordered', 'items' => [['text' => 'Bir'], ['text' => 'İki']]]],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $book->refresh();

    expect(array_column(BookSections::split($book->body), 'title'))->toBe([null, 'Giriş', '1. İmanın Ufku', 'Yeni bölüm', 'Son Söz'])
        ->and(BookSections::split($book->body)[1]['blocks'])->toBe(array_slice(KulliyatFixtures::body(), 1, 2))
        ->and($book->renderedBody())->toContain('<cite>Müslim, Îmân, 1</cite>')
        ->and($book->renderedBody())->toContain('<ol class="r-list r-list-ol">');

    Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 0])
        ->assertFormFieldHidden('heading')
        ->fillForm(['blocks' => [['type' => 'paragraph', 'data' => ['text' => 'Yeni takdim.']]]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($book->refresh()->body[0] ?? null)->toBe(['type' => 'paragraph', 'data' => ['text' => 'Yeni takdim.']]);

    Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 1])
        ->fillForm(['heading' => ''])
        ->call('save')
        ->assertHasFormErrors(['heading' => 'required']);
})->group('TG-APP-07', 'TG-APP-12');

test('bölüm başka yerden değiştiyse kayıt yazılmaz; bölüm taşınır ve silinir', function (): void {
    $book = KulliyatFixtures::book();
    $page = Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 1])
        ->fillForm(['heading' => 'Benim değişikliğim']);

    $book->update(['body' => BookSections::replace($book->body, 1, 'Başkasının değişikliği', [])]);

    $page->call('save')->assertNotified('Bölüm bu arada değişti');
    expect(array_column(BookSections::split($book->refresh()->body), 'title'))->toBe(['Giriş', 'Başkasının değişikliği', 'Son Söz']);

    Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 0])
        ->assertActionHidden('moveUp')
        ->callAction('moveDown')
        ->assertRedirect(BookResource::getUrl('section', ['record' => $book, 'section' => 1]));

    expect(array_column(BookSections::split($book->refresh()->body), 'title'))->toBe(['Başkasının değişikliği', 'Giriş', 'Son Söz']);

    Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 2])
        ->assertActionHidden('moveDown')
        ->callAction('moveUp')
        ->assertRedirect(BookResource::getUrl('section', ['record' => $book, 'section' => 1]));

    Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 1])
        ->assertActionVisible('preview')
        ->callAction('deleteSection')
        ->assertRedirect(BookResource::getUrl('edit', ['record' => $book]));

    expect(array_column(BookSections::split($book->refresh()->body), 'title'))->toBe(['Başkasının değişikliği', 'Giriş'])
        ->and($book->latestRevision()?->version)->toBeGreaterThan(3);
})->group('TG-APP-12', 'TG-APP-04');

test('bölüm başka yerden taşındıysa taşıma ve silme eski sıra numarasıyla yanlış bölüme uygulanmaz', function (): void {
    $book = KulliyatFixtures::book();
    $admin = Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 1]);
    $other = Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 1]);

    // Başka bir editör aynı bölümü aşağı taşır: 1 numaralı sırada artık "Son Söz" vardır.
    $book->update(['body' => BookSections::move($book->body, 1, 1)]);
    $titles = array_column(BookSections::split($book->refresh()->body), 'title');

    $admin->assertActionExists('deleteSection', fn ($action): bool => str_contains((string) $action->getModalDescription(), '1. İmanın Ufku: İhsan'))
        ->callAction('deleteSection')
        ->assertNotified('Bölüm bu arada değişti')
        ->assertNoRedirect();

    $other->callAction('moveDown')
        ->assertNotified('Bölüm bu arada değişti')
        ->assertNoRedirect();

    expect(array_column(BookSections::split($book->refresh()->body), 'title'))->toBe($titles)
        ->and($titles)->toBe(['Giriş', 'Son Söz', '1. İmanın Ufku: İhsan']);
})->group('TG-APP-12', 'TG-TST-10');

test('her bölüm dipnotlarını 1\'den numaralayabilir: okuyucuda iki bölümün notları da görünür, göndermeler kendi notuna gider', function (): void {
    $book = KulliyatFixtures::book();
    $series = $book->series;

    foreach ([1, 2] as $section) {
        Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => $section])
            ->fillForm(['blocks' => [
                ['type' => 'paragraph', 'data' => ['text' => 'Bölüm '.$section.' dipnot göndermesi[1]']],
                ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Bölüm '.$section.' dipnotu']],
            ]])
            ->assertSee('Numara yalnızca bu bölümde geçerlidir')
            ->call('save')
            ->assertHasNoFormErrors();
    }

    $html = (string) $this->get('/risale/'.$book->refresh()->slug)->assertOk()->getContent();

    expect($series?->isVisible())->toBeTrue()
        ->and($html)->toContain('Bölüm 1 dipnot göndermesi<sup class="fn-ref"><a id="dipnot-ref-1" href="#dipnot-1">1</a></sup>')
        ->toContain('Bölüm 2 dipnot göndermesi<sup class="fn-ref"><a id="dipnot-ref-2" href="#dipnot-2">2</a></sup>')
        ->toContain('<li id="dipnot-1">Bölüm 1 dipnotu')
        ->toContain('<li id="dipnot-2">Bölüm 2 dipnotu');

    // Aynı bölümde aynı numaralı ikinci dipnot yayında kaybolurdu: kaydedilmez.
    Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 1])
        ->fillForm(['blocks' => [
            ['type' => 'paragraph', 'data' => ['text' => 'Gönderme[1]']],
            ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Bir']],
            ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Yine bir']],
        ]])
        ->call('save')
        ->assertHasFormErrors(['blocks']);
})->group('TG-APP-07', 'TG-APP-12', 'TG-TST-10');

test('bölüm sayfası önizlemesi bölüm çapasına gider; düzenleme yetkisi olmayan açamaz', function (): void {
    $book = KulliyatFixtures::book();
    $component = Livewire::test(EditBookSection::class, ['record' => $book->getRouteKey(), 'section' => 1]);
    $url = $component->instance()->getAction('preview')?->getPreviewUrl($book);

    expect($url)->toContain('/onizleme/eser/'.$book->id.'?')->toEndWith('#1-imanin-ufku-ihsan');

    $this->actingAs(User::factory()->editor()->create(['is_active' => false]));
    $this->get(BookResource::getUrl('section', ['record' => $book, 'section' => 1]))->assertForbidden();
})->group('TG-APP-03');

test('eser tablosu seriye göre süzülür; seri içinde sıralama denetim kaydı yazar ve önbelleği yeniler', function (): void {
    $series = KulliyatFixtures::series();
    $other = KulliyatFixtures::series(['title' => 'Başka seri']);
    $first = KulliyatFixtures::book($series, ['title' => 'Bir']);
    $second = KulliyatFixtures::book($series, ['title' => 'İki']);
    $elsewhere = KulliyatFixtures::book($other, ['title' => 'Başka']);
    $version = app(PageCache::class)->version();

    Livewire::test(ListBooks::class)
        ->assertCanSeeTableRecords([$first, $second, $elsewhere], inOrder: true)
        ->filterTable('series_id', $other->id)
        ->assertCanSeeTableRecords([$elsewhere])
        ->assertCanNotSeeTableRecords([$first, $second])
        ->resetTableFilters()
        ->call('reorderTable', [(string) $second->id, (string) $first->id]);

    $log = AuditLog::query()->where('action', AuditAction::Update->value)->latest('id')->firstOrFail();

    expect($second->refresh()->sort_order)->toBeLessThan($first->refresh()->sort_order)
        ->and($log->summary)->toBe(['reorder' => [$second->id, $first->id]])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version)
        ->and(app(KulliyatCatalog::class)->neighbours($first)['previous']?->id)->toBe($second->id);
})->group('TG-SEC-06', 'TG-APP-24');

test('çöp kutusu: Editör geri yükler, kalıcı silme yalnızca Admin\'de', function (): void {
    $book = KulliyatFixtures::book();
    $book->delete();

    Livewire::test(ListBooks::class)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$book])
        ->assertActionVisible(TestAction::make('restore')->table($book))
        ->assertActionHidden(TestAction::make('forceDelete')->table($book));

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
        ->assertActionVisible('restore')
        ->assertActionHidden('forceDelete')
        ->assertActionHidden('addSection');

    $this->actingAs($this->admin);

    Livewire::test(ListBooks::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('forceDelete')->table($book));

    expect(Book::withTrashed()->find($book->id))->toBeNull();
})->group('TG-APP-01');

test('seri: eseri olan seri silinemez; boş seri silinir, sıralanır ve "Yakında" görünür', function (): void {
    $series = KulliyatFixtures::series();
    KulliyatFixtures::book($series);
    $empty = KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler']);

    Livewire::test(ListBookSeries::class)
        ->assertCanSeeTableRecords([$series, $empty], inOrder: true)
        ->assertTableColumnFormattedStateSet('visible_books_count', 'Yakında', $empty)
        ->assertTableColumnFormattedStateSet('visible_books_count', '1 eser', $series)
        ->assertActionHidden(TestAction::make('delete')->table($series))
        ->assertActionVisible(TestAction::make('delete')->table($empty))
        ->call('reorderTable', [(string) $empty->id, (string) $series->id]);

    expect($empty->refresh()->sort_order)->toBeLessThan($series->refresh()->sort_order);

    Livewire::test(EditBookSeries::class, ['record' => $series->getRouteKey()])
        ->assertActionHidden('delete')
        ->assertActionVisible('preview');

    $this->actingAs($this->admin);
    Livewire::test(ListBookSeries::class)
        ->selectTableRecords([$series->id, $empty->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect($series->refresh()->trashed())->toBeFalse()
        ->and($empty->refresh()->trashed())->toBeTrue();
})->group('TG-APP-01', 'TG-SEC-06');

test('yeni seri oluşturulur ve sona eklenir', function (): void {
    $first = KulliyatFixtures::series();

    Livewire::test(CreateBookSeries::class)
        ->fillForm(['title' => 'İlmî ve Tasavvufî Eserler', 'description' => 'Yakında yayımlanacak eserler.', 'status' => 'published'])
        ->call('create')
        ->assertHasNoFormErrors();

    $series = BookSeries::query()->where('title', 'İlmî ve Tasavvufî Eserler')->sole();

    expect($series->slug)->toBe('ilmi-ve-tasavvufi-eserler')
        ->and($series->sort_order)->toBeGreaterThan($first->sort_order)
        ->and($series->isVisible())->toBeTrue();
})->group('TG-APP-02');

test('sürüm geçmişi Türkçe alan adlarıyla açılır ve eski sürüme döner', function (): void {
    $book = KulliyatFixtures::book(attributes: ['title' => 'İlk ad']);
    $first = $book->latestRevision();
    $book->update(['title' => 'Yeni ad', 'subtitle' => 'Yeni alt başlık']);

    $action = RevisionHistoryAction::make()->fieldLabels(BookResource::FIELD_LABELS);
    expect($action->descriptions($book)[$first?->id])->toBe('Şu anki hâlinden farklı: Eser adı, Alt başlık.');

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
        ->callAction('revisionHistory', data: ['revision' => $first?->id])
        ->assertHasNoActionErrors()
        ->assertFormSet(['title' => 'İlk ad']);

    expect($book->refresh()->title)->toBe('İlk ad');
})->group('TG-APP-04');

test('önizleme işlemleri eser ve seri için imzalı adres üretir', function (): void {
    $book = KulliyatFixtures::book();

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])->assertActionVisible('preview');

    expect(PreviewAction::make()->previewType(ContentType::Eser)->getPreviewUrl($book))
        ->toContain('/onizleme/eser/'.$book->id.'?expires=')
        ->and(PreviewAction::make()->previewType(ContentType::KulliyatSerisi)->getPreviewUrl($book->series))
        ->toContain('/onizleme/kulliyat-serisi/'.$book->series_id.'?expires=');
})->group('TG-APP-03');
