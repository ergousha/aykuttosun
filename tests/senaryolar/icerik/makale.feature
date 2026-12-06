# language: tr
@makale
Özellik: Makale yayınlama ve okuma
  Editör makaleleri panelden yazar, yayınlar ve sıralar; ziyaretçi yayımlanan makaleleri okur, dinler ve indirir.

  @TG-APP-02 @ziyaretci
  Senaryo: İleri tarihe zamanlanan makale saati gelince yayına girer
    Diyelim ki editör bir makaleyi yarın 09:00 için zamanlamış
    Ve ziyaretçi bugün makaleler listesinde bu makaleyi görmüyor
    Eğer ki saat yarın 09:00 olursa
    O zaman ziyaretçi makaleyi listede ve kendi sayfasında görür

  @TG-APP-21 @ziyaretci
  Senaryo: Ses dosyası olmayan makalede Sesli Dinle simgesi yoktur
    Diyelim ki ses dosyası yüklenmemiş yayında bir makale var
    Eğer ki ziyaretçi makaleyi açarsa
    O zaman "Sesli Dinle" simgesi görünmez

  @TG-APP-21 @ziyaretci
  Senaryo: Ses dosyası olan makale listede ve sayfasında dinlenebilir
    Diyelim ki ses dosyası yüklenmiş yayında bir makale var
    Eğer ki ziyaretçi makaleyi açarsa
    O zaman sayfada "Sesli Dinle" oynatıcısını görür
    Ve makaleler listesinde bu makalenin kartında "Sesli Dinle" simgesi vardır

  @TG-APP-07 @ziyaretci
  Senaryo: Arapça âyet bloğu sağdan sola görünür
    Diyelim ki Arapça bir âyet bloğu içeren yayında bir makale var
    Eğer ki ziyaretçi makaleyi açarsa
    O zaman Arapça metin sağdan sola yazılmış olarak görünür

  @TG-APP-12 @ziyaretci
  Senaryo: İçindekiler okuru seçilen bölüme götürür
    Diyelim ki "Giriş", "Tevbenin Şartları" ve "Sonuç" bölümleri olan yayında bir makale var
    Eğer ki ziyaretçi makaleyi açıp içindekilerden "Sonuç" bölümünü seçerse
    O zaman "Sonuç" bölümünün başlığı ekranda görünür

  @ziyaretci
  Senaryo: PDF yüklenen makalede PDF olarak indirme düğmesi görünür
    Diyelim ki PDF dosyası yüklenmiş yayında bir makale var
    Eğer ki ziyaretçi makaleyi açarsa
    O zaman yazının sonunda "PDF olarak indir" düğmesini görür

  @TG-APP-02 @TG-APP-07 @panel
  Senaryo: Editör panelde makale oluşturup yayınlar
    Diyelim ki makale yazacak bir editör hesabı var
    Eğer ki editör panelde "Sabır Üzerine" başlıklı bir makaleyi tek editörde zengin içerikle yayında olarak kaydederse
    O zaman ziyaretçi makaleyi "/makale/sabir-uzerine" adresinde tüm biçimleriyle okur

  @TG-APP-07 @TG-APP-19 @panel
  Senaryo: Editör zengin metin editöründe medya kütüphanesinden görsel ekler
    Diyelim ki medya kütüphanesinde bir görseli olan bir editör hesabı var
    Eğer ki editör panelde "Görselli Makale" başlıklı makaleye kütüphaneden görsel ekleyip yayınlarsa
    O zaman ziyaretçi "/makale/gorselli-makale" adresinde görseli ve altyazısını görür

  @TG-APP-09 @panel
  Senaryo: Editör PDF'ten makale taslağı oluşturur
    Diyelim ki medya kütüphanesinde bir makale PDF'i olan bir editör hesabı var
    Eğer ki editör makaleler ekranında bu PDF'ten taslak oluşturursa
    O zaman PDF'in başlığıyla taslak durumunda bir makale oluşur
    Ve ziyaretçi bu taslağı sitede göremez

  @panel
  Senaryo: Editör makalelerin sitedeki sırasını elle belirler
    Diyelim ki tarihe göre sıralanan üç makale ve bir editör hesabı var
    Eğer ki editör makaleler ekranında sıralamayı "Elle belirlenen sıra" olarak değiştirirse
    O zaman ziyaretçi makaleleri editörün belirlediği sırayla görür

  @ziyaretci
  Senaryo: Ziyaretçi makale listesini eskiden yeniye sıralar
    Diyelim ki tarihe göre sıralanan üç makale ve bir editör hesabı var
    Eğer ki ziyaretçi makaleler listesinde sıralamayı "Eskiden yeniye" olarak değiştirirse
    O zaman makaleler satır numaraları korunarak eskiden yeniye sıralanır

  @TG-APP-22 @ziyaretci
  Senaryo taslağı: Arama şapkalı harf ve büyük-küçük harf farkını gözetmez
    Diyelim ki başlığında "İrfân" geçen yayında bir makale var
    Eğer ki ziyaretçi "<sorgu>" kelimesini ararsa
    O zaman sonuçlarda bu makaleyi görür

    Örnekler:
      | sorgu |
      | irfan |
      | İRFÂN |
      | irfân |

  @TG-TST-10 @ziyaretci
  Senaryo: Yazılar sayfasındaki kategori kartlarında Oku düğmeleri alta hizalı görünür
    Diyelim ki ses dosyası yüklenmemiş yayında bir makale var
    Eğer ki ziyaretçi yazılar sayfasını açarsa
    O zaman kategori kartlarında "Oku" düğmeleri kartların altına hizalı görünür
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz
