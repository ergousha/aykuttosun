<?php

declare(strict_types=1);

use App\Domain\Press\PressMedium;
use App\Domain\Press\PressWorkType;

test('PressMedium etiketleri, adresleri, rotaları ve renkleri sözleşmeye uygundur', function (
    PressMedium $medium,
    string $label,
    string $plural,
    string $path,
    string $route,
    string $color,
    string $emptyText,
    string $descriptionPrefix,
): void {
    expect($medium->label())->toBe($label)
        ->and($medium->getLabel())->toBe($label)
        ->and($medium->pluralLabel())->toBe($plural)
        ->and($medium->listPath())->toBe($path)
        ->and($medium->routeName())->toBe($route)
        ->and($medium->badgeColor())->toBe($color)
        ->and($medium->emptyText())->toBe($emptyText)
        ->and($medium->descriptionPrefix())->toBe($descriptionPrefix);
})->with([
    'dergi' => [
        PressMedium::Magazine,
        'Dergi',
        'Dergiler',
        '/basinda/dergiler',
        'site.basinda.dergiler',
        'warning',
        'Henüz dergide yayımlanan çalışma eklenmedi.',
        'Aykut Tosun’un dergilerde yayımlanan çalışmaları.',
    ],
    'gazete' => [
        PressMedium::Newspaper,
        'Gazete',
        'Gazeteler',
        '/basinda/gazeteler',
        'site.basinda.gazeteler',
        'info',
        'Henüz gazetede yayımlanan çalışma eklenmedi.',
        'Aykut Tosun’un gazetelerde yayımlanan çalışmaları.',
    ],
]);

test('PressWorkType etiket ve rozet renkleri tanımlıdır', function (PressWorkType $type, string $label, string $color): void {
    expect($type->label())->toBe($label)
        ->and($type->getLabel())->toBe($label)
        ->and($type->badgeColor())->toBe($color);
})->with([
    [PressWorkType::Article, 'Makale', 'primary'],
    [PressWorkType::Essay, 'Deneme', 'success'],
    [PressWorkType::Poem, 'Şiir', 'warning'],
    [PressWorkType::Interview, 'Röportaj', 'info'],
    [PressWorkType::Other, 'Diğer', 'gray'],
]);
