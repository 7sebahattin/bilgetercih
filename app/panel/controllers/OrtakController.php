<?php
class OrtakController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ortak', 'yonetici', 'muhasebe']);
        $db = Database::getInstance()->getConnection();

        // Son 6 ayın aylık gelir/gider özeti
        $monthly = $db->query("
            SELECT DATE_FORMAT(ay, '%Y-%m') AS ay_str,
                   SUM(gelir)  AS gelir,
                   SUM(gider)  AS gider
            FROM (
                SELECT DATE_FORMAT(payment_date,'%Y-%m-01') AS ay, amount_paid AS gelir, 0 AS gider
                FROM payments WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                UNION ALL
                SELECT DATE_FORMAT(expense_date,'%Y-%m-01') AS ay, 0, amount
                FROM expenses WHERE expense_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            ) t
            GROUP BY ay ORDER BY ay
        ")->fetchAll();

        $totalIncome  = (float) $db->query("SELECT COALESCE(SUM(amount_paid),0) FROM payments")->fetchColumn();
        $totalExpense = (float) $db->query("SELECT COALESCE(SUM(amount),0) FROM expenses")->fetchColumn();
        $totalStudent = (int)   $db->query("SELECT COUNT(*) FROM users WHERE role_id=7 AND status='active'")->fetchColumn();
        $activeContracts = (int) $db->query("SELECT COUNT(*) FROM contracts WHERE status='active'")->fetchColumn();

        $this->view('ortak/dashboard', [
            'page_title'      => 'Ortak Paneli',
            'monthly'         => $monthly,
            'totalIncome'     => $totalIncome,
            'totalExpense'    => $totalExpense,
            'netProfit'       => $totalIncome - $totalExpense,
            'totalStudent'    => $totalStudent,
            'activeContracts' => $activeContracts,
        ]);
    }

    public function financials(array $params = []): void
    {
        Auth::requireRole(['admin', 'ortak', 'yonetici', 'muhasebe']);
        $this->view('ortak/financials', ['page_title' => 'Gelir / Gider Detayı']);
    }

    public function statistics(array $params = []): void
    {
        Auth::requireRole(['admin', 'ortak', 'yonetici', 'muhasebe']);
        $this->view('ortak/statistics', ['page_title' => 'İstatistikler']);
    }
}
