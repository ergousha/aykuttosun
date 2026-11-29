<?php

declare(strict_types=1);

namespace App\Filament\Forms\RichEditor\StateCasts;

use App\Domain\Blocks\BlockTipTapConverter;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;

/**
 * Düz paragraf listesi (list<string>, ör. biyografi paragrafları) ile tek akışkan RichEditor arasındaki dönüştürücü.
 */
final readonly class ParagraphListStateCast implements StateCast
{
    /**
     * @return list<string>
     */
    public function get(mixed $state): array
    {
        return BlockTipTapConverter::paragraphsFromTipTap($state);
    }

    /**
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public function set(mixed $state): array
    {
        return BlockTipTapConverter::paragraphsToTipTap($state);
    }
}
