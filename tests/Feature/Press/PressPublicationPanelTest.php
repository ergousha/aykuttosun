<?php

declare(strict_types=1);

use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Press\PressMedium;
use App\Domain\Press\PressWorkType;
use App\Domain\Publishing\ContentStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\PressPublications\Pages\CreatePressPublication;
use App\Filament\Resources\PressPublications\Pages\EditPressPublication;
use App\Filament\Resources\PressPublications\Pages\ListPressPublications;
use App\Filament\Resources\PressPublications\PressPublicationResource;
use App\Models\PressPublication;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Filament::setCurrentPanel('panel');
});

test('panel menüsünde Yazılar altında Basında Yayımlananlar ve Dergiler / Gazeteler alt öğeleri bulunur', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    $items = PressPublicationResource::getNavigationItems();

    expect($items)->toHaveCount(1);

    /** @var NavigationItem $parent */
    $parent = $items[0];
    $children = array_values($parent->getChildItems());

    expect($parent->getGroup())->toBe(NavigationGroup::Writings)
        ->and($parent->getLabel())->toBe('Basında Yayımlananlar')
        ->and($children)->toHaveCount(2)
        ->and($children[0]->getLabel())->toBe('Dergiler')
        ->and($children[0]->getUrl())->toContain('tab=dergi')
        ->and($children[1]->getLabel())->toBe('Gazeteler')
        ->and($children[1]->getUrl())->toContain('tab=gazete');

    $this->get('/panel/basinda-yayimlananlar')->assertOk()
        ->assertSee('Basında Yayımlananlar')
        ->assertSee('Dergiler')
        ->assertSee('Gazeteler');
})->group('TG-APP-01');

test('Editör metinsiz (yalnızca kapak, PDF ve linkle) kayıt oluşturabilir ve güvensiz URL reddedilir', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $cover = CreatesMedia::make(MediaType::Image);
    $pdf = CreatesMedia::make(MediaType::Pdf);

    Livewire::test(CreatePressPublication::class)
        ->fillForm([
            'title' => 'Geçersiz Bağlantılı Kayıt',
            'medium' => PressMedium::Magazine->value,
            'publication_name' => 'Örnek Dergi',
            'published_on' => '2026-10-01',
            'work_type' => PressWorkType::Article->value,
            'external_url' => 'javascript:alert(1)',
            'status' => ContentStatus::Draft->value,
        ])
        ->call('create')
        ->assertHasFormErrors(['external_url']);

    Livewire::test(CreatePressPublication::class)
        ->fillForm([
            'title' => 'Sabah Gazetesi Röportajı',
            'medium' => PressMedium::Newspaper->value,
            'publication_name' => 'Kültür Gazetesi',
            'published_on' => '2026-11-12',
            'issue_info' => 'Sayfa 11',
            'work_type' => PressWorkType::Interview->value,
            'external_url' => 'https://example.org/roportaj',
            'cover' => $cover->id,
            'pdf' => $pdf->id,
            'status' => ContentStatus::Published->value,
            'published_at' => Carbon::now()->subHour()->format('Y-m-d H:i:s'),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $record = PressPublication::query()->where('title', 'Sabah Gazetesi Röportajı')->firstOrFail();

    expect($record->medium)->toBe(PressMedium::Newspaper)
        ->and($record->work_type)->toBe(PressWorkType::Interview)
        ->and($record->publication_name)->toBe('Kültür Gazetesi')
        ->and($record->issue_info)->toBe('Sayfa 11')
        ->and($record->safeExternalUrl())->toBe('https://example.org/roportaj')
        ->and($record->firstMedia(MediaRole::Cover)?->id)->toBe($cover->id)
        ->and($record->firstMedia(MediaRole::Pdf)?->id)->toBe($pdf->id);
})->group('TG-APP-01', 'TG-SEC-08');

test('liste ekranında Tümü, Dergiler ve Gazeteler sekmeleri ve sıralama ayarı çalışır', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    $magazine = PressPublication::query()->create([
        'title' => 'Dergi Çalışması',
        'medium' => PressMedium::Magazine,
        'publication_name' => 'İrfan Dergisi',
        'published_on' => '2026-10-01',
        'work_type' => PressWorkType::Article,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);
    $newspaper = PressPublication::query()->create([
        'title' => 'Gazete Çalışması',
        'medium' => PressMedium::Newspaper,
        'publication_name' => 'Anadolu Gazetesi',
        'published_on' => '2026-10-02',
        'work_type' => PressWorkType::Poem,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);

    Livewire::test(ListPressPublications::class)
        ->assertCanSeeTableRecords([$magazine, $newspaper])
        ->set('activeTab', PressMedium::Magazine->value)
        ->assertCanSeeTableRecords([$magazine])
        ->assertCanNotSeeTableRecords([$newspaper])
        ->set('activeTab', PressMedium::Newspaper->value)
        ->assertCanSeeTableRecords([$newspaper])
        ->assertCanNotSeeTableRecords([$magazine])
        ->callAction('listOrder', ['order' => ContentOrder::Manual->value])
        ->assertHasNoActionErrors();

    expect(PressPublication::listOrder())->toBe(ContentOrder::Manual);
});

test('düzenleme ekranı kaydı günceller, önizleme ve sürüm geçmişi sunar; kalıcı silme yalnızca Admin\'dedir', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();

    $record = PressPublication::query()->create([
        'title' => 'İlk Başlık',
        'medium' => PressMedium::Magazine,
        'publication_name' => 'Tefekkür Dergisi',
        'published_on' => '2026-09-01',
        'work_type' => PressWorkType::Essay,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);

    $this->actingAs($editor);
    Livewire::test(EditPressPublication::class, ['record' => $record->getRouteKey()])
        ->fillForm(['title' => 'Güncel Başlık'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertActionVisible('preview')
        ->assertActionVisible('revisionHistory');

    expect($record->refresh()->title)->toBe('Güncel Başlık')
        ->and($editor->can('delete', $record))->toBeTrue()
        ->and($editor->can('restore', $record))->toBeTrue()
        ->and($editor->can('forceDelete', $record))->toBeFalse()
        ->and($admin->can('forceDelete', $record))->toBeTrue();
})->group('TG-APP-01', 'TG-APP-03');
