<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Şablon doldurucu (TG §9.3 WhatsApp unit testi): Meta'da onaylı bir şablonun adı, dili ve gövdedeki {{1}}, {{2}} …
 * yer tutucularına sırasıyla konacak değişkenler. fill() her alıcının değerleriyle Graph API yükünü ve önizleme
 * metnini üretir. Saf sınıftır (veritabanı ve ağ yok).
 *
 *   $message = new TemplateMessage('zoom_baglantisi', 'tr', [TemplateVariable::ParticipantName, …], $govde);
 *   $filled = $message->fill([TemplateVariable::ParticipantName->value => 'Ayşe Yılmaz', …]);
 *   $filled->payload('905550000001', 'delivery:42');   // POST /{sürüm}/{telefon-kimliği}/messages gövdesi
 *   $filled->preview();                                // "Merhaba Ayşe Yılmaz, …"
 */
final readonly class TemplateMessage
{
    /** Meta parametre metni kuralı: satır sonu/sekme yok, en çok 4 ardışık boşluk (hata 132018). */
    public const int MAX_PARAMETER_LENGTH = 1000;

    /**
     * @param  list<TemplateVariable>  $variables  {{1}} … {{n}} sırasıyla
     */
    public function __construct(
        public string $name,
        public string $language,
        public array $variables,
        public ?string $body = null,
    ) {}

    /**
     * @param  array<string, string|null>  $values  değişken değeri (TemplateVariable::value) → metin
     *
     * @throws InvalidTemplate zorunlu değer eksikse
     */
    public function fill(array $values): FilledTemplate
    {
        $parameters = [];

        foreach ($this->variables as $variable) {
            $value = self::clean((string) ($values[$variable->value] ?? ''));

            if ($value === '') {
                if (! $variable->isOptional()) {
                    throw new InvalidTemplate(sprintf('Şablon değişkeni boş: %s.', $variable->getLabel()));
                }

                $value = TemplateVariable::EMPTY_VALUE;
            }

            $parameters[] = $value;
        }

        return new FilledTemplate($this->name, $this->language, $parameters, $this->body);
    }

    /**
     * Örnek değerlerle (şablon formu ve önizleme).
     */
    public function sample(): FilledTemplate
    {
        $values = [];

        foreach ($this->variables as $variable) {
            $values[$variable->value] = $variable->sample();
        }

        return $this->fill($values);
    }

    /**
     * Gövdedeki yer tutucu numaraları ({{1}} … {{n}}), artan sırada ve tekrarsız.
     *
     * @return list<int>
     */
    public static function placeholders(?string $body): array
    {
        if ($body === null || preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body, $matches) === 0) {
            return [];
        }

        $numbers = array_values(array_unique(array_map(intval(...), $matches[1])));
        sort($numbers);

        return $numbers;
    }

    /**
     * Gövde ile değişken listesi uyumlu mu? Meta {{1}}'den başlayan ardışık numaralar ister ve gönderilen parametre
     * sayısı yer tutucu sayısına eşit olmalıdır (aksi hâlde hata 132000).
     *
     * @return string|null Türkçe hata iletisi; uyumluysa null
     */
    public static function mismatch(?string $body, int $variableCount): ?string
    {
        $numbers = self::placeholders($body);

        if ($numbers !== [] && $numbers !== range(1, count($numbers))) {
            return 'Yer tutucular {{1}}\'den başlayıp ardışık olmalıdır.';
        }

        if (count($numbers) !== $variableCount) {
            return sprintf('Metinde %d yer tutucu var, %d değişken seçildi.', count($numbers), $variableCount);
        }

        return null;
    }

    /**
     * Meta'nın parametre kuralına göre temizler: satır sonu ve sekme boşluğa, ardışık boşluklar teke iner; uzunluk
     * sınırlanır.
     */
    public static function clean(string $value): string
    {
        $value = (string) preg_replace('/\s+/u', ' ', $value);
        $value = trim($value);

        return mb_strlen($value) > self::MAX_PARAMETER_LENGTH ? rtrim(mb_substr($value, 0, self::MAX_PARAMETER_LENGTH - 1)).'…' : $value;
    }
}
