<?php

declare(strict_types=1);

namespace App\Support\Csp;

/**
 * İstek başına CSP nonce'u (docs/uygulama-plani.md §4.4, §4.6). Kapsayıcıda "scoped" tekildir: her istekte
 * yenisi üretilir. Blade'de: <script nonce="{{ csp_nonce() }}">. Güvenlik başlıkları ara katmanı (Dalga B1)
 * Content-Security-Policy başlığını aynı değerle yazar.
 *
 * Tam sayfa önbelleği gövdeyi saklarken nonce'u PLACEHOLDER ile değiştirir ve her sunumda o isteğin taze
 * nonce'unu yerine koyar.
 */
final class CspNonce implements \Stringable
{
    public const string PLACEHOLDER = '__CSP_NONCE_PLACEHOLDER__';

    private ?string $value = null;

    public function value(): string
    {
        return $this->value ??= rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }

    public function __toString(): string
    {
        return $this->value();
    }
}
