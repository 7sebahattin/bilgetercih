<?php
/**
 * CashLedger — Günlük kasa defteri, müdüre devir ve aylık döküm (v73, kullanıcı kararı).
 *
 * KARARLAR (kullanıcı onayı 2026-12-21, 12 soru «önerilen» yanıtlandı)
 *  1. Kurum müdürü = Yönetici rolü (+ Süper Admin): tüm defteri görür, kasayı devralır, günü yeniden açar.
 *     Kurucu rolü yalnız BAKAR (işlem yapamaz). Diğer herkes (muhasebe) «kısıtlı muhasebeci»dir.
 *  2. Devir: muhasebeci gün sonu nakdi sayıp kapatır → müdür panelde «Teslim aldım» der, tutarı yazar →
 *     nakit kasalardaki sayılan tutar (bırakılan bozukluk hariç) «MÜDÜR KASASI» hesabına aktarılır.
 *  3. Bozukluk: müdür ertesi gün için tutar bırakabilir (varsayılan 0); muhasebecinin sayfası bununla açılır.
 *  4. Açık gün: muhasebeci o günün tüm giriş/çıkışlarını, açılışı ve beklenen kasayı görür (kör sayım ayarı açıksa
 *     beklenen gizlenir).
 *  5. Kapanan günü muhasebeci açamaz; kapanış fişi yalnız kapatırken yazdırılır; «günü yeniden aç» yalnız müdür.
 *  6. Banka/POS: muhasebeci o gün girenleri görür, bakiyesini görmez.
 *  7. Muhasebeciden Kasa Raporu, Açık/Fazla Geçmişi, Excel'ler, panodaki aylık kutular kalkar; Tahsilatlar yalnız bugün.
 *  8. Müdür teslim almazsa muhasebeci devam eder; bekleyen devir müdür ekranında + bildirimde durur; sayım farkında
 *     açıklama zorunlu; «devir farkı» yalnız müdür/Süper Admin görür.
 *  9–12. Aylık döküm: yalnız toplamlar; müdür «Ayı kapat» der, döküm saklanır (cash_month_reports); kurucu yalnız
 *     kesinleşmiş ayı görür; yeniden açma gerekçeli, yeni döküm «DÜZELTİLDİ» notuyla.
 *
 * MUHASEBE: devir hareketleri (source_type devir / devir_farki) hedef günün DEVREDEN tutarına katılır
 *  (FinanceCash::daySummary): muhasebecinin günü yalnız bırakılan bozuklukla açılır, devir giriş/çıkış sayılmaz.
 *  Devir hareketi, günün kilitli olmaması için «bir sonraki açık gün»e (en geç bugün) yazılır.
 *
 * ŞEMA yalnız Migrasyon Merkezi › «cash_ledger» kartıyla kurulur (apply). Kart çalışana kadar ready() false:
 *  kasa bugünkü gibi çalışır, hiçbir kısıt/ek ekran devreye girmez. Bu sınıf veri silmez.
 */
require_once __DIR__ . '/SchemaCache.php';

final class CashLedger
{
    public const TABLES = ['cash_handovers', 'cash_month_reports', 'cash_ledger_settings'];

    public const BOX_KEY  = 'mudur';
    public const BOX_NAME = 'MÜDÜR KASASI';

    public const SETTING_BLIND = 'blind_count';

    /** Menü için: layouts/main.php istek başında doldurur (navigasyon kodu DB'ye dokunmaz) */
    public static ?bool $navReady = null;

    private static ?bool $ready = null;

    // ----------------------------------------------------------------
    // ROL
    // ----------------------------------------------------------------

    /** 'manager' (Yönetici/Süper Admin), 'founder' (Kurucu; işlem düğmelerini yetkileri açar), 'accountant' (diğerleri). */
    public static function mode(): string
    {
        if (!Auth::check()) {
            return 'accountant';
        }
        // Devir ya da ay kapatma yetkisi verilen her rol (v91) müdür görünümünü alır; düğmeleri kendi yetkileri açar
        if (Auth::role() === 'admin' || Auth::family() === 'yonetici'
            || Auth::can('finance_cash_handover') || Auth::can('finance_cash_month')) {
            return 'manager';
        }
        if (Auth::family() === 'kurucu') {
            return 'founder';
        }
        return 'accountant';
    }

    public static function isManager(): bool
    {
        return self::mode() === 'manager';
    }

    /** Kısıtlı muhasebeci görünümü açık mı (kart çalışmış + kullanıcı müdür/kurucu değil)? */
    public static function limited(\PDO $db): bool
    {
        return self::mode() === 'accountant' && self::ready($db);
    }

    // ----------------------------------------------------------------
    // ŞEMA
    // ----------------------------------------------------------------

    public static function missing(\PDO $db): array
    {
        $missing = [];
        foreach (self::TABLES as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                $missing[] = $t . ' tablosu';
            }
        }
        if (!SchemaCache::tableExists($db, 'cash_accounts') || !SchemaCache::columnExists($db, 'cash_accounts', 'role_key')) {
            $missing[] = 'cash_accounts.role_key';
        }
        return $missing;
    }

    public static function ready(\PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = class_exists('FinanceCash') && FinanceCash::ready($db) && self::missing($db) === [];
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

    /** Migrasyon kartı: idempotent; veriye dokunmaz, yalnız ekler. */
    public static function apply(\PDO $db): string
    {
        if (!SchemaCache::tableExists($db, 'cash_accounts') || !FinanceCash::ready($db)) {
            throw new \RuntimeException('Önce «Finans v2» kartı çalıştırılmalı (kasa tabloları yok).');
        }
        $actions = [];
        if (!SchemaCache::columnExists($db, 'cash_accounts', 'role_key')) {
            $db->exec("ALTER TABLE cash_accounts ADD COLUMN `role_key` VARCHAR(20) NULL DEFAULT NULL");
            $actions[] = 'cash_accounts.role_key';
        }
        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_handovers (
                id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                closing_id      INT UNSIGNED NOT NULL,
                close_date      DATE NOT NULL,
                cash_total      DECIMAL(14,2) NOT NULL DEFAULT 0,
                status          VARCHAR(12) NOT NULL DEFAULT 'bekliyor',
                received_amount DECIMAL(14,2) NULL DEFAULT NULL,
                float_left      DECIMAL(14,2) NULL DEFAULT NULL,
                diff            DECIMAL(14,2) NULL DEFAULT NULL,
                diff_note       VARCHAR(500) NULL DEFAULT NULL,
                move_date       DATE NULL DEFAULT NULL,
                received_by     INT UNSIGNED NULL DEFAULT NULL,
                received_at     DATETIME NULL DEFAULT NULL,
                created_by      INT UNSIGNED NULL DEFAULT NULL,
                created_at      DATETIME NOT NULL,
                KEY idx_chand_status (status, close_date),
                KEY idx_chand_closing (closing_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_month_reports (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                ym            CHAR(7) NOT NULL,
                version       INT UNSIGNED NOT NULL DEFAULT 1,
                payload       MEDIUMTEXT NOT NULL,
                note          VARCHAR(200) NULL DEFAULT NULL,
                closed_by     INT UNSIGNED NULL DEFAULT NULL,
                closed_at     DATETIME NOT NULL,
                reopened_at   DATETIME NULL DEFAULT NULL,
                reopened_by   INT UNSIGNED NULL DEFAULT NULL,
                reopen_reason VARCHAR(500) NULL DEFAULT NULL,
                UNIQUE KEY uq_cmonth_version (ym, version)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $db->exec("
            CREATE TABLE IF NOT EXISTS cash_ledger_settings (
                k          VARCHAR(40) NOT NULL PRIMARY KEY,
                v          VARCHAR(255) NOT NULL DEFAULT '',
                updated_by INT UNSIGNED NULL DEFAULT NULL,
                updated_at DATETIME NULL DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'cash_handovers, cash_month_reports, cash_ledger_settings';

        SchemaCache::forget();
        $has = (int) $db->query("SELECT COUNT(*) FROM cash_accounts WHERE role_key = '" . self::BOX_KEY . "'")->fetchColumn();
        if ($has === 0) {
            $db->prepare("INSERT INTO cash_accounts (name, type, opening_balance, sort_order, is_active, role_key, created_at, updated_at) VALUES (?, 'kasa', 0, 9000, 1, ?, NOW(), NOW())")
               ->execute([self::BOX_NAME, self::BOX_KEY]);
            $actions[] = self::BOX_NAME . ' hesabı eklendi';
        }
        self::resetCache();
        return 'Kasa defteri hazır: ' . implode('; ', $actions) . '.';
    }

    // ----------------------------------------------------------------
    // AYAR (kör sayım)
    // ----------------------------------------------------------------

    public static function setting(\PDO $db, string $key, string $default = ''): string
    {
        if (!self::ready($db)) {
            return $default;
        }
        $st = $db->prepare("SELECT v FROM cash_ledger_settings WHERE k = ?");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : (string) $v;
    }

    public static function setSetting(\PDO $db, string $key, string $value, ?int $userId): void
    {
        $db->prepare("INSERT INTO cash_ledger_settings (k, v, updated_by, updated_at) VALUES (?, ?, ?, NOW())
                      ON DUPLICATE KEY UPDATE v = VALUES(v), updated_by = VALUES(updated_by), updated_at = NOW()")
           ->execute([$key, mb_substr($value, 0, 255), $userId]);
    }

    public static function blindCount(\PDO $db): bool
    {
        return self::setting($db, self::SETTING_BLIND, '0') === '1';
    }

    // ----------------------------------------------------------------
    // HESAP / HAREKET SÜZGEÇLERİ (saf + DB)
    // ----------------------------------------------------------------

    /** MÜDÜR KASASI hesap id'si (yoksa null). */
    public static function boxAccountId(\PDO $db): ?int
    {
        if (!self::ready($db)) {
            return null;
        }
        $id = $db->query("SELECT id FROM cash_accounts WHERE role_key = '" . self::BOX_KEY . "' ORDER BY id LIMIT 1")->fetchColumn();
        return $id ? (int) $id : null;
    }

    /** Hesap listesinden müdür kasasını çıkarır (muhasebeci/gün sonu sayımı için). @param array<int,array> $accounts id=>satır ya da liste */
    public static function withoutBox(\PDO $db, array $accounts): array
    {
        $box = self::boxAccountId($db);
        if ($box === null) {
            return $accounts;
        }
        $out = [];
        foreach ($accounts as $k => $a) {
            $id = (int) ($a['id'] ?? $k);
            if ($id !== $box) {
                $out[$k] = $a;
            }
        }
        return $out;
    }

    /**
     * Kısıtlı muhasebeci hareketleri: müdür kasasına ve devir kayıtlarına ait satırlar gizlenir (saf).
     * @param array<int,array<string,mixed>> $moves
     */
    public static function filterMovesForAccountant(array $moves, ?int $boxId): array
    {
        return array_values(array_filter($moves, static function (array $m) use ($boxId): bool {
            if (in_array((string) ($m['source_type'] ?? ''), FinanceCash::DEVIR_SOURCES, true)) {
                return false;
            }
            return $boxId === null || (int) ($m['account_id'] ?? 0) !== $boxId;
        }));
    }

    /**
     * Muhasebeci günü kapatabilir mi / görebilir mi? İzinli günler: son kilitli günden sonrası ile bugün arası (saf).
     */
    public static function accountantDateAllowed(string $date, ?string $lockedUntil, string $today): bool
    {
        return $date <= $today && ($lockedUntil === null || $date > $lockedUntil);
    }

    /** Muhasebecinin açılabilir günü: bugün kapanmadıysa bugün, yoksa null (saf). */
    public static function accountantDefaultDate(?string $lockedUntil, string $today): ?string
    {
        return ($lockedUntil === null || $today > $lockedUntil) ? $today : null;
    }

    // ----------------------------------------------------------------
    // DEVİR
    // ----------------------------------------------------------------

    /**
     * Devir planı (saf). Her nakit kasanın sayılan tutarı müdür kasasına aktarılır; bırakılan bozukluk
     * ilk nakit kasada (sıralamada ilk) kalır. Sayım farkı = sayılan toplam − müdürün teslim aldığı tutar.
     * @param array<int,float|int|string> $counted hesap id => sayılan (sıralı: ilki bozukluk kasası)
     * @return array{total:float,moved:float,float:float,received:float,diff:float,transfers:array<int,float>}
     */
    public static function handoverPlan(array $counted, float $received, float $float): array
    {
        if (!$counted) {
            throw new \DomainException('Devredilecek nakit kasa yok.');
        }
        if ($received < 0 || $float < 0) {
            throw new \DomainException('Tutarlar eksi olamaz.');
        }
        $total = 0.0;
        $transfers = [];
        $first = true;
        foreach ($counted as $aid => $c) {
            $c = max(0.0, round((float) $c, 2));
            $total += $c;
            if ($first) {
                if ($float > $c + 0.004) {
                    throw new \DomainException('Bırakılan bozukluk, ilk nakit kasanın sayılan tutarından (' . FinanceV2::money($c) . ') fazla olamaz.');
                }
                $c -= $float;
                $first = false;
            }
            $transfers[(int) $aid] = round($c, 2);
        }
        $total = round($total, 2);
        return [
            'total'     => $total,
            'moved'     => round($total - $float, 2),
            'float'     => round($float, 2),
            'received'  => round($received, 2),
            'diff'      => round($total - $received, 2),
            'transfers' => $transfers,
        ];
    }

    /** Devir hareketlerinin yazılacağı gün: bir sonraki açık gün, en geç bugün (saf). */
    public static function nextOpenDate(?string $lockedUntil, string $today): string
    {
        if ($lockedUntil === null || $lockedUntil < $today) {
            return $today;
        }
        return date('Y-m-d', strtotime($lockedUntil . ' +1 day'));
    }

    /** Gün kapanınca bekleyen devir kaydı açar ve müdürlere bildirim yollar. @return ?int devir id */
    public static function onClosed(\PDO $db, int $closingId, string $date, ?int $userId): ?int
    {
        if (!self::ready($db)) {
            return null;
        }
        $lines = self::cashLines($db, $closingId);
        $total = 0.0;
        foreach ($lines as $c) {
            $total += max(0.0, (float) $c);
        }
        if ($total <= 0.0) {
            return null;
        }
        $has = $db->prepare("SELECT id FROM cash_handovers WHERE closing_id = ? LIMIT 1");
        $has->execute([$closingId]);
        if ($has->fetchColumn()) {
            return null;
        }
        $db->prepare("INSERT INTO cash_handovers (closing_id, close_date, cash_total, status, created_by, created_at) VALUES (?, ?, ?, 'bekliyor', ?, NOW())")
           ->execute([$closingId, $date, round($total, 2), $userId]);
        $hid = (int) $db->lastInsertId();
        self::notify($db, ['admin', 'yonetici'], 'cash_handover',
            'Kasa devri bekliyor: ' . date('d.m.Y', strtotime($date)) . ' · ' . FinanceV2::money($total),
            'cash_handover_' . $hid, '/panel/kasa');
        return $hid;
    }

    /** Günün yeniden açılması: bekleyen devir iptal olur; teslim alınmış devir varsa açılamaz (DomainException). */
    public static function guardReopen(\PDO $db, int $closingId): void
    {
        if (!self::ready($db)) {
            return;
        }
        $st = $db->prepare("SELECT status FROM cash_handovers WHERE closing_id = ? ORDER BY id DESC LIMIT 1");
        $st->execute([$closingId]);
        if ($st->fetchColumn() === 'teslim') {
            throw new \DomainException('Bu günün nakdi müdür tarafından teslim alındı; devir tamamlanmış günü yeniden açmak için önce Süper Admin\'e danışın.');
        }
    }

    public static function onReopened(\PDO $db, int $closingId): void
    {
        if (!self::ready($db)) {
            return;
        }
        $db->prepare("UPDATE cash_handovers SET status = 'iptal' WHERE closing_id = ? AND status = 'bekliyor'")->execute([$closingId]);
    }

    /** Kapanıştaki nakit kasa satırları: hesap id => sayılan (müdür kasası hariç, sıralı). @return array<int,float> */
    public static function cashLines(\PDO $db, int $closingId): array
    {
        $st = $db->prepare("
            SELECT l.account_id, l.counted
            FROM cash_closing_lines l JOIN cash_accounts a ON a.id = l.account_id
            WHERE l.closing_id = ? AND a.type = 'kasa' AND (a.role_key IS NULL OR a.role_key <> ?)
            ORDER BY a.sort_order, a.name, a.id
        ");
        $st->execute([$closingId, self::BOX_KEY]);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['account_id']] = (float) $r['counted'];
        }
        return $out;
    }

    /** Teslim alınmayı bekleyen en son devir (kapanışı hâlâ geçerli olan). */
    public static function pending(\PDO $db): ?array
    {
        if (!self::ready($db)) {
            return null;
        }
        $r = $db->query("
            SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) AS closed_by_name
            FROM cash_handovers h
            JOIN cash_closings c ON c.id = h.closing_id AND c.reopened_at IS NULL
            LEFT JOIN users u ON u.id = c.closed_by
            WHERE h.status = 'bekliyor'
            ORDER BY h.close_date DESC, h.id DESC LIMIT 1
        ")->fetch(\PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Son devirler (müdür ekranı). */
    public static function recent(\PDO $db, int $limit = 8): array
    {
        if (!self::ready($db)) {
            return [];
        }
        return $db->query("
            SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) AS received_by_name
            FROM cash_handovers h LEFT JOIN users u ON u.id = h.received_by
            WHERE h.status <> 'iptal'
            ORDER BY h.close_date DESC, h.id DESC LIMIT " . max(1, min(30, $limit))
        )->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Müdür teslim alır: nakit kasalardan müdür kasasına aktarım + varsa devir farkı.
     * @return array{id:int,plan:array,date:string}
     */
    public static function receive(\PDO $db, int $handoverId, float $received, float $float, string $note, ?int $userId, ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $box = self::boxAccountId($db);
        if ($box === null) {
            throw new \DomainException('MÜDÜR KASASI hesabı yok. Migrasyon Merkezi › «Kasa Defteri» kartını çalıştırın.');
        }
        if ($received > FinanceCash::MAX_AMOUNT || $float > FinanceCash::MAX_AMOUNT) {
            throw new \DomainException('Tutar çok büyük.');
        }
        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM cash_handovers WHERE id = ? FOR UPDATE");
            $st->execute([$handoverId]);
            $h = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$h || $h['status'] !== 'bekliyor') {
                throw new \DomainException('Bu devir artık bekleyen durumda değil.');
            }
            $latest = self::pending($db);
            if (!$latest || (int) $latest['id'] !== $handoverId) {
                throw new \DomainException('Daha yeni bir kapanışın devri var; sayfayı yenileyin.');
            }
            $plan = self::handoverPlan(self::cashLines($db, (int) $h['closing_id']), $received, $float);
            $note = trim($note);
            if (abs($plan['diff']) >= 0.005 && mb_strlen($note) < 3) {
                throw new \DomainException('Teslim alınan tutar sayılandan farklı (' . FinanceV2::money(abs($plan['diff'])) . ' ' . ($plan['diff'] > 0 ? 'eksik' : 'fazla') . '). Farkın açıklamasını yazın.');
            }
            $date = self::nextOpenDate(FinanceCash::lockedUntil($db), $today);
            $desc = 'Müdüre devir · ' . date('d.m.Y', strtotime((string) $h['close_date'])) . ' kapanışı';
            foreach ($plan['transfers'] as $aid => $amt) {
                if ($amt > 0) {
                    FinanceCash::addMovement($db, $aid, $date, 'cikis', $amt, 'devir', $handoverId, null, $desc, $userId);
                    FinanceCash::addMovement($db, $box, $date, 'giris', $amt, 'devir', $handoverId, null, $desc, $userId);
                }
            }
            if (abs($plan['diff']) >= 0.005) {
                FinanceCash::addMovement($db, $box, $date, $plan['diff'] > 0 ? 'cikis' : 'giris', abs($plan['diff']), 'devir_farki', $handoverId, null,
                    'Devir farkı · ' . $note, $userId);
            }
            $db->prepare("UPDATE cash_handovers SET status = 'teslim', received_amount = ?, float_left = ?, diff = ?, diff_note = ?, move_date = ?, received_by = ?, received_at = NOW() WHERE id = ?")
               ->execute([$plan['received'], $plan['float'], $plan['diff'], $note !== '' ? mb_substr($note, 0, 500) : null, $date, $userId, $handoverId]);
            $db->prepare("UPDATE cash_handovers SET status = 'devredildi' WHERE status = 'bekliyor' AND id <> ? AND close_date <= ?")
               ->execute([$handoverId, $h['close_date']]);
            $db->commit();
            return ['id' => $handoverId, 'plan' => $plan, 'date' => $date];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    // ----------------------------------------------------------------
    // AYLIK DÖKÜM
    // ----------------------------------------------------------------

    /** «2026-12» → [ilk gün, son gün] ya da null (saf). */
    public static function monthRange(string $ym): ?array
    {
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $ym, $m) || (int) $m[1] < 2000 || (int) $m[1] > 2100) {
            return null;
        }
        $first = $ym . '-01';
        return [$first, date('Y-m-t', strtotime($first))];
    }

    public static function monthLabel(string $ym): string
    {
        static $names = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
        return (int) substr($ym, 5, 2) >= 1 ? $names[(int) substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4) : $ym;
    }

    /** Ay kapatılabilir mi: ayın son günü (ve öncesi) kapanmış olmalı (saf). */
    public static function monthClosable(string $ym, ?string $lockedUntil): bool
    {
        $r = self::monthRange($ym);
        return $r !== null && $lockedUntil !== null && $lockedUntil >= $r[1];
    }

    /**
     * Dökümün içeriğini kurar (saf; öğrenci adı yok, yalnız toplamlar).
     * @param array $breakdown FinanceCashReport::breakdown (iptaller hariç, ayın hareketleri)
     * @param array<int,array{name:string,type:string,opening:float,closing:float}> $accounts
     * @param array{count:int,received:float,float:float,diff_short:float,diff_over:float} $handovers
     * @param array{short:float,over:float,days:int} $diffs sayım farkları (açık/fazla)
     * @param array{remaining:float,overdue:float,count:int,overdue_count:int} $debt
     */
    public static function buildPayload(string $ym, array $breakdown, array $accounts, array $handovers, array $diffs, array $debt, int $closedDays): array
    {
        $tahsilat = $iade = [];
        foreach ($breakdown['methods'] ?? [] as $name => $r) {
            if (($r['in'] ?? 0) > 0) {
                $tahsilat[$name] = round((float) $r['in'], 2);
            }
            if (($r['out'] ?? 0) > 0) {
                $iade[$name] = round((float) $r['out'], 2);
            }
        }
        $gider = [];
        foreach ($breakdown['categories'] ?? [] as $name => $r) {
            $net = (float) $r['out'] - (float) $r['in'];
            if (abs($net) > 0.004) {
                $gider[$name] = round($net, 2);
            }
        }
        $src = $breakdown['sources'] ?? [];
        $maas  = round((float) ($src['maas']['out'] ?? 0) - (float) ($src['maas']['in'] ?? 0), 2);
        $manIn = round((float) ($src['manuel']['in'] ?? 0), 2);
        $manOut = round((float) ($src['manuel']['out'] ?? 0), 2);
        return [
            'ym'           => $ym,
            'tahsilat'     => $tahsilat,
            'tahsilat_top' => round(array_sum($tahsilat), 2),
            'iade'         => $iade,
            'iade_top'     => round(array_sum($iade), 2),
            'gider'        => $gider,
            'gider_top'    => round(array_sum($gider), 2),
            'maas_top'     => $maas,
            'manuel_giris' => $manIn,
            'manuel_cikis' => $manOut,
            'hesaplar'     => array_values($accounts),
            'devir'        => [
                'adet'       => (int) $handovers['count'],
                'teslim'     => round((float) $handovers['received'], 2),
                'bozukluk'   => round((float) $handovers['float'], 2),
                'fark_eksik' => round((float) $handovers['diff_short'], 2),
                'fark_fazla' => round((float) $handovers['diff_over'], 2),
            ],
            'sayim'        => ['acik' => round((float) $diffs['short'], 2), 'fazla' => round((float) $diffs['over'], 2), 'gun' => (int) $diffs['days']],
            'alacak'       => [
                'kalan'         => round((float) $debt['remaining'], 2),
                'geciken'       => round((float) $debt['overdue'], 2),
                'ogrenci'       => (int) $debt['count'],
                'geciken_ogr'   => (int) $debt['overdue_count'],
            ],
            'kapanan_gun'  => $closedDays,
        ];
    }

    /** Dökümün Excel/yazdır tablosu için satırlar (saf): [[bölüm, kalem, tutar|metin], ...]. */
    public static function payloadRows(array $p): array
    {
        $rows = [['Bölüm', 'Kalem', 'Tutar (₺)']];
        $int = static fn($v): int => (int) round((float) $v);
        foreach ($p['tahsilat'] ?? [] as $k => $v) {
            $rows[] = ['Tahsilat (yönteme göre)', $k, $int($v)];
        }
        $rows[] = ['Tahsilat (yönteme göre)', 'TOPLAM', $int($p['tahsilat_top'] ?? 0)];
        foreach ($p['iade'] ?? [] as $k => $v) {
            $rows[] = ['İade ve iptaller', $k, $int($v)];
        }
        $rows[] = ['İade ve iptaller', 'TOPLAM', $int($p['iade_top'] ?? 0)];
        foreach ($p['gider'] ?? [] as $k => $v) {
            $rows[] = ['Gider (kategoriye göre)', $k, $int($v)];
        }
        $rows[] = ['Gider (kategoriye göre)', 'TOPLAM', $int($p['gider_top'] ?? 0)];
        $rows[] = ['Maaş', 'Ödenen maaş', $int($p['maas_top'] ?? 0)];
        $rows[] = ['Elle kayıt', 'Giriş', $int($p['manuel_giris'] ?? 0)];
        $rows[] = ['Elle kayıt', 'Çıkış', $int($p['manuel_cikis'] ?? 0)];
        foreach ($p['hesaplar'] ?? [] as $a) {
            $rows[] = ['Hesap · ay başı', (string) $a['name'], $int($a['opening'])];
            $rows[] = ['Hesap · ay sonu', (string) $a['name'], $int($a['closing'])];
        }
        $d = $p['devir'] ?? [];
        $rows[] = ['Müdüre devir', 'Devir sayısı', (int) ($d['adet'] ?? 0)];
        $rows[] = ['Müdüre devir', 'Teslim alınan', $int($d['teslim'] ?? 0)];
        $rows[] = ['Müdüre devir', 'Bırakılan bozukluk', $int($d['bozukluk'] ?? 0)];
        $rows[] = ['Müdüre devir', 'Devir farkı (eksik)', $int($d['fark_eksik'] ?? 0)];
        $rows[] = ['Müdüre devir', 'Devir farkı (fazla)', $int($d['fark_fazla'] ?? 0)];
        $s = $p['sayim'] ?? [];
        $rows[] = ['Gün sonu sayım farkı', 'Açık toplamı', $int($s['acik'] ?? 0)];
        $rows[] = ['Gün sonu sayım farkı', 'Fazla toplamı', $int($s['fazla'] ?? 0)];
        $a = $p['alacak'] ?? [];
        $rows[] = ['Öğrenci alacağı (döküm anı)', 'Kalan alacak', $int($a['kalan'] ?? 0)];
        $rows[] = ['Öğrenci alacağı (döküm anı)', 'Geciken tutar', $int($a['geciken'] ?? 0)];
        return $rows;
    }

    /** Ayın dökümünü canlı verilerden hesaplar (kaydetmez). */
    public static function computeMonth(\PDO $db, string $ym, ?int $termId): array
    {
        $r = self::monthRange($ym);
        if ($r === null) {
            throw new \DomainException('Geçersiz ay.');
        }
        [$from, $to] = $r;
        $rep = FinanceCashReport::report($db, $from, $to, ['iptal' => 'haric']);
        $after = date('Y-m-d', strtotime($to . ' +1 day'));
        $open  = FinanceCash::openings($db, $from);
        $close = FinanceCash::openings($db, $after);
        $accounts = [];
        foreach ($db->query("SELECT id, name, type FROM cash_accounts ORDER BY sort_order, name")->fetchAll(\PDO::FETCH_ASSOC) as $a) {
            $id = (int) $a['id'];
            $o = (float) ($open[$id] ?? 0);
            $c = (float) ($close[$id] ?? 0);
            if (abs($o) < 0.005 && abs($c) < 0.005) {
                continue;
            }
            $accounts[] = ['name' => (string) $a['name'], 'type' => (string) $a['type'], 'opening' => round($o, 2), 'closing' => round($c, 2)];
        }
        $h = ['count' => 0, 'received' => 0.0, 'float' => 0.0, 'diff_short' => 0.0, 'diff_over' => 0.0];
        $st = $db->prepare("SELECT received_amount, float_left, diff FROM cash_handovers WHERE status = 'teslim' AND DATE(received_at) BETWEEN ? AND ?");
        $st->execute([$from, $to]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $x) {
            $h['count']++;
            $h['received'] += (float) $x['received_amount'];
            $h['float']    += (float) $x['float_left'];
            $d = (float) $x['diff'];
            if ($d > 0) {
                $h['diff_short'] += $d;
            } else {
                $h['diff_over'] += -$d;
            }
        }
        $dt = FinanceCashReport::diffTotals(FinanceCashReport::closingDiffs($db, $from, $to, 0, false));
        $cst = $db->prepare("SELECT COUNT(*) FROM cash_closings WHERE reopened_at IS NULL AND close_date BETWEEN ? AND ?");
        $cst->execute([$from, $to]);
        $closed = (int) $cst->fetchColumn();
        $debt = FinanceCash::debtorTotals(FinanceCash::debtors($db, $termId, []));
        return self::buildPayload($ym, $rep['breakdown'], $accounts, $h, $dt, $debt, $closed);
    }

    /** Ayın geçerli (yeniden açılmamış) en son kesin dökümü. */
    public static function finalReport(\PDO $db, string $ym): ?array
    {
        if (!self::ready($db)) {
            return null;
        }
        $st = $db->prepare("
            SELECT r.*, CONCAT(u.first_name, ' ', u.last_name) AS closed_by_name
            FROM cash_month_reports r LEFT JOIN users u ON u.id = r.closed_by
            WHERE r.ym = ? AND r.reopened_at IS NULL ORDER BY r.version DESC LIMIT 1
        ");
        $st->execute([$ym]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        if ($r) {
            $r['data'] = json_decode((string) $r['payload'], true) ?: [];
        }
        return $r ?: null;
    }

    /** Aylık döküm kayıtları (tüm sürümler, yeniden açılanlar dahil). @param bool $finalOnly kurucu: yalnız geçerli son sürümler */
    public static function reports(\PDO $db, bool $finalOnly): array
    {
        if (!self::ready($db)) {
            return [];
        }
        $sql = "SELECT r.id, r.ym, r.version, r.note, r.closed_at, r.reopened_at, r.reopen_reason,
                       CONCAT(u.first_name, ' ', u.last_name) AS closed_by_name
                FROM cash_month_reports r LEFT JOIN users u ON u.id = r.closed_by"
            . ($finalOnly ? " WHERE r.reopened_at IS NULL" : "")
            . " ORDER BY r.ym DESC, r.version DESC";
        return $db->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Ayı kapatır: dökümü hesaplayıp saklar; ikinci kez kapatılan ay «DÜZELTİLDİ» notu alır. */
    public static function closeMonth(\PDO $db, string $ym, ?int $userId, ?int $termId): array
    {
        if (self::monthRange($ym) === null) {
            throw new \DomainException('Geçersiz ay.');
        }
        if (!self::monthClosable($ym, FinanceCash::lockedUntil($db))) {
            throw new \DomainException(self::monthLabel($ym) . ' kapatılamaz: ayın son günü henüz kasada kapatılmadı.');
        }
        if (self::finalReport($db, $ym)) {
            throw new \DomainException(self::monthLabel($ym) . ' zaten kesinleşmiş. Düzeltmek için önce gerekçeyle yeniden açın.');
        }
        $payload = self::computeMonth($db, $ym, $termId);
        $db->beginTransaction();
        try {
            $v = $db->prepare("SELECT COALESCE(MAX(version), 0) FROM cash_month_reports WHERE ym = ? FOR UPDATE");
            $v->execute([$ym]);
            $version = (int) $v->fetchColumn() + 1;
            $db->prepare("INSERT INTO cash_month_reports (ym, version, payload, note, closed_by, closed_at) VALUES (?, ?, ?, ?, ?, NOW())")
               ->execute([$ym, $version, json_encode($payload, JSON_UNESCAPED_UNICODE), $version > 1 ? 'DÜZELTİLDİ' : null, $userId]);
            $id = (int) $db->lastInsertId();
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        self::notify($db, ['kurucu'], 'cash_month',
            'Aylık kasa dökümü hazır: ' . self::monthLabel($ym) . ($version > 1 ? ' (düzeltildi)' : ''),
            'cash_month_' . $ym . '_' . $version, '/panel/kasa/aylik/' . $ym);
        return ['id' => $id, 'version' => $version, 'payload' => $payload];
    }

    /** Kesin ayı gerekçeyle yeniden açar (yeni döküm «DÜZELTİLDİ» notuyla çıkar). */
    public static function reopenMonth(\PDO $db, string $ym, string $reason, ?int $userId): array
    {
        $r = self::finalReport($db, $ym);
        if (!$r) {
            throw new \DomainException('Bu ay kesinleşmiş değil.');
        }
        $db->prepare("UPDATE cash_month_reports SET reopened_at = NOW(), reopened_by = ?, reopen_reason = ? WHERE id = ?")
           ->execute([$userId, mb_substr($reason, 0, 500), (int) $r['id']]);
        return $r;
    }

    // ----------------------------------------------------------------
    // BİLDİRİM
    // ----------------------------------------------------------------

    /** Rol(ler)deki aktif kullanıcılara panel bildirimi (aynı anahtarla tekrar yazılmaz). */
    private static function notify(\PDO $db, array $roles, string $type, string $title, string $key, string $url): void
    {
        try {
            $st = $db->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE "
                . Roles::familySql($db, $roles) . " AND u.status = 'active'");
            $ins = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, ?, ?, ?, ?)");
            $ids = [];
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $uid) {
                $ins->execute([(int) $uid, $type, mb_substr($title, 0, 200), $key, $url]);
                $ids[] = (int) $uid;
            }
            if ($ids && class_exists('WebPush')) {
                WebPush::queue($ids, $title, '', $url);
            }
        } catch (\Throwable $e) {
            error_log('CashLedger notify: ' . $e->getMessage());
        }
    }
}
