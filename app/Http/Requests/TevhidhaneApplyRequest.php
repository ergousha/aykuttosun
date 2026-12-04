<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Event;
use App\Support\Events\EventCatalog;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tevhidhâne üye başvuru doğrulaması (#65, POST /etkinlikler/tevhidhane/{slug}/basvur).
 * Üye profilindeki ad soyad, e-posta ve telefon doğrudan oturumdaki üyeden alınır; burada yalnızca
 * isteğe bağlı şehir, etkinlik gerektiriyorsa katılım notu ve devamlılık tercihi doğrulanır.
 */
final class TevhidhaneApplyRequest extends FormRequest
{
    public const int CITY_MAX = 120;

    public const int NOTE_MAX = 1000;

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
            'sehir' => ['nullable', 'string', 'max:'.self::CITY_MAX],
            'not' => [$this->event()->note_required ? 'required' : 'nullable', 'string', 'max:'.self::NOTE_MAX],
            'devam' => ['nullable', 'boolean'],
            'kaynak' => ['nullable', 'string', 'in:liste,detay'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sehir.max' => 'Şehir / ülke alanı en fazla '.self::CITY_MAX.' karakter olabilir.',
            'not.required' => 'Bu etkinlik için kısa bir katılım notu yazmanız gerekiyor.',
            'not.max' => 'Katılım notu en fazla '.self::NOTE_MAX.' karakter olabilir.',
        ];
    }

    public function event(): Event
    {
        if (! $this->event instanceof Event) {
            $slug = $this->route('slug');
            $this->event = is_string($slug) ? app(EventCatalog::class)->findVisibleTevhidhane($slug) : null;
            abort_unless($this->event instanceof Event, 404);
        }

        return $this->event;
    }

    public function cityInput(): ?string
    {
        return $this->text('sehir');
    }

    public function noteInput(): ?string
    {
        return $this->text('not');
    }

    public function wantsContinuation(): bool
    {
        return $this->boolean('devam');
    }

    public function fromList(): bool
    {
        return $this->input('kaynak') === 'liste';
    }

    protected function prepareForValidation(): void
    {
        $this->event();
    }

    private function text(string $key): ?string
    {
        $value = $this->input($key);
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
