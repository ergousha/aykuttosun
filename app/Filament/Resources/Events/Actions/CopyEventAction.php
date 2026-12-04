<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Actions;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Support\Events\EventCopier;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/**
 * "Sonraki haftaya kopyala" (İG §4.7.1 tekrarlayan etkinlik; K-D1-05): başlangıç varsayılan olarak bir hafta
 * sonra; kopya TASLAK açılır ve düzenleme sayfasına gidilir. Başvurular kopyalanmaz: yeni haftanın sayfasındaki
 * "Önceki haftadan aktar" ile taşınır.
 */
final class CopyEventAction
{
    public static function make(): Action
    {
        return Action::make('sonraki-haftaya-kopyala')
            ->label('Sonraki haftaya kopyala')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->visible(static fn (): bool => Gate::allows('create', Event::class))
            ->fillForm(static fn (Event $record): array => ['starts_at' => $record->starts_at->addWeek()])
            ->schema([
                DateTimePicker::make('starts_at')
                    ->label('Yeni başlangıç (İstanbul saati)')
                    ->seconds(false)
                    ->required(),
            ])
            ->modalDescription('Kopya taslak olarak açılır; mecra, kontenjan, onay biçimi ve katılımcılara özel bilgiler kopyalanır. Başvurular kopyalanmaz.')
            ->extraAttributes(['data-test' => 'etkinlik-kopyala'])
            ->action(static function (Event $record, array $data, Action $action): void {
                abort_unless(Gate::allows('create', Event::class), 403);
                $start = $data['starts_at'] ?? null;
                $copy = app(EventCopier::class)->copy($record, CarbonImmutable::parse(is_string($start) ? $start : $record->starts_at->addWeek()));

                Notification::make()
                    ->success()
                    ->title('Etkinlik kopyalandı (taslak)')
                    ->body($copy->isApiEmbeddedZoom()
                        ? 'Yeni haftanın Zoom toplantısını açmak için formu kaydedin veya "Zoom Toplantısı Oluştur" düğmesini kullanın.'
                        : null)
                    ->send();
                $action->redirect(EventResource::getUrl('edit', ['record' => $copy]));
            });
    }
}
