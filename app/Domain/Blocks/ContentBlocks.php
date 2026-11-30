<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use App\Filament\Forms\Components\ContentRichEditor;
use App\Filament\Forms\RichEditor\ContentBlocksPlugin;
use Closure;

/**
 * Panelde içerik gövdesi için tek akışkan zengin metin editörü (Filament RichEditor / TipTap).
 *
 * Kullanıcı paragrafları tek metin alanında Word gibi yazar; başlık (H2/H3), kalın, italik, liste ve sitenin
 * beş özel bloğu (Arapça metin, kaynaklı alıntı, beyit, dipnot, imza) üst araç çubuğundan modal açmadan
 * doğrudan editör içinde düzenlenir. Veritabanında saklanan biçim yine list<array{type: string, data: array}>
 * (BlockDocument) olarak korunur ve ziyaretçide BlockRenderer ile çizilir (TG-APP-07).
 *
 * Kullanım: ContentBlocks::make('body') (modelde 'body' => 'array' cast'i). Bölüm bölüm düzenlenen eserde
 * ContentBlocks::make('blocks', sectionFootnotes: true): dipnot numaraları bölüm (H2) içinde geçerlidir
 * (RenderOptions::risale(), K-CD-01). Aynı kapsamda aynı numaralı iki dipnot kaydedilemez.
 */
final class ContentBlocks
{
    public static function make(string $name = 'body', bool $sectionFootnotes = false): ContentRichEditor
    {
        return ContentRichEditor::make($name)
            ->label('İçerik')
            ->json()
            ->stickyToolbar()
            ->plugins([ContentBlocksPlugin::make()])
            ->toolbarButtons(self::toolbarButtons())
            ->floatingToolbars([])
            ->helperText(self::helperText($sectionFootnotes))
            ->rule(static fn (): Closure => self::uniqueFootnotesRule($sectionFootnotes))
            ->columnSpanFull();
    }

    /**
     * Sitenin ihtiyacına göre sadeleştirilmiş üst araç çubuğu: bağlantı, tablo, renk ve ham HTML kapalıdır.
     *
     * @return list<list<string>>
     */
    public static function toolbarButtons(): array
    {
        return [
            ['bold', 'italic'],
            ['h2', 'h3'],
            ['bulletList', 'orderedList'],
            [
                BlockTipTapConverter::NODE_ARABIC,
                BlockTipTapConverter::NODE_QUOTE,
                BlockTipTapConverter::NODE_COUPLET,
                BlockTipTapConverter::NODE_FOOTNOTE,
                BlockTipTapConverter::NODE_SIGNATURE,
            ],
            [BlockTipTapConverter::NODE_IMAGE],
            ['undo', 'redo'],
        ];
    }

    public static function helperText(bool $sectionFootnotes = false): string
    {
        $base = 'Metni tek alanda yazın; üst çubuktan başlık, liste, Arapça metin, alıntı, beyit, dipnot, imza ve medya kütüphanesinden görsel ekleyin.';

        if (! $sectionFootnotes) {
            return $base.' Metinde dipnot göndermesi için [1] yazabilir veya üst çubuktaki "Dipnot" düğmesini kullanabilirsiniz.';
        }

        return $base.' Dipnotlar metinde [numara] ile gönderilir. Numara yalnızca bu bölümde geçerlidir (her bölüm 1\'den başlayabilir); sitede eser boyunca sırayla numaralanır.';
    }

    /**
     * Aynı kapsamda (belge veya eserde bölüm) aynı numaralı ikinci dipnot yayında yok sayılırdı; kayıt reddedilir.
     *
     * @return Closure(string, mixed, Closure): void
     */
    public static function uniqueFootnotesRule(bool $sectionFootnotes): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($sectionFootnotes): void {
            $blocks = BlockDocument::parse(
                BlockTipTapConverter::isTipTapDocument($value)
                    ? BlockTipTapConverter::fromTipTap($value)
                    : $value,
            );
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
}
