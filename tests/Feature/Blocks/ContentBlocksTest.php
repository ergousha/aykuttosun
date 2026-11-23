<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockType;
use App\Domain\Blocks\ContentBlocks;
use Filament\Forms\Components\Builder\Block;

test('Filament Builder alanı tüm blok türlerini Türkçe etiketlerle sunar', function (): void {
    $builder = ContentBlocks::make();
    $blocks = ContentBlocks::schema();

    expect($builder->getName())->toBe('body')
        ->and($builder->getLabel())->toBe('İçerik')
        ->and(array_map(fn (Block $block): string => $block->getName(), $blocks))
        ->toBe(array_map(fn (BlockType $type): string => $type->value, BlockType::cases()))
        ->and(array_map(fn (Block $block): string => (string) $block->getLabel(), $blocks))
        ->toBe(['Başlık', 'Paragraf', 'Liste', 'Arapça metin', 'Alıntı', 'Beyit', 'Dipnot', 'İmza'])
        ->and(ContentBlocks::make('govde')->getName())->toBe('govde');
})->group('TG-APP-06');
