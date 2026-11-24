// ESLint kuralı: Cypress öğeleri YALNIZCA data-test özniteliğiyle seçer (TG-TST-04).
//
// Seçici alan komutlarının (get, find, filter, closest …) ilk argümanı şunlardan biri olmalıdır:
//   - '[data-test="ad"]' biçiminde seçiciler (iç içe veya :visible gibi jQuery durum süzgeçleriyle)
//   - dataTest('ad') yardımcısının sonucu ya da cy.dt('ad') komutu
//   - cy.get('@takma-ad')
//   - yalnızca durum süzgeci: .filter(':visible')
// cy.contains('metin') tek argümanla içerik aramasıdır ve serbesttir; seçici argümanı varsa o da denetlenir.

const SECICI_KOMUTLARI = new Set([
    'get',
    'find',
    'filter',
    'not',
    'closest',
    'children',
    'parents',
    'parentsUntil',
    'siblings',
    'next',
    'nextAll',
    'prev',
    'prevAll',
    'within',
    'contains',
]);

const DURUMLAR = ['visible', 'hidden', 'checked', 'disabled', 'enabled', 'focus', 'first', 'last', 'selected'];
const DATA_TEST = String.raw`\[data-test(?:[~^$*|]?=(?:"[^"]*"|'[^']*'|[\w-]+))?\]`;
const DURUM = String.raw`:(?:${DURUMLAR.join('|')})`;
const PARCA = String.raw`(?:${DATA_TEST}(?:${DURUM})*|(?:${DURUM})+)`;
const SECICI = new RegExp(String.raw`^\s*${PARCA}(?:\s*[>+~]?\s*${PARCA})*\s*$`);

function statikMetin(dugum) {
    if (dugum.type === 'Literal' && typeof dugum.value === 'string') {
        return dugum.value;
    }

    if (dugum.type === 'TemplateLiteral') {
        // İfadeler data-test değerinin içinde olmalı: `[data-test="${ad}"]`
        return dugum.quasis.map((parca) => parca.value.cooked).join('x');
    }

    return null;
}

function izinliMi(komut, arguman, argumanSayisi) {
    if (
        arguman.type === 'CallExpression' &&
        arguman.callee.type === 'Identifier' &&
        arguman.callee.name === 'dataTest'
    ) {
        return true;
    }

    const metin = statikMetin(arguman);

    if (metin === null) {
        // Değişkenle içerik araması: cy.contains(metin)
        return komut === 'contains' && argumanSayisi === 1;
    }

    if (komut === 'contains' && argumanSayisi === 1) {
        return true;
    }

    if (komut === 'get' && /^@[\w-]+$/.test(metin)) {
        return true;
    }

    return SECICI.test(metin);
}

const dataTestSecici = {
    meta: {
        type: 'problem',
        docs: { description: 'Cypress seçicileri yalnızca data-test özniteliğini kullanır (TG-TST-04).' },
        schema: [],
        messages: {
            secici: 'Cypress öğeleri yalnızca data-test ile seçer (TG-TST-04): cy.dt("ad") veya \'[data-test="ad"]\' kullanın.',
            xpath: 'XPath kullanılmaz; öğeleri data-test ile seçin (TG-TST-04).',
        },
    },
    create(context) {
        return {
            CallExpression(dugum) {
                if (dugum.callee.type !== 'MemberExpression' || dugum.callee.property.type !== 'Identifier') {
                    return;
                }

                const komut = dugum.callee.property.name;

                if (komut === 'xpath') {
                    context.report({ node: dugum, messageId: 'xpath' });

                    return;
                }

                if (!SECICI_KOMUTLARI.has(komut) || dugum.arguments.length === 0) {
                    return;
                }

                const ilk = dugum.arguments[0];

                // .within(() => …) ve .filter((i, el) => …) gibi geri çağırmalı kullanımlar seçici değildir.
                if (
                    ilk.type === 'ArrowFunctionExpression' ||
                    ilk.type === 'FunctionExpression' ||
                    ilk.type === 'ObjectExpression'
                ) {
                    return;
                }

                if (!izinliMi(komut, ilk, dugum.arguments.length)) {
                    context.report({ node: ilk, messageId: 'secici' });
                }
            },
        };
    },
};

export default { rules: { 'data-test-secici': dataTestSecici } };
