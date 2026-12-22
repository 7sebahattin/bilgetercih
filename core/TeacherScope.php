<?php
/**
 * TeacherScope — öğretmenin görebileceği şube ve öğrenciler (v65).
 *
 * Öğretmen rolü (ya da öğretmen tabanlı özel rol) yalnız:
 *   - aktif ders programında (class_schedules, is_active=1) dersine girdiği şubeleri,
 *   - bu şubelere aktif kayıtlı (class_enrollments.left_at IS NULL) öğrencileri,
 *   - danışman öğretmeni olduğu öğrencileri (student_profiles.advisor_teacher_id, kolon varsa)
 * görür. Yönetici, rehberlik, Süper Admin vb. bu kuraldan etkilenmez (applies() false).
 */
final class TeacherScope
{
    /** Oturumdaki kullanıcı öğretmen kapsamına mı tabi? (Süper Admin / idare değil) */
    public static function applies(): bool
    {
        return Auth::check() && Auth::hasRole('ogretmen');
    }

    /** @var array<int,bool> */
    private static array $teaches = [];

    /**
     * Oturumdaki kullanıcı öğretmen rolünde değil ama derse giriyor mu? (v107: branşı tanımlı kurucu, yönetici…)
     * Kendi derslerinin programını, yoklamasını ve etütlerini ek yetki aranmadan kullanır; kendi rolünün
     * yetkileri değişmez, öğretmen sınırı (applies) uygulanmaz.
     */
    public static function teaches(): bool
    {
        if (!Auth::check() || !in_array(Auth::family(), ['admin', ...Auth::STAFF_FAMILIES], true) || self::applies()) {
            return false;
        }
        $id = (int) Auth::id();
        if (!isset(self::$teaches[$id])) {
            try {
                $st = Database::getInstance()->getConnection()->prepare('SELECT 1 FROM teacher_branches WHERE user_id = ? LIMIT 1');
                $st->execute([$id]);
                self::$teaches[$id] = (bool) $st->fetchColumn();
            } catch (\Throwable $e) {
                self::$teaches[$id] = false; // teacher_bulk kartı çalışmadı
            }
        }
        return self::$teaches[$id];
    }

    /** Test için: kullanıcı → derse giriyor mu (null: temizle). */
    public static function resetTeaches(array $map = []): void
    {
        self::$teaches = $map;
    }

    /** Yalnız kendi derslerine mi erişir: öğretmen ya da bu yetkisi olmayıp derse giren personel. */
    public static function ownOnly(string $perm): bool
    {
        return self::applies() || (!Auth::can($perm) && self::teaches());
    }

    /** Yetki yoksa ve derse de girmiyorsa sayfa açılmaz (kendi dersi denetimini çağıran yapar: ownOnly). */
    public static function requireOwnOr(string $perm): void
    {
        if (!Auth::can($perm) && !self::teaches()) {
            Auth::requirePermission($perm);
        }
    }

    /** Derse giren personele modül yetkisi aranmadan açılan yollar (RoleMiddleware). */
    public static function ownPath(string $path): bool
    {
        return in_array($path, ['/panel/program', '/panel/yoklama', '/panel/yoklama/kaydet'], true)
            || $path === '/panel/etut' || str_starts_with($path, '/panel/etut/');
    }

    /**
     * Öğrenci sütunu için WHERE parçası. $col: öğrenci kullanıcı kimliği ifadesi (ör. 'u.id').
     * Bağlama adları $tag ile önekli (aynı sorguda iki kez kullanılabilsin).
     * @return array{0:string,1:array<string,int>}
     */
    public static function studentCondition(\PDO $db, string $col, int $teacherId, string $tag = 'ts'): array
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $col) || !preg_match('/^[a-z][a-z0-9_]*$/i', $tag)) {
            throw new \InvalidArgumentException('TeacherScope: geçersiz sütun/etiket');
        }
        $sql = "EXISTS (SELECT 1 FROM class_enrollments {$tag}_ce
                        JOIN class_schedules {$tag}_cs ON {$tag}_cs.class_id = {$tag}_ce.class_id AND {$tag}_cs.is_active = 1
                        WHERE {$tag}_ce.student_id = {$col} AND {$tag}_ce.left_at IS NULL
                          AND {$tag}_cs.teacher_id = :{$tag}_t1)";
        $binds = [":{$tag}_t1" => $teacherId];
        if (SchemaCache::columnExists($db, 'student_profiles', 'advisor_teacher_id')) {
            $sql = "({$sql} OR EXISTS (SELECT 1 FROM student_profiles {$tag}_sp
                                       WHERE {$tag}_sp.user_id = {$col} AND {$tag}_sp.advisor_teacher_id = :{$tag}_t2))";
            $binds[":{$tag}_t2"] = $teacherId;
        }
        return [$sql, $binds];
    }

    /** Şube sütunu için WHERE parçası ($col ör. 'c.id'). @return array{0:string,1:array<string,int>} */
    public static function classCondition(string $col, int $teacherId, string $tag = 'tc'): array
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $col) || !preg_match('/^[a-z][a-z0-9_]*$/i', $tag)) {
            throw new \InvalidArgumentException('TeacherScope: geçersiz sütun/etiket');
        }
        return [
            "EXISTS (SELECT 1 FROM class_schedules {$tag}_cs WHERE {$tag}_cs.class_id = {$col} AND {$tag}_cs.is_active = 1 AND {$tag}_cs.teacher_id = :{$tag}_t)",
            [":{$tag}_t" => $teacherId],
        ];
    }

    /** Hazır WHERE eki (v91): öğretmende « AND …», öteki rollerde boş. Kimlik tam sayı olarak gömülür. */
    public static function andStudents(\PDO $db, string $col, string $tag = 'ts'): string
    {
        return self::applies() ? ' AND ' . self::inline(self::studentCondition($db, $col, (int) Auth::id(), $tag)) : '';
    }

    public static function andClasses(string $col, string $tag = 'tc'): string
    {
        return self::applies() ? ' AND ' . self::inline(self::classCondition($col, (int) Auth::id(), $tag)) : '';
    }

    private static function inline(array $cond): string
    {
        return strtr($cond[0], array_map('strval', $cond[1]));
    }

    public static function canSeeStudent(\PDO $db, int $teacherId, int $studentId): bool
    {
        [$sql, $binds] = self::studentCondition($db, 'u.id', $teacherId);
        $st = $db->prepare("SELECT 1 FROM users u WHERE u.id = :sid AND {$sql} LIMIT 1");
        $st->execute([':sid' => $studentId] + $binds);
        return (bool) $st->fetchColumn();
    }

    public static function canSeeClass(\PDO $db, int $teacherId, int $classId): bool
    {
        [$sql, $binds] = self::classCondition('c.id', $teacherId);
        $st = $db->prepare("SELECT 1 FROM classes c WHERE c.id = :cid AND {$sql} LIMIT 1");
        $st->execute([':cid' => $classId] + $binds);
        return (bool) $st->fetchColumn();
    }

    /** Öğretmenin ders verdiği aktif şubeler (id, name). @return array<int,array{id:int,name:string}> */
    public static function classes(\PDO $db, int $teacherId): array
    {
        $st = $db->prepare("
            SELECT DISTINCT c.id, c.name
            FROM classes c
            JOIN class_schedules cs ON cs.class_id = c.id AND cs.is_active = 1
            WHERE cs.teacher_id = ? AND c.is_active = 1
            ORDER BY c.name
        ");
        $st->execute([$teacherId]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Verilen şubeler için aktif ders programındaki (class_schedules.is_active=1) aktif dersleri
     * (courses.is_active=1) şube kimliğine göre gruplar. $teacherId verilirse yalnız o öğretmenin
     * o şubede girdiği dersler döner.
     *
     * @param int[] $classIds
     * @return array<int, list<array{id:int, name:string}>>
     */
    public static function coursesByClass(\PDO $db, array $classIds, ?int $teacherId = null): array
    {
        $ids = [];
        foreach ($classIds as $cid) {
            $n = (int) $cid;
            if ($n > 0) {
                $ids[$n] = $n;
            }
        }
        if ($ids === []) {
            return [];
        }
        $ids = array_values($ids);
        $map = [];
        foreach ($ids as $cid) {
            $map[$cid] = [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT DISTINCT cs.class_id, co.id, co.name
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id AND co.is_active = 1
            WHERE cs.is_active = 1
              AND cs.class_id IN ({$placeholders})
        ";
        $binds = $ids;
        if ($teacherId !== null) {
            $sql .= ' AND cs.teacher_id = ?';
            $binds[] = $teacherId;
        }
        $sql .= ' ORDER BY co.name';

        $st = $db->prepare($sql);
        $st->execute($binds);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $cid = (int) $row['class_id'];
            if (isset($map[$cid])) {
                $map[$cid][] = [
                    'id'   => (int) $row['id'],
                    'name' => (string) $row['name'],
                ];
            }
        }
        return $map;
    }

    /**
     * Belirtilen şubede belirtilen aktif ders (courses.is_active=1) aktif ders programında
     * (class_schedules.is_active=1) okutuluyor mu? $teacherId verilirse o öğretmenin bu şubede
     * bu derse girip girmediğini doğrular.
     */
    public static function classHasCourse(\PDO $db, int $classId, int $courseId, ?int $teacherId = null): bool
    {
        if ($classId <= 0 || $courseId <= 0) {
            return false;
        }
        $sql = "
            SELECT 1
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id AND co.is_active = 1
            WHERE cs.class_id = ?
              AND cs.course_id = ?
              AND cs.is_active = 1
        ";
        $binds = [$classId, $courseId];
        if ($teacherId !== null) {
            $sql .= ' AND cs.teacher_id = ?';
            $binds[] = $teacherId;
        }
        $sql .= ' LIMIT 1';

        $st = $db->prepare($sql);
        $st->execute($binds);
        return (bool) $st->fetchColumn();
    }
}
