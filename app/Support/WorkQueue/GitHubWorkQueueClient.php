<?php

declare(strict_types=1);

namespace App\Support\WorkQueue;

use App\Domain\WorkQueue\WorkQueueIssue;
use App\Domain\WorkQueue\WorkQueueSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Herkese açık GitHub deposundan (tokensız public REST API) issue listesini çeken ve performans / saatlik 60 istek
 * sınırını koruyan istemci.
 *
 * - Kısa süreli önbellek (varsayılan 5 dk) + uzun süreli bayat (stale) kopya (varsayılan 24 saat).
 * - İlk sayfada ETag / If-None-Match koşullu isteği: 304 Not Modified yanıtları GitHub saatlik kotasından düşmez.
 * - API hatasında veya oran sınırında (403/429) bayat önbellek uyarıyla sunulur; kısa süreli geri çekilme (backoff)
 *   ile art arda başarısız istek yapılması engellenir.
 */
final class GitHubWorkQueueClient
{
    public const string API_BASE_URL = 'https://api.github.com';

    public const int PER_PAGE = 100;

    public const int FAILURE_BACKOFF_SECONDS = 60;

    public function snapshot(bool $forceRefresh = false): WorkQueueSnapshot
    {
        if (! $this->isEnabled()) {
            return WorkQueueSnapshot::disabled();
        }

        $repository = $this->repository();

        if ($repository === null) {
            return WorkQueueSnapshot::unavailable('GitHub depo yapılandırması geçersiz.');
        }

        $stalePayload = $this->readPayload($this->staleKey($repository));

        if (! $forceRefresh) {
            $freshPayload = $this->readPayload($this->freshKey($repository));

            if ($freshPayload !== null) {
                return $this->snapshotFromPayload($freshPayload, stale: false, warning: null);
            }

            $backoffWarning = $this->readBackoffWarning($repository);

            if ($backoffWarning !== null) {
                return $this->fallbackSnapshot($stalePayload, $backoffWarning);
            }
        }

        return $this->fetchFromGitHub($repository, $stalePayload);
    }

    public function refresh(): WorkQueueSnapshot
    {
        $repository = $this->repository();

        if ($this->isEnabled() && $repository !== null) {
            $cooldown = $this->refreshCooldownSeconds();

            if ($cooldown > 0) {
                Cache::put(
                    $this->cooldownKey($repository),
                    CarbonImmutable::now()->addSeconds($cooldown)->getTimestamp(),
                    $cooldown,
                );
            }
        }

        return $this->snapshot(forceRefresh: true);
    }

    public function refreshCooldownRemaining(): int
    {
        $repository = $this->repository();

        if ($repository === null) {
            return 0;
        }

        $until = Cache::get($this->cooldownKey($repository));

        if (! is_int($until)) {
            return 0;
        }

        return max(0, $until - CarbonImmutable::now()->getTimestamp());
    }

    public function repository(): ?string
    {
        $configured = config('services.github.repository');

        if (! is_string($configured)) {
            return null;
        }

        $trimmed = trim($configured);

        return preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $trimmed) === 1 ? $trimmed : null;
    }

    public function cacheTtlSeconds(): int
    {
        $ttl = config('services.github.cache_ttl', 300);

        return is_numeric($ttl) ? max(30, (int) $ttl) : 300;
    }

    public function isEnabled(): bool
    {
        return (bool) config('services.github.enabled', true);
    }

    /**
     * @param  array{issues: list<array<string, mixed>>, fetched_at: string, etag: string|null}|null  $stalePayload
     */
    private function fetchFromGitHub(string $repository, ?array $stalePayload): WorkQueueSnapshot
    {
        $timeout = $this->timeoutSeconds();
        $maxPages = $this->maxPages();
        $etag = $stalePayload['etag'] ?? null;

        try {
            $firstResponse = $this->requestPage($repository, 1, $timeout, $etag);
        } catch (ConnectionException $exception) {
            Log::warning('GitHub iş kuyruğu bağlantısı zaman aşımına uğradı.', [
                'repository' => $repository,
                'error' => $exception->getMessage(),
            ]);

            return $this->handleFailure(
                $repository,
                $stalePayload,
                'GitHub bağlantısı kurulamadı. Önbellekteki son veriler gösteriliyor.',
                'GitHub iş kuyruğu verileri şu an alınamıyor. Lütfen daha sonra tekrar deneyin.',
            );
        }

        if ($firstResponse->status() === 304 && $stalePayload !== null) {
            $refreshed = [
                'issues' => $stalePayload['issues'],
                'fetched_at' => CarbonImmutable::now()->utc()->toIso8601String(),
                'etag' => $firstResponse->header('ETag') !== '' ? $firstResponse->header('ETag') : $etag,
            ];

            $this->storePayload($repository, $refreshed);

            return $this->snapshotFromPayload($refreshed, stale: false, warning: null);
        }

        if (! $firstResponse->successful()) {
            return $this->handleHttpError($repository, $firstResponse, $stalePayload);
        }

        $collected = $this->parseResponseIssues($firstResponse);

        if ($collected === null) {
            return $this->handleFailure(
                $repository,
                $stalePayload,
                'GitHub yanıtı okunamadı. Önbellekteki son veriler gösteriliyor.',
                'GitHub iş kuyruğu yanıtı işlenemedi.',
            );
        }

        $responseEtag = $firstResponse->header('ETag');
        $issues = $collected['issues'];
        $hasNext = $collected['raw_count'] >= self::PER_PAGE && $this->hasNextPage($firstResponse);

        for ($page = 2; $hasNext && $page <= $maxPages; $page++) {
            try {
                $pageResponse = $this->requestPage($repository, $page, $timeout, null);
            } catch (ConnectionException $exception) {
                Log::warning('GitHub iş kuyruğu ek sayfa isteği başarısız oldu.', [
                    'repository' => $repository,
                    'page' => $page,
                    'error' => $exception->getMessage(),
                ]);

                return $this->handleFailure(
                    $repository,
                    $stalePayload,
                    'GitHub bağlantısı kesildi. Önbellekteki son veriler gösteriliyor.',
                    'GitHub iş kuyruğu verileri şu an alınamıyor. Lütfen daha sonra tekrar deneyin.',
                );
            }

            if (! $pageResponse->successful()) {
                return $this->handleHttpError($repository, $pageResponse, $stalePayload);
            }

            $pageParsed = $this->parseResponseIssues($pageResponse);

            if ($pageParsed === null) {
                break;
            }

            $issues = [...$issues, ...$pageParsed['issues']];
            $hasNext = $pageParsed['raw_count'] >= self::PER_PAGE && $this->hasNextPage($pageResponse);
        }

        $issues = $this->deduplicateAndSort($issues);

        $payload = [
            'issues' => array_map(static fn (WorkQueueIssue $issue): array => $issue->toArray(), $issues),
            'fetched_at' => CarbonImmutable::now()->utc()->toIso8601String(),
            'etag' => $responseEtag !== '' ? $responseEtag : null,
        ];

        $this->storePayload($repository, $payload);

        return new WorkQueueSnapshot(
            issues: $issues,
            fetchedAt: CarbonImmutable::parse($payload['fetched_at'])->utc(),
            available: true,
            stale: false,
        );
    }

    private function requestPage(string $repository, int $page, int $timeout, ?string $etag): Response
    {
        $headers = [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'aykuttosun-panel',
        ];

        if ($etag !== null && $etag !== '') {
            $headers['If-None-Match'] = $etag;
        }

        return Http::withHeaders($headers)
            ->connectTimeout(min(3, $timeout))
            ->timeout($timeout)
            ->get(self::API_BASE_URL.'/repos/'.$repository.'/issues', [
                'state' => 'all',
                'per_page' => self::PER_PAGE,
                'sort' => 'created',
                'direction' => 'desc',
                'page' => $page,
            ]);
    }

    /**
     * @return array{issues: list<WorkQueueIssue>, raw_count: int}|null
     */
    private function parseResponseIssues(Response $response): ?array
    {
        $json = $response->json();

        if (! is_array($json) || ! array_is_list($json)) {
            return null;
        }

        $issues = [];

        foreach ($json as $item) {
            if (! is_array($item)) {
                continue;
            }

            /** @var array<string, mixed> $item */
            $issue = WorkQueueIssue::fromGitHub($item);

            if ($issue instanceof WorkQueueIssue) {
                $issues[] = $issue;
            }
        }

        return [
            'issues' => $issues,
            'raw_count' => count($json),
        ];
    }

    /**
     * @param  list<WorkQueueIssue>  $issues
     * @return list<WorkQueueIssue>
     */
    private function deduplicateAndSort(array $issues): array
    {
        $byNumber = [];

        foreach ($issues as $issue) {
            $byNumber[$issue->number] = $issue;
        }

        $unique = array_values($byNumber);

        usort($unique, static function (WorkQueueIssue $a, WorkQueueIssue $b): int {
            $createdCmp = $b->createdAt->getTimestamp() <=> $a->createdAt->getTimestamp();

            return $createdCmp !== 0 ? $createdCmp : ($b->number <=> $a->number);
        });

        return $unique;
    }

    private function hasNextPage(Response $response): bool
    {
        $link = $response->header('Link');

        return $link !== '' && str_contains($link, 'rel="next"');
    }

    /**
     * @param  array{issues: list<array<string, mixed>>, fetched_at: string, etag: string|null}|null  $stalePayload
     */
    private function handleHttpError(string $repository, Response $response, ?array $stalePayload): WorkQueueSnapshot
    {
        $status = $response->status();
        $isRateLimited = $status === 429 || ($status === 403 && $response->header('X-RateLimit-Remaining') === '0');

        Log::warning('GitHub iş kuyruğu isteği başarısız oldu.', [
            'repository' => $repository,
            'status' => $status,
            'rate_limited' => $isRateLimited,
        ]);

        if ($isRateLimited) {
            return $this->handleFailure(
                $repository,
                $stalePayload,
                'GitHub API saatlik istek sınırına ulaşıldı. Önbellekteki son veriler gösteriliyor.',
                'GitHub API saatlik istek sınırına ulaşıldı. Lütfen biraz sonra tekrar deneyin.',
            );
        }

        return $this->handleFailure(
            $repository,
            $stalePayload,
            'GitHub sunucusuna şu an ulaşılamıyor. Önbellekteki son veriler gösteriliyor.',
            'GitHub iş kuyruğu verileri şu an alınamıyor. Lütfen daha sonra tekrar deneyin.',
        );
    }

    /**
     * @param  array{issues: list<array<string, mixed>>, fetched_at: string, etag: string|null}|null  $stalePayload
     */
    private function handleFailure(
        string $repository,
        ?array $stalePayload,
        string $staleWarning,
        string $unavailableWarning,
    ): WorkQueueSnapshot {
        $warning = $stalePayload !== null ? $staleWarning : $unavailableWarning;
        Cache::put($this->backoffKey($repository), $warning, self::FAILURE_BACKOFF_SECONDS);

        return $this->fallbackSnapshot($stalePayload, $warning);
    }

    /**
     * @param  array{issues: list<array<string, mixed>>, fetched_at: string, etag: string|null}|null  $stalePayload
     */
    private function fallbackSnapshot(?array $stalePayload, string $warning): WorkQueueSnapshot
    {
        if ($stalePayload !== null) {
            return $this->snapshotFromPayload($stalePayload, stale: true, warning: $warning);
        }

        return WorkQueueSnapshot::unavailable($warning);
    }

    /**
     * @param  array{issues: list<array<string, mixed>>, fetched_at: string, etag: string|null}  $payload
     */
    private function storePayload(string $repository, array $payload): void
    {
        Cache::forget($this->backoffKey($repository));
        Cache::put($this->freshKey($repository), $payload, $this->cacheTtlSeconds());
        Cache::put($this->staleKey($repository), $payload, $this->staleTtlSeconds());
    }

    /**
     * @return array{issues: list<array<string, mixed>>, fetched_at: string, etag: string|null}|null
     */
    private function readPayload(string $key): ?array
    {
        $raw = Cache::get($key);

        if (! is_array($raw)
            || ! isset($raw['issues'], $raw['fetched_at'])
            || ! is_array($raw['issues'])
            || ! array_is_list($raw['issues'])
            || ! is_string($raw['fetched_at'])) {
            return null;
        }

        $etag = isset($raw['etag']) && is_string($raw['etag']) ? $raw['etag'] : null;

        /** @var list<array<string, mixed>> $issues */
        $issues = $raw['issues'];

        return [
            'issues' => $issues,
            'fetched_at' => $raw['fetched_at'],
            'etag' => $etag,
        ];
    }

    /**
     * @param  array{issues: list<array<string, mixed>>, fetched_at: string, etag: string|null}  $payload
     */
    private function snapshotFromPayload(array $payload, bool $stale, ?string $warning): WorkQueueSnapshot
    {
        $issues = [];

        foreach ($payload['issues'] as $row) {
            $issue = WorkQueueIssue::fromArray($row);

            if ($issue instanceof WorkQueueIssue) {
                $issues[] = $issue;
            }
        }

        return new WorkQueueSnapshot(
            issues: $issues,
            fetchedAt: CarbonImmutable::parse($payload['fetched_at'])->utc(),
            available: true,
            stale: $stale,
            warning: $warning,
        );
    }

    private function readBackoffWarning(string $repository): ?string
    {
        $warning = Cache::get($this->backoffKey($repository));

        return is_string($warning) && $warning !== '' ? $warning : null;
    }

    private function staleTtlSeconds(): int
    {
        $ttl = config('services.github.stale_ttl', 86_400);

        return is_numeric($ttl) ? max($this->cacheTtlSeconds(), (int) $ttl) : 86_400;
    }

    private function timeoutSeconds(): int
    {
        $timeout = config('services.github.timeout', 5);

        return is_numeric($timeout) ? max(2, min(15, (int) $timeout)) : 5;
    }

    private function maxPages(): int
    {
        $pages = config('services.github.max_pages', 5);

        return is_numeric($pages) ? max(1, min(10, (int) $pages)) : 5;
    }

    private function refreshCooldownSeconds(): int
    {
        $cooldown = config('services.github.refresh_cooldown', 30);

        return is_numeric($cooldown) ? max(0, (int) $cooldown) : 30;
    }

    private function freshKey(string $repository): string
    {
        return 'work-queue:fresh:'.hash('sha256', $repository);
    }

    private function staleKey(string $repository): string
    {
        return 'work-queue:stale:'.hash('sha256', $repository);
    }

    private function backoffKey(string $repository): string
    {
        return 'work-queue:backoff:'.hash('sha256', $repository);
    }

    private function cooldownKey(string $repository): string
    {
        return 'work-queue:cooldown:'.hash('sha256', $repository);
    }
}
