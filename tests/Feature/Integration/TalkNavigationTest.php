<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;
use App\Models\TalkSeries;
use Database\Seeders\Modules\SiteShellSeeder;
use Database\Seeders\Modules\TalkSeriesSeeder;

/*
| Sohbet serileri modüller arasında (TG-APP-13, TG-APP-20; docs/kararlar.md K-CE-04/06): yan menünün seri listesi,
| /podcastler ve /sohbetler aynı tohum verisiyle tutarlıdır.
*/

beforeEach(function (): void {
    $this->seed([SiteShellSeeder::class, TalkSeriesSeeder::class]);
});

/**
 * @return list<array{0: string, 1: string}> [etiket, adres]
 */
function drawerLinks(string $html): array
{
    preg_match_all('#<a href="([^"]+)"[^>]*data-test="drawer-link">([^<]+)</a>#', $html, $links, PREG_SET_ORDER);

    return array_map(static fn (array $link): array => [html_entity_decode($link[2], ENT_QUOTES), $link[1]], $links);
}

test('yan menünün sohbet serileri tohumdaki görünür serilere gider; Sohbetler ve Podcastler rotadır', function (): void {
    $html = (string) $this->get('/sohbetler')->assertOk()->getContent();
    $links = drawerLinks($html);
    $seriesLinks = array_values(array_filter($links, static fn (array $link): bool => str_starts_with($link[1], '/sohbet/')));

    expect(array_column($seriesLinks, 1))->toBe(TalkSeries::query()->visible()->ordered()->get()->map->path()->all())
        ->and($links)->toContain(['Podcastler', '/podcastler']);

    foreach ($seriesLinks as [, $href]) {
        $this->get($href)->assertOk();
    }
})->group('TG-APP-13', 'TG-APP-20');

test('podcastler yalnızca görünür ve podcast bağlantısı olan serileri listeler; değişiklik önbelleği hemen yeniler', function (): void {
    $podcasts = TalkSeries::query()->visible()->withPodcast()->ordered()->pluck('title')->all();

    $html = (string) $this->get('/podcastler')->assertOk()->getContent();
    preg_match_all('#data-test="podcast-karti">.*?<h3>([^<]+)</h3>#s', $html, $cards);

    expect($podcasts)->not->toBe([])
        ->and(array_map(static fn (string $title): string => html_entity_decode($title, ENT_QUOTES), $cards[1]))->toBe($podcasts);

    TalkSeries::query()->where('title', $podcasts[0])->firstOrFail()->update(['status' => ContentStatus::Draft, 'published_at' => null]);

    $this->get('/podcastler')->assertOk()->assertDontSee('<h3>'.e($podcasts[0]).'</h3>', false);
})->group('TG-APP-13', 'TG-APP-24');
