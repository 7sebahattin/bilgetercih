<?php
/**
 * StudentContract — Öğrenci Kayıt Sözleşmesi çıktısı (v68, kullanıcı kararı).
 *
 * Öğrenci kartı → Sözleşme sekmesi kurumun kâğıt «ÖĞRENCİ KAYIT SÖZLEŞMESİ» formunu
 * sistemdeki verilerle doldurur; çıktı `/panel/ogrenci/{id}/sozlesme/yazdir` (A4, tek sayfa).
 *
 * Alan eşlemesi (kullanıcı kararı):
 *   - Anne Adı / Baba Adı  : student_profiles.anne_adi / baba_adi (bu kartın kolonları);
 *                            boşsa yakınlığı Anne / Baba olan velinin adı soyadı.
 *   - Veli (yakınlık, TC, ad soyad, telefon): öncelikli veli (is_primary, sonra ilk eklenen).
 *     Veli TC users.tc_no (öğrenci formundaki veli kartında isteğe bağlı girilir).
 *   - Veli Telefon 2       : 2. velinin telefonu.
 *   - Dönem YAZ ○ / KIŞ ○  : Kurs Tipi (student_profiles.course_type) içinde «YAZ» / «KIŞ» geçiyorsa işaretli.
 *   - Tarih                : öğrencinin sisteme ilk kaydedildiği gün (users.created_at); okunamazsa sözleşmenin oluşturulduğu gün.
 *   - Kaynak Bedeli        : contracts.kaynak_bedeli (Sözleşme sekmesinde girilir, v69); kayıtlı değilse
 *                            «Kesin Kayda Aktar» ile gelen öğrencide bursluluk YAYIN Ücreti (kullanıcı kararı).
 *   - Ücret = Kaynak + Kurs: Toplam Tutar = Finans › Ücret (agreed_amount), Kurs Ücreti = Ücret − Kaynak.
 *   - TC ve telefonlar MASKESİZ basılır (imzalı evrak; sayfa finans PIN'i ile korunur, kullanıcı kararı v69).
 *   - Taksit Sayısı        : iptal edilmemiş «taksit» satırları (peşinat sayılmaz).
 *
 * Migrasyon kartı `student_contract`: student_profiles.anne_adi + baba_adi, contracts.kaynak_bedeli
 * (veri silmez, tekrar çalıştırılabilir). Kart çalışana kadar Anne/Baba Adı alanları formda görünmez
 * (sözleşme veliden doldurur), Kaynak Bedeli kaydedilemez (bursluluk önerisi yine basılır).
 */
require_once __DIR__ . '/TrUpper.php';

final class StudentContract
{
    /** student_profiles'a eklenen kolonlar: kolon => DDL. */
    public const PROFILE_COLUMNS = [
        'anne_adi' => 'VARCHAR(100) NULL DEFAULT NULL',
        'baba_adi' => 'VARCHAR(100) NULL DEFAULT NULL',
    ];

    /** contracts'a eklenen kolon (v69): Kaynak Bedeli (bursluluk YAYIN Ücreti karşılığı). */
    public const CONTRACT_COLUMNS = [
        'kaynak_bedeli' => 'DECIMAL(12,2) NULL DEFAULT NULL',
    ];

    /** Denetim olayı: Kaynak Bedeli değişti. */
    public const AUDIT_KAYNAK = 'FINANCE_KAYNAK';

    /** Yakınlık kodu → sözleşmede görünen ad (öğrenci formundaki seçeneklerle aynı). */
    public const RELATIONS = [
        'anne'    => 'Anne',
        'baba'    => 'Baba',
        'kardes'  => 'Kardeş',
        '1derece' => '1. Derece Yakın',
        '2derece' => '2. Derece Yakın',
        'diger'   => 'Diğer',
        // eski kayıtlar
        'mother'   => 'Anne',
        'father'   => 'Baba',
        'guardian' => 'Vasi',
        'other'    => 'Diğer',
    ];

    /** Kâğıt sözleşmedeki kurum adı (madde metinlerinde geçer). */
    public const ARTICLE_INSTITUTION = 'MANAVGAT BİLGE TERCİH EĞİTİM KURUMU';

    /** Sistem Ayarları'nda kurum adresi / telefonu boşsa kâğıt sözleşmedeki değerler. */
    public const PAPER_ADDRESS = 'A.Pazarcı Mh. 1003 Sk. No.11';
    public const PAPER_PHONE   = '0553 827 51 07';

    /** Denetim olayı. */
    public const AUDIT_PRINT = 'STUDENT_CONTRACT_PRINT';

    // ----------------------------------------------------------------
    // ŞEMA (migrasyon kartı `student_contract`)
    // ----------------------------------------------------------------

    /** Eksik kolonlar («tablo.kolon»): profile = Anne/Baba Adı, kaynak = contracts.kaynak_bedeli. */
    public static function inspect(\PDO $db): array
    {
        $missing = [];
        $profile = true;
        foreach (array_keys(self::PROFILE_COLUMNS) as $col) {
            if (!SchemaCache::columnExists($db, 'student_profiles', $col)) {
                $missing[] = 'student_profiles.' . $col;
                $profile   = false;
            }
        }
        $kaynak = true;
        foreach (array_keys(self::CONTRACT_COLUMNS) as $col) {
            if (!SchemaCache::columnExists($db, 'contracts', $col)) {
                $missing[] = 'contracts.' . $col;
                $kaynak    = false;
            }
        }
        return ['missing' => $missing, 'profile' => $profile, 'kaynak' => $kaynak, 'ready' => $missing === []];
    }

    /** Anne/Baba Adı kolonları hazır mı? */
    public static function ready(\PDO $db): bool
    {
        try {
            return self::inspect($db)['profile'];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** contracts.kaynak_bedeli hazır mı? */
    public static function kaynakReady(\PDO $db): bool
    {
        try {
            return self::inspect($db)['kaynak'];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Migrasyon kartı: kolonları idempotent ekler, veriye dokunmaz. */
    public static function apply(\PDO $db): string
    {
        $added = [];
        foreach (['student_profiles' => self::PROFILE_COLUMNS, 'contracts' => self::CONTRACT_COLUMNS] as $table => $cols) {
            if (!SchemaCache::tableExists($db, $table)) {
                continue;
            }
            foreach ($cols as $col => $ddl) {
                if (!SchemaCache::columnExists($db, $table, $col)) {
                    $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$ddl}");
                    $added[] = $table . '.' . $col;
                }
            }
        }
        SchemaCache::forget();
        return $added
            ? 'Kolonlar eklendi: ' . implode(', ', $added) . '.'
            : 'Kolonlar zaten var; değişiklik yok.';
    }

    // ----------------------------------------------------------------
    // SAF YARDIMCILAR (DB yok — test_all.php 57. bölüm denetler)
    // ----------------------------------------------------------------

    /** Yakınlık kodunun görünen adı. */
    public static function relationLabel(string $code): string
    {
        $code = trim($code);
        return self::RELATIONS[$code] ?? ($code !== '' ? $code : '');
    }

    /**
     * Kurs Tipi → YAZ / KIŞ işaretleri. «YAZ», «YAZ+KIŞ», «SADECE KIŞ», «KIŞ DÖNEMİ» …
     * Kelime içinde geçen harf dizisi sayılmaz (ör. «YAZILI», «KISA»).
     */
    public static function seasonMarks(?string $courseType): array
    {
        $t = self::upper((string) $courseType);
        return [
            'yaz' => (bool) preg_match('/(?<!\p{L})YAZ(?!\p{L})/u', $t),
            'kis' => (bool) preg_match('/(?<!\p{L})KI[ŞS](?!\p{L})/u', $t),
        ];
    }

    /** Veli TC denetimi: boş geçerli (isteğe bağlı); doluysa 11 rakam (öğrenci TC kutusuyla aynı kural). */
    public static function tcProblem(string $tc): ?string
    {
        $tc = trim($tc);
        if ($tc === '') {
            return null;
        }
        if (!preg_match('/^\d{11}$/', $tc)) {
            return 'Veli TC Kimlik No 11 rakam olmalı.';
        }
        return null;
    }

    /** «2026-09-03 …» → «03.09.2026»; boş / «0000-00-00» / okunamayan → ''. */
    public static function dateText($v): string
    {
        $v = trim((string) $v);
        if ($v === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) || (int) $m[1] < 1900 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }
        return $m[3] . '.' . $m[2] . '.' . $m[1];
    }

    /** Okul sınıfı: «11» → «11. Sınıf», diğerleri olduğu gibi. */
    public static function gradeText(?string $grade): string
    {
        $g = trim((string) $grade);
        return preg_match('/^\d{1,2}$/', $g) ? $g . '. Sınıf' : $g;
    }

    /** Anne / Baba adı: profildeki değer, yoksa yakınlığı uyan velinin adı soyadı. */
    public static function parentNames(array $student, array $guardians): array
    {
        $out = ['anne' => trim((string) ($student['anne_adi'] ?? '')), 'baba' => trim((string) ($student['baba_adi'] ?? ''))];
        $map = ['anne' => ['anne', 'mother'], 'baba' => ['baba', 'father']];
        foreach ($map as $key => $codes) {
            if ($out[$key] !== '') {
                continue;
            }
            foreach ($guardians as $g) {
                if (in_array((string) ($g['relationship'] ?? ''), $codes, true)) {
                    $out[$key] = self::fullName($g);
                    if ($out[$key] !== '') {
                        break;
                    }
                }
            }
        }
        return $out;
    }

    /** Taksit sayısı: iptal edilmemiş «taksit» satırları; plan yoksa null. */
    public static function installmentCount(array $rows): ?int
    {
        if ($rows === []) {
            return null;
        }
        $n = 0;
        foreach ($rows as $r) {
            if (($r['kind'] ?? 'taksit') === 'taksit' && ($r['status'] ?? '') !== 'cancelled') {
                $n++;
            }
        }
        return $n;
    }

    /**
     * Kaynak Bedeli kararı (Ücret = Kaynak + Kurs):
     * kayıtlı değer (contracts.kaynak_bedeli, 0 dahil) > bursluluk YAYIN Ücreti > yok.
     * Kaynak Ücret'i aşarsa uygulanmaz (problem notu). Dönüş: value (float|null), source
     * ('kayit'|'bursluluk'|''), kurs (float|null), total (float|null), problem (string).
     */
    public static function kaynakSplit(?float $fee, $saved, ?float $burs): array
    {
        $value = null;
        $source = '';
        if ($saved !== null && $saved !== '') {
            $value  = max(0.0, (float) $saved);
            $source = 'kayit';
        } elseif ($burs !== null && $burs > 0) {
            $value  = (float) $burs;
            $source = 'bursluluk';
        }
        $problem = '';
        if ($value !== null && $fee !== null && $value > $fee) {
            $problem = 'Kaynak Bedeli Ücret\'ten büyük olamaz; sözleşmeye yazılmadı.';
            $value   = null;
            $source  = '';
        }
        return [
            'value'   => $value,
            'source'  => $source,
            'kurs'    => $fee !== null ? $fee - (float) ($value ?? 0) : null,
            'total'   => $fee,
            'problem' => $problem,
        ];
    }

    /** Adres tek satır: «AÇIK ADRES MANAVGAT / ANTALYA». */
    public static function addressText(array $student): string
    {
        $addr = trim(preg_replace('/\s+/u', ' ', (string) ($student['address'] ?? '')) ?? '');
        $loc  = implode(' / ', array_values(array_filter([
            trim((string) ($student['district'] ?? '')),
            trim((string) ($student['city'] ?? '')),
        ], static fn($v) => $v !== '')));
        return trim($addr . ($addr !== '' && $loc !== '' ? ' ' : '') . $loc);
    }

    /** Kurum adını iki satıra böler: «BİLGE TERCİH» / «EĞİTİM KURUMU». */
    public static function institutionLines(string $name): array
    {
        $up = self::upper($name !== '' ? $name : 'Bilge Tercih Eğitim Kurumu');
        if (preg_match('/^(.+?)\s+(EĞİTİM\s+KURUMU.*)$/u', $up, $m)) {
            return [trim($m[1]), trim($m[2])];
        }
        return [$up, ''];
    }

    /**
     * Sözleşme verisi (görünüm hem sekme özetinde hem çıktıda bunu kullanır).
     *
     * @param array      $student   StudentController::fetchStudentFull satırı (u.* + sp.*)
     * @param array      $guardians öncelik sırasıyla veliler (first_name, last_name, phone, tc_no, relationship)
     * @param array|null $contract  contracts satırı (dönemin v2 sözleşmesi) ya da null
     * @param array      $rows      FinanceV2::rowsFor satırları
     * @param array      $inst      SystemSettings::institution()
     */
    public static function data(array $student, array $guardians, ?array $contract, array $rows, ?string $termName, array $inst, ?float $bursKaynak = null): array
    {
        $g1 = $guardians[0] ?? [];
        $g2 = $guardians[1] ?? [];
        $parents = self::parentNames($student, $guardians);
        $season  = self::seasonMarks($student['course_type'] ?? null);

        $fee   = ($contract && (float) ($contract['agreed_amount'] ?? 0) > 0) ? (float) $contract['agreed_amount'] : null;
        $split = self::kaynakSplit($fee, $contract['kaynak_bedeli'] ?? null, $bursKaynak);

        // v76 (kullanıcı kararı): Tarih = öğrencinin sisteme ilk kaydedildiği gün
        $date = self::dateText($student['created_at'] ?? null);
        if ($date === '') {
            $date = self::dateText($contract['created_at'] ?? null);
        }

        $grade = self::gradeText($student['school_grade'] ?? '');
        $field = trim((string) ($student['department_field'] ?? ''));

        $g2Phone = self::phone($g2['phone'] ?? '');
        if ($g2Phone !== '' && ($rel2 = self::relationLabel((string) ($g2['relationship'] ?? ''))) !== '') {
            $g2Phone .= ' (' . $rel2 . ')';
        }

        $lines = self::institutionLines((string) ($inst['name'] ?? ''));

        return [
            'institution' => [
                'line1'   => $lines[0],
                'line2'   => $lines[1],
                'address' => trim((string) ($inst['address'] ?? '')) !== '' ? trim((string) $inst['address']) : self::PAPER_ADDRESS,
                'phone'   => trim((string) ($inst['phone'] ?? '')) !== '' ? trim((string) $inst['phone']) : self::PAPER_PHONE,
            ],
            'student' => [
                'tc'         => self::tc($student['tc_no'] ?? ''),
                'name'       => self::fullName($student),
                'birth_date' => self::dateText($student['birth_date'] ?? null),
                'anne'       => $parents['anne'],
                'baba'       => $parents['baba'],
                'phone'      => self::phone($student['phone'] ?? ''),
                'school'     => trim((string) ($student['school_name'] ?? '')),
                'grade'      => trim($grade . ($grade !== '' && $field !== '' ? ' / ' : '') . $field),
            ],
            'guardian' => [
                'relation' => self::relationLabel((string) ($g1['relationship'] ?? '')),
                'tc'       => self::tc($g1['tc_no'] ?? ''),
                'name'     => self::fullName($g1),
                'phone'    => self::phone($g1['phone'] ?? ''),
                'phone2'   => $g2Phone,
                'address'  => self::addressText($student),
            ],
            'season'      => $season,
            'course_type' => trim((string) ($student['course_type'] ?? '')),
            'date'        => $date,
            'term'        => (string) ($termName ?? ''),
            'fee' => [
                'kaynak'         => $split['value'] !== null ? FinanceV2::money($split['value']) : '',
                'kurs'           => $split['kurs'] !== null ? FinanceV2::money($split['kurs']) : '',
                'installments'   => ($n = self::installmentCount($rows)) !== null && $n > 0 ? (string) $n : '',
                'total'          => $fee !== null ? FinanceV2::money($fee) : '',
                'kaynak_value'   => $split['value'],
                'kaynak_source'  => $split['source'],
                'kaynak_problem' => $split['problem'],
                'burs_kaynak'    => $bursKaynak,
                'fee_value'      => $fee,
            ],
        ];
    }

    /** Sekmede «eksik» gösterilecek alanlar: etiket listesi (Kaynak Bedeli bilerek boş, sayılmaz). */
    public static function missing(array $d): array
    {
        $checks = [
            'TC No'           => $d['student']['tc'],
            'Doğum Tarihi'    => $d['student']['birth_date'],
            'Anne Adı'        => $d['student']['anne'],
            'Baba Adı'        => $d['student']['baba'],
            'Öğrenci Telefonu' => $d['student']['phone'],
            'Okulu'           => $d['student']['school'],
            'Sınıfı / Alan'   => $d['student']['grade'],
            'Yakınlığı'       => $d['guardian']['relation'],
            'Veli TC No'      => $d['guardian']['tc'],
            'Veli Ad Soyad'   => $d['guardian']['name'],
            'Veli Telefon'    => $d['guardian']['phone'],
            'Adres'           => $d['guardian']['address'],
            'Dönem (Kurs Tipi)' => ($d['season']['yaz'] || $d['season']['kis']) ? 'x' : '',
            'Kurs Ücreti'     => $d['fee']['kurs'],
            'Taksit Sayısı'   => $d['fee']['installments'],
        ];
        $out = [];
        foreach ($checks as $label => $v) {
            if (trim((string) $v) === '') {
                $out[] = $label;
            }
        }
        return $out;
    }

    // ----------------------------------------------------------------
    // VERİTABANI OKUMA
    // ----------------------------------------------------------------

    /** Veliler öncelik sırasıyla (en çok 3). */
    public static function guardians(\PDO $db, int $studentId): array
    {
        $st = $db->prepare("
            SELECT u.first_name, u.last_name, u.phone, u.tc_no, sgl.relationship, sgl.is_primary
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.guardian_id
            WHERE sgl.student_id = ?
            ORDER BY sgl.is_primary DESC, sgl.id ASC
            LIMIT 3
        ");
        $st->execute([$studentId]);
        return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /** Öğrencinin kayıt günü (users.created_at): sözleşmedeki Tarih. */
    public static function studentCreatedAt(\PDO $db, int $studentId): ?string
    {
        try {
            $st = $db->prepare("SELECT created_at FROM users WHERE id = ? LIMIT 1");
            $st->execute([$studentId]);
            $v = $st->fetchColumn();
            return $v ? (string) $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Sözleşme verisini veritabanından toplar (dönemin v2 sözleşmesi + veliler + kurum). */
    public static function load(\PDO $db, int $studentId, array $student, ?int $termId, ?string $termName, ?array $contract = null, ?array $rows = null): array
    {
        if ($contract === null && $termId && FinanceV2::ready($db)) {
            $contract = FinanceV2::contractFor($db, $studentId, $termId);
        }
        if ($rows === null) {
            $closed = $contract && ($contract['plan_status'] ?? '') === 'kapali';
            $rows   = $contract ? FinanceV2::rowsFor($db, (int) $contract['id'], $closed) : [];
        }
        // fetchStudentFull'da u.created_at, sp.* ile ezilmiş olabilir: users'tan ayrıca okunur
        $student['created_at'] = self::studentCreatedAt($db, $studentId) ?? ($student['created_at'] ?? null);
        $inst = FinancePayments::institution($db);
        return self::data($student, self::guardians($db, $studentId), $contract, $rows, $termName, $inst, self::bursKaynak($db, $studentId));
    }

    /**
     * «Kesin Kayda Aktar» ile gelen öğrencinin bursluluk YAYIN Ücreti (Kaynak Bedeli önerisi).
     * Bağ yalnız denetim kaydında: BURSLULUK_CONVERT (target student = öğrenci, new_values.bursluluk_student_id).
     * Bursluluk veritabanına yalnız okuma; bağ/DB yoksa null.
     */
    public static function bursKaynak(\PDO $db, int $studentId): ?float
    {
        try {
            $st = $db->prepare("
                SELECT new_values FROM audit_logs
                WHERE action = 'BURSLULUK_CONVERT' AND target_type = 'student' AND target_id = ?
                ORDER BY id DESC LIMIT 1
            ");
            $st->execute([$studentId]);
            $nv = json_decode((string) $st->fetchColumn(), true);
            $bid = is_array($nv) ? (int) ($nv['bursluluk_student_id'] ?? 0) : 0;
            if ($bid <= 0) {
                return null;
            }
            require_once __DIR__ . '/BurslulukDatabase.php';
            $bp = BurslulukDatabase::getInstance()->getConnection();
            $q  = $bp->prepare("SELECT yayin_ucreti FROM students WHERE id = ? LIMIT 1");
            $q->execute([$bid]);
            $v = $q->fetchColumn();
            return ($v !== false && $v !== null && (float) $v > 0) ? (float) $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ----------------------------------------------------------------
    // İÇ
    // ----------------------------------------------------------------

    private static function fullName(array $r): string
    {
        return trim(trim((string) ($r['first_name'] ?? '')) . ' ' . trim((string) ($r['last_name'] ?? '')));
    }

    private static function phone($v): string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return '';
        }
        return class_exists('Phone') ? Phone::display($v) : $v;
    }

    private static function tc($v): string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return '';
        }
        // İmzalı evrak: TC maskesiz (kullanıcı kararı v69; sözleşme sayfaları finans PIN'i ile korunur)
        return $v;
    }

    private static function upper(string $s): string
    {
        return TrUpper::text($s);
    }
}
