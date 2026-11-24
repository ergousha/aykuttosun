<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Pdf\PdfDraft;
use App\Domain\Pdf\PdfDrafter;
use App\Domain\Pdf\PdfDraftFailed;
use App\Domain\Publishing\ContentStatus;
use App\Models\Contracts\DraftableFromPdf;
use App\Models\Media;
use App\Models\User;
use App\Support\Content\ContentModels;
use App\Support\Media\MediaUploader;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * PDF'ten taslak (TG-APP-09, İG §4.2 / §4.5, K-C0-09). database kuyruğunda çalışır; zamanlayıcı kuyruğu her
 * dakika boşaltır (K-AD-01). Akış:
 *   1. Medya PDF ve yayımlanmış (işleniyorsa 30 sn sonra yeniden denenir).
 *   2. PdfDrafter metni bloklara ayırır (şifreli/metinsiz/bozuk PDF → Türkçe hata bildirimi).
 *   3. Hedef model (ContentType → DraftableFromPdf) kaydı oluşturur (model PdfDraftFailed ile reddedebilir, ör. çok
 *      uzun makale); durum HER ZAMAN Taslak'a zorlanır,
 *      istenirse PDF kayda "pdf" rolüyle bağlanır. Kayıt isteği yapan kullanıcı adına yazılır (created_by,
 *      sürüm ve denetim kaydı).
 *   4. Kullanıcıya panel bildirimi: "Taslağı aç" bağlantısı (kaynağın düzenleme sayfası) veya hata nedeni.
 */
#[Timeout(55)]
#[Tries(5)]
final class CreateDraftFromPdf implements ShouldQueue
{
    use Queueable;

    /** İşlenmekte olan PDF için yeniden deneme aralığı (sn). */
    public const int RETRY_SECONDS = 30;

    /**
     * @param  array<string, mixed>  $options  modele aynen geçer; "attach_pdf" => true PDF'i kayda bağlar
     */
    public function __construct(
        public readonly ContentType $type,
        public readonly int $mediaId,
        public readonly int $userId,
        public readonly array $options = [],
    ) {}

    public function handle(ContentModels $models, PdfDrafter $drafter): void
    {
        $user = User::query()->find($this->userId);

        if (! $user instanceof User) {
            return;
        }

        $class = $models->classFor($this->type);

        if ($class === null || ! is_subclass_of($class, DraftableFromPdf::class)) {
            $this->notifyFailure($user, $this->type->label().' için PDF\'ten taslak oluşturulamıyor.');

            return;
        }

        $media = Media::query()->find($this->mediaId);

        if (! $media instanceof Media || ! $media->isPdf() || $media->status === MediaStatus::Failed) {
            $this->notifyFailure($user, 'Seçilen PDF bulunamadı veya işlenemedi.');

            return;
        }

        if ($media->status !== MediaStatus::Ready) {
            $this->release(self::RETRY_SECONDS);

            return;
        }

        try {
            $draft = $drafter->fromFile(Storage::disk($media->disk)->path($media->path), MediaUploader::titleFromName($media->original_name));
        } catch (PdfDraftFailed $exception) {
            $this->notifyFailure($user, $exception->getMessage());

            return;
        }

        $previousUser = Auth::user();
        Auth::setUser($user);

        try {
            $record = DB::transaction(fn (): Model => $this->createRecord($class, $draft, $media, $user));
        } catch (PdfDraftFailed $exception) {
            // Hedef tür taslağı kabul etmedi (ör. makale için çok uzun PDF, K-CD-11).
            $this->notifyFailure($user, $exception->getMessage());

            return;
        } finally {
            $previousUser instanceof User ? Auth::setUser($previousUser) : Auth::forgetUser();
        }

        $this->notifySuccess($user, $record, $draft);
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception instanceof Throwable) {
            Log::error('PDF\'ten taslak oluşturulamadı.', ['media_id' => $this->mediaId, 'type' => $this->type->value, 'exception' => $exception]);
        }

        $user = User::query()->find($this->userId);

        if ($user instanceof User) {
            $this->notifyFailure($user, 'Beklenmeyen bir hata oluştu. Lütfen tekrar deneyin; sorun sürerse yöneticiye bildirin.');
        }
    }

    /**
     * @param  class-string<DraftableFromPdf&Model>  $class
     */
    private function createRecord(string $class, PdfDraft $draft, Media $media, User $user): Model
    {
        $record = $class::createDraftFromPdf($draft, $media, $user, $this->options);

        // TG-APP-09: PDF'ten gelen içerik asla doğrudan yayınlanmaz; yayın tarihi editör yayınlarken belirlenir.
        if ($record->getAttribute('status') !== ContentStatus::Draft && method_exists($record, 'transitionTo')) {
            $record->transitionTo(ContentStatus::Draft);
            $record->setAttribute('published_at', null);
            $record->save();
        }

        if (($this->options['attach_pdf'] ?? false) === true && method_exists($record, 'syncMedia')) {
            $record->syncMedia(MediaRole::Pdf, $media);
        }

        return $record;
    }

    private function notifySuccess(User $user, Model $record, PdfDraft $draft): void
    {
        $url = self::editUrl($record);
        $body = $draft->warnings === []
            ? 'PDF\'ten aktarılan taslağı gözden geçirip yayınlayabilirsiniz.'
            : implode(' ', $draft->warnings);

        $notification = Notification::make()
            ->success()
            ->title('Taslak hazır: '.$draft->title)
            ->body($body);

        if ($url !== null) {
            $notification->actions([
                Action::make('open')->label('Taslağı aç')->url($url)->markAsRead(),
            ]);
        }

        $notification->sendToDatabase($user);
    }

    private function notifyFailure(User $user, string $reason): void
    {
        Notification::make()
            ->danger()
            ->title('PDF\'ten taslak oluşturulamadı')
            ->body($reason)
            ->sendToDatabase($user);
    }

    /**
     * Kaydın panel düzenleme adresi (modülün Filament kaynağından); kaynak yoksa null.
     */
    public static function editUrl(Model $record): ?string
    {
        try {
            $resource = Filament::getPanel('panel')?->getModelResource($record);

            return $resource === null ? null : $resource::getUrl('edit', ['record' => $record], panel: 'panel');
        } catch (Throwable) {
            return null;
        }
    }
}
