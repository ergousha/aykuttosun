# language: tr
@etkinlik
Özellik: 15 dk öncesi Katıl butonu ve site içi gömülü Zoom odası
  Onaylı Tevhidhâne üyesi etkinlikten 15 dakika önce bekleme bilgisini görür, açılış penceresinde karttan,
  detay sayfasından ve hesabım sayfasından aktif Katıl butonuyla site içi katılım odasına ulaşır; moderatör
  panelden canlı katılım durumunu izler ve giriş hakkını yönetir.

  @ziyaretci @TG-APP-14 @TG-SEC-09
  Senaryo: Onaylı üye 15 dk öncesinde bekleme bilgisini, açılış penceresinde aktif Katıl butonunu ve oda karşılama ekranını görür
    Diyelim ki 45 dakika sonra başlayacak "Erken Ders" ve 10 dakika sonra başlayacak "Canlı Tevhidhâne Dersi" için onaylı bir üye var
    Eğer ki doğrulanmış üye giriş yapıp Tevhidhâne sekmesini açarsa
    O zaman Tevhidhâne kartında erken etkinlik için 15 dk bekleme bilgisi görünür
    Ve Tevhidhâne kartında yaklaşan etkinlik için aktif Katıl butonu görünür
    Eğer ki üye aktif Katıl butonuna tıklarsa
    O zaman site içi toplantı odası karşılama ekranı görünür
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  @panel @TG-APP-16 @TG-SEC-06
  Senaryo: Editör panelde canlı katılım rozetini görür
    Diyelim ki odada bulunan onaylı bir üyesi olan "Canlı Moderatör Dersi" Zoom etkinliği var
    Ve editör etkinlik yönetimine giriş yapmış
    Eğer ki editör etkinliğin başvurularını açarsa
    O zaman başvuru listesinde "Odada" canlı katılım rozeti görünür

  @ziyaretci @TG-APP-14
  Senaryo: Mobil toplantı odasında sanal klavye açıldığında sohbet yazma kutusu görünür kalır
    Diyelim ki 10 dakika sonra başlayacak "Canlı Sohbet Dersi" için onaylı bir üye var
    Eğer ki üye toplantı odasını açıp sohbet penceresinde mesaj yazmaya başlarsa
    O zaman mobil görünümde mesaj yazma kutusu sanal klavyenin üstünde kalır ve klavye kapanınca düzen geri döner
