<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\RelationManagers;

use App\Domain\Events\RegistrationStatus;
use App\Filament\Resources\EventRegistrations\RegistrationActions;
use App\Filament\Resources\EventRegistrations\RegistrationForm;
use App\Filament\Resources\EventRegistrations\RegistrationTable;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\Events\RegistrationTransfer;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Etkinliğin "Başvurular" bölümü (İG §4.7.3, TG-APP-16; docs/kararlar.md K-D1-06): beş durumlu iş akışı, tekli ve
 * toplu onay (CapacityGuard), elle kayıt, önceki haftadan aktarma, CSV/XLSX dışa aktarma. Tablo RegistrationTable
 * ile genel Başvurular listesiyle aynıdır; D2'nin WhatsApp işlemleri EventPanelExtensions'tan gelir.
 */
class RegistrationsRelationManager extends RelationManager
{
    #[\Override]
    protected static string $relationship = 'registrations';

    #[\Override]
    protected static ?string $title = 'Başvurular';

    #[\Override]
    protected static ?string $modelLabel = 'Başvuru';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Başvurular';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'full_name';

    /** Başvurular etkinlik sayfasının asıl içeriğidir: sayfa kaydırılmadan da yüklenir. */
    #[\Override]
    protected static bool $isLazy = false;

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        if (! $ownerRecord instanceof Event) {
            return null;
        }

        $pending = $ownerRecord->registrations()->where('status', RegistrationStatus::Pending->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kişi')->schema(RegistrationForm::contactFields())->columns(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $event = $this->event();

        return RegistrationTable::configure($table, $event)
            ->description($this->summary($event))
            ->headerActions([
                CreateAction::make()
                    ->label('Elle kayıt ekle')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->schema(RegistrationForm::manualFields(withEvent: false, event: $event))
                    ->extraAttributes(['data-test' => 'basvuru-elle-ekle'])
                    ->using(static function (array $data) use ($event): EventRegistration {
                        $user = auth()->user();

                        return RegistrationForm::createManual($event, $data, $user instanceof User ? $user : null);
                    }),
                RegistrationActions::approveAllPending($event),
                $this->transferFromPrevious($event),
                RegistrationActions::export($event),
            ]);
    }

    /**
     * "Önceki haftadan aktar": önceki etkinliğin onaylıları ve/veya devam etmek isteyenleri bu etkinliğe.
     */
    private function transferFromPrevious(Event $event): Action
    {
        $transfer = app(RegistrationTransfer::class);

        return Action::make('onceki-haftadan-aktar')
            ->label('Önceki haftadan aktar')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(static fn (): bool => Gate::allows('create', EventRegistration::class) && $event->availability()->requiresRegistration())
            ->fillForm(static fn (): array => [
                'source_event_id' => $transfer->defaultSourceFor($event)?->id,
                'scope' => RegistrationTransfer::SCOPE_BOTH,
                'approve' => true,
            ])
            ->schema([
                Select::make('source_event_id')
                    ->label('Kaynak etkinlik')
                    ->options(static fn (): array => RegistrationForm::eventOptions(except: $event->id))
                    ->searchable()
                    ->required(),
                Select::make('scope')
                    ->label('Aktarılacaklar')
                    ->options(RegistrationTransfer::SCOPES)
                    ->selectablePlaceholder(false)
                    ->required(),
                Toggle::make('approve')
                    ->label('Aktarılanları onayla')
                    ->helperText('Kontenjan dolunca kalanlar Yedek Liste’ye alınır. Bu etkinliğe zaten başvurmuş ve engellenen numaralar atlanır.'),
            ])
            ->extraAttributes(['data-test' => 'onceki-haftadan-aktar'])
            ->action(static function (array $data) use ($event, $transfer): void {
                $source = Event::query()->withTrashed()->find($data['source_event_id'] ?? null);

                if (! $source instanceof Event) {
                    Notification::make()->danger()->title('Kaynak etkinlik bulunamadı')->send();

                    return;
                }

                $scope = is_string($data['scope'] ?? null) ? $data['scope'] : RegistrationTransfer::SCOPE_BOTH;
                RegistrationActions::runTransfer($transfer->candidates($source, $scope), ['target_event_id' => $event->id, 'approve' => ($data['approve'] ?? false) === true]);
            });
    }

    private function event(): Event
    {
        $event = $this->getOwnerRecord();

        if (! $event instanceof Event) {
            throw new \LogicException('Başvurular yalnızca etkinlikte gösterilir.');
        }

        return $event;
    }

    /**
     * Özet satırı: "Onaylı 12 / 30 · Bekleyen 3 · Yedek 1 · Toplam 18".
     */
    private function summary(Event $event): string
    {
        $counts = $event->registrations()->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $count = static fn (RegistrationStatus $status): int => (int) ($counts[$status->value] ?? 0);

        return sprintf(
            'Onaylı %d / %s · Bekleyen %d · Yedek %d · Reddedilen %d · İptal %d · Toplam %d',
            $count(RegistrationStatus::Approved),
            $event->capacity === null ? 'sınırsız' : (string) $event->capacity,
            $count(RegistrationStatus::Pending),
            $count(RegistrationStatus::Waitlisted),
            $count(RegistrationStatus::Rejected),
            $count(RegistrationStatus::Cancelled),
            (int) $counts->sum(),
        );
    }
}
