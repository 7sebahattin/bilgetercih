<?php

class FeedbackController extends PanelController
{
    /** POST /panel/feedback — Kullanıcıdan geri bildirim kaydet (AJAX) */
    public function store(): void
    {
        CSRF::verifyOrFail();

        $type    = $_POST['type'] ?? 'bug';
        $message = trim($_POST['message'] ?? '');
        $pageUrl = trim($_POST['page_url'] ?? '');

        if ($message === '') {
            $this->json(['error' => 'Mesaj alanı boş olamaz.'], 422);
            return;
        }

        if (!in_array($type, ['bug', 'suggestion', 'request'], true)) {
            $type = 'bug';
        }

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            INSERT INTO feedback (user_id, type, page_url, message)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([Auth::id(), $type, $pageUrl ?: null, $message]);

        // Sistem Ayarları › E-posta › «Yeni geri bildirimi e-postayla bildir» (v32)
        if (class_exists('Mailer')) {
            $u     = Auth::user() ?? [];
            $types = ['bug' => 'Hata', 'suggestion' => 'Öneri', 'request' => 'İstek'];
            Mailer::notifyLater(
                'mail_notify_feedback',
                'Yeni geri bildirim (' . ($types[$type] ?? $type) . ')',
                'Gönderen: ' . trim(($u['full_name'] ?? '') . ' (' . ($u['role_name'] ?? '') . ')') . "\n"
                . 'Sayfa: ' . ($pageUrl !== '' ? $pageUrl : '-') . "\n\n"
                . mb_substr($message, 0, 3000) . "\n\n"
                . 'Panelde: Süper Admin › Geri Bildirimler.'
            );
        }
        $this->json(['success' => true, 'message' => 'Geri bildirim kaydedildi.']);
    }

    /** GET /panel/super-admin/geribildirimler — Admin geri bildirim listesi */
    public function index(): void
    {
        Auth::requireRole('admin');
        $db   = Database::getInstance()->getConnection();
        $page = $this->paginate(25);

        $status = $_GET['durum'] ?? 'all';
        $where  = '';
        $binds  = [];
        if (in_array($status, ['new', 'read', 'resolved'], true)) {
            $where = "WHERE f.status = :status";
            $binds[':status'] = $status;
        }

        $fbStmt = $db->prepare("
            SELECT f.*, u.first_name, u.last_name, u.username,
                   r.label AS role_label, r.color_hex
            FROM feedback f
            JOIN users u ON u.id = f.user_id
            JOIN roles r ON r.id = u.role_id
            {$where}
            ORDER BY f.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) $fbStmt->bindValue($k, $v);
        $fbStmt->bindValue(':limit',  $page['limit'],  \PDO::PARAM_INT);
        $fbStmt->bindValue(':offset', $page['offset'], \PDO::PARAM_INT);
        $fbStmt->execute();
        $feedbacks = $fbStmt->fetchAll();

        $countStmt = $db->prepare("SELECT COUNT(*) FROM feedback f {$where}");
        foreach ($binds as $k => $v) $countStmt->bindValue($k, $v);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        $page['total_pages'] = (int) ceil($total / $page['limit']);

        $newCount = (int) $db->query("SELECT COUNT(*) FROM feedback WHERE status = 'new'")->fetchColumn();

        $this->view('admin/feedback', [
            'page_title'  => 'Geri Bildirimler',
            'feedbacks'   => $feedbacks,
            'total'       => $total,
            'page'        => $page,
            'status'      => $status,
            'newCount'    => $newCount,
        ]);
    }

    /** POST /panel/super-admin/geribildirim/{id} — Durumu güncelle */
    public function update(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $id        = (int)$p['id'];
        $newStatus = $_POST['status'] ?? 'read';
        $adminNote = trim($_POST['admin_note'] ?? '');

        if (!in_array($newStatus, ['new', 'read', 'resolved'], true)) {
            $newStatus = 'read';
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("
            UPDATE feedback
            SET status = ?, admin_note = ?, resolved_at = IF(? = 'resolved', NOW(), NULL)
            WHERE id = ?
        ")->execute([$newStatus, $adminNote ?: null, $newStatus, $id]);

        $this->flash('success', 'Geri bildirim güncellendi.');
        $this->redirect('/panel/super-admin/geribildirimler');
    }

}
