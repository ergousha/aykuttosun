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
  (`App\Support\Site\BrandAssets`). **TODO(entegrasyon):** B2'nin `MediaPicker` alanı birleşince dört logo alanı
  MediaPicker'a çevrilmeli. PWA simgeleri (manifest) sabit dosyalardır (`public/icons`); panelden değişmez.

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
