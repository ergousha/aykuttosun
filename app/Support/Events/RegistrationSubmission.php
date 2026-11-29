<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\PhoneNumber;

/**
 * Doğrulanmış katılım talebi formu (App\Http\Requests\EventRegistrationRequest::submission()). Telefon zaten cep
 * numarası olarak ayrıştırılmıştır (seçilen ülkeye göre); diğer alanlar kırpılmış, boşlar null'dır.
 */
final readonly class RegistrationSubmission
{
    public function __construct(
        public string $fullName,
        public PhoneNumber $phone,
        public ?string $email,
        public ?string $city,
        public ?string $note,
        public bool $wantsContinuation,
        public string $consentVersion,
        public ?string $botToken,
        public bool $honeypotFilled,
    ) {}
}
