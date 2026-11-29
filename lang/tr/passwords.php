<?php

declare(strict_types=1);

// Parola sıfırlama iletileri (TG-SEC-03). "sent" iletisi hesabın varlığını belli etmez; kayıtlı olmayan
// adres ve kısa sürede tekrarlanan istek için de aynı ileti gösterilir (App\Filament\Auth\RequestPasswordReset).
return [
    'reset' => 'Parolanız yenilendi. Diğer tüm oturumlarınız kapatıldı.',
    'sent' => 'Bu adres kayıtlıysa parola sıfırlama bağlantısı e-posta ile gönderildi.',
    'throttled' => 'Lütfen tekrar denemeden önce biraz bekleyin.',
    'token' => 'Parola sıfırlama bağlantısı geçersiz veya süresi dolmuş.',
    'user' => 'Bu adres kayıtlıysa parola sıfırlama bağlantısı e-posta ile gönderildi.',
];
