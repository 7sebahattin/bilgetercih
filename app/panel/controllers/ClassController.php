<?php
/**
 * ClassController — Şube Yönetimi (eski adı: Sınıf Yönetimi)
 * NOT: Bu controller aslında "şubeleri" yönetir. Sınıf kavramı school_grade alanında tutulur.
 *
 * Routes:
 *   GET  /panel/siniflar       → index()
 *   POST /panel/sinif/kaydet   → store()
 *   GET  /panel/sinif/{id}     → show()
 */
class ClassController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_read');
        $db = Database::getInstance()->getConnection();

        // Kenar çubuğunda SEÇİLİ dönemin şubeleri (term_id; migrasyon öncesi/backfill edilmemiş kayıtlarda academic_year)
        [$ayFrag, $ayBind] = TermIsolation::classScope(
            $db, 'classes', 'c', TermController::activeTermId(), TermController::academicYear()
        );
        $ayFilter = 'WHERE 1=1' . $ayFrag . TeacherScope::andClasses('c.id'); // öğretmen: dersine girdiği şubeler (v91)

        $stmt = $db->prepare("
            SELECT c.*,
                   COUNT(ce.id) AS enrolled
            FROM classes c
            LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
            $ayFilter
            GROUP BY c.id
            ORDER BY c.is_active DESC, c.name
        ");
        $stmt->execute($ayBind);
        $classes = $stmt->fetchAll();

        $this->view('classes/index', [
            'page_title' => 'Şubeler',
            'classes'    => $classes,
            'errors'     => $_SESSION['form_errors'] ?? [],
            'canCreate'  => Auth::can('classes_create'),
        ]);
        unset($_SESSION['form_errors']);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_create');
        CSRF::verifyOrFail();

        $name     = trim($_POST['name'] ?? '');
        $capacity = (int) ($_POST['capacity'] ?? 0);

        if (!$name) {
            $_SESSION['form_errors'] = ['name' => 'Şube adı zorunludur.'];
            $this->redirect('/panel/siniflar');
        }

        $db = Database::getInstance()->getConnection();

        // Seçili dönemden academic_year türet (gelecek döneme şube açılabilir), yoksa mevcut yılı kullan
        $academicYear = TermController::academicYear();
        if ($academicYear === null) {
            $y = (int) date('Y');
            $academicYear = $y . '-' . ($y + 1);
        }

        $db->prepare("
            INSERT INTO classes (name, academic_year, capacity, is_active, created_at)
            VALUES (:name, :ay, :cap, 1, NOW())
        ")->execute([':name' => $name, ':ay' => $academicYear, ':cap' => max(0, $capacity)]);
        TermIsolation::stamp($db, 'classes', (int) $db->lastInsertId(), TermController::activeTermId());

        $this->flash('success', "Şube \"$name\" oluşturuldu.");
        $this->redirect('/panel/siniflar');
    }

    public function show(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('classes_read');
        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        // Öğretmen yalnız dersine girdiği şubenin sayfasını açar (v65)
        $teacherScoped = TeacherScope::applies();
        if ($teacherScoped && !TeacherScope::canSeeClass($db, (int) Auth::id(), $id)) {
            $this->redirect('/panel/yetkisiz');
        }

        $stmt = $db->prepare("
            SELECT c.*
            FROM classes c
            WHERE c.id = ? LIMIT 1
        ");
        $stmt->execute([$id]);
        $class = $stmt->fetch();
        if (!$class) {
            $this->redirect('/panel/siniflar');
        }

        // Öğrenciler
        $students = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone,
                   sp.student_number, sp.school_grade,
                   ce.enrolled_at
            FROM class_enrollments ce
            JOIN users u ON u.id = ce.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE ce.class_id = ? AND ce.left_at IS NULL
            ORDER BY u.first_name
        ");
        $students->execute([$id]);
        $students = $students->fetchAll();

        // Ders programı
        $schedule = $db->prepare("
            SELECT cs.*, co.name AS course_name,
                   u.first_name AS t_first, u.last_name AS t_last
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id
            LEFT JOIN users u ON u.id = cs.teacher_id
            WHERE cs.class_id = ? AND cs.is_active = 1
            ORDER BY cs.day_of_week, cs.time_start
        ");
        $schedule->execute([$id]);
        $schedule = $schedule->fetchAll();

        // Sınıfa eklenmemiş aktif öğrenciler (enroll modali için; öğretmen kayıt yapamaz → liste çekilmez)
        $termId = TermController::activeTermId();
        $unassigned = [];
        if (!$teacherScoped) {
            $unassigned = $db->prepare("
                SELECT u.id, u.first_name, u.last_name, sp.student_number
                FROM users u
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE u.role_id = " . Roles::student() . " AND u.status = 'active'
                  AND u.id NOT IN (
                      SELECT student_id FROM class_enrollments
                      WHERE class_id = ? AND left_at IS NULL
                  )
                ORDER BY u.first_name, u.last_name
            ");
            $unassigned->execute([$id]);
            $unassigned = $unassigned->fetchAll();
        }

        // Dersler (schedule modali için)
        $courses = $db->query("SELECT id, name, color_hex FROM courses WHERE is_active=1 ORDER BY name")->fetchAll();

        // Öğretmenler
        $teachers = $db->query("
            SELECT u.id, u.first_name, u.last_name
            FROM users u WHERE u.role_id = " . Roles::teacher() . " AND u.status = 'active'
            ORDER BY u.first_name
        ")->fetchAll();

        $this->view('classes/show', [
            'page_title'  => $class['name'],
            'class'       => $class,
            'students'    => $students,
            'schedule'    => $schedule,
            'unassigned'  => $unassigned,
            'courses'     => $courses,
            'teachers'    => $teachers,
            'termId'      => $termId,
            'dpLocked'    => DersProgramiYayin::legacyLocked($db),
        ]);
    }

    // ── Şube adı ve kontenjan güncelle ───────────────────────────────
    /** Yetki verilen öğretmen yalnız dersine girdiği şubede işlem yapar (v91). */
    private function guardScope(int $classId): void
    {
        if (TeacherScope::applies() && !TeacherScope::canSeeClass(Database::getInstance()->getConnection(), (int) Auth::id(), $classId)) {
            Auth::denyAccess();
        }
    }

    public function updateSettings(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();
        $this->guardScope((int) ($params['id'] ?? 0));

        $classId  = (int) ($params['id'] ?? 0);
        $name     = trim($_POST['name'] ?? '');
        $capacity = max(0, (int) ($_POST['capacity'] ?? 0));

        if (!$classId || $name === '') {
            $this->flash('error', 'Şube adı boş olamaz.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("UPDATE classes SET name = ?, capacity = ? WHERE id = ?")
           ->execute([$name, $capacity, $classId]);

        $this->flash('success', 'Şube ayarları güncellendi.');
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Öğrenci sınıfa ekle ──────────────────────────────────────────
    public function enroll(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();
        $this->guardScope((int) ($params['id'] ?? 0));

        $classId    = (int) ($params['id'] ?? 0);
        $studentIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($_POST['student_ids'] ?? [])),
            static fn(int $id): bool => $id > 0
        )));
        $termId     = TermController::activeTermId();

        if ($classId <= 0 || empty($studentIds)) {
            $this->flash('error', 'En az bir öğrenci seçin.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db = Database::getInstance()->getConnection();
        $db->beginTransaction();
        try {
            $clsStmt = $db->prepare("SELECT id, name, capacity, is_active FROM classes WHERE id = ? LIMIT 1 FOR UPDATE");
            $clsStmt->execute([$classId]);
            $class = $clsStmt->fetch();

            if (!$class || empty($class['is_active'])) {
                $db->rollBack();
                $this->flash('error', 'Şube bulunamadı veya pasif durumda.');
                $this->redirect('/panel/siniflar');
            }

            // Zaten bu şubede aktif olanları ayıkla
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $alreadyStmt  = $db->prepare("
                SELECT student_id FROM class_enrollments
                WHERE class_id = ? AND left_at IS NULL AND student_id IN ({$placeholders})
            ");
            $alreadyStmt->execute(array_merge([$classId], $studentIds));
            $alreadyInClass = array_map('intval', $alreadyStmt->fetchAll(\PDO::FETCH_COLUMN));
            $toEnroll       = array_values(array_diff($studentIds, $alreadyInClass));

            if (empty($toEnroll)) {
                $db->rollBack();
                $this->flash('info', 'Seçilen öğrenciler zaten bu şubede kayıtlı.');
                $this->redirect("/panel/sinif/$classId");
            }

            // Kontenjan kontrolü (capacity > 0 ise)
            $capacity = (int) ($class['capacity'] ?? 0);
            if ($capacity > 0) {
                $cntStmt = $db->prepare("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND left_at IS NULL");
                $cntStmt->execute([$classId]);
                $currentCount   = (int) $cntStmt->fetchColumn();
                $remainingSeats = max(0, $capacity - $currentCount);

                if (count($toEnroll) > $remainingSeats) {
                    $db->rollBack();
                    $this->flash(
                        'error',
                        "Şube kontenjanı yetersiz! \"{$class['name']}\" şubesinde mevcut kayıt: {$currentCount}/{$capacity} "
                        . "(kalan yer: {$remainingSeats}, seçilen yeni öğrenci: " . count($toEnroll) . ")."
                    );
                    $this->redirect("/panel/sinif/$classId");
                }
            }

            // Aynı dönemdeki (veya dönemsiz eski) başka aktif şube kaydını otomatik kapat.
            // Diğer dönemlerin kayıtlarına dokunulmaz (erken kayıt mevcut dönemi bozmaz).
            $closeOldStmt = $db->prepare("
                UPDATE class_enrollments
                SET left_at = CURDATE()
                WHERE student_id = ?
                  AND left_at IS NULL
                  AND (class_id IS NULL OR class_id <> ?)
                  AND (term_id <=> ? OR term_id IS NULL)
            ");
            $insertStmt = $db->prepare("
                INSERT INTO class_enrollments (class_id, term_id, student_id, enrolled_at)
                VALUES (:cid, :tid, :sid, CURDATE())
            ");
            $reEnrollStmt = $db->prepare("
                UPDATE class_enrollments
                SET left_at = NULL, enrolled_at = CURDATE(), term_id = COALESCE(:tid, term_id)
                WHERE class_id = :cid AND student_id = :sid
                ORDER BY id DESC LIMIT 1
            ");

            $transferredCount = 0;
            foreach ($toEnroll as $sid) {
                $closeOldStmt->execute([$sid, $classId, $termId ?: null]);
                if ($closeOldStmt->rowCount() > 0) {
                    $transferredCount++;
                }

                try {
                    $insertStmt->execute([
                        ':cid' => $classId,
                        ':tid' => $termId ?: null,
                        ':sid' => $sid,
                    ]);
                } catch (\PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $reEnrollStmt->execute([
                            ':cid' => $classId,
                            ':sid' => $sid,
                            ':tid' => $termId ?: null,
                        ]);
                    } else {
                        throw $e;
                    }
                }
            }

            $db->commit();

            if (class_exists('AuditService')) {
                AuditService::log(
                    'CLASS_ENROLL',
                    'classes',
                    'class',
                    $classId,
                    null,
                    [
                        'class_name'        => $class['name'],
                        'student_ids'       => $toEnroll,
                        'enrolled_count'    => count($toEnroll),
                        'transferred_count' => $transferredCount,
                    ]
                );
            }

            $msg = count($toEnroll) . ' öğrenci şubeye eklendi.';
            if ($transferredCount > 0) {
                $msg .= " ({$transferredCount} öğrencinin önceki şube kaydı otomatik kapatıldı.)";
            }
            $this->flash('success', $msg);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Öğrenci eklenirken hata oluştu: ' . $e->getMessage());
        }

        $this->redirect("/panel/sinif/$classId");
    }

    // ── Şube sil / pasife al ─────────────────────────────────────────
    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_delete');
        CSRF::verifyOrFail();
        $this->guardScope((int) ($params['id'] ?? 0));

        $classId = (int) ($params['id'] ?? 0);
        if ($classId <= 0) {
            $this->flash('error', 'Geçersiz şube.');
            $this->redirect('/panel/siniflar');
        }

        $db      = Database::getInstance()->getConnection();
        $clsStmt = $db->prepare("SELECT * FROM classes WHERE id = ? LIMIT 1");
        $clsStmt->execute([$classId]);
        $class = $clsStmt->fetch();

        if (!$class) {
            $this->flash('error', 'Şube bulunamadı.');
            $this->redirect('/panel/siniflar');
        }

        // Aktif öğrenci varsa silmeyi/pasife almayı engelle
        $activeStmt = $db->prepare("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND left_at IS NULL");
        $activeStmt->execute([$classId]);
        $activeCount = (int) $activeStmt->fetchColumn();

        if ($activeCount > 0) {
            $this->flash(
                'error',
                "Bu şubede {$activeCount} aktif öğrenci bulunduğu için silinemez. Önce öğrencileri başka bir şubeye taşıyın veya şubeden çıkarın."
            );
            $this->redirect("/panel/sinif/$classId");
        }

        // Geçmiş kayıt veya ilişkili veri var mı kontrol et
        $hasHistory = false;
        $historyQueries = [
            "SELECT COUNT(*) FROM class_enrollments WHERE class_id = ?",
            "SELECT COUNT(*) FROM contracts WHERE class_id = ?",
            "SELECT COUNT(*) FROM attendance_sessions WHERE class_id = ?",
            "SELECT COUNT(*) FROM assignments WHERE class_id = ?",
        ];
        foreach ($historyQueries as $sql) {
            try {
                $chk = $db->prepare($sql);
                $chk->execute([$classId]);
                if ((int) $chk->fetchColumn() > 0) {
                    $hasHistory = true;
                    break;
                }
            } catch (\Throwable $ignore) {
                // İlgili tablo/kolon mevcut değilse atla
            }
        }

        $mode = 'deactivated';
        $db->beginTransaction();
        try {
            if ($hasHistory) {
                $db->prepare("UPDATE classes SET is_active = 0 WHERE id = ?")->execute([$classId]);
                $db->prepare("UPDATE class_schedules SET is_active = 0 WHERE class_id = ?")->execute([$classId]);
                $mode = 'deactivated';
            } else {
                try {
                    TrashBin::remove($db, 'sube', (string) ($class['name'] ?? 'Şube'), [
                        ['classes', 'id = ?', [$classId]],
                        ['class_schedules', 'class_id = ?', [$classId]],
                    ], [], Auth::id());
                    $mode = 'deleted';
                } catch (\PDOException $e) {
                    $db->prepare("UPDATE classes SET is_active = 0 WHERE id = ?")->execute([$classId]);
                    $db->prepare("UPDATE class_schedules SET is_active = 0 WHERE class_id = ?")->execute([$classId]);
                    $mode = 'deactivated';
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Şube silinirken hata oluştu: ' . $e->getMessage());
            $this->redirect("/panel/sinif/$classId");
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'CLASS_DELETE',
                'classes',
                'class',
                $classId,
                [
                    'name'          => $class['name'],
                    'academic_year' => $class['academic_year'] ?? null,
                    'capacity'      => (int) ($class['capacity'] ?? 0),
                    'is_active'     => (int) ($class['is_active'] ?? 1),
                ],
                [
                    'mode'      => $mode,
                    'is_active' => 0,
                ]
            );
        }

        $msg = $mode === 'deleted'
            ? "Şube \"{$class['name']}\" silindi."
            : "Şube \"{$class['name']}\" geçmiş kayıtları korunarak pasife alındı.";
        $this->flash('success', $msg);
        $this->redirect('/panel/siniflar');
    }

    // ── Öğrenciyi sınıftan çıkar ─────────────────────────────────────
    public function unenroll(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();
        $this->guardScope((int) ($params['id'] ?? 0));

        $classId   = (int) $params['id'];
        $studentId = (int) $params['sid'];

        $db = Database::getInstance()->getConnection();
        $db->prepare("
            UPDATE class_enrollments SET left_at = CURDATE()
            WHERE class_id = ? AND student_id = ? AND left_at IS NULL
        ")->execute([$classId, $studentId]);

        $this->flash('success', 'Öğrenci sınıftan çıkarıldı.');
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Ders programına ekleme ────────────────────────────────────────
    public function addSchedule(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_create');
        CSRF::verifyOrFail();
        $this->guardScope((int) ($params['id'] ?? 0));
        if (DersProgramiYayin::legacyLocked(Database::getInstance()->getConnection())) {
            $this->flash('error', DersProgramiYayin::LEGACY_LOCK_MESSAGE);
            $this->redirect('/panel/sinif/' . (int) ($params['id'] ?? 0));
        }

        $classId   = (int) ($params['id'] ?? 0);
        $courseId  = (int) ($_POST['course_id']  ?? 0);
        $teacherId = (int) ($_POST['teacher_id'] ?? 0);
        $day       = (int) ($_POST['day_of_week'] ?? 0);
        $start     = trim((string) ($_POST['time_start'] ?? ''));
        $end       = trim((string) ($_POST['time_end']   ?? ''));
        $classroom = trim((string) ($_POST['classroom']  ?? ''));

        if (!$classId || !$courseId || !$teacherId || !$day || $start === '' || $end === '') {
            $this->flash('error', 'Tüm zorunlu alanları doldurun.');
            $this->redirect("/panel/sinif/$classId");
        }

        if ($day < 1 || $day > 7) {
            $this->flash('error', 'Geçersiz gün seçimi (1-7 arasında olmalıdır).');
            $this->redirect("/panel/sinif/$classId");
        }

        if (
            !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $start, $ms) ||
            !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $end, $me)
        ) {
            $this->flash('error', 'Geçersiz saat formatı.');
            $this->redirect("/panel/sinif/$classId");
        }

        $startNorm = sprintf('%02d:%02d:%02d', (int) $ms[1], (int) $ms[2], (int) ($ms[3] ?? 0));
        $endNorm   = sprintf('%02d:%02d:%02d', (int) $me[1], (int) $me[2], (int) ($me[3] ?? 0));
        if ($startNorm >= $endNorm) {
            $this->flash('error', 'Başlangıç saati bitiş saatinden önce olmalıdır.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db     = Database::getInstance()->getConnection();
        $ayStmt = $db->prepare("SELECT academic_year FROM classes WHERE id = ? LIMIT 1");
        $ayStmt->execute([$classId]);
        $ay = trim((string) $ayStmt->fetchColumn());
        if ($ay === '') {
            $ay = $this->resolveDefaultAcademicYear();
        }

        // 1. Şube çakışma kontrolü
        $classConflict = $db->prepare("
            SELECT cs.id, cs.time_start, cs.time_end, co.name AS course_name
            FROM class_schedules cs
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE cs.class_id = ?
              AND cs.day_of_week = ?
              AND cs.academic_year = ?
              AND cs.is_active = 1
              AND cs.time_start < ?
              AND cs.time_end > ?
            LIMIT 1
        ");
        $classConflict->execute([$classId, $day, $ay, $endNorm, $startNorm]);
        if ($c = $classConflict->fetch()) {
            $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
            $this->flash('error', 'Şube çakışması: Bu şubenin seçilen gün ve saatte başka bir dersi var (' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
            $this->redirect("/panel/sinif/$classId");
        }

        // 2. Öğretmen çakışma kontrolü
        $teacherConflict = $db->prepare("
            SELECT cs.id, cs.time_start, cs.time_end, cl.name AS class_name, co.name AS course_name
            FROM class_schedules cs
            LEFT JOIN classes cl ON cl.id = cs.class_id
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE cs.teacher_id = ?
              AND cs.day_of_week = ?
              AND cs.academic_year = ?
              AND cs.is_active = 1
              AND cs.time_start < ?
              AND cs.time_end > ?
            LIMIT 1
        ");
        $teacherConflict->execute([$teacherId, $day, $ay, $endNorm, $startNorm]);
        if ($c = $teacherConflict->fetch()) {
            $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
            $this->flash('error', 'Öğretmen çakışması: Bu öğretmenin seçilen gün ve saatte başka bir dersi var (' . ($c['class_name'] ?: 'Şube') . ' - ' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
            $this->redirect("/panel/sinif/$classId");
        }

        // 3. Derslik çakışma kontrolü (classroom doluysa)
        if ($classroom !== '') {
            $roomConflict = $db->prepare("
                SELECT cs.id, cs.time_start, cs.time_end, cl.name AS class_name, co.name AS course_name
                FROM class_schedules cs
                LEFT JOIN classes cl ON cl.id = cs.class_id
                LEFT JOIN courses co ON co.id = cs.course_id
                WHERE cs.classroom IS NOT NULL
                  AND TRIM(cs.classroom) <> ''
                  AND LOWER(TRIM(cs.classroom)) = LOWER(TRIM(?))
                  AND cs.day_of_week = ?
                  AND cs.academic_year = ?
                  AND cs.is_active = 1
                  AND cs.time_start < ?
                  AND cs.time_end > ?
                LIMIT 1
            ");
            $roomConflict->execute([$classroom, $day, $ay, $endNorm, $startNorm]);
            if ($c = $roomConflict->fetch()) {
                $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
                $this->flash('error', "Derslik çakışması: \"{$classroom}\" dersliği seçilen gün ve saatte kullanımda (" . ($c['class_name'] ?: 'Şube') . ' - ' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
                $this->redirect("/panel/sinif/$classId");
            }
        }

        $db->prepare("
            INSERT INTO class_schedules
                (class_id, course_id, teacher_id, day_of_week, time_start, time_end, classroom, academic_year, is_active)
            VALUES (:cid,:coid,:tid,:day,:ts,:te,:room,:ay,1)
        ")->execute([
            ':cid'  => $classId,
            ':coid' => $courseId,
            ':tid'  => $teacherId,
            ':day'  => $day,
            ':ts'   => $startNorm,
            ':te'   => $endNorm,
            ':room' => $classroom !== '' ? $classroom : null,
            ':ay'   => $ay,
        ]);
        $scheduleId = (int) $db->lastInsertId();
        TermIsolation::stamp($db, 'class_schedules', $scheduleId,
            TermIsolation::classTermId($db, $classId) ?? TermController::activeTermId());

        if (class_exists('AuditService')) {
            AuditService::log(
                'SCHEDULE_CREATE',
                'schedule',
                'class_schedule',
                $scheduleId ?: null,
                null,
                [
                    'class_id'      => $classId,
                    'course_id'     => $courseId,
                    'teacher_id'    => $teacherId,
                    'day_of_week'   => $day,
                    'time_start'    => $startNorm,
                    'time_end'      => $endNorm,
                    'classroom'     => $classroom !== '' ? $classroom : null,
                    'academic_year' => $ay,
                ]
            );
        }

        $this->flash('success', 'Ders programına eklendi.');
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Ders programından sil ─────────────────────────────────────────
    public function deleteSchedule(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_delete');
        CSRF::verifyOrFail();
        $this->guardScope((int) ($params['id'] ?? 0));
        if (DersProgramiYayin::legacyLocked(Database::getInstance()->getConnection())) {
            $this->flash('error', DersProgramiYayin::LEGACY_LOCK_MESSAGE);
            $this->redirect('/panel/sinif/' . (int) ($params['id'] ?? 0));
        }

        $classId = (int) ($params['id'] ?? 0);
        $pid     = (int) ($params['pid'] ?? 0);

        $db      = Database::getInstance()->getConnection();
        $oldStmt = $db->prepare("SELECT * FROM class_schedules WHERE id = ? AND class_id = ? LIMIT 1");
        $oldStmt->execute([$pid, $classId]);
        $oldRow = $oldStmt->fetch() ?: null;

        if ($oldRow) {
            TrashBin::remove($db, 'program_satiri', TrashBin::scheduleTitle($db, $oldRow),
                [['class_schedules', 'id = ? AND class_id = ?', [$pid, $classId]]], [], Auth::id());
        }

        if ($oldRow && class_exists('AuditService')) {
            AuditService::log(
                'SCHEDULE_DELETE',
                'schedule',
                'class_schedule',
                $pid,
                [
                    'class_id'      => (int) $oldRow['class_id'],
                    'course_id'     => (int) $oldRow['course_id'],
                    'teacher_id'    => (int) $oldRow['teacher_id'],
                    'day_of_week'   => (int) $oldRow['day_of_week'],
                    'time_start'    => $oldRow['time_start'],
                    'time_end'      => $oldRow['time_end'],
                    'classroom'     => $oldRow['classroom'],
                    'academic_year' => $oldRow['academic_year'],
                ],
                null
            );
        }

        $this->flash('success', 'Ders programdan silindi.');
        $this->redirect("/panel/sinif/$classId");
    }

    private function resolveDefaultAcademicYear(): string
    {
        $activeTerm = TermController::activeTerm();
        $termName   = trim((string) ($activeTerm['name'] ?? ''));
        if ($termName !== '') {
            if (preg_match('/(\d{4}-\d{4})/', $termName, $m)) {
                return $m[1];
            }
            return $termName;
        }
        $y = (int) date('Y');
        return $y . '-' . ($y + 1);
    }
}
