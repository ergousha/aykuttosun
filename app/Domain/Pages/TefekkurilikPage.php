<?php

declare(strict_types=1);

namespace App\Domain\Pages;

use App\Domain\Blocks\BlockType;

/**
 * Tefekkürîlik kök sistem sayfası (/tefekkurilik) ve varsayılan alt sekmelerinin (/tefekkurilik/{slug})
 * başlık, üstveri ve içerik blokları (K-ED-07, K-ED-12). PageSeeder, PageFactory ve mevcut veritabanı
 * migration'ları aynı kaynağı kullanır.
 */
final class TefekkurilikPage
{
    public const string SYMBOL_SLUG = 'tefekkuriligin-sembolu';

    public const string SCHOOL_SLUG = 'tefekkur-denizi-irfan-okulu';

    public const string LEGACY_ROOT_TITLE = 'Tefekkür Denizi İrfan Okulu';

    /**
     * Kök sistem sayfası (/tefekkurilik — 1. sekme: Tefekkürîlik).
     *
     * @return array{
     *     title: string,
     *     nav_label: string,
     *     subtitle: null,
     *     meta_title: string,
     *     meta_description: string,
     *     fields: null,
     *     body: list<array{type: string, data: array<string, mixed>}>
     * }
     */
    public static function defaults(): array
    {
        return [
            'title' => 'Tefekkürîlik',
            'nav_label' => 'Tefekkürîlik',
            'subtitle' => null,
            'meta_title' => 'Tefekkürîlik · Tefekkür Denizi İrfan Okulu',
            'meta_description' => 'Tefekkür Denizi İrfan Okulu ve Aykut Tosun’un rehberliğinde şekillenen Tefekkürîlik irfan yolu.',
            'fields' => null,
            'body' => self::body(),
        ];
    }

    /**
     * Varsayılan alt sekmeler (PageTemplate::TefekkurilikAlt):
     *   1. Tefekkürîliğin Sembolü (boş gövdeli, yayında)
     *   2. Tefekkür Denizi İrfân Okulu (Okulumuz metni, yayında)
     *
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     nav_label: string,
     *     subtitle: null,
     *     meta_title: string,
     *     meta_description: string,
     *     sort_order: int,
     *     fields: null,
     *     body: list<array{type: string, data: array<string, mixed>}>
     * }>
     */
    public static function subPages(): array
    {
        return [
            [
                'slug' => self::SYMBOL_SLUG,
                'title' => 'Tefekkürîliğin Sembolü',
                'nav_label' => 'Tefekkürîliğin Sembolü',
                'subtitle' => null,
                'meta_title' => 'Tefekkürîliğin Sembolü · Tefekkürîlik',
                'meta_description' => 'Tefekkürîliğin sembolü ve irfanî mânâsı.',
                'sort_order' => 10,
                'fields' => null,
                'body' => [],
            ],
            [
                'slug' => self::SCHOOL_SLUG,
                'title' => 'Tefekkür Denizi İrfân Okulu',
                'nav_label' => 'Tefekkür Denizi İrfân Okulu',
                'subtitle' => null,
                'meta_title' => 'Tefekkür Denizi İrfân Okulu · Tefekkürîlik',
                'meta_description' => 'Tefekkür Denizi İrfân Okulu, Aykut Tosun’un sohbetleri ve rehberliği etrafında vücut bulmuş bir irfan mektebidir.',
                'sort_order' => 20,
                'fields' => null,
                'body' => self::schoolBody(),
            ],
        ];
    }

    /**
     * Kök Tefekkürîlik sekmesinin paragrafları.
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function body(): array
    {
        return [
            [
                'type' => BlockType::Paragraph->value,
                'data' => [
                    'text' => 'Tefekkürîlik, Aykut Tosun’un rehberliğinde şekillenen bu irfan yolunun adıdır. Yola gönül veren kimseye Tefekkürî denir. Tefekkürî için tefekkür, Allah’ın âyetleri üzerinde düşünürken kendi hayatını da onların hitabına açmaktır. Kul, kendisine verilen ömrü, kabiliyeti ve imkânı böyle bir nazarla seyrettikçe, bunların her birinde kendisine düşen bir kulluk vazifesi sezer. Bildiği bir şey varsa onu kimin hayrına kullanacağını, sözü dinleniyorsa kimin hakkını gözeteceğini, bir gönülde kendisine yer verilmişse o yakınlığın emanetini nasıl taşıyacağını düşünür.',
                ],
            ],
            [
                'type' => BlockType::Paragraph->value,
                'data' => [
                    'text' => 'Bu yolda en ince terbiyelerden biri, insanın kendi iyiliği hakkındaki kanaatini de hesaba katabilmesidir. Bazen bir kul, yaptığı hizmette ne beklediğini ancak kendisine teşekkür edilmediği gün anlar. İçinde beliren kırgınlık, niyetinde kendisinin bile görmediği bir yeri açığa çıkarır. O vakit duası daha sahici bir yerden yükselir. Ertesi gün aynı insanın bir ihtiyacı olduğunda, dün beklediği teşekkürü bugün onun önüne koymadan yardımına varabilirse, gönlünde fark ettiği şeyi ahlâkında işlemeye başlamış demektir. Tefekkürîlikte nefsini bilmenin kıymeti, insana böyle bir tevbe ve yeniden başlama imkânı vermesindedir.',
                ],
            ],
            [
                'type' => BlockType::Paragraph->value,
                'data' => [
                    'text' => 'Yolumuzun gönülde beslemek istediği muhabbetin ölçüsü, en yakınımızdakine kadar uzanan bu inceliktir. Bir ömür sohbet dinleyen insanın sesinde evladı biraz daha şefkat, komşusu biraz daha emniyet, kendisine derdini açan biri biraz daha anlayış bulabilsin isteriz. Niyazımız odur ki Rabbimiz, bize bir hakikati söylemek nasip olduğunda onu yaşamayı, bir gönül bize emanet edildiğinde onun hukukunu gözetmeyi, bir hizmet elimizden geldiğinde onu ihlâsla yerine getirmeyi de nasip eylesin.',
                ],
            ],
        ];
    }

    /**
     * "Tefekkür Denizi İrfân Okulu" alt sekmesinin paragrafları (önceki "Okulumuz" bölümü).
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function schoolBody(): array
    {
        return [
            [
                'type' => BlockType::Paragraph->value,
                'data' => [
                    'text' => 'Tefekkür Denizi İrfan Okulu, Aykut Tosun’un sohbetleri ve rehberliği etrafında vücut bulmuş bir irfan mektebidir. Okulumuzun gayesi, Kur’ân-ı Kerîm ve Resûlullah’ın sünneti ışığında insanın Rabbine karşı kulluğunda derinleşmesine, nefsini tanımasına ve gönlünde taşıdığı imanın gündelik hayatında güzel ahlâk olarak karşılık bulmasına vesile olmaktır.',
                ],
            ],
            [
                'type' => BlockType::Paragraph->value,
                'data' => [
                    'text' => 'Yolumuzda sohbetin hususi bir yeri vardır. İnsan kendi hâlini çoğu zaman alıştığı yerden görür. Yıllardır açık sözlülük diye bildiği bir huyun, en yakınındakileri incittiğini fark etmeyebilir. Sohbette işittiği bir söz, kimsenin adı anılmadan, ona dün evinde söylediği bir cümleyi hatırlatır. Mecliste bunun üzerinde konuşulmasa da o söz onunla beraber eve döner. Belki ilk defa, kendisini anlatmaya koyulmadan evvel incittiği kişiyi dinler. Rehberliğin insanın ömrüne dokunduğu yerlerden biri burasıdır. Vaktinde işitilen bir sözün mânâsı, bazen yıllar sonra kulun atmaya cesaret ettiği bir adımda açılır.',
                ],
            ],
            [
                'type' => BlockType::Paragraph->value,
                'data' => [
                    'text' => 'Okulumuzda bu terbiye sohbet ve derslerle, zikir ve tefekkürle, eserler ve hizmetlerle sürer. Sohbet gönülde bir sual uyandırır, ders o sualin izini ilimle sürmeye imkân verir. Zikir, insanı günün dağınıklığı içinden Rabbini anmaya çağırır. Hizmet ise öğrendiğimiz edebi insanlarla beraberken yaşamamıza vesile olur. Bir vazifeyi üstlendiğimizde sözümüze ne kadar sadık olduğumuzu, bir başkasının emeği öne çıktığında onun sevincine ne kadar içten katılabildiğimizi görürüz. Böylece mektebimizde öğrenilenin bir ucu daima hayata uzanır. Talebelik, insanın yalnız kaldığı vakitte de, ailesinin sofrasında da, kendisinden yardım uman birinin karşısında da devam eder.',
                ],
            ],
        ];
    }

    /**
     * Sekmelere bölünmeden önceki tek sayfalık birleşik Tefekkürîlik gövdesi (migration veri koruma karşılaştırması için).
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function legacyBody(): array
    {
        return [
            [
                'type' => BlockType::Heading->value,
                'data' => ['level' => 2, 'text' => 'Okulumuz'],
            ],
            ...self::schoolBody(),
            [
                'type' => BlockType::Heading->value,
                'data' => ['level' => 2, 'text' => 'Tefekkürîlik'],
            ],
            ...self::body(),
        ];
    }
}
