# language: tr
@panel @etkinlik
Özellik: Başvuruların panelde yönetimi
  Editör başvuruları tek tek veya toplu onaylar; kontenjan ve yedek liste olmadan onaylananlar doğrudan
  Onaylandı durumuna geçer. Admin başvuru listesini dışa aktarır.

  @TG-APP-16
  Senaryo: Editör bir başvuruyu onaylar
    Diyelim ki 1 bekleyen başvurusu bulunan bir Zoom etkinliği var
    Ve editör etkinlik yönetimine giriş yapmış
    Eğer ki editör etkinliğin başvurularında ilk başvuruyu onaylarsa
    O zaman başvurunun durumu "Onaylandı" olur

  @TG-APP-16
  Senaryo: Editör bekleyen bütün başvuruları toplu onaylar
    Diyelim ki 3 bekleyen başvurusu bulunan bir Zoom etkinliği var
    Ve editör etkinlik yönetimine giriş yapmış
    Eğer ki editör etkinliğin bekleyen bütün başvurularını toplu onaylarsa
    O zaman "3 başvuru onaylandı" bildirimini görür
    Ve başvuruların tamamı "Onaylandı" durumundadır

  @TG-APP-16 @TG-SEC-13
  Senaryo: Admin başvuru listesini dışa aktarır
    Diyelim ki 2 bekleyen başvurusu bulunan bir Zoom etkinliği var
    Ve admin etkinlik yönetimine giriş yapmış
    Eğer ki admin etkinliğin başvurularını CSV olarak dışa aktarırsa
    O zaman indirilen dosyada başvuranların adı ve telefonu yer alır
