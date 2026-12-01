# language: tr
@ziyaretci
Özellik: Okuyucu deneyimi
  Ziyaretçi okuma sayfasında yazı boyutunu ayarlar, okuma ilerleme çubuğunu görür, paylaşım menüsünü
  açar, ses oynatıcıyı duraklatıp sarar ve önceki/sonraki yazılara geçer.

  Senaryo: Yazı boyutu büyütülüp küçültülür ve tercih hatırlanır
    Diyelim ki uzun metinli yayında iki makale var
    Eğer ki ziyaretçi ilk makaleyi açıp yazı boyutunu büyütürse
    O zaman yazı boyutu artar ve sayfayı yenileyince de korunur
    Eğer ki ziyaretçi yazı boyutunu küçültürse
    O zaman yazı boyutu azalır

  Senaryo: Okuma ilerleme çubuğu sayfayı kaydırınca ilerler
    Diyelim ki uzun metinli yayında iki makale var
    Eğer ki ziyaretçi ilk makaleyi açıp sayfanın altına kaydırırsa
    O zaman okuma ilerleme çubuğu ilerler

  Senaryo: Paylaşım menüsü paylaşım bağlantılarını sunar
    Diyelim ki uzun metinli yayında iki makale var
    Eğer ki ziyaretçi ilk makaleyi açıp paylaşım menüsünü açarsa
    O zaman WhatsApp, Telegram, X, Facebook, E-posta ve Kopyala seçeneklerini görür

  Senaryo: Mobil üst çubuk paylaşım düğmesi yalnızca mobilde görünür ve paylaşım menüsünü açar
    Diyelim ki ziyaretçi ana sayfayı paylaşım için açar
    O zaman mobil üst çubukta paylaşım düğmesi görünür ve masaüstünde gizlenir
    Eğer ki ziyaretçi mobil üst çubuktaki paylaşım düğmesine basarsa
    O zaman paylaşım menüsü kanonik bağlantı ile açılır

  Senaryo: Kurulu uygulamada çekmece menüde Uygulamayı Paylaş düğmesi görünür
    Diyelim ki ziyaretçi ana sayfayı kurulu uygulama kipinde açar
    Eğer ki çekmece menüyü açıp Uygulamayı Paylaş düğmesine basarsa
    O zaman uygulama kurulum bağlantısı gizlenir ve site paylaşım menüsü açılır

  @TG-APP-21
  Senaryo: Ses oynatıcıda oynatma, duraklatma ve sarma çalışır
    Diyelim ki ses dosyası olan yayında bir makale var
    Eğer ki ziyaretçi sesli makaleyi açıp oynatıcıyı başlatır, duraklatır ve sararsa
    O zaman oynatıcı duraklatılıp ileri ve geri sarılabilir

  Senaryo: Yazılar arasında önceki ve sonraki bağlantılarıyla geçilir
    Diyelim ki uzun metinli yayında iki makale var
    Eğer ki ziyaretçi ilk makaleden sonraki makaleye geçerse
    O zaman ikinci makalenin başlığını görür
    Ve önceki makale bağlantısıyla ilk makaleye döner

  Senaryo: Dipnot göndermesi tıklandığında sayfa kaymadan baloncuk açılır ve kapanır
    Diyelim ki dipnotlu yayında bir makale var
    Eğer ki ziyaretçi dipnotlu makalede ilk dipnot numarasına basarsa
    O zaman dipnot baloncuğu sayfa kaymadan biçimli metinle ve dönüş oku olmadan açılır
    Ve Escape veya kapat düğmesi ile dipnot baloncuğu kapanır
    Ve aynı dipnota yapılan ikinci gönderme de baloncuğu açar
