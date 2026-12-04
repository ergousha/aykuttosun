<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\RegistrationStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\Participant;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Başvuru listesinin dışa aktarılması (İG §4.7.3 "liste dışa aktarılabilmelidir (Excel/CSV)", TG-APP-16;
 * docs/kararlar.md K-D1-07). openspout ile akış hâlinde yazılır (200'lük parçalar; bellek sabit).
 *
 * Kişisel veri (ad, telefon, e-posta, şehir, not) yalnızca panelde EventRegistrationPolicy::export yetkisi olan
 * kullanıcıya verilir (TG-SEC-13); işlem denetim kaydına sayı ve biçimle yazılır (değer yazılmaz). Anonim kayıtlar
 * boş kişisel alanlarla (sayısal özet için) listede kalır. CSV'de serbest metin hücreleri =, +, -, @ ile başlıyorsa
 * formül enjeksiyonuna karşı ' ile başlatılır; XLSX hücreleri metin olarak yazıldığından formül çalışmaz.
 */
final readonly class RegistrationExport
{
    public const string CSV = 'csv';

    public const string XLSX = 'xlsx';

    /** @var array<string, string> */
    public const array FORMATS = [self::XLSX => 'Excel (XLSX)', self::CSV => 'CSV'];

    public const array HEADINGS = [
        'Etkinlik', 'Etkinlik tarihi', 'Ad Soyad', 'Telefon', 'E-posta', 'Şehir / Ülke', 'Katılım notu',
        'Sonraki oturumlara katılmak istiyor', 'Durum', 'Kaynak', 'Başvuru tarihi', 'Karar tarihi', 'Karar notu',
        'Onaylandığı etkinlik sayısı', 'Rıza sürümü', 'Rıza tarihi', 'Rıza geri alındı',
    ];

    private const int CHUNK = 200;

    /** CSV'de formül koruması uygulanan serbest metin kolonları (telefon biçimini biz üretiriz: "+90 …" kalır). */
    private const array FREE_TEXT_COLUMNS = [0, 2, 4, 5, 6, 12];

    /**
     * Sorgudaki başvuruları geçici bir dosyaya yazar; dosya yolunu döndürür (çağıran indirtip siler).
     *
     * @param  Builder<EventRegistration>  $query
     */
    public function write(Builder $query, string $format): string
    {
        $writer = match ($format) {
            self::CSV => new CsvWriter,
            self::XLSX => new XlsxWriter,
            default => throw new InvalidArgumentException('Bilinmeyen dışa aktarma biçimi: '.$format),
        };
        // Tahmin edilemez adlı geçici dosya (tempnam güvenlik ön ayarınca yasak); indirme sonrası silinir.
        $path = sys_get_temp_dir().'/basvurular-'.bin2hex(random_bytes(16)).'.'.$format;

        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(self::HEADINGS));

        $query->with([
            'event' => static fn ($events) => $events->select(['id', 'title', 'starts_at']),
            'participant' => static fn ($participants) => $participants->withApprovedCount(),
            'member' => static fn ($members) => $members->withApprovedCount(),
        ])
            ->orderBy('event_id')->orderBy('created_at')->orderBy('id')
            ->chunk(self::CHUNK, function ($registrations) use ($writer, $format): void {
                foreach ($registrations as $registration) {
                    $this->addRow($writer, $this->row($registration), $format);
                }
            });

        $writer->close();

        return $path;
    }

    /**
     * @return list<string|int>
     */
    public function row(EventRegistration $registration): array
    {
        $member = $registration->member;
        $participant = $registration->participant;
        $approvedHistory = match (true) {
            $member instanceof Member => (int) $member->approved_registrations_count,
            $participant instanceof Participant => (int) $participant->approved_registrations_count,
            default => $registration->status === RegistrationStatus::Approved ? 1 : 0,
        };

        return [
            $registration->event->title,
            $this->local($registration->event->starts_at),
            (string) $registration->full_name,
            $registration->phone()?->international() ?? '',
            (string) $registration->email,
            (string) $registration->city,
            (string) $registration->note,
            $registration->wants_continuation ? 'Evet' : 'Hayır',
            $registration->status->getLabel(),
            $registration->source->getLabel(),
            $this->local($registration->created_at),
            $this->local($registration->decided_at),
            (string) $registration->decision_note,
            $approvedHistory,
            (string) $registration->consent_version,
            $this->local($registration->consented_at),
            $this->local($registration->consent_withdrawn_at),
        ];
    }

    public static function filename(?Event $event, string $format, ?DateTimeInterface $now = null): string
    {
        $date = CarbonImmutable::instance($now ?? CarbonImmutable::now())->setTimezone(self::timezone())->format('Y-m-d');

        return ($event instanceof Event ? 'basvurular-'.$event->slug : 'basvurular').'-'.$date.'.'.$format;
    }

    /**
     * CSV formül enjeksiyonu koruması (OWASP): hesap tablosunun formül saydığı ilk karakterler.
     */
    public static function escapeCsv(string|int $value): string|int
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /**
     * @param  list<string|int>  $values
     */
    private function addRow(WriterInterface $writer, array $values, string $format): void
    {
        if ($format === self::CSV) {
            foreach (self::FREE_TEXT_COLUMNS as $column) {
                $values[$column] = self::escapeCsv($values[$column]);
            }
        }

        $writer->addRow(Row::fromValues(array_values($values)));
    }

    private function local(?DateTimeInterface $moment): string
    {
        return $moment instanceof DateTimeInterface ? CarbonImmutable::instance($moment)->setTimezone(self::timezone())->format('d.m.Y H:i') : '';
    }

    private static function timezone(): string
    {
        $timezone = config('app.display_timezone', 'Europe/Istanbul');

        return is_string($timezone) ? $timezone : 'Europe/Istanbul';
    }
}
