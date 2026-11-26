<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentType;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\NavigationGroup;
use App\Filament\Resources\TalkSeries\Pages\CreateTalkSeries;
use App\Filament\Resources\TalkSeries\Pages\EditTalkSeries;
use App\Filament\Resources\TalkSeries\Pages\ListTalkSeries;
use App\Filament\Resources\TalkSeries\TalkSeriesResource;
use App\Models\AuditLog;
use App\Models\Revision;
use App\Models\TalkSeries;
use App\Models\User;
use App\Policies\ContentPolicy;
use App\Policies\TalkSeriesPolicy;
use App\Support\PageCache\PageCache;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
});

function panelSeries(array $attributes = []): TalkSeries
{
    return TalkSeries::query()->create([
        'title' => 'İrfan Sohbetleri',
        'summary' => 'Hakikati arayan gönüllerin buluştuğu bir irfan meclisi.',
        'description' => ['Birinci paragraf.', 'İkinci paragraf.'],
        ...$attributes,
    ]);
}

test('policy: Editör ve Admin yönetir; kalıcı silme yalnızca Admin; pasif kullanıcı hiçbir şey', function (): void {
    $series = panelSeries();
    $inactive = User::factory()->editor()->inactive()->create();

    expect(Gate::getPolicyFor(TalkSeries::class))->toBeInstanceOf(TalkSeriesPolicy::class)
        ->and(new TalkSeriesPolicy)->toBeInstanceOf(ContentPolicy::class);

    foreach (['viewAny', 'create', 'reorder', 'deleteAny', 'restoreAny'] as $ability) {
        expect($this->editor->can($ability, TalkSeries::class))->toBeTrue()
            ->and($this->admin->can($ability, TalkSeries::class))->toBeTrue()
            ->and($inactive->can($ability, TalkSeries::class))->toBeFalse();
    }

    foreach (['view', 'update', 'delete', 'restore'] as $ability) {
        expect($this->editor->can($ability, $series))->toBeTrue()
            ->and($this->admin->can($ability, $series))->toBeTrue()
            ->and($inactive->can($ability, $series))->toBeFalse();
    }

    expect($this->editor->can('forceDelete', $series))->toBeFalse()
        ->and($this->editor->can('forceDeleteAny', TalkSeries::class))->toBeFalse()
        ->and($this->admin->can('forceDelete', $series))->toBeTrue()
        ->and($this->admin->can('forceDeleteAny', TalkSeries::class))->toBeTrue();
})->group('TG-APP-01');

test('Sohbetler › Seriler ekranları Editör ve Admin için açılır; giriş yapmamış kullanıcı girişe gider', function (): void {
    $series = panelSeries();

    expect(TalkSeriesResource::getNavigationGroup())->toBe(NavigationGroup::Talks)
        ->and(TalkSeriesResource::getNavigationLabel())->toBe('Seriler');

    foreach ([$this->editor, $this->admin] as $user) {
        $this->actingAs($user);
        $this->get(TalkSeriesResource::getUrl('index'))->assertOk()->assertSee('İrfan Sohbetleri');
        $this->get(TalkSeriesResource::getUrl('create'))->assertOk()->assertSee('Platform bağlantıları');
        $this->get(TalkSeriesResource::getUrl('edit', ['record' => $series]))->assertOk()->assertSee('Sürüm geçmişi')->assertSee('Önizle');
    }

    auth()->logout();
    $this->get(TalkSeriesResource::getUrl('index'))->assertRedirect();
})->group('TG-APP-01');

test('yeni seri: liste adresi kimliğe çevrilir, paragraflar boş satırdan ayrılır, slug başlıktan üretilir', function (): void {
    Livewire::test(CreateTalkSeries::class)
        ->fillForm([
            'title' => 'Mesnevî Okumaları',
            'summary' => 'Mesnevî’den seçme beyitler.',
            'description' => "Birinci paragraf.\n\nİkinci paragraf\nikinci satırıyla.",
            'youtube_playlist_id' => 'https://www.youtube.com/playlist?list=PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht&si=x',
            'spotify_url' => 'https://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL',
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $series = TalkSeries::query()->sole();

    expect($series->slug)->toBe('mesnevi-okumalari')
        ->and($series->youtube_playlist_id)->toBe('PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht')
        ->and($series->description)->toBe(['Birinci paragraf.', "İkinci paragraf\nikinci satırıyla."])
        ->and($series->status)->toBe(ContentStatus::Published)
        ->and($series->created_by)->toBe($this->editor->id);

    Livewire::test(EditTalkSeries::class, ['record' => $series->getRouteKey()])
        ->assertFormSet(['description' => "Birinci paragraf.\n\nİkinci paragraf\nikinci satırıyla.", 'youtube_playlist_id' => 'PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht']);
});

test('geçersiz liste ve platform bağlantıları alanın altında Türkçe hata verir', function (string $field, string $value, string $message): void {
    Livewire::test(CreateTalkSeries::class)
        ->fillForm(['title' => 'Hatalı', 'summary' => 'Kısa.', $field => $value])
        ->call('create')
        ->assertHasFormErrors([$field])
        ->assertSee($message);

    expect(TalkSeries::query()->count())->toBe(0);
})->with([
    ['youtube_playlist_id', 'https://ornek.com/playlist?list=PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht', 'Geçerli bir YouTube oynatma listesi'],
    ['youtube_playlist_id', 'liste', 'Geçerli bir YouTube oynatma listesi'],
    ['spotify_url', 'http://open.spotify.com/show/x', 'Spotify bağlantısı https ile başlamalı'],
    ['apple_podcasts_url', 'https://podcasts.ornek.com/x', 'Apple Podcasts bağlantısı https ile başlamalı'],
    ['youtube_channel_url', 'https://vimeo.com/aykut', 'YouTube kanalı bağlantısı https ile başlamalı'],
]);

test('başlık ve kısa tanıtım zorunludur; yayın kuralı ihlali alanın altında görünür', function (): void {
    Livewire::test(CreateTalkSeries::class)
        ->fillForm(['title' => '', 'summary' => ''])
        ->call('create')
        ->assertHasFormErrors(['title' => 'required', 'summary' => 'required']);

    Livewire::test(CreateTalkSeries::class)
        ->fillForm(['title' => 'Geçmişe', 'summary' => 'Kısa.', 'status' => 'scheduled', 'published_at' => Carbon::now()->subHour()])
        ->call('create')
        ->assertHasFormErrors(['published_at']);

    expect(TalkSeries::query()->count())->toBe(0);
})->group('TG-APP-02');

test('podcast bağlantıları panelden kaldırılınca seri Podcastler sayfasından çıkar', function (): void {
    $series = panelSeries([
        'status' => ContentStatus::Published,
        'spotify_url' => 'https://open.spotify.com/show/a',
        'apple_podcasts_url' => 'https://podcasts.apple.com/tr/podcast/a/id1',
    ]);

    auth()->logout();
    $this->get('/podcastler')->assertSee('<h2>İrfan Sohbetleri</h2>', false);
    $this->actingAs($this->editor);

    Livewire::test(EditTalkSeries::class, ['record' => $series->getRouteKey()])
        ->fillForm(['spotify_url' => '', 'apple_podcasts_url' => '  '])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($series->refresh()->spotify_url)->toBeNull()
        ->and($series->apple_podcasts_url)->toBeNull();

    auth()->logout();
    $this->get('/podcastler')->assertDontSee('<h2>İrfan Sohbetleri</h2>', false);
})->group('TG-APP-13', 'TG-APP-24');

test('tablo elle sıralanır; sıralama denetim kaydı yazar ve önbelleği yeniler', function (): void {
    $first = panelSeries(['title' => 'Bir']);
    $second = panelSeries(['title' => 'İki']);
    $version = app(PageCache::class)->version();

    Livewire::test(ListTalkSeries::class)
        ->assertCanSeeTableRecords([$first, $second], inOrder: true)
        ->call('reorderTable', [(string) $second->id, (string) $first->id]);

    $log = AuditLog::query()->where('action', AuditAction::Update->value)->latest('id')->firstOrFail();

    expect($second->refresh()->sort_order)->toBeLessThan($first->refresh()->sort_order)
        ->and($log->summary)->toBe(['reorder' => [$second->id, $first->id]])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version)
        ->and(TalkSeries::query()->ordered()->pluck('title')->all())->toBe(['İki', 'Bir']);
})->group('TG-APP-24', 'TG-SEC-06');

test('tablo: durum rozeti, liste ve podcast göstergeleri, çöp kutusu süzgeci', function (): void {
    $live = panelSeries(['title' => 'Yayında', 'status' => ContentStatus::Published, 'youtube_playlist_id' => 'PLdf2b279aOWQ']);
    $draft = panelSeries(['title' => 'Taslak', 'spotify_url' => 'https://open.spotify.com/show/a']);
    $trashed = panelSeries(['title' => 'Silinen']);
    $trashed->delete();

    Livewire::test(ListTalkSeries::class)
        ->assertCanSeeTableRecords([$live, $draft])
        ->assertCanNotSeeTableRecords([$trashed])
        ->assertTableColumnStateSet('status', ContentStatus::Published, $live)
        ->assertTableColumnStateSet('playlist', true, $live)
        ->assertTableColumnStateSet('playlist', false, $draft)
        ->assertTableColumnStateSet('podcast', true, $draft)
        ->filterTable('status', 'draft')
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$live])
        ->resetTableFilters()
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$trashed]);
})->group('TG-APP-02');

test('çöp kutusu: Editör geri yükler; kalıcı silme yalnızca Admin\'de görünür ve çalışır', function (): void {
    $series = panelSeries();
    $series->delete();

    Livewire::test(ListTalkSeries::class)
        ->filterTable('trashed', false)
        ->assertActionVisible(TestAction::make('restore')->table($series))
        ->assertActionHidden(TestAction::make('forceDelete')->table($series))
        ->assertActionHidden(TestAction::make('forceDelete')->table()->bulk());

    Livewire::test(EditTalkSeries::class, ['record' => $series->getRouteKey()])
        ->assertActionVisible('restore')
        ->assertActionHidden('forceDelete')
        ->callAction('restore');

    expect($series->refresh()->trashed())->toBeFalse();

    $series->delete();
    $this->actingAs($this->admin);

    Livewire::test(ListTalkSeries::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('forceDelete')->table($series));

    expect(TalkSeries::withTrashed()->find($series->id))->toBeNull();
})->group('TG-APP-01');

test('TG-APP-04: sürüm geçmişi panelde görünür; "Bu sürüme dön" bağlantıları ve açıklamayı geri getirir', function (): void {
    $series = panelSeries(['spotify_url' => 'https://open.spotify.com/show/a']);
    $first = $series->latestRevision();

    Livewire::test(EditTalkSeries::class, ['record' => $series->getRouteKey()])
        ->fillForm(['title' => 'Değişti', 'spotify_url' => '', 'description' => 'Yeni.'])
        ->call('save')
        ->assertHasNoFormErrors();

    $series->refresh();

    expect(RevisionHistoryAction::make()->fieldLabels(EditTalkSeries::FIELD_LABELS)->descriptions($series)[$first?->id])
        ->toBe('Şu anki hâlinden farklı: Başlık, Detaylı açıklama, Spotify.');

    Livewire::test(EditTalkSeries::class, ['record' => $series->getRouteKey()])
        ->assertActionVisible('revisionHistory')
        ->callAction('revisionHistory', data: ['revision' => $first?->id])
        ->assertHasNoActionErrors()
        ->assertFormSet(['title' => 'İrfan Sohbetleri', 'spotify_url' => 'https://open.spotify.com/show/a', 'description' => "Birinci paragraf.\n\nİkinci paragraf."]);

    expect($series->refresh()->spotify_url)->toBe('https://open.spotify.com/show/a')
        ->and($series->latestRevision()?->event)->toBe(Revision::EVENT_RESTORED);
})->group('TG-APP-04');

test('TG-APP-03: Önizle, taslağın imzalı /onizleme/sohbet adresini açar', function (): void {
    $series = panelSeries();

    Livewire::test(EditTalkSeries::class, ['record' => $series->getRouteKey()])
        ->assertActionVisible('preview')
        ->mountAction('preview')
        ->assertActionMounted('preview');

    $url = (string) PreviewAction::make()->previewType(ContentType::Sohbet)->getPreviewUrl($series);

    expect($url)->toContain('/onizleme/sohbet/'.$series->id.'?expires=');

    auth()->logout();
    $this->get($url)->assertOk()->assertSee('<h1>İrfan Sohbetleri</h1>', false);
})->group('TG-APP-03');
