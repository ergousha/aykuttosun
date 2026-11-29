<?php

declare(strict_types=1);

namespace App\Filament\Forms\RichEditor;

use App\Domain\Blocks\BlockTipTapConverter;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Vite;
use Tiptap\Core\Extension;

/**
 * Sitenin anlamsal metin bloklarını (Arapça, Kaynaklı Alıntı, Beyit, Dipnot, İmza) doğrudan RichEditor
 * içinde, modal açmadan düzenlenebilir düğümler ve üst araç çubuğu düğmeleri olarak ekler (TG-APP-07).
 */
final class ContentBlocksPlugin implements RichContentPlugin
{
    public const string JS_ENTRY = 'resources/js/panel/rich-editor-blocks.js';

    public static function make(): self
    {
        return new self;
    }

    /**
     * @return array<Extension>
     */
    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    public function getTipTapJsExtensions(): array
    {
        $url = Vite::asset(self::JS_ENTRY);

        return $url !== '' ? [$url] : [];
    }

    /**
     * @return array<RichEditorTool>
     */
    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make(BlockTipTapConverter::NODE_ARABIC)
                ->label('Arapça')
                ->hiddenLabel(false)
                ->icon(Heroicon::OutlinedLanguage)
                ->toggle()
                ->activeKey(BlockTipTapConverter::NODE_ARABIC)
                ->jsHandler('$getEditor()?.chain().focus().toggleArabicBlock().run()')
                ->extraAttributes(['data-test' => 'editor-arac-arapca']),
            RichEditorTool::make(BlockTipTapConverter::NODE_QUOTE)
                ->label('Alıntı')
                ->hiddenLabel(false)
                ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                ->toggle()
                ->activeKey(BlockTipTapConverter::NODE_QUOTE)
                ->jsHandler('$getEditor()?.chain().focus().toggleQuoteBlock().run()')
                ->extraAttributes(['data-test' => 'editor-arac-alinti']),
            RichEditorTool::make(BlockTipTapConverter::NODE_COUPLET)
                ->label('Beyit')
                ->hiddenLabel(false)
                ->icon(Heroicon::OutlinedSparkles)
                ->toggle()
                ->activeKey(BlockTipTapConverter::NODE_COUPLET)
                ->jsHandler('$getEditor()?.chain().focus().toggleCoupletBlock().run()')
                ->extraAttributes(['data-test' => 'editor-arac-beyit']),
            RichEditorTool::make(BlockTipTapConverter::NODE_FOOTNOTE)
                ->label('Dipnot')
                ->hiddenLabel(false)
                ->icon(Heroicon::OutlinedBookmark)
                ->activeStyling(false)
                ->jsHandler('$getEditor()?.chain().focus().insertFootnoteBlock().run()')
                ->extraAttributes(['data-test' => 'editor-arac-dipnot']),
            RichEditorTool::make(BlockTipTapConverter::NODE_SIGNATURE)
                ->label('İmza')
                ->hiddenLabel(false)
                ->icon(Heroicon::OutlinedPencil)
                ->toggle()
                ->activeKey(BlockTipTapConverter::NODE_SIGNATURE)
                ->jsHandler('$getEditor()?.chain().focus().toggleSignatureBlock().run()')
                ->extraAttributes(['data-test' => 'editor-arac-imza']),
        ];
    }

    /**
     * @return array<Action>
     */
    public function getEditorActions(): array
    {
        return [];
    }
}
