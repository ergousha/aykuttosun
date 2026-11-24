<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BumpsPageCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * İletişim kanalı (telefon, WhatsApp, e-posta, sosyal medya). İletişim sayfası (C7), etkinlikler (D1) ve sayfa
 * altı bunları kullanır: ContactChannel::query()->active()->inGroup(ContactGroup::School)->get().
 *
 * @property int $id
 * @property ContactGroup $group
 * @property ContactChannelType $type
 * @property string $label
 * @property string|null $handle
 * @property string|null $url
 * @property bool $show_in_footer
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['group', 'type', 'label', 'handle', 'url', 'show_in_footer', 'is_active', 'sort_order'])]
class ContactChannel extends Model
{
    use Auditable;
    use BumpsPageCache;

    #[\Override]
    protected $attributes = [
        'show_in_footer' => false,
        'is_active' => true,
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        // Sırası verilmeden eklenen kanal, sütununun sonuna eklenir.
        static::creating(static function (self $channel): void {
            if ($channel->sort_order === 0) {
                $max = self::query()->where('group', $channel->group->value)->max('sort_order');
                $channel->sort_order = (is_numeric($max) ? (int) $max : 0) + 1;
            }
        });
    }

    /**
     * Bağlantı: girilmiş adres, yoksa türden türetilen (tel:, mailto:, wa.me).
     */
    public function href(): ?string
    {
        $url = trim((string) $this->url);

        if ($url !== '') {
            return $url;
        }

        return $this->type->hrefFromHandle((string) $this->handle);
    }

    /**
     * Dış site mi (yeni sekmede açılır)? tel: ve mailto: değildir.
     */
    public function isExternal(): bool
    {
        return str_starts_with((string) $this->href(), 'http');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inGroup(Builder $query, ContactGroup $group): void
    {
        $query->where('group', $group->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'group' => ContactGroup::class,
            'type' => ContactChannelType::class,
            'show_in_footer' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
