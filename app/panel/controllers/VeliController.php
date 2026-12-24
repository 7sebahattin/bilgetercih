<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/FinanceHelper.php';

/**
 * VeliController — Veli Paneli
 *
 * Routes:
 *   GET /panel/veli                          → index()
 *   GET /panel/veli/ogrenci/{id}/program     → schedule()
 *   GET /panel/veli/ogrenci/{id}/devamsizlik → attendance()
 *   GET /panel/veli/ogrenci/{id}/sinavlar    → exams()
 *   GET /panel/veli/ogrenci/{id}/rehberlik   → guidance()
 *   GET /panel/veli/ogrenci/{id}             → student()
 *   GET /panel/veli/finans                   → finance()
 */
class VeliController extends PanelController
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
    // ORTAK GÜVENLİ YARDIMCI METODLAR
    // ────────────────────────────────────────────────────────────────

    /**
     * Veliye bağlı tüm çocukları aktif şube ve aciliyet sayaçlarıyla getirir.
     */
    protected function getLinkedChildren(\PDO $db, int $guardianId): array
    {
        FinanceHelper::syncOverdueInstallments($db);

        $stStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone,
                   CONCAT(u.first_name, ' ', u.last_name) AS name,
                   sp.student_number, sp.school_name, sp.school_grade, sp.photo_path,
                   cl.id AS class_id, cl.name AS class_name,
                   sgl.relationship, sgl.is_primary
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce
                   ON ce.id = (
                       SELECT ce2.id
                       FROM class_enrollments ce2
                       WHERE ce2.student_id = u.id AND ce2.left_at IS NULL
                       ORDER BY ce2.enrolled_at DESC, ce2.id DESC
                       LIMIT 1
                   )
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE sgl.guardian_id = ?
            ORDER BY sgl.is_primary DESC, u.first_name ASC, u.last_name ASC
        ");
        $stStmt->execute([$guardianId]);
        $children = $stStmt->fetchAll();

        if (empty($children)) {
            return [];
        }

        $studentIds = array_values(array_unique(array_map(
            static fn(array $c): int => (int) $c['id'],
            $children
        )));
        $urgencyMap = $this->fetchChildUrgencyCounts($db, $studentIds);

        foreach ($children as &$child) {
            $cid = (int) $child['id'];
            $counts = $urgencyMap[$cid] ?? [
                'recent_absence_count'      => 0,
                'recent_absent_count'       => 0,
                'recent_late_count'         => 0,
                'overdue_installment_count' => 0,
                'pending_assignment_count'  => 0,
            ];
            $child = array_merge($child, $counts);
        }
        unset($child);

        return $children;
    }

    /**
     * Verilen öğrenci ID'leri için son 7 gün devamsızlık/geç, geciken taksit ve bekleyen ödev sayılarını döndürür.
     */
    private function fetchChildUrgencyCounts(\PDO $db, array $studentIds): array
    {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn(int $id) => $id > 0)));
        if (empty($studentIds)) {
            return [];
        }

        $map = [];
        foreach ($studentIds as $sid) {
            $map[$sid] = [
                'recent_absence_count'      => 0,
                'recent_absent_count'       => 0,
                'recent_late_count'         => 0,
                'overdue_installment_count' => 0,
                'pending_assignment_count'  => 0,
            ];
        }

        $ph = implode(',', array_fill(0, count($studentIds), '?'));

        // 1. Son 7 günde devamsızlık / geç kalma sayısı
        $attStmt = $db->prepare("
            SELECT ar.student_id,
                   SUM(ar.status = 'absent') AS absent_cnt,
                   SUM(ar.status = 'late')   AS late_cnt,
                   COUNT(ar.id)              AS total_alert_cnt
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id IN ($ph)
              AND ar.status IN ('absent', 'late')
              AND ast.session_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
              AND ast.session_date <= CURDATE()
            GROUP BY ar.student_id
        ");
        $attStmt->execute($studentIds);
        foreach ($attStmt->fetchAll() as $row) {
            $sid = (int) $row['student_id'];
            if (isset($map[$sid])) {
                $map[$sid]['recent_absent_count']  = (int) ($row['absent_cnt'] ?? 0);
                $map[$sid]['recent_late_count']    = (int) ($row['late_cnt'] ?? 0);
                $map[$sid]['recent_absence_count'] = (int) ($row['total_alert_cnt'] ?? 0);
            }
        }

        // 2. Geciken taksit sayısı
        $instStmt = $db->prepare("
            SELECT i.student_id, COUNT(i.id) AS overdue_cnt
            FROM installments i
            WHERE i.student_id IN ($ph)
              AND (i.status = 'overdue' OR (i.status IN ('pending', 'partial') AND i.due_date < CURDATE()))
            GROUP BY i.student_id
        ");
        $instStmt->execute($studentIds);
        foreach ($instStmt->fetchAll() as $row) {
            $sid = (int) $row['student_id'];
            if (isset($map[$sid])) {
                $map[$sid]['overdue_installment_count'] = (int) ($row['overdue_cnt'] ?? 0);
            }
        }

        // Telefonda kapatılan bölümün sayıları da görünmez (v118)
        foreach (['yoklama' => ['recent_absence_count', 'recent_absent_count', 'recent_late_count'], 'finans' => ['overdue_installment_count']] as $section => $keys) {
            if (MobileAccess::closesSection($section)) {
                foreach ($studentIds as $sid) {
                    $map[$sid] = array_merge($map[$sid], array_fill_keys($keys, 0));
                }
            }
        }

        // 3. Bekleyen ödev sayısı
        $asgStmt = $db->prepare("
            SELECT ce.student_id, COUNT(DISTINCT a.id) AS pending_cnt
            FROM assignments a
            JOIN class_enrollments ce ON ce.class_id = a.class_id AND ce.left_at IS NULL
            LEFT JOIN assignment_submissions sub
                   ON sub.assignment_id = a.id AND sub.student_id = ce.student_id
            WHERE ce.student_id IN ($ph)
              AND a.due_date >= CURDATE()
              AND (sub.status IS NULL OR sub.status NOT IN ('submitted', 'graded'))
            GROUP BY ce.student_id
        ");
        $asgStmt->execute($studentIds);
        foreach ($asgStmt->fetchAll() as $row) {
            $sid = (int) $row['student_id'];
            if (isset($map[$sid])) {
                $map[$sid]['pending_assignment_count'] = (int) ($row['pending_cnt'] ?? 0);
            }
        }

        return $map;
    }

    /**
     * İstenen öğrenci ID'sinin mevcut veli tarafından görüntülenmeye yetkili olduğunu doğrular (IDOR koruması).
     * $requestedId === 0 ise ilk bağlı çocuğa yönlendirir.
     */
    protected function resolveAuthorizedChild(\PDO $db, int $requestedId, string $subPath = ''): array
    {
        $guardianId     = (int) Auth::id();
        $isAdmin        = Auth::hasRole(['admin']);
        $linkedChildren = $this->getLinkedChildren($db, $guardianId);

        if ($requestedId === 0) {
            $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
            if (!empty($linkedChildren)) {
                $firstId = (int) $linkedChildren[0]['id'];
                $this->redirect('/panel/veli/ogrenci/' . $firstId . $subPath . $qs);
            }
            if ($isAdmin) {
                $anyStudentId = (int) $db->query("
                    SELECT u.id
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE r.name = 'ogrenci' AND u.status = 'active'
                    ORDER BY u.id ASC
                    LIMIT 1
                ")->fetchColumn();
                if ($anyStudentId > 0) {
                    $this->redirect('/panel/veli/ogrenci/' . $anyStudentId . $subPath . $qs);
                }
                $this->redirect('/panel/veli');
            }
            $this->redirect('/panel/yetkisiz');
        }

        if ($requestedId < 0) {
            $this->redirect('/panel/yetkisiz');
        }

        $matchedLink = null;
        foreach ($linkedChildren as $child) {
            if ((int) $child['id'] === $requestedId) {
                $matchedLink = $child;
                break;
            }
        }

        if (!$matchedLink && !$isAdmin) {
            $this->redirect('/panel/yetkisiz');
        }

        $stStmt = $db->prepare("
            SELECT u.*, sp.student_number, sp.school_name, sp.school_grade,
                   sp.birth_date, sp.photo_path, sp.health_notes,
                   cl.name AS class_name, cl.id AS class_id
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce
                   ON ce.id = (
                       SELECT ce2.id
                       FROM class_enrollments ce2
                       WHERE ce2.student_id = u.id AND ce2.left_at IS NULL
                       ORDER BY ce2.enrolled_at DESC, ce2.id DESC
                       LIMIT 1
                   )
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE u.id = ?
            LIMIT 1
        ");
        $stStmt->execute([$requestedId]);
        $student = $stStmt->fetch();

        if (!$student) {
            if (!$isAdmin) {
                $this->redirect('/panel/yetkisiz');
            }
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/veli');
        }

        if ($isAdmin && !$matchedLink) {
            $urgency = $this->fetchChildUrgencyCounts($db, [(int) $student['id']]);
            $counts  = $urgency[(int) $student['id']] ?? [
                'recent_absence_count'      => 0,
                'recent_absent_count'       => 0,
                'recent_late_count'         => 0,
                'overdue_installment_count' => 0,
                'pending_assignment_count'  => 0,
            ];
            array_unshift($linkedChildren, array_merge([
                'id'             => (int) $student['id'],
                'first_name'     => $student['first_name'] ?? '',
                'last_name'      => $student['last_name'] ?? '',
                'name'           => trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? '')),
                'phone'          => $student['phone'] ?? '',
                'student_number' => $student['student_number'] ?? null,
                'school_name'    => $student['school_name'] ?? null,
                'school_grade'   => $student['school_grade'] ?? null,
                'photo_path'     => $student['photo_path'] ?? null,
                'class_id'       => $student['class_id'] ?? null,
                'class_name'     => $student['class_name'] ?? null,
                'relationship'   => '',
            ], $counts));
        }

        return [
            'student'        => $student,
            'relationship'   => $matchedLink['relationship'] ?? '',
            'linkedChildren' => $linkedChildren,
            'activeChildId'  => (int) $student['id'],
        ];
    }

    // ────────────────────────────────────────────────────────────────
    // VELİ DASHBOARD
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        $db             = Database::getInstance()->getConnection();
        $guardianId     = (int) Auth::id();
        $linkedChildren = $this->getLinkedChildren($db, $guardianId);

        $requestedChildId = (int) $this->query('cocuk', 0);
        $activeChildId    = 0;
        if ($requestedChildId > 0) {
            foreach ($linkedChildren as $lc) {
                if ((int) $lc['id'] === $requestedChildId) {
                    $activeChildId = $requestedChildId;
                    break;
                }
            }
            if ($activeChildId === 0 && !Auth::hasRole(['admin'])) {
                $this->redirect('/panel/yetkisiz');
            }
        }
        if ($activeChildId === 0 && !empty($linkedChildren)) {
            $activeChildId = (int) $linkedChildren[0]['id'];
        }

        // Bağlı tüm çocukların yaklaşan / geciken ödemeleri
        $upcomingPayments = [];
        if (!empty($linkedChildren)) {
            $studentIds   = array_values(array_unique(array_map(fn($s) => (int) $s['id'], $linkedChildren)));
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $pStmt = $db->prepare("
                SELECT i.id, i.student_id, i.amount, i.paid_amount, i.remaining_amount,
                       GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) AS remaining_due,
                       i.due_date, i.status,
                       c.notes AS service_description,
                       CONCAT(u.first_name, ' ', u.last_name) AS student_name
                FROM installments i
                JOIN contracts c ON c.id = i.contract_id
                JOIN users u ON u.id = i.student_id
                WHERE i.student_id IN ($placeholders)
                  AND i.status IN ('pending', 'partial', 'overdue')
                ORDER BY i.due_date ASC
                LIMIT 10
            ");
            $pStmt->execute($studentIds);
            $upcomingPayments = $pStmt->fetchAll();
        }

        // Okunmamış bildirimler
        $notifStmt = $db->prepare("
            SELECT * FROM notifications
            WHERE user_id = ? AND is_read = 0 AND COALESCE(type, '') <> 'message'
            ORDER BY created_at DESC LIMIT 5
        ");
        $notifStmt->execute([$guardianId]);
        $notifications = $notifStmt->fetchAll();
        $unreadStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND COALESCE(type, '') <> 'message'");
        $unreadStmt->execute([$guardianId]);
        $unreadTotal = (int) $unreadStmt->fetchColumn();

        // Son duyurular (veli hedefli veya herkese)
        // v64: duyuru detayıyla aynı görünürlük kuralı (hedef sınıf dahil)
        require_once APP_ROOT . '/app/panel/controllers/AnnouncementController.php';
        $roleStmt = $db->prepare("SELECT role_id FROM users WHERE id = ?");
        $roleStmt->execute([$guardianId]);
        [$visSql, $visBinds] = AnnouncementController::visibilityCondition((int) $guardianId, (int) $roleStmt->fetchColumn());
        $annStmt = $db->prepare("
            SELECT a.id, a.title, a.published_at
            FROM announcements a
            WHERE a.published_at IS NOT NULL AND {$visSql}
            ORDER BY a.published_at DESC LIMIT 3
        ");
        $annStmt->execute($visBinds);
        $announcements = $annStmt->fetchAll();

        $this->view('veli/dashboard', [
            'page_title'       => 'Veli Paneli',
            'students'         => $linkedChildren,
            'linkedChildren'   => $linkedChildren,
            'activeChildId'    => $activeChildId,
            'upcomingPayments' => $upcomingPayments,
            'notifications'    => $notifications,
            'unreadTotal'      => $unreadTotal,
            'announcements'    => $announcements,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // ÇOCUĞUMUN BİLGİLERİ (ÖZET)
    // ────────────────────────────────────────────────────────────────

    public function student(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        Auth::requirePermission('students_read');
        $db  = Database::getInstance()->getConnection();
        $ctx = $this->resolveAuthorizedChild($db, (int) ($params['id'] ?? 0), '');

        $student   = $ctx['student'];
        $studentId = (int) $student['id'];

        // Devamsızlık özeti (son 30 gün)
        $absStmt = $db->prepare("
            SELECT
                SUM(ar.status = 'present') AS present,
                SUM(ar.status = 'absent')  AS absent,
                SUM(ar.status = 'late')    AS late,
                SUM(ar.status = 'excused') AS excused,
                COUNT(ar.id)               AS total
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id = ?
              AND ast.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        $absStmt->execute([$studentId]);
        $attendance = $absStmt->fetch();

        // Bugünkü ders programı (aktif dönem ve şube ile uyumlu)
        if (!class_exists('ScheduleController', false)) {
            require_once __DIR__ . '/ScheduleController.php';
        }
        try {
            if (class_exists('DersProgramiYayin') && DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            error_log('[veli_dp_activate] ' . $e->getMessage());
        }
        $prefTermId  = TermController::realActiveTermId() ?? TermController::activeTermId();
        $enrInfo     = ScheduleController::resolveStudentClass($db, $studentId, $prefTermId);
        $schedClass  = $enrInfo ? (int) $enrInfo['class_id'] : (int) ($student['class_id'] ?? 0);
        $schedTerm   = $enrInfo ? ($enrInfo['term_id'] ?: $prefTermId) : $prefTermId;
        $schedYear   = ($schedTerm ? TermController::academicYear($schedTerm) : null)
            ?: ($enrInfo && $enrInfo['academic_year'] !== '' ? $enrInfo['academic_year'] : null);
        if ($enrInfo) {
            $student['class_id']   = $enrInfo['class_id'];
            $student['class_name'] = $enrInfo['class_name'];
        }
        $todaySchedule = $schedClass > 0
            ? ScheduleController::studentRows($db, $schedClass, $schedTerm, $schedYear, (int) date('N'))
            : [];

        // Son sınav sonuçları (3 adet — LEFT JOIN ile manuel sonuçlar dahil)
        $resStmt = $db->prepare("
            SELECT er.net_score, er.overall_rank, e.title AS exam_title, e.date_start
            FROM exam_results er
            LEFT JOIN applications app ON app.id = er.application_id
            JOIN exams e ON e.id = COALESCE(NULLIF(er.exam_id, 0), app.exam_id)
            WHERE er.student_id = ?
            ORDER BY e.date_start DESC, er.id DESC
            LIMIT 3
        ");
        $resStmt->execute([$studentId]);
        $recentResults = $resStmt->fetchAll();

        // Bekleyen ödevler
        $asgStmt = $db->prepare("
            SELECT a.title, a.due_date, co.name AS course_name, sub.status AS my_status
            FROM assignments a
            JOIN courses co ON co.id = a.course_id
            JOIN class_enrollments ce ON ce.class_id = a.class_id
            LEFT JOIN assignment_submissions sub ON sub.assignment_id = a.id AND sub.student_id = ?
            WHERE ce.student_id = ? AND ce.left_at IS NULL AND a.due_date >= CURDATE()
            ORDER BY a.due_date ASC
            LIMIT 5
        ");
        $asgStmt->execute([$studentId, $studentId]);
        $pendingAssignments = $asgStmt->fetchAll();

        $this->view('veli/student', [
            'page_title'         => $student['first_name'] . ' ' . $student['last_name'],
            'student'            => $student,
            'attendance'         => $attendance,
            'todaySchedule'      => $todaySchedule,
            'recentResults'      => $recentResults,
            'pendingAssignments' => $pendingAssignments,
            'linkedChildren'     => $ctx['linkedChildren'],
            'activeChildId'      => $ctx['activeChildId'],
            'siblings'           => $ctx['linkedChildren'],
            'relationship'       => $ctx['relationship'],
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // HAFTALIK DERS PROGRAMI
    // ────────────────────────────────────────────────────────────────

    public function schedule(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        Auth::requirePermission('schedule_read');
        $db  = Database::getInstance()->getConnection();
        $ctx = $this->resolveAuthorizedChild($db, (int) ($params['id'] ?? 0), '/program');

        if (!class_exists('ScheduleController', false)) {
            require_once __DIR__ . '/ScheduleController.php';
        }
        try {
            if (class_exists('DersProgramiYayin') && DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            error_log('[veli_dp_activate] ' . $e->getMessage());
        }

        $student    = $ctx['student'];
        $prefTermId = TermController::realActiveTermId() ?? TermController::activeTermId();
        $enrInfo    = ScheduleController::resolveStudentClass($db, (int) $student['id'], $prefTermId);
        if ($enrInfo) {
            $student['class_id']   = $enrInfo['class_id'];
            $student['class_name'] = $enrInfo['class_name'];
            $classId               = (int) $enrInfo['class_id'];
            $termId                = $enrInfo['term_id'] ?: $prefTermId;
            $academicYear          = ($termId ? TermController::academicYear($termId) : null)
                ?: ($enrInfo['academic_year'] !== '' ? $enrInfo['academic_year'] : null);
        } else {
            $classId      = 0;
            $termId       = $prefTermId;
            $academicYear = $termId ? TermController::academicYear($termId) : null;
        }
        $pendingVersion = class_exists('DersProgramiYayin')
            ? DersProgramiYayin::pendingForTerm($db, $termId)
            : null;

        $schedule     = [];
        $totalLessons = 0;

        if ($classId > 0) {
            $rows = ScheduleController::studentRows($db, $classId, $termId, $academicYear);
            $totalLessons = count($rows);

            foreach ($rows as $row) {
                $day = (int) $row['day_of_week'];
                if ($day >= 1 && $day <= 7) {
                    $schedule[$day][] = $row;
                }
            }
        }

        $this->view('veli/schedule', [
            'page_title'     => $student['first_name'] . ' ' . $student['last_name'] . ' — Ders Programı',
            'student'        => $student,
            'relationship'   => $ctx['relationship'],
            'linkedChildren' => $ctx['linkedChildren'],
            'activeChildId'  => $ctx['activeChildId'],
            'schedule'       => $schedule,
            'dayNames'       => $this->dayNames,
            'totalLessons'   => $totalLessons,
            'academicYear'   => $academicYear ?? '',
            'pendingVersion' => $pendingVersion,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // DEVAMSIZLIK DETAYI
    // ────────────────────────────────────────────────────────────────

    public function attendance(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        Auth::requirePermission('attendance_read');
        $db  = Database::getInstance()->getConnection();
        $ctx = $this->resolveAuthorizedChild($db, (int) ($params['id'] ?? 0), '/devamsizlik');

        $student   = $ctx['student'];
        $studentId = (int) $student['id'];

        $month = is_string($this->query('ay')) ? trim($this->query('ay')) : date('Y-m');
        if ($month !== 'tumu' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = date('Y-m');
        }

        // Filtre seçenekleri için kayıtlı aylar
        $mStmt = $db->prepare("
            SELECT DISTINCT DATE_FORMAT(ast.session_date, '%Y-%m') AS ym
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id = ?
            ORDER BY ym DESC
        ");
        $mStmt->execute([$studentId]);
        $availableMonths = array_values(array_filter(array_map('strval', $mStmt->fetchAll(\PDO::FETCH_COLUMN))));

        $currentYm = date('Y-m');
        if (!in_array($currentYm, $availableMonths, true)) {
            array_unshift($availableMonths, $currentYm);
        }
        if ($month !== 'tumu' && !in_array($month, $availableMonths, true)) {
            $availableMonths[] = $month;
        }
        rsort($availableMonths);

        $where = ['ar.student_id = :sid'];
        $binds = [':sid' => $studentId];

        if ($month !== 'tumu') {
            $monthStart = $month . '-01';
            $monthEnd   = date('Y-m-t', strtotime($monthStart));
            $where[]    = 'ast.session_date BETWEEN :start AND :end';
            $binds[':start'] = $monthStart;
            $binds[':end']   = $monthEnd;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);
        $recStmt = $db->prepare("
            SELECT ar.id, ar.status, ar.late_minutes, ar.note,
                   ast.session_date, ast.topic,
                   cs.time_start, cs.time_end,
                   co.name AS course_name, co.color_hex,
                   cl.name AS class_name,
                   TRIM(CONCAT(COALESCE(t.first_name, ''), ' ', COALESCE(t.last_name, ''))) AS teacher_name
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            LEFT JOIN class_schedules cs ON cs.id = ast.schedule_id
            LEFT JOIN courses co ON co.id = cs.course_id
            LEFT JOIN classes cl ON cl.id = ast.class_id
            LEFT JOIN users t ON t.id = COALESCE(ast.teacher_id, cs.teacher_id)
            $whereStr
            ORDER BY ast.session_date DESC, cs.time_start DESC, ar.id DESC
        ");
        $recStmt->execute($binds);
        $records = $recStmt->fetchAll();

        $summary = [
            'present' => 0,
            'absent'  => 0,
            'late'    => 0,
            'excused' => 0,
            'total'   => count($records),
            'rate'    => 100,
        ];
        foreach ($records as $r) {
            $st = $r['status'] ?? '';
            if (isset($summary[$st])) {
                $summary[$st]++;
            }
        }
        // En az bir dersten «gelmedi» yazıldığı farklı gün (v110)
        $summary['absent_days'] = count(array_unique(array_column(array_filter($records, static fn (array $r): bool => $r['status'] === 'absent'), 'session_date')));
        if ($summary['total'] > 0) {
            $summary['rate'] = attendance_rate($summary['present'], $summary['late'], $summary['total']);
        }

        $this->view('veli/attendance', [
            'page_title'      => $student['first_name'] . ' ' . $student['last_name'] . ' — Devamsızlık',
            'student'         => $student,
            'relationship'    => $ctx['relationship'],
            'linkedChildren'  => $ctx['linkedChildren'],
            'activeChildId'   => $ctx['activeChildId'],
            'records'         => $records,
            'summary'         => $summary,
            'selectedMonth'   => $month,
            'availableMonths' => $availableMonths,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // REHBERLİK GÖRÜŞME ÖZETLERİ (YALNIZCA GİZLİ OLMAYANLAR)
    // ────────────────────────────────────────────────────────────────

    public function guidance(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        Auth::requirePermission('guidance_read');
        $db  = Database::getInstance()->getConnection();
        $ctx = $this->resolveAuthorizedChild($db, (int) ($params['id'] ?? 0), '/rehberlik');

        $student   = $ctx['student'];
        $studentId = (int) $student['id'];

        // Güvenlik: gizli rehberlik notları (is_confidential = 1) veli ekranında ASLA gösterilmez
        $stmt = $db->prepare("
            SELECT gn.id, gn.session_date, gn.session_type, gn.category,
                   gn.note, gn.action_taken, gn.follow_up_date, gn.created_at,
                   TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS counselor_name
            FROM guidance_notes gn
            LEFT JOIN users c ON c.id = gn.counselor_id
            WHERE gn.student_id = ?
              AND (gn.is_confidential = 0 OR gn.is_confidential IS NULL)
            ORDER BY gn.session_date DESC, gn.created_at DESC, gn.id DESC
        ");
        $stmt->execute([$studentId]);
        $notes = $stmt->fetchAll();

        $today             = date('Y-m-d');
        $upcomingFollowups = [];
        foreach ($notes as $n) {
            if (!empty($n['follow_up_date']) && $n['follow_up_date'] >= $today) {
                $upcomingFollowups[] = $n;
            }
        }
        usort($upcomingFollowups, static fn(array $a, array $b): int => strcmp((string) $a['follow_up_date'], (string) $b['follow_up_date']));

        $this->view('veli/guidance', [
            'page_title'        => $student['first_name'] . ' ' . $student['last_name'] . ' — Rehberlik',
            'student'           => $student,
            'relationship'      => $ctx['relationship'],
            'linkedChildren'    => $ctx['linkedChildren'],
            'activeChildId'     => $ctx['activeChildId'],
            'notes'             => $notes,
            'upcomingFollowups' => $upcomingFollowups,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // ÖDEME BİLGİLERİ
    // ────────────────────────────────────────────────────────────────

    public function finance(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        Auth::requirePermission('finance_read');
        $db             = Database::getInstance()->getConnection();
        $guardianId     = (int) Auth::id();
        $isAdmin        = Auth::hasRole(['admin']);
        $linkedChildren = $this->getLinkedChildren($db, $guardianId);

        $requestedChildId = (int) $this->query('cocuk', 0);
        $activeChildId    = 0;

        if ($requestedChildId > 0) {
            foreach ($linkedChildren as $lc) {
                if ((int) $lc['id'] === $requestedChildId) {
                    $activeChildId = $requestedChildId;
                    break;
                }
            }
            if ($activeChildId === 0) {
                if (!$isAdmin) {
                    $this->redirect('/panel/yetkisiz');
                }
                // Admin belirli bir öğrenciyi önizliyorsa o öğrenciyi listeye ekle
                $ctx            = $this->resolveAuthorizedChild($db, $requestedChildId, '');
                $linkedChildren = $ctx['linkedChildren'];
                $activeChildId  = $ctx['activeChildId'];
            }
        }

        if ($activeChildId === 0 && !empty($linkedChildren)) {
            $activeChildId = (int) $linkedChildren[0]['id'];
        }

        // Seçili çocuk varsa kartını en üste taşı
        $students = $linkedChildren;
        if ($activeChildId > 0 && count($students) > 1) {
            usort($students, static function (array $a, array $b) use ($activeChildId): int {
                $aMatch = ((int) $a['id'] === $activeChildId) ? 0 : 1;
                $bMatch = ((int) $b['id'] === $activeChildId) ? 0 : 1;
                return $aMatch <=> $bMatch;
            });
        }

        // Her öğrencinin taksit durumu (GROUP BY installment_id ile satır çoğalması engellenir)
        $installmentsByStudent = [];
        if (!empty($students)) {
            $studentIds   = array_values(array_unique(array_map(fn($s) => (int) $s['id'], $students)));
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $iStmt = $db->prepare("
                SELECT i.id, i.student_id, i.amount, i.paid_amount, i.remaining_amount,
                       i.due_date, i.status,
                       c.notes AS service_description, c.net_amount,
                       COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0) AS total_paid_via_payments,
                       COALESCE(p_agg.total_paid_via_payments,
                                CASE WHEN i.status = 'paid' THEN COALESCE(NULLIF(i.paid_amount, 0), i.amount) ELSE COALESCE(i.paid_amount, 0) END) AS amount_paid,
                       GREATEST(0, i.amount - COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0)) AS remaining_due,
                       p_agg.last_payment_date AS payment_date,
                       p.payment_method AS payment_method
                FROM installments i
                JOIN contracts c ON c.id = i.contract_id
                LEFT JOIN (
                    SELECT installment_id,
                           SUM(amount_paid) AS total_paid_via_payments,
                           MAX(id) AS last_payment_id,
                           MAX(payment_date) AS last_payment_date
                    FROM payments
                    GROUP BY installment_id
                ) p_agg ON p_agg.installment_id = i.id
                LEFT JOIN payments p ON p.id = p_agg.last_payment_id
                WHERE i.student_id IN ($placeholders)
                ORDER BY i.due_date ASC
            ");
            $iStmt->execute($studentIds);
            foreach ($iStmt->fetchAll() as $row) {
                $installmentsByStudent[$row['student_id']][] = $row;
            }
        }

        $this->view('veli/finance', [
            'page_title'            => 'Ödeme Bilgileri',
            'students'              => $students,
            'linkedChildren'        => $linkedChildren,
            'activeChildId'         => $activeChildId,
            'installmentsByStudent' => $installmentsByStudent,
        ]);
    }
}
