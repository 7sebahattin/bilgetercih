<?php
/**
 * NotificationController — Bildirim Yönetimi
 *
 * Routes:
 *   GET  /panel/bildirimler          → index()
 *   POST /panel/bildirim/{id}/oku    → markRead()
 *   POST /panel/bildirimler/tumunu-oku → markAll()
 */
class NotificationController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        $db     = Database::getInstance()->getConnection();
        $userId = Auth::id();

        if (($_GET['ajax'] ?? '') === 'count') {
            // v52: oturum kilidini hemen bırak; arka plandaki sayaç isteği aynı anda açılan sayfayı bekletmesin
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $unreadStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
            $unreadStmt->execute([$userId]);
            $unreadCount = (int) $unreadStmt->fetchColumn();
            $this->json(['count' => $unreadCount]);
        }

        $pag    = $this->paginate(30);
        $filter = $this->query('filtre', ''); // 'okunmamis' | ''

        $where = ['n.user_id = :uid'];
        $binds = [':uid' => $userId];

        if ($filter === 'okunmamis') {
            $where[] = 'n.is_read = 0';
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $countStmt = $db->prepare("SELECT COUNT(*) FROM notifications n $whereStr");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT * FROM notifications n
            $whereStr
            ORDER BY n.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $notifications = $stmt->fetchAll();

        $unreadStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
        $unreadStmt->execute([$userId]);
        $unread = (int) $unreadStmt->fetchColumn();

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('notifications/index', [
            'page_title'    => 'Bildirimler',
            'notifications' => $notifications,
            'total'         => $total,
            'totalPages'    => $totalPages,
            'page'          => $pag['page'],
            'filter'        => $filter,
            'unread'        => $unread,
        ]);
    }

    public function markRead(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        $db->prepare("
            UPDATE notifications SET is_read=1
            WHERE id=? AND user_id=?
        ")->execute([$id, Auth::id()]);

        // AJAX isteği ise JSON dön
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }

        // Varsa action_url'ye yönlendir — yalnız kendi bildirimi (v65: başka kullanıcının bağlantısı okunmaz)
        $stmt = $db->prepare("SELECT action_url FROM notifications WHERE id=? AND user_id=? LIMIT 1");
        $stmt->execute([$id, Auth::id()]);
        $n = $stmt->fetch();
        $this->redirect(self::safeActionUrl($n['action_url'] ?? null));
    }

    /** Bildirim bağlantısı yalnız site içi yol olabilir ('/panel/...'); dış adres / '//' kabul edilmez. */
    public static function safeActionUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//') || str_contains($url, '\\')
            || preg_match('/[\x00-\x1F]/', $url)) {
            return '/panel/bildirimler';
        }
        return $url;
    }

    public function markAll(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        $db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")
           ->execute([Auth::id()]);

        $this->flash('success', 'Tüm bildirimler okundu olarak işaretlendi.');
        $this->redirect('/panel/bildirimler');
    }
}
