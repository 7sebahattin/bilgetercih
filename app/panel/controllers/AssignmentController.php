<?php
/**
 * AssignmentController — Ödev Yönetimi
 *
 * Routes:
 *   GET  /panel/odevler          → index()
 *   POST /panel/odev/kaydet      → store()
 *   GET  /panel/odev/{id}        → show()
 *   POST /panel/odev/{id}/teslim → submit()
 */
class AssignmentController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'ogrenci']);
        Auth::requirePermission('assignments_read');
        $db       = Database::getInstance()->getConnection();
        $userId   = Auth::id();
        $isTeacher = Auth::hasRole(['admin', 'yonetici', 'ogretmen']);
        $pag      = $this->paginate(25);

        $classId = (int) $this->query('sinif', 0);
        $status  = $this->query('durum', '');

        if ($isTeacher) {
            // Öğretmen: kendi ödevleri
            $where = ['a.teacher_id = :tid'];
            $binds = [':tid' => $userId];
            if ($classId) { $where[] = 'a.class_id = :cid'; $binds[':cid'] = $classId; }

            $whereStr  = 'WHERE ' . implode(' AND ', $where);
            $countStmt = $db->prepare("SELECT COUNT(*) FROM assignments a $whereStr");
            $countStmt->execute($binds);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT a.*, co.name AS course_name, cl.name AS class_name,
                       COUNT(s.id) AS submitted_count,
                       (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id=a.class_id AND ce.left_at IS NULL) AS total_students
                FROM assignments a
                JOIN courses co ON co.id = a.course_id
                JOIN classes cl ON cl.id = a.class_id
                LEFT JOIN assignment_submissions s ON s.assignment_id=a.id AND s.status IN ('submitted','graded')
                $whereStr
                GROUP BY a.id
                ORDER BY a.due_date DESC
                LIMIT :limit OFFSET :offset
            ");
        } else {
            // Öğrenci: sınıfındaki ödevler
            $where = [
                'EXISTS (SELECT 1 FROM class_enrollments ce WHERE ce.class_id=a.class_id AND ce.student_id=:sid AND ce.left_at IS NULL)',
            ];
            $binds = [':sid' => $userId];
            if ($status === 'bekleyen') {
                $where[] = 'a.due_date >= CURDATE()';
                $where[] = 'NOT EXISTS (SELECT 1 FROM assignment_submissions sub WHERE sub.assignment_id=a.id AND sub.student_id=:sid2 AND sub.status IN (\'submitted\',\'graded\'))';
                $binds[':sid2'] = $userId;
            }

            $whereStr  = 'WHERE ' . implode(' AND ', $where);
            $countStmt = $db->prepare("SELECT COUNT(*) FROM assignments a $whereStr");
            $countStmt->execute($binds);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT a.*, co.name AS course_name, cl.name AS class_name,
                       sub.status AS my_status
                FROM assignments a
                JOIN courses co ON co.id = a.course_id
                JOIN classes cl ON cl.id = a.class_id
                LEFT JOIN assignment_submissions sub ON sub.assignment_id=a.id AND sub.student_id=:sid3
                $whereStr
                ORDER BY a.due_date ASC
                LIMIT :limit OFFSET :offset
            ");
            $binds[':sid3'] = $userId;
        }

        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $assignments = $stmt->fetchAll();

        // Öğretmene sınıf listesi
        $classes = [];
        if ($isTeacher) {
            $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll();
        }

        // Ders listesi (öğretmen için yeni ödev formu)
        $courses = $isTeacher
            ? $db->query("SELECT id, name FROM courses WHERE is_active=1 ORDER BY name")->fetchAll()
            : [];

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('assignments/index', [
            'page_title'  => 'Ödevler',
            'assignments' => $assignments,
            'classes'     => $classes,
            'courses'     => $courses,
            'total'       => $total,
            'totalPages'  => $totalPages,
            'page'        => $pag['page'],
            'classId'     => $classId,
            'status'      => $status,
            'isTeacher'   => $isTeacher,
        ]);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogretmen']);
        Auth::requirePermission('assignments_create');
        CSRF::verifyOrFail();

        $db      = Database::getInstance()->getConnection();
        $title   = trim($_POST['title']    ?? '');
        $desc    = trim($_POST['description'] ?? '') ?: null;
        $classId = (int) ($_POST['class_id']  ?? 0);
        $courseId = (int) ($_POST['course_id'] ?? 0);
        $dueDate  = trim($_POST['due_date']   ?? '');
        $maxScore = (int) ($_POST['max_score'] ?? 100) ?: 100;

        if (!$title || !$classId || !$courseId || !$dueDate) {
            $this->flash('error', 'Başlık, sınıf, ders ve son tarih zorunludur.');
            $this->redirect('/panel/odevler');
        }

        $db->prepare("
            INSERT INTO assignments (class_id, course_id, teacher_id, title, description, due_date, max_score)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$classId, $courseId, Auth::id(), $title, $desc, $dueDate, $maxScore]);

        $this->flash('success', 'Ödev oluşturuldu.');
        $this->redirect('/panel/odevler');
    }

    public function show(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'ogrenci']);
        Auth::requirePermission('assignments_read');
        $id      = (int) ($params['id'] ?? 0);
        $db      = Database::getInstance()->getConnection();
        $userId  = Auth::id();

        $stmt = $db->prepare("
            SELECT a.*, co.name AS course_name, cl.name AS class_name,
                   CONCAT(u.first_name,' ',u.last_name) AS teacher_name
            FROM assignments a
            JOIN courses co ON co.id = a.course_id
            JOIN classes cl ON cl.id = a.class_id
            JOIN users u ON u.id = a.teacher_id
            WHERE a.id=? LIMIT 1
        ");
        $stmt->execute([$id]);
        $assignment = $stmt->fetch();
        if (!$assignment) $this->redirect('/panel/odevler');

        $isTeacher = Auth::hasRole(['admin', 'yonetici', 'ogretmen']);

        // Öğrenci rolü yalnızca aktif kayıtlı olduğu sınıfın ödevini görebilir (IDOR koruması)
        if (!$isTeacher && !$this->isStudentEnrolled($db, (int) $assignment['class_id'], $userId)) {
            $this->redirect('/panel/yetkisiz');
        }

        // Teslimler (öğretmen görür)
        $submissions = [];
        if ($isTeacher) {
            $subStmt = $db->prepare("
                SELECT s.*, CONCAT(u.first_name,' ',u.last_name) AS student_name,
                       sp.student_number
                FROM assignment_submissions s
                JOIN users u ON u.id = s.student_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE s.assignment_id=?
                ORDER BY s.submitted_at DESC
            ");
            $subStmt->execute([$id]);
            $submissions = $subStmt->fetchAll();
        }

        // Kendi teslimim (öğrenci görür)
        $mySubmission = null;
        if (!$isTeacher) {
            $myStmt = $db->prepare("SELECT * FROM assignment_submissions WHERE assignment_id=? AND student_id=? LIMIT 1");
            $myStmt->execute([$id, $userId]);
            $mySubmission = $myStmt->fetch() ?: null;
        }

        $this->view('assignments/show', [
            'page_title'   => $assignment['title'],
            'assignment'   => $assignment,
            'submissions'  => $submissions,
            'mySubmission' => $mySubmission,
            'isTeacher'    => $isTeacher,
        ]);
    }

    public function submit(array $params = []): void
    {
        Auth::requireRole(['ogrenci']);
        Auth::requirePermission('assignments_read');
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $db     = Database::getInstance()->getConnection();
        $userId = Auth::id();

        $stmt = $db->prepare("SELECT id, class_id, due_date FROM assignments WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $assignment = $stmt->fetch();
        if (!$assignment) $this->redirect('/panel/odevler');

        if (!$this->isStudentEnrolled($db, (int) $assignment['class_id'], $userId)) {
            $this->redirect('/panel/yetkisiz');
        }

        // Notlandırılmış ödev tekrar teslim edilip üzerine yazılamaz
        $existingStmt = $db->prepare("SELECT status FROM assignment_submissions WHERE assignment_id=? AND student_id=? LIMIT 1");
        $existingStmt->execute([$id, $userId]);
        if ($existingStmt->fetchColumn() === 'graded') {
            $this->flash('error', 'Notlandırılmış ödev güncellenemez.');
            $this->redirect('/panel/odev/' . $id);
        }

        $isLate  = date('Y-m-d') > $assignment['due_date'];
        $status  = $isLate ? 'late' : 'submitted';
        $content = trim($_POST['content'] ?? '') ?: null;

        $this->saveSubmission($db, $id, $userId, $status, $content);

        $this->flash('success', $isLate ? 'Ödev geç teslim edildi.' : 'Ödev teslim edildi.');
        $this->redirect('/panel/odev/' . $id);
    }

    /**
     * Öğrencinin ilgili sınıfa aktif kaydının olup olmadığını doğrular.
     */
    private function isStudentEnrolled(\PDO $db, int $classId, int $studentId): bool
    {
        $stmt = $db->prepare("
            SELECT 1 FROM class_enrollments
            WHERE class_id = ? AND student_id = ? AND left_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([$classId, $studentId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Ödev teslimini mevcut tablo şemasına göre kaydeder (content / submission_text fallback).
     */
    private function saveSubmission(\PDO $db, int $assignmentId, int $studentId, string $status, ?string $content): void
    {
        $textCol   = null;
        $allowNull = true;

        try {
            $cols   = $db->query("SHOW COLUMNS FROM assignment_submissions")->fetchAll(\PDO::FETCH_ASSOC);
            $colMap = [];
            foreach ($cols as $col) {
                $colMap[$col['Field']] = $col;
            }
            foreach (['content', 'submission_text'] as $candidate) {
                if (isset($colMap[$candidate])) {
                    $textCol   = $candidate;
                    $allowNull = (($colMap[$candidate]['Null'] ?? 'YES') === 'YES');
                    break;
                }
            }
        } catch (\Throwable $e) {
            error_log('AssignmentController::saveSubmission column inspect error: ' . $e->getMessage());
        }

        if ($textCol !== null) {
            $value = ($content === null && !$allowNull) ? '' : $content;
            try {
                $db->prepare("
                    INSERT INTO assignment_submissions (assignment_id, student_id, {$textCol}, status, submitted_at)
                    VALUES (?, ?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE
                        {$textCol}=VALUES({$textCol}), status=VALUES(status), submitted_at=NOW()
                ")->execute([$assignmentId, $studentId, $value, $status]);
                return;
            } catch (\PDOException $e) {
                error_log('AssignmentController::saveSubmission text insert fallback: ' . $e->getMessage());
            }
        }

        $db->prepare("
            INSERT INTO assignment_submissions (assignment_id, student_id, status, submitted_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                status=VALUES(status), submitted_at=NOW()
        ")->execute([$assignmentId, $studentId, $status]);
    }
}
