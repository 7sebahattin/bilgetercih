<?php
class AdminController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole('admin');
        $db     = Database::getInstance()->getConnection();
        $termId = TermController::activeTermId();

        // Rol bazlı kullanıcı sayıları
        $users = $db->query("
            SELECT r.label, r.color_hex, COUNT(u.id) AS cnt
            FROM roles r
            LEFT JOIN users u ON u.role_id = r.id AND u.status = 'active'
            GROUP BY r.id ORDER BY r.sort_order
        ")->fetchAll();

        // Son 10 audit log
        $logs = $db->query("
            SELECT al.*, u.first_name, u.last_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            ORDER BY al.created_at DESC LIMIT 10
        ")->fetchAll();

        // Toplam aktif öğrenci (döneme göre)
        $studStmt = $db->prepare("
            SELECT COUNT(DISTINCT u.id) FROM users u
            JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            WHERE u.role_id = 7 AND u.status = 'active'
              AND (:tid1 IS NULL OR ce.term_id = :tid2)
        ");
        $studStmt->execute([':tid1' => $termId, ':tid2' => $termId]);
        $totalStudents = (int) $studStmt->fetchColumn();

        // Toplam bekleyen taksit (döneme göre)
        $pendStmt = $db->prepare("
            SELECT COUNT(*) FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            WHERE i.status IN ('pending','overdue')
              AND (:tid1 IS NULL OR ct.term_id = :tid2)
        ");
        $pendStmt->execute([':tid1' => $termId, ':tid2' => $termId]);
        $pendingInstall = (int) $pendStmt->fetchColumn();

        // Geciken taksit (döneme göre)
        $overStmt = $db->prepare("
            SELECT COUNT(*) FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            WHERE i.status = 'overdue'
              AND (:tid1 IS NULL OR ct.term_id = :tid2)
        ");
        $overStmt->execute([':tid1' => $termId, ':tid2' => $termId]);
        $overdueInstall = (int) $overStmt->fetchColumn();

        $this->view('admin/dashboard', [
            'page_title'     => 'Sistem Dashboard',
            'users'          => $users,
            'logs'           => $logs,
            'totalStudents'  => $totalStudents,
            'pendingInstall' => $pendingInstall,
            'overdueInstall' => $overdueInstall,
            'totalUsers'     => array_sum(array_column($users, 'cnt')),
        ]);
    }

    public function users(array $params = []): void
    {
        Auth::requireRole('admin');
        $db   = Database::getInstance()->getConnection();
        $pag  = $this->paginate(25);

        $search  = trim($this->query('ara', ''));
        $roleId  = (int) $this->query('rol', 0);
        $status  = $this->query('durum', 'active');

        $where = [];
        $binds = [];

        // Durum filtresi
        if ($status === 'all') {
            // tüm durumlar
        } elseif ($status === 'passive') {
            $where[] = "u.status = 'passive'";
        } elseif ($status === 'suspended') {
            $where[] = "u.status = 'suspended'";
        } else {
            $where[] = "u.status = 'active'";
        }

        // Rol filtresi
        if ($roleId > 0) {
            $where[] = 'u.role_id = :rid';
            $binds[':rid'] = $roleId;
        }

        // Ad/soyad/TC arama
        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR u.username LIKE :s OR CONCAT(u.first_name,' ',u.last_name) LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("SELECT COUNT(*) FROM users u $whereStr");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT u.*, r.name AS role_name, r.label AS role_label, r.color_hex
            FROM users u JOIN roles r ON r.id = u.role_id
            $whereStr
            ORDER BY u.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $users = $stmt->fetchAll();

        $passiveCount    = (int) $db->query("SELECT COUNT(*) FROM users WHERE status = 'passive'")->fetchColumn();
        $suspendedCount  = (int) $db->query("SELECT COUNT(*) FROM users WHERE status = 'suspended'")->fetchColumn();
        $pag['total_pages'] = (int) ceil($total / $pag['limit']);

        $roles = $db->query("SELECT id, name, label FROM roles ORDER BY sort_order")->fetchAll();

        $this->view('admin/users', [
            'page_title'     => 'Kullanıcı Yönetimi',
            'users'          => $users,
            'total'          => $total,
            'page'           => $pag,
            'passiveCount'   => $passiveCount,
            'suspendedCount' => $suspendedCount,
            'roles'          => $roles,
            'search'         => $search,
            'roleId'         => $roleId,
            'statusFilter'   => $status,
        ]);
    }

    public function logs(array $params = []): void
    {
        Auth::requireRole('admin');
        $db   = Database::getInstance()->getConnection();
        $page = $this->paginate(50);

        $logStmt = $db->prepare("
            SELECT al.*, u.first_name, u.last_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            ORDER BY al.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $logStmt->bindValue(':limit',  $page['limit'],  \PDO::PARAM_INT);
        $logStmt->bindValue(':offset', $page['offset'], \PDO::PARAM_INT);
        $logStmt->execute();
        $logs = $logStmt->fetchAll();

        $total = (int) $db->query("SELECT COUNT(*) FROM audit_logs")->fetchColumn();
        $totalPages = (int) ceil($total / $page['limit']);
        $page['total_pages'] = $totalPages;

        $this->view('admin/logs', [
            'page_title' => 'Sistem Logları',
            'logs'       => $logs,
            'total'      => $total,
            'totalPages' => $totalPages,
            'page'       => $page,
        ]);
    }

    private function managedSettings(): array
    {
        return [
            'attendance_auto_sms' => [
                'setting_key'   => 'attendance_auto_sms',
                'setting_value' => '0',
                'setting_group' => 'yoklama',
                'label'         => 'Yoklamada Devamsız Veliye Otomatik SMS',
                'description'   => 'Yoklamada gelmedi olarak işaretlenen öğrencilerin velilerine otomatik SMS gönderir.',
                'input_type'    => 'checkbox',
                'is_secret'     => 0,
            ],
        ];
    }

    public function settings(array $params = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();
        $settings = $db->query(
            "SELECT * FROM system_settings WHERE is_secret = 0 ORDER BY setting_group, setting_key"
        )->fetchAll();

        $managed = $this->managedSettings();
        $found   = [];
        $grouped = [];

        foreach ($settings as $s) {
            $key = (string) ($s['setting_key'] ?? '');
            if (isset($managed[$key])) {
                $found[$key] = true;
                $s['input_type'] = $managed[$key]['input_type'];
                if (empty($s['label']) || $s['label'] === $key) {
                    $s['label'] = $managed[$key]['label'];
                }
                if (empty($s['description'])) {
                    $s['description'] = $managed[$key]['description'];
                }
            }
            $group = (string) ($s['setting_group'] ?? 'general');
            $grouped[$group][] = $s;
        }

        foreach ($managed as $key => $meta) {
            if (empty($found[$key])) {
                $grouped[$meta['setting_group']][] = $meta;
            }
        }

        $this->view('admin/settings', ['page_title' => 'Sistem Ayarları', 'grouped' => $grouped]);
    }

    public function updateSettings(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $db = Database::getInstance()->getConnection();

        $oldSettingsRows = $db->query("SELECT setting_key, setting_value, is_secret FROM system_settings")->fetchAll();
        $oldMap    = [];
        $secretMap = [];
        foreach ($oldSettingsRows as $sr) {
            $oldMap[$sr['setting_key']]    = (string) ($sr['setting_value'] ?? '');
            $secretMap[$sr['setting_key']] = !empty($sr['is_secret']);
        }

        try {
            $tableCols = $db->query("SHOW COLUMNS FROM system_settings")->fetchAll(\PDO::FETCH_COLUMN);
            if (!is_array($tableCols)) {
                $tableCols = ['setting_key', 'setting_value', 'setting_group', 'label'];
            }
        } catch (\Throwable $e) {
            $tableCols = ['setting_key', 'setting_value', 'setting_group', 'label'];
        }
        $hasUpdatedBy = in_array('updated_by', $tableCols, true);

        $managed    = $this->managedSettings();
        $oldChanged = [];
        $newChanged = [];

        foreach ($_POST as $key => $value) {
            if (str_starts_with((string) $key, '_')) continue;

            $isManaged = isset($managed[$key]);
            $exists    = array_key_exists($key, $oldMap);
            if (!$exists && !$isManaged) {
                continue;
            }

            $val = trim((string) $value);
            if ($key === 'attendance_auto_sms') {
                $val = in_array(strtolower($val), ['1', 'on', 'true'], true) ? '1' : '0';
            }

            if ($isManaged) {
                $meta = $managed[$key];
                $row  = [
                    'setting_key'   => $key,
                    'setting_value' => $val,
                    'setting_group' => $meta['setting_group'],
                    'label'         => $meta['label'],
                    'description'   => $meta['description'],
                    'input_type'    => $meta['input_type'],
                    'is_secret'     => $meta['is_secret'],
                    'updated_by'    => Auth::id(),
                ];

                $insertCols = [];
                $insertVals = [];
                foreach ($row as $col => $colVal) {
                    if (in_array($col, $tableCols, true)) {
                        $insertCols[] = "`{$col}`";
                        $insertVals[] = $colVal;
                    }
                }
                $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
                $updateParts  = ['setting_value = VALUES(setting_value)'];
                if ($hasUpdatedBy) {
                    $updateParts[] = 'updated_by = VALUES(updated_by)';
                }
                $sql = 'INSERT INTO system_settings (' . implode(', ', $insertCols) . ") VALUES ({$placeholders}) ON DUPLICATE KEY UPDATE " . implode(', ', $updateParts);
                $db->prepare($sql)->execute($insertVals);
            } else {
                if ($hasUpdatedBy) {
                    $db->prepare("UPDATE system_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?")
                       ->execute([$val, Auth::id(), $key]);
                } else {
                    $db->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?")
                       ->execute([$val, $key]);
                }
            }

            $prevVal = $exists ? $oldMap[$key] : null;
            if ($prevVal !== $val) {
                if (!empty($secretMap[$key])) {
                    $oldChanged[$key] = '***';
                    $newChanged[$key] = '***';
                } else {
                    $oldChanged[$key] = $prevVal;
                    $newChanged[$key] = $val;
                }
            }
        }

        if (class_exists('AuditService') && !empty($newChanged)) {
            AuditService::log('SETTINGS_UPDATE', 'settings', 'system_settings', null, $oldChanged, $newChanged);
        }

        $this->flash('success', 'Ayarlar kaydedildi.');
        $this->redirect('/panel/admin/ayarlar');
    }

    public function createUser(array $p = []): void
    {
        Auth::requireRole('admin');
        $this->view('admin/user_form', ['page_title' => 'Yeni Kullanıcı', 'editUser' => null]);
    }

    public function storeUser(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $db = Database::getInstance()->getConnection();

        $errors = [];
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $email    = trim($_POST['email'] ?? '') ?: null;
        $roleId   = (int)($_POST['role_id'] ?? 0);

        if (!$username) $errors[] = 'Kullanıcı adı zorunlu.';
        if (strlen($password) < 4) $errors[] = 'Şifre en az 4 karakter olmalı.';
        if ($roleId < 1) $errors[] = 'Rol seçilmedi.';

        if (empty($errors)) {
            $exists = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $exists->execute([$username]);
            if ($exists->fetchColumn() > 0) $errors[] = 'Bu kullanıcı adı zaten kullanılıyor.';
        }

        if (!empty($errors)) {
            $this->flash('error', implode(' ', $errors));
            $this->redirect('/panel/admin/kullanici/yeni');
            return;
        }

        $db->prepare("
            INSERT INTO users (username, password_hash, email, first_name, last_name, phone, role_id, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ")->execute([
            $username,
            password_hash($password, PASSWORD_DEFAULT),
            $email,
            trim($_POST['first_name'] ?? ''),
            trim($_POST['last_name']  ?? ''),
            trim($_POST['phone']      ?? '') ?: null,
            $roleId,
            $_POST['status'] ?? 'active',
        ]);
        $newUserId = (int) $db->lastInsertId();

        if (class_exists('AuditService')) {
            AuditService::log('USER_CREATE', 'users', 'user', $newUserId ?: null, null, [
                'username'   => $username,
                'first_name' => trim($_POST['first_name'] ?? ''),
                'last_name'  => trim($_POST['last_name']  ?? ''),
                'email'      => $email,
                'role_id'    => $roleId,
                'status'     => $_POST['status'] ?? 'active',
            ]);
        }

        $this->flash('success', 'Kullanıcı oluşturuldu.');
        $this->redirect('/panel/admin/kullanicilar');
    }

    public function editUser(array $p = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();
        $user = $db->prepare("SELECT * FROM users WHERE id = ?");
        $user->execute([$p['id']]);
        $editUser = $user->fetch();
        if (!$editUser) { $this->redirect('/panel/admin/kullanicilar'); return; }
        $this->view('admin/user_form', ['page_title' => 'Kullanıcı Düzenle', 'editUser' => $editUser]);
    }

    public function updateUser(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $db  = Database::getInstance()->getConnection();
        $uid = (int)$p['id'];

        $fields = [
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name'  => trim($_POST['last_name']  ?? ''),
            'email'      => trim($_POST['email']      ?? '') ?: null,
            'phone'      => trim($_POST['phone']      ?? '') ?: null,
            'role_id'    => (int)($_POST['role_id']   ?? 0),
            'status'     => $_POST['status'] ?? 'active',
        ];

        // Username uniqueness check
        $username = trim($_POST['username'] ?? '');
        $conflict = $db->prepare("SELECT COUNT(*) FROM users WHERE username=? AND id<>?");
        $conflict->execute([$username, $uid]);
        if ($conflict->fetchColumn() > 0) {
            $this->flash('error', 'Bu kullanıcı adı başka bir hesaba ait.');
            $this->redirect('/panel/admin/kullanici/'.$uid);
            return;
        }
        $fields['username'] = $username;

        // Optional password change
        $password = $_POST['password'] ?? '';
        if ($password !== '') {
            if (strlen($password) < 4) {
                $this->flash('error', 'Şifre en az 4 karakter olmalı.');
                $this->redirect('/panel/admin/kullanici/'.$uid);
                return;
            }
            $fields['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $oldStmt = $db->prepare("
            SELECT id, username, first_name, last_name, email, phone, role_id, status
            FROM users WHERE id = ? LIMIT 1
        ");
        $oldStmt->execute([$uid]);
        $oldUser = $oldStmt->fetch() ?: null;

        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($fields)));
        $db->prepare("UPDATE users SET $set WHERE id = ?")
           ->execute([...array_values($fields), $uid]);

        if (class_exists('AuditService')) {
            $newLog = $fields;
            $pwChanged = isset($newLog['password_hash']);
            unset($newLog['password_hash']);
            if ($pwChanged) {
                $newLog['password_changed'] = true;
            }
            AuditService::log('USER_UPDATE', 'users', 'user', $uid, $oldUser, $newLog);
        }

        $this->flash('success', 'Kullanıcı güncellendi.');
        $this->redirect('/panel/admin/kullanicilar');
    }

    public function deleteUser(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $uid = (int)$p['id'];
        if ($uid === Auth::id()) {
            $this->flash('error', 'Kendi hesabınızı pasifize edemezsiniz.');
            $this->redirect('/panel/admin/kullanicilar');
            return;
        }
        $db = Database::getInstance()->getConnection();
        $oldStmt = $db->prepare("SELECT username, status, role_id FROM users WHERE id = ? LIMIT 1");
        $oldStmt->execute([$uid]);
        $oldUser = $oldStmt->fetch() ?: null;

        $db->prepare("UPDATE users SET status = 'passive' WHERE id = ?")->execute([$uid]);

        if (class_exists('AuditService')) {
            AuditService::log('USER_DEACTIVATE', 'users', 'user', $uid, $oldUser, ['status' => 'passive']);
        }
        $this->flash('success', 'Kullanıcı pasifize edildi.');
        $this->redirect('/panel/admin/kullanicilar');
    }

    /** POST /panel/admin/kullanici/{id}/aktif — Pasif kullanıcıyı tekrar aktif et */
    public function activateUser(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $uid = (int)$p['id'];
        $db  = Database::getInstance()->getConnection();
        $oldStmt = $db->prepare("SELECT username, status, role_id FROM users WHERE id = ? LIMIT 1");
        $oldStmt->execute([$uid]);
        $oldUser = $oldStmt->fetch() ?: null;

        $db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$uid]);

        if (class_exists('AuditService')) {
            AuditService::log('USER_ACTIVATE', 'users', 'user', $uid, $oldUser, ['status' => 'active']);
        }
        $this->flash('success', 'Kullanıcı tekrar aktif edildi.');
        $this->redirect('/panel/admin/pasif-kullanicilar');
    }

    /** GET /panel/admin/pasif-kullanicilar — Pasif kullanıcıları listele */
    public function passiveUsers(array $params = []): void
    {
        Auth::requireRole('admin');
        $db   = Database::getInstance()->getConnection();
        $page = $this->paginate(25);

        $puStmt = $db->prepare("
            SELECT u.*, r.name AS role_name, r.label AS role_label, r.color_hex
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE u.status = 'passive'
            ORDER BY u.updated_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $puStmt->bindValue(':limit',  $page['limit'],  \PDO::PARAM_INT);
        $puStmt->bindValue(':offset', $page['offset'], \PDO::PARAM_INT);
        $puStmt->execute();
        $users = $puStmt->fetchAll();

        $total = (int) $db->query("SELECT COUNT(*) FROM users WHERE status = 'passive'")->fetchColumn();
        $page['total_pages'] = (int) ceil($total / $page['limit']);

        $this->view('admin/passive_users', [
            'page_title' => 'Pasif Kullanıcılar',
            'users'      => $users,
            'total'      => $total,
            'page'       => $page,
        ]);
    }

    // ================================================================
    // ACL — KULLANICIYA ÖZEL YETKİ YÖNETİMİ
    // ================================================================

    /**
     * GET /panel/admin/kullanici/{id}/yetkiler
     * AJAX: Kullanıcının mevcut yetki durumunu JSON olarak döndür
     */
    public function userPermissionsJson(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        $uid = (int)$p['id'];
        if (Auth::role() !== 'admin' && $uid === Auth::id()) {
            $this->json(['error' => 'Kendi yetkilerinizi düzenleyemezsiniz.'], 403);
            return;
        }

        $db  = Database::getInstance()->getConnection();

        // Kullanıcı bilgisi
        $uStmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name,
                   r.name AS role_name, r.label AS role_label
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? LIMIT 1
        ");
        $uStmt->execute([$uid]);
        $user = $uStmt->fetch();
        if (!$user) { $this->json(['error' => 'Kullanıcı bulunamadı.'], 404); return; }

        if (Auth::role() !== 'admin' && in_array($user['role_name'], ['admin', 'yonetici'], true)) {
            $this->json(['error' => 'Bu roldeki kullanıcının yetkilerini düzenleme yetkiniz yok.'], 403);
            return;
        }

        // Tüm yetkiler — modüle göre grupla
        $allPerms = $db->query(
            "SELECT id, module, action, label FROM permissions ORDER BY module, CASE WHEN FIELD(action,'read','create','update','delete','export','print','import','convert','sms','confidential','receipt','publish') = 0 THEN 999 ELSE FIELD(action,'read','create','update','delete','export','print','import','convert','sms','confidential','receipt','publish') END"
        )->fetchAll();
        $grouped = [];
        foreach ($allPerms as $perm) {
            $grouped[$perm['module']][] = [
                'id'     => (int)$perm['id'],
                'action' => $perm['action'],
                'label'  => $perm['label'],
            ];
        }

        // Rol bazlı yetki ID'leri
        $rpStmt = $db->prepare("
            SELECT rp.permission_id
            FROM role_permissions rp
            JOIN users u ON u.role_id = rp.role_id
            WHERE u.id = ?
        ");
        $rpStmt->execute([$uid]);
        $rolePermIds = array_map('intval', $rpStmt->fetchAll(\PDO::FETCH_COLUMN));

        // Kullanıcıya özel istisnalar
        $upStmt = $db->prepare("
            SELECT permission_id, type
            FROM user_permissions
            WHERE user_id = ?
              AND (expires_at IS NULL OR expires_at > NOW())
        ");
        $upStmt->execute([$uid]);
        $userGrants = [];
        $userDenies = [];
        foreach ($upStmt->fetchAll() as $row) {
            if ($row['type'] === 'grant') $userGrants[] = (int)$row['permission_id'];
            else                          $userDenies[] = (int)$row['permission_id'];
        }

        $this->json([
            'user'          => [
                'id'         => (int)$user['id'],
                'name'       => $user['first_name'] . ' ' . $user['last_name'],
                'role_name'  => $user['role_name'],
                'role_label' => $user['role_label'],
            ],
            'grouped'        => $grouped,
            'role_perm_ids'  => $rolePermIds,
            'user_grants'    => $userGrants,
            'user_denies'    => $userDenies,
        ]);
    }

    /**
     * POST /panel/admin/kullanici/{id}/yetkiler
     * AJAX: Kullanıcıya özel yetki istisnalarını kaydet
     *
     * Body (JSON): { "grants": [5,8,...], "denies": [12,...] }
     * CSRF: X-CSRF-Token header veya body._csrf_token
     */
    public function saveUserPermissions(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        CSRF::verifyOrFail();

        $uid    = (int)$p['id'];
        $body   = json_decode(file_get_contents('php://input'), true) ?? [];
        $grants = array_values(array_unique(array_filter(array_map('intval', $body['grants'] ?? []), fn($v) => $v > 0)));
        $denies = array_values(array_unique(array_filter(array_map('intval', $body['denies'] ?? []), fn($v) => $v > 0)));

        // Güvenlik: grants ve denies aynı permission_id içeremez
        $overlap = array_intersect($grants, $denies);
        if (!empty($overlap)) {
            $this->json(['error' => 'Aynı yetki hem verilip hem engellenemez.'], 422);
            return;
        }

        $db      = Database::getInstance()->getConnection();
        $adminId = Auth::id();
        $isAdmin = (Auth::role() === 'admin');

        if (!$isAdmin && $uid === $adminId) {
            $this->json(['error' => 'Kendi yetkilerinizi düzenleyemezsiniz.'], 403);
            return;
        }

        $uStmt = $db->prepare("
            SELECT u.id, r.name AS role_name
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? LIMIT 1
        ");
        $uStmt->execute([$uid]);
        $targetUser = $uStmt->fetch();
        if (!$targetUser) {
            $this->json(['error' => 'Kullanıcı bulunamadı.'], 404);
            return;
        }

        if (!$isAdmin && in_array($targetUser['role_name'], ['admin', 'yonetici'], true)) {
            $this->json(['error' => 'Bu roldeki kullanıcının yetkilerini düzenleme yetkiniz yok.'], 403);
            return;
        }

        $permRows    = $db->query("SELECT id, CONCAT(module, '_', action) AS slug FROM permissions")->fetchAll();
        $permSlugMap = [];
        foreach ($permRows as $pr) {
            $permSlugMap[(int)$pr['id']] = $pr['slug'];
        }

        if (!$isAdmin) {
            foreach ($grants as $permId) {
                $slug = $permSlugMap[$permId] ?? null;
                if (!$slug || !Auth::can($slug)) {
                    $this->json(['error' => 'Sahip olmadığınız bir yetkiyi başkasına veremezsiniz.'], 403);
                    return;
                }
            }
        }

        $grants = array_values(array_filter($grants, fn($id) => isset($permSlugMap[$id])));
        $denies = array_values(array_filter($denies, fn($id) => isset($permSlugMap[$id])));

        $oldUpStmt = $db->prepare("SELECT permission_id, type FROM user_permissions WHERE user_id = ? ORDER BY permission_id");
        $oldUpStmt->execute([$uid]);
        $oldGrants = [];
        $oldDenies = [];
        foreach ($oldUpStmt->fetchAll() as $row) {
            if ($row['type'] === 'grant') $oldGrants[] = (int) $row['permission_id'];
            else                          $oldDenies[] = (int) $row['permission_id'];
        }

        $db->beginTransaction();
        try {
            // Mevcut istisnaları temizle
            $db->prepare("DELETE FROM user_permissions WHERE user_id = ?")
               ->execute([$uid]);

            // Yeni yetkileri yaz
            $stmt = $db->prepare("
                INSERT INTO user_permissions (user_id, permission_id, type, granted_by)
                VALUES (?, ?, ?, ?)
            ");
            foreach ($grants as $permId) {
                $stmt->execute([$uid, $permId, 'grant', $adminId]);
            }
            foreach ($denies as $permId) {
                $stmt->execute([$uid, $permId, 'deny', $adminId]);
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->json(['error' => 'Kayıt sırasında hata: ' . $e->getMessage()], 500);
            return;
        }

        // Bu kullanıcının cache'ini temizle
        Auth::flushPermissionCache($uid);

        if (class_exists('AuditService')) {
            AuditService::log(
                'USER_PERMISSIONS_UPDATE',
                'users',
                'user',
                $uid,
                ['grants' => $oldGrants, 'denies' => $oldDenies],
                ['grants' => $grants, 'denies' => $denies]
            );
        }

        $total = count($grants) + count($denies);
        $this->json([
            'success' => true,
            'message' => "Yetkiler kaydedildi. ($total istisna)",
            'grants'  => count($grants),
            'denies'  => count($denies),
        ]);
    }

    // ================================================================
    // ACL — ROL YETKİ YÖNETİMİ
    // ================================================================

    /**
     * GET /panel/admin/roller
     * Tüm rollerin yetki matrisini göster
     */
    public function roles(array $p = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();

        // Eksik modül yetkilerini otomatik ekle
        $autoPerms = [
            ['website',       'read',   'Web Sitesi — Görüntüle'],
            ['website',       'create', 'Web Sitesi — Ekle'],
            ['website',       'update', 'Web Sitesi — Düzenle'],
            ['website',       'delete', 'Web Sitesi — Sil'],
            ['messages',      'read',   'Mesajlar — Görüntüle'],
            ['messages',      'create', 'Mesajlar — Gönder / Yanıtla'],
            ['messages',      'delete', 'Mesajlar — Sil'],
            ['announcements', 'create', 'Duyurular — Ekle'],
            ['announcements', 'update', 'Duyurular — Düzenle'],
            ['announcements', 'delete', 'Duyurular — Sil'],
            ['assignments',   'create', 'Ödevler — Ekle'],
            ['attendance',    'read',   'Yoklama — Görüntüle'],
            ['attendance',    'create', 'Yoklama — Kaydet'],
            ['schedule',      'create', 'Ders Programı — Ekle'],
            ['schedule',      'delete', 'Ders Programı — Sil'],
            ['bursluluk',     'read',   'Bursluluk — Görüntüle'],
            ['bursluluk',     'update', 'Bursluluk — Düzenle / Görüşme'],
            ['bursluluk',     'import', 'Bursluluk — Excel Yükle'],
            ['bursluluk',     'delete', 'Bursluluk — Kayıt İptal / Sil'],
        ];
        $autoPermStmt = $db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES (?,?,?)");
        foreach ($autoPerms as [$mod, $act, $lbl]) {
            try {
                $autoPermStmt->execute([$mod, $act, $lbl]);
            } catch (\Throwable $e) {
                // Ön-migrasyon şemalarında ENUM uyuşmazlığı varsa sessizce atla
            }
        }

        // Admin dışı tüm roller
        $roles = $db->query(
            "SELECT * FROM roles WHERE name != 'admin' ORDER BY sort_order"
        )->fetchAll();

        // Tüm yetkiler — modüle göre grupla
        $allPerms = $db->query(
            "SELECT id, module, action, label FROM permissions ORDER BY module, CASE WHEN FIELD(action,'read','create','update','delete','export','print','import','convert','sms','confidential','receipt','publish') = 0 THEN 999 ELSE FIELD(action,'read','create','update','delete','export','print','import','convert','sms','confidential','receipt','publish') END"
        )->fetchAll();
        $groupedRaw = [];
        foreach ($allPerms as $perm) {
            $groupedRaw[$perm['module']][] = $perm;
        }

        // Rol → yetki eşlemesi: [role_id => [perm_id => true]]
        $rpRows = $db->query("SELECT role_id, permission_id FROM role_permissions")->fetchAll();
        $rolePermMap = [];
        foreach ($rpRows as $row) {
            $rolePermMap[(int)$row['role_id']][(int)$row['permission_id']] = true;
        }

        // Modül türkçe etiketleri (tüm modüller sırayla)
        $moduleLabels = [
            'students'      => 'Öğrenci Yönetimi',
            'classes'       => 'Sınıf Yönetimi',
            'schedule'      => 'Ders Programı',
            'attendance'    => 'Devamsızlık / Yoklama',
            'assignments'   => 'Ödevler',
            'exams'         => 'Sınavlar',
            'bursluluk'     => 'Bursluluk Sistemi',
            'guidance'      => 'Rehberlik',
            'finance'       => 'Finans & Tahsilat',
            'expenses'      => 'Giderler',
            'salaries'      => 'Maaşlar',
            'reports'       => 'Raporlar',
            'announcements' => 'Duyurular',
            'messages'      => 'Mesajlar',
            'website'       => 'Web Sitesi',
            'users'         => 'Kullanıcı Yönetimi',
            'roles'         => 'Rol Yönetimi',
            'settings'      => 'Sistem Ayarları',
        ];

        // Aksiyon etiketleri
        $actionLabels = [
            'read'         => 'Gör',
            'create'       => 'Ekle',
            'update'       => 'Düzenle',
            'delete'       => 'Sil',
            'export'       => 'Dışa Aktar',
            'print'        => 'Yazdır',
            'import'       => 'Excel',
            'convert'      => 'Kayda Aktar',
            'sms'          => 'SMS',
            'confidential' => 'Gizli Not',
            'receipt'      => 'Makbuz',
            'publish'      => 'Yayınla',
        ];

        // Modülleri mantıksal sırada diz
        $grouped = [];
        foreach (array_keys($moduleLabels) as $modKey) {
            if (isset($groupedRaw[$modKey])) {
                $grouped[$modKey] = $groupedRaw[$modKey];
                unset($groupedRaw[$modKey]);
            }
        }
        foreach ($groupedRaw as $modKey => $perms) {
            $grouped[$modKey] = $perms;
        }

        $portals = class_exists('Portal')
            ? Portal::allPortals()
            : [
                'idareci'  => 'İdareci / Yönetim Ekranı',
                'ogretmen' => 'Öğretmen Ekranı',
                'ogrenci'  => 'Öğrenci Ekranı',
                'veli'     => 'Veli Ekranı',
            ];

        $this->view('admin/roles', [
            'page_title'   => 'Roller & Yetkiler',
            'roles'        => $roles,
            'grouped'      => $grouped,
            'rolePermMap'  => $rolePermMap,
            'moduleLabels' => $moduleLabels,
            'actionLabels' => $actionLabels,
            'portals'      => $portals,
        ]);
    }

    /**
     * POST /panel/admin/rol/olustur
     * Yeni özel rol oluştur (isteğe bağlı şablon rolden yetki klonla)
     */
    public function createRole(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $db              = Database::getInstance()->getConnection();
        $name            = strtolower(trim((string) ($_POST['name'] ?? '')));
        $label           = trim((string) ($_POST['label'] ?? ''));
        $portalType      = trim((string) ($_POST['portal_type'] ?? 'idareci'));
        $cloneFromRoleId = (int) ($_POST['clone_from_role_id'] ?? 0);
        $colorHex        = trim((string) ($_POST['color_hex'] ?? ''));

        if ($label === '') {
            $this->flash('error', 'Rol görünen adı zorunludur.');
            $this->redirect('/panel/admin/roller');
            return;
        }

        if ($name === '' || !preg_match('/^[a-z0-9_]{2,50}$/', $name)) {
            $this->flash('error', 'Rol kodu yalnızca küçük harf, rakam ve alt çizgi (_) içermelidir (en az 2 karakter).');
            $this->redirect('/panel/admin/roller');
            return;
        }

        $validPortals = ['idareci', 'ogretmen', 'ogrenci', 'veli'];
        if (!in_array($portalType, $validPortals, true)) {
            $this->flash('error', 'Geçersiz ekran / portal tipi.');
            $this->redirect('/panel/admin/roller');
            return;
        }

        $exists = $db->prepare("SELECT id FROM roles WHERE name = ? LIMIT 1");
        $exists->execute([$name]);
        if ($exists->fetch()) {
            $this->flash('error', 'Bu rol kodu zaten kullanılıyor.');
            $this->redirect('/panel/admin/roller');
            return;
        }

        $dashboardPath = class_exists('Portal')
            ? Portal::defaultDashboard($name, $portalType)
            : match ($portalType) {
                'ogretmen' => '/panel/ogretmen',
                'ogrenci'  => '/panel/ogrenci-panel',
                'veli'     => '/panel/veli',
                default    => '/panel/yonetici',
            };

        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $colorHex)) {
            $colorHex = match ($portalType) {
                'ogretmen' => '#7c3aed',
                'ogrenci'  => '#16a34a',
                'veli'     => '#0891b2',
                default    => '#2563eb',
            };
        }

        $hasPortalTypeCol = false;
        try {
            $hasPortalTypeCol = (bool) $db->query("SHOW COLUMNS FROM roles LIKE 'portal_type'")->fetch();
        } catch (\Throwable $e) {
            $hasPortalTypeCol = false;
        }

        $nextSort = (int) $db->query("SELECT COALESCE(MAX(sort_order), 0) + 10 FROM roles")->fetchColumn();

        $db->beginTransaction();
        try {
            if ($hasPortalTypeCol) {
                $db->prepare("
                    INSERT INTO roles (name, label, portal_type, dashboard_path, color_hex, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([$name, $label, $portalType, $dashboardPath, $colorHex, $nextSort]);
            } else {
                $db->prepare("
                    INSERT INTO roles (name, label, dashboard_path, color_hex, sort_order)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([$name, $label, $dashboardPath, $colorHex, $nextSort]);
            }

            $newRoleId = (int) $db->lastInsertId();
            $clonedCount = 0;

            if ($cloneFromRoleId > 0) {
                $srcPerms = $db->prepare("SELECT permission_id FROM role_permissions WHERE role_id = ?");
                $srcPerms->execute([$cloneFromRoleId]);
                $permIds = $srcPerms->fetchAll(\PDO::FETCH_COLUMN);
                if (!empty($permIds)) {
                    $insPerm = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
                    foreach ($permIds as $pid) {
                        $insPerm->execute([$newRoleId, (int) $pid]);
                        $clonedCount++;
                    }
                }
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->flash('error', 'Rol oluşturulurken hata oluştu: ' . $e->getMessage());
            $this->redirect('/panel/admin/roller');
            return;
        }

        Auth::flushPermissionCache();

        if (class_exists('AuditService')) {
            AuditService::log(
                'ROLE_CREATE',
                'roles',
                'role',
                $newRoleId,
                null,
                [
                    'name'               => $name,
                    'label'              => $label,
                    'portal_type'        => $portalType,
                    'dashboard_path'     => $dashboardPath,
                    'clone_from_role_id' => $cloneFromRoleId > 0 ? $cloneFromRoleId : null,
                ]
            );
        }

        $msg = "\"{$label}\" rolü oluşturuldu" . ($clonedCount > 0 ? " ({$clonedCount} yetki klonlandı)." : '.');
        $this->flash('success', $msg);
        $this->redirect('/panel/admin/roller?rol=' . $newRoleId);
    }

    /**
     * POST /panel/admin/rol/{id}/yetkiler
     * Bir rolün yetki matrisini güncelle
     */
    public function updateRolePermissions(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
        $roleId = (int)$p['id'];
        $db     = Database::getInstance()->getConnection();

        // Admin rolü korunuyor
        $role = $db->prepare("SELECT name FROM roles WHERE id = ? AND name != 'admin' LIMIT 1");
        $role->execute([$roleId]);
        $roleRow = $role->fetch();
        if (!$roleRow) {
            $msg = 'Geçersiz rol veya admin rolü değiştirilemez.';
            if ($isAjax) {
                $this->json(['success' => false, 'error' => $msg], 422);
                return;
            }
            $this->flash('error', $msg);
            $this->redirect('/panel/admin/roller');
            return;
        }

        $permIds = array_values(array_unique(array_filter(array_map('intval', $_POST['permissions'] ?? []), fn($v) => $v > 0)));

        $oldPermStmt = $db->prepare("SELECT permission_id FROM role_permissions WHERE role_id = ? ORDER BY permission_id");
        $oldPermStmt->execute([$roleId]);
        $oldPermIds = array_map('intval', $oldPermStmt->fetchAll(\PDO::FETCH_COLUMN));

        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM role_permissions WHERE role_id = ?")
               ->execute([$roleId]);

            $stmt = $db->prepare(
                "INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)"
            );
            foreach ($permIds as $permId) {
                if ($permId > 0) $stmt->execute([$roleId, $permId]);
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Yetkiler kaydedilemedi.'], 500);
                return;
            }
            $this->flash('error', 'Yetkiler kaydedilemedi.');
            $this->redirect('/panel/admin/roller');
            return;
        }

        // Tüm oturumdaki cache temizle (rol değişikliği herkesi etkiler)
        Auth::flushPermissionCache();

        if (class_exists('AuditService')) {
            AuditService::log(
                'ROLE_PERMISSIONS_UPDATE',
                'roles',
                'role',
                $roleId,
                ['role_name' => $roleRow['name'], 'permission_ids' => $oldPermIds],
                ['role_name' => $roleRow['name'], 'permission_ids' => $permIds]
            );
        }

        $msg = 'Rol yetkileri güncellendi (' . count($permIds) . ' yetki).';
        if ($isAjax) {
            $this->json(['success' => true, 'message' => $msg, 'count' => count($permIds)]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect('/panel/admin/roller?rol=' . $roleId);
    }

    // ── Ders Yönetimi ────────────────────────────────────────────────

    public function courses(array $p = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();

        $courses = $db->query("
            SELECT c.*,
                   (SELECT COUNT(*) FROM class_schedules cs WHERE cs.course_id = c.id AND cs.is_active=1) AS schedule_count
            FROM courses c
            ORDER BY c.name
        ")->fetchAll();

        $this->view('admin/courses', [
            'page_title' => 'Dersler',
            'courses'    => $courses,
        ]);
    }

    public function storeCourse(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $name  = trim($_POST['name']  ?? '');
        $code  = trim($_POST['code']  ?? '') ?: null;
        $color = trim($_POST['color_hex'] ?? '#0d6efd');
        $hours = (int) ($_POST['weekly_hours'] ?? 0);

        if (!$name) {
            $this->flash('error', 'Ders adı zorunludur.');
            $this->redirect('/panel/admin/dersler');
        }

        $db = Database::getInstance()->getConnection();
        try {
            $db->prepare("
                INSERT INTO courses (name, code, color_hex, weekly_hours, is_active)
                VALUES (:name, :code, :color, :hours, 1)
            ")->execute([':name' => $name, ':code' => $code, ':color' => $color, ':hours' => $hours]);
            $courseId = (int) $db->lastInsertId();
            if (class_exists('AuditService')) {
                AuditService::log('COURSE_CREATE', 'settings', 'course', $courseId ?: null, null, [
                    'name'         => $name,
                    'code'         => $code,
                    'color_hex'    => $color,
                    'weekly_hours' => $hours,
                ]);
            }
            $this->flash('success', "\"$name\" dersi eklendi.");
        } catch (\PDOException $e) {
            $this->flash('error', 'Bu ders kodu zaten kayıtlı.');
        }
        $this->redirect('/panel/admin/dersler');
    }

    public function deleteCourse(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $id = (int) $p['id'];
        $db = Database::getInstance()->getConnection();

        $count = $db->prepare("SELECT COUNT(*) FROM class_schedules WHERE course_id=? AND is_active=1");
        $count->execute([$id]);
        if ((int)$count->fetchColumn() > 0) {
            $this->flash('error', 'Bu ders aktif programlarda kullanılıyor, silinemiyor.');
            $this->redirect('/panel/admin/dersler');
        }

        $oldStmt = $db->prepare("SELECT id, name, code FROM courses WHERE id = ? LIMIT 1");
        $oldStmt->execute([$id]);
        $oldCourse = $oldStmt->fetch() ?: null;

        $db->prepare("DELETE FROM courses WHERE id=?")->execute([$id]);
        if (class_exists('AuditService') && $oldCourse) {
            AuditService::log('COURSE_DELETE', 'settings', 'course', $id, $oldCourse, null);
        }
        $this->flash('success', 'Ders silindi.');
        $this->redirect('/panel/admin/dersler');
    }
}
