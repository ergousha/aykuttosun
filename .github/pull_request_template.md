<!--
PR başlığı ve commit mesajları Conventional Commits biçiminde olmalıdır (TG-GIT-05), ör. "feat(etkinlik): başvuru formu".
Birleştirme rebase merge ile yapılır.
-->

## Ne ve neden

<!-- Değişikliğin özeti ve gerekçesi. İlgili iş gereksinimi (İG) bölümü varsa belirtin. -->

## Karşılanan TG kimlikleri

<!-- Ör. TG-APP-14, TG-SEC-07. Yoksa "yok". -->

-

## Eklenen testler

<!--
Her TG kimliği en az bir testte geçer (TG-TST-01): Pest'te ->group('TG-…'), senaryoda @TG-… etiketi.
Hata düzeltmesiyse hatayı yeniden üreten test zorunludur (TG-TST-10).
-->

- [ ] Unit / komponent (Pest):
- [ ] Senaryo (tests/senaryolar/…):

## Migration var mı?

- [ ] Hayır
- [ ] Evet — geriye uyumlu (önce ekle, sonra kaldır; TG-DB-02), `down()` yazıldı (TG-DB-03)

## Geri alma notu

<!--
Bu PR geri alınırsa (revert PR veya önceki etiketle deploy) ne olur? Veri veya şema etkisi, elle yapılacak adım,
ayar/.env değişikliği varsa yazın. Migration'lar geri alınmaz (TG §10.3).
-->
