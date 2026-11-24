<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use SimpleXMLElement;

/**
 * Satır kapsamı eşiği (TG-TST-02): genel en az %80, app/Domain altında en az %90.
 *
 * Birden çok Clover XML dosyasını (ör. CI'da test-unit ve test-component işlerinin çıktıları) satır bazında
 * birleştirir: bir satır herhangi bir dosyada çalıştıysa kapsanmış sayılır. Yalnızca `<kök>/app/` altındaki
 * dosyalar ve çalıştırılabilir satırlar (type="stmt") sayılır. Komut satırı: tests/kapsam.php.
 */
final class CoverageGate
{
    /** @var array<string, array<int, bool>> dosya => satır => kapsandı mı */
    private array $lines = [];

    public function __construct(private readonly string $root) {}

    public function addCloverFile(string $path): void
    {
        if (! is_file($path)) {
            throw new RuntimeException(sprintf('Kapsam dosyası bulunamadı: %s', $path));
        }

        $this->addCloverXml((string) file_get_contents($path));
    }

    public function addCloverXml(string $xml): void
    {
        $document = new SimpleXMLElement($xml);
        $prefix = rtrim($this->root, '/').'/app/';

        foreach ($document->xpath('//file') ?: [] as $file) {
            $name = (string) $file['name'];

            if (! str_starts_with($name, $prefix)) {
                continue;
            }

            $relative = substr($name, strlen(rtrim($this->root, '/')) + 1);

            foreach ($file->line as $line) {
                if ((string) $line['type'] !== 'stmt') {
                    continue;
                }

                $number = (int) $line['num'];
                $covered = (int) $line['count'] > 0;
                $this->lines[$relative][$number] = ($this->lines[$relative][$number] ?? false) || $covered;
            }
        }
    }

    /**
     * @return array{covered: int, total: int, percent: float}
     */
    public function summary(string $pathPrefix = 'app/'): array
    {
        $covered = 0;
        $total = 0;

        foreach ($this->lines as $file => $lines) {
            if (! str_starts_with($file, $pathPrefix)) {
                continue;
            }

            $total += count($lines);
            $covered += count(array_filter($lines));
        }

        return [
            'covered' => $covered,
            'total' => $total,
            'percent' => $total === 0 ? 100.0 : round($covered / $total * 100, 2),
        ];
    }

    /**
     * @param  array<string, float>  $thresholds  yol öneki => en az yüzde
     * @return list<string> eşiğin altında kalan alanlar için hata mesajları
     */
    public function failures(array $thresholds): array
    {
        $failures = [];

        foreach ($thresholds as $prefix => $minimum) {
            $summary = $this->summary($prefix);

            if ($summary['percent'] < $minimum) {
                $failures[] = sprintf('%s kapsamı %%%s, en az %%%s olmalı (%d/%d satır).', $prefix, $summary['percent'], $minimum, $summary['covered'], $summary['total']);
            }
        }

        return $failures;
    }

    /**
     * @return array<string, array{covered: int, total: int}> en az kapsanan dosyalar (en kötü ilk)
     */
    public function weakestFiles(int $limit = 10): array
    {
        $files = [];

        foreach ($this->lines as $file => $lines) {
            $files[$file] = ['covered' => count(array_filter($lines)), 'total' => count($lines)];
        }

        $files = array_filter($files, static fn (array $file): bool => $file['covered'] < $file['total']);
        uasort($files, static fn (array $a, array $b): int => ($a['covered'] / max(1, $a['total'])) <=> ($b['covered'] / max(1, $b['total'])));

        return array_slice($files, 0, $limit, true);
    }
}
