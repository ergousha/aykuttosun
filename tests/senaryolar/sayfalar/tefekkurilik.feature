# language: tr
@sayfalar
Özellik: Tefekkürîlik sayfası ve menü yerleşimi
  Tefekkür Denizi İrfan Okulu ve Tefekkürîlik içeriği /tefekkurilik sabit sistem sayfasında yayınlanır,
  Aykut Tosun bağlantısının bulunduğu menülerde hemen sonrasında "Tefekkürîlik" olarak yer alır,
  masaüstü üst menüsüne taşmadan sığar ve panelden düzenlenebilir.

  @ziyaretci @TG-APP-20
  Senaryo: Ziyaretçi menüden Tefekkürîlik sayfasını açar ve metni görür
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi menüden "Tefekkürîlik" sayfasını açarsa
    O zaman "Tefekkür Denizi İrfan Okulu" başlığını görür
    Ve Tefekkürîlik sayfasında "Okulumuz" ve "Tefekkürîlik" bölümlerini görür
    Ve menüde "Tefekkürîlik" öğesi "Aykut Tosun" öğesinin hemen ardından gelir
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  @ziyaretci @TG-APP-21
  Senaryo: Ses dosyası yüklenmemiş Tefekkürîlik sayfasında Sesli Dinle oynatıcısı yoktur
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi Tefekkürîlik sayfasını açarsa
    O zaman Tefekkürîlik sayfasında "Sesli Dinle" oynatıcısı görünmez

  @TG-APP-20
  Senaryo: On öğeli masaüstü üst menüsü 1080 ile 1440 piksel arasında taşmadan tek satıra sığar
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi Tefekkürîlik sayfasını açarsa
    O zaman masaüstü üst menüsü 1080 ile 1440 piksel genişliklerinde taşmadan tek satıra sığar

  @panel
  Senaryo: Editör Tefekkürîlik sayfasının başlığını ve metnini panelde düzenler
    Diyelim ki sabit sayfalar yayında ve bir editör panele giriş yapmış
    Eğer ki editör Tefekkürîlik sayfasının giriş metnini "İrfan ve tefekkür yolu." olarak değiştirip kaydederse
    O zaman ziyaretçi Tefekkürîlik sayfasında "İrfan ve tefekkür yolu." metnini görür
