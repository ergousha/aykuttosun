<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacyContactChannels;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use Tests\Support\Legacy\LegacyFixture;

/*
| data.js "iletisim" → iletişim kanalları: eski sitenin iki sütunu ve sayfa altı, aynı sırayla (K-B3-03). Gerçek veride
| telefon test numarasına çevrilir (TG-TST-06).
*/

test('gerçek iletişim verisi on kanala, eski sırayla ve görünen metinle çevrilir', function (): void {
    $channels = LegacyContactChannels::fromLegacy(LegacyFixture::safeDataset()->map('iletisim'));

    expect(array_keys($channels))->toBe([
        'okul.telefon', 'okul.whatsapp', 'okul.e-posta', 'okul.instagram', 'okul.facebook', 'okul.tiktok',
        'aykut.youtube', 'aykut.instagram', 'aykut.facebook', 'aykut.e-posta',
    ])
        ->and($channels['okul.telefon'])->toBe([
            'group' => ContactGroup::School, 'type' => ContactChannelType::Phone, 'label' => 'Telefon',
            'handle' => LegacyFixture::TEST_PHONE, 'url' => 'tel:+905550000001', 'show_in_footer' => false, 'sort_order' => 1,
        ])
        ->and($channels['okul.whatsapp']['handle'])->toBe('Mesaj gönderin')
        ->and($channels['okul.e-posta']['url'])->toBe('mailto:tefekkurdeniziirfanokulu@gmail.com')
        ->and($channels['okul.instagram']['handle'])->toBe('@tefekkurdeniziirfanokulu')
        ->and($channels['okul.instagram']['show_in_footer'])->toBeTrue()
        ->and($channels['okul.facebook']['handle'])->toBe('tefekkurdeniziirfanokulu')
        ->and($channels['okul.tiktok']['handle'])->toBe('@tefekkurdeniziirfanokulu')
        ->and($channels['aykut.youtube'])->toMatchArray(['handle' => '@aykuttosunofficial', 'show_in_footer' => true, 'sort_order' => 1])
        ->and($channels['aykut.instagram']['handle'])->toBe('@aykuttosunofficial')
        ->and($channels['aykut.facebook']['handle'])->toBe('aykuttosunofficial')
        ->and($channels['aykut.e-posta'])->toMatchArray(['handle' => 'aykuttosun85@gmail.com', 'sort_order' => 4]);
})->group('TG-DB-12');

test('eksik kanal atlanır; telHref yoksa numaradan türetilir', function (): void {
    $channels = LegacyContactChannels::fromLegacy(['tel' => '0555 000 00 02', 'okul' => ['facebook' => 'https://www.facebook.com/'], 'aykut' => 'yok']);

    expect(array_keys($channels))->toBe(['okul.telefon', 'okul.facebook'])
        ->and($channels['okul.telefon']['url'])->toBe('tel:05550000002')
        ->and($channels['okul.facebook']['handle'])->toBe('')
        ->and(LegacyContactChannels::fromLegacy([]))->toBe([]);
})->group('TG-DB-12');
