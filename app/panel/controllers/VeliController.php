<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/FinanceHelper.php';

/**
 * VeliController — Veli Paneli
 *
 * Routes:
 *   GET /panel/veli              → index()
 *   GET /panel/veli/ogrenci/{id} → student()
 *   GET /panel/veli/finans       → finance()
 */
class VeliController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // VELİ DASHBOARD
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        $db         = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);
        $guardianId = Auth::id();

        // Veliye bağlı öğrenciler
        $stStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone,
                   sp.student_number, sp.school_name, sp.school_grade, sp.photo_path,
                   cl.name AS class_name, sgl.relationship
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE sgl.guardian_id = ?
        ");
        $stStmt->execute([$guardianId]);
        $students = $stStmt->fetchAll();

        // Bağlı tüm çocukların yaklaşan / geciken ödemeleri
        $upcomingPayments = [];
        if (!empty($students)) {
            $studentIds   = array_values(array_unique(array_map(fn($s) => (int) $s['id'], $students)));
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
            WHERE user_id=? AND is_read=0
            ORDER BY created_at DESC LIMIT 5
        ");
        $notifStmt->execute([$guardianId]);
        $notifications = $notifStmt->fetchAll();

        // Son duyurular (veli hedeflı veya herkese)
        $annStmt = $db->prepare("
            SELECT a.id, a.title, a.published_at
            FROM announcements a
            WHERE a.published_at IS NOT NULL AND a.published_at <= NOW()
              AND (a.expires_at IS NULL OR a.expires_at > NOW())
              AND (a.target_role_id IS NULL OR a.target_role_id = (SELECT role_id FROM users WHERE id=?))
            ORDER BY a.published_at DESC LIMIT 3
        ");
        $annStmt->execute([$guardianId]);
        $announcements = $annStmt->fetchAll();

        $this->view('veli/dashboard', [
            'page_title'       => 'Veli Paneli',
            'students'         => $students,
            'upcomingPayments' => $upcomingPayments,
            'notifications'    => $notifications,
            'announcements'    => $announcements,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // ÇOCUĞUMun BİLGİLERİ
    // ────────────────────────────────────────────────────────────────

    public function student(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        $db         = Database::getInstance()->getConnection();
        $guardianId = Auth::id();
        $studentId  = (int)($params['id'] ?? 0);

        // id=0 ise ilk öğrenciye yönlendir
        if ($studentId === 0) {
            $link = $db->prepare("SELECT student_id FROM student_guardian_links WHERE guardian_id=? LIMIT 1");
            $link->execute([$guardianId]);
            $row  = $link->fetch();
            if ($row) {
                $this->redirect('/panel/veli/ogrenci/' . $row['student_id']);
            }
            $this->redirect('/panel/veli');
        }

        // Velinin bu öğrenciye erişim hakkı var mı?
        $authStmt = $db->prepare("
            SELECT sgl.relationship FROM student_guardian_links sgl
            WHERE sgl.guardian_id=? AND sgl.student_id=? LIMIT 1
        ");
        $authStmt->execute([$guardianId, $studentId]);
        $link = $authStmt->fetch();
        if (!$link && !Auth::hasRole(['admin'])) {
            $this->redirect('/panel/veli');
        }

        // Öğrenci bilgisi
        $stStmt = $db->prepare("
            SELECT u.*, sp.student_number, sp.school_name, sp.school_grade,
                   sp.birth_date, sp.photo_path, sp.health_notes,
                   cl.name AS class_name, cl.id AS class_id
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE u.id=? LIMIT 1
        ");
        $stStmt->execute([$studentId]);
        $student = $stStmt->fetch();
        if (!$student) $this->redirect('/panel/veli');

        // Devamsızlık özeti (son 30 gün)
        $absStmt = $db->prepare("
            SELECT
                SUM(ar.status='present') AS present,
                SUM(ar.status='absent')  AS absent,
                SUM(ar.status='late')    AS late,
                SUM(ar.status='excused') AS excused,
                COUNT(ar.id)             AS total
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id=?
              AND ast.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        $absStmt->execute([$studentId]);
        $attendance = $absStmt->fetch();

        // Bugünkü ders programı
        $schedStmt = $db->prepare("
            SELECT cs.time_start, cs.time_end, cs.classroom,
                   co.name AS course_name, co.color_hex,
                   CONCAT(t.first_name,' ',t.last_name) AS teacher_name
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id
            JOIN users t   ON t.id  = cs.teacher_id
            JOIN class_enrollments ce ON ce.class_id = cs.class_id
            WHERE ce.student_id=? AND ce.left_at IS NULL
              AND cs.day_of_week=? AND cs.is_active=1
            ORDER BY cs.time_start
        ");
        $schedStmt->execute([$studentId, (int) date('N')]);
        $todaySchedule = $schedStmt->fetchAll();

        // Son sınav sonuçları (3 adet)
        $resStmt = $db->prepare("
            SELECT er.net_score, er.overall_rank, e.title AS exam_title, e.date_start
            FROM exam_results er
            JOIN applications app ON app.id = er.application_id
            JOIN exams e ON e.id = app.exam_id
            WHERE er.student_id=?
            ORDER BY e.date_start DESC LIMIT 3
        ");
        $resStmt->execute([$studentId]);
        $recentResults = $resStmt->fetchAll();

        // Bekleyen ödevler
        $asgStmt = $db->prepare("
            SELECT a.title, a.due_date, co.name AS course_name, sub.status AS my_status
            FROM assignments a
            JOIN courses co ON co.id = a.course_id
            JOIN class_enrollments ce ON ce.class_id = a.class_id
            LEFT JOIN assignment_submissions sub ON sub.assignment_id=a.id AND sub.student_id=?
            WHERE ce.student_id=? AND ce.left_at IS NULL AND a.due_date >= CURDATE()
            ORDER BY a.due_date ASC LIMIT 5
        ");
        $asgStmt->execute([$studentId, $studentId]);
        $pendingAssignments = $asgStmt->fetchAll();

        // Velinin diğer çocukları (sekme değişimi için)
        $siblingsStmt = $db->prepare("
            SELECT u.id, CONCAT(u.first_name,' ',u.last_name) AS name
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.student_id
            WHERE sgl.guardian_id=?
        ");
        $siblingsStmt->execute([$guardianId]);
        $siblings = $siblingsStmt->fetchAll();

        $this->view('veli/student', [
            'page_title'         => $student['first_name'] . ' ' . $student['last_name'],
            'student'            => $student,
            'attendance'         => $attendance,
            'todaySchedule'      => $todaySchedule,
            'recentResults'      => $recentResults,
            'pendingAssignments' => $pendingAssignments,
            'siblings'           => $siblings,
            'relationship'       => $link['relationship'] ?? '',
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // ÖDEME BİLGİLERİ
    // ────────────────────────────────────────────────────────────────

    public function finance(array $params = []): void
    {
        Auth::requireRole(['admin', 'veli']);
        $db         = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);
        $guardianId = Auth::id();

        // Veli'nin öğrencileri
        $stStmt = $db->prepare("
            SELECT u.id, CONCAT(u.first_name,' ',u.last_name) AS name, sp.student_number
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE sgl.guardian_id=?
        ");
        $stStmt->execute([$guardianId]);
        $students = $stStmt->fetchAll();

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
                       COALESCE(p_agg.last_payment_date, i.payment_date) AS payment_date,
                       COALESCE(p.payment_method, i.payment_method) AS payment_method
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
            'page_title'              => 'Ödeme Bilgileri',
            'students'                => $students,
            'installmentsByStudent'   => $installmentsByStudent,
        ]);
    }
}
