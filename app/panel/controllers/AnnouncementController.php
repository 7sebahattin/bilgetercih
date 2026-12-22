<?php
/**
 * AnnouncementController — Duyuru Yönetimi
 *
 * Routes:
 *   GET  /panel/duyurular            → index()
 *   GET  /panel/duyuru/yeni          → create()
 *   POST /panel/duyuru/kaydet        → store()
 *   GET  /panel/duyuru/{id}          → show()
 *   GET  /panel/duyuru/{id}/duzenle  → edit()
 *   POST /panel/duyuru/{id}/guncelle → update()
 *   POST /panel/duyuru/{id}/sil      → destroy()
 */
class AnnouncementController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // LİSTE
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'kurucu', 'ogretmen', 'rehberlik',
                           'muhasebe', 'ogrenci', 'veli']);
        Auth::requirePermission('announcements_read');
        $db  = Database::getInstance()->getConnection();
        $pag = $this->paginate(20);

        $userId   = Auth::id();
        $roleId   = Auth::user()['role_id'] ?? 0;
        $isAdmin  = self::managesAll();
        $search   = trim($this->query('ara', ''));
        $pinned   = $this->query('sabitlenen', '');

        // Koşul: yayınlanmış + henüz sona ermemiş + (hedef rol eşleşiyor VEYA hedef sınıfta öğrenci)
        $where = [];
        $binds = [];

        if ($isAdmin) {
            // Adminler tüm duyuruları görür
        } else {
            // v64: yayın tarihi, bitiş, hedef rol VE hedef sınıf (detay sayfasıyla aynı kural)
            [$visSql, $visBinds] = self::visibilityCondition((int) $userId, (int) $roleId);
            $where[] = $visSql;
            $binds  += $visBinds;
        }

        if ($search !== '') {
            $where[] = '(a.title LIKE :s OR a.content LIKE :s)';
            $binds[':s'] = '%' . $search . '%';
        }
        if ($pinned === '1') {
            $where[] = 'a.is_pinned = 1';
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("SELECT COUNT(*) FROM announcements a $whereStr");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT a.*,
                   CONCAT(u.first_name,' ',u.last_name) AS author_name,
                   r.name AS target_role_name,
                   cl.name AS target_class_name
            FROM announcements a
            JOIN users u ON u.id = a.author_id
            LEFT JOIN roles r ON r.id = a.target_role_id
            LEFT JOIN classes cl ON cl.id = a.target_class_id
            $whereStr
            ORDER BY a.is_pinned DESC, a.published_at DESC, a.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $announcements = $stmt->fetchAll();

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('announcements/index', [
            'page_title'    => 'Duyurular',
            'announcements' => $announcements,
            'total'         => $total,
            'totalPages'    => $totalPages,
            'page'          => $pag['page'],
            'search'        => $search,
            'pinned'        => $pinned,
            'isAdmin'       => $isAdmin,
            'canCreate'     => Auth::roleGate(['admin', 'yonetici', 'ogretmen']) && Auth::can('announcements_create'),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // OLUŞTUR
    // ────────────────────────────────────────────────────────────────

    public function create(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('announcements_create');
        $db = Database::getInstance()->getConnection();
        [$roles, $classes] = $this->fetchRolesAndClasses($db);

        $this->view('announcements/form', [
            'page_title'   => 'Yeni Duyuru',
            'announcement' => null,
            'roles'        => $roles,
            'classes'      => $classes,
        ]);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('announcements_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $db = Database::getInstance()->getConnection();

        $title       = trim($_POST['title']   ?? '');
        $content     = trim($_POST['content'] ?? '');
        $targetRole  = (int)($_POST['target_role_id']  ?? 0) ?: null;
        $targetClass = (int)($_POST['target_class_id'] ?? 0) ?: null;
        $isPinned    = !empty($_POST['is_pinned']) ? 1 : 0;
        $publishNow  = !empty($_POST['publish_now']);
        $publishAt   = trim($_POST['published_at'] ?? '') ?: null;
        $expiresAt   = trim($_POST['expires_at']   ?? '') ?: null;

        if (!$title || !$content) {
            $this->flash('error', 'Başlık ve içerik zorunludur.');
            $this->redirect('/panel/duyuru/yeni');
        }

        if ($publishNow) {
            $publishAt = date('Y-m-d H:i:s');
        }

        $db->prepare("
            INSERT INTO announcements
                (author_id, title, content, target_role_id, target_class_id,
                 is_pinned, published_at, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([Auth::id(), $title, $content, $targetRole, $targetClass,
                     $isPinned, $publishAt, $expiresAt]);

        $id = (int) $db->lastInsertId();

        // Yayınlanıyorsa hedef kullanıcılara bildirim gönder
        if ($publishAt) {
            $this->sendAnnouncementNotifications($db, $id, $title, $targetRole, $targetClass);
            // SMS/WhatsApp ile velilere bildir
            $this->notifyParentsBySms($db, $title, $content, $targetRole, $targetClass);
        }

        $this->flash('success', 'Duyuru oluşturuldu.');
        $this->redirect('/panel/duyuru/' . $id);
    }

    // ────────────────────────────────────────────────────────────────
    // DETAY
    // ────────────────────────────────────────────────────────────────

    public function show(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'kurucu', 'ogretmen', 'rehberlik',
                           'muhasebe', 'ogrenci', 'veli']);
        Auth::requirePermission('announcements_read');
        $id = (int) ($params['id'] ?? 0);
        $announcement = $this->fetchAnnouncement($id);
        // v64 (IDOR): yönetici dışındakiler yalnız kendilerine yayınlanmış duyuruyu açar
        if (!self::managesAll() && !self::canView(Database::getInstance()->getConnection(), $id)) {
            $this->flash('error', 'Bu duyuruyu görüntüleme yetkiniz yok.');
            $this->redirect('/panel/duyurular');
        }
        $isAdmin = Auth::roleGate(['admin', 'yonetici', 'ogretmen']);
        $isOwnerOrMgr = ((int) $announcement['author_id'] === Auth::id() || self::managesAll());

        $this->view('announcements/show', [
            'page_title'   => $announcement['title'],
            'announcement' => $announcement,
            'isAdmin'      => $isAdmin,
            'canEdit'      => $isAdmin && $isOwnerOrMgr && Auth::can('announcements_update'),
            'canDelete'    => $isOwnerOrMgr && Auth::roleGate(['admin', 'yonetici']) && Auth::can('announcements_delete'),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // DÜZENLE
    // ────────────────────────────────────────────────────────────────

    public function edit(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('announcements_update');
        $id           = (int) ($params['id'] ?? 0);
        $announcement = $this->fetchAnnouncement($id);
        $db           = Database::getInstance()->getConnection();

        if (!self::managesAll() && $announcement['author_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        [$roles, $classes] = $this->fetchRolesAndClasses($db);

        $this->view('announcements/form', [
            'page_title'   => 'Duyuru Düzenle',
            'announcement' => $announcement,
            'roles'        => $roles,
            'classes'      => $classes,
        ]);
    }

    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('announcements_update');
        CSRF::verifyOrFail();
        $id           = (int) ($params['id'] ?? 0);
        $announcement = $this->fetchAnnouncement($id);

        if (!self::managesAll() && $announcement['author_id'] !== Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $db = Database::getInstance()->getConnection();

        $title       = trim($_POST['title']   ?? '');
        $content     = trim($_POST['content'] ?? '');
        $targetRole  = (int)($_POST['target_role_id']  ?? 0) ?: null;
        $targetClass = (int)($_POST['target_class_id'] ?? 0) ?: null;
        $isPinned    = !empty($_POST['is_pinned']) ? 1 : 0;
        $publishAt   = trim($_POST['published_at'] ?? '') ?: null;
        $expiresAt   = trim($_POST['expires_at']   ?? '') ?: null;

        if (!empty($_POST['publish_now']) && !$publishAt) {
            $publishAt = date('Y-m-d H:i:s');
        }

        if (!$title || !$content) {
            $this->flash('error', 'Başlık ve içerik zorunludur.');
            $this->redirect('/panel/duyuru/' . $id . '/duzenle');
        }

        $db->prepare("
            UPDATE announcements SET
                title=?, content=?, target_role_id=?, target_class_id=?,
                is_pinned=?, published_at=?, expires_at=?
            WHERE id=?
        ")->execute([$title, $content, $targetRole, $targetClass,
                     $isPinned, $publishAt, $expiresAt, $id]);

        $this->flash('success', 'Duyuru güncellendi.');
        $this->redirect('/panel/duyuru/' . $id);
    }

    // ────────────────────────────────────────────────────────────────
    // SİL
    // ────────────────────────────────────────────────────────────────

    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('announcements_delete');
        CSRF::verifyOrFail();
        $id = (int) ($params['id'] ?? 0);
        $ann = $this->fetchAnnouncement($id); // 404 check
        if (!self::managesAll() && (int) ($ann['author_id'] ?? 0) !== (int) Auth::id()) {
            Auth::denyAccess();
        }

        $db = Database::getInstance()->getConnection();
        TrashBin::remove($db, 'duyuru', (string) ($ann['title'] ?? 'Duyuru'),
            [['announcements', 'id = ?', [$id]]], [], Auth::id());

        $this->flash('success', 'Duyuru silindi.');
        $this->redirect('/panel/duyurular');
    }

    // ────────────────────────────────────────────────────────────────
    // PRIVATE HELPERS
    // ────────────────────────────────────────────────────────────────

    /** Bütün duyuruları yönetir mi? Yönetici/kurucu; düzenleme ya da silme yetkisi verilen idari personel (v91). Öğretmen yalnız kendininkini. */
    private static function managesAll(): bool
    {
        return Auth::hasRole(['admin', 'yonetici'])
            || (Auth::isOffice() && (Auth::can('announcements_update') || Auth::can('announcements_delete')));
    }

    /**
     * Yönetici olmayan bir kullanıcının görebileceği duyuru koşulu (v64). Yazar kendi duyurusunu her zaman
     * görür; ötekiler yalnız yayınlanmış, süresi dolmamış, hedef rolü kendisi (ya da hedefsiz) olan ve
     * hedef sınıfı varsa o sınıfla bağı bulunan (öğrenci: şube kaydı; veli: çocuğunun kaydı;
     * öğretmen: şubede dersi) duyuruyu görür. Bağlama adları benzersiz (yerel PDO hazırlamasıyla uyumlu).
     * @return array{0:string,1:array<string,int>}
     */
    public static function visibilityCondition(int $userId, int $roleId): array
    {
        $sql = "(a.author_id = :vis_author OR ("
             . "a.published_at IS NOT NULL AND a.published_at <= NOW()"
             . " AND (a.expires_at IS NULL OR a.expires_at > NOW())"
             . " AND (a.target_role_id IS NULL OR a.target_role_id = :vis_rid)"
             . " AND (a.target_class_id IS NULL"
             . " OR EXISTS (SELECT 1 FROM class_enrollments vce WHERE vce.class_id = a.target_class_id AND vce.left_at IS NULL"
             . " AND (vce.student_id = :vis_student OR vce.student_id IN (SELECT vsg.student_id FROM student_guardian_links vsg WHERE vsg.guardian_id = :vis_guardian)))"
             . " OR EXISTS (SELECT 1 FROM class_schedules vcs WHERE vcs.class_id = a.target_class_id AND vcs.teacher_id = :vis_teacher)"
             . ")))";
        return [$sql, [
            ':vis_author'   => $userId,
            ':vis_rid'      => $roleId,
            ':vis_student'  => $userId,
            ':vis_guardian' => $userId,
            ':vis_teacher'  => $userId,
        ]];
    }

    /** Oturumdaki (yönetici olmayan) kullanıcı bu duyuruyu görebilir mi? */
    private static function canView(\PDO $db, int $annId): bool
    {
        [$visSql, $visBinds] = self::visibilityCondition((int) Auth::id(), (int) (Auth::user()['role_id'] ?? 0));
        $st = $db->prepare("SELECT 1 FROM announcements a WHERE a.id = :ann_id AND {$visSql} LIMIT 1");
        $st->execute([':ann_id' => $annId] + $visBinds);
        return (bool) $st->fetchColumn();
    }

    private function fetchAnnouncement(int $id): array
    {
        if (!$id) $this->redirect('/panel/duyurular');
        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            SELECT a.*,
                   CONCAT(u.first_name,' ',u.last_name) AS author_name,
                   r.name AS target_role_name,
                   cl.name AS target_class_name
            FROM announcements a
            JOIN users u ON u.id = a.author_id
            LEFT JOIN roles r ON r.id = a.target_role_id
            LEFT JOIN classes cl ON cl.id = a.target_class_id
            WHERE a.id=? LIMIT 1
        ");
        $stmt->execute([$id]);
        $ann = $stmt->fetch();
        if (!$ann) $this->redirect('/panel/duyurular');
        return $ann;
    }

    private function fetchRolesAndClasses(\PDO $db): array
    {
        $roles   = $db->query("SELECT id, name FROM roles ORDER BY id")->fetchAll();
        $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll();
        return [$roles, $classes];
    }

    private function notifyParentsBySms(\PDO $db, string $title, string $content,
                                         ?int $targetRole, ?int $targetClass): void
    {
        try {
            $sms = SmsService::getInstance();
            if (!$sms->isEnabled()) return;

            // announcement şablonunu yükle
            $tplStmt = $db->prepare("SELECT sms_body, wp_body FROM sms_templates WHERE slug='announcement' AND is_active=1 LIMIT 1");
            $tplStmt->execute();
            $tpl = $tplStmt->fetch();
            if (!$tpl) return;

            // Kurum adı
            require_once APP_ROOT . '/core/SystemSettings.php';
            $institutionName = SystemSettings::get('institution_name');

            // Hedef velilerin telefonlarını bul
            $where = ["u.status = 'active'", "u.phone IS NOT NULL", "u.phone != ''"];
            $binds = [];

            if ($targetClass) {
                // Belirli sınıftaki öğrencilerin velileri
                $phoneStmt = $db->prepare("
                    SELECT DISTINCT gu.phone
                    FROM class_enrollments ce
                    JOIN student_guardian_links sgl ON sgl.student_id = ce.student_id AND sgl.is_primary = 1
                    JOIN users gu ON gu.id = sgl.guardian_id AND gu.phone IS NOT NULL AND gu.phone != ''
                    WHERE ce.class_id = ? AND ce.left_at IS NULL
                ");
                $phoneStmt->execute([$targetClass]);
            } elseif ($targetRole) {
                // Belirli role hedef ise, veli rolü ise direkt velilere; değilse öğrenci velilerine
                $veliRoleStmt = $db->prepare("SELECT id FROM roles WHERE name='veli' LIMIT 1");
                $veliRoleStmt->execute();
                $veliRoleId = $veliRoleStmt->fetchColumn();

                if ($targetRole == $veliRoleId) {
                    $phoneStmt = $db->prepare("
                        SELECT DISTINCT u.phone FROM users u
                        WHERE u.role_id = ? AND u.status='active' AND u.phone IS NOT NULL AND u.phone != ''
                    ");
                    $phoneStmt->execute([$targetRole]);
                } else {
                    // Hedef öğrenci ise velilerine gönder, yoksa atla
                    $ogrenciRoleStmt = $db->prepare("SELECT id FROM roles WHERE name='ogrenci' LIMIT 1");
                    $ogrenciRoleStmt->execute();
                    $ogrenciRoleId = $ogrenciRoleStmt->fetchColumn();

                    if ($targetRole == $ogrenciRoleId) {
                        $phoneStmt = $db->prepare("
                            SELECT DISTINCT gu.phone
                            FROM users s
                            JOIN student_guardian_links sgl ON sgl.student_id = s.id AND sgl.is_primary = 1
                            JOIN users gu ON gu.id = sgl.guardian_id AND gu.phone IS NOT NULL AND gu.phone != ''
                            WHERE s.role_id = ? AND s.status='active'
                        ");
                        $phoneStmt->execute([$targetRole]);
                    } else {
                        return; // Öğretmen/muhasebe vb. hedefte SMS gereksiz
                    }
                }
            } else {
                // Tüm velilere gönder
                $phoneStmt = $db->prepare("
                    SELECT DISTINCT gu.phone
                    FROM student_guardian_links sgl
                    JOIN users gu ON gu.id = sgl.guardian_id AND gu.phone IS NOT NULL AND gu.phone != ''
                    WHERE sgl.is_primary = 1
                ");
                $phoneStmt->execute();
            }

            $phones = $phoneStmt->fetchAll(\PDO::FETCH_COLUMN);
            if (empty($phones)) return;

            $msgBody = $sms->template($tpl['sms_body'], [
                'baslik' => $title,
                'icerik' => mb_substr(strip_tags($content), 0, 120),
                'kurum'  => $institutionName,
            ]);

            $sms->sendSame($phones, $msgBody);
        } catch (\Exception $e) {
            error_log('AnnouncementController::notifyParentsBySms error: ' . $e->getMessage());
        }
    }

    private function sendAnnouncementNotifications(\PDO $db, int $annId, string $title,
                                                    ?int $targetRole, ?int $targetClass): void
    {
        // Hedef kullanıcıları bul
        $where = ["u.status = 'active'", 'u.id != :me'];
        $binds = [':me' => Auth::id()];

        if ($targetRole) {
            $where[] = 'u.role_id = :rid';
            $binds[':rid'] = $targetRole;
        }
        if ($targetClass) {
            $where[] = 'EXISTS (SELECT 1 FROM class_enrollments ce WHERE ce.student_id=u.id AND ce.class_id=:cid AND ce.left_at IS NULL)';
            $binds[':cid'] = $targetClass;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);
        $uStmt    = $db->prepare("SELECT u.id FROM users u $whereStr");
        $uStmt->execute($binds);
        $userIds  = $uStmt->fetchAll(\PDO::FETCH_COLUMN);

        if (empty($userIds)) return;

        $ins = $db->prepare("
            INSERT INTO notifications (user_id, type, title, body, action_url)
            VALUES (?, 'announcement', ?, ?, ?)
        ");
        foreach ($userIds as $uid) {
            $ins->execute([
                $uid,
                $title,
                null,
                '/panel/duyuru/' . $annId,
            ]);
        }
        if (class_exists('WebPush')) {
            WebPush::queue(array_map('intval', $userIds), 'Yeni duyuru', (string) $title, '/panel/duyuru/' . $annId);
        }
    }
}
