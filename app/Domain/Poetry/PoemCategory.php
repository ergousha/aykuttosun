<?php

declare(strict_types=1);

namespace App\Domain\Poetry;

use Filament\Support\Contracts\HasLabel;

/**
 * Şiirler modülü alt bölümleri: ana "Şiirler" sekmesi ve "Nutuklar ve Hikmetler Divânı" altındaki
 * "Nutuklar" ile "Hikmetler" alt başlıkları. Değerler veritabanında poems.category kolonunda saklanır.
 */
enum PoemCategory: string implements HasLabel
{
    public const string DIVAN_TITLE = 'Nutuklar ve Hikmetler Divânı';

    public const string DIVAN_PATH = '/siirler/divan';

    public const string DIVAN_ROUTE = 'site.siirler.divan';

    case Siir = 'siir';
    case Nutuk = 'nutuk';
    case Hikmet = 'hikmet';

    /**
     * @return list<self>
     */
    public static function divanCases(): array
    {
        return [self::Nutuk, self::Hikmet];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Siir => 'Şiirler',
            self::Nutuk => 'Nutuklar ('.self::DIVAN_TITLE.')',
            self::Hikmet => 'Hikmetler ('.self::DIVAN_TITLE.')',
        };
    }

    public function singularLabel(): string
    {
        return match ($this) {
            self::Siir => 'Şiir',
            self::Nutuk => 'Nutuk',
            self::Hikmet => 'Hikmet',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::Siir => 'Şiirler',
            self::Nutuk => 'Nutuklar',
            self::Hikmet => 'Hikmetler',
        };
    }

    public function isDivan(): bool
    {
        return $this === self::Nutuk || $this === self::Hikmet;
    }

    public function listPath(): string
    {
        return match ($this) {
            self::Siir => '/siirler',
            self::Nutuk => '/siirler/nutuklar',
            self::Hikmet => '/siirler/hikmetler',
        };
    }

    public function routeName(): string
    {
        return match ($this) {
            self::Siir => 'site.siirler',
            self::Nutuk => 'site.siirler.nutuklar',
            self::Hikmet => 'site.siirler.hikmetler',
        };
    }

    public function emptyText(): string
    {
        return match ($this) {
            self::Siir => 'Henüz yayımlanmış şiir yok.',
            self::Nutuk => 'Henüz yayımlanmış nutuk yok.',
            self::Hikmet => 'Henüz yayımlanmış hikmet yok.',
        };
    }

    public function descriptionPrefix(): string
    {
        return match ($this) {
            self::Siir => 'Aykut Tosun’un aşk, hâl ve hakikat üzerine tasavvufî şiirleri.',
            self::Nutuk => 'Aykut Tosun’un Nutuklar ve Hikmetler Divânı’ndan tasavvufî nutukları.',
            self::Hikmet => 'Aykut Tosun’un Nutuklar ve Hikmetler Divânı’ndan manzum hikmetleri.',
        };
    }

    /**
     * Okuma sayfası (/siir/{slug}) ekmek kırıntısı öğeleri (son öğe hariç).
     *
     * @return list<array{0: string, 1: string}>
     */
    public function readerBreadcrumbs(): array
    {
        return match ($this) {
            self::Siir => [['Şiirler', '/siirler']],
            self::Nutuk => [['Şiirler', '/siirler'], [self::DIVAN_TITLE, self::DIVAN_PATH], ['Nutuklar', '/siirler/nutuklar']],
            self::Hikmet => [['Şiirler', '/siirler'], [self::DIVAN_TITLE, self::DIVAN_PATH], ['Hikmetler', '/siirler/hikmetler']],
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Siir => 'primary',
            self::Nutuk => 'warning',
            self::Hikmet => 'info',
        };
    }
}
