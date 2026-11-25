<?php

declare(strict_types=1);

use App\Domain\WhatsApp\GraphError;
use App\Domain\WhatsApp\RetryPolicy;
use App\Domain\WhatsApp\SendResult;

/*
| Geri çekilmeli yeniden deneme ve Meta hata kodları (TG-APP-17).
*/

test('hız sınırı ve geçici hatalar yeniden denenir; kalıcı hatalar ve belirsiz sonuç denenmez', function (GraphError $error, bool $retryable): void {
    expect($error->isRetryable())->toBe($retryable);
})->with([
    '130429 verim sınırı' => [new GraphError(130429, httpStatus: 400), true],
    '131056 aynı kişiye sık' => [new GraphError(131056, httpStatus: 400), true],
    '80007 hesap sınırı' => [new GraphError(80007), true],
    '4 uygulama sınırı' => [new GraphError(4), true],
    'HTTP 429' => [new GraphError(0, httpStatus: 429), true],
    '131000 bilinmeyen' => [new GraphError(131000, httpStatus: 500), true],
    'HTTP 503' => [new GraphError(2, httpStatus: 503), true],
    'bağlantı kurulamadı' => [GraphError::network('x'), true],
    '131026 WhatsApp yok' => [new GraphError(131026), false],
    '132001 şablon yok' => [new GraphError(132001, httpStatus: 404), false],
    '190 anahtar geçersiz' => [new GraphError(190, httpStatus: 401), false],
    'zaman aşımı (belirsiz)' => [GraphError::unknownOutcome('x'), false],
])->group('TG-APP-17');

test('bekleme ayardaki diziyi izler, son değer tekrarlanır; en çok deneme aşılınca durur', function (): void {
    $policy = new RetryPolicy(5, [60, 300, 900, 3600]);
    $limit = new GraphError(130429);

    expect($policy->delayAfter(1, $limit))->toBe(60)
        ->and($policy->delayAfter(2, $limit))->toBe(300)
        ->and($policy->delayAfter(3, $limit))->toBe(900)
        ->and($policy->delayAfter(4, $limit))->toBe(3600)
        ->and($policy->delayAfter(5, $limit))->toBeNull()
        ->and(new RetryPolicy(9, [60, 300])->delayAfter(7, $limit))->toBe(300)
        ->and($policy->delayAfter(1, new GraphError(131026)))->toBeNull();
})->group('TG-APP-17');

test('Retry-After daha uzunsa o, 131056\'da en az bir dakika; bekleme bir günü geçmez; boş dizi 60 sn', function (): void {
    $policy = new RetryPolicy(5, [5, 10]);

    expect($policy->delayAfter(1, new GraphError(130429, retryAfter: 120)))->toBe(120)
        ->and($policy->delayAfter(1, new GraphError(130429, retryAfter: 2)))->toBe(5)
        ->and($policy->delayAfter(1, new GraphError(131056)))->toBe(RetryPolicy::PAIR_RATE_SECONDS)
        ->and($policy->delayAfter(1, new GraphError(130429, retryAfter: 10_000_000)))->toBe(RetryPolicy::MAX_DELAY_SECONDS)
        ->and(new RetryPolicy(3, [0, -5])->schedule)->toBe([60])
        ->and(new RetryPolicy(0, [60])->delayAfter(1, new GraphError(130429)))->toBeNull();
})->group('TG-APP-17');

test('Graph hata yanıtı ayrıştırılır; Türkçe neden ve maskeli ayrıntı', function (): void {
    $error = GraphError::fromResponse([
        'error' => [
            'message' => '(#131056) (Business Account, Consumer Account) pair rate limit hit',
            'type' => 'OAuthException',
            'code' => 131056,
            'error_subcode' => 2494055,
            'error_data' => ['messaging_product' => 'whatsapp', 'details' => '+905550000001 için çok fazla mesaj'],
            'fbtrace_id' => 'Az',
        ],
    ], 400, 30);

    expect($error->code)->toBe(131056)
        ->and($error->subcode)->toBe(2494055)
        ->and($error->httpStatus)->toBe(400)
        ->and($error->retryAfter)->toBe(30)
        ->and($error->isRateLimit())->toBeTrue()
        ->and($error->reason())->toContain('Aynı kişiye kısa sürede')
        ->and($error->maskedDetail())->toBe('+90********01 için çok fazla mesaj')
        ->and(GraphError::fromResponse(null, 502)->code)->toBe(2)
        ->and(GraphError::fromResponse(['error' => 'x'], 400)->code)->toBe(0)
        ->and(new GraphError(999999, 'Bilinmeyen')->reason())->toBe('Bilinmeyen')
        ->and(new GraphError(999999)->reason())->toBe('WhatsApp hatası')
        ->and(new GraphError(190)->isConfigurationProblem())->toBeTrue()
        ->and(new GraphError(0, httpStatus: 401)->isConfigurationProblem())->toBeTrue()
        ->and(new GraphError(131026)->isConfigurationProblem())->toBeFalse()
        ->and(new GraphError(131026, '', '')->maskedDetail())->toBeNull()
        ->and(GraphError::fromWebhook(['code' => '131026', 'title' => 'Message undeliverable'])->reason())->toBe('Numara WhatsApp kullanmıyor veya mesaj iletilemiyor.');
})->group('TG-APP-17', 'TG-SEC-13');

test('gönderim sonucu: kabul (wamid) veya hata', function (): void {
    expect(SendResult::accepted('wamid.X')->isAccepted())->toBeTrue()
        ->and(SendResult::failed(new GraphError(131026))->isAccepted())->toBeFalse()
        ->and(SendResult::failed(new GraphError(131026))->error?->code)->toBe(131026);
})->group('TG-APP-17');
