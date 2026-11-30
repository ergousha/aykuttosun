<?php

declare(strict_types=1);

namespace App\Domain\WorkQueue;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Tek bir GitHub Issue kaydının normalleştirilmiş salt okunur temsili.
 */
final readonly class WorkQueueIssue
{
    /**
     * @param  list<WorkQueueLabel>  $labels
     */
    public function __construct(
        public int $number,
        public string $title,
        public WorkQueueIssueState $state,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $closedAt,
        public string $body,
        public string $htmlUrl,
        public string $author,
        public array $labels,
    ) {}

    public function isOpen(): bool
    {
        return $this->state === WorkQueueIssueState::Open;
    }

    public function isClosed(): bool
    {
        return $this->state === WorkQueueIssueState::Closed;
    }

    public function durationSeconds(): ?int
    {
        if (! $this->isClosed() || ! $this->closedAt instanceof CarbonImmutable) {
            return null;
        }

        return max(0, (int) $this->createdAt->diffInSeconds($this->closedAt, false));
    }

    public function formattedDuration(): ?string
    {
        return WorkQueueDuration::format($this->durationSeconds());
    }

    public function hasLabel(string $labelName): bool
    {
        $needle = mb_strtolower(trim($labelName), 'UTF-8');

        if ($needle === '') {
            return false;
        }

        return array_any($this->labels, fn (WorkQueueLabel $label): bool => mb_strtolower($label->name, 'UTF-8') === $needle);
    }

    public function matchesSearch(string $query): bool
    {
        $needle = mb_strtolower(trim($query), 'UTF-8');

        if ($needle === '') {
            return true;
        }

        $numericNeedle = ltrim($needle, '#');

        if ($numericNeedle !== '' && str_contains((string) $this->number, $numericNeedle)) {
            return true;
        }

        if (str_contains(mb_strtolower($this->title, 'UTF-8'), $needle)) {
            return true;
        }

        return array_any($this->labels, fn (WorkQueueLabel $label): bool => str_contains(mb_strtolower($label->translatedName(), 'UTF-8'), $needle)
            || str_contains(mb_strtolower($label->name, 'UTF-8'), $needle));
    }

    /**
     * @return array{
     *     number: int,
     *     title: string,
     *     state: string,
     *     created_at: string,
     *     closed_at: string|null,
     *     body: string,
     *     html_url: string,
     *     author: string,
     *     labels: list<array{name: string, color: string}>
     * }
     */
    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'title' => $this->title,
            'state' => $this->state->value,
            'created_at' => $this->createdAt->toIso8601String(),
            'closed_at' => $this->closedAt?->toIso8601String(),
            'body' => $this->body,
            'html_url' => $this->htmlUrl,
            'author' => $this->author,
            'labels' => array_map(static fn (WorkQueueLabel $label): array => $label->toArray(), $this->labels),
        ];
    }

    /**
     * GitHub REST API `/issues` yanıtındaki tek bir öğeyi dönüştürür; Pull Request kayıtlarını (pull_request
     * anahtarı olanları) ve bozuk kayıtları null dönerek eler.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function fromGitHub(array $payload): ?self
    {
        if (array_key_exists('pull_request', $payload)) {
            return null;
        }

        $number = isset($payload['number']) && is_int($payload['number']) ? $payload['number'] : null;
        $title = isset($payload['title']) && is_string($payload['title']) ? trim($payload['title']) : '';
        $createdAtRaw = isset($payload['created_at']) && is_string($payload['created_at']) ? $payload['created_at'] : null;

        if ($number === null || $number <= 0 || $title === '' || $createdAtRaw === null) {
            return null;
        }

        $createdAt = self::parseTimestamp($createdAtRaw);

        if (! $createdAt instanceof CarbonImmutable) {
            return null;
        }

        $rawState = isset($payload['state']) && is_string($payload['state']) ? strtolower($payload['state']) : 'open';
        $state = $rawState === 'closed' ? WorkQueueIssueState::Closed : WorkQueueIssueState::Open;
        $closedAtRaw = isset($payload['closed_at']) && is_string($payload['closed_at']) ? $payload['closed_at'] : null;
        $closedAt = $closedAtRaw !== null ? self::parseTimestamp($closedAtRaw) : null;
        $body = isset($payload['body']) && is_string($payload['body']) ? trim($payload['body']) : '';
        $htmlUrl = self::safeGitHubUrl(isset($payload['html_url']) && is_string($payload['html_url']) ? $payload['html_url'] : '');

        $author = '—';
        if (isset($payload['user']) && is_array($payload['user']) && isset($payload['user']['login']) && is_string($payload['user']['login'])) {
            $login = trim($payload['user']['login']);
            if ($login !== '') {
                $author = $login;
            }
        }

        $labels = self::parseLabels($payload['labels'] ?? []);

        return new self(
            number: $number,
            title: $title,
            state: $state,
            createdAt: $createdAt,
            closedAt: $closedAt,
            body: $body,
            htmlUrl: $htmlUrl,
            author: $author,
            labels: $labels,
        );
    }

    /**
     * Önbellekte saklanan normalleştirilmiş diziden kaydı geri kurar.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $number = isset($data['number']) && is_int($data['number']) ? $data['number'] : null;
        $title = isset($data['title']) && is_string($data['title']) ? trim($data['title']) : '';
        $createdAtRaw = isset($data['created_at']) && is_string($data['created_at']) ? $data['created_at'] : null;

        if ($number === null || $number <= 0 || $title === '' || $createdAtRaw === null) {
            return null;
        }

        $createdAt = self::parseTimestamp($createdAtRaw);

        if (! $createdAt instanceof CarbonImmutable) {
            return null;
        }

        $rawState = isset($data['state']) && is_string($data['state']) ? $data['state'] : 'open';
        $state = $rawState === WorkQueueIssueState::Closed->value ? WorkQueueIssueState::Closed : WorkQueueIssueState::Open;
        $closedAtRaw = isset($data['closed_at']) && is_string($data['closed_at']) ? $data['closed_at'] : null;
        $closedAt = $closedAtRaw !== null ? self::parseTimestamp($closedAtRaw) : null;
        $body = isset($data['body']) && is_string($data['body']) ? $data['body'] : '';
        $htmlUrl = self::safeGitHubUrl(isset($data['html_url']) && is_string($data['html_url']) ? $data['html_url'] : '');
        $author = isset($data['author']) && is_string($data['author']) && trim($data['author']) !== '' ? trim($data['author']) : '—';
        $labels = self::parseLabels($data['labels'] ?? []);

        return new self(
            number: $number,
            title: $title,
            state: $state,
            createdAt: $createdAt,
            closedAt: $closedAt,
            body: $body,
            htmlUrl: $htmlUrl,
            author: $author,
            labels: $labels,
        );
    }

    /**
     * @return list<WorkQueueLabel>
     */
    private static function parseLabels(mixed $rawLabels): array
    {
        if (! is_array($rawLabels)) {
            return [];
        }

        $labels = [];

        foreach ($rawLabels as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            /** @var array<string, mixed> $raw */
            $label = WorkQueueLabel::fromArray($raw);

            if ($label instanceof WorkQueueLabel) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    private static function parseTimestamp(string $value): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private static function safeGitHubUrl(string $url): string
    {
        $trimmed = trim($url);

        if ($trimmed === '') {
            return '';
        }

        $parts = parse_url($trimmed);

        if (! is_array($parts)) {
            return '';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        return $scheme === 'https' && $host === 'github.com' ? $trimmed : '';
    }
}
