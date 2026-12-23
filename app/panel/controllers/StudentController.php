<?php
/**
 * StudentController — Öğrenci Yönetimi
 *
 * Routes:
 *   GET  /panel/ogrenciler                    → index()
 *   GET  /panel/ogrenci/yeni                  → create()
 *   POST /panel/ogrenci/kaydet                → store()
 *   GET  /panel/ogrenci/veli-ara              → lookupGuardian()   [AJAX]
 *   GET  /panel/ogrenci/{id}                  → show()
 *   GET  /panel/ogrenci/{id}/duzenle          → edit()
 *   POST /panel/ogrenci/{id}/guncelle         → update()
 *   POST /panel/ogrenci/{id}/foto             → updatePhoto()
 *   POST /panel/ogrenci/{id}/foto-sil         → deletePhoto()
 *   GET  /panel/ogrenciler/excel-ornek        → downloadSample()
 *   POST /panel/ogrenciler/excel-import       → importExcel()      [AJAX JSON]
 *   GET  /panel/ogrenciler/excel-export       → exportExcel()
 *   POST /panel/ogrenciler/excel-guncelle     → updateFromExcel()  [AJAX JSON]
 *   GET  /panel/ogrenciler/excel-eslesme      → excelSyncPage()
 *   GET  /panel/ogrenciler/eslesme-ornek      → downloadSyncSample()
 *   POST /panel/ogrenciler/excel-eslesme-onizle → excelSyncPreview() [AJAX JSON]
 *   POST /panel/ogrenciler/excel-eslesme-uygula → excelSyncApply()   [AJAX JSON body]
 */
class StudentController extends PanelController
{
    // ----------------------------------------------------------------
    // LİSTE
    // ----------------------------------------------------------------

    // ----------------------------------------------------------------
    // ÜST BAR HIZLI ÖĞRENCİ ARAMA (JSON, en fazla 8 sonuç)
    // ----------------------------------------------------------------

    /**
     * Ad/soyad başından eşleşme (çok kelimede her kelime ad ya da soyadın başında),
     * rakamla aramada öğrenci no / TC / telefon başından eşleşme. Türkçe büyük-küçük
     * harf farkı veritabanı karşılaştırmasına ek olarak PHP'de de normalize edilir.
     */
    public function quickSearch(array $params = []): void
    {
        Auth::requireRole(self::CARD_ROLES);
        // Öğrenci kartı (students_read) ya da yalnızca Finans sekmesi (finance_read) açabilenler arar
        $studentAccess = Auth::roleGate(self::CARD_ROLES) && Auth::can('students_read');
        if (!$studentAccess && !$this->canSeeFinance()) {
            $this->jsonError('Bu işlem için yetkiniz bulunmuyor.', 403);
        }
        $urlSuffix = $studentAccess ? '' : '/finans';

        $q = self::normalizeQuickSearch((string) $this->query('q', ''));
        if (mb_strlen($q) < 2) {
            $this->json(['success' => true, 'results' => []]);
        }

        [$whereSql, $binds] = self::quickSearchWhere($q);
        $db = Database::getInstance()->getConnection();
        if (TeacherScope::applies()) {
            [$tsSql, $tsBinds] = TeacherScope::studentCondition($db, 'u.id', (int) Auth::id());
            $whereSql = '(' . $whereSql . ') AND ' . $tsSql;
            $binds   += $tsBinds;
        }
        $sql = "SELECT u.id, u.first_name, u.last_name, u.status,
                       sp.student_number, sp.school_grade, sp.photo_path,
                       MAX(c.name) AS class_name
                FROM users u
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
                LEFT JOIN classes c ON c.id = ce.class_id
                WHERE u.role_id = " . Roles::student() . " AND {$whereSql}
                GROUP BY u.id, u.first_name, u.last_name, u.status, sp.student_number, sp.school_grade, sp.photo_path
                ORDER BY (u.status = 'active') DESC, u.first_name, u.last_name
                LIMIT 8";
        $stmt = $db->prepare($sql);
        $stmt->execute($binds);

        $base = defined('APP_BASE') ? APP_BASE : '';
        $results = [];
        foreach ($stmt->fetchAll() as $r) {
            $meta = array_values(array_filter([
                $r['class_name'] ?? null,
                $r['school_grade'] ?? null,
                !empty($r['student_number']) ? 'No ' . $r['student_number'] : null,
            ]));
            $results[] = [
                'id'       => (int) $r['id'],
                'name'     => trim($r['first_name'] . ' ' . $r['last_name']),
                'initials' => TrUpper::text(mb_substr((string) $r['first_name'], 0, 1) . mb_substr((string) $r['last_name'], 0, 1)),
                'meta'     => implode(' · ', $meta),
                'passive'  => ($r['status'] ?? 'active') !== 'active',
                'photo'    => !empty($r['photo_path']) ? $base . '/' . ltrim((string) $r['photo_path'], '/') : null,
                'url'      => $base . '/panel/ogrenci/' . (int) $r['id'] . $urlSuffix,
            ];
        }
        $this->json(['success' => true, 'results' => $results]);
    }

    /** Boşlukları sadeleştirir, en fazla 60 karakter. Büyük-küçük harf farkını veritabanı karşılaştırması çözer. */
    public static function normalizeQuickSearch(string $q): string
    {
        $q = trim((string) preg_replace('/\s+/u', ' ', $q));
        return mb_substr($q, 0, 60);
    }

    /**
     * Hızlı arama WHERE parçası ve bağlamaları. LIKE joker karakterleri kaçışlanır.
     * İsim karşılaştırması iki kez yapılır: tablo karşılaştırması (unicode_ci: "ŞEYMA" = "şeyma",
     * "ILAYDA" = "İlayda") ve utf8mb4_turkish_ci ("IŞIK" = "ışık").
     * @return array{0:string,1:array<string,string>}
     */
    public static function quickSearchWhere(string $q): array
    {
        $esc = static fn(string $v): string => addcslashes($v, '%_\\');
        $digits = preg_replace('/\D+/', '', $q);
        if ($digits !== '' && $digits === str_replace(' ', '', $q)) {
            $p = $esc($digits) . '%';
            return ['(sp.student_number LIKE :d1 OR u.tc_no LIKE :d2 OR u.phone LIKE :d3 OR u.phone LIKE :d4)', [
                ':d1' => $p, ':d2' => $p, ':d3' => $p, ':d4' => '%' . $esc(Phone::searchDigits($digits) ?: $digits) . '%',
            ]];
        }
        $parts = [];
        $binds = [];
        foreach (array_slice(explode(' ', $q), 0, 4) as $i => $word) {
            if ($word === '') {
                continue;
            }
            $w   = $esc($word);
            $ors = [];
            $n   = 0;
            foreach (['', ' COLLATE utf8mb4_turkish_ci'] as $coll) {
                foreach (['u.first_name', 'u.last_name'] as $col) {
                    foreach ([$w . '%', '% ' . $w . '%'] as $pattern) {
                        $key = ":w{$i}_{$n}";
                        $ors[] = "{$col} LIKE {$key}{$coll}";
                        $binds[$key] = $pattern;
                        $n++;
                    }
                }
            }
            $parts[] = '(' . implode(' OR ', $ors) . ')';
        }
        if ($parts === []) {
            return ['1 = 0', []];
        }
        return ['(' . implode(' AND ', $parts) . ')', $binds];
    }

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'rehberlik', 'ogretmen']);
        Auth::requirePermission('students_read');
        $db = Database::getInstance()->getConnection();

        $search       = trim($this->query('ara', ''));
        $classId      = (int) $this->query('sinif', 0);
        $status       = $this->query('durum', 'active');
        if ($status === 'inactive') {
            $status = 'passive';
        }
        if (!in_array($status, ['active', 'passive', 'suspended', 'all'], true)) {
            $status = 'active';
        }
        // ?donem=<id> → o dönem, ?donem=0 → tüm dönemler, parametre yoksa → sidebar'da seçili dönem
        $filterTermId = array_key_exists('donem', $_GET)
            ? max(0, (int) $_GET['donem'])
            : (int) TermController::activeTermId();
        $pag          = $this->paginate(20);

        $terms = TermController::allTerms();

        $where  = ["u.role_id = " . Roles::student() . ""];
        $binds  = [];
        // Dönem filtresi: öğrencinin O dönemdeki kaydı (varsa aktif olan, yoksa en yeni) ile eşleştirilir
        // ve zorunlu kılınır; böylece o dönemde kaydı olmayan öğrenci listelenmez.
        // Aşama 4: satır başına alt sorgu yerine dönemin kayıtları bir kez gruplanıp tek JOIN ile bağlanır
        // (aktif kayıt varsa en yeni aktif, yoksa en yeni kayıt — eski ORDER BY (left_at IS NULL) DESC, id DESC ile aynı).
        if ($filterTermId) {
            $enrollJoin = "JOIN (
                    SELECT student_id,
                           COALESCE(MAX(CASE WHEN left_at IS NULL THEN id END), MAX(id)) AS pick_id
                    FROM class_enrollments
                    WHERE term_id = :term_id
                    GROUP BY student_id
                ) tpick ON tpick.student_id = u.id
                JOIN class_enrollments ce ON ce.id = tpick.pick_id";
            $binds[':term_id'] = $filterTermId;
        } else {
            $enrollJoin = "LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL";
        }

        if ($status !== 'all') {
            if ($status === 'passive') {
                $where[] = "u.status IN ('passive', 'inactive')";
            } else {
                $where[] = "u.status = :status";
                $binds[':status'] = $status;
            }
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            if (ctype_digit($search)) {
                // Yalnızca rakam: ad/soyad karşılaştırması gereksiz (TC, telefon, öğrenci no yeterli)
                $where[] = "(u.tc_no LIKE :s1 OR u.phone LIKE :s2 OR sp.student_number LIKE :s3)";
                $pLike   = '%' . addcslashes(Phone::searchDigits($search) ?: $search, '\\%_') . '%';
                $binds += [':s1' => $like, ':s2' => $pLike, ':s3' => $like];
            } else {
                $where[] = "(u.first_name LIKE :s1 OR u.last_name LIKE :s2
                             OR u.tc_no LIKE :s3 OR u.phone LIKE :s4
                             OR sp.student_number LIKE :s5)";
                $binds += [':s1' => $like, ':s2' => $like, ':s3' => $like, ':s4' => $like, ':s5' => $like];
            }
        }
        if ($classId > 0) {
            $where[] = "ce.class_id = :cid";
            $binds[':cid'] = $classId;
        }
        // Öğretmen yalnız dersine girdiği şubelerin / danışmanı olduğu öğrencileri görür (v65)
        $teacherScoped = TeacherScope::applies();
        if ($teacherScoped) {
            [$tsSql, $tsBinds] = TeacherScope::studentCondition($db, 'u.id', (int) Auth::id());
            $where[] = $tsSql;
            $binds  += $tsBinds;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $countSql = "SELECT COUNT(DISTINCT u.id)
                     FROM users u
                     LEFT JOIN student_profiles sp ON sp.user_id = u.id
                     $enrollJoin
                     $whereStr";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT u.id, u.first_name, u.last_name, u.tc_no, u.phone, u.status,
                       sp.student_number, sp.school_grade, sp.school_name, sp.sube,
                       sp.birth_date, sp.photo_path, sp.anne_tlf, sp.baba_tlf,
                       c.name AS class_name
                FROM users u
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                $enrollJoin
                LEFT JOIN classes c ON c.id = ce.class_id
                $whereStr
                GROUP BY u.id
                ORDER BY u.created_at DESC
                LIMIT :limit OFFSET :offset";
        $stmt = $db->prepare($sql);
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $students = $stmt->fetchAll();

        // Sayfadaki öğrencilerin veli bilgilerini tek sorguda çek
        $guardiansByStudent = [];
        if (!empty($students)) {
            $studentIds   = array_map(static fn($r) => (int) $r['id'], $students);
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $gStmt = $db->prepare("
                SELECT sgl.student_id, u.first_name, u.last_name, u.phone,
                       sgl.relationship, sgl.is_primary
                FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id IN ($placeholders)
                ORDER BY sgl.is_primary DESC, sgl.id ASC
            ");
            $gStmt->execute($studentIds);
            foreach ($gStmt->fetchAll() as $gRow) {
                $guardiansByStudent[(int) $gRow['student_id']][] = $gRow;
            }
        }

        $classes    = $teacherScoped
            ? TeacherScope::classes($db, (int) Auth::id())
            : TermIsolation::classOptions($db, TermController::activeTermId(), TermController::academicYear());
        $totalPages = (int) ceil($total / $pag['limit']);

        $modalErrors  = $_SESSION['form_errors'] ?? [];
        $modalOld     = $_SESSION['form_old']    ?? [];
        $openNewModal = !empty($_GET['yeni']) || !empty($modalErrors);
        unset($_SESSION['form_errors'], $_SESSION['form_old']);

        StudentDefinitions::ensureSchema($db);
        $studentDefs = StudentDefinitions::grouped($db, true);
        $teachers    = StudentDefinitions::teachers($db);

        $this->view('students/index', [
            'page_title'         => 'Öğrenciler',
            'students'           => $students,
            'guardiansByStudent' => $guardiansByStudent,
            'classes'            => $classes,
            'formClasses'        => TermIsolation::classFormOptions($db, TermController::allTerms()),
            'terms'              => $terms,
            'studentDefs'        => $studentDefs,
            'parentNamesReady'   => StudentContract::ready($db),
            'teachers'           => $teachers,
            'activeTermId'       => TermController::activeTermId(),
            'total'              => $total,
            'totalPages'         => $totalPages,
            'page'               => $pag['page'],
            'search'             => $search,
            'classId'            => $classId,
            'status'             => $status,
            'filterTermId'       => $filterTermId,
            'canCreate'          => Auth::can('students_create'),
            'canUpdate'          => Auth::can('students_update'),
            'canImport'          => Auth::roleGate(['admin', 'yonetici']) && Auth::can('students_import'),
            'canExport'          => Auth::roleGate(['admin', 'yonetici']) && Auth::can('students_export'),
            'modalErrors'        => $modalErrors,
            'modalOld'           => $modalOld,
            'openNewModal'       => $openNewModal,
        ]);
    }

    // ----------------------------------------------------------------
    // OLUŞTURMA FORMU (pencere moduna yönlendirir)
    // ----------------------------------------------------------------

    public function create(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_create');
        $this->redirect('/panel/ogrenciler?yeni=1');
    }

    // ----------------------------------------------------------------
    // KAYIT (STORE)
    // ----------------------------------------------------------------

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $this->createStudentFromPost();
    }

    /**
     * Bursluluk «Kesin Kayda Aktar» (v66): aynı Yeni Öğrenci formu, aynı doğrulama ve kayıt.
     * Yetki (bursluluk_convert), CSRF ve çift gönderim denetimi çağıran BurslulukController'dadır.
     *
     * @param array{error_redirect?:string, after_commit?:callable, success_url?:callable, source?:string} $opt
     */
    public function storeFromBursluluk(array $opt): void
    {
        $this->createStudentFromPost($opt + ['source' => 'bursluluk']);
    }

    /**
     * Ön Kayıt «Resmi Kayıt Aç»: aynı form, aynı doğrulama ve kayıt. Yetki (on_kayit_convert), CSRF ve çift
     * gönderim denetimi çağıran OnKayitController'dadır.
     *
     * @param array{error_redirect?:string, photo_source?:?string, before_commit?:callable, after_commit?:callable, success_url?:callable} $opt
     */
    public function storeFromOnKayit(array $opt): void
    {
        // Şema eksikse DDL burada çalışsın: transaction içinde çalışırsa MySQL kaydı yarıda kesinleştirir
        StudentDefinitions::ensureSchema(Database::getInstance()->getConnection());
        $this->createStudentFromPost($opt + ['source' => 'on_kayit']);
    }

    /**
     * Yeni öğrenci kaydının ortak gövdesi (form POST'u).
     * $opt: error_redirect (hata dönüşü, AJAX dışı), after_commit fn(int $userId, string $studentNo, \PDO $db),
     * success_url fn(int $userId): string (tam adres, APP_BASE dahil), source (geçmiş kaydı kaynağı),
     * before_commit fn(int $userId, string $studentNo, \PDO $db) (aynı transaction; hata kaydı geri alır, DomainException
     * mesajı kullanıcıya gösterilir), photo_source (yeni fotoğraf seçilmediyse kopyalanacak dosyanın tam yolu).
     */
    private function createStudentFromPost(array $opt = []): void
    {
        $errorRedirect = (string) ($opt['error_redirect'] ?? '/panel/ogrenciler?yeni=1');
        $db     = Database::getInstance()->getConnection();
        $errors = [];

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name']  ?? '');
        $phone     = Phone::clean(trim($_POST['phone'] ?? ''));
        $tcNo      = trim($_POST['tc_no'] ?? '');
        $birthDate = trim($_POST['birth_date'] ?? '');

        if (!$firstName)  $errors['first_name'] = 'Ad zorunludur.';
        if (!$lastName)   $errors['last_name']  = 'Soyad zorunludur.';
        if (!$phone)      $errors['phone']      = 'Telefon zorunludur.';
        if (!$tcNo)       $errors['tc_no']      = 'TC Kimlik No zorunludur.';
        if (!$birthDate)  $errors['birth_date'] = 'Doğum tarihi zorunludur.';

        if ($tcNo && !preg_match('/^\d{11}$/', $tcNo)) {
            $errors['tc_no'] = 'TC Kimlik No 11 haneli olmalıdır.';
        }

        if ($tcNo && empty($errors['tc_no'])) {
            $dup = $db->prepare("SELECT id FROM users WHERE tc_no = ? LIMIT 1");
            $dup->execute([$tcNo]);
            if ($dup->fetch()) {
                $errors['tc_no'] = 'Bu TC kimlik numarası zaten kayıtlı.';
            }
        }

        $photoPath = null;
        $ftype = null;
        if (!empty($_FILES['photo']['tmp_name'])) {
            $allowed = ['image/jpeg', 'image/png', 'image/webp'];
            $finfo   = new \finfo(FILEINFO_MIME_TYPE);
            $ftype   = $finfo->file($_FILES['photo']['tmp_name']);
            $fsize   = $_FILES['photo']['size'] ?? 0;
            if (!in_array($ftype, $allowed, true)) {
                $errors['photo'] = 'Sadece JPG, PNG veya WebP yüklenebilir.';
            } elseif ($fsize > 2 * 1024 * 1024) {
                $errors['photo'] = 'Fotoğraf 2MB\'dan büyük olamaz.';
            }
        }

        if ($phone && empty($errors['phone'])) {
            $dup = $db->prepare("SELECT id FROM users WHERE phone IN (?, ?) LIMIT 1");
            $dup->execute(Phone::eqParams($phone));
            if ($dup->fetch()) {
                $errors['phone'] = 'Bu telefon numarası zaten kayıtlı.';
            }
        }

        // İl / İlçe yalnız sabit listeden (v44, core/IlIlce.php)
        $errors += IlIlce::validate((string) ($_POST['city'] ?? ''), (string) ($_POST['district'] ?? ''));

        // Veli TC (v68, isteğe bağlı; sözleşme çıktısı için)
        $errors += $this->guardianTcErrors($db, $tcNo);

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
               || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

        if ($errors) {
            if ($isAjax) {
                $this->json(['success' => false, 'errors' => $errors], 422);
            }
            $_SESSION['form_errors'] = $errors;
            $_SESSION['form_old']    = $_POST;
            $this->redirect($errorRedirect);
        }

        $db->beginTransaction();
        try {
            $username = $tcNo;
            // v63: tahmin edilebilir şifre yok; giriş bilgisi öğrenci kartında «Şifre paylaş» ile verilir
            $passHash = AccountPassword::unknownHash();

            if (!empty($_FILES['photo']['tmp_name']) && empty($errors['photo']) && $ftype) {
                $ext = match($ftype) {
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                    default      => 'jpg',
                };
                $uploadDir = APP_ROOT . '/uploads/students';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $fileName  = 'stu_' . time() . '_' . random_int(1000, 9999) . '.' . $ext;
                move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . '/' . $fileName);
                $photoPath = 'uploads/students/' . $fileName;
            } elseif (is_file((string) ($opt['photo_source'] ?? ''))) {
                $uploadDir = APP_ROOT . '/uploads/students';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $fileName  = 'stu_' . time() . '_' . random_int(1000, 9999) . '.' . pathinfo((string) $opt['photo_source'], PATHINFO_EXTENSION);
                if (copy((string) $opt['photo_source'], $uploadDir . '/' . $fileName)) {
                    $photoPath = 'uploads/students/' . $fileName;
                }
            }

            $stmt = $db->prepare("
                INSERT INTO users (role_id, tc_no, username, first_name, last_name, email, phone,
                                   password_hash, status, must_change_password, created_at)
                VALUES (" . Roles::student() . ", :tc, :uname, :fn, :ln, :email, :phone, :pass, 'active', 1, NOW())
            ");
            $stmt->execute([
                ':tc'    => $tcNo,
                ':uname' => $username,
                ':fn'    => $firstName,
                ':ln'    => $lastName,
                ':email' => trim($_POST['email'] ?? '') ?: null,
                ':phone' => $phone,
                ':pass'  => $passHash,
            ]);
            $userId = (int) $db->lastInsertId();

            $studentNo = $this->generateStudentNo($db);

            StudentDefinitions::ensureSchema($db);
            $stmt = $db->prepare("
                INSERT INTO student_profiles
                    (user_id, student_number, school_name, school_grade, sube, birth_date,
                     gender, photo_path, address, city, district, blood_type, health_notes, notes,
                     anne_tlf, baba_tlf)
                VALUES
                    (:uid, :sno, :school, :grade, :sube, :bdate,
                     :gender, :photo, :addr, :city, :dist, :blood, :health, :notes,
                     :anne_tlf, :baba_tlf)
            ");
            $stmt->execute([
                ':uid'      => $userId,
                ':sno'      => $studentNo,
                ':school'   => trim($_POST['school_name']  ?? '') ?: null,
                ':grade'    => trim($_POST['school_grade'] ?? '') ?: null,
                ':sube'     => trim($_POST['sube']         ?? '') ?: null,
                ':bdate'    => $birthDate ?: null,
                ':gender'   => trim($_POST['gender']       ?? '') ?: null,
                ':photo'    => $photoPath,
                ':addr'     => trim($_POST['address']      ?? '') ?: null,
                ':city'     => trim($_POST['city']         ?? '') ?: null,
                ':dist'     => trim($_POST['district']     ?? '') ?: null,
                ':blood'    => trim($_POST['blood_type']   ?? '') ?: null,
                ':health'   => trim($_POST['health_notes'] ?? '') ?: null,
                ':notes'    => trim($_POST['notes']        ?? '') ?: null,
                ':anne_tlf' => Phone::clean(trim($_POST['anne_tlf'] ?? '')) ?: null,
                ':baba_tlf' => Phone::clean(trim($_POST['baba_tlf'] ?? '')) ?: null,
            ]);
            $this->saveExtraProfileFields($db, $userId);

            $classId = (int) ($_POST['class_id'] ?? 0);
            $termId  = (int) ($_POST['term_id']  ?? 0);
            if (!$termId) {
                $termId = TermController::findTermByDate();
            }
            if ($classId > 0 && ($termProblem = TermIsolation::classTermProblem($db, $classId, (int) $termId)) !== null) {
                throw new \DomainException($termProblem);
            }
            if ($classId > 0) {
                $db->prepare("
                    INSERT INTO class_enrollments (student_id, class_id, term_id, enrolled_at)
                    VALUES (?, ?, ?, NOW())
                ")->execute([$userId, $classId, $termId ?: null]);
            } elseif ($termId) {
                $db->prepare("
                    INSERT INTO class_enrollments (student_id, class_id, term_id, enrolled_at)
                    VALUES (?, NULL, ?, NOW())
                ")->execute([$userId, $termId]);
            }

            $this->handleGuardians($db, $userId, false);

            if (isset($opt['before_commit']) && is_callable($opt['before_commit'])) {
                ($opt['before_commit'])($userId, $studentNo, $db);
            }
            $db->commit();
            StudentHistory::logCreate($userId, StudentHistory::snapshot($db, $userId), (string) ($opt['source'] ?? 'form'));
            $successMsg = "Öğrenci $firstName $lastName başarıyla eklendi. (No: $studentNo)";
            if (isset($opt['after_commit']) && is_callable($opt['after_commit'])) {
                // Öğrenci kaydı tamamlandı; sonraki adımın hatası kaydı geri almaz, yalnız uyarı olur
                try {
                    $note = ($opt['after_commit'])($userId, $studentNo, $db);
                    if (is_string($note) && $note !== '') {
                        $successMsg .= ' ' . $note;
                    }
                } catch (\Throwable $e) {
                    error_log('[StudentController after_commit] ' . get_class($e) . ': ' . $e->getMessage());
                    $successMsg .= ($opt['source'] ?? '') === 'on_kayit'
                        ? ' Ancak ön kayıt adımı tamamlanamadı; Ön Kayıt ekranından kontrol edin.'
                        : ' Ancak bursluluk kaydı işaretlenemedi; bursluluk ekranından kontrol edin.';
                }
            }
            $this->flash('success', $successMsg);
            $baseUrl = defined('APP_BASE') ? APP_BASE : '';
            $target  = isset($opt['success_url']) && is_callable($opt['success_url'])
                ? (string) ($opt['success_url'])($userId)
                : $baseUrl . '/panel/ogrenci/' . $userId;
            if ($isAjax) {
                $this->json([
                    'success'  => true,
                    'id'       => $userId,
                    'message'  => $successMsg,
                    'redirect' => $target,
                ]);
            }
            header('Location: ' . $target, true, 302);
            exit;

        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
                if ($photoPath !== null) {
                    @unlink(APP_ROOT . '/' . $photoPath);
                }
            }
            $detail = match (true) {
                $e instanceof \DomainException => $e->getMessage(),
                ($opt['source'] ?? '') === 'on_kayit' && $e instanceof \PDOException && (string) $e->getCode() === '23000'
                    => 'Kayıt açılamadı: TC, telefon ya da veli telefonu başka bir hesapta kullanılıyor.' . $this->errorDetail($e, 'createStudentFromPost'),
                ($opt['source'] ?? '') === 'on_kayit' || !$e instanceof \Exception
                    => 'Kayıt açılamadı.' . $this->errorDetail($e, 'createStudentFromPost'),
                default => 'Kayıt sırasında hata oluştu: ' . $e->getMessage(),
            };
            if ($isAjax) {
                $this->json(['success' => false, 'errors' => ['general' => $detail]], $e instanceof \DomainException ? 409 : 500);
            }
            $_SESSION['form_errors'] = ['general' => $detail];
            $_SESSION['form_old']    = $_POST;
            $this->redirect($errorRedirect);
        }
    }

    // ----------------------------------------------------------------
    // PROFİL GÖRÜNÜMÜ (SHOW)
    // ----------------------------------------------------------------

    /** Öğrenci kartını açabilen roller (finans rolleri yalnızca Finans/Sözleşme sekmelerini görür). */
    private const CARD_ROLES    = ['admin', 'yonetici', 'rehberlik', 'ogretmen', 'muhasebe', 'kurucu'];
    private const FINANCE_ROLES = ['admin', 'yonetici', 'muhasebe', 'kurucu'];

    public function show(array $params = []): void
    {
        Auth::requireRole(self::CARD_ROLES);
        $id  = (int) ($params['id'] ?? 0);
        $tab = is_string($this->query('sekme', 'genel')) ? $this->query('sekme', 'genel') : 'genel';

        // Finans ve Sözleşme kendi adreslerinde (masaüstünde finans PIN'i bu adreslere bağlı)
        if ($tab === 'finans' || $tab === 'sozlesme') {
            $this->redirect('/panel/ogrenci/' . $id . '/' . $tab);
        }
        if (!Auth::can('students_read')) {
            if ($this->canSeeFinance()) {
                $this->redirect('/panel/ogrenci/' . $id . '/finans');
            }
            Auth::requirePermission('students_read');
        }

        $db = Database::getInstance()->getConnection();
        // Öğretmen başka şubedeki öğrencinin kartını açamaz (v65)
        if (TeacherScope::applies() && !TeacherScope::canSeeStudent($db, (int) Auth::id(), $id)) {
            $this->redirect('/panel/yetkisiz');
        }
        $student = $this->fetchStudentFull($db, $id);
        if (!$student) {
            $this->redirect('/panel/ogrenciler');
        }

        if (!in_array($tab, ['devamsizlik', 'program', 'odevler', 'sinavlar', 'rehberlik', 'mesajlar'], true)) {
            $tab = 'genel';
        }
        // v82: kartta gösterilmeyen sekme adres yazılarak da açılamaz (muhasebe/kurucu rehberlik notunu görüyordu)
        if (!isset($this->cardTabs()[$tab])) {
            $this->redirect($this->canSeeFinance() ? '/panel/ogrenci/' . $id . '/finans' : '/panel/yetkisiz');
        }

        $tabData = match ($tab) {
            'devamsizlik' => $this->fetchAttendance($db, $id),
            'program'     => $this->fetchSchedule($db, $id),
            'odevler'     => $this->fetchAssignments($db, $id),
            'sinavlar'    => $this->fetchExamResults($db, $id),
            'rehberlik'   => $this->fetchGuidanceNotes($db, $id),
            'mesajlar'    => ['messages' => SmsBatches::forStudent($db, $id), 'canSendSms' => Auth::can('sms_send')],
            default       => $this->fetchGeneralData($db, $id),
        };

        $this->view('students/show', array_merge([
            'page_title' => $student['first_name'] . ' ' . $student['last_name'],
            'student'    => $student,
            'tab'        => $tab,
            'canUpdate'  => $this->canEditStudents(),
            'cardTabs'   => $this->cardTabs(),
            'canSharePass' => $tab === 'genel' && self::canSharePassword(),
        ], $tabData, $this->editWindow($db, $id, $student, $tab)));
    }

    /**
     * Öğrenci kartında «Şifre paylaş» düğmeleri (v63): öğrenci ve veli hesapları rastgele şifreyle
     * açıldığı için giriş bilgisi buradan verilir. Uç `POST /panel/kullanici/{id}/sifre-paylas`
     * (`TeacherController@sharePassword`) aynı kuralları sunucuda yeniden denetler.
     */
    public static function canSharePassword(): bool
    {
        if (!Auth::can('teachers_password_share')) {
            return false;
        }
        $user = Auth::user() ?? [];
        $family = TeacherAccounts::roleFamily(
            (string) (Auth::role() ?? ''),
            $user['base_role'] ?? ($_SESSION['auth']['base_role'] ?? null)
        );
        return $family === 'admin' || in_array($family, Auth::STAFF_FAMILIES, true);
    }

    /** GET /panel/ogrenci/{id}/finans — Finans sekmesi (v2: anlaşılan fiyat + peşinat/taksit planı) */
    public function finance(array $params = []): void
    {
        $this->financeTab($params, 'finans');
    }

    /** GET /panel/ogrenci/{id}/sozlesme — Sözleşme sekmesi (imzalı sözleşme yükleme) */
    public function contract(array $params = []): void
    {
        $this->financeTab($params, 'sozlesme');
    }

    /**
     * POST /panel/ogrenci/{id}/sozlesme/kaynak — Kaynak Bedeli (v69, kullanıcı kararı: Ücret = Kaynak + Kurs).
     * Bu dönemin v2 sözleşmesine yazılır; Ücret ve taksit planı değişmez. Boş bırakılırsa kayıt silinir
     * (varsa bursluluk YAYIN Ücreti önerisi yeniden geçerli olur).
     */
    public function saveKaynak(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        if (!Auth::can('finance_create') && !Auth::can('finance_update')) {
            Auth::requirePermission('finance_update');
        }
        CSRF::verifyOrFail();
        $id   = (int) ($params['id'] ?? 0);
        $back = '/panel/ogrenci/' . $id . '/sozlesme';
        $db   = Database::getInstance()->getConnection();
        $this->requireStudent($db, $id);

        if (!FinanceV2::ready($db) || !StudentContract::kaynakReady($db)) {
            $this->flash('error', 'Kaynak Bedeli için Süper Admin › Migrasyon Merkezi\'nde «Öğrenci Kayıt Sözleşmesi» kartı çalıştırılmalı.');
            $this->redirect($back);
        }
        $termId   = TermController::activeTermId();
        $contract = $termId ? FinanceV2::contractFor($db, $id, $termId) : null;
        if (!$contract || (float) ($contract['agreed_amount'] ?? 0) <= 0) {
            $this->flash('error', 'Önce Finans sekmesinde bu dönemin Ücret\'ini girin.');
            $this->redirect($back);
        }
        if (($contract['plan_status'] ?? '') === 'kapali') {
            $this->flash('error', 'Kaydı kapatılmış sözleşmede Kaynak Bedeli değiştirilemez.');
            $this->redirect($back);
        }

        $raw = trim((string) ($_POST['kaynak_bedeli'] ?? ''));
        $new = $raw === '' ? null : FinanceV2::parseLira($raw);
        $fee = (float) $contract['agreed_amount'];
        if ($new !== null && ($new < 0 || $new > $fee)) {
            $this->flash('error', 'Kaynak Bedeli 0 ile Ücret (' . FinanceV2::money($fee) . ') arasında olmalı.');
            $this->redirect($back);
        }
        if ($new !== null && $new + (float) ($contract['yaz_bedeli'] ?? 0) > $fee) {
            $this->flash('error', 'Kaynak Bedeli + Yaz Kursu, Ücret\'ten büyük olamaz.');
            $this->redirect($back);
        }
        $old = $contract['kaynak_bedeli'] ?? null;
        $db->prepare("UPDATE contracts SET kaynak_bedeli = ? WHERE id = ?")->execute([$new, (int) $contract['id']]);
        AuditService::log(StudentContract::AUDIT_KAYNAK, 'finance', 'student', $id,
            ['kaynak_bedeli' => $old !== null ? (float) $old : null],
            ['kaynak_bedeli' => $new, 'contract_id' => (int) $contract['id']]
        );
        $this->flash('success', $new === null
            ? 'Kaynak Bedeli kaydı silindi.'
            : 'Kaynak Bedeli kaydedildi: ' . FinanceV2::money($new) . ' (Kurs Ücreti ' . FinanceV2::money($fee - $new) . ').');
        $this->redirect($back);
    }

    /**
     * GET /panel/ogrenci/{id}/sozlesme/yazdir — Öğrenci Kayıt Sözleşmesi çıktısı (v68).
     * Kurumun kâğıt sözleşmesi, sistemdeki verilerle dolu, A4 tek sayfa (yerleşim düzensiz sayfa).
     * `?otomatik=1` sayfa açılınca yazdırma penceresini açar.
     */
    public function contractPrint(array $params = []): void
    {
        Auth::requireRole(self::FINANCE_ROLES);
        Auth::requirePermission('finance_read');
        PermissionCatalog::requireNew('finance_contract_print'); // çıktıda TC ve telefon açık (v88)
        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $student = $this->fetchStudentFull($db, $id);
        if (!$student || (int) ($student['role_id'] ?? 0) !== Roles::student()) {
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect(Auth::can('students_read') ? '/panel/ogrenciler' : '/panel');
        }

        $termId   = TermController::activeTermId();
        $termName = null;
        if ($termId) {
            $st = $db->prepare("SELECT name FROM terms WHERE id = ?");
            $st->execute([$termId]);
            $termName = $st->fetchColumn() ?: null;
        }

        $doc = StudentContract::load($db, $id, $student, $termId, $termName);

        AuditService::log(StudentContract::AUDIT_PRINT, 'finance', 'student', $id, null, [
            'term_id' => $termId,
        ]);

        $this->view('print/student_contract', [
            'doc'  => $doc,
            'auto' => (string) $this->query('otomatik', '') === '1',
            'back' => '/panel/ogrenci/' . $id . '/sozlesme',
        ], false);
    }

    private function financeTab(array $params, string $tab): void
    {
        Auth::requireRole(self::FINANCE_ROLES);
        Auth::requirePermission('finance_read');
        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $student = $this->fetchStudentFull($db, $id);
        if (!$student) {
            $this->redirect(Auth::can('students_read') ? '/panel/ogrenciler' : '/panel');
        }

        $data = FinanceV2::ready($db)
            ? $this->fetchFinanceV2($db, $id, $tab)
            : array_merge(['financeV2' => false], $tab === 'finans' ? $this->fetchFinance($db, $id) : []);

        $this->view('students/show', array_merge([
            'page_title' => $student['first_name'] . ' ' . $student['last_name'],
            'student'    => $student,
            'tab'        => $tab,
            'canUpdate'  => $this->canEditStudents(),
            'cardTabs'   => $this->cardTabs(),
        ], $data, $this->editWindow($db, $id, $student, $tab)));
    }

    private function canSeeFinance(): bool
    {
        return Auth::roleGate(self::FINANCE_ROLES) && Auth::can('finance_read');
    }

    /** Kullanıcının görebileceği sekmeler: anahtar => [etiket, adres eki] */
    private function cardTabs(): array
    {
        $tabs = [];
        if (Auth::roleGate(self::CARD_ROLES) && Auth::can('students_read')) {
            $tabs = [
                'genel'       => ['Genel Bilgiler', '?sekme=genel'],
                'devamsizlik' => ['Devamsızlık', '?sekme=devamsizlik'],
                'program'     => ['Ders Programı', '?sekme=program'],
                'odevler'     => ['Ödevler', '?sekme=odevler'],
                'sinavlar'    => ['Sınav Sonuçları', '?sekme=sinavlar'],
                'rehberlik'   => ['Rehberlik', '?sekme=rehberlik'],
            ];
            // Muhasebe ve kurucuda bu sekmeler ayrıca kendi modülünün «Gör» yetkisini ister (v91)
            if (in_array(Auth::family(), ['muhasebe', 'kurucu'], true)) {
                foreach (['devamsizlik' => 'attendance_read', 'program' => 'schedule_read', 'odevler' => 'assignments_read', 'sinavlar' => 'reports_read', 'rehberlik' => 'guidance_read'] as $key => $perm) {
                    if (!Auth::can($perm)) {
                        unset($tabs[$key]);
                    }
                }
            }
        }
        // Telefonda kapatılan bölümün sekmesi de kapanır (v118)
        foreach (['devamsizlik' => 'yoklama', 'program' => 'program', 'odevler' => 'odevler', 'sinavlar' => 'raporlar', 'rehberlik' => 'rehberlik'] as $key => $section) {
            if (MobileAccess::closesSection($section)) {
                unset($tabs[$key]);
            }
        }
        if (isset($tabs['genel']) && Auth::can('sms_read')) {
            $tabs['mesajlar'] = ['Mesajlar', '?sekme=mesajlar'];
        }
        if ($this->canSeeFinance()) {
            $tabs['finans']   = ['Finans', '/finans'];
            $tabs['sozlesme'] = ['Sözleşme', '/sozlesme'];
        }
        if (StudentHistory::canView()) {
            $tabs['gecmis'] = ['İşlem Geçmişi', '/gecmis'];
        }
        return $tabs;
    }

    /** Öğrenciyi düzenleyebilen roller (v37: muhasebe de; yine `students_update` yetkisi gerekir). */
    private const EDIT_ROLES = ['admin', 'yonetici', 'muhasebe'];

    private function canEditStudents(): bool
    {
        return Auth::roleGate(self::EDIT_ROLES) && Auth::can('students_update');
    }

    /** Düzenleme uçlarında hedef gerçekten öğrenci mi (başka kullanıcı hesabı bu formla değiştirilemez). */
    private function requireStudent(\PDO $db, int $id): void
    {
        $st = $db->prepare("SELECT 1 FROM users WHERE id = ? AND role_id = " . Roles::student() . " LIMIT 1");
        $st->execute([$id]);
        if (!$st->fetchColumn()) {
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/ogrenciler');
        }
        // Yetki verilen öğretmen de yalnız kendi öğrencisinde işlem yapar (v91)
        if (TeacherScope::applies() && !TeacherScope::canSeeStudent($db, (int) Auth::id(), $id)) {
            Auth::denyAccess();
        }
    }

    /** GET /panel/ogrenci/{id}/gecmis — İşlem geçmişi (v37): düzenlemeler + finans işlemleri, en yeni üstte. */
    public function history(array $params = []): void
    {
        Auth::requireRole(StudentHistory::VIEW_ROLES);
        if (!StudentHistory::canView()) {
            $this->flash('error', 'İşlem geçmişini görme yetkiniz yok.');
            $this->redirect('/panel/ogrenciler');
        }
        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        $this->requireStudent($db, $id);
        $student = $this->fetchStudentFull($db, $id);
        if (!$student) {
            $this->redirect(Auth::can('students_read') ? '/panel/ogrenciler' : '/panel');
        }

        $this->view('students/show', array_merge([
            'page_title' => $student['first_name'] . ' ' . $student['last_name'],
            'student'    => $student,
            'tab'        => 'gecmis',
            'canUpdate'  => $this->canEditStudents(),
            'cardTabs'   => $this->cardTabs(),
            'history'    => StudentHistory::entries($db, $id),
        ], $this->editWindow($db, $id, $student, 'gecmis')));
    }

    // ----------------------------------------------------------------
    // ÖĞRENCİ KARTI İDARECİ NOTLARI (ekle / düzenle / sil)
    // ----------------------------------------------------------------

    private function isJsonRequest(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    /** @return ?array{id:int,first_name:string,last_name:string} */
    private function findStudentBrief(\PDO $db, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $st = $db->prepare("SELECT id, first_name, last_name FROM users WHERE id = ? AND role_id = " . Roles::student() . " LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row ? [
            'id'         => (int) $row['id'],
            'first_name' => (string) ($row['first_name'] ?? ''),
            'last_name'  => (string) ($row['last_name'] ?? ''),
        ] : null;
    }

    /** POST /panel/ogrenci/{id}/not/ekle — Öğrenci kartında doğrudan idareci notu ekler. */
    public function storeAdminNote(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'kurucu', 'muhasebe']);
        StudentNotes::requireManager();
        Auth::requirePermission('students_update');
        CSRF::verifyOrFail();
        $id = (int) ($params['id'] ?? 0);
        SubmitGuard::once("/panel/ogrenci/{$id}");

        $isAjax = $this->isJsonRequest();
        $db     = Database::getInstance()->getConnection();

        if (!StudentNotes::ready($db)) {
            $msg = 'İdareci notları tablosu henüz kurulmamış (Migrasyon Merkezi › Öğrenci Kartı — İdareci Notları).';
            if ($isAjax) {
                $this->json(['success' => false, 'error' => $msg, 'submit_id' => SubmitGuard::newId()], 422);
            }
            $this->flash('error', $msg);
            $this->redirect("/panel/ogrenci/{$id}");
        }

        $stu = $this->findStudentBrief($db, $id);
        if (!$stu) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Öğrenci bulunamadı.', 'submit_id' => SubmitGuard::newId()], 404);
            }
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/ogrenciler');
        }

        $note = StudentNotes::normalize((string) ($_POST['note'] ?? ''));
        $err  = StudentNotes::validate($note);
        if ($err !== null) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => $err, 'submit_id' => SubmitGuard::newId()], 422);
            }
            $this->flash('error', $err);
            $this->redirect("/panel/ogrenci/{$id}");
        }

        $row = StudentNotes::create($db, $id, $note, (int) Auth::id());
        AuditService::log('STUDENT_ADMIN_NOTE_CREATE', 'students', 'user', $id, null, [
            'note_id' => $row['id'],
            'note'    => $row['note'],
        ]);

        if ($isAjax) {
            $this->json([
                'success'   => true,
                'message'   => 'Not eklendi.',
                'note'      => $row,
                'submit_id' => SubmitGuard::newId(),
            ]);
        }
        $this->flash('success', 'Not eklendi.');
        $this->redirect("/panel/ogrenci/{$id}");
    }

    /** POST /panel/ogrenci/{id}/not/{nid}/guncelle — İdareci notunu düzenler. */
    public function updateAdminNote(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'kurucu', 'muhasebe']);
        StudentNotes::requireManager();
        Auth::requirePermission('students_update');
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $nid    = (int) ($params['nid'] ?? 0);
        $isAjax = $this->isJsonRequest();
        $db     = Database::getInstance()->getConnection();

        if (!StudentNotes::ready($db)) {
            $msg = 'İdareci notları tablosu henüz kurulmamış.';
            if ($isAjax) {
                $this->json(['success' => false, 'error' => $msg], 422);
            }
            $this->flash('error', $msg);
            $this->redirect("/panel/ogrenci/{$id}");
        }

        if (!$this->findStudentBrief($db, $id)) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Öğrenci bulunamadı.'], 404);
            }
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/ogrenciler');
        }

        $note = StudentNotes::normalize((string) ($_POST['note'] ?? ''));
        $err  = StudentNotes::validate($note);
        if ($err !== null) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => $err], 422);
            }
            $this->flash('error', $err);
            $this->redirect("/panel/ogrenci/{$id}");
        }

        $before = StudentNotes::findForStudent($db, $id, $nid);
        if (!$before) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Not bulunamadı.'], 404);
            }
            $this->flash('error', 'Not bulunamadı.');
            $this->redirect("/panel/ogrenci/{$id}");
        }

        if ($before['note'] === $note) {
            if ($isAjax) {
                $this->json(['success' => true, 'message' => 'Değişiklik yapılmadı.', 'note' => $before, 'unchanged' => true]);
            }
            $this->redirect("/panel/ogrenci/{$id}");
        }

        $updated = StudentNotes::update($db, $id, $nid, $note, (int) Auth::id());
        if (!$updated) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Not güncellenemedi.'], 500);
            }
            $this->flash('error', 'Not güncellenemedi.');
            $this->redirect("/panel/ogrenci/{$id}");
        }

        AuditService::log('STUDENT_ADMIN_NOTE_UPDATE', 'students', 'user', $id, [
            'note_id' => $nid,
            'note'    => $before['note'],
        ], [
            'note_id' => $nid,
            'note'    => $updated['note'],
        ]);

        if ($isAjax) {
            $this->json([
                'success' => true,
                'message' => 'Not güncellendi.',
                'note'    => $updated,
            ]);
        }
        $this->flash('success', 'Not güncellendi.');
        $this->redirect("/panel/ogrenci/{$id}");
    }

    /** POST /panel/ogrenci/{id}/not/{nid}/sil — İdareci notunu Çöp Kutusu'na taşıyarak siler. */
    public function deleteAdminNote(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'kurucu', 'muhasebe']);
        StudentNotes::requireManager();
        Auth::requirePermission('students_update'); // kullanıcı kararı: not ekleyip düzenleyebilen herkes silebilir
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $nid    = (int) ($params['nid'] ?? 0);
        $isAjax = $this->isJsonRequest();
        $db     = Database::getInstance()->getConnection();

        if (!StudentNotes::ready($db)) {
            $msg = 'İdareci notları tablosu henüz kurulmamış.';
            if ($isAjax) {
                $this->json(['success' => false, 'error' => $msg], 422);
            }
            $this->flash('error', $msg);
            $this->redirect("/panel/ogrenci/{$id}");
        }

        $stu = $this->findStudentBrief($db, $id);
        if (!$stu) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Öğrenci bulunamadı.'], 404);
            }
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/ogrenciler');
        }

        $studentName = trim($stu['first_name'] . ' ' . $stu['last_name']);
        $deleted     = StudentNotes::delete($db, $id, $nid, $studentName, (int) Auth::id());
        if (!$deleted) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Not bulunamadı.'], 404);
            }
            $this->flash('error', 'Not bulunamadı.');
            $this->redirect("/panel/ogrenci/{$id}");
        }

        AuditService::log('STUDENT_ADMIN_NOTE_DELETE', 'students', 'user', $id, [
            'note_id' => $nid,
            'note'    => $deleted['note'],
        ], null);

        if ($isAjax) {
            $this->json([
                'success'    => true,
                'message'    => 'Not silindi.',
                'deleted_id' => $nid,
            ]);
        }
        $this->flash('success', 'Not silindi.');
        $this->redirect("/panel/ogrenci/{$id}");
    }

    /** Finans v2 verisi: bu dönemin ücret planı, satırlar, özet, geçmiş, dosyalar. */
    private function fetchFinanceV2(\PDO $db, int $id, string $tab): array
    {
        $termId   = TermController::activeTermId();
        $termName = null;
        if ($termId) {
            $st = $db->prepare("SELECT name FROM terms WHERE id = ?");
            $st->execute([$termId]);
            $termName = $st->fetchColumn() ?: null;
        }
        $contract = FinanceV2::contractFor($db, $id, $termId);
        $closed   = $contract && ($contract['plan_status'] ?? '') === 'kapali';
        $rows     = $contract ? FinanceV2::rowsFor($db, (int) $contract['id'], $closed) : [];
        $staff    = Auth::roleGate(['admin', 'yonetici', 'muhasebe']);

        // Ödemeler (5b): şema hazırsa
        $pay = ['ready' => false];
        if ($tab === 'finans' && FinancePayments::ready($db)) {
            $pay = [
                'ready'    => true,
                'ledger'   => $contract ? FinancePayments::ledger(
                    FinancePayments::paymentsFor($db, (int) $contract['id']),
                    FinancePayments::refundsFor($db, (int) $contract['id']),
                    FinancePayments::totals($db, (int) $contract['id'])['credit']
                ) : [],
                'totals'   => $contract ? FinancePayments::totals($db, (int) $contract['id']) : null,
                'open'     => $contract && !$closed ? FinancePayments::openRows($db, (int) $contract['id']) : [],
                'methods'  => FinanceV2::paymentMethods($db, true),
                'accounts' => FinanceV2::cashAccounts($db, true),
                'party'    => FinancePayments::party($db, $id, $contract),
                'refundable' => $contract ? FinancePayments::refundable($db, (int) $contract['id']) : 0,
            ];
        }

        // v116: ücret kalemleri (okul sınıfına tanımlı değerler + bursluluk YAYIN önerisi)
        $fees = null;
        if ($tab === 'finans' && GradeFees::ready($db)) {
            $st = $db->prepare("SELECT school_grade FROM student_profiles WHERE user_id = ?");
            $st->execute([$id]);
            $fees = [
                'def'  => GradeFees::forGrade($db, (string) $st->fetchColumn()),
                'burs' => ($b = StudentContract::bursKaynak($db, $id)) !== null ? (int) round($b) : null,
            ];
        }

        return [
            'financeV2'      => true,
            'fin'            => [
                'fees'        => $fees,
                'termId'      => $termId,
                'termName'    => $termName,
                'contract'    => $contract,
                'rows'        => $rows,
                'summary'     => FinanceV2::summary($contract, $rows),
                'history'     => $contract ? FinanceV2::priceHistory($db, (int) $contract['id']) : [],
                'legacyCount' => FinanceV2::legacyContractCount($db, $id),
                'kaynakReady' => $tab === 'sozlesme' && StudentContract::kaynakReady($db),
                // v68: Sözleşme sekmesi = doldurulmuş kayıt sözleşmesi (imzalı belge yükleme kartı kaldırıldı)
                'contractDoc' => $tab === 'sozlesme'
                    ? StudentContract::load($db, $id, $this->fetchStudentFull($db, $id) ?: [], $termId, $termName, $contract, $rows)
                    : null,
                'can'         => [
                    'create'     => Auth::roleGate(['admin', 'yonetici', 'muhasebe']) && Auth::can('finance_create'),
                    'update'     => Auth::roleGate(['admin', 'yonetici', 'muhasebe']) && Auth::can('finance_update'),
                    'price_edit' => $staff && Auth::can('finance_price_edit'),
                    'pay'        => $staff && Auth::can('finance_create'),
                    'void'       => $staff && Auth::can('finance_payment_void'),
                    'refund'     => $staff && Auth::can('finance_refund'),
                    'close'      => $staff && Auth::can('finance_close'),
                    'print'      => Auth::can('finance_receipt'),
                ],
                'closed'      => $closed,
                'pay'         => $pay,
            ],
        ];
    }

    // ----------------------------------------------------------------
    // DÜZENLEME FORMU
    // ----------------------------------------------------------------

    public function edit(array $params = []): void
    {
        Auth::requireRole(self::EDIT_ROLES);
        Auth::requirePermission('students_update');
        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $this->requireStudent($db, $id);
        $student = $this->fetchStudentFull($db, $id);
        if (!$student) $this->redirect('/panel/ogrenciler');

        $this->view('students/form', array_merge(['page_title' => 'Öğrenci Düzenle'], $this->editFormData($db, $id, $student, true)));
    }

    /**
     * Düzenle formunun verisi (v49): hem ayrı sayfa (/duzenle) hem öğrenci kartındaki «Düzenle» penceresi kullanır.
     * $withErrors: oturumdaki form hatası / eski veri forma konur ve silinir (pencerede yalnız ?duzenle=1 ile).
     */
    private function editFormData(\PDO $db, int $id, array $student, bool $withErrors): array
    {
        StudentDefinitions::ensureSchema($db);
        $hasNoRem = SchemaCache::columnExists($db, 'student_guardian_links', StudentDefinitions::GUARDIAN_COL);
        $noRemSql = $hasNoRem ? ', COALESCE(sgl.no_payment_reminder, 0) AS no_payment_reminder' : ', 0 AS no_payment_reminder';

        // Veliler (prepared statement — SQL injection yok)
        $guardStmt = $db->prepare("
            SELECT u.id AS guardian_id, u.first_name, u.last_name, u.phone, u.tc_no,
                   sgl.relationship, sgl.is_primary{$noRemSql}
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.guardian_id
            WHERE sgl.student_id = ?
            ORDER BY sgl.is_primary DESC, sgl.id ASC
            LIMIT 3
        ");
        $guardStmt->execute([$id]);
        $guardians = $guardStmt->fetchAll();

        // Mevcut aktif şube kaydı: önce çalışılan dönemdeki, yoksa en yeni aktif kayıt
        $workTermId = (int) TermController::activeTermId();
        $enrolledStmt = $db->prepare("
            SELECT class_id, term_id FROM class_enrollments
            WHERE student_id=? AND left_at IS NULL
            ORDER BY (term_id <=> ?) DESC, id DESC LIMIT 1
        ");
        $enrolledStmt->execute([$id, $workTermId ?: null]);
        $enrolledRow = $enrolledStmt->fetch();
        $enrolled    = $enrolledRow && $enrolledRow['class_id'] ? [$enrolledRow['class_id']] : [];
        $formTermId  = $enrolledRow && $enrolledRow['term_id'] ? (int) $enrolledRow['term_id'] : $workTermId;

        $errors = $withErrors ? ($_SESSION['form_errors'] ?? []) : [];
        $old    = $withErrors ? ($_SESSION['form_old'] ?? []) : [];
        if ($withErrors) {
            unset($_SESSION['form_errors'], $_SESSION['form_old']);
        }

        $curAdvisorId = isset($student['advisor_teacher_id']) ? (int) $student['advisor_teacher_id'] : null;

        return [
            'finClose'    => $this->finCloseData($db, $id),
            'student'     => $student,
            'profile'     => $student,
            'classes'     => TermIsolation::classFormOptions($db, TermController::allTerms()),
            'terms'       => TermController::allTerms(),
            'studentDefs' => StudentDefinitions::grouped($db, true),
            'parentNamesReady' => StudentContract::ready($db),
            'teachers'    => StudentDefinitions::teachers($db, $curAdvisorId),
            'termId'      => $formTermId,
            'enrolled'    => $enrolled,
            'guardians'   => $guardians,
            'branches'    => [],
            'errors'      => $errors,
            'old'         => $old,
        ];
    }

    /** Pencere açılan sekmeler (v49): «Düzenle» penceresinden kayıt sonrası / hata halinde aynı sekmeye dönülür. */
    public const EDIT_WINDOW_TABS = ['genel', 'devamsizlik', 'program', 'odevler', 'sinavlar', 'rehberlik', 'mesajlar', 'finans', 'sozlesme', 'gecmis'];

    /** Öğrenci kartında bir sekmenin adresi (ör. genel → /panel/ogrenci/12, finans → /panel/ogrenci/12/finans). */
    public static function cardTabPath(int $id, string $tab, bool $openEdit = false): string
    {
        $path = '/panel/ogrenci/' . $id;
        if (in_array($tab, ['finans', 'sozlesme', 'gecmis'], true)) {
            return $path . '/' . $tab . ($openEdit ? '?duzenle=1' : '');
        }
        if ($tab !== 'genel' && in_array($tab, self::EDIT_WINDOW_TABS, true)) {
            return $path . '?sekme=' . $tab . ($openEdit ? '&duzenle=1' : '');
        }
        return $path . ($openEdit ? '?duzenle=1' : '');
    }

    /**
     * Öğrenci kartı «Düzenle» penceresi (v49): düzenleyebilen kullanıcıya form verisi; yoksa boş dizi.
     * Pencere yalnız ?duzenle=1 ile kendiliğinden açılır (kayıt hatasından dönüşte hatalarla birlikte).
     */
    private function editWindow(\PDO $db, int $id, array $student, string $tab): array
    {
        if (!$this->canEditStudents()) return [];
        $open = (string) $this->query('duzenle', '') === '1';
        try {
            $data = $this->editFormData($db, $id, $student, $open);
        } catch (\Throwable $e) {
            error_log('StudentController editWindow: ' . $e->getMessage());
            return [];
        }
        $data['inWindow']  = true;
        $data['windowTab'] = in_array($tab, self::EDIT_WINDOW_TABS, true) ? $tab : 'genel';
        $data['openNow']   = $open;
        return ['editForm' => $data];
    }

    /**
     * Düzenle formundaki «Kaydı kapat» (v35): bu dönemin açık Finans v2 kaydı varsa ve kullanıcı
     * kaydı kapatabiliyorsa (FinancePaymentController@close ile aynı kapı) pencere verisi; yoksa null.
     */
    private function finCloseData(\PDO $db, int $id): ?array
    {
        try {
            if (!Auth::roleGate(['admin', 'yonetici', 'muhasebe']) || !Auth::can('finance_close')) return null; // uç da finance_close arar
            if (!FinanceV2::ready($db) || !FinancePayments::ready($db)) return null;
            $contract = FinanceV2::contractFor($db, $id, TermController::activeTermId());
            if (!$contract || ($contract['plan_status'] ?? '') === 'kapali') return null;
            return [
                'canRefund'  => Auth::can('finance_refund'),
                'refundable' => FinancePayments::refundable($db, (int) $contract['id']),
                'methods'    => FinanceV2::paymentMethods($db, true),
                'accounts'   => FinanceV2::cashAccounts($db, true),
            ];
        } catch (\Throwable $e) {
            error_log('StudentController finCloseData: ' . $e->getMessage());
            return null;
        }
    }

    // ----------------------------------------------------------------
    // GÜNCELLEME (UPDATE)
    // ----------------------------------------------------------------

    public function update(array $params = []): void
    {
        Auth::requireRole(self::EDIT_ROLES);
        Auth::requirePermission('students_update');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        $this->requireStudent($db, $id);

        // v49: öğrenci kartındaki «Düzenle» penceresinden gelindiyse hata/başarıda aynı sekmeye dönülür
        $winTab   = (string) ($_POST['_pencere'] ?? '');
        $fromWin  = in_array($winTab, self::EDIT_WINDOW_TABS, true);
        $errorUrl = $fromWin ? self::cardTabPath($id, $winTab, true) : '/panel/ogrenci/' . $id . '/duzenle';
        $doneUrl  = $fromWin ? self::cardTabPath($id, $winTab) : '/panel/ogrenci/' . $id;

        $errors    = [];
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name']  ?? '');
        $phone     = Phone::clean(trim($_POST['phone'] ?? ''));
        $tcNo      = trim($_POST['tc_no'] ?? '');
        $birthDate = trim($_POST['birth_date'] ?? '');

        if (!$firstName)  $errors['first_name'] = 'Ad zorunludur.';
        if (!$lastName)   $errors['last_name']  = 'Soyad zorunludur.';
        if (!$phone)      $errors['phone']      = 'Telefon zorunludur.';
        if (!$tcNo)       $errors['tc_no']      = 'TC Kimlik No zorunludur.';
        if (!$birthDate)  $errors['birth_date'] = 'Doğum tarihi zorunludur.';

        if ($tcNo && !preg_match('/^\d{11}$/', $tcNo)) {
            $errors['tc_no'] = 'TC Kimlik No 11 haneli olmalıdır.';
        }

        if ($tcNo && empty($errors['tc_no'])) {
            $dup = $db->prepare("SELECT id FROM users WHERE tc_no = ? AND id != ? LIMIT 1");
            $dup->execute([$tcNo, $id]);
            if ($dup->fetch()) $errors['tc_no'] = 'Bu TC kimlik numarası başka bir kullanıcıya ait.';
        }

        if ($phone && empty($errors['phone'])) {
            $dup = $db->prepare("SELECT id FROM users WHERE phone IN (?, ?) AND id != ? LIMIT 1");
            $dup->execute([...Phone::eqParams($phone), $id]);
            if ($dup->fetch()) $errors['phone'] = 'Bu telefon numarası başka bir kullanıcıya ait.';
        }

        // İl / İlçe yalnız sabit listeden (v44); listede olmayan eski değer değişmeden kalabilir
        $locSt = $db->prepare("SELECT city, district FROM student_profiles WHERE user_id = ? LIMIT 1");
        $locSt->execute([$id]);
        $locOld = $locSt->fetch(\PDO::FETCH_ASSOC) ?: [];
        $errors += IlIlce::validate(
            (string) ($_POST['city'] ?? ''), (string) ($_POST['district'] ?? ''),
            (string) ($locOld['city'] ?? ''), (string) ($locOld['district'] ?? '')
        );

        // Veli TC (v68, isteğe bağlı; sözleşme çıktısı için)
        $errors += $this->guardianTcErrors($db, $tcNo);

        if ($errors) {
            $_SESSION['form_errors'] = $errors;
            $_SESSION['form_old']    = $_POST;
            $this->redirect($errorUrl);
        }

        $before = StudentHistory::snapshot($db, $id);
        $db->beginTransaction();
        try {
            $status = trim((string)($_POST['status'] ?? 'active'));
            if ($status === 'inactive') {
                $status = 'passive';
            }
            if (!in_array($status, ['active', 'passive', 'suspended'], true)) {
                $status = 'active';
            }

            // Kullanıcı güncelle
            $db->prepare("
                UPDATE users
                SET first_name=?, last_name=?, tc_no=?, username=?, phone=?, email=?, status=?
                WHERE id=?
            ")->execute([
                $firstName, $lastName, $tcNo, $tcNo, $phone,
                trim($_POST['email'] ?? '') ?: null,
                $status,
                $id,
            ]);

            // Fotoğraf
            if (!empty($_FILES['photo']['tmp_name'])) {
                $allowed = ['image/jpeg', 'image/png', 'image/webp'];
                $finfo   = new \finfo(FILEINFO_MIME_TYPE);
                $ftype   = $finfo->file($_FILES['photo']['tmp_name']);
                if (in_array($ftype, $allowed, true) && ($_FILES['photo']['size'] ?? 0) <= 2 * 1024 * 1024) {
                    $ext = match($ftype) {
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                        default      => 'jpg',
                    };
                    $uploadDir = APP_ROOT . '/uploads/students';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    $fileName = 'stu_' . time() . '_' . random_int(1000, 9999) . '.' . $ext;
                    move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . '/' . $fileName);
                    $db->prepare("UPDATE student_profiles SET photo_path=? WHERE user_id=?")
                       ->execute(['uploads/students/' . $fileName, $id]);
                }
            }

            // Profil güncelle
            $db->prepare("
                UPDATE student_profiles
                SET school_name=?, school_grade=?, birth_date=?, gender=?,
                    address=?, city=?, district=?, blood_type=?, health_notes=?, notes=?,
                    anne_tlf=?, baba_tlf=?
                WHERE user_id=?
            ")->execute([
                trim($_POST['school_name']  ?? '') ?: null,
                trim($_POST['school_grade'] ?? '') ?: null,
                $birthDate ?: null,
                trim($_POST['gender']       ?? '') ?: null,
                trim($_POST['address']      ?? '') ?: null,
                trim($_POST['city']         ?? '') ?: null,
                trim($_POST['district']     ?? '') ?: null,
                trim($_POST['blood_type']   ?? '') ?: null,
                trim($_POST['health_notes'] ?? '') ?: null,
                trim($_POST['notes']        ?? '') ?: null,
                Phone::clean(trim($_POST['anne_tlf'] ?? '')) ?: null,
                Phone::clean(trim($_POST['baba_tlf'] ?? '')) ?: null,
                $id,
            ]);

            // Okul şubesi (v37: düzenle formunda gönderilmediyse dokunulmaz)
            if (array_key_exists('sube', $_POST)) {
                $db->prepare("UPDATE student_profiles SET sube=? WHERE user_id=?")
                   ->execute([trim((string) $_POST['sube']) ?: null, $id]);
            }

            // Öğrenci tanımları ek alanları (v56: Referans, Kurs Tipi, Danışman Öğretmen, Alan Bölüm Dal)
            StudentDefinitions::ensureSchema($db);
            $this->saveExtraProfileFields($db, $id);

            // Kurum No
            $newStudentNo = trim($_POST['student_number'] ?? '');
            if ($newStudentNo) {
                $dup = $db->prepare("SELECT user_id FROM student_profiles WHERE student_number=? AND user_id!=?");
                $dup->execute([$newStudentNo, $id]);
                if ($dup->fetch()) {
                    throw new \Exception('Bu kurum numarası başka bir öğrenciye ait.');
                }
                $db->prepare("UPDATE student_profiles SET student_number=? WHERE user_id=?")
                   ->execute([$newStudentNo, $id]);
            }

            // Şube / Dönem kaydı
            $classId = (int)($_POST['class_id'] ?? 0);
            $termId  = (int)($_POST['term_id']  ?? 0);
            if (!$termId) $termId = TermController::findTermByDate();

            $this->syncEnrollmentForTerm($db, $id, $classId, $termId);

            // Veliler
            $this->handleGuardians($db, $id, true);

            $db->commit();
            StudentHistory::logUpdate($id, $before, StudentHistory::snapshot($db, $id), 'form');
            $this->flash('success', "Öğrenci $firstName $lastName başarıyla güncellendi.");
            $this->redirect($doneUrl);

        } catch (\Exception $e) {
            $db->rollBack();
            $_SESSION['form_errors'] = ['general' => 'Güncelleme sırasında hata oluştu: ' . $e->getMessage()];
            $_SESSION['form_old']    = $_POST;
            $this->redirect($errorUrl);
        }
    }

    // ----------------------------------------------------------------
    // FOTOĞRAF GÜNCELLE / SİL
    // ----------------------------------------------------------------

    public function updatePhoto(array $params = []): void
    {
        Auth::requireRole(self::EDIT_ROLES);
        Auth::requirePermission('students_update');
        CSRF::verifyOrFail();
        $id = (int)($params['id'] ?? 0);
        $this->requireStudent(Database::getInstance()->getConnection(), $id);

        if (empty($_FILES['photo']['tmp_name'])) {
            $this->flash('error', 'Fotoğraf seçilmedi.');
            $this->redirect('/panel/ogrenci/' . $id);
            return;
        }

        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $ftype   = $finfo->file($_FILES['photo']['tmp_name']);

        if (!in_array($ftype, $allowed, true) || ($_FILES['photo']['size'] ?? 0) > 2 * 1024 * 1024) {
            $this->flash('error', 'Geçersiz dosya (maks. 2MB, JPG/PNG/WebP).');
            $this->redirect('/panel/ogrenci/' . $id);
            return;
        }

        $ext = match($ftype) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg' };
        $uploadDir = APP_ROOT . '/uploads/students';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $fileName = 'stu_' . time() . '_' . random_int(1000, 9999) . '.' . $ext;
        move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . '/' . $fileName);

        $db = Database::getInstance()->getConnection();
        $hadPhoto = StudentHistory::snapshot($db, $id)['photo'] ?? null;
        $db->prepare("UPDATE student_profiles SET photo_path=? WHERE user_id=?")
           ->execute(['uploads/students/' . $fileName, $id]);
        AuditService::log('STUDENT_PHOTO', 'students', 'user', $id, ['photo' => $hadPhoto ? 'var' : null], ['photo' => 'yeni fotoğraf']);

        $this->flash('success', 'Fotoğraf güncellendi.');
        $this->redirect('/panel/ogrenci/' . $id);
    }

    public function deletePhoto(array $params = []): void
    {
        Auth::requireRole(self::EDIT_ROLES);
        Auth::requirePermission('students_update');
        CSRF::verifyOrFail();
        $id = (int)($params['id'] ?? 0);

        $db = Database::getInstance()->getConnection();
        $this->requireStudent($db, $id);
        $hadPhoto = StudentHistory::snapshot($db, $id)['photo'] ?? null;
        $db->prepare("UPDATE student_profiles SET photo_path=NULL WHERE user_id=?")->execute([$id]);
        if ($hadPhoto) {
            AuditService::log('STUDENT_PHOTO', 'students', 'user', $id, ['photo' => 'var'], ['photo' => null]);
        }

        $this->flash('success', 'Fotoğraf kaldırıldı.');
        $this->redirect('/panel/ogrenci/' . $id);
    }

    // ----------------------------------------------------------------
    // VELİ ARAMA (AJAX)
    // ----------------------------------------------------------------

    public function lookupGuardian(array $params = []): void
    {
        Auth::requireRole(self::EDIT_ROLES);
        // Kayıt/düzenleme formunun yardımcısı: yalnız görme yetkisi yetmez (v91)
        if (!Auth::can('students_create') && !Auth::can('students_update')) {
            Auth::requirePermission('students_update');
        }
        header('Content-Type: application/json; charset=utf-8');

        $phone = Phone::clean((string) $this->query('telefon', ''));
        if (strlen($phone) < 10) {
            echo json_encode(['found' => false]);
            exit;
        }

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            "SELECT id, first_name, last_name, phone, tc_no FROM users WHERE phone IN (?, ?) AND role_id = " . Roles::guardian() . " LIMIT 1"
        );
        $stmt->execute(Phone::eqParams($phone));
        $user = $stmt->fetch();

        if ($user) {
            echo json_encode([
                'found'      => true,
                'first_name' => $user['first_name'],
                'last_name'  => $user['last_name'],
                'phone'      => $user['phone'],
                // v68: veli TC yalnız tam TC görebilen kullanıcıya (maskeli değer forma yazılmasın)
                'tc_no'      => Auth::canViewFullTc() ? (string) ($user['tc_no'] ?? '') : '',
            ]);
        } else {
            echo json_encode(['found' => false]);
        }
        exit;
    }

    // ----------------------------------------------------------------
    // TC İLE KAYIT YENİLEME (yeni dönemde kimlik/veli bilgisi baştan yazılmaz)
    // ----------------------------------------------------------------

    /** GET /panel/ogrenci/tc-ara?tc=... — TC ile mevcut öğrenciyi bul (AJAX). */
    public function lookupByTc(array $params = []): void
    {
        Auth::requireRole(self::EDIT_ROLES);
        // Kayıt/düzenleme formunun yardımcısı: yalnız görme yetkisi yetmez (v91)
        if (!Auth::can('students_create') && !Auth::can('students_update')) {
            Auth::requirePermission('students_update');
        }
        header('Content-Type: application/json; charset=utf-8');

        $tc = preg_replace('/\D/', '', (string) $this->query('tc', ''));
        if (strlen($tc) !== 11) {
            echo json_encode(['found' => false]);
            exit;
        }

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.status, sp.school_grade
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.tc_no = ? AND u.role_id = " . Roles::student() . " LIMIT 1
        ");
        $stmt->execute([$tc]);
        $u = $stmt->fetch();
        if (!$u) {
            echo json_encode(['found' => false]);
            exit;
        }

        $termId = (int) TermController::activeTermId();
        $last = $db->prepare("
            SELECT c.name AS class_name, t.name AS term_name
            FROM class_enrollments ce
            LEFT JOIN classes c ON c.id = ce.class_id
            LEFT JOIN terms t   ON t.id = ce.term_id
            WHERE ce.student_id = ?
            ORDER BY ce.id DESC LIMIT 1
        ");
        $last->execute([$u['id']]);
        $l = $last->fetch() ?: [];

        $cur = $db->prepare("SELECT 1 FROM class_enrollments WHERE student_id = ? AND term_id = ? LIMIT 1");
        $cur->execute([$u['id'], $termId]);

        echo json_encode([
            'found'       => true,
            'id'          => (int) $u['id'],
            'name'        => trim($u['first_name'] . ' ' . $u['last_name']),
            'status'      => $u['status'],
            'school_grade'=> $u['school_grade'],
            'next_grade'  => TermRollover::nextGrade($u['school_grade']),
            'last_class'  => $l['class_name'] ?? null,
            'last_term'   => $l['term_name'] ?? null,
            'term_id'     => $termId,
            'term_name'   => TermController::activeTerm()['name'] ?? '',
            'enrolled_in_term' => (bool) $cur->fetchColumn(),
        ]);
        exit;
    }

    /** POST /panel/ogrenci/{id}/kayit-yenile — mevcut öğrenciyi çalışılan döneme (şube ile) kaydet. */
    public function renewEnrollment(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_update');
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();
        $this->requireStudent($db, $id);

        $stmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.status, sp.school_grade
            FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.id = ? AND u.role_id = " . Roles::student() . " LIMIT 1
        ");
        $stmt->execute([$id]);
        $student = $stmt->fetch();
        if (!$student) {
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/ogrenciler');
        }

        $termId  = (int) ($_POST['term_id'] ?? 0) ?: (int) TermController::activeTermId();
        $classId = (int) ($_POST['class_id'] ?? 0);
        $bump    = ($_POST['bump_grade'] ?? '0') === '1';
        if (!$termId || TermController::termById($termId) === null) {
            $this->flash('error', 'Geçerli bir dönem seçilmedi.');
            $this->redirect('/panel/ogrenci/' . $id . '/duzenle');
        }

        $db->beginTransaction();
        try {
            $this->syncEnrollmentForTerm($db, $id, $classId, $termId);

            $newGrade = $bump ? TermRollover::nextGrade($student['school_grade']) : null;
            if ($newGrade !== null && $newGrade !== '' && $newGrade !== $student['school_grade']) {
                $db->prepare("UPDATE student_profiles SET school_grade = ? WHERE user_id = ?")->execute([$newGrade, $id]);
            }
            if ($student['status'] !== 'active') {
                $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role_id = " . Roles::student() . "")->execute([$id]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('StudentController::renewEnrollment: ' . $e->getMessage());
            $this->flash('error', 'Kayıt yenilenemedi: ' . $e->getMessage());
            $this->redirect('/panel/ogrenci/' . $id . '/duzenle');
        }

        $term = TermController::termById($termId);
        if (class_exists('AuditService')) {
            $className = null;
            if ($classId) {
                $cn = $db->prepare("SELECT name FROM classes WHERE id = ?");
                $cn->execute([$classId]);
                $className = $cn->fetchColumn() ?: null;
            }
            AuditService::log('STUDENT_RENEW', 'students', 'user', $id, null, [
                'term_id'    => $termId,
                'term_name'  => $term['name'] ?? null,
                'class_id'   => $classId ?: null,
                'class_name' => $className,
                'bump_grade' => $bump,
                'old_grade'  => $student['school_grade'],
            ]);
        }
        $this->flash('success', "{$student['first_name']} {$student['last_name']} için '{$term['name']}' dönemi kaydı yenilendi. Bilgileri kontrol edip kaydedin.");
        $this->redirect('/panel/ogrenci/' . $id . '/duzenle');
    }

    // ----------------------------------------------------------------
    // EXCEL — ÖRNEK ŞABLON İNDİR
    // ----------------------------------------------------------------

    public function downloadSample(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_read');
        require_once APP_ROOT . '/core/XlsxHelper.php';

        $headers = [
            'TC Kimlik*', 'Öğrenci Adı*', 'Öğrenci Soyadı*', 'Öğrenci Tlf.*', 'Doğum Tarihi*',
            'E-posta', 'Cinsiyet (E/K)', 'Kan Grubu', 'Okul Sınıfı', 'Şube', 'Okul Adı',
            'İl', 'İlçe', 'Açık Adres', 'Sağlık Notları',
            'Veli 1 Adı', 'Veli 1 Soyadı', 'Veli 1 Telefonu', 'Veli 1 Yakınlık',
            'Veli 2 Adı', 'Veli 2 Soyadı', 'Veli 2 Telefonu', 'Veli 2 Yakınlık',
            'Veli 3 Adı', 'Veli 3 Soyadı', 'Veli 3 Telefonu', 'Veli 3 Yakınlık',
        ];
        $sample = [
            '12345678901', 'AHMET', 'YILMAZ', '05001234567', '2008-03-15',
            'ahmet@example.com', 'E', 'A+', '9. Sınıf', 'A', 'Atatürk Lisesi',
            'İstanbul', 'Kadıköy', 'Moda Cad. No:1', '',
            'MEHMET', 'YILMAZ', '05009876543', 'baba',
            'FATMA', 'YILMAZ', '05001112233', 'anne',
            '', '', '', '',
        ];
        XlsxHelper::download([$headers, $sample], 'ogrenci_sablonu.xls');
    }

    // ----------------------------------------------------------------
    // EXCEL — TOPLU ÖĞRENCI EKLE (AJAX JSON)
    // ----------------------------------------------------------------

    public function importExcel(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_import');
        CSRF::verifyOrFail();
        @set_time_limit(300); // 1000 satırlık dosyalar varsayılan 30 sn sınırına takılmasın
        header('Content-Type: application/json; charset=utf-8');

        if (empty($_FILES['excel_file']['tmp_name'])) {
            echo json_encode(['success' => false, 'message' => 'Dosya seçilmedi.']); exit;
        }

        try {
            require_once APP_ROOT . '/core/XlsxHelper.php';
            $rows = XlsxHelper::read($_FILES['excel_file']['tmp_name']);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Dosya okunamadı: ' . $e->getMessage()]); exit;
        }

        if (count($rows) < 2) {
            echo json_encode(['success' => false, 'message' => 'Dosyada veri bulunamadı.']); exit;
        }

        $db = Database::getInstance()->getConnection();
        $col = $this->mapExcelColumns($rows[0]);

        $results      = [];
        $successCount = 0;
        $failCount    = 0;

        foreach (array_slice($rows, 1) as $ri => $row) {
            $rowNum = $ri + 2;
            $tc = preg_replace('/\D/', '', trim($row[$col['tc']] ?? ''));
            if (!$tc) {
                $results[] = ['row' => $rowNum, 'name' => '—', 'status' => 'error', 'msg' => 'TC No eksik'];
                $failCount++;
                continue;
            }

            $firstName = TrUpper::text(trim($row[$col['first_name']] ?? ''));
            $lastName  = TrUpper::text(trim($row[$col['last_name']]  ?? ''));
            $name = $firstName . ' ' . $lastName;

            try {
                $db->beginTransaction();

                $dup = $db->prepare("SELECT id FROM users WHERE tc_no=? LIMIT 1");
                $dup->execute([$tc]);
                if ($dup->fetch()) {
                    $db->rollBack();
                    $results[] = ['row' => $rowNum, 'name' => $name, 'status' => 'error', 'msg' => 'TC No zaten kayıtlı'];
                    $failCount++;
                    continue;
                }

                $data = [
                    'tc_no'        => $tc,
                    'first_name'   => $firstName,
                    'last_name'    => $lastName,
                    'phone'        => Phone::clean(trim($row[$col['phone']] ?? '')),
                    'birth_date'   => StudentExcel::birthDate((string) ($row[$col['birth_date']] ?? '')) ?: null,
                    'email'        => trim($row[$col['email']] ?? '') ?: null,
                    'gender'       => $this->normalizeGender(trim($row[$col['gender']] ?? '')),
                    'blood_type'   => $this->normalizeBloodType(trim($row[$col['blood_type']] ?? '')),
                    'school_grade' => $this->normalizeSchoolGrade(trim($row[$col['school_grade']] ?? '')),
                    'sube'         => $this->normalizeSube(trim($row[$col['sube']] ?? '')),
                    'school_name'  => TrUpper::text($row[$col['school_name']] ?? '') ?: null,
                    'city'         => TrUpper::text($row[$col['city']] ?? '') ?: null,
                    'district'     => TrUpper::text($row[$col['district']] ?? '') ?: null,
                    'address'      => TrUpper::text($row[$col['address']] ?? '', true) ?: null,
                    'health_notes' => TrUpper::text($row[$col['health_notes']] ?? '', true) ?: null,
                ];

                $userId = $this->createStudentFromExcel($db, $data);

                for ($v = 1; $v <= 3; $v++) {
                    $vPhone = Phone::clean(trim($row[$col["veli{$v}_phone"]] ?? ''));
                    if (!$vPhone) continue;
                    $vFirst = TrUpper::text(trim($row[$col["veli{$v}_first"]] ?? '') ?: 'Veli');
                    $vLast  = TrUpper::text(trim($row[$col["veli{$v}_last"]]  ?? ''));
                    $vRel   = $this->normalizeRelationship(trim($row[$col["veli{$v}_rel"]] ?? ''));
                    $this->upsertGuardianLink($db, $userId, $vPhone, $vFirst, $vLast, $vRel, $v === 1);
                }

                // Şube varsa → class enrollment
                $subeName = trim($data['sube'] ?? '');
                if ($subeName !== '') {
                    $classId = $this->resolveClassId($db, $subeName);
                    if ($classId) $this->enrollStudentInClass($db, $userId, $classId);
                }

                $db->commit();
                StudentHistory::logCreate($userId, StudentHistory::snapshot($db, $userId), 'excel');
                $results[] = ['row' => $rowNum, 'name' => $name, 'status' => 'success', 'msg' => 'Eklendi' . ($subeName ? " — Şube: $subeName" : '')];
                $successCount++;

            } catch (\Exception $e) {
                $db->rollBack();
                $results[] = ['row' => $rowNum, 'name' => $name, 'status' => 'error', 'msg' => $e->getMessage()];
                $failCount++;
            }
        }

        echo json_encode([
            'success'      => true,
            'successCount' => $successCount,
            'failCount'    => $failCount,
            'results'      => $results,
        ]);
        exit;
    }

    // ----------------------------------------------------------------
    // EXCEL — TÜM ÖĞRENCİLERİ DIŞA AKTAR
    // ----------------------------------------------------------------

    public function exportExcel(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_export');
        require_once APP_ROOT . '/core/XlsxHelper.php';

        $db = Database::getInstance()->getConnection();
        $students = $db->query("
            SELECT u.id, u.tc_no, u.first_name, u.last_name, u.phone, u.email,
                   sp.student_number, sp.school_grade, sp.sube, sp.school_name,
                   sp.birth_date, sp.gender, sp.blood_type,
                   sp.city, sp.district, sp.address, sp.health_notes,
                   cl.name AS class_name
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE u.role_id = " . Roles::student() . " AND u.status = 'active'" . TeacherScope::andStudents($db, 'u.id') . "
            ORDER BY u.last_name, u.first_name
        ")->fetchAll();

        $rows = [[
            'ID', 'TC Kimlik', 'Ad', 'Soyad', 'Telefon', 'E-posta',
            'Kurum No', 'Okul Sınıfı', 'Şube', 'Okul Adı', 'Doğum Tarihi',
            'Cinsiyet', 'Kan Grubu', 'İl', 'İlçe', 'Adres', 'Sağlık Notları',
        ]];

        foreach ($students as $s) {
            $rows[] = [
                $s['id'], tc_display($s['tc_no'] ?? null), $s['first_name'], $s['last_name'],
                Phone::display($s['phone'] ?? ''), $s['email'] ?? '',
                $s['student_number'] ?? '', $s['school_grade'] ?? '',
                $s['class_name'] ?? $s['sube'] ?? '', $s['school_name'] ?? '',
                $s['birth_date'] ?? '', $s['gender'] ?? '',
                $s['blood_type'] ?? '', $s['city'] ?? '',
                $s['district'] ?? '', $s['address'] ?? '', $s['health_notes'] ?? '',
            ];
        }

        XlsxHelper::download($rows, 'ogrenciler_' . date('Y-m-d') . '.xls');
    }

    // ----------------------------------------------------------------
    // EXCEL — MEVCUT ÖĞRENCİLERİ GÜNCELLE (ID eşleşmeli)
    // ----------------------------------------------------------------

    public function updateFromExcel(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_import');
        CSRF::verifyOrFail();
        @set_time_limit(300); // 1000 satırlık dosyalar varsayılan 30 sn sınırına takılmasın
        header('Content-Type: application/json; charset=utf-8');

        if (empty($_FILES['excel_file']['tmp_name'])) {
            echo json_encode(['success' => false, 'message' => 'Dosya seçilmedi.']); exit;
        }

        try {
            require_once APP_ROOT . '/core/XlsxHelper.php';
            $rows = XlsxHelper::read($_FILES['excel_file']['tmp_name']);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Dosya okunamadı: ' . $e->getMessage()]); exit;
        }

        if (count($rows) < 2) {
            echo json_encode(['success' => false, 'message' => 'Dosyada veri bulunamadı.']); exit;
        }

        $db      = Database::getInstance()->getConnection();
        $headers = array_map('trim', $rows[0]);
        $idCol   = array_search('ID', $headers);

        if ($idCol === false) {
            echo json_encode(['success' => false, 'message' => 'ID sütunu bulunamadı. Dışa aktarılan Excel dosyasını kullanın.']); exit;
        }

        $col = $this->mapExcelColumns($headers);

        $results      = [];
        $successCount = 0;
        $failCount    = 0;

        foreach (array_slice($rows, 1) as $ri => $row) {
            $rowNum = $ri + 2;
            $userId = (int) trim($row[$idCol] ?? 0);
            if (!$userId) {
                $results[] = ['row' => $rowNum, 'name' => '—', 'status' => 'error', 'msg' => 'ID eksik'];
                $failCount++;
                continue;
            }

            $firstName = TrUpper::text(trim($row[$col['first_name']] ?? ''));
            $lastName  = TrUpper::text(trim($row[$col['last_name']]  ?? ''));
            $name = $firstName . ' ' . $lastName;

            try {
                $db->beginTransaction();

                // Kullanıcı var mı?
                $chk = $db->prepare("SELECT id FROM users WHERE id=? AND role_id = " . Roles::student() . " LIMIT 1");
                $chk->execute([$userId]);
                if (!$chk->fetch()) {
                    $db->rollBack();
                    $results[] = ['row' => $rowNum, 'name' => $name, 'status' => 'error', 'msg' => "ID $userId bulunamadı"];
                    $failCount++;
                    continue;
                }

                $phone = Phone::clean(trim($row[$col['phone']] ?? ''));
                $before = StudentHistory::snapshot($db, (int) $userId);

                if ($firstName) {
                    $db->prepare("UPDATE users SET first_name=?, last_name=?, phone=? WHERE id=?")
                       ->execute([$firstName, $lastName, $phone ?: null, $userId]);
                }

                $db->prepare("
                    UPDATE student_profiles
                    SET school_grade=COALESCE(NULLIF(?, ''), school_grade),
                        school_name=COALESCE(NULLIF(?, ''), school_name),
                        birth_date=COALESCE(NULLIF(?, ''), birth_date),
                        gender=COALESCE(NULLIF(?, ''), gender),
                        blood_type=COALESCE(NULLIF(?, ''), blood_type),
                        city=COALESCE(NULLIF(?, ''), city),
                        district=COALESCE(NULLIF(?, ''), district),
                        address=COALESCE(NULLIF(?, ''), address),
                        health_notes=COALESCE(NULLIF(?, ''), health_notes)
                    WHERE user_id=?
                ")->execute([
                    $this->normalizeSchoolGrade(trim($row[$col['school_grade']] ?? '')),
                    TrUpper::text($row[$col['school_name']] ?? ''),
                    (string) StudentExcel::birthDate((string) ($row[$col['birth_date']] ?? '')),
                    $this->normalizeGender(trim($row[$col['gender']] ?? '')),
                    $this->normalizeBloodType(trim($row[$col['blood_type']] ?? '')),
                    TrUpper::text($row[$col['city']] ?? ''),
                    TrUpper::text($row[$col['district']] ?? ''),
                    TrUpper::text($row[$col['address']] ?? '', true),
                    TrUpper::text($row[$col['health_notes']] ?? '', true),
                    $userId,
                ]);

                // Şube varsa → class enrollment
                $subeName = $this->normalizeSube(trim($row[$col['sube']] ?? ''));
                if ($subeName !== '') {
                    $classId = $this->resolveClassId($db, $subeName);
                    if ($classId) $this->enrollStudentInClass($db, $userId, $classId);
                }

                $db->commit();
                StudentHistory::logUpdate((int) $userId, $before, StudentHistory::snapshot($db, (int) $userId), 'excel');
                $results[] = ['row' => $rowNum, 'name' => $name, 'status' => 'success', 'msg' => 'Güncellendi' . ($subeName ? " — Şube: $subeName" : '')];
                $successCount++;

            } catch (\Exception $e) {
                $db->rollBack();
                $results[] = ['row' => $rowNum, 'name' => $name, 'status' => 'error', 'msg' => $e->getMessage()];
                $failCount++;
            }
        }

        echo json_encode([
            'success'      => true,
            'successCount' => $successCount,
            'failCount'    => $failCount,
            'results'      => $results,
        ]);
        exit;
    }

    // ----------------------------------------------------------------
    // EXCEL EŞLEŞTİRME SAYFASI
    // ----------------------------------------------------------------

    public function excelSyncPage(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_import');
        $this->view('students/excel_sync', [
            'page_title' => 'Excel ile Eşleştir & Güncelle',
        ]);
    }

    // ----------------------------------------------------------------
    // EXCEL EŞLEŞTİRME — ÖRNEK ŞABLON
    // ----------------------------------------------------------------

    public function downloadSyncSample(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_import');
        require_once APP_ROOT . '/core/XlsxHelper.php';

        $db = Database::getInstance()->getConnection();

        $headers = [
            'TC Kimlik*', 'Öğrenci Adı*', 'Öğrenci Soyadı*', 'Öğrenci Tlf.*', 'Doğum Tarihi*',
            'E-posta', 'Cinsiyet (E/K)', 'Kan Grubu', 'Okul Sınıfı', 'Şube', 'Okul Adı',
            'İl', 'İlçe', 'Açık Adres', 'Sağlık Notları',
            'Veli 1 Adı', 'Veli 1 Soyadı', 'Veli 1 Telefonu', 'Veli 1 Yakınlık',
            'Veli 2 Adı', 'Veli 2 Soyadı', 'Veli 2 Telefonu', 'Veli 2 Yakınlık',
            'Veli 3 Adı', 'Veli 3 Soyadı', 'Veli 3 Telefonu', 'Veli 3 Yakınlık',
        ];
        $rows = [$headers];

        // Tüm aktif öğrencileri çek (Şube: önce class enrollment, yoksa sp.sube fallback)
        $students = $db->query("
            SELECT u.id, u.tc_no, u.first_name, u.last_name, u.phone, u.email,
                   sp.birth_date, sp.gender, sp.blood_type, sp.school_grade,
                   sp.sube, sp.school_name, sp.city, sp.district, sp.address, sp.health_notes,
                   cl.name AS class_name
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE u.role_id = " . Roles::student() . " AND u.status = 'active'" . TeacherScope::andStudents($db, 'u.id') . "
            ORDER BY u.last_name, u.first_name
        ")->fetchAll();

        // Tüm velileri tek sorguda çek (öğrenci başına sorgu yerine — Aşama 4); öğrenci başına ilk 3
        $guardiansBy = [];
        $gAll = $db->query("
            SELECT sgl.student_id, u.first_name, u.last_name, u.phone, sgl.relationship
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.guardian_id
            ORDER BY sgl.student_id, sgl.is_primary DESC, sgl.id ASC
        ");
        while ($g = $gAll->fetch()) {
            $sid = (int) $g['student_id'];
            if (count($guardiansBy[$sid] ?? []) < 3) {
                $guardiansBy[$sid][] = $g;
            }
        }

        foreach ($students as $s) {
            // Bu öğrencinin velileri (max 3)
            $veliList = $guardiansBy[(int) $s['id']] ?? [];

            $gender = match($s['gender'] ?? '') {
                'male'   => 'E',
                'female' => 'K',
                default  => '',
            };

            // Şube: class enrollment varsa onu, yoksa sp.sube fallback
            $subeDisplay = $s['class_name'] ?? $s['sube'] ?? '';

            $row = [
                tc_display($s['tc_no'] ?? null), $s['first_name'], $s['last_name'], Phone::display($s['phone'] ?? ''),
                $s['birth_date'] ?? '', $s['email'] ?? '', $gender,
                $s['blood_type'] ?? '', $s['school_grade'] ?? '', $subeDisplay,
                $s['school_name'] ?? '', $s['city'] ?? '', $s['district'] ?? '',
                $s['address'] ?? '', $s['health_notes'] ?? '',
            ];

            // Veli bilgilerini ekle (3 slot)
            for ($v = 0; $v < 3; $v++) {
                if (isset($veliList[$v])) {
                    $row[] = $veliList[$v]['first_name'] ?? '';
                    $row[] = $veliList[$v]['last_name']  ?? '';
                    $row[] = Phone::display($veliList[$v]['phone'] ?? '');
                    $row[] = $veliList[$v]['relationship'] ?? '';
                } else {
                    $row[] = '';
                    $row[] = '';
                    $row[] = '';
                    $row[] = '';
                }
            }

            $rows[] = $row;
        }

        XlsxHelper::download($rows, 'ogrenci_listesi_eslesme.xls');
    }

    // ----------------------------------------------------------------
    // EXCEL EŞLEŞTİRME — ÖNİZLEME (AJAX JSON)
    // ----------------------------------------------------------------

    public function excelSyncPreview(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_import');
        CSRF::verifyOrFail();
        @set_time_limit(300);
        header('Content-Type: application/json; charset=utf-8');

        if (empty($_FILES['excel_file']['tmp_name'])) {
            echo json_encode(['success' => false, 'message' => 'Dosya seçilmedi.']); exit;
        }

        try {
            require_once APP_ROOT . '/core/XlsxHelper.php';
            $rows = XlsxHelper::read($_FILES['excel_file']['tmp_name'], 10000);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Dosya okunamadı: ' . $e->getMessage()]); exit;
        }

        if (count($rows) < 2) {
            echo json_encode(['success' => false, 'message' => 'Dosyada veri bulunamadı.']); exit;
        }

        $db  = Database::getInstance()->getConnection();
        $col = $this->mapExcelColumns($rows[0]);
        if (($col['tc'] ?? 9999) === 9999) {
            echo json_encode(['success' => false, 'message' => 'İlk satırda «TC Kimlik» sütun başlığı bulunamadı. Şablondaki başlıkları değiştirmeyin.']); exit;
        }
        // Dosyada hiç bulunmayan sütunlar (uyarı): başlığı farklı yazılmışsa o alan hiç okunmaz
        $missingCols = [];
        foreach (['first_name' => 'Öğrenci Adı', 'last_name' => 'Öğrenci Soyadı', 'phone' => 'Öğrenci Tlf.',
                  'birth_date' => 'Doğum Tarihi', 'school_grade' => 'Okul Sınıfı', 'sube' => 'Şube',
                  'city' => 'İl', 'district' => 'İlçe', 'veli1_phone' => 'Veli 1 Telefonu'] as $k => $lbl) {
            if (($col[$k] ?? 9999) === 9999) $missingCols[] = $lbl;
        }

        $fieldLabels = self::SYNC_FIELDS;

        $outputRows = [];
        $skipped    = [];
        $seenTc     = [];
        $stats = ['update' => 0, 'new' => 0, 'unchanged' => 0, 'skipped' => 0, 'warn' => 0];

        $stmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.phone, u.email,
                   sp.birth_date, sp.gender, sp.blood_type, sp.school_grade,
                   sp.sube, sp.school_name, sp.city, sp.district, sp.address, sp.health_notes,
                   cl.name AS class_name
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE u.tc_no = ? AND u.role_id = " . Roles::student() . "
            LIMIT 1
        ");
        $gStmt = $db->prepare("
            SELECT g.first_name, g.last_name, g.phone, sgl.relationship
            FROM student_guardian_links sgl
            JOIN users g ON g.id = sgl.guardian_id
            WHERE sgl.student_id = ?
        ");
        $classCache = [];

        foreach (array_slice($rows, 1) as $i => $row) {
            $rowNo  = $i + 2; // Excel'deki satır numarası (1. satır başlık)
            $nonEmpty = array_filter(array_map(fn($v) => trim((string) $v), (array) $row), fn($v) => $v !== '');
            if (!$nonEmpty) continue; // tamamen boş satır

            $tc      = preg_replace('/\D/', '', trim((string) ($row[$col['tc']] ?? '')));
            $rowName = trim(TrUpper::text(trim((string) ($row[$col['first_name']] ?? ''))) . ' '
                     . TrUpper::text(trim((string) ($row[$col['last_name']] ?? ''))));
            if ($tc === '') {
                $skipped[] = ['row' => $rowNo, 'name' => $rowName, 'reason' => 'TC Kimlik boş'];
                continue;
            }
            if (strlen($tc) !== 11) {
                $skipped[] = ['row' => $rowNo, 'name' => $rowName, 'reason' => 'TC Kimlik 11 hane değil (' . $tc . ')'];
                continue;
            }
            if (isset($seenTc[$tc])) {
                $skipped[] = ['row' => $rowNo, 'name' => $rowName, 'reason' => 'Aynı TC ' . $seenTc[$tc] . '. satırda da var'];
                continue;
            }
            $seenTc[$tc] = $rowNo;

            $warnings = [];
            $rawBirth = trim((string) ($row[$col['birth_date']] ?? ''));
            $birth    = StudentExcel::birthDate($rawBirth);
            if ($birth === null) {
                $warnings[] = 'Doğum tarihi okunamadı («' . $rawBirth . '»), yazılmayacak';
                $birth = '';
            }
            $grade = StudentExcel::schoolGrade((string) ($row[$col['school_grade']] ?? ''));
            if ($grade !== '' && !StudentExcel::gradeKnown($grade)) {
                $warnings[] = 'Okul sınıfı «' . $grade . '» listede yok (Öğrenci Tanımları › Okul Sınıfı)';
            }
            $rawPhone = trim((string) ($row[$col['phone']] ?? ''));
            if ($rawPhone !== '' && !Phone::isValid($rawPhone)) {
                $warnings[] = 'Öğrenci telefonu okunamadı («' . $rawPhone . '»), 0 olmadan 10 rakam olmalı';
            }

            $excelData = [
                'first_name'   => TrUpper::text(trim((string) ($row[$col['first_name']] ?? ''))),
                'last_name'    => TrUpper::text(trim((string) ($row[$col['last_name']]  ?? ''))),
                'phone'        => Phone::isValid($rawPhone) ? Phone::clean($rawPhone) : '',
                'birth_date'   => StudentExcel::displayDate($birth),
                'email'        => trim((string) ($row[$col['email']] ?? '')),
                'gender'       => $this->genderLabel($this->normalizeGender(trim((string) ($row[$col['gender']] ?? '')))),
                'blood_type'   => $this->normalizeBloodType(trim((string) ($row[$col['blood_type']] ?? ''))),
                'school_grade' => $grade,
                'sube'         => $this->normalizeSube(trim((string) ($row[$col['sube']] ?? ''))),
                'school_name'  => TrUpper::text((string) ($row[$col['school_name']] ?? '')),
                'city'         => TrUpper::text((string) ($row[$col['city']] ?? '')),
                'district'     => TrUpper::text((string) ($row[$col['district']] ?? '')),
                'address'      => TrUpper::text((string) ($row[$col['address']] ?? ''), true),
                'health_notes' => TrUpper::text((string) ($row[$col['health_notes']] ?? ''), true),
            ];

            // Şube sistemde yoksa (ör. «DENEME KULÜBÜ») uygulamada şube ataması ATLANIR (kullanıcı kararı v67): önizlemede uyar
            if ($excelData['sube'] !== '') {
                $k = StudentExcel::fold($excelData['sube']);
                if (!array_key_exists($k, $classCache)) $classCache[$k] = $this->findClassId($db, $excelData['sube']);
                if (!$classCache[$k]) {
                    $warnings[] = '«' . $excelData['sube'] . '» adlı şube yok; şube ataması atlanacak (öğrencinin öteki bilgileri güncellenir)';
                }
            }

            $stmt->execute([$tc]);
            $existing = $stmt->fetch();

            // Veliler (telefonu olanlar)
            $linked = [];
            if ($existing) {
                $gStmt->execute([(int) $existing['id']]);
                foreach ($gStmt->fetchAll() as $g) $linked[Phone::clean((string) $g['phone'])] = $g;
            }
            $veliFields = [];
            foreach (StudentExcel::guardiansFromRow($row, $col) as $g) {
                $n = $g['n'];
                if (!$g['phone_ok']) {
                    $warnings[] = "Veli {$n} telefonu okunamadı («{$g['phone']}»), bu veli işlenmeyecek";
                    continue;
                }
                $cur = $linked[$g['phone']] ?? null;
                if ($g['first'] === '' && !$cur) {
                    $warnings[] = "Veli {$n} adı boş; «VELİ» adıyla açılır";
                }
                $relLbl = StudentExcel::relationLabel($g['rel']);
                $curRel = $cur ? StudentExcel::relationLabel((string) $cur['relationship']) : '';
                $veliFields["veli{$n}_phone"] = ['label' => "Veli {$n} Telefonu", 'current' => $cur ? Phone::display($g['phone']) : '', 'excel' => Phone::display($g['phone']), 'changed' => !$cur];
                $veliFields["veli{$n}_first"] = ['label' => "Veli {$n} Adı", 'current' => $cur ? TrUpper::text((string) $cur['first_name']) : '', 'excel' => $g['first'], 'changed' => false];
                $veliFields["veli{$n}_last"]  = ['label' => "Veli {$n} Soyadı", 'current' => $cur ? TrUpper::text((string) $cur['last_name']) : '', 'excel' => $g['last'], 'changed' => false];
                $veliFields["veli{$n}_rel"]   = ['label' => "Veli {$n} Yakınlık", 'current' => $curRel, 'excel' => $relLbl, 'changed' => false];
                foreach (['first', 'last', 'rel'] as $p) {
                    $f = &$veliFields["veli{$n}_{$p}"];
                    $f['changed'] = $f['excel'] !== '' && StudentExcel::fold($f['excel']) !== StudentExcel::fold($f['current']);
                    unset($f);
                }
            }

            $name = trim($excelData['first_name'] . ' ' . $excelData['last_name']);

            if (!$existing) {
                if ($excelData['first_name'] === '' || $excelData['phone'] === '') {
                    $warnings[] = 'Yeni kayıt için öğrenci adı ve telefonu zorunlu; bu satır uygulanamaz';
                }
                $fields = [];
                foreach ($fieldLabels as $f => $lbl) {
                    $fields[$f] = [
                        'label'   => $lbl,
                        'current' => '',
                        'excel'   => $excelData[$f] ?? '',
                        'changed' => ($excelData[$f] ?? '') !== '',
                    ];
                }
                $type = 'new';
                $userId = null;
                $displayName = $name;
            } else {
                $dbData = [
                    'first_name'   => TrUpper::text($existing['first_name'] ?? ''),
                    'last_name'    => TrUpper::text($existing['last_name']  ?? ''),
                    'phone'        => Phone::clean((string) ($existing['phone'] ?? '')),
                    'birth_date'   => StudentExcel::displayDate($existing['birth_date'] ?? ''),
                    'email'        => (string) ($existing['email'] ?? ''),
                    'gender'       => $this->genderLabel((string) ($existing['gender'] ?? '')),
                    'blood_type'   => (string) ($existing['blood_type'] ?? ''),
                    'school_grade' => (string) ($existing['school_grade'] ?? ''),
                    'sube'         => TrUpper::text($existing['class_name'] ?? $existing['sube'] ?? ''),
                    'school_name'  => (string) ($existing['school_name'] ?? ''),
                    'city'         => (string) ($existing['city'] ?? ''),
                    'district'     => (string) ($existing['district'] ?? ''),
                    'address'      => (string) ($existing['address'] ?? ''),
                    'health_notes' => (string) ($existing['health_notes'] ?? ''),
                ];

                $fields = [];
                foreach ($fieldLabels as $f => $lbl) {
                    $cur  = $dbData[$f] ?? '';
                    $excl = $excelData[$f] ?? '';
                    $fields[$f] = [
                        'label'   => $lbl,
                        'current' => $cur,
                        'excel'   => $excl,
                        'changed' => $excl !== '' && StudentExcel::fold($excl) !== StudentExcel::fold($cur),
                    ];
                }
                $type        = 'update';
                $userId      = (int) $existing['id'];
                $displayName = trim($existing['first_name'] . ' ' . $existing['last_name']) ?: $name;
            }
            $fields += $veliFields;

            if ($type === 'update') {
                $hasChange = false;
                foreach ($fields as $f) if ($f['changed']) { $hasChange = true; break; }
                if (!$hasChange) $type = 'unchanged';
            }
            $stats[$type]++;
            if ($warnings) $stats['warn']++;

            $outputRows[] = [
                'type'     => $type,
                'row'      => $rowNo,
                'tc'       => $tc,
                'name'     => $displayName,
                'user_id'  => $userId,
                'fields'   => $fields,
                'warnings' => $warnings,
            ];
        }
        $stats['skipped'] = count($skipped);

        echo json_encode([
            'success'      => true,
            'rows'         => $outputRows,
            'stats'        => $stats,
            'skipped'      => $skipped,
            'missing_cols' => $missingCols,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ----------------------------------------------------------------
    // EXCEL EŞLEŞTİRME — UYGULA (AJAX JSON body)
    // ----------------------------------------------------------------

    public function excelSyncApply(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('students_import');
        CSRF::verifyOrFail();
        @set_time_limit(300); // 1000 satırlık dosyalar varsayılan 30 sn sınırına takılmasın
        header('Content-Type: application/json; charset=utf-8');

        $body = json_decode(file_get_contents('php://input'), true);
        $rows = $body['rows'] ?? [];

        if (!$rows) {
            echo json_encode(['success' => false, 'message' => 'Uygulanacak satır yok.']); exit;
        }

        $db      = Database::getInstance()->getConnection();
        $updated = 0;
        $inserted = 0;
        $failed  = 0;
        $log     = [];

        foreach ($rows as $row) {
            $tc     = preg_replace('/\D/', '', (string) ($row['tc'] ?? ''));
            $type   = $row['type'] ?? '';
            $userId = (int)($row['user_id'] ?? 0);
            $data   = TrUpper::fields(array_map(fn($v) => is_scalar($v) ? trim((string) $v) : '', (array) ($row['data'] ?? [])),
                ['first_name', 'last_name', 'school_name', 'city', 'district', 'sube',
                 'veli1_first', 'veli1_last', 'veli2_first', 'veli2_last', 'veli3_first', 'veli3_last'],
                ['address', 'health_notes', 'notes']);
            $name   = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
            $rowNo  = (int) ($row['row'] ?? 0); // Excel satır numarası (sonuç listesinde gösterilir)

            if (strlen($tc) !== 11) {
                $log[] = ['row' => $rowNo, 'name' => $name, 'status' => 'error', 'msg' => 'TC Kimlik eksik ya da 11 hane değil'];
                $failed++;
                continue;
            }

            // Önizlemede düzenlenmiş olabilir: kaydetmeden önce yeniden biçimle
            $notes  = [];
            $birth  = StudentExcel::birthDate($data['birth_date'] ?? '');
            if ($birth === null) { $notes[] = 'doğum tarihi okunamadı, yazılmadı'; $birth = ''; }
            $grade  = StudentExcel::schoolGrade($data['school_grade'] ?? '');
            $gender = $this->normalizeGender($data['gender'] ?? '');
            $blood  = $this->normalizeBloodType($data['blood_type'] ?? '');
            $rawPh  = $data['phone'] ?? '';
            $phone  = Phone::isValid($rawPh) ? Phone::clean($rawPh) : '';
            if ($rawPh !== '' && $phone === '') $notes[] = 'öğrenci telefonu okunamadı, yazılmadı';
            $email  = $data['email'] ?? '';

            try {
                $db->beginTransaction();

                if ($type === 'new') {
                    if (($data['first_name'] ?? '') === '' || $phone === '') {
                        throw new \Exception('Yeni kayıt için öğrenci adı ve telefonu zorunlu');
                    }
                    $dup = $db->prepare("SELECT id FROM users WHERE tc_no=? LIMIT 1");
                    $dup->execute([$tc]);
                    if ($dup->fetch()) throw new \Exception('TC No zaten kayıtlı');

                    $passHash = AccountPassword::unknownHash(); // v63: giriş bilgisi «Şifre paylaş» ile
                    $db->prepare("
                        INSERT INTO users (role_id, tc_no, username, first_name, last_name, email, phone, password_hash, status, must_change_password, created_at)
                        VALUES (" . Roles::student() . ", ?, ?, ?, ?, ?, ?, ?, 'active', 1, NOW())
                    ")->execute([
                        $tc, $tc,
                        $data['first_name'],
                        $data['last_name'] ?? '',
                        $email !== '' ? $email : null,
                        $phone, $passHash,
                    ]);
                    $targetId  = (int)$db->lastInsertId();
                    $studentNo = $this->generateStudentNo($db);
                    $db->prepare("INSERT INTO student_profiles (user_id, student_number, school_grade, school_name, birth_date, gender, blood_type, city, district, address, health_notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                       ->execute([
                           $targetId, $studentNo,
                           $grade ?: null,
                           ($data['school_name'] ?? '') ?: null, $birth ?: null,
                           $gender ?: null, $blood ?: null,
                           ($data['city'] ?? '') ?: null, ($data['district'] ?? '') ?: null,
                           ($data['address'] ?? '') ?: null, ($data['health_notes'] ?? '') ?: null,
                       ]);
                    $before = null;

                } elseif ($type === 'update' && $userId) {
                    $own = $db->prepare("SELECT id FROM users WHERE id=? AND tc_no=? AND role_id = " . Roles::student() . " LIMIT 1");
                    $own->execute([$userId, $tc]);
                    if (!$own->fetch()) throw new \Exception('Öğrenci bulunamadı (TC eşleşmiyor)');

                    $targetId = $userId;
                    $before   = StudentHistory::snapshot($db, $targetId);
                    // Boş Excel hücresi mevcut değeri SİLMEZ (önceden boş soyad soyadı siliyordu)
                    $db->prepare("UPDATE users SET first_name=COALESCE(NULLIF(?,''),first_name), last_name=COALESCE(NULLIF(?,''),last_name),
                                  phone=COALESCE(NULLIF(?,''),phone), email=COALESCE(NULLIF(?,''),email) WHERE id=?")
                       ->execute([$data['first_name'] ?? '', $data['last_name'] ?? '', $phone, $email, $targetId]);
                    $hasProfile = $db->prepare("SELECT 1 FROM student_profiles WHERE user_id=? LIMIT 1");
                    $hasProfile->execute([$targetId]);
                    if (!$hasProfile->fetchColumn()) {
                        $db->prepare("INSERT INTO student_profiles (user_id, student_number) VALUES (?, ?)")
                           ->execute([$targetId, $this->generateStudentNo($db)]);
                    }
                    $db->prepare("
                        UPDATE student_profiles
                        SET school_grade=COALESCE(NULLIF(?,  ''),school_grade),
                            school_name=COALESCE(NULLIF(?,  ''),school_name),
                            birth_date=COALESCE(NULLIF(?,  ''),birth_date),
                            gender=COALESCE(NULLIF(?,  ''),gender),
                            blood_type=COALESCE(NULLIF(?,  ''),blood_type),
                            city=COALESCE(NULLIF(?,  ''),city),
                            district=COALESCE(NULLIF(?,  ''),district),
                            address=COALESCE(NULLIF(?,  ''),address),
                            health_notes=COALESCE(NULLIF(?,  ''),health_notes)
                        WHERE user_id=?
                    ")->execute([
                        $grade,
                        $data['school_name'] ?? '', $birth,
                        $gender, $blood,
                        $data['city'] ?? '', $data['district'] ?? '',
                        $data['address'] ?? '', $data['health_notes'] ?? '',
                        $targetId,
                    ]);

                } else {
                    $db->rollBack();
                    continue;
                }

                // Şube varsa → class enrollment. Sistemde olmayan şube AÇILMAZ, atama atlanır (kullanıcı kararı v67)
                $subeName = $data['sube'] ?? '';
                $subeOk   = false;
                if ($subeName !== '') {
                    $classId = $this->findClassId($db, $subeName);
                    if ($classId) {
                        $this->enrollStudentInClass($db, $targetId, $classId);
                        $subeOk = true;
                    } else {
                        $notes[] = "«{$subeName}» adlı şube yok, şube ataması atlandı";
                    }
                }

                // Veliler 1–3 (v67: önceden bu ekranda hiç işlenmiyordu)
                $vCount = 0;
                for ($n = 1; $n <= 3; $n++) {
                    $vRaw = $data["veli{$n}_phone"] ?? '';
                    if ($vRaw === '') continue;
                    if (!Phone::isValid($vRaw)) { $notes[] = "veli {$n} telefonu okunamadı"; continue; }
                    $res = $this->syncGuardianFromExcel($db, $targetId, Phone::clean($vRaw),
                        $data["veli{$n}_first"] ?? '', $data["veli{$n}_last"] ?? '',
                        StudentExcel::relationship($data["veli{$n}_rel"] ?? ''));
                    if ($res === '') $vCount++; else $notes[] = "veli {$n}: {$res}";
                }

                $db->commit();
                if ($before === null) {
                    StudentHistory::logCreate($targetId, StudentHistory::snapshot($db, $targetId), 'excel');
                    $inserted++;
                    $msg = 'Yeni kayıt eklendi';
                } else {
                    StudentHistory::logUpdate($targetId, $before, StudentHistory::snapshot($db, $targetId), 'excel');
                    $updated++;
                    $msg = 'Güncellendi';
                }
                if ($subeOk)          $msg .= " — Şube: $subeName";
                if ($vCount)          $msg .= " — {$vCount} veli";
                if ($notes)           $msg .= ' — Not: ' . implode('; ', $notes);
                $log[] = ['row' => $rowNo, 'name' => $name, 'status' => $before === null ? 'inserted' : 'updated', 'msg' => $msg];

            } catch (\Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $failed++;
                $log[] = ['row' => $rowNo, 'name' => $name, 'status' => 'error', 'msg' => $e->getMessage()];
            }
        }

        echo json_encode([
            'success'  => true,
            'updated'  => $updated,
            'inserted' => $inserted,
            'failed'   => $failed,
            'log'      => $log,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Excel Eşleştir ekranının öğrenci alanları (veli alanları satıra göre eklenir). */
    private const SYNC_FIELDS = [
        'first_name'   => 'Ad',
        'last_name'    => 'Soyad',
        'phone'        => 'Telefon',
        'birth_date'   => 'Doğum Tarihi',
        'email'        => 'E-posta',
        'gender'       => 'Cinsiyet',
        'blood_type'   => 'Kan Grubu',
        'school_grade' => 'Okul Sınıfı',
        'sube'         => 'Şube',
        'school_name'  => 'Okul Adı',
        'city'         => 'İl',
        'district'     => 'İlçe',
        'address'      => 'Adres',
        'health_notes' => 'Sağlık Notları',
    ];

    private function genderLabel(string $code): string
    {
        return ['male' => 'Erkek', 'female' => 'Kız'][$code] ?? $code;
    }

    /** Şube adı bu akademik yılda var mı (oluşturmaz)? resolveClassId ile aynı arama. */
    private function findClassId(\PDO $db, string $className): ?int
    {
        $academicYear = TermController::academicYear();
        if ($academicYear === null) {
            $y  = (int) date('Y');
            $y0 = (int) date('n') >= 8 ? $y : $y - 1;
            $academicYear = $y0 . '-' . ($y0 + 1);
        }
        return self::classIdInTerm($db, trim($className), $academicYear);
    }

    /** Adı verilen aktif şube, çalışılan dönemde (aynı yılda iki dönem varsa ötekinin aynı adlı şubesi dönmez, v110). */
    private static function classIdInTerm(\PDO $db, string $className, string $academicYear): ?int
    {
        [$sql, $binds] = TermIsolation::classScope($db, 'classes', 'classes', TermController::activeTermId(), $academicYear);
        $stmt = $db->prepare("SELECT id FROM classes WHERE LOWER(name) = LOWER(:cname) AND is_active = 1{$sql} ORDER BY id LIMIT 1");
        $stmt->execute([':cname' => $className] + $binds);
        return ((int) $stmt->fetchColumn()) ?: null;
    }

    /**
     * Excel Eşleştir: veliyi telefonla bul ya da aç, adını (doluysa) güncelle, öğrenciye bağla.
     * Mevcut başka veli bağlantılarına DOKUNMAZ. Öğrencinin birincil velisi yoksa bu veli birincil olur.
     * Dönen '' = tamam; dolu metin = atlanma nedeni.
     */
    private function syncGuardianFromExcel(\PDO $db, int $studentId, string $phone, string $first, string $last, string $rel): string
    {
        $stmt = $db->prepare("SELECT id, first_name, last_name FROM users WHERE phone IN (?, ?) AND role_id = " . Roles::guardian() . " ORDER BY id LIMIT 1");
        $stmt->execute(Phone::eqParams($phone));
        $g = $stmt->fetch();

        if (!$g) {
            // Kullanıcı adı = telefon; başka bir hesap (ör. öğretmen) bu kullanıcı adını kullanıyorsa açılamaz
            $u = $db->prepare("SELECT id FROM users WHERE username IN (?, ?) LIMIT 1");
            $u->execute(Phone::eqParams($phone));
            if ($u->fetchColumn()) return 'bu telefon başka bir hesabın kullanıcı adı, veli açılamadı';
            $db->prepare("
                INSERT INTO users (role_id, username, first_name, last_name, phone, password_hash, status, must_change_password, created_at)
                VALUES (" . Roles::guardian() . ", ?, ?, ?, ?, ?, 'active', 1, NOW())
            ")->execute([$phone, $first !== '' ? $first : 'VELİ', $last, $phone, AccountPassword::unknownHash()]);
            $gid = (int) $db->lastInsertId();
        } else {
            $gid = (int) $g['id'];
            if ($first !== '' && ($first !== (string) $g['first_name'] || ($last !== '' && $last !== (string) $g['last_name']))) {
                $db->prepare("UPDATE users SET first_name=?, last_name=COALESCE(NULLIF(?,''),last_name) WHERE id=?")
                   ->execute([$first, $last, $gid]);
            }
        }

        $p = $db->prepare("SELECT 1 FROM student_guardian_links WHERE student_id=? AND is_primary=1 LIMIT 1");
        $p->execute([$studentId]);
        $hasPrimary = (bool) $p->fetchColumn();

        $lnk = $db->prepare("SELECT id, relationship FROM student_guardian_links WHERE student_id=? AND guardian_id=? LIMIT 1");
        $lnk->execute([$studentId, $gid]);
        $link = $lnk->fetch();
        if (!$link) {
            $db->prepare("INSERT INTO student_guardian_links (student_id, guardian_id, relationship, is_primary) VALUES (?, ?, ?, ?)")
               ->execute([$studentId, $gid, $rel !== '' ? $rel : 'diger', $hasPrimary ? 0 : 1]);
        } elseif ($rel !== '' && $rel !== (string) $link['relationship']) {
            $db->prepare("UPDATE student_guardian_links SET relationship=? WHERE id=?")->execute([$rel, (int) $link['id']]);
        }
        return '';
    }

    // ----------------------------------------------------------------
    // PRIVATE: TAB VERİLERİ
    // ----------------------------------------------------------------

    private function fetchGeneralData(\PDO $db, int $id): array
    {
        StudentDefinitions::ensureSchema($db);
        $hasNoRem = SchemaCache::columnExists($db, 'student_guardian_links', StudentDefinitions::GUARDIAN_COL);
        $noRemSql = $hasNoRem ? ', COALESCE(sgl.no_payment_reminder, 0) AS no_payment_reminder' : ', 0 AS no_payment_reminder';
        $stmt = $db->prepare("
            SELECT u.id AS guardian_id, u.status AS guardian_status,
                   u.first_name, u.last_name, u.phone, u.email, sgl.relationship, sgl.is_primary{$noRemSql}
            FROM users u
            JOIN student_guardian_links sgl ON u.id = sgl.guardian_id
            WHERE sgl.student_id = ?
            ORDER BY sgl.is_primary DESC
        ");
        $stmt->execute([$id]);
        $canViewNotes = StudentNotes::canView();
        $notesReady   = $canViewNotes && StudentNotes::ready($db);
        return [
            'guardians'           => $stmt->fetchAll(),
            'canViewAdminNotes'   => $canViewNotes,
            'canEditAdminNotes'   => $canViewNotes && StudentNotes::canCreate(),
            'canDeleteAdminNotes' => $canViewNotes && StudentNotes::canDelete(),
            'adminNotesReady'     => $notesReady,
            'adminNotes'          => $notesReady ? StudentNotes::listForStudent($db, $id) : [],
        ];
    }

    private function fetchAttendance(\PDO $db, int $id): array
    {
        $stmt = $db->prepare("
            SELECT ar.status, ar.note, ar.late_minutes, a_sess.session_date,
                   cs.time_start, cs.time_end, cs.course_id, cs.teacher_id,
                   TRIM(CONCAT(COALESCE(t.first_name, ''), ' ', COALESCE(t.last_name, ''))) AS teacher_name,
                   c.name AS course_name, cl.name AS class_name
            FROM attendance_records ar
            JOIN attendance_sessions a_sess ON ar.session_id = a_sess.id
            LEFT JOIN class_schedules cs ON a_sess.schedule_id = cs.id
            LEFT JOIN courses c ON cs.course_id = c.id
            LEFT JOIN users t ON t.id = cs.teacher_id
            LEFT JOIN classes cl ON a_sess.class_id = cl.id
            WHERE ar.student_id = ?
            ORDER BY a_sess.session_date DESC, cs.time_start DESC, ar.id DESC
            LIMIT 5000
        ");
        $stmt->execute([$id]);
        $records = $stmt->fetchAll();

        // v110: her ders için veliye giden SMS (metin tıklanınca açılır)
        try {
            $nm = $db->prepare('SELECT first_name, last_name FROM users WHERE id = ?');
            $nm->execute([$id]);
            $u    = $nm->fetch() ?: ['first_name' => '', 'last_name' => ''];
            $name = trim($u['first_name'] . ' ' . $u['last_name']);
            // SMS'ler metindeki tarihe göre ayrılır: her kayıt yalnız kendi gününün SMS'lerine bakar
            $logs = [];
            foreach (SmsBatches::forStudent($db, $id, 1000) as $l) {
                if (preg_match('/\b\d{2}\.\d{2}\.\d{4}\b/', (string) ($l['message'] ?? ''), $m)) {
                    $logs[$m[0]][] = $l;
                }
            }
            foreach ($records as &$r) {
                $r['sms'] = AttendanceNotify::forLesson($logs[date('d.m.Y', (int) strtotime((string) $r['session_date']))] ?? [], $id, $name, (string) $r['session_date'], (string) $r['time_start'], (string) ($r['course_name'] ?? 'Ders'));
            }
            unset($r);
        } catch (\Throwable $e) {
            unset($r);
            $this->errorDetail($e, 'devamsizlik_sms');
        }

        $summary = ['present' => 0, 'absent' => 0, 'excused' => 0, 'late' => 0];
        // Kartlar listedeki kayıtları değil tüm kayıtları sayar (v82)
        $sum = $db->prepare("SELECT status, COUNT(*) FROM attendance_records WHERE student_id = ? GROUP BY status");
        $sum->execute([$id]);
        foreach ($sum->fetchAll(\PDO::FETCH_KEY_PAIR) as $status => $n) {
            if (isset($summary[$status])) {
                $summary[$status] = (int) $n;
            }
        }
        // Devamsızlık gün sayısı: en az bir dersten «gelmedi» yazıldığı farklı gün (v110)
        $days = $db->prepare("SELECT COUNT(DISTINCT s.session_date) FROM attendance_records ar JOIN attendance_sessions s ON s.id = ar.session_id
            WHERE ar.student_id = ? AND ar.status = 'absent'");
        $days->execute([$id]);
        $summary['absent_days'] = (int) $days->fetchColumn();

        // Ders bazlı devamsızlık: programdaki her ders (0 dahil) + programdan kalkmış ama devamsızlığı olan dersler.
        // Toplamı «Devamsızlık» kartıyla aynıdır.
        $by = $db->prepare("SELECT cs.course_id, c.name, COUNT(*) AS n FROM attendance_records ar JOIN attendance_sessions s ON s.id = ar.session_id
            LEFT JOIN class_schedules cs ON cs.id = s.schedule_id LEFT JOIN courses c ON c.id = cs.course_id
            WHERE ar.student_id = ? AND ar.status = 'absent' GROUP BY cs.course_id, c.name");
        $by->execute([$id]);
        $program  = $this->fetchSchedule($db, $id);
        $lessons  = array_merge(...array_values($program['scheduleByDay']));
        $byCourse = self::absenceByCourse($lessons, $by->fetchAll());
        // Öğretmen telefonu yalnız Öğretmenler ekranını görebilen idari personele
        $phones = [];
        if (!TeacherScope::applies() && Auth::roleGate(['admin', 'yonetici']) && Auth::can('teachers_read') && $lessons) {
            $tids = array_values(array_unique(array_filter(array_map(static fn (array $l): int => (int) $l['teacher_id'], $lessons))));
            if ($tids) {
                $ph = $db->prepare('SELECT id, phone FROM users WHERE id IN (' . implode(',', array_fill(0, count($tids), '?')) . ')');
                $ph->execute($tids);
                $phones = $ph->fetchAll(\PDO::FETCH_KEY_PAIR);
            }
        }

        return [
            'attendanceSummary' => $summary,
            'absenceByCourse'   => $byCourse,
            'attendanceData'    => self::attendanceData($records, $lessons, $phones) + ['cls' => $program['scheduleClass']],
        ];
    }

    /**
     * Devamsızlık sekmesinin tarayıcı verisi (v111, student-attendance.js): kayıtlar + ders bilgisi
     * (öğretmen, gün ve saatler güncel programdan; programdan kalkmış derste öğretmen yoklama kaydından).
     * @param array<int,array> $records  @param array<int,array> $lessons  @param array<int,string> $phones öğretmen => telefon
     * @return array{rows:array<int,array>,courses:array<int,array>}
     */
    public static function attendanceData(array $records, array $lessons, array $phones = []): array
    {
        $hm      = static fn ($t): string => substr((string) $t, 0, 5);
        $courses = [];
        $teacher = static function (array &$c, array $r) use ($phones): void {
            $tid  = (int) ($r['teacher_id'] ?? 0);
            $name = trim((string) ($r['teacher_name'] ?? ''));
            if ($tid > 0 && $name !== '') {
                $c['teachers'][$tid] ??= ['name' => $name, 'short' => (string) ($r['teacher_short'] ?? '')]
                    + (Phone::normalize((string) ($phones[$tid] ?? '')) !== null ? ['phone' => Phone::display($phones[$tid]), 'tel' => Phone::telHref($phones[$tid])] : []);
            }
        };
        foreach ($lessons as $l) {
            $cid = (int) $l['course_id'];
            $courses[$cid] ??= ['name' => (string) ($l['course_name'] ?: 'Ders belirtilmemiş'), 'teachers' => [], 'times' => []];
            $day = (int) $l['day_of_week'];
            $courses[$cid]['times'][$day] ??= ['day' => ScheduleGrid::DAYS[$day] ?? '', 'hours' => []];
            $courses[$cid]['times'][$day]['hours'][] = $hm($l['time_start']) . '–' . $hm($l['time_end']);
            $teacher($courses[$cid], $l);
        }
        $inProgram = $courses;
        $rows      = [];
        foreach ($records as $r) {
            $cid = (int) ($r['course_id'] ?? 0);
            $courses[$cid] ??= ['name' => (string) (($r['course_name'] ?? '') ?: 'Ders belirtilmemiş'), 'teachers' => [], 'times' => []];
            if (!isset($inProgram[$cid])) {
                $teacher($courses[$cid], $r);
            }
            $row = [
                'date' => substr((string) $r['session_date'], 0, 10), 'course' => $cid, 'cls' => (string) ($r['class_name'] ?? ''),
                'start' => $hm($r['time_start'] ?? ''), 'end' => $hm($r['time_end'] ?? ''), 'status' => (string) $r['status'],
            ];
            if ($r['status'] === 'late' && (int) ($r['late_minutes'] ?? 0) > 0) {
                $row['late'] = (int) $r['late_minutes'];
            }
            if (($note = trim((string) ($r['note'] ?? ''))) !== '') {
                $row['note'] = $note;
            }
            foreach ($r['sms'] ?? [] as $m) {
                [$label, $color] = SmsBatches::statusLabel($m);
                $row['sms'][]    = ['at' => dt_tr($m['created_at'] ?? ''), 'label' => $label, 'color' => $color, 'text' => (string) $m['message']];
            }
            $rows[] = $row;
        }
        foreach ($courses as &$c) {
            $c['teachers'] = array_values($c['teachers']);
            $c['times']    = array_values($c['times']);
        }
        unset($c);
        return ['rows' => $rows, 'courses' => $courses];
    }

    /**
     * @param array<int,array> $schedule program satırları (course_id, course_name)
     * @param array<int,array> $absences ders başına devamsızlık (course_id, name, n)
     * @return array<int,array{id:int,name:string,count:int}> çok devamsızlıktan aza, sonra ada göre
     */
    public static function absenceByCourse(array $schedule, array $absences): array
    {
        $out = [];
        foreach ($schedule as $r) {
            $out[(int) $r['course_id']] ??= ['id' => (int) $r['course_id'], 'name' => (string) ($r['course_name'] ?: 'Ders belirtilmemiş'), 'count' => 0];
        }
        foreach ($absences as $a) {
            $cid = (int) $a['course_id'];
            $out[$cid] ??= ['id' => $cid, 'name' => (string) ($a['name'] ?: 'Ders belirtilmemiş'), 'count' => 0];
            $out[$cid]['count'] += (int) $a['n'];
        }
        usort($out, static fn (array $a, array $b): int => $b['count'] <=> $a['count'] ?: strcmp($a['name'], $b['name']));
        return $out;
    }

    /** Ders Programı sekmesi (v110): öğrencinin çalışılan dönemdeki şubesinin yayındaki programı. */
    private function fetchSchedule(\PDO $db, int $id): array
    {
        if (!class_exists('ScheduleController', false)) {
            require_once __DIR__ . '/ScheduleController.php';
        }
        $termId = TermController::activeTermId();
        $enr    = ScheduleController::resolveStudentClass($db, $id, $termId);
        $rows   = [];
        if ($enr) {
            $termId = $enr['term_id'] ?: $termId;
            $rows   = ScheduleController::studentRows($db, $enr['class_id'], $termId, TermController::academicYear($termId) ?: ($enr['academic_year'] ?: null));
        }
        $byDay = [];
        foreach ($rows as $r) {
            $byDay[(int) $r['day_of_week']][] = $r;
        }
        return ['scheduleByDay' => $byDay, 'scheduleClass' => $enr['class_name'] ?? '', 'scheduleTerm' => (string) (TermController::termById((int) $termId)['name'] ?? '')];
    }

    private function fetchAssignments(\PDO $db, int $id): array
    {
        $stmt = $db->prepare("
            SELECT a.title, a.due_date, as_sub.submitted_at,
                   as_sub.score AS grade, c.name AS course_name
            FROM assignments a
            JOIN class_enrollments ce ON a.class_id = ce.class_id
            LEFT JOIN courses c ON a.course_id = c.id
            LEFT JOIN assignment_submissions as_sub
                ON a.id = as_sub.assignment_id AND as_sub.student_id = ?
            WHERE ce.student_id = ?
            ORDER BY a.due_date DESC
        ");
        $stmt->execute([$id, $id]);
        return ['assignments' => $stmt->fetchAll()];
    }

    private function fetchExamResults(\PDO $db, int $id): array
    {
        $stmt = $db->prepare("
            SELECT e.title, e.date_start, er.net_score AS total_score,
                   er.class_rank AS rank_in_exam, er.id AS result_id
            FROM exam_results er
            JOIN exams e ON er.exam_id = e.id
            WHERE er.student_id = ?
            ORDER BY e.date_start DESC
        ");
        $stmt->execute([$id]);
        $examResults = $stmt->fetchAll();

        // Ders netleri: sınav başına ayrı sorgu yerine tek sorgu (Aşama 4)
        $subsByResult = [];
        if ($examResults) {
            $ids = array_map(static fn(array $r): int => (int) $r['result_id'], $examResults);
            $s   = $db->prepare("SELECT result_id, subject_name, net FROM exam_subject_results WHERE result_id IN ("
                 . implode(',', array_fill(0, count($ids), '?')) . ")");
            $s->execute($ids);
            foreach ($s->fetchAll() as $sub) {
                $subsByResult[(int) $sub['result_id']][] = $sub['subject_name'] . ':' . $sub['net'];
            }
        }
        foreach ($examResults as &$er) {
            $er['subjects'] = implode('|', $subsByResult[(int) $er['result_id']] ?? []);
        }
        unset($er);

        return ['examResults' => $examResults];
    }

    private function fetchGuidanceNotes(\PDO $db, int $id): array
    {
        $confFilter = Auth::can('guidance_confidential')
            ? ''
            : ' AND (gn.is_confidential = 0 OR gn.is_confidential IS NULL)';

        $stmt = $db->prepare("
            SELECT gn.category, gn.session_type, gn.session_date, gn.note,
                   gn.follow_up_date, u.first_name AS counselor_first, u.last_name AS counselor_last
            FROM guidance_notes gn
            LEFT JOIN users u ON gn.counselor_id = u.id
            WHERE gn.student_id = ?{$confFilter}
            ORDER BY gn.session_date DESC
        ");
        $stmt->execute([$id]);
        return ['guidanceNotes' => $stmt->fetchAll()];
    }

    private function fetchFinance(\PDO $db, int $id): array
    {
        $stmt = $db->prepare("
            SELECT i.installment_no, c.notes AS contract_title,
                   i.due_date, i.amount, i.status,
                   (SELECT payment_date FROM payments p
                    WHERE p.installment_id = i.id ORDER BY p.id DESC LIMIT 1) AS payment_date
            FROM installments i
            JOIN contracts c ON i.contract_id = c.id
            WHERE i.student_id = ?
            ORDER BY i.due_date ASC
        ");
        $stmt->execute([$id]);
        $installments = $stmt->fetchAll();

        $totals = ['paid' => 0, 'pending' => 0, 'overdue' => 0];
        foreach ($installments as $inst) {
            if (isset($totals[$inst['status']])) {
                $totals[$inst['status']] += $inst['amount'];
            }
        }
        return ['financeTotals' => $totals, 'installments' => $installments];
    }

    // ----------------------------------------------------------------
    // PRIVATE: ÖĞRENCİ TAM VERİ
    // ----------------------------------------------------------------

    private function fetchStudentFull(\PDO $db, int $id): ?array
    {
        $stmt = $db->prepare("
            SELECT u.*, sp.*,
                   c.id AS class_id, c.name AS class_name,
                   ce.term_id AS current_term_id
            FROM users u
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes c ON c.id = ce.class_id
            WHERE u.id = ? AND u.role_id = " . Roles::student() . "
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        if (!$result) {
            return null;
        }
        $advId = isset($result['advisor_teacher_id']) ? (int) $result['advisor_teacher_id'] : 0;
        $result['advisor_teacher_name'] = $advId > 0 ? StudentDefinitions::teacherName($db, $advId) : null;
        return $result;
    }

    /** v56: Referans, Kurs Tipi, Danışman Öğretmen ve Alan Bölüm Dal alanlarını güvenli kaydeder. */
    private function saveExtraProfileFields(\PDO $db, int $userId): void
    {
        $sets   = [];
        $params = [];

        $textFields = [
            'reference_source' => 'reference_source',
            'course_type'      => 'course_type',
            'department_field' => 'department_field',
        ];
        foreach ($textFields as $postKey => $col) {
            if (array_key_exists($postKey, $_POST) && SchemaCache::columnExists($db, 'student_profiles', $col)) {
                $val = trim((string) $_POST[$postKey]);
                $sets[]   = "`{$col}` = ?";
                $params[] = $val !== '' ? mb_substr($val, 0, 150, 'UTF-8') : null;
            }
        }

        // Anne Adı / Baba Adı (v68, sözleşme; kolonlar `student_contract` kartıyla gelir)
        foreach (array_keys(StudentContract::PROFILE_COLUMNS) as $col) {
            if (array_key_exists($col, $_POST) && SchemaCache::columnExists($db, 'student_profiles', $col)) {
                $val = TrUpper::text((string) $_POST[$col]);
                $sets[]   = "`{$col}` = ?";
                $params[] = $val !== '' ? mb_substr($val, 0, 100, 'UTF-8') : null;
            }
        }

        if (array_key_exists('advisor_teacher_id', $_POST) && SchemaCache::columnExists($db, 'student_profiles', 'advisor_teacher_id')) {
            $advId = (int) $_POST['advisor_teacher_id'];
            $sets[]   = "`advisor_teacher_id` = ?";
            $params[] = $advId > 0 ? $advId : null;
        }

        if ($sets) {
            $params[] = $userId;
            $db->prepare("UPDATE student_profiles SET " . implode(', ', $sets) . " WHERE user_id = ?")
               ->execute($params);
        }
    }

    // ----------------------------------------------------------------
    // PRIVATE: KURUM NO ÜRET
    // ----------------------------------------------------------------

    private function generateStudentNo(\PDO $db): string
    {
        $prefix = "BT" . date('Y');
        $stmt   = $db->prepare(
            "SELECT student_number FROM student_profiles WHERE student_number LIKE ? ORDER BY student_number DESC LIMIT 1"
        );
        $stmt->execute([$prefix . '%']);
        $last = $stmt->fetchColumn();
        $num  = $last ? (int)substr($last, -4) + 1 : 1;
        return $prefix . str_pad((string)$num, 4, '0', STR_PAD_LEFT);
    }

    // ----------------------------------------------------------------
    // PRIVATE: VELİ KAYDET / BAĞLA (form POST verisiyle)
    // ----------------------------------------------------------------

    /**
     * Veli TC denetimi (v68): boş geçerli; doluysa 11 rakam, öğrencinin TC'si olamaz, iki veliye
     * aynı TC yazılamaz ve başka bir hesaba (aynı telefonlu veli dışında) ait olamaz.
     * Hata anahtarı `guardians` (veli kartlarının altında gösterilir).
     */
    private function guardianTcErrors(\PDO $db, string $studentTc): array
    {
        // handleGuardians ile aynı dolaşım: ilk 3 kart, sıra numarasıyla; telefonsuz kart kaydedilmez, denetlenmez
        $tcs    = array_values((array) ($_POST['veli_tc_no'] ?? []));
        $phones = array_values((array) ($_POST['veli_phone'] ?? []));
        $seen   = []; // TC => telefon
        foreach (array_slice($phones, 0, 3) as $i => $rawPhone) {
            $phone = Phone::clean((string) $rawPhone);
            $tc    = trim((string) ($tcs[$i] ?? ''));
            if (!$phone || $tc === '') {
                continue;
            }
            $no = $i + 1;
            if (($p = StudentContract::tcProblem($tc)) !== null) {
                return ['guardians' => "{$no}. veli: {$p}"];
            }
            if ($studentTc !== '' && $tc === $studentTc) {
                return ['guardians' => "{$no}. veli: TC öğrencinin TC'si ile aynı olamaz."];
            }
            if (isset($seen[$tc]) && $seen[$tc] !== $phone) {
                return ['guardians' => "{$no}. veli: aynı TC iki farklı veliye yazılamaz."];
            }
            $seen[$tc] = $phone;

            $st = $db->prepare("SELECT id FROM users WHERE phone IN (?, ?) AND role_id = " . Roles::guardian() . " LIMIT 1");
            $st->execute(Phone::eqParams($phone));
            $own = (int) $st->fetchColumn();
            $dup = $db->prepare("SELECT id FROM users WHERE tc_no = ? AND id != ? LIMIT 1");
            $dup->execute([$tc, $own]);
            if ($dup->fetchColumn()) {
                return ['guardians' => "{$no}. veli: bu TC kimlik numarası başka bir kullanıcıya ait (veli telefonu değiştiyse TC kutusunu da düzeltin)."];
            }
        }
        return [];
    }

    private function handleGuardians(\PDO $db, int $studentId, bool $isUpdate): void
    {
        $phones   = (array)($_POST['veli_phone']                ?? []);
        $fnames   = (array)($_POST['veli_first_name']           ?? []);
        $lnames   = (array)($_POST['veli_last_name']            ?? []);
        $rels     = (array)($_POST['veli_relationship']         ?? []);
        $primArr  = (array)($_POST['veli_is_primary']           ?? []);
        $noRemArr = (array)($_POST['veli_no_payment_reminder']  ?? []);
        $tcArr    = array_values((array)($_POST['veli_tc_no'] ?? [])); // guardianTcErrors ile aynı sıra

        // Eski tek-veli formatına fall-through
        if (!$phones && isset($_POST['veli_phone']) && !is_array($_POST['veli_phone'])) {
            return; // güvenli — eski excel import handleGuardian() ile ayrı işlenir
        }

        if (!$phones) return;

        if ($isUpdate) {
            $db->prepare("DELETE FROM student_guardian_links WHERE student_id = ?")->execute([$studentId]);
        }

        $hasPrimary  = false;
        $guardianIds = [];

        foreach (array_slice($phones, 0, 3) as $i => $rawPhone) {
            $phone = Phone::clean($rawPhone);
            if (!$phone) continue;

            $firstName = TrUpper::text(trim($fnames[$i] ?? ''));
            $lastName  = TrUpper::text(trim($lnames[$i] ?? ''));
            $rel       = $rels[$i] ?? 'diger';
            $isPrimary = (int)($primArr[$i] ?? 0);
            $noRem     = !empty($noRemArr[$i]) ? 1 : 0;
            $gTc       = trim((string) ($tcArr[$i] ?? ''));
            if ($isPrimary) $hasPrimary = true;

            // Mevcut veli bul (veli rolü)
            $stmt = $db->prepare("SELECT id FROM users WHERE phone IN (?, ?) AND role_id = " . Roles::guardian() . " LIMIT 1");
            $stmt->execute(Phone::eqParams($phone));
            $existingId = $stmt->fetchColumn();

            if ($existingId) {
                $guardianId = (int)$existingId;
                // Ad soyad güncelle (sadece dolu ise)
                if ($firstName || $lastName) {
                    $db->prepare("
                        UPDATE users
                        SET first_name = COALESCE(NULLIF(?, ''), first_name),
                            last_name  = COALESCE(NULLIF(?, ''), last_name)
                        WHERE id = ?
                    ")->execute([$firstName ?: null, $lastName ?: null, $guardianId]);
                }
            } else {
                // Yeni veli oluştur (v63: rastgele şifre; giriş bilgisi öğrenci kartında «Şifre paylaş» ile)
                $passHash = AccountPassword::unknownHash();
                $db->prepare("
                    INSERT INTO users (role_id, username, first_name, last_name, phone, password_hash, status, must_change_password)
                    VALUES (" . Roles::guardian() . ", ?, ?, ?, ?, ?, 'active', 1)
                ")->execute([$phone, $firstName ?: 'Veli', $lastName, $phone, $passHash]);
                $guardianId = (int)$db->lastInsertId();
            }

            // Veli TC (v68): yalnız doluysa yazılır (boş bırakılan mevcut değeri silmez); denetim guardianTcErrors'ta
            if ($gTc !== '' && StudentContract::tcProblem($gTc) === null) {
                $db->prepare("UPDATE users SET tc_no = ? WHERE id = ?")->execute([$gTc, $guardianId]);
            }

            $guardianIds[] = [$guardianId, $rel, $isPrimary, $noRem];
        }

        // Hiç öncelikli atanmamışsa ilk veliyi öncelikli yap
        if (!$hasPrimary && !empty($guardianIds)) {
            $guardianIds[0][2] = 1;
        }

        $hasNoRemCol = SchemaCache::columnExists($db, 'student_guardian_links', StudentDefinitions::GUARDIAN_COL);
        foreach ($guardianIds as [$gId, $gRel, $gPrimary, $gNoRem]) {
            if ($hasNoRemCol) {
                $db->prepare("
                    INSERT INTO student_guardian_links (student_id, guardian_id, relationship, is_primary, no_payment_reminder)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([$studentId, $gId, $gRel, $gPrimary, $gNoRem]);
            } else {
                $db->prepare("
                    INSERT INTO student_guardian_links (student_id, guardian_id, relationship, is_primary)
                    VALUES (?, ?, ?, ?)
                ")->execute([$studentId, $gId, $gRel, $gPrimary]);
            }
        }
    }

    // ----------------------------------------------------------------
    // PRIVATE: VELİ EKLE/GÜNCELLE (Excel import için)
    // ----------------------------------------------------------------

    private function upsertGuardianLink(\PDO $db, int $studentId, string $phone, string $firstName, string $lastName, string $rel, bool $isPrimary): void
    {
        $stmt = $db->prepare("SELECT id FROM users WHERE phone IN (?, ?) AND role_id = " . Roles::guardian() . " LIMIT 1");
        $stmt->execute(Phone::eqParams($phone));
        $guardianId = $stmt->fetchColumn();

        if (!$guardianId) {
            $passHash = AccountPassword::unknownHash(); // v63
            $db->prepare("
                INSERT INTO users (role_id, username, first_name, last_name, phone, password_hash, status, must_change_password)
                VALUES (" . Roles::guardian() . ", ?, ?, ?, ?, ?, 'active', 1)
            ")->execute([$phone, $firstName ?: 'Veli', $lastName, $phone, $passHash]);
            $guardianId = (int)$db->lastInsertId();
        }

        $lnk = $db->prepare("SELECT id FROM student_guardian_links WHERE student_id=? AND guardian_id=? LIMIT 1");
        $lnk->execute([$studentId, $guardianId]);
        if (!$lnk->fetch()) {
            $db->prepare("
                INSERT INTO student_guardian_links (student_id, guardian_id, relationship, is_primary)
                VALUES (?, ?, ?, ?)
            ")->execute([$studentId, $guardianId, $rel, $isPrimary ? 1 : 0]);
        }
    }

    // ----------------------------------------------------------------
    // PRIVATE: EXCEL'DEN ÖĞRENCİ OLUŞTUR
    // ----------------------------------------------------------------

    private function createStudentFromExcel(\PDO $db, array $data): int
    {
        $tc    = $data['tc_no'] ?? '';
        $phone = Phone::clean($data['phone'] ?? '');
        if (!$tc) throw new \Exception('TC No eksik');

        $passHash = AccountPassword::unknownHash(); // v63: «1234» / telefonun son 4 hanesi yok
        $emailVal = trim($data['email'] ?? '');

        $db->prepare("
            INSERT INTO users (role_id, tc_no, username, first_name, last_name, email, phone, password_hash, status, must_change_password, created_at)
            VALUES (" . Roles::student() . ", ?, ?, ?, ?, ?, ?, ?, 'active', 1, NOW())
        ")->execute([
            $tc, $tc,
            $data['first_name'] ?? 'İsimsiz',
            $data['last_name']  ?? '',
            $emailVal !== '' ? $emailVal : null,
            $phone ?: null,
            $passHash,
        ]);
        $uid = (int)$db->lastInsertId();

        $db->prepare("
            INSERT INTO student_profiles
                (user_id, student_number, school_grade, sube, school_name,
                 birth_date, gender, blood_type, city, district, address, health_notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $uid,
            $this->generateStudentNo($db),
            $data['school_grade'] ?? null,
            $data['sube']         ?? null,
            $data['school_name']  ?? null,
            $data['birth_date']   ?? null,
            $data['gender']       ?? null,
            $data['blood_type']   ?? null,
            $data['city']         ?? null,
            $data['district']     ?? null,
            $data['address']      ?? null,
            $data['health_notes'] ?? null,
        ]);

        return $uid;
    }

    // ----------------------------------------------------------------
    // PRIVATE: EXCEL KOLON HARİTALAMA
    // ----------------------------------------------------------------

    private function mapExcelColumns(array $headerRow): array
    {
        // Türkçe İ→i dönüşümü: mb_strtolower İ'yi i+combining dot (U+0307) yapar, strip et
        $headers = array_map(function($h) {
            $lower = mb_strtolower(trim($h), 'UTF-8');
            return str_replace("\xCC\x87", '', $lower); // combining dot above kaldır
        }, $headerRow);

        $map = [
            'tc'           => ['tc kimlik*', 'tc kimlik', 'tc no', 'tc_no', 'kimlik no'],
            'first_name'   => ['öğrenci adı*', 'öğrenci adı', 'ad', 'first_name', 'ad*'],
            'last_name'    => ['öğrenci soyadı*', 'öğrenci soyadı', 'soyad', 'last_name', 'soyad*'],
            'phone'        => ['öğrenci tlf.*', 'öğrenci tlf.', 'telefon', 'phone', 'gsm', 'cep'],
            'birth_date'   => ['doğum tarihi*', 'doğum tarihi', 'birth_date', 'dogum tarihi'],
            'email'        => ['e-posta', 'email', 'eposta'],
            'gender'       => ['cinsiyet (e/k)', 'cinsiyet'],
            'blood_type'   => ['kan grubu', 'blood_type'],
            'school_grade' => ['okul sınıfı', 'okul sinifi', 'sinif', 'sınıf', 'school_grade'],
            'sube'         => ['şube', 'sube'],
            'school_name'  => ['okul adı', 'okul adi', 'school_name'],
            'city'         => ['il', 'şehir', 'sehir'],
            'district'     => ['ilçe', 'ilce', 'district'],
            'address'      => ['açık adres', 'adres', 'address'],
            'health_notes' => ['sağlık notları', 'saglik notlari', 'health_notes'],
            'veli1_first'  => ['veli 1 adı', 'veli1 adi'],
            'veli1_last'   => ['veli 1 soyadı', 'veli1 soyadi'],
            'veli1_phone'  => ['veli 1 telefonu', 'veli1 telefon'],
            'veli1_rel'    => ['veli 1 yakınlık', 'veli1 yakinlik'],
            'veli2_first'  => ['veli 2 adı', 'veli2 adi'],
            'veli2_last'   => ['veli 2 soyadı', 'veli2 soyadi'],
            'veli2_phone'  => ['veli 2 telefonu', 'veli2 telefon'],
            'veli2_rel'    => ['veli 2 yakınlık', 'veli2 yakinlik'],
            'veli3_first'  => ['veli 3 adı', 'veli3 adi'],
            'veli3_last'   => ['veli 3 soyadı', 'veli3 soyadi'],
            'veli3_phone'  => ['veli 3 telefonu', 'veli3 telefon'],
            'veli3_rel'    => ['veli 3 yakınlık', 'veli3 yakinlik'],
        ];

        $col = [];
        foreach ($map as $key => $aliases) {
            $col[$key] = 9999; // varsayılan: bulunamadı
            foreach ($headers as $i => $h) {
                if (in_array($h, $aliases, true)) {
                    $col[$key] = $i;
                    break;
                }
            }
        }
        return $col;
    }

    // ----------------------------------------------------------------
    // PRIVATE: NORMALİZASYON YARDIMCILARI
    // ----------------------------------------------------------------

    private function normalizeGender(string $v): string
    {
        $v = strtolower(trim($v));
        if (in_array($v, ['e', 'erkek', 'male'], true))         return 'male';
        if (in_array($v, ['k', 'kız', 'kiz', 'female'], true)) return 'female';
        return '';
    }

    private function normalizeBloodType(string $v): string
    {
        return strtoupper(trim($v)); // kan grubu (ASCII sabit değer)
    }

    private function normalizeSchoolGrade(string $v): string
    {
        return StudentExcel::schoolGrade($v); // «12» → «12. Sınıf» (formdaki seçenek), v67
    }

    private function normalizeSube(string $v): string
    {
        return TrUpper::text(trim($v));
    }

    /**
     * Şube adına göre classes tablosunda bul, yoksa oluştur.
     * Boş string → null döner (pas geç).
     */
    private function resolveClassId(\PDO $db, string $className): ?int
    {
        $className = trim($className);
        if ($className === '') return null;

        // Çalışılan dönemin akademik yılı (sabit yıl yok): dönem adından, olmazsa takvimden türetilir
        $academicYear = TermController::academicYear();
        if ($academicYear === null) {
            $y  = (int) date('Y');
            $y0 = (int) date('n') >= 8 ? $y : $y - 1; // Eylül'de başlayan akademik takvim
            $academicYear = $y0 . '-' . ($y0 + 1);
        }

        // Excel aktarımında yüzlerce satır aynı şubeyi sorar: bulunan şube istek boyunca hatırlanır (Aşama 4).
        // Yalnızca SELECT ile bulunan (kalıcı) şube hatırlanır; bu satırda yeni oluşturulan hatırlanmaz,
        // çünkü satırın işlemi geri alınırsa o şube de geri alınır.
        static $found = [];
        $memoKey = mb_strtolower($className, 'UTF-8') . '|' . $academicYear;
        if (isset($found[$memoKey])) return $found[$memoKey];

        // İsme göre bul (case-insensitive) — yalnızca aynı akademik yılın şubesi (eski yılın aynı adlısı dönmez)
        $id = self::classIdInTerm($db, $className, $academicYear);
        if ($id) return $found[$memoKey] = $id;

        // Oluştur
        $db->prepare("
            INSERT INTO classes (name, academic_year, capacity, is_active, created_at)
            VALUES (?, ?, 30, 1, NOW())
        ")->execute([TrUpper::text($className), $academicYear]);
        $newId = (int) $db->lastInsertId(); // stamp() UPDATE çalıştırır; kimlik ondan önce okunur
        TermIsolation::stamp($db, 'classes', $newId, TermController::activeTermId());

        return $newId;
    }

    /**
     * Öğrenciyi bir şubeye kaydet (class_enrollments).
     * Zaten aynı şubedeyse bir şey yapmaz. Farklıysa eskisini kapatıp yenisini açar.
     */
    private function enrollStudentInClass(\PDO $db, int $studentId, int $classId): void
    {
        $termId = (int) (TermController::activeTermId() ?: TermController::findTermByDate());
        $this->syncEnrollmentForTerm($db, $studentId, $classId, $termId);
    }

    /**
     * Öğrencinin ($termId) dönemindeki şube kaydını $classId ile eşitler.
     * Diğer dönemlerdeki aktif kayıtlara DOKUNMAZ (erken kayıt mevcut dönemi kapatmaz).
     *
     *  - Bu dönemde zaten aynı şubede aktif kayıt varsa: değişiklik yok.
     *  - Aynı şubede, farklı/boş dönemli aktif kayıt varsa: kaydın term_id'si düzeltilir
     *    (yalnız dönem değiştirildiğinde de kaydedilir) — hedef dönemde zaten kaydı yoksa.
     *  - Aksi halde: yalnızca aynı dönemdeki (ve dönemsiz/eski) aktif kayıtlar kapatılır, yeni kayıt açılır.
     *  - $classId = 0 ise ve öğrencinin bu dönemde hiç kaydı yoksa şubesiz dönem kaydı açılır.
     */
    private function syncEnrollmentForTerm(\PDO $db, int $studentId, int $classId, int $termId): void
    {
        $tid = $termId > 0 && TermController::termById($termId) !== null ? $termId : null;

        if ($classId <= 0) {
            if ($tid !== null) {
                $has = $db->prepare("SELECT 1 FROM class_enrollments WHERE student_id=? AND term_id=? LIMIT 1");
                $has->execute([$studentId, $tid]);
                if (!$has->fetchColumn()) {
                    $db->prepare("INSERT INTO class_enrollments (student_id, class_id, term_id, enrolled_at) VALUES (?, NULL, ?, NOW())")
                       ->execute([$studentId, $tid]);
                }
            }
            return;
        }

        // Bu dönemde aynı şubede aktif kayıt var mı?
        $same = $db->prepare("
            SELECT id, term_id FROM class_enrollments
            WHERE student_id=? AND class_id=? AND left_at IS NULL
            ORDER BY (term_id <=> ?) DESC, id DESC LIMIT 1
        ");
        $same->execute([$studentId, $classId, $tid]);
        $row = $same->fetch();

        if ($row) {
            $rowTerm = $row['term_id'] !== null ? (int) $row['term_id'] : null;
            if ($rowTerm === $tid || $tid === null) {
                return; // zaten doğru dönemde kayıtlı
            }
            // Hedef dönemde başka kaydı yoksa mevcut kaydın dönemini düzelt
            $dup = $db->prepare("SELECT 1 FROM class_enrollments WHERE student_id=? AND term_id=? AND left_at IS NULL LIMIT 1");
            $dup->execute([$studentId, $tid]);
            if (!$dup->fetchColumn()) {
                $db->prepare("UPDATE class_enrollments SET term_id=? WHERE id=?")->execute([$tid, $row['id']]);
                return;
            }
        }

        // Yeni seçilen şube başka dönemin şubesi olamaz (v110). Eskiden öyle kaydedilmiş öğrenci yukarıda döner, engellenmez.
        $problem = $tid !== null ? TermIsolation::classTermProblem($db, $classId, $tid) : null;
        if ($problem !== null) {
            throw new \DomainException($problem);
        }

        // Yalnızca aynı dönemin (ve dönemsiz eski) aktif kayıtlarını kapat — diğer dönemlere dokunma
        $db->prepare("UPDATE class_enrollments SET left_at = CURDATE() WHERE student_id = ? AND left_at IS NULL AND (term_id <=> ? OR term_id IS NULL)")
           ->execute([$studentId, $tid]);

        $db->prepare("INSERT INTO class_enrollments (student_id, class_id, term_id, enrolled_at) VALUES (?, ?, ?, CURDATE())")
           ->execute([$studentId, $classId, $tid]);
    }

    private function normalizeRelationship(string $v): string
    {
        return StudentExcel::relationship($v) ?: 'diger'; // Türkçe harf duyarsız (v67)
    }
}
