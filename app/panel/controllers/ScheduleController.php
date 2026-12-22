<?php
/**
 * ScheduleController — Haftalık Ders Programı
 *
 * Routes:
 *   GET  /panel/program          → index()   (görüntüle + ekle formu)
 *   POST /panel/program/kaydet   → store()   (yeni ders ekle)
 *   POST /panel/program/{id}/sil → destroy() (ders sil)
 */
require_once dirname(__DIR__, 3) . '/core/ScheduleGrid.php';

class ScheduleController extends PanelController
{
    private array $dayNames = [
        1 => 'Pazartesi',
        2 => 'Salı',
        3 => 'Çarşamba',
        4 => 'Perşembe',
        5 => 'Cuma',
        6 => 'Cumartesi',
        7 => 'Pazar',
    ];

    // ────────────────────────────────────────────────────────────────
    // PROGRAM GÖRÜNTÜLE
    // ────────────────────────────────────────────────────────────────

    private bool $mine = false;

    /** Derse giren kurucu/idari personelin kendi haftalık dersleri (v107); öğretmen kendi ekranına gider. */
    public function mine(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        if (!TeacherScope::teaches()) {
            $this->redirect(TeacherScope::applies() || Auth::can('schedule_read') ? '/panel/program' : '/panel/yetkisiz');
        }
        $this->mine = true;
        $this->index($params);
    }

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'ogrenci']);
        TeacherScope::requireOwnOr('schedule_read');
        $db = Database::getInstance()->getConnection();

        // Uygulama tarihi gelen ders programı yayını (zamanlayıcı kurulmamışsa yedek yol)
        try {
            if (DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            $this->errorDetail($e, 'ders_programi_activate');
        }

        $reqClassId   = (int) $this->query('sinif', 0);
        $reqTeacherId = (int) $this->query('ogretmen', 0);
        $classId      = $reqClassId;
        $teacherId    = $reqTeacherId;
        $defaultYear  = $this->resolveDefaultAcademicYear();
        $academicYear = $defaultYear;

        // Öğretmen yalnız çalışılan dönemin programında dersine girdiği şubeleri ve kendi derslerini görür;
        // adresteki ogretmen/yil değerleri yok sayılır, dersi olmayan şube seçilirse tüm dersleri açılır.
        $ownView = TeacherScope::ownOnly('schedule_read') || $this->mine;
        $studentView = !$ownView && Auth::hasRole(['ogrenci']);
        $ownRows     = [];
        $classes     = [];
        $teachers    = [];
        $courses     = [];
        $studentClassName = '';
        $pendingVersion   = null;
        $workingTermId    = TermController::activeTermId();
        $activeTab        = 'class';
        $hasExplicitQuery = false;
        $adminCatalog     = null;

        if ($ownView) {
            $teacherId    = (int) Auth::id();
            $academicYear = $defaultYear;
            $ownRows      = self::teacherRows($db, $teacherId, $workingTermId, $academicYear);
            $classes      = self::classesOf($ownRows);
            if (!in_array($classId, array_column($classes, 'id'), true)) {
                $classId = 0;
            }
        } elseif ($studentView) {
            // Öğrenci yalnız kendi aktif şubesinin programını görür; adres satırındaki sinif/ogretmen/yil yok sayılır.
            $classId   = 0;
            $teacherId = 0;
            $preferredTermId = TermController::realActiveTermId() ?? $workingTermId;
            $enrollment      = self::resolveStudentClass($db, (int) Auth::id(), $preferredTermId);
            $studentTermId   = $preferredTermId;
            if ($enrollment) {
                $classId          = (int) $enrollment['class_id'];
                $studentClassName = (string) $enrollment['class_name'];
                $studentTermId    = $enrollment['term_id'] ?: $preferredTermId;
                $termYear         = $studentTermId ? TermController::academicYear($studentTermId) : null;
                $academicYear     = $termYear ?: ($enrollment['academic_year'] !== '' ? $enrollment['academic_year'] : $defaultYear);
            } else {
                $academicYear = ($preferredTermId ? TermController::academicYear($preferredTermId) : null) ?: $defaultYear;
            }
            $pendingVersion = DersProgramiYayin::pendingForTerm($db, $studentTermId);
        } else {
            // Yönetici/admin: sol alttaki çalışma dönemi kullanılır; tüm aktif şube, öğretmen ve yayındaki satırlar yüklenir.
            $academicYear = ($workingTermId ? TermController::academicYear($workingTermId) : null) ?: $defaultYear;
            $rawClasses   = self::adminClasses($db, $workingTermId, $academicYear);
            $rawTeachers  = self::adminTeachers($db);
            $adminRows    = self::adminRows($db, $workingTermId, $academicYear);
            $adminCatalog = self::buildAdminCatalog($rawClasses, $rawTeachers, $adminRows);
            $classes      = $adminCatalog['classes'];
            $teachers     = $adminCatalog['teachers'];

            $sel              = self::resolveAdminSelection($classes, $teachers, $reqClassId, $reqTeacherId);
            $activeTab        = $sel['tab'];
            $classId          = $sel['classId'];
            $teacherId        = $sel['teacherId'];
            $hasExplicitQuery = $sel['explicit'];

            // Ders listesi (yalnız eski ekleme modalı açıksa gerekir)
            $courses = $db->query("
                SELECT id, name, color_hex FROM courses
                WHERE is_active=1 ORDER BY name
            ")->fetchAll();
        }

        // Program verisi
        $schedule = [];

        if ($ownView) {
            foreach ($ownRows as $row) {
                if (!$classId || (int) $row['class_id'] === $classId) {
                    $schedule[(int) $row['day_of_week']][] = $row;
                }
            }
        } elseif ($studentView) {
            if ($classId > 0) {
                $rows = self::studentRows($db, $classId, $studentTermId ?? null, $academicYear);
                foreach ($rows as $row) {
                    $day = (int) $row['day_of_week'];
                    if ($day >= 1 && $day <= 7) {
                        $schedule[$day][] = $row;
                    }
                }
            }
        } elseif ($adminCatalog !== null && ($classId || $teacherId)) {
            foreach ($adminCatalog['rows'] as $row) {
                $match = $activeTab === 'teacher'
                    ? ((int) $row['teacher_id'] === $teacherId)
                    : ((int) $row['class_id'] === $classId);
                if ($match) {
                    $day = (int) $row['day_of_week'];
                    if ($day >= 1 && $day <= 7) {
                        $schedule[$day][] = $row;
                    }
                }
            }
        }

        // Çakışma sayısı (sadece admin/yönetici için bilgi amaçlı)
        $conflicts = 0;
        if (!$ownView && !$studentView && Auth::roleGate(['admin', 'yonetici'])) {
            $cStmt = $db->prepare("
                SELECT COUNT(*) FROM class_schedules cs1
                JOIN class_schedules cs2
                  ON cs1.teacher_id   = cs2.teacher_id
                 AND cs1.day_of_week  = cs2.day_of_week
                 AND cs1.academic_year = cs2.academic_year
                 AND cs1.id           < cs2.id
                 AND cs1.time_start   < cs2.time_end
                 AND cs2.time_start   < cs1.time_end
                WHERE cs1.is_active=1 AND cs2.is_active=1
                  AND cs1.academic_year = ?
            ");
            $cStmt->execute([$academicYear]);
            $conflicts = (int) $cStmt->fetchColumn();
        }

        $dpLocked  = DersProgramiYayin::legacyLocked($db);
        $canCreate = !$ownView && Auth::roleGate(['admin', 'yonetici']) && Auth::can('schedule_create') && !$dpLocked;
        $canDelete = !$ownView && Auth::roleGate(['admin', 'yonetici']) && Auth::can('schedule_delete') && !$dpLocked;
        $canManage = $canCreate || $canDelete;

        $this->view('schedule/index', [
            'page_title'       => ($ownView || $studentView) ? 'Ders Programım' : 'Ders Programı',
            'ownView'          => $ownView,
            'gridTitle'        => $ownView ? trim((string) (Auth::user()['first_name'] ?? '') . ' ' . (string) (Auth::user()['last_name'] ?? '')) : '',
            'ownUrl'           => $this->mine ? '/panel/derslerim' : '/panel/program',
            'studentView'      => $studentView,
            'studentClassName' => $studentClassName,
            'pendingVersion'   => $pendingVersion,
            'classes'          => $classes,
            'teachers'         => $teachers,
            'courses'          => $courses,
            'schedule'         => $schedule,
            'dayNames'         => $this->dayNames,
            'classId'          => $classId,
            'teacherId'        => $teacherId,
            'academicYear'     => $academicYear,
            'workingTermId'    => $workingTermId,
            'activeTab'        => $activeTab,
            'hasExplicitQuery' => $hasExplicitQuery,
            'adminCatalog'     => $adminCatalog,
            'conflicts'        => $conflicts,
            'canManage'        => $canManage,
            'canCreate'        => $canCreate,
            'canDelete'        => $canDelete,
            'dpLocked'         => $dpLocked,
            'dpCanOpen'        => Auth::roleGate(['admin', 'yonetici']) && Auth::can('dp_read'),
        ]);
    }

    /**
     * Admin/yönetici ekranı: çalışılan dönemdeki aktif şubeler (doğal ada göre sıralı).
     * @return array<int,array{id:int,name:string,academic_year:string}>
     */
    public static function adminClasses(\PDO $db, ?int $termId, ?string $academicYear): array
    {
        [$frag, $binds] = TermIsolation::classScope($db, 'classes', 'cl', $termId, $academicYear);
        $stmt = $db->prepare("
            SELECT cl.id, cl.name, cl.academic_year
            FROM classes cl
            WHERE cl.is_active = 1{$frag}
            ORDER BY cl.name
        ");
        $stmt->execute($binds);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name']));
        return array_map(static fn (array $r): array => [
            'id'            => (int) $r['id'],
            'name'          => (string) ($r['name'] ?? ''),
            'academic_year' => (string) ($r['academic_year'] ?? ''),
        ], $rows);
    }

    /**
     * Admin/yönetici ekranı: aktif öğretmenler (derse giren öteki personel dahil, v107).
     * @return array<int,array{id:int,name:string}>
     */
    public static function adminTeachers(\PDO $db): array
    {
        $rows = $db->query("
            SELECT u.id, TRIM(CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,''))) AS name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE " . Roles::teacherSql($db) . " AND u.status = 'active'
            ORDER BY u.first_name, u.last_name
        ")->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id'   => (int) $r['id'],
            'name' => trim((string) ($r['name'] ?? '')),
        ], $rows);
    }

    /**
     * Admin/yönetici ekranı: çalışılan dönemdeki tüm yayındaki (aktif) ders programı satırları.
     * @return array<int,array<string,mixed>>
     */
    public static function adminRows(\PDO $db, ?int $termId, ?string $academicYear): array
    {
        [$frag, $binds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $termId, $academicYear);
        $stmt = $db->prepare("
            SELECT cs.*,
                   TRIM(COALESCE(co.name, '')) AS course_name,
                   co.color_hex,
                   TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS teacher_name,
                   cl.name AS class_name
            FROM class_schedules cs
            JOIN classes cl ON cl.id = cs.class_id AND cl.is_active = 1
            LEFT JOIN courses co ON co.id = cs.course_id
            LEFT JOIN users u ON u.id = cs.teacher_id
            WHERE cs.is_active = 1{$frag}
            ORDER BY cs.day_of_week ASC, SUBSTR(cs.time_start, 1, 5) ASC, cs.id ASC
        ");
        $stmt->execute($binds);
        return ScheduleGrid::withShort($db, $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Admin/yönetici ekranı için şube/öğretmen ders sayılarını ve standartlaştırılmış satırları hazırlar.
     * Programda dersi olup aktif öğretmen listesinde bulunmayan eğitmenler de kaybolmaması için listeye eklenir.
     * @return array{classes:array<int,array<string,mixed>>,teachers:array<int,array<string,mixed>>,rows:array<int,array<string,mixed>>}
     */
    public static function buildAdminCatalog(array $classes, array $teachers, array $rows): array
    {
        $classCounts   = [];
        $teacherCounts = [];
        $extraTeachers = [];
        $normRows      = [];

        foreach ($rows as $r) {
            $cid = (int) ($r['class_id'] ?? 0);
            $tid = (int) ($r['teacher_id'] ?? 0);
            if ($cid > 0) {
                $classCounts[$cid] = ($classCounts[$cid] ?? 0) + 1;
            }
            if ($tid > 0) {
                $teacherCounts[$tid] = ($teacherCounts[$tid] ?? 0) + 1;
                $tName = trim((string) ($r['teacher_name'] ?? ''));
                if ($tName !== '' && !isset($extraTeachers[$tid])) {
                    $extraTeachers[$tid] = $tName;
                }
            }
            $normRows[] = [
                'id'           => (int) ($r['id'] ?? 0),
                'class_id'     => $cid,
                'teacher_id'   => $tid,
                'day_of_week'  => (int) ($r['day_of_week'] ?? 0),
                'time_start'   => substr((string) ($r['time_start'] ?? ''), 0, 5),
                'time_end'     => substr((string) ($r['time_end'] ?? ''), 0, 5),
                'dp_table_id'  => (int) ($r['dp_table_id'] ?? 0),
                'course_name'  => trim((string) ($r['course_name'] ?? '')),
                'course_short' => trim((string) ($r['course_short'] ?? '')),
                'color_hex'    => self::normalizeHex(isset($r['color_hex']) ? (string) $r['color_hex'] : null, '#0d6efd'),
                'teacher_name' => trim((string) ($r['teacher_name'] ?? '')),
                'teacher_short' => trim((string) ($r['teacher_short'] ?? '')),
                'class_name'   => trim((string) ($r['class_name'] ?? '')),
                'classroom'    => trim((string) ($r['classroom'] ?? '')),
            ];
        }

        $outClasses = [];
        foreach ($classes as $cl) {
            $id    = (int) ($cl['id'] ?? 0);
            $count = $classCounts[$id] ?? 0;
            $outClasses[] = [
                'id'           => $id,
                'name'         => (string) ($cl['name'] ?? ''),
                'lesson_count' => $count,
                'has_schedule' => $count > 0,
            ];
        }

        $seenTeachers = [];
        $outTeachers  = [];
        foreach ($teachers as $t) {
            $id = (int) ($t['id'] ?? 0);
            if ($id < 1 || isset($seenTeachers[$id])) {
                continue;
            }
            $seenTeachers[$id] = true;
            $count = $teacherCounts[$id] ?? 0;
            $outTeachers[] = [
                'id'           => $id,
                'name'         => trim((string) ($t['name'] ?? '')),
                'lesson_count' => $count,
                'has_schedule' => $count > 0,
            ];
        }
        foreach ($extraTeachers as $tid => $tName) {
            if (!isset($seenTeachers[$tid])) {
                $seenTeachers[$tid] = true;
                $count = $teacherCounts[$tid] ?? 0;
                $outTeachers[] = [
                    'id'           => $tid,
                    'name'         => $tName,
                    'lesson_count' => $count,
                    'has_schedule' => $count > 0,
                ];
            }
        }
        // Dersi olmayan öğretmen listenin sonunda (v113)
        usort($outTeachers, static fn (array $a, array $b): int => $b['has_schedule'] <=> $a['has_schedule'] ?: strnatcasecmp($a['name'], $b['name']));

        return [
            'classes'  => $outClasses,
            'teachers' => $outTeachers,
            'rows'     => $normRows,
        ];
    }

    /**
     * Adres çubuğu parametrelerine göre başlangıç sekmesini ve seçili şube/öğretmeni çözer.
     * Açık parametre yoksa varsayılan olarak Sınıf sekmesi ve ilk şube seçilir.
     * @return array{tab:string,classId:int,teacherId:int,explicit:bool}
     */
    public static function resolveAdminSelection(array $classes, array $teachers, int $reqClassId, int $reqTeacherId): array
    {
        $classIds   = array_map(static fn (array $c): int => (int) ($c['id'] ?? 0), $classes);
        $teacherIds = array_map(static fn (array $t): int => (int) ($t['id'] ?? 0), $teachers);

        if ($reqClassId > 0 && in_array($reqClassId, $classIds, true)) {
            return ['tab' => 'class', 'classId' => $reqClassId, 'teacherId' => 0, 'explicit' => true];
        }
        if ($reqTeacherId > 0 && in_array($reqTeacherId, $teacherIds, true)) {
            return ['tab' => 'teacher', 'classId' => 0, 'teacherId' => $reqTeacherId, 'explicit' => true];
        }

        $firstClassId = !empty($classes) ? (int) ($classes[0]['id'] ?? 0) : 0;
        return ['tab' => 'class', 'classId' => $firstClassId, 'teacherId' => 0, 'explicit' => false];
    }

    /**
     * Öğretmenin çalışılan dönemdeki aktif dersleri (Yoklama ve Öğretmen Paneli ile aynı dönem süzgeci).
     * @return array<int,array<string,mixed>>
     */
    public static function teacherRows(\PDO $db, int $teacherId, ?int $termId, string $academicYear): array
    {
        [$frag, $binds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $termId, $academicYear);
        $stmt = $db->prepare("
            SELECT cs.*,
                   co.name AS course_name, co.color_hex,
                   CONCAT(u.first_name,' ',u.last_name) AS teacher_name,
                   cl.name AS class_name
            FROM class_schedules cs
            JOIN courses co ON co.id = cs.course_id
            JOIN users u ON u.id = cs.teacher_id
            JOIN classes cl ON cl.id = cs.class_id
            WHERE cs.teacher_id = :tid AND cs.is_active = 1 AND cl.is_active = 1 {$frag}
            ORDER BY cs.day_of_week, cs.time_start, cl.name
        ");
        $stmt->execute([':tid' => $teacherId] + $binds);
        return ScheduleGrid::withShort($db, $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Program satırlarındaki şubeler (tekil, ada göre sıralı).
     * @return array<int,array{id:int,name:string}>
     */
    public static function classesOf(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['class_id']] = ['id' => (int) $r['class_id'], 'name' => (string) $r['class_name']];
        }
        usort($out, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Öğrencinin aktif şube kaydını çözer. Birden çok dönemde aktif kayıt (erken kayıt) varsa
     * önce tercih edilen dönemi (aktif dönem), yoksa en son aktif kaydı seçer; pasif şubeler atlanır.
     * @return array{class_id:int,class_name:string,term_id:?int,academic_year:string}|null
     */
    public static function resolveStudentClass(\PDO $db, int $studentId, ?int $preferredTermId = null): ?array
    {
        if ($studentId < 1) {
            return null;
        }
        $hasClassTerm = class_exists('TermIsolation') && TermIsolation::has($db, 'classes');
        $termSelect   = $hasClassTerm ? ', cl.term_id AS class_term_id' : '';
        $binds        = [':sid' => $studentId];
        $orderPref    = '';
        if ($preferredTermId !== null && $preferredTermId > 0) {
            $matchExpr = $hasClassTerm
                ? '(ce.term_id = :pref_t1 OR (ce.term_id IS NULL AND cl.term_id = :pref_t2))'
                : 'ce.term_id = :pref_t1';
            $orderPref = "CASE WHEN {$matchExpr} THEN 0 ELSE 1 END, ";
            $binds[':pref_t1'] = $preferredTermId;
            if ($hasClassTerm) {
                $binds[':pref_t2'] = $preferredTermId;
            }
        }
        $stmt = $db->prepare("
            SELECT ce.class_id, cl.name AS class_name, cl.academic_year, ce.term_id AS enrollment_term_id{$termSelect}
            FROM class_enrollments ce
            JOIN classes cl ON cl.id = ce.class_id
            WHERE ce.student_id = :sid AND ce.left_at IS NULL AND cl.is_active = 1
            ORDER BY {$orderPref}ce.enrolled_at DESC, ce.id DESC
            LIMIT 1
        ");
        $stmt->execute($binds);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $enrTerm   = isset($row['enrollment_term_id']) && (int) $row['enrollment_term_id'] > 0 ? (int) $row['enrollment_term_id'] : null;
        $classTerm = isset($row['class_term_id']) && (int) $row['class_term_id'] > 0 ? (int) $row['class_term_id'] : null;
        return [
            'class_id'      => (int) $row['class_id'],
            'class_name'    => (string) ($row['class_name'] ?? ''),
            'term_id'       => $enrTerm ?? $classTerm,
            'academic_year' => trim((string) ($row['academic_year'] ?? '')),
        ];
    }

    /**
     * Bir şubenin ilgili dönemdeki aktif ders programı satırları (öğrenci & veli ortak okuma kaynağı).
     * LEFT JOIN + COALESCE ile öğretmen/ders kaydı eksik olsa bile satır kaybolmaz ve NULL üretilmez.
     * @return array<int,array<string,mixed>>
     */
    public static function studentRows(\PDO $db, int $classId, ?int $termId, ?string $academicYear, ?int $dayOfWeek = null): array
    {
        if ($classId < 1) {
            return [];
        }
        [$frag, $binds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $termId, $academicYear);
        $dayFrag = '';
        if ($dayOfWeek !== null && $dayOfWeek >= 1 && $dayOfWeek <= 7) {
            $dayFrag        = ' AND cs.day_of_week = :dow';
            $binds[':dow']  = $dayOfWeek;
        }
        $stmt = $db->prepare("
            SELECT cs.*,
                   TRIM(COALESCE(co.name, '')) AS course_name,
                   co.color_hex,
                   TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS teacher_name,
                   cl.name AS class_name
            FROM class_schedules cs
            JOIN classes cl ON cl.id = cs.class_id AND cl.is_active = 1
            LEFT JOIN courses co ON co.id = cs.course_id
            LEFT JOIN users u ON u.id = cs.teacher_id
            WHERE cs.class_id = :cid AND cs.is_active = 1{$dayFrag}{$frag}
            ORDER BY cs.day_of_week ASC, SUBSTR(cs.time_start, 1, 5) ASC, cs.id ASC
        ");
        $stmt->execute([':cid' => $classId] + $binds);
        return ScheduleGrid::withShort($db, $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Ders rengi için güvenli 6 haneli hex (#rrggbb). Boş/geçersiz değerde varsayılanı döner,
     * 3 haneli (#rgb) değeri 6 haneye genişletir (#rrggbb18 saydamlığı geçerli kalsın diye).
     */
    public static function normalizeHex(?string $hex, string $fallback = '#2563eb'): string
    {
        $raw = trim((string) ($hex ?? ''));
        if (preg_match('/^#([0-9a-fA-F]{6})$/', $raw)) {
            return strtolower($raw);
        }
        if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $raw, $m)) {
            return strtolower('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        }
        return $fallback;
    }

    // ────────────────────────────────────────────────────────────────
    // DERS EKLE
    // ────────────────────────────────────────────────────────────────

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_create');
        CSRF::verifyOrFail();
        if (DersProgramiYayin::legacyLocked(Database::getInstance()->getConnection())) {
            $this->flash('error', DersProgramiYayin::LEGACY_LOCK_MESSAGE);
            $this->redirect('/panel/program');
        }

        $classId      = (int) ($_POST['class_id']    ?? 0);
        $courseId     = (int) ($_POST['course_id']   ?? 0);
        $teacherId    = (int) ($_POST['teacher_id']  ?? 0);
        $dayOfWeek    = (int) ($_POST['day_of_week'] ?? 0);
        $timeStart    = trim((string) ($_POST['time_start'] ?? ''));
        $timeEnd      = trim((string) ($_POST['time_end']   ?? ''));
        $classroomRaw = trim((string) ($_POST['classroom']  ?? ''));
        $classroom    = $classroomRaw !== '' ? $classroomRaw : null;
        $defaultYear  = $this->resolveDefaultAcademicYear();
        $academicYear = trim((string) ($_POST['academic_year'] ?? '')) ?: $defaultYear;

        if (!$classId || !$courseId || !$teacherId || !$dayOfWeek || $timeStart === '' || $timeEnd === '') {
            $this->flash('error', 'Tüm zorunlu alanlar doldurulmalıdır.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        if ($dayOfWeek < 1 || $dayOfWeek > 7) {
            $this->flash('error', 'Geçersiz gün seçimi (1-7 arasında olmalıdır).');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        if (
            !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $timeStart, $ms) ||
            !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $timeEnd, $me)
        ) {
            $this->flash('error', 'Geçersiz saat formatı.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        $startNorm = sprintf('%02d:%02d:%02d', (int) $ms[1], (int) $ms[2], (int) ($ms[3] ?? 0));
        $endNorm   = sprintf('%02d:%02d:%02d', (int) $me[1], (int) $me[2], (int) ($me[3] ?? 0));
        if ($startNorm >= $endNorm) {
            $this->flash('error', 'Başlangıç saati bitiş saatinden önce olmalıdır.');
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        $db = Database::getInstance()->getConnection();

        // 1. Şube (sınıf) çakışma kontrolü
        $classConflict = $db->prepare("
            SELECT cs.id, cs.time_start, cs.time_end, co.name AS course_name
            FROM class_schedules cs
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE cs.class_id      = ?
              AND cs.day_of_week   = ?
              AND cs.academic_year = ?
              AND cs.is_active     = 1
              AND cs.time_start    < ?
              AND cs.time_end      > ?
            LIMIT 1
        ");
        $classConflict->execute([$classId, $dayOfWeek, $academicYear, $endNorm, $startNorm]);
        if ($c = $classConflict->fetch()) {
            $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
            $this->flash('error', 'Şube çakışması: Bu şubenin seçilen gün ve saatte başka bir dersi var (' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        // 2. Öğretmen çakışma kontrolü
        $teacherConflict = $db->prepare("
            SELECT cs.id, cs.time_start, cs.time_end, cl.name AS class_name, co.name AS course_name
            FROM class_schedules cs
            LEFT JOIN classes cl ON cl.id = cs.class_id
            LEFT JOIN courses co ON co.id = cs.course_id
            WHERE cs.teacher_id    = ?
              AND cs.day_of_week   = ?
              AND cs.academic_year = ?
              AND cs.is_active     = 1
              AND cs.time_start    < ?
              AND cs.time_end      > ?
            LIMIT 1
        ");
        $teacherConflict->execute([$teacherId, $dayOfWeek, $academicYear, $endNorm, $startNorm]);
        if ($c = $teacherConflict->fetch()) {
            $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
            $this->flash('error', 'Öğretmen çakışması: Bu öğretmenin seçilen gün ve saatte başka bir dersi var (' . ($c['class_name'] ?: 'Şube') . ' - ' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
            $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
        }

        // 3. Derslik çakışma kontrolü (classroom doluysa)
        if ($classroom !== null) {
            $roomConflict = $db->prepare("
                SELECT cs.id, cs.time_start, cs.time_end, cl.name AS class_name, co.name AS course_name
                FROM class_schedules cs
                LEFT JOIN classes cl ON cl.id = cs.class_id
                LEFT JOIN courses co ON co.id = cs.course_id
                WHERE cs.classroom IS NOT NULL
                  AND TRIM(cs.classroom) <> ''
                  AND LOWER(TRIM(cs.classroom)) = LOWER(TRIM(?))
                  AND cs.day_of_week   = ?
                  AND cs.academic_year = ?
                  AND cs.is_active     = 1
                  AND cs.time_start    < ?
                  AND cs.time_end      > ?
                LIMIT 1
            ");
            $roomConflict->execute([$classroom, $dayOfWeek, $academicYear, $endNorm, $startNorm]);
            if ($c = $roomConflict->fetch()) {
                $slot = substr((string) $c['time_start'], 0, 5) . '–' . substr((string) $c['time_end'], 0, 5);
                $this->flash('error', "Derslik çakışması: \"{$classroom}\" dersliği seçilen gün ve saatte kullanımda (" . ($c['class_name'] ?: 'Şube') . ' - ' . ($c['course_name'] ?: 'Ders') . " {$slot}).");
                $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
            }
        }

        $db->prepare("
            INSERT INTO class_schedules
                (class_id, course_id, teacher_id, day_of_week,
                 time_start, time_end, classroom, academic_year, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ")->execute([
            $classId, $courseId, $teacherId, $dayOfWeek,
            $startNorm, $endNorm, $classroom, $academicYear,
        ]);
        $scheduleId = (int) $db->lastInsertId();
        TermIsolation::stamp($db, 'class_schedules', $scheduleId,
            self::resolveTermIdForAcademicYear($academicYear)
                ?? TermIsolation::classTermId($db, (int) $classId)
                ?? TermController::activeTermId());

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
                    'day_of_week'   => $dayOfWeek,
                    'time_start'    => $startNorm,
                    'time_end'      => $endNorm,
                    'classroom'     => $classroom,
                    'academic_year' => $academicYear,
                ]
            );
        }

        $this->flash('success', 'Ders programa eklendi.');
        $this->redirect('/panel/program?sinif=' . $classId . '&yil=' . urlencode($academicYear));
    }

    // ────────────────────────────────────────────────────────────────
    // DERS SİL
    // ────────────────────────────────────────────────────────────────

    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('schedule_delete');
        CSRF::verifyOrFail();
        if (DersProgramiYayin::legacyLocked(Database::getInstance()->getConnection())) {
            $this->flash('error', DersProgramiYayin::LEGACY_LOCK_MESSAGE);
            $this->redirect('/panel/program');
        }

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM class_schedules WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            $this->redirect('/panel/program');
        }

        TrashBin::remove($db, 'program_satiri', TrashBin::scheduleTitle($db, $row),
            [['class_schedules', 'id = ?', [$id]]], [], Auth::id());

        if (class_exists('AuditService')) {
            AuditService::log(
                'SCHEDULE_DELETE',
                'schedule',
                'class_schedule',
                $id,
                [
                    'class_id'      => (int) $row['class_id'],
                    'course_id'     => (int) $row['course_id'],
                    'teacher_id'    => (int) $row['teacher_id'],
                    'day_of_week'   => (int) $row['day_of_week'],
                    'time_start'    => $row['time_start'],
                    'time_end'      => $row['time_end'],
                    'classroom'     => $row['classroom'],
                    'academic_year' => $row['academic_year'],
                ],
                null
            );
        }

        $this->flash('success', 'Ders programdan çıkarıldı.');
        $this->redirect('/panel/program?sinif=' . $row['class_id'] . '&yil=' . urlencode($row['academic_year']));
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

    /**
     * Ders programına yazılacak dönem ID'sini girilen akademik yıla göre çözer.
     * Eski dönemde açılmış bir şubeye yeni akademik yılda ders eklendiğinde, kaydın
     * yanlışlıkla şubenin eski dönemine damgalanıp Yoklama ekranından kaybolmasını önler.
     */
    public static function resolveTermIdForAcademicYear(string $academicYear): ?int
    {
        $raw    = trim($academicYear);
        $target = TermController::academicYearFromName($raw) ?? $raw;
        if ($target === '') {
            return null;
        }

        $matches = static function (array $term) use ($target): bool {
            $name = trim((string) ($term['name'] ?? ''));
            if ($name === '') {
                return false;
            }
            $yr = TermController::academicYearFromName($name);
            return ($yr !== null && $yr === $target) || $name === $target;
        };

        $working = TermController::activeTerm();
        if ($working && $matches($working)) {
            return (int) $working['id'];
        }

        $fallbackId = null;
        foreach (TermController::allTerms() as $term) {
            if (!$matches($term)) {
                continue;
            }
            if (!empty($term['is_active'])) {
                return (int) $term['id'];
            }
            if ($fallbackId === null) {
                $fallbackId = (int) $term['id'];
            }
        }
        return $fallbackId;
    }
}
