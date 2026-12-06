<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Poetry\PoemCategory;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Poems\Pages\CreatePoem;
use App\Filament\Resources\Poems\Pages\EditPoem;
use App\Filament\Resources\Poems\Pages\ListPoems;
use App\Filament\Resources\Poems\PoemResource;
use App\Models\AuditLog;
use App\Models\Poem;
use App\Models\User;
use App\Support\PageCache\PageCache;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Carbon;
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
 * @param  array<string, mixed>  $attributes
 */
function panelPoem(array $attributes = []): Poem
{
    return Poem::query()->create(['title' => 'Miraç', 'body' => "Bir\nİki\n\nÜç", ...$attributes]);
}

test('Yazılar › Şiirler: liste, oluşturma ve düzenleme sayfaları Editör ve Admin\'e açık', function (User $user): void {
    $poem = panelPoem();
    $this->actingAs($user);

    $this->get(PoemResource::getUrl('index'))->assertOk()->assertSee('Miraç')->assertSee('2 kıta, 3 mısra');
    $this->get(PoemResource::getUrl('create'))->assertOk()->assertSee('Şiir metni')->assertSee('Yazar imzası')->assertSee('Yayın tarihi');
    $this->get(PoemResource::getUrl('edit', ['record' => $poem]))->assertOk()->assertSee('Sürüm geçmişi')->assertSee('Önizle');

    expect(PoemResource::getNavigationGroup())->toBe(NavigationGroup::Writings)
        ->and(PoemResource::getUrl('index'))->toEndWith('/panel/siirler');
})->with([
    'editör' => fn (): User => User::factory()->editor()->create(),
    'admin' => fn (): User => User::factory()->admin()->create(),
])->group('TG-APP-01');

test('pasif kullanıcı şiir ekranlarına giremez', function (): void {
    $this->actingAs(User::factory()->editor()->inactive()->create());

    $this->get(PoemResource::getUrl('index'))->assertForbidden();
})->group('TG-APP-01');

test('şiir editörü satır sonlarını ve kıta boşluklarını olduğu gibi kaydeder; kıta/mısra sayısını gösterir', function (): void {
    $body = "Bir gül açsa bağ-ı Hakk'ta, diken olma yâre sen,\r\nGayrıya verilen nûra, karanlık olma nâre sen.\r\n\r\n\r\nKalbe düşen her nefeste,\r\nHû diyen bir yâre sen.";

    Livewire::test(CreatePoem::class)
        ->fillForm([
            'title' => 'Bir Gül Açsa',
            'body' => $body,
            'signature' => "Aykut TOSUN\n15.08.2026",
            'written_at' => '2026-08-15',
            'status' => 'published',
        ])
        ->assertFormFieldExists('body', fn (Textarea $field): bool => $field->getHint() === '2 kıta, 4 mısra' && $field->getRows() === 22)
        ->call('create')
        ->assertHasNoFormErrors();

    $poem = Poem::query()->where('title', 'Bir Gül Açsa')->sole();

    expect($poem->body)->toBe("Bir gül açsa bağ-ı Hakk'ta, diken olma yâre sen,\nGayrıya verilen nûra, karanlık olma nâre sen.\n\nKalbe düşen her nefeste,\nHû diyen bir yâre sen.")
        ->and($poem->poem()->stanzas)->toBe([
            ["Bir gül açsa bağ-ı Hakk'ta, diken olma yâre sen,", 'Gayrıya verilen nûra, karanlık olma nâre sen.'],
            ['Kalbe düşen her nefeste,', 'Hû diyen bir yâre sen.'],
        ])
        ->and($poem->signature)->toBe("Aykut TOSUN\n15.08.2026")
        ->and($poem->written_at?->toDateString())->toBe('2026-08-15')
        ->and($poem->slug)->toBe('bir-gul-acsa')
        ->and($poem->status)->toBe(ContentStatus::Published)
        ->and($poem->created_by)->toBe($this->editor->id);

    Livewire::test(EditPoem::class, ['record' => $poem->getRouteKey()])
        ->assertFormSet(['body' => $poem->body])
        ->assertSee('2 kıta, 4 mısra');
})->group('TG-APP-10');

test('şiir metni ve başlık zorunlu; yalnızca boşluktan oluşan metin reddedilir', function (): void {
    Livewire::test(CreatePoem::class)
        ->fillForm(['title' => '', 'body' => " \n\n\t "])
        ->call('create')
        ->assertHasFormErrors(['title', 'body'])
        ->assertSee('Şiir metnini yazın.')
        ->assertSee('Şiirin başlığını yazın.');

    expect(Poem::query()->count())->toBe(0);
})->group('TG-APP-10');

test('ses ve PDF seçilince kayda bağlanır ve sitede Sesli Dinle görünür', function (): void {
    $poem = panelPoem(['status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    $audio = CreatesMedia::make(MediaType::Audio);
    $pdf = CreatesMedia::make(MediaType::Pdf);

    $this->get($poem->path())->assertDontSee('data-test="sesli-dinle"', false);

    Livewire::test(EditPoem::class, ['record' => $poem->getRouteKey()])
        ->fillForm(['audio' => $audio->id, 'pdf' => $pdf->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($poem->refresh()->mediaIdsFor(MediaRole::Audio))->toBe([$audio->id])
        ->and($poem->mediaIdsFor(MediaRole::Pdf))->toBe([$pdf->id]);

    $this->get($poem->path())->assertSee('data-test="sesli-dinle"', false)->assertSee('data-test="pdf-indir"', false);
})->group('TG-APP-21', 'TG-APP-24');

test('düzenleme: önizleme ve Türkçe alan adlı sürüm geçmişi; eski sürüme dönülür', function (): void {
    $poem = panelPoem();
    $first = $poem->latestRevision();
    $poem->update(['body' => "Yeni\nmetin", 'signature' => 'Aykut TOSUN']);

    $page = Livewire::test(EditPoem::class, ['record' => $poem->getRouteKey()])
        ->assertActionVisible('preview')
        ->assertActionVisible('revisionHistory');

    $action = collect($page->instance()->getCachedHeaderActions())->first(fn ($action): bool => $action instanceof RevisionHistoryAction);

    expect($action)->toBeInstanceOf(RevisionHistoryAction::class)
        ->and($action->descriptions($poem)[$first?->id])->toBe('Şu anki hâlinden farklı: Şiir metni, Yazar imzası.')
        ->and($action->fieldLabel('written_at'))->toBe('Yazılış tarihi');

    $page->callAction('revisionHistory', data: ['revision' => $first?->id])
        ->assertHasNoActionErrors()
        ->assertFormSet(['body' => "Bir\nİki\n\nÜç"]);

    expect($poem->refresh()->body)->toBe("Bir\nİki\n\nÜç")
        ->and($poem->signature)->toBeNull();
})->group('TG-APP-04', 'TG-APP-03');

test('önizleme adresi siir türüyle imzalanır', function (): void {
    $poem = panelPoem();

    $url = Livewire::test(EditPoem::class, ['record' => $poem->getRouteKey()])
        ->instance()
        ->getAction('preview')
        ?->getPreviewUrl($poem);

    expect($url)->toContain('/onizleme/siir/'.$poem->id.'?expires=');

    $this->get((string) $url)->assertOk()->assertSee('<h1>Miraç</h1>', false);
})->group('TG-APP-03');

test('yayın durumu kuralları: geçmişe zamanlama alanın altında Türkçe hata verir', function (): void {
    Livewire::test(CreatePoem::class)
        ->fillForm(['title' => 'Zamanlı', 'body' => 'a', 'status' => 'scheduled', 'published_at' => Carbon::now()->subHour()])
        ->call('create')
        ->assertHasFormErrors(['published_at']);

    expect(Poem::query()->count())->toBe(0);
})->group('TG-APP-02');

test('tablo: elle sıralama denetim kaydı yazar ve önbelleği yeniler; durum ve ses sütunları', function (): void {
    $first = panelPoem(['title' => 'Birinci', 'written_at' => '2026-01-01']);
    $second = panelPoem(['title' => 'İkinci', 'written_at' => '2026-06-01']);
    $second->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    $version = app(PageCache::class)->version();

    Livewire::test(ListPoems::class)
        ->assertCanSeeTableRecords([$second, $first], inOrder: true)
        ->assertTableColumnVisible('written_at')
        ->assertTableColumnStateSet('has_audio', true, $second)
        ->assertTableColumnStateSet('has_audio', false, $first)
        ->assertTableColumnStateSet('status', ContentStatus::Draft, $first)
        ->call('reorderTable', [(string) $second->id, (string) $first->id]);

    $log = AuditLog::query()->where('action', AuditAction::Update->value)->latest('id')->firstOrFail();

    expect($second->refresh()->sort_order)->toBeLessThan($first->refresh()->sort_order)
        ->and($log->summary)->toBe(['reorder' => [$second->id, $first->id]])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version);
})->group('TG-SEC-06', 'TG-APP-24');

test('panelde Şiirler listesi "Sitede sıralama" ayarı denetim kaydı yazar, önbellek yeniler ve tablo sırasını değiştirir', function (): void {
    $old = panelPoem(['title' => 'Eski Şiir', 'written_at' => '2025-01-01', 'sort_order' => 1]);
    $new = panelPoem(['title' => 'Yeni Şiir', 'written_at' => '2026-06-01', 'sort_order' => 2]);
    $version = app(PageCache::class)->version();

    Livewire::test(ListPoems::class)
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->assertActionVisible('listOrder')
        ->mountAction('listOrder')
        ->assertSchemaStateSet(['order' => ContentOrder::Date])
        ->fillForm(['order' => ContentOrder::Manual->value])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Sıralama kaydedildi');

    expect(Poem::listOrder())->toBe(ContentOrder::Manual)
        ->and(settings(Poem::orderSettingKey()))->toBe('manual')
        ->and(AuditLog::query()->latest('id')->value('summary'))->toBe([
            'settings' => [Poem::orderSettingKey()],
            'from' => 'date',
            'to' => 'manual',
        ])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version);

    $auditCount = AuditLog::query()->count();
    $stableVersion = app(PageCache::class)->version();

    Livewire::test(ListPoems::class)
        ->assertCanSeeTableRecords([$old, $new], inOrder: true)
        ->mountAction('listOrder')
        ->fillForm(['order' => ContentOrder::Manual->value])
        ->callMountedAction()
        ->assertNotified('Sıralama zaten güncel');

    expect(AuditLog::query()->count())->toBe($auditCount)
        ->and(app(PageCache::class)->version())->toBe($stableVersion);
})->group('TG-SEC-06', 'TG-APP-24');

test('çöp kutusu: Editör geri yükler, kalıcı silme yalnızca Admin', function (): void {
    $poem = panelPoem();
    $poem->delete();

    Livewire::test(ListPoems::class)
        ->assertCanNotSeeTableRecords([$poem])
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$poem])
        ->assertActionVisible(TestAction::make('restore')->table($poem))
        ->assertActionHidden(TestAction::make('forceDelete')->table($poem))
        ->callAction(TestAction::make('restore')->table($poem));

    expect($poem->refresh()->trashed())->toBeFalse();

    $poem->delete();
    $this->actingAs($this->admin);

    Livewire::test(EditPoem::class, ['record' => $poem->getRouteKey()])
        ->assertActionVisible('forceDelete')
        ->assertActionHidden('revisionHistory')
        ->callAction('forceDelete');

    expect(Poem::withTrashed()->find($poem->id))->toBeNull();
})->group('TG-APP-01');

test('panelde Nutuk ve Hikmet bölümleri seçilebilir, liste sekmeleri ve süzgeç doğru ayırır', function (): void {
    Livewire::test(CreatePoem::class)
        ->fillForm([
            'category' => PoemCategory::Nutuk->value,
            'title' => 'İrfân Nutku',
            'body' => "Birinci mısra,\nİkinci mısra.",
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $nutuk = Poem::query()->where('title', 'İrfân Nutku')->sole();
    $hikmet = panelPoem(['title' => 'Gönül Hikmeti', 'category' => PoemCategory::Hikmet]);
    $siir = panelPoem(['title' => 'Normal Şiir', 'category' => PoemCategory::Siir]);

    expect($nutuk->category)->toBe(PoemCategory::Nutuk)
        ->and(PoemResource::FIELD_LABELS['category'])->toBe('Bölüm');

    Livewire::test(ListPoems::class)
        ->assertCanSeeTableRecords([$nutuk, $hikmet, $siir])
        ->assertTableColumnStateSet('category', PoemCategory::Nutuk, $nutuk)
        ->assertTableColumnStateSet('category', PoemCategory::Hikmet, $hikmet)
        ->set('activeTab', PoemCategory::Nutuk->value)
        ->assertCanSeeTableRecords([$nutuk])
        ->assertCanNotSeeTableRecords([$hikmet, $siir])
        ->set('activeTab', PoemCategory::Hikmet->value)
        ->assertCanSeeTableRecords([$hikmet])
        ->assertCanNotSeeTableRecords([$nutuk, $siir])
        ->set('activeTab', PoemCategory::Siir->value)
        ->assertCanSeeTableRecords([$siir])
        ->assertCanNotSeeTableRecords([$nutuk, $hikmet])
        ->set('activeTab', 'tumu')
        ->filterTable('category', PoemCategory::Hikmet->value)
        ->assertCanSeeTableRecords([$hikmet])
        ->assertCanNotSeeTableRecords([$nutuk, $siir]);
})->group('TG-APP-10');
