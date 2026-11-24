<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Site\SiteShell;
use Illuminate\Http\JsonResponse;

/**
 * PWA manifest'i (TG-APP-23): eski manifest.webmanifest ile aynı; ad ve açıklama site ayarlarından gelir.
 */
final class ManifestController extends Controller
{
    public function __invoke(SiteShell $shell): JsonResponse
    {
        $icon = static fn (string $size, string $purpose, string $file): array => [
            'src' => '/icons/'.$file,
            'sizes' => $size,
            'type' => 'image/png',
            'purpose' => $purpose,
        ];
        $shortcut = static fn (string $name, string $url): array => [
            'name' => $name,
            'url' => $url,
            'icons' => [['src' => '/icons/icon-192.png', 'sizes' => '192x192']],
        ];

        $manifest = [
            'name' => $shell->siteName(),
            'short_name' => $shell->siteName(),
            'description' => $shell->setting(SiteShell::APP_DESCRIPTION),
            'lang' => 'tr',
            'dir' => 'ltr',
            'id' => '/',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => SiteShell::THEME_COLOR,
            'theme_color' => SiteShell::THEME_COLOR,
            'categories' => ['education', 'books', 'lifestyle'],
            'icons' => [
                $icon('192x192', 'any', 'icon-192.png'),
                $icon('512x512', 'any', 'icon-512.png'),
                $icon('192x192', 'maskable', 'maskable-192.png'),
                $icon('512x512', 'maskable', 'maskable-512.png'),
            ],
            'shortcuts' => [
                $shortcut('Sohbetler', '/sohbetler'),
                $shortcut('Sözler', '/sozler'),
                $shortcut('Yazılar', '/yazilar'),
            ],
        ];

        return new JsonResponse($manifest, 200, [
            'Content-Type' => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
