<?php
/**
 * Öğrenci Excel içe aktarma / eşleştirme için saf (DB'siz) yardımcılar (v67).
 *
 * Excel ile Eşleştir & Güncelle ekranı bu dönüşümleri yapmadığı için
 *  - «12» yazılan okul sınıfı formdaki «12. Sınıf» seçeneğine denk gelmiyordu,
 *  - doğum tarihi (Excel seri sayısı ya da 30.11.2001) DATE kolonuna yazılamıyordu,
 *  - veli sütunları hiç okunmuyordu.
 * Hepsi burada toplanır; `scripts/test_all.php` 55. bölüm denetler.
 */
class StudentExcel
{
    /** Öğrenci formundaki Okul Sınıfı seçenekleri (students/form.php ile aynı). */
    public const GRADES = ['5. Sınıf', '6. Sınıf', '7. Sınıf', '8. Sınıf', '9. Sınıf',
                           '10. Sınıf', '11. Sınıf', '12. Sınıf', 'Mezun'];

    /** Veli yakınlık kodları → ekranda görünen ad (students/show.php ile aynı). */
    public const RELATIONS = [
        'anne' => 'Anne', 'baba' => 'Baba', 'kardes' => 'Kardeş',
        '1derece' => '1. Derece', '2derece' => '2. Derece', 'diger' => 'Diğer',
    ];

    /** Türkçe küçük harf + boşluk sadeleştirme (karşılaştırma için). */
    public static function fold(string $v): string
    {
        $v = str_replace(['İ', 'I'], ['i', 'ı'], trim($v));
        $v = mb_strtolower($v, 'UTF-8');
        $v = str_replace("\xCC\x87", '', $v); // birleşik nokta
        return (string) preg_replace('/\s+/u', ' ', $v);
    }

    /**
     * Okul sınıfı: «12», «12.», «12. sınıf», «12.SINIF», «12 Sınıf» → «12. Sınıf»;
     * «mezun» → «Mezun». Tanınmayan değer olduğu gibi (kırpılmış) döner.
     */
    public static function schoolGrade(string $v): string
    {
        $v = trim($v);
        if ($v === '') return '';
        $f = self::fold($v);
        if (in_array($f, ['mezun', 'mezun öğrenci', 'mezun ogrenci'], true)) return 'Mezun';
        if (preg_match('/^(\d{1,2})\s*\.?\s*(sınıf|sinif|sınıfı|sinifi)?\s*$/u', $f, $m)) {
            $n = (int) $m[1];
            if ($n >= 5 && $n <= 12) return $n . '. Sınıf';
        }
        return $v;
    }

    /** Okul sınıfı tanımlı listede (pasifler dahil) var mı? */
    public static function gradeKnown(string $v): bool
    {
        return in_array($v, self::knownGrades(), true);
    }

    /** v116: liste Öğrenci Tanımları'ndan yönetilir (GradeFees::lists); kaynak yoksa GRADES. */
    private static ?\Closure $gradeLoader = null;
    private static ?array $gradeLists = null;

    public static function useGradeLoader(?\Closure $loader): void
    {
        self::$gradeLoader = $loader;
        self::$gradeLists  = null;
    }

    private static function gradeLists(): array
    {
        if (self::$gradeLists === null) {
            $lists = null;
            if (self::$gradeLoader !== null) {
                try {
                    $lists = (self::$gradeLoader)();
                } catch (\Throwable $e) {
                    error_log('[StudentExcel::gradeLists] ' . $e->getMessage());
                }
            }
            self::$gradeLists = $lists ?? ['active' => self::GRADES, 'all' => self::GRADES];
        }
        return self::$gradeLists;
    }

    /** Seçim kutularında gösterilen (aktif) sınıflar. */
    public static function grades(): array
    {
        return self::gradeLists()['active'];
    }

    /** Geçerli sayılan sınıflar: hazır liste + tanımlananlar (pasifler dahil). */
    public static function knownGrades(): array
    {
        return array_values(array_unique(array_merge(self::GRADES, self::gradeLists()['all'])));
    }

    /**
     * Okul Sınıfı <option> listesi. Kayıtlı değer listede yoksa (eski / pasif) «(eski kayıt)» diye
     * seçili kalır; kaydetmek değeri silmez.
     */
    public static function gradeOptionTags(string $current): string
    {
        $h       = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $current = trim($current);
        $list    = self::grades();
        $sel     = in_array($current, $list, true) ? $current : self::schoolGrade($current);
        $html    = '<option value="">— Seçiniz —</option>';
        foreach ($list as $g) {
            $html .= '<option value="' . $h($g) . '"' . ($g === $sel ? ' selected' : '') . '>' . $h($g) . '</option>';
        }
        if ($current !== '' && !in_array($sel, $list, true)) {
            $html .= '<option value="' . $h($current) . '" selected>' . $h($current) . ' (eski kayıt)</option>';
        }
        return $html;
    }

    /**
     * Doğum tarihi → 'Y-m-d'. Boş → ''. Okunamayan → null.
     * Kabul: Excel seri sayısı (30.11.2001 = 37225; en az 5 hane, «2001» yıl sayılmaz), 30.11.2001, 30/11/2001, 30-11-2001,
     * 2001-11-30, 2001-11-30 00:00:00, 30.11.2001 00:00.
     */
    public static function birthDate(string $v): ?string
    {
        $v = trim($v);
        if ($v === '') return '';

        // Excel seri sayısı (yalnız rakam ya da ondalıklı): 1900 tarih sistemi
        if (preg_match('/^\d{5}(\.\d+)?$/', $v)) {
            $serial = (int) floor((float) $v);
            if ($serial < 1 || $serial > 2958465) return null;
            $ts = ($serial - 25569) * 86400; // 25569 = 01.01.1970
            return self::validYmd((int) gmdate('Y', $ts), (int) gmdate('n', $ts), (int) gmdate('j', $ts));
        }

        // Saat kısmını at
        $v = (string) preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?(\.\d+)?$/', '', $v);

        if (preg_match('/^(\d{4})[-.\/](\d{1,2})[-.\/](\d{1,2})$/', $v, $m)) {
            return self::validYmd((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{1,2})[-.\/](\d{1,2})[-.\/](\d{4})$/', $v, $m)) {
            return self::validYmd((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        return null;
    }

    /** 'Y-m-d' → '30.11.2001' (önizlemede okunaklı gösterim). Başka değer aynen döner. */
    public static function displayDate(?string $ymd): string
    {
        $ymd = trim((string) $ymd);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m)) {
            if ($m[1] === '0000') return '';
            return $m[3] . '.' . $m[2] . '.' . $m[1];
        }
        return $ymd;
    }

    private static function validYmd(int $y, int $mo, int $d): ?string
    {
        if ($y < 1900 || $y > (int) date('Y')) return null;
        if (!checkdate($mo, $d, $y)) return null;
        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }

    /** Yakınlık metni → kod (anne, baba, kardes, 1derece, 2derece, diger). Boş → ''. */
    public static function relationship(string $v): string
    {
        $f = str_replace([' ', '.'], '', self::fold($v));
        if ($f === '') return '';
        $map = [
            'anne' => 'anne', 'a' => 'anne', 'annesi' => 'anne',
            'baba' => 'baba', 'b' => 'baba', 'babası' => 'baba', 'babasi' => 'baba', 'ata' => 'baba',
            'kardeş' => 'kardes', 'kardes' => 'kardes', 'abi' => 'kardes', 'abla' => 'kardes', 'ağabey' => 'kardes',
            '1derece' => '1derece', '1dereceyakın' => '1derece', '1dereceyakin' => '1derece',
            '2derece' => '2derece', '2dereceyakın' => '2derece', '2dereceyakin' => '2derece',
            'diğer' => 'diger', 'diger' => 'diger',
        ];
        return $map[$f] ?? 'diger';
    }

    public static function relationLabel(string $code): string
    {
        return self::RELATIONS[$code] ?? '';
    }

    /**
     * Excel satırındaki veli 1–3 bilgisi (telefonu olanlar). $col = mapExcelColumns sonucu.
     * Dönen her öğe: n (1–3), first, last (BÜYÜK HARF), phone (5XXXXXXXXX ya da okunamayan rakamlar),
     * phone_ok, rel (kod; boşsa '').
     */
    public static function guardiansFromRow(array $row, array $col): array
    {
        $out = [];
        for ($n = 1; $n <= 3; $n++) {
            $raw = trim((string) ($row[$col["veli{$n}_phone"] ?? 9999] ?? ''));
            if ($raw === '') continue;
            $out[] = [
                'n'        => $n,
                'first'    => TrUpper::text(trim((string) ($row[$col["veli{$n}_first"] ?? 9999] ?? ''))),
                'last'     => TrUpper::text(trim((string) ($row[$col["veli{$n}_last"] ?? 9999] ?? ''))),
                'phone'    => Phone::clean($raw),
                'phone_ok' => Phone::isValid($raw),
                'rel'      => self::relationship((string) ($row[$col["veli{$n}_rel"] ?? 9999] ?? '')),
            ];
        }
        return $out;
    }
}
