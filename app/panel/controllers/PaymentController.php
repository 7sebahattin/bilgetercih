<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/core/ReceiptService.php';

/**
 * PaymentController — Tahsilat Motoru
 *
 * Routes:
 *   POST /panel/odeme/kaydet            → store()      Yeni tahsilat (tam veya kısmi)
 *   POST /panel/odeme/{id}/guncelle     → update()     Ödeme düzenle
 *   POST /panel/odeme/{id}/sil          → destroy()    Ödeme sil + taksiti geri al
 *   GET  /panel/makbuz/{id}             → receipt()    Makbuz HTML (window.print)
 *   POST /panel/odeme/hatirlatma        → reminder()   Gecikme hatırlatma log'u
 */
class PaymentController extends PanelController
{
    private array $validMethods = ['nakit', 'kart', 'havale', 'eft', 'diger'];

    // ──────────────────────────────────────────────────────────────
    // TAHSİLAT KAYDET (Tam veya Kısmi)
    // ──────────────────────────────────────────────────────────────
    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $installmentId = (int)   ($_POST['installment_id'] ?? 0);
        $amountPaid    = money_in($_POST['amount_paid'] ?? 0);
        $paymentDate   = trim($_POST['payment_date']   ?? date('Y-m-d'));
        $method        = in_array($_POST['payment_method'] ?? '', $this->validMethods)
                         ? $_POST['payment_method'] : 'nakit';
        $receiptNoIn   = trim($_POST['receipt_no'] ?? '') ?: null;
        $notes         = trim($_POST['notes']      ?? '') ?: null;

        if ($amountPaid <= 0) {
            $this->flash('error', 'Tahsilat tutarı sıfırdan büyük olmalıdır.');
            $this->back();
        }

        $db   = Database::getInstance()->getConnection();
        $inst = $db->prepare("SELECT * FROM installments WHERE id = ? LIMIT 1");
        $inst->execute([$installmentId]);
        $installment = $inst->fetch();

        if (!$installment || $installment['status'] === 'cancelled') {
            $this->flash('error', 'Geçersiz taksit.');
            $this->back();
        }
        if ($installment['status'] === 'paid') {
            $this->flash('error', 'Bu taksit zaten tam ödenmiş.');
            $this->back();
        }
        // Finans v2 planı: ödemeler öğrenci kartındaki «Ödeme al» ile çoklu satıra dağıtılır (Aşama 5b).
        if (FinancePayments::ready($db)) {
            $pc = $db->prepare("SELECT plan_status, student_id FROM contracts WHERE id = ?");
            $pc->execute([(int) $installment['contract_id']]);
            $pcRow = $pc->fetch();
            if ($pcRow && $pcRow['plan_status'] !== null) {
                $this->flash('error', 'Bu öğrencinin ücret planı yeni finans kartında. Ödemeyi öğrenci kartı → Finans → «Ödeme al» ile girin.');
                $this->redirect('/panel/ogrenci/' . (int) $pcRow['student_id'] . '/finans#odemeler');
            }
        }

        // Mevcut kalan borç
        $remaining = (float) $installment['remaining_amount'];
        if ($remaining <= 0) {
            $remaining = max(0.0, (float) $installment['amount'] - (float) ($installment['paid_amount'] ?? 0));
        }

        if ($amountPaid > ($remaining + 0.001)) {
            $this->flash('error', sprintf(
                'Girilen tutar (₺%s) kalan borçtan (₺%s) fazla olamaz.',
                number_format($amountPaid, 2, ',', '.'),
                number_format($remaining,  2, ',', '.')
            ));
            $this->back();
        }

        $newPaid      = (float) $installment['paid_amount'] + $amountPaid;
        $newRemaining = max(0.0, $remaining - $amountPaid);
        $isPartial    = $newRemaining > 0.001;          // floating point toleransı
        $newStatus    = $isPartial ? 'partial' : 'paid';
        if (!$isPartial) {
            $newRemaining = 0.0;
        }

        $db->beginTransaction();
        try {
            // 1. Benzersiz makbuz no üret
            $receiptNumber = ReceiptService::generateReceiptNumber($db);

            // 2. payments kaydı ekle
            $db->prepare("
                INSERT INTO payments
                    (installment_id, amount_paid, payment_date, payment_method,
                     receipt_no, receipt_number, amount_before, is_partial,
                     collected_by, notes, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ")->execute([
                $installmentId, $amountPaid, $paymentDate, $method,
                $receiptNoIn, $receiptNumber, $remaining, (int) $isPartial,
                Auth::id(), $notes,
            ]);
            $paymentId = (int) $db->lastInsertId();

            // 3. Taksiti güncelle
            $db->prepare("
                UPDATE installments
                SET paid_amount      = ?,
                    remaining_amount = ?,
                    status           = ?,
                    payment_date     = ?,
                    payment_method   = ?,
                    receipt_no       = ?
                WHERE id = ?
            ")->execute([
                $newPaid, $newRemaining, $newStatus,
                $isPartial ? null : $paymentDate,
                $isPartial ? null : $method,
                $isPartial ? null : $receiptNumber,
                $installmentId,
            ]);

            // 4. Sözleşme tamamlandı mı?
            if (!$isPartial) {
                $this->checkContractCompletion($db, (int) $installment['contract_id']);
            }

            $db->commit();

            if (class_exists('AuditService')) {
                AuditService::log(
                    'PAYMENT_CREATE',
                    'finance',
                    'payment',
                    $paymentId ?: null,
                    [
                        'installment_id'   => $installmentId,
                        'contract_id'      => (int) $installment['contract_id'],
                        'student_id'       => (int) $installment['student_id'],
                        'paid_amount'      => (float) $installment['paid_amount'],
                        'remaining_amount' => $remaining,
                        'status'           => $installment['status'],
                    ],
                    [
                        'installment_id' => $installmentId,
                        'contract_id'    => (int) $installment['contract_id'],
                        'student_id'     => (int) $installment['student_id'],
                        'amount_paid'    => $amountPaid,
                        'payment_date'   => $paymentDate,
                        'payment_method' => $method,
                        'receipt_number' => $receiptNumber,
                        'is_partial'     => $isPartial,
                        'new_remaining'  => $newRemaining,
                        'new_status'     => $newStatus,
                    ]
                );
            }

            // 5. Günlük özet cache güncelle (hata ana akışı durdurmasın)
            try { ReceiptService::updateDailySummary($db, $paymentDate); } catch (\Exception $e) {}

            $msg = $isPartial
                ? sprintf('₺%s kısmi tahsilat kaydedildi. Kalan: ₺%s — Makbuz: %s',
                    number_format($amountPaid,    2, ',', '.'),
                    number_format($newRemaining,  2, ',', '.'),
                    $receiptNumber)
                : sprintf('₺%s tam tahsilat kaydedildi. Makbuz: %s',
                    number_format($amountPaid, 2, ',', '.'),
                    $receiptNumber);

            $this->flash('success', $msg);

        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Tahsilat kaydedilemedi: ' . $e->getMessage());
        }

        $this->redirect("/panel/sozlesme/{$installment['contract_id']}");
    }

    // ──────────────────────────────────────────────────────────────
    // ÖDEME GÜNCELLE
    // ──────────────────────────────────────────────────────────────
    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_update');
        CSRF::verifyOrFail();

        $paymentId   = (int) ($params['id'] ?? 0);
        $amountPaid  = money_in($_POST['amount_paid'] ?? 0);
        $paymentDate = trim($_POST['payment_date']   ?? date('Y-m-d'));
        $method      = in_array($_POST['payment_method'] ?? '', $this->validMethods)
                       ? $_POST['payment_method'] : 'nakit';
        $receiptNo   = trim($_POST['receipt_no'] ?? '') ?: null;
        $notes       = trim($_POST['notes']      ?? '') ?: null;

        if ($amountPaid <= 0) {
            $this->flash('error', 'Tahsilat tutarı sıfırdan büyük olmalıdır.');
            $this->back();
        }

        $db  = Database::getInstance()->getConnection();
        $pay = $db->prepare("
            SELECT p.*, i.contract_id, i.amount AS inst_amount, i.due_date,
                   i.paid_amount AS inst_paid, i.remaining_amount AS inst_remaining,
                   (SELECT IFNULL(SUM(amount_paid), 0)
                    FROM payments
                    WHERE installment_id = p.installment_id AND id != p.id) AS other_paid
            FROM payments p
            JOIN installments i ON i.id = p.installment_id
            WHERE p.id = ? LIMIT 1
        ");
        $pay->execute([$paymentId]);
        $payment = $pay->fetch();

        if (!$payment) {
            $this->flash('error', 'Ödeme bulunamadı.');
            $this->back();
        }

        $otherPaid  = (float) $payment['other_paid'];
        $instAmount = (float) $payment['inst_amount'];
        $maxAllowed = max(0.0, $instAmount - $otherPaid);

        if ($amountPaid > ($maxAllowed + 0.001)) {
            $this->flash('error', sprintf(
                'Girilen tutar (₺%s) taksit tutarını (izin verilen en fazla: ₺%s) aşamaz.',
                number_format($amountPaid, 2, ',', '.'),
                number_format($maxAllowed, 2, ',', '.')
            ));
            $this->redirect("/panel/sozlesme/{$payment['contract_id']}");
        }

        $db->beginTransaction();
        try {
            // Taksitteki toplam ödemeyi yeniden hesapla
            $newInstPaid      = $otherPaid + $amountPaid;
            $newInstRemaining = max(0.0, $instAmount - $newInstPaid);
            $isOverdue        = strtotime($payment['due_date']) < strtotime('today');

            $newStatus = $newInstRemaining <= 0.001
                ? 'paid'
                : ($newInstPaid > 0
                    ? ($isOverdue ? 'overdue' : 'partial')
                    : ($isOverdue ? 'overdue' : 'pending'));
            if ($newStatus === 'paid') {
                $newInstRemaining = 0.0;
            }

            $db->prepare("UPDATE payments SET amount_paid=?, payment_date=?, payment_method=?, receipt_no=?, notes=?, is_partial=? WHERE id=?")
               ->execute([$amountPaid, $paymentDate, $method, $receiptNo, $notes, $newStatus === 'paid' ? 0 : 1, $paymentId]);

            // installments tablosunda payment_date/payment_method sütunu yok; ödeme bilgisi payments tablosunda tutulur
            $db->prepare("UPDATE installments SET paid_amount=?, remaining_amount=?, status=? WHERE id=?")
               ->execute([$newInstPaid, $newInstRemaining, $newStatus, $payment['installment_id']]);

            if ($newStatus === 'paid') {
                $this->checkContractCompletion($db, (int) $payment['contract_id']);
            } else {
                $db->prepare("UPDATE contracts SET status='active' WHERE id=? AND status='completed'")
                   ->execute([$payment['contract_id']]);
            }

            $db->commit();

            if (class_exists('AuditService')) {
                AuditService::log(
                    'PAYMENT_UPDATE',
                    'finance',
                    'payment',
                    $paymentId,
                    [
                        'installment_id' => (int) $payment['installment_id'],
                        'contract_id'    => (int) $payment['contract_id'],
                        'amount_paid'    => (float) $payment['amount_paid'],
                        'payment_date'   => $payment['payment_date'],
                        'payment_method' => $payment['payment_method'],
                        'receipt_no'     => $payment['receipt_no'],
                        'notes'          => $payment['notes'],
                    ],
                    [
                        'installment_id' => (int) $payment['installment_id'],
                        'contract_id'    => (int) $payment['contract_id'],
                        'amount_paid'    => $amountPaid,
                        'payment_date'   => $paymentDate,
                        'payment_method' => $method,
                        'receipt_no'     => $receiptNo,
                        'notes'          => $notes,
                        'inst_status'    => $newStatus,
                    ]
                );
            }

            try {
                ReceiptService::updateDailySummary($db, $paymentDate);
                if (!empty($payment['payment_date']) && $payment['payment_date'] !== $paymentDate) {
                    ReceiptService::updateDailySummary($db, $payment['payment_date']);
                }
            } catch (\Exception $e) {}

            $this->flash('success', 'Ödeme güncellendi.');
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Güncelleme hatası: ' . $e->getMessage());
        }

        $this->redirect("/panel/sozlesme/{$payment['contract_id']}");
    }

    // ──────────────────────────────────────────────────────────────
    // ÖDEME SİL
    // ──────────────────────────────────────────────────────────────
    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_delete');
        CSRF::verifyOrFail();

        $paymentId = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $pay = $db->prepare("
            SELECT p.*, i.contract_id, i.amount AS inst_amount, i.due_date,
                   (SELECT IFNULL(SUM(amount_paid),0) FROM payments WHERE installment_id=p.installment_id AND id != p.id) AS other_paid
            FROM payments p
            JOIN installments i ON i.id = p.installment_id
            WHERE p.id = ? LIMIT 1
        ");
        $pay->execute([$paymentId]);
        $payment = $pay->fetch();

        if (!$payment) {
            $this->flash('error', 'Ödeme bulunamadı.');
            $this->back();
        }

        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM payments WHERE id=?")->execute([$paymentId]);

            $remainingPaid = (float) $payment['other_paid'];
            $instAmount    = (float) $payment['inst_amount'];
            $newRemaining  = max(0.0, $instAmount - $remainingPaid);
            $isOverdue     = strtotime($payment['due_date']) < strtotime('today');

            $newStatus = $remainingPaid <= 0
                ? ($isOverdue ? 'overdue' : 'pending')
                : ($isOverdue ? 'overdue' : 'partial');

            $db->prepare("UPDATE installments SET paid_amount=?, remaining_amount=?, status=? WHERE id=?")
               ->execute([$remainingPaid, $newRemaining, $newStatus, $payment['installment_id']]);

            $db->prepare("UPDATE contracts SET status='active' WHERE id=? AND status='completed'")
               ->execute([$payment['contract_id']]);

            $db->commit();

            if (class_exists('AuditService')) {
                AuditService::log(
                    'PAYMENT_DELETE',
                    'finance',
                    'payment',
                    $paymentId,
                    [
                        'installment_id' => (int) $payment['installment_id'],
                        'contract_id'    => (int) $payment['contract_id'],
                        'amount_paid'    => (float) $payment['amount_paid'],
                        'payment_date'   => $payment['payment_date'],
                        'payment_method' => $payment['payment_method'],
                        'receipt_no'     => $payment['receipt_no'],
                        'receipt_number' => $payment['receipt_number'] ?? null,
                    ],
                    [
                        'deleted'         => true,
                        'new_inst_paid'   => $remainingPaid,
                        'new_inst_status' => $newStatus,
                    ]
                );
            }

            try { ReceiptService::updateDailySummary($db, $payment['payment_date']); } catch (\Exception $e) {}

            $this->flash('success', 'Ödeme silindi.');
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Silinemedi: ' . $e->getMessage());
        }

        $this->redirect("/panel/sozlesme/{$payment['contract_id']}");
    }

    // ──────────────────────────────────────────────────────────────
    // MAKBUZ YAZDIRMA
    // ──────────────────────────────────────────────────────────────
    public function receipt(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_receipt');

        $paymentId = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("
            SELECT p.*,
                   i.installment_no, i.due_date, i.amount AS inst_amount,
                   i.remaining_amount,
                   c.id AS contract_id, c.notes AS service_desc,
                   u.first_name, u.last_name,
                   sp.student_number,
                   cl.name AS class_name,
                   CONCAT(col.first_name,' ',col.last_name) AS collector_name,
                   ss.setting_value AS institution_name
            FROM payments p
            JOIN installments i  ON i.id  = p.installment_id
            JOIN contracts    c  ON c.id  = i.contract_id
            JOIN users        u  ON u.id  = i.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            LEFT JOIN users col ON col.id = p.collected_by
            LEFT JOIN system_settings ss ON ss.setting_key = 'institution_name'
            WHERE p.id = ? LIMIT 1
        ");
        $stmt->execute([$paymentId]);
        $payment = $stmt->fetch();

        if (!$payment) {
            http_response_code(404);
            echo 'Ödeme bulunamadı.';
            exit;
        }
        require_once APP_ROOT . '/core/SystemSettings.php';
        $payment['institution_name'] = SystemSettings::get('institution_name');

        $this->view('finance/receipt_print', [
            'page_title' => 'Makbuz ' . $payment['receipt_number'],
            'payment'    => $payment,
        ], false);
    }

    // ──────────────────────────────────────────────────────────────
    // GECİKME HATIRLATMA LOG
    // ──────────────────────────────────────────────────────────────
    public function reminder(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('finance_update');
        CSRF::verifyOrFail();

        $installmentId = (int)   ($_POST['installment_id'] ?? 0);
        $contractId    = (int)   ($_POST['contract_id'] ?? 0);
        $channel       = in_array($_POST['channel'] ?? '', ['sms', 'email', 'manual'], true)
                         ? $_POST['channel'] : 'sms';
        $messageText   = trim($_POST['message_text'] ?? '');

        $redirectUrl = $contractId > 0 ? "/panel/sozlesme/{$contractId}" : '/panel/taksitler';

        $db = Database::getInstance()->getConnection();

        $inst = $db->prepare("SELECT * FROM installments WHERE id=? LIMIT 1");
        $inst->execute([$installmentId]);
        $installment = $inst->fetch();

        if (!$installment) {
            $this->flash('error', 'Taksit bulunamadı.');
            $this->redirect($redirectUrl);
        }

        // Hatırlatma logunu kaydet (payment_reminders tablosu varsa)
        try {
            $db->prepare("
                INSERT INTO payment_reminders (installment_id, student_id, sent_by, channel, message_text)
                VALUES (?, ?, ?, ?, ?)
            ")->execute([$installmentId, $installment['student_id'], Auth::id(), $channel, $messageText]);
        } catch (\Exception $e) {
            // Tablo yoksa devam et
        }

        // SMS gönderimi (yalnız öncelikli veliler; no_payment_reminder=1 olanlar hariç)
        if ($channel === 'sms') {
            if ($messageText === '') {
                $this->flash('warning', 'Hatırlatma logu kaydedildi, ancak mesaj metni boş olduğu için gönderim yapılmadı.');
                $this->redirect($redirectUrl);
            }

            $sms      = SmsService::getInstance();
            $hasNoRem = SchemaCache::columnExists($db, 'student_guardian_links', 'no_payment_reminder');
            $noRemSql = $hasNoRem ? ', COALESCE(sgl.no_payment_reminder, 0) AS no_payment_reminder' : ', 0 AS no_payment_reminder';
            $phoneStmt = $db->prepare("
                SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name, u.phone,
                       COALESCE(sgl.is_primary, 0) AS is_primary{$noRemSql}
                FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id = ? AND u.status = 'active' AND u.phone IS NOT NULL AND u.phone != ''
                ORDER BY sgl.is_primary DESC, sgl.id ASC
            ");
            $phoneStmt->execute([$installment['student_id']]);
            $picked = FinanceReminders::pickGuardians($phoneStmt->fetchAll(\PDO::FETCH_ASSOC), false);

            if (!$picked['phones']) {
                $why = $picked['opted_out']
                    ? 'öğrencinin öncelikli velisinde «Ödeme ikazı gönderilmesin» işaretli olduğu için'
                    : 'öncelikli velinin kayıtlı cep telefonu bulunamadığı için';
                $this->flash('warning', "Hatırlatma logu kaydedildi, ancak {$why} SMS gönderilemedi.");
                $this->redirect($redirectUrl);
            }

            $sentCount = 0;
            $lastErr   = '';
            foreach (array_keys($picked['phones']) as $phone) {
                $sendRes = $sms->send((string) $phone, $messageText, null, ['student_id' => (int) $installment['student_id']]);
                if (!empty($sendRes['success'])) {
                    $sentCount++;
                } elseif ($lastErr === '') {
                    $lastErr = trim((string) ($sendRes['message'] ?? 'Gönderim başarısız.'));
                }
            }

            if ($sentCount > 0) {
                $this->flash('success', $sentCount > 1
                    ? "Hatırlatma kaydedildi ve {$sentCount} öncelikli veliye SMS ile gönderildi."
                    : 'Hatırlatma kaydedildi ve SMS ile gönderildi.');
            } else {
                $this->flash('warning', 'Hatırlatma logu kaydedildi, ancak SMS gönderilemedi: ' . ($lastErr ?: 'Gönderim başarısız.'));
            }
            $this->redirect($redirectUrl);
        }

        $this->flash('success', 'Hatırlatma kaydedildi.');
        $this->redirect($redirectUrl);
    }

    // ──────────────────────────────────────────────────────────────
    // YARDIMCI
    // ──────────────────────────────────────────────────────────────
    private function checkContractCompletion(\PDO $db, int $contractId): void
    {
        $rem = $db->prepare("
            SELECT COUNT(*) FROM installments
            WHERE contract_id = ? AND status IN ('pending','partial','overdue')
        ");
        $rem->execute([$contractId]);
        if ((int) $rem->fetchColumn() === 0) {
            $db->prepare("UPDATE contracts SET status='completed' WHERE id=?")->execute([$contractId]);
        }
    }
}
