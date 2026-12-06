# language: tr
@ziyaretci @siir
Özellik: Şiirleri okuma
  Ziyaretçi şiirleri listeden açar. Mısralar ve kıtalar şairin yazdığı gibi, ortalı şiir düzeninde görünür;
  seslendirmesi olan şiir sayfadan ayrılmadan dinlenebilir. Taslak şiir ziyaretçiye görünmez.

  @TG-APP-10
  Senaryo: Şiir mısra ve kıta düzeniyle okunur
    Diyelim ki üç kıtalık yayında bir şiir var
    Eğer ki ziyaretçi şiirler listesinden bu şiiri açarsa
    O zaman şiirin her kıtasını ve mısrasını yazıldığı gibi görür
    Ve şiirin altında yazar imzasını görür

  @TG-APP-21
  Senaryo: Ses kaydı yüklenmiş şiirde Sesli Dinle oynatıcısı görünür
    Diyelim ki ses kaydı yüklenmiş yayında bir şiir var
    Eğer ki ziyaretçi bu şiirin sayfasını açarsa
    O zaman şiir sayfasında Sesli Dinle oynatıcısını görür
    Ve şiirler listesinde bu şiirin satırında Sesli Dinle simgesi görünür

  @TG-APP-21
  Senaryo: Ses kaydı olmayan şiirde Sesli Dinle yoktur
    Diyelim ki ses kaydı olmayan yayında bir şiir var
    Eğer ki ziyaretçi bu şiirin sayfasını açarsa
    O zaman şiir sayfasında Sesli Dinle oynatıcısı görünmez
    Ve şiirler listesinde hiçbir satırda Sesli Dinle simgesi görünmez

  @TG-APP-02
  Senaryo: Taslak şiir ziyaretçiye görünmez
    Diyelim ki taslak olarak kaydedilmiş bir şiir var
    Eğer ki ziyaretçi şiirler listesini açarsa
    O zaman taslak şiiri listede görmez
    Ve taslak şiirin adresi "Sayfa bulunamadı" sayfasını gösterir

  Senaryo: Şiirler listesinde ciddi erişilebilirlik sorunu yoktur
    Diyelim ki ses kaydı yüklenmiş yayında bir şiir var
    Eğer ki ziyaretçi şiirler listesini açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  Senaryo: Şiir sayfasında ciddi erişilebilirlik sorunu yoktur
    Diyelim ki ses kaydı olmayan yayında bir şiir var
    Eğer ki ziyaretçi bu şiirin sayfasını açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  @TG-APP-21
  Senaryo: Sesli şiir sayfasında "Sesli Dinle" oynatıcısıyla ciddi erişilebilirlik sorunu yoktur
    Diyelim ki ses kaydı yüklenmiş yayında bir şiir var
    Eğer ki ziyaretçi bu şiirin sayfasını açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  @TG-APP-10
  Senaryo: Nutuklar ve Hikmetler Divânı sekmesi Nutuklar ve Hikmetler alt başlıklarını listeler
    Diyelim ki yayında bir şiir, bir nutuk ve bir hikmet var
    Eğer ki ziyaretçi şiirler sayfasından Nutuklar ve Hikmetler Divânı sekmesine geçerse
    O zaman hem Nutuklar hem Hikmetler alt başlıklarını görür
    Ve Nutuklar ile Hikmetler alt sekmeleri kendi eserlerini listeler
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  @TG-APP-10
  Senaryo: Ziyaretçi şiir listesini eskiden yeniye sıralar ve satır numaraları güncellenir
    Diyelim ki üç kıtalık yayında bir şiir var
    Eğer ki ziyaretçi şiirler listesinde sıralamayı "Eskiden yeniye" olarak değiştirirse
    O zaman şiirler satır numaraları korunarak eskiden yeniye sıralanır

  @TG-APP-10
  Senaryo: Ziyaretçi Divân sayfasında Nutuklar ve Hikmetler listelerini birlikte sıralar
    Diyelim ki yayında birden çok nutuk ve hikmet var
    Eğer ki ziyaretçi Divân sayfasında sıralamayı "Eskiden yeniye" olarak değiştirirse
    O zaman hem Nutuklar hem Hikmetler satır numaraları korunarak eskiden yeniye sıralanır
