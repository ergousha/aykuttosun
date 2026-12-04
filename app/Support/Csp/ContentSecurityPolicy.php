<?php

declare(strict_types=1);

namespace App\Support\Csp;

/**
 * Content-Security-Policy başlık değerini üretir (TG-SEC-09, docs/uygulama-plani.md §4.6).
 *
 * Politikalar config/security.php "csp" anahtarındadır: "site" her yanıtın temelidir, "panel" yalnızca
 * /panel altında site politikasının üzerine yazılır. "{nonce}" yer tutucusu isteğin nonce'uyla değiştirilir.
 * Önizleme rotası panelde iframe içinde açılabilsin diye frame-ancestors 'self' kullanır.
 */
final readonly class ContentSecurityPolicy
{
    private const array DEV_SERVER_DIRECTIVES = ['script-src', 'style-src', 'connect-src', 'font-src', 'img-src'];

    /**
     * @param  array<string, list<string>>  $site
     * @param  array<string, list<string>>  $panel
     * @param  list<string>  $devServerOrigins  Vite geliştirme sunucusu (yalnızca public/hot varken)
     */
    public function __construct(
        private array $site,
        private array $panel = [],
        private array $devServerOrigins = [],
    ) {}

    /**
     * @param  array<string, list<string>>  $additions  yönergelere EKLENEN kaynaklar (ör. security.csp.bot_challenge)
     * @param  array<string, list<string>>  $overrides  yönergenin tamamının ÜZERİNE yazılan kaynaklar (ör. style-src)
     */
    public function forSite(string $nonce, bool $frameableBySelf = false, array $additions = [], array $overrides = []): string
    {
        $directives = $this->site;

        if ($frameableBySelf) {
            $directives['frame-ancestors'] = ["'self'"];
        }

        foreach ($additions as $name => $sources) {
            $directives[$name] = [...($directives[$name] ?? []), ...$sources];
        }

        foreach ($overrides as $name => $sources) {
            $directives[$name] = $sources;
        }

        return $this->render($directives, $nonce);
    }

    public function forPanel(string $nonce): string
    {
        return $this->render([...$this->site, ...$this->panel], $nonce);
    }

    /**
     * @param  array<string, list<string>>  $directives
     */
    private function render(array $directives, string $nonce): string
    {
        $parts = [];

        foreach ($directives as $name => $sources) {
            // Geliştirme sunucusu CSS'in başvurduğu yazı tiplerini ve görselleri de kendi kökeninden sunar.
            if (in_array($name, self::DEV_SERVER_DIRECTIVES, true)) {
                $sources = [...$sources, ...$this->devServerSources($name)];
            }

            $sources = array_map(
                static fn (string $source): string => $source === '{nonce}' ? "'nonce-{$nonce}'" : $source,
                $sources,
            );

            $parts[] = trim($name.' '.implode(' ', array_unique($sources)));
        }

        return implode('; ', $parts);
    }

    /**
     * @return list<string>
     */
    private function devServerSources(string $directive): array
    {
        if ($directive !== 'connect-src') {
            return $this->devServerOrigins;
        }

        $sources = [];

        foreach ($this->devServerOrigins as $origin) {
            $sources[] = $origin;
            $sources[] = (string) preg_replace('#^http#', 'ws', $origin);
        }

        return $sources;
    }
}
