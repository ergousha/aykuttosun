<?php

declare(strict_types=1);

namespace App\Support\Site;

use JsonException;

/**
 * Service worker betiği (TG-APP-23). Kaynak resources/js/service-worker.js'tedir; başına sürüm ve uygulama
 * kabuğu listesini taşıyan SW_CONFIG eklenir. Sürüm; derleme manifest'inin (public/build/manifest.json), betik
 * kaynağının ve kabuk listesinin özetidir: her derlemede (ve betik değiştiğinde) önbellek adları değişir.
 */
final readonly class ServiceWorker
{
    public const string SOURCE = 'js/service-worker.js';

    /** Kabukta önbelleğe alınan site sayfaları ve dosyalar (çevrimdışı yedek sayfası dahil). */
    public const array SHELL_URLS = [
        '/',
        '/cevrimdisi',
        '/manifest.webmanifest',
        '/icons/favicon-32.png',
        '/icons/icon-192.png',
        '/icons/icon-512.png',
        '/icons/apple-touch-icon.png',
    ];

    /** Derleme girdileri: bunların JS ve CSS çıktıları kırpılmayan kabuk önbelleğine eklenir (SW_CONFIG.assets). */
    public const array BUILD_ENTRIES = [
        'resources/css/site.css',
        'resources/css/site-extra.css',
        'resources/js/site.js',
    ];

    /**
     * Hiç önbelleğe alınmayan yol önekleri: panel, Livewire, Filament'in yayımlanan dosyaları (/css, /js, /fonts
     * altında), test uç noktaları, önizleme, sayaç. Bu öneklerdeki sayfaların yaptığı istekler de (Referer)
     * önbelleğe alınmaz.
     */
    public const array BYPASS_PREFIXES = [
        '/panel',
        '/livewire',
        '/filament',
        '/css/filament',
        '/js/filament',
        '/fonts/filament',
        '/_test',
        '/onizleme',
        '/i/',
        '/sw.js',
        '/kayit',
        '/giris',
        '/cikis',
        '/eposta-dogrula',
        '/parola-sifirla',
        '/hesabim',
        '/etkinlikler/tevhidhane',
    ];

    public function __construct(
        private BuildManifest $build,
        private string $sourcePath,
        private string $logoUrl,
    ) {}

    public static function fromApplication(SiteShell $shell): self
    {
        return new self(BuildManifest::default(), resource_path(self::SOURCE), $shell->logoUrl());
    }

    /**
     * @throws JsonException
     */
    public function script(): string
    {
        $source = is_file($this->sourcePath) ? (string) file_get_contents($this->sourcePath) : '';
        $config = $this->config($source);

        return '/* Aykut Tosun – service worker (sürüm '.$config['version'].') */'."\n"
            .'const SW_CONFIG = '.json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG).";\n"
            .$source;
    }

    /**
     * @return array{version: string, shell: list<string>, assets: list<string>, bypass: list<string>, offline: string}
     *
     * @throws JsonException
     */
    public function config(string $source = ''): array
    {
        $assets = $this->build->entryFiles(self::BUILD_ENTRIES);
        $shell = array_values(array_unique([...self::SHELL_URLS, $this->logoUrl]));
        $manifest = $this->build->contents();

        return [
            'version' => substr(hash('sha256', $manifest."\n".$source."\n".json_encode([$shell, self::BYPASS_PREFIXES], JSON_THROW_ON_ERROR)), 0, 12),
            'shell' => $shell,
            'assets' => $assets,
            'bypass' => self::BYPASS_PREFIXES,
            'offline' => '/cevrimdisi',
        ];
    }
}
