# language: tr
@sayfalar
Özellik: Tefekkürîlik sayfası, dinamik alt sekmeler ve menü yerleşimi
  Tefekkürîlik sabit sistem sayfası (/tefekkurilik) altında dinamik alt sekmeler (varsayılan olarak
  Tefekkürîliğin Sembolü ve Tefekkür Denizi İrfân Okulu) bağlantı tabanlı sekme çubuğuyla sunulur;
  editörler yeni alt sekme ekleyip sıralayabilir ve Aykut Tosun bağlantısının bulunduğu menülerde
  hemen sonrasında tek "Tefekkürîlik" öğesi yer alır.

  @ziyaretci @TG-APP-20
  Senaryo: Ziyaretçi menüden Tefekkürîlik sayfasını açar, üç sekmeyi görür ve aralarında geçiş yapar
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi menüden "Tefekkürîlik" sayfasını açarsa
    O zaman "Tefekkürîlik" başlığını görür
    Ve Tefekkürîlik sekme çubuğunda "Tefekkürîlik", "Tefekkürîliğin Sembolü" ve "Tefekkür Denizi İrfân Okulu" sekmelerini taşma olmadan görür
    Ve Tefekkürîlik sekmesinin metnini görür
    Ve menüde "Tefekkürîlik" öğesi "Aykut Tosun" öğesinin hemen ardından gelir
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz
    Eğer ki ziyaretçi Tefekkürîlik sekme çubuğundan "tefekkuriligin-sembolu" sekmesini açarsa
    O zaman "Tefekkürîliğin Sembolü" başlığını görür
    Ve Tefekkürîlik sayfasında boş gövde hatasız gösterilir
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz
    Eğer ki ziyaretçi Tefekkürîlik sekme çubuğundan "tefekkur-denizi-irfan-okulu" sekmesini açarsa
    O zaman "Tefekkür Denizi İrfân Okulu" başlığını görür
    Ve Tefekkür Denizi İrfân Okulu metnini görür
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  @ziyaretci @TG-APP-21
  Senaryo: Ses dosyası yüklenmemiş Tefekkürîlik sayfasında Sesli Dinle oynatıcısı yoktur
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi Tefekkürîlik sayfasını açarsa
    O zaman Tefekkürîlik sayfasında "Sesli Dinle" oynatıcısı görünmez

  @TG-APP-20
  Senaryo: Masaüstü üst menüsü 1080 ile 1440 piksel arasında taşmadan tek satıra sığar
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi Tefekkürîlik sayfasını açarsa
    O zaman masaüstü üst menüsü 1080 ile 1440 piksel genişliklerinde taşmadan tek satıra sığar

  @panel
  Senaryo: Editör Tefekkürîlik sayfasını düzenler ve yeni bir alt sekme yayınlar
    Diyelim ki sabit sayfalar yayında ve bir editör panele giriş yapmış
    Eğer ki editör Tefekkürîlik sayfasının giriş metnini "İrfan ve tefekkür yolu." olarak değiştirip kaydederse
    O zaman ziyaretçi Tefekkürîlik sayfasında "İrfan ve tefekkür yolu." metnini görür
    Eğer ki editör "Tefekkürîlik İlkeleri" başlıklı ve "5" sıralı yeni bir Tefekkürîlik alt sekmesini "Temel ölçüler." giriş metniyle yayınlarsa
    O zaman ziyaretçi Tefekkürîlik sekme çubuğunda "tefekkurilik-ilkeleri" sekmesini açtığında "Tefekkürîlik İlkeleri" başlığını ve "Temel ölçüler." metnini görür
