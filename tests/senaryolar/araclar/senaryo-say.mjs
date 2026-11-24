// Etiket ifadesine uyan senaryo sayısını yazar (bin/senaryo, uyan senaryo yoksa o görünümü atlamak için).
// Kullanım: node tests/senaryolar/araclar/senaryo-say.mjs "@ziyaretci and not @wip"
import parseTagExpression from '@cucumber/tag-expressions';
import { ayristir, ozellikDosyalari } from './ozellikler.mjs';

const ifade = parseTagExpression(process.argv[2] ?? '');
let sayi = 0;

for (const dosya of ozellikDosyalari()) {
    const { pickles = [] } = ayristir(dosya);
    sayi += pickles.filter((pickle) => ifade.evaluate(pickle.tags.map((etiket) => etiket.name))).length;
}

console.log(sayi);
