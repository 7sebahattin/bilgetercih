<?php
/**
 * ClassGrade — Şube sınıf seviyesi (classes.school_grade) ve tek şube kaydı yardımcıları.
 *
 * - classes.school_grade kolonu Süper Admin › Migrasyon Merkezi (`class_school_grade`)
 *   kartıyla eklenir. Kart çalışana kadar ready() false döner ve sistem eski davranışla çalışır.
 * - Seçili sınıf seviyesi varsa şubeye yalnızca o sınıftaki öğrenciler eklenebilir / aktarılabilir.
 * - Aynı dönem içinde bir öğrencinin birden fazla aktif şube kaydı olmasına izin verilmez;
 *   yeni şubeye ekleme/aktarma önceki aynı dönem kaydını kapatır, başka dönemlerin
 *   (erken kayıt gibi) kayıtlarına dokunmaz.
 */

require_once __DIR__ . '/StudentExcel.php';
require_once __DIR__ . '/SchemaCache.php';

final class ClassGrade
{
    /** Öğrenci formu ve ön kayıt ile aynı sınıf seviyesi listesi. */
    public const GRADES = StudentExcel::GRADES;

    /** Sınıf seviyesini standart biçime çevirir; boş veya geçersizse null döner. */
    public static function normalize(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        $norm = StudentExcel::schoolGrade($raw);
        return in_array($norm, StudentExcel::knownGrades(), true) ? $norm : null;
    }

    /**
     * Şubenin sınıf filtresine göre öğrenci uygun mu?
     * Şube sınıfı boş/tanımsızsa her sınıf kabul edilir.
     */
    public static function matches(?string $classGrade, ?string $studentGrade): bool
    {
        $cg = self::normalize($classGrade);
        if ($cg === null) {
            return true;
        }
        $sg = self::normalize($studentGrade);
        return $sg !== null && $sg === $cg;
    }

    /**
     * Verilen öğrenci listesinden şube sınıfına uymayanları döndürür.
     *
     * @param array<int, array{id?:int, name?:string, school_grade?:?string}> $students
     * @return array<int, array{id?:int, name?:string, school_grade?:?string}>
     */
    public static function findMismatched(array $students, ?string $classGrade): array
    {
        $cg = self::normalize($classGrade);
        if ($cg === null) {
            return [];
        }
        $out = [];
        foreach ($students as $s) {
            if (!self::matches($cg, isset($s['school_grade']) ? (string) $s['school_grade'] : null)) {
                $out[] = $s;
            }
        }
        return $out;
    }

    /** classes.school_grade kolonu var mı? (MySQL'de SchemaCache, SQLite'da PRAGMA). */
    public static function ready(\PDO $db): bool
    {
        return self::hasColumn($db, 'classes', 'school_grade');
    }

    /** Süper Admin › Migrasyon Merkezi kartı (`class_school_grade`). Tekrar çalıştırılabilir. */
    public static function apply(\PDO $db): string
    {
        if (self::ready($db)) {
            return 'classes.school_grade kolonu zaten mevcut.';
        }

        if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $db->exec("ALTER TABLE classes ADD COLUMN school_grade VARCHAR(30) DEFAULT NULL");
        } else {
            $db->exec("ALTER TABLE classes ADD COLUMN school_grade VARCHAR(30) NULL DEFAULT NULL AFTER name");
        }

        SchemaCache::forget();
        return 'classes.school_grade kolonu eklendi.';
    }

    /**
     * Aynı dönemdeki başka aktif şubelerde kayıtlı öğrencilerin şube eşlemesini döndürür.
     *
     * @return array<int, array{class_id:int, class_name:string, class_names:list<string>}>
     */
    public static function activeOtherClassesMap(
        \PDO $db,
        int $excludeClassId,
        ?int $termId,
        ?string $academicYear = null
    ): array {
        $sameTermIds = self::sameTermClassIds($db, $excludeClassId, $termId, $academicYear);

        $conds = [];
        $binds = [$excludeClassId];

        if ($termId !== null) {
            $conds[] = 'ce.term_id = ?';
            $binds[] = $termId;
        } else {
            $conds[] = 'ce.term_id IS NULL';
        }

        if (!empty($sameTermIds)) {
            $ph = implode(',', array_fill(0, count($sameTermIds), '?'));
            $conds[] = "ce.class_id IN ({$ph})";
            $binds = array_merge($binds, $sameTermIds);
        }

        $sql = "
            SELECT ce.student_id, c.id AS class_id, c.name AS class_name
            FROM class_enrollments ce
            JOIN classes c ON c.id = ce.class_id
            WHERE ce.left_at IS NULL
              AND ce.class_id IS NOT NULL
              AND ce.class_id <> ?
              AND (" . implode(' OR ', $conds) . ")
            ORDER BY ce.id DESC
        ";

        $st = $db->prepare($sql);
        $st->execute($binds);

        $map = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $sid = (int) $r['student_id'];
            $cid = (int) $r['class_id'];
            $cname = trim((string) ($r['class_name'] ?? ''));
            if ($cname === '') {
                continue;
            }
            if (!isset($map[$sid])) {
                $map[$sid] = [
                    'class_id'    => $cid,
                    'class_name'  => $cname,
                    'class_names' => [$cname],
                ];
            } elseif (!in_array($cname, $map[$sid]['class_names'], true)) {
                $map[$sid]['class_names'][] = $cname;
                $map[$sid]['class_name']    = implode(', ', $map[$sid]['class_names']);
            }
        }
        return $map;
    }

    /**
     * Öğrencinin aynı dönemdeki diğer tüm aktif şube kayıtlarını kapatır (left_at = $today).
     * Farklı dönemlerdeki (ör. gelecek dönem erken kayıt) aktif kayıtlara DOKUNMAZ.
     */
    public static function closeSameTermEnrollments(
        \PDO $db,
        int $studentId,
        int $excludeClassId,
        ?int $termId,
        ?string $academicYear = null,
        ?string $today = null
    ): int {
        $today = $today ?: date('Y-m-d');
        $sameTermIds = self::sameTermClassIds($db, $excludeClassId, $termId, $academicYear);

        $termConds = [];
        $binds = [$today, $studentId, $excludeClassId];

        if ($termId !== null) {
            $termConds[] = 'term_id = ?';
            $binds[] = $termId;
            $termConds[] = '(term_id IS NULL AND class_id IS NULL)';
            if (!empty($sameTermIds)) {
                $ph = implode(',', array_fill(0, count($sameTermIds), '?'));
                $termConds[] = "class_id IN ({$ph})";
                $binds = array_merge($binds, $sameTermIds);
            }
            // Eğer classes.term_id kolonu yoksa eski dönemsiz şube kayıtlarını da kapat
            if (!self::hasColumn($db, 'classes', 'term_id')) {
                $termConds[] = 'term_id IS NULL';
            }
        } else {
            $termConds[] = 'term_id IS NULL';
            if (!empty($sameTermIds)) {
                $ph = implode(',', array_fill(0, count($sameTermIds), '?'));
                $termConds[] = "class_id IN ({$ph})";
                $binds = array_merge($binds, $sameTermIds);
            }
        }

        $sql = "
            UPDATE class_enrollments
            SET left_at = ?
            WHERE student_id = ?
              AND left_at IS NULL
              AND (class_id IS NULL OR class_id <> ?)
              AND (" . implode(' OR ', $termConds) . ")
        ";

        $st = $db->prepare($sql);
        $st->execute($binds);
        return $st->rowCount();
    }

    /**
     * Öğrenciyi hedef şubeye tekil olarak kaydeder: aynı dönemdeki diğer aktif şube
     * kayıtlarını kapatır, sonra hedef şubeye ekler (mevcut unique satır varsa yeniden açar).
     *
     * @return bool Önceki bir şube kaydı kapatıldıysa (transfer olduysa) true
     */
    public static function enrollStudent(
        \PDO $db,
        int $studentId,
        int $targetClassId,
        ?int $termId,
        ?string $academicYear = null,
        ?string $today = null
    ): bool {
        $today = $today ?: date('Y-m-d');
        $closed = self::closeSameTermEnrollments($db, $studentId, $targetClassId, $termId, $academicYear, $today);

        $ins = $db->prepare("
            INSERT INTO class_enrollments (class_id, term_id, student_id, enrolled_at)
            VALUES (:cid, :tid, :sid, :dt)
        ");
        try {
            $ins->execute([
                ':cid' => $targetClassId,
                ':tid' => $termId ?: null,
                ':sid' => $studentId,
                ':dt'  => $today,
            ]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                $driver = $db->getAttribute(\PDO::ATTR_DRIVER_NAME);
                if ($driver === 'sqlite') {
                    $rowId = $db->prepare("
                        SELECT id FROM class_enrollments
                        WHERE class_id = ? AND student_id = ?
                        ORDER BY id DESC LIMIT 1
                    ");
                    $rowId->execute([$targetClassId, $studentId]);
                    $eid = (int) $rowId->fetchColumn();
                    if ($eid > 0) {
                        $db->prepare("
                            UPDATE class_enrollments
                            SET left_at = NULL, enrolled_at = ?, term_id = COALESCE(?, term_id)
                            WHERE id = ?
                        ")->execute([$today, $termId ?: null, $eid]);
                    }
                } else {
                    $db->prepare("
                        UPDATE class_enrollments
                        SET left_at = NULL, enrolled_at = :dt, term_id = COALESCE(:tid, term_id)
                        WHERE class_id = :cid AND student_id = :sid
                        ORDER BY id DESC LIMIT 1
                    ")->execute([
                        ':dt'  => $today,
                        ':tid' => $termId ?: null,
                        ':cid' => $targetClassId,
                        ':sid' => $studentId,
                    ]);
                }
            } else {
                throw $e;
            }
        }

        return $closed > 0;
    }

    /** Aynı dönemdeki diğer şubelerin ID listesi. */
    private static function sameTermClassIds(
        \PDO $db,
        int $excludeClassId,
        ?int $termId,
        ?string $academicYear
    ): array {
        $hasClassTerm = self::hasColumn($db, 'classes', 'term_id');
        $ay = trim((string) $academicYear);

        if ($hasClassTerm && $termId !== null) {
            if ($ay !== '') {
                $st = $db->prepare("
                    SELECT id FROM classes
                    WHERE id <> ? AND (term_id = ? OR (term_id IS NULL AND (academic_year = ? OR academic_year IS NULL OR academic_year = '')))
                ");
                $st->execute([$excludeClassId, $termId, $ay]);
            } else {
                $st = $db->prepare("
                    SELECT id FROM classes
                    WHERE id <> ? AND (term_id = ? OR term_id IS NULL)
                ");
                $st->execute([$excludeClassId, $termId]);
            }
            return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        }

        if ($ay !== '' && self::hasColumn($db, 'classes', 'academic_year')) {
            $st = $db->prepare("
                SELECT id FROM classes
                WHERE id <> ? AND (academic_year = ? OR academic_year IS NULL OR academic_year = '')
            ");
            $st->execute([$excludeClassId, $ay]);
            return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        }

        $st = $db->prepare("SELECT id FROM classes WHERE id <> ?");
        $st->execute([$excludeClassId]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    private static function hasColumn(\PDO $db, string $table, string $column): bool
    {
        if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $st = $db->query("PRAGMA table_info(`{$table}`)");
            if (!$st) {
                return false;
            }
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $col) {
                if (($col['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }
        return SchemaCache::columnExists($db, $table, $column);
    }
}
