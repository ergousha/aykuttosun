<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

/**
 * Mükerrer söz denetimi (TG-APP-11, İG §4.4): normalleştirilmiş metinde (SayingText) tam eşleşme ve
 * benzerlik oranı eşiği (varsayılan %90, ayar: SimilarityThreshold). Bulgular en benzerden başlayarak döner.
 *
 *     $detector = new DuplicateDetector(0.9);
 *     $detector->find('İrfân gönül işidir.', [12 => 'irfan gönül işidir', …]);   // [SimilarSaying(12, …)]
 */
final readonly class DuplicateDetector
{
    public function __construct(private float $threshold = SimilarityThreshold::DEFAULT / 100) {}

    /**
     * @param  iterable<int, string>  $existing  kimlik → söz metni (ham; burada normalleştirilir)
     * @return list<SimilarSaying>
     */
    public function find(string $text, iterable $existing, ?int $ignoreId = null): array
    {
        $needle = SayingText::normalize($text);

        if ($needle === '') {
            return [];
        }

        $found = [];

        foreach ($existing as $id => $candidate) {
            if ($id === $ignoreId) {
                continue;
            }

            $normalized = SayingText::normalize($candidate);

            if ($normalized === $needle) {
                $found[] = new SimilarSaying($id, $candidate, 1.0, true);
            } elseif (SimilarityMeter::isSimilar($needle, $normalized, $this->threshold)) {
                $found[] = new SimilarSaying($id, $candidate, SimilarityMeter::ratio($needle, $normalized), false);
            }
        }

        usort($found, static fn (SimilarSaying $a, SimilarSaying $b): int => [$b->ratio, $a->id] <=> [$a->ratio, $b->id]);

        return $found;
    }

    public function threshold(): float
    {
        return $this->threshold;
    }
}
