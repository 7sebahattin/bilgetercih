<?php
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

        $installmentId = (int)   ($_POST['installment_id'] ?? 0);
        $amountPaid    = (float) str_replace(',', '.', $_POST['amount_paid'] ?? 0);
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

        // Mevcut kalan borç
        $remaining = (float) $installment['remaining_amount'];
        if ($remaining <= 0) $remaining = (float) $installment['amount'];

        if ($amountPaid > $remaining) {
            $this->flash('error', sprintf(
                'Girilen tutar (₺%s) kalan borçtan (₺%s) fazla olamaz.',
                number_format($amountPaid, 2, ',', '.'),
                number_format($remaining,  2, ',', '.')
            ));
            $this->back();
        }

        $newPaid      = (float) $installment['paid_amount'] + $amountPaid;
        $newRemaining = $remaining - $amountPaid;
        $isPartial    = $newRemaining > 0.001;          // floating point toleransı
        $newStatus    = $isPartial ? 'partial' : 'paid';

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
        $amountPaid  = (float) str_replace(',', '.', $_POST['amount_paid']  ?? 0);
        $paymentDate = trim($_POST['payment_date']   ?? date('Y-m-d'));
        $method      = in_array($_POST['payment_method'] ?? '', $this->validMethods)
                       ? $_POST['payment_method'] : 'nakit';
        $receiptNo   = trim($_POST['receipt_no'] ?? '') ?: null;
        $notes       = trim($_POST['notes']      ?? '') ?: null;

        $db  = Database::getInstance()->getConnection();
        $pay = $db->prepare("
            SELECT p.*, i.contract_id, i.amount AS inst_amount,
                   i.paid_amount AS inst_paid, i.remaining_amount AS inst_remaining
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
            $oldAmount   = (float) $payment['amount_paid'];
            $instPaid    = (float) $payment['inst_paid'];
            $instAmount  = (float) $payment['inst_amount'];

            // Taksitteki toplam ödemeyi yeniden hesapla
            $newInstPaid      = $instPaid - $oldAmount + $amountPaid;
            $newInstRemaining = $instAmount - $newInstPaid;
            if ($newInstRemaining < 0) $newInstRemaining = 0;

            $newStatus    = $newInstRemaining <= 0.001 ? 'paid' : ($newInstPaid > 0 ? 'partial' : 'pending');

            $db->prepare("UPDATE payments SET amount_paid=?, payment_date=?, payment_method=?, receipt_no=?, notes=? WHERE id=?")
               ->execute([$amountPaid, $paymentDate, $method, $receiptNo, $notes, $paymentId]);

            $db->prepare("UPDATE installments SET paid_amount=?, remaining_amount=?, status=?, payment_date=?, payment_method=? WHERE id=?")
               ->execute([$newInstPaid, $newInstRemaining, $newStatus,
                          $newStatus === 'paid' ? $paymentDate : null,
                          $newStatus === 'paid' ? $method      : null,
                          $payment['installment_id']]);

            if ($newStatus === 'paid') {
                $this->checkContractCompletion($db, (int) $payment['contract_id']);
            }

            $db->commit();
            try { ReceiptService::updateDailySummary($db, $paymentDate); } catch (\Exception $e) {}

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
            $newRemaining  = $instAmount - $remainingPaid;
            $isOverdue     = strtotime($payment['due_date']) < time();

            $newStatus = $remainingPaid <= 0
                ? ($isOverdue ? 'overdue' : 'pending')
                : 'partial';

            $db->prepare("UPDATE installments SET paid_amount=?, remaining_amount=?, status=?, payment_date=NULL, payment_method=NULL, receipt_no=NULL WHERE id=?")
               ->execute([$remainingPaid, $newRemaining, $newStatus, $payment['installment_id']]);

            $db->prepare("UPDATE contracts SET status='active' WHERE id=? AND status='completed'")
               ->execute([$payment['contract_id']]);

            $db->commit();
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
        Auth::requirePermission('finance_print');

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
        $channel       = in_array($_POST['channel'] ?? '', ['whatsapp','sms','email','manual'])
                         ? $_POST['channel'] : 'whatsapp';
        $messageText   = trim($_POST['message_text'] ?? '');

        $db = Database::getInstance()->getConnection();

        $inst = $db->prepare("SELECT * FROM installments WHERE id=? LIMIT 1");
        $inst->execute([$installmentId]);
        $installment = $inst->fetch();

        if (!$installment) { $this->back(); }

        // Hatırlatma logunu kaydet (payment_reminders tablosu varsa)
        try {
            $db->prepare("
                INSERT INTO payment_reminders (installment_id, student_id, sent_by, channel, message_text)
                VALUES (?, ?, ?, ?, ?)
            ")->execute([$installmentId, $installment['student_id'], Auth::id(), $channel, $messageText]);
        } catch (\Exception $e) {
            // Tablo yoksa devam et
        }

        // SMS / WhatsApp gönderimi
        if (in_array($channel, ['sms', 'whatsapp']) && $messageText !== '') {
            $sms = SmsService::getInstance();
            // Velinin telefon numarasını bul
            $phoneStmt = $db->prepare("
                SELECT u.phone FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id = ? AND sgl.is_primary = 1 AND u.phone IS NOT NULL
                LIMIT 1
            ");
            $phoneStmt->execute([$installment['student_id']]);
            $phone = $phoneStmt->fetchColumn();

            if ($phone) {
                if ($channel === 'whatsapp') {
                    $sms->sendWhatsApp($phone, $messageText);
                } else {
                    $sms->send($phone, $messageText);
                }
            }
        }

        $this->flash('success', 'Hatırlatma kaydedildi' . (in_array($channel, ['sms','whatsapp']) ? ' ve gönderildi.' : '.'));
        $this->redirect("/panel/sozlesme/{$_POST['contract_id']}");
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
