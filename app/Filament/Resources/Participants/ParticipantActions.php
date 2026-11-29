<?php

declare(strict_types=1);

namespace App\Filament\Resources\Participants;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\Participant;
use App\Support\Events\ParticipantAnonymizer;
use App\Support\Events\ParticipantDataExport;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin'in kişisel veri işlemleri (TG-SEC-15; KVKK erişim ve silme hakkı; docs/kararlar.md K-D1-08):
 *   - "Verisini dışa aktar": kişinin bütün verisi JSON (ParticipantDataExport);
 *   - "Verisini sil": hemen anonimleştirme (ParticipantAnonymizer; ad, telefon, e-posta, şehir, not silinir, sayısal
 *     özet kalır; D2'nin gönderim kayıtları ParticipantAnonymized olayıyla temizlenir).
 * Yalnızca etkin Admin ve anonim olmayan kişi (ParticipantPolicy::exportData / erase); her ikisi denetim kaydına
 * yazılır (değer değil, hedef ve sayı).
 */
final class ParticipantActions
{
    public static function export(): Action
    {
        return Action::make('verisini-disari-aktar')
            ->label('Verisini dışa aktar (JSON)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize(static fn (Participant $record): bool => Gate::allows('exportData', $record))
            ->visible(static fn (Participant $record): bool => Gate::allows('exportData', $record))
            ->extraAttributes(['data-test' => 'katilimci-disari-aktar'])
            ->action(static function (Participant $record): StreamedResponse {
                abort_unless(Gate::allows('exportData', $record), 403);
                $exporter = app(ParticipantDataExport::class);
                $json = $exporter->json($record);
                app(AuditLogger::class)->log(AuditAction::Export, $record, ['scope' => 'katilimci', 'count' => $record->registrations()->count(), 'format' => 'json']);

                return response()->streamDownload(static function () use ($json): void {
                    echo $json;
                }, ParticipantDataExport::filename($record), ['Content-Type' => 'application/json; charset=utf-8']);
            });
    }

    public static function erase(): Action
    {
        return Action::make('verisini-sil')
            ->label('Verisini sil')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->authorize(static fn (Participant $record): bool => Gate::allows('erase', $record))
            ->visible(static fn (Participant $record): bool => Gate::allows('erase', $record))
            ->requiresConfirmation()
            ->modalHeading('Katılımcının kişisel verisi silinsin mi?')
            ->modalDescription('Ad, telefon ve e-posta ile bütün başvurularındaki şehir, not ve karar notu kalıcı olarak silinir (anonimleştirme). Başvuru sayıları ve durumları istatistik için kalır. Bu işlem geri alınamaz.')
            ->modalSubmitActionLabel('Kalıcı olarak sil')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'katilimci-verisini-sil-onay']))
            ->extraAttributes(['data-test' => 'katilimci-verisini-sil'])
            ->action(static function (Participant $record): void {
                abort_unless(Gate::allows('erase', $record), 403);
                $count = $record->registrations()->count();
                app(ParticipantAnonymizer::class)->anonymize($record);
                app(AuditLogger::class)->log(AuditAction::Anonymize, $record, ['scope' => 'katilimci', 'count' => $count]);

                Notification::make()->success()->title('Katılımcının kişisel verisi silindi')->send();
            });
    }
}
