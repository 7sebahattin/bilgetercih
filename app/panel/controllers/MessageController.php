<?php
/**
 * MessageController — Dahili Mesajlaşma
 *
 * Routes:
 *   GET  /panel/mesajlar             → index()   (gelen kutusu)
 *   GET  /panel/mesaj/yeni           → create()
 *   POST /panel/mesaj/gonder         → send()
 *   GET  /panel/mesaj/{id}           → show()
 *   POST /panel/mesaj/{id}/yanıtla   → reply()
 *   POST /panel/mesaj/{id}/sil       → destroy()
 */
class MessageController extends PanelController
{
    /** Mesajları açabilen kullanıcılar: aktif Süper Admin hesapları (v95). @return int[] */
    private static function openers(\PDO $db): array
    {
        return array_map('intval', $db->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
            WHERE r.name = 'admin' AND u.status = 'active'")->fetchAll(\PDO::FETCH_COLUMN));
    }

    // ────────────────────────────────────────────────────────────────
    // GELEN KUTUSU
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole('admin'); // v95: mesajlar yalnız Süper Admin'de
        $db    = Database::getInstance()->getConnection();
        Auth::requirePermission('messages_read');
        $pag   = $this->paginate(25);
        $userId = Auth::id();
        $tab    = $this->query('kutu', 'gelen');

        if ($tab === 'gonderilen') {
            // Gönderilen mesajlar
            $countStmt = $db->prepare("
                SELECT COUNT(*) FROM messages m
                WHERE m.sender_id = ? AND m.parent_id IS NULL
            ");
            $countStmt->execute([$userId]);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT m.*,
                       CONCAT(u.first_name,' ',u.last_name) AS sender_name,
                       COUNT(mr.id) AS recipient_count,
                       SUM(mr.is_read) AS read_count
                FROM messages m
                JOIN users u ON u.id = m.sender_id
                LEFT JOIN message_recipients mr ON mr.message_id = m.id
                WHERE m.sender_id = :uid AND m.parent_id IS NULL
                GROUP BY m.id
                ORDER BY m.created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':uid', $userId, \PDO::PARAM_INT);
        } else {
            // Gelen kutusu
            $countStmt = $db->prepare("
                SELECT COUNT(*) FROM message_recipients mr
                JOIN messages m ON m.id = mr.message_id
                WHERE mr.recipient_id = ? AND mr.is_deleted = 0 AND m.parent_id IS NULL
            ");
            $countStmt->execute([$userId]);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT m.*,
                       CONCAT(u.first_name,' ',u.last_name) AS sender_name,
                       mr.is_read, mr.read_at
                FROM message_recipients mr
                JOIN messages m ON m.id = mr.message_id
                JOIN users u ON u.id = m.sender_id
                WHERE mr.recipient_id = :uid AND mr.is_deleted = 0 AND m.parent_id IS NULL
                ORDER BY m.created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':uid', $userId, \PDO::PARAM_INT);
        }

        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $messages = $stmt->fetchAll();

        // Okunmamış sayısı
        $unreadStmt = $db->prepare("
            SELECT COUNT(*) FROM message_recipients mr
            JOIN messages m ON m.id = mr.message_id
            WHERE mr.recipient_id=? AND mr.is_read=0 AND mr.is_deleted=0 AND m.parent_id IS NULL
        ");
        $unreadStmt->execute([$userId]);
        $unread = (int) $unreadStmt->fetchColumn();

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('messages/index', [
            'page_title' => 'Mesajlar',
            'messages'   => $messages,
            'total'      => $total,
            'totalPages' => $totalPages,
            'page'       => $pag['page'],
            'tab'        => $tab,
            'unread'     => $unread,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // YENİ MESAJ FORMU
    // ────────────────────────────────────────────────────────────────

    public function create(array $params = []): void
    {
        Auth::requireRole('admin'); // v95: mesajlar yalnız Süper Admin'de
        Auth::requirePermission('messages_create');
        $db = Database::getInstance()->getConnection();

        $userId       = Auth::id();
        $isRestricted = Auth::hasRole(['ogrenci', 'veli']);
        // Öğrenci/veli: yalnız kendi (çocuğunun) şube öğretmenleri, danışmanı, idare ve kendisine yazanlar (v65)
        [$scopeSql, $scopeBinds] = $isRestricted
            ? self::recipientScope($db, (int) $userId, Auth::hasRole('veli'))
            : ['1 = 1', []];

        // Mesaj gönderebileceği kullanıcılar (kendisi hariç, aktif)
        $users = $db->prepare("
            SELECT u.id,
                   CONCAT(u.first_name,' ',u.last_name) AS name,
                   r.label AS role_name, r.name AS role_slug
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.status='active' AND u.id != :me AND {$scopeSql}
            ORDER BY r.id, u.first_name, u.last_name
        ");
        $users->execute([':me' => $userId] + $scopeBinds);
        $users = $users->fetchAll();

        // Sınıflar ve öğrenci eşleştirmesi (öğrenci ve velilere açma)
        if ($isRestricted) {
            $classes = [];
        } else {
            $classes = $db->query("
                SELECT c.id, c.name,
                       GROUP_CONCAT(ce.student_id) AS student_ids
                FROM classes c
                LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
                GROUP BY c.id
                ORDER BY c.name
            ")->fetchAll();
        }

        $replyToId = (int) $this->query('yanit', 0);
        $replyTo   = null;
        if ($replyToId) {
            $isAdmin = Auth::hasRole('admin') ? 1 : 0;
            $rStmt = $db->prepare("
                SELECT m.id, m.subject
                FROM messages m
                LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_id = ?
                WHERE m.id = ? AND (? = 1 OR m.sender_id = ? OR mr.recipient_id IS NOT NULL)
                LIMIT 1
            ");
            $rStmt->execute([$userId, $replyToId, $isAdmin, $userId]);
            $replyTo = $rStmt->fetch();
        }

        $this->view('messages/compose', [
            'page_title' => $replyTo ? 'Yanıtla' : 'Yeni Mesaj',
            'users'      => $users,
            'classes'    => $classes,
            'replyTo'    => $replyTo,
        ]);
    }

    /** Öğrenci/velinin her zaman yazabileceği idare rolleri (Süper Admin listede yok; yazana yanıt verilebilir). */
    public const RESTRICTED_STAFF_ROLES = ['yonetici', 'rehberlik', 'muhasebe'];

    /**
     * Öğrenci/veli için alıcı kapsamı (users u + roles r takma adlarıyla WHERE parçası):
     *   idare (yönetici, rehberlik, muhasebe; bu tabanlı özel roller dahil)
     *   + öğrencinin (velide çocuklarının) aktif şubelerinde dersi olan öğretmenler
     *   + danışman öğretmen (kolon varsa)
     *   + daha önce kendisine mesaj gönderen kişi (yanıt verebilsin).
     * @return array{0:string,1:array<string,int>}
     */
    public static function recipientScope(\PDO $db, int $userId, bool $isGuardian): array
    {
        $kids = $isGuardian
            ? "(SELECT rs_g.student_id FROM student_guardian_links rs_g WHERE rs_g.guardian_id = :rs_me1)"
            : "(SELECT :rs_me1)";
        $roles = "'" . implode("','", self::RESTRICTED_STAFF_ROLES) . "'";
        $parts = ["r.name IN ({$roles})"];
        if (SchemaCache::columnExists($db, 'roles', 'base_role')) {
            $parts[] = "r.base_role IN ({$roles})";
        }
        $parts[] = "EXISTS (SELECT 1 FROM class_schedules rs_cs
                            JOIN class_enrollments rs_ce ON rs_ce.class_id = rs_cs.class_id AND rs_ce.left_at IS NULL
                            WHERE rs_cs.teacher_id = u.id AND rs_cs.is_active = 1 AND rs_ce.student_id IN {$kids})";
        $binds = [':rs_me1' => $userId, ':rs_me3' => $userId];
        if (SchemaCache::columnExists($db, 'student_profiles', 'advisor_teacher_id')) {
            $parts[] = "u.id IN (SELECT rs_sp.advisor_teacher_id FROM student_profiles rs_sp WHERE rs_sp.user_id IN "
                . str_replace(':rs_me1', ':rs_me2', $kids) . ")";
            $binds[':rs_me2'] = $userId;
        }
        $parts[] = "EXISTS (SELECT 1 FROM messages rs_m JOIN message_recipients rs_mr ON rs_mr.message_id = rs_m.id
                            WHERE rs_m.sender_id = u.id AND rs_mr.recipient_id = :rs_me3)";
        return ['(' . implode(' OR ', $parts) . ')', $binds];
    }

    // ────────────────────────────────────────────────────────────────
    // MESAJ GÖNDER
    // ────────────────────────────────────────────────────────────────

    public function send(array $params = []): void
    {
        Auth::requireRole('admin'); // v95: mesajlar yalnız Süper Admin'de
        Auth::requirePermission('messages_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $db          = Database::getInstance()->getConnection();
        $senderId    = Auth::id();
        $subject     = trim($_POST['subject'] ?? '') ?: null;
        $body        = trim($_POST['body']    ?? '');
        $parentId    = (int)($_POST['parent_id'] ?? 0) ?: null;
        $recipientIds = array_map('intval', (array)($_POST['recipient_id'] ?? []));
        $recipientIds = array_values(array_unique(array_filter(
            $recipientIds,
            fn(int $id): bool => $id > 0 && $id !== $senderId
        )));

        if (!$body || empty($recipientIds)) {
            $this->flash('error', 'Mesaj içeriği ve en az bir alıcı gereklidir.');
            $this->redirect('/panel/mesaj/yeni');
        }

        // Öğrenci/veli yalnızca kendi öğretmenlerine, idareye ve kendisine yazanlara gönderebilir (v65)
        if (Auth::hasRole(['ogrenci', 'veli'])) {
            [$scopeSql, $scopeBinds] = self::recipientScope($db, (int) $senderId, Auth::hasRole('veli'));
            $ph = [];
            $idBinds = [];
            foreach ($recipientIds as $i => $rid) {
                $ph[] = ':rcp' . $i;
                $idBinds[':rcp' . $i] = $rid;
            }
            $allowedStmt  = $db->prepare("
                SELECT u.id
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE u.status = 'active'
                  AND u.id IN (" . implode(',', $ph) . ")
                  AND {$scopeSql}
            ");
            $allowedStmt->execute($idBinds + $scopeBinds);
            $allowedIds = array_map('intval', $allowedStmt->fetchAll(\PDO::FETCH_COLUMN));

            if (count($allowedIds) !== count($recipientIds)) {
                $this->denyAccess();
            }
            $recipientIds = $allowedIds;
        }

        if ($parentId && !Auth::hasRole('admin')) {
            $pChk = $db->prepare("
                SELECT 1 FROM messages m
                LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_id = ?
                WHERE m.id = ? AND (m.sender_id = ? OR mr.recipient_id IS NOT NULL)
                LIMIT 1
            ");
            $pChk->execute([$senderId, $parentId, $senderId]);
            if (!$pChk->fetchColumn()) {
                $this->denyAccess();
            }
        }

        $db->beginTransaction();
        try {
            $db->prepare("
                INSERT INTO messages (sender_id, subject, body, parent_id)
                VALUES (?, ?, ?, ?)
            ")->execute([$senderId, $subject, $body, $parentId]);
            $msgId = (int) $db->lastInsertId();

            $ins = $db->prepare("
                INSERT INTO message_recipients (message_id, recipient_id)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE is_deleted=0
            ");
            $pushIds = [];
            $openers = self::openers($db);
            foreach ($recipientIds as $rid) {
                if ($rid === $senderId) continue;
                $ins->execute([$msgId, $rid]);

                // Bildirim: mesajı açamayan kullanıcıya boş bildirim gitmez (v95)
                if (!in_array((int) $rid, $openers, true)) continue;
                $db->prepare("
                    INSERT INTO notifications (user_id, type, title, action_url)
                    VALUES (?, 'message', ?, ?)
                ")->execute([$rid, 'Yeni mesaj: ' . ($subject ?: '(Konusuz)'), '/panel/mesaj/' . $msgId]);
                $pushIds[] = (int) $rid;
            }

            $db->commit();
            if (class_exists('WebPush') && !empty($pushIds)) {
                WebPush::queue($pushIds, 'Yeni mesaj', (string) ($subject ?: '(Konusuz)'), '/panel/mesaj/' . $msgId);
            }
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Mesaj gönderilemedi.');
            $this->redirect('/panel/mesaj/yeni');
        }

        $this->flash('success', 'Mesaj gönderildi.');
        $this->redirect('/panel/mesaj/' . $msgId);
    }

    // ────────────────────────────────────────────────────────────────
    // MESAJ DETAY
    // ────────────────────────────────────────────────────────────────

    public function show(array $params = []): void
    {
        Auth::requireRole('admin'); // v95: mesajlar yalnız Süper Admin'de
        Auth::requirePermission('messages_read');
        $id     = (int) ($params['id'] ?? 0);
        $userId = Auth::id();
        $db     = Database::getInstance()->getConnection();

        // Mesajı getir — ya gönderen ya alıcı
        $stmt = $db->prepare("
            SELECT m.*,
                   CONCAT(u.first_name,' ',u.last_name) AS sender_name,
                   mr.is_read, mr.read_at
            FROM messages m
            JOIN users u ON u.id = m.sender_id
            LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_id = :me
            WHERE m.id = :id AND (m.sender_id = :me2 OR mr.recipient_id = :me3)
            LIMIT 1
        ");
        $stmt->execute([':id'=>$id, ':me'=>$userId, ':me2'=>$userId, ':me3'=>$userId]);
        $message = $stmt->fetch();
        if (!$message) $this->redirect('/panel/mesajlar');

        // Okundu işaretle
        if ((int)$message['sender_id'] !== $userId && !$message['is_read']) {
            $db->prepare("
                UPDATE message_recipients SET is_read=1, read_at=NOW()
                WHERE message_id=? AND recipient_id=?
            ")->execute([$id, $userId]);
        }

        // v64 — toplu mesaj gizliliği (BCC): alıcılar birbirini ve birbirinin yanıtını görmez.
        // Gönderen tüm alıcıları ve tüm yanıtları görür; alıcı yalnız kendini, kendi yanıtlarını
        // ve kendisine gönderilen yanıtları (gönderenin yanıtı) görür.
        $isSender = (int) $message['sender_id'] === (int) $userId;

        // Alıcılar
        $recipients = $db->prepare("
            SELECT u.id, CONCAT(u.first_name,' ',u.last_name) AS name,
                   mr.is_read, mr.read_at
            FROM message_recipients mr
            JOIN users u ON u.id = mr.recipient_id
            WHERE mr.message_id = ?" . ($isSender ? '' : ' AND mr.recipient_id = ?') . "
        ");
        $recipients->execute($isSender ? [$id] : [$id, $userId]);
        $recipients = $recipients->fetchAll();

        // Yanıtlar (thread)
        $replies = $db->prepare("
            SELECT m.*,
                   CONCAT(u.first_name,' ',u.last_name) AS sender_name
            FROM messages m
            JOIN users u ON u.id = m.sender_id
            WHERE m.parent_id = ?" . ($isSender ? '' : "
              AND (m.sender_id = ? OR EXISTS (
                    SELECT 1 FROM message_recipients rr
                    WHERE rr.message_id = m.id AND rr.recipient_id = ? AND rr.is_deleted = 0))") . "
            ORDER BY m.created_at ASC
        ");
        $replies->execute($isSender ? [$id] : [$id, $userId, $userId]);
        $replies = $replies->fetchAll();

        $this->view('messages/show', [
            'page_title' => $message['subject'] ?? '(Konusuz)',
            'message'    => $message,
            'recipients' => $recipients,
            'replies'    => $replies,
            'isSender'   => $isSender,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // YANIT
    // ────────────────────────────────────────────────────────────────

    public function reply(array $params = []): void
    {
        Auth::requireRole('admin'); // v95: mesajlar yalnız Süper Admin'de
        Auth::requirePermission('messages_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $parentId = (int) ($params['id'] ?? 0);
        $userId   = Auth::id();
        $db       = Database::getInstance()->getConnection();

        // Üst mesaj var mı?
        $pStmt = $db->prepare("SELECT id, sender_id, subject FROM messages WHERE id=? LIMIT 1");
        $pStmt->execute([$parentId]);
        $parent = $pStmt->fetch();
        if (!$parent) $this->redirect('/panel/mesajlar');

        // Yetki kontrolü: gönderen, alıcı veya admin olmalı
        $isParticipant = ((int)$parent['sender_id'] === $userId);
        if (!$isParticipant) {
            $recStmt = $db->prepare("SELECT 1 FROM message_recipients WHERE message_id = ? AND recipient_id = ? LIMIT 1");
            $recStmt->execute([$parentId, $userId]);
            $isParticipant = (bool) $recStmt->fetchColumn();
        }
        if (!$isParticipant && !Auth::hasRole('admin')) {
            $this->denyAccess();
        }

        $body = trim($_POST['body'] ?? '');
        if (!$body) {
            $this->flash('error', 'Mesaj içeriği boş olamaz.');
            $this->redirect('/panel/mesaj/' . $parentId);
        }

        $db->beginTransaction();
        try {
            $db->prepare("
                INSERT INTO messages (sender_id, subject, body, parent_id)
                VALUES (?, ?, ?, ?)
            ")->execute([$userId, 'Re: ' . ($parent['subject'] ?? ''), $body, $parentId]);
            $replyId = (int) $db->lastInsertId();

            // Yanıtın alıcıları (v64): alıcı yanıtlarsa yalnız üst mesajı gönderene gider (öteki
            // alıcılar görmez); gönderen yanıtlarsa üst mesajın tüm alıcılarına gider.
            $targets = self::replyTargets($db, $parentId, (int) $parent['sender_id'], (int) $userId);
            $insRec = $db->prepare("INSERT INTO message_recipients (message_id, recipient_id) VALUES (?, ?)");
            $insNot = $db->prepare("
                INSERT INTO notifications (user_id, type, title, action_url)
                VALUES (?, 'message', 'Yanıt aldınız', ?)
            ");
            $openers = self::openers($db);
            $pushIds = array_values(array_intersect(array_map('intval', $targets), $openers));
            foreach ($targets as $tid) {
                $insRec->execute([$replyId, $tid]);
                if (!in_array((int) $tid, $openers, true)) continue;
                $insNot->execute([$tid, '/panel/mesaj/' . $parentId]);
            }

            $db->commit();
            if (class_exists('WebPush') && $pushIds) {
                WebPush::queue($pushIds, 'Yanıt aldınız', '', '/panel/mesaj/' . $parentId);
            }
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Yanıt gönderilemedi.');
            $this->redirect('/panel/mesaj/' . $parentId);
        }

        $this->flash('success', 'Yanıt gönderildi.');
        $this->redirect('/panel/mesaj/' . $parentId);
    }

    // ────────────────────────────────────────────────────────────────
    // SİL (alıcı için "sil" = is_deleted=1)
    // ────────────────────────────────────────────────────────────────

    public function destroy(array $params = []): void
    {
        Auth::requireRole('admin'); // v95: mesajlar yalnız Süper Admin'de
        Auth::requirePermission('messages_delete');
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $userId = Auth::id();
        $db     = Database::getInstance()->getConnection();

        // Alıcı ise soft delete
        $upd = $db->prepare("
            UPDATE message_recipients SET is_deleted=1
            WHERE message_id=? AND recipient_id=?
        ");
        $upd->execute([$id, $userId]);

        // Gönderen admin ise hard delete
        if (Auth::hasRole(['admin'])) {
            $db->prepare("DELETE FROM messages WHERE id=? AND sender_id=?")->execute([$id, $userId]);
        }

        $this->flash('success', 'Mesaj silindi.');
        $this->redirect('/panel/mesajlar');
    }

    /**
     * Bir yanıtın alıcıları: yanıtlayan üst mesajın göndereni değilse yalnız gönderen;
     * göndereniyse üst mesajın (silmemiş) tüm alıcıları. Yanıtlayan hiçbir zaman listede olmaz.
     * @return list<int>
     */
    public static function replyTargets(\PDO $db, int $parentId, int $parentSenderId, int $replierId): array
    {
        if ($parentSenderId !== $replierId) {
            return $parentSenderId > 0 ? [$parentSenderId] : [];
        }
        $st = $db->prepare("SELECT recipient_id FROM message_recipients WHERE message_id = ? AND is_deleted = 0");
        $st->execute([$parentId]);
        return array_values(array_filter(
            array_unique(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN))),
            static fn(int $id): bool => $id > 0 && $id !== $replierId
        ));
    }

    private function denyAccess(): void
    {
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest') {
            $this->jsonError('Bu işlem için yetkiniz yok.', 403);
        }
        $this->redirect('/panel/yetkisiz');
    }
}
