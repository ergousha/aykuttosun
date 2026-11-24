<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;
use App\Domain\Text\TurkishNormalizer;
use App\Models\Article;
use App\Models\Essay;
use Illuminate\Support\Carbon;
use Tests\Support\CommitsForFullText;

uses(CommitsForFullText::class);

beforeEach(function (): void {
    $this->commitForFullTextSearch('articles', 'essays');
});

test('arama metni başlık, alt başlık, özet ve tüm blok metinlerini Türkçe normalleştirilmiş olarak kapsar', function (): void {
    $article = Article::query()->create([
        'title' => 'İRFÂN Yolunda',
        'subtitle' => 'Kalbin Uyanışı',
        'excerpt' => 'Editörün Özeti',
        'body' => [
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş Bölümü']],
            ['type' => 'paragraph', 'data' => ['text' => '**Tevekkül** ve *şükür*[1]']],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Sabır maddesi']]],
            ['type' => 'arabic', 'data' => ['text' => 'إِنَّ اللَّهَ مَعَ الصَّابِرِينَ']],
            ['type' => 'quote', 'data' => ['text' => 'Alıntı metni', 'source' => 'Bakara, 2/153']],
            ['type' => 'couplet', 'data' => ['text' => "Birinci mısra\nİkinci mısra"]],
            ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Dipnot kaynağı']],
            ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun', 'date' => 'Üsküdar']],
        ],
    ]);

    $text = (string) $article->search_text;

    foreach (['irfan yolunda', 'Kalbin Uyanışı', 'Editörün Özeti', 'Giriş Bölümü', 'Tevekkül ve şükür', 'Sabır maddesi', 'إِنَّ اللَّهَ', 'Alıntı metni', 'Bakara, 2/153', 'İkinci mısra', 'Dipnot kaynağı', 'Aykut Tosun', 'Üsküdar'] as $needle) {
        expect($text)->toContain(TurkishNormalizer::searchable($needle));
    }
})->group('TG-DB-06');

test('arama büyük-küçük harf ve şapka farkını gözetmez: İRFÂN, irfan, irfân', function (string $term): void {
    $published = ['status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()];
    $article = Article::query()->create(['title' => 'İRFÂN Meclisi', ...$published]);
    $essay = Essay::query()->create(['title' => 'Gönül', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'İrfân sohbetleri']]], ...$published]);
    Article::query()->create(['title' => 'Başka bir yazı', ...$published]);

    expect(Article::query()->search($term)->pluck('id')->all())->toBe([$article->id])
        ->and(Essay::query()->search($term)->pluck('id')->all())->toBe([$essay->id])
        ->and(Article::query()->visible()->search($term.' meclis')->pluck('id')->all())->toBe([$article->id]);
})->with(['İRFÂN', 'irfan', 'irfân', 'İrfan'])->group('TG-DB-06');
