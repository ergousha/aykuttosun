<?php

declare(strict_types=1);

use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Media\MediaResource;
use App\Filament\Resources\Media\Pages\EditMedia;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Models\Media;
use App\Models\User;
use App\Support\Media\MediaUploader;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Media\CreatesMedia;
use Tests\Support\Media\MediaFixtures;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->fixtures = new MediaFixtures;
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

test('medya kütüphanesine yalnızca oturum açmış etkin Editör ve Admin girer', function (?User $user, int $status): void {
    $media = CreatesMedia::make();

    if ($user instanceof User) {
        $this->actingAs($user);
    }

    $this->get(MediaResource::getUrl('index'))->assertStatus($status);
    $this->get(MediaResource::getUrl('edit', ['record' => $media]))->assertStatus($status);
})->with([
    'ziyaretçi' => [fn (): ?User => null, 302],
    'rolsüz kullanıcı' => [fn (): User => User::factory()->create(), 403],
    'pasif editör' => [fn (): User => User::factory()->editor()->inactive()->create(), 403],
    'editör' => [fn (): User => User::factory()->editor()->create(), 200],
    'yönetici' => [fn (): User => User::factory()->admin()->create(), 200],
])->group('TG-SEC-12', 'TG-APP-01');

test('policy: editör ve admin yönetir, kalıcı silme yalnızca admin', function (): void {
    $media = CreatesMedia::make();
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $none = User::factory()->create();

    foreach (['view', 'update', 'delete', 'restore'] as $ability) {
        expect($editor->can($ability, $media))->toBeTrue()
            ->and($none->can($ability, $media))->toBeFalse();
    }

    expect($editor->can('create', Media::class))->toBeTrue()
        ->and($none->can('create', Media::class))->toBeFalse()
        ->and($editor->can('forceDelete', $media))->toBeFalse()
        ->and($admin->can('forceDelete', $media))->toBeTrue();
})->group('TG-SEC-12', 'TG-APP-01');

test('menüde Medya grubunda görünür', function (): void {
    expect(MediaResource::getNavigationGroup())->toBe(NavigationGroup::Media)
        ->and(MediaResource::getNavigationLabel())->toBe('Medya Kütüphanesi')
        ->and(MediaResource::getUrl('index'))->toEndWith('/panel/medya');
});

test('ızgara ve liste görünümü; türe göre süzme ve arama', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $image = CreatesMedia::make(attributes: ['title' => 'Ney Fotoğrafı']);
    $audio = CreatesMedia::make(MediaType::Audio, attributes: ['title' => 'Sohbet Kaydı', 'duration' => 61]);
    $pdf = CreatesMedia::make(MediaType::Pdf, MediaStatus::Pending, attributes: ['title' => 'Risale', 'page_count' => 12]);

    Livewire::test(ListMedia::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$image, $audio, $pdf])
        ->assertSee('Ses · 1,2 KB · 1:01')
        ->filterTable('type', MediaType::Audio->value)
        ->assertCanSeeTableRecords([$audio])
        ->assertCanNotSeeTableRecords([$image, $pdf]);

    Livewire::test(ListMedia::class)
        ->call('setLayout', ListMedia::LAYOUT_LIST)
        ->assertSet('gorunum', ListMedia::LAYOUT_LIST)
        ->assertSee('PDF · 1,2 KB · 12 sayfa')
        ->searchTable('Ney')
        ->assertCanSeeTableRecords([$image])
        ->assertCanNotSeeTableRecords([$audio, $pdf]);
})->group('TG-APP-19');

test('sürükle-bırak alanından birden çok dosya yüklenir; izinsiz dosya bildirilir', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    $files = [
        new UploadedFile($this->fixtures->jpeg(300, 200), 'kapak.jpg', test: true),
        new UploadedFile($this->fixtures->mp3(), 'sohbet.mp3', test: true),
        new UploadedFile($this->fixtures->phpAsJpeg(), 'kabuk.jpg', test: true),
    ];

    $result = ListMedia::storeUploads($files, 'Arşiv', app(MediaUploader::class));

    expect($result['uploaded'])->toBe(2)
        ->and($result['queued'])->toBe(0)
        ->and($result['rejected'])->toHaveCount(1)
        ->and($result['rejected'][0])->toStartWith('kabuk.jpg: Bu dosya türü yüklenemez')
        ->and(Media::query()->pluck('credit')->unique()->all())->toBe(['Arşiv'])
        ->and(Media::query()->pluck('type')->map->value->sort()->values()->all())->toBe(['audio', 'image']);
})->group('TG-APP-19', 'TG-SEC-11');

test('yükleme işlemi panelde çalışır; izinsiz dosya diğerlerini engellemez', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(ListMedia::class)
        ->assertActionVisible('upload')
        ->mountAction('upload')
        ->set('mountedActions.0.data.files', [
            UploadedFile::fake()->createWithContent('poster.png', (string) file_get_contents($this->fixtures->png(200, 100))),
            UploadedFile::fake()->createWithContent('belge.pdf', (string) file_get_contents($this->fixtures->pdf())),
            UploadedFile::fake()->createWithContent('kabuk.jpg', (string) file_get_contents($this->fixtures->phpAsJpeg())),
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        // Filament test yardımcısı bildirimleri ilk denetimde tüketir; başarı sayısı veritabanından doğrulanır.
        ->assertNotified('1 dosya yüklenemedi');

    expect(Media::query()->orderBy('id')->pluck('original_name')->all())->toBe(['poster.png', 'belge.pdf'])
        ->and(Media::query()->where('status', MediaStatus::Ready->value)->count())->toBe(2);
})->group('TG-APP-19', 'TG-SEC-12');

test('düzenleme: başlık, alternatif metin, kaynak; önizleme ve kullanım listesi', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $media = CreatesMedia::make();
    $article = TestArticle::query()->create(['title' => 'Kullanan Makale']);
    $article->syncMedia(MediaRole::Cover, $media);

    Livewire::test(EditMedia::class, ['record' => $media->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('Bu dosya nerede kullanılıyor')
        ->assertSee('Kullanan Makale')
        ->assertSee('Kapak görseli')
        ->assertSee($media->url() ?? '')
        ->fillForm(['title' => 'Yeni Başlık', 'alt' => 'Ney üfleyen kişi', 'credit' => 'Fotoğraf: A. Yılmaz'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($media->refresh()->only(['title', 'alt', 'credit']))->toBe([
        'title' => 'Yeni Başlık',
        'alt' => 'Ney üfleyen kişi',
        'credit' => 'Fotoğraf: A. Yılmaz',
    ]);
})->group('TG-APP-19');

test('kullanımdaki dosyanın silme işlemi kapalıdır; kullanılmayan silinir', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $used = CreatesMedia::make();
    $free = CreatesMedia::make();
    TestArticle::query()->create(['title' => 'Makale'])->syncMedia(MediaRole::Cover, $used);

    Livewire::test(EditMedia::class, ['record' => $used->getRouteKey()])
        ->assertActionDisabled(DeleteAction::class)
        ->assertActionDisabled(ForceDeleteAction::class);

    Livewire::test(ListMedia::class)
        ->callTableBulkAction('delete', [$used, $free])
        ->assertNotified('1 dosya silindi.');

    expect(Media::query()->find($used->id))->not->toBeNull()
        ->and(Media::withTrashed()->find($free->id)?->trashed())->toBeTrue();

    Livewire::test(EditMedia::class, ['record' => $free->getRouteKey()])
        ->callAction(ForceDeleteAction::class);

    expect(Media::withTrashed()->find($free->id))->toBeNull();
})->group('TG-APP-19');

test('editör kalıcı silemez', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $media = CreatesMedia::make();
    $media->delete();

    Livewire::test(EditMedia::class, ['record' => $media->getRouteKey()])
        ->assertActionHidden(ForceDeleteAction::class);
})->group('TG-SEC-12');
