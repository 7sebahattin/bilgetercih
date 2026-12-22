<?php
require_once __DIR__ . '/SchemaCache.php';
/**
 * TermIsolation — Dönem İzolasyonu (Aşama 2: Veritabanı Standardizasyonu)
 *
 * Dönem-bağımlı tablolara nullable `term_id INT NULL` + index ekler ve mevcut kayıtları
 * tarih aralığı / akademik yıl eşleşmesiyle geri doldurur (backfill).
 *
 * Tasarım ilkeleri
 *  - Kolon NULL'dır ve FK yoktur: canlı veri bozulmaz; dönem silme koruması uygulama katmanındadır.
 *  - Migrasyon tekrar çalıştırılabilir (idempotent): kolon/index varsa atlanır, backfill yalnızca
 *    `term_id IS NULL` satırlara dokunur ve dolu kayıtları ASLA ezmez.
 *  - Migrasyon uygulanmamışsa uygulama eski davranışa (academic_year / tarih aralığı) düşer;
 *    bu yüzden tüm okuma/yazma yardımcıları kolonun varlığını denetler.
 */
final class TermIsolation
{
    /**
     * Hedef tablolar ve backfill yöntemi.
     *  - year     : classes.academic_year ↔ terms.name içindeki "YYYY-YYYY"
     *  - schedule : class_schedules → şubesinin term_id'si, yoksa academic_year
     *  - date     : `expr` ifadesindeki tarihi kapsayan dönem
     *  - session  : attendance_sessions → tarih, yoksa ders programının term_id'si
     */
    public const TABLES = [
        'classes'                => ['kind' => 'year'],
        'class_schedules'        => ['kind' => 'schedule'],
        'exams'                  => ['kind' => 'date',    'expr' => 't.date_start'],
        'expenses'               => ['kind' => 'date',    'expr' => 't.expense_date'],
        'assignments'            => ['kind' => 'date',    'expr' => 't.due_date'],
        'attendance_sessions'    => ['kind' => 'session', 'expr' => 't.session_date'],
        'bursluluk_applications' => ['kind' => 'date',    'expr' => 'DATE(t.created_at)'],
    ];

    /** @var array<string,bool> "tablo.kolon" => var mı (istek içi önbellek) */
    private static array $colCache = [];

    public static function resetCache(): void
    {
        self::$colCache = [];
        SchemaCache::forget();
    }

    // ── Şema yoklama ────────────────────────────────────────────────

    public static function tableExists(\PDO $db, string $table): bool
    {
        $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** $table.term_id kolonu var mı? (yazma/okuma yardımcıları için hafif, önbellekli kontrol) */
    public static function has(\PDO $db, string $table): bool
    {
        if (!isset(self::TABLES[$table])) {
            return false;
        }
        $key = $table . '.term_id';
        if (!array_key_exists($key, self::$colCache)) {
            self::$colCache[$key] = SchemaCache::columnExists($db, $table, 'term_id');
        }
        return self::$colCache[$key];
    }

    private static function indexExists(\PDO $db, string $table, string $index): bool
    {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
        ");
        $stmt->execute([$table, $index]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function indexName(string $table): string
    {
        return 'idx_' . $table . '_term_id';
    }

    // ── Yazma yardımcısı (yeni kayıtlar NULL kalmasın) ──────────────

    /**
     * Yeni eklenen kaydın term_id'sini damgalar. Kolon yoksa (migrasyon uygulanmamış) ya da
     * $termId boşsa sessizce hiçbir şey yapmaz; asla istisna fırlatmaz.
     */
    public static function stamp(\PDO $db, string $table, int $rowId, ?int $termId): void
    {
        if ($rowId <= 0 || !$termId || !self::has($db, $table)) {
            return;
        }
        try {
            $db->prepare("UPDATE `{$table}` SET term_id = ? WHERE id = ?")->execute([$termId, $rowId]);
        } catch (\Throwable $e) {
            error_log("TermIsolation::stamp({$table}): " . $e->getMessage());
        }
    }

    /**
     * Tarihi KAPSAYAN dönem (backfill ile aynı kural: önce aktif, sonra en yeni başlangıç); kapsayan yoksa null.
     * Yalnızca PDO'ya bağlıdır — halka açık site dahil her bağlamda kullanılabilir.
     */
    public static function termForDate(\PDO $db, ?string $date = null): ?int
    {
        $d = $date && strtotime($date) ? date('Y-m-d', strtotime($date)) : date('Y-m-d');
        try {
            $stmt = $db->prepare("
                SELECT id FROM terms
                WHERE ? BETWEEN start_date AND end_date
                ORDER BY is_active DESC, start_date DESC, id DESC LIMIT 1
            ");
            $stmt->execute([$d]);
            $id = (int) $stmt->fetchColumn();
            return $id > 0 ? $id : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Şubenin term_id'si (kolon yoksa veya boşsa null). */
    public static function classTermId(\PDO $db, int $classId): ?int
    {
        if ($classId <= 0 || !self::has($db, 'classes')) {
            return null;
        }
        $stmt = $db->prepare("SELECT term_id FROM classes WHERE id = ? LIMIT 1");
        $stmt->execute([$classId]);
        $id = (int) $stmt->fetchColumn();
        return $id > 0 ? $id : null;
    }

    /**
     * Şube/ders programı okuma filtresi. term_id kolonu varsa:
     *   (alias.term_id = :t  OR (alias.term_id IS NULL AND alias.academic_year = :ay))
     * (henüz backfill edilmemiş kayıtlar akademik yıl ile eşleşmeye devam eder); yoksa yalnızca academic_year.
     * Hiçbir ölçüt türetilemezse filtre uygulanmaz.
     *
     * @return array{0:string,1:array<string,mixed>} [" AND ..." SQL parçası ('' olabilir), bind dizisi]
     */
    public static function classScope(\PDO $db, string $table, string $alias, ?int $termId, ?string $academicYear, string $prefix = 'ts'): array
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $prefix)) {
            return ['', []];
        }
        if ($termId && self::has($db, $table)) {
            if ($academicYear !== null) {
                return [
                    " AND ({$alias}.term_id = :{$prefix}_t OR ({$alias}.term_id IS NULL AND {$alias}.academic_year = :{$prefix}_y))",
                    [":{$prefix}_t" => $termId, ":{$prefix}_y" => $academicYear],
                ];
            }
            return [" AND {$alias}.term_id = :{$prefix}_t", [":{$prefix}_t" => $termId]];
        }
        if ($academicYear !== null) {
            return [" AND {$alias}.academic_year = :{$prefix}_y", [":{$prefix}_y" => $academicYear]];
        }
        return ['', []];
    }

    // ── Şube seçim kutuları (v110) ──────────────────────────────────

    /**
     * Bir dönemin aktif şubeleri (liste süzgeçleri). Şube adları dönemden döneme aynı olduğu için dönemsiz
     * liste aynı şubeyi iki kez gösterir. $extra yalnız sabit SQL parçasıdır (TeacherScope::andClasses('classes.id')).
     * @return array<int,array{id:int|string,name:string}>
     */
    public static function classOptions(\PDO $db, ?int $termId, ?string $academicYear, string $extra = ''): array
    {
        [$sql, $binds] = self::classScope($db, 'classes', 'classes', $termId, $academicYear, 'co');
        $st = $db->prepare("SELECT id, name FROM classes WHERE is_active = 1{$sql}{$extra} ORDER BY name");
        $st->execute($binds);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Öğrenci formları: bütün dönemlerin aktif şubeleri, her biri dönemiyle. Formdaki «Dönem» kutusuna göre
     * class-term.js süzer (erken kayıtta sonraki dönemin şubesi seçilebilsin diye liste baştan kesilmez).
     * @param array<int,array{id:int|string,name:string}> $terms
     * @return array<int,array{id:int,name:string,term_id:int,term_name:string}>
     */
    public static function classFormOptions(\PDO $db, array $terms): array
    {
        $names = $byYear = [];
        foreach ($terms as $t) {
            $names[(int) $t['id']] = (string) $t['name'];
            if (preg_match('/(\d{4}-\d{4})/', (string) $t['name'], $m)) {
                $byYear[$m[1]][] = (int) $t['id'];
            }
        }
        $col = self::has($db, 'classes') ? 'term_id' : 'NULL AS term_id';
        $out = [];
        foreach ($db->query("SELECT id, name, academic_year, {$col} FROM classes WHERE is_active = 1 ORDER BY name, id")->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $tid = (int) $c['term_id'];
            // Dönemi damgalanmamış şube akademik yıldan bulunur; yılda birden çok dönem varsa belirsiz kalır (0)
            $year = $byYear[(string) $c['academic_year']] ?? [];
            if (!$tid && count($year) === 1) {
                $tid = $year[0];
            }
            $out[] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'term_id' => $tid, 'term_name' => $names[$tid] ?? ''];
        }
        return $out;
    }

    /** Öğrenci formundaki şube seçenekleri (class-term.js öznitelikleriyle). */
    public static function classOptionTags(array $classes, int $selected = 0): string
    {
        $h   = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $out = '';
        foreach ($classes as $c) {
            $term = (string) ($c['term_name'] ?? '');
            $out .= '<option value="' . (int) $c['id'] . '" data-donem="' . (int) ($c['term_id'] ?? 0) . '" data-ad="' . $h((string) $c['name'])
                . '" data-donem-adi="' . $h($term) . '"' . ($selected === (int) $c['id'] ? ' selected' : '') . '>'
                . $h($c['name'] . ($term !== '' ? ' (' . $term . ')' : '')) . '</option>';
        }
        return $out;
    }

    /** Yeni seçilen şube seçilen döneme mi ait? Dönemi bilinmeyen şube ya da dönem sorun sayılmaz. */
    public static function classTermProblem(\PDO $db, int $classId, int $termId): ?string
    {
        $own = self::classTermId($db, $classId);
        return $own !== null && $termId > 0 && $own !== $termId
            ? 'Seçilen kurum şubesi başka bir döneme ait. Seçili dönemin şubesini seçin.' : null;
    }

    // ── Backfill SQL üretimi (saf fonksiyon — test edilebilir) ──────

    private const TERM_BY_YEAR = "(SELECT tm.id FROM terms tm
         WHERE tm.name LIKE CONCAT('%%', %s, '%%')
         ORDER BY tm.is_active DESC, tm.start_date ASC, tm.id ASC LIMIT 1)";

    private const TERM_BY_DATE = "(SELECT tm.id FROM terms tm
         WHERE %s BETWEEN tm.start_date AND tm.end_date
         ORDER BY tm.is_active DESC, tm.start_date DESC, tm.id DESC LIMIT 1)";

    /**
     * Bir tablonun backfill UPDATE ifadeleri (sırayla çalıştırılır). Hepsi yalnızca `term_id IS NULL`
     * satırlara dokunur.
     * @return string[]
     */
    public static function backfillStatements(string $table): array
    {
        $def = self::TABLES[$table] ?? null;
        if ($def === null) {
            return [];
        }
        $yearOf = static fn(string $col): string => sprintf(self::TERM_BY_YEAR, $col);
        $dateOf = static fn(string $expr): string => sprintf(self::TERM_BY_DATE, $expr);

        switch ($def['kind']) {
            case 'year':
                return [
                    "UPDATE `{$table}` t SET t.term_id = " . $yearOf('t.academic_year') . "
                     WHERE t.term_id IS NULL AND t.academic_year IS NOT NULL AND t.academic_year <> ''",
                ];
            case 'schedule':
                return [
                    "UPDATE `{$table}` t SET t.term_id = (SELECT c.term_id FROM classes c WHERE c.id = t.class_id)
                     WHERE t.term_id IS NULL",
                    "UPDATE `{$table}` t SET t.term_id = " . $yearOf('t.academic_year') . "
                     WHERE t.term_id IS NULL AND t.academic_year IS NOT NULL AND t.academic_year <> ''",
                ];
            case 'session':
                return [
                    "UPDATE `{$table}` t SET t.term_id = " . $dateOf($def['expr']) . "
                     WHERE t.term_id IS NULL AND {$def['expr']} IS NOT NULL",
                    "UPDATE `{$table}` t SET t.term_id = (SELECT cs.term_id FROM class_schedules cs WHERE cs.id = t.schedule_id)
                     WHERE t.term_id IS NULL",
                ];
            default: // date
                return [
                    "UPDATE `{$table}` t SET t.term_id = " . $dateOf($def['expr']) . "
                     WHERE t.term_id IS NULL AND {$def['expr']} IS NOT NULL",
                ];
        }
    }

    // ── Denetim ─────────────────────────────────────────────────────

    /**
     * @return array<string,array{exists:bool,has_column:bool,has_index:bool,null_rows:int}>
     */
    public static function inspect(\PDO $db): array
    {
        $out = [];
        foreach (array_keys(self::TABLES) as $table) {
            $row = ['exists' => false, 'has_column' => false, 'has_index' => false, 'null_rows' => 0];
            if (self::tableExists($db, $table)) {
                $row['exists'] = true;
                self::resetCache();
                $row['has_column'] = self::has($db, $table);
                if ($row['has_column']) {
                    $row['has_index'] = self::indexExists($db, $table, self::indexName($table));
                    $row['null_rows'] = (int) $db->query("SELECT COUNT(*) FROM `{$table}` WHERE term_id IS NULL")->fetchColumn();
                }
            }
            $out[$table] = $row;
        }
        return $out;
    }

    /** Kart "uygulandı" sayılır: var olan her hedef tabloda kolon + index hazır. */
    public static function isApplied(array $inspection): bool
    {
        $checked = 0;
        foreach ($inspection as $r) {
            if (!$r['exists']) {
                continue;
            }
            $checked++;
            if (!$r['has_column'] || !$r['has_index']) {
                return false;
            }
        }
        return $checked > 0;
    }

    public static function describe(array $inspection): string
    {
        $ready = 0;
        $total = 0;
        $missing = [];
        $nulls = [];
        foreach ($inspection as $table => $r) {
            if (!$r['exists']) {
                continue;
            }
            $total++;
            if ($r['has_column'] && $r['has_index']) {
                $ready++;
            } else {
                $missing[] = $table;
            }
            if ($r['has_column'] && $r['null_rows'] > 0) {
                $nulls[] = "{$table}: {$r['null_rows']}";
            }
        }
        $msg = "{$ready} / {$total} tabloda term_id kolonu ve index hazır.";
        if ($missing) {
            $msg .= ' Eksik: ' . implode(', ', $missing) . '.';
        }
        if ($nulls) {
            $msg .= ' Dönemsiz kayıt → ' . implode(', ', $nulls)
                  . ' (hiçbir dönemin tarih/yıl aralığına düşmeyenler NULL kalır).';
        } elseif ($ready === $total && $total > 0) {
            $msg .= ' Tüm kayıtlar bir döneme bağlı.';
        }
        return $msg;
    }

    // ── Uygulama ────────────────────────────────────────────────────

    /**
     * Kolon + index ekler ve backfill yapar. Tekrar çalıştırılabilir.
     * Her tablo kendi hata sınırı içindedir; biri patlarsa diğerleri etkilenmez ve hata raporlanır.
     * @return array{summary:string,errors:string[]}
     */
    public static function apply(\PDO $db): array
    {
        $added = [];
        $filled = [];
        $errors = [];

        if (!self::tableExists($db, 'terms')) {
            throw new \RuntimeException("'terms' tablosu bulunamadı; önce Dönem Yönetimi kurulmalı.");
        }

        foreach (array_keys(self::TABLES) as $table) {
            try {
                if (!self::tableExists($db, $table)) {
                    continue;
                }
                self::resetCache();
                if (!self::has($db, $table)) {
                    // DDL MySQL'de örtük commit yapar; bu yüzden transaction kullanılmaz, adımlar idempotenttir.
                    $db->exec("ALTER TABLE `{$table}` ADD COLUMN `term_id` INT NULL");
                    $added[] = $table;
                }
                $idx = self::indexName($table);
                if (!self::indexExists($db, $table, $idx)) {
                    $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$idx}` (`term_id`)");
                }
                self::resetCache();

                $rows = 0;
                foreach (self::backfillStatements($table) as $sql) {
                    $stmt = $db->prepare($sql);
                    $stmt->execute();
                    $rows += $stmt->rowCount();
                }
                if ($rows > 0) {
                    $filled[] = "{$table}: {$rows}";
                }
            } catch (\Throwable $e) {
                $errors[] = "{$table}: " . $e->getMessage();
                error_log("TermIsolation::apply({$table}): " . $e->getMessage());
            }
        }
        self::resetCache();

        $summary = ($added ? 'Kolon eklenen tablolar: ' . implode(', ', $added) . '. ' : 'Tüm kolonlar zaten mevcut. ')
                 . ($filled ? 'Geri doldurulan kayıtlar → ' . implode(', ', $filled) . '.' : 'Geri doldurulacak yeni kayıt yok.');
        return ['summary' => $summary, 'errors' => $errors];
    }
}
