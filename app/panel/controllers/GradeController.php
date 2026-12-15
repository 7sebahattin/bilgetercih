<?php
/**
 * GradeController — Öğrenci Not Görüntüleme
 *
 * Routes:
 *   GET /panel/notlarim → index()
 */
class GradeController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('reports_read');
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        // Teslim edilmiş ve notlandırılmış ödevler
        $gradedStmt = $db->prepare("
            SELECT s.*, a.title AS assignment_title, a.max_score, a.due_date,
                   co.name AS course_name, cl.name AS class_name
            FROM assignment_submissions s
            JOIN assignments a  ON a.id  = s.assignment_id
            JOIN courses co     ON co.id = a.course_id
            JOIN classes cl     ON cl.id = a.class_id
            WHERE s.student_id = ? AND s.status = 'graded'
            ORDER BY s.submitted_at DESC
        ");
        $gradedStmt->execute([$studentId]);
        $gradedAssignments = $gradedStmt->fetchAll();

        // Sınav sonuçları
        $examStmt = $db->prepare("
            SELECT er.*, e.title AS exam_title, e.exam_type, e.date_start
            FROM exam_results er
            JOIN applications app ON app.id = er.application_id
            JOIN exams e          ON e.id   = app.exam_id
            WHERE er.student_id = ?
            ORDER BY e.date_start DESC
        ");
        $examStmt->execute([$studentId]);
        $examResults = $examStmt->fetchAll();

        $this->view('ogrenci/grades', [
            'page_title'        => 'Notlarım',
            'gradedAssignments' => $gradedAssignments,
            'examResults'       => $examResults,
        ]);
    }
}
