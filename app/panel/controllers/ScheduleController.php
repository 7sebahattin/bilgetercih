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

        $classId     = (int) $this->query('sinif', 0);
        $teacherId   = (int) $this->query('ogretmen', 0);
        $academicYear = trim($this->query('yil', date('Y') . '-' . (date('Y') + 1)));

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

        // Öğretmen ise kendi programını göster
        if (Auth::hasRole(['ogretmen']) && !Auth::hasRole(['admin', 'yonetici'])) {
            $teacherId = Auth::id();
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

        if ($classId || $teacherId) {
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

        $canManage = Auth::hasRole(['admin', 'yonetici']);

        $this->view('schedule/index', [
            'page_title'   => 'Ders Programı',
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
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // DERS EKLE
    // ────────────────────────────────────────────────────────────────

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_create');
        CSRF::verifyOrFail();

        $classId     = (int) ($_POST['class_id']    ?? 0);
        $courseId    = (int) ($_POST['course_id']   ?? 0);
        $teacherId   = (int) ($_POST['teacher_id']  ?? 0);
        $dayOfWeek   = (int) ($_POST['day_of_week'] ?? 0);
        $timeStart   = trim($_POST['time_start']   ?? '');
        $timeEnd     = trim($_POST['time_end']     ?? '');
        $classroom   = trim($_POST['classroom']    ?? '') ?: null;
        $academicYear = trim($_POST['academic_year'] ?? date('Y') . '-' . (date('Y') + 1));

        if (!$classId || !$courseId || !$teacherId || !$dayOfWeek || !$timeStart || !$timeEnd) {
            $this->flash('error', 'Tüm zorunlu alanlar doldurulmalıdır.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        if ($dayOfWeek < 1 || $dayOfWeek > 7) {
            $this->flash('error', 'Geçersiz gün.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        if ($timeStart >= $timeEnd) {
            $this->flash('error', 'Başlangıç saati bitiş saatinden önce olmalıdır.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        $db = Database::getInstance()->getConnection();

        // Öğretmen çakışma kontrolü
        $conflict = $db->prepare("
            SELECT id FROM class_schedules
            WHERE teacher_id   = ?
              AND day_of_week  = ?
              AND academic_year = ?
              AND is_active    = 1
              AND time_start   < ?
              AND time_end     > ?
            LIMIT 1
        ");
        $conflict->execute([$teacherId, $dayOfWeek, $academicYear, $timeEnd, $timeStart]);
        if ($conflict->fetch()) {
            $this->flash('error', 'Bu öğretmenin seçilen gün ve saatte başka bir dersi var (çakışma).');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        // Sınıf çakışma kontrolü
        $classConflict = $db->prepare("
            SELECT id FROM class_schedules
            WHERE class_id    = ?
              AND day_of_week = ?
              AND academic_year = ?
              AND is_active   = 1
              AND time_start  < ?
              AND time_end    > ?
            LIMIT 1
        ");
        $classConflict->execute([$classId, $dayOfWeek, $academicYear, $timeEnd, $timeStart]);
        if ($classConflict->fetch()) {
            $this->flash('error', 'Bu sınıfın seçilen gün ve saatte başka bir dersi var (çakışma).');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        $db->prepare("
            INSERT INTO class_schedules
                (class_id, course_id, teacher_id, day_of_week,
                 time_start, time_end, classroom, academic_year)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([$classId, $courseId, $teacherId, $dayOfWeek,
                     $timeStart, $timeEnd, $classroom, $academicYear]);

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

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT class_id, academic_year FROM class_schedules WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            $this->redirect('/panel/program');
        }

        $db->prepare("DELETE FROM class_schedules WHERE id=?")->execute([$id]);

        $this->flash('success', 'Ders programdan çıkarıldı.');
        $this->redirect('/panel/program?sinif=' . $row['class_id'] . '&yil=' . urlencode($row['academic_year']));
    }
}
