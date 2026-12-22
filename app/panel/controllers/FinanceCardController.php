<?php
/**
 * FinanceCardController — Öğrenci kartındaki Finans ve Sözleşme sekmelerinin işlemleri (Aşama 5a)
 *
 * POST /panel/ogrenci/{id}/finans/fiyat          → savePrice()   Anlaşılan fiyat (ilk giriş: finance_create; değişiklik: finance_price_edit + gerekçe)
 * POST /panel/ogrenci/{id}/finans/plan           → savePlan()    Taksit planını kesinleştir / düzenle (JSON)
 * POST /panel/ogrenci/{id}/finans/earsiv         → toggleEarsiv() e-Arşiv aç/kapa (finance_create)
 * POST /panel/ogrenci/{id}/sozlesme/yukle        → uploadDocument() İmzalı sözleşme (PDF/JPG/PNG/WEBP, 10 MB, finance_create)
 * GET  /panel/ogrenci/{id}/sozlesme/dosya/{doc}  → document()    Dosyayı göster (finance_read)
 * POST /panel/ogrenci/{id}/sozlesme/dosya/{doc}/kaldir → removeDocument() (finance_update; dosya ve kayıt silinmez, gizlenir)
 *
 * Plan taslağı tarayıcıda tutulur; sunucuya yalnızca «Kesinleştir» ile tam plan gelir ve toplamı anlaşılan
 * fiyata eşit olmalıdır. Masaüstünde bu yollar finans PIN'i ister (PinLock::FINANCE_PATTERN).
 */
class FinanceCardController extends PanelController
{
    public const ROLES = ['admin', 'yonetici', 'muhasebe'];

    // ----------------------------------------------------------------
    // ANLAŞILAN FİYAT
    // ----------------------------------------------------------------

    public function savePrice(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        CSRF::verifyOrFail();
        $studentId = (int) ($params['id'] ?? 0);
        $back      = $this->financeUrl($studentId);
        $db        = Database::getInstance()->getConnection();
        $this->requireReady($db, $back);
        $student = $this->student($db, $studentId);

        $termId = TermController::activeTermId();
        if (!$termId) {
            $this->flash('error', 'Aktif dönem yok. Önce Dönem Yönetimi\'nden bir dönem seçin.');
            $this->redirect($back . '#ucret');
        }

        $amount = FinanceV2::parseLira($_POST['agreed_amount'] ?? '');
        if ($amount === 0) { // yalnız kalemler yazıldıysa toplam = kalemler
            foreach (['yaz_bedeli', 'kis_bedeli', 'yayin_bedeli'] as $k) {
                $amount += max(0, FinanceV2::parseLira($_POST[$k] ?? ''));
            }
        }
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($amount <= 0 || $amount > 100000000) {
            $this->flash('error', 'Ücret geçerli bir tutar olmalı.');
            $this->redirect($back . '#ucret');
        }

        $contract = FinanceV2::contractFor($db, $studentId, $termId);

        // v116: Yaz Kursu + Yayın Ücreti sabit, Kış Kursu = toplam − sabitler (saklanmaz)
        $feeReady = GradeFees::ready($db);
        $part     = static function (string $key): ?int {
            $raw = trim((string) ($_POST[$key] ?? ''));
            return $raw === '' ? null : FinanceV2::parseLira($raw);
        };
        $yaz = $yayin = null;
        if ($feeReady) {
            $yaz   = $part('yaz_bedeli');
            $yayin = $part('yayin_bedeli');
            $split = GradeFees::split($amount, $yaz, $yayin);
            if ($split['problem'] !== '') {
                $this->flash('error', $split['problem']);
                $this->redirect($back . '#ucret');
            }
        }

        if ($contract === null) {
            Auth::requirePermission('finance_create');
            $classId = $this->currentClassId($db, $studentId, $termId);
            $db->beginTransaction();
            try {
                $db->prepare("
                    INSERT INTO contracts
                        (student_id, class_id, term_id, total_amount, discount_amount, net_amount,
                         installment_count, start_date, notes, created_by, created_at,
                         agreed_amount, plan_status, earsiv_enabled)
                    VALUES (?, ?, ?, ?, 0, ?, 0, CURDATE(), NULL, ?, NOW(), ?, 'taslak', 0)
                ")->execute([$studentId, $classId, $termId, $amount, $amount, Auth::id(), $amount]);
                $cid = (int) $db->lastInsertId();
                if ($feeReady) {
                    $db->prepare("UPDATE contracts SET yaz_bedeli = ?, kaynak_bedeli = ? WHERE id = ?")
                       ->execute([$yaz, $yayin, $cid]);
                }
                $db->prepare("INSERT INTO contract_price_history (contract_id, old_amount, new_amount, reason, changed_by, changed_at) VALUES (?, NULL, ?, 'İlk giriş', ?, NOW())")
                   ->execute([$cid, $amount, Auth::id()]);
                $db->commit();
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('FinanceCard savePrice: ' . $e->getMessage());
                $this->flash('error', 'Ücret kaydedilemedi: ' . $e->getMessage());
                $this->redirect($back . '#ucret');
            }
            AuditService::log('FINANCE_PRICE_SET', 'finance', 'contract', $cid, null, [
                'student_id' => $studentId, 'term_id' => $termId, 'agreed_amount' => $amount,
                'yaz_bedeli' => $yaz, 'yayin_bedeli' => $yayin,
            ]);
            $this->flash('success', 'Ücret kaydedildi: ' . FinanceV2::money($amount) . '. Şimdi «Taksitlendir» ile planı oluşturabilirsiniz.');
            $this->redirect($back);
        }

        if (($contract['plan_status'] ?? '') === 'kapali') {
            $this->flash('error', 'Kayıt kapatılmış; ücret değiştirilemez.');
            $this->redirect($back . '#ucret');
        }

        // Değişiklik: özel yetki + gerekçe
        Auth::requirePermission('finance_price_edit');
        $old = (int) round((float) $contract['agreed_amount']);
        $oldPart  = static fn($v): ?int => $v === null || $v === '' ? null : (int) round((float) $v);
        $oldYaz   = $oldPart($contract['yaz_bedeli'] ?? null);
        $oldYayin = $oldPart($contract['kaynak_bedeli'] ?? null);
        if ($amount === $old && $feeReady && ($yaz !== $oldYaz || $yayin !== $oldYayin)) {
            // Toplam aynı, yalnız dağılım değişti: gerekçe istenmez
            $db->prepare("UPDATE contracts SET yaz_bedeli = ?, kaynak_bedeli = ? WHERE id = ?")
               ->execute([$yaz, $yayin, (int) $contract['id']]);
            AuditService::log('FINANCE_PRICE_CHANGE', 'finance', 'contract', (int) $contract['id'],
                ['yaz_bedeli' => $oldYaz, 'yayin_bedeli' => $oldYayin],
                ['yaz_bedeli' => $yaz, 'yayin_bedeli' => $yayin, 'student_id' => $studentId]);
            $this->flash('success', 'Ücret dağılımı güncellendi.');
            $this->redirect($back);
        }
        if ($amount === $old) {
            $this->flash('info', 'Ücret aynı; değişiklik yapılmadı.');
            $this->redirect($back);
        }
        if (mb_strlen($reason) < 3) {
            $this->flash('error', 'Ücret değişikliği için gerekçe yazın.');
            $this->redirect($back . '#ucret');
        }
        $paid = 0.0;
        foreach (FinanceV2::rowsFor($db, (int) $contract['id']) as $r) {
            $paid += (float) $r['paid_amount'];
        }
        if ($amount < $paid - 0.004) {
            $this->flash('error', 'Yeni ücret, alınmış ödemelerin toplamından (' . FinanceV2::money($paid) . ') düşük olamaz.');
            $this->redirect($back . '#ucret');
        }

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE contracts SET agreed_amount = ?, total_amount = ?, net_amount = ?, discount_amount = 0 WHERE id = ?")
               ->execute([$amount, $amount, $amount, (int) $contract['id']]);
            if ($feeReady) {
                $db->prepare("UPDATE contracts SET yaz_bedeli = ?, kaynak_bedeli = ? WHERE id = ?")
                   ->execute([$yaz, $yayin, (int) $contract['id']]);
            }
            $db->prepare("INSERT INTO contract_price_history (contract_id, old_amount, new_amount, reason, changed_by, changed_at) VALUES (?, ?, ?, ?, ?, NOW())")
               ->execute([(int) $contract['id'], $old, $amount, mb_substr($reason, 0, 500), Auth::id()]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('FinanceCard price change: ' . $e->getMessage());
            $this->flash('error', 'Ücret değiştirilemedi: ' . $e->getMessage());
            $this->redirect($back . '#ucret');
        }
        AuditService::log('FINANCE_PRICE_CHANGE', 'finance', 'contract', (int) $contract['id'],
            ['agreed_amount' => $old, 'yaz_bedeli' => $oldYaz, 'yayin_bedeli' => $oldYayin],
            ['agreed_amount' => $amount, 'yaz_bedeli' => $yaz, 'yayin_bedeli' => $yayin, 'reason' => $reason, 'student_id' => $studentId]);

        $msg = 'Ücret ' . FinanceV2::money($old) . ' → ' . FinanceV2::money($amount) . ' olarak değişti.';
        if (($contract['plan_status'] ?? '') === 'kesin') {
            $msg .= ' Taksit toplamı artık farklı; «Taksitleri düzenle» ile planı yeni ücrete eşitleyin.';
        }
        $this->flash('success', $msg);
        $this->redirect($back);
    }

    // ----------------------------------------------------------------
    // TAKSİT PLANI (kesinleştir / düzenle)
    // ----------------------------------------------------------------

    public function savePlan(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        CSRF::verifyOrFail();
        $studentId = (int) ($params['id'] ?? 0);
        $db        = Database::getInstance()->getConnection();
        if (!FinanceV2::ready($db)) {
            $this->jsonError('Önce Migrasyon Merkezi\'nde «Finans v2» kartı çalıştırılmalı.', 409);
        }
        $this->student($db, $studentId, true);

        $termId   = TermController::activeTermId();
        $contract = FinanceV2::contractFor($db, $studentId, $termId);
        if (!$contract) {
            $this->jsonError('Önce ücreti girin.', 422);
        }
        if (($contract['plan_status'] ?? '') === 'kapali') {
            $this->jsonError('Kayıt kapatılmış; plan düzenlenemez.', 409);
        }
        $cid      = (int) $contract['id'];
        $isFirst  = ($contract['plan_status'] ?? '') !== 'kesin';
        $needPerm = $isFirst ? 'finance_create' : 'finance_update';
        if (!Auth::can($needPerm)) {
            $this->jsonError($isFirst ? 'Plan oluşturma yetkiniz yok.' : 'Kesinleşmiş planı düzenleme yetkiniz yok.', 403);
        }

        $payload = json_decode((string) ($_POST['rows'] ?? ''), true);
        if (!is_array($payload)) {
            $this->jsonError('Plan satırları okunamadı.', 422);
        }

        $existing = FinanceV2::rowsFor($db, $cid);
        $paidById = [];
        $byId     = [];
        foreach ($existing as $r) {
            $paidById[(int) $r['id']] = (float) $r['paid_amount'];
            $byId[(int) $r['id']]     = $r;
        }
        $agreed = (int) round((float) $contract['agreed_amount']);
        $check  = FinanceV2::validatePlan($agreed, $payload, $paidById);
        if (!$check['ok']) {
            $this->jsonError($check['error'], 422);
        }
        $rows = $check['rows'];

        $keepIds   = array_filter(array_column($rows, 'id'));
        $removeIds = array_values(array_diff(array_keys($byId), $keepIds));

        $db->beginTransaction();
        try {
            // 1) Plandan çıkarılan (ödemesiz) satırlar
            if ($removeIds) {
                $in = implode(',', array_fill(0, count($removeIds), '?'));
                $db->prepare("DELETE FROM installments WHERE contract_id = ? AND id IN ($in) AND COALESCE(paid_amount, 0) = 0")
                   ->execute(array_merge([$cid], $removeIds));
            }
            // 2) Kalan satırlara geçici sıra numarası (benzersiz anahtar çakışmasın diye)
            $tmp = $db->prepare("UPDATE installments SET installment_no = ? WHERE id = ? AND contract_id = ?");
            $k = 0;
            foreach ($keepIds as $id) {
                $tmp->execute([60 + $k++, $id, $cid]);
            }
            // 3) Satırları yaz
            $upd = $db->prepare("
                UPDATE installments
                SET installment_no = ?, kind = ?, is_pinned = ?, due_date = ?, amount = ?,
                    remaining_amount = GREATEST(0, ? - COALESCE(paid_amount, 0)),
                    status = CASE
                        WHEN COALESCE(paid_amount, 0) >= ? THEN 'paid'
                        WHEN COALESCE(paid_amount, 0) > 0 THEN 'partial'
                        ELSE 'pending' END
                WHERE id = ? AND contract_id = ?
            ");
            $ins = $db->prepare("
                INSERT INTO installments
                    (contract_id, student_id, installment_no, kind, is_pinned, due_date, amount, paid_amount, remaining_amount, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 'pending')
            ");
            $no = 0;
            $taksitCount = 0;
            foreach ($rows as $r) {
                $num = $r['kind'] === 'pesinat' ? 0 : ++$no;
                if ($r['kind'] === 'taksit') {
                    $taksitCount++;
                }
                if ($r['id'] > 0) {
                    $upd->execute([$num, $r['kind'], $r['pinned'] ? 1 : 0, $r['due_date'], $r['amount'], $r['amount'], $r['amount'], $r['id'], $cid]);
                } else {
                    $ins->execute([$cid, $studentId, $num, $r['kind'], $r['pinned'] ? 1 : 0, $r['due_date'], $r['amount'], $r['amount']]);
                }
            }
            // 4) Gecikme durumu (vadesi geçmiş, kapanmamış satırlar)
            $db->prepare("
                UPDATE installments SET status = 'overdue'
                WHERE contract_id = ? AND status IN ('pending', 'partial') AND due_date < CURDATE()
            ")->execute([$cid]);
            // 5) Plan başlığı
            $db->prepare("
                UPDATE contracts
                SET plan_status = 'kesin', installment_count = ?, start_date = ?,
                    finalized_at = COALESCE(finalized_at, NOW()), finalized_by = COALESCE(finalized_by, ?)
                WHERE id = ?
            ")->execute([$taksitCount, $rows[0]['due_date'], Auth::id(), $cid]);
            // 6) Ödemeler (5b): satırları dağıtımdan eşitle, varsa avansı yeni satırlara düş
            if (FinancePayments::ready($db)) {
                FinancePayments::refresh($db, $cid);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('FinanceCard savePlan: ' . $e->getMessage());
            $this->jsonError('Plan kaydedilemedi: ' . $e->getMessage(), 500);
        }

        $old = array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'kind' => $r['kind'], 'due_date' => $r['due_date'], 'amount' => (float) $r['amount'],
        ], $existing);
        $new = array_map(static fn(array $r): array => [
            'kind' => $r['kind'], 'due_date' => $r['due_date'], 'amount' => $r['amount'], 'pinned' => $r['pinned'],
        ], $rows);
        AuditService::log($isFirst ? 'FINANCE_PLAN_FINALIZE' : 'FINANCE_PLAN_EDIT', 'finance', 'contract', $cid,
            $old ? ['rows' => $old] : null, ['student_id' => $studentId, 'agreed_amount' => $agreed, 'rows' => $new]);

        $this->flash('success', $isFirst ? 'Taksit planı kesinleştirildi.' : 'Taksit planı güncellendi.');
        $this->json(['success' => true, 'redirect' => (defined('APP_BASE') ? APP_BASE : '') . $this->financeUrl($studentId)]);
    }

    // ----------------------------------------------------------------
    // e-ARŞİV AÇ / KAPA
    // ----------------------------------------------------------------

    public function toggleEarsiv(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_create');
        CSRF::verifyOrFail();
        $ajax      = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $studentId = (int) ($params['id'] ?? 0);
        $back      = $this->financeUrl($studentId);
        $db        = Database::getInstance()->getConnection();
        if ($ajax && !FinanceV2::ready($db)) {
            $this->jsonError('Önce Migrasyon Merkezi\'nde «Finans v2» kartı çalıştırılmalı.', 409);
        }
        $this->requireReady($db, $back);
        $this->student($db, $studentId, $ajax);

        $contract = FinanceV2::contractFor($db, $studentId, TermController::activeTermId());
        if (!$contract) {
            if ($ajax) {
                $this->jsonError('e-Arşiv için önce ücreti girin.', 422);
            }
            $this->flash('error', 'e-Arşiv için önce ücreti girin.');
            $this->redirect($back);
        }
        $old = (int) $contract['earsiv_enabled'];
        $new = isset($_POST['enabled']) ? ((int) $_POST['enabled'] === 1 ? 1 : 0) : 1 - $old;
        if ($new !== $old) {
            $db->prepare("UPDATE contracts SET earsiv_enabled = ? WHERE id = ?")->execute([$new, (int) $contract['id']]);
            AuditService::log('FINANCE_EARSIV_TOGGLE', 'finance', 'contract', (int) $contract['id'],
                ['earsiv_enabled' => $old], ['earsiv_enabled' => $new, 'student_id' => $studentId]);
        }
        $msg = $new ? 'e-Arşiv açıldı: öğrenci e-Arşiv listesine girecek.' : 'e-Arşiv kapatıldı.';
        if ($ajax) {
            $this->jsonSuccess($msg, ['enabled' => $new]);
        }
        $this->flash('success', $msg);
        $this->redirect($back);
    }

    // ----------------------------------------------------------------
    // İMZALI SÖZLEŞME DOSYALARI
    // ----------------------------------------------------------------

    public function uploadDocument(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_create');
        CSRF::verifyOrFail();
        $studentId = (int) ($params['id'] ?? 0);
        $back      = $this->contractUrl($studentId);
        $db        = Database::getInstance()->getConnection();
        $this->requireReady($db, $back);
        $this->student($db, $studentId);

        $file = $_FILES['document'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $code = is_array($file) ? (int) ($file['error'] ?? 4) : 4;
            $this->flash('error', in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Dosya çok büyük (en çok 10 MB).' : 'Dosya seçilmedi ya da yüklenemedi.');
            $this->redirect($back);
        }
        if ((int) $file['size'] <= 0 || (int) $file['size'] > FinanceV2::DOC_MAX_BYTES) {
            $this->flash('error', 'Dosya en çok 10 MB olabilir.');
            $this->redirect($back);
        }
        $mime = '';
        if (function_exists('finfo_open')) {
            $fi   = finfo_open(FILEINFO_MIME_TYPE);
            $mime = (string) finfo_file($fi, (string) $file['tmp_name']);
            finfo_close($fi);
        }
        $ext = FinanceV2::DOC_MIMES[$mime] ?? null;
        if ($ext === null) {
            $this->flash('error', 'Yalnızca PDF, JPG, PNG veya WEBP dosyası yüklenebilir.');
            $this->redirect($back);
        }

        $termId = TermController::activeTermId();
        $dir    = FinanceV2::docDir() . '/' . $studentId;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            $this->flash('error', 'Dosya klasörü oluşturulamadı.');
            $this->redirect($back);
        }
        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) {
            $this->flash('error', 'Dosya kaydedilemedi.');
            $this->redirect($back);
        }
        @chmod($dir . '/' . $name, 0640);

        $contract = FinanceV2::contractFor($db, $studentId, $termId);
        $original = mb_substr(basename(str_replace('\\', '/', (string) ($file['name'] ?? 'sozlesme.' . $ext))), 0, 255);
        $db->prepare("
            INSERT INTO contract_documents
                (student_id, term_id, contract_id, doc_type, file_path, original_name, mime, size_bytes, uploaded_by, uploaded_at)
            VALUES (?, ?, ?, 'imzali', ?, ?, ?, ?, ?, NOW())
        ")->execute([$studentId, $termId, $contract ? (int) $contract['id'] : null, $studentId . '/' . $name, $original, $mime, (int) $file['size'], Auth::id()]);
        $docId = (int) $db->lastInsertId();

        AuditService::log('FINANCE_DOC_UPLOAD', 'finance', 'contract_document', $docId, null, [
            'student_id' => $studentId, 'term_id' => $termId, 'name' => $original, 'size' => (int) $file['size'],
        ]);
        $this->flash('success', 'İmzalı sözleşme yüklendi.');
        $this->redirect($back);
    }

    public function document(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu']);
        Auth::requirePermission('finance_read');
        $studentId = (int) ($params['id'] ?? 0);
        $docId     = (int) ($params['doc'] ?? 0);
        $db        = Database::getInstance()->getConnection();
        if (!FinanceV2::ready($db)) {
            $this->redirect($this->contractUrl($studentId));
        }
        $st = $db->prepare("SELECT * FROM contract_documents WHERE id = ? AND student_id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$docId, $studentId]);
        $doc = $st->fetch();
        $path = $doc ? FinanceV2::docDir() . '/' . (string) $doc['file_path'] : '';
        $real = $path !== '' ? realpath($path) : false;
        $root = realpath(FinanceV2::docDir());
        if (!$doc || $real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real)) {
            http_response_code(404);
            exit('Dosya bulunamadı.');
        }
        $mime = isset(FinanceV2::DOC_MIMES[(string) $doc['mime']]) ? (string) $doc['mime'] : 'application/octet-stream';
        $name = (string) ($doc['original_name'] ?: basename($real));
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'sozlesme';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($real));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header("Content-Disposition: inline; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode($name));
        readfile($real);
        exit;
    }

    public function removeDocument(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_delete'); // v95: silme yalnız müdürde
        CSRF::verifyOrFail();
        $studentId = (int) ($params['id'] ?? 0);
        $docId     = (int) ($params['doc'] ?? 0);
        $back      = $this->contractUrl($studentId);
        $db        = Database::getInstance()->getConnection();
        $this->requireReady($db, $back);

        $st = $db->prepare("UPDATE contract_documents SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND student_id = ? AND deleted_at IS NULL");
        $st->execute([Auth::id(), $docId, $studentId]);
        if ($st->rowCount() > 0) {
            AuditService::log('FINANCE_DOC_REMOVE', 'finance', 'contract_document', $docId, null, ['student_id' => $studentId]);
            $this->flash('success', 'Dosya listeden kaldırıldı (kayıt ve dosya arşivde saklanır).');
        }
        $this->redirect($back);
    }

    // ----------------------------------------------------------------
    // YARDIMCILAR
    // ----------------------------------------------------------------

    private function financeUrl(int $studentId): string
    {
        return '/panel/ogrenci/' . $studentId . '/finans';
    }

    private function contractUrl(int $studentId): string
    {
        return '/panel/ogrenci/' . $studentId . '/sozlesme';
    }

    private function requireReady(\PDO $db, string $back): void
    {
        if (!FinanceV2::ready($db)) {
            $this->flash('error', 'Önce Süper Admin → Migrasyon Merkezi\'nde «Finans v2» kartı çalıştırılmalı.');
            $this->redirect($back);
        }
    }

    private function student(\PDO $db, int $id, bool $json = false): array
    {
        $st = $db->prepare("SELECT u.id, u.first_name, u.last_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.name = 'ogrenci' LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            if ($json) {
                $this->jsonError('Öğrenci bulunamadı.', 404);
            }
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/ogrenciler');
        }
        return $row;
    }

    private function currentClassId(\PDO $db, int $studentId, int $termId): ?int
    {
        try {
            $st = $db->prepare("SELECT class_id FROM class_enrollments WHERE student_id = ? AND term_id = ? ORDER BY (left_at IS NULL) DESC, id DESC LIMIT 1");
            $st->execute([$studentId, $termId]);
            $v = $st->fetchColumn();
            return $v ? (int) $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
