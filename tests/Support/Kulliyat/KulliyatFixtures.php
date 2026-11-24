<?php

declare(strict_types=1);

namespace Tests\Support\Kulliyat;

use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Book;
use App\Models\BookSeries;
use Illuminate\Support\Carbon;
use Tests\Support\Media\CreatesMedia;

/**
 * Külliyat testleri için kayıt üreticileri (yalnızca test).
 */
final class KulliyatFixtures
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function series(array $attributes = []): BookSeries
    {
        return BookSeries::query()->create([
            'title' => 'İrfan Risaleleri',
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now()->subDays(10),
            ...$attributes,
        ]);
    }

    /**
     * Yayında bir eser; gövde bölümlü örnek metindir.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function book(?BookSeries $series = null, array $attributes = []): Book
    {
        $series ??= self::series();

        return Book::query()->create([
            'series_id' => $series->id,
            'title' => 'İhsan',
            'subtitle' => 'Allah\'ı Görüyormuşçasına Yaşamak',
            'body' => self::body(),
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now()->subDay(),
            ...$attributes,
        ]);
    }

    public static function withMedia(Book $book, bool $cover = true, bool $pdf = true, bool $audio = false): Book
    {
        if ($cover) {
            $book->syncMedia(MediaRole::Cover, CreatesMedia::make(MediaType::Image, attributes: ['width' => 466, 'height' => 660, 'alt' => 'Kapak']));
        }

        if ($pdf) {
            $book->syncMedia(MediaRole::Pdf, CreatesMedia::make(MediaType::Pdf));
        }

        if ($audio) {
            $book->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, attributes: ['duration' => 754]));
        }

        return $book->refresh();
    }

    /**
     * Risale yapı taşlarının hepsi: bölüm başlıkları, paragraf, maddeli liste, kaynaklı alıntı, beyit, imza.
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function body(): array
    {
        return [
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş']],
            ['type' => 'paragraph', 'data' => ['text' => 'İnsan, çoğu zaman yaptığı işlerin başkaları tarafından görülmesini önemser.']],
            ['type' => 'quote', 'data' => ['text' => '"Allah\'a, O\'nu görüyormuşçasına kulluk etmendir."', 'source' => 'Buhârî, Îmân, 37']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => '1. İmanın Ufku: İhsan']],
            ['type' => 'couplet', 'data' => ['text' => "Gel, gel, ne olursan ol yine gel,\nİster kâfir, ister mecûsî, ister puta tapan ol yine gel."]],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Kur\'ân-ı Kerîm', 'Sahîh-i Buhârî']]],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Son Söz']],
            ['type' => 'signature', 'data' => ['author' => 'Aykut TOSUN', 'date' => '']],
        ];
    }
}
