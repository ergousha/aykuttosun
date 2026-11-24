<?php

declare(strict_types=1);

/*
| Livewire ayarları: yalnızca varsayılandan farklı olanlar. Paket yapılandırması üst düzey anahtarlarla
| birleştirildiği için değiştirilen anahtarın tamamı burada yazılıdır.
*/

return [

    // Panelden medya yükleme (B2): geçici yüklemeler özel diskte (storage/app/private/livewire-tmp),
    // dosya başına en fazla 50 MB (TG §11; upload_max_filesize 64M). Asıl tür ve boyut denetimi
    // App\Domain\Media\FileInspector'dadır (TG-SEC-11).
    'temporary_file_upload' => [
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:51200'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'jpg', 'jpeg', 'webp', 'avif', 'mp3', 'm4a',
        ],
        'max_upload_time' => 10,
        'cleanup' => true,
    ],

];
