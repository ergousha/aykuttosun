<?php

declare(strict_types=1);

// Filament'in Türkçe dil dosyasında eksik olan anahtarlar (docs/kararlar.md K-CD-12). Laravel bu dosyayı paketin
// tr dosyasının üzerine birleştirir; burada yalnızca eksikler vardır (ekran okuyucular ham anahtar okumasın diye).
return [
    'column_manager' => [
        'position' => ':count içinde :position. sırada.',
        'position_in_group' => ':group grubunda, :count içinde :position. sırada.',
        'reordered' => ':column, :count içinde :position. sıraya taşındı.',
        'reordered_deferred' => ':column, :count içinde :position. sıraya taşındı. Değişikliği kaydetmek için sütunları uygulayın.',
        'reordered_in_group' => ':column, :group grubunda :count içinde :position. sıraya taşındı.',
        'reordered_in_group_deferred' => ':column, :group grubunda :count içinde :position. sıraya taşındı. Değişikliği kaydetmek için sütunları uygulayın.',
        'actions' => [
            'move_up' => ['label' => ':column sütununu yukarı taşı'],
            'move_down' => ['label' => ':column sütununu aşağı taşı'],
        ],
    ],
    'columns' => [
        'editable' => [
            'saving' => 'Değişiklik kaydediliyor...',
            'saved' => 'Değişiklik kaydedildi.',
            'failure' => 'Kayıt doğrulanamadı. Yeniden denemeden önce sayfayı yenileyin.',
            'unavailable' => 'Bu öğe artık düzenlenemez.',
        ],
    ],
    'actions' => [
        'move_record_up' => ['label' => ':label yukarı taşı'],
        'move_record_down' => ['label' => ':label aşağı taşı'],
    ],
    'reordering' => [
        'position' => ':label, :count içinde :position. sırada.',
        'moved' => ':label, :count içinde :position. sıraya taşındı.',
    ],
];
