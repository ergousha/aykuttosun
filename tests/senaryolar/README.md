# Senaryo testleri (Cypress + Türkçe Cucumber)

İş davranışı, teknik olmayan bir okuyucunun da anlayacağı Türkçe Gherkin senaryolarıyla yazılır ve gerçek
tarayıcıda koşulur (TG §9, TG-TST-03..07).

```sh
make senaryo                         # masaüstü (tümü) + mobil (@ziyaretci), @wip ve @karantina hariç
make senaryo GORUNUM=mobil           # yalnızca bir görünüm
bin/senaryo --etiket "@kimlik"       # etiket ifadesi (Cucumber tag expression)
bin/senaryo --wip                    # @wip/@karantina dahil
bin/senaryo -- --spec tests/senaryolar/kimlik/giris.feature
bin/senaryo --hedef https://staging.aykuttosun.org   # yalnızca @duman, çalışan siteye karşı (deploy.yml)
```

`bin/senaryo` her worktree'den, ana makinede port açmadan çalışır:

1. `senaryo_<worktree>` veritabanını sıfırdan oluşturur (paylaşılan `db` konteyneri).
2. Uygulamayı geçici bir `aykuttosun-app:dev` konteynerinde `APP_ENV=testing` ile `aykuttosun` ağında kaldırır.
   `storage/`, `bootstrap/cache/` ve `public/media/` konteynerde tmpfs'tir: geliştirme ortamının önbelleği,
   oturumları ve medyası etkilenmez. Önbellek, oturum ve tam sayfa önbelleği senaryo veritabanındadır; e-posta
   `array` sürücüsündedir (gerçek SMTP yok), kuyruk `sync`'tir.
3. Ön yüzü derler (`npm run build`; `SENARYO_DERLEME=0` ile atlanır). Vite geliştirme sunucusunun `public/hot`
   dosyası test ortamında yok sayılır.
4. `docker/araclar/Dockerfile`'da sabitlenen `cypress/included` imajını uygulamaya konteyner adıyla bağlar.
5. Bitince konteyneri ve veritabanını siler. Başarısız senaryoların ekran görüntüleri, videoları ve uygulama
   günlüğü `tests/senaryolar/sonuclar/` altında kalır (Git'te izlenmez; CI'da artefakt olarak yüklenir).

## Dizinler

| Yol | İçerik |
|---|---|
| `tests/senaryolar/<modül>/*.feature` | Senaryolar. İlk satır `# language: tr` |
| `tests/senaryolar/adimlar/*.js` | Ortak adım tanımları (`ortak.js`, `kimlik.js`, `kabuk.js`, `guvenlik.js`) |
| `tests/senaryolar/<modül>/adimlar/*.js` | Modüle özel adım tanımları (isteğe bağlı) |
| `tests/senaryolar/destek/` | Cypress komutları: `cy.dt`, `cy.tohumla`, `cy.saat`, `cy.erisilebilirlikDenetle` |
| `tests/senaryolar/araclar/` | Gherkin denetimi, senaryo sayacı, ESLint data-test kuralı |
| `tests/Senaryo/` (PHP) | Test uç noktaları ve senaryo tohumları (autoload-dev; üretim paketine girmez) |
| `cypress.config.js`, `.cypress-cucumber-preprocessorrc.json` | Cypress ve Cucumber ön işlemcisi ayarı |

## Yazım kuralları

- **Dil:** `Özellik`, `Geçmiş`, `Senaryo`, `Senaryo taslağı` + `Örnekler`, adımlar `Diyelim ki` / `Eğer ki` /
  `O zaman` / `Ve` / `Fakat`. Her senaryoda en az bir `O zaman` adımı vardır.
- **Bir senaryo tek davranış anlatır**; adımlar arayüz ayrıntısı (buton kimliği, CSS sınıfı, `data-test`,
  seçici) içermez (TG-TST-03). `make lint-meta` (`npm run lint:gherkin`) bunu ve dosya yolunu denetler.
- **Seçiciler yalnızca `data-test`** (TG-TST-04): adım tanımlarında `cy.dt('giris-eposta')` veya
  `cy.get('[data-test="giris-eposta"]')`. Sınıf, kimlik, etiket adı, XPath kullanılmaz; ESLint kuralı
  `senaryo/data-test-secici` reddeder. Görünür metin aramak serbesttir: `cy.contains('Kaydedildi')`.
- **Etiketler:** gereksinim kimliği `@TG-APP-14` (TG-TST-01), modül/rol etiketleri küçük harf:
  - `@ziyaretci` ziyaretçi senaryosu: mobil (390×844) **ve** masaüstünde (1280×800) koşar (TG-TST-07).
    Diğer senaryolar PR'da yalnızca masaüstünde, gece (nightly.yml) iki görünümde koşar.
  - `@duman` yalnızca okuma yapan, canlıda koşabilen senaryo (deploy sonrası, `bin/senaryo --hedef`).
    Tohumlama yapmaz; veriye bağlı olmamalıdır.
  - `@wip` henüz karşılığı olmayan arayüz; varsayılan koşumda atlanır.
  - `@karantina` kararsız test (TG-TST-09, [CONTRIBUTING.md](../../CONTRIBUTING.md)); varsayılan koşumda atlanır.
- **Tema senaryoları** açık ve koyu temada tekrarlanır (`Senaryo taslağı` + iki satırlı `Örnekler`, TG-TST-07).

## Veri ve saat (TG-TST-05)

Her senaryo temiz bir veritabanıyla başlar: ortak `Before` kancası `POST /_test/seed/empty` çağırır. Senaryo
verisini kendi `Diyelim ki` adımlarında kurar:

```js
cy.tohumla('panel-user', { email: 'editor@ornek.test', role: 'editor' }).then((hesap) => {
    // hesap.email, hesap.password, hesap.role
});
cy.saat({ an: '2026-11-25T09:00:00+03:00' }); // saati dondurur
cy.saat({ ileri: 60 });                        // 60 sn ileri alır
cy.saat({ sifirla: true });                    // gerçek saate döner
```

Uç noktalar (`routes/site/_testing.php`) **yalnızca `APP_ENV=testing`** iken kayıtlıdır; diğer ortamlarda 404
döner (`tests/Feature/Senaryo/TestingEndpointsTest.php`). Oturum ve CSRF içermeyen `site` grubundadırlar;
Cypress onları `cy.request` ile çağırır (karar: `docs/kararlar.md` K-B4-06).

- `POST /_test/seed/{senaryo}` — tüm tabloları (migrations hariç) boşaltır, önbelleği temizler, rolleri ve
  ayarları kurar, sonra `Tests\Senaryo\Seeders\<Senaryo>Seeder`'ı istek gövdesindeki JSON parametrelerle
  çalıştırır. `{senaryo}` kebab-case'dir: `panel-user` → `PanelUserSeeder`. Yanıt: `{ senaryo, veri }`.
  Yalnızca adı `senaryo_` veya `test_` ile başlayan veritabanı sıfırlanır.
- `POST /_test/saat` — `{an}`, `{ileri}` veya `{sifirla}`. Saat önbellekte durur ve sonraki her istekte
  `App\Http\Middleware\ApplyTestingState` tarafından uygulanır (oturum süresi, yayın zamanı, giriş beklemesi).

**Yeni senaryo tohumu:** `tests/Senaryo/Seeders/<Ad>Seeder.php`, `Tests\Senaryo\ScenarioSeeder`'dan türer,
`run()` içinde veriyi kurar, Cypress'e dönecek değerleri `$this->remember('anahtar', $deger)` ile kaydeder.
Mevcut tohumlar: `empty`, `panel-user`, `gunluk-hikmet` (âyet/hadis/söz ve takvim atamaları + isteğe bağlı panel
hesabı; C1/C4), `makale` (C2: makale/deneme, isteğe bağlı panel hesabı ve kütüphanede PDF), `siir` (bir şiir;
`status`, `audio`, `title`, `body`, `other` parametreleriyle), `kulliyat` (C5; seri, eserler, isteğe bağlı panel
kullanıcısı), `sohbet-serileri` (C6), `sabit-sayfalar` (C7: sistem sayfaları, sahte iletişim kanalları; `kullanici`,
`yeni_kanal`), `etkinlik` (D1: etkinlik modülünün temeli — ayarlar, yayında aydınlatma metni, onay metni v1 — ve
`etkinlikler` listesindeki Zoom/YouTube/yüz yüze etkinlikler, onaylı ve bekleyen başvurular; `kullanicilar` editor/admin),
`whatsapp` (D2: Zoom etkinliği, Zoom bağlantısı şablonu, gönderim açık, editör;
`katilimcilar`: ad, telefon 0–9, onayli, riza, gonderildi), `operasyon` (D3: yayında/çöp kutusundaki makaleler ve bu
haftaki okunma sayıları — `yazilar` listesi `{baslik, okunma?, silinmis?}` —, `kullanici` ile panel hesabı), `aktarim`
(D4: eski sitenin gerçek verisi `aktar:hepsi` akışıyla, medyasız ve telefonu test numarasına çevrilmiş; yanıt
`veri.sozler`). WhatsApp senaryoları `bin/senaryo`'nun başlattığı taklide gider; adresi Cypress'te
`Cypress.env('WHATSAPP_TAKLIT')`.

**Gerçek dış servis yok (TG-TST-06):** WhatsApp yalnızca mock'a, e-posta `array` sürücüsüne gider; Zoom ve bot
doğrulaması (Turnstile) çağrılmaz. Telefon numaraları yalnızca `+90 555 000 00 0X` aralığından.

## Anlaşılan `data-test` adları

Arayüzü yazan modüller bu adları kullanır; senaryolar yalnızca bunlara güvenir. Yeni ad eklendikçe tabloya
yazılır.

| Ad | Öğe | Sahibi |
|---|---|---|
| `giris-eposta` | Panel giriş formu: e-posta alanı (`<input>`) | B1 |
| `giris-parola` | Panel giriş formu: parola alanı (`<input>`) | B1 |
| `giris-gonder` | Panel giriş formu: gönder düğmesi | B1 |
| `panel-ozet` | Panel özet (dashboard) sayfasının ana kapsayıcısı | B1 |
| `site-baslik` | Ziyaretçi sitesinin üst başlığı (logo/ad) | B3 |
| `site-menu` | Ziyaretçi sitesinin ana menüsü | B3 |
| `tema-dugmesi` | Tema değiştirme düğmesi (`<html data-theme="light|dark">`, `localStorage["td-theme"]`) | B3 |
| `site-alt-bilgi` | Ziyaretçi sitesinin alt bilgisi | B3 |
| `sesli-dinle` | "Sesli Dinle" oynatıcısının kapsayıcısı (`<x-site.sesli-dinle>`; ses yoksa yok) | C0 |
| `sesli-dinle-oynat` | Oynatıcının oynat/duraklat düğmesi | C0 |
| `sesli-dinle-geri` | 15 saniye geri düğmesi | C0 |
| `sesli-dinle-ileri` | 15 saniye ileri düğmesi | C0 |
| `sesli-dinle-cubuk` | Konum çubuğu (`<input type="range">`) | C0 |
| `sesli-dinle-simge` | Liste kartındaki "Sesli Dinle" göstergesi | C0 |
| `pdf-indir` | "PDF olarak indir" bağlantısı (`<x-site.pdf-indir>`; PDF yoksa yok) | C0 |
| `yayin-durumu` | Panel içerik formu: yayın durumu seçimi | C0 |
| `yayin-tarihi` | Panel içerik formu: yayın tarihi alanı | C0 |
| `surum-gecmisi` | Panel düzenleme sayfası: "Sürüm geçmişi" düğmesi (pencerede "Bu sürüme dön") | C0 |
| `pdf-taslak` | Panel liste sayfası: "PDF'ten taslak oluştur" düğmesi | C0 |
| `pdf-taslak-dosya` | "PDF'ten taslak oluştur" penceresindeki PDF seçim kutusu (tıklayınca kütüphane listesi açılır) | C2 |
| `icerik-sil`, `icerik-geri-yukle`, `icerik-kalici-sil` | Panel düzenleme sayfası: çöp kutusuna at / geri yükle / kalıcı sil (yalnızca Admin) | C0 |
| `vitrin-ozdeyis` | Ana sayfa karşılama özdeyişi (`<p class="lead">`) | C1 |
| `vitrin-dugmesi` | Ana sayfa karşılama düğmeleri (birden çok) | C1 |
| `gunun-ayeti`, `gunun-ayeti-kaynak`, `gunun-ayeti-paylas` | Ana sayfa "Günün Âyeti" kartı, kaynak satırı ve paylaşım ikonu | C1 |
| `gunun-hadisi`, `gunun-hadisi-kaynak`, `gunun-hadisi-paylas` | Ana sayfa "Günün Hadîs-i Şerîfi" kartı, kaynak satırı ve paylaşım ikonu | C1 |
| `gunun-sozu`, `gunun-sozu-metin`, `gunun-sozu-paylas` | Ana sayfa "Günün Sözü" kartı, söz metni (`<blockquote>`), imzalı paylaş düğmesi | C1 |
| `okuma-kosesi`, `okuma-kosesi-karti`, `okuma-kosesi-oku` | Ana sayfa "Okuma Köşesi" bölümü, kartları ve altın "Oku" düğmesi | C1 |
| `sohbet-kartlari`, `sohbet-dinle-dugmesi`, `risale-kartlari` | Ana sayfa "İrfan Meclisleri" (altın "Dinle" düğmesiyle) ve "İrfan Risaleleri" bölümleri (modül yoksa yok) | C1 |
| `vitrin-ozdeyis-alani`, `vitrin-kaydet` | Panel › Ana Sayfa Vitrini: özdeyiş alanı, Kaydet | C1 |
| `takvim-gunu`, `takvim-ayet`, `takvim-hadis`, `takvim-soz` | Panel takvim formu ve "… Olarak Ata" penceresi: gün ve seçimler | C1 |
| `takvim-toplu-planla` | Panel › Günün Sözü takvimi: "Toplu planla" düğmesi | C1 |
| `takvime-ata`, `takvim-ata-onay` | Âyet/hadis "… Olarak Ata" işlemi ve penceresinin "Ata" düğmesi | C1 |
| `ayet-meal`, `ayet-sure`, `ayet-no`, `hadis-metin`, `hadis-kaynak` | Panel âyet/hadis formu alanları | C1 |
| `soz-arama` | Sözler sayfası arama kutusu (`<input type="search">`) | C4 |
| `rastgele-soz` | Sözler sayfası "Rastgele" düğmesi (seçilen kart `is-highlighted` alır) | C4 |
| `soz-karti`, `soz-metni` | Sözler sayfası söz kartı (`<figure>`) ve metni | C4 |
| `soz-kopyala`, `soz-paylas`, `soz-begen` | Söz kartı imzalı kopyala, paylaş ve kalıcı kalp beğeni düğmeleri | C4 / E-D |
| `soz-sonuc-yok` | Sözler sayfası "Sonuç bulunamadı." | C4 |
| `soz-metin` | Panel söz formu (ve "Hızlı ekle") metin alanı | C4 |
| `mukerrer-uyari`, `mukerrer-onay` | Panel söz formu: benzer söz uyarısı ve "yine de kaydet" onayı | C4 |
| `soz-hizli-ekle`, `soz-hizli-ekle-onay` | Panel › Sözler: "Hızlı ekle" düğmesi ve penceresinin "Ekle" düğmesi | C4 |
| `gunun-sozu-ata` | Panel › Sözler: "Günün Sözü Olarak Ata" (satır ve düzenleme sayfası) | C4 |
| `soz-toplu-aktar`, `toplu-sozler`, `toplu-aktar-ileri`, `toplu-onizleme`, `toplu-aktar-onay` | Panel › Sözler: "Toplu içe aktar", metin alanı, sihirbaz "İleri", önizleme listesi, "Seçilenleri ekle" | C4 |
| `yazilar-kartlari`, `yazilar-makaleler`, `yazilar-denemeler`, `yazilar-siirler`, `yazilar-kart-oku` | /yazilar: kart ızgarası, makale/deneme/şiir kartları ve alta hizalı altın "Oku" düğmesi | C2 |
| `yazi-listesi`, `yazi-listesi-bos` | /makaleler, /denemeler: liste kapsayıcısı; liste boşken bilgi metni | C2 |
| `yazi-satiri`, `yazi-satiri-baslik` | Liste satırı (bağlantı) ve satırdaki başlık (sıra denetimi) | C2 |
| `yazi-okuma`, `yazi-metin`, `yazi-alt-baslik` | Okuma sayfası: `<article class="reader">`, yazının metni (`.prose`), alt başlık | C2 |
| `icindekiler`, `icindekiler-baglanti` | Okuma sayfası: içindekiler kutusu ve bölüm düğmeleri (`data-goto`) | C2 |
| `yazi-gecis`, `yazi-onceki`, `yazi-sonraki` | Okuma sayfası: önceki/sonraki geçişi | C2 |
| `yazi-baslik`, `yazi-kisa-adres`, `yazi-imza-tarihi`, `yazi-govde` | Panel makale/deneme formu: başlık, kısa adres, yayın/imza tarihi alanları ve blok editörü | C2 |
| `yazi-yeni`, `yazi-kaydet` | Panel: "Yeni makale/deneme" düğmesi; oluşturma ve düzenleme formunun kaydet düğmesi | C2 |
| `yazi-siralama`, `yazi-siralama-kaydet` | Panel liste sayfası: "Sitede sıralama" düğmesi ve penceresindeki Kaydet | C2 |
| `siir-listesi` | Şiirler listesi (`/siirler`, `.list`); şiir yoksa yerine `siir-listesi-bos` | C3 |
| `siir-satiri` | Listede bir şiirin satırı (bağlantı) | C3 |
| `siir-okuma` | Şiir okuma sayfasının gövdesi (`article.reader`) | C3 |
| `siir-metni` | Şiir metni kapsayıcısı (`.prose.poem`); her alt öğe bir kıta, mısralar satır sonuyla, son kıta imza | C3 |
| `siir-onceki`, `siir-sonraki` | Okuma sayfasında önceki / sonraki şiir bağlantısı | C3 |
| `siir-ekle` | Panel şiir listesi: "Yeni şiir" düğmesi | C3 |
| `siir-basligi`, `siir-metni-alani`, `siir-imzasi` | Panel şiir formu: başlık, şiir metni (düz metin alanı), yazar imzası | C3 |
| `siir-kaydet` | Panel şiir formu: oluştur / kaydet düğmesi | C3 |
| `kulliyat-sekmeler`, `kulliyat-sekme-{slug}` | /kitaplar ve /kitaplar/{slug}: görünür külliyat serilerinin sekme çubuğu (tek seride gizli) ve her seri sekmesi | C5 |
| `kulliyat-seri` | /kitaplar: seçili serinin kapsayıcısı (eserli seri bölümü veya "Yakında" kartı) | C5 |
| `kulliyat-yakinda` | /kitaplar: görünür eseri olmayan serinin "Yakında…" etiketi | C5 |
| `kulliyat-bos` | /kitaplar: hiç seri yokken gösterilen kart | C5 |
| `eser-karti`, `eser-kapak`, `eser-basligi`, `eser-oku` | /kitaplar: eser kartı, kapak bağlantısı, ad bağlantısı, "Oku" düğmesi (kartta PDF varsa `pdf-indir`) | C5 |
| `risale-okuyucu` | Risale okuyucusunun kapsayıcısı (`<article class="reader">`) | C5 |
| `okuma-suresi` | Okuyucu: "Aykut Tosun · N dk okuma" | C5 |
| `icindekiler`, `icindekiler-bolum` | Okuyucu: içindekiler listesi ve bölüm düğmeleri (`data-goto`; bölüm yoksa liste yok) | C5 |
| `risale-metni` | Okuyucu: risale gövdesi (`<div class="prose risale">`) | C5 |
| `risale-gecis`, `onceki-risale`, `sonraki-risale` | Okuyucu: seri içinde önceki/sonraki geçişi | C5 |
| `eser-serisi`, `eser-sira-no`, `eser-adi` | Panel eser formu: seri seçimi, seri sıra numarası, eser adı | C5 |
| `seri-adi` | Panel seri formu: seri adı | C5 |
| `eser-icindekiler`, `eser-bolum-duzenle` | Panel eser düzenleme: bölüm listesi ve bölüm düzenleme bağlantıları | C5 |
| `bolum-ekle`, `bolum-basligi`, `bolum-metni` | Panel eser düzenleme: "Bölüm ekle" düğmesi ve penceredeki başlık / ilk paragraf alanları | C5 |
| `bolum-basligi-duzenle`, `bolum-sil`, `esere-don` | Panel bölüm sayfası: bölüm başlığı alanı, "Bölümü sil", "Esere dön" | C5 |
| `pdf-taslak-seri` | Panel "PDF'ten bölümlü taslak" penceresi: seri seçimi | C5 |
| `sohbet-listesi`, `sohbet-karti`, `sohbet-karti-dugme`, `sohbet-yok` | /sohbetler: kart ızgarası, seri kartı (bağlantı), alta hizalı altın düğme, seri yokken bilgilendirme | C6 |
| `podcast-olarak-dinle` | /sohbetler: "Podcast olarak dinle" bağlantısı | C6 |
| `sohbet-oynatici`, `sohbet-oynatici-baslat` | Seri sayfası: YouTube oynatma listesi kutusu (`data-pl` = liste kimliği; dokununca içine youtube-nocookie çerçevesi gelir) ve yer tutucu düğmesi | C6 |
| `sohbet-bilgi-karti` | Seri sayfası: oynatma listesi yokken YouTube kanalına yönlendiren bilgi kartı | C6 |
| `sohbet-dinle`, `sohbet-youtube`, `sohbet-youtube-kanali`, `sohbet-spotify`, `sohbet-apple-podcasts`, `sohbet-paylas` | Seri sayfası: dinleme/paylaşım bağlantıları satırı ve düğmeleri | C6 |
| `podcast-listesi`, `podcast-karti`, `podcast-spotify`, `podcast-apple-podcasts`, `podcast-yok` | /podcastler: ızgara, seri kartı, platform bağlantıları, seri yokken bilgilendirme | C6 |
| `sohbet-yeni`, `sohbet-kaydet` | Panel › Sohbetler › Seriler: "Yeni" ve düzenleme sayfasının "Kaydet" düğmesi | C6 |
| `sohbet-alan-baslik`, `sohbet-alan-adres`, `sohbet-alan-kisa-tanitim`, `sohbet-alan-aciklama`, `sohbet-alan-oynatma-listesi`, `sohbet-alan-youtube-kanali`, `sohbet-alan-spotify`, `sohbet-alan-apple-podcasts` | Panel seri formu alanları (`<input>`/`<textarea>`) | C6 |
| `biyografi-portre`, `biyografi-giris`, `biyografi-etiketleri`, `biyografi-metni`, `biyografi-alinti` | Biyografi (/aykut-tosun): portre `<img>`, öne çıkan giriş paragrafı, etiketler, paragraflar, âyet kutusu | C7 |
| `sayfa-baslik` | Ziyaretçi sayfa başlığı bandı (`<section class="page-head">`: yol izi, `<h1>` ve alt başlık) | E-D |
| `tefekkurilik-metni`, `tefekkurilik-sekmeler`, `tefekkurilik-sekme-{slug}` | Tefekkürîlik (/tefekkurilik ve /tefekkurilik/{slug}): içerik blokları, dinamik sekme çubuğu ve her sekme bağlantısı | E-D |
| `site-baslik-ici`, `site-ust-eylemler`, `header-share`, `drawer-share-site` | Site üst çubuğu iç kapsayıcısı (`.topbar-in`), sağ eylem düğmeleri, mobil üst çubuk paylaşım düğmesi ve kurulu uygulama çekmece paylaşım düğmesi | E-D |
| `etkinlik-eylemler`, `etkinlik-paylas` | Etkinlik detay sayfası eylem satırı ve içerik içi paylaşım düğmesi | E-D |
| `dipnot-ref`, `dipnot-baloncuk`, `dipnot-baloncuk-baslik`, `dipnot-baloncuk-icerik`, `dipnot-baloncuk-kapat` | Metin içi dipnot göndermesi ve sayfa içi dipnot baloncuğu | E-D |
| `header-search-open`, `header-search-form`, `header-search-input`, `header-search-submit`, `header-search-close` | Üst çubukta yana açılan arama düğmesi, katmanı, giriş alanı, gönder ve kapat düğmeleri | E-D |
| `drawer-search-form`, `drawer-search-input`, `drawer-search-submit` | Mobil çekmece menüdeki arama formu, giriş alanı ve gönder düğmesi | E-D |
| `istatistik-begenilen-sozler`, `istatistik-begeni` | Yönetim › İstatistikler: "En çok beğenilen sözler" tablosu ve toplam söz beğenisi özet kartı | E-D |
| `iletisim-okul`, `iletisim-aykut`, `iletisim-kanali` | İletişim (/iletisim): Tefekkür Denizi İrfan Okulu ve Aykut Tosun sütunları, kanal bağlantısı | C7 |
| `uygulama-sekmesi`, `uygulama-adimlari-ios`, `uygulama-adimlari-android`, `uygulama-adimlari-bilgisayar` | Uygulama rehberi (/uygulama): platform sekme düğmesi, platformun adım kartı | C7 |
| `uygulama-yukle`, `uygulama-paylas` | Uygulama rehberi: "Uygulamayı Yükle" (yalnızca tarayıcı destekliyorsa görünür), "Bu bağlantıyı paylaş" | C7 |
| `sayfa-metni` | Genel sayfa (/sayfa/{slug}): içerik bloklarının kapsayıcısı | C7 |
| `sayfa-ekle`, `tefekkurilik-sekme-ekle`, `sayfa-olustur`, `sayfa-kaydet`, `sayfa-sitede-ac` | Panel Site › Sayfalar: "Yeni sayfa", "Yeni Tefekkürîlik sekmesi", oluşturma ve kaydetme düğmeleri, "Sitede aç" bağlantısı | C7 / E-D |
| `sayfa-sablon`, `sayfa-basligi`, `sayfa-alt-basligi`, `sayfa-sira`, `sayfa-govdesi` | Panel sayfa formu: şablon seçimi, başlık, alt başlık/giriş metni (`<input>`/`<textarea>`), sekme sırası, içerik blokları | C7 / E-D |
| `biyografi-giris-alani`, `biyografi-metni-alani`, `uygulama-adim-ios`, `uygulama-adim-android`, `uygulama-adim-bilgisayar` | Panel sayfa formu: biyografinin giriş paragrafı, tek akışkan biyografi editörü, rehberin platform adımları (`<input>`) | C7 / E-D |
| `editor-alani`, `editor-arac-arapca`, `editor-arac-alinti`, `editor-arac-beyit`, `editor-arac-dipnot`, `editor-arac-imza` | Panel zengin metin editörü yazım alanı ve üst araç çubuğundaki özel blok düğmeleri | E-D |
| `arama-formu`, `arama-kutusu`, `arama-gonder` | /arama: arama formu, sorgu kutusu (`name="q"`), "Ara" düğmesi | C-E |
| `arama-ozeti`, `arama-grubu` (`data-tur` = ContentType), `arama-sonucu` | /arama: "… için N sonuç", tür grubu, sonuç satırı (sayfası olan türde bağlantı) | C-E |
| `etkinlik-listesi`, `etkinlik-karti`, `etkinlik-baglanti`, `etkinlik-yok`, `etkinlik-bilgi-karti` | /etkinlikler: liste, kart, karttaki başlık bağlantısı, etkinlik yokken bilgi, alttaki bilgilendirme kartı | D1 |
| `yaklasan-etkinlikler`, `yaklasan-etkinlikler-tumu`, `yaklasan-etkinlikler-listesi` | Ana sayfa (/): yaklaşan etkinlikler bölümü, "Tümü →" bağlantısı, kart listesi | E-D |
| `etkinlik-durumu`, `basvuru-kapali`, `etkinlik-izle`, `etkinlik-bilgileri`, `etkinlik-iptal`, `etkinlik-aciklama`, `etkinlik-yeri` | Kart/etkinlik sayfası: durum rozeti, form kapalıysa nedeni, herkese açık yayın bağlantısı, bilgi kutusu, iptal bildirimi, açıklama, yer | D1 |
| `katilim-talebi-olustur` | "Katılım Talebi Oluştur" (kart ve etkinlik sayfası; forma gider) | D1 |
| `katilim-formu`, `katilim-ad`, `katilim-ulke`, `katilim-telefon`, `katilim-eposta`, `katilim-sehir`, `katilim-not`, `katilim-devam`, `katilim-onay`, `katilim-gonder` | Katılım talebi formu ve alanları | D1 |
| `bot-dogrulama`, `aydinlatma-metni-baglantisi`, `katilim-hatalari`, `katilim-telefon-hatasi`, `katilim-uyari`, `katilim-etkinlik`, `katilim-alindi` | Bot doğrulama alanı (testte gizli belirteç), onay metnindeki bağlantı, hata özeti, telefon hatası, mükerrer başvuru bilgisi, etkinlik özeti, başarı kutusu | D1 |
| `basvuru-durumu`, `basvuru-ad`, `basvuru-onayla`, `basvuru-reddet`, `basvuru-yedege-al`, `basvuru-iptal-et`, `basvuru-beklemeye-al` | Panel başvuru tablosu: durum ve ad hücreleri, satır işlemleri | D1 |
| `bekleyenleri-onayla`, `bekleyenleri-onayla-onay`, `secilenleri-onayla`, `toplu-islemler`, `basvuru-elle-ekle`, `onceki-haftadan-aktar` | Panel başvurular: toplu onay kısayolu ve onayı, toplu işlem menüsü, elle kayıt, önceki haftadan aktar | D1 |
| `basvurular-disari-aktar`, `disari-aktar-bicim`, `disari-aktar-indir` | Başvuruları dışa aktar: düğme, biçim seçimi (yerel `<select>`), indir | D1 |
| `etkinlik-yeni`, `etkinlik-kaydet`, `etkinlik-kopyala`, `etkinlik-alan-*` | Panel › Etkinlikler: yeni, kaydet, sonraki haftaya kopyala, form alanları | D1 |
| `katilimci-disari-aktar`, `katilimci-verisini-sil`, `engel-alan-telefon`, `etkinlik-ayar-*` | Katılımcı verisi (yalnızca Admin), Engellenenler formu, Etkinlik Ayarları | D1 |
| `katilimci-verisini-sil-onay`, `ozet-whatsapp` | "Verisini sil" penceresinin "Kalıcı olarak sil" düğmesi; Özet › Yaklaşan etkinlikler'de Zoom bağlantısı mesajlarının durumu | D-E |
| `whatsapp-etkinlik`, `whatsapp-mesaj-turu`, `whatsapp-durum-suzgeci` | Panel › WhatsApp Gönderimi: etkinlik, mesaj amacı ve WhatsApp durumu seçimleri (son ikisi `<select>`) | D2 |
| `whatsapp-ozet`, `ozet-toplam-basvuru`, `ozet-onayli`, `ozet-iletilen`, `ozet-iletilemeyen`, `ozet-bekleyen`, `ozet-gonderilmeyen` | Etkinlik özeti bölümü ve sayıları | D2 |
| `whatsapp-tum-onaylilara`, `whatsapp-gonder-onay` | "Tüm Onaylılara Gönder" ve penceresinin "Gönder" düğmesi | D2 |
| `whatsapp-gonderilmeyenlere`, `whatsapp-gonderilmeyenlere-onay`, `whatsapp-iletilemeyenlere`, `whatsapp-iletilemeyenlere-onay` | "Gönderilmeyenlere Gönder" / "İletilemeyenlere Yeniden Gönder" ve onay düğmeleri | D2 |
| `whatsapp-sablon`, `whatsapp-zaman`, `whatsapp-dakika`, `whatsapp-onizleme` | Gönderim penceresi: şablon `<select>`, zaman seçimi, "kaç dakika önce", kişiye özel önizleme | D2 |
| `whatsapp-alici` | Listede katılımcı hücresi: ad + "WhatsApp: <durum> — <neden>" | D2 |
| `whatsapp-durumu`, `whatsapp-neden` | Listede WhatsApp durum rozeti ve neden (D1'in başvuru tablosunda da) | D2 |
| `whatsapp-onizle`, `whatsapp-yeniden-gonder`, `whatsapp-numara-duzelt`, `whatsapp-numara`, `whatsapp-secilenlere` | Satır işlemleri, numara alanı, toplu "Seçilenlere Gönder" | D2 |
| `whatsapp-zamanlananlar`, `whatsapp-zamanlanmis-iptal`, `whatsapp-yenile`, `whatsapp-gonderim-ac` | Zamanlanmış gönderim listesi ve iptali, "Yenile", etkinlik sayfasından ekrana geçiş | D2 |
| `sablon-adi`, `sablon-amaci`, `sablon-meta-adi`, `sablon-metni`, `sablon-onizleme`, `sablon-yeni` | Panel › Mesaj Şablonları formu ve "Yeni şablon" | D2 |
| `whatsapp-gonderim-acik`, `whatsapp-ayar-kaydet`, `whatsapp-baglanti-sina` | Site › WhatsApp Ayarları: gönderim anahtarı, Kaydet, "Bağlantıyı sına" | D2 |
| `yedekler`, `yedek-al`, `yedek-surdur` | Panel › Yönetim › Yedekler: sayfa kapsayıcısı, "Şimdi yedek al", "Sürdür" | D3 |
| `yedek-listesi`, `yedek-satiri`, `yedek-son-indirme`, `yedek-indir` | Yedek listesi, satırın "Alınma" hücresi, "Son indirme" hücresi, "İndir" bağlantısı (imzalı adres) | D3 |
| `yedek-indirme-uyarisi`, `yedek-suruyor`, `yedek-hatasi` | Yedekler: 7 gün indirme uyarısı, süren yedek, son yedek hatası | D3 |
| `cop-kutusu-sayfasi`, `cop-kutusu`, `cop-kutusu-kaydi`, `cop-kutusu-suresi` | Panel › Yönetim › Çöp Kutusu: sayfa, tablo, satırın ad hücresi, saklama süresi metni | D3 |
| `cop-kutusu-geri-yukle`, `cop-kutusu-kalici-sil`, `cop-kutusu-gun` | Çöp Kutusu: satır "Geri yükle" / "Kalıcı sil" (yalnızca Admin), saklama süresi penceresinin gün alanı | D3 |
| `istatistikler`, `istatistik-donem`, `istatistik-okunma`, `istatistik-dinleme` | Panel › Yönetim › İstatistikler: sayfa, dönem seçimi, toplam okunma/dinleme kutuları | D3 |
| `istatistik-yazilar`, `istatistik-siirler`, `istatistik-risaleler`, `istatistik-dinlenenler`, `istatistik-diger` | İstatistikler: en çok okunan yazılar, şiirler, risaleler, en çok dinlenenler, diğer sayfalar tabloları | D3 |
| `ozet-icerik-<tür>`, `ozet-bekleyen-basvuru`, `ozet-hizli-ekle` | Özet: tür başına içerik sayısı kutusu (`eser`, `makale` …), onay bekleyen başvuru, "Hızlı ekle" menüsü | D3 |
| `ozet-son-yedek`, `ozet-yedek-uyarisi`, `ozet-yedek-indirme`, `ozet-cop-kutusu`, `ozet-anonimlestirme` | Özet › Bakım (Admin): son yedek, indirme uyarısı (veya güncel), çöp kutusu, anonimleştirme | D3 |
| `ozet-yaklasan-etkinlikler`, `ozet-zamanlanmis`, `ozet-en-cok-okunanlar`, `ozet-gunun-ayeti`, `ozet-gunun-hadisi`, `ozet-gunun-sozu` | Özet: yaklaşan etkinlikler, zamanlanmış yayınlar, son 7 günün en çok okunanları, bugünün hikmeti | D3 |
| `ayar-sayfa-onbellegi`, `onbellegi-temizle` | Site › Ayarlar: tam sayfa önbelleği anahtarı, "Önbelleği temizle" | D3 |

## Başlangıç senaryoları

| Dosya | Durum |
|---|---|
| `guvenlik/gizli-yollar.feature` (`@duman`, TG-ENV-07) | Etkin, geçiyor |
| `kimlik/giris.feature` (`@panel`) | Etkin, geçiyor |
| `kabuk/ana-sayfa.feature` (`@ziyaretci`) | Etkin, iki görünümde geçiyor |
| `gunluk-hikmet/ana-sayfa.feature` (`@ziyaretci`, TG-APP-06/11/24) | Etkin, iki görünümde geçiyor |
| `gunluk-hikmet/vitrin.feature` (`@panel`, TG-APP-06/24) | Etkin, iki görünümde geçiyor |
| `sozler/sozler.feature` (`@ziyaretci`, TG-APP-11/22) | Etkin, iki görünümde geçiyor |
| `sozler/panel.feature` (`@panel`, TG-APP-06/11) | Etkin, iki görünümde geçiyor |
| `icerik/makale.feature` (`@makale`; ziyaretçi ve panel; site geneli arama taslağı TG-APP-22) | Etkin, iki görünümde geçiyor (C2, arama C-E) |
| `siir/okuma.feature` (`@ziyaretci @siir`, TG-APP-10/21/02) | Etkin, iki görünümde geçiyor |
| `siir/panel.feature` (`@panel @siir`, TG-APP-10) | Etkin, iki görünümde geçiyor |
| `sohbet/sohbet-sayfasi.feature`, `sohbet/podcastler.feature` (`@sohbet`) | Etkin, iki görünümde geçiyor; YouTube istekleri sahte yanıtla karşılanır |
| `sayfalar/*.feature` (`@sayfalar`: biyografi, iletişim, uygulama rehberi, yeni sayfa) | Etkin, iki görünümde geçiyor |
| `etkinlik/katilim-talebi.feature`, `etkinlik/kapali-form.feature` (`@ziyaretci @etkinlik`, TG-APP-14/15/16, TG-DB-07, TG-SEC-14) | Etkin, iki görünümde |
| `etkinlik/basvuru-yonetimi.feature` (`@panel @etkinlik`, TG-APP-16, TG-SEC-13) | Etkin, iki görünümde (`--mobilde-hepsi`) |
| `etkinlik/ozet-ve-kisisel-veri.feature` (`@panel @etkinlik`, TG-APP-05, TG-APP-16, TG-APP-18, TG-SEC-15) | Etkin, iki görünümde (`--mobilde-hepsi`; entegrasyon) |
| `whatsapp/gonderim.feature` (`@panel @whatsapp`, TG-APP-17/18, TG-DB-08, TG-SEC-14) | Etkin; taklide gönderim → imzalı webhook → panelde durum (D2) |
| `operasyon/yonetim.feature` (`@panel @operasyon`, TG-DB-11/TG-DB-10/TG-APP-25: yedek alma ve indirme, çöp kutusundan geri yükleme, istatistik) | Etkin, iki görünümde geçiyor (D3) |
