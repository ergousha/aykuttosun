<?php

declare(strict_types=1);

use App\Domain\Settings\Settings;
use App\Support\Csp\CspNonce;

if (! function_exists('settings')) {
    /**
     * settings() → Settings servisi; settings('site.motto', 'varsayılan') → değer.
     *
     * @return ($key is null ? Settings : mixed)
     */
    function settings(?string $key = null, mixed $default = null): mixed
    {
        $settings = app(Settings::class);

        return $key === null ? $settings : $settings->get($key, $default);
    }
}

if (! function_exists('csp_nonce')) {
    /**
     * Bu isteğin CSP nonce'u: <script nonce="{{ csp_nonce() }}">.
     */
    function csp_nonce(): string
    {
        return app(CspNonce::class)->value();
    }
}
