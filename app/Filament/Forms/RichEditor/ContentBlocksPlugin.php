<?php

declare(strict_types=1);

namespace App\Filament\Forms\RichEditor;

use App\Domain\Blocks\BlockTipTapConverter;
use App\Domain\Media\MediaType;
use App\Filament\Forms\Components\MediaPicker;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Tiptap\Core\Extension;

/**
 * Sitenin anlamsal metin bloklarını (Arapça, Kaynaklı Alıntı, Beyit, Dipnot, İmza) ve medya kütüphanesinden
 * görsel ekleme aracını RichEditor'e ekler (TG-APP-07).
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
            RichEditorTool::make(BlockTipTapConverter::NODE_IMAGE)
                ->label('Görsel')
                ->hiddenLabel(false)
                ->icon(Heroicon::OutlinedPhoto)
                ->activeKey(BlockTipTapConverter::NODE_IMAGE)
                ->action(BlockTipTapConverter::NODE_IMAGE)
                ->extraAttributes(['data-test' => 'editor-arac-gorsel']),
        ];
    }

    /**
     * @return array<Action>
     */
    public function getEditorActions(): array
    {
        return [
            Action::make(BlockTipTapConverter::NODE_IMAGE)
                ->label('Görsel ekle')
                ->modalHeading(static fn (array $arguments): string => ($arguments['mode'] ?? null) === 'edit' ? 'Görseli düzenle' : 'Medya kütüphanesinden görsel ekle')
                ->modalSubmitActionLabel(static fn (array $arguments): string => ($arguments['mode'] ?? null) === 'edit' ? 'Güncelle' : 'Ekle')
                ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'editor-gorsel-onayla']))
                ->modalWidth(Width::Large)
                ->fillForm(static fn (array $arguments): array => [
                    'media_id' => is_numeric($arguments['mediaId'] ?? null) ? (int) $arguments['mediaId'] : null,
                    'caption' => is_string($arguments['caption'] ?? null) ? $arguments['caption'] : '',
                    'alt' => is_string($arguments['alt'] ?? null) ? $arguments['alt'] : '',
                ])
                ->schema([
                    MediaPicker::imageSelect('media_id')
                        ->required()
                        ->extraAttributes(['data-test' => 'editor-gorsel-secici']),
                    TextInput::make('caption')
                        ->label('Altyazı (isteğe bağlı)')
                        ->helperText('Görselin altında görünür.')
                        ->maxLength(500)
                        ->extraInputAttributes(['data-test' => 'editor-gorsel-altyazi']),
                    TextInput::make('alt')
                        ->label('Alternatif metin (isteğe bağlı)')
                        ->helperText('Boş bırakılırsa medya kütüphanesindeki alternatif metin kullanılır.')
                        ->maxLength(500)
                        ->extraInputAttributes(['data-test' => 'editor-gorsel-alt']),
                ])
                ->action(static function (array $arguments, array $data, RichEditor $component): void {
                    $mediaId = is_numeric($data['media_id'] ?? null) ? (int) $data['media_id'] : 0;
                    $media = $mediaId > 0
                        ? Media::query()->ofType(MediaType::Image)->with('variants')->find($mediaId)
                        : null;

                    if (! $media instanceof Media) {
                        throw ValidationException::withMessages(['media_id' => 'Seçilen görsel medya kütüphanesinde bulunamadı.']);
                    }

                    $attrs = [
                        'mediaId' => $media->id,
                        'caption' => is_string($data['caption'] ?? null) ? trim($data['caption']) : '',
                        'alt' => is_string($data['alt'] ?? null) ? trim($data['alt']) : '',
                        'src' => $media->thumbnailUrl(720) ?? $media->url() ?? '',
                        'label' => $media->displayName(),
                        'mediaAlt' => (string) $media->alt,
                    ];

                    if (($arguments['mode'] ?? null) === 'edit' && is_numeric($arguments['pos'] ?? null)) {
                        $component->runCommands([
                            EditorCommand::make('updateImageBlock', arguments: [(int) $arguments['pos'], $attrs]),
                        ]);

                        return;
                    }

                    $selection = is_array($arguments['editorSelection'] ?? null) ? $arguments['editorSelection'] : null;

                    $component->runCommands(
                        [
                            EditorCommand::make('insertImageBlock', arguments: [$attrs]),
                        ],
                        editorSelection: $selection,
                    );
                }),
        ];
    }
}
