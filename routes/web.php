<?php

declare(strict_types=1);

/*
| Ziyaretçi rotaları modül başına routes/site/<modül>.php dosyalarındadır (docs/uygulama-plani.md §2).
| Bu dosya yalnızca onları alfabetik sırayla yükler ve ara katman grubu UYGULAMAZ. Her dosya rotalarını
| açıkça bir gruba koyar:
|
|   Route::middleware('site')->group(...)  önbelleklenebilir ziyaretçi sayfaları (oturum/çerez/CSRF yok)
|   Route::middleware('web')->group(...)   form gönderen veya oturum gerektiren uç noktalar (CSRF zorunlu)
|
| tests/Feature/Altyapi/RouteGroupsTest.php grubu olmayan rotayı yakalar. Yönetim paneli (/panel) Filament
| tarafından kaydedilir.
*/

$files = glob(__DIR__.'/site/*.php');

foreach ($files === false ? [] : $files as $file) {
    require $file;
}
