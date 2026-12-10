<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/FinanceHelper.php';

class MuhasebeController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        $db = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);

        // Seçili dönem: taksit/borç/ödeme verileri o dönemin sözleşmelerine göre süzülür.
        // (Aylık kasa/gider kutuları takvim ayı bazlıdır — nakit akışı.)
        $termId   = TermController::activeTermId();
        $instTerm = $termId ? " AND i.contract_id IN (SELECT id FROM contracts WHERE term_id = " . (int) $termId . ")" : '';
        $instTermBare = $termId ? " AND contract_id IN (SELECT id FROM contracts WHERE term_id = " . (int) $termId . ")" : '';

        // Bu ay tahsilat
        $monthlyIncome = (float) $db->query("
            SELECT COALESCE(SUM(p.amount_paid), 0)
            FROM payments p
            JOIN installments i ON i.id = p.installment_id
            WHERE YEAR(p.payment_date)  = YEAR(CURDATE())
              AND MONTH(p.payment_date) = MONTH(CURDATE())
              $instTerm
        ")->fetchColumn();

        // Bekleyen taksit toplamı (kısmi ödenenlerin kalan tutarları dahil)
        $pendingTotal = (float) $db->query("
            SELECT COALESCE(SUM(GREATEST(0, amount - COALESCE(paid_amount, 0))), 0)
            FROM installments
            WHERE status IN ('pending', 'partial')
              $instTermBare
        ")->fetchColumn();

        // Geciken taksit sayısı ve kalan toplamı
        $overdueCount = (int) $db->query("SELECT COUNT(*) FROM installments WHERE status='overdue' $instTermBare")->fetchColumn();
        $overdueTotal = (float) $db->query("
            SELECT COALESCE(SUM(GREATEST(0, amount - COALESCE(paid_amount, 0))), 0)
            FROM installments
            WHERE status='overdue'
              $instTermBare
        ")->fetchColumn();

        // Bu ay işletme giderleri
        $monthlyOperatingExpense = (float) $db->query("
            SELECT COALESCE(SUM(amount), 0) FROM expenses
            WHERE YEAR(expense_date) = YEAR(CURDATE())
              AND MONTH(expense_date) = MONTH(CURDATE())
        ")->fetchColumn();

        // Bu ay ödenmiş maaşlar
        $monthlySalary = 0.0;
        try {
            $monthlySalary = (float) $db->query("
                SELECT COALESCE(SUM(net_salary), 0)
                FROM staff_salaries
                WHERE paid = 1
                  AND YEAR(COALESCE(paid_date, CONCAT(month, '-01')))  = YEAR(CURDATE())
                  AND MONTH(COALESCE(paid_date, CONCAT(month, '-01'))) = MONTH(CURDATE())
            ")->fetchColumn();
        } catch (\Throwable $e) {
            $monthlySalary = 0.0;
        }

        $monthlyExpense = $monthlyOperatingExpense + $monthlySalary;

        // Son ödemeler (10 kayıt)
        $recentPayments = $db->query("
            SELECT p.*, i.due_date, i.installment_no,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name
            FROM payments p
            JOIN installments i ON i.id = p.installment_id
            JOIN users u ON u.id = i.student_id
            WHERE 1=1 $instTerm
            ORDER BY p.created_at DESC LIMIT 10
        ")->fetchAll();
        foreach ($recentPayments as &$rp) {
            $rp['payment_method'] = FinanceHelper::paymentMethodLabel($rp['payment_method'] ?? null);
        }
        unset($rp);

        // Geciken öğrenciler (ilk 8)
        $overdueStudents = $db->query("
            SELECT CONCAT(u.first_name,' ',u.last_name) AS student_name,
                   COUNT(i.id) AS geciken_sayi,
                   SUM(GREATEST(0, i.amount - COALESCE(i.paid_amount, 0))) AS geciken_tutar,
                   MAX(GREATEST(0, DATEDIFF(CURDATE(), i.due_date))) AS max_gun
            FROM installments i
            JOIN users u ON u.id = i.student_id
            WHERE i.status = 'overdue'
              $instTerm
            GROUP BY i.student_id
            ORDER BY geciken_tutar DESC LIMIT 8
        ")->fetchAll();

        $this->view('muhasebe/dashboard', [
            'page_title'              => 'Muhasebe',
            'monthlyIncome'           => $monthlyIncome,
            'pendingTotal'            => $pendingTotal,
            'overdueCount'            => $overdueCount,
            'overdueTotal'            => $overdueTotal,
            'monthlyExpense'          => $monthlyExpense,
            'monthlyOperatingExpense' => $monthlyOperatingExpense,
            'monthlySalary'           => $monthlySalary,
            'netMonth'                => $monthlyIncome - $monthlyExpense,
            'recentPayments'          => $recentPayments,
            'overdueStudents'         => $overdueStudents,
        ]);
    }
}
