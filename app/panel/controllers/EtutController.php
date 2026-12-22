<?php
/**
 * EtutController — Birebir / Etüt Randevu Modülü
 *
 * Routes:
 *   GET  /panel/etut                     → index()
 *   POST /panel/etut/slot-ekle           → createSlot()
 *   POST /panel/etut/slot/{id}/sil       → deleteSlot()
 *   POST /panel/etut/randevu-al          → book()
 *   POST /panel/etut/randevu/{id}/durum  → updateStatus()
 *   POST /panel/etut/randevu/{id}/iptal  → cancelBooking()
 */

if (!class_exists('AuditService', false) && file_exists(APP_ROOT . '/core/AuditService.php')) {
    require_once APP_ROOT . '/core/AuditService.php';
}
if (!class_exists('EtutTalep', false) && file_exists(APP_ROOT . '/core/EtutTalep.php')) {
    require_once APP_ROOT . '/core/EtutTalep.php';
}

class EtutController extends PanelController
{
    private const WEEKLY_STUDENT_QUOTA = 5;

    private const STATUS_META = [
        'pending'   => ['label' => 'Onay Bekliyor', 'badge' => 'amber'],
        'approved'  => ['label' => 'Onaylandı',     'badge' => 'blue'],
        'completed' => ['label' => 'Tamamlandı',    'badge' => 'green'],
        'absent'    => ['label' => 'Gelmedi',       'badge' => 'red'],
        'cancelled' => ['label' => 'İptal',         'badge' => 'gray'],
    ];

    // ================================================================
    // ANA EKRAN (Rol Bazlı Bağlamsal Görünüm)
    // ================================================================

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen', 'ogrenci', 'veli', 'kurucu']);
        $db     = Database::getInstance()->getConnection();
        $this->requireEtut('etut_read');
        $role   = Auth::family();
        $userId = (int) Auth::id();

        // Yeni 20 dakikalık talep sistemi aktifse (migrasyon kartı «etut_talep» uygulandıysa)
        if (class_exists('EtutTalep') && EtutTalep::ready($db)) {
            EtutTalep::expireOverduePending($db);

            if ($role === 'ogrenci') {
                $this->renderStudentRequestView($db, $userId);
                return;
            }
            if ($role === 'veli') {
                $this->renderParentRequestView($db, $userId);
                return;
            }
            $this->renderManageRequestView($db, $role, $userId);
            return;
        }

        if (!$this->tablesReady($db)) {
            $this->view('etut/index', [
                'page_title'  => 'Birebir / Etüt Randevu',
                'tablesReady' => false,
                'isAdmin'     => Auth::hasRole('admin'),
                'mode'        => 'setup',
                'statusMeta'  => self::STATUS_META,
            ]);
            return;
        }

        if ($role === 'ogrenci') {
            $this->renderStudentView($db, $userId);
            return;
        }

        if ($role === 'veli') {
            $this->renderParentView($db, $userId);
            return;
        }

        $this->renderManageView($db, $role, $userId);
    }

    // ================================================================
    // YENİ MÜSAİT SAAT (SLOT) OLUŞTUR
    // ================================================================

    public function createSlot(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        Auth::requirePermission('etut_create');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        if (!$this->tablesReady($db)) {
            $this->flash('warning', 'Birebir / Etüt tabloları henüz kurulmamış. Lütfen sistem yöneticisine başvurun.');
            $this->redirect('/panel/etut');
        }

        $role      = Auth::family();
        $actorId   = (int) Auth::id();
        $teacherId = ($role === 'ogretmen')
            ? $actorId
            : (int) ($_POST['teacher_id'] ?? $actorId);

        $courseId    = (int) ($_POST['course_id'] ?? 0);
        $slotDate    = trim((string) ($_POST['slot_date'] ?? ''));
        $startRaw    = trim((string) ($_POST['start_time'] ?? ''));
        $endRaw      = trim((string) ($_POST['end_time'] ?? ''));
        $classroom   = mb_substr(trim((string) ($_POST['classroom'] ?? '')), 0, 60);
        $maxStudents = (int) ($_POST['max_students'] ?? 1);
        $notes       = mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 255);

        if ($teacherId <= 0) {
            $this->flash('error', 'Lütfen geçerli bir öğretmen seçin.');
            $this->redirect('/panel/etut');
        }

        if (!$this->isValidDate($slotDate)) {
            $this->flash('error', 'Geçerli bir tarih seçin (YYYY-AA-GG).');
            $this->redirect('/panel/etut');
        }

        if ($slotDate < date('Y-m-d')) {
            $this->flash('error', 'Geçmiş bir tarih için etüt saati oluşturulamaz.');
            $this->redirect('/panel/etut');
        }

        $startNorm = $this->normalizeTime($startRaw);
        $endNorm   = $this->normalizeTime($endRaw);
        if ($startNorm === null || $endNorm === null) {
            $this->flash('error', 'Geçersiz başlangıç veya bitiş saati formatı.');
            $this->redirect('/panel/etut');
        }

        if ($startNorm >= $endNorm) {
            $this->flash('error', 'Başlangıç saati, bitiş saatinden önce olmalıdır.');
            $this->redirect('/panel/etut');
        }

        if ($maxStudents < 1 || $maxStudents > 15) {
            $this->flash('error', 'Kontenjan (maksimum öğrenci) 1 ile 15 arasında olmalıdır.');
            $this->redirect('/panel/etut');
        }

        // Öğretmenin aktif kullanıcı olduğunu doğrula
        $tStmt = $db->prepare("SELECT id, first_name, last_name FROM users WHERE id = ? AND status = 'active' LIMIT 1");
        $tStmt->execute([$teacherId]);
        $teacherRow = $tStmt->fetch();
        if (!$teacherRow) {
            $this->flash('error', 'Seçilen öğretmen aktif kullanıcı olarak bulunamadı.');
            $this->redirect('/panel/etut');
        }

        // İsteğe bağlı ders doğrulaması
        $courseIdVal = null;
        if ($courseId > 0) {
            $cStmt = $db->prepare("SELECT id FROM courses WHERE id = ? LIMIT 1");
            $cStmt->execute([$courseId]);
            if ($cStmt->fetchColumn()) {
                $courseIdVal = $courseId;
            }
        }

        // Aynı öğretmen için tarih + saat aralığı çakışma kontrolü
        $confStmt = $db->prepare("
            SELECT id, start_time, end_time
            FROM etut_slots
            WHERE teacher_id = ?
              AND slot_date = ?
              AND is_active = 1
              AND start_time < ?
              AND end_time > ?
            LIMIT 1
        ");
        $confStmt->execute([$teacherId, $slotDate, $endNorm, $startNorm]);
        if ($conflict = $confStmt->fetch()) {
            $range = substr((string) $conflict['start_time'], 0, 5) . '–' . substr((string) $conflict['end_time'], 0, 5);
            $this->flash('error', "Saat çakışması: Seçilen öğretmenin " . date('d.m.Y', strtotime($slotDate)) . " tarihinde {$range} aralığında zaten aktif bir etüt saati var.");
            $this->redirect('/panel/etut');
        }

        $insStmt = $db->prepare("
            INSERT INTO etut_slots
                (teacher_id, course_id, slot_date, start_time, end_time, classroom, max_students, notes, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");
        $insStmt->execute([
            $teacherId,
            $courseIdVal,
            $slotDate,
            $startNorm,
            $endNorm,
            $classroom !== '' ? $classroom : null,
            $maxStudents,
            $notes !== '' ? $notes : null,
        ]);
        $slotId = (int) $db->lastInsertId();

        $this->audit('ETUT_SLOT_CREATE', 'etut', 'etut_slot', $slotId ?: null, null, [
            'teacher_id'   => $teacherId,
            'course_id'    => $courseIdVal,
            'slot_date'    => $slotDate,
            'start_time'   => $startNorm,
            'end_time'     => $endNorm,
            'classroom'    => $classroom !== '' ? $classroom : null,
            'max_students' => $maxStudents,
        ]);

        $this->flash('success', 'Müsait birebir / etüt saati eklendi (' . date('d.m.Y', strtotime($slotDate)) . ' ' . substr($startNorm, 0, 5) . '–' . substr($endNorm, 0, 5) . ').');
        $this->redirect('/panel/etut');
    }

    // ================================================================
    // SLOT SİL / PASİFE AL
    // ================================================================

    public function deleteSlot(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        Auth::requirePermission('etut_delete');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        if (!$this->tablesReady($db)) {
            $this->flash('warning', 'Birebir / Etüt tabloları henüz kurulmamış.');
            $this->redirect('/panel/etut');
        }

        $slotId = (int) ($params['id'] ?? 0);
        if ($slotId <= 0) {
            $this->flash('error', 'Geçersiz etüt saati kimliği.');
            $this->redirect('/panel/etut');
        }

        $stmt = $db->prepare("SELECT * FROM etut_slots WHERE id = ? LIMIT 1");
        $stmt->execute([$slotId]);
        $slot = $stmt->fetch();

        if (!$slot) {
            $this->flash('error', 'Etüt saati bulunamadı.');
            $this->redirect('/panel/etut');
        }

        // Öğretmen yalnızca kendi slotunu silebilir
        if (Auth::family() === 'ogretmen' && (int) $slot['teacher_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $cntStmt = $db->prepare("
            SELECT
                COUNT(*) AS total_cnt,
                SUM(status IN ('pending', 'approved')) AS active_cnt
            FROM etut_bookings
            WHERE slot_id = ?
        ");
        $cntStmt->execute([$slotId]);
        $counts      = $cntStmt->fetch() ?: ['total_cnt' => 0, 'active_cnt' => 0];
        $totalCount  = (int) ($counts['total_cnt'] ?? 0);
        $activeCount = (int) ($counts['active_cnt'] ?? 0);

        $oldSnapshot = [
            'teacher_id' => (int) $slot['teacher_id'],
            'slot_date'  => $slot['slot_date'],
            'start_time' => $slot['start_time'],
            'end_time'   => $slot['end_time'],
            'is_active'  => (int) $slot['is_active'],
        ];

        if ($activeCount > 0) {
            $db->prepare("UPDATE etut_slots SET is_active = 0 WHERE id = ?")->execute([$slotId]);
            $this->audit('ETUT_SLOT_DELETE', 'etut', 'etut_slot', $slotId, $oldSnapshot, [
                'action'          => 'deactivated',
                'active_bookings' => $activeCount,
            ]);
            $this->flash('warning', "Bu saatte {$activeCount} aktif randevu bulunduğu için silinmedi, yeni randevulara kapatıldı (pasife alındı).");
            $this->redirect('/panel/etut');
        }

        if ($totalCount > 0) {
            $db->prepare("UPDATE etut_slots SET is_active = 0 WHERE id = ?")->execute([$slotId]);
            $this->audit('ETUT_SLOT_DELETE', 'etut', 'etut_slot', $slotId, $oldSnapshot, [
                'action'             => 'deactivated_with_history',
                'historical_records' => $totalCount,
            ]);
            $this->flash('success', 'Geçmiş randevu kayıtlarını korumak için etüt saati pasife alındı.');
            $this->redirect('/panel/etut');
        }

        $tName = '';
        try {
            $tn = $db->prepare("SELECT name FROM users WHERE id = ?");
            $tn->execute([(int) $slot['teacher_id']]);
            $tName = (string) ($tn->fetchColumn() ?: '');
        } catch (\Throwable $e) {
        }
        $slotTitle = trim($tName . ' — ' . date('d.m.Y', strtotime((string) $slot['slot_date'])) . ' '
            . substr((string) $slot['start_time'], 0, 5) . ' ETÜT SAATİ', ' —');
        TrashBin::remove($db, 'etut', $slotTitle, [['etut_slots', 'id = ?', [$slotId]]], [], Auth::id());
        $this->audit('ETUT_SLOT_DELETE', 'etut', 'etut_slot', $slotId, $oldSnapshot, ['action' => 'deleted']);

        $this->flash('success', 'Etüt saati silindi.');
        $this->redirect('/panel/etut');
    }

    // ================================================================
    // RANDEVU AL / ÖĞRENCİ ADINA RANDEVU ATA
    // ================================================================

    public function book(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen', 'ogrenci']);
        Auth::requirePermission('etut_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $db = Database::getInstance()->getConnection();
        if (!$this->tablesReady($db)) {
            $this->flash('warning', 'Birebir / Etüt tabloları henüz kurulmamış.');
            $this->redirect('/panel/etut');
        }

        $role      = Auth::family();
        $actorId   = (int) Auth::id();
        $isStudent = ($role === 'ogrenci');

        $slotId    = (int) ($_POST['slot_id'] ?? 0);
        $studentId = $isStudent ? $actorId : (int) ($_POST['student_id'] ?? 0);
        $topic     = mb_substr(trim((string) ($_POST['topic'] ?? '')), 0, 255);
        $topicVal  = $topic !== '' ? $topic : null;

        if ($slotId <= 0) {
            $this->flash('error', 'Lütfen bir birebir / etüt saati seçin.');
            $this->redirect('/panel/etut');
        }
        if ($studentId <= 0) {
            $this->flash('error', 'Lütfen randevu atanacak öğrenciyi seçin.');
            $this->redirect('/panel/etut');
        }

        // Öğrenci doğrulaması
        $stuStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, r.name AS role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? AND u.status = 'active'
            LIMIT 1
        ");
        $stuStmt->execute([$studentId]);
        $studentRow = $stuStmt->fetch();
        if (!$studentRow || (!$isStudent && ($studentRow['role_name'] ?? '') !== 'ogrenci')) {
            $this->flash('error', 'Geçerli ve aktif bir öğrenci bulunamadı.');
            $this->redirect('/panel/etut');
        }
        $studentName = trim($studentRow['first_name'] . ' ' . $studentRow['last_name']);

        $initialStatus = $isStudent ? 'pending' : 'approved';
        $slot          = null;
        $bookingId     = 0;

        $db->beginTransaction();
        try {
            // Slotu FOR UPDATE ile kilitle — yarış durumu (race condition) önlemi
            $slotStmt = $db->prepare("
                SELECT es.*, co.name AS course_name,
                       CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
                FROM etut_slots es
                LEFT JOIN courses co ON co.id = es.course_id
                LEFT JOIN users t ON t.id = es.teacher_id
                WHERE es.id = ?
                LIMIT 1
                FOR UPDATE
            ");
            $slotStmt->execute([$slotId]);
            $slot = $slotStmt->fetch();

            if (!$slot || (int) $slot['is_active'] !== 1) {
                $db->rollBack();
                $this->flash('error', 'Seçilen etüt saati artık aktif değil veya bulunamadı.');
                $this->redirect('/panel/etut');
            }

            // Öğretmen yalnızca kendi slotuna öğrenci atayabilir
            if ($role === 'ogretmen' && (int) $slot['teacher_id'] !== $actorId) {
                $db->rollBack();
                $this->redirect('/panel/yetkisiz');
            }

            // Geçmiş tarih/saat kontrolü
            $today = date('Y-m-d');
            $now   = date('H:i:s');
            if ($slot['slot_date'] < $today || ($slot['slot_date'] === $today && $slot['end_time'] <= $now)) {
                $db->rollBack();
                $this->flash('error', 'Geçmiş bir etüt saatine randevu oluşturulamaz.');
                $this->redirect('/panel/etut');
            }

            // Aynı slota mükerrer kayıt kontrolü
            $dupStmt = $db->prepare("
                SELECT id FROM etut_bookings
                WHERE slot_id = ? AND student_id = ? AND status IN ('pending', 'approved', 'completed')
                LIMIT 1
                FOR UPDATE
            ");
            $dupStmt->execute([$slotId, $studentId]);
            if ($dupStmt->fetchColumn()) {
                $db->rollBack();
                $this->flash('error', $isStudent
                    ? 'Bu etüt saatine zaten kayıtlı bir randevunuz bulunuyor.'
                    : 'Seçilen öğrenci bu etüt saatine zaten kayıtlı.');
                $this->redirect('/panel/etut');
            }

            // Kontenjan kontrolü (slot kilidi aktifken)
            $capStmt = $db->prepare("
                SELECT COUNT(*) FROM etut_bookings
                WHERE slot_id = ? AND status IN ('pending', 'approved')
            ");
            $capStmt->execute([$slotId]);
            $bookedCount = (int) $capStmt->fetchColumn();

            if ($bookedCount >= (int) $slot['max_students']) {
                $db->rollBack();
                $this->flash('error', 'Bu etüt saatinin kontenjanı dolmuştur.');
                $this->redirect('/panel/etut');
            }

            // Öğrencinin aynı tarih/saat aralığında başka aktif randevusu var mı?
            $overlapStmt = $db->prepare("
                SELECT eb.id, es.start_time, es.end_time
                FROM etut_bookings eb
                JOIN etut_slots es ON es.id = eb.slot_id
                WHERE eb.student_id = ?
                  AND eb.status IN ('pending', 'approved')
                  AND es.slot_date = ?
                  AND es.start_time < ?
                  AND es.end_time > ?
                LIMIT 1
            ");
            $overlapStmt->execute([$studentId, $slot['slot_date'], $slot['end_time'], $slot['start_time']]);
            if ($ov = $overlapStmt->fetch()) {
                $db->rollBack();
                $ovRange = substr((string) $ov['start_time'], 0, 5) . '–' . substr((string) $ov['end_time'], 0, 5);
                $this->flash('error', "Zaman çakışması: Öğrencinin aynı tarihte ({$ovRange}) başka bir aktif etüt randevusu var.");
                $this->redirect('/panel/etut');
            }

            // Öğrenci için haftalık aktif randevu kotası (max 5)
            if ($isStudent) {
                $quotaStmt = $db->prepare("
                    SELECT COUNT(*)
                    FROM etut_bookings eb
                    JOIN etut_slots es ON es.id = eb.slot_id
                    WHERE eb.student_id = ?
                      AND eb.status IN ('pending', 'approved')
                      AND YEARWEEK(es.slot_date, 1) = YEARWEEK(?, 1)
                ");
                $quotaStmt->execute([$studentId, $slot['slot_date']]);
                $weeklyCount = (int) $quotaStmt->fetchColumn();

                if ($weeklyCount >= self::WEEKLY_STUDENT_QUOTA) {
                    $db->rollBack();
                    $this->flash('error', 'Haftalık aktif birebir / etüt kotanız (' . self::WEEKLY_STUDENT_QUOTA . ' randevu) dolmuştur.');
                    $this->redirect('/panel/etut');
                }
            }

            $ins = $db->prepare("
                INSERT INTO etut_bookings (slot_id, student_id, topic, status, booked_by)
                VALUES (?, ?, ?, ?, ?)
            ");
            $ins->execute([$slotId, $studentId, $topicVal, $initialStatus, $actorId]);
            $bookingId = (int) $db->lastInsertId();

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('EtutController::book error: ' . $e->getMessage());
            $this->flash('error', 'Randevu oluşturulurken bir hata oluştu. Lütfen tekrar deneyin.');
            $this->redirect('/panel/etut');
        }

        // Bildirimler (commit sonrası)
        $dateLabel   = date('d.m.Y', strtotime((string) $slot['slot_date']));
        $timeLabel   = substr((string) $slot['start_time'], 0, 5) . '–' . substr((string) $slot['end_time'], 0, 5);
        $courseLabel = !empty($slot['course_name']) ? " ({$slot['course_name']})" : '';
        $topicLabel  = $topicVal !== null ? " — Konu: {$topicVal}" : '';
        $teacherName = trim((string) ($slot['teacher_name'] ?? 'Öğretmen'));
        $teacherId   = (int) $slot['teacher_id'];

        // 1. Öğretmene bildirim (kendi kendine oluşturmadıysa)
        if ($teacherId > 0 && $teacherId !== $actorId) {
            $tTitle = $isStudent
                ? "Yeni Birebir/Etüt Talebi: {$studentName}"
                : "Birebir/Etüt Randevusu Atandı: {$studentName}";
            $tBody  = "{$studentName} — {$dateLabel} {$timeLabel}{$courseLabel}{$topicLabel}";
            $this->notifyUser($db, $teacherId, $tTitle, $tBody, '/panel/etut');
        }

        // 2. Öğrenciye bildirim (personel atadıysa)
        if ($studentId !== $actorId) {
            $sTitle = "Birebir / Etüt Randevunuz Oluşturuldu";
            $sBody  = "{$teacherName} ile {$dateLabel} {$timeLabel}{$courseLabel} randevunuz onaylandı.{$topicLabel}";
            $this->notifyUser($db, $studentId, $sTitle, $sBody, '/panel/etut');
        }

        // 3. Bağlı velilere bildirim
        $gTitle = $isStudent
            ? "Birebir / Etüt Talebi: {$studentName}"
            : "Birebir / Etüt Randevusu: {$studentName}";
        $gBody  = "{$studentName} için {$teacherName} ile {$dateLabel} {$timeLabel}{$courseLabel} randevusu oluşturuldu" . ($isStudent ? ' (onay bekliyor).' : ' (onaylandı).') . $topicLabel;
        $this->notifyGuardians($db, $studentId, $gTitle, $gBody, '/panel/etut');

        $this->audit('ETUT_BOOK', 'etut', 'etut_booking', $bookingId ?: null, null, [
            'slot_id'    => $slotId,
            'student_id' => $studentId,
            'teacher_id' => $teacherId,
            'slot_date'  => $slot['slot_date'],
            'status'     => $initialStatus,
            'topic'      => $topicVal,
            'booked_by'  => $actorId,
        ]);

        $this->flash('success', $isStudent
            ? "Randevu talebiniz alındı ({$dateLabel} {$timeLabel}). Öğretmen onayı bekleniyor."
            : "{$studentName} için birebir / etüt randevusu onaylı olarak oluşturuldu ({$dateLabel} {$timeLabel}).");
        $this->redirect('/panel/etut');
    }

    // ================================================================
    // RANDEVU DURUMU & ÖĞRETMEN NOTU GÜNCELLE
    // ================================================================

    public function updateStatus(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        Auth::requirePermission('etut_update');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        if (!$this->tablesReady($db)) {
            $this->flash('warning', 'Birebir / Etüt tabloları henüz kurulmamış.');
            $this->redirect('/panel/etut');
        }

        $bookingId = (int) ($params['id'] ?? 0);
        $newStatus = trim((string) ($_POST['status'] ?? ''));
        $allowed   = ['approved', 'completed', 'absent', 'cancelled'];

        if ($bookingId <= 0 || !in_array($newStatus, $allowed, true)) {
            $this->flash('error', 'Geçersiz randevu veya durum seçimi.');
            $this->redirect('/panel/etut');
        }

        $stmt = $db->prepare("
            SELECT eb.*,
                   es.teacher_id, es.slot_date, es.start_time, es.end_time, es.max_students,
                   co.name AS course_name,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
            FROM etut_bookings eb
            JOIN etut_slots es ON es.id = eb.slot_id
            LEFT JOIN courses co ON co.id = es.course_id
            LEFT JOIN users s ON s.id = eb.student_id
            LEFT JOIN users t ON t.id = es.teacher_id
            WHERE eb.id = ?
            LIMIT 1
        ");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();

        if (!$booking) {
            $this->flash('error', 'Randevu kaydı bulunamadı.');
            $this->redirect('/panel/etut');
        }

        // Öğretmen yalnızca kendi slotundaki randevuyu güncelleyebilir
        if (Auth::family() === 'ogretmen' && (int) $booking['teacher_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        // İptalden tekrar onaylıya çekiliyorsa kontenjan kontrolü yap
        if ($newStatus === 'approved' && !in_array($booking['status'], ['pending', 'approved'], true)) {
            $capStmt = $db->prepare("
                SELECT COUNT(*) FROM etut_bookings
                WHERE slot_id = ? AND status IN ('pending', 'approved') AND id <> ?
            ");
            $capStmt->execute([(int) $booking['slot_id'], $bookingId]);
            if ((int) $capStmt->fetchColumn() >= (int) $booking['max_students']) {
                $this->flash('error', 'Bu etüt saatinin kontenjanı dolu olduğu için randevu tekrar onaylanamadı.');
                $this->redirect('/panel/etut');
            }
        }

        $hasNoteParam = array_key_exists('teacher_note', $_POST);
        $teacherNote  = $hasNoteParam
            ? (trim((string) $_POST['teacher_note']) !== '' ? mb_substr(trim((string) $_POST['teacher_note']), 0, 2000) : null)
            : ($booking['teacher_note'] ?? null);

        $db->prepare("
            UPDATE etut_bookings
            SET status = ?, teacher_note = ?
            WHERE id = ?
        ")->execute([$newStatus, $teacherNote, $bookingId]);

        // Öğrenciye ve bağlı velilerine bildirim
        $statusLabel = self::STATUS_META[$newStatus]['label'] ?? $newStatus;
        $dateLabel   = date('d.m.Y', strtotime((string) $booking['slot_date']));
        $timeLabel   = substr((string) $booking['start_time'], 0, 5) . '–' . substr((string) $booking['end_time'], 0, 5);
        $courseLabel = !empty($booking['course_name']) ? " ({$booking['course_name']})" : '';
        $studentName = trim((string) ($booking['student_name'] ?? 'Öğrenci'));
        $teacherName = trim((string) ($booking['teacher_name'] ?? 'Öğretmen'));
        $noteSnippet = $teacherNote !== null ? ' — Öğretmen Notu: ' . mb_substr($teacherNote, 0, 180) : '';

        $studentId = (int) $booking['student_id'];
        $sTitle    = "Birebir / Etüt {$statusLabel}: {$dateLabel} {$timeLabel}";
        $sBody     = "{$teacherName}{$courseLabel} randevunuzun durumu \"{$statusLabel}\" olarak güncellendi.{$noteSnippet}";
        $this->notifyUser($db, $studentId, $sTitle, $sBody, '/panel/etut');

        $gTitle = "Birebir / Etüt {$statusLabel}: {$studentName}";
        $gBody  = "{$studentName} — {$dateLabel} {$timeLabel} ({$teacherName}{$courseLabel}): {$statusLabel}.{$noteSnippet}";
        $this->notifyGuardians($db, $studentId, $gTitle, $gBody, '/panel/etut');

        $this->audit(
            'ETUT_STATUS_UPDATE',
            'etut',
            'etut_booking',
            $bookingId,
            [
                'status'       => $booking['status'],
                'teacher_note' => $booking['teacher_note'],
            ],
            [
                'status'       => $newStatus,
                'teacher_note' => $teacherNote,
            ]
        );

        $this->flash('success', "{$studentName} randevusu \"{$statusLabel}\" olarak güncellendi.");
        $this->redirect('/panel/etut');
    }

    // ================================================================
    // RANDEVU İPTAL ET
    // ================================================================

    public function cancelBooking(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen', 'ogrenci']);
        if (!Auth::can('etut_delete') && !(Auth::hasRole('ogrenci') && Auth::can('etut_create'))) {
            Auth::requirePermission('etut_delete');
        }
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        if (!$this->tablesReady($db)) {
            $this->flash('warning', 'Birebir / Etüt tabloları henüz kurulmamış.');
            $this->redirect('/panel/etut');
        }

        $bookingId = (int) ($params['id'] ?? 0);
        if ($bookingId <= 0) {
            $this->flash('error', 'Geçersiz randevu kimliği.');
            $this->redirect('/panel/etut');
        }

        $stmt = $db->prepare("
            SELECT eb.*,
                   es.teacher_id, es.slot_date, es.start_time, es.end_time,
                   co.name AS course_name,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
            FROM etut_bookings eb
            JOIN etut_slots es ON es.id = eb.slot_id
            LEFT JOIN courses co ON co.id = es.course_id
            LEFT JOIN users s ON s.id = eb.student_id
            LEFT JOIN users t ON t.id = es.teacher_id
            WHERE eb.id = ?
            LIMIT 1
        ");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();

        if (!$booking) {
            $this->flash('error', 'Randevu bulunamadı.');
            $this->redirect('/panel/etut');
        }

        $role    = Auth::family();
        $actorId = (int) Auth::id();

        if ($role === 'ogrenci') {
            if ((int) $booking['student_id'] !== $actorId) {
                $this->redirect('/panel/yetkisiz');
            }
            if (!in_array($booking['status'], ['pending', 'approved'], true)) {
                $this->flash('error', 'Yalnızca bekleyen veya onaylı randevular iptal edilebilir.');
                $this->redirect('/panel/etut');
            }
            $today = date('Y-m-d');
            $now   = date('H:i:s');
            if ($booking['slot_date'] < $today || ($booking['slot_date'] === $today && $booking['start_time'] <= $now)) {
                $this->flash('error', 'Başlamış veya geçmiş bir randevu iptal edilemez.');
                $this->redirect('/panel/etut');
            }
        } elseif ($role === 'ogretmen') {
            if ((int) $booking['teacher_id'] !== $actorId) {
                $this->redirect('/panel/yetkisiz');
            }
        }

        if ($booking['status'] === 'cancelled') {
            $this->flash('info', 'Bu randevu zaten iptal edilmiş.');
            $this->redirect('/panel/etut');
        }

        $db->prepare("UPDATE etut_bookings SET status = 'cancelled' WHERE id = ?")->execute([$bookingId]);

        $dateLabel   = date('d.m.Y', strtotime((string) $booking['slot_date']));
        $timeLabel   = substr((string) $booking['start_time'], 0, 5) . '–' . substr((string) $booking['end_time'], 0, 5);
        $studentName = trim((string) ($booking['student_name'] ?? 'Öğrenci'));
        $teacherName = trim((string) ($booking['teacher_name'] ?? 'Öğretmen'));

        if ($role === 'ogrenci') {
            $this->notifyUser(
                $db,
                (int) $booking['teacher_id'],
                "Birebir / Etüt İptali: {$studentName}",
                "{$studentName}, {$dateLabel} {$timeLabel} randevusunu iptal etti.",
                '/panel/etut'
            );
        } else {
            $this->notifyUser(
                $db,
                (int) $booking['student_id'],
                "Birebir / Etüt İptal Edildi: {$dateLabel} {$timeLabel}",
                "{$teacherName} ile olan {$dateLabel} {$timeLabel} randevunuz iptal edildi.",
                '/panel/etut'
            );
            $this->notifyGuardians(
                $db,
                (int) $booking['student_id'],
                "Birebir / Etüt İptali: {$studentName}",
                "{$studentName} için {$dateLabel} {$timeLabel} ({$teacherName}) randevusu iptal edildi.",
                '/panel/etut'
            );
        }

        $this->audit(
            'ETUT_BOOKING_CANCEL',
            'etut',
            'etut_booking',
            $bookingId,
            ['status' => $booking['status']],
            ['status' => 'cancelled', 'cancelled_by' => $actorId]
        );

        $this->flash('success', 'Birebir / Etüt randevusu iptal edildi.');
        $this->redirect('/panel/etut');
    }

    // ================================================================
    // PRIVATE: ÖĞRENCİ GÖRÜNÜMÜ (etut/index)
    // ================================================================

    private function renderStudentView(\PDO $db, int $studentId): void
    {
        $filterCourse  = (int) $this->query('ders', 0);
        $filterTeacher = (int) $this->query('ogretmen', 0);

        $courses  = $this->fetchActiveCourses($db);
        $teachers = $this->fetchEtutTeachers($db);

        // Müsait yaklaşan birebir/etüt saatleri (booked_count < max_students)
        $slotWhere = [
            'es.is_active = 1',
            '(es.slot_date > CURDATE() OR (es.slot_date = CURDATE() AND es.end_time > CURTIME()))',
        ];
        $slotBinds = [$studentId];

        if ($filterCourse > 0) {
            $slotWhere[] = 'es.course_id = ?';
            $slotBinds[] = $filterCourse;
        }
        if ($filterTeacher > 0) {
            $slotWhere[] = 'es.teacher_id = ?';
            $slotBinds[] = $filterTeacher;
        }

        $slotWhereSql = implode(' AND ', $slotWhere);
        $slotStmt = $db->prepare("
            SELECT es.id, es.teacher_id, es.course_id, es.slot_date, es.start_time, es.end_time,
                   es.classroom, es.max_students, es.notes,
                   co.name AS course_name, co.color_hex,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                   (SELECT COUNT(*) FROM etut_bookings eb1
                    WHERE eb1.slot_id = es.id AND eb1.status IN ('pending', 'approved')) AS booked_count,
                   (SELECT eb2.status FROM etut_bookings eb2
                    WHERE eb2.slot_id = es.id AND eb2.student_id = ? AND eb2.status IN ('pending', 'approved', 'completed')
                    ORDER BY eb2.id DESC LIMIT 1) AS my_booking_status
            FROM etut_slots es
            JOIN users t ON t.id = es.teacher_id
            LEFT JOIN courses co ON co.id = es.course_id
            WHERE {$slotWhereSql}
            HAVING booked_count < es.max_students
            ORDER BY es.slot_date ASC, es.start_time ASC
            LIMIT 100
        ");
        $slotStmt->execute($slotBinds);
        $availableSlots = $slotStmt->fetchAll();

        // Öğrencinin kendi randevuları
        $myStmt = $db->prepare("
            SELECT eb.id, eb.slot_id, eb.topic, eb.status, eb.teacher_note, eb.created_at, eb.updated_at,
                   es.slot_date, es.start_time, es.end_time, es.classroom,
                   co.name AS course_name, co.color_hex,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
            FROM etut_bookings eb
            JOIN etut_slots es ON es.id = eb.slot_id
            JOIN users t ON t.id = es.teacher_id
            LEFT JOIN courses co ON co.id = es.course_id
            WHERE eb.student_id = ?
            ORDER BY es.slot_date DESC, es.start_time DESC, eb.id DESC
            LIMIT 100
        ");
        $myStmt->execute([$studentId]);
        $allBookings = $myStmt->fetchAll();

        $today            = date('Y-m-d');
        $now              = date('H:i:s');
        $upcomingBookings = [];
        $pastBookings     = [];
        $completedCount   = 0;

        foreach ($allBookings as $b) {
            if ($b['status'] === 'completed') {
                $completedCount++;
            }
            $isUpcomingActive = in_array($b['status'], ['pending', 'approved'], true)
                && ($b['slot_date'] > $today || ($b['slot_date'] === $today && $b['end_time'] > $now));
            $b['can_cancel'] = in_array($b['status'], ['pending', 'approved'], true)
                && ($b['slot_date'] > $today || ($b['slot_date'] === $today && $b['start_time'] > $now));

            if ($isUpcomingActive) {
                $upcomingBookings[] = $b;
            } else {
                $pastBookings[] = $b;
            }
        }
        // Yaklaşanları en yakından uzağa sırala
        usort($upcomingBookings, static fn(array $a, array $b): int =>
            strcmp($a['slot_date'] . ' ' . $a['start_time'], $b['slot_date'] . ' ' . $b['start_time'])
        );

        // Bu haftaki aktif kota kullanımı
        $qStmt = $db->prepare("
            SELECT COUNT(*)
            FROM etut_bookings eb
            JOIN etut_slots es ON es.id = eb.slot_id
            WHERE eb.student_id = ?
              AND eb.status IN ('pending', 'approved')
              AND YEARWEEK(es.slot_date, 1) = YEARWEEK(CURDATE(), 1)
        ");
        $qStmt->execute([$studentId]);
        $weeklyUsed = (int) $qStmt->fetchColumn();

        $this->view('etut/index', [
            'page_title'       => 'Birebir / Etüt Randevu',
            'tablesReady'      => true,
            'isAdmin'          => false,
            'mode'             => 'student',
            'statusMeta'       => self::STATUS_META,
            'courses'          => $courses,
            'teachers'         => $teachers,
            'filterCourse'     => $filterCourse,
            'filterTeacher'    => $filterTeacher,
            'availableSlots'   => $availableSlots,
            'upcomingBookings' => $upcomingBookings,
            'pastBookings'     => $pastBookings,
            'stats'            => [
                'available'    => count($availableSlots),
                'upcoming'     => count($upcomingBookings),
                'completed'    => $completedCount,
                'weekly_used'  => $weeklyUsed,
                'weekly_quota' => self::WEEKLY_STUDENT_QUOTA,
            ],
        ]);
    }

    // ================================================================
    // PRIVATE: VELİ GÖRÜNÜMÜ (etut/index)
    // ================================================================

    private function renderParentView(\PDO $db, int $guardianId): void
    {
        $chStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS name,
                   cl.name AS class_name,
                   sgl.relationship, sgl.is_primary
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.student_id
            LEFT JOIN class_enrollments ce
                   ON ce.id = (
                       SELECT ce2.id FROM class_enrollments ce2
                       WHERE ce2.student_id = u.id AND ce2.left_at IS NULL
                       ORDER BY ce2.enrolled_at DESC, ce2.id DESC
                       LIMIT 1
                   )
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE sgl.guardian_id = ?
            ORDER BY sgl.is_primary DESC, u.first_name ASC, u.last_name ASC
        ");
        $chStmt->execute([$guardianId]);
        $linkedChildren = $chStmt->fetchAll();

        $selectedChildId = (int) $this->query('cocuk', 0);
        $allowedIds      = array_map(static fn(array $c): int => (int) $c['id'], $linkedChildren);

        if ($selectedChildId > 0 && !in_array($selectedChildId, $allowedIds, true)) {
            $this->redirect('/panel/yetkisiz');
        }

        $targetIds        = $selectedChildId > 0 ? [$selectedChildId] : $allowedIds;
        $upcomingBookings = [];
        $pastBookings     = [];
        $completedCount   = 0;
        $notedCount       = 0;

        if (!empty($targetIds)) {
            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            $bStmt = $db->prepare("
                SELECT eb.id, eb.student_id, eb.topic, eb.status, eb.teacher_note, eb.created_at, eb.updated_at,
                       es.slot_date, es.start_time, es.end_time, es.classroom,
                       co.name AS course_name, co.color_hex,
                       CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                       CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
                FROM etut_bookings eb
                JOIN etut_slots es ON es.id = eb.slot_id
                JOIN users s ON s.id = eb.student_id
                JOIN users t ON t.id = es.teacher_id
                LEFT JOIN courses co ON co.id = es.course_id
                WHERE eb.student_id IN ({$ph})
                ORDER BY es.slot_date DESC, es.start_time DESC, eb.id DESC
                LIMIT 150
            ");
            $bStmt->execute($targetIds);
            $rows = $bStmt->fetchAll();

            $today = date('Y-m-d');
            $now   = date('H:i:s');

            foreach ($rows as $r) {
                if ($r['status'] === 'completed') {
                    $completedCount++;
                }
                if (trim((string) ($r['teacher_note'] ?? '')) !== '') {
                    $notedCount++;
                }
                $isUpcomingActive = in_array($r['status'], ['pending', 'approved'], true)
                    && ($r['slot_date'] > $today || ($r['slot_date'] === $today && $r['end_time'] > $now));
                if ($isUpcomingActive) {
                    $upcomingBookings[] = $r;
                } else {
                    $pastBookings[] = $r;
                }
            }
            usort($upcomingBookings, static fn(array $a, array $b): int =>
                strcmp($a['slot_date'] . ' ' . $a['start_time'], $b['slot_date'] . ' ' . $b['start_time'])
            );
        }

        $this->view('etut/index', [
            'page_title'       => 'Birebir / Etüt Takibi',
            'tablesReady'      => true,
            'isAdmin'          => false,
            'mode'             => 'parent',
            'statusMeta'       => self::STATUS_META,
            'linkedChildren'   => $linkedChildren,
            'selectedChildId'  => $selectedChildId,
            'upcomingBookings' => $upcomingBookings,
            'pastBookings'     => $pastBookings,
            'stats'            => [
                'children'  => count($linkedChildren),
                'upcoming'  => count($upcomingBookings),
                'completed' => $completedCount,
                'noted'     => $notedCount,
            ],
        ]);
    }

    // ================================================================
    // PRIVATE: YÖNETİM / ÖĞRETMEN / REHBERLİK / İDARE GÖRÜNÜMÜ (etut/manage)
    // ================================================================

    private function renderManageView(\PDO $db, string $role, int $userId): void
    {
        $canManage     = in_array($role, ['admin', ...Auth::STAFF_FAMILIES], true);
        $isTeacherOnly = ($role === 'ogretmen');

        $filterTeacher = $isTeacherOnly ? $userId : (int) $this->query('ogretmen', 0);
        $filterCourse  = (int) $this->query('ders', 0);
        $filterStatus  = trim((string) $this->query('durum', ''));
        $filterRange   = trim((string) $this->query('aralik', 'upcoming'));
        if (!in_array($filterRange, ['upcoming', 'today', 'week', 'all'], true)) {
            $filterRange = 'upcoming';
        }
        if ($filterStatus !== '' && !array_key_exists($filterStatus, self::STATUS_META)) {
            $filterStatus = '';
        }

        $courses  = $this->fetchActiveCourses($db);
        $teachers = $this->fetchEtutTeachers($db);
        $students = $canManage ? $this->fetchActiveStudents($db) : [];

        // Slot listesi sorgusu
        $slotWhere = ['1=1'];
        $slotBinds = [];
        if ($filterTeacher > 0) {
            $slotWhere[] = 'es.teacher_id = ?';
            $slotBinds[] = $filterTeacher;
        }
        if ($filterCourse > 0) {
            $slotWhere[] = 'es.course_id = ?';
            $slotBinds[] = $filterCourse;
        }
        if ($filterRange === 'today') {
            $slotWhere[] = 'es.slot_date = CURDATE()';
        } elseif ($filterRange === 'week') {
            $slotWhere[] = 'es.slot_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
        } elseif ($filterRange === 'upcoming') {
            $slotWhere[] = 'es.slot_date >= CURDATE()';
        }

        $slotWhereSql = implode(' AND ', $slotWhere);
        $slotStmt = $db->prepare("
            SELECT es.*,
                   co.name AS course_name, co.color_hex,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                   (SELECT COUNT(*) FROM etut_bookings eb1
                    WHERE eb1.slot_id = es.id AND eb1.status IN ('pending', 'approved')) AS booked_count,
                   (SELECT COUNT(*) FROM etut_bookings eb2
                    WHERE eb2.slot_id = es.id AND eb2.status = 'pending') AS pending_count,
                   (SELECT COUNT(*) FROM etut_bookings eb3
                    WHERE eb3.slot_id = es.id AND eb3.status = 'completed') AS completed_count
            FROM etut_slots es
            JOIN users t ON t.id = es.teacher_id
            LEFT JOIN courses co ON co.id = es.course_id
            WHERE {$slotWhereSql}
            ORDER BY es.is_active DESC, es.slot_date ASC, es.start_time ASC
            LIMIT 150
        ");
        $slotStmt->execute($slotBinds);
        $slots = $slotStmt->fetchAll();

        // Randevu atama modalı için müsait yaklaşan slotlar
        $assignableWhere = [
            'es.is_active = 1',
            '(es.slot_date > CURDATE() OR (es.slot_date = CURDATE() AND es.end_time > CURTIME()))',
        ];
        $assignableBinds = [];
        if ($isTeacherOnly) {
            $assignableWhere[] = 'es.teacher_id = ?';
            $assignableBinds[] = $userId;
        }
        $assignableSql = implode(' AND ', $assignableWhere);
        $assignStmt = $db->prepare("
            SELECT es.id, es.slot_date, es.start_time, es.end_time, es.max_students, es.classroom,
                   co.name AS course_name,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                   (SELECT COUNT(*) FROM etut_bookings eb1
                    WHERE eb1.slot_id = es.id AND eb1.status IN ('pending', 'approved')) AS booked_count
            FROM etut_slots es
            JOIN users t ON t.id = es.teacher_id
            LEFT JOIN courses co ON co.id = es.course_id
            WHERE {$assignableSql}
            HAVING booked_count < es.max_students
            ORDER BY es.slot_date ASC, es.start_time ASC
            LIMIT 100
        ");
        $assignStmt->execute($assignableBinds);
        $assignableSlots = $assignStmt->fetchAll();

        // Randevu talepleri & kayıtları sorgusu
        $bookWhere = ['1=1'];
        $bookBinds = [];
        if ($filterTeacher > 0) {
            $bookWhere[] = 'es.teacher_id = ?';
            $bookBinds[] = $filterTeacher;
        }
        if ($filterCourse > 0) {
            $bookWhere[] = 'es.course_id = ?';
            $bookBinds[] = $filterCourse;
        }
        if ($filterStatus !== '') {
            $bookWhere[] = 'eb.status = ?';
            $bookBinds[] = $filterStatus;
        }
        if ($filterRange === 'today') {
            $bookWhere[] = 'es.slot_date = CURDATE()';
        } elseif ($filterRange === 'week') {
            $bookWhere[] = 'es.slot_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
        } elseif ($filterRange === 'upcoming') {
            $bookWhere[] = "(es.slot_date >= CURDATE() OR eb.status = 'pending')";
        }

        $bookWhereSql = implode(' AND ', $bookWhere);
        $bookStmt = $db->prepare("
            SELECT eb.id, eb.slot_id, eb.student_id, eb.topic, eb.status, eb.teacher_note,
                   eb.booked_by, eb.created_at, eb.updated_at,
                   es.teacher_id, es.slot_date, es.start_time, es.end_time, es.classroom,
                   co.name AS course_name, co.color_hex,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   sp.student_number,
                   (SELECT cl.name FROM class_enrollments ce
                    JOIN classes cl ON cl.id = ce.class_id
                    WHERE ce.student_id = s.id AND ce.left_at IS NULL
                    ORDER BY ce.enrolled_at DESC, ce.id DESC LIMIT 1) AS class_name,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name
            FROM etut_bookings eb
            JOIN etut_slots es ON es.id = eb.slot_id
            JOIN users s ON s.id = eb.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = s.id
            JOIN users t ON t.id = es.teacher_id
            LEFT JOIN courses co ON co.id = es.course_id
            WHERE {$bookWhereSql}
            ORDER BY FIELD(eb.status, 'pending', 'approved', 'completed', 'absent', 'cancelled'),
                     es.slot_date ASC, es.start_time ASC, eb.id DESC
            LIMIT 200
        ");
        $bookStmt->execute($bookBinds);
        $bookings = $bookStmt->fetchAll();

        // Özet istatistikler (rol kapsamına göre genel sayılar)
        $statTeacherSql   = $isTeacherOnly ? ' AND es.teacher_id = ?' : '';
        $statTeacherBinds = $isTeacherOnly ? [$userId] : [];

        $s1 = $db->prepare("
            SELECT COUNT(*) FROM etut_slots es
            WHERE es.is_active = 1
              AND (es.slot_date > CURDATE() OR (es.slot_date = CURDATE() AND es.end_time > CURTIME()))
              {$statTeacherSql}
        ");
        $s1->execute($statTeacherBinds);
        $activeSlotCount = (int) $s1->fetchColumn();

        $s2 = $db->prepare("
            SELECT
                SUM(eb.status = 'pending') AS pending_cnt,
                SUM(eb.status = 'approved' AND es.slot_date >= CURDATE()) AS approved_upcoming_cnt,
                SUM(eb.status = 'completed') AS completed_cnt
            FROM etut_bookings eb
            JOIN etut_slots es ON es.id = eb.slot_id
            WHERE 1=1 {$statTeacherSql}
        ");
        $s2->execute($statTeacherBinds);
        $bStats = $s2->fetch() ?: [];

        $this->view('etut/manage', [
            'page_title'      => $isTeacherOnly ? 'Birebir / Etüt Programım' : 'Birebir / Etüt Yönetimi',
            'role'            => $role,
            'currentUserId'   => $userId,
            'canManage'       => $canManage,
            'isTeacherOnly'   => $isTeacherOnly,
            'statusMeta'      => self::STATUS_META,
            'courses'         => $courses,
            'teachers'        => $teachers,
            'students'        => $students,
            'slots'           => $slots,
            'assignableSlots' => $assignableSlots,
            'bookings'        => $bookings,
            'filterTeacher'   => $filterTeacher,
            'filterCourse'    => $filterCourse,
            'filterStatus'    => $filterStatus,
            'filterRange'     => $filterRange,
            'stats'           => [
                'active_slots'      => $activeSlotCount,
                'pending'           => (int) ($bStats['pending_cnt'] ?? 0),
                'approved_upcoming' => (int) ($bStats['approved_upcoming_cnt'] ?? 0),
                'completed'         => (int) ($bStats['completed_cnt'] ?? 0),
            ],
        ]);
    }

    // ================================================================
    // YARDIMCI METODLAR
    // ================================================================

    private function tablesReady(\PDO $db): bool
    {
        try {
            $s1 = $db->query("SHOW TABLES LIKE 'etut_slots'")->fetchColumn();
            $s2 = $db->query("SHOW TABLES LIKE 'etut_bookings'")->fetchColumn();
            return $s1 !== false && $s2 !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function fetchActiveCourses(\PDO $db): array
    {
        try {
            return $db->query("
                SELECT id, name, color_hex
                FROM courses
                WHERE is_active = 1
                ORDER BY name ASC
            ")->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Derse giren kurucu/idari personel yetkisi olmasa da kendi etütlerini yönetir (v107; yalnız 20 dk'lık talep sistemi). */
    private function requireEtut(string $perm): void
    {
        if (!Auth::can($perm) && class_exists('EtutTalep') && EtutTalep::ready(Database::getInstance()->getConnection())) {
            TeacherScope::requireOwnOr($perm);
            return;
        }
        Auth::requirePermission($perm);
    }

    private function fetchEtutTeachers(\PDO $db): array
    {
        try {
            $isTeacher = Roles::teacherSql($db);
            return $db->query("
                SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name, r.label AS role_label
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE " . Roles::teacherSql($db, ['rehberlik']) . " AND u.status = 'active'
                ORDER BY {$isTeacher} DESC, u.first_name ASC, u.last_name ASC
            ")->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function fetchActiveStudents(\PDO $db): array
    {
        try {
            return $db->query("
                SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name,
                       sp.student_number,
                       (SELECT cl.name FROM class_enrollments ce
                        JOIN classes cl ON cl.id = ce.class_id
                        WHERE ce.student_id = u.id AND ce.left_at IS NULL
                        ORDER BY ce.enrolled_at DESC, ce.id DESC LIMIT 1) AS class_name
                FROM users u
                JOIN roles r ON r.id = u.role_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE r.name = 'ogrenci' AND u.status = 'active'
                ORDER BY u.first_name ASC, u.last_name ASC
                LIMIT 1000
            ")->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function isValidDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function normalizeTime(string $time): ?string
    {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $time, $m)) {
            return null;
        }
        return sprintf('%02d:%02d:%02d', (int) $m[1], (int) $m[2], (int) ($m[3] ?? 0));
    }

    private function notifyUser(\PDO $db, int $userId, string $title, string $body, string $actionUrl): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            $db->prepare("
                INSERT INTO notifications (user_id, type, title, body, action_url)
                VALUES (?, 'etut', ?, ?, ?)
            ")->execute([$userId, mb_substr($title, 0, 200), mb_substr($body, 0, 1000), $actionUrl]);
            if (class_exists('WebPush')) WebPush::queue([$userId], $title, $body, $actionUrl);
        } catch (\Throwable $e) {
            error_log('EtutController::notifyUser error: ' . $e->getMessage());
        }
    }

    private function notifyGuardians(\PDO $db, int $studentId, string $title, string $body, string $actionUrl): void
    {
        if ($studentId <= 0) {
            return;
        }
        try {
            $gStmt = $db->prepare("
                SELECT DISTINCT u.id
                FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id = ? AND u.status = 'active'
            ");
            $gStmt->execute([$studentId]);
            $guardianIds = $gStmt->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($guardianIds as $gid) {
                $this->notifyUser($db, (int) $gid, $title, $body, $actionUrl);
            }
        } catch (\Throwable $e) {
            error_log('EtutController::notifyGuardians error: ' . $e->getMessage());
        }
    }

    private function audit(
        string $action,
        string $module,
        ?string $targetType = null,
        ?int $targetId = null,
        ?array $oldData = null,
        ?array $newData = null
    ): void {
        if (class_exists('AuditService')) {
            AuditService::log($action, $module, $targetType, $targetId, $oldData, $newData);
        }
    }

    // ================================================================
    // YENİ 20 DAKİKALIK ETÜT TALEP SİSTEMİ — UÇLAR
    // ================================================================

    /** GET /panel/etut/acik-saatler?teacher_id=..&student_id=..&date=YYYY-MM-DD (JSON) */
    public function availableSlots(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen', 'ogrenci']);
        $this->requireEtut('etut_read');

        header('Content-Type: application/json; charset=utf-8');
        $db = Database::getInstance()->getConnection();

        if (!class_exists('EtutTalep') || !EtutTalep::ready($db)) {
            echo json_encode(['ok' => false, 'reason' => 'Etüt talep sistemi henüz etkin değil.', 'slots' => []], JSON_UNESCAPED_UNICODE);
            return;
        }

        EtutTalep::expireOverduePending($db);

        $role   = Auth::family();
        $userId = (int) Auth::id();

        $teacherId = TeacherScope::ownOnly('etut_create') ? $userId : (int) ($_GET['teacher_id'] ?? 0);
        $studentId = ($role === 'ogrenci')  ? $userId : (int) ($_GET['student_id'] ?? 0);
        $date      = trim((string) ($_GET['date'] ?? ''));

        if ($teacherId <= 0) {
            echo json_encode(['ok' => false, 'reason' => 'Lütfen bir öğretmen seçin.', 'slots' => []], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ($role !== 'ogrenci' && $studentId <= 0) {
            echo json_encode(['ok' => false, 'reason' => 'Lütfen bir öğrenci seçin.', 'slots' => []], JSON_UNESCAPED_UNICODE);
            return;
        }

        $termId = class_exists('TermController') ? TermController::activeTermId() : null;
        $res    = EtutTalep::getAvailableSlots($db, $teacherId, $studentId, $date, $termId);

        echo json_encode($res, JSON_UNESCAPED_UNICODE);
    }

    /** POST /panel/etut/talep-olustur */
    public function createRequest(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen', 'ogrenci']);
        $this->requireEtut('etut_create');
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $db = Database::getInstance()->getConnection();
        if (!class_exists('EtutTalep') || !EtutTalep::ready($db)) {
            $this->flash('warning', 'Etüt talep tabloları henüz kurulmamış.');
            $this->redirect('/panel/etut');
        }

        $role   = Auth::family();
        $userId = (int) Auth::id();

        $isStudent = ($role === 'ogrenci');
        $isTeacher = TeacherScope::ownOnly('etut_create');

        $teacherId = $isTeacher ? $userId : (int) ($_POST['teacher_id'] ?? 0);
        $studentId = $isStudent ? $userId : (int) ($_POST['student_id'] ?? 0);
        $courseId  = !empty($_POST['course_id']) ? (int) $_POST['course_id'] : null;
        $date      = trim((string) ($_POST['etut_date'] ?? ''));
        $startTime = trim((string) ($_POST['start_time'] ?? ''));
        $topic     = trim((string) ($_POST['topic'] ?? ''));
        $tNote     = $isStudent ? '' : trim((string) ($_POST['teacher_note'] ?? ''));

        // Öğretmen ve öğrenci aktiflik/rol doğrulaması
        $tCheck = $db->prepare("
            SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? AND u.status = 'active' AND " . Roles::teacherSql($db, ['rehberlik']) . "
            LIMIT 1
        ");
        $tCheck->execute([$teacherId]);
        $teacherRow = $tCheck->fetch(\PDO::FETCH_ASSOC);
        if (!$teacherRow) {
            $this->flash('error', 'Geçerli bir aktif öğretmen seçin.');
            $this->redirect('/panel/etut');
        }

        $sCheck = $db->prepare("
            SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? AND u.status = 'active' AND r.name = 'ogrenci'
            LIMIT 1
        ");
        $sCheck->execute([$studentId]);
        $studentRow = $sCheck->fetch(\PDO::FETCH_ASSOC);
        if (!$studentRow) {
            $this->flash('error', 'Geçerli bir aktif öğrenci seçin.');
            $this->redirect('/panel/etut');
        }

        $requestedBy = $isStudent ? 'student' : ($isTeacher ? 'teacher' : 'staff');
        $termId      = class_exists('TermController') ? TermController::activeTermId() : null;

        $res = EtutTalep::createRequest($db, [
            'teacher_id'   => $teacherId,
            'student_id'   => $studentId,
            'course_id'    => $courseId,
            'etut_date'    => $date,
            'start_time'   => $startTime,
            'topic'        => $topic,
            'teacher_note' => $tNote,
            'requested_by' => $requestedBy,
            'created_by'   => $userId,
            'term_id'      => $termId,
        ]);

        if (empty($res['ok'])) {
            $this->flash('error', (string) ($res['error'] ?? 'Etüt talebi oluşturulamadı.'));
            $this->redirect('/panel/etut');
        }

        $reqId       = (int) $res['id'];
        $status      = (string) $res['status'];
        $dateLabel   = date('d.m.Y', strtotime($date));
        $timeLabel   = substr((string) $res['start_time'], 0, 5) . '–' . substr((string) $res['end_time'], 0, 5);
        $teacherName = trim((string) $teacherRow['name']);
        $studentName = trim((string) $studentRow['name']);
        $topicStr    = $topic !== '' ? ' · Konu: ' . TrUpper::text($topic, false) : '';

        if ($status === 'pending') {
            // Öğrenci talep etti → öğretmene bildirim
            EtutTalep::notifyUser(
                $db,
                $teacherId,
                "Yeni Etüt Talebi: {$studentName}",
                "{$studentName}, {$dateLabel} {$timeLabel} için 20 dk etüt talebi gönderdi{$topicStr}. Onaylamak veya reddetmek için tıklayın.",
                '/panel/etut'
            );
            $this->flash('success', "Etüt talebiniz oluşturuldu ({$dateLabel} {$timeLabel} · {$teacherName}). Öğretmen onayı bekleniyor.");
        } else {
            // Öğretmen veya yönetici oluşturdu → doğrudan onaylı, öğrenci & veliye bildirim
            EtutTalep::notifyUser(
                $db,
                $studentId,
                "Yeni Etüt Planlandı: {$dateLabel} {$timeLabel}",
                "{$teacherName} sizin için {$dateLabel} {$timeLabel} saatine birebir etüt oluşturdu (Onaylandı){$topicStr}.",
                '/panel/etut'
            );
            EtutTalep::notifyGuardians(
                $db,
                $studentId,
                "Birebir Etüt Planlandı: {$studentName}",
                "{$studentName} için {$dateLabel} {$timeLabel} tarihinde {$teacherName} ile birebir etüt oluşturuldu.",
                '/panel/etut'
            );
            if ($requestedBy === 'staff' && $teacherId !== $userId) {
                EtutTalep::notifyUser(
                    $db,
                    $teacherId,
                    "Etüt Atandı: {$studentName}",
                    "{$dateLabel} {$timeLabel} tarihinde {$studentName} ile birebir etüt planlandı{$topicStr}.",
                    '/panel/etut'
                );
            }
            $this->flash('success', "{$studentName} için {$dateLabel} {$timeLabel} etütü onaylı olarak oluşturuldu.");
        }

        $this->audit('ETUT_REQUEST_CREATE', 'etut', 'etut_request', $reqId, null, [
            'teacher_id'   => $teacherId,
            'student_id'   => $studentId,
            'etut_date'    => $date,
            'start_time'   => $res['start_time'],
            'end_time'     => $res['end_time'],
            'status'       => $status,
            'requested_by' => $requestedBy,
        ]);

        $this->redirect('/panel/etut');
    }

    /** POST /panel/etut/talep/{id}/onayla */
    public function approveRequest(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        $this->requireEtut('etut_update');
        CSRF::verifyOrFail();

        $db    = Database::getInstance()->getConnection();
        $reqId = (int) ($params['id'] ?? 0);
        $req   = $this->loadRequestById($db, $reqId);
        if (!$req) {
            $this->flash('error', 'Etüt talebi bulunamadı.');
            $this->redirect('/panel/etut');
        }
        if (TeacherScope::ownOnly('etut_update') && (int) $req['teacher_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $res = EtutTalep::approveRequest($db, $reqId, (int) Auth::id());
        if (empty($res['ok'])) {
            $this->flash('error', (string) ($res['error'] ?? 'Talep onaylanamadı.'));
            $this->redirect('/panel/etut');
        }

        $dateLabel   = date('d.m.Y', strtotime((string) $req['etut_date']));
        $timeLabel   = substr((string) $req['start_time'], 0, 5) . '–' . substr((string) $req['end_time'], 0, 5);
        $teacherName = trim((string) ($req['teacher_name'] ?? 'Öğretmen'));
        $studentName = trim((string) ($req['student_name'] ?? 'Öğrenci'));

        EtutTalep::notifyUser(
            $db,
            (int) $req['student_id'],
            "Etüt Talebiniz Onaylandı: {$dateLabel} {$timeLabel}",
            "{$teacherName}, {$dateLabel} {$timeLabel} tarihli etüt talebinizi onayladı.",
            '/panel/etut'
        );
        EtutTalep::notifyGuardians(
            $db,
            (int) $req['student_id'],
            "Birebir Etüt Onaylandı: {$studentName}",
            "{$studentName} için {$dateLabel} {$timeLabel} ({$teacherName}) etüt randevusu onaylandı.",
            '/panel/etut'
        );

        $this->audit('ETUT_REQUEST_APPROVE', 'etut', 'etut_request', $reqId, ['status' => 'pending'], ['status' => 'approved']);
        $this->flash('success', "{$studentName} etüt talebi onaylandı ({$dateLabel} {$timeLabel}).");
        $this->redirect('/panel/etut');
    }

    /** POST /panel/etut/talep/{id}/reddet */
    public function rejectRequest(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        $this->requireEtut('etut_update');
        CSRF::verifyOrFail();

        $db    = Database::getInstance()->getConnection();
        $reqId = (int) ($params['id'] ?? 0);
        $req   = $this->loadRequestById($db, $reqId);
        if (!$req) {
            $this->flash('error', 'Etüt talebi bulunamadı.');
            $this->redirect('/panel/etut');
        }
        if (TeacherScope::ownOnly('etut_update') && (int) $req['teacher_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }
        if ($req['status'] !== 'pending') {
            $this->flash('error', 'Yalnızca onay bekleyen talepler reddedilebilir.');
            $this->redirect('/panel/etut');
        }

        $reasonRaw = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 255);
        $reason    = $reasonRaw !== '' ? TrUpper::text($reasonRaw, false) : null;
        $now       = date('Y-m-d H:i:s');

        $db->prepare("
            UPDATE etut_requests
            SET status = 'rejected', reject_reason = ?, decided_by = ?, decided_at = ?, updated_at = ?
            WHERE id = ? AND status = 'pending'
        ")->execute([$reason, (int) Auth::id(), $now, $now, $reqId]);

        $dateLabel   = date('d.m.Y', strtotime((string) $req['etut_date']));
        $timeLabel   = substr((string) $req['start_time'], 0, 5) . '–' . substr((string) $req['end_time'], 0, 5);
        $teacherName = trim((string) ($req['teacher_name'] ?? 'Öğretmen'));
        $reasonPart  = $reason !== null ? " — Gerekçe: {$reason}" : '';

        EtutTalep::notifyUser(
            $db,
            (int) $req['student_id'],
            "Etüt Talebiniz Reddedildi: {$dateLabel} {$timeLabel}",
            "{$teacherName}, {$dateLabel} {$timeLabel} tarihli etüt talebinizi reddetti.{$reasonPart}",
            '/panel/etut'
        );

        $this->audit('ETUT_REQUEST_REJECT', 'etut', 'etut_request', $reqId, ['status' => 'pending'], [
            'status'        => 'rejected',
            'reject_reason' => $reason,
        ]);
        $this->flash('success', 'Etüt talebi reddedildi ve öğrenciye bildirildi.');
        $this->redirect('/panel/etut');
    }

    /** POST /panel/etut/talep/{id}/durum (Tamamlandı / Gelmedi + öğretmen notu) */
    public function updateRequestStatus(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        $this->requireEtut('etut_update');
        CSRF::verifyOrFail();

        $db        = Database::getInstance()->getConnection();
        $reqId     = (int) ($params['id'] ?? 0);
        $newStatus = trim((string) ($_POST['status'] ?? ''));
        if (!in_array($newStatus, ['completed', 'absent'], true)) {
            $this->flash('error', 'Geçersiz durum seçimi.');
            $this->redirect('/panel/etut');
        }

        $req = $this->loadRequestById($db, $reqId);
        if (!$req) {
            $this->flash('error', 'Etüt kaydı bulunamadı.');
            $this->redirect('/panel/etut');
        }
        if (TeacherScope::ownOnly('etut_update') && (int) $req['teacher_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }
        if (!in_array($req['status'], ['approved', 'completed', 'absent'], true)) {
            $this->flash('error', 'Yalnızca onaylı etütlerin katılım durumu güncellenebilir.');
            $this->redirect('/panel/etut');
        }

        $hasNote = array_key_exists('teacher_note', $_POST);
        $noteRaw = $hasNote ? mb_substr(trim((string) $_POST['teacher_note']), 0, 2000) : null;
        $note    = $hasNote
            ? ($noteRaw !== '' ? TrUpper::text($noteRaw, true) : null)
            : ($req['teacher_note'] ?? null);

        $now = date('Y-m-d H:i:s');
        $db->prepare("
            UPDATE etut_requests
            SET status = ?, teacher_note = ?, updated_at = ?
            WHERE id = ?
        ")->execute([$newStatus, $note, $now, $reqId]);

        $statusLabel = EtutTalep::STATUS_META[$newStatus]['label'] ?? $newStatus;
        $dateLabel   = date('d.m.Y', strtotime((string) $req['etut_date']));
        $timeLabel   = substr((string) $req['start_time'], 0, 5) . '–' . substr((string) $req['end_time'], 0, 5);
        $studentName = trim((string) ($req['student_name'] ?? 'Öğrenci'));
        $teacherName = trim((string) ($req['teacher_name'] ?? 'Öğretmen'));
        $notePart    = $note !== null ? ' — Not: ' . mb_substr($note, 0, 160) : '';

        EtutTalep::notifyUser(
            $db,
            (int) $req['student_id'],
            "Etüt {$statusLabel}: {$dateLabel} {$timeLabel}",
            "{$teacherName} ({$dateLabel} {$timeLabel}) etüt durumu «{$statusLabel}» olarak güncellendi.{$notePart}",
            '/panel/etut'
        );
        EtutTalep::notifyGuardians(
            $db,
            (int) $req['student_id'],
            "Birebir Etüt {$statusLabel}: {$studentName}",
            "{$studentName} — {$dateLabel} {$timeLabel} ({$teacherName}): {$statusLabel}.{$notePart}",
            '/panel/etut'
        );

        $this->audit('ETUT_REQUEST_STATUS', 'etut', 'etut_request', $reqId, ['status' => $req['status']], [
            'status'       => $newStatus,
            'teacher_note' => $note,
        ]);
        $this->flash('success', "{$studentName} etütü «{$statusLabel}» olarak güncellendi.");
        $this->redirect($newStatus === 'absent' ? '/panel/etut?gelmedi_id=' . $reqId : '/panel/etut');
    }

    /** POST /panel/etut/talep/{id}/gelmedi-sms — Tek tıkla Gelmedi işaretle, panel bildirimi + WhatsApp (ve etkinse SMS) */
    public function absentSms(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        $this->requireEtut('etut_update');
        CSRF::verifyOrFail();

        $db    = Database::getInstance()->getConnection();
        $reqId = (int) ($params['id'] ?? 0);
        $req   = $this->loadRequestById($db, $reqId);
        if (!$req) {
            $this->flash('error', 'Etüt kaydı bulunamadı.');
            $this->redirect('/panel/etut');
        }
        if (TeacherScope::ownOnly('etut_update') && (int) $req['teacher_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }
        if (!in_array($req['status'], ['approved', 'absent', 'completed'], true)) {
            $this->flash('error', 'Bu durumdaki bir etüt için gelmedi bildirimi yapılamaz.');
            $this->redirect('/panel/etut');
        }

        $wasAbsent = ($req['status'] === 'absent');
        $now = date('Y-m-d H:i:s');
        if (!$wasAbsent) {
            $db->prepare("UPDATE etut_requests SET status = 'absent', updated_at = ? WHERE id = ?")
               ->execute([$now, $reqId]);
        }

        $dateLabel   = date('d.m.Y', strtotime((string) $req['etut_date']));
        $timeLabel   = substr((string) $req['start_time'], 0, 5) . '–' . substr((string) $req['end_time'], 0, 5);
        $studentName = trim((string) ($req['student_name'] ?? 'Öğrenci'));
        $teacherName = trim((string) ($req['teacher_name'] ?? 'Öğretmen'));

        if (!$wasAbsent) {
            EtutTalep::notifyUser(
                $db,
                (int) $req['student_id'],
                "Etüt Katılımı (Gelmedi): {$dateLabel} {$timeLabel}",
                "{$dateLabel} {$timeLabel} tarihinde {$teacherName} ile planlanan etüte katılmadınız.",
                '/panel/etut'
            );
            EtutTalep::notifyGuardians(
                $db,
                (int) $req['student_id'],
                "Etüt Devamsızlık Bildirimi: {$studentName}",
                EtutTalep::absentSmsText($studentName, (string) $req['etut_date'], (string) $req['start_time'], (string) $req['end_time'], $teacherName),
                '/panel/etut'
            );
        }

        // SMS yalnız kurulu ve etkinse gönderilir; kurulu değilse sessizce atlanır (skipped=true)
        $smsRes = EtutTalep::sendAbsentSms($db, $req);

        $this->audit('ETUT_ABSENT_SMS', 'etut', 'etut_request', $reqId, ['status' => $req['status']], [
            'status'      => 'absent',
            'sms_skipped' => !empty($smsRes['skipped']),
            'sms_ok'      => !empty($smsRes['ok']),
            'sms_message' => $smsRes['message'] ?? '',
        ]);

        if (!empty($smsRes['skipped'])) {
            $this->flash('success', "{$studentName} gelmedi olarak işaretlendi ve veliye panel bildirimi gönderildi. Aşağıdaki WhatsApp düğmesinden veliye mesaj gönderebilirsiniz.");
        } elseif (!empty($smsRes['ok'])) {
            $this->flash('success', "{$studentName} gelmedi olarak işaretlendi; veliye panel bildirimi ve SMS gönderildi.");
        } else {
            $this->flash('warning', "{$studentName} gelmedi olarak işaretlendi; veliye panel bildirimi gitti ancak SMS gönderilemedi ({$smsRes['message']}).");
        }
        $this->redirect('/panel/etut?gelmedi_id=' . $reqId);
    }

    /** POST /panel/etut/talep/{id}/iptal */
    public function cancelRequest(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen', 'ogrenci']);
        if (!Auth::can('etut_delete')
            && !(Auth::hasRole('ogrenci') && Auth::can('etut_create'))
            && !(Auth::hasRole('ogretmen') && Auth::can('etut_update'))
            && !TeacherScope::teaches()
        ) {
            Auth::requirePermission('etut_delete');
        }
        CSRF::verifyOrFail();

        $db    = Database::getInstance()->getConnection();
        $reqId = (int) ($params['id'] ?? 0);
        $req   = $this->loadRequestById($db, $reqId);
        if (!$req) {
            $this->flash('error', 'Etüt kaydı bulunamadı.');
            $this->redirect('/panel/etut');
        }

        $role    = Auth::family();
        $actorId = (int) Auth::id();

        if ($role === 'ogrenci' && (int) $req['student_id'] !== $actorId) {
            $this->redirect('/panel/yetkisiz');
        }
        if (TeacherScope::ownOnly('etut_delete') && (int) $req['teacher_id'] !== $actorId) {
            $this->redirect('/panel/yetkisiz');
        }

        if (!in_array($req['status'], ['pending', 'approved'], true)) {
            $this->flash('error', 'Yalnızca bekleyen veya onaylı etütler iptal edilebilir.');
            $this->redirect('/panel/etut');
        }

        $cfg = EtutTalep::settings($db);
        $isAdminOrManager = in_array($role, ['admin', 'yonetici', 'kurucu'], true);
        $chk = EtutTalep::canCancel(
            (string) $req['etut_date'],
            (string) $req['start_time'],
            $cfg['cancel_before_minutes'],
            $isAdminOrManager
        );
        if (!$chk['ok']) {
            $this->flash('error', $chk['error']);
            $this->redirect('/panel/etut');
        }

        $reasonRaw = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 255);
        $reason    = $reasonRaw !== '' ? TrUpper::text($reasonRaw, false) : null;
        $now       = date('Y-m-d H:i:s');

        $db->prepare("
            UPDATE etut_requests
            SET status = 'cancelled', cancel_reason = ?, cancelled_by = ?, cancelled_at = ?, updated_at = ?
            WHERE id = ?
        ")->execute([$reason, $actorId, $now, $now, $reqId]);

        $dateLabel   = date('d.m.Y', strtotime((string) $req['etut_date']));
        $timeLabel   = substr((string) $req['start_time'], 0, 5) . '–' . substr((string) $req['end_time'], 0, 5);
        $studentName = trim((string) ($req['student_name'] ?? 'Öğrenci'));
        $teacherName = trim((string) ($req['teacher_name'] ?? 'Öğretmen'));
        $reasonPart  = $reason !== null ? " — Gerekçe: {$reason}" : '';

        if ($role === 'ogrenci') {
            EtutTalep::notifyUser(
                $db,
                (int) $req['teacher_id'],
                "Etüt İptal Edildi: {$studentName}",
                "{$studentName}, {$dateLabel} {$timeLabel} tarihli etütü iptal etti.{$reasonPart}",
                '/panel/etut'
            );
        } elseif ((int) $req['teacher_id'] === $actorId) {
            EtutTalep::notifyUser(
                $db,
                (int) $req['student_id'],
                "Etüt İptal Edildi: {$dateLabel} {$timeLabel}",
                "{$teacherName}, {$dateLabel} {$timeLabel} tarihli etütü iptal etti.{$reasonPart}",
                '/panel/etut'
            );
            EtutTalep::notifyGuardians(
                $db,
                (int) $req['student_id'],
                "Birebir Etüt İptal Edildi: {$studentName}",
                "{$studentName} — {$dateLabel} {$timeLabel} ({$teacherName}) etütü iptal edildi.{$reasonPart}",
                '/panel/etut'
            );
        } else {
            EtutTalep::notifyUser(
                $db,
                (int) $req['student_id'],
                "Etüt İptal Edildi: {$dateLabel} {$timeLabel}",
                "{$dateLabel} {$timeLabel} ({$teacherName}) etütünüz yönetim tarafından iptal edildi.{$reasonPart}",
                '/panel/etut'
            );
            EtutTalep::notifyUser(
                $db,
                (int) $req['teacher_id'],
                "Etüt İptal Edildi: {$studentName}",
                "{$dateLabel} {$timeLabel} ({$studentName}) etütü yönetim tarafından iptal edildi.{$reasonPart}",
                '/panel/etut'
            );
        }

        $this->audit('ETUT_REQUEST_CANCEL', 'etut', 'etut_request', $reqId, ['status' => $req['status']], [
            'status'        => 'cancelled',
            'cancel_reason' => $reason,
        ]);
        $this->flash('success', "Etüt iptal edildi ({$dateLabel} {$timeLabel}).");
        $this->redirect('/panel/etut');
    }

    /** POST /panel/etut/ayarlar */
    public function saveSettings(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('etut_settings');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        if (!class_exists('EtutTalep') || !EtutTalep::ready($db)) {
            $this->flash('warning', 'Etüt talep tabloları henüz kurulmamış.');
            $this->redirect('/panel/etut');
        }

        $old = EtutTalep::settings($db);
        $new = EtutTalep::saveSettings($db, $_POST, (int) Auth::id());

        $this->audit('ETUT_SETTINGS_UPDATE', 'etut', 'etut_settings', null, $old, $new);
        $this->flash('success', 'Etüt ayarları kaydedildi.');
        $this->redirect('/panel/etut');
    }

    // ================================================================
    // YENİ TALEP SİSTEMİ GÖRÜNÜM HAZIRLAYICILARI
    // ================================================================

    private function renderStudentRequestView(\PDO $db, int $studentId): void
    {
        $cfg      = EtutTalep::settings($db);
        $teachers = $this->fetchEtutTeachers($db);
        $courses  = $this->fetchActiveCourses($db);

        $st = $db->prepare("
            SELECT er.*,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                   co.name AS course_name
            FROM etut_requests er
            JOIN users t ON t.id = er.teacher_id
            LEFT JOIN courses co ON co.id = er.course_id
            WHERE er.student_id = ?
            ORDER BY FIELD(er.status, 'pending', 'approved', 'completed', 'absent', 'rejected', 'expired', 'cancelled'),
                     er.etut_date DESC, er.start_time DESC, er.id DESC
            LIMIT 100
        ");
        $st->execute([$studentId]);
        $requests = $st->fetchAll(\PDO::FETCH_ASSOC);

        $today   = date('Y-m-d');
        $nowTime = date('H:i:s');
        $todayUsed   = 0;
        $pendingCnt  = 0;
        $upcomingCnt = 0;
        $completedCnt = 0;

        foreach ($requests as $r) {
            if ($r['status'] === 'pending') {
                $pendingCnt++;
                $upcomingCnt++;
            } elseif ($r['status'] === 'approved' && ($r['etut_date'] > $today || ($r['etut_date'] === $today && $r['end_time'] >= $nowTime))) {
                $upcomingCnt++;
            } elseif ($r['status'] === 'completed') {
                $completedCnt++;
            }
            if ($r['etut_date'] === $today && in_array($r['status'], ['pending', 'approved'], true)) {
                $todayUsed++;
            }
        }

        $legacyBookings = $this->fetchLegacyBookings($db, ['student_id' => $studentId]);

        $this->view('etut/talep_student', [
            'page_title'     => 'Birebir / Etüt Randevularım',
            'teachers'       => $teachers,
            'courses'        => $courses,
            'requests'       => $requests,
            'legacyBookings' => $legacyBookings,
            'settings'       => $cfg,
            'statusMeta'     => EtutTalep::STATUS_META,
            'canCreate'      => Auth::can('etut_create'),
            'stats'          => [
                'today_used'    => $todayUsed,
                'daily_limit'   => $cfg['daily_limit'],
                'pending'       => $pendingCnt,
                'pending_limit' => $cfg['pending_limit'],
                'upcoming'      => $upcomingCnt,
                'completed'     => $completedCnt,
            ],
        ]);
    }

    private function renderParentRequestView(\PDO $db, int $guardianId): void
    {
        $cStmt = $db->prepare("
            SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name,
                   sp.student_number,
                   (SELECT cl.name FROM class_enrollments ce
                    JOIN classes cl ON cl.id = ce.class_id
                    WHERE ce.student_id = u.id AND ce.left_at IS NULL
                    ORDER BY ce.enrolled_at DESC, ce.id DESC LIMIT 1) AS class_name
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE sgl.guardian_id = ? AND u.status = 'active'
            ORDER BY sgl.is_primary DESC, u.first_name ASC
        ");
        $cStmt->execute([$guardianId]);
        $children = $cStmt->fetchAll(\PDO::FETCH_ASSOC);

        $childIds = array_map(static fn($c) => (int) $c['id'], $children);
        $requests = [];
        $legacyBookings = [];

        if (!empty($childIds)) {
            $ph = implode(',', array_fill(0, count($childIds), '?'));
            $st = $db->prepare("
                SELECT er.*,
                       CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                       CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                       co.name AS course_name
                FROM etut_requests er
                JOIN users s ON s.id = er.student_id
                JOIN users t ON t.id = er.teacher_id
                LEFT JOIN courses co ON co.id = er.course_id
                WHERE er.student_id IN ({$ph})
                ORDER BY er.etut_date DESC, er.start_time DESC, er.id DESC
                LIMIT 100
            ");
            $st->execute($childIds);
            $requests = $st->fetchAll(\PDO::FETCH_ASSOC);
            $legacyBookings = $this->fetchLegacyBookings($db, ['student_ids' => $childIds]);
        }

        $this->view('etut/talep_parent', [
            'page_title'     => 'Öğrenci Birebir / Etüt Takibi',
            'children'       => $children,
            'requests'       => $requests,
            'legacyBookings' => $legacyBookings,
            'statusMeta'     => EtutTalep::STATUS_META,
        ]);
    }

    private function renderManageRequestView(\PDO $db, string $role, int $userId): void
    {
        $isTeacherOnly = TeacherScope::ownOnly('etut_read');
        $teaches       = TeacherScope::teaches();
        $canCreate     = Auth::can('etut_create') || $teaches;
        $canUpdate     = Auth::can('etut_update') || $teaches;
        $canSettings   = Auth::roleGate(['admin', 'yonetici']) && Auth::can('etut_settings');
        $isAdminOrMgr  = in_array($role, ['admin', 'yonetici', 'kurucu'], true);

        $filterTeacher = $isTeacherOnly ? $userId : (int) ($_GET['ogretmen'] ?? 0);
        $filterStatus  = trim((string) ($_GET['durum'] ?? ''));
        $filterRange   = trim((string) ($_GET['aralik'] ?? 'upcoming'));

        if (!in_array($filterRange, ['today', 'week', 'upcoming', 'all'], true)) {
            $filterRange = 'upcoming';
        }
        if ($filterStatus !== '' && !isset(EtutTalep::STATUS_META[$filterStatus])) {
            $filterStatus = '';
        }

        $where = ['1=1'];
        $binds = [];
        if ($filterTeacher > 0) {
            $where[] = 'er.teacher_id = ?';
            $binds[] = $filterTeacher;
        }
        if ($filterStatus !== '') {
            $where[] = 'er.status = ?';
            $binds[] = $filterStatus;
        }
        if ($filterRange === 'today') {
            $where[] = 'er.etut_date = CURDATE()';
        } elseif ($filterRange === 'week') {
            $where[] = 'er.etut_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
        } elseif ($filterRange === 'upcoming') {
            $where[] = "(er.etut_date >= CURDATE() OR er.status = 'pending')";
        }

        $whereSql = implode(' AND ', $where);
        $st = $db->prepare("
            SELECT er.*,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   sp.student_number,
                   (SELECT cl.name FROM class_enrollments ce
                    JOIN classes cl ON cl.id = ce.class_id
                    WHERE ce.student_id = s.id AND ce.left_at IS NULL
                    ORDER BY ce.enrolled_at DESC, ce.id DESC LIMIT 1) AS class_name,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                   co.name AS course_name
            FROM etut_requests er
            JOIN users s ON s.id = er.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = s.id
            JOIN users t ON t.id = er.teacher_id
            LEFT JOIN courses co ON co.id = er.course_id
            WHERE {$whereSql}
            ORDER BY FIELD(er.status, 'pending', 'approved', 'completed', 'absent', 'rejected', 'expired', 'cancelled'),
                     er.etut_date ASC, er.start_time ASC, er.id DESC
            LIMIT 250
        ");
        $st->execute($binds);
        $requests = $st->fetchAll(\PDO::FETCH_ASSOC);

        // Özet istatistikler
        $statWhere = $isTeacherOnly ? 'WHERE teacher_id = ?' : '';
        $statBinds = $isTeacherOnly ? [$userId] : [];
        $sStmt = $db->prepare("
            SELECT
                SUM(status = 'pending') AS pending_cnt,
                SUM(status = 'approved' AND etut_date >= CURDATE()) AS approved_upcoming_cnt,
                SUM(status = 'completed') AS completed_cnt,
                SUM(status = 'absent') AS absent_cnt
            FROM etut_requests
            {$statWhere}
        ");
        $sStmt->execute($statBinds);
        $statRow = $sStmt->fetch(\PDO::FETCH_ASSOC) ?: [];

        $cfg            = EtutTalep::settings($db);
        $teachers       = $this->fetchEtutTeachers($db);
        $students       = $canCreate ? $this->fetchActiveStudents($db) : [];
        $courses        = $this->fetchActiveCourses($db);
        $legacyBookings = $this->fetchLegacyBookings($db, $isTeacherOnly ? ['teacher_id' => $userId] : []);
        $smsReady       = EtutTalep::isSmsReady($db);
        $absentWaMap    = $canUpdate ? EtutTalep::guardianWhatsAppLinksForRequests($db, TeacherScope::ownOnly('etut_update')
            ? array_values(array_filter($requests, static fn (array $r): bool => (int) $r['teacher_id'] === $userId)) : $requests) : [];

        // Yönlendirme sonrası aynı sayfada açık kalan «Gelmedi — Veliye WhatsApp» paneli
        $absentBanner = null;
        $gelmediId = (int) ($_GET['gelmedi_id'] ?? 0);
        if ($canUpdate && $gelmediId > 0) {
            $gReq = $this->loadRequestById($db, $gelmediId);
            if ($gReq
                && ($gReq['status'] ?? '') === 'absent'
                && (!TeacherScope::ownOnly('etut_update') || (int) $gReq['teacher_id'] === $userId)
            ) {
                $absentBanner = [
                    'req'       => $gReq,
                    'message'   => EtutTalep::absentSmsText(
                        (string) ($gReq['student_name'] ?? 'Öğrenci'),
                        (string) ($gReq['etut_date'] ?? ''),
                        (string) ($gReq['start_time'] ?? ''),
                        (string) ($gReq['end_time'] ?? ''),
                        (string) ($gReq['teacher_name'] ?? 'Öğretmen')
                    ),
                    'guardians' => EtutTalep::guardianWhatsAppLinks($db, $gReq),
                ];
            }
        }

        $this->view('etut/talep_manage', [
            'page_title'       => $isTeacherOnly ? 'Birebir / Etüt Programım' : 'Birebir / Etüt Yönetimi',
            'role'             => $role,
            'currentUserId'    => $userId,
            'isTeacherOnly'    => $isTeacherOnly,
            'isAdminOrManager' => $isAdminOrMgr,
            'canCreate'        => $canCreate,
            'canUpdate'        => $canUpdate,
            'createOwnOnly'    => TeacherScope::ownOnly('etut_create'),
            'updateOwnOnly'    => TeacherScope::ownOnly('etut_update'),
            'canSettings'      => $canSettings,
            'smsReady'         => $smsReady,
            'absentWaMap'      => $absentWaMap,
            'absentBanner'     => $absentBanner,
            'settings'         => $cfg,
            'statusMeta'       => EtutTalep::STATUS_META,
            'teachers'         => $teachers,
            'students'         => $students,
            'courses'          => $courses,
            'requests'         => $requests,
            'legacyBookings'   => $legacyBookings,
            'filterTeacher'    => $filterTeacher,
            'filterStatus'     => $filterStatus,
            'filterRange'      => $filterRange,
            'stats'            => [
                'pending'           => (int) ($statRow['pending_cnt'] ?? 0),
                'approved_upcoming' => (int) ($statRow['approved_upcoming_cnt'] ?? 0),
                'completed'         => (int) ($statRow['completed_cnt'] ?? 0),
                'absent'            => (int) ($statRow['absent_cnt'] ?? 0),
            ],
        ]);
    }

    private function loadRequestById(\PDO $db, int $id): ?array
    {
        if ($id <= 0 || !class_exists('EtutTalep') || !EtutTalep::ready($db)) {
            return null;
        }
        $st = $db->prepare("
            SELECT er.*,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                   co.name AS course_name
            FROM etut_requests er
            LEFT JOIN users s ON s.id = er.student_id
            LEFT JOIN users t ON t.id = er.teacher_id
            LEFT JOIN courses co ON co.id = er.course_id
            WHERE er.id = ?
            LIMIT 1
        ");
        $st->execute([$id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Eski slot sisteminden kalan kayıtları salt okunur geçmiş olarak okur (asla silmez). */
    private function fetchLegacyBookings(\PDO $db, array $scope = []): array
    {
        if (!$this->tablesReady($db)) {
            return [];
        }
        try {
            $where = ['1=1'];
            $binds = [];
            if (!empty($scope['student_id'])) {
                $where[] = 'eb.student_id = ?';
                $binds[] = (int) $scope['student_id'];
            } elseif (!empty($scope['student_ids']) && is_array($scope['student_ids'])) {
                $ids = array_values(array_filter(array_map('intval', $scope['student_ids'])));
                if (!$ids) {
                    return [];
                }
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $where[] = "eb.student_id IN ({$ph})";
                $binds = array_merge($binds, $ids);
            } elseif (!empty($scope['teacher_id'])) {
                $where[] = 'es.teacher_id = ?';
                $binds[] = (int) $scope['teacher_id'];
            }

            $whereSql = implode(' AND ', $where);
            $st = $db->prepare("
                SELECT eb.id, eb.topic, eb.status, eb.teacher_note, eb.created_at,
                       es.slot_date, es.start_time, es.end_time, es.classroom,
                       CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                       CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                       co.name AS course_name
                FROM etut_bookings eb
                JOIN etut_slots es ON es.id = eb.slot_id
                LEFT JOIN users s ON s.id = eb.student_id
                LEFT JOIN users t ON t.id = es.teacher_id
                LEFT JOIN courses co ON co.id = es.course_id
                WHERE {$whereSql}
                ORDER BY es.slot_date DESC, es.start_time DESC, eb.id DESC
                LIMIT 30
            ");
            $st->execute($binds);
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
