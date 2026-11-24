<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Site\LinkUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Bağlantı adresi: site içi yol (/…), http(s)://, mailto: veya tel: (TG-SEC-08). javascript: vb. reddedilir.
 */
final class SafeLinkUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || ! LinkUrl::isSafe($value)) {
            $fail('Adres "/" ile başlayan bir site yolu ya da http(s)://, mailto: veya tel: ile başlayan bir bağlantı olmalıdır.');
        }
    }
}
