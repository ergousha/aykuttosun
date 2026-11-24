<?php

declare(strict_types=1);

namespace App\Filament\Resources\Media\Schemas;

use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Models\Media;
use App\Models\Mediable;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Medya düzenleme: önizleme, dosya bilgileri, başlık / alternatif metin / kaynak ve kullanım listesi.
 * Dosyanın kendisi değiştirilemez (adresi sabittir); yeni dosya yeni kayıt olarak yüklenir.
 */
final class MediaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Önizleme')
                            ->columnSpan(['lg' => 2])
                            ->schema([
                                View::make('filament.media.preview'),
                            ]),
                        Section::make('Dosya')
                            ->columnSpan(['lg' => 1])
                            ->schema(self::fileDetails()),
                    ]),
                Section::make('Bilgiler')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('title')
                            ->label('Başlık')
                            ->helperText('Panelde ve listelerde görünen ad.')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('alt')
                            ->label('Alternatif metin')
                            ->helperText('Görseli göremeyen okuyucular (ekran okuyucu) ve arama motorları için kısa açıklama. Süs amaçlı görselde boş bırakılabilir.')
                            ->rows(2)
                            ->maxLength(500)
                            ->visible(static fn (?Media $record): bool => $record?->type === MediaType::Image),
                        TextInput::make('credit')
                            ->label('Kaynak / telif')
                            ->helperText('Örn. fotoğrafçı adı veya "Tefekkür Denizi arşivi".')
                            ->maxLength(255),
                    ]),
                Section::make('Bu dosya nerede kullanılıyor')
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.media.usages'),
                    ]),
            ]);
    }

    /**
     * "Nerede kullanılıyor" satırları: içerik türü, adı, rolü, düzenleme adresi (yetki varsa).
     *
     * @return list<array{type: string, title: string, role: string, url: string|null, trashed: bool}>
     */
    public static function usages(Media $media): array
    {
        $rows = [];

        foreach ($media->usages()->get() as $usage) {
            $owner = $usage->owner();

            if (! $owner instanceof Model) {
                continue;
            }

            $rows[] = self::usageRow($usage, $owner);
        }

        return $rows;
    }

    /**
     * @return array{type: string, title: string, role: string, url: string|null, trashed: bool}
     */
    private static function usageRow(Mediable $usage, Model $owner): array
    {
        /** @var class-string<resource>|null $resource */
        $resource = Filament::getModelResource($owner);
        $url = null;

        if ($resource !== null && $resource::hasPage('edit') && $resource::canEdit($owner)) {
            $url = $resource::getUrl('edit', ['record' => $owner]);
        }

        $title = method_exists($owner, 'mediaOwnerLabel') ? $owner->mediaOwnerLabel() : class_basename($owner).' #'.$owner->getKey();

        return [
            'type' => $resource !== null ? $resource::getModelLabel() : class_basename($owner),
            'title' => is_string($title) ? $title : class_basename($owner),
            'role' => $usage->role->label(),
            'url' => $url,
            'trashed' => method_exists($owner, 'trashed') && $owner->trashed() === true,
        ];
    }

    /**
     * @return list<TextEntry>
     */
    private static function fileDetails(): array
    {
        return [
            TextEntry::make('type')
                ->label('Tür')
                ->badge()
                ->formatStateUsing(static fn (MediaType $state, Media $record): string => $state->label().' ('.($record->format()?->label() ?? $record->mime_type).')'),
            TextEntry::make('status')
                ->label('Durum')
                ->badge()
                ->formatStateUsing(static fn (MediaStatus $state): string => $state->label())
                ->color(static fn (MediaStatus $state): string => $state->color()),
            TextEntry::make('processing_error')
                ->label('Hata')
                ->color('danger')
                ->visible(static fn (?Media $record): bool => $record?->processing_error !== null),
            TextEntry::make('original_name')
                ->label('Özgün dosya adı'),
            TextEntry::make('size')
                ->label('Boyut')
                ->formatStateUsing(static fn (Media $record): string => $record->humanSize()),
            TextEntry::make('dimensions')
                ->label('Ölçüler')
                ->state(static fn (Media $record): ?string => $record->width !== null && $record->height !== null
                    ? $record->width.' × '.$record->height.' piksel'
                    : null)
                ->visible(static fn (?Media $record): bool => $record?->type === MediaType::Image),
            TextEntry::make('duration')
                ->label('Süre')
                ->formatStateUsing(static fn (Media $record): ?string => $record->humanDuration())
                ->placeholder('Bilinmiyor')
                ->visible(static fn (?Media $record): bool => $record?->type === MediaType::Audio),
            TextEntry::make('page_count')
                ->label('Sayfa sayısı')
                ->placeholder('Bilinmiyor')
                ->visible(static fn (?Media $record): bool => $record?->type === MediaType::Pdf),
            TextEntry::make('url')
                ->label('Adres')
                ->state(static fn (Media $record): ?string => $record->url())
                ->placeholder('Dosya henüz yayımlanmadı')
                ->copyable()
                ->copyMessage('Adres kopyalandı'),
            TextEntry::make('creator.name')
                ->label('Yükleyen')
                ->placeholder('—'),
            TextEntry::make('created_at')
                ->label('Yüklenme')
                ->dateTime('d.m.Y H:i'),
        ];
    }
}
