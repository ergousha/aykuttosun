<?php

declare(strict_types=1);

use Tests\TestCase;

/*
| Test seviyeleri (TG §9):
|   tests/Unit     Tek sınıf/fonksiyon; veritabanı ve ağ yok. Laravel uygulaması başlatılmaz.
|   tests/Feature  Komponent (sunucu): HTTP, yetki, veritabanı (gerçek MariaDB), kuyruk.
|   tests/Arch     Mimari kurallar (TG-TST-08).
|
| Gereksinim izlenebilirliği (TG-TST-01): testlere ->group('TG-XXX-NN') eklenir.
| Testler `bin/test` ile, worktree'ye özel test_<dizin> veritabanında koşar.
*/

// TestCase, RefreshDatabase'i ve yalnızca teste özel tabloları (tests/Support/Database/Migrations) içerir.
pest()->extend(TestCase::class)
    ->in('Feature');
