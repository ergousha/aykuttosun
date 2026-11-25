<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\FormatProfile;
use App\Domain\Legacy\LegacyUrl;
use App\Domain\Legacy\LegacyUrlKind;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Eski adresleri uygulamanın kendisine (HTTP çekirdeği, ağ yok) sorarak LegacyUrlMap beklentisini denetler
 * (plan §4.12, TG §11 adım 5). `aktar:adresler` komutu ve tests/Feature/Legacy/LegacyUrlMappingTest kullanır.
 *
 * Sayfa: eğik çizgili eski adres 301 ile yeni adrese, orada 200 ve içerik sayfasında eski verideki başlık (h1).
 * Statik dosya: public/ altında var (Apache sunar; uygulamaya gelmez). Yönlendirme: 301 → hedef dosya var.
 * Rota: 200. Kaldırılan: 403/404 (asla 200 veya 5xx).
 */
final readonly class LegacyUrlChecker
{
    /** Henüz kurulmamış modül sayfaları: adres → rota adı (rota kaydedilince olağan denetime girer). */
    public const array PENDING_ROUTES = ['/etkinlikler' => 'site.etkinlikler'];

    private const int MAX_REDIRECTS = 3;

    public function __construct(private Kernel $kernel) {}

    /**
     * @param  array<string, string>  $headings  yeni adres → beklenen h1 (LegacyUrlMap::expectedHeadings)
     */
    public function check(LegacyUrl $url, array $headings = []): LegacyUrlCheck
    {
        return match ($url->kind) {
            LegacyUrlKind::Page => $this->page($url, $headings),
            LegacyUrlKind::Asset => $this->asset($url),
            LegacyUrlKind::Redirect => $this->redirect($url),
            LegacyUrlKind::Route => $this->route($url),
            LegacyUrlKind::Removed => $this->removed($url),
            LegacyUrlKind::Unmapped => LegacyUrlCheck::failed($url, '—', 'eşlenmemiş eski dosya; LegacyUrlMap\'e kural eklenmeli'),
        };
    }

    /**
     * @param  array<string, string>  $headings
     */
    private function page(LegacyUrl $url, array $headings): LegacyUrlCheck
    {
        [$response, $finalPath, $chain] = $this->follow($url->legacyPath);
        $status = $response->getStatusCode();
        $pendingRoute = self::PENDING_ROUTES[$url->target ?? ''] ?? null;

        if ($status === 404 && $pendingRoute !== null && ! Route::has($pendingRoute)) {
            return LegacyUrlCheck::pending($url, $chain, $pendingRoute.' rotası henüz yok (Dalga D1)');
        }

        if ($status !== 200) {
            return LegacyUrlCheck::failed($url, $chain, 'son yanıt '.$status);
        }

        if ($finalPath !== $url->target) {
            return LegacyUrlCheck::failed($url, $chain, 'beklenen adres '.$url->target.', varılan '.$finalPath);
        }

        if ($url->legacyPath !== $url->target && ! str_starts_with($chain, '301')) {
            return LegacyUrlCheck::failed($url, $chain, 'eğik çizgili eski adres kalıcı yönlendirme (301) vermedi');
        }

        $expected = $headings[$url->target] ?? null;

        if ($expected !== null) {
            $heading = self::heading((string) $response->getContent());

            if (FormatProfile::normalize($heading) !== FormatProfile::normalize($expected)) {
                return LegacyUrlCheck::failed($url, $chain, 'başlık "'.$heading.'", beklenen "'.$expected.'"');
            }
        }

        return LegacyUrlCheck::passed($url, $chain);
    }

    private function asset(LegacyUrl $url): LegacyUrlCheck
    {
        return is_file(public_path(ltrim((string) $url->target, '/')))
            ? LegacyUrlCheck::passed($url, '200 (public'.$url->target.')')
            : LegacyUrlCheck::failed($url, '—', 'public'.$url->target.' yok');
    }

    private function redirect(LegacyUrl $url): LegacyUrlCheck
    {
        $response = $this->request($url->legacyPath);
        $location = (string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH);
        $chain = $response->getStatusCode().($location !== '' ? ' → '.$location : '');

        if ($response->getStatusCode() !== 301 || $location !== $url->target) {
            return LegacyUrlCheck::failed($url, $chain, 'beklenen 301 → '.$url->target);
        }

        return is_file(public_path(ltrim($location, '/')))
            ? LegacyUrlCheck::passed($url, $chain.' → 200 (statik)')
            : LegacyUrlCheck::failed($url, $chain, 'public'.$location.' yok');
    }

    private function route(LegacyUrl $url): LegacyUrlCheck
    {
        $status = $this->request($url->legacyPath)->getStatusCode();

        return $status === 200 ? LegacyUrlCheck::passed($url, '200') : LegacyUrlCheck::failed($url, (string) $status, 'beklenen 200');
    }

    private function removed(LegacyUrl $url): LegacyUrlCheck
    {
        $status = $this->request($url->legacyPath)->getStatusCode();

        return in_array($status, [403, 404, 410], true)
            ? LegacyUrlCheck::passed($url, (string) $status)
            : LegacyUrlCheck::failed($url, (string) $status, 'kaldırılan dosya 403/404 dönmeli');
    }

    /**
     * Yönlendirmeleri izler.
     *
     * @return array{0: Response, 1: string, 2: string} son yanıt, son adres, zincir ("301 → /x → 200")
     */
    private function follow(string $path): array
    {
        $chain = [];

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = $this->request($path);
            $chain[] = (string) $response->getStatusCode();

            if (! $response->isRedirection()) {
                break;
            }

            $location = (string) $response->headers->get('Location');
            $next = (string) parse_url($location, PHP_URL_PATH);
            $path = $next !== '' ? $next : '/';
            $chain[] = $path;
        }

        return [$response, $path, implode(' → ', $chain)];
    }

    private function request(string $path): Response
    {
        $base = rtrim((string) config('app.url', 'http://localhost'), '/');
        $request = Request::create($base.$path, 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
        $response = $this->kernel->handle($request);
        $this->kernel->terminate($request, $response);

        return $response;
    }

    private static function heading(string $html): string
    {
        if (preg_match('#<h1[^>]*>(.*?)</h1>#su', $html, $match) !== 1) {
            return '';
        }

        return trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
