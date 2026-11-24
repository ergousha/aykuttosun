<?php

declare(strict_types=1);

use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
| Eski adresler (plan §4.12, K-B3-11; docs/kararlar.md K-CE-09): origin/legacy dalındaki HER index.html'in adresi,
| tohumlanmış veriyle, eğik çizgisiz 200 ve sondaki eğik çizgiyle 301 → aynı adres 200 döner. Liste
| tests/Support/Content/legacy-index-paths.txt'tedir (testler git çalıştıramaz; üretme komutu dosyanın başında).
| /etkinlikler Dalga D'dedir: şimdilik yalnızca sunucu hatası vermediği denetlenir.
*/

const WAVE_D_PATHS = ['/etkinlikler'];

/**
 * @return list<string>
 */
function legacyIndexPaths(): array
{
    $lines = file(base_path('tests/Support/Content/legacy-index-paths.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

    return array_values(array_filter($lines, static fn (string $line): bool => ! str_starts_with($line, '#')));
}

function legacyRequest(string $uri): Response
{
    return app(Kernel::class)->handle(Request::create('http://localhost'.$uri));
}

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

test('eski sitenin her adresi tohumlanmış veriyle açılır; sondaki eğik çizgili biçimi 301 ile aynı adrese gider', function (): void {
    $paths = legacyIndexPaths();
    $failures = [];

    expect($paths)->toHaveCount(49)->toContain('/', '/risale/ihsan', '/sohbet/kelam-i-kadim', '/siir/edeb-ya-hu');

    foreach ($paths as $path) {
        $status = legacyRequest($path)->getStatusCode();

        if (in_array($path, WAVE_D_PATHS, true)) {
            if ($status >= 500) {
                $failures[] = "$path → $status (Dalga D adresi sunucu hatası vermemeli)";
            }

            continue;
        }

        if ($status !== 200) {
            $failures[] = "$path → $status";
        }

        if ($path !== '/') {
            $redirect = legacyRequest($path.'/');

            $location = (string) $redirect->headers->get('Location');

            if ($redirect->getStatusCode() !== 301 || parse_url($location, PHP_URL_PATH) !== $path || legacyRequest($location === $path ? $path : (string) parse_url($location, PHP_URL_PATH))->getStatusCode() !== 200) {
                $failures[] = "$path/ → {$redirect->getStatusCode()} $location";
            }
        }
    }

    expect($failures)->toBe([]);
})->group('TG-APP-24');

test('tohumlanmış verinin site haritası Dalga D dışında eski sitenin bütün adreslerini içerir ve her adresi açılır', function (): void {
    config(['app.url' => 'https://aykuttosun.org']);
    $xml = simplexml_load_string((string) $this->get('/sitemap.xml')->assertOk()->getContent());
    $paths = array_map(static fn (SimpleXMLElement $url): string => (string) parse_url((string) $url->loc, PHP_URL_PATH), iterator_to_array($xml->url, false));
    $legacy = array_values(array_diff(legacyIndexPaths(), WAVE_D_PATHS));

    expect(array_values(array_diff($legacy, $paths)))->toBe([])
        ->and(array_values(array_filter($paths, static fn (string $path): bool => legacyRequest($path)->getStatusCode() !== 200)))->toBe([]);
});
