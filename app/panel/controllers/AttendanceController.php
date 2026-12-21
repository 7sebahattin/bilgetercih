<?php
/**
 * AttendanceController — Yoklama Yönetimi
 *
 * Routes:
 *   GET  /panel/yoklama                → index()        ?program_id=X&tarih=YYYY-MM-DD
 *   GET  /panel/yoklama/gecici         → substitute()   (v74: geçici girilen ders)
 *   GET  /panel/yoklama/alinmayan      → missing()      (v75: yönetici/muhasebe takibi)
 *   POST /panel/yoklama/uyar           → warnTeacher()
 *   POST /panel/yoklama/kaydet         → store()
 *   GET  /panel/devamsizlik            → summary()
 *   POST /panel/devamsizlik/veli-bildir → notifyParent()
 */
class AttendanceController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // YOKLAMA ALMA FORMU
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogretmen']);
        Auth::requirePermission('attendance_read');
        $db = Database::getInstance()->getConnection();

        // Uygulama tarihi gelen ders programı yayını (zamanlayıcı kurulmamışsa yedek yol)
        try {
            if (class_exists('DersProgramiYayin') && DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            $this->errorDetail($e, 'ders_programi_activate');
        }

        $scheduleId = (int) $this->query('program_id', 0);
        $date       = $this->query('tarih', date('Y-m-d'));

        // Geçerli tarih formatı kontrolü
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $date = date('Y-m-d');
        }

        // Eğer program_id verilmemişse, bugün yoklaması alınmamış dersleri listele
        if (!$scheduleId) {
            $this->showPendingList($db, $date);
            return;
        }

        // Ders programını çek
        $schedStmt = $db->prepare("
            SELECT cs.*,
                   cl.name AS class_name,
                   co.name AS course_name, co.color_hex,
                   u.first_name AS teacher_first, u.last_name AS teacher_last
            FROM class_schedules cs
            JOIN classes cl  ON cl.id  = cs.class_id
            JOIN courses co  ON co.id  = cs.course_id
            JOIN users u     ON u.id   = cs.teacher_id
            WHERE cs.id = ? AND cs.is_active = 1
            LIMIT 1
        ");
        $schedStmt->execute([$scheduleId]);
        $schedule = $schedStmt->fetch();

        if (!$schedule) {
            $this->flash('error', 'Ders programı bulunamadı.');
            $this->redirect('/panel/yoklama');
        }

        // Yalnızca kendi dersi mi? (admin hariç; v74: geçici girilen ders kuralla açılır)
        $isSubstitute = !Auth::hasRole(['admin']) && (int) $schedule['teacher_id'] !== Auth::id();
        if ($isSubstitute) {
            $this->requireSubstitute($db, $scheduleId, (string) $date, false);
        }

        // Mevcut oturum var mı?
        $sessStmt = $db->prepare("
            SELECT * FROM attendance_sessions
            WHERE schedule_id = ? AND session_date = ?
            LIMIT 1
        ");
        $sessStmt->execute([$scheduleId, $date]);
        $session = $sessStmt->fetch();

        // Yoklamayı dersin öğretmeninden başkası aldıysa adı gösterilir
        $takenBy = '';
        if ($session && (int) $session['teacher_id'] !== (int) $schedule['teacher_id']) {
            $takerStmt = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ? LIMIT 1");
            $takerStmt->execute([(int) $session['teacher_id']]);
            $taker   = $takerStmt->fetch();
            $takenBy = $taker ? trim($taker['first_name'] . ' ' . $taker['last_name']) : '';
        }

        // Sınıf öğrencileri
        $studStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name,
                   sp.student_number, sp.photo_path,
                   ar.status AS saved_status, ar.note AS saved_note, ar.late_minutes
            FROM class_enrollments ce
            JOIN users u ON u.id = ce.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN attendance_records ar
                   ON ar.student_id = ce.student_id
                  AND ar.session_id = :sid
            WHERE ce.class_id = :cid AND ce.left_at IS NULL
            ORDER BY u.first_name, u.last_name
        ");
        $studStmt->execute([
            ':sid' => $session['id'] ?? 0,
            ':cid' => $schedule['class_id'],
        ]);
        $students = $studStmt->fetchAll();

        // İstatistik (önceki yoklamalar için)
        $statsStmt = $db->prepare("
            SELECT ar.student_id,
                   SUM(ar.status = 'absent')  AS absent,
                   SUM(ar.status = 'late')    AS late,
                   SUM(ar.status = 'present') AS present
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ast.class_id = ?
            GROUP BY ar.student_id
        ");
        $statsStmt->execute([$schedule['class_id']]);
        $statsMap = [];
        foreach ($statsStmt->fetchAll() as $row) {
            $statsMap[$row['student_id']] = $row;
        }

        $alreadySaved = ($session && $session['completed_at']);
        $dayNames     = ['', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];

        // Global otomatik yoklama SMS ayarı
        $autoSmsDefault = false;
        try {
            $smsSetStmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'attendance_auto_sms' LIMIT 1");
            $smsSetStmt->execute();
            $autoSmsDefault = ((string) ($smsSetStmt->fetchColumn() ?: '0')) === '1';
        } catch (\Throwable $e) {
            $autoSmsDefault = false;
        }

        $this->view('attendance/form', [
            'page_title'     => 'Yoklama Al — ' . $schedule['course_name'],
            'schedule'       => $schedule,
            'session'        => $session,
            'students'       => $students,
            'statsMap'       => $statsMap,
            'date'           => $date,
            'alreadySaved'   => $alreadySaved,
            'dayNames'       => $dayNames,
            'autoSmsDefault' => $autoSmsDefault,
            'isSubstitute'   => $isSubstitute,
            'takenBy'        => $takenBy,
            'copyFrom'       => $session ? null : $this->nextAttendance($db, $scheduleId, (string) $date),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // GEÇİCİ DERS (v74): boş saatinde başka öğretmenin dersine giren öğretmen
    // ────────────────────────────────────────────────────────────────

    public function substitute(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogretmen']);
        Auth::requirePermission('attendance_create');
        if (!TeacherScope::applies()) {
            $this->redirect('/panel/yoklama');
        }
        $db      = Database::getInstance()->getConnection();
        $lessons = $this->todayLessons($db);
        $now     = SubstituteAttendance::minutes(date('H:i'));
        if (SubstituteAttendance::busyNow(SubstituteAttendance::own($lessons, (int) Auth::id()), $now)) {
            $this->flash('warning', 'Şu anda kendi dersiniz var; geçici ders yoklaması boş saatinizde alınır.');
            $this->redirect('/panel/yoklama');
        }
        $this->view('attendance/substitute', [
            'page_title' => 'Geçici Ders Yoklaması',
            'lessons'    => SubstituteAttendance::candidates($lessons, (int) Auth::id(), $now),
            'date'       => date('Y-m-d'),
            'nowLabel'   => date('H:i'),
        ]);
    }

    /**
     * Bugünün dersleri (çalışılan dönem). Aktif olmayan dönem seçiliyken boş döner: öğretmenin o anki
     * gerçek dersi görülemeyeceği için geçici yoklama kapalıdır.
     */
    private function todayLessons(\PDO $db): array
    {
        if (TermController::viewStatus() !== null) {
            return [];
        }
        return $this->lessonsOn($db, date('Y-m-d'));
    }

    private function lessonsOn(\PDO $db, string $date): array
    {
        $termId = TermController::activeTermId();
        return SubstituteAttendance::lessons($db, $date, $termId, $termId ? TermController::academicYear($termId) : null);
    }

    /** v75: aynı şubenin hemen sonraki dersinin alınmış yoklaması (forma kopyalanabilir); yoksa null. */
    private function nextAttendance(\PDO $db, int $scheduleId, string $date): ?array
    {
        $next = AttendanceReminders::nextLesson($this->lessonsOn($db, $date), $scheduleId);
        if (empty($next['session_id'])) {
            return null;
        }
        $st = $db->prepare("SELECT student_id, status, late_minutes, note FROM attendance_records WHERE session_id = ?");
        $st->execute([(int) $next['session_id']]);
        $rows = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $rows[(int) $r['student_id']] = [
                'status' => self::normStatus($r['status']), 'late' => (int) $r['late_minutes'], 'note' => (string) $r['note'],
            ];
        }
        return $rows ? ['label' => AttendanceReminders::label([$next]), 'rows' => $rows] : null;
    }

    // ────────────────────────────────────────────────────────────────
    // ALINMAYAN YOKLAMALAR (v75): yönetici + muhasebe
    // ────────────────────────────────────────────────────────────────

    /** Muhasebe bu ekranı kullanıcı kararıyla rolüyle görür; ötekilerde attendance_read aranır. */
    private function requireMissingAccess(): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        if (!Auth::hasRole('muhasebe')) {
            Auth::requirePermission('attendance_read');
        }
    }

    public function missing(array $params = []): void
    {
        $this->requireMissingAccess();
        $db    = Database::getInstance()->getConnection();
        $today = date('Y-m-d');
        $date  = (string) $this->query('tarih', $today);
        if (self::dateProblem($date, $today) !== null) {
            $date = $today;
        }
        $lessons = $this->lessonsOn($db, $date);
        $now     = SubstituteAttendance::minutes(date('H:i'));
        $ready   = AttendanceReminders::ready($db);
        $this->view('attendance/missing', [
            'page_title' => 'Alınmayan Yoklamalar',
            'date'       => $date,
            'lessons'    => AttendanceReminders::missing($lessons, $date, $today, $now),
            'endedCount' => count(array_filter($lessons, static fn (array $l): bool =>
                $date < $today || SubstituteAttendance::minutes((string) $l['time_end']) <= $now)),
            'warnings'   => $ready ? AttendanceReminders::warnings($db, $date) : [],
            'ready'      => $ready,
        ]);
    }

    public function warnTeacher(array $params = []): void
    {
        $this->requireMissingAccess();
        CSRF::verifyOrFail();
        SubmitGuard::once();
        $db         = Database::getInstance()->getConnection();
        $today      = date('Y-m-d');
        $date       = is_string($_POST['session_date'] ?? null) ? $_POST['session_date'] : '';
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        if (self::dateProblem($date, $today) !== null || !AttendanceReminders::ready($db)) {
            $this->flash('error', 'Uyarı gönderilemedi.');
            $this->redirect('/panel/yoklama/alinmayan');
        }
        $back   = '/panel/yoklama/alinmayan?tarih=' . $date;
        $lesson = null;
        foreach (AttendanceReminders::missing($this->lessonsOn($db, $date), $date, $today, SubstituteAttendance::minutes(date('H:i'))) as $l) {
            if ((int) $l['schedule_id'] === $scheduleId) {
                $lesson = $l;
            }
        }
        if ($lesson === null) {
            $this->flash('warning', 'Bu dersin yoklaması alınmış ya da ders bulunamadı; uyarı gönderilmedi.');
            $this->redirect($back);
        }
        $teacherId = (int) $lesson['teacher_id'];
        $db->prepare("INSERT INTO attendance_warnings (schedule_id, lesson_date, teacher_id, warned_by, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$scheduleId, $date, $teacherId, (int) Auth::id(), date('Y-m-d H:i:s')]);
        AttendanceReminders::notify($db, [$teacherId], 'Yoklama uyarısı',
            date('d.m.Y', strtotime($date)) . ' ' . AttendanceReminders::label([$lesson]) . ' dersinin yoklamasını almadınız. Lütfen hemen alın.',
            '/panel/yoklama?program_id=' . $scheduleId . '&tarih=' . $date);
        AuditService::log('ATTENDANCE_WARN', 'attendance', 'user', $teacherId, null, ['schedule_id' => $scheduleId, 'session_date' => $date]);
        $this->flash('success', $lesson['teacher_first'] . ' ' . $lesson['teacher_last'] . ' uyarıldı.');
        $this->redirect($back);
    }

    /** Kendi dersi olmayan yoklamaya erişim; kurala uymuyorsa yönlendirir. */
    private function requireSubstitute(\PDO $db, int $scheduleId, string $date, bool $saving): void
    {
        if (!TeacherScope::applies() || !Auth::can('attendance_create') || $date !== date('Y-m-d')) {
            $this->redirect('/panel/yetkisiz');
        }
        $problem = SubstituteAttendance::problem(
            $this->todayLessons($db), (int) Auth::id(), $scheduleId, SubstituteAttendance::minutes(date('H:i')), $saving
        );
        if ($problem !== null) {
            $this->flash('error', $problem);
            $this->redirect('/panel/yoklama');
        }
    }

    // ────────────────────────────────────────────────────────────────
    // YOKLAMA KAYDET
    // ────────────────────────────────────────────────────────────────

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogretmen']);
        Auth::requirePermission('attendance_create');
        CSRF::verifyOrFail();

        $db         = Database::getInstance()->getConnection();
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $date       = trim($_POST['session_date'] ?? date('Y-m-d'));
        $topic      = trim($_POST['topic'] ?? '') ?: null;
        $notes      = trim($_POST['notes'] ?? '') ?: null;

        if (!$scheduleId) {
            $this->flash('error', 'Geçersiz ders programı.');
            $this->redirect('/panel/yoklama');
        }
        // v64: tarih geçerli bir gün olmalı ve ileri tarihli yoklama alınmaz
        if (self::dateProblem($date, date('Y-m-d')) !== null) {
            $this->flash('error', (string) self::dateProblem($date, date('Y-m-d')));
            $this->redirect('/panel/yoklama?program_id=' . $scheduleId);
        }

        // Program var mı ve yetki kontrolü
        $schedStmt = $db->prepare("
            SELECT cs.*, cl.name AS class_name, co.name AS course_name
            FROM class_schedules cs
            JOIN classes cl ON cl.id = cs.class_id
            JOIN courses co ON co.id = cs.course_id
            WHERE cs.id=? AND cs.is_active=1 LIMIT 1
        ");
        $schedStmt->execute([$scheduleId]);
        $schedule = $schedStmt->fetch();

        if (!$schedule) {
            $this->flash('error', 'Ders programı bulunamadı.');
            $this->redirect('/panel/yoklama');
        }
        $isSubstitute = !Auth::hasRole(['admin']) && (int) $schedule['teacher_id'] !== Auth::id();
        if ($isSubstitute) {
            $this->requireSubstitute($db, $scheduleId, $date, true);
        }

        $sendParentSms = (($_POST['send_parent_sms'] ?? '') === '1');
        $absentOrLate  = [];

        $db->beginTransaction();
        try {
            // attendance_sessions upsert
            $existStmt = $db->prepare("
                SELECT id FROM attendance_sessions
                WHERE schedule_id=? AND session_date=? LIMIT 1
            ");
            $existStmt->execute([$scheduleId, $date]);
            $sessionId = $existStmt->fetchColumn();

            if ($sessionId) {
                $db->prepare("
                    UPDATE attendance_sessions
                    SET topic=?, notes=?, completed_at=NOW()
                    WHERE id=?
                ")->execute([$topic, $notes, $sessionId]);
            } else {
                $db->prepare("
                    INSERT INTO attendance_sessions
                        (schedule_id, class_id, teacher_id, session_date, topic, notes, completed_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ")->execute([
                    $scheduleId,
                    $schedule['class_id'],
                    Auth::id(),
                    $date,
                    $topic,
                    $notes,
                ]);
                $sessionId = (int) $db->lastInsertId();
                $sessionTermId = TermIsolation::termForDate($db, $date)
                    ?? (!empty($schedule['term_id']) ? (int) $schedule['term_id'] : TermController::activeTermId());
                TermIsolation::stamp($db, 'attendance_sessions', $sessionId, $sessionTermId);
            }

            // Öğrenci yoklama kayıtları
            $statuses = (array) ($_POST['status'] ?? []);     // ['student_id' => 'present'|'absent'|...]
            $lateMin  = (array) ($_POST['late_minutes'] ?? []);
            $noteArr  = (array) ($_POST['student_note'] ?? []);

            // v64: yalnız bu dersin şubesine o tarihte kayıtlı öğrenciler yazılır (başka şubenin
            // öğrencisine devamsızlık ve veli bildirimi düşülemez)
            $rosterIds = self::rosterIds($db, (int) $schedule['class_id'], $date);
            $skipped   = 0;

            foreach ($statuses as $studentId => $status) {
                $studentId = (int) $studentId;
                if (!isset($rosterIds[$studentId])) {
                    $skipped++;
                    continue;
                }
                $status = self::normStatus($status);
                $lm     = self::normLateMinutes($status, $lateMin[$studentId] ?? 0);
                $snote  = is_string($noteArr[$studentId] ?? null) ? (mb_substr(trim($noteArr[$studentId]), 0, 500) ?: null) : null;

                $db->prepare("
                    INSERT INTO attendance_records
                        (session_id, student_id, status, late_minutes, note)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        status=VALUES(status),
                        late_minutes=VALUES(late_minutes),
                        note=VALUES(note)
                ")->execute([$sessionId, $studentId, $status, $lm, $snote]);

                if ($status === 'absent' || $status === 'late') {
                    $absentOrLate[$studentId] = [
                        'status'       => $status,
                        'late_minutes' => $lm,
                        'note'         => $snote,
                    ];
                }
            }

            $db->commit();

            // Devamsız veya geç kalan öğrencilerin velilerine bildirim ve isteğe bağlı SMS
            $notifCount    = 0;
            $smsSentCount  = 0;
            $smsFailReason = '';
            if (!empty($absentOrLate)) {
                $courseName = (string) ($schedule['course_name'] ?? 'Ders');
                $dateLabel  = date('d.m.Y', strtotime($date) ?: time());

                $stuNameStmt = $db->prepare("SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ? LIMIT 1");
                $guardStmt   = $db->prepare("
                    SELECT u.id, u.first_name, u.last_name, u.phone, sgl.is_primary
                    FROM student_guardian_links sgl
                    JOIN users u ON u.id = sgl.guardian_id
                    WHERE sgl.student_id = ? AND u.status = 'active'
                    ORDER BY sgl.is_primary DESC, sgl.id ASC
                ");
                $notifStmt   = $db->prepare("
                    INSERT INTO notifications (user_id, type, title, body, action_url)
                    VALUES (?, 'absence', ?, ?, ?)
                ");

                $smsService = null;
                if ($sendParentSms) {
                    try {
                        $smsService = SmsService::getInstance();
                    } catch (\Throwable $e) {
                        error_log('AttendanceController::store SmsService init error: ' . $e->getMessage());
                    }
                }

                foreach ($absentOrLate as $sid => $info) {
                    $stuNameStmt->execute([$sid]);
                    $studentName = trim((string) ($stuNameStmt->fetchColumn() ?: 'Öğrenci'));

                    $guardStmt->execute([$sid]);
                    $guardians = $guardStmt->fetchAll();
                    if (empty($guardians)) {
                        continue;
                    }

                    $isLate = ($info['status'] === 'late');
                    $lm     = (int) ($info['late_minutes'] ?? 0);
                    $title  = $isLate
                        ? "Geç Katılım Bildirimi: {$studentName}"
                        : "Devamsızlık Bildirimi: {$studentName}";
                    $body   = $isLate
                        ? "{$studentName}, {$dateLabel} tarihli {$courseName} dersine" . ($lm > 0 ? " {$lm} dakika" : '') . " geç katılmıştır."
                        : "{$studentName}, {$dateLabel} tarihli {$courseName} dersine katılmamıştır.";
                    $actionUrl = '/panel/veli/ogrenci/' . $sid . '/devamsizlik';

                    // 1) Tüm bağlı velilere uygulama içi bildirim
                    foreach ($guardians as $g) {
                        try {
                            $notifStmt->execute([(int) $g['id'], $title, $body, $actionUrl]);
                            $notifCount++;
                            if (class_exists('WebPush')) WebPush::queue([(int) $g['id']], $title, $body, $actionUrl);
                        } catch (\Throwable $e) {
                            error_log('AttendanceController::store notification error: ' . $e->getMessage());
                        }
                    }

                    // 2) Onaylıysa birincil veliye (telefonu olan ilk veliye) kısa SMS / WhatsApp
                    if ($sendParentSms && $smsService !== null) {
                        $primaryPhone = '';
                        foreach ($guardians as $g) {
                            if (!empty($g['phone'])) {
                                $primaryPhone = trim((string) $g['phone']);
                                break;
                            }
                        }

                        if ($primaryPhone !== '') {
                            $smsText = "Sayın Veli, {$body} Bilginize sunarız.";
                            try {
                                $res = $smsService->isEnabled()
                                    ? $smsService->send($primaryPhone, $smsText)
                                    : ($smsService->isWpEnabled() ? $smsService->sendWhatsApp($primaryPhone, $smsText) : ['success' => false, 'message' => 'SMS ve WhatsApp servisleri devre dışı.']);
                                if (!empty($res['success'])) {
                                    $smsSentCount++;
                                } elseif ($smsFailReason === '' && !empty($res['message'])) {
                                    $smsFailReason = (string) $res['message'];
                                }
                            } catch (\Throwable $e) {
                                error_log('AttendanceController::store SMS error: ' . $e->getMessage());
                                if ($smsFailReason === '') {
                                    $smsFailReason = 'SMS gönderimi sırasında hata oluştu.';
                                }
                            }
                        } elseif ($smsFailReason === '') {
                            $smsFailReason = 'Velinin kayıtlı telefon numarası yok.';
                        }
                    }
                }
            }

            $total   = count($statuses);
            $present = count(array_filter($statuses, fn($s) => $s === 'present'));
            $absent  = count(array_filter($statuses, fn($s) => $s === 'absent'));
            $late    = count(array_filter($statuses, fn($s) => $s === 'late'));

            if (class_exists('AuditService')) {
                AuditService::log(
                    'ATTENDANCE_SAVE',
                    'attendance',
                    'attendance_session',
                    (int) $sessionId,
                    null,
                    [
                        'schedule_id'     => $scheduleId,
                        'class_id'        => (int) $schedule['class_id'],
                        'session_date'    => $date,
                        'substitute'      => $isSubstitute,
                        'total'           => $total,
                        'present'         => $present,
                        'absent'          => $absent,
                        'late'            => $late,
                        'send_parent_sms' => $sendParentSms,
                        'notified_count'  => $notifCount,
                        'sms_sent_count'  => $smsSentCount,
                    ]
                );
            }

            $msg = "Yoklama kaydedildi. $present katıldı, $absent gelmedi ($total toplam).";
            if ($sendParentSms && !empty($absentOrLate)) {
                if ($smsSentCount > 0) {
                    $msg .= " {$smsSentCount} veliye SMS/WhatsApp gönderildi.";
                } else {
                    $reasonSuffix = $smsFailReason !== '' ? " ({$smsFailReason})" : ' (servis kapalı veya veli telefonu eksik)';
                    $msg .= ' Veli SMS gönderimi yapılamadı' . $reasonSuffix . '.';
                }
            }
            if ($skipped > 0) {
                $msg .= " {$skipped} öğrenci bu şubeye kayıtlı olmadığı için yazılmadı.";
            }
            $this->flash('success', $msg);
            $this->redirect("/panel/yoklama?program_id=$scheduleId&tarih=$date");

        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Yoklama kaydedilemedi: ' . $e->getMessage());
            $this->redirect("/panel/yoklama?program_id=$scheduleId&tarih=$date");
        }
    }

    // ────────────────────────────────────────────────────────────────
    // DEVAMSIZLIK ÖZETİ
    // ────────────────────────────────────────────────────────────────

    public function summary(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('attendance_read');
        $db = Database::getInstance()->getConnection();

        $classId     = (int) $this->query('sinif', 0);
        $startDate   = $this->query('baslangic', date('Y-m-01'));
        $endDate     = $this->query('bitis', date('Y-m-d'));
        $threshold   = (int) $this->query('esik', 3);  // risk eşiği (gün)
        $selectedDay = trim((string) $this->query('gun', date('Y-m-d')));

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $selectedDay, $dm) || !checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) {
            $selectedDay = date('Y-m-d');
        }

        // Günlük devamsızlık arama listesi (seçili gün için absent / late öğrenciler + birincil veli)
        $dailyWhere = ["ast.session_date = :gun", "ar.status IN ('absent', 'late')"];
        $dailyBinds = [':gun' => $selectedDay];
        if ($classId > 0) {
            $dailyWhere[]       = "ast.class_id = :dcid";
            $dailyBinds[':dcid'] = $classId;
        }
        $dailyWhereStr = 'WHERE ' . implode(' AND ', $dailyWhere);

        $dailyStmt = $db->prepare("
            SELECT ar.id AS record_id, ar.status, ar.late_minutes, ar.note,
                   ast.id AS session_id, ast.session_date,
                   cs.time_start, cs.time_end,
                   u.id AS student_id, u.first_name, u.last_name,
                   sp.student_number,
                   cl.name AS class_name,
                   co.name AS course_name,
                   pg.guardian_id, pg.guardian_name, pg.guardian_phone, pg.guardian_relation
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            JOIN users u ON u.id = ar.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_schedules cs ON cs.id = ast.schedule_id
            LEFT JOIN classes cl ON cl.id = ast.class_id
            LEFT JOIN courses co ON co.id = cs.course_id
            LEFT JOIN (
                SELECT sgl1.student_id,
                       g.id AS guardian_id,
                       CONCAT(g.first_name, ' ', g.last_name) AS guardian_name,
                       g.phone AS guardian_phone,
                       sgl1.relationship AS guardian_relation
                FROM student_guardian_links sgl1
                JOIN users g ON g.id = sgl1.guardian_id
                WHERE sgl1.id = (
                    SELECT sgl2.id
                    FROM student_guardian_links sgl2
                    JOIN users g2 ON g2.id = sgl2.guardian_id
                    WHERE sgl2.student_id = sgl1.student_id
                    ORDER BY sgl2.is_primary DESC, (g2.phone IS NOT NULL AND g2.phone != '') DESC, sgl2.id ASC
                    LIMIT 1
                )
            ) pg ON pg.student_id = u.id
            $dailyWhereStr
            ORDER BY FIELD(ar.status, 'absent', 'late'), cs.time_start ASC, u.first_name ASC
        ");
        $dailyStmt->execute($dailyBinds);
        $dailyAbsences = $dailyStmt->fetchAll();

        $where = ["ast.session_date BETWEEN :start AND :end"];
        $binds = [':start' => $startDate, ':end' => $endDate];

        if ($classId > 0) {
            $where[] = "ast.class_id = :cid";
            $binds[':cid'] = $classId;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $stmt = $db->prepare("
            SELECT u.id AS student_id,
                   u.first_name, u.last_name,
                   sp.student_number,
                   cl.name AS class_name,
                   SUM(ar.status = 'present')  AS present_count,
                   SUM(ar.status = 'absent')   AS absent_count,
                   SUM(ar.status = 'late')     AS late_count,
                   SUM(ar.status = 'excused')  AS excused_count,
                   COUNT(ar.id)                AS total_sessions
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            JOIN users u ON u.id = ar.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            $whereStr
            GROUP BY u.id
            ORDER BY absent_count DESC, u.first_name
        ");
        $stmt->execute($binds);
        $students = $stmt->fetchAll();

        // Risk grubu (eşik veya üzeri devamsız)
        $atRisk = array_filter($students, fn($s) => $s['absent_count'] >= $threshold);

        // Sınıf listesi (filtre için)
        $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll();

        // Genel istatistik
        $totals = [
            'present'  => array_sum(array_column($students, 'present_count')),
            'absent'   => array_sum(array_column($students, 'absent_count')),
            'late'     => array_sum(array_column($students, 'late_count')),
            'excused'  => array_sum(array_column($students, 'excused_count')),
        ];

        $this->view('attendance/summary', [
            'page_title'    => 'Devamsızlık Özeti',
            'students'      => $students,
            'atRisk'        => array_values($atRisk),
            'classes'       => $classes,
            'classId'       => $classId,
            'startDate'     => $startDate,
            'endDate'       => $endDate,
            'threshold'     => $threshold,
            'totals'        => $totals,
            'selectedDay'   => $selectedDay,
            'dailyAbsences' => $dailyAbsences,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // VELİYE TEK TIK DEVAMSIZLIK BİLDİRİMİ (SMS + UYGULAMA)
    // ────────────────────────────────────────────────────────────────

    public function notifyParent(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('attendance_sms');
        CSRF::verifyOrFail();

        $db          = Database::getInstance()->getConnection();
        $studentId   = (int) ($_POST['student_id'] ?? 0);
        $sessionDate = trim((string) ($_POST['session_date'] ?? date('Y-m-d')));
        $status      = trim((string) ($_POST['status'] ?? 'absent'));
        $courseName  = trim((string) ($_POST['course_name'] ?? 'Ders')) ?: 'Ders';
        $lateMinutes = (int) ($_POST['late_minutes'] ?? 0);
        $returnDay   = trim((string) ($_POST['return_day'] ?? $sessionDate));

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $returnDay, $rm) || !checkdate((int) $rm[2], (int) $rm[3], (int) $rm[1])) {
            $returnDay = date('Y-m-d');
        }
        $redirectUrl = '/panel/devamsizlik?gun=' . rawurlencode($returnDay);

        if ($studentId <= 0) {
            $this->flash('error', 'Geçersiz öğrenci bilgisi.');
            $this->redirect($redirectUrl);
        }

        $stuStmt = $db->prepare("SELECT u.id, u.first_name, u.last_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.name = 'ogrenci' LIMIT 1");
        $stuStmt->execute([$studentId]);
        $student = $stuStmt->fetch();
        if (!$student) {
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect($redirectUrl);
        }

        // v64: bildirim gerçek bir devamsızlık / geç kaydına dayanır; durum, ders ve dakika formdan değil kayıttan alınır
        if (self::dateProblem($sessionDate, date('Y-m-d')) !== null) {
            $this->flash('error', 'Geçersiz tarih.');
            $this->redirect($redirectUrl);
        }
        $recStmt = $db->prepare("
            SELECT r.status, r.late_minutes, co.name AS course_name
            FROM attendance_records r
            JOIN attendance_sessions s ON s.id = r.session_id
            LEFT JOIN class_schedules cs ON cs.id = s.schedule_id
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE r.student_id = ? AND s.session_date = ? AND r.status IN ('absent', 'late')
            ORDER BY (r.status = ?) DESC, (co.name = ?) DESC, r.id DESC
            LIMIT 1
        ");
        $recStmt->execute([$studentId, $sessionDate, $status, $courseName]);
        $record = $recStmt->fetch();
        if (!$record) {
            $this->flash('error', 'Bu tarihte öğrencinin devamsızlık veya geç kalma kaydı yok.');
            $this->redirect($redirectUrl);
        }
        $status      = (string) $record['status'];
        $courseName  = trim((string) ($record['course_name'] ?? '')) ?: 'Ders';
        $lateMinutes = self::normLateMinutes($status, $record['late_minutes'] ?? 0);

        $guardStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone, sgl.is_primary
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.guardian_id
            WHERE sgl.student_id = ? AND u.status = 'active'
            ORDER BY sgl.is_primary DESC, (u.phone IS NOT NULL AND u.phone != '') DESC, sgl.id ASC
        ");
        $guardStmt->execute([$studentId]);
        $guardians = $guardStmt->fetchAll();

        if (empty($guardians)) {
            $this->flash('warning', 'Bu öğrenciye bağlı aktif veli kaydı bulunamadı.');
            $this->redirect($redirectUrl);
        }

        $studentName = trim($student['first_name'] . ' ' . $student['last_name']);
        $dateLabel   = date('d.m.Y', strtotime($sessionDate) ?: time());
        $isLate      = ($status === 'late');

        $title = $isLate
            ? "Geç Katılım Bildirimi: {$studentName}"
            : "Devamsızlık Bildirimi: {$studentName}";
        $body  = $isLate
            ? "{$studentName}, {$dateLabel} tarihli {$courseName} dersine" . ($lateMinutes > 0 ? " {$lateMinutes} dakika" : '') . " geç katılmıştır."
            : "{$studentName}, {$dateLabel} tarihli {$courseName} dersine katılmamıştır.";
        $actionUrl = '/panel/veli/ogrenci/' . $studentId . '/devamsizlik';

        // Uygulama içi bildirimler
        $notifCount = 0;
        $notifStmt  = $db->prepare("
            INSERT INTO notifications (user_id, type, title, body, action_url)
            VALUES (?, 'absence', ?, ?, ?)
        ");
        foreach ($guardians as $g) {
            try {
                $notifStmt->execute([(int) $g['id'], $title, $body, $actionUrl]);
                $notifCount++;
                if (class_exists('WebPush')) WebPush::queue([(int) $g['id']], $title, $body, $actionUrl);
            } catch (\Throwable $e) {
                error_log('AttendanceController::notifyParent notification error: ' . $e->getMessage());
            }
        }

        // Birincil veliye SMS / WhatsApp
        $primaryPhone = '';
        $primaryName  = '';
        foreach ($guardians as $g) {
            if (!empty($g['phone'])) {
                $primaryPhone = trim((string) $g['phone']);
                $primaryName  = trim($g['first_name'] . ' ' . $g['last_name']);
                break;
            }
        }

        $smsSuccess = false;
        $smsReason  = '';
        if ($primaryPhone !== '') {
            $smsText = "Sayın Veli, {$body} Bilginize sunarız.";
            try {
                $sms = SmsService::getInstance();
                if ($sms->isEnabled()) {
                    $res = $sms->send($primaryPhone, $smsText);
                } elseif ($sms->isWpEnabled()) {
                    $res = $sms->sendWhatsApp($primaryPhone, $smsText);
                } else {
                    $res = ['success' => false, 'message' => 'SMS ve WhatsApp servisleri devre dışı.'];
                }
                $smsSuccess = !empty($res['success']);
                $smsReason  = (string) ($res['message'] ?? '');
            } catch (\Throwable $e) {
                error_log('AttendanceController::notifyParent SMS error: ' . $e->getMessage());
                $smsReason = 'SMS gönderimi sırasında hata oluştu.';
            }
        } else {
            $smsReason = 'Velinin kayıtlı telefon numarası yok.';
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'ATTENDANCE_NOTIFY_PARENT',
                'attendance',
                'student',
                $studentId,
                null,
                [
                    'session_date'   => $sessionDate,
                    'status'         => $isLate ? 'late' : 'absent',
                    'course_name'    => $courseName,
                    'guardian_name'  => $primaryName,
                    'sms_sent'       => $smsSuccess,
                    'notified_count' => $notifCount,
                ]
            );
        }

        if ($smsSuccess) {
            $this->flash('success', "{$studentName} velisine ({$primaryName}) SMS ve uygulama bildirimi gönderildi.");
        } else {
            $this->flash('warning', "{$studentName} velisine uygulama bildirimi iletildi, ancak SMS gönderilemedi: {$smsReason}");
        }
        $this->redirect($redirectUrl);
    }

    // ────────────────────────────────────────────────────────────────
    // PRIVATE: Bekleyen yoklama listesi
    // ────────────────────────────────────────────────────────────────

    // ────────────────────────────────────────────────────────────────
    // DOĞRULAMA YARDIMCILARI (v64)
    // ────────────────────────────────────────────────────────────────

    /** Geç kalma dakikası üst sınırı (bir ders + teneffüs payı). */
    public const MAX_LATE_MINUTES = 240;

    /** Yoklama tarihi sorunu: biçim / gerçek gün / ileri tarih. Sorun yoksa null. */
    public static function dateProblem(string $date, string $today): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return 'Geçersiz yoklama tarihi.';
        }
        if ($date > $today) {
            return 'İleri tarihli yoklama alınamaz.';
        }
        return null;
    }

    public static function normStatus(mixed $status): string
    {
        return in_array($status, ['present', 'absent', 'late', 'excused'], true) ? (string) $status : 'present';
    }

    /** Geç kalma dakikası yalnız «geç» durumunda, 0–MAX_LATE_MINUTES tam sayı. */
    public static function normLateMinutes(string $status, mixed $raw): int
    {
        if ($status !== 'late' || !is_scalar($raw)) {
            return 0;
        }
        return max(0, min(self::MAX_LATE_MINUTES, (int) $raw));
    }

    /**
     * Şubenin o tarihteki öğrenci listesi: aktif kayıt ya da o tarihten sonra ayrılmış kayıt.
     * @return array<int,true>
     */
    private static function rosterIds(\PDO $db, int $classId, string $date): array
    {
        $st = $db->prepare("
            SELECT DISTINCT ce.student_id FROM class_enrollments ce
            WHERE ce.class_id = ? AND (ce.left_at IS NULL OR ce.left_at >= ?)
        ");
        $st->execute([$classId, $date]);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $sid) {
            $out[(int) $sid] = true;
        }
        return $out;
    }

    private function showPendingList(\PDO $db, string $date): void
    {
        $teacherId   = Auth::id();
        $isAdmin     = Auth::hasRole(['admin']);
        $selectedDow = (int) date('N', strtotime($date) ?: time());

        // Seçili çalışma döneminin (arşiv seçildiyse o dönemin, aksi halde aktif dönemin) dersleri listelenir;
        // Ders Programı (/panel/program) ve üstteki dönem bandıyla tutarlıdır. Yıl türetilemezse filtre uygulanmaz.
        $activeTermId = TermController::activeTermId();
        $academicYear = $activeTermId ? TermController::academicYear($activeTermId) : null;

        $baseQuery = "
            SELECT cs.id AS schedule_id, cs.time_start, cs.time_end, cs.day_of_week,
                   cl.id AS class_id, cl.name AS class_name,
                   co.name AS course_name, co.color_hex,
                   u.first_name AS teacher_first, u.last_name AS teacher_last,
                   (SELECT COUNT(*) FROM class_enrollments ce2
                    WHERE ce2.class_id=cs.class_id AND ce2.left_at IS NULL) AS student_count,
                   (SELECT id FROM attendance_sessions ast2
                    WHERE ast2.schedule_id=cs.id AND ast2.session_date=:date LIMIT 1) AS session_id,
                   (SELECT CONCAT(tu.first_name, ' ', tu.last_name) FROM attendance_sessions ast3
                    JOIN users tu ON tu.id = ast3.teacher_id
                    WHERE ast3.schedule_id=cs.id AND ast3.session_date=:date2
                      AND ast3.teacher_id <> cs.teacher_id LIMIT 1) AS taken_by
            FROM class_schedules cs
            JOIN classes cl  ON cl.id  = cs.class_id
            JOIN courses co  ON co.id  = cs.course_id
            JOIN users u     ON u.id   = cs.teacher_id
            WHERE cs.is_active = 1
              AND cs.day_of_week = :dow
        ";
        [$csFrag, $csBinds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $activeTermId, $academicYear);
        $baseQuery .= $csFrag;

        if (!$isAdmin) {
            $baseQuery .= " AND cs.teacher_id = :tid";
        }

        $baseQuery .= " ORDER BY cs.time_start";

        $stmt = $db->prepare($baseQuery);
        $stmt->bindValue(':date', $date);
        $stmt->bindValue(':date2', $date);
        $stmt->bindValue(':dow', $selectedDow, \PDO::PARAM_INT);
        foreach ($csBinds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        if (!$isAdmin) {
            $stmt->bindValue(':tid', $teacherId, \PDO::PARAM_INT);
        }
        $stmt->execute();
        $schedules = $stmt->fetchAll();

        $dayNames = ['', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
        $todayDow = (int) date('N');

        // Son 7 günün tüm programı (alınmamış yoklamalar)
        $pendingStmt = $db->prepare("
            SELECT cs.id AS schedule_id, cs.time_start, cs.day_of_week,
                   cl.name AS class_name,
                   co.name AS course_name, co.color_hex,
                   dates.d AS session_date
            FROM class_schedules cs
            JOIN classes cl  ON cl.id  = cs.class_id
            JOIN courses co  ON co.id  = cs.course_id
            JOIN (
                SELECT CURDATE() - INTERVAL n DAY AS d
                FROM (
                    SELECT 1 n UNION SELECT 2 UNION SELECT 3
                    UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7
                ) t
            ) dates ON WEEKDAY(dates.d) + 1 = cs.day_of_week
            WHERE cs.is_active = 1
              " . (!$isAdmin ? "AND cs.teacher_id = :tid" : "") . "
              " . $csFrag . "
              AND NOT EXISTS (
                  SELECT 1 FROM attendance_sessions ast
                  WHERE ast.schedule_id = cs.id AND ast.session_date = dates.d
              )
            ORDER BY dates.d DESC, cs.time_start
            LIMIT 20
        ");
        if (!$isAdmin) {
            $pendingStmt->bindValue(':tid', $teacherId, \PDO::PARAM_INT);
        }
        foreach ($csBinds as $k => $v) {
            $pendingStmt->bindValue($k, $v);
        }
        $pendingStmt->execute();
        $pending = $pendingStmt->fetchAll();

        // Boş ekranda yönlendirici ipuçları (yalnızca seçili günde ders yoksa sorgulanır)
        $scheduledDays         = [];
        $otherTermNames        = [];
        $unpublishedDraftCount = 0;

        if (empty($schedules)) {
            try {
                $daysSql = "
                    SELECT DISTINCT cs.day_of_week
                    FROM class_schedules cs
                    WHERE cs.is_active = 1
                    {$csFrag}
                    " . (!$isAdmin ? "AND cs.teacher_id = :tid" : "") . "
                    ORDER BY cs.day_of_week
                ";
                $daysStmt = $db->prepare($daysSql);
                foreach ($csBinds as $k => $v) {
                    $daysStmt->bindValue($k, $v);
                }
                if (!$isAdmin) {
                    $daysStmt->bindValue(':tid', $teacherId, \PDO::PARAM_INT);
                }
                $daysStmt->execute();
                $scheduledDays = array_values(array_filter(
                    array_map('intval', $daysStmt->fetchAll(\PDO::FETCH_COLUMN)),
                    static fn (int $d): bool => $d >= 1 && $d <= 7
                ));

                if (empty($scheduledDays)) {
                    // Başka bir dönemde aktif ders var mı?
                    if ($activeTermId && TermIsolation::has($db, 'class_schedules')) {
                        $otherSql = "
                            SELECT DISTINCT cs.term_id
                            FROM class_schedules cs
                            WHERE cs.is_active = 1
                              AND cs.term_id IS NOT NULL
                              AND cs.term_id <> :cur_tid
                              " . (!$isAdmin ? "AND cs.teacher_id = :tid" : "") . "
                            LIMIT 5
                        ";
                        $otherStmt = $db->prepare($otherSql);
                        $otherStmt->bindValue(':cur_tid', $activeTermId, \PDO::PARAM_INT);
                        if (!$isAdmin) {
                            $otherStmt->bindValue(':tid', $teacherId, \PDO::PARAM_INT);
                        }
                        $otherStmt->execute();
                        foreach ($otherStmt->fetchAll(\PDO::FETCH_COLUMN) as $otId) {
                            $ot = TermController::termById((int) $otId);
                            if ($ot && !empty($ot['name'])) {
                                $otherTermNames[] = (string) $ot['name'];
                            }
                        }
                    }

                    // Ders Programı modülünde henüz yayınlanmamış taslak var mı?
                    if ($activeTermId && class_exists('DersProgrami') && class_exists('DersProgramiYayin')
                        && DersProgrami::ready($db) && DersProgramiYayin::ready($db)
                    ) {
                        $dpTblStmt = $db->prepare("SELECT id FROM dp_tables WHERE term_id = ? LIMIT 1");
                        $dpTblStmt->execute([$activeTermId]);
                        $dpTableId = (int) ($dpTblStmt->fetchColumn() ?: 0);
                        if ($dpTableId > 0) {
                            $pubStmt = $db->prepare("SELECT COUNT(*) FROM dp_versions WHERE table_id = ? AND status = 'yayinda'");
                            $pubStmt->execute([$dpTableId]);
                            if ((int) $pubStmt->fetchColumn() === 0) {
                                $draftSql = "SELECT COUNT(*) FROM dp_lessons WHERE table_id = ?" . (!$isAdmin ? " AND teacher_id = ?" : "");
                                $draftStmt = $db->prepare($draftSql);
                                $draftStmt->execute(!$isAdmin ? [$dpTableId, $teacherId] : [$dpTableId]);
                                $unpublishedDraftCount = (int) $draftStmt->fetchColumn();
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                error_log('AttendanceController::showPendingList hints error: ' . $e->getMessage());
            }
        }

        // v74: «Geçici Derse Gir» düğmesi yalnız öğretmende, bugünün listesinde ve kendi dersi olmayan saatte
        $substituteBusy = null;
        if (TeacherScope::applies() && Auth::can('attendance_create') && $date === date('Y-m-d') && TermController::viewStatus() === null) {
            try {
                $substituteBusy = array_map(
                    static fn (array $l): array => [
                        SubstituteAttendance::minutes((string) $l['time_start']),
                        SubstituteAttendance::minutes((string) $l['time_end']),
                    ],
                    SubstituteAttendance::own($this->todayLessons($db), (int) $teacherId)
                );
            } catch (\Throwable $e) {
                $this->errorDetail($e, 'gecici_yoklama');
            }
        }

        $this->view('attendance/list', [
            'substituteBusy'        => $substituteBusy,
            'nowMinutes'            => SubstituteAttendance::minutes(date('H:i')),
            'page_title'            => 'Yoklama',
            'schedules'             => $schedules,
            'pending'               => $pending,
            'date'                  => $date,
            'dayNames'              => $dayNames,
            'todayDow'              => $todayDow,
            'activeTerm'            => TermController::activeTerm(),
            'scheduledDays'         => $scheduledDays,
            'otherTermNames'        => $otherTermNames,
            'unpublishedDraftCount' => $unpublishedDraftCount,
            'canOpenDp'             => Auth::hasRole(['admin', 'yonetici']) && Auth::can('dp_read'),
        ]);
    }
}
