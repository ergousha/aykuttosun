# aykuttosun.org

Aykut Tosun'un ziyaretçi sitesi ve özel içerik yönetim paneli. Tek bir Laravel 13 uygulaması hem siteyi
(Blade + Alpine.js, mevcut görsel kimlik korunarak) hem de `/panel` adresindeki Filament 5 yönetim panelini sunar.

- Gereksinimler: [`docs/gereksinimler/is-gereksinimleri.md`](docs/gereksinimler/is-gereksinimleri.md),
  [`docs/gereksinimler/teknik-gereksinimler.md`](docs/gereksinimler/teknik-gereksinimler.md)
- Uygulama planı (bağlayıcı): [`docs/uygulama-plani.md`](docs/uygulama-plani.md)
- Alınan kararlar: [`docs/kararlar.md`](docs/kararlar.md)

## Eski site (`legacy` dalı)

Bugün yayında olan statik site **`legacy`** dalındadır ve Hostinger geçiş gününe kadar o daldan yayın yapar.
İçerik düzeltmeleri geçiş boyunca `legacy` dalına yapılır. Bu dalda (ve `main`'de) statik HTML yoktur; eski
siteden yalnızca şunlar taşındı:

| Eski yol | Yeni yol | Not |
|---|---|---|
| `assets/style.css` | `resources/css/site.css` | birebir aynı, içeriği değiştirilmez |
| `assets/data.js`, `assets/risaleler.js` | `database/legacy/` | ilk veri aktarımının kaynağı (TG-DB-12) |
| `icons/` | `public/icons/` | PWA simgeleri |
| `logo/` | `public/brand/` | varsayılan logo dosyaları |

`.github/workflows/sync-tefekkurdenizi.yml` bilerek burada kalır: zamanlanmış iş akışları varsayılan daldaki
dosyadan çalışır ve bu iş `legacy` dalını checkout edip oraya yazar.

## Yerelde çalıştırma

Bilgisayarda yalnızca **Docker Desktop**, `git`, `make` ve `openssl` gerekir. PHP, Composer ve Node kurulmaz;
her komut Docker'da çalışır.

```sh
make up        # app, db, node (Vite), mailpit, whatsapp-mock servislerini kaldırır
make install   # .env oluşturur, composer/npm bağımlılıklarını kurar, dizinleri hazırlar, migrate eder
```

`make up` aslında `docker compose up -d --build --wait` komutudur; `docker compose up` tek başına da yeterlidir
(TG-ENV-01).

| Servis | Adres |
|---|---|
| Site | http://localhost:8080 |
| Yönetim paneli | http://localhost:8080/panel |
| Vite geliştirme sunucusu | http://localhost:5173 |
| Mailpit (yakalanan e-postalar) | http://localhost:8025 |
| Sağlık denetimi (sürüm, veritabanı, migration) | http://localhost:8080/health |
| WhatsApp taklidi | http://localhost:8090 |
| MariaDB 11.8 | `localhost:33060` (kullanıcı/parola `.env.example`'daki sahte değerler) |

Apache'nin belge kökü **depo köküdür**; kök `.htaccess` her isteği `public/` altına iletir ve `.env`, `vendor/`,
`storage/`, `bootstrap/cache/`, `.git/`, `composer.*` gibi yolları reddeder. Bu, Hostinger'daki `public_html`
düzeninin aynısıdır (TG-ENV-07).

### Yerel kullanıcılar

`make fresh` (veya `bin/artisan migrate:fresh --seed`) yalnızca yerel ve test ortamında iki **sahte** panel
kullanıcısı oluşturur (`database/seeders/DevelopmentUserSeeder.php`). Bu bilgiler hiçbir sunucuda kullanılmaz.

| Rol | E-posta | Parola |
|---|---|---|
| Yönetici (admin) | `admin@aykuttosun.test` | `yerel-admin-parola` |
| Editör (editor) | `editor@aykuttosun.test` | `yerel-editor-parola` |

Giriş hakkında (ayrıntılar `docs/kararlar.md` K-B1 kayıtlarında):

- **Hatalı giriş koruması:** aynı hesaba veya aynı IP'den 5 hatalı denemede 1 dk, sonra 5, 15 ve 60 dk beklenir;
  bekleme süresince doğru parola da reddedilir. Yerelde beklemek istemezseniz `make fresh` veritabanını sıfırlar.
- **Oturum** 30 dk hareketsizlikte kapanır; "Beni hatırla" seçeneği yoktur.
- **Oturum çerezi** yerelde (`APP_ENV=local`) Secure değildir; böylece Safari dahil her tarayıcıda
  http://localhost:8080 üzerinden giriş yapılır. Diğer ortamlarda Secure'dur (`SESSION_SECURE_COOKIE`).
- **Parola sıfırlama:** giriş sayfasındaki "Şifrenizi mi unuttunuz?" bağlantısı; e-posta Mailpit'e düşer
  (http://localhost:8025), bağlantı 60 dk geçerli ve tek kullanımlıktır.
- **İki adımlı doğrulama (TOTP)** isteğe bağlıdır: sağ üstteki kullanıcı menüsü → Profil → "Doğrulama uygulaması" →
  Kur. Açtıysanız girişte uygulamadaki 6 haneli kod (veya bir kurtarma kodu) istenir. Sahte yerel hesaplarda açık
  bırakmayın; `make fresh` kapatır.
- **Yeni parolalar** en az 12 karakter olmalı ve bilinen sızıntılarda yer almamalıdır (Have I Been Pwned aralık
  sorgusu; servise ulaşılamazsa parola kabul edilir).
- Panelde Yönetici "Yönetim" grubunda **Kullanıcılar** ve **Denetim Kaydı** ekranlarını görür; Editör görmez.

### Sık kullanılan komutlar

```sh
make help            # tüm hedefler
make lint            # Pint, PHPStan (seviye 8), Rector, ESLint, Prettier, Stylelint, actionlint, zizmor, Gherkin
make test            # CI ile aynı: unit + komponent testleri, migration gidiş-dönüşü, kapsam eşiği (%80 / Domain %90)
make test-unit       # unit + mimari testler
make test-component  # feature (komponent) testleri, gerçek MariaDB ile + migration gidiş-dönüşü
make senaryo         # Cypress + Türkçe Cucumber senaryoları, masaüstü ve mobil (tests/senaryolar/README.md)
make audit           # composer/npm bağımlılık açıkları (yüksek/kritik)
make secrets         # gitleaks ile tüm Git geçmişi
make package         # deploy paketini derle ve doğrula
make hooks           # pre-commit kancaları (Pint, ESLint, gitleaks)
make fresh           # yerel veritabanını sıfırla ve tohumla
make build           # ön yüz varlıklarını derle (public/build)
bin/artisan yedek:al # yedeği hemen al (storage/backups; normalde zamanlayıcı 03:00'te alır)
make down            # servisleri durdur
```

Hızlı test koşumu için doğrudan `bin/test` (kapsamsız) kullanılabilir. CI/CD, dal kuralları ve deploy:
[CONTRIBUTING.md](CONTRIBUTING.md), [docs/github-kurulum.md](docs/github-kurulum.md),
[docs/gecis.md](docs/gecis.md).

### `bin/` yardımcıları

| Komut | Ne yapar |
|---|---|
| `bin/php` | PHP 8.5, **üretimdeki kısıtlarla** (`disable_functions`) |
| `bin/artisan` | Artisan, üretimdeki kısıtlarla (sunucudaki cron da aynı kısıtla çalışır) |
| `bin/composer` | Composer (araç ayarlarıyla; `proc_open` gerektirir) |
| `bin/tool <phpstan\|pint\|rector\|psalm>` | Statik analiz ve biçim araçları (araç ayarlarıyla) |
| `bin/test [pest argümanları]` | Testleri bu dizine özel `test_<dizin>` veritabanında koşar (yedek geri yükleme testi için boş `test_<dizin>_geri` de kurulur). Argümansız veya test seçmeyen argümanlarla (`--compact`, `--coverage` …) CI gibi dört süreçte (Unit, Arch, FeatureA, FeatureB — Feature iki yarıda, `phpunit.xml`; argümanlar hepsine geçer, K-D0-09, K-DE-02; Unit ve Feature üretimdeki 256M sınırıyla, bütün kaynağı ayrıştıran Arch 1G ile, K-DE-01); `--filter`, `--testsuite`, `--group` ya da dosya/dizin yolu verilirse tek süreçte |
| `bin/test-component` | `FeatureA`, `FeatureB` ve `bin/migrate-roundtrip` adımlarını `TEST_TOKEN` ile yalıtılmış veritabanlarında paralel çalıştırır (`make test-component`) |
| `bin/test-plan-check` | `bin/test`'in argümanlara göre süreç planını denetler (`make lint-meta`; test koşmaz) |
| `bin/pest` | `vendor/bin/pest`'i olduğu gibi çalıştırır (veritabanı hazırlamaz) |
| `bin/npm`, `bin/npx` | Node 24 |
| `bin/worktree-setup` | Yeni bir git worktree'yi çalışır hale getirir (aşağıya bakın) |
| `bin/senaryo` | Senaryo testleri: geçici uygulama konteyneri + Cypress, ana makinede port açmadan |
| `bin/migrate-roundtrip` | `migrate:fresh --seed` → `migrate:rollback` → `migrate` (TG-DB-03), `migrate_<dizin>` veritabanında |
| `bin/build-package <dizin> [ref]` | Deploy paketi: kaynak + vendor (dev yok) + `public/build` + `RELEASE` |
| `bin/workflow-lint` | actionlint ve zizmor ile iş akışı denetimi |
| `bin/gitleaks`, `bin/sast <semgrep\|psalm\|trivy\|zap>` | Gizli bilgi ve güvenlik taramaları (security.yml ile aynı) |
| `bin/yedek-dene <yedek.tar>` | Panelden indirilen yedeği geçici bir veritabanına geri yükleyip manifestle doğrular, sonra siler (aylık deneme, TG-DB-11, [docs/gecis.md](docs/gecis.md) §11) |

Araç imajları (Cypress, gitleaks, actionlint, zizmor, Semgrep, Trivy, ZAP) `docker/araclar/Dockerfile`'da sürüm ve
sha256 özetiyle sabitlenmiştir; Dependabot günceller.

**İki PHP ayar kümesi vardır** (`docker/php/`):

- `app.ini` — web, artisan ve testler. Hostinger'daki `disable_functions` listesini içerir (TG-ENV-03); kapalı bir
  fonksiyona bağımlılık yerelde ve CI'da hemen hata verir. Testler bu yüzden `artisan test` ile değil,
  `vendor/bin/pest` ile ve paralel olmadan koşar.
- `tools.ini` — yalnızca Composer, PHPStan, Pint ve Rector. Bu araçlar alt süreç açtığı için `disable_functions` yoktur.

## Paralel çalışma: git worktree

Her iş paketi ayrı bir worktree'de ve ayrı dalda yürütülebilir. Bütün worktree'ler aynı `db` konteynerini paylaşır
ama `bin/test` her biri için ayrı bir test veritabanı kullanır (`test_<worktree dizininin adı>`); böylece aynı anda
koşan testler birbirini bozmaz.

```sh
git worktree add ../aykuttosun-medya -b feat/medya
cd ../aykuttosun-medya
bin/worktree-setup   # vendor/ ve node_modules/ klasörlerini ana checkout'tan APFS klonuyla kopyalar, .env üretir
bin/test
```

`bin/worktree-setup` sembolik bağ kullanmaz (Composer autoload yolları bozulur ve sunucuda `symlink` kapalıdır);
macOS'ta `cp -Rc` ile disk alanı harcamayan kopyalar oluşturur. Bağımlılıklar değiştiyse worktree içinde
`bin/composer install` / `bin/npm ci` çalıştırın.

`docker compose up` komutu çalıştırıldığı dizini `app` konteynerine bağlar; tarayıcıda denemek istediğiniz
worktree'de `make up` çalıştırın.

## Çekirdek sözleşmeler

Modüllerin ortak kullandığı sınıflar (yayın durumu, sürüm geçmişi, denetim kaydı, slug, arama, içerik blokları,
ayarlar, tam sayfa önbelleği, CSP nonce, önizleme adresi, panel menü grupları, içerik policy tabanı) ve
konumları [`docs/uygulama-plani.md` §3](docs/uygulama-plani.md)'tedir; kuralları `docs/kararlar.md` K-A2
kayıtlarındadır. Bir içerik modelinin bunları nasıl birleştirdiğine örnek: `tests/Support/Models/TestArticle.php`.

Ziyaretçi rotaları `routes/site/<modül>.php` dosyalarında, açıkça `site` (önbelleklenebilir, oturumsuz) veya
`web` (form, CSRF) ara katman grubunda tanımlanır.

## Dizin düzeni

Ayrıntı için [`docs/uygulama-plani.md` §2](docs/uygulama-plani.md). Kısaca: `app/Domain/<Modül>` saf iş mantığı,
`app/Filament` panel ekranları, `routes/site/<modül>.php` ziyaretçi rotaları, `tests/{Unit,Feature,Arch}` testler,
`docker/` yerel ortam, `bin/` Docker sarmalayıcıları.

Yüklenen medya `public/media` altına yazılır ve Git'te izlenmez (TG-CI-09). Dizini ve PHP çalıştırmayı kapatan
`.htaccess` dosyasını `bin/artisan app:prepare-directories` oluşturur (TG-ENV-08).
