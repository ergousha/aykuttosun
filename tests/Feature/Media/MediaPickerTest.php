<?php

declare(strict_types=1);

use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Filament\Forms\Components\MediaPicker;
use App\Models\Media;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Livewire\MediaPickerTestForm;
use Tests\Support\Media\CreatesMedia;
use Tests\Support\Media\MediaFixtures;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->actingAs(User::factory()->editor()->create());
    $this->fixtures = new MediaFixtures;
    $this->article = TestArticle::query()->create(['title' => 'Makale']);
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

test('kayıtlı bağlar forma yüklenir ve kaydedilir', function (): void {
    [$a, $b, $c] = [CreatesMedia::make(), CreatesMedia::make(), CreatesMedia::make()];
    $audio = CreatesMedia::make(MediaType::Audio);
    $this->article->syncMedia(MediaRole::Cover, $a);
    $this->article->syncMedia(MediaRole::Image, [$b, $a]);

    Livewire::test(MediaPickerTestForm::class, ['record' => $this->article])
        ->assertSet('data.cover', $a->id)
        ->assertSet('data.gallery', [(string) $b->id, (string) $a->id])
        ->assertSet('data.audio', null)
        ->set('data.cover', $c->id)
        ->set('data.gallery', [(string) $c->id, (string) $b->id])
        ->set('data.audio', $audio->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($this->article->mediaIdsFor(MediaRole::Cover))->toBe([$c->id])
        ->and($this->article->mediaIdsFor(MediaRole::Image))->toBe([$c->id, $b->id])
        ->and($this->article->mediaIdsFor(MediaRole::Audio))->toBe([$audio->id]);

    Livewire::test(MediaPickerTestForm::class, ['record' => $this->article])
        ->set('data.audio')
        ->call('save');

    expect($this->article->mediaIdsFor(MediaRole::Audio))->toBe([]);
})->group('TG-APP-19');

test('yanlış türde medya kaydedilmez, alan hatası gösterilir', function (): void {
    $image = CreatesMedia::make();

    Livewire::test(MediaPickerTestForm::class, ['record' => $this->article])
        ->set('data.audio', $image->id)
        ->call('save')
        ->assertHasErrors(['data.audio']);

    expect($this->article->mediaIdsFor(MediaRole::Audio))->toBe([]);
})->group('TG-APP-19');

test('seçenekler rolün türüne göre süzülür, aranır ve etiketler kaçışlanır', function (): void {
    $image = CreatesMedia::make(attributes: ['title' => '<b>Ney</b> Fotoğrafı']);
    $other = CreatesMedia::make(attributes: ['title' => 'Kitap Kapağı']);
    $audio = CreatesMedia::make(MediaType::Audio, attributes: ['title' => 'Ney Taksimi']);

    $component = Livewire::test(MediaPickerTestForm::class, ['record' => $this->article]);
    $picker = $component->instance()->form->getComponent('cover');

    expect($picker)->toBeInstanceOf(MediaPicker::class);
    assert($picker instanceof MediaPicker);

    expect(array_keys($picker->getOptions()))->toEqualCanonicalizing([$image->id, $other->id])
        ->and(array_keys($picker->getSearchResults('ney')))->toBe([$image->id])
        ->and($picker->getSearchResults('%'))->toBe([])
        ->and($picker->getOptionLabel())->toBeNull()
        ->and($picker->getLabel())->toBe('Kapak görseli')
        ->and($picker->isMultiple())->toBeFalse();

    $label = MediaPicker::optionLabel($image);

    expect($label)->toContain('&lt;b&gt;Ney&lt;/b&gt; Fotoğrafı')
        ->not->toContain('<b>Ney</b>')
        ->toContain('<img src="/media/'.$image->path.'"')
        ->and(MediaPicker::optionLabel($audio))->not->toContain('<img')
        ->and(MediaPicker::optionLabel(CreatesMedia::make(MediaType::Pdf, MediaStatus::Pending)))->toContain('İşleniyor');

    $gallery = $component->instance()->form->getComponent('gallery');
    assert($gallery instanceof MediaPicker);
    expect($gallery->isMultiple())->toBeTrue()
        ->and($gallery->getLabel())->toBe('Galeri');
})->group('TG-APP-19');

test('seçiciden yeni dosya yüklenir ve seçilir', function (): void {
    $file = UploadedFile::fake()->createWithContent('yeni-kapak.png', (string) file_get_contents($this->fixtures->png(120, 80)));

    $component = Livewire::test(MediaPickerTestForm::class, ['record' => $this->article])
        ->mountFormComponentAction('cover', 'createOption')
        ->setFormComponentActionData(['file' => $file, 'title' => 'Yeni Kapak', 'alt' => 'Kapak'])
        ->callMountedFormComponentAction()
        ->assertHasNoFormComponentActionErrors();

    $media = Media::query()->sole();

    expect($media->title)->toBe('Yeni Kapak')
        ->and($media->alt)->toBe('Kapak')
        ->and($media->status)->toBe(MediaStatus::Ready);

    $component->assertSet('data.cover', $media->id)->call('save');

    expect($this->article->mediaIdsFor(MediaRole::Cover))->toBe([$media->id]);
})->group('TG-APP-19');

test('seçiciden yanlış türde veya tehlikeli dosya yüklenemez', function (): void {
    $audioAsCover = UploadedFile::fake()->createWithContent('ses.mp3', (string) file_get_contents($this->fixtures->mp3()));
    $php = UploadedFile::fake()->createWithContent('kapak.jpg', (string) file_get_contents($this->fixtures->jpegWithPhp()));

    foreach ([$audioAsCover, $php] as $file) {
        Livewire::test(MediaPickerTestForm::class, ['record' => $this->article])
            ->mountFormComponentAction('cover', 'createOption')
            ->setFormComponentActionData(['file' => $file])
            ->callMountedFormComponentAction()
            ->assertHasFormComponentActionErrors(['file']);
    }

    expect(Media::withTrashed()->count())->toBe(0);
})->group('TG-SEC-11');
