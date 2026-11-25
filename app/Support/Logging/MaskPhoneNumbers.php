<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Log\Logger;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Logger as Monolog;

/**
 * Günlük kanalı "tap"i (config/logging.php her kanalda 'tap' => [MaskPhoneNumbers::class]): kanalın tüm
 * biçimleyicilerini PhoneMaskingFormatter ile sarar; günlüğe tam telefon numarası yazılmaz (TG-SEC-13).
 * İki kez uygulanması zararsızdır (sarılmış biçimleyici yeniden sarılmaz). Denetim:
 * tests/Feature/Events/PhoneLoggingTest.php (her kanalda tap var; gerçek günlük dosyasında numara maskeli).
 */
final class MaskPhoneNumbers
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof Monolog) {
            return;
        }

        foreach ($monolog->getHandlers() as $handler) {
            if (! $handler instanceof FormattableHandlerInterface) {
                continue;
            }

            $formatter = $handler->getFormatter();

            if (! $formatter instanceof PhoneMaskingFormatter) {
                $handler->setFormatter(new PhoneMaskingFormatter($formatter));
            }
        }
    }
}
