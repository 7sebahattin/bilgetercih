<?php
/**
 * SalaryController — Maaş Yönetimi
 *
 * Routes:
 *   GET /panel/maaslar → index()
 */
class SalaryController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('salaries_read');
        $db = Database::getInstance()->getConnection();

        $month  = $this->query('ay', date('Y-m'));
        $search = trim($this->query('ara', ''));

        $where = ["ss.month = :month"];
        $binds = [':month' => $month];

        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $stmt = $db->prepare("
            SELECT ss.*, u.first_name, u.last_name, r.label AS role_label
            FROM staff_salaries ss
            JOIN users u ON u.id = ss.user_id
            JOIN roles r ON r.id = u.role_id
            $whereStr
            ORDER BY u.first_name
        ");
        $stmt->execute($binds);
        $salaries = $stmt->fetchAll();

        $summary = $db->prepare("
            SELECT
                SUM(net_salary) AS toplam_net,
                SUM(CASE WHEN paid=1 THEN net_salary ELSE 0 END) AS odenen,
                SUM(CASE WHEN paid=0 THEN net_salary ELSE 0 END) AS bekleyen,
                COUNT(*) AS personel_sayisi
            FROM staff_salaries
            WHERE month = :month
        ");
        $summary->execute([':month' => $month]);
        $summary = $summary->fetch();

        // Personel listesi (yeni maaş eklerken)
        $staff = $db->query("
            SELECT u.id, u.first_name, u.last_name, r.label AS role_label
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.role_id IN (3,4,5,6) AND u.status = 'active'
            ORDER BY u.first_name
        ")->fetchAll();

        $this->view('finance/salaries/index', [
            'page_title' => 'Maaşlar',
            'salaries'   => $salaries,
            'summary'    => $summary,
            'staff'      => $staff,
            'month'      => $month,
            'search'     => $search,
            'canCreate'  => Auth::can('salaries_create'),
        ]);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('salaries_create');
        CSRF::verifyOrFail();

        $db         = Database::getInstance()->getConnection();
        $userId     = (int) ($_POST['user_id'] ?? 0);
        $month      = trim($_POST['month'] ?? '');
        $base       = (float) str_replace(',', '.', $_POST['base_salary'] ?? 0);
        $bonus      = (float) str_replace(',', '.', $_POST['bonus'] ?? 0);
        $deduction  = (float) str_replace(',', '.', $_POST['deduction'] ?? 0);
        $net        = $base + $bonus - $deduction;
        $paid       = !empty($_POST['paid']) ? 1 : 0;
        $paidDate   = $paid ? (trim($_POST['paid_date'] ?? '') ?: date('Y-m-d')) : null;
        $notes      = trim($_POST['notes'] ?? '') ?: null;

        if (!$userId || !$month || $base <= 0) {
            $this->flash('error', 'Personel, dönem ve baz maaş zorunludur.');
            $this->redirect('/panel/maaslar?ay=' . $month);
        }

        try {
            $oldStmt = $db->prepare("
                SELECT id, base_salary, bonus, deduction, net_salary, paid, paid_date, notes
                FROM staff_salaries
                WHERE user_id = ? AND month = ?
                LIMIT 1
            ");
            $oldStmt->execute([$userId, $month]);
            $oldSalary = $oldStmt->fetch() ?: null;

            $db->prepare("
                INSERT INTO staff_salaries
                    (user_id, month, base_salary, bonus, deduction, net_salary,
                     paid, paid_date, paid_by, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    base_salary=VALUES(base_salary), bonus=VALUES(bonus),
                    deduction=VALUES(deduction),    net_salary=VALUES(net_salary),
                    paid=VALUES(paid),              paid_date=VALUES(paid_date),
                    paid_by=VALUES(paid_by),        notes=VALUES(notes)
            ")->execute([
                $userId, $month, $base, $bonus, $deduction, $net,
                $paid, $paidDate, Auth::id(), $notes,
            ]);
            $salaryId = $oldSalary ? (int) $oldSalary['id'] : (int) $db->lastInsertId();

            if (class_exists('AuditService')) {
                AuditService::log(
                    $oldSalary ? 'SALARY_UPDATE' : 'SALARY_CREATE',
                    'salaries',
                    'staff_salary',
                    $salaryId ?: null,
                    $oldSalary,
                    [
                        'user_id'     => $userId,
                        'month'       => $month,
                        'base_salary' => $base,
                        'bonus'       => $bonus,
                        'deduction'   => $deduction,
                        'net_salary'  => $net,
                        'paid'        => $paid,
                        'paid_date'   => $paidDate,
                        'notes'       => $notes,
                    ]
                );
            }

            $this->flash('success', 'Maaş kaydı oluşturuldu.');
        } catch (\Exception $e) {
            $this->flash('error', 'Hata: ' . $e->getMessage());
        }

        $this->redirect('/panel/maaslar?ay=' . $month);
    }
}
