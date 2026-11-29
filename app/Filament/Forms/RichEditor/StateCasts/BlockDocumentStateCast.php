<?php

declare(strict_types=1);

namespace App\Filament\Forms\RichEditor\StateCasts;

use App\Domain\Blocks\BlockTipTapConverter;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;

/**
 * Veritabanındaki JSON blok dizisi (list<array{type, data}>) ile Filament RichEditor'ün TipTap belgesi
 * arasındaki çift yönlü durum dönüştürücüsü.
 */
final readonly class BlockDocumentStateCast implements StateCast
{
    /**
     * Editör durumunu (TipTap JSON veya doğrudan blok dizisi) kaydedilecek kanonik blok dizisine çevirir.
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public function get(mixed $state): array
    {
        return BlockTipTapConverter::fromTipTap($state);
    }

    /**
     * Modeldeki blok dizisini (veya mevcut TipTap belgesini) editörün beklediği TipTap belgesine çevirir.
     *
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public function set(mixed $state): array
    {
        return BlockTipTapConverter::toTipTap($state);
    }
}
