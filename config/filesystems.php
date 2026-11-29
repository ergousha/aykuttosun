<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Özel dosyalar adresle sunulmaz (storage/{path} rotası kaydedilmez); medya public/media'dadır.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Yüklenen medya: Apache tarafından doğrudan statik sunulur (HTTP Range yerleşik, TG-APP-21).
        // storage:link kullanılmaz (TG-ARC-01). public/media Git'te izlenmez (TG-CI-09); dizin ve
        // PHP'yi kapatan .htaccess (TG-ENV-08) `php artisan app:prepare-directories` ile oluşturulur.
        'media' => [
            'driver' => 'local',
            'root' => public_path('media'),
            'url' => '/media',
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    // storage:link kullanılmaz (sunucuda symlink kapalı, TG-ARC-01).
    'links' => [],

];
