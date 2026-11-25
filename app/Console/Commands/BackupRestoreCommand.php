<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Backups\BackupRestorer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Number;
use RuntimeException;

/**
 * Yedekten geri yükleme ve aylık geri yükleme denemesi (TG-DB-11; adımlar docs/gecis.md "Yedekten geri yükleme").
 * Hedef veritabanı açıkça verilir; uygulamanın kendi veritabanına yükleme ayrıca onay ister. Sonunda tabloların satır
 * sayıları ve medya dosya sayısı yedeğin manifestiyle karşılaştırılır; uyuşmazlık varsa komut başarısız döner.
 */
#[Signature('yedek:geri-yukle
    {dosya : Yedek dosyasının yolu (.tar)}
    {--veritabani= : Hedef veritabanının adı (aynı sunucu ve kullanıcı)}
    {--medya= : Medya dosyalarının açılacağı dizin (verilmezse medya açılmaz)}
    {--bosalt : Hedef veritabanı boş değilse önce bütün tablolarını siler}
    {--zorla : Uygulamanın kendi veritabanına yüklerken onay sormaz}')]
#[Description('Yedeği (veritabanı + medya) bir veritabanına ve dizine geri yükler ve doğrular')]
final class BackupRestoreCommand extends Command
{
    public const string CONNECTION = 'yedek_geri_yukleme';

    public function handle(BackupRestorer $restorer, Config $config, DatabaseManager $databases): int
    {
        $archive = (string) $this->argument('dosya');
        $database = $this->option('veritabani');

        if (! is_string($database) || preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
            $this->components->error('--veritabani= ile hedef veritabanının adını verin (harf, rakam, alt çizgi).');

            return self::INVALID;
        }

        $default = $config->get('database.default');
        $settings = $config->get('database.connections.'.(is_string($default) ? $default : ''));

        if (! is_array($settings)) {
            $this->components->error('Varsayılan veritabanı bağlantısı bulunamadı.');

            return self::FAILURE;
        }

        $ownDatabase = ($settings['database'] ?? null) === $database;

        if ($ownDatabase && ! $this->option('zorla') && ! $this->confirm(sprintf('"%s" uygulamanın kendi veritabanı. Bütün verisi yedektekiyle değiştirilecek. Devam edilsin mi?', $database))) {
            return self::FAILURE;
        }

        $config->set('database.connections.'.self::CONNECTION, array_replace($settings, ['database' => $database]));
        $databases->purge(self::CONNECTION);

        $media = $this->option('medya');

        try {
            $report = $restorer->restore($archive, self::CONNECTION, is_string($media) && $media !== '' ? $media : null, (bool) $this->option('bosalt'));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            $databases->purge(self::CONNECTION);
        }

        if ($ownDatabase) {
            // Ayarlar ve tam sayfa önbelleği eski veriden kalmasın (K-A2-10).
            Artisan::call('cache:clear');
        }

        $this->components->twoColumnDetail('Yedek', (string) ($report->manifest['name'] ?? basename($archive)));
        $this->components->twoColumnDetail('SQL ifadesi', (string) $report->statements);
        $this->components->twoColumnDetail('Tablo / satır', count($report->tables).' / '.array_sum($report->tables));
        $this->components->twoColumnDetail('Medya dosyası', $report->mediaFiles.' ('.Number::fileSize($report->mediaBytes, precision: 1).')');

        foreach ($report->mismatches as $table => $counts) {
            $this->components->warn(sprintf('%s: yedekte %d satır, geri yüklenen %d', $table, $counts['expected'], $counts['actual']));
        }

        $mediaChecked = is_string($media) && $media !== '';

        if ($report->mismatches !== [] || ($mediaChecked && $report->mediaFiles !== $report->expectedMediaFiles())) {
            $this->components->error('Geri yükleme doğrulanamadı.');

            return self::FAILURE;
        }

        $this->components->info('Geri yükleme tamamlandı ve manifestle doğrulandı.');

        return self::SUCCESS;
    }
}
