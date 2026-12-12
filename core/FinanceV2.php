<?php
/**
 * FinanceV2 — Aşama 5 finans yeniden yapılanması (5a: tanımlar, anlaşılan fiyat, taksit planı)
 *
 * - finance_v2 migrasyon kartı: inspect() / apply() (idempotent, veri silmez)
 * - Eski finans test kayıtlarını boşaltma: wipeCounts() / wipe() — yalnızca kartta ayrı onayla,
 *   son 24 saatte ana veritabanı yedeği indirildiyse çalışır.
 * - Saf plan matematiği (tam lira): splitEven(), recalc(), buildPlan(), validatePlan()
 * - Satır rozeti: badge()
 *
 * Kart çalışana kadar ready() false döner ve öğrenci kartı eski finans görünümünü gösterir.
 * 5b–5e kendi tablolarını bu karta ekler (kart yeniden «Bekliyor» görünür).
 */
class FinanceV2
{
    /** Yeni yetkiler: [module, action, label, önerilen roller] */
    public const NEW_PERMS = [
        ['finance', 'price_edit',   'Finans — Anlaşılan fiyatı değiştir',           ['yonetici']],
        ['finance', 'payment_void', 'Finans — Ödeme / iade iptal et',               ['yonetici']],
        ['finance', 'refund',       'Finans — Geri ödeme (iade) gir',               ['yonetici', 'muhasebe']],
        ['finance', 'cash_close',   'Finans — Gün sonu kapanışı ve transfer',       ['yonetici', 'muhasebe']],
        ['finance', 'cash_reopen',  'Finans — Kapanmış günü yeniden aç',            ['yonetici']],
        ['finance', 'settings',     'Finans — Ayarlar (ödeme yöntemi, kasa/banka)', ['yonetici']],
    ];

    /** Sabit (sistem) ödeme yöntemleri: code => ad */
    public const SYSTEM_METHODS = [
        'nakit'  => 'Nakit',
        'kart'   => 'Kart',
        'havale' => 'Havale/EFT',
    ];

    public const ACCOUNT_TYPES = ['kasa' => 'Kasa', 'banka' => 'Banka', 'pos' => 'POS'];

    /** Bir planda en çok kaç satır (peşinat dahil) olabilir */
    public const MAX_ROWS = 48;

    /** «Yaklaşıyor» rozeti için vadeye kalan gün (5d'de SMS ayarlarından gelecek) */
    public const UPCOMING_DAYS = 7;

    /** İmzalı sözleşme yükleme sınırları */
    public const DOC_MAX_BYTES = 10 * 1024 * 1024;
    public const DOC_MIMES = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
    ];

    private static ?bool $ready = null;

    // ----------------------------------------------------------------
    // ŞEMA DURUMU
    // ----------------------------------------------------------------

    /** finance_v2 kartı uygulanmış mı? (istek içi önbellekli) */
    public static function ready(\PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                // Yalnızca 5a parçaları: 5b şeması eksikken de yeni kart görünümü kalır
                // (ödeme bölümü FinancePayments::ready ile ayrıca açılır).
                $i = self::inspect($db, false);
                self::$ready = !$i['missing'] && !$i['perms_missing'] && !$i['methods_missing'];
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

    /** @return array{missing:string[],perms_missing:string[],methods_missing:string[],missing_5b:string[],missing_5c:string[],missing_5d:string[]} */
    public static function inspect(\PDO $db, bool $with5b = true): array
    {
        $missing = [];
        foreach (['payment_methods', 'cash_accounts', 'contract_price_history', 'contract_documents'] as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                $missing[] = $t . ' tablosu';
            }
        }
        foreach (self::contractColumns() as $col => $_) {
            if (SchemaCache::tableExists($db, 'contracts') && !SchemaCache::columnExists($db, 'contracts', $col)) {
                $missing[] = 'contracts.' . $col;
            }
        }
        foreach (self::installmentColumns() as $col => $_) {
            if (SchemaCache::tableExists($db, 'installments') && !SchemaCache::columnExists($db, 'installments', $col)) {
                $missing[] = 'installments.' . $col;
            }
        }

        $permsMissing = [];
        try {
            $have = array_flip($db->query("SELECT CONCAT(module, '_', action) FROM permissions")->fetchAll(\PDO::FETCH_COLUMN));
            foreach (self::NEW_PERMS as [$m, $a]) {
                if (!isset($have[$m . '_' . $a])) {
                    $permsMissing[] = $m . '_' . $a;
                }
            }
        } catch (\Throwable $e) {
            $permsMissing[] = 'permissions okunamadı';
        }

        $methodsMissing = [];
        if (!in_array('payment_methods tablosu', $missing, true)) {
            try {
                $codes = array_flip($db->query("SELECT code FROM payment_methods WHERE is_system = 1")->fetchAll(\PDO::FETCH_COLUMN));
                foreach (self::SYSTEM_METHODS as $code => $_) {
                    if (!isset($codes[$code])) {
                        $methodsMissing[] = $code;
                    }
                }
            } catch (\Throwable $e) {
                $methodsMissing[] = 'okunamadı';
            }
        }

        $missing5b = [];
        if ($with5b && class_exists('FinancePayments')) {
            try {
                $missing5b = FinancePayments::missing($db);
            } catch (\Throwable $e) {
                $missing5b = ['ödeme tabloları okunamadı'];
            }
        }

        $missing5c = [];
        if ($with5b && class_exists('FinanceCash')) {
            try {
                $missing5c = FinanceCash::missing($db);
            } catch (\Throwable $e) {
                $missing5c = ['kasa tabloları okunamadı'];
            }
        }

        $missing5d = [];
        if ($with5b && class_exists('FinanceReminders')) {
            try {
                $missing5d = FinanceReminders::missing($db);
            } catch (\Throwable $e) {
                $missing5d = ['SMS hatırlatma tabloları okunamadı'];
            }
        }

        return ['missing' => $missing, 'perms_missing' => $permsMissing, 'methods_missing' => $methodsMissing, 'missing_5b' => $missing5b, 'missing_5c' => $missing5c, 'missing_5d' => $missing5d];
    }

    public static function isApplied(array $inspect): bool
    {
        return !$inspect['missing'] && !$inspect['perms_missing'] && !$inspect['methods_missing']
            && empty($inspect['missing_5b']) && empty($inspect['missing_5c']) && empty($inspect['missing_5d']);
    }

    public static function describe(array $inspect): string
    {
        if (self::isApplied($inspect)) {
            return 'Ödeme yöntemleri, kasa/banka hesapları, anlaşılan fiyat, peşinat/taksit planı, imzalı sözleşme yükleme, '
                . 'ödeme alma (çoklu satıra dağıtım, avans), makbuz, geri ödeme, iptal, kaydı kapatma, '
                . 'kasa defteri, gün sonu kapanışı, hesaplar arası transfer, gider/maaş kasa bağlantısı, SMS ödeme hatırlatmaları ve '
                . count(self::NEW_PERMS) . ' yeni finans yetkisi hazır.';
        }
        $parts = $inspect['missing'];
        if (!empty($inspect['missing_5b'])) {
            $parts[] = 'ödemeler (v26): ' . implode(', ', $inspect['missing_5b']);
        }
        if (!empty($inspect['missing_5c'])) {
            $parts[] = 'kasa ve cari (v27): ' . implode(', ', $inspect['missing_5c']);
        }
        if (!empty($inspect['missing_5d'])) {
            $parts[] = 'SMS hatırlatma (v29): ' . implode(', ', $inspect['missing_5d']);
        }
        if ($inspect['perms_missing']) {
            $parts[] = 'yetkiler: ' . implode(', ', $inspect['perms_missing']);
        }
        if ($inspect['methods_missing']) {
            $parts[] = 'sabit ödeme yöntemleri: ' . implode(', ', $inspect['methods_missing']);
        }
        return 'Eksik: ' . implode('; ', $parts) . '. (Çalıştırılana kadar öğrenci kartında eski finans görünümü kullanılır.)';
    }

    /** @return array<string,string> */
    private static function contractColumns(): array
    {
        return [
            'agreed_amount'  => 'DECIMAL(12,2) NULL DEFAULT NULL',
            'plan_status'    => "VARCHAR(10) NULL DEFAULT NULL",
            'finalized_at'   => 'DATETIME NULL DEFAULT NULL',
            'finalized_by'   => 'INT UNSIGNED NULL DEFAULT NULL',
            'earsiv_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
    }

    /** @return array<string,string> */
    private static function installmentColumns(): array
    {
        return [
            'kind'      => "VARCHAR(10) NOT NULL DEFAULT 'taksit'",
            'is_pinned' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
    }

    // ----------------------------------------------------------------
    // MİGRASYON (idempotent, veri silmez)
    // ----------------------------------------------------------------

    public static function apply(\PDO $db): string
    {
        $actions = [];

        foreach (['contracts', 'installments'] as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                throw new \RuntimeException("{$t} tablosu bulunamadı; finans çekirdek tabloları olmadan kart çalışamaz.");
            }
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_accounts (
                id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name            VARCHAR(100) NOT NULL,
                type            VARCHAR(10)  NOT NULL DEFAULT 'kasa',
                bank_name       VARCHAR(100) NULL DEFAULT NULL,
                iban            VARCHAR(34)  NULL DEFAULT NULL,
                opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
                opening_date    DATE NULL DEFAULT NULL,
                sort_order      INT NOT NULL DEFAULT 0,
                is_active       TINYINT(1) NOT NULL DEFAULT 1,
                created_by      INT UNSIGNED NULL DEFAULT NULL,
                created_at      DATETIME NULL DEFAULT NULL,
                updated_at      DATETIME NULL DEFAULT NULL,
                KEY idx_cash_accounts_active (is_active, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'cash_accounts';

        $db->exec("
            CREATE TABLE IF NOT EXISTS payment_methods (
                id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                code               VARCHAR(30)  NULL DEFAULT NULL,
                name               VARCHAR(60)  NOT NULL,
                default_account_id INT UNSIGNED NULL DEFAULT NULL,
                sort_order         INT NOT NULL DEFAULT 0,
                is_active          TINYINT(1) NOT NULL DEFAULT 1,
                is_system          TINYINT(1) NOT NULL DEFAULT 0,
                created_by         INT UNSIGNED NULL DEFAULT NULL,
                created_at         DATETIME NULL DEFAULT NULL,
                updated_at         DATETIME NULL DEFAULT NULL,
                UNIQUE KEY uq_payment_methods_code (code),
                KEY idx_payment_methods_active (is_active, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'payment_methods';

        $seed = $db->prepare("INSERT IGNORE INTO payment_methods (code, name, sort_order, is_active, is_system, created_at) VALUES (?, ?, ?, 1, 1, NOW())");
        $order = 0;
        foreach (self::SYSTEM_METHODS as $code => $name) {
            $seed->execute([$code, $name, ++$order]);
        }
        $actions[] = 'sabit yöntemler (Nakit, Kart, Havale/EFT)';

        $db->exec("
            CREATE TABLE IF NOT EXISTS contract_price_history (
                id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                contract_id INT UNSIGNED NOT NULL,
                old_amount  DECIMAL(12,2) NULL DEFAULT NULL,
                new_amount  DECIMAL(12,2) NOT NULL,
                reason      VARCHAR(500) NULL DEFAULT NULL,
                changed_by  INT UNSIGNED NULL DEFAULT NULL,
                changed_at  DATETIME NOT NULL,
                KEY idx_cph_contract (contract_id, changed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'contract_price_history';

        $db->exec("
            CREATE TABLE IF NOT EXISTS contract_documents (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                student_id    INT UNSIGNED NOT NULL,
                term_id       INT UNSIGNED NULL DEFAULT NULL,
                contract_id   INT UNSIGNED NULL DEFAULT NULL,
                doc_type      VARCHAR(20) NOT NULL DEFAULT 'imzali',
                file_path     VARCHAR(255) NOT NULL,
                original_name VARCHAR(255) NULL DEFAULT NULL,
                mime          VARCHAR(60)  NULL DEFAULT NULL,
                size_bytes    INT UNSIGNED NOT NULL DEFAULT 0,
                uploaded_by   INT UNSIGNED NULL DEFAULT NULL,
                uploaded_at   DATETIME NOT NULL,
                deleted_at    DATETIME NULL DEFAULT NULL,
                deleted_by    INT UNSIGNED NULL DEFAULT NULL,
                KEY idx_cdoc_student (student_id, term_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'contract_documents';

        $added = [];
        foreach (self::contractColumns() as $col => $ddl) {
            if (!SchemaCache::columnExists($db, 'contracts', $col)) {
                $db->exec("ALTER TABLE contracts ADD COLUMN `{$col}` {$ddl}");
                $added[] = 'contracts.' . $col;
            }
        }
        foreach (self::installmentColumns() as $col => $ddl) {
            if (!SchemaCache::columnExists($db, 'installments', $col)) {
                $db->exec("ALTER TABLE installments ADD COLUMN `{$col}` {$ddl}");
                $added[] = 'installments.' . $col;
            }
        }
        if ($added) {
            $actions[] = 'kolonlar: ' . implode(', ', $added);
        }

        // Eski şemalarda permissions.action ENUM olabilir; yeni eylem adları (price_edit…) için VARCHAR'a çevrilir (değerler korunur).
        try {
            $st = $db->prepare("
                SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'action'
            ");
            $st->execute();
            $colInfo = $st->fetch();
            if ($colInfo && strtolower((string) $colInfo['DATA_TYPE']) === 'enum') {
                $db->exec("ALTER TABLE permissions MODIFY `action` VARCHAR(50) " . ($colInfo['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL'));
                $actions[] = 'permissions.action VARCHAR(50)';
            }
        } catch (\Throwable $e) {
            // Okunamazsa ekleme denenir; başarısız olursa yetki eksik görünür
        }

        // Yeni yetkiler kataloğa + önerilen rollere (yalnızca ilk dağıtım; INSERT IGNORE, mevcut atamaları değiştirmez)
        $insPerm  =$db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES (?, ?, ?)");
        $findPerm = $db->prepare("SELECT id FROM permissions WHERE module = ? AND action = ? LIMIT 1");
        $roleIds  = [];
        foreach ($db->query("SELECT id, name FROM roles")->fetchAll() as $r) {
            $roleIds[(string) $r['name']] = (int) $r['id'];
        }
        $grant   = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        $granted = 0;
        foreach (self::NEW_PERMS as [$m, $a, $label, $roles]) {
            $findPerm->execute([$m, $a]);
            $pid = (int) ($findPerm->fetchColumn() ?: 0);
            if ($pid === 0) {
                $insPerm->execute([$m, $a, $label]);
                $findPerm->execute([$m, $a]);
                $pid = (int) ($findPerm->fetchColumn() ?: 0);
                if ($pid === 0) {
                    continue;
                }
                // Önerilen rollere yalnızca yetki ilk kez oluşturulurken dağıtılır;
                // sonradan Roller & Yetkiler ekranında yapılan değişiklikler korunur.
                foreach ($roles as $rn) {
                    if (isset($roleIds[$rn])) {
                        $grant->execute([$roleIds[$rn], $pid]);
                        $granted += $grant->rowCount();
                    }
                }
            }
        }
        $actions[] = count(self::NEW_PERMS) . ' finans yetkisi (' . $granted . ' rol ataması)';

        SchemaCache::forget();
        if (class_exists('FinancePayments')) {
            foreach (FinancePayments::applySchema($db) as $a) {
                $actions[] = $a;
            }
        }
        SchemaCache::forget();
        if (class_exists('FinanceCash')) {
            foreach (FinanceCash::applySchema($db) as $a) {
                $actions[] = $a;
            }
            FinanceCash::resetCache();
        }
        SchemaCache::forget();
        if (class_exists('FinanceReminders')) {
            foreach (FinanceReminders::applySchema($db) as $a) {
                $actions[] = $a;
            }
        }
        SchemaCache::forget();
        self::resetCache();
        if (class_exists('Auth')) {
            Auth::flushPermissionCache();
        }

        return implode(', ', $actions) . ' hazır.';
    }

    // ----------------------------------------------------------------
    // ESKİ FİNANS TEST KAYITLARINI BOŞALTMA (ayrı onaylı adım)
    // ----------------------------------------------------------------

    /** Boşaltılacak tablolar (silme sırası önemlidir: bağımlı olanlar önce). */
    public const WIPE_TABLES = [
        'payment_reminders'       => 'Ödeme hatırlatma kayıtları',
        'payment_allocations'     => 'Ödeme dağıtımları',
        'refunds'                 => 'Geri ödemeler',
        'cash_closing_lines'      => 'Gün sonu kapanış satırları',
        'cash_closings'           => 'Gün sonu kapanışları',
        'cash_transfers'          => 'Hesaplar arası transferler',
        'cash_movements'          => 'Kasa hareketleri',
        'finance_share_logs'      => 'Makbuz paylaşım kayıtları',
        'payments'                => 'Ödemeler',
        'installments'            => 'Taksitler',
        'contract_price_history'  => 'Fiyat değişiklik geçmişi',
        'contracts'               => 'Sözleşmeler / ücret planları',
        'financial_summary_cache' => 'Günlük tahsilat özeti',
    ];

    /** @return array<string,int> tablo => satır sayısı (yalnızca var olan tablolar) */
    public static function wipeCounts(\PDO $db): array
    {
        $out = [];
        foreach (self::WIPE_TABLES as $t => $_) {
            if (SchemaCache::tableExists($db, $t)) {
                try {
                    $out[$t] = (int) $db->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
                } catch (\Throwable $e) {
                    $out[$t] = 0;
                }
            }
        }
        return $out;
    }

    /** Son 24 saatte ana veritabanı yedeği indirildi mi? (indirme zamanı veya null) */
    public static function recentBackupAt(\PDO $db): ?string
    {
        try {
            $st = $db->query("
                SELECT MAX(created_at) FROM audit_logs
                WHERE action = 'DB_BACKUP_DOWNLOAD' AND target_type = 'main'
                  AND created_at >= (NOW() - INTERVAL 1 DAY)
            ");
            $v = $st->fetchColumn();
            return $v ? (string) $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Eski finans test kayıtlarını siler (tek işlem). Gider, maaş, ayar ve hesap tanımlarına dokunmaz.
     * İmzalı sözleşme dosyaları silinmez; sözleşme bağlantıları boşaltılır.
     * @return array<string,int> silinen satır sayıları
     */
    public static function wipe(\PDO $db): array
    {
        $deleted = [];
        $db->beginTransaction();
        try {
            if (SchemaCache::tableExists($db, 'contract_documents')) {
                $db->exec("UPDATE contract_documents SET contract_id = NULL WHERE contract_id IS NOT NULL");
            }
            foreach (self::WIPE_TABLES as $t => $_) {
                if (SchemaCache::tableExists($db, $t)) {
                    $deleted[$t] = (int) $db->exec("DELETE FROM `{$t}`");
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $deleted;
    }

    // ----------------------------------------------------------------
    // SAF PLAN MATEMATİĞİ (tam lira)
    // ----------------------------------------------------------------

    /** Metin/sayıyı tam liraya çevirir: "85.000", "85000", "85.000,00", "85000.4" → 85000 */
    public static function parseLira(mixed $v): int
    {
        if (is_int($v)) {
            return $v;
        }
        if (is_float($v)) {
            return (int) round($v);
        }
        $s = trim((string) $v);
        $s = str_replace([' ', '₺', 'TL', 'tl'], '', $s);
        if ($s === '') {
            return 0;
        }
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s)) {      // 85.000 / 85.000,50
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $s)) {                 // 85000,50
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $s)) { // 85,000.50
            $s = str_replace(',', '', $s);
        }
        if (!is_numeric($s)) {
            return 0;
        }
        return (int) round((float) $s);
    }

    /**
     * $total'ı $count satıra tam lira olarak eşit böler; lira farkı son satıra eklenir.
     * @return int[]
     */
    public static function splitEven(int $total, int $count): array
    {
        if ($count <= 0) {
            return [];
        }
        $base = intdiv($total, $count);
        $out  = array_fill(0, $count, $base);
        $out[$count - 1] += $total - $base * $count;
        return $out;
    }

    /**
     * «Tekrar hesapla»: sabit (pinned) satırlar korunur, kalan tutar sabit olmayan satırlara eşit bölünür.
     * @param array<int,array{amount:int,pinned:bool}> $rows
     * @return array<int,array{amount:int,pinned:bool}>|null  null: sabit satırların toplamı anlaşılan fiyatı aşıyor ya da serbest satır yok
     */
    public static function recalc(int $agreed, array $rows): ?array
    {
        $pinnedSum = 0;
        $free      = [];
        foreach ($rows as $i => $r) {
            if (!empty($r['pinned'])) {
                $pinnedSum += (int) $r['amount'];
            } else {
                $free[] = $i;
            }
        }
        $rest = $agreed - $pinnedSum;
        if (!$free) {
            return $rest === 0 ? $rows : null;
        }
        if ($rest < 0) {
            return null;
        }
        $parts = self::splitEven($rest, count($free));
        foreach ($free as $k => $i) {
            $rows[$i]['amount'] = $parts[$k];
        }
        return $rows;
    }

    /**
     * Ayın belirli gününe göre n ay sonraki vade (ay sonuna kırpılır). $day 0 → başlangıç günü.
     */
    public static function dueDate(string $firstDate, int $monthOffset, int $day = 0): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $firstDate);
        if (!$d) {
            $d = new \DateTimeImmutable('today');
        }
        if ($monthOffset <= 0) {
            return $d->format('Y-m-d'); // ilk taksit tam olarak seçilen tarihte
        }
        $day   = $day >= 1 && $day <= 31 ? $day : (int) $d->format('j');
        $first = $d->modify('first day of this month')->modify('+' . $monthOffset . ' month');
        $last  = (int) $first->format('t');
        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), min($day, $last))->format('Y-m-d');
    }

    /**
     * Taksitlendir: peşinat (isteğe bağlı) + n taksit. Peşinat sabit (pinned) satırdır.
     * @return array<int,array{kind:string,due_date:string,amount:int,pinned:bool}>|null
     */
    public static function buildPlan(int $agreed, int $downPayment, ?string $downDate, int $count, string $firstDate, int $payDay = 0): ?array
    {
        if ($agreed <= 0 || $downPayment < 0 || $downPayment > $agreed || $count < 0 || $count + ($downPayment > 0 ? 1 : 0) > self::MAX_ROWS) {
            return null;
        }
        if ($count === 0 && $downPayment !== $agreed) {
            return null;
        }
        $rows = [];
        if ($downPayment > 0) {
            $rows[] = ['kind' => 'pesinat', 'due_date' => self::validDate($downDate) ?? date('Y-m-d'), 'amount' => $downPayment, 'pinned' => true];
        }
        $parts = self::splitEven($agreed - $downPayment, $count);
        $first = self::validDate($firstDate) ?? date('Y-m-d');
        foreach ($parts as $i => $amt) {
            $rows[] = ['kind' => 'taksit', 'due_date' => self::dueDate($first, $i, $payDay), 'amount' => $amt, 'pinned' => false];
        }
        return $rows;
    }

    public static function validDate(?string $s): ?string
    {
        $s = trim((string) $s);
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        return ($d && $d->format('Y-m-d') === $s) ? $s : null;
    }

    /**
     * Sunucuya gelen plan satırlarını doğrular ve normalleştirir.
     * Satır: {id?, kind, due_date, amount, pinned}. Kurallar: en az 1, en çok MAX_ROWS satır; en çok 1 peşinat;
     * tutarlar pozitif tam lira; tarihler geçerli; toplam = anlaşılan fiyat; mevcut satırların ödenen kısmı korunur.
     *
     * @param array<int,mixed>       $rows
     * @param array<int,float>       $paidById  mevcut satır id => ödenen tutar
     * @return array{ok:bool,error?:string,rows?:array<int,array{id:int,kind:string,due_date:string,amount:int,pinned:bool}>}
     */
    public static function validatePlan(int $agreed, array $rows, array $paidById = []): array
    {
        if ($agreed <= 0) {
            return ['ok' => false, 'error' => 'Önce anlaşılan fiyatı girin.'];
        }
        if (!$rows) {
            return ['ok' => false, 'error' => 'Plan en az bir satır içermeli.'];
        }
        if (count($rows) > self::MAX_ROWS) {
            return ['ok' => false, 'error' => 'Bir planda en çok ' . self::MAX_ROWS . ' satır olabilir.'];
        }
        $out = [];
        $sum = 0;
        $downCount = 0;
        $seenIds = [];
        foreach (array_values($rows) as $n => $r) {
            if (!is_array($r)) {
                return ['ok' => false, 'error' => 'Plan satırı okunamadı.'];
            }
            $line = $n + 1;
            $id   = (int) ($r['id'] ?? 0);
            if ($id > 0) {
                if (!array_key_exists($id, $paidById) || isset($seenIds[$id])) {
                    return ['ok' => false, 'error' => "{$line}. satır bu plana ait değil."];
                }
                $seenIds[$id] = true;
            } else {
                $id = 0;
            }
            $kind = ($r['kind'] ?? 'taksit') === 'pesinat' ? 'pesinat' : 'taksit';
            if ($kind === 'pesinat') {
                $downCount++;
            }
            $date = self::validDate((string) ($r['due_date'] ?? ''));
            if ($date === null) {
                return ['ok' => false, 'error' => "{$line}. satırın vade tarihi geçersiz."];
            }
            $amount = self::parseLira($r['amount'] ?? 0);
            if ($amount <= 0) {
                return ['ok' => false, 'error' => "{$line}. satırın tutarı sıfırdan büyük olmalı."];
            }
            if ($id > 0 && $amount < (int) ceil((float) $paidById[$id] - 0.001)) {
                return ['ok' => false, 'error' => "{$line}. satıra " . self::money((float) $paidById[$id]) . ' ödeme alınmış; tutar bunun altına inemez.'];
            }
            $sum  += $amount;
            $out[] = ['id' => $id, 'kind' => $kind, 'due_date' => $date, 'amount' => $amount, 'pinned' => !empty($r['pinned'])];
        }
        if ($downCount > 1) {
            return ['ok' => false, 'error' => 'Planda yalnızca bir peşinat satırı olabilir.'];
        }
        foreach ($paidById as $pid => $paid) {
            if ($paid > 0.0001 && !isset($seenIds[$pid])) {
                return ['ok' => false, 'error' => 'Ödeme alınmış bir satır plandan çıkarılamaz.'];
            }
        }
        if ($sum !== $agreed) {
            return ['ok' => false, 'error' => 'Plan toplamı (' . self::money($sum) . ') anlaşılan fiyata (' . self::money($agreed) . ') eşit olmalı.'];
        }
        return ['ok' => true, 'rows' => self::sortRows($out)];
    }

    /** Peşinat önce, sonra vade sırası (aynı vadede gelen sıra korunur). */
    public static function sortRows(array $rows): array
    {
        $idx = 0;
        foreach ($rows as &$r) {
            $r['_i'] = $idx++;
        }
        unset($r);
        usort($rows, static function (array $a, array $b): int {
            $ka = $a['kind'] === 'pesinat' ? 0 : 1;
            $kb = $b['kind'] === 'pesinat' ? 0 : 1;
            return [$ka, $a['due_date'], $a['_i']] <=> [$kb, $b['due_date'], $b['_i']];
        });
        foreach ($rows as &$r) {
            unset($r['_i']);
        }
        unset($r);
        return $rows;
    }

    // ----------------------------------------------------------------
    // ROZET & BİÇİM
    // ----------------------------------------------------------------

    /**
     * Satır durum rozeti.
     * @return array{label:string,tone:string,key:string}
     */
    public static function badge(array $row, ?string $today = null, int $upcomingDays = self::UPCOMING_DAYS): array
    {
        $today  = $today ?? date('Y-m-d');
        $amount = (float) ($row['amount'] ?? 0);
        $paid   = (float) ($row['paid_amount'] ?? 0);
        $due    = (string) ($row['due_date'] ?? '');
        $status = (string) ($row['status'] ?? '');

        if ($status === 'cancelled') {
            return ['label' => 'İptal', 'tone' => 'gray', 'key' => 'cancelled'];
        }
        if ($amount > 0 && $paid >= $amount - 0.004) {
            $d = !empty($row['last_payment_date']) ? ' · ' . date('d.m.Y', strtotime((string) $row['last_payment_date'])) : '';
            return ['label' => 'Ödendi' . $d, 'tone' => 'green', 'key' => 'paid'];
        }
        $days = (int) floor((strtotime($today) - strtotime($due)) / 86400);
        if ($paid > 0.004) {
            $label = 'Kısmi ödendi · ' . self::money($paid, false) . ' / ' . self::money($amount, false);
            if ($days > 0) {
                $label .= ' · ' . $days . ' gün gecikmiş';
            }
            return ['label' => $label, 'tone' => $days > 0 ? 'red' : 'amber', 'key' => 'partial'];
        }
        if ($days > 0) {
            return ['label' => 'Gecikmiş · ' . $days . ' gün', 'tone' => 'red', 'key' => 'overdue'];
        }
        if (-$days <= $upcomingDays) {
            return ['label' => 'Yaklaşıyor', 'tone' => 'amber', 'key' => 'upcoming'];
        }
        return ['label' => 'Bekliyor', 'tone' => 'gray', 'key' => 'pending'];
    }

    /** 85000 → "85.000 ₺" */
    public static function money(float|int $v, bool $symbol = true): string
    {
        $s = number_format((float) $v, (abs((float) $v - round((float) $v)) > 0.004) ? 2 : 0, ',', '.');
        return $symbol ? $s . ' ₺' : $s;
    }

    /** Satır adı: Peşinat / 3. Taksit */
    public static function rowLabel(string $kind, int $no): string
    {
        return $kind === 'pesinat' ? 'Peşinat' : $no . '. Taksit';
    }

    /** IBAN: boşluksuz büyük harf, TR + 24 rakam (boş geçerli). */
    public static function normalizeIban(string $iban): ?string
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', $iban));
        if ($iban === '') {
            return '';
        }
        return preg_match('/^TR\d{24}$/', $iban) ? $iban : null;
    }

    // ----------------------------------------------------------------
    // VERİ OKUMA
    // ----------------------------------------------------------------

    /** Öğrencinin bu dönemdeki ücret planı (v2) — yoksa null. */
    public static function contractFor(\PDO $db, int $studentId, ?int $termId): ?array
    {
        if (!$termId) {
            return null;
        }
        $st = $db->prepare("
            SELECT * FROM contracts
            WHERE student_id = ? AND term_id = ? AND plan_status IS NOT NULL
              AND (status IS NULL OR status <> 'cancelled' OR plan_status = 'kapali')
              " . (SchemaCache::columnExists($db, 'contracts', 'deleted_at') ? 'AND deleted_at IS NULL' : '') . "
            ORDER BY (plan_status = 'kapali') ASC, id DESC LIMIT 1
        ");
        $st->execute([$studentId, $termId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    /** Eski (v2 olmayan) sözleşme sayısı — temiz başlangıç uyarısı için. */
    public static function legacyContractCount(\PDO $db, int $studentId): int
    {
        try {
            $st = $db->prepare("
                SELECT COUNT(*) FROM contracts WHERE student_id = ? AND plan_status IS NULL
                  AND (status IS NULL OR status <> 'cancelled')
                  " . (SchemaCache::columnExists($db, 'contracts', 'deleted_at') ? 'AND deleted_at IS NULL' : '') . "
            ");
            $st->execute([$studentId]);
            return (int) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Planın satırları (iptal olmayanlar), son ödeme tarihiyle. */
    public static function rowsFor(\PDO $db, int $contractId, bool $withCancelled = false): array
    {
        $st = $db->prepare("
            SELECT i.id, i.installment_no, i.kind, i.is_pinned, i.due_date, i.amount,
                   COALESCE(i.paid_amount, 0) AS paid_amount, i.status,
                   " . (SchemaCache::tableExists($db, 'payment_allocations') && SchemaCache::columnExists($db, 'payments', 'is_void')
                       ? "(SELECT MAX(p.payment_date) FROM payment_allocations a JOIN payments p ON p.id = a.payment_id AND p.is_void = 0 WHERE a.installment_id = i.id)"
                       : "(SELECT MAX(p.payment_date) FROM payments p WHERE p.installment_id = i.id)") . " AS last_payment_date
            FROM installments i
            WHERE i.contract_id = ? " . ($withCancelled ? '' : "AND i.status <> 'cancelled'") . "
            ORDER BY (i.kind = 'pesinat') DESC, i.due_date ASC, i.installment_no ASC, i.id ASC
        ");
        $st->execute([$contractId]);
        return $st->fetchAll();
    }

    /**
     * Özet şerit: Anlaşılan · Ödenen · Kalan · Geciken
     * @return array{agreed:float,paid:float,remaining:float,overdue:float}
     */
    public static function summary(?array $contract, array $rows, ?string $today = null): array
    {
        $today  = $today ?? date('Y-m-d');
        $agreed = (float) ($contract['agreed_amount'] ?? 0);
        $paid = 0.0;
        $overdue = 0.0;
        foreach ($rows as $r) {
            if (($r['status'] ?? '') === 'cancelled') {
                continue;
            }
            $p = (float) ($r['paid_amount'] ?? 0);
            $paid += $p;
            if ((string) $r['due_date'] < $today) {
                $overdue += max(0.0, (float) $r['amount'] - $p);
            }
        }
        if (($contract['plan_status'] ?? '') === 'kapali') {
            // Kapatılan kayıtta borç kalmaz (kalan satırlar iptal edildi).
            return ['agreed' => $agreed, 'paid' => round($paid, 2), 'remaining' => 0.0, 'overdue' => 0.0];
        }
        return [
            'agreed'    => $agreed,
            'paid'      => round($paid, 2),
            'remaining' => round(max(0.0, $agreed - $paid), 2),
            'overdue'   => round($overdue, 2),
        ];
    }

    public static function priceHistory(\PDO $db, int $contractId): array
    {
        $st = $db->prepare("
            SELECT h.*, u.first_name, u.last_name
            FROM contract_price_history h
            LEFT JOIN users u ON u.id = h.changed_by
            WHERE h.contract_id = ?
            ORDER BY h.changed_at DESC, h.id DESC
        ");
        $st->execute([$contractId]);
        return $st->fetchAll();
    }

    public static function documents(\PDO $db, int $studentId): array
    {
        $st = $db->prepare("
            SELECT d.*, u.first_name, u.last_name, t.name AS term_name
            FROM contract_documents d
            LEFT JOIN users u ON u.id = d.uploaded_by
            LEFT JOIN terms t ON t.id = d.term_id
            WHERE d.student_id = ? AND d.deleted_at IS NULL
            ORDER BY d.uploaded_at DESC, d.id DESC
        ");
        $st->execute([$studentId]);
        return $st->fetchAll();
    }

    /** Ödeme yöntemleri (aktif olanlar veya tümü) */
    public static function paymentMethods(\PDO $db, bool $activeOnly = false): array
    {
        $sql = "SELECT pm.*, ca.name AS account_name
                FROM payment_methods pm
                LEFT JOIN cash_accounts ca ON ca.id = pm.default_account_id"
             . ($activeOnly ? " WHERE pm.is_active = 1" : '')
             . " ORDER BY pm.is_system DESC, pm.sort_order, pm.name";
        return $db->query($sql)->fetchAll();
    }

    public static function cashAccounts(\PDO $db, bool $activeOnly = false): array
    {
        $sql = "SELECT * FROM cash_accounts"
             . ($activeOnly ? " WHERE is_active = 1" : '')
             . " ORDER BY is_active DESC, sort_order, name";
        return $db->query($sql)->fetchAll();
    }

    /** İmzalı sözleşme dosyalarının saklandığı (web'e kapalı) klasör */
    public static function docDir(): string
    {
        return APP_ROOT . '/storage/contract_docs';
    }
}
