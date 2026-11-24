# language: tr
@ziyaretci @wip
Özellik: Ziyaretçi sitesinin kabuğu
  Ana sayfa mobil ve masaüstü görünümde açılır; tema düğmesi açık ve koyu tema arasında geçiş yapar.

  @duman
  Senaryo: Ana sayfa açılır
    Diyelim ki ziyaretçi ana sayfayı açar
    O zaman site başlığını, menüyü ve alt bilgiyi görür

  Senaryo: Ana sayfada ciddi erişilebilirlik sorunu yoktur
    Diyelim ki ziyaretçi ana sayfayı açar
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  Senaryo taslağı: Tema düğmesi temayı değiştirir
    Diyelim ki ziyaretçi ana sayfayı <baslangic> temayla açar
    Eğer ki tema düğmesine basarsa
    O zaman sayfa <sonraki> temada görünür
    Ve tema tercihi hatırlanır

    Örnekler:
      | baslangic | sonraki |
      | açık      | koyu    |
      | koyu      | açık    |
