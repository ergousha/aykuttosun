<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components;

use App\Domain\Blocks\BlockTipTapConverter;
use App\Filament\Forms\RichEditor\StateCasts\ParagraphListStateCast;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;

/**
 * Düz paragraf listeleri (ör. biyografi paragrafları) için tek akışkan RichEditor: her Enter yeni
 * paragraf üretir, kayıt sırasında list<string> olarak saklanır.
 */
class ParagraphRichEditor extends RichEditor
{
    /**
     * @return array<StateCast>
     */
    #[\Override]
    public function getDefaultStateCasts(): array
    {
        return [
            new ParagraphListStateCast,
        ];
    }

    #[\Override]
    public function callAfterStateUpdated(bool $shouldBubbleToParents = true): static
    {
        $rawState = $this->getRawState();

        if (is_array($rawState) && ! BlockTipTapConverter::isTipTapDocument($rawState)) {
            $this->rawState(BlockTipTapConverter::paragraphsToTipTap($rawState));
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
