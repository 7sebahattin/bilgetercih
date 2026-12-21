<?php
/**
 * ScheduleController — Haftalık Ders Programı
 *
 * Routes:
 *   GET  /panel/program          → index()   (görüntüle + ekle formu)
 *   POST /panel/program/kaydet   → store()   (yeni ders ekle)
 *   POST /panel/program/{id}/sil → destroy() (ders sil)
 */
class ScheduleController extends PanelController
{
    private array $dayNames = [
        1 => 'Pazartesi',
        2 => 'Salı',
        3 => 'Çarşamba',
        4 => 'Perşembe',
        5 => 'Cuma',
        6 => 'Cumartesi',
        7 => 'Pazar',
    ];

    // ────────────────────────────────────────────────────────────────
    // PROGRAM GÖRÜNTÜLE
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'ogrenci']);
        Auth::requirePermission('schedule_read');
        $db = Database::getInstance()->getConnection();

        // Uygulama tarihi gelen ders programı yayını (zamanlayıcı kurulmamışsa yedek yol)
        try {
            if (DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            $this->errorDetail($e, 'ders_programi_activate');
        }

        $classId      = (int) $this->query('sinif', 0);
        $teacherId    = (int) $this->query('ogretmen', 0);
        $defaultYear  = $this->resolveDefaultAcademicYear();
        $yearInput    = $this->query('yil', '');
        $academicYear = (is_string($yearInput) ? trim($yearInput) : '') ?: $defaultYear;

        // Sınıf listesi
        $classes = $db->query("
            SELECT id, name, academic_year FROM classes
            WHERE is_active=1 ORDER BY name
        ")->fetchAll();

        // Öğretmen listesi (rol=ogretmen + admin için)
        $teachers = $db->query("
            SELECT u.id, CONCAT(u.first_name,' ',u.last_name) AS name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.name = 'ogretmen' AND u.status = 'active'
            ORDER BY u.first_name, u.last_name
        ")->fetchAll();

        // Ders listesi
        $courses = $db->query("
            SELECT id, name, color_hex FROM courses
            WHERE is_active=1 ORDER BY name
        ")->fetchAll();

        // Öğretmen yalnız çalışılan dönemin programında dersine girdiği şubeleri ve kendi derslerini görür;
        // adresteki ogretmen/yil değerleri yok sayılır, dersi olmayan şube seçilirse tüm dersleri açılır.
        $ownView = TeacherScope::applies();
        $ownRows = [];
        if ($ownView) {
            $teacherId    = (int) Auth::id();
            $academicYear = $defaultYear;
            $ownRows      = self::teacherRows($db, $teacherId, TermController::activeTermId(), $academicYear);
            $classes      = self::classesOf($ownRows);
            if (!in_array($classId, array_column($classes, 'id'), true)) {
                $classId = 0;
            }
        }

        // Öğrenci ise kayıtlı olduğu sınıfı otomatik seç
        if (Auth::hasRole(['ogrenci']) && !$classId) {
            $enroll = $db->prepare("
                SELECT class_id FROM class_enrollments
                WHERE student_id = ? AND left_at IS NULL
                ORDER BY enrolled_at DESC LIMIT 1
            ");
            $enroll->execute([Auth::id()]);
            $classId = (int)($enroll->fetchColumn() ?: 0);
        }

        // Program verisi
        $schedule = [];

        if ($ownView) {
            foreach ($ownRows as $row) {
                if (!$classId || (int) $row['class_id'] === $classId) {
                    $schedule[(int) $row['day_of_week']][] = $row;
                }
            }
        } elseif ($classId || $teacherId) {
            $where = ['cs.academic_year = :yr', 'cs.is_active = 1'];
            $binds = [':yr' => $academicYear];

            if ($classId) {
                $where[] = 'cs.class_id = :cid';
                $binds[':cid'] = $classId;
            }
            if ($teacherId) {
                $where[] = 'cs.teacher_id = :tid';
                $binds[':tid'] = $teacherId;
            }

            $whereStr = 'WHERE ' . implode(' AND ', $where);

            $stmt = $db->prepare("
                SELECT cs.*,
                       co.name AS course_name, co.color_hex,
                       CONCAT(u.first_name,' ',u.last_name) AS teacher_name,
                       cl.name AS class_name
                FROM class_schedules cs
                JOIN courses co ON co.id = cs.course_id
                JOIN users u ON u.id = cs.teacher_id
                JOIN classes cl ON cl.id = cs.class_id
                $whereStr
                ORDER BY cs.day_of_week, cs.time_start
            ");
            $stmt->execute($binds);
            $rows = $stmt->fetchAll();

            // Gün × slot bazlı grupla
            foreach ($rows as $row) {
                $day = (int) $row['day_of_week'];
                $schedule[$day][] = $row;
            }
        }

        // Çakışma sayısı (sadece admin/yönetici için bilgi amaçlı)
        $conflicts = 0;
        if (Auth::hasRole(['admin', 'yonetici']) && $classId) {
            $cStmt = $db->prepare("
                SELECT COUNT(*) FROM class_schedules cs1
                JOIN class_schedules cs2
                  ON cs1.teacher_id   = cs2.teacher_id
                 AND cs1.day_of_week  = cs2.day_of_week
                 AND cs1.academic_year = cs2.academic_year
                 AND cs1.id           < cs2.id
                 AND cs1.time_start   < cs2.time_end
                 AND cs2.time_start   < cs1.time_end
                WHERE cs1.is_active=1 AND cs2.is_active=1
                  AND cs1.academic_year = ?
            ");
            $cStmt->execute([$academicYear]);
            $conflicts = (int) $cStmt->fetchColumn();
        }

        $dpLocked  = DersProgramiYayin::legacyLocked($db);
        $canCreate = Auth::hasRole(['admin', 'yonetici']) && Auth::can('schedule_create') && !$dpLocked;
        $canDelete = Auth::hasRole(['admin', 'yonetici']) && Auth::can('schedule_delete') && !$dpLocked;
        $canManage = $canCreate || $canDelete;

        $this->view('schedule/index', [
            'page_title'   => $ownView ? 'Ders Programım' : 'Ders Programı',
            'ownView'      => $ownView,
            'classes'      => $classes,
            'teachers'     => $teachers,
            'courses'      => $courses,
            'schedule'     => $schedule,
            'dayNames'     => $this->dayNames,
            'classId'      => $classId,
            'teacherId'    => $teacherId,
            'academicYear' => $academicYear,
            'conflicts'    => $conflicts,
            'canManage'    => $canManage,
            'canCreate'    => $canCreate,
            'canDelete'    => $canDelete,
            'dpLocked'     => $dpLocked,
            'dpCanOpen'    => Auth::hasRole(['admin', 'yonetici']) && Auth::can('dp_read'),
        ]);
    }

    /**
     * Öğretmenin çalışılan dönemdeki aktif dersleri (Yoklama ve Öğretmen Paneli ile aynı dönem süzgeci).
     * @return array<int,array<string,mixed>>
     */
    public static function teacherRows(\PDO $db, int $teacherId, ?int $termId, string $academicYear): array
    {
        [$frag, $binds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $termId, $academicYear);
        $stmt = $db->prepare("
            SELECT cs.*,
                   co.name AS course_name, co.color_hex,
                   CONCAT(u.first_name,' ',u.last_name) AS teacher_name,
                   cl.name AS class_name
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id
            JOIN users u ON u.id = cs.teacher_id
            JOIN classes cl ON cl.id = cs.class_id
            WHERE cs.teacher_id = :tid AND cs.is_active = 1 AND cl.is_active = 1 {$frag}
            ORDER BY cs.day_of_week, cs.time_start, cl.name
        ");
        $stmt->execute([':tid' => $teacherId] + $binds);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Program satırlarındaki şubeler (tekil, ada göre sıralı).
     * @return array<int,array{id:int,name:string}>
     */
    public static function classesOf(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['class_id']] = ['id' => (int) $r['class_id'], 'name' => (string) $r['class_name']];
        }
        usort($out, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $out;
    }

    // ────────────────────────────────────────────────────────────────
    // DERS EKLE
    // ────────────────────────────────────────────────────────────────

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_create');
        CSRF::verifyOrFail();
        if (DersProgramiYayin::legacyLocked(Database::getInstance()->getConnection())) {
            $this->flash('error', DersProgramiYayin::LEGACY_LOCK_MESSAGE);
            $this->redirect('/panel/program');
        }

        $classId      = (int) ($_POST['class_id']    ?? 0);
        $courseId     = (int) ($_POST['course_id']   ?? 0);
        $teacherId    = (int) ($_POST['teacher_id']  ?? 0);
        $dayOfWeek    = (int) ($_POST['day_of_week'] ?? 0);
        $timeStart    = trim((string) ($_POST['time_start'] ?? ''));
        $timeEnd      = trim((string) ($_POST['time_end']   ?? ''));
        $classroomRaw = trim((string) ($_POST['classroom']  ?? ''));
        $classroom    = $classroomRaw !== '' ? $classroomRaw : null;
        $defaultYear  = $this->resolveDefaultAcademicYear();
        $academicYear = trim((string) ($_POST['academic_year'] ?? '')) ?: $defaultYear;

        if (!$classId || !$courseId || !$teacherId || !$dayOfWeek || $timeStart === '' || $timeEnd === '') {
            $this->flash('error', 'Tüm zorunlu alanlar doldurulmalıdır.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        if ($dayOfWeek < 1 || $dayOfWeek > 7) {
            $this->flash('error', 'Geçersiz gün seçimi (1-7 arasında olmalıdır).');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        if (
            !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $timeStart, $ms) ||
            !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $timeEnd, $me)
        ) {
            $this->flash('error', 'Geçersiz saat formatı.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        $startNorm = sprintf('%02d:%02d:%02d', (int) $ms[1], (int) $ms[2], (int) ($ms[3] ?? 0));
        $endNorm   = sprintf('%02d:%02d:%02d', (int) $me[1], (int) $me[2], (int) ($me[3] ?? 0));
        if ($startNorm >= $endNorm) {
            $this->flash('error', 'Başlangıç saati bitiş saatinden önce olmalıdır.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        $db = Database::getInstance()->getConnection();

        // 1. Şube (sınıf) çakışma kontrolü
        $classConflict = $db->prepare("
            SELECT cs.id, cs.time_start, cs.time_end, co.name AS course_name
            FROM class_schedules cs
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE cs.class_id      = ?
              AND cs.day_of_week   = ?
              AND cs.academic_year = ?
              AND cs.is_active     = 1
              AND cs.time_start    < ?
              AND cs.time_end      > ?
            LIMIT 1
        ");
        $classConflict->execute([$classId, $dayOfWeek, $academicYear, $endNorm, $startNorm]);
        if ($c = $classConflict->fetch()) {
            $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
            $this->flash('error', 'Şube çakışması: Bu şubenin seçilen gün ve saatte başka bir dersi var (' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        // 2. Öğretmen çakışma kontrolü
        $teacherConflict = $db->prepare("
            SELECT cs.id, cs.time_start, cs.time_end, cl.name AS class_name, co.name AS course_name
            FROM class_schedules cs
            LEFT JOIN classes cl ON cl.id = cs.class_id
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE cs.teacher_id    = ?
              AND cs.day_of_week   = ?
              AND cs.academic_year = ?
              AND cs.is_active     = 1
              AND cs.time_start    < ?
              AND cs.time_end      > ?
            LIMIT 1
        ");
        $teacherConflict->execute([$teacherId, $dayOfWeek, $academicYear, $endNorm, $startNorm]);
        if ($c = $teacherConflict->fetch()) {
            $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
            $this->flash('error', 'Öğretmen çakışması: Bu öğretmenin seçilen gün ve saatte başka bir dersi var (' . ($c['class_name'] ?: 'Şube') . ' - ' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        // 3. Derslik çakışma kontrolü (classroom doluysa)
        if ($classroom !== null) {
            $roomConflict = $db->prepare("
                SELECT cs.id, cs.time_start, cs.time_end, cl.name AS class_name, co.name AS course_name
                FROM class_schedules cs
                LEFT JOIN classes cl ON cl.id = cs.class_id
                LEFT JOIN courses co ON co.id = cs.course_id
                WHERE cs.classroom IS NOT NULL
                  AND TRIM(cs.classroom) <> ''
                  AND LOWER(TRIM(cs.classroom)) = LOWER(TRIM(?))
                  AND cs.day_of_week   = ?
                  AND cs.academic_year = ?
                  AND cs.is_active     = 1
                  AND cs.time_start    < ?
                  AND cs.time_end      > ?
                LIMIT 1
            ");
            $roomConflict->execute([$classroom, $dayOfWeek, $academicYear, $endNorm, $startNorm]);
            if ($c = $roomConflict->fetch()) {
                $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
                $this->flash('error', "Derslik çakışması: \"{$classroom}\" dersliği seçilen gün ve saatte kullanımda (" . ($c['class_name'] ?: 'Şube') . ' - ' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
                $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
            }
        }

        $db->prepare("
            INSERT INTO class_schedules
                (class_id, course_id, teacher_id, day_of_week,
                 time_start, time_end, classroom, academic_year, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ")->execute([
            $classId, $courseId, $teacherId, $dayOfWeek,
            $startNorm, $endNorm, $classroom, $academicYear,
        ]);
        $scheduleId = (int) $db->lastInsertId();
        TermIsolation::stamp($db, 'class_schedules', $scheduleId,
            self::resolveTermIdForAcademicYear($academicYear)
                ?? TermIsolation::classTermId($db, (int) $classId)
                ?? TermController::activeTermId());

        if (class_exists('AuditService')) {
            AuditService::log(
                'SCHEDULE_CREATE',
                'schedule',
                'class_schedule',
                $scheduleId ?: null,
                null,
                [
                    'class_id'      => $classId,
                    'course_id'     => $courseId,
                    'teacher_id'    => $teacherId,
                    'day_of_week'   => $dayOfWeek,
                    'time_start'    => $startNorm,
                    'time_end'      => $endNorm,
                    'classroom'     => $classroom,
                    'academic_year' => $academicYear,
                ]
            );
        }

        $this->flash('success', 'Ders programa eklendi.');
        $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
    }

    // ────────────────────────────────────────────────────────────────
    // DERS SİL
    // ────────────────────────────────────────────────────────────────

    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_delete');
        CSRF::verifyOrFail();
        if (DersProgramiYayin::legacyLocked(Database::getInstance()->getConnection())) {
            $this->flash('error', DersProgramiYayin::LEGACY_LOCK_MESSAGE);
            $this->redirect('/panel/program');
        }

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM class_schedules WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            $this->redirect('/panel/program');
        }

        $db->prepare("DELETE FROM class_schedules WHERE id = ?")->execute([$id]);

        if (class_exists('AuditService')) {
            AuditService::log(
                'SCHEDULE_DELETE',
                'schedule',
                'class_schedule',
                $id,
                [
                    'class_id'      => (int) $row['class_id'],
                    'course_id'     => (int) $row['course_id'],
                    'teacher_id'    => (int) $row['teacher_id'],
                    'day_of_week'   => (int) $row['day_of_week'],
                    'time_start'    => $row['time_start'],
                    'time_end'      => $row['time_end'],
                    'classroom'     => $row['classroom'],
                    'academic_year' => $row['academic_year'],
                ],
                null
            );
        }

        $this->flash('success', 'Ders programdan çıkarıldı.');
        $this->redirect('/panel/program?sinif=' . $row['class_id'] . '&yil=' . urlencode($row['academic_year']));
    }

    private function resolveDefaultAcademicYear(): string
    {
        $activeTerm = TermController::activeTerm();
        $termName   = trim((string) ($activeTerm['name'] ?? ''));
        if ($termName !== '') {
            if (preg_match('/(\d{4}-\d{4})/', $termName, $m)) {
                return $m[1];
            }
            return $termName;
        }
        $y = (int) date('Y');
        return $y . '-' . ($y + 1);
    }

    /**
     * Ders programına yazılacak dönem ID'sini girilen akademik yıla göre çözer.
     * Eski dönemde açılmış bir şubeye yeni akademik yılda ders eklendiğinde, kaydın
     * yanlışlıkla şubenin eski dönemine damgalanıp Yoklama ekranından kaybolmasını önler.
     */
    public static function resolveTermIdForAcademicYear(string $academicYear): ?int
    {
        $raw    = trim($academicYear);
        $target = TermController::academicYearFromName($raw) ?? $raw;
        if ($target === '') {
            return null;
        }

        $matches = static function (array $term) use ($target): bool {
            $name = trim((string) ($term['name'] ?? ''));
            if ($name === '') {
                return false;
            }
            $yr = TermController::academicYearFromName($name);
            return ($yr !== null && $yr === $target) || $name === $target;
        };

        $working = TermController::activeTerm();
        if ($working && $matches($working)) {
            return (int) $working['id'];
        }

        $fallbackId = null;
        foreach (TermController::allTerms() as $term) {
            if (!$matches($term)) {
                continue;
            }
            if (!empty($term['is_active'])) {
                return (int) $term['id'];
            }
            if ($fallbackId === null) {
                $fallbackId = (int) $term['id'];
            }
        }
        return $fallbackId;
    }
}
