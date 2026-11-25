<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ApprovalMode;
use App\Domain\Events\ApprovalOutcome;
use App\Domain\Events\ConsentMethod;
use App\Domain\Events\EventSettings;
use App\Domain\Events\RegistrationClosure;
use App\Domain\Events\RegistrationResult;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStateMachine;
use App\Domain\Settings\Settings;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Page;
use App\Support\Http\Turnstile;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

/**
 * Ziyaretçinin katılım talebini kaydeder (İG §4.7.2, TG-APP-15; docs/kararlar.md K-D1-03). Sıra:
 *
 *   1. Bal küpü dolu → bot: kayıt açılmaz, ziyaretçiye "alındı" görünür (bot öğrenmesin).
 *   2. Bot doğrulaması (Cloudflare Turnstile; testlerde sahte sürücü).
 *   3. Form o arada kapandıysa (kontenjan, son başvuru, iptal, aydınlatma metni yayında değil) → Closed.
 *   4. Gösterilen onay metni sürümü hâlâ geçerli mi (TG-SEC-14) → değilse ConsentOutdated.
 *   5. Aynı etkinlik + aynı numara → Duplicate (asıl güvence veritabanının benzersiz indeksi, TG-DB-07).
 *   6. Engellenen numara → kayıt "Reddedildi" açılır (panelde görünür), ziyaretçiye "alındı" denir.
 *   7. Rıza (sürüm + zaman) başvuruyla aynı INSERT'te yazılır (ConsentRecorder).
 *   8. Otomatik onaylı etkinlikte onay CapacityGuard ile (yer yoksa Yedek Liste).
 *
 * Günlüğe yalnızca maskeli telefon ve kimlikler yazılır (TG-SEC-13); WhatsApp mesajı burada gönderilmez (D2).
 */
final readonly class VisitorRegistrar
{
    public const string BLOCKED_NOTE = 'Engellenenler listesindeki numara: talep otomatik reddedildi.';

    public function __construct(
        private CapacityGuard $capacity,
        private ConsentRecorder $consents,
        private Turnstile $turnstile,
        private Settings $settings,
        private LoggerInterface $log,
    ) {}

    /**
     * Formun gösterebileceği onay metni ve aydınlatma sayfası; ikisinden biri yoksa form açılmaz (TG-SEC-15:
     * aydınlatma metni yayında olmadan kişisel veri toplanmaz).
     */
    public function consentNotice(): ?ConsentNotice
    {
        $text = ConsentText::current();

        if (! $text instanceof ConsentText) {
            return null;
        }

        $page = $text->privacyPage;

        if (! $page instanceof Page || $page->trashed() || ! $page->isVisible()) {
            $page = Page::query()->visible()->where('slug', $this->settings->string(EventSettings::PRIVACY_PAGE_SLUG, EventSettings::PRIVACY_PAGE_DEFAULT_SLUG))->first();
        }

        if (! $page instanceof Page) {
            return null;
        }

        return new ConsentNotice($text->version, $text->checkbox_text, $page->path());
    }

    /**
     * Formun kapalı olma nedeni (etkinliğin kuralı); null ise açık. Aydınlatma metni yoksa da kapalıdır
     * (ayrı bilgilendirme: consentNotice() null).
     */
    public function closure(Event $event): ?RegistrationClosure
    {
        return $event->availability()->closure();
    }

    public function register(Event $event, RegistrationSubmission $submission, ?string $ip = null): RegistrationResult
    {
        if ($submission->honeypotFilled) {
            $this->log->info('Katılım talebi: bal küpü alanı dolu, kayıt açılmadı.', ['event_id' => $event->id]);

            return RegistrationResult::Received;
        }

        if (! $this->turnstile->verify($submission->botToken, $ip)) {
            return RegistrationResult::BotCheckFailed;
        }

        $notice = $this->consentNotice();

        if ($this->closure($event) instanceof RegistrationClosure || ! $notice instanceof ConsentNotice) {
            return RegistrationResult::Closed;
        }

        $text = ConsentText::current();

        if (! $text instanceof ConsentText || $text->version !== $submission->consentVersion) {
            return RegistrationResult::ConsentOutdated;
        }

        if (EventRegistration::query()->forPhone($event->id, $submission->phone)->exists()) {
            return RegistrationResult::Duplicate;
        }

        $blocked = BlockedNumber::isBlocked($submission->phone);
        $registration = new EventRegistration([
            'event_id' => $event->id,
            'full_name' => $submission->fullName,
            'phone_e164' => $submission->phone->e164(),
            'email' => $submission->email,
            'city' => $submission->city,
            'note' => $submission->note,
            'wants_continuation' => $event->offers_continuation && $submission->wantsContinuation,
            'status' => RegistrationStateMachine::initialStatus($blocked),
            'source' => RegistrationSource::Form,
            'decision_note' => $blocked ? self::BLOCKED_NOTE : null,
        ]);
        $this->consents->record($registration, $text, ConsentMethod::Form);

        try {
            $registration->save();
        } catch (UniqueConstraintViolationException) {
            // Aynı anda gelen iki gönderimden ikincisi (ön denetimi birlikte geçtiler): veritabanı reddetti.
            return RegistrationResult::Duplicate;
        }

        $result = RegistrationResult::Received;

        if (! $blocked && $event->approval_mode === ApprovalMode::Automatic) {
            $result = match ($this->capacity->approve($registration)) {
                ApprovalOutcome::Approved => RegistrationResult::Approved,
                ApprovalOutcome::Waitlisted => RegistrationResult::Waitlisted,
                ApprovalOutcome::Unchanged => RegistrationResult::Received,
            };
        }

        $this->log->info('Katılım talebi alındı.', [
            'event_id' => $event->id,
            'registration_id' => $registration->id,
            'phone' => $registration->maskedPhone(),
            'status' => $registration->status->value,
            'blocked' => $blocked,
        ]);

        return $blocked ? RegistrationResult::Received : $result;
    }
}
