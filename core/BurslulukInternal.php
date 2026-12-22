<?php
/**
 * BurslulukInternal — "Kurum İçi Öğrenci" (Bilge Tercih'e kayıtlı öğrencilerin bursluluğa atanması) yardımcıları.
 *
 * Kurum öğrencileri bursluluk sınavına girmek ZORUNDADIR; ancak online başvuru yoğunluğu oluşmasın ve
 * boş kalan seanslar kurum öğrencileriyle doldurulabilsin diye bu öğrenciler başvuru formundan seans SEÇEMEZ.
 * Kurum, öğrenciyi tek tek / Excel ile ekler ve seansı şubeye, sınıfa veya rastgele dağıtım ile atar.
 *
 * Depolama: mevcut `bursluluk_applications` tablosu (ana DB) + iki nullable kolon:
 *   - is_internal TINYINT(1) NOT NULL DEFAULT 0   (kurum öğrencisi mi)
 *   - sube        VARCHAR(80) NULL                (örn. 11SAY1)
 * Böylece seans yoğunluğu, salon dağıtımı, yoklama/yazdırma ve halka açık giriş kartı AYNI altyapıyı kullanır.
 * Seans atanmamış kurum öğrencisinin `seans` değeri boş string ('') tutulur (kolon NOT NULL).
 *
 * Kolonlar yokken (migrasyon uygulanmadıysa) özellik devre dışıdır ve eski davranış korunur.
 * Bu dosya saf mantık içerir (başlık eşleme, satır doğrulama, dağıtım) — DB gerektirmeden test edilir.
 */

require_once __DIR__ . '/TrUpper.php';
require_once __DIR__ . '/Phone.php';
require_once __DIR__ . '/../app/models/BurslulukPublicModel.php';

final class BurslulukInternal
{
    public const TABLE = 'bursluluk_applications';

    /** Bursluluk sınıf düzeyleri (12. sınıflar bursluluk sınavına girmez). */
    public const SINIFLAR = [
        '8.SINIF'  => '8. Sınıf',
        '9.SINIF'  => '9. Sınıf',
        '10.SINIF' => '10. Sınıf',
        '11SAY'    => '11. Sınıf — Sayısal',
        '11TM'     => '11. Sınıf — Eşit Ağırlık',
    ];

    public const DEFAULT_SCHOOL = 'BİLGE TERCİH EĞİTİM KURUMU';

    /** Halka açık sayfada seansı henüz atanmamış kurum öğrencisine gösterilen mesaj. */
    public const PENDING_NOTICE = 'Bilge Tercih öğrencisi olduğunuz için kaydınız zaten var. Gün ve Seans bilgileri kurum tarafından size verilecek. Gün ve Seanslar belli olunca buradan giriş kartınızı alabilirsiniz.';

    /** Telefon doğrulanmasa bile TC kurum öğrencisine aitse gösterilen uyarı (kartı açmaz). */
    public const EXISTS_NOTICE = 'Bilge Tercih öğrencisi olduğunuz için kaydınız zaten var. Gün ve seans bilgileri kurum tarafından verilir; seansınız belli olunca giriş kartınızı bu ekrandan TC Kimlik No ve kayıtlı veli/öğrenci telefonunuzla alabilirsiniz.';

    /** Seansı atanmış kurum öğrencisinin giriş kartında gösterilen bilgi. */
    public const FIXED_NOTICE = 'Bilge Tercih öğrencisi olduğunuz için sınav gün ve seansınız kurum tarafından belirlenmiştir; online seans değişikliği yapılamaz. Değişiklik için kurumumuzla iletişime geçebilirsiniz.';

    /** @var array<string,bool> */
    private static array $hasCache = [];

    public static function resetCache(): void
    {
        self::$hasCache = [];
    }

    /** is_internal ve sube kolonları mevcut mu? (migrasyon uygulandı mı) */
    public static function has(\PDO $db): bool
    {
        $key = spl_object_id($db) . ':' . self::TABLE;
        if (isset(self::$hasCache[$key])) {
            return self::$hasCache[$key];
        }
        $ok = false;
        try {
            $cols = $db->query('SHOW COLUMNS FROM `' . self::TABLE . '`');
            $names = $cols ? $cols->fetchAll(\PDO::FETCH_COLUMN) : [];
            $ok = in_array('is_internal', $names, true) && in_array('sube', $names, true);
        } catch (\Throwable $e) {
            $ok = false;
        }
        return self::$hasCache[$key] = $ok;
    }

    // ------------------------------------------------------------------
    // Normalizasyon
    // ------------------------------------------------------------------

    /** Türkçe harfleri ASCII'ye indirip büyük harfe çevirir, harf/rakam dışını atar ("TC Kimlik No" → "TCKIMLIKNO"). */
    public static function key(string $s): string
    {
        $s = mb_strtoupper(trim($s), 'UTF-8');
        $s = strtr($s, ['Ç' => 'C', 'Ğ' => 'G', 'İ' => 'I', 'I' => 'I', 'Ö' => 'O', 'Ş' => 'S', 'Ü' => 'U', 'ı' => 'I']);
        return (string) preg_replace('/[^A-Z0-9]+/', '', $s);
    }

    /** "8", "8. Sınıf", "11 Sayısal", "11.SINIF TM" → standart sınıf kodu; anlaşılamazsa (12. sınıf dahil) null. */
    public static function normalizeSinif(string $raw): ?string
    {
        $k = self::key($raw);
        if ($k === '' || !preg_match('/^(\d{1,2})/', $k, $m)) {
            return null;
        }
        $n = (int) $m[1];
        if ($n === 11) {
            if (str_contains($k, 'SAY')) {
                return '11SAY';
            }
            if (str_contains($k, 'TM') || str_contains($k, 'EA') || str_contains($k, 'ESIT') || str_contains($k, 'SOZ')) {
                return '11TM';
            }
            return null; // 11. sınıf için alan (SAY/TM) belirtilmeli
        }
        return in_array($n, [8, 9, 10], true) ? $n . '.SINIF' : null;
    }

    public static function normalizeSube(string $raw): string
    {
        return mb_substr(\TrUpper::text($raw), 0, 80, 'UTF-8');
    }

    // ------------------------------------------------------------------
    // Excel başlık eşleme ve satır doğrulama
    // ------------------------------------------------------------------

    /** Şablonun sütun başlıkları (sıra önemli). */
    public static function templateHeaders(): array
    {
        return ['Ad Soyad', 'TC Kimlik No', 'Sınıf', 'Şube', 'Okul', 'Öğrenci Telefon', 'Veli Ad Soyad', 'Veli Telefon'];
    }

    /** Başlık hücresini alan adına çevirir; tanınmazsa null. */
    public static function fieldForHeader(string $header): ?string
    {
        $k = self::key($header);
        if ($k === '') {
            return null;
        }
        $upper = mb_strtoupper(trim($header), 'UTF-8');
        $upper = strtr($upper, ['Ç' => 'C', 'Ğ' => 'G', 'İ' => 'I', 'I' => 'I', 'Ö' => 'O', 'Ş' => 'S', 'Ü' => 'U', 'ı' => 'I']);

        $hasTc    = str_starts_with($k, 'TC') || str_contains($k, 'KIMLIK') || (bool) preg_match('/(?:^|[^A-Z0-9])T\.?C\.?(?:$|[^A-Z0-9])/', $upper);
        $hasPhone = str_contains($k, 'TEL') || str_contains($k, 'CEP') || str_contains($k, 'GSM');
        $hasNo    = $k === 'NO'
            || str_ends_with($k, 'NO')
            || str_contains($k, 'NUMARA')
            || str_contains($k, 'OGRENCINO')
            || str_contains($k, 'OKULNO')
            || str_contains($k, 'SIRANO');

        // "Öğrenci No", "Okul No", "Sıra No", "Numara" gibi (TC/Kimlik/Tel/Cep/GSM içermeyen) sütunlar eşlenmez
        if ($hasNo && !$hasTc && !$hasPhone) {
            return null;
        }
        if (str_contains($k, 'VELI')) {
            if ($hasTc) {
                return null; // Veli TC / Veli Kimlik sütunu veli_ad_soyad olamaz
            }
            if ($hasPhone) {
                return 'veli_telefon';
            }
            if (in_array($k, ['VELI', 'VELIAD', 'VELIADI', 'VELIADSOYAD', 'VELIADISOYADI', 'VELIADVESOYAD', 'VELIISIM', 'VELIISIMSOYISIM'], true)
                || str_contains($k, 'ADSOYAD') || str_contains($k, 'ADISOYAD') || str_contains($k, 'ADVESOYAD')
                || str_contains($k, 'ISIM') || str_ends_with($k, 'AD') || str_ends_with($k, 'ADI')) {
                return 'veli_ad_soyad';
            }
            return null;
        }
        if ($hasPhone) {
            return 'ogrenci_telefon';
        }
        if ($hasTc) {
            return 'tc_no';
        }
        if (str_contains($k, 'SUBE')) {
            return 'sube';
        }
        if (str_contains($k, 'OKUL') && !str_contains($k, 'OKULNO')) {
            return 'okul_adi';
        }
        if (str_contains($k, 'SINIF') || $k === 'SEVIYE' || $k === 'DUZEY') {
            return 'sinif';
        }
        if ($k === 'AD' || $k === 'ISIM' || $k === 'OGRENCI'
            || str_contains($k, 'ADSOYAD') || str_contains($k, 'ADISOYAD') || str_contains($k, 'ADVESOYAD')
            || str_contains($k, 'OGRENCIAD')
            || (str_contains($k, 'OGRENCI') && (str_contains($k, 'AD') || str_contains($k, 'ISIM')))) {
            return 'ad_soyad';
        }
        return null;
    }

    /**
     * Ham satırlardan (hücre dizileri) başlık satırını bulur ve kayıtları doğrular.
     *
     * @param  array<int,array<int,mixed>> $rows
     * @return array{records:array<int,array<string,string>>, errors:array<int,string>, skipped:int}
     */
    public static function parseRows(array $rows): array
    {
        $headerIdx = null;
        $map       = [];
        foreach ($rows as $i => $row) {
            $cand = [];
            foreach ($row as $ci => $cell) {
                $f = self::fieldForHeader((string) $cell);
                if ($f !== null && !in_array($f, $cand, true)) {
                    $cand[$ci] = $f;
                }
            }
            if (in_array('ad_soyad', $cand, true) && in_array('tc_no', $cand, true)) {
                $headerIdx = $i;
                $map       = $cand;
                break;
            }
        }
        if ($headerIdx === null) {
            return ['records' => [], 'errors' => ['"Ad Soyad" ve "TC Kimlik No" başlıkları bulunamadı. Şablonu indirip kullanın.'], 'skipped' => 0];
        }

        $records = [];
        $errors  = [];
        $skipped = 0;
        $seen    = [];

        foreach ($rows as $i => $row) {
            if ($i <= $headerIdx) {
                continue;
            }
            $vals = [];
            foreach ($map as $ci => $field) {
                $vals[$field] = trim((string) ($row[$ci] ?? ''));
            }
            if (implode('', $vals) === '') {
                $skipped++;
                continue; // tamamen boş satır
            }
            $line = $i + 1;
            [$rec, $err] = self::validateRecord($vals);
            if ($err !== null) {
                $errors[] = "Satır {$line}: {$err}";
                continue;
            }
            if (isset($seen[$rec['tc_no']])) {
                $errors[] = "Satır {$line}: {$rec['tc_no']} TC numarası dosyada tekrar ediyor (ilk satır {$seen[$rec['tc_no']]} kullanıldı).";
                continue;
            }
            $seen[$rec['tc_no']] = $line;
            $records[] = $rec;
        }

        return ['records' => $records, 'errors' => $errors, 'skipped' => $skipped];
    }

    /**
     * Tek kaydı doğrular ve normalize eder (form ve Excel ortak).
     *
     * @param  array<string,string> $in
     * @return array{0:?array<string,string>,1:?string} [kayıt, hata]
     */
    public static function validateRecord(array $in): array
    {
        $ad = trim((string) preg_replace('/\s+/u', ' ', (string) ($in['ad_soyad'] ?? '')));
        if (mb_strlen($ad, 'UTF-8') < 3) {
            return [null, 'Ad Soyad en az 3 karakter olmalı.'];
        }

        $tc = (string) preg_replace('/\D+/', '', (string) ($in['tc_no'] ?? ''));
        if (!\BurslulukPublicModel::isValidTcNo($tc)) {
            return [null, 'Geçerli bir 11 haneli TC Kimlik No gerekli (' . ($tc !== '' ? $tc : 'boş') . ').'];
        }

        $sinif = self::normalizeSinif((string) ($in['sinif'] ?? ''));
        if ($sinif === null) {
            return [null, 'Sınıf anlaşılamadı ("' . (string) ($in['sinif'] ?? '') . '"). 8, 9, 10, 11 Sayısal veya 11 TM yazın (12. sınıflar bursluluğa girmez).'];
        }

        $ogrRaw  = trim((string) ($in['ogrenci_telefon'] ?? ''));
        $veliRaw = trim((string) ($in['veli_telefon'] ?? ''));
        $ogr     = \Phone::normalize($ogrRaw);
        $veli    = \Phone::normalize($veliRaw);
        $ogrOk   = $ogr !== null;
        $vOk     = $veli !== null;
        if (($ogrRaw !== '' && !$ogrOk) || ($veliRaw !== '' && !$vOk)) {
            return [null, 'Geçersiz cep telefonu biçimi (harf veya eksik rakam içeremez; 5XX XXX XX XX olmalı).'];
        }
        if (!$ogrOk && !$vOk) {
            return [null, 'En az bir geçerli cep telefonu (öğrenci veya veli, 5XX XXX XX XX) gerekli; öğrenci giriş kartını bu telefonla doğrular.'];
        }

        $okul = trim((string) ($in['okul_adi'] ?? ''));

        return [[
            'ad_soyad'        => mb_substr(\TrUpper::text($ad), 0, 150, 'UTF-8'),
            'tc_no'           => $tc,
            'sinif'           => $sinif,
            'sube'            => self::normalizeSube((string) ($in['sube'] ?? '')),
            'okul_adi'        => \TrUpper::text($okul !== '' ? mb_substr($okul, 0, 150, 'UTF-8') : self::DEFAULT_SCHOOL),
            'ogrenci_telefon' => $ogrOk ? \BurslulukPublicModel::formatPhone($ogr) : '',
            'veli_ad_soyad'   => mb_substr(\TrUpper::text($in['veli_ad_soyad'] ?? ''), 0, 150, 'UTF-8'),
            'veli_telefon'    => $vOk ? \BurslulukPublicModel::formatPhone($veli) : '',
        ], null];
    }

    // ------------------------------------------------------------------
    // Sistemdeki Kurum Öğrencileriyle Eşitleme (saf mantık)
    // ------------------------------------------------------------------

    /** Eşitleme önizlemesinde gösterilen alan etiketleri. */
    public const SYNC_FIELD_LABELS = [
        'ad_soyad'        => 'Ad Soyad',
        'sinif'           => 'Sınıf',
        'sube'            => 'Şube',
        'okul_adi'        => 'Okul',
        'ogrenci_telefon' => 'Öğrenci Tel',
        'veli_ad_soyad'   => 'Veli',
        'veli_telefon'    => 'Veli Tel',
    ];

    /**
     * Alan/Bölüm veya şube metninden 11. sınıf alanını ('11SAY' | '11TM') çözer; anlaşılamazsa null.
     */
    public static function resolve11Field(?string $raw): ?string
    {
        $rawTrim = trim((string) $raw);
        if ($rawTrim === '') {
            return null;
        }
        $upper = mb_strtoupper($rawTrim, 'UTF-8');
        $upper = strtr($upper, ['Ç' => 'C', 'Ğ' => 'G', 'İ' => 'I', 'I' => 'I', 'Ö' => 'O', 'Ş' => 'S', 'Ü' => 'U', 'ı' => 'I']);
        if (preg_match('/(?:^|[^A-Z])(EA|TS|MF)(?:$|[^A-Z])/', $upper, $m)) {
            return $m[1] === 'MF' ? '11SAY' : '11TM';
        }

        $k = self::key($rawTrim);
        if ($k === '') {
            return null;
        }
        if (str_contains($k, 'SAY') || preg_match('/(^|[0-9])MF($|[0-9])/', $k)) {
            return '11SAY';
        }
        if (str_contains($k, 'TM')
            || str_contains($k, 'ESIT')
            || str_contains($k, 'SOZ')
            || preg_match('/(^|[0-9])(EA|TS)($|[0-9])/', $k)
        ) {
            return '11TM';
        }
        return null;
    }

    /**
     * 3 rakamlı kurum şube kodundan sınıf düzeyini çözer; tanınmayan 3 rakamlı kodlarda tahmin yapmaz (null).
     * - 9xx (örn. 903) → 9. sınıf (son rakam şube)
     * - 10x (örn. 101) → 10. sınıf (son rakam şube)
     * - 3xx (örn. 312) → 11. sınıf (ortadaki rakam alan, son rakam şube)
     */
    public static function resolveGradeFromBranchCode(?string $className): ?int
    {
        $k = self::key((string) $className);
        if ($k === '' || !preg_match('/(?:^|[^0-9])(\d{3})(?:$|[^0-9])/', $k, $m)) {
            return null;
        }
        $code = $m[1];
        if ($code[0] === '9') {
            return 9;
        }
        if (str_starts_with($code, '10')) {
            return 10;
        }
        if ($code[0] === '3') {
            return 11;
        }
        return null;
    }

    /**
     * 3 ile başlayan 3 rakamlı kurum şube kodundan (3xx; örn. 311, 312, 322, 331) 11. sınıf alanını çözer.
     * Ortadaki rakam: 1 = sayısal (11SAY), 2 = eşit ağırlık (11TM), 3 = sözel (11TM).
     */
    public static function resolve11FieldFromBranchCode(?string $className): ?string
    {
        $k = self::key((string) $className);
        if ($k === '' || !preg_match('/(?:^|[^0-9])(3)(\d)(\d)(?:$|[^0-9])/', $k, $m)) {
            return null;
        }
        return match ($m[2]) {
            '1'      => '11SAY',
            '2', '3' => '11TM',
            default  => null,
        };
    }

    /**
     * Sistemdeki öğrencinin okul sınıfı + alan/bölüm + kurum şubesinden bursluluk sınıf kodunu çözer.
     * - Sınıf düzeyi önce okul sınıfından (student_profiles.school_grade) okunur; boşsa kurum şube koduna bakılır
     *   (9xx → 9, 10x → 10, 3xx → 11; bunların dışındaki 3 rakamlı kodlarda tahmin yapılmaz, "Sınıf bilgisi eksik" olarak atlanır).
     * - 11. sınıf alan önceliği: Alan/Bölüm → okul sınıfı metni → şube adındaki SAY/EA/TM yazısı → 3xx kodunun ortadaki rakamı.
     * - 8., 9. ve 10. sınıflarda alan kullanılmaz.
     *
     * @return array{sinif:?string, excluded:bool, reason:?string}
     */
    public static function resolveSinifFromSystem(?string $schoolGrade, ?string $departmentField = null, ?string $className = null): array
    {
        $gKey = self::key((string) $schoolGrade);
        $cKey = self::key((string) $className);

        if (str_contains($gKey, 'MEZUN') || ($gKey === '' && str_contains($cKey, 'MEZUN'))) {
            return ['sinif' => null, 'excluded' => true, 'reason' => 'Mezun öğrenci bursluluk sınavına girmez.'];
        }

        $n = null;
        if (preg_match('/^(\d{1,2})(?!\d)/', $gKey, $m)) {
            $n = (int) $m[1];
        } elseif ($gKey === '') {
            $n = self::resolveGradeFromBranchCode($className);
            if ($n === null && preg_match('/^(\d{1,2})(?!\d)/', $cKey, $m)) {
                $cand = (int) $m[1];
                if ($cand >= 8 && $cand <= 12) {
                    $n = $cand;
                }
            }
        }

        if ($n === null) {
            return ['sinif' => null, 'excluded' => false, 'reason' => 'Sınıf bilgisi eksik.'];
        }
        if ($n === 12) {
            return ['sinif' => null, 'excluded' => true, 'reason' => '12. sınıf öğrencileri bursluluk sınavına girmez.'];
        }
        if (in_array($n, [8, 9, 10], true)) {
            return ['sinif' => $n . '.SINIF', 'excluded' => false, 'reason' => null];
        }
        if ($n === 11) {
            $field = self::resolve11Field($departmentField)
                ?? self::resolve11Field($schoolGrade)
                ?? self::resolve11Field($className)
                ?? self::resolve11FieldFromBranchCode($className);
            if ($field !== null) {
                return ['sinif' => $field, 'excluded' => false, 'reason' => null];
            }
            return [
                'sinif'    => null,
                'excluded' => false,
                'reason'   => '11. sınıf alanı (SAY/TM) belirlenemedi (Alan/Bölüm veya kurum şube adına SAY/EA/TM yazın).',
            ];
        }

        return ['sinif' => null, 'excluded' => true, 'reason' => 'Sınıf düzeyi bursluluk kapsamı dışında (' . $n . '. sınıf).'];
    }

    /**
     * Bağlı veli listesinden ve gerekirse profildeki anne/baba telefonlarından öncelikli veliyi seçer.
     *
     * @param  array<int,array<string,mixed>> $guardians
     * @param  array<string,mixed>            $profileFallback
     * @return array{veli_ad_soyad:string, veli_telefon:string}
     */
    public static function pickGuardianFromSystem(array $guardians, array $profileFallback = []): array
    {
        $fallbackName = '';
        foreach ($guardians as $g) {
            $name = trim((string) preg_replace('/\s+/u', ' ', trim((string) ($g['first_name'] ?? '')) . ' ' . trim((string) ($g['last_name'] ?? ''))));
            $tel  = \Phone::normalize((string) ($g['phone'] ?? ''));
            if ($fallbackName === '' && $name !== '') {
                $fallbackName = $name;
            }
            if ($tel !== null) {
                return ['veli_ad_soyad' => $name, 'veli_telefon' => $tel];
            }
        }

        foreach ([['anne_tlf', 'anne_adi'], ['baba_tlf', 'baba_adi']] as [$tCol, $nCol]) {
            $tel = \Phone::normalize((string) ($profileFallback[$tCol] ?? ''));
            if ($tel !== null) {
                $name = trim((string) ($profileFallback[$nCol] ?? ''));
                return ['veli_ad_soyad' => $name !== '' ? $name : $fallbackName, 'veli_telefon' => $tel];
            }
        }

        return ['veli_ad_soyad' => $fallbackName, 'veli_telefon' => ''];
    }

    /**
     * Sistemdeki tek öğrenci satırını bursluluk kurum öğrencisi kaydına çevirir ve doğrular.
     *
     * @param  array<string,mixed> $row
     * @return array{status:string, record:?array<string,string>, has_school:bool, reason:?string, ad_soyad:string, tc_no:string, sube:string, user_id:int}
     */
    public static function mapSystemStudent(array $row): array
    {
        $userId = (int) ($row['user_id'] ?? $row['id'] ?? 0);
        $rawAd  = trim((string) preg_replace('/\s+/u', ' ', trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? ''))));
        $adDisp = \TrUpper::text($rawAd);
        $tcRaw  = (string) preg_replace('/\D+/', '', (string) ($row['tc_no'] ?? ''));
        $sube   = self::normalizeSube((string) ($row['class_name'] ?? ''));

        $sinifRes = self::resolveSinifFromSystem(
            isset($row['school_grade']) ? (string) $row['school_grade'] : null,
            isset($row['department_field']) ? (string) $row['department_field'] : null,
            isset($row['class_name']) ? (string) $row['class_name'] : null
        );
        if ($sinifRes['excluded']) {
            return [
                'status'     => 'excluded',
                'record'     => null,
                'has_school' => false,
                'reason'     => $sinifRes['reason'],
                'ad_soyad'   => $adDisp,
                'tc_no'      => $tcRaw,
                'sube'       => $sube,
                'user_id'    => $userId,
            ];
        }
        if ($sinifRes['sinif'] === null) {
            return [
                'status'     => 'skipped',
                'record'     => null,
                'has_school' => false,
                'reason'     => $sinifRes['reason'],
                'ad_soyad'   => $adDisp,
                'tc_no'      => $tcRaw,
                'sube'       => $sube,
                'user_id'    => $userId,
            ];
        }

        $veliAd  = trim((string) ($row['veli_ad_soyad'] ?? ''));
        $veliTel = trim((string) ($row['veli_telefon'] ?? ''));
        if ($veliTel === '' && (isset($row['guardians']) || isset($row['anne_tlf']) || isset($row['baba_tlf']))) {
            $picked  = self::pickGuardianFromSystem(is_array($row['guardians'] ?? null) ? $row['guardians'] : [], $row);
            $veliAd  = $veliAd !== '' ? $veliAd : $picked['veli_ad_soyad'];
            $veliTel = $picked['veli_telefon'];
        }

        $okulRaw   = trim((string) ($row['school_name'] ?? ''));
        $hasSchool = $okulRaw !== '';

        [$rec, $err] = self::validateRecord([
            'ad_soyad'        => $rawAd,
            'tc_no'           => $tcRaw,
            'sinif'           => $sinifRes['sinif'],
            'sube'            => $sube,
            'okul_adi'        => $okulRaw,
            'ogrenci_telefon' => (string) ($row['phone'] ?? ''),
            'veli_ad_soyad'   => $veliAd,
            'veli_telefon'    => $veliTel,
        ]);

        if ($err !== null || $rec === null) {
            return [
                'status'     => 'skipped',
                'record'     => null,
                'has_school' => $hasSchool,
                'reason'     => (string) $err,
                'ad_soyad'   => $adDisp,
                'tc_no'      => $tcRaw,
                'sube'       => $sube,
                'user_id'    => $userId,
            ];
        }

        return [
            'status'     => 'ok',
            'record'     => $rec,
            'has_school' => $hasSchool,
            'reason'     => null,
            'ad_soyad'   => $rec['ad_soyad'],
            'tc_no'      => $rec['tc_no'],
            'sube'       => $rec['sube'],
            'user_id'    => $userId,
        ];
    }

    /**
     * Sistem kaydını mevcut bursluluk satırıyla birleştirir (boş gelen alan mevcut doluyu silmez)
     * ve yalnızca gerçek değişiklikleri döner.
     *
     * @param  array<string,string> $rec
     * @param  array<string,mixed>  $existing
     * @return array{merged:array<string,string>, changes:array<string,array{label:string,old:string,new:string}>}
     */
    public static function mergeWithExisting(array $rec, array $existing, bool $hasSchool): array
    {
        $oldSube = self::normalizeSube((string) ($existing['sube'] ?? ''));
        $oldOkul = trim((string) ($existing['okul_adi'] ?? ''));
        $oldOtel = trim((string) ($existing['ogrenci_telefon'] ?? ''));
        $oldVad  = trim((string) ($existing['veli_ad_soyad'] ?? ''));
        $oldVtel = trim((string) ($existing['veli_telefon'] ?? ''));

        $merged = [
            'ad_soyad'        => $rec['ad_soyad'],
            'sinif'           => $rec['sinif'],
            'sube'            => $rec['sube'] !== '' ? $rec['sube'] : $oldSube,
            'okul_adi'        => $hasSchool ? $rec['okul_adi'] : ($oldOkul !== '' ? $oldOkul : $rec['okul_adi']),
            'ogrenci_telefon' => $rec['ogrenci_telefon'] !== '' ? $rec['ogrenci_telefon'] : $oldOtel,
            'veli_ad_soyad'   => $rec['veli_ad_soyad'] !== '' ? $rec['veli_ad_soyad'] : $oldVad,
            'veli_telefon'    => $rec['veli_telefon'] !== '' ? $rec['veli_telefon'] : $oldVtel,
        ];

        $changes = [];
        foreach (self::SYNC_FIELD_LABELS as $field => $label) {
            $oldVal = trim((string) ($existing[$field] ?? ''));
            $newVal = trim((string) ($merged[$field] ?? ''));

            if ($field === 'ogrenci_telefon' || $field === 'veli_telefon') {
                $oldNorm = \Phone::normalize($oldVal) ?? $oldVal;
                $newNorm = \Phone::normalize($newVal) ?? $newVal;
                if ($oldNorm === $newNorm) {
                    // Numara aynıysa gereksiz güncelleme üretme, mevcut değeri koru
                    $merged[$field] = $oldVal !== '' ? $oldVal : $newVal;
                    continue;
                }
                $changes[$field] = [
                    'label' => $label,
                    'old'   => $oldVal !== '' ? \Phone::display($oldVal) : '—',
                    'new'   => $newVal !== '' ? \Phone::display($newVal) : '—',
                ];
                continue;
            }

            if ($field === 'sube') {
                $oldCmp = self::normalizeSube($oldVal);
                $newCmp = self::normalizeSube($newVal);
                if ($oldCmp === $newCmp) {
                    continue;
                }
                $changes[$field] = [
                    'label' => $label,
                    'old'   => $oldCmp !== '' ? $oldCmp : '—',
                    'new'   => $newCmp !== '' ? $newCmp : '—',
                ];
                continue;
            }

            if ($oldVal !== $newVal) {
                $changes[$field] = [
                    'label' => $label,
                    'old'   => $oldVal !== '' ? $oldVal : '—',
                    'new'   => $newVal !== '' ? $newVal : '—',
                ];
            }
        }

        return ['merged' => $merged, 'changes' => $changes];
    }

    /**
     * Sistemdeki aktif kurum öğrencileri ile mevcut dönem bursluluk kayıtlarını karşılaştırıp
     * eşitleme planı (eklenecek / online→kurum / güncellenecek / güncel / kapsam dışı / atlanan) üretir.
     * Mevcut seanslara dokunulmaz, listeden hiçbir kayıt silinmez.
     *
     * @param  array<int,array<string,mixed>>    $systemRows
     * @param  array<string,array<string,mixed>> $existingByTc  tc_no => bursluluk_applications satırı
     * @return array{
     *   add:array<int,array<string,mixed>>,
     *   convert:array<int,array<string,mixed>>,
     *   update:array<int,array<string,mixed>>,
     *   unchanged:int,
     *   excluded:int,
     *   skipped:array<int,array<string,mixed>>,
     *   total_system:int
     * }
     */
    public static function buildSyncPlan(array $systemRows, array $existingByTc): array
    {
        $add       = [];
        $convert   = [];
        $update    = [];
        $unchanged = 0;
        $excluded  = 0;
        $skipped   = [];
        $seenTc    = [];

        foreach ($systemRows as $row) {
            $mapped = self::mapSystemStudent($row);
            if ($mapped['status'] === 'excluded') {
                $excluded++;
                continue;
            }
            if ($mapped['status'] !== 'ok' || $mapped['record'] === null) {
                $skipped[] = [
                    'user_id'  => $mapped['user_id'],
                    'ad_soyad' => $mapped['ad_soyad'],
                    'tc_no'    => $mapped['tc_no'],
                    'sube'     => $mapped['sube'],
                    'reason'   => (string) ($mapped['reason'] ?? 'Doğrulanamadı.'),
                ];
                continue;
            }

            $rec = $mapped['record'];
            $tc  = $rec['tc_no'];
            if (isset($seenTc[$tc])) {
                $skipped[] = [
                    'user_id'  => $mapped['user_id'],
                    'ad_soyad' => $rec['ad_soyad'],
                    'tc_no'    => $tc,
                    'sube'     => $rec['sube'],
                    'reason'   => 'Aynı TC numarası sistemde birden fazla aktif öğrencide kayıtlı (ilk kayıt kullanıldı).',
                ];
                continue;
            }
            $seenTc[$tc] = true;

            $existing = $existingByTc[$tc] ?? null;
            if ($existing === null) {
                $add[] = [
                    'user_id' => $mapped['user_id'],
                    'record'  => $rec,
                ];
                continue;
            }

            $diff = self::mergeWithExisting($rec, $existing, $mapped['has_school']);
            if (empty($existing['is_internal'])) {
                $convert[] = [
                    'id'      => (int) ($existing['id'] ?? 0),
                    'user_id' => $mapped['user_id'],
                    'record'  => $rec,
                    'merged'  => $diff['merged'],
                    'seans'   => (string) ($existing['seans'] ?? ''),
                    'changes' => $diff['changes'],
                ];
                continue;
            }

            if (empty($diff['changes'])) {
                $unchanged++;
                continue;
            }

            $update[] = [
                'id'      => (int) ($existing['id'] ?? 0),
                'user_id' => $mapped['user_id'],
                'record'  => $rec,
                'merged'  => $diff['merged'],
                'seans'   => (string) ($existing['seans'] ?? ''),
                'changes' => $diff['changes'],
            ];
        }

        return [
            'add'          => $add,
            'convert'      => $convert,
            'update'       => $update,
            'unchanged'    => $unchanged,
            'excluded'     => $excluded,
            'skipped'      => $skipped,
            'total_system' => count($systemRows),
        ];
    }

    // ------------------------------------------------------------------
    // Seans dağıtımı
    // ------------------------------------------------------------------

    /**
     * Öğrencileri seçili seanslara RASTGELE ve dengeli dağıtır: öğrenci sırası karıştırılır ve her öğrenci o an
     * en az dolu (mevcut başvuru + bu dağıtımda atananlar) seansa yazılır; eşitlikte rastgele seçim yapılır.
     * Böylece kurum, boş kalan seansları kendi öğrencisiyle dengeli doldurur.
     *
     * @param  array<int,int>    $studentIds
     * @param  array<string,int> $currentCounts  seans => mevcut dolu sayısı (yalnızca dağıtılacak seanslar)
     * @return array<int,string> öğrenci id => seans
     */
    public static function distribute(array $studentIds, array $currentCounts): array
    {
        $out = [];
        if (empty($studentIds) || empty($currentCounts)) {
            return $out;
        }
        $ids = array_values($studentIds);
        for ($i = count($ids) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }
        $counts = $currentCounts;
        foreach ($ids as $id) {
            $min  = min($counts);
            $cand = array_keys(array_filter($counts, static fn($c) => $c === $min));
            $pick = (string) $cand[random_int(0, count($cand) - 1)];
            $out[(int) $id] = $pick;
            $counts[$pick]++;
        }
        return $out;
    }

    // ------------------------------------------------------------------
    // Dosya okuma (XLSX) ve şablon
    // ------------------------------------------------------------------

    /**
     * .xlsx dosyasının İLK sayfasını satır dizisine çevirir (hücre indeksi = sütun sırası).
     *
     * @return array<int,array<int,string>>
     */
    public static function readXlsxFirstSheet(string $filepath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($filepath) !== true) {
            throw new \RuntimeException('Excel dosyası açılamadı.');
        }
        try {
            $shared = [];
            $ssRaw  = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssRaw) {
                $ss = new \SimpleXMLElement($ssRaw);
                foreach ($ss->si as $si) {
                    if (isset($si->t)) {
                        $shared[] = (string) $si->t;
                    } else {
                        $t = '';
                        foreach ($si->r as $r) {
                            if (isset($r->t)) {
                                $t .= (string) $r->t;
                            }
                        }
                        $shared[] = $t;
                    }
                }
            }

            $path = 'xl/worksheets/sheet1.xml';
            $wbRaw = $zip->getFromName('xl/workbook.xml');
            $relRaw = $zip->getFromName('xl/_rels/workbook.xml.rels');
            if ($wbRaw && $relRaw) {
                $wb  = new \SimpleXMLElement($wbRaw);
                $rel = new \SimpleXMLElement($relRaw);
                $rid = null;
                foreach ($wb->sheets->sheet as $sh) {
                    $rid = (string) $sh->attributes('r', true)['id'];
                    break;
                }
                foreach ($rel->Relationship as $r) {
                    if ((string) $r['Id'] === $rid) {
                        $t = (string) $r['Target'];
                        $path = str_starts_with($t, '/') ? ltrim($t, '/') : (str_starts_with($t, 'xl/') ? $t : 'xl/' . $t);
                        break;
                    }
                }
            }
            $raw = $zip->getFromName($path);
            if (!$raw) {
                throw new \RuntimeException('Excel sayfası okunamadı.');
            }
            $sheet = new \SimpleXMLElement($raw);
            $rows  = [];
            foreach ($sheet->sheetData->row as $rowEl) {
                $rowArr = [];
                foreach ($rowEl->c as $cell) {
                    preg_match('/^([A-Z]+)/i', (string) $cell['r'], $m);
                    $letters = strtoupper($m[1] ?? 'A');
                    $idx = 0;
                    for ($i = 0, $n = strlen($letters); $i < $n; $i++) {
                        $idx = $idx * 26 + (ord($letters[$i]) - 64);
                    }
                    $idx--;
                    $type = (string) $cell['t'];
                    if ($type === 'inlineStr') {
                        $v = (string) ($cell->is->t ?? '');
                    } else {
                        $v = isset($cell->v) ? (string) $cell->v : '';
                        if ($type === 's') {
                            $v = $shared[(int) $v] ?? '';
                        }
                    }
                    $rowArr[$idx] = $v;
                }
                $rows[] = $rowArr;
            }
            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Örnek .xlsx şablonunu üretir (başlık + 2 örnek satır). Hücreler metin (inlineStr) olduğundan
     * TC ve telefonlardaki baştaki sıfırlar Excel'de kaybolmaz. Dönen değer dosyanın ham baytlarıdır.
     */
    public static function templateXlsx(): string
    {
        $rows = [
            self::templateHeaders(),
            ['Ayşe Yılmaz', '10000000146', '11 Sayısal', '11SAY1', 'Bilge Tercih Eğitim Kurumu', '0532 111 22 33', 'Mehmet Yılmaz', '0533 444 55 66'],
            ['Ali Demir', '11111111110', '9', '9A', '', '', '', '0535 777 88 99'],
        ];
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sheet = '';
        foreach ($rows as $ri => $cols) {
            $sheet .= '<row r="' . ($ri + 1) . '">';
            foreach ($cols as $ci => $val) {
                if ($val === '') {
                    continue;
                }
                $sheet .= '<c r="' . chr(65 + $ci) . ($ri + 1) . '" t="inlineStr"><is><t xml:space="preserve">' . $esc((string) $val) . '</t></is></c>';
            }
            $sheet .= '</row>';
        }
        $cols = '<cols><col min="1" max="1" width="26" customWidth="1"/><col min="2" max="2" width="16" customWidth="1"/><col min="3" max="4" width="14" customWidth="1"/><col min="5" max="5" width="28" customWidth="1"/><col min="6" max="8" width="20" customWidth="1"/></cols>';

        $tmp = tempnam(sys_get_temp_dir(), 'bit');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Şablon oluşturulamadı.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Kurum Ogrencileri" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $cols . '<sheetData>' . $sheet . '</sheetData></worksheet>');
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }
}
