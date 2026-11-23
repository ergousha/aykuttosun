<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Audit\AuditLogger;
use Illuminate\Database\Seeder;

/**
 * Çekirdek tohumlar + modül tohumları. Modüller database/seeders/Modules/<Ad>Seeder.php dosyası ekler
 * (Database\Seeders\Modules ad alanı); bu sınıf onları dosya adı sırasıyla otomatik bulur ve çalıştırır.
 * Tohumlar tekrar çalıştırılabilir (idempotent) olmalıdır. Model olayları açıktır (slug, arama metni,
 * sürüm geçmişi oluşur); yalnızca denetim kaydı tutulmaz.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        AuditLogger::withoutLogging(function (): void {
            $this->call([
                RoleSeeder::class,
                SettingsSeeder::class,
            ]);

            // Sahte giriş bilgileri yalnızca yerel ve test ortamında (README "Yerel kullanıcılar").
            if (app()->environment(['local', 'testing'])) {
                $this->call(DevelopmentUserSeeder::class);
            }

            $this->call(self::moduleSeeders());
        });
    }

    /**
     * @return list<class-string<Seeder>>
     */
    public static function moduleSeeders(): array
    {
        $files = glob(__DIR__.'/Modules/*Seeder.php');
        $files = $files === false ? [] : $files;
        sort($files);

        $seeders = [];

        foreach ($files as $file) {
            $class = __NAMESPACE__.'\\Modules\\'.basename($file, '.php');

            if (is_subclass_of($class, Seeder::class)) {
                $seeders[] = $class;
            }
        }

        return $seeders;
    }
}
