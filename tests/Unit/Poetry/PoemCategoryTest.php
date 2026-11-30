<?php

declare(strict_types=1);

use App\Domain\Poetry\PoemCategory;

test('PoemCategory etiket, adres, rota, boş metin, açıklama, ekmek kırıntısı ve rozet renklerini verir', function (): void {
    expect(PoemCategory::divanCases())->toBe([PoemCategory::Nutuk, PoemCategory::Hikmet])
        ->and(PoemCategory::Siir->isDivan())->toBeFalse()
        ->and(PoemCategory::Nutuk->isDivan())->toBeTrue()
        ->and(PoemCategory::Hikmet->isDivan())->toBeTrue();

    expect(PoemCategory::Siir->getLabel())->toBe('Şiirler')
        ->and(PoemCategory::Nutuk->getLabel())->toBe('Nutuklar (Nutuklar ve Hikmetler Divânı)')
        ->and(PoemCategory::Hikmet->getLabel())->toBe('Hikmetler (Nutuklar ve Hikmetler Divânı)');

    expect(PoemCategory::Siir->singularLabel())->toBe('Şiir')
        ->and(PoemCategory::Nutuk->singularLabel())->toBe('Nutuk')
        ->and(PoemCategory::Hikmet->singularLabel())->toBe('Hikmet');

    expect(PoemCategory::Siir->pluralLabel())->toBe('Şiirler')
        ->and(PoemCategory::Nutuk->pluralLabel())->toBe('Nutuklar')
        ->and(PoemCategory::Hikmet->pluralLabel())->toBe('Hikmetler');

    expect(PoemCategory::Siir->listPath())->toBe('/siirler')
        ->and(PoemCategory::Nutuk->listPath())->toBe('/siirler/nutuklar')
        ->and(PoemCategory::Hikmet->listPath())->toBe('/siirler/hikmetler');

    expect(PoemCategory::Siir->routeName())->toBe('site.siirler')
        ->and(PoemCategory::Nutuk->routeName())->toBe('site.siirler.nutuklar')
        ->and(PoemCategory::Hikmet->routeName())->toBe('site.siirler.hikmetler');

    expect(PoemCategory::Siir->emptyText())->toBe('Henüz yayımlanmış şiir yok.')
        ->and(PoemCategory::Nutuk->emptyText())->toBe('Henüz yayımlanmış nutuk yok.')
        ->and(PoemCategory::Hikmet->emptyText())->toBe('Henüz yayımlanmış hikmet yok.');

    expect(PoemCategory::Siir->descriptionPrefix())->toContain('tasavvufî şiirleri')
        ->and(PoemCategory::Nutuk->descriptionPrefix())->toContain('tasavvufî nutukları')
        ->and(PoemCategory::Hikmet->descriptionPrefix())->toContain('manzum hikmetleri');

    expect(PoemCategory::Siir->readerBreadcrumbs())->toBe([['Şiirler', '/siirler']])
        ->and(PoemCategory::Nutuk->readerBreadcrumbs())->toBe([
            ['Şiirler', '/siirler'],
            ['Nutuklar ve Hikmetler Divânı', '/siirler/divan'],
            ['Nutuklar', '/siirler/nutuklar'],
        ])
        ->and(PoemCategory::Hikmet->readerBreadcrumbs())->toBe([
            ['Şiirler', '/siirler'],
            ['Nutuklar ve Hikmetler Divânı', '/siirler/divan'],
            ['Hikmetler', '/siirler/hikmetler'],
        ]);

    expect(PoemCategory::Siir->badgeColor())->toBe('primary')
        ->and(PoemCategory::Nutuk->badgeColor())->toBe('warning')
        ->and(PoemCategory::Hikmet->badgeColor())->toBe('info');
})->group('TG-APP-10');
