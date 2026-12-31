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

### K-A1-12 · Oturum çerezi yerelde de Secure (yerine geçen: K-B1-05)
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

## A2 – Çekirdek sözleşmeler (23-11-2026)

### K-A2-01 · Roller ve panel erişimi
- **Karar:** `roles` tablosu (`name` = `editor` | `admin`, `label`) ve `users.role_id` (yabancı anahtar,
  `restrictOnDelete`) + `users.is_active` (varsayılan `true`). Rol satırları başvuru verisi olduğu için
  migration içinde eklenir; `RoleSeeder` aynı işi tekrar edilebilir yapar. Rol adları
  `App\Domain\Access\RoleName` enum'undadır.
- **Panel:** `User::canAccessPanel()` yalnızca `is_active` ve rolü olan kullanıcıya `true` döner (Filament
  `FilamentUser`). `isEditor()` yalnızca Editör rolünde `true`dur (Admin için `false`); "içerik yönetebilir mi"
  sorusu için `canManageContent()` (etkin ve Editör ya da Admin) kullanılır.

### K-A2-02 · Yayın durumu geçişleri ve tarih kuralları (TG-APP-02)
- **Geçişler:** Taslak → Zamanlanmış/Yayında/Arşiv; Zamanlanmış → Taslak/Yayında/Arşiv; Yayında →
  Taslak/Zamanlanmış/Arşiv; Arşiv → Taslak/Yayında. Arşivden doğrudan zamanlamaya izin yoktur (önce taslağa
  alınır). Aynı durumda kalmak her zaman serbesttir.
- **Tarih:** Yayında'ya tarihsiz geçişte `published_at = şimdi`; geçmiş tarih korunur (geriye tarihli yayın,
  veri aktarımı); ileri tarih verilirse durum **Zamanlanmış** olur. Zamanlanmış için tarih zorunludur ve geçiş
  (ya da tarih değişikliği) anında ileri bir tarih olmalıdır. Tarihi geçmiş bir Zamanlanmış kaydın başka alanı
  değiştirilip kaydedilebilir. Taslak ve Arşiv tarihi olduğu gibi korur.
- **Uygulama:** `HasPublication` her kayıtta (status veya published_at değiştiyse) durum makinesini çalıştırır;
  ihlal `ValidationException` (anahtar `status` veya `published_at`, Türkçe mesaj) olarak döner, 500 değil.
  Görünürlük yalnızca sorgu anında `status IN (published, scheduled) AND published_at <= now()` ile belirlenir;
  zamanlanmış yayın için cron yoktur. Panelde `effectiveStatus()` tarihi gelmiş Zamanlanmış'ı "Yayında" gösterir.
  `published_at` kolonu `dateTime`'dır (TIMESTAMP 2038 sınırı ve oturum saat dilimi dönüşümü yok).

### K-A2-03 · Önizleme adresi (TG-APP-03 çekirdeği)
- **Karar:** `PreviewUrl` kendi HMAC-SHA256 imzasını üretir (anahtar `APP_KEY`, imza tür + kimlik + son kullanma
  zamanını kapsar, `hash_equals` ile doğrulanır). Biçim `/onizleme/{tür}/{kimlik}?expires=…&signature=…`,
  varsayılan süre 60 dakika. Saf PHP olduğu için DB'siz unit test edilir.
- Rota ve görünüm içerik modüllerine aittir; rota `App\Http\Middleware\VerifyPreviewSignature` kullanır
  (geçersiz/süresi dolmuş adres 403; yanıt `no-store` ve `X-Robots-Tag: noindex, nofollow`). Önizleme rotası
  `web` grubunda olmalıdır (önbelleğe girmez). `frame-ancestors 'self'` başlığı B1'in güvenlik başlıklarındadır.

### K-A2-04 · Sürüm geçmişi (TG-APP-04, TG-DB-09)
- **Karar:** Anlık görüntü, modelin ham öznitelikleridir (`id`, zaman damgaları, `deleted_at`, `search_text`
  hariç). Yalnızca zaman damgası/silinme değiştiyse yeni sürüm yazılmaz. `restoreRevision()` içeriği geri koyar
  ama `status`, `published_at`, `slug`, `sort_order`, `created_by`, `updated_by` alanlarına dokunmaz (eski sürüme
  dönmek yayından kaldırmaz, adresi değiştirmez) ve içerik aynı olsa bile her zaman yeni bir `restored` sürümü
  yazar. `revisions.user_id` yabancı anahtar değildir (kullanıcı silinince satır değişmesin).
- **Yalnızca ekleme:** `Revision` ve `AuditLog` modelleri `updating`/`deleting` olaylarında `LogicException`
  fırlatır. Model dışı toplu sorgular (`query()->delete()`) bu korumayı atlar; uygulama kodu bunları kullanmaz.

### K-A2-05 · Denetim kaydı (TG-SEC-06)
- **Karar:** `audit_logs`: `user_id` (yabancı anahtar değil), `user_name` (o anki ad), `action`,
  `auditable_type/id`, `summary` (JSON), `created_at`. IP adresi ve kullanıcı aracısı saklanmaz.
- Kolon adı `changes` değil `summary`dir: Eloquent `Model` sınıfının korumalı `$changes` özelliğiyle çakışır.
- Özet yalnızca değişen alan **adlarını** içerir; ek olarak durum değişikliğinde `status.from/to`, kullanıcı rol
  değişikliğinde `role.from/to`. Gövde, parola veya şifreli alan değeri yazılmaz. `updated_at`, `remember_token`,
  `search_text`, `updated_by` değişiklikleri tek başına kayıt oluşturmaz (girişte remember_token yenilenmesi
  "düzenleme" sayılmaz).
- Kimlik modülü (B1) giriş, çıkış ve başarısız giriş için `AuditLogger::log(AuditAction::Login, user: …)` çağırır.
  Tohumlama ve veri aktarımı `AuditLogger::withoutLogging(fn () => …)` ile kayıt tutmadan çalışır.

### K-A2-06 · Slug (TG-APP-08)
- **Konum değişikliği:** Plan `HasTurkishSlug`'ı `app/Domain/Text` altında gösteriyordu; trait model katmanında
  olduğu için `app/Models/Concerns/HasTurkishSlug.php`'dedir (`TurkishSlugger` `app/Domain/Text`'te kalır). Plan
  §3 güncellendi.
- **Kurallar:** Slug boşsa kaynak alandan (varsayılan `title`) üretilir; editörün girdiği slug aynı kurallarla
  düzeltilir. Kayıtlı slug başlık değişince **değişmez**. Benzersizlik global scope'suz sorguyla, çöp
  kutusundakiler dahil denetlenir; çakışmada `-2`, `-3`… Türkçe dışı harfler `Str::ascii` ile Latin
  karşılığına çevrilir (Arapça başlık boş slug vermez); hiç harf yoksa `icerik`. En fazla 180 karakter.

### K-A2-07 · Arama ve normalleştirme (TG-DB-06)
- **Karar:** `search_text` = `TurkishNormalizer::searchable()` (Türkçe küçük harf İ→i, I→ı; â/î/û sadeleşir;
  harf/rakam dışı her şey boşluk). Sorguya da aynı fonksiyon uygulanır. 3+ harfli kelimeler
  `MATCH … AGAINST ('+kelime* …' IN BOOLEAN MODE)` (önek eşleşmesi), 1–2 harfli kelimeler `LIKE '%…%'` ile
  aranır; tüm kelimeler bulunmalıdır. Kullanıcı girdisi yalnızca harf/rakam olarak bağlanır (operatör
  enjeksiyonu yok, TG-DB-05).
- **Not:** `utf8mb4_unicode_ci` karşılaştırması ü/u, ö/o, ç/c farkını da gözetmez; arama bu yüzden ek olarak
  "tevekkul" ile "tevekkül"ü bulur. InnoDB'nin varsayılan (İngilizce) durdurma kelimeleri ("the", "for", "with" …)
  aranamaz; Türkçe içerikte pratik etkisi yoktur.
- **Test:** InnoDB FULLTEXT yalnızca commit edilmiş satırları görür. Arama testleri
  `Tests\Support\CommitsForFullText` ile RefreshDatabase işlemini kapatır ve test sonunda tabloları boşaltır.

### K-A2-08 · İçerik blokları ve eski sitenin işaretlemesi
- **Veri biçimi:** Filament Builder çıktısı: `list<{type, data}>`. Türler ve alanlar `BlockType`'ta yazılıdır.
  `BlockRenderer` her metni kaçışlar; çıktıdaki etiketlerin tamamı sabit işaretlemedir (HTML temizleyiciye gerek
  yoktur).
- **Sınıflar:** Eski `paras()` ve `P.risale()` ile aynı: `p.dropcap` (ilk normal paragraf,
  `RenderOptions::article()`), tamamı italik ilk paragraf `p.subtitle`, `p.ar[dir=rtl][lang=ar]`,
  `blockquote.r-q > p + cite`, `p.r-v` (beyit), `p.r-sign`, risalede `h2.r-h` (`RenderOptions::risale()`).
  Sarmalayıcı (`<div class="prose">`, `prose risale`, `prose poem`) şablona aittir.
- **Yeni sınıflar (B3 CSS eklemeli):** `ul.r-list` (`list-style: none; padding-left: 0` — maddeler `li.r-li` ile
  eski "•" stilini alır), `ol.r-list-ol`, `sup.fn-ref`, `section.footnotes`, `a.fn-back`, `span.r-sign-date`.
- **Bilinçli fark:** Paragraf içindeki tek satır sonu `<br>` olur (eski site boşluk olarak gösteriyordu; eski
  metinlerde bu satır sonları alıntı kaynağı ve liste gibi yazarın bilinçli kırılımlarıdır).
- **Çapalar:** H2 kimlikleri Türkçe slug'dır (`bolum-1` değil), tekrarlarda `-2`; `TableOfContents` ile
  `BlockRenderer` aynı kimlikleri üretir.
- **Dipnotlar:** Editör `[n]` ile gönderir; yayında ilk gönderme sırasıyla 1'den numaralanır, gönderilmeyenler
  sona eklenir, karşılığı olmayan `[n]` metin olarak kalır.
- **Aktarım:** `LegacyTextConverter::fromBody()` (makale/deneme) ve `fromRisaleBlocks()` (risaleler.js) D4'ün
  kaynağıdır; gerçek `database/legacy/risaleler.js` ile test edilir. Şiirlerin dönüşümü C3'e aittir.

### K-A2-09 · HTML temizleyici (TG-SEC-08)
- **Karar:** HTMLPurifier izin listesi: `p[dir|lang], br, strong, b, em, i, u, s, sup, sub, blockquote, cite,
  h2–h4, ul, ol, li, a[href|title|target], span[dir|lang]`; bağlantı şemaları http, https, mailto, tel;
  `target=_blank` bağlantılara `rel="noreferrer noopener"`. Tanım önbelleği
  `storage/framework/cache/htmlpurifier` (yazılamazsa önbelleksiz çalışır).

### K-A2-10 · Ayarlar (TG-CFG-09)
- **Karar:** `settings.value` JSON'dur; `is_encrypted` satırlarda değer, `Crypt::encryptString(json)` sonucunun
  JSON dizgisidir ve önbellekte de şifreli durur. Tüm ayarlar varsayılan önbellek deposunda tek girdidedir
  (`settings:all`); `Setting` kaydedilince/silinince önbellek temizlenir ve tam sayfa önbelleği sürümü artar.
  Çözülemeyen değer (ör. APP_KEY değişti) varsayılana düşer.
- `SettingsSeeder` var olan değerlerin üzerine yazmaz ve tabloya bakar (önbelleğe değil); üretimde de güvenle
  çalıştırılabilir. Veritabanı yedekten geri yüklendiğinde (D3) `php artisan cache:clear` gerekir.

### K-A2-11 · CSP nonce ve tam sayfa önbelleği (TG-APP-24)
- **Nonce:** `App\Support\Csp\CspNonce` kapsayıcıda `scoped`; 18 rastgele bayt, base64url (24 karakter).
  Blade: `csp_nonce()`. Güvenlik başlıkları ara katmanı (B1) aynı değeri kullanır.
- **Önbellek:** `App\Support\PageCache\PageCache` + `App\Http\Middleware\CachePublicPage` (ara katman
  `App\Http` altında, çünkü Laravel arch ön ayarı `App\Http`'nin yalnızca `App\Http`/`App\Providers`'ta
  kullanılmasını ister). Saklama koşulu: GET, sorgu dizesi yok, oturum çerezi ve Authorization yok, yanıt 200 +
  `text/html`, çerez yazmıyor, `Cache-Control: no-store` yok (`PageCache::markUncacheable()`). Gövdedeki nonce
  `CspNonce::PLACEHOLDER` ile saklanır, sunarken taze nonce konur. Anahtar sürüm numarası içerir;
  `PageCache::bump()` tüm sayfaları geçersiz kılar (HasPublication modelleri ve ayarlar otomatik). Ayarlar:
  `config/page-cache.php` (`PAGE_CACHE_ENABLED`, `PAGE_CACHE_STORE`=file, testlerde array; TTL 7 gün).
- **Sıra:** Güvenlik başlıkları (B1) ve sayfa görüntüleme sayacı (D3) `site` grubunda `CachePublicPage`'in
  **önüne** eklenmelidir; aksi hâlde önbellekten sunulan (HIT) yanıtlara uygulanmazlar.
- **Not:** Livewire, aynı istekte bir bileşen çizildiyse `</html>` içeren yanıtlara kendi betiklerini ekler
  (`inject_assets`). Üretimde ziyaretçi isteğinde bileşen çizilmediği için etkisizdir; testlerde statik bayrak
  istekler arasında kaldığından içerik karşılaştırmaları tam gövde yerine işaret metniyle yapılır.

### K-A2-12 · Rota grupları
- **Karar:** `routes/web.php` artık `web` grubuyla değil, grupsuz yüklenir; her `routes/site/*.php` dosyası
  rotalarını açıkça `Route::middleware('site')` (oturum/çerez/CSRF yok, tam sayfa önbelleği) veya
  `Route::middleware('web')` (formlar, CSRF zorunlu) içine koyar. `tests/Feature/Altyapi/RouteGroupsTest.php`
  grubu olmayan rotayı (panel/livewire hariç) yakalar.
- `local` diskinde `serve` kapatıldı: Laravel'in `storage/{path}` rotası kaydedilmez (özel dosyalar adresle
  sunulmaz; medya `public/media`'dan Apache ile sunulur).

### K-A2-13 · Panel menüsü ve saat dilimi
- **Karar:** `App\Filament\NavigationGroup` enum'u (Günlük Hikmet, Yazılar, Külliyat, Sohbetler, Etkinlikler,
  Medya, Site, Yönetim) panel sağlayıcısında `navigationGroups(NavigationGroup::class)` ile sırasıyla kayıtlıdır.
  Kaynaklar `protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Writings;` kullanır.
- `FilamentTimezone::set(config('app.display_timezone'))`: panelde tarih seçicileri, tablo kolonları ve
  infolist alanları İstanbul saatiyle gösterilir, veritabanına UTC yazılır.

### K-A2-14 · İçerik modülleri için ortak parçalar
- `App\Support\Database\ContentColumns::add($table)`: TG-DB-04 ortak kolonları (slug unique, status,
  published_at, sort_order, search_text + FULLTEXT, created_by, updated_by, zaman damgaları, deleted_at,
  (status, published_at) indeksi). `ContentColumns::add($table, searchable: false)` arama kolonunu atlar.
- `App\Models\Concerns\TracksAuthors`: created_by/updated_by doldurur (`creator()`, `lastEditor()`).
- `App\Policies\ContentPolicy` (soyut): etkin Editör ve Admin her şeyi, `forceDelete`/`forceDeleteAny`
  yalnızca Admin. Filament toplu işlemleri için `*Any` ve `reorder` metotları da vardır.
- Örnek kullanım: `tests/Support/Models/TestArticle.php` (yalnızca test).

### K-A2-15 · Test altyapısı
- **Karar:** `RefreshDatabase` `tests/Pest.php` yerine `Tests\TestCase`'tedir (trait Pest'in ürettiği sınıfa
  eklenince `migrateFreshUsing()` geçersiz kalıyordu). `migrate:fresh` ek olarak
  `tests/Support/Database/Migrations` yolunu çalıştırır: yalnızca teste özel tablolar (ör. `test_articles`)
  oradadır, gerçek migration'larda sahte tablo yoktur. Bu migration'lar `9999_…` önekiyle en son çalışır.
- PHPStan, çekirdek trait'lerin bir model bağlamında analiz edilmesi için `tests/Support/Models` ve
  `tests/Support/Policies` dizinlerini de tarar.
- Migration gidiş-dönüşü (TG-DB-03) testte değil, komutla doğrulanır (`migrate:fresh --seed`,
  `migrate:rollback`, `migrate`); CI'daki karşılığı B4'tedir. Test içinde rollback, test migration yolu ve
  RefreshDatabase işlemiyle çakışır.

### K-A2-16 · Tohumlar
- **Karar:** `DatabaseSeeder` sırasıyla `RoleSeeder`, `SettingsSeeder`, (yalnızca local/testing)
  `DevelopmentUserSeeder` ve `database/seeders/Modules/*Seeder.php` dosyalarını (dosya adı sırasıyla,
  `Database\Seeders\Modules` ad alanı) çalıştırır. Model olayları açıktır (slug, arama metni, sürüm oluşur);
  yalnızca denetim kaydı kapalıdır. Modül tohumları tekrar çalıştırılabilir olmalı ve üretimde sahte veri
  üretmemek için ortamı kendileri denetlemelidir.
- Sahte yerel kullanıcılar README'de yazılıdır.

### K-A2-17 · Migration'lar
- Çekirdek blok: `2026_11_23_000100` roles, `…000101` users.role_id + is_active, `…000110` settings,
  `…000120` revisions, `…000130` audit_logs. Sonraki çekirdek ekleri `…000140`'tan devam eder.

## A-D – Dalga A doğrulama düzeltmeleri (23-11-2026)

Bağımsız doğrulamada bulunan açıklar ve kararlar. Her düzeltmenin onu yeniden üreten bir testi vardır (TG-TST-10).

### K-AD-01 · Zamanlayıcı ve kuyruk (TG-ARC-01, TG-ARC-02)
- **Karar:** Kuyruk `routes/console.php`'de `Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty',
  '--max-time' => 50, '--tries' => 3]))->name('queue-work')->everyMinute()->withoutOverlapping(5)` ile her dakika
  aynı süreçte boşaltılır. `Schedule::command` yeni bir PHP süreci (`proc_open`) başlatır; sunucuda kapalı olduğu
  için iş sessizce düşer.
- **Zorlama:** `tests/Feature/Altyapi/ScheduleTest.php` tüm zamanlanmış olayların `CallbackEvent` olduğunu
  denetler; mimari test `Schedule::command/exec` ve `$schedule->command/exec` çağrılarını tüm uygulama
  dosyalarında (routes, bootstrap, config dahil) yasaklar.

### K-AD-02 · Mimari kuralların genişletilmesi (K-A1-02 ve K-A1-03'ün yerine geçer)
- Kurallar `tests/Support/ArchRules.php`'dedir; `tests/Arch/ArchRulesTest.php` bilinen atlatma örnekleriyle sınar.
- Kapalı fonksiyonlar `\ad(`, `namespace\ad(`, `use function … as x` ve dizgi callable (`call_user_func('exec')`,
  `array_map('system', …)`, `$f = 'exec'; $f()`, `('exec')()`) biçimlerinde de yakalanır. Sıradan dizgiler
  (`'link'`, `'system'`) yakalanmaz; PDO'nun `->exec()` metodu serbesttir.
- Blade şablonları hem ham metinde (`ad(` ve `\ad(`) hem de PHP'ye derlenip belirteç taramasıyla denetlenir.
- Process API'si (facade, `Illuminate\Process`, Symfony Process, global takma ad, sınıf adı dizgisi) yalnızca
  `App` sınıflarında değil tüm uygulama dosyalarında yasaktır.
- Denetleyicilerde ek olarak `latest/oldest/take/skip/limit/offset`, `*paginate`, `find*`, `firstWhere/firstOrFail`,
  `withCount` vb. ve `App\Models` sınıflarına yerel scope, `create` ve `make` dışındaki statik çağrılar
  (`User::all()`, `::count()`, `::with()` …) yasaktır. Request/Collection ile çakışan adlar (`all`, `count`,
  `with`) yalnızca model sınıfına statik çağrıda yakalanır.

### K-AD-03 · Boş app-data ile açılış (TG-CFG-04)
- **Karar:** `App\Foundation\Application::useAppDataPath()` storage'ı app-data'ya taşımadan önce açılış için
  gereken iskeleti `mkdir` ile oluşturur (`app/private`, `framework/cache/data`, `framework/sessions`,
  `framework/views`, `logs`, `bootstrap-cache`). İlk deploy'da `framework/views` yokken `view.compiled` false
  oluyor ve her artisan komutu (app:prepare-directories dahil) servis sağlayıcı açılışında düşüyordu.

### K-AD-04 · Zamanlanmış yayın ve tam sayfa önbelleği (TG-APP-02, TG-APP-24)
- **Karar:** HasPublication, ileri tarihli görünür içerik kaydedilince `PageCache::bumpAt($published_at)` çağırır.
  Anlar önbellekte artan sırada bir liste olarak tutulur (`page-cache:scheduled`); `version()` her istekte vadesi
  gelen anları düşürür ve sürümü bir kez artırır. Böylece zamanlanmış makale, cron olmadan, saati geçtikten sonraki
  ilk istekte önbellekli sayfalarda da görünür. Liste değişiklikleri önbellek kilidiyle yapılır.
- İptal edilen veya tarihi değiştirilen zamanlamanın eski anı listede kalır; yalnızca gereksiz bir geçersizleştirme
  yapar. Önbellek deposu tümüyle temizlenirse (`cache:clear`) liste de silinir; sayfalar da silindiği için yeniden
  üretilir, ancak o andan sonra kaydedilmiş zamanlamalar için yeniden kayıt gerekir (içerik yeniden kaydedilince
  eklenir).
- **Yarış:** Önbellek anahtarı (sürümüyle) sayfa üretilmeden önce alınır ve `get($key, …)`/`put($key, …)`'a verilir;
  üretim sırasında sürüm artarsa eski HTML eski sürümün anahtarına yazılır ve bir daha sunulmaz.

### K-AD-05 · İçindekiler çapaları ve dipnotlar
- **Karar:** "dipnot" ile başlayan başlık slug'larının önüne `bolum-` eklenir (`Dipnot 1` → `bolum-dipnot-1`);
  dipnot (`dipnot-N`) ve gönderme (`dipnot-ref-N`) kimlikleriyle çakışma olmaz.

## B1 – Kimlik ve güvenlik (24-11-2026)

### K-B1-01 · Parola kuralları (TG-SEC-01)
- **Karar:** Özet sürücüsü `argon2id` (K-A1-13, testle doğrulanır). `Password::defaults()` = en az 12, en çok 255
  karakter + `uncompromised()` (`App\Providers\SecurityServiceProvider`). Filament'in profil ve parola sıfırlama
  sayfaları ile kullanıcı formu `Password::default()` kullanır; ayrı kural yazılmaz.
- Karakter sınıfı (büyük harf, rakam, simge) zorunluluğu yoktur: TG yalnızca uzunluk ve sızıntı listesi ister; uzun
  parola cümleleri ("üç kelimelik parola") teşvik edilir.

### K-B1-02 · Sızıntı denetimi servise ulaşılamazsa
- **Bağlam:** `uncompromised()` Have I Been Pwned aralık API'sini çağırır (k-anonimlik: SHA-1 özetinin yalnızca ilk 5
  karakteri gider; parola veya tam özet gönderilmez).
- **Karar:** Servis yanıt vermezse (5 sn zaman aşımı, `SecurityServiceProvider::PWNED_TIMEOUT`) parola **kabul edilir**
  ve hata günlüğe yazılır (Laravel `NotPwnedVerifier` davranışı). Gerekçe: iki-üç kişilik bir panelde dış servisin
  kesintisi Yöneticinin kullanıcı ekleyememesine veya parola sıfırlayamamasına yol açmamalı; 12 karakter sınırı,
  Argon2id ve kademeli giriş koruması yine geçerlidir. Bir isteğin izin listesine takılması da aynı yoldan günlüğe düşer.

### K-B1-03 · Dış HTTP izin listesi (plan §4.10, TG-SEC-16 mekanizması)
- **Karar:** `App\Support\Http\OutboundAllowlist`, `Http::globalMiddleware()` ile Laravel Http istemcisinin **her**
  isteğine (Http::fake altındakiler dahil) uygulanan Guzzle ara katmanıdır. Liste `config/services.php`
  `outbound_allowlist`: `"ana.makine"` (yalnızca https:443), `"*.alan.adi"` (alt alan adları) veya tam köken
  `"http://whatsapp-mock:8090"`. Ortama özel ek adresler `OUTBOUND_ALLOWLIST_EXTRA` (virgülle) ile verilir. İzinsiz
  istek gönderilmeden `App\Exceptions\OutboundRequestBlocked` fırlatır (iletide sorgu dizesi ve kullanıcı bilgisi yok).
- Şu an listede yalnızca `api.pwnedpasswords.com` vardır. D2 (WhatsApp Graph API, yerel taklit) ve D1 (bot doğrulama)
  kendi adreslerini ekler. Doğrudan Guzzle/cURL kullanımı bu korumayı atlar; uygulama kodu yalnızca `Http` facade'ını
  kullanır (`allow_url_fopen` zaten kapalıdır).
- **Testler:** `Tests\TestCase` her testte `Http::preventStrayRequests()` çağırır; taklit edilmeyen dış istek testte
  hata verir (TG-TST-06).

### K-B1-04 · Kademeli hatalı giriş koruması (TG-SEC-02, plan §4.8)
- **Karar:** `App\Support\Auth\LoginThrottle` + `login_attempts` tablosu; takvim `App\Domain\Security\LockoutSchedule`
  (saf PHP): her 5 hatada sırasıyla 1, 5, 15, 60 dk; sonrasında her 5 hatada 60 dk. Sayaçlar ayrı ayrı **hesap**
  (girilen e-posta, küçük harfe çevrilmiş) ve **IP** içindir; ikisinden biri beklemedeyse doğru parola da reddedilir.
  Ayarlar `config/security.php` `login_throttle`.
- Var olmayan e-posta da sayılır ve aynı iletiyi alır; ileti hesabın varlığını belli etmez ("Bu kimlik bilgileri
  kayıtlarımızla eşleşmiyor." / "Çok fazla hatalı deneme. N dakika sonra tekrar deneyin.").
- Bekleme sırasında yapılan denemeler sayılmaz (sayaç sonsuza tırmanmaz). Son hatadan 24 saat sonra sayaç sıfırlanır.
  Başarılı giriş **hesap** sayacını siler; IP sayacı kalır. Eski satırlar her hatalı denemede 1/50 olasılıkla
  temizlenir (zamanlayıcı gerekmez).
- `key` kolonu e-posta/IP'nin APP_KEY ile HMAC-SHA256 özetidir; tabloda kişisel veri yoktur.
- Filament'in yerleşik "IP başına dakikada 5 giriş" sınırı adlandırılmış `login` sınırlayıcısıyla (K-B1-10)
  değiştirildi. İki adımlı doğrulama kodu denemeleri bu sayaca girmez; onları Filament kullanıcı başına sınırlar.
- Denetim kaydına her başarısız giriş `login_failed` olarak yazılır; özet yalnızca nedeni içerir
  (`invalid_credentials`, `unknown_account`, `inactive`, `locked`). Girilen e-posta ve IP yazılmaz (K-A2-05).

### K-B1-05 · Oturum (TG-SEC-04) — K-A1-12'nin yerine geçer
- **Hareketsizlik:** `SESSION_LIFETIME=30` (veritabanı oturumu; her istekte yenilenir). Giriş formunda **"Beni hatırla"
  yoktur**: kalıcı giriş çerezi 30 dakika kuralını delerdi. Özet bileşenleri kendiliğinden yenilenmez (polling kapalı);
  açık bırakılan sekme oturumu canlı tutmaz.
- **Kimlik yenileme:** Filament giriş sonrası `session()->regenerate()` çağırır (testle doğrulanır).
- **Çerez:** HttpOnly, SameSite=Lax; `Secure` varsayılanı `APP_ENV=local` dışında her ortamda açıktır
  (`SESSION_SECURE_COOKIE` ile zorlanabilir). Gerekçe: yerel geliştirme düz HTTP'dir (http://localhost:8080) ve
  Safari, Chrome/Firefox'un aksine `http://localhost` üzerinde Secure çerezi kabul etmez; giriş sonrası boş/beyaz panel
  görülür. Üretim ve hazırlık ortamı `APP_ENV=production`/`staging` olduğundan etkilenmez.
- **Oturum kapatma:** `App\Support\Auth\SessionTerminator`; kullanıcının parolası değişince (sıfırlama, Yönetici
  düzenlemesi, profil) veya hesabı devre dışı kalınca o kullanıcının `sessions` satırları silinir ve "beni hatırla"
  belirteci yenilenir. Kullanıcı kendi parolasını profilden değiştiriyorsa yalnızca **diğer** oturumları kapanır.
  Tetikleyici `User::updated` dinleyicisidir (SecurityServiceProvider); her yolu (panel, tinker, içe aktarma) kapsar.

### K-B1-06 · Parola sıfırlama (TG-SEC-03)
- **Karar:** Filament `passwordReset()` sayfaları (`App\Filament\Auth\RequestPasswordReset`, `ResetPassword`).
  Bağlantı imzalı, 60 dk geçerli (`auth.passwords.users.expire`) ve tek kullanımlıktır (Laravel broker belirteci
  sıfırlamada siler; yeni istek eskisini geçersiz kılar). Aynı adrese 60 sn içinde ikinci bağlantı gönderilmez.
- İstek sayfası her durumda "Bu adres kayıtlıysa … gönderildi" der (kayıtsız adres, kısa sürede tekrar); devre dışı
  kullanıcıya e-posta gitmez. Sıfırlama sonrası kullanıcının **tüm** oturumları kapanır (K-B1-05).
- Yönetici kullanıcı listesinden "Parola sıfırlama bağlantısı gönder" ile aynı e-postayı tetikleyebilir; yeni
  kullanıcıya parola söylemek yerine bu tercih edilir. Yerelde e-postalar Mailpit'e düşer (http://localhost:8025).

### K-B1-07 · İki adımlı doğrulama (TG-SEC-05)
- **Karar:** Filament 5'in yerleşik uygulama doğrulaması (TOTP, `AppAuthentication::make()->recoverable()`); 8
  kurtarma kodu (Argon2id özetli), gizli anahtar `encrypted` cast ile şifreli (`users.app_authentication_secret`,
  `…_recovery_codes`, migration `2026_11_23_001010`). Kurulum ve kapatma profil sayfasındadır (`/panel/profile`);
  QR kodu sunucuda data: adresi olarak üretilir (dış istek yok).
- **Zorunlu değil:** TG-SEC-05 "Admin rolü için … desteklenir" der. Filament'in `isRequired` bayrağı panel geneli ve
  rota kaydında bir kez değerlendirilir (rol bazında zorunlu kılmak özel ara katman ister); ayrıca zorunluluk yerel
  geliştirmede her girişte kod istemek demektir. Bu yüzden isteğe bağlıdır ve Editörler de kullanabilir. Üretimde
  Yönetici hesabının ilk girişte kurması `docs/gecis.md`'de adım olarak yer almalıdır (Dalga E).
- Doğrulama kodu girilmeden oturum açılmaz; kurtarma kodu tek kullanımlıktır (testler `TwoFactorTest`).

### K-B1-08 · Güvenlik başlıkları global ara katmandır (TG-SEC-09)
- **Karar:** `App\Http\Middleware\SecurityHeaders` ve `ForceHttps` `bootstrap/app.php`'de `$middleware->prepend()` ile
  **global** ve en dıştadır (plan "site grubunda CachePublicPage'in önüne" diyordu). Global olmak bunu kapsar ve
  fazlasını sağlar: önbellekten sunulan (HIT) sayfalar, `web` rotaları, panel, Livewire uç noktaları, 404/500 hata
  yanıtları ve /health aynı başlıkları alır; bir grubun unutulması mümkün değildir. Başlıklar yanıt döndükten sonra
  eklendiği için önbelleğe CSP başlığı yazılmaz; her HIT yanıtı o isteğin taze nonce'unu taşır.
- **Başlıklar:** `Content-Security-Policy` (K-B1-09), `Strict-Transport-Security: max-age=31536000; includeSubDomains`
  (yalnızca HTTPS isteklerinde), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`,
  `X-Frame-Options: DENY` (önizleme `/onizleme/*`: `SAMEORIGIN` + `frame-ancestors 'self'`),
  `Permissions-Policy` (kamera, mikrofon, konum, ödeme … kapalı), `Cross-Origin-Opener-Policy: same-origin`.
  `X-Powered-By` kaldırılır (`expose_php=Off` ayrıca); Apache `ServerTokens Prod` (yerel), Hostinger sürüm göstermez.
- **HTTPS:** `config('security.force_https')` (`FORCE_HTTPS`, varsayılan yalnızca production) açıkken HTTP istekleri
  301 (GET/HEAD) / 308 ile HTTPS'e yönlenir ve `URL::forceScheme('https')`. **Deploy notu (B4):** Hostinger önünde
  TLS sonlandıran bir vekil/CDN varsa PHP `HTTPS` görmeyebilir; yönlendirme döngüsü görülürse güvenilen vekil
  (`trustProxies`) yalnızca `X-Forwarded-Proto` için tanımlanmalıdır. IP tabanlı hız sınırları nedeniyle
  `X-Forwarded-For`'a körü körüne güvenilmez.

### K-B1-09 · CSP politikaları ve panel gevşetmeleri (TG-SEC-09, plan §4.6)
- **Site (`config/security.php` `csp.site`):** `default-src 'self'; script-src 'self' 'nonce-…'; style-src 'self'
  'nonce-…'; img-src 'self' data:; font-src 'self'; connect-src 'self'; media-src 'self'; frame-src
  https://www.youtube-nocookie.com; manifest-src 'self'; worker-src 'self'; object-src 'none'; base-uri 'self';
  form-action 'self'; frame-ancestors 'none'`. `unsafe-inline`/`unsafe-eval` yoktur.
  - **B3 için sonuçları:** satır içi `<script>`/`<style>` yalnızca `nonce="{{ csp_nonce() }}"` ile çalışır; HTML'de
    `style="…"` özniteliği ve `onclick=` gibi işleyiciler **çalışmaz** (sınıf ve JS ile yapılmalı; JS'ten
    `element.style` ataması serbesttir). Google Fonts ve cdnjs (eski sitedeki QR kodu kitaplığı) izinli değildir:
    yazı tipleri ve kitaplıklar Vite ile paketlenmelidir. YouTube oynatma listesi iframe'i (youtube-nocookie) izinlidir.
  - Vite geliştirme sunucusu (`public/hot`) yalnızca `APP_ENV=local`'de script/style/connect kaynaklarına eklenir.
- **Panel (`csp.panel`, yalnızca `/panel` ve altı; site politikasının üzerine yazar):**
  1. `script-src 'self' 'nonce-…' 'unsafe-eval'` — Alpine.js ifadeleri `new Function` ile derlenir. Livewire 4'ün
     `csp_safe` yapısı denendi: Filament 5 ile çalışmıyor (Filament'in `@js()` çıktısı `JSON.parse(…)` içerir ve CSP
     ayrıştırıcısında `JSON` tanımsızdır; Livewire bileşen `@script` blokları — ör. bildirim bileşeni — "CSP Parser
     Error" verir). Satır içi betikler yine yalnızca nonce ile, dış betikler yalnızca `'self'`ten yüklenir;
     Filament/Livewire betik etiketleri nonce'u `Vite::cspNonce()`'tan alır (SecurityHeaders `Vite::useCspNonce()`).
  2. `style-src 'self' 'unsafe-inline'` — Filament ana şablonunda nonce'suz `<style>` blokları ve bileşenlerde
     `style="…"` öznitelikleri vardır. Nonce ile `'unsafe-inline'` birlikte verilirse tarayıcı `'unsafe-inline'`ı yok
     sayar; bu yüzden panel stil yönergesinde nonce yoktur. Etkisi yalnızca CSS'tir; betik çalıştırmaz.
  - Varsayılan avatar `ui-avatars.com`'dan geliyordu (CSP `img-src` ihlali ve üçüncü taraf istek):
    `App\Filament\Support\InitialsAvatarProvider` baş harfli SVG'yi data: adresi olarak üretir.
- **Doğrulama:** gerçek (headless) Chrome'da `/panel/login`, giriş, Özet, Kullanıcılar (liste, oluştur, düzenle,
  devre dışı bırakma ve sıfırlama bağlantısı modalları, doğrulama hataları), Denetim Kaydı (görüntüle modalı, süzgeç
  paneli), Profil (TOTP kurulumu, kurtarma kodları, kapatma), çıkış ve TOTP ile giriş akışı **sıfır CSP ihlali ve sıfır
  konsol hatasıyla** çalıştırıldı. Yeniden çalıştırılabilir denetim: `tests/Browser/csp-probe.mjs` (kullanım dosyanın
  başında); CI'da koşan statik karşılığı `tests/Feature/Security/SecurityHeadersTest.php` (her `<script>` nonce taşır,
  satır içi olay işleyicisi ve `javascript:` adresi yok, panel gevşetmeleri yalnızca `/panel` altında).
  Yeni panel ekranı ekleyen dalga bu iki denetimi kendi sayfalarıyla genişletmelidir.

### K-B1-10 · Hız sınırları (TG-SEC-10)
- **Karar:** `SecurityServiceProvider::RATE_LIMITS`, IP başına dakikalık: `login` 10, `password-reset` 5, `katilim` 5,
  `arama` 30. Filament kimlik sayfalarında (Livewire eylemi, rota ara katmanı yok) `App\Support\Http\NamedRateLimit`
  ile, HTTP rotalarında `->middleware('throttle:katilim')` ile kullanılır.
- **Dikkat (D1/D3):** `site` grubundaki önbelleklenebilir bir GET rotasında `throttle` işe yaramaz: önbellekten sunulan
  yanıt rota ara katmanlarından önce döner. Sınır form gönderimine (POST, `web` grubu) veya önbelleğe girmeyen
  isteğe (sorgu dizeli arama) bağlanmalıdır. 429 yanıtının Türkçe sayfası B3'ün hata görünümleridir.
- **Güncelleme (K-DD-01):** HTTP rotalarında Laravel'in `throttle:` ara katmanı yerine `StrictThrottle::class.':ad'`;
  sayaçlar `cache.limiter` = veritabanı deposunda. Eşzamanlı isteklerde sınır tutmuyordu.

### K-B1-11 · CSRF (TG-SEC-07)
- **Karar:** `web` grubu ve panel `PreventRequestForgery` kullanır; istisna listesi **boştur** (test eder).
  `preventRequestForgery(except: …)` kullanılmaz. Tek izinli istisna olan WhatsApp webhook'u (D2) `web` grubuna
  konmaz; oturumsuz `site` grubunda, X-Hub-Signature-256 doğrulayan ara katmanla tanımlanır (oturum ve CSRF zaten
  yoktur; GET olmadığı için tam sayfa önbelleğine de girmez).
- Laravel testlerde CSRF denetimini atlar; `CsrfTest` ara katmanı bu atlamayı kapatan alt sınıfla değiştirerek gerçek
  davranışı sınar (419).

### K-B1-12 · Hata ayrıntısı gösterilmez (TG-SEC-18)
- **Karar:** Üretimde (`APP_ENV=production`) `app.debug`, `.env`'de `APP_DEBUG=true` yazsa bile açılışta `false`
  yapılır (SecurityServiceProvider). Testler `APP_DEBUG=false` iken 500/404/401 yanıtlarında (HTML ve JSON) yığın izi,
  dosya yolu, SQL, PHP/Laravel sürümü bulunmadığını doğrular. Hata görünümleri (`resources/views/errors/*`) B3'ündür;
  JSON hata yanıtı yalnızca `{"message": "Server Error"}`dır.

### K-B1-13 · /health (TG-ENV-06)
- **Karar:** `GET /health` (`site` grubu, oturumsuz) → `{"status","release","checks":{"database","migrations"}}`;
  her şey yolundaysa 200, değilse 503. `release` uygulama kökündeki **`RELEASE`** dosyasının ilk satırıdır (B4'ün
  deploy'u commit SHA'sını yazar; dosya `.gitignore`'dadır). Yalnızca 7–64 haneli onaltılık değer yansıtılır; yoksa
  veya geçersizse `"dev"`. Migration denetimi bekleyen migration **sayısını/adını** vermez (`ok`/`pending`), veritabanı
  hatasının iletisi gösterilmez (günlüğe yazılır). Yanıt `Cache-Control: no-store`; JSON olduğu için tam sayfa
  önbelleğine girmez.

### K-B1-14 · Kullanıcılar ve Denetim Kaydı ekranları (TG-APP-01, TG-SEC-06)
- **Kullanıcılar** (`App\Filament\Resources\Users`, Yönetim grubu): ekleme, düzenleme, rol atama, devre dışı
  bırakma/etkinleştirme, parola sıfırlama bağlantısı. Kullanıcı **silinmez** (içerik `created_by` ve denetim kayıtları
  bağlı kalır). Yönetici kendi rolünü değiştiremez ve kendini devre dışı bırakamaz (`UserPolicy::changeRole`,
  `deactivate`; form alanı kilitli + sunucuda `EditUser::mutateFormDataBeforeSave`); böylece her zaman en az bir etkin
  Yönetici kalır. Liste son girişi (`users.last_login_at`) ve iki adımlı doğrulama durumunu gösterir.
- **Denetim Kaydı** (`App\Filament\Resources\AuditLogs`): salt okunur liste + görüntüle modalı; kullanıcı, işlem
  (çoklu) ve tarih aralığına göre süzülür (tarih İstanbul gününe göre). Özet Türkçe gösterilir
  (`AuditLogPresenter`: "Alanlar: … · Rol: editor → admin · Neden: hatalı parola"). Yeni modüller kendi model
  etiketlerini `AuditLogPresenter::MODEL_LABELS`'a ekleyebilir; eklemezse sınıf adı görünür.
- **Policy:** `UserPolicy`, `AuditLogPolicy` yalnızca etkin Yönetici (`User::isActiveAdmin()`). Panel
  `strictAuthorization()` ile çalışır: policy'si veya policy metodu eksik kaynak hata verir. `UserManagementTest`
  paneldeki **her** kaynağın modelinin policy'si olduğunu denetler (sonraki dalgaların ekranları da kapsanır).
- **Profil** (`/panel/profile`, herkes): ad, e-posta, parola (mevcut parola sorulur), iki adımlı doğrulama.
- Giriş/çıkış/başarısız giriş kayıtları `App\Support\Auth\AuthenticationAuditor` (Laravel kimlik olayları) ile yazılır;
  başarılı girişte `last_login_at` sorguyla güncellenir (denetim "düzenleme" kaydı üretmez).

### K-B1-15 · Özet ekranı iskeleti (TG-APP-05)
- **Karar:** `App\Filament\Pages\Dashboard` ("Özet") + Filament `AccountWidget` + `App\Filament\Widgets\OverviewStats`.
  Yönetici: etkin kullanıcı, bugünkü işlem (İstanbul günü), son 24 saatte başarısız giriş; Editör: bugünkü kendi
  işlemleri. Sayılar `OverviewStats::cachedCount()` ile 60 sn önbellektedir; polling kapalıdır (K-B1-05).
- **D3 için:** içerik/istatistik sayıları ya `OverviewStats::getStats()`'a `cachedCount('anahtar', fn () => …)` ile
  eklenir ya da `app/Filament/Widgets` altına yeni bileşen konur (otomatik keşfedilir; `$sort` ile sıralanır).

### K-B1-16 · Türkçe dil dosyaları
- **Karar:** `lang/tr/{validation,passwords,auth,pagination}.php` eklendi. Uygulama dili ve yedek dil `tr` olduğundan
  bunlar olmadan Laravel doğrulama iletileri ham anahtar (`validation.min.string`) olarak görünüyordu. Cümle başındaki
  alan adı `:Attribute` ile büyük harfle başlar. Modüller alan adlarını `validation.attributes`'a ekleyebilir veya
  kendi `lang/tr/<modül>.php` dosyasını kullanır.

### K-B1-17 · Test notları
- Testte uygulama istekler arasında yeniden kurulmaz: `session.store` tekildir ve guard kullanıcıyı bellekte tutar;
  gerçek veritabanı oturumu sınayan testler (`SessionTest`) her istekten önce/sonra bunları sıfırlar. `CspNonce`
  scoped'dur; aynı testte iki istek farklı nonce görsün diye `app()->forgetScopedInstances()` çağrılır.
- Filament menüsü istek başına bir kez kurulup panel nesnesinde tutulur; farklı rollerin menüsü ayrı testlerde denetlenir.

## B2 – Medya kütüphanesi (24-11-2026)

### K-B2-01 · Tablolar, durum ve silme
- **Tablolar:** `media` (tür, durum, disk, `path`, `mime_type`, `original_name`, `size`, `checksum` (SHA-256), `width`,
  `height`, `duration` (sn), `page_count`, `title`, `alt`, `credit`, `processing_error`, `processed_at`, created_by/
  updated_by, soft delete), `media_variants` (genişlik başına WebP) ve `mediables` (çok biçimli bağ: `role`,
  `sort_order`). Migration bloğu `2026_11_23_002000`, `…002010`, `…002020`.
- **Durum:** `pending` → `ready` | `failed` (`App\Domain\Media\MediaStatus`). Dosya yalnızca `ready` iken public/media
  altındadır; `Media::url()` aksi hâlde `null` döner. `checksum`, veri aktarımında (D4) aynı dosyanın ikinci kez
  yüklenmemesi için kullanılabilir.
- **Silme:** Soft delete (TG-DB-10); dosyalar yalnızca kalıcı silmede (varyantlarla birlikte) diskten kaldırılır.
  **Kullanımdaki medya silinemez** (model `deleting` olayında `MediaInUse` fırlatır; panelde silme düğmesi kapalı,
  toplu silmede atlanır ve bildirilir). Çöp kutusundaki içeriğin bağı da kullanım sayılır (içerik geri yüklenebilir);
  sahibi artık olmayan bağ sayılmaz. `HasMedia` kullanan içerik çöp kutusuna atılınca bağlar korunur, kalıcı
  silinince silinir. D3'ün çöp kutusu temizliği bu yüzden model üzerinden `forceDelete()` çağırmalıdır (toplu
  sorguyla silmek bağları ve dosyaları bırakır).

### K-B2-02 · Dosya türü denetimi (TG-SEC-11)
- `App\Domain\Media\FileInspector`: boyut > 0 → **fileinfo** MIME → izinli biçim (`MediaFormat`) → tür başına boyut
  sınırı → gömülü kod taraması → biçime özgü yapı denetimi. Dosya adı, uzantı ve tarayıcının bildirdiği tür hiç
  kullanılmaz; saklanan dosyanın uzantısı bulunan biçimden gelir.
- **Yapı denetimi:** görselde `getimagesize` türü fileinfo ile aynı olmalı, ölçü > 0; MP3'te ardışık iki geçerli
  MPEG çerçevesi (veya Xing/VBRI başlığı); M4A'da ilk kutu `ftyp` ve `moov` bulunmalı. fileinfo'nun `video/mp4`
  dediği MP4 kapsayıcısı yalnızca ses izi olup görüntü izi yoksa M4A kabul edilir. PDF'te ilk 1024 baytta `%PDF-`.
- **Gömülü kod (polyglot):** `PolyglotScanner` dosyanın tamamında `<?php`, `<script`, `<html`, `<iframe`, `<body`,
  `<object`, `<embed`, `<!doctype html` (sonrasında boşluk veya `>`), ilk 4 KB'de ayrıca `<svg`, `<!doctype`, `<head`,
  `<a href` arar. İşaretlerin bir ayraçla bitmesi, sıkıştırılmış ikili veride rastlantısal eşleşmeyi ihmal edilebilir
  kılar; kısa `<?=` ve XMP üst verisinde meşru olan `<?xml` bu yüzden aranmaz (medya dizininde PHP zaten çalışmaz).
  Test edilen örnekler: sonuna PHP eklenmiş JPEG, `.jpg` adlı PHP, `.pdf` adlı HTML, içinde HTML olan PDF, SVG ve
  `.jpg` adlı SVG.
- **Sınırlar:** TG-SEC-11/12 boyut belirtmez; tek sayısal değer TG §11'deki "en büyük dosya 50 MB"tır. Karar:
  görsel 20 MB (işleme belleği 256M), PDF ve ses 50 MB; görselde en çok 50 megapiksel ve kenar başına 12.000 piksel
  (başlıktan okunur, kod çözmeden önce). Değerler `config/media.php`'dedir.

### K-B2-03 · Saklama ve görsel işleme (TG-SEC-12, TG-APP-19)
- **Ad:** `ab/cd/<32 onaltılık>.uzantı` (128 bit rastgele, iki düzeyli dizin); varyantlar yanında `…-640.webp`.
  Özgün ad yalnızca `original_name`'dedir (dizin kısmı ve denetim karakterleri atılır); başlık boşsa dosya adından
  üretilir.
- **Bekleme alanı:** Yüklenen dosya işlenene kadar özel diskte (`storage/app/private/media-incoming`) bekler; EXIF'li
  özgün dosya hiçbir an herkese açık dizine konmaz.
- **İşleme:** Yön etiketi uygulanır, görsel 2560 × 2560 kutusuna küçültülür, **tüm üst veriler silinir** (EXIF/GPS,
  kamera, ICC profili), ana dosya JPEG/PNG/WebP olarak aynı biçimde (JPEG kalite 85, aşamalı), AVIF ise WebP olarak
  yayımlanır (Imagick sunucuda AVIF kodlayamayabilir; WebP her tarayıcıda vardır). WebP varyantları
  `media.image.widths` (320, 640, 960, 1280, 1920) içinden ana genişlikten küçük olanlar + ana genişlik; büyükten
  küçüğe zincirleme küçültülür. Ölçüler ana dosyanınkidir.
- **Sürücü:** Imagick'e **biçim önekiyle** okutulur (`JPEG:/yol`); ImageMagick içerikten SVG/MVG/PDF gibi başka bir
  kodlayıcı seçemez. Imagick bellek/eşleme sınırı 192/384 MB. Imagick yoksa, biçimi okuyamıyorsa veya
  `IMAGE_DRIVER=gd` ise GD kullanılır (ikisi de testte koşar). Harici komut yoktur (TG-ARC-01).
- **Bilinen sınır:** ICC profili silindiği için geniş renk uzaylı (Display P3) fotoğraflarda renkler hafifçe solabilir.

### K-B2-04 · Kuyruk ve eşzamanlı işleme
- Ses dosyaları (yalnızca başlık okunur ve kopyalanır) ve `media.sync_max_bytes` (4 MB) boyutuna kadar olan dosyalar
  yükleme isteğinde işlenir; işlenemezse kayıt geri alınır ve kullanıcı Türkçe gerekçeyle reddedilir. Daha büyükleri
  `App\Jobs\ProcessMedia` (database kuyruğu, `afterCommit`, 2 deneme, 50 sn) ile işlenir; zamanlayıcı kuyruğu her
  dakika boşaltır (K-AD-01). İşlenemeyen veya zaman aşımına uğrayan dosya `failed` olur, hata panelde görünür.
- Ölçüm (yerel Docker, `disable_functions` ve 256M ile): 3000 × 3000 piksel, 12 MB JPEG → ana dosya + 6 varyant ≈ 3 sn.
- Testte `queue:work`'e `--memory=2048` verilir: tüm takım tek süreçte koştuğu için bellek varsayılan 128 MB işçi
  sınırını aşıyor ve işçi iş almadan duruyordu. Üretimde `schedule:run` süreci bu sınırın çok altındadır.

### K-B2-05 · Ses süresi ve PDF sayfa sayısı (yeni bağımlılık yok)
- **Ses:** ffmpeg yok; istemciden gelen süreye de güvenilmez. `Mp3Reader` (ID3v2 atlanır; Xing/Info/VBRI çerçeve
  sayısı, yoksa sabit bit hızı) ve `Mp4AudioReader` (`moov/mvhd` süresi, `hdlr` iz türleri; 64 bit kutu boyutu ve
  mvhd sürüm 1 desteklenir) saf PHP'dir, dosyayı belleğe almaz. `james-heinrich/getid3` gibi bir paket yalnızca
  süre için gereksiz büyük bulundu. Değişken bit hızlı ve Xing başlığı olmayan MP3'te süre yaklaşıktır.
- **PDF:** `smalot/pdfparser` (zaten bağımlılık) yalnızca `media.pdf_parse_max_bytes` (20 MB) boyutuna kadar
  kullanılır (bütün dosyayı belleğe alır); daha büyük veya ayrıştırılamayan dosyada sayfa ağacı kökündeki
  `/Type /Pages … /Count N` parça parça taranır; bulunamazsa boş kalır.

### K-B2-06 · public/media ve Apache (TG-ENV-08, TG-APP-21)
- `resources/stubs/media.htaccess` (K-A1-06) sıkılaştırıldı: önce **her dosya reddedilir**, yalnızca tek uzantılı
  medya adlarına (`^[^.]+\.(jpe?g|png|webp|avif|pdf|mp3|m4a)$`) izin verilir; `x.php.jpg` gibi çift uzantı da
  reddedilir. `Options -ExecCGI`, `php_flag engine off`, `RemoveHandler`, uzantıdan doğru `Content-Type`
  (`AddType`), `X-Content-Type-Options: nosniff`, `Cache-Control: public, max-age=31536000, immutable` (adlar
  rastgele, içerik değişmez), sıkıştırma kapalı (`no-gzip`; Range bayt aralığıyla çalışır).
- **Gerçek Apache ile doğrulandı** (worktree web konteyneri, `php:8.5-apache`): `/media/…/a.php`, `a.php5`,
  `kabuk.php.jpg`, `.htaccess` → 403, PHP çalışmadı; içinde PHP bulunan `.jpg` ham metin olarak `image/jpeg` +
  `nosniff` ile döndü (çalışmadı); dizin listesi 403; mp3'te `Range: bytes=0-99` → `206`, `Content-Range: bytes
  0-99/5000`, `Content-Length: 100`; tam istekte `Accept-Ranges: bytes`. Range desteği Apache'nin statik dosya
  sunumundandır; Laravel'de medya için rota yoktur (testle denetlenir).
- **Tekrarlanabilir test:** `tests/Canli/MediaApacheTest.php`; `bin/senaryo` her koşumda çalıştırır (K-BD-05).
  Hostinger LiteSpeed kullanıyorsa aynı denetim deploy sonrası duman testinde tekrarlanmalıdır.

### K-B2-07 · Modüllerin kullanacağı sözleşmeler
- **İçerik modeli:** `use App\Models\Concerns\HasMedia;` → `syncMedia(MediaRole, id|Media|liste|null)` (sıra = liste
  sırası; tek dosyalık rollerde ilk öğe; tür uyuşmazsa `RejectedUpload`), `attachMedia`, `detachMedia`,
  `mediaIdsFor`, `getMedia(rol, readyOnly)`, `firstMedia(rol)` (yalnızca yayımlanmış), `hasMediaFor(rol)` ("Sesli
  Dinle" gösterilsin mi, TG-APP-21), `mediaOwnerLabel()` (kullanım listesindeki ad; varsayılan title/name/label).
  Listelerde `->with('media.variants')` ile N+1 önlenir; `getMedia` yüklü ilişkiyi kullanır.
- **Roller:** `MediaRole::Cover|Portrait|Image` (görsel; yalnızca `Image` çoklu ve sıralı), `Audio`, `Pdf`.
- **Panel alanı:** `App\Filament\Forms\Components\MediaPicker::make('cover')->role(MediaRole::Cover)`. Kolona değil
  `mediables`'a yazar (`dehydrated(false)`, ilişki yükleme/kaydetme kancaları); rolün türüne göre süzülmüş,
  küçük resimli, aranabilir seçim ve "+" ile yeni dosya yükleme (aynı denetimler, `MediaPolicy::create`). Formun
  kayıtla doldurulması gerekir (`EditRecord` bunu yapar); oluşturma sayfasında bağlar kayıttan sonra yazılır.
- **Ziyaretçi görseli:** `<x-media.picture :media="$m" sizes="(min-width: 768px) 720px, 100vw" class="…" />` →
  `<picture>` + WebP `srcset`/`sizes`, `<img>` ana dosya, `width`/`height`, `loading="lazy"`, `decoding="async"`;
  `:priority="true"` LCP görseli için `loading="eager"` + `fetchpriority="high"`; `alt` verilmezse medyanın
  alternatif metni; ek öznitelikler `<img>`'ye geçer. Medya yoksa, görsel değilse veya işlenmediyse hiçbir şey
  üretmez. Ses/PDF için `$media->url()`, `humanDuration()`, `page_count`, `humanSize()` kullanılır.
- **Programla yükleme (D4 veri aktarımı):** `app(MediaUploader::class)->upload($yol, $özgünAd, ['title'=>…,
  'alt'=>…, 'credit'=>…], MediaType::Image)` veya `uploadFile(UploadedFile)`. Reddedilen dosya `RejectedUpload`
  (Türkçe mesaj) fırlatır, iz bırakmaz.
- **Çok biçimli tür:** `mediables.mediable_type` model sınıf adıdır (morph map yok); içerik modeli sınıfı yeniden
  adlandırılırsa veri migration'ı gerekir.

### K-B2-08 · Panel ekranı ve ortak dosyalar
- "Medya" grubunda **Medya Kütüphanesi** (`/panel/medya`): ızgara (varsayılan) / liste görünümü (`?gorunum=list`),
  tür, durum, kullanım ve çöp kutusu süzgeçleri, başlık/dosya adı/alternatif metin araması. Ayrı oluşturma sayfası
  yoktur; "Dosya yükle" penceresinde sürükle-bırak çoklu yükleme (en çok 20 dosya) yapılır: geçerli dosyalar kaydedilir,
  reddedilenler dosya başına Türkçe gerekçeyle bildirilir. Düzenleme: önizleme (görsel/ses oynatıcı/PDF bağlantısı),
  dosya bilgileri, başlık, alternatif metin (yalnızca görsel), kaynak/telif ve "Bu dosya nerede kullanılıyor" listesi
  (içeriğin Filament kaynağı varsa düzenleme bağlantısıyla). Dosyanın kendisi değiştirilemez (adres sabittir).
- `App\Filament\Forms\Components\MediaFileUpload`: kabul edilen türler yalnızca tarayıcıdaki seçimi süzer;
  Filament'in `mimetypes` kuralı eklenmez, asıl denetim FileInspector'dadır (bir dosya yüzünden bütün yükleme düşmez).
- **Yetki:** `MediaPolicy extends ContentPolicy` (etkin Editör ve Admin; kalıcı silme yalnızca Admin). Logolar ve
  site görselleri bu ekranın değil site ayarlarının (B3) işidir.
- **Filament varsayılan diski değiştirilmedi** (K-A1-08'in önerisinin yerine): `FileUpload` ile doğrudan
  `media` diskine yazmak denetimi atlar. Modüller herkese açık dosya için `MediaPicker`/`MediaUploader` kullanır.
- **`config/livewire.php` (yeni, yalnızca `temporary_file_upload`):** geçici yüklemeler `local` (özel) diskte, dosya
  başına 50 MB (Livewire varsayılanı 12 MB idi), önizleme türleri yalnızca izinli görsel/ses uzantıları.
- **`bootstrap/providers.php`:** `MediaServiceProvider` (FileInspector ve ImageProcessor yapılandırması).
- **Panel CSS'i:** Özel Filament teması olmadığından Filament CSS'inde bulunmayan ölçüler panel görünümlerinde satır
  içi `style` ile verilir; panel CSP'si (B1) `style-src 'unsafe-inline'` gerektirir (Filament'in kendisi de kullanır).

### K-B2-09 · Önbellek ve denetim kaydı
- `Media` kaydedilince, silinince veya geri yüklenince, ziyaretçiye görünen bir içerikte kullanılıyorsa
  `PageCache::bump()` çağrılır (yayın durumu olmayan sahipler görünür sayılır; çöp kutusundakiler sayılmaz). İşleme
  bitip `ready` olunca da aynı kural çalışır. `HasMedia::syncMedia` bağ değiştiyse sürümü artırır.
- `Media` `Auditable`'dır (ekleme, başlık/alt metin/kaynak düzenleme, silme); işleme alanları (`status`, ölçüler,
  `path`, `checksum` …) tek başına kayıt oluşturmaz.

### K-B2-10 · Açık kalanlar
- **Türkçe doğrulama mesajları:** `lang/tr/validation.php` yok; Filament'in yerleşik kuralları (ör. zorunlu alan)
  panelde `validation.required` gibi anahtar olarak görünür. Dil dosyaları B1/B3'e aittir; medya ekranının kendi
  mesajları Türkçedir.
- **Tohum:** Modül tohumu eklenmedi (`DatabaseSeeder::moduleSeeders()` boş liste bekleyen çekirdek test de var);
  yerelde dosyalar panelden yüklenir.
- **PDF içeriği:** PDF'ler içindeki JavaScript/form taranmaz; dosyalar `nosniff` ve doğru türle sunulur, tarayıcı
  PDF görüntüleyicileri yalıtılmış çalışır.
- `tests/Support/Models/TestArticle` artık `HasMedia` kullanır (trait'in PHPStan ile analizi ve ilişki testleri için).

## B3 – Site kabuğu (24-11-2026)

### K-B3-01 · Düzen sözleşmesi (ziyaretçi sayfaları)
- **Karar:** Her ziyaretçi sayfası `@extends('site.layouts.app', ['meta' => new PageMeta(...)])` ile
  `@section('main')` doldurur. `App\Support\Site\PageMeta`: başlık ("X | Aykut Tosun"; `titleIsFull`), açıklama,
  canonical yolu (varsayılan isteğin yolu, sorgusuz), `ogType`, paylaşım görseli, `noindex`, JSON-LD düğümleri.
  Baş etiketleri eski `tools/build.js` `headFor()` ile aynıdır. JSON-LD yardımcıları `App\Support\Site\StructuredData`
  (`breadcrumbs()`, `website()`, `author()`); çıktı `JSON_HEX_TAG|JSON_HEX_AMP` ile kaçışlanır.
- **Kabuk verisi:** `App\Support\Site\SiteShell` (`@inject('shell', …)`): ayarlar (varsayılanlarıyla, `SiteShell::DEFAULTS`),
  menüler (`menu(MenuLocation)` → `NavItem` listesi), sayfa altı kanalları, mutlak adresler. Kapsayıcıda tekil
  **değildir**: `scoped` bağlama testlerde istekler arasında kalıyor ve eski menü/yol gösteriyordu; her çizim yeni bir
  örnek alır ve menüleri iki sorguda bir kez yükler (sonuç zaten tam sayfa önbelleğindedir).
- **Ortak parçalar:** `site.partials.page-head` (başlık bandı + yol), `site.partials.reader-tools` (yazı boyutu, paylaş),
  `site.partials.qr-code`, `site.partials.icon` (`App\Domain\Site\SiteIcon`: eski sitenin SVG simgeleri), `moon`, `waves`.
- **Davranış kancaları (site.js, olay delegasyonu):** `data-share` (+`data-share-title|text|url`), `data-share-quote`
  (sözü "“…” — Aykut Tosun" imzasıyla paylaşır), `data-copy-text` (+`data-copy-signed`), `data-fs="±1"` (yazı boyutu,
  `td-rs`), `.reader` sayfalarında okuma ilerleme çubuğu, `data-goto` (bölüme kaydır), `.video[data-pl] .video-ph`
  (YouTube listesi), `data-install-native|button|go|dismiss`, `data-os-tab`/`data-os-pane` (kurulum sekmeleri),
  `data-share-site`, `data-standalone-note`, `data-reload`. Modüller kendi satır içi betiğini yazmaz.

### K-B3-02 · Menüler (TG-APP-20, İG 6)
- **Karar:** `menus` (konum başına tek menü: `header`, `drawer`, `tabbar`, `footer`) + `menu_items` (iki düzey:
  `parent_id`). Bağlantı türü `url` (site yolu veya dış adres), `route` (adlandırılmış site rotası; rota yoksa öğe
  gizlenir), `group` (yalnızca yan menüde, bağlantısız grup başlığı; alt öğesi kalmazsa gizlenir). `match_paths`
  öğeyi ek yol öneklerinde "etkin" yapar (eski app.js'teki `data-nav` eşlemesinin veri karşılığı). Alt çubuk en fazla
  4 öğe + sabit "Menü" düğmesi ve simge zorunludur.
- **Güvenlik:** Adresler `App\Support\Site\LinkUrl` izin listesinden geçer (/yol, http(s), mailto, tel); form
  `App\Rules\SafeLinkUrl` ile reddeder, şablon da çizmeden önce yeniden denetler (`javascript:`, `//alan` yok).
- **Panel:** iç içe, sürükle-bırak tekrarlayıcı (`rootItems` → `children`); alt öğenin `menu_id`'si model olayında üst
  öğeden alınır, sırası verilmeyen öğe sona eklenir.
- **Tohum:** `SiteShellSeeder` eski sitenin dört menüsünü (tools/template.html) konum boşsa kurar; adresler
  eğik çizgisizdir (plan §4.12). İçerik rotaları henüz yok, bu yüzden "Ana Sayfa" dışındakiler `url` türündedir.

### K-B3-03 · İletişim kanalları
- **Karar:** `contact_channels`: `group` (`okul` = Tefekkür Denizi İrfan Okulu, `aykut` = Aykut Tosun; iletişim
  sayfasının iki sütunu), `type` (`ContactChannelType`: simge, eski `.ci.<sınıf>` rengi), `label`, `handle` (kartta
  görünen kısa metin), `url` (boşsa telefon/WhatsApp/e-posta için `tel:`, `wa.me`, `mailto:` türetilir),
  `show_in_footer`, `is_active`, `sort_order`. Kullanım: `ContactChannel::query()->active()->inGroup($g)->ordered()`.
- **Tohum:** Eski `data.js` "iletisim" değerleri tablo boşsa eklenir, **test ortamında eklenmez** (TG-TST-06: testlerde
  gerçek numara yok). Veri aktarımı (D4) bu tabloyu dolu bulabilir; yeniden aktarmamalı veya önce boşaltmalıdır.

### K-B3-04 · Site ayarları ve logolar
- **Karar:** Site › Ayarlar sayfası (`App\Filament\Pages\SiteSettings`) şu anahtarları yazar: `site.name`,
  `site.description`, `site.default_theme` (system|light|dark), `site.motto`, `footer.motto_signature`,
  `footer.copyright`, `footer.note`, `brand.logo_header`, `brand.og_image`, `brand.app_icon`, `brand.partner_logo`,
  `pwa.description`. Varsayılanlar `SiteShell::DEFAULTS`'tadır (ayar yoksa veya veritabanına erişilemezse).
  Kayıt, değişen anahtarları denetim kaydına (`summary.settings`) yazar ve `PageCache::bump()` çağırır.
- **Logolar:** Şimdilik depodaki marka dosyalarından (`public/brand`, `public/icons`) seçilir
  (`App\Support\Site\BrandAssets`). Entegrasyonda MediaPicker'a çevrilmedi; gerekçe ve
  sonraki adım K-BE-08'de. PWA simgeleri (manifest) sabit dosyalardır (`public/icons`); panelden değişmez.

### K-B3-05 · Yalnızca Admin ekranları (plan §4.9)
- **Karar:** `App\Policies\AdminOnlyPolicy` (soyut; etkin Admin her şeyi yapar, Editör ve pasif kullanıcı hiçbir şey):
  `MenuPolicy`, `MenuItemPolicy`, `ContactChannelPolicy` bunu genişletir. Ayarlar sayfası `canAccess()` ile aynı kuralı
  uygular ve `save()` içinde yeniden denetler. Diğer yalnızca-Admin modüller (kullanıcılar, yedekler) bu tabanı
  kullanabilir.

### K-B3-06 · Tema
- **Karar:** Ziyaretçi seçimi eski siteyle aynı anahtarda (`localStorage["td-theme"]` = light|dark) saklanır; seçim
  yoksa site ayarı (`site.default_theme`, `<meta name="td-theme-default">`) uygulanır, o da "system" ise CSS
  `prefers-color-scheme` karar verir. `<head>`'deki nonce'lu satır içi betik boyamadan önce `data-theme` ve `--rs`
  (yazı boyutu) değerini koyar (FOUC yok). Düğme görünen temayı tersine çevirir; yeni tema varsayılanla aynıysa kayıt
  silinir (site yeniden varsayılanı izler), değilse saklanır. Önizleme için `?tema=light|dark` parametresi kaydı
  geçersiz kılar ama saklanmaz.

### K-B3-07 · Katı CSP uyumu
- **Karar:** Sitenin her satır içi `<script>`'i (JSON-LD dahil) `nonce="{{ csp_nonce() }}"` taşır; Vite etiketleri
  `Vite::useCspNonce(csp_nonce())` ile nonce alır. Site işaretlemesinde `style` özniteliği, satır içi olay işleyicisi
  ve `<style>` yoktur (testle denetlenir); eski sitedeki satır içi stillerin karşılığı `site-extra.css`'te sınıftır
  (`.lead-sign`, `.app-card`, `.verse blockquote.pre-line`, `.prose.bio-lead`, `.card-ico.centered`,
  `.listen-center`, `.search-row`, `.soz.is-highlighted`, `a.card.event-row`/`.event-date`, `.download-row`,
  `.card.install-native`, `.card.mt-sm`). Betikler stilleri yalnızca CSSOM ile değiştirir.
- **Alpine:** `alpinejs` yerine aynı sürümün CSP derlemesi `@alpinejs/csp` (yeni bağımlılık değil, aynı projenin
  `unsafe-eval` gerektirmeyen paketi). Bileşenler `Alpine.data()` ile kaydedilir; şablonda ifade yazılmaz.
- **B1 için:** site CSP'si `script-src 'nonce-…' 'self'`, `font-src 'self'`, `img-src 'self' data:` (site.css'teki arama
  simgesi `data:` SVG'dir), `frame-src https://www.youtube-nocookie.com`, `worker-src 'self'`, `manifest-src 'self'`
  gerektirir. Panelde önizleme çerçevesi için `frame-src 'self'`; önizleme rotası `frame-ancestors 'self'`.

### K-B3-08 · Yazı tipleri kendi sunucumuzdan
- **Karar:** Amiri, Cinzel, Cormorant Garamond, Source Sans 3 (eski Google Fonts ağırlıklarıyla) `resources/fonts`
  altında woff2 olarak depodadır (latin, latin-ext, arabic alt kümeleri; ~540 KB; SIL OFL 1.1, lisans metinleri
  yanında). `@font-face` kuralları `resources/css/fonts.css`, Vite bunları `/build/assets` altına özetli adla kopyalar.
  Gövde ve başlık yazı tipinin latin dosyası `<link rel="preload">` ile önceden yüklenir. Derlemede ağ erişimi
  gerekmez (laravel-vite-plugin'in uzak sağlayıcısı bu yüzden kullanılmadı).

### K-B3-09 · "QR ile aç"
- **Karar:** QR kodu sunucuda, saf PHP `chillerlan/php-qrcode` ile satır içi SVG üretilir (eski site cdnjs'ten
  qrcodejs yüklüyordu; üçüncü taraf istek ve CSP istisnası yok). Paket zaten Filament'in MFA bağımlılığı
  (`pragmarx/google2fa-qrcode`) üzerinden kuruluydu; doğrudan kullanıldığı için `composer.json`'a açıkça eklendi
  (`^5.0`, yeni indirme yok).

### K-B3-10 · PWA (TG-APP-23)
- **Karar:** `/manifest.webmanifest` (`application/manifest+json`, ad/açıklama ayarlardan) ve `/sw.js`
  (`application/javascript`, `no-store`, `Service-Worker-Allowed: /`) Laravel rotalarıdır. Service worker kaynağı
  `resources/js/service-worker.js`; başına `SW_CONFIG` (sürüm, kabuk listesi, derlenmiş CSS/JS, atlanan önekler) eklenir.
  Sürüm = derleme manifest'i + betik + kabuk listesinin özeti → her derlemede kabuk önbelleğinin adı değişir.
- **Strateji:** kabuk (/, /cevrimdisi, manifest, simgeler, logo) kurulumda; `/build/*`, görsel ve yazı tipleri önce
  önbellek (`td-assets`, en fazla 120); sayfalar önce ağ, sonra önbellek (`td-pages`, en fazla 80, sürümden bağımsız:
  yeni deploy'dan sonra da çevrimdışı okunur), yoksa `/cevrimdisi`. GET olmayan istekler, Range istekleri, `no-store`
  yanıtlar ve `/panel`, `/livewire`, `/filament`, `/_test`, `/onizleme`, `/i/` hiçbir zaman önbelleğe alınmaz.

### K-B3-11 · Eski adresler
- **Karar:** `App\Http\Middleware\RedirectTrailingSlash` `site` grubunun başındadır: `/makaleler/` → 301
  `/makaleler` (sorgu korunur, `//alan` biçimi site içi yola indirgenir). Üretimde aynı işi önce `public/.htaccess`
  yapar; ara katman testlerde ve .htaccess okunmayan ortamda davranışı garanti eder. Eski `/#/makale/x` bağlantıları
  `<head>`'deki betikle `location.replace('/makale/x')` yapılır (yalnızca `[\w-/%.]` karakterleri, `//` yok).

### K-B3-12 · Hata sayfaları (TG-SEC-18)
- **Karar:** `resources/views/errors/minimal.blade.php` Laravel'in `errors::minimal` görünümünün yerine geçer; 403,
  404, 419, 429, 500, 503 ve genel 4xx/5xx bunu kullanır (Türkçe başlık + açıklama + kod, site düzeniyle, `noindex`).
  İstisna mesajı gösterilmez. 5xx sayfaları veritabanına hiç dokunmaz (`$minimal`); diğerlerinde veritabanına
  erişilemezse kabuk varsayılanlara düşer. 503, deploy sırasındaki bakım modunda da kullanılır. İstisna işleme
  ayarları (`APP_DEBUG`, raporlama) B1'dedir.

### K-B3-13 · Önizleme çerçevesi (TG-APP-03)
- **Karar:** `App\Filament\Actions\PreviewAction` ("Önizle"): kaydın imzalı adresini (`PreviewUrl::generate($tür, $id)`)
  tam ekran bir modal içindeki iframe'de açar; açık/koyu tema (`?tema=`) ve mobil 390×844 / masaüstü 1280×800 seçimi,
  "Yeni sekmede aç" bağlantısı vardır. İçerik modülü: `PreviewAction::make()->previewType('makale')` veya
  `->previewUrlUsing(fn ($record) => …)`. Önizleme rotası ve görünümü modüle aittir; görünüm site düzenini
  `PageMeta(noindex: true)` ile kullanmalıdır.

### K-B3-14 · Ortak dosya değişiklikleri
- `bootstrap/app.php` (site grubuna `RedirectTrailingSlash`), `composer.json/lock` (chillerlan/php-qrcode),
  `package.json/lock` (`alpinejs` → `@alpinejs/csp`), `vite.config.js` (`site-extra.css` girdisi), `eslint.config.js`
  (service worker globalleri), `routes/site/home.php` (yer tutucu yerine kabuk ana sayfası; C1 dolduracak),
  `tests/Feature/Access/UserAccessTest.php` (modül tohumu artık boş değil), `docs/uygulama-plani.md` §3 (üç satır).

## B4 – CI/CD, depo yönetişimi ve senaryo test altyapısı (24-11-2026)

### K-B4-01 · CI'da PHP ve MariaDB: yereldeki Docker kurgusunun aynısı (TG-CI-08)
- **Karar:** Runner'a PHP/MariaDB kurulmaz. `.github/actions/hazirlik` `aykuttosun-app:dev` imajını
  `docker/Dockerfile`'dan derler (katmanlar GitHub Actions önbelleğinde, `type=gha`), `make env` ile her koşuda
  yeni `APP_KEY` üretir ve `bin/composer install` / `bin/npm ci` çalıştırır. İşler `make lint-php`, `make
  test-unit`, `make senaryo` … çağırır; `bin/*` veritabanını yereldeki gibi `docker-compose.yml`'deki
  `mariadb:11.8` servis konteyneriyle kaldırır. Böylece yerel ve CI komutları birebir aynıdır.
- **Önbellek:** `bin/_lib.sh`, GitHub Actions'ta (`GITHUB_ACTIONS=true`) Composer ve npm önbelleklerini
  `$RUNNER_TEMP/{composer,npm}-cache` dizinlerine bağlar (actions/cache saklar); yerelde adlandırılmış Docker
  birimleri kullanılır. npm önbelleği artık `/npm-cache`'e bağlanır (`npm_config_cache`): Linux'ta `--user` ile
  çalışan konteyner `/root/.npm`'e erişemiyordu. Cypress imajı zstd arşiviyle önbelleklenir (TG-CI-07).
- **Runner:** `ubuntu-26.04` (sync iş akışı zaten kullanıyor). actionlint 1.7.12 bu etiketi tanımadığı için
  `.github/actionlint.yaml`'da bildirildi.

### K-B4-02 · Kapsam eşiği ayrı bir işte, iki işin çıktısı birleştirilerek (TG-TST-02)
- **Bağlam:** `app/Domain` kapsamı yalnızca unit testlerle %70'tir (Settings, AuditLogger, ContentBlocks
  veritabanı ister); tüm takımla %99,6. Genel kapsam tüm takımla %97,9.
- **Karar:** `test-unit` ve `test-component` Clover çıktısı üretir (`coverage/unit.xml`, `coverage/feature.xml`);
  zorunlu `kapsam` işi ikisini satır bazında birleştirir (`tests/kapsam.php`, `Tests\Support\CoverageGate`) ve
  genel %80, `app/Domain` %90 eşiğini uygular. Yerelde `make test` = `test-unit` + `test-component` (migration
  gidiş-dönüşü dahil) + `kapsam`. Hızlı koşum için `bin/test` değişmedi.

### K-B4-03 · RELEASE sözleşmesi (B1 /health ile ortak)
- **Karar:** Deploy paketinin kökünde (`public_html/RELEASE`) tek satır: 40 karakterlik commit kimliği + satır
  sonu (`bin/build-package`). Depoda RELEASE yoktur (`.gitignore`); yerelde/CI'da dosya yoksa deploy sonrası
  adımlar hiçbir şey yapmaz. `/health` (B1) aynı dosyayı okur; deploy.yml `/health` yanıtında bu kimliği arar
  (`.github/scripts/saglik-bekle.sh`, yanıt biçiminden bağımsız: gövdede SHA geçmeli, HTTP 200).
- `App\Support\Deployment\ReleaseState::currentRelease()` B1'in de kullanabileceği okuyucudur (kırpılmış içerik;
  boş, 200 karakterden uzun veya boşluk içeren içerik geçersiz).

### K-B4-04 · Deploy sonrası adımlar ve hata davranışı (TG §10.3 adım 5, TG-ENV-10)
- **Karar:** `routes/console.php`'de `post-deploy` olayı (`Schedule::call`, her dakika, kuyruktan önce,
  `withoutOverlapping(15)`, `evenInMaintenanceMode`) `App\Support\Deployment\PostDeploy::run()`'ı çağırır.
  RELEASE, `storage/app/private/deploy/release-state.json`'daki (üretimde app-data altında) son uygulanan
  sürümden farklıysa: `down --render=errors::503 --retry=60` → `app:prepare-directories` → `migrate --force` →
  `config:cache` → `route:cache` → `view:cache` → `PageCache` sürümü artırılır → `up`. Hepsi
  `Illuminate\Contracts\Console\Kernel::call` ile aynı süreçte (TG-ARC-01). Ayrıca önbellek kilidi
  (`deploy:post-deploy`, 15 dk) aynı anda iki çalışmayı engeller. Elle: `php artisan app:post-deploy [--force]`.
- **config:cache tuzağı:** komut yapılandırmayı okumak için `bootstrap/app.php`'yi aynı süreçte yeniden açar ve
  yeni uygulama örneği `Container::getInstance()`/facade kökü olur; Laravel bunu geri almaz. `KernelArtisanRunner`
  her komuttan sonra asıl uygulamayı geri yükler (tests/Feature/Deploy/PostDeployIntegrationTest.php).
- **Hata:** Site bakım modunda **bırakılmaz** (`up` her durumda çağrılır). Gerekçe: TG-DB-02 gereği yeni kod eski
  şemayla çalışabilir; tüm siteyi 503'te tutmak yerine hata görünür kılınır: günlüğe `error` (adım adı ve istisna),
  durum dosyasına `last_error`; `/health` bekleyen migration'ı raporladığı için deploy.yml kırmızı olur ve terfi
  durur. Önbellek adımında hata olursa `config:clear` + `route:clear` (önbelleksiz çalışmak güvenli). Tam sayfa
  önbelleği hata durumunda da geçersiz kılınır. Aynı sürüm 5 dakika arayla en çok 3 kez denenir; sonra yeni bir
  RELEASE veya `--force` gerekir. Deploy'dan önce bakım modu elle açılmışsa açık bırakılır; yarıda kalan bir
  denemenin (durum dosyasında `running`) açtığı bakım modu bir sonraki dakikada kapatılır.
- **Not:** `public/index.php`'nin bakım ön denetimi `../storage/framework/maintenance.php`'ye bakar; üretimde
  storage app-data'da olduğu için bu ön denetim devreye girmez, bakım sayfasını Laravel'in
  `PreventRequestsDuringMaintenance` ara katmanı sunar (davranış aynı, yalnızca açılış maliyeti var).

### K-B4-05 · deploy.yml tasarımı (TG §10.3, TG-CI-03/04, TG-GIT-08/09)
- **Yeşil denetimi:** `workflow_run` yerine `push` + yoklama: `dogrula` işi bu commit'in `ci.yml` ve
  `security.yml` push çalıştırmalarını (`actions: read`) bitene kadar bekler (en çok 60 dk) ve ikisinin de
  `success` olmasını ister. İki iş akışına bağlı `workflow_run` her biri için ayrı tetiklenip yarışırdı.
- **Paket:** `bin/build-package` (CI'daki `build` işi de aynı betiği çalıştırır): `git archive` + `composer
  install --no-dev --optimize-autoloader` + `npm ci && npm run build`; TG'deki `tests/ docker/ .github/
  node_modules/` yanında `bin/`, `.githooks/`, geliştirme ayar dosyaları ve `bootstrap/cache/*.php` de çıkarılır
  (üretimde önbellek app-data'dadır). Doğrulama: vendor, `public/build/manifest.json`, Filament varlıkları,
  dev paketi/`Tests\` autoload'u yok, `public/media` yok, `php artisan` açılıyor.
- **Dallara yazma:** paket, dalın mevcut ucunu ata alan **tek commit** olarak (`git commit-tree`, force push yok)
  deploy anahtarıyla SSH üzerinden yazılır (`.github/scripts/paketi-yayimla.sh`); ağaç aynıysa yazılmaz
  (yeniden çalıştırma idempotent). Üretime **aynı artefakt** yazılır, yeniden derlenmez. GitHub ana makine
  anahtarları `api.github.com/meta`'dan alınır (`StrictHostKeyChecking=yes`).
- **Etiket:** `vYYYY.AA.GG-N` (İstanbul tarihi, günün sıra numarası) `gh release create --generate-notes` ile;
  yalnızca `production` işinde `contents: write`. Elle yeniden yayım (`surum` girdisi) main geçmişindeki bir
  commit/etiket ister ve yeni bir etiket alır.
- **Bildirim:** TG §10.3 adım 9'daki e-posta, GitHub'ın başarısız iş akışı bildirimidir (tetikleyen kullanıcıya
  varsayılan olarak gider); ek servis yok.

### K-B4-06 · Senaryo test uç noktaları (TG-TST-05)
- **Konum:** Denetleyiciler, tohumlar ve sıfırlayıcı `tests/Senaryo/` altındadır (`Tests\` autoload-dev):
  üretim paketine girmezler (`composer install --no-dev`, `tests/` çıkarılır). `routes/site/_testing.php`
  yalnızca `APP_ENV=testing` iken rotaları kaydeder; diğer ortamlarda dosya erken döner, sınıflar yüklenmez.
- **CSRF:** Rotalar `site` grubundadır (oturum, çerez ve CSRF yok); Cypress `cy.request` ile çağırır. Üretimde
  var olmadıkları için TG-SEC-07 istisnası sayılmaz. 404 davranışı production/local/staging için test edilir.
- **Güvenlik payı:** Sıfırlama yalnızca adı `senaryo_` veya `test_` ile başlayan veritabanında çalışır (yanlışlıkla
  `APP_ENV=testing` verilmiş bir ortamda veri kaybını önler).
- **Sıfırlama:** TRUNCATE değil DELETE (MariaDB'de TRUNCATE örtük commit yapar, Pest'teki RefreshDatabase
  işlemini bozar); ardından önbellek ve tam sayfa önbelleği temizlenir, `RoleSeeder` + `SettingsSeeder` çalışır.
- **Saat:** `POST /_test/saat` durumu varsayılan önbellek deposuna yazar; global ara katman
  `App\Http\Middleware\ApplyTestingState` (yalnızca testing ortamında etkin, `bootstrap/app.php`'de en başta)
  her istekte `Carbon::setTestNow` uygular. Aynı ara katman testing ortamında Vite `public/hot` dosyasını yok
  sayar (senaryo konteyneri ana makinedeki Vite sunucusuna erişemez).

### K-B4-07 · Cypress kurulumu (TG-TST-03..07)
- **Sürüm:** `cypress` 15.21.2 (npm) ve aynı sürümün `cypress/included` imajı (sha256 ile sabit). 16.x seçilmedi:
  TG'nin istediği `cypress-axe` henüz 15'e kadar destekliyor. `.npmrc` `ignore-scripts=true` olduğundan npm
  Cypress ikilisini indirmez; ikili imajdadır.
- **Çalıştırma:** `bin/senaryo` (K-B4-01'deki ilkeyle): `senaryo_<worktree>` veritabanı, `storage`/
  `bootstrap/cache`/`public/media` tmpfs olan geçici uygulama konteyneri (`SESSION_SECURE_COOKIE=false`, K-B1-05: testing ortamında Secure açıktır;
  önbellek/oturum/tam sayfa önbelleği veritabanında; `MAIL_MAILER=array`), Cypress konteyneri uygulamaya ağ
  içinden `http://aykuttosun-senaryo-<worktree>` ile bağlanır. Ana makinede port açılmaz.
- **Etiket süzme:** Cypress 15 "expose" dönemine geçtiği için Cucumber ön işlemcisi etiketleri `config.expose`'tan
  okur; `--env tags=…` etkisizdir, `--expose tags=…` kullanılır. Uyan senaryo yoksa görünüm atlanır
  (`tests/senaryolar/araclar/senaryo-say.mjs`).
- **Görünümler:** masaüstü 1280×800 tüm senaryolar; mobil 390×844 yalnızca `@ziyaretci` (PR'da); gece ikisi de
  tümü. Video yalnızca başarısız spec'lerde saklanır; `retries: 0` (TG-TST-09).

### K-B4-08 · gherkin-lint yerine kendi Gherkin denetimimiz; yeni bağımlılıklar
- **Bağlam:** `gherkin-lint` (4.2.4, son sürüm 2023) `lodash` ve `protobufjs`'in yüksek seviyeli açıklı
  sürümlerini getiriyor; TG-SEC-17 kapısı (`npm audit --audit-level=high`) kırmızı olurdu.
- **Karar:** `tests/senaryolar/araclar/gherkin-denetimi.mjs` (`npm run lint:gherkin`, lint-meta) resmî
  `@cucumber/gherkin` ayrıştırıcısıyla: yol, `# language: tr`, ayrıştırma, benzersiz senaryo adı, "O zaman"
  adımı, arayüz ayrıntısı yasağı, etiket biçimi. data-test kuralı ESLint eklentisi olarak
  (`tests/senaryolar/araclar/eslint-data-test.js`).
- **Yeni npm geliştirme bağımlılıkları:** `cypress`, `@badeball/cypress-cucumber-preprocessor`,
  `@bahmutov/cypress-esbuild-preprocessor`, `esbuild` (TG §9'un Cypress + Cucumber + esbuild kurgusu),
  `cypress-axe` + `axe-core` (TG §10.1 test-senaryo), `@cucumber/gherkin`, `@cucumber/messages`,
  `@cucumber/tag-expressions` (ön işlemcinin zaten getirdiği paketler; denetim ve sayaç betikleri doğrudan
  kullandığı için açıkça yazıldı).
- **Yeni Composer geliştirme bağımlılıkları:** `vimeo/psalm` + `psalm/plugin-laravel` (TG §10.2 sast: "Psalm
  taint analizi"). Psalm yalnızca taint için kullanılır; tür denetimi PHPStan'dadır. Psalm tüm bulgularını
  SARIF'e yazar, `tests/psalm-taint.php` yalnızca `Tainted*` bulgularını bırakır ve onlarda başarısız olur.
  `bin/tool` artık `psalm`'ı da kabul eder (proc_open gerektirir).

### K-B4-09 · Araç imajları tek dosyada; iş akışı denetimi
- **Karar:** Cypress, gitleaks, actionlint, zizmor, Semgrep, Trivy ve ZAP imajları `docker/araclar/Dockerfile`
  içinde `FROM <imaj>:<sürüm>@sha256:… AS <ad>` satırlarıdır; dosya derlenmez, `bin/_lib.sh at_tool_image <ad>`
  okur. Böylece Dependabot (docker ekosistemi) sürüm ve özetleri günceller (TG-CI-06). Lychee'nin sürüm etiketli
  imajı olmadığı için kırık bağlantı denetimi `lycheeverse/lychee-action` (SHA sabit) ile yapılır.
- `make lint-meta` = composer validate + public/media denetimi + `bin/workflow-lint` (actionlint, zizmor
  çevrimdışı) + Gherkin denetimi. zizmor istisnaları `.github/zizmor.yml`'de gerekçeli: sync iş akışının
  kimlik bilgisi saklaması (push için gerekli) ve `$/` öz-depo sözdizimi (actionlint henüz tanımıyor).
- Dependabot'ta 7 günlük bekleme (`cooldown`) vardır; güvenlik güncellemeleri bundan etkilenmez.

### K-B4-10 · Yetkiler ve güvenlik taramalarının kapsamı
- **Yetki:** Tüm iş akışları `permissions: contents: read` ile başlar. İstisnalar iş düzeyindedir:
  deploy.yml `production` (`contents: write`, etiket/sürüm notu), `dogrula` (`actions: read`); security.yml
  SARIF yükleyen işler (`security-events: write`, TG §10.2 SARIF yüklemeyi istediği için); geçici
  `sync-tefekkurdenizi.yml` (`contents`/`pull-requests: write`, plan §2'deki legacy eşitlemesi). Bu dosyadaki
  Action'lar da SHA'ya sabitlendi; davranışı değişmedi.
- **Trivy:** Docker Compose ve `.htaccess` Trivy'nin yapılandırma tarayıcılarında yok; yalnızca Dockerfile
  taranır. `.htaccess` kuralları Pest testleri ve her deploy'daki `@duman` senaryosuyla
  (`guvenlik/gizli-yollar.feature`, TG-ENV-07) doğrulanır. DS-0002 (USER yok) iki Dockerfile için gerekçeyle
  `.trivyignore.yaml`'da.
- **DAST:** ZAP temel taraması `docker compose up app` ile kalkan uygulamaya karşı; uyarılar raporda, yalnızca
  FAIL düzeyi başarısız sayılır (`-I`). PR'da `dast` etiketiyle açılır.

### K-B4-11 · Gecelik denetimler
- Lighthouse 12'de PWA kategorisi ve `service-worker`/`installable-manifest` denetimleri kaldırıldı; gece
  performans (≥0,90), erişilebilirlik (≥0,90) ve LCP (<2,5 sn) bütçeleri zorlanır, sunucu yanıtı (<300 ms)
  uyarıdır. PWA davranışı (manifest, service worker, çevrimdışı okuma) site kabuğunun (B3) senaryolarıyla
  sınanmalıdır.
- Canlı siteye bakan işler (Lighthouse, kırık bağlantı, güvenlik başlıkları) `PRODUCTION_URL` depo değişkeni
  tanımlanana (geçiş) kadar atlanır.

### K-B4-12 · pre-commit kancaları
- `.githooks/pre-commit`: commit'e eklenen PHP dosyalarında `pint --test`, JS'de ESLint, ardından
  `gitleaks git --staged`. `make hooks` `core.hooksPath`'i ayarlar; bu ayar ortak Git yapılandırmasındadır ve
  tüm worktree'leri etkiler, bu yüzden otomatik kurulmaz. `.gitleaks.toml` varsayılan kuralları genişletir;
  yalnızca açıkça sahte test/yerel değerler izin listesindedir.

## B-E – Dalga B entegrasyonu (24-11-2026)

### K-BE-01 · Birleştirme ve çakışma çözümleri
- **Sıra:** B1 → B2 → B3 → B4, her biri `--no-ff`; her birleştirmeden sonra `bin/test` ve `make lint` yeşil.
- **`bootstrap/providers.php`:** `SecurityServiceProvider` ve `MediaServiceProvider` birlikte (AppServiceProvider'dan
  sonra, AdminPanelProvider'dan önce).
- **`bootstrap/app.php`:** global ara katmanlar tek `prepend` çağrısında: `ForceHttps`, `SecurityHeaders`,
  `ApplyTestingState`. `site` grubu: `RedirectTrailingSlash`, `CachePublicPage`, `SubstituteBindings`. Güvenlik
  başlıkları global ve en dışta olduğundan `CachePublicPage`'in önündedir; HIT yanıtları başlıkları ve taze nonce'u
  alır (`SecurityHeadersTest`).
- **Kilit dosyaları:** `composer.lock` B4'ün kilidinden alınıp `bin/composer update chillerlan/php-qrcode` ile
  B3'ün kök bağımlılığı eklendi (yalnızca içerik özeti değişti); `package-lock.json` B4'ün kilidinden alınıp
  `npm install` ile `alpinejs` → `@alpinejs/csp` (B3) uygulandı. Elle karma düzenlenmedi.
- **`eslint.config.js`:** B3'ün service worker bloğu, B1'in `tests/Browser` bloğu ve B4'ün senaryo blokları birlikte;
  Node betikleri bloğu `tests/senaryolar/araclar` dizinini de kapsar.

### K-BE-02 · Senaryo `data-test` adları
- **Karar:** `tests/senaryolar/README.md`'deki anlaşılan adlar arayüze eklendi: giriş formu `giris-eposta`,
  `giris-parola`, `giris-gonder` (`App\Filament\Auth\Login`), Özet `panel-ozet` (`resources/views/filament/pages/
  dashboard.blade.php`), kabuk `site-baslik` (`<header class="topbar">`), `site-menu` (masaüstü ana menü; eski
  `nav-header`), `tema-dugmesi` (eski `theme-toggle`), `site-alt-bilgi` (eski `footer`). Varlıkları Pest ile de
  denetlenir (`LoginThrottleTest`, `DashboardTest`, `SiteLayoutTest`, grup TG-TST-04).
- **Yeni adlar** Türkçe kebab-case yazılır ve senaryo bir öğeye dayandığı anda README tablosuna eklenir. B2/B3'ün
  senaryo yokken verdiği İngilizce adlar (`menu-open`, `preview-iframe`, `settings-save` …) şimdilik yerinde kalır;
  bir senaryo onlardan birine dayanacaksa ad Türkçeye çevrilir ve tabloya yazılır (toplu yeniden adlandırma,
  dayanan senaryo yokken gereksiz değişiklik olurdu).

### K-BE-03 · Kabuk senaryosunda tema denetimi
- **Bağlam:** B3, varsayılanla aynı tema seçildiğinde `td-theme` kaydını siler ve varsayılan "cihaz ayarı" ise
  `data-theme`'i kaldırır (site ayarındaki varsayılan değişince ziyaretçiler de izlesin, K-B3). B4'ün adımları eski
  sitedeki gibi her zaman `localStorage["td-theme"] == data-theme` bekliyordu.
- **Karar:** B3'ün davranışı korunur. Adımlar görünen temayı (`data-theme`, yoksa `prefers-color-scheme`) denetler;
  "tema tercihi hatırlanır" sayfayı yeniden yükleyip görünen temanın aynı kaldığını doğrular.

### K-BE-04 · Erişilebilirlik denetimi giriş animasyonunu bekler
- **Bağlam:** Ana içerik `.fade` animasyonuyla (0,3 sn, opaklık 0→1) açılır; axe bu sırada renk karşıtlığını yarı
  saydam metinle ölçüp `color-contrast` ihlali veriyordu (gerçek renkler 15:1 ve 5:1 üzeri).
- **Karar:** `cy.erisilebilirlikDenetle()` sonlu animasyonların bitmesini bekler; ihlaller (kural, etki, öğeler)
  `cy.task('log')` ile koşum çıktısına yazılır.

### K-BE-05 · `/health` sürümü `ReleaseState`'ten okur
- **Karar:** `App\Support\Health\HealthCheck` RELEASE dosyasını kendisi okumaz; deploy sonrası adımlarla ortak
  okuyucu `App\Support\Deployment\ReleaseState::currentRelease()` kullanılır, üzerine commit kimliği biçim
  denetimi (7–64 onaltılık karakter, aksi halde `dev`) uygulanır. `HealthCheck::RELEASE_FILE` kaldırıldı.
  `HealthTest` artık deponun köküne RELEASE yazmaz; geçici bir dosyayla `ReleaseState` bağlar.

### K-BE-06 · Bakım sayfasında nonce
- **Bağlam:** Deploy sonrası adımlar bakımı `down --render errors::503` ile açar; Laravel sayfayı bir kez çizer ve
  her istekte aynı gövdeyi döner. B3'ün 503 görünümündeki satır içi betik (tema, yazı boyutu) çizim anındaki nonce'u
  taşıdığından `SecurityHeaders`'ın yazdığı yeni nonce'lu CSP onu engelliyordu.
- **Karar:** `SecurityHeaders`, uygulama bakımdayken dönen 503 yanıtlarındaki `nonce="…"` değerlerini o isteğin
  nonce'uyla değiştirir (gövde kendi şablonumuzdur). Test: `SecurityHeadersTest` "bakım sayfası …" (bakım dosyaları
  geçici storage'a yazılır; çalışma kopyasındaki geliştirme sitesi bakıma girmez).

### K-BE-07 · CSP tamamlamaları
- **Panel `frame-src 'self'`:** `PreviewAction` imzalı önizlemeyi aynı kökenden iframe'de açar; panel politikası
  site politikasındaki `frame-src https://www.youtube-nocookie.com`'u devralıyordu ve çerçeveyi engelliyordu.
- **Vite geliştirme sunucusu:** `public/hot` varken (yalnızca `APP_ENV=local`) sunucunun kökeni `font-src` ve
  `img-src`'ye de eklenir; B3'ün kendi sunucumuzdaki yazı tipleri geliştirmede `localhost:5173`'ten gelir ve
  engelleniyordu. Üretim politikası değişmez.
- `tests/Browser/csp-probe.mjs` B2/B3 panel sayfalarını, medya yükleme penceresini, `/cevrimdisi` ve 404 sayfasını
  da gezer.

### K-BE-08 · Logo ayarları MediaPicker'a çevrilmedi
- **Bağlam:** B3'ün dört logo/görsel ayarı (üst bar logosu, paylaşım görseli, uygulama simgesi, Tefekkür Denizi
  logosu) depodaki `public/brand` ve `public/icons` dosyalarından seçilir; B2'nin `MediaPicker`'ı değeri bir modelin
  `mediables` ilişkisine yazar (`dehydrated(false)`), ayarlar sayfasında model yoktur.
- **Karar:** Şimdilik depodaki marka dosyalarından seçim kalır. Gerekçe: (1) üst bar logosu SVG'dir ve medya
  kütüphanesi güvenlik gereği SVG kabul etmez (TG-SEC-11, K-B2); (2) marka seti sürüm denetimindedir ve hata
  sayfaları (5xx) veritabanına dokunmadan logo gösterebilir; (3) MediaPicker'ı modelsiz ayara bağlamak, medya
  silinince kırık logo ve "nerede kullanılıyor" listesinde görünmeme sorununu getirir.
- **Sonraki adım (açık konu):** İG "Kurumsal Logo ve Simge Yönetimi" yeni bir logonun panelden yüklenmesini
  gerektirirse: `settings` için bir sahip modeli (ör. `BrandAsset` kaydı, `HasMedia`) eklenip PNG/WebP logolar
  MediaPicker ile bağlanır, SVG varsayılanlar depoda kalır. Koddaki notlar bu karara yönlendirildi.

### K-BE-09 · Geliştirme ortamının güncellenmesi
- Ana checkout'ta `bin/composer install`, `bin/npm ci` (node konteyneri yeniden başlatıldı; `@alpinejs/csp`),
  `bin/artisan migrate` (fresh değil) ve yalnızca yeni modül tohumu `SiteShellSeeder` (tekrar çalıştırılabilir:
  ayarlar `setDefault`, menü konum başına bir kez, iletişim kanalları tablo boşsa) denetim kaydı kapalıyken
  çalıştırıldı. `DevelopmentUserSeeder` yeniden çalıştırılmadı (yerel parolaları README değerine döndürürdü).
- `.env`'e yeni anahtar gerekmedi; `APP_ENV=local` olduğundan oturum çerezi Secure değildir ve Safari dahil giriş
  http://localhost:8080 üzerinden çalışır (K-B1-05, README).

## B-D1 – Dalga B doğrulama düzeltmeleri, 1. tur (24-11-2026)

Bağımsız doğrulayıcıların bulguları. Her düzeltmenin gerileme testi `TG-TST-10` grubundadır.

### K-BD-01 · Hatalı giriş hesap sayacı çözümlenen kimliğe bağlıdır (TG-SEC-02)
- **Bağlam:** Hesap sayacının anahtarı girilen adresin küçük harfli haliydi; `users.email` ise
  `utf8mb4_unicode_ci` ile aksan duyarsız karşılaştırılır. `édítor@…`, `editör@…` gibi her varyant aynı kullanıcıya
  giriş yapıp kendi boş sayacını alıyordu; kilitli hesaba doğru parolayla girilebiliyor, IP değiştirerek hesap
  boyutu tümüyle aşılabiliyordu. Başarılı giriş de asıl sayacı siliyordu.
- **Karar:** `LoginThrottle::accountIdentity()` adresi veritabanında arar (karşılaştırmayı harmanlama yapar);
  kullanıcı varsa anahtar `user:<id>`, yoksa NFKD + birleşik işaretler atılmış + küçük harf adres. Başarılı girişte
  `clear(User)` kullanıcının sayacını siler. `users.email`'i ikili harmanlamaya çevirmek tüm uygulamada büyük/küçük
  harf davranışını değiştireceği için seçilmedi.

### K-BD-02 · Deneme parola denetiminden önce atomik olarak sayılır (TG-SEC-02)
- **Bağlam:** Bekleme denetimi ile hatanın sayılması ayrıydı; eşzamanlı istekler denetimi birlikte geçiyor (10
  istekte 9 parola denendi, 5 sayıldı), yeni satırlarda `SELECT … FOR UPDATE` + `INSERT` kilitlenmeye (deadlock,
  HTTP 500, sayılmayan deneme) düşüyordu.
- **Karar:** Giriş sayfası `LoginThrottle::reserve()` ile denemeyi parola denetiminden ÖNCE sayar: satırlar önce
  `INSERT IGNORE` ile kilitsiz oluşturulur, sonra anahtar sırasıyla `FOR UPDATE` kilitlenir (sabit sıra, eşzamanlı
  isteklerin birbirini kilitlemesini önler); hesap veya IP beklemedeyse hiçbir şey sayılmadan reddedilir. Parola
  doğruysa (giriş veya iki adımlı doğrulama adımı) ya da deneme parola denetimine ulaşmadıysa (form doğrulaması, hız
  sınırı) `release()` sayılanı ve bu denemenin başlattığı beklemeyi geri alır; başarılı giriş IP sayacını artırmaz.
  İşlemler kilitlenmede 5 kez yeniden denenir. İki adımlı doğrulamadan sonraki yeniden denetim gibi `reserve()`
  dışındaki yollar `recordFailure()` kullanır.
- **Doğrulama:** Geliştirme uygulamasına aynı anda 10 hatalı giriş (yeni hesap ve IP), üç kez: her seferinde
  `{invalid: 4, locked: 6}`, sayaç tam 5, HTTP 500 yok. Ardından doğru parolayla giriş: hesap sayacı silindi, IP
  sayacı 0.

### K-BD-03 · Parola sıfırlama bağlantısı APP_URL'den; bilinmeyen Host reddedilir; e-posta Türkçe (TG-SEC-03)
- **Bağlam:** Sıfırlama bağlantısı isteğin Host başlığından üretiliyordu; `Host: evil.example` ile istenen
  bağlantı saldırganın alan adına gidiyordu (hesap ele geçirme). E-posta İngilizceydi.
- **Karar:** `RequestPasswordReset::request()` yalnızca kendi süresince URL kökünü ve şemasını `APP_URL`'ye
  zorlar. Kök genel olarak (`URL::forceRootUrl` her istekte) zorlanmadı: site `www.` gibi başka bir adla da
  açılırsa varlık ve Livewire adresleri başka kökene gider, CSP `'self'` ve oturum çerezi bozulurdu. Ek olarak
  `bootstrap/app.php`'de `$middleware->trustHosts()`: üretimde Host yalnızca APP_URL'nin alan adı ve alt alan adları
  olabilir, diğerleri 400 (Laravel bunu local/testing'de atlar). Laravel'in sıfırlama bildirimi ve e-posta
  şablonunun metinleri `lang/tr.json`'dadır.

### K-BD-04 · Tablo sıralaması denetim kaydı ve önbellek yenilemesi yazar (TG-SEC-06, TG-APP-24)
- **Bağlam:** Filament `->reorderable()` sıralamayı tek bir sorgu-oluşturucu UPDATE'iyle yazar; model olayları
  çalışmaz. İletişim kanallarının sırası değişince denetim kaydı düşmüyor, tam sayfa önbelleği yenilenmiyordu.
- **Karar:** `App\Filament\Tables\AuditedReordering::for(Model::class)` `->afterReordering()`'e verilir: bir
  "Düzenleme" kaydı (`summary: {reorder: [yeni sıradaki kimlikler]}`, panelde "Yeni sıra: #3, #2, #1") ve
  `PageCache::bump()`. Bir test, `app/Filament` altında `->reorderable(` kullanan her dosyanın bunu bağladığını
  denetler (Dalga C içerik tabloları dahil). Menü öğeleri (Repeater, kayıt başına `save()`) ve içerik blokları
  (sahip modelin `save()`'i) model olaylarını zaten tetikler.

### K-BD-05 · Medya dizininin gerçek Apache denetimi her senaryo koşumunda (TG-ENV-08, TG-APP-21)
- **Bağlam:** Gerçek Apache testleri `SMOKE_BASE_URL` olmadan atlanıyordu ve hiçbir yerde verilmiyordu; ayrıca
  `Http` facade'ı testlerde dış isteği engellediği için verilse de çalışmazdı.
- **Karar:** Testler `tests/Canli/MediaApacheTest.php`'ye taşındı (phpunit.xml takımlarında değil; `bin/test` koşmaz,
  "2 skipped" kalktı). `bin/senaryo` geçici uygulama konteynerini başlattıktan sonra testleri AYNI konteynerde
  `SMOKE_BASE_URL=http://127.0.0.1` ile koşar: dosyayı yazan PHP ile sunan Apache aynı `public/media`'yı (tmpfs,
  `app:prepare-directories`'in `.htaccess`'i) görür; Laravel açılmaz, veritabanı kullanılmaz, istekler Guzzle ile.
  Mobil koşumda tekrarlanmaz. `make senaryo` ve CI'daki `test-senaryo (masaustu)` işi böylece kapsar.
  `.htaccess` kaldırılınca iki testin de düştüğü doğrulandı. `@duman` senaryosundaki `/media/deneme.php` canlı sitede
  .htaccess'in varlığını (403, yoksa Laravel 404) denetler; PHP'nin çalışmadığını bu test kanıtlar.

### K-BD-06 · Panel CSP'si yükleme önizlemesi için blob: kabul eder (TG-SEC-09)
- **Bağlam:** FilePond (medya kütüphanesi "Dosya yükle", MediaPicker "+") seçilen görselin önizlemesini `blob:`
  görselle çizer ve görseli `blob:` Web Worker'da işler; panel politikası ikisini de engelliyordu.
- **Karar:** Yalnızca `csp.panel`: `img-src 'self' data: blob:`, `worker-src 'self' blob:`. Site politikasında
  `blob:` yoktur (testle). `tests/Browser/csp-probe.mjs` yükleme penceresinde tarayıcıda çizilen 800×500 JPEG'i
  seçer; gerçek Chrome'da ihlal yok.

### K-BD-07 · Service worker: kabuk kırpılmaz, panel istekleri önbelleğe girmez (TG-APP-23)
- **Kabuk:** Sitenin derlenmiş CSS/JS'i (`SW_CONFIG.assets`) kurulumda sürümlü, kırpılmayan kabuk önbelleğine
  yazılır. Önceden en eski önce kırpılan `td-assets`'e (120 kayıt) yazılıyordu ve ~120 görselden sonra
  siliniyordu. Gerçek Chrome: 125 görselden sonra kabukta üç derleme dosyası duruyor, `td-assets` 120.
- **Panel:** `/css/filament`, `/js/filament`, `/fonts/filament` atlanan öneklere eklendi; ayrıca Referer'ı atlanan
  bir önekte (ör. `/panel/medya`) olan istekler (medya küçük resimleri) önbelleğe alınmaz. Gerçek Chrome: panel
  gezildikten sonra `td-assets`'te Filament yazı tipi yok.
- **Kozmetik:** Ana sayfa "Sohbetleri İzle" düğmesi eski sitedeki çerçevesiz üçgeni kullanır
  (`SiteIcon::PlayTriangle`, `M7 4v16l13-8z`). Ana sayfa C1'de yeniden yapılınca kart simgeleri de bunu kullanır.

### K-BD-08 · Belgelenen Artisan komutları denetlenir
- `config/filesystems.php` var olmayan `media:prepare` komutunu gösteriyordu; `app:prepare-directories` olarak
  düzeltildi. `DocumentedCommandsTest`, config/app/routes/bin/docs/stubs ile README, CONTRIBUTING ve Makefile'da
  `php artisan …` / `bin/artisan …` olarak geçen her komutun kayıtlı olduğunu denetler.

### K-BD-09 · Deploy kuyruğu GitHub sınırı; CI çalıştırmaları commit'e özgü (TG-CI-04)
- **Sapma (TG-CI-04):** GitHub bir eşzamanlılık grubunda en çok BİR bekleyen çalıştırma tutar; yenisi gelince
  bekleyen iptal edilir (`cancel-in-progress: false` yalnızca ÇALIŞANI korur). Üretim onayı beklenirken iki merge daha
  olursa aradaki deploy iptal olur. Bu GitHub Actions ile aşılamaz; kabul edildi çünkü en yeni çalıştırma main'in
  ucunu yayımlar ve önceki commit'leri içerir, hiçbir değişiklik kaybolmaz. `deploy.yml` yorumu buna göre yazıldı.
  Çalışan deploy hâlâ iptal edilmez.
- **CI/güvenlik grupları:** `ci.yml` ve `security.yml` push'ta `github.ref` yerine `github.sha` ile gruplanır
  (PR'da PR numarası, eski PR çalıştırması iptal). Önceden ardışık merge'de önceki commit'in bekleyen çalıştırması
  iptal oluyor, o commit'in deploy'u `is-akislarini-bekle.sh`'te "cancelled" görüp kırmızıya düşüyordu.

### K-BD-10 · Paket listesi (packages.php) sürümle gelir (TG-CFG-04)
- **Bağlam:** Üretimde `packages.php` kalıcı `app-data/bootstrap-cache`'teydi; Laravel onu yalnızca yoksa yeniden
  üretir. Kaldırılan bir paketin sağlayıcısı uygulamayı ve `schedule:run`'ı (deploy sonrası adımları) açılmaz
  yapıyor, eklenen paketin sağlayıcısı kaydedilmiyordu.
- **Karar:** `App\Foundation\Application::RELEASE_CACHE_FILES = ['cache/packages.php']` app-data'ya
  taşınmaz, `public_html/bootstrap/cache`'ten okunur. `bin/build-package` composer `--no-dev`'in
  (`package:discover`) ürettiği dosyayı pakette bırakır, varlığını ve geliştirme paketi içermediğini doğrular;
  diğer önbellek dosyalarını (doğrulama açılışının yazdığı `services.php` dahil) çıkarır. `services.php` app-data'da
  kalır: Laravel sağlayıcı listesi değişince onu kendisi yeniden üretir. Paket Git ağacında izlenen bir dosya olarak
  gelir ve çalışma anında yazılmaz; Hostinger'ın çekmesini bozmaz.

### K-BD-11 · gitleaks: kimlik testlerinin sahte parolası izin listesinde
- `make secrets` (zorunlu `secrets` işi) B1'in test parolası `dogru-parola-12345` için 9 bulguyla düşüyordu; değer
  Git geçmişinde olduğundan testte adını değiştirmek yetmez. `.gitleaks.toml`'a `^dogru-parola-\d+$` eklendi;
  `make secrets`: sızıntı yok. Bir test izin listesinin sahte değerleri kapsadığını, gerçek görünenleri
  kapsamadığını denetler.

### K-BD-12 · Ortak dosya değişiklikleri
- `bootstrap/app.php` (`trustHosts()`), `config/security.php` (panel `img-src`/`worker-src`),
  `config/filesystems.php` (yorum), `.github/workflows/{ci,deploy,security}.yml` (eşzamanlılık), `bin/senaryo`,
  `bin/build-package`, `app/Foundation/Application.php`, `.gitleaks.toml`, yeni `lang/tr.json`, yeni
  `tests/Canli/`.


## C0 – Ortak içerik parçaları (24-11-2026)

Dalga C'nin altı içerik paketinin (C1–C7) her birinin ayrı ayrı yazıp çakışacağı küçük ortak parçalar. Modüller
bunları **kullanır, yeniden yazmaz**; kendi modeli, migration'ı, rotası ve görünümü modülündedir.

### K-C0-01 · `ContentType`: tür = morph takma adı = önizleme türü = dinleme sayacı türü
- **Karar:** `App\Domain\Content\ContentType` (string enum): `ayet`→`App\Models\Verse` (C1), `hadis`→`Hadith` (C1),
  `soz`→`Saying` (C4), `makale`→`Article` (C2), `deneme`→`Essay` (C2), `siir`→`Poem` (C3),
  `kulliyat-serisi`→`BookSeries` (C5), `eser`→`Book` (C5), `sohbet`→`TalkSeries` (C6), `sayfa`→`Page` (C7).
  `label()`/`pluralLabel()` Türkçe, `modelClass()` (dizgi; sınıflar modüllerde yazılır), `listenable()` (`makale`,
  `deneme`, `siir`, `soz`, `eser`, `sayfa`), `morphMap()`, `tryFromModel($model)`, `tryFromMorph($değer)`.
- **Morph map:** `AppServiceProvider::boot()` → `Relation::morphMap(ContentType::morphMap())`. `enforceMorphMap`
  **kullanılmaz**: `User`, `Media`, `Menu` … satırları (revisions, audit_logs, mediables) tam sınıf adıyla kalır.
  İçerik modellerinin `revisionable_type`, `auditable_type`, `mediable_type` değeri takma addır (`makale`); K-B2-07'deki
  "morph map yok" notu içerik modelleri için böyle değişti. `Mediable::owner()` takma adı
  `Relation::getMorphedModel()` ile çözer (düzeltildi).
- **Çözümleyici:** `App\Support\Content\ContentModels` (tekil): `classFor(tür)` (sınıf yoksa null), `typeFor($model)`,
  `find(tür, id)` (yalnızca `visible()`). Testler gerçek model olmadan bir türü test modeline bağlar:
  `app(ContentModels::class)->use(ContentType::Makale, TestArticle::class)`.

### K-C0-02 · "Sesli Dinle", kart göstergesi ve "PDF olarak indir" (TG-APP-21, İG §4.2/§7)
- **Bağlam:** Eski sitede ses oynatıcı yoktu. Oynatıcı eski görsel dille tasarlandı: `.card` kutusu, altın degrade
  yuvarlak oynat düğmesi (`.video-ph .play` gibi), `.eyebrow` "Sesli Dinle" başlığı + kulaklık simgesi
  (`SiteIcon::Headphones`, yeni), konum çubuğu (altın dolgu), `.btn.sm` "15 sn" geri/ileri düğmeleri, geçen/toplam süre.
  Renkler site.css belirteçlerinden (`--gold`, `--card`, `--line`, `--muted`) geldiği için açık/koyu temada aynı
  kurallar çalışır; 420 px altında daha sıkı.
- **Kullanım:** `<x-site.sesli-dinle :record="$article" />` (isteğe bağlı `baslik="…"`, ek `class`),
  `<x-site.sesli-dinle-simge :record="$article" />` (liste kartı), `<x-site.pdf-indir :record="$article" />`
  (`<p class="download-row"><a class="btn sm" … download>`; risale için
  `:bare="true" class="btn-gold" label="Bu risaleyi PDF olarak indir"`). Kaydın yayımlanmış (`ready`) sesi/PDF'i
  (`HasMedia::firstMedia`) yoksa bileşen **hiçbir işaretleme üretmez**. Listelerde `->with('media.variants')`.
- **İşaretleme:** yerel `<audio preload="none" src="/media/…">` (Apache sunar, Range yerleşik), `<input type="range">`
  konum çubuğu (klavyeyle ok tuşları), `aria-label`'lar Türkçe ("Oynat: <başlık>", "15 saniye geri", "Dinleme konumu",
  `aria-valuetext="0:12 / 12:34"`); süre medya kaydındaki `duration`'dan, yoksa yüklenince. JS'siz ziyaretçiye
  `<noscript>` içinde yerel denetimli `<audio>`. `style` özniteliği ve satır içi işleyici yoktur.
- **Davranış:** `resources/js/moduller/sesli-dinle.js` (olay delegasyonu; medya olayları yakalama evresinde): oynat/
  duraklat, ±15 sn, sürükleme, süre; bir oynatıcı başlayınca sayfadaki diğerleri durur; ilerleme
  `--sesli-dinle-ilerleme` özelliğiyle (CSSOM). Bir kaydın **ilk** oynatmasında, sayfa yüklemesi başına bir kez,
  `fetch(data-dinle-url, {credentials: 'omit', keepalive: true, cache: 'no-store'})`. Sayaç adresi yalnızca
  dinlenebilir türde (K-C0-01) yazılır.

### K-C0-03 · Dinleme sayacı (TG-APP-25, plan §4.7)
- **Tablo:** `listen_counts` (`2026_11_23_000140`, çekirdek blok): `content_type` (ContentType değeri), `content_id`,
  `day` (date, **İstanbul günü**: istatistik ekranındaki "bugün" ile aynı), `count`; `unique(content_type,
  content_id, day)`. IP, çerez, kullanıcı aracısı saklanmaz. Okuma modeli `App\Models\ListenCount` (D3 istatistik).
- **Yazma:** `App\Support\Content\ListenCounter::record(tür, id)` kaydı `ContentModels::find()` ile bulur (görünür
  olmalı, `HasMedia` kullanıyorsa yayımlanmış sesi olmalı) ve `increment()` tek bir
  `INSERT … ON DUPLICATE KEY UPDATE count = count + 1` (`upsert`) çalıştırır (eşzamanlı isteklerde kayıp yok).
- **Rota:** `routes/site/dinle.php`: `GET /i/dinle/{tur}/{id}` (`site.dinle`), `site` grubu + `throttle:dinle`
  (`SecurityServiceProvider::RATE_LIMITS['dinle'] = 60`/dk/IP), `tur` yalnızca dinlenebilir türler, `id` sayı. Yanıt
  gövdesiz **204**, `Cache-Control: no-store, private`, `X-Robots-Tag: noindex`; bilinmeyen tür, olmayan, görünmeyen,
  çöp kutusundaki veya sesi olmayan kayıt **404**. 204 + no-store olduğu için tam sayfa önbelleğine hiç girmez; bu
  yüzden `throttle` burada etkilidir (K-B1-10). Service worker `/i/` önekini önbelleğe almaz (K-B3-10). GET olduğu ve
  yalnızca sayaç artırdığı için CSRF istisnası değildir (plan §4.7).

### K-C0-04 · Panel içerik kiti (TG-APP-01/02/03/04)
- **Yayın alanları** (`App\Filament\Content\PublicationFields::section()` veya `::components()`): `status` seçimi
  yalnızca `PublicationStateMachine::allowedTargets(mevcut)` (yeni kayıtta Taslak'tan), `published_at`
  (İstanbul gösterimi, UTC yazımı — K-A2-13; Zamanlanmış'ta zorunlu), Türkçe yardım metinleri.
- **Sayfalar:** `Pages\CreateContentRecord` / `Pages\EditContentRecord` tabanları `Concerns\MapsPublicationErrors`
  kullanır: `HasPublication`'ın `ValidationException`'ı (`status`/`published_at`) `data.status`/`data.published_at`'e
  taşınır, Türkçe ileti alanın altında görünür (önceden Livewire hata çantasında kayboluyordu). Düzenleme sayfasının
  üst işlemleri: Sürüm geçmişi, çöp kutusuna at, geri yükle, kalıcı sil (policy: yalnızca Admin). Modül önizlemeyi
  başa ekler.
- **Kaynak tabanı:** `App\Filament\Content\ContentResource`: çöp kutusundaki kayıt da düzenleme sayfasında açılır.
- **Tablo:** `ContentTable::configure($table, reorderModel: X::class)` → süzgeçler (durum: fiilî duruma göre — tarihi
  gelmiş Zamanlanmış "Yayında"dadır; çöp kutusu), kayıt işlemleri (düzenle, sil, geri yükle, kalıcı sil) ve toplu
  karşılıkları; hepsi policy'den geçer (TG-APP-01). Kolonlar: `ContentTable::statusColumn()` (`effectiveStatus()`
  rozeti), `publishedAtColumn()`. `reorderModel` verilirse `sort_order` ile sıralanabilir ve `AuditedReordering`
  bağlanır (K-BD-04). Ek süzgeç: `->filters([...ContentTable::filters(), $özel])`.
- **Sürüm geçmişi** (`RevisionHistoryAction`, TG-APP-04): en yeni 50 sürüm; her satırda sürüm no, İstanbul saatiyle
  tarih, kullanıcı (yoksa "Sistem"), olay (Oluşturuldu / Düzenlendi / Geri yüklendi (sürüm N)) ve "Şu anki hâlinden
  farklı: Başlık, Metin" (`HasRevisions::revisionChanges()`, yeni; geri yüklemede korunan durum/tarih/slug/sıra/yazar
  alanları sayılmaz, JSON biçim ve null/boş farkı yok sayılır). Şu anki hâliyle aynı sürüm seçilemez. "Bu sürüme dön"
  → `restoreRevision()` (yeni `restored` sürümü), form yenilenir, başarı bildirimi; denetim kaydı ve tam sayfa önbelleği
  modelin trait'lerinden. Yetki: kaydın policy'sinde `update`; çöp kutusundaki kayıtta gizli. Alan adları:
  `->fieldLabels(['subtitle' => 'Alt başlık'])` (varsayılanlar `DEFAULT_FIELD_LABELS`).
- **Önizleme:** `PreviewAction::make()->previewType(ContentType::Makale)` (dizgi de kabul edilir). Önizleme rotası
  modüle aittir: kendi rota dosyasında literal önekli `GET /onizleme/<tür>/{id}` (ör. `/onizleme/makale/{id}`),
  `web` grubu + `VerifyPreviewSignature`, görünüm site düzeniyle `PageMeta(noindex: true)`; taslak/zamanlanmış da
  önizlenir (K-A2-03, K-B3-13).
- **Kanıt:** `tests/Support/Filament/TestArticles/*` (yalnızca test; `TestArticlePanel::register()` paneli ve
  rotaları test sırasında genişletir, `app/` altında test kaynağı yoktur) + `tests/Feature/Content/PanelKitTest.php`.
- **Tam kaynak örneği** (C2 makaleleri için kısaltılmış):

```php
class ArticleResource extends ContentResource
{
    protected static ?string $model = Article::class;
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Writings;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Başlık')->required(),
            PublicationFields::section(),
            MediaPicker::make('audio')->role(MediaRole::Audio),
            MediaPicker::make('pdf')->role(MediaRole::Pdf),
            ContentBlocks::make('body'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table)->columns([
            TextColumn::make('title')->label('Başlık')->searchable(),
            ContentTable::statusColumn(),
            ContentTable::publishedAtColumn(),
        ])->defaultSort('published_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListArticles::route('/'), 'create' => CreateArticle::route('/create'),
            'edit' => EditArticle::route('/{record}/edit')];
    }
}

class CreateArticle extends CreateContentRecord { protected static string $resource = ArticleResource::class; }

class EditArticle extends EditContentRecord
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [PreviewAction::make()->previewType(ContentType::Makale), ...parent::getHeaderActions()];
    }
}

class ListArticles extends ListRecords
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), CreateDraftFromPdfAction::make()->contentType(ContentType::Makale)->attachPdf()];
    }
}
```

### K-C0-05 · Modül varlık yuvaları (CSS/JS)
- **Karar:** `resources/css/moduller/{sesli-dinle,gunluk-hikmet,yazilar,siir,sozler,kulliyat,sohbet,sayfalar}.css`
  `resources/css/site-extra.css` başındaki `@import` listesiyle aynı derlemeye girer (yeni Vite girdisi, `<head>`
  veya service worker değişikliği yok). `resources/js/moduller/<aynı adlar>.js` birer `init…()` dışa aktarır;
  `resources/js/site.js` hepsini içe aktarıp bir kez çağırır. Her modül yalnızca kendi iki dosyasını düzenler
  (C1 `gunluk-hikmet`, C2 `yazilar`, C3 `siir`, C4 `sozler`, C5 `kulliyat`, C6 `sohbet`, C7 `sayfalar`). Boş dosyalar
  Stylelint/ESLint/Prettier'den geçer. Kurallar: site.css belirteçleri, `style` özniteliği yok, stil yalnızca CSSOM ile,
  olay delegasyonu (K-B3-07).

### K-C0-06 · Tohumlar için örnek medya
- **Karar:** `Database\Seeders\Support\FixtureMedia::audio()` (1,5 sn sessiz MP3: MPEG-1 Layer III 32 kbps mono, 6 KB),
  `::pdf()` (A5, 2 sayfa, gerçek ve seçilebilir Türkçe metin: başlık, numaralı/büyük harfli ara başlıklar, liste,
  dipnot, sayfa üst bilgisi ve numarası; Chrome ile Source Sans 3 — SIL OFL — gömülerek üretildi, 132 KB),
  `::image()` (640×400 JPEG, 8 KB). Dosyalar `database/seeders/Support/fixtures/`; ilk çağrıda `MediaUploader`
  ile yüklenir (aynı denetim/işleme), sonraki çağrılarda aynı SHA-256'lı kayıt döner (kopya yok). İsteğe bağlı
  `title:`/`alt:`; `FixtureMedia::path('ornek-makale.pdf')` testlerde dosya yolunu verir.
- **Güvenlik payı:** Üretimde hiç yüklemez; test ortamında medya diski sahte değilse (gerçek `public/media`) yazmaz ve
  `null` döner. `syncMedia(rol, null)` bağı temizlediğinden tohum `null`'u ayrıca denetlemeden kullanabilir:
  `$article->syncMedia(MediaRole::Audio, FixtureMedia::audio());`.

### K-C0-07 · Panel bildirimleri
- **Karar:** `notifications` tablosu (`2026_11_23_000150`, Laravel standardı) ve panelde `->databaseNotifications()`
  (zil simgesi). **Yoklama kapalı** (`databaseNotificationsPolling(null)`): açık sekme oturumu canlı tutmasın
  (K-B1-05); bildirimler sayfa açılışında ve gezinmede görünür. Filament'in `DatabaseNotification`'ı kuyrukla
  gönderilir; zamanlayıcının kuyruk işi bunu da boşaltır (K-AD-01).

### K-C0-08 · PDF'ten taslak çekirdeği (`App\Domain\Pdf`)
- **Akış:** `PdfDrafter::fromFile($yol, $yedekAd)` → `PdfTextExtractor` (smalot/pdfparser, zaten bağımlılık; saf PHP)
  → `PdfDraftBuilder` (saf sezgiler) → `PdfDraft` (`title`, `blocks` — `App\Domain\Blocks` biçimi, `body`'ye doğrudan
  yazılır —, `pageCount`, `warnings`, `sections()` (H2'ye göre bölümler, C5), `plainText()`, `blocksOfType()`).
- **Satırlar:** metin `Page::getText()`'ten (kelime aralıkları doğru); konum ve punto `getDataTm()` (yazı tipi bilgisiyle)
  aynı akış sırasında eşlenir; satır sayıları uyuşmazsa yalnızca metin kuralları kullanılır.
- **Sezgiler:** sayfaların en az yarısında tekrarlanan kısa satırlar (rakamlar yok sayılarak) ve yalnızca sayfa
  numarası olan satırlar atılır; aynı görsel satırdaki parçalar ve küçük puntolu üst simge rakam (`[n]`) birleşir;
  başlık = ilk sayfanın başındaki iri punto (yoksa ilk kısa satır, belge bilgisi — "Microsoft Word - …docx" temizlenir
  —, dosya adı, "Adsız taslak"); ara başlık = gövdeden ≥ %12 iri punto (iki boy varsa küçüğü H3), "1." / "IV." /
  "1.2" (H3) numaralı, TAMAMI BÜYÜK HARF, "Giriş/Sonuç/Önsöz/… /Bölüm" ya da (konumsuz) cümle sonundan sonra gelen kısa,
  noktalamasız, büyük harfle devam eden satır; son satır başlık sayılmaz. Paragraf: sert satır sonları birleşir,
  "gön-"+"derildi" (ve yumuşak kısa çizgi) birleşir, büyük harfle devam eden kısa çizgi korunur; sınır = boş satır,
  1,35× satır aralığı, ilk satır girintisi, punto değişimi, sayfa sonunda biten cümle veya noktalamayla biten kısa satır.
  Liste: "• - – *" ile, "1)" ile veya paragraf sınırında "1." ile; konumlu metinde madde işareti kaybolmuş girintili
  kısa satırlar. Dipnot: "[n] metin" veya küçük puntoda "n metin". Arap harfli paragraf `arabic`.
- **Sınırlar (paylaşımlı barındırma 256 MB / 60 sn):** en çok 20 MB (`PdfTextExtractor::DEFAULT_MAX_BYTES`, B2'nin
  `media.pdf_parse_max_bytes` değeriyle aynı; smalot dosyanın tamamını belleğe alır), en çok 300 sayfa ve 35 sn
  ayrıştırma; aşılırsa kalan sayfalar atlanır ve taslakta "yalnızca ilk N sayfa aktarıldı" uyarısı olur. Görsel
  içerik bellekte tutulmaz (`setRetainImageContent(false)`).
- **Hatalar:** `PdfDraftFailed` (Türkçe ileti + `reason`): `encrypted` (şifreli/korumalı), `no-text` (20 harften az —
  taranmış görüntü — veya hiç blok çıkmadı), `too-large`, `unreadable` (bozuk, PDF değil).
- **Testler:** `tests/Unit/Pdf/PdfDrafterTest.php` (örnek PDF'in beklenen blokları birebir; konumlu/konumsuz kurallar,
  sınırlar, hata türleri; `tests/Support/Pdf/TextPdf` küçük metinli/şifreli PDF üretir).

### K-C0-09 · PDF'ten taslak işi ve panel işlemi (TG-APP-09)
- **Sözleşme:** hedef model `App\Models\Contracts\DraftableFromPdf::createDraftFromPdf(PdfDraft, Media $pdf, User,
  array $options): Model` uygular (ana kaydı ve gerekirse alt kayıtları oluşturur; örnek `TestArticle`).
- **İş:** `App\Jobs\CreateDraftFromPdf(ContentType, mediaId, userId, options)` (database kuyruğu, 55 sn, 5 deneme):
  medya işleniyorsa 30 sn sonra yeniden dener; kayıt tek veritabanı işleminde ve isteyen kullanıcı adına
  (created_by, sürüm, denetim) oluşturulur; **durum her zaman Taslak'a zorlanır ve `published_at` boşaltılır**
  (modül yayında döndürse bile); `options['attach_pdf'] === true` ise PDF kayda `pdf` rolüyle bağlanır. Sonuç
  kullanıcıya panel bildirimi: "Taslak hazır: <başlık>" + "Taslağı aç" (kaynağın düzenleme adresi, Filament'ten
  çözülür) ya da "PDF'ten taslak oluşturulamadı" + Türkçe neden; beklenmeyen hata günlüğe yazılır ve bildirilir.
- **İşlem:** `App\Filament\Content\CreateDraftFromPdfAction::make()->contentType(ContentType::Makale)->attachPdf()`
  (liste sayfası üst işlemi; ek seçenek `->draftOptions([...])`): kütüphaneden PDF seçimi veya "+" ile yükleme
  (`MediaPicker`, aynı dosya denetimleri), işi kuyruğa alır ve "Taslak hazırlanıyor" bildirimi gösterir. Yetki:
  policy `create`.

### K-C0-10 · Ortak dosya değişiklikleri
- `app/Providers/AppServiceProvider.php` (morph map), `app/Providers/SecurityServiceProvider.php` (`dinle` sınırı),
  `app/Providers/Filament/AdminPanelProvider.php` (veritabanı bildirimleri), `app/Models/Mediable.php` (takma ad
  çözümü), `app/Models/Concerns/HasRevisions.php` (`revisionChanges()`), `app/Filament/Actions/PreviewAction.php`
  (`ContentType`), `app/Domain/Site/SiteIcon.php` (`Headphones`), `resources/css/site-extra.css` (`@import`
  listesi), `resources/js/site.js` (modül içe aktarmaları), `tests/Support/Models/TestArticle.php`
  (`DraftableFromPdf`), `docs/uygulama-plani.md` §3, `tests/senaryolar/README.md`.

## C1 + C4 – Günlük hikmet, ana sayfa vitrini ve sözler (24-11-2026)

Günün sözü sözler havuzundan geldiği için (TG-APP-06) iki paket birlikte yazıldı. Migration'lar
`2026_11_24_010000…` (C1) ve `2026_11_24_040000…` (C4) bloklarındadır.

### K-C1-01 · Tablolar ve modeller
- **Karar:** `verses` (`App\Models\Verse`, takma ad `ayet`): `text` (meal), `arabic_text`, `surah_name`, `surah_number`,
  `ayah`, `legacy_source` + `ContentColumns`. `hadiths` (`Hadith`, `hadis`): `intro`, `text`, `source` +
  `ContentColumns`. `sayings` (`Saying`, `soz`): `text`, `fingerprint` (normalleştirilmiş metnin SHA-256'sı, indeksli,
  benzersiz değil) + `ContentColumns`; ses `mediables`'ta (`MediaRole::Audio`). Üçü de `HasPublication`,
  `HasRevisions`, `Auditable`, `HasTurkishSlug`, `HasSearchText`, `TracksAuthors`, `SoftDeletes`; policy'leri
  `ContentPolicy`.
- **Takvim:** `daily_wisdom_entries` (`DailyWisdomEntry`): İstanbul günü başına tek satır (`date` benzersiz),
  `verse_id`, `hadith_id`, `saying_id` (hepsi isteğe bağlı, kalıcı silmede `nullOnDelete`), `note`, yazar
  kolonları. **Migration sırası tuzağı:** `saying_id` `sayings`'e yabancı anahtar olduğu için `010020`'de değil,
  Sözler bloğunda `2026_11_24_040010_add_saying_to_daily_wisdom_entries_table` ile eklenir (010xxx, 040xxx'ten önce
  çalışır). Takvim satırı yumuşak silinmez; sürüm geçmişi yoktur (içerik değil, plan), denetim kaydı vardır.
- **Vitrin:** `home_featured_items` (`HomeFeaturedItem`): `content_type` (ContentType değeri), `content_id`,
  `sort_order`; `unique(content_type, content_id)`, yabancı anahtar yok (K-C1-06).

### K-C1-02 · Takvim çözümleyicisi (TG-APP-06)
- **Karar:** `App\Domain\DailyWisdom\CalendarResolver` (saf; veri `WisdomSource` arayüzünden, uygulamada
  `App\Support\DailyWisdom\EloquentWisdomSource`) bir İstanbul gününde gösterileni ve kaynağını (`WisdomOrigin`)
  verir. Yedek sırası:
  - **Âyet / hadis:** o güne atanmış → takvimde o günden önceki en yakın atama ("önceki sürer"; editör her gün girmek
    zorunda değil) → en son yayımlanan kayıt (`published_at`, sonra kimlik) → yok (bölüm çizilmez).
  - **Söz:** o güne atanmış → yayımlanmış sözler havuzundan `DailySayingPicker` (K-C1-03) → yok.
  Atanmış kayıt o anda ziyaretçiye görünmüyorsa (taslak, zamanı gelmemiş, arşiv, çöp kutusu) atama yok sayılır;
  zamanlanmış söz atandığı gün yayın saatinde ana sayfaya gelir. Uygulama girişi `App\Support\DailyWisdom\DailyWisdom`
  (`today()`, `forDate()`, `nextMidnight()`, `rememberMidnight()`); gün `config('app.display_timezone')`'dadır.

### K-C1-03 · Günün sözü seçicisi
- **Karar:** `App\Domain\DailyWisdom\DailySayingPicker::pick($gün, $kimlikler)`. Tohum günün numarasıdır (1970'ten bu
  yana gün). n sözlük havuz n günlük devirlere bölünür; her devirin sırası kimliklerin `"devir:kimlik"` xxh64 özetine
  göre dizilir; gün, devirin (gün mod n). sözüdür. Devir geçişinde önceki devrin son sözü yeni devrin ilk sözüyle
  aynıysa ilk iki söz yer değiştirir; n = 2'de sözler dönüşümlüdür.
- **Sonuçlar:** aynı gün her istekte aynı söz; havuzda ≥ 2 söz varsa ardışık iki gün asla aynı söz değil; bir devirde
  (n gün) her söz tam bir kez; yalnızca kimlikler kullanıldığı için metin düzenlemesi seçimi değiştirmez. Havuza söz
  eklenip çıkınca sıralar yeniden hesaplanır ve o günün sözü de değişebilir (kabul edildi; o gün sabit kalması
  isteniyorsa söz takvime atanır). Eski sitenin `dayIndex()` (yılın günü mod n, dizideki sıra) yerine geçer.

### K-C1-04 · Âyet kaynağı: ayrı alanlar, kayıpsız eski dizgi
- **Karar:** Görünen kaynak `VerseReference::format()`: "Sûre adı, [sûre no/]âyet" → "Bakara Suresi, 110",
  "Zümer Sûresi, 39/9". Sûre adı yazıldığı gibi saklanır ("Suresi"/"Sûresi" farkı korunur); âyet aralık olabilir
  ("190-191"). `VerseReference::parse()` eski dizgiyi alanlara ayırır ve kayıpsızdır: `format(parse($x)) === trim($x)`;
  böyle ayrışmayan dizgi (alışılmadık yazım) bütünüyle `surah_name`'e yazılır, âyet boş kalır ve olduğu gibi
  gösterilir. Ham dizgi ayrıca `legacy_source`'ta durur (panelde "Eski sitedeki kaynak"). Test: eski sitenin
  `data.js` geçmişindeki tüm kaynaklar ve `database/legacy/data.js`.

### K-C1-05 · Tam sayfa önbelleği ve İstanbul gece yarısı (TG-APP-24)
- **Bağlam:** Ana sayfa 7 gün önbellekte durur; içeriği gece yarısı değişir.
- **Karar:** Ana sayfayı çizen `HomeController`, `DailyWisdom::rememberMidnight()` ile sonraki İstanbul gece yarısını
  `PageCache::bumpAt()`'e işler; gece yarısından sonraki ilk istekte sürüm artar (K-AD-04), önbellekteki dünkü sayfa bir
  daha sunulmaz. Sayfa yalnızca önbellek ıskasında çizildiği için kayıt günde bir kez yapılır; bütün site sürümü
  günde bir kez yenilenir (kabul edildi). `DailyWisdomEntry` kaydedilince/silinince hemen `bump()`, ayrıca o günün
  gece yarısı `bumpAt()` ile işlenir (ileri gün planı). Zamanlanmış âyet/hadis/söz `HasPublication`'ın `bumpAt`'iyle
  gelir. Önbellek deposu tümüyle silinirse anlar da silinir ama sayfalar da silindiği için yeniden çizim yeni anı yazar.

### K-C1-06 · Ana sayfa vitrini ve başka modüllerin bölümleri
- **Ayarlar:** `App\Support\DailyWisdom\HomeShowcase`: karşılama özdeyişi ve imzası **site ayarlarıyla ortak**
  anahtarlardır (`site.motto`, `footer.motto_signature`; aynı söz sayfa altında da görünür; Site › Ayarlar yalnızca
  Admin'de, vitrin Editör'e de açık); düğmeler `home.ctas` (en çok 3: yazı, adres, simge, altın/sade), kardeş site
  kutusu `home.partner` (göster, üst yazı, başlık, metin, adres, düğme yazısı; logo Site › Ayarlar'daki
  `brand.partner_logo`). Ayar yoksa eski sitenin metinleri. Adresler formda `SafeLinkUrl`, şablonda yeniden
  `LinkUrl::isSafe()` ile denetlenir; dış adres `target="_blank" rel="noopener"`.
- **Okuma Köşesi (çok biçimli):** `home_featured_items` ContentType takma adı + kimlik (makale, deneme, şiir, eser,
  külliyat serisi, sohbet, sayfa; en çok 6). `App\Support\DailyWisdom\ShowcaseItems` sınıfı türü
  `ContentModels::classFor()` ile çözer (sınıf yoksa tür atlanır), tür başına TEK sorgu, yalnızca `visible()`,
  `media.variants` önceden yüklenir; silinen/görünmeyen/çözülemeyen başvuru sessizce atlanır. Öne çıkarma yoksa eski
  sitedeki gibi en yeni makale, deneme ve şiir.
- **Kart sözleşmesi:** `App\Models\Contracts\ShowcaseContent` (`showcaseTitle()`, `showcaseExcerpt($uzunluk)`,
  `showcaseUrl()`). Uygulamayan model için `ShowcaseCard` başlığı `title/name/label`'dan, metni
  `summary/excerpt/short_description/subtitle/description`'dan (yoksa `searchableText()` özeti), adresi eski düzenden
  (`/makale/{slug}`, `/deneme/{slug}`, `/siir/{slug}`, `/risale/{slug}`, `/sohbet/{slug}`, `/{slug}`, `/kitaplar`)
  üretir.
- **Entegrasyon notu:** Ana sayfadaki "İrfan Meclisleri" (C6 `TalkSeries`, ilk 4, `sort_order`) ve "İrfan Risaleleri"
  (C5 `Book`, ilk 4: kapak `MediaRole::Cover`, `subtitle`, PDF `MediaRole::Pdf`) aynı mekanizmayla gelir; şablonda
  `{{-- ENTEGRASYON: … --}}` ile işaretlidir. Modeller birleşince alan adları uymuyorsa `ShowcaseContent`
  uygulanmalı; eser adresi `/risale/{slug}` değilse `showcaseUrl()` verilmelidir. Testler gerçek modeller olmadan
  `ContentModels::use(ContentType::Makale, TestArticle::class)` ile yazıldı.

### K-C1-07 · Panel: Günlük Hikmet grubu
- **Ekranlar:** Âyetler (`/panel/ayetler`), Hadisler (`/panel/hadisler`), Günün Sözü takvimi (`/panel/gunluk-takvim`),
  Ana Sayfa Vitrini (`/panel/ana-sayfa-vitrini`, `HomeShowcaseSettings` sayfası; erişim `HomeFeaturedItemPolicy`,
  kayıt tek bir denetim kaydı `summary: {settings, featured}` ve `PageCache::bump()` yazar).
- **Takvim:** liste bugünden başlar (tarih aralığı süzgeci), başlıkta "Bugün ana sayfada …" (çözümleyicinin kaynağı);
  "Toplu planla": tür (âyet/hadis/söz), başlangıç, süre (7/14/30/31 gün), seçilen kayıtlar seçim sırasıyla ardışık
  günlere yazılır, kayıtlar bitince durur; "dolu günlerin üzerine yaz" kapalıyken dolu gün atlanır.
  `App\Support\DailyWisdom\WisdomCalendar` (`assign`, `plan`).
- **"… Olarak Ata":** `App\Filament\DailyWisdom\AssignToCalendarAction` âyet/hadis/söz satırında (ve söz düzenleme
  sayfasında): gün (varsayılan bugün) → takvim; kayıt yayında değilse uyarı bildirimi.

### K-C1-08 · Eski alan eşlemesi (günlük hikmet)
| Eski (`window.TD`) | Yeni |
|---|---|
| `ayet.metin` | `verses.text` |
| `ayet.kaynak` | `verses.surah_name` / `surah_number` / `ayah` (VerseReference) + `verses.legacy_source` (ham) |
| `hadis.giris` | `hadiths.intro` (ana sayfada en çok 150 karakter, eski `excerpt(giris, 150)`) |
| `hadis.metin` | `hadiths.text` (satır sonları korunur, `pre-line`) |
| `hadis.kaynak` | `hadiths.source` |
| `site.motto` | `settings: site.motto` (B3 ile ortak) |
| (o günün âyet/hadisi) | `daily_wisdom_entries` o günün satırı |
- Aktarıcı: `App\Support\DailyWisdom\LegacyWisdomImport` (`read()`, `verse()`, `hadith()`, `saying()`, `sayings()`);
  aynı metinli kayıt (çöp kutusu dahil, birebir karşılaştırma — harmanlama şapka farkını görmez) yeniden
  oluşturulmaz. D4 bunu kullanabilir.

### K-C1-09 · Önizleme rotaları
- `GET /onizleme/ayet/{id}`, `/onizleme/hadis/{id}`, `/onizleme/soz/{id}`: literal önekli, `web` +
  `VerifyPreviewSignature`; tür `->defaults('type', …)` ile verilir (ara katman `{type}` parametresini okur; aynı
  `/onizleme/{type}/{id}` adresini birden çok modül kaydederse rotalar birbirini ezerdi). Denetleyiciye rota
  parametreleri sırayla geçer: önce `{id}`, sonra varsayılan `type`. Görünüm ana sayfanın kartı (söz için ayrıca
  sözler sayfasının kartı), `PageMeta(noindex: true)`. Taslak/zamanlanmış/arşiv önizlenir, çöp kutusundaki 404
  (`App\Support\Content\PreviewRecords`).

### K-C1-10 · Âyet/hadis kartı başlığının karşıtlığı (yerine geçen: K-CE-07)
- **Bağlam:** Eski sitenin açık temasında `.eyebrow` rengi `--gold` (#b98d3e) kart zemininde (#fffdf8) 2,98:1;
  axe "color-contrast" (ciddi) ihlali verir. B3'ün ana sayfasında açık zeminli `.eyebrow` yoktu.
- **Karar:** `gunluk-hikmet.css`'te yalnızca `.verse .eyebrow`: `color-mix(in srgb, var(--gold) 65%, var(--ink))`
  (açık tema ~5,1:1; koyu temada metin rengi açık olduğu için altın açılır). Görünüm farkı küçük (biraz koyu altın).
- **Entegrasyon notu:** Açık zemindeki diğer `.eyebrow`'lar (ana sayfadaki `.sec-head` "Sohbetler/Yazılar", Okuma
  Köşesi kartındaki tür etiketi ve diğer modüllerin liste kartları) modüller birleşince aynı ihlali verecek; tek
  yerde (`site-extra.css`) genel bir düzeltme önerilir.

### K-C4-01 · Sözler ve "Sesli Dinle"
- **Karar:** Söz metni kaydedilirken temizlenir (`SayingText::clean`: baş/son ve satır içi fazla boşluk; satır sonları
  korunur); sırası verilmeyen söz listenin sonuna eklenir. Ses dosyası varsa sözler sayfasındaki kartta ve ana
  sayfanın Günün Sözü kartında `<x-site.sesli-dinle>` oynatıcısı çizilir (sözün ayrı bir sayfası olmadığı için
  liste göstergesi yerine oynatıcı); sayaç türü `soz`.

### K-C4-02 · Mükerrer söz denetimi (TG-APP-11)
- **Normalleştirici:** `App\Domain\Sayings\SayingText::normalize()` = `TurkishNormalizer::searchable()` (Türkçe küçük
  harf, â/î/û sadeleşir, harf/rakam dışı her şey — noktalama, tırnak, kesme ’ ' — boşluk, boşluk tekleşir).
- **Benzerlik:** `SimilarityMeter` normalleştirilmiş metinde KARAKTER (Unicode) düzeyinde Levenshtein: oran =
  1 − uzaklık / en uzun. Bayt tabanlı `similar_text/levenshtein` kullanılmaz ("aşk"/"ask" baytla 2, burada 1
  düzenleme). Eşik denetiminde uzunluk farkı ve karakter torbası ile erken eleme, ardından bantlı DP.
- **Kural:** tam eşleşme (normalleştirilmiş metin aynı) veya oran ≥ eşik. Eşik `settings: sozler.benzerlik_esigi`
  (yüzde, varsayılan 90, 50–100; `SozlerSeeder` her ortamda varsayılanı yazar), Sözler ekranında "Benzerlik eşiği"
  yalnızca Admin'de. Havuz: çöp kutusunda olmayan bütün sözler (taslaklar dahil). Uygulama girişi
  `App\Support\Sayings\SayingDuplicates` (istek kapsamlı, `#[Scoped]`; söz kaydedilince havuz yeniden okunur).

### K-C4-03 · Editör uyarıya rağmen bilinçli kaydedebilir
- **Karar:** Metin yazılırken (600 ms gecikmeli) benzer sözler formda uyarı kutusunda listelenir (en çok 5; "Aynısı"
  veya "%95 benzer", kimlik, metin). Uyarı varken "Benzer söz olduğunu biliyorum, yine de kaydet" kutusu çıkar ve
  işaretlenmeden kayıt yapılmaz (Türkçe doğrulama iletisi). Aynı söz bilerek iki kez (ör. farklı ses kaydıyla)
  eklenebilsin diye `fingerprint` benzersiz değildir. Düzenlenen söz kendisiyle karşılaştırılmaz.

### K-C4-04 · Panel: Yazılar › Sözler
- Liste: metin (Türkçe normalleştirilmiş FULLTEXT araması, `scopeSearch`), ses göstergesi, durum; elle sıralama
  (`ContentTable::configure(..., reorderModel: Saying::class)`, `AuditedReordering`), sayfa başına 50.
  Üst işlemler: **Hızlı ekle** (yalnızca metin + "Hemen yayımla", aynı mükerrer uyarısı), **Ayrıntılı ekle** (ses,
  yayın tarihi), **Toplu içe aktar**, **Benzerlik eşiği** (Admin). Satır: **Günün Sözü Olarak Ata**, düzenle, sil,
  geri yükle, kalıcı sil (Admin). Düzenleme: önizleme, Günün Sözü Olarak Ata, sürüm geçmişi.

### K-C4-05 · Toplu içe aktarma
- **Karar:** İki adımlı pencere. 1) Yapıştırılan metin (her satıra bir söz) ve/veya CSV (UTF-8, BOM atılır; ayraç
  virgül/noktalı virgül/sekme ilk satırdan sezilir; tırnaklı alanlar; "metin/söz/soz/text" başlıklı sütun, yoksa ilk
  sütun). Boş ve yalnızca noktalamadan oluşan satırlar, baştaki madde işaretleri ("- ", "• ", "1. ", "1) ") ve sözü
  bütünüyle saran tek tırnak çifti atılır; en çok 500 satır. 2) Önizleme: havuzdakilere ("Aynısı var: #5",
  "%93 benzer: #8") ve aynı aktarımdaki önceki satırlara ("2. satırın tekrarı") benzeyenler işaretli ve SEÇİLMEMİŞ
  gelir, editör isterse seçer; durum "Hemen yayımla" (varsayılan) veya "Taslak". Seçilenler tek işlemde sona eklenir.
  Saf kısım `App\Domain\Sayings\SayingImport`.

### K-C4-06 · Sözler sayfası: anlık arama (TG-APP-22)
- **Karar:** `/sozler` eski `sozler/index.html` işaretlemesiyle (arama kutusu `.search`, "Rastgele", `.soz-grid` >
  `figure.soz`, kopyala/paylaş `.icon-btn`), görünen sözler `sort_order` sırasıyla, ses dosyaları önceden yüklü (sorgu
  sayısı söz sayısından bağımsız; testle). Arama `resources/js/moduller/sozler.js`'te: `normalizeTr()` sunucudaki
  `TurkishNormalizer::searchable()` ile aynı sonucu verir (`toLocaleLowerCase('tr')`, İ/I, â/î/û, harf/rakam dışı
  boşluk); sorgunun bütün kelimeleri metinde geçmeli (eski site: tek dizgi `indexOf`). Yazarken ağ isteği yoktur
  (senaryoda denetlenir); sayfa service worker önbelleğinden açıldığında da çalışır. "Rastgele" aramayı temizler,
  rastgele bir karta kayar ve 2 sn `.soz.is-highlighted` (B3) verir. Kopyala `data-copy-text` + `data-copy-signed`,
  paylaş `data-share-quote` (K-B3-01): "“…” — Aykut Tosun". Sunucu tarafı karşılığı `SignedQuote::make()`.
  Arama kutusuna erişilebilir ad (`aria-label="Sözlerde ara"`) eklendi.

### K-C4-07 · Eski alan eşlemesi (sözler)
| Eski (`window.TD`) | Yeni |
|---|---|
| `sozler[i]` | `sayings.text`, `sort_order = i + 1`, Yayında |
| `gununSozu` | `sayings.text` (havuzda yoksa sona eklenir) + o günün `daily_wisdom_entries.saying_id` |
- Tohum (yalnızca local/testing): 54 söz + günün sözü, ilk söze örnek ses; tablo boş değilse dokunmaz.

### K-C14-01 · Ortak dosya değişiklikleri ve data-test adları
- `routes/site/home.php` (B3 yer tutucusu yerine `HomeController`), `resources/views/site/kabuk/home.blade.php`
  silindi (yerine `site/gunluk-hikmet/home.blade.php`), `tests/Feature/Site/SiteLayoutTest.php` (düğmenin data-test
  adı), `app/Domain/Content/ContentType.php` ve `tests/Unit/Content/ContentTypeTest.php` (Rector, sınıflar artık var
  olduğu için `'App\Models\Verse'` dizgilerini `Verse::class`'a çevirdi; değer aynı — diğer C paketleriyle `use`
  satırlarında basit birleştirme çakışması beklenir), `tests/senaryolar/README.md`, `docs/uygulama-plani.md` §3 (bir satır:
  ana sayfa kart sözleşmesi), bu dosya.
- Ana sayfanın B3'te İngilizce verilmiş adları senaryolar dayandığı için Türkçeye çevrildi (K-BE-02): `hero-motto` →
  `vitrin-ozdeyis`, `hero-talks`/`hero-bio` → `vitrin-dugmesi` (düğmeler artık düzenlenebilir), `partner-link` →
  `kardes-site`. `home-install` değişmedi.
- `phpunit.xml`: `<ini name="memory_limit" value="1G"/>`. Tek süreçte `bin/test` (Unit + Arch + Feature) 256 MB'ı
  aşıyordu (Pest mimari ön ayarı bütün sınıfları yansıtıp ~120 MB tutuyor, her Feature sınıfı birkaç MB bırakıyor;
  yeni modüllerle `PanelKitTest`'te bitiyordu). Yalnızca test süreci; çalışma zamanı sınırı (docker/php/app.ini,
  Hostinger 256 MB) ve `make test`'in ayrı süreçleri değişmez. `DisabledFunctionsTest` bu yüzden `memory_limit`'i
  `get_cfg_var()` ile (app.ini'deki değer) denetler.

## C2 – Makale ve deneme (24-11-2026)

### K-C2-01 · İki tablo, ortak soyut model
- **Karar:** `articles` (`2026_11_24_020000`) ve `essays` (`…020010`) aynı kolonlara sahip **ayrı** tablolardır; modeller
  `App\Models\Article` ve `App\Models\Essay` soyut `App\Models\Writing`'ten türer (trait'ler, alanlar, türetilen alanlar,
  sıralama, PDF'ten taslak tabandadır). Alt sınıf yalnızca `contentType()` (`makale`/`deneme`, morph takma adı) ve
  `defaultOrder()` verir. Policy'ler `ArticlePolicy`, `EssayPolicy` (`ContentPolicy`).
- **Gerekçe:** `/makale/{slug}` ve `/deneme/{slug}` ayrı adres uzaylarıdır; eski verideki slug'lar türler arasında çakışabilir
  ve aynı slug iki türde de bulunabilmelidir (tek tabloda `unique(slug)` buna izin vermezdi). Morph takma adları
  (`makale`, `deneme`) tür sütunu olmadan doğrudan modele karşılık gelir; sayaç, önizleme ve medya bağları değişmez.
- **Kolonlar:** `title`, `subtitle` (isteğe bağlı), `excerpt` (editörün özeti, boş olabilir), `auto_excerpt` (kayıt anında
  metinden), `body` (JSON bloklar), `signed_at` (date, yayın/imza tarihi), `reading_time` (dk) + `ContentColumns`.

### K-C2-02 · Eski alanların karşılıkları (D4 için)
| Eski (`database/legacy/data.js`) | Yeni | Not |
|---|---|---|
| `makaleler[]` / `denemeler[]` | `articles` / `essays` | dizideki sıra → `sort_order` (1'den) |
| `slug` | `slug` | olduğu gibi (TurkishSlugger çıktısıyla aynı biçim); aktarım slug ile eşleştirir |
| `title` | `title` | |
| `tarih` (`YYYY-MM-DD`, yalnızca makalelerde) | `signed_at` | sayfa başlığındaki tarih, tarih sırası, JSON-LD `datePublished` |
| — | `published_at`, `status` | aktarımda `published` + `tarih` 09:00 İstanbul (tarih yoksa sabit bir geçmiş an) |
| `body` | `body` | `LegacyTextConverter::fromBody()`; gerçek veriyle kayıpsızlığı test edilir (`WritingModelTest`) |
| `pdf` (dış adres) | `mediables` (rol `pdf`) | D4 dosyayı indirip `MediaUploader` ile yükler ve `syncMedia(MediaRole::Pdf, …)` |
| tamamı italik ilk paragraf | `body` (paragraf) | BlockRenderer `p.subtitle` çizer; isteğe bağlı olarak `subtitle`'a taşınabilir |

### K-C2-03 · Türetilen alanlar (TG-APP-08)
- **Karar:** Kayıtta: `auto_excerpt` = `ExcerptGenerator::generate(BlockText::prose(body))` (160 karakter; paragraf, liste,
  alıntı, beyit — başlık, Arapça ve imza hariç), `reading_time` = `ReadingTime::minutes(BlockText::plain(body))`. Yalnızca
  gövde değişince yeniden hesaplanır. Ziyaretçiye `summary()` = editörün özeti, yoksa `auto_excerpt`. Liste satırı eski
  sitedeki gibi 90 karakter, sayfa açıklaması 158 karakter (`WritingMeta`). Boş alt başlık/özet `null` yazılır.
- `auto_excerpt` ve `reading_time` sürüm görüntüsüne girmez (`revisionExcluded`): "Şu anki hâlinden farklı" listesinde
  görünmezler, geri almada gövdeden yeniden hesaplanırlar.
- **Bilinçli fark:** Eski özet başlık satırlarını da içeriyordu ("… Dönüşümü Giriş İlâhî…"); yeni özet bölüm başlıklarını atlar.

### K-C2-04 · Liste sırası: tür başına ayar (İG §4.2)
- **Karar:** `App\Domain\Writings\WritingOrder` (`date` | `manual`), ayar anahtarı `writings.<tür>.order`
  (`Writing::listOrder()`/`setListOrder()`; ayar yoksa makale **tarih**, deneme **elle** — eski denemelerin tarihi yoktu).
  - Tarih: `COALESCE(signed_at, DATE(published_at)) DESC, published_at DESC, id DESC`.
  - Elle: `sort_order ASC`, eşitlikte tarih sırası. Sıralanmamış yeni yazılar (`sort_order` 0) en üstte, kendi aralarında tarih
    sırasıyla görünür; editör sürükleyince 1…n yazılır.
- **Panel:** liste sayfasında "Sitede sıralama: tarih/elle" işlemi (Radio, policy `reorder`) ayarı yazar (Setting kaydı tam
  sayfa önbelleğini boşaltır). Tablo her zaman `ContentTable::configure(…, reorderModel:)` ile sürükle-bırak sıralanabilir
  (`AuditedReordering`, K-BD-04) ve varsayılan olarak sitedeki sırayla açılır. Okuma sayfasındaki önceki/sonraki aynı sırayı izler.

### K-C2-05 · Ziyaretçi sayfaları ve adresler
- **Rotalar** (`routes/site/yazilar.php`, `site` grubu): `/yazilar` (`site.yazilar`), `/makaleler`, `/denemeler`,
  `/makale/{slug}`, `/deneme/{slug}` (`site.makale`, `site.deneme`; slug `[a-z0-9]+(-[a-z0-9]+)*`). Tür rotada
  `->defaults('tur', …)` ile verilir; Laravel denetleyiciye parametreleri **konumla** geçirir ve varsayılanlar yol
  parametrelerinden sonra gelir, bu yüzden tür denetleyici metotlarının son parametresidir. Sorgular
  `App\Support\Writings\WritingCatalog`'da (liste iki sorgu: yazılar + medya), görünüm kurulumu `WritingPages`'te, baş
  etiketleri `WritingMeta`'dadır (denetleyiciler sorgu yazmaz; Laravel ön ayarı yalnızca kaynak metot adlarına izin verdiği
  için üç ince denetleyici: `WritingHubController`, `WritingController`, `WritingPreviewController`).
- **404:** taslak, vakti gelmemiş zamanlanmış, arşiv, çöp kutusundaki yazı ve bilinmeyen/biçimsiz adres. Sondaki eğik
  çizgi 301 (`RedirectTrailingSlash`).
- **Görünüm:** eski `rows()`/`reader()`/`P.yazilar` işaretlemesi; baş etiketleri ve JSON-LD eski `tools/build.js` ile aynı
  (liste: `CollectionPage` + `ItemList` + yol; okuma: `Article` + yol, başlık "X – Makale | Aykut Tosun", `og:type`
  article). Adresler ve canonical **eğik çizgisizdir** (plan §4.12; eski sitede `/makale/x/`).
- **Bilinçli farklar:** (1) İçindekiler (TG-APP-12): en az **iki H2** varsa okuma araçlarının altında `nav.r-toc` (eski
  risale okuyucusunun işaretlemesi, `data-goto` kancası, çapalar `TableOfContents` = BlockRenderer kimlikleri). Eski site
  makalelerde içindekiler göstermiyordu. (2) `subtitle` alanı metnin başında `p.subtitle` olarak çizilir. (3) Yayın/imza
  tarihi yoksa başlık bandında tarih yazılmaz (eski denemelerdeki gibi); JSON-LD `datePublished` o zaman yayın gününü alır.
  (4) "Sesli Dinle" oynatıcısı okuma araçlarının altında, liste göstergesi satırın özet satırının altında (K-C0-02).
- **Şiir kartı:** `/yazilar` şiir kartını yalnızca `ContentModels::classFor(ContentType::Siir)` bir sınıf döndürürse
  (C3 birleşince) gösterir; görünümde `{{-- ENTEGRASYON: … --}}` notu vardır.

### K-C2-06 · Önizleme rotaları ve C0 testlerinin türü
- **Karar:** `/onizleme/makale/{id}` ve `/onizleme/deneme/{id}` (`web` + `VerifyPreviewSignature`, `->defaults('type', …)`
  ile; ara katman türü rota parametresinden okur). Çöp kutusundaki yazı da önizlenir; sayfa `noindex`.
- C0'ın `PreviewTest`, `SecurityHeadersTest` ve `PreviewFrameTest` testleri kendi sahte `/onizleme/{type}/{id}` rotalarını
  `makale` türüyle çağırıyordu; gerçek makale rotası önce kayıtlı olduğundan bu istekler artık modül rotasına düşer. Bu
  testler hiçbir modülün sahiplenmediği `test-turu` türünü kullanacak şekilde değiştirildi. `ContentMorphMapTest`'in
  "sınıfı olmayan tür" denemesi `Makale` türünü olmayan bir sınıfa bağlar (Article artık var).

### K-C2-07 · PDF'ten taslak (TG-APP-09)
- **Karar:** `Writing::createDraftFromPdf()` başlığı ve blokları yazar, durumu Taslak yapar; iki liste sayfasında da
  `CreateDraftFromPdfAction::make()->contentType(…)->attachPdf()` (kaynak PDF yazıya `pdf` rolüyle bağlanır, yazı
  yayımlanınca "PDF olarak indir" görünür). Özet ve okuma süresi kayıtta hesaplanır.

### K-C2-08 · Tohum (`Database\Seeders\Modules\YazilarSeeder`)
- **Karar:** Üretimde hiçbir şey yapmaz. Eski sitenin 6 makalesi ve 10 denemesi (`LegacyTextConverter::fromBody`,
  yayında; makalelerde `tarih` → `signed_at`, yayın 09:00 İstanbul; denemelerde dizideki sıra) + "Sabrın Kıymeti" (bütün
  blok türleri, içindekiler, ses ve PDF: `FixtureMedia`), 7 gün sonra 09:00'a zamanlanmış "Tevekkül ve Gayret" ve taslak
  "Kanaat Üzerine". Kayıtlar slug ile tanınır; var olan (çöp kutusundakiler dahil) kayda dokunulmaz.
- **D4 için:** aynı slug'lı kayıt varsa aktarım onu güncellemeli (tohum yalnızca yerel/test ortamında çalışır).

### K-C2-09 · Senaryolar
- `tests/senaryolar/icerik/makale.feature` (`@makale`): zamanlanmış yayın (`cy.saat`), ses yok/var, Arapça blok sağdan
  sola, içindekiler, "PDF olarak indir", panelde oluştur ve yayınla, PDF'ten taslak (senaryo ortamında kuyruk `sync`),
  sitede elle sıralama. Arama senaryo taslağı entegrasyonda arama sayfasıyla eklenir.
- Senaryo tohumu `makale` (`Tests\Senaryo\Seeders\MakaleSeeder`): her tohum veritabanını sıfırladığından yazılar, panel
  hesabı (`PanelUserSeeder` ile aynı) ve kütüphanedeki PDF tek çağrıda kurulur; `simdi` parametresi zamanlanmış yazının
  "ileri tarih" kuralı için tohumu o anda çalıştırır. Örnek dosyalar `FixtureMedia::path()`ten `MediaUploader` ile
  yüklenir (senaryo konteynerinde `public/media` tmpfs'tir; `FixtureMedia::audio()` testing'de gerçek diske yazmaz).
- Sürükle-bırak sıralama Cypress'te kararsız olacağından senaryoda sıralama ayarı değiştirilir; tablo sıralamasının
  kendisi Pest'te (`reorderTable`) denetlenir.

### K-C2-10 · Ortak dosya değişiklikleri
- `app/Filament/Content/CreateDraftFromPdfAction.php`: PDF seçim kutusuna `data-test="pdf-taslak-dosya"` (arama kutulu
  Filament seçiminde düğme JS ile kurulur; görünür metinle aranınca ekran okuyucu özeti bulunuyordu).
- Rector (`StringClassNameToClassConstantRector`), sınıflar artık var olduğu için: `app/Domain/Content/ContentType.php`
  (`Makale`/`Deneme` kolları `Article::class`/`Essay::class`), `tests/Unit/Content/ContentTypeTest.php` ve
  `tests/Feature/Content/ContentMorphMapTest.php` beklentileri. **Entegrasyon:** diğer paketler aynı dosyalarda kendi
  satırlarını değiştireceği için içe aktarma bloğunda ve eşleme kollarında basit çakışmalar beklenir.
- `tests/TestCase.php` (K-C2-11), `tests/Feature/Publishing/PreviewTest.php`, `tests/Feature/Security/SecurityHeadersTest.php`,
  `tests/Feature/Site/PreviewFrameTest.php`, `tests/Feature/Content/ContentMorphMapTest.php` (K-C2-06),
  `tests/senaryolar/README.md` (data-test adları, `makale` tohumu, senaryo listesi). Modül varlık yuvaları
  `resources/css/moduller/yazilar.css` (liste göstergesi) ve `resources/js/moduller/yazilar.js` (boş; davranışlar
  site.js kancalarıyla) kullanıldı.

### K-C2-11 · Test takımının belleği: her testten sonra çöp toplama (yerine geçen: K-CE-02)
- **Bağlam:** `bin/test` tüm takımı tek PHP sürecinde, üretimdeki `memory_limit = 256M` ile koşar (K-A1-01; ayarın
  kendisi `DisabledFunctionsTest`'te denetlenir). Dalga C öncesi takımın tepe belleği ölçümle 253 MB'tı; bu paketin
  testleriyle 271 MB'a çıkıp `PdfDraftTest`'te "Allowed memory size exhausted" ile düşüyordu. Her testin uygulama örneği
  döngüsel başvurularla tutulur ve PHP'nin çöp toplayıcısı kök eşiğine kadar beklediği için bellek birikir.
- **Karar:** `Tests\TestCase::tearDown()` her Feature testinden sonra `gc_collect_cycles()` çağırır; tepe 235 MB (aynı takım).
  Bellek sınırı yükseltilmedi (üretim hedefiyle aynı kalmalı). **Entegrasyon için:** diğer Dalga C paketleri birleşince tepe
  yeniden ölçülmeli (Feature takımının ilk testinde kullanım ~178 MB; Unit ve Arch takımları sınıf yükleyerek bunu
  bırakıyor).

## C3 – Şiir (24-11-2026)

İG §4.3, TG-APP-10. Model `App\Models\Poem` (tür `siir`, K-C0-01), tablo `poems` (`2026_11_24_030000`), saf
ayrıştırıcı ve eski site dönüştürücüsü `app/Domain/Poetry`, panel `Yazılar › Şiirler` (`/panel/siirler`), ziyaretçi
`/siirler`, `/siir/{slug}`, önizleme `/onizleme/siir/{id}`.

### K-C3-01 · Veri modeli ve eski alanların karşılığı
- **Tablo:** `title`, `body` (düz metin; satır sonu mısra, boş satır kıta), `signature` (yazar imzası, 255, çok
  satırlı olabilir), `written_at` (yazılış tarihi, isteğe bağlı) + `ContentColumns` (slug, durum, yayın tarihi, sıra,
  `search_text` + FULLTEXT, yazarlar, soft delete). Ses ve PDF `mediables` üzerinden (`audio`, `pdf` rolleri).
- **Eski alan → yeni alan** (`database/legacy/data.js` `siirler[]`; asıl aktarım D4'te):

  | Eski | Yeni |
  |---|---|
  | `slug` | `poems.slug` (olduğu gibi) |
  | `title` | `poems.title` |
  | `body` (imza dışındaki kıtalar) | `poems.body` (`PoemParser::normalize`; 12 şiirin hepsinde metin aynı kalır) |
  | `body`'nin son kıtası, yalnızca imzaysa ("Aykut TOSUN" + tarih, "(Fakir)", "Aykut TOSUN / 13.09.2026") | `poems.signature` (olduğu gibi; 10 şiirde var) |
  | dizideki sıra | `poems.sort_order` (1'den) |
  | — (şiirlerde `tarih` yoktu) | `poems.written_at` boş; `published_at` için öneri `LegacyPoem::$signatureDate` (imzadaki tarih), yoksa D4 belirler |
  | — (şiirlerde `pdf`/ses yoktu) | `mediables` (`pdf`, `audio`) |
  | `tools/build.js` açıklama/JSON-LD | hesaplanır (`PoemExcerpt`) |

- **D4 için:** `LegacyPoemConverter::fromDataJs(file_get_contents(database_path('legacy/data.js')))` →
  `list<LegacyPoem>` (`slug`, `title`, `body`, `signature`, `sortOrder`, `signatureDate`, `fullText()`); tek gövde için
  `LegacyPoemConverter::convert($body)`. Gerçek 12 şiirle gidiş-dönüş testi: kıta ve mısra sayıları, metnin tamamı ve
  eski `app.js` işaretlemesi birebir (`tests/Unit/Poetry/PoetryTest.php`).

### K-C3-02 · Ayrıştırma kuralları (TG-APP-10)
- `App\Domain\Poetry\PoemParser`: CRLF, CR, U+2028/2029 → LF; her satırın başındaki ve sonundaki yatay boşluk (boşluk,
  sekme, bölünmez boşluk, sıfır genişlikli boşluk, BOM) kırpılır; yalnızca boşluktan oluşan satır boş satırdır; art
  arda bir veya daha çok boş satır tek kıta ayırıcısıdır; baştaki/sondaki boş satırlar atılır. Mısralar hiçbir zaman
  birleştirilmez, bölünmez, yeniden akıtılmaz; satır içi boşluk korunur. Geçersiz UTF-8'de satır kaybolmaz.
- **Girinti korunmaz:** eski şiirlerin hiçbiri satır başı girintisi kullanmıyor ve `.prose.poem p { white-space:
  pre-line }` girintiyi zaten göstermiyordu. Kırpılınca saklanan metin ile görünen aynı olur (editör panelde
  görünmeyen bir girinti bırakmaz).
- Model kayıtta `body` ve `signature`'ı normalleştirir (boş imza `null`); panelde kaydedilen metin normalleşmiş
  hâliyle döner. Alanın üstünde "N kıta, M mısra" ipucu alandan çıkınca ve kaydedince güncellenir
  (`live(onBlur: true)`: yazarken her tuşta Livewire gidiş-dönüşü ve imleç sıçraması olmasın). Yalnızca boşluktan
  oluşan metin "Şiir metnini yazın." ile reddedilir.

### K-C3-03 · Ziyaretçi sayfaları eski siteyle aynı
- **İşaretleme:** `<div class="prose poem">` içinde her kıta bir `<p>`, mısralar `<p>` içinde satır sonuyla
  (`PoemRenderer`); imza eski sitedeki gibi son `<p>`. Tüm metin kaçışlanır (`'` → `&apos;`; eski `&#39;` ile aynı
  metin). Liste `.list > a.row` (numara = sıradaki yer, özet, `<time>`), okuma sayfası `article.reader` + okuma araçları
  + `.pager` (önceki/sonraki yalnızca görünür şiirler arasında, `sort_order, id` sırasıyla).
- **Özet:** eski `excerpt()` kesilen yerdeki noktalamayı korur ("…saltanatını,…"); `ExcerptGenerator` kırptığı için
  şiirde eski algoritma `PoemExcerpt`'tedir. Açıklama: ilk üç mısra " / " ile, 158 karakter; JSON-LD `CreativeWork`
  (`genre: Şiir`, `text`: ilk 500 karakter) + `BreadcrumbList`; liste `CollectionPage` + `ItemList`, açıklamada ilk
  beş başlık (`tools/build.js` ile aynı). Canonical eğik çizgisiz (K-B3-11).
- **Yazılış tarihi** eski `tarih` davranışıyla: başlık bandında "Şiir · Aykut Tosun · 16 Kasım 2026", listede
  `<time>`. Eski şiirlerde tarih yoktu; dönüştürücü bu alanı boş bıraktığı için aktarılan sayfalar eskisiyle aynı
  görünür (tarih imzada kalır).
- **Eklenenler:** "Sesli Dinle" oynatıcısı okuma araçlarından sonra, şiirden önce (yalnızca ses varsa); listede
  gösterge satırın metin sütununda (`.siir-simge`, `resources/css/moduller/siir.css`: `.row .t span` kuralı onu da
  blok/tek satır yapıyordu; altın yalnızca simgede, metin `--muted`: küçük altın metin açık temada 4,5:1 karşıtlığın
  altında kalıyor); "PDF olarak indir" şiirden sonra (yalnızca PDF varsa); şiir yokken "Henüz yayımlanmış şiir
  yok." metni. Gerçek Chrome'da eski sayfalarla yan yana ekran görüntüsü: fark yok (ses göstergesi/oynatıcı hariç).

### K-C3-04 · Sıra
- Sırası verilmeden eklenen şiir listenin sonuna eklenir (çöp kutusundakiler dahil en büyük `sort_order` + 1; eski
  sitede yeni şiir sondaydı). Panelde elle sıralama `ContentTable::configure(…, reorderModel: Poem::class)`
  (`AuditedReordering`, K-BD-04).

### K-C3-05 · Önizleme rotası: literal önek + `type` varsayılanı
- `VerifyPreviewSignature` türü `{type}` rota parametresinden okur; literal önekli `/onizleme/siir/{id}` rotası
  `->defaults('type', ContentType::Siir->value)` ile bu değeri verir. Laravel arch ön ayarı denetleyicide yalnızca
  kaynak metot adlarına izin verdiği için önizleme ayrı, tek işlemli `PoemPreviewController`'dadır. Diğer modüller
  aynı kalıbı kullanabilir. Çöp kutusundaki şiirin önizlemesi 404.

### K-C3-06 · Panel ekranı
- `Yazılar › Şiirler` (sıra 30). Sol sütunda başlık, kalıcı adres, şiir metni (22 satır, eş aralıklı yazı tipi —
  panel CSP'si satır içi stile izin verir, K-B2-08 —, yazım denetimi kapalı), yazar imzası (iki satır), yazılış
  tarihi; sağda yayın alanları ve "Ses ve PDF" (`MediaPicker`). Tablo: başlık + "N kıta, M mısra", ses simgesi, durum,
  yayın tarihi; süzgeçler, çöp kutusu, geri yükle, kalıcı sil (yalnızca Admin) `ContentTable`'dan. Düzenleme
  sayfası: Önizle + Sürüm geçmişi (alan adları "Şiir metni", "Yazar imzası", "Yazılış tarihi") + çöp kutusu işlemleri.
  Yetki `PoemPolicy extends ContentPolicy`.

### K-C3-07 · Tohumlar
- `PoemSeeder` (üretimde hiçbir şey eklemez): eski sitenin 12 şiiri (dönüştürücüyle; sıra, imza, yayında, yayın
  tarihi imzadaki tarih), "Edeb Yâ Hû"ya örnek ses (`FixtureMedia::audio()`), bir taslak ("Seher Vakti"). Slug ile
  anahtarlanır; çöp kutusundakiler dahil var olan şiire dokunulmaz (ikinci çalıştırma kopya üretmez, editörün
  değişikliği korunur). D4 aynı slug'ları kullandığı için geliştirme veritabanında da çakışmaz.
- Senaryo tohumu `siir` (`tests/Senaryo/Seeders/SiirSeeder.php`): senaryo konteynerinde medya diski gerçek
  (tmpfs) olduğu için `FixtureMedia` null döner; ses `MediaUploader::upload(FixtureMedia::path('sessiz.mp3'), …)` ile
  yüklenir.

### K-C3-08 · Tek süreçte tüm test takımı: Pest arch deposu bırakılır (yerine geçen: K-CE-02)
- **Bağlam:** `bin/test` Unit, Arch ve Feature takımlarını tek PHP sürecinde (256 MB) koşar. Pest arch, taradığı
  dosyaların çözümlemesini süreç boyunca tekil `ObjectsRepository`'de tutuyor; Feature testleri ~190 MB ile
  başlıyordu ve yeni modül sınıflarıyla `MediaUploadTest` (finfo 7 MB) sınırı aştı ("Allowed memory size …
  exhausted"). `make test` takımları ayrı süreçte koştuğu için CI etkilenmiyordu.
- **Karar:** `tests/Arch/ArchTest.php` `afterAll` ile depoyu bırakır (`gc_collect_cycles`). Feature başlangıcı ~107 MB;
  tüm takım tek süreçte yeşil. Bellek sınırı (üretimle aynı 256 MB, K-A1-01) değiştirilmedi.

### K-C3-09 · Rector: ContentType'taki sınıf adları dizgi kalır (yerine geçen: K-CE-01)
- `App\Models\Poem` var olunca Rector'ün `StringClassNameToClassConstantRector` kuralı `ContentType::modelClass()` ve
  `ContentTypeTest`'teki `'App\Models\Poem'` dizgisini `Poem::class`'a çeviriyor, Domain'i modele bağlıyor ve testteki
  "eski kayıtlarda sınıf adı" denetimini değiştiriyordu. Her Dalga C modeli aynı satırlara dokunacağı için (birleştirme
  çakışması) kural bu iki dosyada `rector.php`'de kapatıldı. Diğer modüller bu iki dosyayı değiştirmemelidir.

### K-C3-10 · Diğer modüllerin kullanacağı parçalar
- **Yazılar sayfası (C2):** `Poem::visible()->count()` (denetleyicide izinli yerel scope çağrısı) "Şiirler" kartındaki
  sayı; adres `route('site.siirler')` (`/siirler`). `Poem::forListing()` görünür şiirleri panel sırasıyla ve medyasıyla
  verir; `$poem->path()`, `$poem->excerpt()`, `$poem->renderedPoem()` (ana sayfa "Okuma Köşesi", C1).
- **Arama (D3):** `Poem::query()->search($q)` (`searchableText()` = başlık + şiir + imza).
- Ortak dosya değişiklikleri: `rector.php` (K-C3-09), `tests/Arch/ArchTest.php` (K-C3-08),
  `tests/senaryolar/README.md` (data-test adları, `siir` tohumu, senaryo dosyaları).

### K-C3-11 · Açık konu: "Sesli Dinle" oynatıcısının erişilebilirlik bulguları (C0 bileşeni; çözüldü: K-CE-07)
- `cy.erisilebilirlikDenetle()` sesli şiir sayfasında C0'ın `<x-site.sesli-dinle>` bileşeninde iki "serious" ihlal
  buldu: `.sesli-dinle-ust .eyebrow` ("SESLİ DİNLE", açık temada `--gold` #b98d3e / `--card` #fffdf8 ≈ 2,9:1 <
  4,5:1) ve "15 sn" düğmelerinde `label-content-name-mismatch` (görünen metin "15 sn", erişilebilir ad "15 saniye
  geri/ileri"; ses komutuyla kullananlar düğmeyi "15 sn" diye çağıramaz). Bileşen C0'a ait ve sesli içeriği olan her
  modülü etkilediği için bu pakette değiştirilmedi; şiirin erişilebilirlik senaryoları listeyi (ses göstergesiyle) ve
  sessiz şiir sayfasını denetler. Entegrasyonda bileşende düzeltilmeli (ör. başlık metni `--ink`/`--muted`, simge
  altın; düğmelerin `aria-label`'ı "15 sn geri" / "15 sn ileri") ve sesli sayfa da denetime alınmalıdır.

## C5 – Külliyat (24-11-2026)

Seriler, eserler/risaleler ve okuyucu (İG §4.5, §7). Migration bloğu `2026_11_24_050000` (`book_series`) ve
`…050010` (`books`). Modeller `App\Models\BookSeries` (`kulliyat-serisi`) ve `App\Models\Book` (`eser`).

### K-C5-01 · Tablolar, görünürlük ve silme
- **Karar:** `book_series`: `title`, `description` (kısa açıklama), ortak içerik kolonları (`ContentColumns`).
  `books`: `series_id` (yabancı anahtar, `restrictOnDelete`), `series_number` (unsigned smallint),
  `title`, `subtitle`, `body` (JSON içerik blokları), ortak kolonlar; `unique(series_id, series_number)`,
  `index(series_id, sort_order)`. Kapak, tam metin PDF ve ses `mediables`'tadır (`MediaRole::Cover|Pdf|Audio`).
- **Görünürlük:** `Book::visible()` eserin kendisinin ve serisinin görünür olmasını ister (`whereHas('series',
  visible)`; çöp kutusundaki seri sayılmaz); `isVisible()` aynı kuralı uygular. `Book`'taki `#[Scope] visible()`
  `HasPublication::scopeVisible`'ın önüne geçer (Laravel öznitelikli scope'u önce çağırır; trait'inki
  `scopeOwnVisible` adıyla kullanılır). Böylece taslak bir serinin eseri
  `/risale/{slug}` adresinde, `/kitaplar`'da, dinleme sayacında (`ContentModels::find`) ve aramada görünmez.
  Panelde eser formu "Seri yayında değilse eser sitede görünmez." uyarısını verir.
- **Seri silme:** Çöp kutusunda olmayan eseri olan seri çöp kutusuna atılamaz; çöp kutusundakiler dahil eseri olan
  seri kalıcı silinemez. Kural hem `BookSeriesPolicy`'de (düğmeler gizli) hem modelin `deleting` olayındadır
  (Filament toplu silmede kayıt atlanır ve "işlenemedi" bildirilir; yabancı anahtar hatası 500'e dönmez).

### K-C5-02 · Seri sıra numarası ve sıralama
- **Kural (`App\Domain\Kulliyat\SeriesNumbering`, unit testli):** numara 1–65535, seri içinde benzersizdir; çöp
  kutusundaki eserin numarası da dolu sayılır (geri yüklenince çakışmasın). Önerilen numara serideki en büyük
  numaranın bir fazlasıdır; aradaki boşluk doldurulmaz (silinen "3. risale"nin numarası başka esere geçmez).
  Etiketler: `label()` "İrfan Risaleleri – 1" (yol, kart alt yazısı), `shortLabel()` "İrfan Risaleleri 1" (üst etiket,
  kapak metni, sayfa başlığı) — eski sitedeki iki biçim.
- **Uygulama:** Panel formu ilk seriyi ve sıradaki numarayı önerir, seri değişince numarayı yeniden önerir; dolu
  numara Türkçe iletiyle reddedilir ("… Sıradaki boş numara: N."). Numara boş gelirse (PDF'ten taslak, aktarım)
  model `saving` olayında sıradakini verir; veritabanında da benzersiz indeks vardır.
- **Gösterim sırası:** `sort_order` seri içindeki sıradır (kart dizisi, önceki/sonraki); yeni eserde numaraya eşitlenir.
  Eserler tablosu önce serinin sırasına göre sıralanır, böylece sürükle-bırak seri içinde kalır (`ContentTable` +
  `AuditedReordering`, K-BD-04). Seriler tablosu da sıralanabilir (/kitaplar'daki seri sırası).
- **Sürüm geçmişi:** Eski sürüme dönmek eseri başka seriye taşımaz ve numarasını değiştirmez
  (`revisionRestoreExcluded` + `series_id`, `series_number`; numara çakışması olmaz).

### K-C5-03 · Okuyucu (`/risale/{slug}`) ve içindekiler (TG-APP-12)
- **İşaretleme:** eski `P.risale()` ile aynı: `page-head` (yol "Kitaplar / İrfan Risaleleri – 3"), `article.reader >
  .wrap.narrow`, `.r-intro` (kapak `<x-media.picture>`, `.eyebrow` "Tefekkür Denizi İrfan Külliyatı · İrfan
  Risaleleri 3", "Aykut Tosun · N dk okuma", PDF), `nav.r-toc` (`<button data-goto>`), `.reader-tools`,
  `div.prose.risale` (`BlockRenderer` + `RenderOptions::risale()`), `.r-end` ("Bu risaleyi PDF olarak indir"),
  `.pager` ("← Önceki risale" / "Sonraki risale →", seri içindeki görünür eserler). Okuma süresi `ReadingTime`
  (tüm blok metni; İhsan'da eskisi gibi 22 dk). Külliyat adı `BookSeries::COLLECTION_NAME` sabitidir (eski sitede de
  sabitti).
- **İçindekiler:** `TableOfContents::fromBlocks()`, sunucuda; çapalar `BlockRenderer`'ın h2 kimlikleriyle aynıdır
  (Türkçe slug, K-A2-08: eski sitedeki `bolum-1` yerine `giris`). Bölüm başlığı yoksa liste hiç çizilmez. Gövde
  ve içindekiler model üzerinde istek içinde bir kez hesaplanır.
- **Sesli Dinle / PDF:** `<x-site.sesli-dinle>` kapak bloğunun hemen altında (yalnızca ses varsa); PDF düğmeleri
  `<x-site.pdf-indir :bare="true">` (yalnızca PDF varsa; `.r-end` sarmalayıcısı da PDF yoksa çizilmez).
- **Eski görünümle farklar ve düzeltmeler (`resources/css/moduller/kulliyat.css`):** `<picture>` sarmalayıcısı için
  `.book .cover picture`/`.r-intro picture` kuralları; kapak `width/height` öznitelikleri olduğu için `.r-intro img
  {height:auto}`; bileşenin zorunlu `btn sm` sınıfı okuyucudaki iki PDF düğmesinde eski normal boya döndürülür;
  `ul.r-list` risalede alt boşluksuz (eski `p.r-li` aralığı birebir). **Erişilebilirlik:** açık temada `.eyebrow` ve
  `.r-sign`'in altın rengi (#b98d3e) krem zeminde 2,7:1'di (axe "serious"); okuyucuda bu ikisi #87672a (4,7:1) olur,
  koyu tema değişmez. Kapaksız eser kartında bağlantı adı boş kalmasın diye kapak bağlantısında `aria-label`.
- **Adresler:** `/kitaplar`, `/risale/{slug}` (`[a-z0-9-]`); sondaki eğik çizgi 301 (`RedirectTrailingSlash`).
  Görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu, serisi gizli) eser 404.
- **Baş etiketleri ve JSON-LD (eski `tools/build.js`):** başlık "İhsan: Allah'ı Görüyormuşçasına Yaşamak – İrfan
  Risaleleri 3", açıklama "<Ad> risalesi: <ilk paragraflar>" (158 karakter), `og:type=book`, paylaşım görseli kapak;
  `Book` düğümü (`alternativeHeadline`, `bookFormat`, `image`, `wordCount`, `isPartOf` BookSeries, `position`,
  `publisher` Tefekkür Denizi İrfan Okulu, PDF varsa `workExample`) + BreadcrumbList.

### K-C5-04 · `/kitaplar`
- **Karar:** Görünür seriler sırasıyla; görünür eseri olan seri `.sec-head h2` + `.grid.books` kartları (eski
  `books()`: kapak, ad, alt başlık yoksa "İrfan Risaleleri – N", "Oku", yalnızca PDF varsa "PDF"); eseri olmayan seri
  `.card.mt` + "Yakında…" (eski "İlmî ve Tasavvufî Eserler" kartı). Kısa açıklama doluysa başlığın altında
  (`.kulliyat-seri-aciklama`); tohumdaki seriler açıklamasızdır, sayfa eskisiyle birebir aynıdır. Hiç seri yoksa
  "Eserler hazırlanıyor" kartı.
- **Başlık/açıklama:** "Kitaplar: <eserli seriler>"; "Tefekkür Denizi İrfan Külliyatı – İrfan Risaleleri: İnsan,
  Hakiki Tevhid, İhsan, Tevekkül. Sitede okuyun veya PDF olarak indirin." (eski metin, veriden üretilir). Eserli her
  seri bir `BookSeries` düğümü (`hasPart` eserler).
- **Yeniden kullanım:** kart ızgarası `site.kulliyat.partials.books` (ana sayfa vitrini C1 de kullanabilir);
  sorgular `App\Domain\Kulliyat\KulliyatCatalog` (`shelves()`, `visibleBook()`, `neighbours()`), `media.variants` ve
  seri ilişkisi önceden yüklü.

### K-C5-05 · Uzun risaleler bölüm bölüm düzenlenir (panel başarımı)
- **Bağlam:** Eski İhsan risalesi ≈ 600 içerik bloğudur. Tüm gövdeyi tek Filament Builder'da açan düzenleme sayfası
  gerçek Chrome'da **21 MB HTML** üretti ve 10–19 sn'de açıldı (her blok ≈ 18 KB denetim işaretlemesi + araya ekleme
  seçicisi); Livewire her canlı alan güncellemesinde formu yeniden çizdiği için kullanılamazdı.
- **Karar:** Eser **oluşturma** sayfasında gövde Builder'ı vardır (yeni metin kısadır). **Düzenleme** sayfasında gövde
  yerine "Bölümler" listesi (`resources/views/filament/kulliyat/eser-bolumleri.blade.php`) ve "Bölüm ekle" işlemi
  vardır; her bölüm `EditBookSection` sayfasında (`/panel/eserler/{id}/bolumler/{n}`) aynı `ContentBlocks` ile
  düzenlenir: başlık (giriş bölümü başlıksız olabilir) + bloklar. Kayıt gövdenin yalnızca o bölümünü değiştirir
  (`App\Domain\Kulliyat\BookSections::replace`, unit testli); araya "Bölüm başlığı" düzeyinde bir başlık eklenirse
  bölüm ikiye ayrılır. Bölüm sayfasında "Yukarı/Aşağı taşı" (başlıksız giriş yerinden oynamaz), "Bölümü sil"
  (onaylı), bölüm çapasıyla "Önizle", "Esere dön". Bölüm sayfa açıldıktan sonra başka yerden değiştiyse (parmak izi,
  SHA-256) kayıt yazılmaz ve uyarı verilir. Sürüm geçmişi, denetim kaydı ve önbellek yenilemesi modelin `save()`'inden.
- **Ölçüm (yerel Docker, İhsan):** düzenleme sayfası 395 KB / ≈ 1,3 sn; en büyük bölüm sayfası 2,2 MB / ≈ 1,3–2 sn.

### K-C5-06 · PDF'ten bölümlü taslak (TG-APP-09, İG §4.5)
- **Karar:** Eserler listesinde `CreateBookDraftFromPdfAction` (C0'ın `CreateDraftFromPdfAction`'ı + **seri seçimi**,
  varsayılan sıradaki ilk seri; kaynak PDF esere "PDF olarak indir" dosyası olarak bağlanır). `Book::
  createDraftFromPdf()` gövdeyi `PdfDraft::sections()`'tan kurar (`App\Domain\Kulliyat\PdfSections`): her bölüm bir
  H2 ile açılır (içindekiler hemen oluşur), başlıksız giriş başta kalır; PDF'te hiç H2 yoksa H3'ler bölüm başlığına
  yükseltilir. Numara serideki sıradaki boş numaradır, durum her zaman Taslak'tır (iş de zorlar). Seçilen seri
  silinmişse ilk seri; hiç seri yoksa taslak bir "Adsız seri" açılır (taslak yine oluşur).

### K-C5-07 · Arama (TG-DB-06) ve başarım
- **Arama:** `Book::searchableText()` = ad + alt başlık + `BlockText::plain(body)` (başlıklar, alıntı ve kaynağı,
  beyit, liste, imza dahil); `BookSeries` = ad + açıklama. Risale gövdeleri onlarca KB'tır (`search_text`
  MEDIUMTEXT, 16 MB); olağan dışı gövdeye karşı metin 1.000.000 karakterde kesilir (`Book::SEARCH_TEXT_MAX_LENGTH`).
  FULLTEXT testleri `Tests\Support\CommitsForFullText` ile (book_series yabancı anahtar nedeniyle ayrıca boşaltılır).
- **Başarım:** `/kitaplar` ve okuyucu sabit sayıda sorguyla çizilir (test: ≤ 8, kabuk dahil; N+1 yok). İhsan okuyucusu
  önbelleksiz ≈ 65 ms (yerel Docker), tam sayfa önbelleğinden ≈ 50 ms; 64 KB HTML.

### K-C5-08 · Eski veri eşlemesi ve tohum
| Eski alan | Yeni karşılık |
|---|---|
| (sabit) "İrfan Risaleleri" | `book_series.title` (slug `irfan-risaleleri`) |
| (sabit) "Tefekkür Denizi İrfan Külliyatı" | `BookSeries::COLLECTION_NAME` |
| data.js `risaleler[].no` / risaleler.js `no` | `books.series_number` (+ `sort_order`) |
| risaleler.js anahtar / `slug` | `books.slug` (`/risale/{slug}`) |
| `title` | `books.title` |
| risaleler.js `subtitle` | `books.subtitle` |
| risaleler.js `blocks[]` `{t: h\|p\|q\|v, x, s}` | `books.body` (`LegacyTextConverter::fromRisaleBlocks`: h→H2, q→kaynaklı alıntı (`s`→kaynak), v→beyit, "• "→liste, kısa son satır→imza) |
| data.js `img` | kapak medyası (`MediaRole::Cover`) |
| data.js `pdf` | tam metin PDF medyası (`MediaRole::Pdf`) |
| "İlmî ve Tasavvufî Eserler — Yakında…" kartı | eseri olmayan yayında seri |
- **Okuyucu (D4 için):** `App\Domain\Kulliyat\LegacyRisaleler::parse($dataJs, $risalelerJs)` → `LegacyRisale`
  (numara, slug, ad, alt başlık, çevrilmiş bloklar, kapak ve PDF adresleri, eski blok sayısı); gerçek dosyalarla test
  edilir (kelime sayısı, kaynaklar ve bölüm başlıkları birebir). D4 kapak/PDF'yi indirip `MediaUploader` ile yükler.
- **Tohum (`Database\Seeders\Modules\KulliyatSeeder`):** "İrfan Risaleleri" + dört risale (yayında, eski metin) ve
  eseri olmayan "İlmî ve Tasavvufî Eserler"; slug ile aranır (çöp kutusu dahil), var olan kayda ve medyasına
  dokunmaz; ikinci çalıştırmada kopya yok. Kapak yeni örnek `database/seeders/Support/fixtures/risale-kapak.jpg`
  (466×660, bu iş için üretildi; eski kapaklar dikeydir), PDF `FixtureMedia::pdf()`. **Üretimde çalışmaz** (gerçek
  veri ve dosyalar D4 aktarımıyla gelir; aksi hâlde aktarım kopya üretirdi).

### K-C5-09 · Önizleme rotaları (TG-APP-03)
- `GET /onizleme/eser/{id}` ve `/onizleme/kulliyat-serisi/{id}` (`web` + `VerifyPreviewSignature`). Literal önekli
  rotada `{type}` parametresi olmadığından tür rota varsayılanıyla verilir (`->defaults('type', 'eser')`); ara katman
  `route('type')`'ı oradan okur. Önizleme taslak/zamanlanmış/arşivdeki kaydı gösterir (çöp kutusundakini değil); seri
  önizlemesi /kitaplar'ın yalnızca o seriyi gösteren hâlidir. Bölüm sayfasındaki "Önizle" bölüm çapasına gider.

### K-C5-10 · Ortak dosya değişiklikleri
- `tests/senaryolar/README.md` (C5 data-test adları), `database/seeders/Support/fixtures/risale-kapak.jpg` (yeni dosya,
  mevcut dosyalara dokunulmadı), bu bölüm.
- `app/Domain/Content/ContentType.php`, `tests/Unit/Content/ContentTypeTest.php`,
  `tests/Feature/Content/ContentMorphMapTest.php`: yalnızca `kulliyat-serisi` ve `eser` satırları. `BookSeries` ve `Book`
  sınıfları var olunca Rector'un `StringClassNameToClassConstantRector` kuralı bu dizgileri `::class`'a çeviriyor
  (`make lint` aksi hâlde kırmızı). Diğer modüller de kendi satırlarında aynısını yapacağından entegrasyonda bu üç
  dosyada bitişik satır çakışması beklenir; çözüm hepsini `::class` (ve `use`) olarak birleştirmektir. Modül dosyaları: `resources/css/moduller/kulliyat.css` (`kulliyat.js`
  boş kaldı: içindekiler kaydırması, ilerleme çubuğu, yazı boyutu ve paylaşım kabuktadır, K-B3-01).

### K-C5-11 · Entegrasyon notları
- **C1 (ana sayfa):** "İrfan Risaleleri" vitrini için `app(KulliyatCatalog::class)->shelves()` + `@include(
  'site.kulliyat.partials.books', ['books' => $series->visibleBooks])`.
- **D3 (arama, istatistik):** `Book::query()->visible()->search($q)`, `BookSeries::query()->visible()->search($q)`;
  dinleme sayacı türü `eser`.
- **D4 (aktarım):** K-C5-08 tablosu ve `LegacyRisaleler`; tohum üretimde çalışmadığı için çakışma yok.
- **Menü:** `SiteShellSeeder` "Kitaplar" öğesi `/kitaplar` ve `match_paths: ['/risale']` ile zaten doğru.

## C6 – Sohbet serileri ve podcast (24-11-2026)

### K-C6-01 · Tek tablo: `talk_series`; platform bağlantıları kolondur (TG §5 "platform_links" yerine)
- **Karar:** `2026_11_24_060000_create_talk_series_table`: `title`, `summary` (kısa tanıtım, kart cümlesi),
  `description` (JSON dizi: detaylı açıklama paragrafları), `youtube_playlist_id` (yalnızca kimlik),
  `youtube_channel_url`, `spotify_url`, `apple_podcasts_url` + `ContentColumns` (slug, yayın, sıra, `search_text`
  FULLTEXT, yazarlar, soft delete). Model `App\Models\TalkSeries` (`ContentType::Sohbet`, morph takma adı `sohbet`).
- **Gerekçe:** Her seride her platformdan en çok bir bağlantı vardır ve platform kümesi sabittir. Ayrı tablo
  (TG §5'teki `platform_links`) sürüm geçmişinin anlık görüntüsüne (TG-APP-04, modelin ham öznitelikleri) girmezdi;
  eski sürüme dönmek bağlantıları geri getirmezdi. Podcastler sorgusu da tek tablo üzerinde
  `spotify_url IS NOT NULL OR apple_podcasts_url IS NOT NULL` olur. Yeni bir platform gerekirse kolon eklenir
  (`App\Domain\Talks\PlatformLink` enum'una bir durum).
- **Açıklama paragrafları:** JSON dizi olarak saklanır (eski `text[]` ile birebir); panelde tek bir metin alanında
  paragraflar boş satırla ayrılır (`App\Domain\Talks\Paragraphs`). Paragraf içi tek satır sonu korunur, sitede eski
  sitedeki gibi boşluk olarak görünür. Eski verinin dört serisi iki yönde kayıpsız döner (birim testi gerçek data.js ile).

### K-C6-02 · YouTube liste kimliği ayrıştırıcı ve bağlantı doğrulama (TG §9.3)
- **Ayrıştırıcı:** `App\Domain\Talks\YouTubePlaylist::parse()` kimliği ya da listenin herhangi bir adresini kabul
  eder (`/playlist?list=`, `/watch?v=…&list=`, `youtu.be/…?list=`, `/embed/videoseries?list=`, `music.`/`m.`,
  youtube-nocookie, şemasız `youtube.com/…`); yalnızca kimlik saklanır. Alan adı tam eşleşmeyle izin listesindedir
  (`youtube.com.ornek.com`, `kullanici@`, port, `javascript:` reddedilir). Kimlik: herkese açık önekler `PL`, `OL`,
  `UU`, `RD` + 10–62 `[A-Za-z0-9_-]`. Eski sitenin kısa kimlikleri (`PLdf2b279aOWQ`, `PLcmQMVvPYSZw`) geçerlidir;
  kişiye özel listeler (`WL`, `LL`, `FL`) gömülemediği için kabul edilmez.
- **Bağlantılar:** `PlatformLink::isValid()`: yalnızca `https`, platformun alan adı (YouTube kanalı:
  `www.youtube.com`, `youtube.com`, `m.youtube.com`; Spotify: `open.spotify.com`, `podcasters.spotify.com`,
  `creators.spotify.com`; Apple: `podcasts.apple.com`), kullanıcı adı/port/boşluk/tırnak yok, boş olmayan yol,
  en çok 500 karakter. Boş değer `null` olur ("bağlantı yok").
- **İki katman:** Panel formu alanın altında Türkçe hata verir; model `saving` olayında aynı kuralları yeniden uygular
  (`ValidationException`), böylece içe aktarma veya tohum geçersiz değer yazamaz. Gömme adresi her zaman
  `https://www.youtube-nocookie.com/embed/videoseries?list=<kimlik>&autoplay=1&rel=0` (K-B3-07).

### K-C6-03 · Ziyaretçi sayfaları, eski görünüm ve YouTube gizliliği
- **Rotalar** (`routes/site/sohbet.php`, `site` grubu, tam sayfa önbelleği): `/sohbetler` (`site.sohbetler`),
  `/sohbet/{slug}` (`site.sohbet`), `/podcastler` (`site.podcastler`); önizleme `/onizleme/sohbet/{id}`
  (`site.onizleme.sohbet`, `web` + `VerifyPreviewSignature`; literal önekte tür, rotanın `type` varsayılanıyla
  verilir). Görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu) seri 404; sondaki eğik çizgi 301.
- **İşaretleme** eski `P.sohbetler`, `P.sohbet` (`videoBox`, `listenBtns`), `P.podcastler` ile aynıdır; tek fark
  `data-test` öznitelikleri, `type="button"`, satır içi stil yerine `.card-ico.centered` (K-B3-07) ve yer tutucu
  düğmesinde `aria-label` yok: eski "Oynatma listesini başlat" etiketi görünen metni ("<seri> · Oynatma listesini
  izlemek için dokunun") içermiyordu, axe `label-content-name-mismatch` (ciddi) veriyordu; erişilebilir ad artık
  görünen metindir. `site.js` video kancasında `allowFullscreen` kaldırıldı (`allow` zaten `fullscreen` içerir;
  ikisi birlikte Chrome konsoluna uyarı yazıyordu). Kart metni eski
  `excerpt(text, 220)`; sayfa açıklaması 158, JSON-LD (`CreativeWorkSeries`, `sameAs`: liste + Spotify) 300 karakter.
  `/sohbetler` ve `/podcastler`'ın başlık/açıklaması eski build.js'teki sabit metinlerdir.
- **Oynatıcı:** B3'ün `.video[data-pl] .video-ph` kancası kullanılır (yeni JS yok); sayfa yüklenirken hiçbir
  YouTube isteği gitmez, çerçeve yalnızca dokununca youtube-nocookie'den yüklenir. Gerçek Chrome'da doğrulandı
  (istek yakalama: tıklamadan önce YouTube'a 0 istek, sonra yalnızca www.youtube-nocookie.com; CSP ihlali 0).
- **Bilgi kartı:** Listesi olmayan seride eski kart ve altında "YouTube Kanalı" düğmesi: serinin kanal bağlantısı, yoksa
  sitenin etkin YouTube iletişim kanalı (önce Aykut Tosun sütunu; `ContactChannel`). İkisi de yoksa düğme çıkmaz.
- **Podcastler (TG-APP-13):** `TalkSeries::visible()->withPodcast()->ordered()`; ayrı veri girişi yoktur. Eski site
  yalnızca Spotify'ı olan serileri alıp Apple düğmesini koşulsuz çiziyordu; şimdi Spotify **veya** Apple yeterlidir ve
  yalnızca var olan düğmeler çizilir (Spotify altın, Apple düz — eski sınıflar).
- **Boş durum:** Hiç seri yoksa `/sohbetler` ve `/podcastler` kısa bir bilgilendirme gösterir (eski sitede yoktu).

### K-C6-04 · Panel: Sohbetler › Seriler
- `App\Filament\Resources\TalkSeries\TalkSeriesResource` (`ContentResource`, adres `/panel/sohbet-serileri`):
  `PublicationFields`, `ContentTable` (elle sıralama + `AuditedReordering`, durum ve çöp kutusu süzgeçleri, geri yükle,
  yalnızca Admin kalıcı sil), düzenleme sayfasında `PreviewAction` (`ContentType::Sohbet`) ve alan adları Türkçe
  `RevisionHistoryAction`. Policy `TalkSeriesPolicy extends ContentPolicy`. Yeni seri listenin sonuna eklenir.

### K-C6-05 · Tohum ve eski veri eşlemesi
- `Database\Seeders\Modules\TalkSeriesSeeder`: eski dört seri (`database/legacy/data.js`) **her ortamda** yayında
  olarak eklenir (gerçek, yayındaki site içeriğidir; kabuk menüsü zaten onlara bağlanıyor); slug'ı — çöp kutusu dahil —
  var olan seri atlanır, editörün değişikliği ezilmez. Yalnızca `local`'de ek bir örnek seri (`hikmet-halkasi`:
  listesiz, podcast'siz; bilgi kartı yolu). Eşleme `App\Domain\Talks\LegacyTalkSeries` (D4 aynısını kullanabilir):

| Eski (`sohbetler[]`) | Yeni (`talk_series`) |
|---|---|
| `slug` | `slug` (aynen) |
| `title` | `title` |
| `kisa` | `summary` |
| `text[]` | `description` (JSON dizi, paragraf başına bir öğe) |
| `playlist` | `youtube_playlist_id` (ayrıştırılmış kimlik) |
| `youtube` (eski `listenBtns` destekliyordu; veride yok) | `youtube_channel_url` |
| `spotify` | `spotify_url` |
| `apple` | `apple_podcasts_url` |
| dizideki sıra | `sort_order` (1'den) |
| — | `status` = Yayında, `published_at` = tohum anı |

### K-C6-06 · Entegrasyon notları
- **Ana sayfa (C1):** sohbet kartları `TalkSeries::visible()->ordered()->get()`; kart: `$series->path()`, `title`,
  `summary` (eski ana sayfa kartı `kisa`'yı gösterir; `/sohbetler` kartı `excerpt()`'i).
- **Yan menü:** `/sohbetler` ve `/podcastler` öğeleri artık `route` türüne çevrilebilir (`site.sohbetler`,
  `site.podcastler`). Seri öğeleri (`/sohbet/mesnevi` …) parametreli rota olduğu için (`SiteRoutes` yalnızca
  parametresizleri sunar) `url` türünde kalır; seri adresi değişirse menü elle güncellenir.
- **Ortak dosyalar:** `app/Domain/Content/ContentType.php` ve `tests/Unit/Content/ContentTypeTest.php`'de
  `'App\Models\TalkSeries'` dizgisi Rector tarafından `TalkSeries::class`'a çevrildi (sınıf var olunca Rector bunu
  zorunlu kılar); `resources/js/site/video.js` (B3 kancası: `allowFullscreen` satırı kaldırıldı, K-C6-03);
  `tests/senaryolar/README.md` (data-test adları, tohum, senaryo listesi).

## C7 – Sabit sayfalar: biyografi, iletişim, uygulama rehberi (24-11-2026)

### K-C7-01 · Tek `Page` modeli, şablon ve tipli şablon alanları
- **Karar:** `pages` tablosu (`2026_11_24_070000`) ve `App\Models\Page` (ContentType `sayfa`). Ortak kolonlar
  `ContentColumns` + `template` (`App\Domain\Pages\PageTemplate`: `biyografi`, `iletisim`, `uygulama`, `genel`),
  `title`, `nav_label` (yol izi/menü kısa adı; boşsa başlık), `subtitle` (başlık bandının altındaki satır: biyografide
  unvan satırı, diğerlerinde giriş metni), `meta_title`/`meta_description` (boşsa başlık / giriş metninden 158
  karakterlik özet — eski `tools/build.js` `clip()`), `fields` (JSON, şablona özgü alanlar), `body` (JSON içerik
  blokları, yalnızca genel sayfa).
- **Tipli okuma:** `fields`'in karşılığı `App\Domain\Pages` değer nesneleridir: `BiographyFields` (etiketler, giriş
  paragrafı, paragraflar, âyet/alıntı kutusu: metin, kaynak, kapanış; `knows_about`), `ContactFields` (iki sütun
  başlığı), `AppGuideFields` + `AppGuidePlatform` (yükleme kartı, uygulama olarak açıkken notu, `ios`/`android`/
  `desktop` sekmeleri: sekme adı, kart başlığı, adımlar; "Neden ekleyeyim?" notu; paylaş düğmesi). Model:
  `biography()`, `contact()`, `appGuide()`, `templateFields()`. Kayıtta alanlar bu nesnelerden geçirilir (kırpılır, boş
  liste öğeleri ve bilinmeyen anahtarlar atılır); sistem sayfasının `body`'si, genel sayfanın `fields`'i null'dır.
- **Gerekçe:** Dört ayrı tablo yerine tek model: sürüm geçmişi, denetim kaydı, önizleme, arama, çöp kutusu ve panel kiti
  tek yerde; şablon alanları değişse migration gerekmez (JSON), ama hoşgörüsüz değil (değer nesneleri tek doğruluk
  kaynağı, saf PHP ve unit testli).
- **Medya:** portre `MediaRole::Portrait` (biyografi), ses `MediaRole::Audio` (biyografi ve genel sayfa; "Sesli Dinle",
  ses yoksa işaretleme yok — TG-APP-21). İletişim ve uygulama rehberinde ses alanı yoktur.
- **Arama (TG-DB-06):** `searchableText()` başlık, kısa ad, alt başlık, meta alanları, şablon alanlarının düz metni
  (rehber adımlarında biçim işaretleri atılmış) ve gövde bloklarını kapsar.

### K-C7-02 · Genel sayfa adresi: `/sayfa/{slug}` öneki
- **Karar:** Panelden eklenen sayfalar `/sayfa/{slug}` (`site.sayfa`) adresindedir; üst düzey `/{slug}` seçilmedi.
  Gerekçe: `routes/site/*.php` alfabetik yüklenir, üst düzey yakalayıcı diğer modüllerin (ve gelecekteki) adreslerini
  gölgeleyebilir veya onlar tarafından gölgelenebilir; önek ContentType adıyla (`sayfa`) ve önizleme adresiyle
  (`/onizleme/sayfa/{id}`) tutarlıdır. Slug deseni `[a-z0-9]+(-[a-z0-9]+)*` (TurkishSlugger çıktısı).
- Sistem sayfalarının `/sayfa/<slug>` karşılığı 404'tür (tek adres). Bir test, `sayfa/` önekinde yalnızca bu rotanın,
  `aykut-tosun`, `iletisim`, `uygulama` adreslerinde yalnızca birer rotanın bulunduğunu tüm rota listesinde denetler.
- Rota adları (menüde "Site sayfası" olarak seçilebilir): `site.biyografi` (/aykut-tosun), `site.iletisim`
  (/iletisim), `site.uygulama` (/uygulama); sondaki eğik çizgili eski adresler `RedirectTrailingSlash` ile 301.
- Denetleyiciler Laravel arch ön ayarına uyar: `SystemPageController` (invokable, şablon rotanın `template`
  varsayılanından), `PageController@show`, `PagePreviewController`. Sorgular model scope'larındadır
  (`ofTemplate`, `bySlug`, `previewable`, `visible`).

### K-C7-03 · Sistem sayfalarının korunması
- **Karar:** Biyografi, iletişim ve uygulama rehberi şablon başına **tek** kayıttır ve eski adresleri bozulamaz:
  1. **Adres:** `Page::fillSlug()` sistem şablonunda slug'ı her kayıtta eski kısa ada yazar (panelde alan kilitli,
     kod veya Livewire isteğiyle değiştirilse de geri yazılır). Genel sayfa bu kısa adları alamaz (`iletisim-2`).
  2. **Tekillik:** `saving` sırasında aynı şablonda (çöp kutusu dahil) başka kayıt varsa `ValidationException`
     (`template`); veritabanında slug benzersizliği ikinci bir sistem kaydını ayrıca engeller.
  3. **Şablon değişmez:** kayıtlı sayfanın şablonu değiştirilemez (`ValidationException`).
  4. **Silinemez:** `PagePolicy::delete/forceDelete` sistem sayfasında herkes için `false` (düğmeler görünmez, toplu
     silmede satır seçilemez, toplu işlem kayıt başına policy'ye bakar); model `deleting` olayında
     `App\Domain\Pages\SystemPageProtected` fırlatır (son savunma hattı).
  5. **Oluşturma:** panelde şablon alanı yoktur; panelden yalnızca genel sayfa oluşturulur (model varsayılanı
     `genel`). Sistem sayfaları tohumla (ve D4 aktarımıyla) bir kez gelir.
- Durum değiştirilebilir: Editör bir sistem sayfasını taslağa/arşive alırsa adresi 404 döner (yayın kuralı), kayıt ve
  adres korunur.

### K-C7-04 · İletişim sayfası B3'ün kanallarını okur
- **Karar:** İki sütun (`ContactGroup::School`, `ContactGroup::Author`) `ContactChannel::query()->active()->inGroup()
  ->ordered()` ile çizilir; kanallar sayfada tekrarlanmaz. Sayfada yalnızca başlık, giriş metni ve iki sütun başlığı
  düzenlenir. Kanal yönetimi Site › İletişim Kanalları'nda ve yalnızca Admin'dedir (Editör sayfayı düzenler, kanalları
  göremez; testli). Adresi `LinkUrl::isSafe` değilse veya türetilemiyorsa kanal çizilmez.
- **Bilinçli fark:** Eski sitede `tel:` ve `mailto:` bağlantıları da `target="_blank"` idi; yeni sayfada yeni sekme
  yalnızca dış adreslerdedir (`ContactChannel::isExternal()`, sayfa altıyla aynı). Görünüm aynıdır.
- Kanal eklenince/değişince `BumpsPageCache` tam sayfa önbelleğini yeniler; sayfa anında güncellenir (TG-APP-24, testli).

### K-C7-05 · Uygulama rehberi adımları: küçük biçim dili
- **Karar:** Adımlar panelde tekrarlayıcıyla (platform başına) düz metin olarak girilir; `App\Domain\Pages\StepMarkup`
  önce her şeyi kaçışlar, sonra yalnızca `**kalın**` → `<b>`, `[[Tuş]]` → `<span class="kbd">`, `[[{simge}Tuş]]` →
  simgeli tuş (`{…}` bir `SiteIcon` değeri: `ios-share`, `plus-square`, `dots`, `download`, `share` …) üretir. Eski
  sayfanın adımları bu biçimle birebir aynı işaretlemeyi verir (unit testli). HTML girilemez (TG-SEC-08).
- Sekmeler/paneller, yükleme düğmesi, uygulama olarak açık notu ve paylaş B3'ün kancalarıdır (`data-os-tab`/
  `data-os-pane`, `data-install-native`, `data-install-button`, `data-standalone-note`, `data-share-site`); QR kodu
  sunucuda `site.partials.qr-code` ile çizilir. Sekme anahtarları sabittir.
- **QR düzeltmesi:** site.css'teki genel `svg { stroke: currentColor; stroke-width: 1.8 }` kuralı sunucuda çizilen QR
  modüllerini kalın çizgiyle örtüyordu (açık temada siyah blok, koyu temada açık renk; okunmuyordu). `sayfalar.css`:
  `.qr svg path { stroke: none; }` (gerçek Chrome'da eski sayfayla aynı görünüm).

### K-C7-06 · Biyografi görünümü ve kişi düğümü
- **Karar:** Eski işaretleme aynen: `.bio-top` (portre `<x-media.picture>`, LCP olduğu için `priority`), `.prose.bio-lead`,
  `.tags/.tag`, `.prose.mt` paragraflar, `.verse.mt` âyet kutusu + `.src`, `.mt.prose` kapanış, `.listen` düğmeleri
  ("Sohbetler" → `/sohbetler`; YouTube ve Instagram, Aykut Tosun sütunundaki ilk etkin YouTube/Instagram kanalından —
  veri tekrarı yok). Ses varsa "Sesli Dinle" etiketlerin altında. Portre yüklenmemişse `.bio-top-solo` ile giriş
  paragrafı tam genişlik (`sayfalar.css`).
- **JSON-LD:** `ProfilePage` + `Person` (eski `tools/build.js` PERSON): `jobTitle` unvan satırından (" · " → ", "),
  `description` giriş paragrafı, `knowsAbout` panel alanı, `image` portre, `sameAs` Aykut Tosun sütunundaki web
  profilleri + tefekkurdenizi.com, `affiliation` Tefekkür Denizi İrfan Okulu; iletişimde `ContactPage`; hepsinde yol
  izi. `App\Support\Pages\PageRenderer::person()` tam kişi düğümünü başka modüllere (ör. C1 ana sayfa) verir.

### K-C7-07 · Önizleme rotası
- **Karar:** `GET /onizleme/sayfa/{id}` (`site.sayfa.onizleme`, `web` + `VerifyPreviewSignature`) literal öneklidir;
  `VerifyPreviewSignature` türü `type` parametresinden okuduğu için rota `->defaults('type', 'sayfa')` taşır. Ortak
  `/onizleme/{type}/{id}` deseni kullanılmadı: aynı URI'yi kaydeden modüller birbirinin rotasını ezer. Her şablon,
  durumdan bağımsız (taslak, zamanlanmış, arşiv, çöp kutusu) önizlenir; `PageMeta(noindex: true)`.

### K-C7-08 · Eski alan → yeni alan
| Eski (legacy) | Yeni |
|---|---|
| data.js `bio[0]` | biyografi `fields.lead` (öne çıkan giriş, `.prose.bio-lead`; meta açıklamasının kaynağı) |
| data.js `bio[1…]` | biyografi `fields.paragraphs[]` |
| data.js `bioAyet.metin` / `.kaynak` / `.son` | biyografi `fields.quote_text` / `quote_source` / `quote_closing` |
| data.js `site.portrait` (Wix adresi) | biyografi `mediables` rol `portrait` (D4 dosyayı indirip `MediaUploader` ile yükler; tohum indirmez, katı CSP dış görsele izin vermez) |
| app.js biyografi etiketleri (Ney, Müzik Terapi, Tasavvuf, Mesnevî, Eğitim) | biyografi `fields.tags[]` |
| app.js/aykut-tosun başlık bandı "Eğitimci · Neyzen · …" | biyografi `subtitle` |
| build.js biyografi başlığı "Aykut Tosun Kimdir? Biyografi" | biyografi `meta_title` |
| build.js PERSON `knowsAbout`, `jobTitle`, `sameAs`, `affiliation` | `fields.knows_about[]`; `subtitle`; Aykut Tosun sütunu kanalları; sabit (PageRenderer) |
| app.js biyografi düğmeleri (Sohbetler, YouTube, Instagram) | sabit "Sohbetler" + Aykut Tosun sütunundaki YouTube/Instagram kanalı |
| data.js `iletisim.*` | B3 `contact_channels` (SiteShellSeeder; bu paket tekrar etmez) |
| iletisim/ başlık, giriş metni, sütun başlıkları | iletişim `title`, `subtitle`, `fields.school_heading`, `fields.author_heading` |
| build.js iletişim açıklaması | iletişim `meta_description` |
| uygulama/ başlık, giriş, "Mobil Uygulama" yol izi | uygulama `title`, `subtitle`, `nav_label` |
| uygulama/ "Tek dokunuşla yükle" kartı, "✓ Harika!" notu | `fields.install_title`, `install_text`, `install_button`, `standalone_note` |
| uygulama/ iPhone/iPad, Android, Bilgisayar sekme + adımları | `fields.platforms.{ios,android,desktop}.tab/heading/steps[]` (StepMarkup) |
| uygulama/ "Neden ekleyeyim?" ve "Bu bağlantıyı paylaş" | `fields.why_title`, `why_text`, `share_label` |
| build.js uygulama açıklaması | uygulama `meta_description` |
- Eşleme kodu `App\Domain\Pages\LegacyPages` (saf PHP; gerçek `database/legacy/data.js` ile unit testli); D4 aynı
  sınıfı kullanabilir.

### K-C7-09 · Tohumlar
- `Database\Seeders\Modules\PageSeeder` her ortamda üç sistem sayfasını eski sitenin metniyle **yayında** kurar
  (gerçek içerik, sahte veri değil; testte gerçek telefon yok — kanallar B3'ün). Şablonun kaydı (çöp kutusu dahil)
  varsa dokunmaz: ikinci çalıştırma kopya üretmez, editörün değişikliğini ezmez (testli). Yalnızca `local`: örnek
  portre (`FixtureMedia::image`, "Örnek portre (yerel)") ve örnek genel sayfa "Sıkça Sorulan Sorular".
- Senaryo tohumu `sabit-sayfalar` (`tests/Senaryo/Seeders/SabitSayfalarSeeder`): sistem sayfaları, sahte kanallar
  (+90 555 000 00 01, ornek.test), isteğe bağlı panel kullanıcısı ve sonradan eklenmiş kanal.
- `Database\Factories\PageFactory`: `published()`, `system(PageTemplate)`.

### K-C7-10 · Ortak dosyalar ve entegrasyon notları
- **Dokunulan ortak dosyalar:** `tests/senaryolar/README.md` (data-test tablosu, tohumlar, başlangıç senaryoları),
  `tests/Browser/csp-probe.mjs` (sayfa ekranları ve ziyaretçi sayfaları), `tests/TestCase.php` (aşağıda),
  `app/Domain/Content/ContentType.php` ve `tests/Unit/Content/ContentTypeTest.php` (`Page` sınıfı artık var olduğu için
  Rector `'App\Models\Page'` dizgisini `Page::class`'a çevirir; diğer modüller kendi satırlarında aynısını yapacaktır),
  `docs/kararlar.md` (bu bölüm).
- **Test belleği (`tests/TestCase.php`):** `bin/test` tüm takımı tek PHP sürecinde, üretimdeki `memory_limit = 256M`
  ile koşar (DisabledFunctionsTest bunu denetler). Bu paketin testleri eklenince takım C0'ın `PdfDraftTest`'inde
  bellek sınırına çarptı. Ölçüm (Content testlerinden hemen önce): temel dal 187,6 MB, bu dal 242,5 MB kullanım; tek bir
  `gc_collect_cycles()` 87 bin döngüyü (47 MB) topluyor, canlı bellek 195 MB, takım sonunda 214 MB. Yani fark sızıntı
  değil, her testin bırakıp PHP'nin otomatik toplama eşiğine kadar biriken eski uygulama örnekleriydi (Arch testleri
  tek başına ~100 MB canlı ayrıştırma verisi tutar ve önce koşar). **Karar:** `TestCase::tearDown()` kullanım 128 MB'ı
  aşınca `gc_collect_cycles()` çağırır; sınır yükseltilmedi (testler üretim sınırıyla koşmaya devam eder). Dalga C'nin
  diğer modülleri de aynı sınıra yaklaşacağından entegrasyonda bu satır korunmalıdır.
- **Menüler (B3 `SiteShellSeeder`, entegrasyonda):** üst menü ve yan menüdeki "Aykut Tosun" (`/aykut-tosun`) →
  `route` `site.biyografi`; "İletişim" (`/iletisim`, üst menü, yan menü, sayfa altı) → `route` `site.iletisim`;
  sayfa altı "Mobil Uygulama" (`/uygulama`) → `route` `site.uygulama`. Var olan veritabanlarında menü öğeleri elle
  veya tek seferlik bir güncellemeyle çevrilmelidir (tohum dolu menüye dokunmaz). Kabuktaki sabit `/uygulama`
  bağlantıları (üst bar, yan menü, davet çubuğu, ana sayfa) adres olarak kalabilir; adres değişmez.
- **Denetim kaydı:** `AuditLogPresenter::MODEL_LABELS`'a `Page::class => 'Sayfa'` eklenmesi önerilir (şimdilik "Page #3").
- **Ana sayfa (C1):** eski ana sayfanın JSON-LD'sindeki tam `Person` düğümü için `PageRenderer::person()`.

## C-E – Dalga C entegrasyonu (24-11-2026)

### K-CE-01 · Birleştirme ve çakışma çözümleri
- **Sıra:** C1+C4 → C2 → C3 → C5 → C6 → C7, her biri `--no-ff`; her birleştirmeden sonra `bin/test` ve `make lint`
  yeşil. Bağımlılık dosyaları (composer/package kilitleri, `docker/`) hiçbir dalda değişmedi.
- **`docs/kararlar.md`, `tests/senaryolar/README.md`:** iki tarafın bölümleri/satırları paket sırasıyla birleştirildi
  (kimlik çakışması yok); README'deki "Mevcut tohumlar" satırı tek paragrafta birleşti. `icindekiler` adı C2 (yazı) ve
  C5 (risale) satırlarında aynı anlamla (içindekiler kutusu) geçer; ikisi de `nav.r-toc`'tur.
- **`ContentType` gösterimi:** her yerde `::class` (C1/C2/C5/C6/C7'nin Rector çıktısı). C3'ün `rector.php` istisnası
  (K-C3-09) kaldırıldı. Gerekçe: bütün model sınıfları artık var; `::class` adlandırma değişikliğini PHPStan/IDE'nin
  yakalamasını sağlar, Rector'ün varsayılan kuralına istisna gerekmez. `Foo::class` derleme anında dizgidir: Domain
  sınıfı modeli yüklemez, veritabanına dokunmaz (DB'siz unit testler değişmedi). `ContentTypeTest`'teki "eski kayıtta
  baştaki ters bölü" denemesi `'\\'.Article::class` olarak korundu. Çakışmalar her birleştirmede "bizim" sürüm alınıp
  `bin/tool rector` + `pint` ile yeni sınıflar eklenerek çözüldü.
- **`tests/TestCase.php`:** C2 ve C7'nin iki ayrı `tearDown()`'u otomatik birleşmede yan yana geldi (ölümcül hata);
  birleştirmede tek yönteme indirildi, ardından K-CE-02 ile tümüyle kaldırıldı.
- **Birleştirme sonrası düzeltmeler:** C2'den sonra vitrin türleri testi gerçek `deneme` türünü bekler; C3'ten sonra
  /yazilar şiir kartı (K-CE-03'teki gibi) bağlandı.

### K-CE-02 · Test süreçlerinin belleği: tek çözüm, üretim sınırı korunur
- **Bağlam:** Dört paket dört ayrı çözüm getirmişti: `phpunit.xml`'de `memory_limit=1G` + `DisabledFunctionsTest`'in
  `get_cfg_var()` okuması (C1), her testten sonra `gc_collect_cycles()` (C2), 128 MB üstünde çöp toplama (C7), Pest arch
  deposunun `Closure::bind` ile bırakılması (C3). Birleşik takımda ölçüm (256M, `bin/test` tek süreç): her testten sonra
  çöp toplasa bile Feature takımına **~243 MB gerçek yığınla** girip `PdfDraftTest`'te bitiyordu. Neden döngüsel çöp
  değil: Arch takımı (Pest arch'ın bütün kaynak ağacı çözümlemesi) tek başına 200 MB gerçek bellek ister; PHP bu
  bölütleri geri vermez ve sonraki büyük ayırmalar (2 MB+) yeni bölüt ister. Feature takımı tek başına, elle çöp
  toplamadan 167 MB (kapsamla 207 MB).
- **Karar:** `bin/test` argümansız çağrılınca CI ve `make test` gibi **iki ayrı süreç** koşar (`--testsuite=Unit,Arch`,
  sonra `--testsuite=Feature`); argümanlı çağrılar (`--filter`, yol) tek süreçtir. Her süreç üretimdeki 256M ile
  çalışır. `phpunit.xml` 1G, `TestCase::tearDown()` çöp toplama ve `ArchTest`'in depo bırakma kodu kaldırıldı;
  `DisabledFunctionsTest` yeniden çalışan sürecin gerçek `ini_get('memory_limit')` değerini denetler (testler üretim
  sınırıyla koşar, sınır gerçekten sınanır).
- **Ölçüm (birleşik dal, 256M):** `bin/test` Unit+Arch 215 MB / Feature 167 MB; `make test-unit` (pcov) 229 MB,
  `make test-component` (pcov) 207 MB tepe gerçek bellek. Pay: Unit+Arch ~27 MB. Arch çözümlemesi kaynak ağacıyla
  büyüdüğünden Dalga D'de bu pay izlenmeli; aşılırsa Arch kendi sürecine (ve gerekirse araç ayarlarıyla, PHPStan gibi)
  ayrılır — çalışma zamanı kodu değil statik denetimdir.

### K-CE-03 · Ana sayfa ve /yazilar modüllere bağlandı
- **Kart sözleşmesi:** `ShowcaseContent`'i Dalga C'nin bütün içerik modelleri uygular: `Writing` (özet `summary()`,
  `/makale|deneme/{slug}`), `Poem` (eski `excerpt()` algoritması `PoemExcerpt`, `/siir/{slug}`), `Book` (alt başlık,
  yoksa metin; `/risale/{slug}`), `BookSeries` (açıklama, `/kitaplar`), `TalkSeries` (eski ana sayfa kartı gibi kısa
  tanıtım `summary`, yoksa açıklamanın başı; `/sohbet/{slug}`), `Page` (`meta_description`/`subtitle`, `path()`).
  Gerekçe: `ShowcaseCard`'ın yedek alan okuması (`summary`, `excerpt` …) gerçek modellerde aynı adlı yöntemlere
  (`Writing::summary()`, `Poem::excerpt()`) çarpıp Eloquent'in "ilişki döndürmeli" hatasını veriyordu. Sözleşmeyi
  uygulayan modelin özeti yeniden kırpılmaz (şiirin eski "…" kırpımı korunur). Yedek kurallar yalnızca test modelleri
  içindir; `sayfa` yedek adresi `/sayfa/{slug}` oldu.
- **İrfan Meclisleri:** görünür seriler `sort_order` sırasıyla ilk 4 (eski site: 4). **İrfan Risaleleri:**
  `KulliyatCatalog::featuredBooks(4)` (rafların sırasıyla görünür eserler; seri ve medya yüklü) ve /kitaplar'ın kart
  ızgarası `site.kulliyat.partials.books` (eski ana sayfayla aynı işaretleme). **Okuma Köşesi:** öne çıkarılan kayıtlar
  (yedi tür) panel sırasıyla; öne çıkarma yoksa eski sitedeki gibi en yeni makale, deneme ve şiir. Silinen, taslak,
  zamanı gelmemiş, serisi gizli kayıt atlanır. Görünürlük modelin kendi `visible` kapsamıyla (`hasNamedScope`: eserin
  öznitelikli `#[Scope]`'u dahil).
- **Sorgu sayısı:** tür başına tek kayıt sorgusu + tek medya sorgusu; öne çıkarılan, sohbet ve risale sayısı artınca
  ana sayfanın sorgu sayısı değişmez (test; 30'un altında).
- **JSON-LD:** ana sayfa eski sitedeki tam `Person` düğümünü `PageRenderer::person()` ile verir (biyografi sayfasından).
- **Panel vitrini:** seçici yedi türün gerçek kayıtlarını (taslaklar dahil, çöp kutusu hariç) Türkçe aramayla önerir.
- **/yazilar şiir kartı:** her zaman görünür; sayı `Poem::query()->visible()->count()`, adres
  `route('site.siirler', absolute: false)` (eski `/siirler`).

### K-CE-04 · Menüler: modül öğeleri adlandırılmış rotaya çevrilir (migration yok)
- **Karar:** `SiteShellSeeder::ROUTE_ITEMS` eski adres → rota adı eşlemesidir (`/aykut-tosun`→`site.biyografi`,
  `/sohbetler`, `/podcastler`, `/kitaplar`, `/yazilar`, `/makaleler`, `/denemeler`, `/siirler`, `/sozler`,
  `/iletisim`, `/uygulama`). `SiteShellSeeder::convertModuleUrls()` tohumun her çalışmasında yalnızca adresi bu
  yollardan biriyle birebir aynı (sondaki eğik çizgi hariç) `url` öğelerini `route` yapar; etiket, sıra, etkinlik,
  simge ve `match_paths` korunur, öğe eklenmez/silinmez, rota yoksa dokunulmaz, ikinci çalıştırmada çevrilecek öğe
  kalmaz. Bağlantı adresi değişmez (rota aynı yolu üretir), bu yüzden editörün eklediği aynı adresli öğe de güvenle
  çevrilir; sorgulu (`/sozler?q=…`), dış veya başka adresli öğelere dokunulmaz. Yeni veritabanında menüler önce eski
  `url` biçimiyle kurulur ve aynı çalıştırmada çevrilir (eski sitenin menü tanımı tek yerde kalır).
- **Seri öğeleri** (`/sohbet/mesnevi` …) `url` kalır: rota parametrelidir ve menü seçicisi (`SiteRoutes`) yalnızca
  parametresiz rotaları sunar; seriler editörün menüsüdür, TalkSeries'ten otomatik üretim editörün düzenini ezerdi.
  Seri adresi değişirse menü elle güncellenir. Yan menünün seri bağlantılarının tohumdaki görünür serilere gittiği
  testlidir. `/etkinlikler` Dalga D'ye kadar `url` kalır.

### K-CE-05 · Site geneli arama (TG-APP-22, İG §7)
- **Karar:** Plan aramayı D3'e koyar; Dalga C TG-APP-22'nin ve TG §9.2'nin arama senaryosunun sahibi olduğu için temel
  arama burada yazıldı. `App\Support\Search\SiteSearch::search($q)`: on içerik türünde (makale, deneme, şiir, eser,
  külliyat serisi, sohbet, sayfa, söz, âyet, hadis) `visible()` + `HasSearchText::scopeSearch()` (FULLTEXT; sorguya da
  `TurkishNormalizer`), tür başına en çok 10 sonuç (en yeni önce, fazlası için not), tür başına tek sorgu ve yalnızca
  gereken kolonlar (risale gövdesi ve `search_text` okunmaz). Sorgu en çok 100 karakter; normalleşince boş kalan sorgu
  aranmaz. Âyet/hadisin sayfası olmadığından sonuçta kaynak ve metin bağlantısız gösterilir; söz `/sozler`'e gider.
- **Sayfa:** `GET /arama?q=…` (`site.arama`, `routes/site/arama.php`, `site` grubu + `throttle:arama` 30/dk/IP),
  `PageMeta(noindex: true)`, canonical `/arama`. Sorgu dizeli istek tam sayfa önbelleğine girmez (CachePublicPage);
  sorgusuz `/arama` yalnızca formdur. Görünüm eski sitenin parçalarıyla: başlık bandı, sözler sayfasının arama kutusu
  (`.search-row`), yazı listelerinin satırları (`.list > .row`); ek kurallar `resources/css/moduller/arama.css`.
  D3 bu temeli (istatistik, ağırlıklandırma) genişletebilir.
- **Giriş noktası:** Eski sitede genel arama yoktu. Yeni veritabanlarında sayfa altı menüsüne "Sitede Ara"
  (`route` `site.arama`) eklenir; var olan veritabanlarına tohum öğe EKLEMEZ (editörün sildiği öğe geri gelmesin),
  Admin isterse Site › Menüler'den ekler. Üst bara arama düğmesi konmadı (eski düzeni değiştirmemek için).
- **Testler:** her türde "İRFÂN" = "irfan" = "irfân" aynı sonuçlar; görünmeyenler yok; sınır ve sorgu sayısı; önbellek,
  noindex, dizi sorgu; hız sınırı. Senaryo: `icerik/makale.feature` "Arama şapkalı harf ve büyük-küçük harf farkını
  gözetmez" (TG §9.2, irfan / İRFÂN / irfân). Türkçe kural gereği "IRFAN" (noktasız I → ı) "ırfan" olarak aranır.

### K-CE-06 · Podcastler ve yan menü
- `/podcastler` yalnızca görünür ve Spotify **veya** Apple bağlantısı olan serileri listeler (C6 sorgusu); yan menünün
  "Sohbetler" grubundaki seri bağlantıları tohumdaki görünür serilerle aynı sıradadır ve her biri açılır; bir seri
  yayından kalkınca /podcastler'dan hemen düşer (önbellek yenilenir). Test: `tests/Feature/Integration/TalkNavigationTest`.

### K-CE-07 · Ortak düzeltmeler: erişilebilirlik, QR, denetim kaydı, CSP denetimi
- **"Sesli Dinle":** "15 sn" düğmelerinin erişilebilir adı "15 sn geri" / "15 sn ileri" (görünen metni içerir; axe
  `label-content-name-mismatch`, K-C3-11). K-C0-02'deki "15 saniye geri/ileri" adları bununla değişti.
- **Altın yazı karşıtlığı (tek kural):** `site-extra.css` "5. Altın yazı": `--gold-text` açık temada
  `color-mix(in srgb, var(--gold) 65%, var(--ink))` (~5:1), koyu temada (`data-theme=dark` ve sistem tercihi) eski
  `--gold`. `.eyebrow`, `.row .num`, `.tag`, `.r-sign`, `.drawer-group` bunu kullanır; koyu zeminli kutular (karşılama,
  Günün Sözü, kardeş site) eski altında kalır. C1'in `.verse .eyebrow` ve C5'in `.reader` kuralları kaldırıldı.
  Görünüm farkı: açık temada küçük altın yazılar biraz koyu altın. Sesli şiir sayfası erişilebilirlik senaryosuna
  eklendi (`siir/okuma.feature`).
- **QR:** `.qr svg path { stroke: none }` C7'nin modül dosyasından ortak QR kurallarının yanına (`site-extra.css`) taşındı.
- **Denetim kaydı:** `AuditLogPresenter` içerik modellerini `ContentType` adıyla ("Makale #3", "Sayfa #1"), ayrıca
  Medya, Menü, Menü öğesi, İletişim kanalı, Günlük hikmet takvimi ve Ana sayfa vitrini adlarıyla gösterir.
- **`tests/Browser/csp-probe.mjs`:** bütün Dalga C ziyaretçi sayfaları (listeler, ilk kaydın sayfası, /arama, site
  haritası) ve panel ekranları (liste, oluşturma, ilk kaydın düzenleme sayfası, eser bölüm sayfası, vitrin; sürüm
  geçmişi, önizleme, PDF'ten taslak, toplu içe aktarma, hızlı ekle, toplu planla pencereleri) Admin ve Editör ile.
  Zaman aşımı `PROBE_TIMEOUT` (varsayılan 90 sn), bekleme `PROBE_SETTLE` ile ayarlanır.

### K-CE-08 · /sitemap.xml ve /robots.txt
- **Karar:** Eski sitenin statik `sitemap.xml`/`robots.txt`'si yerine rotalar (`routes/site/sitemap.php`, `site`
  grubu; `public/robots.txt` kaldırıldı, Apache'de statik dosya rotayı gölgelerdi). Site haritası eski dosyanın
  sırasıyla: `/`, biyografi, `/sohbetler` + seriler, `/podcastler`, `/kitaplar` + risaleler, `/yazilar`, `/makaleler` +
  makaleler, `/denemeler` + denemeler, `/siirler` + şiirler, `/sozler`, iletişim, uygulama rehberi, genel sayfalar.
  Yalnızca görünen kayıtlar; adresler APP_URL'den mutlak ve eğik çizgisiz; ayrıntı sayfalarında `lastmod` (son
  güncelleme), öncelikler eskisi gibi (1.0 / 0.8 / 0.6). Âyet, hadis, söz ve külliyat serisinin kendi sayfası yoktur.
  `/etkinlikler` Dalga D'de eklenecek.
- **Önbellek:** XML tam sayfa önbelleğine girmez (yalnızca `text/html` saklanır); `Sitemap::xml()` varsayılan önbellekte
  `sitemap:<PageCache sürümü>` anahtarıyla 1 gün durur. İçerik kaydedilince sürüm arttığı, zamanlanmış yayın anı gelince
  `bumpAt` sürümü artırdığı için harita hemen yenilenir (testli).
- **robots.txt:** eskisi gibi her şeye izinli; `Sitemap:` satırı APP_URL'den.
- **CSP:** XML yanıtı kendi politikasını taşır (`default-src 'none'; style-src 'unsafe-inline'; img-src data:; frame-ancestors 'none'`):
  Chrome ham XML'i satır içi stille ve data: simgelerle çizen görüntüleyicisiyle gösterir ve sitenin nonce'lu politikası bunu engelleyip
  konsola hata yazıyordu. Belgede betik ve HTML yoktur; `SecurityHeaders` var olan CSP başlığını korur.

### K-CE-09 · Eski adreslerin tamamı testli
- `tests/Feature/Integration/LegacyUrlsTest`: `origin/legacy` dalındaki her `index.html`'in adresi (49 adres;
  liste `tests/Support/Content/legacy-index-paths.txt`, testler git çalıştıramadığı için dosyada, üretme komutu
  başında) `DatabaseSeeder` ile tohumlanmış veride eğik çizgisiz 200, sondaki eğik çizgiyle 301 → aynı yol → 200.
  `/etkinlikler` (Dalga D) için yalnızca 5xx olmadığı denetlenir (şimdilik 404). Ayrıca site haritası eski adreslerin
  hepsini içerir ve haritadaki her adres açılır.

### K-CE-10 · Geliştirme ortamının güncellenmesi (veri kaybı yok)
- `docker/`, Composer ve npm bağımlılıkları dalga boyunca değişmedi: yeniden derleme, `composer install`, `npm ci` ve
  node konteynerinin yeniden başlatılması gerekmedi; `.env.example`'da `.env`'de olmayan anahtar yok.
- Ana checkout'ta her birleştirmeden sonra `bin/artisan migrate` (fresh değil; 13 yeni migration). Ardından yalnızca
  modül tohumları dosya adı sırasıyla (`GunlukHikmet`, `Kulliyat`, `Page`, `Poem`, `SiteShell` — menü rotaları —,
  `Sozler`, `TalkSeries`, `Yazilar`) `AuditLogger::withoutLogging()` içinde çalıştırıldı (DatabaseSeeder gibi; denetim
  kaydına tohum satırı düşmez). Hepsi idempotenttir: ikinci çalıştırma hiçbir sayıyı değiştirmedi. `DevelopmentUserSeeder`
  yeniden çalıştırılmadı.
- Önce/sonra: kullanıcılar 2/2, menüler 4/4, menü öğeleri 30/30 (20'si `url`'den `route`'a çevrildi), iletişim kanalları 10/10,
  ayarlar 15/16 (`sozler.benzerlik_esigi`), denetim kaydı 72/72, medya 0/4 (tohumların örnek ses/PDF/görselleri).
  Mevcut dev veritabanının sayfa altına "Sitede Ara" öğesi eklenmedi (K-CE-05); istenirse Site › Menüler'den.

### K-CE-11 · Ortak dosya değişiklikleri
- `bin/test`, `phpunit.xml`, `tests/TestCase.php`, `tests/Arch/ArchTest.php`, `tests/Unit/Foundation/DisabledFunctionsTest.php`,
  `rector.php` (K-CE-01/02); `app/Domain/Content/ContentType.php` ve testleri; `database/seeders/Modules/SiteShellSeeder.php`
  (K-CE-04/05); `resources/css/site-extra.css` (arama yuvası, altın yazı, QR); `resources/views/components/site/sesli-dinle.blade.php`;
  `app/Filament/Resources/AuditLogs/AuditLogPresenter.php`; `tests/Browser/csp-probe.mjs`; `tests/senaryolar/README.md`;
  `docs/uygulama-plani.md` §3, §4.12, §8; `README.md` (`bin/test`).
- Yeni: `app/Support/Search/*`, `app/Support/Site/Sitemap.php`, `routes/site/{arama,sitemap}.php`,
  `resources/css/moduller/arama.css`, `resources/views/site/arama/index.blade.php`, `tests/Feature/Integration/*`,
  `tests/Support/Content/*`.

## C-D1 – Dalga C doğrulama düzeltmeleri, 1. tur (24-11-2026)

Bağımsız doğrulayıcıların 15 bulgusu; hepsi yeniden üretildi, hiçbiri yanlış alarm değildi. Her düzeltmenin gerileme
testi `TG-TST-10` grubundadır ve düzeltme olmadan başarısız olur (düzeltmeler geri alınarak denendi: 27 yeni test
kırmızı).

### K-CD-01 · Dipnotlar eserde bölüm kapsamlıdır; PDF'te sayfa sayfa numaralar belge boyunca yeniden sıralanır (TG-APP-07, TG-APP-09)
- **Bağlam:** Eser bölüm bölüm düzenlenir ve editöre "Metinde [numara] ile gönderilir" denir; her bölüm doğal olarak
  [1]'den başlar. Okuyucu ise gövdeyi tek belge sayıyordu: aynı numaralı ikinci dipnot yok sayılıyor, ikinci bölümün
  notu kayboluyor, göndermesi birinci bölümün notuna gidiyordu. Sayfa sayfa yeniden başlayan PDF dipnotları (1, 2, 1, 2)
  da aynı biçimde kayboluyordu.
- **Karar (model):** Dipnotun kapsamı vardır. Makale, deneme ve sayfada kapsam belgenin tamamıdır (değişmedi). Eserde
  (`RenderOptions::risale()` → `sectionFootnotes`) her H2 bölümü ayrı kapsamdır: `[n]` önce kendi bölümündeki `n`
  numaralı dipnota, bölümde yoksa en yakın sonraki, sonra en yakın önceki bölümdekine gider (PDF'te sayfa altındaki
  not araya giren bölüm başlığından sonraya düşebilir). Yayın numaraları eser boyunca tek sıradır (ilk gönderme
  sırası; gönderilmeyenler sona); `dipnot-N` / `dipnot-ref-N` çapaları bu yüzden benzersiz kalır, içindekiler (H2
  çapaları) etkilenmez. Kayıtta yeniden numaralama seçilmedi: editörün yazdığı `[1]` kaydedince `[7]`'ye dönüşür ve
  bölüm taşınınca yeniden değişirdi.
- **PDF taslağı:** `PdfDraftBuilder` göndermeyi geçtiği sayfayla işaretler. Dipnot numaraları belgede tekse olduğu
  gibi kalır; tekrar ediyorsa dipnotlar blok sırasıyla 1'den numaralanır ve her gönderme aynı sayfadaki (yoksa sonraki,
  o da yoksa önceki sayfadaki) aynı numaralı nota bağlanır; taslağa uyarı eklenir. Makale taslağı da böylece doğru olur.
- **Panel:** Bölüm sayfasında ve yeni eser formunda dipnot numarası ipucu "Numara yalnızca bu bölümde geçerlidir (her
  bölüm 1'den başlayabilir); sitede eser boyunca sırayla numaralanır". Aynı kapsamda aynı numaralı iki dipnot
  (yayında biri kaybolurdu) artık kaydedilmez (`ContentBlocks::uniqueFootnotesRule`, her içerik türünde).
- **Eski risaleler:** `database/legacy/risaleler.js`'te dipnot yok; dört risalenin çizimi değişiklikten önceki
  SHA-256 özetleriyle aynı (testli).

### K-CD-02 · PDF üst/alt bilgi sezgisi gövde, başlık ve dipnot silmez (TG-APP-09)
- **Bağlam:** 100 karakterden kısa, rakamlar atılınca sayfaların yarısında geçen HER satır, sayfanın neresinde olursa
  olsun atılıyordu: her sayfanın başındaki "N. Pencere" + besmele, 50 "Bölüm N: …" başlığı, her paragrafın aynı son
  satırı ve yalnızca numarası farklı "[1] …" dipnotları siliniyor, editöre haber verilmiyordu.
- **Karar:** Aday yalnızca sayfanın başındaki ve sonundaki en çok üç satırdır (sayfa numarası satırları sayılmaz) ve
  kenardan içeri doğru kesintisiz aday satırlar dizisidir. Aday satır: sayfaların en az yarısında (en az iki) aynı,
  hiçbir sayfada iki kez geçmeyen (paragraf sonu tekrarları elenir) ve gövde satırından kısa (gövde satırlarının
  tipik uzunluğunun %75'i). Asla atılmaz: dipnot (`[n] …`), numaralı başlık ("1. …", "IV. …"), "Ad N:" biçimli başlık,
  bilinen başlık sözcükleri, iri puntolu satır. Gövde cümlesini sürdürebilecek kenar satırı (küçük harfle başlar; üstte
  cümleyi bitirmeden küçük harfle başlayan satıra bağlanır; altta üstündeki satır cümleyi bitirmemiştir) tek başına
  kanıt sayılmaz: başka sayfalarda kesin kanıtlanmışsa atılır. Atılan satırlar taslak uyarısında listelenir
  («…»; ilk beşi). Chrome'un sayfa sonuna yazdığı üst/alt bilgi de böylece atılır.
- **Testler:** TextPdf'in ürettiği çok sayfalı PDF'lerle doğrulayıcının üç durumu (6 sayfalık pencereler, 50 sayfa,
  2 sayfalık dipnotlu) ve gerçek üst bilgi / tek paragraflı sayfa karşı örnekleri. TextPdf artık satır başına punto
  ve Latin-1 harfleri (ö ü ç â î û) yazabilir.

### K-CD-03 · Risale açıklaması eski sitedeki gibi yalnızca ilk paragraftır
- `Book::metaDescription()` = "<ad> risalesi: <ilk paragraf bloğu>" (158 karakter). Kesme eski `excerpt()` ile birebir:
  kesilen yerdeki noktalama korunur ("…ezberler,…"). Bu algoritma `ExcerptGenerator::legacy()` olarak paylaşıldı;
  şiir özeti (`PoemExcerpt::excerpt`) de onu kullanır. Dört eski risalenin açıklaması `origin/legacy` sayfalarıyla aynı.

### K-CD-04 · Arama sonuçları önbelleğe alınmaz (TG-APP-23)
- `/arama?q=…` yanıtı `Cache-Control: no-store, private` taşır; service worker `no-store` yanıtı hiç saklamaz, çevrimdışı
  iken eski sonuç yerine çevrimdışı sayfası görünür. `/arama` `BYPASS_PREFIXES`'e eklenmedi: önek aynı zamanda o
  sayfanın Referer'ıyla yapılan istekleri de dışarıda bırakır; aramadan açılan içerik sayfaları çevrimdışı okunamazdı.
  Sorgusuz `/arama` önbelleğe girebilir (boş form).

### K-CD-05 · Arşivden ileri tarihli "Yayında" ile zamanlamaya geçilemez (TG-APP-02)
- K-A2-02 arşivden zamanlamayı yasaklıyordu; "Yayında" + ileri tarih ise fiilen Zamanlanmış'a çevrildiği için kural
  atlanıyordu (tarihi hâlâ ileride olan arşiv kaydı yalnızca durumu değiştirilerek de zamanlanıyordu). Durum makinesi
  Yayında'nın Zamanlanmış'a döndüğü dalda da `canTransition(from, Zamanlanmış)` arar; ihlal `published_at` alanının
  altında: "Arşiv" durumundaki içerik ileri bir tarihe zamanlanamaz; önce Taslak'a alın ya da yayın tarihini bugün veya
  geçmiş bir tarih yapın.

### K-CD-06 · Önizleme çerçevesinde tema çapadan önce eklenir (TG-APP-03)
- Eser bölümü önizlemesinin adresi `#çapa` ile biter; `&tema=` çapanın içine düştüğü için "Koyu" yalnızca çapayı
  değiştiriyor, çerçeve yeniden yüklenmiyordu. Çerçeve adresi sorgu ve çapa olarak ayrılır; `tema` sorguya, çapa sona.

### K-CD-07 · Görünmeyen içeriğe giden menü öğesi gösterilmez (TG-APP-02, TG-APP-20)
- `SiteNavigation` iç adresleri site rotalarıyla eşler: `site.sohbet|makale|deneme|siir|risale|sayfa` ayrıntı rotaları
  ve sistem sayfası rotaları. Kaydı olup ziyaretçiye görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu) içeriğin öğesi
  üst menü, yan menü ve alt çubukta çizilmez. Kaydı hiç olmayan adres olduğu gibi kalır (menü içerikten önce kurulabilir).
- Tür başına iki sorgu (var olan ve görünen kısa adlar); sonuç PageCache sürümü + menü yolları anahtarıyla bir gün
  önbellekte durur: içerik kaydedilince, silinince veya zamanlanmış yayının anı gelince sürüm arttığı için bayatlamaz,
  sayfa başına sorgu eklenmez (külliyat sayfalarının sorgu bütçesi korunur).

### K-CD-08 · `bin/test` test seçmeyen argümanlarla da iki süreç koşar
- `bin/test --compact` (ve `--coverage`) tüm takımı tek süreçte koşup 256 MB'ı aşıyordu. Artık yalnızca test seçen
  argümanlar (`--filter…`, `--testsuite…`, `--group…`, `--dirty`, `--covers…`, `--uses…`, var olan dosya/dizin yolu)
  tek süreç açar; diğerleri Unit+Arch ve Feature süreçlerine eklenir. `BIN_TEST_PLAN=1` hiçbir şey koşmadan planı
  yazar; `bin/test-plan-check` planı denetler ve `make lint-meta`'da koşar. README ve betik başlığı güncellendi.

### K-CD-09 · Toplu söz aktarımında tekrarlar kaynak ve sırayla bulunur (TG-APP-11)
- Yapıştırılan metin ve CSV satırları ikisi de 1'den numaralanıyor, önceki satırlar numarayla tutulduğu için CSV
  satırları yapıştırılanların üzerine yazıyordu: tam tekrar "yeni" ve seçili geliyordu. Önceki satırlar artık önizleme
  sırasıyla tutulur; CSV satırları "CSV 3. satır" diye anılır (`ImportLine::label()`, `duplicateOf` satır adıdır).

### K-CD-10 · Kaydedince kısa adres alanı normalleştirilmiş değeri gösterir (TG-APP-08)
- `EditContentRecord::afterSave()` kayıtta `slug` varsa alanı modelden yeniler (`HasTurkishSlug`'ın ürettiği adres).

### K-CD-11 · Büyük belgeler 500 vermez
- **Anlık görüntü:** `EditContentRecord` formda alanı olmayan büyük kolonları Livewire durumuna koymaz (`search_text`
  hiçbir formda yok; `EditBook` gövdeyi de atar, gövde bölüm sayfalarında düzenlenir). 3.600 bloklu (~450 KB) eserde
  düzenleme sayfası anlık görüntüsü 50 KB'ın altında, istek tepe belleği 64 MB'ın altında; "Değişiklikleri kaydet"
  gövdeye dokunmadan çalışır.
- **Ölçüm (yerel, 256M):** Builder'lı düzenleme sayfası blok başına ~0,2 MB bellek ve ~36 KB HTML harcar
  (50 blok ≈ 12 MB, 200 ≈ 40 MB, 400 ≈ 80 MB); 1.350 bloklu tek bölüm 256 MB'ı aşıyordu.
- **Eser:** `PdfSections` 50 bloktan (`MAX_SECTION_BLOCKS`) uzun bölümü "Başlık (2)", "Başlık (3)" … diye böler;
  başlıksız girişin devamı "Giriş (2)"; hiç başlığı olmayan uzun metin "Bölüm 1", "Bölüm 2" … olur.
- **Makale/deneme:** 200 bloktan (`Writing::MAX_DRAFT_BLOCKS`; ~40 MB, anlık görüntü Livewire'ın 1 MB sınırının
  altında) uzun PDF taslağı reddedilir: "PDF bir makale için çok uzun (N blok; en çok 200). Bölümlü eser olarak aktarın
  ya da PDF'i parçalara bölüp ayrı ayrı yükleyin." `PdfDraftFailed::TOO_LONG`; `CreateDraftFromPdf` modelin reddini de
  hata bildirimi olarak iletir, kayıt oluşmaz.

### K-CD-12 · Filament'in eksik Türkçe anahtarları tamamlandı
- Filament 5.12'nin `tr` dosyalarında 54 anahtar eksikti; ekran okuyucular ham anahtar okuyordu (tablo sıralama
  konumu, kayıt taşıma düğmeleri, Builder "taşındı" duyurusu, aranabilir seçim kutusu, genel arama yönergeleri …).
  Yalnızca eksikler `lang/vendor/<ad alanı>/tr/` altına yazıldı (Laravel paket dosyasının üzerine birleştirir):
  `filament-forms`, `filament-tables`, `filament-panels` (global-search, list-records), `filament-schemas`, `filament`
  (copyable, loading), `filament-query-builder`. `FilamentTranslationsTest` kullanılan on paketin her `en` anahtarının
  `tr`'de bulunduğunu ve yer tutucuların korunduğunu denetler; bilerek İngilizce bırakılan anahtar yok. Yer tutucu
  istisnası tek: `filament-actions::delete.multiple.modal.heading` (Filament'in Türkçe dosyası ":label"i anlam
  bozulduğu için bilerek atar).

### K-CD-13 · Bölüm taşıma ve silme de parmak izini doğrular (C5)
- Yalnızca kaydetme parmak izini denetliyordu; başka bir editör bölümü taşıdıktan sonra "Bölümü sil" eski sıra
  numarasıyla başka bölümü siliyordu. Kaydet, Yukarı/Aşağı taşı ve Bölümü sil aynı `ensureSectionUnchanged()`'den geçer
  (kaydın taze gövdesi); uyuşmazsa "Bölüm bu arada değişti" ve işlem yapılmaz. Silme onayı bölümün adını gösterir.

### K-CD-14 · Eserin gövde önbelleği gövdenin kendisine bağlıdır
- `Book` çizilmiş gövde, içindekiler ve düz metni hangi ham gövdeden ürettiğiyle birlikte saklar; gövde nasıl değişirse
  değişsin (atama, `refresh()`, sürüm geri yükleme, `setRawAttributes`) yeniden üretilir. `saved()` kancasına bağlı
  eski temizlik kaldırıldı; geri yüklemede bayat arama metni yazılmıyordu ama panelden ulaşılmıyordu.

### K-CD-15 · Uygulama rehberinin data-test adları Türkçe
- `uygulama-adimlari-desktop` / `uygulama-adim-desktop` → `…-bilgisayar` (`AppGuidePlatform::testName()`); platform
  anahtarı `desktop` eski betiğin `data-os-pane` değeri olduğu için değişmedi. Senaryo adımları ve README tablosu
  güncellendi.

### K-CD-16 · Ortak dosyalar ve ortam notu
- Ortak dosya dokunuşları: `bin/test`, `bin/test-plan-check` (yeni), `Makefile` (`lint-meta`), `README.md`,
  `tests/senaryolar/README.md`, `app/Domain/Blocks/{ContentBlocks,FootnoteNumberer,RenderOptions,BlockRenderer}.php`,
  `app/Domain/Text/ExcerptGenerator.php` (yeni `legacy()`), `app/Domain/Publishing/*`, `app/Filament/Content/Pages/EditContentRecord.php`,
  `app/Jobs/CreateDraftFromPdf.php`, `app/Support/Site/SiteNavigation.php`, `resources/views/filament/actions/preview-frame.blade.php`,
  `lang/vendor/**` (yeni), `tests/Support/Pdf/TextPdf.php`. Migration yok; geliştirme veritabanına dokunulmadı.
- `make test` (kapsamlı, yük altında) `LoginThrottleTest`'te kalan süreyi saniyeyle karşılaştıran iki testi bir kez
  kırdı (60 yerine 59: ölçümler arasına saniye sınırı girdi). İki test saati dondurur (TG-TST-09); davranış değişmedi.
- Gerçek Chrome (geliştirme uygulaması, 390×844 ve 1280×800): `/`, `/risale/insan`, `/uygulama`, `/sohbetler`,
  `/arama?q=irfan` ve panelde eser düzenleme, bölüm sayfası (önizleme Koyu → çerçeve `tema=dark#çapa` ile koyu
  yüklenir; silme onayında bölüm adı), Sözler sıralama kipi, Makaleler, Sayfalar: CSP ihlali ve konsol hatası yok, ham
  çeviri anahtarı yok, eser düzenleme anlık görüntüsünde gövde/arama metni yok. Geliştirme verisi değiştirilmedi.
- Son durum: `make lint` yeşil; `bin/test` ve `bin/test --compact` Unit+Arch 597, Feature 738 test; `make test` kapsam
  app/ %97,83, app/Domain %98,86; senaryolar `--mobilde-hepsi` masaüstü 84/84, mobil 84/84; argümansız masaüstü 84/84,
  mobil 52/52.
- Ortam: Docker Desktop'ın virtiofs sunucusu Rector'ın `.rector-cache` dosyalarında tanıtıcı sızdırıyor; sonraki
  Rector koşusu bu dosyaları açarken kilitlenebiliyor (`request_wait_answer`). Çözüm: `.rector-cache`'i silip
  (Git'te izlenmez) yeniden koşmak.

## C-D2 – Dalga C doğrulama düzeltmeleri, 2. tur (25-11-2026)

### K-CD2-01 · Panelin genel araması: gerçek kolonlar, Türkçe normalleştirme, yetki ve sıra
- **Sorun:** Paneldeki genel aramaya ne yazılırsa yazılsın Livewire isteği 500 dönüyordu (`Unknown column
  'hadiths.excerpt'`). Filament, aranacak alan verilmeyen kaynakta `$recordTitleAttribute`'u kolon sanıp `LIKE`'a
  koyar; Hadisler ve Sözler'de bu `excerpt`, Âyetler'de `source_label` erişimcisiydi.
- **Karar (içerik):** `ContentResource` (bütün içerik kaynaklarının tabanı) genel aramada modelin `search_text`
  kolonunu verir ve sorguyu `HasSearchText::scopeSearch()` ile kurar: sitedeki aramayla aynı Türkçe normalleştirme
  ("İRFÂN" = "irfan" = "irfân"), 3+ harfli kelimelerde FULLTEXT önek eşleşmesi, 1–2 harflide `LIKE`, bütün kelimeler
  bulunmalı (TG-DB-06). Aranacak kelimesi olmayan sorgu ("!!") sonuç vermez. Kayıt başlığı erişimci olabilir; yalnızca
  sonuç başlığında kullanılır, sorguya girmez. Bir içerik modeli `HasSearchText` kullanmıyorsa kaynak açıkça hata verir.
- **Karar (diğerleri):** Medya `title`, `original_name`, `alt`; Menüler `name`; İletişim kanalları `label` (hepsi
  gerçek kolon; Filament'in `LIKE`'ı, tabloların `utf8mb4_unicode_ci` karşılaştırmasıyla büyük/küçük harf ve şapka
  duyarsız). Kullanıcılar (kişisel veri), Denetim kaydı (başlıksız salt okunur kayıt) ve Günün Sözü takvimi (tarih
  kaydı; âyet/hadis/söz kendi gruplarında bulunur) genel aramaya bilerek kapalıdır (`$isGloballySearchable = false`).
- **Yetki:** Grup yalnızca kaynağa erişebilen kullanıcıya gelir (Filament `canAccess` → policy `viewAny`); sonuç
  bağlantısı kaydın düzenleme sayfasıdır (`update` yetkisi). Editör Menüler ve İletişim Kanalları gruplarını görmez.
- **Çöp kutusu:** Silinen kayıtlar genel aramada çıkmaz (listelerin varsayılanıyla aynı); çöp kutusu tablolardaki
  "Silinenler" süzgecindedir.
- **Sonuçlar:** Grup başına en çok 10 kayıt (içerik ve medya), son güncellenen önce. Ayrıntılar Türkçe: içerikte
  "Durum" (etkin durum: Taslak/Zamanlanmış/Yayında/Arşiv), Âyetlerde "Meal" (60 karakter), Hadislerde "Kaynak",
  medyada "Tür" ve "Dosya"; başlığı boş medya özgün dosya adıyla görünür. Gruplar panel menüsünün sırasıyla gelir
  (`App\Filament\Support\GlobalSearchInMenuOrder`: menü grubu sırası × 1000 + `$navigationSort`).
- **Test:** `tests/Feature/Altyapi/PanelGlobalSearchTest.php` — panele kayıtlı her kaynağın genel aramadaki alanları
  tablosunun gerçek kolonudur (ilişkili alanda ilişkinin tablosu) ve kapalı kaynaklar listesi açıkça sabittir (yeni
  kaynak bilinçli karar ister); Filament'in `GlobalSearch` bileşeni editör ve admin olarak 'sabır', 'İRFÂN', 'a', '',
  boşluk ve '!!' ile hatasız çalışır; gruplar, başlıklar, ayrıntılar, adresler, çöp kutusu ve Admin'e özel gruplar
  denetlenir.

### K-CD2-02 · Livewire hata penceresi ve CSP (üretim)
- **Bulgu:** Geliştirmede (APP_DEBUG=true) başarısız Livewire isteğinin HTML yanıtını Livewire kendi penceresinde,
  `document.write` ile bir iframe'e yazar. Bu iframe üst sayfanın CSP'sini devralır; yanıttaki satır içi betiklerin
  nonce'u farklı olduğundan engellenir ve konsola CSP ihlali düşer. Üretimde aynı yanıt sitenin 500 sayfasıdır (o da
  nonce'lu satır içi tema betiği taşır), yani pencere açılsaydı orada da ihlal olurdu.
- **Üretimde açılmaz:** Filament 5, hata ayıklama kapalıyken her panel sayfasına `window.filamentErrorNotifications`
  koyar; `error-notifications.js` Livewire'ın `onError`'unda `preventDefault()` çağırıp pencere yerine Türkçe
  bildirim gösterir ("Sayfa yüklenirken hata oluştu"; 419'da Livewire'ın yenileme sorusu). Gerçek Chrome'da bu yol
  (değişken üretimdeki gibi kurulup 500'e yol açan arama yazılarak) denendi: pencere yok, CSP ihlali yok, yalnızca
  tarayıcının "500" kaynak yükleme satırı. Ayrıca düzeltme gerekmedi; panelde `errorNotifications(false)` yapılmaz.
  Koruma testi: aynı dosyada APP_DEBUG=false iken panel sayfası `window.filamentErrorNotifications` içerir (TG-SEC-09).

### K-CD2-03 · Dokunulan dosyalar ve doğrulama
- **Dosyalar:** `app/Filament/Content/ContentResource.php`, `app/Filament/Support/GlobalSearchInMenuOrder.php` (yeni),
  `app/Filament/Resources/{Verses,Hadiths,Media,Menus,ContactChannels,Users,AuditLogs,DailyWisdomEntries}/*Resource.php`,
  `tests/Feature/Altyapi/PanelGlobalSearchTest.php` (yeni). Ortak dosya, migration, bağımlılık yok; geliştirme
  veritabanına dokunulmadı.
- **Doğrulama:** `make lint` yeşil; `bin/test --compact` Unit+Arch 597, Feature 744 test geçti; `make test` kapsam
  app/ %97,83, app/Domain %98,86; senaryolar `--mobilde-hepsi` masaüstü 84/84, mobil 84/84. Gerçek Chrome
  (geliştirme uygulaması, editör ve admin, 390×844 ve 1280×800): 'sabır', 'İRFÂN', 'a', sonuçsuz sorgu ve sonuca
  tıklayıp düzenleme sayfasına geçiş — CSP ihlali, konsol hatası ve Livewire hata penceresi yok; editörde Menüler ve
  İletişim Kanalları grubu yok.

## D0 – Dalga D ortak temeli: etkinlik ve başvuru veri modeli (25-11-2026)

D1 (etkinlik + başvuru ekranları), D2 (WhatsApp), D3 (operasyon) ve D4 (veri aktarımı) paralel başlamadan önce
yazılan ortak parçalar. Ekran, rota ve görünüm yoktur; paketler bunları **kullanır, yeniden yazmaz**. Migration bloğu
`2026_11_25_080000`–`080099` (plan §5).

### K-D0-01 · Etkinlik modeli ve mecra kuralları (İG §4.7.1, TG-APP-14, TG-CFG-09)
- **Tablo `events`** (`…080000`): `ContentColumns` (yayın durumu, slug, arama, sıra, yazarlar, çöp kutusu) +
  `title`, `summary`, `description` (içerik blokları), `talk_series_id` (C6 serisi, `nullOnDelete`), `copied_from_id`
  (haftalık kopya/aktarma kaynağı), `medium`, `location`, `public_url`, `starts_at`, `ends_at` (UTC; bitiş isteğe
  bağlı), `registration_required`, `registration_opens_at`, `registration_closes_at`, `capacity` (null = sınırsız),
  `approval_mode`, `note_required`, `offers_continuation`, `zoom_url`, `zoom_meeting_id`, `zoom_passcode` (TEXT,
  `encrypted` cast), `joining_note` (katılımcıya mesajla giden not), `cancelled_at`, `cancellation_note`.
- **Model** `App\Models\Event` (ContentType `etkinlik`; HasPublication, HasRevisions, Auditable, HasTurkishSlug,
  HasSearchText, HasMedia — kapak `MediaRole::Cover` —, TracksAuthors, SoftDeletes, ShowcaseContent). Kısa ad başlık
  + İstanbul tarihidir (`irfan-sohbetleri-2026-11-25`): haftalık aynı adlı etkinlikler ayrışır. Ziyaretçi adresi
  `path()` = `/etkinlik/{slug}` (rota D1'in).
- **Mecra** (`App\Domain\Events\EventMedium`: `youtube`, `zoom`, `in_person`, `other`) kayıtta uygulanır: YouTube'da
  kayıt kapalı (`RegistrationRule::Never`), Zoom'da zorunlu (`Always`), yüz yüze/diğer'de editörün seçimi; Zoom
  dışındaki mecrada Zoom bilgileri silinir; izleme bağlantısı (`public_url`) yalnızca YouTube (YouTube alan adı) ve
  Diğer'de (https); yüz yüzede yer zorunlu; Zoom bağlantısı yalnızca https zoom.us/zoom.com. Hatalar alan anahtarlı
  Türkçe `ValidationException`'dır.
- **Etkinlik durumu** (İG: Planlandı, Başvuruya Açık, Kontenjan Doldu, İptal Edildi, Tamamlandı;
  `EventStatus`) **saklanmaz**: `Event::availability()` → `EventAvailability::status()/closure()` saat, başvuru
  penceresi ve onaylı sayısından hesaplar; yalnızca iptal (`cancelled_at`) editörün kararıdır. Gerekçe: TG-DB-04'teki
  zamanlanmış yayın gibi cron'suz ve hiç bayatlamaz. Bitişsiz etkinlik `EventSchedule::OPEN_ENDED_MINUTES` (120 dk)
  sürer; son başvuru boşsa başlangıçtır. Form kapanma nedenleri `RegistrationClosure` (ileti: "Kontenjan dolmuştur."
  …). Etkinlik bitince `upcoming()` kapsamından düşer, `past()` arşivine geçer.
- **Önbellek:** yayındaki etkinlik kaydedilince başvuru açılışı/kapanışı, başlangıç ve bitiş anları
  `PageCache::bumpAt()` ile işaretlenir (`EventSchedule::boundariesAfter()`); onaylı sayısını değiştiren başvuru
  kaydı `PageCache::bump()` yapar. Liste sayfası cron olmadan doğru durumu gösterir.
- **Zoom gizliliği (TG-APP-14):** `App\Support\Events\EventPublicView` ziyaretçiye giden TEK biçimdir (HTML, JSON,
  RSS, site haritası); alanları izin listesiyle kopyalar ve özel alanları hiç anmaz. Ek savunma: `Event::PRIVATE_ATTRIBUTES`
  (`zoom_url`, `zoom_meeting_id`, `zoom_passcode`, `joining_note`) `#[Hidden]`'dadır. `tests/Arch/EventPrivacyTest.php`
  ziyaretçi kodunda (`app/Http/Controllers/Site`, `app/Support/{Site,Search}`, `app/View/Components/Site`,
  `resources/views/{site,components/site}`, `routes/site`) ve `EventPublicView`'da bu alanların ve `zoomAccess()`'in
  geçmediğini denetler. Zoom bilgisi panelde ve WhatsApp gönderiminde `Event::zoomAccess(): ?ZoomAccess` ile okunur.
- **Bilinçli konum farkı:** görev tanımı `EventPublicView`'ı `app/Domain/Events`'te istiyordu; modeli ve medyayı okuduğu
  için plan §2 gereği (Domain = DB'siz saf mantık) `app/Support/Events`'tedir. Saf kuralları (`EventAvailability`,
  `EventSchedule`, `EventTimeLabel`) Domain'dedir.
- **Etkinlikler site geneli aramada değildir** (İG §7 yazılar/risaleler/sözler); `SiteSearchTest`'in sorgu sayısı
  beklentisi buna göre güncellendi. D3 isterse `SiteSearch::COLUMNS`'a ekler.

### K-D0-02 · Başvurular, durum makinesi (TG-APP-16, TG-DB-07)
- **Tablo `event_registrations`** (`…080030`): `event_id` (`cascadeOnDelete`), `participant_id`, `full_name`,
  `phone_e164`, `email`, `city`, `note`, `wants_continuation`, `status`, `source`, `transferred_from_id`, `consent_version`
  (→ `consent_texts.version`, `restrictOnDelete`), `consent_method`, `consented_at`, `consent_withdrawn_at`, `decided_by`,
  `decided_at`, `decision_note`, `created_by`, `anonymized_at`, zaman damgaları. **UNIQUE (`event_id`, `phone_e164`)**
  (TG-DB-07); anonim satırda telefon null olduğundan benzersizlik onları etkilemez. Kaynak bilgisi
  (`RegistrationSource`: `form`, `panel`, `transfer`, `import`) IP/çerez/tarayıcı içermez.
- **Yumuşak silme yok:** başvuruyu silmek kişisel verinin silinmesidir (yalnızca Admin, TG-SEC-15); editör "İptal Edildi"
  kullanır. TG-DB-10'un çöp kutusu kuralı içerik içindir.
- **Durumlar** (`RegistrationStatus`): `pending` Onay Bekliyor, `approved` Onaylandı, `rejected` Reddedildi,
  `waitlisted` Yedek Liste, `cancelled` İptal Edildi. **Geçişler** (`RegistrationStateMachine`): bekliyor → hepsi;
  yedek → onay/red/iptal/bekliyor; onay → iptal/red/yedek (beklemeye dönülmez); red → bekliyor/onay/yedek; iptal →
  bekliyor/onay/yedek (aynı numara yeni kayıt açamadığı için iptal kaydı canlandırılır); red ↔ iptal yok. İhlal
  `ValidationException('status')`.
- **Model değişmezleri** (kim yazarsa yazsın): telefon `PhoneNumber::parseMobile()` ile E.164; ad zorunlu; e-posta
  küçük harf + biçim; karar zamanı/kişisi durum değişince (Onay Bekliyor'a dönünce silinir); **Onaylandı'ya yalnızca
  `CapacityGuard` geçirir**, başka yol `LogicException`. İkinci başvuru `UniqueConstraintViolationException`
  fırlatır; D1 bunu yakalayıp `EventRegistration::DUPLICATE_MESSAGE` ("Bu etkinlik için katılım talebiniz zaten
  alınmıştır.") gösterir. Engelli numaranın yeni başvurusu `RegistrationStateMachine::initialStatus(blocked: true)` →
  Reddedildi (ziyaretçiye ne gösterileceği D1'in kararı).
- Denetim kaydı alan adlarıyla tutulur (Auditable), kişisel veri değeri yazılmaz.

### K-D0-03 · Katılımcılar: telefonla tanınan kişi tablosu (İG §4.7.3, TG-SEC-15)
- **Karar:** türetilmiş kimlik yerine **`participants` tablosu** (`…080010`; TG §5 tablo listesindeki ad): `phone_e164`
  (unique, nullable), `full_name`, `email` (en son başvurudan), `anonymized_at`. Gerekçe: müdavim tanıma
  (`Participant::withApprovedCount()`), Admin'in kişinin tüm verisini tek yerden dışa aktarıp silmesi ve "son
  etkinlikten 12 ay sonra" kuralı kişi başına bir satır ister; anonimleşen kişinin sayısal özeti satırla kalır.
- Başvuru kaydedilirken telefonla `createOrFirst` ile bağlanır (eşzamanlı ilk başvurular da tek kişiye); numara
  düzeltilirse başvuru yeni kişiye geçer, başvurusu kalmayan eski kişi anonimleştirmeye düşer.
- **Anonimleştirme** (`App\Support\Events\ParticipantAnonymizer`): `anonymize($participant)` (Admin'in "verisini sil"
  işlemi = hemen anonimleştirme; KVKK'da anonim hâle getirme silme yoludur) ve `anonymizeDue()` (D3'ün zamanlanmış işi
  çağırır). Silinen: kişide ad/telefon/e-posta; başvurularında ad/telefon/e-posta/şehir/not/karar notu. Kalan: satırlar,
  etkinlik, durum, kaynak, rıza sürümü/zamanı, tarihler. Süre `participants.anonymize_after_months` (en az 1, varsayılan
  12; `ParticipantRetention`), son etkinlik = başvurduğu etkinliklerin en geç başlangıcı (çöp kutusundakiler dahil;
  `Participant::dueForAnonymization($cutoff)`). Ardından `App\Events\ParticipantAnonymized(participantId,
  registrationIds)` yayınlanır: kişisel veri tutan diğer tablolar (D2'nin gönderim kayıtları) bunu dinleyip temizler.
- Engellenenler listesi anonimleştirmeden etkilenmez (bir karardır, katılım verisi değildir).

### K-D0-04 · Açık rıza: sürümlü onay metni tablosu (TG-SEC-14, TG-SEC-15)
- **Karar:** onay kutusu metni ayarda değil, yalnızca eklenen **`consent_texts`** tablosundadır (`…080020`: `version`
  unique — `v1`, `v2` …, `checkbox_text`, `privacy_page_id`, `privacy_page_revision`, `created_by`, `created_at`).
  Gerekçe: rızanın kanıtı kişinin gördüğü metindir; ayarların geçmişi yoktur (denetim kaydı değer yazmaz). Model
  güncelleme/silmede `LogicException`; başvurular sürüme yabancı anahtarla bağlıdır.
- Aydınlatma metni C7'nin genel sayfasıdır (`/sayfa/aydinlatma-metni`, ayar `events.privacy_page_slug`); sürüm açılırken
  sayfanın o anki sürüm numarası da yazılır (sayfa sonra değişse de gösterilen metin sürüm geçmişinden bulunur). Sayfa
  hukuki olarak değişirse Admin yeni onay metni sürümü açar.
- **`App\Support\Events\ConsentRecorder`:** `current()`, `record($registration, ?$text, ConsentMethod $method, ?$at)`
  (yeni başvuruda kaydetmeden önce çağrılır; rıza ile başvuru aynı INSERT'te), `withdraw()`, `publishText($metin,
  ?Page)`. `ConsentMethod::Form` (onay kutusu) / `Attested` (elle eklenen kişi için editör beyanı).
- **`App\Support\Events\MessagingGate`:** `canMessage($registration)`, `reason()`, toplu `reasonsFor($registrations)`
  (tek engel sorgusu). Kural (`MessagingEligibility`): anonim değil, telefon var, rıza var ve geri alınmamış, numara
  engelli değil. D2 her alıcıda kuyruğa almadan önce ve iş çalışırken çağırır. Başvurunun durumu kuralın parçası
  değildir (hangi duruma hangi şablon: D2).

### K-D0-05 · Kontenjan: işlem + satır kilidi (TG-APP-16)
- **`App\Support\Events\CapacityGuard`:** `approve($registration, ?User $by, ?string $note): ApprovalOutcome` ve
  `approveMany($event, iterable $registrations, ?User, ?string): ApprovalSummary`. Her çağrı bir işlem açar, etkinlik
  satırını `SELECT … FOR UPDATE` ile kilitler, onaylı sayısını kilit altında sayar; yer varsa Onaylandı, yoksa Yedek
  Liste (`ApprovalOutcome::Approved|Waitlisted|Unchanged`). Toplu onay başvuru sırasıyladır (`created_at`, `id`);
  başka etkinliğin kimlikleri yok sayılır. Otomatik onaylı etkinlikte D1 başvuruyu kaydedip `approve()` çağırır.
  Kontenjanı aşmak için önce kontenjan artırılır; yedekten otomatik terfi yoktur.
- **Eşzamanlılık testi** (`tests/Feature/Events/CapacityGuardTest.php`): ikinci bir veritabanı bağlantısı etkinliği
  kilitleyip son yeri alırken onay `innodb_lock_wait_timeout` ile bekler (1205); kilit açılınca güncel sayıyla Yedek
  Liste kararı verir. PHP tek süreçte gerçek paralellik kuramadığı için karşılıklı dışlama böyle kanıtlanır.

### K-D0-06 · Telefon numarası ve günlükte maskeleme (TG-APP-15, TG-SEC-13)
- **`App\Domain\Events\PhoneNumber`** (libphonenumber): `parseMobile()` (başvuru; hata iletisi her zaman "Lütfen geçerli
  bir cep telefonu numarası girin."), `parse()` (engelleme listesi; sabit hat da olur), `tryParse()`, `isValid()`,
  `e164()`, `digits()` (WhatsApp alıcı biçimi), `regionCode()`, `countryCode()`, `isMobile()` (MOBILE veya
  FIXED_LINE_OR_MOBILE), `international()`, `national()`, `masked()`, `equals()`, `isTestNumber()` (+90 555 000 00 0X).
  Türkiye varsayılan; harf içeren girdi reddedilir (libphonenumber "abc"yi tuş harfi sayardı); en çok 32 karakter;
  `__toString` yoktur.
- **`App\Domain\Events\PhoneMasker`:** `mask()` (`+90********01`) ve `maskText()` (E.164, "+"sız TR uluslararası / wa_id,
  00 önekli, ülke içi TR cep). Desenler `u` bayraksızdır: geçersiz UTF-8 içeren günlük satırı silinmez.
- **Günlük:** `config/logging.php`'de stack/null/emergency dışındaki her kanala `'tap' => [MaskPhoneNumbers::class]`;
  tap kanalın biçimleyicisini `PhoneMaskingFormatter` ile sarar. Biçimlenmiş çıktı düzeyinde çalıştığı için ileti,
  bağlam ve istisna (ör. benzersiz indeks ihlalinin SQL bağları) kapsanır. Test: her kanalda tap var ve gerçek günlük
  dosyasında numaralar maskeli (`PhoneLoggingTest`). Bilinçli taşma: ayraçlı numaranın hemen ardından gelen kısa sayı
  da maskelenebilir (güvenli taraf).

### K-D0-07 · Ayarlar, yetkiler, tohum
- **Ayar anahtarları** (yeni anahtar uydurulmaz): `App\Domain\Events\EventSettings` — `events.default_capacity` (0 =
  sınırsız), `events.default_approval_mode` (`manual`), `events.empty_message` ("Şu an planlanmış etkinlik yok.", İG
  §4.7.1), `events.info_text` (eski sitenin bilgilendirme kartı), `events.privacy_page_slug`
  (`aydinlatma-metni`), `participants.anonymize_after_months` (SettingsSeeder'da vardı, doğrulandı: 12).
  `App\Domain\WhatsApp\WhatsAppSettings` — `whatsapp.enabled` (vardı, `false`), `phone_number_id`,
  `business_account_id`, `access_token`, `app_secret`, `webhook_verify_token` (son üçü şifreli satır, TG-CFG-09),
  `api_version` (`v23.0`), `graph_base_url` (üretim `https://graph.facebook.com`, diğer ortamlar
  `http://whatsapp-mock:8090`), `template_language` (`tr`), `rate_per_minute` (60), `max_attempts` (5),
  `backoff_seconds` ([60, 300, 900, 3600]), `default_send_offset_minutes` (60). Ortam değişkeni yedeği ve
  `outbound_allowlist`'e `graph.facebook.com` eklenmesi D2'nindir.
- **Yetkiler:** `EventPolicy` = `ContentPolicy`. `EventRegistrationPolicy`: Editör+Admin `viewAny/view/create/update`
  (anonimde değil)`/updateAny/export`; `delete/deleteAny` yalnızca Admin. `ParticipantPolicy`: Editör+Admin görür;
  `exportData` ve `erase` (= `delete`) yalnızca etkin Admin ve anonim olmayan kişide; `create/update/deleteAny` kimse.
  `BlockedNumberPolicy`: Editör+Admin her şey. `ConsentTextPolicy`: görüntüleme Editör+Admin, `create` yalnızca Admin,
  değiştirme/silme kimse.
- **Tablo `blocked_numbers`** (`…080040`; görevde `blocked_phones` geçiyordu, TG §5'teki ad seçildi): `phone_e164`
  unique, `reason`, `blocked_by`. Model her yazımı E.164'e çevirir; `BlockedNumber::isBlocked()`.
- **Tohum** `Database\Seeders\Modules\EtkinlikSeeder`: her ortamda ayar varsayılanları, aydınlatma metni sayfası (yoksa;
  yerelde yayında, diğer ortamlarda TASLAK — Admin hukuki metni tamamlayıp yayınlar) ve onay metni v1. Yalnızca yerelde
  yedi örnek etkinlik (açık, dolu, son başvurusu geçmiş, iptal, YouTube, yüz yüze otomatik onaylı, geçmiş) ve
  başvurular (yalnızca +90 555 000 00 0X, TG-TST-06), bir engelli numara. Örnekler sabit kısa adlarıyla idempotenttir.
  Dosya adı sırası sohbet serilerinden önce geldiği için yerelde `TalkSeriesSeeder` (idempotent) önce çağrılır
  (`callOnce` kullanılmadı: çağrılanlar listesi statiktir, aynı süreçteki testlerde seriler atlanıyordu).
- **Fabrikalar:** `EventFactory` (`published()`, `youtube()`, `inPerson()`, `startingAt()`, `past()`, `capacity()`,
  `automaticApproval()`, `registrationClosed()`, `cancelled()`, `forSeries()`), `EventRegistrationFactory`
  (`phone(0–9)`, `status()`, `approved()` — CapacityGuard ile —, `consented()`; `testPhone()`), `BlockedNumberFactory`.
- **Eski veri:** `App\Domain\Events\LegacyEvent` (`fromDataJs`, `toAttributes`, `toLegacy`): data.js'teki 9 etkinlik
  kayıpsız eşlenir (tarih+saat İstanbul → UTC, bitis gece yarısını geçerse ertesi gün, `slug` → `talk_series_slug`,
  `yer` → medium; tanınmayan yer `location`'da). D4 `talk_series_slug`'ı kimliğe çevirir ve idempotentlik için kısa adı
  (`title` + İstanbul tarihi) kullanır.

### K-D0-08 · Ortak dosya değişiklikleri
- `app/Domain/Content/ContentType.php` (`Etkinlik = 'etkinlik'` → `Event`; dinlenebilir değil) ve
  `tests/Unit/Content/ContentTypeTest.php`; `app/Filament/Resources/AuditLogs/AuditLogPresenter.php` (Başvuru,
  Katılımcı, Engellenen numara, Onay metni); `config/logging.php` (tap); `tests/Support/Content/ContentFixtures.php`
  (etkinlik); `tests/Support/CommitsForFullText.php` (boşaltma yabancı anahtar denetimi kapalıyken: `pages` ve
  `talk_series` artık başka tablolarca başvurulur); `tests/Feature/Integration/SiteSearchTest.php`, `tests/Feature/Altyapi/PanelGlobalSearchTest.php`
  (`events` tablosu temizlenir; sorgu sayısı); `docs/uygulama-plani.md` §3, §5 ve §8; K-D0-09 için `bin/test`,
  `bin/test-plan-check`, `Makefile` (`test-unit`), `README.md`.
- composer/npm bağımlılığı, `bootstrap/*`, `AdminPanelProvider`, `NavigationGroup`, rota, görünüm değişmedi.

### K-D0-09 · Mimari testler kendi sürecinde (K-CE-02'nin öngördüğü ayrım)
- **Bağlam:** D0'ın kaynak ve testleriyle `make test-unit` (Unit+Arch, pcov) kapsam XML'ini yazarken 256M'yi aştı
  (`php-code-coverage` `Xml.php`; K-CE-02'de pay ~25 MB idi). Unit tek başına kapsamla ve Arch tek başına rahat geçiyor.
- **Karar:** `bin/test` argümansız (ve test seçmeyen argümanlarla) üç süreç koşar: Unit, Arch, Feature; `make test-unit`
  Unit'i kapsamla, Arch'ı kapsamsız ayrı koşar (mimari testler uygulama satırı çalıştırmaz, kapsam eşiğine katkısı yok).
  Üretim sınırı (256M) korunur. `bin/test-plan-check`, README ve plan §8 güncellendi; CI `make test-unit`'i çağırdığı
  için iş akışı dosyası değişmedi.

## D1 – Etkinlikler, katılım talebi formu ve başvuru yönetimi (25-11-2026)

D0'ın veri modeli ve servisleri üzerine ziyaretçi sayfaları, başvuru formu ve panel ekranları. Migration yok (D0
tabloları yetti; 080100–080999 bloğu boş kaldı). Mesaj gönderimi D2'nindir; burada yalnızca genişletme noktaları var.

### K-D1-01 · Ziyaretçi sayfaları: /etkinlikler ve /etkinlik/{slug} (İG §4.7.1, plan §4.12, TG-APP-14, TG-APP-24)
- **Rotalar** (`routes/site/etkinlik.php`, `site` grubu, tam sayfa önbelleği): `/etkinlikler` (`site.etkinlikler`, eski
  adres; sondaki eğik çizgi 301) yaklaşan görünür etkinlikleri başlangıç sırasıyla listeler. Biten etkinlik listeden,
  site haritasından kendiliğinden düşer: D0'ın `Event::saved()`'i bitiş anını `PageCache::bumpAt` ile işaretlediği için
  önbellekli sayfa da cron'suz güncellenir. **Geçmiş arşivi yalnızca paneldedir** (İG §4.7.1: "yönetim panelinde geçmiş
  etkinlik arşivi"); bitmiş etkinliğin kendi sayfası açık kalır ("Tamamlandı"), çünkü paylaşılmış bağlantılar kırılmasın.
  İptal edilen etkinlik bitene kadar listede "İptal Edildi" rozetiyle kalır.
- **Görünüm:** eski `P.etkinlikler` işaretlemesi (tarih kutusu `.event-date`, "Çarşamba · 22:00–23:30 · YouTube"); kart
  artık `article.card.event-row` (başlık bağlantısı `::after` ile bütün kartı kaplar, eski satır gibi tıklanır) ve
  başvuruya açıksa "Katılım Talebi Oluştur" (doğrudan forma), kapalıysa nedeni ("Kontenjan dolmuştur."), herkese açık
  yayında izleme bağlantısı. Yaklaşan etkinlik yokken `events.empty_message`; altta eski bilgilendirme kartı
  (`events.info_text` + okulun Instagram/WhatsApp kanalları). Ek kurallar `resources/css/moduller/etkinlik.css`
  (K-C0-05 yuvası; `site-extra.css` @import listesine ve `site.js`'e birer satır eklendi).
- **Etkinlik sayfası** yenidir (eski satırlar seri sayfasına gidiyordu): tarih, saat (Türkiye saati), mecra/yer, seri,
  durum, son başvuru, açıklama (BlockRenderer), kapak. JSON-LD `Event` (İstanbul ofsetli tarihler, `eventStatus`
  iptalde `EventCancelled`, çevrim içi etkinlikte `VirtualLocation` = herkese açık izleme adresi veya etkinliğin KENDİ
  sayfası) + yol izi; liste sayfası da her yaklaşan etkinliğin `Event` düğümünü verir.
- **Tek biçim:** görünümler ve JSON-LD yalnızca `EventPublicView` alır; sorgular `App\Support\Events\EventCatalog`'da
  (`upcoming()`, `findVisible()`, `forPreview()`, `sitemapEntries()`), görünüm verisi `EventPages`'te. Zoom bilgileri
  HTML, JSON-LD, site haritası, önbellek ve service worker önbelleğinde hiç yoktur (test: her ziyaretçi yanıtında Zoom
  adresi/kimliği/şifresi/katılım notu aranır; mimari test `EventPrivacyTest` yeni dosyaları da kapsar).
- **Site haritası:** `/etkinlikler` eski yerinde (podcastlerden sonra) ve yaklaşan etkinliklerin sayfaları (yalnızca
  `id, slug, updated_at` okunur). **RSS yok** (site hiç RSS üretmiyor). **Menü:** `SiteShellSeeder::ROUTE_ITEMS`'a
  `/etkinlikler` → `site.etkinlikler` (var olan veritabanında tohumun bir sonraki çalışmasında `route`'a çevrilir,
  K-CE-04); yan menü öğesine yeni veritabanlarında `match_paths: ['/etkinlik']`. `LegacyUrlsTest`'teki Dalga D istisnası
  kaldırıldı: `/etkinlikler` artık 200 ve haritada.
- **Önizleme:** `/onizleme/etkinlik/{id}` (`web` + `VerifyPreviewSignature`), taslak/zamanlanmış/çöp kutusu dahil.

### K-D1-02 · Başvuru formu kendi adresinde; etkinlik sayfası önbellekte kalır (TG-APP-15, TG-SEC-07, plan §4.4/4.5)
- **Karar:** form `GET /etkinlik/{slug}/katilim` (`web` grubu: oturum + CSRF belirteci), gönderim
  `POST /etkinlik/{slug}/katilim` (`web`, `throttle:katilim` = IP başına dakikada 5, K-B1-10), başarı
  `GET /etkinlik/{slug}/katilim/alindi` (PRG: sonuç oturum flash'ında; yenileme formu yeniden göndermez, doğrudan açılırsa
  etkinlik sayfasına döner). Etkinlik sayfası ve liste `site` grubunda ve önbellekte kalır; içlerinde CSRF belirteci ve
  çerez yoktur (test). Form ve başarı sayfası `Cache-Control: no-store, private` taşır: tam sayfa önbelleğine
  (`web` grubunda zaten yok) ve service worker'a (no-store yanıtı saklamaz, K-B3-10) girmez; sayfalar `noindex`.
- Alternatif (formu önbellekli sayfaya JS ile yüklemek) reddedildi: JS'siz ziyaretçi başvuramazdı ve katı CSP altında
  ek uç nokta gerekirdi.

### K-D1-03 · Form kuralları ve sonuçları (TG-APP-15, TG-DB-07, TG-SEC-13/14/15, İG §4.7.2)
- **Alanlar** (Türkçe adlar): ad soyad (zorunlu), ülke kodu + cep telefonu (zorunlu; `App\Domain\Events\PhoneCountries`:
  libphonenumber bölgeleri, intl ile Türkçe adlar, Türkçe sıralı, "Sık kullanılanlar" Türkiye başta; numara seçilen
  bölgeye göre `PhoneNumber::parseMobile` ile okunur, "+49…" yazılırsa seçim önemsiz), e-posta ve şehir/ülke (isteğe
  bağlı), katılım notu (etkinlik ayarına göre zorunlu), devamlılık tercihi (yalnızca etkinlik sunuyorsa), açık rıza onay
  kutusu (zorunlu). Doğrulama `App\Http\Requests\EventRegistrationRequest`; telefon iletisi her zaman "Lütfen geçerli bir
  cep telefonu numarası girin." (TG §9.2 örnekleri ve sabit hat reddedilir).
- **Kayıt** `App\Support\Events\VisitorRegistrar::register()` → `App\Domain\Events\RegistrationResult`. Sıra: bal küpü →
  bot doğrulaması → form hâlâ açık mı → gösterilen onay metni sürümü hâlâ güncel mi → aynı etkinlik + numara ön denetimi
  → engelli numara → rıza (`ConsentRecorder`, başvuruyla aynı INSERT) → kayıt → otomatik onaylı etkinlikte
  `CapacityGuard::approve()`.
- **Mükerrer başvuru:** yeni kayıt açılmaz, formun üstünde "Bu etkinlik için katılım talebiniz zaten alınmıştır."
  Ön denetimi aynı anda geçen ikinci istek veritabanının benzersiz indeksine takılır (`UniqueConstraintViolationException`
  yakalanır, aynı ileti; test ikinci kaydı INSERT'ten hemen önce yazarak yarışı kurar). Bilinçli sonuç: ileti, numaranın bu
  etkinliğe kayıtlı olduğunu söyler (iş gereksinimi bunu istiyor).
- **Engelli numara:** kayıt "Reddedildi" açılır (karar notu: "Engellenenler listesindeki numara: talep otomatik
  reddedildi."), panelde görünür; ziyaretçiye normal "alındı" sayfası gösterilir (engellendiğini öğrenmez).
  **Bal küpü** (`web_sitesi`, ekran dışında, `aria-hidden`, `tabindex=-1`) doluysa kayıt açılmaz, yine "alındı" görünür;
  günlüğe yalnızca etkinlik kimliği yazılır.
- **Rıza (TG-SEC-14):** form, gösterdiği onay metni sürümünü gizli alanla geri gönderir; o arada yeni sürüm açıldıysa kayıt
  alınmaz ve güncel metin yeniden onaylatılır. Onay metnindeki "Aydınlatma Metni" ifadesi aydınlatma sayfasına (yeni
  sekmede) bağlantıdır (`ConsentNotice`). **Aydınlatma metni sayfası yayında değilse (veya onay metni yoksa) form açılmaz**
  ("Başvurular şu an alınamıyor.") ve panelde etkinlik formunda uyarı çıkar: kişisel veri aydınlatma yapılmadan toplanmaz
  (TG-SEC-15). Üretimde D0 tohumu sayfayı taslak açtığından Admin metni yayımlayana kadar formlar kapalıdır.
- **Sonuç iletileri:** "Katılım talebiniz alınmıştır." + "Talebiniz onaylandığında Zoom bağlantısı etkinlik öncesinde
  WhatsApp üzerinden size iletilecektir." (Zoom dışında "etkinlikle ilgili bilgilendirme"); otomatik onayda
  "…ve onaylanmıştır."; yarışta yer kalmadıysa "yedek listedesiniz". Kapalı form nedenleri D0'ın `RegistrationClosure`'ı.
- **Günlük (TG-SEC-13):** "Katılım talebi alındı." + etkinlik/başvuru kimliği, maskeli telefon, durum; ad ve e-posta yok.

### K-D1-04 · Bot doğrulaması: Cloudflare Turnstile; CSP eki yalnızca form sayfasında (TG-APP-15, TG-SEC-09, TG-SEC-16)
- `App\Support\Http\Turnstile`: sürücü `services.turnstile.driver` (`TURNSTILE_DRIVER`). `cloudflare`: formda Turnstile
  parçacığı, sunucuda `siteverify` (Http facade → dış istek izin listesi; `challenges.cloudflare.com` eklendi), 5 sn zaman
  aşımı; servis yanıt vermez, hata döner veya gizli anahtar yoksa talep **reddedilir** (botlara karşı güvenli taraf).
  `fake`: dış istek yok, formda gizli belirteç alanı; `Turnstile::FAKE_FAILING_TOKEN` dışındaki dolu belirteç geçer
  (senaryo "bot doğrulaması geçmeyen başvuru"). `APP_ENV=testing`'in varsayılanı `fake`'tir (Pest ve Cypress, TG-TST-06);
  **üretimde `fake` yok sayılır**. Üretim dışında anahtar verilmezse Cloudflare'in her zaman geçen test anahtarları
  (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`) kullanılır; üretimde `TURNSTILE_SITE_KEY` ve
  `TURNSTILE_SECRET_KEY` girilmelidir (`.env.example`'a yazıldı).
- **CSP:** `config/security.php` `csp.bot_challenge` (`script-src` ve `frame-src` `https://challenges.cloudflare.com`)
  yalnızca form sayfasına `App\Http\Middleware\AllowBotChallenge` ile EKLENİR (`ContentSecurityPolicy::forSite()`'a
  `$additions` parametresi; global `SecurityHeaders` var olan başlığı korur). Betik nonce'ludur; diğer sayfalarda
  üçüncü taraf kaynak yoktur (test). Sahte sürücüde politika değişmez.
- Turnstile parçacığının gerçek tarayıcıda CSP davranışı geliştirme ortamında (test anahtarlarıyla) denetlenmedi: senaryolar
  ve otomatik tarayıcı denetimi kural gereği Cloudflare'e istek göndermez (TG-TST-06). Canlıya almadan önce
  hazırlık ortamında bir kez denenmelidir (açık konu).

### K-D1-05 · Panel › Etkinlikler (İG §4.7.1, TG-APP-01..04, TG-APP-14, TG-CFG-09)
- `App\Filament\Resources\Events\EventResource` (içerik kiti, K-C0-04): yayın alanları, sürüm geçmişi (özel alanlar
  yalnızca "değişti" diye adıyla, değeri hiçbir yerde), önizleme, çöp kutusu, panel genel araması (`search_text`).
  Liste sekmeleri "Yaklaşan" / "Geçmiş (arşiv)" / "Tümü"; kolonlar tarih, mecra, hesaplanan etkinlik durumu, onaylı /
  kontenjan, bekleyen sayısı, yayın durumu. Zoom bilgisi hiçbir kolonda yok.
- **Form** mecraya göre açılır (YouTube: izleme bağlantısı; Zoom: başvuru zorunlu + gizli Zoom alanları; yüz yüze: yer
  zorunlu); asıl kurallar D0 modelinde, ihlal iletisi alanın altında (`MapsEventErrors`: modelin bütün anahtarları
  `data.*`'a). Varsayılan kontenjan ve onay biçimi ayarlardan. İptal bir anahtardır (`cancelled_at` = açıldığı an).
- **Zoom bilgileri:** "Katılımcılara özel bilgiler (sitede görünmez)" bölümü yalnızca etkinliği düzenleyebilen
  kullanıcıya (etkin Editör/Admin; `EventForm::canSeeJoinDetails`). Model alanları `#[Hidden]` olduğu için Filament formu
  doldururken bunları atlıyordu ve **kaydetme Zoom bilgilerini siliyordu**; `EditEvent::mutateFormDataBeforeFill` onları
  yalnızca yetkili kullanıcı için açıkça ekler (gerileme testi var).
- **"Sonraki haftaya kopyala"** (`App\Support\Events\EventCopier`): başlangıç varsayılan +7 gün, bitiş/başvuru anları aynı
  farkla kayar, kopya TASLAK, `copied_from_id` kaynağı gösterir; mecra, kontenjan, onay biçimi, Zoom bilgileri ve kapak
  kopyalanır; iptal ve başvurular kopyalanmaz.

### K-D1-06 · Başvurular: iş akışı, toplu onay, aktarma, elle kayıt, Engellenenler (İG §4.7.3, TG-APP-16, TG-SEC-13)
- **Tek tablo, iki yer:** `App\Filament\Resources\EventRegistrations\RegistrationTable` hem etkinliğin "Başvurular" ilişki
  yöneticisinde (`Events\RelationManagers\RegistrationsRelationManager`, özet satırı: onaylı/kontenjan, bekleyen, yedek …)
  hem genel `Başvurular` listesinde (etkinlik süzgeci; menüde bekleyen sayısı rozeti). Arama ad veya telefonla (her
  yazımla; Filament'in kelimeye bölmesi kapalı: `splitSearchTerms(false)`), süzgeçler durum, kaynak, devamlılık, rıza.
  Müdavim: adın altında "Daha önce N etkinliğe onaylandı" (katılımcının onay sayısı, bu başvuru hariç).
- **İşlemler** (`RegistrationActions`): "Onayla" ve toplu "Seçilenleri Onayla" YALNIZCA `CapacityGuard` ile; toplu onay
  etkinlik başına ayrı kilitle, başvuru sırasıyla; sonuç "N başvuru onaylandı · M başvuru yedek listeye alındı (kontenjan
  dolu)". İlişki yöneticisinde "Bekleyenlerin hepsini onayla" kısayolu (aynı yol). Reddet / Yedek listeye al / İptal et /
  Beklemeye al yalnızca durum makinesinin izin verdiği geçişte görünür (reddet/iptalde isteğe bağlı karar notu); toplu
  reddet/iptal geçişi olmayanları atlar ve sayar. Anonim başvuru değişmez. Silme yalnızca Admin (D0 policy).
- **Elle kayıt:** kaynak "Elle eklendi"; rıza yalnızca editör beyanı işaretlenirse (`ConsentMethod::Attested`), yoksa
  kişiye mesaj gitmez; "Hemen onayla" CapacityGuard ile. Aynı etkinlikte aynı numara ve engelli numara alanın altında
  reddedilir. Düzenlemede numara düzeltilebilir; başka başvurunun numarasına çevrilemez.
- **Aktarma** (`App\Support\Events\RegistrationTransfer`): seçilenler veya "Önceki haftadan aktar" (kaynak önerisi:
  kopyalandığı etkinlik, yoksa aynı serinin önceki etkinliği; kapsam: onaylılar / devam etmek isteyenler / ikisi). Hedefte
  yeni başvuru açılır (kaynak `transfer`, `transferred_from_id`); ad, telefon, e-posta, şehir, devamlılık kopyalanır, not
  kopyalanmaz; **rıza aynı sürüm, yöntem ve zamanla taşınır** (geri alınmışsa geri alınmış kalır): kişinin WhatsApp
  rızası etkinliğe değil kişiye/numaraya verilmiştir. Hedefte aynı numara, engelli numara ve anonim kayıt atlanır;
  "Aktarılanları onayla" CapacityGuard ile. Sonuç sayılarla bildirilir.
- **Engellenenler** (`BlockedNumberResource`): numara hangi biçimde yazılırsa yazılsın E.164; aynı numara ikinci kez
  eklenemez; tablo ve satır işlemi "Numarayı engelle" (isteğe bağlı başvuruyu da reddet).
- **Senaryo notu:** Filament'in satır seçim kutularında `data-test` kancası yok (TG-TST-04); toplu onay senaryosu aynı
  yolu kullanan "Bekleyenlerin hepsini onayla" ile koşar, satır seçimli "Seçilenleri Onayla" Pest'te sınanır.
- Başvurular ilişki yöneticisi tembel yüklenmez (`$isLazy = false`): etkinlik sayfasının asıl içeriğidir ve Filament'in
  tembel yüklemesi bölüm görünür alana kaydırılana kadar tabloyu çizmiyordu.

### K-D1-07 · Dışa aktarma: CSV/XLSX (TG-APP-16, TG-SEC-13)
- `App\Support\Events\RegistrationExport` (openspout, zaten bağımlılık; 200'lük parçalarla akış): Etkinlik, tarih
  (İstanbul), ad, telefon (+90 555 …), e-posta, şehir, not, devamlılık, durum, kaynak, başvuru/karar tarihi, karar notu,
  onaylandığı etkinlik sayısı, rıza sürümü/tarihi/geri alınma. Liste işlemi tablodaki süzgeç ve aramayla aynı kayıtları,
  toplu işlem seçilenleri aktarır. Dosya adı `basvurular-<etkinlik>-<gün>.csv|xlsx`.
- **Kim:** `EventRegistrationPolicy::export` (D0: Editör ve Admin; ikisi de TG-SEC-13'teki "yetkili panel kullanıcısı").
  Dosyada kişisel veri vardır; her dışa aktarma denetim kaydına `AuditAction::Export` ile yazılır (kim, ne zaman, kaç
  kayıt, biçim; değer yok). Zoom bilgisi dosyada yoktur.
- **CSV formül enjeksiyonu:** serbest metin hücreleri (ad, e-posta, şehir, not, karar notu, etkinlik adı) `= + - @` ile
  başlıyorsa `'` ile başlatılır; telefonu biz biçimlendirdiğimiz için "+90 …" olduğu gibi kalır. XLSX hücreleri metindir.
- `AuditAction`'a iki durum eklendi: `export` (Kişisel veri dışa aktarma), `anonymize` (Kişisel veri silme); denetim
  kaydı özetinde "Kapsam / Kayıt sayısı / Biçim" gösterilir (`AuditLogPresenter`).

### K-D1-08 · Katılımcılar ve onay metinleri: kişinin verisini dışa aktarma ve silme yalnızca Admin (TG-SEC-15)
- `ParticipantResource` ("Katılımcılar"): telefonla tanınan kişi, onaylandığı ve başvurduğu etkinlik sayısı, son
  etkinlik; görüntüleme sayfasında başvuruları. Editör ve Admin görür; genel aramaya kapalı.
- **"Verisini dışa aktar (JSON)"** (`ParticipantDataExport`): kişi, bütün başvuruları (etkinlik, durum, kaynak, not, karar,
  rıza sürümü + o sürümün METNİ + yöntem + zaman), engelleme kaydı; makinece okunur, Türkçe anahtarlar.
  **"Verisini sil"** = D0'ın `ParticipantAnonymizer::anonymize()` (geri alınamaz onaylı pencere). İkisi de yalnızca etkin
  Admin ve anonim olmayan kişi (`ParticipantPolicy::exportData/erase`), ikisi de denetim kaydına (`export` / `anonymize`).
- `ConsentTextResource` ("Onay Metinleri"): sürümler, aydınlatma sayfası ve sayfa sürümü, rıza veren başvuru sayısı;
  "Yeni sürüm aç" yalnızca Admin (`ConsentRecorder::publishText`). `ConsentText::registrations()` ilişkisi eklendi.

### K-D1-09 · Zamanlanmış anonimleştirme ve Etkinlik Ayarları (TG-SEC-15, İG §4.7.1)
- **Plan değişikliği:** anonimleştirme işi D3'ten D1'e alındı (katılımcı verisi mantığı burada; D3 yalnızca özet ekranda
  gösterir). `routes/console.php`: `Schedule::call(ParticipantAnonymizer::anonymizeDue)` adı `participant-anonymization`,
  her gece 03:15 İstanbul, `withoutOverlapping`; süreç başlatmaz (TG-ARC-01). Süre `participants.anonymize_after_months`
  (en az 1), kişinin başvurduğu SON etkinliğin başlangıcından sayılır; ikinci çalışma hiçbir şey değiştirmez. Günlüğe
  yalnızca sayı yazılır; katılımcı satırının güncellenmesi denetim kaydına alan adlarıyla (sistem kullanıcısı) düşer.
- `EventSettingsPage` ("Etkinlik Ayarları"): boş liste metni, bilgilendirme kartı, varsayılan kontenjan ve onay (Editör
  ve Admin); aydınlatma metni sayfası ve saklama süresi (yalnızca Admin; Editör için alan kilitli ve kayıtta yok sayılır).
  Kayıt değişen anahtarları denetim kaydına yazar ve `PageCache::bump()` yapar. Yeni ayar anahtarı yok (D0 `EventSettings`).

### K-D1-10 · D2 için genişletme noktaları (WhatsApp)
- `App\Filament\Resources\Events\EventPanelExtensions` (kapsayıcıda tekil, `#[Singleton]`): D2 kendi servis
  sağlayıcısının `boot()`'unda kaydeder, D1 dosyalarına dokunmaz:
  `relationManager(MessageDeliveriesRelationManager::class)` (etkinlik düzenleme sayfası; öneri:
  `App\Filament\Resources\Events\RelationManagers\MessageDeliveriesRelationManager`), `eventHeaderActions('whatsapp', fn)`
  (ör. "Zoom bağlantısını gönder", "Gönderilmeyenlere gönder"), `registrationRecordActions` ("Yeniden gönder"),
  `registrationBulkActions` ("Seçilenlere gönder"), `registrationColumns` (iletim durumu), `registrationFilters`
  ("İletilemedi"). Kayıtlar anahtarlıdır (ikinci kayıt öncekinin yerine geçer). Alıcı listesi için `MessagingGate`,
  Zoom bilgisi için `Event::zoomAccess()` (D0).
- Menü sırası D2'ye yer bırakır: Etkinlikler 10, Başvurular 20, Katılımcılar 30, Engellenenler 40, (Mesaj Şablonları 50),
  Onay Metinleri 60, Etkinlik Ayarları 70.

### K-D1-11 · Ortak dosya değişiklikleri
- `config/services.php` (Turnstile, `challenges.cloudflare.com` izin listesinde), `config/security.php`
  (`csp.bot_challenge`), `app/Support/Csp/ContentSecurityPolicy.php` (`forSite(..., $additions)`), `.env.example`
  (Turnstile anahtarları), `routes/console.php` (anonimleştirme), `app/Domain/Audit/AuditAction.php` (+`export`,
  `anonymize`) ve `tests/Unit/Audit/AuditActionTest.php`, `app/Filament/Resources/AuditLogs/AuditLogPresenter.php`
  (özet: kapsam, sayı, biçim), `app/Support/Site/Sitemap.php`, `database/seeders/Modules/SiteShellSeeder.php`
  (`/etkinlikler` rota öğesi, yan menüde `match_paths`), `resources/css/site-extra.css` ve `resources/js/site.js`
  (modül yuvası), `app/Models/ConsentText.php` (`registrations()`), testler: `tests/Feature/Integration/{LegacyUrlsTest,
  SitemapTest}.php`, `tests/Feature/Altyapi/PanelGlobalSearchTest.php` (yeni kaynakların genel arama kararı ve
  "Etkinlikler" grubu), `tests/Browser/csp-probe.mjs` (yeni sayfalar), `tests/senaryolar/README.md`,
  `docs/uygulama-plani.md` §3 ve §7.
- composer/npm bağımlılığı, migration, `bootstrap/*`, `AdminPanelProvider`, `NavigationGroup` değişmedi.
- `tests/Browser/csp-probe.mjs` tarayıcıyı `protocolTimeout: PROBE_TIMEOUT × 2` ile açar: yük altındaki Docker'da
  `Page.navigate` Puppeteer'ın 180 sn'lik varsayılanını aşıp betiği düşürüyordu. `tests/Feature/Site/SiteShellSeederTest.php`
  `/etkinlikler` öğesinin artık rotaya çevrildiğini bekler.
## D2 – WhatsApp Business mesajlaşma (25-11-2026)

Şablonlar, alıcı başına kuyruklu gönderim, zamanlanmış gönderim, imzalı webhook ile iletim takibi, panel ekranları ve
uçtan uca çalışan taklit (TG-APP-17, TG-APP-18, TG-SEC-13/14/16, TG-DB-08, TG-CFG-09/10; İG §4.7.4–4.7.5, §6).
Migration bloğu `2026_11_25_090000`–`090030` (plan §5).

### K-D2-01 · Tablolar
- **`message_templates`** (`…090000`): `label` (panel adı), `name` + `language` (Meta'daki onaylı şablon; birlikte
  benzersiz), `category` (UTILITY/MARKETING/AUTHENTICATION), `type` (amaç: `approval` Başvuru Onayı, `zoom_link` Zoom
  Bağlantısı, `reminder` Hatırlatma, `schedule_change` Saat Değişikliği, `cancellation` İptal Bildirimi — İG §4.7.4'teki
  üç durum, hatırlatma/saat değişikliği/iptal ayrıştırıldı), `variables` ({{1}}, {{2}} … sırasıyla
  `App\Domain\WhatsApp\TemplateVariable`: ad soyad, etkinlik adı, tarih, saat, yer, Zoom bağlantısı/kimliği/şifresi,
  katılım notu, iptal açıklaması), `body` (onaylı metnin kopyası; yalnızca önizleme, Meta'ya gitmez), `is_active`.
  Model kayıtta Meta kurallarını uygular (ad küçük harf/rakam/alt çizgi, dil kodu, yer tutucu sayısı = değişken sayısı).
- **`message_sends`** (`…090010`): gönderim emri — hemen veya zamanlanmış; `audience` (`approved`, `unsent`, `failed`,
  `selected` + `registration_ids`), `resend`, `offset_minutes` (etkinlikten N dk önce) veya `scheduled_for`, durum
  (`scheduled`/`dispatched`/`cancelled`), kuyruğa alınan/atlanan sayıları ve atlanma nedenleri. Kişisel veri yok.
- **`message_deliveries`** (`…090020`): kişi başına deneme. **UNIQUE (`event_registration_id`, `template_type`,
  `attempt_group`)** (TG-DB-08). Durumlar `pending` Bekliyor, `queued` Sırada, `sent` Gönderildi, `delivered` İletildi,
  `read` Okundu, `failed` İletilemedi (TG-APP-18 "hata"; İG'deki "İletilemedi / Hata" etiketi) ve her geçişin zamanı,
  `error_code`/`error_title`/`error_detail`, `wamid` (benzersiz), `attempts`, `claimed_at`, `next_attempt_at`. Mesaj metni
  ve şablon değerleri (Zoom bağlantısı dahil) SAKLANMAZ; alıcı yalnızca maskeli (`+90********01`).
- **`webhook_events`** (`…090030`): işlenen durum bildirimleri; `event_key` = sha256(wamid, durum, hata kodu) benzersiz.
  Ham gövde ve numara saklanmaz; 90 gün sonra zamanlayıcıyla silinir.
- Etkinlik/başvuru modellerine (D0) ilişki eklenmedi: sorgular `App\Support\WhatsApp\EventMessaging`'de, ilişki
  yöneticisi ilişkiyi kendisi kurar (D1 ile çakışma olmasın).

### K-D2-02 · Ayarlar ve gizli bilgiler (TG-CFG-09, İG §6)
- Okuyucu tek: `App\Support\WhatsApp\WhatsAppConfig`. Öncelik: panelde girilen ayar (D0'ın `whatsapp.*` anahtarları;
  erişim anahtarı, uygulama sırrı, webhook doğrulama anahtarı şifreli satır) → ortam değişkeni yedeği
  (`config/services.php` `whatsapp`: `WHATSAPP_PHONE_NUMBER_ID`, `…_BUSINESS_ACCOUNT_ID`, `…_ACCESS_TOKEN`,
  `…_APP_SECRET`, `…_WEBHOOK_VERIFY_TOKEN`, `…_GRAPH_BASE_URL`; TG §4 tablosu "sunucudaki .env") → ortama göre varsayılan.
  `.env.example` sahte değerleri taklidin sırrıyla aynıdır (gitleaks izin listesindeki `sahte-` biçimi).
- **Site › WhatsApp Ayarları** (`App\Filament\Pages\WhatsAppSettingsPage`, `/panel/whatsapp-ayarlari`): yalnızca etkin
  Admin (ayar ekranları gibi, plan §4.9). Gizli alanlar hiçbir zaman geri gösterilmez: boş bırakılırsa korunur, yalnızca
  son 4 karakter ve kaynağı (panel/ortam) görünür. Gönderim anahtarı (varsayılan kapalı, TG §12 ücret notu), hız ve
  geri çekilme ayarları, Meta'ya girilecek webhook adresi, "Bağlantıyı sına" (Graph API'den numara bilgisi; mesaj
  göndermez, ücretsiz). Denetim kaydına yalnızca değişen anahtar adları yazılır.

### K-D2-03 · Dış adresler ortama göre (TG-SEC-16, TG-CFG-10)
- `outbound_allowlist`'e `WhatsAppSettings::outboundHostsFor(APP_ENV)` eklenir: **production** yalnızca
  `graph.facebook.com`; **local/testing** yalnızca taklit `http://whatsapp-mock:8090`; **staging ve diğerleri hiçbiri**.
  Böylece hazırlık ortamı ayar yanlışlıkla Meta'yı gösterse bile gerçek numaraya mesaj gönderemez (istek
  `OutboundRequestBlocked` ile hiç çıkmaz; teslimat "Dış istek engellendi" ile İletilemedi olur). Hazırlıkta bir taklit
  kullanılacaksa adresi `OUTBOUND_ALLOWLIST_EXTRA` ile verilir. İstemci (`WhatsAppClient`) yalnızca `Http` facade'ını
  kullanır (mimari test `tests/Arch/WhatsAppPrivacyTest.php`).

### K-D2-04 · Gönderim emri, alıcılar ve mükerrerlik (TG-APP-17, TG-DB-08, İG §4.7.4)
- `App\Support\WhatsApp\MessageDispatcher`: `sendNow()`, `schedule()`, `cancel()`, `dispatch()`. Başlatılamayan gönderim
  `App\Exceptions\SendingBlocked` (Türkçe neden; Laravel ön ayarı istisnaları `App\Exceptions`'ta ister). Alıcılar gönderim
  ANINDA etkinliğin onaylı başvurularıdır (zamanlanmışta o an onaylı olanlar). Her alıcı `MessagingGate::reasonsFor()`'tan
  geçer (D0; rıza yok/geri alınmış, engelli, anonim, numara yok → atlanır, neden emrin özetinde ve panel bildiriminde).
- Mükerrerlik: bu türden mesajı almış kişi atlanır ("daha önce gönderilmiş"); son denemesi "İletilemedi" olan kişi
  "Gönderilmeyenlere"de atlanır ve "İletilemeyenlere Yeniden Gönder" ile yeni deneme grubu alır. Bilinçli "Yeniden
  Gönder" (satır, seçilenler veya "daha önce alanlara da" seçeneği) bir sonraki grubu açar. Satır benzersiz indeksle
  açılır; yarışta (çift tıklama, zamanlanmış + elle) ikinci satır `UniqueConstraintViolationException` ile düşer ve
  atlanır. Gönderim kapalıyken "Bekliyor"a dönen satır yeni satır açılmadan yeniden kuyruğa alınır.
- Her alıcı ayrı kuyruk işidir (`App\Jobs\SendWhatsAppMessage`). Emir "Zamanlandı"dan atomik olarak alınır: aynı emir
  iki kez kuyruğa verilemez. Anı geldiğinde etkinlik iptal edilmiş (iptal bildirimi hariç), sona ermiş, Zoom bağlantısı
  kaldırılmış veya şablon kullanımdan kalkmışsa emir gerekçesiyle iptal olur.
- **Zamanlama:** "etkinlikten N dakika önce" emri anını her seferinde etkinliğin GÜNCEL başlangıcından hesaplar
  (`MessageSend::due` kapsamı `DATE_SUB(events.starts_at, …)`): editör saati değiştirirse gönderim de kayar; D0'ın
  modeline kanca eklenmedi. Zamanlayıcı (`routes/console.php`) her dakika `ScheduledSends::dispatchDue()` (kuyruk
  işinden ÖNCE tanımlı; aynı çalışmada boşalır) ve günde bir webhook kayıtlarını budar; ikisi de `Schedule::call`.
  Gönderim kapalıyken anı gelen emirler bekler, kaybolmaz.

### K-D2-05 · Gönderim işi: en çok bir kez, hız sınırı, geri çekilme (TG-APP-17)
- `App\Support\WhatsApp\DeliverySender::send()` gönderimden HEMEN önce yeniden denetler: genel anahtar (kapalıysa
  satır "Bekliyor" olur ve Meta'ya gidilmez), ayarlar, `MessagingGate::reason()`, başvurunun hâlâ onaylı olması,
  etkinlik (silinmemiş, iptal kuralı, Zoom bağlantısı — yalnızca `Event::zoomAccess()`), şablon.
- **Hız sınırı:** `whatsapp.rate_per_minute` (telefon kimliği başına, `RateLimiter`); aşılınca iş deneme sayılmadan
  kuyruğa geri bırakılır.
- **En çok bir kez:** satır "Sırada" değilse iş hiçbir şey yapmaz (yinelenen iş). İstekten hemen önce `claimed_at`
  atomik yazılır; sahiplenilmiş ama sonuçlanmamış satır (süreç istek sırasında çöktü) yeniden GÖNDERİLMEZ, "Yanıt
  alınamadı; mesaj gitmiş olabilir" ile İletilemedi olur (editör isterse "Yeniden Gönder"). Aynı ilke bağlantı
  zaman aşımında: bağlantı kurulamadıysa (cURL 6/7, "Connection timed out") yeniden denenir; istek gittikten sonra
  yanıt beklenirken zaman aşımı yeniden denenmez. Gerekçe: iki kez gitmesi, gitmemesinden kötüdür; Meta'nın
  idempotentlik anahtarı yoktur. Meta'ya `biz_opaque_callback_data` = `delivery:{id}` gönderilir; böyle bir durumda da
  sonraki webhook satırı bulur ve durumu düzeltir.
- **Yeniden deneme:** yalnızca hız sınırı (130429, 131056, 80007, 4, 17, 131048; HTTP 429) ve geçici hatalar (1, 2,
  131000, 5xx, bağlantı kurulamadı). Bekleme `whatsapp.backoff_seconds` dizisi (60, 300, 900, 3600; son değer tekrar),
  Meta `Retry-After` verdiyse ve uzunsa o, 131056'da en az 60 sn, en çok 1 gün; `whatsapp.max_attempts` (5) dolunca
  İletilemedi. Kalıcı hatalar (131026, 132xxx, 190 …) hemen İletilemedi, Türkçe neden + kod + maskeli Meta ayrıntısı.
  Ayar hataları (190, 10, 200, 401 …) numarasız uyarı günlüğü yazar.
- **Kuyruk ve 50 saniye:** iş asla uyumaz; bekleme `release($saniye)` ile yapılır, zamanlayıcının 50 saniyelik kuyruk
  bütçesi (K-AD-01) tükenmez. Deneme sayısı kuyruğun değil satırın işidir: iş `$tries = 0` + `retryUntil()` (1 gün),
  beklenmedik istisna en çok 3 (`maxExceptions`); iş tükenirse `failed()` satırı İletilemedi yapar. HTTP zaman aşımı
  15 sn, bağlantı 5 sn; iş zaman aşımı 40 sn.

### K-D2-06 · Webhook (TG-APP-18, TG-SEC-16, TG-SEC-07)
- `GET /whatsapp/webhook`: `hub.mode=subscribe` + `hub.verify_token` (ayardaki anahtarla `hash_equals`) → `hub.challenge`
  düz metin; aksi 403. PHP sorgu dizesindeki noktayı alt çizgiye çevirdiği için `hub_mode` okunur.
- `POST /whatsapp/webhook`: `site` grubunda (oturum, çerez, CSRF yok; K-B1-11'deki gibi CSRF istisna listesi BOŞ kalır),
  rota ara katmanı `App\Http\Middleware\VerifyWhatsAppSignature` gövde işlenmeden önce `X-Hub-Signature-256`'yı HAM
  gövde üzerinden uygulama sırrıyla doğrular (`hash_equals`); sır yoksa her istek 403; 1 MB üstü gövde imzasız 413.
  Denetleyici yalnızca doğrulanmış ham gövdeyi çözer (Laravel'in giriş temizleyicilerinin değiştirdiği JSON çantasını
  değil). Yanıtlar `no-store`; GET sorgu dizesi, POST yöntem nedeniyle tam sayfa önbelleğine girmez. Hız sınırı
  `whatsapp-webhook` IP başına 600/dk (`SecurityServiceProvider::RATE_LIMITS`).
- `App\Support\WhatsApp\WebhookProcessor`: her durum bildirimi `webhook_events`'e benzersiz anahtarla yazılır; tekrar
  gelen bildirim hiçbir şey değiştirmez. Eşleştirme wamid, yoksa `biz_opaque_callback_data` ile (webhook gönderim
  yanıtından önce gelebilir); hiçbiri tutmazsa "eşleşmedi" saklanır ve wamid kaydedilince `reconcile()` ile uygulanır.
  Satır `FOR UPDATE` ile kilitlenir. **Sıra:** `DeliveryStatus::afterWebhook()` — durum hiçbir zaman geri gitmez
  (okundu ← gecikmiş iletildi yok sayılır, eksik zaman damgası doldurulur); "failed" yalnızca iletim kanıtı yokken
  uygulanır, sonradan gelen "delivered/read" kanıtı kazanır. Gelen kullanıcı mesajları (`messages`) işlenmez,
  saklanmaz; bilinmeyen durumlar `ignored` kaydedilir; bilinmeyen gövde de 200 alır (Meta yeniden göndermesin).

### K-D2-07 · Yetkiler (TG-APP-01; plan §4.9)
- **Mesaj Şablonları:** etkin Editör görür (gönderirken seçer, önizler); ekleme/düzenleme/silme yalnızca etkin Admin
  (`MessageTemplatePolicy`). Gerekçe: şablon Meta'daki onaylı adla birebir eşleşmeli, her mesaj ücretlidir; TG §12
  "Meta şablon onayları Admin'in sorumluluğunda", İG §6 "varsayılan WhatsApp bildirim şablonları genel ayarlardan".
- **Gönderim** (`MessageSendPolicy`): etkin Editör ve Admin gönderir, zamanlar, zamanlanmışı iptal eder (başvuru
  yönetiminin parçası). **İletim kayıtları** (`MessageDeliveryPolicy`): görüntüleme Editör+Admin; panelden yazma yok.
  Numarayı düzeltme ayrıca D0'ın `EventRegistrationPolicy::update`'ini ister.
- **WhatsApp Ayarları:** yalnızca etkin Admin.

### K-D2-08 · Kişisel veri ve Zoom gizliliği (TG-APP-14, TG-SEC-13, TG-SEC-15)
- Zoom bilgisi yalnızca WhatsApp mesajında ve yalnızca `Event::zoomAccess()` ile okunur (`TemplateValues`); mimari test
  WhatsApp kodunda Zoom kolonlarına doğrudan erişimi yasaklar. Değerler veritabanına ve günlüğe yazılmaz; panel önizlemesi
  yalnızca yetkili kullanıcıya.
- `App\Listeners\ScrubMessageDeliveries` (`ParticipantAnonymized`, olay keşfiyle bağlı): kişinin gönderim satırlarındaki
  maskeli numara ve Meta hata ayrıntısı silinir; durumlar ve özet sayıları kalır.
- Meta hata metinleri `PhoneMasker::maskText` ile maskelenir; webhook'ta `recipient_id` hiç saklanmaz.

### K-D2-09 · Panel ekranları ve D1'e bağlanacak parçalar (İG §4.7.4–4.7.5)
- **Etkinlikler › WhatsApp Gönderimi** (`App\Filament\Pages\EventMessagesPage`, `/panel/whatsapp-gonderimi?etkinlik={id}&tur=zoom_link&durum=failed`):
  plan §6 menüsünde yoktu; D1'in ekranlarını görmeden uçtan uca çalışabilmek ve etkinlik seçerek tek yerden izlemek
  için Etkinlikler grubuna eklendi. Etkinlik + mesaj amacı + WhatsApp durumu seçimi; **Etkinlik özeti** (toplam başvuru,
  onaylanan, iletilen, iletilemeyen, sonucu beklenen, henüz gönderilmeyen — kişi başına son deneme); "Tüm Onaylılara
  Gönder" (şimdi / etkinlikten N dk önce / belirli an; ilk onaylı için önizleme), "Gönderilmeyenlere Gönder",
  "İletilemeyenlere Yeniden Gönder", "Zamanlanmışı İptal Et"; katılımcı listesinde son durum ve neden, satırda önizleme,
  "Yeniden Gönder", "Numarayı düzelt ve gönder" (yalnızca son denemesi İletilemedi olana), toplu "Seçilenlere Gönder".
- **Canlıya yakın izleme:** sonucu beklenen (sırada/gönderildi) mesaj varken liste 5 sn'de bir yenilenir, ama yalnızca
  son kullanıcı işleminden sonraki 3 dakika içinde. Gerekçe: K-B1-05/K-C0-07 — açık bırakılan sekme oturumu canlı
  tutmamalı; sınırsız yoklama 30 dakikalık hareketsizlik kuralını delerdi. "Yenile" düğmesi pencereyi yeniler.
- **D1 entegrasyonu (entegrasyon ajanı bağlar; D2 D1'in koduna dokunmadı):**
  1. `EventResource::getRelations()`: `App\Filament\WhatsApp\RelationManagers\MessageDeliveriesRelationManager::class`
     (etkinliğin bütün mesaj denemeleri; Event modelinde ilişki yöntemi gerekmez).
  2. `EditEvent::getHeaderActions()`: `App\Filament\WhatsApp\WhatsAppActions::openEventMessages()` (gönderim ekranına
     `?etkinlik={id}` ile gider).
  3. Başvuru tablosu (D1'in registrations ekranı/ilişki yöneticisi):
     `->modifyQueryUsing(fn ($q) => EventMessaging::withLatestDelivery($q, TemplateType::ZoomLink))`, kolonlar
     `WhatsAppColumns::status()`, `WhatsAppColumns::reason()`, isteğe `updatedAt()`; süzgeç
     `WhatsAppColumns::filter(TemplateType::ZoomLink)` ("İletilemedi" tek tıkla); satır işlemleri
     `WhatsAppActions::preview()`, `::resend()`, `::fixPhone()`; toplu işlem `WhatsAppActions::sendSelected()`.
  4. Başvuru otomatik/elle onaylandığında "Başvuru Onayı" şablonunun kendiliğinden gönderilmesi YAPILMADI (İG "isteğe
     bağlı"); editör onay şablonunu seçilenlere/gönderilmeyenlere gönderir. İstenirse D1 onaydan sonra
     `MessageDispatcher::sendNow($event, $template, SendAudience::Selected, [$id])` çağırabilir.
- **D3 özet kartı** ("yaklaşan Zoom dersinin WhatsApp bağlantı gönderim durumu", İG §3):
  `app(EventMessaging::class)->summary($event, TemplateType::ZoomLink)` → `delivered()`, `failed()`, `notSent()`,
  `inProgress()`, `deliveryRate()`.

### K-D2-10 · WhatsApp taklidi uçtan uca (TG-TST-06, TG-CFG-10)
- `docker/whatsapp-mock/server.mjs` (bağımlılıksız): şablon gönderimini kabul eder, Graph biçiminde wamid döner, sonra
  `WEBHOOK_URL`'e `APP_SECRET` ile imzalı `sent → delivered → read` bildirimleri yollar (`biz_opaque_callback_data`
  geri gelir). Hata benzetimi alıcının son rakamına göre: …7 ilk denemede 131056 (HTTP 400), …8 ilk denemede 130429
  (HTTP 429 + Retry-After), …9 kabul + "failed" 131026. `GET /{sürüm}/{telefon}` "Bağlantıyı sına"; `/_mock/messages`,
  `/_mock/webhooks`, `POST /_mock/ayarlar` (adres/sır/gecikme çalışırken değiştirilebilir).
- `docker-compose.yml`: taklit `http://app/whatsapp/webhook`'a, `.env`'deki `WHATSAPP_APP_SECRET` (varsayılan sahte sır)
  ile imzalar. **Geliştirme ortamı notu:** çalışan taklit konteyneri eski sürümü çalıştırır; `docker compose up -d
  whatsapp-mock` ile yenilenir ve uygulamanın `.env`'ine `.env.example`'daki `WHATSAPP_*` satırları eklenmelidir.
- `Database\Seeders\Modules\WhatsAppSeeder`: YALNIZCA yerelde dört örnek şablon (`zoom_baglantisi`, `basvuru_onayi`,
  `etkinlik_hatirlatma`, `etkinlik_iptal`; idempotent). Gönderim anahtarı açılmaz. Üretimde/hazırlıkta şablonu Admin,
  Meta'da onaylanan adla girer (uydurma ad Meta'da 132001 ile düşer).
- **Geliştirme ortamında gerçek tarayıcı denemesi (:8082)** sırasında görüldü: aynı worktree'yi bağlayan çalışan bir
  Apache konteyneri varken yeni PHP konteynerleri (kuyruk işçisi, artisan) Docker Desktop dosya paylaşımında
  takılabiliyor (`request_wait_answer`); kuyruğu aynı konteynerde (`docker exec … php artisan queue:work`) boşaltmak
  sorunu aşar. Uygulamayla ilgisi yoktur; senaryo koşumları etkilenmedi.
- `bin/senaryo` artık her koşumda bu worktree'nin taklidini ayrı konteynerde (`aykuttosun-senaryo-mock-<dizin>`)
  çalıştırır; uygulamaya adresini (`WHATSAPP_GRAPH_BASE_URL`, `OUTBOUND_ALLOWLIST_EXTRA`) ve sırrını, Cypress'e
  `CYPRESS_WHATSAPP_TAKLIT`'i verir. Paylaşılan geliştirme taklidi kullanılmaz (paralel worktree'ler birbirini bozmaz).
- Senaryolar: `tests/senaryolar/whatsapp/gonderim.feature` (`@panel @whatsapp`; tohum `whatsapp`) — kişiye özel mesaj ve
  "Okundu"nun panelde görünmesi, sonradan onaylanana tekil gönderim, "İletilemedi" süzgeci ve neden, rızasız kişiye
  gönderilmemesi. Zamanlanmış gönderim ve geri çekilme Pest'te (`tests/Feature/WhatsApp/*`).

### K-D2-11 · Ortak dosya değişiklikleri
- `config/services.php` (`whatsapp` ortam yedekleri, izin listesine `outboundHostsFor`), `.env.example` (`WHATSAPP_*`),
  `routes/console.php` (iki `Schedule::call`), `app/Providers/SecurityServiceProvider.php` (`whatsapp-webhook` hız
  sınırı), `app/Domain/WhatsApp/WhatsAppSettings.php` (D0; `META_GRAPH_HOST`, `outboundHostsFor()`),
  `app/Filament/Resources/AuditLogs/AuditLogPresenter.php` (Mesaj şablonu), `app/Exceptions/SendingBlocked.php` (yeni), `docker-compose.yml` (taklit ortamı),
  `bin/senaryo` (taklit konteyneri), `docs/uygulama-plani.md` §3, `tests/senaryolar/README.md` (data-test adları, tohum).
- composer/npm bağımlılığı, `bootstrap/*`, `AdminPanelProvider`, `NavigationGroup` değişmedi (kaynak ve sayfalar keşifle
  kaydolur; dinleyici olay keşfiyle).

## D3 – Operasyon: istatistik, yedek, çöp kutusu, önbellek ayarı, arama sınırı, özet (25-11-2026)

### K-D3-01 · Okunma sayacı: önbellekten sunulan sayfada da, yanıt gönderildikten sonra (TG-APP-25, plan §4.7)
- **Yer:** `App\Http\Middleware\CountPageView`, `site` grubunda `RedirectTrailingSlash`'ten sonra, `CachePublicPage`'in
  **önünde** (`bootstrap/app.php`). HIT yanıtları rota ara katmanlarından önce döner ama grup ara katmanından sonra;
  sayaç bu yüzden grubun içinde ve önbelleğin dışındadır (test denetler).
- **Sayma `terminate()`'te:** yanıt gönderildikten sonra (PHP-FPM/LiteSpeed'de bağlantı kapanmış olur) tek bir
  `INSERT … ON DUPLICATE KEY UPDATE views = views + 1` (`ContentStatsRecorder`). Tampon (önbellekte biriktirip
  zamanlayıcıyla boşaltma) seçilmedi: dosya önbelleğinde artırma süreçler arasında kilit ister, cache:clear sayıları
  siler ve paylaşımlı sunucuda ek bir zamanlanmış iş getirir; upsert eşzamanlı isteklerde kayıpsızdır ve ziyaretçinin
  beklediği süreye eklenmez. Sayaç hatası `rescue(report: false)` ile yutulur (ziyaretçi etkilenmez, günlük şişmez).
- **Ne sayılır:** yalnızca içerik sayfaları (`PageViewSubjects`: `site.makale|deneme|siir|risale|sohbet|sayfa|etkinlik`
  `{slug}`, sistem sayfaları biyografi/iletişim/uygulama); listeler, ana sayfa, arama sayılmaz. GET + 200 + `text/html`.
  Kısa ad → kimlik eşlemesi varsayılan önbellekte PageCache sürümüyle anahtarlanır: HIT isteğinde veritabanına yalnızca
  sayaç yazılır. D1'in `site.etkinlik` rotası haritada hazırdır; `{slug}`'lı her yeni site rotası haritaya eklenmezse
  `PageViewCountingTest` kırmızı olur.
- **Gizlilik:** IP, çerez, kullanıcı aracısı saklanmaz; kullanıcı aracısı yalnızca bot ayıklaması için okunur
  (`App\Domain\Statistics\BotDetector`: boş/kısa, `Mozilla/`/`Opera/` ile başlamayan, bot/önizleyici/otomasyon
  sözcüğü taşıyan; `Sec-Purpose: prefetch|prerender` ve benzerleri). HeadlessChrome ve Lighthouse sayılmaz.
- **Ölçüm** K-D3-08'de. Sayılan yanıta `Content-Length` yazılır: Apache mod_php'de (yerel Docker) PHP süreci sayacı
  yazarken bağlantı açık kalır, gövde uzunluğu bilinince istemci yanıtı son baytta tamamlanmış sayar. PHP-FPM ve
  LiteSpeed (Hostinger) bağlantıyı `terminate`'ten önce zaten kapatır.

### K-D3-02 · Tek istatistik tablosu `content_stats_daily`; dinleme sayacı taşındı (TG §5, K-C0-03)
- TG §5'in tablo adıyla `content_stats_daily(content_type, content_id, day, views, listens)`, `unique(type, id, day)`,
  gün İstanbul günüdür. `ListenCounter::increment()` artık `ContentStatsRecorder::recordListen()`'i çağırır; rota,
  hız sınırı, 204 davranışı değişmedi. `App\Models\ListenCount` kaldırıldı, yerine `App\Models\ContentStat`.
- Migration (`2026_11_25_100000`) `listen_counts` satırlarını `listens` kolonuna kopyalar. **`listen_counts` tablosu
  silinmedi** (TG-DB-02: git pull ile migrate arasında eski kod ona yazabilir); bir sonraki sürümde ayrı bir
  migration'la kaldırılmalıdır (açık iş).
- Kalıcı silinen içeriğin satırları kalır (toplam sayılardır, kişisel veri değildir); ekranda "Silinmiş içerik".

### K-D3-03 · Çöp Kutusu (İG §3, TG-DB-10, plan §6)
- **Kapsam:** `ContentType`'ın `SoftDeletes` kullanan bütün modelleri + Medya, tek listede (`App\Support\Trash\TrashBin`,
  ekran `App\Filament\Pages\Trash`, `/panel/cop-kutusu`). Liste tür başına tek sorguyla yalnızca ad kolonlarını
  okur (`RecordLabels::COLUMNS`; eser gövdesi okunmaz), en son silinen önce; tür süzgeci, ada göre arama (Türkçe
  normalleştirme + `Str::ascii`: veritabanı karşılaştırması gibi ş/s, ı/i farkı yok sayılır).
- **Yetki (plan §4.9):** ekran Editör ve Admin'e açık (çöp kutusu Editör'e kapalı alanlar arasında değildir; zaten
  her tablonun "Silinenler" süzgecinden geri yükleyebiliyordu). Her işlem kaydın kendi policy'sinden geçer: geri
  yükleme `restore` (Editör + Admin), kalıcı silme `forceDelete` (yalnızca Admin; sistem sayfası, eseri olan seri
  policy'de kapalı). Saklama süresi yalnızca Admin.
- **Kalıcı silme her zaman model üzerinden** (`forceDelete()`): olaylar çalışır — medya bağları kalkar (HasMedia),
  medya dosyaları ve varyantları diskten silinir (K-B2-01), denetim kaydına "Kalıcı silme" düşer (zamanlayıcıda
  kullanıcı "Sistem"). Modül kuralı ihlali (`MediaInUse`, `SystemPageProtected`, `deleting` false) kaydı atlatır ve
  Türkçe bildirilir; veritabanı hatasının iletisi gösterilmez.
- **Sürüm geçmişi silinmez:** TG-DB-09 "uygulama revisions tablosunda silme yapmaz" TG-DB-10'dan sonra da geçerlidir;
  kalıcı silinen kaydın sürümleri sahipsiz kalır (görev metnindeki "revisions … as appropriate" bu yüzden boş).
- **Otomatik temizlik:** `trash-purge` (`routes/console.php`), saatte bir (`:30`), `Schedule::call`; ayardaki gün
  (`trash.retention_days`, 1–365, varsayılan 30; `OperationSettings`) dolan kayıtlar silinir. Sıra: diğer türler →
  külliyat serisi → medya (eser seriden, içerik medyadan önce). Süreç bütçesi (`BackupScheduler::deadline()`) dolarsa
  durur, kalanı sonraki saatte.

### K-D3-04 · Yedek: tek .tar, dakikalık adımlar, dosya sistemi kaydı (TG-DB-11)
- **Biçim:** `app-data/backups/aykuttosun-yedek-YYYY-AA-GG-SSddss.tar` (İstanbul saati) — ustar arşivi:
  `veritabani.sql.gz` (ifsnop/mysqldump-php, gzip, tek tutarlı anlık görüntü, `LOCK TABLES` yazılmaz — TG-CFG-07'deki
  kullanıcı yetkileriyle geri yüklenebilir —, `DROP TABLE IF EXISTS`; `sessions`, `cache`, `jobs` … yalnızca yapı),
  `medya/<yol>` (medya diskinin bütün dosyaları; `.htaccess` gibi gizli dosyalar hariç), `manifest.json` (biçim, tablo
  satır sayıları, medya sayısı/boyutu, sürüm). Yanında `<ad>.json` bilgi dosyası (son indirme dahil) ve genel
  `durum.json` (son indirme, son zamanlanmış gün, son sonuç). **Liste dosya sistemindedir, tabloda değil:** veritabanı
  yedekten geri yüklenince yedek listesi ve indirme kaydı bozulmaz.
- **Neden ZipArchive değil:** libzip her `close()`'da arşivin tamamını yeniden yazar (adımlara bölünmüş yedekte
  O(n²) G/Ç) ve yarıda kalan arşivi sürdürmek mümkün değildir. Tar sonuna eklenerek büyür; her dosyadan sonra arşiv
  boyutu ve sıra `durum.json`'a yazılır; süreç ölürse sonraki adım arşivi son tam kaydın sonuna keser (`TarWriter`)
  ve sürdürür. Medya zaten sıkıştırılmış (JPEG/WebP/MP3/PDF) olduğu için sıkıştırma kazancı yoktur. Dosyalar
  `stream_copy_to_stream` ile akar: bellek dosya boyutundan bağımsızdır. Windows 10+/macOS tar'ı yerleşik açar.
- **Adımlar (`BackupRunner`):** `database` → `media-list` → `media` → `finalize`; her adım en az bir iş yapar,
  sonra son ana kadar sürer. Zamanlayıcı (`backup`, her dakika, `withoutOverlapping`) `BackupScheduler::tick()`:
  süren yedek varsa ilerletir, yoksa İstanbul 03:00'ten sonra günde bir zamanlanmış yedek başlatır. Son an =
  `LARAVEL_START + 45 sn` (aynı `schedule:run` sürecinde kuyruk süreyi kullandıysa adım kısalır; 5 sn'den az kaldıysa o
  dakika atlanır): Hostinger'ın 60 sn `max_execution_time` ve 256 MB sınırında kalır. Veritabanı dökümü tek adımdır
  (tutarlılık bölünmeye tercih edildi). Aynı anda tek adım (önbellek kilidi `backups:step`); 6 saat ilerlemeyen yedek
  başarısız sayılır. Son 14 günün yedekleri tutulur, en yeni yedek her zaman kalır (`BackupPolicy`).
- **Panel (`/panel/yedekler`, yalnızca etkin Admin):** liste, "Şimdi yedek al" (bu istekte en çok 20 sn ilerler,
  kalanı zamanlayıcı), "Sürdür", silme, indirme. İndirme `GET /panel/yedekler/indir/{ad}` (`web` + `signed:relative`,
  10 dk), denetleyicide etkin Admin şartı; `BinaryFileResponse` (akış, Range). İndirme anı ve kişi yedeğin bilgisine
  ve `durum.json`'a yazılır; denetim kaydına yeni **`AuditAction::Download` ("İndirme")** düşer (veritabanının
  tamamı kişisel veri içerir). Son indirme 7 günden eskiyse veya hiç yoksa uyarı (Yedekler ekranı ve Özet).
- **APP_KEY yedekte yok (bilinçli):** şifreli alanlar (Zoom, WhatsApp anahtarları, şifreli ayarlar) yalnızca üretimin
  anahtarıyla çözülür; anahtar ile veriyi aynı dosyada tutmak sızıntıda hepsini açardı. Admin APP_KEY'i ayrıca (parola
  yöneticisinde) saklar; docs/gecis.md §11.
- **Geri yükleme:** `php artisan yedek:geri-yukle <dosya> --veritabani=<ad> [--medya=<dizin>] [--bosalt] [--zorla]`
  (`BackupRestorer`: saf PHP, gzip satır satır, ifade ifade; `..`/mutlak yollu medya kaydı reddedilir; sonunda
  satır ve dosya sayıları manifestle karşılaştırılır). Yerel aylık deneme `bin/yedek-dene <dosya.tar>` (geçici
  veritabanı root ile kurulur, sonra silinir). Test: `tests/Feature/Backups/BackupRunnerTest` yedeği alır ve
  `bin/test`'in kurduğu boş `<test_db>_geri` veritabanına geri yükleyip doğrular.
- **Disk:** 14 tam yedek medya boyutunun 14 katı yer tutar; medya büyürse (ör. birkaç GB ses) Hostinger kotası için
  saklama gününün ayara alınması veya medyanın artımlı arşivlenmesi değerlendirilmelidir (açık konu).

### K-D3-05 · Tam sayfa önbelleği ayarı ve "Önbelleği temizle" (TG-APP-24)
- `PageCache::enabled()` = `config('page-cache.enabled')` (acil durum anahtarı, `.env`) **ve** Admin ayarı
  `page_cache.enabled` (Site › Ayarlar › "Hız", varsayılan açık; `OperasyonSeeder` yazar). Ayar `Setting` modeliyle
  kaydedildiğinden sürüm de artar. **Ayar yalnızca sayfa saklanırken (`put`) okunur**, istek başında okunmaz:
  önbellekten sunum, `/health` ve 5xx hata sayfaları veritabanına dokunmaz (B1'in testleri; ilk denemede istek başında
  okuyan sürüm bu testleri kırdı). Kapatınca sürüm arttığından eski sayfalar sunulmaz, yenileri saklanmaz; ayar
  okunamazsa sayfa saklanmaz.
- "Önbelleği temizle" (Site › Ayarlar üst işlemi, Admin): `PageCache::bump()` + ayar önbelleği temizliği + denetim
  kaydı ("Sayfa önbelleği temizlendi"). Dosya önbelleği silinmez: sayfa önbelleği varsayılan önbellek deposuyla aynı
  depodadır, `flush` oturum dışı her şeyi (hız sınırları, kilitler, zamanlanmış an listesi) silerdi; eski girdiler TTL ile
  düşer.
- Geçersizleştirme kapsamı test edildi: her `ContentType` modelinin kaydı/silinmesi/geri yüklenmesi, menü, menü öğesi,
  iletişim kanalı, ayar, vitrin, takvim (`BumpsPageCache` kullanır), görünen içerikteki medya, başvuru onayı.

### K-D3-06 · Özet ekranı (TG-APP-05, İG §3)
- `App\Support\Operations\DashboardData` bütün sayıları 60 sn önbellekte tutar (`dashboard:d3:*`). Bileşenler
  (`app/Filament/Widgets`, keşifle): `ContentOverview` (İG sırasıyla risale, makale, deneme, şiir, söz, sohbet serisi:
  yayında + taslak/zamanlanmış/arşiv; onay bekleyen katılım talebi), `OperationsOverview` (yalnızca Admin: son yedek,
  indirme uyarısı, çöp kutusu, anonimleştirme), `UpcomingEvents` (onaylı/kontenjan, bekleyen), `UpcomingScheduled`,
  `TopContentLastWeek`, `TodayWisdom` (C1'in `DailyWisdom`'u). Özet'e "Hızlı ekle" menüsü (kullanıcının oluşturabildiği
  türler). Panel CSS'inde yardımcı sınıf yok; bileşenler yalnızca Filament bileşenleriyle kuruldu.
- **Bileşenler tembel yüklenmez** (`$isLazyLoaded = false`; Özet ve İstatistikler): sayılar önbellekte olduğundan
  sayfayla birlikte çizilir. Tembel yüklemede her bileşen ayrı, eşzamanlı Livewire isteği açıyordu; yerel Docker'ın
  dosya paylaşımında (virtiofs) Filament bildirim kutusunun yeni dosya kilidi dizinleri eşzamanlı istekte ara sıra
  açılamayıp 500 veriyordu (gerçek Chrome denemesinde görüldü; testlerde ve senaryolarda değil). Telefonda Çöp Kutusu
  ve Yedekler tablolarında ikincil kolonlar `visibleFrom('md'|'lg')` ile gizlenir, bilgileri satır açıklamasına geçer,
  satır işlemleri simge düğmesi olur (`labeledFrom('md')`).
- **Zamanlanmış işlerin son çalışması:** `scheduled_task_runs` tablosu (`2026_11_25_100010`), Laravel'in
  `ScheduledTaskStarting/Finished/Failed` olaylarından `App\Listeners\RecordScheduledTaskRun` (olay keşfi) yazar; adı
  olan her iş kaydedilir. **Anonimleştirme D1'indir:** Özet, adında `anonim`/`anonymi` geçen işin son başarılı
  çalışmasını ve son hatasını, ayrıca D0'ın `Participant::dueForAnonymization()` ile süresi dolmuş katılımcı sayısını
  gösterir (iş çalışmıyorsa sayı büyür). D1'in iş adı farklıysa `ScheduledTaskRuns::LABELS`'a ve `findMatching`'e
  eklenmelidir. WhatsApp gönderim durumu kartı (İG §3) D2'nindir.

### K-D3-07 · Arama hız sınırı önbellekle birlikte etkilidir (TG-SEC-10, K-B1-10, K-CE-05)
- Değişiklik gerekmedi, kanıtlandı: sonuç isteği (`/arama?q=…`, sorgu dizeli) tam sayfa önbelleğine hiç girmez, bu
  yüzden `throttle:arama` (30/dk/IP) her aramada çalışır; boş form (`/arama`) önbelleğe girer ve HIT'i sınıra sayılmaz
  (ilk MISS sayılır). Sorgu dizesinin biçimi (`q=`, `q[]`, `Q=`) sınırı atlatmaz; 429 yanıtı Türkçe hata sayfasıdır,
  `Retry-After` taşır, nonce'lu CSP alır ve önbelleğe yazılmaz; sınır IP başınadır ve bir dakikada kalkar
  (`tests/Feature/Operations/SearchRateLimitTest.php`). Arama terimleri istatistiğe yazılmaz (kişisel veri riski).

### K-D3-08 · Ölçümler, ortak dosyalar
- **Sayaç maliyeti (yerel Docker, `:8083`, Apache + mod_php, önbellekten sunulan `/makale/{slug}`, sırayla 3×60 istek):**
  sayılan (tarayıcı kullanıcı aracısı) ortalama 25–27 ms, sayılmayan (bot) 25–26 ms; fark ölçüm gürültüsü içinde, hedef
  (<300 ms) çok altında. `Content-Length` yokken aynı makinede, başka işlerin yükü altında sayılan 208 ms / sayılmayan
  100 ms ölçülmüştü (istemci sayacın bitmesini bekliyordu) — düzeltme bu yüzden eklendi.
- **Test süreçleri:** `make test` Unit 698, Arch 61, Feature 883 test; kapsam app/ %97,00, app/Domain %98,93;
  migration gidiş-dönüşü geçti. Üç süreç ayrımıyla (K-D0-09) 256 MB içinde.
- Ortak dosya dokunuşları: `bootstrap/app.php` (site grubuna `CountPageView`), `routes/console.php` (`backup`,
  `trash-purge`), `bin/test` (`<test_db>_geri` veritabanı), `app/Support/PageCache/PageCache.php` (`enabled()`),
  `app/Support/Content/ListenCounter.php`, `app/Domain/Audit/AuditAction.php` (`Download`),
  `app/Filament/Resources/AuditLogs/AuditLogPresenter.php` (ayar/yedek/önbellek özetleri),
  `app/Filament/Pages/SiteSettings.php` ("Hız" bölümü, "Önbelleği temizle"), `app/Filament/Pages/Dashboard.php`
  ("Hızlı ekle"), `tests/Feature/Content/SesliDinleTest.php` (`ContentStat`), `storage/backups/.gitignore` (yerel
  yedekler Git'e girmez), `docs/uygulama-plani.md` §3, `docs/gecis.md` §7 ve §11, `README.md`, `tests/senaryolar/README.md`.
- composer/npm bağımlılığı, `NavigationGroup`, `AdminPanelProvider`, `config/*` değişmedi (`config('backups.path')`
  yalnızca testlerin geçici dizinidir, dosyası yok).
## D4 – İlk veri aktarımı ve eski adres eşlemesi (25-11-2026)

TG-DB-12, İG §8 "Mevcut Külliyatın Eksiksiz Aktarımı", TG §11 adım 4–5, plan §4.12. Kod `app/Domain/Legacy` (saf),
`app/Support/Legacy` (aktarıcılar, aktarım kayıtları, adres denetimi), komutlar `app/Console/Commands`
(`aktar:hepsi`, `aktar:rapor`, `aktar:medya-indir`, `aktar:adresler`); migration bloğu `2026_11_25_110000`. Hazırlık
provası ve geçiş günü adımları `docs/gecis.md` §8a.

### K-D4-01 · Kaynak: eski dosyalar saf PHP ile okunur (anlık JSON kopyası yok)
- **Karar:** `App\Domain\Legacy\JsLiteral` `window.TD = {…};` ve `window.TD_RISALE = {…};` atamalarını saf PHP ile
  çözer; `LegacyDataset` türlere göre erişim verir. Sunucuda node ve `exec` olmadığı için (TG-ARC-01) dosya PHP'de
  okunur. Ayrıştırıcı JSON'un tamamını ve elle düzenlemede görülen JavaScript eklerini (yorum, tek/ters tırnak,
  tırnaksız anahtar, sondaki virgül, `\u{…}`/vekil çiftleri, onaltılık sayı, `undefined`) kabul eder; değişken,
  fonksiyon çağrısı ve `${}` gibi veri olmayan her şeyi satır/sütunlu Türkçe iletiyle reddeder.
- **Gerekçe:** Dosyalar bugün `tools/sync-tefekkur.js`'in `JSON.stringify` çıktısıdır, ama data.js'in başı "içerik
  eklemek için bu dosyayı düzenleyin" der; geçişe kadar elle düzeltme yapılabilir. Geliştirme anında üretilen bir JSON
  kopyası ikinci bir kaynak (ve node adımı) getirir, eskiyebilirdi. Testler gerçek iki dosyanın `json_decode` ile
  birebir aynı çözüldüğünü kanıtlar.
- **Eşitleme:** `bin/legacy-snapshot` (yalnızca geliştirme makinesinde, git ile) `origin/legacy`'den `data.js`,
  `risaleler.js`, dalın dosya listesini (`database/legacy/eski-dosyalar.txt`) ve sadakat testinin örnek sayfalarını
  (`tests/Support/Legacy/sayfalar`) depoya kopyalar. Bu pakette data.js yeniden eşitlendi (K-A1-18 notu): günün
  âyeti, hadisi ve sözü değişmişti; risaleler.js aynıydı. Modüllerin var olan okuyucuları (`LegacyRisaleler::parse`,
  `LegacyPoemConverter::fromDataJs`) değişmedi; aktarım onlara `LegacyDataset::dataJs()` kanonik metnini verir.

### K-D4-02 · Eşleme: ayrı `legacy_imports` tablosu (içerik tablolarına kolon eklenmedi)
- **Karar:** `legacy_imports(type, legacy_key, target_type, target_id, source_hash, target_hash, meta, imported_at)`,
  `unique(type, legacy_key)`. Kalıcı anahtarlar: makale/deneme/şiir/eser/seri kısa adı (slug), sistem sayfasında
  şablon, ayarda anahtar, kanalda "okul.telefon" biçimi, âyet/hadis/sözde metnin SHA-256'sı, etkinlikte "tarih saat
  başlık", takvimde günün üçlüsünün özeti, medyada "risale:3:kapak" biçimi (`LegacyMediaCatalog`).
- **Gerekçe:** On dört hedef tablo başka modüllerindir; her birine `legacy_key` kolonu migration çakışması ve
  modellere aktarım ayrıntısı getirirdi. Ayarlar ve medya bağları da aynı tabloda izlenir; özetler panel düzenlemesini
  tespit eder (K-D4-03). Yabancı anahtar yoktur: hedef kalıcı silinirse kayıt "hedefte yok" sayılır ve yeniden aktarılır.

### K-D4-03 · Tekrar çalıştırma ve panelde düzenlenen içerik
- **İçerik alanları ve yalnızca oluştururken yazılanlar:** Her türün içerik alanları (başlık, gövde, imza, alt başlık,
  bağlantılar, etkinlik zamanı …) her çalıştırmada kaynakla eşitlenir; yayın durumu, yayın tarihi ve sıra YALNIZCA kayıt
  oluşturulurken yazılır. Editör bir içeriği yayından kaldırır veya sıralarsa sonraki aktarım bunu geri almaz ve kayıt
  "düzenlenmiş" sayılmaz.
- **Panel düzenlemesi:** Aktarılan kaydın içerik alanlarının özeti (`ContentHash`: tarih UTC, enum değeri, anahtar
  sıralı) kayıttaki `target_hash`'ten farklıysa kayda panelden dokunulmuştur: `--force` olmadan üzerine yazılmaz
  (rapor: "Atlanan" + uyarı; denetimde içerik karşılaştırması atlanır, uyarı verilir). Ayarlar aynı kuralla.
- **Sahiplenme:** Aktarım kaydı olmayan öğe için aynı doğal anahtarlı kayıt (çöp kutusu dahil) aranır: tohumların her
  ortamda kurduğu sohbet serileri, sistem sayfaları, iletişim kanalları ve ayarlar ile yerel tohumların eski içerikleri
  kopya üretmeden sahiplenilir. Sahiplenilen kayıtta yalnızca BOŞ alanlar doldurulur; dolu ve farklı alan varsa (tohum
  veya editör kararı) `--force` olmadan dokunulmaz.
- **Çöp kutusu:** Çöp kutusundaki kayda dokunulmaz ve rapor başarısız olur (hedef sayısı eksik); `--force` geri yükler.
- **Medya bağları:** Rol boşsa, önceki aktarımın bağladığı dosyadaysa veya `--force` verildiyse eski dosyaya bağlanır;
  editörün seçtiği başka dosyaya dokunulmaz (uyarı).
- **Denetim kaydı:** Aktarım `AuditLogger::withoutLogging` ile çalışır (K-A2-05); sürüm geçmişi, slug, arama metni ve
  tam sayfa önbelleği yenilemesi model olaylarıyla olağan biçimde oluşur.

### K-D4-04 · Medya: önce yerel dizin, indirme isteğe bağlı; kalıcı izin listesi değişmedi
- **Kaynaklar (26 dosya):** data.js'teki 11 uzak dosya (portre, eski Wix logosu, dört risale kapağı ve PDF'i, makale
  PDF'i; `static.wixstatic.com`, `www.tefekkurdenizi.com`) ve depodaki kurumsal logolar (`public/brand/png/*.png` 13,
  `public/icons/tefekkur-denizi-*.png` 2). SVG logolar kütüphaneye alınamaz (FileInspector SVG'yi reddeder,
  TG-SEC-11); depoda `/brand/svg` altında kalır. Logolar yalnızca kütüphaneye girer; site ayarlarının logo seçimi
  (`BrandAssets`, K-BE-08) değişmedi.
- **Çevrimdışı çalışma:** Uzak dosya önce aktarım dizininde (varsayılan `storage/app/private/aktarim/medya`; Hostinger'da
  `app-data/app/private/aktarim/medya`; `--medya-dizini`) katalogdaki adla ("risale-1-kapak.png") aranır. Yoksa yalnızca
  `--indir` ile Laravel Http istemcisiyle indirilir; yoksa o dosya raporda hata olur. `aktar:medya-indir` dosyaları
  aktarmadan dizine indirir (geliştirme makinesinde indirip sunucuya yüklemek için). Testler ağa çıkmaz (Http::fake).
- **İzin listesi:** Eski sitenin alan adları `config/services.php`'ye EKLENMEDİ (aktarım bir kerelik; kalıcı liste dar
  kalır). İndirme gerekiyorsa aktarım süresince `.env` `OUTBOUND_ALLOWLIST_EXTRA=static.wixstatic.com,www.tefekkurdenizi.com`
  (+ `config:cache`) ile açılır, sonra kaldırılır; engellenirse komut bunu Türkçe söyler.
- **Yükleme:** B2'nin `MediaUploader::upload()`'u (içerik denetimi, WebP varyantları); kuyruğa düşen büyük dosya aynı
  süreçte işlenir. Aynı SHA-256 özetli hazır dosya kütüphanede varsa yeniden yüklenmez. Kaynak adresi değişirse dosya
  yeniden aktarılır ve önceki aktarımın bağladığı kayıtlar yeni dosyaya geçer.

### K-D4-05 · Rapor ve biçim denetimi (TG-DB-12, TG §12)
- **Rapor:** tür başına kaynak, hedef, eklenen, güncellenen, değişmeyen, atlanan, biçim denetiminden geçen öğe ve durum;
  altında hatalar ve uyarılar. Kaynak = hedef ve hata yoksa çıkış kodu 0, aksi hâlde 1. `--rapor=<dosya>` Markdown
  olarak da yazar (prova kanıtı). `aktar:rapor` aynı denetimi hiçbir şey yazmadan yapar.
- **İçerik denetimi:** her hedef kaydın içerik alanları kaynaktan üretilen değerle aynı mı (Eloquent dönüşümleriyle
  karşılaştırma; ör. gövde JSON'u, tarih, enum).
- **Biçim denetimi (`FormatProfile`):** eski kaynaktan ve kayıtlı içerikten AYRI ayrı çıkarılan özetler: makale/denemede
  "## / ###" başlıklar, Arapça paragraflar, paragraflar, "[n]" dipnot göndermeleri; risalede bölüm başlıkları,
  alıntılar ve kaynakları, beyitler, liste maddeleri, Arapça paragraflar; şiirde kıta ve mısra; hepsinde kelime sayısı
  ve boşlukları sadeleştirilmiş metnin SHA-256'sı. Gerçek eski verinin bütün öğelerinde eşittir (unit test); bir
  başlığın, kaynağın, mısranın veya kelimenin kaybı farkıyla raporlanır.
- **Medya denetimi:** her dosya kütüphanede, hazır, diskte, türü ve özeti aktarılanla aynı; sahibine bağlı.

### K-D4-06 · Ne aktarılır (gerçek veride sayılar)
| Tür (`--tur`) | Kaynak | Hedef | Sayı |
|---|---|---|---|
| `ayar` | data.js `site.name`, `site.desc`, `site.motto` | `site.name`, `site.description`, `site.motto` | 3 |
| `iletisim-kanali` | data.js `iletisim` | `contact_channels` (`LegacyContactChannels`; SiteShellSeeder ile aynı satırlar) | 10 |
| `sayfa` | data.js `bio`, `bioAyet`; eski iletişim ve uygulama sayfası metni | biyografi (+ portre), iletişim, uygulama rehberi (`LegacyPages`) | 3 |
| `ayet`, `hadis` | data.js `ayet`, `hadis` (eskinin "bugün"ü) | `verses`, `hadiths` (K-C1-08) | 1 + 1 |
| `soz` | data.js `sozler[]` + `gununSozu` (havuzda yoksa sona) | `sayings` | 55 |
| `gunluk-takvim` | eskinin bugünkü âyet/hadis/sözü | aktarım gününün (İstanbul) takvim satırı | 1 |
| `sohbet-serisi` | data.js `sohbetler` | `talk_series` (`LegacyTalkSeries`) | 4 |
| `kulliyat-serisi` | "İrfan Risaleleri" + /kitaplar'daki "İlmî ve Tasavvufî Eserler — Yakında" kartı | `book_series` | 2 |
| `eser` | data.js `risaleler` + risaleler.js tam metin (+ kapak, PDF) | `books` (`LegacyRisaleler`) | 4 |
| `makale`, `deneme` | data.js `makaleler`, `denemeler` (+ PDF) | `articles`, `essays` (`LegacyTextConverter::fromBody`) | 6 + 10 |
| `siir` | data.js `siirler` | `poems` (`LegacyPoemConverter`) | 12 |
| `etkinlik` | data.js `etkinlikler` (geçmiş tarihliler dahil) | `events` (`LegacyEvent`; seri kısa adı → `talk_series_id`) | 9 |
| `medya` | K-D4-04 | `media` | 26 |
- Yayın tarihleri tohumlarla aynı sabit anlardır (`LegacyPublication`): makale `tarih` 09:00, deneme 2026-06-01 09:00,
  şiir imzadaki tarih 12:00, eser 2026-01-01 + numara gün, seri/sayfa 2026-01-01 09:00; âyet/hadis/söz/etkinlik aktarım anı.
- **Aktarılmayan:** eski sitenin git geçmişindeki önceki âyet/hadisler (eski site yalnızca güncelini gösterirdi; yerel
  tohum `GunlukHikmetSeeder` onları örnek olarak kullanır); tefekkurdenizi.com eşitlemesi (plan §9, açık).
- `--tur` seçilen türü bağlı olduğu türlerle aktarır (`LegacyType::requires`: eser → medya + külliyat serisi, etkinlik →
  sohbet serisi, takvim → âyet/hadis/söz, sayfa/makale → medya). Tür başına ayrı komut yerine tek komut + seçenek
  seçildi (bağımlılık sırası tek yerde).

### K-D4-07 · Eski adres eşlemesi (plan §4.12, TG §11 adım 5)
- `App\Domain\Legacy\LegacyUrlMap` `origin/legacy`'nin HER dosyasını sınıflar (103): 49 sayfa (eğik çizgili eski adres
  301 → eğik çizgisiz 200), 26 logo (`/logo/{png|svg}/…` → 301 `/brand/…`; yeni rota `site.eski-logo`,
  `routes/site/eski-adresler.php`: kardeş site, e-posta imzası veya paylaşımlar logoyu eski adresle isteyebilir),
  9 simge (aynı adreste statik), 4 rota (`/manifest.webmanifest`, `/sw.js`, `/robots.txt`, `/sitemap.xml`) ve 15
  kaldırılan dosya (`/assets/*` eski derleme dosyaları, `/404.html`, `/tools/*`, nokta dosyaları, betikler: 403/404).
  Yeni bir eski dosya kuralsız kalırsa "eşlenmedi" olur ve test başarısız olur.
- `App\Support\Legacy\LegacyUrlChecker` adresleri uygulamanın HTTP çekirdeğine sorar (ağ yok): yönlendirme zinciri,
  son durum ve içerik sayfasında eski verideki başlık (h1). `/etkinlikler` D1'in rotası (`site.etkinlikler`) kaydedilene
  kadar "bekliyor" sayılıyordu; entegrasyonda bu ara durum kaldırıldı (K-DE-05).
- `aktar:adresler` aynı denetimi sunucuda yapar; `--yaz` eşleme raporunu (`docs/eski-adresler.md`, ortamdan bağımsız
  beklentiler), `--csv` sonuçları yazar. Unit test raporun güncel olduğunu, Feature test gerçek veri aktarılmış
  veritabanında her adresin beklendiği gibi açıldığını denetler.
- Eski `/#/…` bağlantıları K-B3-11'deki betikle taşınır (senaryo). Eski risale okuyucusunun `#bolum-N` çapaları
  eşlenmedi: içindekiler düğmeydi, çapa adresi hiç paylaşılmadı.

### K-D4-08 · Sadakat denetimi
- `tests/Feature/Legacy/LegacyFidelityTest`: her türden örnek sayfalarda (iki makale — biri Arapça ve dipnotlu —, iki
  deneme, iki şiir, iki risale, bir sohbet serisi, biyografi, sözler) eski sitenin HTML'indeki görünen metin (başlık,
  alt başlık, gövde, etiketler, âyet kutusu) ile aktarımdan sonra yeni sitenin metni boşluklar sadeleştirilerek
  birebir aynı. Sözler sayfası eski 54 sözü aynı sırayla, günün sözünü sonda gösterir.
- Gerçek Chrome'da eski site (origin/legacy, yerel statik sunucu) ile aktarılmış geliştirme veritabanı yan yana ekran
  görüntüsüyle karşılaştırıldı (iki görünüm); sonuç teslim raporunda.

### K-D4-09 · Testlerde gerçek telefon yok (TG-TST-06)
- Testler ve `aktarim` senaryo tohumu gerçek eski veriyi kullanır, yalnızca `iletisim.tel/telHref/whatsapp` test
  numarasına (+90 555 000 00 01) çevrilir (`Tests\Support\Legacy\LegacyFixture::safeDataset()`); komut testleri bu
  veriyi geçici bir `--kaynak` dizinine yazar.

### K-D4-10 · Ortak dosya değişiklikleri
- `database/legacy/data.js` (yeniden eşitleme, K-D4-01); `tests/Feature/DailyWisdom/LegacyImportTest.php` (C1: âyet
  ve hadis beklentileri sabit değer yerine eşitlenen veriden okunur; eşitlemeyle "Bakara 110" → "Bakara 112" ve boş
  hadis girişi geldi); `.prettierignore` (eski HTML örnekleri birebir korunur); `tests/senaryolar/README.md` (`aktarim` tohumu);
  `docs/uygulama-plani.md` §3 (iki satır), `docs/gecis.md` (§8a ve §9). Yeni: `routes/site/eski-adresler.php`,
  `app/Http/Controllers/Site/LegacyLogoController.php`, `bin/legacy-snapshot`, `docs/eski-adresler.md`.
- composer/npm, `config/*` (izin listesi dahil), `bootstrap/*`, panel sağlayıcısı, `NavigationGroup`, `routes/console.php`
  değişmedi. Panel ekranı yoktur (aktarım SSH ile komut satırından çalışır).

## D-E – Dalga D entegrasyonu (25-11-2026)

D1 (etkinlik ve başvuru), D2 (WhatsApp), D3 (operasyon) ve D4 (veri aktarımı) dallarının `feat/yeni-yapi`'ye
birleştirilmesi ve paketler arası bağlantılar.

### K-DE-01 · Mimari testler statik çözümleme bellek sınırıyla koşar (K-CE-02, K-D0-09'un devamı)
- **Bağlam:** D1 ve D2 birleşince `bin/test --testsuite=Arch` 256M'yi aştı (`ArchTest.php` tek başına ~271 MB; yalnızca
  Pest'in `preset()->laravel()` kuralı ~250 MB). Pest'in mimari eklentisi bütün `App` ağacını ayrıştırıp sınıfları
  yükler; tüketim kaynak büyüdükçe doğrusal artar, kural kural ayrı süreçlere bölmek de yalnızca birkaç dalga erteler.
- **Karar:** Mimari testler (yalnızca `tests/Arch`) PHPStan/Rector gibi statik çözümlemedir, uygulama kodunu
  çalıştırmaz; `bin/test` onları `memory_limit=1G` (`ARCH_MEMORY_LIMIT`) ile koşar. Unit ve Feature süreçleri üretimdeki
  256M sınırında kalır (K-CE-02'nin amacı: üretimde çalışan kodun bellek davranışı). `disable_functions` ve diğer üretim
  ayarları Arch için de aynıdır. `make test-unit` ve CI (`bin/test --testsuite=Arch`) değişmeden bunu alır.
- Dosyalar: `bin/test`, `tests/Unit/Repo/WorkflowsTest.php`, `README.md`.

### K-DE-02 · Feature takımı iki süreçte (FeatureA, FeatureB)
- **Bağlam:** D1+D2 sonrası Feature takımı tek süreçte 945 testle kapsamsız ~201 MB, pcov kapsamıyla ~257 MB'a çıktı ve
  256M sınırında düştü (Laravel/Filament/Livewire'ın testler arası biriken durumu + test başına kapsam verisi). D3 ve D4
  ~250 test daha ekliyor. Pest'in `--shard` seçeneği test listesini `proc_open` ile alt süreçte çıkarır; bu
  `disable_functions` altında kapalıdır.
- **Karar:** `phpunit.xml`'de `FeatureA` (Events, WhatsApp, Security, Site, Media, Altyapi, Integration, Deploy, Access,
  Audit, Settings, Senaryo) ve `FeatureB` (`tests/Feature` eksi bu dizinler; yeni dizinler kendiliğinden B'ye düşer)
  takımları. `bin/test` argümansız dört süreç (Unit, Arch, FeatureA, FeatureB), `make test-component` iki kapsam dosyası
  (`coverage/feature-a.xml`, `feature-b.xml`) yazar; `make kapsam` ve CI üçünü birleştirir. Her süreç 256M'de kalır.
  `Feature` takımı tek süreçlik seçimler için durur (`bin/test --testsuite=Feature`). `WorkflowsTest` iki yarının
  çakışmadan bütün `tests/Feature`'ı kapsadığını denetler; bir yarı büyüyüp sınıra yaklaşırsa dizin öteki yarıya taşınır.
- Dosyalar: `phpunit.xml`, `bin/test`, `bin/test-plan-check`, `Makefile`, `.github/workflows/ci.yml`, `tests/kapsam.php`,
  `tests/Unit/Repo/WorkflowsTest.php`, `README.md`, `docs/uygulama-plani.md` §8.

### K-DE-03 · WhatsApp parçaları etkinlik ve başvuru ekranlarına bağlandı (K-D1-10, K-D2-09)
- `App\Filament\WhatsApp\WhatsAppEventPanel::register()` D1'in `EventPanelExtensions` noktalarına kaydeder;
  `AppServiceProvider::boot()` çağırır (yalnızca kapanışlar; nesneler ekran çizilirken üretilir). Etkinlik düzenleme
  sayfası: "WhatsApp Gönderimi" (gönderim ekranına `?etkinlik={id}`) ve "WhatsApp mesajları" sekmesi
  (`MessageDeliveriesRelationManager`). Başvuru tablosu (etkinliğin "Başvurular" sekmesi ve genel Başvurular listesi):
  kişi başına son **Zoom bağlantısı** mesajının durumu ve nedeni, "WhatsApp durumu" süzgeci, satırda "Mesajı önizle",
  "Yeniden Gönder", "Numarayı düzelt ve gönder", toplu "Seçilenlere WhatsApp Gönder". Diğer amaçlar (onay,
  hatırlatma, değişiklik, iptal) WhatsApp Gönderimi ekranında amaç seçilerek izlenir.
- `EventPanelExtensions`'a `registrationQuery()` eklendi (D2'nin `EventMessaging::withLatestDelivery` alt sorguları;
  N+1 yok). Mevcut yuvaların hiçbiri sorguyu değiştiremiyordu.
- **Bulunan hata:** başvuru tablosu etkinliği yalnızca liste kolonlarıyla önceden yüklüyor (`id, title, starts_at,
  ends_at`); WhatsApp satır/toplu işlemleri ve önizleme `$registration->event`'i kullandığı için mecra `null` geliyor,
  gönderim hata veriyor, önizlemede Zoom bağlantısı boş kalıyordu. `WhatsAppActions::eventOf()` etkinliği bütün
  kolonlarıyla yükler (test: `tests/Feature/WhatsApp/EventPanelWiringTest.php`).
- D1'in `EventPanelTest`'indeki genişletme testi WhatsApp kaydıyla çakışmasın diye kendi anahtarını (`deneme`) kullanır;
  bir sırası testlerin sırasına bağlı fabrika adına dayanıyordu, kaydın kendi adına çevrildi.

### K-DE-04 · Özet, istatistik ve çöp kutusu D1/D2 verisiyle (K-D3-01/03/06)
- **Özet › Yaklaşan etkinlikler:** Zoom etkinliğinde "WhatsApp (Zoom bağlantısı)" kolonu: onaylılara giden Zoom
  bağlantısı mesajlarının kişi başına son durumu (`EventMessaging::summary()`: İletildi · Bekleyen · İletilemedi ·
  Gönderilmedi); iletilemeyen varsa kırmızı, gönderilmeyen/bekleyen varsa sarı (`data-test="ozet-whatsapp"`). YouTube,
  yüz yüze ve iptal edilen etkinlikte boş. 60 sn önbellek (`DashboardData`) korunur; en çok 5 etkinlik × 4 sorgu.
  Bekleyen başvuru ve anonimleştirmenin son çalışması D3'te zaten vardı.
- **Zamanlanmış işler:** `ScheduledTaskRuns::LABELS`'a `participant-anonymization`, `whatsapp-scheduled-sends`,
  `whatsapp-prune-webhooks` eklendi; test `routes/console.php`'deki her adlı işin Türkçe adı olduğunu denetler.
- **İstatistik:** `/etkinlik/{slug}` okunması `PageViewCountingTest` veri kümesine eklendi (`site.etkinlik` D3'te
  eşlenmişti). Form ve başarı sayfası `web` grubunda olduğundan sayılmaz.
- **Çöp kutusu:** etkinlik `ContentType::Etkinlik` olarak zaten listede. Başvurular çöp kutusuna girmez (K-D0-05:
  yumuşak silme yok); etkinlik geri yüklenince başvuruları durur, kalıcı silinince başvuruları da silinir (FK cascade;
  kişisel veri kalmaz). Test: `TrashBinTest`.

### K-DE-05 · Veri aktarımı ve adres eşlemesi son etkinlik modeliyle (K-D4-*, K-D1-01)
- D4'ün `EventImporter`'ı D0'ın `LegacyEvent::toAttributes()` ve `Event` modelini kullanıyordu; D1 modele yeni kolon
  eklemediği için değişiklik gerekmedi. 9 eski etkinlik (geçmişler dahil) aktarılır; site yalnızca yaklaşanları
  listeler, geçmişler panelin "Geçmiş (arşiv)" sekmesindedir.
- `/etkinlikler` artık D1'in rotasıyla olağan sayfa denetiminde: `LegacyUrlChecker::PENDING_ROUTES`, "BEKLİYOR" durumu ve
  `LegacyUrlCheck::pending()` kaldırıldı (bekleyen modül kalmadı); `LegacyUrlMappingTest` 49 sayfanın hepsini 200 ve
  başlıkla doğrular. `docs/gecis.md` §8a ifadesi güncellendi. Eski sitede tek tek etkinlik sayfası yoktu; yeni
  `/etkinlik/{slug}` sayfaları site haritasında (D1).
- **Hazırlık provası temiz:** taze bir veritabanında (`APP_ENV=staging`, `db:seed` + `aktar:hepsi`) aktarım dört
  risalenin kapak ve PDF'inde "başka bir dosya seçili; dokunulmadı" uyarısı veriyordu: `KulliyatSeeder` (C5) örnek
  kapak/PDF'i her ortamda bağlıyordu, aktarım da elle seçilmiş sayıp dokunmuyordu. Örnek medya artık yalnızca yerelde ve
  testte bağlanır; hazırlıkta eserler medyasız kurulur, gerçek dosyaları aktarım bağlar (`KulliyatSeederTest`). Üretimde
  tohum zaten çalışmaz. *(Düzeltme K-DD-07: üretimde de `db:seed --force` çalışır; modül tohumları örnek içeriği
  kurmaz.)*

### K-DE-06 · Panel akışı olan TG kimliklerine senaryo (TST-03..07)
- Dalga D'nin TG kimliklerinden panel akışı olup senaryosu olmayan ikisi kapatıldı:
  `tests/senaryolar/etkinlik/ozet-ve-kisisel-veri.feature` — TG-APP-05 (Özet: bekleyen katılım talebi, yaklaşan
  etkinlik, Zoom bağlantısı gönderim durumu) ve TG-SEC-15 (Admin "Verisini sil" → "Anonimleştirildi"). İki görünümde.
- `etkinlik` senaryo tohumu her etkinliğin katılımcı kimliklerini başvuru sırasıyla döner (`katilimcilar`);
  "Verisini sil" penceresinin onay düğmesine `katilimci-verisini-sil-onay` adı verildi.
- Senaryosuz kalanlar ekran akışı değildir: TG-SEC-10 (hız sınırı), TG-SEC-16 (webhook imzası, giden adres listesi),
  TG-SEC-17 (bağımlılık denetimi); Pest testleriyle kapsanır.

## D-D – Dalga D doğrulama düzeltmeleri, 1. tur (25-11-2026)

Bağımsız doğrulayıcıların Dalga D'de bulduğu sorunlar. Her biri yeniden denendi, hepsi gerçekti (biri yalnızca belge
uyumsuzluğu); her düzeltmenin bir regresyon testi var (TG-TST-10).

### K-DD-01 · Hız sınırı eşzamanlı isteklerde de tutar (TG-SEC-10; K-B1-10'a ek)
- **Sorun:** 30 paralel katılım POST'unun 6 ile 30'u geçebiliyordu. İki neden vardı. (1) Dosya deposunun
  `increment()`'i kilitsiz oku-değiştir-yaz yapıyor, eşzamanlı artışlar kayboluyordu. (2) Laravel'in `ThrottleRequests`
  ara katmanı önce `tooManyAttempts()` ile denetleyip sonra `hit()` ile sayıyor; paralel istekler sayılmadan denetimden
  geçiyordu.
- **Karar:** `config/cache.php` → `'limiter' => env('CACHE_LIMITER_STORE', 'database')`. `DatabaseStore::increment()`
  işlem içinde `SELECT … FOR UPDATE` ile artırır. Cache tablosu migration'la gelir; Hostinger'da ek kurulum gerekmez.
  Testte de aynı depo kullanılır (senaryo sıfırlaması cache tablosunu siler).
- `App\Support\Http\NamedRateLimit::attempt()` istek başına yalnızca atomik depo işlemleri yapar: zamanlayıcı ve sayaç
  için `add()` (INSERT IGNORE), ardından `increment()`. Dönen sıra sınırın üstündeyse istek reddedilir. Reddedilen
  istek de sayılır, ama pencere uzamaz çünkü zamanlayıcı yalnızca ilk istekte yazılır. Laravel'in
  `RateLimiter::increment()`'i kullanılmaz: o, anahtar varken sayı 1 dönerse sayacı `put()` ile 1'e ezer ve
  eşzamanlı istekte başkalarının artışlarını siler. Veritabanı deposuna geçildikten sonra da 60 paralel aramanın 40'ı
  bu yüzden geçiyordu. Pencere dönerken, süresi dolan satırın silinmesiyle eşzamanlı INSERT IGNORE MariaDB'de
  kilitlenebiliyordu (1213, 500 yanıtı). Sayma bu durumda baştan denenir (en çok 5 kez, `DetectsConcurrencyErrors`).
  Artırma son adım olduğu için yarıda kalan deneme sayılmamıştır.
  Yeni `App\Http\Middleware\StrictThrottle` (`StrictThrottle::class.':katilim'`) bunu rotada uygular ve aşımda
  `ThrottleRequestsException` atar (Türkçe 429 sayfası, `Retry-After`).
- Kullanıldığı yerler: `POST /etkinlik/{slug}/katilim` ve `GET /arama`. Giriş ve parola sıfırlama zaten
  `NamedRateLimit`'i kullandığı için düzeltme onlara kendiliğinden geçer. `dinle` (60/dk) ve `whatsapp-webhook`
  (600/dk) kaba sınırlar olarak `throttle:`'da kaldı; sayaçları yine veritabanı deposunda.
- **Test:** `RateLimitTest` şunları doğrular: depo `database`; katılım ve arama rotaları `StrictThrottle` kullanır,
  `throttle:` kullanmaz; casus bir depoyla sayaca yalnızca `add` ve `increment` uygulanır (`put` ile ezme ve
  önce-denetle yok); kilitlenmeden sonra istek bir kez sayılır. Elle doğrulama: geliştirme ortamında (:8080) aynı IP'den
  60 paralel `/arama` isteğinde tam 30 istek 200, 30 istek 429 aldı. Düzeltmeden önce 40/20 idi.

### K-DD-02 · Önceki deneme sürerken "Yeniden Gönder" ikinci mesaj açmaz (TG-APP-17, TG-DB-08)
- **Sorun:** İlk deneme hız sınırı hatası aldıktan sonra (131056/130429) "Sırada" kalıp yeniden denenmeyi beklerken
  "Yeniden Gönder" deneme grubu 2'yi açıyordu. İki iş de gönderdi ve kişiye iki ücretli Zoom mesajı gitti. Benzersiz
  indeks bunu yakalamaz, çünkü her deneme grubu meşru yeni bir anahtardır.
- **Karar:** `MessageDispatcher::queueOne()` yeni deneme açacakken (yeniden gönder, iletilemeyenlere) kişinin bu
  türdeki son denemesi "Sırada" ise kişiyi atlar. Bu durum; kuyrukta bekleme, Meta'ya istek sürerken bekleme ve
  yeniden denenmeyi beklemeyi kapsar. Yeni neden `SkipReason::InProgress` ("önceki denemesi sürüyor") gönderim
  özetinde görünür. Son deneme "Bekliyor" ise (gönderim kapalıyken kalmış) yeni grup açılmaz, aynı satır yeniden
  kuyruğa alınır. Sonuç belli olduktan sonra (Gönderildi, İletildi, Okundu, İletilemedi) yeniden gönderim eskisi gibi
  yeni grup açar.
- Satır düğmesi görünür kalır; atlama nedeni bildirimde yazar. Eski denemeyi iptal edip yerine yenisini koymak yerine
  atlama seçildi: sıradaki deneme zaten gönderilecektir ve iptal, Meta'ya istek sürerken yarış doğururdu.
- **Test:** `SendingTest`: 131056 → yeniden gönder (seçilen ve tüm onaylılar) → kuyruktaki işlerin hepsi çalışır →
  Meta'ya 2 istek gider, tek "Gönderildi" satırı oluşur. Bekleyen satır için de test var.

### K-DD-03 · Testler gerçek yedek deposuna yazmaz (TG-DB-11)
- **Sorun:** `ScheduledSendsTest` saati İstanbul 20:00'ye alıp `schedule:run` çalıştırıyordu. Bu, gerçek "backup"
  işini de tetikledi ve çalışma dizininin `storage/backups`'ına test veritabanı ile `public/media`'yı içeren,
  2026-12-02 tarihli bir yedek yazdı. Dondurulmuş saat yüzünden 2026-11-18'den eski gerçek yedekler de budandı.
  Geliştirme panelinin Yedekler ekranında bu sahte yedek görünüyordu.
- **Karar:** `Tests\TestCase::setUp()` her Feature testinde `backups.path`'i test başına geçici bir dizine
  (`storage/framework/testing/yedekler-<rastgele>`) yönlendirir ve testten sonra siler. `BackupTesting` kendi
  dizinini ayrıca kurmaya devam eder.
- **Test:** `ScheduledSendsTest`, `schedule:run`'dan sonra `storage/backups` içeriğinin değişmediğini ve deponun
  geçici dizin olduğunu doğrular. Geliştirme ortamındaki sahte yedek (`aykuttosun-yedek-2026-12-02-200000.{tar,json}`),
  `durum.json` ve boş `.calisma` silindi.

### K-DD-04 · Dinleme sayacı botları saymaz (TG-APP-25)
- **Sorun:** `GET /i/dinle/{tür}/{id}` curl ve Googlebot isteklerini de sayıyordu. Bu, plan §4.7'deki "botlar
  sayılmaz" kuralına aykırıydı.
- **Karar:** Okunma sayacının süzgeci `App\Support\Statistics\HumanVisit::is($request)`'e taşındı
  (`BotDetector::isBot` + `isPrefetch`). `CountPageView` ve `ListenController` bunu kullanır. Bot veya önceden getirme
  isteği yine 204 alır ama sayılmaz (`ListenCounter::record(…, count: false)`). Görünmeyen kayıt bot için de 404'tür.
  robots.txt eski sitedeki gibi kalır.
- Plan §3'teki "Dinleme sayacı" satırı ve `ContentType` açıklaması `content_stats_daily.listens`'e güncellendi
  (K-D3-02). `listen_counts` tablosu artık yazılmaz ve sonraki sürümde kaldırılacaktır.
- **Test:** `SesliDinleTest`: curl, Googlebot, HeadlessChrome, boş kullanıcı aracısı ve `Sec-Purpose: prefetch`
  sayılmaz. Testlerin varsayılan kullanıcı aracısı ("Symfony") bot sayıldığı için sayım testleri tarayıcı kullanıcı
  aracısıyla koşar.

### K-DD-05 · Ana sayfa Okuma Köşesi eski ana sayfa gibi (aktarım türü "vitrin"; K-C1-06, İG §8)
- **Sorun:** Öne çıkarma yokken kullanılan "en yeni yazı" kuralı, aktarılan veride eski ana sayfadan farklı yazılar
  gösteriyordu. Eski ana sayfa `D.makaleler[0]`, `D.denemeler[0]` ve `D.siirler[0]`'ı gösterir. Eski denemelerin
  tarihi yoktu ve hepsi aynı anla aktarıldı; eşitlikte kimlik sırası en eski denemeyi seçti. Şiirlerin tarihi
  imzadandır ve eski listenin ilk şiiri en yeni tarihli değildir.
- **Karar:** Yeni aktarım türü `vitrin` ("Ana sayfa Okuma Köşesi", `HomeShowcaseImporter`; makale, deneme ve şiirden
  sonra çalışır). İlk aktarımda ve Okuma Köşesi boşsa eski ana sayfanın üç yazısını `home_featured_items` olarak
  yazar; bundan sonra seçim editörün olur (Ana Sayfa Vitrini). Aktarım kaydı varsa hiçbir şey yapmaz ("değişmeyen"),
  editör öne çıkarmaları silse de geri eklemez. Okuma Köşesi panelde zaten doluysa dokunmaz ("atlandı", uyarı).
  Denetimde yazı yoksa hata verir, Okuma Köşesi'nde değilse uyarı verir. Raporda 3 kaynak satırı vardır
  (`docs/gecis.md` §8a).
- Yayın tarihleri değiştirilmedi. Şiirin imza tarihi gerçek tarihtir; "en yeni" kuralı yeni içerik için doğru
  çalışmaya devam eder.
- **Test:** `LegacyFidelityTest` ana sayfadaki Okuma Köşesi kart başlıklarını eski verinin ilk makale, deneme ve
  şiiriyle karşılaştırır; yalnızca-bir-kez ve editör seçimini koruma davranışını da sınar.

### K-DD-06 · Eski sayfa dosyalarının yolları (/x/index.html) tek 301 ile (plan §4.12)
- Eski statik sunucu her sayfayı dosya yoluyla da sunuyordu (`/makale/{slug}/index.html`, `/index.html`). Bu yollar
  404 veriyordu. Yeni rota `site.eski-index` (`routes/site/eski-adresler.php`, `LegacyIndexFileController`)
  `(?:[a-z0-9-]+/)*index\.html` yollarını tek 301 ile eğik çizgisiz adrese, `/index.html`'i `/`'e yönlendirir. Sorgu
  dizesi korunur. Nokta parçası (`..`) içeren yol 404'tür. Apache'de dosya olmadığı için istek zaten `index.php`'ye
  düşer; `.htaccess` değişmedi.
- **Test:** `LegacyUrlMappingTest` 49 eski sayfanın `index.html` yolunu tek 301 ve hedefte 200 ile doğrular.

### K-DD-07 · Üretim ve hazırlıkta tohum aktarımdan önce çalışır (docs/gecis.md §8a, §9)
- **Sorun:** Geçiş listesi `db:seed` çalıştırmıyordu. Yalnızca migrate ve `aktar:hepsi` ile kurulan üretim
  veritabanında menü, rıza metni ve Aydınlatma Metni taslağı yoktu ve site menüsüz açılıyordu.
- **Karar:** §8a "Hazırlıkta" ve §9 "Geçiş günü"ne `php artisan db:seed --force` adımı eklendi; aktarımdan önce
  çalışır. Modül tohumları ortamı denetler: örnek yazı, şiir, eser medyası, etkinlik, geliştirme kullanıcısı ve
  WhatsApp şablonu yalnızca yerelde (veya testte) kurulur (K-A2-16, K-D2-10). Tekrar çalıştırmak zararsızdır.
- **Test:** `LegacyImportTest` "üretim yolu": `APP_ENV=production`, `db:seed --force` → menüler, rıza metni ve taslak
  Aydınlatma Metni var; makale, deneme, şiir, kullanıcı ve WhatsApp şablonu yok → aktarım TAMAM → ana sayfa menüsü
  dolu → tohum ve aktarım ikinci kez çalışınca hiçbir şey değişmez.

### K-DE-07 · Rector önbelleği Docker biriminde
- **Sorun:** Dalga D doğrulamasında `make lint` ve :8080 aynı anda dondu; konteynerlerde CPU sıfırdı, bağlamadaki
  basit bir `ls` saniyeler sürüyordu. Neden K-CD2-03'te kayıtlı: Docker Desktop'ın virtiofs sunucusu depo içindeki
  `.rector-cache` dosyalarında kilitleniyor ve bu, bağlamanın tamamını (Apache dahil) etkiliyor.
- **Karar:** `bin/_lib.sh` PHP konteynerlerine `aykuttosun-rector-cache` adlı Docker birimini `/rector-cache` olarak
  bağlar; `rector.php` bu dizin varsa önbelleği orada, git kökünün özetiyle ayrılmış alt dizinde tutar (worktree'ler
  birbirinin önbelleğine yazmaz). Birim yoksa (ör. Docker dışı çalıştırma) eski `.rector-cache` yolu kullanılır.

## E1 – Gereksinim kapsam denetimi (26-11-2026)

### K-E1-01 · Gereksinim izlenebilirlik matrisi ve kalıcı TG-TST-01 denetimi
- **Karar:** `tests/gereksinim-matrisi.php` betiği [teknik-gereksinimler.md](gereksinimler/teknik-gereksinimler.md) içindeki
  tüm `TG-*` kimliklerini çıkarır, uygulama dizinlerini ve testleri (Pest `->group()` çağrıları ile `.feature` `@TG-*`
  etiketleri) tarayarak [gereksinim-matrisi.md](gereksinim-matrisi.md) belgesini deterministik olarak üretir.
- Kalıcı izlenebilirlik kapısı `tests/Unit/Altyapi/RequirementTraceabilityTest.php` (`TG-TST-01`) her `TG-APP-*` ve
  `TG-SEC-*` kimliğinin gerçek savlar (`expect`/`assert`/`O zaman`) içeren, atlanmamış en az bir otomatik test veya
  senaryo ile eşleştiğini zorlar.

### K-E1-02 · TG-CFG-05 (/health ve APP_DEBUG) ile ortam/süreç gereksinimlerinin durumu
- **Bulgu:** `SecurityServiceProvider::boot()` üretimde `APP_DEBUG=true` olsa bile `app.debug` değerini `false` yapar;
  ancak `/health` uç noktası (`HealthCheck`) yalnızca veritabanı ve migration durumunu denetler, `APP_DEBUG=true`
  durumunda 500 döndürmez. Bu nedenle `TG-CFG-05` matriste `kısmen` olarak işaretlendi; tam davranış E2 güvenlik
  sertleştirme denetiminde ele alınacaktır.
- Ortam ve geçiş prosedürü gereksinimleri (`TG-CFG-01/07/08`, `TG-DB-02`, `TG-ENV-01/04/05/09`, `TG-MIG-01`) matriste
  `elle doğrulanacak` veya `kapsam dışı` olarak gerekçelendirildi; `TG-APP-01..25` ve `TG-SEC-01..18` kimliklerinin
  tamamı (43/43) otomatik testlerle `karşılandı`.

### K-E1-03 · §9.2 ve §9.3 kapsam boşluklarının kapatılması
- **Karar:** `tests/senaryolar/kimlik/giris.feature` dosyasına §9.2 örneğindeki beş hatalı deneme sonrası 1 dakika
  bekleme ve süre dolunca girişin açılması senaryoları (`@TG-SEC-02`) eklendi; adımlar her Livewire isteğini
  bekler ve süre dolumunda yalnızca ileri zaman kaydırması (`/_test/saat`) kullanır (geçmişe sarmak oturum çerezini
  419'a düşürdüğü için gerçek başlangıç saati korunur).
- §9.3 "Okuyucu deneyimi" satırı için `resources/js/site/share.js` içindeki paylaşım bağlantısı kurucusu
  (`buildShareTargets`) dışa aktarılıp `tests/Feature/Site/ReaderExperienceTest.php` ve
  `tests/senaryolar/kabuk/okuyucu-deneyimi.feature` ile yazı boyutu, okuma ilerleme çubuğu, paylaşım menüsü, sesli
  dinleme duraklatma/sarma ve önceki/sonraki geçişi doğrulandı.

## E2 – Güvenlik incelemesi (26-11-2026)

### K-E2-01 · Üretimde APP_DEBUG açıkken /health'in 500 vermesi
- **Sorun:** `SecurityServiceProvider::boot()` üretimde (`APP_ENV=production`) `app.debug` değerini koşulsuz `false`
  yaptığından, `HealthController` `config('app.debug')` değerini her zaman `false` görüyordu; `.env` içinde
  `APP_DEBUG=true` unutulduğunda `/health` 200 dönüyor ve `TG-CFG-05` gereksinimi ("üretimde debug açıkken 500")
  sağlanamıyordu.
- **Karar:** `SecurityServiceProvider::boot()`, `app.debug` değerini `false` yapmadan hemen önce başlangıç değerini
  `security.debug_enabled` anahtarına kaydeder; `HealthController` `production`/`staging` ortamlarında `app.debug` veya
  `security.debug_enabled` `true` ise bilgi sızdırmayan (`{"status":"error"}`, `no-store`, `noindex`) 500 yanıtı verir.

### K-E2-02 · Panel aksiyonlarında çift katmanlı yetkilendirme ve Livewire saldırı testi
- **Sorun:** `Trash` (`retention`, `forceDelete`, `forceDeleteSelected`) ve `ParticipantActions` (`export`, `erase`)
  eylemlerinin bazıları yalnızca `visible(...)` ile gizlenmiş veya satır policy'si üzerinden kontrol edilmişti; Filament
  eylem katmanında açık `->authorize(...)` ve doğrudan Livewire çağrılarını sınayan birleştirilmiş bir Admin yetki
  regresyon paketi yoktu.
- **Karar:** `Trash` ve `ParticipantActions` eylemlerine açık `->authorize(...)` ve sunucu tarafı `abort_unless(..., 403)`
  eklendi; `AdminAuthorizationTest` hem URL hem doğrudan Livewire bileşen/eylem çağrılarıyla Editör rolünü tüm
  yalnızca-Admin uçlarda sınar (`TG-TST-10`, `TG-APP-01`).

### K-E2-03 · Apache statik varlıklarında X-Content-Type-Options: nosniff
- **Sorun:** OWASP ZAP taramasında `[10021]` uyarısı Apache'nin PHP'ye düşmeden doğrudan sunduğu statik dosyalarda
  (`/build/assets/*.woff2`, `/icons/*.png`) `X-Content-Type-Options: nosniff` başlığının bulunmadığını gösterdi.
- **Karar:** `public/.htaccess` içine `<IfModule mod_headers.c>` bloğunda `Header always setifempty X-Content-Type-Options "nosniff"`
  eklendi; PHP yanıtları Laravel `SecurityHeaders` başlığını korurken Apache statik dosyaları da `nosniff` taşır.

### K-E2-04 · Kabul edilen düşük riskli ve tasarımsal ZAP / bağımlılık bulguları
- **Karar:** Aşağıdaki bulgular belgelenmiş risk kabulüyle bırakıldı:
  - ZAP `[10063]` (`Permissions-Policy` yalnızca statik JS varlığında yok): Tüm HTML belgeleri `Permissions-Policy`
    taşır.
  - ZAP `[90004]` (`COEP`/`CORP` yok): `Cross-Origin-Opener-Policy: same-origin` etkindir; `COEP: require-corp`,
    `youtube-nocookie.com` ve Cloudflare Turnstile gömüleriyle uyumsuzluk çıkarabileceğinden uygulanmaz.
  - ZAP `[10049]` / `[10049-3]` / `[120000]` (önbelleklenebilir içerik ve `td-theme` / `td-rs` `localStorage`):
    Kamusal `PageCache` + istek başı taze CSP nonce tasarımı (`K-A2-11`, `K-B1-08`) ve istemci tema/kaydırma
    tercihleridir; hassas veri içermez.
  - `npm audit` (8 `moderate` uyarı, tümü `glob`/`minimatch` üzerinden geliştirme araçlarında): Üretim konteynerine
    yalnızca derlenmiş `public/build` varlıkları girer (`npm audit --audit-level=high` temiz).

## E3 – Performans, erişilebilirlik ve PWA (26-11-2026)

Tüm ölçümler `aykuttosun-e3-prod` (`aykuttosun-app:dev`, `APP_ENV=staging`, `APP_DEBUG=false`, `PAGE_CACHE_ENABLED=true`,
`CACHE_STORE=file`, `PAGE_CACHE_STORE=file`, `docker/php/app.ini`, `:8083`) üretim-benzeri kabı ve `dev_e3` veritabanı üzerinde
yapılmış, doğrulama sonunda kap ve geçici veritabanı temizlenmiştir.

### K-E3-01 · Ziyaretçi JS paketinden kullanılmayan `@alpinejs/csp` kaldırıldı ve ilk boyama `.fade` / `/uygulama` gecikmeleri giderildi
- **Sorun:** İlk Lighthouse mobil denetiminde iki yapısal gecikme saptandı:
  1. `resources/js/site.js` ziyaretçi tarafında hiç kullanılmayan `@alpinejs/csp` paketini (`window.Alpine = Alpine; Alpine.start()`)
     yüklüyor, `site.js` paketini 84,39 kB (27,69 kB gzip) boyutuna şişiriyor ve Lighthouse'ta "unused-javascript (~23 KiB)" uyarısı veriyordu.
  2. `resources/css/site.css` içindeki `.fade` animasyonu tüm içeriği ilk boyamada 300 ms `opacity: 0` ile gizlediği için LCP boyamasını geciktiriyordu.
  3. `/uygulama` sayfasında 3 platform sekmesinin tamamı (`ios`, `android`, `desktop`) ilk boyamada görünür olup `install.js` çalıştıktan sonra
     ikisi gizlendiği için mobilde yüksek düzen kaymasına (`CLS = 0,486`, `perf = 0,79`) yol açıyordu.
- **Karar:**
  - `resources/js/site.js`'ten kullanılmayan `@alpinejs/csp` import/başlatma kaldırıldı; paket **84,39 kB → 13,95 kB** (**4,99 kB gzip**) boyutuna indi.
  - `resources/css/site.css` dokunulmadan `resources/css/site-extra.css`'te `.fade { animation: none; }` eklendi.
  - `resources/views/site/layouts/partials/head.blade.php` içi engelleyici başlangıç betiği boyamadan önce `documentElement.dataset.os` değerini
    belirler; `site-extra.css` etkin olmayan `[data-os-pane]` panellerini ilk boyamadan gizler ve `resources/js/site/install.js` `selectOs()`
    çağrısında `dataset.os` değerini senkronize tutar (`/uygulama` `perf`: `0,79 → 0,95`, `LCP`: `681 ms`).
- **Kanıt (Lighthouse mobil, 3 koşum ortancası, 24 URL):** Tüm 24 URL `.lighthouserc.json` eşiklerini geçti: `performance = 0,95–1,00` (`>= 0,90`),
  `accessibility = 1,00` (`>= 0,90`), `LCP = 642–2195 ms` (`< 2500 ms`), `CLS = 0–0,135`. Tam sayfa önbellekli 22 URL'nin tamamı `X-Page-Cache: HIT`
  döndürdü; 20 URL doğrudan ilk taramada `ttfb = 31–175 ms`, Docker virtiofs geçici I/O sıçraması yaşayan `/uygulama` ve `/sayfa/sikca-sorulan-sorular`
  URL'leri tekrar 3-koşum ölçümünde sırasıyla `ttfb = 131 ms` ve `42 ms` (`curl`: `32,7–68,5 ms`), önbelleksiz `/etkinlik/.../katilim` `265 ms` ve
  `/arama?q=irfan` `101 ms` verdi.

### K-E3-02 · Açık tema kontrastı, başlık hiyerarşisi (`h1 → h2`), klavye odağı ve panel WhatsApp rozeti düzeltildi
- **Sorun:** `axe-core` taramasında 24 ziyaretçi sayfası × 2 tema (`light`/`dark`) × 2 görünüm (`390x844`/`1280x800`) ve 8 panel ekranında şu bulgular çıktı:
  - Açık temada `--gold-text` (`%65`), `.tabbar .on` ve `.sesli-dinle-simge` simgesi WCAG AA 4,5:1 eşiğinin altında kalıyordu; `.fn-back` bağlantısının
    alt çizgisi yoktu (`link-in-text-block`).
  - Birden fazla sayfada (`yazilar/hub`, `sohbet/index`, `sohbet/podcastler`, `etkinlik/*`, `iletisim`, `uygulama`) `h1` ardından `h2` atlanıp `h3` kullanılıyordu.
  - `#tabMenu` düğmesinde `aria-expanded` başlangıç özniteliği eksikti.
  - `/panel/whatsapp-gonderimi` tablosunda "Gönderilmedi" sütunu düşük karşıtlıklı `->placeholder(...)` ile çiziliyordu.
- **Karar:**
  - `site-extra.css`'te `--gold-text` `%55` koyulaştırıldı, `.tabbar .on` eklendi, `.fn-back` altı çizgili yapıldı, `.card h2 { font-size: 1.4rem; }` eklendi;
    `sesli-dinle.css` ve `yazilar.css` simgeleri `var(--gold-text)` kullandı; `tabbar.blade.php` `#tabMenu` için `aria-expanded="false"` eklendi;
    sıralı alt başlıklar `h2` seviyesine alındı; `WhatsAppColumns.php` `->getStateUsing(...)` ile gerçek `BadgeColumn` metin/renk render'ına çevrildi.
- **Kanıt:** Son `axe-core` doğrulamasında 24 ziyaretçi sayfasının **tamamında (96 tarama)** ihlal **0** oldu (`publicAxePagesWithViolations: 0`).
  8 panel ekranında (32 tarama) uygulama/özel bileşen kaynaklı kontrast veya biçim hatası kalmadı (yalnızca Filament çekirdek tablosunun
  `empty-table-header` / `label-content-name-mismatch` ve callout `h4.fi-callout-heading` bulguları sürer). 7 klavye/odak sınamasının tamamı
  (`skip-link`, tema geçişi, mobil çekmece `inert`/odak dönüşü, yazı boyutu, paylaşım diyalogu, ses oynatıcı, katılım formu) hatasız geçti (`keyboardFailures: 0`).
  Kalıcı gerileme testleri `tests/Feature/Site/AccessibilityTest.php` (`TG-TST-10`, `TG-APP-20`, `TG-APP-18`) içine eklendi.

### K-E3-03 · Panel özetinde (`DashboardData::upcomingEvents`) N+1 kaldırıldı; 1x → 10x sorgu bütçesi sabitlendi
- **Sorun:** `DashboardData::upcomingEvents()` her yaklaşan Zoom etkinliği için `EventMessaging::summary()` çağırarak etkinlik başına 4 ek sorgu (N+1) üretiyordu.
- **Karar:** `App\Support\WhatsApp\EventMessaging::summaries(array $eventIds, TemplateType $type): array` toplu sorgu yöntemi eklendi (tek seferde 3 `WHERE IN`
  sorgusu); `DashboardData::upcomingEvents()` ve tekil `summary()` bu yöntemi kullanacak şekilde düzenlendi.
- **Kanıt (`dev_e3` üzerinde önbelleksiz HTTP isteği):** 1x içerik (`9 makale, 4 risale, 55 söz, 16 etkinlik`) ve 10x içerikte (`90 makale, 40 risale, 550 söz, 160 etkinlik`)
  sorgu sayıları birebir sabit kaldı:
  - `/`: `24 → 24` sorgu (`34,45 ms → 18,93 ms`)
  - `/risale/ihsan`: `7 → 7` sorgu (`116,33 ms → 13,56 ms`)
  - `/sozler`: `5 → 5` sorgu (`59,37 ms → 157,08 ms`)
  - `/etkinlikler`: `8 → 8` sorgu (`97,25 ms → 52,38 ms`)
  - `/panel` (önceki `75` sorgudan düşürülerek): `44 → 44` sorgu (`93,79 ms → 52,29 ms`)
  Kalıcı testler `tests/Feature/Site/QueryBudgetTest.php` (`TG-APP-24`) içine eklendi.

### K-E3-04 · PWA manifest, Service Worker ve çevrimdışı önbellek kuralları gerçek Chrome'da doğrulandı
- **Kanıt (`http://localhost:8083`):** `/manifest.webmanifest` HTTP 200 (4 simge, `start_url: "/"`, `display: "standalone"`), `/sw.js` etkinleşti ve sayfayı kontrol
  etti (`td-shell-8c6afc225535`). Çevrimiçi ziyaret edilen `/risale/ihsan` ve `/sozler` Chrome çevrimdışı modunda (`setOfflineMode(true)`) `td-pages` önbelleğinden
  tam metinle açıldı; `/etkinlik/ornek-zoom-dersi-basvuruya-acik/katilim` ve `/arama?q=irfan` önbelleğe alınmayıp `/cevrimdisi` yedek sayfasını gösterdi; `/panel`
  ise Service Worker tarafından tamamen atlanıp ağ hatası verdi.

## E4 – Geçiş provası (26-11-2026)

### K-E4-01 · Üretimde ilk yönetici komutu (`yonetici:olustur`) ve ilk giriş TOTP adımı
- **Sorun:** Üretim paketi `composer install --no-dev` ile derlendiği için `laravel/tinker` içermez; Filament'in
  `make:filament-user` komutu da `role_id` ve `is_active` alanlarını doldurmaz. Ayrıca `K-B1-07` gereği ilk
  yönetici hesabının girişte TOTP kurması `docs/gecis.md` §8'de adım olarak yer almıyordu.
- **Karar:** `App\Console\Commands\CreateAdminCommand` (`php artisan yonetici:olustur`, seçenekler `--ad=`,
  `--eposta=`, `--parola=` ve etkileşimli sorular) eklendi. Komut `Password::default()` ile parola politikasını
  uygular, yinelenen e-postayı reddeder, `RoleName::Admin` rolünü, `is_active = true` ve `email_verified_at`
  değerlerini atar (`User` modeli `Auditable` olduğundan oluşturma `audit_logs`'a düşer) ve TOTP kurulumunu
  hatırlatır. `docs/gecis.md` §8 bu komut ve `K-B1-07` adımıyla güncellendi.
- **Test:** `tests/Feature/Access/CreateAdminCommandTest.php` seçenekli ve etkileşimli oluşturmayı, parola
  politikasını (kısa / HIBP), geçersiz / yinelenen e-posta reddini ve denetim kaydını sınar; üretim `--no-dev`
  paketinde doğrudan `schedule:run` ve `db:seed --force` sonrasında doğrulandı.

### K-E4-02 · Geçiş provası bulguları (Hostinger düzeni, aktarım, yedek, geri dönüş)
- **Prova:** `/tmp/dalga-e-hostinger` altında `.env` (`chmod 600`), boş `app-data/`, `bin/build-package` paketi,
  `aykuttosun-e4-hostinger` (PHP 8.5.13 + Apache `:8084`) ve `prova_e4` / `prova_e4_geri` veritabanlarıyla
  [gecis.md](gecis.md) §1–§11 uçtan uca denendi (ayrıntılar: [gecis-provasi.md](gecis-provasi.md)).
- **Karar:** `public/media/.htaccess` dosyası `app:prepare-directories` tarafından üretildiği için `public/media`
  dosya sayımında `+1` fark oluşturuyordu; `docs/gecis.md` §1 ve §11'de medya dosya sayımı `.htaccess` hariç
  tutulacak şekilde (`! -name .htaccess`) netleştirildi ki yedek manifestindeki `media.count` ile birebir eşleşsin.


## E-E – Dalga E entegrasyonu (26-11-2026)

### K-EE-01 · Eski `listen_counts` tablosunun kaldırılması (`K-DD-04`, `TG-DB-02`)
- **Bağlam:** Dalga D3/D-D1 sonrasında dinleme sayıları `content_stats_daily.listens` kolonuna taşındı ve çalışma zamanı
  kodunda (`app/`, `routes/`, `config/`) `listen_counts` tablosuna hiçbir okuma/yazma kalmadı (`K-DD-04`).
- **Karar:** `database/migrations/2026_11_26_120000_drop_listen_counts_table.php` eklendi; `up()` eski `listen_counts`
  tablosunu kaldırır, `down()` ise `TG-DB-03` gidiş-dönüş denetimi için eski şemayı yeniden kurar. `docs/uygulama-plani.md`
  §3 ve §5 güncellendi. `tests/Feature/Statistics/ListenCountsRemovedTest.php` tablonun kaldırıldığını,
  `ListenCounter` üzerinden `content_stats_daily.listens` artışını ve tek adımlı geri alma/ileri alma döngüsünü doğrular.

### K-EE-02 · E2 ve E4 sonrası izlenebilirlik matrisinin güncellenmesi
- **Karar:** E2 (`K-E2-01`) ile `TG-CFG-05` (`APP_DEBUG=true` iken üretimde `/health` 500 yanıtı) düzeltilip `HealthTest`
  ile test edildiğinden ve E4 ile `yonetici:olustur` (`CreateAdminCommand`) ile `docs/gecis-provasi.md` eklendiğinden,
  `tests/gereksinim-matrisi.php` güncellenerek `docs/gereksinim-matrisi.md` yeniden üretildi (`TG-CFG-05`: `kısmen` →
  `karşılandı`; toplam `karşılandı`: 102, `elle doğrulanacak`: 7, `kapsam dışı`: 2, `kısmen`: 0).

### K-EE-03 · Kabul raporu ve sahibine kalan işler (`E5`)
- **Karar:** TG §12 kabul kriterlerinin, yalnızca depo sahibinin yapabileceği dış ortam adımlarının ve `kararlar.md` ile
  plan §9'daki açık konuların güncel durumu [kabul-raporu.md](kabul-raporu.md) belgesinde toplandı.


## E-D – Dalga E doğrulama düzeltmeleri (26-11-2026)

### K-ED-01 · Apache `public/.htaccess` içinde yinelenen `X-Content-Type-Options` başlığının önlenmesi (`TG-SEC-09`, `TG-APP-21`)
- **Sorun:** E2'de `public/.htaccess` içine eklenen `Header always setifempty X-Content-Type-Options "nosniff"` (`always`
  başlık tablosu), `public/media/.htaccess` (`resources/stubs/media.htaccess`) içindeki `Header set X-Content-Type-Options "nosniff"`
  (`onsuccess` başlık tablosu) ile çakışıyordu. `Tests\Canli\MediaApacheTest` `/media/...` yanıtlarında iki başlığın
  birleştiğini (`nosniff, nosniff`) yakaladı.
- **Karar:** `public/.htaccess` içindeki yönerge `Header setifempty X-Content-Type-Options "nosniff"` (`onsuccess`
  tablosu) olarak güncellendi; böylece `public/media/.htaccess` bulunan dosyalarda tek `nosniff` korunur,
  `/icons/*` ve `/build/*` gibi statik varlıklarda da tek `nosniff` eklenir. `MediaApacheTest` statik varlık kontrolüyle
  genişletildi (`TG-TST-10`, `TG-SEC-09`).

### K-ED-02 · Sözler anlık arama senaryosunda ilk yükleme yazı tipi yarışı (`TG-TST-09`, `TG-APP-22`)
- **Sorun:** `bin/senaryo --mobilde-hepsi` koşumunda `sozler/sozler.feature` ilk örneğinde `cy.intercept('**', ...)`
  sayfanın ilk yüklenişinden hemen sonra gelen gecikmeli `latin-ext.woff2` yazı tipi isteğini yakalayarak 122 senaryo
  içinde tek başarısızlığa yol açtı (sonraki örneklerde yazı tipi tarayıcı önbelleğinde olduğu için geçiyordu).
- **Karar:** `tests/senaryolar/sozler/adimlar/sozler.js` içinde ağ dinleyici (`cy.intercept('**', ...)`) kurulmadan
  önce `cy.document().its('fonts.ready')` beklenir. Dinleyici hâlâ tüm istekleri (`**`) yakalar; eşik veya denetim
  gevşetilmedi.

### K-ED-03 · SVG gzip, tembel toast ikonu, risale kapak ön yüklemesi ve yazı tipi sırası (`TG-APP-24`)
- **Sorun:** Lighthouse mobil ölçümünde (simüle 4G, 1,6 Mbps) iki etken bütçeyi zorluyordu:
  1. `head.blade.php` içinde `@vite` öncesinde yer alan yazı tipi ön yüklemeleri kritik CSS ve LCP görseliyle
     bant genişliğinde yarışıp `/risale/insan` LCP süresini `2561–2635 ms` (`< 2500 ms` üzeri) bandına itiyordu;
     ancak `latin` yazı tipi ön yüklemesi tamamen kaldırıldığında `/makale/sabrin-kiymeti` geç font değişimi
     nedeniyle `perf = 0.89` (`>= 0.90` altı) skoruna geriledi.
  2. Gizli kurulum bildirimindeki (`install-toast.blade.php`) 22,5 KB `icon-192.png` tüm sayfalarda `eager`
     yükleniyor, `public/.htaccess` içinde `image/svg+xml` için `mod_deflate` olmadığı için 16,9 KB başlık logosu
     sıkıştırılmadan (~4,5 KB yerine 16,9 KB) taşınıyor ve `risale.blade.php` kapak görseli `<head>` içinde
     önceden yüklenmiyordu.
- **Karar:**
  - `install-toast.blade.php` görseline `loading="lazy" decoding="async"` eklendi.
  - `public/.htaccess` içine `<IfModule mod_deflate.c>` bloğuyla `image/svg+xml` yanında Apache'nin varsayılan `text/html`,
    `text/css`, `application/javascript`, `application/json`, `application/rss+xml`, `text/xml` ve `application/xml`
    MIME türleri de eklendi (`.htaccess` içindeki `AddOutputFilterByType` sunucu düzeyindeki `deflate.conf` listesini geçersiz kıldığı için).
  - `risale.blade.php` kapak görseline `:priority="true"` (`loading="eager"`, `fetchpriority="high"`) yanında
    `@push('head')` ile `<link rel="preload" as="image" ... fetchpriority="high">` eklendi.
  - `head.blade.php` içinde `@vite` ve `@stack('head')` sırasının **ardından** yalnızca 2 `latin` alt kümesi yazı tipi
    ön yüklemesi (`source-sans-3-normal-latin.woff2`, `cormorant-garamond-normal-latin.woff2`) kondu (`latin-ext`
    ön yüklemesi eklenmedi).
- **Gerileme testleri:** `SiteLayoutTest` ve `KulliyatSiteTest` (`TG-TST-10`, `TG-APP-24`).

### K-ED-04 · Etkinliklerin masaüstü menüde, sayfa altında ve ana sayfada görünürlüğü (`TG-APP-14`, `TG-APP-20`)
- **Sorun:** `/etkinlikler` ve `/etkinlik/{slug}/katilim` çalışır durumda olmasına karşın `SiteShellSeeder` eski statik sitenin menüsünü birebir taşıdığı için `Etkinlikler` yalnızca mobil yan çekmecede (`drawer`) yer alıyordu. `1080px` ve üzerindeki masaüstü ekranlarda çekmece düğmesi ve alt çubuk gizli olduğundan (`site.css`), masaüstü ziyaretçisinin `/etkinlikler` sayfasına ulaşabileceği hiçbir bağlantı yoktu; ana sayfada da yaklaşan etkinlik bölümü bulunmuyordu.
- **Karar:**
  - `SiteShellSeeder::menus()` içinde masaüstü üst menüsüne (`header`, `Sohbetler`'den sonra) ve sayfa altına (`footer`) `Etkinlikler` (`site.etkinlikler`, `match_paths: ['/etkinlik']`) eklendi.
  - Var olan veritabanlarının veri kaybı olmadan güncellenmesi için idempotent `2026_11_27_090000_add_etkinlikler_to_header_and_footer_menus.php` migration'ı eklendi.
  - `site.css` değiştirilmeden `resources/css/site-extra.css` içine `1080px–1240px` kırılımı için dar üst menü boşluk ayarı eklendi (9 öğe taşmadan tek satıra sığar).
  - `HomeController` `EventCatalog::upcoming(limit: 3)` ile yaklaşan ilk 3 görünür etkinliği (`EventPublicView`; Zoom bilgisi sızmaz) ana sayfaya taşır; `resources/views/site/gunluk-hikmet/home.blade.php` içinde `İrfan Meclisleri` sonrasında "Yaklaşan Etkinlikler" bölümü (`Tümü → /etkinlikler` ve kartlarda "Katılım Talebi Oluştur") çizilir (yaklaşan etkinlik yoksa hiç çizilmez).
- **Testler:** `SiteLayoutTest`, `SiteShellSeederTest`, `HomePageTest`, `QueryBudgetTest` ve `tests/senaryolar/etkinlik/katilim-talebi.feature`.


### K-ED-05 · Blok tabanlı kart editöründen tek akışkan zengin metin editörüne geçiş (`TG-APP-07`, `TG-SEC-08`)
- **Sorun:** `ContentBlocks` Filament `Builder` ile her paragrafı ayrı bir kart olarak düzenlettiriyordu; biyografi sayfasında da `Repeater::make('paragraphs')` her paragrafı ayrı kartta açıyordu. Uzun metinlerde paragraflarla tek tek uğraşmak ve `**kalın**` / `*italik*` yazmak kullanıcı deneyimini zorlaştırıyordu.
- **Karar:**
  - Veritabanındaki JSON blok biçimi (`list<array{type, data}>`) ve `BlockRenderer` / `FootnoteNumberer` / `TableOfContents` / `BookSections` / `PdfDrafter` / `LegacyImporter` sözleşmeleri **hiç değiştirilmedi** (sıfır veri göçü, sürüm geçmişi tam uyumlu).
  - Editör sınırında çift yönlü, kayıpsız `App\Domain\Blocks\BlockTipTapConverter` + `BlockDocumentStateCast` / `ParagraphListStateCast` adaptörü eklendi.
  - `ContentBlocks::make()` artık Filament 5'in yerleşik TipTap tabanlı `RichEditor`'ünü (`ContentRichEditor`, `stickyToolbar()`, `json()`) döndürür. Üst araç çubuğu yalnızca sitenin ihtiyaçlarına göre sadeleştirildi: Kalın, İtalik, H2, H3, Madde İşaretli/Numaralı Liste, Arapça, Alıntı, Beyit, Dipnot, İmza, Geri Al/İleri Al (bağlantı, tablo, renk, dosya ekleme ve ham HTML kapalı).
  - Sitenin 5 özel bloğu (`arabicBlock`, `quoteBlock`, `coupletBlock`, `footnoteBlock`, `signatureBlock`) Filament 5'in `window.FilamentRichEditor.tiptap` paylaşımı üzerinden `resources/js/panel/rich-editor-blocks.js` (ek npm paketi olmadan) ve `resources/css/panel-editor.css` ile modal açmadan doğrudan editör içinde düzenlenir.
  - Biyografi sayfasındaki `fields.paragraphs` alanı `ParagraphRichEditor` ile tek akışkan editöre dönüştürüldü (kayıt biçimi `list<string>` olarak korundu).
- **Gerileme testleri:** `BlockTipTapConverterTest`, `ContentBlocksTest`, `WritingPanelTest`, `KulliyatPanelTest`, `PagePanelTest`, `LargeDocumentTest`.

### K-ED-06 · Ana sayfada Günün Sözü konumu ve Sohbetler/Yazılar kart düğmeleri (`TG-APP-06`, `TG-TST-10`)
- **Sorun:** Ana sayfada "Günün Sözü" bölümü "Yaklaşan Etkinlikler" bölümünden sonra yer alıyor, "İrfan Meclisleri" (`Sohbetler`) ve "Okuma Köşesi" (`Yazılar`) kartları ise "İrfan Risaleleri" (`Tefekkür Denizi İrfan Külliyatı`) kartlarındaki altın düğme yerine metin bağlantısı (`.more`) kullanıyor ve farklı içerik uzunluklarında alt hizalama yapmıyordu.
- **Karar:**
  - `resources/views/site/gunluk-hikmet/home.blade.php` içinde "Günün Sözü" bölümü "Günün Âyeti / Günün Hadîs-i Şerîfi" bölümünün hemen arkasına, "İrfan Meclisleri" (`Sohbetler`) bölümünün önüne taşındı.
  - "İrfan Meclisleri" kartlarındaki `Dinle` ve "Okuma Köşesi" kartlarındaki `Oku` bağlantıları, `<a class="card">` bütünlüğü ve erişilebilirlik (`nested-interactive` yok) korunarak "İrfan Risaleleri" ile aynı altın düğme biçimine (`btn btn-gold sm`, sırasıyla `SiteIcon::Headphones` ve `SiteIcon::Book`) dönüştürüldü.
  - `site.css` değiştirilmeden `resources/css/moduller/gunluk-hikmet.css` içinde `.home-cards` / `.card-btns` kurallarıyla düğmeler `.book-btns` gibi kartların altına hizalandı; aynı zeminde art arda gelen günlük hikmet bölümlerinde üst boşluk `.section:not(.alt) + .section.gunun-sozu-bolumu` ile dengelendi.
- **Testler:** `HomePageTest`, `HomeShowcaseIntegrationTest` ve `tests/senaryolar/gunluk-hikmet/ana-sayfa.feature`.

### K-ED-07 · Tefekkürîlik sistem sayfası, menü yerleşimi ve 10 öğeli üst menü ölçümü (`TG-APP-01`, `TG-APP-07`, `TG-APP-20`, `TG-APP-21`, `TG-DB-03`)
- **Sorun:** "Aykut Tosun" biyografi sayfasına benzer biçimde **Tefekkür Denizi İrfan Okulu / Tefekkürîlik** için kalıcı, panelden düzenlenebilir bir sistem sayfasına ve "Aykut Tosun" bağlantısının yer aldığı menülerde hemen sonrasında **"Tefekkürîlik"** öğesine ihtiyaç doğdu. Masaüstü üst menüsünün 9 öğeden 10 öğeye çıkması `1080px` genişlikte `21px` yatay taşmaya yol açıyordu.
- **Karar:**
  - `App\Domain\Pages\PageTemplate::Tefekkurilik` (`tefekkurilik`, sabit adres `/tefekkurilik`, rota adı `site.tefekkurilik`) sistem sayfası eklendi. Silinemez (`SystemPageProtected`), kısa ad ve şablon kilitlidir; isteğe bağlı "Sesli Dinle" (`supportsAudio()`) ve akışkan blok editörü (`hasBody()`) destekler.
  - Varsayılan başlık (`Tefekkür Denizi İrfan Okulu`), kısa ad (`Tefekkürîlik`) ve iki bölümlü metin (`Okulumuz`, `Tefekkürîlik`) `App\Domain\Pages\TefekkurilikPage` sınıfında tutuldu; `PageSeeder` ve `PageFactory` buradan okur, `LegacyPages` ise eski sitenin 3 sayfasını korumaya devam eder.
  - `PageRenderer` `resources/views/site/sayfalar/tefekkurilik.blade.php` şablonunu `AboutPage` + `EducationalOrganization` JSON-LD düğümleriyle çizer; `Sitemap` `/tefekkurilik` adresini `/aykut-tosun` ardından listeler; `PageViewSubjects` sayfa görüntülemelerini otomatik sayar.
  - `SiteShellSeeder::menus()` içinde `MenuLocation::Header` ve `MenuLocation::Drawer` menülerine "Aykut Tosun" öğesinin hemen ardından `Tefekkürîlik` (`site.tefekkurilik`) eklendi (`Tabbar` ve `Footer` değişmedi). Var olan veritabanlarının veri kaybı olmadan güncellenmesi için idempotent ve geri alınabilir `2026_11_30_090000_add_tefekkurilik_page_and_menu_items.php` migration'ı eklendi.
  - `site.css` değiştirilmeden `resources/css/site-extra.css` içinde `>= 1080px` ve `1080px–1240px` kırılımları ayarlandı; 10 öğeli üst menünün `1240px` kap içinde taşmadan tek satıra sığdığı gerçek tarayıcı (Electron/Chromium) ölçümüyle doğrulandı: `1080px` (`ic=1065px`, `brand=185px`, `nav=631px`, `actions=158px`, `gapL=61px`, `overflow=0px`, `wrap=0`), `1241px` (`ic=1226px`, `brand=210px`, `nav=723px`, `actions=167px`, `gapL=84px`, `overflow=0px`), `1280px–1440px` (`ic=1240px`, `gapL=98px`, `overflow=0px`).
- **Testler:** `PageDomainTest`, `PageModelTest`, `PageSiteTest`, `PagePanelTest`, `PageSearchTest`, `SiteLayoutTest`, `SiteShellSeederTest`, `AccessibilityTest`, `SitemapTest`, `PageViewCountingTest` ve `tests/senaryolar/sayfalar/tefekkurilik.feature`.

### K-ED-08 · Zengin metin editöründe medya kütüphanesinden görsel ekleme (`TG-APP-07`, `TG-APP-19`, `TG-SEC-08`)
- **Sorun:** Tek akışkan zengin metin editöründe (`ContentBlocks`) Filament'in ham `attachFiles` aracı güvenlik ve medya bütünlüğü gereği kapalıydı (`K-ED-05`); editörlerin medya kütüphanesindeki görselleri doğrudan metin gövdesine ekleyebilmesi gerekiyordu.
- **Karar:**
  - `BlockType::Image` (`type: "image"`) blok türü eklendi; veritabanı JSON'unda yalnızca kanonik alanlar (`media_id`, `caption`, `alt`) saklanır, ham URL veya serbest HTML saklanmaz (`TG-SEC-08`).
  - `ContentBlocksPlugin` araç çubuğuna `Görsel` düğmesi ve `MediaPicker::imageSelect()` kullanan modal eylemi eklendi (mevcut görsellerde küçük resimli arama ve modal içinden `MediaUploader` ile yeni görsel yükleme).
  - `resources/js/panel/rich-editor-blocks.js` içine `imageBlock` TipTap atomik düğümü eklendi (satır içi önizleme, doğrudan altyazı girişi, `Değiştir` ve `Kaldır` düğmeleri); editörde açılırken önizleme öznitelikleri (`src`, `label`, `mediaAlt`) `BlockMediaResolver` ile tek sorguda doldurulur, kayıtta ayıklanır.
  - `BlockRenderer` gömülü görselleri tek toplu sorguyla yükleyip duyarlı `<figure class="r-fig"><picture>…</picture>[<figcaption>…</figcaption>]</figure>` (WebP `srcset`, `width`/`height`, `loading="lazy"`, satır içi `style` yok) olarak çizer; yalnızca `ready` durumundaki görseller yayımlanır.
  - `HasMedia` içinde `blockContentAttribute()` tanımlı modeller (`Writing`, `Page`, `Book`, `Event`) gövde değiştiğinde gömülü görsel kimliklerini `MediaRole::Image` ile otomatik senkronize eder; böylece metin içindeki görseller medya kütüphanesinde kullanımda görünür, silinemez (`MediaInUse`) ve güncellenince sayfa önbelleğini temizler.
- **Testler:** `BlockModelTest`, `BlockRendererTest`, `BlockTipTapConverterTest`, `ContentBlocksTest` ve `tests/senaryolar/icerik/makale.feature`.

### K-ED-09 · Yönetim › İş Kuyruğu sayfası, GitHub REST API izin listesi ve önbellek koruması (`TG-APP-01`, `TG-APP-05`, `TG-SEC-08`, `TG-SEC-16`, `TG-TST-06`)
- **Sorun:** Yönetim panelinde geliştirme ve hata kayıtlarının (GitHub Issues) izlenmesi ve giriş Özet (`Dashboard`) ekranında açık iş sayısı ile ortalama kapanma süresinin gösterilmesi gerekiyordu. Herkese açık GitHub deposuna tokensız erişimde saatlik 60 istek sınırı bulunduğundan doğrudan her sayfa yüklemesinde istek atılması hem performansı düşürür hem oran sınırına çarpardı.
- **Karar:**
  - `config/services.php` içindeki `outbound_allowlist` listesine `api.github.com` eklendi (`TG-SEC-16`); `services.github` yapılandırması `APP_ENV=testing` altında varsayılan kapalıdır (`TG-TST-06`), testler açıkça etkinleştirip `Http::fake()` ile taklit eder.
  - `App\Support\WorkQueue\GitHubWorkQueueClient` yalnızca Issue kayıtlarını alır (`pull_request` anahtarı taşıyan PR'ları eler), sonuçları kısa süreli taze önbellekte (varsayılan 5 dk) ve uzun süreli bayat kopyada (24 saat) saklar, ilk sayfada `ETag` / `If-None-Match` koşullu isteği göndererek `304 Not Modified` yanıtlarında saatlik kotayı harcamaz; oran sınırı (403/429) veya ağ hatasında bayat önbelleği uyarıyla sunar ve 60 sn geri çekilme uygular.
  - `App\Filament\Pages\WorkQueue` (`NavigationGroup::Administration`, `/panel/is-kuyrugu`) ve `App\Filament\Widgets\WorkQueueOverview` (`pollingInterval = null`, `isLazyLoaded = false`) Yönetici ve Editör'e açıktır (`User::canManageContent()`). Etiketler GitHub hex rengi + WCAG AA kontrast hesaplı Türkçe rozetlerle çizilir; detay modalı salt okunurdur (`App\Support\WorkQueue\WorkQueueMarkdown` ham HTML'i ve harici `<img>` etiketlerini temizleyip/bağlantıya çevirerek panel CSP `img-src` politikasını korur).
- **Testler:** `WorkQueueDomainTest`, `WorkQueueMarkdownTest`, `WorkQueueTest` ve `DashboardWidgetsTest`.

### K-ED-10 · Şiirler sekme yapısı ("Nutuklar ve Hikmetler Divânı") ve üst menü sadeleştirmesi (`TG-APP-10`, `TG-APP-20`, `TG-APP-24`, `TG-DB-03`)
- **Sorun:** Aykut Tosun'a ait manzum eserlerin **Şiirler** ana sekmesi altında iki ana bölüme (**Şiirler** ve **Nutuklar ve Hikmetler Divânı**) ayrılması, Divân bölümünün de **Nutuklar** ve **Hikmetler** alt başlıklarıyla listelenmesi; ayrıca masaüstü üst menüsündeki ayrı **Şiirler** öğesinin kaldırılarak erişimin zaten **Şiirler** kartını barındıran **Yazılar** (`/yazilar`) sayfasından sağlanması istendi (#35).
- **Karar:**
  - Tüm eserler Aykut Tosun'a ait ve aynı manzum (kıta/dörtlük) yapıda olduğundan yeni tablo/içerik türü açılmadan `poems` tablosuna indekslenmiş `category` kolonu (`App\Domain\Poetry\PoemCategory`: `siir`, `nutuk`, `hikmet`; varsayılan `'siir'`) eklendi (`2026_11_30_180000_add_category_to_poems_table.php`). Mevcut şiirler veri kaybı olmadan `siir` kategorisinde kalır; önceki/sonraki geçişleri (`previousVisible`/`nextVisible`) aynı kategori içinde çalışır.
  - Ziyaretçi rotaları: `/siirler` (`site.siirler`, 1. sekme), `/siirler/divan` (`site.siirler.divan`, 2. sekme — Nutuklar ve Hikmetler alt başlıklarını tek sorguda birlikte listeler), `/siirler/nutuklar` (`site.siirler.nutuklar`) ve `/siirler/hikmetler` (`site.siirler.hikmetler`). Okuma sayfaları (`/siir/{slug}`) kategoriye göre dinamik alt başlık, breadcrumb ve JSON-LD (`genre`) üretir; `Sitemap` ve `ShowcaseCard::label()` güncellendi.
  - `SiteShellSeeder::menus()` ve idempotent/geri alınabilir `2026_11_30_180010_update_siirler_menus_for_divan.php` migration'ı ile masaüstü üst menüsünden `Şiirler` kaldırıldı (9 öğe), `Yazılar` öğesinin `match_paths` listesine `/siir` ve `/siirler` eklendi; mobil yan menüde (`Drawer`) `Şiirler` grup başlığı altında `Şiirler` (`/siirler`) ve `Nutuklar ve Hikmetler Divânı` (`/siirler/divan`) alt bağlantıları oluşturuldu.
  - `PoemResource` ve `ListPoems` ekranına zorunlu `Bölüm` seçimi, tablo rozeti/filtresi ve `Tümü / Şiirler / Nutuklar / Hikmetler` sekmeleri eklendi; sekme stilleri `site.css` değiştirilmeden `resources/css/moduller/siir.css` içinde tanımlandı.
- **Testler:** `PoemCategoryTest`, `PoemModelTest`, `PoemSiteTest`, `PoemPanelTest`, `SiteLayoutTest`, `SitemapTest`, `WritingPagesTest` ve `tests/senaryolar/siir/okuma.feature`.

### K-ED-11 · Sözler sayfasında kalıcı kalp beğenisi ve "En çok beğenilen sözler" istatistiği (`TG-APP-25`, `TG-SEC-07`, `TG-SEC-10`, `TG-DB-02`, `TG-DB-03`)
- **Sorun:** Ziyaretçilerin `/sozler` sayfasındaki sözleri hem tarayıcıda hem telefona kurulu PWA'da kalıcı olarak beğenebilmesi ve yönetim panelindeki İstatistikler ekranında en çok beğenilen sözlerin dönem filtresiyle görülebilmesi istendi (#42); ancak ziyaretçi sitesi çerezsiz/oturumsuz ve tam sayfa önbelleklidir (`CachePublicPage`), CSRF istisna listesi kesinlikle boş kalmalıdır.
- **Karar:**
  - Kişisel kalp durumu tarayıcı/PWA `localStorage` deposunda (`resources/js/site/storage.js`: `td-soz-begeniler` ve sunucuya bildirilmiş kimlikler için `td-soz-begeniler-gonderilen`) tutulur. Kartlarda ziyaretçiye toplam sayı gösterilmediğinden `/sozler` HTML çıktısı özdeş kalır; tam sayfa önbelleği ve çevrimdışı PWA desteği bozulmaz, ek sorgu gelmez.
  - Sunucu sayacı yalnızca artıran (`+1`) günlük atomik sütun olarak `content_stats_daily.likes` (`2026_12_01_090000_add_likes_to_content_stats_daily_table.php`) üzerinde tutulur; aynı cihazdan aç/kapa tekrarı `td-soz-begeniler-gonderilen` ile filtrelenir.
  - `POST /i/begen/soz/{id}` (`routes/site/begen.php`, `SayingLikeController`, `SayingLikeCounter`) oturumsuz `site` grubu + `StrictThrottle::class.':begeni'` (IP başına 60/dk) ile çalışır; `HumanVisit` bot/prefetch isteklerini süzer, yalnızca yayındaki (`visible`) sözlere `204 No Content` + `Cache-Control: no-store, private` + `X-Robots-Tag: noindex` döner, CSRF istisna listesi boş kalır.
  - `ContentStatsReport` (`begenilen_sozler` grubu, `totals`, `daily`), `Statistics`, `TopContentTable`, `StatisticsTotals` (`istatistik-begeni`) ve `StatisticsChart` güncellendi; `SiteIcon::Heart` eklendi ve stiller `site.css` değiştirilmeden `resources/css/moduller/sozler.css` içine yazıldı.
- **Testler:** `SayingLikeEndpointTest`, `SayingsPageTest`, `StatisticsReportTest`, `CsrfTest`, `tests/senaryolar/sozler/sozler.feature` ve `tests/senaryolar/operasyon/yonetim.feature`.

### K-ED-12 · Tefekkürîlik altında dinamik alt sekmeler (`TG-APP-01`, `TG-APP-03`, `TG-APP-07`, `TG-APP-20`, `TG-DB-03`, `TG-TST-10`)
- **Sorun:** `/tefekkurilik` sayfasındaki tek metin içinde yer alan "Okulumuz" ve "Tefekkürîlik" bölümlerinin ayrı alt sekmelere bölünmesi (`Tefekkürîlik`, `Tefekkürîliğin Sembolü`, `Tefekkür Denizi İrfân Okulu`) ve editörlerin yeni alt sekmeleri kod değişikliği olmadan yönetim panelinden ekleyip sıralayabilmesi, gizleyebilmesi ve önizleyebilmesi istendi (#44).
- **Karar:**
  - Yeni tablo açılmadan `App\Domain\Pages\PageTemplate::TefekkurilikAlt` (`tefekkurilik-alt`, URL öneki `/tefekkurilik/`, rota `site.tefekkurilik.alt`) şablonu eklendi; `PageTemplate::creatableCases()` panelde `Genel sayfa` ile birlikte `Tefekkürîlik alt sekmesi` oluşturmaya izin verir, silinebilir ve `sort_order` ile sıralanır.
  - Kök `/tefekkurilik` sayfası yalnızca Tefekkürîlik metnini (başlık `Tefekkürîlik`, 3 paragraf) taşır; varsayılan iki alt sekme (`tefekkuriligin-sembolu` — başlangıçta boş gövde, sıra `10`; `tefekkur-denizi-irfan-okulu` — okul tanıtım metni, sıra `20`) `TefekkurilikPage::subPages()` üzerinden `PageSeeder` ve idempotent/geri alınabilir `2026_12_01_100000_split_tefekkurilik_into_tabs.php` migration'ıyla eklenir (mevcut kök metin editör tarafından özelleştirilmişse dokunulmaz).
  - `Page::scopeTefekkurilikTabs()` tek hafif sorguyla (`id, template, slug, title, nav_label, sort_order`) kök + yayındaki alt sekmeleri sıralar (`N+1` yok); `PageRenderer` hem kök hem alt sekme sayfalarını `site.sayfalar.tefekkurilik` görünümünde bağlantı tabanlı (`<a>` + `aria-current="page"`) `site.sayfalar.partials.tefekkurilik-tabs` çubuğuyla çizer, yalnızca tek sekme varsa çubuğu gizler, taslak/zamanlanmış önizlemede önizlenen sekmeyi çubukta etkin gösterir.
  - Alt sekmelerde 3 seviyeli yol izi (`Ana Sayfa / Tefekkürîlik / …`), `AboutPage` + `isPartOf` JSON-LD, `Sitemap` (kökten hemen sonra), `PageViewSubjects` sayfa görüntüleme sayımı ve `SiteNavigation::DETAIL_ROUTES` etkin menü eşlemesi (üst/yan menüde tek `Tefekkürîlik` öğesi korunur) çalışır.
  - `PageForm`, `ListPages` (`Tümü / Tefekkürîlik / Genel sayfalar / Sistem sayfaları` sekmeleri ve `"Yeni Tefekkürîlik sekmesi"` kısayolu) ve `PageResource` (`Sıra` sütunu) güncellendi; `flex-wrap` destekli sekme stilleri `site.css` değiştirilmeden `resources/css/moduller/sayfalar.css` içinde tanımlandı.
- **Testler:** `PageDomainTest`, `PageModelTest`, `PageSiteTest`, `PagePanelTest`, `PageSearchTest`, `SiteLayoutTest`, `SitemapTest`, `PageViewCountingTest`, `AccessibilityTest` ve `tests/senaryolar/sayfalar/tefekkurilik.feature`.

### K-ED-13 · Panel düzenleme fiilî yayın durumu, 12 saatlik oturum süresi ve site geneli kart düğmeleri (`TG-APP-02`, `TG-SEC-04`, `TG-TST-10`)
- **Sorun (#53):**
  1. Tarihi gelmiş `Scheduled` içerikler liste tablosu (`ContentTable`), durum süzgeci ve genel aramada `effectiveStatus()` ile `"Yayında"` görünürken, tüm içerik düzenleme sayfaları (`EditContentRecord` + `PublicationFields`) ham `status` değerini (`scheduled`) yüklediği için "Durum" açılır listesi `"Zamanlanmış"` gösteriyordu; ayrıca kayıt sonrası durum makinesinin normalleştirdiği `status`/`published_at` değerleri formda yenilenmiyordu.
  2. Yönetim panelindeki 30 dakikalık oturum hareketsizlik sınırı (`K-B1-05`) günlük içerik düzenleme akışında fazla kısa kaldığı için 12 saate (720 dakika) çıkarılması istendi.
  3. `/yazilar` ve `/sohbetler` kartlarında ana sayfadaki (`K-ED-06`) alta hizalı altın düğmeler yerine eski `.more` metin bağlantıları kalmıştı.
- **Karar:**
  - `PublicationFields::effectiveStatus(?Model $record)` eklendi; `PublicationFields::statusOptions()` ve `EditContentRecord::mutateFormDataBeforeFill()` fiilî yayın durumunu (`effectiveStatus()`) kullanır. `EditContentRecord::afterSave()` kayıt sonrası `slug` ile birlikte `status` ve `published_at` alanlarını da yeniler.
  - `config/session.php` varsayılanı ve `.env.example` içindeki `SESSION_LIFETIME` değeri `30` → `720` (12 saat) olarak güncellendi (`K-B1-05` hareketsizlik süresinin yerine geçer; `HttpOnly`/`Secure`/`SameSite=Lax`, oturum yenileme, "Beni hatırla" olmaması, polling'in kapalı kalması ve `SessionTerminator` korundu).
  - `resources/css/site.css` değiştirilmeden `resources/css/site-extra.css` içine ortak `.card-grid` / `.card-btns` alt hizalama kuralları eklendi; `resources/views/site/yazilar/hub.blade.php` (`/yazilar`) ve `resources/views/site/sohbet/index.blade.php` (`/sohbetler`) kartlarındaki `.more` bağlantıları `<a class="card">` bütünlüğü ve `nested-interactive` erişilebilirliği korunarak alta hizalı altın düğmelere (`btn btn-gold sm`) dönüştürüldü; `/podcastler` kartlarındaki düğmeler de `.card-grid` + `.card-btns` ile alta hizalandı.
- **Testler:** `PanelKitTest`, `DailyWisdom/PanelTest`, `SessionTest`, `ConfigurationTest`, `LoginThrottleTest`, `WritingPagesTest`, `TalkSeriesSiteTest`, `tests/senaryolar/icerik/makale.feature` ve `tests/senaryolar/sohbet/sohbet-sayfasi.feature`.

### K-ED-14 · Kitaplar sayfasında dinamik külliyat serisi sekmeleri (`TG-APP-02`, `TG-APP-03`, `TG-APP-20`, `TG-APP-21`, `TG-APP-25`, `TG-DB-03`, `TG-TST-10`)
- **Sorun (#59):** `/kitaplar` sayfasında tüm külliyat serileri ("İrfan Risaleleri" ve "İlmî ve Tasavvufî Eserler") tek sayfada alt alta listeleniyordu. `/tefekkurilik` sayfasındaki bağlantı tabanlı dinamik sekme çubuğuyla (`K-ED-12`) tutarlı biçimde her serinin kendi sekmesinde listelenmesi ve varsayılan sekmenin ilk görünür seri ("İrfan Risaleleri") olması istendi.
- **Karar:**
  - `routes/site/kulliyat.php` içinde `GET /kitaplar/{slug}` (`site.kitaplar.seri`, `site` middleware grubu) eklendi; `KulliyatController::index(?string $slug = null)` ve `KulliyatPages::shelves()` sıralamadaki (`sort_order`, `id`) ilk görünür `BookSeries` kaydını `/kitaplar` üzerinde varsayılan sekme olarak açar, diğer görünür serileri `/kitaplar/{slug}` altında sunar, varsayılan serinin kendi slug adresini (`/kitaplar/irfan-risaleleri`) tekil kanonik URL için `/kitaplar` yoluna `301` yönlendirir ve görünmeyen/olmayan slug'larda `404` döner.
  - `KulliyatCatalog::visibleSeries()` ve `loadVisibleBooks()` yalnızca seçili serinin görünür eserlerini kapak/PDF medyalarıyla yükler (`N+1` yok); `BookSeriesPreviewController` (`KulliyatPages::previewSeries()`) taslak/zamanlanmış seri önizlemesinde önizlenen seriyi sekme çubuğunda kendi sırasında ve etkin gösterir.
  - `resources/views/site/kulliyat/partials/tabs.blade.php` bağlantı tabanlı (`<a>` + `aria-current="page"`) sekme çubuğunu çizer ve yalnızca 1 görünür seri varsa gizler; `site.css` değiştirilmeden `resources/css/moduller/kulliyat.css` içine `flex-wrap`, açık/koyu tema WCAG AA ve `prefers-reduced-motion` uyumlu `.kulliyat-tabs` stilleri eklendi; erişilebilirlik başlık sırası (`h1 -> h2`) için "Yakında…" ve boş durum kartları `<h2>` kullanır.
  - Mobil yan menüdeki (`MenuLocation::Drawer`) `Kitaplar` alt bağlantıları `SiteShellSeeder` ve idempotent/geri alınabilir `2026_12_03_090000_update_kitaplar_drawer_menu_for_tabs.php` migration'ı ile `/kitaplar` (`site.kitaplar`) ve `/kitaplar/ilmi-ve-tasavvufi-eserler` adreslerine güncellendi; `SiteNavigation::DETAIL_ROUTES` (`site.kitaplar.seri`), `KulliyatMeta` (etkin seri başlık/açıklama/canonical/JSON-LD ve ikincil serilerde 3 seviyeli yol izi), `Sitemap` (ikincil görünür seriler) ve `PageViewSubjects::SLUG_ROUTES` (`site.kitaplar.seri`) güncellendi.
- **Testler:** `KulliyatSiteTest`, `SiteLayoutTest`, `SiteShellSeederTest`, `SitemapTest`, `AccessibilityTest`, `PageViewCountingTest` ve `tests/senaryolar/kulliyat/kitaplar.feature`.

### K-ED-15 · İş akışları: hız, önbellek maliyeti, dayanıklılık ve güvenlik iyileştirmeleri (`TG-CI-01..09`, `TG-GIT-09`, `TG-SEC-17`, `TG-TST-10`)
- **Sorun:**
  1. `CI` kritik yolu (`test-component` `10m 14s` → `kapsam` `1m 08s`) ~11,5 dk sürüyordu: `FeatureA`/`FeatureB` ve `bin/migrate-roundtrip` sırayla koşuyor, `kapsam` ve `lint-meta` gereksiz yere `composer install` çalıştırıyor, `lint-php` PHPStan/Rector önbelleğini saklamıyor ve `.dockerignore` olmadığı için Buildx tüm çalışma dizinini tarıyordu.
  2. Tüm paralel işler `hazirlik` içinde eşzamanlı önbellek yazmaya çalışıyor ve `.dockerbuild` özet artefaktları üretiyordu; `cypress/included` imajı `nightly.yml` ve `deploy.yml`'de önbelleklenmiyordu.
  3. Gecelik `nightly.yml` koşumlarında üç kırılma vardı: mobilde (`390×844`) RichEditor araç çubuğu taşması nedeniyle `icerik/makale.feature` düşüyor ve Linux'ta root sahipli `indirilenler` (`0700`) yüzünden artefakt yüklemesi `EACCES` ile kırılıyordu; `lighthouse` Hostinger WAF'ından `403` alıyordu; `baglantilar` YouTube'un veri merkezi IP'lerine döndüğü `HTTP/2 protocol error` yüzünden başarısız oluyordu. Ayrıca `etiketle.sh` yeniden çalıştırılan `production` işlerinde aynı commit'e ikinci bir sürüm etiketi basabiliyordu.
  4. Geçiş sonrası işlevi kalmayan `sync-tefekkurdenizi.yml` `persist-credentials: true` ile zizmor `artipacked` istisnasına ihtiyaç duyuyordu; `deploy.yml` ref/SHA doğrulaması ve `is-akislarini-bekle.sh` paralel/yeniden denemeli sorgulama eksikti.
- **Karar:**
  - `.dockerignore` eklendi; `docker/php/tools.ini` içinde araçlar için CLI OPcache açıldı; `docker-compose.yml` içindeki `mariadb:11.8` test konteynerine `--skip-log-bin` ve `--innodb-flush-log-at-trx-commit=2` eklendi.
  - `bin/test` içine `TEST_TOKEN` yalıtımı (`DB_DATABASE`, `TEST_TOKEN` ve `--cache-directory`), `phpunit.xml` içine dengelenmiş `FeatureA`/`FeatureB` dağılımı ve `bin/test-component` içine `FeatureA`, `FeatureB`, `bin/migrate-roundtrip` paralel koşumu eklendi; `tests/kapsam.php` doğrudan `CoverageGate.php`'yi yükleyecek biçimde `vendor/autoload.php`'den ayrıldı.
  - `.github/actions/hazirlik/action.yml` salt-okunur `actions/cache/restore`, `deps-cache` ve `cache-write` (varsayılan `false`) ayrımlarıyla güncellendi; `DOCKER_BUILD_SUMMARY: 'false'` ve `provenance: false` eklendi. Paylaşılan `.github/actions/cypress-imaji/action.yml` (`ci.yml`, `nightly.yml`, `deploy.yml`) oluşturuldu; `ci.yml` içinde `lint-meta` PR başlık denetimi en başa alındı ve `lint-php` için `.phpstan-cache` + `rector-cache` önbelleklendi. Araç imajı indirmeleri `bin/_lib.sh` içindeki `at_ensure_image` ile yeniden denemeli hâle getirildi.
  - `resources/css/panel-editor.css` içinde `.fi-fo-rich-editor-toolbar-group` için `flex-wrap: wrap` eklendi; `bin/senaryo` Linux çıkışında `chmod -R a+rX /sonuclar` uygular.
  - `nightly.yml` içinde `lighthouse` işi yerel üretim kipli (`APP_ENV=production`, `APP_DEBUG=false`, `FORCE_HTTPS=false`, ısıtılmış `PageCache`) yalıtılmış konteynere taşındı; `baglantilar` (`lychee`) YouTube alan adlarını hariç tutup yeniden deneme ekledi.
  - `deploy.yml` içine `SURUM` ref doğrulaması (`--end-of-options`), `.github/scripts/*.sh` içine 40 karakterlik hex SHA denetimi, `is-akislarini-bekle.sh` içine tek döngüde hızlı hata ve `gh api` yeniden denemesi, `paketi-yayimla.sh` + `etiketle.sh` içine `published` çıktısıyla mükerrer etiket önleme eklendi.
  - Geçici `sync-tefekkurdenizi.yml` iş akışı ve `.github/zizmor.yml` içindeki `artipacked` istisnası tamamen kaldırıldı; artık depoda `contents: write` yetkisi yalnızca `deploy.yml` içindeki `production` işindedir.
  - Depo birleştirme yöntemi ve `.github/rulesets/main.json` (`allowed_merge_methods`) yalnızca `rebase` (rebase and merge) olacak biçimde güncellendi (`allow_rebase_merge=true`, `allow_squash_merge=false`, `allow_merge_commit=false`).
- **Testler:** `WorkflowsTest`, `GovernanceTest`, `make lint`, `make test`, `bin/senaryo --gorunum mobil -- --spec tests/senaryolar/icerik/makale.feature` ve `make package`.

### K-ED-16 · WhatsApp Business Cloud API entegrasyonunun kaldırılması (#63 / Epic #41; `TG-DB-01..03`, `TG-SEC-07`, `TG-SEC-16`, `TG-TST-01..08`)
- **Bağlam:** Epic #41 kapsamında tüm etkinlik ve üyelik iletişimleri e-posta üzerinden yürütülecek; hâlihazırda kullanılmayan WhatsApp Business Cloud API gönderim altyapısı (Dalga D2) gereksiz bakım, güvenlik ve şema yükü oluşturuyordu.
- **Karar:**
  - Tüm WhatsApp Cloud API kodu (`app/Domain/WhatsApp/*`, `app/Support/WhatsApp/*`, `app/Exceptions/SendingBlocked.php`, `app/Support/Events/MessagingGate.php`, `app/Domain/Events/{MessagingBlock,MessagingEligibility}.php`), Filament ekranları ve genişletmeleri (`WhatsAppSettingsPage`, `EventMessagesPage`, `MessageTemplates/*`, `app/Filament/WhatsApp/*`, `AppServiceProvider` üzerindeki `EventPanelExtensions` kayıtları), HTTP/kuyruk/dinleyici bileşenleri (`app/Http/Controllers/WhatsApp/*`, `VerifyWhatsAppSignature`, `routes/site/whatsapp.php`, `SendWhatsAppMessage`, `ScrubMessageDeliveries`, `SecurityServiceProvider::RATE_LIMITS['whatsapp-webhook']`), modeller/policy'ler (`MessageTemplate`, `MessageSend`, `MessageDelivery`, `WebhookEvent`, `Message*Policy`) ve tohumlar (`WhatsAppSeeder`, `SettingsSeeder` ve `EtkinlikSeeder` içindeki `whatsapp.*` kayıtları) kaldırıldı.
  - `docker/whatsapp-mock/`, `docker-compose.yml` içindeki `whatsapp-mock` servisi, `bin/senaryo` içindeki mock konteyner bağlaması, `routes/console.php` içindeki `whatsapp-scheduled-sends` / `whatsapp-prune-webhooks` işleri, `config/services.php` içindeki `whatsapp` bloğu ile `outbound_allowlist` üzerindeki `WhatsAppSettings::outboundHostsFor(...)` çağrısı ve `.env.example` içindeki `WHATSAPP_*` değişkenleri temizlendi.
  - Dashboard (`UpcomingEvents`, `DashboardData`), zamanlanmış iş adları (`ScheduledTaskRuns`), `AuditLogPresenter` ve etkinlik arayüz metinleri (`resources/views/site/etkinlik/*`, `EventForm`, `RegistrationForm`, `RegistrationActions`, `RegistrationTable`, `RegistrationResult`) güncellendi.
  - İleri yönlü ve geri alınabilir `2026_12_04_090000_drop_whatsapp_tables_and_settings.php` migration'ı (`TG-DB-01..03`) ile `webhook_events`, `message_deliveries`, `message_sends` ve `message_templates` tabloları düşürülür, `settings` tablosundaki `whatsapp.*` satırları ve `scheduled_task_runs` tablosundaki eski WhatsApp görev kayıtları temizlenir; önceki `2026_11_25_0900*` migration'larındaki silinen enum sabitleri düz dizgi değerleriyle değiştirilerek sıfırdan kurulum ve gidiş-dönüş (`migrate-roundtrip`) korundu.
  - Herkese açık `App\Domain\Site\ContactChannelType::WhatsApp` (`wa.me` bağlantısı — `/iletisim` ve `/etkinlikler` bilgilendirme kartı) ve `resources/js/site/share.js` paylaşım davranışı dokunulmadan korundu.
  - `TG-APP-17`, `TG-APP-18` ve `TG-DB-08` teknik gereksinimleri kaldırıldı olarak işaretlendi (`RequirementTraceabilityTest` ve `docs/gereksinim-matrisi.md` güncellendi).
- **Testler:** `make lint`, `bin/sast psalm`, `make test` (unit, arch, feature, `migrate-roundtrip`, kapsam eşiği) ve `make senaryo` (Cypress masaüstü + mobil).

### K-ED-17 · Site üyelik sistemi, e-posta doğrulama, isteğe bağlı MFA ve panel kullanıcı listesi (#64 / Epic #41; `TG-APP-01`, `TG-APP-24`, `TG-DB-02`, `TG-DB-03`, `TG-SEC-01..07`, `TG-SEC-09`, `TG-SEC-10`, `TG-SEC-14`, `TG-SEC-15`)
- **Bağlam:** Tevhidhâne etkinliklerine katılım ve site bildirimleri için panel kullanıcılarından (`users`) tamamen yalıtılmış e-posta doğrulamalı üyelik sistemi kurulması ve yönetim panelindeki Kullanıcılar listesinde normal site üyelerinin de izlenebilmesi istendi (#64).
- **Karar:**
  - `members`, `member_password_reset_tokens` ve `blocked_emails` tabloları (`2026_12_04_100000..100020`) ile `config/auth.php` içinde izole `member` guard'ı, `members` provider'ı ve `members` parola sıfırlama aracısı eklendi; `Member` modeli `FilamentUser` uygulamaz ve `/panel`'e erişemez.
  - Saf PHP alan katmanı (`App\Domain\Members\{MemberEmail,MemberStatus,Totp,RecoveryCodes,MemberRedirect}`) eklendi: ek bağımlılık getirmeden RFC 6238 TOTP (HMAC-SHA1, 6 hane, 30 sn, ±1 pencere) ve tek kullanımlık `XXXX-XXXX` kurtarma kodları üretir; QR kodlar `App\Support\Site\QrCode` ile yerel satır içi SVG olarak çizilir (dış servise istek yok, CSP uyumlu).
  - Tüm üyelik rotaları (`routes/site/uyelik.php`) `web` grubunda ve `MemberNoCacheHeaders` (`Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow`) altında çalışır; `ServiceWorker::BYPASS_PREFIXES` listesine eklendi; ana site sayfalarının (`site` grubu, `TG-APP-24`) tam sayfa önbelleği ve güvenlik başlıkları bozulmaz.
  - `LoginThrottle` üye alanı (`member`) ile kademeli kilitleme uygular ve panel `audit_logs` giriş kayıtlarını kirletmez (`AuthenticationAuditor` yalnızca `web` guard başarısızlıklarını kaydeder); parola değişikliği, pasifleştirme, engelleme, `blocked_emails` eklenmesi veya anonimleştirmede `SessionTerminator::terminateMember()` ve `AuthenticateMember` ara katmanı açık üye oturumlarını sonlandırır.
  - Filament panelinde `Etkinlikler › Üyeler` (`MemberResource`), `Etkinlikler › Engellenen E-postalar` (`BlockedEmailResource`) ve `Yönetim › Kullanıcılar` (`ListUsers`) alt bileşeni `SiteMembersTableWidget` eklendi: yöneticiler Kullanıcılar ekranında panel kullanıcılarının yanında normal site üyelerini de arayabilir, süzebilir ve yönetebilir; KVKK JSON dışa aktarma (`MemberDataExport`) ve anonimleştirme (`MemberAnonymizer`) yalnızca etkin Admin yetkisindedir ve `audit_logs` kaydı yazar.
  - KVKK aydınlatma metni ve `EtkinlikSeeder::CONSENT_TEXT` (`2026_12_04_100030_update_kvkk_consent_and_privacy_for_membership.php`) site üyeliği, e-posta doğrulaması, e-posta bildirimleri ve site içi Zoom katılımına göre güncellendi.
- **Testler:** `MembersDomainTest`, `MemberAuthFlowTest`, `MemberAccountAndMfaTest`, `MemberPanelTest`, `tests/senaryolar/uyelik/{uyelik,panel-uyeler}.feature`, `make lint`, `bin/sast psalm`, `make test`, `make senaryo`.

### K-ED-18 · İki sekmeli `/etkinlikler` (Açık Etkinlikler / Tevhidhâne), üye başvuruları ve hibrit e-posta bildirimleri (#65 / Epic #41; `TG-APP-14..16`, `TG-APP-24`, `TG-DB-02`, `TG-DB-03`, `TG-SEC-09`, `TG-SEC-13..15`, `TG-TST-01..10`)
- **Bağlam:** Epic #41 Aşama 3/5 kapsamında etkinlikler herkese açık yayınlar (`Açık Etkinlikler`) ve üyelere özel `Tevhidhâne` sohbet meclisleri olarak iki sekmeye ayrıldı; anonim telefon tabanlı başvuru ve kontenjan/yedek liste karmaşıklığı kaldırılarak üye bazlı 4 durumlu başvuru akışı ile hibrit kuyruklu e-posta bildirimleri eklendi (#65).
- **Karar:**
  - `routes/site/etkinlik.php` üzerinde `/etkinlikler` ve `/etkinlik/{slug}` (`site` grubu, tam sayfa önbellekli, `registration_required = false`, JSON-LD + `sitemap.xml`) korundu; `/etkinlikler/tevhidhane`, `/etkinlikler/tevhidhane/{slug}` ve `POST /etkinlikler/tevhidhane/{slug}/basvur` rotaları `web` grubunda `MemberNoCacheHeaders` (`Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow`) altında açıldı, `ServiceWorker::BYPASS_PREFIXES` ve `SiteRoutes::LINKABLE_WEB_ROUTES` listelerine eklendi; `SiteSearch` ve `Sitemap` Tevhidhâne etkinliklerini dışarıda bırakır.
  - Sekme çubuğu (`resources/views/site/etkinlik/partials/tabs.blade.php`) `.kulliyat-tabs` deseniyle çizilir; mobil yan menü (`SiteShellSeeder` + idempotent/geri alınabilir `2026_12_04_110020_update_etkinlikler_drawer_menu.php`) `Etkinlikler` grubu altında `Açık Etkinlikler` ve `Tevhidhâne` bağlantılarını sunar. Giriş yapmamış veya e-postası doğrulanmamış kullanıcılara Tevhidhâne etkinlik listesi hiç dönülmez; detay ve başvuru uçları `auth:member` + `EnsureMemberEmailIsVerified` ile korunur.
  - Kontenjan ve yedek liste (`capacity`, `default_capacity`, `CapacityGuard`, `RegistrationStatus::Waitlisted`, `EventStatus::Full`, `RegistrationClosure::Full`) kaldırıldı; başvuru iş akışı 4 duruma (`Onay Bekliyor` / `Onaylandı` / `Reddedildi` / `İptal`) indirgendi. `2026_12_04_110000_add_member_id_to_event_registrations_table.php` ile `member_id` (unique `(event_id, member_id)`) eklendi, eski `waitlisted` satırları `pending`'e çevrildi; `email` zorunlu, `phone_e164` isteğe bağlı oldu. `TevhidhaneRegistrar`, `RegistrationApprover`, `RegistrationTransfer` (`member_id` üzerinden), `/hesabim` "Başvurularım" bölümü ve `MemberResource` / `SiteMembersTableWidget` müdavim sayısı eklendi.
  - `2026_12_04_110010_create_email_deliveries_table.php` (`EmailDelivery` + `EmailDeliveryPolicy`) ve `App\Domain\Events\{EmailDeliveryType,EmailDeliveryStatus,EmailErrorSummary,CalendarInvite}` eklendi. Tüm e-posta sınıfları (`EventRegistrationApprovedMail`, `EventReminderMail`, `EventScheduleChangedMail`, `EventCancelledMail`, `EventAnnouncementMail`) `ShouldQueue` uygular ve `SendEventEmail` kuyruk işi (`#[Tries(3)]`, `#[Backoff(60)]`, `sendNow()`) üzerinden gönderilir; `Europe/Istanbul` saatli Türkçe şablonlar ve `.ics` eki yalnızca `joining_note` ile `/etkinlikler/tevhidhane/{slug}` bağlantısını içerir, ham Zoom bilgilerini asla sızdırmaz (`TG-APP-14`).
  - `EventReminderScheduler` `routes/console.php` içinde `event-reminders` adıyla 5 dakikada bir `Schedule::call` ile çalışır (`EventSettings::REMINDER_MINUTES`, varsayılan 60 dk, `EventSettingsPage`'de yapılandırılabilir). Filament tarafında `EmailDeliveriesRelationManager` (yeniden gönder, gönderilmeyenlere onay e-postası, onaylılara duyuru) ve `UpcomingEvents` e-posta özeti eklendi.
  - KVKK anonimleştirmede (`MemberAnonymizer`, `ParticipantAnonymizer` + `ScrubEmailDeliveries`) `email_deliveries` üzerindeki `member_id`, `event_registration_id` ve `error_summary` temizlenir (`TG-SEC-15`); hata özetleri (`EmailErrorSummary`) PII maskeler (`TG-SEC-13`).
- **Testler:** `EventEmailDomainTest`, `TevhidhaneFlowTest`, `EventEmailNotificationsTest`, `EventModelTest`, `EventPublicViewTest`, `EventRegistrationTest`, `EventSiteTest`, `EventPanelTest`, `RegistrationPanelTest`, `tests/senaryolar/etkinlik/*.feature`, `tests/senaryolar/uyelik/*.feature`, `make lint`, `bin/sast psalm`, `make test`, `make senaryo`.

### K-ED-19 · Zoom API, gömülü oda, Webhook kesin tek kullanım kilidi, moderatör kontrolleri ve KVKK temizliği (#66, #67 / Epic #41; `TG-APP-14`, `TG-APP-16`, `TG-APP-24`, `TG-ARC-01..02`, `TG-CFG-09`, `TG-DB-01..03`, `TG-SEC-06..07`, `TG-SEC-09..10`, `TG-SEC-13`, `TG-SEC-15..16`, `TG-TST-01..08`)
- **Bağlam:** Epic #41 Aşama 4–5/5 kapsamında Tevhidhâne Zoom etkinliklerinde ham `zoom.us` bağlantısı ve toplantı şifresi katılımcıyla paylaşılmadan site içi gömülü oda (`@zoom/meetingsdk`) ile katılım sağlanması; katılım anında Zoom Webhook üzerinden senkron `deny` kilidiyle ham `tk` belirtecinin ikinci kez kullanımının kesin engellenmesi; moderatörlerin canlı katılım durumunu izleyip giriş hakkı sıfırlama/iptal edebilmesi ve KVKK anonimleştirmesinde hassas Zoom alanlarının temizlenmesi istendi (#66, #67).
- **Karar:**
  - **Zoom Webhook (`POST /zoom/webhook`, `routes/site/zoom.php`):** Oturumsuz `site` grubunda çalışır (CSRF istisna listesi BOŞ kalır — `K-B1-11`, `CsrfTest`); `StrictThrottle:zoom-webhook` (IP başına 3000/dk; 429 durumunda uyarı günlüğü) ve `VerifyZoomSignature` (`App\Domain\Zoom\ZoomWebhookVerifier`) ile korunur. `VerifyZoomSignature` gövde boyutunu (≤1 MB), zaman damgası tekrar oynatma penceresini (±300 sn) ve `v0:{x-zm-request-timestamp}:{raw_body}` HMAC-SHA256 imzasını (`hash_equals`) doğrular; `endpoint.url_validation` CRC el sıkışmasında `plainToken` → `encryptedToken` HMAC-SHA256 hex ile `200 OK` (`Cache-Control: no-store, private`) döner.
  - **Idempotency ve Senkron `deny` Kilidi (`TG-ARC-02`):** `2026_12_04_130000_create_zoom_webhook_events_table.php` (`ZoomWebhookEvent`) kişisel veri saklamadan yalnızca `event_key` (unique SHA-256), `event_type`, `zoom_meeting_id`, `event_join_pass_id` (nullable FK), `processed_at` ve `created_at` alanlarını tutar; 90 günü geçen satırlar `routes/console.php` içindeki `zoom-prune-webhooks` (her gece İstanbul 03:30, `Schedule::call`, `ScheduledTaskRuns::LABELS`) göreviyle silinir. `ZoomWebhookProcessor`, olay kaydı (yalnızca `UniqueConstraintViolationException` mükerrer sayılır) ve yerel `EventJoinPass` güncellemelerini (sıra dışı olaylara karşı zaman damgası korumalı, `zoom_registrant_id` geri yazmadan) `DB::transaction()` içinde yürütür; işlem başarıyla kesinleştikten sonra Hostinger 1 dakikalık cron kısıtı nedeniyle **senkron olarak** toplam 2 sn bütçeyle (kısa kilit beklemesi ve 401 yenileme atlanarak; geçici ağ/429/5xx/bayat-401 hatasında `SyncZoomRegistrantStatus` kuyruk yedeğiyle, son deneme hatasında `failed()` uyarı günlüğüyle) `PUT /v2/meetings/{meetingId}/registrants/status` (`action: "deny"`) çağırır. Yayın öncesi canlı Zoom toplantısında `auto_approve: true` registrant üzerinde `deny` ile `tk` belirtecinin kesin geçersizleştiği doğrulanmalıdır (gerekirse `cancel` aksiyonuna geçilir). `meeting.participant_left` ve `meeting.ended` olayları `left_at` ve `is_in_meeting = false` günceller.
  - **`Site › Zoom Ayarları` (`ZoomSettingsPage`):** Tüm gizli anahtarlar (`ZoomSettings::ENCRYPTED_KEYS`, `webhook_secret_token` dahil) `settings` tablosunda şifreli (`is_encrypted = true`) saklanır ve `config/services.php` (`.env`) yedeğine düşer; salt okunur kopyalanabilir webhook URL alanı (`ZoomConfig::webhookUrl()`, `route('zoom.webhook')`) eklenmiştir.
  - **Filament Canlı Katılım Rozetleri ve Moderatör Aksiyonları:** `RegistrationTable` (`RegistrationsRelationManager` dahil) üzerinde `JoinPassStatus` rozeti (`Henüz Girmedi` / `Oturum Başlatıldı (Kilitli)` / `Odada` / `Çıktı` / `İptal Edildi`) gösterilir. Editör/Admin aksiyonları: **"Giriş Hakkını Sıfırla"** (`JoinPassService::resetPass()` → Zoom API `action: "approve"`, `claimed_at`/`joined_at`/`left_at`/`revoked_at` temizliği, `reset_count++`, isteğe bağlı `JoinPassResetMail` via `EventEmailDispatcher::queueJoinReset()` + `EmailDeliveryType::JoinReset`, `audit_logs` kaydı) ve **"Erişimi İptal Et"** (`JoinPassService::revokeForRegistration()` → Zoom API `action: "deny"`, `revoked_at = now()`, `is_in_meeting` korunur ve devam eden toplantıdaki katılımcının Zoom içinden çıkarılması gerektiği modalda belirtilir, `audit_logs` kaydı); `AuditLogPresenter` özetleri Türkçe biçimlendirir.
  - **KVKK Temizliği ve Gizlilik Mimari Testleri (`TG-SEC-15`, `TG-APP-14`, `TG-SEC-16`):** `App\Listeners\ScrubEventJoinPasses` dinleyicisi `MemberAnonymized` ve `ParticipantAnonymized` olaylarında silinmemiş Zoom toplantıları için `App\Jobs\DeleteZoomRegistrant` (`DELETE /v2/meetings/{meetingId}/registrants/{registrantId}`, `accept404: true`) kuyruk işini planlar ve yerel `event_join_passes` satırlarındaki `zoom_join_url` ve `zoom_registrant_id` alanlarını temizler (bilinen sınır: süresi dolmuş/arşivlenmiş geçmiş Zoom toplantılarında Zoom API silmeyi reddederse Zoom'un kendi saklama süresi geçerlidir). `tests/Arch/ZoomPrivacyTest.php` Zoom kodunun yalnızca Laravel `Http` facade'ını kullandığını (`OutboundAllowlist`), herkese açık görünümlerin, `EventPublicView`, site haritası, arama ve tüm e-postaların ham Zoom bilgisi sızdırmadığını ve `ZoomWebhookEvent` modelinin kişisel veri içermediğini doğrular.
- **Testler:** `ZoomDomainTest`, `ZoomSettingsPageTest`, `ZoomMeetingProvisioningTest`, `ZoomJoinFlowTest`, `ZoomSecurityHeadersTest`, `ZoomWebhookAndModeratorTest`, `EventPrivacyTest`, `ZoomPrivacyTest`, `CsrfTest`, `RouteGroupsTest`, `ScheduleTest`, `ScheduledTaskRunsTest`, `tests/senaryolar/etkinlik/zoom-katilim.feature`, `make lint`, `bin/sast psalm`, `make test`, `make senaryo`.

### K-ED-20 · Zoom odası sınırsız yeniden giriş, çoklu cihaz, host öncesi katılım, tam çerçeve odak modu ve sessiz ses bağlantısı (#75 / Epic #41; `TG-APP-14`, `TG-APP-16`, `TG-APP-24`, `TG-ARC-02`, `TG-SEC-06`, `TG-SEC-09`, `TG-TST-01..08`)
- **Bağlam:** Gerçek kullanımda tek kullanımlık kilit (`meeting.participant_joined` → senkron `deny` + yerel `isLocked()`) ve `join_before_host: false` zorunluluğunun bağlantısı kopan veya erken giren onaylı üyeleri engellediği, `.wrap.narrow` (`740px`) + `SharedArrayBuffer` uyarı kartının Zoom sahnesini merkeze sıkıştırdığı ve "Sese Katıl" düğmesinin mikrofonu açık başlattığı görüldü (#75).
- **Karar:**
  - **Sınırsız yeniden giriş ve çoklu cihaz:** `ZoomWebhookProcessor::handleParticipantJoined()` içindeki otomatik `deny` çağrısı ve `SyncZoomRegistrantStatus` kuyruk işi kaldırıldı; `EventJoinPass::isLocked()`, `ZoomRoomState::LOCKED`, `JoinButtonState::LOCKED` ve `JoinPassConflictException::alreadyClaimed()` temizlendi. Onaylı üye `join_window_minutes` (varsayılan 15 dk) açılış penceresinde daha önce girip çıkmış olmasına bakılmaksızın saklı `zoom_join_url`/`tk` belirteciyle (Zoom'un günlük 3 registrant/kişi limitine takılmadan) sınırsız kez yeniden katılabilir. Canlı katılım telemetrisi (`joined_at`, `left_at`, `is_in_meeting`) ve yöneticinin `"Erişimi İptal Et"` (`deny` + `revoked_at`) / `"Erişimi Yeniden Aç"` (`approve` + `revoked_at = null`) kontrolleri korunur.
  - **Host öncesi katılım ve girişte sessiz mikrofon:** `ZoomMeetingProvisioner::securitySettings()` içinde `allow_multiple_devices: true`, `join_before_host: true`, `jbh_time: 0`, `waiting_room: false` ve `mute_upon_entry: true` ayarlanır (`waiting_room: false`, Zoom'un Waiting Room önceliğinin `join_before_host`'u ezmesini önler). Mevcut yaklaşan toplantıları güncellemek için `php artisan zoom:sync-meetings` komutu (`SyncZoomMeetingsCommand` → `ZoomMeetingProvisioner::syncUpcomingMeetings()`) eklendi. Bilinen `@zoom/meetingsdk/embedded` sınırları: tarayıcı Autoplay politikası nedeniyle tıklamadan otomatik ses bağlantısı desteklenmez ve ilk "Sese Katıl" tıklamasında tarayıcı mikrofon izni isteyebilir; ancak `mute_upon_entry: true` sayesinde SDK `joinOrLeaveVoip(true, true)` çağırarak sesi açarken mikrofonu kapalı (sessiz) başlatır.
  - **Odak / tam çerçeve modu:** `resources/views/zoom/katil.blade.php` üzerindeki `SharedArrayBuffer` uyarı kartı (`data-zoom-sab-warning`) kaldırıldı. Toplantı açıldığında `body.zoom-oda-aktif` sınıfı `.page-head` başlığını ve `.wrap.narrow` kısıtını kaldırarak `.zoom-oda-kap` alanını tam genişlik ve kullanılabilir ekran yüksekliğine (`100dvh - 60px`, mobilde tabbar hariç) genişletir. `resources/js/zoom-room.js` `disableDraggable: true` + `anchorPosition: { top: 0, left: 0 }` + `ResizeObserver` (`updateVideoOptions`) ile Zoom bileşenini çerçeveye dinamik oturtur; `Closed` olayında odak modundan çıkarak sayfayı yenilemeden tekrar katılmaya izin verir.
- **Testler:** `ZoomDomainTest`, `ZoomMeetingProvisioningTest`, `ZoomJoinFlowTest`, `ZoomWebhookAndModeratorTest`, `ZoomPrivacyTest`, `tests/senaryolar/etkinlik/zoom-katilim.feature`, `make lint`, `make test`, `make senaryo`.

### K-ED-21 · Gecelik Lighthouse mobil LCP düzeltmesi: Türkçe yazı tipi alt kümeleri, tembel uygulama kartı simgesi ve rapor artefaktı (`TG-APP-24`, `TG-CI-08`, `TG-TST-10`)
- **Sorun:** `Gecelik` (`nightly.yml`) iş akışının `lighthouse` işi her gece yalnızca ana sayfada (`http://127.0.0.1:18080/`) `largest-contentful-paint <= 2500 ms` eşiğini `~2629–2636 ms` ile aşarak başarısız oluyordu. Kök neden iki etkendi:
  1. `resources/css/fonts.css` içindeki `latin-ext` aralığı 300–560 gliflik tüm Avrupa/Vietnam genişletmesini (`source-sans-3-normal-latin-ext.woff2` 60 KB, `cormorant-garamond-normal-latin-ext.woff2` 34 KB, `cormorant-garamond-italic-latin-ext.woff2` 20 KB) içerdiğinden yalnızca 5 Türkçe harf (`Ğğ`, `İ`, `Şş`) yüzünden ana sayfa ilk boyama öncesi **7 yazı tipinde 227 KB** indiriyordu (LCP öğesi `.hero .lead` italik Cormorant Garamond kullanır).
  2. Ana sayfanın en altındaki `.app-card` içindeki `icon-192.png` (22,5 KB) `loading="lazy" decoding="async"` taşımadığı için ilk dalgada istek kuyruğuna giriyordu.
  3. Ek olarak `nightly.yml` içindeki `actions/upload-artifact` adımı `.lighthouseci/` gizli dizini için `include-hidden-files: true` vermediğinden rapor artefaktı hiç yüklenmiyordu.
- **Karar:**
  - `Cinzel`, `Cormorant Garamond` (normal ve italik) ve `Source Sans 3` için yalnızca Türkçe ek harfleri (`U+011E-011F, U+0130, U+015E-015F` ve varsa `U+20BA` ₺) içeren 4 küçük WOFF2 dosyası (`resources/fonts/*-tr.woff2`, her biri 2,0–3,0 KB) üretildi. `resources/css/fonts.css` içinde bu aralıklar ayrı `@font-face` kurallarına alındı ve `latin-ext` aralığından çıkarıldı (`latin-ext` dosyaları korundu; diğer dillerdeki karakterler gerektiğinde yine indirilir, glif kaybı yoktur).
  - `resources/views/site/gunluk-hikmet/home.blade.php` içindeki ekran dışı `.app-card` görseline `loading="lazy" decoding="async"` eklendi.
  - `.github/workflows/nightly.yml` içindeki `Lighthouse raporu` yükleme adımına `include-hidden-files: true` eklendi.
- **Kanıt (yerel üretim konteyneri, `@lhci/cli@0.15.1` / Lighthouse 12.6.1, 7 URL × 3 koşum ortancası):**
  - `/`: LCP `2636 ms → 1962 ms` (`1961, 1962, 2032 ms`), `perf = 0.94 → 0.99`, yazı tipi toplamı `227 KB → 123 KB`.
  - `/makaleler`, `/sozler`, `/kitaplar`, `/siirler`, `/etkinlikler`, `/uygulama`: tamamı `perf = 1.00`, `a11y = 1.00`, `LCP = 1658–1659 ms`, `lhci assert` hatasız geçti.
- **Testler:** `WorkflowsTest`, `SiteLayoutTest`, `make lint`, `make test`.

### K-ED-22 · Panel içerik formlarında "Yayında" seçiliyken yayın tarihi alanının devre dışı olması (#89; `TG-APP-02`, `TG-TST-10`)
- **Sorun (#89):** Ortak "Yayın" bölümünde (`PublicationFields`) Durum = "Yayında" seçilip ileri bir tarih girildiğinde durum makinesi (`PublicationStateMachine`: *Yayında + ileri tarih = Zamanlanmış*) kaydı "Zamanlanmış" yapıyordu. Kural tutarlı olsa da editörler "Yayında" seçtikleri hâlde kaydın zamanlanmasından ötürü kafa karışıklığı yaşıyordu. Ayrıca ileri tarihli bir "Zamanlanmış" kayıt "Yayında"ya çevrildiğinde formdaki eski tarih korunduğu için kayıt yine "Zamanlanmış" kalıyordu.
- **Karar (yalnızca arayüz; durum makinesi ve `HasPublication` değişmedi):**
  - `PublicationFields::publishedAt()` Durum = "Yayında" iken `disabled()` olur; ileri tarihli yayın yalnızca "Zamanlanmış" ile yapılır. Alan `dehydrated()` ile devre dışıyken de kaydedilir ki temizlenen tarih modele yansısın (Filament devre dışı alanı varsayılan olarak kaydetmez; aksi hâlde modeldeki eski ileri tarih kalır).
  - `PublicationFields::status()` "Yayında"ya geçildiğinde formdaki tarih ileri bir an ise (gösterim saat dilimi, `K-A2-13`) temizler; içerik kaydedildiği an yayına girer. Boş tarih kaydedildiği anı alır, geçmiş tarih (daha önce yayımlanıp taslağa/arşive alınmış içerik, veri aktarımı) korunur.
  - Tarih alanının açıklaması duruma göre değişir: "Yayında" iken neden değiştirilemediğini ve ileri tarih için "Zamanlanmış"ın seçilmesi gerektiğini söyler.
  - Livewire durumu istemci tarafında elle değiştirilirse sunucu kuralı aynen uygulanır (ileri tarih → Zamanlanmış); bu bir yetki sınırı değil, yalnızca kullanılabilirlik düzeltmesidir.
- **Testler:** `PanelKitTest` ("Yayında seçiliyken yayın tarihi alanı devre dışıdır…", "ileri tarihli kayıt Yayında'ya alınınca tarih temizlenir…"); `WritingPanelTest` (arşivdeki ileri tarihli yazı "Yayında"ya alınınca artık hata vermez, hemen yayına girer; elle gönderilen "Yayında + ileri tarih" sunucuda yine reddedilir).

### K-ED-23 · Panel MFA girişinde çift gönderimde yanlış "kod geçersiz" uyarısının önlenmesi (#91; `TG-SEC-05`, `TG-TST-10`)
- **Sorun (#91):** Filament'in `AppAuthentication` bileşeni `OneTimeCodeInput::make('code')->submitOnCompletion()` ile 6. hane girildiğinde formu otomatik gönderir ve `verifyCode(..., shouldPreventCodeReuse: true)` ile kodun zaman dilimini önbelleğe yazar. Panelde SPA kapalı olduğundan Livewire `/panel` yönlendirmesini `window.location.href` ile başlatır; `releaseAfterNavigation` kancası yalnızca `Alpine.navigate` beklediği için `GET /panel` henüz yüklenirken form ve "Girişi doğrula" butonu hemen yeniden etkinleşir. Otomatik gönderimi fark etmeyen kullanıcı refleksle butona tıkladığında veya `Enter`'a bastığında aynı 6 haneli kodla 2. `authenticate()` isteği gider; Laravel 13'ün `PreventRequestForgery` ara katmanı `Sec-Fetch-Site: same-origin` başlığıyla isteği geçirir, `Login::authenticate()` oturumun zaten açılmış olduğunu denetlemediği için kod tekrar kullanım korumasına takılır ve `"Girmiş olduğunuz kod geçersiz."` hatası görünür, hemen ardından 1. isteğin başlattığı yönlendirmeyle panele giriş sağlanır.
- **Karar:**
  - `App\Filament\Auth\Login::authenticate()` başında `Filament::auth()->check()` denetlenir; oturum önceki istekle zaten açılmışsa MFA doğrulaması, hız sınırı ve denetim kaydı yinelenmeden doğrudan `app(LoginResponse::class)` (panel yönlendirmesi) dönülür (`mount()` davranışı ile tutarlı).
  - `App\Filament\Auth\Login::getSubheading()` MFA adımında 6. hane girildiğinde doğrulamanın otomatik başladığını açıkça belirtir.
  - RFC 6238 tekrar kullanım koruması (`shouldPreventCodeReuse: true`) değişmez; henüz oturumu açılmamış yeni bir giriş denemesinde tüketilmiş kod hâlâ reddedilir.
- **Testler:** `TwoFactorTest` ("MFA kodu kabul edildikten sonra aynı kodla gelen ikinci gönderim geçersiz kod hatası vermez (#91)", "MFA doğrulama adımında 6. hanede otomatik gönderim bilgisi gösterilir (#91)", "tüketilmiş MFA kodu oturumu açılmamış yeni bir giriş denemesinde hâlâ reddedilir (#91)").

### K-ED-24 · Gecelik Lighthouse `NO_NAVSTART` hatası: güncel kararlı Chrome (159+) ve Lighthouse CI 13.8.0 (`TG-CI-08`, `TG-TST-09`, `TG-TST-10`)
- **Sorun:** `Gecelik` (`nightly.yml`, koşum `#50000312689`) iş akışındaki `lighthouse` işi `http://127.0.0.1:18080/sozler` 3. koşusunda `@lhci/cli`'ın 3 iç denemesinde de `NO_NAVSTART` (*"Something went wrong with recording the trace over your page load"*) ile başarısız oldu. Kök neden, `ubuntu-26.04` çalıştırıcı görüntüsünde (`20261129.15.1`) önyüklü **Chrome `158.0.8127.88`** ile `SecurityHeaders` ara katmanının (`TG-SEC-09`) gönderdiği `Cross-Origin-Opener-Policy: same-origin` başlığının etkileşimidir: `127.0.0.1` güvenilir kaynak sayıldığı için `about:blank` → `http://127.0.0.1:18080/...` geçişi yeni bir işleyici sürecine (renderer swap) geçer; Chrome `158.0.8127.88`'de izleme oturumu yeni süreçten gelen ilk `navigationStart` olayını kaçırabilmektedir (`GoogleChrome/lighthouse#15382`, Chrome 159+ sürümlerinde giderilmiştir). Ek olarak `treosh/lighthouse-ci-action` 12.6.2 (Lighthouse 12.6.1) güncel Chrome sürümlerinin gerisinde kalıyordu.
- **Karar:**
  - `SecurityHeaders` içindeki `Cross-Origin-Opener-Policy: same-origin` başlığına dokunulmadı (`TG-SEC-09` korunur).
  - `.github/workflows/nightly.yml` içindeki `lighthouse` işine `browser-actions/setup-chrome` (`v2.2.0`, tam SHA sabitli, `chrome-version: stable` → Chrome 159+) eklendi ve kurulan ikilinin yolu `CHROME_PATH` ortam değişkeniyle `treosh/lighthouse-ci-action` adımına verildi.
  - `treosh/lighthouse-ci-action` `12.6.2`'den `13.8.0`'a (`@lhci/cli@0.17.0`, Lighthouse `13.8.0`, tam SHA sabitli) güncellendi.
  - `.lighthouserc.json` içinde `ci.collect.settings.chromeFlags` olarak `"--no-sandbox --disable-dev-shm-usage"` eklendi: Ubuntu 26.04 AppArmor kullanıcı ad alanı kısıtı (`kernel.apparmor_restrict_unprivileged_userns=1`) altında sistem `/usr/bin/google-chrome` dışındaki Chrome for Testing ikilisinin güvenle başlatılmasını sağlar.
- **Testler:** `WorkflowsTest` (`nightly.yml Lighthouse işi güncel kararlı Chrome ve sandbox bayraklarıyla NO_NAVSTART yarışını önler (K-ED-24)`), `make lint`, `bin/test --testsuite=Unit`.

### K-ED-25 · Gecelik `kırık bağlantılar` TCP zaman aşımı: çok çalıştırıcılı yedekleme ve IPv4 kenar doğrulaması (`TG-CI-08`, `TG-TST-09`, `TG-TST-10`)
- **Sorun:** `Gecelik` (`nightly.yml`) iş akışındaki `kırık bağlantılar` (`baglantilar`) işi, canlı site (`https://aykuttosun.org`) üzerinde art arda birçok koşumda (`#50009219652`, `#50454400741`, `#50477625615`, `#50591883721`, `#50619521252`) `client error (Connect): operation timed out` / `tcp connect error: deadline has elapsed` (çıkış kodu `1`) ile başarısız oldu. `#50619521252` koşumundaki tanı çıktısı kök nedeni kesinleştirdi: Azure `southcentralus` çalıştırıcısından ABD ve Avrupa dahil **12/12** farklı Hostinger `hcdn` IPv4 kenar adresinin tamamı TCP SYN aşamasında zaman aşımına uğrarken (`curl: (28) Connection timed out`), aynı saniyede Azure `westus2` üzerinde koşan `güvenlik başlıkları` işi `https://aykuttosun.org/` adresinden <200 ms içinde HTTP 200 aldı. Hostinger `hcdn` güvenlik duvarı, paylaşımlı GitHub Actions çalıştırıcı çıkış IP'lerinin bir bölümünden gelen TCP SYN paketlerini tüm kenarlarda düşürmektedir; bu yüzden aynı VM (aynı çıkış IP'si) içinde yeniden denemek sonuç vermez.
- **Karar:**
  - Canlı tarama adımları `.github/actions/kirik-baglantilar/action.yml` bileşik eyleminde toplandı. Eylem önce yerel ve çok bölgeli DNS (ECS dahil) adaylarından ulaşılabilir IPv4 kenar adreslerini `curl -4 --resolve` ile doğrular, ilk erişilebilir IPv4'ü `/etc/hosts`'a sabitleyerek `AAAA` (IPv6) ve ölü kenarlara düşülmesini önler; 4 ardışık aday da erişilemezse çalıştırıcı çıkış IP'sinin engellendiğini hızlıca saptayıp `durum=erisim-yok` çıktısıyla işi sonlandırır.
  - `.github/workflows/nightly.yml` içinde `baglantilar` (`ubuntu-26.04`) işine ek olarak yalnızca `durum == 'erisim-yok'` durumunda devreye giren 3 taze yedek çalıştırıcı işi eklendi: `baglantilar-yedek-1` (`ubuntu-24.04`), `baglantilar-yedek-2` (`ubuntu-24.04-arm`), `baglantilar-yedek-3` (`ubuntu-26.04`, `son-deneme: 'true'`). Normal koşumlarda ilk iş geçer ve yedekler atlanır.
  - Gerçek kırık bağlantılar (`lychee` çıkış kodu `2`) veya boş sonuç (`Total | 0`) yedek çalıştırıcıya aktarılmadan ilk erişen çalıştırıcıda hemen başarısız olur; tüm 4 bağımsız çalıştırıcı da erişemezse `son-deneme: 'true'` ile iş akışı kırmızıya düşer (gerçek kesinti gizlenmez).
- **Testler:** `WorkflowsTest` (`nightly.yml kırık bağlantılar işi engellenen çalıştırıcı çıkış IP'sinde taze yedek çalıştırıcıya aktarır ve yalnızca geçici girdi hatasında (kod 1) yeniden dener (K-ED-25)`), `actionlint`, `zizmor`, CI `test-unit` ve canlı `nightly.yml` koşumu.

### K-ED-26 · Gecelik `güvenlik başlıkları` TCP zaman aşımı: ortak IPv4 kenar doğrulaması ve çok çalıştırıcılı yedekleme (`TG-SEC-09`, `TG-CI-08`, `TG-TST-09`, `TG-TST-10`)
- **Sorun:** `Gecelik` (`nightly.yml`) iş akışının `#51002043669` koşumunda `kırık bağlantılar` (Azure `eastus`) ilk çalıştırıcıda 27 sn içinde geçerken, aynı saniyede AWS `us-west-2` üzerinde koşan `güvenlik başlıkları` (`guvenlik-basliklari`) işi `.github/scripts/guvenlik-basliklari.sh` içindeki 4 `curl` denemesinin tamamında `curl: (28) Connection timed out after 20001 milliseconds` (çıkış kodu `28`) ile başarısız oldu. Kök neden `K-ED-25` ile aynıdır: Hostinger `hcdn`, paylaşımlı GitHub Actions çalıştırıcı çıkış IP'lerinin bir bölümünden gelen TCP SYN paketlerini düşürmekte ve `guvenlik-basliklari` işi henüz IPv4 kenar doğrulaması ile çok çalıştırıcılı yedeklemeye sahip değildi.
- **Karar:**
  - `K-ED-25`'teki IPv4 kenar keşfi ve `/etc/hosts` sabitleme mantığı `.github/scripts/canli-kenar.sh` ortak betiğine çıkarıldı (`dogrula` / `sabitle`); hem `.github/actions/kirik-baglantilar/action.yml` hem yeni `.github/actions/guvenlik-basliklari/action.yml` bu betiği kullanır.
  - `.github/scripts/guvenlik-basliklari.sh` IPv4'e (`curl -4`), `--connect-timeout 10` ve `-sS` bayraklarına sabitlendi; başlık ihlali (`fail=1`) oluştuysa sonraki HTTP yönlendirme isteğindeki bir ağ zaman aşımı ihlali gölgelemez.
  - `.github/actions/guvenlik-basliklari/action.yml` erişimsiz çıkış IP'sini ~16 sn içinde saptayıp `durum=erisim-yok` döner; gerçek başlık/yönlendirme ihlalleri (çıkış kodu `1`) ve HTTP hataları (çıkış kodu `22`) yedek çalıştırıcıya aktarılmadan ilk erişen çalıştırıcıda hemen başarısız olur; yalnızca TCP/ağ hatalarında (`7`, `28`, `52`, `56`) varsa 2. kenar IP'si, ardından yedek çalıştırıcı denenir.
  - `.github/workflows/nightly.yml` içinde `guvenlik-basliklari` (`ubuntu-26.04`) işine `baglantilar` ile simetrik 3 yedek çalıştırıcı işi eklendi: `guvenlik-basliklari-yedek-1` (`ubuntu-24.04`), `guvenlik-basliklari-yedek-2` (`ubuntu-24.04-arm`), `guvenlik-basliklari-yedek-3` (`ubuntu-26.04`, `son-deneme: 'true'`).
- **Testler:** `WorkflowsTest` (`nightly.yml güvenlik başlıkları işi engellenen çalıştırıcı çıkış IP'sinde taze yedek çalıştırıcıya aktarır ve başlık ihlallerini gizlemez (K-ED-26)`), `actionlint`, `zizmor`, `shellcheck` ve canlı `guvenlik-basliklari.sh` doğrulaması.

### K-ED-27 · Kademeli Dependabot haftalık takvimi ve günlük `Güvenlik/deps` bağımlılık taraması (`TG-CI-06`, `TG-SEC-17`, `TG-TST-10`)
- **Sorun:** İki farklı zamanlama çakışması nedeniyle ilgisiz PR'lar sık sık `Güvenlik/deps` (`make audit`) kapısında kırılıyordu:
  1. `.github/dependabot.yml` içinde `composer-kucuk`, `npm-kucuk` ve `altyapi` gruplarının tamamı Pazartesi 06:00 TSİ'de eşzamanlı açılıyordu; `composer.lock` üzerinde bir önceki hafta yayımlanmış bir Packagist uyarısı varken `npm-kucuk` ve `altyapi` PR'ları `composer-kucuk` birleştirilmeden `main`'e karşı koştuğu için anında başarısız oluyordu (ör. #115, #117).
  2. `composer audit` Packagist güvenlik bildirimlerini (`PKSA-*`) anında görürken GitHub Dependabot güvenlik güncellemeleri yalnızca GitHub tarafından incelenmiş küresel GHSA kayıtlarıyla tetikleniyordu (ör. #118, `livewire/livewire`, `egulias/email-validator`, `nette/php-generator`); `.github/workflows/security.yml` yalnızca haftalık (Pazartesi) zamanlandığı için hafta içi gelen Packagist uyarıları bir sonraki ilgisiz PR açılana kadar fark edilmiyordu.
- **Karar:**
  - `.github/dependabot.yml` haftalık takvimi kademelendirildi: `composer` **Pazartesi 06:00**, `npm` **Salı 06:00**, `altyapi` (`github-actions`, `docker`, `docker-compose`) **Çarşamba 06:00** (Europe/Istanbul).
  - `.github/workflows/security.yml` içine Salı–Pazar 06:17 TSİ için ikinci bir cron (`17 3 * * 0,2-6`) eklendi. Bu günlük çalıştırmada yalnızca `deps` (`make audit`) koşar; `secrets`, `sast`, `codeql`, `config` ve `dast` işleri `schedule` olayında yalnızca Pazartesi (`17 3 * * 1`) tam taramasında çalışır (`pull_request`, `push` ve `workflow_dispatch` davranışları değişmez).
- **Testler:** `WorkflowsTest` (`Dependabot haftalık takvimleri kademelidir ve security.yml deps işini her gün çalıştırır (K-ED-27)`), `make lint-meta` (`actionlint` + `zizmor`), `bin/tool pint --test`.

### K-ED-28 · `Feature` test takımının üç dengeli sürece (`FeatureA`, `FeatureB`, `FeatureC`) ayrılması (`K-CE-02`, `K-DE-02`, `TG-CI-08`, `TG-TST-10`)
- **Sorun:** `CI` iş akışının `#53026181474` koşumunda (`48cb6e9f`, `Deploy #53026181423` engellendi) `test-component` adımındaki `FeatureA` (620 test) testlerin tamamını geçtikten sonra `coverage/feature-a.xml` dosyasını yazarken (`vendor/phpunit/php-code-coverage/src/Util/Xml.php:44`, `DOMDocument->saveXML()`) üretimdeki `256M` bellek sınırını aşıp çıkış kodu `255` ile düştü. Yerel ölçümde `FeatureA` 253 MB (`PEAK_REAL`) ve `FeatureB` (503 test) 237 MB tüketiyordu; yani her iki yarı da 256 MB eşiğine dayanmıştı ve aralarında dizin kaydırmak kalıcı bir bellek payı bırakmıyordu. Ayrıca `FeatureB` tek başına ~380 sn sürerek (`Kulliyat` 115 sn, `Backups` 79 sn, `Legacy` 55 sn) `test-component` kritik yolunu uzatıyordu.
- **Karar:**
  - Üretim `memory_limit = 256M` kuralı (`K-CE-02`) korunarak `phpunit.xml` içindeki `Feature` takımı hem test sayısına hem CI süresine göre dengelenmiş üç parçaya bölündü: `FeatureA` (`Kulliyat`, `Security`, `Site`, `Media`, `Access`, `Deploy`, `Audit`, `Settings`, `Senaryo`), `FeatureB` (`Backups`, `Legacy`, `Events`, `Content`, `Talks`, `Zoom`, `Statistics`, `Members`, `Trash`, `Publishing`) ve `FeatureC` (`tests/Feature` eksi `FeatureA` ve `FeatureB`; yeni eklenecek dizinler kendiliğinden en fazla büyüme payına sahip `FeatureC`'ye düşer).
  - `bin/test` argümansız beş süreç (`Unit`, `Arch`, `FeatureA`, `FeatureB`, `FeatureC`), `bin/test-component` ise `TEST_TOKEN=a/b/c` ve `bin/migrate-roundtrip` adımlarını yalıtılmış veritabanlarında paralel koşar; `Makefile`, `tests/kapsam.php` ve `.github/workflows/ci.yml` dört kapsam dosyasını (`unit.xml`, `feature-a.xml`, `feature-b.xml`, `feature-c.xml`) birleştirir.
- **Testler:** `WorkflowsTest`, `bin/test-plan-check`, `make lint`, `make test-unit`, `make test-component`, `make kapsam`.
