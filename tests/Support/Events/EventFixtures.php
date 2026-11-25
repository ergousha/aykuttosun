<?php

declare(strict_types=1);

namespace Tests\Support\Events;

use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Models\ConsentText;
use App\Models\Page;
use App\Support\Events\ConsentRecorder;
use App\Support\Http\Turnstile;
use Database\Seeders\Modules\EtkinlikSeeder;
use Illuminate\Support\Carbon;

/**
 * Etkinlik (D1) testlerinin ortak kurulumu: yayındaki aydınlatma metni sayfası ve onay metni (form ancak ikisi
 * varken açılır, K-D1-03) ve geçerli bir form gövdesi. Telefonlar yalnızca +90 555 000 00 0X (TG-TST-06).
 */
final class EventFixtures
{
    public static function consent(bool $publishedPage = true): ConsentText
    {
        $page = Page::query()->where('slug', 'aydinlatma-metni')->first() ?? Page::query()->create([
            'template' => PageTemplate::General,
            'slug' => 'aydinlatma-metni',
            'title' => EtkinlikSeeder::PRIVACY_TITLE,
            'body' => [['type' => 'paragraph', 'data' => ['text' => 'Aydınlatma metni.']]],
            'status' => $publishedPage ? ContentStatus::Published : ContentStatus::Draft,
            'published_at' => $publishedPage ? Carbon::now()->subDay() : null,
        ]);

        return ConsentText::current() ?? app(ConsentRecorder::class)->publishText(EtkinlikSeeder::CONSENT_TEXT, $page);
    }

    /**
     * Geçerli bir katılım talebi formu gövdesi (+90 555 000 00 0X).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function form(int $phone = 1, array $overrides = []): array
    {
        return [
            'ad_soyad' => 'Ayşe Yılmaz',
            'ulke' => 'TR',
            'telefon' => '0555 000 00 0'.$phone,
            'eposta' => 'ayse@ornek.test',
            'sehir' => 'Konya',
            'not' => 'Derslere düzenli katılmak istiyorum.',
            'onay' => '1',
            'onay_surumu' => ConsentText::current()?->version ?? 'v1',
            Turnstile::FIELD => Turnstile::FAKE_PASSING_TOKEN,
            ...$overrides,
        ];
    }
}
