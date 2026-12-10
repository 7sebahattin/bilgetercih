<?php
/**
 * BurslulukTerm — Bursluluk Sonuç & Görüşme modülü için dönem (term_id) izolasyonu.
 *
 * Eski bursluluk kayıtları (`students` / `interviews`) ayrı veritabanında (derspros_bilgetercih)
 * durur; `terms` tablosu ise ana veritabanındadır. Bu yüzden:
 *  - Kolon/indeks ekleme bursluluk bağlantısıyla,
 *  - dönem eşleme (backfill) PHP'de ana bağlantıdaki `terms` ile yapılır (çapraz-DB SQL yok).
 *
 * Tasarım ilkeleri (TermIsolation ile aynı)
 *  - `students.term_id INT NULL` + index; FK yok. Migrasyon tekrar çalıştırılabilir ve dolu term_id'leri ezmez.
 *  - Migrasyon uygulanmadıysa (kolon yoksa) hiçbir filtre uygulanmaz → eski davranış.
 *  - Görüşmeler (`interviews`) öğrenciye bağlıdır; dönem filtresi öğrenci üzerinden uygulanır.
 *  - term_id'si NULL kayıtlar HİÇBİR dönemde listelenmez; yönetici "Dönemsiz kayıtlar" aracıyla bir döneme atar.
 */
final class BurslulukTerm
{
    public const TABLE = 'students';
    public const INDEX = 'idx_students_term';

    /** @var array<string,bool> */
    private static array $cache = [];

    public static function resetCache(): void
    {
        self::$cache = [];
    }

    public static function tableExists(\PDO $bursDb): bool
    {
        try {
            $stmt = $bursDb->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
            $stmt->execute([self::TABLE]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** students.term_id kolonu var mı? (istek içi önbellekli) */
    public static function has(\PDO $bursDb): bool
    {
        if (!array_key_exists('col', self::$cache)) {
            try {
                $stmt = $bursDb->prepare("
                    SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'term_id'
                ");
                $stmt->execute([self::TABLE]);
                self::$cache['col'] = (int) $stmt->fetchColumn() > 0;
            } catch (\Throwable $e) {
                self::$cache['col'] = false;
            }
        }
        return self::$cache['col'];
    }

    private static function indexExists(\PDO $bursDb): bool
    {
        $stmt = $bursDb->prepare("
            SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
        ");
        $stmt->execute([self::TABLE, self::INDEX]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Okuma filtresi (konumsal parametre). Kolon yoksa veya dönem yoksa filtre uygulanmaz.
     * Dönüş: [" AND alias.term_id = ?", [termId]]  veya  ['', []]
     *
     * @return array{0:string,1:array<int,int>}
     */
    public static function where(\PDO $bursDb, ?int $termId, string $alias = ''): array
    {
        if (!$termId || !self::has($bursDb)) {
            return ['', []];
        }
        if ($alias !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            return ['', []];
        }
        $col = ($alias !== '' ? $alias . '.' : '') . 'term_id';
        return [" AND {$col} = ?", [$termId]];
    }

    /** Filtre gerçekten uygulanıyor mu? (arayüz bilgilendirmesi için) */
    public static function active(\PDO $bursDb, ?int $termId): bool
    {
        return $termId !== null && $termId > 0 && self::has($bursDb);
    }

    /** İçe aktarma / yeni kayıt için yazılacak term_id (kolon yoksa null). */
    public static function stampValue(\PDO $bursDb, ?int $termId): ?int
    {
        return ($termId && self::has($bursDb)) ? $termId : null;
    }

    // ── Dönemsiz (term_id NULL) kayıtlar ────────────────────────────

    public static function countUnassigned(\PDO $bursDb): int
    {
        if (!self::has($bursDb)) {
            return 0;
        }
        try {
            return (int) $bursDb->query("SELECT COUNT(*) FROM students WHERE term_id IS NULL")->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Dönemsiz kayıtların ilk görüşme tarihi (varsayılan dönem önerisi için); yoksa null. */
    public static function earliestUnassignedDate(\PDO $bursDb): ?string
    {
        if (!self::has($bursDb)) {
            return null;
        }
        try {
            $d = $bursDb->query("
                SELECT MIN(i.created_at) FROM interviews i
                JOIN students s ON s.id = i.student_id
                WHERE s.term_id IS NULL
            ")->fetchColumn();
            return $d ? (string) $d : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Dönemsiz kayıtların tamamını (veya verilen sınıflarla sınırlı) tek bir döneme atar. */
    public static function assignUnassigned(\PDO $bursDb, int $termId): int
    {
        if ($termId <= 0 || !self::has($bursDb)) {
            return 0;
        }
        $stmt = $bursDb->prepare("UPDATE students SET term_id = ? WHERE term_id IS NULL");
        $stmt->execute([$termId]);
        return $stmt->rowCount();
    }

    // ── Migrasyon ───────────────────────────────────────────────────

    /**
     * @return array{table:bool,column:bool,index:bool,total:int,unassigned:int}
     */
    public static function inspect(\PDO $bursDb): array
    {
        $out = ['table' => false, 'column' => false, 'index' => false, 'total' => 0, 'unassigned' => 0];
        $out['table'] = self::tableExists($bursDb);
        if (!$out['table']) {
            return $out;
        }
        self::resetCache();
        $out['column'] = self::has($bursDb);
        $out['index']  = $out['column'] && self::indexExists($bursDb);
        try {
            $out['total'] = (int) $bursDb->query("SELECT COUNT(*) FROM students")->fetchColumn();
            if ($out['column']) {
                $out['unassigned'] = (int) $bursDb->query("SELECT COUNT(*) FROM students WHERE term_id IS NULL")->fetchColumn();
            }
        } catch (\Throwable $e) {
            // sayım başarısızsa sıfır kalır
        }
        return $out;
    }

    /** Kartın "uygulandı" ölçütü: kolon + index hazır (dönemsiz kayıt kalması kartı bekletmez). */
    public static function isApplied(array $s): bool
    {
        return !empty($s['table']) && !empty($s['column']) && !empty($s['index']);
    }

    public static function describe(array $s): string
    {
        if (empty($s['table'])) {
            return 'Bursluluk veritabanında students tablosu bulunamadı.';
        }
        $missing = [];
        if (empty($s['column'])) $missing[] = 'students.term_id sütunu';
        if (empty($s['index']))  $missing[] = self::INDEX . ' index\'i';
        if ($missing) {
            return 'Eksik: ' . implode(', ', $missing) . '. Toplam ' . (int) $s['total'] . ' bursluluk öğrencisi.';
        }
        $un = (int) $s['unassigned'];
        return 'students.term_id hazır; toplam ' . (int) $s['total'] . ' öğrenci'
            . ($un > 0 ? ", {$un} kayıt dönemsiz (Bursluluk Özet sayfasından bir döneme atanabilir)." : ', hepsi bir döneme bağlı.');
    }

    /**
     * Kolon + index ekler, ardından term_id'si NULL öğrencileri ilk görüşme tarihini kapsayan döneme bağlar.
     * Görüşmesi olmayan öğrenciler NULL kalır (yönetici elle atar). Dolu term_id'lere dokunmaz.
     *
     * @return array{summary:string,errors:array<int,string>}
     */
    public static function apply(\PDO $bursDb, \PDO $mainDb): array
    {
        $actions = [];
        $errors  = [];

        if (!self::tableExists($bursDb)) {
            return ['summary' => 'students tablosu bulunamadı.', 'errors' => ['Bursluluk veritabanında students tablosu yok.']];
        }

        try {
            if (!self::has($bursDb)) {
                $bursDb->exec("ALTER TABLE students ADD COLUMN term_id INT NULL");
                $actions[] = 'students.term_id sütunu eklendi';
            }
            self::resetCache();
            if (!self::indexExists($bursDb)) {
                $bursDb->exec("ALTER TABLE students ADD INDEX " . self::INDEX . " (term_id)");
                $actions[] = 'index eklendi';
            }
        } catch (\Throwable $e) {
            $errors[] = 'Şema: ' . $e->getMessage();
            return ['summary' => implode(', ', $actions) ?: 'Şema güncellenemedi', 'errors' => $errors];
        }
        self::resetCache();

        // Backfill: ilk görüşme tarihi → kapsayan dönem
        $filled = 0;
        try {
            $rows = $bursDb->query("
                SELECT i.student_id, MIN(i.created_at) AS first_contact
                FROM interviews i
                JOIN students s ON s.id = i.student_id
                WHERE s.term_id IS NULL
                GROUP BY i.student_id
            ")->fetchAll();

            $byTerm   = [];
            $dateTerm = [];
            foreach ($rows as $r) {
                $day = $r['first_contact'] ? date('Y-m-d', strtotime((string) $r['first_contact'])) : '';
                if ($day === '') {
                    continue;
                }
                if (!array_key_exists($day, $dateTerm)) {
                    $dateTerm[$day] = TermIsolation::termForDate($mainDb, $day);
                }
                if ($dateTerm[$day]) {
                    $byTerm[$dateTerm[$day]][] = (int) $r['student_id'];
                }
            }
            foreach ($byTerm as $tid => $ids) {
                foreach (array_chunk($ids, 500) as $chunk) {
                    $in   = implode(',', array_fill(0, count($chunk), '?'));
                    $stmt = $bursDb->prepare("UPDATE students SET term_id = ? WHERE term_id IS NULL AND id IN ({$in})");
                    $stmt->execute(array_merge([(int) $tid], $chunk));
                    $filled += $stmt->rowCount();
                }
            }
            if ($filled > 0) {
                $actions[] = "{$filled} öğrenci ilk görüşme tarihine göre döneme bağlandı";
            }
        } catch (\Throwable $e) {
            $errors[] = 'Backfill: ' . $e->getMessage();
        }

        $left = self::countUnassigned($bursDb);
        if ($left > 0) {
            $actions[] = "{$left} kayıt dönemsiz kaldı (Bursluluk Özet sayfasından atanır)";
        }

        return [
            'summary' => $actions ? implode(', ', $actions) . '.' : 'students.term_id zaten güncel.',
            'errors'  => $errors,
        ];
    }
}
