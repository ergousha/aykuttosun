# language: tr
@panel @sozler
Özellik: Sözlerin panelde yönetimi
  Editör sözleri hızlıca ekler; daha önce eklenmiş bir söz (veya çok benzeri) girildiğinde uyarılır. Bir sözü
  tek işlemle günün sözü yapar.

  Geçmiş:
    Diyelim ki sözler havuzunda "Niyet kalbin kıblesidir." sözü de var
    Ve "editor@ornek.test" e-postalı editör panele giriş yapmış

  @TG-APP-11
  Senaryo: Aynı söz yazım farkıyla tekrar girilince editör uyarılır
    Eğer ki editör hızlı eklemede "NİYET, kalbin kıblesidir!" sözünü yazarsa
    O zaman "Benzer söz var" uyarısını görür
    Ve onay vermeden kaydetmek istediğinde "Benzer bir söz zaten var." uyarısını görür

  @TG-APP-11
  Senaryo: Yeni söz hızlı eklemeyle sözler sayfasına gelir
    Eğer ki editör hızlı eklemede "Beklentiler nasibin önünde duvardır." sözünü yazıp eklerse
    O zaman ziyaretçi sözler sayfasında "Beklentiler nasibin önünde duvardır." sözünü görür

  @TG-APP-06
  Senaryo: Günün Sözü Olarak Ata sözü bugün ana sayfaya taşır
    Diyelim ki sözler havuzunda "Özlem vuslatın anahtarıdır." sözü de var
    Eğer ki editör "Özlem vuslatın anahtarıdır." sözünü günün sözü olarak atarsa
    O zaman ziyaretçi ana sayfada günün sözü olarak "Özlem vuslatın anahtarıdır." sözünü görür

  @TG-APP-11
  Senaryo: Toplu içe aktarmada tekrar eden söz işaretlenir ve eklenmez
    Eğer ki editör toplu içe aktarmaya "Niyet kalbin kıblesidir.\nZaman zâtın zuhûrata teşrifidir." yapıştırıp seçilenleri eklerse
    O zaman ziyaretçi sözler sayfasında "Zaman zâtın zuhûrata teşrifidir." sözünü görür
    Ve sözler sayfasında "Niyet kalbin kıblesidir." sözü yalnızca bir kez bulunur
