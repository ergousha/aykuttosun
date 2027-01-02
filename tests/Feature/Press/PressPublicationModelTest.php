<?php

declare(strict_types=1);

use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Press\PressMedium;
use App\Domain\Press\PressWorkType;
use App\Domain\Publishing\ContentStatus;
use App\Models\PressPublication;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Media\CreatesMedia;

function createPressPublication(array $attributes = []): PressPublication
{
    return PressPublication::query()->create([
        'title' => 'İrfan ve Ahlâk Üzerine',
        'medium' => PressMedium::Magazine,
        'publication_name' => 'Tefekkür Dergisi',
        'published_on' => '2026-10-15',
        'issue_info' => 'Sayı 12, s. 24-27',
        'work_type' => PressWorkType::Article,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        ...$attributes,
    ]);
}

test('kısa adres başlıktan üretilir, ayrılmış sekme yollarıyla çakışmaz ve başlık değişince bozulmaz', function (): void {
    $first = createPressPublication(['title' => 'Dergiler']);
    $second = createPressPublication(['title' => 'Gazeteler']);
    $third = createPressPublication(['title' => 'Gönül İkliminde Şükür']);

    expect($first->slug)->toBe('dergiler-2')
        ->and($second->slug)->toBe('gazeteler-2')
        ->and($third->slug)->toBe('gonul-ikliminde-sukur')
        ->and($third->path())->toBe('/basinda/gonul-ikliminde-sukur');

    $third->update(['title' => 'Gönül İkliminde Sabır']);
    expect($third->refresh()->slug)->toBe('gonul-ikliminde-sukur');
})->group('TG-APP-08');

test('türetilen alanlar, künye satırı, özet ve güvenli dış bağlantı kuralları doğru çalışır', function (): void {
    $withBody = createPressPublication([
        'external_url' => '  https://example.org/yazi  ',
        'body' => [['type' => 'paragraph', 'data' => ['text' => 'Kalbin arınması ve tefekkür üzerine bir değerlendirme.']]],
    ]);

    expect($withBody->hasBodyContent())->toBeTrue()
        ->and($withBody->safeExternalUrl())->toBe('https://example.org/yazi')
        ->and($withBody->summary())->toContain('Kalbin arınması')
        ->and($withBody->citationLine())->toBe('Dergi · Tefekkür Dergisi · Sayı 12, s. 24-27 · 15 Ekim 2026')
        ->and($withBody->publicationDate())->toBe('2026-10-15')
        ->and($withBody->searchableText())->toContain('Tefekkür Dergisi', 'Makale', 'Kalbin arınması')
        ->and($withBody->showcaseTitle())->toBe('İrfan ve Ahlâk Üzerine')
        ->and($withBody->showcaseUrl())->toBe($withBody->path());

    $withoutBody = createPressPublication([
        'title' => 'Sadece Kupür Kaydı',
        'medium' => PressMedium::Newspaper,
        'publication_name' => 'Kültür Gazetesi',
        'issue_info' => '   ',
        'external_url' => 'javascript:alert(1)',
        'excerpt' => '   ',
        'body' => null,
    ]);

    expect($withoutBody->hasBodyContent())->toBeFalse()
        ->and($withoutBody->issue_info)->toBeNull()
        ->and($withoutBody->excerpt)->toBeNull()
        ->and($withoutBody->auto_excerpt)->toBeNull()
        ->and($withoutBody->safeExternalUrl())->toBeNull()
        ->and($withoutBody->summary())->toBe('Gazete · Kültür Gazetesi · 15 Ekim 2026');
})->group('TG-APP-08', 'TG-SEC-08');

test('siteOrdered tarihe göre ve elle sıraya göre kayıtları sıralar', function (): void {
    $older = createPressPublication(['title' => 'Eski', 'published_on' => '2025-05-01', 'sort_order' => 1]);
    $newer = createPressPublication(['title' => 'Yeni', 'published_on' => '2026-11-01', 'sort_order' => 2]);

    expect(PressPublication::query()->visible()->siteOrdered(ContentOrder::Date)->pluck('id')->all())
        ->toBe([$newer->id, $older->id])
        ->and(PressPublication::query()->visible()->siteOrdered(ContentOrder::Manual)->pluck('id')->all())
        ->toBe([$older->id, $newer->id]);

    PressPublication::setListOrder(ContentOrder::Manual);
    expect(PressPublication::listOrder())->toBe(ContentOrder::Manual)
        ->and(PressPublication::query()->visible()->siteOrdered()->pluck('id')->all())
        ->toBe([$older->id, $newer->id]);
});

test('kapak görseli ve PDF medya bağları ve gövde içi görseller yönetilir', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $cover = CreatesMedia::make(MediaType::Image);
    $pdf = CreatesMedia::make(MediaType::Pdf);
    $inline = CreatesMedia::make(MediaType::Image);

    $publication = createPressPublication([
        'body' => [
            ['type' => 'paragraph', 'data' => ['text' => 'Metin.']],
            ['type' => 'image', 'data' => ['media_id' => $inline->id, 'caption' => 'Sayfa kupürü']],
        ],
    ]);
    $publication->syncMedia(MediaRole::Cover, $cover);
    $publication->syncMedia(MediaRole::Pdf, $pdf);

    $publication->refresh();
    expect($publication->firstMedia(MediaRole::Cover)?->id)->toBe($cover->id)
        ->and($publication->firstMedia(MediaRole::Pdf)?->id)->toBe($pdf->id)
        ->and($publication->mediaFor(MediaRole::Image)->pluck('media.id')->all())->toBe([$inline->id]);
});
