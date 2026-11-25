<?php

declare(strict_types=1);

use App\Models\Event;
use Illuminate\Database\Eloquent\Attributes\Hidden;

/*
| Zoom gizliliği (TG-APP-14; docs/kararlar.md K-D0-01): etkinlik verisi ziyaretçiye yalnızca
| App\Support\Events\EventPublicView ile çıkar. Ziyaretçi kodu (denetleyiciler, rotalar, site görünümleri ve
| bileşenleri, site haritası ve arama) özel alanlara (Zoom bağlantısı, kimliği, şifresi, katılım notu) ve
| Event::zoomAccess()'e hiç dokunmaz.
*/

const VISITOR_SOURCES = [
    'app/Http/Controllers/Site',
    'app/Support/Site',
    'app/Support/Search',
    'app/View/Components/Site',
    'resources/views/site',
    'resources/views/components/site',
    'routes/site',
];

const PRIVATE_EVENT_PATTERN = '/zoom_url|zoom_meeting_id|zoom_passcode|joining_note|zoomAccess|zoomUrl|zoomPasscode|zoomMeetingId|ZoomAccess/i';

/**
 * @param  list<string>  $paths  depo köküne göreli dizin/dosya veya mutlak yol
 * @return list<string> yol:satır
 */
function privateEventReferences(array $paths): array
{
    $root = dirname(__DIR__, 2);
    $hits = [];

    foreach ($paths as $path) {
        $full = str_starts_with($path, '/') ? $path : $root.'/'.$path;
        $files = is_dir($full)
            ? iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS)), false)
            : (is_file($full) ? [new SplFileInfo($full)] : []);

        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || ! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                if (preg_match(PRIVATE_EVENT_PATTERN, $line) === 1) {
                    $hits[] = str_replace($root.'/', '', $file->getPathname()).':'.($number + 1);
                }
            }
        }
    }

    return $hits;
}

test('ziyaretçi kodu Zoom bilgilerine ve katılım notuna dokunmaz', function (): void {
    expect(privateEventReferences(VISITOR_SOURCES))->toBe([]);
})->group('TG-APP-14', 'TG-TST-08');

test('ziyaretçi biçimi (EventPublicView) özel alanları anmaz', function (): void {
    expect(privateEventReferences(['app/Support/Events/EventPublicView.php']))->toBe([]);
})->group('TG-APP-14');

test('özel alanlar modelin gizli listesindedir', function (): void {
    expect(Event::PRIVATE_ATTRIBUTES)->toBe(['zoom_url', 'zoom_meeting_id', 'zoom_passcode', 'joining_note'])
        ->and(new ReflectionClass(Event::class)->getAttributes(Hidden::class)[0]->getArguments()[0] ?? null)->toBe(Event::PRIVATE_ATTRIBUTES);
})->group('TG-APP-14');

test('denetim gerçekten yakalar (atlatma örnekleri)', function (): void {
    $dir = sys_get_temp_dir().'/event-privacy-'.bin2hex(random_bytes(4));
    mkdir($dir.'/alt', recursive: true);
    file_put_contents($dir.'/Sizinti.php', "<?php echo \$event->zoom_url;\n");
    file_put_contents($dir.'/alt/sayfa.blade.php', "<p>{{ \$event->zoomAccess()?->passcode }}</p>\n");
    file_put_contents($dir.'/alt/notlar.txt', "zoom_url\n");

    try {
        expect(privateEventReferences([$dir]))->toHaveCount(2);
    } finally {
        @unlink($dir.'/Sizinti.php');
        @unlink($dir.'/alt/sayfa.blade.php');
        @unlink($dir.'/alt/notlar.txt');
        @rmdir($dir.'/alt');
        @rmdir($dir);
    }
})->group('TG-APP-14');
