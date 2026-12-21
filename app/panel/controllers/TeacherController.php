<?php
/**
 * TeacherController — Öğretmenler, toplu öğretmen ekleme ve «Şifre paylaş» (v23, Aşama 3)
 *
 * GET  /panel/ogretmenler               → index()        Öğretmen listesi + toplu ekleme (Excel / ekranda tablo)
 * GET  /panel/ogretmenler/sablon        → template()     Excel şablonu (.xlsx)
 * POST /panel/ogretmenler/excel         → excel()        Excel'i oku → önizleme tablosu (kaydetmez)
 * POST /panel/ogretmenler/onizle        → preview()      Ekrandaki tabloyu kontrol et (kaydetmez)
 * POST /panel/ogretmenler/kaydet        → store()        Geçerli satırları öğretmen hesabı olarak ekle
 * POST /panel/ogretmenler/{id}/brans    → updateBranches()
 * POST /panel/ogretmenler/{id}/duzenle  → update()       Kayıtlı öğretmeni düzenle (ad soyad, telefon, kullanıcı adı, branş, durum; v32)
 * POST /panel/kullanici/{id}/sifre-paylas → sharePassword()  (JSON; tüm kullanıcılar)
 *
 * Erişim: Süper Admin + Yönetici (özel roller RoleMiddleware'de users_* yetkisiyle).
 * Branşlar Dersler (courses) tanımından seçilir; teacher_bulk migrasyon kartı gerekir.
 */
class TeacherController extends PanelController
{
    private const URL = '/panel/ogretmenler';
    private const ROLES = ['admin', 'yonetici'];

    // ----------------------------------------------------------------
    // LİSTE + TOPLU EKLEME EKRANI
    // ----------------------------------------------------------------

    public function index(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_read');
        $db = Database::getInstance()->getConnection();

        $ready   = TeacherAccounts::ready($db);
        $courses = $this->courses($db);
        $search  = trim((string) $this->query('ara', ''));
        $passive = $this->query('durum', '') === 'pasif';

        // Excel / önizleme / kayıt sonrası oturumda bekleyen satırlar (tek seferlik)
        $pendingRows = $_SESSION['teacher_bulk_rows'] ?? null;
        $source      = $_SESSION['teacher_bulk_source'] ?? null;
        $createdIds  = $_SESSION['teacher_bulk_created'] ?? [];
        unset($_SESSION['teacher_bulk_rows'], $_SESSION['teacher_bulk_source'], $_SESSION['teacher_bulk_created']);

        $checked = null;
        if (is_array($pendingRows) && $pendingRows) {
            $checked = TeacherAccounts::validateRows(
                $pendingRows,
                TeacherAccounts::branchLookup($courses),
                $this->takenPhones($db)
            );
            // Kayıt sonrası geri dönen satırlarda "bu telefon zaten var" hatası yeni eklenenden gelebilir;
            // bu satırlar zaten kaydedilmemiş hatalı satırlardır, olduğu gibi gösterilir.
        }

        $teachers = $this->teachers($db, $search, $passive);
        $branches = TeacherAccounts::branchesFor($db, array_column($teachers, 'id'));

        $created = [];
        if ($createdIds) {
            $in = implode(',', array_fill(0, count($createdIds), '?'));
            $st = $db->prepare("SELECT id, first_name, last_name, username, phone FROM users WHERE id IN ($in) ORDER BY id");
            $st->execute(array_map('intval', $createdIds));
            $created = $st->fetchAll();
        }
        $createdBranches = TeacherAccounts::branchesFor($db, array_column($created, 'id'));

        $this->view('teachers/index', [
            'page_title'      => 'Öğretmenler',
            'ready'           => $ready,
            'courses'         => $courses,
            'teachers'        => $teachers,
            'branches'        => $branches,
            'search'          => $search,
            'passive'         => $passive,
            'passiveCount'    => $this->passiveCount($db),
            'checked'         => $checked,
            'source'          => $source,
            'created'         => $created,
            'createdBranches' => $createdBranches,
            'isAdmin'         => Auth::role() === 'admin',
            'canCreate'       => Auth::can('teachers_create'),
            'canUpdate'       => Auth::can('teachers_update'),
            'canSharePass'    => Auth::can('teachers_password_share'),
        ]);
    }

    // ----------------------------------------------------------------
    // EXCEL ŞABLONU & YÜKLEME
    // ----------------------------------------------------------------

    public function template(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_create');
        $db = Database::getInstance()->getConnection();
        $bytes = TeacherAccounts::templateXlsx(array_column($this->courses($db), 'name'));
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="ogretmen_sablon.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    public function excel(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_create');
        CSRF::verifyOrFail();
        $this->requireReady();

        $file = $_FILES['excel'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Dosya yüklenemedi. Lütfen şablonu doldurup tekrar seçin.');
            $this->redirect(self::URL . '#toplu');
        }
        if ((int) ($file['size'] ?? 0) > TeacherAccounts::MAX_FILE_BYTES) {
            $this->flash('error', 'Dosya en fazla 2 MB olabilir.');
            $this->redirect(self::URL . '#toplu');
        }
        if (strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'xlsx') {
            $this->flash('error', 'Yalnızca .xlsx (Excel) dosyası yükleyebilirsiniz. Şablonu indirip doldurun.');
            $this->redirect(self::URL . '#toplu');
        }
        try {
            $sheet = BurslulukInternal::readXlsxFirstSheet((string) $file['tmp_name']);
        } catch (\Throwable $e) {
            $this->flash('error', 'Excel dosyası okunamadı. Şablondaki biçimi kullanın.');
            $this->redirect(self::URL . '#toplu');
        }

        $rows = TeacherAccounts::rowsFromSheet($sheet);
        if (!$rows) {
            $this->flash('error', 'Dosyada öğretmen satırı bulunamadı.');
            $this->redirect(self::URL . '#toplu');
        }
        if (count($rows) > TeacherAccounts::MAX_ROWS) {
            $this->flash('error', 'Bir seferde en fazla ' . TeacherAccounts::MAX_ROWS . ' öğretmen eklenebilir; ilk ' . TeacherAccounts::MAX_ROWS . ' satır alındı.');
            $rows = array_slice($rows, 0, TeacherAccounts::MAX_ROWS);
        }

        $_SESSION['teacher_bulk_rows']   = $rows;
        $_SESSION['teacher_bulk_source'] = 'excel';
        $this->redirect(self::URL . '#toplu');
    }

    /** Ekrandaki tabloyu kaydetmeden kontrol eder. */
    public function preview(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_create');
        CSRF::verifyOrFail();
        $this->requireReady();

        $db = Database::getInstance()->getConnection();
        $rows = TeacherAccounts::rowsFromPost($_POST, $this->courseNames($db));
        if (!$rows) {
            $this->flash('error', 'Tabloda dolu satır yok.');
            $this->redirect(self::URL . '#toplu');
        }
        $_SESSION['teacher_bulk_rows']   = array_slice($rows, 0, TeacherAccounts::MAX_ROWS);
        $_SESSION['teacher_bulk_source'] = 'check';
        $this->redirect(self::URL . '#toplu');
    }

    // ----------------------------------------------------------------
    // KAYDET
    // ----------------------------------------------------------------

    public function store(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın
        $this->requireReady();

        $db      = Database::getInstance()->getConnection();
        $courses = $this->courses($db);
        $rows    = TeacherAccounts::rowsFromPost($_POST, $this->courseNames($db));
        if (!$rows) {
            $this->flash('error', 'Tabloda dolu satır yok.');
            $this->redirect(self::URL . '#toplu');
        }
        if (count($rows) > TeacherAccounts::MAX_ROWS) {
            $rows = array_slice($rows, 0, TeacherAccounts::MAX_ROWS);
        }

        $roleId = $this->teacherRoleId($db);
        if ($roleId === null) {
            $this->flash('error', 'Sistemde «ogretmen» rolü bulunamadı.');
            $this->redirect(self::URL);
        }

        $checked = TeacherAccounts::validateRows($rows, TeacherAccounts::branchLookup($courses), $this->takenPhones($db));
        $created = [];
        $invalid = [];

        try {
            $db->beginTransaction();
            $ins = $db->prepare("
                INSERT INTO users (username, password_hash, email, first_name, last_name, phone, tc_no, role_id, status, must_change_password, created_at)
                VALUES (?, ?, NULL, ?, ?, ?, NULL, ?, 'active', 1, NOW())
            ");
            foreach ($checked['rows'] as $r) {
                if ($r['errors']) {
                    $invalid[] = ['name' => $r['name'], 'phone' => $r['phone'], 'branches' => $r['branches']];
                    continue;
                }
                // Kimsenin bilmediği rastgele şifre; giriş bilgisi «Şifre paylaş» ile üretilip gönderilir.
                $ins->execute([
                    $r['phone_norm'],
                    password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                    $r['first_name'],
                    $r['last_name'],
                    $r['phone_norm'],
                    $roleId,
                ]);
                $uid = (int) $db->lastInsertId();
                TeacherAccounts::setBranches($db, $uid, $r['branch_ids']);
                $created[] = $uid;
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('TeacherController::store: ' . $e->getMessage());
            $this->flash('error', 'Öğretmenler kaydedilemedi; hiçbir satır eklenmedi. Lütfen tekrar deneyin.');
            $_SESSION['teacher_bulk_rows']   = $rows;
            $_SESSION['teacher_bulk_source'] = 'check';
            $this->redirect(self::URL . '#toplu');
        }

        if ($created) {
            AuditService::log('TEACHER_BULK_CREATE', 'users', 'user', null, null, [
                'count'    => count($created),
                'user_ids' => $created,
                'skipped'  => count($invalid),
            ]);
        }

        $_SESSION['teacher_bulk_created'] = $created;
        if ($invalid) {
            $_SESSION['teacher_bulk_rows']   = $invalid;
            $_SESSION['teacher_bulk_source'] = 'left';
        }
        $msg = count($created) . ' öğretmen eklendi.';
        if ($invalid) {
            $msg .= ' ' . count($invalid) . ' satır hatalı olduğu için eklenmedi; aşağıda nedenleriyle duruyor.';
        }
        $this->flash($created ? 'success' : 'error', $created ? $msg : 'Hiçbir satır eklenmedi; hatalı satırları düzeltin.');
        $this->redirect(self::URL . ($created ? '#eklenenler' : '#toplu'));
    }

    // ----------------------------------------------------------------
    // MEVCUT ÖĞRETMENİN BRANŞLARI
    // ----------------------------------------------------------------

    public function updateBranches(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_update');
        CSRF::verifyOrFail();
        $this->requireReady();

        $db  = Database::getInstance()->getConnection();
        $uid = (int) ($params['id'] ?? 0);
        $target = $this->userWithFamily($db, $uid);
        if (!$target || $target['family'] !== 'ogretmen') {
            $this->flash('error', 'Öğretmen bulunamadı.');
            $this->redirect(self::URL);
        }

        $valid = array_map('intval', array_column($this->courses($db), 'id'));
        $ids = array_values(array_intersect(array_map('intval', (array) ($_POST['branches'] ?? [])), $valid));
        if (!$ids) {
            $this->flash('error', 'En az bir branş seçin.');
            $this->redirect(self::URL);
        }
        $old = array_keys(TeacherAccounts::branchesFor($db, [$uid])[$uid] ?? []);
        TeacherAccounts::setBranches($db, $uid, $ids);
        AuditService::log('TEACHER_BRANCH_UPDATE', 'users', 'user', $uid, ['course_ids' => $old], ['course_ids' => $ids]);

        $this->flash('success', $target['first_name'] . ' ' . $target['last_name'] . ' için branşlar güncellendi.');
        $this->redirect(self::URL);
    }

    // ----------------------------------------------------------------
    // KAYITLI ÖĞRETMENİ DÜZENLE (v32)
    // ----------------------------------------------------------------

    public function update(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_update');
        CSRF::verifyOrFail();

        $db  = Database::getInstance()->getConnection();
        $uid = (int) ($params['id'] ?? 0);
        $target = $this->userWithFamily($db, $uid);
        if (!$target || $target['family'] !== 'ogretmen') {
            $this->flash('error', 'Öğretmen bulunamadı.');
            $this->redirect(self::URL);
        }
        if ($uid === (int) Auth::id()) {
            $this->flash('error', 'Kendi hesabınızı Profil ekranından düzenleyin.');
            $this->redirect(self::URL);
        }

        $ready   = TeacherAccounts::ready($db);
        $courses = $ready ? $this->courses($db) : [];
        $res = TeacherAccounts::validateEdit(
            [
                'name'           => (string) ($_POST['name'] ?? ''),
                'phone'          => (string) ($_POST['phone'] ?? ''),
                'phone_username' => !empty($_POST['phone_username']),
                'status'         => (string) ($_POST['status'] ?? 'active'),
                'branches'       => (array) ($_POST['branches'] ?? []),
            ],
            (string) $target['username'],
            $this->takenPhones($db, $uid),
            array_map('intval', array_column($courses, 'id')),
            (bool) $courses
        );
        $back = self::URL . ($target['status'] !== 'active' ? '?durum=pasif' : '');
        if ($res['errors']) {
            $this->flash('error', trim($target['first_name'] . ' ' . $target['last_name']) . ': ' . implode(' ', $res['errors']));
            $this->redirect($back);
        }

        $oldBranches = $courses ? array_keys(TeacherAccounts::branchesFor($db, [$uid])[$uid] ?? []) : [];
        $old = [
            'first_name' => (string) $target['first_name'],
            'last_name'  => (string) $target['last_name'],
            'phone'      => (string) ($target['phone'] ?? ''),
            'username'   => (string) $target['username'],
            'status'     => (string) $target['status'],
        ];
        $new = [
            'first_name' => $res['first_name'],
            'last_name'  => $res['last_name'],
            'phone'      => (string) ($res['phone'] ?? ''),
            'username'   => $res['username'],
            'status'     => $res['status'],
        ];

        try {
            $db->beginTransaction();
            $db->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ?, username = ?, status = ? WHERE id = ?")
               ->execute([$new['first_name'], $new['last_name'], $new['phone'] !== '' ? $new['phone'] : null, $new['username'], $new['status'], $uid]);
            if ($courses) {
                TeacherAccounts::setBranches($db, $uid, $res['branch_ids']);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('TeacherController::update: ' . $e->getMessage());
            $this->flash('error', 'Öğretmen kaydedilemedi. Kullanıcı adı ya da telefon başka bir hesapta olabilir.');
            $this->redirect($back);
        }

        // Pasife alınan ya da kullanıcı adı değişen öğretmenin açık oturumları kapanır
        if ($new['status'] !== $old['status'] || $new['username'] !== $old['username']) {
            Auth::revokeUserSessions($uid);
        }

        $changed = array_keys(array_diff_assoc($new, $old));
        $oldLog = array_intersect_key($old, array_flip($changed));
        $newLog = array_intersect_key($new, array_flip($changed));
        if ($courses && $oldBranches != $res['branch_ids']) {
            $oldLog['course_ids'] = $oldBranches;
            $newLog['course_ids'] = $res['branch_ids'];
        }
        if ($newLog) {
            AuditService::log('TEACHER_UPDATE', 'users', 'user', $uid, $oldLog, $newLog);
        }

        $name = trim($new['first_name'] . ' ' . $new['last_name']);
        if (!$newLog) {
            $this->flash('success', $name . ' için değişiklik yok.');
        } elseif ($new['status'] === 'passive' && $old['status'] !== 'passive') {
            $this->flash('success', $name . ' pasife alındı; açık oturumları kapatıldı. Pasif öğretmenler «Pasifler» listesinde.');
        } else {
            $this->flash('success', $name . ' güncellendi.' . ($new['username'] !== $old['username'] ? ' Yeni kullanıcı adı: ' . $new['username'] . '.' : ''));
        }
        $this->redirect(self::URL . ($new['status'] === 'passive' ? '?durum=pasif' : ''));
    }

    // ----------------------------------------------------------------
    // ŞİFRE PAYLAŞ (tüm kullanıcılar)
    // ----------------------------------------------------------------

    public function sharePassword(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('teachers_password_share');
        CSRF::verifyOrFail();
        header('Cache-Control: no-store, max-age=0');

        $db  = Database::getInstance()->getConnection();
        $uid = (int) ($params['id'] ?? 0);
        $target = $this->userWithFamily($db, $uid);
        if (!$target) {
            $this->jsonError('Kullanıcı bulunamadı.', 404);
        }

        $deny = TeacherAccounts::shareDenyReason(
            $this->actorFamily(),
            $target['family'],
            $uid === (int) Auth::id(),
            (string) $target['status']
        );
        if ($deny !== null) {
            $this->jsonError($deny, 403);
        }

        // Geçici şifre eski varsayılana (telefonun son 4 hanesi) denk gelmesin: o şifreyle giriş reddedilir (v63)
        $password = AccountPassword::tempPasswordFor(
            isset($target['phone']) ? (string) $target['phone'] : null,
            [TeacherAccounts::class, 'generateTempPassword']
        );
        $hasExpiry = TeacherAccounts::hasTempExpiry($db);
        $expiresAt = date('Y-m-d H:i:s', time() + TeacherAccounts::TEMP_HOURS * 3600);

        if ($hasExpiry) {
            $db->prepare("UPDATE users SET password_hash = ?, must_change_password = 1, temp_password_expires_at = ? WHERE id = ?")
               ->execute([password_hash($password, PASSWORD_DEFAULT), $expiresAt, $uid]);
        } else {
            $db->prepare("UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?")
               ->execute([password_hash($password, PASSWORD_DEFAULT), $uid]);
        }
        Auth::revokeUserSessions($uid);
        LoginGuard::clearAccountFails($uid); // yeni geçici şifre: hatalı deneme sayacı sıfırdan başlar

        // Denetim günlüğü: şifre ASLA yazılmaz
        AuditService::log('USER_PASSWORD_SHARE', 'users', 'user', $uid, null, [
            'channel'    => 'whatsapp_manual',
            'expires_at' => $hasExpiry ? $expiresAt : null,
        ]);

        $username = (string) $target['username'];
        $message  = TeacherAccounts::shareMessage((string) $target['first_name'], $username, $password, $this->loginUrl());
        $phone    = (string) ($target['phone'] ?? '');

        $this->json([
            'success'    => true,
            'name'       => trim($target['first_name'] . ' ' . $target['last_name']),
            'username'   => $username,
            'password'   => $password,
            'phone'      => TeacherAccounts::normalizePhone($phone) !== null ? TeacherAccounts::displayPhone($phone) : null,
            'message'    => $message,
            'wa_url'     => TeacherAccounts::whatsappUrl($phone, $message),
            'wa_web_url' => TeacherAccounts::whatsappWebUrl($phone, $message),
            'expires'    => $hasExpiry ? date('d.m.Y H:i', strtotime($expiresAt)) : null,
        ]);
    }

    // ----------------------------------------------------------------
    // YARDIMCILAR
    // ----------------------------------------------------------------

    private function requireReady(): void
    {
        $db = Database::getInstance()->getConnection();
        if (!TeacherAccounts::ready($db)) {
            $this->flash('error', 'Önce Süper Admin → Migrasyon Merkezi\'nden «Toplu Öğretmen & Şifre Paylaş» kartını çalıştırın.');
            $this->redirect(self::URL);
        }
    }

    /** Branş listesi: aktif dersler. */
    private function courses(\PDO $db): array
    {
        try {
            return $db->query("SELECT id, name, code FROM courses WHERE is_active = 1 ORDER BY name")->fetchAll();
        } catch (\Throwable $e) {
            return $db->query("SELECT id, name, code FROM courses ORDER BY name")->fetchAll();
        }
    }

    /** @return array<int,string> */
    private function courseNames(\PDO $db): array
    {
        $out = [];
        foreach ($this->courses($db) as $c) {
            $out[(int) $c['id']] = (string) $c['name'];
        }
        return $out;
    }

    private function teacherRoleId(\PDO $db): ?int
    {
        $id = $db->query("SELECT id FROM roles WHERE name = 'ogretmen' LIMIT 1")->fetchColumn();
        return $id ? (int) $id : null;
    }

    private function hasBaseRole(\PDO $db): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $st = $db->prepare("SHOW COLUMNS FROM roles LIKE ?");
                $st->execute(['base_role']);
                $has = (bool) $st->fetch();
            } catch (\Throwable $e) {
                $has = false;
            }
        }
        return $has;
    }

    /**
     * Kullanılmış telefonlar: tüm kullanıcı adları + öğretmen hesaplarının telefonları (05XXXXXXXXX).
     * Velinin aynı telefonu olması öğretmen hesabı açmaya engel değildir.
     * @return array<string,true>
     */
    private function takenPhones(\PDO $db, int $exceptUserId = 0): array
    {
        $base = $this->hasBaseRole($db) ? 'r.base_role' : 'NULL';
        $taken = [];
        $st = $db->prepare("SELECT u.username, u.phone, r.name AS role_name, {$base} AS role_base FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id <> ?");
        $st->execute([$exceptUserId]);
        foreach ($st as $row) {
            $u = TeacherAccounts::normalizePhone((string) $row['username']);
            if ($u !== null) {
                $taken[$u] = true;
            }
            if (TeacherAccounts::roleFamily((string) $row['role_name'], $row['role_base']) === 'ogretmen') {
                $p = TeacherAccounts::normalizePhone((string) ($row['phone'] ?? ''));
                if ($p !== null) {
                    $taken[$p] = true;
                }
            }
        }
        return $taken;
    }

    /** Öğretmen rolü (veya öğretmen ailesinden özel rol) kullanıcıları. */
    private function teachers(\PDO $db, string $search, bool $passive = false): array
    {
        $baseCond = $this->hasBaseRole($db) ? " OR r.base_role = 'ogretmen'" : '';
        $where = "(r.name = 'ogretmen'{$baseCond}) AND " . ($passive ? "u.status <> 'active'" : "u.status = 'active'");
        $binds = [];
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where .= " AND (CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.username LIKE ? OR u.phone LIKE ?)";
            $binds = [$like, $like, $like];
        }
        $st = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.username, u.phone, u.status, u.last_login_at, u.must_change_password
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE {$where}
            ORDER BY u.first_name, u.last_name
            LIMIT 500
        ");
        $st->execute($binds);
        return $st->fetchAll();
    }

    /** Pasif (aktif olmayan) öğretmen sayısı. */
    private function passiveCount(\PDO $db): int
    {
        $baseCond = $this->hasBaseRole($db) ? " OR r.base_role = 'ogretmen'" : '';
        try {
            return (int) $db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE (r.name = 'ogretmen'{$baseCond}) AND u.status <> 'active'")->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Kullanıcı + rol ailesi. */
    private function userWithFamily(\PDO $db, int $uid): ?array
    {
        if ($uid < 1) {
            return null;
        }
        $base = $this->hasBaseRole($db) ? 'r.base_role' : 'NULL';
        $st = $db->prepare("
            SELECT u.id, u.username, u.first_name, u.last_name, u.phone, u.status, r.name AS role_name, {$base} AS role_base
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? LIMIT 1
        ");
        $st->execute([$uid]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }
        $row['family'] = TeacherAccounts::roleFamily((string) $row['role_name'], $row['role_base']);
        return $row;
    }

    /** Oturumdaki kullanıcının rol ailesi. */
    private function actorFamily(): string
    {
        $user = Auth::user() ?? [];
        return TeacherAccounts::roleFamily((string) (Auth::role() ?? ''), $user['base_role'] ?? ($_SESSION['auth']['base_role'] ?? null));
    }

    /** Mesajdaki giriş adresi: https://alanadi/panel */
    private function loginUrl(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'bilgetercih.com'));
        if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/', $host)) {
            $host = 'bilgetercih.com';
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || !str_starts_with($host, 'localhost');
        return ($https ? 'https://' : 'http://') . $host . (defined('APP_BASE') ? APP_BASE : '') . '/panel';
    }
}
