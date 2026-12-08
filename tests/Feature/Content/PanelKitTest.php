<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentType;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\PublicationFields;
use App\Filament\Content\RevisionHistoryAction;
use App\Models\AuditLog;
use App\Models\Revision;
use App\Models\User;
use App\Support\PageCache\PageCache;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Support\Filament\TestArticlePanel;
use Tests\Support\Filament\TestArticles\Pages\CreateTestArticle;
use Tests\Support\Filament\TestArticles\Pages\EditTestArticle;
use Tests\Support\Filament\TestArticles\Pages\ListTestArticles;
use Tests\Support\Filament\TestArticles\TestArticleResource;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    TestArticlePanel::register();
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
});

function kitArticle(array $attributes = []): TestArticle
{
    return TestArticle::query()->create(['title' => 'Sabır', ...$attributes]);
}

test('test kaynağı panelde açılır: liste, oluşturma ve düzenleme sayfaları', function (): void {
    $article = kitArticle();

    $this->get(TestArticleResource::getUrl('index'))->assertOk()->assertSee('Sabır');
    $this->get(TestArticleResource::getUrl('create'))->assertOk()->assertSee('Yayın tarihi');
    $this->get(TestArticleResource::getUrl('edit', ['record' => $article]))->assertOk()->assertSee('Sürüm geçmişi');
})->group('TG-APP-01');

test('durum seçimi yalnızca durum makinesinin izin verdiği hedefleri gösterir', function (): void {
    $archived = kitArticle(['status' => ContentStatus::Archived]);

    expect(PublicationFields::statusOptions(null))->toBe(['draft' => 'Taslak', 'scheduled' => 'Zamanlanmış', 'published' => 'Yayında', 'archived' => 'Arşiv'])
        ->and(PublicationFields::statusOptions($archived))->toBe(['archived' => 'Arşiv', 'draft' => 'Taslak', 'published' => 'Yayında']);

    Livewire::test(EditTestArticle::class, ['record' => $archived->getRouteKey()])
        ->assertFormFieldExists('status', fn (Select $field): bool => array_keys($field->getOptions()) === ['archived', 'draft', 'published'])
        ->fillForm(['status' => 'scheduled', 'published_at' => Carbon::now()->addDay()])
        ->call('save')
        ->assertHasFormErrors(['status']);

    expect($archived->refresh()->status)->toBe(ContentStatus::Archived);
})->group('TG-APP-02');

test('tarihi gelmiş zamanlanmış kayıt düzenleme formunda Yayında görünür ve geçmiş tarihle kaydedilebilir', function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    $due = kitArticle([
        'title' => 'Vakti gelmiş içerik',
        'status' => ContentStatus::Scheduled,
        'published_at' => Carbon::now()->addHour(),
    ]);

    Carbon::setTestNow('2026-11-24 12:00:00');

    expect($due->effectiveStatus())->toBe(ContentStatus::Published)
        ->and(PublicationFields::statusOptions($due))->toBe([
            'published' => 'Yayında',
            'draft' => 'Taslak',
            'scheduled' => 'Zamanlanmış',
            'archived' => 'Arşiv',
        ]);

    Livewire::test(EditTestArticle::class, ['record' => $due->getRouteKey()])
        ->assertFormSet(['status' => 'published'])
        ->assertFormFieldExists('status', fn (Select $field): bool => array_keys($field->getOptions()) === ['published', 'draft', 'scheduled', 'archived'])
        ->fillForm(['published_at' => '2026-11-24 13:30'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet(['status' => 'published']);

    expect($due->refresh()->status)->toBe(ContentStatus::Published)
        ->and($due->published_at?->toDateTimeString())->toBe('2026-11-24 10:30:00');
})->group('TG-APP-02', 'TG-TST-10');

test('düzenleme sayfasında kaydetme sonrası durum makinesinin güncellediği durum ve tarih forma yansır', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');
    $draft = kitArticle(['title' => 'İleri tarihli yayında']);

    // Arayüzde Yayında seçiliyken tarih devre dışıdır (#89); sunucu normalleştirmesi yine de forma yansımalıdır.
    Livewire::test(EditTestArticle::class, ['record' => $draft->getRouteKey()])
        ->fillForm(['status' => 'published', 'published_at' => '2026-11-25 15:00'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.status', 'scheduled')
        ->assertSet('data.published_at', '2026-11-25 15:00')
        ->assertFormSet(['status' => 'scheduled']);

    expect($draft->refresh()->status)->toBe(ContentStatus::Scheduled)
        ->and($draft->published_at?->toDateTimeString())->toBe('2026-11-25 12:00:00');

    // Tarihsiz Yayında kaydında otomatik atanan tarih de formda İstanbul saatiyle görünür.
    $immediate = kitArticle(['title' => 'Tarihsiz yayında']);

    Livewire::test(EditTestArticle::class, ['record' => $immediate->getRouteKey()])
        ->fillForm(['status' => 'published', 'published_at' => null])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.status', 'published')
        ->assertSet('data.published_at', '2026-11-24 15:00');
})->group('TG-APP-02', 'TG-TST-10');

test('Yayında seçiliyken yayın tarihi alanı devre dışıdır; diğer durumlarda düzenlenebilir (#89)', function (): void {
    Livewire::test(CreateTestArticle::class)
        ->assertFormSet(['status' => 'draft'])
        ->assertFormFieldEnabled('published_at')
        ->fillForm(['status' => 'published'])
        ->assertFormFieldDisabled('published_at')
        ->assertSee('Yayında seçiliyken tarih değiştirilemez')
        ->fillForm(['status' => 'scheduled'])
        ->assertFormFieldEnabled('published_at')
        ->assertDontSee('Yayında seçiliyken tarih değiştirilemez')
        ->fillForm(['status' => 'archived'])
        ->assertFormFieldEnabled('published_at');

    $live = kitArticle(['status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);

    Livewire::test(EditTestArticle::class, ['record' => $live->getRouteKey()])
        ->assertFormSet(['status' => 'published'])
        ->assertFormFieldDisabled('published_at');
})->group('TG-APP-02');

test('ileri tarihli kayıt Yayında\'ya alınınca tarih temizlenir ve kaydedildiği an yayına girer; geçmiş tarih korunur (#89)', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');
    $scheduled = kitArticle([
        'title' => 'Zamanlanmış yazı',
        'status' => ContentStatus::Scheduled,
        'published_at' => Carbon::now()->addDays(2),
    ]);

    // Önceden: formda kalan ileri tarih yüzünden "Yayında" seçilse de kayıt yine Zamanlanmış kalıyordu.
    Livewire::test(EditTestArticle::class, ['record' => $scheduled->getRouteKey()])
        ->assertFormSet(['status' => 'scheduled'])
        ->assertSet('data.published_at', '2026-11-26 15:00')
        ->fillForm(['status' => 'published'])
        ->assertSet('data.published_at', null)
        ->assertFormFieldDisabled('published_at')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.status', 'published')
        ->assertSet('data.published_at', '2026-11-24 15:00');

    expect($scheduled->refresh()->status)->toBe(ContentStatus::Published)
        ->and($scheduled->published_at?->toDateTimeString())->toBe('2026-11-24 12:00:00');

    // Daha önce yayımlanıp taslağa alınmış içeriğin geçmiş tarihi yeniden yayında korunur.
    $unpublished = kitArticle(['title' => 'Taslağa alınmış', 'published_at' => Carbon::parse('2026-01-10 08:00:00')]);

    Livewire::test(EditTestArticle::class, ['record' => $unpublished->getRouteKey()])
        ->fillForm(['status' => 'published'])
        ->assertSet('data.published_at', '2026-01-10 11:00')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($unpublished->refresh()->status)->toBe(ContentStatus::Published)
        ->and($unpublished->published_at?->toDateTimeString())->toBe('2026-01-10 08:00:00');
})->group('TG-APP-02', 'TG-TST-10');

test('yayın kuralı ihlalinin Türkçe iletisi alanın altında görünür ve kayıt yazılmaz', function (): void {
    Livewire::test(CreateTestArticle::class)
        ->fillForm(['title' => 'Geçmişe zamanlama', 'status' => 'scheduled', 'published_at' => Carbon::now()->subHour()])
        ->call('create')
        ->assertHasFormErrors(['published_at'])
        ->assertSee('ileri bir tarih');

    $published = kitArticle(['status' => ContentStatus::Published]);

    Livewire::test(EditTestArticle::class, ['record' => $published->getRouteKey()])
        ->fillForm(['status' => 'scheduled', 'published_at' => Carbon::now()->subDay()])
        ->call('save')
        ->assertHasFormErrors(['published_at']);

    expect(TestArticle::query()->where('title', 'Geçmişe zamanlama')->exists())->toBeFalse()
        ->and($published->refresh()->status)->toBe(ContentStatus::Published);
})->group('TG-APP-02');

test('zamanlanmış durumda tarih zorunludur; tarihsiz Yayında kaydedildiği anı alır', function (): void {
    Livewire::test(CreateTestArticle::class)
        ->fillForm(['title' => 'Tarihsiz zamanlama', 'status' => 'scheduled', 'published_at' => null])
        ->call('create')
        ->assertHasFormErrors(['published_at' => 'required']);

    Carbon::setTestNow('2026-11-24 12:00:00');

    Livewire::test(CreateTestArticle::class)
        ->fillForm(['title' => 'Hemen yayında', 'status' => 'published', 'published_at' => null])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = TestArticle::query()->where('title', 'Hemen yayında')->sole();

    expect($article->status)->toBe(ContentStatus::Published)
        ->and($article->published_at?->toDateTimeString())->toBe('2026-11-24 12:00:00');
})->group('TG-APP-02');

test('tablo: durum rozeti fiilî durumu gösterir; durum ve çöp kutusu süzgeçleri', function (): void {
    $draft = kitArticle(['title' => 'Taslak yazı']);
    $live = kitArticle(['title' => 'Yayındaki', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    $due = kitArticle(['title' => 'Vakti gelmiş', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addMinute()]);
    $future = kitArticle(['title' => 'Gelecek', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDays(3)]);
    $trashed = kitArticle(['title' => 'Silinen']);
    $trashed->delete();

    Carbon::setTestNow(Carbon::now()->addMinutes(5));

    Livewire::test(ListTestArticles::class)
        ->assertCanSeeTableRecords([$draft, $live, $due, $future])
        ->assertCanNotSeeTableRecords([$trashed])
        ->assertTableColumnStateSet('status', ContentStatus::Published, $due)
        ->assertTableColumnStateSet('status', ContentStatus::Scheduled, $future)
        ->filterTable('status', 'published')
        ->assertCanSeeTableRecords([$live, $due])
        ->assertCanNotSeeTableRecords([$draft, $future])
        ->filterTable('status', 'scheduled')
        ->assertCanSeeTableRecords([$future])
        ->assertCanNotSeeTableRecords([$due, $live])
        ->filterTable('status', 'draft')
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$live])
        ->resetTableFilters()
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$trashed])
        ->assertCanNotSeeTableRecords([$draft]);
})->group('TG-APP-02');

test('geri yükleme Editör ve Admin\'de, kalıcı silme yalnızca Admin\'de görünür ve çalışır', function (): void {
    $article = kitArticle();
    $article->delete();

    Livewire::test(ListTestArticles::class)
        ->filterTable('trashed', false)
        ->assertActionVisible(TestAction::make('restore')->table($article))
        ->assertActionHidden(TestAction::make('forceDelete')->table($article));

    Livewire::test(EditTestArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionVisible('restore')
        ->assertActionHidden('forceDelete')
        ->assertActionHidden('revisionHistory');

    $this->actingAs($this->admin);

    Livewire::test(ListTestArticles::class)
        ->filterTable('trashed', false)
        ->assertActionVisible(TestAction::make('forceDelete')->table($article))
        ->callAction(TestAction::make('forceDelete')->table($article));

    expect(TestArticle::withTrashed()->find($article->id))->toBeNull();
})->group('TG-APP-01');

test('toplu işlemler policy\'ye bağlıdır: kalıcı toplu silme yalnızca Admin', function (): void {
    $article = kitArticle();
    $article->delete();

    Livewire::test(ListTestArticles::class)
        ->filterTable('trashed', false)
        ->assertActionVisible(TestAction::make('restore')->table()->bulk())
        ->assertActionHidden(TestAction::make('forceDelete')->table()->bulk());

    $this->actingAs($this->admin);

    Livewire::test(ListTestArticles::class)
        ->filterTable('trashed', false)
        ->selectTableRecords([$article->id])
        ->callAction(TestAction::make('forceDelete')->table()->bulk());

    expect(TestArticle::withTrashed()->find($article->id))->toBeNull();
})->group('TG-APP-01');

test('tablo sıralaması denetim kaydı yazar ve önbelleği yeniler (K-BD-04)', function (): void {
    $first = kitArticle(['title' => 'Bir', 'sort_order' => 1]);
    $second = kitArticle(['title' => 'İki', 'sort_order' => 2]);
    $version = app(PageCache::class)->version();

    Livewire::test(ListTestArticles::class)->call('reorderTable', [(string) $second->id, (string) $first->id]);

    $log = AuditLog::query()->where('action', AuditAction::Update->value)->latest('id')->firstOrFail();

    expect($second->refresh()->sort_order)->toBeLessThan($first->refresh()->sort_order)
        ->and($log->summary)->toBe(['reorder' => [$second->id, $first->id]])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version);
})->group('TG-SEC-06', 'TG-APP-24');

test('sürüm geçmişi: tarih, kullanıcı, olay ve farklı alanlar listelenir; şu anki hâl seçilemez', function (): void {
    Carbon::setTestNow('2026-11-24 09:00:00');
    $article = kitArticle(['summary' => 'İlk özet']);
    Carbon::setTestNow('2026-11-24 10:30:00');
    $article->update(['title' => 'Sabır ve Şükür']);

    $revisions = $article->revisions()->get();
    $action = RevisionHistoryAction::make();

    expect($action->options($article))->toBe([
        $revisions[1]->id => 'Sürüm 2 · 24.11.2026 13:30 · '.$this->editor->name.' · Düzenlendi',
        $revisions[0]->id => 'Sürüm 1 · 24.11.2026 12:00 · '.$this->editor->name.' · Oluşturuldu',
    ])
        ->and($action->descriptions($article))->toBe([
            $revisions[1]->id => 'Şu anki hâliyle aynı.',
            $revisions[0]->id => 'Şu anki hâlinden farklı: Başlık.',
        ])
        ->and($action->fieldLabels(['title' => 'Yazı adı'])->fieldLabel('title'))->toBe('Yazı adı')
        ->and($action->fieldLabel('bilinmeyen_alan'))->toBe('bilinmeyen_alan');

    Livewire::test(EditTestArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('revisionHistory')
        ->assertSchemaComponentExists('revision', 'mountedActionSchema0', fn (Radio $field): bool => $field->isOptionDisabled($revisions[1]->id, 'x') && ! $field->isOptionDisabled($revisions[0]->id, 'x'));
})->group('TG-APP-04');

test('"Bu sürüme dön" yeni bir geri yükleme sürümü yazar, formu yeniler, denetim kaydı ve önbellek yenilemesi yapar', function (): void {
    $article = kitArticle(['status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    $first = $article->latestRevision();
    $article->update(['title' => 'Değişmiş başlık']);
    $version = app(PageCache::class)->version();

    Livewire::test(EditTestArticle::class, ['record' => $article->getRouteKey()])
        ->assertFormSet(['title' => 'Değişmiş başlık'])
        ->callAction('revisionHistory', data: ['revision' => $first?->id])
        ->assertHasNoActionErrors()
        ->assertNotified('Sürüm 1 geri yüklendi')
        ->assertFormSet(['title' => 'Sabır']);

    $latest = $article->refresh()->latestRevision();

    expect($article->title)->toBe('Sabır')
        ->and($article->status)->toBe(ContentStatus::Published)
        ->and($latest?->event)->toBe(Revision::EVENT_RESTORED)
        ->and($latest?->restored_from_id)->toBe($first?->id)
        ->and($latest?->user_id)->toBe($this->editor->id)
        ->and(AuditLog::query()->where('auditable_id', $article->id)->latest('id')->firstOrFail()->summary)->toBe(['fields' => ['title']])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version)
        ->and(RevisionHistoryAction::make()->options($article))->toContain('Sürüm 3 · '.$latest?->created_at?->setTimezone('Europe/Istanbul')->format('d.m.Y H:i').' · '.$this->editor->name.' · Geri yüklendi (sürüm 1)');
})->group('TG-APP-04', 'TG-SEC-06', 'TG-APP-24');

test('sürüm geçmişi kaydın update yetkisine bağlıdır', function (): void {
    $article = kitArticle();
    $action = RevisionHistoryAction::make()->record($article);

    expect($action->isAuthorized())->toBeTrue();

    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    expect(RevisionHistoryAction::make()->record($article)->isAuthorized())->toBeFalse();
})->group('TG-APP-04', 'TG-APP-01');

test('sürüme dönülürse değişecek alanlar: korunan alanlar ve biçim farkları sayılmaz', function (): void {
    $article = kitArticle(['summary' => null, 'body' => [['type' => 'paragraph', 'data' => ['text' => 'Bir']]], 'status' => ContentStatus::Draft]);
    $first = $article->latestRevision();
    $article->update(['status' => ContentStatus::Published, 'sort_order' => 5]);

    expect($article->revisionChanges($first))->toBe([]);

    $article->update(['summary' => 'Yeni', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'İki']]]]);

    expect($article->refresh()->revisionChanges($first))->toBe(['summary', 'body']);
})->group('TG-APP-04');

test('önizleme işlemi ContentType kabul eder', function (): void {
    $article = kitArticle();

    expect(PreviewAction::make()->previewType(ContentType::Makale)->getPreviewUrl($article))->toContain('/onizleme/makale/'.$article->id.'?')
        ->and(PreviewAction::make()->previewType('makale')->getPreviewUrl($article))->toContain('/onizleme/makale/'.$article->id.'?');

    Livewire::test(EditTestArticle::class, ['record' => $article->getRouteKey()])->assertActionVisible('preview');
})->group('TG-APP-03');

test('panel veritabanı bildirimleri açık, yoklama kapalı (K-B1-05)', function (): void {
    $panel = Filament::getPanel('panel');

    expect($panel->hasDatabaseNotifications())->toBeTrue()
        ->and($panel->getDatabaseNotificationsPollingInterval())->toBeNull();
});
