<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/FinanceHelper.php';

class OrtakController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ortak', 'yonetici', 'muhasebe']);
        $db = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);

        // Son 6 ayın aylık gelir/gider özeti (ödenmiş maaşlar dahil)
        try {
            $monthly = $db->query("
                SELECT DATE_FORMAT(ay, '%Y-%m') AS ay_str,
                       SUM(gelir)  AS gelir,
                       SUM(gider)  AS gider,
                       SUM(maas)   AS maas
                FROM (
                    SELECT DATE_FORMAT(payment_date,'%Y-%m-01') AS ay, amount_paid AS gelir, 0 AS gider, 0 AS maas
                    FROM payments WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                    UNION ALL
                    SELECT DATE_FORMAT(expense_date,'%Y-%m-01') AS ay, 0 AS gelir, amount AS gider, 0 AS maas
                    FROM expenses WHERE expense_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                    UNION ALL
                    SELECT DATE_FORMAT(COALESCE(paid_date, CONCAT(month, '-01')),'%Y-%m-01') AS ay, 0 AS gelir, net_salary AS gider, net_salary AS maas
                    FROM staff_salaries
                    WHERE paid = 1
                      AND COALESCE(paid_date, CONCAT(month, '-01')) >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                ) t
                GROUP BY ay ORDER BY ay
            ")->fetchAll();
        } catch (\Throwable $e) {
            $monthly = $db->query("
                SELECT DATE_FORMAT(ay, '%Y-%m') AS ay_str,
                       SUM(gelir)  AS gelir,
                       SUM(gider)  AS gider,
                       0           AS maas
                FROM (
                    SELECT DATE_FORMAT(payment_date,'%Y-%m-01') AS ay, amount_paid AS gelir, 0 AS gider
                    FROM payments WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                    UNION ALL
                    SELECT DATE_FORMAT(expense_date,'%Y-%m-01') AS ay, 0, amount
                    FROM expenses WHERE expense_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                ) t
                GROUP BY ay ORDER BY ay
            ")->fetchAll();
        }

        $totalIncome           = (float) $db->query("SELECT COALESCE(SUM(amount_paid),0) FROM payments")->fetchColumn();
        $totalOperatingExpense = (float) $db->query("SELECT COALESCE(SUM(amount),0) FROM expenses")->fetchColumn();
        $totalSalary           = 0.0;
        try {
            $totalSalary = (float) $db->query("SELECT COALESCE(SUM(net_salary),0) FROM staff_salaries WHERE paid = 1")->fetchColumn();
        } catch (\Throwable $e) {
            $totalSalary = 0.0;
        }
        $totalExpense    = $totalOperatingExpense + $totalSalary;
        $totalStudent    = (int) $db->query("SELECT COUNT(*) FROM users WHERE role_id=7 AND status='active'")->fetchColumn();
        $activeContracts = (int) $db->query("SELECT COUNT(*) FROM contracts WHERE status='active'")->fetchColumn();

        $this->view('ortak/dashboard', [
            'page_title'            => 'Ortak Paneli',
            'monthly'               => $monthly,
            'totalIncome'           => $totalIncome,
            'totalExpense'          => $totalExpense,
            'totalOperatingExpense' => $totalOperatingExpense,
            'totalSalary'           => $totalSalary,
            'netProfit'             => $totalIncome - $totalExpense,
            'totalStudent'          => $totalStudent,
            'activeContracts'       => $activeContracts,
        ]);
    }

    public function financials(array $params = []): void
    {
        Auth::requireRole(['admin', 'ortak', 'yonetici', 'muhasebe']);
        $db = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);
        $this->view('ortak/financials', ['page_title' => 'Gelir / Gider Detayı']);
    }

    public function statistics(array $params = []): void
    {
        Auth::requireRole(['admin', 'ortak', 'yonetici', 'muhasebe']);
        $db = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);
        $this->view('ortak/statistics', ['page_title' => 'İstatistikler']);
    }
}
