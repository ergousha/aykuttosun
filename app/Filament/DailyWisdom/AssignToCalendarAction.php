<?php

declare(strict_types=1);

namespace App\Filament\DailyWisdom;

use App\Domain\DailyWisdom\WisdomKind;
use App\Models\DailyWisdomEntry;
use App\Models\User;
use App\Support\DailyWisdom\DailyWisdom;
use App\Support\DailyWisdom\WisdomCalendar;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kayıt işlemi: âyeti / hadisi / sözü günlük hikmet takviminde bir güne atar (bugün varsayılan). Sözler
 * ekranında "Günün Sözü Olarak Ata" (İG §4.4). Yetki: takvim satırı oluşturma/düzenleme (DailyWisdomEntryPolicy).
 * Kayıt o gün yayında değilse ana sayfa atamayı yok sayar (CalendarResolver); bildirim bunu söyler.
 */
final class AssignToCalendarAction
{
    public static function make(WisdomKind $kind, ?string $name = null): Action
    {
        $label = match ($kind) {
            WisdomKind::Saying => 'Günün Sözü Olarak Ata',
            WisdomKind::Verse => 'Günün Âyeti Olarak Ata',
            WisdomKind::Hadith => 'Günün Hadisi Olarak Ata',
        };

        return Action::make($name ?? 'assignToCalendar')
            ->label($label)
            ->icon(Heroicon::OutlinedCalendarDays)
            ->color('gray')
            ->modalHeading($label)
            ->modalDescription('Seçilen gün ana sayfada bu kayıt gösterilir. O günün başka bir ataması varsa yerini alır.')
            ->modalSubmitActionLabel('Ata')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'takvim-ata-onay']))
            ->authorize(static function (): bool {
                $user = auth()->user();

                return $user instanceof User && $user->can('create', DailyWisdomEntry::class) && $user->can('update', new DailyWisdomEntry);
            })
            ->hidden(static fn (Model $record): bool => method_exists($record, 'trashed') && $record->trashed())
            ->schema([
                DatePicker::make('date')
                    ->label('Gün')
                    ->required()
                    ->native(false)
                    ->displayFormat('d.m.Y')
                    ->default(static fn (): string => app(DailyWisdom::class)->today())
                    ->extraInputAttributes(['data-test' => 'takvim-gunu']),
            ])
            ->action(static function (Model $record, array $data) use ($kind): void {
                $date = Carbon::parse((string) $data['date'])->format('Y-m-d');
                app(WisdomCalendar::class)->assign($kind, (int) $record->getKey(), $date);

                $notification = Notification::make()
                    ->success()
                    ->title(Carbon::parse($date)->format('d.m.Y').' için '.mb_strtolower($kind->label(), 'UTF-8').' olarak atandı');

                if (method_exists($record, 'isVisible') && ! $record->isVisible()) {
                    $notification->warning()->body('Kayıt henüz yayında değil; o gün yayında olmazsa ana sayfa bu atamayı yok sayar.');
                }

                $notification->send();
            })
            ->extraAttributes(['data-test' => $kind === WisdomKind::Saying ? 'gunun-sozu-ata' : 'takvime-ata']);
    }
}
