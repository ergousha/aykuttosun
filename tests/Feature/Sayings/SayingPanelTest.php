<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentOrder;
use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Domain\Sayings\ImportLine;
use App\Domain\Sayings\SimilarityThreshold;
use App\Filament\Actions\PreviewAction;
use App\Filament\Resources\Sayings\Pages\CreateSaying;
use App\Filament\Resources\Sayings\Pages\EditSaying;
use App\Filament\Resources\Sayings\Pages\ListSayings;
use App\Filament\Resources\Sayings\SayingImportAction;
use App\Filament\Resources\Sayings\SayingResource;
use App\Models\AuditLog;
use App\Models\DailyWisdomEntry;
use App\Models\Saying;
use App\Models\User;
use App\Support\PageCache\PageCache;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\DailyWisdom\WisdomFactory;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-11-24 10:00:00', 'Europe/Istanbul'));
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
});

test('Sözler ekranı editöre ve admine açılır; kalıcı silme yalnızca admin', function (): void {
    $saying = WisdomFactory::saying();

    foreach ([$this->editor, $this->admin] as $user) {
        $this->actingAs($user);
        $this->get(SayingResource::getUrl('index'))->assertOk()->assertSee('Niyet kalbin kıblesidir.');
        $this->get(SayingResource::getUrl('create'))->assertOk();
        $this->get(SayingResource::getUrl('edit', ['record' => $saying]))->assertOk();
    }

    expect($this->editor->can('delete', $saying))->toBeTrue()
        ->and($this->editor->can('restore', $saying))->toBeTrue()
        ->and($this->editor->can('reorder', Saying::class))->toBeTrue()
        ->and($this->editor->can('forceDelete', $saying))->toBeFalse()
        ->and($this->admin->can('forceDelete', $saying))->toBeTrue();

    $this->actingAs(User::factory()->editor()->create(['is_active' => false]));
    $this->get(SayingResource::getUrl('index'))->assertForbidden();
})->group('TG-APP-01');

test('mükerrer söz uyarısı: benzer sözler listelenir, onay işaretlenmeden kaydedilmez, işaretlenince kaydedilir', function (): void {
    $existing = WisdomFactory::saying('İhlas yoksa irfan kapısı açılmaz.');

    Livewire::test(CreateSaying::class)
        ->fillForm(['text' => 'İHLÂS yoksa İRFÂN kapısı açılmaz!'])
        ->assertSee('Benzer söz var')
        ->assertSee('Aynısı (#'.$existing->id.')')
        ->assertFormFieldVisible('confirm_duplicate')
        ->call('create')
        ->assertHasFormErrors(['confirm_duplicate' => 'accepted'])
        ->fillForm(['text' => 'İHLÂS yoksa İRFÂN kapısı açılmaz!', 'confirm_duplicate' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Saying::query()->count())->toBe(2);

    Livewire::test(CreateSaying::class)
        ->fillForm(['text' => 'İhlas yoksa irfan kapısı açılmaz ki.'])
        ->assertSee('benzer (#'.$existing->id.')')
        ->fillForm(['text' => 'Bambaşka, yepyeni bir söz.'])
        ->assertDontSee('Benzer söz var')
        ->assertFormFieldHidden('confirm_duplicate')
        ->call('create')
        ->assertHasNoFormErrors();
})->group('TG-APP-11');

test('düzenlenen söz kendisiyle karşılaştırılmaz; eşik ayardan okunur', function (): void {
    $saying = WisdomFactory::saying('Özlem vuslatın anahtarıdır.');
    WisdomFactory::saying('Sabır, Allah’ın nizamı içerisinde kendi fıtratınca yaşamaktır.');

    Livewire::test(EditSaying::class, ['record' => $saying->getRouteKey()])
        ->assertDontSee('Benzer söz var')
        ->fillForm(['text' => 'Sabır, Allah’ın nizamında kendi fıtratınca yaşamaktır.'])
        ->assertDontSee('Benzer söz var');

    settings()->set(SimilarityThreshold::KEY, 80);

    Livewire::test(EditSaying::class, ['record' => $saying->getRouteKey()])
        ->fillForm(['text' => 'Sabır, Allah’ın nizamında kendi fıtratınca yaşamaktır.'])
        ->assertSee('Benzer söz var')
        ->assertSee('%85 benzer');
})->group('TG-APP-11');

test('benzerlik eşiğini yalnızca admin değiştirir', function (): void {
    Livewire::test(ListSayings::class)->assertActionHidden('threshold');

    $this->actingAs($this->admin);

    Livewire::test(ListSayings::class)
        ->assertActionVisible('threshold')
        ->callAction('threshold', data: ['percent' => 85])
        ->assertHasNoActionErrors();

    expect(settings(SimilarityThreshold::KEY))->toBe(85)
        ->and(AuditLog::query()->latest('id')->value('summary'))->toBe(['settings' => [SimilarityThreshold::KEY]]);
})->group('TG-APP-11');

test('hızlı ekle: yalnızca metinle yayımlanmış söz ekler; mükerrer uyarısı burada da vardır', function (): void {
    WisdomFactory::saying('Niyet kalbin kıblesidir.');

    Livewire::test(ListSayings::class)
        ->callAction('quickAdd', data: ['text' => 'Niyet, kalbin kıblesidir', 'publish' => true])
        ->assertHasActionErrors(['confirm_duplicate']);

    Livewire::test(ListSayings::class)
        ->callAction('quickAdd', data: ['text' => 'Beklentiler nasibin önünde duvardır.', 'publish' => true])
        ->assertHasNoActionErrors()
        ->assertNotified('Söz eklendi');

    $added = Saying::query()->where('text', 'Beklentiler nasibin önünde duvardır.')->sole();

    expect($added->status)->toBe(ContentStatus::Published)
        ->and($added->isVisible())->toBeTrue()
        ->and($added->sort_order)->toBe(2)
        ->and($added->created_by)->toBe($this->editor->id);
})->group('TG-APP-11');

test('toplu içe aktarma: önizlemede tekrarlar işaretli ve seçilmemiş gelir; seçilenler sona eklenir', function (): void {
    $existing = WisdomFactory::saying('Niyet kalbin kıblesidir.');
    $lines = "Niyet kalbin kıblesidir.\n- Özlem vuslatın anahtarıdır.\nÖZLEM VUSLATIN ANAHTARIDIR\n“Dün ihmal ettiğin şey, bugün sınavın olur.”";

    expect(array_map(fn (ImportLine $line): string => $line->label().' — '.($line->warning() ?? 'yeni'), SayingImportAction::preview($lines, null)))->toBe([
        '1. satır — Aynısı var: #'.$existing->id,
        '2. satır — yeni',
        '3. satır — 2. satırın tekrarı',
        '4. satır — yeni',
    ]);

    Livewire::test(ListSayings::class)
        ->mountAction('import')
        ->fillForm(['lines' => $lines])
        ->goToNextWizardStep()
        ->assertHasNoFormErrors()
        ->assertSet('mountedActions.0.data.selected', ['1', '3'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('2 söz eklendi');

    expect(Saying::query()->orderBy('sort_order')->pluck('text')->all())->toBe([
        'Niyet kalbin kıblesidir.',
        'Özlem vuslatın anahtarıdır.',
        'Dün ihmal ettiğin şey, bugün sınavın olur.',
    ])->and(Saying::query()->where('status', ContentStatus::Published)->count())->toBe(3);
})->group('TG-APP-11');

test('toplu içe aktarma CSV dosyasından okur; taslak olarak eklenebilir', function (): void {
    $csv = UploadedFile::fake()->createWithContent('sozler.csv', "sıra;söz\n1;Zaman zât’ın zuhûrata teşrifidir.\n2;\"Aşk evvela yıkar; sonra imar eder.\"\n");

    Livewire::test(ListSayings::class)
        ->mountAction('import')
        ->fillForm(['csv' => $csv])
        ->goToNextWizardStep()
        ->assertSet('mountedActions.0.data.selected', ['0', '1'])
        ->fillForm(['status' => 'draft'])
        ->callMountedAction()
        ->assertNotified('2 söz eklendi');

    expect(Saying::query()->pluck('text')->all())->toBe(['Zaman zât’ın zuhûrata teşrifidir.', 'Aşk evvela yıkar; sonra imar eder.'])
        ->and(Saying::query()->where('status', ContentStatus::Draft)->count())->toBe(2);
})->group('TG-APP-11');

test('toplu içe aktarma: yapıştırılan metinle CSV birlikteyken CSV\'deki tekrar seçilmez ve kaynağıyla anılır', function (): void {
    $csv = UploadedFile::fake()->createWithContent('sozler.csv', "söz\nÜçüncü bambaşka bir cümle geliyor\nİkinci yepyeni söz burada duruyor\n");

    Livewire::test(ListSayings::class)
        ->mountAction('import')
        ->fillForm(['lines' => "Birinci yepyeni söz burada\nİkinci yepyeni söz burada duruyor", 'csv' => $csv])
        ->goToNextWizardStep()
        ->assertSet('mountedActions.0.data.selected', ['0', '1', '2'])
        ->callMountedAction()
        ->assertNotified('3 söz eklendi');

    expect(Saying::query()->where('text', 'İkinci yepyeni söz burada duruyor')->count())->toBe(1)
        ->and(SayingImportAction::preview("Birinci yepyeni söz burada\nİkinci yepyeni söz burada duruyor", null)[1]->label())->toBe('2. satır');
})->group('TG-APP-11', 'TG-TST-10');

test('toplu içe aktarma boş girdide ilerlemez', function (): void {
    Livewire::test(ListSayings::class)
        ->mountAction('import')
        ->fillForm(['lines' => ''])
        ->goToNextWizardStep()
        ->assertHasFormErrors(['lines']);
});

test('"Günün Sözü Olarak Ata" sözü bugüne veya seçilen güne atar ve ana sayfaya taşır', function (): void {
    $saying = WisdomFactory::saying('Atanan söz.');
    WisdomFactory::saying('Havuzdaki diğer söz.');

    Livewire::test(ListSayings::class)
        ->assertTableActionVisible('assignToCalendar', $saying)
        ->callTableAction('assignToCalendar', $saying)
        ->assertHasNoTableActionErrors()
        ->assertNotified('24.11.2026 için günün sözü olarak atandı');

    expect(DailyWisdomEntry::query()->whereDate('date', '2026-11-24')->value('saying_id'))->toBe($saying->id);

    Livewire::test(EditSaying::class, ['record' => $saying->getRouteKey()])
        ->callAction(TestAction::make('assignToCalendar'), data: ['date' => '2026-12-01'])
        ->assertNotified('01.12.2026 için günün sözü olarak atandı');

    expect(DailyWisdomEntry::query()->whereDate('date', '2026-12-01')->value('saying_id'))->toBe($saying->id);

    auth()->logout();
    $this->get('/')->assertSee('data-test="gunun-sozu-metin">Atanan söz.<', false);
})->group('TG-APP-06', 'TG-APP-11');

test('taslak söz atanınca uyarı verilir', function (): void {
    $draft = WisdomFactory::saying('Taslak söz.', ['status' => ContentStatus::Draft, 'published_at' => null]);

    Livewire::test(ListSayings::class)
        ->callTableAction('assignToCalendar', $draft, data: ['date' => '2026-11-25'])
        ->assertNotified();

    expect(DailyWisdomEntry::query()->whereDate('date', '2026-11-25')->value('saying_id'))->toBe($draft->id);
})->group('TG-APP-06');

test('elle sıralama denetim kaydı yazar ve önbelleği yeniler', function (): void {
    [$a, $b, $c] = [WisdomFactory::saying('A.'), WisdomFactory::saying('B.'), WisdomFactory::saying('C.')];
    $version = app(PageCache::class)->version();

    Livewire::test(ListSayings::class)->call('reorderTable', [(string) $c->id, (string) $a->id, (string) $b->id]);

    expect(Saying::query()->orderBy('sort_order')->pluck('id')->all())->toBe([$c->id, $a->id, $b->id])
        ->and(AuditLog::query()->latest('id')->value('summary'))->toBe(['reorder' => [$c->id, $a->id, $b->id]])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version);
})->group('TG-APP-24');

test('söz düzenleme: önizleme, sürüm geçmişi, ses dosyası ve yayın alanları', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $saying = WisdomFactory::saying('İlk hâl.');
    $audio = CreatesMedia::make(MediaType::Audio);

    Livewire::test(EditSaying::class, ['record' => $saying->getRouteKey()])
        ->assertActionVisible('preview')
        ->assertActionVisible('revisionHistory')
        ->fillForm(['text' => 'İkinci hâl.', 'audio' => $audio->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($saying->refresh()->text)->toBe('İkinci hâl.')
        ->and($saying->mediaIdsFor(MediaRole::Audio))->toBe([$audio->id])
        ->and(PreviewAction::make()->previewType(ContentType::Soz)->getPreviewUrl($saying))->toContain('/onizleme/soz/'.$saying->id.'?');

    $saying->restoreRevision($saying->revisions()->first());

    expect($saying->refresh()->text)->toBe('İlk hâl.')->and($saying->revisions()->count())->toBe(3);
})->group('TG-APP-03', 'TG-APP-04', 'TG-APP-21');

test('söz önizlemesi taslak sözü kartlarıyla gösterir; imzasız adres 403', function (): void {
    $draft = WisdomFactory::saying('Önizlenen taslak söz.', ['status' => ContentStatus::Draft, 'published_at' => null]);

    $this->get('/onizleme/soz/'.$draft->id)->assertForbidden();
    $this->get(app(PreviewUrl::class)->generate('soz', $draft->id))
        ->assertOk()
        ->assertSee('data-test="gunun-sozu"', false)
        ->assertSee('data-test="soz-karti"', false)
        ->assertSee('Önizlenen taslak söz.')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(app(PreviewUrl::class)->generate('soz', 99999))->assertNotFound();
})->group('TG-APP-03');

test('yayın durumları: taslak ve ileri tarihli söz görünmez, saati gelince görünür; arşiv görünmez', function (): void {
    $scheduled = WisdomFactory::saying('Zamanlanmış söz.', ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addHour()]);
    $archived = WisdomFactory::saying('Arşivlenmiş söz.');
    $archived->archive();

    $this->get('/sozler')->assertDontSee('Zamanlanmış söz.')->assertDontSee('Arşivlenmiş söz.');

    $this->travel(61)->minutes();

    $this->get('/sozler')->assertSee('Zamanlanmış söz.')->assertDontSee('Arşivlenmiş söz.');
    expect($scheduled->refresh()->effectiveStatus())->toBe(ContentStatus::Published);
})->group('TG-APP-02', 'TG-APP-24');

test('söz kaydı denetim kaydına yazılır', function (): void {
    $saying = WisdomFactory::saying('Denetlenen söz.');
    $saying->update(['text' => 'Denetlenen söz, düzeltilmiş.']);

    expect(AuditLog::query()->where('auditable_type', 'soz')->where('auditable_id', $saying->id)->pluck('action')->all())
        ->toBe([AuditAction::Create, AuditAction::Update]);
});

test('panelde Sözler tablosu varsayılan olarak yeniden eskiye açılır ve "Sitede sıralama" ayarı denetim kaydı ile önbellek yeniler', function (): void {
    $old = WisdomFactory::saying('Eski söz.', ['sort_order' => 1, 'published_at' => Carbon::now()->subDays(3)]);
    $new = WisdomFactory::saying('Yeni söz.', ['sort_order' => 2, 'published_at' => Carbon::now()->subDay()]);
    $version = app(PageCache::class)->version();

    Livewire::test(ListSayings::class)
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->assertTableColumnVisible('published_at')
        ->assertTableColumnExists('created_at')
        ->assertActionVisible('listOrder')
        ->mountAction('listOrder')
        ->assertSchemaStateSet(['order' => ContentOrder::Date])
        ->fillForm(['order' => ContentOrder::Manual->value])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Sıralama kaydedildi');

    expect(Saying::listOrder())->toBe(ContentOrder::Manual)
        ->and(settings(Saying::orderSettingKey()))->toBe('manual')
        ->and(AuditLog::query()->latest('id')->value('summary'))->toBe([
            'settings' => [Saying::orderSettingKey()],
            'from' => 'date',
            'to' => 'manual',
        ])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version);

    $auditCount = AuditLog::query()->count();
    $stableVersion = app(PageCache::class)->version();

    Livewire::test(ListSayings::class)
        ->assertCanSeeTableRecords([$old, $new], inOrder: true)
        ->mountAction('listOrder')
        ->fillForm(['order' => ContentOrder::Manual->value])
        ->callMountedAction()
        ->assertNotified('Sıralama zaten güncel');

    expect(AuditLog::query()->count())->toBe($auditCount)
        ->and(app(PageCache::class)->version())->toBe($stableVersion);
})->group('TG-SEC-06', 'TG-APP-24');
