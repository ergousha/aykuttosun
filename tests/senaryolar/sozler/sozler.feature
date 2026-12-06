# language: tr
@ziyaretci @sozler
Özellik: Sözler sayfası
  Ziyaretçi sözler arasında anlık arama yapar, rastgele bir söze gider ve sözü "— Aykut Tosun" imzasıyla
  kopyalar. Arama sayfanın içinde çalışır; yazarken sunucuya istek gitmez.

  Geçmiş:
    Diyelim ki sözler havuzunda "İrfân, gönlün Hakk’a açılan penceresidir." sözü de var
    Ve sözler havuzunda "Sabır, Allah’ın nizamı içinde yaşamaktır." sözü de var
    Ve sözler havuzunda "Özlem vuslatın anahtarıdır." sözü de var

  @TG-APP-22
  Senaryo taslağı: Anlık arama şapkalı harf ve büyük-küçük harf farkını gözetmez
    Eğer ki ziyaretçi sözler sayfasında "<sorgu>" kelimesini ararsa
    O zaman yalnızca "İrfân, gönlün Hakk’a açılan penceresidir." sözünü görür
    Ve arama sırasında sunucuya istek gönderilmez

    Örnekler:
      | sorgu |
      | irfan |
      | İRFÂN |
      | irfân |

  @TG-APP-22
  Senaryo: Sonuç yoksa bilgi verilir
    Eğer ki ziyaretçi sözler sayfasında "deniz" kelimesini ararsa
    O zaman "Sonuç bulunamadı." mesajını görür

  @TG-APP-22
  Senaryo: Rastgele söz bir sözü öne çıkarır
    Eğer ki ziyaretçi sözler sayfasında rastgele söz isterse
    O zaman sözlerden biri vurgulanır

  @TG-APP-11
  Senaryo: Söz "— Aykut Tosun" imzasıyla kopyalanır
    Eğer ki ziyaretçi sözler sayfasında "Özlem vuslatın anahtarıdır." sözünü kopyalarsa
    O zaman panoya "“Özlem vuslatın anahtarıdır.” — Aykut Tosun" yazılır

  @TG-APP-25
  Senaryo: Söz beğenisi kalıcı olarak saklanır ve kaldırılabilir
    Eğer ki ziyaretçi sözler sayfasında "Özlem vuslatın anahtarıdır." sözünü beğenirse
    O zaman söz beğenilmiş görünür ve sayfa yenilenince de korunur
    Eğer ki ziyaretçi aynı sözün beğenisini kaldırırsa
    O zaman söz beğenilmemiş görünür ve sayfa yenilenince de korunur

  @TG-APP-22
  Senaryo: Ziyaretçi sözleri yeniden eskiye ve eskiden yeniye anlık sıralar
    Eğer ki ziyaretçi sözler sayfasını açarsa
    O zaman sözler yeniden eskiye sıralı görünür
    Eğer ki ziyaretçi söz sıralamasını "Eskiden yeniye" olarak değiştirirse
    O zaman sözler sunucuya istek gitmeden eskiden yeniye sıralanır
    Ve sayfa yenilenince de sıralama tercihi korunur

  @TG-APP-22
  Senaryo: Sözler sıralaması arama ve Rastgele düğmesiyle uyumlu çalışır; geçersiz kayıt temizlenir
    Diyelim ki tarayıcıda eski veya geçersiz bir söz sıralama tercihi kayıtlı
    Eğer ki ziyaretçi sözler sayfasını açarsa
    O zaman sözler yeniden eskiye sıralı görünür
    Eğer ki ziyaretçi söz sıralamasını "Eskiden yeniye" olarak değiştirirse
    Ve arama kutusuna "sabır" yazıp ardından rastgele söz isterse
    O zaman tüm sözler eskiden yeniye sırada kalır ve bir söz vurgulanır

  Senaryo: Sözler sayfasında ciddi erişilebilirlik sorunu yoktur
    Eğer ki ziyaretçi sözler sayfasını açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz
