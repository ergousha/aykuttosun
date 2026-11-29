<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneCountries;
use App\Domain\Events\PhoneNumber;
use App\Models\Event;
use App\Support\Events\EventCatalog;
use App\Support\Events\RegistrationSubmission;
use App\Support\Http\Turnstile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Katılım talebi formunun sunucu taraflı doğrulaması (TG-APP-15, İG §4.7.2; docs/kararlar.md K-D1-03). Alan adları
 * Türkçedir (görünür form). Not alanının zorunluluğu etkinliğe göredir (rotadaki görünür etkinlik; yoksa 404). Telefon seçilen ülkeye göre libphonenumber ile cep numarası olarak okunur;
 * ileti her zaman "Lütfen geçerli bir cep telefonu numarası girin." (TG §9.2).
 */
final class EventRegistrationRequest extends FormRequest
{
    /** Bal küpü: insanlara görünmeyen alan; dolu gelirse gönderim bot sayılır. */
    public const string HONEYPOT = 'web_sitesi';

    public const int NAME_MAX = 120;

    public const int NOTE_MAX = 1000;

    private ?PhoneNumber $phone = null;

    private ?Event $event = null;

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
            'ad_soyad' => ['required', 'string', 'max:'.self::NAME_MAX],
            'ulke' => ['required', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! PhoneCountries::isSupported(is_string($value) ? $value : null)) {
                    $fail('Lütfen listeden bir ülke kodu seçin.');
                }
            }],
            'telefon' => ['required', 'string', 'max:'.PhoneNumber::MAX_INPUT_LENGTH, function (string $attribute, mixed $value, Closure $fail): void {
                $region = $this->input('ulke');

                try {
                    $this->phone = PhoneNumber::parseMobile(is_string($value) ? $value : '', is_string($region) && PhoneCountries::isSupported($region) ? $region : PhoneNumber::DEFAULT_REGION);
                } catch (InvalidPhoneNumber $exception) {
                    $fail($exception->getMessage());
                }
            }],
            'eposta' => ['nullable', 'string', 'max:190', 'email:rfc'],
            'sehir' => ['required', 'string', 'max:120'],
            'not' => [$this->noteRequired() ? 'required' : 'nullable', 'string', 'max:'.self::NOTE_MAX],
            'devam' => ['nullable', 'boolean'],
            'onay' => ['accepted'],
            'onay_surumu' => ['required', 'string', 'max:20'],
            Turnstile::FIELD => ['nullable', 'string', 'max:'.Turnstile::MAX_TOKEN_LENGTH],
            self::HONEYPOT => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ad_soyad.required' => 'Lütfen adınızı ve soyadınızı yazın.',
            'telefon.required' => 'Lütfen geçerli bir cep telefonu numarası girin.',
            'telefon.max' => 'Lütfen geçerli bir cep telefonu numarası girin.',
            'eposta.email' => 'Lütfen geçerli bir e-posta adresi girin veya alanı boş bırakın.',
            'sehir.required' => 'Lütfen şehir / ülke bilginizi yazın.',
            'not.required' => 'Bu etkinlik için kısa bir katılım notu yazmanız gerekiyor.',
            'onay.accepted' => 'Başvurunun alınabilmesi için açık rıza onay kutusunu işaretlemelisiniz.',
            'onay_surumu.required' => 'Onay metni bulunamadı; lütfen sayfayı yenileyin.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ad_soyad' => 'ad ve soyad',
            'ulke' => 'ülke kodu',
            'telefon' => 'cep telefonu',
            'eposta' => 'e-posta',
            'sehir' => 'şehir / ülke',
            'not' => 'katılım notu',
        ];
    }

    public function submission(): RegistrationSubmission
    {
        $phone = $this->phone ?? throw new LogicException('Telefon doğrulanmadan form okunamaz.');

        return new RegistrationSubmission(
            fullName: $this->text('ad_soyad') ?? '',
            phone: $phone,
            email: $this->text('eposta'),
            city: $this->text('sehir'),
            note: $this->text('not'),
            wantsContinuation: $this->boolean('devam'),
            consentVersion: $this->text('onay_surumu') ?? '',
            botToken: $this->text(Turnstile::FIELD),
            honeypotFilled: $this->text(self::HONEYPOT) !== null,
        );
    }

    /**
     * Rotadaki görünür etkinlik; yoksa doğrulamadan önce 404.
     */
    public function event(): Event
    {
        if (! $this->event instanceof Event) {
            $slug = $this->route('slug');
            $this->event = is_string($slug) ? app(EventCatalog::class)->findVisible($slug) : null;
            abort_unless($this->event instanceof Event, 404);
        }

        return $this->event;
    }

    protected function prepareForValidation(): void
    {
        $this->event();
    }

    private function noteRequired(): bool
    {
        return $this->event()->note_required;
    }

    private function text(string $key): ?string
    {
        $value = $this->input($key);
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
