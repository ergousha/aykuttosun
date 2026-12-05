<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Support\Http\OutboundAllowlist;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Support\Carbon;
use Tests\Support\Events\EventFixtures;

/*
| AllowZoomEmbed CSP / Permissions-Policy / COOP-COEP izolasyonu ve dış izin listesi (#66, TG-SEC-09, TG-SEC-16, TG-APP-24).
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-04 18:10:00', 'UTC'));
    EventFixtures::consent();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('AllowZoomEmbed başlık gevşetmeleri yalnızca /etkinlikler/tevhidhane/{slug}/katil rotasına uygulanır', function (): void {
    $member = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84588887777')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();
    EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    $zoomRoom = $this->actingAs($member, 'member')
        ->get($event->path().'/katil')
        ->assertOk();

    $zoomCsp = (string) $zoomRoom->headers->get('Content-Security-Policy');
    expect($zoomRoom->headers->get('Permissions-Policy'))
        ->toContain('camera=(self)')
        ->toContain('microphone=(self)')
        ->and($zoomRoom->headers->get('Cross-Origin-Opener-Policy'))->toBe('same-origin')
        ->and($zoomRoom->headers->get('Cross-Origin-Embedder-Policy'))->toBe('credentialless')
        ->and($zoomCsp)
        ->toContain('https://source.zoom.us')
        ->toContain('https://*.zoom.us')
        ->toContain('wss://*.zoom.us')
        ->toContain("'wasm-unsafe-eval'")
        ->toContain('blob:')
        ->toContain('data:');

    // connect-src kök zoom.us (POST https://zoom.us/api/v1/wc/info), zoom.com ve CloudFront CDN'ini içerir.
    preg_match('/connect-src\s+([^;]+)/', $zoomCsp, $connectSrcMatch);
    $connectSources = explode(' ', trim($connectSrcMatch[1] ?? ''));
    expect($connectSources)->toContain(
        'https://source.zoom.us',
        'https://zoom.us',
        'https://*.zoom.us',
        'wss://*.zoom.us',
        'https://zoom.com',
        'https://*.zoom.com',
        'wss://*.zoom.com',
        'https://dmogdx0jrul3u.cloudfront.net',
    );

    // script-src yalnızca belirli Zoom/CDN kökenleriyle sınırlandırılmıştır (*.zoom.us / *.zoom.com jokerine izin verilmez).
    preg_match('/script-src\s+([^;]+)/', $zoomCsp, $scriptSrcMatch);
    $scriptSources = explode(' ', trim($scriptSrcMatch[1] ?? ''));
    expect($scriptSources)
        ->toContain('https://source.zoom.us', 'https://zoom.us', 'https://dmogdx0jrul3u.cloudfront.net')
        ->not->toContain('https://*.zoom.us')
        ->not->toContain('https://*.zoom.com');

    // Sitenin geri kalanı ve /panel gevşetmelerden etkilenmez (TG-SEC-09, TG-APP-24).
    foreach (['/', '/etkinlikler', '/etkinlikler/tevhidhane', '/hesabim', '/panel/login'] as $path) {
        $res = $this->actingAs($member, 'member')->get($path)->assertOk();
        $csp = (string) $res->headers->get('Content-Security-Policy');
        $perm = (string) $res->headers->get('Permissions-Policy');

        expect($perm)->toContain('camera=()')->toContain('microphone=()')->not->toContain('camera=(self)')
            ->and($res->headers->get('Cross-Origin-Embedder-Policy'))->toBeNull()
            ->and($csp)->not->toContain('source.zoom.us')->not->toContain('zoom.us')->not->toContain('zoom.com')->not->toContain('dmogdx0jrul3u.cloudfront.net')->not->toContain("'wasm-unsafe-eval'")
            ->and((string) $res->getContent())->not->toContain('zoom-room');
    }
})->group('TG-SEC-09', 'TG-APP-24');

test('dış HTTP izin listesi zoom.us ve api.zoom.us adreslerini içerir', function (): void {
    /** @var list<string> $list */
    $list = config('services.outbound_allowlist', []);
    $guard = new OutboundAllowlist($list);

    expect($list)->toContain('zoom.us', 'api.zoom.us')
        ->and($guard->allows(new Uri('https://zoom.us/oauth/token')))->toBeTrue()
        ->and($guard->allows(new Uri('https://api.zoom.us/v2/users/me/meetings')))->toBeTrue()
        ->and($guard->allows(new Uri('https://evil.zoom.us.example.com/steal')))->toBeFalse();
})->group('TG-SEC-16');
