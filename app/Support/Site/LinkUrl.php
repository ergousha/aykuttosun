<?php

declare(strict_types=1);

namespace App\Support\Site;

/**
 * Panelden girilen bağlantı adreslerinin izin listesi (TG-SEC-08): site içi yol (/…), http(s), mailto:, tel:.
 * javascript:, data: ve protokolsüz (//alan) adresler reddedilir; şablon da çizmeden önce yeniden denetler.
 */
final class LinkUrl
{
    public static function isSafe(?string $url): bool
    {
        if ($url === null) {
            return false;
        }

        $url = trim($url);

        if ($url === '' || preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\');
        }

        return preg_match('#^(https?://[^/\s]+|mailto:[^\s]+|tel:\+?[0-9]+)#i', $url) === 1;
    }

    public static function isInternal(string $url): bool
    {
        return str_starts_with($url, '/') && ! str_starts_with($url, '//');
    }

    /**
     * Yolun karşılaştırma biçimi: sorgu/parça atılır, sondaki eğik çizgi kaldırılır ("/" kalır).
     */
    public static function normalizePath(string $path): string
    {
        $path = (string) strtok($path, '?#');

        return '/'.trim($path, '/');
    }
}
