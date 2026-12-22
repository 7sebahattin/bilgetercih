<?php
/**
 * EtutTalep — Birebir / Etüt 20 Dakikalık Talep & Randevu Çekirdeği
 *
 * Kurallar (kullanıcı onaylı):
 *  - Öğrenci tüm aktif öğretmenlerden seçer, tarih seçer; yalnız açık 20 dk'lık kutuları görür.
 *  - «Açık saat»: hem öğretmenin hem öğrencinin yayınlanmış ders programında (class_schedules)
 *    dersi yok, başka etütü (pending/approved) yok, saat kurumun Günler ve Saatler tablosu
 *    (dp_tables + dp_periods) içinde ve öğretmenin kapalı saatlerine (dp_closed) denk gelmiyor.
 *  - Boş ders saatleri 20 dk'lık parçalara bölünür (ör. 40 dk → 2 kutu, 45 dk → 2 kutu).
 *  - Aynı anda iki talebin aynı saati alması MySQL GET_LOCK + transaction + FOR UPDATE ile engellenir.
 *  - Öğrenci talebi «pending» açılır (günde en çok 2, bekleyen en çok 3); öğretmene bildirim gider.
 *  - Öğretmen/yönetici oluşturursa doğrudan «approved» açılır (öğrenci onayı aranmaz).
 *  - Öğretmen reddedebilir (gerekçe isteğe bağlı); saati gelip yanıtlanmayan talep «expired» düşer.
 *  - Etüt öncesi (varsayılan 15 dk, ayarlardan değişir) iki tarafa da panel bildirimi + WebPush gider.
 *  - İki taraf da etütten 1 saat öncesine kadar (ayarlanabilir) iptal edebilir; karşı tarafa bildirim gider.
 *  - Gelmeyen öğrenci için öğretmen tek tıkla veliye SMS (SmsService) + panel bildirimi atar.
 *
 * Migrasyon kartı: «etut_talep» (SuperAdminController). Kart çalışana kadar ready() false döner
 * ve EtutController eski slot ekranına düşer; eski etut_slots/etut_bookings kayıtları asla silinmez.
 */

if (!class_exists('SchemaCache', false) && file_exists(__DIR__ . '/SchemaCache.php')) {
    require_once __DIR__ . '/SchemaCache.php';
}
if (!class_exists('TrUpper', false) && file_exists(__DIR__ . '/TrUpper.php')) {
    require_once __DIR__ . '/TrUpper.php';
}
if (!class_exists('DersProgrami', false) && file_exists(__DIR__ . '/DersProgrami.php')) {
    require_once __DIR__ . '/DersProgrami.php';
}
if (!class_exists('DersProgramiYayin', false) && file_exists(__DIR__ . '/DersProgramiYayin.php')) {
    require_once __DIR__ . '/DersProgramiYayin.php';
}
if (!class_exists('Roles', false) && file_exists(__DIR__ . '/Roles.php')) {
    require_once __DIR__ . '/Roles.php';
}
if (!class_exists('Phone', false) && file_exists(__DIR__ . '/Phone.php')) {
    require_once __DIR__ . '/Phone.php';
}

final class EtutTalep
{
    public const DURATION_MINUTES = 20;

    public const TABLES = ['etut_requests', 'etut_settings'];

    public const DEFAULT_SETTINGS = [
        'remind_enabled'        => '1',
        'remind_minutes'        => '15',
        'daily_limit'           => '2',
        'pending_limit'         => '3',
        'cancel_before_minutes' => '60',
    ];

    public const STATUS_META = [
        'pending'   => ['label' => 'Onay Bekliyor', 'badge' => 'amber'],
        'approved'  => ['label' => 'Onaylandı',     'badge' => 'blue'],
        'rejected'  => ['label' => 'Reddedildi',    'badge' => 'red'],
        'expired'   => ['label' => 'Süresi Doldu',  'badge' => 'gray'],
        'completed' => ['label' => 'Tamamlandı',    'badge' => 'green'],
        'absent'    => ['label' => 'Gelmedi',       'badge' => 'red'],
        'cancelled' => ['label' => 'İptal Edildi',  'badge' => 'gray'],
    ];

    // ================================================================
    // ŞEMA & MİGRASYON
    // ================================================================

    /** @return array<string,string> */
    public static function schemaSql(): array
    {
        $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        return [
            'etut_requests' => "CREATE TABLE IF NOT EXISTS etut_requests (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                term_id INT UNSIGNED NULL DEFAULT NULL,
                teacher_id INT UNSIGNED NOT NULL,
                student_id INT UNSIGNED NOT NULL,
                course_id INT UNSIGNED NULL DEFAULT NULL,
                etut_date DATE NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                requested_by VARCHAR(16) NOT NULL DEFAULT 'student',
                created_by INT UNSIGNED NOT NULL,
                topic VARCHAR(255) NULL DEFAULT NULL,
                teacher_note TEXT NULL DEFAULT NULL,
                reject_reason VARCHAR(255) NULL DEFAULT NULL,
                cancel_reason VARCHAR(255) NULL DEFAULT NULL,
                cancelled_by INT UNSIGNED NULL DEFAULT NULL,
                cancelled_at DATETIME NULL DEFAULT NULL,
                decided_by INT UNSIGNED NULL DEFAULT NULL,
                decided_at DATETIME NULL DEFAULT NULL,
                reminder_sent_at DATETIME NULL DEFAULT NULL,
                absent_sms_sent_at DATETIME NULL DEFAULT NULL,
                absent_sms_status VARCHAR(255) NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_er_teacher_date (teacher_id, etut_date, status),
                KEY idx_er_student_date (student_id, etut_date, status),
                KEY idx_er_date_status (etut_date, status, start_time),
                KEY idx_er_reminder (status, etut_date, reminder_sent_at)
            )" . $tail,
            'etut_settings' => "CREATE TABLE IF NOT EXISTS etut_settings (
                k VARCHAR(40) NOT NULL PRIMARY KEY,
                v VARCHAR(255) NULL DEFAULT NULL,
                updated_by INT UNSIGNED NULL DEFAULT NULL,
                updated_at DATETIME NULL DEFAULT NULL
            )" . $tail,
        ];
    }

    /** @return array{tables: array<string,bool>, perm: bool} */
    public static function inspect(\PDO $db): array
    {
        $tables = [];
        foreach (self::TABLES as $t) {
            $tables[$t] = SchemaCache::tableExists($db, $t);
        }
        $perm = false;
        try {
            $st = $db->prepare("SELECT COUNT(*) FROM permissions WHERE module = 'etut' AND action = 'settings'");
            $st->execute();
            $perm = (int) $st->fetchColumn() > 0;
        } catch (\Throwable $e) {
            $perm = false;
        }
        return ['tables' => $tables, 'perm' => $perm];
    }

    /** @return list<string> */
    public static function missing(\PDO $db): array
    {
        $in = self::inspect($db);
        $m = [];
        foreach ($in['tables'] as $t => $ok) {
            if (!$ok) {
                $m[] = $t . ' tablosu';
            }
        }
        if (!$in['perm']) {
            $m[] = 'etut_settings yetkisi';
        }
        return $m;
    }

    public static function ready(\PDO $db): bool
    {
        $sqlite = self::isSqlite($db);
        foreach (self::TABLES as $t) {
            $ok = $sqlite ? self::tableFresh($db, $t) : SchemaCache::tableExists($db, $t);
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    /** Migrasyon kartı «etut_talep»: tekrar çalıştırılabilir, mevcut veriye dokunmaz. */
    public static function apply(\PDO $db): string
    {
        $done = [];
        foreach (self::schemaSql() as $name => $sql) {
            if (!self::tableFresh($db, $name)) {
                $db->exec($sql);
                $done[] = $name . ' tablosu oluşturuldu';
            }
        }

        // Varsayılan ayarları yalnız eksikse yaz
        $insSet = $db->prepare("INSERT IGNORE INTO etut_settings (k, v, updated_at) VALUES (?, ?, NOW())");
        foreach (self::DEFAULT_SETTINGS as $k => $v) {
            $insSet->execute([$k, $v]);
        }

        // etut_settings yetkisini ekle ve henüz kimseye atanmamışsa yöneticiye ver
        try {
            $st = $db->prepare("SELECT id FROM permissions WHERE module = 'etut' AND action = 'settings' LIMIT 1");
            $st->execute();
            $pid = (int) ($st->fetchColumn() ?: 0);
            if ($pid <= 0) {
                $db->prepare("INSERT INTO permissions (module, action, label) VALUES ('etut', 'settings', 'Birebir / Etüt — Ayarlar')")
                   ->execute();
                $pid = (int) $db->lastInsertId();
                $done[] = 'etut_settings yetkisi eklendi';
            }
            if ($pid > 0) {
                $chk = $db->prepare("SELECT COUNT(*) FROM role_permissions WHERE permission_id = ?");
                $chk->execute([$pid]);
                if ((int) $chk->fetchColumn() === 0 && class_exists('Roles')) {
                    $yoneticiId = Roles::id('yonetici', $db);
                    if ($yoneticiId > 0) {
                        $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)")
                           ->execute([$yoneticiId, $pid]);
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[EtutTalep::apply perm] ' . $e->getMessage());
        }

        SchemaCache::forget();
        return $done ? implode(', ', $done) . '.' : 'Etüt talep tabloları ve yetkisi zaten hazır.';
    }

    private static function tableFresh(\PDO $db, string $table): bool
    {
        if (self::isSqlite($db)) {
            $st = $db->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
            $st->execute([$table]);
            return (int) $st->fetchColumn() > 0;
        }
        $st = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $st->execute([$table]);
        return (int) $st->fetchColumn() > 0;
    }

    private static function isSqlite(\PDO $db): bool
    {
        return strtolower((string) $db->getAttribute(\PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    }

    // ================================================================
    // AYARLAR
    // ================================================================

    /** @return array{remind_enabled:bool, remind_minutes:int, daily_limit:int, pending_limit:int, cancel_before_minutes:int, cron_last_seen:?string} */
    public static function settings(\PDO $db): array
    {
        $raw = self::DEFAULT_SETTINGS;
        $raw['cron_last_seen'] = null;
        try {
            if (self::ready($db)) {
                $rows = $db->query("SELECT k, v FROM etut_settings")->fetchAll(\PDO::FETCH_KEY_PAIR);
                if (is_array($rows)) {
                    foreach ($rows as $k => $v) {
                        $raw[(string) $k] = $v !== null ? (string) $v : null;
                    }
                }
            }
        } catch (\Throwable $e) {
            // varsayılanlar döner
        }
        return [
            'remind_enabled'        => in_array(strtolower((string) ($raw['remind_enabled'] ?? '1')), ['1', 'true', 'on'], true),
            'remind_minutes'        => max(5, min(120, (int) ($raw['remind_minutes'] ?? 15))),
            'daily_limit'           => max(1, min(10, (int) ($raw['daily_limit'] ?? 2))),
            'pending_limit'         => max(1, min(10, (int) ($raw['pending_limit'] ?? 3))),
            'cancel_before_minutes' => max(0, min(1440, (int) ($raw['cancel_before_minutes'] ?? 60))),
            'cron_last_seen'        => !empty($raw['cron_last_seen']) ? (string) $raw['cron_last_seen'] : null,
        ];
    }

    /** @return array{remind_enabled:bool, remind_minutes:int, daily_limit:int, pending_limit:int, cancel_before_minutes:int, cron_last_seen:?string} */
    public static function saveSettings(\PDO $db, array $input, int $userId): array
    {
        $clean = [
            'remind_enabled'        => !empty($input['remind_enabled']) ? '1' : '0',
            'remind_minutes'        => (string) max(5, min(120, (int) ($input['remind_minutes'] ?? 15))),
            'daily_limit'           => (string) max(1, min(10, (int) ($input['daily_limit'] ?? 2))),
            'pending_limit'         => (string) max(1, min(10, (int) ($input['pending_limit'] ?? 3))),
            'cancel_before_minutes' => (string) max(0, min(1440, (int) ($input['cancel_before_minutes'] ?? 60))),
        ];
        $now = date('Y-m-d H:i:s');
        if (self::isSqlite($db)) {
            $st = $db->prepare("INSERT OR REPLACE INTO etut_settings (k, v, updated_by, updated_at) VALUES (?, ?, ?, ?)");
            foreach ($clean as $k => $v) {
                $st->execute([$k, $v, $userId > 0 ? $userId : null, $now]);
            }
        } else {
            $st = $db->prepare("
                INSERT INTO etut_settings (k, v, updated_by, updated_at)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE v = VALUES(v), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)
            ");
            foreach ($clean as $k => $v) {
                $st->execute([$k, $v, $userId > 0 ? $userId : null, $now]);
            }
        }
        return self::settings($db);
    }

    // ================================================================
    // SAF YARDIMCILAR (veritabanısız, test edilir)
    // ================================================================

    /** «HH:MM» veya «HH:MM:SS» → dakika (geçersizse -1). */
    public static function mins(string $hhmm): int
    {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', trim($hhmm), $m)) {
            return -1;
        }
        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    /** Dakika → «HH:MM». */
    public static function fmtMins(int $m): string
    {
        $m = max(0, min(23 * 60 + 59, $m));
        return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    }

    /** İki zaman aralığı çakışıyor mu? [s1, e1) ∩ [s2, e2) ≠ ∅ */
    public static function overlaps(int $s1, int $e1, int $s2, int $e2): bool
    {
        return $s1 < $e2 && $s2 < $e1;
    }

    public static function isValidDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Kurumun ders saatleri, öğretmenin kapalı saatleri ve meşgul aralıklar (öğretmen dersi +
     * öğrenci dersi + mevcut etütler) verilince açık 20 dakikalık kutuları hesaplar.
     *
     * @param list<array{no:int, start:string, end:string}> $periods
     * @param list<int> $closedPeriodNos
     * @param list<array{start:string, end:string}> $busyIntervals
     * @return list<array{period_no:int, start:string, end:string, start_time:string, end_time:string}>
     */
    public static function computeOpenSlots(
        array $periods,
        array $closedPeriodNos,
        array $busyIntervals,
        string $date,
        ?string $today = null,
        ?string $nowHm = null
    ): array {
        $today = $today ?? date('Y-m-d');
        $nowHm = $nowHm ?? date('H:i');

        if (!self::isValidDate($date) || $date < $today) {
            return [];
        }

        $nowM = self::mins($nowHm);
        $closedMap = array_flip(array_map('intval', $closedPeriodNos));

        $busy = [];
        foreach ($busyIntervals as $b) {
            $bs = self::mins((string) ($b['start'] ?? ''));
            $be = self::mins((string) ($b['end'] ?? ''));
            if ($bs >= 0 && $be > $bs) {
                $busy[] = [$bs, $be];
            }
        }

        $seenStarts = [];
        $slots = [];
        foreach ($periods as $p) {
            $pNo = (int) ($p['no'] ?? 0);
            if ($pNo <= 0 || isset($closedMap[$pNo])) {
                continue;
            }
            $ps = self::mins((string) ($p['start'] ?? ''));
            $pe = self::mins((string) ($p['end'] ?? ''));
            if ($ps < 0 || $pe <= $ps) {
                continue;
            }

            for ($t = $ps; $t + self::DURATION_MINUTES <= $pe; $t += self::DURATION_MINUTES) {
                $e = $t + self::DURATION_MINUTES;
                if ($date === $today && $nowM >= 0 && $t <= $nowM) {
                    continue;
                }
                if (isset($seenStarts[$t])) {
                    continue;
                }
                $hit = false;
                foreach ($busy as [$bs, $be]) {
                    if (self::overlaps($t, $e, $bs, $be)) {
                        $hit = true;
                        break;
                    }
                }
                if ($hit) {
                    continue;
                }
                $seenStarts[$t] = true;
                $sStr = self::fmtMins($t);
                $eStr = self::fmtMins($e);
                $slots[] = [
                    'period_no'  => $pNo,
                    'start'      => $sStr,
                    'end'        => $eStr,
                    'start_time' => $sStr . ':00',
                    'end_time'   => $eStr . ':00',
                ];
            }
        }

        usort($slots, static fn(array $a, array $b): int => strcmp($a['start'], $b['start']));
        return $slots;
    }

    /**
     * İptal süresi kontrolü (kullanıcı kararı: 1 saat öncesine kadar, yönetici/admin her zaman).
     * @return array{ok:bool, error:string}
     */
    public static function canCancel(
        string $date,
        string $startTime,
        int $cancelBeforeMinutes,
        bool $isAdminOrManager,
        ?int $nowTs = null
    ): array {
        if ($isAdminOrManager) {
            return ['ok' => true, 'error' => ''];
        }
        $nowTs = $nowTs ?? time();
        $hhmm = substr(trim($startTime), 0, 5);
        $startTs = strtotime($date . ' ' . $hhmm . ':00');
        if ($startTs === false) {
            return ['ok' => false, 'error' => 'Etüt zamanı okunamadı.'];
        }
        if ($startTs <= $nowTs) {
            return ['ok' => false, 'error' => 'Başlamış veya geçmiş bir etüt iptal edilemez.'];
        }
        $cutoff = $startTs - (max(0, $cancelBeforeMinutes) * 60);
        if ($nowTs > $cutoff) {
            $min = max(0, $cancelBeforeMinutes);
            $label = $min >= 60 && $min % 60 === 0
                ? ($min / 60) . ' saat'
                : $min . ' dakika';
            return ['ok' => false, 'error' => "Etüt başlangıcına {$label} veya daha az süre kaldığı için iptal edilemez."];
        }
        return ['ok' => true, 'error' => ''];
    }

    /** Veliye gönderilecek «Gelmedi» SMS metni (kullanıcı onaylı şablon). */
    public static function absentSmsText(
        string $studentName,
        string $date,
        string $startTime,
        string $endTime,
        string $teacherName
    ): string {
        $dateLabel = self::isValidDate($date) ? date('d.m.Y', strtotime($date)) : $date;
        $timeLabel = substr($startTime, 0, 5) . '–' . substr($endTime, 0, 5);
        $sName = trim($studentName) !== '' ? trim($studentName) : 'Öğrencimiz';
        $tName = trim($teacherName) !== '' ? trim($teacherName) : 'Öğretmenimiz';
        return "Sayın Velimiz, öğrencimiz {$sName}, {$dateLabel} {$timeLabel} tarihinde {$tName} ile planlanan birebir etüt çalışmasına katılmamıştır. Bilginize sunarız. — Bilge Tercih";
    }

    // ================================================================
    // DERS PROGRAMI & AÇIK SAAT OKUMA
    // ================================================================

    /** Aktif dönemin dp_tables kaydını bulur (yoksa en güncel tablo). */
    public static function resolveDpTable(\PDO $db, ?int $termId = null): ?array
    {
        if (!self::tableFresh($db, 'dp_tables') || !self::tableFresh($db, 'dp_periods')) {
            return null;
        }
        try {
            if ($termId !== null && $termId > 0) {
                $st = $db->prepare("SELECT id, term_id, day_count, period_count FROM dp_tables WHERE term_id = ? LIMIT 1");
                $st->execute([$termId]);
                $row = $st->fetch(\PDO::FETCH_ASSOC);
                if ($row) {
                    return $row;
                }
            }
            $row = $db->query("SELECT id, term_id, day_count, period_count FROM dp_tables ORDER BY id DESC LIMIT 1")->fetch(\PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Belirli öğretmen + öğrenci + tarih için açık 20 dakikalık etüt kutularını döndürür.
     *
     * @return array{ok:bool, reason:string, slots:list<array>, dp_ready:bool}
     */
    public static function getAvailableSlots(
        \PDO $db,
        int $teacherId,
        int $studentId,
        string $date,
        ?int $termId = null,
        ?string $today = null,
        ?string $nowHm = null
    ): array {
        $today = $today ?? date('Y-m-d');
        $nowHm = $nowHm ?? date('H:i');

        if ($teacherId <= 0) {
            return ['ok' => false, 'reason' => 'Lütfen önce bir öğretmen seçin.', 'slots' => [], 'dp_ready' => true];
        }
        if (!self::isValidDate($date)) {
            return ['ok' => false, 'reason' => 'Geçerli bir tarih seçin.', 'slots' => [], 'dp_ready' => true];
        }
        if ($date < $today) {
            return ['ok' => false, 'reason' => 'Geçmiş bir tarih için etüt oluşturulamaz.', 'slots' => [], 'dp_ready' => true];
        }

        $dpTable = self::resolveDpTable($db, $termId);
        if (!$dpTable) {
            return [
                'ok'       => false,
                'reason'   => 'Ders Programı modülünde Günler ve Saatler tablosu henüz tanımlanmamış.',
                'slots'    => [],
                'dp_ready' => false,
            ];
        }

        $tableId     = (int) $dpTable['id'];
        $dayCount    = (int) ($dpTable['day_count'] ?? 6);
        $periodCount = (int) ($dpTable['period_count'] ?? 14);
        $dayNo       = (int) date('N', strtotime($date));

        if ($dayNo > $dayCount) {
            return [
                'ok'       => true,
                'reason'   => 'Kurumun ders programı takvimine göre bu gün açık ders saati yok.',
                'slots'    => [],
                'dp_ready' => true,
            ];
        }

        // 1. Kurumun Günler ve Saatler tablosundaki saatler
        $pStmt = $db->prepare("
            SELECT no, start_time, end_time
            FROM dp_periods
            WHERE table_id = ? AND kind = 'saat' AND no <= ?
            ORDER BY no ASC
        ");
        $pStmt->execute([$tableId, $periodCount]);
        $periods = [];
        foreach ($pStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            if (!empty($r['start_time']) && !empty($r['end_time'])) {
                $periods[] = [
                    'no'    => (int) $r['no'],
                    'start' => substr((string) $r['start_time'], 0, 5),
                    'end'   => substr((string) $r['end_time'], 0, 5),
                ];
            }
        }
        if (!$periods) {
            return [
                'ok'       => false,
                'reason'   => 'Ders Programı saat dilimleri tanımlı değil.',
                'slots'    => [],
                'dp_ready' => false,
            ];
        }

        // 2. Öğretmene özel kapalı saatler (dp_closed)
        $closedPeriods = [];
        if (self::tableFresh($db, 'dp_closed')) {
            $cStmt = $db->prepare("
                SELECT period_no
                FROM dp_closed
                WHERE table_id = ? AND owner_type = 'ogretmen' AND owner_id = ? AND day_no = ?
            ");
            $cStmt->execute([$tableId, $teacherId, $dayNo]);
            $closedPeriods = array_map('intval', $cStmt->fetchAll(\PDO::FETCH_COLUMN));
        }

        $busy = [];

        // 3. Yayınlanmış ders programı: öğretmen ve öğrenci dersleri (class_schedules)
        if (self::tableFresh($db, 'class_schedules')) {
            $hasDpCol = self::hasColumn($db, 'class_schedules', 'dp_table_id');
            $dpScopeSql = '';
            $dpScopeBind = [];
            if ($hasDpCol) {
                $chkPub = $db->prepare("SELECT COUNT(*) FROM class_schedules WHERE dp_table_id = ? AND is_active = 1");
                $chkPub->execute([$tableId]);
                if ((int) $chkPub->fetchColumn() > 0) {
                    $dpScopeSql = ' AND cs.dp_table_id = ?';
                    $dpScopeBind = [$tableId];
                }
            }

            // Öğretmenin o günkü aktif dersleri
            $tSched = $db->prepare("
                SELECT cs.time_start, cs.time_end
                FROM class_schedules cs
                WHERE cs.teacher_id = ? AND cs.day_of_week = ? AND cs.is_active = 1 {$dpScopeSql}
            ");
            $tSched->execute(array_merge([$teacherId, $dayNo], $dpScopeBind));
            foreach ($tSched->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $busy[] = [
                    'start' => substr((string) $row['time_start'], 0, 5),
                    'end'   => substr((string) $row['time_end'], 0, 5),
                ];
            }

            // Öğrencinin aktif şubesinin o günkü dersleri
            if ($studentId > 0 && self::tableFresh($db, 'class_enrollments')) {
                $ceSql = "SELECT DISTINCT class_id FROM class_enrollments WHERE student_id = ? AND left_at IS NULL";
                $ceBinds = [$studentId];
                if ($termId !== null && $termId > 0 && self::hasColumn($db, 'class_enrollments', 'term_id')) {
                    $ceSql .= " AND (term_id = ? OR term_id IS NULL)";
                    $ceBinds[] = $termId;
                }
                $ceStmt = $db->prepare($ceSql);
                $ceStmt->execute($ceBinds);
                $classIds = array_values(array_filter(array_map('intval', $ceStmt->fetchAll(\PDO::FETCH_COLUMN))));
                if ($classIds) {
                    $ph = implode(',', array_fill(0, count($classIds), '?'));
                    $sSched = $db->prepare("
                        SELECT cs.time_start, cs.time_end
                        FROM class_schedules cs
                        WHERE cs.class_id IN ({$ph}) AND cs.day_of_week = ? AND cs.is_active = 1 {$dpScopeSql}
                    ");
                    $sSched->execute(array_merge($classIds, [$dayNo], $dpScopeBind));
                    foreach ($sSched->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                        $busy[] = [
                            'start' => substr((string) $row['time_start'], 0, 5),
                            'end'   => substr((string) $row['time_end'], 0, 5),
                        ];
                    }
                }
            }
        }

        // 4. Mevcut etüt talepleri (pending ve approved; süresi dolmuş pending hariç)
        if (self::tableFresh($db, 'etut_requests')) {
            $nowTimeSql = $nowHm . ':00';
            $erWhere = "(teacher_id = ?" . ($studentId > 0 ? " OR student_id = ?" : "") . ")";
            $erBinds = $studentId > 0 ? [$teacherId, $studentId] : [$teacherId];
            $erStmt = $db->prepare("
                SELECT start_time, end_time, status
                FROM etut_requests
                WHERE etut_date = ?
                  AND status IN ('pending', 'approved')
                  AND {$erWhere}
            ");
            $erStmt->execute(array_merge([$date], $erBinds));
            foreach ($erStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                if ($row['status'] === 'pending' && ($date < $today || ($date === $today && (string) $row['start_time'] <= $nowTimeSql))) {
                    continue;
                }
                $busy[] = [
                    'start' => substr((string) $row['start_time'], 0, 5),
                    'end'   => substr((string) $row['end_time'], 0, 5),
                ];
            }
        }

        // 5. Eski slot sistemindeki aktif randevular (geçiş dönemi çakışma koruması)
        if (self::tableFresh($db, 'etut_bookings') && self::tableFresh($db, 'etut_slots')) {
            $legWhere = "(es.teacher_id = ?" . ($studentId > 0 ? " OR eb.student_id = ?" : "") . ")";
            $legBinds = $studentId > 0 ? [$date, $teacherId, $studentId] : [$date, $teacherId];
            $legStmt = $db->prepare("
                SELECT es.start_time, es.end_time
                FROM etut_bookings eb
                JOIN etut_slots es ON es.id = eb.slot_id
                WHERE es.slot_date = ?
                  AND eb.status IN ('pending', 'approved')
                  AND {$legWhere}
            ");
            $legStmt->execute($legBinds);
            foreach ($legStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $busy[] = [
                    'start' => substr((string) $row['start_time'], 0, 5),
                    'end'   => substr((string) $row['end_time'], 0, 5),
                ];
            }
        }

        $slots = self::computeOpenSlots($periods, $closedPeriods, $busy, $date, $today, $nowHm);
        $reason = $slots ? '' : 'Bu tarih için uygun 20 dakikalık açık etüt saati bulunmuyor.';
        return [
            'ok'       => true,
            'reason'   => $reason,
            'slots'    => $slots,
            'dp_ready' => true,
        ];
    }

    private static function hasColumn(\PDO $db, string $table, string $col): bool
    {
        if (self::isSqlite($db)) {
            $st = $db->query("PRAGMA table_info({$table})");
            foreach ($st ? $st->fetchAll(\PDO::FETCH_ASSOC) : [] as $r) {
                if (($r['name'] ?? '') === $col) {
                    return true;
                }
            }
            return false;
        }
        return SchemaCache::columnExists($db, $table, $col);
    }

    // ================================================================
    // KİLİTLİ TALEP OLUŞTURMA & ONAY
    // ================================================================

    /**
     * Atomik (kilitli) 20 dk'lık etüt talebi / doğrudan randevu oluşturur.
     *
     * @param array{
     *   teacher_id:int, student_id:int, course_id?:?int, etut_date:string,
     *   start_time:string, topic?:string, teacher_note?:string,
     *   requested_by:string, created_by:int, term_id?:?int,
     *   today?:string, now_hm?:string
     * } $data
     * @return array{ok:bool, error?:string, id?:int, status?:string, start_time?:string, end_time?:string}
     */
    public static function createRequest(\PDO $db, array $data): array
    {
        $teacherId   = (int) ($data['teacher_id'] ?? 0);
        $studentId   = (int) ($data['student_id'] ?? 0);
        $courseId    = !empty($data['course_id']) ? (int) $data['course_id'] : null;
        $date        = trim((string) ($data['etut_date'] ?? ''));
        $startRaw    = trim((string) ($data['start_time'] ?? ''));
        $requestedBy = in_array((string) ($data['requested_by'] ?? 'student'), ['student', 'teacher', 'staff'], true)
            ? (string) $data['requested_by']
            : 'student';
        $createdBy   = (int) ($data['created_by'] ?? 0);
        $termId      = isset($data['term_id']) && (int) $data['term_id'] > 0 ? (int) $data['term_id'] : null;
        $today       = $data['today'] ?? date('Y-m-d');
        $nowHm       = $data['now_hm'] ?? date('H:i');

        if ($teacherId <= 0 || $studentId <= 0) {
            return ['ok' => false, 'error' => 'Öğretmen ve öğrenci seçimi zorunludur.'];
        }
        if ($teacherId === $studentId) {
            return ['ok' => false, 'error' => 'Öğretmen ve öğrenci aynı kişi olamaz.'];
        }
        if (!self::isValidDate($date) || $date < $today) {
            return ['ok' => false, 'error' => 'Geçerli ve ileri bir tarih seçin.'];
        }
        $startMins = self::mins($startRaw);
        if ($startMins < 0) {
            return ['ok' => false, 'error' => 'Geçersiz başlangıç saati.'];
        }
        $startHm   = self::fmtMins($startMins);
        $endHm     = self::fmtMins($startMins + self::DURATION_MINUTES);
        $startTime = $startHm . ':00';
        $endTime   = $endHm . ':00';

        $topicRaw = mb_substr(trim((string) ($data['topic'] ?? '')), 0, 255);
        $topic    = $topicRaw !== '' ? (class_exists('TrUpper') ? TrUpper::text($topicRaw, false) : $topicRaw) : null;
        $noteRaw  = mb_substr(trim((string) ($data['teacher_note'] ?? '')), 0, 2000);
        $tNote    = $noteRaw !== '' ? (class_exists('TrUpper') ? TrUpper::text($noteRaw, true) : $noteRaw) : null;

        $isMysql = !self::isSqlite($db);
        $lockKey = 'etut_talep_' . $teacherId . '_' . $date;
        $locked  = false;
        $ownTx   = false;

        try {
            if ($isMysql) {
                $lk = $db->prepare("SELECT GET_LOCK(?, 5)");
                $lk->execute([$lockKey]);
                $locked = ((int) $lk->fetchColumn()) === 1;
                if (!$locked) {
                    return ['ok' => false, 'error' => 'Aynı saat için başka bir işlem yapılıyor, lütfen tekrar deneyin.'];
                }
            }

            if (!$db->inTransaction()) {
                $db->beginTransaction();
                $ownTx = true;
            }

            // Kilitleme: bu öğretmen veya öğrencinin o günkü aktif taleplerini satır kilidine al
            if ($isMysql) {
                $db->prepare("
                    SELECT id FROM etut_requests
                    WHERE etut_date = ? AND status IN ('pending', 'approved')
                      AND (teacher_id = ? OR student_id = ?)
                    FOR UPDATE
                ")->execute([$date, $teacherId, $studentId]);
            }

            // Öğrenci sınırları (kullanıcı kararı: günde en fazla 2, bekleyen en fazla 3)
            if ($requestedBy === 'student') {
                $cfg = self::settings($db);
                $nowTimeSql = $nowHm . ':00';

                $dayCntStmt = $db->prepare("
                    SELECT COUNT(*) FROM etut_requests
                    WHERE student_id = ? AND etut_date = ?
                      AND (status = 'approved' OR (status = 'pending' AND (etut_date > ? OR (etut_date = ? AND start_time > ?))))
                ");
                $dayCntStmt->execute([$studentId, $date, $today, $today, $nowTimeSql]);
                if ((int) $dayCntStmt->fetchColumn() >= $cfg['daily_limit']) {
                    if ($ownTx) {
                        $db->rollBack();
                    }
                    return ['ok' => false, 'error' => "Bir günde en fazla {$cfg['daily_limit']} etüt talebi / randevusu oluşturabilirsiniz."];
                }

                $pendCntStmt = $db->prepare("
                    SELECT COUNT(*) FROM etut_requests
                    WHERE student_id = ? AND status = 'pending'
                      AND (etut_date > ? OR (etut_date = ? AND start_time > ?))
                ");
                $pendCntStmt->execute([$studentId, $today, $today, $nowTimeSql]);
                if ((int) $pendCntStmt->fetchColumn() >= $cfg['pending_limit']) {
                    if ($ownTx) {
                        $db->rollBack();
                    }
                    return ['ok' => false, 'error' => "Aynı anda en fazla {$cfg['pending_limit']} onay bekleyen talebiniz olabilir."];
                }
            }

            // Açık saat kuralını sunucuda yeniden doğrula (ders programı + kapalı saat + çakışan etüt)
            $avail = self::getAvailableSlots($db, $teacherId, $studentId, $date, $termId, $today, $nowHm);
            if (!$avail['ok']) {
                if ($ownTx) {
                    $db->rollBack();
                }
                return ['ok' => false, 'error' => $avail['reason'] ?: 'Açık saatler okunamadı.'];
            }

            $matched = false;
            foreach ($avail['slots'] as $sl) {
                if ($sl['start'] === $startHm && $sl['end'] === $endHm) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                if ($ownTx) {
                    $db->rollBack();
                }
                return ['ok' => false, 'error' => 'Seçilen 20 dakikalık saat artık müsait değil (ders, kapalı saat veya başka etüt çakışması).'];
            }

            $status    = ($requestedBy === 'student') ? 'pending' : 'approved';
            $decidedBy = ($status === 'approved') ? $createdBy : null;
            $decidedAt = ($status === 'approved') ? date('Y-m-d H:i:s') : null;
            $nowStamp  = date('Y-m-d H:i:s');

            $ins = $db->prepare("
                INSERT INTO etut_requests
                    (term_id, teacher_id, student_id, course_id, etut_date, start_time, end_time,
                     status, requested_by, created_by, topic, teacher_note, decided_by, decided_at,
                     created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $termId, $teacherId, $studentId, $courseId, $date, $startTime, $endTime,
                $status, $requestedBy, $createdBy, $topic, $tNote, $decidedBy, $decidedAt,
                $nowStamp, $nowStamp,
            ]);
            $newId = (int) $db->lastInsertId();

            if ($ownTx) {
                $db->commit();
            }

            return [
                'ok'         => true,
                'id'         => $newId,
                'status'     => $status,
                'start_time' => $startTime,
                'end_time'   => $endTime,
            ];
        } catch (\Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[EtutTalep::createRequest] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Etüt kaydı sırasında beklenmeyen bir hata oluştu.'];
        } finally {
            if ($locked && $isMysql) {
                try {
                    $db->prepare("SELECT RELEASE_LOCK(?)")->execute([$lockKey]);
                } catch (\Throwable $e) {
                }
            }
        }
    }

    /**
     * Bekleyen talebi kilitli olarak onaylar.
     * @return array{ok:bool, error?:string, row?:array}
     */
    public static function approveRequest(\PDO $db, int $requestId, int $actorId, ?string $today = null, ?string $nowHm = null): array
    {
        $today = $today ?? date('Y-m-d');
        $nowHm = $nowHm ?? date('H:i');

        $st = $db->prepare("SELECT * FROM etut_requests WHERE id = ? LIMIT 1");
        $st->execute([$requestId]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'error' => 'Etüt talebi bulunamadı.'];
        }

        $isMysql = !self::isSqlite($db);
        $lockKey = 'etut_talep_' . (int) $row['teacher_id'] . '_' . (string) $row['etut_date'];
        $locked  = false;
        $ownTx   = false;

        try {
            if ($isMysql) {
                $lk = $db->prepare("SELECT GET_LOCK(?, 5)");
                $lk->execute([$lockKey]);
                $locked = ((int) $lk->fetchColumn()) === 1;
                if (!$locked) {
                    return ['ok' => false, 'error' => 'Aynı saat için başka bir işlem yapılıyor, lütfen tekrar deneyin.'];
                }
            }

            if (!$db->inTransaction()) {
                $db->beginTransaction();
                $ownTx = true;
            }

            $forUpdate = $isMysql ? ' FOR UPDATE' : '';
            $st = $db->prepare("SELECT * FROM etut_requests WHERE id = ? LIMIT 1{$forUpdate}");
            $st->execute([$requestId]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                if ($ownTx) $db->rollBack();
                return ['ok' => false, 'error' => 'Etüt talebi bulunamadı.'];
            }
            if ($row['status'] !== 'pending') {
                if ($ownTx) $db->rollBack();
                return ['ok' => false, 'error' => 'Yalnızca onay bekleyen talepler kabul edilebilir.'];
            }

            $nowTimeSql = $nowHm . ':00';
            if ((string) $row['etut_date'] < $today || ((string) $row['etut_date'] === $today && (string) $row['start_time'] <= $nowTimeSql)) {
                $db->prepare("UPDATE etut_requests SET status = 'expired', updated_at = ? WHERE id = ?")
                   ->execute([date('Y-m-d H:i:s'), $requestId]);
                if ($ownTx) $db->commit();
                return ['ok' => false, 'error' => 'Bu talebin saati geçtiği için süresi doldu.'];
            }

            // Aynı saatte başka onaylı etüt çakışması var mı?
            $chk = $db->prepare("
                SELECT COUNT(*) FROM etut_requests
                WHERE id <> ?
                  AND etut_date = ?
                  AND status = 'approved'
                  AND (teacher_id = ? OR student_id = ?)
                  AND start_time < ?
                  AND end_time > ?
            ");
            $chk->execute([
                $requestId,
                $row['etut_date'],
                (int) $row['teacher_id'],
                (int) $row['student_id'],
                $row['end_time'],
                $row['start_time'],
            ]);
            if ((int) $chk->fetchColumn() > 0) {
                if ($ownTx) $db->rollBack();
                return ['ok' => false, 'error' => 'Bu saatte başka bir onaylı etüt çakışması bulunuyor.'];
            }

            $nowStamp = date('Y-m-d H:i:s');
            $db->prepare("
                UPDATE etut_requests
                SET status = 'approved', decided_by = ?, decided_at = ?, updated_at = ?
                WHERE id = ?
            ")->execute([$actorId, $nowStamp, $nowStamp, $requestId]);

            if ($ownTx) {
                $db->commit();
            }
            $row['status'] = 'approved';
            return ['ok' => true, 'row' => $row];
        } catch (\Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[EtutTalep::approveRequest] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Talep onaylanırken hata oluştu.'];
        } finally {
            if ($locked && $isMysql) {
                try {
                    $db->prepare("SELECT RELEASE_LOCK(?)")->execute([$lockKey]);
                } catch (\Throwable $e) {
                }
            }
        }
    }

    // ================================================================
    // CRON: SÜRESİ DOLAN TALEPLER & ETÜT ÖNCESİ HATIRLATMA
    // ================================================================

    /**
     * Etüt saati gelip yanıtlanmamış «pending» talepleri «expired» yapar ve öğrenciye bildirim gönderir.
     */
    public static function expireOverduePending(\PDO $db, ?string $today = null, ?string $nowTime = null): int
    {
        if (!self::ready($db)) {
            return 0;
        }
        $today   = $today ?? date('Y-m-d');
        $nowTime = $nowTime ?? date('H:i:s');

        $st = $db->prepare("
            SELECT er.id, er.student_id, er.etut_date, er.start_time, er.end_time,
                   t.first_name AS t_first, t.last_name AS t_last
            FROM etut_requests er
            LEFT JOIN users t ON t.id = er.teacher_id
            WHERE er.status = 'pending'
              AND (er.etut_date < ? OR (er.etut_date = ? AND er.start_time <= ?))
            LIMIT 200
        ");
        $st->execute([$today, $today, $nowTime]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        if (!$rows) {
            return 0;
        }

        $upd = $db->prepare("UPDATE etut_requests SET status = 'expired', updated_at = ? WHERE id = ? AND status = 'pending'");
        $nowStamp = date('Y-m-d H:i:s');
        $expired = 0;

        foreach ($rows as $r) {
            $upd->execute([$nowStamp, (int) $r['id']]);
            if ($upd->rowCount() <= 0) {
                continue;
            }
            $expired++;
            $dLbl = date('d.m.Y', strtotime((string) $r['etut_date']));
            $tLbl = substr((string) $r['start_time'], 0, 5) . '–' . substr((string) $r['end_time'], 0, 5);
            $teacherName = trim(((string) ($r['t_first'] ?? '')) . ' ' . ((string) ($r['t_last'] ?? ''))) ?: 'Öğretmen';
            self::notifyUser(
                $db,
                (int) $r['student_id'],
                "Etüt Talebi Süresi Doldu: {$dLbl} {$tLbl}",
                "{$teacherName} için oluşturduğunuz {$dLbl} {$tLbl} etüt talebi saati gelene kadar yanıtlanmadığı için kendiliğinden düştü.",
                '/panel/etut'
            );
        }

        return $expired;
    }

    /**
     * Başlamasına N dakika (varsayılan 15 dk) kalan onaylı etütler için iki tarafa da bildirim gönderir.
     */
    public static function sendDueReminders(\PDO $db, ?string $today = null, ?string $nowHm = null): int
    {
        if (!self::ready($db)) {
            return 0;
        }
        $cfg = self::settings($db);
        if (!$cfg['remind_enabled']) {
            return 0;
        }

        $today   = $today ?? date('Y-m-d');
        $nowHm   = $nowHm ?? date('H:i');
        $nowM    = self::mins($nowHm);
        if ($nowM < 0) {
            return 0;
        }
        $windowEnd = $nowM + $cfg['remind_minutes'];

        $st = $db->prepare("
            SELECT er.id, er.teacher_id, er.student_id, er.etut_date, er.start_time, er.end_time, er.topic,
                   s.first_name AS s_first, s.last_name AS s_last,
                   t.first_name AS t_first, t.last_name AS t_last
            FROM etut_requests er
            LEFT JOIN users s ON s.id = er.student_id
            LEFT JOIN users t ON t.id = er.teacher_id
            WHERE er.status = 'approved'
              AND er.etut_date = ?
              AND er.reminder_sent_at IS NULL
            LIMIT 200
        ");
        $st->execute([$today]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        if (!$rows) {
            return 0;
        }

        $mark = $db->prepare("UPDATE etut_requests SET reminder_sent_at = ? WHERE id = ? AND reminder_sent_at IS NULL");
        $nowStamp = date('Y-m-d H:i:s');
        $sent = 0;

        foreach ($rows as $r) {
            $sMin = self::mins((string) $r['start_time']);
            if ($sMin <= $nowM || $sMin > $windowEnd) {
                continue;
            }
            $mark->execute([$nowStamp, (int) $r['id']]);
            if ($mark->rowCount() <= 0) {
                continue;
            }
            $tLbl = substr((string) $r['start_time'], 0, 5) . '–' . substr((string) $r['end_time'], 0, 5);
            $studentName = trim(((string) ($r['s_first'] ?? '')) . ' ' . ((string) ($r['s_last'] ?? ''))) ?: 'Öğrenci';
            $teacherName = trim(((string) ($r['t_first'] ?? '')) . ' ' . ((string) ($r['t_last'] ?? ''))) ?: 'Öğretmen';
            $kalan = $sMin - $nowM;
            $topicPart = !empty($r['topic']) ? ' · Konu: ' . (string) $r['topic'] : '';

            self::notifyUser(
                $db,
                (int) $r['teacher_id'],
                "Etüt Hatırlatması: {$tLbl}",
                "{$kalan} dk sonra {$studentName} ile birebir etütünüz başlıyor ({$tLbl}){$topicPart}.",
                '/panel/etut'
            );
            self::notifyUser(
                $db,
                (int) $r['student_id'],
                "Etüt Hatırlatması: {$tLbl}",
                "{$kalan} dk sonra {$teacherName} ile birebir etütünüz başlıyor ({$tLbl}){$topicPart}.",
                '/panel/etut'
            );
            $sent++;
        }

        return $sent;
    }

    /** Cron giriş noktası: zamanlayıcı damgası + süre dolumu + etüt öncesi hatırlatma. */
    public static function runCron(\PDO $db): array
    {
        if (!self::ready($db)) {
            return ['state' => 'hazir_degil', 'expired' => 0, 'reminded' => 0];
        }
        $nowStamp = date('Y-m-d H:i:s');
        try {
            if (self::isSqlite($db)) {
                $db->prepare("INSERT OR REPLACE INTO etut_settings (k, v, updated_at) VALUES ('cron_last_seen', ?, ?)")
                   ->execute([$nowStamp, $nowStamp]);
            } else {
                $db->prepare("
                    INSERT INTO etut_settings (k, v, updated_at) VALUES ('cron_last_seen', ?, ?)
                    ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = VALUES(updated_at)
                ")->execute([$nowStamp, $nowStamp]);
            }
        } catch (\Throwable $e) {
        }

        $expired  = self::expireOverduePending($db);
        $reminded = self::sendDueReminders($db);
        return ['state' => 'calisti', 'expired' => $expired, 'reminded' => $reminded];
    }

    // ================================================================
    // BİLDİRİM & VELİYE GELMEDİ SMS
    // ================================================================

    public static function notifyUser(\PDO $db, int $userId, string $title, string $body, string $actionUrl = '/panel/etut'): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            if (self::tableFresh($db, 'notifications')) {
                $db->prepare("
                    INSERT INTO notifications (user_id, type, title, body, action_url)
                    VALUES (?, 'etut', ?, ?, ?)
                ")->execute([$userId, mb_substr($title, 0, 200), mb_substr($body, 0, 1000), $actionUrl]);
            }
            if (class_exists('WebPush') && !self::isSqlite($db)) {
                WebPush::queue([$userId], $title, $body, $actionUrl);
            }
        } catch (\Throwable $e) {
            error_log('[EtutTalep::notifyUser] ' . $e->getMessage());
        }
    }

    public static function notifyGuardians(\PDO $db, int $studentId, string $title, string $body, string $actionUrl = '/panel/etut'): int
    {
        if ($studentId <= 0 || !self::tableFresh($db, 'student_guardian_links')) {
            return 0;
        }
        try {
            $st = $db->prepare("
                SELECT DISTINCT u.id
                FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id = ? AND u.status = 'active'
            ");
            $st->execute([$studentId]);
            $ids = $st->fetchAll(\PDO::FETCH_COLUMN);
            $cnt = 0;
            foreach ($ids as $gid) {
                self::notifyUser($db, (int) $gid, $title, $body, $actionUrl);
                $cnt++;
            }
            return $cnt;
        } catch (\Throwable $e) {
            error_log('[EtutTalep::notifyGuardians] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Veli cep telefonundan hazır metinli WhatsApp bağlantısı (wa.me/90XXXXXXXXXX?text=...) üretir.
     * Telefon boş veya geçersizse null döner.
     */
    public static function whatsappUrl(?string $rawPhone, string $message): ?string
    {
        $intl = class_exists('Phone') ? Phone::intl($rawPhone) : null;
        if ($intl === null || $intl === '') {
            return null;
        }
        return 'https://wa.me/' . $intl . '?text=' . rawurlencode($message);
    }

    /**
     * Etüt kaydı için öğrencinin tüm aktif velilerini ve her biri için hazır metinli WhatsApp
     * bağlantısını döndürür. Telefonu olmayan veli için wa_url = null gelir.
     *
     * @return list<array{id:int, name:string, is_primary:bool, phone_display:string, wa_url:?string}>
     */
    public static function guardianWhatsAppLinks(\PDO $db, array $req): array
    {
        $studentId = (int) ($req['student_id'] ?? 0);
        if ($studentId <= 0 || !self::tableFresh($db, 'student_guardian_links')) {
            return [];
        }

        $msg = self::absentSmsText(
            (string) ($req['student_name'] ?? 'Öğrenci'),
            (string) ($req['etut_date'] ?? ''),
            (string) ($req['start_time'] ?? ''),
            (string) ($req['end_time'] ?? ''),
            (string) ($req['teacher_name'] ?? 'Öğretmen')
        );

        try {
            $st = $db->prepare("
                SELECT u.id, u.first_name, u.last_name, u.phone, sgl.is_primary
                FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id = ? AND u.status = 'active'
                ORDER BY sgl.is_primary DESC, sgl.id ASC
            ");
            $st->execute([$studentId]);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($rows as $g) {
            $rawPhone = trim((string) ($g['phone'] ?? ''));
            $waUrl    = self::whatsappUrl($rawPhone, $msg);
            $name     = trim(((string) ($g['first_name'] ?? '')) . ' ' . ((string) ($g['last_name'] ?? ''))) ?: 'Veli';
            $out[] = [
                'id'            => (int) $g['id'],
                'name'          => $name,
                'is_primary'    => !empty($g['is_primary']),
                'phone_display' => ($waUrl !== null && class_exists('Phone')) ? Phone::display($rawPhone) : '',
                'wa_url'        => $waUrl,
            ];
        }
        return $out;
    }

    /**
     * Birden çok «absent» etüt kaydı için veli WhatsApp listesini tek sorguda hazırlar (N+1 yok).
     *
     * @param list<array> $requests
     * @return array<int, list<array{id:int, name:string, is_primary:bool, phone_display:string, wa_url:?string}>>
     */
    public static function guardianWhatsAppLinksForRequests(\PDO $db, array $requests): array
    {
        if (!$requests || !self::tableFresh($db, 'student_guardian_links')) {
            return [];
        }
        $studentIds = [];
        foreach ($requests as $r) {
            if (($r['status'] ?? '') === 'absent' && !empty($r['student_id'])) {
                $studentIds[(int) $r['student_id']] = true;
            }
        }
        if (!$studentIds) {
            return [];
        }

        $ids = array_keys($studentIds);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $byStudent = [];
        try {
            $st = $db->prepare("
                SELECT sgl.student_id, u.id, u.first_name, u.last_name, u.phone, sgl.is_primary
                FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id IN ({$ph}) AND u.status = 'active'
                ORDER BY sgl.is_primary DESC, sgl.id ASC
            ");
            $st->execute($ids);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $g) {
                $byStudent[(int) $g['student_id']][] = $g;
            }
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($requests as $r) {
            if (($r['status'] ?? '') !== 'absent') {
                continue;
            }
            $reqId = (int) ($r['id'] ?? 0);
            $sid   = (int) ($r['student_id'] ?? 0);
            $msg   = self::absentSmsText(
                (string) ($r['student_name'] ?? 'Öğrenci'),
                (string) ($r['etut_date'] ?? ''),
                (string) ($r['start_time'] ?? ''),
                (string) ($r['end_time'] ?? ''),
                (string) ($r['teacher_name'] ?? 'Öğretmen')
            );
            $links = [];
            foreach ($byStudent[$sid] ?? [] as $g) {
                $rawPhone = trim((string) ($g['phone'] ?? ''));
                $waUrl    = self::whatsappUrl($rawPhone, $msg);
                $name     = trim(((string) ($g['first_name'] ?? '')) . ' ' . ((string) ($g['last_name'] ?? ''))) ?: 'Veli';
                $links[] = [
                    'id'            => (int) $g['id'],
                    'name'          => $name,
                    'is_primary'    => !empty($g['is_primary']),
                    'phone_display' => ($waUrl !== null && class_exists('Phone')) ? Phone::display($rawPhone) : '',
                    'wa_url'        => $waUrl,
                ];
            }
            $out[$reqId] = $links;
        }
        return $out;
    }

    /** SMS servisi kurulu ve etkin mi? (Kurulu değilse öğretmene SMS hatası gösterilmez.) */
    public static function isSmsReady(\PDO $db): bool
    {
        if (self::isSqlite($db)) {
            if (!self::tableFresh($db, 'system_settings')) {
                return false;
            }
            try {
                $rows = $db->query("
                    SELECT setting_key, setting_value FROM system_settings
                    WHERE setting_key IN ('sms_enabled', 'sms_api_username', 'sms_api_password')
                ")->fetchAll(\PDO::FETCH_KEY_PAIR);
                return (($rows['sms_enabled'] ?? '0') === '1')
                    && trim((string) ($rows['sms_api_username'] ?? '')) !== ''
                    && trim((string) ($rows['sms_api_password'] ?? '')) !== '';
            } catch (\Throwable $e) {
                return false;
            }
        }
        if (!class_exists('SmsService', false) && file_exists(__DIR__ . '/SmsService.php')) {
            require_once __DIR__ . '/SmsService.php';
        }
        return class_exists('SmsService', false) && SmsService::getInstance()->isReady();
    }

    /**
     * Etüte gelmeyen öğrencinin birincil (telefonlu) velisine SMS (SmsService) gönderir.
     * SMS kurulu/etkin değilse sessizce atlar (skipped=true) ve uyarı üretmez.
     *
     * @return array{ok:bool, skipped:bool, message:string, phone:string}
     */
    public static function sendAbsentSms(\PDO $db, array $req): array
    {
        if (!self::isSmsReady($db)) {
            return ['ok' => false, 'skipped' => true, 'message' => '', 'phone' => ''];
        }

        $requestId   = (int) ($req['id'] ?? 0);
        $studentId   = (int) ($req['student_id'] ?? 0);
        $studentName = trim((string) ($req['student_name'] ?? 'Öğrenci'));
        $teacherName = trim((string) ($req['teacher_name'] ?? 'Öğretmen'));
        $date        = (string) ($req['etut_date'] ?? '');
        $startTime   = (string) ($req['start_time'] ?? '');
        $endTime     = (string) ($req['end_time'] ?? '');

        $targets = [];
        if ($studentId > 0 && self::tableFresh($db, 'student_guardian_links')) {
            try {
                $st = $db->prepare("
                    SELECT u.id, u.phone, sgl.is_primary
                    FROM student_guardian_links sgl
                    JOIN users u ON u.id = sgl.guardian_id
                    WHERE sgl.student_id = ? AND u.status = 'active' AND u.phone IS NOT NULL AND TRIM(u.phone) <> ''
                    ORDER BY sgl.is_primary DESC, sgl.id ASC
                ");
                $st->execute([$studentId]);
                $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
                $primaries = array_values(array_filter($rows, static fn (array $r): bool => !empty($r['is_primary'])));
                $pool = $primaries !== [] ? $primaries : array_slice($rows, 0, 1);
                $seen = [];
                foreach ($pool as $g) {
                    $norm = Phone::normalize((string) ($g['phone'] ?? ''));
                    if ($norm === null || isset($seen[$norm])) {
                        continue;
                    }
                    $seen[$norm] = true;
                    $targets[]   = ['phone' => $norm, 'user_id' => (int) ($g['id'] ?? 0)];
                }
            } catch (\Throwable $e) {
                $targets = [];
            }
        }

        if (!$targets) {
            $statusMsg = 'Öncelikli velinin geçerli telefon numarası bulunamadı.';
            self::recordAbsentSmsResult($db, $requestId, false, $statusMsg);
            return ['ok' => false, 'skipped' => false, 'message' => $statusMsg, 'phone' => ''];
        }

        $text   = self::absentSmsText($studentName, $date, $startTime, $endTime, $teacherName);
        $sms    = SmsService::getInstance();
        $sent   = 0;
        $lastMsg = '';
        $phones = [];
        foreach ($targets as $t) {
            $res = $sms->send($t['phone'], $text, null, ['student_id' => $studentId, 'user_id' => $t['user_id'] ?: null]);
            if (!empty($res['success'])) {
                $sent++;
                $phones[] = $t['phone'];
            } elseif ($lastMsg === '') {
                $lastMsg = (string) ($res['message'] ?? 'SMS gönderilemedi.');
            }
        }
        $ok  = $sent > 0;
        $msg = $ok
            ? ($sent > 1 ? "{$sent} öncelikli veliye SMS gönderildi." : 'SMS gönderildi.')
            : ($lastMsg !== '' ? $lastMsg : 'SMS gönderilemedi.');
        self::recordAbsentSmsResult($db, $requestId, $ok, $msg);

        return ['ok' => $ok, 'skipped' => false, 'message' => $msg, 'phone' => implode(', ', $phones ?: array_column($targets, 'phone'))];
    }

    private static function recordAbsentSmsResult(\PDO $db, int $requestId, bool $ok, string $statusMsg): void
    {
        if ($requestId <= 0 || !self::ready($db)) {
            return;
        }
        try {
            $now = date('Y-m-d H:i:s');
            if ($ok) {
                $db->prepare("UPDATE etut_requests SET absent_sms_sent_at = ?, absent_sms_status = ?, updated_at = ? WHERE id = ?")
                   ->execute([$now, mb_substr($statusMsg, 0, 255), $now, $requestId]);
            } else {
                $db->prepare("UPDATE etut_requests SET absent_sms_status = ?, updated_at = ? WHERE id = ?")
                   ->execute([mb_substr($statusMsg, 0, 255), $now, $requestId]);
            }
        } catch (\Throwable $e) {
        }
    }
}
