<?php

declare(strict_types=1);

// Filament'in Türkçe dil dosyasında eksik olan anahtarlar (docs/kararlar.md K-CD-12). Laravel bu dosyayı paketin
// tr dosyasının üzerine birleştirir; burada yalnızca eksikler vardır (ekran okuyucular ham anahtar okumasın diye).
return [
    'builder' => [
        'reordering' => [
            'item' => 'Blok',
            'position' => ':label, :count içinde :position. sırada',
            'moved' => ':label, :count içinde :position. sıraya taşındı',
        ],
        'block_picker' => [
            'no_search_results_message' => 'Aramanızla eşleşen blok yok.',
            'search_prompt' => 'Blok ara',
        ],
    ],
    'checkbox_list' => [
        'required_description' => 'En az bir seçenek seçin.',
    ],
    'file_upload' => [
        'placeholder' => 'Yüklenmiş dosya yok',
    ],
    'key_value' => [
        'actions' => [
            'move_down' => ['label' => 'Aşağı taşı'],
            'move_up' => ['label' => 'Yukarı taşı'],
        ],
        'reordering' => [
            'row' => 'Satır',
            'position' => ':label, :count içinde :position. sırada',
            'moved' => ':label, :count içinde :position. sıraya taşındı',
        ],
    ],
    'repeater' => [
        'reordering' => [
            'item' => 'Öğe',
            'position' => ':label, :count içinde :position. sırada',
            'moved' => ':label, :count içinde :position. sıraya taşındı',
        ],
    ],
    'rich_editor' => [
        'actions' => [
            'close_panel' => ['label' => 'Paneli kapat'],
        ],
        'custom_blocks' => [
            'actions' => [
                'delete' => ['label' => 'Bloğu sil'],
                'edit' => ['label' => 'Bloğu düzenle'],
            ],
            'no_search_results_message' => 'Aramanızla eşleşen blok yok.',
            'search_label' => 'Blok ara',
            'search_prompt' => 'Blok ara',
        ],
    ],
    'select' => [
        'actions' => [
            'clear' => ['label' => 'Seçimi temizle'],
            'remove_option' => ['label' => ':label seçimini kaldır'],
        ],
        'error_message' => 'Seçenekler yüklenemedi. Lütfen yeniden deneyin.',
        'required_description' => 'Bir seçenek seçin.',
        'search_label' => 'Ara',
    ],
    'toggle_buttons' => [
        'required_description' => 'En az bir seçenek seçin.',
    ],
];
