<?php

declare(strict_types=1);

use App\Domain\Content\ContentOrder;

test('ContentOrder seçeneklerinin Türkçe etiket, açıklama ve kısa adları vardır', function (): void {
    expect(ContentOrder::Date->value)->toBe('date')
        ->and(ContentOrder::Manual->value)->toBe('manual')
        ->and(ContentOrder::Date->getLabel())->toBe('Tarihe göre (yeniden eskiye)')
        ->and(ContentOrder::Manual->getLabel())->toBe('Elle belirlenen sıra')
        ->and(ContentOrder::Date->getDescription())->toContain('En yeni')
        ->and(ContentOrder::Manual->getDescription())->toContain('Sırala')
        ->and(ContentOrder::Date->shortLabel())->toBe('tarih')
        ->and(ContentOrder::Manual->shortLabel())->toBe('elle');
});
