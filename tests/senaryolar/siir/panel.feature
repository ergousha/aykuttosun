# language: tr
@panel @siir
Özellik: Şiir editörü
  Editör şiiri düz metin olarak yazar: her satır bir mısra, boş satır kıtalar arasıdır. Ziyaretçi şiiri panelde
  girilen mısra ve kıta düzeniyle görür.

  Geçmiş:
    Diyelim ki "editor@ornek.test" e-postalı bir editör hesabı var
    Ve editör doğru parolasıyla giriş yaparsa

  @TG-APP-10
  Senaryo: Mısra sonları ve kıta boşlukları panelde girildiği gibi korunur
    Eğer ki editör kıtaları boş satırlarla ayrılmış bir şiiri yayında olarak kaydederse
    O zaman panel şiirin 3 kıta ve 7 mısradan oluştuğunu gösterir
    Ve ziyaretçi şiiri panelde girilen mısra ve kıta düzeniyle görür

  @TG-APP-10
  Senaryo: Boş şiir metni kaydedilmez
    Eğer ki editör şiir metnini boş bırakıp kaydetmeye çalışırsa
    O zaman "Şiir metnini yazın." uyarısını görür
