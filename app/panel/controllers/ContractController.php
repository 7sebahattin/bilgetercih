<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/FinanceHelper.php';

/**
 * ContractController — Sözleşme Yönetimi
 *
 * Routes:
 *   GET  /panel/sozlesmeler          → index()
 *   GET  /panel/sozlesme/yeni/{id}   → create()   id = student_id
 *   POST /panel/sozlesme/kaydet      → store()
 *   GET  /panel/sozlesme/{id}        → show()
 */
class ContractController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_read');
        $db  = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);
        $pag = $this->paginate(25);

        $search = trim($this->query('ara', ''));
        $status = $this->query('durum', 'active');
        $termId = TermController::activeTermId();

        $where = [];
        $binds = [];

        if ($termId) {
            $where[] = 'c.term_id = :term_id';
            $binds[':term_id'] = $termId;
        }

        if ($status !== 'all') {
            $where[] = 'c.status = :status';
            $binds[':status'] = $status;
        }
        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR sp.student_number LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("
            SELECT COUNT(*) FROM contracts c
            JOIN users u ON u.id = c.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = c.student_id
            $whereStr
        ");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT c.*,
                   u.first_name, u.last_name,
                   sp.student_number,
                   cl.name AS class_name,
                   (SELECT SUM(p.amount_paid)
                    FROM payments p
                    JOIN installments i ON i.id = p.installment_id
                    WHERE i.contract_id = c.id) AS total_paid
            FROM contracts c
            JOIN users u ON u.id = c.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = c.student_id
            LEFT JOIN classes cl ON cl.id = c.class_id
            $whereStr
            ORDER BY c.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $contracts = $stmt->fetchAll();

        $totalPages = (int) ceil($total / $pag['limit']);

        // Özet (aktif döneme göre)
        $summaryStmt = $db->prepare("
            SELECT
                SUM(net_amount) AS toplam,
                SUM(CASE WHEN status='active' THEN net_amount ELSE 0 END) AS aktif,
                COUNT(CASE WHEN status='active' THEN 1 END) AS aktif_adet
            FROM contracts
            WHERE (:tid IS NULL OR term_id = :tid2)
        ");
        $summaryStmt->execute([':tid' => $termId, ':tid2' => $termId]);
        $summary = $summaryStmt->fetch();

        $this->view('finance/contracts/index', [
            'page_title'  => 'Sözleşmeler',
            'contracts'   => $contracts,
            'total'       => $total,
            'totalPages'  => $totalPages,
            'page'        => $pag['page'],
            'search'      => $search,
            'status'      => $status,
            'summary'     => $summary,
            'canCreate'   => Auth::can('finance_create'),
        ]);
    }

    public function create(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_create');
        $studentId = (int) ($params['id'] ?? 0);
        $db        = Database::getInstance()->getConnection();

        $studentStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, sp.student_number,
                   ce.class_id, cl.name AS class_name
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE u.id = ? AND u.role_id = 7 LIMIT 1
        ");
        $studentStmt->execute([$studentId]);
        $student = $studentStmt->fetch();
        if (!$student) {
            $this->redirect('/panel/sozlesmeler');
        }

        $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll();

        $this->view('finance/contracts/form', [
            'page_title' => 'Yeni Sözleşme',
            'student'    => $student,
            'classes'    => $classes,
            'errors'     => $_SESSION['form_errors'] ?? [],
            'old'        => $_SESSION['form_old'] ?? [],
        ]);
        unset($_SESSION['form_errors'], $_SESSION['form_old']);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_create');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();

        $studentId      = (int) ($_POST['student_id'] ?? 0);
        $totalAmount    = (float) str_replace(',', '.', $_POST['total_amount'] ?? 0);
        $discountAmount = (float) str_replace(',', '.', $_POST['discount_amount'] ?? 0);
        $netAmount      = $totalAmount - $discountAmount;
        $installCount   = max(1, (int) ($_POST['installment_count'] ?? 1));
        $startDate      = trim($_POST['start_date'] ?? '');
        $classId        = (int) ($_POST['class_id'] ?? 0) ?: null;

        $errors = [];
        if (!$studentId)   $errors['student_id']   = 'Öğrenci seçilmedi.';
        if ($totalAmount <= 0) $errors['total_amount'] = 'Toplam tutar geçersiz.';
        if ($discountAmount < 0) {
            $errors['discount_amount'] = 'İndirim tutarı negatif olamaz.';
            $errors['general'] = 'İndirim tutarı negatif olamaz.';
        } elseif ($discountAmount > $totalAmount) {
            $errors['discount_amount'] = 'İndirim tutarı toplam tutardan büyük olamaz.';
            $errors['general'] = 'İndirim tutarı toplam tutardan büyük olamaz.';
        }
        if (!$startDate)   $errors['start_date']   = 'Başlangıç tarihi zorunludur.';

        if ($errors) {
            $_SESSION['form_errors'] = $errors;
            $_SESSION['form_old']    = $_POST;
            $this->redirect("/panel/sozlesme/yeni/$studentId");
        }

        $db->beginTransaction();
        try {
            $db->prepare("
                INSERT INTO contracts
                    (student_id, class_id, term_id, total_amount, discount_amount, net_amount,
                     installment_count, start_date, end_date, notes, created_by, created_at)
                VALUES
                    (:sid, :cid, :tid, :total, :disc, :net,
                     :cnt, :sdate, :edate, :notes, :by, NOW())
            ")->execute([
                ':sid'   => $studentId,
                ':cid'   => $classId,
                ':tid'   => TermController::activeTermId(),
                ':total' => $totalAmount,
                ':disc'  => $discountAmount,
                ':net'   => $netAmount,
                ':cnt'   => $installCount,
                ':sdate' => $startDate,
                ':edate' => trim($_POST['end_date'] ?? '') ?: null,
                ':notes' => trim($_POST['notes'] ?? '') ?: null,
                ':by'    => Auth::id(),
            ]);
            $contractId = (int) $db->lastInsertId();

            // Taksit planını otomatik oluştur
            $this->createInstallments($db, $contractId, $studentId, $netAmount, $installCount, $startDate);

            $db->commit();

            if (class_exists('AuditService')) {
                AuditService::log(
                    'CONTRACT_CREATE',
                    'finance',
                    'contract',
                    $contractId ?: null,
                    null,
                    [
                        'student_id'        => $studentId,
                        'class_id'          => $classId,
                        'term_id'           => TermController::activeTermId(),
                        'total_amount'      => $totalAmount,
                        'discount_amount'   => $discountAmount,
                        'net_amount'        => $netAmount,
                        'installment_count' => $installCount,
                        'start_date'        => $startDate,
                    ]
                );
            }

            $this->flash('success', "Sözleşme oluşturuldu. $installCount taksit planı hazırlandı.");
            $this->redirect("/panel/sozlesme/$contractId");

        } catch (\Exception $e) {
            $db->rollBack();
            $_SESSION['form_errors'] = ['general' => 'Hata: ' . $e->getMessage()];
            $_SESSION['form_old']    = $_POST;
            $this->redirect("/panel/sozlesme/yeni/$studentId");
        }
    }

    public function show(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'ortak']);
        Auth::requirePermission('finance_read');
        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);

        $stmt = $db->prepare("
            SELECT c.*,
                   u.first_name, u.last_name, u.phone,
                   sp.student_number,
                   cl.name AS class_name,
                   cb.first_name AS cb_first, cb.last_name AS cb_last
            FROM contracts c
            JOIN users u ON u.id = c.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = c.student_id
            LEFT JOIN classes cl ON cl.id = c.class_id
            LEFT JOIN users cb ON cb.id = c.created_by
            WHERE c.id = ? LIMIT 1
        ");
        $stmt->execute([$id]);
        $contract = $stmt->fetch();
        if (!$contract) {
            $this->redirect('/panel/sozlesmeler');
        }

        $installStmt = $db->prepare("
            SELECT i.*,
                   p_agg.total_paid_via_payments,
                   p_agg.payment_count,
                   p_agg.last_payment_id AS payment_id,
                   p.amount_paid,
                   COALESCE(p_agg.last_payment_date, i.payment_date) AS payment_date,
                   COALESCE(p.payment_method, i.payment_method) AS payment_method,
                   p.receipt_no AS payment_receipt_no,
                   COALESCE(p.receipt_number, p.receipt_no, i.receipt_no) AS receipt_no,
                   p.notes AS payment_notes,
                   pcb.first_name AS p_collector_first, pcb.last_name AS p_collector_last
            FROM installments i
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
            LEFT JOIN users pcb ON pcb.id = p.collected_by
            WHERE i.contract_id = ?
            ORDER BY i.installment_no
        ");
        $installStmt->execute([$id]);
        $installments = $installStmt->fetchAll();

        $totalPaid    = 0.0;
        $totalPending = 0.0;
        foreach ($installments as &$inst) {
            if ($inst['status'] === 'cancelled') {
                $inst['paid_amount']      = (float) ($inst['total_paid_via_payments'] ?? $inst['paid_amount'] ?? 0);
                $inst['remaining_amount'] = 0.0;
                continue;
            }
            $instPaid = $inst['total_paid_via_payments'] !== null
                ? (float) $inst['total_paid_via_payments']
                : ($inst['status'] === 'paid'
                    ? (float) (($inst['paid_amount'] ?? 0) > 0 ? $inst['paid_amount'] : $inst['amount'])
                    : (float) ($inst['paid_amount'] ?? 0));
            $instRemaining = $inst['status'] === 'paid'
                ? 0.0
                : max(0.0, (float) $inst['amount'] - $instPaid);

            $inst['paid_amount']      = $instPaid;
            $inst['remaining_amount'] = $instRemaining;

            $totalPaid    += $instPaid;
            $totalPending += $instRemaining;
        }
        unset($inst);

        $this->view('finance/contracts/show', [
            'page_title'    => 'Sözleşme #' . $id,
            'contract'      => $contract,
            'installments'  => $installments,
            'totalPaid'     => $totalPaid,
            'totalPending'  => $totalPending,
            'canCreate'     => Auth::can('finance_create'),
            'canUpdate'     => Auth::can('finance_update'),
            'canDelete'     => Auth::can('finance_delete'),
            'canPrint'      => Auth::can('finance_print'),
        ]);
    }

    // ── Taksit planı üret: aylık eşit taksitler ──────────────────────
    private function createInstallments(\PDO $db, int $contractId, int $studentId,
                                        float $netAmount, int $count, string $startDate): void
    {
        $perInstall = round($netAmount / $count, 2);
        $remainder  = round($netAmount - ($perInstall * ($count - 1)), 2);

        for ($i = 1; $i <= $count; $i++) {
            $dueDate = date('Y-m-d', strtotime("$startDate +$i month"));
            $amount  = ($i === $count) ? $remainder : $perInstall;
            $db->prepare("
                INSERT INTO installments (contract_id, student_id, installment_no, due_date, amount, paid_amount, remaining_amount, status)
                VALUES (?, ?, ?, ?, ?, 0, ?, 'pending')
            ")->execute([$contractId, $studentId, $i, $dueDate, $amount, $amount]);
        }
    }
}
