# language: tr
@panel @etkinlik
Özellik: Özet ekranında etkinlikler ve katılımcının kişisel verisinin silinmesi
  Editör panele girdiğinde yaklaşan etkinliği, onay bekleyen başvuruları ve onaylılara Zoom bağlantısının gidip
  gitmediğini ilk bakışta görür. Bir katılımcı verisinin silinmesini isterse Admin onu tek işlemle anonimleştirir;
  başvuru sayıları istatistik için kalır.

  @TG-APP-05 @TG-APP-16
  Senaryo: Editör özet ekranında bekleyen başvuruları görür
    Diyelim ki kontenjanı 5 kişi olan ve 2 bekleyen başvurusu bulunan bir Zoom etkinliği var
    Ve editör etkinlik yönetimine giriş yapmış
    O zaman özet ekranında 2 onay bekleyen katılım talebi görünür
    Ve özet ekranının yaklaşan etkinliklerinde "Kelâm-ı Kadîm Dersi" yer alır

  @TG-APP-05 @TG-APP-18
  Senaryo: Editör özet ekranında Zoom bağlantısının gönderim durumunu görür
    Diyelim ki kontenjanı 5 kişi olan ve 2 onaylı katılımcısı bulunan bir Zoom etkinliği var
    Ve editör etkinlik yönetimine giriş yapmış
    O zaman özet ekranında etkinliğin WhatsApp durumu "Gönderilmedi 2" olarak görünür

  @TG-SEC-15
  Senaryo: Admin bir katılımcının kişisel verisini siler
    Diyelim ki kontenjanı 5 kişi olan ve 1 onaylı katılımcısı bulunan bir Zoom etkinliği var
    Ve admin etkinlik yönetimine giriş yapmış
    Eğer ki admin ilk katılımcının verisini silerse
    O zaman "Katılımcının kişisel verisi silindi" bildirimini görür
    Ve katılımcının adı yerine "Anonimleştirildi" görünür
