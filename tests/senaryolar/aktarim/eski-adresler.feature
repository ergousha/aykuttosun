# language: tr
@ziyaretci @aktarim
Özellik: Eski sitenin adresleri aktarılan içeriği açar
  Eski sitenin bütün içeriği yeni veritabanına aktarıldıktan sonra, eski sitedeki bağlantılar (arama motorları,
  paylaşımlar, yer imleri) aynı içeriğe gider; eğik çizgiyle biten eski adresler yeni adrese yönlenir.

  Geçmiş:
    Diyelim ki eski sitenin verisi aktarılmış

  @TG-DB-12
  Senaryo: Eski risale adresi risalenin tam metnini bölümleriyle açar
    Eğer ki ziyaretçi eski sitedeki "/risale/ihsan/" adresini açarsa
    O zaman adres "/risale/ihsan" olur
    Ve "İhsan" risalesinin metnini 10 bölümlük içindekiler listesiyle görür

  @TG-DB-12
  Senaryo: Eski sitenin "#/" ile başlayan makale bağlantısı yeni adrese taşınır
    Eğer ki ziyaretçi eski sitedeki "/#/makale/kalplerin-anahtari-sukur" adresini açarsa
    O zaman adres "/makale/kalplerin-anahtari-sukur" olur
    Ve sayfada "Kalplerin Anahtarı: Şükür" başlığını görür

  @TG-DB-12
  Senaryo: Eski şiir adresi şiiri imzasıyla birlikte açar
    Eğer ki ziyaretçi eski sitedeki "/siir/edeb-ya-hu/" adresini açarsa
    O zaman adres "/siir/edeb-ya-hu" olur
    Ve şiirde "Ey tâlibim, edeb sana yol olsun," mısrasını görür

  @TG-DB-12
  Senaryo: Eski sözler sayfası aktarılan bütün sözleri gösterir
    Eğer ki ziyaretçi eski sitedeki "/sozler/" adresini açarsa
    O zaman aktarılan sözlerin hepsini görür

  @TG-DB-12
  Senaryo: Eski logo adresi kalıcı olarak yeni logo adresine yönlenir
    Eğer ki eski sitedeki "/logo/svg/aykut-tosun-yatay-altin-krem.svg" logosu istenirse
    O zaman kalıcı olarak "/brand/svg/aykut-tosun-yatay-altin-krem.svg" adresine yönlenir
