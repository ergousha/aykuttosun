# language: tr
@panel @operasyon
Özellik: Yönetim işlemleri: yedek, çöp kutusu ve istatistik
  Yönetici sitenin yedeğini alıp kendi bilgisayarına indirir, yanlışlıkla silinen içeriği çöp kutusundan geri
  getirir ve hangi yazıların daha çok okunduğunu ziyaretçilerin gizliliğine dokunmadan görür.

  @TG-DB-11
  Senaryo: Yönetici yedek alır ve bilgisayarına indirir
    Diyelim ki "Sabır Üzerine" adlı yayında bir yazı var
    Ve yönetici panele giriş yapmış
    Eğer ki yönetici yedekler ekranında yeni bir yedek alırsa
    O zaman yedek listede indirilmemiş olarak görünür
    Ve yedeğin hiç indirilmediği uyarısını görür
    Eğer ki yönetici yedeği indirirse
    O zaman indirilen dosya bir yedek arşividir
    Ve indirme uyarısı kalkar

  @TG-DB-10
  Senaryo: Silinen yazı çöp kutusundan geri yüklenir
    Diyelim ki "Sabır Üzerine" adlı yazı çöp kutusunda
    Ve yönetici panele giriş yapmış
    Eğer ki yönetici çöp kutusunda "Sabır Üzerine" yazısını geri yüklerse
    O zaman çöp kutusu boş görünür
    Ve ziyaretçi "Sabır Üzerine" yazısını sitede okuyabilir

  @TG-APP-25
  Senaryo: Yönetici en çok okunan yazıları görür
    Diyelim ki "Sabır Üzerine" adlı yazı bu hafta 5 kez okunmuş
    Ve "Şükür Hâli" adlı yazı bu hafta 2 kez okunmuş
    Ve yönetici panele giriş yapmış
    Eğer ki yönetici istatistikler ekranını açarsa
    O zaman en çok okunan yazılar "Sabır Üzerine", "Şükür Hâli" sırasıyla görünür

  @TG-APP-25
  Senaryo: Ziyaretçinin okuduğu yazı çerezsiz olarak istatistiğe yansır
    Diyelim ki "Sabır Üzerine" adlı yayında bir yazı var
    Eğer ki ziyaretçi "Sabır Üzerine" yazısını iki kez açarsa
    O zaman ziyaretçinin tarayıcısına çerez yazılmaz
    Eğer ki yönetici panele giriş yaparsa
    Ve yönetici istatistikler ekranını açarsa
    O zaman en çok okunan yazılarda "Sabır Üzerine" 2 okunmayla görünür

  @TG-APP-25
  Senaryo: Yönetici en çok beğenilen sözleri görür
    Diyelim ki "Kalp Allah’ın nazargâhıdır." sözü bu hafta 4 kez beğenilmiş
    Ve "Sabır vuslatın anahtarıdır." sözü bu hafta 1 kez beğenilmiş
    Ve yönetici panele giriş yapmış
    Eğer ki yönetici istatistikler ekranını açarsa
    O zaman en çok beğenilen sözler "Kalp Allah’ın nazargâhıdır.", "Sabır vuslatın anahtarıdır." sırasıyla görünür
