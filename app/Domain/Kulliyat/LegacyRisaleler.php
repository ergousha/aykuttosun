<?php

declare(strict_types=1);

namespace App\Domain\Kulliyat;

use App\Domain\Blocks\LegacyTextConverter;
use InvalidArgumentException;
use JsonException;

/**
 * Eski sitenin risale verisi (veri aktarımı TG-DB-12 ve tohum): database/legacy/data.js `risaleler[]`
 * ({no, title, img, pdf}) ile database/legacy/risaleler.js `TD_RISALE{slug: {no, slug, title, subtitle, blocks}}`
 * no alanıyla birleştirilir. Bloklar LegacyTextConverter::fromRisaleBlocks() ile içerik bloklarına çevrilir
 * (kayıpsız: h → H2, q → kaynaklı alıntı, v → beyit, "• " → liste, kısa son satır → imza).
 *
 * Saf PHP: dosya okumaz, metin alır (D4'ün aktarım komutu da aynı sınıfı kullanabilir).
 */
final class LegacyRisaleler
{
    /** Eski data.js/risaleler.js'te serinin adı yazılı değildir; eski şablonlarda sabittir. */
    public const string SERIES_TITLE = 'İrfan Risaleleri';

    /**
     * @return list<LegacyRisale> seri numarasına göre sıralı
     *
     * @throws InvalidArgumentException
     */
    public static function parse(string $dataJs, string $risalelerJs): array
    {
        $data = self::decode($dataJs, 'data.js');
        $texts = self::decode($risalelerJs, 'risaleler.js');
        $entries = is_array($data['risaleler'] ?? null) ? $data['risaleler'] : [];
        $byNumber = [];

        foreach ($texts as $slug => $text) {
            if (is_array($text) && is_numeric($text['no'] ?? null)) {
                $byNumber[(int) $text['no']] = ['slug' => is_string($text['slug'] ?? null) ? $text['slug'] : (string) $slug, ...$text];
            }
        }

        $risaleler = [];

        foreach ($entries as $entry) {
            if (! is_array($entry) || ! is_numeric($entry['no'] ?? null)) {
                continue;
            }

            $number = (int) $entry['no'];
            $text = $byNumber[$number] ?? null;

            if ($text === null) {
                throw new InvalidArgumentException('risaleler.js içinde '.$number.' numaralı risalenin metni yok.');
            }

            /** @var list<array<string, mixed>> $blocks */
            $blocks = is_array($text['blocks'] ?? null) ? array_values(array_filter($text['blocks'], is_array(...))) : [];

            $risaleler[] = new LegacyRisale(
                number: $number,
                slug: self::string($text, 'slug'),
                title: self::string($text, 'title') !== '' ? self::string($text, 'title') : self::string($entry, 'title'),
                subtitle: self::string($text, 'subtitle'),
                blocks: LegacyTextConverter::fromRisaleBlocks($blocks),
                coverUrl: self::string($entry, 'img'),
                pdfUrl: self::string($entry, 'pdf'),
                legacyBlockCount: count($blocks),
            );
        }

        usort($risaleler, static fn (LegacyRisale $a, LegacyRisale $b): int => $a->number <=> $b->number);

        return $risaleler;
    }

    /**
     * "window.X = {...};" biçimindeki dosyanın JSON gövdesi.
     *
     * @return array<array-key, mixed>
     */
    private static function decode(string $source, string $name): array
    {
        $start = strpos($source, '{');

        if ($start === false) {
            throw new InvalidArgumentException($name.' içinde nesne bulunamadı.');
        }

        try {
            $decoded = json_decode(rtrim(trim(substr($source, $start)), ';'), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException($name.' okunamadı: '.$exception->getMessage(), $exception->getCode(), previous: $exception);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function string(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }
}
