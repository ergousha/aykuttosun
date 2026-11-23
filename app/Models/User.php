<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\RoleName;
use App\Domain\Audit\AuditAction;
use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Panel kullanıcısı. Panele yalnızca etkin (is_active) ve rolü olan kullanıcılar girer.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $role_id
 * @property bool $is_active
 * @property-read Role|null $role
 */
#[Fillable(['name', 'email', 'password', 'role_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    use Auditable;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function roleName(): ?RoleName
    {
        return $this->role?->name;
    }

    public function hasRole(RoleName $role): bool
    {
        return $this->roleName() === $role;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(RoleName::Admin);
    }

    public function isEditor(): bool
    {
        return $this->hasRole(RoleName::Editor);
    }

    /**
     * İçerik yönetebilir mi? (etkin Editör veya Admin) — App\Policies\ContentPolicy bunu kullanır.
     */
    public function canManageContent(): bool
    {
        return $this->is_active && ($this->isAdmin() || $this->isEditor());
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->roleName() instanceof RoleName;
    }

    protected function auditUpdateAction(): AuditAction
    {
        return $this->wasChanged('role_id') ? AuditAction::UserRoleChange : AuditAction::Update;
    }

    /**
     * @return array<string, mixed>
     */
    protected function auditChangeDetails(): array
    {
        if (! $this->wasChanged('role_id')) {
            return [];
        }

        $from = $this->getOriginal('role_id');
        $names = Role::query()->whereKey(array_filter([$from, $this->role_id]))->pluck('name', 'id');

        return ['role' => [
            'from' => $this->roleValue($names->get(is_numeric($from) ? (int) $from : 0)),
            'to' => $this->roleValue($names->get($this->role_id ?? 0)),
        ]];
    }

    /**
     * @return list<string>
     */
    protected function auditExcluded(): array
    {
        return ['updated_at', 'created_at', 'remember_token'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    private function roleValue(mixed $role): ?string
    {
        return $role instanceof RoleName ? $role->value : null;
    }
}
