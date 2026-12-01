**Aykut Tosun Web Sitesi ve Özel İçerik Yönetim Sistemi (Yönetim Paneli)**

**İş Gereksinimleri Dokümanı**

V1.0 – 20-11-2026

**1. Projenin Amacı ve İş Hedefleri**

Mevcut **Aykut Tosun** web sitesi (aykuttosun.org), zengin içeriğini okuyucuya sade, hızlı ve mobil uygulama konforunda sunmaktadır; ancak içerik ekleme ve güncelleme işlemleri dosya düzenleme adımlarına dayanmakta, ayrıca bazı görsel ve PDF dosyaları harici platformlar üzerinden çağrılmaktadır.

Bu projenin temel iş amacı; sitenin mevcut estetik kimliğini, okuma konforunu ve hızını **birebir koruyarak**, tüm içeriklerin veritabanı destekli bir yapıya kavuşturulması ve teknik bilgi gerektirmeyen, **WordPress kullanım kolaylığında fakat yalnızca bu sitenin içerik dünyasına özel tasarlanmış bir Web Yönetim Paneli (Admin Paneli)** üzerinden yönetilmesidir.

**Temel İş Hedefleri:**

- **Tek Merkezden Bağımsız Yönetim:** Yazı, şiir, söz, risale/kitap, sohbet serisi, podcast, etkinlik, biyografi, iletişim bilgileri, görseller, ses kayıtları ve PDF dosyalarının hiçbir teknik araca ihtiyaç duyulmadan web tarayıcısı üzerinden eklenip güncellenebilmesi.

- **Siteye Özel Sade Deneyim:** Genel amaçlı sistemlerdeki karmaşık ve gereksiz menüler yerine; doğrudan **Günün Hikmeti, Makaleler, Denemeler, Şiirler, Sözler, İrfan Risaleleri, Sohbetler ve Etkinlikler** başlıklarına ayrılmış özel yönetim ekranları sunulması.

- **Dış Bağımlılıkların Kaldırılması:** Başka sitelerde barındırılan kapak görselleri, portre fotoğrafları ve PDF eserlerin, ses dosyalarıyla birlikte sitenin kendi medya kütüphanesinden güvenle sunulması.

- **Anında Yayın:** Kaydedilen ve yayınlanan bir içeriğin ek bir işlem gerektirmeden sitede anında güncel hâliyle yer alması.

**2. Kullanıcı Profilleri ve Yetki Seviyeleri**

| **Kullanıcı Rolü** | **Tanım ve Sorumluluk Alanı** |
|----|----|
| **Ziyaretçi / Okuyucu** | Üyelik veya giriş yapmaksızın tüm yayınlanmış içerikleri okuyan, sesli dinleyen, izleyen, paylaşan ve siteyi telefonuna uygulama olarak ekleyebilen son kullanıcıdır. |
| **Editör** | Tüm içerikleri (günlük âyet/hadis/söz, makale, deneme, şiir, hikmetli söz, kitap/risale külliyatı, sohbet serileri, etkinlikler, biyografi vb.) ekleyebilir, düzenleyebilir, görsel/PDF/ses dosyalarını yükleyebilir, taslak olarak kaydedebilir, ileri tarihe zamanlayabilir, doğrudan yayına alabilir veya yayından kaldırabilir. |
| **Sistem Yöneticisi (Admin)** | Tüm editör yetkilerine ek olarak; site genel ayarlarını, menüleri, kurumsal logoları, iletişim kanallarını, kullanıcı hesaplarını/yetkilerini ve yedekleme işlemlerini yönetir. |

**Erişim ve Güvenlik Gereksinimleri:**

- Yönetim paneline yalnızca yetkili kullanıcılar güvenli kullanıcı adı/e-posta ve parola ile giriş yapabilmelidir.

- **Hatalı Giriş Koruması (Brute-Force Önlemi / Bekleme Süresi):** Deneme-yanılma yoluyla şifre kırma saldırılarına karşı, ardışık hatalı parola girişlerinde kademeli bekleme süresi (cool-down) uygulanmalıdır. Belirlenen sayıda hatalı giriş denemesinden sonra, tanımlanan bekleme süresi dolana kadar yeni giriş denemesine izin verilmemelidir.

- Parola sıfırlama ve hareketsizlik durumunda otomatik oturum kapatma koruması bulunmalıdır.

- **İşlem Geçmişi (Denetim Kaydı):** Hangi kullanıcının, hangi tarihte, hangi içeriği eklediği, düzenlediği veya yayından kaldırdığı yönetim panelinde izlenebilmelidir.

**3. Yönetim Paneli (Admin) Genel Kullanım Gereksinimleri**

- **Tamamen Türkçe ve Yalın Arayüz:** Yönetim panelindeki tüm menüler, butonlar, uyarılar ve yardım metinleri anlaşılır bir Türkçe ile sunulmalıdır.

- **Özet Kontrol Ekranı (Dashboard):** Kullanıcı panele giriş yaptığında tek bakışta;

  - O gün yayında olan **Günün Âyeti, Günün Hadîs-i Şerîfi ve Günün Sözünü**,

  - Toplam içerik sayılarını (risale, makale, deneme, şiir, söz, sohbet serisi),

  - Yaklaşan etkinlikleri,

  - **Onay bekleyen Zoom katılım talepleri** sayısını ve yaklaşan Zoom dersinin **WhatsApp bağlantı gönderim durumunu** hızlı uyarı kartı olarak,

  - Taslak hâlindeki içerikleri ve hızlı içerik ekleme kısayollarını görebilmelidir.

- **Mobil Uyumlu Yönetim:** Yönetim paneli yalnızca bilgisayardan değil, cep telefonu ve tabletten de (örneğin günün sözünü değiştirmek veya acil bir etkinlik duyurusu girmek için) rahatça kullanılabilmelidir.

- **Yayın Durumları ve Zamanlama:** Her içerik için **Taslak**, **İleri Tarihte Yayınlanacak (Zamanlanmış)**, **Yayında** ve **Arşiv / Pasif** durumları desteklenmelidir.

- **Canlı Önizleme:** Bir yazı, şiir veya risale yayına alınmadan önce, ziyaretçinin gözünden (hem açık hem koyu temada, mobil ve masaüstü görünümde) önizlenebilmelidir.

- **Sürüm Geçmişi ve Geri Alma:** İçeriklerde yapılan değişikliklerin önceki sürümleri saklanmalı; hatalı bir düzenleme yapıldığında önceki sürüme tek tıkla dönülebilmelidir.

- **Çöp Kutusu Koruması:** Silinen hiçbir içerik anında kalıcı olarak yok olmamalı; belirli bir süre "Çöp Kutusu"nda tutularak gerektiğinde geri yüklenebilmelidir.

**4. Siteye Özel İçerik Yönetimi Modülleri**

**4.1. Ana Sayfa Vitrini ve "Günlük Hikmet" Yönetimi**

Ana sayfa ziyaretçiyi karşılayan en önemli alandır ve günlük değişen özel bölümler içerir:

- **Günün Âyeti:** Âyet meali metni ve kaynak bilgisi (Sûre adı ve âyet numarası) ayrı alanlar olarak girilebilmelidir.

- **Günün Hadîs-i Şerîfi:** İsteğe bağlı giriş/râvi cümlesi, hadis metni ve hadis kaynak bilgisi ayrı alanlar olarak yönetilebilmelidir.

- **Günün Sözü:** O güne özel bir Aykut Tosun sözü seçilebilmeli veya yazılabilmelidir. Özel bir söz atanmadığı günlerde sistem, mevcut "Sözler" havuzundan otomatik olarak her gün farklı bir sözü göstermeye devam etmelidir.

- **Günlük İçerik Takvimi:** Editör dilerse haftalık veya aylık **Günün Âyeti / Hadisi / Sözü** planlamasını önceden takvime girebilmeli; günü geldiğinde içerik kendiliğinden değişmelidir.

- **Ana Sayfa Vitrin Alanları:** Karşılama alanındaki özdeyiş (motto), yönlendirme butonları, "Okuma Köşesi"nde öne çıkarılan makale/deneme/şiir seçimi ve kardeş site (Tefekkür Denizi İrfân Okulu) tanıtım kutusu panelden düzenlenebilmelidir.

**4.2. Makaleler ve Denemeler Yönetimi**

Sitedeki düz yazı içerikleri **Makaleler** ve **Denemeler** olarak iki ayrı bölümde yönetilmelidir:

- **Temel Alanlar:** Başlık, kalıcı sayfa adresi (başlıktan otomatik oluşan, istenirse düzenlenebilen kısa adres), yayın/imza tarihi, isteğe bağlı alt başlık, özet metin (boş bırakılırsa sistem metnin başından otomatik oluşturur), isteğe bağlı ses dosyası, isteğe bağlı indirilebilir PDF dosyası ve yayın durumu.

- **İlmî ve Tasavvufî Metinlere Özel Yazım Editörü:**

  - Bölüm başlıkları ve alt bölüm başlıkları ekleme,

  - Kalın ve italik metin vurguları, ilk paragrafta estetik büyük başlangıç harfi (dropcap) uyumu,

  - **Arapça Âyet ve Hadis Blokları:** Sağdan sola doğru yazılan, özel Arapça yazı tipiyle ve ortalı biçimde sergilenen âyet/hadis metin alanı ekleyebilme,

  - Kaynakça ve dipnot referanslarını (\[1\], \[2\] vb.) düzenli biçimde gösterebilme,

  - Yazı sonu standart yazar imzası ve tarih alanını kolayca ekleyebilme.

- **Sesli Dinleme Desteği:** Makale veya denemeye isteğe bağlı bir ses dosyası yüklendiğinde, içeriğin okuma sayfasında (ve listedeki kartında) otomatik olarak **"Sesli Dinle"** simgesi yer almalı ve ziyaretçi metni sesli olarak dinleyebilmelidir.

- **PDF Eşleştirmesi ve İçe Aktarma Kolaylığı:** Bir makalenin PDF dosyası yüklendiğinde sayfa sonunda otomatik olarak **"PDF olarak indir"** butonu görünmelidir. Ayrıca yalnızca PDF olarak hazırlanmış bir yazıyı yüklerken, metnin PDF'ten taslak olarak editöre aktarılması ve editörün son kontrolü yaparak yayınlaması desteklenmelidir.

- **Otomatik Hesaplamalar ve Sıralama:** Yazının kelime sayısına göre "tahmini okuma süresi (dk)" otomatik hesaplanmalı; yazılar tarihe veya editörün belirlediği sıraya göre dizilebilmelidir.

**4.3. Şiirler Yönetimi**

Şiirler, makale ve denemelerden farklı bir görsel ve yapısal düzene sahiptir:

- **Şiire Özel Editör:** Mısra sonlarını ve kıta/beyit boşluklarını kesinlikle bozmayan, şiiri sitedeki ortalı ve özel tipografili görünümüyle düzenlemeye imkân veren özel bir yazım alanı bulunmalıdır.

- **Bölümler ve Sekme Yapısı:** Şiirler bölümü ziyaretçi sitesinde iki ana sekmeye ayrılır: **Şiirler** (`/siirler`) ve **Nutuklar ve Hikmetler Divânı** (`/siirler/divan`). İkinci sekme kendi içinde **Nutuklar** (`/siirler/nutuklar`) ve **Hikmetler** (`/siirler/hikmetler`) alt başlıklarını listeler. Masaüstü üst menüsünde ayrı "Şiirler" öğesi yer almaz; erişim **Yazılar** (`/yazilar`) sayfası ve mobil yan menü (`Şiirler` grubu altında `Şiirler` ve `Nutuklar ve Hikmetler Divânı`) üzerinden sağlanır.

- **Alanlar:** Bölüm (`Şiirler`, `Nutuklar`, `Hikmetler`), şiir başlığı, kalıcı sayfa adresi, yazılış/yayın tarihi, şiir metni (kıtalar ve mısralar), yazar imzası, sıralama, isteğe bağlı ses dosyası ve PDF bağlantısı.

- **Sesli Dinleme Desteği:** Şiir için bir seslendirme kaydı yüklendiğinde şiir sayfasında **"Sesli Dinle"** simgesi otomatik olarak görünmeli ve ziyaretçi şiiri dinleyebilmelidir.

**4.4. Hikmetli Sözler (Vecizeler) Yönetimi**

- Aykut Tosun'a ait kısa hikmetli sözlerin tek tek kartlar halinde eklenip düzenlenebildiği hızlı bir yönetim ekranı sunulmalıdır.

- İsteğe bağlı olarak bir söze ses kaydı eklenebilmeli; eklendiğinde ilgili söz kartında **"Sesli Dinle"** simgesi görünmelidir.

- **Mükerrer Kayıt Uyarısı:** Daha önce eklenmiş bir söz (veya çok benzeri) tekrar girildiğinde sistem editörü uyarmalıdır.

- Sözler içinde arama yapılabilmeli, sıralama değiştirilebilmeli, toplu söz içe aktarılabilmeli ve herhangi bir söz tek tıkla **"Günün Sözü Olarak Ata"** seçeneğiyle ana sayfaya taşınabilmelidir.

**4.5. Kitaplar ve İrfan Risaleleri (Dijital Külliyat) Yönetimi**

Kitaplar bölümü yalnızca bir tanıtım vitrini değil, aynı zamanda gelişmiş bir **dijital kitap okuma** modülüdür:

- **Külliyat / Seri Yönetimi:** Eserler farklı seriler altında gruplanabilmelidir (örneğin mevcut **İrfan Risaleleri** serisi ve şu an "Yakında…" olarak gösterilen **İlmî ve Tasavvufî Eserler** serisi veya ileride eklenecek yeni seriler). Henüz eseri yayınlanmamış seriler "Yakında" etiketiyle gösterilebilmelidir.

- **Eser Kimlik Bilgileri:** Külliyat/seri adı, seri sıra numarası (ör. İrfan Risaleleri – 1), eser adı, alt başlık, kalıcı sayfa adresi, yüksek çözünürlüklü kitap kapağı görseli, indirilebilir tam metin PDF dosyası ve isteğe bağlı sesli kitap/risale ses dosyası.

- **Sesli Dinleme Desteği:** Bir risaleye (veya bölümlerine) ses dosyası yüklendiğinde okuma ekranında **"Sesli Dinle"** simgesi otomatik olarak gösterilmelidir.

- **Bölümlü Dijital Kitap İçeriği:** Risale ve kitap metinleri şu yapı taşlarıyla kolayca oluşturulup düzenlenebilmelidir:

  - **Bölüm Başlıkları:** Girilen her ana bölüm başlığından, risale okuma sayfasının başında otomatik ve tıklanabilir bir **"İçindekiler"** listesi üretilmelidir.

  - **Metin Paragrafları ve Maddeli Listeler,**

  - **Kaynaklı Alıntı Kutuları:** Âyet, hadis veya kelâm-ı kibâr alıntıları ile hemen altında kaynak/râvi bilgisinin özel çerçevede gösterilmesi,

  - **Manzum / Beyit Blokları:** Risale içinde geçen şiir veya Mesnevî beyitlerinin ortalı dize düzeniyle gösterilmesi,

  - **Kapanış / İmza Satırı.**

- **PDF'ten Taslak Oluşturma Desteği:** Yeni bir risale PDF olarak yüklendiğinde, editörün yüzlerce paragrafı tek tek kopyalamak zorunda kalmaması için metnin bölümler hâlinde taslak olarak içeri alınabilmesi ve editörün ince ayar yapabilmesi sağlanmalıdır.

**4.6. Sohbet Serileri ve Podcast Yönetimi**

- **Mesnevî-i Şerîf Sohbetleri, İrfan Sohbetleri, Nutukların İrfân Dili, Kelâm-ı Kadîm Dersi** gibi mevcut seriler düzenlenebilmeli ve sınırsız sayıda yeni sohbet/ders serisi eklenebilmelidir.

- **Seri Alanları:** Seri başlığı, kalıcı sayfa adresi, kartlarda görünecek kısa tanıtım cümlesi, detaylı açıklama paragrafları, sıralama ve yayın durumu.

- **Platform Bağlantıları:**

  - YouTube Oynatma Listesi kimliği/adresi (girildiğinde sohbet sayfasında gömülü video oynatıcı otomatik aktif olur; girilmediğinde YouTube kanalına yönlendiren şık bilgilendirme kartı gösterilir),

  - YouTube Kanalı, Spotify ve Apple Podcasts bağlantıları.

- **Otomatik Podcast Sayfası:** Podcast platform bağlantıları (Spotify / Apple Podcasts) tanımlanmış olan tüm sohbet serileri, ayrıca ikinci kez veri girmeye gerek kalmadan **Podcastler** sayfasında otomatik olarak listelenmelidir.

**4.7. Etkinlikler, Sohbet Takvimi ve Zoom Katılım / Kayıt Yönetimi**

**4.7.1. Etkinlik Tanımlama ve Mecra Kuralları**

- **Temel Etkinlik Bilgileri:** Etkinlik adı, ilişkili olduğu sohbet serisi (ör. *Kelâm-ı Kadîm Dersi, İrfan Sohbetleri*), etkinlik tarihi, başlangıç ve bitiş saati, gerçekleşeceği mecra (*YouTube, Zoom, Yüz Yüze Salon vb.*) ve etkinlik durumu (*Planlandı, Başvuruya Açık, Kontenjan Doldu, İptal Edildi, Tamamlandı*) tanımlanabilmelidir.

- **Mecraya Göre Görünüm ve Gizlilik:**

  - **Herkese Açık Yayınlar (ör. YouTube):** Kayıt talebi gerektirmez; ziyaretçiye doğrudan izleme bağlantısı gösterilir.

  - **Zoom Etkinlikleri (Kayıtlı Katılım):** Zoom toplantı bağlantısı ve toplantı şifresi web sitesinde **kesinlikle herkese açık olarak gösterilmemelidir**. Bunun yerine ilgili etkinlik kartında **"Katılım Talebi Oluştur"** butonu yer almalıdır.

- **Zoom Etkinlik Ayarları:** Editör bir Zoom etkinliği oluştururken; gizli tutulacak Zoom katılım bağlantısını, varsa toplantı kimliği/şifresini, isteğe bağlı **katılımcı kontenjan sınırını**, **son başvuru tarih/saatini** ve katılımcılara mesajda iletilecek özel katılım notunu (ör. derse giriş saati veya sohbet adabı hatırlatması) girebilmelidir.

- **Tekrarlayan Etkinlik ve Arşiv Kuralı:** Düzenli haftalık sohbetler için mevcut etkinlik kopyalanarak yeni haftalar hızla oluşturulabilmelidir. Tarihi ve saati geçen etkinlikler sitedeki "Yaklaşan Etkinlikler" listesinden otomatik olarak kalkmalı, ancak katılımcı kayıtlarıyla birlikte yönetim panelinde geçmiş etkinlik arşivi olarak saklanmalıdır. Planlanmış güncel bir etkinlik olmadığında gösterilecek bilgilendirme metni panelden düzenlenebilmelidir.

**4.7.2. Ziyaretçi Zoom Katılım Talebi (Başvuru) Süreci**

- **Katılım Talep Formu:** Ziyaretçi bir Zoom etkinliği için başvuruda bulunurken sade ve mobil uyumlu bir form doldurmalıdır:

  - **Ad ve Soyad** *(zorunlu)*,

  - **WhatsApp Kullanılan Cep Telefonu Numarası** *(ülke kodu seçimiyle birlikte zorunlu; numara biçimi sistem tarafından doğrulanmalıdır)*,

  - **E-posta Adresi ve Şehir/Ülke** *(isteğe bağlı)*,

  - **Katılım Notu / Kısaca Tanışma Mesajı** *(isteğe bağlı; editör etkinliğe göre bu alanı zorunlu veya isteğe bağlı yapabilmelidir)*,

  - **Açık İletişim ve Kişisel Veri Onayı** *(zorunlu; ziyaretçinin Zoom bağlantısının ve etkinlik bilgilendirmelerinin WhatsApp Business hesabı üzerinden kendisine mesaj olarak gönderilmesini kabul ettiği onay kutusu)*.

- **Mükerrer Başvuru ve Kötüye Kullanım Önlemi:**

  - Aynı telefon numarasıyla aynı etkinliğe ikinci kez başvuru yapılmak istendiğinde sistem yeni kayıt açmamalı ve ziyaretçiye *"Bu etkinlik için katılım talebiniz zaten alınmıştır"* bilgisini göstermelidir.

  - Sahte ve otomatik (bot) başvuruları engelleyen güvenlik doğrulaması bulunmalıdır.

- **Düzenli Dersler İçin Devamlılık Tercihi:** Haftalık devam eden ders serilerinde, ziyaretçiye form üzerinde isteğe bağlı olarak *"Bu ders serisinin sonraki haftalardaki oturumlarına da katılmak istiyorum"* tercihi sunulabilmelidir.

- **Başvuru Alındı Bilgilendirmesi:** Form gönderildiğinde ziyaretçiye ekranda talebinin başarıyla alındığını ve onaylandığında Zoom bağlantısının etkinlik öncesinde WhatsApp üzerinden iletileceğini belirten açık bir onay mesajı gösterilmelidir. Kontenjan dolmuş veya son başvuru saati geçmişse form kapanmalı ve uygun bilgilendirme gösterilmelidir.

**4.7.3. Yönetim Panelinde Katılım Talepleri ve Katılımcı Listesi Yönetimi**

- **Başvuru Durum Yönetimi:** Gelen her talep yönetim panelinde ilgili etkinliğin altında listelenmeli ve şu durumlarla yönetilebilmelidir: **Onay Bekliyor**, **Onaylandı**, **Reddedildi**, **Yedek Liste** (kontenjan dolduğunda) ve **İptal Edildi**.

- **Tekli, Toplu ve Otomatik Onay:**

  - Editör başvuruları tek tek inceleyip onaylayabileceği veya reddedebileceği gibi, listeden çoklu seçim yaparak **"Seçilenleri Onayla"** işlemini de uygulayabilmelidir.

  - İstenirse belirli etkinlikler için etkinlik ayarlarından **"Gelen Başvuruları Otomatik Onayla"** seçeneği aktif edilebilmelidir.

- **Katılımcı Hafızası (Müdavim Tanıma) ve Engelleme:**

  - Sistem, daha önceki Zoom etkinliklerine başvurmuş ve onaylanmış telefon numaralarını tanımalı; yeni bir başvuruda editöre kişinin geçmiş katılım bilgisini (ör. *"Daha önce 6 sohbete onaylandı"*) göstererek onay sürecini hızlandırmalıdır.

  - Kurallara uymayan veya istenmeyen numaralar **Engellenenler Listesi**ne alınabilmeli; bu numaralardan gelen yeni talepler otomatik olarak engellenebilmelidir.

- **Önceki Haftadan Katılımcı Aktarma ve Elle Kayıt Ekleme:**

  - Haftalık düzenli Zoom derslerinde editör, bir önceki haftanın onaylı katılımcı listesini (veya devamlı katılım talep edenleri) tek tıkla yeni haftanın etkinliğine aktarabilmelidir.

  - Site dışından (telefonla veya yüz yüze) ulaşan kişiler de editör tarafından katılımcı listesine elle eklenebilmelidir.

- **Arama, Filtreleme ve Dışa Aktarma:** Katılımcı listesinde isim veya telefon numarasıyla arama yapılabilmeli; durumuna göre filtreleme uygulanabilmeli ve liste dışa aktarılabilmelidir (Excel/CSV).

**4.7.4. WhatsApp Business Üzerinden Bireysel Zoom Bağlantısı Gönderimi**

- **Gizlilik Esaslı Birebir İletim:** Zoom katılım bağlantısı herhangi bir toplu grup oluşturmadan ve katılımcıların telefon numaraları birbirine görünmeden, kurumsal **WhatsApp Business** hesabı üzerinden onaylı listedeki her bir katılımcıya **tek tek özel mesaj olarak** iletilmelidir.

- **Kişiselleştirilmiş Mesaj Şablonları:**

  - Yönetim panelinde WhatsApp Business kurallarıyla uyumlu mesaj şablonları tanımlanabilmelidir.

  - Gönderilecek mesajda katılımcının **Adı Soyadı**, **Etkinlik Adı**, **Tarih ve Saat**, **Zoom Katılım Bağlantısı**, varsa **Toplantı Şifresi** ve **Katılım Notu** her alıcı için otomatik olarak metne yerleştirilmelidir.

  - Ayrı durumlar için farklı mesaj şablonları kullanılabilmelidir:

    1.  *Başvuru Onay Mesajı* (isteğe bağlı olarak talep onaylandığında bilgilendirme),

    2.  *Zoom Bağlantısı Gönderim Mesajı* (etkinlik bağlantısının iletilmesi),

    3.  *Hatırlatma / Saat Değişikliği / İptal Mesajı* (etkinlik saatinde değişiklik veya iptal olması hâlinde tüm onaylı katılımcılara bireysel bilgilendirme).

- **Esnek Gönderim Seçenekleri:**

  - **Tüm Onaylılara veya Seçilenlere Gönder:** Editör, onaylı katılımcıların tamamına ya da listeden seçtiği kişilere tek komutla bireysel WhatsApp mesaj gönderimini başlatabilmelidir.

  - **İleri Saatli (Zamanlanmış) Otomatik Gönderim:** Editör, Zoom bağlantısının etkinlik başlamadan belirli bir süre önce (örneğin dersten 1 saat veya 30 dakika önce) onaylı listedeki herkese otomatik olarak gönderilmesini planlayabilmelidir.

  - **Sonradan Onaylananlara Tekil Gönderim (Mükerrerlik Koruması):** Bağlantılar gönderildikten sonra son dakikada yeni bir başvuru onaylanırsa veya listeye elle yeni biri eklenirse, yalnızca **henüz bağlantı gönderilmemiş** bu yeni katılımcılara mesaj iletilebilmeli; daha önce mesaj almış kişilere ikinci kez aynı mesaj gitmemelidir (editör isterse belirli bir kişiye "Bağlantıyı Yeniden Gönder" diyebilmelidir).

**4.7.5. Mesaj İletim Takibi ve Etkinlik Sonu Özeti**

- **Katılımcı Bazlı İletim Durumu:** Yönetim panelindeki katılımcı listesinde, her bir katılımcının karşısında WhatsApp mesajının güncel durumu açıkça izlenebilmelidir:

  - *Henüz Gönderilmedi*,

  - *Gönderim Sırasında*,

  - *Gönderildi / İletildi / Okundu*,

  - *İletilemedi / Hata* (hatalı numara, WhatsApp kullanılmayan hat vb. neden bilgisiyle birlikte).

- **Hatalı Gönderimleri Telafi Etme:** Mesajı iletilemeyen katılımcılar tek tıkla filtrelenebilmeli; editör gerekiyorsa telefon numarasını düzelterek yalnızca mesaj ulaşmayan kişilere **"Yeniden Gönder"** işlemi yapabilmelidir.

- **Etkinlik Özet Raporu:** Her Zoom etkinliği için toplam başvuru sayısı, onaylanan katılımcı sayısı, başarıyla WhatsApp mesajı iletilen kişi sayısı ve iletilemeyen kayıt sayısı özet olarak görüntülenebilmelidir.

**4.8. Biyografi, İletişim ve Kurumsal Sayfalar Yönetimi**

- **Aykut Tosun Biyografi Sayfası:** Portre fotoğrafı, unvan satırı (Eğitimci · Neyzen · Müzisyen · Araştırmacı · Mutasavvıf), uzmanlık etiketleri (Ney, Müzik Terapi, Tasavvuf, Mesnevî, Eğitim), öne çıkan giriş paragrafı, biyografi metin paragrafları, biyografi içi özel âyet/alıntı kutusu (metin, kaynak ve kapanış değerlendirmesi) ve isteğe bağlı ses dosyası (Sesli Dinle) ayrı alanlar hâlinde düzenlenebilmelidir.

- **Tefekkürîlik ve Dinamik Alt Sekmeleri:** `/tefekkurilik` sabit adresinde yayınlanan korumalı sistem sayfası (kök sekme) ile `/tefekkurilik/{slug}` adresinde yayınlanan dinamik alt sekmeler (varsayılan olarak **Tefekkürîliğin Sembolü** ve **Tefekkür Denizi İrfân Okulu**, panelden yenileri eklenip sıralanabilir ve taslağa alınabilir) bağlantı tabanlı sekme çubuğuyla sunulmalı; başlık, kısa ad, isteğe bağlı giriş metni, zengin metin/içerik blokları, isteğe bağlı ses dosyası (Sesli Dinle) ve SEO üstverisi yönetim panelinden düzenlenebilmeli; "Aykut Tosun" bağlantısının yer aldığı menülerde (masaüstü üst menü ve mobil yan menü) hemen sonrasında tek **"Tefekkürîlik"** etiketiyle taşma olmadan yer almalıdır.

- **İletişim Sayfası:** Mevcut iki sütunlu kurumsal yapı korunarak; hem **Tefekkür Denizi İrfan Okulu** (Telefon, WhatsApp, E-posta, Instagram, Facebook, TikTok vb.) hem de **Aykut Tosun** (YouTube, Instagram, Facebook, E-posta vb.) iletişim kanalları kolayca güncellenebilmeli, yeni sosyal medya hesapları eklenip sıralanabilmelidir.

- **Uygulama Kurulum Rehberi Sayfası:** iPhone/iPad, Android ve Bilgisayar kurulum adımlarını anlatan rehber metinler gerektiğinde panelden güncellenebilmelidir.

- **Ek Sabit Sayfalar:** İleride ihtiyaç duyulabilecek yeni kurumsal veya metin tabanlı sayfalar (isteğe bağlı ses dosyası desteğiyle birlikte) yönetim panelinden oluşturulabilmelidir.

**5. Medya Kütüphanesi ve Kurumsal Marka Varlıkları Yönetimi**

- **Merkezi Medya Kütüphanesi:** Tüm fotoğraflar, kitap/risale kapakları, **ses dosyaları** ve **PDF belgeleri** sürükle-bırak kolaylığıyla sisteme yüklenebilmeli, isimlendirilebilmeli, türlerine göre filtrelenebilmeli ve içeriklerde tekrar kullanılabilmelidir.

- **Görsel Optimizasyonu:** Yüklenen yüksek boyutlu fotoğraflar, sitenin hızlı açılması için görüntü kalitesi bozulmadan sistem tarafından otomatik olarak web'e uygun boyuta getirilmelidir.

- **Kurumsal Logo ve Simge Yönetimi:** Aykut Tosun kurumsal kimlik setinde yer alan logo varyasyonları (altın-krem, lacivert, beyaz; yatay, kare ve "Devran" sembol ikonu), **Tefekkür Denizi İrfân Okulu** logoları, uygulama simgeleri ve varsayılan paylaşım görseli sistemde tanımlı olmalı ve gerektiğinde yönetim panelinden değiştirilebilmelidir.

**6. Menü Yönetimi ve Site Genel Ayarları**

- **Menü Yönetimi:** Masaüstü üst menüsü, mobil açılır yan menü (grup başlıkları ve alt bağlantılarıyla), mobil alt hızlı erişim çubuğu ve sayfa altı (footer) bağlantıları yönetim panelinden sıralanabilmeli, yeni sayfa veya dış bağlantılar eklenebilmelidir.

- **Alt Bilgi ve Genel Metinler:** Sayfa altındaki özdeyiş ve telif hakkı (5846 sayılı FSEK) metni genel ayarlardan güncellenebilmelidir.

- **WhatsApp Business ve Bildirim Ayarları:** Kurumsal **WhatsApp Business** hesap bağlantısı ayarları ve varsayılan WhatsApp bildirim mesaj şablonları genel ayarlar ekranından yönetilebilmelidir.

**7. Ziyaretçi (Okuyucu) Deneyimi Gereksinimleri**

Veritabanı tabanlı yeni yapıya geçildiğinde, ziyaretçilerin mevcut sitede alışkın olduğu tüm özellikler kesintisiz korunmalı ve güçlendirilmelidir:

- **Görsel Kimlik ve Tema Seçimi:** Lacivert, altın ve krem tonlarındaki huzurlu tasarım dili korunmalı; ziyaretçi tek dokunuşla **Açık Tema / Koyu Tema** geçişi yapabilmeli ve cihaz tercihi hatırlanmalıdır.

- **Okuma Konforu ve "Sesli Dinle" Deneyimi:**

  - Makale, deneme, şiir ve risale okuma sayfalarında yazı boyutunu büyütme/küçültme, sayfa üstünde okuma ilerleme çubuğu, tahmini okuma süresi ve önceki/sonraki eser geçişleri yer almalıdır.

  - **Sesli Dinle Özelliği:** Herhangi bir metin içeriğine (makale, deneme, şiir, risale, söz veya metin sayfası) yönetim panelinden ses dosyası yüklenmişse, içerikte otomatik olarak **"Sesli Dinle"** simgesi gösterilmelidir; ses dosyası yüklenmemiş içeriklerde bu simge hiç görünmemelidir. Ziyaretçi simgeye dokunduğunda sayfadan ayrılmadan ses kaydını oynatabilmeli, duraklatabilmeli ve ileri/geri sarabilmelidir.

- **Gelişmiş Türkçe Arama ve Keşif:**

  - Sözler sayfasındaki anlık arama ve **"Rastgele Söz"** özelliği korunmalıdır.

  - Ek olarak ziyaretçiler site genelinde (makaleler, denemeler, şiirler, risaleler ve sözler içinde) arama yapabilmeli; arama motoru Türkçe büyük/küçük harf ile şapkalı harf farklarını (irfan / irfân, ihlas / ihlâs, kelam / kelâm) göz ardı ederek doğru sonuçları getirmelidir.

- **Kolay Paylaşım ve İmzalı Kopyalama:** Ziyaretçiler her sözü, yazıyı ve risaleyi WhatsApp, Telegram, X (Twitter), Facebook, E-posta veya cihazın kendi paylaşım menüsüyle paylaşabilmeli; sözleri kopyaladığında metin **"… — Aykut Tosun"** imzasıyla panoya alınmalıdır.

- **Mağazasız Mobil Uygulama Deneyimi ve Çevrimdışı Okuma:** Ziyaretçilerin siteyi iPhone, Android ve bilgisayarlarına uygulama olarak ekleyebilme özelliği, kurulum davet bildirimi, QR kod ile telefondan açma kolaylığı ve daha önce ziyaret edilen yazı/sözlerin internet bağlantısı yokken de okunabilmesi korunmalıdır.

**8. Başlangıç Veri Aktarımı, Performans ve İş Sürekliliği**

- **Mevcut Külliyatın Eksiksiz Aktarımı:** Sistem devreye alınırken hâlihazırda sitede bulunan tüm içerikler (biyografi, günlük hikmet içerikleri, 4 sohbet serisi, 4 İrfan Risalesi tam metni ve kapak/PDF'leri, tüm makaleler, denemeler, şiirler, hikmetli sözler, yaklaşan etkinlikler, iletişim bilgileri ve kurumsal logolar) hiçbir veri ve biçim kaybı olmadan yeni veritabanına ve medya kütüphanesine aktarılmış olmalıdır.

- **Yüksek Açılış Hızı:** Veritabanı kullanımına geçilmesi sayfa açılışlarını yavaşlatmamalı; ziyaretçiler sayfalar arasında yine anlık ve akıcı biçimde geçiş yapabilmelidir.

- **Düzenli Yedekleme ve Veri Taşınabilirliği:** Veritabanındaki tüm metinler ve yüklenen medya/ses/PDF dosyaları günlük olarak otomatik yedeklenmeli; sistem yöneticisi dilediği zaman tüm içerik arşivini yedek dosyası olarak indirebilmelidir.

- **Sade İstatistik Takibi:** Yönetim panelinde hangi yazıların, şiirlerin ve risalelerin daha çok okunduğunu ve sesli dinlendiğini gösteren, ziyaretçilerin kişisel gizliliğini ihlal etmeyen (çerez uyarısı karmaşası yaratmayan) sade bir istatistik özeti sunulmalıdır.
