<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/FinanceHelper.php';

/**
 * PrintController — Evrensel Yazdırma Motoru
 *
 * GET /panel/yazdir?type=receipt&id=15
 * GET /panel/yazdir?type=ekstre&student_id=7
 * GET /panel/yazdir?type=yoklama&class_id=3&tarih=2026-03&mode=blank
 * GET /panel/yazdir?type=kasa&baslangic=2026-03-01&bitis=2026-03-31
 *
 * Her çıktı layout=false ile standalone HTML belgesidir.
 */
class PrintController extends PanelController
{
    public function render(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'ogretmen', 'rehberlik']);

        $type = trim($_GET['type'] ?? '');
        $db   = Database::getInstance()->getConnection();
        $base = defined('APP_BASE') ? APP_BASE : '';

        // Letterhead için kurum ayarları
        $sStmt = $db->query("SELECT setting_key, setting_value FROM system_settings");
        $settings = [];
        if ($sStmt) {
            foreach ($sStmt->fetchAll() as $row) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        }
        // Kurum bilgisi Sistem Ayarları › Genel'den (eski adlı kayıtlar dahil, v32)
        require_once APP_ROOT . '/core/SystemSettings.php';
        $settings = SystemSettings::withInstitution($settings);

        $data = compact('settings', 'base');

        switch ($type) {
            case 'receipt':
                Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu']);
                Auth::requirePermission('finance_receipt');
                $data += $this->dataReceipt($db);
                $tpl = 'receipt';
                break;
            case 'ekstre':
                Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu']);
                Auth::requirePermission('finance_read');
                $data += $this->dataEkstre($db);
                $tpl = 'ekstre';
                break;
            case 'yoklama':
                Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'rehberlik']);
                Auth::requirePermission('attendance_read');
                $data += $this->dataYoklama($db);
                $tpl = 'yoklama';
                break;
            case 'kasa':
                Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu']);
                Auth::requirePermission('finance_read');
                if (CashLedger::limited($db)) { // v78: muhasebeci geçmiş kasa toplamını görmez
                    $this->redirect('/panel/yetkisiz');
                }
                $data += $this->dataKasa($db);
                $tpl = 'kasa';
                break;
            default:
                http_response_code(404);
                echo '<!DOCTYPE html><html lang="tr"><body style="font-family:sans-serif;padding:40px">'
                   . '<h2>Geçersiz rapor tipi: <code>' . htmlspecialchars($type) . '</code></h2>'
                   . '<p>Geçerli tipler: receipt, ekstre, yoklama, kasa</p></body></html>';
                exit;
        }

        $this->view('print/' . $tpl, $data, false);
    }

    // ── TAHSİLAT MAKBUZU ─────────────────────────────────────────────
    private function dataReceipt(\PDO $db): array
    {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) $this->abort404('Geçersiz ödeme ID.');

        $stmt = $db->prepare("
            SELECT p.*,
                   i.installment_no, i.due_date,
                   i.amount        AS inst_amount,
                   i.remaining_amount,
                   p.is_partial,
                   u.first_name, u.last_name,
                   sp.student_number,
                   cl.name  AS class_name,
                   CONCAT(col.first_name,' ',col.last_name) AS collector_name
            FROM payments p
            JOIN installments i   ON i.id  = p.installment_id
            JOIN users        u   ON u.id  = i.student_id
            LEFT JOIN student_profiles  sp  ON sp.user_id  = u.id
            LEFT JOIN class_enrollments ce  ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes            cl  ON cl.id = ce.class_id
            LEFT JOIN users              col ON col.id = p.collected_by
            WHERE p.id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $payment = $stmt->fetch();
        if (!$payment) $this->abort404('Ödeme kaydı bulunamadı.');

        return compact('payment');
    }

    // ── FİNANSAL EKSTRE ──────────────────────────────────────────────
    private function dataEkstre(\PDO $db): array
    {
        FinanceHelper::syncOverdueInstallments($db);
        $studentId = (int)($_GET['student_id'] ?? 0);
        if ($studentId <= 0) $this->abort404('Geçersiz öğrenci ID.');

        $stmtS = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone, u.email,
                   sp.student_number, sp.school_name, sp.school_grade,
                   cl.name AS class_name
            FROM users u
            LEFT JOIN student_profiles  sp ON sp.user_id  = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes           cl ON cl.id = ce.class_id
            WHERE u.id = ? LIMIT 1
        ");
        $stmtS->execute([$studentId]);
        $student = $stmtS->fetch();
        if (!$student) $this->abort404('Öğrenci bulunamadı.');

        // Sözleşme özeti
        $stmtC = $db->prepare("
            SELECT c.id, c.start_date, c.status,
                   c.total_amount, c.discount_amount, c.net_amount,
                   COUNT(i.id) AS taksit_sayi,
                   COALESCE(SUM(CASE
                       WHEN i.status = 'cancelled' THEN COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0)
                       WHEN i.status = 'paid' THEN COALESCE(p_agg.total_paid_via_payments, NULLIF(i.paid_amount, 0), i.amount)
                       ELSE COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0)
                   END), 0) AS toplam_odenen,
                   COALESCE(SUM(CASE
                       WHEN i.status IN ('pending','partial','overdue')
                       THEN GREATEST(0, i.amount - COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0))
                       ELSE 0
                   END), 0) AS toplam_kalan
            FROM contracts c
            LEFT JOIN installments i ON i.contract_id = c.id
            LEFT JOIN (
                SELECT installment_id, SUM(amount_paid) AS total_paid_via_payments
                FROM payments
                GROUP BY installment_id
            ) p_agg ON p_agg.installment_id = i.id
            WHERE c.student_id = ?
            GROUP BY c.id
            ORDER BY c.created_at DESC
        ");
        $stmtC->execute([$studentId]);
        $contracts = $stmtC->fetchAll();

        // Tüm taksit + ödeme detayı (GROUP BY installment_id ile satır çoğalması engellenir)
        $stmtI = $db->prepare("
            SELECT i.id, i.contract_id, i.installment_no,
                   i.due_date, i.amount, i.status,
                   COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0) AS paid_amount,
                   CASE
                       WHEN i.status IN ('pending','partial','overdue')
                       THEN GREATEST(0, i.amount - COALESCE(p_agg.total_paid_via_payments, i.paid_amount, 0))
                       ELSE 0
                   END AS remaining_amount,
                   p_agg.last_payment_id AS payment_id,
                   COALESCE(p_agg.total_paid_via_payments,
                            CASE WHEN i.status = 'paid' THEN COALESCE(NULLIF(i.paid_amount, 0), i.amount) ELSE COALESCE(i.paid_amount, 0) END) AS amount_paid,
                   p_agg.last_payment_date AS payment_date,
                   p.payment_method AS payment_method,
                   p.receipt_no,
                   COALESCE(p.receipt_number, p.receipt_no) AS receipt_number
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
            WHERE i.student_id = ?
            ORDER BY i.due_date ASC, i.installment_no ASC
        ");
        $stmtI->execute([$studentId]);
        $installments = $stmtI->fetchAll();

        $totalContract = array_sum(array_column($contracts, 'net_amount'));
        $totalPaid     = array_sum(array_column($contracts, 'toplam_odenen'));
        $totalRemain   = array_sum(array_column($contracts, 'toplam_kalan'));

        return compact('student', 'contracts', 'installments',
                       'totalContract', 'totalPaid', 'totalRemain');
    }

    // ── YOKLAMA LİSTESİ ──────────────────────────────────────────────
    private function dataYoklama(\PDO $db): array
    {
        $classId = (int)($_GET['class_id'] ?? 0);
        $tarih   = is_string($_GET['tarih'] ?? null) ? trim($_GET['tarih']) : date('Y-m');        // YYYY-MM
        $mode    = ($_GET['mode'] ?? 'blank') === 'filled' ? 'filled' : 'blank';

        if ($classId <= 0) $this->abort404('Geçersiz sınıf ID.');
        // Öğretmen yalnız dersine girdiği şubenin çizelgesini yazdırır (v85)
        if (TeacherScope::applies() && !TeacherScope::canSeeClass($db, (int) Auth::id(), $classId)) {
            $this->redirect('/panel/yetkisiz');
        }
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $tarih)) $tarih = date('Y-m');

        $stmtCl = $db->prepare("SELECT * FROM classes WHERE id = ? LIMIT 1");
        $stmtCl->execute([$classId]);
        $classInfo = $stmtCl->fetch();
        if (!$classInfo) $this->abort404('Sınıf bulunamadı.');

        $stmtSt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, sp.student_number
            FROM class_enrollments ce
            JOIN users u ON u.id = ce.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE ce.class_id = ? AND ce.left_at IS NULL
            GROUP BY u.id, u.first_name, u.last_name, sp.student_number
            ORDER BY u.last_name, u.first_name
        ");
        $stmtSt->execute([$classId]);
        $students = $stmtSt->fetchAll();

        [$yr, $mn] = explode('-', $tarih);
        $firstDay  = mktime(0, 0, 0, (int)$mn, 1, (int)$yr);
        $lastDay   = mktime(0, 0, 0, (int)$mn + 1, 0, (int)$yr);

        $attendanceMap = [];

        if ($mode === 'filled') {
            // Sadece gerçek seans tarihlerini kullan
            $startDate = $tarih . '-01';
            $endDate   = date('Y-m-t', strtotime($startDate));

            $stmtSD = $db->prepare("
                SELECT DISTINCT session_date FROM attendance_sessions
                WHERE class_id = ? AND session_date BETWEEN ? AND ?
                ORDER BY session_date
            ");
            $stmtSD->execute([$classId, $startDate, $endDate]);
            $dates = array_column($stmtSD->fetchAll(), 'session_date');

            if (!empty($students)) {
                $stmtAR = $db->prepare("
                    SELECT ar.student_id, s.session_date, ar.status
                    FROM attendance_records ar
                    JOIN attendance_sessions s ON s.id = ar.session_id
                    WHERE s.class_id = ? AND s.session_date BETWEEN ? AND ?
                ");
                $stmtAR->execute([$classId, $startDate, $endDate]);
                foreach ($stmtAR->fetchAll() as $rec) {
                    // v82: günde birden çok ders var; her dersin durumu ayrı sayılır (sonuncusu öncekini ezmez)
                    $day = &$attendanceMap[$rec['student_id']][$rec['session_date']];
                    $day[$rec['status']] = ($day[$rec['status']] ?? 0) + 1;
                    unset($day);
                }
            }
        } else {
            // Boş liste: ayın tüm hafta içi günleri
            $dates = [];
            for ($d = $firstDay; $d <= $lastDay; $d += 86400) {
                if ((int)date('N', $d) <= 6) {   // 1=Pzt … 6=Cmt
                    $dates[] = date('Y-m-d', $d);
                }
            }
        }

        return compact('classInfo', 'students', 'dates', 'tarih', 'mode', 'attendanceMap');
    }

    // ── KASA RAPORU ──────────────────────────────────────────────────
    private function dataKasa(\PDO $db): array
    {
        $baslangic = trim($_GET['baslangic'] ?? date('Y-m-01'));
        $bitis     = trim($_GET['bitis']     ?? date('Y-m-d'));
        if (!strtotime($baslangic)) $baslangic = date('Y-m-01');
        if (!strtotime($bitis))     $bitis     = date('Y-m-d');

        // Günlük tahsilat kırılımı (v27: iptal edilen Finans v2 ödemeleri sayılmaz; taksite bağlı olmayan ödemeler de listelenir)
        $pq    = FinanceCash::paySql($db, 'p');
        $stmtD = $db->prepare("
            SELECT
                p.payment_date,
                COUNT(p.id) AS islem,
                SUM(p.amount_paid) AS toplam,
                SUM(CASE WHEN p.payment_method = 'nakit'           THEN p.amount_paid ELSE 0 END) AS nakit,
                SUM(CASE WHEN p.payment_method = 'kart'            THEN p.amount_paid ELSE 0 END) AS kart,
                SUM(CASE WHEN p.payment_method IN('havale','eft')  THEN p.amount_paid ELSE 0 END) AS havale,
                SUM(CASE WHEN p.payment_method IS NULL OR p.payment_method NOT IN('nakit','kart','havale','eft') THEN p.amount_paid ELSE 0 END) AS diger
            FROM payments p
            WHERE p.payment_date BETWEEN ? AND ? AND {$pq['active']}
            GROUP BY p.payment_date
            ORDER BY p.payment_date ASC
        ");
        $stmtD->execute([$baslangic, $bitis]);
        $dailyRows = $stmtD->fetchAll();

        // Toplam
        $totals = ['toplam' => 0.0, 'nakit' => 0.0, 'kart' => 0.0,
                   'havale' => 0.0, 'diger' => 0.0, 'islem' => 0];
        foreach ($dailyRows as $r) {
            $totals['toplam'] += $r['toplam'];
            $totals['nakit']  += $r['nakit'];
            $totals['kart']   += $r['kart'];
            $totals['havale'] += $r['havale'];
            $totals['diger']  += $r['diger'];
            $totals['islem']  += $r['islem'];
        }

        // Gider özeti
        $stmtE = $db->prepare("
            SELECT ec.name AS kategori, SUM(e.amount) AS tutar, COUNT(e.id) AS adet
            FROM expenses e
            LEFT JOIN expense_categories ec ON ec.id = e.category_id
            WHERE e.expense_date BETWEEN ? AND ?
            GROUP BY e.category_id
            ORDER BY tutar DESC
        ");
        $stmtE->execute([$baslangic, $bitis]);
        $expenses = $stmtE->fetchAll();
        $totalExpense = array_sum(array_column($expenses, 'tutar'));

        // Ödenmiş personel maaşları (dönem içi)
        $totalSalary = 0.0;
        $salaryCount = 0;
        try {
            $stmtSal = $db->prepare("
                SELECT COALESCE(SUM(net_salary), 0) AS tutar, COUNT(id) AS adet
                FROM staff_salaries
                WHERE paid = 1
                  AND COALESCE(paid_date, CONCAT(month, '-01')) BETWEEN ? AND ?
            ");
            $stmtSal->execute([$baslangic, $bitis]);
            $salRow      = $stmtSal->fetch();
            $totalSalary = (float) ($salRow['tutar'] ?? 0);
            $salaryCount = (int) ($salRow['adet'] ?? 0);
        } catch (\Throwable $e) {
            // staff_salaries tablosu yoksa sessizce devam et
        }

        if ($totalSalary > 0) {
            $expenses[] = [
                'kategori' => 'Personel Maaşları',
                'tutar'    => $totalSalary,
                'adet'     => $salaryCount,
            ];
            $totalExpense += $totalSalary;
        }

        // Bireysel ödeme satırları
        $stmtP = $db->prepare("
            SELECT p.id, p.payment_date, p.created_at, p.amount_paid, p.payment_method,
                   COALESCE(p.receipt_number, p.receipt_no, '—') AS makbuz_no,
                   CONCAT(u.first_name,' ',u.last_name) AS ogrenci_adi,
                   sp.student_number,
                   p_i.installment_no,
                   CONCAT(col.first_name,' ',col.last_name) AS tahsil_eden
            FROM payments p
            {$pq['join']}
            JOIN users        u   ON u.id  = {$pq['student']}
            LEFT JOIN student_profiles sp  ON sp.user_id = u.id
            LEFT JOIN users           col  ON col.id = p.collected_by
            WHERE p.payment_date BETWEEN ? AND ? AND {$pq['active']}
            ORDER BY p.payment_date ASC, p.created_at ASC
        ");
        $stmtP->execute([$baslangic, $bitis]);
        $payments = $stmtP->fetchAll();

        return compact('dailyRows', 'totals', 'expenses', 'totalExpense', 'totalSalary',
                       'payments', 'baslangic', 'bitis');
    }

    // ── YARDIMCI ─────────────────────────────────────────────────────
    private function abort404(string $msg): never
    {
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="tr"><body style="font-family:sans-serif;padding:40px">'
           . '<h2>' . htmlspecialchars($msg) . '</h2></body></html>';
        exit;
    }
}
