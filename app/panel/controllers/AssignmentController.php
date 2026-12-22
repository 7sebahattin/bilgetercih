<?php
/**
 * AssignmentController — Ödev Yönetimi
 *
 * Routes:
 *   GET  /panel/odevler              → index()
 *   POST /panel/odev/kaydet          → store()
 *   GET  /panel/odev/{id}            → show()
 *   POST /panel/odev/{id}/teslim     → submit()
 *   POST /panel/odev/{id}/notla      → gradeSubmission()
 *   POST /panel/odev/{id}/guncelle   → update()
 *   POST /panel/odev/{id}/sil        → destroy()
 */
class AssignmentController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'ogrenci']);
        Auth::requirePermission('assignments_read');
        $db       = Database::getInstance()->getConnection();
        $userId    = Auth::id();
        $isTeacher = Auth::hasRole(['admin', 'yonetici', 'ogretmen']);
        $canSeeAll = Auth::hasRole(['admin', 'yonetici']);
        $canCreate = Auth::hasRole(['admin', 'yonetici', 'ogretmen']) && Auth::can('assignments_create');
        $pag       = $this->paginate(25);

        $classId = (int) $this->query('sinif', 0);
        $status  = $this->query('durum', '');

        if ($isTeacher) {
            // Admin & yönetici tüm ödevleri görür; öğretmen yalnızca kendi ödevlerini görür
            $where = [];
            $binds = [];
            if (!$canSeeAll) {
                $where[]       = 'a.teacher_id = :tid';
                $binds[':tid'] = $userId;
            }
            if ($classId) {
                $where[]       = 'a.class_id = :cid';
                $binds[':cid'] = $classId;
            }

            $whereStr  = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
            $countStmt = $db->prepare("SELECT COUNT(*) FROM assignments a $whereStr");
            $countStmt->execute($binds);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT a.*, co.name AS course_name, cl.name AS class_name,
                       CONCAT(u.first_name,' ',u.last_name) AS teacher_name,
                       COUNT(s.id) AS submitted_count,
                       SUM(CASE WHEN s.status = 'graded' THEN 1 ELSE 0 END) AS graded_count,
                       (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id=a.class_id AND ce.left_at IS NULL) AS total_students
                FROM assignments a
                JOIN courses co ON co.id = a.course_id
                JOIN classes cl ON cl.id = a.class_id
                LEFT JOIN users u ON u.id = a.teacher_id
                LEFT JOIN assignment_submissions s ON s.assignment_id=a.id AND s.status IN ('submitted','graded','late')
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

        // Öğretmene/idareye sınıf ve şube→ders listesi (aktif ders programına göre)
        $teacherScoped  = TeacherScope::applies();
        $classes        = [];
        $coursesByClass = [];
        if ($isTeacher) {
            if ($teacherScoped) {
                $classes = TeacherScope::classes($db, (int) $userId);
            } else {
                [$cFrag, $cBinds] = TermIsolation::classScope(
                    $db, 'classes', 'c', TermController::activeTermId(), TermController::academicYear()
                );
                $cStmt = $db->prepare("SELECT c.id, c.name FROM classes c WHERE c.is_active = 1 {$cFrag} ORDER BY c.name");
                $cStmt->execute($cBinds);
                $classes = $cStmt->fetchAll();
            }
            if ($canCreate && !empty($classes)) {
                $classIds       = array_map(static fn(array $cl): int => (int) $cl['id'], $classes);
                $coursesByClass = TeacherScope::coursesByClass($db, $classIds, $teacherScoped ? (int) $userId : null);
            }
        }

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('assignments/index', [
            'page_title'     => 'Ödevler',
            'assignments'    => $assignments,
            'classes'        => $classes,
            'coursesByClass' => $coursesByClass,
            'teacherScoped'  => $teacherScoped,
            'total'          => $total,
            'totalPages'     => $totalPages,
            'page'           => $pag['page'],
            'classId'        => $classId,
            'status'         => $status,
            'isTeacher'      => $isTeacher,
            'canSeeAll'      => $canSeeAll,
            'canCreate'      => $canCreate,
        ]);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('assignments_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $db  = Database::getInstance()->getConnection();
        $chk = self::validateInput($db, $_POST, (int) Auth::id(), TeacherScope::applies(), date('Y-m-d'));
        if ($chk['error'] !== null) {
            $this->flash('error', $chk['error']);
            $this->redirect('/panel/odevler');
        }
        ['title' => $title, 'desc' => $desc, 'class_id' => $classId, 'course_id' => $courseId,
         'due_date' => $dueDate, 'max_score' => $maxScore] = $chk['data'];

        $db->prepare("
            INSERT INTO assignments (class_id, course_id, teacher_id, title, description, due_date, max_score)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$classId, $courseId, Auth::id(), $title, $desc, $dueDate, $maxScore]);
        $newId = (int) $db->lastInsertId();
        TermIsolation::stamp($db, 'assignments', $newId, TermIsolation::termForDate($db, $dueDate));

        if (class_exists('AuditService')) {
            AuditService::log('ASSIGNMENT_CREATE', 'assignments', 'assignment', $newId, null, [
                'title'     => $title,
                'class_id'  => $classId,
                'course_id' => $courseId,
                'due_date'  => $dueDate,
                'max_score' => $maxScore,
            ]);
        }

        $this->flash('success', 'Ödev oluşturuldu.');
        $this->redirect('/panel/odevler');
    }

    /** Ödev puanı üst sınırı. */
    public const MAX_SCORE = 1000;

    /** Son tarih: geçerli Y-m-d (input type=date). Saf; test edilir. */
    public static function normDueDate(string $raw): ?string
    {
        $raw = trim($raw);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        return (int) $m[1] < 2000 ? null : $raw;
    }

    /** Puan: 1–MAX_SCORE arası tam sayı; boşsa 100. Saf; test edilir. */
    public static function normMaxScore(mixed $raw): ?int
    {
        $raw = is_scalar($raw) ? trim((string) $raw) : '';
        if ($raw === '') {
            return 100;
        }
        if (!preg_match('/^\d{1,5}$/', $raw)) {
            return null;
        }
        $v = (int) $raw;
        return ($v >= 1 && $v <= self::MAX_SCORE) ? $v : null;
    }

    /**
     * Ödev formu doğrulaması: Türkçe büyük harf (TrUpper), zorunlu alanlar, gerçek tarih (geçmiş gün
     * yalnız eski değer aynen kalıyorsa), 1–1000 puan, aktif şube ve aktif ders (courses.is_active=1),
     * dersin seçilen şubenin aktif ders programında tanımlı olması (öğretmen için yalnız o şubede
     * kendisinin girdiği ders).
     *
     * @return array{error:?string, data:array<string,mixed>}
     */
    public static function validateInput(\PDO $db, array $in, int $userId, bool $teacherScoped, string $today,
                                         ?string $keepDue = null, ?int $keepClassId = null, ?int $keepCourseId = null): array
    {
        if (!class_exists('TrUpper', false)) {
            require_once __DIR__ . '/../../../core/TrUpper.php';
        }
        if (!class_exists('TeacherScope', false)) {
            require_once __DIR__ . '/../../../core/TeacherScope.php';
        }

        $title    = TrUpper::text(is_string($in['title'] ?? null) ? $in['title'] : '', false);
        $descRaw  = TrUpper::text(is_string($in['description'] ?? null) ? $in['description'] : '', true);
        $classId  = (int) ($in['class_id'] ?? 0);
        $courseId = (int) ($in['course_id'] ?? 0);
        $dueRaw   = is_string($in['due_date'] ?? null) ? $in['due_date'] : '';
        $fail     = static fn(string $m): array => ['error' => $m, 'data' => []];

        if ($title === '' || $classId <= 0 || $courseId <= 0 || trim($dueRaw) === '') {
            return $fail('Başlık, sınıf, ders ve son tarih zorunludur.');
        }
        if (mb_strlen($title, 'UTF-8') > 255) {
            return $fail('Başlık en çok 255 karakter olabilir.');
        }
        $due = self::normDueDate($dueRaw);
        if ($due === null) {
            return $fail('Geçersiz son tarih.');
        }
        if ($due < $today && $due !== $keepDue) {
            return $fail('Son tarih geçmiş bir gün olamaz.');
        }
        $score = self::normMaxScore($in['max_score'] ?? '');
        if ($score === null) {
            return $fail('Puan 1 ile ' . self::MAX_SCORE . ' arasında tam sayı olmalı.');
        }

        $st = $db->prepare("SELECT 1 FROM classes WHERE id = ? AND is_active = 1 LIMIT 1");
        $st->execute([$classId]);
        if (!$st->fetchColumn() && $classId !== $keepClassId) {
            return $fail('Seçilen şube bulunamadı.');
        }

        $samePair = ($keepClassId !== null && $keepCourseId !== null
            && $classId === $keepClassId && $courseId === $keepCourseId);

        $st = $db->prepare("SELECT is_active FROM courses WHERE id = ? LIMIT 1");
        $st->execute([$courseId]);
        $courseActive = $st->fetchColumn();
        if ($courseActive === false) {
            return $fail('Seçilen ders bulunamadı.');
        }
        if ((int) $courseActive !== 1 && !$samePair) {
            return $fail('Seçilen ders aktif değil.');
        }

        if ($teacherScoped && $classId !== $keepClassId && !TeacherScope::canSeeClass($db, $userId, $classId)) {
            return $fail('Yalnızca dersine girdiğiniz şubelere ödev verebilirsiniz.');
        }

        if (!$samePair) {
            if ($teacherScoped) {
                if (!TeacherScope::classHasCourse($db, $classId, $courseId, $userId)) {
                    return $fail('Yalnızca bu şubede girdiğiniz dersler için ödev verebilirsiniz.');
                }
            } elseif (!TeacherScope::classHasCourse($db, $classId, $courseId, null)) {
                return $fail('Seçilen ders bu şubenin aktif ders programında tanımlı değil.');
            }
        }

        return ['error' => null, 'data' => [
            'title'     => $title,
            'desc'      => $descRaw !== '' ? $descRaw : null,
            'class_id'  => $classId,
            'course_id' => $courseId,
            'due_date'  => $due,
            'max_score' => $score,
        ]];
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
        $canManage = Auth::hasRole(['admin', 'yonetici']) || ((int) $assignment['teacher_id'] === $userId);

        // Öğrenci rolü yalnızca aktif kayıtlı olduğu sınıfın ödevini görebilir (IDOR koruması)
        if (!$isTeacher && !$this->isStudentEnrolled($db, (int) $assignment['class_id'], $userId)) {
            $this->redirect('/panel/yetkisiz');
        }

        // Öğretmen kendi ödevi değilse yalnızca admin/yönetici görebilir
        if ($isTeacher && !$canManage) {
            $this->redirect('/panel/yetkisiz');
        }

        // Teslimler ve sınıftaki tüm aktif öğrenciler (öğretmen/yönetici/admin görür)
        $submissions    = [];
        $classes        = [];
        $coursesByClass = [];
        $canUpdate      = $canManage && Auth::can('assignments_update');
        $canDelete      = $canManage && Auth::can('assignments_delete');
        $teacherScoped  = TeacherScope::applies();
        if ($isTeacher) {
            // Sınıftaki tüm aktif öğrenciler + varsa teslimleri
            $enrolledStmt = $db->prepare("
                SELECT u.id AS student_id,
                       CONCAT(u.first_name,' ',u.last_name) AS student_name,
                       sp.student_number,
                       s.id AS submission_id,
                       COALESCE(s.status, 'not_submitted') AS status,
                       s.score,
                       s.feedback,
                       s.submitted_at,
                       s.content,
                       s.file_path
                FROM class_enrollments ce
                JOIN users u ON u.id = ce.student_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                LEFT JOIN assignment_submissions s
                       ON s.assignment_id = :aid AND s.student_id = u.id
                WHERE ce.class_id = :cid AND ce.left_at IS NULL
                ORDER BY u.first_name ASC, u.last_name ASC
            ");
            $enrolledRows = [];
            try {
                $enrolledStmt->execute([':aid' => $id, ':cid' => (int) $assignment['class_id']]);
                $enrolledRows = $enrolledStmt->fetchAll();
            } catch (\PDOException $e) {
                // Eğer content veya file_path sütunları farklı adla tanımlıysa s.* ile çek
                $fallbackStmt = $db->prepare("
                    SELECT s.*,
                           u.id AS student_id,
                           CONCAT(u.first_name,' ',u.last_name) AS student_name,
                           sp.student_number,
                           COALESCE(s.status, 'not_submitted') AS status
                    FROM class_enrollments ce
                    JOIN users u ON u.id = ce.student_id
                    LEFT JOIN student_profiles sp ON sp.user_id = u.id
                    LEFT JOIN assignment_submissions s
                           ON s.assignment_id = :aid AND s.student_id = u.id
                    WHERE ce.class_id = :cid AND ce.left_at IS NULL
                    ORDER BY u.first_name ASC, u.last_name ASC
                ");
                $fallbackStmt->execute([':aid' => $id, ':cid' => (int) $assignment['class_id']]);
                $enrolledRows = $fallbackStmt->fetchAll();
            }

            $byStudent = [];
            foreach ($enrolledRows as $row) {
                $sid = (int) $row['student_id'];
                $byStudent[$sid] = $this->enrichSubmissionRow($row);
            }

            // Sınıftan ayrılmış ancak daha önce teslim/not kaydı bulunan öğrenciler de kaybolmasın
            $extraStmt = $db->prepare("
                SELECT s.*,
                       CONCAT(u.first_name,' ',u.last_name) AS student_name,
                       sp.student_number
                FROM assignment_submissions s
                JOIN users u ON u.id = s.student_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE s.assignment_id = ?
                ORDER BY s.submitted_at DESC
            ");
            $extraStmt->execute([$id]);
            foreach ($extraStmt->fetchAll() as $row) {
                $sid = (int) $row['student_id'];
                if (!isset($byStudent[$sid])) {
                    $byStudent[$sid] = $this->enrichSubmissionRow($row);
                }
            }

            $submissions = array_values($byStudent);

            if ($canUpdate) {
                if ($teacherScoped) {
                    $classes = TeacherScope::classes($db, (int) $userId);
                } else {
                    [$cFrag, $cBinds] = TermIsolation::classScope(
                        $db, 'classes', 'c', TermController::activeTermId(), TermController::academicYear()
                    );
                    $cStmt = $db->prepare("SELECT c.id, c.name FROM classes c WHERE c.is_active = 1 {$cFrag} ORDER BY c.name");
                    $cStmt->execute($cBinds);
                    $classes = $cStmt->fetchAll();
                }

                // Mevcut ödevin şubesi sonradan pasife/başka döneme geçtiyse düzenlemede kaybolmasın
                $curCid = (int) $assignment['class_id'];
                $curCoid = (int) $assignment['course_id'];
                $hasCurClass = false;
                foreach ($classes as $cl) {
                    if ((int) $cl['id'] === $curCid) {
                        $hasCurClass = true;
                        break;
                    }
                }
                if (!$hasCurClass && $curCid > 0) {
                    array_unshift($classes, ['id' => $curCid, 'name' => (string) $assignment['class_name']]);
                }

                $classIds       = array_map(static fn(array $cl): int => (int) $cl['id'], $classes);
                $coursesByClass = TeacherScope::coursesByClass($db, $classIds, $teacherScoped ? (int) $userId : null);

                // Mevcut ödevin dersi o şubede sonradan pasif/program dışı kaldıysa yalnız kendi şubesinde korunsun
                $curList = $coursesByClass[$curCid] ?? [];
                $hasCurCourse = false;
                foreach ($curList as $co) {
                    if ((int) $co['id'] === $curCoid) {
                        $hasCurCourse = true;
                        break;
                    }
                }
                if (!$hasCurCourse && $curCid > 0 && $curCoid > 0) {
                    array_unshift($curList, ['id' => $curCoid, 'name' => (string) $assignment['course_name']]);
                    $coursesByClass[$curCid] = $curList;
                }
            }
        }

        // Kendi teslimim (öğrenci görür)
        $mySubmission = null;
        if (!$isTeacher) {
            $myStmt = $db->prepare("SELECT * FROM assignment_submissions WHERE assignment_id=? AND student_id=? LIMIT 1");
            $myStmt->execute([$id, $userId]);
            $row = $myStmt->fetch();
            $mySubmission = $row ? $this->enrichSubmissionRow($row) : null;
        }

        $this->view('assignments/show', [
            'page_title'     => $assignment['title'],
            'assignment'     => $assignment,
            'submissions'    => $submissions,
            'mySubmission'   => $mySubmission,
            'isTeacher'      => $isTeacher,
            'canManage'      => $canManage,
            'canUpdate'      => $canUpdate,
            'canDelete'      => $canDelete,
            'classes'        => $classes,
            'coursesByClass' => $coursesByClass,
            'teacherScoped'  => $teacherScoped,
        ]);
    }

    /**
     * POST /panel/odev/{id}/notla — Öğrenci teslimini notlandır / geri bildirim ekle
     */
    public function gradeSubmission(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('assignments_update');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM assignments WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            $this->flash('error', 'Ödev bulunamadı.');
            $this->redirect('/panel/odevler');
        }

        if (!Auth::hasRole(['admin', 'yonetici']) && (int) $assignment['teacher_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $studentId = (int) ($_POST['student_id'] ?? 0);
        $maxScore  = max(1, (int) ($assignment['max_score'] ?? 100));
        $scoreRaw  = trim((string) ($_POST['score'] ?? ''));
        $feedback  = trim((string) ($_POST['feedback'] ?? '')) ?: null;

        if ($studentId <= 0) {
            $this->flash('error', 'Geçersiz öğrenci seçimi.');
            $this->redirect('/panel/odev/' . $id);
        }

        // Öğrencinin bu sınıfa kayıtlı veya daha önce teslim kaydı olduğundan emin ol
        $hasExistingStmt = $db->prepare("SELECT id, status, score, feedback FROM assignment_submissions WHERE assignment_id = ? AND student_id = ? LIMIT 1");
        $hasExistingStmt->execute([$id, $studentId]);
        $existingSub = $hasExistingStmt->fetch() ?: null;

        if (!$existingSub && !$this->isStudentEnrolled($db, (int) $assignment['class_id'], $studentId)) {
            $this->flash('error', 'Öğrenci bu ödevin sınıfına kayıtlı değil.');
            $this->redirect('/panel/odev/' . $id);
        }

        if ($scoreRaw === '' || !is_numeric($scoreRaw)) {
            $this->flash('error', 'Lütfen geçerli bir puan girin.');
            $this->redirect('/panel/odev/' . $id);
        }

        $score = (int) round((float) $scoreRaw);
        if ($score < 0 || $score > $maxScore) {
            $this->flash('error', "Puan 0 ile {$maxScore} arasında olmalıdır.");
            $this->redirect('/panel/odev/' . $id);
        }

        // Mevcut tablo sütunlarını tespit et (feedback / graded_at / graded_by uyumluluğu)
        $colSet = [];
        try {
            $cols = $db->query("SHOW COLUMNS FROM assignment_submissions")->fetchAll(\PDO::FETCH_COLUMN);
            $colSet = is_array($cols) ? array_flip($cols) : [];
        } catch (\Throwable $e) {
            $colSet = [];
        }

        $insertCols = ['assignment_id', 'student_id', 'status', 'score'];
        $insertVals = [$id, $studentId, 'graded', $score];
        $updates    = ["status = 'graded'", 'score = VALUES(score)'];

        if (isset($colSet['feedback'])) {
            $insertCols[] = 'feedback';
            $insertVals[] = $feedback;
            $updates[]    = 'feedback = VALUES(feedback)';
        }
        if (isset($colSet['graded_by'])) {
            $insertCols[] = 'graded_by';
            $insertVals[] = Auth::id();
            $updates[]    = 'graded_by = VALUES(graded_by)';
        }

        $colSql = implode(', ', $insertCols);
        $phSql  = implode(', ', array_fill(0, count($insertVals), '?'));
        if (isset($colSet['graded_at'])) {
            $colSql   .= ', graded_at';
            $phSql    .= ', NOW()';
            $updates[] = 'graded_at = NOW()';
        }

        $updateSql = implode(', ', $updates);
        $db->prepare("
            INSERT INTO assignment_submissions ({$colSql})
            VALUES ({$phSql})
            ON DUPLICATE KEY UPDATE {$updateSql}
        ")->execute($insertVals);

        // Öğrenciye uygulama içi bildirim
        try {
            $notifTitle = 'Ödev Notlandırıldı: ' . $assignment['title'];
            $notifBody  = "Puanınız: {$score} / {$maxScore}" . ($feedback ? " — {$feedback}" : '');
            $db->prepare("
                INSERT INTO notifications (user_id, type, title, body, action_url)
                VALUES (?, 'assignment', ?, ?, ?)
            ")->execute([$studentId, $notifTitle, $notifBody, '/panel/odev/' . $id]);
            if (class_exists('WebPush')) WebPush::queue([(int) $studentId], $notifTitle, $notifBody, '/panel/odev/' . $id);
        } catch (\Throwable $e) {
            error_log('AssignmentController::gradeSubmission notification error: ' . $e->getMessage());
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'ASSIGNMENT_GRADE',
                'assignments',
                'assignment',
                $id,
                $existingSub ? [
                    'student_id' => $studentId,
                    'status'     => $existingSub['status'] ?? null,
                    'score'      => $existingSub['score'] ?? null,
                    'feedback'   => $existingSub['feedback'] ?? null,
                ] : null,
                [
                    'student_id' => $studentId,
                    'status'     => 'graded',
                    'score'      => $score,
                    'max_score'  => $maxScore,
                    'feedback'   => $feedback,
                ]
            );
        }

        $this->flash('success', "Ödev notu kaydedildi ({$score} / {$maxScore}).");
        $this->redirect('/panel/odev/' . $id);
    }

    /**
     * POST /panel/odev/{id}/guncelle — Ödev bilgilerini güncelle
     */
    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('assignments_update');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM assignments WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            $this->flash('error', 'Ödev bulunamadı.');
            $this->redirect('/panel/odevler');
        }

        if (!Auth::hasRole(['admin', 'yonetici']) && (int) $assignment['teacher_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        // Geçmiş son tarih yalnız değişmeden kalıyorsa kabul edilir; öğretmen şube/dersi kendi girdiği derslerin dışına taşıyamaz
        $chk = self::validateInput(
            $db, $_POST, (int) Auth::id(), TeacherScope::applies(), date('Y-m-d'),
            substr((string) $assignment['due_date'], 0, 10),
            (int) $assignment['class_id'],
            (int) $assignment['course_id']
        );
        if ($chk['error'] !== null) {
            $this->flash('error', $chk['error']);
            $this->redirect('/panel/odev/' . $id);
        }
        ['title' => $title, 'desc' => $desc, 'class_id' => $classId, 'course_id' => $courseId,
         'due_date' => $dueDate, 'max_score' => $maxScore] = $chk['data'];

        $db->prepare("
            UPDATE assignments
            SET class_id = ?, course_id = ?, title = ?, description = ?, due_date = ?, max_score = ?
            WHERE id = ?
        ")->execute([$classId, $courseId, $title, $desc, $dueDate, $maxScore, $id]);
        if ($dueDate !== substr((string) $assignment['due_date'], 0, 10)) {
            TermIsolation::stamp($db, 'assignments', $id, TermIsolation::termForDate($db, $dueDate));
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'ASSIGNMENT_UPDATE',
                'assignments',
                'assignment',
                $id,
                [
                    'class_id'    => (int) $assignment['class_id'],
                    'course_id'   => (int) $assignment['course_id'],
                    'title'       => $assignment['title'],
                    'description' => $assignment['description'],
                    'due_date'    => $assignment['due_date'],
                    'max_score'   => (int) $assignment['max_score'],
                ],
                [
                    'class_id'    => $classId,
                    'course_id'   => $courseId,
                    'title'       => $title,
                    'description' => $desc,
                    'due_date'    => $dueDate,
                    'max_score'   => $maxScore,
                ]
            );
        }

        $this->flash('success', 'Ödev güncellendi.');
        $this->redirect('/panel/odev/' . $id);
    }

    /**
     * POST /panel/odev/{id}/sil — Ödevi ve teslimlerini sil
     */
    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('assignments_delete');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM assignments WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            $this->flash('error', 'Ödev bulunamadı.');
            $this->redirect('/panel/odevler');
        }

        if (!Auth::hasRole(['admin', 'yonetici']) && (int) $assignment['teacher_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $db->beginTransaction();
        try {
            TrashBin::remove($db, 'odev', (string) ($assignment['title'] ?? 'Ödev'), [
                ['assignments', 'id = ?', [$id]],
                ['assignment_submissions', 'assignment_id = ?', [$id]],
            ], [], Auth::id());
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('AssignmentController::destroy error: ' . $e->getMessage());
            $this->flash('error', 'Ödev silinemedi.');
            $this->redirect('/panel/odev/' . $id);
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'ASSIGNMENT_DELETE',
                'assignments',
                'assignment',
                $id,
                [
                    'title'      => $assignment['title'],
                    'class_id'   => (int) $assignment['class_id'],
                    'course_id'  => (int) $assignment['course_id'],
                    'teacher_id' => (int) $assignment['teacher_id'],
                    'due_date'   => $assignment['due_date'],
                ],
                null
            );
        }

        $this->flash('success', 'Ödev silindi.');
        $this->redirect('/panel/odevler');
    }

    public function submit(array $params = []): void
    {
        Auth::requireRole(['ogrenci']);
        Auth::requirePermission('assignments_read');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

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

        // İsteğe bağlı dosya / fotoğraf yüklemesi
        $attachmentPath = null;
        $attachmentAbs  = null;
        $file           = $_FILES['attachment'] ?? null;

        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = $this->handleAttachmentUpload($file, $id, $userId);
            if (!empty($upload['error'])) {
                $this->flash('error', $upload['error']);
                $this->redirect('/panel/odev/' . $id);
            }
            $attachmentPath = $upload['path'];
            $attachmentAbs  = $upload['abs'];
        }

        try {
            $this->saveSubmission($db, $id, $userId, $status, $content, $attachmentPath);
        } catch (\Throwable $e) {
            if ($attachmentAbs && is_file($attachmentAbs)) {
                @unlink($attachmentAbs);
            }
            error_log('AssignmentController::submit error: ' . $e->getMessage());
            $this->flash('error', 'Ödev teslimi kaydedilemedi.');
            $this->redirect('/panel/odev/' . $id);
        }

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
     * İsteğe bağlı ödev ek dosyasını doğrular (uzantı + finfo MIME + boyut) ve uploads/assignments/ altına kaydeder.
     *
     * @return array{path?: string, abs?: string, error?: string}
     */
    private function handleAttachmentUpload(array $file, int $assignmentId, int $studentId): array
    {
        $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            if (in_array($errCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return ['error' => 'Ek dosya boyutu en fazla 5 MB olabilir.'];
            }
            return ['error' => 'Dosya yüklenirken bir hata oluştu.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['error' => 'Geçersiz dosya yükleme isteği.'];
        }

        $maxBytes = 5 * 1024 * 1024;
        $size     = (int) ($file['size'] ?? 0);
        $diskSize = @filesize($tmpPath);
        if ($size <= 0 || $size > $maxBytes || ($diskSize !== false && $diskSize > $maxBytes)) {
            return ['error' => 'Ek dosya boyutu 5 MB sınırını aşamaz.'];
        }

        $ext = strtolower((string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowedMimes = [
            'image/jpeg'      => ['jpg', 'jpeg'],
            'image/png'       => ['png'],
            'image/webp'      => ['webp'],
            'application/pdf' => ['pdf'],
        ];
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (!in_array($ext, $allowedExts, true)) {
            return ['error' => 'Sadece JPG, JPEG, PNG, WebP veya PDF dosyaları yüklenebilir.'];
        }

        $mime = '';
        if (class_exists('\finfo')) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($tmpPath);
        } elseif (function_exists('mime_content_type')) {
            $mime = (string) mime_content_type($tmpPath);
        }

        if ($mime !== '') {
            if (!isset($allowedMimes[$mime]) || !in_array($ext, $allowedMimes[$mime], true)) {
                return ['error' => 'Dosya içeriği izin verilen türle (JPG, PNG, WebP, PDF) uyuşmuyor.'];
            }
        }

        if ($ext === 'pdf') {
            $fh   = @fopen($tmpPath, 'rb');
            $head = $fh ? (string) @fread($fh, 5) : '';
            if ($fh) @fclose($fh);
            if (!str_starts_with($head, '%PDF-')) {
                return ['error' => 'Geçerli bir PDF dosyası yükleyiniz.'];
            }
        } else {
            $imgInfo = @getimagesize($tmpPath);
            if ($imgInfo === false) {
                return ['error' => 'Geçerli bir görsel dosyası (JPG, PNG, WebP) yükleyiniz.'];
            }
            $expectedType = match ($ext) {
                'jpg', 'jpeg' => IMAGETYPE_JPEG,
                'png'         => IMAGETYPE_PNG,
                'webp'        => defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : null,
                default       => null,
            };
            if ($expectedType !== null && (int) ($imgInfo[2] ?? 0) !== $expectedType) {
                return ['error' => 'Görsel formatı dosya uzantısı ile uyuşmuyor.'];
            }
        }

        $uploadDir = APP_ROOT . '/uploads/assignments';
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
            return ['error' => 'Yükleme dizini oluşturulamadı.'];
        }

        $fileName = 'asgn_' . $assignmentId . '_stu_' . $studentId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destAbs  = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file($tmpPath, $destAbs)) {
            return ['error' => 'Dosya sunucuya kaydedilemedi.'];
        }

        return [
            'path' => 'uploads/assignments/' . $fileName,
            'abs'  => $destAbs,
        ];
    }

    /**
     * Ödev teslimini mevcut tablo şemasına göre kaydeder (file_path/attachment_path ve content/submission_text uyumlu).
     */
    private function saveSubmission(
        \PDO    $db,
        int     $assignmentId,
        int     $studentId,
        string  $status,
        ?string $content,
        ?string $attachmentPath = null
    ): void {
        $textCol   = null;
        $fileCol   = null;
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
            foreach (['file_path', 'attachment_path'] as $candidate) {
                if (isset($colMap[$candidate])) {
                    $fileCol = $candidate;
                    break;
                }
            }
        } catch (\Throwable $e) {
            error_log('AssignmentController::saveSubmission column inspect error: ' . $e->getMessage());
        }

        // Eğer ayrı file_path / attachment_path sütunu yoksa yolu metin alanına ekle
        if ($attachmentPath !== null && $fileCol === null) {
            $marker  = '[Ek Dosya: ' . $attachmentPath . ']';
            $content = ($content !== null && $content !== '')
                ? ($content . "\n\n" . $marker)
                : $marker;
        }

        $colsToSave   = ['assignment_id', 'student_id'];
        $valuesToSave = [$assignmentId, $studentId];
        $updates      = ['status=VALUES(status)', 'submitted_at=NOW()'];

        if ($textCol !== null) {
            $colsToSave[]   = $textCol;
            $valuesToSave[] = ($content === null && !$allowNull) ? '' : $content;
            $updates[]      = "{$textCol}=VALUES({$textCol})";
        }

        if ($fileCol !== null && $attachmentPath !== null) {
            $colsToSave[]   = $fileCol;
            $valuesToSave[] = $attachmentPath;
            $updates[]      = "{$fileCol}=VALUES({$fileCol})";
        }

        $colsToSave[]   = 'status';
        $valuesToSave[] = $status;

        $colList      = implode(', ', $colsToSave) . ', submitted_at';
        $placeholders = implode(', ', array_fill(0, count($valuesToSave), '?')) . ', NOW()';
        $updateClause = implode(', ', $updates);

        try {
            $db->prepare("
                INSERT INTO assignment_submissions ({$colList})
                VALUES ({$placeholders})
                ON DUPLICATE KEY UPDATE {$updateClause}
            ")->execute($valuesToSave);
            return;
        } catch (\PDOException $e) {
            error_log('AssignmentController::saveSubmission insert fallback: ' . $e->getMessage());
        }

        $db->prepare("
            INSERT INTO assignment_submissions (assignment_id, student_id, status, submitted_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                status=VALUES(status), submitted_at=NOW()
        ")->execute([$assignmentId, $studentId, $status]);
    }

    /**
     * Teslim satırından güvenli ek dosya yolunu ve temizlenmiş teslim metnini ayırır.
     */
    private function enrichSubmissionRow(array $row): array
    {
        $rawText = $row['content'] ?? $row['submission_text'] ?? null;
        $rawFile = $row['file_path'] ?? $row['attachment_path'] ?? null;

        $attachmentPath = $this->sanitizeAttachmentPath($rawFile);
        $cleanText      = is_string($rawText) ? $rawText : null;

        if ($cleanText !== null && preg_match('/\[Ek Dosya:\s*([^\]]+)\]/i', $cleanText, $m)) {
            $extracted = $this->sanitizeAttachmentPath($m[1]);
            if ($extracted !== null) {
                if ($attachmentPath === null) {
                    $attachmentPath = $extracted;
                }
                $cleanText = trim((string) preg_replace('/\s*\[Ek Dosya:\s*[^\]]+\]\s*/i', "\n", $cleanText));
                if ($cleanText === '') {
                    $cleanText = null;
                }
            }
        }

        $row['attachment_path_clean'] = $attachmentPath;
        $row['clean_text']            = $cleanText;
        return $row;
    }

    private function sanitizeAttachmentPath(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $norm = str_replace('\\', '/', ltrim(trim($raw), '/'));
        if ($norm === '' || str_contains($norm, '..')) {
            return null;
        }
        if (!preg_match('#^uploads/assignments/[A-Za-z0-9_.\-]+\.(jpg|jpeg|png|webp|pdf)$#i', $norm)) {
            return null;
        }
        return $norm;
    }
}
