<?php

declare(strict_types=1);

use App\Domain\Access\RoleName;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Tests\Support\Models\TestArticle;

function auditTrail(): array
{
    return AuditLog::query()->where('auditable_type', TestArticle::class)->orderBy('id')->get()->map(fn (AuditLog $log): array => [
        $log->action->value,
        $log->auditable_type,
        $log->summary,
    ])->all();
}

test('içerik ekleme, düzenleme, durum değişikliği, silme, geri yükleme ve kalıcı silme kaydedilir', function (): void {
    $editor = User::factory()->editor()->create(['name' => 'Ayşe Editör']);
    $this->actingAs($editor);

    $article = TestArticle::query()->create(['title' => 'Başlık', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'gizli gövde']]]]);
    $article->update(['title' => 'Yeni', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'yeni gövde']]]]);
    $article->publish();
    $article->touch();
    $article->delete();
    $article->restore();
    $article->forceDelete();

    expect(auditTrail())->toBe([
        ['create', TestArticle::class, null],
        ['update', TestArticle::class, ['fields' => ['body', 'title']]],
        ['status_change', TestArticle::class, ['fields' => ['published_at', 'status'], 'status' => ['from' => 'draft', 'to' => 'published']]],
        ['delete', TestArticle::class, null],
        ['restore', TestArticle::class, null],
        ['force_delete', TestArticle::class, null],
    ]);

    $log = AuditLog::query()->where('auditable_type', TestArticle::class)->firstOrFail();

    expect($log->user_id)->toBe($editor->id)
        ->and($log->user_name)->toBe('Ayşe Editör')
        ->and($log->auditable_id)->toBe($article->id)
        ->and($log->created_at)->not->toBeNull()
        ->and($log->user?->is($editor))->toBeTrue()
        ->and(json_encode(AuditLog::query()->pluck('summary')))->not->toContain('gövde');
})->group('TG-SEC-06');

test('kullanıcı rolü değişikliği ayrı işlemle kaydedilir, parola değeri yazılmaz', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->editor()->create();
    $this->actingAs($admin);

    $user->update(['role_id' => Role::idFor(RoleName::Admin)]);
    $user->update(['password' => 'yeni-gizli-parola', 'remember_token' => 'x']);
    $user->update(['remember_token' => 'y']);

    $logs = AuditLog::query()->where('auditable_id', $user->id)->where('auditable_type', $user->getMorphClass())->orderBy('id')->get();

    expect($logs->map(fn (AuditLog $log): string => $log->action->value)->all())->toBe(['create', 'user_role_change', 'update'])
        ->and($logs[1]->summary)->toBe(['fields' => ['role_id'], 'role' => ['from' => 'editor', 'to' => 'admin']])
        ->and($logs[2]->summary)->toBe(['fields' => ['password']])
        ->and($logs[1]->user_id)->toBe($admin->id);
})->group('TG-SEC-06');

test('giriş gibi model dışı olaylar doğrudan yazılır', function (): void {
    $user = User::factory()->editor()->create();

    $log = app(AuditLogger::class)->log(AuditAction::Login, user: $user);
    $failed = app(AuditLogger::class)->log(AuditAction::LoginFailed, summary: ['email' => 'e***@ornek.test']);

    expect($log?->action)->toBe(AuditAction::Login)
        ->and($log?->user_id)->toBe($user->id)
        ->and($log?->auditable_type)->toBeNull()
        ->and($failed?->user_id)->toBeNull()
        ->and($failed?->summary)->toBe(['email' => 'e***@ornek.test']);
})->group('TG-SEC-06');

test('denetim kayıtları güncellenemez ve silinemez', function (): void {
    $log = app(AuditLogger::class)->log(AuditAction::Logout);

    expect(fn () => $log?->forceFill(['action' => AuditAction::Login])->save())->toThrow(LogicException::class, 'Denetim kayıtları değiştirilemez (TG-DB-09).')
        ->and(fn () => $log?->delete())->toThrow(LogicException::class, 'Denetim kayıtları silinemez (TG-DB-09).');
})->group('TG-DB-09', 'TG-SEC-06');

test('tohumlama ve aktarım sırasında kayıt tutulmayabilir', function (): void {
    $result = AuditLogger::withoutLogging(function (): string {
        expect(AuditLogger::isMuted())->toBeTrue();
        TestArticle::query()->create(['title' => 'Sessiz']);

        return 'tamam';
    });

    expect($result)->toBe('tamam')
        ->and(AuditLogger::isMuted())->toBeFalse()
        ->and(AuditLog::query()->where('auditable_type', TestArticle::class)->count())->toBe(0);
})->group('TG-SEC-06');
