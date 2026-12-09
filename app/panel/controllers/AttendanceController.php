<?php
/**
 * AttendanceController — Yoklama Yönetimi
 *
 * Routes:
 *   GET  /panel/yoklama            → index()   ?program_id=X&tarih=YYYY-MM-DD
 *   POST /panel/yoklama/kaydet     → store()
 *   GET  /panel/devamsizlik        → summary()
 */
class AttendanceController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // YOKLAMA ALMA FORMU
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogretmen']);
        Auth::requirePermission('attendance_read');
        $db = Database::getInstance()->getConnection();

        $scheduleId = (int) $this->query('program_id', 0);
        $date       = $this->query('tarih', date('Y-m-d'));

        // Geçerli tarih formatı kontrolü
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        // Eğer program_id verilmemişse, bugün yoklaması alınmamış dersleri listele
        if (!$scheduleId) {
            $this->showPendingList($db, $date);
            return;
        }

        // Ders programını çek
        $schedStmt = $db->prepare("
            SELECT cs.*,
                   cl.name AS class_name,
                   co.name AS course_name, co.color_hex,
                   u.first_name AS teacher_first, u.last_name AS teacher_last
            FROM class_schedules cs
            JOIN classes cl  ON cl.id  = cs.class_id
            JOIN courses co  ON co.id  = cs.course_id
            JOIN users u     ON u.id   = cs.teacher_id
            WHERE cs.id = ? AND cs.is_active = 1
            LIMIT 1
        ");
        $schedStmt->execute([$scheduleId]);
        $schedule = $schedStmt->fetch();

        if (!$schedule) {
            $this->flash('error', 'Ders programı bulunamadı.');
            $this->redirect('/panel/yoklama');
        }

        // Yalnızca kendi dersi mi? (admin hariç)
        if (!Auth::hasRole(['admin']) && $schedule['teacher_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        // Mevcut oturum var mı?
        $sessStmt = $db->prepare("
            SELECT * FROM attendance_sessions
            WHERE schedule_id = ? AND session_date = ?
            LIMIT 1
        ");
        $sessStmt->execute([$scheduleId, $date]);
        $session = $sessStmt->fetch();

        // Sınıf öğrencileri
        $studStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name,
                   sp.student_number, sp.photo_path,
                   ar.status AS saved_status, ar.note AS saved_note, ar.late_minutes
            FROM class_enrollments ce
            JOIN users u ON u.id = ce.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN attendance_records ar
                   ON ar.student_id = ce.student_id
                  AND ar.session_id = :sid
            WHERE ce.class_id = :cid AND ce.left_at IS NULL
            ORDER BY u.first_name, u.last_name
        ");
        $studStmt->execute([
            ':sid' => $session['id'] ?? 0,
            ':cid' => $schedule['class_id'],
        ]);
        $students = $studStmt->fetchAll();

        // İstatistik (önceki yoklamalar için)
        $statsStmt = $db->prepare("
            SELECT ar.student_id,
                   SUM(ar.status = 'absent')  AS absent,
                   SUM(ar.status = 'late')    AS late,
                   SUM(ar.status = 'present') AS present
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ast.class_id = ?
            GROUP BY ar.student_id
        ");
        $statsStmt->execute([$schedule['class_id']]);
        $statsMap = [];
        foreach ($statsStmt->fetchAll() as $row) {
            $statsMap[$row['student_id']] = $row;
        }

        $alreadySaved = ($session && $session['completed_at']);
        $dayNames     = ['', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];

        $this->view('attendance/form', [
            'page_title'  => 'Yoklama Al — ' . $schedule['course_name'],
            'schedule'    => $schedule,
            'session'     => $session,
            'students'    => $students,
            'statsMap'    => $statsMap,
            'date'        => $date,
            'alreadySaved'=> $alreadySaved,
            'dayNames'    => $dayNames,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // YOKLAMA KAYDET
    // ────────────────────────────────────────────────────────────────

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogretmen']);
        Auth::requirePermission('attendance_create');
        CSRF::verifyOrFail();

        $db         = Database::getInstance()->getConnection();
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $date       = trim($_POST['session_date'] ?? date('Y-m-d'));
        $topic      = trim($_POST['topic'] ?? '') ?: null;
        $notes      = trim($_POST['notes'] ?? '') ?: null;

        if (!$scheduleId) {
            $this->flash('error', 'Geçersiz ders programı.');
            $this->redirect('/panel/yoklama');
        }

        // Program var mı ve yetki kontrolü
        $schedStmt = $db->prepare("SELECT * FROM class_schedules WHERE id=? AND is_active=1 LIMIT 1");
        $schedStmt->execute([$scheduleId]);
        $schedule = $schedStmt->fetch();

        if (!$schedule) {
            $this->flash('error', 'Ders programı bulunamadı.');
            $this->redirect('/panel/yoklama');
        }
        if (!Auth::hasRole(['admin']) && $schedule['teacher_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $db->beginTransaction();
        try {
            // attendance_sessions upsert
            $existStmt = $db->prepare("
                SELECT id FROM attendance_sessions
                WHERE schedule_id=? AND session_date=? LIMIT 1
            ");
            $existStmt->execute([$scheduleId, $date]);
            $sessionId = $existStmt->fetchColumn();

            if ($sessionId) {
                $db->prepare("
                    UPDATE attendance_sessions
                    SET topic=?, notes=?, completed_at=NOW()
                    WHERE id=?
                ")->execute([$topic, $notes, $sessionId]);
            } else {
                $db->prepare("
                    INSERT INTO attendance_sessions
                        (schedule_id, class_id, teacher_id, session_date, topic, notes, completed_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ")->execute([
                    $scheduleId,
                    $schedule['class_id'],
                    Auth::id(),
                    $date,
                    $topic,
                    $notes,
                ]);
                $sessionId = (int) $db->lastInsertId();
            }

            // Öğrenci yoklama kayıtları
            $statuses = $_POST['status'] ?? [];     // ['student_id' => 'present'|'absent'|...]
            $lateMin  = $_POST['late_minutes'] ?? [];
            $noteArr  = $_POST['student_note'] ?? [];

            foreach ($statuses as $studentId => $status) {
                $studentId = (int) $studentId;
                $validStatuses = ['present', 'absent', 'late', 'excused'];
                if (!in_array($status, $validStatuses)) {
                    $status = 'present';
                }
                $lm  = (int) ($lateMin[$studentId] ?? 0);
                $snote = trim($noteArr[$studentId] ?? '') ?: null;

                $db->prepare("
                    INSERT INTO attendance_records
                        (session_id, student_id, status, late_minutes, note)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        status=VALUES(status),
                        late_minutes=VALUES(late_minutes),
                        note=VALUES(note)
                ")->execute([$sessionId, $studentId, $status, $lm, $snote]);
            }

            $db->commit();

            $total    = count($statuses);
            $present  = count(array_filter($statuses, fn($s) => $s === 'present'));
            $absent   = count(array_filter($statuses, fn($s) => $s === 'absent'));
            $this->flash('success', "Yoklama kaydedildi. $present katıldı, $absent gelmedi ($total toplam).");
            $this->redirect("/panel/yoklama?program_id=$scheduleId&tarih=$date");

        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Yoklama kaydedilemedi: ' . $e->getMessage());
            $this->redirect("/panel/yoklama?program_id=$scheduleId&tarih=$date");
        }
    }

    // ────────────────────────────────────────────────────────────────
    // DEVAMSIZLIK ÖZETİ
    // ────────────────────────────────────────────────────────────────

    public function summary(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('attendance_read');
        $db = Database::getInstance()->getConnection();

        $classId   = (int) $this->query('sinif', 0);
        $startDate = $this->query('baslangic', date('Y-m-01'));
        $endDate   = $this->query('bitis', date('Y-m-d'));
        $threshold = (int) $this->query('esik', 3);  // risk eşiği (gün)

        $where = ["ast.session_date BETWEEN :start AND :end"];
        $binds = [':start' => $startDate, ':end' => $endDate];

        if ($classId > 0) {
            $where[] = "ast.class_id = :cid";
            $binds[':cid'] = $classId;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $stmt = $db->prepare("
            SELECT u.id AS student_id,
                   u.first_name, u.last_name,
                   sp.student_number,
                   cl.name AS class_name,
                   SUM(ar.status = 'present')  AS present_count,
                   SUM(ar.status = 'absent')   AS absent_count,
                   SUM(ar.status = 'late')     AS late_count,
                   SUM(ar.status = 'excused')  AS excused_count,
                   COUNT(ar.id)                AS total_sessions
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            JOIN users u ON u.id = ar.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            $whereStr
            GROUP BY u.id
            ORDER BY absent_count DESC, u.first_name
        ");
        $stmt->execute($binds);
        $students = $stmt->fetchAll();

        // Risk grubu (eşik veya üzeri devamsız)
        $atRisk = array_filter($students, fn($s) => $s['absent_count'] >= $threshold);

        // Sınıf listesi (filtre için)
        $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll();

        // Genel istatistik
        $totals = [
            'present'  => array_sum(array_column($students, 'present_count')),
            'absent'   => array_sum(array_column($students, 'absent_count')),
            'late'     => array_sum(array_column($students, 'late_count')),
            'excused'  => array_sum(array_column($students, 'excused_count')),
        ];

        $this->view('attendance/summary', [
            'page_title' => 'Devamsızlık Özeti',
            'students'   => $students,
            'atRisk'     => array_values($atRisk),
            'classes'    => $classes,
            'classId'    => $classId,
            'startDate'  => $startDate,
            'endDate'    => $endDate,
            'threshold'  => $threshold,
            'totals'     => $totals,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // PRIVATE: Bekleyen yoklama listesi
    // ────────────────────────────────────────────────────────────────

    private function showPendingList(\PDO $db, string $date): void
    {
        $teacherId = Auth::id();
        $isAdmin   = Auth::hasRole(['admin']);

        $baseQuery = "
            SELECT cs.id AS schedule_id, cs.time_start, cs.time_end, cs.day_of_week,
                   cl.id AS class_id, cl.name AS class_name,
                   co.name AS course_name, co.color_hex,
                   u.first_name AS teacher_first, u.last_name AS teacher_last,
                   (SELECT COUNT(*) FROM class_enrollments ce2
                    WHERE ce2.class_id=cs.class_id AND ce2.left_at IS NULL) AS student_count,
                   (SELECT id FROM attendance_sessions ast2
                    WHERE ast2.schedule_id=cs.id AND ast2.session_date=:date LIMIT 1) AS session_id
            FROM class_schedules cs
            JOIN classes cl  ON cl.id  = cs.class_id
            JOIN courses co  ON co.id  = cs.course_id
            JOIN users u     ON u.id   = cs.teacher_id
            WHERE cs.is_active = 1
        ";

        if (!$isAdmin) {
            $baseQuery .= " AND cs.teacher_id = :tid";
        }

        $baseQuery .= " ORDER BY cs.time_start";

        $stmt = $db->prepare($baseQuery);
        $stmt->bindValue(':date', $date);
        if (!$isAdmin) {
            $stmt->bindValue(':tid', $teacherId, \PDO::PARAM_INT);
        }
        $stmt->execute();
        $schedules = $stmt->fetchAll();

        $dayNames = ['', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
        $todayDow = (int) date('N');

        // Son 7 günün tüm programı (alınmamış yoklamalar)
        $pendingStmt = $db->prepare("
            SELECT cs.id AS schedule_id, cs.time_start, cs.day_of_week,
                   cl.name AS class_name,
                   co.name AS course_name, co.color_hex,
                   dates.d AS session_date
            FROM class_schedules cs
            JOIN classes cl  ON cl.id  = cs.class_id
            JOIN courses co  ON co.id  = cs.course_id
            JOIN (
                SELECT CURDATE() - INTERVAL n DAY AS d,
                       DAYOFWEEK(CURDATE() - INTERVAL n DAY) AS mysql_dow
                FROM (
                    SELECT 1 n UNION SELECT 2 UNION SELECT 3
                    UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7
                ) t
            ) dates ON dates.mysql_dow - 1 = " . ($isAdmin ? "" : "") . "
                CASE cs.day_of_week
                    WHEN 1 THEN 2  -- Pazartesi
                    WHEN 2 THEN 3  -- Salı
                    WHEN 3 THEN 4  -- Çarşamba
                    WHEN 4 THEN 5  -- Perşembe
                    WHEN 5 THEN 6  -- Cuma
                    WHEN 6 THEN 7  -- Cumartesi
                    WHEN 7 THEN 1  -- Pazar
                END
            WHERE cs.is_active = 1
              " . (!$isAdmin ? "AND cs.teacher_id = :tid" : "") . "
              AND NOT EXISTS (
                  SELECT 1 FROM attendance_sessions ast
                  WHERE ast.schedule_id = cs.id AND ast.session_date = dates.d
              )
            ORDER BY dates.d DESC, cs.time_start
            LIMIT 20
        ");
        if (!$isAdmin) {
            $pendingStmt->bindValue(':tid', $teacherId, \PDO::PARAM_INT);
        }
        $pendingStmt->execute();
        $pending = $pendingStmt->fetchAll();

        $this->view('attendance/list', [
            'page_title' => 'Yoklama',
            'schedules'  => $schedules,
            'pending'    => $pending,
            'date'       => $date,
            'dayNames'   => $dayNames,
            'todayDow'   => $todayDow,
        ]);
    }
}
