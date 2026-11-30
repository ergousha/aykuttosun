<?php

declare(strict_types=1);

// Filament'in Türkçe dil dosyasında eksik olan anahtarlar (docs/kararlar.md K-CD-12). Laravel bu dosyayı paketin
// tr dosyasının üzerine birleştirir; burada yalnızca eksikler vardır.
return [
    'notifications' => [
        'rejected' => [
            'title' => 'E-posta adresi değiştirilemedi',
            'body' => 'E-posta değişikliği tamamlanamadı. Lütfen e-posta adresinizi yeniden değiştirmeyi deneyin.',
        ],
    ],
];
