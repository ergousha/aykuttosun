# language: tr
@ziyaretci @gunluk-hikmet
Özellik: Ana sayfada günlük hikmet
  Ana sayfa günün âyetini, hadîs-i şerîfini ve sözünü gösterir. Editörün takvime girdiği plan günü gelince
  kendiliğinden yayına girer; söz atanmamış günlerde sözler havuzundan her gün farklı bir söz gelir.

  Geçmiş:
    Diyelim ki bugün 25 Kasım 2026

  @TG-APP-06
  Senaryo: Takvimde atanmış âyet, hadis ve söz ana sayfada görünür
    Diyelim ki bugün için takvime "Zümer Sûresi, 39/9" kaynaklı "Hiç bilenlerle bilmeyenler bir olur mu?" âyeti atanmış
    Ve bugün için takvime "T2645 Tirmizî, İlim, 1" kaynaklı "Allah her kimin iyiliğini dilerse onu dinde fakih kılar." hadisi atanmış
    Ve bugün için takvime "Niyet kalbin kıblesidir." sözü atanmış
    Ve sözler havuzunda "Özlem vuslatın anahtarıdır." sözü de var
    Eğer ki ziyaretçi ana sayfaya girerse
    O zaman günün âyeti olarak "Hiç bilenlerle bilmeyenler bir olur mu?" metnini "Zümer Sûresi, 39/9" kaynağıyla görür
    Ve günün hadisi olarak "Allah her kimin iyiliğini dilerse onu dinde fakih kılar." metnini "T2645 Tirmizî, İlim, 1" kaynağıyla görür
    Ve günün sözü olarak "Niyet kalbin kıblesidir." sözünü görür

  @TG-APP-06
  Senaryo: Söz atanmamış günde sözler havuzundan bir söz gelir, ertesi gün başka bir söz gelir
    Diyelim ki sözler havuzunda "Özlem vuslatın anahtarıdır." sözü de var
    Ve sözler havuzunda "Beklentiler nasibin önünde duvardır." sözü de var
    Ve sözler havuzunda "Niyet kalbin kıblesidir." sözü de var
    Eğer ki ziyaretçi ana sayfaya girerse
    O zaman günün sözü olarak havuzdaki sözlerden birini görür
    Ve sayfayı yeniden açtığında aynı sözü görür
    Ve ertesi gün ana sayfada başka bir söz görür

  @TG-APP-06 @TG-APP-24
  Senaryo: Takvimdeki plan günü gelince ana sayfa kendiliğinden değişir
    Diyelim ki bugün için takvime "Bakara Sûresi, 255" kaynaklı "Bugünün âyeti." âyeti atanmış
    Ve yarın için takvime "Bakara Sûresi, 256" kaynaklı "Yarının âyeti." âyeti planlanmış
    Ve ziyaretçi ana sayfada "Bugünün âyeti." âyetini görmüş
    Eğer ki gece yarısı geçerse
    Ve ziyaretçi ana sayfaya girerse
    O zaman günün âyeti olarak "Yarının âyeti." metnini "Bakara Sûresi, 256" kaynağıyla görür

  @TG-APP-11
  Senaryo: Günün sözü "— Aykut Tosun" imzasıyla paylaşılır
    Diyelim ki bugün için takvime "Niyet kalbin kıblesidir." sözü atanmış
    Eğer ki ziyaretçi ana sayfaya girip günün sözünü paylaşırsa
    O zaman paylaşılan metin "“Niyet kalbin kıblesidir.” — Aykut Tosun" olur

  @TG-APP-06
  Senaryo: Günün âyeti Arapça metni, meali ve kaynağıyla paylaşılır
    Diyelim ki bugün için takvime "قُلْ هَلْ يَسْتَوِي الَّذِينَ يَعْلَمُونَ" Arapça metinli "Zümer Sûresi, 39/9" kaynaklı "Hiç bilenlerle bilmeyenler bir olur mu?" âyeti atanmış
    Eğer ki ziyaretçi ana sayfaya girip günün âyetini paylaşırsa
    O zaman paylaşım başlığı "Günün Âyeti" olur ve metin "قُلْ هَلْ يَسْتَوِي الَّذِينَ يَعْلَمُونَ" ile "Hiç bilenlerle bilmeyenler bir olur mu?" bilgisini içerir
    Ve paylaşılan metin "— Zümer Sûresi, 39/9" parçasını da içerir

  @TG-APP-06
  Senaryo: Günün hadîs-i şerîfi girişi, metni ve kaynağıyla paylaşılır
    Diyelim ki bugün için takvime "T2645 Tirmizî, İlim, 1" kaynaklı "Allah her kimin iyiliğini dilerse onu dinde fakih kılar." hadisi atanmış
    Eğer ki ziyaretçi ana sayfaya girip günün hadisini paylaşırsa
    O zaman paylaşım başlığı "Günün Hadîs-i Şerîfi" olur ve metin "Resûlullah (sav) şöyle buyurmuştur:" ile "Allah her kimin iyiliğini dilerse onu dinde fakih kılar." bilgisini içerir
    Ve paylaşılan metin "— T2645 Tirmizî, İlim, 1" parçasını da içerir

  Senaryo: Günlük hikmetli ana sayfada ciddi erişilebilirlik sorunu yoktur
    Diyelim ki bugün için takvime "Bakara Sûresi, 255" kaynaklı "Bugünün âyeti." âyeti atanmış
    Ve bugün için takvime "Niyet kalbin kıblesidir." sözü atanmış
    Eğer ki ziyaretçi ana sayfaya girerse
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz

  @TG-APP-06 @TG-TST-10
  Senaryo: Günün sözü âyet ve hadis bölümünden sonra, sohbetlerden önce görünür; sohbet ve yazı kartları altına hizalı düğme taşır
    Diyelim ki bugün için takvime "Zümer Sûresi, 39/9" kaynaklı "Hiç bilenlerle bilmeyenler bir olur mu?" âyeti atanmış
    Ve bugün için takvime "T2645 Tirmizî, İlim, 1" kaynaklı "Allah her kimin iyiliğini dilerse onu dinde fakih kılar." hadisi atanmış
    Ve bugün için takvime "Niyet kalbin kıblesidir." sözü atanmış
    Ve ana sayfada farklı uzunlukta sohbet serileri ve yazılar bulunuyor
    Eğer ki ziyaretçi ana sayfaya girerse
    O zaman günün sözü günün hadisinden sonra ve sohbetler bölümünden önce görünür
    Ve sohbet kartlarında "Dinle", yazı kartlarında "Oku" düğmeleri kartların altına hizalı görünür
    Ve sayfada ciddi bir erişilebilirlik sorunu bulunmaz
