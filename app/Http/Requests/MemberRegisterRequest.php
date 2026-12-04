<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneCountries;
use App\Domain\Events\PhoneNumber;
use App\Domain\Members\MemberEmail;
use App\Support\Http\Turnstile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Site üyeliği kayıt formu doğrulaması (#64).
 */
final class MemberRegisterRequest extends FormRequest
{
    public const int NAME_MAX = 160;

    public const int CITY_MAX = 120;

    public const string HONEYPOT = 'web_sitesi';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ad_soyad' => ['required', 'string', 'min:2', 'max:'.self::NAME_MAX],
            'eposta' => ['required', 'string', 'email', 'max:'.MemberEmail::MAX_LENGTH],
            'parola' => ['required', 'string', 'confirmed', Password::default()],
            'sehir' => ['nullable', 'string', 'max:'.self::CITY_MAX],
            'ulke' => ['nullable', 'string', 'max:4'],
            'telefon' => [
                'nullable',
                'string',
                'max:'.PhoneNumber::MAX_INPUT_LENGTH,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }

                    try {
                        PhoneNumber::parse($value, $this->selectedRegion());
                    } catch (InvalidPhoneNumber $exception) {
                        $fail($exception->getMessage());
                    }
                },
            ],
            'onay' => ['accepted'],
            'onay_surumu' => ['required', 'string', 'max:32'],
            self::HONEYPOT => ['nullable', 'string', 'max:200'],
            Turnstile::FIELD => ['nullable', 'string', 'max:'.Turnstile::MAX_TOKEN_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function attributes(): array
    {
        return [
            'ad_soyad' => 'ad ve soyad',
            'eposta' => 'e-posta adresi',
            'parola' => 'parola',
            'parola_confirmation' => 'parola tekrarı',
            'sehir' => 'şehir',
            'telefon' => 'telefon numarası',
            'onay' => 'aydınlatma metni onayı',
        ];
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function messages(): array
    {
        return [
            'onay.accepted' => 'Devam etmek için Aydınlatma Metni onay kutusunu işaretlemelisiniz.',
        ];
    }

    /**
     * @return array{full_name: string, email: string, password: string, city: ?string, phone: ?PhoneNumber, consent_version: string, honeypot: string, turnstile_token: ?string}
     */
    public function submission(): array
    {
        $rawPhone = trim((string) $this->string('telefon'));
        $phone = $rawPhone !== '' ? PhoneNumber::parse($rawPhone, $this->selectedRegion()) : null;
        $city = trim((string) $this->string('sehir'));
        $token = $this->input(Turnstile::FIELD);

        return [
            'full_name' => trim((string) $this->string('ad_soyad')),
            'email' => trim((string) $this->string('eposta')),
            'password' => (string) $this->string('parola'),
            'city' => $city === '' ? null : $city,
            'phone' => $phone,
            'consent_version' => trim((string) $this->string('onay_surumu')),
            'honeypot' => trim((string) $this->string(self::HONEYPOT)),
            'turnstile_token' => is_string($token) ? $token : null,
        ];
    }

    private function selectedRegion(): string
    {
        $region = strtoupper(trim((string) $this->string('ulke')));

        return PhoneCountries::isSupported($region) ? $region : PhoneNumber::DEFAULT_REGION;
    }
}
