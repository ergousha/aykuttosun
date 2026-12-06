<?php

declare(strict_types=1);

namespace App\Filament\Resources\Sayings\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Content\ContentOrder;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Sayings\SimilarityThreshold;
use App\Domain\Settings\Settings;
use App\Domain\Writings\WritingOrder;
use App\Filament\Content\SiteOrderAction;
use App\Filament\Resources\Sayings\SayingFields;
use App\Filament\Resources\Sayings\SayingImportAction;
use App\Filament\Resources\Sayings\SayingResource;
use App\Models\Saying;
use App\Models\User;
use App\Support\Sayings\SayingDuplicates;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSayings extends ListRecords
{
    #[\Override]
    protected static string $resource = SayingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->quickAddAction(),
            CreateAction::make()->label('Ayrıntılı ekle')->color('gray'),
            SayingImportAction::make(),
            SiteOrderAction::make(
                enumClass: ContentOrder::class,
                current: static fn (): ContentOrder => Saying::listOrder(),
                save: static function (ContentOrder|WritingOrder $order): void {
                    if ($order instanceof ContentOrder) {
                        Saying::setListOrder($order);
                    }
                },
                settingKey: Saying::orderSettingKey(),
                modalDescription: 'Ziyaretçi listesindeki ve yönetim panelindeki varsayılan sıra. Elle sıra için tablodaki "Sırala" düğmesiyle sözleri sürükleyip bırakın.',
                buttonTest: 'soz-siralama',
                submitTest: 'soz-siralama-kaydet',
            ),
            $this->thresholdAction(),
        ];
    }

    /**
     * "Hızlı ekle" (İG §4.4 hızlı yönetim ekranı): yalnızca metin; mükerrer uyarısı aynı.
     */
    private function quickAddAction(): Action
    {
        return Action::make('quickAdd')
            ->label('Hızlı ekle')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Yeni söz')
            ->modalSubmitActionLabel('Ekle')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'soz-hizli-ekle-onay']))
            ->authorize('create')
            ->schema([
                ...SayingFields::components(),
                Toggle::make('publish')->label('Hemen yayımla')->default(true),
            ])
            ->action(static function (array $data): void {
                $saying = Saying::query()->create([
                    'text' => (string) $data['text'],
                    'status' => ($data['publish'] ?? false) ? ContentStatus::Published : ContentStatus::Draft,
                ]);

                Notification::make()->success()->title('Söz eklendi')->body(str($saying->text)->limit(80)->toString())->send();
            })
            ->extraAttributes(['data-test' => 'soz-hizli-ekle']);
    }

    /**
     * Mükerrer uyarısının benzerlik eşiği (TG-APP-11; ayar sozler.benzerlik_esigi). Yalnızca Admin.
     */
    private function thresholdAction(): Action
    {
        return Action::make('threshold')
            ->label('Benzerlik eşiği')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->visible(static fn (): bool => auth()->user() instanceof User && auth()->user()->isAdmin())
            ->authorize(static fn (): bool => auth()->user() instanceof User && auth()->user()->is_active && auth()->user()->isAdmin())
            ->fillForm(static fn (): array => ['percent' => app(SayingDuplicates::class)->thresholdPercent()])
            ->schema([
                TextInput::make('percent')
                    ->label('Benzerlik eşiği (%)')
                    ->helperText('Bu orana eşit veya daha benzer sözler için editör uyarılır. Varsayılan %'.SimilarityThreshold::DEFAULT.'.')
                    ->integer()
                    ->minValue(SimilarityThreshold::MIN)
                    ->maxValue(SimilarityThreshold::MAX)
                    ->required(),
            ])
            ->action(static function (array $data): void {
                app(Settings::class)->set(SimilarityThreshold::KEY, SimilarityThreshold::percent($data['percent']));
                app(AuditLogger::class)->log(AuditAction::Update, summary: ['settings' => [SimilarityThreshold::KEY]]);

                Notification::make()->success()->title('Benzerlik eşiği kaydedildi')->send();
            });
    }
}
