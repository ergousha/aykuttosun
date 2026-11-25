<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Eski sitenin her dosyasının adresi → yeni sitedeki karşılığı (plan §4.12, TG §11 adım 5 "adresleri eşle").
 * Girdi `origin/legacy` dalının dosya listesidir (database/legacy/eski-dosyalar.txt, bin/legacy-snapshot üretir).
 *
 *   <yol>/index.html            sayfa: eski adres "/<yol>/" → 301 → "/<yol>" (200; doğru içerik başlığıyla)
 *   index.html                  ana sayfa "/" (200)
 *   icons/<dosya>               aynı adreste statik dosya (public/icons)
 *   logo/<png|svg>/<dosya>      301 → /brand/<png|svg>/<dosya> (logolar public/brand'e taşındı, K-A1-18)
 *   manifest.webmanifest, sw.js, robots.txt, sitemap.xml   aynı adreste uygulama rotası (200)
 *   assets/*, 404.html          kaldırıldı (404): eski derleme ve hata sayfası dosyaları; sayfalar artık sunucuda
 *                               çizilir, varlıklar Vite ile derlenir, bilinmeyen adres 404 sayfasını gösterir
 *   tools/*, BENIOKU.md, _headers, nokta dosyaları, .github, betikler   kaldırıldı (403/404): eski sitenin araç ve
 *                               ayar dosyaları, içerik değil
 *   başka her şey               eşlenmedi: test başarısız olur (yeni bir eski dosya kararsız kalmasın)
 */
final class LegacyUrlMap
{
    /** Statik dosyası yeni sitede aynı adreste olan dizinler (public/) */
    private const array SAME_PATH_FILES = ['icons/'];

    private const array ROUTES = ['manifest.webmanifest', 'sw.js', 'robots.txt', 'sitemap.xml'];

    private const array REMOVED_BUILD = ['assets/', '404.html'];

    private const array REMOVED_TOOLING = ['tools/', '.github/', '.htaccess', '.gitignore', '_headers', 'BENIOKU.md'];

    /**
     * @param  list<string>  $files  depo köküne göre yollar (git ls-tree -r --name-only)
     * @return list<LegacyUrl> eski adrese göre sıralı
     */
    public static function fromFiles(array $files): array
    {
        $urls = [];

        foreach ($files as $file) {
            $file = trim($file);

            if ($file === '' || str_starts_with($file, '#')) {
                continue;
            }

            $url = self::map($file);
            $urls[$url->legacyPath] = $url;
        }

        ksort($urls, SORT_STRING);

        return array_values($urls);
    }

    /**
     * @return list<string> dosya listesinin satırları (yorumlar ve boş satırlar hariç)
     */
    public static function parseList(string $contents): array
    {
        $lines = preg_split('/\R/', $contents) ?: [];

        return array_values(array_filter(array_map(trim(...), $lines), static fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#')));
    }

    public static function map(string $file): LegacyUrl
    {
        if ($file === 'index.html') {
            return new LegacyUrl('/', LegacyUrlKind::Page, '/', 'Ana sayfa');
        }

        if (str_ends_with($file, '/index.html')) {
            $path = '/'.substr($file, 0, -strlen('/index.html'));

            return new LegacyUrl($path.'/', LegacyUrlKind::Page, $path, 'Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider');
        }

        $path = '/'.$file;

        foreach (self::SAME_PATH_FILES as $prefix) {
            if (str_starts_with($file, $prefix)) {
                return new LegacyUrl($path, LegacyUrlKind::Asset, $path, 'Aynı adreste statik dosya');
            }
        }

        if (preg_match('#^logo/(png|svg)/([a-z0-9-]+\.(?:png|svg))$#', $file, $match) === 1) {
            return new LegacyUrl($path, LegacyUrlKind::Redirect, '/brand/'.$match[1].'/'.$match[2], 'Logolar /brand altına taşındı (K-A1-18)');
        }

        if (in_array($file, self::ROUTES, true)) {
            return new LegacyUrl($path, LegacyUrlKind::Route, $path, 'Aynı adreste uygulama rotası');
        }

        foreach (self::REMOVED_BUILD as $prefix) {
            if ($file === $prefix || str_starts_with($file, $prefix)) {
                return new LegacyUrl($path, LegacyUrlKind::Removed, null, 'Eski derleme/hata dosyası; sayfalar sunucuda çizilir, varlıklar Vite ile derlenir');
            }
        }

        foreach (self::REMOVED_TOOLING as $prefix) {
            if ($file === $prefix || str_starts_with($file, $prefix)) {
                return new LegacyUrl($path, LegacyUrlKind::Removed, null, 'Eski sitenin araç/ayar dosyası; içerik değil');
            }
        }

        if (preg_match('/\.(bat|ps1|sh)$/i', $file) === 1) {
            return new LegacyUrl($path, LegacyUrlKind::Removed, null, 'Eski sitenin yerel çalıştırma betiği; içerik değil');
        }

        return new LegacyUrl($path, LegacyUrlKind::Unmapped, null, 'Eşlenmedi');
    }

    /**
     * İçerik sayfalarında beklenen başlık (h1): yeni adres → eski verideki ad.
     *
     * @return array<string, string>
     */
    public static function expectedHeadings(LegacyDataset $dataset): array
    {
        $headings = [];

        foreach (['makaleler' => '/makale/', 'denemeler' => '/deneme/', 'siirler' => '/siir/', 'sohbetler' => '/sohbet/'] as $key => $prefix) {
            foreach ($dataset->items($key) as $item) {
                $slug = LegacyDataset::text($item, 'slug');

                if ($slug !== '') {
                    $headings[$prefix.$slug] = LegacyDataset::text($item, 'title');
                }
            }
        }

        foreach ($dataset->risaleTexts() as $slug => $risale) {
            if (is_array($risale)) {
                $headings['/risale/'.(is_string($risale['slug'] ?? null) ? $risale['slug'] : $slug)] = LegacyDataset::text($risale, 'title');
            }
        }

        return $headings;
    }

    /**
     * Rapor (docs/eski-adresler.md): her eski adresin türü, yeni karşılığı ve notu. Durum kodları değil beklentiler
     * yazılır; dosya bu yüzden ortamdan bağımsızdır ve test, depodaki dosyanın güncel olduğunu denetler.
     *
     * @param  list<LegacyUrl>  $urls
     */
    public static function markdown(array $urls): string
    {
        $counts = [];

        foreach ($urls as $url) {
            $counts[$url->kind->label()] = ($counts[$url->kind->label()] ?? 0) + 1;
        }

        $lines = [
            '# Eski adres eşlemesi',
            '',
            '<!-- Bu dosya üretilir: bin/artisan aktar:adresler --yaz=docs/eski-adresler.md (kaynak: database/legacy/eski-dosyalar.txt). Elle düzenlemeyin. -->',
            '',
            'Eski statik sitenin (`origin/legacy`) her dosyasının adresi ve yeni sitedeki karşılığı (plan §4.12, TG §11 adım 5). '
                .'Beklentiler `tests/Feature/Legacy/LegacyUrlMappingTest.php` ile gerçek eski veri aktarılmış veritabanında '
                .'doğrulanır; sunucuda `bin/artisan aktar:adresler` aynı denetimi yapar. Eski `/#/…` bağlantıları tarayıcıda '
                .'yeni adrese taşınır (K-B3-11).',
            '',
            'Özet: '.implode(', ', array_map(static fn (string $label, int $count): string => $count.' '.$label, array_keys($counts), $counts)).' (toplam '.count($urls).').',
            '',
            '| Eski adres | Tür | Yeni adres | Beklenen | Not |',
            '|---|---|---|---|---|',
        ];

        foreach ($urls as $url) {
            $lines[] = '| `'.$url->legacyPath.'` | '.$url->kind->label().' | '.($url->target !== null ? '`'.$url->target.'`' : '—').' | '.$url->expectation().' | '.$url->note.' |';
        }

        return implode("\n", $lines)."\n";
    }
}
