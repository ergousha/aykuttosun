<?php

declare(strict_types=1);

/*
| Zoom bilgisi yalnızca WhatsApp ile ve yalnızca Event::zoomAccess() üzerinden (TG-APP-14, TG-APP-17;
| docs/kararlar.md K-D2-08): gönderim modülü Zoom kolonlarını doğrudan okumaz; ziyaretçi kodu webhook rotası dahil
| Zoom'a dokunmaz (EventPrivacyTest). Gönderim kodu yalnızca Http facade'ını kullanır (dış izin listesi, TG-SEC-16).
*/

const WHATSAPP_SOURCES = ['app/Support/WhatsApp', 'app/Jobs/SendWhatsAppMessage.php', 'app/Filament/WhatsApp', 'app/Filament/Pages/EventMessagesPage.php', 'app/Http/Controllers/WhatsApp', 'routes/site/whatsapp.php'];

/**
 * @param  list<string>  $paths
 * @return list<string> yol:satır
 */
function whatsappSourceHits(array $paths, string $pattern): array
{
    $root = dirname(__DIR__, 2);
    $hits = [];

    foreach ($paths as $path) {
        $full = $root.'/'.$path;
        $files = is_dir($full)
            ? iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS)), false)
            : [new SplFileInfo($full)];

        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || ! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $hits[] = str_replace($root.'/', '', $file->getPathname()).':'.($number + 1);
                }
            }
        }
    }

    return $hits;
}

test('WhatsApp kodu Zoom kolonlarını doğrudan okumaz (yalnızca zoomAccess())', function (): void {
    expect(whatsappSourceHits(WHATSAPP_SOURCES, '/->zoom_(url|passcode|meeting_id)\b|[\'"]zoom_(url|passcode|meeting_id)[\'"]\s*\]/'))->toBe([]);
})->group('TG-APP-14', 'TG-TST-08');

test('WhatsApp kodu dış isteği yalnızca Http facade\'ıyla yapar (Guzzle, cURL, file_get_contents yok)', function (): void {
    expect(whatsappSourceHits(WHATSAPP_SOURCES, '/GuzzleHttp\\\\Client|curl_init|curl_exec|file_get_contents\(|fopen\(/'))->toBe([]);
})->group('TG-SEC-16', 'TG-TST-08');

test('denetim gerçekten yakalar', function (): void {
    expect(preg_match('/->zoom_(url|passcode|meeting_id)\b/', '$event->zoom_url'))->toBe(1)
        ->and(preg_match('/->zoom_(url|passcode|meeting_id)\b/', '$event->zoomAccess()?->url'))->toBe(0);
})->group('TG-TST-08');
