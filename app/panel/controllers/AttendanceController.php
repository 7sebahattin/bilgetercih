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
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        TeacherScope::requireOwnOr('attendance_read');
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
        $date       = self::dayOr($this->query('tarih'), date('Y-m-d'));

        // Eğer program_id verilmemişse, bugün yoklaması alınmamış dersleri listele
        if (!$scheduleId) {
            $this->showPendingList($db, $date);
            return;
        }

        // v82: ders saati sonradan programdan kalkmış olsa da alınmış yoklama açılıp düzeltilebilir
        $schedule = $this->loadLesson($db, $scheduleId, $date);
        if (!$schedule) {
            $this->flash('error', 'Ders programı bulunamadı.');
            $this->redirect('/panel/yoklama');
        }

        // Yalnızca kendi dersi mi? (Süper Admin ve yetkili idari personel hariç, v91; v74: geçici girilen ders kuralla açılır)
        $isSubstitute = TeacherScope::applies() && (int) $schedule['teacher_id'] !== Auth::id();
        if ($isSubstitute) {
            $this->requireSubstitute($db, $scheduleId, (string) $date, false);
        } elseif ((int) $schedule['teacher_id'] !== Auth::id() && TeacherScope::ownOnly('attendance_read')) {
            $this->redirect('/panel/yetkisiz'); // v107: derse giren kurucu vb. yetkisi yoksa yalnız kendi dersini açar
        }

        // Mevcut oturum var mı?
        $sessStmt = $db->prepare("
            SELECT * FROM attendance_sessions
            WHERE schedule_id = ? AND session_date = ?
            LIMIT 1
        ");
        $sessStmt->execute([$scheduleId, $date]);
        $session = $sessStmt->fetch();

        // v82: yeni yoklama yalnız dersin gününde, dönem içinde ve ders başladığında açılır
        if (!$session && ($problem = $this->newSessionProblem($schedule, $date)) !== null) {
            $this->flash('error', $problem);
            $this->redirect('/panel/yoklama');
        }

        // Yoklamayı dersin öğretmeninden başkası aldıysa adı gösterilir
        $takenBy = '';
        if ($session && (int) $session['teacher_id'] !== (int) $schedule['teacher_id']) {
            $takerStmt = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ? LIMIT 1");
            $takerStmt->execute([(int) $session['teacher_id']]);
            $taker   = $takerStmt->fetch();
            $takenBy = $taker ? trim($taker['first_name'] . ' ' . $taker['last_name']) : '';
        }

        // Sınıf öğrencileri (o tarihteki liste; kayıtta da aynı liste kullanılır)
        $students = self::roster($db, (int) $schedule['class_id'], $date, (int) ($session['id'] ?? 0));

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

        // Sistem Ayarları › Yoklama: SMS kutusu varsayılan işaretli mi?
        $autoSmsDefault = SystemSettings::get('attendance_auto_sms') === '1';

        $this->view('attendance/form', [
            'page_title'     => 'Yoklama Al — ' . $schedule['course_name'],
            'schedule'       => $schedule,
            'session'        => $session,
            'sessionVersion' => self::sessionVersion($session ?: null),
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
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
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

    /** Yetki «Alınmayan Yoklamalar» (attendance_missing, v85); yetki kaydı yokken eski kural (muhasebe rolüyle, ötekiler attendance_read). */
    private function requireMissingAccess(): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        PermissionCatalog::requireNew('attendance_missing');
    }

    /** O günün dersleri: çalışılan dönem değil, TARİHİN dönemi (v82); hiçbir döneme girmeyen günde ders yoktur. */
    private function missingLessons(\PDO $db, string $date): array
    {
        $termId = TermIsolation::termForDate($db, $date);
        if ($termId === null) {
            return [];
        }
        return AttendanceReminders::withStudents($db,
            SubstituteAttendance::lessons($db, $date, $termId, TermController::academicYear($termId)));
    }

    public function missing(array $params = []): void
    {
        $this->requireMissingAccess();
        $db    = Database::getInstance()->getConnection();
        $today = date('Y-m-d');
        $date  = self::dayOr($this->query('tarih'), $today);
        if ($date > $today) {
            $date = $today;
        }
        $lessons = $this->missingLessons($db, $date);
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
        foreach (AttendanceReminders::missing($this->missingLessons($db, $date), $date, $today, SubstituteAttendance::minutes(date('H:i'))) as $l) {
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
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        TeacherScope::requireOwnOr('attendance_create');
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $db         = Database::getInstance()->getConnection();
        $text       = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        $scheduleId = (int) $text('schedule_id');
        $date       = $text('session_date') ?: date('Y-m-d');
        $topic      = mb_substr($text('topic'), 0, 255) ?: null;
        $notes      = mb_substr($text('notes'), 0, 2000) ?: null;

        if (!$scheduleId) {
            $this->flash('error', 'Geçersiz ders programı.');
            $this->redirect('/panel/yoklama');
        }
        // v64: tarih geçerli bir gün olmalı ve ileri tarihli yoklama alınmaz
        if (self::dateProblem($date, date('Y-m-d')) !== null) {
            $this->flash('error', (string) self::dateProblem($date, date('Y-m-d')));
            $this->redirect('/panel/yoklama');
        }

        $schedule = $this->loadLesson($db, $scheduleId, $date);
        if (!$schedule) {
            $this->flash('error', 'Ders programı bulunamadı.');
            $this->redirect('/panel/yoklama');
        }
        $isSubstitute = TeacherScope::applies() && (int) $schedule['teacher_id'] !== Auth::id();
        if ($isSubstitute) {
            $this->requireSubstitute($db, $scheduleId, $date, true);
        } elseif ((int) $schedule['teacher_id'] !== Auth::id() && TeacherScope::ownOnly('attendance_create')) {
            $this->flash('error', 'Yalnız kendi dersinizin yoklamasını kaydedebilirsiniz.');
            $this->redirect('/panel/yoklama');
        }
        $formUrl = "/panel/yoklama?program_id=$scheduleId&tarih=$date";

        // v82: aynı dersin yoklaması aynı anda iki kişi tarafından kaydedilirse çift oturum açılmasın
        $lockName = "bt_yoklama_{$scheduleId}_{$date}";
        $lock     = $db->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            $this->flash('error', 'Bu dersin yoklaması şu anda başka biri tarafından kaydediliyor. Lütfen yeniden deneyin.');
            $this->redirect($formUrl);
        }

        $existStmt = $db->prepare("SELECT * FROM attendance_sessions WHERE schedule_id=? AND session_date=? LIMIT 1");
        $existStmt->execute([$scheduleId, $date]);
        $existing  = $existStmt->fetch() ?: null;
        $sessionId = (int) ($existing['id'] ?? 0);

        // v82: form açıkken yoklamayı başkası kaydettiyse üzerine sessizce yazılmaz
        if (isset($_POST['session_version']) && $_POST['session_version'] !== self::sessionVersion($existing)) {
            $this->flash('warning', 'Siz formdayken bu yoklama başka biri tarafından kaydedildi. Güncel hali aşağıda; değişikliğinizi yeniden yapıp kaydedin.');
            $this->redirect($formUrl);
        }
        if (!$existing && ($problem = $this->newSessionProblem($schedule, $date)) !== null) {
            $this->flash('error', $problem);
            $this->redirect('/panel/yoklama');
        }

        // v64/v82: yalnız bu dersin şubesine o tarihte kayıtlı (ya da bu yoklamada kaydı olan) öğrenciler
        // yazılır; başka şubenin öğrencisine devamsızlık ve veli bildirimi düşülemez
        $rosterIds = self::rosterIds($db, (int) $schedule['class_id'], $date, $sessionId);
        $statuses  = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
        $lateMin   = is_array($_POST['late_minutes'] ?? null) ? $_POST['late_minutes'] : [];
        $noteArr   = is_array($_POST['student_note'] ?? null) ? $_POST['student_note'] : [];
        $rows      = [];
        $skipped   = 0;
        foreach ($statuses as $studentId => $status) {
            $studentId = (int) $studentId;
            if (!isset($rosterIds[$studentId])) {
                $skipped++;
                continue;
            }
            $status = self::normStatus($status);
            $rows[$studentId] = [
                'status'       => $status,
                'late_minutes' => self::normLateMinutes($status, $lateMin[$studentId] ?? 0),
                // «Katıldı»da not kutusu görünmez: önceki durumdan kalan not kaydedilmez
                'note'         => $status !== 'present' && is_string($noteArr[$studentId] ?? null)
                    ? (mb_substr(trim($noteArr[$studentId]), 0, 500) ?: null) : null,
            ];
        }
        if (!$rows) {
            $this->flash('error', 'Kaydedilecek öğrenci yok; yoklama alınmadı.');
            $this->redirect('/panel/yoklama');
        }

        $oldStatuses = [];
        try {
            if ($sessionId) {
                $oldStmt = $db->prepare("SELECT student_id, status FROM attendance_records WHERE session_id = ?");
                $oldStmt->execute([$sessionId]);
                $oldStatuses = array_map('strval', $oldStmt->fetchAll(\PDO::FETCH_KEY_PAIR));
            }
            $db->beginTransaction();
            if ($sessionId) {
                $db->prepare("UPDATE attendance_sessions SET topic=?, notes=?, completed_at=NOW() WHERE id=?")
                    ->execute([$topic, $notes, $sessionId]);
            } else {
                $db->prepare("
                    INSERT INTO attendance_sessions
                        (schedule_id, class_id, teacher_id, session_date, topic, notes, completed_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ")->execute([$scheduleId, $schedule['class_id'], Auth::id(), $date, $topic, $notes]);
                $sessionId = (int) $db->lastInsertId();
                $sessionTermId = TermIsolation::termForDate($db, $date)
                    ?? (!empty($schedule['term_id']) ? (int) $schedule['term_id'] : TermController::activeTermId());
                TermIsolation::stamp($db, 'attendance_sessions', $sessionId, $sessionTermId);
            }
            $recStmt = $db->prepare("
                INSERT INTO attendance_records (session_id, student_id, status, late_minutes, note)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status=VALUES(status), late_minutes=VALUES(late_minutes), note=VALUES(note)
            ");
            foreach ($rows as $studentId => $r) {
                $recStmt->execute([$sessionId, $studentId, $r['status'], $r['late_minutes'], $r['note']]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Yoklama kaydedilemedi. Lütfen yeniden deneyin.' . $this->errorDetail($e, 'yoklama_kaydet'));
            $this->redirect($formUrl);
        }
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);

        // Veli bildirimleri kayıttan sonra; buradaki bir hata kaydı geri almaz
        $sendParentSms = ($_POST['send_parent_sms'] ?? '') === '1';
        $sent = ['notified' => 0, 'sms' => 0, 'sms_wanted' => 0, 'no_phone' => 0, 'no_guardian' => 0, 'reason' => ''];
        try {
            $sent = AttendanceNotify::dispatch($db, $oldStatuses, $rows, $date, (string) $schedule['time_start'], (string) $schedule['course_name'], $sendParentSms);
        } catch (\Throwable $e) {
            $this->errorDetail($e, 'yoklama_bildirim');
            $sent['reason'] = 'Veli bildirimi gönderilirken hata oluştu.';
        }

        $counts = array_count_values(array_column($rows, 'status')) + ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        AuditService::log('ATTENDANCE_SAVE', 'attendance', 'attendance_session', $sessionId, null, [
            'schedule_id'     => $scheduleId,
            'class_id'        => (int) $schedule['class_id'],
            'session_date'    => $date,
            'substitute'      => $isSubstitute,
            'total'           => count($rows),
            'present'         => $counts['present'],
            'absent'          => $counts['absent'],
            'late'            => $counts['late'],
            'excused'         => $counts['excused'],
            'changed'         => count(array_filter($oldStatuses, static fn (string $s, int $sid): bool =>
                isset($rows[$sid]) && $rows[$sid]['status'] !== $s, ARRAY_FILTER_USE_BOTH)),
            'send_parent_sms' => $sendParentSms,
            'notified_count'  => $sent['notified'],
            'sms_sent_count'  => $sent['sms'],
        ]);

        $this->flash('success', self::saveMessage($counts, $sent, $sendParentSms, $skipped));
        $this->redirect($formUrl);
    }

    /** Kayıt sonrası mesaj: durum sayıları + ulaşılan / ulaşılamayan veliler. */
    public static function saveMessage(array $counts, array $sent, bool $smsAsked, int $skipped = 0): string
    {
        $parts = [];
        foreach (['present' => 'katıldı', 'absent' => 'gelmedi', 'late' => 'geç geldi', 'excused' => 'mazeretli'] as $k => $label) {
            if ($counts[$k] > 0 || $k === 'present' || $k === 'absent') {
                $parts[] = $counts[$k] . ' ' . $label;
            }
        }
        $msg = 'Yoklama kaydedildi: ' . implode(', ', $parts) . '.';
        if ($smsAsked && $sent['sms'] > 0) {
            $msg .= " {$sent['sms']} veli SMS'i gönderildi.";
        }
        if ($smsAsked && $sent['sms_wanted'] > $sent['sms']) {
            $msg .= ' ' . ($sent['sms_wanted'] - $sent['sms']) . " SMS gönderilemedi" . ($sent['reason'] !== '' ? ' (' . rtrim($sent['reason'], '.') . ')' : '') . '.';
        }
        if ($smsAsked && $sent['no_phone'] > 0) {
            $msg .= " {$sent['no_phone']} öğrencinin velisinde geçerli cep telefonu yok.";
        }
        if ($sent['no_guardian'] > 0) {
            $msg .= " {$sent['no_guardian']} öğrencinin aktif velisi yok, kimseye bildirim gitmedi.";
        }
        if ($skipped > 0) {
            $msg .= " {$skipped} öğrenci bu şubeye kayıtlı olmadığı için yazılmadı.";
        }
        return $msg;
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
        $today       = date('Y-m-d');
        $startDate   = self::dayOr($this->query('baslangic'), date('Y-m-01'));
        $endDate     = self::dayOr($this->query('bitis'), $today);
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }
        $threshold   = is_scalar($this->query('esik', 3)) ? max(1, min(60, (int) $this->query('esik', 3))) : 3;  // risk eşiği (gün)
        $selectedDay = self::dayOr($this->query('gun'), $today);

        // Günlük devamsızlık arama listesi (seçili gün için absent / late öğrenciler + birincil veli)
        $dailyWhere = ["ast.session_date = :gun", "ar.status IN ('absent', 'late')"];
        $dailyBinds = [':gun' => $selectedDay];
        if ($classId > 0) {
            $dailyWhere[]       = "ast.class_id = :dcid";
            $dailyBinds[':dcid'] = $classId;
        }
        $dailyWhereStr = 'WHERE ' . implode(' AND ', $dailyWhere) . TeacherScope::andClasses('ast.class_id', 'td'); // öğretmen: kendi şubeleri (v91)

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
                JOIN users g ON g.id = sgl1.guardian_id AND g.status = 'active'
                WHERE sgl1.id = (
                    SELECT sgl2.id
                    FROM student_guardian_links sgl2
                    JOIN users g2 ON g2.id = sgl2.guardian_id AND g2.status = 'active'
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

        // v82: bu ders için veliye SMS gitti mi? (öğretmenin kaydında ya da buradan)
        $dailyGuardians = AttendanceNotify::guardians($db, array_values(array_unique(array_map('intval', array_column($dailyAbsences, 'student_id')))));
        $dailyPhones    = array_map(static fn (array $g): string => (string) (AttendanceNotify::smsGuardian($g)['phone'] ?? ''), $dailyGuardians);
        $dailyLog       = AttendanceNotify::sentLog($db, $dailyPhones, $selectedDay);
        foreach ($dailyAbsences as &$da) {
            $last = AttendanceNotify::lastSent($dailyLog, $dailyPhones[(int) $da['student_id']] ?? '', AttendanceNotify::subject(
                trim($da['first_name'] . ' ' . $da['last_name']), (string) $da['session_date'], (string) $da['time_start'], (string) ($da['course_name'] ?? 'Ders')));
            $da['sms_at'] = $last && AttendanceNotify::kindOf($last['message']) === $da['status'] ? $last['created_at'] : null;
        }
        unset($da);

        $where = ["ast.session_date BETWEEN :start AND :end"];
        $binds = [':start' => $startDate, ':end' => $endDate];

        if ($classId > 0) {
            $where[] = "ast.class_id = :cid";
            $binds[':cid'] = $classId;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where) . TeacherScope::andClasses('ast.class_id', 'tw');

        // Önce öğrenci başına toplanır, sonra ad/şube eklenir: iki açık şube kaydı sayıları katlamaz (v82)
        $stmt = $db->prepare("
            SELECT a.*, u.first_name, u.last_name, sp.student_number, cl.name AS class_name
            FROM (
                SELECT ar.student_id,
                       SUM(ar.status = 'present')  AS present_count,
                       SUM(ar.status = 'absent')   AS absent_count,
                       SUM(ar.status = 'late')     AS late_count,
                       SUM(ar.status = 'excused')  AS excused_count,
                       COUNT(DISTINCT CASE WHEN ar.status = 'absent' THEN ast.session_date END) AS absent_days,
                       COUNT(ar.id)                AS total_sessions
                FROM attendance_records ar
                JOIN attendance_sessions ast ON ast.id = ar.session_id
                $whereStr
                GROUP BY ar.student_id
            ) a
            JOIN users u ON u.id = a.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN (
                SELECT student_id, MAX(id) AS eid FROM class_enrollments WHERE left_at IS NULL GROUP BY student_id
            ) le ON le.student_id = u.id
            LEFT JOIN class_enrollments ce ON ce.id = le.eid
            LEFT JOIN classes cl ON cl.id = ce.class_id
            ORDER BY a.absent_days DESC, a.absent_count DESC, u.first_name, u.last_name
        ");
        $stmt->execute($binds);
        $students = $stmt->fetchAll();

        // Risk grubu (eşik veya üzeri devamsız)
        $atRisk = array_filter($students, fn($s) => $s['absent_days'] >= $threshold);

        // Sınıf listesi (filtre için)
        $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1" . TeacherScope::andClasses('classes.id') . " ORDER BY name")->fetchAll();

        // Genel istatistik
        $totals = [
            'present'  => array_sum(array_column($students, 'present_count')),
            'absent'   => array_sum(array_column($students, 'absent_count')),
            'late'     => array_sum(array_column($students, 'late_count')),
            'excused'  => array_sum(array_column($students, 'excused_count')),
        ];

        // Ekranda 100 satır; toplamlar ve risk grubu tüm öğrencilerden hesaplanır
        $studentTotal = count($students);
        $pages        = max(1, (int) ceil($studentTotal / 100));
        $page         = is_scalar($this->query('sayfa', 1)) ? max(1, min($pages, (int) $this->query('sayfa', 1))) : 1;

        $this->view('attendance/summary', [
            'page_title'    => 'Devamsızlık Özeti',
            'students'      => array_slice($students, ($page - 1) * 100, 100),
            'studentTotal'  => $studentTotal,
            'page'          => $page,
            'pages'         => $pages,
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

        SubmitGuard::once();

        $db   = Database::getInstance()->getConnection();
        $post = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        $today = date('Y-m-d');
        // Gönderimden sonra aynı gün ve süzgeçlerle listeye dönülür
        $redirectUrl = '/panel/devamsizlik?' . http_build_query([
            'gun'       => self::dayOr($post('return_day'), $today),
            'baslangic' => self::dayOr($post('baslangic'), date('Y-m-01')),
            'bitis'     => self::dayOr($post('bitis'), $today),
            'sinif'     => (int) $post('sinif'),
            'esik'      => max(1, (int) ($post('esik') ?: 3)),
        ]);

        // v64/v82: bildirim gerçek bir devamsızlık / geç kaydına dayanır; öğrenci, ders ve dakika kayıttan okunur.
        // record_id: aynı gün birden çok ders kaçırıldığında tıklanan satırın dersi gider.
        $recStmt = $db->prepare("
            SELECT r.student_id, r.status, r.late_minutes, s.session_date, cs.time_start, co.name AS course_name,
                   u.first_name, u.last_name
            FROM attendance_records r
            JOIN attendance_sessions s ON s.id = r.session_id
            JOIN users u ON u.id = r.student_id
            JOIN roles ro ON ro.id = u.role_id AND ro.name = 'ogrenci'
            LEFT JOIN class_schedules cs ON cs.id = s.schedule_id
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE r.id = ? AND r.status IN ('absent', 'late')
            LIMIT 1
        ");
        $recStmt->execute([(int) $post('record_id')]);
        $record = $recStmt->fetch();
        if (!$record) {
            $this->flash('error', 'Devamsızlık veya geç kalma kaydı bulunamadı; yoklama düzeltilmiş olabilir.');
            $this->redirect($redirectUrl);
        }
        $studentId   = (int) $record['student_id'];
        if (TeacherScope::applies() && !TeacherScope::canSeeStudent($db, (int) Auth::id(), $studentId)) {
            Auth::denyAccess();
        }
        $sessionDate = (string) $record['session_date'];
        $status      = (string) $record['status'];
        $courseName  = trim((string) ($record['course_name'] ?? '')) ?: 'Ders';
        $studentName = trim($record['first_name'] . ' ' . $record['last_name']);

        $guardians = AttendanceNotify::guardians($db, [$studentId])[$studentId] ?? [];
        if (!$guardians) {
            $this->flash('warning', 'Bu öğrenciye bağlı aktif veli kaydı bulunamadı.');
            $this->redirect($redirectUrl);
        }
        $msg = AttendanceNotify::message($studentName, AttendanceNotify::subject($studentName, $sessionDate, (string) $record['time_start'], $courseName),
            $status, self::normLateMinutes($status, $record['late_minutes'] ?? 0));
        $notifCount = AttendanceNotify::notice($db, $guardians, $studentId, $msg, $sessionDate);

        $target = AttendanceNotify::smsGuardian($guardians);
        $name   = $target ? trim($target['first_name'] . ' ' . $target['last_name']) : '';
        $res    = $target
            ? AttendanceNotify::sms([['phone' => (string) $target['phone'], 'message' => AttendanceNotify::smsText($msg['body'])]])
            : ['sent' => 0, 'reason' => 'Velinin geçerli cep telefonu yok.'];

        AuditService::log('ATTENDANCE_NOTIFY_PARENT', 'attendance', 'student', $studentId, null, [
            'session_date'   => $sessionDate,
            'status'         => $status,
            'course_name'    => $courseName,
            'guardian_name'  => $name,
            'sms_sent'       => $res['sent'] > 0,
            'notified_count' => $notifCount,
        ]);

        if ($res['sent'] > 0) {
            $this->flash('success', "{$studentName} velisine ({$name}) SMS ve uygulama bildirimi gönderildi.");
        } else {
            $this->flash('warning', "{$studentName} velisine uygulama bildirimi iletildi, ancak SMS gönderilemedi: {$res['reason']}");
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

    /** Y-m-d biçiminde gerçek gün; değilse $fallback (dizi parametre dahil). */
    public static function dayOr(mixed $raw, string $fallback): string
    {
        return is_string($raw) && self::dateProblem($raw, '9999-12-31') === null ? $raw : $fallback;
    }

    /**
     * Yeni yoklama açılabilir mi? (v82) Dersin günü, dönem aralığı ve bugünün dersi için başlama saati.
     * @param array{0:string,1:string}|null $range dönemin başlangıç/bitişi
     */
    public static function lessonDayProblem(string $date, int $dayOfWeek, string $timeStart, string $today, int $now, ?array $range): ?string
    {
        $names = ['', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
        if ((int) date('N', strtotime($date)) !== $dayOfWeek) {
            return 'Bu ders ' . ($names[$dayOfWeek] ?? '') . ' günü; ' . date('d.m.Y', strtotime($date)) . ' için yoklama alınamaz.';
        }
        if ($range && ($date < $range[0] || $date > $range[1])) {
            return 'Bu tarih dersin döneminin dışında; yoklama alınamaz.';
        }
        if ($date === $today && $now < SubstituteAttendance::minutes($timeStart) - SubstituteAttendance::GRACE) {
            return 'Ders ' . substr($timeStart, 0, 5) . "'da başlıyor. Yoklama dersten en erken " . SubstituteAttendance::GRACE . ' dakika önce alınır.';
        }
        return null;
    }

    private function newSessionProblem(array $schedule, string $date): ?string
    {
        $termId = (int) ($schedule['term_id'] ?? 0);
        return self::lessonDayProblem($date, (int) $schedule['day_of_week'], (string) $schedule['time_start'], date('Y-m-d'),
            SubstituteAttendance::minutes(date('H:i')), $termId > 0 ? TermController::dateRange($termId) : null);
    }

    /** Ders satırı; programdan kalkmış satır yalnız o gün yoklaması alınmışsa döner. */
    private function loadLesson(\PDO $db, int $scheduleId, string $date): ?array
    {
        $st = $db->prepare("
            SELECT cs.*, cl.name AS class_name, co.name AS course_name, co.color_hex,
                   u.first_name AS teacher_first, u.last_name AS teacher_last
            FROM class_schedules cs
            JOIN classes cl  ON cl.id  = cs.class_id
            JOIN courses co  ON co.id  = cs.course_id
            JOIN users u     ON u.id   = cs.teacher_id
            WHERE cs.id = ? AND (cs.is_active = 1 OR EXISTS (
                SELECT 1 FROM attendance_sessions ast WHERE ast.schedule_id = cs.id AND ast.session_date = ?))
            LIMIT 1
        ");
        $st->execute([$scheduleId, $date]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /** Formun açıldığı andaki yoklama kaydı (başkası araya girerse değişir). */
    public static function sessionVersion(?array $session): string
    {
        return $session ? $session['id'] . '|' . $session['completed_at'] : '';
    }

    /**
     * Şubenin o tarihteki öğrenci listesi (v82: form ve kayıt aynı listeyi kullanır): o gün kayıtlı aktif
     * öğrenciler + bu yoklamada zaten kaydı olanlar (sonradan ayrılan öğrencinin kaydı düzeltilebilsin).
     */
    private static function roster(\PDO $db, int $classId, string $date, int $sessionId): array
    {
        $st = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, sp.student_number, sp.photo_path,
                   ar.status AS saved_status, ar.note AS saved_note, ar.late_minutes
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN attendance_records ar ON ar.student_id = u.id AND ar.session_id = :sid
            WHERE ar.id IS NOT NULL
               OR (u.status = 'active' AND u.id IN (
                    SELECT ce.student_id FROM class_enrollments ce
                    WHERE ce.class_id = :cid
                      AND (ce.enrolled_at IS NULL OR DATE(ce.enrolled_at) <= :d1)
                      AND (ce.left_at IS NULL OR DATE(ce.left_at) > :d2)))
            ORDER BY u.first_name, u.last_name
        ");
        $st->execute([':sid' => $sessionId, ':cid' => $classId, ':d1' => $date, ':d2' => $date]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<int,true> */
    private static function rosterIds(\PDO $db, int $classId, string $date, int $sessionId): array
    {
        return array_fill_keys(array_map('intval', array_column(self::roster($db, $classId, $date, $sessionId), 'id')), true);
    }

    private function showPendingList(\PDO $db, string $date): void
    {
        $teacherId   = Auth::id();
        // Yetkili idari personel tüm dersleri görür (v91). Derse de giriyorsa «Derslerim / Tüm dersler» arasında geçer (v107);
        // yoklama alma yetkisi yalnız kendi dersindeyse önce kendi dersleri açılır.
        $canSeeAll   = !TeacherScope::ownOnly('attendance_read');
        $canSwitch   = $canSeeAll && TeacherScope::teaches();
        $pick        = (string) $this->query('dersler', '');
        $isAdmin     = $canSeeAll && !($canSwitch && ($pick === 'benim' || ($pick !== 'tumu' && !Auth::can('attendance_create'))));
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

        // Son 7 günün tüm programı (alınmamış yoklamalar; dönem başından önceki günler sayılmaz)
        $termStart   = AttendanceReminders::termStart($activeTermId);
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
              AND " . AttendanceReminders::PENDING_SQL . "
            ORDER BY dates.d DESC, cs.time_start
            LIMIT 20
        ");
        if (!$isAdmin) {
            $pendingStmt->bindValue(':tid', $teacherId, \PDO::PARAM_INT);
        }
        foreach ($csBinds as $k => $v) {
            $pendingStmt->bindValue($k, $v);
        }
        $pendingStmt->bindValue(':tstart', $termStart);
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
            'lessonSwitch'          => $canSwitch ? ($isAdmin ? 'tumu' : 'benim') : null,
            'schedules'             => $schedules,
            'pending'               => $pending,
            'date'                  => $date,
            'dayNames'              => $dayNames,
            'todayDow'              => $todayDow,
            'activeTerm'            => TermController::activeTerm(),
            'scheduledDays'         => $scheduledDays,
            'otherTermNames'        => $otherTermNames,
            'unpublishedDraftCount' => $unpublishedDraftCount,
            'canOpenDp'             => Auth::roleGate(['admin', 'yonetici']) && Auth::can('dp_read'),
        ]);
    }
}
