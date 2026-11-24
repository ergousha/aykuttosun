# language: tr
@ziyaretci @kulliyat
Özellik: Risale okuyucusu
  Risale metni bölüm başlıkları, kaynaklı alıntı kutuları ve beyitlerle eski sitedeki gibi okunur; sayfanın
  başındaki içindekiler listesi bölümlere götürür.

  Geçmiş:
    Diyelim ki "İrfan Risaleleri" serisinde PDF dosyası olan "İhsan" risalesi yayında

  @TG-APP-07
  Senaryo: Kaynaklı alıntı kutusu kaynağıyla birlikte gösterilir
    Eğer ki ziyaretçi "İhsan" risalesini açarsa
    O zaman âyet alıntısını kaynağıyla birlikte ayrı bir kutuda görür

  @TG-APP-07
  Senaryo: Beyit bloğu ortalı dize düzeniyle gösterilir
    Eğer ki ziyaretçi "İhsan" risalesini açarsa
    O zaman beyitin mısralarını ortalı ve alt alta görür

  @TG-APP-12
  Senaryo: İçindekiler bölüm başlıklarından oluşur ve bölüme götürür
    Eğer ki ziyaretçi "İhsan" risalesini açarsa
    Ve içindekilerden "Kaynakça" bölümünü seçerse
    O zaman "Kaynakça" bölüm başlığı ekranda görünür
    Ve içindekiler listesi 3 bölümden oluşur

  @TG-APP-21
  Senaryo: PDF olan risalede indirme bağlantısı vardır, ses yoksa Sesli Dinle görünmez
    Eğer ki ziyaretçi "İhsan" risalesini açarsa
    O zaman okuyucuda PDF olarak indirme bağlantısı vardır
    Ve okuyucuda "Sesli Dinle" simgesi görünmez

  Senaryo: Okuyucuda ciddi erişilebilirlik sorunu yoktur
    Eğer ki ziyaretçi "İhsan" risalesini açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz
