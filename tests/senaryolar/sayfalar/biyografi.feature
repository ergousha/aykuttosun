# language: tr
@sayfalar
Özellik: Aykut Tosun biyografi sayfası
  Biyografinin unvan satırı, uzmanlık etiketleri, giriş paragrafı ve âyet kutusu panelde ayrı alanlar hâlinde
  düzenlenir ve eski adresinde (/aykut-tosun) yayınlanır.

  @ziyaretci
  Senaryo: Ziyaretçi biyografide unvanı, etiketleri ve âyet kutusunu görür
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi biyografi sayfasını açarsa
    O zaman "Eğitimci · Neyzen · Müzisyen · Araştırmacı · Mutasavvıf" unvan satırını görür
    Ve "Müzik Terapi" uzmanlık etiketini görür
    Ve "Zümer Sûresi, 39/9" kaynaklı âyet kutusunu görür

  @ziyaretci @TG-APP-21
  Senaryo: Ses dosyası yüklenmemiş biyografide Sesli Dinle oynatıcısı yoktur
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi biyografi sayfasını açarsa
    O zaman "Sesli Dinle" oynatıcısı görünmez

  @panel
  Senaryo: Editörün değiştirdiği giriş paragrafı sitede görünür
    Diyelim ki sabit sayfalar yayında ve bir editör panele giriş yapmış
    Eğer ki editör biyografinin giriş paragrafını "Aykut Tosun, ney ve irfan yolunda bir eğitimcidir." olarak değiştirip kaydederse
    O zaman ziyaretçi biyografi sayfasında "Aykut Tosun, ney ve irfan yolunda bir eğitimcidir." paragrafını görür
