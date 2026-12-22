<?php
/**
 * DersProgrami — Ders Programı modülünün çekirdeği (v46, 1. aşama: temel ve tanımlar)
 *
 * Program her dönem için ayrı bir «çalışma kopyası» olarak dp_ tablolarında tutulur
 * (dp_tables.term_id). Öğretmen, ders ve şube kayıtları mevcut sistemden gelir
 * (users + teacher_branches, courses, classes); modül bunları listeler, hızlı ekler
 * ve kendi sırasını / kısa adını / programdan çıkarma bilgisini dp_ tablolarında tutar.
 *
 * Geri al / yinele: her değişiklik bir «işlem» olarak dp_changes'e önceki (b) ve
 * sonraki (a) hâliyle yazılır. İşlem = op listesi: {t: tablo, k: anahtar, b: önceki|null, a: sonraki|null}
 *   b=null → satır eklendi, a=null → satır silindi, ikisi dolu → güncellendi.
 * Yalnız WRITABLE listesindeki tablo/kolonlara yazılabilir (kolon adları SQL'e
 * yalnız buradan girer). Ders / şube / öğretmen hesabı gibi ana kayıtlar geri
 * alındığında silinmez: programdaki satırı «çıkarıldı» olur (plan kararı).
 *
 * Aynı anda iki kişi: her değişiklik dp_tables.rev sayacını kilitleyip (FOR UPDATE)
 * istemcinin bildirdiği sayaçla karşılaştırır; tutmazsa DersProgramiStale fırlatılır.
 *
 * Migrasyon kartı: «ders_programi» (SuperAdminController) → apply(). Kart çalışana
 * kadar ready() false döner ve modül yalnız kurulum notu gösterir.
 */
class DersProgramiStale extends \RuntimeException
{
}

/** Kullanıcının düzeltmesi gereken giriş hatası (alan adıyla). */
class DersProgramiInput extends \DomainException
{
    public string $field;

    public function __construct(string $message, string $field = '')
    {
        parent::__construct($message);
        $this->field = $field;
    }
}

class DersProgrami
{
    /** Kartın kurduğu tablolar. */
    public const TABLES = [
        'dp_tables', 'dp_periods', 'dp_courses', 'dp_classes', 'dp_class_days', 'dp_teachers',
        'dp_lessons', 'dp_placements', 'dp_closed', 'dp_changes', 'dp_versions',
    ];

    /** courses tablosuna eklenen kolonlar. */
    public const COURSE_COLUMNS = [
        'placement_pattern' => 'VARCHAR(20) NULL',
        'group_name'        => 'VARCHAR(40) NULL',
    ];

    /** Yetkiler: modül dp, eylem => etiket (ilk oluşturulduğunda yönetici rolüne verilir). */
    public const PERMISSIONS = [
        'read'    => 'Ders Programı — Gör',
        'update'  => 'Ders Programı — Düzenle',
        'publish' => 'Ders Programı — Yayınla',
    ];

    /** Kurumun zil saatleri (başlangıç). Bitişler ders süresiyle hesaplanır (fillEnds). */
    public const DEFAULT_STARTS = [
        '09:00', '09:45', '10:30', '11:15', '12:00', '12:45', '13:30',
        '14:15', '15:00', '15:45', '16:20', '17:05', '17:50', '18:30',
    ];

    /** Gün adları (Türkçe BÜYÜK HARF). */
    public const DAY_NAMES = [
        1 => ['PAZARTESİ', 'PT'],
        2 => ['SALI', 'SA'],
        3 => ['ÇARŞAMBA', 'ÇA'],
        4 => ['PERŞEMBE', 'PE'],
        5 => ['CUMA', 'CU'],
        6 => ['CUMARTESİ', 'CT'],
        7 => ['PAZAR', 'PA'],
    ];

    public const MAX_DAYS         = 7;
    public const MAX_PERIODS      = 18;
    public const DEFAULT_DAYS     = 6;
    public const DEFAULT_PERIODS  = 14;
    public const DEFAULT_SHORTLEN = 6;
    public const MIN_SHORTLEN     = 2;
    public const MAX_SHORTLEN     = 12;
    public const MAX_HOURS        = 40;
    public const DEFAULT_LESSON   = 40;    // ders süresi (dk); kışın/ramazanda 30'a iner
    public const MIN_LESSON       = 20;
    public const MAX_LESSON       = 90;
    public const HISTORY_KEEP     = 1000;  // en çok adım
    public const HISTORY_DAYS     = 90;    // en eski adım (gün)
    public const HISTORY_SHOWN    = 200;   // pencerede listelenen
    public const PRESENCE_SECONDS = 120;   // «şu an düzenliyor» süresi

    /** Yeni derslere sırayla verilen renkler (ızgarada dersin kendi rengi; 3. aşamada kullanılır). */
    public const COURSE_COLORS = [
        '#2563eb', '#16a34a', '#d97706', '#7c3aed', '#dc2626', '#0891b2', '#db2777',
        '#65a30d', '#ea580c', '#4f46e5', '#0d9488', '#9333ea', '#ca8a04', '#e11d48',
    ];

    /**
     * Geri alma motorunun yazabildiği tablo ve kolonlar.
     * key: satırı bulan kolonlar; insert: satır ekleme/silme serbest mi; stamp: eklerken created_at.
     */
    private const WRITABLE = [
        'dp_tables'        => ['key' => ['id'], 'cols' => ['day_count', 'period_count', 'short_len', 'assign_mode', 'lesson_minutes', 'auto_settings']],
        'dp_periods'       => ['key' => ['id'], 'cols' => ['start_time', 'end_time', 'long_name', 'short_name']],
        'dp_courses'       => ['key' => ['id'], 'cols' => ['sort_order', 'removed']],
        'dp_classes'       => ['key' => ['id'], 'cols' => ['sort_order', 'removed']],
        'dp_teachers'      => ['key' => ['id'], 'cols' => ['short_name', 'sort_order', 'removed', 'settings']],
        'dp_class_days'    => ['key' => ['table_id', 'class_id', 'day_no'], 'cols' => ['first_period', 'last_period'], 'insert' => true],
        'dp_lessons'       => ['key' => ['id'], 'cols' => ['table_id', 'class_id', 'course_id', 'hours', 'pattern', 'teacher_id', 'group_id', 'sort_order'], 'insert' => true],
        // 3. aşama: program ızgarası (ders saati başına bir satır; ortak derste grubun her sınıfına aynı hücre)
        'dp_placements'    => ['key' => ['lesson_id', 'day_no', 'period_no'], 'cols' => ['table_id', 'block_no', 'locked'], 'insert' => true],
        // Kapalı saatler (F8): owner_type 'ogretmen' | 'sinif'
        'dp_closed'        => ['key' => ['table_id', 'owner_type', 'owner_id', 'day_no', 'period_no'], 'cols' => [], 'insert' => true],
        'courses'          => ['key' => ['id'], 'cols' => ['name', 'code', 'weekly_hours', 'placement_pattern', 'group_name']],
        'classes'          => ['key' => ['id'], 'cols' => ['name']],
        'users'            => ['key' => ['id'], 'cols' => ['first_name', 'last_name']],
        'teacher_branches' => ['key' => ['user_id', 'course_id'], 'cols' => [], 'insert' => true, 'stamp' => true],
    ];

    // ================================================================
    // ŞEMA / MİGRASYON
    // ================================================================

    /** @return array{tables: array<string,bool>, columns: array<string,bool>, perms: array<string,bool>} */
    public static function inspect(\PDO $db): array
    {
        $tables = [];
        foreach (self::TABLES as $t) {
            $tables[$t] = SchemaCache::tableExists($db, $t);
        }
        $cols = [];
        foreach (array_keys(self::COURSE_COLUMNS) as $c) {
            $cols[$c] = SchemaCache::columnExists($db, 'courses', $c);
        }
        $perms = [];
        try {
            $st = $db->prepare("SELECT action FROM permissions WHERE module = 'dp'");
            $st->execute();
            $have = array_flip(array_map('strval', $st->fetchAll(\PDO::FETCH_COLUMN)));
        } catch (\Throwable $e) {
            $have = [];
        }
        foreach (array_keys(self::PERMISSIONS) as $a) {
            $perms[$a] = isset($have[$a]);
        }
        require_once __DIR__ . '/DersProgramiYayin.php';
        $yayin = ($tables['dp_versions'] ?? false) && ($tables['dp_tables'] ?? false) ? DersProgramiYayin::inspect($db) : ['dp_versions.status' => false];
        return ['tables' => $tables, 'columns' => $cols, 'perms' => $perms, 'yayin' => $yayin];
    }

    public static function isApplied(array $in): bool
    {
        return !in_array(false, $in['tables'], true)
            && !in_array(false, $in['columns'], true)
            && !in_array(false, $in['perms'], true)
            && !in_array(false, $in['yayin'] ?? [], true);
    }

    /** Modül kullanılabilir mi (tablolar + courses kolonları). */
    public static function ready(\PDO $db): bool
    {
        foreach (self::TABLES as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                return false;
            }
        }
        foreach (array_keys(self::COURSE_COLUMNS) as $c) {
            if (!SchemaCache::columnExists($db, 'courses', $c)) {
                return false;
            }
        }
        return SchemaCache::columnExists($db, 'dp_tables', 'lesson_minutes');
    }

    /**
     * CREATE TABLE ifadeleri (saf; test edilir). Yabancı anahtar yok; tümü IF NOT EXISTS.
     * @return array<string,string>
     */
    public static function schemaSql(): array
    {
        $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        return [
            'dp_tables' => "CREATE TABLE IF NOT EXISTS dp_tables (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                term_id INT UNSIGNED NOT NULL,
                day_count TINYINT UNSIGNED NOT NULL DEFAULT " . self::DEFAULT_DAYS . ",
                period_count TINYINT UNSIGNED NOT NULL DEFAULT " . self::DEFAULT_PERIODS . ",
                short_len TINYINT UNSIGNED NOT NULL DEFAULT " . self::DEFAULT_SHORTLEN . ",
                assign_mode VARCHAR(10) NOT NULL DEFAULT 'ders',
                lesson_minutes TINYINT UNSIGNED NOT NULL DEFAULT " . self::DEFAULT_LESSON . ",
                auto_settings TEXT NULL,
                rev INT UNSIGNED NOT NULL DEFAULT 0,
                editor_id INT UNSIGNED NULL,
                editor_seen_at DATETIME NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                UNIQUE KEY uq_dp_tables_term (term_id)
            )" . $tail,
            'dp_periods' => "CREATE TABLE IF NOT EXISTS dp_periods (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                kind VARCHAR(4) NOT NULL,
                no TINYINT UNSIGNED NOT NULL,
                start_time VARCHAR(5) NULL,
                end_time VARCHAR(5) NULL,
                long_name VARCHAR(20) NULL,
                short_name VARCHAR(4) NULL,
                UNIQUE KEY uq_dp_periods (table_id, kind, no)
            )" . $tail,
            'dp_courses' => "CREATE TABLE IF NOT EXISTS dp_courses (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                course_id INT UNSIGNED NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                removed TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY uq_dp_courses (table_id, course_id)
            )" . $tail,
            'dp_classes' => "CREATE TABLE IF NOT EXISTS dp_classes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                removed TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY uq_dp_classes (table_id, class_id)
            )" . $tail,
            'dp_class_days' => "CREATE TABLE IF NOT EXISTS dp_class_days (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NOT NULL,
                day_no TINYINT UNSIGNED NOT NULL,
                first_period TINYINT UNSIGNED NOT NULL DEFAULT 0,
                last_period TINYINT UNSIGNED NOT NULL DEFAULT 0,
                UNIQUE KEY uq_dp_class_days (table_id, class_id, day_no)
            )" . $tail,
            'dp_teachers' => "CREATE TABLE IF NOT EXISTS dp_teachers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                short_name VARCHAR(20) NULL,
                sort_order INT NOT NULL DEFAULT 0,
                removed TINYINT(1) NOT NULL DEFAULT 0,
                settings TEXT NULL,
                UNIQUE KEY uq_dp_teachers (table_id, user_id)
            )" . $tail,
            'dp_lessons' => "CREATE TABLE IF NOT EXISTS dp_lessons (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NOT NULL,
                course_id INT UNSIGNED NOT NULL,
                hours TINYINT UNSIGNED NOT NULL DEFAULT 0,
                pattern VARCHAR(20) NULL,
                teacher_id INT UNSIGNED NULL,
                group_id INT UNSIGNED NULL,
                sort_order INT NOT NULL DEFAULT 0,
                KEY idx_dp_lessons_class (table_id, class_id),
                KEY idx_dp_lessons_teacher (table_id, teacher_id),
                KEY idx_dp_lessons_course (table_id, course_id)
            )" . $tail,
            'dp_placements' => "CREATE TABLE IF NOT EXISTS dp_placements (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                lesson_id INT UNSIGNED NOT NULL,
                day_no TINYINT UNSIGNED NOT NULL,
                period_no TINYINT UNSIGNED NOT NULL,
                block_no TINYINT UNSIGNED NOT NULL DEFAULT 0,
                locked TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY uq_dp_placements (lesson_id, day_no, period_no),
                KEY idx_dp_placements_table (table_id)
            )" . $tail,
            'dp_closed' => "CREATE TABLE IF NOT EXISTS dp_closed (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                owner_type VARCHAR(10) NOT NULL,
                owner_id INT UNSIGNED NOT NULL,
                day_no TINYINT UNSIGNED NOT NULL,
                period_no TINYINT UNSIGNED NOT NULL,
                UNIQUE KEY uq_dp_closed (table_id, owner_type, owner_id, day_no, period_no)
            )" . $tail,
            'dp_changes' => "CREATE TABLE IF NOT EXISTS dp_changes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                seq INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                label VARCHAR(190) NOT NULL,
                ops MEDIUMTEXT NOT NULL,
                undone TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY uq_dp_changes (table_id, seq),
                KEY idx_dp_changes_time (table_id, created_at)
            )" . $tail,
            'dp_versions' => "CREATE TABLE IF NOT EXISTS dp_versions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                table_id INT UNSIGNED NOT NULL,
                version_no INT UNSIGNED NOT NULL,
                name VARCHAR(120) NULL,
                created_at DATETIME NOT NULL,
                created_by INT UNSIGNED NULL,
                is_published TINYINT(1) NOT NULL DEFAULT 0,
                applies_from DATE NULL,
                snapshot LONGTEXT NOT NULL,
                UNIQUE KEY uq_dp_versions (table_id, version_no)
            )" . $tail,
        ];
    }

    /** Migrasyon kartı: tablolar, courses kolonları ve yetkiler (veri silmez, tekrar çalıştırılabilir). */
    public static function apply(\PDO $db): string
    {
        $done = [];
        $made = 0;
        foreach (self::schemaSql() as $t => $sql) {
            $had = SchemaCache::tableExists($db, $t);
            $db->exec($sql);
            if (!$had) {
                $made++;
            }
        }
        $done[] = $made ? "{$made} tablo oluşturuldu" : 'tablolar zaten vardı';

        if (!self::columnExistsFresh($db, 'dp_tables', 'lesson_minutes')) {
            $db->exec("ALTER TABLE dp_tables ADD COLUMN lesson_minutes TINYINT UNSIGNED NOT NULL DEFAULT " . self::DEFAULT_LESSON . " AFTER assign_mode");
            $done[] = 'dp_tables.lesson_minutes eklendi';
        }

        foreach (self::COURSE_COLUMNS as $col => $def) {
            if (!self::columnExistsFresh($db, 'courses', $col)) {
                $db->exec("ALTER TABLE courses ADD COLUMN `{$col}` {$def}");
                $done[] = "courses.{$col} eklendi";
            }
        }

        // permissions.action ENUM ise VARCHAR'a çevrilir (değerler korunur; FinanceV2 ile aynı)
        try {
            $st = $db->prepare("
                SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'action'
            ");
            $st->execute();
            $col = $st->fetch(\PDO::FETCH_ASSOC);
            if ($col && strtolower((string) $col['DATA_TYPE']) === 'enum') {
                $db->exec("ALTER TABLE permissions MODIFY `action` VARCHAR(50) " . ($col['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL'));
                $done[] = 'permissions.action VARCHAR(50)';
            }
        } catch (\Throwable $e) {
        }

        $roleId = (int) ($db->query("SELECT id FROM roles WHERE name = 'yonetici' LIMIT 1")->fetchColumn() ?: 0);
        $find   = $db->prepare("SELECT id FROM permissions WHERE module = 'dp' AND action = ? LIMIT 1");
        $ins    = $db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES ('dp', ?, ?)");
        $grant  = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        $newPerms = 0;
        foreach (self::PERMISSIONS as $action => $label) {
            $find->execute([$action]);
            if ($find->fetchColumn()) {
                continue; // var olan yetkiye dokunulmaz (Süper Admin'in verdiği/aldığı korunur)
            }
            $ins->execute([$action, $label]);
            $find->execute([$action]);
            $pid = (int) ($find->fetchColumn() ?: 0);
            if ($pid) {
                $newPerms++;
                if ($roleId) {
                    $grant->execute([$roleId, $pid]);
                }
            }
        }
        $done[] = $newPerms ? "{$newPerms} yetki eklendi" . ($roleId ? ' (yönetici rolüne verildi)' : '') : 'yetkiler zaten vardı';

        // 5. aşama (v52+): sürüm durumu, hatırlatma ayarı, class_schedules.dp_table_id, hatırlatma günlüğü
        require_once __DIR__ . '/DersProgramiYayin.php';
        $done[] = DersProgramiYayin::applySchema($db);

        SchemaCache::forget();
        return implode('; ', $done);
    }

    private static function columnExistsFresh(\PDO $db, string $table, string $col): bool
    {
        $st = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $st->execute([$table, $col]);
        return (int) $st->fetchColumn() > 0;
    }

    // ================================================================
    // SAF YARDIMCILAR (veritabanısız; test_all.php 36. bölüm)
    // ================================================================

    /**
     * Yerleşme biçimi: «2+2+1» → her parça ≥1, toplamı haftalık saate eşit, en uzun parça gündeki saati aşmaz.
     * Boş biçim serbesttir (ders tek tek saatlere dağılır).
     * @return array{ok:bool, value:string, error:?string}
     */
    public static function parsePattern(string $raw, int $hours, int $periodCount, int $dayCount = self::MAX_DAYS): array
    {
        $s = (string) preg_replace('/\s+/u', '', $raw);
        if ($s === '') {
            return ['ok' => true, 'value' => '', 'error' => null];
        }
        if (!preg_match('/^\d{1,2}(\+\d{1,2})*$/', $s)) {
            return ['ok' => false, 'value' => $s, 'error' => 'Yerleşme biçimi yalnız rakam ve + içerir (örn. 2+2+1).'];
        }
        $parts = array_map('intval', explode('+', $s));
        foreach ($parts as $p) {
            if ($p < 1) {
                return ['ok' => false, 'value' => $s, 'error' => 'Yerleşme biçiminde 0 saatlik parça olamaz.'];
            }
            if ($periodCount > 0 && $p > $periodCount) {
                return ['ok' => false, 'value' => $s, 'error' => "Bir parça gündeki saat sayısından ({$periodCount}) uzun olamaz."];
            }
        }
        $sum = array_sum($parts);
        if ($sum !== $hours) {
            return ['ok' => false, 'value' => $s, 'error' => "Yerleşme biçiminin toplamı ({$sum}) haftalık ders saatine ({$hours}) eşit olmalı."];
        }
        $maxDays = $dayCount > 0 ? min($dayCount, self::MAX_DAYS) : self::MAX_DAYS;
        if (count($parts) > $maxDays) {
            return ['ok' => false, 'value' => $s, 'error' => 'Yerleşme biçiminde en çok ' . $maxDays . ' parça olur (her parça ayrı güne yerleşir).'];
        }
        return ['ok' => true, 'value' => implode('+', $parts), 'error' => null];
    }

    /**
     * Kısa ad önerisi. Öğretmen: soyadı (MEHMET DEMİR → DEMİR); ders: addaki harf/rakamlar.
     * $len karaktere kısaltılır, Türkçe BÜYÜK HARF.
     */
    public static function suggestShort(string $name, int $len, bool $teacher = false): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', self::upper($name)));
        if ($name === '') {
            return '';
        }
        if ($teacher) {
            $parts = explode(' ', $name);
            $base  = (string) end($parts);
        } else {
            $base = (string) preg_replace('/[^\p{L}\p{N}]/u', '', $name);
        }
        $len = max(self::MIN_SHORTLEN, min(self::MAX_SHORTLEN, $len));
        return mb_substr($base, 0, $len);
    }

    /**
     * Önerilen kısa adı başka bir kısa adla çakışmayacak hâle getirir (sona rakam ekler).
     * @param array<string,true> $taken key() anahtarları
     */
    public static function uniqueShort(string $short, array $taken, int $len): string
    {
        if ($short === '' || !isset($taken[self::key($short)])) {
            return $short;
        }
        for ($i = 2; $i < 100; $i++) {
            $suffix = (string) $i;
            $cand   = mb_substr($short, 0, max(1, $len - mb_strlen($suffix))) . $suffix;
            if (!isset($taken[self::key($cand)])) {
                return $cand;
            }
        }
        return $short;
    }

    /** Karşılaştırma anahtarı (Türkçe büyük/küçük harf ve boşluk farkı yok sayılır). */
    public static function key(string $s): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', $s));
        $s = strtr($s, ['I' => 'ı', 'İ' => 'i', 'Ş' => 'ş', 'Ğ' => 'ğ', 'Ü' => 'ü', 'Ö' => 'ö', 'Ç' => 'ç']);
        return mb_strtolower($s, 'UTF-8');
    }

    /** Türkçe BÜYÜK HARF (TrUpper yoksa yedek). */
    public static function upper(string $s): string
    {
        if (class_exists('TrUpper')) {
            return TrUpper::text($s);
        }
        return mb_strtoupper(strtr($s, ['i' => 'İ', 'ı' => 'I']), 'UTF-8');
    }

    /** «9.00», «09:00», «900», «0900» → «09:00»; boş → ''; okunamaz → null. */
    public static function normTime(string $raw): ?string
    {
        $s = trim($raw);
        if ($s === '') {
            return '';
        }
        if (preg_match('/^(\d{1,2})[.:,](\d{2})$/', $s, $m)) {
            [$h, $i] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('/^(\d{1,2})(\d{2})$/', $s, $m)) {
            [$h, $i] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('/^(\d{1,2})$/', $s, $m)) {
            [$h, $i] = [(int) $m[1], 0];
        } else {
            return null;
        }
        if ($h > 23 || $i > 59) {
            return null;
        }
        return sprintf('%02d:%02d', $h, $i);
    }

    public static function minutes(string $hhmm): int
    {
        [$h, $i] = array_map('intval', explode(':', $hhmm) + [1 => 0]);
        return $h * 60 + $i;
    }

    public static function addMinutes(string $hhmm, int $min): string
    {
        $t = self::minutes($hhmm) + $min;
        $t = max(0, min(23 * 60 + 59, $t));
        return sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
    }

    /**
     * Bitiş saatleri = başlangıç + ders süresi; bir sonraki dolu başlangıcı geçerse orada kesilir
     * (ör. 15:45 + 40 dk = 16:25 > 16:20 → 16:20). Başlangıcı boş saatin bitişi boş kalır.
     * @param array<int,string> $starts no => 'HH:MM'|''
     * @return array<int,string> no => 'HH:MM'|''
     */
    public static function fillEnds(array $starts, int $min): array
    {
        ksort($starts);
        $nos = array_keys($starts);
        $out = [];
        foreach ($nos as $i => $no) {
            $s = (string) $starts[$no];
            if ($s === '') {
                $out[$no] = '';
                continue;
            }
            $e = self::addMinutes($s, $min);
            for ($j = $i + 1; $j < count($nos); $j++) {
                $n = (string) $starts[$nos[$j]];
                if ($n !== '') {
                    if (self::minutes($n) > self::minutes($s) && self::minutes($n) < self::minutes($e)) {
                        $e = $n;
                    }
                    break;
                }
            }
            $out[$no] = $e;
        }
        return $out;
    }

    /**
     * Zil saatleri denetimi. $periods: no => ['start' => 'HH:MM'|'', 'end' => 'HH:MM'|''] (normTime'dan geçmiş).
     * Kural: bitiş varsa başlangıç da olmalı, bitiş başlangıçtan sonra, dolu başlangıçlar artan sırada,
     * bir saatin bitişi sonraki saatin başlangıcını geçmez.
     * @return array<int,string> no => hata
     */
    public static function periodErrors(array $periods): array
    {
        $err = [];
        $prev = null; // ['no','start','end']
        ksort($periods);
        foreach ($periods as $no => $p) {
            $s = (string) ($p['start'] ?? '');
            $e = (string) ($p['end'] ?? '');
            if ($s === '' && $e !== '') {
                $err[$no] = "{$no}. saatin bitişi var ama başlangıcı yok.";
                continue;
            }
            if ($s === '') {
                continue;
            }
            if ($e !== '' && self::minutes($e) <= self::minutes($s)) {
                $err[$no] = "{$no}. saatin bitişi başlangıcından sonra olmalı.";
            }
            $orderBad = false;
            if ($prev !== null) {
                if (self::minutes($s) <= self::minutes($prev['start'])) {
                    $err[$no] = "{$no}. saatin başlangıcı {$prev['no']}. saatten sonra olmalı.";
                    $orderBad = true;
                } elseif ($prev['end'] !== '' && self::minutes($prev['end']) > self::minutes($s)) {
                    $err[$prev['no']] = "{$prev['no']}. saatin bitişi {$no}. saatin başlangıcını ({$s}) geçiyor.";
                }
            }
            if (!$orderBad) {
                $prev = ['no' => $no, 'start' => $s, 'end' => $e];
            }
        }
        ksort($err);
        return $err;
    }

    /**
     * Günlük açık saat aralığı denetimi. 0/0 = kapalı gün.
     * @return string|null hata
     */
    public static function dayRangeError(int $first, int $last, int $periodCount): ?string
    {
        if ($first === 0 && $last === 0) {
            return null;
        }
        if ($first < 1 || $last < 1) {
            return 'İlk ve son saat 1 ya da daha büyük olmalı (kapalı gün için ikisi de 0).';
        }
        if ($first > $last) {
            return 'İlk saat son saatten büyük olamaz.';
        }
        if ($last > $periodCount) {
            return "Son saat gündeki saat sayısını ({$periodCount}) geçemez.";
        }
        return null;
    }

    /** Bir şubenin haftalık açık kutu sayısı (Alan). $days: day_no => [first,last]; satırı olmayan gün tam açık. */
    public static function openBoxes(array $days, int $dayCount, int $periodCount): int
    {
        $n = 0;
        for ($d = 1; $d <= $dayCount; $d++) {
            if (!isset($days[$d])) {
                $n += $periodCount;
                continue;
            }
            [$f, $l] = [(int) $days[$d][0], (int) $days[$d][1]];
            if ($f >= 1 && $l >= $f) {
                $n += max(0, min($l, $periodCount) - $f + 1);
            }
        }
        return $n;
    }

    /**
     * Op listesinin tersi (geri alma için; saf). Sıra ters çevrilir, b ile a yer değiştirir.
     * @param array<int,array{t:string,k:array,b:?array,a:?array}> $ops
     */
    public static function invertOps(array $ops): array
    {
        $out = [];
        foreach (array_reverse($ops) as $op) {
            $out[] = ['t' => $op['t'], 'k' => $op['k'], 'b' => $op['a'] ?? null, 'a' => $op['b'] ?? null];
        }
        return $out;
    }

    /**
     * Önce/sonra satırlarından güncelleme op'u (yalnız değişen kolonlar; değişiklik yoksa null).
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     */
    public static function diffOp(string $table, array $key, array $before, array $after): ?array
    {
        $b = [];
        $a = [];
        foreach ($after as $col => $val) {
            $old = $before[$col] ?? null;
            $same = ($old === null || $val === null) ? $old === $val : (string) $old === (string) $val;
            if (!$same) {
                $b[$col] = $old;
                $a[$col] = $val;
            }
        }
        return $a ? ['t' => $table, 'k' => $key, 'b' => $b, 'a' => $a] : null;
    }

    /** Op yapısı ve beyaz liste denetimi (saf). Geçersizse InvalidArgumentException. */
    public static function validateOp(array $op): void
    {
        $t = (string) ($op['t'] ?? '');
        $def = self::WRITABLE[$t] ?? null;
        if ($def === null) {
            throw new \InvalidArgumentException("Yazılamayan tablo: {$t}");
        }
        $k = $op['k'] ?? null;
        if (!is_array($k) || array_keys($k) !== $def['key']) {
            throw new \InvalidArgumentException("Geçersiz anahtar: {$t}");
        }
        foreach (['b', 'a'] as $side) {
            $v = $op[$side] ?? null;
            if ($v === null) {
                if (empty($def['insert'])) {
                    throw new \InvalidArgumentException("{$t} satırı eklenemez/silinemez.");
                }
                continue;
            }
            if (!is_array($v)) {
                throw new \InvalidArgumentException("Geçersiz değer: {$t}");
            }
            foreach (array_keys($v) as $col) {
                if (!in_array($col, $def['cols'], true)) {
                    throw new \InvalidArgumentException("Yazılamayan kolon: {$t}.{$col}");
                }
            }
        }
        if (($op['b'] ?? null) === null && ($op['a'] ?? null) === null) {
            throw new \InvalidArgumentException('Boş işlem.');
        }
    }

    // ================================================================
    // PROGRAM TABLOSU, EŞİTLEME, VERİ
    // ================================================================

    /** Dönemin program tablosu (yoksa varsayılanlarla kurulur, zil saatleri ve gün adları eklenir). */
    public static function table(\PDO $db, int $termId): array
    {
        $sel = $db->prepare("SELECT * FROM dp_tables WHERE term_id = ? LIMIT 1");
        $sel->execute([$termId]);
        $row = $sel->fetch(\PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
        $db->prepare("
            INSERT IGNORE INTO dp_tables (term_id, day_count, period_count, short_len, assign_mode, rev, created_at, updated_at)
            VALUES (?, ?, ?, ?, 'ders', 0, NOW(), NOW())
        ")->execute([$termId, self::DEFAULT_DAYS, self::DEFAULT_PERIODS, self::DEFAULT_SHORTLEN]);
        $sel->execute([$termId]);
        $row = $sel->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \RuntimeException('Program tablosu oluşturulamadı.');
        }
        $ins = $db->prepare("INSERT IGNORE INTO dp_periods (table_id, kind, no, start_time, end_time, long_name, short_name) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach (self::DAY_NAMES as $no => [$long, $short]) {
            $ins->execute([(int) $row['id'], 'gun', $no, null, null, $long, $short]);
        }
        $starts = [];
        for ($no = 1; $no <= self::MAX_PERIODS; $no++) {
            $starts[$no] = self::DEFAULT_STARTS[$no - 1] ?? '';
        }
        $ends = self::fillEnds($starts, (int) ($row['lesson_minutes'] ?? self::DEFAULT_LESSON));
        for ($no = 1; $no <= self::MAX_PERIODS; $no++) {
            $ins->execute([(int) $row['id'], 'saat', $no, $starts[$no] !== '' ? $starts[$no] : null,
                $ends[$no] !== '' ? $ends[$no] : null, null, null]);
        }
        return $row;
    }

    /** Derse girenler: öğretmenler + branşı tanımlı öteki personel (v107). */
    public static function teacherRoleCond(\PDO $db): string
    {
        require_once __DIR__ . '/Roles.php';
        return Roles::teacherSql($db);
    }

    /**
     * Mevcut sistemdeki aktif dersleri, dönemin şubelerini ve aktif öğretmenleri programa ekler
     * (henüz programda olmayanlar sona eklenir; işlem geçmişine yazılmaz, programdan çıkarılan geri gelmez).
     */
    public static function sync(\PDO $db, array $table, int $termId, ?string $academicYear): void
    {
        $tid = (int) $table['id'];
        $len = (int) $table['short_len'];

        $courseActive = SchemaCache::columnExists($db, 'courses', 'is_active') ? 'c.is_active = 1' : '1=1';
        $st = $db->prepare("
            SELECT c.id FROM courses c
            WHERE {$courseActive}
              AND NOT EXISTS (SELECT 1 FROM dp_courses d WHERE d.table_id = ? AND d.course_id = c.id)
            ORDER BY c.name, c.id
        ");
        $st->execute([$tid]);
        $ids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        if ($ids) {
            $next = self::nextOrder($db, 'dp_courses', $tid);
            $ins  = $db->prepare("INSERT IGNORE INTO dp_courses (table_id, course_id, sort_order, removed) VALUES (?, ?, ?, 0)");
            foreach ($ids as $id) {
                $ins->execute([$tid, $id, $next++]);
            }
        }

        [$frag, $bind] = TermIsolation::classScope($db, 'classes', 'c', $termId, $academicYear, 'dps');
        $st = $db->prepare("
            SELECT c.id FROM classes c
            WHERE c.is_active = 1 {$frag}
              AND NOT EXISTS (SELECT 1 FROM dp_classes d WHERE d.table_id = :dps_tid AND d.class_id = c.id)
            ORDER BY c.name, c.id
        ");
        $st->execute($bind + [':dps_tid' => $tid]);
        $ids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        if ($ids) {
            $next = self::nextOrder($db, 'dp_classes', $tid);
            $ins  = $db->prepare("INSERT IGNORE INTO dp_classes (table_id, class_id, sort_order, removed) VALUES (?, ?, ?, 0)");
            foreach ($ids as $id) {
                $ins->execute([$tid, $id, $next++]);
            }
        }

        $cond = self::teacherRoleCond($db);
        $st = $db->prepare("
            SELECT u.id, u.first_name, u.last_name FROM users u JOIN roles r ON r.id = u.role_id
            WHERE {$cond} AND u.status = 'active'
              AND NOT EXISTS (SELECT 1 FROM dp_teachers d WHERE d.table_id = ? AND d.user_id = u.id)
            ORDER BY u.first_name, u.last_name, u.id
        ");
        $st->execute([$tid]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows) {
            $taken = self::takenTeacherShorts($db, $tid);
            $next  = self::nextOrder($db, 'dp_teachers', $tid);
            $ins   = $db->prepare("INSERT IGNORE INTO dp_teachers (table_id, user_id, short_name, sort_order, removed) VALUES (?, ?, ?, ?, 0)");
            foreach ($rows as $r) {
                $short = self::uniqueShort(self::suggestShort($r['first_name'] . ' ' . $r['last_name'], $len, true), $taken, $len);
                if ($short !== '') {
                    $taken[self::key($short)] = true;
                }
                $ins->execute([$tid, (int) $r['id'], $short !== '' ? $short : null, $next++]);
            }
        }
    }

    public static function nextOrder(\PDO $db, string $dpTable, int $tid): int
    {
        if (!in_array($dpTable, ['dp_courses', 'dp_classes', 'dp_teachers'], true)) {
            throw new \InvalidArgumentException('Geçersiz tablo');
        }
        $st = $db->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM {$dpTable} WHERE table_id = ?");
        $st->execute([$tid]);
        return (int) $st->fetchColumn() + 1;
    }

    /** @return array<string,true> programdaki (çıkarılmamış) öğretmen kısa adları */
    public static function takenTeacherShorts(\PDO $db, int $tid, int $exceptUserId = 0): array
    {
        $st = $db->prepare("SELECT short_name FROM dp_teachers WHERE table_id = ? AND removed = 0 AND user_id <> ? AND short_name IS NOT NULL");
        $st->execute([$tid, $exceptUserId]);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $s) {
            $out[self::key((string) $s)] = true;
        }
        return $out;
    }

    /** Ekranın tüm verisi (JSON olarak istemciye gider). */
    public static function data(\PDO $db, array $table, int $userId): array
    {
        $tid = (int) $table['id'];

        $periods = [];
        $days    = [];
        $st = $db->prepare("SELECT kind, no, start_time, end_time, long_name, short_name FROM dp_periods WHERE table_id = ? ORDER BY kind, no");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            if ($p['kind'] === 'gun') {
                $days[] = ['no' => (int) $p['no'], 'long' => (string) $p['long_name'], 'short' => (string) $p['short_name']];
            } else {
                $periods[] = ['no' => (int) $p['no'], 'start' => (string) ($p['start_time'] ?? ''), 'end' => (string) ($p['end_time'] ?? '')];
            }
        }

        $courseActive = SchemaCache::columnExists($db, 'courses', 'is_active') ? 'AND c.is_active = 1' : '';
        $st = $db->prepare("
            SELECT d.id AS dp_id, d.removed, c.id, c.name, c.code, c.weekly_hours, c.placement_pattern, c.group_name, c.color_hex
            FROM dp_courses d JOIN courses c ON c.id = d.course_id
            WHERE d.table_id = ? {$courseActive}
            ORDER BY c.name, c.id
        ");
        $st->execute([$tid]);
        $courses = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $courses[] = [
                'id'      => (int) $c['id'],
                'name'    => (string) $c['name'],
                'code'    => (string) ($c['code'] ?? ''),
                'hours'   => (int) ($c['weekly_hours'] ?? 0),
                'pattern' => (string) ($c['placement_pattern'] ?? ''),
                'group'   => (string) ($c['group_name'] ?? ''),
                'color'   => (string) ($c['color_hex'] ?? ''),
                'removed' => (int) $c['removed'] === 1,
            ];
        }

        $st = $db->prepare("
            SELECT d.removed, d.sort_order, c.id, c.name
            FROM dp_classes d JOIN classes c ON c.id = d.class_id
            WHERE d.table_id = ? AND c.is_active = 1
            ORDER BY d.removed, d.sort_order, d.id
        ");
        $st->execute([$tid]);
        $classes = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $classes[] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'removed' => (int) $c['removed'] === 1];
        }

        $classDays = [];
        $st = $db->prepare("SELECT class_id, day_no, first_period, last_period FROM dp_class_days WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $classDays[(int) $r['class_id']][(int) $r['day_no']] = [(int) $r['first_period'], (int) $r['last_period']];
        }

        $cond = self::teacherRoleCond($db);
        $st = $db->prepare("
            SELECT d.removed, d.short_name, d.settings, u.id, u.first_name, u.last_name, u.phone, (" . Roles::familySql($db, ['ogretmen']) . ") AS is_teacher
            FROM dp_teachers d JOIN users u ON u.id = d.user_id JOIN roles r ON r.id = u.role_id
            WHERE d.table_id = ? AND u.status = 'active' AND {$cond}
            ORDER BY d.removed, d.sort_order, d.id
        ");
        $st->execute([$tid]);
        $trows = $st->fetchAll(\PDO::FETCH_ASSOC);
        $branches = [];
        if ($trows && class_exists('TeacherAccounts') && TeacherAccounts::ready($db)) {
            $branches = TeacherAccounts::branchesFor($db, array_map(static fn ($r) => (int) $r['id'], $trows));
        }
        $teachers = [];
        foreach ($trows as $t) {
            $uid = (int) $t['id'];
            $teachers[] = [
                'id'       => $uid,
                'first'    => (string) $t['first_name'],
                'last'     => (string) $t['last_name'],
                'staff'    => !(int) $t['is_teacher'], // öğretmen rolünde olmayan personel (adı Kullanıcılar'dan değişir)
                'short'    => (string) ($t['short_name'] ?? ''),
                'phone'    => class_exists('Phone') ? Phone::display((string) ($t['phone'] ?? '')) : (string) ($t['phone'] ?? ''),
                'branches' => array_map('intval', array_keys($branches[$uid] ?? [])),
                'removed'  => (int) $t['removed'] === 1,
                'settings' => self::decodeTeacherSettings((string) ($t['settings'] ?? '')),
            ];
        }

        $st = $db->prepare("SELECT id, class_id, course_id, hours, pattern, teacher_id, group_id, sort_order FROM dp_lessons WHERE table_id = ? ORDER BY class_id, sort_order, id");
        $st->execute([$tid]);
        $lessons = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $lessons[] = [
                'id'      => (int) $l['id'],
                'class'   => (int) $l['class_id'],
                'course'  => (int) $l['course_id'],
                'hours'   => (int) $l['hours'],
                'pattern' => (string) ($l['pattern'] ?? ''),
                'teacher' => (int) ($l['teacher_id'] ?? 0),
                'group'   => (int) ($l['group_id'] ?? 0),
            ];
        }

        // 3. aşama: yerleşimler ve kapalı saatler
        $placements = [];
        $st = $db->prepare("SELECT lesson_id, day_no, period_no, block_no, locked FROM dp_placements WHERE table_id = ? ORDER BY lesson_id, day_no, period_no");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $placements[] = [
                'lesson' => (int) $p['lesson_id'], 'day' => (int) $p['day_no'], 'period' => (int) $p['period_no'],
                'block' => (int) $p['block_no'], 'locked' => (int) $p['locked'] === 1,
            ];
        }
        $closed = ['ogretmen' => [], 'sinif' => []];
        $st = $db->prepare("SELECT owner_type, owner_id, day_no, period_no FROM dp_closed WHERE table_id = ? ORDER BY owner_type, owner_id, day_no, period_no");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $type = (string) $c['owner_type'];
            if (isset($closed[$type])) {
                $closed[$type][(int) $c['owner_id']][] = [(int) $c['day_no'], (int) $c['period_no']];
            }
        }

        return [
            'rev'        => (int) $table['rev'],
            'settings'   => [
                'day_count'    => (int) $table['day_count'],
                'period_count' => (int) $table['period_count'],
                'short_len'    => (int) $table['short_len'],
                'assign_mode'  => (string) $table['assign_mode'] === 'sinif' ? 'sinif' : 'ders',
                'lesson_minutes' => (int) ($table['lesson_minutes'] ?? self::DEFAULT_LESSON),
                'auto'         => self::decodeAutoSettings((string) ($table['auto_settings'] ?? ''), (int) $table['period_count']),
            ],
            'days'       => $days,
            'periods'    => $periods,
            'courses'    => $courses,
            'classes'    => $classes,
            'class_days' => (object) $classDays,
            'teachers'   => $teachers,
            'lessons'    => $lessons,
            'placements' => $placements,
            'closed'     => ['ogretmen' => (object) $closed['ogretmen'], 'sinif' => (object) $closed['sinif']],
            'history'    => self::history($db, $tid),
            'editor'     => self::otherEditor($db, $table, $userId),
        ];
    }

    // ================================================================
    // DERS DAĞITIMI (2. aşama): sınıfta okutulan dersler, ortak ders, öğretmen ataması
    // ================================================================

    /**
     * Sınıflara göre toplam ders saati (Top.). Ortak dersin her sınıftaki satırı o sınıfa sayılır.
     * @param list<array{class:int,hours:int}> $lessons
     * @return array<int,int>
     */
    public static function classTotals(array $lessons): array
    {
        $out = [];
        foreach ($lessons as $l) {
            $out[(int) $l['class']] = ($out[(int) $l['class']] ?? 0) + (int) $l['hours'];
        }
        return $out;
    }

    /**
     * Öğretmenlere göre toplam saat (Top.). Ortak ders (aynı grup) öğretmene bir kez sayılır;
     * grubun satırlarının saati farklıysa en büyüğü alınır.
     * @param list<array{teacher:int,hours:int,group:int}> $lessons
     * @return array<int,int>
     */
    public static function teacherTotals(array $lessons): array
    {
        $out = [];
        $groups = [];
        foreach ($lessons as $l) {
            $t = (int) $l['teacher'];
            if ($t <= 0) {
                continue;
            }
            $g = (int) $l['group'];
            if ($g > 0) {
                $groups[$t][$g] = max($groups[$t][$g] ?? 0, (int) $l['hours']);
                continue;
            }
            $out[$t] = ($out[$t] ?? 0) + (int) $l['hours'];
        }
        foreach ($groups as $t => $gs) {
            $out[$t] = ($out[$t] ?? 0) + array_sum($gs);
        }
        return $out;
    }

    /** Öğretmenin haftalık açık kutu sayısı (gün × saat − kapalı saatler). */
    public static function teacherArea(int $dayCount, int $periodCount, int $closed = 0): int
    {
        return max(0, $dayCount * $periodCount - $closed);
    }

    // ================================================================
    // PROGRAM IZGARASI (3. aşama): bloklar, uygunluk, öğretmene özel ayarlar (saf yardımcılar)
    // ================================================================

    /** Öğretmene özel ayarların varsayılanı ('' = genel ayar geçerli; gunluk_max 0 = genel ayar). */
    public const TEACHER_SETTINGS_DEFAULT = ['bosluk' => '', 'farkli_gun' => '', 'gunluk_max' => 0];

    /** dp_teachers.settings JSON'unu okur (bozuk/boş → varsayılan). */
    public static function decodeTeacherSettings(string $json): array
    {
        $d = $json !== '' ? json_decode($json, true) : null;
        return self::normTeacherSettings(is_array($d) ? $d : [], self::MAX_PERIODS);
    }

    /** Öğretmene özel ayarları beyaz listeye göre düzeltir. */
    public static function normTeacherSettings(array $in, int $periodCount): array
    {
        $yn = static function ($v): string {
            $v = is_string($v) ? trim($v) : '';
            return ['E' => 'E', 'e' => 'E', 'H' => 'H', 'h' => 'H'][$v] ?? '';
        };
        $max = $in['gunluk_max'] ?? 0;
        $max = is_numeric($max) ? (int) $max : 0;
        return [
            'bosluk'     => $yn($in['bosluk'] ?? ''),
            'farkli_gun' => $yn($in['farkli_gun'] ?? ''),
            'gunluk_max' => max(0, min($periodCount, $max)),
        ];
    }

    /** Kayda yazılacak JSON (hepsi varsayılansa null). */
    public static function encodeTeacherSettings(array $s): ?string
    {
        $s = self::normTeacherSettings($s, self::MAX_PERIODS);
        return $s === self::TEACHER_SETTINGS_DEFAULT ? null : json_encode($s, JSON_UNESCAPED_UNICODE);
    }

    // ================================================================
    // OTOMAT (4. aşama): ayarlar ve sunucu tarafı denetim (saf yardımcılar)
    // Yerleştirme tarayıcıda çalışır (assets/panel/js/dp-otomat.js); sunucu sonucu kaydetmeden
    // önce autoCheck() ile kuralları yeniden denetler.
    // ================================================================

    /**
     * Otomat ayarlarının varsayılanı (dp-otomat.js DEFAULTS ile aynı).
     * bosluk: öğretmene boşluk verilsin mi · hafta_bosluk / ara_bosluk: 0 = sınır yok ·
     * farkli_gun: aynı sınıfın dersleri farklı günlere · bol: 2 saatlik ders 1+1 bölünebilir ·
     * gunluk_max: öğretmene günde en çok ders (0 = sınır yok) · grup_farkli / gun_ara: Ayrıntılar.
     */
    public const AUTO_DEFAULT = [
        'bosluk' => 'H', 'hafta_bosluk' => 0, 'ara_bosluk' => 0, 'farkli_gun' => 'E',
        'bol' => 'E', 'gunluk_max' => 0, 'grup_farkli' => 'H', 'gun_ara' => 'H',
    ];

    /** Otomat ayarlarını beyaz listeye göre düzeltir. */
    public static function normAutoSettings(array $in, int $periodCount): array
    {
        $p = max(1, $periodCount);
        $yn = static function ($v, string $d): string {
            $v = is_string($v) ? strtoupper(trim($v)) : '';
            return $v === 'E' || $v === 'H' ? $v : $d;
        };
        $num = static function ($v, int $hi): int {
            $n = is_numeric($v) ? (int) $v : 0;
            return max(0, min($hi, $n));
        };
        $d = self::AUTO_DEFAULT;
        return [
            'bosluk'       => $yn($in['bosluk'] ?? null, $d['bosluk']),
            'hafta_bosluk' => $num($in['hafta_bosluk'] ?? 0, 99),
            'ara_bosluk'   => $num($in['ara_bosluk'] ?? 0, $p),
            'farkli_gun'   => $yn($in['farkli_gun'] ?? null, $d['farkli_gun']),
            'bol'          => $yn($in['bol'] ?? null, $d['bol']),
            'gunluk_max'   => $num($in['gunluk_max'] ?? 0, $p),
            'grup_farkli'  => $yn($in['grup_farkli'] ?? null, $d['grup_farkli']),
            'gun_ara'      => $yn($in['gun_ara'] ?? null, $d['gun_ara']),
        ];
    }

    /** dp_tables.auto_settings JSON'unu okur (bozuk/boş → varsayılan). */
    public static function decodeAutoSettings(string $json, int $periodCount = self::MAX_PERIODS): array
    {
        $d = $json !== '' ? json_decode($json, true) : null;
        return self::normAutoSettings(is_array($d) ? $d : [], $periodCount > 0 ? $periodCount : self::MAX_PERIODS);
    }

    /** Kayda yazılacak JSON (hepsi varsayılansa null). */
    public static function encodeAutoSettings(array $s, int $periodCount = self::MAX_PERIODS): ?string
    {
        $s = self::normAutoSettings($s, $periodCount);
        return $s === self::AUTO_DEFAULT ? null : json_encode($s, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Öğretmenin geçerli günlük üst sınırı (özel ayar > genel Otomat ayarı; 0 = sınır yok).
     */
    public static function teacherDailyMax(array $teacherSettings, array $auto): int
    {
        $own = (int) ($teacherSettings['gunluk_max'] ?? 0);
        return $own > 0 ? $own : (int) ($auto['gunluk_max'] ?? 0);
    }

    /**
     * Otomat sonucunu kaydetmeden önce sert kurallara göre denetler.
     *
     * $ctx: day_count, period_count, lessons (id => [class, teacher, group, hours]),
     *       class_days (class => day => [ilk, son]), closed (['ogretmen'|'sinif'][id][] = [gün, saat]),
     *       daily_max (teacher => int), live_classes / live_teachers (id => true; programdan çıkarılmamış)
     * $before / $after: list<[lesson, day, period, block, locked]>
     *
     * @return list<string> Bulunan sorunlar (boş = kaydedilebilir)
     */
    public static function autoCheck(array $ctx, array $before, array $after): array
    {
        $errs = [];
        $add = static function (string $m) use (&$errs): void {
            if (count($errs) < 20 && !in_array($m, $errs, true)) {
                $errs[] = $m;
            }
        };
        $D = (int) $ctx['day_count'];
        $P = (int) $ctx['period_count'];
        $lessons = $ctx['lessons'];
        $closed = [];
        foreach (['ogretmen', 'sinif'] as $type) {
            foreach (($ctx['closed'][$type] ?? []) as $id => $cells) {
                foreach ($cells as $c) {
                    $closed[$type][(int) $id][(int) $c[0] . '-' . (int) $c[1]] = true;
                }
            }
        }
        $norm = static function (array $rows): array {
            $out = [];
            foreach ($rows as $r) {
                $r = array_values((array) $r);
                $out[] = [(int) ($r[0] ?? 0), (int) ($r[1] ?? 0), (int) ($r[2] ?? 0), (int) ($r[3] ?? 0), (int) (!empty($r[4]))];
            }
            return $out;
        };
        $before = $norm($before);
        $after = $norm($after);
        $key = static fn (array $r): string => $r[0] . ':' . $r[1] . ':' . $r[2];

        $old = [];
        foreach ($before as $r) {
            $old[$key($r)] = $r;
        }
        $new = [];
        foreach ($after as $r) {
            $k = $key($r);
            if (isset($new[$k])) {
                $add('Aynı ders aynı kutuya iki kez yerleşmiş.');
                continue;
            }
            if (!isset($lessons[$r[0]])) {
                $add('Programda olmayan bir ders yerleşmiş.');
                continue;
            }
            if ($r[1] < 1 || $r[1] > $D || $r[2] < 1 || $r[2] > $P || $r[3] < 1) {
                $add('Gün ya da saat sınırın dışında.');
                continue;
            }
            $new[$k] = $r;
        }

        // Kilitli satırlar olduğu gibi kalmalı; yeni kilit konmaz.
        $scopeTeacher = (int) ($ctx['scope_teacher'] ?? 0);
        $changedBlocks = [];
        $touchedLessons = [];
        $oldHours = [];
        foreach ($old as $k => $r) {
            $oldHours[$r[0]] = ($oldHours[$r[0]] ?? 0) + 1;
            if ($r[4] === 1 && (!isset($new[$k]) || $new[$k][3] !== $r[3] || $new[$k][4] !== 1)) {
                $add('Kilitli bir ders yerinden oynamış.');
            }
            if (!isset($new[$k]) || $new[$k][3] !== $r[3]) {
                $touchedLessons[$r[0]] = true;
                $changedBlocks[$r[0] . ':' . $r[3]] = true;
            }
        }
        $added = [];
        $newHours = [];
        foreach ($new as $k => $r) {
            $newHours[$r[0]] = ($newHours[$r[0]] ?? 0) + 1;
            if ($r[4] === 1 && (!isset($old[$k]) || $old[$k][4] !== 1)) {
                $add('Otomat yeni kilit koyamaz.');
            }
            if (!isset($old[$k]) || $old[$k][3] !== $r[3]) {
                $added[$k] = $r;
                $touchedLessons[$r[0]] = true;
                $changedBlocks[$r[0] . ':' . $r[3]] = true;
            }
        }
        if ($scopeTeacher > 0) {
            foreach ($touchedLessons as $lid => $_) {
                if (!isset($lessons[$lid]) || (int) $lessons[$lid]['teacher'] === $scopeTeacher) {
                    continue;
                }
                if (($newHours[$lid] ?? 0) !== ($oldHours[$lid] ?? 0)) {
                    $add('Tek öğretmen kipinde başka öğretmenin dersi silinemez veya yeni yerleşemez (yalnız kayabilir).');
                }
            }
        }

        $unit = static function (int $lid) use ($lessons): string {
            $g = (int) ($lessons[$lid]['group'] ?? 0);
            return $g > 0 ? 'g' . $g : 'l' . $lid;
        };

        // Eklenen satırlar: kapalı kutu, sınıfın açık saatleri, programdan çıkarılmış sınıf/öğretmen.
        $touchedCells = [];
        $touchedDays = [];
        foreach ($added as $r) {
            [$lid, $d, $p] = $r;
            $l = $lessons[$lid];
            $cid = (int) $l['class'];
            $tid = (int) $l['teacher'];
            $touchedLessons[$lid] = true;
            $touchedCells[$d . '-' . $p] = true;
            if ($tid > 0) {
                $touchedDays[$tid][$d] = true;
            }
            if ($tid <= 0) {
                $add('Öğretmeni olmayan ders yerleşmiş.');
            }
            if (isset($ctx['live_classes']) && empty($ctx['live_classes'][$cid])) {
                $add('Programdan çıkarılmış sınıfa ders yerleşmiş.');
            }
            if ($tid > 0 && isset($ctx['live_teachers']) && empty($ctx['live_teachers'][$tid])) {
                $add('Programdan çıkarılmış öğretmene ders yerleşmiş.');
            }
            if ($tid > 0 && isset($closed['ogretmen'][$tid][$d . '-' . $p])) {
                $add('Öğretmenin kapalı saatine ders yerleşmiş.');
            }
            if (isset($closed['sinif'][$cid][$d . '-' . $p])) {
                $add('Sınıfın kapalı saatine ders yerleşmiş.');
            }
            if (!self::classOpen(['range' => $ctx['class_days'][$cid] ?? []], $d, $p)) {
                $add('Sınıfın ders saatleri dışına ders yerleşmiş.');
            }
        }

        // Çakışma: aynı kutuda bir öğretmene / bir sınıfa en çok bir birim (ortak ders bir birim sayılır).
        $tCell = [];
        $cCell = [];
        foreach ($new as $r) {
            [$lid, $d, $p] = $r;
            if (!isset($touchedCells[$d . '-' . $p])) {
                continue;
            }
            $u = $unit($lid);
            $tid = (int) $lessons[$lid]['teacher'];
            if ($tid > 0) {
                $tCell[$tid][$d . '-' . $p][$u] = true;
            }
            $cCell[(int) $lessons[$lid]['class']][$d . '-' . $p][$u] = true;
        }
        foreach ($tCell as $cells) {
            foreach ($cells as $units) {
                if (count($units) > 1) {
                    $add('Bir öğretmene aynı saatte iki ders yerleşmiş.');
                }
            }
        }
        foreach ($cCell as $cells) {
            foreach ($cells as $units) {
                if (count($units) > 1) {
                    $add('Bir sınıfa aynı saatte iki ders yerleşmiş.');
                }
            }
        }

        // Ders başına: saat sayısı, bloklar (aynı gün, ardışık — yalnız dokunulan bloklar), aynı güne ikinci parça yok.
        $byLesson = [];
        foreach ($new as $r) {
            $byLesson[$r[0]][$r[3]][] = $r;
        }
        foreach ($touchedLessons as $lid => $_) {
            if (!isset($lessons[$lid])) {
                continue;
            }
            $blocks = $byLesson[$lid] ?? [];
            $hours = 0;
            $days = [];
            foreach ($blocks as $bno => $rows) {
                $hours += count($rows);
                $d0 = $rows[0][1];
                $checkBlock = isset($changedBlocks[$lid . ':' . $bno]);
                $ps = [];
                foreach ($rows as $r) {
                    if ($checkBlock && $r[1] !== $d0) {
                        $add('Bir dersin parçası iki güne bölünmüş.');
                    }
                    $ps[] = $r[2];
                }
                if ($checkBlock) {
                    sort($ps);
                    if (end($ps) - $ps[0] + 1 !== count($ps)) {
                        $add('Bir dersin parçası ardışık saatlerde değil.');
                    }
                }
                $days[$d0][] = $bno;
            }
            if ($hours > (int) $lessons[$lid]['hours']) {
                $add('Bir derse haftalık saatinden fazla yerleşmiş.');
            }
            foreach ($added as $r) {
                if ($r[0] === $lid && count($days[$r[1]] ?? []) > 1) {
                    $add('Bir dersin iki parçası aynı güne yerleşmiş.');
                }
            }
        }

        // Ortak ders: grubun bütün sınıfları aynı kutuları almalı.
        $groups = [];
        foreach ($touchedLessons as $lid => $_) {
            $g = (int) $lessons[$lid]['group'];
            if ($g > 0) {
                $groups[$g] = true;
            }
        }
        foreach (array_keys($groups) as $g) {
            $sig = null;
            foreach ($lessons as $lid => $l) {
                if ((int) $l['group'] !== $g) {
                    continue;
                }
                $cells = [];
                foreach (($byLesson[$lid] ?? []) as $rows) {
                    foreach ($rows as $r) {
                        $cells[] = $r[1] . '-' . $r[2] . '-' . $r[3];
                    }
                }
                sort($cells);
                $s = implode(',', $cells);
                if ($sig === null) {
                    $sig = $s;
                } elseif ($sig !== $s) {
                    $add('Ortak dersin sınıfları farklı saatlere yerleşmiş.');
                }
            }
        }

        // Öğretmenin günlük üst sınırı (yalnız Otomat'ın ders eklediği günlerde).
        $dayLoad = [];
        foreach ($new as $r) {
            $tid = (int) $lessons[$r[0]]['teacher'];
            if ($tid > 0 && isset($touchedDays[$tid][$r[1]])) {
                $dayLoad[$tid][$r[1]][$unit($r[0]) . '-' . $r[2]] = true;
            }
        }
        foreach ($dayLoad as $tid => $days) {
            $max = (int) ($ctx['daily_max'][$tid] ?? 0);
            if ($max <= 0) {
                continue;
            }
            foreach ($days as $set) {
                if (count($set) > $max) {
                    $add('Bir öğretmenin günlük ders sınırı aşılmış.');
                }
            }
        }

        return $errs;
    }

    /**
     * Dersin blokları (büyükten küçüğe). Yerleşim biçimi geçerli değilse 1'er saat.
     * @return list<int>
     */
    public static function patternBlocks(string $pattern, int $hours): array
    {
        if ($hours < 1) {
            return [];
        }
        $parts = [];
        foreach (explode('+', $pattern) as $p) {
            $p = trim($p);
            if ($p === '' || !ctype_digit($p) || (int) $p < 1) {
                $parts = [];
                break;
            }
            $parts[] = (int) $p;
        }
        if (!$parts || array_sum($parts) !== $hours) {
            $parts = array_fill(0, $hours, 1);
        }
        rsort($parts);
        return $parts;
    }

    /** Haftalık saati 2'li bloklara bölen yerleşme biçimi: 5 → «2+2+1». */
    public static function pairPattern(int $hours): string
    {
        if ($hours < 1) {
            return '';
        }
        $parts = array_fill(0, intdiv($hours, 2), 2);
        if ($hours % 2) {
            $parts[] = 1;
        }
        return implode('+', $parts);
    }

    /**
     * Henüz yerleşmemiş bloklar (büyükten küçüğe). Yerleşmiş bir blok biçimdeki bir parçayla
     * eşleşmiyorsa (biçim sonradan değişti) saatleri en küçük parçalardan düşülür.
     * @param list<int> $placedSizes yerleşmiş blokların saat sayıları
     * @return list<int>
     */
    public static function remainingBlocks(string $pattern, int $hours, array $placedSizes): array
    {
        $rest = self::patternBlocks($pattern, $hours);
        $unmatched = [];
        foreach ($placedSizes as $s) {
            $i = array_search((int) $s, $rest, true);
            if ($i === false) {
                $unmatched[] = (int) $s;
            } else {
                array_splice($rest, (int) $i, 1);
            }
        }
        foreach ($unmatched as $s) {
            sort($rest);
            while ($s > 0 && $rest) {
                if ($rest[0] <= $s) {
                    $s -= array_shift($rest);
                } else {
                    $rest[0] -= $s;
                    $s = 0;
                }
            }
        }
        $rest = array_values(array_filter($rest, static fn ($v) => $v > 0));
        rsort($rest);
        return $rest;
    }

    /**
     * Bir hücreye seçili dersin konulamama nedeni (konulabiliyorsa null). Saf.
     * $ctx = ['days'=>int, 'periods'=>int,
     *         'teacher'=>['closed'=>['g-s'=>true], 'busy'=>['g-s'=>true]],
     *         'classes'=>[['name'=>string, 'range'=>[gün=>[ilk,son]], 'closed'=>[...], 'busy'=>[...]]]]
     * range'de olmayan gün tam açıktır; [0,0] o gün ders yok demektir.
     */
    public static function cellProblem(array $ctx, int $day, int $period): ?string
    {
        if ($day < 1 || $day > (int) $ctx['days'] || $period < 1 || $period > (int) $ctx['periods']) {
            return 'Bu saat programın dışında.';
        }
        $k = $day . '-' . $period;
        $t = $ctx['teacher'] ?? [];
        if (!empty($t['closed'][$k])) {
            return 'Öğretmen bu saatte kapalı.';
        }
        if (!empty($t['busy'][$k])) {
            return 'Öğretmenin bu saatte başka dersi var.';
        }
        foreach ($ctx['classes'] ?? [] as $c) {
            if (!self::classOpen($c, $day, $period)) {
                return $c['name'] . ' sınıfı bu saatte ders almıyor (Günlük Ders Sayıları).';
            }
            if (!empty($c['closed'][$k])) {
                return $c['name'] . ' sınıfı bu saatte kapalı.';
            }
            if (!empty($c['busy'][$k])) {
                return $c['name'] . ' sınıfının bu saatte başka dersi var.';
            }
        }
        return null;
    }

    /** Şubenin gün aralığı bu saati içeriyor mu. */
    public static function classOpen(array $class, int $day, int $period): bool
    {
        if (!isset($class['range'][$day])) {
            return true;
        }
        [$f, $l] = [(int) $class['range'][$day][0], (int) $class['range'][$day][1]];
        return $f >= 1 && $period >= $f && $period <= $l;
    }

    /** $size saatlik bloğun $start saatinden başlayarak konulamama nedeni (null = konulur). */
    public static function blockProblem(array $ctx, int $day, int $start, int $size): ?string
    {
        if ($size > 1 && $start + $size - 1 > (int) $ctx['periods']) {
            return "{$size} saatlik blok günün son saatini aşıyor.";
        }
        for ($i = 0; $i < $size; $i++) {
            $p = $start + $i;
            $why = self::cellProblem($ctx, $day, $p);
            if ($why !== null) {
                return $size > 1 ? "{$p}. saat: {$why}" : $why;
            }
        }
        return null;
    }

    /**
     * Boş hücrenin renk durumu (seçili ders için). Saf; JS aynı kuralı uygular.
     * ok = öğretmen ve şube uygun · one = yalnız şube uygun (öğretmen dolu) ·
     * both = ikisi de dolu · t_closed = öğretmen kapalı · c_busy = şube dolu · c_closed = şube kapalı/aralık dışı
     */
    public static function cellState(array $ctx, int $day, int $period): string
    {
        $k = $day . '-' . $period;
        $t = $ctx['teacher'] ?? [];
        if (!empty($t['closed'][$k])) {
            return 't_closed';
        }
        $cClosed = false;
        $cBusy   = false;
        foreach ($ctx['classes'] ?? [] as $c) {
            if (!self::classOpen($c, $day, $period) || !empty($c['closed'][$k])) {
                $cClosed = true;
            } elseif (!empty($c['busy'][$k])) {
                $cBusy = true;
            }
        }
        if ($cClosed) {
            return 'c_closed';
        }
        $tBusy = !empty($t['busy'][$k]);
        if ($tBusy && $cBusy) {
            return 'both';
        }
        if ($tBusy) {
            return 'one';
        }
        return $cBusy ? 'c_busy' : 'ok';
    }

    /**
     * Verilen başlangıç saatine sığan en büyük kalan blok. @return array{size:int,error:?string}
     * size 0 ise error neden konulamadığını söyler (en büyük bloğun nedeni).
     * @param list<int> $remaining
     */
    public static function fitBlock(array $ctx, int $day, int $start, array $remaining): array
    {
        $sizes = array_values(array_unique(array_map('intval', $remaining)));
        rsort($sizes);
        if (!$sizes) {
            return ['size' => 0, 'error' => 'Bu dersin tüm saatleri yerleşmiş.'];
        }
        $first = null;
        foreach ($sizes as $s) {
            $why = self::blockProblem($ctx, $day, $start, $s);
            if ($why === null) {
                return ['size' => $s, 'error' => null];
            }
            $first ??= $why;
        }
        return ['size' => 0, 'error' => $first];
    }

    /**
     * Ders Kopyala planı: kaynak sınıfın derslerinden hedefte olmayanlar (aynı ders iki kez
     * okutuluyorsa eksik sayı kadar). @return list<array> kopyalanacak kaynak satırları
     * @param list<array{course:int}> $source
     * @param list<array{course:int}> $target
     */
    public static function copyPlan(array $source, array $target): array
    {
        $have = [];
        foreach ($target as $t) {
            $have[(int) $t['course']] = ($have[(int) $t['course']] ?? 0) + 1;
        }
        $out = [];
        foreach ($source as $s) {
            $c = (int) $s['course'];
            if (($have[$c] ?? 0) > 0) {
                $have[$c]--;
                continue;
            }
            $out[] = $s;
        }
        return $out;
    }

    /**
     * Ortak ders birleştirme denetimi (saf).
     * @param list<array{id:int,class:int,course:int,hours:int,teacher:int,group:int}> $rows
     * @return array{error:?string, group:int, teacher:int, hours_differ:bool}
     */
    public static function mergeCheck(array $rows): array
    {
        $res = ['error' => null, 'group' => 0, 'teacher' => 0, 'hours_differ' => false];
        if (count($rows) < 2) {
            $res['error'] = 'Birleştirmek için en az iki sınıf seçin.';
            return $res;
        }
        $courses = array_unique(array_map(static fn ($r) => (int) $r['course'], $rows));
        if (count($courses) > 1) {
            $res['error'] = 'Ortak ders yalnız aynı dersin satırlarından yapılır.';
            return $res;
        }
        $classes = array_map(static fn ($r) => (int) $r['class'], $rows);
        if (count(array_unique($classes)) !== count($classes)) {
            $res['error'] = 'Aynı sınıf bir ortak derste iki kez olamaz.';
            return $res;
        }
        $groups = array_values(array_unique(array_filter(array_map(static fn ($r) => (int) $r['group'], $rows))));
        if (count($groups) > 1) {
            $res['error'] = 'Seçilenler iki ayrı ortak derse ait; önce birini çözün.';
            return $res;
        }
        $teachers = array_values(array_unique(array_filter(array_map(static fn ($r) => (int) $r['teacher'], $rows))));
        if (count($teachers) > 1) {
            $res['error'] = 'Seçilen satırların öğretmenleri farklı; önce öğretmenlerden birini bırakın.';
            return $res;
        }
        $res['group']   = $groups[0] ?? 0;
        $res['teacher'] = $teachers[0] ?? 0;
        $res['hours_differ'] = count(array_unique(array_map(static fn ($r) => (int) $r['hours'], $rows))) > 1;
        return $res;
    }

    /**
     * Yeni dp_lessons satırı ekler (gerçek otomatik id ile) ve işlem geçmişine ekleme op'u yazar.
     * Geri alma satırı siler; yinele aynı id ile geri ekler (yeni bir işlem geri alınmış adımları
     * silerek id çakışmasını önler).
     * @param array<string,mixed> $row
     */
    public static function insertLesson(\PDO $db, array $row, array &$ops): int
    {
        $cols = self::WRITABLE['dp_lessons']['cols'];
        $vals = [];
        foreach ($cols as $c) {
            $vals[$c] = $row[$c] ?? null;
        }
        $vals['sort_order'] = (int) ($vals['sort_order'] ?? 0);
        $ph = implode(', ', array_fill(0, count($cols), '?'));
        $db->prepare("INSERT INTO dp_lessons (`" . implode('`, `', $cols) . "`) VALUES ({$ph})")->execute(array_values($vals));
        $id = (int) $db->lastInsertId();
        $ops[] = ['t' => 'dp_lessons', 'k' => ['id' => $id], 'b' => null, 'a' => $vals];
        return $id;
    }

    /** Yeni ortak ders grup numarası (lockRev altında çağrılır). */
    public static function nextGroup(\PDO $db, int $tid): int
    {
        $st = $db->prepare("SELECT COALESCE(MAX(group_id), 0) FROM dp_lessons WHERE table_id = ?");
        $st->execute([$tid]);
        return (int) $st->fetchColumn() + 1;
    }

    /** Son işlemler (en yeni üstte). */
    public static function history(\PDO $db, int $tid): array
    {
        $st = $db->prepare("
            SELECT ch.seq, ch.created_at, ch.label, ch.undone, u.first_name, u.last_name
            FROM dp_changes ch LEFT JOIN users u ON u.id = ch.user_id
            WHERE ch.table_id = ?
            ORDER BY ch.seq DESC
            LIMIT " . self::HISTORY_SHOWN . "
        ");
        $st->execute([$tid]);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[] = [
                'seq'    => (int) $r['seq'],
                'at'     => function_exists('dt_tr') ? dt_tr((string) $r['created_at']) : (string) $r['created_at'],
                'user'   => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
                'label'  => (string) $r['label'],
                'undone' => (int) $r['undone'] === 1,
            ];
        }
        return $out;
    }

    /** Son PRESENCE_SECONDS içinde programı başka biri düzenliyorsa adı. */
    public static function otherEditor(\PDO $db, array $table, int $userId): ?array
    {
        $eid = (int) ($table['editor_id'] ?? 0);
        $seen = (string) ($table['editor_seen_at'] ?? '');
        if ($eid < 1 || $eid === $userId || $seen === '' || strtotime($seen) < time() - self::PRESENCE_SECONDS) {
            return null;
        }
        $st = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ? LIMIT 1");
        $st->execute([$eid]);
        $u = $st->fetch(\PDO::FETCH_ASSOC);
        return $u ? ['name' => trim($u['first_name'] . ' ' . $u['last_name'])] : null;
    }

    /** «Şu an düzenliyor» işareti (yalnız düzenleme yetkisi olan pencere açıkken çağrılır). */
    public static function touchPresence(\PDO $db, int $tid, int $userId): void
    {
        $db->prepare("UPDATE dp_tables SET editor_id = ?, editor_seen_at = NOW() WHERE id = ?")->execute([$userId, $tid]);
    }

    // ================================================================
    // İŞLEM GÜNLÜĞÜ: kaydet, geri al, yinele
    // ================================================================

    /**
     * Sayaç kilidi: işlem öncesi çağrılır (transaction içinde). İstemcinin sayacı eskiyse DersProgramiStale.
     */
    public static function lockRev(\PDO $db, int $tid, ?int $clientRev): int
    {
        $st = $db->prepare("SELECT rev FROM dp_tables WHERE id = ? FOR UPDATE");
        $st->execute([$tid]);
        $rev = $st->fetchColumn();
        if ($rev === false) {
            throw new \RuntimeException('Program tablosu bulunamadı.');
        }
        if ($clientRev !== null && (int) $rev !== $clientRev) {
            throw new DersProgramiStale('Program başka bir kullanıcı tarafından değiştirildi.');
        }
        return (int) $rev;
    }

    public static function bumpRev(\PDO $db, int $tid, int $userId): void
    {
        $db->prepare("UPDATE dp_tables SET rev = rev + 1, editor_id = ?, editor_seen_at = NOW(), updated_at = NOW() WHERE id = ?")
           ->execute([$userId, $tid]);
    }

    /** Op listesini uygular. $forward=true → a hâline, false → b hâline (ters sırayla). */
    public static function applyOps(\PDO $db, array $ops, bool $forward): void
    {
        $list = $forward ? $ops : array_reverse($ops);
        foreach ($list as $op) {
            self::validateOp($op);
            $def    = self::WRITABLE[$op['t']];
            $target = $forward ? ($op['a'] ?? null) : ($op['b'] ?? null);
            $from   = $forward ? ($op['b'] ?? null) : ($op['a'] ?? null);
            $where  = implode(' AND ', array_map(static fn ($c) => "`{$c}` = ?", $def['key']));
            $keyVals = array_values($op['k']);

            if ($target === null) {
                $db->prepare("DELETE FROM `{$op['t']}` WHERE {$where}")->execute($keyVals);
            } elseif ($from === null) {
                $cols = array_merge($def['key'], array_keys($target));
                $vals = array_merge($keyVals, array_values($target));
                if (!empty($def['stamp'])) {
                    $cols[] = 'created_at';
                }
                $ph = implode(', ', array_fill(0, count($vals), '?')) . (!empty($def['stamp']) ? ', NOW()' : '');
                $insKw = in_array($op['t'], ['teacher_branches', 'dp_closed'], true) ? 'INSERT IGNORE INTO' : 'INSERT INTO';
                $db->prepare("{$insKw} `{$op['t']}` (`" . implode('`, `', $cols) . "`) VALUES ({$ph})")->execute($vals);
            } elseif ($target) {
                $set = implode(', ', array_map(static fn ($c) => "`{$c}` = ?", array_keys($target)));
                $db->prepare("UPDATE `{$op['t']}` SET {$set} WHERE {$where}")->execute(array_merge(array_values($target), $keyVals));
            }
        }
    }

    /**
     * Bir satırı istenen hâle getirir ve op'u listeye ekler (değişiklik yoksa hiçbir şey yapmaz).
     * $after null → satır silinir; satır yoksa eklenir (yalnız insert serbest tablolarda).
     * @param array<string,mixed> $key
     */
    public static function set(\PDO $db, string $table, array $key, ?array $after, array &$ops): void
    {
        $def = self::WRITABLE[$table] ?? null;
        if ($def === null) {
            throw new \InvalidArgumentException("Yazılamayan tablo: {$table}");
        }
        $cols   = $after !== null ? array_keys($after) : $def['cols'];
        $select = $cols ? '`' . implode('`, `', $cols) . '`' : '1 AS x';
        $where  = implode(' AND ', array_map(static fn ($c) => "`{$c}` = ?", $def['key']));
        $st = $db->prepare("SELECT {$select} FROM `{$table}` WHERE {$where} LIMIT 1");
        $st->execute(array_values($key));
        $row = $st->fetch(\PDO::FETCH_ASSOC);

        if ($row === false) {
            if ($after === null) {
                return;
            }
            $op = ['t' => $table, 'k' => $key, 'b' => null, 'a' => $after];
        } elseif ($after === null) {
            unset($row['x']);
            $op = ['t' => $table, 'k' => $key, 'b' => $row, 'a' => null];
        } else {
            $op = self::diffOp($table, $key, $row, $after);
            if ($op === null) {
                return;
            }
        }
        self::applyOps($db, [$op], true);
        $ops[] = $op;
    }

    /**
     * Uygulanmış op'ları işlem geçmişine yazar. Geri alınmış (yinelenmemiş) adımlar silinir.
     * @return bool kayıt yazıldı mı (op yoksa false)
     */
    public static function record(\PDO $db, int $tid, int $userId, string $label, array $ops): bool
    {
        if (!$ops) {
            return false;
        }
        $db->prepare("DELETE FROM dp_changes WHERE table_id = ? AND undone = 1")->execute([$tid]);
        $st = $db->prepare("SELECT COALESCE(MAX(seq), 0) FROM dp_changes WHERE table_id = ?");
        $st->execute([$tid]);
        $seq = (int) $st->fetchColumn() + 1;
        $db->prepare("INSERT INTO dp_changes (table_id, seq, user_id, created_at, label, ops, undone) VALUES (?, ?, ?, NOW(), ?, ?, 0)")
           ->execute([$tid, $seq, $userId ?: null, mb_substr($label, 0, 190), json_encode(array_values($ops), JSON_UNESCAPED_UNICODE)]);

        // Temizlik: en çok HISTORY_KEEP adım, en eski HISTORY_DAYS gün
        $db->prepare("DELETE FROM dp_changes WHERE table_id = ? AND (seq <= ? OR created_at < (NOW() - INTERVAL " . self::HISTORY_DAYS . " DAY))")
           ->execute([$tid, $seq - self::HISTORY_KEEP]);
        return true;
    }

    /** Son adımı geri alır. @return string|null geri alınan adımın adı (yoksa null) */
    public static function undo(\PDO $db, int $tid): ?string
    {
        $st = $db->prepare("SELECT id, label, ops FROM dp_changes WHERE table_id = ? AND undone = 0 ORDER BY seq DESC LIMIT 1");
        $st->execute([$tid]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        self::applyOps($db, self::decodeOps((string) $row['ops']), false);
        $db->prepare("UPDATE dp_changes SET undone = 1 WHERE id = ?")->execute([(int) $row['id']]);
        return (string) $row['label'];
    }

    /** Geri alınan ilk adımı yineler. */
    public static function redo(\PDO $db, int $tid): ?string
    {
        $st = $db->prepare("SELECT id, label, ops FROM dp_changes WHERE table_id = ? AND undone = 1 ORDER BY seq ASC LIMIT 1");
        $st->execute([$tid]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        self::applyOps($db, self::decodeOps((string) $row['ops']), true);
        $db->prepare("UPDATE dp_changes SET undone = 0 WHERE id = ?")->execute([(int) $row['id']]);
        return (string) $row['label'];
    }

    /**
     * «Bu adıma dön»: $seq'ten sonraki tüm adımlar geri alınır ($seq'in kendisi kalır).
     * $seq geri alınmış bir adımsa oraya kadar yinelenir. @return int geri alınan/yinelenen adım sayısı
     */
    public static function goTo(\PDO $db, int $tid, int $seq): int
    {
        $n = 0;
        $st = $db->prepare("SELECT id, ops FROM dp_changes WHERE table_id = ? AND undone = 0 AND seq > ? ORDER BY seq DESC");
        $st->execute([$tid, $seq]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            self::applyOps($db, self::decodeOps((string) $row['ops']), false);
            $db->prepare("UPDATE dp_changes SET undone = 1 WHERE id = ?")->execute([(int) $row['id']]);
            $n++;
        }
        $st = $db->prepare("SELECT id, ops FROM dp_changes WHERE table_id = ? AND undone = 1 AND seq <= ? ORDER BY seq ASC");
        $st->execute([$tid, $seq]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            self::applyOps($db, self::decodeOps((string) $row['ops']), true);
            $db->prepare("UPDATE dp_changes SET undone = 0 WHERE id = ?")->execute([(int) $row['id']]);
            $n++;
        }
        return $n;
    }

    private static function decodeOps(string $json): array
    {
        $ops = json_decode($json, true);
        if (!is_array($ops)) {
            throw new \RuntimeException('İşlem kaydı okunamadı.');
        }
        return $ops;
    }
}
