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
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Katılım geçiş hakkı ve gömülü Zoom oturumu yaşam döngüsü (#66, Epic #41).
 *
 * - `roomState()` salt okunurdur; GET isteğinde ASLA geçiş hakkı oluşturmaz veya tüketmez.
 * - `claimAndIssueSession()` atomik veritabanı kilidi (`claimed_at IS NULL AND revoked_at IS NULL`) ile
 *   hakkı tek kez tüketir, Zoom'a sentetik KVKK e-postası + tam adla JIT kayıt açar ve HS256 SDK JWT üretir.
 */
final readonly class JoinPassService
{
    public function __construct(
        private ZoomConfig $config,
        private ZoomClient $client,
        private SdkSignatureGenerator $signatures,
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

            if ($pass->isClaimed()) {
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
     * POST /etkinlikler/tevhidhane/{slug}/katil/oturum: atomik kilit + JIT Zoom Registrant + HS256 SDK JWT.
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

        if (! ZoomJoinWindow::isOpen($schedule, false, $windowMinutes, $nowUtc)) {
            throw new JoinPassUnavailableException("Toplantı odası etkinlikten {$windowMinutes} dakika önce açılacaktır.", 422);
        }

        if (! $this->isEmbeddedReady($event)) {
            throw new JoinPassUnavailableException('Zoom toplantı odası henüz hazır değil. Lütfen kısa bir süre sonra tekrar deneyin.', 503);
        }

        $registration = $this->approvedRegistration($event, $member);

        if (! $registration instanceof EventRegistration) {
            throw new JoinPassUnavailableException('Bu odaya yalnızca başvurusu onaylanan üyeler katılabilir.', 403);
        }

        $pass = $this->claimPassAtomically($event, $registration, $member, $nowUtc);
        $meetingNumber = SdkSignatureGenerator::normalizeMeetingNumber((string) $event->zoom_external_id);
        $displayName = trim((string) $member->full_name);

        if ($displayName === '') {
            $displayName = 'Katılımcı';
        }

        try {
            [$firstName, $lastName] = $this->splitFullName($displayName);
            $registered = $this->client->addRegistrant(
                meetingId: $meetingNumber,
                firstName: $firstName,
                lastName: $lastName,
                syntheticEmail: $pass->synthetic_email,
            );
            $tk = ZoomJoinWindow::extractTk($registered['join_url']);

            if ($tk === null) {
                throw ZoomException::invalidResponse('katılımcı katılım belirteci');
            }

            $pass->forceFill([
                'zoom_registrant_id' => $registered['registrant_id'],
                'zoom_join_url' => $registered['join_url'],
            ])->save();

            $signature = $this->signatures->generate(
                sdkClientId: $this->config->sdkClientId(),
                sdkClientSecret: $this->config->sdkClientSecret(),
                meetingNumber: $meetingNumber,
                role: SdkSignatureGenerator::ROLE_ATTENDEE,
                now: $nowUtc,
            );
        } catch (\Throwable $exception) {
            // Geçici Zoom API hatasında üyenin hakkı yanmasın: yalnızca henüz odaya girilmediyse kilidi geri aç.
            EventJoinPass::query()
                ->whereKey($pass->id)
                ->whereNull('joined_at')
                ->where('claimed_at', $nowUtc)
                ->update(['claimed_at' => null]);

            if ($exception instanceof ZoomException) {
                throw new JoinPassUnavailableException($exception->getMessage(), 503);
            }

            throw new JoinPassUnavailableException('Toplantı oturumu başlatılamadı. Lütfen tekrar deneyin.', 503);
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

    private function claimPassAtomically(
        Event $event,
        EventRegistration $registration,
        Member $member,
        CarbonImmutable $nowUtc,
    ): EventJoinPass {
        return DB::transaction(function () use ($event, $registration, $member, $nowUtc): EventJoinPass {
            $pass = $this->findOrCreatePass($event, $registration, $member);

            $affected = EventJoinPass::query()
                ->whereKey($pass->id)
                ->whereNull('claimed_at')
                ->whereNull('revoked_at')
                ->whereHas('registration', static function ($query): void {
                    $query->where('status', RegistrationStatus::Approved->value)
                        ->whereNull('anonymized_at');
                })
                ->update(['claimed_at' => $nowUtc]);

            if ($affected !== 1) {
                $fresh = EventJoinPass::query()->find($pass->id);

                if ($fresh instanceof EventJoinPass && $fresh->isRevoked()) {
                    throw JoinPassConflictException::revoked();
                }

                throw JoinPassConflictException::alreadyClaimed();
            }

            $pass->claimed_at = $nowUtc;

            return $pass;
        });
    }

    private function findOrCreatePass(
        Event $event,
        EventRegistration $registration,
        Member $member,
    ): EventJoinPass {
        $existing = EventJoinPass::query()
            ->where('event_registration_id', $registration->id)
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
            $raced = EventJoinPass::query()
                ->where('event_registration_id', $registration->id)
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
