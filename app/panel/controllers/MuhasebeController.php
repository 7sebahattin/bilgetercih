<?php
class MuhasebeController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        $db = Database::getInstance()->getConnection();

        // Bu ay tahsilat
        $monthlyIncome = (float) $db->query("
            SELECT COALESCE(SUM(p.amount_paid), 0)
            FROM payments p
            WHERE YEAR(p.payment_date)  = YEAR(CURDATE())
              AND MONTH(p.payment_date) = MONTH(CURDATE())
        ")->fetchColumn();

        // Bekleyen taksit toplamı
        $pendingTotal = (float) $db->query("
            SELECT COALESCE(SUM(amount), 0) FROM installments WHERE status = 'pending'
        ")->fetchColumn();

        // Geciken taksit sayısı ve toplamı
        $overdueCount = (int) $db->query("SELECT COUNT(*) FROM installments WHERE status='overdue'")->fetchColumn();
        $overdueTotal = (float) $db->query("SELECT COALESCE(SUM(amount),0) FROM installments WHERE status='overdue'")->fetchColumn();

        // Bu ay giderler
        $monthlyExpense = (float) $db->query("
            SELECT COALESCE(SUM(amount), 0) FROM expenses
            WHERE YEAR(expense_date) = YEAR(CURDATE())
              AND MONTH(expense_date) = MONTH(CURDATE())
        ")->fetchColumn();

        // Son ödemeler (10 kayıt)
        $recentPayments = $db->query("
            SELECT p.*, i.due_date, i.installment_no,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name
            FROM payments p
            JOIN installments i ON i.id = p.installment_id
            JOIN users u ON u.id = i.student_id
            ORDER BY p.created_at DESC LIMIT 10
        ")->fetchAll();

        // Geciken öğrenciler (ilk 8)
        $overdueStudents = $db->query("
            SELECT CONCAT(u.first_name,' ',u.last_name) AS student_name,
                   COUNT(i.id) AS geciken_sayi,
                   SUM(i.amount) AS geciken_tutar,
                   MAX(i.days_overdue) AS max_gun
            FROM installments i
            JOIN users u ON u.id = i.student_id
            WHERE i.status = 'overdue'
            GROUP BY i.student_id
            ORDER BY geciken_tutar DESC LIMIT 8
        ")->fetchAll();

        $this->view('muhasebe/dashboard', [
            'page_title'      => 'Muhasebe',
            'monthlyIncome'   => $monthlyIncome,
            'pendingTotal'    => $pendingTotal,
            'overdueCount'    => $overdueCount,
            'overdueTotal'    => $overdueTotal,
            'monthlyExpense'  => $monthlyExpense,
            'netMonth'        => $monthlyIncome - $monthlyExpense,
            'recentPayments'  => $recentPayments,
            'overdueStudents' => $overdueStudents,
        ]);
    }
}
