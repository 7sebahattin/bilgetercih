<?php
/**
 * RehberlikController — Rehberlik & Psikolojik Danışmanlık
 *
 * Routes:
 *   GET  /panel/rehberlik                       → index()
 *   GET  /panel/rehberlik/ogrenci/{id}          → student()
 *   POST /panel/rehberlik/not/kaydet            → storeNote()
 *   GET  /panel/rehberlik/not/{id}/duzenle      → editNote()
 *   POST /panel/rehberlik/not/{id}/guncelle     → updateNote()
 *   POST /panel/rehberlik/not/{id}/sil          → deleteNote()
 *   GET  /panel/rehberlik/notlar                → notesList()
 */
class RehberlikController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // DASHBOARD
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('guidance_read');
        $db = Database::getInstance()->getConnection();

        $canSeeConfidential = Auth::can('guidance_confidential');
        $confCond           = '(gn.is_confidential = 0 OR gn.is_confidential IS NULL)';
        // Yetki verilen öğretmen yalnız kendi öğrencilerinin notlarını görür (v91)
        $confAnd            = ($canSeeConfidential ? '' : " AND {$confCond}") . TeacherScope::andStudents($db, 'gn.student_id', 'tg');
        $confWhere          = 'WHERE 1=1' . $confAnd;
        $riskAnd            = TeacherScope::andStudents($db, 'ar.student_id', 'tr');

        // Bugün takip planı (follow_up_date = bugün)
        $todayFollowups = $db->query("
            SELECT gn.id, gn.category, gn.session_type, gn.follow_up_date,
                   u.id AS student_id,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name,
                   sp.student_number,
                   cl.name AS class_name
            FROM guidance_notes gn
            JOIN users u ON u.id = gn.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE gn.follow_up_date = CURDATE(){$confAnd}
            ORDER BY gn.created_at DESC
        ")->fetchAll();

        // Yaklaşan takipler (önümüzdeki 7 gün)
        $upcomingFollowups = $db->query("
            SELECT gn.id, gn.category, gn.follow_up_date,
                   u.id AS student_id,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name,
                   cl.name AS class_name
            FROM guidance_notes gn
            JOIN users u ON u.id = gn.student_id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE gn.follow_up_date BETWEEN CURDATE() + INTERVAL 1 DAY
                                        AND CURDATE() + INTERVAL 7 DAY{$confAnd}
            ORDER BY gn.follow_up_date ASC
            LIMIT 10
        ")->fetchAll();

        // Devamsızlık riski (son 30 günde 3+ gün devamsız)
        $atRisk = $db->query("
            SELECT u.id AS student_id,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name,
                   (SELECT cl.name FROM class_enrollments ce JOIN classes cl ON cl.id = ce.class_id
                    WHERE ce.student_id = u.id AND ce.left_at IS NULL ORDER BY ce.id DESC LIMIT 1) AS class_name,
                   COUNT(ar.id) AS absent_count,
                   COUNT(DISTINCT s.session_date) AS absent_days
            FROM attendance_records ar
            JOIN users u ON u.id = ar.student_id
            JOIN attendance_sessions s ON s.id = ar.session_id
            WHERE ar.status = 'absent'
              AND s.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY){$riskAnd}
            GROUP BY ar.student_id
            HAVING absent_days >= 3
            ORDER BY absent_days DESC, absent_count DESC
            LIMIT 10
        ")->fetchAll();

        // Son görüşme notları
        $recentNotes = $db->query("
            SELECT gn.*,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name,
                   CONCAT(c.first_name,' ',c.last_name) AS counselor_name
            FROM guidance_notes gn
            JOIN users u ON u.id = gn.student_id
            JOIN users c ON c.id = gn.counselor_id
            {$confWhere}
            ORDER BY gn.session_date DESC, gn.created_at DESC
            LIMIT 10
        ")->fetchAll();

        $totalNotes    = (int) $db->query("SELECT COUNT(*) FROM guidance_notes gn {$confWhere}")->fetchColumn();
        $monthNotes    = (int) $db->query("SELECT COUNT(*) FROM guidance_notes gn WHERE gn.session_date >= DATE_FORMAT(CURDATE(),'%Y-%m-01'){$confAnd}")->fetchColumn();
        $pendingFollowup = (int) $db->query("SELECT COUNT(*) FROM guidance_notes gn WHERE gn.follow_up_date IS NOT NULL AND gn.follow_up_date >= CURDATE(){$confAnd}")->fetchColumn();

        $this->view('rehberlik/dashboard', [
            'page_title'        => 'Rehberlik Paneli',
            'todayFollowups'    => $todayFollowups,
            'upcomingFollowups' => $upcomingFollowups,
            'atRisk'            => $atRisk,
            'recentNotes'       => $recentNotes,
            'totalNotes'        => $totalNotes,
            'monthNotes'        => $monthNotes,
            'pendingFollowup'   => $pendingFollowup,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // ÖĞRENCİ REHBERLİK SAYFASI
    // ────────────────────────────────────────────────────────────────

    public function student(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('guidance_read');
        $studentId = (int) ($params['id'] ?? 0);
        $db        = Database::getInstance()->getConnection();

        // Öğrenci bilgisi
        $stStmt = $db->prepare("
            SELECT u.*, sp.student_number, sp.school_name, sp.school_grade,
                   sp.birth_date, sp.photo_path, sp.health_notes,
                   cl.name AS class_name, cl.id AS class_id
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE u.id = ? AND u.role_id = " . Roles::student() . " LIMIT 1
        ");
        $stStmt->execute([$studentId]);
        $student = $stStmt->fetch();
        if (!$student) {
            $this->redirect('/panel/ogrenciler');
        }
        if (TeacherScope::applies() && !TeacherScope::canSeeStudent($db, (int) Auth::id(), $studentId)) {
            Auth::denyAccess();
        }

        $confAnd = Auth::can('guidance_confidential')
            ? ''
            : ' AND (gn.is_confidential = 0 OR gn.is_confidential IS NULL)';

        // Görüşme notları
        $notesStmt = $db->prepare("
            SELECT gn.*,
                   CONCAT(c.first_name,' ',c.last_name) AS counselor_name
            FROM guidance_notes gn
            JOIN users c ON c.id = gn.counselor_id
            WHERE gn.student_id = ?{$confAnd}
            ORDER BY gn.session_date DESC, gn.created_at DESC
        ");
        $notesStmt->execute([$studentId]);
        $notes = $notesStmt->fetchAll();

        // Devamsızlık özeti (son 60 gün)
        $absStmt = $db->prepare("
            SELECT
                SUM(ar.status='absent')  AS absent,
                SUM(ar.status='present') AS present,
                SUM(ar.status='late')    AS late,
                SUM(ar.status='excused') AS excused,
                COUNT(ar.id)             AS total
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            WHERE ar.student_id = ?
              AND ast.session_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
        ");
        $absStmt->execute([$studentId]);
        $attendance = $absStmt->fetch();

        // Veli bilgisi
        $guardStmt = $db->prepare("
            SELECT u.first_name, u.last_name, u.phone, sgl.relationship
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.guardian_id
            WHERE sgl.student_id = ?
            LIMIT 2
        ");
        $guardStmt->execute([$studentId]);
        $guardians = $guardStmt->fetchAll();

        // Kategori bazlı not sayısı
        $catStmt = $db->prepare("
            SELECT gn.category, COUNT(*) AS cnt
            FROM guidance_notes gn
            WHERE gn.student_id = ?{$confAnd}
            GROUP BY gn.category
        ");
        $catStmt->execute([$studentId]);
        $catStats = $catStmt->fetchAll(\PDO::FETCH_KEY_PAIR);

        $this->view('rehberlik/student', [
            'page_title'      => $student['first_name'] . ' ' . $student['last_name'] . ' — Rehberlik',
            'student'         => $student,
            'notes'           => $notes,
            'attendance'      => $attendance,
            'guardians'       => $guardians,
            'catStats'        => $catStats,
            'canEdit'         => Auth::can('guidance_create'),
            'canUpdate'       => Auth::can('guidance_update'),
            'canDelete'       => Auth::can('guidance_delete'),
            'canConfidential' => Auth::can('guidance_confidential'),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // NOT KAYDET
    // ────────────────────────────────────────────────────────────────

    public function storeNote(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        Auth::requirePermission('guidance_create');
        CSRF::verifyOrFail();

        $isTeacher    = Auth::hasRole(['ogretmen']);
        $studentId    = (int) ($_POST['student_id'] ?? 0);
        $note         = trim((string) ($_POST['note'] ?? ''));
        $sessionDate  = trim((string) ($_POST['session_date'] ?? date('Y-m-d')));
        $sessionType  = trim((string) ($_POST['session_type'] ?? 'bireysel'));
        $category     = trim((string) ($_POST['category']     ?? 'diger'));
        $actionTaken  = trim((string) ($_POST['action_taken'] ?? '')) ?: null;
        $followUpDate = trim((string) ($_POST['follow_up_date'] ?? '')) ?: null;
        $returnTo     = trim((string) ($_POST['return_to'] ?? ''));

        // Gizli not yetkisi olmayan roller için is_confidential her zaman 0 zorlanır
        $confidential = Auth::can('guidance_confidential')
            ? (!empty($_POST['is_confidential']) ? 1 : 0)
            : 0;

        $redirectUrl = ($isTeacher || $returnTo === '/panel/ogretmen')
            ? '/panel/ogretmen'
            : ($studentId > 0 ? '/panel/rehberlik/ogrenci/' . $studentId : '/panel/rehberlik');

        if (!$studentId || !$note) {
            $this->flash('error', 'Öğrenci ve görüşme notu zorunludur.');
            $this->redirect($redirectUrl);
        }

        // Öğretmen yalnız kendi öğrencisi (dersine girdiği şube / danışmanlık) için not bırakır (v85)
        if ($isTeacher && !TeacherScope::canSeeStudent(Database::getInstance()->getConnection(), (int) Auth::id(), $studentId)) {
            $this->flash('error', 'Bu öğrenci derslerinize kayıtlı değil; not bırakamazsınız.');
            $this->redirect($redirectUrl);
        }

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $sessionDate, $sm) || !checkdate((int) $sm[2], (int) $sm[3], (int) $sm[1])) {
            $sessionDate = date('Y-m-d');
        }
        if ($followUpDate !== null && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $followUpDate, $fm) || !checkdate((int) $fm[2], (int) $fm[3], (int) $fm[1]))) {
            $followUpDate = null;
        }

        $validTypes = ['bireysel', 'grup', 'veli_gorusmesi', 'telefon'];
        $validCats  = ['akademik', 'psikolojik', 'kariyer', 'devamsizlik', 'diger'];
        if (!in_array($sessionType, $validTypes, true)) $sessionType = 'bireysel';
        if (!in_array($category, $validCats, true))     $category    = 'diger';

        $db = Database::getInstance()->getConnection();

        // Hedef kullanıcının aktif öğrenci olduğunu doğrula
        $chkStmt = $db->prepare("
            SELECT u.id FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? AND r.name = 'ogrenci'
            LIMIT 1
        ");
        $chkStmt->execute([$studentId]);
        if (!$chkStmt->fetchColumn()) {
            $this->flash('error', 'Geçerli bir öğrenci bulunamadı.');
            $this->redirect($redirectUrl);
        }

        $db->prepare("
            INSERT INTO guidance_notes
                (student_id, counselor_id, session_date, session_type, category,
                 note, action_taken, follow_up_date, is_confidential)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $studentId, Auth::id(), $sessionDate, $sessionType,
            $category, $note, $actionTaken, $followUpDate, $confidential,
        ]);
        $noteId = (int) $db->lastInsertId();

        if (class_exists('AuditService')) {
            AuditService::log(
                'GUIDANCE_NOTE_CREATE',
                'guidance',
                'guidance_note',
                $noteId,
                null,
                [
                    'student_id'      => $studentId,
                    'session_date'    => $sessionDate,
                    'session_type'    => $sessionType,
                    'category'        => $category,
                    'is_confidential' => $confidential,
                    'by_role'         => Auth::role(),
                ]
            );
        }

        $this->flash('success', $isTeacher ? 'Gözlem notu rehberlik birimine iletildi.' : 'Görüşme notu kaydedildi.');
        $this->redirect($redirectUrl);
    }

    // ────────────────────────────────────────────────────────────────
    // NOT DÜZENLE
    // ────────────────────────────────────────────────────────────────

    public function editNote(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('guidance_update');
        $noteId = (int) ($params['id'] ?? 0);
        $db     = Database::getInstance()->getConnection();

        $stmt = $db->prepare("
            SELECT gn.*,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name
            FROM guidance_notes gn
            JOIN users u ON u.id = gn.student_id
            WHERE gn.id = ? LIMIT 1
        ");
        $stmt->execute([$noteId]);
        $note = $stmt->fetch();

        if (!$note) {
            $this->redirect('/panel/rehberlik');
        }

        // Sadece kendi notu veya admin
        if (!Auth::hasRole(['admin']) && $note['counselor_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $this->view('rehberlik/edit_note', [
            'page_title' => 'Görüşme Notu Düzenle',
            'note'       => $note,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // NOT GÜNCELLE
    // ────────────────────────────────────────────────────────────────

    public function updateNote(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('guidance_update');
        CSRF::verifyOrFail();

        $noteId = (int) ($params['id'] ?? 0);
        $db     = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT * FROM guidance_notes WHERE id=? LIMIT 1");
        $stmt->execute([$noteId]);
        $note = $stmt->fetch();

        if (!$note) {
            $this->redirect('/panel/rehberlik');
        }
        if (!Auth::hasRole(['admin']) && $note['counselor_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $validTypes = ['bireysel', 'grup', 'veli_gorusmesi', 'telefon'];
        $validCats  = ['akademik', 'psikolojik', 'kariyer', 'devamsizlik', 'diger'];
        $sessionType = trim($_POST['session_type'] ?? 'bireysel');
        $category    = trim($_POST['category']     ?? 'diger');
        if (!in_array($sessionType, $validTypes)) $sessionType = 'bireysel';
        if (!in_array($category, $validCats))     $category    = 'diger';

        $db->prepare("
            UPDATE guidance_notes SET
                session_date  = ?,
                session_type  = ?,
                category      = ?,
                note          = ?,
                action_taken  = ?,
                follow_up_date= ?,
                is_confidential = ?
            WHERE id = ?
        ")->execute([
            trim($_POST['session_date'] ?? $note['session_date']),
            $sessionType,
            $category,
            trim($_POST['note'] ?? ''),
            trim($_POST['action_taken'] ?? '') ?: null,
            trim($_POST['follow_up_date'] ?? '') ?: null,
            Auth::can('guidance_confidential') ? (!empty($_POST['is_confidential']) ? 1 : 0) : 0,
            $noteId,
        ]);

        $this->flash('success', 'Görüşme notu güncellendi.');
        $this->redirect('/panel/rehberlik/ogrenci/' . $note['student_id']);
    }

    // ────────────────────────────────────────────────────────────────
    // NOT SİL
    // ────────────────────────────────────────────────────────────────

    public function deleteNote(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('guidance_delete');
        CSRF::verifyOrFail();

        $noteId = (int) ($params['id'] ?? 0);
        $db     = Database::getInstance()->getConnection();

        $stmt = $db->prepare("SELECT g.student_id, g.counselor_id, g.category,
                                     CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,'')) AS student_name
                              FROM guidance_notes g LEFT JOIN users u ON u.id = g.student_id
                              WHERE g.id=? LIMIT 1");
        $stmt->execute([$noteId]);
        $note = $stmt->fetch();

        if (!$note) {
            $this->redirect('/panel/rehberlik');
        }
        if (!Auth::hasRole(['admin']) && $note['counselor_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        TrashBin::remove($db, 'rehberlik',
            trim((string) $note['student_name']) . ' — ' . ((string) ($note['category'] ?? '') ?: 'GÖRÜŞME NOTU'),
            [['guidance_notes', 'id = ?', [$noteId]]], [], Auth::id());

        $this->flash('success', 'Görüşme notu silindi.');
        $this->redirect('/panel/rehberlik/ogrenci/' . $note['student_id']);
    }

    // ────────────────────────────────────────────────────────────────
    // TÜM NOTLAR LİSTESİ
    // ────────────────────────────────────────────────────────────────

    public function notesList(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik']);
        Auth::requirePermission('guidance_read');
        $db  = Database::getInstance()->getConnection();
        $pag = $this->paginate(25);

        $search      = trim($this->query('ara', ''));
        $category    = $this->query('kategori', '');
        $sessionType = $this->query('tur', '');
        $followUp    = $this->query('takip', '');
        $classId     = (int) $this->query('sinif', 0);

        $where = [];
        $binds = [];

        if (($scope = TeacherScope::andStudents($db, 'gn.student_id', 'tg')) !== '') {
            $where[] = '1=1' . $scope;
        }
        // Gizli notları yalnızca guidance_confidential yetkisi olanlar görebilir
        if (!Auth::can('guidance_confidential')) {
            $where[] = '(gn.is_confidential = 0 OR gn.is_confidential IS NULL)';
        }

        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR gn.note LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }
        if ($category !== '') {
            $where[] = 'gn.category = :cat';
            $binds[':cat'] = $category;
        }
        if ($sessionType !== '') {
            $where[] = 'gn.session_type = :stype';
            $binds[':stype'] = $sessionType;
        }
        if ($followUp === 'bekleyen') {
            $where[] = 'gn.follow_up_date IS NOT NULL AND gn.follow_up_date >= CURDATE()';
        } elseif ($followUp === 'gecmis') {
            $where[] = 'gn.follow_up_date IS NOT NULL AND gn.follow_up_date < CURDATE()';
        }
        if ($classId > 0) {
            $where[] = 'ce.class_id = :cid';
            $binds[':cid'] = $classId;
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("
            SELECT COUNT(*) FROM guidance_notes gn
            JOIN users u ON u.id = gn.student_id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            $whereStr
        ");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT gn.*,
                   CONCAT(u.first_name,' ',u.last_name) AS student_name,
                   u.id AS student_id_ref,
                   CONCAT(c.first_name,' ',c.last_name) AS counselor_name,
                   cl.name AS class_name,
                   sp.student_number
            FROM guidance_notes gn
            JOIN users u ON u.id = gn.student_id
            JOIN users c ON c.id = gn.counselor_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            $whereStr
            ORDER BY gn.session_date DESC, gn.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $notes = $stmt->fetchAll();

        $classes    = TermIsolation::classOptions($db, TermController::activeTermId(), TermController::academicYear(), TeacherScope::andClasses('classes.id'));
        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('rehberlik/notes_list', [
            'page_title'  => 'Görüşme Notları',
            'notes'       => $notes,
            'total'       => $total,
            'totalPages'  => $totalPages,
            'page'        => $pag['page'],
            'search'      => $search,
            'category'    => $category,
            'sessionType' => $sessionType,
            'followUp'    => $followUp,
            'classId'     => $classId,
            'classes'     => $classes,
        ]);
    }
}
