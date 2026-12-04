# language: tr
@ziyaretci @etkinlik
Özellik: İki sekmeli etkinlikler ve Tevhidhâne üye başvurusu
  Etkinlikler sayfası Açık Etkinlikler ve Tevhidhâne olarak iki sekmeye ayrılır. Tevhidhâne etkinlikleri giriş
  yapmamış ziyaretçilerden gizlenir; doğrulanmış üyeler başvurup canlı durumlarını takip eder. Zoom bağlantısı ve
  şifresi sitede hiçbir yerde yer almaz.

  @TG-APP-14 @TG-APP-20
  Senaryo: Ziyaretçi açık etkinlikleri görür, Tevhidhâne sekmesinde giriş kapısıyla karşılaşır
    Diyelim ki "İrfan Sohbeti (Canlı)" adlı açık bir YouTube etkinliği ve "Kelâm-ı Kadîm Dersi" adlı bir Tevhidhâne etkinliği var
    Eğer ki ziyaretçi etkinlikler sayfasını açarsa
    O zaman etkinlikler listesinde "İrfan Sohbeti (Canlı)" etkinliği görünür
    Ve sayfada "Kelâm-ı Kadîm Dersi" etkinliği görünmez
    Ve sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz
    Eğer ki ziyaretçi Tevhidhâne sekmesini açarsa
    O zaman Tevhidhâne misafir giriş kapısı görünür
    Ve sayfada "Kelâm-ı Kadîm Dersi" etkinliği görünmez

  @TG-APP-14 @TG-APP-15 @TG-DB-07
  Senaryo: Doğrulanmış üye Tevhidhâne etkinliğine başvurur ve başvurusunu hesabım sayfasında görür
    Diyelim ki "Kelâm-ı Kadîm Dersi" adlı başvuruya açık bir Tevhidhâne etkinliği ve doğrulanmış bir üye var
    Eğer ki doğrulanmış üye giriş yapıp Tevhidhâne sekmesini açarsa
    O zaman Tevhidhâne listesinde "Kelâm-ı Kadîm Dersi" etkinliği görünür
    Ve sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz
    Eğer ki üye etkinliğe başvurursa
    O zaman Tevhidhâne kartında "Başvurunuz inceleniyor" rozeti görünür
    Ve hesabım sayfasındaki başvurularımda "Kelâm-ı Kadîm Dersi" yer alır
    Ve panelde bu etkinlik için "Onay Bekliyor" durumunda 1 başvuru listelenir

  @TG-APP-14 @TG-APP-20
  Senaryo: Ziyaretçi ana sayfadan açık etkinliği görür ve menüden etkinlikler sayfasına ulaşır
    Diyelim ki "İrfan Sohbeti (Canlı)" adlı açık bir YouTube etkinliği ve "Kelâm-ı Kadîm Dersi" adlı bir Tevhidhâne etkinliği var
    Diyelim ki ziyaretçi ana sayfayı açar
    O zaman ana sayfadaki yaklaşan etkinliklerde "İrfan Sohbeti (Canlı)" etkinliğini görür
    Ve sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz
    Eğer ki ziyaretçi menüden etkinlikler sayfasına giderse
    O zaman etkinlikler listesinde "İrfan Sohbeti (Canlı)" etkinliği görünür

  @TG-TST-07
  Senaryo: Etkinlikler ve Tevhidhâne sayfalarında ciddi erişilebilirlik sorunu yoktur
    Diyelim ki "İrfan Sohbeti (Canlı)" adlı açık bir YouTube etkinliği ve "Kelâm-ı Kadîm Dersi" adlı bir Tevhidhâne etkinliği var
    Eğer ki ziyaretçi etkinlikler sayfasını açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz
    Eğer ki ziyaretçi Tevhidhâne sekmesini açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz
