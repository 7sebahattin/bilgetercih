<?php
/**
 * FinancePayments — Finans v2, Aşama 5b: ödemeler, avans, geri ödeme (iade), iptal, kaydı kapatma,
 * makbuz verisi ve hesap ekstresi.
 *
 * Kurallar (tasarım dokümanı):
 * - Bir ödeme birden çok satıra dağılır (payment_allocations); doğruluk kaynağı dağıtımdır,
 *   installments.paid_amount yalnızca hızlı okuma içindir ve syncInstallments() ile yeniden hesaplanır.
 * - Fazla ödeme avans olarak kalır (dağıtılmamış ödeme − aktif iadeler) ve ilk açık satıra applyCredit() ile düşülür.
 * - Hiçbir finans kaydı silinmez: ödeme ve iade «iptal» edilir (is_void), kasada ters hareket yazılır.
 * - Ödeme, dağıtım, kasa hareketi ve makbuz numarası tek veritabanı işleminde yazılır.
 * - Tutarlar tam liradır (kolonlar DECIMAL(12,2)).
 *
 * Şema finance_v2 migrasyon kartıyla gelir (FinanceV2::apply → applySchema). Kart yeniden çalıştırılana
 * kadar ready() false döner ve öğrenci kartında ödeme bölümü yerine kart uyarısı görünür.
 */
require_once __DIR__ . '/ReceiptService.php';

class FinancePayments
{
    /** Kayıt kapatma, iade ve iptal gerekçesi için en az karakter */
    public const MIN_REASON = 3;

    /** Bir ödemede en çok tutar (yanlış yazımı yakalamak için) */
    public const MAX_AMOUNT = 100000000;

    private static ?bool $ready = null;

    // ----------------------------------------------------------------
    // ŞEMA
    // ----------------------------------------------------------------

    /** @return array<string,string> payments tablosuna eklenen kolonlar */
    public static function paymentColumns(): array
    {
        return [
            'student_id'        => 'INT UNSIGNED NULL DEFAULT NULL',
            'contract_id'       => 'INT UNSIGNED NULL DEFAULT NULL',
            'payment_method_id' => 'INT UNSIGNED NULL DEFAULT NULL',
            'cash_account_id'   => 'INT UNSIGNED NULL DEFAULT NULL',
            'payer_name'        => 'VARCHAR(120) NULL DEFAULT NULL',
            'balance_after'     => 'DECIMAL(12,2) NULL DEFAULT NULL',
            'is_void'           => 'TINYINT(1) NOT NULL DEFAULT 0',
            'void_reason'       => 'VARCHAR(500) NULL DEFAULT NULL',
            'voided_by'         => 'INT UNSIGNED NULL DEFAULT NULL',
            'voided_at'         => 'DATETIME NULL DEFAULT NULL',
        ];
    }

    /** @return array<string,string> contracts tablosuna eklenen kapanış kolonları */
    public static function contractColumns(): array
    {
        return [
            'closed_at'    => 'DATETIME NULL DEFAULT NULL',
            'closed_by'    => 'INT UNSIGNED NULL DEFAULT NULL',
            'close_reason' => 'VARCHAR(500) NULL DEFAULT NULL',
        ];
    }

    public const TABLES = ['payment_allocations', 'refunds', 'cash_movements', 'finance_share_logs', 'receipt_sequences'];

    /** Eksik 5b şema parçaları (boşsa hazır). */
    public static function missing(\PDO $db): array
    {
        $missing = [];
        foreach (self::TABLES as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                $missing[] = $t . ' tablosu';
            }
        }
        if (SchemaCache::tableExists($db, 'payments')) {
            foreach (self::paymentColumns() as $col => $_) {
                if (!SchemaCache::columnExists($db, 'payments', $col)) {
                    $missing[] = 'payments.' . $col;
                }
            }
            $info = self::columnInfo($db, 'payments', 'installment_id');
            if ($info && $info['IS_NULLABLE'] !== 'YES') {
                $missing[] = 'payments.installment_id boş bırakılabilir olmalı';
            }
            $info = self::columnInfo($db, 'payments', 'payment_method');
            if ($info && strtolower((string) $info['DATA_TYPE']) === 'enum') {
                $missing[] = 'payments.payment_method VARCHAR olmalı';
            }
        } else {
            $missing[] = 'payments tablosu';
        }
        if (SchemaCache::tableExists($db, 'contracts')) {
            foreach (self::contractColumns() as $col => $_) {
                if (!SchemaCache::columnExists($db, 'contracts', $col)) {
                    $missing[] = 'contracts.' . $col;
                }
            }
        }
        return $missing;
    }

    /** 5a hazır ve 5b şeması tamam mı? (istek içi önbellekli) */
    public static function ready(\PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = FinanceV2::ready($db) && self::missing($db) === [];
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

    private static function columnInfo(\PDO $db, string $table, string $col): ?array
    {
        try {
            $st = $db->prepare("
                SELECT DATA_TYPE, COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
            ");
            $st->execute([$table, $col]);
            $r = $st->fetch(\PDO::FETCH_ASSOC);
            return $r ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 5b şemasını kurar (idempotent, veri silmez). FinanceV2::apply() içinden çağrılır.
     * @return string[] yapılanlar
     */
    public static function applySchema(\PDO $db): array
    {
        $actions = [];
        if (!SchemaCache::tableExists($db, 'payments')) {
            throw new \RuntimeException('payments tablosu bulunamadı; ödeme bölümü kurulamaz.');
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS receipt_sequences (
                month_key VARCHAR(7) NOT NULL PRIMARY KEY,
                last_seq  INT UNSIGNED NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS payment_allocations (
                id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                payment_id     INT UNSIGNED NOT NULL,
                installment_id INT UNSIGNED NOT NULL,
                amount         DECIMAL(12,2) NOT NULL,
                source         VARCHAR(10) NOT NULL DEFAULT 'odeme',
                created_at     DATETIME NOT NULL,
                KEY idx_palloc_payment (payment_id),
                KEY idx_palloc_installment (installment_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'payment_allocations';

        $db->exec("
            CREATE TABLE IF NOT EXISTS refunds (
                id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                student_id        INT UNSIGNED NOT NULL,
                contract_id       INT UNSIGNED NULL DEFAULT NULL,
                term_id           INT UNSIGNED NULL DEFAULT NULL,
                amount            DECIMAL(12,2) NOT NULL,
                refund_date       DATE NOT NULL,
                payment_method_id INT UNSIGNED NULL DEFAULT NULL,
                cash_account_id   INT UNSIGNED NULL DEFAULT NULL,
                reason            VARCHAR(500) NULL DEFAULT NULL,
                receipt_number    VARCHAR(30) NULL DEFAULT NULL,
                is_close          TINYINT(1) NOT NULL DEFAULT 0,
                created_by        INT UNSIGNED NULL DEFAULT NULL,
                created_at        DATETIME NOT NULL,
                is_void           TINYINT(1) NOT NULL DEFAULT 0,
                void_reason       VARCHAR(500) NULL DEFAULT NULL,
                voided_by         INT UNSIGNED NULL DEFAULT NULL,
                voided_at         DATETIME NULL DEFAULT NULL,
                KEY idx_refunds_contract (contract_id),
                KEY idx_refunds_student (student_id),
                KEY idx_refunds_date (refund_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'refunds';

        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_movements (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                account_id    INT UNSIGNED NOT NULL,
                movement_date DATE NOT NULL,
                direction     VARCHAR(5) NOT NULL,
                amount        DECIMAL(12,2) NOT NULL,
                source_type   VARCHAR(20) NOT NULL,
                source_id     INT UNSIGNED NULL DEFAULT NULL,
                student_id    INT UNSIGNED NULL DEFAULT NULL,
                description   VARCHAR(255) NULL DEFAULT NULL,
                created_by    INT UNSIGNED NULL DEFAULT NULL,
                created_at    DATETIME NOT NULL,
                is_void       TINYINT(1) NOT NULL DEFAULT 0,
                voided_by     INT UNSIGNED NULL DEFAULT NULL,
                voided_at     DATETIME NULL DEFAULT NULL,
                KEY idx_cashmov_account_date (account_id, movement_date),
                KEY idx_cashmov_source (source_type, source_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'cash_movements';

        $db->exec("
            CREATE TABLE IF NOT EXISTS finance_share_logs (
                id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                student_id INT UNSIGNED NOT NULL,
                kind       VARCHAR(10) NOT NULL,
                ref_id     INT UNSIGNED NOT NULL,
                channel    VARCHAR(20) NOT NULL,
                phone      VARCHAR(20) NULL DEFAULT NULL,
                shared_by  INT UNSIGNED NULL DEFAULT NULL,
                shared_at  DATETIME NOT NULL,
                KEY idx_fshare_ref (kind, ref_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'finance_share_logs';

        $added = [];
        foreach (self::paymentColumns() as $col => $ddl) {
            if (!SchemaCache::columnExists($db, 'payments', $col)) {
                $db->exec("ALTER TABLE payments ADD COLUMN `{$col}` {$ddl}");
                $added[] = 'payments.' . $col;
            }
        }
        foreach (self::contractColumns() as $col => $ddl) {
            if (!SchemaCache::columnExists($db, 'contracts', $col)) {
                $db->exec("ALTER TABLE contracts ADD COLUMN `{$col}` {$ddl}");
                $added[] = 'contracts.' . $col;
            }
        }
        if ($added) {
            $actions[] = 'kolonlar: ' . implode(', ', $added);
        }
        foreach ([['idx_payments_contract', 'contract_id'], ['idx_payments_student', 'student_id']] as [$idx, $col]) {
            try {
                $st = $db->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND INDEX_NAME = ?");
                $st->execute([$idx]);
                if ((int) $st->fetchColumn() === 0) {
                    $db->exec("ALTER TABLE payments ADD INDEX `{$idx}` (`{$col}`)");
                }
            } catch (\Throwable $e) {
                // index eklenemezse okuma yavaşlar, işlev bozulmaz
            }
        }

        // Yeni ödemeler satıra değil plana bağlıdır: installment_id boş kalabilmeli (tip korunur).
        $info = self::columnInfo($db, 'payments', 'installment_id');
        if ($info && $info['IS_NULLABLE'] !== 'YES') {
            $db->exec("ALTER TABLE payments MODIFY `installment_id` " . $info['COLUMN_TYPE'] . " NULL DEFAULT NULL");
            $actions[] = 'payments.installment_id NULL';
        }
        // Tanımlanabilir yöntemler için payment_method ENUM ise VARCHAR'a çevrilir (değerler korunur).
        $info = self::columnInfo($db, 'payments', 'payment_method');
        if ($info && strtolower((string) $info['DATA_TYPE']) === 'enum') {
            $db->exec("ALTER TABLE payments MODIFY `payment_method` VARCHAR(20) " . ($info['IS_NULLABLE'] === 'YES' ? 'NULL' : "NOT NULL DEFAULT 'nakit'"));
            $actions[] = 'payments.payment_method VARCHAR(20)';
        }

        SchemaCache::forget();

        // Eski ekrandan v2 plan satırlarına alınmış ödemeler varsa dağıtım kaydına çevrilir (tekrar çalıştırılabilir).
        $n = $db->exec("
            INSERT INTO payment_allocations (payment_id, installment_id, amount, source, created_at)
            SELECT p.id, p.installment_id, p.amount_paid, 'odeme', NOW()
            FROM payments p
            JOIN installments i ON i.id = p.installment_id
            JOIN contracts c ON c.id = i.contract_id AND c.plan_status IS NOT NULL
            WHERE NOT EXISTS (SELECT 1 FROM payment_allocations a WHERE a.payment_id = p.id)
        ");
        $db->exec("
            UPDATE payments p
            JOIN installments i ON i.id = p.installment_id
            JOIN contracts c ON c.id = i.contract_id AND c.plan_status IS NOT NULL
            SET p.contract_id = c.id, p.student_id = c.student_id
            WHERE p.contract_id IS NULL
        ");
        if ($n) {
            $actions[] = $n . ' eski ödeme dağıtıma çevrildi';
        }

        self::resetCache();
        return $actions;
    }

    // ----------------------------------------------------------------
    // SAF HESAPLAR (test edilebilir)
    // ----------------------------------------------------------------

    /**
     * Ödemeyi açık satırlara dağıtır.
     * Otomatik: en eski vadeli açık satırdan başlar ($open sırası korunur). Elle: satır id => tutar.
     * Kalan borçtan fazlası avans olur.
     *
     * @param array<int,array{id:int,remaining:int}> $open açık satırlar (sıralı)
     * @param array<int,int|string>|null $manual
     * @return array{ok:bool,error?:string,allocs?:array<int,int>,credit?:int}
     */
    public static function allocate(int $amount, array $open, ?array $manual = null): array
    {
        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'Tutar sıfırdan büyük olmalı.'];
        }
        $allocs = [];
        if ($manual === null) {
            $left = $amount;
            foreach ($open as $r) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, max(0, (int) $r['remaining']));
                if ($take > 0) {
                    $allocs[(int) $r['id']] = $take;
                    $left -= $take;
                }
            }
            return ['ok' => true, 'allocs' => $allocs, 'credit' => $left];
        }

        $byId = [];
        foreach ($open as $r) {
            $byId[(int) $r['id']] = (int) $r['remaining'];
        }
        $sum = 0;
        foreach ($manual as $id => $v) {
            $v = FinanceV2::parseLira($v);
            if ($v === 0) {
                continue;
            }
            $id = (int) $id;
            if ($v < 0) {
                return ['ok' => false, 'error' => 'Dağıtım tutarları eksi olamaz.'];
            }
            if (!isset($byId[$id])) {
                return ['ok' => false, 'error' => 'Dağıtımda bu plana ait olmayan ya da kapanmış bir satır var.'];
            }
            if ($v > $byId[$id]) {
                return ['ok' => false, 'error' => 'Bir satıra kalan tutarından (' . FinanceV2::money($byId[$id]) . ') fazla dağıtılamaz.'];
            }
            $sum += $v;
        }
        if ($sum > $amount) {
            return ['ok' => false, 'error' => 'Dağıtılan toplam (' . FinanceV2::money($sum) . ') ödeme tutarını aşıyor.'];
        }
        // Plan sırasını koru
        foreach ($open as $r) {
            $id = (int) $r['id'];
            $v  = isset($manual[$id]) ? FinanceV2::parseLira($manual[$id]) : 0;
            if ($v > 0) {
                $allocs[$id] = $v;
            }
        }
        return ['ok' => true, 'allocs' => $allocs, 'credit' => $amount - $sum];
    }

    /**
     * Hesap ekstresi: borç (peşinat/taksit, iade), alacak (ödeme), yürüyen bakiye.
     * Bakiye > 0: öğrencinin borcu; < 0: avans.
     *
     * @param array<int,array{date:string,type:string,label:string,debit:float,credit:float}> $entries
     * @return array{rows:array<int,array>,debit:float,credit:float,balance:float}
     */
    public static function buildStatement(array $entries): array
    {
        $order = ['borc' => 0, 'odeme' => 1, 'iade' => 2];
        $i = 0;
        foreach ($entries as &$e) {
            $e['_i'] = $i++;
        }
        unset($e);
        usort($entries, static fn(array $a, array $b): int =>
            [$a['date'], $order[$a['type']] ?? 9, $a['created'] ?? '', $a['_i']] <=> [$b['date'], $order[$b['type']] ?? 9, $b['created'] ?? '', $b['_i']]);
        $bal = 0.0;
        $td  = 0.0;
        $tc  = 0.0;
        foreach ($entries as &$e) {
            unset($e['_i']);
            $bal += (float) $e['debit'] - (float) $e['credit'];
            $td  += (float) $e['debit'];
            $tc  += (float) $e['credit'];
            $e['balance'] = round($bal, 2);
        }
        unset($e);
        return ['rows' => $entries, 'debit' => round($td, 2), 'credit' => round($tc, 2), 'balance' => round($bal, 2)];
    }

    /** Türkçe tutar yazısı (tam lira): 12500 → "On iki bin beş yüz Türk Lirası" */
    public static function amountToWords(float|int $amount): string
    {
        $ones = ['', 'bir', 'iki', 'üç', 'dört', 'beş', 'altı', 'yedi', 'sekiz', 'dokuz'];
        $tens = ['', 'on', 'yirmi', 'otuz', 'kırk', 'elli', 'altmış', 'yetmiş', 'seksen', 'doksan'];
        $bigs = ['', 'bin', 'milyon', 'milyar'];
        $g3 = static function (int $n) use ($ones, $tens): string {
            $p = [];
            if ($n >= 100) {
                $h = intdiv($n, 100);
                $p[] = ($h > 1 ? $ones[$h] . ' ' : '') . 'yüz';
                $n %= 100;
            }
            if ($n >= 10) {
                $p[] = $tens[intdiv($n, 10)];
                $n %= 10;
            }
            if ($n > 0) {
                $p[] = $ones[$n];
            }
            return implode(' ', $p);
        };
        $int = (int) round(abs((float) $amount));
        if ($int === 0) {
            $words = 'sıfır';
        } else {
            $parts = [];
            $idx = 0;
            while ($int > 0) {
                $grp = $int % 1000;
                if ($grp > 0) {
                    $txt = ($idx === 1 && $grp === 1) ? '' : $g3($grp);
                    $parts[] = trim($txt . ($bigs[$idx] !== '' ? ' ' . $bigs[$idx] : ''));
                }
                $int = intdiv($int, 1000);
                $idx++;
            }
            $words = implode(' ', array_reverse($parts));
        }
        $first = mb_substr($words, 0, 1);
        $first = $first === 'i' ? 'İ' : ($first === 'ı' ? 'I' : mb_strtoupper($first));
        return $first . mb_substr($words, 1) . ' Türk Lirası';
    }

    /** Makbuz no: MKB-202612-00012 → iade için IAD-202612-00012 (aynı sayaç). */
    public static function refundNumber(string $mkb): string
    {
        return preg_replace('/^MKB-/', 'IAD-', $mkb) ?? $mkb;
    }

    /** Ödemenin dağıtım özetini okunur yazar: "Peşinat (30.000 ₺), 1. Taksit (1.000 ₺)" */
    public static function allocationText(string $packed): string
    {
        if ($packed === '') {
            return '';
        }
        // Aynı satıra düşen parçalar (ödeme, avans, iade geri alımı) tek tutarda toplanır; sıfırlanan satır yazılmaz.
        $sums = [];
        foreach (explode('|', $packed) as $item) {
            $p = explode(':', $item);
            if (count($p) < 3) {
                continue;
            }
            $key = $p[0] . ':' . (int) $p[1];
            $sums[$key] = ($sums[$key] ?? 0.0) + (float) $p[2];
        }
        $out = [];
        foreach ($sums as $key => $amt) {
            if ($amt <= 0.004) {
                continue;
            }
            [$kind, $no] = explode(':', $key);
            $out[] = FinanceV2::rowLabel($kind, (int) $no) . ' (' . FinanceV2::money($amt) . ')';
        }
        return implode(', ', $out);
    }

    /** Türkçe BÜYÜK HARF (i→İ, ı→I); serbest metin alanları için. */
    public static function upper(string $s): string
    {
        return mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $s), 'UTF-8');
    }

    /** Telefonu wa.me biçimine çevirir (905XXXXXXXXX); geçersizse null. */
    public static function waPhone(?string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $raw) ?? '';
        if (strlen($d) === 10 && $d[0] === '5') {
            $d = '90' . $d;
        } elseif (strlen($d) === 11 && str_starts_with($d, '05')) {
            $d = '9' . $d;
        } elseif (strlen($d) === 14 && str_starts_with($d, '0090')) {
            $d = substr($d, 2);
        }
        return preg_match('/^905\d{9}$/', $d) ? $d : null;
    }

    // ----------------------------------------------------------------
    // OKUMA
    // ----------------------------------------------------------------

    /** Aktif ödemelere ait dağıtım toplamı (satır bazında) için SQL parçası */
    private static function allocSumSql(): string
    {
        return "SELECT a.installment_id, SUM(a.amount) AS s
                FROM payment_allocations a
                JOIN payments p ON p.id = a.payment_id AND p.is_void = 0
                GROUP BY a.installment_id";
    }

    /**
     * Açık satırlar (iptal değil, kalanı > 0), dağıtım sırasıyla: en eski vade, aynı vadede peşinat önce.
     * @return array<int,array{id:int,remaining:int,kind:string,installment_no:int,due_date:string,amount:int}>
     */
    public static function openRows(\PDO $db, int $contractId): array
    {
        $st = $db->prepare("
            SELECT i.id, i.kind, i.installment_no, i.due_date, i.amount, COALESCE(x.s, 0) AS paid
            FROM installments i
            LEFT JOIN (" . self::allocSumSql() . ") x ON x.installment_id = i.id
            WHERE i.contract_id = ? AND i.status <> 'cancelled'
            ORDER BY i.due_date ASC, (i.kind = 'pesinat') DESC, i.installment_no ASC, i.id ASC
        ");
        $st->execute([$contractId]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $rem = (int) round((float) $r['amount'] - (float) $r['paid']);
            if ($rem > 0) {
                $out[] = [
                    'id'             => (int) $r['id'],
                    'remaining'      => $rem,
                    'kind'           => (string) $r['kind'],
                    'installment_no' => (int) $r['installment_no'],
                    'due_date'       => (string) $r['due_date'],
                    'amount'         => (int) round((float) $r['amount']),
                ];
            }
        }
        return $out;
    }

    /** @return array{received:float,allocated:float,refunded:float,credit:float} */
    public static function totals(\PDO $db, int $contractId): array
    {
        $st = $db->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM payments WHERE contract_id = ? AND is_void = 0");
        $st->execute([$contractId]);
        $received = (float) $st->fetchColumn();

        $st = $db->prepare("
            SELECT COALESCE(SUM(a.amount), 0) FROM payment_allocations a
            JOIN payments p ON p.id = a.payment_id AND p.is_void = 0
            WHERE p.contract_id = ?
        ");
        $st->execute([$contractId]);
        $allocated = (float) $st->fetchColumn();

        $st = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE contract_id = ? AND is_void = 0");
        $st->execute([$contractId]);
        $refunded = (float) $st->fetchColumn();

        return [
            'received'  => round($received, 2),
            'allocated' => round($allocated, 2),
            'refunded'  => round($refunded, 2),
            'credit'    => round(max(0.0, $received - $allocated - $refunded), 2),
        ];
    }

    /** Planın ödemeleri (iptal edilenler dahil), dağıtım özetiyle. */
    public static function paymentsFor(\PDO $db, int $contractId): array
    {
        $st = $db->prepare("
            SELECT p.*, pm.name AS method_name, ca.name AS account_name,
                   CONCAT(COALESCE(cu.first_name, ''), ' ', COALESCE(cu.last_name, '')) AS collector_name,
                   (SELECT GROUP_CONCAT(CONCAT(i.kind, ':', i.installment_no, ':', a.amount)
                                        ORDER BY i.due_date, i.installment_no SEPARATOR '|')
                    FROM payment_allocations a JOIN installments i ON i.id = a.installment_id
                    WHERE a.payment_id = p.id) AS alloc_packed,
                   (SELECT COALESCE(SUM(a2.amount), 0) FROM payment_allocations a2 WHERE a2.payment_id = p.id) AS allocated
            FROM payments p
            LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id
            LEFT JOIN cash_accounts ca ON ca.id = p.cash_account_id
            LEFT JOIN users cu ON cu.id = p.collected_by
            WHERE p.contract_id = ?
            ORDER BY p.payment_date DESC, p.id DESC
        ");
        $st->execute([$contractId]);
        return $st->fetchAll();
    }

    public static function refundsFor(\PDO $db, int $contractId): array
    {
        $st = $db->prepare("
            SELECT r.*, pm.name AS method_name, ca.name AS account_name,
                   CONCAT(COALESCE(cu.first_name, ''), ' ', COALESCE(cu.last_name, '')) AS collector_name
            FROM refunds r
            LEFT JOIN payment_methods pm ON pm.id = r.payment_method_id
            LEFT JOIN cash_accounts ca ON ca.id = r.cash_account_id
            LEFT JOIN users cu ON cu.id = r.created_by
            WHERE r.contract_id = ?
            ORDER BY r.refund_date DESC, r.id DESC
        ");
        $st->execute([$contractId]);
        return $st->fetchAll();
    }

    /**
     * Ödemeler + iadeler tek listede (en yeni önce).
     * @return array<int,array<string,mixed>>
     */
    public static function ledger(array $payments, array $refunds, ?float $credit = null): array
    {
        $out = [];
        // v30: ödeme başına avans rozeti planın gerçek avansını (alınan − dağıtılan − iade) aşamaz
        $creditLeft = $credit;
        foreach ($payments as $p) {
            $free = max(0.0, (float) $p['amount_paid'] - (float) ($p['allocated'] ?? 0));
            if ($creditLeft !== null && (int) ($p['is_void'] ?? 0) !== 1) {
                $free = min($free, max(0.0, $creditLeft));
                $creditLeft -= $free;
            }
            $out[] = [
                'kind'      => 'odeme',
                'id'        => (int) $p['id'],
                'date'      => (string) $p['payment_date'],
                'created'   => (string) ($p['created_at'] ?? ''),
                'number'    => (string) ($p['receipt_number'] ?: $p['receipt_no']),
                'amount'    => (float) $p['amount_paid'],
                'method'    => (string) ($p['method_name'] ?? $p['payment_method'] ?? ''),
                'account'   => (string) ($p['account_name'] ?? ''),
                'by'        => trim((string) ($p['collector_name'] ?? '')),
                'rows'      => self::allocationText((string) ($p['alloc_packed'] ?? '')),
                'avans'     => $free,
                'void'      => (int) ($p['is_void'] ?? 0) === 1,
                'reason'    => (string) ($p['void_reason'] ?? ''),
                'voided'    => (string) ($p['voided_at'] ?? ''),
                'note'      => (string) ($p['notes'] ?? ''),
            ];
        }
        foreach ($refunds as $r) {
            $out[] = [
                'kind'    => 'iade',
                'id'      => (int) $r['id'],
                'date'    => (string) $r['refund_date'],
                'created' => (string) ($r['created_at'] ?? ''),
                'number'  => (string) ($r['receipt_number'] ?? ''),
                'amount'  => (float) $r['amount'],
                'method'  => (string) ($r['method_name'] ?? ''),
                'account' => (string) ($r['account_name'] ?? ''),
                'by'      => trim((string) ($r['collector_name'] ?? '')),
                'rows'    => (int) ($r['is_close'] ?? 0) === 1 ? 'Kayıt kapatma iadesi' : '',
                'avans'   => 0.0,
                'void'    => (int) ($r['is_void'] ?? 0) === 1,
                'reason'  => (string) ($r['void_reason'] ?: $r['reason']),
                'voided'  => (string) ($r['voided_at'] ?? ''),
                'note'    => (string) ($r['reason'] ?? ''),
            ];
        }
        usort($out, static fn(array $a, array $b): int => [$b['date'], $b['created'], $b['id']] <=> [$a['date'], $a['created'], $a['id']]);
        return $out;
    }

    // ----------------------------------------------------------------
    // YAZMA (her biri tek işlem; çağıran yetki ve CSRF'i denetler)
    // ----------------------------------------------------------------

    /** Satırların ödenen/kalan/durum alanlarını aktif dağıtımlardan yeniden hesaplar. */
    public static function syncInstallments(\PDO $db, int $contractId): void
    {
        $db->prepare("
            UPDATE installments i
            LEFT JOIN (" . self::allocSumSql() . ") x ON x.installment_id = i.id
            SET i.paid_amount = COALESCE(x.s, 0),
                i.remaining_amount = GREATEST(0, i.amount - COALESCE(x.s, 0)),
                i.status = CASE
                    WHEN i.status = 'cancelled' THEN 'cancelled'
                    WHEN COALESCE(x.s, 0) >= i.amount - 0.004 THEN 'paid'
                    WHEN i.due_date < CURDATE() THEN 'overdue'
                    WHEN COALESCE(x.s, 0) > 0 THEN 'partial'
                    ELSE 'pending' END
            WHERE i.contract_id = ?
        ")->execute([$contractId]);
    }

    /**
     * Avansı (dağıtılmamış ödeme − iadeler) ilk açık satırlardan düşer. Kapalı planda çalışmaz.
     * @return int uygulanan tutar
     */
    public static function applyCredit(\PDO $db, int $contractId): int
    {
        $st = $db->prepare("SELECT plan_status FROM contracts WHERE id = ?");
        $st->execute([$contractId]);
        if ((string) $st->fetchColumn() === 'kapali') {
            return 0;
        }
        $t = self::totals($db, $contractId);
        $budget = (int) floor($t['credit'] + 0.004);
        if ($budget <= 0) {
            return 0;
        }
        $open = self::openRows($db, $contractId);
        if (!$open) {
            return 0;
        }
        $st = $db->prepare("
            SELECT p.id, p.amount_paid - COALESCE((SELECT SUM(a.amount) FROM payment_allocations a WHERE a.payment_id = p.id), 0) AS free
            FROM payments p
            WHERE p.contract_id = ? AND p.is_void = 0
            ORDER BY p.payment_date ASC, p.id ASC
        ");
        $st->execute([$contractId]);
        $ins = $db->prepare("INSERT INTO payment_allocations (payment_id, installment_id, amount, source, created_at) VALUES (?, ?, ?, 'avans', NOW())");
        $applied = 0;
        foreach ($st->fetchAll() as $p) {
            $free = min((int) floor((float) $p['free'] + 0.004), $budget - $applied);
            if ($free <= 0) {
                continue;
            }
            $res = self::allocate($free, $open);
            foreach ($res['allocs'] as $iid => $amt) {
                $ins->execute([(int) $p['id'], $iid, $amt]);
                $applied += $amt;
                foreach ($open as $k => $o) {
                    if ($o['id'] === $iid) {
                        $open[$k]['remaining'] -= $amt;
                    }
                }
            }
            $open = array_values(array_filter($open, static fn(array $o): bool => $o['remaining'] > 0));
            if (!$open || $applied >= $budget) {
                break;
            }
        }
        if ($applied > 0) {
            self::syncInstallments($db, $contractId);
        }
        return $applied;
    }

    /** Avansı uygular ve satırları eşitler (plan düzenlemesinden sonra çağrılır). */
    public static function refresh(\PDO $db, int $contractId): void
    {
        self::syncInstallments($db, $contractId);
        self::releaseForRefunds($db, $contractId);
        self::applyCredit($db, $contractId);
    }

    /**
     * v30: Aktif iadeler avanstan (dağıtılmamış ödeme) fazlaysa fark, en son vadeli ödenmiş satırlardan
     * geri alınır; satır yeniden borç olur. Kayıt silinmez: ödemeye bağlı eksi tutarlı «iade» dağıtım satırı
     * yazılır (makbuz ilk dağıtımı göstermeye devam eder). İade iptal edilirse applyCredit tutarı yeniden düşer.
     * @return int geri alınan tutar
     */
    public static function releaseForRefunds(\PDO $db, int $contractId): int
    {
        $t = self::totals($db, $contractId);
        $deficit = (int) round($t['allocated'] + $t['refunded'] - $t['received']);
        if ($deficit <= 0) {
            return 0;
        }
        $st = $db->prepare("
            SELECT a.payment_id, a.installment_id, SUM(a.amount) AS s
            FROM payment_allocations a
            JOIN payments p ON p.id = a.payment_id AND p.is_void = 0
            JOIN installments i ON i.id = a.installment_id
            WHERE p.contract_id = ?
            GROUP BY a.payment_id, a.installment_id, i.due_date, i.installment_no
            HAVING SUM(a.amount) > 0.004
            ORDER BY i.due_date DESC, i.installment_no DESC, a.payment_id DESC
        ");
        $st->execute([$contractId]);
        $ins = $db->prepare("INSERT INTO payment_allocations (payment_id, installment_id, amount, source, created_at) VALUES (?, ?, ?, 'iade', NOW())");
        $released = 0;
        foreach ($st->fetchAll() as $r) {
            $take = min($deficit - $released, (int) floor((float) $r['s'] + 0.004));
            if ($take <= 0) {
                continue;
            }
            $ins->execute([(int) $r['payment_id'], (int) $r['installment_id'], -$take]);
            $released += $take;
            if ($released >= $deficit) {
                break;
            }
        }
        if ($released > 0) {
            self::syncInstallments($db, $contractId);
        }
        return $released;
    }

    private static function lockContract(\PDO $db, int $contractId): array
    {
        $st = $db->prepare("SELECT * FROM contracts WHERE id = ? FOR UPDATE");
        $st->execute([$contractId]);
        $c = $st->fetch();
        if (!$c) {
            throw new \RuntimeException('Ücret planı bulunamadı.');
        }
        return $c;
    }

    private static function cashMove(\PDO $db, int $accountId, string $date, string $dir, float $amount, string $source, int $sourceId, int $studentId, string $desc, ?int $userId): void
    {
        // 5c: kapanmış kasa gününe hareket yazılamaz (işlem geri alınır, kullanıcıya açıklanır)
        if (class_exists('FinanceCash') && FinanceCash::ready($db)) {
            FinanceCash::assertOpen($db, $date);
        }
        $db->prepare("
            INSERT INTO cash_movements (account_id, movement_date, direction, amount, source_type, source_id, student_id, description, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ")->execute([$accountId, $date, $dir, $amount, $source, $sourceId, $studentId, mb_substr($desc, 0, 255), $userId]);
    }

    /** Kalan borç (iptal olmayan satırlar − aktif dağıtım) */
    private static function remainingDebt(\PDO $db, int $contractId): int
    {
        $sum = 0;
        foreach (self::openRows($db, $contractId) as $r) {
            $sum += $r['remaining'];
        }
        return $sum;
    }

    /**
     * Ödeme al.
     * @param array{amount:int,date:string,method:array,account_id:int,payer:string,notes:string,manual:?array,student_name:string} $in
     * @return array{id:int,receipt:string,allocs:array<int,int>,credit:int,balance_after:int}
     */
    public static function recordPayment(\PDO $db, int $contractId, int $studentId, array $in, ?int $userId): array
    {
        $db->beginTransaction();
        try {
            $c = self::lockContract($db, $contractId);
            if (($c['plan_status'] ?? '') === 'kapali') {
                throw new \DomainException('Kayıt kapatılmış; yeni ödeme alınamaz.');
            }
            $open = self::openRows($db, $contractId);
            $res  = self::allocate((int) $in['amount'], $open, $in['manual']);
            if (!$res['ok']) {
                throw new \DomainException($res['error']);
            }
            $before  = self::remainingDebt($db, $contractId);
            $after   = max(0, $before - array_sum($res['allocs']));
            $receipt = ReceiptService::generateReceiptNumber($db);
            $code    = (string) ($in['method']['code'] ?? '');
            $legacy  = in_array($code, ['nakit', 'kart', 'havale'], true) ? $code : 'diger';

            $db->prepare("
                INSERT INTO payments
                    (installment_id, amount_paid, payment_date, payment_method, receipt_no, receipt_number,
                     amount_before, is_partial, collected_by, notes, created_at,
                     student_id, contract_id, payment_method_id, cash_account_id, payer_name, balance_after, is_void)
                VALUES (NULL, ?, ?, ?, ?, ?, ?, 0, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, 0)
            ")->execute([
                $in['amount'], $in['date'], $legacy, $receipt, $receipt, $before, $userId,
                $in['notes'] !== '' ? mb_substr($in['notes'], 0, 500) : null,
                $studentId, $contractId, (int) $in['method']['id'], $in['account_id'],
                $in['payer'] !== '' ? mb_substr($in['payer'], 0, 120) : null, $after,
            ]);
            $pid = (int) $db->lastInsertId();

            $ins = $db->prepare("INSERT INTO payment_allocations (payment_id, installment_id, amount, source, created_at) VALUES (?, ?, ?, 'odeme', NOW())");
            foreach ($res['allocs'] as $iid => $amt) {
                $ins->execute([$pid, $iid, $amt]);
            }
            self::cashMove($db, $in['account_id'], $in['date'], 'giris', (float) $in['amount'], 'odeme', $pid, $studentId,
                'Tahsilat ' . $receipt . ' · ' . $in['student_name'], $userId);
            self::syncInstallments($db, $contractId);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        try {
            ReceiptService::updateDailySummary($db, $in['date']);
        } catch (\Throwable $e) {
            // özet önbelleği ana işlemi engellemez
        }
        return ['id' => $pid, 'receipt' => $receipt, 'allocs' => $res['allocs'], 'credit' => (int) $res['credit'], 'balance_after' => $after];
    }

    /** Ödemeyi iptal et (silinmez). Dağıtımı satırlara geri açılır, kasaya ters hareket yazılır. */
    public static function voidPayment(\PDO $db, array $payment, string $reason, ?int $userId): void
    {
        $cid = (int) $payment['contract_id'];
        $db->beginTransaction();
        try {
            $c = self::lockContract($db, $cid);
            if (($c['plan_status'] ?? '') === 'kapali') {
                throw new \DomainException('Kayıt kapatılmış; ödemeleri iptal edilemez.');
            }
            $t = self::totals($db, $cid);
            if ($t['received'] - (float) $payment['amount_paid'] < $t['refunded'] - 0.004) {
                throw new \DomainException('Bu ödeme iptal edilirse yapılan geri ödemeler alınan ödemeleri aşar. Önce ilgili geri ödemeyi iptal edin.');
            }
            $st = $db->prepare("UPDATE payments SET is_void = 1, void_reason = ?, voided_by = ?, voided_at = NOW() WHERE id = ? AND is_void = 0");
            $st->execute([mb_substr($reason, 0, 500), $userId, (int) $payment['id']]);
            if ($st->rowCount() === 0) {
                throw new \DomainException('Ödeme zaten iptal edilmiş.');
            }
            if (!empty($payment['cash_account_id'])) {
                self::cashMove($db, (int) $payment['cash_account_id'], date('Y-m-d'), 'cikis', (float) $payment['amount_paid'], 'odeme_iptal',
                    (int) $payment['id'], (int) $payment['student_id'], 'İptal: ' . ($payment['receipt_number'] ?: $payment['receipt_no']), $userId);
            }
            self::refresh($db, $cid);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        try {
            ReceiptService::updateDailySummary($db, (string) $payment['payment_date']);
        } catch (\Throwable $e) {
        }
    }

    /** İade edilebilecek en çok tutar: aktif ödemeler − aktif iadeler. */
    public static function refundable(\PDO $db, int $contractId): int
    {
        $t = self::totals($db, $contractId);
        return (int) floor(max(0.0, $t['received'] - $t['refunded']) + 0.004);
    }

    /**
     * Geri ödeme (iade) kaydı — kasadan çıkış. Çağıran işlem içinde değilse kendi işlemini açar.
     * @param array{amount:int,date:string,method_id:int,account_id:int,reason:string,student_name:string,term_id:?int} $in
     * @return array{id:int,receipt:string}
     */
    public static function recordRefund(\PDO $db, int $contractId, int $studentId, array $in, ?int $userId, bool $isClose = false): array
    {
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            if ($own) {
                self::lockContract($db, $contractId);
            }
            $max = self::refundable($db, $contractId);
            if ($in['amount'] <= 0) {
                throw new \DomainException('İade tutarı sıfırdan büyük olmalı.');
            }
            if ($in['amount'] > $max) {
                throw new \DomainException('İade tutarı alınan ödemelerden (' . FinanceV2::money($max) . ') fazla olamaz.');
            }
            $receipt = self::refundNumber(ReceiptService::generateReceiptNumber($db));
            $db->prepare("
                INSERT INTO refunds (student_id, contract_id, term_id, amount, refund_date, payment_method_id, cash_account_id,
                                     reason, receipt_number, is_close, created_by, created_at, is_void)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 0)
            ")->execute([$studentId, $contractId, $in['term_id'], $in['amount'], $in['date'], $in['method_id'], $in['account_id'],
                         mb_substr($in['reason'], 0, 500), $receipt, $isClose ? 1 : 0, $userId]);
            $rid = (int) $db->lastInsertId();
            self::cashMove($db, $in['account_id'], $in['date'], 'cikis', (float) $in['amount'], 'iade', $rid, $studentId,
                'Geri ödeme ' . $receipt . ' · ' . $in['student_name'], $userId);
            self::releaseForRefunds($db, $contractId);
            if ($own) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return ['id' => $rid, 'receipt' => $receipt];
    }

    public static function voidRefund(\PDO $db, array $refund, string $reason, ?int $userId): void
    {
        $cid = (int) $refund['contract_id'];
        $db->beginTransaction();
        try {
            self::lockContract($db, $cid);
            $st = $db->prepare("UPDATE refunds SET is_void = 1, void_reason = ?, voided_by = ?, voided_at = NOW() WHERE id = ? AND is_void = 0");
            $st->execute([mb_substr($reason, 0, 500), $userId, (int) $refund['id']]);
            if ($st->rowCount() === 0) {
                throw new \DomainException('Geri ödeme zaten iptal edilmiş.');
            }
            if (!empty($refund['cash_account_id'])) {
                self::cashMove($db, (int) $refund['cash_account_id'], date('Y-m-d'), 'giris', (float) $refund['amount'], 'iade_iptal',
                    (int) $refund['id'], (int) $refund['student_id'], 'İptal: ' . $refund['receipt_number'], $userId);
            }
            self::applyCredit($db, $cid);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Kaydı kapat: isteğe bağlı iade, ödenmemiş satırlar «İptal», kısmi ödenmiş satır ödenen tutara iner,
     * plan «kapali». Anlaşılan fiyat değişmez.
     * @return array{refund:?array,cancelled:array,trimmed:array}
     */
    public static function closeContract(\PDO $db, int $contractId, int $studentId, string $reason, ?array $refund, ?int $userId): array
    {
        $db->beginTransaction();
        try {
            $c = self::lockContract($db, $contractId);
            if (($c['plan_status'] ?? '') === 'kapali') {
                throw new \DomainException('Kayıt zaten kapatılmış.');
            }
            $ref = null;
            if ($refund !== null) {
                $ref = self::recordRefund($db, $contractId, $studentId, $refund, $userId, true);
            }
            $st = $db->prepare("
                SELECT i.id, i.kind, i.installment_no, i.amount, COALESCE(x.s, 0) AS paid
                FROM installments i
                LEFT JOIN (" . self::allocSumSql() . ") x ON x.installment_id = i.id
                WHERE i.contract_id = ? AND i.status <> 'cancelled'
            ");
            $st->execute([$contractId]);
            $cancel = $db->prepare("UPDATE installments SET status = 'cancelled', remaining_amount = 0 WHERE id = ?");
            $trim   = $db->prepare("UPDATE installments SET amount = ?, remaining_amount = 0, status = 'paid' WHERE id = ?");
            $cancelled = [];
            $trimmed   = [];
            foreach ($st->fetchAll() as $r) {
                $paid = (float) $r['paid'];
                $amt  = (float) $r['amount'];
                if ($paid >= $amt - 0.004) {
                    continue;
                }
                $label = FinanceV2::rowLabel((string) $r['kind'], (int) $r['installment_no']);
                if ($paid <= 0.004) {
                    $cancel->execute([(int) $r['id']]);
                    $cancelled[] = ['row' => $label, 'amount' => $amt];
                } else {
                    $trim->execute([$paid, (int) $r['id']]);
                    $trimmed[] = ['row' => $label, 'old' => $amt, 'new' => $paid];
                }
            }
            $db->prepare("
                UPDATE contracts SET plan_status = 'kapali', status = 'cancelled', closed_at = NOW(), closed_by = ?, close_reason = ?
                WHERE id = ?
            ")->execute([$userId, mb_substr($reason, 0, 500), $contractId]);
            self::syncInstallments($db, $contractId);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return ['refund' => $ref, 'cancelled' => $cancelled, 'trimmed' => $trimmed];
    }

    public static function logShare(\PDO $db, int $studentId, string $kind, int $refId, string $channel, ?string $phone, ?int $userId): void
    {
        $db->prepare("INSERT INTO finance_share_logs (student_id, kind, ref_id, channel, phone, shared_by, shared_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
           ->execute([$studentId, $kind, $refId, $channel, $phone, $userId]);
    }

    // ----------------------------------------------------------------
    // MAKBUZ & EKSTRE VERİSİ
    // ----------------------------------------------------------------

    /**
     * Kurum bilgileri — Sistem Ayarları › Genel'deki değerler (v32).
     * Anahtar adı kurulumdan kuruluma değişebildiği için önce bilinen anahtarlara, sonra
     * etikete («Kurum Adı», «Kurum Telefonu» …) bakılır; hiçbiri yoksa varsayılan kullanılır.
     */
    public static function institution(\PDO $db): array
    {
        $byKey = [];
        $byLabel = [];
        $rows = [];
        foreach ([
            "SELECT setting_key, setting_value, label FROM system_settings WHERE is_secret = 0",
            "SELECT setting_key, setting_value, '' AS label FROM system_settings WHERE setting_key NOT LIKE '%pass%' AND setting_key NOT LIKE '%secret%' AND setting_key NOT LIKE '%token%'",
        ] as $sql) {
            try {
                $rows = $db->query($sql)->fetchAll();
                break;
            } catch (\Throwable $e) {
                $rows = [];
            }
        }
        foreach ($rows as $r) {
            $v = trim((string) $r['setting_value']);
            if ($v === '') {
                continue;
            }
            $byKey[strtolower((string) $r['setting_key'])] = $v;
            $lbl = self::foldLabel((string) ($r['label'] ?? ''));
            if ($lbl !== '' && !isset($byLabel[$lbl])) {
                $byLabel[$lbl] = $v;
            }
        }
        $pick = static function (array $keys, array $labels, string $default) use ($byKey, $byLabel): string {
            foreach ($keys as $k) {
                if (isset($byKey[$k])) {
                    return $byKey[$k];
                }
            }
            foreach ($labels as $l) {
                if (isset($byLabel[$l])) {
                    return $byLabel[$l];
                }
            }
            return $default;
        };
        return [
            'name'    => $pick(['institution_name', 'kurum_adi', 'school_name', 'site_name', 'company_name', 'app_name'], ['kurum adi', 'kurum adı', 'kurum ismi'], 'Bilge Tercih Eğitim Kurumu'),
            'phone'   => $pick(['institution_phone', 'kurum_telefonu', 'kurum_telefon', 'school_phone', 'site_phone'], ['kurum telefonu'], ''),
            'email'   => $pick(['institution_email', 'contact_email', 'kurum_eposta', 'site_email'], ['iletisim e-postasi', 'iletişim e-postası', 'kurum e-postasi', 'kurum e-postası'], ''),
            'address' => $pick(['institution_address', 'kurum_adresi', 'site_address'], ['kurum adresi'], ''),
            'web'     => $pick(['institution_website', 'site_url', 'website'], ['web sitesi', 'kurum web sitesi'], 'bilgetercih.com'),
        ];
    }

    private static function foldLabel(string $s): string
    {
        $s = trim($s);
        if ($s === '') {
            return '';
        }
        return mb_strtolower(strtr($s, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');
    }

    /** Öğrenci, şube, dönem, birincil veli */
    public static function party(\PDO $db, int $studentId, ?array $contract): array
    {
        $st = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
        $st->execute([$studentId]);
        $u = $st->fetch() ?: [];
        $class = '';
        $term  = '';
        if ($contract) {
            try {
                $st = $db->prepare("SELECT c.name FROM classes c WHERE c.id = ?");
                $st->execute([(int) ($contract['class_id'] ?? 0)]);
                $class = (string) ($st->fetchColumn() ?: '');
                $st = $db->prepare("SELECT name FROM terms WHERE id = ?");
                $st->execute([(int) ($contract['term_id'] ?? 0)]);
                $term = (string) ($st->fetchColumn() ?: '');
            } catch (\Throwable $e) {
            }
        }
        $guardian = ['name' => '', 'phone' => ''];
        try {
            $st = $db->prepare("
                SELECT g.first_name, g.last_name, g.phone
                FROM student_guardian_links l JOIN users g ON g.id = l.guardian_id
                WHERE l.student_id = ?
                ORDER BY l.is_primary DESC, l.id ASC LIMIT 1
            ");
            $st->execute([$studentId]);
            if ($g = $st->fetch()) {
                $guardian = ['name' => trim($g['first_name'] . ' ' . $g['last_name']), 'phone' => (string) ($g['phone'] ?? '')];
            }
        } catch (\Throwable $e) {
        }
        return [
            'student'  => trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')),
            'class'    => $class,
            'term'     => $term,
            'guardian' => $guardian,
        ];
    }

    /**
     * Makbuz verisi (yazdırma ve WhatsApp resmi aynı veriden).
     * @param string $kind odeme|iade
     */
    public static function receiptData(\PDO $db, string $kind, int $id, int $studentId): ?array
    {
        if ($kind === 'odeme') {
            $st = $db->prepare("
                SELECT p.*, pm.name AS method_name, ca.name AS account_name,
                       CONCAT(COALESCE(cu.first_name, ''), ' ', COALESCE(cu.last_name, '')) AS collector_name,
                       (SELECT GROUP_CONCAT(CONCAT(i.kind, ':', i.installment_no, ':', a.amount)
                                            ORDER BY i.due_date, i.installment_no SEPARATOR '|')
                        FROM payment_allocations a JOIN installments i ON i.id = a.installment_id
                        WHERE a.payment_id = p.id AND a.source = 'odeme') AS alloc_packed,
                       (SELECT COALESCE(SUM(a2.amount), 0) FROM payment_allocations a2 WHERE a2.payment_id = p.id AND a2.source = 'odeme') AS allocated
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id
                LEFT JOIN cash_accounts ca ON ca.id = p.cash_account_id
                LEFT JOIN users cu ON cu.id = p.collected_by
                WHERE p.id = ? AND p.student_id = ? AND p.contract_id IS NOT NULL
                LIMIT 1
            ");
        } else {
            $st = $db->prepare("
                SELECT r.*, pm.name AS method_name, ca.name AS account_name,
                       CONCAT(COALESCE(cu.first_name, ''), ' ', COALESCE(cu.last_name, '')) AS collector_name
                FROM refunds r
                LEFT JOIN payment_methods pm ON pm.id = r.payment_method_id
                LEFT JOIN cash_accounts ca ON ca.id = r.cash_account_id
                LEFT JOIN users cu ON cu.id = r.created_by
                WHERE r.id = ? AND r.student_id = ?
                LIMIT 1
            ");
        }
        $st->execute([$id, $studentId]);
        $r = $st->fetch();
        if (!$r) {
            return null;
        }
        $cst = $db->prepare("SELECT * FROM contracts WHERE id = ?");
        $cst->execute([(int) $r['contract_id']]);
        $contract = $cst->fetch() ?: null;
        $party = self::party($db, $studentId, $contract);
        $amount = (float) ($kind === 'odeme' ? $r['amount_paid'] : $r['amount']);
        $avans  = $kind === 'odeme' ? max(0.0, $amount - (float) $r['allocated']) : 0.0;

        return [
            'kind'        => $kind,
            'id'          => (int) $r['id'],
            'title'       => $kind === 'odeme' ? 'TAHSİLAT MAKBUZU' : 'GERİ ÖDEME MAKBUZU',
            'number'      => (string) ($kind === 'odeme' ? ($r['receipt_number'] ?: $r['receipt_no']) : $r['receipt_number']),
            'date'        => date('d.m.Y', strtotime((string) ($kind === 'odeme' ? $r['payment_date'] : $r['refund_date']))),
            'time'        => !empty($r['created_at']) ? date('H:i', strtotime((string) $r['created_at'])) : '',
            'stamp'       => op_stamp((string) ($kind === 'odeme' ? $r['payment_date'] : $r['refund_date']), (string) ($r['created_at'] ?? '')),
            'void_at'     => dt_tr((string) ($r['voided_at'] ?? '')),
            'amount'      => $amount,
            'amount_text' => FinanceV2::money($amount),
            'words'       => self::amountToWords($amount),
            'method'      => (string) ($r['method_name'] ?? ($r['payment_method'] ?? '')),
            'account'     => (string) ($r['account_name'] ?? ''),
            'rows'        => $kind === 'odeme' ? self::allocationText((string) ($r['alloc_packed'] ?? '')) : '',
            'avans'       => $avans,
            'balance'     => $kind === 'odeme' && $r['balance_after'] !== null ? (float) $r['balance_after'] : null,
            'collector'   => trim((string) $r['collector_name']),
            'payer'       => (string) ($kind === 'odeme' ? ($r['payer_name'] ?? '') : ''),
            'reason'      => (string) ($kind === 'iade' ? ($r['reason'] ?? '') : ''),
            'note'        => (string) ($kind === 'odeme' ? ($r['notes'] ?? '') : ''),
            'void'        => (int) ($r['is_void'] ?? 0) === 1,
            'void_reason' => (string) ($r['void_reason'] ?? ''),
            'student'     => $party['student'],
            'class'       => $party['class'],
            'term'        => $party['term'],
            'guardian'    => $party['guardian']['name'],
            'phone'       => $party['guardian']['phone'],
            'wa_phone'    => self::waPhone($party['guardian']['phone']),
            'institution' => self::institution($db),
        ];
    }

    /** Hesap ekstresi girdileri (iptal edilen satır, ödeme ve iadeler hariç). */
    public static function statementEntries(\PDO $db, int $contractId): array
    {
        $entries = [];
        $st = $db->prepare("SELECT kind, installment_no, due_date, amount FROM installments WHERE contract_id = ? AND status <> 'cancelled'");
        $st->execute([$contractId]);
        foreach ($st->fetchAll() as $r) {
            $entries[] = ['date' => (string) $r['due_date'], 'type' => 'borc',
                'label' => FinanceV2::rowLabel((string) $r['kind'], (int) $r['installment_no']) . ' vadesi',
                'debit' => (float) $r['amount'], 'credit' => 0.0];
        }
        $st = $db->prepare("
            SELECT p.payment_date, p.created_at, p.amount_paid, COALESCE(p.receipt_number, p.receipt_no) AS no, pm.name AS m
            FROM payments p LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id
            WHERE p.contract_id = ? AND p.is_void = 0
        ");
        $st->execute([$contractId]);
        foreach ($st->fetchAll() as $r) {
            $entries[] = ['date' => (string) $r['payment_date'], 'created' => (string) ($r['created_at'] ?? ''), 'type' => 'odeme',
                'label' => 'Ödeme ' . $r['no'] . ($r['m'] ? ' · ' . $r['m'] : ''),
                'debit' => 0.0, 'credit' => (float) $r['amount_paid']];
        }
        $st = $db->prepare("SELECT refund_date, created_at, amount, receipt_number, reason FROM refunds WHERE contract_id = ? AND is_void = 0");
        $st->execute([$contractId]);
        foreach ($st->fetchAll() as $r) {
            $entries[] = ['date' => (string) $r['refund_date'], 'created' => (string) ($r['created_at'] ?? ''), 'type' => 'iade',
                'label' => 'Geri ödeme ' . $r['receipt_number'] . ($r['reason'] ? ' · ' . $r['reason'] : ''),
                'debit' => (float) $r['amount'], 'credit' => 0.0];
        }
        return $entries;
    }
}
