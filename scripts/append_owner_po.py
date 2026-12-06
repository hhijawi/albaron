#!/usr/bin/env python3
"""Append owner-content home-page strings to the Arabic .po (idempotent)."""
import io, os

PO = os.path.join(os.path.dirname(__file__), 'translations', 'albaron.ar.po')

# msgid -> msgstr. Skips any msgid already present in the file.
PAIRS = {
    "Bethlehem · Palestine": "بيت لحم · فلسطين",
    "From Our Roots to the World": "من جذورنا إلى العالم",
    "We carry the authenticity of the land and present it with the quality it deserves.":
        "نحمل أصالة الأرض ونقدّمها بجودة تليق بها.",
    "From the Quarries of Palestine to the World": "من محاجر فلسطين إلى العالم",
    "Al-Baron for Stone & Marble is a Palestinian company specialised in quarrying, manufacturing, supplying and exporting Palestinian stone, built on deep experience and specialised know-how in the stone industry.":
        "شركة البارون للحجر والرخام هي شركة فلسطينية متخصصة في استخراج وتصنيع وتوريد وتصدير الحجر الفلسطيني، تستند إلى خبرة عريقة ومعرفة متخصصة في صناعة الحجر.",
    "The company owns its own quarries, from which it extracts the finest raw stone, running a fully integrated chain that begins with extraction, moves through manufacturing and finishing with the latest technology, and reaches supply and export to local and international markets around the world.":
        "تمتلك الشركة محاجرها الخاصة التي تستخرج منها أجود أنواع الحجر الخام، لتدير من خلالها سلسلة متكاملة تبدأ من استخراج الحجر، مرورًا بالتصنيع والتشطيب وفق أحدث التقنيات، وصولًا إلى توريده وتصديره إلى الأسواق المحلية والدولية حول العالم.",
    "At Al-Baron we combine the authenticity of Palestinian stone with experience, precision manufacturing and modern technology to deliver high-standard stone products that meet the needs of projects and clients across diverse markets.":
        "نجمع في البارون بين أصالة الحجر الفلسطيني، الخبرة، دقة التصنيع، والتكنولوجيا الحديثة لنقدم منتجات حجرية بمعايير عالية تلبي احتياجات المشاريع والعملاء في مختلف الأسواق.",
    "From the quarries of Palestine to the world, we craft from stone a legacy of global quality.":
        "من محاجر فلسطين إلى العالم، نصنع من الحجر إرثًا بجودة عالمية.",
    "What Sets Us Apart": "ما يميزنا",
    "Integrated from quarry to global markets": "تكامل من المحجر إلى الأسواق العالمية",
    "Integration that begins at the quarry and ends in global markets. We guarantee the quality of the raw material and every manufacturing stage, and offer diverse solutions that combine the authenticity of Palestinian stone, precision manufacturing, a variety of finishes, and commitment to our clients’ needs.":
        "تكامل يبدأ من المحجر وينتهي في الأسواق العالمية. نضمن جودة الخام ومراحل التصنيع، ونقدم حلولًا متنوعة تجمع بين أصالة الحجر الفلسطيني، دقة التصنيع، تنوع التشطيبات، والالتزام باحتياجات العملاء.",
    "Our Services": "خدماتنا",
    "Extraction and supply of raw stone, stone cutting and manufacturing, custom finishes and sizes on request, order preparation and packing, and supply and export to local and international markets.":
        "استخراج وتوريد الحجر الخام، قص وتصنيع الحجر، تنفيذ التشطيبات والمقاسات حسب الطلب، تجهيز الطلبات والتعبئة، والتوريد والتصدير للأسواق المحلية والدولية.",
    "Our Products & Finishes": "منتجاتنا وتشطيباتنا",
    "We offer Palestinian stone in a wide range of finishes, including: Brushed, Bush-hammered, Pecked, Polished, Honed, Tabzeh and Matabba, with the ability to produce the sizes and specifications required for different projects.":
        "نقدم الحجر الفلسطيني بمجموعة متنوعة من التشطيبات، تشمل: فرشاية، تلطيش، مسمسم، مجلي، مط، طبزة، ومطبة، مع إمكانية تنفيذ المقاسات والمواصفات المطلوبة للمشاريع المختلفة.",
    "Quality · Experience · Innovation · Commitment · Sustainability · Partnership":
        "الجودة · الخبرة · الابتكار · الالتزام · الاستدامة · الشراكة",
    "Stone sourced from Beit Fajjar — the quarries and factory are owned by Al-Baron.":
        "مصدر الحجر من بيت فجار — المحاجر والمصنع مملوكان لشركة البارون.",
    "Quality we control, from the source to the world": "جودة نتحكم بها من المصدر إلى العالم",
    "From the Quarry to the World": "من المحجر إلى العالم",
    "At Al-Baron we control every step to guarantee product quality from the source until it reaches the client. Our journey begins with selecting and extracting the finest stone from our own quarries, then moves to cutting, manufacturing and finishing with the latest technology, according to the required specifications and sizes. Each product then undergoes careful inspection to ensure quality, before it is prepared and packed with care to reach our clients in the best condition, whether in local or global markets.":
        "في البارون نتحكم بكل خطوة لنضمن جودة المنتج من المصدر وحتى وصوله إلى العميل. تبدأ رحلتنا باختيار واستخراج أجود أنواع الحجر من محاجرنا الخاصة، ثم ننتقل إلى القص والتصنيع والتشطيب بأحدث التقنيات، وفق المواصفات والمقاسات المطلوبة. بعد ذلك يخضع كل منتج إلى فحص دقيق لضمان الجودة، قبل تجهيزه وتغليفه بعناية ليصل إلى عملائنا في أفضل حالة، سواء في الأسواق المحلية أو العالمية.",
    "Quality we control from the source, and trust that reaches the world.":
        "جودة نتحكم بها من المصدر، وثقة تصل إلى العالم.",
    "Solutions Tailored to Your Needs": "حلول مصممة حسب احتياجاتك",
    "At Al-Baron we employ the latest stone cutting, manufacturing and finishing technologies and equipment to turn our clients’ needs into precise, distinctive products. We provide custom sizes, finishes and details on request, giving engineers, designers and clients greater flexibility to carry out different projects, while preparing products to meet supply requirements and global markets.":
        "في البارون نوظف أحدث تقنيات ومعدات قص وتصنيع وتشطيب الحجر لنحوّل احتياجات عملائنا إلى منتجات دقيقة ومميزة. نوفر مقاسات وتشطيبات وتفاصيل خاصة حسب الطلب، بما يمنح المهندسين والمصممين والعملاء مرونة أكبر في تنفيذ مختلف المشاريع، مع تجهيز المنتجات وفق متطلبات التوريد والأسواق العالمية.",
    "From concept to finished product… we shape stone the way your project demands.":
        "من الفكرة إلى المنتج النهائي… نصنع الحجر كما يتطلب مشروعك.",
    "Capacity that Matches Your Ambition": "قدرة تلبي طموح مشاريعك",
    "Thanks to an integrated manufacturing system, Al-Baron has a flexible production capacity that keeps pace with different order and project sizes, with speed of execution, precision in detail and consistency in quality.":
        "بفضل منظومة التصنيع المتكاملة، تتمتع البارون بقدرة إنتاجية مرنة تواكب مختلف أحجام الطلبات والمشاريع، مع سرعة في التنفيذ ودقة في التفاصيل وثبات في الجودة.",
    "From order to delivery… efficiency, flexibility and quality at every step.":
        "من الطلب إلى التوريد… كفاءة، مرونة، وجودة في كل خطوة.",
    "World-Class Quality": "جودة بمعايير عالمية",
    "At Al-Baron we place quality at the heart of every stage, from selecting the raw stone to the final product. We work to a certified ISO 9001 quality management system, alongside the Palestinian Quality Certificate, applying precise inspection and quality-control procedures to ensure products conform to the required specifications.":
        "في البارون نضع الجودة في صميم كل مرحلة، من اختيار الحجر الخام وحتى المنتج النهائي. نعمل وفق نظام إدارة جودة معتمد ISO 9001، إلى جانب شهادة الجودة الفلسطينية، مع تطبيق إجراءات دقيقة للفحص وضبط الجودة لضمان مطابقة المنتجات للمواصفات المطلوبة.",
    "Palestinian quality with global trust, and precision in every piece.":
        "جودة فلسطينية بثقة عالمية، ودقة نضعها في كل قطعة.",
    "ISO 9001 Quality Management": "نظام إدارة الجودة ISO 9001",
    "Palestinian Quality Certificate": "شهادة الجودة الفلسطينية",
    "Jordan · Qatar · Kuwait · Iraq · UAE": "الأردن · قطر · الكويت · العراق · الإمارات",
}


def po_escape(s: str) -> str:
    return s.replace('\\', '\\\\').replace('"', '\\"')


def main() -> None:
    with io.open(PO, 'r', encoding='utf-8') as f:
        existing = f.read()

    added = 0
    out = []
    for msgid, msgstr in PAIRS.items():
        needle = 'msgid "%s"' % po_escape(msgid)
        if needle + '\n' in existing or ('\n' + needle + '\n') in existing:
            continue
        out.append('msgid "%s"' % po_escape(msgid))
        out.append('msgstr "%s"' % po_escape(msgstr))
        out.append('')
        added += 1

    if added:
        with io.open(PO, 'a', encoding='utf-8') as f:
            f.write('\n')
            f.write('\n'.join(out))
        print('Appended %d entries.' % added)
    else:
        print('Nothing to append; all present.')


if __name__ == '__main__':
    main()
