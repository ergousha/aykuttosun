<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\Logging\MaskPhoneNumbers;
use App\Support\Logging\PhoneMaskingFormatter;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Logger as Monolog;

/*
| Günlüklere telefon numarası maskelenerek yazılır (TG-SEC-13; docs/kararlar.md K-D0-06).
*/

test('dosya ve akış yazan her günlük kanalı numara maskeleme tap\'ini kullanır', function (): void {
    $channels = config('logging.channels');
    $unmasked = [];

    foreach ((array) $channels as $name => $channel) {
        // stack alt kanalların biçimleyicilerini kullanır; null yazmaz; emergency Laravel'in son çaresidir.
        if (in_array($name, ['stack', 'null', 'emergency'], true)) {
            continue;
        }

        if (! in_array(MaskPhoneNumbers::class, (array) ($channel['tap'] ?? []), true)) {
            $unmasked[] = $name;
        }
    }

    expect($unmasked)->toBe([]);
})->group('TG-SEC-13');

test('gerçek günlük dosyasında ileti, bağlam ve istisna içindeki numaralar maskelidir', function (): void {
    $path = storage_path('logs/maske-testi-'.bin2hex(random_bytes(4)).'.log');
    config(['logging.channels.maske_testi' => ['driver' => 'single', 'path' => $path, 'tap' => [MaskPhoneNumbers::class]]]);

    try {
        $event = Event::factory()->published()->create();
        EventRegistration::query()->create(['event_id' => $event->id, 'full_name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.test', 'phone_e164' => '+905550000001']);

        try {
            EventRegistration::query()->create(['event_id' => $event->id, 'full_name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.test', 'phone_e164' => '0555 000 00 01']);
        } catch (Throwable $duplicate) {
            Log::channel('maske_testi')->error('Mükerrer başvuru', ['exception' => $duplicate]);
        }

        Log::channel('maske_testi')->info('WhatsApp gönderildi: +905550000002', ['to' => '905550000003', 'phone' => '0555 000 00 04']);

        $log = (string) file_get_contents($path);

        expect($log)->toContain('Mükerrer başvuru')
            ->toContain('+90********01')
            ->toContain('+90********02')
            ->toContain('90********03')
            ->toContain('05*******04')
            ->not->toContain('5550000001')
            ->not->toContain('5550000002')
            ->not->toContain('5550000003')
            ->not->toContain('555 000 00 04');
    } finally {
        @unlink($path);
    }
})->group('TG-SEC-13');

test('tap iki kez uygulanınca biçimleyici iki kez sarılmaz', function (): void {
    $logger = Log::channel('single');
    (new MaskPhoneNumbers)($logger);
    (new MaskPhoneNumbers)($logger);

    $monolog = $logger->getLogger();
    assert($monolog instanceof Monolog);
    $handler = $monolog->getHandlers()[0];
    assert($handler instanceof FormattableHandlerInterface);
    $formatter = $handler->getFormatter();

    expect($formatter)->toBeInstanceOf(PhoneMaskingFormatter::class)
        ->and($formatter instanceof PhoneMaskingFormatter ? $formatter->inner() : null)->not->toBeInstanceOf(PhoneMaskingFormatter::class);
})->group('TG-SEC-13');
