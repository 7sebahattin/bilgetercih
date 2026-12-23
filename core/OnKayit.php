<?php
/**
 * OnKayit — Ön Kayıt modülünün çekirdeği (şema, doğrulama, tek kullanımlık link, okuma/yazma).
 *
 * Akış: kayıt görüşmesi yapılan öğrenci panelden ön kayda yazılır ya da süreli, bir kez kullanılabilen
 * linkle formu kendisi doldurur. Linkten gelen form «taslak» düşer; personel kontrol edip kaydedince ön
 * kayıt olur, «Resmi Kayıt Aç» ile gerçek öğrenci kaydına dönüşür (StudentController::storeFromOnKayit).
 *
 * Kurallar:
 *  - Ham jeton veritabanına, denetim kaydına ve log'a YAZILMAZ; yalnız sha256 özeti saklanır.
 *  - Link yalnız başarılı kayıtta tüketilir (consumeLink koşullu UPDATE, kayıtla aynı transaction);
 *    açmak ya da hatalı form göndermek linki tüketmez.
 *  - Halka açık formdan dönem, şube, danışman, kurum notu ve ödeme ikazı alanları kabul edilmez.
 *  - Fotoğraflar storage/on_kayit/ altındadır (web'e kapalı); panelden oturumla akıtılır.
 *
 * Migrasyon kartı: «on_kayit» (SuperAdminController). Kart çalışana kadar ready() false döner.
 */

if (!class_exists('SchemaCache', false)) {
    require_once __DIR__ . '/SchemaCache.php';
}
if (!class_exists('TrUpper', false)) {
    require_once __DIR__ . '/TrUpper.php';
}
if (!class_exists('Phone', false)) {
    require_once __DIR__ . '/Phone.php';
}
if (!class_exists('IlIlce', false)) {
    require_once __DIR__ . '/IlIlce.php';
}
if (!class_exists('Roles', false)) {
    require_once __DIR__ . '/Roles.php';
}
if (!function_exists('date_tr')) {
    require_once __DIR__ . '/helpers.php';
}

require_once __DIR__ . '/StudentExcel.php';

final class OnKayit
{
    public const STATUSES = [
        'taslak'    => 'Taslak',
        'yeni'      => 'Yeni',
        'gorusuldu' => 'Görüşüldü',
        'dusunuyor' => 'Düşünüyor',
        'olumsuz'   => 'Olumsuz',
        'resmi'     => 'Resmi kayıt',
    ];
    public const EDITABLE_STATUSES = ['yeni', 'gorusuldu', 'dusunuyor', 'olumsuz'];
    /** Listenin varsayılanı: görüşmesi süren kayıtlar. */
    public const OPEN_STATUSES = ['yeni', 'gorusuldu', 'dusunuyor'];

    /** Link süresi seçenekleri (saat => etiket). */
    public const LINK_HOURS         = [24 => '24 saat', 72 => '3 gün', 168 => '7 gün'];
    public const DEFAULT_LINK_HOURS = 72;
    /** Süresi içinde açılan form, süre dolduktan sonra bu kadar saniye daha gönderilebilir. */
    public const SUBMIT_GRACE       = 3600;
    /** Kullanılmamış eski linkler bu kadar gün sonra silinir. */
    public const LINK_KEEP_DAYS     = 30;

    public const TABLES = ['pre_registrations', 'pre_registration_notes', 'pre_registration_links'];

    public const PERMISSIONS = [
        'read'    => 'Ön Kayıt — Görüntüle',
        'create'  => 'Ön Kayıt — Ekle',
        'update'  => 'Ön Kayıt — Düzenle',
        'delete'  => 'Ön Kayıt — Sil',
        'convert' => 'Ön Kayıt — Resmi Kayıt Aç',
    ];

    public const PHOTO_DIR = 'storage/on_kayit';
    public const PHOTO_MAX = 2 * 1024 * 1024;
    private const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const GRADES      = ['5. Sınıf', '6. Sınıf', '7. Sınıf', '8. Sınıf', '9. Sınıf', '10. Sınıf', '11. Sınıf', '12. Sınıf', 'Mezun'];
    public const GENDERS     = ['male', 'female'];
    public const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', '0+', '0-'];
    public const RELATIONS   = ['anne', 'baba', 'kardes', '1derece', '2derece', 'diger'];
    public const MAX_GUARDIANS = 3;

    /** Halka açık formdaki «Bizi nereden duydunuz?» (v117): kayıtlı değer => görünen ad. Personel ekranı Öğrenci Tanımları › Referans'ı kullanır. */
    public const PUBLIC_REFERENCES = [
        'SOSYAL MEDYA'      => 'Sosyal Medya',
        'İNTERNET'          => 'İnternet',
        'REKLAM'            => 'Reklam',
        'ARKADAŞ TAVSİYESİ' => 'Arkadaş Tavsiyesi',
        'DİĞER'             => 'Diğer',
    ];
    /** Ek yazı isteyen seçenekler: değer => [kutu etiketi, zorunlu mu]. */
    public const REFERENCE_DETAILS = [
        'ARKADAŞ TAVSİYESİ' => ['Arkadaşınızın adı soyadı', true],
        'DİĞER'             => ['Nereden duyduğunuzu yazın', false],
    ];

    /** form_data tekil alanları: ad => [tür, en çok karakter]. Tür: upper | multi | plain | phone | int */
    private const FIELDS = [
        'first_name'         => ['upper', 100],
        'last_name'          => ['upper', 100],
        'tc_no'              => ['plain', 20],
        'phone'              => ['phone', 20],
        'email'              => ['plain', 150],
        'birth_date'         => ['plain', 10],
        'anne_adi'           => ['upper', 100],
        'baba_adi'           => ['upper', 100],
        'gender'             => ['plain', 20],
        'blood_type'         => ['plain', 10],
        'reference_source'   => ['plain', 150],
        'reference_detail'   => ['upper', 100],
        'city'               => ['upper', 60],
        'district'           => ['upper', 60],
        'address'            => ['multi', 500],
        'health_notes'       => ['multi', 1000],
        'notes'              => ['multi', 2000],
        'term_id'            => ['int', 10],
        'school_grade'       => ['plain', 30],
        'class_id'           => ['int', 10],
        'course_type'        => ['plain', 150],
        'advisor_teacher_id' => ['int', 10],
        'department_field'   => ['plain', 150],
        'school_name'        => ['upper', 150],
    ];

    /** Veli dizileri: ad => [tür, en çok karakter]. */
    private const GUARDIAN_FIELDS = [
        'veli_relationship'        => ['plain', 20],
        'veli_phone'               => ['phone', 20],
        'veli_first_name'          => ['upper', 100],
        'veli_last_name'           => ['upper', 100],
        'veli_tc_no'               => ['plain', 20],
        'veli_is_primary'          => ['flag', 1],
        'veli_no_payment_reminder' => ['flag', 1],
    ];

    /** Halka açık formdan gelse de atılan alanlar. */
    public const STAFF_ONLY = ['term_id', 'class_id', 'advisor_teacher_id', 'notes', 'veli_no_payment_reminder'];

    /** Seçenekleri Öğrenci Tanımları'ndan gelen alanlar: alan => [tanım kategorisi, etiket]. */
    private const DEFINITION_FIELDS = [
        'course_type'      => ['kurs_tipi', 'Kurs tipi'],
        'department_field' => ['alan_bolum_dal', 'Alan / bölüm / dal'],
    ];

    // ================================================================
    // ŞEMA & MİGRASYON KARTI
    // ================================================================

    /** @return array<string,string> */
    public static function schemaSql(): array
    {
        $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        return [
            'pre_registrations' => "CREATE TABLE IF NOT EXISTS pre_registrations (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                status VARCHAR(20) NOT NULL DEFAULT 'yeni',
                source VARCHAR(10) NOT NULL DEFAULT 'panel',
                link_id INT UNSIGNED NULL DEFAULT NULL,
                term_id INT UNSIGNED NULL DEFAULT NULL,
                first_name VARCHAR(100) NOT NULL DEFAULT '',
                last_name VARCHAR(100) NOT NULL DEFAULT '',
                tc_no VARCHAR(11) NULL DEFAULT NULL,
                phone VARCHAR(20) NULL DEFAULT NULL,
                birth_date DATE NULL DEFAULT NULL,
                school_grade VARCHAR(30) NULL DEFAULT NULL,
                school_name VARCHAR(150) NULL DEFAULT NULL,
                guardian_name VARCHAR(210) NULL DEFAULT NULL,
                guardian_phone VARCHAR(20) NULL DEFAULT NULL,
                form_data LONGTEXT NULL,
                photo_path VARCHAR(255) NULL DEFAULT NULL,
                follow_up_date DATE NULL DEFAULT NULL,
                quoted_fee DECIMAL(12,2) NULL DEFAULT NULL,
                lost_reason VARCHAR(255) NULL DEFAULT NULL,
                kvkk_at DATETIME NULL DEFAULT NULL,
                health_consent_at DATETIME NULL DEFAULT NULL,
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NULL DEFAULT NULL,
                approved_by INT UNSIGNED NULL DEFAULT NULL,
                approved_at DATETIME NULL DEFAULT NULL,
                converted_user_id INT UNSIGNED NULL DEFAULT NULL,
                converted_by INT UNSIGNED NULL DEFAULT NULL,
                converted_at DATETIME NULL DEFAULT NULL,
                KEY idx_pr_status (status, created_at),
                KEY idx_pr_tc (tc_no),
                KEY idx_pr_phone (phone),
                KEY idx_pr_guardian_phone (guardian_phone),
                KEY idx_pr_follow_up (follow_up_date),
                KEY idx_pr_term (term_id)
            )" . $tail,
            'pre_registration_notes' => "CREATE TABLE IF NOT EXISTS pre_registration_notes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                pre_registration_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL DEFAULT NULL,
                note TEXT NOT NULL,
                created_at DATETIME NOT NULL,
                KEY idx_prn_registration (pre_registration_id)
            )" . $tail,
            'pre_registration_links' => "CREATE TABLE IF NOT EXISTS pre_registration_links (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                token_hash CHAR(64) NOT NULL,
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                phone VARCHAR(20) NULL DEFAULT NULL,
                shared_at DATETIME NULL DEFAULT NULL,
                copied_at DATETIME NULL DEFAULT NULL,
                opened_at DATETIME NULL DEFAULT NULL,
                used_at DATETIME NULL DEFAULT NULL,
                revoked_at DATETIME NULL DEFAULT NULL,
                revoked_by INT UNSIGNED NULL DEFAULT NULL,
                pre_registration_id INT UNSIGNED NULL DEFAULT NULL,
                UNIQUE KEY uq_prl_token (token_hash),
                KEY idx_prl_expires (expires_at)
            )" . $tail,
        ];
    }

    public static function ready(\PDO $db): bool
    {
        foreach (self::TABLES as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                return false;
            }
        }
        return true;
    }

    /** @return list<string> eksik parçalar (migrasyon kartı) */
    public static function missing(\PDO $db): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                $out[] = $t . ' tablosu';
            }
        }
        try {
            $have = $db->query("SELECT action FROM permissions WHERE module = 'on_kayit'")->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Throwable $e) {
            $have = [];
        }
        foreach (array_diff(array_keys(self::PERMISSIONS), $have) as $action) {
            $out[] = 'on_kayit_' . $action . ' yetkisi';
        }
        return $out;
    }

    /** Migrasyon kartı «on_kayit»: tekrar çalıştırılabilir, mevcut veriye dokunmaz. */
    public static function apply(\PDO $db): string
    {
        $done = [];
        $has  = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        foreach (self::schemaSql() as $name => $sql) {
            $has->execute([$name]);
            if ((int) $has->fetchColumn() === 0) {
                $db->exec($sql);
                $done[] = $name . ' tablosu oluşturuldu';
            }
        }

        // Eski şemalarda permissions.module / action ENUM olabilir (değerler korunur; FinanceV2 ile aynı)
        foreach (['module', 'action'] as $colName) {
            $st = $db->prepare("SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
                                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = ?");
            $st->execute([$colName]);
            $col = $st->fetch(\PDO::FETCH_ASSOC);
            if ($col && strtolower((string) $col['DATA_TYPE']) === 'enum') {
                $db->exec("ALTER TABLE permissions MODIFY `{$colName}` VARCHAR(50) " . ($col['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL'));
                $done[] = "permissions.{$colName} VARCHAR(50) yapıldı";
            }
        }

        // Yetkiler yalnız ilk oluşturulduğunda dağıtılır (sonra Roller ekranından yönetilir). Silme Önbüro'da olmaz (v95).
        $roles = ['yonetici' => Roles::id('yonetici', $db), 'muhasebe' => Roles::id('muhasebe', $db)];
        $find  = $db->prepare("SELECT id FROM permissions WHERE module = 'on_kayit' AND action = ? LIMIT 1");
        $ins   = $db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES ('on_kayit', ?, ?)");
        $grant = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        $new   = 0;
        foreach (self::PERMISSIONS as $action => $label) {
            $find->execute([$action]);
            if ($find->fetchColumn()) {
                continue;
            }
            $ins->execute([$action, $label]);
            $find->execute([$action]);
            $pid = (int) ($find->fetchColumn() ?: 0);
            if ($pid > 0) {
                $new++;
                foreach (PermissionCatalog::NEW_PERM_DEFAULTS['on_kayit_' . $action] ?? [] as $role) {
                    if (($roles[$role] ?? 0) > 0) {
                        $grant->execute([$roles[$role], $pid]);
                    }
                }
            }
        }
        if ($new > 0) {
            $done[] = "{$new} yetki eklendi (yönetici ve Önbüro; silme yalnız yönetici)";
        }
        self::ensureDir();
        SchemaCache::forget();
        return $done ? implode(', ', $done) . '.' : 'Ön kayıt tabloları ve yetkileri zaten hazır.';
    }

    // ================================================================
    // SAF: FORM ALANLARI
    // ================================================================

    /** Tekil metin değeri; dizi/nesne gelirse '' (bozuk istek 500 vermesin). */
    public static function str(mixed $v): string
    {
        if (!is_scalar($v)) {
            return '';
        }
        $s = mb_scrub((string) $v, 'UTF-8');
        return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s));
    }

    private static function clean(mixed $v, string $type, int $max): string
    {
        $s = self::str($v);
        $s = match ($type) {
            'upper' => TrUpper::text($s),
            'multi' => TrUpper::text($s, true),
            'phone' => $s === '' ? '' : (Phone::normalize($s) ?? $s),
            'int'   => (string) max(0, (int) $s),
            'flag'  => $s !== '' && $s !== '0' ? '1' : '0',
            default => $s,
        };
        return rtrim(mb_substr($s, 0, $max, 'UTF-8'));
    }

    /**
     * POST'tan form_data alanlarını toplar (beyaz liste, uzunluk sınırı, BÜYÜK HARF, telefon biçimi).
     * Formda hiç gönderilmeyen tekil alan sonuçta YOKTUR (güncellemede eski değeri korunur: `$yeni + $eski`).
     * Veli dizileri her zaman döner; tümü boş veli kartları atılır, en çok 3 veli.
     * @return array<string,mixed>
     */
    public static function collect(array $post, bool $public): array
    {
        $out = [];
        foreach (self::FIELDS as $key => [$type, $max]) {
            if (array_key_exists($key, $post) && !($public && in_array($key, self::STAFF_ONLY, true))) {
                $out[$key] = self::clean($post[$key], $type, $max);
            }
        }

        $cols  = [];
        $count = 0;
        foreach (self::GUARDIAN_FIELDS as $key => $def) {
            $cols[$key] = is_array($post[$key] ?? null) ? array_values($post[$key]) : [];
            $count      = max($count, count($cols[$key]));
            $out[$key]  = [];
        }
        for ($i = 0; $i < min($count, 10) && count($out['veli_phone']) < self::MAX_GUARDIANS; $i++) {
            $g = [];
            foreach (self::GUARDIAN_FIELDS as $key => [$type, $max]) {
                $g[$key] = self::clean($cols[$key][$i] ?? '', $type, $max);
            }
            if ($g['veli_phone'] . $g['veli_first_name'] . $g['veli_last_name'] . $g['veli_tc_no'] === '') {
                continue;
            }
            foreach ($g as $key => $v) {
                $out[$key][] = $v;
            }
        }
        if ($public) {
            $out['veli_no_payment_reminder'] = array_fill(0, count($out['veli_phone']), '0');
        }
        if ($out['veli_phone'] && !in_array('1', $out['veli_is_primary'], true)) {
            $out['veli_is_primary'][0] = '1';
        }
        return $out;
    }

    /**
     * Doğrulama: alan => mesaj (veli hataları 'guardians'). $data = collect() (+ korunan eski alanlar).
     * $full false: kısa ön kayıt (ad, soyad, telefon, sınıf yeter; TC, doğum tarihi ve veli boş olabilir, yazıldıysa
     * biçimi denetlenir). Sınıf her zaman zorunludur.
     * @param array<string,list<array{name:string}>>|null $defs StudentDefinitions::grouped(); yalnız halka açık formda
     * @return array<string,string>
     */
    public static function validate(array $data, bool $public, array $post, ?array $defs = null, bool $full = true): array
    {
        $e = [];
        $v = static fn (string $k): string => is_string($data[$k] ?? null) ? $data[$k] : '';

        if ($v('first_name') === '') {
            $e['first_name'] = 'Ad zorunludur.';
        }
        if ($v('last_name') === '') {
            $e['last_name'] = 'Soyad zorunludur.';
        }
        if ($v('tc_no') === '') {
            if ($full) {
                $e['tc_no'] = 'TC Kimlik No zorunludur.';
            }
        } elseif (!preg_match('/^\d{11}$/D', $v('tc_no'))) {
            $e['tc_no'] = 'TC Kimlik No 11 haneli olmalıdır.';
        }
        if ($v('phone') === '') {
            $e['phone'] = 'Telefon zorunludur.';
        } elseif (!Phone::isValid($v('phone'))) {
            $e['phone'] = Phone::HINT . '.';
        }
        if ($v('school_grade') === '') {
            $e['school_grade'] = 'Sınıf zorunludur.';
        }
        if (($full || $v('birth_date') !== '') && ($p = self::birthDateProblem($v('birth_date'))) !== null) {
            $e['birth_date'] = $p;
        }
        if ($v('email') !== '' && !filter_var($v('email'), FILTER_VALIDATE_EMAIL)) {
            $e['email'] = 'E-posta adresi geçerli değil.';
        }
        foreach ([['gender', self::GENDERS, 'Cinsiyet'], ['blood_type', self::BLOOD_TYPES, 'Kan grubu'],
                  ['school_grade', StudentExcel::knownGrades(), 'Okul sınıfı']] as [$k, $list, $label]) {
            if ($v($k) !== '' && !in_array($v($k), $list, true)) {
                $e[$k] = $label . ' listeden seçilmeli.';
            }
        }
        if ($public) {
            if ($v('reference_source') !== '' && !isset(self::PUBLIC_REFERENCES[$v('reference_source')])) {
                $e['reference_source'] = '«Bizi nereden duydunuz?» listeden seçilmeli.';
            } elseif ((self::REFERENCE_DETAILS[$v('reference_source')][1] ?? false) && $v('reference_detail') === '') {
                $e['reference_detail'] = 'Arkadaşınızın adını yazın.';
            }
            foreach (self::DEFINITION_FIELDS as $k => [$cat, $label]) {
                if ($v($k) !== '' && !in_array($v($k), array_column($defs[$cat] ?? [], 'name'), true)) {
                    $e[$k] = $label . ' listeden seçilmeli.';
                }
            }
        }
        $e += IlIlce::validate($v('city'), $v('district'));

        if (($g = self::guardianProblem($data, $public, $full)) !== null) {
            $e['guardians'] = $g;
        }

        if ($public) {
            if (!self::accepted($post['kvkk_onay'] ?? null)) {
                $e['kvkk_onay'] = 'Devam etmek için aydınlatma metnini okuyup onaylayın.';
            }
            if ($v('health_notes') !== '' && !self::accepted($post['saglik_onay'] ?? null)) {
                $e['saglik_onay'] = 'Sağlık notu yazdıysanız bu bilgi için ayrıca onay verin.';
            }
        }
        return $e;
    }

    /**
     * Halka açık formda ek yazıyı referansa katar: «ARKADAŞ TAVSİYESİ: AHMET YILMAZ». Böylece ön kayıt penceresinde
     * ve resmi kayıtta öğrenci kartındaki Referans'ta görünür (ayrı kolon yok). Başka seçenekte yazılan ek atılır.
     */
    public static function foldReference(array $data): array
    {
        $src    = (string) ($data['reference_source'] ?? '');
        $detail = (string) ($data['reference_detail'] ?? '');
        if ($detail !== '' && isset(self::REFERENCE_DETAILS[$src])) {
            $data['reference_source'] = $src . ': ' . $detail;
        }
        unset($data['reference_detail']);
        return $data;
    }

    /** Resmi kayıt için eksik ya da hatalı kalan bilgiler (pencerede gösterilir). @return list<string> */
    public static function missingForRegistration(array $data): array
    {
        $labels = ['tc_no' => 'TC Kimlik No', 'birth_date' => 'doğum tarihi', 'guardians' => 'veli bilgileri'];
        return array_values(array_intersect_key($labels, self::validate($data, false, [])));
    }

    public static function accepted(mixed $v): bool
    {
        return is_scalar($v) && in_array(strtolower(trim((string) $v)), ['1', 'on', 'evet', 'true'], true);
    }

    private static function birthDateProblem(string $date): ?string
    {
        if ($date === '') {
            return 'Doğum tarihi zorunludur.';
        }
        if (!self::isDate($date)) {
            return 'Doğum tarihi geçerli değil.';
        }
        $year = (int) substr($date, 0, 4);
        $now  = (int) date('Y');
        return $year < $now - 80 || $year > $now - 5 ? 'Doğum tarihini kontrol edin.' : null;
    }

    public static function isDate(string $d): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $d, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function guardianProblem(array $data, bool $public, bool $full = true): ?string
    {
        $at = static fn (string $k, int $i): string => (string) ($data[$k][$i] ?? '');
        $n  = is_array($data['veli_phone'] ?? null) ? count($data['veli_phone']) : 0;
        if ($n === 0) {
            return !$full ? null : '1. velinin yakınlık, ad, soyad ve telefon bilgileri zorunludur.';
        }
        $phones = $tcs = [];
        for ($i = 0; $i < $n; $i++) {
            $no    = ($i + 1) . '. veli: ';
            $phone = $at('veli_phone', $i);
            if (!in_array($at('veli_relationship', $i), self::RELATIONS, true)) {
                return $no . 'yakınlık seçilmeli.';
            }
            if ($full && ($i === 0 || $public)) {
                if ($at('veli_first_name', $i) === '') {
                    return $no . 'ad zorunludur.';
                }
                if ($at('veli_last_name', $i) === '') {
                    return $no . 'soyad zorunludur.';
                }
            }
            if ($phone === '' && $full) {
                return $no . 'telefon zorunludur.';
            }
            if ($phone !== '' && !Phone::isValid($phone)) {
                return $no . 'telefon 0 olmadan 10 rakam olmalı (5xx xxx xx xx).';
            }
            if ($phone !== '' && in_array($phone, $phones, true)) {
                return $no . 'aynı telefon iki veliye yazılamaz.';
            }
            $phones[] = $phone;
            $tc = $at('veli_tc_no', $i);
            if ($tc === '') {
                continue;
            }
            if (!preg_match('/^\d{11}$/D', $tc)) {
                return $no . 'TC Kimlik No 11 rakam olmalı.';
            }
            if ($tc === ($data['tc_no'] ?? '')) {
                return $no . 'TC öğrencinin TC\'si ile aynı olamaz.';
            }
            if (in_array($tc, $tcs, true)) {
                return $no . 'aynı TC iki farklı veliye yazılamaz.';
            }
            $tcs[] = $tc;
        }
        return null;
    }

    /** TC sağlama basamakları tutuyor mu? Yalnız UYARI içindir, kayıt engellemez. */
    public static function tcChecksumOk(string $tc): bool
    {
        if (!preg_match('/^[1-9]\d{10}$/D', $tc)) {
            return false;
        }
        $d    = array_map('intval', str_split($tc));
        $odd  = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $even = $d[1] + $d[3] + $d[5] + $d[7];
        return ((($odd * 7 - $even) % 10) + 10) % 10 === $d[9] && array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }

    /** @return array<string,mixed> */
    public static function decode(?string $json): array
    {
        $d = json_decode((string) $json, true);
        return is_array($d) ? $d : [];
    }

    /** Personel eklemediyse kaydın nereden geldiği (panelden eklenen: boş). */
    public static function sourceLabel(?string $source): string
    {
        return ['link' => 'Link ile geldi', 'web' => 'Web sitesinden geldi'][(string) $source] ?? '';
    }

    public static function statusLabel(?string $status): string
    {
        return self::STATUSES[(string) $status] ?? (string) $status;
    }

    /** Takip (yeniden arama) tarihi durumu: '' | bugun | gecikti | ileri */
    public static function followUpState(?string $date, ?string $today = null): string
    {
        $d = substr((string) $date, 0, 10);
        if (!self::isDate($d)) {
            return '';
        }
        return ['gecikti', 'bugun', 'ileri'][($d <=> ($today ?? date('Y-m-d'))) + 1];
    }

    // ================================================================
    // SAF: LİNK
    // ================================================================

    /** Ham jeton (base64url, 32 bayt); yalnız bir kez, oluşturan yanıtta döner. */
    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function isToken(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function normHours(mixed $h): int
    {
        $h = (int) self::str($h);
        return isset(self::LINK_HOURS[$h]) ? $h : self::DEFAULT_LINK_HOURS;
    }

    /** @return 'ok'|'yok'|'suresi_doldu'|'kullanildi'|'iptal' */
    public static function linkState(?array $row, ?int $now = null, bool $submitting = false): string
    {
        if (!$row) {
            return 'yok';
        }
        if (!empty($row['used_at'])) {
            return 'kullanildi';
        }
        if (!empty($row['revoked_at'])) {
            return 'iptal';
        }
        $exp = strtotime((string) ($row['expires_at'] ?? ''));
        if ($exp === false || $exp + ($submitting ? self::SUBMIT_GRACE : 0) < ($now ?? time())) {
            return 'suresi_doldu';
        }
        return 'ok';
    }

    /** «25 Aralık Cuma 14:30» */
    public static function expiresText(string $expiresAt): string
    {
        $ts = strtotime($expiresAt);
        return $ts === false ? '' : date_tr('j F l H:i', $ts);
    }

    /** WhatsApp mesajı; panelde $url yerine «{link}» verilir, adresi istemci yerleştirir. */
    public static function shareMessage(string $institution, string $url, string $expiresText): string
    {
        return "Merhaba, {$institution} ön kayıt formunuz hazır.\n\n"
            . "Aşağıdaki bağlantıya dokunup bilgilerinizi birkaç dakikada doldurabilirsiniz:\n{$url}\n\n"
            . "Bağlantı size özeldir ve yalnız bir kez kullanılabilir. Son geçerlilik: {$expiresText}";
    }

    // ================================================================
    // DB: LİNK
    // ================================================================

    /** @return array{id:int,token:string,expires_at:string} */
    public static function createLink(\PDO $db, int $hours, ?int $userId): array
    {
        $now = time();
        // Kullanılmamış eski linkleri temizle (kullanılan link kaydıyla birlikte kalır)
        $db->prepare("DELETE FROM pre_registration_links WHERE used_at IS NULL AND created_at < ? AND expires_at < ?")
           ->execute([date('Y-m-d H:i:s', $now - self::LINK_KEEP_DAYS * 86400), date('Y-m-d H:i:s', $now)]);

        $token   = self::newToken();
        $expires = date('Y-m-d H:i:s', $now + $hours * 3600);
        $db->prepare("INSERT INTO pre_registration_links (token_hash, created_by, created_at, expires_at) VALUES (?, ?, ?, ?)")
           ->execute([self::hashToken($token), $userId ?: null, date('Y-m-d H:i:s', $now), $expires]);
        return ['id' => (int) $db->lastInsertId(), 'token' => $token, 'expires_at' => $expires];
    }

    public static function findLink(\PDO $db, string $token): ?array
    {
        if (!self::isToken($token)) {
            return null;
        }
        $st = $db->prepare("SELECT * FROM pre_registration_links WHERE token_hash = ? LIMIT 1");
        $st->execute([self::hashToken($token)]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    public static function findLinkById(\PDO $db, int $id): ?array
    {
        $st = $db->prepare("SELECT * FROM pre_registration_links WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /** Linki tüketir (kayıtla aynı transaction içinde çağrılır). false = bu arada kullanılmış / iptal edilmiş. */
    public static function consumeLink(\PDO $db, int $linkId, ?int $now = null): bool
    {
        $now ??= time();
        $st = $db->prepare("UPDATE pre_registration_links SET used_at = ?
                            WHERE id = ? AND used_at IS NULL AND revoked_at IS NULL AND expires_at >= ?");
        $st->execute([date('Y-m-d H:i:s', $now), $linkId, date('Y-m-d H:i:s', $now - self::SUBMIT_GRACE)]);
        return $st->rowCount() === 1;
    }

    /**
     * Gönderilmiş (paylaşılan ya da kopyalanan), henüz doldurulmamış linkler; süresi dolanlar 7 gün görünür.
     * @return list<array<string,mixed>> + creator_name, state
     */
    public static function sentLinks(\PDO $db): array
    {
        $st = $db->prepare("
            SELECT l.id, l.created_by, l.created_at, l.expires_at, l.phone, l.shared_at, l.copied_at, l.opened_at,
                   l.used_at, l.revoked_at, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS creator_name
            FROM pre_registration_links l
            LEFT JOIN users u ON u.id = l.created_by
            WHERE l.used_at IS NULL AND l.revoked_at IS NULL AND l.expires_at >= ?
              AND (l.shared_at IS NOT NULL OR l.copied_at IS NOT NULL)
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT 100");
        $st->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['state'] = self::linkState($r);
        }
        return $rows;
    }

    // ================================================================
    // DB: KAYIT
    // ================================================================

    /** form_data'dan tablo kolonları (listeleme/arama kopyaları). @return array<string,mixed> */
    public static function columnsFrom(array $data): array
    {
        $v = static fn (string $k): string => is_string($data[$k] ?? null) ? $data[$k] : '';
        $guardian = trim(($data['veli_first_name'][0] ?? '') . ' ' . ($data['veli_last_name'][0] ?? ''));
        return [
            'term_id'        => (int) ($data['term_id'] ?? 0) ?: null,
            'first_name'     => $v('first_name'),
            'last_name'      => $v('last_name'),
            'tc_no'          => $v('tc_no') ?: null,
            'phone'          => $v('phone') ?: null,
            'birth_date'     => self::isDate($v('birth_date')) ? $v('birth_date') : null,
            'school_grade'   => $v('school_grade') ?: null,
            'school_name'    => $v('school_name') ?: null,
            'guardian_name'  => $guardian ?: null,
            'guardian_phone' => ($data['veli_phone'][0] ?? '') ?: null,
            'form_data'      => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ];
    }

    /** @param array<string,mixed> $extra ek kolonlar (yalnız kod içinden; adları SQL'e girer) */
    public static function insert(\PDO $db, array $data, array $extra): int
    {
        $row = $extra + self::columnsFrom($data) + ['created_at' => date('Y-m-d H:i:s')];
        $db->prepare('INSERT INTO pre_registrations (' . implode(', ', array_keys($row)) . ') VALUES ('
            . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $db->lastInsertId();
    }

    /** Resmi kayda dönüşmemiş kaydı günceller. false = kayıt yok ya da bu arada resmileşti. */
    public static function update(\PDO $db, int $id, array $data, array $extra): bool
    {
        $lock = $db->prepare("SELECT status FROM pre_registrations WHERE id = ?" . ($db->inTransaction() ? ' FOR UPDATE' : ''));
        $lock->execute([$id]);
        $status = $lock->fetchColumn();
        if ($status === false || $status === 'resmi') {
            return false;
        }
        $row = $extra + self::columnsFrom($data) + ['updated_at' => date('Y-m-d H:i:s')];
        $db->prepare('UPDATE pre_registrations SET ' . implode(' = ?, ', array_keys($row)) . " = ? WHERE id = ? AND status <> 'resmi'")
           ->execute([...array_values($row), $id]);
        return true;
    }

    public static function addNote(\PDO $db, int $id, string $note, ?int $userId): void
    {
        $note = mb_substr(TrUpper::text($note, true), 0, 2000);
        if ($note === '') {
            return;
        }
        $db->prepare("INSERT INTO pre_registration_notes (pre_registration_id, user_id, note, created_at) VALUES (?, ?, ?, ?)")
           ->execute([$id, $userId ?: null, $note, date('Y-m-d H:i:s')]);
    }

    /** @return list<array{note:string,user_name:string,created_at:string}> en yeni üstte */
    public static function notes(\PDO $db, int $id): array
    {
        $st = $db->prepare("
            SELECT n.id, n.note, n.created_at, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS user_name
            FROM pre_registration_notes n
            LEFT JOIN users u ON u.id = n.user_id
            WHERE n.pre_registration_id = ?
            ORDER BY n.id DESC");
        $st->execute([$id]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Satır + creator_name, term_name, note_count, last_note, last_note_at (tek sorgu). */
    private static function rowSql(string $where, string $tail): string
    {
        return "SELECT p.*, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS creator_name,
                       t.name AS term_name, COALESCE(nc.note_count, 0) AS note_count, ln.note AS last_note, ln.created_at AS last_note_at
                FROM pre_registrations p
                LEFT JOIN users u ON u.id = p.created_by
                LEFT JOIN terms t ON t.id = p.term_id
                LEFT JOIN (
                    SELECT pre_registration_id, COUNT(*) AS note_count, MAX(id) AS last_id
                    FROM pre_registration_notes GROUP BY pre_registration_id
                ) nc ON nc.pre_registration_id = p.id
                LEFT JOIN pre_registration_notes ln ON ln.id = nc.last_id
                WHERE {$where} {$tail}";
    }

    public static function find(\PDO $db, int $id): ?array
    {
        $st = $db->prepare(self::rowSql('p.id = ?', 'LIMIT 1'));
        $st->execute([$id]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array<string,mixed>> onay bekleyen form taslakları, en yeni üstte */
    public static function drafts(\PDO $db): array
    {
        return $db->query(self::rowSql("p.status = 'taslak'", 'ORDER BY p.created_at DESC, p.id DESC LIMIT 200'))->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Süzgeç → WHERE (saf). Taslaklar kendi alanındadır; listede yalnız durum=taslak seçilince görünür.
     * @param array{ara:string,durum:string,sinif:string,donem:int,takip:string} $f
     * @return array{0:string,1:list<mixed>}
     */
    public static function whereFor(array $f, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $open   = "'" . implode("','", self::OPEN_STATUSES) . "'";
        $where  = $f['durum'] === 'taslak' ? [] : ["p.status <> 'taslak'"];
        $args   = [];
        if ($f['durum'] === '') {
            $where[] = "p.status IN ({$open})";
        } elseif ($f['durum'] !== 'hepsi') {
            $where[] = 'p.status = ?';
            $args[]  = $f['durum'];
        }
        if ($f['sinif'] !== '') {
            $where[] = 'p.school_grade = ?';
            $args[]  = $f['sinif'];
        }
        if ($f['donem'] > 0) {
            $where[] = 'p.term_id = ?';
            $args[]  = $f['donem'];
        }
        if ($f['takip'] !== '') {
            $where[] = "p.status IN ({$open}) AND p.follow_up_date " . ['bugun' => '=', 'gecikti' => '<', 'ileri' => '>'][$f['takip']] . ' ?';
            $args[]  = $today;
        }
        if ($f['ara'] !== '') {
            $like = static fn (string $s): string => '%' . addcslashes($s, '\\%_') . '%';
            if (preg_match('/^[\d\s()+\-]+$/', $f['ara']) && ($digits = (string) preg_replace('/\D/', '', $f['ara'])) !== '') {
                $phone   = $like(Phone::searchDigits($digits) ?: $digits);
                $where[] = '(p.tc_no LIKE ? OR p.phone LIKE ? OR p.guardian_phone LIKE ?)';
                array_push($args, $like($digits), $phone, $phone);
            } else {
                $q       = $like(TrUpper::text($f['ara']));
                $where[] = "(CONCAT(p.first_name, ' ', p.last_name) LIKE ? OR p.guardian_name LIKE ? OR p.school_name LIKE ?)";
                array_push($args, $q, $q, $q);
            }
        }
        return [implode(' AND ', $where), $args];
    }

    /** @return array{rows:list<array<string,mixed>>,total:int} takip günü gelenler üstte, sonra en yeni */
    public static function search(\PDO $db, array $filters, int $limit, int $offset): array
    {
        [$where, $args] = self::whereFor($filters);
        $st = $db->prepare("SELECT COUNT(*) FROM pre_registrations p WHERE {$where}");
        $st->execute($args);
        $total = (int) $st->fetchColumn();
        $open  = "'" . implode("','", self::OPEN_STATUSES) . "'";
        $st = $db->prepare(self::rowSql($where, "ORDER BY (p.follow_up_date IS NOT NULL AND p.follow_up_date <= ? AND p.status IN ({$open})) DESC,
            p.created_at DESC, p.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset)));
        $st->execute([...$args, date('Y-m-d')]);
        return ['rows' => $st->fetchAll(\PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** @return array{taslak:int,bugun:int,gecikti:int,devam:int,resmi_bu_ay:int} */
    public static function counts(\PDO $db): array
    {
        $open = "status IN ('" . implode("','", self::OPEN_STATUSES) . "')";
        $st = $db->prepare("
            SELECT SUM(status = 'taslak') AS taslak,
                   SUM({$open} AND follow_up_date = ?) AS bugun,
                   SUM({$open} AND follow_up_date < ?) AS gecikti,
                   SUM({$open}) AS devam,
                   SUM(status = 'resmi' AND converted_at >= ?) AS resmi_bu_ay
            FROM pre_registrations");
        $st->execute([date('Y-m-d'), date('Y-m-d'), date('Y-m-01 00:00:00')]);
        return array_map('intval', $st->fetch(\PDO::FETCH_ASSOC) ?: []) + ['taslak' => 0, 'bugun' => 0, 'gecikti' => 0, 'devam' => 0, 'resmi_bu_ay' => 0];
    }

    /**
     * Mükerrer kayıt uyarıları (yalnız personel görür; kaydı engellemez).
     * @return list<array{text:string,url?:string}> url APP_BASE'siz panel yolu
     */
    public static function warnings(\PDO $db, array $row): array
    {
        if (($row['status'] ?? '') === 'resmi') {
            return [];
        }
        $out   = [];
        $tc    = (string) ($row['tc_no'] ?? '');
        $phone = (string) ($row['phone'] ?? '');
        $name  = static fn (array $r): string => trim($r['first_name'] . ' ' . $r['last_name']);

        if ($tc !== '' && !self::tcChecksumOk($tc)) {
            $out[] = ['text' => 'TC Kimlik No sağlaması tutmuyor; rakamları kontrol edin.'];
        }
        $userSql = "SELECT u.id, u.first_name, u.last_name, u.role_id, r.label FROM users u JOIN roles r ON r.id = u.role_id WHERE ";
        $user = static function (array $u, string $what) use ($name): array {
            $w = ['text' => "Bu {$what} sistemde kayıtlı: {$name($u)} ({$u['label']})."];
            return (int) $u['role_id'] === Roles::student() ? $w + ['url' => '/panel/ogrenci/' . (int) $u['id']] : $w;
        };
        $seen = 0;
        if ($tc !== '') {
            $st = $db->prepare($userSql . 'u.tc_no = ? LIMIT 1');
            $st->execute([$tc]);
            if ($u = $st->fetch(\PDO::FETCH_ASSOC)) {
                $seen  = (int) $u['id'];
                $out[] = $user($u, 'TC Kimlik No');
            }
        }
        if ($phone !== '') {
            $st = $db->prepare($userSql . 'u.phone IN (?, ?) AND u.id <> ? ORDER BY u.id LIMIT 3');
            $st->execute([...Phone::eqParams($phone), $seen]);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $u) {
                $out[] = $user($u, 'öğrenci telefonu');
            }
        }
        $st = $db->prepare("SELECT id, first_name, last_name, status, tc_no FROM pre_registrations
                            WHERE id <> ? AND ((tc_no = ? AND tc_no <> '') OR (phone = ? AND phone <> '')) ORDER BY id DESC LIMIT 5");
        $st->execute([(int) ($row['id'] ?? 0), $tc, $phone]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $out[] = [
                'text' => 'Aynı ' . ($tc !== '' && $p['tc_no'] === $tc ? 'TC Kimlik No' : 'telefon') . " ile başka ön kayıt var: {$name($p)} (" . self::statusLabel($p['status']) . ').',
                'url'  => '/panel/on-kayit?ac=' . (int) $p['id'],
            ];
        }
        return $out;
    }

    // ================================================================
    // FOTOĞRAF (web'e kapalı klasör)
    // ================================================================

    public static function ensureDir(): bool
    {
        $dir = self::root() . '/' . self::PHOTO_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return false;
        }
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "# Ön kayıt fotoğrafları web'e kapalıdır\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }
        return is_writable($dir);
    }

    private static function root(): string
    {
        return defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
    }

    /** Yüklenen fotoğraf: dosya yoksa ext/error null; sorunluysa error dolu. @return array{ext:?string,error:?string} */
    public static function checkPhoto(mixed $file): array
    {
        $err = is_array($file) ? ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            return ['ext' => null, 'error' => null];
        }
        if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (is_int($file['size'] ?? null) && $file['size'] > self::PHOTO_MAX)) {
            return ['ext' => null, 'error' => 'Fotoğraf 2 MB\'dan büyük olamaz.'];
        }
        $tmp = $file['tmp_name'] ?? null;
        if ($err !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
            return ['ext' => null, 'error' => 'Fotoğraf yüklenemedi; yeniden deneyin.'];
        }
        $ext  = self::PHOTO_TYPES[(string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp)] ?? null;
        $info = $ext !== null ? @getimagesize($tmp) : false;
        if ($ext === null || !$info || !isset(self::PHOTO_TYPES[$info['mime'] ?? ''])) {
            return ['ext' => null, 'error' => 'Yalnız JPG, PNG veya WebP fotoğraf yüklenebilir.'];
        }
        return ['ext' => $ext, 'error' => null];
    }

    /** checkPhoto'dan geçen dosyayı rastgele adla saklar; göreli yolu döner. */
    public static function storePhoto(array $file, string $ext): string
    {
        $rel = self::PHOTO_DIR . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!self::ensureDir() || !move_uploaded_file((string) $file['tmp_name'], self::root() . '/' . $rel)) {
            throw new \RuntimeException('Ön kayıt fotoğrafı kaydedilemedi.');
        }
        return $rel;
    }

    /** Saklanan fotoğrafın tam yolu; yol kalıba uymuyorsa ya da dosya yoksa null. */
    public static function photoFile(?string $rel): ?string
    {
        if (!preg_match('#^' . self::PHOTO_DIR . '/[a-f0-9]{32}\.(jpg|png|webp)$#D', (string) $rel)) {
            return null;
        }
        $abs = self::root() . '/' . $rel;
        return is_file($abs) ? $abs : null;
    }

    public static function deletePhoto(?string $rel): void
    {
        if (($abs = self::photoFile($rel)) !== null) {
            @unlink($abs);
        }
    }

    // ================================================================
    // ADRES
    // ================================================================

    /** Paylaşılan linkin kökü (HomeController::siteOrigin ile aynı kural). */
    public static function siteOrigin(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'bilgetercih.com');
        if (str_contains(strtolower($host), 'bilgetercih.com')) {
            return 'https://bilgetercih.com';
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        return ($https ? 'https' : 'http') . '://' . $host . (defined('APP_BASE') ? APP_BASE : '');
    }
}
