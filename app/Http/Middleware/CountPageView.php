<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Statistics\BotDetector;
use App\Support\Statistics\ContentStatsRecorder;
use App\Support\Statistics\PageViewSubject;
use App\Support\Statistics\PageViewSubjects;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * İçerik sayfalarının okunma sayacı (TG-APP-25, plan §4.7, docs/kararlar.md K-D3-01). "site" grubunda
 * CachePublicPage'in ÖNÜNDEdir: tam sayfa önbelleğinden sunulan (HIT) yanıtlar da sayılır.
 *
 * Sayma işi terminate() içindedir: yanıt ziyaretçiye gönderildikten sonra çalışır (PHP-FPM/LiteSpeed'de bağlantı
 * önce kapanır), ziyaretçinin beklediği süreye eklenmez. Yalnızca gerçek tarayıcıdan gelen, önceden getirme olmayan
 * GET isteğinin 200 HTML yanıtı ve okunan içerik bulunabildiyse (PageViewSubjects) sayılır. IP, çerez, kullanıcı
 * aracısı saklanmaz; kullanıcı aracısı yalnızca bot ayıklaması için okunur. Sayaç hatası ziyaretçiyi etkilemez.
 */
final readonly class CountPageView
{
    public function __construct(
        private PageViewSubjects $subjects,
        private ContentStatsRecorder $stats,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Gövde uzunluğu bilinirse istemci yanıtı son baytta tamamlanmış sayar; sayma (terminate) bağlantıyı açık
        // tuttuğu sunucularda da (Apache mod_php; PHP-FPM ve LiteSpeed bağlantıyı zaten önce kapatır) ziyaretçi beklemez.
        $content = $response->getContent();

        if ($this->countable($request, $response) && is_string($content) && ! $response->headers->has('Content-Encoding')) {
            $response->headers->set('Content-Length', (string) strlen($content));
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $this->countable($request, $response)) {
            return;
        }

        rescue(function () use ($request): void {
            $subject = $this->subjects->forRoute($request->route());

            if ($subject instanceof PageViewSubject) {
                $this->stats->recordView($subject->type, $subject->id);
            }
        }, report: false);
    }

    private function countable(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return false;
        }

        if (! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return false;
        }

        $headers = [];

        foreach (['sec-purpose', 'purpose', 'x-purpose', 'x-moz'] as $name) {
            $headers[$name] = $request->headers->get($name);
        }

        return ! BotDetector::isPrefetch($headers) && ! BotDetector::isBot($request->userAgent());
    }
}
