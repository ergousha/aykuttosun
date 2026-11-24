<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockDocument;
use App\Domain\Blocks\BlockType;
use App\Domain\Blocks\LegacyTextConverter;
use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Pdf\PdfDraft;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Writings\WritingOrder;
use App\Models\Article;
use App\Models\Essay;
use App\Models\Media;
use App\Models\Revision;
use App\Models\User;
use App\Models\Writing;
use App\Policies\ArticlePolicy;
use App\Policies\EssayPolicy;
use App\Support\PageCache\PageCache;
use Database\Seeders\Modules\YazilarSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\Media\CreatesMedia;

/**
 * @param  class-string<Writing>  $class
 * @param  array<string, mixed>  $attributes
 */
function writingRecord(array $attributes = [], string $class = Article::class): Writing
{
    return $class::query()->create([
        'title' => 'İhlâs Üzerine',
        'body' => [['type' => 'paragraph', 'data' => ['text' => 'İhlâs, amelin ruhudur.']]],
        ...$attributes,
    ]);
}

/**
 * Bloklardan eski gövde metnini geri kurar (LegacyTextConverter::fromBody'nin tersi).
 */
function legacyBodyFromBlocks(mixed $blocks): string
{
    $parts = [];

    foreach (BlockDocument::parse($blocks) as $block) {
        $parts[] = match ($block->type) {
            BlockType::Heading => str_repeat('#', $block->headingLevel()).' '.$block->text(),
            default => $block->text(),
        };
    }

    return implode("\n\n", $parts);
}

function normalizedLegacyBody(string $body): string
{
    $paragraphs = array_map(trim(...), preg_split('/\n{2,}/', str_replace(["\r\n", "\r"], "\n", $body)) ?: []);

    return implode("\n\n", array_values(array_filter($paragraphs, static fn (string $p): bool => $p !== '')));
}

test('makale ve deneme ContentType takma adlarıyla eşleşir; ayrı tablolardadır', function (): void {
    $article = writingRecord();
    $essay = writingRecord(class: Essay::class);

    expect($article->getMorphClass())->toBe('makale')
        ->and($essay->getMorphClass())->toBe('deneme')
        ->and(Article::contentType())->toBe(ContentType::Makale)
        ->and(Essay::contentType())->toBe(ContentType::Deneme)
        ->and($article->getTable())->toBe('articles')
        ->and($essay->getTable())->toBe('essays')
        ->and($article->path())->toBe('/makale/ihlas-uzerine')
        ->and($essay->path())->toBe('/deneme/ihlas-uzerine')
        ->and(Article::listPath())->toBe('/makaleler')
        ->and(Essay::listPath())->toBe('/denemeler');
});

test('slug başlıktan Türkçe harf dönüşümüyle oluşur, düzenlenebilir ve benzersizleşir; başlık değişince sabit kalır', function (): void {
    $first = writingRecord(['title' => 'Kalbin En Büyük Hastalığı: Gaflet']);
    $second = writingRecord(['title' => 'Kalbin En Büyük Hastalığı: Gaflet']);
    $custom = writingRecord(['title' => 'Başka', 'slug' => 'Özel Adres İçin']);

    $first->update(['title' => 'Yeni başlık']);

    expect($first->refresh()->slug)->toBe('kalbin-en-buyuk-hastaligi-gaflet')
        ->and($second->slug)->toBe('kalbin-en-buyuk-hastaligi-gaflet-2')
        ->and($custom->slug)->toBe('ozel-adres-icin');

    $first->update(['slug' => 'gaflet']);

    expect($first->refresh()->slug)->toBe('gaflet');
})->group('TG-APP-08');

test('özet boşsa metnin başından, okuma süresi dakikada 200 kelimeyle kayıt anında hesaplanır', function (): void {
    $words = implode(' ', array_fill(0, 450, 'kelime'));
    $article = writingRecord([
        'excerpt' => '   ',
        'body' => [
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş']],
            ['type' => 'paragraph', 'data' => ['text' => '**Şükür**, nimeti *verene* yönelmektir. '.$words]],
        ],
    ]);

    expect($article->excerpt)->toBeNull()
        ->and($article->auto_excerpt)->toStartWith('Şükür, nimeti verene yönelmektir. kelime')
        ->and($article->auto_excerpt)->toEndWith('…')
        ->and(mb_strlen((string) $article->auto_excerpt))->toBeLessThanOrEqual(161)
        ->and($article->summary())->toBe($article->auto_excerpt)
        ->and($article->reading_time)->toBe(2);

    $article->update(['body' => [['type' => 'paragraph', 'data' => ['text' => 'Kısa metin.']]], 'excerpt' => 'Editörün özeti']);

    expect($article->refresh()->auto_excerpt)->toBe('Kısa metin.')
        ->and($article->reading_time)->toBe(1)
        ->and($article->summary())->toBe('Editörün özeti');
})->group('TG-APP-08');

test('eski data.js makale ve denemeleri bloklara kayıpsız çevrilir', function (): void {
    $legacy = YazilarSeeder::legacyWritings();

    expect($legacy['makaleler'])->not->toBeEmpty()
        ->and($legacy['denemeler'])->not->toBeEmpty();

    foreach ([...$legacy['makaleler'], ...$legacy['denemeler']] as $item) {
        $blocks = LegacyTextConverter::fromBody($item['body']);

        expect(legacyBodyFromBlocks($blocks))->toBe(normalizedLegacyBody($item['body']), $item['slug']);
    }

    $item = $legacy['makaleler'][0];
    $article = writingRecord([
        'slug' => $item['slug'],
        'title' => $item['title'],
        'signed_at' => $item['tarih'] ?? null,
        'body' => LegacyTextConverter::fromBody($item['body']),
    ]);

    expect($article->refresh()->slug)->toBe($item['slug'])
        ->and($article->title)->toBe($item['title'])
        ->and($article->signed_at?->format('Y-m-d'))->toBe($item['tarih'] ?? null)
        ->and(legacyBodyFromBlocks($article->body))->toBe(normalizedLegacyBody($item['body']))
        ->and(collect(BlockDocument::parse($article->body))->contains(fn ($block): bool => $block->type === BlockType::Heading))->toBeTrue();
})->group('TG-APP-07', 'TG-DB-12');

test('yalnızca yayında ve vakti gelmiş yazılar görünür; taslak, zamanlanmış, arşiv ve çöp kutusundaki görünmez', function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    $live = writingRecord(['title' => 'Yayında', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    $scheduled = writingRecord(['title' => 'Zamanlanmış', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addHour()]);
    writingRecord(['title' => 'Taslak']);
    writingRecord(['title' => 'Arşiv', 'status' => ContentStatus::Archived]);
    writingRecord(['title' => 'Silinen', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()])->delete();

    expect(Article::query()->visible()->pluck('title')->all())->toBe(['Yayında']);

    Carbon::setTestNow('2026-11-24 11:00:01');

    expect(Article::query()->visible()->orderBy('id')->pluck('id')->all())->toBe([$live->id, $scheduled->id])
        ->and($scheduled->refresh()->effectiveStatus())->toBe(ContentStatus::Published);
})->group('TG-APP-02');

test('geçmiş tarihe zamanlama reddedilir', function (): void {
    expect(fn (): Writing => writingRecord(['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->subHour()]))
        ->toThrow(ValidationException::class);
})->group('TG-APP-02');

test('liste sırası tür ayarıdır: makale tarihe göre, deneme elle; elle sırada sıralanmamışlar en üstte', function (): void {
    $old = writingRecord(['title' => 'Eski', 'signed_at' => '2026-01-01', 'status' => ContentStatus::Published, 'published_at' => '2026-03-01 09:00', 'sort_order' => 1]);
    $new = writingRecord(['title' => 'Yeni', 'signed_at' => '2026-05-01', 'status' => ContentStatus::Published, 'published_at' => '2026-05-01 09:00', 'sort_order' => 3]);
    $undated = writingRecord(['title' => 'Tarihsiz', 'status' => ContentStatus::Published, 'published_at' => '2026-04-01 09:00', 'sort_order' => 2]);
    $unsorted = writingRecord(['title' => 'Sırasız', 'signed_at' => '2025-01-01', 'status' => ContentStatus::Published, 'published_at' => '2025-01-01 09:00']);

    $titles = static fn (?WritingOrder $order = null): array => Article::query()->visible()->siteOrdered($order)->pluck('title')->all();

    expect(Article::listOrder())->toBe(WritingOrder::Date)
        ->and(Essay::listOrder())->toBe(WritingOrder::Manual)
        ->and($titles())->toBe(['Yeni', 'Tarihsiz', 'Eski', 'Sırasız'])
        ->and($titles(WritingOrder::Manual))->toBe(['Sırasız', 'Eski', 'Tarihsiz', 'Yeni']);

    $version = app(PageCache::class)->version();
    Article::setListOrder(WritingOrder::Manual);

    expect(Article::listOrder())->toBe(WritingOrder::Manual)
        ->and(settings('writings.makale.order'))->toBe('manual')
        ->and(Essay::listOrder())->toBe(WritingOrder::Manual)
        ->and($titles())->toBe(['Sırasız', 'Eski', 'Tarihsiz', 'Yeni'])
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version)
        ->and([$old->id, $new->id, $undated->id, $unsorted->id])->toHaveCount(4);
});

test('sürüm geçmişi her kayıtta tam görüntü yazar; geri alma yeni sürüm oluşturur ve türetilen alanları yeniden hesaplar', function (): void {
    $article = writingRecord(['subtitle' => 'İlk alt başlık']);
    $first = $article->latestRevision();
    $article->update(['subtitle' => 'İkinci', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'Değişti.']]]]);

    expect($first?->snapshot)->toHaveKeys(['title', 'subtitle', 'body', 'slug', 'status'])
        ->and($first?->snapshot)->not->toHaveKeys(['auto_excerpt', 'reading_time', 'search_text'])
        ->and($article->revisionChanges($first))->toEqualCanonicalizing(['subtitle', 'body']);

    $article->restoreRevision($first);

    expect($article->refresh()->subtitle)->toBe('İlk alt başlık')
        ->and($article->auto_excerpt)->toBe('İhlâs, amelin ruhudur.')
        ->and($article->latestRevision()?->event)->toBe(Revision::EVENT_RESTORED)
        ->and($article->revisions()->count())->toBe(3);
})->group('TG-APP-04');

test('yayın, kaydetme, silme, geri yükleme ve medya bağlama tam sayfa önbelleğini anında boşaltır', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $cache = app(PageCache::class);
    $article = writingRecord();

    $steps = [
        'yayın' => fn (): Writing => $article->publish(),
        'kaydetme' => fn () => $article->update(['title' => 'Yeni başlık']),
        'medya' => fn () => $article->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio)),
        'silme' => $article->delete(...),
        'geri yükleme' => $article->restore(...),
    ];

    foreach ($steps as $step => $action) {
        $version = $cache->version();
        $action();
        expect($cache->version())->toBeGreaterThan($version, $step);
    }
})->group('TG-APP-24');

test('PDF\'ten taslak sözleşmesi: başlık ve bloklar yazılır, durum her zaman Taslak', function (string $class): void {
    $draft = new PdfDraft('PDF Başlığı', [['type' => 'paragraph', 'data' => ['text' => 'PDF metni.']]], 2);
    $pdf = CreatesMedia::make(MediaType::Pdf);
    $user = User::factory()->editor()->create();

    /** @var class-string<Writing> $class */
    $record = $class::createDraftFromPdf($draft, $pdf, $user, ['status' => 'published']);

    expect($record)->toBeInstanceOf($class)
        ->and($record->title)->toBe('PDF Başlığı')
        ->and($record->status)->toBe(ContentStatus::Draft)
        ->and($record->published_at)->toBeNull()
        ->and($record->auto_excerpt)->toBe('PDF metni.')
        ->and($pdf)->toBeInstanceOf(Media::class);
})->with([Article::class, Essay::class])->group('TG-APP-09');

test('policy: etkin Editör ve Admin yönetir, kalıcı silme yalnızca Admin, pasif kullanıcı hiçbir şey', function (string $class, string $policy): void {
    $record = writingRecord(class: $class);
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $inactive = User::factory()->editor()->create(['is_active' => false]);

    expect(Gate::getPolicyFor($record))->toBeInstanceOf($policy);

    foreach (['viewAny', 'create', 'reorder', 'deleteAny', 'restoreAny'] as $ability) {
        expect(Gate::forUser($editor)->allows($ability, $class))->toBeTrue($ability)
            ->and(Gate::forUser($inactive)->allows($ability, $class))->toBeFalse($ability);
    }

    foreach (['view', 'update', 'delete', 'restore'] as $ability) {
        expect(Gate::forUser($editor)->allows($ability, $record))->toBeTrue($ability)
            ->and(Gate::forUser($admin)->allows($ability, $record))->toBeTrue($ability);
    }

    expect(Gate::forUser($editor)->allows('forceDelete', $record))->toBeFalse()
        ->and(Gate::forUser($editor)->allows('forceDeleteAny', $class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('forceDelete', $record))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('forceDeleteAny', $class))->toBeTrue();
})->with([
    'makale' => [Article::class, ArticlePolicy::class],
    'deneme' => [Essay::class, EssayPolicy::class],
])->group('TG-APP-01');
