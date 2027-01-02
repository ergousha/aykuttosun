<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Models\Article;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Essay;
use App\Models\Event;
use App\Models\Hadith;
use App\Models\Page;
use App\Models\Poem;
use App\Models\PressPublication;
use App\Models\Saying;
use App\Models\TalkSeries;
use App\Models\Verse;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * İçerik türleri (docs/kararlar.md K-C0-01). Değer aynı anda:
 *   - çok biçimli ilişkilerin takma adıdır (Relation::morphMap: revisions, audit_logs, mediables),
 *   - önizleme adresinin türüdür (/onizleme/<tür>/{id}, PreviewUrl, PreviewAction::previewType()),
 *   - sesli dinleme ve okunma sayacının türüdür (/i/dinle/<tür>/{id}, content_stats_daily.content_type; K-D3-02).
 *
 * Değerler ve model sınıf adları sabittir; yeniden adlandırma veri migration'ı gerektirir.
 */
enum ContentType: string implements HasLabel
{
    case Ayet = 'ayet';
    case Hadis = 'hadis';
    case Soz = 'soz';
    case Makale = 'makale';
    case Deneme = 'deneme';
    case Siir = 'siir';
    case Basinda = 'basinda';
    case KulliyatSerisi = 'kulliyat-serisi';
    case Eser = 'eser';
    case Sohbet = 'sohbet';
    case Sayfa = 'sayfa';
    case Etkinlik = 'etkinlik';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Ayet => 'Âyet',
            self::Hadis => 'Hadis',
            self::Soz => 'Söz',
            self::Makale => 'Makale',
            self::Deneme => 'Deneme',
            self::Siir => 'Şiir',
            self::Basinda => 'Basında Yayımlanan',
            self::KulliyatSerisi => 'Külliyat serisi',
            self::Eser => 'Eser',
            self::Sohbet => 'Sohbet serisi',
            self::Sayfa => 'Sayfa',
            self::Etkinlik => 'Etkinlik',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::Ayet => 'Âyetler',
            self::Hadis => 'Hadisler',
            self::Soz => 'Sözler',
            self::Makale => 'Makaleler',
            self::Deneme => 'Denemeler',
            self::Siir => 'Şiirler',
            self::Basinda => 'Basında Yayımlananlar',
            self::KulliyatSerisi => 'Külliyat serileri',
            self::Eser => 'Eserler',
            self::Sohbet => 'Sohbet serileri',
            self::Sayfa => 'Sayfalar',
            self::Etkinlik => 'Etkinlikler',
        };
    }

    /**
     * Modelin tam sınıf adı. Sınıflar Dalga C modüllerinde yazılır; yazılana kadar class_exists() false döner.
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Ayet => Verse::class,
            self::Hadis => Hadith::class,
            self::Soz => Saying::class,
            self::Makale => Article::class,
            self::Deneme => Essay::class,
            self::Siir => Poem::class,
            self::Basinda => PressPublication::class,
            self::KulliyatSerisi => BookSeries::class,
            self::Eser => Book::class,
            self::Sohbet => TalkSeries::class,
            self::Sayfa => Page::class,
            self::Etkinlik => Event::class,
        };
    }

    /**
     * "Sesli Dinle" oynatıcısı ve dinleme sayacı bu türlerde vardır (İG §7, TG-APP-21).
     */
    public function listenable(): bool
    {
        return match ($this) {
            self::Makale, self::Deneme, self::Siir, self::Soz, self::Eser, self::Sayfa => true,
            default => false,
        };
    }

    /**
     * @return list<self>
     */
    public static function listenableCases(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $type): bool => $type->listenable()));
    }

    /**
     * Rota kısıtı: dinlenebilir türlerin değerleri ("makale|deneme|…").
     */
    public static function listenablePattern(): string
    {
        return implode('|', array_map(static fn (self $type): string => $type->value, self::listenableCases()));
    }

    /**
     * Relation::morphMap() için [takma ad => model sınıfı].
     *
     * @return array<string, string>
     */
    public static function morphMap(): array
    {
        $map = [];

        foreach (self::cases() as $type) {
            $map[$type->value] = $type->modelClass();
        }

        return $map;
    }

    public static function fromModelClass(string $class): ?self
    {
        $class = ltrim($class, '\\');

        foreach (self::cases() as $type) {
            if ($type->modelClass() === $class) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Kaydın türü; içerik modeli değilse null. Morph takma adına ve sınıf adına bakar.
     */
    public static function tryFromModel(Model $model): ?self
    {
        return self::tryFrom($model->getMorphClass()) ?? self::fromModelClass($model::class);
    }

    /**
     * Morph değerinden (takma ad veya eski kayıtlardaki sınıf adı) tür.
     */
    public static function tryFromMorph(string $morph): ?self
    {
        return self::tryFrom($morph) ?? self::fromModelClass(Relation::getMorphedModel($morph) ?? $morph);
    }
}
