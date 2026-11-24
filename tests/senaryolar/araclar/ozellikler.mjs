// .feature dosyalarını okuyan ortak yardımcılar (gherkin-denetimi.mjs, senaryo-say.mjs).
import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { AstBuilder, GherkinClassicTokenMatcher, Parser, compile } from '@cucumber/gherkin';
import { IdGenerator } from '@cucumber/messages';

export const KOK = 'tests/senaryolar';

/** tests/senaryolar altındaki tüm .feature dosyaları (depo köküne göre yollar, sıralı). */
export function ozellikDosyalari(kok = KOK) {
    const dosyalar = [];
    const gez = (dizin) => {
        for (const girdi of readdirSync(dizin, { withFileTypes: true })) {
            const yol = join(dizin, girdi.name);

            if (girdi.isDirectory() && girdi.name !== 'sonuclar' && girdi.name !== 'node_modules') {
                gez(yol);
            } else if (girdi.isFile() && girdi.name.endsWith('.feature')) {
                dosyalar.push(relative(process.cwd(), yol));
            }
        }
    };

    gez(kok);

    return dosyalar.sort();
}

/**
 * Dosyayı ayrıştırır. Hata varsa { hata } döner; yoksa { belge, pickles, metin }.
 * Varsayılan dil Türkçedir; dosyanın `# language:` satırı yine de geçerlidir.
 */
export function ayristir(dosya) {
    const metin = readFileSync(dosya, 'utf8');
    const yeniKimlik = IdGenerator.incrementing();

    try {
        const belge = new Parser(new AstBuilder(yeniKimlik), new GherkinClassicTokenMatcher('tr')).parse(metin);
        const pickles = compile(belge, dosya, yeniKimlik);

        return { metin, belge, pickles };
    } catch (hata) {
        return { metin, hata };
    }
}
