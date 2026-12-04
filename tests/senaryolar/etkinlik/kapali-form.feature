# language: tr
@ziyaretci @etkinlik
Özellik: Kapanan başvuru ve boş etkinlik listesi
  Son başvuru saati geçince Tevhidhâne etkinliğinde başvuru kapanır ve üye nedenini görür. Açık etkinlik yoksa
  ayardaki bilgilendirme metni görünür.

  @TG-APP-16
  Senaryo: Son başvuru saati geçince Tevhidhâne başvurusu kapanır
    Diyelim ki son başvuru saati geçmiş bir Tevhidhâne etkinliği ve doğrulanmış bir üye var
    Eğer ki doğrulanmış üye giriş yapıp Tevhidhâne etkinlik sayfasını açarsa
    O zaman başvuru formu yerine "Son başvuru tarihi geçmiştir" bilgisini görür

  Senaryo: Etkinlik yokken bilgilendirme metni görünür
    Eğer ki ziyaretçi etkinlikler sayfasını açarsa
    O zaman "Şu an planlanmış etkinlik yok." mesajını görür
