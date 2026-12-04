<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\BlockedEmail;
use App\Models\Member;
use App\Support\Members\MemberAnonymizer;
use App\Support\Members\MemberDataExport;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Üye yönetimi işlemleri (#64): engelleme/açma (Editör ve Admin, audit_logs), KVKK JSON dışa aktarma ve
 * anonimleştirme (yalnızca Admin, audit_logs).
 */
final class MemberActions
{
    public static function block(): Action
    {
        return Action::make('uye-engelle')
            ->label('Engelle')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->authorize(static fn (Member $record): bool => Gate::allows('toggleBlock', $record) && $record->canSignIn())
            ->visible(static fn (Member $record): bool => Gate::allows('toggleBlock', $record) && $record->canSignIn())
            ->modalHeading('Üye engellensin mi?')
            ->modalDescription('Üyenin açık oturumları hemen kapatılır ve siteye yeniden giriş yapamaz.')
            ->schema([
                TextInput::make('reason')
                    ->label('Engelleme nedeni (yalnızca panelde görünür)')
                    ->maxLength(255),
                Checkbox::make('block_email')
                    ->label('E-posta adresini Engellenen E-postalar listesine de ekle')
                    ->default(true),
            ])
            ->extraAttributes(['data-test' => 'uye-engelle'])
            ->action(static function (Member $record, array $data): void {
                abort_unless(Gate::allows('toggleBlock', $record), 403);

                $reason = is_string($data['reason'] ?? null) ? trim($data['reason']) : '';
                $record->update([
                    'is_active' => false,
                    'blocked_at' => Carbon::now(),
                    'block_reason' => $reason === '' ? null : $reason,
                ]);

                if (($data['block_email'] ?? false) === true && is_string($record->email) && $record->email !== '') {
                    BlockedEmail::query()->firstOrCreate(
                        ['email' => $record->email],
                        ['reason' => $reason === '' ? null : $reason],
                    );
                }

                Notification::make()->success()->title('Üye engellendi ve açık oturumları kapatıldı.')->send();
            });
    }

    public static function unblock(): Action
    {
        return Action::make('uye-engeli-kaldir')
            ->label('Etkinleştir')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize(static fn (Member $record): bool => Gate::allows('toggleBlock', $record) && ! $record->canSignIn())
            ->visible(static fn (Member $record): bool => Gate::allows('toggleBlock', $record) && ! $record->canSignIn())
            ->requiresConfirmation()
            ->modalHeading('Üye yeniden etkinleştirilsin mi?')
            ->modalDescription('Üye hesabı yeniden etkinleştirilir. E-posta adresi Engellenen E-postalar listesindeyse oradan da çıkarılır.')
            ->extraAttributes(['data-test' => 'uye-etkinlestir'])
            ->action(static function (Member $record): void {
                abort_unless(Gate::allows('toggleBlock', $record), 403);

                $record->update([
                    'is_active' => true,
                    'blocked_at' => null,
                    'block_reason' => null,
                ]);

                if (is_string($record->email) && $record->email !== '') {
                    BlockedEmail::query()->where('email', $record->email)->get()->each->delete();
                }

                Notification::make()->success()->title('Üye yeniden etkinleştirildi.')->send();
            });
    }

    public static function export(): Action
    {
        return Action::make('verisini-disari-aktar')
            ->label('Verisini dışa aktar (JSON)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize(static fn (Member $record): bool => Gate::allows('exportData', $record))
            ->visible(static fn (Member $record): bool => Gate::allows('exportData', $record))
            ->extraAttributes(['data-test' => 'uye-disari-aktar'])
            ->action(static function (Member $record): StreamedResponse {
                abort_unless(Gate::allows('exportData', $record), 403);
                $exporter = app(MemberDataExport::class);
                $json = $exporter->json($record);
                app(AuditLogger::class)->log(AuditAction::Export, $record, ['scope' => 'uye', 'format' => 'json']);

                return response()->streamDownload(static function () use ($json): void {
                    echo $json;
                }, MemberDataExport::filename($record), ['Content-Type' => 'application/json; charset=utf-8']);
            });
    }

    public static function erase(): Action
    {
        return Action::make('verisini-sil')
            ->label('Verisini sil (anonimleştir)')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->authorize(static fn (Member $record): bool => Gate::allows('erase', $record))
            ->visible(static fn (Member $record): bool => Gate::allows('erase', $record))
            ->requiresConfirmation()
            ->modalHeading('Üyenin kişisel verisi kalıcı olarak silinsin mi?')
            ->modalDescription('Ad soyad, e-posta, şehir, telefon ve iki adımlı doğrulama bilgileri kalıcı olarak silinir (anonimleştirme) ve tüm oturumları kapatılır. Bu işlem geri alınamaz.')
            ->modalSubmitActionLabel('Kalıcı olarak sil')
            ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'uye-verisini-sil-onay']))
            ->extraAttributes(['data-test' => 'uye-verisini-sil'])
            ->action(static function (Member $record): void {
                abort_unless(Gate::allows('erase', $record), 403);
                app(MemberAnonymizer::class)->anonymize($record);
                app(AuditLogger::class)->log(AuditAction::Anonymize, $record, ['scope' => 'uye']);

                Notification::make()->success()->title('Üyenin kişisel verisi silindi (anonimleştirildi).')->send();
            });
    }
}
