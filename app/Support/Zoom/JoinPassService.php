<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Domain\Events\EventMedium;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Events\ZoomAccess;
use App\Domain\Zoom\SdkSignatureGenerator;
use App\Domain\Zoom\SyntheticEmail;
use App\Domain\Zoom\ZoomJoinWindow;
use App\Domain\Zoom\ZoomMode;
use App\Exceptions\JoinPassConflictException;
use App\Exceptions\JoinPassUnavailableException;
use App\Exceptions\ZoomException;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\EventRegistration;
use App\Models\Member;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Cache\Repository as ConcreteCacheRepository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Katılım geçiş hakkı ve gömülü Zoom oturumu yaşam döngüsü (#66, Epic #41).
 *
 * - `roomState()` salt okunurdur; GET isteğinde ASLA geçiş hakkı oluşturmaz veya tüketmez.
 * - `claimAndIssueSession()` onaylı başvuru başına idempotenttir: üye odaya gerçekten katılmadığı
 *   (`joined_at IS NULL`) ve erişimi iptal edilmediği (`revoked_at IS NULL`) sürece saklı `zoom_join_url`/`tk`
 *   bilgisini yeniden kullanarak (Zoom'un günlük 3 registrant çağrısı sınırına takılmadan) taze HS256 SDK JWT üretir.
 *   Kesin tek-kullanım kilidi `joined_at` (webhook) veya `revoked_at` üzerinden uygulanır.
 */
final readonly class JoinPassService
{
    private const int REGISTRANT_LOCK_SECONDS = 15;

    private const int REGISTRANT_LOCK_WAIT_SECONDS = 10;

    public function __construct(
        private ZoomConfig $config,
        private ZoomClient $client,
        private SdkSignatureGenerator $signatures,
        private CacheRepository $cache,
    ) {}

    /**
     * GET /etkinlikler/tevhidhane/{slug}/katil için salt okunur oda durumu (asla hak tüketmez).
     */
    public function roomState(
        Event $event,
        Member $member,
        ?string $userAgent = null,
        ?DateTimeInterface $now = null,
    ): ZoomRoomState {
        $now ??= Carbon::now();
        $windowMinutes = $this->config->joinWindowMinutes();
        $schedule = $event->eventSchedule();
        $opensAt = ZoomJoinWindow::opensAt($schedule, $windowMinutes);
        $inApp = ZoomJoinWindow::isInAppBrowser($userAgent);

        if ($event->isCancelled()) {
            return new ZoomRoomState(ZoomRoomState::CANCELLED, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
        }

        if ($schedule->isOver($now)) {
            return new ZoomRoomState(ZoomRoomState::ENDED, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
        }

        if ($event->medium !== EventMedium::Zoom) {
            return new ZoomRoomState(ZoomRoomState::NOT_ZOOM, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
        }

        $registration = $this->approvedRegistration($event, $member);

        if (! $registration instanceof EventRegistration) {
            return new ZoomRoomState(ZoomRoomState::NOT_APPROVED, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
        }

        $windowState = ZoomJoinWindow::state($schedule, false, $windowMinutes, $now);

        if ($windowState === ZoomJoinWindow::STATE_EARLY) {
            return new ZoomRoomState(
                status: ZoomRoomState::EARLY,
                mode: $event->zoom_mode,
                joinWindowMinutes: $windowMinutes,
                opensAt: $opensAt,
                secondsUntilOpen: ZoomJoinWindow::secondsUntilOpen($schedule, $windowMinutes, $now),
                inAppBrowser: $inApp,
            );
        }

        if ($event->zoom_mode === ZoomMode::ManualShared) {
            $access = $event->zoomAccess();

            if (! $access instanceof ZoomAccess) {
                return new ZoomRoomState(ZoomRoomState::UNAVAILABLE, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
            }

            return new ZoomRoomState(
                status: ZoomRoomState::MANUAL_READY,
                mode: $event->zoom_mode,
                joinWindowMinutes: $windowMinutes,
                opensAt: $opensAt,
                manualLink: $access->url,
                manualMeetingLabel: $access->meetingId,
                manualSecretLabel: $access->passcode,
                noteText: $event->joining_note,
                inAppBrowser: $inApp,
            );
        }

        $pass = EventJoinPass::query()->where('event_registration_id', $registration->id)->first();

        if ($pass instanceof EventJoinPass) {
            if ($pass->isRevoked()) {
                return new ZoomRoomState(ZoomRoomState::REVOKED, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
            }

            if ($pass->isLocked()) {
                return new ZoomRoomState(ZoomRoomState::LOCKED, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
            }
        }

        if (! $this->isEmbeddedReady($event)) {
            return new ZoomRoomState(ZoomRoomState::UNAVAILABLE, $event->zoom_mode, $windowMinutes, $opensAt, inAppBrowser: $inApp);
        }

        return new ZoomRoomState(
            status: ZoomRoomState::READY,
            mode: $event->zoom_mode,
            joinWindowMinutes: $windowMinutes,
            opensAt: $opensAt,
            noteText: $event->joining_note,
            inAppBrowser: $inApp,
        );
    }

    /**
     * POST /etkinlikler/tevhidhane/{slug}/katil/oturum: idempotent JIT Zoom Registrant + taze HS256 SDK JWT.
     *
     * @throws JoinPassConflictException
     * @throws JoinPassUnavailableException
     */
    public function claimAndIssueSession(Event $event, Member $member, ?DateTimeInterface $now = null): ZoomSessionPayload
    {
        $nowUtc = CarbonImmutable::instance($now ?? Carbon::now())->utc();
        $windowMinutes = $this->config->joinWindowMinutes();
        $schedule = $event->eventSchedule();

        if ($event->isCancelled()) {
            throw new JoinPassUnavailableException('Bu etkinlik iptal edilmiştir.', 422);
        }

        if ($schedule->isOver($nowUtc)) {
            throw new JoinPassUnavailableException('Bu etkinlik sona ermiştir.', 422);
        }

        if (! $event->isApiEmbeddedZoom()) {
            throw new JoinPassUnavailableException('Bu etkinlik site içi gömülü oda kipinde değildir.', 422);
        }

        $registration = $this->approvedRegistration($event, $member);

        if (! $registration instanceof EventRegistration) {
            throw new JoinPassUnavailableException('Bu odaya yalnızca başvurusu onaylanan üyeler katılabilir.', 403);
        }

        if (! ZoomJoinWindow::isOpen($schedule, false, $windowMinutes, $nowUtc)) {
            throw new JoinPassUnavailableException("Toplantı odası etkinlikten {$windowMinutes} dakika önce açılacaktır.", 422);
        }

        if (! $this->isEmbeddedReady($event)) {
            throw new JoinPassUnavailableException('Zoom toplantı odası henüz hazır değil. Lütfen kısa bir süre sonra tekrar deneyin.', 503);
        }

        $pass = $this->resolveActivePass($event, $registration, $member);
        $meetingNumber = SdkSignatureGenerator::normalizeMeetingNumber((string) $event->zoom_external_id);
        $displayName = trim((string) $member->full_name);

        if ($displayName === '') {
            $displayName = 'Katılımcı';
        }

        try {
            $tk = $this->ensureRegistrantToken($pass, $meetingNumber, $displayName, $nowUtc);

            $signature = $this->signatures->generate(
                sdkClientId: $this->config->sdkClientId(),
                sdkClientSecret: $this->config->sdkClientSecret(),
                meetingNumber: $meetingNumber,
                role: SdkSignatureGenerator::ROLE_ATTENDEE,
                now: $nowUtc,
            );
        } catch (ZoomException|InvalidArgumentException|JsonException $exception) {
            report($exception);

            throw new JoinPassUnavailableException('Toplantı oturumu başlatılamadı. Lütfen kısa bir süre sonra tekrar deneyin.', 503);
        }

        return new ZoomSessionPayload(
            signature: $signature,
            sdkKey: $this->config->sdkClientId(),
            meetingNumber: $meetingNumber,
            passcode: (string) ($event->zoom_passcode ?? ''),
            tk: $tk,
            userName: $displayName,
            userEmail: $pass->synthetic_email,
        );
    }

    /**
     * Moderatör/Admin "Giriş Hakkını Sıfırla" aksiyonu (#67):
     * Zoom API üzerinde registrant durumunu `approve` yapar, kilit/iptali kaldırır ve `reset_count` artırır.
     * Mevcut `zoom_registrant_id` / `zoom_join_url` korunur (Zoom'un günlük 3 registrant çağrısı sınırına takılmamak için).
     *
     * @throws ZoomException
     */
    public function resetPass(EventJoinPass $pass): EventJoinPass
    {
        $this->syncRemoteRegistrantStatus($pass, 'approve');

        $pass->forceFill([
            'claimed_at' => null,
            'joined_at' => null,
            'left_at' => null,
            'is_in_meeting' => false,
            'revoked_at' => null,
            'reset_count' => $pass->reset_count + 1,
        ])->save();

        return $pass;
    }

    /**
     * Moderatör/Admin "Erişimi İptal Et" aksiyonu (#67):
     * Zoom API üzerinde registrant durumunu `deny` yapar ve `revoked_at` yazar.
     * `is_in_meeting` alanına dokunmaz; hâlihazırda odada olan katılımcının çıkış durumu
     * gerçek `meeting.participant_left` / `meeting.ended` webhook olaylarıyla güncellenir.
     *
     * @throws ZoomException
     */
    public function revokePass(EventJoinPass $pass, ?DateTimeInterface $now = null): EventJoinPass
    {
        $this->syncRemoteRegistrantStatus($pass, 'deny');

        $pass->forceFill([
            'revoked_at' => CarbonImmutable::instance($now ?? Carbon::now())->utc(),
        ])->save();

        return $pass;
    }

    /**
     * Onaylı üye başvurusunun oda erişimini iptal eder (henüz geçiş hakkı satırı yoksa iptal edilmiş olarak oluşturur).
     *
     * @throws JoinPassUnavailableException
     * @throws ZoomException
     */
    public function revokeForRegistration(EventRegistration $registration, ?DateTimeInterface $now = null): EventJoinPass
    {
        $pass = $registration->joinPass;

        if (! $pass instanceof EventJoinPass) {
            $event = $registration->event;
            $member = $registration->member;

            if (! $event instanceof Event || ! $member instanceof Member) {
                throw new JoinPassUnavailableException('Bu başvuru için oda erişimi iptal edilemez.', 422);
            }

            $pass = DB::transaction(fn (): EventJoinPass => $this->findOrCreatePass($event, $registration, $member));
        }

        return $this->revokePass($pass, $now);
    }

    /**
     * @param  'approve'|'deny'  $action
     *
     * @throws ZoomException
     */
    private function syncRemoteRegistrantStatus(EventJoinPass $pass, string $action): void
    {
        if (! $this->config->isEnabled() || ! $this->config->hasOAuthCredentials()) {
            return;
        }

        $registrantId = is_string($pass->zoom_registrant_id) ? trim($pass->zoom_registrant_id) : '';

        if ($registrantId === '') {
            return;
        }

        $event = $pass->event;

        if (! $event instanceof Event || ! $event->isApiEmbeddedZoom() || ! is_string($event->zoom_external_id)) {
            return;
        }

        $meetingNumber = SdkSignatureGenerator::normalizeMeetingNumber($event->zoom_external_id);

        if ($meetingNumber === '') {
            return;
        }

        $this->client->updateRegistrantStatus(
            meetingId: $meetingNumber,
            registrantId: $registrantId,
            syntheticEmail: $pass->synthetic_email,
            action: $action,
        );
    }

    private function approvedRegistration(Event $event, Member $member): ?EventRegistration
    {
        return EventRegistration::query()
            ->forMember($event->id, $member->id)
            ->where('status', RegistrationStatus::Approved->value)
            ->whereNull('anonymized_at')
            ->first();
    }

    private function isEmbeddedReady(Event $event): bool
    {
        return $this->config->isFullyConfigured()
            && is_string($event->zoom_external_id)
            && SdkSignatureGenerator::normalizeMeetingNumber($event->zoom_external_id) !== '';
    }

    private function resolveActivePass(
        Event $event,
        EventRegistration $registration,
        Member $member,
    ): EventJoinPass {
        return DB::transaction(function () use ($event, $registration, $member): EventJoinPass {
            $pass = $this->findOrCreatePass($event, $registration, $member);

            $stillApproved = EventRegistration::query()
                ->whereKey($registration->id)
                ->where('status', RegistrationStatus::Approved->value)
                ->whereNull('anonymized_at')
                ->exists();

            if (! $stillApproved) {
                throw new JoinPassUnavailableException('Bu odaya yalnızca başvurusu onaylanan üyeler katılabilir.', 403);
            }

            $this->assertPassCanIssue($pass);

            return $pass;
        });
    }

    private function assertPassCanIssue(EventJoinPass $pass): void
    {
        if ($pass->isRevoked()) {
            throw JoinPassConflictException::revoked();
        }

        if ($pass->isLocked()) {
            throw JoinPassConflictException::alreadyClaimed();
        }
    }

    private function ensureRegistrantToken(
        EventJoinPass $pass,
        string $meetingNumber,
        string $displayName,
        CarbonImmutable $nowUtc,
    ): string {
        $existingTk = ZoomJoinWindow::extractTk($pass->zoom_join_url);

        if ($existingTk !== null && is_string($pass->zoom_registrant_id) && $pass->zoom_registrant_id !== '') {
            if ($pass->claimed_at === null) {
                $pass->forceFill(['claimed_at' => $nowUtc])->save();
            }

            return $existingTk;
        }

        return $this->withRegistrantLock($pass->event_registration_id, function () use ($pass, $meetingNumber, $displayName, $nowUtc): string {
            $fresh = EventJoinPass::query()->find($pass->id) ?? $pass;
            $this->assertPassCanIssue($fresh);

            $freshTk = ZoomJoinWindow::extractTk($fresh->zoom_join_url);

            if ($freshTk !== null && is_string($fresh->zoom_registrant_id) && $fresh->zoom_registrant_id !== '') {
                if ($fresh->claimed_at === null) {
                    $fresh->forceFill(['claimed_at' => $nowUtc])->save();
                }

                return $freshTk;
            }

            [$firstName, $lastName] = $this->splitFullName($displayName);
            $registered = $this->client->addRegistrant(
                meetingId: $meetingNumber,
                firstName: $firstName,
                lastName: $lastName,
                syntheticEmail: $fresh->synthetic_email,
            );
            $tk = ZoomJoinWindow::extractTk($registered['join_url']);

            if ($tk === null) {
                throw ZoomException::invalidResponse('katılımcı katılım belirteci');
            }

            $fresh->forceFill([
                'zoom_registrant_id' => $registered['registrant_id'],
                'zoom_join_url' => $registered['join_url'],
                'claimed_at' => $fresh->claimed_at ?? $nowUtc,
            ])->save();

            return $tk;
        });
    }

    /**
     * Aynı kayıt için eşzamanlı ilk POST isteklerini sıraya alarak mükerrer `addRegistrant` çağrısını önler.
     *
     * @param  callable(): string  $callback
     */
    private function withRegistrantLock(int $registrationId, callable $callback): string
    {
        $store = $this->cache instanceof ConcreteCacheRepository ? $this->cache->getStore() : null;

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        try {
            /** @var string $tk */
            $tk = $store
                ->lock('zoom:pass:register:'.$registrationId, self::REGISTRANT_LOCK_SECONDS)
                ->block(self::REGISTRANT_LOCK_WAIT_SECONDS, $callback);

            return $tk;
        } catch (LockTimeoutException) {
            return $callback();
        }
    }

    private function findOrCreatePass(
        Event $event,
        EventRegistration $registration,
        Member $member,
    ): EventJoinPass {
        $existing = EventJoinPass::query()
            ->where('event_registration_id', $registration->id)
            ->lockForUpdate()
            ->first();

        if ($existing instanceof EventJoinPass) {
            return $existing;
        }

        $syntheticEmail = SyntheticEmail::generate($event->id, $member->id, $this->config->syntheticEmailKey());

        try {
            return EventJoinPass::query()->create([
                'event_id' => $event->id,
                'event_registration_id' => $registration->id,
                'member_id' => $member->id,
                'synthetic_email' => $syntheticEmail,
            ]);
        } catch (QueryException) {
            // MariaDB REPEATABLE READ altında yeni commit edilen satırı görebilmek için kilitlemeli okuma.
            $raced = EventJoinPass::query()
                ->where('event_registration_id', $registration->id)
                ->lockForUpdate()
                ->first();

            if ($raced instanceof EventJoinPass) {
                return $raced;
            }

            throw new JoinPassUnavailableException('Katılım hakkı oluşturulamadı.', 503);
        }
    }

    /**
     * Zoom Registrants API için tam adı ad/soyad parçalarına ayırır (kişisel veri eklemez).
     *
     * @return array{0: string, 1: string}
     */
    private function splitFullName(string $fullName): array
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $fullName));

        if ($normalized === '') {
            return ['Katılımcı', '-'];
        }

        $parts = explode(' ', $normalized);

        if (count($parts) === 1) {
            return [mb_substr($parts[0], 0, 64), '-'];
        }

        $last = array_pop($parts);
        $first = implode(' ', $parts);

        return [mb_substr($first, 0, 64), mb_substr($last, 0, 64)];
    }
}
