# language: tr
@ziyaretci @kulliyat
Özellik: Kitaplar sayfası
  Külliyat serileri ve eserleri kapaklarıyla listelenir; henüz eseri yayımlanmamış seri "Yakında" etiketiyle
  gösterilir. PDF indirme bağlantısı yalnızca PDF dosyası yüklenmiş eserde görünür.

  Senaryo: Seriler eserleriyle ve okuma bağlantılarıyla listelenir
    Diyelim ki "İrfan Risaleleri" serisinde PDF dosyası olan "İhsan" risalesi yayında
    Eğer ki ziyaretçi kitaplar sayfasını açarsa
    O zaman "İrfan Risaleleri" serisinde "İhsan" risalesinin kapağını ve okuma bağlantısını görür

  Senaryo: Eseri olmayan seri "Yakında" etiketiyle gösterilir
    Diyelim ki "İrfan Risaleleri" serisinde PDF dosyası olan "İhsan" risalesi yayında
    Ve henüz eseri olmayan "İlmî ve Tasavvufî Eserler" serisi var
    Eğer ki ziyaretçi kitaplar sayfasını açarsa
    O zaman "İlmî ve Tasavvufî Eserler" serisi "Yakında" etiketiyle gösterilir

  @TG-APP-21
  Senaryo: PDF indirme yalnızca PDF dosyası olan eserde görünür
    Diyelim ki "İrfan Risaleleri" serisinde PDF dosyası olan "İhsan" risalesi yayında
    Ve "İrfan Risaleleri" serisinde PDF dosyası olmayan "Tevekkül" risalesi yayında
    Eğer ki ziyaretçi kitaplar sayfasını açarsa
    O zaman "İhsan" kartında PDF indirme bağlantısı vardır
    Ve "Tevekkül" kartında PDF indirme bağlantısı yoktur

  Senaryo: Kitaplar sayfasında ciddi erişilebilirlik sorunu yoktur
    Diyelim ki "İrfan Risaleleri" serisinde PDF dosyası olan "İhsan" risalesi yayında
    Ve henüz eseri olmayan "İlmî ve Tasavvufî Eserler" serisi var
    Eğer ki ziyaretçi kitaplar sayfasını açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz
