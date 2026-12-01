<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockType;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\TefekkurilikPage;
use App\Domain\Text\TurkishNormalizer;
use App\Models\Page;
use Tests\Support\CommitsForFullText;

uses(CommitsForFullText::class);

beforeEach(function (): void {
    $this->commitForFullTextSearch('pages');
});

test('arama metni sayfanın tüm metin alanlarını kapsar ve Türkçe normalleştirilir', function (): void {
    $biography = Page::factory()->system(PageTemplate::Biography)->create([
        'subtitle' => 'Eğitimci · Neyzen',
        'meta_description' => 'Kısa açıklama',
    ]);
    $tefekkurilik = Page::factory()->system(PageTemplate::Tefekkurilik)->create();
    $tefekkurilikAlt = Page::factory()->create([
        'template' => PageTemplate::TefekkurilikAlt,
        'title' => 'Tefekkür Denizi İrfân Okulu',
        'slug' => 'tefekkur-denizi-irfan-okulu',
        'body' => TefekkurilikPage::schoolBody(),
    ]);
    $guide = Page::factory()->system(PageTemplate::AppGuide)->create();
    $contact = Page::factory()->system(PageTemplate::Contact)->create(['fields' => ['school_heading' => 'İrfân Okulu', 'author_heading' => 'Yazar']]);
    $general = Page::factory()->create([
        'title' => 'Hakkımızda',
        'body' => [['type' => BlockType::Quote->value, 'data' => ['text' => 'Tefekkür **ibadettir**', 'source' => 'Hadîs-i Şerîf']]],
    ]);

    expect($biography->search_text)->toBe(TurkishNormalizer::searchable($biography->searchableText()))
        ->and($biography->search_text)->toContain('eğitimci', 'neyzen', 'kısa açıklama', 'müzik terapi', 'zümer suresi', 'bilgi hikmete dönüşmelidir', 'islam ahlakı')
        ->and($tefekkurilik->search_text)->toContain('tefekkürilik', 'tefekküri', 'ihlasla')
        ->and($tefekkurilikAlt->search_text)->toContain('tefekkür denizi irfan okulu', 'irfan mektebidir', 'kur an ı kerim')
        ->and($guide->search_text)->toContain('safari', 'ana ekrana ekle', 'neden ekleyeyim')
        ->and($guide->search_text)->not->toContain('ios share')
        ->and($contact->search_text)->toContain('irfan okulu', 'yazar')
        ->and($general->search_text)->toContain('tefekkür ibadettir', 'hadis i şerif');
})->group('TG-DB-06');

test('sayfalar şapka ve büyük/küçük harf farkı gözetilmeden aranır', function (string $query): void {
    Page::factory()->create(['title' => 'İrfân Meclisi']);
    Page::factory()->create(['title' => 'Başka Sayfa', 'subtitle' => 'Sohbet takvimi', 'body' => null]);

    expect(Page::query()->search($query)->pluck('title')->all())->toBe(['İrfân Meclisi']);
})->with(['irfan', 'İRFÂN', 'irfân', 'meclis'])->group('TG-DB-06');
