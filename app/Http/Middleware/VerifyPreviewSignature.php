<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Publishing\PreviewUrl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Önizleme rotasında (PreviewUrl::PATH_PREFIX/{type}/{id}) imzayı ve süreyi doğrular (TG-APP-03).
 * Geçersiz veya süresi dolmuş adres 403 döner. Yanıt önbelleğe alınmaz ve arama motorlarına kapalıdır.
 *
 * Rota parametre adları: {type} ve {id}.
 */
final readonly class VerifyPreviewSignature
{
    public function __construct(private PreviewUrl $previewUrl) {}

    public function handle(Request $request, Closure $next): Response
    {
        $type = $request->route('type');
        $id = $request->route('id');
        $expires = $request->query('expires');
        $signature = $request->query('signature');

        $valid = (is_string($type) || is_int($type))
            && (is_string($id) || is_int($id))
            && $this->previewUrl->verify(
                $type,
                $id,
                is_string($expires) ? $expires : null,
                is_string($signature) ? $signature : null,
            );

        abort_unless($valid, 403, 'Önizleme bağlantısının süresi dolmuş veya bağlantı geçersiz.');

        /** @var Response $response */
        $response = $next($request);
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
