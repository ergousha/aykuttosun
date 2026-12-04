# language: tr
@ziyaretci @etkinlik
Özellik: Zoom etkinliğine katılım talebi
  Ziyaretçi Zoom etkinliğine sitedeki formla katılım talebi oluşturur. Zoom bağlantısı ve şifresi sitede hiçbir yerde
  yer almaz; onaylanan katılımcıya etkinlik öncesinde iletilir. Aynı numarayla ikinci talep, kapalı form ve geçersiz
  numara kayıt açmaz.

  Geçmiş:
    Diyelim ki "Kelâm-ı Kadîm Dersi" adlı başvuruya açık bir Zoom etkinliği var

  @TG-APP-14
  Senaryo: Zoom bağlantısı ziyaretçiye gösterilmez
    Eğer ki ziyaretçi etkinlikler sayfasını açarsa
    O zaman etkinlik kartında "Katılım Talebi Oluştur" butonunu görür
    Ve sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz
    Eğer ki ziyaretçi katılım talebi formunu açarsa
    O zaman sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz

  @TG-APP-15 @TG-SEC-14
  Senaryo: Geçerli başvuru alınır
    Eğer ki ziyaretçi adını ve geçerli bir cep telefonu numarasını girip onay kutusunu işaretleyerek formu gönderirse
    O zaman "Katılım talebiniz alınmıştır" mesajını görür
    Ve panelde bu etkinlik için "Onay Bekliyor" durumunda 1 başvuru listelenir

  @TG-DB-07
  Senaryo: Aynı numarayla ikinci başvuru yeni kayıt açmaz
    Diyelim ki test numarası "A" ile bu etkinliğe başvurulmuş
    Eğer ki aynı numarayla tekrar başvurulursa
    O zaman "Bu etkinlik için katılım talebiniz zaten alınmıştır" mesajı gösterilir
    Ve panelde bu numaraya ait yalnızca 1 başvuru bulunur

  @TG-APP-15
  Senaryo: Onay kutusu işaretlenmeden başvuru alınmaz
    Eğer ki ziyaretçi onay kutusunu işaretlemeden formu gönderirse
    O zaman "açık rıza onay kutusunu işaretlemelisiniz" uyarısını görür

  @TG-APP-15
  Senaryo: Bot doğrulaması geçmeyen başvuru alınmaz
    Eğer ki ziyaretçi bot doğrulamasını geçemeden formu gönderirse
    O zaman "Güvenlik doğrulaması tamamlanamadı" uyarısını görür

  @TG-APP-15
  Senaryo taslağı: Geçersiz telefon numarası reddedilir
    Eğer ki ziyaretçi telefon alanına "<numara>" yazıp formu gönderirse
    O zaman "Lütfen geçerli bir cep telefonu numarası girin" uyarısını görür

    Örnekler:
      | numara      |
      | 12345       |
      | +90 212 abc |
      | 0000000000  |

  @TG-APP-14 @TG-APP-20
  Senaryo: Ziyaretçi ana sayfadan yaklaşan etkinliği görüp katılım formuna ulaşır
    Diyelim ki ziyaretçi ana sayfayı açar
    O zaman ana sayfadaki yaklaşan etkinliklerde "Kelâm-ı Kadîm Dersi" etkinliğini görür
    Ve sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz
    Eğer ki ziyaretçi ana sayfadaki etkinlikten katılım talebi formunu açarsa
    O zaman katılım talebi formu görünür

  @TG-APP-20
  Senaryo: Ziyaretçi site menüsünden etkinlikler sayfasına ulaşır
    Diyelim ki ziyaretçi ana sayfayı açar
    Eğer ki ziyaretçi menüden etkinlikler sayfasına giderse
    O zaman etkinlikler listesinde "Kelâm-ı Kadîm Dersi" etkinliği görünür

  Senaryo: Katılım talebi formunda ciddi erişilebilirlik sorunu yoktur
    Eğer ki ziyaretçi katılım talebi formunu açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz
