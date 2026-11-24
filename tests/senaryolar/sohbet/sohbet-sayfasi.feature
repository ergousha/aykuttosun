# language: tr
@ziyaretci @sohbet
Özellik: Sohbet serisi sayfası
  Oynatma listesi tanımlı seride gömülü oynatıcı vardır; YouTube oynatıcısı ziyaretçi dokunana kadar yüklenmez ve
  gizlilik kipinde açılır. Listesi olmayan seride YouTube kanalına yönlendiren bilgi kartı görünür.

  Senaryo: Oynatma listesi olan seride oynatıcı dokununca açılır
    Diyelim ki oynatma listesi olan yayında bir sohbet serisi var
    Eğer ki ziyaretçi serinin sayfasını açarsa
    O zaman oynatma listesinin yer tutucusunu görür
    Ve sayfa YouTube'a henüz hiçbir istek göndermemiştir
    Eğer ki ziyaretçi oynatıcıya dokunursa
    O zaman oynatma listesi gizlilik kipindeki YouTube oynatıcısında açılır

  Senaryo: Oynatma listesi olmayan seride bilgi kartı görünür
    Diyelim ki oynatma listesi olmayan yayında bir sohbet serisi var
    Eğer ki ziyaretçi serinin sayfasını açarsa
    O zaman YouTube kanalına yönlendiren bilgi kartını görür
    Ve sayfada gömülü oynatıcı yoktur

  @TG-APP-02
  Senaryo: Taslaktaki seri ziyaretçiye görünmez
    Diyelim ki oynatma listesi olan yayında bir sohbet serisi var
    Ve taslak durumunda bir sohbet serisi var
    Eğer ki ziyaretçi sohbetler sayfasını açarsa
    O zaman yayındaki seriyi listede görür
    Fakat taslaktaki seriyi listede görmez
    Ve taslaktaki serinin sayfası bulunamaz

  Senaryo: Sohbet sayfasında ciddi erişilebilirlik sorunu yoktur
    Diyelim ki oynatma listesi olan yayında bir sohbet serisi var
    Eğer ki ziyaretçi serinin sayfasını açarsa
    O zaman sayfada ciddi bir erişilebilirlik sorunu bulunmaz
