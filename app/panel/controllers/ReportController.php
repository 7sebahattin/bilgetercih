<?php
/**
 * ReportController — Merkezi Raporlar Modülü
 *
 * GET /panel/raporlar?tab=kasa&baslangic=...&bitis=...
 * GET /panel/raporlar?tab=alacaklar
 * GET /panel/raporlar?tab=ogrenciler&class_id=5&status=active
 * GET /panel/raporlar?tab=devamsizlik&class_id=5&baslangic=...&bitis=...&min_yuzde=20
 * GET /panel/raporlar?tab=kasa&export=csv&...   → CSV indir
 */
class ReportController extends PanelController
{
    private const VALID_TABS = ['kasa', 'alacaklar', 'ogrenciler', 'devamsizlik'];

    /** Ekranda sayfa başına satır (Aşama 4). Excel indir her zaman tüm satırları verir. */
    private const PAGE_SIZE = 100;

    /**
     * Görünen sekmeler (saf, v85): kasa ve alacaklar finans verisidir (`finance_read`); Kasa Defteri açıkken
     * muhasebeci geçmiş kasa toplamını görmez (v78 kuralı).
     * @return list<string>
     */
    public static function visibleTabs(bool $canFinance, bool $ledgerLimited): array
    {
        return array_values(array_filter(self::VALID_TABS, static fn (string $t): bool => match ($t) {
            'kasa'      => $canFinance && !$ledgerLimited,
            'alacaklar' => $canFinance,
            default     => true,
        }));
    }

    /** ?sayfa= → [page, offset] */
    private function pageParams(): array
    {
        $page = max(1, (int) ($_GET['sayfa'] ?? 1));
        return [$page, ($page - 1) * self::PAGE_SIZE];
    }

    /** Sayfalama bilgisini görünüme verilecek diziye çevirir; sayfa aralık dışındaysa son sayfaya çeker. */
    private function pageInfo(int $total, int $page): array
    {
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page  = min($page, $pages);
        return [
            'report_total'  => $total,
            'report_page'   => $page,
            'report_pages'  => $pages,
            'report_offset' => ($page - 1) * self::PAGE_SIZE,
        ];
    }

    /** Tüm satırları alınmış (toplam/özet gereken) raporu ekranda sayfalara böler. */
    private function slicePage(array $rows): array
    {
        [$page] = $this->pageParams();
        $info   = $this->pageInfo(count($rows), $page);
        return [array_slice($rows, $info['report_offset'], self::PAGE_SIZE), $info];
    }

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu']);
        Auth::requirePermission('reports_read');
        $db  = Database::getInstance()->getConnection();

        $tabs = self::visibleTabs(Auth::can('finance_read'), CashLedger::limited($db));
        $tab  = in_array($_GET['tab'] ?? '', $tabs, true) ? $_GET['tab'] : $tabs[0];

        // CSV export isteği
        if (isset($_GET['export']) && $_GET['export'] === 'csv') {
            Auth::requirePermission('reports_export');
            $this->exportCsv($db, $tab);
            return;
        }

        $base    = defined('APP_BASE') ? APP_BASE : '';
        $classes = $db->query(
            "SELECT id, name FROM classes WHERE is_active = 1 ORDER BY name"
        )->fetchAll();

        $tabData = [];
        switch ($tab) {
            case 'kasa':        $tabData = $this->tabKasa($db);        break;
            case 'alacaklar':   $tabData = $this->tabAlacaklar($db);   break;
            case 'ogrenciler':  $tabData = $this->tabOgrenciler($db);  break;
            case 'devamsizlik': $tabData = $this->tabDevamsizlik($db); break;
        }

        $this->view('reports/index', array_merge(
            compact('tab', 'tabs', 'base', 'classes'),
            $tabData
        ));
    }

    // ── KASA ─────────────────────────────────────────────────────────
    private function tabKasa(\PDO $db): array
    {
        $baslangic = trim($_GET['baslangic'] ?? date('Y-m-01'));
        $bitis     = trim($_GET['bitis']     ?? date('Y-m-d'));
        if (!strtotime($baslangic)) $baslangic = date('Y-m-01');
        if (!strtotime($bitis))     $bitis     = date('Y-m-d');

        // v27: iptal edilen (Finans v2) ödemeler sayılmaz
        $pq   = FinanceCash::paySql($db, 'p');
        $stmt = $db->prepare("
            SELECT
                p.payment_date,
                COUNT(p.id) AS islem,
                SUM(p.amount_paid) AS toplam,
                SUM(CASE WHEN p.payment_method='nakit'          THEN p.amount_paid ELSE 0 END) AS nakit,
                SUM(CASE WHEN p.payment_method='kart'           THEN p.amount_paid ELSE 0 END) AS kart,
                SUM(CASE WHEN p.payment_method IN('havale','eft') THEN p.amount_paid ELSE 0 END) AS havale,
                SUM(CASE WHEN p.payment_method IS NULL OR p.payment_method NOT IN('nakit','kart','havale','eft') THEN p.amount_paid ELSE 0 END) AS diger
            FROM payments p
            WHERE p.payment_date BETWEEN ? AND ? AND {$pq['active']}
            GROUP BY p.payment_date
            ORDER BY p.payment_date DESC
        ");
        $stmt->execute([$baslangic, $bitis]);
        $rows = $stmt->fetchAll();

        $kasa_totals = ['toplam' => 0.0, 'nakit' => 0.0, 'kart' => 0.0,
                        'havale' => 0.0, 'diger' => 0.0, 'islem' => 0];
        foreach ($rows as $r) {
            $kasa_totals['toplam'] += $r['toplam'];
            $kasa_totals['nakit']  += $r['nakit'];
            $kasa_totals['kart']   += $r['kart'];
            $kasa_totals['havale'] += $r['havale'];
            $kasa_totals['diger']  += $r['diger'];
            $kasa_totals['islem']  += $r['islem'];
        }

        // Son 12 ay trendi (chart verisi — spark için)
        $trend = $db->query("
            SELECT DATE_FORMAT(payment_date,'%Y-%m') AS ay,
                   SUM(amount_paid) AS toplam
            FROM payments p
            WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) AND {$pq['active']}
            GROUP BY ay ORDER BY ay ASC
        ")->fetchAll();

        return compact('rows', 'kasa_totals', 'baslangic', 'bitis', 'trend');
    }

    // ── ALACAKLAR ────────────────────────────────────────────────────
    private function tabAlacaklar(\PDO $db, bool $paged = true): array
    {
        // Seçili dönemin sözleşmelerine ait taksitler; ?tum=1 → tüm dönemler (devreden eski borçlar dahil)
        $allTerms = (($_GET['tum'] ?? '') === '1');
        $termId   = $allTerms ? null : TermController::activeTermId();
        $stmt = $db->prepare("
            SELECT
                u.id AS student_id,
                CONCAT(u.first_name,' ',u.last_name) AS ogrenci_adi,
                sp.student_number,
                cl.name    AS sinif,
                u.phone,
                COUNT(i.id)                        AS geciken_taksit,
                SUM(i.remaining_amount)            AS kalan_borc,
                MIN(i.due_date)                    AS en_eski_vade,
                DATEDIFF(CURDATE(), MIN(i.due_date)) AS max_gecikme_gun
            FROM installments i
            JOIN users u                ON u.id  = i.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl           ON cl.id = ce.class_id
            WHERE i.status IN('overdue','partial')
              AND i.due_date < CURDATE()
              AND i.remaining_amount > 0
              AND (:t1 IS NULL OR i.contract_id IN (SELECT id FROM contracts WHERE term_id = :t2))
            GROUP BY i.student_id
            ORDER BY kalan_borc DESC
        ");
        $stmt->execute([':t1' => $termId, ':t2' => $termId]);
        $alacaklar = $stmt->fetchAll();

        $alacak_totals = [
            'toplam_borc'    => array_sum(array_column($alacaklar, 'kalan_borc')),
            'toplam_ogrenci' => count($alacaklar),
            'toplam_taksit'  => array_sum(array_column($alacaklar, 'geciken_taksit')),
        ];

        $alacak_term_scoped = $termId !== null;
        $alacak_term_name   = (string) (TermController::activeTerm()['name'] ?? '');

        $pageInfo = [];
        if ($paged) {
            [$alacaklar, $pageInfo] = $this->slicePage($alacaklar);
        }

        return compact('alacaklar', 'alacak_totals', 'alacak_term_scoped', 'alacak_term_name') + $pageInfo;
    }

    // ── ÖĞRENCİLER ───────────────────────────────────────────────────
    private function tabOgrenciler(\PDO $db, bool $paged = true): array
    {
        $filterClass  = (int)($_GET['class_id'] ?? 0);
        $filterStatus = in_array($_GET['ostatus'] ?? '', ['active', 'passive'])
                        ? ($_GET['ostatus'] ?? '') : '';

        $from = "
            FROM users u
            JOIN roles r ON r.id = u.role_id AND r.name = 'ogrenci'
            LEFT JOIN student_profiles  sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes           cl ON cl.id = ce.class_id
            WHERE (:class_id = 0 OR ce.class_id = :class_id2)
              AND (:status = '' OR u.status = :status2)
        ";
        $binds = [
            ':class_id'  => $filterClass,
            ':class_id2' => $filterClass,
            ':status'    => $filterStatus,
            ':status2'   => $filterStatus,
        ];

        // Özet kartları tüm satırlar üzerinden tek toplama sorgusuyla (Aşama 4)
        $sum = $db->prepare("
            SELECT COUNT(*) AS toplam,
                   COALESCE(SUM(u.status = 'active'), 0)  AS aktif,
                   COALESCE(SUM(u.status <> 'active'), 0) AS pasif
            $from
        ");
        $sum->execute($binds);
        $agg = $sum->fetch() ?: [];
        $ogr_summary = [
            'toplam' => (int) ($agg['toplam'] ?? 0),
            'aktif'  => (int) ($agg['aktif'] ?? 0),
            'pasif'  => (int) ($agg['pasif'] ?? 0),
        ];

        $sql = "
            SELECT
                u.id, u.first_name, u.last_name, u.phone, u.status,
                u.created_at AS kayit_tarihi,
                sp.student_number, sp.school_grade,
                cl.name AS sinif_adi,
                ce.enrolled_at
            $from
            ORDER BY cl.name, u.last_name, u.first_name, u.id
        ";

        $pageInfo = [];
        if ($paged) {
            [$page] = $this->pageParams();
            $pageInfo = $this->pageInfo($ogr_summary['toplam'], $page);
            $sql .= ' LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (int) $pageInfo['report_offset'];
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($binds);
        $ogr_rows = $stmt->fetchAll();

        return compact('ogr_rows', 'ogr_summary', 'filterClass', 'filterStatus') + $pageInfo;
    }

    // ── DEVAMSIZLIK ───────────────────────────────────────────────────
    private function tabDevamsizlik(\PDO $db, bool $paged = true): array
    {
        $filterClass     = (int)($_GET['class_id'] ?? 0);
        require_once __DIR__ . '/AttendanceController.php';
        $filterBaslangic = AttendanceController::dayOr($_GET['dbaslangic'] ?? null, date('Y-m-01'));
        $filterBitis     = AttendanceController::dayOr($_GET['dbitis'] ?? null, date('Y-m-d'));
        $filterMinYuzde  = max(0, min(100, (int)($_GET['min_yuzde'] ?? 0)));

        $stmt = $db->prepare("
            SELECT
                ar.student_id,
                CONCAT(u.first_name,' ',u.last_name) AS ogrenci_adi,
                sp.student_number,
                cl.name AS sinif,
                COUNT(ar.id)                                        AS toplam_ders,
                SUM(ar.status = 'present')                          AS katildi,
                SUM(ar.status = 'absent')                           AS devamsiz,
                SUM(ar.status = 'late')                             AS gec_geldi,
                SUM(ar.status = 'excused')                          AS mazeret,
                ROUND(SUM(ar.status='absent') / COUNT(ar.id)*100,1) AS devamsizlik_yuzde
            FROM attendance_records ar
            JOIN attendance_sessions s ON s.id = ar.session_id
            JOIN users u               ON u.id = ar.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN classes cl           ON cl.id = (
                CASE WHEN :class_id > 0 THEN :class_id ELSE s.class_id END
            )
            WHERE s.session_date BETWEEN :bas AND :bit
              AND (:class_id2 = 0 OR s.class_id = :class_id2)
            GROUP BY ar.student_id
            HAVING devamsizlik_yuzde >= :min_yuzde
            ORDER BY devamsizlik_yuzde DESC
        ");
        $stmt->execute([
            ':class_id'  => $filterClass,
            ':class_id2' => $filterClass,
            ':bas'        => $filterBaslangic,
            ':bit'        => $filterBitis,
            ':min_yuzde'  => $filterMinYuzde,
        ]);
        $dev_rows  = $stmt->fetchAll();
        $dev_total = count($dev_rows);

        $pageInfo = [];
        if ($paged) {
            [$dev_rows, $pageInfo] = $this->slicePage($dev_rows);
        }

        return compact('dev_rows', 'dev_total', 'filterClass', 'filterBaslangic', 'filterBitis', 'filterMinYuzde') + $pageInfo;
    }

    // ── CSV EXPORT ────────────────────────────────────────────────────
    private function exportCsv(\PDO $db, string $tab): void
    {
        @set_time_limit(120);
        $filename = 'rapor_' . $tab . '_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        echo "\xEF\xBB\xBF";   // UTF-8 BOM for Excel

        $out = fopen('php://output', 'w');

        switch ($tab) {
            case 'kasa':
                $d = $this->tabKasa($db);
                fputcsv($out, ['Tarih','İşlem Sayısı','Toplam (₺)','Nakit','Kart','Havale/EFT','Diğer'], ';');
                foreach ($d['rows'] as $r) {
                    fputcsv($out, [
                        $r['payment_date'], $r['islem'],
                        number_format($r['toplam'],2,',','.'),
                        number_format($r['nakit'],2,',','.'),
                        number_format($r['kart'],2,',','.'),
                        number_format($r['havale'],2,',','.'),
                        number_format($r['diger'],2,',','.'),
                    ], ';');
                }
                $t = $d['kasa_totals'];
                fputcsv($out, ['TOPLAM', $t['islem'],
                    number_format($t['toplam'],2,',','.'),
                    number_format($t['nakit'],2,',','.'),
                    number_format($t['kart'],2,',','.'),
                    number_format($t['havale'],2,',','.'),
                    number_format($t['diger'],2,',','.'),
                ], ';');
                break;

            case 'alacaklar':
                $d = $this->tabAlacaklar($db, false);
                fputcsv($out, ['Öğrenci','Öğrenci No','Sınıf','Telefon',
                               'Geciken Taksit','Kalan Borç (₺)','En Eski Vade','Max Gecikme (Gün)'], ';');
                foreach ($d['alacaklar'] as $r) {
                    fputcsv($out, [
                        $r['ogrenci_adi'], $r['student_number'] ?? '',
                        $r['sinif'] ?? '', Phone::display($r['phone'] ?? ''),
                        $r['geciken_taksit'],
                        number_format($r['kalan_borc'],2,',','.'),
                        $r['en_eski_vade'],
                        $r['max_gecikme_gun'],
                    ], ';');
                }
                break;

            case 'ogrenciler':
                $d = $this->tabOgrenciler($db, false);
                fputcsv($out, ['Öğrenci No','Ad Soyad','Sınıf','Sınıf Seviyesi',
                               'Telefon','Durum','Kayıt Tarihi'], ';');
                foreach ($d['ogr_rows'] as $r) {
                    fputcsv($out, [
                        $r['student_number'] ?? '',
                        $r['first_name'] . ' ' . $r['last_name'],
                        $r['sinif_adi'] ?? '',
                        $r['school_grade'] ?? '',
                        Phone::display($r['phone'] ?? ''),
                        $r['status'] === 'active' ? 'Aktif' : 'Pasif',
                        date('d.m.Y', strtotime($r['kayit_tarihi'])),
                    ], ';');
                }
                break;

            case 'devamsizlik':
                $d = $this->tabDevamsizlik($db, false);
                fputcsv($out, ['Öğrenci','Öğrenci No','Sınıf','Toplam Ders',
                               'Katıldı','Devamsız','Geç Geldi','Mazeret','Devamsızlık %'], ';');
                foreach ($d['dev_rows'] as $r) {
                    fputcsv($out, [
                        $r['ogrenci_adi'],
                        $r['student_number'] ?? '',
                        $r['sinif'] ?? '',
                        $r['toplam_ders'],
                        $r['katildi'],
                        $r['devamsiz'],
                        $r['gec_geldi'],
                        $r['mazeret'],
                        $r['devamsizlik_yuzde'] . '%',
                    ], ';');
                }
                break;
        }

        fclose($out);
        exit;
    }
}
