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
            'gradeReady' => ClassGrade::ready($db),
            'grades'     => StudentExcel::grades(),
        ]);
        unset($_SESSION['form_errors']);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_create');
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $name     = trim($_POST['name'] ?? '');
        $capacity = (int) ($_POST['capacity'] ?? 0);
        $rawGrade = trim((string) ($_POST['school_grade'] ?? ''));

        if (!$name) {
            $_SESSION['form_errors'] = ['name' => 'Şube adı zorunludur.'];
            $this->redirect('/panel/siniflar');
        }

        $schoolGrade = ClassGrade::normalize($rawGrade);
        if ($rawGrade !== '' && $schoolGrade === null) {
            $_SESSION['form_errors'] = ['name' => 'Geçersiz sınıf seçimi.'];
            $this->redirect('/panel/siniflar');
        }

        $db = Database::getInstance()->getConnection();

        // Seçili dönemden academic_year türet (gelecek döneme şube açılabilir), yoksa mevcut yılı kullan
        $academicYear = TermController::academicYear();
        if ($academicYear === null) {
            $y = (int) date('Y');
            $academicYear = $y . '-' . ($y + 1);
        }

        if (ClassGrade::ready($db)) {
            $db->prepare("
                INSERT INTO classes (name, school_grade, academic_year, capacity, is_active, created_at)
                VALUES (:name, :grade, :ay, :cap, 1, NOW())
            ")->execute([
                ':name'  => $name,
                ':grade' => $schoolGrade,
                ':ay'    => $academicYear,
                ':cap'   => max(0, $capacity),
            ]);
        } else {
            $db->prepare("
                INSERT INTO classes (name, academic_year, capacity, is_active, created_at)
                VALUES (:name, :ay, :cap, 1, NOW())
            ")->execute([':name' => $name, ':ay' => $academicYear, ':cap' => max(0, $capacity)]);
        }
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

        $gradeReady        = ClassGrade::ready($db);
        $classGrade        = $gradeReady ? ClassGrade::normalize($class['school_grade'] ?? null) : null;
        $termId            = TermController::activeTermId();
        $classTermId       = TermIsolation::classTermId($db, $id) ?? $termId;
        $classAcademicYear = trim((string) ($class['academic_year'] ?? '')) ?: TermController::academicYear($classTermId);

        // Öğrenciler
        $students = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone,
                   sp.student_number, sp.school_grade,
                   ce.enrolled_at
            FROM class_enrollments ce
            JOIN users u ON u.id = ce.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE ce.class_id = ? AND ce.left_at IS NULL
            ORDER BY u.first_name, u.last_name
        ");
        $students->execute([$id]);
        $students = $students->fetchAll();

        // Ders programı
        $schedule = $db->prepare("
            SELECT cs.*, co.name AS course_name, co.color_hex,
                   u.first_name AS t_first, u.last_name AS t_last
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id
            LEFT JOIN users u ON u.id = cs.teacher_id
            WHERE cs.class_id = ? AND cs.is_active = 1
            ORDER BY cs.day_of_week, cs.time_start
        ");
        $schedule->execute([$id]);
        $schedule = ScheduleGrid::withShort($db, $schedule->fetchAll(\PDO::FETCH_ASSOC));

        // Sınıfa eklenmemiş aktif öğrenciler (enroll modali için; öğretmen kayıt yapamaz → liste çekilmez)
        $unassigned   = [];
        $otherClasses = [];
        if (!$teacherScoped) {
            $unassignedStmt = $db->prepare("
                SELECT u.id, u.first_name, u.last_name, sp.student_number, sp.school_grade
                FROM users u
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE u.role_id = " . Roles::student() . " AND u.status = 'active'
                  AND u.id NOT IN (
                      SELECT student_id FROM class_enrollments
                      WHERE class_id = ? AND left_at IS NULL
                  )
                ORDER BY u.first_name, u.last_name
            ");
            $unassignedStmt->execute([$id]);
            $rawUnassigned = $unassignedStmt->fetchAll();

            // Aynı dönemde başka şubede aktif kaydı olan öğrenciler
            $otherClassMap = ClassGrade::activeOtherClassesMap($db, $id, $classTermId, $classAcademicYear);

            foreach ($rawUnassigned as $u) {
                if ($classGrade !== null && !ClassGrade::matches($classGrade, $u['school_grade'] ?? null)) {
                    continue;
                }
                $sid = (int) $u['id'];
                $u['current_class_id']   = $otherClassMap[$sid]['class_id'] ?? null;
                $u['current_class_name'] = $otherClassMap[$sid]['class_name'] ?? '';
                $unassigned[] = $u;
            }

            // Toplu şube değiştirme hedef listesi (aynı dönemdeki diğer aktif şubeler)
            [$ocFrag, $ocBind] = TermIsolation::classScope($db, 'classes', 'c', $classTermId, $classAcademicYear, 'oc');
            $ocGradeCol = $gradeReady ? ', c.school_grade' : '';
            $ocStmt = $db->prepare("
                SELECT c.id, c.name, c.capacity{$ocGradeCol},
                       COUNT(ce.id) AS enrolled
                FROM classes c
                LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
                WHERE c.is_active = 1 AND c.id <> :oc_self{$ocFrag}" . TeacherScope::andClasses('c.id') . "
                GROUP BY c.id
                ORDER BY c.name
            ");
            $ocStmt->execute(array_merge([':oc_self' => $id], $ocBind));
            $otherClasses = $ocStmt->fetchAll();
        }

        // Dersler (schedule modali için)
        $courses = $db->query("SELECT id, name, color_hex FROM courses WHERE is_active=1 ORDER BY name")->fetchAll();

        // Öğretmenler
        $teachers = $db->query("
            SELECT u.id, u.first_name, u.last_name
            FROM users u JOIN roles r ON r.id = u.role_id WHERE " . Roles::teacherSql($db) . " AND u.status = 'active'
            ORDER BY u.first_name
        ")->fetchAll();

        $this->view('classes/show', [
            'page_title'   => $class['name'],
            'class'        => $class,
            'students'     => $students,
            'schedule'     => $schedule,
            'unassigned'   => $unassigned,
            'otherClasses' => $otherClasses,
            'courses'      => $courses,
            'teachers'     => $teachers,
            'termId'       => $termId,
            'gradeReady'   => $gradeReady,
            'classGrade'   => $classGrade,
            'grades'       => StudentExcel::grades(),
            'dpLocked'     => DersProgramiYayin::legacyLocked($db),
        ]);
    }

    // ── Şube adı, kontenjan ve sınıf seviyesi güncelle ───────────────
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
        $rawGrade = trim((string) ($_POST['school_grade'] ?? ''));

        if (!$classId || $name === '') {
            $this->flash('error', 'Şube adı boş olamaz.');
            $this->redirect("/panel/sinif/$classId");
        }

        $schoolGrade = ClassGrade::normalize($rawGrade);
        if ($rawGrade !== '' && $schoolGrade === null) {
            $this->flash('error', 'Geçersiz sınıf seçimi.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db         = Database::getInstance()->getConnection();
        $gradeReady = ClassGrade::ready($db);

        if ($gradeReady) {
            $db->prepare("UPDATE classes SET name = ?, capacity = ?, school_grade = ? WHERE id = ?")
               ->execute([$name, $capacity, $schoolGrade, $classId]);
        } else {
            $db->prepare("UPDATE classes SET name = ?, capacity = ? WHERE id = ?")
               ->execute([$name, $capacity, $classId]);
        }

        if (class_exists('AuditService')) {
            AuditService::log('CLASS_UPDATE', 'classes', 'class', $classId, null, [
                'name'         => $name,
                'capacity'     => $capacity,
                'school_grade' => $gradeReady ? $schoolGrade : null,
            ]);
        }

        $msg = 'Şube ayarları güncellendi.';
        if ($gradeReady && $schoolGrade !== null) {
            $st = $db->prepare("
                SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name, sp.school_grade
                FROM class_enrollments ce
                JOIN users u ON u.id = ce.student_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE ce.class_id = ? AND ce.left_at IS NULL
            ");
            $st->execute([$classId]);
            $mismatched = ClassGrade::findMismatched($st->fetchAll(), $schoolGrade);
            if (!empty($mismatched)) {
                $msg .= ' (Not: Şubede farklı sınıftan ' . count($mismatched)
                    . " mevcut öğrenci bulunuyor; yeni eklemelerde yalnızca {$schoolGrade} kabul edilecektir.)";
            }
        }

        $this->flash('success', $msg);
        $this->redirect("/panel/sinif/$classId");
    }

    // ── Öğrenci sınıfa ekle ──────────────────────────────────────────
    public function enroll(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();
        SubmitGuard::once();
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

        $db         = Database::getInstance()->getConnection();
        $gradeReady = ClassGrade::ready($db);
        $db->beginTransaction();
        try {
            $gradeSel = $gradeReady ? ', school_grade' : '';
            $clsStmt  = $db->prepare("SELECT id, name, capacity, is_active, academic_year{$gradeSel} FROM classes WHERE id = ? LIMIT 1 FOR UPDATE");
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

            // Yalnız aktif öğrenciler ve sınıf seviyesi kontrolü
            $toPh    = implode(',', array_fill(0, count($toEnroll), '?'));
            $stuStmt = $db->prepare("
                SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name, sp.school_grade
                FROM users u
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE u.id IN ({$toPh}) AND u.role_id = " . Roles::student() . " AND u.status = 'active'
            ");
            $stuStmt->execute($toEnroll);
            $validStudents = $stuStmt->fetchAll();
            $toEnroll      = array_map(static fn(array $r): int => (int) $r['id'], $validStudents);

            if (empty($toEnroll)) {
                $db->rollBack();
                $this->flash('error', 'Eklenebilecek geçerli aktif öğrenci bulunamadı.');
                $this->redirect("/panel/sinif/$classId");
            }

            $classGrade = $gradeReady ? ClassGrade::normalize($class['school_grade'] ?? null) : null;
            if ($classGrade !== null) {
                $mismatched = ClassGrade::findMismatched($validStudents, $classGrade);
                if (!empty($mismatched)) {
                    $db->rollBack();
                    $names = implode(', ', array_slice(array_map(
                        static fn(array $r): string => trim((string) ($r['name'] ?? '')) . ' (' . ($r['school_grade'] ?: 'Sınıfı belirtilmemiş') . ')',
                        $mismatched
                    ), 0, 5));
                    if (count($mismatched) > 5) {
                        $names .= ' ve ' . (count($mismatched) - 5) . ' kişi daha';
                    }
                    $this->flash(
                        'error',
                        "\"{$class['name']}\" şubesi yalnızca {$classGrade} öğrencileri içindir. Uygun olmayan öğrenciler eklenmedi: {$names}."
                    );
                    $this->redirect("/panel/sinif/$classId");
                }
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

            // Aynı dönemdeki başka aktif şube kaydını kapat ve bu şubeye ekle (tek şube garantisi;
            // başka dönemlerin erken kayıtlarına dokunulmaz).
            $today             = date('Y-m-d');
            $classTermId       = TermIsolation::classTermId($db, $classId) ?? $termId;
            $classAcademicYear = trim((string) ($class['academic_year'] ?? '')) ?: TermController::academicYear($classTermId);
            $closeSameTerm     = $db->prepare("
                UPDATE class_enrollments
                SET left_at = ?
                WHERE student_id = ?
                  AND left_at IS NULL
                  AND (class_id IS NULL OR class_id <> ?)
                  AND (term_id <=> ? OR term_id IS NULL)
            ");
            $transferredCount  = 0;
            foreach ($toEnroll as $sid) {
                $closeSameTerm->execute([$today, $sid, $classId, $classTermId ?: null]);
                $closedPrimary = $closeSameTerm->rowCount() > 0;
                $closedExtra   = ClassGrade::enrollStudent($db, $sid, $classId, $classTermId, $classAcademicYear, $today);
                if ($closedPrimary || $closedExtra) {
                    $transferredCount++;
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
                $msg .= " ({$transferredCount} öğrenci önceki şubesinden transfer edildi.)";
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

    // ── Toplu şubeden çıkar / şube değiştir ──────────────────────────
    public function bulkAction(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('classes_update');
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $classId = (int) ($params['id'] ?? 0);
        $this->guardScope($classId);

        $action     = trim((string) ($_POST['bulk_action'] ?? ''));
        $studentIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($_POST['student_ids'] ?? [])),
            static fn(int $id): bool => $id > 0
        )));

        if ($classId <= 0 || empty($studentIds)) {
            $this->flash('error', 'Lütfen en az bir öğrenci seçin.');
            $this->redirect("/panel/sinif/$classId");
        }

        if (!in_array($action, ['remove', 'transfer'], true)) {
            $this->flash('error', 'Geçersiz toplu işlem.');
            $this->redirect("/panel/sinif/$classId");
        }

        $db = Database::getInstance()->getConnection();

        // Yalnızca bu şubede gerçekten aktif kayıtlı öğrencileri al
        $ph = implode(',', array_fill(0, count($studentIds), '?'));
        $activeStmt = $db->prepare("
            SELECT ce.student_id AS id, CONCAT(u.first_name, ' ', u.last_name) AS name, sp.school_grade
            FROM class_enrollments ce
            JOIN users u ON u.id = ce.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE ce.class_id = ? AND ce.left_at IS NULL AND ce.student_id IN ({$ph})
        ");
        $activeStmt->execute(array_merge([$classId], $studentIds));
        $activeStudents = $activeStmt->fetchAll();
        $activeIds      = array_map(static fn(array $r): int => (int) $r['id'], $activeStudents);

        if (empty($activeIds)) {
            $this->flash('error', 'Seçilen öğrenciler bu şubede aktif kayıtlı değil.');
            $this->redirect("/panel/sinif/$classId");
        }

        if ($action === 'remove') {
            $remPh = implode(',', array_fill(0, count($activeIds), '?'));
            $st    = $db->prepare("
                UPDATE class_enrollments
                SET left_at = ?
                WHERE class_id = ? AND left_at IS NULL AND student_id IN ({$remPh})
            ");
            $st->execute(array_merge([date('Y-m-d'), $classId], $activeIds));
            $removedCount = count($activeIds);

            if (class_exists('AuditService')) {
                AuditService::log('CLASS_BULK_UNENROLL', 'classes', 'class', $classId, null, [
                    'student_ids'   => $activeIds,
                    'removed_count' => $removedCount,
                ]);
            }

            $this->flash('success', "{$removedCount} öğrenci şubeden çıkarıldı.");
            $this->redirect("/panel/sinif/$classId");
        }

        // action === 'transfer'
        $targetClassId = (int) ($_POST['target_class_id'] ?? 0);
        if ($targetClassId <= 0 || $targetClassId === $classId) {
            $this->flash('error', 'Lütfen geçerli bir hedef şube seçin.');
            $this->redirect("/panel/sinif/$classId");
        }
        $this->guardScope($targetClassId);

        $gradeReady = ClassGrade::ready($db);
        $db->beginTransaction();
        try {
            $gradeSel = $gradeReady ? ', school_grade' : '';
            $tgtStmt  = $db->prepare("SELECT id, name, capacity, is_active, academic_year{$gradeSel} FROM classes WHERE id = ? LIMIT 1 FOR UPDATE");
            $tgtStmt->execute([$targetClassId]);
            $target = $tgtStmt->fetch();

            if (!$target || empty($target['is_active'])) {
                $db->rollBack();
                $this->flash('error', 'Hedef şube bulunamadı veya pasif durumda.');
                $this->redirect("/panel/sinif/$classId");
            }

            // Hedef şube sınıf seviyesi kontrolü
            $targetGrade = $gradeReady ? ClassGrade::normalize($target['school_grade'] ?? null) : null;
            if ($targetGrade !== null) {
                $mismatched = ClassGrade::findMismatched($activeStudents, $targetGrade);
                if (!empty($mismatched)) {
                    $db->rollBack();
                    $names = implode(', ', array_slice(array_map(
                        static fn(array $r): string => trim((string) ($r['name'] ?? '')) . ' (' . ($r['school_grade'] ?: 'Sınıfı belirtilmemiş') . ')',
                        $mismatched
                    ), 0, 5));
                    if (count($mismatched) > 5) {
                        $names .= ' ve ' . (count($mismatched) - 5) . ' kişi daha';
                    }
                    $this->flash(
                        'error',
                        "\"{$target['name']}\" şubesi yalnızca {$targetGrade} öğrencileri içindir. Uygun olmayan öğrenciler taşınmadı: {$names}."
                    );
                    $this->redirect("/panel/sinif/$classId");
                }
            }

            // Hedef şubede zaten aktif olanları ayıkla (teoride olmamalı ama güvenli)
            $tPh = implode(',', array_fill(0, count($activeIds), '?'));
            $alrStmt = $db->prepare("
                SELECT student_id FROM class_enrollments
                WHERE class_id = ? AND left_at IS NULL AND student_id IN ({$tPh})
            ");
            $alrStmt->execute(array_merge([$targetClassId], $activeIds));
            $alreadyInTarget = array_map('intval', $alrStmt->fetchAll(\PDO::FETCH_COLUMN));
            $toMove          = array_values(array_diff($activeIds, $alreadyInTarget));

            // Hedef şube kontenjan kontrolü
            $capacity = (int) ($target['capacity'] ?? 0);
            if ($capacity > 0 && !empty($toMove)) {
                $cntStmt = $db->prepare("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND left_at IS NULL");
                $cntStmt->execute([$targetClassId]);
                $currentCount   = (int) $cntStmt->fetchColumn();
                $remainingSeats = max(0, $capacity - $currentCount);

                if (count($toMove) > $remainingSeats) {
                    $db->rollBack();
                    $this->flash(
                        'error',
                        "Hedef şube kontenjanı yetersiz! \"{$target['name']}\" şubesinde mevcut kayıt: {$currentCount}/{$capacity} "
                        . "(kalan yer: {$remainingSeats}, taşınacak öğrenci: " . count($toMove) . ")."
                    );
                    $this->redirect("/panel/sinif/$classId");
                }
            }

            $today              = date('Y-m-d');
            $targetTermId       = TermIsolation::classTermId($db, $targetClassId) ?? TermController::activeTermId();
            $targetAcademicYear = trim((string) ($target['academic_year'] ?? '')) ?: TermController::academicYear($targetTermId);

            // Kaynak şube kaydını her halükarda kapat
            $closeSrc = $db->prepare("
                UPDATE class_enrollments SET left_at = ?
                WHERE class_id = ? AND student_id = ? AND left_at IS NULL
            ");
            foreach ($activeIds as $sid) {
                $closeSrc->execute([$today, $classId, $sid]);
                if (!in_array($sid, $alreadyInTarget, true)) {
                    ClassGrade::enrollStudent($db, $sid, $targetClassId, $targetTermId, $targetAcademicYear, $today);
                }
            }

            $db->commit();

            if (class_exists('AuditService')) {
                AuditService::log('CLASS_BULK_TRANSFER', 'classes', 'class', $classId, null, [
                    'source_class_id'   => $classId,
                    'target_class_id'   => $targetClassId,
                    'target_class_name' => $target['name'],
                    'student_ids'       => $activeIds,
                    'moved_count'       => count($activeIds),
                ]);
            }

            $this->flash('success', count($activeIds) . " öğrenci \"{$target['name']}\" şubesine aktarıldı.");
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Şube değiştirme sırasında hata oluştu: ' . $e->getMessage());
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
