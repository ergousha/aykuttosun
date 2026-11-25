# language: tr
@panel @whatsapp
Özellik: Zoom bağlantısının WhatsApp ile bireysel gönderimi
  Editör onaylı katılımcılara Zoom bağlantısını WhatsApp Business üzerinden kişiye özel mesajla gönderir. Mesajlar
  WhatsApp taklidine gider; taklit iletim durumlarını imzalı bildirimlerle geri yollar ve editör her katılımcının
  durumunu panelde izler.

  @TG-APP-17 @TG-APP-18
  Senaryo: Mesaj her alıcıya kendi bilgileriyle gider ve okunduğu görünür
    Diyelim ki etkinliğin "Ayşe Yılmaz" ve "Mehmet Demir" adlı iki onaylı katılımcısı var
    Ve editör bu etkinliğin WhatsApp gönderim ekranını açmıştır
    Eğer ki editör Zoom bağlantısını tüm onaylılara gönderirse
    O zaman Ayşe Yılmaz'a giden mesajda kendi adı, etkinlik adı, tarih, saat ve Zoom bağlantısı yer alır
    Ve listede iki katılımcının mesajı da "Okundu" olarak görünür
    Ve etkinlik özetinde 2 iletilen mesaj görünür

  @TG-APP-17 @TG-DB-08
  Senaryo: Sonradan onaylanan katılımcıya tekil gönderim
    Diyelim ki etkinliğin 3 onaylı katılımcısına Zoom bağlantısı gönderilmiş
    Ve editör 1 yeni başvuruyu onaylamış
    Ve editör bu etkinliğin WhatsApp gönderim ekranını açmıştır
    Eğer ki editör "Gönderilmeyenlere Gönder" işlemini başlatırsa
    O zaman yalnızca yeni katılımcıya 1 mesaj gönderilir
    Ve önceki 3 katılımcıya ikinci kez mesaj gitmez

  @TG-APP-18
  Senaryo: İletilemeyen mesaj hata nedeniyle görünür
    Diyelim ki "Mehmet Demir" adlı onaylı katılımcının numarası WhatsApp kullanmıyor
    Ve editör bu etkinliğin WhatsApp gönderim ekranını açmıştır
    Eğer ki editör Zoom bağlantısını tüm onaylılara gönderirse
    Ve editör katılımcı listesini "İletilemedi" durumuna göre süzerse
    O zaman Mehmet Demir'i "Numara WhatsApp kullanmıyor" nedeniyle görür
    Ve etkinlik özetinde 1 iletilemeyen kayıt görünür

  @TG-SEC-14
  Senaryo: Açık rızası olmayan katılımcıya mesaj gönderilmez
    Diyelim ki onaylı ama açık rızası olmayan "Fatma Kaya" adlı bir katılımcı var
    Ve editör bu etkinliğin WhatsApp gönderim ekranını açmıştır
    Eğer ki editör Zoom bağlantısını tüm onaylılara gönderirse
    O zaman gönderim bildiriminde "1 kişi açık rızası yok" bilgisini görür
    Ve Fatma Kaya'ya hiç mesaj gönderilmez
