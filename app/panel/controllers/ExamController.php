<?php
/**
 * ExamController — Öğrenci Sınav Başvurusu & Sonuçları
 *
 * Routes:
 *   GET  /panel/sinav-basvuru        → index()
 *   POST /panel/sinav-basvuru/kaydet → apply()
 *   GET  /panel/sinav-sonuclarim     → myResults()
 */
class ExamController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // AÇIK SINAVLAR & BAŞVURU
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('exams_read');
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        // Başvuru dönemi açık sınavlar
        $exams = $db->query("
            SELECT e.*,
                   GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR '|') AS field_names,
                   GROUP_CONCAT(ef.id         ORDER BY ef.sort_order SEPARATOR '|') AS field_ids,
                   GROUP_CONCAT(ef.price      ORDER BY ef.sort_order SEPARATOR '|') AS field_prices
            FROM exams e
            LEFT JOIN exam_fields ef ON ef.exam_id = e.id
            WHERE e.is_published = 1
              AND (e.registration_open_at  IS NULL OR e.registration_open_at  <= NOW())
              AND (e.registration_close_at IS NULL OR e.registration_close_at >= NOW())
            GROUP BY e.id
            ORDER BY e.date_start ASC
        ")->fetchAll();

        // Öğrencinin mevcut başvuruları
        $myAppsStmt = $db->prepare("
            SELECT app.*, e.title, e.date_start, e.exam_type, e.registration_close_at,
                   GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR ', ')  AS selected_fields,
                   GROUP_CONCAT(af.exam_field_id ORDER BY ef.sort_order SEPARATOR ',') AS selected_field_ids
            FROM applications app
            JOIN exams e ON e.id = app.exam_id
            LEFT JOIN application_fields af ON af.application_id = app.id
            LEFT JOIN exam_fields ef ON ef.id = af.exam_field_id
            WHERE app.user_id = ?
            GROUP BY app.id
            ORDER BY app.applied_at DESC
        ");
        $myAppsStmt->execute([$studentId]);
        $myApplications = $myAppsStmt->fetchAll();

        // Başvurulan exam_id'leri set olarak sakla (iptal edilenler hariç)
        $appliedExamIds = array_column(
            array_filter($myApplications, fn($a) => $a['status'] !== 'cancelled'),
            'exam_id'
        );

        // Başvurulan her sınav için alan listesi (düzenleme modalında lazım)
        $examFieldsMap = [];
        foreach ($myApplications as $mApp) {
            if (isset($examFieldsMap[$mApp['exam_id']])) continue;
            $efStmt = $db->prepare("SELECT id, field_name, price FROM exam_fields WHERE exam_id=? ORDER BY sort_order");
            $efStmt->execute([$mApp['exam_id']]);
            $examFieldsMap[$mApp['exam_id']] = $efStmt->fetchAll();
        }

        $this->view('ogrenci/exam_apply', [
            'page_title'     => 'Sınav Başvurusu',
            'exams'          => $exams,
            'myApplications' => $myApplications,
            'appliedExamIds' => $appliedExamIds,
            'examFieldsMap'  => $examFieldsMap,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURU KAYDET
    // ────────────────────────────────────────────────────────────────

    public function apply(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('exams_read');
        CSRF::verifyOrFail();

        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();
        $examId    = (int) ($_POST['exam_id'] ?? 0);
        $fieldIds  = array_map('intval', (array)($_POST['field_ids'] ?? []));

        if (!$examId) {
            $this->flash('error', 'Geçersiz sınav.');
            $this->redirect('/panel/sinav-basvuru');
        }

        // Sınav mevcut ve başvuru açık mu?
        $eStmt = $db->prepare("
            SELECT * FROM exams WHERE id=? AND is_published=1
              AND (registration_open_at IS NULL OR registration_open_at <= NOW())
              AND (registration_close_at IS NULL OR registration_close_at >= NOW())
            LIMIT 1
        ");
        $eStmt->execute([$examId]);
        $exam = $eStmt->fetch();
        if (!$exam) {
            $this->flash('error', 'Bu sınava başvuru dönemi kapalı.');
            $this->redirect('/panel/sinav-basvuru');
        }

        // Zaten başvurmuş mu? (iptal edilenler hariç)
        $dupStmt = $db->prepare("SELECT id FROM applications WHERE exam_id=? AND user_id=? AND status != 'cancelled' LIMIT 1");
        $dupStmt->execute([$examId, $studentId]);
        if ($dupStmt->fetch()) {
            $this->flash('error', 'Bu sınava zaten başvurdunuz.');
            $this->redirect('/panel/sinav-basvuru');
        }

        // İptal edilmiş başvuru var mı? (UNIQUE constraint nedeniyle UPDATE kullanacağız)
        $cancelledStmt = $db->prepare("SELECT id FROM applications WHERE exam_id=? AND user_id=? AND status='cancelled' LIMIT 1");
        $cancelledStmt->execute([$examId, $studentId]);
        $cancelledApp = $cancelledStmt->fetch();

        // Maks. katılımcı kontrolü
        if ($exam['max_participants']) {
            $cStmt = $db->prepare("SELECT COUNT(*) FROM applications WHERE exam_id=? AND status != 'cancelled'");
            $cStmt->execute([$examId]);
            if ((int)$cStmt->fetchColumn() >= $exam['max_participants']) {
                $this->flash('error', 'Bu sınavın kontenjanı dolmuştur.');
                $this->redirect('/panel/sinav-basvuru');
            }
        }

        // Seçilen alanlara ait fiyatları al
        $totalAmount = 0.0;
        $fieldData   = [];
        if (!empty($fieldIds)) {
            $placeholders = implode(',', array_fill(0, count($fieldIds), '?'));
            $fStmt = $db->prepare("
                SELECT id, price FROM exam_fields
                WHERE id IN ($placeholders) AND exam_id=?
            ");
            $fStmt->execute([...$fieldIds, $examId]);
            foreach ($fStmt->fetchAll() as $f) {
                $totalAmount += (float) $f['price'];
                $fieldData[]  = ['id' => $f['id'], 'price' => $f['price']];
            }
        }

        $db->beginTransaction();
        try {
            if ($cancelledApp) {
                // İptal edilmiş başvuruyu yeniden aktif et (UNIQUE constraint nedeniyle INSERT yerine UPDATE)
                $appId = (int) $cancelledApp['id'];
                $db->prepare("UPDATE applications SET status='applied', total_amount=?, applied_at=NOW() WHERE id=?")
                   ->execute([$totalAmount, $appId]);
                $db->prepare("DELETE FROM application_fields WHERE application_id=?")->execute([$appId]);
            } else {
                $db->prepare("
                    INSERT INTO applications (exam_id, user_id, total_amount, status)
                    VALUES (?, ?, ?, 'applied')
                ")->execute([$examId, $studentId, $totalAmount]);
                $appId = (int) $db->lastInsertId();
            }

            foreach ($fieldData as $fd) {
                $db->prepare("
                    INSERT INTO application_fields (application_id, exam_field_id, price_at_time)
                    VALUES (?, ?, ?)
                ")->execute([$appId, $fd['id'], $fd['price']]);
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Başvuru kaydedilemedi.');
            $this->redirect('/panel/sinav-basvuru');
        }

        $this->flash('success', 'Başvurunuz alındı. Ödeme bilgisi için müdürlük ile iletişime geçin.');
        $this->redirect('/panel/sinav-basvuru');
    }

    // ────────────────────────────────────────────────────────────────
    // ÖDEME BİLDİRİMİ
    // ────────────────────────────────────────────────────────────────

    public function notifyPayment(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('exams_read');
        CSRF::verifyOrFail();

        $db    = Database::getInstance()->getConnection();
        $appId = (int) ($params['appId'] ?? 0);
        $userId = Auth::id();

        // Başvuruyu doğrula — öğrencinin kendi başvurusu olmalı
        $appStmt = $db->prepare("
            SELECT app.*, e.title AS exam_title, e.id AS exam_id
            FROM applications app
            JOIN exams e ON e.id = app.exam_id
            WHERE app.id = ? AND app.user_id = ?
            LIMIT 1
        ");
        $appStmt->execute([$appId, $userId]);
        $app = $appStmt->fetch();

        if (!$app) {
            $this->flash('error', 'Başvuru bulunamadı.');
            $this->redirect('/panel/sinav-basvuru');
        }

        if ($app['status'] !== 'applied') {
            $this->flash('error', 'Bu başvuru için ödeme bildirimi zaten yapılmış.');
            $this->redirect('/panel/sinav-basvuru');
        }

        // Durumu güncelle
        $db->prepare("UPDATE applications SET status='payment_notified' WHERE id=?")
           ->execute([$appId]);

        // Öğrenci adı
        $user = Auth::user();
        $studentName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

        // Admin, yönetici ve muhasebe kullanıcılarına bildirim gönder
        $staffStmt = $db->query("
            SELECT u.id FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.name IN ('admin','yonetici','muhasebe') AND u.status='active'
        ");
        $staffIds = $staffStmt->fetchAll(\PDO::FETCH_COLUMN);

        $notifStmt = $db->prepare("
            INSERT INTO notifications (user_id, type, title, body, action_url)
            VALUES (?, 'payment', ?, ?, ?)
        ");
        $title  = 'Ödeme Bildirimi: ' . $studentName;
        $body   = $studentName . ', "' . $app['exam_title'] . '" sınavı için ödeme yaptığını bildirdi.';
        $url    = '/panel/sinav/' . $app['exam_id'] . '/basvurular';

        foreach ($staffIds as $sid) {
            $notifStmt->execute([$sid, $title, $body, $url]);
        }

        $this->flash('success', 'Ödeme bildiriminiz iletildi. Onaylandığında size bilgi verilecektir.');
        $this->redirect('/panel/sinav-basvuru');
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURU GÜNCELLE (öğrenci — alan değişikliği)
    // ────────────────────────────────────────────────────────────────

    public function updateApplication(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('exams_read');
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $appId  = (int) ($params['appId'] ?? 0);
        $userId = Auth::id();

        $appStmt = $db->prepare("
            SELECT app.*, e.registration_close_at
            FROM applications app
            JOIN exams e ON e.id = app.exam_id
            WHERE app.id=? AND app.user_id=? LIMIT 1
        ");
        $appStmt->execute([$appId, $userId]);
        $app = $appStmt->fetch();

        if (!$app || $app['status'] !== 'applied') {
            $this->flash('error', 'Bu başvuru düzenlenemez.');
            $this->redirect('/panel/sinav-basvuru');
        }

        // Kayıt hâlâ açık mı?
        if ($app['registration_close_at'] && strtotime($app['registration_close_at']) < time()) {
            $this->flash('error', 'Başvuru dönemi kapandığı için düzenleme yapılamaz.');
            $this->redirect('/panel/sinav-basvuru');
        }

        $fieldIds = array_filter(array_map('intval', (array)($_POST['field_ids'] ?? [])));
        if (empty($fieldIds)) {
            $this->flash('error', 'En az bir oturum seçmelisiniz.');
            $this->redirect('/panel/sinav-basvuru');
        }

        $ph   = implode(',', array_fill(0, count($fieldIds), '?'));
        $fStmt = $db->prepare("SELECT id, price FROM exam_fields WHERE id IN ($ph) AND exam_id=?");
        $fStmt->execute(array_merge(array_values($fieldIds), [$app['exam_id']]));
        $rows = $fStmt->fetchAll();

        $totalAmount = 0.0;
        $fieldPrices = [];
        foreach ($rows as $row) {
            $fieldPrices[$row['id']] = (float) $row['price'];
            $totalAmount += (float) $row['price'];
        }

        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM application_fields WHERE application_id=?")->execute([$appId]);
            foreach ($fieldPrices as $fid => $price) {
                $db->prepare("INSERT INTO application_fields (application_id, exam_field_id, price_at_time) VALUES (?,?,?)")
                   ->execute([$appId, $fid, $price]);
            }
            $db->prepare("UPDATE applications SET total_amount=? WHERE id=?")->execute([$totalAmount, $appId]);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Güncelleme başarısız.');
            $this->redirect('/panel/sinav-basvuru');
        }

        $this->flash('success', 'Başvurunuz güncellendi.');
        $this->redirect('/panel/sinav-basvuru');
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURU İPTAL (öğrenci)
    // ────────────────────────────────────────────────────────────────

    public function cancelApplication(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        Auth::requirePermission('exams_read');
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $appId  = (int) ($params['appId'] ?? 0);
        $userId = Auth::id();

        $appStmt = $db->prepare("
            SELECT app.status, e.registration_close_at
            FROM applications app
            JOIN exams e ON e.id = app.exam_id
            WHERE app.id=? AND app.user_id=? LIMIT 1
        ");
        $appStmt->execute([$appId, $userId]);
        $app = $appStmt->fetch();

        if (!$app || !in_array($app['status'], ['applied', 'payment_notified'], true)) {
            $this->flash('error', 'Bu başvuru iptal edilemez.');
            $this->redirect('/panel/sinav-basvuru');
        }

        $db->prepare("UPDATE applications SET status='cancelled' WHERE id=? AND user_id=?")
           ->execute([$appId, $userId]);

        $this->flash('success', 'Başvurunuz iptal edildi.');
        $this->redirect('/panel/sinav-basvuru');
    }

    // ────────────────────────────────────────────────────────────────
    // ÖĞRENCİNİN SINAV SONUÇLARI
    // ────────────────────────────────────────────────────────────────

    public function myResults(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogrenci']);
        $db        = Database::getInstance()->getConnection();
        $studentId = Auth::id();

        $stmt = $db->prepare("
            SELECT er.*,
                   COALESCE(e.title, 'Sınav') AS exam_title,
                   COALESCE(e.exam_type, '') AS exam_type,
                   COALESCE(e.date_start, DATE(er.imported_at)) AS date_start
            FROM exam_results er
            LEFT JOIN applications app ON app.id = er.application_id
            LEFT JOIN exams e ON e.id = COALESCE(NULLIF(er.exam_id, 0), app.exam_id)
            WHERE er.student_id = ?
            ORDER BY COALESCE(e.date_start, DATE(er.imported_at)) DESC, er.id DESC
        ");
        $stmt->execute([$studentId]);
        $results = $stmt->fetchAll();

        // Her sonuç için ders bazlı D/Y/B/Net kırılımını hazırla
        $subjectMap = [];
        if (!empty($results)) {
            $resultIds    = array_values(array_unique(array_map('intval', array_column($results, 'id'))));
            $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
            $srStmt = $db->prepare("
                SELECT result_id, subject_name, correct, wrong, empty, net
                FROM exam_subject_results
                WHERE result_id IN ($placeholders)
                ORDER BY result_id, id, subject_name
            ");
            $srStmt->execute($resultIds);
            foreach ($srStmt->fetchAll() as $sr) {
                $subjectMap[$sr['result_id']][] = $sr;
            }
        }

        $this->view('ogrenci/exam_results', [
            'page_title' => 'Sınav Sonuçlarım',
            'results'    => $results,
            'subjectMap' => $subjectMap,
        ]);
    }
}
