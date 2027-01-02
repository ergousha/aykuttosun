<?php

declare(strict_types=1);

namespace App\Domain\Press;

use Filament\Support\Contracts\HasLabel;

/**
 * Basında yayımlanan çalışmaların yayın ortamı (dergi / gazete).
 *
 * Değerler veritabanında (press_publications.medium), panel sekmelerinde (?tab=dergi|gazete) ve
 * ziyaretçi sekme adreslerinde (/basinda, /basinda/dergiler, /basinda/gazeteler) kullanılır.
 */
enum PressMedium: string implements HasLabel
{
    public const string ALL_PATH = '/basinda';

    public const string ALL_ROUTE = 'site.basinda';

    public const string ALL_TITLE = 'Basında Yayımlananlar';

    public const string ALL_SUBTITLE = 'Dergi ve gazetelerde yayımlanan çalışmalar.';

    public const string ALL_DESCRIPTION = 'Aykut Tosun’un dergi ve gazetelerde yayımlanan makale, deneme, şiir ve röportaj çalışmaları.';

    public const string ALL_EMPTY_TEXT = 'Henüz basında yayımlanan çalışma eklenmedi.';

    case Magazine = 'dergi';
    case Newspaper = 'gazete';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Magazine => 'Dergi',
            self::Newspaper => 'Gazete',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::Magazine => 'Dergiler',
            self::Newspaper => 'Gazeteler',
        };
    }

    public function listPath(): string
    {
        return match ($this) {
            self::Magazine => '/basinda/dergiler',
            self::Newspaper => '/basinda/gazeteler',
        };
    }

    public function routeName(): string
    {
        return match ($this) {
            self::Magazine => 'site.basinda.dergiler',
            self::Newspaper => 'site.basinda.gazeteler',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Magazine => 'warning',
            self::Newspaper => 'info',
        };
    }

    public function emptyText(): string
    {
        return match ($this) {
            self::Magazine => 'Henüz dergide yayımlanan çalışma eklenmedi.',
            self::Newspaper => 'Henüz gazetede yayımlanan çalışma eklenmedi.',
        };
    }

    public function descriptionPrefix(): string
    {
        return match ($this) {
            self::Magazine => 'Aykut Tosun’un dergilerde yayımlanan çalışmaları.',
            self::Newspaper => 'Aykut Tosun’un gazetelerde yayımlanan çalışmaları.',
        };
    }
}
