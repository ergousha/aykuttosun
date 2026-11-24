# language: tr
@panel @wip
Özellik: Yönetim paneline giriş
  Panel kullanıcıları e-posta ve parolalarıyla giriş yapar; hatalı girişte hesabın var olup olmadığı
  belli edilmez.

  Geçmiş:
    Diyelim ki "editor@ornek.test" e-postalı bir editör hesabı var

  Senaryo: Doğru bilgilerle giriş özet ekranına açılır
    Eğer ki editör doğru parolasıyla giriş yaparsa
    O zaman özet kontrol ekranını görür

  @TG-SEC-02
  Senaryo: Yanlış parola Türkçe bir uyarıyla reddedilir
    Eğer ki editör yanlış parolayla giriş yaparsa
    O zaman "Bu kimlik bilgileri kayıtlarımızla eşleşmiyor." uyarısını görür
    Ve giriş ekranında kalır

  @TG-SEC-02
  Senaryo: Kayıtlı olmayan e-posta aynı uyarıyı alır
    Eğer ki "kimse@ornek.test" e-postasıyla giriş denenirse
    O zaman "Bu kimlik bilgileri kayıtlarımızla eşleşmiyor." uyarısını görür
    Ve giriş ekranında kalır
