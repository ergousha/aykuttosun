# language: tr
@ziyaretci @uyelik
Özellik: Site üyeliği, hesap yönetimi ve isteğe bağlı iki adımlı doğrulama
  Ziyaretçi site tasarımına uyumlu ekranlardan üye olur, giriş yapar, hesabını yönetir, isteğe bağlı iki adımlı
  doğrulama kullanır ve isterse hesabını KVKK hakkı kapsamında kalıcı olarak silebilir. Üye hesabı yönetim paneline
  erişemez.

  @TG-SEC-01 @TG-SEC-14
  Senaryo: Ziyaretçi yeni üyelik oluşturur ve e-posta doğrulama ekranına yönlenir
    Diyelim ki üyelik kayıt altyapısı hazırdır
    Eğer ki ziyaretçi yeni üyelik formunu doldurup gönderirse
    O zaman "E-posta gelen kutunuzu kontrol edin" mesajını görür
    Ve üye yönetim paneline erişemez

  @TG-SEC-01 @TG-SEC-15
  Senaryo: Doğrulanmış üye giriş yapar, profilini günceller ve hesabını kalıcı olarak siler
    Diyelim ki doğrulanmış bir site üyesi var
    Eğer ki üye giriş formundan oturum açarsa
    O zaman hesabım sayfasında kendi adını görür
    Eğer ki üye profil bilgisini "Fatma Kaya" olarak güncellerse
    O zaman "Profil bilgileriniz güncellendi." mesajını görür
    Eğer ki üye hesabım sayfasından hesabını kalıcı olarak silerse
    O zaman "Hesabınız ve kişisel verileriniz kalıcı olarak silindi" mesajını görür

  @TG-SEC-05
  Senaryo: İki adımlı doğrulaması açık üye kurtarma koduyla giriş yapar
    Diyelim ki iki adımlı doğrulaması etkin bir site üyesi var
    Eğer ki üye giriş formundan parolasını gönderirse
    O zaman iki adımlı doğrulama ekranına yönlenir
    Eğer ki üye tek kullanımlık kurtarma kodunu girerse
    O zaman hesabım sayfasında kendi adını görür

  @TG-APP-20 @TG-TST-07
  Senaryo taslağı: Üyelik ekranları açık ve koyu temada erişilebilirlik denetimini geçer
    Diyelim ki üyelik kayıt altyapısı hazırdır
    Eğer ki ziyaretçi "<tema>" temasında "<sayfa>" üyelik sayfasını açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz

    Örnekler:
      | tema | sayfa |
      | acik | kayit |
      | koyu | kayit |
      | acik | giris |
      | koyu | giris |
