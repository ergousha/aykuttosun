<?php

declare(strict_types=1);

namespace App\Models\Contracts;

/**
 * Ana sayfa vitrininde (Okuma Köşesi, İrfan Meclisleri, İrfan Risaleleri) kart olarak gösterilebilen içerik
 * (C1, docs/kararlar.md K-C1-06). Uygulamayan modeller için App\Support\DailyWisdom\ShowcaseCard alan adlarından
 * (title/name, summary/excerpt/subtitle, slug) ve eski adres düzeninden (plan §4.12) kart üretir; modül kendi
 * alanları farklıysa bu arayüzü uygular.
 */
interface ShowcaseContent
{
    /** Kart başlığı. */
    public function showcaseTitle(): string;

    /** Kart metni (düz metin; kart en çok $length karakter gösterir). */
    public function showcaseExcerpt(int $length): string;

    /** Kaydın ziyaretçi adresi (site içi yol). */
    public function showcaseUrl(): string;
}
