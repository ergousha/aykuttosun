<?php

declare(strict_types=1);

namespace App\Domain\Talks;

/**
 * YouTube oynatma listesi kimliği ayrıştırıcı (TG §9.3, İG 4.6). Editör kimliği (PL…) ya da listenin herhangi
 * bir adresini yapıştırabilir; saklanan ve sayfaya yazılan her zaman yalnızca kimliktir.
 *
 *   YouTubePlaylist::parse('PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht')                          → aynı kimlik
 *   YouTubePlaylist::parse('https://www.youtube.com/playlist?list=PL…')                   → PL…
 *   YouTubePlaylist::parse('https://youtu.be/abc?list=PL…'), '…/watch?v=…&list=PL…',
 *       'youtube.com/playlist?list=PL…' (şemasız), '…youtube-nocookie.com/embed/videoseries?list=PL…' → PL…
 *   YouTubePlaylist::parse('https://ornek.com/playlist?list=PL…')                         → null (YouTube değil)
 *
 * Kimlik: herkese açık liste önekleri (PL oynatma listesi, OL albüm, UU kanal yüklemeleri, RD karışık) ve ardından
 * 10–62 harf/rakam/"-"/"_". Eski sitenin kısa kimlikleri (ör. PLdf2b279aOWQ) de geçerlidir. Kişiye özel listeler
 * (WL, LL, FL) gömülemediği için kabul edilmez.
 */
final class YouTubePlaylist
{
    /** Liste adresinin kabul edildiği alan adları (tam eşleşme; alt alan adı veya benzer ad kabul edilmez). */
    public const array HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'music.youtube.com',
        'youtu.be',
        'www.youtu.be',
        'youtube-nocookie.com',
        'www.youtube-nocookie.com',
    ];

    public const string ID_PATTERN = '/^(?:PL|OL|UU|RD)[A-Za-z0-9_-]{10,62}$/';

    public const int MAX_INPUT_LENGTH = 2048;

    /**
     * Kimlik ya da liste adresinden kimliği döner; boş, YouTube dışı veya geçersizse null.
     */
    public static function parse(?string $input): ?string
    {
        $value = trim((string) $input);

        if ($value === '' || strlen($value) > self::MAX_INPUT_LENGTH || preg_match('/[\s\x00-\x1F\x7F]/', $value) === 1) {
            return null;
        }

        if (self::isValidId($value)) {
            return $value;
        }

        $url = preg_match('#^[a-z][a-z0-9+.-]*://#i', $value) === 1 ? $value : 'https://'.$value;
        $parts = parse_url($url);

        if (! is_array($parts)
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! in_array(strtolower($parts['host'] ?? ''), self::HOSTS, true)) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        $list = $query['list'] ?? null;

        return is_string($list) && self::isValidId($list) ? $list : null;
    }

    /**
     * Boş değer geçerlidir (liste isteğe bağlıdır); dolu değer ayrıştırılabilmelidir.
     */
    public static function isAcceptable(?string $input): bool
    {
        return trim((string) $input) === '' || self::parse($input) !== null;
    }

    public static function isValidId(string $id): bool
    {
        return preg_match(self::ID_PATTERN, $id) === 1;
    }

    /** Listenin YouTube'daki sayfası (eski sitenin "YouTube" düğmesi). */
    public static function playlistUrl(string $id): string
    {
        return 'https://www.youtube.com/playlist?list='.rawurlencode($id);
    }

    /** Gizlilik kipindeki gömülü oynatıcı adresi (site CSP'si: frame-src https://www.youtube-nocookie.com). */
    public static function embedUrl(string $id): string
    {
        return 'https://www.youtube-nocookie.com/embed/videoseries?list='.rawurlencode($id).'&autoplay=1&rel=0';
    }
}
