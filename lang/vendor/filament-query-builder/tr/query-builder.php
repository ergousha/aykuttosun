<?php

declare(strict_types=1);

// Filament'in Türkçe dil dosyasında eksik olan anahtarlar (docs/kararlar.md K-CD-12). Laravel bu dosyayı paketin
// tr dosyasının üzerine birleştirir; burada yalnızca eksikler vardır (ekran okuyucular ham anahtar okumasın diye).
return [
    'form' => [
        'or_groups' => [
            'block' => [
                'picker_group' => 'Mantık',
            ],
        ],
    ],
];
