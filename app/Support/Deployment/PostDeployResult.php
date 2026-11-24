<?php

declare(strict_types=1);

namespace App\Support\Deployment;

final readonly class PostDeployResult
{
    public const string APPLIED = 'applied';

    public const string SKIPPED = 'skipped';

    public const string FAILED = 'failed';

    /**
     * @param  self::APPLIED|self::SKIPPED|self::FAILED  $status
     */
    private function __construct(
        public string $status,
        public ?string $release,
        public string $message,
    ) {}

    public static function applied(string $release, string $message): self
    {
        return new self(self::APPLIED, $release, $message);
    }

    public static function skipped(?string $release, string $message): self
    {
        return new self(self::SKIPPED, $release, $message);
    }

    public static function failed(string $release, string $message): self
    {
        return new self(self::FAILED, $release, $message);
    }

    public function isFailure(): bool
    {
        return $this->status === self::FAILED;
    }
}
