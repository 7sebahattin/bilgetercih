<?php
/**
 * ClassController — Şube Yönetimi (eski adı: Sınıf Yönetimi)
 * NOT: Bu controller aslında "şubeleri" yönetir. Sınıf kavramı school_grade alanında tutulur.
 *
 * Routes:
 *   GET  /panel/siniflar       → index()
 *   POST /panel/sinif/kaydet   → store()
 *   GET  /panel/sinif/{id}     → show()
 */
class ClassController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_read');
        $db = Database::getInstance()->getConnection();

        // Aktif dönemin academic_year'ına göre filtrele
        $termRow = $db->query("SELECT name FROM terms WHERE is_active = 1 LIMIT 1")->fetch();
        $termName = $termRow['name'] ?? '';
        $ayFilter = '';
        $ayBind   = [];
        if (preg_match('/(\d{4}-\d{4})/', $termName, $m)) {
            $ayFilter = 'WHERE c.academic_year = :ay';
            $ayBind   = [':ay' => $m[1]];
        }

        $stmt = $db->prepare("
            SELECT c.*,
                   COUNT(ce.id) AS enrolled
            FROM classes c
            LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
            $ayFilter
            GROUP BY c.id
            ORDER BY c.is_active DESC, c.name
        ");
        $stmt->execute($ayBind);
        $classes = $stmt->fetchAll();

        $this->view('classes/index', [
            'page_title' => 'Şubeler',
            'classes'    => $classes,
            'errors'     => $_SESSION['form_errors'] ?? [],
            'canCreate'  => Auth::can('classes_create'),
        ]);
        unset($_SESSION['form_errors']);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_create');
        CSRF::verifyOrFail();

        $name     = trim($_POST['name'] ?? '');
        $capacity = (int) ($_POST['capacity'] ?? 0);

        if (!$name) {
            $_SESSION['form_errors'] = ['name' => 'Şube adı zorunludur.'];
            $this->redirect('/panel/siniflar');
        }

        $db = Database::getInstance()->getConnection();

        // Aktif dönemden academic_year türet, yoksa mevcut yılı kullan
        $termRow = $db->query("SELECT name FROM terms WHERE is_active = 1 LIMIT 1")->fetch();
        $termName = $termRow['name'] ?? '';
        // "2025-2026 Bahar" → "2025-2026" (ilk 9 karakter veya YYYY formatı)
        if (preg_match('/(\d{4}-\d{4})/', $termName, $m)) {
            $academicYear = $m[1];
        } else {
            $y = (int) date('Y');
            $academicYear = $y . '-' . ($y + 1);
        }

        $db->prepare("
            INSERT INTO classes (name, academic_year, capacity, is_active, created_at)
            VALUES (:name, :ay, :cap, 1, NOW())
        ")->execute([':name' => $name, ':ay' => $academicYear, ':cap' => max(0, $capacity)]);

        $this->flash('success', "Şube \"$name\" oluşturuldu.");
        $this->redirect('/panel/siniflar');
    }

    public function show(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('classes_read');
        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("
            SELECT c.*
            FROM classes c
            WHERE c.id = ? LIMIT 1
        ");
        $stmt->execute([$id]);
        $class = $stmt->fetch();
        if (!$class) {
            $this->redirect('/panel/siniflar');
        }

        // Öğrenciler
        $students = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone,
                   sp.student_number, sp.school_grade,
                   ce.enrolled_at
            FROM class_enrollments ce
            JOIN users u ON u.id = ce.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE ce.class_id = ? AND ce.left_at IS NULL
            ORDER BY u.first_name
        ");
        $students->execute([$id]);
        $students = $students->fetchAll();

        // Ders programı
        $schedule = $db->prepare("
            SELECT cs.*, co.name AS course_name,
                   u.first_name AS t_first, u.last_name AS t_last
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id
            LEFT JOIN users u ON u.id = cs.teacher_id
            WHERE cs.class_id = ? AND cs.is_active = 1
            ORDER BY cs.day_of_week, cs.time_start
        ");
        $schedule->execute([$id]);
        $schedule = $schedule->fetchAll();

        // Sınıfa eklenmemiş aktif öğrenciler (enroll modali için)
        $termId = TermController::activeTermId();
        $unassigned = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, sp.student_number
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.role_id = 7 AND u.status = 'active'
              AND u.id NOT IN (
                  SELECT student_id FROM class_enrollments
                  WHERE class_id = ? AND left_at IS NULL
              )
            ORDER BY u.first_name, u.last_name
        ");
        $unassigned->execute([$id]);
        $unassigned = $unassigned->fetchAll();

        // Dersler (schedule modali için)
        $courses = $db->query("SELECT id, name, color_hex FROM courses WHERE is_active=1 ORDER BY name")->fetchAll();

        // Öğretmenler
        $teachers = $db->query("
            SELECT u.id, u.first_name, u.last_name
            FROM users u WHERE u.role_id = 6 AND u.status = 'active'
            ORDER BY u.first_name
        ")->fetchAll();

        $this->view('classes/show', [
            'page_title'  => $class['name'],
            'class'       => $class,
            'students'    => $students,
            'schedule'    => $schedule,
            'unassigned'  => $unassigned,
            'courses'     => $courses,
            'teachers'    => $teachers,
            'termId'      => $termId,
        ]);
    }

    // ── Şube adı ve kontenjan güncelle ───────────────────────────────
    public function updateSettings(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();

        $classId  = (int) ($params['id'] ?? 0);
        $name     = trim($_POST['name'] ?? '');
        $capacity = max(0, (int) ($_POST['capacity'] ?? 0));

        if (!$classId || $name === '') {
            $this->flash('error', 'Şube adı boş olamaz.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("UPDATE classes SET name = ?, capacity = ? WHERE id = ?")
           ->execute([$name, $capacity, $classId]);

        $this->flash('success', 'Şube ayarları güncellendi.');
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Öğrenci sınıfa ekle ──────────────────────────────────────────
    public function enroll(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();

        $classId    = (int) $params['id'];
        $studentIds = (array) ($_POST['student_ids'] ?? []);
        $termId     = TermController::activeTermId();

        if (empty($studentIds)) {
            $this->flash('error', 'En az bir öğrenci seçin.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            INSERT IGNORE INTO class_enrollments (class_id, term_id, student_id, enrolled_at)
            VALUES (:cid, :tid, :sid, CURDATE())
        ");
        foreach ($studentIds as $sid) {
            $sid = (int) $sid;
            if ($sid > 0) {
                $stmt->execute([':cid' => $classId, ':tid' => $termId, ':sid' => $sid]);
            }
        }

        $this->flash('success', count($studentIds) . ' öğrenci sınıfa eklendi.');
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Öğrenciyi sınıftan çıkar ─────────────────────────────────────
    public function unenroll(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();

        $classId   = (int) $params['id'];
        $studentId = (int) $params['sid'];

        $db = Database::getInstance()->getConnection();
        $db->prepare("
            UPDATE class_enrollments SET left_at = CURDATE()
            WHERE class_id = ? AND student_id = ? AND left_at IS NULL
        ")->execute([$classId, $studentId]);

        $this->flash('success', 'Öğrenci sınıftan çıkarıldı.');
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Ders programına ekleme ────────────────────────────────────────
    public function addSchedule(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_create');
        CSRF::verifyOrFail();

        $classId   = (int) $params['id'];
        $courseId  = (int) ($_POST['course_id']  ?? 0);
        $teacherId = (int) ($_POST['teacher_id'] ?? 0);
        $day       = (int) ($_POST['day_of_week'] ?? 0);
        $start     = $_POST['time_start'] ?? '';
        $end       = $_POST['time_end']   ?? '';
        $classroom = trim($_POST['classroom'] ?? '');

        if (!$courseId || !$teacherId || !$day || !$start || !$end) {
            $this->flash('error', 'Tüm zorunlu alanları doldurun.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db = Database::getInstance()->getConnection();
        $ayStmt = $db->prepare("SELECT academic_year FROM classes WHERE id=?");
        $ayStmt->execute([$classId]);
        $ay = $ayStmt->fetchColumn();

        $db->prepare("
            INSERT INTO class_schedules
                (class_id, course_id, teacher_id, day_of_week, time_start, time_end, classroom, academic_year, is_active)
            VALUES (:cid,:coid,:tid,:day,:ts,:te,:room,:ay,1)
        ")->execute([
            ':cid'  => $classId, ':coid' => $courseId, ':tid'  => $teacherId,
            ':day'  => $day,     ':ts'   => $start,    ':te'   => $end,
            ':room' => $classroom ?: null, ':ay' => $ay,
        ]);

        $this->flash('success', 'Ders programına eklendi.');
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Ders programından sil ─────────────────────────────────────────
    public function deleteSchedule(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_delete');
        CSRF::verifyOrFail();

        $classId = (int) $params['id'];
        $pid     = (int) $params['pid'];

        $db = Database::getInstance()->getConnection();
        $db->prepare("DELETE FROM class_schedules WHERE id=? AND class_id=?")
           ->execute([$pid, $classId]);

        $this->flash('success', 'Ders programdan silindi.');
        $this->redirect("/panel/sinif/$classId");
    }
}
