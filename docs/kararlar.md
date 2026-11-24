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
  `bootstrap/cache`/`public/media` tmpfs olan geçici uygulama konteyneri (`SESSION_SECURE_COOKIE=false`, K-A1-12;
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
