<?php

declare(strict_types=1);

return [

    /*
    | Parola özeti: Argon2id (TG-SEC-01). Sürücü sabittir; ortam değişkeniyle değiştirilemez.
    | Maliyet parametreleri testlerde phpunit.xml ile düşürülür.
    */

    'driver' => 'argon2id',

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => true,
        'limit' => null,
    ],

    'argon' => [
        'memory' => (int) env('ARGON_MEMORY', 65536),
        'threads' => (int) env('ARGON_THREADS', 1),
        'time' => (int) env('ARGON_TIME', 4),
        'verify' => true,
    ],

    'rehash_on_login' => true,

];
