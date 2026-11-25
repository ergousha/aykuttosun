# language: tr
@ziyaretci @etkinlik
Özellik: Kapanan katılım talebi formu
  Kontenjan dolunca veya son başvuru saati geçince form kapanır ve ziyaretçi nedenini görür (İG §4.7.2).

  @TG-APP-16
  Senaryo: Kontenjan dolunca form kapanır
    Diyelim ki kontenjanı 2 kişi olan ve 2 onaylı katılımcısı bulunan bir Zoom etkinliği var
    Eğer ki ziyaretçi etkinlik kartını açarsa
    O zaman başvuru formu yerine "Kontenjan dolmuştur" bilgisini görür

  @TG-APP-16
  Senaryo: Son başvuru saati geçince form kapanır
    Diyelim ki son başvuru saati geçmiş bir Zoom etkinliği var
    Eğer ki ziyaretçi etkinlik kartını açarsa
    O zaman başvuru formu yerine "Son başvuru tarihi geçmiştir" bilgisini görür

  Senaryo: Etkinlik yokken bilgilendirme metni görünür
    Eğer ki ziyaretçi etkinlikler sayfasını açarsa
    O zaman "Şu an planlanmış etkinlik yok." mesajını görür
