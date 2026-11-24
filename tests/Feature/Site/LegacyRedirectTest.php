<?php

declare(strict_types=1);

use App\Http\Middleware\RedirectTrailingSlash;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    Route::middleware('site')->group(function (): void {
        Route::get('/makaleler', fn (): string => 'liste')->name('test.makaleler');
        Route::get('/makale/{slug}', fn (string $slug): string => $slug);
    });
});

/**
 * Laravel'in test istemcisi adresin sonundaki eğik çizgiyi kırptığı için istek çekirdeğe doğrudan verilir.
 */
function rawGet(string $uri): Response
{
    return app(Kernel::class)->handle(Request::create('http://localhost'.$uri));
}

test('sonda eğik çizgili eski adresler 301 ile eğik çizgisiz adrese gider, sorgu korunur', function (string $from, string $to): void {
    $response = rawGet($from);

    expect($response->getStatusCode())->toBe(301)
        ->and($response->headers->get('Location'))->toBe($to);
})->with([
    ['/makaleler/', '/makaleler'],
    ['/makale/ihlas/', '/makale/ihlas'],
    ['/makaleler/?utm_source=x', '/makaleler?utm_source=x'],
])->group('TG-APP-20');

test('eğik çizgisiz adres yönlendirilmez; ana sayfa yönlendirilmez', function (): void {
    expect(rawGet('/makaleler')->getStatusCode())->toBe(200)
        ->and(rawGet('/')->getStatusCode())->toBe(200);
})->group('TG-APP-20');

test('yönlendirme dış siteye gidemez (açık yönlendirme yok)', function (): void {
    $request = Request::create('http://localhost/x');
    $request->server->set('REQUEST_URI', '//kotu.example.com/');
    $request->initialize($request->query->all(), [], [], [], [], $request->server->all());

    expect($request->getPathInfo())->toBe('//kotu.example.com/');

    $response = new RedirectTrailingSlash()->handle($request, fn (): Response => new Response('geçti'));

    expect($response->getStatusCode())->toBe(301)
        ->and($response->headers->get('Location'))->toBe('/kotu.example.com');
})->group('TG-SEC-08');

test('POST istekleri yönlendirilmez', function (): void {
    $request = Request::create('http://localhost/form/', 'POST');
    $response = new RedirectTrailingSlash()->handle($request, fn (): Response => new Response('geçti'));

    expect($response->getContent())->toBe('geçti');
});

test('eski "/#/…" bağlantıları için istemci tarafı yönlendirme betiği düzende vardır', function (): void {
    $html = (string) $this->get('/')->getContent();

    expect($html)
        ->toContain('/^#\\/[\\w\\-\\/%.]+$/.test(h)')
        ->toContain("location.replace('/' + p)")
        ->toContain("p.indexOf('//') < 0");
})->group('TG-APP-20');
