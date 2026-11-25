<?php

declare(strict_types=1);

use App\Domain\Access\RoleName;
use App\Domain\Audit\AuditAction;
use App\Filament\NavigationGroup;

test('denetim işlemleri Türkçe etiket ve renk taşır', function (): void {
    expect(array_map(fn (AuditAction $action): string => $action->value, AuditAction::cases()))->toBe([
        'create', 'update', 'status_change', 'delete', 'restore', 'force_delete', 'login', 'logout', 'login_failed', 'user_role_change',
        'export', 'anonymize', 'download',
    ]);

    foreach (AuditAction::cases() as $action) {
        expect($action->getLabel())->not->toBe('')
            ->and($action->getColor())->toBeIn(['success', 'gray', 'info', 'warning', 'danger']);
    }
})->group('TG-SEC-06');

test('roller Türkçe etiketlidir', function (): void {
    expect(RoleName::Admin->getLabel())->toBe('Yönetici')
        ->and(RoleName::Editor->getLabel())->toBe('Editör');
});

test('panel menü grupları plandaki sırayla Türkçedir', function (): void {
    expect(array_map(fn (NavigationGroup $group): string => $group->getLabel(), NavigationGroup::cases()))->toBe([
        'Günlük Hikmet', 'Yazılar', 'Külliyat', 'Sohbetler', 'Etkinlikler', 'Medya', 'Site', 'Yönetim',
    ]);
});
