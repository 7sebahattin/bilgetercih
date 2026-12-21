<?php
/**
 * FinanceCash — Finans v2, Aşama 5c: kasa ve cari takibi
 *
 * - Kasa/banka hesaplarının günlük hareketleri (cash_movements; 5b'de kuruldu) tek defterdir:
 *   tahsilat, geri ödeme, gider, maaş, hesaplar arası transfer, elle giriş/çıkış ve kapanış farkı.
 *   Bakiye = hesabın açılış bakiyesi + iptal olmayan hareketlerin toplamı (giriş − çıkış).
 * - Gün sonu kapanışı (cash_closings + cash_closing_lines): sayılan tutar girilir, fark varsa
 *   açıklama zorunludur ve fark «kapanış farkı» hareketi olarak yazılır. Kapanan gün ve öncesi kilitlenir:
 *   o tarihlere hareket yazılamaz, var olan hareket değiştirilemez (assertOpen).
 *   Yeniden açma yalnız en son kapanışta, gerekçeyle (finance_cash_reopen).
 * - Gider ve maaş ödemesi bir hesaba bağlanırsa kasadan çıkış hareketi otomatik yazılır (syncSource).
 * - Şema yalnızca Migrasyon Merkezi'ndeki «Finans v2» kartıyla kurulur (FinanceV2::apply → applySchema).
 *   Kart yeniden çalıştırılana kadar ready() false döner ve ekranlar kurulum notu gösterir.
 * - Bu sınıf veri silmez; iptaller is_void ile işaretlenir.
 */
class FinanceCash
{
    public const TABLES = ['cash_closings', 'cash_closing_lines', 'cash_transfers'];

    /** Kasa hesabına bağlanan eski tablolar (kolon yoksa bağlantı kapalı) */
    public const LINK_COLUMNS = [
        'expenses'       => 'cash_account_id',
        'staff_salaries' => 'cash_account_id',
    ];

    /** Hareket kaynağı → ekranda görünen ad */
    public const SOURCE_LABELS = [
        'odeme'         => 'Tahsilat',
        'odeme_iptal'   => 'Tahsilat iptali',
        'iade'          => 'Geri ödeme',
        'iade_iptal'    => 'Geri ödeme iptali',
        'gider'         => 'Gider',
        'maas'          => 'Maaş',
        'transfer'      => 'Transfer',
        'manuel'        => 'Elle kayıt',
        'kapanis_farki' => 'Kapanış farkı',
        'devir'         => 'Müdüre devir',
        'devir_farki'   => 'Devir farkı',
    ];

    /** Müdüre devir hareketleri (v73): hedef günün DEVREDEN tutarına katılır, giriş/çıkış sayılmaz (daySummary). */
    public const DEVIR_SOURCES = ['devir', 'devir_farki'];

    /** Bir hareket/transfer için en yüksek tutar (₺) */
    public const MAX_AMOUNT = 100000000;

    private static ?bool $ready = null;

    /** Menü için: layouts/main.php istek başında doldurur (navigasyon kodu DB'ye dokunmaz) */
    public static ?bool $navReady = null;

    // ----------------------------------------------------------------
    // ŞEMA
    // ----------------------------------------------------------------

    /** Eksik 5c şema parçaları (boşsa hazır). */
    public static function missing(\PDO $db): array
    {
        $missing = [];
        foreach (self::TABLES as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                $missing[] = $t . ' tablosu';
            }
        }
        if (SchemaCache::tableExists($db, 'cash_movements') && !SchemaCache::columnExists($db, 'cash_movements', 'closing_id')) {
            $missing[] = 'cash_movements.closing_id';
        }
        foreach (self::LINK_COLUMNS as $table => $col) {
            if (SchemaCache::tableExists($db, $table) && !SchemaCache::columnExists($db, $table, $col)) {
                $missing[] = $table . '.' . $col;
            }
        }
        return $missing;
    }

    /** 5a + 5b hazır ve 5c şeması tamam mı? (istek içi önbellekli) */
    public static function ready(\PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = class_exists('FinancePayments') && FinancePayments::ready($db) && self::missing($db) === [];
            } catch (\Throwable $e) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    public static function resetCache(): void
    {
        self::$ready = null;
    }

    /** Hesap bağlantısı için kolon var mı (gider/maaş formları) */
    public static function linkReady(\PDO $db, string $table): bool
    {
        return self::ready($db) && isset(self::LINK_COLUMNS[$table])
            && SchemaCache::columnExists($db, $table, self::LINK_COLUMNS[$table]);
    }

    /**
     * 5c şemasını kurar (idempotent, veri silmez). FinanceV2::apply() içinden çağrılır.
     * @return string[] yapılanlar
     */
    public static function applySchema(\PDO $db): array
    {
        $actions = [];
        if (!SchemaCache::tableExists($db, 'cash_movements')) {
            throw new \RuntimeException('cash_movements tablosu bulunamadı; kasa bölümü kurulamaz.');
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_closings (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                close_date    DATE NOT NULL,
                note          VARCHAR(500) NULL DEFAULT NULL,
                total_in      DECIMAL(14,2) NOT NULL DEFAULT 0,
                total_out     DECIMAL(14,2) NOT NULL DEFAULT 0,
                total_diff    DECIMAL(14,2) NOT NULL DEFAULT 0,
                closed_by     INT UNSIGNED NULL DEFAULT NULL,
                closed_at     DATETIME NOT NULL,
                reopened_at   DATETIME NULL DEFAULT NULL,
                reopened_by   INT UNSIGNED NULL DEFAULT NULL,
                reopen_reason VARCHAR(500) NULL DEFAULT NULL,
                KEY idx_cclose_date (close_date),
                KEY idx_cclose_active (reopened_at, close_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_closing_lines (
                id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                closing_id INT UNSIGNED NOT NULL,
                account_id INT UNSIGNED NOT NULL,
                opening    DECIMAL(14,2) NOT NULL DEFAULT 0,
                total_in   DECIMAL(14,2) NOT NULL DEFAULT 0,
                total_out  DECIMAL(14,2) NOT NULL DEFAULT 0,
                expected   DECIMAL(14,2) NOT NULL DEFAULT 0,
                counted    DECIMAL(14,2) NOT NULL DEFAULT 0,
                difference DECIMAL(14,2) NOT NULL DEFAULT 0,
                KEY idx_ccline_closing (closing_id),
                KEY idx_ccline_account (account_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_transfers (
                id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                from_account_id INT UNSIGNED NOT NULL,
                to_account_id   INT UNSIGNED NOT NULL,
                amount          DECIMAL(12,2) NOT NULL,
                transfer_date   DATE NOT NULL,
                note            VARCHAR(255) NULL DEFAULT NULL,
                created_by      INT UNSIGNED NULL DEFAULT NULL,
                created_at      DATETIME NOT NULL,
                is_void         TINYINT(1) NOT NULL DEFAULT 0,
                void_reason     VARCHAR(500) NULL DEFAULT NULL,
                voided_by       INT UNSIGNED NULL DEFAULT NULL,
                voided_at       DATETIME NULL DEFAULT NULL,
                KEY idx_ctransfer_date (transfer_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'cash_closings, cash_closing_lines, cash_transfers';

        $added = [];
        if (!SchemaCache::columnExists($db, 'cash_movements', 'closing_id')) {
            $db->exec("ALTER TABLE cash_movements ADD COLUMN `closing_id` INT UNSIGNED NULL DEFAULT NULL");
            $added[] = 'cash_movements.closing_id';
        }
        if (!SchemaCache::columnExists($db, 'cash_movements', 'void_reason')) {
            $db->exec("ALTER TABLE cash_movements ADD COLUMN `void_reason` VARCHAR(500) NULL DEFAULT NULL");
            $added[] = 'cash_movements.void_reason';
        }
        foreach (self::LINK_COLUMNS as $table => $col) {
            if (SchemaCache::tableExists($db, $table) && !SchemaCache::columnExists($db, $table, $col)) {
                $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` INT UNSIGNED NULL DEFAULT NULL");
                $added[] = $table . '.' . $col;
            }
        }
        if ($added) {
            $actions[] = 'kolonlar: ' . implode(', ', $added);
        }
        try {
            $st = $db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cash_movements' AND INDEX_NAME = 'idx_cashmov_date'");
            if ((int) $st->fetchColumn() === 0) {
                $db->exec("ALTER TABLE cash_movements ADD INDEX `idx_cashmov_date` (`movement_date`)");
            }
        } catch (\Throwable $e) {
            // index eklenemezse yalnızca okuma yavaşlar
        }

        SchemaCache::forget();
        self::resetCache();
        return $actions;
    }

    // ----------------------------------------------------------------
    // SAF YARDIMCILAR (test edilebilir)
    // ----------------------------------------------------------------

    public static function sourceLabel(string $type): string
    {
        return self::SOURCE_LABELS[$type] ?? ucfirst($type);
    }

    /** İmzalı tutar: giriş +, çıkış − */
    public static function signed(string $direction, float $amount): float
    {
        return $direction === 'giris' ? $amount : -$amount;
    }

    /**
     * Bir gün için hesap özetini hesaplar.
     * @param array<int,array{opening:float}> $openings hesap => devreden
     * @param array<int,array{direction:string,amount:float,account_id:int}> $moves o günün iptal olmayan hareketleri
     * @return array<int,array{opening:float,in:float,out:float,closing:float}>
     */
    public static function daySummary(array $openings, array $moves): array
    {
        $out = [];
        foreach ($openings as $aid => $o) {
            $out[(int) $aid] = ['opening' => round((float) $o, 2), 'in' => 0.0, 'out' => 0.0, 'closing' => round((float) $o, 2)];
        }
        foreach ($moves as $m) {
            $aid = (int) $m['account_id'];
            if (!isset($out[$aid])) {
                $out[$aid] = ['opening' => 0.0, 'in' => 0.0, 'out' => 0.0, 'closing' => 0.0];
            }
            $amt = round((float) $m['amount'], 2);
            if (in_array((string) ($m['source_type'] ?? ''), self::DEVIR_SOURCES, true)) {
                $out[$aid]['opening'] = round($out[$aid]['opening'] + ($m['direction'] === 'giris' ? $amt : -$amt), 2);
                continue;
            }
            if ($m['direction'] === 'giris') {
                $out[$aid]['in'] += $amt;
            } else {
                $out[$aid]['out'] += $amt;
            }
        }
        foreach ($out as $aid => $r) {
            $out[$aid]['in']      = round($r['in'], 2);
            $out[$aid]['out']     = round($r['out'], 2);
            $out[$aid]['closing'] = round($r['opening'] + $r['in'] - $r['out'], 2);
        }
        return $out;
    }

    /**
     * Kapanış satırları: beklenen ve sayılan tutardan fark. Sayılan boşsa beklenen kabul edilir.
     * @param array<int,array{closing:float}> $summary
     * @param array<int,mixed> $counted hesap => girilen tutar (tam lira)
     * @return array{lines:array<int,array{expected:float,counted:float,difference:float}>,diff:float}
     */
    public static function closingLines(array $summary, array $counted): array
    {
        $lines = [];
        $diff  = 0.0;
        foreach ($summary as $aid => $s) {
            $expected = round((float) $s['closing'], 2);
            $raw      = $counted[$aid] ?? '';
            $c        = (is_string($raw) && trim($raw) === '') || $raw === null ? $expected : (float) FinanceV2::parseLira($raw);
            $d        = round($c - $expected, 2);
            $lines[(int) $aid] = ['expected' => $expected, 'counted' => round($c, 2), 'difference' => $d];
            $diff += abs($d);
        }
        return ['lines' => $lines, 'diff' => round($diff, 2)];
    }

    // ----------------------------------------------------------------
    // GÜN KİLİDİ
    // ----------------------------------------------------------------

    /** En son geçerli (yeniden açılmamış) kapanış günü; yoksa null */
    public static function lockedUntil(\PDO $db): ?string
    {
        if (!self::ready($db)) {
            return null;
        }
        $d = $db->query("SELECT MAX(close_date) FROM cash_closings WHERE reopened_at IS NULL")->fetchColumn();
        return $d ? (string) $d : null;
    }

    public static function isLocked(\PDO $db, string $date): bool
    {
        $until = self::lockedUntil($db);
        return $until !== null && $date <= $until;
    }

    /** Kapanmış bir güne hareket yazılmasını/değiştirilmesini engeller (\DomainException). */
    public static function assertOpen(\PDO $db, string $date): void
    {
        if (self::isLocked($db, $date)) {
            throw new \DomainException(date('d.m.Y', strtotime($date)) . ' tarihli kasa günü kapatılmış. Bu tarihe işlem için önce günü yeniden açın ya da bugünün tarihiyle girin.');
        }
    }

    // ----------------------------------------------------------------
    // HAREKETLER
    // ----------------------------------------------------------------

    /** Hareket yaz (kilit denetimiyle). @return int hareket id */
    public static function addMovement(\PDO $db, int $accountId, string $date, string $dir, float $amount, string $source, ?int $sourceId, ?int $studentId, string $desc, ?int $userId, ?int $closingId = null): int
    {
        if (!in_array($dir, ['giris', 'cikis'], true) || $amount <= 0) {
            throw new \DomainException('Geçersiz kasa hareketi.');
        }
        // Kapanışın kendi sayım farkı hareketi, o günü kapatan işlemin içinde yazılır; kilit denetimi
        // yalnız dışarıdan gelen hareketler içindir (v30: farklı sayımla gün kapatılamıyordu).
        if ($closingId === null) {
            self::assertOpen($db, $date);
        }
        $cols = 'account_id, movement_date, direction, amount, source_type, source_id, student_id, description, created_by, created_at';
        $vals = '?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()';
        $args = [$accountId, $date, $dir, round($amount, 2), $source, $sourceId, $studentId, mb_substr($desc, 0, 255), $userId];
        if ($closingId !== null) {
            $cols .= ', closing_id';
            $vals .= ', ?';
            $args[] = $closingId;
        }
        $db->prepare("INSERT INTO cash_movements ({$cols}) VALUES ({$vals})")->execute($args);
        return (int) $db->lastInsertId();
    }

    /** Bir kaynağın (gider/maaş/transfer) hareketlerini iptal eder; kapalı güne düşen varsa durur. @return int iptal edilen */
    public static function voidSource(\PDO $db, string $source, int $sourceId, ?int $userId, string $reason = ''): int
    {
        $st = $db->prepare("SELECT id, movement_date FROM cash_movements WHERE source_type = ? AND source_id = ? AND is_void = 0");
        $st->execute([$source, $sourceId]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            self::assertOpen($db, (string) $r['movement_date']);
        }
        if (!$rows) {
            return 0;
        }
        $up = $db->prepare("UPDATE cash_movements SET is_void = 1, voided_by = ?, voided_at = NOW(), void_reason = ? WHERE id = ? AND is_void = 0");
        foreach ($rows as $r) {
            $up->execute([$userId, $reason !== '' ? mb_substr($reason, 0, 500) : null, (int) $r['id']]);
        }
        return count($rows);
    }

    /** Kaynağın aktif hareketi (gider/maaş formlarında kilit uyarısı için) */
    public static function activeMovement(\PDO $db, string $source, int $sourceId): ?array
    {
        if (!self::ready($db)) {
            return null;
        }
        $st = $db->prepare("SELECT * FROM cash_movements WHERE source_type = ? AND source_id = ? AND is_void = 0 ORDER BY id DESC LIMIT 1");
        $st->execute([$source, $sourceId]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /**
     * Gider/maaş hareketini kaynakla eşitler: eskisi iptal, yenisi yazılır.
     * Değişiklik yoksa dokunmaz. Kapalı gündeki hareket değişemez (\DomainException).
     */
    public static function syncSource(\PDO $db, string $source, int $sourceId, ?int $accountId, string $date, float $amount, string $desc, ?int $userId): void
    {
        if (!self::ready($db)) {
            return;
        }
        $cur = self::activeMovement($db, $source, $sourceId);
        $want = $accountId && $amount > 0;
        if ($cur && $want
            && (int) $cur['account_id'] === $accountId
            && (string) $cur['movement_date'] === $date
            && abs((float) $cur['amount'] - $amount) < 0.005) {
            // Yalnız açıklama değiştiyse güncelle (tutar/tarih/hesap aynı)
            if ((string) $cur['description'] !== mb_substr($desc, 0, 255)) {
                $db->prepare("UPDATE cash_movements SET description = ? WHERE id = ?")->execute([mb_substr($desc, 0, 255), (int) $cur['id']]);
            }
            return;
        }
        if ($want) {
            self::assertOpen($db, $date);
        }
        self::voidSource($db, $source, $sourceId, $userId, 'Kaynak kayıt değişti');
        if ($want) {
            self::addMovement($db, (int) $accountId, $date, 'cikis', $amount, $source, $sourceId, null, $desc, $userId);
        }
    }

    /** Hesaplar arası transfer. @return int transfer id */
    public static function transfer(\PDO $db, int $from, int $to, int $amount, string $date, string $note, ?int $userId): int
    {
        if ($from === $to) {
            throw new \DomainException('Aynı hesaba transfer yapılamaz.');
        }
        if ($amount <= 0 || $amount > self::MAX_AMOUNT) {
            throw new \DomainException('Transfer tutarı geçerli bir tam lira tutarı olmalı.');
        }
        $names = self::accountNames($db);
        if (!isset($names[$from], $names[$to])) {
            throw new \DomainException('Hesap bulunamadı.');
        }
        $db->beginTransaction();
        try {
            self::assertOpen($db, $date);
            $db->prepare("INSERT INTO cash_transfers (from_account_id, to_account_id, amount, transfer_date, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
               ->execute([$from, $to, $amount, $date, $note !== '' ? mb_substr($note, 0, 255) : null, $userId]);
            $tid  = (int) $db->lastInsertId();
            $desc = $names[$from] . ' → ' . $names[$to] . ($note !== '' ? ' · ' . $note : '');
            self::addMovement($db, $from, $date, 'cikis', $amount, 'transfer', $tid, null, $desc, $userId);
            self::addMovement($db, $to, $date, 'giris', $amount, 'transfer', $tid, null, $desc, $userId);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $tid;
    }

    public static function voidTransfer(\PDO $db, int $transferId, string $reason, ?int $userId): array
    {
        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM cash_transfers WHERE id = ? FOR UPDATE");
            $st->execute([$transferId]);
            $t = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$t || (int) $t['is_void'] === 1) {
                throw new \DomainException('Transfer bulunamadı ya da zaten iptal edilmiş.');
            }
            self::voidSource($db, 'transfer', $transferId, $userId, $reason);
            $db->prepare("UPDATE cash_transfers SET is_void = 1, void_reason = ?, voided_by = ?, voided_at = NOW() WHERE id = ?")
               ->execute([mb_substr($reason, 0, 500), $userId, $transferId]);
            $db->commit();
            return $t;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Elle giriş/çıkış hareketini iptal et (yalnız source_type = manuel) */
    public static function voidManual(\PDO $db, int $movementId, string $reason, ?int $userId): array
    {
        $st = $db->prepare("SELECT * FROM cash_movements WHERE id = ? AND source_type = 'manuel'");
        $st->execute([$movementId]);
        $m = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$m || (int) $m['is_void'] === 1) {
            throw new \DomainException('Kayıt bulunamadı ya da zaten iptal edilmiş.');
        }
        self::assertOpen($db, (string) $m['movement_date']);
        $db->prepare("UPDATE cash_movements SET is_void = 1, voided_by = ?, voided_at = NOW(), void_reason = ? WHERE id = ? AND is_void = 0")
           ->execute([$userId, mb_substr($reason, 0, 500), $movementId]);
        return $m;
    }

    // ----------------------------------------------------------------
    // OKUMA
    // ----------------------------------------------------------------

    /** @return array<int,string> hesap id => ad (pasifler dahil) */
    public static function accountNames(\PDO $db): array
    {
        $out = [];
        foreach ($db->query("SELECT id, name FROM cash_accounts ORDER BY sort_order, name")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = (string) $r['name'];
        }
        return $out;
    }

    /** Gün başı devreden: açılış bakiyesi + o günden önceki iptal olmayan hareketler. @return array<int,float> */
    public static function openings(\PDO $db, string $date): array
    {
        $st = $db->prepare("
            SELECT a.id,
                   (CASE WHEN a.opening_date IS NULL OR a.opening_date <= ? THEN COALESCE(a.opening_balance, 0) ELSE 0 END)
                   + COALESCE((SELECT SUM(CASE WHEN m.direction = 'giris' THEN m.amount ELSE -m.amount END)
                               FROM cash_movements m
                               WHERE m.account_id = a.id AND m.is_void = 0 AND m.movement_date < ?), 0) AS bal
            FROM cash_accounts a
            ORDER BY a.sort_order, a.name
        ");
        $st->execute([$date, $date]);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = round((float) $r['bal'], 2);
        }
        return $out;
    }

    /** O günün hareketleri (iptaller dahil, ekranda üstü çizili gösterilir) */
    public static function movements(\PDO $db, string $date, int $accountId = 0): array
    {
        $sql = "
            SELECT m.*, a.name AS account_name, a.type AS account_type,
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name
            FROM cash_movements m
            JOIN cash_accounts a ON a.id = m.account_id
            LEFT JOIN users u ON u.id = m.created_by
            LEFT JOIN users s ON s.id = m.student_id
            WHERE m.movement_date = ?";
        $args = [$date];
        if ($accountId > 0) {
            $sql .= " AND m.account_id = ?";
            $args[] = $accountId;
        }
        $sql .= " ORDER BY m.created_at ASC, m.id ASC";
        $st = $db->prepare($sql);
        $st->execute($args);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Günün hesap özeti. Gösterilen hesaplar: aktif olanlar + o gün hareketi ya da bakiyesi olan pasifler.
     * @return array<int,array{id:int,name:string,type:string,is_active:int,opening:float,in:float,out:float,closing:float}>
     */
    public static function dayAccounts(\PDO $db, string $date, ?array $moves = null): array
    {
        $accounts = [];
        foreach ($db->query("SELECT id, name, type, is_active FROM cash_accounts ORDER BY sort_order, name")->fetchAll(\PDO::FETCH_ASSOC) as $a) {
            $accounts[(int) $a['id']] = $a;
        }
        $moves   = $moves ?? self::movements($db, $date);
        $active  = array_values(array_filter($moves, static fn(array $m): bool => (int) $m['is_void'] === 0));
        $summary = self::daySummary(self::openings($db, $date), $active);
        $out = [];
        foreach ($summary as $aid => $s) {
            if (!isset($accounts[$aid])) {
                continue;
            }
            $a = $accounts[$aid];
            $used = $s['opening'] != 0.0 || $s['in'] > 0 || $s['out'] > 0;
            if ((int) $a['is_active'] !== 1 && !$used) {
                continue;
            }
            $out[$aid] = ['id' => $aid, 'name' => (string) $a['name'], 'type' => (string) $a['type'], 'is_active' => (int) $a['is_active']] + $s;
        }
        return $out;
    }

    /** O günün geçerli kapanışı (yoksa null) */
    public static function closingFor(\PDO $db, string $date): ?array
    {
        $st = $db->prepare("
            SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS closed_by_name
            FROM cash_closings c LEFT JOIN users u ON u.id = c.closed_by
            WHERE c.close_date = ? AND c.reopened_at IS NULL
            ORDER BY c.id DESC LIMIT 1
        ");
        $st->execute([$date]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public static function closingById(\PDO $db, int $id): ?array
    {
        $st = $db->prepare("
            SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS closed_by_name,
                   CONCAT(r.first_name, ' ', r.last_name) AS reopened_by_name
            FROM cash_closings c
            LEFT JOIN users u ON u.id = c.closed_by
            LEFT JOIN users r ON r.id = c.reopened_by
            WHERE c.id = ?
        ");
        $st->execute([$id]);
        $c = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$c) {
            return null;
        }
        $st = $db->prepare("
            SELECT l.*, a.name AS account_name, a.type AS account_type
            FROM cash_closing_lines l JOIN cash_accounts a ON a.id = l.account_id
            WHERE l.closing_id = ? ORDER BY a.sort_order, a.name
        ");
        $st->execute([$id]);
        $c['lines'] = $st->fetchAll(\PDO::FETCH_ASSOC);
        return $c;
    }

    /** Son kapanışlar (yeniden açılanlar dahil) */
    public static function recentClosings(\PDO $db, int $limit = 10): array
    {
        return $db->query("
            SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS closed_by_name,
                   CONCAT(r.first_name, ' ', r.last_name) AS reopened_by_name
            FROM cash_closings c
            LEFT JOIN users u ON u.id = c.closed_by
            LEFT JOIN users r ON r.id = c.reopened_by
            ORDER BY c.closed_at DESC, c.id DESC
            LIMIT " . max(1, min(50, $limit))
        )->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Kapanmamış, hareketi olan geçmiş günler (bugün hariç, en çok $limit) */
    public static function unclosedDays(\PDO $db, string $today, int $limit = 7): array
    {
        $until = self::lockedUntil($db);
        $st = $db->prepare("
            SELECT movement_date, COUNT(*) AS n
            FROM cash_movements
            WHERE is_void = 0 AND movement_date < ? AND (? IS NULL OR movement_date > ?)
            GROUP BY movement_date
            ORDER BY movement_date DESC
            LIMIT " . max(1, $limit)
        );
        $st->execute([$today, $until, $until]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    // ----------------------------------------------------------------
    // GÜN SONU KAPANIŞI
    // ----------------------------------------------------------------

    /**
     * Günü kapatır. Sayılan tutar beklenenden farklıysa açıklama zorunlu; fark «kapanış farkı» hareketi olur.
     * @param array<int,mixed> $counted hesap => sayılan
     * @return array{id:int,diff:float,lines:array}
     */
    public static function closeDay(\PDO $db, string $date, array $counted, string $note, ?int $userId, ?string $today = null, bool $requireDiffNote = true): array
    {
        $today = $today ?? date('Y-m-d');
        if ($date > $today) {
            throw new \DomainException('İleri bir tarih kapatılamaz.');
        }
        $db->beginTransaction();
        try {
            $last = $db->query("SELECT MAX(close_date) FROM cash_closings WHERE reopened_at IS NULL FOR UPDATE")->fetchColumn();
            if ($last && $date <= (string) $last) {
                throw new \DomainException(date('d.m.Y', strtotime($date)) . ' günü zaten kapalı (son kapanış ' . date('d.m.Y', strtotime((string) $last)) . ').');
            }
            $accounts = self::dayAccounts($db, $date);
            if (class_exists('CashLedger')) {
                $accounts = CashLedger::withoutBox($db, $accounts); // v73: müdür kasası muhasebeci sayımına girmez
            }
            if (!$accounts) {
                throw new \DomainException('Kapatılacak kasa/banka hesabı yok. Önce Finans Ayarları\'ndan hesap tanımlayın.');
            }
            $calc = self::closingLines($accounts, $counted);
            if ($requireDiffNote && $calc['diff'] > 0 && trim($note) === '') {
                throw new \DomainException('Sayılan tutar beklenenden farklı. Farkın açıklamasını yazın.');
            }
            $tin = 0.0;
            $tout = 0.0;
            foreach ($accounts as $a) {
                $tin  += $a['in'];
                $tout += $a['out'];
            }
            $db->prepare("INSERT INTO cash_closings (close_date, note, total_in, total_out, total_diff, closed_by, closed_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
               ->execute([$date, trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null, round($tin, 2), round($tout, 2), $calc['diff'], $userId]);
            $cid = (int) $db->lastInsertId();
            $ins = $db->prepare("INSERT INTO cash_closing_lines (closing_id, account_id, opening, total_in, total_out, expected, counted, difference) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($accounts as $aid => $a) {
                $l = $calc['lines'][$aid];
                $ins->execute([$cid, $aid, $a['opening'], $a['in'], $a['out'], $l['expected'], $l['counted'], $l['difference']]);
                if (abs($l['difference']) >= 0.005) {
                    self::addMovement($db, $aid, $date, $l['difference'] > 0 ? 'giris' : 'cikis', abs($l['difference']),
                        'kapanis_farki', $cid, null, 'Gün sonu sayım farkı' . (trim($note) !== '' ? ' · ' . trim($note) : ''), $userId, $cid);
                }
            }
            $db->commit();
            return ['id' => $cid, 'diff' => $calc['diff'], 'lines' => $calc['lines']];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Yalnız en son geçerli kapanışı yeniden açar; kapanış farkı hareketleri iptal edilir. @return array kapanış */
    public static function reopenDay(\PDO $db, int $closingId, string $reason, ?int $userId): array
    {
        $db->beginTransaction();
        try {
            $st = $db->query("SELECT * FROM cash_closings WHERE reopened_at IS NULL ORDER BY close_date DESC, id DESC LIMIT 1 FOR UPDATE");
            $last = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$last || (int) $last['id'] !== $closingId) {
                throw new \DomainException('Yalnızca en son kapatılan gün yeniden açılabilir.');
            }
            $db->prepare("UPDATE cash_closings SET reopened_at = NOW(), reopened_by = ?, reopen_reason = ? WHERE id = ?")
               ->execute([$userId, mb_substr($reason, 0, 500), $closingId]);
            $db->prepare("UPDATE cash_movements SET is_void = 1, voided_by = ?, voided_at = NOW(), void_reason = 'Gün yeniden açıldı' WHERE source_type = 'kapanis_farki' AND source_id = ? AND is_void = 0")
               ->execute([$userId, $closingId]);
            $db->commit();
            return $last;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    // ----------------------------------------------------------------
    // TAHSİLAT SORGULARI (pano ve raporlar için ortak)
    // ----------------------------------------------------------------

    /**
     * payments için ortak SQL parçaları. Eski ödemeler installment üzerinden, yeni (v2) ödemeler
     * kendi öğrenci/plan kolonlarıyla bağlanır; iptal edilenler (is_void) her zaman dışarıda kalır.
     * @return array{join:string,contract:string,student:string,active:string}
     */
    public static function paySql(\PDO $db, string $alias = 'p'): array
    {
        $v2 = false;
        $void = false;
        try {
            $v2   = SchemaCache::columnExists($db, 'payments', 'contract_id') && SchemaCache::columnExists($db, 'payments', 'student_id');
            $void = SchemaCache::columnExists($db, 'payments', 'is_void');
        } catch (\Throwable $e) {
        }
        return self::paySqlParts($alias, $v2, $void);
    }

    /** paySql'in saf hali (test edilebilir) */
    public static function paySqlParts(string $alias, bool $v2, bool $void): array
    {
        $i = $alias . '_i';
        return [
            'join'     => "LEFT JOIN installments {$i} ON {$i}.id = {$alias}.installment_id",
            'contract' => $v2 ? "COALESCE({$alias}.contract_id, {$i}.contract_id)" : "{$i}.contract_id",
            'student'  => $v2 ? "COALESCE({$alias}.student_id, {$i}.student_id)" : "{$i}.student_id",
            'active'   => $void ? "{$alias}.is_void = 0" : '1=1',
        ];
    }

    /** İptal olmayan geri ödemelerin toplamı (tarih aralığı ya da dönem) — tablo yoksa 0 */
    public static function refundTotal(\PDO $db, ?string $from, ?string $to, ?int $termId = null): float
    {
        try {
            if (!SchemaCache::tableExists($db, 'refunds')) {
                return 0.0;
            }
            $where = ['is_void = 0'];
            $args  = [];
            if ($from !== null) {
                $where[] = 'refund_date >= ?';
                $args[]  = $from;
            }
            if ($to !== null) {
                $where[] = 'refund_date <= ?';
                $args[]  = $to;
            }
            if ($termId !== null) {
                $where[] = 'contract_id IN (SELECT id FROM contracts WHERE term_id = ?)';
                $args[]  = $termId;
            }
            $st = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE " . implode(' AND ', $where));
            $st->execute($args);
            return (float) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    // ----------------------------------------------------------------
    // BORÇLULAR & TAHSİLATLAR
    // ----------------------------------------------------------------

    /**
     * Borçlular: seçili dönemde kalan borcu olan öğrenciler.
     * @param array{only_overdue?:bool,class_id?:int,search?:string} $f
     */
    public static function debtors(\PDO $db, ?int $termId, array $f = [], ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $where = ["c.status <> 'cancelled'"];
        $args  = [$today, $today];
        if ($termId) {
            $where[] = 'c.term_id = ?';
            $args[]  = $termId;
        }
        if (!empty($f['class_id'])) {
            $where[] = 'c.class_id = ?';
            $args[]  = (int) $f['class_id'];
        }
        if (!empty($f['search'])) {
            $like = '%' . addcslashes((string) $f['search'], '%_\\') . '%';
            $where[] = "(CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.phone LIKE ?)";
            $args[]  = $like;
            $args[]  = $like;
        }
        $hasAgreed = SchemaCache::columnExists($db, 'contracts', 'agreed_amount');
        $agreed    = $hasAgreed ? 'COALESCE(c.agreed_amount, c.net_amount)' : 'c.net_amount';
        $pa = self::paySql($db, 'p');
        $lastPay = "(SELECT MAX(p.payment_date) FROM payments p {$pa['join']} WHERE {$pa['active']} AND {$pa['contract']} = c.id)";
        $sql = "
            SELECT c.id AS contract_id, c.student_id, c.class_id, {$agreed} AS agreed,
                   CONCAT(u.first_name, ' ', u.last_name) AS student_name, u.phone,
                   cl.name AS class_name,
                   COALESCE(SUM(CASE WHEN i.status <> 'cancelled' THEN i.amount ELSE 0 END), 0) AS planned,
                   COALESCE(SUM(CASE WHEN i.status <> 'cancelled' THEN COALESCE(i.paid_amount, 0) ELSE 0 END), 0) AS paid,
                   COALESCE(SUM(CASE WHEN i.status <> 'cancelled' THEN GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) ELSE 0 END), 0) AS remaining,
                   COALESCE(SUM(CASE WHEN i.status <> 'cancelled' AND i.due_date < ? THEN GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) ELSE 0 END), 0) AS overdue,
                   MIN(CASE WHEN i.status <> 'cancelled' AND i.due_date < ? AND i.amount - COALESCE(i.paid_amount, 0) > 0.004 THEN i.due_date END) AS oldest_due,
                   {$lastPay} AS last_payment
            FROM contracts c
            JOIN users u ON u.id = c.student_id
            LEFT JOIN classes cl ON cl.id = c.class_id
            LEFT JOIN installments i ON i.contract_id = c.id
            WHERE " . implode(' AND ', $where) . "
            GROUP BY c.id
            HAVING remaining > 0.004" . (!empty($f['only_overdue']) ? ' AND overdue > 0.004' : '') . "
            ORDER BY overdue DESC, remaining DESC, student_name ASC";
        $st = $db->prepare($sql);
        $st->execute($args);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['overdue_days'] = $r['oldest_due'] ? max(0, (int) ((strtotime($today) - strtotime((string) $r['oldest_due'])) / 86400)) : 0;
        }
        unset($r);
        return $rows;
    }

    /** Borçlular toplamları */
    public static function debtorTotals(array $rows): array
    {
        $t = ['count' => count($rows), 'remaining' => 0.0, 'overdue' => 0.0, 'overdue_count' => 0];
        foreach ($rows as $r) {
            $t['remaining'] += (float) $r['remaining'];
            $t['overdue']   += (float) $r['overdue'];
            if ((float) $r['overdue'] > 0.004) {
                $t['overdue_count']++;
            }
        }
        $t['remaining'] = round($t['remaining'], 2);
        $t['overdue']   = round($t['overdue'], 2);
        return $t;
    }

    /**
     * Tahsilatlar: tarih aralığındaki ödemeler ve geri ödemeler (iptaller ayrıca işaretli).
     * @return array{rows:array,by_method:array,by_account:array,by_user:array,totals:array}
     */
    public static function collections(\PDO $db, string $from, string $to, array $f = []): array
    {
        $pa = self::paySql($db, 'p');
        $hasV2 = SchemaCache::columnExists($db, 'payments', 'payment_method_id');
        $methodName = $hasV2 ? 'pm.name' : 'NULL';
        $accName    = $hasV2 ? 'ca.name' : 'NULL';
        $joins = $hasV2 ? "LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id LEFT JOIN cash_accounts ca ON ca.id = p.cash_account_id" : '';
        $voidCol = SchemaCache::columnExists($db, 'payments', 'is_void') ? 'p.is_void' : '0';
        $where = ['p.payment_date BETWEEN ? AND ?'];
        $args  = [$from, $to];
        if (!empty($f['account_id']) && $hasV2) {
            $where[] = 'p.cash_account_id = ?';
            $args[]  = (int) $f['account_id'];
        }
        $st = $db->prepare("
            SELECT 'odeme' AS kind, p.id, p.payment_date AS tarih, p.created_at AS olusturma, p.amount_paid AS amount, {$voidCol} AS is_void,
                   COALESCE(p.receipt_number, p.receipt_no) AS receipt, p.payment_method AS legacy_method,
                   {$methodName} AS method_name, {$accName} AS account_name,
                   {$pa['student']} AS student_id,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name
            FROM payments p
            {$pa['join']}
            {$joins}
            LEFT JOIN users s ON s.id = {$pa['student']}
            LEFT JOIN users u ON u.id = p.collected_by
            WHERE " . implode(' AND ', $where) . "
            ORDER BY p.payment_date DESC, p.id DESC
        ");
        $st->execute($args);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);

        if (SchemaCache::tableExists($db, 'refunds')) {
            $rw = ['r.refund_date BETWEEN ? AND ?'];
            $ra = [$from, $to];
            if (!empty($f['account_id'])) {
                $rw[] = 'r.cash_account_id = ?';
                $ra[] = (int) $f['account_id'];
            }
            $st = $db->prepare("
                SELECT 'iade' AS kind, r.id, r.refund_date AS tarih, r.created_at AS olusturma, r.amount, r.is_void,
                       r.receipt_number AS receipt, NULL AS legacy_method,
                       pm.name AS method_name, ca.name AS account_name, r.student_id,
                       CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                       CONCAT(u.first_name, ' ', u.last_name) AS user_name
                FROM refunds r
                LEFT JOIN payment_methods pm ON pm.id = r.payment_method_id
                LEFT JOIN cash_accounts ca ON ca.id = r.cash_account_id
                LEFT JOIN users s ON s.id = r.student_id
                LEFT JOIN users u ON u.id = r.created_by
                WHERE " . implode(' AND ', $rw) . "
                ORDER BY r.refund_date DESC, r.id DESC
            ");
            $st->execute($ra);
            $rows = array_merge($rows, $st->fetchAll(\PDO::FETCH_ASSOC));
            usort($rows, static fn(array $a, array $b): int => [$b['tarih'], $b['olusturma'] ?? '', $b['id']] <=> [$a['tarih'], $a['olusturma'] ?? '', $a['id']]);
        }

        foreach ($rows as &$r) {
            if (($r['method_name'] ?? null) === null || $r['method_name'] === '') {
                $r['method_name'] = class_exists('FinanceHelper') ? FinanceHelper::paymentMethodLabel($r['legacy_method'] ?? null) : (string) ($r['legacy_method'] ?? '');
            }
        }
        unset($r);
        return ['rows' => $rows] + self::collectionTotals($rows);
    }

    /** Tahsilat alt toplamları (iptaller hariç; iade eksi yazılır) — saf */
    public static function collectionTotals(array $rows): array
    {
        $by = ['by_method' => [], 'by_account' => [], 'by_user' => []];
        $t  = ['in' => 0.0, 'out' => 0.0, 'net' => 0.0, 'count' => 0, 'void_count' => 0];
        foreach ($rows as $r) {
            if ((int) ($r['is_void'] ?? 0) === 1) {
                $t['void_count']++;
                continue;
            }
            $amt = round((float) $r['amount'], 2);
            $sig = ($r['kind'] ?? 'odeme') === 'iade' ? -$amt : $amt;
            if ($sig >= 0) {
                $t['in'] += $amt;
            } else {
                $t['out'] += $amt;
            }
            $t['count']++;
            foreach (['by_method' => 'method_name', 'by_account' => 'account_name', 'by_user' => 'user_name'] as $k => $col) {
                $name = trim((string) ($r[$col] ?? '')) ?: '—';
                $by[$k][$name] = round(($by[$k][$name] ?? 0) + $sig, 2);
            }
        }
        foreach ($by as $k => $v) {
            arsort($v);
            $by[$k] = $v;
        }
        $t['in']  = round($t['in'], 2);
        $t['out'] = round($t['out'], 2);
        $t['net'] = round($t['in'] - $t['out'], 2);
        return $by + ['totals' => $t];
    }
}
