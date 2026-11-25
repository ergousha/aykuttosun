<?php

declare(strict_types=1);

namespace App\Support\Statistics;

use App\Domain\Statistics\BotDetector;
use Illuminate\Http\Request;

/**
 * İstek sayaçlara (okunma ve dinleme, TG-APP-25) girecek bir ziyaretçiden mi geliyor? Botlar, tarayıcı otomasyonu
 * ve önceden getirme (prefetch/prerender) istekleri sayılmaz (BotDetector, docs/kararlar.md K-D3-01, K-DD-04).
 */
final class HumanVisit
{
    /** Önceden getirmeyi bildiren istek başlıkları. */
    public const array PURPOSE_HEADERS = ['sec-purpose', 'purpose', 'x-purpose', 'x-moz'];

    public static function is(Request $request): bool
    {
        $headers = [];

        foreach (self::PURPOSE_HEADERS as $name) {
            $headers[$name] = $request->headers->get($name);
        }

        return ! BotDetector::isPrefetch($headers) && ! BotDetector::isBot($request->userAgent());
    }
}
