<?php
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
                   p.amount_paid, p.payment_date, p.payment_method
            FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            JOIN users u ON u.id = i.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
            LEFT JOIN payments p ON p.installment_id = i.id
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

        // Özet (aktif döneme göre)
        $summaryStmt = $db->prepare("
            SELECT
                SUM(CASE WHEN i.status='pending'  THEN i.amount ELSE 0 END) AS pending,
                SUM(CASE WHEN i.status='overdue'  THEN i.amount ELSE 0 END) AS overdue,
                SUM(CASE WHEN i.status='paid'     THEN i.amount ELSE 0 END) AS paid,
                COUNT(CASE WHEN i.status='overdue' THEN 1 END)              AS overdue_count
            FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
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
