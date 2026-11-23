<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Testler derlenmiş ön yüz dosyalarına (public/build) veya çalışan Vite sunucusuna bağlı olmasın.
        $this->withoutVite();
    }
}
