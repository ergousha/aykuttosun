<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Eski sitenin bütün verisi (TG-DB-12): assets/data.js "window.TD" ve assets/risaleler.js "window.TD_RISALE".
 * Dosyalar JsLiteral ile saf PHP'de çözülür (sunucuda node yok); türlere göre erişim ve modüllerin var olan
 * okuyucularına (LegacyRisaleler::parse) verilecek kanonik metin buradan alınır.
 *
 * Değiştirilemez: with() yeni bir örnek döndürür (testler gerçek veride yalnızca telefonu test numarasına çevirir,
 * TG-TST-06).
 */
final readonly class LegacyDataset
{
    public const string DATA_VARIABLE = 'TD';

    public const string RISALE_VARIABLE = 'TD_RISALE';

    /**
     * @param  array<array-key, mixed>  $data  window.TD
     * @param  array<array-key, mixed>  $risaleTexts  window.TD_RISALE (kısa ad → {no, slug, title, subtitle, blocks})
     */
    public function __construct(private array $data, private array $risaleTexts) {}

    /**
     * @throws LegacySourceError
     */
    public static function fromSources(string $dataJs, string $risalelerJs): self
    {
        return new self(
            self::variable($dataJs, self::DATA_VARIABLE, 'data.js'),
            self::variable($risalelerJs, self::RISALE_VARIABLE, 'risaleler.js'),
        );
    }

    /**
     * @throws LegacySourceError
     */
    public static function fromFiles(string $dataJsPath, string $risalelerJsPath): self
    {
        foreach ([$dataJsPath, $risalelerJsPath] as $path) {
            if (! is_file($path) || ! is_readable($path)) {
                throw new LegacySourceError('Eski veri dosyası okunamıyor: '.$path);
            }
        }

        return self::fromSources((string) file_get_contents($dataJsPath), (string) file_get_contents($risalelerJsPath));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function variable(string $source, string $name, string $file): array
    {
        try {
            $values = JsLiteral::assignments($source);
        } catch (LegacySourceError $error) {
            throw new LegacySourceError($file.' okunamadı: '.$error->getMessage(), $error->sourceLine, $error->sourceColumn);
        }

        $value = $values[$name] ?? null;

        if (! is_array($value)) {
            throw new LegacySourceError($file.' içinde "window.'.$name.' = {…}" nesnesi yok.');
        }

        return $value;
    }

    /**
     * Bir üst düzey anahtarı değiştirilmiş kopya.
     */
    public function with(string $key, mixed $value): self
    {
        $data = $this->data;
        $data[$key] = $value;

        return new self($data, $this->risaleTexts);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function data(): array
    {
        return $this->data;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function risaleTexts(): array
    {
        return $this->risaleTexts;
    }

    /**
     * Var olan modül okuyucularının beklediği biçim ("window.TD = {…};", JSON).
     */
    public function dataJs(): string
    {
        return 'window.'.self::DATA_VARIABLE.' = '.self::json($this->data).';';
    }

    public function risalelerJs(): string
    {
        return 'window.'.self::RISALE_VARIABLE.' = '.self::json($this->risaleTexts).';';
    }

    /**
     * İki dosyanın içerik özeti (raporun başında; aynı veriyle ikinci çalıştırma aynı özeti verir).
     */
    public function fingerprint(): string
    {
        return hash('sha256', $this->dataJs()."\n".$this->risalelerJs());
    }

    /**
     * @return array<string, string> site nesnesinin dizgi alanları (name, sub, desc, logo, portrait, motto)
     */
    public function site(): array
    {
        return array_filter($this->map('site'), is_string(...));
    }

    /**
     * @return list<array<array-key, mixed>> sırasıyla
     */
    public function items(string $key): array
    {
        $items = $this->data[$key] ?? [];

        return is_array($items) ? array_values(array_filter($items, is_array(...))) : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function map(string $key): array
    {
        $value = $this->data[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * @return array{kaynak: string, metin: string}|null
     */
    public function verse(): ?array
    {
        $verse = $this->map('ayet');
        $text = self::text($verse, 'metin');

        return $text === '' ? null : ['kaynak' => self::text($verse, 'kaynak'), 'metin' => self::rawText($verse, 'metin')];
    }

    /**
     * @return array{kaynak: string, giris: string, metin: string}|null
     */
    public function hadith(): ?array
    {
        $hadith = $this->map('hadis');
        $text = self::text($hadith, 'metin');

        return $text === '' ? null : [
            'kaynak' => self::text($hadith, 'kaynak'),
            'giris' => self::text($hadith, 'giris'),
            'metin' => self::rawText($hadith, 'metin'),
        ];
    }

    /**
     * @return list<string> boş olmayan sözler, sırasıyla
     */
    public function sayings(): array
    {
        $sayings = $this->data['sozler'] ?? [];

        return is_array($sayings)
            ? array_values(array_filter($sayings, static fn (mixed $text): bool => is_string($text) && trim($text) !== ''))
            : [];
    }

    public function dailySaying(): ?string
    {
        $text = $this->data['gununSozu'] ?? null;

        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public static function text(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function rawText(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private static function json(array $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
