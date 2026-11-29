<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Actions;

use App\Domain\Blocks\BlockType;
use App\Domain\Kulliyat\BookSections;
use App\Filament\Resources\Books\BookResource;
use App\Models\Book;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * "Bölüm ekle" (İG §4.5 bölümlü dijital kitap): metnin sonuna bir bölüm başlığı (H2) ve isteğe bağlı ilk paragrafı
 * ekler, kaydeder ve yeni bölümün düzenleme sayfasını açar; okuyucudaki içindekiler listesi kendiliğinden
 * güncellenir (TG-APP-12). Yalnızca gövdeyi değiştirir. Yetki: policy "update".
 */
class AddSectionAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'addSection';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Bölüm ekle')
            ->icon(Heroicon::OutlinedListBullet)
            ->color('gray')
            ->modalHeading('Bölüm ekle')
            ->modalDescription('Bölüm metnin sonuna eklenir ve bölümün düzenleme sayfası açılır. Başlık okuyucudaki içindekiler listesinde görünür; sırası bölüm sayfasındaki “Yukarı taşı” ile değiştirilir.')
            ->modalSubmitActionLabel('Bölümü ekle')
            ->authorize('update')
            ->visible(static fn (?Model $record): bool => $record instanceof Model && (! method_exists($record, 'trashed') || ! $record->trashed()))
            ->schema([
                TextInput::make('heading')
                    ->label('Bölüm başlığı')
                    ->required()
                    ->maxLength(255)
                    ->extraInputAttributes(['data-test' => 'bolum-basligi']),
                Textarea::make('text')
                    ->label('İlk paragraf (isteğe bağlı)')
                    ->rows(4)
                    ->extraInputAttributes(['data-test' => 'bolum-metni']),
            ])
            ->action(static function (array $data, Model $record, Component $livewire): void {
                if (! $record instanceof Book) {
                    return;
                }

                $heading = trim(is_string($data['heading'] ?? null) ? $data['heading'] : '');
                $text = trim(is_string($data['text'] ?? null) ? $data['text'] : '');
                $blocks = $text === '' ? [] : [['type' => BlockType::Paragraph->value, 'data' => ['text' => $text]]];

                $record->body = BookSections::append($record->body, $heading, $blocks);
                $record->save();

                Notification::make()->success()->title('Bölüm eklendi: '.$heading)->send();

                $livewire->redirect(BookResource::getUrl('section', [
                    'record' => $record,
                    'section' => array_key_last(BookSections::split($record->body)),
                ]));
            })
            ->extraAttributes(['data-test' => 'bolum-ekle']);
    }
}
