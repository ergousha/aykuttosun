<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Exceptions\ZoomException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Zoom REST API v2 istemcisi (#66, TG-SEC-16).
 * Tüm dış çağrılar Laravel `Http` facade'ı üzerinden yapılır (`zoom.us`, `api.zoom.us` izin listesiyle).
 */
final readonly class ZoomClient
{
    public function __construct(
        private ZoomConfig $config,
        private ZoomOAuthTokenProvider $tokens,
    ) {}

    /**
     * Panel "Bağlantıyı Test Et" aksiyonu: taze OAuth belirteci alır ve toplantı sahibi hesabını doğrular.
     *
     * @return array{email: string|null, display_name: string|null, id: string|null}
     */
    public function testConnection(): array
    {
        $host = $this->encodeSegment($this->config->hostUserId());
        $response = $this->request('GET', "/v2/users/{$host}", operation: 'bağlantı testi', forceFreshToken: true);

        $email = $response->json('email');
        $first = $response->json('first_name');
        $last = $response->json('last_name');
        $id = $response->json('id');
        $displayName = trim((is_string($first) ? $first : '').' '.(is_string($last) ? $last : ''));

        return [
            'email' => is_string($email) && $email !== '' ? $email : null,
            'display_name' => $displayName !== '' ? $displayName : null,
            'id' => is_scalar($id) ? (string) $id : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{id: string, join_url: string, password: string}
     */
    public function createMeeting(array $payload): array
    {
        $host = $this->encodeSegment($this->config->hostUserId());
        $response = $this->request('POST', "/v2/users/{$host}/meetings", $payload, 'toplantı oluşturma');

        $id = $response->json('id');
        $joinUrl = $response->json('join_url');
        $password = $response->json('password', '');

        if (! is_scalar($id) || (string) $id === '' || ! is_string($joinUrl) || $joinUrl === '') {
            throw ZoomException::invalidResponse('toplantı oluşturma');
        }

        return [
            'id' => (string) $id,
            'join_url' => $joinUrl,
            'password' => is_string($password) ? $password : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateMeeting(string $meetingId, array $payload): void
    {
        $encoded = $this->encodeSegment($meetingId);
        $this->request('PATCH', "/v2/meetings/{$encoded}", $payload, 'toplantı güncelleme');
    }

    public function deleteMeeting(string $meetingId): void
    {
        $encoded = $this->encodeSegment($meetingId);
        $this->request('DELETE', "/v2/meetings/{$encoded}", operation: 'toplantı silme', accept404: true);
    }

    /**
     * JIT Zoom Registrant kaydı (#66): yalnızca tam ad ve sentetik KVKK e-postası gönderilir.
     *
     * @return array{registrant_id: string, join_url: string}
     */
    public function addRegistrant(string $meetingId, string $firstName, string $lastName, string $syntheticEmail): array
    {
        $encoded = $this->encodeSegment($meetingId);
        $response = $this->request('POST', "/v2/meetings/{$encoded}/registrants", [
            'email' => $syntheticEmail,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'auto_approve' => true,
        ], 'katılımcı kaydı');

        $registrantId = $response->json('registrant_id');
        $joinUrl = $response->json('join_url');

        if (! is_string($registrantId) || $registrantId === '' || ! is_string($joinUrl) || $joinUrl === '') {
            throw ZoomException::invalidResponse('katılımcı kaydı');
        }

        return [
            'registrant_id' => $registrantId,
            'join_url' => $joinUrl,
        ];
    }

    /**
     * @param  'approve'|'deny'|'cancel'  $action
     */
    public function updateRegistrantStatus(
        string $meetingId,
        string $registrantId,
        string $syntheticEmail,
        string $action,
        int|float|null $timeout = null,
        bool $retryOnUnauthorized = true,
        ?int $lockWaitSeconds = null,
        ?float $totalBudgetSeconds = null,
    ): void {
        $encoded = $this->encodeSegment($meetingId);
        $this->request(
            method: 'PUT',
            path: "/v2/meetings/{$encoded}/registrants/status",
            payload: [
                'action' => $action,
                'registrants' => [
                    ['id' => $registrantId, 'email' => $syntheticEmail],
                ],
            ],
            operation: 'katılımcı durum güncelleme',
            timeout: $timeout,
            retryOnUnauthorized: $retryOnUnauthorized,
            lockWaitSeconds: $lockWaitSeconds,
            totalBudgetSeconds: $totalBudgetSeconds,
        );
    }

    /**
     * KVKK temizliği (#67): Zoom toplantısındaki katılımcı kaydını siler (toplantı/kayıt yoksa 404 kabul edilir).
     */
    public function deleteRegistrant(string $meetingId, string $registrantId): void
    {
        $encodedMeeting = $this->encodeSegment($meetingId);
        $encodedRegistrant = $this->encodeSegment($registrantId);
        $this->request(
            method: 'DELETE',
            path: "/v2/meetings/{$encodedMeeting}/registrants/{$encodedRegistrant}",
            operation: 'katılımcı kaydı silme',
            accept404: true,
        );
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function request(
        string $method,
        string $path,
        ?array $payload = null,
        string $operation = 'API',
        bool $forceFreshToken = false,
        bool $accept404 = false,
        int|float|null $timeout = null,
        bool $retryOnUnauthorized = true,
        ?int $lockWaitSeconds = null,
        ?float $totalBudgetSeconds = null,
    ): Response {
        $deadline = $totalBudgetSeconds !== null ? microtime(true) + $totalBudgetSeconds : null;

        $token = $this->tokens->token($forceFreshToken, $timeout, $lockWaitSeconds, $deadline);
        $response = $this->send($method, $path, $token, $payload, $operation, $this->resolveTimeout($timeout, $deadline, $operation));

        if ($response->status() === 401 && ! $forceFreshToken) {
            if (! $retryOnUnauthorized) {
                $this->tokens->forget();

                throw ZoomException::apiFailed($operation, 401, transient: true);
            }

            $token = $this->tokens->token(forceRefresh: true, timeout: $timeout, lockWaitSeconds: $lockWaitSeconds, deadline: $deadline);
            $response = $this->send($method, $path, $token, $payload, $operation, $this->resolveTimeout($timeout, $deadline, $operation));
        }

        if ($accept404 && $response->status() === 404) {
            return $response;
        }

        if (! $response->successful()) {
            throw ZoomException::apiFailed($operation, $response->status());
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function send(
        string $method,
        string $path,
        string $token,
        ?array $payload,
        string $operation,
        int|float|null $timeout,
    ): Response {
        $url = $this->config->apiBaseUrl().$path;
        $pending = Http::acceptJson()
            ->asJson()
            ->timeout($timeout ?? $this->config->timeout())
            ->withToken($token);

        try {
            return match ($method) {
                'GET' => $pending->get($url),
                'POST' => $pending->post($url, $payload ?? []),
                'PATCH' => $pending->patch($url, $payload ?? []),
                'PUT' => $pending->put($url, $payload ?? []),
                'DELETE' => $pending->delete($url),
                default => throw ZoomException::apiFailed($operation),
            };
        } catch (ConnectionException) {
            throw ZoomException::connectionFailed($operation);
        }
    }

    private function resolveTimeout(int|float|null $timeout, ?float $deadline, string $operation): int|float|null
    {
        if ($deadline === null) {
            return $timeout;
        }

        $remaining = $deadline - microtime(true);

        if ($remaining < 0.1) {
            throw ZoomException::connectionFailed($operation);
        }

        $cap = $timeout ?? $this->config->timeout();

        return min((float) $cap, $remaining);
    }

    /**
     * Tek bir yol parçasını URL için güvenli biçimde kodlar; yol/host enjeksiyonu mümkün değildir,
     * dış alan adı da OutboundAllowlist (TG-SEC-16) ile sınırlıdır.
     *
     * @psalm-taint-escape ssrf
     */
    private function encodeSegment(string $segment): string
    {
        return rawurlencode($segment);
    }
}
