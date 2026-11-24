<?php

declare(strict_types=1);

namespace App\Filament\Resources\DailyWisdomEntries\Pages;

use App\Domain\DailyWisdom\WisdomDate;
use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Resources\DailyWisdomEntries\DailyWisdomEntryResource;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use App\Support\DailyWisdom\DailyWisdom;
use App\Support\DailyWisdom\WisdomCalendar;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

class ListDailyWisdomEntries extends ListRecords
{
    #[\Override]
    protected static string $resource = DailyWisdomEntryResource::class;

    /**
     * Bugün ana sayfada ne görünüyor (takvim çözümleyicisinin sonucu ve kaynağı).
     */
    public function getSubheading(): string|Htmlable|null
    {
        $wisdom = app(DailyWisdom::class)->forDate();
        $parts = [];

        foreach (WisdomKind::cases() as $kind) {
            $pick = $wisdom->resolved->for($kind);
            $parts[] = $kind->label().': '.($pick === null ? 'yok' : mb_strtolower($pick->origin->label(), 'UTF-8'));
        }

        return 'Bugün ('.Carbon::parse($wisdom->resolved->date)->format('d.m.Y').') ana sayfada — '.implode(' · ', $parts).'.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), $this->planAction()];
    }

    private function planAction(): Action
    {
        return Action::make('plan')
            ->label('Toplu planla')
            ->icon(Heroicon::OutlinedCalendarDateRange)
            ->color('gray')
            ->modalHeading('Haftalık / aylık planlama')
            ->modalDescription('Seçtiğiniz kayıtlar, başlangıç gününden itibaren seçim sırasıyla ardışık günlere atanır.')
            ->modalSubmitActionLabel('Planla')
            ->authorize('create')
            ->schema([
                Select::make('kind')
                    ->label('Ne planlanacak')
                    ->options([WisdomKind::Verse->value => 'Âyet', WisdomKind::Hadith->value => 'Hadis', WisdomKind::Saying->value => 'Söz'])
                    ->default(WisdomKind::Saying->value)
                    ->required()
                    ->live()
                    ->afterStateUpdated(static fn (Set $set): mixed => $set('ids', [])),
                DatePicker::make('start')
                    ->label('Başlangıç günü')
                    ->required()
                    ->native(false)
                    ->displayFormat('d.m.Y')
                    ->default(static fn (): string => WisdomDate::addDays(app(DailyWisdom::class)->today(), 1)),
                Select::make('days')
                    ->label('Süre')
                    ->options([7 => '1 hafta (7 gün)', 14 => '2 hafta', 30 => '1 ay (30 gün)', 31 => '31 gün'])
                    ->default(7)
                    ->required(),
                Select::make('ids')
                    ->label('Kayıtlar (seçim sırasıyla)')
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->options(static fn (Get $get): array => self::options(WisdomKind::tryFrom((string) $get('kind')) ?? WisdomKind::Saying))
                    ->helperText('Taslak kayıtlar da seçilebilir; ana sayfada yalnızca o gün yayında olanlar görünür.'),
                Toggle::make('overwrite')
                    ->label('Dolu günlerin üzerine yaz')
                    ->helperText('Kapalıyken ataması olan günler atlanır.')
                    ->default(false),
            ])
            ->action(static function (array $data): void {
                $kind = WisdomKind::from((string) $data['kind']);
                $ids = array_values(array_map(intval(...), (array) $data['ids']));
                $written = app(WisdomCalendar::class)->plan(
                    $kind,
                    $ids,
                    Carbon::parse((string) $data['start'])->format(WisdomDate::FORMAT),
                    (int) $data['days'],
                    (bool) ($data['overwrite'] ?? false),
                );

                Notification::make()->success()->title($written.' gün planlandı')->send();
            })
            ->extraAttributes(['data-test' => 'takvim-toplu-planla']);
    }

    /**
     * @return array<int, string>
     */
    private static function options(WisdomKind $kind): array
    {
        $query = match ($kind) {
            WisdomKind::Verse => Verse::query(),
            WisdomKind::Hadith => Hadith::query(),
            WisdomKind::Saying => Saying::query(),
        };

        $options = [];

        foreach ($query->whereIn('status', [ContentStatus::Published->value, ContentStatus::Scheduled->value, ContentStatus::Draft->value])->orderByDesc('id')->limit(500)->get() as $record) {
            $label = match (true) {
                $record instanceof Verse => $record->source_label.' — '.str($record->text)->limit(60),
                $record instanceof Hadith => str($record->text)->limit(80)->toString(),
                default => str($record->text)->limit(90)->toString(),
            };
            $options[(int) $record->getKey()] = $label;
        }

        return $options;
    }
}
