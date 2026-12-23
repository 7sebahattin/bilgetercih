<?php
class AdminController extends PanelController
{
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
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR u.username LIKE :s OR u.email LIKE :s OR u.tc_no LIKE :s OR CONCAT(u.first_name,' ',u.last_name) LIKE :s)";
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

    // ────────────────────────────────────────────────────────────────
    // SİSTEM AYARLARI (v32) — katalog core/SystemSettings.php
    // ────────────────────────────────────────────────────────────────

    public function settings(array $params = []): void
    {
        Auth::requireRole('admin');
        require_once APP_ROOT . '/core/SystemSettings.php';
        require_once APP_ROOT . '/core/Mailer.php';
        require_once APP_ROOT . '/core/WebPush.php';
        $db = Database::getInstance()->getConnection();
        SystemSettings::forget();
        SystemSettings::rows($db);

        // Değerler (gizliler yalnız «kayıtlı mı» olarak)
        $values = [];
        $secretSet = [];
        foreach (SystemSettings::catalog() as $key => $meta) {
            $v = SystemSettings::get($key, '');
            if (!empty($meta['secret'])) {
                $secretSet[$key] = $v !== '';
                $v = '';
            } elseif ($v === '' && ($meta['type'] ?? '') !== 'toggle') {
                $v = (string) ($meta['default'] ?? '');
            } elseif ($v === '') {
                $v = (string) ($meta['default'] ?? '0');
            }
            $values[$key] = $v;
        }

        // Saat karşılaştırması (PHP ↔ MySQL)
        $clock = ['php' => date('d.m.Y H:i:s'), 'db' => '', 'diff' => 0];
        try {
            $dbNow = (string) $db->query('SELECT NOW()')->fetchColumn();
            $clock['db']   = $dbNow !== '' ? date('d.m.Y H:i:s', strtotime($dbNow)) : '';
            $clock['diff'] = $dbNow !== '' ? (int) round((strtotime($dbNow) - time()) / 60) : 0;
        } catch (\Throwable $e) {
        }

        // Başka ekranda yönetilen ayarların özeti
        $rows = SystemSettings::rows();
        $sms = [
            'enabled' => (($rows['sms_enabled']['value'] ?? '0') === '1'),
            'title'   => (string) ($rows['sms_sender_title']['value'] ?? ''),
            'user'    => (($rows['sms_api_username']['value'] ?? '') !== ''),
        ];
        $burs = [
            'open'  => (($rows['bursluluk_applications_open']['value'] ?? '0') === '1'),
            'title' => (string) ($rows['bursluluk_exam_title']['value'] ?? ''),
            'rooms' => (($rows['bursluluk_rooms_published']['value'] ?? '0') === '1'),
        ];

        $pushSubs = 0;
        $mySubs   = 0;
        if (WebPush::tableReady($db)) {
            try {
                $pushSubs = (int) $db->query('SELECT COUNT(*) FROM push_subscriptions')->fetchColumn();
                $st = $db->prepare('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?');
                $st->execute([Auth::id()]);
                $mySubs = (int) $st->fetchColumn();
            } catch (\Throwable $e) {
            }
        }

        $this->view('admin/settings', [
            'page_title' => 'Sistem Ayarları',
            'catalog'    => SystemSettings::catalog(),
            'groups'     => SystemSettings::GROUPS,
            'values'     => $values,
            'secretSet'  => $secretSet,
            'clock'      => $clock,
            'sms'        => $sms,
            'burs'       => $burs,
            'academicYear' => (string) ($rows['academic_year']['value'] ?? ''),
            'unknown'    => SystemSettings::unknownRows(),
            'mail'       => ['configured' => Mailer::configured(), 'missing' => Mailer::missing()],
            'push'       => [
                'supported' => WebPush::supported(),
                'hasKeys'   => WebPush::hasKeys(),
                'table'     => WebPush::tableReady($db),
                'active'    => WebPush::active(),
                'publicKey' => WebPush::hasKeys() ? SystemSettings::get('web_push_public_key', '') : '',
                'subs'      => $pushSubs,
                'mySubs'    => $mySubs,
            ],
        ]);
    }

    public function updateSettings(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        require_once APP_ROOT . '/core/SystemSettings.php';
        $db = Database::getInstance()->getConnection();
        SystemSettings::forget();
        SystemSettings::rows($db);

        [$clean, $errors] = SystemSettings::validate($_POST);
        if (!empty($errors)) {
            $this->flash('error', 'Ayarlar kaydedilmedi: ' . implode(' ', $errors));
            $this->redirect('/panel/super-admin/ayarlar');
            return;
        }

        try {
            [$old, $new] = SystemSettings::save($db, $clean, Auth::id());
        } catch (\Throwable $e) {
            $this->flash('error', 'Ayarlar kaydedilemedi. ' . $this->errorDetail($e, 'settings_save'));
            $this->redirect('/panel/super-admin/ayarlar');
            return;
        }

        if (class_exists('AuditService') && !empty($new)) {
            AuditService::log('SETTINGS_UPDATE', 'settings', 'system_settings', null, $old, $new);
        }
        $this->flash('success', empty($new) ? 'Değişiklik yoktu.' : 'Ayarlar kaydedildi (' . count($new) . ' alan).');
        $this->redirect('/panel/super-admin/ayarlar');
    }

    /** POST /panel/super-admin/ayarlar/test-eposta — kayıtlı SMTP ile deneme e-postası (JSON). */
    public function testMail(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        require_once APP_ROOT . '/core/Mailer.php';

        $last = (int) ($_SESSION['_settings_test_mail_at'] ?? 0);
        if (time() - $last < 15) {
            $this->jsonError('Lütfen birkaç saniye sonra tekrar deneyin.', 429);
            return;
        }
        $_SESSION['_settings_test_mail_at'] = time();

        $to = trim((string) ($_POST['to'] ?? ''));
        if ($to === '') {
            $to = SystemSettings::get('contact_email', '');
        }
        $inst = SystemSettings::get('institution_name');
        $r = Mailer::send(
            $to,
            $inst . ' — deneme e-postası',
            "Bu bir deneme e-postasıdır.\n\n{$inst} paneli e-posta ayarları çalışıyor.\nGönderim zamanı: " . date('d.m.Y H:i') . "\n"
        );
        if (class_exists('AuditService')) {
            AuditService::log('SETTINGS_TEST_MAIL', 'settings', 'system_settings', null, null, ['ok' => $r['ok'] ? 1 : 0]);
        }
        if ($r['ok']) {
            $this->jsonSuccess("Deneme e-postası gönderildi: {$to}");
            return;
        }
        $this->jsonError($r['error'], 422);
    }

    /** POST /panel/super-admin/ayarlar/push-anahtar — VAPID anahtar çifti üretir. */
    public function generatePushKeys(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        require_once APP_ROOT . '/core/WebPush.php';
        $db = Database::getInstance()->getConnection();

        if (!WebPush::supported()) {
            $this->flash('error', 'Sunucuda OpenSSL / cURL eksik; anlık bildirim kullanılamaz.');
            $this->redirect('/panel/super-admin/ayarlar#push');
            return;
        }
        $hadKeys = WebPush::hasKeys();
        if ($hadKeys && empty($_POST['confirm_replace'])) {
            $this->flash('error', 'Anahtar zaten var. Yenilemek için onay kutusunu işaretleyin.');
            $this->redirect('/panel/super-admin/ayarlar#push');
            return;
        }
        try {
            $k = WebPush::generateKeys();
            $cat = SystemSettings::catalog();
            SystemSettings::writeRow($db, 'web_push_public_key', $k['public'], $cat['web_push_public_key'], null, Auth::id());
            SystemSettings::writeRow($db, 'web_push_private_key', $k['private'], $cat['web_push_private_key'], null, Auth::id());
            foreach (['web_push_public_key', 'web_push_private_key'] as $kk) {
                foreach (SystemSettings::linkedRows($kk) as $rk) {
                    if ($rk !== $kk) {
                        $db->prepare('UPDATE system_settings SET setting_value = ? WHERE setting_key = ?')
                           ->execute([$kk === 'web_push_public_key' ? $k['public'] : $k['private'], $rk]);
                    }
                }
            }
            $removed = 0;
            if ($hadKeys && WebPush::tableReady($db)) {
                // eski anahtarla yapılmış abonelikler artık çalışmaz
                $removed = (int) $db->exec('DELETE FROM push_subscriptions');
            }
            SystemSettings::forget();
        } catch (\Throwable $e) {
            $this->flash('error', 'Anahtar üretilemedi. ' . $this->errorDetail($e, 'push_keys'));
            $this->redirect('/panel/super-admin/ayarlar#push');
            return;
        }
        if (class_exists('AuditService')) {
            AuditService::log('SETTINGS_PUSH_KEYS', 'settings', 'system_settings', null, null, [
                'replaced' => $hadKeys ? 1 : 0, 'removed_subscriptions' => $removed,
            ]);
        }
        $this->flash('success', $hadKeys
            ? "Yeni anahtar üretildi; eski {$removed} cihaz aboneliği silindi, kullanıcıların bildirime yeniden izin vermesi gerekir."
            : 'Anahtar üretildi. Şimdi «Anlık bildirimleri aç» kutusunu işaretleyip kaydedin.');
        $this->redirect('/panel/super-admin/ayarlar#push');
    }

    /** POST /panel/super-admin/ayarlar/push-test — bu kullanıcının cihazlarına deneme bildirimi (JSON). */
    public function testPush(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        require_once APP_ROOT . '/core/WebPush.php';
        $db = Database::getInstance()->getConnection();

        if (!WebPush::hasKeys() || !WebPush::supported() || !WebPush::tableReady($db)) {
            $this->jsonError('Anlık bildirim hazır değil (anahtar ya da abonelik tablosu eksik).', 422);
            return;
        }
        $st = $db->prepare('SELECT id, endpoint, p256dh_key, auth_key FROM push_subscriptions WHERE user_id = ?');
        $st->execute([Auth::id()]);
        $subs = $st->fetchAll(\PDO::FETCH_ASSOC);
        if (!$subs) {
            $this->jsonError('Bu hesapla izin verilmiş cihaz yok. Önce «Bu cihazda bildirimlere izin ver» düğmesine basın.', 422);
            return;
        }
        $ok = 0;
        $last = '';
        foreach ($subs as $sub) {
            $r = WebPush::send($sub, [
                'title' => SystemSettings::get('institution_name'),
                'body'  => 'Deneme bildirimi — anlık bildirimler çalışıyor.',
                'url'   => (defined('APP_BASE') ? APP_BASE : '') . '/panel/bildirimler',
            ]);
            if ($r['ok']) {
                $ok++;
            } else {
                $last = $r['error'];
                if (!empty($r['gone'])) {
                    $db->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([(int) $sub['id']]);
                }
            }
        }
        if ($ok > 0) {
            $this->jsonSuccess("Deneme bildirimi {$ok} cihaza gönderildi.");
            return;
        }
        $this->jsonError('Bildirim gönderilemedi. ' . $last, 422);
    }

    public function createUser(array $p = []): void
    {
        Auth::requireRole('admin');
        $this->view('admin/user_form', ['page_title' => 'Yeni Kullanıcı', 'editUser' => null]);
    }

    /** Rol kaydını döndürür (yoksa null). */
    private function findRole(\PDO $db, int $roleId): ?array
    {
        if ($roleId < 1) return null;
        $st = $db->prepare("SELECT id, name, label FROM roles WHERE id = ? LIMIT 1");
        $st->execute([$roleId]);
        return $st->fetch() ?: null;
    }

    /** $excludeId dışındaki aktif Süper Admin sayısı (son admin korunsun diye). */
    private function otherActiveAdmins(\PDO $db, int $excludeId): int
    {
        $st = $db->prepare("
            SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
            WHERE r.name = 'admin' AND u.status = 'active' AND u.id <> ?
        ");
        $st->execute([$excludeId]);
        return (int) $st->fetchColumn();
    }

    /**
     * Kullanıcı formunu doğrular. Dönen dizi: [alanlar, hatalar].
     * Rol/durum beyaz listeyle kontrol edilir; TC ve e-posta biçimi/benzersizliği denetlenir.
     */
    private function validateUserInput(\PDO $db, ?int $uid): array
    {
        $errors = [];
        $f = [
            'username'   => trim($_POST['username']   ?? ''),
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name'  => trim($_POST['last_name']  ?? ''),
            'email'      => trim($_POST['email']      ?? '') ?: null,
            'phone'      => trim($_POST['phone']      ?? '') ?: null,
            'tc_no'      => preg_replace('/\D/', '', (string) ($_POST['tc_no'] ?? '')) ?: null,
            'role_id'    => (int) ($_POST['role_id']  ?? 0),
            'status'     => (string) ($_POST['status'] ?? 'active'),
            'must_change_password' => !empty($_POST['must_change_password']) ? 1 : 0,
        ];

        if ($f['username'] === '')   $errors[] = 'Kullanıcı adı zorunlu.';
        if ($f['first_name'] === '' || $f['last_name'] === '') $errors[] = 'Ad ve soyad zorunlu.';
        if (!in_array($f['status'], ['active', 'passive', 'suspended'], true)) $errors[] = 'Geçersiz durum.';
        if (!$this->findRole($db, $f['role_id'])) $errors[] = 'Geçerli bir rol seçin.';
        if ($f['email'] !== null && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'E-posta adresi geçersiz.';
        if ($f['tc_no'] !== null && strlen($f['tc_no']) !== 11) $errors[] = 'TC kimlik no 11 haneli olmalı.';

        if (empty($errors)) {
            foreach (['username' => 'Bu kullanıcı adı', 'email' => 'Bu e-posta', 'tc_no' => 'Bu TC kimlik no'] as $col => $lbl) {
                if ($f[$col] === null) continue;
                $st = $db->prepare("SELECT COUNT(*) FROM users WHERE {$col} = ? AND id <> ?");
                $st->execute([$f[$col], (int) $uid]);
                if ((int) $st->fetchColumn() > 0) $errors[] = "{$lbl} başka bir hesaba ait.";
            }
        }
        return [$f, $errors];
    }

    public function storeUser(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $db = Database::getInstance()->getConnection();

        [$f, $errors] = $this->validateUserInput($db, null);
        $password = $_POST['password'] ?? '';
        if (($pwErr = Auth::passwordProblem((string) $password)) !== null) $errors[] = $pwErr;
        [$branchIds, $branchErr] = $this->branchInput($db, 0, (int) $f['role_id']);
        if ($branchErr !== null) $errors[] = $branchErr;
        [$mobileSet, $mobile, $mobileErr] = $this->mobileInput($db, (int) $f['role_id']);
        if ($mobileErr !== null) $errors[] = $mobileErr;

        if (!empty($errors)) {
            $this->flash('error', implode(' ', $errors));
            $this->redirect('/panel/super-admin/kullanici/yeni');
            return;
        }

        $db->prepare("
            INSERT INTO users (username, password_hash, email, first_name, last_name, phone, tc_no, role_id, status, must_change_password, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ")->execute([
            $f['username'], password_hash($password, PASSWORD_DEFAULT), $f['email'], $f['first_name'],
            $f['last_name'], $f['phone'], $f['tc_no'], $f['role_id'], $f['status'], $f['must_change_password'],
        ]);
        $newUserId = (int) $db->lastInsertId();
        if ($branchIds !== null) {
            TeacherAccounts::setBranches($db, $newUserId, $branchIds);
        }
        if ($mobileSet && $mobile !== null) {
            $db->prepare('UPDATE users SET mobile_access = ? WHERE id = ?')->execute([$mobile, $newUserId]);
        }

        if (class_exists('AuditService')) {
            AuditService::log('USER_CREATE', 'users', 'user', $newUserId ?: null, null, [
                'username'   => $f['username'],
                'first_name' => $f['first_name'],
                'last_name'  => $f['last_name'],
                'email'      => $f['email'],
                'role_id'    => $f['role_id'],
                'status'     => $f['status'],
            ] + ($branchIds ? ['course_ids' => $branchIds] : []) + ($mobile !== null ? ['mobile_access' => $mobile] : []));
        }

        $this->flash('success', 'Kullanıcı oluşturuldu.');
        $this->redirect('/panel/super-admin/kullanicilar');
    }

    public function editUser(array $p = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();
        $user = $db->prepare("SELECT * FROM users WHERE id = ?");
        $user->execute([$p['id']]);
        $editUser = $user->fetch();
        if (!$editUser) { $this->redirect('/panel/super-admin/kullanicilar'); return; }
        $branchIds = array_keys(TeacherAccounts::branchesFor($db, [(int) $editUser['id']])[(int) $editUser['id']] ?? []);
        $this->view('admin/user_form', ['page_title' => 'Kullanıcı Düzenle', 'editUser' => $editUser, 'branchIds' => $branchIds]);
    }

    /**
     * Kullanıcı formundaki branş seçimi (v23, v107): öğretmen ailesinde branşlar, öteki personelde «Derse de giriyor»
     * işaretliyse branşlar; öğrenci/velide ve işaretsizde boş. Form alanı yoksa null (dokunulmaz).
     * @return array{0:?int[],1:?string} [branş kimlikleri, hata]
     */
    private function branchInput(\PDO $db, int $userId, int $roleId): array
    {
        if (empty($_POST['branches_present']) || !TeacherAccounts::ready($db)) {
            return [null, null];
        }
        $family = $this->roleFamilyById($db, $roleId);
        $also   = !in_array($family, ['ogretmen', 'ogrenci', 'veli'], true) && !empty($_POST['also_teaches']);
        $ids    = [];
        if ($family === 'ogretmen' || $also) {
            $valid = array_map('intval', $db->query("SELECT id FROM courses")->fetchAll(\PDO::FETCH_COLUMN));
            $ids   = array_values(array_intersect(array_map('intval', (array) ($_POST['branches'] ?? [])), $valid));
        }
        if ($also && !$ids) {
            return [$ids, '«Derse de giriyor» için en az bir branş seçin.'];
        }
        // Ders atanmış kişi öğretmen listesinden sessizce düşmesin: önce dersleri kaldırılır
        if ($userId > 0 && !$ids && $family !== 'ogretmen' && ($n = $this->assignedLessons($db, $userId)) > 0) {
            return [$ids, "Bu kişiye ders programında {$n} ders atanmış; önce Ders Programı › Öğretmenlere Ders Atanması'ndan bu dersleri kaldırın."];
        }
        return [$ids, null];
    }

    /**
     * «Telefondan kullanım» (v118). Form alanı ya da kolon yoksa dokunulmaz.
     * @return array{0:bool,1:?string,2:?string} [yazılacak mı, kolon değeri, hata]
     */
    private function mobileInput(\PDO $db, int $roleId): array
    {
        if (!isset($_POST['mobile_mode']) || !is_string($_POST['mobile_mode']) || !MobileAccess::ready($db)) {
            return [false, null, null];
        }
        [$value, $error] = MobileAccess::fromInput($_POST['mobile_mode'], (array) ($_POST['mobile_closed'] ?? []), $this->roleFamilyById($db, $roleId));
        return [$error === null, $value, $error];
    }

    private function roleFamilyById(\PDO $db, int $roleId): string
    {
        $role = $this->findRole($db, $roleId);
        $base = null;
        try {
            $st = $db->prepare("SELECT base_role FROM roles WHERE id = ? LIMIT 1");
            $st->execute([$roleId]);
            $base = $st->fetchColumn() ?: null;
        } catch (\Throwable $e) { /* base_role kolonu yok */ }
        return $role ? TeacherAccounts::roleFamily((string) $role['name'], $base) : '';
    }

    /** Aktif ve çalışılan dönemin ders programında bu kişiye atanmış ders sayısı (kart çalışmadıysa 0). */
    private function assignedLessons(\PDO $db, int $userId): int
    {
        $terms = array_values(array_unique(array_filter([TermController::realActiveTermId(), TermController::activeTermId()])));
        if (!$terms || !SchemaCache::tableExists($db, 'dp_lessons')) {
            return 0;
        }
        $st = $db->prepare('SELECT COUNT(*) FROM dp_lessons l JOIN dp_tables t ON t.id = l.table_id WHERE l.teacher_id = ? AND t.term_id IN ('
            . implode(',', array_fill(0, count($terms), '?')) . ')');
        $st->execute([$userId, ...$terms]);
        return (int) $st->fetchColumn();
    }

    public function updateUser(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $db  = Database::getInstance()->getConnection();
        $uid = (int) $p['id'];
        $self = ($uid === Auth::id());

        $oldStmt = $db->prepare("
            SELECT u.id, u.username, u.first_name, u.last_name, u.email, u.phone, u.tc_no, u.role_id, u.status,
                   r.name AS role_name
            FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1
        ");
        $oldStmt->execute([$uid]);
        $oldUser = $oldStmt->fetch();
        if (!$oldUser) {
            $this->flash('error', 'Kullanıcı bulunamadı.');
            $this->redirect('/panel/super-admin/kullanicilar');
            return;
        }

        // Süper Admin kendi rolünü/durumunu değiştirerek kendini kilitleyemez
        if ($self) {
            $_POST['role_id'] = (string) $oldUser['role_id'];
            $_POST['status']  = 'active';
        }

        [$fields, $errors] = $this->validateUserInput($db, $uid);

        $password = $_POST['password'] ?? '';
        if ($password !== '' && ($pwErr = Auth::passwordProblem((string) $password)) !== null) {
            $errors[] = $pwErr;
        }

        [$branchIds, $branchErr] = $this->branchInput($db, $uid, (int) $fields['role_id']);
        if ($branchErr !== null) {
            $errors[] = $branchErr;
        }
        [$mobileSet, $mobile, $mobileErr] = $this->mobileInput($db, (int) $fields['role_id']);
        if ($mobileErr !== null) {
            $errors[] = $mobileErr;
        }

        // Son aktif Süper Admin korunur
        if (empty($errors) && $oldUser['role_name'] === 'admin') {
            $newRole = $this->findRole($db, (int) $fields['role_id']);
            $stillAdmin = $newRole && $newRole['name'] === 'admin' && $fields['status'] === 'active';
            if (!$stillAdmin && $this->otherActiveAdmins($db, $uid) === 0) {
                $errors[] = 'Sistemdeki son aktif Süper Admin değiştirilemez.';
            }
        }

        if (!empty($errors)) {
            $this->flash('error', implode(' ', $errors));
            $this->redirect('/panel/super-admin/kullanici/' . $uid);
            return;
        }

        if ($password !== '') {
            $fields['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        if ($mobileSet) {
            $mq = $db->prepare('SELECT mobile_access FROM users WHERE id = ?');
            $mq->execute([$uid]);
            $oldUser['mobile_access'] = $mq->fetchColumn() ?: null;
            $fields['mobile_access']  = $mobile; // açık oturum en geç Auth::REVALIDATE_EVERY sn'de bunu okur
        }

        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($fields)));
        $db->prepare("UPDATE users SET $set WHERE id = ?")
           ->execute([...array_values($fields), $uid]);
        if ($password !== '') {
            TeacherAccounts::clearTempExpiry($db, $uid); // elle verilen şifre geçici şifre süresini kaldırır (v23)
        }
        $oldBranches = array_keys(TeacherAccounts::branchesFor($db, [$uid])[$uid] ?? []);
        if ($branchIds !== null) {
            TeacherAccounts::setBranches($db, $uid, $branchIds);
        }

        // Rol, durum veya şifre değiştiyse hedefin açık oturumları geçersiz kılınır
        $securityChange = ((int) $fields['role_id'] !== (int) $oldUser['role_id'])
            || $fields['status'] !== $oldUser['status']
            || $password !== '';
        if ($securityChange && !$self) {
            Auth::revokeUserSessions($uid);
        }
        Auth::flushPermissionCache($uid);

        if (class_exists('AuditService')) {
            $newLog = $fields;
            $pwChanged = isset($newLog['password_hash']);
            unset($newLog['password_hash']);
            if ($pwChanged) {
                $newLog['password_changed'] = true;
            }
            unset($oldUser['role_name']);
            if ($branchIds !== null && array_diff($branchIds, $oldBranches) + array_diff($oldBranches, $branchIds)) {
                $oldUser['course_ids'] = $oldBranches;
                $newLog['course_ids']  = $branchIds;
            }
            AuditService::log('USER_UPDATE', 'users', 'user', $uid, $oldUser, $newLog);
        }

        $this->flash('success', 'Kullanıcı güncellendi.');
        $this->redirect('/panel/super-admin/kullanicilar');
    }

    public function deleteUser(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $uid = (int)$p['id'];
        if ($uid === Auth::id()) {
            $this->flash('error', 'Kendi hesabınızı pasifize edemezsiniz.');
            $this->redirect('/panel/super-admin/kullanicilar');
            return;
        }
        $db = Database::getInstance()->getConnection();
        $oldStmt = $db->prepare("
            SELECT u.username, u.status, u.role_id, r.name AS role_name
            FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1
        ");
        $oldStmt->execute([$uid]);
        $oldUser = $oldStmt->fetch() ?: null;
        if (!$oldUser) {
            $this->flash('error', 'Kullanıcı bulunamadı.');
            $this->redirect('/panel/super-admin/kullanicilar');
            return;
        }
        if ($oldUser['role_name'] === 'admin' && $this->otherActiveAdmins($db, $uid) === 0) {
            $this->flash('error', 'Sistemdeki son aktif Süper Admin pasifleştirilemez.');
            $this->redirect('/panel/super-admin/kullanicilar');
            return;
        }

        $db->prepare("UPDATE users SET status = 'passive' WHERE id = ?")->execute([$uid]);
        Auth::revokeUserSessions($uid); // açık oturum + "beni hatırla" token'ları kapanır

        if (class_exists('AuditService')) {
            unset($oldUser['role_name']);
            AuditService::log('USER_DEACTIVATE', 'users', 'user', $uid, $oldUser, ['status' => 'passive']);
        }
        $this->flash('success', 'Kullanıcı pasifize edildi ve açık oturumları kapatıldı.');
        $this->redirect('/panel/super-admin/kullanicilar');
    }

    /** POST /panel/super-admin/kullanici/{id}/aktif — Pasif kullanıcıyı tekrar aktif et */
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
        $this->redirect('/panel/super-admin/kullanicilar?durum=passive');
    }

    // ================================================================
    // ACL — KULLANICIYA ÖZEL YETKİ YÖNETİMİ
    // ================================================================

    /**
     * GET /panel/super-admin/kullanici/{id}/yetkiler
     * AJAX: Kullanıcının mevcut yetki durumunu JSON olarak döndür
     */
    public function userPermissionsJson(array $p = []): void
    {
        Auth::requireRole('admin'); // Tüm yetkileri yalnızca Süper Admin verir
        $uid = (int)$p['id'];

        $db  = Database::getInstance()->getConnection();

        // Kullanıcı bilgisi
        $uStmt = $db->prepare("
            SELECT r.*, u.id, u.first_name, u.last_name,
                   r.name AS role_name, r.label AS role_label
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? LIMIT 1
        ");
        $uStmt->execute([$uid]);
        $user = $uStmt->fetch();
        if (!$user) { $this->json(['error' => 'Kullanıcı bulunamadı.'], 404); return; }

        if ($user['role_name'] === 'admin') {
            $this->json(['error' => 'Süper Admin zaten tüm yetkilere sahiptir.'], 422);
            return;
        }

        // Tüm yetkiler — modüle göre grupla
        if (!class_exists('PermissionCatalog', false) && file_exists(APP_ROOT . '/core/PermissionCatalog.php')) {
            require_once APP_ROOT . '/core/PermissionCatalog.php';
        }
        $allPerms = $db->query(
            "SELECT id, module, action, label FROM permissions ORDER BY module, " . PermissionCatalog::actionOrderSql()
        )->fetchAll();
        // effective=false: rolün ailesinde ekranı yok, pencerede gösterilmez
        $family = Auth::familyOf((string) $user['role_name'], $user['base_role'] ?? null, $user['portal_type'] ?? null);
        $groupedRaw = [];
        foreach ($allPerms as $perm) {
            $slug = $perm['module'] . '_' . $perm['action'];
            $groupedRaw[$perm['module']][] = [
                'id'     => (int)$perm['id'],
                'effective' => PermissionCatalog::isEffective($slug, $family),
                'action' => $perm['action'],
                'label'  => $perm['label'],
            ];
        }
        $grouped = [];
        foreach (array_keys(PermissionCatalog::MODULE_LABELS) as $mk) {
            if (isset($groupedRaw[$mk])) {
                $grouped[$mk] = $groupedRaw[$mk];
                unset($groupedRaw[$mk]);
            }
        }
        foreach ($groupedRaw as $mk => $list) {
            $grouped[$mk] = $list;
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
            SELECT permission_id, type, expires_at
            FROM user_permissions
            WHERE user_id = ?
              AND (expires_at IS NULL OR expires_at > NOW())
        ");
        $upStmt->execute([$uid]);
        $userGrants = [];
        $userDenies = [];
        $expiry     = [];
        foreach ($upStmt->fetchAll() as $row) {
            if ($row['type'] === 'grant') $userGrants[] = (int)$row['permission_id'];
            else                          $userDenies[] = (int)$row['permission_id'];
            if (!empty($row['expires_at'])) {
                $expiry[(int)$row['permission_id']] = date('d.m.Y', strtotime($row['expires_at']));
            }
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
            'user_expiry'    => (object) $expiry,
        ]);
    }

    /**
     * POST /panel/super-admin/kullanici/{id}/yetkiler
     * AJAX: Kullanıcıya özel yetki istisnalarını kaydet
     *
     * Body (JSON): { "grants": [5,8,...], "denies": [12,...] }
     * CSRF: X-CSRF-Token header veya body._csrf_token
     */
    public function saveUserPermissions(array $p = []): void
    {
        Auth::requireRole('admin'); // Tüm yetkileri yalnızca Süper Admin verir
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

        // Yeni eklenen ekstra yetkiler için isteğe bağlı bitiş tarihi (Y-m-d, bugünden sonra)
        $newExpiry = null;
        $rawExp    = trim((string) ($body['expires_at'] ?? ''));
        if ($rawExp !== '') {
            $ts = strtotime($rawExp . ' 23:59:59');
            if ($ts === false || $ts <= time()) {
                $this->json(['error' => 'Bitiş tarihi bugünden sonra olmalıdır.'], 422);
                return;
            }
            $newExpiry = date('Y-m-d H:i:s', $ts);
        }

        $db      = Database::getInstance()->getConnection();
        $adminId = Auth::id();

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
        if ($targetUser['role_name'] === 'admin') {
            $this->json(['error' => 'Süper Admin zaten tüm yetkilere sahiptir.'], 422);
            return;
        }

        $permRows    = $db->query("SELECT id FROM permissions")->fetchAll(\PDO::FETCH_COLUMN);
        $validIds    = array_flip(array_map('intval', $permRows));
        $grants = array_values(array_filter($grants, fn($id) => isset($validIds[$id])));
        $denies = array_values(array_filter($denies, fn($id) => isset($validIds[$id])));

        // Mevcut kayıtlar: değişmeyen istisnaların süresi (expires_at) korunur
        $oldUpStmt = $db->prepare("SELECT permission_id, type, expires_at FROM user_permissions WHERE user_id = ? ORDER BY permission_id");
        $oldUpStmt->execute([$uid]);
        $oldGrants = [];
        $oldDenies = [];
        $oldKeep   = []; // "type:permId" => expires_at
        foreach ($oldUpStmt->fetchAll() as $row) {
            if ($row['type'] === 'grant') $oldGrants[] = (int) $row['permission_id'];
            else                          $oldDenies[] = (int) $row['permission_id'];
            $oldKeep[$row['type'] . ':' . (int) $row['permission_id']] = $row['expires_at'];
        }

        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM user_permissions WHERE user_id = ?")->execute([$uid]);

            $stmt = $db->prepare("
                INSERT INTO user_permissions (user_id, permission_id, type, granted_by, expires_at)
                VALUES (?, ?, ?, ?, ?)
            ");
            foreach (['grant' => $grants, 'deny' => $denies] as $type => $ids) {
                foreach ($ids as $permId) {
                    $key = $type . ':' . $permId;
                    $exp = array_key_exists($key, $oldKeep) ? $oldKeep[$key] : $newExpiry;
                    $stmt->execute([$uid, $permId, $type, $adminId, $exp]);
                }
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('saveUserPermissions: ' . $e->getMessage());
            $this->json(['error' => 'Kayıt sırasında hata oluştu.'], 500);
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
                ['grants' => $grants, 'denies' => $denies, 'new_expires_at' => $newExpiry]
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
     * GET /panel/super-admin/roller
     * Tüm rollerin yetki matrisini göster
     */
    public function roles(array $p = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();

        if (!class_exists('PermissionCatalog', false) && file_exists(APP_ROOT . '/core/PermissionCatalog.php')) {
            require_once APP_ROOT . '/core/PermissionCatalog.php';
        }

        // Eksik yetki sayfa açılışında EKLENMEZ (GET'te yazma yok); ekran Migrasyon Merkezi kartına yönlendirir
        $missingPerms = PermissionCatalog::missing($db);

        // Admin dışı tüm roller
        $roles = $db->query(
            "SELECT * FROM roles WHERE name != 'admin' ORDER BY sort_order"
        )->fetchAll();

        // Tüm yetkiler — modüle göre grupla
        $allPerms = $db->query(
            "SELECT id, module, action, label FROM permissions ORDER BY module, " . PermissionCatalog::actionOrderSql()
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

        // Modül ve aksiyon Türkçe etiketleri (merkezi katalog)
        $moduleLabels = PermissionCatalog::MODULE_LABELS;
        $actionLabels = PermissionCatalog::ACTION_LABELS;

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
            'missingPerms' => $missingPerms,
        ]);
    }

    /**
     * POST /panel/super-admin/rol/olustur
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
            $this->redirect('/panel/super-admin/roller');
            return;
        }

        if ($name === '' || !preg_match('/^[a-z0-9_]{2,50}$/', $name)) {
            $this->flash('error', 'Rol kodu yalnızca küçük harf, rakam ve alt çizgi (_) içermelidir (en az 2 karakter).');
            $this->redirect('/panel/super-admin/roller');
            return;
        }

        $validPortals = ['idareci', 'ogretmen', 'ogrenci', 'veli'];
        if (!in_array($portalType, $validPortals, true)) {
            $this->flash('error', 'Geçersiz ekran / portal tipi.');
            $this->redirect('/panel/super-admin/roller');
            return;
        }

        $exists = $db->prepare("SELECT id FROM roles WHERE name = ? LIMIT 1");
        $exists->execute([$name]);
        if ($exists->fetch() || in_array($name, array_merge(Auth::SYSTEM_ROLES, ['ortak', 'super_admin']), true)) {
            $this->flash('error', 'Bu rol kodu zaten kullanılıyor veya sistem için ayrılmış.');
            $this->redirect('/panel/super-admin/roller');
            return;
        }

        // Rol ailesi (base_role): klonlanan rolün ailesi; klon yoksa portal varsayılanı.
        // Özel roller route kapılarından bu aile üzerinden geçer, ince ayar izinlerle yapılır.
        $baseRole = match ($portalType) {
            'ogretmen' => 'ogretmen',
            'ogrenci'  => 'ogrenci',
            'veli'     => 'veli',
            default    => 'yonetici',
        };
        if ($cloneFromRoleId > 0) {
            $src = $db->prepare("SELECT name" . ($this->roleHasBaseRole($db) ? ", base_role" : "") . " FROM roles WHERE id = ? LIMIT 1");
            $src->execute([$cloneFromRoleId]);
            $srcRow = $src->fetch();
            if (!$srcRow || $srcRow['name'] === 'admin') {
                $this->flash('error', 'Süper Admin rolünden klonlanamaz; geçerli bir şablon rol seçin.');
                $this->redirect('/panel/super-admin/roller');
                return;
            }
            $srcFamily = in_array($srcRow['name'], Auth::SYSTEM_ROLES, true) ? $srcRow['name'] : (string) ($srcRow['base_role'] ?? '');
            if ($srcFamily !== '' && $srcFamily !== 'admin') {
                $baseRole = $srcFamily;
            }
        }

        $dashboardPath = class_exists('Portal')
            ? Portal::defaultDashboard($baseRole, $portalType)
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
            if ($hasPortalTypeCol && $this->roleHasBaseRole($db)) {
                $db->prepare("
                    INSERT INTO roles (name, label, portal_type, base_role, dashboard_path, color_hex, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ")->execute([$name, $label, $portalType, $baseRole, $dashboardPath, $colorHex, $nextSort]);
            } elseif ($hasPortalTypeCol) {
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
            $this->redirect('/panel/super-admin/roller');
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
                    'base_role'          => $baseRole,
                    'dashboard_path'     => $dashboardPath,
                    'clone_from_role_id' => $cloneFromRoleId > 0 ? $cloneFromRoleId : null,
                ]
            );
        }

        $msg = "\"{$label}\" rolü oluşturuldu" . ($clonedCount > 0 ? " ({$clonedCount} yetki klonlandı)." : '.');
        $this->flash('success', $msg);
        $this->redirect('/panel/super-admin/roller?rol=' . $newRoleId);
    }

    /**
     * POST /panel/super-admin/rol/{id}/yetkiler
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
            $this->redirect('/panel/super-admin/roller');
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
            $this->redirect('/panel/super-admin/roller');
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
        $this->redirect('/panel/super-admin/roller?rol=' . $roleId);
    }

    private function roleHasBaseRole(\PDO $db): bool
    {
        try {
            return (bool) $db->query("SHOW COLUMNS FROM roles LIKE 'base_role'")->fetch();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * POST /panel/super-admin/rol/{id}/guncelle
     * Rolün görünen adını ve rengini günceller (rol kodu sabittir; admin rolü değiştirilemez).
     */
    public function updateRole(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $roleId = (int) $p['id'];
        $label  = trim((string) ($_POST['label'] ?? ''));
        $color  = trim((string) ($_POST['color_hex'] ?? ''));

        $st = $db->prepare("SELECT id, name, label, color_hex FROM roles WHERE id = ? AND name <> 'admin' LIMIT 1");
        $st->execute([$roleId]);
        $old = $st->fetch();
        if (!$old) {
            $this->flash('error', 'Rol bulunamadı veya Süper Admin rolü değiştirilemez.');
            $this->redirect('/panel/super-admin/roller');
            return;
        }
        if ($label === '' || mb_strlen($label) > 100) {
            $this->flash('error', 'Rol görünen adı zorunludur (en fazla 100 karakter).');
            $this->redirect('/panel/super-admin/roller?rol=' . $roleId);
            return;
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = (string) $old['color_hex'];
        }

        $db->prepare("UPDATE roles SET label = ?, color_hex = ? WHERE id = ?")->execute([$label, $color, $roleId]);
        AuditService::log('ROLE_UPDATE', 'roles', 'role', $roleId,
            ['label' => $old['label'], 'color_hex' => $old['color_hex']],
            ['label' => $label, 'color_hex' => $color]);

        $this->flash('success', 'Rol bilgileri güncellendi.');
        $this->redirect('/panel/super-admin/roller?rol=' . $roleId);
    }

    /**
     * POST /panel/super-admin/rol/{id}/sil
     * Yalnızca özel roller silinebilir; sistem rolleri ve kullanıcısı olan roller silinemez.
     */
    public function deleteRole(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $roleId = (int) $p['id'];

        $st = $db->prepare("SELECT id, name, label FROM roles WHERE id = ? LIMIT 1");
        $st->execute([$roleId]);
        $role = $st->fetch();
        if (!$role || in_array($role['name'], Auth::SYSTEM_ROLES, true)) {
            $this->flash('error', 'Sistem rolleri silinemez.');
            $this->redirect('/panel/super-admin/roller');
            return;
        }
        $cnt = $db->prepare("SELECT COUNT(*) FROM users WHERE role_id = ?");
        $cnt->execute([$roleId]);
        if ((int) $cnt->fetchColumn() > 0) {
            $this->flash('error', 'Bu role atanmış kullanıcılar var; önce kullanıcıların rolünü değiştirin.');
            $this->redirect('/panel/super-admin/roller?rol=' . $roleId);
            return;
        }

        $db->beginTransaction();
        try {
            TrashBin::remove($db, 'rol', (string) ($role['label'] ?: $role['name']), [
                ['roles', 'id = ?', [$roleId]],
                ['role_permissions', 'role_id = ?', [$roleId]],
            ], [], Auth::id());
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('deleteRole: ' . $e->getMessage());
            $this->flash('error', 'Rol silinemedi.');
            $this->redirect('/panel/super-admin/roller');
            return;
        }
        Auth::flushPermissionCache();
        AuditService::log('ROLE_DELETE', 'roles', 'role', $roleId, ['name' => $role['name'], 'label' => $role['label']], null);

        $this->flash('success', '"' . $role['label'] . '" rolü silindi.');
        $this->redirect('/panel/super-admin/roller');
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

        if ($oldCourse) {
            TrashBin::remove($db, 'ders', trim((string) $oldCourse['name'] . ((string) ($oldCourse['code'] ?? '') !== '' ? ' (' . $oldCourse['code'] . ')' : '')),
                [['courses', 'id = ?', [$id]]], [], Auth::id());
        }
        if (class_exists('AuditService') && $oldCourse) {
            AuditService::log('COURSE_DELETE', 'settings', 'course', $id, $oldCourse, null);
        }
        $this->flash('success', 'Ders silindi.');
        $this->redirect('/panel/admin/dersler');
    }
}
