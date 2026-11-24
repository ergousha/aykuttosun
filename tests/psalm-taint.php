<?php

declare(strict_types=1);

/*
| Psalm SARIF çıktısından yalnızca taint (Tainted*) bulgularını süzer (bin/sast psalm, security.yml "sast").
| Tür denetimi PHPStan'dadır; Psalm'ın diğer bulguları bu kapıyı etkilemez.
| Kullanım: php tests/psalm-taint.php <psalm-tümü.sarif> <çıktı.sarif>
| Taint bulgusu varsa listeler ve 1 ile çıkar.
*/

[$script, $input, $output] = $argv + [null, null, null];

if (! is_string($input) || ! is_string($output) || ! is_file($input)) {
    fwrite(STDERR, "Kullanım: php tests/psalm-taint.php <psalm-tümü.sarif> <çıktı.sarif>\n");
    exit(64);
}

/** @var array{runs: list<array{results?: list<array<string, mixed>>, tool?: array{driver?: array{rules?: list<array<string, mixed>>}}}>} $sarif */
$sarif = json_decode((string) file_get_contents($input), true, flags: JSON_THROW_ON_ERROR);
$isTaint = static fn (string $rule): bool => str_starts_with($rule, 'Tainted');
$findings = [];

foreach ($sarif['runs'] as $index => $run) {
    $results = array_values(array_filter($run['results'] ?? [], static fn (array $result): bool => is_string($result['ruleId'] ?? null) && $isTaint($result['ruleId'])));
    $sarif['runs'][$index]['results'] = $results;

    if (isset($run['tool']['driver']['rules'])) {
        $sarif['runs'][$index]['tool']['driver']['rules'] = array_values(array_filter(
            $run['tool']['driver']['rules'],
            static fn (array $rule): bool => is_string($rule['id'] ?? null) && $isTaint($rule['id']),
        ));
    }

    foreach ($results as $result) {
        $location = $result['locations'][0]['physicalLocation'] ?? [];
        $findings[] = sprintf(
            '%s %s:%s %s',
            $result['ruleId'],
            $location['artifactLocation']['uri'] ?? '?',
            $location['region']['startLine'] ?? '?',
            $result['message']['text'] ?? '',
        );
    }
}

file_put_contents($output, json_encode($sarif, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

if ($findings !== []) {
    echo "Psalm taint bulguları:\n  ".implode("\n  ", $findings)."\n";
    exit(1);
}

echo "Psalm taint analizi: bulgu yok.\n";
