<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use BackedEnum;

/**
 * Model olaylarını denetim kaydına yazar (TG-SEC-06): ekleme, düzenleme, yayın durumu değişikliği, silme
 * (çöp kutusuna), geri yükleme, kalıcı silme. Özet yalnızca değişen alan adlarını ve durum değerini
 * içerir; alan değerleri (gövde, parola, şifreli alanlar) yazılmaz.
 *
 * Özelleştirme: auditUpdateAction(), auditChangeDetails(), auditExcluded().
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(static function (self $model): void {
            $model->writeAudit(AuditAction::Create);
        });

        static::updated(static function (self $model): void {
            $fields = $model->auditChangedFields();

            if ($fields === []) {
                return;
            }

            $model->writeAudit($model->auditUpdateAction(), ['fields' => $fields, ...$model->auditChangeDetails()]);
        });

        static::deleted(static function (self $model): void {
            $forceDeleting = method_exists($model, 'isForceDeleting') && $model->isForceDeleting();

            $model->writeAudit($forceDeleting ? AuditAction::ForceDelete : AuditAction::Delete);
        });

        static::registerModelEvent('restored', static function (self $model): void {
            $model->writeAudit(AuditAction::Restore);
        });
    }

    protected function auditUpdateAction(): AuditAction
    {
        return $this->wasChanged('status') ? AuditAction::StatusChange : AuditAction::Update;
    }

    /**
     * Özetin alan listesi dışındaki ek bilgisi. Varsayılan: durum değiştiyse eski ve yeni değer.
     *
     * @return array<string, mixed>
     */
    protected function auditChangeDetails(): array
    {
        if (! $this->wasChanged('status')) {
            return [];
        }

        return ['status' => [
            'from' => $this->auditScalar($this->getOriginal('status')),
            'to' => $this->auditScalar($this->getAttribute('status')),
        ]];
    }

    /**
     * Değişmesi tek başına kayıt gerektirmeyen alanlar.
     *
     * @return list<string>
     */
    protected function auditExcluded(): array
    {
        return ['updated_at', 'created_at', 'deleted_at', 'search_text', 'updated_by'];
    }

    /**
     * @return list<string>
     */
    protected function auditChangedFields(): array
    {
        $fields = array_values(array_diff(array_keys($this->getChanges()), $this->auditExcluded()));
        sort($fields);

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    protected function writeAudit(AuditAction $action, array $summary = []): void
    {
        app(AuditLogger::class)->log($action, $this, $summary);
    }

    private function auditScalar(mixed $value): string|int|float|bool|null
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        return is_scalar($value) ? $value : null;
    }
}
