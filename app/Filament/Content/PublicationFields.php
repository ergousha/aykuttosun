<?php

declare(strict_types=1);

namespace App\Filament\Content;

use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PublicationStateMachine;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

/**
 * Yayın alanları (TG-APP-02, K-C0-04): durum seçimi yalnızca PublicationStateMachine'in mevcut durumdan izin
 * verdiği hedefleri gösterir; yayın tarihi İstanbul saatiyle gösterilir, UTC yazılır (K-A2-13). Sunucudaki
 * asıl kural HasPublication'dadır; ihlal iletisi alanın altında görünsün diye sayfalar
 * Pages\CreateContentRecord / Pages\EditContentRecord'dan türer (veya Concerns\MapsPublicationErrors).
 *
 *     PublicationFields::section()                          // "Yayın" bölümü
 *     ...PublicationFields::components()                    // yalnızca iki alan
 */
final class PublicationFields
{
    public static function section(): Section
    {
        return Section::make('Yayın')
            ->schema(self::components())
            ->columns(2);
    }

    /**
     * @return array{Select, DateTimePicker}
     */
    public static function components(): array
    {
        return [self::status(), self::publishedAt()];
    }

    public static function status(): Select
    {
        return Select::make('status')
            ->label('Durum')
            ->options(static fn (?Model $record): array => self::statusOptions($record))
            ->default(ContentStatus::Draft->value)
            ->selectablePlaceholder(false)
            ->required()
            ->live()
            ->helperText('Taslak ve Arşiv ziyaretçiye görünmez. Yayında hemen yayınlar; Zamanlanmış, seçilen tarihte kendiliğinden yayına alır.')
            ->extraInputAttributes(['data-test' => 'yayin-durumu']);
    }

    public static function publishedAt(): DateTimePicker
    {
        return DateTimePicker::make('published_at')
            ->label('Yayın tarihi')
            ->seconds(false)
            ->required(static fn (Get $get): bool => self::selected($get('status')) === ContentStatus::Scheduled)
            ->helperText('İstanbul saati. Yayında seçilip boş bırakılırsa kaydedildiği an yazılır; ileri bir tarih verilirse içerik Zamanlanmış olur ve o an yayına girer.')
            ->extraInputAttributes(['data-test' => 'yayin-tarihi']);
    }

    /**
     * Mevcut fiilî durumdan gidilebilen durumlar (fiilî durum dahil); yeni kayıtta Taslak'tan.
     *
     * @return array<string, string>
     */
    public static function statusOptions(?Model $record): array
    {
        $from = self::effectiveStatus($record);
        $options = [];

        foreach (app(PublicationStateMachine::class)->allowedTargets($from) as $status) {
            $options[$status->value] = $status->getLabel();
        }

        return $options;
    }

    /**
     * Panelde gösterilecek fiilî yayın durumu (tarihi gelmiş Zamanlanmış → Yayında); yeni kayıtta Taslak.
     */
    public static function effectiveStatus(?Model $record): ContentStatus
    {
        if ($record instanceof Model && method_exists($record, 'effectiveStatus')) {
            $effective = $record->effectiveStatus();

            if ($effective instanceof ContentStatus) {
                return $effective;
            }
        }

        $current = $record?->getAttribute('status');

        return $current instanceof ContentStatus
            ? $current
            : (ContentStatus::tryFrom(is_string($current) ? $current : '') ?? ContentStatus::Draft);
    }

    private static function selected(mixed $state): ?ContentStatus
    {
        return $state instanceof ContentStatus ? $state : (is_string($state) ? ContentStatus::tryFrom($state) : null);
    }
}
