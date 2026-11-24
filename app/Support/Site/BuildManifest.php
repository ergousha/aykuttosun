<?php

declare(strict_types=1);

namespace App\Support\Site;

use JsonException;

/**
 * Vite derleme manifest'inin (public/build/manifest.json) okuyucusu. Manifest yoksa (geliştirme sunucusu,
 * testler) boş döner; çağıran taraf hata almaz.
 */
final class BuildManifest
{
    /** @var array<string, mixed>|null */
    private ?array $chunks = null;

    public function __construct(private readonly string $path) {}

    public static function default(): self
    {
        return new self(public_path('build/manifest.json'));
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    public function contents(): string
    {
        return $this->exists() ? (string) file_get_contents($this->path) : '';
    }

    /**
     * Kaynak dosyanın derlenmiş adresi (/build/assets/…), yoksa null.
     */
    public function url(string $source): ?string
    {
        $chunk = $this->chunks()[$source] ?? null;

        return is_array($chunk) && is_string($chunk['file'] ?? null) ? '/build/'.$chunk['file'] : null;
    }

    /**
     * Girdilerin derlenmiş JS ve CSS dosyaları.
     *
     * @param  list<string>  $entries
     * @return list<string>
     */
    public function entryFiles(array $entries): array
    {
        $files = [];

        foreach ($entries as $entry) {
            $chunk = $this->chunks()[$entry] ?? null;

            if (! is_array($chunk)) {
                continue;
            }

            if (is_string($chunk['file'] ?? null)) {
                $files[] = '/build/'.$chunk['file'];
            }

            foreach (is_array($chunk['css'] ?? null) ? $chunk['css'] : [] as $css) {
                if (is_string($css)) {
                    $files[] = '/build/'.$css;
                }
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * @return array<string, mixed>
     */
    private function chunks(): array
    {
        if ($this->chunks !== null) {
            return $this->chunks;
        }

        try {
            $decoded = json_decode($this->contents() ?: '{}', true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $decoded = [];
        }

        /** @var array<string, mixed> $chunks */
        $chunks = is_array($decoded) ? $decoded : [];

        return $this->chunks = $chunks;
    }
}
