<?php
/**
 * StudentHistory — Öğrenci işlem geçmişi (v37, kullanıcı kararı).
 *
 * Öğrenci kaydı / düzenlemesi denetim günlüğüne alan bazında «eski → yeni» olarak yazılır
 * (STUDENT_CREATE, STUDENT_UPDATE, STUDENT_PHOTO) ve öğrenci kartındaki «İşlem Geçmişi»
 * sekmesinde finans işlemleriyle (ödeme, iade, iptal, ücret, plan, kaydı kapat…) tek
 * listede, en yeniden eskiye gösterilir.
 *
 * Kurallar:
 *  - Şifre / şifre özeti / jeton ASLA yazılmaz (anlık görüntüye hiç alınmaz).
 *  - TC Kimlik No günlüğe yalnız maskeli yazılır (ilk 3 + son 2 hane).
 *  - Değişmeyen alan yazılmaz; hiçbir alan değişmediyse kayıt atılmaz.
 *  - Sorgular audit_logs (target_type, target_id) index'ini kullanır
 *    (migrasyon kartı `student_history`); index yoksa da çalışır.
 */
class StudentHistory
{
    /** Geçmişi görme yetkisi (permissions: students / history). */
    public const PERM = 'students_history';

    /** Geçmişi görebilen roller (admin her zaman; diğerleri ayrıca PERM ister). */
    public const VIEW_ROLES = ['admin', 'yonetici', 'kurucu', 'muhasebe'];

    /** Alan → Türkçe etiket (anlık görüntü sırası = ekrandaki sıra). */
    public const FIELDS = [
        'first_name'     => 'Ad',
        'last_name'      => 'Soyad',
        'tc_no'          => 'TC Kimlik No',
        'phone'          => 'Telefon',
        'email'          => 'E-posta',
        'status'         => 'Hesap durumu',
        'student_number' => 'Kurum No',
        'class'          => 'Kurum Şubesi',
        'school_name'        => 'Okul Adı',
        'school_grade'       => 'Okul Sınıfı',
        'sube'               => 'Okul Şubesi',
        'reference_source'   => 'Referans',
        'course_type'        => 'Kurs Tipi',
        'advisor_teacher_id' => 'Danışman Öğretmen',
        'department_field'   => 'Alan Bölüm Dal',
        'birth_date'         => 'Doğum Tarihi',
        'anne_adi'           => 'Anne Adı',
        'baba_adi'           => 'Baba Adı',
        'gender'             => 'Cinsiyet',
        'address'            => 'Açık Adres',
        'city'               => 'İl',
        'district'           => 'İlçe',
        'blood_type'         => 'Kan Grubu',
        'health_notes'       => 'Sağlık Notları',
        'notes'              => 'Not',
        'anne_tlf'           => 'Anne Telefonu',
        'baba_tlf'           => 'Baba Telefonu',
        'photo'              => 'Fotoğraf',
        'guardians'          => 'Veliler',
    ];

    /** users tablosundan alınan alanlar. */
    private const USER_COLS = ['first_name', 'last_name', 'tc_no', 'phone', 'email', 'status'];

    /** student_profiles tablosundan alınan alanlar. */
    private const PROFILE_COLS = [
        'student_number', 'school_name', 'school_grade', 'sube', 'reference_source', 'course_type',
        'advisor_teacher_id', 'department_field', 'birth_date', 'anne_adi', 'baba_adi', 'gender',
        'address', 'city', 'district', 'blood_type', 'health_notes', 'notes', 'anne_tlf', 'baba_tlf', 'photo_path',
    ];

    /** Eylem → Türkçe etiket. */
    public const ACTIONS = [
        'STUDENT_CREATE'          => 'Öğrenci kaydı oluşturuldu',
        'STUDENT_UPDATE'          => 'Öğrenci bilgileri düzenlendi',
        'STUDENT_PHOTO'           => 'Fotoğraf değişti',
        'STUDENT_RENEW'           => 'Kayıt yenilendi',
        'STUDENT_ADMIN_NOTE_CREATE' => 'İdareci notu eklendi',
        'STUDENT_ADMIN_NOTE_UPDATE' => 'İdareci notu düzenlendi',
        'STUDENT_ADMIN_NOTE_DELETE' => 'İdareci notu silindi',
        'USER_CREATE'             => 'Kullanıcı hesabı oluşturuldu',
        'USER_UPDATE'             => 'Kullanıcı hesabı düzenlendi',
        'USER_ACTIVATE'           => 'Hesap aktif yapıldı',
        'USER_DEACTIVATE'         => 'Hesap pasife alındı',
        'USER_PASSWORD_SHARE'     => 'Giriş şifresi paylaşıldı',
        'FINANCE_PRICE_SET'       => 'Ücret girildi',
        'FINANCE_PRICE_CHANGE'    => 'Ücret değişti',
        'FINANCE_PLAN_FINALIZE'   => 'Taksit planı kesinleştirildi',
        'FINANCE_PLAN_EDIT'       => 'Taksit planı düzenlendi',
        'FINANCE_PAYMENT'         => 'Ödeme alındı',
        'FINANCE_PAYMENT_VOID'    => 'Ödeme iptal edildi',
        'FINANCE_REFUND'          => 'Geri ödeme yapıldı',
        'FINANCE_REFUND_VOID'     => 'Geri ödeme iptal edildi',
        'FINANCE_CLOSE'           => 'Kayıt kapatıldı',
        'FINANCE_EARSIV_TOGGLE'   => 'e-Arşiv ayarı değişti',
        'FINANCE_DOC_UPLOAD'      => 'İmzalı sözleşme yüklendi',
        'FINANCE_DOC_REMOVE'      => 'İmzalı sözleşme kaldırıldı',
        'FINANCE_SHARE'           => 'Makbuz WhatsApp\'ta paylaşıldı',
        'FINANCE_RECEIPT_PRINT'   => 'Makbuz yazdırıldı',
        'FINANCE_STATEMENT_PRINT' => 'Hesap ekstresi yazdırıldı',
        'FINANCE_SMS_MANUAL'      => 'Veliye SMS gönderildi',
    ];

    /** Renk sınıfı: düzenleme / para girişi / iptal-iade / bilgi. */
    private const TONES = [
        'STUDENT_CREATE' => 'new', 'STUDENT_UPDATE' => 'edit', 'STUDENT_PHOTO' => 'edit', 'STUDENT_RENEW' => 'new',
        'STUDENT_ADMIN_NOTE_CREATE' => 'new', 'STUDENT_ADMIN_NOTE_UPDATE' => 'edit', 'STUDENT_ADMIN_NOTE_DELETE' => 'danger',
        'USER_UPDATE' => 'edit', 'USER_ACTIVATE' => 'edit', 'USER_DEACTIVATE' => 'warn',
        'FINANCE_PAYMENT' => 'money', 'FINANCE_PRICE_SET' => 'money', 'FINANCE_PRICE_CHANGE' => 'warn',
        'FINANCE_PAYMENT_VOID' => 'danger', 'FINANCE_REFUND' => 'warn', 'FINANCE_REFUND_VOID' => 'danger',
        'FINANCE_CLOSE' => 'danger', 'FINANCE_PLAN_FINALIZE' => 'money', 'FINANCE_PLAN_EDIT' => 'edit',
    ];

    /** Okunur listeye alınmayan, gürültü üreten kayıtlar (yazdırma/paylaşım yine de gösterilir). */
    private const HIDE_ACTIONS = [];

    // ================================================================
    // MİGRASYON KARTI `student_history` (Süper Admin → Migrasyon Merkezi)
    // ================================================================

    /** Kartın denetlediği index adı (audit_logs: target_type, target_id). */
    public const INDEX_NAME = 'idx_audit_target';

    /**
     * Kart durumu: muhasebe rolünde students_update var mı, students/history yetkisi var mı,
     * audit_logs'ta (target_type, target_id) ile başlayan index var mı.
     * @return array{muhasebe:?bool,perm:bool,index:bool}  muhasebe=null → bu kurulumda muhasebe rolü yok
     */
    public static function inspect(\PDO $db): array
    {
        $out = ['muhasebe' => null, 'perm' => false, 'index' => false];
        try {
            $st = $db->prepare("SELECT 1 FROM permissions WHERE module = 'students' AND action = 'history' LIMIT 1");
            $st->execute();
            $out['perm'] = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
        }
        try {
            $rid = $db->query("SELECT id FROM roles WHERE name = 'muhasebe' LIMIT 1")->fetchColumn();
            if ($rid) {
                $st = $db->prepare("
                    SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
                    WHERE rp.role_id = ? AND p.module = 'students' AND p.action = 'update' LIMIT 1
                ");
                $st->execute([(int) $rid]);
                $out['muhasebe'] = (bool) $st->fetchColumn();
            }
        } catch (\Throwable $e) {
        }
        $out['index'] = self::hasTargetIndex($db);
        return $out;
    }

    public static function isApplied(array $inspect): bool
    {
        return $inspect['perm'] && $inspect['index'] && $inspect['muhasebe'] !== false;
    }

    /** audit_logs'ta (target_type, target_id) ile başlayan bir index var mı? */
    public static function hasTargetIndex(\PDO $db): bool
    {
        try {
            $st = $db->prepare("
                SELECT INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'audit_logs'
                ORDER BY INDEX_NAME, SEQ_IN_INDEX
            ");
            $st->execute();
            $idx = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $idx[$r['INDEX_NAME']][(int) $r['SEQ_IN_INDEX']] = strtolower((string) $r['COLUMN_NAME']);
            }
            foreach ($idx as $cols) {
                if (($cols[1] ?? '') === 'target_type' && ($cols[2] ?? '') === 'target_id') {
                    return true;
                }
            }
        } catch (\Throwable $e) {
        }
        return false;
    }

    /**
     * Kartı uygular (tekrar çalıştırılabilir, veri silmez/değiştirmez):
     *  1) audit_logs (target_type, target_id) index'i (kolonlar varsa ve index yoksa)
     *  2) students/history yetkisi; YALNIZ ilk oluşturulduğunda yönetici + kurucu rollerine
     *  3) muhasebe rolüne students/update — INSERT IGNORE
     */
    public static function apply(\PDO $db): string
    {
        $done = [];

        if (!self::hasTargetIndex($db)
            && SchemaCache::columnExists($db, 'audit_logs', 'target_type')
            && SchemaCache::columnExists($db, 'audit_logs', 'target_id')) {
            $db->exec("ALTER TABLE audit_logs ADD INDEX `" . self::INDEX_NAME . "` (target_type, target_id)");
            $done[] = 'audit_logs index eklendi';
        } elseif (!SchemaCache::columnExists($db, 'audit_logs', 'target_id')) {
            $done[] = 'audit_logs.target_id yok (önce «Gelişmiş Audit Log Sütunları» kartını çalıştırın)';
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

        $roleIds = [];
        foreach ($db->query("SELECT id, name FROM roles")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $roleIds[(string) $r['name']] = (int) $r['id'];
        }
        $find  = $db->prepare("SELECT id FROM permissions WHERE module = ? AND action = ? LIMIT 1");
        $ins   = $db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES (?, ?, ?)");
        $grant = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        $permId = static function (string $m, string $a, string $label, bool &$created) use ($find, $ins): int {
            $find->execute([$m, $a]);
            $id = (int) ($find->fetchColumn() ?: 0);
            if ($id === 0) {
                $ins->execute([$m, $a, $label]);
                $find->execute([$m, $a]);
                $id = (int) ($find->fetchColumn() ?: 0);
                $created = $id > 0;
            }
            return $id;
        };

        $created = false;
        $hid = $permId('students', 'history', 'Öğrenci — İşlem Geçmişini Gör', $created);
        if ($hid && $created) {
            $n = 0;
            foreach (['yonetici', 'kurucu'] as $rn) {
                if (isset($roleIds[$rn])) {
                    $grant->execute([$roleIds[$rn], $hid]);
                    $n += $grant->rowCount();
                }
            }
            $done[] = "İşlem geçmişi yetkisi eklendi ({$n} rol)";
        }

        if (isset($roleIds['muhasebe'])) {
            $c   = false;
            $pid = $permId('students', 'update', 'Öğrenci Yönetimi — Güncelle', $c);
            $n   = 0;
            if ($pid) {
                $grant->execute([$roleIds['muhasebe'], $pid]);
                $n = $grant->rowCount();
            }
            $done[] = $n ? 'muhasebe rolüne öğrenci düzenleme yetkisi verildi' : 'muhasebe rolünde öğrenci düzenleme zaten var';
        } else {
            $done[] = 'muhasebe rolü yok';
        }

        SchemaCache::forget();
        return $done ? implode('; ', $done) : 'Değişiklik gerekmedi.';
    }

    // ================================================================
    // ANLIK GÖRÜNTÜ & FARK
    // ================================================================

    /**
     * Öğrencinin karşılaştırılabilir anlık görüntüsü (yalnız okunur değerler, şifre yok).
     * Öğrenci bulunamazsa boş dizi.
     */
    public static function snapshot(\PDO $db, int $studentId): array
    {
        if ($studentId <= 0) {
            return [];
        }
        try {
            $st = $db->prepare('SELECT ' . implode(', ', self::USER_COLS) . ' FROM users WHERE id = ? LIMIT 1');
            $st->execute([$studentId]);
            $u = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$u) {
                return [];
            }
            $snap = [];
            foreach (self::USER_COLS as $c) {
                $snap[$c] = self::norm($u[$c] ?? null);
            }

            $cols = [];
            foreach (self::PROFILE_COLS as $c) {
                if (SchemaCache::columnExists($db, 'student_profiles', $c)) {
                    $cols[] = $c;
                }
            }
            $p = [];
            if ($cols) {
                $st = $db->prepare('SELECT ' . implode(', ', $cols) . ' FROM student_profiles WHERE user_id = ? LIMIT 1');
                $st->execute([$studentId]);
                $p = $st->fetch(\PDO::FETCH_ASSOC) ?: [];
            }
            foreach (self::PROFILE_COLS as $c) {
                if ($c === 'photo_path') {
                    $snap['photo'] = self::norm($p['photo_path'] ?? null);
                    continue;
                }
                if ($c === 'advisor_teacher_id') {
                    $advId = isset($p['advisor_teacher_id']) ? (int) $p['advisor_teacher_id'] : 0;
                    $snap[$c] = ($advId > 0 && class_exists('StudentDefinitions', false))
                        ? StudentDefinitions::teacherName($db, $advId)
                        : ($advId > 0 ? (string) $advId : null);
                    continue;
                }
                $snap[$c] = self::norm($p[$c] ?? null);
            }

            // Aktif şube kayıtları: «12-A (2026-2027)»
            $classes = [];
            try {
                $st = $db->prepare("
                    SELECT c.name AS cname, t.name AS tname
                    FROM class_enrollments ce
                    JOIN classes c ON c.id = ce.class_id
                    LEFT JOIN terms t ON t.id = ce.term_id
                    WHERE ce.student_id = ? AND ce.left_at IS NULL
                    ORDER BY ce.term_id, c.name
                ");
                $st->execute([$studentId]);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $classes[] = trim((string) $r['cname']) . ($r['tname'] ? ' (' . $r['tname'] . ')' : '');
                }
            } catch (\Throwable $e) {
                // terms tablosu/kolonu yoksa yalnız şube adı
                try {
                    $st = $db->prepare("
                        SELECT c.name FROM class_enrollments ce JOIN classes c ON c.id = ce.class_id
                        WHERE ce.student_id = ? AND ce.left_at IS NULL ORDER BY c.name
                    ");
                    $st->execute([$studentId]);
                    $classes = array_map('strval', $st->fetchAll(\PDO::FETCH_COLUMN));
                } catch (\Throwable $e2) {
                    $classes = [];
                }
            }
            $snap['class'] = $classes ? implode(', ', $classes) : null;

            // Veliler: «AD SOYAD (Anne) 532 123 45 67 ★»
            $guards = [];
            try {
                $st = $db->prepare("
                    SELECT u.first_name, u.last_name, u.phone, u.tc_no, sgl.relationship, sgl.is_primary
                    FROM student_guardian_links sgl
                    JOIN users u ON u.id = sgl.guardian_id
                    WHERE sgl.student_id = ?
                    ORDER BY sgl.is_primary DESC, sgl.id ASC
                ");
                $st->execute([$studentId]);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $g) {
                    $name = trim(($g['first_name'] ?? '') . ' ' . ($g['last_name'] ?? ''));
                    $rel  = self::relationLabel((string) ($g['relationship'] ?? ''));
                    $tel  = class_exists('Phone') ? Phone::display((string) ($g['phone'] ?? '')) : (string) ($g['phone'] ?? '');
                    $gtc  = trim((string) ($g['tc_no'] ?? ''));
                    $guards[] = trim($name . ($rel !== '' ? ' (' . $rel . ')' : '') . ' ' . $tel . ($gtc !== '' ? ' TC ' . self::maskTc($gtc) : ''))
                              . (!empty($g['is_primary']) ? ' ★' : '');
                }
            } catch (\Throwable $e) {
                $guards = [];
            }
            $snap['guardians'] = $guards ? implode('; ', $guards) : null;

            return $snap;
        } catch (\Throwable $e) {
            error_log('StudentHistory::snapshot: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * İki anlık görüntü arasındaki farklar: ['alan' => ['eski', 'yeni'], …].
     * Telefonlar biçimden bağımsız karşılaştırılır (0532… = 532…).
     */
    public static function diff(array $old, array $new): array
    {
        $out = [];
        foreach (array_keys(self::FIELDS) as $k) {
            if (!array_key_exists($k, $old) && !array_key_exists($k, $new)) {
                continue;
            }
            $a = self::norm($old[$k] ?? null);
            $b = self::norm($new[$k] ?? null);
            if (self::isPhoneField($k)) {
                $a = self::phoneKey($a);
                $b = self::phoneKey($b);
            }
            if ($a === $b) {
                continue;
            }
            $out[$k] = [self::forLog($k, $old[$k] ?? null), self::forLog($k, $new[$k] ?? null)];
        }
        return $out;
    }

    // ================================================================
    // GÜNLÜĞE YAZ
    // ================================================================

    /**
     * Düzenleme: değişen alanları yazar; değişiklik yoksa yazmaz.
     * $source: form | excel | foto (yalnız bilgi).
     */
    public static function logUpdate(int $studentId, array $before, array $after, string $source = 'form', string $action = 'STUDENT_UPDATE'): void
    {
        if ($studentId <= 0 || !$before || !$after) {
            return;
        }
        $changes = self::diff($before, $after);
        if (!$changes) {
            return;
        }
        $old = [];
        $new = ['source' => $source];
        foreach ($changes as $k => [$a, $b]) {
            $old[$k] = $a;
            $new[$k] = $b;
        }
        AuditService::log($action, 'students', 'user', $studentId, $old, $new);
    }

    /** Yeni öğrenci: dolu alanları yeni değer olarak yazar. */
    public static function logCreate(int $studentId, array $after, string $source = 'form'): void
    {
        if ($studentId <= 0 || !$after) {
            return;
        }
        $new = ['source' => $source];
        foreach (array_keys(self::FIELDS) as $k) {
            $v = self::forLog($k, $after[$k] ?? null);
            if ($v !== null && $v !== '') {
                $new[$k] = $v;
            }
        }
        AuditService::log('STUDENT_CREATE', 'students', 'user', $studentId, null, $new);
    }

    // ================================================================
    // GEÇMİŞİ OKU
    // ================================================================

    /** Oturumdaki kullanıcı bu öğrencinin geçmişini görebilir mi? */
    public static function canView(): bool
    {
        if (Auth::role() === 'admin') {
            return true;
        }
        if (!Auth::roleGate(self::VIEW_ROLES)) {
            return false;
        }
        if (Auth::can(self::PERM)) {
            return true;
        }
        // Migrasyon kartı çalışmadan (yetki kataloğa girmeden) önce: yönetici ve kurucu görür
        return !self::permissionExists() && Auth::hasRole(['yonetici', 'kurucu']);
    }

    /** students/history yetkisi kataloğa eklenmiş mi (kart çalıştı mı)? */
    public static function permissionExists(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $db = Database::getInstance()->getConnection();
            $st = $db->prepare("SELECT 1 FROM permissions WHERE module = 'students' AND action = 'history' LIMIT 1");
            $st->execute();
            $cache = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            $cache = false;
        }
        return $cache;
    }

    /**
     * Öğrencinin geçmiş kayıtları, en yeniden eskiye; her satır describe() ile okunur hâle getirilir.
     * @return array<int,array{id:int,at:string,user:string,role:string,action:string,label:string,tone:string,lines:array<int,string>}>
     */
    public static function entries(\PDO $db, int $studentId, int $limit = 300): array
    {
        if ($studentId <= 0) {
            return [];
        }
        $limit = max(1, min(1000, $limit));

        // Hedefler: öğrencinin kendisi + finans kayıtları (sözleşme, ödeme, iade, belge)
        $targets = ['contract' => [], 'payment' => [], 'refund' => [], 'contract_document' => []];
        try {
            $targets['contract'] = self::ids($db, 'SELECT id FROM contracts WHERE student_id = ?', [$studentId]);
            $cids = $targets['contract'];
            if (SchemaCache::tableExists($db, 'payments')) {
                $parts = [];
                $args  = [];
                if (SchemaCache::columnExists($db, 'payments', 'student_id')) {
                    $parts[] = 'student_id = ?';
                    $args[]  = $studentId;
                }
                if ($cids && SchemaCache::columnExists($db, 'payments', 'contract_id')) {
                    $parts[] = 'contract_id IN (' . implode(',', array_fill(0, count($cids), '?')) . ')';
                    array_push($args, ...$cids);
                }
                if ($cids && SchemaCache::columnExists($db, 'installments', 'contract_id') && SchemaCache::columnExists($db, 'payments', 'installment_id')) {
                    $parts[] = 'installment_id IN (SELECT id FROM installments WHERE contract_id IN (' . implode(',', array_fill(0, count($cids), '?')) . '))';
                    array_push($args, ...$cids);
                }
                if ($parts) {
                    $targets['payment'] = self::ids($db, 'SELECT id FROM payments WHERE ' . implode(' OR ', $parts), $args);
                }
            }
            if ($cids && SchemaCache::tableExists($db, 'refunds')) {
                $targets['refund'] = self::ids($db, 'SELECT id FROM refunds WHERE contract_id IN (' . implode(',', array_fill(0, count($cids), '?')) . ')', $cids);
            }
            if (SchemaCache::tableExists($db, 'contract_documents') && SchemaCache::columnExists($db, 'contract_documents', 'student_id')) {
                $targets['contract_document'] = self::ids($db, 'SELECT id FROM contract_documents WHERE student_id = ?', [$studentId]);
            }
        } catch (\Throwable $e) {
            error_log('StudentHistory::entries targets: ' . $e->getMessage());
        }

        $where = ["(a.target_type = 'user' AND a.target_id = ? AND a.module IN ('students','users'))"];
        $args  = [$studentId];
        foreach ($targets as $type => $ids) {
            if (!$ids) {
                continue;
            }
            $ids = array_slice(array_values(array_unique($ids)), 0, 2000);
            $where[] = "(a.target_type = ? AND a.module = 'finance' AND a.target_id IN (" . implode(',', array_fill(0, count($ids), '?')) . '))';
            $args[]  = $type;
            array_push($args, ...$ids);
        }

        try {
            $sql = "
                SELECT a.id, a.user_id, a.role_name, a.action, a.module, a.target_type, a.target_id,
                       a.old_values, a.new_values, a.created_at,
                       u.first_name, u.last_name
                FROM audit_logs a
                LEFT JOIN users u ON u.id = a.user_id
                WHERE " . implode(' OR ', $where) . "
                ORDER BY a.id DESC
                LIMIT {$limit}
            ";
            $st = $db->prepare($sql);
            $st->execute($args);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            // Eski şema (target_id / old_values yok): geçmiş gösterilemez
            error_log('StudentHistory::entries: ' . $e->getMessage());
            return [];
        }

        $canSeeAdminNotes = !class_exists('StudentNotes', false) || StudentNotes::isManagerFamily();
        $out = [];
        foreach ($rows as $r) {
            if (in_array($r['action'], self::HIDE_ACTIONS, true)) {
                continue;
            }
            if (!$canSeeAdminNotes && str_starts_with((string) ($r['action'] ?? ''), 'STUDENT_ADMIN_NOTE_')) {
                continue;
            }
            $out[] = self::describe($r);
        }
        return $out;
    }

    /** Bir denetim satırını ekranda okunur hâle getirir. */
    public static function describe(array $r): array
    {
        $action = (string) ($r['action'] ?? '');
        $old    = self::decode($r['old_values'] ?? null);
        $new    = self::decode($r['new_values'] ?? null);
        $lines  = [];

        if ($action === 'STUDENT_ADMIN_NOTE_CREATE') {
            if (isset($new['note']) && (string) $new['note'] !== '') {
                $lines[] = 'Not: ' . (string) $new['note'];
            }
        } elseif ($action === 'STUDENT_ADMIN_NOTE_UPDATE') {
            $lines[] = 'Not: ' . self::display('notes', $old['note'] ?? null) . ' → ' . self::display('notes', $new['note'] ?? null);
        } elseif ($action === 'STUDENT_ADMIN_NOTE_DELETE') {
            if (isset($old['note']) && (string) $old['note'] !== '') {
                $lines[] = 'Silinen not: ' . (string) $old['note'];
            }
        } elseif ($action === 'STUDENT_RENEW') {
            if (!empty($new['term_name'])) $lines[] = 'Dönem: ' . $new['term_name'];
            if (!empty($new['class_name'])) $lines[] = 'Kurum Şubesi: ' . $new['class_name'];
            if (isset($new['old_grade']) && $new['old_grade'] !== null && $new['old_grade'] !== '') {
                $lines[] = 'Önceki okul sınıfı: ' . $new['old_grade'];
            }
            if (!empty($new['bump_grade'])) $lines[] = 'Okul sınıfı bir üst seviyeye geçirildi';
        } elseif (str_starts_with($action, 'STUDENT_') || str_starts_with($action, 'USER_')) {
            if ($action === 'STUDENT_CREATE') {
                foreach (self::FIELDS as $k => $label) {
                    if (isset($new[$k]) && $new[$k] !== '' && $new[$k] !== null) {
                        $lines[] = $label . ': ' . self::display($k, $new[$k]);
                    }
                }
            } else {
                $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
                foreach (self::FIELDS as $k => $label) {
                    if (!in_array($k, $keys, true)) {
                        continue;
                    }
                    $lines[] = $label . ': ' . self::display($k, $old[$k] ?? null) . ' → ' . self::display($k, $new[$k] ?? null);
                }
                // Yönetici kullanıcı formundan gelen başka alanlar (rol vb.) — şifre alanları zaten maskelidir
                foreach ($keys as $k) {
                    if (isset(self::FIELDS[$k]) || in_array($k, ['source', 'student_id', 'id', 'class_id', 'term_id', 'username'], true)) {
                        continue;
                    }
                    if (self::secretKey((string) $k)) {
                        continue;
                    }
                    $a = $old[$k] ?? null;
                    $b = $new[$k] ?? null;
                    if (is_array($a) || is_array($b)) {
                        continue;
                    }
                    $lines[] = self::keyLabel((string) $k) . ': ' . self::display((string) $k, $a) . ' → ' . self::display((string) $k, $b);
                }
            }
            if (($new['source'] ?? '') === 'excel') {
                $lines[] = 'Kaynak: Excel ile içe aktarma';
            }
        } else {
            $lines = self::financeLines($action, $old, $new);
        }

        $name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
        if ($name === '' && !empty($r['user_id'])) {
            $name = 'Kullanıcı #' . (int) $r['user_id'];
        }
        if ($name === '') {
            $name = 'Sistem';
        }

        return [
            'id'     => (int) ($r['id'] ?? 0),
            'at'     => function_exists('dt_tr') ? dt_tr((string) ($r['created_at'] ?? '')) : (string) ($r['created_at'] ?? ''),
            'user'   => $name,
            'role'   => self::roleLabel((string) ($r['role_name'] ?? '')),
            'action' => $action,
            'label'  => self::ACTIONS[$action] ?? self::humanize($action),
            'tone'   => self::TONES[$action] ?? 'info',
            'lines'  => $lines,
        ];
    }

    // ================================================================
    // YARDIMCILAR
    // ================================================================

    private static function financeLines(string $action, array $old, array $new): array
    {
        $lines = [];
        $m = static fn($v): string => self::money($v);
        switch ($action) {
            case 'FINANCE_PAYMENT':
                $lines[] = 'Tutar: ' . $m($new['amount'] ?? 0);
                if (!empty($new['method']))  $lines[] = 'Yöntem: ' . $new['method'];
                if (!empty($new['account'])) $lines[] = 'Kasa/Banka: ' . $new['account'];
                if (!empty($new['date']))    $lines[] = 'Ödeme tarihi: ' . self::dateTr((string) $new['date']);
                if (!empty($new['receipt'])) $lines[] = 'Makbuz: ' . $new['receipt'];
                break;
            case 'FINANCE_PAYMENT_VOID':
            case 'FINANCE_REFUND_VOID':
                if (isset($old['amount']))   $lines[] = 'Tutar: ' . $m($old['amount']);
                if (!empty($new['receipt'])) $lines[] = 'Makbuz: ' . $new['receipt'];
                if (!empty($new['reason']))  $lines[] = 'Gerekçe: ' . $new['reason'];
                break;
            case 'FINANCE_REFUND':
                $lines[] = 'Tutar: ' . $m($new['amount'] ?? 0);
                if (!empty($new['date']))    $lines[] = 'Tarih: ' . self::dateTr((string) $new['date']);
                if (!empty($new['reason']))  $lines[] = 'Gerekçe: ' . $new['reason'];
                if (!empty($new['receipt'])) $lines[] = 'Makbuz: ' . $new['receipt'];
                break;
            case 'FINANCE_PRICE_SET':
                $lines[] = 'Ücret: ' . $m($new['agreed_amount'] ?? 0);
                break;
            case 'FINANCE_PRICE_CHANGE':
                $lines[] = 'Ücret: ' . $m($old['agreed_amount'] ?? 0) . ' → ' . $m($new['agreed_amount'] ?? 0);
                if (!empty($new['reason'])) $lines[] = 'Gerekçe: ' . $new['reason'];
                break;
            case 'FINANCE_PLAN_FINALIZE':
            case 'FINANCE_PLAN_EDIT':
                $rows = is_array($new['rows'] ?? null) ? $new['rows'] : [];
                $sum  = 0.0;
                foreach ($rows as $row) {
                    $sum += (float) ($row['amount'] ?? 0);
                }
                $lines[] = count($rows) . ' satır, toplam ' . $m($sum);
                $oldRows = is_array($old['rows'] ?? null) ? $old['rows'] : [];
                if ($oldRows) {
                    $os = 0.0;
                    foreach ($oldRows as $row) {
                        $os += (float) ($row['amount'] ?? 0);
                    }
                    $lines[] = 'Önceki plan: ' . count($oldRows) . ' satır, toplam ' . $m($os);
                }
                break;
            case 'FINANCE_CLOSE':
                if (!empty($new['reason'])) $lines[] = 'Gerekçe: ' . $new['reason'];
                if (!empty($new['refund']['amount'])) $lines[] = 'İade: ' . $m($new['refund']['amount']) . (!empty($new['refund']['receipt']) ? ' (' . $new['refund']['receipt'] . ')' : '');
                if (isset($new['cancelled'])) $lines[] = 'İptal edilen taksit: ' . (int) (is_array($new['cancelled']) ? count($new['cancelled']) : $new['cancelled']);
                break;
            case 'FINANCE_EARSIV_TOGGLE':
                $lines[] = 'e-Arşiv: ' . (!empty($old['earsiv_enabled']) ? 'Açık' : 'Kapalı') . ' → ' . (!empty($new['earsiv_enabled']) ? 'Açık' : 'Kapalı');
                break;
            case 'FINANCE_DOC_UPLOAD':
                if (!empty($new['name'])) $lines[] = 'Dosya: ' . $new['name'];
                break;
            case 'FINANCE_SHARE':
                if (!empty($new['channel'])) $lines[] = 'Kanal: ' . $new['channel'];
                break;
        }
        return $lines;
    }

    private static function ids(\PDO $db, string $sql, array $args): array
    {
        $st = $db->prepare($sql);
        $st->execute($args);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    private static function decode(mixed $json): array
    {
        if (!is_string($json) || $json === '') {
            return [];
        }
        $d = json_decode($json, true);
        return is_array($d) ? $d : [];
    }

    private static function norm(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = trim((string) $v);
        return $v === '' || str_starts_with($v, '0000-00-00') ? null : $v;
    }

    private static function isPhoneField(string $k): bool
    {
        return in_array($k, ['phone', 'anne_tlf', 'baba_tlf'], true);
    }

    private static function phoneKey(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $d = preg_replace('/\D+/', '', $v);
        return $d === '' ? $v : substr($d, -10);
    }

    /** Günlüğe yazılacak değer: TC maskelenir, fotoğraf yalnız var/yok. */
    private static function forLog(string $k, mixed $v): ?string
    {
        $v = self::norm($v);
        if ($v === null) {
            return null;
        }
        if ($k === 'tc_no') {
            return self::maskTc($v);
        }
        if ($k === 'photo') {
            return 'var';
        }
        return mb_substr($v, 0, 500);
    }

    public static function maskTc(string $tc): string
    {
        $d = preg_replace('/\D+/', '', $tc);
        if (strlen($d) < 6) {
            return str_repeat('*', strlen($d));
        }
        return substr($d, 0, 3) . str_repeat('*', strlen($d) - 5) . substr($d, -2);
    }

    /** Ekranda gösterilecek değer. */
    public static function display(string $k, mixed $v): string
    {
        if ($v === null || $v === '' || (is_string($v) && trim($v) === '')) {
            return '(boş)';
        }
        if (is_bool($v)) {
            return $v ? 'Evet' : 'Hayır';
        }
        if (is_array($v)) {
            return '(liste)';
        }
        $v = (string) $v;
        switch ($k) {
            case 'status':
                return ['active' => 'Aktif', 'passive' => 'Pasif', 'inactive' => 'Pasif', 'suspended' => 'Askıda'][$v] ?? $v;
            case 'gender':
                return ['male' => 'Erkek', 'female' => 'Kız', 'erkek' => 'Erkek', 'kiz' => 'Kız', 'kadin' => 'Kadın', 'E' => 'Erkek', 'K' => 'Kız'][$v] ?? $v;
            case 'birth_date':
                return self::dateTr($v);
            case 'photo':
                return 'var';
            case 'phone':
            case 'anne_tlf':
            case 'baba_tlf':
                return class_exists('Phone') ? (Phone::display($v) ?: $v) : $v;
        }
        return $v;
    }

    private static function dateTr(string $v): string
    {
        $ts = strtotime($v);
        return $ts === false ? $v : date('d.m.Y', $ts);
    }

    private static function money(mixed $v): string
    {
        $f = (float) $v;
        if (class_exists('FinanceV2')) {
            return FinanceV2::money($f);
        }
        return number_format($f, 2, ',', '.') . ' ₺';
    }

    private static function relationLabel(string $r): string
    {
        return [
            'anne' => 'Anne', 'baba' => 'Baba', 'vasi' => 'Vasi', 'diger' => 'Diğer',
            'mother' => 'Anne', 'father' => 'Baba', 'guardian' => 'Vasi', 'other' => 'Diğer',
        ][strtolower($r)] ?? ($r !== '' ? $r : '');
    }

    private static function roleLabel(string $r): string
    {
        return [
            'admin' => 'Süper Admin', 'yonetici' => 'Yönetici', 'muhasebe' => 'Önbüro', 'kurucu' => 'Kurucu',
            'ogretmen' => 'Öğretmen', 'rehberlik' => 'Rehberlik', 'ogrenci' => 'Öğrenci', 'veli' => 'Veli',
        ][$r] ?? $r;
    }

    private static function secretKey(string $k): bool
    {
        $k = strtolower($k);
        return str_contains($k, 'pass') || str_contains($k, 'secret') || str_contains($k, 'token')
            || str_contains($k, 'pin') || str_contains($k, 'hash');
    }

    private static function keyLabel(string $k): string
    {
        return [
            'role' => 'Rol', 'role_id' => 'Rol', 'role_name' => 'Rol', 'class_name' => 'Kurum Şubesi',
            'term' => 'Dönem', 'term_name' => 'Dönem', 'expires_at' => 'Geçerlilik',
        ][$k] ?? ucfirst(str_replace('_', ' ', $k));
    }

    private static function humanize(string $action): string
    {
        return ucfirst(mb_strtolower(str_replace('_', ' ', $action)));
    }
}
