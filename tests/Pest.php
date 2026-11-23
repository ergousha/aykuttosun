<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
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

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
