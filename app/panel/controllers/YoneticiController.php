<?php
class YoneticiController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        $db = Database::getInstance()->getConnection();

        $totalStudents = (int) $db->query("SELECT COUNT(*) FROM users WHERE role_id=7 AND status='active'")->fetchColumn();
        $totalClasses  = (int) $db->query("SELECT COUNT(*) FROM classes WHERE is_active=1")->fetchColumn();
        $totalTeachers = (int) $db->query("SELECT COUNT(*) FROM users WHERE role_id=6 AND status='active'")->fetchColumn();
        $upcomingExams = (int) $db->query("SELECT COUNT(*) FROM exams WHERE date_start >= CURDATE() AND is_published=1")->fetchColumn();

        // Son kayıtlı öğrenciler (5 kişi)
        $recentStudents = $db->query("
            SELECT u.*, sp.school_name, sp.school_grade
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.role_id = 7
            ORDER BY u.created_at DESC LIMIT 5
        ")->fetchAll();

        // Sınıf doluluk
        $classCapacity = $db->query("
            SELECT c.name, c.capacity,
                   COUNT(ce.id) AS enrolled
            FROM classes c
            LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
            WHERE c.is_active = 1
            GROUP BY c.id
            ORDER BY c.name
            LIMIT 8
        ")->fetchAll();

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
