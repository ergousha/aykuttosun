# language: tr
@panel @etkinlik
Özellik: Başvuruların panelde yönetimi
  Editör başvuruları tek tek veya toplu onaylar; kontenjan hiçbir zaman aşılmaz, yer kalmayanlar yedek listeye
  alınır. Admin başvuru listesini dışa aktarır.

  @TG-APP-16
  Senaryo: Editör bir başvuruyu onaylar
    Diyelim ki kontenjanı 2 kişi olan ve 1 bekleyen başvurusu bulunan bir Zoom etkinliği var
    Ve editör etkinlik yönetimine giriş yapmış
    Eğer ki editör etkinliğin başvurularında ilk başvuruyu onaylarsa
    O zaman başvurunun durumu "Onaylandı" olur

  @TG-APP-16
  Senaryo: Toplu onay kontenjanı aşmaz
    Diyelim ki kontenjanı 2 kişi olan ve 3 bekleyen başvurusu bulunan bir Zoom etkinliği var
    Ve editör etkinlik yönetimine giriş yapmış
    Eğer ki editör etkinliğin bekleyen bütün başvurularını toplu onaylarsa
    O zaman "2 başvuru onaylandı" bildirimini görür
    Ve başvurulardan 2'si "Onaylandı", 1'i "Yedek Liste" durumundadır

  @TG-APP-16 @TG-SEC-13
  Senaryo: Admin başvuru listesini dışa aktarır
    Diyelim ki kontenjanı 2 kişi olan ve 2 bekleyen başvurusu bulunan bir Zoom etkinliği var
    Ve admin etkinlik yönetimine giriş yapmış
    Eğer ki admin etkinliğin başvurularını CSV olarak dışa aktarırsa
    O zaman indirilen dosyada başvuranların adı ve telefonu yer alır
