<?php

declare(strict_types=1);

return [

    /*
    | Görsel işleme sürücüsü (TG-APP-19). Sunucuda Imagick vardır; yoksa GD'ye düşülür.
    | Değerler: "imagick" veya "gd".
    */

    'driver' => env('IMAGE_DRIVER', extension_loaded('imagick') ? 'imagick' : 'gd'),

    /*
    | strip: EXIF ve diğer üst verileri kodlama sırasında temizler (konum vb. sızmasın).
    */

    'options' => [
        'autoOrientation' => true,
        'decodeAnimation' => false,
        'strip' => true,
    ],

];
