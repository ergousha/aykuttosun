# language: tr
@sayfalar
Özellik: İletişim sayfası
  İletişim sayfası iki sütunludur: Tefekkür Denizi İrfan Okulu ve Aykut Tosun. Kanallar Site › İletişim
  Kanalları ekranındaki kayıtlardan gelir; sayfada tekrar girilmez.

  @ziyaretci
  Senaryo: İletişim sayfası okulun ve Aykut Tosun'un kanallarını ayrı sütunlarda gösterir
    Diyelim ki sabit sayfalar yayında
    Eğer ki ziyaretçi iletişim sayfasını açarsa
    O zaman okul sütununda "okul@ornek.test" kanalını görür
    Ve Aykut Tosun sütununda "@ornekyazar" kanalını görür

  @ziyaretci
  Senaryo: Yeni eklenen kanal Aykut Tosun sütununda görünür
    Diyelim ki sabit sayfalar yayında ve Aykut Tosun için "Telegram" kanalı yeni eklenmiş
    Eğer ki ziyaretçi iletişim sayfasını açarsa
    O zaman Aykut Tosun sütununda "Telegram" kanalını görür
    Fakat okul sütununda "Telegram" kanalı yer almaz
