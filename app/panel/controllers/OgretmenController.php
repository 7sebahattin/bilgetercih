<?php
class OgretmenController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        if (!Auth::hasRole(['admin', 'yonetici', 'ogretmen'])) {
            $this->redirect('/panel'); // muhasebe/rehberliğin panosu ayrı
        }
        $db        = Database::getInstance()->getConnection();
        $teacherId = Auth::id();

        // Uygulama tarihi gelen ders programı yayını (zamanlayıcı kurulmamışsa yedek yol)
        try {
            if (class_exists('DersProgramiYayin') && DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            $this->errorDetail($e, 'ders_programi_activate');
        }

        // Seçili çalışma dönemi (arşiv seçildiyse o dönemin, aksi halde aktif dönemin dersleri);
        // dönem yoksa/yıl türetilemezse system_settings.academic_year'a düşer.
        $activeTermId = TermController::activeTermId();
        $academicYear = $activeTermId ? TermController::academicYear($activeTermId) : null;
        if ($academicYear === null) {
            $ayStmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key='academic_year' LIMIT 1");
            $academicYear = $ayStmt ? ($ayStmt->fetchColumn() ?: null) : null;
        }

        [$csFrag, $csBinds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $activeTermId, $academicYear);

        // Bugünkü dersler
        $dayOfWeek = (int) date('N'); // 1=Pzt
        $todaySchedule = $db->prepare("
            SELECT cs.*, c.name AS class_name, co.name AS course_name, co.color_hex
            FROM class_schedules cs
            JOIN classes c  ON c.id  = cs.class_id
            JOIN courses co ON co.id = cs.course_id
            WHERE cs.teacher_id   = :tid
              AND cs.day_of_week   = :dow
              AND cs.is_active     = 1
              {$csFrag}
            ORDER BY cs.time_start
        ");
        $todaySchedule->execute([':tid' => $teacherId, ':dow' => $dayOfWeek] + $csBinds);

        // Bekleyen yoklama (son 7 gün, henüz alınmamış)
        $pendingAttendance = $db->prepare("
            SELECT cs.id AS schedule_id, c.name AS class_name, co.name AS course_name,
                   DATE_FORMAT(dates.d,'%d.%m.%Y') AS session_date_str, dates.d
            FROM class_schedules cs
            JOIN classes c  ON c.id  = cs.class_id
            JOIN courses co ON co.id = cs.course_id
            JOIN (
                SELECT CURDATE() - INTERVAL n DAY AS d, WEEKDAY(CURDATE() - INTERVAL n DAY) + 1 AS dow
                FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6) t
            ) dates ON dates.dow = cs.day_of_week
            WHERE cs.teacher_id = :tid
              AND cs.is_active   = 1
              {$csFrag}
              AND (dates.d < CURDATE() OR cs.time_end <= CURTIME())
              AND " . AttendanceReminders::PENDING_SQL . "
            ORDER BY dates.d DESC, cs.time_start
            LIMIT 10
        ");
        $pendingAttendance->execute([':tid' => $teacherId, ':tstart' => AttendanceReminders::termStart(TermController::activeTermId())] + $csBinds);

        // Yaklaşan ödevler (öğretmenin kendi ödevi)
        $myAssignments = $db->prepare("
            SELECT a.*, c.name AS class_name, co.name AS course_name,
                   COUNT(s.id) AS submitted_count,
                   (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id=a.class_id AND ce.left_at IS NULL) AS total_students
            FROM assignments a
            JOIN classes c  ON c.id  = a.class_id
            JOIN courses co ON co.id = a.course_id
            LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.status IN ('submitted','graded')
            WHERE a.teacher_id = ? AND a.due_date >= CURDATE()
            GROUP BY a.id
            ORDER BY a.due_date ASC LIMIT 5
        ");
        $myAssignments->execute([$teacherId]);

        // Haftalık ders saati (aktif ders programı oturumu sayısı)
        $weeklyStmt = $db->prepare("
            SELECT COUNT(*)
            FROM class_schedules cs
            WHERE cs.teacher_id = :tid
              AND cs.is_active = 1
              {$csFrag}
        ");
        $weeklyStmt->execute([':tid' => $teacherId] + $csBinds);
        $weeklyLessonCount = (int) $weeklyStmt->fetchColumn();

        // Bu ay alınan yoklama oturumu sayısı (puantaj özeti)
        $monthlyStmt = $db->prepare("
            SELECT COUNT(*)
            FROM attendance_sessions ast
            WHERE ast.teacher_id = ?
              AND ast.session_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
              AND ast.session_date <= LAST_DAY(CURDATE())
        ");
        $monthlyStmt->execute([$teacherId]);
        $monthlySessionsDone = (int) $monthlyStmt->fetchColumn();

        // Öğretmenin şubelerindeki aktif öğrenciler (rehberliğe hızlı gözlem notu için)
        $myStudentsStmt = $db->prepare("
            SELECT DISTINCT u.id, u.first_name, u.last_name,
                   sp.student_number, cl.name AS class_name
            FROM class_schedules cs
            JOIN class_enrollments ce ON ce.class_id = cs.class_id AND ce.left_at IS NULL
            JOIN users u ON u.id = ce.student_id AND u.status = 'active'
            JOIN classes cl ON cl.id = cs.class_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE cs.teacher_id = ?
              AND cs.is_active = 1
            ORDER BY cl.name ASC, u.first_name ASC, u.last_name ASC
        ");
        $myStudentsStmt->execute([$teacherId]);
        $myStudents = $myStudentsStmt->fetchAll();

        $this->view('ogretmen/dashboard', [
            'page_title'          => 'Öğretmen Paneli',
            'todaySchedule'       => $todaySchedule->fetchAll(),
            'pendingAttendance'   => $pendingAttendance->fetchAll(),
            'myAssignments'       => $myAssignments->fetchAll(),
            'weeklyLessonCount'   => $weeklyLessonCount,
            'monthlySessionsDone' => $monthlySessionsDone,
            'myStudents'          => $myStudents,
            'dayName'             => ['', 'Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar'][$dayOfWeek],
        ]);
    }
}
