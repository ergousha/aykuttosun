<?php

declare(strict_types=1);

namespace App\Support\Zoom;

/**
 * POST /etkinlikler/tevhidhane/{slug}/katil/oturum JSON yanıt nesnesi (#66).
 */
final readonly class ZoomSessionPayload
{
    public function __construct(
        public string $signature,
        public string $sdkKey,
        public string $meetingNumber,
        public string $passcode,
        public string $tk,
        public string $userName,
        public string $userEmail,
    ) {}

    /**
     * @return array{signature: string, sdkKey: string, meetingNumber: string, passcode: string, tk: string, userName: string, userEmail: string}
     */
    public function toArray(): array
    {
        return [
            'signature' => $this->signature,
            'sdkKey' => $this->sdkKey,
            'meetingNumber' => $this->meetingNumber,
            'passcode' => $this->passcode,
            'tk' => $this->tk,
            'userName' => $this->userName,
            'userEmail' => $this->userEmail,
        ];
    }
}
