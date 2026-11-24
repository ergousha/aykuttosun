# language: tr
@sohbet @TG-APP-13
Özellik: Podcastler sayfası
  Spotify veya Apple Podcasts bağlantısı girilen sohbet serisi, ikinci kez veri girmeye gerek kalmadan Podcastler
  sayfasında listelenir; bağlantılar kaldırılınca sayfadan kendiliğinden çıkar.

  @ziyaretci
  Senaryo: Podcast bağlantısı olan seri Podcastler sayfasında kendiliğinden listelenir
    Diyelim ki Spotify bağlantısı olan yayında bir sohbet serisi var
    Ve podcast bağlantısı olmayan yayında bir sohbet serisi var
    Eğer ki ziyaretçi podcastler sayfasını açarsa
    O zaman Spotify bağlantılı seriyi dinleme bağlantısıyla görür
    Fakat podcast bağlantısı olmayan seriyi görmez

  @panel @TG-APP-24
  Senaryo: Podcast bağlantıları kaldırılan seri Podcastler sayfasından çıkar
    Diyelim ki Spotify ve Apple Podcasts bağlantısı olan yayında bir sohbet serisi var
    Ve editör yönetim paneline giriş yapmıştır
    Eğer ki editör serinin podcast bağlantılarını silip kaydederse
    O zaman ziyaretçi seriyi Podcastler sayfasında artık görmez
