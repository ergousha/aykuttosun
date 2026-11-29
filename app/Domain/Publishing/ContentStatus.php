<?php

declare(strict_types=1);

namespace App\Domain\Publishing;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * İçerik yayın durumu (TG-DB-04, TG-APP-02). Geçiş kuralları PublicationStateMachine'dedir.
 */
enum ContentStatus: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Taslak',
            self::Scheduled => 'Zamanlanmış',
            self::Published => 'Yayında',
            self::Archived => 'Arşiv',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Scheduled => 'info',
            self::Published => 'success',
            self::Archived => 'warning',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Draft => 'heroicon-o-pencil-square',
            self::Scheduled => 'heroicon-o-clock',
            self::Published => 'heroicon-o-check-circle',
            self::Archived => 'heroicon-o-archive-box',
        };
    }

    /**
     * Ziyaretçiye görünebilen durumlar; görünürlük ayrıca published_at <= şimdi koşuluna bağlıdır.
     *
     * @return list<self>
     */
    public static function visibleCases(): array
    {
        return [self::Published, self::Scheduled];
    }

    /**
     * @return list<string>
     */
    public static function visibleValues(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::visibleCases());
    }

    /**
     * Filament Select/ToggleButtons seçenekleri: [değer => Türkçe etiket].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
