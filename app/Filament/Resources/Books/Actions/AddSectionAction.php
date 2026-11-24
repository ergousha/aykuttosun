<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Actions;

use App\Domain\Blocks\BlockType;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * "Bölüm ekle" (İG §4.5 bölümlü dijital kitap): metnin sonuna bir bölüm başlığı (H2) ve isteğe bağlı ilk paragrafı
 * ekler ve formu kaydeder; okuyucudaki içindekiler listesi kendiliğinden güncellenir (TG-APP-12). Formdaki
 * kaydedilmemiş değişiklikler de aynı kayıtla saklanır. Yetki: policy "update".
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
            ->modalDescription('Bölüm metnin sonuna eklenir ve kayıt kaydedilir. Başlık okuyucudaki içindekiler listesinde görünür; sırasını metin alanında sürükleyerek değiştirebilirsiniz.')
            ->modalSubmitActionLabel('Bölümü ekle')
            ->authorize('update')
            ->visible(static fn (?Model $record): bool => $record instanceof Model && ! (method_exists($record, 'trashed') && $record->trashed()))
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
            ->action(static function (array $data, Component $livewire): void {
                if (! $livewire instanceof EditRecord) {
                    return;
                }

                $body = $livewire->data['body'] ?? [];
                $body = is_array($body) ? $body : [];
                $heading = trim(is_string($data['heading'] ?? null) ? $data['heading'] : '');
                $text = trim(is_string($data['text'] ?? null) ? $data['text'] : '');

                $body[(string) Str::uuid()] = ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => $heading]];

                if ($text !== '') {
                    $body[(string) Str::uuid()] = ['type' => BlockType::Paragraph->value, 'data' => ['text' => $text]];
                }

                $livewire->data['body'] = $body;
                $livewire->save();
            })
            ->extraAttributes(['data-test' => 'bolum-ekle']);
    }
}
