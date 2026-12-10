<?php
/**
 * SalaryController — Maaş Yönetimi
 *
 * Routes:
 *   GET  /panel/maaslar           → index()
 *   POST /panel/maas/kaydet       → store()
 *   POST /panel/maas/{id}/ode     → markPaid()
 *   POST /panel/maas/{id}/guncelle → update()
 *   POST /panel/maas/{id}/sil     → destroy()
 */
class SalaryController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('salaries_read');
        $db = Database::getInstance()->getConnection();

        // Varsayılan ay: bugün seçili dönemin içindeyse bugünün ayı; değilse dönemin en yakın ayı
        $defaultMonth = date('Y-m');
        if ($range = TermController::dateRange()) {
            $startM = substr($range[0], 0, 7);
            $endM   = substr($range[1], 0, 7);
            if ($defaultMonth > $endM)   $defaultMonth = $endM;
            if ($defaultMonth < $startM) $defaultMonth = $startM;
        }
        $month  = $this->query('ay', $defaultMonth);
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
        // Rol adına göre (sabit ID yok): kurucu, muhasebe, rehberlik, öğretmen ve özel personel rolleri.
        // Özel öğrenci/veli ailesindeki roller hariç tutulur (base_role kolonu migrasyonla gelir).
        $baseFilter = '';
        try {
            if ($db->query("SHOW COLUMNS FROM roles LIKE 'base_role'")->fetch()) {
                $baseFilter = " AND (r.base_role IS NULL OR r.base_role NOT IN ('ogrenci','veli'))";
            }
        } catch (\Throwable $e) { /* kolon yoksa filtre uygulanmaz */ }
        $staff = $db->query("
            SELECT u.id, u.first_name, u.last_name, r.label AS role_label
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.name NOT IN ('admin','yonetici','ogrenci','veli') AND u.status = 'active'{$baseFilter}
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
            'canUpdate'  => Auth::can('salaries_update'),
            'canDelete'  => Auth::can('salaries_delete'),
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

        $this->redirect('/panel/maaslar?ay=' . urlencode($month));
    }

    public function markPaid(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('salaries_update');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM staff_salaries WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $salary = $stmt->fetch();

        if (!$salary) {
            $this->flash('error', 'Maaş kaydı bulunamadı.');
            $this->redirect('/panel/maaslar');
        }

        $month = (string) ($salary['month'] ?? date('Y-m'));
        if (!empty($salary['paid'])) {
            $this->flash('warning', 'Bu maaş kaydı zaten ödendi olarak işaretli.');
            $this->redirect('/panel/maaslar?ay=' . urlencode($month));
        }

        $paidDateRaw = trim((string) ($_POST['paid_date'] ?? ''));
        $paidDate    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidDateRaw) ? $paidDateRaw : date('Y-m-d');

        try {
            $db->prepare("UPDATE staff_salaries SET paid = 1, paid_date = ?, paid_by = ? WHERE id = ?")
               ->execute([$paidDate, Auth::id(), $id]);

            if (class_exists('AuditService')) {
                AuditService::log(
                    'SALARY_MARK_PAID',
                    'salaries',
                    'staff_salary',
                    $id,
                    [
                        'user_id'   => (int) $salary['user_id'],
                        'month'     => $month,
                        'paid'      => (int) $salary['paid'],
                        'paid_date' => $salary['paid_date'],
                    ],
                    [
                        'user_id'    => (int) $salary['user_id'],
                        'month'      => $month,
                        'net_salary' => (float) $salary['net_salary'],
                        'paid'       => 1,
                        'paid_date'  => $paidDate,
                        'paid_by'    => Auth::id(),
                    ]
                );
            }

            $this->flash('success', 'Maaş ödendi olarak işaretlendi.');
        } catch (\Exception $e) {
            $this->flash('error', 'Maaş güncellenemedi: ' . $e->getMessage());
        }

        $this->redirect('/panel/maaslar?ay=' . urlencode($month));
    }

    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('salaries_update');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM staff_salaries WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $salary = $stmt->fetch();

        if (!$salary) {
            $this->flash('error', 'Maaş kaydı bulunamadı.');
            $this->redirect('/panel/maaslar');
        }

        $oldMonth  = (string) ($salary['month'] ?? date('Y-m'));
        $month     = trim((string) ($_POST['month'] ?? $oldMonth));
        $base      = round((float) str_replace(',', '.', (string) ($_POST['base_salary'] ?? 0)), 2);
        $bonus     = round((float) str_replace(',', '.', (string) ($_POST['bonus'] ?? 0)), 2);
        $deduction = round((float) str_replace(',', '.', (string) ($_POST['deduction'] ?? 0)), 2);
        $net       = round($base + $bonus - $deduction, 2);
        $paid      = !empty($_POST['paid']) ? 1 : 0;
        $paidDateIn = trim((string) ($_POST['paid_date'] ?? ''));
        $paidDate  = $paid
            ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidDateIn) ? $paidDateIn : ($salary['paid_date'] ?: date('Y-m-d')))
            : null;
        $paidBy    = $paid ? ($salary['paid_by'] ?: Auth::id()) : null;
        $notes     = trim((string) ($_POST['notes'] ?? '')) ?: null;

        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $this->flash('error', 'Geçerli bir dönem (YYYY-AA) giriniz.');
            $this->redirect('/panel/maaslar?ay=' . urlencode($oldMonth));
        }
        if ($base <= 0 || $bonus < 0 || $deduction < 0 || $net < 0) {
            $this->flash('error', 'Maaş tutarları geçersiz (baz maaş > 0, prim/kesinti/net >= 0 olmalıdır).');
            $this->redirect('/panel/maaslar?ay=' . urlencode($oldMonth));
        }

        try {
            $db->prepare("
                UPDATE staff_salaries
                SET month = ?, base_salary = ?, bonus = ?, deduction = ?, net_salary = ?,
                    paid = ?, paid_date = ?, paid_by = ?, notes = ?
                WHERE id = ?
            ")->execute([
                $month, $base, $bonus, $deduction, $net,
                $paid, $paidDate, $paidBy, $notes, $id,
            ]);

            if (class_exists('AuditService')) {
                AuditService::log(
                    'SALARY_UPDATE',
                    'salaries',
                    'staff_salary',
                    $id,
                    [
                        'user_id'     => (int) $salary['user_id'],
                        'month'       => $oldMonth,
                        'base_salary' => (float) $salary['base_salary'],
                        'bonus'       => (float) $salary['bonus'],
                        'deduction'   => (float) $salary['deduction'],
                        'net_salary'  => (float) $salary['net_salary'],
                        'paid'        => (int) $salary['paid'],
                        'paid_date'   => $salary['paid_date'],
                        'notes'       => $salary['notes'],
                    ],
                    [
                        'user_id'     => (int) $salary['user_id'],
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

            $this->flash('success', 'Maaş kaydı güncellendi.');
        } catch (\Exception $e) {
            $this->flash('error', 'Maaş güncellenemedi: ' . $e->getMessage());
            $month = $oldMonth;
        }

        $this->redirect('/panel/maaslar?ay=' . urlencode($month));
    }

    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('salaries_delete');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM staff_salaries WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $salary = $stmt->fetch();

        if (!$salary) {
            $this->flash('error', 'Maaş kaydı bulunamadı.');
            $this->redirect('/panel/maaslar');
        }

        $month = (string) ($salary['month'] ?? date('Y-m'));

        try {
            $db->prepare("DELETE FROM staff_salaries WHERE id = ?")->execute([$id]);

            if (class_exists('AuditService')) {
                AuditService::log(
                    'SALARY_DELETE',
                    'salaries',
                    'staff_salary',
                    $id,
                    [
                        'user_id'     => (int) $salary['user_id'],
                        'month'       => $month,
                        'base_salary' => (float) $salary['base_salary'],
                        'bonus'       => (float) $salary['bonus'],
                        'deduction'   => (float) $salary['deduction'],
                        'net_salary'  => (float) $salary['net_salary'],
                        'paid'        => (int) $salary['paid'],
                        'paid_date'   => $salary['paid_date'],
                        'notes'       => $salary['notes'],
                    ],
                    ['deleted' => true]
                );
            }

            $this->flash('success', 'Maaş kaydı silindi.');
        } catch (\Exception $e) {
            $this->flash('error', 'Maaş silinemedi: ' . $e->getMessage());
        }

        $this->redirect('/panel/maaslar?ay=' . urlencode($month));
    }
}
