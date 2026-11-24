# language: tr
@sayfalar @panel
Özellik: Yeni sabit sayfa
  Editör panelden yeni bir metin sayfası oluşturur; yayınlanan sayfa sitede kendi adresinde açılır, taslak sayfa
  ziyaretçiye görünmez.

  @TG-APP-02
  Senaryo: Editörün yayınladığı yeni sayfa sitede açılır
    Diyelim ki sabit sayfalar yayında ve bir editör panele giriş yapmış
    Eğer ki editör "Bağış ve Destek" başlıklı yeni bir sayfayı "Okulumuza nasıl destek olabilirsiniz?" giriş metniyle yayınlarsa
    O zaman ziyaretçi yeni sayfayı sitede açtığında "Bağış ve Destek" başlığını ve "Okulumuza nasıl destek olabilirsiniz?" metnini görür

  @TG-APP-02
  Senaryo: Taslak olarak kaydedilen yeni sayfa ziyaretçiye görünmez
    Diyelim ki sabit sayfalar yayında ve bir editör panele giriş yapmış
    Eğer ki editör "Hazırlık Notları" başlıklı yeni bir sayfayı taslak olarak kaydederse
    O zaman ziyaretçi "/sayfa/hazirlik-notlari" adresinde sayfayı bulamaz
