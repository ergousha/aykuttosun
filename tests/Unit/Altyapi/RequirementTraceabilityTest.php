<?php

declare(strict_types=1);

/*
| Gereksinim izlenebilirliği (TG-TST-01): teknik-gereksinimler.md içindeki her TG-APP-* ve TG-SEC-*
| gereksinimi, gerçek savlar (assertion) içeren en az bir otomatik Pest testi (->group) veya Gherkin
| senaryosu (@TG-...) ile karşılanmalıdır.
*/

test('her TG-APP ve TG-SEC gereksinimi anlamlı bir otomatik testle karşılanır', function (): void {
    $root = dirname(__DIR__, 3);
    $requirementsFile = $root.'/docs/gereksinimler/teknik-gereksinimler.md';
    $requirementsText = file_get_contents($requirementsFile);

    // Kaldırılan gereksinimler (#63 / K-ED-16: WhatsApp Business Cloud API gönderimi ve iletim takibi).
    $retiredIds = ['TG-APP-17', 'TG-APP-18'];

    expect($requirementsText)->toBeString();
    preg_match_all('/\b(TG-(?:APP|SEC)-\d+)\b/', (string) $requirementsText, $idMatches);
    $requiredIds = array_values(array_diff(array_unique($idMatches[1]), $retiredIds));
    sort($requiredIds);

    expect($requiredIds)->not->toBeEmpty();

    /** @var array<string, list<string>> $covered */
    $covered = [];

    foreach (['Unit', 'Feature', 'Arch'] as $suite) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root.'/tests/'.$suite, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $content = (string) file_get_contents($file->getPathname());
            $relative = substr($file->getPathname(), strlen($root) + 1);

            $hasTests = preg_match('/\b(?:test|it|arch)\s*\(/', $content) === 1;
            $hasAssertions = preg_match('/\bexpect\s*\(|->assert|assert(?:True|False|Same|Equals|Count|Contains|NotContains|Empty|NotEmpty)\s*\(/', $content) === 1;
            $hasSkips = preg_match('/->skip\s*\(|markTestSkipped\s*\(|markTestIncomplete\s*\(/', $content) === 1;

            if (! $hasTests || ! $hasAssertions || $hasSkips) {
                continue;
            }

            preg_match_all('/->group\s*\(([^)]+)\)/', $content, $groupCalls);

            foreach ($groupCalls[1] as $argList) {
                preg_match_all('/[\'"](TG-(?:APP|SEC)-\d+)[\'"]/', $argList, $tgMatches);

                foreach ($tgMatches[1] as $id) {
                    $covered[$id][] = $relative;
                }
            }
        }
    }

    $featureIterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root.'/tests/senaryolar', FilesystemIterator::SKIP_DOTS),
    );

    foreach ($featureIterator as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'feature') {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($root) + 1);

        if (str_contains($relative, '/sonuclar/')) {
            continue;
        }

        $content = (string) file_get_contents($file->getPathname());
        $hasScenario = preg_match('/^\s*(?:Senaryo|Senaryo taslağı):/m', $content) === 1
            && preg_match('/^\s*O zaman\s+/m', $content) === 1;
        $hasWip = preg_match('/@(?:wip|karantina)\b/', $content) === 1;

        if (! $hasScenario || $hasWip) {
            continue;
        }

        preg_match_all('/@(TG-(?:APP|SEC)-\d+)\b/', $content, $tagMatches);

        foreach ($tagMatches[1] as $id) {
            $covered[$id][] = $relative;
        }
    }

    $missing = array_values(array_filter(
        $requiredIds,
        static fn (string $id): bool => ($covered[$id] ?? []) === [],
    ));

    expect($missing)->toBe([], 'Karşılanmayan TG-APP/TG-SEC gereksinimleri: '.implode(', ', $missing));
})->group('TG-TST-01');
