<?php
/**
 * FinancePaymentController — Öğrenci kartı Finans sekmesinde ödeme, iade ve kayıt kapatma (Aşama 5b)
 *
 * POST /panel/ogrenci/{id}/finans/odeme                 → storePayment()  Ödeme al (finance_create); çoklu satıra dağıtım, fazlası avans
 * POST /panel/ogrenci/{id}/finans/odeme/{pid}/iptal     → voidPayment()   Ödeme iptali (finance_payment_void + gerekçe; silinmez)
 * POST /panel/ogrenci/{id}/finans/iade                  → storeRefund()   Geri ödeme (finance_refund + gerekçe)
 * POST /panel/ogrenci/{id}/finans/iade/{rid}/iptal      → voidRefund()    Geri ödeme iptali (finance_payment_void + gerekçe)
 * POST /panel/ogrenci/{id}/finans/kapat                 → close()         Kaydı kapat (finance_update; iade varsa ayrıca finance_refund)
 * GET  /panel/ogrenci/{id}/finans/makbuz/{pid}          → receipt()       Tahsilat makbuzu (?bicim=a5|80)
 * GET  /panel/ogrenci/{id}/finans/iade-makbuz/{rid}     → refundReceipt() Geri ödeme makbuzu
 * GET  /panel/ogrenci/{id}/finans/makbuz/{pid}/veri     → receiptData()   WhatsApp resmi için JSON
 * GET  /panel/ogrenci/{id}/finans/iade-makbuz/{rid}/veri→ refundData()
 * POST /panel/ogrenci/{id}/finans/paylas-kayit          → logShare()      Makbuz paylaşımı kaydı (JSON)
 * GET  /panel/ogrenci/{id}/finans/ekstre                → statement()     Hesap ekstresi (yazdırılabilir)
 *
 * Masaüstünde bu yollar finans PIN'i ister (PinLock::FINANCE_PATTERN, ogrenci/{id}/finans).
 * WhatsApp paylaşımı elle yapılır (wa.me / WhatsApp Web); sunucu mesaj göndermez, resim sunucuda saklanmaz.
 */
class FinancePaymentController extends PanelController
{
    public const ROLES = ['admin', 'yonetici', 'muhasebe'];
    public const READ_ROLES = ['admin', 'yonetici', 'muhasebe', 'kurucu'];

    // ----------------------------------------------------------------
    // ÖDEME AL
    // ----------------------------------------------------------------

    public function storePayment(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın
        [$db, $studentId, $student, $contract, $back] = $this->context($params);
        $this->requireOpen($contract, $back);

        $amount = FinanceV2::parseLira($_POST['amount'] ?? '');
        $date   = FinanceV2::validDate((string) ($_POST['payment_date'] ?? '')) ?? date('Y-m-d');
        if ($amount <= 0 || $amount > FinancePayments::MAX_AMOUNT) {
            $this->fail($back, 'Ödeme tutarı geçerli bir tam lira tutarı olmalı.');
        }
        if ($date > date('Y-m-d')) {
            $this->fail($back, 'Ödeme tarihi ileri bir tarih olamaz.');
        }
        $method  = $this->method($db, (int) ($_POST['payment_method_id'] ?? 0), $back);
        $account = $this->account($db, (int) ($_POST['cash_account_id'] ?? 0), $back);

        $manual = null;
        if (($_POST['dagitim'] ?? 'oto') === 'elle' && isset($_POST['alloc']) && is_array($_POST['alloc'])) {
            $manual = [];
            foreach ($_POST['alloc'] as $iid => $v) {
                $manual[(int) $iid] = (string) $v;
            }
        }

        try {
            $res = FinancePayments::recordPayment($db, (int) $contract['id'], $studentId, [
                'amount'       => $amount,
                'date'         => $date,
                'method'       => $method,
                'account_id'   => (int) $account['id'],
                'payer'        => FinancePayments::upper(trim((string) ($_POST['payer_name'] ?? ''))),
                'notes'        => FinancePayments::upper(trim((string) ($_POST['notes'] ?? ''))),
                'manual'       => $manual,
                'student_name' => $student['first_name'] . ' ' . $student['last_name'],
            ], Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Ödeme kaydedilemedi. Lütfen tekrar deneyin.' . $this->errorDetail($e, 'FinancePayment store'));
        }

        AuditService::log('FINANCE_PAYMENT', 'finance', 'payment', $res['id'], null, [
            'student_id'  => $studentId,
            'contract_id' => (int) $contract['id'],
            'amount'      => $amount,
            'date'        => $date,
            'method'      => $method['name'],
            'account'     => $account['name'],
            'receipt'     => $res['receipt'],
            'allocations' => $res['allocs'],
            'avans'       => $res['credit'],
            'manual'      => $manual !== null,
        ]);

        $msg = FinanceV2::money($amount) . ' ödeme alındı (makbuz ' . $res['receipt'] . ').';
        if ($res['credit'] > 0) {
            $msg .= ' ' . FinanceV2::money($res['credit']) . ' avans olarak kaldı'
                . (($contract['plan_status'] ?? '') === 'kesin' ? '.' : '; plan kesinleşince taksitlere düşülür.');
        }
        $this->flash('success', $msg);
        $this->redirect($back . '?makbuz=' . $res['id'] . '#odemeler');
    }

    public function voidPayment(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_payment_void');
        CSRF::verifyOrFail();
        [$db, $studentId, , $contract, $back] = $this->context($params);
        $this->requireOpen($contract, $back);
        $reason = $this->reason($back, 'İptal için gerekçe yazın.');

        $st = $db->prepare("SELECT * FROM payments WHERE id = ? AND contract_id = ? AND student_id = ?");
        $st->execute([(int) ($params['pid'] ?? 0), (int) $contract['id'], $studentId]);
        $payment = $st->fetch();
        if (!$payment) {
            $this->fail($back, 'Ödeme bulunamadı.');
        }
        try {
            FinancePayments::voidPayment($db, $payment, $reason, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Ödeme iptal edilemedi.' . $this->errorDetail($e, 'FinancePayment void'));
        }
        AuditService::log('FINANCE_PAYMENT_VOID', 'finance', 'payment', (int) $payment['id'],
            ['is_void' => 0, 'amount' => (float) $payment['amount_paid']],
            ['is_void' => 1, 'reason' => $reason, 'student_id' => $studentId, 'receipt' => $payment['receipt_number'] ?: $payment['receipt_no']]);
        $this->flash('success', 'Ödeme iptal edildi; tutarı taksitlere geri açıldı ve kasaya ters kayıt yazıldı.');
        $this->redirect($back . '#odemeler');
    }

    // ----------------------------------------------------------------
    // GERİ ÖDEME (İADE)
    // ----------------------------------------------------------------

    public function storeRefund(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_refund');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın
        [$db, $studentId, $student, $contract, $back] = $this->context($params);
        $this->requireOpen($contract, $back);
        $in = $this->refundInput($db, $back, $student, $contract);

        try {
            $res = FinancePayments::recordRefund($db, (int) $contract['id'], $studentId, $in, Auth::id());
            FinancePayments::refresh($db, (int) $contract['id']);
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Geri ödeme kaydedilemedi.' . $this->errorDetail($e, 'FinancePayment refund'));
        }
        AuditService::log('FINANCE_REFUND', 'finance', 'refund', $res['id'], null, [
            'student_id' => $studentId, 'contract_id' => (int) $contract['id'], 'amount' => $in['amount'],
            'date' => $in['date'], 'reason' => $in['reason'], 'receipt' => $res['receipt'],
        ]);
        $this->flash('success', FinanceV2::money($in['amount']) . ' geri ödeme kaydedildi (' . $res['receipt'] . ').');
        $this->redirect($back . '?iade=' . $res['id'] . '#odemeler');
    }

    public function voidRefund(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_payment_void');
        CSRF::verifyOrFail();
        [$db, $studentId, , $contract, $back] = $this->context($params);
        $this->requireOpen($contract, $back);
        $reason = $this->reason($back, 'İptal için gerekçe yazın.');

        $st = $db->prepare("SELECT * FROM refunds WHERE id = ? AND contract_id = ? AND student_id = ?");
        $st->execute([(int) ($params['rid'] ?? 0), (int) $contract['id'], $studentId]);
        $refund = $st->fetch();
        if (!$refund) {
            $this->fail($back, 'Geri ödeme bulunamadı.');
        }
        try {
            FinancePayments::voidRefund($db, $refund, $reason, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Geri ödeme iptal edilemedi.' . $this->errorDetail($e, 'FinancePayment refund void'));
        }
        AuditService::log('FINANCE_REFUND_VOID', 'finance', 'refund', (int) $refund['id'],
            ['is_void' => 0, 'amount' => (float) $refund['amount']],
            ['is_void' => 1, 'reason' => $reason, 'student_id' => $studentId]);
        $this->flash('success', 'Geri ödeme iptal edildi.');
        $this->redirect($back . '#odemeler');
    }

    // ----------------------------------------------------------------
    // KAYDI KAPAT
    // ----------------------------------------------------------------

    public function close(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_close');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın
        [$db, $studentId, $student, $contract, $back] = $this->context($params);
        if (($contract['plan_status'] ?? '') === 'kapali') {
            $this->fail($back, 'Kayıt zaten kapatılmış.');
        }
        $reason = $this->reason($back, 'Kaydı kapatma gerekçesini yazın.');

        $refund = null;
        if (($_POST['iade_var'] ?? '0') === '1') {
            if (!Auth::can('finance_refund')) {
                $this->fail($back, 'İade girme yetkiniz yok. Kaydı iadesiz kapatabilir ya da yetkili birine iade girdirebilirsiniz.');
            }
            $_POST['reason'] = $reason;
            $refund = $this->refundInput($db, $back, $student, $contract);
        }

        try {
            $res = FinancePayments::closeContract($db, (int) $contract['id'], $studentId, $reason, $refund, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($back, $e->getMessage());
        } catch (\Throwable $e) {
            $this->fail($back, 'Kayıt kapatılamadı.' . $this->errorDetail($e, 'FinancePayment close'));
        }
        AuditService::log('FINANCE_CLOSE', 'finance', 'contract', (int) $contract['id'],
            ['plan_status' => $contract['plan_status']],
            [
                'plan_status' => 'kapali', 'student_id' => $studentId, 'reason' => $reason,
                'refund'      => $res['refund'] ? ['id' => $res['refund']['id'], 'amount' => $refund['amount'], 'receipt' => $res['refund']['receipt']] : null,
                'cancelled'   => $res['cancelled'], 'trimmed' => $res['trimmed'],
            ]);

        $msg = 'Kayıt kapatıldı.';
        if ($res['cancelled']) {
            $msg .= ' ' . count($res['cancelled']) . ' ödenmemiş satır iptal edildi.';
        }
        if ($res['refund']) {
            $msg .= ' ' . FinanceV2::money($refund['amount']) . ' geri ödeme kaydedildi (' . $res['refund']['receipt'] . ').';
        }
        $this->flash('success', $msg);
        $this->redirect($back . ($res['refund'] ? '?iade=' . $res['refund']['id'] : '') . '#odemeler');
    }

    // ----------------------------------------------------------------
    // MAKBUZ & PAYLAŞIM
    // ----------------------------------------------------------------

    public function receipt(array $params = []): void
    {
        $this->renderReceipt($params, 'odeme', (int) ($params['pid'] ?? 0));
    }

    public function refundReceipt(array $params = []): void
    {
        $this->renderReceipt($params, 'iade', (int) ($params['rid'] ?? 0));
    }

    public function receiptData(array $params = []): void
    {
        $this->jsonReceipt($params, 'odeme', (int) ($params['pid'] ?? 0));
    }

    public function refundData(array $params = []): void
    {
        $this->jsonReceipt($params, 'iade', (int) ($params['rid'] ?? 0));
    }

    public function logShare(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_receipt');
        CSRF::verifyOrFail();
        $studentId = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        if (!FinancePayments::ready($db)) {
            $this->jsonError('Ödeme bölümü kurulu değil.', 409);
        }
        $kind    = ($_POST['kind'] ?? '') === 'iade' ? 'iade' : 'odeme';
        $refId   = (int) ($_POST['ref_id'] ?? 0);
        $channel = in_array($_POST['channel'] ?? '', ['whatsapp', 'whatsapp_web', 'paylas', 'indir', 'kopyala'], true) ? $_POST['channel'] : 'whatsapp';
        if (!FinancePayments::receiptData($db, $kind, $refId, $studentId)) {
            $this->jsonError('Makbuz bulunamadı.', 404);
        }
        $phone = FinancePayments::waPhone((string) ($_POST['phone'] ?? ''));
        FinancePayments::logShare($db, $studentId, $kind, $refId, $channel, $phone, Auth::id());
        AuditService::log('FINANCE_SHARE', 'finance', $kind === 'odeme' ? 'payment' : 'refund', $refId, null,
            ['student_id' => $studentId, 'channel' => $channel]);
        $this->json(['success' => true]);
    }

    public function statement(array $params = []): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_read');
        $studentId = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        $back = $this->financeUrl($studentId);
        if (!FinancePayments::ready($db)) {
            $this->fail($back, 'Önce Migrasyon Merkezi\'nde «Finans v2» kartını yeniden çalıştırın.');
        }
        $student  = $this->student($db, $studentId);
        $contract = FinanceV2::contractFor($db, $studentId, TermController::activeTermId());
        if (!$contract) {
            $this->fail($back, 'Bu dönem için ücret planı yok.');
        }
        $stmt = FinancePayments::buildStatement(FinancePayments::statementEntries($db, (int) $contract['id']));
        AuditService::log('FINANCE_STATEMENT_PRINT', 'finance', 'contract', (int) $contract['id'], null, ['student_id' => $studentId]);
        $this->view('finance/statement', [
            'student'     => $student,
            'contract'    => $contract,
            'party'       => FinancePayments::party($db, $studentId, $contract),
            'inst'        => FinancePayments::institution($db),
            'stmt'        => $stmt,
            'totals'      => FinancePayments::totals($db, (int) $contract['id']),
            'back'        => $back,
        ], false);
    }

    // ----------------------------------------------------------------
    // YARDIMCILAR
    // ----------------------------------------------------------------

    private function renderReceipt(array $params, string $kind, int $id): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_receipt');
        $studentId = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        $back = $this->financeUrl($studentId);
        if (!FinancePayments::ready($db)) {
            $this->fail($back, 'Önce Migrasyon Merkezi\'nde «Finans v2» kartını yeniden çalıştırın.');
        }
        $data = FinancePayments::receiptData($db, $kind, $id, $studentId);
        if (!$data) {
            $this->fail($back, 'Makbuz bulunamadı.');
        }
        AuditService::log('FINANCE_RECEIPT_PRINT', 'finance', $kind === 'odeme' ? 'payment' : 'refund', $id, null, ['student_id' => $studentId]);
        $this->view('finance/receipt_v2', [
            'r'      => $data,
            'format' => ($_GET['bicim'] ?? 'a5') === '80' ? '80' : 'a5',
            'back'   => $back,
        ], false);
    }

    private function jsonReceipt(array $params, string $kind, int $id): void
    {
        Auth::requireRole(self::READ_ROLES);
        Auth::requirePermission('finance_receipt');
        $studentId = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        if (!FinancePayments::ready($db)) {
            $this->jsonError('Ödeme bölümü kurulu değil.', 409);
        }
        $data = FinancePayments::receiptData($db, $kind, $id, $studentId);
        if (!$data) {
            $this->jsonError('Makbuz bulunamadı.', 404);
        }
        $this->json(['success' => true, 'receipt' => $data]);
    }

    /** @return array{0:\PDO,1:int,2:array,3:array,4:string} */
    private function context(array $params): array
    {
        $studentId = (int) ($params['id'] ?? 0);
        $back = $this->financeUrl($studentId);
        $db = Database::getInstance()->getConnection();
        if (!FinancePayments::ready($db)) {
            $this->fail($back, 'Önce Süper Admin → Migrasyon Merkezi\'nde «Finans v2» kartını yeniden çalıştırın (v26 ödeme tabloları).');
        }
        $student = $this->student($db, $studentId);
        $termId = TermController::activeTermId();
        $contract = FinanceV2::contractFor($db, $studentId, $termId);
        if (!$contract) {
            $this->fail($back, 'Önce bu dönem için ücreti girin.');
        }
        return [$db, $studentId, $student, $contract, $back];
    }

    private function requireOpen(array $contract, string $back): void
    {
        if (($contract['plan_status'] ?? '') === 'kapali') {
            $this->fail($back, 'Kayıt kapatılmış; bu işlem yapılamaz.');
        }
    }

    private function reason(string $back, string $msg): string
    {
        $reason = FinancePayments::upper(trim((string) ($_POST['reason'] ?? '')));
        if (mb_strlen($reason) < FinancePayments::MIN_REASON) {
            $this->fail($back, $msg);
        }
        return mb_substr($reason, 0, 500);
    }

    private function refundInput(\PDO $db, string $back, array $student, array $contract): array
    {
        $amount = FinanceV2::parseLira($_POST['refund_amount'] ?? '');
        $date   = FinanceV2::validDate((string) ($_POST['refund_date'] ?? '')) ?? date('Y-m-d');
        if ($amount <= 0 || $amount > FinancePayments::MAX_AMOUNT) {
            $this->fail($back, 'İade tutarı geçerli bir tam lira tutarı olmalı.');
        }
        if ($date > date('Y-m-d')) {
            $this->fail($back, 'İade tarihi ileri bir tarih olamaz.');
        }
        $method  = $this->method($db, (int) ($_POST['refund_method_id'] ?? 0), $back);
        $account = $this->account($db, (int) ($_POST['refund_account_id'] ?? 0), $back);
        return [
            'amount'       => $amount,
            'date'         => $date,
            'method_id'    => (int) $method['id'],
            'account_id'   => (int) $account['id'],
            'reason'       => $this->reason($back, 'Geri ödeme gerekçesini yazın.'),
            'student_name' => $student['first_name'] . ' ' . $student['last_name'],
            'term_id'      => isset($contract['term_id']) ? (int) $contract['term_id'] : null,
        ];
    }

    private function method(\PDO $db, int $id, string $back): array
    {
        $st = $db->prepare("SELECT id, code, name FROM payment_methods WHERE id = ? AND is_active = 1");
        $st->execute([$id]);
        $m = $st->fetch();
        if (!$m) {
            $this->fail($back, 'Ödeme yöntemi seçin.');
        }
        return $m;
    }

    private function account(\PDO $db, int $id, string $back): array
    {
        $st = $db->prepare("SELECT id, name FROM cash_accounts WHERE id = ? AND is_active = 1");
        $st->execute([$id]);
        $a = $st->fetch();
        if (!$a) {
            $this->fail($back, 'Paranın girdiği/çıktığı kasa veya banka hesabını seçin. Hesap yoksa Finans Ayarları\'ndan ekleyin.');
        }
        return $a;
    }

    private function fail(string $back, string $msg): never
    {
        $this->flash('error', $msg);
        $this->redirect($back . '#odemeler');
        exit;
    }

    private function financeUrl(int $studentId): string
    {
        return '/panel/ogrenci/' . $studentId . '/finans';
    }

    private function student(\PDO $db, int $id): array
    {
        $st = $db->prepare("SELECT u.id, u.first_name, u.last_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.name = 'ogrenci' LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/ogrenciler');
            exit;
        }
        return $row;
    }
}
