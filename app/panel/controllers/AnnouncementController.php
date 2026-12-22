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
            $where[] = '(a.title LIKE :s1 OR a.content LIKE :s2)';
            $binds[':s1'] = $binds[':s2'] = '%' . addcslashes($search, '%_\\') . '%';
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
        $announcements = self::withTargets($db, $stmt->fetchAll());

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
            'canEditRow'    => static fn (array $a): bool => Auth::roleGate(['admin', 'yonetici', 'ogretmen']) && Auth::can('announcements_update')
                && ($isAdmin || (int) $a['author_id'] === (int) Auth::id()),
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
        $this->renderForm(Database::getInstance()->getConnection(), null);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('announcements_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $db  = Database::getInstance()->getConnection();
        $in  = $this->readForm($db, null);
        if (is_string($in)) {
            $this->flash('error', $in);
            $_SESSION['ann_old'] = $_POST;
            $this->redirect('/panel/duyuru/yeni');
        }

        $data = ['author_id' => Auth::id()] + $in['columns'];
        $db->prepare('INSERT INTO announcements (' . implode(', ', array_keys($data)) . ')
            VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')')->execute(array_values($data));
        $id = (int) $db->lastInsertId();

        $this->flash('success', 'Duyuru oluşturuldu.' . $this->deliver($db, $id, $in));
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
        $announcement = self::withTargets(Database::getInstance()->getConnection(), [$this->fetchAnnouncement($id)])[0];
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

        if (!self::managesAll() && (int) $announcement['author_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $this->renderForm($db, $announcement);
    }

    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen']);
        Auth::requirePermission('announcements_update');
        CSRF::verifyOrFail();
        $id           = (int) ($params['id'] ?? 0);
        $announcement = $this->fetchAnnouncement($id);

        if (!self::managesAll() && (int) $announcement['author_id'] !== (int) Auth::id()) {
            $this->redirect('/panel/yetkisiz');
        }

        $db = Database::getInstance()->getConnection();

        $in = $this->readForm($db, $announcement);
        if (is_string($in)) {
            $this->flash('error', $in);
            $_SESSION['ann_old'] = $_POST;
            $this->redirect('/panel/duyuru/' . $id . '/duzenle');
        }

        $db->prepare('UPDATE announcements SET ' . implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($in['columns'])))
            . ' WHERE id = ?')->execute([...array_values($in['columns']), $id]);

        // Bildirim yalnız duyuru bu kayıtla yayına girdiyse gider (düzeltme yeniden bildirim göndermez)
        $wasLive = !empty($announcement['published_at']) && strtotime((string) $announcement['published_at']) <= time();
        $this->flash('success', 'Duyuru güncellendi.' . ($wasLive ? '' : $this->deliver($db, $id, $in)));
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
     * v95: birden çok hedef rol / sınıf; kural AnnouncementTargets::condition içinde (tek kaynak).
     * @return array{0:string,1:array<string,int|string>}
     */
    public static function visibilityCondition(int $userId, int $roleId, ?string $family = null, ?bool $multi = null): array
    {
        $family ??= AnnouncementTargets::familyOfRole(Database::getInstance()->getConnection(), $roleId);
        $multi  ??= AnnouncementTargets::ready(Database::getInstance()->getConnection());
        return AnnouncementTargets::condition($userId, $roleId, $family, $multi);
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

    /** Liste/detay satırlarına okunur hedef ekler: target_label, target_class_label. */
    private static function withTargets(\PDO $db, array $rows): array
    {
        $names   = self::roleNames($db);
        $targets = array_map(static fn (array $r): array => AnnouncementTargets::fromRow($r, $names), $rows);
        $classes = AnnouncementTargets::classNames($db, array_merge([], ...array_column($targets, 'classes')));
        $labels  = self::roleLabels($db);
        foreach ($rows as $i => &$r) {
            $t = $targets[$i];
            $r['target_label'] = $t['legacy'] !== null
                ? ($labels[$t['legacy']] ?? $t['legacy'])
                : (count($t['roles']) === count(AnnouncementTargets::ROLES) && !$t['classes'] ? 'Herkes'
                    : implode(', ', array_map(static fn (string $x): string => AnnouncementTargets::ROLES[$x], $t['roles'])));
            $r['target_class_label'] = implode(', ', array_map(static fn (int $c): string => $classes[$c] ?? 'silinmiş sınıf', $t['classes']));
        }
        unset($r);
        return $rows;
    }

    /** @return array<int,string> roles.id => name */
    private static function roleNames(\PDO $db): array
    {
        return array_map('strval', $db->query('SELECT id, name FROM roles')->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /** @return array<string,string> roles.name => görünen ad */
    private static function roleLabels(\PDO $db): array
    {
        return array_map('strval', $db->query("SELECT name, COALESCE(NULLIF(label, ''), name) FROM roles")->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    private function renderForm(\PDO $db, ?array $announcement): void
    {
        $target  = $announcement ? AnnouncementTargets::fromRow($announcement, self::roleNames($db))
            : ['roles' => array_keys(AnnouncementTargets::ROLES), 'classes' => [], 'legacy' => null];
        $classes = AnnouncementTargets::classes($db);
        // Başka dönemin sınıfına gitmiş eski duyuru düzenlenirken hedefi kaybolmasın
        $extra = array_diff($target['classes'], array_map('intval', array_column($classes, 'id')));
        foreach (AnnouncementTargets::classNames($db, $extra) as $cid => $name) {
            $classes[] = ['id' => $cid, 'name' => $name . ' (başka dönem)'];
        }
        $old = $_SESSION['ann_old'] ?? null;
        unset($_SESSION['ann_old']);
        if (is_array($old)) {
            $target['roles']   = AnnouncementTargets::parseRoles($old['roles'] ?? []);
            $target['classes'] = AnnouncementTargets::parseClasses($old['classes'] ?? []);
        }
        $live = $announcement && !empty($announcement['published_at']) && strtotime((string) $announcement['published_at']) <= time();
        $this->view('announcements/form', [
            'page_title'   => $announcement ? 'Duyuru Düzenle' : 'Yeni Duyuru',
            'announcement' => $announcement,
            'old'          => is_array($old) ? $old : null,
            'target'       => $target,
            'legacyLabel'  => $target['legacy'] !== null ? (self::roleLabels($db)[$target['legacy']] ?? $target['legacy']) : '',
            'classes'      => $classes,
            'ownClasses'   => TeacherScope::applies(),
            'isLive'       => $live,
            'smsReady'     => !$live && SmsService::getInstance()->isReady(),
            'canDelete'    => $announcement && Auth::roleGate(['admin', 'yonetici']) && Auth::can('announcements_delete'),
        ]);
    }

    /**
     * Form → kolonlar. Hata varsa mesaj döner.
     * @return array{columns:array<string,mixed>,title:string,content:string,roles:string[],classes:int[],live:bool,sms:bool}|string
     */
    private function readForm(\PDO $db, ?array $current): array|string
    {
        $text    = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        $title   = $text('title');
        $content = $text('content');
        if ($title === '' || $content === '') {
            return 'Başlık ve içerik zorunludur.';
        }
        $roles = AnnouncementTargets::parseRoles($_POST['roles'] ?? []);
        if (!$roles) {
            return 'Duyurunun kime gideceğini işaretleyin: Öğretmen, Öğrenci ya da Veli.';
        }
        $allowed = array_map('intval', array_column(AnnouncementTargets::classes($db), 'id'));
        if ($current) {
            $allowed = array_merge($allowed, AnnouncementTargets::fromRow($current, self::roleNames($db))['classes']);
        }
        $sent    = AnnouncementTargets::parseClasses($_POST['classes'] ?? []);
        $classes = AnnouncementTargets::parseClasses($sent, $allowed);
        // İşaretlenen sınıf bulunamadıysa boş liste «bütün sınıflar» sayılmasın
        if (count($classes) !== count($sent)) {
            return 'İşaretlenen sınıflardan biri artık listede yok. Sınıfları yeniden işaretleyin.';
        }
        if (!$classes && TeacherScope::applies()) {
            return 'En az bir sınıf işaretleyin. Öğretmen yalnız dersine girdiği sınıflara duyuru gönderebilir.';
        }

        $dates = [];
        foreach (['published_at' => 'Yayın tarihi', 'expires_at' => 'Bitiş tarihi'] as $k => $label) {
            $ts = $text($k) === '' ? null : strtotime($text($k));
            if ($ts === false) {
                return $label . ' okunamadı.';
            }
            $dates[$k] = $ts;
        }
        // İleri tarih seçildiyse o tarihte yayınlanır; yoksa «Hemen yayınla» şu anı yazar
        if (!empty($_POST['publish_now']) && ($dates['published_at'] === null || $dates['published_at'] <= time())) {
            $dates['published_at'] = time();
        }
        if ($dates['expires_at'] !== null && $dates['expires_at'] <= ($dates['published_at'] ?? time())) {
            return 'Bitiş tarihi yayın tarihinden sonra olmalı.';
        }

        $roleIds = ['ogretmen' => Roles::teacher(), 'ogrenci' => Roles::student(), 'veli' => Roles::guardian()];
        $target  = AnnouncementTargets::columns($roles, $classes, AnnouncementTargets::ready($db), $roleIds);
        if ($target === null) {
            return 'Birden çok rol ya da sınıf seçebilmek için Süper Admin › Migrasyon Merkezi\'nde «Önbüro Rolü, Duyuru Hedefleri» kartı çalıştırılmalı.';
        }
        $fmt = static fn (?int $ts): ?string => $ts === null ? null : date('Y-m-d H:i:s', $ts);
        return [
            'columns' => ['title' => mb_substr($title, 0, 300), 'content' => $content] + $target + [
                'is_pinned' => !empty($_POST['is_pinned']) ? 1 : 0,
                'published_at' => $fmt($dates['published_at']), 'expires_at' => $fmt($dates['expires_at']),
            ],
            'title' => $title, 'content' => $content, 'roles' => $roles, 'classes' => $classes,
            'live'  => $dates['published_at'] !== null && $dates['published_at'] <= time(),
            'draft' => $dates['published_at'] === null,
            'sms'   => !empty($_POST['send_sms']) && in_array('veli', $roles, true),
        ];
    }

    /** Yayına giren duyurunun bildirimi ve (işaretlendiyse) veli SMS'i; sonucu kullanıcıya anlatan ek cümle döner. */
    private function deliver(\PDO $db, int $id, array $in): string
    {
        if ($in['draft']) {
            return ' Taslak olarak kaydedildi; yayınlanana kadar kimse görmez.';
        }
        if (!$in['live']) {
            return ' Seçtiğiniz tarihte kendiliğinden görünür olacak; ileri tarihli duyuruda bildirim ve SMS gitmez.';
        }
        $n   = $this->sendAnnouncementNotifications($db, $id, $in['title'], $in['roles'], $in['classes']);
        $msg = " {$n} kişiye bildirim gönderildi.";
        return $in['sms'] ? $msg . ' ' . $this->notifyParentsBySms($db, $in['title'], $in['content'], $in['classes']) : $msg;
    }

    /** İşaretli sınıfların (yoksa bütün sınıfların) birincil velilerine SMS; sonuç cümlesi döner. */
    private function notifyParentsBySms(\PDO $db, string $title, string $content, array $classes): string
    {
        try {
            $sms = SmsService::getInstance();
            if (!$sms->isReady()) {
                return 'SMS servisi kapalı, SMS gönderilmedi.';
            }
            $tpl = $db->query("SELECT sms_body FROM sms_templates WHERE slug = 'announcement' AND is_active = 1 LIMIT 1")->fetchColumn();
            if (!$tpl) {
                return 'SMS Şablonları\'nda «Duyuru» şablonu kapalı, SMS gönderilmedi.';
            }
            $parents = AnnouncementTargets::parentContacts($db, $classes);
            if (!$parents) {
                return 'Telefonu kayıtlı veli bulunamadı, SMS gönderilmedi.';
            }
            $text = SmsTemplates::fill((string) $tpl, [
                'baslik' => $title,
                'icerik' => mb_substr(strip_tags($content), 0, 120),
                'kurum'  => SystemSettings::get('institution_name'),
            ]);
            $res = SmsBatches::run($db, ['source' => 'duyuru', 'title' => $title, 'body' => $text,
                'audience' => 'Veli · ' . ($classes ? implode(', ', AnnouncementTargets::classNames($db, $classes)) : 'Herkes')],
                array_map(static fn (array $p): array => $p + ['message' => $text], $parents));
            return $res['sent'] > 0 ? $res['sent'] . ' veliye SMS gönderildi.' . ($res['failed'] ? " {$res['failed']} SMS gitmedi; ayrıntı Gönderim Geçmişi'nde." : '')
                : 'SMS gönderilemedi; ayrıntı Gönderim Geçmişi\'nde.';
        } catch (\Throwable $e) {
            error_log('AnnouncementController::notifyParentsBySms error: ' . $e->getMessage());
            return 'SMS gönderilemedi.';
        }
    }

    private function sendAnnouncementNotifications(\PDO $db, int $annId, string $title, array $roles, array $classes): int
    {
        $userIds = AnnouncementTargets::recipients($db, $roles, $classes, (int) Auth::id());
        if (!$userIds) {
            return 0;
        }
        $url = '/panel/duyuru/' . $annId;
        foreach (array_chunk($userIds, 300) as $chunk) {
            $args = [];
            foreach ($chunk as $uid) {
                array_push($args, $uid, $title, $url);
            }
            $db->prepare("INSERT INTO notifications (user_id, type, title, action_url) VALUES "
                . implode(', ', array_fill(0, count($chunk), "(?, 'announcement', ?, ?)")))->execute($args);
        }
        if (class_exists('WebPush')) {
            WebPush::queue($userIds, 'Yeni duyuru', $title, $url);
        }
        return count($userIds);
    }
}
