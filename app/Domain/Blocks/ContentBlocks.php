<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;

/**
 * Panelde içerik gövdesi için Filament Builder alanı. Kaydedilen değer
 * list<array{type: string, data: array}> biçimindedir ve BlockRenderer ile çizilir.
 *
 * Kullanım: ContentBlocks::make('body') (modelde 'body' => 'array' cast'i). Bölüm bölüm düzenlenen eserde
 * ContentBlocks::make('blocks', sectionFootnotes: true): dipnot numaraları bölüm (H2) içinde geçerlidir
 * (RenderOptions::risale(), K-CD-01). Aynı kapsamda aynı numaralı iki dipnot kaydedilemez.
 */
final class ContentBlocks
{
    public static function make(string $name = 'body', bool $sectionFootnotes = false): Builder
    {
        return Builder::make($name)
            ->label('İçerik')
            ->blocks(self::schema($sectionFootnotes))
            ->rule(static fn (): Closure => self::uniqueFootnotesRule($sectionFootnotes))
            ->addActionLabel('Blok ekle')
            ->blockNumbers(false)
            ->blockPickerColumns(2)
            ->collapsible()
            ->cloneable()
            ->columnSpanFull();
    }

    /**
     * Aynı kapsamda (belge veya eserde bölüm) aynı numaralı ikinci dipnot yayında yok sayılırdı; kayıt reddedilir.
     *
     * @return Closure(string, mixed, Closure): void
     */
    public static function uniqueFootnotesRule(bool $sectionFootnotes): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($sectionFootnotes): void {
            $blocks = BlockDocument::parse($value);
            $scopes = FootnoteNumberer::scopes($blocks, $sectionFootnotes);
            $seen = [];
            $duplicates = [];

            foreach ($blocks as $index => $block) {
                $number = $block->type === BlockType::Footnote ? $block->int('number') : 0;

                if ($number < 1) {
                    continue;
                }

                if (isset($seen[$scopes[$index]][$number])) {
                    $duplicates[$number] = '['.$number.']';
                }

                $seen[$scopes[$index]][$number] = true;
            }

            if ($duplicates !== []) {
                $fail('Aynı numaralı birden çok dipnot var: '.implode(', ', $duplicates).'. Her dipnota '.($sectionFootnotes ? 'bu bölümde ' : '').'farklı bir numara verin.');
            }
        };
    }

    /**
     * @return list<BuilderBlock>
     */
    public static function schema(bool $sectionFootnotes = false): array
    {
        $inlineHelp = 'Kalın için **metin**, italik için *metin*, dipnot göndermesi için [1] yazın.';

        return [
            BuilderBlock::make(BlockType::Heading->value)
                ->label(BlockType::Heading->getLabel())
                ->icon('heroicon-o-hashtag')
                ->schema([
                    Select::make('level')
                        ->label('Düzey')
                        ->options([2 => 'Bölüm başlığı (içindekilerde görünür)', 3 => 'Alt başlık'])
                        ->default(2)
                        ->selectablePlaceholder(false)
                        ->required(),
                    TextInput::make('text')->label('Başlık')->required()->maxLength(255),
                ]),
            BuilderBlock::make(BlockType::Paragraph->value)
                ->label(BlockType::Paragraph->getLabel())
                ->icon('heroicon-o-bars-3-bottom-left')
                ->schema([
                    Textarea::make('text')->label('Metin')->helperText($inlineHelp)->rows(5)->autosize()->required(),
                ]),
            BuilderBlock::make(BlockType::List->value)
                ->label(BlockType::List->getLabel())
                ->icon('heroicon-o-list-bullet')
                ->schema([
                    ToggleButtons::make('style')
                        ->label('Liste türü')
                        ->options(['unordered' => 'Madde işaretli', 'ordered' => 'Numaralı'])
                        ->default('unordered')
                        ->inline()
                        ->required(),
                    Repeater::make('items')
                        ->label('Maddeler')
                        ->simple(TextInput::make('text')->label('Madde')->required())
                        ->addActionLabel('Madde ekle')
                        ->minItems(1)
                        ->reorderable(),
                ]),
            BuilderBlock::make(BlockType::Arabic->value)
                ->label(BlockType::Arabic->getLabel())
                ->icon('heroicon-o-language')
                ->schema([
                    Textarea::make('text')
                        ->label('Arapça metin')
                        ->helperText('Âyet veya hadis metni; sitede sağdan sola ve ortalı gösterilir.')
                        ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar'])
                        ->rows(3)
                        ->autosize()
                        ->required(),
                ]),
            BuilderBlock::make(BlockType::Quote->value)
                ->label(BlockType::Quote->getLabel())
                ->icon('heroicon-o-chat-bubble-bottom-center-text')
                ->schema([
                    Textarea::make('text')->label('Alıntı')->helperText($inlineHelp)->rows(3)->autosize()->required(),
                    TextInput::make('source')->label('Kaynak / Râvi')->maxLength(255),
                ]),
            BuilderBlock::make(BlockType::Couplet->value)
                ->label(BlockType::Couplet->getLabel())
                ->icon('heroicon-o-sparkles')
                ->schema([
                    Textarea::make('text')
                        ->label('Mısralar')
                        ->helperText('Her satır bir mısradır; satır sonları korunur.')
                        ->rows(2)
                        ->autosize()
                        ->required(),
                ]),
            BuilderBlock::make(BlockType::Footnote->value)
                ->label(BlockType::Footnote->getLabel())
                ->icon('heroicon-o-document-text')
                ->schema([
                    TextInput::make('number')
                        ->label('Dipnot numarası')
                        ->helperText($sectionFootnotes
                            ? 'Metinde [numara] ile gönderilir. Numara yalnızca bu bölümde geçerlidir (her bölüm 1\'den başlayabilir); sitede eser boyunca sırayla numaralanır.'
                            : 'Metinde [numara] ile gönderilir; sitede sırayla yeniden numaralanır.')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(999)
                        ->required(),
                    Textarea::make('text')->label('Dipnot metni')->rows(2)->autosize()->required(),
                ]),
            BuilderBlock::make(BlockType::Signature->value)
                ->label(BlockType::Signature->getLabel())
                ->icon('heroicon-o-pencil')
                ->schema([
                    TextInput::make('author')->label('İmza')->default('Aykut Tosun')->required()->maxLength(255),
                    TextInput::make('date')->label('Tarih / yer')->maxLength(255),
                ]),
        ];
    }
}
