<?php
class OgrenciController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        // Bugünkü ders programı
        $dayOfWeek     = (int) date('N');
        $todaySchedule = $db->prepare("
            SELECT cs.*, co.name AS course_name, co.color_hex,
                   CONCAT(u.first_name,' ',u.last_name) AS teacher_name
            FROM class_schedules cs
            JOIN class_enrollments ce ON ce.class_id = cs.class_id
            JOIN courses co ON co.id = cs.course_id
            JOIN users u   ON u.id  = cs.teacher_id
            WHERE ce.student_id  = ?
              AND cs.day_of_week  = ?
              AND cs.is_active    = 1
              AND ce.left_at IS NULL
            ORDER BY cs.time_start
        ");
        $todaySchedule->execute([$studentId, $dayOfWeek]);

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
              AND a.due_date   >= CURDATE()
              AND (sub.status IS NULL OR sub.status NOT IN ('submitted','graded'))
            ORDER BY a.due_date ASC LIMIT 5
        ");
        $pendingAssignments->execute([$studentId, $studentId]);

        // Son sınav sonuçları
        $recentResults = $db->prepare("
            SELECT er.*, e.title AS exam_title, e.exam_type
            FROM exam_results er
            JOIN applications app ON app.id = er.application_id
            JOIN exams e ON e.id = app.exam_id
            WHERE er.student_id = ?
            ORDER BY er.imported_at DESC LIMIT 3
        ");
        $recentResults->execute([$studentId]);

        // Devamsızlık özeti (bu ay)
        $attendance = $db->query("
            SELECT
                SUM(CASE WHEN ar.status='present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN ar.status='absent'  THEN 1 ELSE 0 END) AS absent_count,
                COUNT(ar.id) AS total_count
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id = $studentId
              AND MONTH(ast.session_date) = MONTH(CURDATE())
              AND YEAR(ast.session_date)  = YEAR(CURDATE())
        ")->fetch();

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
            'todaySchedule'      => $todaySchedule->fetchAll(),
            'pendingAssignments' => $pendingAssignments->fetchAll(),
            'recentResults'      => $recentResults->fetchAll(),
            'attendance'         => $attendance,
            'applications'       => $applications->fetchAll(),
            'dayName'            => ['','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar'][$dayOfWeek],
            'photoPath'          => $photoPath,
        ]);
    }
}
