# Katkı rehberi

Bu depo tek geliştiricilidir ama kurallar herkes (ve yapay zekâ ajanları) için aynıdır. Bağlayıcı kaynaklar:
[teknik gereksinimler](docs/gereksinimler/teknik-gereksinimler.md) (TG), [uygulama planı](docs/uygulama-plani.md),
[karar kayıtları](docs/kararlar.md).

## Akış (TG §8)

1. `main`'den kısa ömürlü bir dal açın: `feat/…`, `fix/…`, `chore/…`, `docs/…`.
2. Yerelde aynı denetimleri çalıştırın (TG-CI-08):

   ```sh
   make lint       # Pint, PHPStan, Rector, ESLint, Prettier, Stylelint, actionlint, zizmor, Gherkin
   make test       # unit + komponent testleri, migration gidiş-dönüşü, kapsam eşiği
   make senaryo    # Cypress senaryoları, masaüstü ve mobil
   ```

3. PR açın. Başlık ve commit mesajları Conventional Commits biçimindedir (TG-GIT-05): `feat(etkinlik): başvuru formu`,
   `fix: giriş sayfasında boş parola`. Birleştirme rebase merge ile yapılır. PR şablonunu doldurun
   (TG-GIT-06).
4. Tüm zorunlu denetimler yeşil olmadan ve açık inceleme konuşması varken merge edilemez (TG-GIT-02, TG-GIT-04).
   Acil düzeltmeler de aynı yoldan geçer (TG-GIT-07).

İsteğe bağlı ama önerilir: `make hooks` ile pre-commit kancalarını (Pint, ESLint, gitleaks) açın (TG-GIT-12).
Kancalar CI'ın yerine geçmez. Not: `core.hooksPath` depo genelinde ayarlanır, bütün worktree'leri etkiler.

## Testler

- Her TG kimliği en az bir testte geçer (TG-TST-01): Pest'te `->group('TG-APP-14')`, senaryoda `@TG-APP-14`.
- Kapsam: genel en az %80, `app/Domain` en az %90 (TG-TST-02; `make kapsam`).
- Senaryo testleri: [tests/senaryolar/README.md](tests/senaryolar/README.md).

### Kararsız (flaky) testler — TG-TST-09

Kararsız test, aynı kodla bazen geçip bazen kalan testtir. **Yeniden deneme ile gizlenmez**: Pest'te yeniden
deneme yoktur, Cypress'te `retries: 0`'dır ve bu ayar değiştirilmez.

1. Kararsızlık fark edildiği gün bir issue açılır (`flaky` etiketi): test adı, başarısız çalıştırmanın bağlantısı,
   hata çıktısı, varsa ekran görüntüsü/video (CI artefaktı `senaryo-sonuclari-*`).
2. **En geç 2 iş günü içinde** ya kök neden düzeltilir ya da test karantinaya alınır:
   - Pest: `->skip('Kararsız: #<issue> — <neden>')`
   - Senaryo: `@karantina` etiketi ve issue numarası yorumu; `make senaryo` (yerelde ve CI'da) bu etiketi
     çalıştırmaz.
3. Karantinadaki test issue kapanana kadar izlenir; karantina kalıcı bir çözüm değildir, karantinaya alınan
   test ilgili TG kimliğinin tek testi ise yerine geçici başka bir test yazılır.
4. Tipik nedenler: zamana bağlı beklentiler (saat için `POST /_test/saat` kullanın), senaryolar arası veri
   bağımlılığı (her senaryo kendi verisini `cy.tohumla` ile kurar), sabit `cy.wait(ms)` (yerine görünürlük veya
   ağ isteği beklenir), sıralamaya güvenen sorgular.

Not: `@karantina` etiketi `@wip` gibi davranır; ikisini de çalıştırmak için `bin/senaryo --wip`.

### Hata düzeltmesi testle gelir — TG-TST-10

Hata düzeltmesi içeren her PR, **önce hatayı yeniden üreten** bir test ekler: test düzeltmeden önce kırmızı,
sonra yeşildir. Test, hatanın görüldüğü seviyede yazılır (unit, komponent veya senaryo). PR açıklamasında
"Eklenen testler" bölümüne bu test yazılır; düzeltme bir karar gerektirdiyse `docs/kararlar.md`'ye eklenir.

## Kod kuralları (özet)

- Arayüz metinleri, dokümanlar ve karar kayıtları Türkçe; kod tanımlayıcıları İngilizce.
- Çalışma zamanı kodu `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, `symlink`, `link`
  kullanamaz (TG-ARC-01); mimari testler bunu zorlar. Zamanlanmış işler yalnızca `Schedule::call`/`Schedule::job`.
- `env()` yalnızca `config/` altında (TG-CFG-03).
- Migration'lar geriye uyumlu ve `down()` metotludur (TG-DB-02, TG-DB-03); her modül planın §5'teki zaman
  damgası bloğunu kullanır.
- Yeni bağımlılık eklemeden önce Laravel/Filament'in yerleşik özelliği aranır; eklenirse gerekçesi
  `docs/kararlar.md`'ye yazılır.
- Gizli bilgi depoya girmez (TG-CFG-01); sızıntı olursa [docs/github-kurulum.md](docs/github-kurulum.md)
  bölüm 7 uygulanır.
