<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/FinanceHelper.php';

/**
 * InstallmentController — Taksit Listesi
 *
 * Routes:
 *   GET /panel/taksitler → index()
 */
class InstallmentController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_read');
        $db  = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);
        $pag = $this->paginate(30);

        $status = $this->query('durum', '');
        $search = trim($this->query('ara', ''));
        $month  = $this->query('ay', '');
        $termId = TermController::activeTermId();

        $where = [];
        $binds = [];

        if ($termId) {
            $where[] = 'ct.term_id = :term_id';
            $binds[':term_id'] = $termId;
        }

        if ($status !== '') {
            $where[] = 'i.status = :status';
            $binds[':status'] = $status;
        }
        if ($month !== '') {
            $where[] = 'DATE_FORMAT(i.due_date, "%Y-%m") = :month';
            $binds[':month'] = $month;
        }
        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR sp.student_number LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("
            SELECT COUNT(*) FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            JOIN users u ON u.id = i.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
            $whereStr
        ");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT i.*,
                   u.first_name, u.last_name,
                   sp.student_number,
                   COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0) AS total_paid_via_payments,
                   p_agg.payment_count,
                   p_agg.last_payment_id AS payment_id,
                   COALESCE(p_agg.total_paid_via_payments,
                            CASE WHEN i.status = 'paid' THEN COALESCE(NULLIF(i.paid_amount, 0), i.amount) ELSE COALESCE(i.paid_amount, 0) END) AS amount_paid,
                   CASE
                       WHEN i.status IN ('pending','partial','overdue')
                       THEN GREATEST(0, i.amount - COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0))
                       ELSE 0
                   END AS remaining_due,
                   COALESCE(p_agg.last_payment_date, i.payment_date) AS payment_date,
                   COALESCE(p.payment_method, i.payment_method) AS payment_method
            FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            JOIN users u ON u.id = i.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
            LEFT JOIN (
                SELECT installment_id,
                       SUM(amount_paid) AS total_paid_via_payments,
                       COUNT(*) AS payment_count,
                       MAX(id) AS last_payment_id,
                       MAX(payment_date) AS last_payment_date
                FROM payments
                GROUP BY installment_id
            ) p_agg ON p_agg.installment_id = i.id
            LEFT JOIN payments p ON p.id = p_agg.last_payment_id
            $whereStr
            ORDER BY i.due_date ASC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $installments = $stmt->fetchAll();

        $totalPages = (int) ceil($total / $pag['limit']);

        // Özet (aktif döneme göre — kısmi ödemelerin ödenen kısmı ödenene, kalanı bekleyene dahil)
        $summaryStmt = $db->prepare("
            SELECT
                COALESCE(SUM(CASE
                    WHEN i.status IN ('pending', 'partial')
                    THEN GREATEST(0, i.amount - COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0))
                    ELSE 0
                END), 0) AS pending,
                COALESCE(SUM(CASE
                    WHEN i.status = 'overdue'
                    THEN GREATEST(0, i.amount - COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0))
                    ELSE 0
                END), 0) AS overdue,
                COALESCE(SUM(CASE
                    WHEN i.status = 'paid'
                    THEN COALESCE(p_agg.total_paid_via_payments, NULLIF(i.paid_amount, 0), i.amount)
                    WHEN i.status IN ('partial', 'overdue', 'pending')
                    THEN COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0)
                    ELSE 0
                END), 0) AS paid,
                COUNT(CASE WHEN i.status = 'overdue' THEN 1 END) AS overdue_count,
                COUNT(CASE WHEN i.status = 'partial' THEN 1 END) AS partial_count
            FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            LEFT JOIN (
                SELECT installment_id, SUM(amount_paid) AS total_paid_via_payments
                FROM payments
                GROUP BY installment_id
            ) p_agg ON p_agg.installment_id = i.id
            WHERE (:tid IS NULL OR ct.term_id = :tid2)
        ");
        $summaryStmt->execute([':tid' => $termId, ':tid2' => $termId]);
        $summary = $summaryStmt->fetch();

        $this->view('finance/installments/index', [
            'page_title'   => 'Taksitler',
            'installments' => $installments,
            'total'        => $total,
            'totalPages'   => $totalPages,
            'page'         => $pag['page'],
            'search'       => $search,
            'status'       => $status,
            'month'        => $month,
            'summary'      => $summary,
        ]);
    }
}
