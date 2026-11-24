<?php

declare(strict_types=1);

// Kimlik doğrulama iletileri (Dalga B1). Hata iletileri hesabın var olup olmadığını belli etmez (TG-SEC-02).
return [
    'failed' => 'Bu bilgilerle giriş yapılamadı.',
    'password' => 'Parola hatalı.',
    'throttle' => 'Çok fazla deneme. Lütfen :seconds saniye sonra tekrar deneyin.',
    'lockout' => 'Çok fazla hatalı deneme. :minutes dakika sonra tekrar deneyin.',
];
