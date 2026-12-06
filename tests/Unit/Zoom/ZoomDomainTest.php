<?php

declare(strict_types=1);

use App\Domain\Events\EventSchedule;
use App\Domain\Zoom\JoinPassStatus;
use App\Domain\Zoom\SdkSignatureGenerator;
use App\Domain\Zoom\SyntheticEmail;
use App\Domain\Zoom\ZoomJoinWindow;
use App\Domain\Zoom\ZoomMode;
use App\Domain\Zoom\ZoomSettings;
use App\Domain\Zoom\ZoomWebhookVerifier;
use App\Exceptions\ZoomException;
use Carbon\CarbonImmutable;

/*
| Zoom saf PHP Domain katmanı birim testleri (#66, TG-TST-02 >= %90 kapsama, TG-ARC-01).
*/

test('ZoomMode etiketleri, yardımcıları ve varsayılan seçimi', function (): void {
    expect(ZoomMode::ApiEmbedded->getLabel())->toContain('gömülü oda')
        ->and(ZoomMode::ManualShared->getLabel())->toContain('acil durum yedeği')
        ->and(ZoomMode::ApiEmbedded->shortLabel())->toBe('Gömülü oda (API)')
        ->and(ZoomMode::ManualShared->shortLabel())->toBe('Elle bağlantı')
        ->and(ZoomMode::ApiEmbedded->isApiEmbedded())->toBeTrue()
        ->and(ZoomMode::ApiEmbedded->isManualShared())->toBeFalse()
        ->and(ZoomMode::ManualShared->isManualShared())->toBeTrue()
        ->and(ZoomMode::ManualShared->isApiEmbedded())->toBeFalse()
        ->and(ZoomMode::defaultFor(true))->toBe(ZoomMode::ApiEmbedded)
        ->and(ZoomMode::defaultFor(false))->toBe(ZoomMode::ManualShared)
        ->and(ZoomMode::options())->toHaveKeys(['api_embedded', 'manual_shared']);
})->group('TG-TST-02');

test('JoinPassStatus durum makinesi, etiketler ve renkler', function (): void {
    expect(JoinPassStatus::fromState(true, true, true, true, true))->toBe(JoinPassStatus::Revoked)
        ->and(JoinPassStatus::fromState(false, true, false, true, true))->toBe(JoinPassStatus::InMeeting)
        ->and(JoinPassStatus::fromState(false, false, true, true, true))->toBe(JoinPassStatus::Left)
        ->and(JoinPassStatus::fromState(false, false, false, false, true))->toBe(JoinPassStatus::Claimed)
        ->and(JoinPassStatus::fromState(false, false, false, true, false))->toBe(JoinPassStatus::Claimed)
        ->and(JoinPassStatus::fromState(false, false, false, false, false))->toBe(JoinPassStatus::NotJoined)
        ->and(JoinPassStatus::NotJoined->canClaim())->toBeTrue()
        ->and(JoinPassStatus::Claimed->canClaim())->toBeTrue()
        ->and(JoinPassStatus::InMeeting->canClaim())->toBeTrue()
        ->and(JoinPassStatus::Left->canClaim())->toBeTrue()
        ->and(JoinPassStatus::Revoked->canClaim())->toBeFalse()
        ->and(JoinPassStatus::Claimed->getLabel())->toBe('Oturum Başlatıldı');

    foreach (JoinPassStatus::cases() as $status) {
        expect($status->getLabel())->not->toBeEmpty()
            ->and($status->getColor())->not->toBeEmpty();
    }
})->group('TG-TST-02');

test('SyntheticEmail deterministik KVKK takma adresi üretir ve geçersiz girdileri reddeder', function (): void {
    $email = SyntheticEmail::generate(42, 7, 'gizli-anahtar');
    $same = SyntheticEmail::generate(42, 7, 'gizli-anahtar');
    $otherMember = SyntheticEmail::generate(42, 8, 'gizli-anahtar');

    expect($email)->toBe($same)
        ->and($email)->not->toBe($otherMember)
        ->and($email)->toStartWith('k-42-')
        ->and($email)->toEndWith('@etkinlik.aykuttosun.org')
        ->and(SyntheticEmail::isSynthetic($email))->toBeTrue()
        ->and(SyntheticEmail::isSynthetic('gercek@ornek.com'))->toBeFalse();

    expect(static fn (): string => SyntheticEmail::generate(0, 7, 'k'))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): string => SyntheticEmail::generate(1, 0, 'k'))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): string => SyntheticEmail::generate(1, 2, '   '))->toThrow(InvalidArgumentException::class);
})->group('TG-TST-02');

test('SdkSignatureGenerator saf PHP HS256 JWT üretir ve zaman damgaları doğrudur', function (): void {
    $generator = new SdkSignatureGenerator;
    $now = CarbonImmutable::parse('2026-12-04 19:00:00', 'UTC');
    $secret = 'sdk-secret-deneme-anahtari';

    $jwt = $generator->generate('sdk-client-123', $secret, '812 3456 7890', SdkSignatureGenerator::ROLE_ATTENDEE, $now);
    $parts = explode('.', $jwt);

    expect($parts)->toHaveCount(3);

    $decode = static function (string $segment): array {
        $padded = strtr($segment, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) base64_decode($padded, true), true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    };

    $header = $decode($parts[0]);
    $payload = $decode($parts[1]);
    $expectedSig = SdkSignatureGenerator::base64UrlEncode(hash_hmac('sha256', $parts[0].'.'.$parts[1], $secret, true));

    expect($header)->toBe(['alg' => 'HS256', 'typ' => 'JWT'])
        ->and($payload['appKey'])->toBe('sdk-client-123')
        ->and($payload['sdkKey'])->toBe('sdk-client-123')
        ->and($payload['mn'])->toBe('81234567890')
        ->and($payload['role'])->toBe(0)
        ->and($payload['iat'])->toBe($now->getTimestamp() - 30)
        ->and($payload['exp'])->toBe($payload['iat'] + 1800)
        ->and($payload['tokenExp'])->toBe($payload['iat'] + 1800)
        ->and(hash_equals($expectedSig, $parts[2]))->toBeTrue();
})->group('TG-TST-02', 'TG-ARC-01');

test('SdkSignatureGenerator geçersiz parametreleri reddeder ve toplantı numarasını normalleştirir', function (): void {
    $generator = new SdkSignatureGenerator;

    expect(SdkSignatureGenerator::normalizeMeetingNumber('812-3456 7890'))->toBe('81234567890')
        ->and(SdkSignatureGenerator::normalizeMeetingNumber('abc'))->toBe('')
        ->and(static fn (): string => $generator->generate('', 's', '81234567890'))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): string => $generator->generate('id', 's', '123'))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): string => $generator->generate('id', 's', '81234567890', 2))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): string => $generator->generate('id', 's', '81234567890', 0, null, 60))->toThrow(InvalidArgumentException::class);
})->group('TG-TST-02');

test('ZoomJoinWindow 15 dk penceresini, tk ayrıştırmasını ve WebView tespitini hesaplar', function (): void {
    $start = CarbonImmutable::parse('2026-12-04 20:00:00', 'UTC');
    $end = CarbonImmutable::parse('2026-12-04 21:30:00', 'UTC');
    $schedule = new EventSchedule($start, $end);

    expect(ZoomJoinWindow::clampMinutes(-5))->toBe(0)
        ->and(ZoomJoinWindow::clampMinutes(500))->toBe(180)
        ->and(ZoomJoinWindow::opensAt($schedule, 15)->toIso8601String())->toBe('2026-12-04T19:45:00+00:00')
        ->and(ZoomJoinWindow::state($schedule, true, 15, $start))->toBe(ZoomJoinWindow::STATE_CANCELLED)
        ->and(ZoomJoinWindow::state($schedule, false, 15, $end->addMinute()))->toBe(ZoomJoinWindow::STATE_ENDED)
        ->and(ZoomJoinWindow::state($schedule, false, 15, $start->subMinutes(20)))->toBe(ZoomJoinWindow::STATE_EARLY)
        ->and(ZoomJoinWindow::isOpen($schedule, false, 15, $start->subMinutes(15)))->toBeTrue()
        ->and(ZoomJoinWindow::isOpen($schedule, false, 15, $start->addMinutes(10)))->toBeTrue()
        ->and(ZoomJoinWindow::secondsUntilOpen($schedule, 15, $start->subMinutes(20)))->toBe(300)
        ->and(ZoomJoinWindow::secondsUntilOpen($schedule, 15, $start))->toBe(0);

    expect(ZoomJoinWindow::extractTk('https://us02web.zoom.us/w/81234567890?tk=abc123.xyz&pwd=1'))->toBe('abc123.xyz')
        ->and(ZoomJoinWindow::extractTk('https://us02web.zoom.us/j/81234567890'))->toBeNull()
        ->and(ZoomJoinWindow::extractTk(''))->toBeNull()
        ->and(ZoomJoinWindow::extractTk(null))->toBeNull()
        ->and(ZoomJoinWindow::extractTk('https://us02web.zoom.us/w/81234567890?tk=   '))->toBeNull();

    expect(ZoomJoinWindow::isInAppBrowser(null))->toBeFalse()
        ->and(ZoomJoinWindow::isInAppBrowser('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36'))->toBeFalse()
        ->and(ZoomJoinWindow::isInAppBrowser('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'))->toBeFalse()
        ->and(ZoomJoinWindow::isInAppBrowser('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148'))->toBeTrue()
        ->and(ZoomJoinWindow::isInAppBrowser('Mozilla/5.0 (Linux; Android 14; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/120.0 Mobile Safari/537.36'))->toBeTrue()
        ->and(ZoomJoinWindow::isInAppBrowser('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Instagram 305.0'))->toBeTrue()
        ->and(ZoomSettings::ENCRYPTED_KEYS)->toContain(ZoomSettings::CLIENT_SECRET, ZoomSettings::SDK_CLIENT_SECRET, ZoomSettings::WEBHOOK_SECRET_TOKEN);
})->group('TG-TST-02');

test('ZoomWebhookVerifier HMAC-SHA256 imza, CRC el sıkışması, zaman penceresi ve eventKey hesaplar', function (): void {
    $verifier = new ZoomWebhookVerifier;
    $secret = 'zoom-webhook-secret-token-2026';
    $now = CarbonImmutable::parse('2026-12-04 19:00:00', 'UTC');
    $timestamp = (string) $now->getTimestamp();
    $rawBody = '{"event":"meeting.participant_joined","event_ts":1796410800000}';

    $signature = $verifier->signature($rawBody, $timestamp, $secret);
    expect($signature)->toStartWith('v0=')
        ->and(strlen($signature))->toBe(67)
        ->and($verifier->verifySignature($rawBody, $timestamp, $signature, $secret, $now))->toBeTrue()
        ->and($verifier->verifySignature($rawBody, $timestamp, $signature, 'yanlis-sir', $now))->toBeFalse()
        ->and($verifier->verifySignature($rawBody.' ', $timestamp, $signature, $secret, $now))->toBeFalse()
        ->and($verifier->verifySignature($rawBody, (string) ($now->getTimestamp() - 301), $signature, $secret, $now))->toBeFalse()
        ->and($verifier->verifySignature($rawBody, 'abc', $signature, $secret, $now))->toBeFalse()
        ->and($verifier->verifySignature($rawBody, null, $signature, $secret, $now))->toBeFalse()
        ->and($verifier->verifySignature($rawBody, $timestamp, 'invalid', $secret, $now))->toBeFalse()
        ->and($verifier->verifySignature($rawBody, $timestamp, $signature, '', $now))->toBeFalse();

    $crc = $verifier->urlValidationResponse('plain-token-abc', $secret);
    expect($crc['plainToken'])->toBe('plain-token-abc')
        ->and($crc['encryptedToken'])->toBe(hash_hmac('sha256', 'plain-token-abc', $secret));

    $keyA = $verifier->eventKey('meeting.participant_joined', '845 1122 3344', 'reg-1', '1796410800000', $rawBody);
    $keyB = $verifier->eventKey('meeting.participant_joined', '84511223344', 'REG-1', '1796410800000', $rawBody);
    $keyC = $verifier->eventKey('meeting.participant_joined', '84511223344', 'reg-1', '1796410809999', $rawBody);
    $fallbackKey = $verifier->eventKey('meeting.other', '', null, null, $rawBody);

    expect($keyA)->toBe($keyB)
        ->and(strlen($keyA))->toBe(64)
        ->and($keyA)->not->toBe($keyC)
        ->and(strlen($fallbackKey))->toBe(64);

    expect(static fn (): string => $verifier->signature($rawBody, $timestamp, '   '))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): string => $verifier->encryptedToken('', $secret))->toThrow(InvalidArgumentException::class);
})->group('TG-TST-02', 'TG-SEC-16');

test('ZoomException::isTransient yalnızca geçici bağlantı/429/5xx veya açıkça işaretli hataları geçici sayar', function (): void {
    expect(ZoomException::notConfigured()->isTransient())->toBeFalse()
        ->and(ZoomException::invalidResponse('test')->isTransient())->toBeFalse()
        ->and(ZoomException::apiFailed('test', 400)->isTransient())->toBeFalse()
        ->and(ZoomException::apiFailed('test', 401)->isTransient())->toBeFalse()
        ->and(ZoomException::apiFailed('test', 404)->isTransient())->toBeFalse()
        ->and(ZoomException::oauthFailed(401)->isTransient())->toBeFalse()
        ->and(ZoomException::connectionFailed('test')->isTransient())->toBeTrue()
        ->and(ZoomException::oauthFailed()->isTransient())->toBeTrue()
        ->and(ZoomException::oauthFailed(429)->isTransient())->toBeTrue()
        ->and(ZoomException::oauthFailed(503)->isTransient())->toBeTrue()
        ->and(ZoomException::apiFailed('test', 429)->isTransient())->toBeTrue()
        ->and(ZoomException::apiFailed('test', 500)->isTransient())->toBeTrue()
        ->and(ZoomException::apiFailed('test', 401, transient: true)->isTransient())->toBeTrue();
})->group('TG-TST-02');
