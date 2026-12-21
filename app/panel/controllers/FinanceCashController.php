<?php
/**
 * FinanceCashController — Kasa ve cari (Finans v2, Aşama 5c)
 *
 * GET  /panel/kasa                         → index()          Günlük kasa: hesap kartları + hareketler (?tarih=, ?hesap=)
 * POST /panel/kasa/hareket                 → storeManual()    Elle giriş/çıkış (finance_create)
 * POST /panel/kasa/hareket/{id}/iptal      → voidManual()     Elle kaydı iptal (finance_payment_void + gerekçe)
 * POST /panel/kasa/transfer                → storeTransfer()  Hesaplar arası transfer (finance_create)
 * POST /panel/kasa/transfer/{id}/iptal     → voidTransfer()   Transfer iptali (finance_payment_void + gerekçe)
 * POST /panel/kasa/kapat                   → close()          Gün sonu kapanışı (finance_cash_close)
 * POST /panel/kasa/kapanis/{id}/ac         → reopen()         Son kapanışı yeniden aç (finance_cash_reopen + gerekçe)
 * GET  /panel/kasa/kapanis/{id}            → closingPrint()   Kapanış fişi (yazdırılabilir)
 * GET  /panel/finans/borclular             → debtors()        Borçlular listesi (?gecikmis=1, ?sube=, ?ara=, ?excel=1)
 * GET  /panel/finans/tahsilatlar           → collections()    Tahsilatlar (?bas=, ?bit=, ?hesap=, ?excel=1)
 * GET  /panel/kasa/rapor                   → report()         Kasa raporu (?bas=, ?bit=, ?hesap=, ?kaynak=, ?yontem=, ?kategori=, ?iptal=, ?excel=1)
 * GET  /panel/kasa/farklar                 → diffs()          Açık / fazla geçmişi (?bas=, ?bit=, ?hesap=, ?excel=1)
 *
 * Kapanmış güne hareket yazılamaz (FinanceCash::assertOpen). Tutarlar tam lira; serbest metin Türkçe BÜYÜK HARF.
 * Masaüstünde finans PIN'i ister (PinLock::FINANCE_PATTERN: kasa, finans).
 */
class FinanceCashController extends PanelController
{
    public const ROLES      = ['admin', 'yonetici', 'muhasebe'];
    public const READ_ROLES = ['admin', 'yonetici', 'muhasebe', 'kurucu'];
    private const BACK      = '/panel/kasa';

    // ----------------------------------------------------------------
    // KASA
    // ----------------------------------------------------------------

    public function index(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_read');
        $db    = Database::getInstance()->getConnection();
        $ready = FinanceCash::ready($db);
        $today = date('Y-m-d');
        $date  = FinanceV2::validDate((string) $this->query('tarih', '')) ?? $today;
        if ($date > $today) {
            $date = $today;
        }
        $accountId = (int) $this->query('hesap', 0);

        $data = [
            'page_title' => 'Kasa',
            'ready'      => $ready,
            'date'       => $date,
            'today'      => $today,
            'accountId'  => $accountId,
        ];
        if ($ready) {
            $moves    = FinanceCash::movements($db, $date);
            $accounts = FinanceCash::dayAccounts($db, $date, $moves);
            $until    = FinanceCash::lockedUntil($db);
            $closing  = FinanceCash::closingFor($db, $date);
            $last     = $until !== null ? FinanceCash::closingFor($db, $until) : null;
            $shown    = FinanceCashReport::annotate($db, $accountId > 0 ? array_values(array_filter($moves, static fn(array $m): bool => (int) $m['account_id'] === $accountId)) : $moves);
            $data += [
                'moves'       => $shown,
                'breakdown'   => FinanceCashReport::breakdown($shown),
                'accounts'    => $accounts,
                'allAccounts' => FinanceV2::cashAccounts($db, true),
                'lockedUntil' => $until,
                'locked'      => $until !== null && $date <= $until,
                'closing'     => $closing,
                'lastClosing' => $last,
                'unclosed'    => FinanceCash::unclosedDays($db, $today),
                'recent'      => FinanceCash::recentClosings($db, 8),
                'categories'  => $this->expenseCategories($db),
                'canCreate'   => Auth::can('finance_create'),
                'canVoid'     => Auth::can('finance_payment_void'),
                'canClose'    => Auth::can('finance_cash_close'),
                'canReopen'   => Auth::can('finance_cash_reopen'),
                'canExpense'  => Auth::can('expenses_create') && FinanceCash::linkReady($db, 'expenses'),
            ];
        }
        $this->view('finance/cash', $data);
    }

    public function storeManual(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın
        $db   = $this->guardReady();
        $date = $this->postDate();
        $back = self::BACK . '?tarih=' . $date;
        $dir  = ($_POST['direction'] ?? '') === 'cikis' ? 'cikis' : 'giris';
        $amount = FinanceV2::parseLira($_POST['amount'] ?? '');
        $desc   = FinancePayments::upper(trim((string) ($_POST['description'] ?? '')));
        $account = $this->account($db, (int) ($_POST['account_id'] ?? 0), $back);
        if ($amount <= 0 || $amount > FinanceCash::MAX_AMOUNT) {
            $this->fail($back, 'Tutar geçerli bir tam lira tutarı olmalı.');
        }
        if (mb_strlen($desc) < 3) {
            $this->fail($back, 'Kaydın açıklamasını yazın (ne için giriş/çıkış yapıldığı).');
        }
        try {
            $id = FinanceCash::addMovement($db, (int) $account['id'], $date, $dir, $amount, 'manuel', null, null, $desc, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Kayıt yazılamadı.' . $this->errorDetail($e, 'FinanceCash manual'));
        }
        AuditService::log('FINANCE_CASH_MANUAL', 'finance', 'cash_movement', $id, null, [
            'account' => $account['name'], 'direction' => $dir, 'amount' => $amount, 'date' => $date, 'description' => $desc,
        ]);
        $this->flash('success', FinanceV2::money($amount) . ($dir === 'giris' ? ' giriş' : ' çıkış') . ' kaydedildi (' . $account['name'] . ').');
        $this->redirect($back);
    }

    public function voidManual(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_payment_void');
        CSRF::verifyOrFail();
        $db     = $this->guardReady();
        $back   = $this->backDate();
        $reason = $this->reason($back);
        try {
            $m = FinanceCash::voidManual($db, (int) ($params['id'] ?? 0), $reason, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Kayıt iptal edilemedi.' . $this->errorDetail($e, 'FinanceCash voidManual'));
        }
        AuditService::log('FINANCE_CASH_MANUAL_VOID', 'finance', 'cash_movement', (int) $m['id'],
            ['is_void' => 0, 'amount' => (float) $m['amount'], 'direction' => $m['direction']],
            ['is_void' => 1, 'reason' => $reason]);
        $this->flash('success', 'Kayıt iptal edildi.');
        $this->redirect($back);
    }

    public function storeTransfer(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın
        $db     = $this->guardReady();
        $date   = $this->postDate();
        $back   = self::BACK . '?tarih=' . $date;
        $from   = $this->account($db, (int) ($_POST['from_account_id'] ?? 0), $back);
        $to     = $this->account($db, (int) ($_POST['to_account_id'] ?? 0), $back);
        $amount = FinanceV2::parseLira($_POST['amount'] ?? '');
        $note   = FinancePayments::upper(trim((string) ($_POST['note'] ?? '')));
        try {
            $tid = FinanceCash::transfer($db, (int) $from['id'], (int) $to['id'], $amount, $date, $note, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Transfer kaydedilemedi.' . $this->errorDetail($e, 'FinanceCash transfer'));
        }
        AuditService::log('FINANCE_CASH_TRANSFER', 'finance', 'cash_transfer', $tid, null, [
            'from' => $from['name'], 'to' => $to['name'], 'amount' => $amount, 'date' => $date, 'note' => $note,
        ]);
        $this->flash('success', FinanceV2::money($amount) . ' transfer edildi: ' . $from['name'] . ' → ' . $to['name'] . '.');
        $this->redirect($back);
    }

    public function voidTransfer(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_payment_void');
        CSRF::verifyOrFail();
        $db     = $this->guardReady();
        $back   = $this->backDate();
        $reason = $this->reason($back);
        try {
            $t = FinanceCash::voidTransfer($db, (int) ($params['id'] ?? 0), $reason, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Transfer iptal edilemedi.' . $this->errorDetail($e, 'FinanceCash voidTransfer'));
        }
        AuditService::log('FINANCE_CASH_TRANSFER_VOID', 'finance', 'cash_transfer', (int) $t['id'],
            ['is_void' => 0, 'amount' => (float) $t['amount']], ['is_void' => 1, 'reason' => $reason]);
        $this->flash('success', 'Transfer iptal edildi.');
        $this->redirect($back);
    }

    // ----------------------------------------------------------------
    // GÜN SONU
    // ----------------------------------------------------------------

    public function close(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_cash_close');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın
        $db   = $this->guardReady();
        $date = $this->postDate();
        $back = self::BACK . '?tarih=' . $date;
        $counted = is_array($_POST['counted'] ?? null) ? $_POST['counted'] : [];
        $clean = [];
        foreach ($counted as $aid => $v) {
            $clean[(int) $aid] = is_scalar($v) ? (string) $v : '';
        }
        $note = FinancePayments::upper(trim((string) ($_POST['note'] ?? '')));
        try {
            $res = FinanceCash::closeDay($db, $date, $clean, $note, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Gün kapatılamadı.' . $this->errorDetail($e, 'FinanceCash close'));
        }
        AuditService::log('FINANCE_CASH_CLOSE', 'finance', 'cash_closing', $res['id'], null, [
            'date' => $date, 'difference' => $res['diff'], 'note' => $note, 'lines' => $res['lines'],
        ]);
        $msg = date('d.m.Y', strtotime($date)) . ' kasa günü kapatıldı.';
        if ($res['diff'] > 0) {
            $msg .= ' ' . FinanceV2::money($res['diff']) . ' sayım farkı kasaya işlendi.';
        }
        $this->flash('success', $msg);
        $this->redirect($back . '&kapanis=' . $res['id']);
    }

    public function reopen(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_cash_reopen');
        CSRF::verifyOrFail();
        $db     = $this->guardReady();
        $back   = $this->backDate();
        $reason = $this->reason($back, 'Günü yeniden açma gerekçesini yazın.');
        try {
            $c = FinanceCash::reopenDay($db, (int) ($params['id'] ?? 0), $reason, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Gün yeniden açılamadı.' . $this->errorDetail($e, 'FinanceCash reopen'));
        }
        AuditService::log('FINANCE_CASH_REOPEN', 'finance', 'cash_closing', (int) $c['id'],
            ['close_date' => $c['close_date'], 'reopened' => false], ['reopened' => true, 'reason' => $reason]);
        $this->flash('success', date('d.m.Y', strtotime((string) $c['close_date'])) . ' kasa günü yeniden açıldı.');
        $this->redirect(self::BACK . '?tarih=' . $c['close_date']);
    }

    public function closingPrint(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_read');
        $db = $this->guardReady();
        $c  = FinanceCash::closingById($db, (int) ($params['id'] ?? 0));
        if (!$c) {
            $this->fail(self::BACK, 'Kapanış bulunamadı.');
        }
        AuditService::log('FINANCE_CASH_CLOSE_PRINT', 'finance', 'cash_closing', (int) $c['id'], null, ['date' => $c['close_date']]);
        $moves = FinanceCashReport::annotate($db, array_values(array_filter(FinanceCash::movements($db, (string) $c['close_date']), static fn(array $m): bool => (int) $m['is_void'] === 0)));
        $this->view('finance/cash_closing_print', [
            'closing'   => $c,
            'inst'      => FinancePayments::institution($db),
            'moves'     => $moves,
            'breakdown' => FinanceCashReport::breakdown($moves),
        ], false);
    }

    // ----------------------------------------------------------------
    // BORÇLULAR & TAHSİLATLAR
    // ----------------------------------------------------------------

    public function debtors(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_read');
        $db     = Database::getInstance()->getConnection();
        $ready  = FinanceCash::ready($db);
        $termId = TermController::activeTermId();
        $f = [
            'only_overdue' => $this->query('gecikmis', '') === '1',
            'class_id'     => (int) $this->query('sube', 0),
            'search'       => trim((string) $this->query('ara', '')),
        ];
        $rows = $ready ? FinanceCash::debtors($db, $termId, $f) : [];

        if ($ready && $this->query('excel', '') === '1') {
            Auth::requirePermission('finance_export');
            AuditService::log('FINANCE_DEBTORS_EXPORT', 'finance', 'report', null, null, ['count' => count($rows)]);
            require_once APP_ROOT . '/core/XlsxHelper.php';
            $out = [['Öğrenci', 'Şube', 'Telefon', 'Ücret', 'Ödenen', 'Kalan', 'Geciken', 'En eski gecikme (gün)', 'Son ödeme']];
            foreach ($rows as $r) {
                $out[] = [
                    $r['student_name'], $r['class_name'] ?? '', Phone::display($r['phone'] ?? ''),
                    (int) round((float) $r['agreed']), (int) round((float) $r['paid']), (int) round((float) $r['remaining']),
                    (int) round((float) $r['overdue']), $r['overdue_days'] ?: '', $r['last_payment'] ? date('d.m.Y', strtotime((string) $r['last_payment'])) : '',
                ];
            }
            XlsxHelper::download($out, 'borclular_' . date('Y-m-d'));
        }

        $this->view('finance/debtors', [
            'page_title' => 'Borçlular',
            'ready'      => $ready,
            'rows'       => $rows,
            'totals'     => FinanceCash::debtorTotals($rows),
            'filters'    => $f,
            'classes'    => $ready ? $this->classes($db, $termId) : [],
            'termName'   => TermController::activeTerm()['name'] ?? null,
            'canSms'     => $canSms = ($ready && self::canManualSms($db)),
            'smsText'    => $canSms ? FinanceReminders::settings($db)['manual_text'] : '',
        ]);
    }

    /** Elle / toplu veli SMS'i (5d) bu kullanıcıya açık mı? */
    private static function canManualSms(\PDO $db): bool
    {
        return class_exists('FinanceReminders') && FinanceReminders::ready($db)
            && Auth::roleGate(['admin', 'yonetici', 'muhasebe', 'kurucu']) && Auth::can('finance_sms');
    }

    public function collections(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_read');
        $db    = Database::getInstance()->getConnection();
        $ready = FinanceCash::ready($db);
        $today = date('Y-m-d');
        $from  = FinanceV2::validDate((string) $this->query('bas', '')) ?? date('Y-m-01');
        $to    = FinanceV2::validDate((string) $this->query('bit', '')) ?? $today;
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $accountId = (int) $this->query('hesap', 0);
        $res = $ready ? FinanceCash::collections($db, $from, $to, ['account_id' => $accountId]) : ['rows' => [], 'by_method' => [], 'by_account' => [], 'by_user' => [], 'totals' => FinanceCash::collectionTotals([])['totals']];

        if ($ready && $this->query('excel', '') === '1') {
            Auth::requirePermission('finance_export');
            AuditService::log('FINANCE_COLLECTIONS_EXPORT', 'finance', 'report', null, null, ['from' => $from, 'to' => $to, 'count' => count($res['rows'])]);
            require_once APP_ROOT . '/core/XlsxHelper.php';
            $out = [['Tarih', 'Tür', 'Makbuz', 'Öğrenci', 'Yöntem', 'Hesap', 'Tutar', 'Durum', 'İşlemi yapan']];
            foreach ($res['rows'] as $r) {
                $iade = $r['kind'] === 'iade';
                $out[] = [
                    op_stamp((string) $r['tarih'], (string) ($r['olusturma'] ?? '')), $iade ? 'Geri ödeme' : 'Tahsilat', $r['receipt'] ?? '',
                    $r['student_name'] ?? '', $r['method_name'] ?? '', $r['account_name'] ?? '',
                    ($iade ? -1 : 1) * (int) round((float) $r['amount']), (int) $r['is_void'] === 1 ? 'İptal' : '', $r['user_name'] ?? '',
                ];
            }
            XlsxHelper::download($out, 'tahsilatlar_' . $from . '_' . $to);
        }

        $this->view('finance/collections', [
            'page_title' => 'Tahsilatlar',
            'ready'      => $ready,
            'from'       => $from,
            'to'         => $to,
            'accountId'  => $accountId,
            'accounts'   => $ready ? FinanceV2::cashAccounts($db) : [],
        ] + $res);
    }

    // ----------------------------------------------------------------
    // KASA RAPORLARI (v72)
    // ----------------------------------------------------------------

    /** Kasa raporu: tarih aralığındaki tüm kasa/banka hareketleri, süzgeçli; iptaller ayrı işaretli. */
    public function report(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_read');
        $db    = Database::getInstance()->getConnection();
        $ready = FinanceCash::ready($db);
        [$from, $to] = $this->range();
        $f = FinanceCashReport::normFilters([
            'account_id'  => $this->query('hesap', 0),
            'source'      => $this->query('kaynak', ''),
            'method_id'   => $this->query('yontem', 0),
            'category_id' => $this->query('kategori', 0),
            'iptal'       => $this->query('iptal', ''),
        ]);
        $res = $ready ? FinanceCashReport::report($db, $from, $to, $f) : ['rows' => [], 'breakdown' => FinanceCashReport::breakdown([])];

        if ($ready && $this->query('excel', '') === '1') {
            Auth::requirePermission('finance_export');
            AuditService::log('FINANCE_CASH_REPORT_EXPORT', 'finance', 'report', null, null, ['from' => $from, 'to' => $to, 'count' => count($res['rows'])] + $f);
            require_once APP_ROOT . '/core/XlsxHelper.php';
            XlsxHelper::download(FinanceCashReport::excelRows($res['rows']), 'kasa_raporu_' . $from . '_' . $to);
        }

        $page  = max(1, (int) $this->query('sayfa', 1));
        $total = count($res['rows']);
        $pages = max(1, (int) ceil($total / FinanceCashReport::PAGE_SIZE));
        $page  = min($page, $pages);
        $this->view('finance/cash_report', [
            'page_title' => 'Kasa Raporu',
            'ready'      => $ready,
            'from'       => $from,
            'to'         => $to,
            'filters'    => $f,
            'rows'       => array_slice($res['rows'], ($page - 1) * FinanceCashReport::PAGE_SIZE, FinanceCashReport::PAGE_SIZE),
            'total'      => $total,
            'page'       => $page,
            'pages'      => $pages,
            'breakdown'  => $res['breakdown'],
            'accounts'   => $ready ? FinanceV2::cashAccounts($db) : [],
            'methods'    => $ready ? FinanceV2::paymentMethods($db) : [],
            'categories' => $this->expenseCategories($db),
            'canExport'  => Auth::can('finance_export'),
        ]);
    }

    /** Açık / fazla geçmişi: gün sonu sayım farkları ve toplamları. */
    public function diffs(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_read');
        $db    = Database::getInstance()->getConnection();
        $ready = FinanceCash::ready($db);
        [$from, $to] = $this->range(date('Y-m-d', strtotime('-89 days')));
        $accountId = max(0, (int) $this->query('hesap', 0));
        $rows = $ready ? FinanceCashReport::closingDiffs($db, $from, $to, $accountId) : [];

        if ($ready && $this->query('excel', '') === '1') {
            Auth::requirePermission('finance_export');
            AuditService::log('FINANCE_CASH_DIFF_EXPORT', 'finance', 'report', null, null, ['from' => $from, 'to' => $to, 'account_id' => $accountId, 'count' => count($rows)]);
            require_once APP_ROOT . '/core/XlsxHelper.php';
            XlsxHelper::download(FinanceCashReport::diffExcelRows($rows), 'kasa_farklari_' . $from . '_' . $to);
        }

        $this->view('finance/cash_diffs', [
            'page_title' => 'Açık / Fazla Geçmişi',
            'ready'      => $ready,
            'from'       => $from,
            'to'         => $to,
            'accountId'  => $accountId,
            'rows'       => $rows,
            'totals'     => FinanceCashReport::diffTotals($rows),
            'accounts'   => $ready ? FinanceV2::cashAccounts($db) : [],
            'canExport'  => Auth::can('finance_export'),
        ]);
    }

    /** ?bas= / ?bit= tarih aralığı (ileri tarih bugüne çekilir, ters aralık düzeltilir). @return array{0:string,1:string} */
    private function range(?string $defaultFrom = null): array
    {
        $today = date('Y-m-d');
        $from  = FinanceV2::validDate((string) $this->query('bas', '')) ?? ($defaultFrom ?? date('Y-m-01'));
        $to    = FinanceV2::validDate((string) $this->query('bit', '')) ?? $today;
        if ($to > $today) {
            $to = $today;
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return [$from, $to];
    }

    // ----------------------------------------------------------------
    // YARDIMCILAR
    // ----------------------------------------------------------------

    private function guardReady(): \PDO
    {
        $db = Database::getInstance()->getConnection();
        if (!FinanceCash::ready($db)) {
            $this->fail(self::BACK, 'Kasa bölümü için Süper Admin → Migrasyon Merkezi\'nde «Finans v2» kartını yeniden çalıştırın.');
        }
        return $db;
    }

    private function postDate(): string
    {
        $today = date('Y-m-d');
        $date  = FinanceV2::validDate((string) ($_POST['date'] ?? '')) ?? $today;
        if ($date > $today) {
            $this->fail(self::BACK, 'İleri bir tarihe kasa kaydı girilemez.');
        }
        return $date;
    }

    private function backDate(): string
    {
        $d = FinanceV2::validDate((string) ($_POST['back_date'] ?? ''));
        return self::BACK . ($d ? '?tarih=' . $d : '');
    }

    private function reason(string $back, string $msg = 'İptal için gerekçe yazın.'): string
    {
        $r = FinancePayments::upper(trim((string) ($_POST['reason'] ?? '')));
        if (mb_strlen($r) < 3) {
            $this->fail($back, $msg);
        }
        return mb_substr($r, 0, 500);
    }

    private function account(\PDO $db, int $id, string $back): array
    {
        $st = $db->prepare("SELECT * FROM cash_accounts WHERE id = ? AND is_active = 1");
        $st->execute([$id]);
        $a = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$a) {
            $this->fail($back, 'Geçerli bir kasa/banka hesabı seçin.');
        }
        return $a;
    }

    private function fail(string $back, string $msg): never
    {
        $this->flash('error', $msg);
        $this->redirect($back);
    }

    private function expenseCategories(\PDO $db): array
    {
        try {
            return $db->query("SELECT id, name FROM expense_categories ORDER BY name")->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function classes(\PDO $db, ?int $termId): array
    {
        try {
            if ($termId) {
                $st = $db->prepare("SELECT DISTINCT cl.id, cl.name FROM contracts c JOIN classes cl ON cl.id = c.class_id WHERE c.term_id = ? ORDER BY cl.name");
                $st->execute([$termId]);
                return $st->fetchAll(\PDO::FETCH_ASSOC);
            }
            return $db->query("SELECT DISTINCT cl.id, cl.name FROM contracts c JOIN classes cl ON cl.id = c.class_id ORDER BY cl.name")->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
