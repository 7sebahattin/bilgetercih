<?php
/**
 * StudentDefinitions — Öğrenci tanımları ve profil ek alanları (v56).
 *
 * Tanımlar & Ayarlar → Öğrenci Tanımları ekranından yönetilen 3 liste:
 *   - referans       : Referans (Kişisel Bilgiler kartı)
 *   - kurs_tipi      : Kurs Tipi (Okul Bilgileri kartı)
 *   - alan_bolum_dal : Alan / Bölüm / Dal (Okul Bilgileri kartı)
 *
 * Ayrıca student_profiles tablosuna reference_source, course_type, advisor_teacher_id,
 * department_field kolonlarını ve student_guardian_links tablosuna no_payment_reminder
 * (Veli ödeme ikazı gönderilmesin) kolonunu ekler.
 *
 * Tüm DDL işlemleri idempotenttir: hem Süper Admin → Migrasyon Merkezi kartı
 * (`student_definitions`) hem de ilk kullanımda ensureSchema() güvenle çalışır.
 */
final class StudentDefinitions
{
    public const TABLE = 'student_definitions';

    /** Kategori anahtarı → görünen başlık + açıklama + örnek. */
    public const CATEGORIES = [
        'referans' => [
            'label'       => 'Referans',
            'card'        => 'Kişisel Bilgiler',
            'placeholder' => 'Örn: SOSYAL MEDYA, VELİ TAVSİYESİ, AFİŞ...',
            'hint'        => 'Öğrencinin kuruma nasıl ulaştığı (Kişisel Bilgiler kartında seçilir).',
        ],
        'kurs_tipi' => [
            'label'       => 'Kurs Tipi',
            'card'        => 'Okul Bilgileri',
            'placeholder' => 'Örn: YKS, LGS, ARA SINIF, VIP...',
            'hint'        => 'Öğrencinin kayıtlı olduğu kurs türü (Okul Bilgileri kartında seçilir).',
        ],
        'alan_bolum_dal' => [
            'label'       => 'Alan Bölüm Dal',
            'card'        => 'Okul Bilgileri',
            'placeholder' => 'Örn: SAYISAL, EŞİT AĞIRLIK, SÖZEL, DİL...',
            'hint'        => 'Öğrencinin alan/bölüm/dal bilgisi (Okul Bilgileri kartında seçilir).',
        ],
    ];

    /** student_profiles tablosuna eklenen kolonlar: kolon => DDL. */
    public const PROFILE_COLUMNS = [
        'reference_source'   => 'VARCHAR(150) NULL DEFAULT NULL',
        'course_type'        => 'VARCHAR(150) NULL DEFAULT NULL',
        'advisor_teacher_id' => 'INT NULL DEFAULT NULL',
        'department_field'   => 'VARCHAR(150) NULL DEFAULT NULL',
    ];

    /** student_guardian_links tablosuna eklenen kolon. */
    public const GUARDIAN_COL = 'no_payment_reminder';

    private static bool $ensured = false;

    /** Kategori anahtarı geçerli mi? */
    public static function isValidCategory(string $category): bool
    {
        return isset(self::CATEGORIES[$category]);
    }

    /** Tanım adını temizler ve Türkçe BÜYÜK HARF yapar; boş/çok uzunsa null. */
    public static function normalizeName(string $raw): ?string
    {
        $val = class_exists('TrUpper', false)
            ? TrUpper::text($raw)
            : trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
        if ($val === '' || mb_strlen($val, 'UTF-8') > 150) {
            return null;
        }
        return $val;
    }

    /** Şema hazır mı kontrol et (migrasyon kartı ve sağlık kontrolü için). */
    public static function inspect(\PDO $db): array
    {
        $tableOk = SchemaCache::tableExists($db, self::TABLE);
        $missingProfile = [];
        foreach (array_keys(self::PROFILE_COLUMNS) as $col) {
            if (!SchemaCache::columnExists($db, 'student_profiles', $col)) {
                $missingProfile[] = $col;
            }
        }
        $guardianColOk = SchemaCache::columnExists($db, 'student_guardian_links', self::GUARDIAN_COL);
        $count = 0;
        if ($tableOk) {
            try {
                $count = (int) $db->query("SELECT COUNT(*) FROM `" . self::TABLE . "`")->fetchColumn();
            } catch (\Throwable $e) {
                $count = 0;
            }
        }
        return [
            'table'           => $tableOk,
            'missing_profile' => $missingProfile,
            'guardian_col'    => $guardianColOk,
            'count'           => $count,
            'ready'           => $tableOk && empty($missingProfile) && $guardianColOk,
        ];
    }

    /** Migrasyon kartı: tablo ve kolonları idempotent oluşturur. */
    public static function apply(\PDO $db): string
    {
        $notes = [];

        if (!SchemaCache::tableExists($db, self::TABLE)) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `category` VARCHAR(40) NOT NULL,
                    `name` VARCHAR(150) NOT NULL,
                    `sort_order` SMALLINT NOT NULL DEFAULT 0,
                    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_sd_cat_name` (`category`, `name`),
                    KEY `idx_sd_cat_active` (`category`, `is_active`, `sort_order`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $notes[] = 'student_definitions tablosu oluşturuldu';
        }

        if (SchemaCache::tableExists($db, 'student_profiles')) {
            foreach (self::PROFILE_COLUMNS as $col => $ddl) {
                if (!SchemaCache::columnExists($db, 'student_profiles', $col)) {
                    $db->exec("ALTER TABLE `student_profiles` ADD COLUMN `{$col}` {$ddl}");
                    $notes[] = "student_profiles.{$col} eklendi";
                }
            }
        }

        if (SchemaCache::tableExists($db, 'student_guardian_links')) {
            if (!SchemaCache::columnExists($db, 'student_guardian_links', self::GUARDIAN_COL)) {
                $db->exec("ALTER TABLE `student_guardian_links` ADD COLUMN `" . self::GUARDIAN_COL . "` TINYINT(1) NOT NULL DEFAULT 0");
                $notes[] = 'student_guardian_links.' . self::GUARDIAN_COL . ' eklendi';
            }
        }

        SchemaCache::forget();
        self::$ensured = true;

        return $notes ? implode('; ', $notes) . '.' : 'Tüm öğrenci tanımları tablo ve kolonları zaten mevcut.';
    }

    /**
     * İlk kullanımda eksik tablo/kolon varsa sessizce tamamlar.
     * Hata olursa (ör. kısıtlı DB yetkisi) sayfayı çökertmez; sadece loglar.
     */
    public static function ensureSchema(\PDO $db): void
    {
        if (self::$ensured) {
            return;
        }
        try {
            $st = self::inspect($db);
            if (!$st['ready']) {
                self::apply($db);
            } else {
                self::$ensured = true;
            }
        } catch (\Throwable $e) {
            error_log('[StudentDefinitions::ensureSchema] ' . $e->getMessage());
        }
    }

    /**
     * Kategorilere göre tanımları döndürür.
     * @return array<string, list<array{id:int,category:string,name:string,sort_order:int,is_active:int}>>
     */
    public static function grouped(\PDO $db, bool $onlyActive = true): array
    {
        $out = [];
        foreach (array_keys(self::CATEGORIES) as $cat) {
            $out[$cat] = [];
        }
        self::ensureSchema($db);
        if (!SchemaCache::tableExists($db, self::TABLE)) {
            return $out;
        }
        try {
            $sql = "SELECT id, category, name, sort_order, is_active FROM `" . self::TABLE . "`"
                 . ($onlyActive ? " WHERE is_active = 1" : "")
                 . " ORDER BY sort_order ASC, name ASC";
            foreach ($db->query($sql)->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $cat = (string) ($row['category'] ?? '');
                if (isset($out[$cat])) {
                    $out[$cat][] = [
                        'id'         => (int) $row['id'],
                        'category'   => $cat,
                        'name'       => (string) $row['name'],
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                        'is_active'  => (int) ($row['is_active'] ?? 1),
                    ];
                }
            }
        } catch (\Throwable $e) {
            error_log('[StudentDefinitions::grouped] ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Danışman öğretmen seçimi için aktif öğretmen listesi.
     * @return list<array{id:int,name:string,status:string}>
     */
    public static function teachers(\PDO $db, ?int $includeId = null): array
    {
        try {
            $hasBase = SchemaCache::columnExists($db, 'roles', 'base_role');
            $hasDel  = SchemaCache::columnExists($db, 'users', 'deleted_at');
            $roleCond = $hasBase ? "(r.name = 'ogretmen' OR r.base_role = 'ogretmen')" : "r.name = 'ogretmen'";
            $delCond  = $hasDel ? " AND u.deleted_at IS NULL" : "";
            $statusCond = $includeId && $includeId > 0
                ? " AND (u.status = 'active' OR u.id = " . (int) $includeId . ")"
                : " AND u.status = 'active'";

            $sql = "
                SELECT u.id, u.first_name, u.last_name, u.status
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE {$roleCond}{$delCond}{$statusCond}
                ORDER BY u.first_name ASC, u.last_name ASC
            ";
            $rows = $db->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
            $out = [];
            foreach ($rows as $r) {
                $name = trim(((string) ($r['first_name'] ?? '')) . ' ' . ((string) ($r['last_name'] ?? '')));
                if ($name === '') {
                    continue;
                }
                $out[] = [
                    'id'     => (int) $r['id'],
                    'name'   => $name,
                    'status' => (string) ($r['status'] ?? 'active'),
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('[StudentDefinitions::teachers] ' . $e->getMessage());
            return [];
        }
    }

    /** Danışman öğretmen ID'sinden okunur ad soyad döndürür. */
    public static function teacherName(\PDO $db, ?int $teacherId): ?string
    {
        if (!$teacherId || $teacherId <= 0) {
            return null;
        }
        try {
            $st = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ? LIMIT 1");
            $st->execute([$teacherId]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $name = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
            return $name !== '' ? $name : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
