<?php

declare(strict_types=1);

use App\Domain\Site\ContactChannelType;
use App\Domain\Site\MenuLocation;
use App\Domain\Site\SiteIcon;
use App\Support\Site\LinkUrl;
use App\Support\Site\PageMeta;
use App\Support\Site\StructuredData;

test('bağlantı adresi izin listesi', function (string $url, bool $safe): void {
    expect(LinkUrl::isSafe($url))->toBe($safe);
})->with([
    ['/makaleler', true],
    ['/', true],
    ['https://www.youtube.com/@x', true],
    ['http://ornek.test', true],
    ['mailto:a@example.com', true],
    ['tel:+905550000001', true],
    ['javascript:alert(1)', false],
    ['JaVaScRiPt:alert(1)', false],
    ['data:text/html,x', false],
    ['//kotu.example', false],
    ['/\\kotu.example', false],
    ['vbscript:x', false],
    ['/a b', false],
    ["/a\nb", false],
    ['', false],
    ['ftp://x', false],
])->group('TG-SEC-08');

test('yol karşılaştırma biçimi', function (): void {
    expect(LinkUrl::normalizePath('/makaleler/'))->toBe('/makaleler')
        ->and(LinkUrl::normalizePath('/makaleler?x=1#y'))->toBe('/makaleler')
        ->and(LinkUrl::normalizePath('/'))->toBe('/')
        ->and(LinkUrl::isInternal('/x'))->toBeTrue()
        ->and(LinkUrl::isInternal('//x'))->toBeFalse();
});

test('telefon, WhatsApp ve e-posta bağlantıları kısa metinden türetilir', function (): void {
    expect(ContactChannelType::Phone->hrefFromHandle('0555 000 00 01'))->toBe('tel:+905550000001')
        ->and(ContactChannelType::Phone->hrefFromHandle('+90 555 000 00 02'))->toBe('tel:+905550000002')
        ->and(ContactChannelType::WhatsApp->hrefFromHandle('0555 000 00 03'))->toBe('https://wa.me/905550000003')
        ->and(ContactChannelType::Email->hrefFromHandle('a@example.com'))->toBe('mailto:a@example.com')
        ->and(ContactChannelType::Instagram->hrefFromHandle('@x'))->toBeNull()
        ->and(ContactChannelType::Phone->hrefFromHandle('  '))->toBeNull();
})->group('TG-APP-20');

test('her kanal türünün simgesi ve renk sınıfı vardır; simgeler sabit SVG işaretlemesidir', function (): void {
    foreach (ContactChannelType::cases() as $type) {
        expect($type->cssClass())->toMatch('/^[a-z]+$/')
            ->and($type->getLabel())->not->toBe('');
    }

    foreach (SiteIcon::cases() as $icon) {
        expect($icon->svg())->toStartWith('<svg viewBox="0 0 24 24" aria-hidden="true"')
            ->and($icon->svg())->not->toContain('<script')
            ->and($icon->svg())->not->toContain('style=');
    }
});

test('menü konumları: yan menü alt öğe alır, alt çubuk en fazla 4 öğe', function (): void {
    expect(MenuLocation::Drawer->supportsChildren())->toBeTrue()
        ->and(MenuLocation::Header->supportsChildren())->toBeFalse()
        ->and(MenuLocation::Tabbar->maxItems())->toBe(4)
        ->and(MenuLocation::Footer->maxItems())->toBeNull();
})->group('TG-APP-20');

test('sayfa başlığı ve açıklaması', function (): void {
    expect(new PageMeta(title: 'Makaleler')->fullTitle('Aykut Tosun'))->toBe('Makaleler | Aykut Tosun')
        ->and(new PageMeta(title: 'Tam Başlık', titleIsFull: true)->fullTitle('Aykut Tosun'))->toBe('Tam Başlık')
        ->and(new PageMeta()->fullTitle('Aykut Tosun'))->toBe('Aykut Tosun')
        ->and(new PageMeta(description: "  satır\n\nsonu  ")->descriptionOr('x'))->toBe('satır sonu')
        ->and(new PageMeta()->descriptionOr('varsayılan'))->toBe('varsayılan')
        ->and(mb_strlen(new PageMeta(description: str_repeat('a', 400))->descriptionOr('')))->toBe(300)
        ->and(new PageMeta(noindex: true)->robots())->toBe('noindex,follow');
});

test('JSON-LD betikten çıkamaz', function (): void {
    $json = StructuredData::encode([['@type' => 'Article', 'headline' => '</script><script>alert(1)</script> & “x”']]);

    expect($json)->not->toContain('</script>')
        ->and($json)->toContain(chr(92).'u003C/script'.chr(92).'u003E')
        ->and($json)->not->toContain(' & ')
        ->and($json)->toContain('“x”')
        ->and(json_decode($json, true)['@graph'][0]['headline'])->toBe('</script><script>alert(1)</script> & “x”');
})->group('TG-SEC-08');
