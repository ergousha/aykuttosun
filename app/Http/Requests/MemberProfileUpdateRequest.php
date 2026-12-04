<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneCountries;
use App\Domain\Events\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\Attributes\ErrorBag;
use Illuminate\Foundation\Http\FormRequest;

#[ErrorBag('profil')]
final class MemberProfileUpdateRequest extends FormRequest
{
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
            'ad_soyad' => ['required', 'string', 'min:2', 'max:'.MemberRegisterRequest::NAME_MAX],
            'sehir' => ['nullable', 'string', 'max:'.MemberRegisterRequest::CITY_MAX],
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
            'sehir' => 'şehir',
            'telefon' => 'telefon numarası',
        ];
    }

    public function parsedPhoneE164(): ?string
    {
        $raw = trim((string) $this->string('telefon'));

        return $raw === '' ? null : PhoneNumber::parse($raw, $this->selectedRegion())->e164();
    }

    private function selectedRegion(): string
    {
        $region = strtoupper(trim((string) $this->string('ulke')));

        return PhoneCountries::isSupported($region) ? $region : PhoneNumber::DEFAULT_REGION;
    }
}
