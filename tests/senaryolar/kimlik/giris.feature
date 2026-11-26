# language: tr
@panel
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

  @TG-SEC-02
  Senaryo: Beş hatalı denemeden sonra bekleme süresi başlar
    Eğer ki editör 5 kez yanlış parola girerse
    O zaman "Çok fazla hatalı deneme. 1 dakika sonra tekrar deneyin." uyarısını görür
    Ve bekleme süresi dolmadan doğru parolayla da giriş yapamaz

  @TG-SEC-02
  Senaryo: Bekleme süresi dolunca giriş açılır
    Diyelim ki editör 5 hatalı deneme nedeniyle beklemeye alınmış
    Eğer ki 1 dakika geçerse
    Ve editör doğru parolasıyla giriş yaparsa
    O zaman özet kontrol ekranını görür
