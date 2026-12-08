<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Writings\WritingOrder;
use App\Filament\Actions\PreviewAction;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Filament\Resources\Essays\EssayResource;
use App\Filament\Resources\Essays\Pages\CreateEssay;
use App\Filament\Resources\Essays\Pages\EditEssay;
use App\Filament\Resources\Essays\Pages\ListEssays;
use App\Jobs\CreateDraftFromPdf;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Essay;
use App\Models\User;
use App\Models\Writing;
use App\Support\Media\MediaUploader;
use App\Support\PageCache\PageCache;
use Database\Seeders\Support\FixtureMedia;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
});

/**
 * @return array<string, array{0: class-string<Writing>, 1: class-string, 2: class-string, 3: class-string, 4: class-string, 5: ContentType}>
 */
function writingScreens(): array
{
    return [
        'makale' => [Article::class, ArticleResource::class, ListArticles::class, CreateArticle::class, EditArticle::class, ContentType::Makale],
        'deneme' => [Essay::class, EssayResource::class, ListEssays::class, CreateEssay::class, EditEssay::class, ContentType::Deneme],
    ];
}

/**
 * @param  class-string<Writing>  $class
 */
function panelWriting(string $class, array $attributes = []): Writing
{
    return $class::query()->create(['title' => 'Şükür', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'Metin.']]], ...$attributes]);
}

test('Yazılar menüsünde Makaleler ve Denemeler; ekranlar Editör ve Admin için açılır', function (): void {
    $article = panelWriting(Article::class);
    $essay = panelWriting(Essay::class);

    foreach ([$this->editor, $this->admin] as $user) {
        $this->actingAs($user);

        $this->get(ArticleResource::getUrl('index'))->assertOk()->assertSee('Makaleler')->assertSee('Şükür')->assertSee('PDF\'ten taslak oluştur');
        $this->get(ArticleResource::getUrl('create'))->assertOk()->assertSee('Kısa adres')->assertSee('Yayın / imza tarihi');
        $this->get(ArticleResource::getUrl('edit', ['record' => $article]))->assertOk()->assertSee('Sürüm geçmişi')->assertSee('Önizle');
        $this->get(EssayResource::getUrl('index'))->assertOk()->assertSee('Denemeler');
        $this->get(EssayResource::getUrl('edit', ['record' => $essay]))->assertOk();
    }

    expect(ArticleResource::getNavigationGroup())->toBe(NavigationGroup::Writings)
        ->and(EssayResource::getNavigationGroup())->toBe(NavigationGroup::Writings)
        ->and(ArticleResource::getNavigationLabel())->toBe('Makaleler')
        ->and(EssayResource::getNavigationLabel())->toBe('Denemeler')
        ->and(ArticleResource::getNavigationSort())->toBeLessThan((int) EssayResource::getNavigationSort())
        ->and(ArticleResource::getUrl('index'))->toEndWith('/panel/makaleler')
        ->and(EssayResource::getUrl('index'))->toEndWith('/panel/denemeler')
        ->and(Filament::getPanel('panel')->getResources())->toContain(ArticleResource::class, EssayResource::class);

    $this->actingAs(User::factory()->editor()->create(['is_active' => false]));
    $this->get(ArticleResource::getUrl('index'))->assertForbidden();
})->group('TG-APP-01');

test('panelde yazı oluşturulur ve yayınlanır: slug başlıktan, bloklar, ses ve PDF bağlanır', function (string $key): void {
    [$class, , , $create, $edit] = writingScreens()[$key];
    $audio = CreatesMedia::make(MediaType::Audio);
    $pdf = CreatesMedia::make(MediaType::Pdf);
    Carbon::setTestNow('2026-11-24 12:00:00');

    Livewire::test($create)
        ->fillForm([
            'title' => 'İhlâs ve Samimiyet',
            'subtitle' => 'Amelin ruhu',
            'signed_at' => '2026-11-20',
            'status' => 'published',
            'audio' => $audio->id,
            'pdf' => $pdf->id,
            'body' => [
                ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş']],
                ['type' => 'paragraph', 'data' => ['text' => '**İhlâs** amelin ruhudur.']],
                ['type' => 'arabic', 'data' => ['text' => 'إِنَّمَا الْأَعْمَالُ بِالنِّيَّاتِ']],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $writing = $class::query()->sole();

    expect($writing->slug)->toBe('ihlas-ve-samimiyet')
        ->and($writing->status)->toBe(ContentStatus::Published)
        ->and($writing->published_at?->toDateTimeString())->toBe('2026-11-24 12:00:00')
        ->and($writing->signed_at?->format('Y-m-d'))->toBe('2026-11-20')
        ->and($writing->auto_excerpt)->toBe('İhlâs amelin ruhudur.')
        ->and($writing->body)->toHaveCount(3)
        ->and($writing->mediaIdsFor(MediaRole::Audio))->toBe([$audio->id])
        ->and($writing->mediaIdsFor(MediaRole::Pdf))->toBe([$pdf->id])
        ->and($writing->created_by)->toBe($this->editor->id);

    $this->get($writing->path())->assertOk()->assertSee('<p class="ar" dir="rtl" lang="ar">', escape: false);

    Livewire::test($edit, ['record' => $writing->getRouteKey()])
        ->assertFormSet(['title' => 'İhlâs ve Samimiyet', 'audio' => $audio->id])
        ->fillForm(['slug' => 'İhlâs', 'excerpt' => 'Elle yazılmış özet', 'audio' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($writing->refresh()->slug)->toBe('ihlas')
        ->and($writing->summary())->toBe('Elle yazılmış özet')
        ->and($writing->mediaIdsFor(MediaRole::Audio))->toBe([]);
})->with(['makale', 'deneme'])->group('TG-APP-02', 'TG-APP-07', 'TG-APP-08');

test('zamanlanmış yayın için tarih zorunlu ve ileri olmalıdır; hata alanın altında görünür', function (): void {
    Livewire::test(CreateArticle::class)
        ->fillForm(['title' => 'Geçmiş', 'status' => 'scheduled', 'published_at' => Carbon::now()->subDay()])
        ->call('create')
        ->assertHasFormErrors(['published_at']);

    Livewire::test(CreateArticle::class)
        ->fillForm(['title' => 'Yarın', 'status' => 'scheduled', 'published_at' => Carbon::now()->addDay()])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Article::query()->sole()->status)->toBe(ContentStatus::Scheduled);
})->group('TG-APP-02');

test('düzenleme sayfasında önizleme, sürüm geçmişi ve geri alma çalışır', function (string $key): void {
    [$class, , , , $edit, $type] = writingScreens()[$key];
    $writing = panelWriting($class);
    $first = $writing->latestRevision();
    $writing->update(['title' => 'Değişti']);

    Livewire::test($edit, ['record' => $writing->getRouteKey()])
        ->assertActionVisible('preview')
        ->assertActionVisible('revisionHistory')
        ->callAction('revisionHistory', data: ['revision' => $first?->id])
        ->assertHasNoActionErrors()
        ->assertFormSet(['title' => 'Şükür']);

    expect($writing->refresh()->title)->toBe('Şükür')
        ->and(PreviewAction::make()->previewType($type)->getPreviewUrl($writing))->toContain('/onizleme/'.$type->value.'/'.$writing->id.'?');
})->with(['makale', 'deneme'])->group('TG-APP-03', 'TG-APP-04');

test('çöp kutusu: Editör geri yükler, kalıcı silme yalnızca Admin\'de', function (string $key): void {
    [$class, , $list, , $edit] = writingScreens()[$key];
    $writing = panelWriting($class);
    $writing->delete();

    Livewire::test($list)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$writing])
        ->assertActionHidden(TestAction::make('forceDelete')->table($writing))
        ->callAction(TestAction::make('restore')->table($writing));

    expect($writing->refresh()->trashed())->toBeFalse();

    $writing->delete();

    Livewire::test($edit, ['record' => $writing->getRouteKey()])->assertActionHidden('forceDelete');

    $this->actingAs($this->admin);

    Livewire::test($list)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('forceDelete')->table($writing));

    expect($class::withTrashed()->find($writing->id))->toBeNull();
})->with(['makale', 'deneme'])->group('TG-APP-01');

test('"PDF\'ten taslak oluştur" iki liste sayfasında da türün işini kuyruğa alır', function (string $key): void {
    [, , $list, , , $type] = writingScreens()[$key];
    Queue::fake();
    $pdf = CreatesMedia::make(MediaType::Pdf);

    Livewire::test($list)
        ->assertActionVisible('pdfDraft')
        ->callAction('pdfDraft', data: ['pdf' => $pdf->id])
        ->assertHasNoActionErrors()
        ->assertNotified('Taslak hazırlanıyor');

    Queue::assertPushed(CreateDraftFromPdf::class, fn (CreateDraftFromPdf $job): bool => $job->type === $type
        && $job->mediaId === $pdf->id
        && $job->userId === $this->editor->id
        && $job->options === ['attach_pdf' => true]);
})->with(['makale', 'deneme'])->group('TG-APP-09');

test('kuyruk işi örnek PDF\'ten her zaman taslak yazı oluşturur, PDF\'i bağlar ve "Taslağı aç" bildirir', function (string $key): void {
    [$class, $resource, , , , $type] = writingScreens()[$key];
    $pdf = app(MediaUploader::class)->upload(FixtureMedia::path('ornek-makale.pdf'), 'ornek-makale.pdf', expectedType: MediaType::Pdf);

    CreateDraftFromPdf::dispatchSync($type, $pdf->id, $this->editor->id, ['attach_pdf' => true]);

    $writing = $class::query()->sole();
    $notification = $this->editor->notifications()->latest()->firstOrFail()->data;

    expect($writing->title)->toBe('Tevekkül ve Sabır Üzerine')
        ->and($writing->status)->toBe(ContentStatus::Draft)
        ->and($writing->published_at)->toBeNull()
        ->and($writing->slug)->toBe('tevekkul-ve-sabir-uzerine')
        ->and($writing->reading_time)->toBeGreaterThanOrEqual(1)
        ->and($writing->auto_excerpt)->not->toBe('')
        ->and($writing->firstMedia(MediaRole::Pdf)?->id)->toBe($pdf->id)
        ->and($writing->created_by)->toBe($this->editor->id)
        ->and($notification['title'])->toBe('Taslak hazır: Tevekkül ve Sabır Üzerine')
        ->and($notification['actions'][0]['url'])->toBe($resource::getUrl('edit', ['record' => $writing]));

    $this->get($writing->path())->assertNotFound();
})->with(['makale', 'deneme'])->group('TG-APP-09');

test('elle sıralama denetim kaydı yazar, önbelleği yeniler; sitede sıralama ayarı panelden değişir', function (string $key): void {
    [$class, , $list] = writingScreens()[$key];
    $first = panelWriting($class, ['title' => 'Bir', 'sort_order' => 1]);
    $second = panelWriting($class, ['title' => 'İki', 'sort_order' => 2]);
    $version = app(PageCache::class)->version();

    Livewire::test($list)->call('reorderTable', [(string) $second->id, (string) $first->id]);

    $log = AuditLog::query()->where('action', AuditAction::Update->value)->latest('id')->firstOrFail();

    expect($second->refresh()->sort_order)->toBeLessThan($first->refresh()->sort_order)
        ->and($log->summary)->toBe(['reorder' => [$second->id, $first->id]])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version);

    $before = $class::listOrder();
    $target = $before === WritingOrder::Manual ? WritingOrder::Date : WritingOrder::Manual;
    $orderVersion = app(PageCache::class)->version();

    Livewire::test($list)
        ->assertActionVisible('listOrder')
        ->mountAction('listOrder')
        ->assertSchemaStateSet(['order' => $before])
        ->fillForm(['order' => $target->value])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Sıralama kaydedildi');

    expect($class::listOrder())->toBe($target)
        ->and(AuditLog::query()->latest('id')->value('summary'))->toBe([
            'settings' => [$class::orderSettingKey()],
            'from' => $before->value,
            'to' => $target->value,
        ])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($orderVersion);

    $auditCount = AuditLog::query()->count();
    $stableVersion = app(PageCache::class)->version();

    Livewire::test($list)
        ->mountAction('listOrder')
        ->fillForm(['order' => $target->value])
        ->callMountedAction()
        ->assertNotified('Sıralama zaten güncel');

    expect(AuditLog::query()->count())->toBe($auditCount)
        ->and(app(PageCache::class)->version())->toBe($stableVersion);
})->with(['makale', 'deneme'])->group('TG-SEC-06', 'TG-APP-24');

test('panel listesi sitedeki sırayla açılır', function (): void {
    $old = panelWriting(Article::class, ['title' => 'Eski', 'signed_at' => '2026-01-01', 'sort_order' => 2]);
    $new = panelWriting(Article::class, ['title' => 'Yeni', 'signed_at' => '2026-06-01', 'sort_order' => 1]);
    $older = panelWriting(Article::class, ['title' => 'En eski', 'signed_at' => '2025-01-01', 'sort_order' => 3]);

    Livewire::test(ListArticles::class)->assertCanSeeTableRecords([$new, $old, $older], inOrder: true);

    Article::setListOrder(WritingOrder::Manual);
    $new->update(['sort_order' => 5]);

    Livewire::test(ListArticles::class)->assertCanSeeTableRecords([$old, $older, $new], inOrder: true);
});

test('arşivdeki yazı "Yayında" + ileri tarihle zamanlanmaz; hata tarih alanının altında görünür', function (): void {
    $archived = panelWriting(Article::class, ['status' => ContentStatus::Archived, 'published_at' => Carbon::now()->subMonth()]);

    Livewire::test(EditArticle::class, ['record' => $archived->getRouteKey()])
        ->fillForm(['status' => 'published', 'published_at' => Carbon::now()->addDays(3)])
        ->call('save')
        ->assertHasFormErrors(['published_at']);

    // Zamanlanmışken arşive alınmış (tarihi hâlâ ileride) kayıt "Yayında" yapılınca zamanlanmaz: arayüz ileri tarihi
    // temizler ve kayıt kaydedildiği an yayına girer (#89, K-ED-22).
    $future = panelWriting(Article::class, ['title' => 'Arşivde bekleyen', 'status' => ContentStatus::Archived, 'published_at' => Carbon::now()->addWeek()]);

    Livewire::test(EditArticle::class, ['record' => $future->getRouteKey()])
        ->fillForm(['status' => 'published'])
        ->assertSet('data.published_at', null)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($archived->refresh()->status)->toBe(ContentStatus::Archived)
        ->and($future->refresh()->status)->toBe(ContentStatus::Published)
        ->and($future->published_at?->isFuture())->toBeFalse();
})->group('TG-APP-02', 'TG-TST-10');

test('kaydedince kısa adres alanı normalleştirilmiş adresi gösterir', function (): void {
    $article = panelWriting(Article::class);

    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm(['slug' => '  Özel ADRES İçin Şu Çağrı!! '])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet(['slug' => 'ozel-adres-icin-su-cagri']);

    expect($article->refresh()->slug)->toBe('ozel-adres-icin-su-cagri');
})->group('TG-APP-08', 'TG-TST-10');
