<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components;

use App\Domain\Blocks\BlockTipTapConverter;
use App\Filament\Forms\RichEditor\StateCasts\BlockDocumentStateCast;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;

/**
 * İçerik gövdesi için RichEditor alt sınıfı: Filament'in varsayılan RichEditorStateCast'i yerine
 * BlockDocumentStateCast kullanarak doğrudan JSON blok dizisine (list<array{type, data}>) çevirir.
 */
class ContentRichEditor extends RichEditor
{
    /**
     * @return array<StateCast>
     */
    #[\Override]
    public function getDefaultStateCasts(): array
    {
        return [
            new BlockDocumentStateCast,
        ];
    }

    #[\Override]
    public function callAfterStateUpdated(bool $shouldBubbleToParents = true): static
    {
        $rawState = $this->getRawState();

        if (is_array($rawState) && ! BlockTipTapConverter::isTipTapDocument($rawState)) {
            $this->rawState(BlockTipTapConverter::toTipTap($rawState));
        }

        return parent::callAfterStateUpdated($shouldBubbleToParents);
    }

    #[\Override]
    public function hasFileAttachments(?bool $default = null): bool
    {
        return false;
    }

    #[\Override]
    public function shouldPreventFileAttachmentPathTampering(): bool
    {
        return false;
    }

    #[\Override]
    public function saveFileAttachmentsToRecord(): void {}

    /**
     * @return array<string>
     */
    #[\Override]
    public function resolveFileAttachmentIds(): array
    {
        return [];
    }
}
