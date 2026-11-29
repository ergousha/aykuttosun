<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ConsentMethod;
use App\Models\ConsentText;
use App\Models\EventRegistration;
use App\Models\Page;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Açık rıza kaydı (TG-SEC-14: "onay metninin sürümü ve zaman damgasıyla saklanır").
 *
 *   $text = $recorder->current();                       // formda gösterilecek metin + aydınlatma sayfası
 *   $recorder->record($registration, $text);            // form: onay kutusu işaretli (kaydetmeden önce çağrılır)
 *   $recorder->record($registration, method: ConsentMethod::Attested);   // elle kayıt: editör beyanı
 *   $recorder->withdraw($registration);                 // rıza geri alındı → mesaj gönderilmez
 *   $recorder->publishText('…', $aydinlatmaSayfasi);    // metin değişti → yeni sürüm (v2, v3 …)
 *
 * record() kaydı hazırlar; kayıt veritabanında zaten varsa ayrıca kaydeder. Yeni başvuruda rıza ile başvuru aynı
 * INSERT'te yazılsın diye record() kaydetmeden önce çağrılır.
 */
final readonly class ConsentRecorder
{
    /**
     * @throws RuntimeException onay metni hiç tanımlanmamışsa (EtkinlikSeeder ilk sürümü her ortamda ekler)
     */
    public function current(): ConsentText
    {
        return ConsentText::current() ?? throw new RuntimeException('Açık rıza onay metni tanımlı değil.');
    }

    public function record(
        EventRegistration $registration,
        ?ConsentText $text = null,
        ConsentMethod $method = ConsentMethod::Form,
        ?DateTimeInterface $at = null,
    ): void {
        $text ??= $this->current();

        $registration->forceFill([
            'consent_version' => $text->version,
            'consent_method' => $method,
            'consented_at' => CarbonImmutable::instance($at ?? Carbon::now()),
            'consent_withdrawn_at' => null,
        ]);

        if ($registration->exists) {
            $registration->save();
        }
    }

    public function withdraw(EventRegistration $registration, ?DateTimeInterface $at = null): void
    {
        $registration->forceFill(['consent_withdrawn_at' => CarbonImmutable::instance($at ?? Carbon::now())])->save();
    }

    /**
     * Onay kutusu metninin yeni sürümünü açar. Aydınlatma sayfası verilirse o anki sürüm numarası da saklanır.
     */
    public function publishText(string $checkboxText, ?Page $privacyPage = null): ConsentText
    {
        $checkboxText = trim($checkboxText);

        if ($checkboxText === '') {
            throw new RuntimeException('Onay metni boş olamaz.');
        }

        /** @var list<string> $versions */
        $versions = ConsentText::query()->pluck('version')->all();

        return ConsentText::query()->create([
            'version' => self::nextVersion($versions),
            'checkbox_text' => $checkboxText,
            'privacy_page_id' => $privacyPage?->id,
            'privacy_page_revision' => $privacyPage?->latestRevision()?->version,
        ]);
    }

    /**
     * "v1", "v2" … dizisinin sonraki değeri (biçim dışı sürümler yok sayılır).
     *
     * @param  list<string>  $existing
     */
    public static function nextVersion(array $existing): string
    {
        $max = 0;

        foreach ($existing as $version) {
            if (preg_match('/^v(\d+)$/', $version, $match) === 1) {
                $max = max($max, (int) $match[1]);
            }
        }

        return 'v'.($max + 1);
    }
}
