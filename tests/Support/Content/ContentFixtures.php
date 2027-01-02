<?php

declare(strict_types=1);

namespace Tests\Support\Content;

use App\Domain\Content\ContentType;
use App\Domain\Events\EventMedium;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Models\Article;
use App\Models\Essay;
use App\Models\Event;
use App\Models\Page;
use App\Models\Poem;
use App\Models\PressPublication;
use App\Models\TalkSeries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Tests\Support\DailyWisdom\WisdomFactory;
use Tests\Support\Kulliyat\KulliyatFixtures;

/**
 * Modüller arası testler (ana sayfa vitrini, site geneli arama, site haritası, eski adresler) için her içerik
 * türünden gerçek, yayında bir kayıt (yalnızca test).
 */
final class ContentFixtures
{
    /**
     * Türün yayında bir kaydı; $text kaydın aranabilir metnine girer.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function make(ContentType $type, string $title, string $text = 'Gönül sohbeti.', array $attributes = []): Model
    {
        $published = ['status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay(), ...$attributes];
        $body = [['type' => 'paragraph', 'data' => ['text' => $text]]];

        return match ($type) {
            ContentType::Ayet => WisdomFactory::verse($title.' '.$text, attributes: $attributes),
            ContentType::Hadis => WisdomFactory::hadith($title.' '.$text, attributes: $attributes),
            ContentType::Soz => WisdomFactory::saying($title.' '.$text, $attributes),
            ContentType::Makale => Article::query()->create(['title' => $title, 'body' => $body, ...$published]),
            ContentType::Deneme => Essay::query()->create(['title' => $title, 'body' => $body, ...$published]),
            ContentType::Siir => Poem::query()->create(['title' => $title, 'body' => "Birinci mısra\n".$text, ...$published]),
            ContentType::Basinda => PressPublication::query()->create([
                'title' => $title,
                'publication_name' => 'Örnek Dergi',
                'published_on' => Carbon::now()->subWeek()->toDateString(),
                'body' => $body,
                ...$published,
            ]),
            ContentType::KulliyatSerisi => KulliyatFixtures::series(['title' => $title, 'description' => $text, ...$attributes]),
            ContentType::Eser => KulliyatFixtures::book(KulliyatFixtures::series(['title' => 'Eser Serisi']), ['title' => $title, 'subtitle' => $text, ...$attributes]),
            ContentType::Sohbet => TalkSeries::query()->create(['title' => $title, 'summary' => $text, 'description' => [$text], ...$published]),
            ContentType::Sayfa => Page::query()->create(['template' => PageTemplate::General, 'title' => $title, 'subtitle' => $text, 'body' => $body, ...$published]),
            ContentType::Etkinlik => Event::query()->create(['title' => $title, 'summary' => $text, 'medium' => EventMedium::YouTube, 'starts_at' => Carbon::now()->addWeek(), 'ends_at' => Carbon::now()->addWeek()->addHour(), ...$published]),
        };
    }
}
