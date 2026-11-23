# Karar kayıtları

Uygulama planını ([`uygulama-plani.md`](uygulama-plani.md)) uygularken alınan, planda veya teknik gereksinimlerde
açıkça yazmayan kararlar. Her kayıt: bağlam, karar, gerekçe. En yeni kayıt en sonda.

## A1 – İskelet, Docker ve araçlar (23-11-2026)

### K-A1-01 · İki PHP ayar kümesi: çalışma zamanı ve araçlar
- **Karar:** `docker/php/app.ini` (web, artisan, testler) üretimdeki `disable_functions` listesini içerir.
  Composer, PHPStan, Pint ve Rector `PHP_INI_SCAN_DIR=/usr/local/etc/php/conf.d-tools` ile `tools.ini` kullanır
  (`disable_functions` yok). `bin/composer` ve `bin/tool` araç kümesini; `bin/php`, `bin/artisan`, `bin/pest`,
  `bin/test` çalışma zamanı kümesini seçer. `bin/tool` yalnızca phpstan/pint/rector'ü kabul eder.
- **Gerekçe:** TG-ENV-03 ve TG-ARC-01 kapalı fonksiyona bağımlılığın yerelde hata vermesini ister; araçlar ise
  alt süreç (`proc_open`) açmak zorundadır. Testler `php artisan test` ile değil `vendor/bin/pest` ile ve
  paralel olmadan koşar (ikisi de `proc_open` gerektirir).
- **Not:** `app.ini`'deki liste asgari listedir (exec, shell_exec, system, passthru, proc_open, popen, symlink,
  link). Hostinger `phpinfo()` çıktısındaki tam liste ile değiştirilmelidir.

### K-A1-02 · Pest arch'ın fonksiyon denetimi disable_functions altında çalışmaz
- **Bağlam:** Pest'in `expect(['exec'])->not->toBeUsed()` kuralı fonksiyonları `function_exists()` ile tanır;
  kapalı fonksiyonlar "yok" sayıldığı için kural hiçbir şey yakalamaz (denendi).
- **Karar:** TG-TST-08'in fonksiyon kuralları (`env()` yalnızca `config/` altında; exec ailesi ve backtick yasak)
  `tests/Support/PhpSource.php` ile belirteç (token) taramasıyla uygulanır. Tarama sınıf dışı dosyaları da
  (routes, config, bootstrap, database, Blade) kapsar. Ayrıca `App` ad alanında `Process` facade'ı ve Symfony
  Process yasaktır.

### K-A1-03 · "Denetleyiciler sorgu yazmaz" kuralının kapsamı
- **Karar:** `App\Http\Controllers` altında `Illuminate\Database\*`, `DB` ve `Schema` kullanılamaz; ayrıca
  `query()`, `where*`, `orWhere*`, `*join`, `orderBy*`, `groupBy*`, `having*`, `*Raw`, `select*` metot çağrıları
  yasaktır. Denetleyici, model scope'ları (`Article::visible()`), rota model bağlama veya `App\Domain\…`
  sorgu sınıflarını kullanır.
- **Gerekçe:** Planın §2 "denetleyiciler sorgu yazmaz; sorgular model scope / Domain sorgu sınıflarında" kuralı.

### K-A1-04 · Laravel arch ön ayarı ve plan arasındaki çakışmalar
- **Karar:** `arch()->preset()->laravel()` kullanılır; `App\Providers\Filament` (…PanelProvider adlandırması),
  `App\Domain` ve `App\Filament` (plan gereği enum'lar modüllerinin yanında: `ContentStatus`, `NavigationGroup`)
  bu ön ayardan muaftır. `php` ve `security` ön ayarları muafiyetsiz uygulanır (md5, sha1, rand, unserialize,
  extract … yasak).

### K-A1-05 · Hostinger dizin düzeni (`.env` ve `app-data/`)
- **Karar:** `App\Foundation\Application` (Laravel `Application` alt sınıfı) `useHostingLayout()` ile:
  `dirname(base_path())/.env` varsa ve **uygulama kökünde `.env` yoksa** onu kullanır; `dirname(base_path())/app-data`
  varsa storage'ı oraya, config/routes/services/packages/events önbellek dosyalarını `app-data/bootstrap-cache/`
  altına yönlendirir. `APP_CONFIG_CACHE` gibi ortam değişkenleri yine önceliklidir.
- **Gerekçe:** TG-CFG-02/04. "Kökte .env varsa onu kullan" koşulu, üst dizinde tesadüfen duran bir `.env`
  dosyasının (örneğin depo içine açılmış bir worktree) yerel ortama karışmasını önler; üretimde `public_html`'de
  `.env` bulunmadığından davranış değişmez. `env()` çağrılmaz, yalnızca dosya varlığına bakılır.
- **Not:** Sunucuda `app-data/` altındaki `framework/{cache/data,sessions,views}`, `logs`, `app/private`,
  `backups` dizinleri `php artisan app:prepare-directories` ile oluşturulur; deploy sonrası adımlara (B4)
  eklenmelidir.

### K-A1-06 · `public/media` Git'te izlenmez; `.htaccess` çalışma zamanında üretilir
- **Karar:** `public/media/` tamamen `.gitignore`'dadır. PHP'yi kapatan `public/media/.htaccess` (TG-ENV-08)
  şablonu `resources/stubs/media.htaccess`'tedir ve `php artisan app:prepare-directories` her çalıştığında
  (dizin yoksa oluşturup) yeniden yazılır. İkinci savunma hattı olarak `public/.htaccess`, `/media/` altındaki
  betik uzantılarına (php, phtml, phar, cgi, pl, py, sh …) 403 döner.
- **Gerekçe:** TG-CI-09 depoda `public/media/` altında izlenen dosya olmasını yasaklar (deploy sunucudaki
  yüklenmiş dosyaların üzerine yazmamalı). `make lint` (lint-meta) bu kuralı denetler.

### K-A1-07 · Kök `.htaccess`
- **Karar:** Gizli dosyalar (`.well-known` hariç), uygulama dizinleri (`app`, `bootstrap`, `config`, `database`,
  `storage`, `vendor` …) ve araç dosyaları (`composer.*`, `artisan`, `*.md`, `*.yml`, `*.neon` …) 403 döner; geri
  kalan her istek `public/` altına iletilir. `public/.htaccess`'teki sondaki eğik çizgi yönlendirmesi, iletim
  sonrası `REQUEST_URI`'de oluşan `/public` önekini yönlendirme adresine eklemeyecek şekilde düzeltildi.
- **Yerel Apache:** Debian'ın `/icons/` takma adı (`mod_alias`) `public/icons` ile çakıştığı için Docker
  imajında kapatıldı; Hostinger'da eski site `/icons/` altından zaten sunulmaktadır.

### K-A1-08 · Medya diski
- **Karar:** `media` diski kökü `public_path('media')`, adresi `/media` (göreli). Laravel'in `public` ve `s3`
  diskleri kaldırıldı, `filesystems.links` boştur (storage:link yok). Varsayılan disk `local`
  (`storage/app/private`). Filament'in varsayılan dosya diski (`FILAMENT_FILESYSTEM_DISK`, varsayılanı `public`)
  medya modülünde (B2) `media` olarak ayarlanmalıdır.

### K-A1-09 · Filament varlıkları Git'te izlenmez
- **Karar:** `public/{css,js,fonts}/filament` `.gitignore`'dadır; `composer install` sonrası
  `filament:upgrade` (post-autoload-dump) onları üretir. Worktree'lerde `bin/worktree-setup`
  `filament:assets` çalıştırır. Deploy paketi CI'da `composer install` ile üretildiği için varlıklar pakette olur.

### K-A1-10 · Test veritabanı ve worktree'ler
- **Karar:** `bin/test`, paylaşılan `db` konteynerinde root ile `test_<git kökünün adı>` (küçük harf, `[a-z0-9_]`
  dışı karakterler `_`) veritabanını oluşturur, uygulama kullanıcısına yalnızca o veritabanında yetki verir ve
  Pest'i `APP_ENV=testing DB_DATABASE=test_…` ile koşar. `phpunit.xml`'deki `DB_DATABASE=test_aykuttosun` yalnızca
  doğrudan `vendor/bin/pest` içindir; geliştirme veritabanı testlerde asla kullanılmaz.
- **Bağlama:** `bin/*` betikleri git kökünü konteynere **aynı mutlak yolla** bağlar (worktree ise ortak `.git`
  dizini de). Böylece betikler her worktree'de çalışır ve hata çıktısındaki yollar ana makinedekiyle aynıdır.
- **Bağımlılıklar:** `bin/worktree-setup` `vendor/` ve `node_modules/` klasörlerini `cp -Rc` (APFS klonu) ile
  kopyalar; sembolik bağ kullanılmaz.

### K-A1-11 · Migration adları
- **Karar:** Laravel'in varsayılan `users`, `cache`, `jobs` migration'ları planın çekirdek bloğuna taşındı:
  `2026_11_23_000000`, `…000001`, `…000002`. A2 çekirdek sözleşmeleri `2026_11_23_000100` ve sonrasını kullanır.

### K-A1-12 · Oturum çerezi yerelde de Secure
- **Karar:** `session.secure` varsayılanı `true` (TG-SEC-04). Tarayıcılar `http://localhost` için Secure
  çerezleri kabul eder. Uygulamaya `localhost` dışındaki bir adla HTTP üzerinden erişilecekse (ör. Docker ağındaki
  Cypress konteynerinden `http://app`), o ortamda `SESSION_SECURE_COOKIE=false` verilmelidir.

### K-A1-13 · Parola özeti
- **Karar:** `config/hashing.php` sürücüsü sabit `argon2id`'dir (ortam değişkeniyle değiştirilemez). Testlerde
  maliyet `ARGON_MEMORY=1024`, `ARGON_TIME=1` ile düşürülür.

### K-A1-14 · Görsel işleme
- **Karar:** `config/image.php`: sürücü Imagick, eklenti yoksa GD; `strip=true` (EXIF temizlenir),
  `autoOrientation=true`. `Intervention\Image\ImageManager` ve `ImageManagerInterface` kapsayıcıda tekildir.

### K-A1-15 · Paket sürümleri
- **Karar:** `openspout/openspout` 4.x kullanılır; Filament 5 (`filament/actions`) `^4.23` istediği için 5.x
  kurulamaz. `laravel/pail` (pcntl ister) ve iskeletin `laravel/pao` paketi kaldırıldı; `laravel/tinker`
  yalnızca geliştirme bağımlılığıdır. Composer `platform.php` = `8.5.13` (sunucu sürümü).
- **Docker imajları:** `mariadb:11.8`, `axllent/mailpit:v1.34.0`, `node:24-alpine`, `php:8.5-apache`
  (sabit etiketler; `latest` yok).

### K-A1-16 · Ön yüz araçları
- **Karar:** ESLint (flat config), Prettier (+ `@shufo/prettier-plugin-blade` ile Blade biçimi), Stylelint
  (`stylelint-config-standard`). Birebir korunan `resources/css/site.css` için Stylelint'te yalnızca bu dosyaya
  özel biçim kuralları kapatıldı; Prettier bu dosyayı ve `database/legacy/` ile Markdown dokümanlarını denetlemez.
  `.npmrc` `ignore-scripts=true` (bağımlılık kurulum betikleri çalışmaz).

### K-A1-17 · Yazı tipleri
- **Bağlam:** Eski site yazı tiplerini Google Fonts'tan yükler (Amiri, Cinzel, Cormorant Garamond, Source Sans 3;
  `tools/template.html`). Depoda yazı tipi dosyası yoktur.
- **Karar:** A1'de yazı tipi indirilmedi. Site kabuğu (B3) yazı tiplerini kendi sunucumuzdan sunmalıdır (katı
  CSP ve KVKK açısından üçüncü taraf istek olmaması tercih edilir); `laravel-vite-plugin/fonts` bu iş için
  değerlendirilebilir.

### K-A1-18 · Eski sitenin simge ve logoları
- **Bağlam:** Plan §2 bunları `resources/legacy-media/` altında gösteriyordu.
- **Karar:** `icons/` → `public/icons/`, `logo/` → `public/brand/` olarak taşındı. PWA manifest'i ve favicon
  bu dosyaları doğrudan adresle ister (eski adresler `/icons/...` korunur); logolar varsayılan marka
  varlıklarıdır. Medya kütüphanesine aktarım (D4) gerekirse kaynak olarak bu dizinleri kullanır.
- **Not:** Eski `assets/app.js` taşınmadı; site kabuğu (B3) `git show origin/legacy:assets/app.js` ile okuyabilir.
  `database/legacy/data.js` A1 sırasında `legacy` dalının en güncel hâliyle eşitlendi; `legacy` dalı otomatik
  eşitlemeyle güncellenmeye devam ettiği için veri aktarımı (D4) öncesinde yeniden eşitlenmelidir.
