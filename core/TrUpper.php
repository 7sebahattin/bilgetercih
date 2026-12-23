<?php
/**
 * TrUpper — Türkçe BÜYÜK HARF veri girişi kuralı (v27).
 *
 * KURAL (kurum sahibi kararı, 2026-12): Panelde yazılan her metin veri girişi
 * Türkçe kurala uygun BÜYÜK HARF kaydedilir (i→İ, ı→I, ş→Ş, ğ→Ğ, ü→Ü, ö→Ö, ç→Ç).
 *
 * Üç katman:
 *  1. İstemci: assets/panel/js/tr-upper.js — metin kutuları ve textarea yazarken büyür
 *     (varsayılan açık; istisna için alana/forma data-buyuk-harf="hayir").
 *  2. Sunucu: TrUpper::normalizeRequest() — panel/index.php her POST'ta, yalnızca
 *     LINE_KEYS / MULTI_KEYS listesindeki serbest metin alanlarını büyütür.
 *     Seçim (select) / durum / rol / enum değerleri bu listede OLMADIĞI için dokunulmaz.
 *     Excel içe aktarımları ve JSON uçları TrUpper::text() ile kendileri büyütür.
 *  3. Mevcut veri: «uppercase_data» migrasyon kartı (DB_TARGETS / BURS_TARGETS).
 *
 * İSTİSNALAR (asla büyütülmez): kullanıcı adı, şifre, PIN, e-posta, web adresi,
 * CSRF/jeton, dosya adı; SMS/WhatsApp metinleri, duyuru ve mesaj metinleri,
 * web sitesi içerikleri, rol kodları, sistem ayarları, bursluluk seans adları.
 *
 * Yeni bir serbest metin alanı eklerken: alan adını LINE_KEYS (tek satır) ya da
 * MULTI_KEYS (çok satırlı not) listesine, kaydedildiği kolonu DB_TARGETS'a ekleyin.
 * Ham strtoupper()/mb_strtoupper() Türkçe metinde KULLANILMAZ (i→I bozulur).
 */
final class TrUpper
{
    /** Tek satırlık serbest metin POST alanları (boşluklar teklenir). */
    public const LINE_KEYS = [
        'olumsuz_neden', 'name', 'label', 'first_name', 'last_name', 'guardian_first_name', 'guardian_last_name',
        'guardian_name', 'veli_first_name', 'veli_last_name', 'ad_soyad', 'veli_ad_soyad',
        'course_name', 'code', 'title', 'address', 'city', 'district', 'school_name', 'okul_adi',
        'sube', 'classroom', 'floor', 'vendor', 'receipt_no', 'bank_name', 'iban', 'yeni_ad',
        'topic', 'reason', 'teacher_name', 'payer_name', 'short_name', 'anne_adi', 'baba_adi',
        'reference_detail',
    ];

    /** Çok satırlı not alanları (satır sonları korunur). */
    public const MULTI_KEYS = [
        'notes', 'note', 'new_note', 'notlar', 'description', 'health_notes', 'action_taken',
        'detay', 'teklif', 'teacher_note', 'student_note', 'admin_note', 'feedback', 'content',
    ];

    /**
     * Bu yollarda (ön ek) sunucu hiçbir alanı büyütmez: giriş/şifre/PIN, rol kodları,
     * sistem ayarları, migrasyon/yedek, iletişim metinleri (mesaj, duyuru, SMS, geri bildirim)
     * ve halka açık web sitesi içerikleri.
     */
    public const SKIP_PATHS = [
        '/panel/giris', '/panel/sifre-degistir', '/panel/profil/sifre', '/panel/profil/pin',
        '/panel/pin-belirle', '/panel/kilit', '/panel/super-admin/rol', '/panel/super-admin/ayarlar',
        '/panel/super-admin/migrasyon', '/panel/super-admin/yedek', '/panel/super-admin/geribildirim',
        '/panel/feedback', '/panel/website', '/panel/duyuru', '/panel/mesaj', '/panel/sms',
        '/panel/push', '/panel/bildirim', '/panel/bursluluk/basvurular/ayarlar',
        '/panel/odeme/hatirlatma', '/panel/devamsizlik/veli-bildir', '/panel/finans/sms', '/panel/hatirlatma',
    ];

    /** Bu adı taşıyan alan, listede olsa bile asla büyütülmez (güvenlik ağı). */
    private const NEVER_KEY = '/(pass|sifre|şifre|pin|email|e_posta|eposta|username|kullanici_adi|token|csrf|url|secret|api_?key|seans|_method)/i';

    /**
     * Mevcut veriyi çeviren migrasyon kartının hedefleri (ana veritabanı).
     * [tablo => [kolon => çok satırlı mı]]. Tablo/kolon yoksa atlanır.
     */
    public const DB_TARGETS = [
        'users'                  => ['first_name' => false, 'last_name' => false],
        'pre_registrations'      => ['first_name' => false, 'last_name' => false, 'school_name' => false,
                                     'guardian_name' => false, 'lost_reason' => false],
        'pre_registration_notes' => ['note' => true],
        'student_profiles'       => ['school_name' => false, 'sube' => false, 'city' => false, 'district' => false,
                                     'address' => true, 'health_notes' => true, 'notes' => true,
                                     'anne_adi' => false, 'baba_adi' => false],
        'student_admin_notes'    => ['note' => true],
        'classes'                => ['name' => false],
        'class_schedules'        => ['classroom' => false],
        'courses'                => ['name' => false, 'code' => false, 'group_name' => false],
        'dp_teachers'            => ['short_name' => false],
        'dp_periods'             => ['long_name' => false, 'short_name' => false],
        'terms'                  => ['name' => false],
        'student_definitions'    => ['name' => false],
        'expense_categories'     => ['name' => false],
        'expenses'               => ['description' => true, 'vendor' => false],
        'contracts'              => ['notes' => true, 'close_reason' => true],
        'refunds'                => ['reason' => true, 'void_reason' => true],
        'contract_price_history' => ['reason' => true],
        'payments'               => ['notes' => true, 'receipt_no' => false, 'payer_name' => false, 'void_reason' => true],
        'payment_methods'        => ['name' => false],
        'cash_accounts'          => ['name' => false, 'bank_name' => false, 'iban' => false],
        'staff_salaries'         => ['notes' => true],
        'cash_movements'         => ['description' => true, 'void_reason' => true],
        'cash_transfers'         => ['note' => true],
        'cash_closings'          => ['note' => true, 'reopen_reason' => true],
        'guidance_notes'         => ['note' => true, 'action_taken' => true],
        'attendance_sessions'    => ['topic' => false, 'notes' => true],
        'attendance_records'     => ['note' => true],
        'assignments'            => ['title' => false, 'description' => true],
        'assignment_submissions' => ['feedback' => true],
        'etut_slots'             => ['classroom' => false, 'notes' => true],
        'etut_bookings'          => ['topic' => false],
        'bursluluk_rooms'        => ['floor' => false, 'name' => false, 'notes' => true],
        'bursluluk_applications' => ['ad_soyad' => false, 'okul_adi' => false, 'veli_ad_soyad' => false,
                                     'sube' => false, 'notlar' => true],
    ];

    /** Bursluluk veritabanı (derspros_bilgetercih) hedefleri. */
    public const BURS_TARGETS = [
        'students'   => ['ad_soyad' => false, 'teklif' => true, 'detay' => true],
        'interviews' => ['teacher_name' => false, 'note' => true],
    ];

    // ----------------------------------------------------------------
    // DÖNÜŞÜM
    // ----------------------------------------------------------------

    /**
     * Türkçe büyük harf. Baş/son boşluk kırpılır; tek satırda boşluklar teklenir,
     * çok satırda satır sonları korunur.
     */
    public static function text(mixed $value, bool $multiline = false): string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return '';
        }
        $value = (string) $value;
        if ($multiline) {
            $v = trim(str_replace(["\r\n", "\r"], "\n", $value));
            $v = (string) preg_replace('/[ \t]+/u', ' ', $v);
        } else {
            $v = trim((string) preg_replace('/\s+/u', ' ', $value));
        }
        if ($v === '') {
            return '';
        }
        // Ayrışmış noktalı i (i + U+0307) tek İ olsun; i→İ, ı→I sonra genel büyütme.
        $v = str_replace(["i\u{0307}", "I\u{0307}"], 'İ', $v);
        $v = strtr($v, ['i' => 'İ', 'ı' => 'I']);
        return mb_strtoupper($v, 'UTF-8');
    }

    /** null korunur (isteğe bağlı alanların «boş» anlamı bozulmasın). */
    public static function nullable(?string $value, bool $multiline = false): ?string
    {
        return $value === null ? null : self::text($value, $multiline);
    }

    /**
     * Dizideki belirtilen anahtarları büyütür; yoksa ya da metin değilse dokunmaz.
     * @param array<string,mixed> $data
     * @param list<string> $lineKeys
     * @param list<string> $multiKeys
     * @return array<string,mixed>
     */
    public static function fields(array $data, array $lineKeys, array $multiKeys = []): array
    {
        foreach ($lineKeys as $k) {
            if (isset($data[$k]) && is_string($data[$k])) {
                $data[$k] = self::text($data[$k]);
            }
        }
        foreach ($multiKeys as $k) {
            if (isset($data[$k]) && is_string($data[$k])) {
                $data[$k] = self::text($data[$k], true);
            }
        }
        return $data;
    }

    /** Değer zaten büyük harf mi (dönüşümde değişmiyor mu)? */
    public static function isUpper(string $value, bool $multiline = false): bool
    {
        return $value === '' || $value === self::text($value, $multiline);
    }

    // ----------------------------------------------------------------
    // İSTEK NORMALİZASYONU (panel/index.php)
    // ----------------------------------------------------------------

    public static function pathSkipped(string $path): bool
    {
        $path = '/' . ltrim($path, '/');
        foreach (self::SKIP_PATHS as $prefix) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * POST gövdesindeki serbest metin alanlarını büyütür (yalnız LINE_KEYS / MULTI_KEYS).
     * İç içe diziler (name[], rows[0][first_name]) de gezilir.
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    public static function normalizePost(array $post, string $path): array
    {
        if (self::pathSkipped($path)) {
            return $post;
        }
        return self::walk($post, null);
    }

    /** panel/index.php çağırır: $_POST yerinde normalize edilir. */
    public static function normalizeRequest(string $path, string $method): void
    {
        if (strtoupper($method) === 'GET' || empty($_POST)) {
            return;
        }
        $_POST = self::normalizePost($_POST, $path);
    }

    /**
     * @param array<int|string,mixed> $arr
     * @param 'line'|'multi'|null $mode üst anahtardan gelen kip (dizi değerleri için)
     * @return array<int|string,mixed>
     */
    private static function walk(array $arr, ?string $mode): array
    {
        foreach ($arr as $k => $v) {
            $kMode = $mode;
            if (is_string($k)) {
                $kMode = self::keyMode($k);
            }
            if (is_array($v)) {
                $arr[$k] = self::walk($v, $kMode);
            } elseif (is_string($v) && $kMode !== null) {
                $arr[$k] = self::text($v, $kMode === 'multi');
            }
        }
        return $arr;
    }

    /** @return 'line'|'multi'|null */
    private static function keyMode(string $key): ?string
    {
        if (preg_match(self::NEVER_KEY, $key)) {
            return null;
        }
        if (in_array($key, self::LINE_KEYS, true)) {
            return 'line';
        }
        if (in_array($key, self::MULTI_KEYS, true)) {
            return 'multi';
        }
        return null;
    }

    // ----------------------------------------------------------------
    // MEVCUT VERİ — migrasyon kartı «uppercase_data»
    // ----------------------------------------------------------------

    /**
     * Var olan tablo/kolonlar.
     * @param array<string, array<string,bool>> $targets
     * @return array<string, array<string,bool>>
     */
    private static function existingTargets(\PDO $db, array $targets): array
    {
        $cols = [];
        try {
            $st = $db->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()");
            foreach ($st->fetchAll(\PDO::FETCH_NUM) as [$t, $c]) {
                $cols[strtolower((string) $t)][strtolower((string) $c)] = true;
            }
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($targets as $table => $columns) {
            if (!isset($cols[$table]['id'])) {
                continue;
            }
            foreach ($columns as $col => $multi) {
                if (isset($cols[$table][$col])) {
                    $out[$table][$col] = $multi;
                }
            }
        }
        return $out;
    }

    /**
     * Küçük harf içeren (henüz dönüşmemiş) satır sayıları. Salt okunur.
     * @param array<string, array<string,bool>> $targets
     * @return array{pending:int, tables:array<string,int>}
     */
    public static function inspect(\PDO $db, array $targets): array
    {
        $tables = [];
        $total = 0;
        foreach (self::existingTargets($db, $targets) as $table => $columns) {
            $n = 0;
            foreach (self::scan($db, $table, $columns) as $row) {
                $n++;
            }
            if ($n > 0) {
                $tables[$table] = $n;
                $total += $n;
            }
        }
        return ['pending' => $total, 'tables' => $tables];
    }

    /**
     * Dönüşmesi gereken satırları üretir: [id, [kolon => yeni değer]].
     * @param array<string,bool> $columns
     * @return \Generator<int, array{0:int, 1:array<string,string>}>
     */
    private static function scan(\PDO $db, string $table, array $columns): \Generator
    {
        $colSql = implode(', ', array_map(static fn(string $c): string => "`{$c}`", array_keys($columns)));
        $st = $db->query("SELECT `id`, {$colSql} FROM `{$table}`");
        while ($r = $st->fetch(\PDO::FETCH_ASSOC)) {
            $changes = [];
            foreach ($columns as $col => $multi) {
                $val = $r[$col] ?? null;
                if (!is_string($val) || $val === '') {
                    continue;
                }
                $new = self::text($val, $multi);
                if ($new !== $val && $new !== '') {
                    $changes[$col] = $new;
                }
            }
            if ($changes) {
                yield [(int) $r['id'], $changes];
            }
        }
    }

    /**
     * Dönüşümü uygular. Benzersizlik çakışan satır atlanır ve sayılır.
     * @param array<string, array<string,bool>> $targets
     * @return array{updated:int, conflicts:int, tables:array<string,int>}
     */
    public static function convert(\PDO $db, array $targets): array
    {
        $updated = 0;
        $conflicts = 0;
        $tables = [];
        foreach (self::existingTargets($db, $targets) as $table => $columns) {
            $rows = iterator_to_array(self::scan($db, $table, $columns), false);
            foreach ($rows as [$id, $changes]) {
                $set = implode(', ', array_map(static fn(string $c): string => "`{$c}` = ?", array_keys($changes)));
                try {
                    $db->prepare("UPDATE `{$table}` SET {$set} WHERE `id` = ?")
                       ->execute([...array_values($changes), $id]);
                    $updated++;
                    $tables[$table] = ($tables[$table] ?? 0) + 1;
                } catch (\Throwable $e) {
                    $conflicts++;
                }
            }
        }
        return ['updated' => $updated, 'conflicts' => $conflicts, 'tables' => $tables];
    }

    /** Son 24 saatte bu veritabanının yedeği indirildi mi? ($target: 'main' | 'bursluluk') İndirme zamanı veya null. */
    public static function recentBackupAt(\PDO $db, string $target = 'main'): ?string
    {
        try {
            $st = $db->prepare("
                SELECT MAX(created_at) FROM audit_logs
                WHERE action = 'DB_BACKUP_DOWNLOAD' AND target_type = ?
                  AND created_at >= (NOW() - INTERVAL 1 DAY)
            ");
            $st->execute([$target]);
            $v = $st->fetchColumn();
            return $v ? (string) $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
