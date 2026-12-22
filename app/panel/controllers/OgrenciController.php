<?php
class OgrenciController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        if (!class_exists('ScheduleController', false)) {
            require_once __DIR__ . '/ScheduleController.php';
        }
        try {
            if (class_exists('DersProgramiYayin') && DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            error_log('[ogrenci_dp_activate] ' . $e->getMessage());
        }

        // Aktif şube bilgisi (birden çok dönemde aktif kayıt varsa önce aktif dönem)
        $prefTermId = TermController::realActiveTermId() ?? TermController::activeTermId();
        $enrInfo    = ScheduleController::resolveStudentClass($db, (int) $studentId, $prefTermId);
        $myClass    = $enrInfo ? [
            'id'            => $enrInfo['class_id'],
            'name'          => $enrInfo['class_name'],
            'academic_year' => $enrInfo['academic_year'],
        ] : null;

        // Bugünkü ders programı (aktif dönem ve şube ile uyumlu)
        $dayOfWeek   = (int) date('N');
        $schedTermId = $enrInfo ? ($enrInfo['term_id'] ?: $prefTermId) : $prefTermId;
        $schedYear   = ($schedTermId ? TermController::academicYear($schedTermId) : null)
            ?: ($enrInfo && $enrInfo['academic_year'] !== '' ? $enrInfo['academic_year'] : null);
        $todayRows   = $enrInfo
            ? ScheduleController::studentRows($db, (int) $enrInfo['class_id'], $schedTermId, $schedYear, $dayOfWeek)
            : [];

        // Bekleyen ödevler
        $pendingAssignments = $db->prepare("
            SELECT a.*, co.name AS course_name,
                   CONCAT(u.first_name,' ',u.last_name) AS teacher_name,
                   sub.status AS my_status
            FROM assignments a
            JOIN class_enrollments ce ON ce.class_id = a.class_id
            JOIN courses co ON co.id = a.course_id
            JOIN users u   ON u.id  = a.teacher_id
            LEFT JOIN assignment_submissions sub ON sub.assignment_id = a.id AND sub.student_id = ?
            WHERE ce.student_id = ?
              AND ce.left_at IS NULL
              AND a.due_date   >= CURDATE()
              AND (sub.status IS NULL OR sub.status NOT IN ('submitted','graded'))
            ORDER BY a.due_date ASC LIMIT 5
        ");
        $pendingAssignments->execute([$studentId, $studentId]);

        // Son sınav sonuçları (application_id NULL olanlar dahil)
        $recentResults = $db->prepare("
            SELECT er.*,
                   COALESCE(e.title, 'Sınav') AS exam_title,
                   COALESCE(e.exam_type, '') AS exam_type
            FROM exam_results er
            LEFT JOIN applications app ON app.id = er.application_id
            LEFT JOIN exams e ON e.id = COALESCE(NULLIF(er.exam_id, 0), app.exam_id)
            WHERE er.student_id = ?
            ORDER BY COALESCE(e.date_start, DATE(er.imported_at)) DESC, er.id DESC
            LIMIT 3
        ");
        $recentResults->execute([$studentId]);

        // Devamsızlık özeti (bu ay)
        $attStmt = $db->prepare("
            SELECT
                SUM(CASE WHEN ar.status='present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN ar.status='absent'  THEN 1 ELSE 0 END) AS absent_count,
                SUM(CASE WHEN ar.status='late'    THEN 1 ELSE 0 END) AS late_count,
                COUNT(ar.id) AS total_count
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id = ?
              AND MONTH(ast.session_date) = MONTH(CURDATE())
              AND YEAR(ast.session_date)  = YEAR(CURDATE())
        ");
        $attStmt->execute([$studentId]);
        $attendance = $attStmt->fetch();

        // Sınav başvuru durumu
        $applications = $db->prepare("
            SELECT app.*, e.title, e.date_start, e.exam_type
            FROM applications app
            JOIN exams e ON e.id = app.exam_id
            WHERE app.user_id = ?
            ORDER BY app.applied_at DESC LIMIT 3
        ");
        $applications->execute([$studentId]);

        // Profil fotoğrafı
        $photoStmt = $db->prepare("SELECT photo_path FROM student_profiles WHERE user_id = ? LIMIT 1");
        $photoStmt->execute([$studentId]);
        $photoRow  = $photoStmt->fetch();
        $photoPath = $photoRow['photo_path'] ?? null;

        $this->view('ogrenci/dashboard', [
            'page_title'         => 'Öğrenci Paneli',
            'myClass'            => $myClass,
            'todaySchedule'      => $todayRows,
            'pendingAssignments' => $pendingAssignments->fetchAll(),
            'recentResults'      => $recentResults->fetchAll(),
            'attendance'         => $attendance,
            'applications'       => $applications->fetchAll(),
            'dayName'            => ['','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar'][$dayOfWeek],
            'photoPath'          => $photoPath,
        ]);
    }

    /**
     * Öğrenci Devamsızlık Geçmişi (/panel/ogrenci-devamsizlik)
     */
    public function attendance(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('attendance_read');
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        $rawAy = is_string($this->query('ay')) ? trim($this->query('ay')) : date('Y-m');
        if ($rawAy === 'tumu') {
            $selectedMonth = 'tumu';
        } elseif (preg_match('/^(\d{4})-(\d{2})$/', $rawAy, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            $selectedMonth = $m[1] . '-' . $m[2];
        } else {
            $selectedMonth = date('Y-m');
        }

        // Öğrencinin yoklama kayıtlarının bulunduğu aylar (filtre seçenekleri)
        $monthsStmt = $db->prepare("
            SELECT DISTINCT DATE_FORMAT(ast.session_date, '%Y-%m') AS ym
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id = ?
            ORDER BY ym DESC
        ");
        $monthsStmt->execute([$studentId]);
        $monthOptions = $monthsStmt->fetchAll(\PDO::FETCH_COLUMN);

        $currentYm = date('Y-m');
        if (!in_array($currentYm, $monthOptions, true)) {
            $monthOptions[] = $currentYm;
        }
        if ($selectedMonth !== 'tumu' && !in_array($selectedMonth, $monthOptions, true)) {
            $monthOptions[] = $selectedMonth;
        }
        rsort($monthOptions);

        // Filtreli yoklama kayıtları
        $where = ['ar.student_id = :sid'];
        $binds = [':sid' => $studentId];

        if ($selectedMonth !== 'tumu') {
            $monthStart = $selectedMonth . '-01';
            $monthEnd   = date('Y-m-t', strtotime($monthStart));
            $where[] = 'ast.session_date BETWEEN :start AND :end';
            $binds[':start'] = $monthStart;
            $binds[':end']   = $monthEnd;
        }

        $whereSql = implode(' AND ', $where);
        $recStmt  = $db->prepare("
            SELECT ar.id, ar.status, ar.late_minutes, ar.note,
                   ast.session_date, ast.topic,
                   cs.time_start, cs.time_end,
                   co.name AS course_name, co.color_hex,
                   cl.name AS class_name,
                   TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS teacher_name
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            LEFT JOIN class_schedules cs ON cs.id = ast.schedule_id
            LEFT JOIN courses co         ON co.id = cs.course_id
            LEFT JOIN classes cl         ON cl.id = ast.class_id
            LEFT JOIN users u            ON u.id  = COALESCE(ast.teacher_id, cs.teacher_id)
            WHERE {$whereSql}
            ORDER BY ast.session_date DESC, COALESCE(cs.time_start, '00:00:00') DESC, ar.id DESC
        ");
        foreach ($binds as $k => $v) {
            $recStmt->bindValue($k, $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $recStmt->execute();
        $records = $recStmt->fetchAll();

        $summary = [
            'present' => 0,
            'absent'  => 0,
            'late'    => 0,
            'excused' => 0,
            'total'   => count($records),
        ];
        foreach ($records as $rec) {
            if (isset($summary[$rec['status']])) {
                $summary[$rec['status']]++;
            }
        }
        // En az bir dersten «gelmedi» yazıldığı farklı gün (v110)
        $summary['absent_days'] = count(array_unique(array_column(array_filter($records, static fn (array $r): bool => $r['status'] === 'absent'), 'session_date')));
        $rate           = attendance_rate($summary['present'], $summary['late'], $summary['total']);
        $attendanceRate = $rate === null ? '—' : '%' . $rate;

        $this->view('ogrenci/attendance', [
            'page_title'     => 'Devamsızlığım',
            'records'        => $records,
            'summary'        => $summary,
            'attendanceRate' => $attendanceRate,
            'selectedMonth'  => $selectedMonth,
            'monthOptions'   => $monthOptions,
        ]);
    }

    /**
     * Öğrencinin Aktif Şubesi ve Ders Öğretmenleri (/panel/sinifim)
     */
    public function myClass(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('classes_read');
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        if (!class_exists('ScheduleController', false)) {
            require_once __DIR__ . '/ScheduleController.php';
        }
        $prefTermId = TermController::realActiveTermId() ?? TermController::activeTermId();
        $enrInfo    = ScheduleController::resolveStudentClass($db, (int) $studentId, $prefTermId);
        $myClass    = null;
        if ($enrInfo) {
            $classStmt = $db->prepare("
                SELECT cl.id, cl.name, cl.academic_year, cl.capacity,
                       ce.enrolled_at,
                       (SELECT COUNT(*)
                        FROM class_enrollments ce2
                        WHERE ce2.class_id = cl.id AND ce2.left_at IS NULL) AS student_count
                FROM class_enrollments ce
                JOIN classes cl ON cl.id = ce.class_id
                WHERE ce.student_id = ? AND ce.class_id = ? AND ce.left_at IS NULL AND cl.is_active = 1
                ORDER BY ce.enrolled_at DESC, ce.id DESC
                LIMIT 1
            ");
            $classStmt->execute([$studentId, (int) $enrInfo['class_id']]);
            $myClass = $classStmt->fetch() ?: null;
        }

        $teachers           = [];
        $totalWeeklyLessons = 0;
        $totalWeeklyMinutes = 0;

        if ($myClass) {
            $schedTermId = ($enrInfo['term_id'] ?? null) ?: $prefTermId;
            $schedYear   = ($schedTermId ? TermController::academicYear($schedTermId) : null)
                ?: (trim((string) ($myClass['academic_year'] ?? '')) ?: null);
            [$frag, $binds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $schedTermId, $schedYear);
            $teacherStmt = $db->prepare("
                SELECT u.id AS teacher_id,
                       u.first_name,
                       u.last_name,
                       MAX(sp.photo_path) AS photo_path,
                       GROUP_CONCAT(DISTINCT co.name ORDER BY co.name SEPARATOR ', ') AS course_names,
                       COUNT(cs.id) AS weekly_lessons,
                       COALESCE(ROUND(SUM(TIME_TO_SEC(TIMEDIFF(cs.time_end, cs.time_start))) / 60), 0) AS weekly_minutes
                FROM class_schedules cs
                JOIN courses co ON co.id = cs.course_id
                JOIN users u    ON u.id  = cs.teacher_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE cs.class_id = :cid AND cs.is_active = 1{$frag}
                GROUP BY u.id, u.first_name, u.last_name
                ORDER BY u.first_name, u.last_name
            ");
            $teacherStmt->execute([':cid' => (int) $myClass['id']] + $binds);
            $teachers = $teacherStmt->fetchAll();

            foreach ($teachers as $t) {
                $totalWeeklyLessons += (int) ($t['weekly_lessons'] ?? 0);
                $totalWeeklyMinutes += (int) ($t['weekly_minutes'] ?? 0);
            }
        }

        $this->view('ogrenci/my_class', [
            'page_title'         => 'Sınıfım',
            'myClass'            => $myClass,
            'teachers'           => $teachers,
            'totalWeeklyLessons' => $totalWeeklyLessons,
            'totalWeeklyMinutes' => $totalWeeklyMinutes,
        ]);
    }

    /**
     * Öğrenci Rehberlik Köşesi — yalnızca gizli olmayan notlar (/panel/rehberlik-kosem)
     */
    public function guidance(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('guidance_read');
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        $softFilter = '';
        try {
            $colChk = $db->query("SHOW COLUMNS FROM guidance_notes LIKE 'deleted_at'");
            if ($colChk && $colChk->fetch()) {
                $softFilter = ' AND gn.deleted_at IS NULL';
            }
        } catch (\Throwable $e) {
            // Sütun yoksa devam et
        }

        $notesStmt = $db->prepare("
            SELECT gn.id, gn.session_date, gn.session_type, gn.category,
                   gn.note, gn.action_taken, gn.follow_up_date, gn.created_at,
                   TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS counselor_name
            FROM guidance_notes gn
            LEFT JOIN users c ON c.id = gn.counselor_id
            WHERE gn.student_id = ?
              AND (gn.is_confidential = 0 OR gn.is_confidential IS NULL){$softFilter}
            ORDER BY gn.session_date DESC, gn.created_at DESC, gn.id DESC
        ");
        $notesStmt->execute([$studentId]);
        $notes = $notesStmt->fetchAll();

        $this->view('ogrenci/guidance', [
            'page_title' => 'Rehberlik Köşem',
            'notes'      => $notes,
        ]);
    }
}
