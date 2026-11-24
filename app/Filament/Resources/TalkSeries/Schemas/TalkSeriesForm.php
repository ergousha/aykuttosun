<?php

declare(strict_types=1);

namespace App\Filament\Resources\TalkSeries\Schemas;

use App\Domain\Talks\Paragraphs;
use App\Domain\Talks\PlatformLink;
use App\Domain\Talks\YouTubePlaylist;
use App\Filament\Content\PublicationFields;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Sohbet serisi formu (İG 4.6): başlık, adres, kısa tanıtım, detaylı açıklama (paragraflar boş satırla ayrılır),
 * platform bağlantıları ve yayın alanları.
 */
class TalkSeriesForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Seri')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('title')
                            ->label('Başlık')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Mesnevî-i Şerîf Sohbetleri')
                            ->extraInputAttributes(['data-test' => 'sohbet-alan-baslik']),
                        TextInput::make('slug')
                            ->label('Sayfa adresi')
                            ->prefix('/sohbet/')
                            ->maxLength(180)
                            ->unique(ignoreRecord: true)
                            ->helperText('Boş bırakılırsa başlıktan üretilir (Türkçe harfler dönüştürülür). Yayındaki serinin adresi değişirse eski bağlantılar çalışmaz.')
                            ->extraInputAttributes(['data-test' => 'sohbet-alan-adres']),
                        Textarea::make('summary')
                            ->label('Kısa tanıtım')
                            ->required()
                            ->maxLength(300)
                            ->rows(2)
                            ->helperText('Kartlarda ve sayfa başlığının altında görünen tek cümle.')
                            ->extraInputAttributes(['data-test' => 'sohbet-alan-kisa-tanitim']),
                        Textarea::make('description')
                            ->label('Detaylı açıklama')
                            ->rows(10)
                            ->helperText('Paragrafları boş bir satırla ayırın.')
                            ->formatStateUsing(static fn (mixed $state): string => Paragraphs::toText(is_array($state) ? $state : []))
                            ->dehydrateStateUsing(static fn (?string $state): array => Paragraphs::fromText($state))
                            ->extraInputAttributes(['data-test' => 'sohbet-alan-aciklama']),
                    ]),
                Section::make('Platform bağlantıları')
                    ->description('Spotify veya Apple Podcasts bağlantısı girilen seri Podcastler sayfasında kendiliğinden listelenir.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('youtube_playlist_id')
                            ->label('YouTube oynatma listesi')
                            ->maxLength(YouTubePlaylist::MAX_INPUT_LENGTH)
                            ->placeholder('PL… veya https://www.youtube.com/playlist?list=PL…')
                            ->helperText('Liste kimliği ya da listenin adresi. Girilirse sayfada gömülü oynatıcı görünür; boşsa YouTube kanalına yönlendiren bilgi kartı gösterilir.')
                            ->rules([static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                if (! YouTubePlaylist::isAcceptable(is_string($value) ? $value : null)) {
                                    $fail('Geçerli bir YouTube oynatma listesi kimliği (PL…) veya youtube.com / youtu.be adresi girin.');
                                }
                            }])
                            ->dehydrateStateUsing(static fn (?string $state): ?string => YouTubePlaylist::parse($state) ?? PlatformLink::clean($state))
                            ->extraInputAttributes(['data-test' => 'sohbet-alan-oynatma-listesi']),
                        self::linkInput(PlatformLink::YouTubeChannel, 'sohbet-alan-youtube-kanali')
                            ->helperText('Oynatma listesi yoksa bilgi kartındaki "YouTube Kanalı" düğmesi buraya gider; boşsa sitenin YouTube iletişim kanalı kullanılır.'),
                        self::linkInput(PlatformLink::Spotify, 'sohbet-alan-spotify'),
                        self::linkInput(PlatformLink::ApplePodcasts, 'sohbet-alan-apple-podcasts'),
                    ]),
                PublicationFields::section()->columnSpanFull(),
            ]);
    }

    private static function linkInput(PlatformLink $link, string $dataTest): TextInput
    {
        return TextInput::make($link->value)
            ->label($link->label())
            ->maxLength(PlatformLink::MAX_LENGTH)
            ->placeholder($link->example())
            ->rules([static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($link): void {
                if (! $link->isValid(is_string($value) ? $value : null)) {
                    $fail($link->errorMessage());
                }
            }])
            ->dehydrateStateUsing(static fn (?string $state): ?string => PlatformLink::clean($state))
            ->extraInputAttributes(['data-test' => $dataTest]);
    }
}
