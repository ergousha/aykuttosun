<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legacy\LegacySourceError;
use App\Domain\Legacy\LegacyUrlMap;
use App\Support\Legacy\LegacyImporter;
use App\Support\Legacy\LegacyUrlChecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Eski sitenin her adresini uygulamaya sorar ve LegacyUrlMap beklentisiyle karşılaştırır (plan §4.12, TG §11 adım 5).
 * Veri aktarımından sonra hazırlık/üretimde çalıştırılır; --yaz ile eşleme raporunu (docs/eski-adresler.md) üretir.
 */
#[Signature('aktar:adresler
    {--yaz= : Eşleme raporunu bu Markdown dosyasına yaz (ör. docs/eski-adresler.md)}
    {--csv= : Denetim sonucunu bu CSV dosyasına da yaz}
    {--liste= : Eski dosya listesi (varsayılan database/legacy/eski-dosyalar.txt)}
    {--kaynak= : data.js ve risaleler.js dosyalarının dizini (başlık denetimi; varsayılan database/legacy)}')]
#[Description('Eski sitenin bütün adreslerinin yeni sitede doğru içeriğe (200) veya 301 ile yeni adrese gittiğini denetler')]
final class LegacyUrlsCommand extends Command
{
    public const string DEFAULT_LIST = 'legacy/eski-dosyalar.txt';

    public function handle(LegacyUrlChecker $checker): int
    {
        $list = $this->option('liste');
        $list = is_string($list) && $list !== '' ? $list : database_path(self::DEFAULT_LIST);

        if (! is_file($list)) {
            $this->components->error('Eski dosya listesi yok: '.$list);

            return self::FAILURE;
        }

        try {
            $source = $this->option('kaynak');
            $headings = LegacyUrlMap::expectedHeadings(LegacyImporter::dataset(is_string($source) && $source !== '' ? $source : null));
        } catch (LegacySourceError $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        $urls = LegacyUrlMap::fromFiles(LegacyUrlMap::parseList((string) file_get_contents($list)));
        $rows = [];
        $csv = [['eski_adres', 'tur', 'yeni_adres', 'beklenen', 'sonuc', 'durum', 'not']];
        $failed = 0;

        foreach ($urls as $url) {
            $check = $checker->check($url, $headings);
            $status = $check->pending ? 'BEKLİYOR' : ($check->ok ? 'TAMAM' : 'HATA');
            $failed += $check->ok ? 0 : 1;
            $rows[] = [$url->legacyPath, $url->kind->label(), $url->target ?? '—', $check->outcome, $status.($check->problem !== null ? ': '.$check->problem : '')];
            $csv[] = [$url->legacyPath, $url->kind->value, $url->target ?? '', $url->expectation(), $check->outcome, $status, $check->problem ?? $url->note];
        }

        $this->table(['Eski adres', 'Tür', 'Yeni adres', 'Sonuç', 'Durum'], $rows);

        $markdown = $this->option('yaz');

        if (is_string($markdown) && $markdown !== '') {
            File::put($markdown, LegacyUrlMap::markdown($urls));
            $this->components->info('Eşleme raporu yazıldı: '.$markdown);
        }

        $csvPath = $this->option('csv');

        if (is_string($csvPath) && $csvPath !== '') {
            $handle = fopen($csvPath, 'w');

            if ($handle !== false) {
                foreach ($csv as $line) {
                    fputcsv($handle, $line, escape: '');
                }

                fclose($handle);
                $this->components->info('CSV yazıldı: '.$csvPath);
            }
        }

        if ($failed > 0) {
            $this->components->error($failed.' eski adres beklendiği gibi açılmadı.');

            return self::FAILURE;
        }

        $this->components->info(count($urls).' eski adresin hepsi beklendiği gibi.');

        return self::SUCCESS;
    }
}
