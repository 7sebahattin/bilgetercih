<?php
/**
 * TrashBin — Çöp Kutusu (v84, kullanıcı kararı)
 *
 * Sistemden silinen kayıtlar (duyuru, ödev, şube, ders, rol, maaş, gider, web sitesi içeriği…) silinmeden önce
 * satırlarının tam kopyası (ana satır + bağlı alt satırlar) trash_items tablosuna JSON olarak yazılır, ardından
 * gerçek DELETE çalışır. Böylece kayıt herkes için silinmiş olur (okuma sorgularına dokunmak gerekmez), yalnız
 * Süper Admin Çöp Kutusu'nda görür; 30 gün içinde «Geri Al» (aynı id'lerle geri yazılır) ya da «Kalıcı Sil» yapabilir.
 * 30 gün dolan kayıt kendiliğinden kalıcı silinir (`purgeExpired`: Çöp Kutusu açılışı + saatlik yedek cron'u).
 *
 * Kurallar:
 *  - Yazma yolu: `TrashBin::remove($db, $modul, $baslik, [[tablo, where, params], …], $meta)`. İlk parça ana kayıttır;
 *    alt parçalar (ör. ödev teslimleri) önce silinir, geri alırken ana kayıt önce yazılır.
 *  - Migrasyon kartı `trash_bin` çalışmadıysa `remove()` eskisi gibi doğrudan siler (çöpe yazmaz).
 *  - Pasif kullanıcılar burada DEĞİL (kendi sekmeleri, süresiz). Silinen mesajlar çöpe düşmez.
 *  - Gider/maaş: silinince kasa hareketi iptal edilir; geri alınınca o hareketler yeniden etkin olur (gün kapalıysa
 *    geri alma reddedilir). Web sitesi resimleri çöpteyken silinmez, kalıcı silmede silinir.
 *  - Eski soft-delete (deleted_at) kayıtları da 30 gün sonra kendiliğinden kalıcı silinir.
 */

if (!class_exists('SchemaCache', false) && file_exists(__DIR__ . '/SchemaCache.php')) {
    require_once __DIR__ . '/SchemaCache.php';
}

final class TrashBin
{
    public const TABLE = 'trash_items';
    public const DAYS  = 30;

    /** Modül anahtarı → Çöp Kutusu başlığı (sıra = ekrandaki sıra). */
    public const MODULES = [
        'on_kayit'          => 'Ön Kayıtlar',
        'duyuru'            => 'Duyurular',
        'rehberlik'         => 'Rehberlik Notları',
        'odev'              => 'Ödevler',
        'sinav'             => 'Sınavlar',
        'sube'              => 'Şubeler',
        'program_satiri'    => 'Ders Programı Satırları',
        'ders'              => 'Dersler',
        'donem'             => 'Dönemler',
        'rol'               => 'Roller',
        'etut'              => 'Etüt Saatleri',
        'maas'              => 'Maaşlar',
        'gider'             => 'Giderler',
        'gider_kategori'    => 'Gider Kategorileri',
        'sozlesme'          => 'Sözleşmeler',
        'sms_kural'         => 'SMS Hatırlatma Kuralları',
        'sms_sablon'        => 'SMS Şablonları',
        'ogrenci_tanim'     => 'Öğrenci Tanımları',
        'ogrenci_idareci_not' => 'Öğrenci İdareci Notları',
        'dp_surum'          => 'Ders Programı Yedekleri',
        'website'           => 'Web Sitesi İçerikleri',
        // Bursluluk (Antigravity bağlar; bkz. AGENTS.md › Devir notları)
        'bursluluk_basvuru' => 'Bursluluk Başvuruları',
        'bursluluk_salon'   => 'Bursluluk Salonları',
        'bursluluk_kurum'   => 'Bursluluk Kurum İçi Öğrenciler',
    ];

    /** Eski soft-delete (deleted_at) tabloları → modül anahtarı. */
    public const LEGACY_TABLES = [
        'announcements'  => 'duyuru',
        'guidance_notes' => 'rehberlik',
        'expenses'       => 'gider',
        'exams'          => 'sinav',
        'contracts'      => 'sozlesme',
    ];

    /**
     * Eski soft-delete satırı 30 günde kendiliğinden silinirken buralarda bağlı kaydı varsa SİLİNMEZ
     * (ödeme/taksit/sonuç kayıtları sahipsiz kalmasın); Süper Admin isterse elle kalıcı siler.
     */
    public const LEGACY_DEPENDENTS = [
        'contracts' => [
            ['installments', 'contract_id'], ['payments', 'contract_id'], ['refunds', 'contract_id'],
            ['contract_documents', 'contract_id'], ['contract_price_history', 'contract_id'],
        ],
        'exams' => [['exam_results', 'exam_id']],
    ];

    /** Kalıcı silmede dosyası silinebilecek klasörler (APP_ROOT'a göre). */
    public const FILE_DIRS = ['uploads/', 'storage/on_kayit/'];

    // ================================================================
    // ŞEMA
    // ================================================================

    public static function schemaSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS trash_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            module VARCHAR(40) NOT NULL,
            title VARCHAR(255) NOT NULL DEFAULT '',
            main_table VARCHAR(64) NOT NULL,
            main_id BIGINT NULL DEFAULT NULL,
            payload LONGTEXT NOT NULL,
            meta TEXT NULL,
            deleted_by INT UNSIGNED NULL DEFAULT NULL,
            deleted_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            KEY idx_trash_expires (expires_at),
            KEY idx_trash_module (module, deleted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    public static function apply(PDO $db): string
    {
        $existed = self::tableExists($db, self::TABLE);
        $db->exec(self::schemaSql());
        return $existed ? 'trash_items tablosu zaten vardı.' : 'trash_items tablosu kuruldu; silinen kayıtlar 30 gün Çöp Kutusu\'nda tutulur.';
    }

    public static function ready(PDO $db): bool
    {
        return self::tableExists($db, self::TABLE);
    }

    // ================================================================
    // SAF YARDIMCILAR
    // ================================================================

    public static function moduleLabel(string $module): string
    {
        return self::MODULES[$module] ?? $module;
    }

    /** Süresi dolmaya kalan tam gün (0 = bugün siliniyor). */
    public static function daysLeft(string $expiresAt, ?int $now = null): int
    {
        $ts = strtotime($expiresAt);
        if ($ts === false) {
            return 0;
        }
        $left = $ts - ($now ?? time());
        return $left <= 0 ? 0 : (int) ceil($left / 86400);
    }

    public static function expiresFrom(string $deletedAt): string
    {
        $ts = strtotime($deletedAt);
        return date('Y-m-d H:i:s', ($ts === false ? time() : $ts) + self::DAYS * 86400);
    }

    /** Kalıcı silmede silinebilecek güvenli dosya yolu mu? (FILE_DIRS altında, «..» yok) */
    public static function safeFile(string $path): bool
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            return false;
        }
        foreach (self::FILE_DIRS as $dir) {
            if (str_starts_with($path, $dir)) {
                return true;
            }
        }
        return false;
    }

    public const DAY_NAMES = [1 => 'PAZARTESİ', 2 => 'SALI', 3 => 'ÇARŞAMBA', 4 => 'PERŞEMBE', 5 => 'CUMA', 6 => 'CUMARTESİ', 7 => 'PAZAR'];

    /** Ders programı satırı başlığı: «12-A · MATEMATİK · PAZARTESİ 09:00». */
    public static function scheduleTitle(PDO $db, array $row): string
    {
        $class = $course = '';
        try {
            $st = $db->prepare("SELECT name FROM classes WHERE id = ?");
            $st->execute([(int) ($row['class_id'] ?? 0)]);
            $class = (string) ($st->fetchColumn() ?: '');
            $st = $db->prepare("SELECT name FROM courses WHERE id = ?");
            $st->execute([(int) ($row['course_id'] ?? 0)]);
            $course = (string) ($st->fetchColumn() ?: '');
        } catch (\Throwable $e) {
            // ad okunamazsa başlık kısa kalır
        }
        $day  = self::DAY_NAMES[(int) ($row['day_of_week'] ?? 0)] ?? '';
        $time = substr((string) ($row['time_start'] ?? ''), 0, 5);
        $parts = array_filter([$class, $course, trim($day . ' ' . $time)], static fn($p) => $p !== '');
        return $parts ? implode(' · ', $parts) : 'Ders programı satırı';
    }

    /** Başlığı tek satıra indirip kısaltır. */
    public static function cleanTitle(string $title): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        if ($t === '') {
            $t = 'Kayıt';
        }
        return mb_substr($t, 0, 250);
    }

    // ================================================================
    // YAZMA
    // ================================================================

    /**
     * Kaydı çöpe taşır ve siler. Kart çalışmadıysa yalnız siler.
     *
     * @param array<int,array{0:string,1:string,2:array}> $parts [tablo, WHERE ifadesi, parametreler]; ilki ana kayıt
     * @param array<string,mixed> $meta   ör. ['files'=>['uploads/x.jpg'], 'cash'=>[12,13]]
     * @return int|null çöp kaydının id'si (çöpe yazılmadıysa null)
     */
    public static function remove(PDO $db, string $module, string $title, array $parts, array $meta = [], ?int $userId = null): ?int
    {
        if (!$parts) {
            return null;
        }
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $trashId = self::ready($db) ? self::stash($db, $module, $title, $parts, $meta, $userId) : null;
            try {
                foreach (array_reverse($parts) as [$table, $where, $params]) {
                    self::assertIdent($table);
                    $db->prepare("DELETE FROM `{$table}` WHERE {$where}")->execute(array_values($params));
                }
            } catch (\Throwable $e) {
                // Dış işlem sürüyorsa (çağıran hatayı yakalayıp devam edebilir) çöp kaydı geride kalmasın.
                if (!$own && $trashId) {
                    try { $db->prepare("DELETE FROM trash_items WHERE id = ?")->execute([$trashId]); } catch (\Throwable $ignore) {}
                }
                throw $e;
            }
            if ($own) {
                $db->commit();
            }
            return $trashId;
        } catch (\Throwable $e) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Satırları çöpe yazar (silmez). Ana kayıt yoksa null. */
    public static function stash(PDO $db, string $module, string $title, array $parts, array $meta = [], ?int $userId = null): ?int
    {
        $payload = [];
        $mainTable = (string) $parts[0][0];
        $mainId    = null;
        foreach ($parts as $i => [$table, $where, $params]) {
            self::assertIdent($table);
            $st = $db->prepare("SELECT * FROM `{$table}` WHERE {$where}");
            $st->execute(array_values($params));
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if ($i === 0) {
                if (!$rows) {
                    return null;
                }
                $mainId = isset($rows[0]['id']) && is_numeric($rows[0]['id']) ? (int) $rows[0]['id'] : null;
            }
            if ($rows) {
                $payload[] = ['table' => $table, 'rows' => $rows];
            }
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            throw new \RuntimeException('Silinen kayıt çöp kutusuna yazılamadı.');
        }
        $metaJson = $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
        $now = date('Y-m-d H:i:s');
        $db->prepare("INSERT INTO trash_items (module, title, main_table, main_id, payload, meta, deleted_by, deleted_at, expires_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
           ->execute([$module, self::cleanTitle($title), $mainTable, $mainId, $json, $metaJson ?: null,
                      $userId ?: null, $now, self::expiresFrom($now)]);
        return (int) $db->lastInsertId();
    }

    // ================================================================
    // GERİ AL / KALICI SİL
    // ================================================================

    /** @return array<string,mixed>|null */
    public static function find(PDO $db, int $id): ?array
    {
        $st = $db->prepare("SELECT * FROM trash_items WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /**
     * Kaydı aynı id'lerle geri yazar ve çöpten çıkarır.
     * @throws \DomainException kullanıcıya gösterilecek nedenle
     * @return array<string,mixed> çöp satırı
     */
    public static function restore(PDO $db, int $id): array
    {
        $item = self::find($db, $id);
        if (!$item) {
            throw new \DomainException('Kayıt çöp kutusunda bulunamadı.');
        }
        $payload = json_decode((string) $item['payload'], true);
        if (!is_array($payload) || !$payload) {
            throw new \DomainException('Kaydın kopyası okunamadı; geri alınamaz.');
        }
        $meta = json_decode((string) ($item['meta'] ?? ''), true) ?: [];

        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            foreach ($payload as $part) {
                $table = (string) ($part['table'] ?? '');
                self::assertIdent($table);
                if (!self::tableExists($db, $table)) {
                    throw new \DomainException('«' . $table . '» tablosu artık yok; kayıt geri alınamaz.');
                }
                $cols = array_flip(self::columns($db, $table));
                foreach ((array) ($part['rows'] ?? []) as $row) {
                    $row = array_intersect_key((array) $row, $cols);
                    if (!$row) {
                        continue;
                    }
                    if (isset($row['id']) && self::idTaken($db, $table, $row['id'])) {
                        throw new \DomainException('Aynı numaralı kayıt yeniden oluşturulmuş; geri alınamaz.');
                    }
                    $names = array_keys($row);
                    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $names) . '`) VALUES ('
                         . implode(', ', array_fill(0, count($names), '?')) . ')';
                    try {
                        $db->prepare($sql)->execute(array_values($row));
                    } catch (\PDOException $e) {
                        throw new \DomainException('Kayıt geri yazılamadı: bağlı olduğu kayıt (ör. şube, ders, öğrenci) silinmiş ya da aynı kayıt zaten var.');
                    }
                }
            }
            self::reviveCash($db, (array) ($meta['cash'] ?? []));
            $db->prepare("DELETE FROM trash_items WHERE id = ?")->execute([$id]);
            if ($own) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $item;
    }

    /** Silmede iptal edilen kasa hareketlerini yeniden etkin yapar (gün kapalıysa DomainException). */
    public static function reviveCash(PDO $db, array $movementIds): int
    {
        $ids = array_values(array_filter(array_map('intval', $movementIds)));
        if (!$ids || !self::tableExists($db, 'cash_movements')) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("SELECT id, movement_date FROM cash_movements WHERE id IN ({$in}) AND is_void = 1");
        $st->execute($ids);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            if (class_exists('FinanceCash') && method_exists('FinanceCash', 'assertOpen')) {
                FinanceCash::assertOpen($db, (string) $r['movement_date']);
            }
        }
        $up = $db->prepare("UPDATE cash_movements SET is_void = 0, voided_by = NULL, voided_at = NULL, void_reason = NULL WHERE id = ? AND is_void = 1");
        foreach ($rows as $r) {
            $up->execute([(int) $r['id']]);
        }
        return count($rows);
    }

    /** Silmeden hemen önce kaynağın etkin kasa hareketlerinin id'leri (geri almada yeniden açılır). */
    public static function activeCashIds(PDO $db, string $source, int $sourceId): array
    {
        if (!self::tableExists($db, 'cash_movements')) {
            return [];
        }
        $st = $db->prepare("SELECT id FROM cash_movements WHERE source_type = ? AND source_id = ? AND is_void = 0");
        $st->execute([$source, $sourceId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Çöp kaydını ve (varsa) dosyalarını kalıcı siler. */
    public static function purge(PDO $db, int $id): ?array
    {
        $item = self::find($db, $id);
        if (!$item) {
            return null;
        }
        $db->prepare("DELETE FROM trash_items WHERE id = ?")->execute([$id]);
        self::deleteFiles($item);
        return $item;
    }

    private static function deleteFiles(array $item): void
    {
        $meta = json_decode((string) ($item['meta'] ?? ''), true) ?: [];
        if (!defined('APP_ROOT')) {
            return;
        }
        foreach ((array) ($meta['files'] ?? []) as $f) {
            $f = (string) $f;
            if (self::safeFile($f)) {
                $abs = APP_ROOT . '/' . ltrim(str_replace('\\', '/', $f), '/');
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }
    }

    /**
     * 30 günü dolan çöp kayıtlarını ve eski soft-delete satırlarını kalıcı siler.
     * @return array{items:int,legacy:int}
     */
    public static function purgeExpired(PDO $db, ?int $now = null): array
    {
        $nowStr = date('Y-m-d H:i:s', $now ?? time());
        $out = ['items' => 0, 'legacy' => 0];
        if (self::ready($db)) {
            $st = $db->prepare("SELECT id, meta FROM trash_items WHERE expires_at <= ?");
            $st->execute([$nowStr]);
            $del = $db->prepare("DELETE FROM trash_items WHERE id = ?");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $del->execute([(int) $r['id']]);
                self::deleteFiles($r);
                $out['items']++;
            }
        }
        $cutoff = date('Y-m-d H:i:s', ($now ?? time()) - self::DAYS * 86400);
        foreach (array_keys(self::LEGACY_TABLES) as $table) {
            if (!self::columnExists($db, $table, 'deleted_at')) {
                continue;
            }
            $guard = '';
            foreach (self::LEGACY_DEPENDENTS[$table] ?? [] as [$depTable, $depCol]) {
                if (self::columnExists($db, $depTable, $depCol)) {
                    $guard .= " AND NOT EXISTS (SELECT 1 FROM `{$depTable}` d WHERE d.`{$depCol}` = `{$table}`.id)";
                }
            }
            try {
                $st = $db->prepare("DELETE FROM `{$table}` WHERE deleted_at IS NOT NULL AND deleted_at <= ?{$guard}");
                $st->execute([$cutoff]);
                $out['legacy'] += $st->rowCount();
            } catch (\Throwable $e) {
                // Bağlı kaydı olan satır (yabancı anahtar) silinemezse elle silinsin; diğer tablolar sürsün.
                error_log('[TrashBin] eski kayıt temizlenemedi: ' . $table . ' — ' . $e->getMessage());
            }
        }
        return $out;
    }

    // ================================================================
    // OKUMA
    // ================================================================

    /** @return list<array<string,mixed>> en yeni üstte */
    public static function items(PDO $db): array
    {
        if (!self::ready($db)) {
            return [];
        }
        $rows = $db->query("SELECT t.id, t.module, t.title, t.main_table, t.main_id, t.meta, t.deleted_by, t.deleted_at, t.expires_at,
                                   u.first_name, u.last_name
                            FROM trash_items t
                            LEFT JOIN users u ON u.id = t.deleted_by
                            ORDER BY t.deleted_at DESC, t.id DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['deleted_by_name'] = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
            unset($r['first_name'], $r['last_name']);
        }
        return $rows;
    }

    public static function count(PDO $db): int
    {
        if (!self::ready($db)) {
            return 0;
        }
        return (int) $db->query("SELECT COUNT(*) FROM trash_items")->fetchColumn();
    }

    /**
     * Çöp satırlarını (ve eski soft-delete satırlarını) modüle göre gruplar.
     * @param list<array<string,mixed>> $rows her satırda 'module'
     * @return array<string,array{label:string,rows:list<array<string,mixed>>}> MODULES sırasıyla
     */
    public static function group(array $rows): array
    {
        $out = [];
        foreach (array_keys(self::MODULES) as $m) {
            $out[$m] = ['label' => self::MODULES[$m], 'rows' => []];
        }
        foreach ($rows as $r) {
            $m = (string) ($r['module'] ?? '');
            if (!isset($out[$m])) {
                $out[$m] = ['label' => self::moduleLabel($m), 'rows' => []];
            }
            $out[$m]['rows'][] = $r;
        }
        return array_filter($out, static fn($g) => $g['rows'] !== []);
    }

    // ================================================================
    // ŞEMA OKUMA (MySQL + SQLite test)
    // ================================================================

    private static function isSqlite(PDO $db): bool
    {
        return $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    public static function tableExists(PDO $db, string $table): bool
    {
        if (self::isSqlite($db)) {
            $st = $db->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name = ?");
            $st->execute([$table]);
            return (bool) $st->fetchColumn();
        }
        return class_exists('SchemaCache') ? SchemaCache::tableExists($db, $table) : false;
    }

    public static function columnExists(PDO $db, string $table, string $col): bool
    {
        if (self::isSqlite($db)) {
            return in_array($col, self::columns($db, $table), true);
        }
        return class_exists('SchemaCache') ? SchemaCache::columnExists($db, $table, $col) : false;
    }

    /** @return list<string> */
    public static function columns(PDO $db, string $table): array
    {
        self::assertIdent($table);
        if (self::isSqlite($db)) {
            $cols = [];
            foreach ($db->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cols[] = (string) $c['name'];
            }
            return $cols;
        }
        $st = $db->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $st->execute([$table]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    private static function idTaken(PDO $db, string $table, $id): bool
    {
        $st = $db->prepare("SELECT 1 FROM `{$table}` WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    private static function assertIdent(string $name): void
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new \InvalidArgumentException('Geçersiz tablo adı.');
        }
    }
}
