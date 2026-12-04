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
        $host = rawurlencode($this->config->hostUserId());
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
        $host = rawurlencode($this->config->hostUserId());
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
        $encoded = rawurlencode($meetingId);
        $this->request('PATCH', "/v2/meetings/{$encoded}", $payload, 'toplantı güncelleme');
    }

    public function deleteMeeting(string $meetingId): void
    {
        $encoded = rawurlencode($meetingId);
        $this->request('DELETE', "/v2/meetings/{$encoded}", operation: 'toplantı silme', accept404: true);
    }

    /**
     * JIT Zoom Registrant kaydı (#66): yalnızca tam ad ve sentetik KVKK e-postası gönderilir.
     *
     * @return array{registrant_id: string, join_url: string}
     */
    public function addRegistrant(string $meetingId, string $firstName, string $lastName, string $syntheticEmail): array
    {
        $encoded = rawurlencode($meetingId);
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
    public function updateRegistrantStatus(string $meetingId, string $registrantId, string $syntheticEmail, string $action, ?int $timeout = null): void
    {
        $encoded = rawurlencode($meetingId);
        $this->request('PUT', "/v2/meetings/{$encoded}/registrants/status", [
            'action' => $action,
            'registrants' => [
                ['id' => $registrantId, 'email' => $syntheticEmail],
            ],
        ], 'katılımcı durum güncelleme', timeout: $timeout);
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
        ?int $timeout = null,
    ): Response {
        $token = $this->tokens->token($forceFreshToken, $timeout);
        $response = $this->send($method, $path, $token, $payload, $operation, $timeout);

        if ($response->status() === 401 && ! $forceFreshToken) {
            $token = $this->tokens->token(forceRefresh: true, timeout: $timeout);
            $response = $this->send($method, $path, $token, $payload, $operation, $timeout);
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
        ?int $timeout,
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
            throw ZoomException::apiFailed($operation);
        }
    }
}
