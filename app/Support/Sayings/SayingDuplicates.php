<?php

declare(strict_types=1);

namespace App\Support\Sayings;

use App\Domain\Sayings\DuplicateDetector;
use App\Domain\Sayings\ImportLine;
use App\Domain\Sayings\SayingImport;
use App\Domain\Sayings\SimilarityThreshold;
use App\Domain\Sayings\SimilarSaying;
use App\Domain\Settings\Settings;
use App\Models\Saying;
use Illuminate\Container\Attributes\Scoped;

/**
 * Mükerrer söz denetiminin uygulama girişi (TG-APP-11): eşik ayarlardan (sozler.benzerlik_esigi, varsayılan
 * %90), havuz çöp kutusunda olmayan bütün sözlerdir (taslaklar dahil: aynı sözün taslağı da uyarı verir).
 * İstek kapsamlıdır (Scoped): panel formu aynı istekte uyarıyı birkaç kez sorar, havuz bir kez okunur.
 */
#[Scoped]
final class SayingDuplicates
{
    /** @var array<int, string>|null */
    private ?array $pool = null;

    /** @var array<string, list<SimilarSaying>> */
    private array $found = [];

    /** @var array<string, list<ImportLine>> */
    private array $previews = [];

    public function __construct(private readonly Settings $settings) {}

    public function thresholdPercent(): int
    {
        return SimilarityThreshold::percent($this->settings->get(SimilarityThreshold::KEY));
    }

    public function detector(): DuplicateDetector
    {
        return new DuplicateDetector($this->thresholdPercent() / 100);
    }

    /**
     * @return list<SimilarSaying>
     */
    public function find(string $text, ?int $ignoreId = null): array
    {
        return $this->found[$this->thresholdPercent().':'.($ignoreId ?? 0).':'.$text] ??= $this->detector()->find($text, $this->pool(), $ignoreId);
    }

    /**
     * Toplu içe aktarma önizlemesi (SayingImport): satırlar havuza ve birbirine karşı işaretlenir.
     *
     * @param  list<array{line: int, text: string, source?: string}>  $lines
     * @return list<ImportLine>
     */
    public function preview(array $lines): array
    {
        $key = $this->thresholdPercent().':'.hash('xxh64', serialize($lines));

        return $this->previews[$key] ??= SayingImport::preview($lines, $this->pool(), $this->detector());
    }

    /**
     * @return array<int, string> kimlik → metin
     */
    public function pool(): array
    {
        return $this->pool ??= Saying::query()->orderBy('id')->pluck('text', 'id')->all();
    }

    /**
     * Söz kaydedilince/silinince (Saying model olayları) havuz yeniden okunur.
     */
    public function forget(): void
    {
        $this->pool = null;
        $this->found = [];
        $this->previews = [];
    }
}
