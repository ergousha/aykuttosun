# Eski adres eşlemesi

<!-- Bu dosya üretilir: bin/artisan aktar:adresler --yaz=docs/eski-adresler.md (kaynak: database/legacy/eski-dosyalar.txt). Elle düzenlemeyin. -->

Eski statik sitenin (`origin/legacy`) her dosyasının adresi ve yeni sitedeki karşılığı (plan §4.12, TG §11 adım 5). Beklentiler `tests/Feature/Legacy/LegacyUrlMappingTest.php` ile gerçek eski veri aktarılmış veritabanında doğrulanır; sunucuda `bin/artisan aktar:adresler` aynı denetimi yapar. Eski `/#/…` bağlantıları tarayıcıda yeni adrese taşınır (K-B3-11).

Özet: 49 sayfa, 15 kaldırıldı, 9 statik dosya, 26 yönlendirme, 4 rota (toplam 103).

| Eski adres | Tür | Yeni adres | Beklenen | Not |
|---|---|---|---|---|
| `/` | sayfa | `/` | 200 | Ana sayfa |
| `/.github/workflows/sync-tefekkurdenizi.yml` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/.gitignore` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/.htaccess` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/404.html` | kaldırıldı | — | 403/404 | Eski derleme/hata dosyası; sayfalar sunucuda çizilir, varlıklar Vite ile derlenir |
| `/BENIOKU.md` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/Siteyi Yerelde Ac.bat` | kaldırıldı | — | 403/404 | Eski sitenin yerel çalıştırma betiği; içerik değil |
| `/_headers` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/assets/app.js` | kaldırıldı | — | 403/404 | Eski derleme/hata dosyası; sayfalar sunucuda çizilir, varlıklar Vite ile derlenir |
| `/assets/data.js` | kaldırıldı | — | 403/404 | Eski derleme/hata dosyası; sayfalar sunucuda çizilir, varlıklar Vite ile derlenir |
| `/assets/risaleler.js` | kaldırıldı | — | 403/404 | Eski derleme/hata dosyası; sayfalar sunucuda çizilir, varlıklar Vite ile derlenir |
| `/assets/style.css` | kaldırıldı | — | 403/404 | Eski derleme/hata dosyası; sayfalar sunucuda çizilir, varlıklar Vite ile derlenir |
| `/aykut-tosun/` | sayfa | `/aykut-tosun` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/bir-omrun-demi/` | sayfa | `/deneme/bir-omrun-demi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/dervis-kebabi/` | sayfa | `/deneme/dervis-kebabi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/kabz-ve-bast-hali/` | sayfa | `/deneme/kabz-ve-bast-hali` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/kader-ve-gayret/` | sayfa | `/deneme/kader-ve-gayret` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/kendinden-eksilmek/` | sayfa | `/deneme/kendinden-eksilmek` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/naz-ve-niyaz/` | sayfa | `/deneme/naz-ve-niyaz` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/tamamlanmak/` | sayfa | `/deneme/tamamlanmak` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/tencere-i-gonulden/` | sayfa | `/deneme/tencere-i-gonulden` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/tevazu-uzerine/` | sayfa | `/deneme/tevazu-uzerine` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/deneme/umit-kapisi/` | sayfa | `/deneme/umit-kapisi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/denemeler/` | sayfa | `/denemeler` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/etkinlikler/` | sayfa | `/etkinlikler` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/icons/apple-touch-icon.png` | statik dosya | `/icons/apple-touch-icon.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/favicon-32.png` | statik dosya | `/icons/favicon-32.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/icon-192.png` | statik dosya | `/icons/icon-192.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/icon-512.png` | statik dosya | `/icons/icon-512.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/maskable-192.png` | statik dosya | `/icons/maskable-192.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/maskable-512.png` | statik dosya | `/icons/maskable-512.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/og-image.png` | statik dosya | `/icons/og-image.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/tefekkur-denizi-simge.png` | statik dosya | `/icons/tefekkur-denizi-simge.png` | 200 (statik) | Aynı adreste statik dosya |
| `/icons/tefekkur-denizi-yatay.png` | statik dosya | `/icons/tefekkur-denizi-yatay.png` | 200 (statik) | Aynı adreste statik dosya |
| `/iletisim/` | sayfa | `/iletisim` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/kitaplar/` | sayfa | `/kitaplar` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/logo/png/aykut-tosun-ikon-altin-krem.png` | yönlendirme | `/brand/png/aykut-tosun-ikon-altin-krem.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-ikon-beyaz.png` | yönlendirme | `/brand/png/aykut-tosun-ikon-beyaz.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-ikon-lacivert-zemin.png` | yönlendirme | `/brand/png/aykut-tosun-ikon-lacivert-zemin.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-ikon-lacivert.png` | yönlendirme | `/brand/png/aykut-tosun-ikon-lacivert.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-ikon-uygulama.png` | yönlendirme | `/brand/png/aykut-tosun-ikon-uygulama.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-kare-altin-krem.png` | yönlendirme | `/brand/png/aykut-tosun-kare-altin-krem.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-kare-beyaz.png` | yönlendirme | `/brand/png/aykut-tosun-kare-beyaz.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-kare-lacivert-zemin.png` | yönlendirme | `/brand/png/aykut-tosun-kare-lacivert-zemin.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-kare-lacivert.png` | yönlendirme | `/brand/png/aykut-tosun-kare-lacivert.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-yatay-altin-krem.png` | yönlendirme | `/brand/png/aykut-tosun-yatay-altin-krem.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-yatay-beyaz.png` | yönlendirme | `/brand/png/aykut-tosun-yatay-beyaz.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-yatay-lacivert-zemin.png` | yönlendirme | `/brand/png/aykut-tosun-yatay-lacivert-zemin.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/png/aykut-tosun-yatay-lacivert.png` | yönlendirme | `/brand/png/aykut-tosun-yatay-lacivert.png` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-ikon-altin-krem.svg` | yönlendirme | `/brand/svg/aykut-tosun-ikon-altin-krem.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-ikon-beyaz.svg` | yönlendirme | `/brand/svg/aykut-tosun-ikon-beyaz.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-ikon-lacivert-zemin.svg` | yönlendirme | `/brand/svg/aykut-tosun-ikon-lacivert-zemin.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-ikon-lacivert.svg` | yönlendirme | `/brand/svg/aykut-tosun-ikon-lacivert.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-ikon-uygulama.svg` | yönlendirme | `/brand/svg/aykut-tosun-ikon-uygulama.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-kare-altin-krem.svg` | yönlendirme | `/brand/svg/aykut-tosun-kare-altin-krem.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-kare-beyaz.svg` | yönlendirme | `/brand/svg/aykut-tosun-kare-beyaz.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-kare-lacivert-zemin.svg` | yönlendirme | `/brand/svg/aykut-tosun-kare-lacivert-zemin.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-kare-lacivert.svg` | yönlendirme | `/brand/svg/aykut-tosun-kare-lacivert.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-yatay-altin-krem.svg` | yönlendirme | `/brand/svg/aykut-tosun-yatay-altin-krem.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-yatay-beyaz.svg` | yönlendirme | `/brand/svg/aykut-tosun-yatay-beyaz.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-yatay-lacivert-zemin.svg` | yönlendirme | `/brand/svg/aykut-tosun-yatay-lacivert-zemin.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/logo/svg/aykut-tosun-yatay-lacivert.svg` | yönlendirme | `/brand/svg/aykut-tosun-yatay-lacivert.svg` | 301 → 200 (statik) | Logolar /brand altına taşındı (K-A1-18) |
| `/makale/allahin-rahmetinden-umit-kesilir-mi/` | sayfa | `/makale/allahin-rahmetinden-umit-kesilir-mi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/makale/bir-muminin-en-buyuk-sermayesi-ihlas/` | sayfa | `/makale/bir-muminin-en-buyuk-sermayesi-ihlas` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/makale/kalbin-en-buyuk-hastaligi-gaflet/` | sayfa | `/makale/kalbin-en-buyuk-hastaligi-gaflet` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/makale/kalplerin-anahtari-sukur/` | sayfa | `/makale/kalplerin-anahtari-sukur` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/makale/kuranin-en-guclu-emirlerinden-biri-dogru-olmak/` | sayfa | `/makale/kuranin-en-guclu-emirlerinden-biri-dogru-olmak` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/makale/mumini-yukselten-en-buyuk-ahlak-affetmek/` | sayfa | `/makale/mumini-yukselten-en-buyuk-ahlak-affetmek` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/makaleler/` | sayfa | `/makaleler` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/manifest.webmanifest` | rota | `/manifest.webmanifest` | 200 | Aynı adreste uygulama rotası |
| `/podcastler/` | sayfa | `/podcastler` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/risale/hakiki-tevhid/` | sayfa | `/risale/hakiki-tevhid` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/risale/ihsan/` | sayfa | `/risale/ihsan` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/risale/insan/` | sayfa | `/risale/insan` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/risale/tevekkul/` | sayfa | `/risale/tevekkul` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/robots.txt` | rota | `/robots.txt` | 200 | Aynı adreste uygulama rotası |
| `/siir/ask-aldi-nefsimi/` | sayfa | `/siir/ask-aldi-nefsimi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/bir-gul-acsa-bag-i-hakk-ta/` | sayfa | `/siir/bir-gul-acsa-bag-i-hakk-ta` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/edeb-ya-hu/` | sayfa | `/siir/edeb-ya-hu` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/ey-arayan-goge-bakma/` | sayfa | `/siir/ey-arayan-goge-bakma` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/gonul-bir-kapiya-varinca/` | sayfa | `/siir/gonul-bir-kapiya-varinca` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/hak-asiklari-gece-uyur-mu/` | sayfa | `/siir/hak-asiklari-gece-uyur-mu` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/hal-gelince-dil-susar/` | sayfa | `/siir/hal-gelince-dil-susar` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/kimi-aramak-gerek/` | sayfa | `/siir/kimi-aramak-gerek` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/mirac/` | sayfa | `/siir/mirac` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/sadakat-andi/` | sayfa | `/siir/sadakat-andi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/sir-soz-ile-olur/` | sayfa | `/siir/sir-soz-ile-olur` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siir/sofranin-son-lokmasi/` | sayfa | `/siir/sofranin-son-lokmasi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/siirler/` | sayfa | `/siirler` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/sitemap.xml` | rota | `/sitemap.xml` | 200 | Aynı adreste uygulama rotası |
| `/sohbet/irfan/` | sayfa | `/sohbet/irfan` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/sohbet/kelam-i-kadim/` | sayfa | `/sohbet/kelam-i-kadim` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/sohbet/mesnevi/` | sayfa | `/sohbet/mesnevi` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/sohbet/nutuklar/` | sayfa | `/sohbet/nutuklar` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/sohbetler/` | sayfa | `/sohbetler` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/sozler/` | sayfa | `/sozler` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/sw.js` | rota | `/sw.js` | 200 | Aynı adreste uygulama rotası |
| `/tools/build.js` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/tools/sync-tefekkur.js` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/tools/template.html` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/tools/yerel-sunucu.ps1` | kaldırıldı | — | 403/404 | Eski sitenin araç/ayar dosyası; içerik değil |
| `/uygulama/` | sayfa | `/uygulama` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
| `/yazilar/` | sayfa | `/yazilar` | 301 → 200 | Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider |
