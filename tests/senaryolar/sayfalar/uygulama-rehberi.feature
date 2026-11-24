# language: tr
@sayfalar
Özellik: Uygulama kurulum rehberi
  Rehber iPhone/iPad, Android ve Bilgisayar için ayrı adımlar gösterir; adımlar panelden güncellenir.

  @ziyaretci
  Senaryo: Ziyaretçi Android sekmesini seçince Android adımlarını görür
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi uygulama rehberinde "Android" sekmesini seçerse
    O zaman Android kurulum adımlarını görür
    Ve iPhone kurulum adımlarını görmez

  @panel
  Senaryo: Editörün düzenlediği Android adımı rehberde görünür
    Diyelim ki sabit sayfalar yayında ve bir editör panele giriş yapmış
    Eğer ki editör Android kurulumunun ilk adımını "Siteyi Chrome tarayıcısında açın." olarak değiştirip kaydederse
    O zaman ziyaretçi rehberin Android sekmesinde "Siteyi Chrome tarayıcısında açın." adımını görür
