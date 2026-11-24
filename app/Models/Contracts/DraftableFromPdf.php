<?php

declare(strict_types=1);

namespace App\Models\Contracts;

use App\Domain\Pdf\PdfDraft;
use App\Models\Media;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * PDF'ten taslak üretebilen içerik modeli (TG-APP-09, K-C0-09). App\Jobs\CreateDraftFromPdf kuyrukta bunu
 * çağırır; model kaydı (ve gerekiyorsa alt kayıtları, ör. risale bölümleri) oluşturup döndürür. Durum her
 * hâlükârda Taslak'a zorlanır; PDF'in kayda bağlanması $options['attach_pdf'] ile işin kendisindedir.
 *
 *     public static function createDraftFromPdf(PdfDraft $draft, Media $pdf, User $user, array $options): Model
 *     {
 *         return static::query()->create(['title' => $draft->title, 'body' => $draft->blocks]);
 *     }
 *
 * İşlem tek bir veritabanı işlemi içinde çalışır; hata olursa kayıt kalmaz ve editöre bildirim gider.
 */
interface DraftableFromPdf
{
    /**
     * @param  array<string, mixed>  $options  CreateDraftFromPdfAction::draftOptions() ile verilen değerler
     */
    public static function createDraftFromPdf(PdfDraft $draft, Media $pdf, User $user, array $options): Model;
}
