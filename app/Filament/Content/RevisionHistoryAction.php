<?php

declare(strict_types=1);

namespace App\Filament\Content;

use App\Models\Revision;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * "Sürüm geçmişi" (TG-APP-04, K-C0-04): düzenleme sayfasında kaydın sürümlerini (İstanbul saatiyle tarih,
 * kullanıcı, olay: oluşturuldu / düzenlendi / geri yüklendi) ve her sürüme dönülürse şu anki hâlinden hangi
 * alanların değişeceğini listeler. "Bu sürüme dön" HasRevisions::restoreRevision() çağırır: yeni bir
 * "restored" sürümü yazılır; denetim kaydı ve tam sayfa önbelleği yenilemesi modelin kendi trait'lerindendir.
 * Yetki: kaydın policy'sinde update. Şu anki hâliyle aynı sürümler seçilemez.
 *
 *     RevisionHistoryAction::make()->fieldLabels(['body' => 'Metin', 'subtitle' => 'Alt başlık'])
 *
 * Pages\EditContentRecord bunu üst işlemlere zaten ekler.
 */
class RevisionHistoryAction extends Action
{
    /** Pencerede gösterilen en yeni sürüm sayısı. */
    public const int LIMIT = 50;

    /** @var array<string, string> */
    public const array DEFAULT_FIELD_LABELS = [
        'title' => 'Başlık',
        'subtitle' => 'Alt başlık',
        'summary' => 'Özet',
        'excerpt' => 'Özet',
        'body' => 'Metin',
        'text' => 'Metin',
        'content' => 'İçerik',
        'source' => 'Kaynak',
        'author' => 'Yazar',
        'signature' => 'İmza',
        'signed_at' => 'İmza tarihi',
        'name' => 'Ad',
        'description' => 'Açıklama',
        'meta_description' => 'Arama motoru açıklaması',
    ];

    /** @var array<string, string> */
    protected array $fieldLabels = [];

    /** @var array<string, Collection<int, Revision>> istek içinde kayıt başına bir sorgu */
    private array $revisionCache = [];

    public static function getDefaultName(): ?string
    {
        return 'revisionHistory';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Sürüm geçmişi')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->modalHeading('Sürüm geçmişi')
            ->modalDescription('Dönmek istediğiniz sürümü seçin. Yayın durumu, tarih, adres ve sıra değişmez; geri dönüş yeni bir sürüm olarak kaydedilir.')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Bu sürüme dön')
            ->authorize('update')
            ->visible(static fn (?Model $record): bool => $record instanceof Model && method_exists($record, 'restoreRevision') && ! self::isTrashed($record))
            ->schema(fn (Model $record): array => [
                Radio::make('revision')
                    ->label('Sürümler')
                    ->options(fn (): array => $this->options($record))
                    ->descriptions(fn (): array => $this->descriptions($record))
                    ->disableOptionWhen(fn (string $value): bool => $this->changesFor($record, (int) $value) === [])
                    ->required()
                    ->validationMessages(['required' => 'Dönülecek sürümü seçin.']),
            ])
            ->action(function (array $data, Model $record, Component $livewire): void {
                $revision = $this->revisions($record)->firstWhere('id', (int) ($data['revision'] ?? 0));

                if (! $revision instanceof Revision || ! method_exists($record, 'restoreRevision')) {
                    Notification::make()->danger()->title('Sürüm bulunamadı.')->send();

                    return;
                }

                $record->restoreRevision($revision);
                $this->revisionCache = [];

                if ($livewire instanceof EditRecord) {
                    $livewire->refreshFormData(array_keys($revision->snapshot));
                }

                Notification::make()
                    ->success()
                    ->title('Sürüm '.$revision->version.' geri yüklendi')
                    ->body('Geri dönüş yeni bir sürüm olarak kaydedildi.')
                    ->send();
            })
            ->extraAttributes(['data-test' => 'surum-gecmisi']);
    }

    /**
     * Alan adlarının Türkçe karşılıkları (varsayılanların üzerine eklenir).
     *
     * @param  array<string, string>  $labels
     */
    public function fieldLabels(array $labels): static
    {
        $this->fieldLabels = [...$this->fieldLabels, ...$labels];

        return $this;
    }

    public function fieldLabel(string $field): string
    {
        return $this->fieldLabels[$field] ?? self::DEFAULT_FIELD_LABELS[$field] ?? $field;
    }

    /**
     * @return array<int, string>
     */
    public function options(Model $record): array
    {
        $revisions = $this->revisions($record);
        $versions = $revisions->pluck('version', 'id');
        $timezone = config('app.display_timezone');
        $options = [];

        foreach ($revisions as $revision) {
            $event = match ($revision->event) {
                Revision::EVENT_CREATED => 'Oluşturuldu',
                Revision::EVENT_RESTORED => $revision->restored_from_id !== null && $versions->has($revision->restored_from_id)
                    ? 'Geri yüklendi (sürüm '.$versions->get($revision->restored_from_id).')'
                    : 'Geri yüklendi',
                default => 'Düzenlendi',
            };

            $options[$revision->id] = implode(' · ', [
                'Sürüm '.$revision->version,
                $revision->created_at?->copy()->setTimezone(is_string($timezone) ? $timezone : 'Europe/Istanbul')->format('d.m.Y H:i') ?? '—',
                $revision->user instanceof User ? $revision->user->name : 'Sistem',
                $event,
            ]);
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public function descriptions(Model $record): array
    {
        $descriptions = [];

        foreach ($this->revisions($record) as $revision) {
            $changes = $this->changesFor($record, $revision->id);

            $descriptions[$revision->id] = $changes === []
                ? 'Şu anki hâliyle aynı.'
                : 'Şu anki hâlinden farklı: '.implode(', ', array_map($this->fieldLabel(...), $changes)).'.';
        }

        return $descriptions;
    }

    /**
     * @return list<string>
     */
    public function changesFor(Model $record, int $revisionId): array
    {
        $revision = $this->revisions($record)->firstWhere('id', $revisionId);

        if (! $revision instanceof Revision || ! method_exists($record, 'revisionChanges')) {
            return [];
        }

        /** @var list<string> */
        return $record->revisionChanges($revision);
    }

    /**
     * @return Collection<int, Revision>
     */
    protected function revisions(Model $record): Collection
    {
        if (! method_exists($record, 'revisions')) {
            return new Collection;
        }

        $key = $record::class.'#'.$record->getKey();

        return $this->revisionCache[$key] ??= $record->revisions()->reorder()->orderByDesc('version')->with('user')->limit(self::LIMIT)->get();
    }

    private static function isTrashed(Model $record): bool
    {
        return method_exists($record, 'trashed') && $record->trashed();
    }
}
