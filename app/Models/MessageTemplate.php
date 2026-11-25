<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\WhatsApp\TemplateCategory;
use App\Domain\WhatsApp\TemplateMessage;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\TemplateVariable;
use App\Models\Concerns\Auditable;
use Database\Factories\MessageTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Meta'da onaylı WhatsApp mesaj şablonu (İG §4.7.4; docs/kararlar.md K-D2-01). Yalnızca Admin yönetir (Meta şablon
 * onayı Admin'in sorumluluğu, TG §12); Editör gönderirken seçer ve önizler.
 *
 * @property int $id
 * @property string $label
 * @property string $name
 * @property string $language
 * @property TemplateCategory $category
 * @property TemplateType $type
 * @property list<string> $variables TemplateVariable değerleri, {{1}} … sırasıyla
 * @property string|null $body
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['label', 'name', 'language', 'category', 'type', 'variables', 'body', 'is_active'])]
class MessageTemplate extends Model
{
    use Auditable;

    /** @use HasFactory<MessageTemplateFactory> */
    use HasFactory;

    #[\Override]
    protected $attributes = [
        'language' => 'tr',
        'category' => 'UTILITY',
        'is_active' => true,
        'variables' => '[]',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $template): void {
            $template->normalize();

            $userId = Auth::id();

            if (is_numeric($userId)) {
                $template->updated_by = (int) $userId;
                $template->created_by ??= (int) $userId;
            }
        });
    }

    /**
     * @return list<TemplateVariable>
     */
    public function templateVariables(): array
    {
        $variables = [];

        foreach ($this->variables as $value) {
            $variable = TemplateVariable::tryFrom($value);

            if ($variable instanceof TemplateVariable) {
                $variables[] = $variable;
            }
        }

        return $variables;
    }

    public function message(): TemplateMessage
    {
        return new TemplateMessage($this->name, $this->language, $this->templateVariables(), $this->body);
    }

    /**
     * Panel seçimlerinde: "Zoom bağlantısı (zoom_baglantisi, tr)".
     */
    public function displayName(): string
    {
        return sprintf('%s (%s, %s)', $this->label, $this->name, $this->language);
    }

    /**
     * @return HasMany<MessageDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(MessageDelivery::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($this->qualifyColumn('is_active'), true);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofType(Builder $query, TemplateType $type): void
    {
        $query->where($this->qualifyColumn('type'), $type->value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => TemplateCategory::class,
            'type' => TemplateType::class,
            'variables' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return list<string>
     */
    protected function auditExcluded(): array
    {
        return ['updated_at', 'created_at', 'created_by', 'updated_by'];
    }

    /**
     * Meta kuralları: ad küçük harf, rakam ve alt çizgi; dil kodu "tr" / "en_US" biçiminde; değişkenler bilinen
     * kaynaklar; gövde verilmişse yer tutucu sayısı değişken sayısına eşit.
     */
    private function normalize(): void
    {
        $this->label = trim($this->label);
        $this->name = strtolower(trim($this->name));
        $this->language = trim($this->language);
        $body = trim((string) $this->body);
        $this->body = $body === '' ? null : $body;

        $variables = [];

        foreach ((array) $this->variables as $value) {
            $value = $value instanceof TemplateVariable ? $value->value : $value;

            if (! is_string($value) || ! TemplateVariable::tryFrom($value) instanceof TemplateVariable) {
                throw ValidationException::withMessages(['variables' => 'Bilinmeyen şablon değişkeni.']);
            }

            $variables[] = $value;
        }

        $this->variables = $variables;

        $errors = [];

        if ($this->label === '') {
            $errors['label'] = 'Şablon adı zorunludur.';
        }

        if (preg_match('/^[a-z0-9_]{1,191}$/', $this->name) !== 1) {
            $errors['name'] = 'Meta şablon adı yalnızca küçük harf, rakam ve alt çizgi içerir.';
        }

        if (preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $this->language) !== 1) {
            $errors['language'] = 'Dil kodu "tr" veya "en_US" biçiminde olmalıdır.';
        }

        if ($this->body !== null && ($problem = TemplateMessage::mismatch($this->body, count($variables))) !== null) {
            $errors['body'] = $problem;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
