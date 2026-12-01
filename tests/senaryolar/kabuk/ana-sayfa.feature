# language: tr
@ziyaretci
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

  Senaryo: Üst menüdeki arama kutusu tıklanınca açılır, kapanır ve arama sonuçlarına gider
    Diyelim ki ziyaretçi ana sayfayı açar
    Eğer ki üst çubuktaki arama düğmesine basarsa
    O zaman üst çubuk arama kutusu açılır ve odaklanır
    Eğer ki Escape ile arama kutusunu kapatıp tekrar açarak "sabır" ararsa
    O zaman arama sayfasında "sabır" sorgusuyla sonuç sayfası açılır

  Senaryo: Mobil çekmece menüden arama yapılabilir
    Diyelim ki ziyaretçi ana sayfayı mobil genişlikte açar
    Eğer ki çekmece menüdeki arama kutusundan "tefekkür" ararsa
    O zaman arama sayfasında "tefekkür" sorgusuyla sonuç sayfası açılır
