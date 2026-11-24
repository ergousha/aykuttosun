<?php

declare(strict_types=1);

use App\Domain\Blocks\TocEntry;
use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Pdf\PdfDraft;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Resources\Books\BookResource;
use App\Filament\Resources\Books\Pages\ListBooks;
use App\Jobs\CreateDraftFromPdf;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\User;
use App\Support\Media\MediaUploader;
use Database\Seeders\Support\FixtureMedia;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Kulliyat\KulliyatFixtures;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->editor = User::factory()->editor()->create();
    $this->actingAs($this->editor);
});

test('"PDF\'ten bölümlü taslak" seçilen seriyle işi kuyruğa alır; varsayılan seri ilk seridir', function (): void {
    Queue::fake();
    $first = KulliyatFixtures::series();
    $second = KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler']);
    $pdf = CreatesMedia::make(MediaType::Pdf);

    Livewire::test(ListBooks::class)
        ->assertActionVisible('pdfDraft')
        ->mountAction('pdfDraft')
        ->assertActionDataSet(['series_id' => $first->id])
        ->setActionData(['pdf' => $pdf->id, 'series_id' => $second->id])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Taslak hazırlanıyor');

    Queue::assertPushed(CreateDraftFromPdf::class, fn (CreateDraftFromPdf $job): bool => $job->type === ContentType::Eser
        && $job->mediaId === $pdf->id
        && $job->options === ['series_id' => $second->id, 'attach_pdf' => true]);

    Livewire::test(ListBooks::class)
        ->callAction('pdfDraft', data: ['pdf' => $pdf->id, 'series_id' => null])
        ->assertHasActionErrors(['series_id' => 'required']);
})->group('TG-APP-09');

test('örnek PDF bölümlü taslak eser olur: bölüm başlıkları içindekilerde, Taslak, sıradaki numara, PDF bağlı', function (): void {
    $series = KulliyatFixtures::series();
    KulliyatFixtures::book($series, ['title' => 'İnsan']);
    $pdf = app(MediaUploader::class)->upload(FixtureMedia::path('ornek-makale.pdf'), 'ornek-makale.pdf', expectedType: MediaType::Pdf);

    CreateDraftFromPdf::dispatchSync(ContentType::Eser, $pdf->id, $this->editor->id, ['series_id' => $series->id, 'attach_pdf' => true]);

    $book = Book::query()->where('title', 'Tevekkül ve Sabır Üzerine')->sole();
    $notification = $this->editor->notifications()->latest()->firstOrFail()->data;

    expect($book->status)->toBe(ContentStatus::Draft)
        ->and($book->published_at)->toBeNull()
        ->and($book->series_id)->toBe($series->id)
        ->and($book->series_number)->toBe(2)
        ->and(array_map(static fn (TocEntry $entry): string => $entry->text, $book->tableOfContents()))->toBe(['1. Giriş', 'Sabrın Mertebeleri', 'SONUÇ'])
        ->and($book->firstMedia(MediaRole::Pdf)?->id)->toBe($pdf->id)
        ->and($book->created_by)->toBe($this->editor->id)
        ->and($notification['actions'][0]['url'])->toBe(BookResource::getUrl('edit', ['record' => $book]));
})->group('TG-APP-09', 'TG-APP-12');

test('seri seçilmemiş veya silinmişse ilk seri; hiç seri yoksa taslak bir seri açılır', function (): void {
    $user = $this->editor;
    $draft = new PdfDraft('Başlıksız risale', [['type' => 'paragraph', 'data' => ['text' => 'Metin.']]]);
    $pdf = CreatesMedia::make(MediaType::Pdf);

    $orphan = Book::createDraftFromPdf($draft, $pdf, $user, []);
    $created = BookSeries::query()->sole();

    expect($orphan->getAttribute('series_id'))->toBe($created->id)
        ->and($created->title)->toBe('Adsız seri')
        ->and($created->isVisible())->toBeFalse();

    $chosen = KulliyatFixtures::series(['title' => 'Sonra eklenen']);
    $fallback = Book::createDraftFromPdf($draft, $pdf, $user, ['series_id' => 999_999]);
    $explicit = Book::createDraftFromPdf($draft, $pdf, $user, ['series_id' => (string) $chosen->id]);

    expect($fallback->getAttribute('series_id'))->toBe($created->id)
        ->and($fallback->getAttribute('series_number'))->toBe(2)
        ->and($explicit->getAttribute('series_id'))->toBe($chosen->id)
        ->and($explicit->getAttribute('series_number'))->toBe(1);
})->group('TG-APP-09');
