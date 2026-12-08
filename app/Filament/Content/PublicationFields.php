<?php

declare(strict_types=1);

namespace App\Filament\Content;

use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PublicationStateMachine;
use DateTimeInterface;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Yayın alanları (TG-APP-02, K-C0-04): durum seçimi yalnızca PublicationStateMachine'in mevcut durumdan izin
 * verdiği hedefleri gösterir; yayın tarihi İstanbul saatiyle gösterilir, UTC yazılır (K-A2-13). Sunucudaki
 * asıl kural HasPublication'dadır; ihlal iletisi alanın altında görünsün diye sayfalar
 * Pages\CreateContentRecord / Pages\EditContentRecord'dan türer (veya Concerns\MapsPublicationErrors).
 *
 * "Yayında" seçiliyken yayın tarihi devre dışıdır (#89): ileri tarihli yayın yalnızca "Zamanlanmış" ile yapılır.
 * "Yayında"ya geçilince formdaki ileri tarih temizlenir (içerik kaydedildiği an yayına girer); boş ya da geçmiş
 * tarih korunur. Devre dışı alan yine kaydedilir ki temizlenen tarih modele yansısın.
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
            ->afterStateUpdated(static function (mixed $state, Get $get, Set $set): void {
                if (self::selected($state) === ContentStatus::Published && self::isFuture($get('published_at'))) {
                    $set('published_at', null);
                }
            })
            ->helperText('Taslak ve Arşiv ziyaretçiye görünmez. Yayında hemen yayınlar; Zamanlanmış, seçilen tarihte kendiliğinden yayına alır.')
            ->extraInputAttributes(['data-test' => 'yayin-durumu']);
    }

    public static function publishedAt(): DateTimePicker
    {
        return DateTimePicker::make('published_at')
            ->label('Yayın tarihi')
            ->seconds(false)
            ->required(static fn (Get $get): bool => self::selected($get('status')) === ContentStatus::Scheduled)
            ->disabled(static fn (Get $get): bool => self::selected($get('status')) === ContentStatus::Published)
            ->dehydrated()
            ->helperText(static fn (Get $get): string => self::selected($get('status')) === ContentStatus::Published
                ? 'Yayında seçiliyken tarih değiştirilemez: boşsa kaydedildiği an yazılır, geçmiş tarih korunur. İleri bir tarihte yayınlamak için Zamanlanmış\'ı seçin.'
                : 'İstanbul saati. Zamanlanmış içerik bu tarihte kendiliğinden yayına girer.')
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

    /**
     * Formdaki yayın tarihi (gösterim saat dilimi, K-A2-13) ileri bir an mı? Okunamayan değer ileri sayılmaz.
     */
    private static function isFuture(mixed $state): bool
    {
        if ($state instanceof DateTimeInterface) {
            return Carbon::instance($state)->isFuture();
        }

        if (! is_string($state) || $state === '') {
            return false;
        }

        try {
            return Carbon::parse($state, FilamentTimezone::get())->isFuture();
        } catch (Throwable) {
            return false;
        }
    }
}
