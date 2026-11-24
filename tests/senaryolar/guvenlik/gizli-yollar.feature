# language: tr
@duman @TG-ENV-07
Özellik: Gizli yollar web'den erişilemez
  Uygulama kökü public_html'dedir; yalnızca public/ içeriği sunulur. Gizli bilgi, bağımlılık ve çalışma
  zamanı dosyalarına yapılan istekler 403 veya 404 döner. Her deploy sonrasında da koşar.

  Senaryo taslağı: <adres> adresine erişilemez
    Eğer ki ziyaretçi "<adres>" adresini isterse
    O zaman erişim reddedilir veya adres bulunamaz

    Örnekler:
      | adres                    |
      | /.env                    |
      | /.git/config             |
      | /composer.json           |
      | /composer.lock           |
      | /artisan                 |
      | /vendor/autoload.php     |
      | /storage/logs/laravel.log |
      | /bootstrap/cache/config.php |
      | /bootstrap/app.php       |
      | /config/app.php          |
      | /database/legacy/data.js |
      | /media/deneme.php        |
