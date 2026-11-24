<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Pdf\PdfDrafter;
use App\Domain\Publishing\ContentStatus;
use App\Jobs\CreateDraftFromPdf;
use App\Models\User;
use App\Support\Content\ContentModels;
use App\Support\Media\MediaUploader;
use Database\Seeders\Support\FixtureMedia;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Filament\TestArticlePanel;
use Tests\Support\Filament\TestArticles\Pages\ListTestArticles;
use Tests\Support\Filament\TestArticles\TestArticleResource;
use Tests\Support\Media\CreatesMedia;
use Tests\Support\Media\MediaFixtures;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    TestArticlePanel::register();
    $this->editor = User::factory()->editor()->create();
    $this->actingAs($this->editor);
});

/**
 * @return array{title: string, body: string, actions: list<array<string, mixed>>}
 */
function lastNotification(User $user): array
{
    $notification = $user->notifications()->latest()->firstOrFail();

    return $notification->data;
}

test('"PDF\'ten taslak oluştur" seçilen PDF için işi kuyruğa alır ve bilgi verir', function (): void {
    Queue::fake();
    $pdf = CreatesMedia::make(MediaType::Pdf);

    Livewire::test(ListTestArticles::class)
        ->assertActionVisible('pdfDraft')
        ->callAction('pdfDraft', data: ['pdf' => $pdf->id])
        ->assertHasNoActionErrors()
        ->assertNotified('Taslak hazırlanıyor');

    Queue::assertPushed(CreateDraftFromPdf::class, fn (CreateDraftFromPdf $job): bool => $job->type === ContentType::Makale
        && $job->mediaId === $pdf->id
        && $job->userId === $this->editor->id
        && $job->options === ['attach_pdf' => true]);
})->group('TG-APP-09');

test('PDF seçilmeden iş başlamaz; görsel seçilemez', function (): void {
    Queue::fake();
    $image = CreatesMedia::make(MediaType::Image);

    Livewire::test(ListTestArticles::class)
        ->callAction('pdfDraft', data: ['pdf' => null])
        ->assertHasActionErrors(['pdf' => 'required']);

    Livewire::test(ListTestArticles::class)
        ->callAction(TestAction::make('pdfDraft'), data: ['pdf' => $image->id])
        ->assertHasActionErrors(['pdf']);

    Queue::assertNothingPushed();
})->group('TG-APP-09');

test('iş örnek PDF\'ten taslak oluşturur; durum her zaman Taslak, PDF bağlanır, bildirimde "Taslağı aç"', function (): void {
    $pdf = app(MediaUploader::class)->upload(FixtureMedia::path('ornek-makale.pdf'), 'ornek-makale.pdf', expectedType: MediaType::Pdf);
    auth()->logout();

    CreateDraftFromPdf::dispatchSync(ContentType::Makale, $pdf->id, $this->editor->id, ['attach_pdf' => true, 'status' => 'published']);

    $article = TestArticle::query()->sole();
    $notification = lastNotification($this->editor);

    expect($article->title)->toBe('Tevekkül ve Sabır Üzerine')
        ->and($article->status)->toBe(ContentStatus::Draft)
        ->and($article->published_at)->toBeNull()
        ->and($article->body)->toHaveCount(11)
        ->and($article->created_by)->toBe($this->editor->id)
        ->and($article->firstMedia(MediaRole::Pdf)?->id)->toBe($pdf->id)
        ->and($article->latestRevision()?->user_id)->toBe($this->editor->id)
        ->and($notification['title'])->toBe('Taslak hazır: Tevekkül ve Sabır Üzerine')
        ->and($notification['actions'][0]['label'])->toBe('Taslağı aç')
        ->and($notification['actions'][0]['url'])->toBe(TestArticleResource::getUrl('edit', ['record' => $article]))
        ->and(auth()->user())->toBeNull();
})->group('TG-APP-09');

test('metinsiz PDF, bulunamayan medya ve desteklenmeyen tür Türkçe hata bildirimi verir', function (string $case, string $message): void {
    $fixtures = new MediaFixtures;
    $scanned = app(MediaUploader::class)->upload($fixtures->pdf(2), 'tarama.pdf');
    $fixtures->cleanup();

    [$type, $mediaId] = match ($case) {
        'metinsiz' => [ContentType::Makale, $scanned->id],
        'medya yok' => [ContentType::Makale, 999_999],
        'görsel' => [ContentType::Makale, CreatesMedia::make(MediaType::Image)->id],
        'tür' => [ContentType::Ayet, $scanned->id],
    };

    CreateDraftFromPdf::dispatchSync($type, $mediaId, $this->editor->id);

    $notification = lastNotification($this->editor);

    expect(TestArticle::query()->count())->toBe(0)
        ->and($notification['title'])->toBe('PDF\'ten taslak oluşturulamadı')
        ->and($notification['body'])->toContain($message);
})->with([
    'metinsiz' => ['metinsiz', 'seçilebilir metin bulunamadı'],
    'medya yok' => ['medya yok', 'Seçilen PDF bulunamadı'],
    'görsel' => ['görsel', 'Seçilen PDF bulunamadı'],
    'tür' => ['tür', 'Âyet için PDF\'ten taslak oluşturulamıyor'],
])->group('TG-APP-09');

test('işlenmekte olan PDF için iş yeniden denenir; kullanıcı yoksa sessizce biter', function (): void {
    $pending = CreatesMedia::make(MediaType::Pdf, MediaStatus::Pending);

    $job = new CreateDraftFromPdf(ContentType::Makale, $pending->id, $this->editor->id)->withFakeQueueInteractions();
    $job->handle(app(ContentModels::class), app(PdfDrafter::class));
    $job->assertReleased(CreateDraftFromPdf::RETRY_SECONDS);

    $orphan = new CreateDraftFromPdf(ContentType::Makale, $pending->id, 999_999)->withFakeQueueInteractions();
    $orphan->handle(app(ContentModels::class), app(PdfDrafter::class));
    $orphan->assertNotReleased();

    expect($this->editor->notifications()->count())->toBe(0);
})->group('TG-APP-09');

test('beklenmeyen hata kullanıcıya bildirilir ve günlüğe yazılır', function (): void {
    new CreateDraftFromPdf(ContentType::Makale, 1, $this->editor->id)->failed(new RuntimeException('patladı'));

    expect(lastNotification($this->editor)['body'])->toContain('Beklenmeyen bir hata');
})->group('TG-APP-09');

test('örnek medya: test ortamında gerçek public/media\'ya yazmaz; sahte diskte bir kez yükler', function (): void {
    expect(FixtureMedia::available())->toBeTrue();

    $audio = FixtureMedia::audio();
    $again = FixtureMedia::audio(title: 'Başka ad');
    $pdf = FixtureMedia::pdf();
    $image = FixtureMedia::image();

    expect($audio?->id)->toBe($again?->id)
        ->and($audio?->status)->toBe(MediaStatus::Ready)
        ->and($audio?->duration)->toBeGreaterThanOrEqual(1)
        ->and($pdf?->page_count)->toBe(2)
        ->and($image?->width)->toBe(640)
        ->and($image?->alt)->not->toBeEmpty()
        ->and(Storage::disk('media')->exists((string) $audio?->path))->toBeTrue();

    app('filesystem')->forgetDisk('media');
    config(['filesystems.disks.media.root' => public_path('media')]);

    expect(FixtureMedia::available())->toBeFalse()
        ->and(FixtureMedia::audio('sessiz'))->toBeNull();
})->group('TG-APP-21');

test('örnek medya: bilinmeyen anahtar açık bir hata verir', function (): void {
    FixtureMedia::image('olmayan');
})->throws(InvalidArgumentException::class, 'Örnek medya dosyası yok: olmayan.jpg');
