# Geçiş kontrol listesi (Hostinger)

Hostinger tarafında **elle** yapılan adımlar (TG-MIG-02, [uygulama planı §9](uygulama-plani.md)). Bu dosya tek
ortamlı (`aykuttosun.org`, `production` dalı) ve **SSH olmadan** (hPanel Dosya Yöneticisi + Cron İşleri) geçiş
için düzenlenmiştir. Kutular işaretlenerek ilerlenir.
GitHub tarafı (dal kuralları, ortam, deploy anahtarı) [github-kurulum.md](github-kurulum.md)'dedir.

Kısaltma: `<kullanıcı>` Hostinger hesap kullanıcısı (hPanel Dosya Yöneticisi'ndeki `/home/<kullanıcı>/domains/aykuttosun.org/`).

## 0. Ön koşullar

- [x] [github-kurulum.md](github-kurulum.md) bölüm 1–5 uygulandı (ruleset'ler, `production` ortamı, deploy
      anahtarı, `SITE_URL` değişkeni).
- [x] `main`'de ci.yml ve security.yml yeşil; deploy.yml en az bir kez `paket` işine kadar çalıştı.
- [x] Hostinger PHP 8.5 `disable_functions` listesi alındı ve `docker/php/app.ini`'deki asgari liste onunla
      değiştirildi (K-A1-01).

## 1. Dizin düzeni (TG §3.3)

Uygulama kodu `public_html`'dedir; gizli bilgiler ve kalıcı veriler onun **dışında**, bir üst dizindedir:

```
/home/<kullanıcı>/domains/aykuttosun.org/
├── .env          izinler 600 (Dosya Yöneticisi); Git dışında (TG-CFG-02)
├── app-data/     storage + config/route önbelleği + günlükler + yedekler (TG-CFG-04)
└── public_html/  Hostinger'ın production dalını çektiği dizin
```

- [x] `app-data/` dizini oluşturuldu (boş olması yeterli; uygulama açılışta iskeleti kurar, K-AD-03).
- [ ] `.env` dosyası Dosya Yöneticisi ile oluşturuldu, izinleri `600` (bölüm 3).
- [ ] `public_html/public/media/` sunucuda kalıcıdır; Git'te izlenmez (TG-CI-09). Dal değiştirmeden önce ve
      sonra Dosya Yöneticisi'nden medya klasörü kontrol edilir (TG-MIG-01; `.htaccess` hariç dosya sayısı
      manifestteki `media.count` ile birebir eşleşir).

## 2. Veritabanı (TG-CFG-07)

hPanel → Veritabanları → Yönetim (MySQL):

- [ ] Üretim veritabanı + kullanıcı oluşturuldu; yetkiler yalnızca SELECT, INSERT, UPDATE, DELETE, CREATE,
      ALTER, INDEX, DROP, REFERENCES.
- [ ] Remote MySQL kapalı.
- [ ] Karakter kümesi `utf8mb4`, karşılaştırma `utf8mb4_unicode_ci` (TG-DB-01).

## 3. `.env` (TG-CFG-01/02/05/10)

`.env.example`'daki anahtarlar doldurularak hPanel Dosya Yöneticisi ile
`/home/<kullanıcı>/domains/aykuttosun.org/.env` oluşturulur. `APP_KEY` yerel bilgisayarda üretilir:
`echo "base64:$(openssl rand -base64 32)"`.

```dotenv
APP_NAME="Aykut Tosun"
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false               # true ise /health 500 döner ve deploy başarısız sayılır (TG-CFG-05)
APP_URL=https://aykuttosun.org
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_CONNECTION=mariadb
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
SESSION_DRIVER=database
CACHE_STORE=file
# Hız sınırı sayaçları her zaman veritabanında (cache tablosu, atomik artırma; K-DD-01). CACHE_LIMITER_STORE yazılmaz.
QUEUE_CONNECTION=database
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="bildirim@aykuttosun.org"
MAIL_FROM_NAME="${APP_NAME}"
# Bot doğrulaması (bölüm 10): Cloudflare Turnstile anahtarları; boşsa form doğrulamayı geçemez (kapalı başarısız).
TURNSTILE_SITE_KEY=...
TURNSTILE_SECRET_KEY=...
# WhatsApp (bölüm 10): tercihen panelden (Site › WhatsApp Ayarları, veritabanında şifreli) girilir; buradakiler yalnızca
# panel boşsa kullanılır. WHATSAPP_GRAPH_BASE_URL üretimde boş bırakılır (https://graph.facebook.com).
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_BUSINESS_ACCOUNT_ID=
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_APP_SECRET=
WHATSAPP_WEBHOOK_VERIFY_TOKEN=
```

- [ ] Dosya Yöneticisi → `.env` sağ tık → **İzinler**: `600` (yalnızca Sahip: Okuma + Yazma; Grup ve Diğerleri boş).
- [ ] `public_html` içinde `.env` **yok** (uygulama üst dizindekini okur, K-A1-05).
- [ ] `.env` sonradan düzenlenirse Dosya Yöneticisi'nde `app-data/bootstrap/cache/config.php` dosyasını silin (bir
      sonraki istekte yeni ayarlar okunur; sonraki deploy'da önbellek yeniden üretilir).

## 4. hPanel PHP ayarları (TG §3.2)

hPanel → Gelişmiş → PHP Yapılandırması (`.user.ini` sunucuda kapalıdır):

| Direktif | Hedef | Durum |
|---|---|---|
| PHP sürümü | 8.5 (8.5.13) | Yapıldı |
| display_errors | Off | Yapıldı |
| log_errors | On | Yapıldı |
| expose_php | Off (değiştirilemezse `.htaccess` X-Powered-By'ı kaldırır) | Yapıldı |
| memory_limit | 256M | Yapıldı |
| max_execution_time | 60 | Yapıldı |
| max_input_time | 120 | Yapıldı |
| upload_max_filesize | 64M | Yapıldı |
| post_max_size | 72M | Yapıldı |
| allow_url_fopen | Off | Yapıldı |
| date.timezone | UTC | Yapıldı |
| session.cookie_secure | On | Yapıldı |
| session.cookie_httponly | On | Yapıldı |
| session.cookie_samesite | Lax | Yapıldı |
| session.use_strict_mode | On | Yapıldı |
| opcache.enable | On | Yapıldı |
| opcache.validate_timestamps | On (PHP varsayılanı) | Yapıldı |
| opcache.max_accelerated_files | 20000 (plan sınırı 7963 kabul edildi) | Yapıldı |

- [x] Eklentiler yüklü: pdo_mysql (`nd_pdo_mysql`), mbstring, intl, openssl, curl, fileinfo, imagick, gd, exif,
      zip, dom, xml, bcmath (TG-ENV-05).

## 5. Git bağlantısı

- [ ] hPanel → Gelişmiş → Git: depo `git@github.com:ergousha/aykuttosun.git`; hPanel'in verdiği **salt okunur**
      SSH anahtarı GitHub'a deploy anahtarı olarak eklenir (yazma izni verilmez).
- [ ] Üretim (geçiş günü, bölüm 8): dal `production`, dizin `domains/aykuttosun.org/public_html`. Geçişe kadar
      üretim `legacy` dalındadır.
- [ ] Otomatik deploy (webhook) açık: GitHub'da `production` dalı güncellenince Hostinger çeker.

## 6. Tek kalıcı cron işi ve SSH olmadan komut çalıştırma (TG-ENV-10)

hPanel → Gelişmiş → Cron İşleri → "Özel", aralık "Her dakika (`* * * * *`)":

```
/usr/bin/php /home/<kullanıcı>/domains/aykuttosun.org/public_html/artisan schedule:run
```

Kalıcı olarak başka cron işi eklenmez. Zamanlayıcı her dakika:

1. **Deploy sonrası adımlar** (`post-deploy`, `App\Support\Deployment\PostDeploy`): `public_html/RELEASE`
   içeriği son uygulanan sürümden farklıysa bakım modu (503 sayfası) → `app:prepare-directories` → `migrate
   --force` → config/route/view önbelleği → tam sayfa önbelleği geçersiz → bakım modu kapalı. Hepsi aynı PHP
   sürecinde; `exec` gerekmez. Uygulanan sürüm `app-data/app/private/deploy/release-state.json`'dadır.
2. **Kuyruk** (`queue-work`): en çok 50 sn, kuyruk boşalana kadar.
3. **Yedek** (`backup`, her dakika): süren yedeği ilerletir; İstanbul 03:00'ten sonra günün yedeğini başlatır
   (bölüm 9). **Çöp kutusu temizliği** (`trash-purge`, saatte bir).
4. **WhatsApp:** zamanlanmış gönderimler (`whatsapp-scheduled-sends`, her dakika, kuyruktan önce) ve eski webhook
   kayıtlarının temizliği (`whatsapp-prune-webhooks`, günde bir).
5. **Katılımcı anonimleştirme** (`participant-anonymization`, İstanbul 03:15): son etkinliğinden
   `participants.anonymize_after_months` ay (varsayılan 12) geçen kişilerin adı, telefonu, e-postası silinir.

Her adlı işin son çalışması Özet ekranındaki "Bakım" kutusunda ve `scheduled_task_runs` tablosundadır. Günlükler
Dosya Yöneticisi'nde `app-data/logs/` altındadır. Hata olursa site bakım modunda bırakılmaz
([kararlar.md K-B4-04](kararlar.md)).

### SSH olmadan tek seferlik Artisan komutu çalıştırma (Tek seferlik Cron)

Sunucuda SSH erişimi bulunmadığı için kurulum ve kurtarma aşamalarındaki tek seferlik `artisan` komutları
hPanel → Gelişmiş → Cron İşleri üzerinden çalıştırılır:

1. "Özel" cron ekleyin; zamanı 1–2 dakika sonraya (veya `* * * * *`) ayarlayın.
2. Komutun sonuna çıktıyı günlüğe yazdırın:
   ```
   /usr/bin/php /home/<kullanıcı>/domains/aykuttosun.org/public_html/artisan <komut> >> /home/<kullanıcı>/domains/aykuttosun.org/app-data/logs/tek-seferlik.log 2>&1
   ```
3. 1–2 dakika bekleyip Dosya Yöneticisi'nde `app-data/logs/tek-seferlik.log` dosyasını açarak sonucu doğrulayın.
4. İş bitince **geçici cron işini hemen silin** (ve parolalı bir komut çalıştıysa `tek-seferlik.log` dosyasını da
   silin).

## 7. Geçiş öncesi yerel hazırlık ve veri aktarımı paketi (TG-DB-12)

Eski sitenin verisi Artisan komutlarıyla aktarılır ([kararlar.md K-D4-…](kararlar.md)). Komutlar tekrar
çalıştırılabilir: ikinci çalıştırma kopya üretmez, panelde düzenlenmiş kayda `--force` olmadan dokunmaz. Kaynak,
depodaki `database/legacy/data.js` ve `risaleler.js`'tir; sunucuda node veya git gerekmez.

**Geliştirme makinesinde (geçişten önce):**

- [ ] `bin/legacy-snapshot` — `origin/legacy`'den güncel `data.js`, `risaleler.js`, eski dosya listesi ve sadakat
      testinin örnek sayfaları. `git diff` gözden geçirilir; `make test` yeşil (sadakat ve adres testleri gerçek
      veriyle koşar), `bin/artisan aktar:adresler --yaz=docs/eski-adresler.md` raporu yeniler. PR → `main`.
- [ ] **Çevrimdışı medya paketi (Dosya Yöneticisi yolu — önerilen):** geliştirme makinesinde yerel `.env`'e
      `OUTBOUND_ALLOWLIST_EXTRA=static.wixstatic.com,www.tefekkurdenizi.com` eklenip
      `bin/artisan aktar:medya-indir --medya-dizini=/tmp/aktarim-medya` çalıştırılır. İndirilen dosyalar hPanel
      Dosya Yöneticisi ile sunucuda `app-data/app/private/aktarim/medya/` dizinine yüklenir (dosya adları
      değiştirilmez).

## 8. Geçiş günü (TG §11 adım 7–9)

- [ ] 24 saat önce `legacy` dalında içerik dondurma.
- [ ] hPanel Dosya Yöneticisi / Yedekler'den `public_html` tam yedeği indirildi (TG-MIG-01).
- [ ] Üretim veritabanı ve `.env` hazır (bölüm 2–3), `app-data/` ve çevrimdışı medya dosyaları
      (`app-data/app/private/aktarim/medya/`) yüklü.
- [ ] `public_html` Dosya Yöneticisi'nden boşaltıldı; hPanel Git ayarı `production` dalına çevrildi.
- [ ] Kalıcı cron eklendi (bölüm 6).
- [ ] `deploy.yml` (GitHub Actions) `production` onayı verildi; `production` dalı yazıldı, `main` etiketlendi
      (`vYYYY.AA.GG-N`).
- [ ] Hostinger `production` dalını çekti (`public_html/RELEASE` = commit kimliği); bir dakika içinde kalıcı cron
      deploy sonrası adımları uyguladı (`app-data/app/private/deploy/release-state.json` → `applied`).
- [ ] Tek seferlik Cron ile tohum çalıştırıldı (boş veritabanında bir kez; tekrar çalıştırmak zararsızdır):
      `db:seed --force` (roller, ayarlar, menüler, WhatsApp rıza metni, taslak Aydınlatma Metni sayfası; örnek
      içerik kurulmaz, K-DD-07). Geçici cron silindi.
- [ ] Tek seferlik Cron ile veri aktarımı çalıştırıldı (TG-DB-12):
      `aktar:hepsi --rapor=../app-data/aktarim-raporu.md` (sunucunun kendisi indirecekse `.env`'e geçici
      `OUTBOUND_ALLOWLIST_EXTRA` ekleyip `--indir` ile).
      Dosya Yöneticisi'nden `app-data/aktarim-raporu.md` incelendi: her satır **TAMAM**, son satır "Kaynak ve
      hedef kayıt sayıları tür bazında eşit; içerik ve biçim denetimleri geçti." Beklenen sayılar: medya 26,
      ayar 3, iletişim kanalı 10, sayfa 3, âyet 1, hadis 1, söz 55, takvim 1, sohbet serisi 4, külliyat serisi 2,
      eser 4, makale 6, deneme 10, şiir 12, etkinlik 9, vitrin 3. Geçici cron silindi.
- [ ] Tek seferlik Cron ile eski adres denetimi: `aktar:adresler --csv=../app-data/eski-adresler.csv` — 103 eski
      adresin hepsi TAMAM (`/etkinlikler` dahil). Geçici cron silindi.
- [ ] Tek seferlik Cron ile ilk yönetici hesabı oluşturuldu (üretim paketinde `laravel/tinker` yoktur):
      `yonetici:olustur --ad="Aykut Tosun" --eposta=... --parola=...`
      Geçici cron ve `tek-seferlik.log` **hemen silindi**.
- [ ] **İlk girişte parola değişimi ve iki adımlı doğrulama (K-B1-07):** Yönetici panele giriş yaptıktan sonra
      `Profil → Parola` üzerinden parolasını yeniler, ardından `Profil → Doğrulama uygulaması → Kur` ile TOTP
      kurulumunu yapar ve üretilen 8 kurtarma kodunu parola yöneticisinde saklar.
- [ ] Göz kontrolü (iki görünüm, açık/koyu): ana sayfa (üst menü, Okuma Köşesi), `/aykut-tosun` (portre),
      `/kitaplar` (kapaklar), bir risale (içindekiler, alıntı kutuları, PDF düğmesi), Arapça ve dipnotlu makale
      (`/makale/allahin-rahmetinden-umit-kesilir-mi`, PDF düğmesi), bir şiir (imza), `/sozler`, `/iletisim`,
      `/sohbet/mesnevi`.
- [ ] Aktarım geçici dizini (`app-data/app/private/aktarim/medya/`) Dosya Yöneticisi'nden silindi (dosyalar
      artık medya kütüphanesindedir). `aktarim-raporu.md` kayıt olarak saklandı.
- [ ] `https://aykuttosun.org/health` commit kimliğini, veritabanı bağlantısını ve "bekleyen migration yok"
      bilgisini gösteriyor (TG-ENV-06); `@duman` senaryoları canlı sitede geçti.
- [ ] `PRODUCTION_URL` depo değişkeni tanımlandı (`gh variable set PRODUCTION_URL -R ergousha/aykuttosun --body https://aykuttosun.org` — nightly.yml canlı site denetimlerini açar).

## 9. Geri dönüş (TG §11 adım 9)

- [ ] Duman testi veya geçiş kontrolü geçmezse hPanel Git ayarı tekrar `legacy` dalına çevrilir; yeni veritabanı
      silinmez, sorun yerelde giderilir.
- [ ] Kod geri alma: `main`'de revert PR'ı veya `deploy.yml`'i önceki etiketle elle çalıştırma
      (`surum: v2026.11.24-1`). Migration'lar geri alınmaz (TG-DB-02).

## 10. Yedek ve geri yükleme (TG-DB-11, [kararlar.md K-D3-04](kararlar.md))

Yedek her gece 03:00'te (İstanbul) kendiliğinden alınır: `app-data/backups/aykuttosun-yedek-YYYY-AA-GG-SSddss.tar`
(veritabanı dökümü `veritabani.sql.gz`, medya `medya/…`, `manifest.json`). Son 14 gün sunucuda kalır. Sunucu dışı
kopya, Admin'in panelden indirdiği dosyadır.

- [ ] **Haftalık:** Yönetim › Yedekler → en yeni yedeğin "İndir"i; dosya kişisel bilgisayarda/harici diskte saklanır.
      Son indirme 7 günden eskiyse Özet ve Yedekler ekranı uyarır.
- [ ] **APP_KEY** sunucudaki `.env`'den alınıp parola yöneticisinde saklandı (yedekte yoktur; şifreli alanlar —
      Zoom, WhatsApp anahtarları — yalnızca bu anahtarla çözülür).
- [ ] Geçiş günü ve her dal/depo ayarı değişikliğinden önce (TG-MIG-01): Yedekler → "Şimdi yedek al" → indir.

**Aylık yerel geri yükleme denemesi** (TG §12 kabul kriteri): indirilen dosyayla geliştirici makinesinde

```sh
bin/yedek-dene ~/Downloads/aykuttosun-yedek-2026-11-25-030000.tar
```

Betik geçici `geri_yukleme_denemesi` veritabanını kurar, `yedek:geri-yukle` ile veritabanını ve medyayı açar,
tablo satır sayılarını ve medya dosya sayısını manifestle karşılaştırır, sonra her şeyi siler. Şifreli alanların
yerelde okunamaması beklenir.

- [ ] Deneme günlüğü: tarih · yedek adı · sonuç · deneyen

**Sunucuda gerçek geri yükleme** (felaket durumu — Dosya Yöneticisi + tek seferlik Cron):

1. [ ] Tek seferlik Cron ile site bakım moduna alınır: `down`.
2. [ ] Yedek dosyası Dosya Yöneticisi ile `app-data/backups/` altına yüklenir.
3. [ ] Tek seferlik Cron ile veritabanı geri yüklenir:
       `yedek:geri-yukle ../app-data/backups/<ad>.tar --veritabani=<üretim_db> --bosalt --zorla`
       (tablolar silinip yedektekiyle kurulur; sonunda manifest doğrulaması; uygulama önbelleği temizlenir).
4. [ ] Medya gerekiyorsa tek seferlik Cron ile geçici dizine açılır:
       `yedek:geri-yukle ../app-data/backups/<ad>.tar --medya=../app-data/geri-medya`
       ardından Dosya Yöneticisi'nden `public_html/public/media` ile değiştirilir (`.htaccess` eksikse tek
       seferlik Cron ile `app:prepare-directories` çalıştırılır).
5. [ ] Tek seferlik Cron ile site açılır: `up`; geçici cron silinir; `/health` ve `@duman` senaryoları doğrulanır.

## 11. Etkinlik formu, bot doğrulaması ve WhatsApp (Dalga D; [kararlar.md K-D1-04, K-D2-01..11](kararlar.md))

**Katılım talebi formunun açılması:**

- [ ] Site › Sayfalar → "Aydınlatma Metni" (`/sayfa/aydinlatma-metni`) hukuki metinle tamamlandı ve **yayınlandı**.
      Yayında değilken bütün etkinlik formları kapalıdır (K-D1-04); tohum bu sayfayı yerel dışında taslak oluşturur.
- [ ] Etkinlikler › Onay Metinleri: `v1` onay kutusu metni gözden geçirildi; değişecekse Admin yeni sürüm yayınlar
      (eski sürümle verilmiş rızalar kayıtta kalır).
- [ ] Etkinlikler › Etkinlik Ayarları: varsayılan kontenjan, onay biçimi, boş liste mesajı, saklama süresi (ay).

**Cloudflare Turnstile** (form sayfasındaki bot doğrulaması):

- [ ] Cloudflare panelinde Turnstile → "Add widget": alan adı `aykuttosun.org`, mod "Managed". Site anahtarı ve
      gizli anahtar `.env`'e (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`; bölüm 3) eklenir ve
      `app-data/bootstrap/cache/config.php` silinir. Üretimde `TURNSTILE_DRIVER=fake` yok sayılır (her zaman
      Cloudflare); anahtar yoksa doğrulama başarısız olur.
- [ ] CSP'ye `https://challenges.cloudflare.com` yalnızca `/etkinlik/{kısa-ad}/katilim` sayfasında eklenir; giden
      istek listesinde `challenges.cloudflare.com` vardır (`config/services.php`).
- [ ] **Canlıda bir kez gerçek tarayıcıyla denendi:** form sayfasında doğrulama kutusu görünür, konsolda CSP
      ihlali yok, gönderim "Katılım talebiniz alınmıştır" ile biter.

**WhatsApp Business (Meta):**

- [ ] Meta Business hesabı doğrulandı; developers.facebook.com'da "Business" türünde uygulama, WhatsApp ürünü eklendi;
      gönderici telefon numarası kayıtlı ve doğrulandı.
- [ ] Kalıcı erişim anahtarı: Business ayarları → Sistem kullanıcıları → yönetici sistem kullanıcısı →
      `whatsapp_business_messaging` ve `whatsapp_business_management` izinleriyle süresiz anahtar.
- [ ] Panel → Site › WhatsApp Ayarları (yalnızca Admin): telefon numarası kimliği (Phone number ID), işletme hesabı
      kimliği (WABA ID), erişim anahtarı, uygulama gizli anahtarı (App secret), webhook doğrulama anahtarı (rastgele,
      en az 32 karakter), API sürümü. Anahtarlar veritabanında şifrelidir (APP_KEY ile; bölüm 10). "Bağlantıyı sına"
      başarılı.
- [ ] Meta uygulaması → WhatsApp → Yapılandırma → Webhook: geri çağırma adresi
      `https://aykuttosun.org/whatsapp/webhook`, doğrulama anahtarı paneldekiyle aynı; "Doğrula ve kaydet" (uygulama
      `hub.challenge`'ı döner). Alan aboneliği: **messages**. Bildirimler `X-Hub-Signature-256` ile imzalıdır;
      imzasız veya yanlış imzalı istek 403 alır.
- [ ] WhatsApp Manager → Mesaj şablonları: paneldeki Etkinlikler › Mesaj Şablonları'ndaki her şablon aynı **Meta
      adıyla**, dil `tr`, aynı değişken sırasıyla oluşturuldu ve Meta onayından geçti (Zoom bağlantısı, hatırlatma,
      başvuru onayı, değişiklik, iptal). Onaysız şablonla gönderim Meta hatasıyla "İletilemedi" olur.
- [ ] Panelde "WhatsApp gönderimi açık" anahtarı açıldı (varsayılan kapalı; ücretli gönderim, TG §12). İlk gönderim
      kendi numaramıza (test etkinliği, onaylı tek başvuru) yapıldı; Etkinlikler › WhatsApp Gönderimi'nde durum
      "Okundu"ya ulaştı.
