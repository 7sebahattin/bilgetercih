<?php
/**
 * AnnouncementTargets — duyuru hedefleri: birden çok rol ve birden çok sınıf (v95, kullanıcı kararı).
 *
 * announcements.target_roles      'ogretmen,ogrenci,veli' (yeni biçimde her zaman dolu)
 * announcements.target_class_ids  '12,15' (NULL = bütün sınıflar)
 * Kolonlar migrasyon kartı `onburo` ile eklenir; eski tek hedefli satırlar (target_role_id / target_class_id) okunmaya devam eder.
 * Görme (condition), bildirim (recipients) ve SMS (parentContacts) aynı kuralı uygular.
 */
final class AnnouncementTargets
{
    public const ROLES = ['ogretmen' => 'Öğretmen', 'ogrenci' => 'Öğrenci', 'veli' => 'Veli'];

    public static function ready(\PDO $db): bool
    {
        return SchemaCache::columnExists($db, 'announcements', 'target_roles')
            && SchemaCache::columnExists($db, 'announcements', 'target_class_ids');
    }

    public static function applySchema(\PDO $db): int
    {
        $added = 0;
        SchemaCache::forget();
        foreach (['target_roles' => 'VARCHAR(100) NULL DEFAULT NULL', 'target_class_ids' => 'TEXT NULL'] as $col => $def) {
            if (!SchemaCache::columnExists($db, 'announcements', $col)) {
                $db->exec("ALTER TABLE announcements ADD COLUMN {$col} {$def}");
                $added++;
            }
        }
        SchemaCache::forget();
        return $added;
    }

    // ── Saf yardımcılar ─────────────────────────────────────────────

    /** @return string[] yalnız bilinen roller, sabit sırada */
    public static function parseRoles(mixed $raw): array
    {
        $raw = is_string($raw) ? explode(',', $raw) : $raw;
        $in  = array_map(static fn ($v): string => is_scalar($v) ? trim((string) $v) : '', is_array($raw) ? $raw : []);
        return array_values(array_filter(array_keys(self::ROLES), static fn (string $r): bool => in_array($r, $in, true)));
    }

    /** @return int[] */
    public static function parseClasses(mixed $raw, ?array $allowed = null): array
    {
        $raw = is_string($raw) ? explode(',', $raw) : $raw;
        $ids = array_map(static fn ($v): int => is_scalar($v) ? (int) $v : 0, is_array($raw) ? $raw : []);
        $ids = array_values(array_unique(array_filter($ids, static fn (int $i): bool => $i > 0)));
        return $allowed === null ? $ids : array_values(array_intersect($ids, $allowed));
    }

    /**
     * Kayıt için kolon değerleri. Kart çalışmadıysa yalnız eski tek hedef yazılabilir; sığmıyorsa null döner.
     * @param array<string,int> $roleIds rol ailesi => roles.id
     */
    public static function columns(array $roles, array $classes, bool $ready, array $roleIds): ?array
    {
        if ($ready) {
            return [
                'target_role_id' => null, 'target_class_id' => null,
                'target_roles' => implode(',', $roles), 'target_class_ids' => $classes ? implode(',', $classes) : null,
            ];
        }
        $all = count($roles) === count(self::ROLES);
        if ((!$all && count($roles) !== 1) || count($classes) > 1) {
            return null;
        }
        return ['target_role_id' => $all ? null : ($roleIds[$roles[0]] ?? null), 'target_class_id' => $classes[0] ?? null];
    }

    /**
     * Satırın hedefi: roles (işaretli roller), classes, legacy (listede olmayan eski rol hedefinin adı ya da null).
     * @param array<int,string> $roleNames roles.id => name
     */
    public static function fromRow(array $row, array $roleNames): array
    {
        $legacy = null;
        if (($row['target_roles'] ?? null) !== null) {
            $roles = self::parseRoles((string) $row['target_roles']);
        } elseif (empty($row['target_role_id'])) {
            $roles = array_keys(self::ROLES);
        } else {
            $name  = $roleNames[(int) $row['target_role_id']] ?? '';
            $roles = isset(self::ROLES[$name]) ? [$name] : [];
            $legacy = $roles ? null : $name;
        }
        $classes = ($row['target_class_ids'] ?? null) !== null
            ? self::parseClasses((string) $row['target_class_ids'])
            : array_values(array_filter([(int) ($row['target_class_id'] ?? 0)]));
        return ['roles' => $roles, 'classes' => $classes, 'legacy' => $legacy];
    }

    /**
     * Yönetici olmayan kullanıcının görebileceği duyuru koşulu. Yazar kendi duyurusunu her zaman görür. İdari personel
     * (öğretmen / öğrenci / veli dışındaki roller) yeni biçimdeki yayınlanmış duyuruların hepsini görür.
     * Bağlama adları benzersiz (yerel PDO hazırlamasıyla uyumlu).
     * @return array{0:string,1:array<string,int|string>}
     */
    public static function condition(int $userId, int $roleId, string $family, bool $ready): array
    {
        $binds = [
            ':vis_author' => $userId, ':vis_rid' => $roleId,
            ':vis_student' => $userId, ':vis_guardian' => $userId, ':vis_teacher' => $userId,
        ];
        $role  = 'a.target_role_id IS NULL OR a.target_role_id = :vis_rid';
        $open  = 'a.target_class_id IS NULL';
        $ce    = 'vce.class_id = a.target_class_id';
        $cs    = 'vcs.class_id = a.target_class_id';
        if ($ready) {
            $office = !isset(self::ROLES[$family]);
            $role   = "(a.target_roles IS NULL AND ({$role})) OR (a.target_roles IS NOT NULL"
                . ($office ? '' : ' AND FIND_IN_SET(:vis_fam, a.target_roles) > 0') . ')';
            $open   = '(a.target_class_id IS NULL AND a.target_class_ids IS NULL)' . ($office ? ' OR a.target_roles IS NOT NULL' : '');
            $ce     = "({$ce} OR FIND_IN_SET(vce.class_id, a.target_class_ids) > 0)";
            $cs     = "({$cs} OR FIND_IN_SET(vcs.class_id, a.target_class_ids) > 0)";
            if (!$office) {
                $binds[':vis_fam'] = $family;
            }
        }
        $sql = "(a.author_id = :vis_author OR ("
             . "a.published_at IS NOT NULL AND a.published_at <= NOW()"
             . " AND (a.expires_at IS NULL OR a.expires_at > NOW())"
             . " AND ({$role})"
             . " AND ({$open}"
             . " OR EXISTS (SELECT 1 FROM class_enrollments vce WHERE {$ce} AND vce.left_at IS NULL"
             . " AND (vce.student_id = :vis_student OR vce.student_id IN (SELECT vsg.student_id FROM student_guardian_links vsg WHERE vsg.guardian_id = :vis_guardian)))"
             . " OR EXISTS (SELECT 1 FROM class_schedules vcs WHERE {$cs} AND vcs.teacher_id = :vis_teacher)"
             . ")))";
        return [$sql, $binds];
    }

    // ── Veritabanı ──────────────────────────────────────────────────

    /** Rol kimliğinin ailesi (özel rollerde klonlandığı rol). */
    public static function familyOfRole(\PDO $db, int $roleId): string
    {
        try {
            $st = $db->prepare('SELECT * FROM roles WHERE id = ? LIMIT 1');
            $st->execute([$roleId]);
            $r = $st->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            $r = false;
        }
        // Bilinmeyen rol idari personel sayılmaz: yalnız eski hedefsiz duyuruları görür
        return $r ? Auth::familyOf((string) $r['name'], $r['base_role'] ?? null, $r['portal_type'] ?? null) : 'veli';
    }

    /** Hedefteki aktif kullanıcılar (yazan hariç). @return int[] */
    public static function recipients(\PDO $db, array $roles, array $classes, int $exceptId): array
    {
        $in  = $classes ? implode(',', array_map('intval', $classes)) : '';
        $ids = [];
        foreach ($roles as $role) {
            if (!isset(self::ROLES[$role])) {
                continue;
            }
            $link = match (true) {
                $in === ''            => '',
                $role === 'ogretmen'  => " AND EXISTS (SELECT 1 FROM class_schedules cs WHERE cs.teacher_id = u.id AND cs.is_active = 1 AND cs.class_id IN ({$in}))",
                $role === 'ogrenci'   => " AND EXISTS (SELECT 1 FROM class_enrollments ce WHERE ce.student_id = u.id AND ce.left_at IS NULL AND ce.class_id IN ({$in}))",
                default               => " AND EXISTS (SELECT 1 FROM student_guardian_links sgl JOIN class_enrollments ce ON ce.student_id = sgl.student_id
                                            AND ce.left_at IS NULL AND ce.class_id IN ({$in}) WHERE sgl.guardian_id = u.id)",
            };
            $rows = $db->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND "
                . ($role === 'ogretmen' ? Roles::teacherSql($db) : Roles::familySql($db, [$role])) . $link)->fetchAll(\PDO::FETCH_COLUMN);
            $ids = array_merge($ids, array_map('intval', $rows));
        }
        return array_values(array_diff(array_unique($ids), [$exceptId]));
    }

    /** SMS gidecek veliler, numara başına bir kez: her öğrencinin birincil velisi (sınıf seçildiyse yalnız o sınıflar). @return array<int,array{phone:string,user_id:int}> */
    public static function parentContacts(\PDO $db, array $classes): array
    {
        $in  = $classes ? ' AND ce.class_id IN (' . implode(',', array_map('intval', $classes)) . ')' : '';
        return array_map(static fn (array $r): array => ['phone' => (string) $r['phone'], 'user_id' => (int) $r['user_id']], $db->query("
            SELECT gu.phone, MIN(gu.id) AS user_id
            FROM student_guardian_links sgl
            JOIN class_enrollments ce ON ce.student_id = sgl.student_id AND ce.left_at IS NULL{$in}
            JOIN users s  ON s.id = sgl.student_id AND s.status = 'active'
            JOIN users gu ON gu.id = sgl.guardian_id AND gu.status = 'active' AND gu.phone IS NOT NULL AND gu.phone != ''
            WHERE sgl.is_primary = 1
            GROUP BY gu.phone
        ")->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** Çalışılan dönemin aktif şubeleri; öğretmende yalnız dersine girdikleri. @return array<int,array{id:int,name:string}> */
    public static function classes(\PDO $db): array
    {
        $termId = TermController::activeTermId();
        [$frag, $binds] = TermIsolation::classScope($db, 'classes', 'c', $termId, $termId ? TermController::academicYear($termId) : null, 'ann');
        $st = $db->prepare("SELECT c.id, c.name FROM classes c WHERE c.is_active = 1{$frag}" . TeacherScope::andClasses('c.id') . ' ORDER BY c.name');
        $st->execute($binds);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name'])); // 9-A, 10-B'den önce
        return $rows;
    }

    /** Şube kimliği => ad (liste/detay etiketleri için). @return array<int,string> */
    public static function classNames(\PDO $db, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach ($db->query('SELECT id, name FROM classes WHERE id IN (' . implode(',', $ids) . ')')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = (string) $r['name'];
        }
        return $out;
    }
}
