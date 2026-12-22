<?php
class YoneticiController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        if (Auth::role() !== 'admin' && Auth::family() !== 'yonetici') {
            $this->redirect('/panel'); // öteki rollerin panosu ayrı
        }
        $db = Database::getInstance()->getConnection();

        // Seçili dönem: öğrenci = o dönemde şube/dönem kaydı olan aktif öğrenciler, şube = o akademik yılın şubeleri
        $termId = TermController::activeTermId();
        $ay     = TermController::academicYear();

        if ($termId) {
            $stmt = $db->prepare("
                SELECT COUNT(DISTINCT u.id) FROM users u
                JOIN class_enrollments ce ON ce.student_id = u.id AND ce.term_id = ?
                WHERE u.role_id = " . Roles::student() . " AND u.status = 'active'
            ");
            $stmt->execute([$termId]);
            $totalStudents = (int) $stmt->fetchColumn();
        } else {
            $totalStudents = (int) $db->query("SELECT COUNT(*) FROM users WHERE role_id = " . Roles::student() . " AND status='active'")->fetchColumn();
        }

        [$clsFrag, $clsBinds] = TermIsolation::classScope($db, 'classes', 'c', $termId, $ay);
        $stmt = $db->prepare("SELECT COUNT(*) FROM classes c WHERE c.is_active = 1" . $clsFrag);
        $stmt->execute($clsBinds);
        $totalClasses = (int) $stmt->fetchColumn();
        $totalTeachers = (int) $db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE " . Roles::teacherSql($db) . " AND u.status='active'")->fetchColumn();
        $upcomingExams = (int) $db->query("SELECT COUNT(*) FROM exams WHERE date_start >= CURDATE() AND is_published=1")->fetchColumn();

        // Son kayıtlı öğrenciler (5 kişi) — seçili dönemde kaydı olanlar
        $stmt = $db->prepare("
            SELECT u.*, sp.school_name, sp.school_grade
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.role_id = " . Roles::student() . "
              AND (:t1 IS NULL OR EXISTS (
                    SELECT 1 FROM class_enrollments ce WHERE ce.student_id = u.id AND ce.term_id = :t2))
            ORDER BY u.created_at DESC LIMIT 5
        ");
        $stmt->execute([':t1' => $termId, ':t2' => $termId]);
        $recentStudents = $stmt->fetchAll();

        // Sınıf doluluk — seçili akademik yılın şubeleri
        $stmt = $db->prepare("
            SELECT c.name, c.capacity,
                   COUNT(ce.id) AS enrolled
            FROM classes c
            LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
            WHERE c.is_active = 1
              {$clsFrag}
            GROUP BY c.id
            ORDER BY c.name
            LIMIT 8
        ");
        $stmt->execute($clsBinds);
        $classCapacity = $stmt->fetchAll();

        $this->view('yonetici/dashboard', [
            'page_title'     => 'Yönetici Paneli',
            'totalStudents'  => $totalStudents,
            'totalClasses'   => $totalClasses,
            'totalTeachers'  => $totalTeachers,
            'upcomingExams'  => $upcomingExams,
            'recentStudents' => $recentStudents,
            'classCapacity'  => $classCapacity,
        ]);
    }
}
