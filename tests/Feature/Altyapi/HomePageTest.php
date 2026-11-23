<?php

declare(strict_types=1);

test('ana sayfa yanıt verir', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('<html lang="tr">', false)
        ->assertSee('Aykut Tosun');
});

test('yönetim paneli giriş sayfası Türkçe açılır', function (): void {
    $this->get('/panel/login')
        ->assertOk()
        ->assertSee('Giriş yap')
        ->assertSee('E-posta adresi')
        ->assertSee('Aykut Tosun');
});

test('panel girişsiz ziyaretçiyi giriş sayfasına yönlendirir', function (): void {
    $this->get('/panel')->assertRedirect('/panel/login');
});
