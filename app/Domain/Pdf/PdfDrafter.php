<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

/**
 * PDF → taslak (TG-APP-09, İG §4.2 ve §4.5 "PDF'ten taslak", K-C0-09):
 *
 *     $draft = app(PdfDrafter::class)->fromFile($media->absolutePath(), 'dosya-adi');
 *     $draft->title; $draft->blocks; $draft->sections(); $draft->warnings;
 *
 * Şifreli, bozuk, çok büyük veya metinsiz (taranmış) PDF'te Türkçe iletili PdfDraftFailed fırlatır.
 */
final readonly class PdfDrafter
{
    /** Bu sayıdan az harf içeren belge "metinsiz" sayılır (taranmış görüntü). */
    public const int MIN_LETTERS = 20;

    public function __construct(
        private PdfTextExtractor $extractor = new PdfTextExtractor,
        private PdfDraftBuilder $builder = new PdfDraftBuilder,
    ) {}

    /**
     * @throws PdfDraftFailed
     */
    public function fromFile(string $path, ?string $fallbackTitle = null): PdfDraft
    {
        $text = $this->extractor->extract($path);
        $letters = 0;

        foreach ($text->pages as $lines) {
            foreach ($lines as $line) {
                $letters += (int) preg_match_all('/\p{L}/u', $line->text);
            }
        }

        if ($letters < self::MIN_LETTERS) {
            throw PdfDraftFailed::noText();
        }

        $draft = $this->builder->build($text, $fallbackTitle);

        if ($draft->blocks === []) {
            throw PdfDraftFailed::noText();
        }

        return $draft;
    }
}
