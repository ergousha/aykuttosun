<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Aktarımın sonunda üretilen rapor (TG-DB-12, TG §12 kabul kriteri "kaynak ve hedef kayıt sayıları tür bazında
 * eşittir"): tür başına kaynak/hedef sayısı, yapılanlar, biçim denetimi, hatalar ve uyarılar. Komut, rapor başarısızsa
 * sıfırdan farklı çıkış koduyla biter.
 */
final class ImportReport
{
    /** @var array<string, TypeResult> */
    private array $results = [];

    /**
     * @param  bool  $mediaIncluded  false: --medyasiz (medya türü ve kayıtların medya bağları denetlenmedi)
     */
    public function __construct(public readonly string $sourceFingerprint, public readonly bool $mediaIncluded = true) {}

    public function result(LegacyType $type): TypeResult
    {
        return $this->results[$type->value] ??= new TypeResult($type);
    }

    /**
     * @return list<TypeResult> aktarım sırasıyla
     */
    public function results(): array
    {
        $ordered = [];

        foreach (LegacyType::cases() as $type) {
            if (isset($this->results[$type->value])) {
                $ordered[] = $this->results[$type->value];
            }
        }

        return $ordered;
    }

    public function ok(): bool
    {
        foreach ($this->results as $result) {
            if (! $result->ok()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tablo satırları (komut çıktısı ve docs/ raporu): tür, kaynak, hedef, eklenen, güncellenen, değişmeyen, atlanan,
     * biçim denetimi, durum.
     *
     * @return list<list<string>>
     */
    public function rows(): array
    {
        $rows = [];

        foreach ($this->results() as $result) {
            $rows[] = [
                $result->type->label().' ('.$result->type->value.')',
                (string) $result->source,
                (string) $result->target,
                (string) $result->created,
                (string) $result->updated,
                (string) $result->unchanged,
                (string) $result->skipped,
                $result->formatChecked > 0 ? $result->formatChecked.' öğe' : '—',
                $result->ok() ? 'TAMAM' : 'HATA',
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    public static function headers(): array
    {
        return ['Tür', 'Kaynak', 'Hedef', 'Eklenen', 'Güncellenen', 'Değişmeyen', 'Atlanan', 'Biçim denetimi', 'Durum'];
    }

    /**
     * Hatalar ve uyarılar, türün adıyla: ["Makaleler: …", …].
     *
     * @return array{failures: list<string>, warnings: list<string>}
     */
    public function messages(): array
    {
        $failures = [];
        $warnings = [];

        foreach ($this->results() as $result) {
            if (! $result->countsMatch()) {
                $failures[] = $result->type->label().': kaynakta '.$result->source.', hedefte '.$result->target.' kayıt var.';
            }

            foreach ($result->failures as $failure) {
                $failures[] = $result->type->label().': '.$failure;
            }

            foreach ($result->warnings as $warning) {
                $warnings[] = $result->type->label().': '.$warning;
            }
        }

        return ['failures' => $failures, 'warnings' => $warnings];
    }

    /**
     * Rapor Markdown olarak (aktar:hepsi --rapor=…; prova kanıtı olarak saklanabilir).
     */
    public function toMarkdown(string $title, string $generatedAt): string
    {
        $lines = ['# '.$title, '', 'Kaynak özeti: `'.$this->sourceFingerprint.'` · Oluşturulma: '.$generatedAt.($this->mediaIncluded ? '' : ' · **medya denetlenmedi (--medyasiz)**'), ''];
        $lines[] = '| '.implode(' | ', self::headers()).' |';
        $lines[] = '|'.str_repeat('---|', count(self::headers()));

        foreach ($this->rows() as $row) {
            $lines[] = '| '.implode(' | ', $row).' |';
        }

        $messages = $this->messages();

        foreach (['failures' => 'Hatalar', 'warnings' => 'Uyarılar'] as $key => $heading) {
            if ($messages[$key] !== []) {
                $lines[] = '';
                $lines[] = '## '.$heading;
                $lines[] = '';

                foreach ($messages[$key] as $message) {
                    $lines[] = '- '.$message;
                }
            }
        }

        $lines[] = '';
        $lines[] = 'Sonuç: '.($this->ok() ? '**kaynak ve hedef eşit, biçim denetimleri geçti.**' : '**BAŞARISIZ** (yukarıdaki hatalar).');

        return implode("\n", $lines)."\n";
    }
}
