<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Filament\Resources\AuditLogs\AuditLogPresenter;
use App\Models\AuditLog;
use App\Models\HomeFeaturedItem;
use App\Models\User;
use Tests\Support\Content\ContentFixtures;

test('denetim kaydı Dalga C içeriklerini ve vitrin kayıtlarını Türkçe adlarıyla gösterir', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    foreach (ContentType::cases() as $type) {
        $record = ContentFixtures::make($type, 'Denetim '.$type->label());
        $log = AuditLog::query()->where('auditable_type', $type->value)->where('auditable_id', $record->getKey())->firstOrFail();

        expect(AuditLogPresenter::target($log))->toBe($type->label().' #'.$record->getKey());
    }

    $item = HomeFeaturedItem::query()->create(['content_type' => 'makale', 'content_id' => 1, 'sort_order' => 1]);
    $log = AuditLog::query()->where('auditable_type', HomeFeaturedItem::class)->where('auditable_id', $item->id)->firstOrFail();

    expect(AuditLogPresenter::target($log))->toBe('Ana sayfa vitrini #'.$item->id);
})->group('TG-SEC-06');
