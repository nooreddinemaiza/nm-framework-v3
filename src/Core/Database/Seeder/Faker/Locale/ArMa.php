<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Faker\Locale;

use Core\Database\Seeder\Faker\Randomizer;

/**
 * Locale arabe (Maroc). Les données sont en écriture arabe ; les noms propres
 * sont associés à leur transcription latine usuelle, utilisée par ascii()
 * pour fabriquer des e-mails, pseudos et slugs valides.
 */
final class ArMa implements LocaleInterface
{
    /** @var array<string,string> arabe => transcription latine */
    private const FIRST_MALE = [
        'محمد' => 'mohamed', 'أحمد' => 'ahmed', 'يوسف' => 'youssef', 'عمر' => 'omar',
        'أمين' => 'amine', 'ياسين' => 'yassine', 'رشيد' => 'rachid', 'كريم' => 'karim',
        'حمزة' => 'hamza', 'سعيد' => 'said', 'عبد الله' => 'abdellah', 'مصطفى' => 'mustapha',
        'خالد' => 'khalid', 'إدريس' => 'driss', 'هشام' => 'hicham', 'طارق' => 'tarik',
        'سمير' => 'samir', 'أيوب' => 'ayoub', 'زكرياء' => 'zakaria', 'عثمان' => 'othmane',
        'بدر' => 'badr', 'حسن' => 'hassan', 'عبد الرحمان' => 'abderrahmane', 'أنس' => 'anas',
    ];

    /** @var array<string,string> */
    private const FIRST_FEMALE = [
        'فاطمة' => 'fatima', 'خديجة' => 'khadija', 'عائشة' => 'aicha', 'مريم' => 'meryem',
        'أمينة' => 'amina', 'سلمى' => 'salma', 'نادية' => 'nadia', 'ليلى' => 'leila',
        'زينب' => 'zineb', 'سارة' => 'sara', 'هند' => 'hind', 'إيمان' => 'imane',
        'سناء' => 'sanae', 'كوثر' => 'kawtar', 'حنان' => 'hanane', 'رجاء' => 'rajae',
        'سعاد' => 'souad', 'نجاة' => 'najat', 'بشرى' => 'bouchra', 'وفاء' => 'wafae',
        'ياسمين' => 'yasmine', 'حفصة' => 'hafsa', 'ملاك' => 'malak', 'غيثة' => 'ghita',
    ];

    /** @var array<string,string> */
    private const LAST = [
        'العلوي' => 'alaoui', 'بنعمر' => 'benomar', 'الإدريسي' => 'idrissi', 'الفاسي' => 'fassi',
        'بنجلون' => 'benjelloun', 'التازي' => 'tazi', 'الحسني' => 'hassani', 'المنصوري' => 'mansouri',
        'السعدي' => 'saadi', 'الأنصاري' => 'ansari', 'بوزيد' => 'bouzid', 'الشرقاوي' => 'charkaoui',
        'العمراني' => 'amrani', 'لحلو' => 'lahlou', 'الكتاني' => 'kettani', 'بناني' => 'bennani',
        'بنسعيد' => 'bensaid', 'الوزاني' => 'ouazzani', 'الراوي' => 'raoui', 'بلحاج' => 'belhaj',
        'الصالحي' => 'salhi', 'القادري' => 'kadiri', 'الطاهري' => 'tahiri', 'المرابط' => 'mrabet',
    ];

    private const CITIES = [
        'الدار البيضاء', 'الرباط', 'مراكش', 'فاس', 'طنجة', 'أكادير', 'مكناس', 'وجدة', 'تطوان',
        'القنيطرة', 'تمارة', 'سلا', 'الجديدة', 'آسفي', 'بني ملال', 'خريبكة', 'الناظور', 'تازة',
        'العيون', 'الحسيمة', 'المحمدية', 'برشيد', 'سطات', 'الصويرة',
    ];

    private const STREET_NAMES = [
        'محمد الخامس', 'الحسن الثاني', 'الزرقطوني', 'الجيش الملكي', 'المسيرة الخضراء',
        'عبد المومن', 'ابن سينا', 'ابن خلدون', 'الأطلس', 'الفداء',
    ];

    private const COMPANY_PREFIXES = ['شركة', 'مجموعة', 'مؤسسة'];

    /** Noms masculins / féminins (une seule forme par nom, accord géré ci-dessous). */
    private const NOUNS_MASC = ['مشروع', 'منتج', 'موقع', 'برنامج', 'حل', 'فريق', 'مكتب', 'سوق', 'عمل', 'طريق'];
    private const NOUNS_FEM = ['خدمة', 'شركة', 'فكرة', 'مدينة', 'تجربة', 'مؤسسة', 'مبادرة', 'منصة', 'خطة', 'حديقة'];

    /** Adjectifs : mêmes indices en masculin et en féminin (accord avec le nom). */
    private const ADJ_MASC = ['جديد', 'سريع', 'مفيد', 'جميل', 'كبير', 'صغير', 'بسيط', 'مهم', 'ناجح', 'قوي'];
    private const ADJ_FEM = ['جديدة', 'سريعة', 'مفيدة', 'جميلة', 'كبيرة', 'صغيرة', 'بسيطة', 'مهمة', 'ناجحة', 'قوية'];

    /** Table de repli lettre par lettre pour les mots hors dictionnaire. */
    private const LETTERS = [
        'ا' => 'a', 'أ' => 'a', 'إ' => 'i', 'آ' => 'a', 'ب' => 'b', 'ت' => 't', 'ث' => 'th',
        'ج' => 'j', 'ح' => 'h', 'خ' => 'kh', 'د' => 'd', 'ذ' => 'dh', 'ر' => 'r', 'ز' => 'z',
        'س' => 's', 'ش' => 'ch', 'ص' => 's', 'ض' => 'd', 'ط' => 't', 'ظ' => 'z', 'ع' => 'a',
        'غ' => 'gh', 'ف' => 'f', 'ق' => 'q', 'ك' => 'k', 'ل' => 'l', 'م' => 'm', 'ن' => 'n',
        'ه' => 'h', 'و' => 'w', 'ي' => 'y', 'ى' => 'a', 'ة' => 'a', 'ء' => '', 'ؤ' => 'w',
        'ئ' => 'y',
    ];

    public function code(): string
    {
        return 'ar_MA';
    }

    public function language(): string
    {
        return 'ar';
    }

    public function country(): string
    {
        return 'المغرب';
    }

    public function currency(): string
    {
        return 'MAD';
    }

    public function firstName(Randomizer $random, ?string $gender = null): string
    {
        $gender ??= $random->pick(['male', 'female']);

        return $random->pick(array_keys($gender === 'female' ? self::FIRST_FEMALE : self::FIRST_MALE));
    }

    public function lastName(Randomizer $random): string
    {
        return $random->pick(array_keys(self::LAST));
    }

    public function city(Randomizer $random): string
    {
        return $random->pick(self::CITIES);
    }

    public function street(Randomizer $random): string
    {
        return 'رقم ' . $random->int(1, 150) . ' شارع ' . $random->pick(self::STREET_NAMES);
    }

    public function postalCode(Randomizer $random): string
    {
        return $random->digits(5);
    }

    public function phone(Randomizer $random): string
    {
        return '0' . $random->pick([6, 7]) . ' ' . implode(' ', [
            $random->digits(2), $random->digits(2), $random->digits(2), $random->digits(2),
        ]);
    }

    public function company(Randomizer $random): string
    {
        return $random->pick(self::COMPANY_PREFIXES) . ' ' . $this->lastName($random);
    }

    public function phrase(Randomizer $random, int $words = 2): string
    {
        $feminine = $random->chance(0.5);
        $nouns = $feminine ? self::NOUNS_FEM : self::NOUNS_MASC;
        $adjectives = $feminine ? self::ADJ_FEM : self::ADJ_MASC;

        $noun = $random->pick($nouns);
        $first = $random->int(0, count($adjectives) - 1);

        if ($words < 3) {
            return $noun . ' ' . $adjectives[$first];
        }

        // 3 mots : nom + deux adjectifs distincts, accordés.
        $second = ($first + $random->int(1, count($adjectives) - 1)) % count($adjectives);

        return $noun . ' ' . $adjectives[$first] . ' ' . $adjectives[$second];
    }

    public function ascii(string $text): string
    {
        $text = trim($text);
        $known = self::FIRST_MALE + self::FIRST_FEMALE + self::LAST;

        if (isset($known[$text])) {
            return $known[$text];
        }

        $out = [];

        foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $out[] = $known[$word] ?? strtr($word, self::LETTERS);
        }

        return trim(preg_replace('/[^A-Za-z0-9 \-]/', '', implode(' ', $out)) ?? '');
    }

    public function emailDomains(): array
    {
        return ['example.com', 'example.org', 'example.net'];
    }
}
