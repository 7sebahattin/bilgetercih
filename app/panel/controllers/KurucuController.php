<?php
/**
 * KurucuController — Kurucu / Ortak KPI Kokpiti (Ortak ve Kurucu tek roldür: `kurucu`)
 *
 * Routes:
 *   GET /panel/kurucu                → index()       KPI Kokpiti
 *   GET /panel/kurucu/gelir-gider    → financials()  Gelir / Gider / Maaş & Alacak Yaşlandırma
 *   GET /panel/kurucu/istatistikler  → statistics()  Şube Doluluk, Öğretmen Yükü, Devam, Sınav & Bursluluk
 *
 * Tüm SQL sorguları bu controller içinde izole edilmiştir (view'larda sıfır DB sorgusu).
 */

$__kurucuAppRoot = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3);
if (!class_exists('FinanceHelper', false) && file_exists($__kurucuAppRoot . '/core/FinanceHelper.php')) {
    require_once $__kurucuAppRoot . '/core/FinanceHelper.php';
}
if (!class_exists('TermController', false) && file_exists($__kurucuAppRoot . '/app/panel/controllers/TermController.php')) {
    require_once $__kurucuAppRoot . '/app/panel/controllers/TermController.php';
}
if (!class_exists('BurslulukDatabase', false) && file_exists($__kurucuAppRoot . '/core/BurslulukDatabase.php')) {
    require_once $__kurucuAppRoot . '/core/BurslulukDatabase.php';
}
unset($__kurucuAppRoot);

class KurucuController extends PanelController
{
    private const ALLOWED_ROLES = ['admin', 'kurucu', 'yonetici', 'muhasebe'];

    private const MONTH_LABELS_TR = [
        '01' => 'Oca',
        '02' => 'Şub',
        '03' => 'Mar',
        '04' => 'Nis',
        '05' => 'May',
        '06' => 'Haz',
        '07' => 'Tem',
        '08' => 'Ağu',
        '09' => 'Eyl',
        '10' => 'Eki',
        '11' => 'Kas',
        '12' => 'Ara',
    ];

    /** @var array<string, bool> */
    private static array $colCache = [];

    /** Eski /panel/ortak* adreslerini (yer imi / PWA) yeni /panel/kurucu* adreslerine yönlendirir. */
    public function legacyRedirect(array $params = []): void
    {
        $url = trim((string) ($_GET['url'] ?? ''), '/');
        $new = preg_replace('#^ortak#', 'kurucu', $url);
        $this->redirect('/panel/' . ($new !== '' ? $new : 'kurucu'), 301);
    }

    /** Kasa Defteri açıkken muhasebeci geçmiş gelir toplamlarını görmez (v78 kuralı; v85'de bu ekranlara da uygulanır). */
    private function denyLedgerLimited(\PDO $db): void
    {
        if (CashLedger::limited($db)) {
            $this->flash('error', 'Kasa defteri açıkken geçmiş gelir toplamlarını yalnız yönetici ve kurucu görür.');
            $this->redirect('/panel/muhasebe');
        }
    }

    // ================================================================
    // 1. KOKPİT (/panel/kurucu)
    // ================================================================
    public function index(array $params = []): void
    {
        Auth::requireRole(self::ALLOWED_ROLES);
        Auth::requirePermission('finance_read');
        $db = Database::getInstance()->getConnection();
        $this->denyLedgerLimited($db);
        FinanceHelper::syncOverdueInstallments($db);

        $scope     = $this->resolveTermScope($db);
        $kpi       = $this->fetchFinancialKpis($db, $scope);
        $aging     = $this->fetchOverdueAging($db, $scope);
        $occupancy = $this->fetchBranchOccupancy($db, $scope);
        $bursluluk = $this->fetchBurslulukFunnel(false);
        $monthly   = $this->fetchMonthlyCashflow($db, $scope, 6);

        $this->view('kurucu/dashboard', [
            'page_title' => 'Kurucu Kokpiti',
            'activeTab'  => 'dashboard',
            'scope'      => $scope,
            'kpi'        => $kpi,
            'aging'      => $aging,
            'occupancy'  => $occupancy,
            'bursluluk'  => $bursluluk,
            'monthly'    => $monthly,
        ]);
    }

    // ================================================================
    // 2. GELİR / GİDER DETAYI (/panel/kurucu/gelir-gider)
    // ================================================================
    public function financials(array $params = []): void
    {
        Auth::requireRole(self::ALLOWED_ROLES);
        Auth::requirePermission('finance_read');
        $db = Database::getInstance()->getConnection();
        $this->denyLedgerLimited($db);
        FinanceHelper::syncOverdueInstallments($db);

        $scope             = $this->resolveTermScope($db);
        $kpi               = $this->fetchFinancialKpis($db, $scope);
        $monthly           = $this->fetchMonthlyCashflow($db, $scope, 12);
        $expenseByCategory = $this->fetchExpenseByCategory($db, $scope);
        $aging             = $this->fetchOverdueAging($db, $scope);
        $recentPayments    = $this->fetchRecentPayments($db, $scope, 20);
        $recentExpenses    = $this->fetchRecentExpenses($db, $scope, 20);
        $recentSalaries    = $this->fetchRecentSalaries($db, $scope, 20);

        $this->view('kurucu/financials', [
            'page_title'        => 'Gelir / Gider Detayı',
            'activeTab'         => 'financials',
            'scope'             => $scope,
            'kpi'               => $kpi,
            'monthly'           => $monthly,
            'expenseByCategory' => $expenseByCategory,
            'aging'             => $aging,
            'recentPayments'    => $recentPayments,
            'recentExpenses'    => $recentExpenses,
            'recentSalaries'    => $recentSalaries,
        ]);
    }

    // ================================================================
    // 3. İSTATİSTİKLER (/panel/kurucu/istatistikler)
    // ================================================================
    public function statistics(array $params = []): void
    {
        Auth::requireRole(self::ALLOWED_ROLES);
        Auth::requirePermission('reports_read');
        $db = Database::getInstance()->getConnection();
        FinanceHelper::syncOverdueInstallments($db);

        $scope             = $this->resolveTermScope($db);
        $kpi               = $this->fetchFinancialKpis($db, $scope);
        $occupancy         = $this->fetchBranchOccupancy($db, $scope);
        $teacherWorkload   = $this->fetchTeacherWorkload($db, $scope);
        $attendanceData    = $this->fetchAttendanceAnalytics($db, $scope);
        $enrollTrend       = $this->fetchEnrollTrend($db, $scope);
        $examStats         = $this->fetchExamStats($db, $scope);
        $bursluluk         = $this->fetchBurslulukFunnel(true);

        $this->view('kurucu/statistics', [
            'page_title'        => 'İstatistikler ve Akademik Analiz',
            'activeTab'         => 'statistics',
            'showFinance'       => Auth::can('finance_read') && !CashLedger::limited($db),
            'scope'             => $scope,
            'kpi'               => $kpi,
            'occupancy'         => $occupancy,
            'teacherWorkload'   => $teacherWorkload,
            'monthlyAttendance' => $attendanceData['monthly'],
            'attSummary'        => $attendanceData['summary'],
            'enrollTrend'       => $enrollTrend,
            'examStats'         => $examStats,
            'bursluluk'         => $bursluluk,
        ]);
    }

    // ================================================================
    // YARDIMCI — ŞEMA & DÖNEM KAPSAMI
    // ================================================================

    private function hasColumn(\PDO $db, string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (array_key_exists($key, self::$colCache)) {
            return self::$colCache[$key];
        }
        try {
            $stmt = $db->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
            $stmt->execute([$column]);
            self::$colCache[$key] = (bool) $stmt->fetch();
        } catch (\Throwable $e) {
            self::$colCache[$key] = false;
        }
        return self::$colCache[$key];
    }

    private function formatMonthLabel(string $ym): string
    {
        if (preg_match('/^(\d{4})-(\d{2})/', $ym, $m)) {
            $mon = self::MONTH_LABELS_TR[$m[2]] ?? $m[2];
            return $mon . ' ' . substr($m[1], 2);
        }
        return $ym;
    }

    private function resolveTermScope(\PDO $db): array
    {
        $rawDonem = strtolower(trim((string) $this->query('donem', 'aktif')));
        $donem    = ($rawDonem === 'tumu') ? 'tumu' : 'aktif';

        $activeTerm = null;
        try {
            if (class_exists('TermController')) {
                $activeTerm = TermController::activeTerm();
            }
        } catch (\Throwable $e) {
            $activeTerm = null;
        }

        $isFiltered   = ($donem === 'aktif' && !empty($activeTerm['id']));
        $termId       = $isFiltered ? (int) $activeTerm['id'] : 0;
        $termName     = !empty($activeTerm['name']) ? (string) $activeTerm['name'] : '';
        $termStart    = $isFiltered && !empty($activeTerm['start_date']) ? (string) $activeTerm['start_date'] : null;
        $termEnd      = $isFiltered && !empty($activeTerm['end_date']) ? (string) $activeTerm['end_date'] : null;
        $academicYear = null;

        if ($termName !== '' && preg_match('/(\d{4}-\d{4})/', $termName, $m)) {
            $academicYear = $m[1];
        }

        $dateRangeText = '';
        if ($isFiltered && $termStart && $termEnd) {
            $dateRangeText = date('d.m.Y', strtotime($termStart)) . ' – ' . date('d.m.Y', strtotime($termEnd));
        }

        return [
            'donem'          => $donem,
            'isFiltered'     => $isFiltered,
            'hasActiveTerm'  => !empty($activeTerm['id']),
            'activeTerm'     => $activeTerm,
            'termId'         => $termId,
            'termName'       => $termName,
            'termStart'      => $termStart,
            'termEnd'        => $termEnd,
            'academicYear'   => $academicYear,
            'label'          => $isFiltered ? ($termName !== '' ? $termName : 'Aktif Dönem') : 'Tüm Dönemler',
            'dateRangeText'  => $dateRangeText,
            'querySuffix'    => '?donem=' . $donem,
        ];
    }

    // ================================================================
    // YARDIMCI — FİNANSAL KPI'LAR
    // ================================================================

    private function fetchFinancialKpis(\PDO $db, array $scope): array
    {
        $isFiltered         = $scope['isFiltered'];
        $termId             = $scope['termId'];
        $termStart          = $scope['termStart'];
        $termEnd            = $scope['termEnd'];
        $hasContractTermId  = $this->hasColumn($db, 'contracts', 'term_id');
        $hasExpenseDeleted  = $this->hasColumn($db, 'expenses', 'deleted_at');
        $expenseSoftCond    = $hasExpenseDeleted ? 'deleted_at IS NULL' : '1=1';

        // 1. Toplam Sözleşme Net Tutarı & Aktif Sözleşme Adedi
        $contractNetTotal = 0.0;
        $activeContracts  = 0;
        try {
            if ($isFiltered && $hasContractTermId) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(CASE WHEN status != 'cancelled' THEN net_amount ELSE 0 END), 0) AS net_total,
                           COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_cnt
                    FROM contracts
                    WHERE term_id = ?
                ");
                $stmt->execute([$termId]);
            } elseif ($isFiltered && $termStart && $termEnd) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(CASE WHEN status != 'cancelled' THEN net_amount ELSE 0 END), 0) AS net_total,
                           COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_cnt
                    FROM contracts
                    WHERE COALESCE(start_date, DATE(created_at)) BETWEEN ? AND ?
                ");
                $stmt->execute([$termStart, $termEnd]);
            } else {
                $stmt = $db->query("
                    SELECT COALESCE(SUM(CASE WHEN status != 'cancelled' THEN net_amount ELSE 0 END), 0) AS net_total,
                           COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_cnt
                    FROM contracts
                ");
            }
            $row = $stmt->fetch();
            if ($row) {
                $contractNetTotal = (float) ($row['net_total'] ?? 0);
                $activeContracts  = (int) ($row['active_cnt'] ?? 0);
            }
        } catch (\Throwable $e) {
            try {
                $contractNetTotal = (float) $db->query("SELECT COALESCE(SUM(net_amount), 0) FROM contracts WHERE status != 'cancelled'")->fetchColumn();
                $activeContracts  = (int) $db->query("SELECT COUNT(*) FROM contracts WHERE status = 'active'")->fetchColumn();
            } catch (\Throwable $ignored) {
            }
        }

        // 2. Tahsil Edilen Gelir (v27: Finans v2 ödemeleri taksite bağlı olmayabilir; iptaller ve geri ödemeler düşülür)
        $totalIncome = 0.0;
        $pq = FinanceCash::paySql($db, 'p');
        try {
            if ($isFiltered && $hasContractTermId) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(p.amount_paid), 0)
                    FROM payments p
                    {$pq['join']}
                    JOIN contracts c ON c.id = {$pq['contract']}
                    WHERE c.term_id = ? AND {$pq['active']}
                ");
                $stmt->execute([$termId]);
                $totalIncome = (float) $stmt->fetchColumn() - FinanceCash::refundTotal($db, null, null, (int) $termId);
            } elseif ($isFiltered && $termStart && $termEnd) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(p.amount_paid), 0)
                    FROM payments p
                    {$pq['join']}
                    WHERE p.payment_date BETWEEN ? AND ? AND {$pq['active']}
                ");
                $stmt->execute([$termStart, $termEnd]);
                $totalIncome = (float) $stmt->fetchColumn() - FinanceCash::refundTotal($db, $termStart, $termEnd);
            } else {
                $totalIncome = (float) $db->query("SELECT COALESCE(SUM(p.amount_paid), 0) FROM payments p {$pq['join']} WHERE {$pq['active']}")->fetchColumn()
                    - FinanceCash::refundTotal($db, null, null);
            }
        } catch (\Throwable $e) {
            try {
                $totalIncome = (float) $db->query("SELECT COALESCE(SUM(amount_paid), 0) FROM payments")->fetchColumn();
            } catch (\Throwable $ignored) {
            }
        }

        // 3. Taksit toplamı & bekleyen alacak (tahsilat oranı yedek referansı + özet)
        $installmentDueTotal = 0.0;
        $pendingReceivable   = 0.0;
        try {
            if ($isFiltered && $hasContractTermId) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(i.amount), 0) AS due_total,
                           COALESCE(SUM(CASE WHEN i.status IN ('pending','partial','overdue')
                               THEN GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) ELSE 0 END), 0) AS pending_total
                    FROM installments i
                    JOIN contracts c ON c.id = i.contract_id
                    WHERE i.status != 'cancelled' AND c.status != 'cancelled' AND c.term_id = ?
                ");
                $stmt->execute([$termId]);
            } elseif ($isFiltered && $termStart && $termEnd) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(i.amount), 0) AS due_total,
                           COALESCE(SUM(CASE WHEN i.status IN ('pending','partial','overdue')
                               THEN GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) ELSE 0 END), 0) AS pending_total
                    FROM installments i
                    WHERE i.status != 'cancelled' AND i.due_date BETWEEN ? AND ?
                ");
                $stmt->execute([$termStart, $termEnd]);
            } else {
                $stmt = $db->query("
                    SELECT COALESCE(SUM(i.amount), 0) AS due_total,
                           COALESCE(SUM(CASE WHEN i.status IN ('pending','partial','overdue')
                               THEN GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) ELSE 0 END), 0) AS pending_total
                    FROM installments i
                    WHERE i.status != 'cancelled'
                ");
            }
            $row = $stmt->fetch();
            if ($row) {
                $installmentDueTotal = (float) ($row['due_total'] ?? 0);
                $pendingReceivable   = (float) ($row['pending_total'] ?? 0);
            }
        } catch (\Throwable $e) {
        }

        $rateBase       = $contractNetTotal > 0 ? $contractNetTotal : $installmentDueTotal;
        $collectionRate = $rateBase > 0 ? round(($totalIncome / $rateBase) * 100, 1) : 0.0;

        // 4. İşletme Giderleri
        $totalOperatingExpense = 0.0;
        try {
            if ($isFiltered && $termStart && $termEnd) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(amount), 0)
                    FROM expenses
                    WHERE {$expenseSoftCond} AND expense_date BETWEEN ? AND ?
                ");
                $stmt->execute([$termStart, $termEnd]);
                $totalOperatingExpense = (float) $stmt->fetchColumn();
            } else {
                $totalOperatingExpense = (float) $db->query("
                    SELECT COALESCE(SUM(amount), 0)
                    FROM expenses
                    WHERE {$expenseSoftCond}
                ")->fetchColumn();
            }
        } catch (\Throwable $e) {
        }

        // 5. Ödenen Maaşlar
        $totalSalary = 0.0;
        try {
            if ($isFiltered && $termStart && $termEnd) {
                $stmt = $db->prepare("
                    SELECT COALESCE(SUM(net_salary), 0)
                    FROM staff_salaries
                    WHERE paid = 1
                      AND COALESCE(paid_date, CONCAT(month, '-01')) BETWEEN ? AND ?
                ");
                $stmt->execute([$termStart, $termEnd]);
                $totalSalary = (float) $stmt->fetchColumn();
            } else {
                $totalSalary = (float) $db->query("
                    SELECT COALESCE(SUM(net_salary), 0)
                    FROM staff_salaries
                    WHERE paid = 1
                ")->fetchColumn();
            }
        } catch (\Throwable $e) {
            $totalSalary = 0.0;
        }

        $totalExpense = $totalOperatingExpense + $totalSalary;
        $netProfit    = $totalIncome - $totalExpense;

        // 6. Aktif Öğrenci Sayısı
        $activeStudents = 0;
        try {
            if ($isFiltered) {
                $hasCeTermId = $this->hasColumn($db, 'class_enrollments', 'term_id');
                if ($hasCeTermId && $hasContractTermId) {
                    $stmt = $db->prepare("
                        SELECT COUNT(DISTINCT u.id)
                        FROM users u
                        JOIN roles r ON r.id = u.role_id AND r.name = 'ogrenci'
                        LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL AND ce.term_id = ?
                        LEFT JOIN contracts c ON c.student_id = u.id AND c.status = 'active' AND c.term_id = ?
                        WHERE u.status = 'active' AND (ce.id IS NOT NULL OR c.id IS NOT NULL)
                    ");
                    $stmt->execute([$termId, $termId]);
                    $activeStudents = (int) $stmt->fetchColumn();
                } elseif ($hasContractTermId) {
                    $stmt = $db->prepare("
                        SELECT COUNT(DISTINCT u.id)
                        FROM users u
                        JOIN roles r ON r.id = u.role_id AND r.name = 'ogrenci'
                        JOIN contracts c ON c.student_id = u.id AND c.status = 'active' AND c.term_id = ?
                        WHERE u.status = 'active'
                    ");
                    $stmt->execute([$termId]);
                    $activeStudents = (int) $stmt->fetchColumn();
                } else {
                    $activeStudents = (int) $db->query("
                        SELECT COUNT(*) FROM users u
                        JOIN roles r ON r.id = u.role_id
                        WHERE r.name = 'ogrenci' AND u.status = 'active'
                    ")->fetchColumn();
                }
            } else {
                $activeStudents = (int) $db->query("
                    SELECT COUNT(*) FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE r.name = 'ogrenci' AND u.status = 'active'
                ")->fetchColumn();
            }
        } catch (\Throwable $e) {
            try {
                $activeStudents = (int) $db->query("SELECT COUNT(*) FROM users WHERE role_id = " . Roles::student() . " AND status = 'active'")->fetchColumn();
            } catch (\Throwable $ignored) {
            }
        }

        return [
            'contractNetTotal'      => $contractNetTotal,
            'installmentDueTotal'   => $installmentDueTotal,
            'totalIncome'           => $totalIncome,
            'collectionRate'        => $collectionRate,
            'pendingReceivable'     => $pendingReceivable,
            'totalOperatingExpense' => $totalOperatingExpense,
            'totalSalary'           => $totalSalary,
            'totalExpense'          => $totalExpense,
            'netProfit'             => $netProfit,
            'activeContracts'       => $activeContracts,
            'activeStudents'        => $activeStudents,
        ];
    }

    // ================================================================
    // YARDIMCI — GECİKEN ALACAK YAŞLANDIRMA (0-30 / 31-60 / 60+ GÜN)
    // ================================================================

    private function fetchOverdueAging(\PDO $db, array $scope): array
    {
        $aging = [
            'b0_30'       => ['label' => '0 – 30 Gün',  'count' => 0, 'amount' => 0.0, 'share' => 0.0],
            'b31_60'      => ['label' => '31 – 60 Gün', 'count' => 0, 'amount' => 0.0, 'share' => 0.0],
            'b60_plus'    => ['label' => '60+ Gün',     'count' => 0, 'amount' => 0.0, 'share' => 0.0],
            'total_count' => 0,
            'total_amount'=> 0.0,
        ];

        $isFiltered        = $scope['isFiltered'];
        $termId            = $scope['termId'];
        $termStart         = $scope['termStart'];
        $termEnd           = $scope['termEnd'];
        $hasContractTermId = $this->hasColumn($db, 'contracts', 'term_id');

        $remExpr = "GREATEST(0, i.amount - COALESCE(i.paid_amount, 0))";

        try {
            $joinSql = "JOIN contracts c ON c.id = i.contract_id";
            $where   = [
                "i.status IN ('overdue', 'partial', 'pending')",
                "i.due_date < CURDATE()",
                "c.status != 'cancelled'",
                "{$remExpr} > 0",
            ];
            $binds = [];

            if ($isFiltered && $hasContractTermId) {
                $where[] = "c.term_id = ?";
                $binds[] = $termId;
            } elseif ($isFiltered && $termStart && $termEnd) {
                $where[] = "i.due_date BETWEEN ? AND ?";
                $binds[] = $termStart;
                $binds[] = $termEnd;
            }

            $sql = "
                SELECT
                    SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) <= 30 THEN 1 ELSE 0 END) AS c_0_30,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) <= 30 THEN {$remExpr} ELSE 0 END), 0) AS a_0_30,
                    SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) BETWEEN 31 AND 60 THEN 1 ELSE 0 END) AS c_31_60,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) BETWEEN 31 AND 60 THEN {$remExpr} ELSE 0 END), 0) AS a_31_60,
                    SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) > 60 THEN 1 ELSE 0 END) AS c_60_plus,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) > 60 THEN {$remExpr} ELSE 0 END), 0) AS a_60_plus
                FROM installments i
                {$joinSql}
                WHERE " . implode(' AND ', $where);

            $stmt = $db->prepare($sql);
            $stmt->execute($binds);
            $row = $stmt->fetch();

            if ($row) {
                $aging['b0_30']['count']     = (int) ($row['c_0_30'] ?? 0);
                $aging['b0_30']['amount']    = (float) ($row['a_0_30'] ?? 0);
                $aging['b31_60']['count']    = (int) ($row['c_31_60'] ?? 0);
                $aging['b31_60']['amount']   = (float) ($row['a_31_60'] ?? 0);
                $aging['b60_plus']['count']  = (int) ($row['c_60_plus'] ?? 0);
                $aging['b60_plus']['amount'] = (float) ($row['a_60_plus'] ?? 0);

                $totalCount  = $aging['b0_30']['count'] + $aging['b31_60']['count'] + $aging['b60_plus']['count'];
                $totalAmount = $aging['b0_30']['amount'] + $aging['b31_60']['amount'] + $aging['b60_plus']['amount'];

                $aging['total_count']  = $totalCount;
                $aging['total_amount'] = $totalAmount;

                if ($totalAmount > 0) {
                    $aging['b0_30']['share']    = round(($aging['b0_30']['amount'] / $totalAmount) * 100, 1);
                    $aging['b31_60']['share']   = round(($aging['b31_60']['amount'] / $totalAmount) * 100, 1);
                    $aging['b60_plus']['share'] = round(($aging['b60_plus']['amount'] / $totalAmount) * 100, 1);
                }
            }
        } catch (\Throwable $e) {
            // Şema uyumsuzluğu durumunda sıfır değerlerle güvenli dön
        }

        return $aging;
    }

    // ================================================================
    // YARDIMCI — ŞUBE DOLULUK ÖZETİ & DETAYI
    // ================================================================

    private function fetchBranchOccupancy(\PDO $db, array $scope): array
    {
        $hasIsActive     = $this->hasColumn($db, 'classes', 'is_active');
        $hasAcademicYear = $this->hasColumn($db, 'classes', 'academic_year');

        $rows = [];
        try {
            $activeCond = $hasIsActive ? 'cl.is_active = 1' : '1=1';
            $aySelect   = $hasAcademicYear ? 'cl.academic_year' : "'' AS academic_year";
            $ayGroup    = $hasAcademicYear ? ', cl.academic_year' : '';

            $baseSql = "
                SELECT cl.id,
                       cl.name,
                       {$aySelect},
                       COALESCE(cl.capacity, 0) AS capacity,
                       COUNT(DISTINCT u.id) AS enrolled
                FROM classes cl
                LEFT JOIN class_enrollments ce ON ce.class_id = cl.id AND ce.left_at IS NULL
                LEFT JOIN users u ON u.id = ce.student_id AND u.status = 'active'
            ";

            if ($scope['isFiltered'] && $hasAcademicYear && !empty($scope['academicYear'])) {
                $stmt = $db->prepare("
                    {$baseSql}
                    WHERE {$activeCond} AND cl.academic_year = ?
                    GROUP BY cl.id, cl.name{$ayGroup}, cl.capacity
                    ORDER BY cl.name ASC
                ");
                $stmt->execute([$scope['academicYear']]);
                $rows = $stmt->fetchAll();
            }

            // Eğer dönem akademik yılı eşleşen şube dönmediyse (veya tüm dönemler seçiliyse) tüm aktif şubeleri getir
            if (empty($rows)) {
                $rows = $db->query("
                    {$baseSql}
                    WHERE {$activeCond}
                    GROUP BY cl.id, cl.name{$ayGroup}, cl.capacity
                    ORDER BY cl.name ASC
                ")->fetchAll();
            }
        } catch (\Throwable $e) {
            $rows = [];
        }

        $totalEnrolled = 0;
        $totalCapacity = 0;
        $classes       = [];

        foreach ($rows as $r) {
            $cap  = max(0, (int) ($r['capacity'] ?? 0));
            $enr  = max(0, (int) ($r['enrolled'] ?? 0));
            $rate = $cap > 0 ? round(($enr / $cap) * 100, 1) : 0.0;

            $totalEnrolled += $enr;
            $totalCapacity += $cap;

            $classes[] = [
                'id'            => (int) $r['id'],
                'name'          => (string) $r['name'],
                'academic_year' => (string) ($r['academic_year'] ?? ''),
                'capacity'      => $cap,
                'enrolled'      => $enr,
                'rate'          => $rate,
            ];
        }

        $occupancyRate = $totalCapacity > 0 ? round(($totalEnrolled / $totalCapacity) * 100, 1) : 0.0;

        return [
            'class_count'    => count($classes),
            'total_enrolled' => $totalEnrolled,
            'total_capacity' => $totalCapacity,
            'occupancy_rate' => $occupancyRate,
            'classes'        => $classes,
        ];
    }

    // ================================================================
    // YARDIMCI — BURSLULUK → KAYIT DÖNÜŞÜM HUNİSİ (İZOLASYONLU)
    // ================================================================

    private function fetchBurslulukFunnel(bool $includeGrades = false): array
    {
        $result = [
            'available'              => false,
            'total'                  => 0,
            'interviewed'            => 0,
            'registered'             => 0,
            'interview_rate'         => 0.0,
            'conversion_rate'        => 0.0,
            'interview_to_reg_rate'  => 0.0,
            'by_grade'               => [],
        ];

        try {
            if (!class_exists('BurslulukDatabase')) {
                return $result;
            }
            $bDb = BurslulukDatabase::getInstance()->getConnection();

            $total      = (int) $bDb->query("SELECT COUNT(*) FROM students")->fetchColumn();
            $registered = (int) $bDb->query("SELECT COUNT(*) FROM students WHERE kayit_durumu = 1")->fetchColumn();

            $interviewed = 0;
            try {
                $interviewed = (int) $bDb->query("SELECT COUNT(DISTINCT student_id) FROM interviews")->fetchColumn();
            } catch (\Throwable $e) {
                try {
                    $interviewed = (int) $bDb->query("SELECT COUNT(*) FROM students WHERE goruldu = 1")->fetchColumn();
                } catch (\Throwable $ignored) {
                    $interviewed = 0;
                }
            }

            // Görüşülen sayısı kayıtlıdan az olamazsa bile veri tutarlılığı için ham değeri koru, oranları güvenli hesapla
            $result['available']             = true;
            $result['total']                 = $total;
            $result['interviewed']           = $interviewed;
            $result['registered']            = $registered;
            $result['interview_rate']        = $total > 0 ? round(($interviewed / $total) * 100, 1) : 0.0;
            $result['conversion_rate']       = $total > 0 ? round(($registered / $total) * 100, 1) : 0.0;
            $result['interview_to_reg_rate'] = $interviewed > 0 ? round(($registered / $interviewed) * 100, 1) : 0.0;

            if ($includeGrades) {
                try {
                    $gradeRows = $bDb->query("
                        SELECT COALESCE(NULLIF(TRIM(sinif), ''), 'Belirtilmemiş') AS sinif,
                               COUNT(*) AS toplam,
                               SUM(CASE WHEN kayit_durumu = 1 THEN 1 ELSE 0 END) AS kayitli
                        FROM students
                        GROUP BY COALESCE(NULLIF(TRIM(sinif), ''), 'Belirtilmemiş')
                        ORDER BY sinif ASC
                    ")->fetchAll();

                    foreach ($gradeRows as $gr) {
                        $t = (int) ($gr['toplam'] ?? 0);
                        $k = (int) ($gr['kayitli'] ?? 0);
                        $result['by_grade'][] = [
                            'sinif'   => (string) $gr['sinif'],
                            'toplam'  => $t,
                            'kayitli' => $k,
                            'oran'    => $t > 0 ? round(($k / $t) * 100, 1) : 0.0,
                        ];
                    }
                } catch (\Throwable $ignored) {
                }
            }
        } catch (\Throwable $e) {
            // Bursluluk veritabanı ulaşılamazsa ekran asla çökmez
            $result['available'] = false;
        }

        return $result;
    }

    // ================================================================
    // YARDIMCI — AYLIK NAKİT AKIŞI (GELİR VS GİDER + MAAŞ)
    // ================================================================

    private function fetchMonthlyCashflow(\PDO $db, array $scope, int $months = 6): array
    {
        $isFiltered        = $scope['isFiltered'];
        $termId            = $scope['termId'];
        $termStart         = $scope['termStart'];
        $termEnd           = $scope['termEnd'];
        $hasContractTermId = $this->hasColumn($db, 'contracts', 'term_id');
        $hasExpenseDeleted = $this->hasColumn($db, 'expenses', 'deleted_at');
        $expenseSoftCond   = $hasExpenseDeleted ? 'deleted_at IS NULL' : '1=1';

        $intervalMonths = max(1, $months);
        $rawRows        = [];

        $pq      = FinanceCash::paySql($db, 'p');
        $refunds = false;
        try {
            $refunds = SchemaCache::tableExists($db, 'refunds');
        } catch (\Throwable $e) {
        }

        $buildQueries = function (bool $includeSalary) use (
            $pq,
            $refunds,
            $isFiltered,
            $termId,
            $termStart,
            $termEnd,
            $hasContractTermId,
            $expenseSoftCond,
            $intervalMonths
        ): array {
            $binds = [];

            if ($isFiltered && $hasContractTermId) {
                $paySql = "
                    SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS ay_str,
                           p.amount_paid AS gelir, 0 AS gider, 0 AS maas
                    FROM payments p
                    {$pq['join']}
                    JOIN contracts c ON c.id = {$pq['contract']}
                    WHERE c.term_id = ? AND {$pq['active']}
                ";
                $binds[] = $termId;
                if ($refunds) {
                    $paySql .= "
                    UNION ALL
                    SELECT DATE_FORMAT(rf.refund_date, '%Y-%m'), -rf.amount, 0, 0
                    FROM refunds rf JOIN contracts rc ON rc.id = rf.contract_id
                    WHERE rf.is_void = 0 AND rc.term_id = ?
                    ";
                    $binds[] = $termId;
                }
            } elseif ($isFiltered && $termStart && $termEnd) {
                $paySql = "
                    SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS ay_str,
                           p.amount_paid AS gelir, 0 AS gider, 0 AS maas
                    FROM payments p
                    {$pq['join']}
                    WHERE p.payment_date BETWEEN ? AND ? AND {$pq['active']}
                ";
                $binds[] = $termStart;
                $binds[] = $termEnd;
                if ($refunds) {
                    $paySql .= "
                    UNION ALL
                    SELECT DATE_FORMAT(rf.refund_date, '%Y-%m'), -rf.amount, 0, 0
                    FROM refunds rf
                    WHERE rf.is_void = 0 AND rf.refund_date BETWEEN ? AND ?
                    ";
                    $binds[] = $termStart;
                    $binds[] = $termEnd;
                }
            } else {
                $since  = "DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL " . ($intervalMonths - 1) . " MONTH), '%Y-%m-01')";
                $paySql = "
                    SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS ay_str,
                           p.amount_paid AS gelir, 0 AS gider, 0 AS maas
                    FROM payments p
                    {$pq['join']}
                    WHERE p.payment_date >= {$since} AND {$pq['active']}
                ";
                if ($refunds) {
                    $paySql .= "
                    UNION ALL
                    SELECT DATE_FORMAT(rf.refund_date, '%Y-%m'), -rf.amount, 0, 0
                    FROM refunds rf
                    WHERE rf.is_void = 0 AND rf.refund_date >= {$since}
                    ";
                }
            }

            if ($isFiltered && $termStart && $termEnd) {
                $expSql = "
                    SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ay_str,
                           0 AS gelir, amount AS gider, 0 AS maas
                    FROM expenses
                    WHERE {$expenseSoftCond} AND expense_date BETWEEN ? AND ?
                ";
                $binds[] = $termStart;
                $binds[] = $termEnd;
            } else {
                $expSql = "
                    SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ay_str,
                           0 AS gelir, amount AS gider, 0 AS maas
                    FROM expenses
                    WHERE {$expenseSoftCond}
                      AND expense_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL " . ($intervalMonths - 1) . " MONTH), '%Y-%m-01')
                ";
            }

            $parts = [$paySql, $expSql];

            if ($includeSalary) {
                if ($isFiltered && $termStart && $termEnd) {
                    $salSql = "
                        SELECT DATE_FORMAT(COALESCE(paid_date, CONCAT(month, '-01')), '%Y-%m') AS ay_str,
                               0 AS gelir, 0 AS gider, net_salary AS maas
                        FROM staff_salaries
                        WHERE paid = 1
                          AND COALESCE(paid_date, CONCAT(month, '-01')) BETWEEN ? AND ?
                    ";
                    $binds[] = $termStart;
                    $binds[] = $termEnd;
                } else {
                    $salSql = "
                        SELECT DATE_FORMAT(COALESCE(paid_date, CONCAT(month, '-01')), '%Y-%m') AS ay_str,
                               0 AS gelir, 0 AS gider, net_salary AS maas
                        FROM staff_salaries
                        WHERE paid = 1
                          AND COALESCE(paid_date, CONCAT(month, '-01')) >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL " . ($intervalMonths - 1) . " MONTH), '%Y-%m-01')
                    ";
                }
                $parts[] = $salSql;
            }

            $unionSql = implode("\nUNION ALL\n", $parts);
            $sql = "
                SELECT ay_str,
                       COALESCE(SUM(gelir), 0) AS gelir,
                       COALESCE(SUM(gider), 0) AS gider,
                       COALESCE(SUM(maas), 0)  AS maas
                FROM ({$unionSql}) t
                WHERE ay_str IS NOT NULL AND ay_str != ''
                GROUP BY ay_str
                ORDER BY ay_str DESC
                LIMIT {$intervalMonths}
            ";

            return [$sql, $binds];
        };

        try {
            [$sql, $binds] = $buildQueries(true);
            $stmt = $db->prepare($sql);
            $stmt->execute($binds);
            $rawRows = $stmt->fetchAll();
        } catch (\Throwable $e) {
            try {
                [$sql, $binds] = $buildQueries(false);
                $stmt = $db->prepare($sql);
                $stmt->execute($binds);
                $rawRows = $stmt->fetchAll();
            } catch (\Throwable $ignored) {
                $rawRows = [];
            }
        }

        // Kronolojik sırala (eskiden yeniye)
        $rawRows = array_reverse($rawRows);

        $result = [];
        foreach ($rawRows as $r) {
            $ayStr       = (string) ($r['ay_str'] ?? '');
            $gelir       = (float) ($r['gelir'] ?? 0);
            $gider       = (float) ($r['gider'] ?? 0);
            $maas        = (float) ($r['maas'] ?? 0);
            $toplamGider = $gider + $maas;
            $result[]    = [
                'ay_str'       => $ayStr,
                'ay_label'     => $this->formatMonthLabel($ayStr),
                'gelir'        => $gelir,
                'gider'        => $gider,
                'maas'         => $maas,
                'toplam_gider' => $toplamGider,
                'net'          => $gelir - $toplamGider,
            ];
        }

        return $result;
    }

    // ================================================================
    // YARDIMCI — GELİR / GİDER DETAY SORGULARI
    // ================================================================

    private function fetchExpenseByCategory(\PDO $db, array $scope): array
    {
        $hasExpenseDeleted = $this->hasColumn($db, 'expenses', 'deleted_at');
        $where             = $hasExpenseDeleted ? ['e.deleted_at IS NULL'] : ['1=1'];
        $binds             = [];

        if ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
            $where[] = 'e.expense_date BETWEEN ? AND ?';
            $binds[] = $scope['termStart'];
            $binds[] = $scope['termEnd'];
        }

        $rows = [];
        try {
            $stmt = $db->prepare("
                SELECT COALESCE(ec.name, 'Kategorisiz') AS category_name,
                       COUNT(e.id) AS item_count,
                       COALESCE(SUM(e.amount), 0) AS total_amount
                FROM expenses e
                LEFT JOIN expense_categories ec ON ec.id = e.category_id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY COALESCE(ec.name, 'Kategorisiz')
                ORDER BY total_amount DESC
            ");
            $stmt->execute($binds);
            $rows = $stmt->fetchAll();
        } catch (\Throwable $e) {
            $rows = [];
        }

        $grandTotal = array_sum(array_map(fn($r) => (float) ($r['total_amount'] ?? 0), $rows));
        $result     = [];
        foreach ($rows as $r) {
            $amt      = (float) ($r['total_amount'] ?? 0);
            $result[] = [
                'category_name' => (string) ($r['category_name'] ?? 'Kategorisiz'),
                'item_count'    => (int) ($r['item_count'] ?? 0),
                'total_amount'  => $amt,
                'share'         => $grandTotal > 0 ? round(($amt / $grandTotal) * 100, 1) : 0.0,
            ];
        }

        return $result;
    }

    private function fetchRecentPayments(\PDO $db, array $scope, int $limit = 20): array
    {
        $hasContractTermId = $this->hasColumn($db, 'contracts', 'term_id');
        $rows              = [];

        try {
            $pq    = FinanceCash::paySql($db, 'p');
            $where = [$pq['active']];
            $binds = [];
            $join  = "
                {$pq['join']}
                JOIN users u ON u.id = {$pq['student']}
            ";

            if ($scope['isFiltered'] && $hasContractTermId) {
                $join   .= "\nJOIN contracts c ON c.id = {$pq['contract']}";
                $where[] = "c.term_id = ?";
                $binds[] = $scope['termId'];
            } elseif ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
                $where[] = "p.payment_date BETWEEN ? AND ?";
                $binds[] = $scope['termStart'];
                $binds[] = $scope['termEnd'];
            }

            $stmt = $db->prepare("
                SELECT p.amount_paid, p.payment_date, p.created_at, p.payment_method,
                       CONCAT(u.first_name, ' ', u.last_name) AS student_name
                FROM payments p
                {$join}
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.payment_date DESC, p.id DESC
                LIMIT " . max(1, $limit)
            );
            $stmt->execute($binds);
            $rows = $stmt->fetchAll();
        } catch (\Throwable $e) {
            $rows = [];
        }

        foreach ($rows as &$r) {
            $r['payment_method_label'] = class_exists('FinanceHelper')
                ? FinanceHelper::paymentMethodLabel($r['payment_method'] ?? null)
                : (string) ($r['payment_method'] ?? '—');
        }
        unset($r);

        return $rows;
    }

    private function fetchRecentExpenses(\PDO $db, array $scope, int $limit = 20): array
    {
        $hasExpenseDeleted = $this->hasColumn($db, 'expenses', 'deleted_at');
        $where             = $hasExpenseDeleted ? ['e.deleted_at IS NULL'] : ['1=1'];
        $binds             = [];

        if ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
            $where[] = 'e.expense_date BETWEEN ? AND ?';
            $binds[] = $scope['termStart'];
            $binds[] = $scope['termEnd'];
        }

        try {
            $stmt = $db->prepare("
                SELECT e.amount, e.expense_date,
                       COALESCE(ec.name, 'Kategorisiz') AS category,
                       e.description
                FROM expenses e
                LEFT JOIN expense_categories ec ON ec.id = e.category_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY e.expense_date DESC, e.id DESC
                LIMIT " . max(1, $limit)
            );
            $stmt->execute($binds);
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function fetchRecentSalaries(\PDO $db, array $scope, int $limit = 20): array
    {
        $where = ['ss.paid = 1'];
        $binds = [];

        if ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
            $where[] = "COALESCE(ss.paid_date, CONCAT(ss.month, '-01')) BETWEEN ? AND ?";
            $binds[] = $scope['termStart'];
            $binds[] = $scope['termEnd'];
        }

        try {
            $stmt = $db->prepare("
                SELECT ss.net_salary, ss.month, ss.paid_date,
                       CONCAT(u.first_name, ' ', u.last_name) AS staff_name,
                       r.label AS role_label
                FROM staff_salaries ss
                JOIN users u ON u.id = ss.user_id
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY COALESCE(ss.paid_date, CONCAT(ss.month, '-01')) DESC, ss.id DESC
                LIMIT " . max(1, $limit)
            );
            $stmt->execute($binds);
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ================================================================
    // YARDIMCI — İSTATİSTİK SORGULARI
    // ================================================================

    private function fetchTeacherWorkload(\PDO $db, array $scope): array
    {
        $hasCsAcademicYear = $this->hasColumn($db, 'class_schedules', 'academic_year');

        $runQuery = function (?string $academicYear) use ($db, $hasCsAcademicYear): array {
            $schWhere = ['is_active = 1'];
            $binds    = [];
            if ($academicYear !== null && $hasCsAcademicYear) {
                $schWhere[] = 'academic_year = ?';
                $binds[]    = $academicYear;
            }

            $stmt = $db->prepare("
                SELECT u.id,
                       CONCAT(u.first_name, ' ', u.last_name) AS teacher_name,
                       COALESCE(sch.class_count, 0)      AS class_count,
                       COALESCE(sch.weekly_lessons, 0)   AS weekly_lessons,
                       COALESCE(sch.weekly_minutes, 0)   AS weekly_minutes,
                       COALESCE(att.monthly_sessions, 0) AS monthly_sessions
                FROM users u
                JOIN roles r ON r.id = u.role_id
                LEFT JOIN (
                    SELECT teacher_id,
                           COUNT(DISTINCT class_id) AS class_count,
                           COUNT(*) AS weekly_lessons,
                           COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(MINUTE, time_start, time_end))), 0) AS weekly_minutes
                    FROM class_schedules
                    WHERE " . implode(' AND ', $schWhere) . "
                    GROUP BY teacher_id
                ) sch ON sch.teacher_id = u.id
                LEFT JOIN (
                    SELECT teacher_id,
                           COUNT(*) AS monthly_sessions
                    FROM attendance_sessions
                    WHERE YEAR(session_date) = YEAR(CURDATE())
                      AND MONTH(session_date) = MONTH(CURDATE())
                    GROUP BY teacher_id
                ) att ON att.teacher_id = u.id
                WHERE " . Roles::familySql($db, ['ogretmen']) . " AND u.status = 'active'
                ORDER BY weekly_minutes DESC, monthly_sessions DESC, teacher_name ASC
            ");
            $stmt->execute($binds);
            return $stmt->fetchAll();
        };

        $rows = [];
        try {
            if ($scope['isFiltered'] && !empty($scope['academicYear'])) {
                $rows = $runQuery($scope['academicYear']);
                // Eğer akademik yıl filtresiyle hiç ders saati eşleşmediyse tüm aktif ders programlarını göster
                $totalMins = array_sum(array_map(fn($r) => (int) ($r['weekly_minutes'] ?? 0), $rows));
                if ($totalMins === 0 && !empty($rows)) {
                    $fallback = $runQuery(null);
                    if (array_sum(array_map(fn($r) => (int) ($r['weekly_minutes'] ?? 0), $fallback)) > 0) {
                        $rows = $fallback;
                    }
                }
            } else {
                $rows = $runQuery(null);
            }
        } catch (\Throwable $e) {
            $rows = [];
        }

        $result = [];
        foreach ($rows as $r) {
            $mins     = (int) ($r['weekly_minutes'] ?? 0);
            $result[] = [
                'id'               => (int) $r['id'],
                'teacher_name'     => (string) $r['teacher_name'],
                'class_count'      => (int) ($r['class_count'] ?? 0),
                'weekly_lessons'   => (int) ($r['weekly_lessons'] ?? 0),
                'weekly_hours'     => round($mins / 60, 1),
                'monthly_sessions' => (int) ($r['monthly_sessions'] ?? 0),
            ];
        }

        return $result;
    }

    private function fetchAttendanceAnalytics(\PDO $db, array $scope): array
    {
        $summary = [
            'present' => 0,
            'absent'  => 0,
            'late'    => 0,
            'excused' => 0,
            'total'   => 0,
            'rate'    => 0.0,
            'label'   => $scope['isFiltered'] ? $scope['label'] : 'Son 30 Gün',
        ];
        $monthly = [];

        // Genel devam oranı
        try {
            if ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
                $stmt = $db->prepare("
                    SELECT
                        COALESCE(SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END), 0) AS present_cnt,
                        COALESCE(SUM(CASE WHEN ar.status = 'absent'  THEN 1 ELSE 0 END), 0) AS absent_cnt,
                        COALESCE(SUM(CASE WHEN ar.status = 'late'    THEN 1 ELSE 0 END), 0) AS late_cnt,
                        COALESCE(SUM(CASE WHEN ar.status = 'excused' THEN 1 ELSE 0 END), 0) AS excused_cnt,
                        COUNT(ar.id) AS total_cnt
                    FROM attendance_records ar
                    JOIN attendance_sessions ast ON ast.id = ar.session_id
                    WHERE ast.session_date BETWEEN ? AND ?
                ");
                $stmt->execute([$scope['termStart'], $scope['termEnd']]);
            } else {
                $stmt = $db->query("
                    SELECT
                        COALESCE(SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END), 0) AS present_cnt,
                        COALESCE(SUM(CASE WHEN ar.status = 'absent'  THEN 1 ELSE 0 END), 0) AS absent_cnt,
                        COALESCE(SUM(CASE WHEN ar.status = 'late'    THEN 1 ELSE 0 END), 0) AS late_cnt,
                        COALESCE(SUM(CASE WHEN ar.status = 'excused' THEN 1 ELSE 0 END), 0) AS excused_cnt,
                        COUNT(ar.id) AS total_cnt
                    FROM attendance_records ar
                    JOIN attendance_sessions ast ON ast.id = ar.session_id
                    WHERE ast.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                ");
            }
            $row = $stmt->fetch();
            if ($row) {
                $summary['present'] = (int) ($row['present_cnt'] ?? 0);
                $summary['absent']  = (int) ($row['absent_cnt'] ?? 0);
                $summary['late']    = (int) ($row['late_cnt'] ?? 0);
                $summary['excused'] = (int) ($row['excused_cnt'] ?? 0);
                $summary['total']   = (int) ($row['total_cnt'] ?? 0);
                $summary['rate']    = (float) (attendance_rate($summary['present'], $summary['late'], $summary['total'], 1) ?? 0);
            }
        } catch (\Throwable $e) {
        }

        // Aylık devam oranları (son 6 ay / dönem içi)
        try {
            if ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
                $stmt = $db->prepare("
                    SELECT DATE_FORMAT(ast.session_date, '%Y-%m') AS ay_str,
                           COALESCE(SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END), 0) AS present_cnt,
                           COALESCE(SUM(CASE WHEN ar.status = 'absent'  THEN 1 ELSE 0 END), 0) AS absent_cnt,
                           COALESCE(SUM(CASE WHEN ar.status = 'late'    THEN 1 ELSE 0 END), 0) AS late_cnt,
                           COALESCE(SUM(CASE WHEN ar.status = 'excused' THEN 1 ELSE 0 END), 0) AS excused_cnt,
                           COUNT(ar.id) AS total_cnt
                    FROM attendance_records ar
                    JOIN attendance_sessions ast ON ast.id = ar.session_id
                    WHERE ast.session_date BETWEEN ? AND ?
                    GROUP BY DATE_FORMAT(ast.session_date, '%Y-%m')
                    ORDER BY ay_str DESC
                    LIMIT 6
                ");
                $stmt->execute([$scope['termStart'], $scope['termEnd']]);
            } else {
                $stmt = $db->query("
                    SELECT DATE_FORMAT(ast.session_date, '%Y-%m') AS ay_str,
                           COALESCE(SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END), 0) AS present_cnt,
                           COALESCE(SUM(CASE WHEN ar.status = 'absent'  THEN 1 ELSE 0 END), 0) AS absent_cnt,
                           COALESCE(SUM(CASE WHEN ar.status = 'late'    THEN 1 ELSE 0 END), 0) AS late_cnt,
                           COALESCE(SUM(CASE WHEN ar.status = 'excused' THEN 1 ELSE 0 END), 0) AS excused_cnt,
                           COUNT(ar.id) AS total_cnt
                    FROM attendance_records ar
                    JOIN attendance_sessions ast ON ast.id = ar.session_id
                    WHERE ast.session_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
                    GROUP BY DATE_FORMAT(ast.session_date, '%Y-%m')
                    ORDER BY ay_str DESC
                    LIMIT 6
                ");
            }
            $rows = array_reverse($stmt->fetchAll());
            foreach ($rows as $r) {
                $tot       = (int) ($r['total_cnt'] ?? 0);
                $pres      = (int) ($r['present_cnt'] ?? 0);
                $ayStr     = (string) ($r['ay_str'] ?? '');
                $monthly[] = [
                    'ay_str'   => $ayStr,
                    'ay_label' => $this->formatMonthLabel($ayStr),
                    'present'  => $pres,
                    'absent'   => (int) ($r['absent_cnt'] ?? 0),
                    'late'     => (int) ($r['late_cnt'] ?? 0),
                    'excused'  => (int) ($r['excused_cnt'] ?? 0),
                    'total'    => $tot,
                    'rate'     => (float) (attendance_rate($pres, $r['late_cnt'] ?? 0, $tot, 1) ?? 0),
                ];
            }
        } catch (\Throwable $e) {
            $monthly = [];
        }

        return ['summary' => $summary, 'monthly' => $monthly];
    }

    private function fetchEnrollTrend(\PDO $db, array $scope): array
    {
        $rows = [];
        try {
            if ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
                $stmt = $db->prepare("
                    SELECT DATE_FORMAT(u.created_at, '%Y-%m') AS ay_str, COUNT(*) AS cnt
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE r.name = 'ogrenci'
                      AND DATE(u.created_at) BETWEEN ? AND ?
                    GROUP BY DATE_FORMAT(u.created_at, '%Y-%m')
                    ORDER BY ay_str DESC
                    LIMIT 6
                ");
                $stmt->execute([$scope['termStart'], $scope['termEnd']]);
            } else {
                $stmt = $db->query("
                    SELECT DATE_FORMAT(u.created_at, '%Y-%m') AS ay_str, COUNT(*) AS cnt
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE r.name = 'ogrenci'
                      AND u.created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
                    GROUP BY DATE_FORMAT(u.created_at, '%Y-%m')
                    ORDER BY ay_str DESC
                    LIMIT 6
                ");
            }
            $rows = array_reverse($stmt->fetchAll());
        } catch (\Throwable $e) {
            $rows = [];
        }

        $result = [];
        foreach ($rows as $r) {
            $ayStr    = (string) ($r['ay_str'] ?? '');
            $result[] = [
                'ay_str'   => $ayStr,
                'ay_label' => $this->formatMonthLabel($ayStr),
                'cnt'      => (int) ($r['cnt'] ?? 0),
            ];
        }

        return $result;
    }

    private function fetchExamStats(\PDO $db, array $scope): array
    {
        try {
            if ($scope['isFiltered'] && $scope['termStart'] && $scope['termEnd']) {
                $stmt = $db->prepare("
                    SELECT e.id, e.title, e.date_start,
                           COUNT(a.id) AS applications
                    FROM exams e
                    LEFT JOIN applications a ON a.exam_id = e.id
                    WHERE e.date_start BETWEEN ? AND ?
                    GROUP BY e.id, e.title, e.date_start
                    ORDER BY e.date_start DESC
                    LIMIT 8
                ");
                $stmt->execute([$scope['termStart'], $scope['termEnd']]);
                $rows = $stmt->fetchAll();
                if (!empty($rows)) {
                    return $rows;
                }
            }

            return $db->query("
                SELECT e.id, e.title, e.date_start,
                       COUNT(a.id) AS applications
                FROM exams e
                LEFT JOIN applications a ON a.exam_id = e.id
                GROUP BY e.id, e.title, e.date_start
                ORDER BY e.date_start DESC
                LIMIT 8
            ")->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
