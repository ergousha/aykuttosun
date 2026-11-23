<?php

declare(strict_types=1);

/*
| Ziyaretçi rotaları modül başına routes/site/<modül>.php dosyalarındadır (docs/uygulama-plani.md §2).
| Bu dosya yalnızca onları alfabetik sırayla yükler. Yönetim paneli (/panel) Filament tarafından kaydedilir.
*/

$files = glob(__DIR__.'/site/*.php');

foreach ($files === false ? [] : $files as $file) {
    require $file;
}
