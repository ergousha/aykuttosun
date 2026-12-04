# language: tr
@panel @uyelik
Özellik: Yönetim panelinde site üyelerinin listelenmesi
  Yönetici, yönetim panelindeki Kullanıcılar listesinde hem panel kullanıcılarını hem de normal site üyelerini
  birlikte görür; Etkinlikler menüsündeki Üyeler ekranından üye detaylarını inceler.

  @TG-APP-01 @TG-SEC-06
  Senaryo: Yönetici kullanıcılar listesinde normal site üyesini görür
    Diyelim ki panel yöneticisi ve "Zeynep Şahin" adlı bir site üyesi var
    Eğer ki yönetici panele girip kullanıcılar listesini açarsa
    O zaman kullanıcılar listesinde "Zeynep Şahin" adlı site üyesini görür
    Eğer ki yönetici etkinlik üyeleri listesini açarsa
    O zaman üyeler ekranında "Zeynep Şahin" kaydını görür
