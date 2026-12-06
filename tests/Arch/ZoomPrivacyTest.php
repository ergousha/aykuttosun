<?php

declare(strict_types=1);

use App\Domain\Zoom\ZoomSettings;
use App\Models\EventJoinPass;
use App\Models\ZoomWebhookEvent;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;

/*
| Zoom gizliliği ve dış HTTP yalıtımı (#67, TG-APP-14, TG-SEC-13, TG-SEC-16, TG-TST-08):
| - Zoom kodu yalnızca Laravel `Http` facade'ını kullanır (OutboundAllowlist atlatılamaz).
| - Herkese açık görünümler, `EventPublicView`, site haritası, arama ve `api_embedded` e-postaları
|   ham Zoom bağlantısı, toplantı kimliği, şifre, registrant kimliği veya webhook/SDK sırrı sızdırmaz.
| - `EventJoinPass` gizli/şifreli alan kurallarına ve `ZoomWebhookEvent` kişisel verisiz şemaya uyar.
*/

const ZOOM_CODE_SOURCES = [
    'app/Domain/Zoom',
    'app/Support/Zoom',
    'app/Http/Controllers/Zoom',
    'app/Http/Middleware/VerifyZoomSignature.php',
    'app/Http/Middleware/AllowZoomEmbed.php',
    'app/Console/Commands/SyncZoomMeetingsCommand.php',
    'app/Jobs/DeleteZoomRegistrant.php',
    'app/Listeners/ScrubEventJoinPasses.php',
];

const ZOOM_PUBLIC_AND_MAIL_SOURCES = [
    'app/Http/Controllers/Site',
    'app/Support/Events/EventPublicView.php',
    'app/Support/Site/Sitemap.php',
    'app/Support/Search',
    'app/View/Components/Site',
    'resources/views/site',
    'resources/views/components/site',
    'app/Mail',
    'resources/views/mail',
];

const ZOOM_BYPASS_HTTP_PATTERN = '/\b(?:curl_init|curl_exec|curl_multi_exec|curl_multi_init|fsockopen|pfsockopen|stream_socket_client|file_get_contents)\s*\(|GuzzleHttp\\\\Client|Symfony\\\\Component\\\\HttpClient/i';

const ZOOM_SENSITIVE_LEAK_PATTERN = '/zoom_url|zoom_meeting_id|zoom_passcode|zoom_join_url|zoom_registrant_id|zoom_external_id|zoomAccess|webhook_secret_token|sdk_client_secret|zoom\.us/i';

/**
 * Yorumları atlayarak PHP ve Blade kaynaklarında yasaklı kalıpları tarar.
 *
 * @param  list<string>  $paths
 * @return list<string>
 */
function scanZoomPattern(array $paths, string $pattern): array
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

            $contents = (string) file_get_contents($file->getPathname());
            $relative = str_replace($root.'/', '', $file->getPathname());

            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $stripped = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $contents);

                foreach (explode("\n", $stripped) as $number => $line) {
                    if (preg_match($pattern, $line) === 1) {
                        $hits[] = $relative.':'.($number + 1);
                    }
                }

                continue;
            }

            $code = '';

            foreach (PhpToken::tokenize($contents) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
                    $code .= str_repeat("\n", substr_count($token->text, "\n"));

                    continue;
                }

                $code .= $token->text;
            }

            foreach (explode("\n", $code) as $number => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $hits[] = $relative.':'.($number + 1);
                }
            }
        }
    }

    return $hits;
}

arch('Zoom sınıfları Guzzle veya Symfony HttpClient doğrudan kullanmaz')
    ->expect([
        'App\Domain\Zoom',
        'App\Support\Zoom',
        'App\Http\Controllers\Zoom',
    ])
    ->not->toUse([
        Client::class,
        ClientInterface::class,
        'Symfony\Component\HttpClient',
    ])
    ->group('TG-SEC-16', 'TG-TST-08');

test('Zoom kodu dış HTTP çağrılarında yalnızca Laravel Http facade\'ını kullanır (cURL/socket/Guzzle yok)', function (): void {
    expect(scanZoomPattern(ZOOM_CODE_SOURCES, ZOOM_BYPASS_HTTP_PATTERN))->toBe([]);
})->group('TG-SEC-16', 'TG-TST-08');

test('herkese açık görünümler, EventPublicView, site haritası, arama ve e-postalar ham Zoom bilgisi sızdırmaz', function (): void {
    expect(scanZoomPattern(ZOOM_PUBLIC_AND_MAIL_SOURCES, ZOOM_SENSITIVE_LEAK_PATTERN))->toBe([]);
})->group('TG-APP-14', 'TG-TST-08');

test('EventJoinPass gizli/şifreli alanlar, ZoomSettings şifreli anahtarlar ve ZoomWebhookEvent kişisel verisizdir', function (): void {
    $hidden = new ReflectionClass(EventJoinPass::class)->getAttributes(Hidden::class)[0]->getArguments()[0] ?? null;
    $webhookFillable = new ReflectionClass(ZoomWebhookEvent::class)->getAttributes(Fillable::class)[0]->getArguments()[0] ?? [];

    expect($hidden)->toBe(['zoom_join_url', 'zoom_registrant_id'])
        ->and(ZoomSettings::ENCRYPTED_KEYS)->toBe([
            ZoomSettings::ACCOUNT_ID,
            ZoomSettings::CLIENT_ID,
            ZoomSettings::CLIENT_SECRET,
            ZoomSettings::SDK_CLIENT_ID,
            ZoomSettings::SDK_CLIENT_SECRET,
            ZoomSettings::WEBHOOK_SECRET_TOKEN,
        ])
        ->and($webhookFillable)->not->toContain('email', 'full_name', 'phone', 'phone_e164', 'ip', 'payload', 'raw_body');
})->group('TG-APP-14', 'TG-CFG-09', 'TG-SEC-13');

test('ZoomPrivacyTest tarayıcısı ihlalleri gerçekten yakalar (atlatma örnekleri)', function (): void {
    $dir = sys_get_temp_dir().'/zoom-privacy-'.bin2hex(random_bytes(4));
    mkdir($dir, recursive: true);
    file_put_contents($dir.'/BypassHttp.php', "<?php \$ch = curl_init('https://api.zoom.us');\n");
    file_put_contents($dir.'/LeakMail.blade.php', "<a href=\"{{ \$event->zoom_join_url }}\">Katıl</a>\n");
    file_put_contents($dir.'/DocCommentOnly.php', "<?php\n/** Ham zoom.us adresi içermez. */\nfinal class SafeMail {}\n");

    try {
        expect(scanZoomPattern([$dir.'/BypassHttp.php'], ZOOM_BYPASS_HTTP_PATTERN))->toHaveCount(1)
            ->and(scanZoomPattern([$dir.'/LeakMail.blade.php'], ZOOM_SENSITIVE_LEAK_PATTERN))->toHaveCount(1)
            ->and(scanZoomPattern([$dir.'/DocCommentOnly.php'], ZOOM_SENSITIVE_LEAK_PATTERN))->toBe([]);
    } finally {
        @unlink($dir.'/BypassHttp.php');
        @unlink($dir.'/LeakMail.blade.php');
        @unlink($dir.'/DocCommentOnly.php');
        @rmdir($dir);
    }
})->group('TG-APP-14', 'TG-SEC-16', 'TG-TST-08');
