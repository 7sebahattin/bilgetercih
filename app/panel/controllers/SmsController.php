<?php
/**
 * SmsController — SMS & WhatsApp Yönetimi
 *
 * Routes:
 *   GET  /panel/sms/ayarlar         → settings()
 *   POST /panel/sms/ayarlar         → saveSettings()
 *   GET  /panel/sms/loglar          → logs()
 *   POST /panel/sms/test            → testSend()
 *   GET  /panel/sms/bakiye          → balance() (AJAX)
 *   GET  /panel/sms/gonder          → compose()
 *   POST /panel/sms/gonder          → send()
 *   GET  /panel/sms/sablonlar       → templates()
 *   POST /panel/sms/sablon/kaydet   → saveTemplate()
 */
class SmsController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // AYARLAR
    // ────────────────────────────────────────────────────────────────

    public function settings(): void
    {
        Auth::requirePermission('settings_update');

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT * FROM system_settings WHERE setting_group = 'sms' ORDER BY setting_key");
        $settings = [];
        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] = $row;
        }

        $this->view('sms/settings', [
            'page_title' => 'SMS & WhatsApp Ayarları',
            'settings'   => $settings,
        ]);
    }

    public function saveSettings(): void
    {
        Auth::requirePermission('settings_update');
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $fields = ['sms_api_username', 'sms_api_password', 'sms_sender_title',
                    'sms_enabled', 'whatsapp_enabled', 'sms_default_channel'];

        foreach ($fields as $key) {
            $val = $_POST[$key] ?? '';
            // checkbox → '1' veya '0'
            if (in_array($key, ['sms_enabled', 'whatsapp_enabled'])) {
                $val = isset($_POST[$key]) ? '1' : '0';
            }
            $db->prepare("
                INSERT INTO system_settings (setting_key, setting_value, setting_group, label)
                VALUES (?, ?, 'sms', ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ")->execute([$key, $val, $key]);
        }

        SmsService::resetInstance();
        $this->flash('success', 'SMS ayarları kaydedildi.');
        $this->redirect('/panel/sms/ayarlar');
    }

    // ────────────────────────────────────────────────────────────────
    // BAKİYE (AJAX)
    // ────────────────────────────────────────────────────────────────

    public function balance(): void
    {
        Auth::requirePermission('settings_read');
        header('Content-Type: application/json; charset=utf-8');

        $sms = SmsService::getInstance();
        $result = $sms->getBalance();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // TEST GÖNDER (AJAX)
    // ────────────────────────────────────────────────────────────────

    public function testSend(): void
    {
        Auth::requirePermission('settings_update');
        CSRF::verifyOrFail();
        header('Content-Type: application/json; charset=utf-8');

        $phone   = trim($_POST['phone'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $channel = ($_POST['channel'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms';

        if (!$phone || !$message) {
            echo json_encode(['success' => false, 'message' => 'Telefon ve mesaj zorunludur.']);
            exit;
        }

        $sms = SmsService::getInstance();
        $result = ($channel === 'whatsapp')
            ? $sms->sendWhatsApp($phone, $message)
            : $sms->send($phone, $message);

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // LOG GEÇMİŞİ
    // ────────────────────────────────────────────────────────────────

    public function logs(): void
    {
        Auth::requirePermission('settings_read');

        $db  = Database::getInstance()->getConnection();
        $pag = $this->paginate(50);

        $channel = $this->query('kanal', '');
        $status  = $this->query('durum', '');

        $where = [];
        $binds = [];
        if ($channel !== '') {
            $where[] = 'sl.channel = :ch';
            $binds[':ch'] = $channel;
        }
        if ($status !== '') {
            $where[] = 'sl.status = :st';
            $binds[':st'] = $status;
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("SELECT COUNT(*) FROM sms_logs sl $whereStr");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT sl.*, u.first_name, u.last_name
            FROM sms_logs sl
            LEFT JOIN users u ON u.id = sl.sent_by
            $whereStr
            ORDER BY sl.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();

        $this->view('sms/logs', [
            'page_title'  => 'SMS & WhatsApp Logları',
            'logs'        => $stmt->fetchAll(),
            'total'       => $total,
            'totalPages'  => (int) ceil($total / $pag['limit']),
            'page'        => $pag['page'],
            'channel'     => $channel,
            'status'      => $status,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // TOPLU MESAJ GÖNDER
    // ────────────────────────────────────────────────────────────────

    public function compose(): void
    {
        Auth::requirePermission('messages_create');

        $db = Database::getInstance()->getConnection();

        // Sınıflar
        $classes = $db->query("
            SELECT c.id, c.name,
                   GROUP_CONCAT(ce.student_id) AS student_ids
            FROM classes c
            LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
            WHERE c.is_active = 1
            GROUP BY c.id
            ORDER BY c.name
        ")->fetchAll();

        // Şablonlar
        $templates = $db->query("SELECT * FROM sms_templates WHERE is_active = 1 ORDER BY label")->fetchAll();

        $this->view('sms/compose', [
            'page_title' => 'SMS / WhatsApp Gönder',
            'classes'    => $classes,
            'templates'  => $templates,
        ]);
    }

    public function send(): void
    {
        Auth::requirePermission('messages_create');
        CSRF::verifyOrFail();

        $channel = ($_POST['channel'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms';
        $message = trim($_POST['message'] ?? '');
        $target  = $_POST['target'] ?? '';  // 'all_parents', 'class_X', 'manual'
        $phones  = [];

        $db = Database::getInstance()->getConnection();

        if ($target === 'manual') {
            // Manuel girilen numaralar
            $raw = trim($_POST['manual_phones'] ?? '');
            $phones = preg_split('/[\n,;]+/', $raw);
        } elseif ($target === 'all_parents') {
            // Tüm veliler
            $stmt = $db->query("
                SELECT DISTINCT u.phone
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE r.name = 'veli' AND u.status = 'active' AND u.phone IS NOT NULL AND u.phone != ''
            ");
            $phones = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        } elseif (str_starts_with($target, 'class_')) {
            // Belirli sınıfın velileri
            $classId = (int) substr($target, 6);
            $stmt = $db->prepare("
                SELECT DISTINCT u.phone
                FROM student_guardian_links sgl
                JOIN class_enrollments ce ON ce.student_id = sgl.student_id AND ce.left_at IS NULL
                JOIN users u ON u.id = sgl.guardian_id
                WHERE ce.class_id = ? AND u.status = 'active' AND u.phone IS NOT NULL AND u.phone != ''
            ");
            $stmt->execute([$classId]);
            $phones = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        }

        $phones = array_filter(array_map('trim', $phones));

        if (empty($phones) || $message === '') {
            $this->flash('error', 'Alıcı ve mesaj zorunludur.');
            $this->redirect('/panel/sms/gonder');
            return;
        }

        $sms = SmsService::getInstance();

        if ($channel === 'whatsapp') {
            @set_time_limit(max(60, 3 * count($phones))); // WhatsApp alıcı başına ayrı çağrı
            $phones = array_values(array_unique($phones));
            $sent = 0;
            $failed = 0;
            foreach ($phones as $phone) {
                $r = $sms->sendWhatsApp($phone, $message);
                $r['success'] ? $sent++ : $failed++;
            }
            $result = ['sent' => $sent, 'failed' => $failed];
        } else {
            $result = $sms->sendSame($phones, $message);
        }

        $this->flash('success',
            "Gönderim tamamlandı: {$result['sent']} başarılı" .
            ($result['failed'] > 0 ? ", {$result['failed']} başarısız" : '')
        );
        $this->redirect('/panel/sms/loglar');
    }

    // ────────────────────────────────────────────────────────────────
    // ŞABLONLAR
    // ────────────────────────────────────────────────────────────────

    public function templates(): void
    {
        Auth::requirePermission('settings_update');
        $db = Database::getInstance()->getConnection();
        $templates = $db->query("SELECT * FROM sms_templates ORDER BY label")->fetchAll();

        $this->view('sms/templates', [
            'page_title' => 'Mesaj Şablonları',
            'templates'  => $templates,
        ]);
    }

    public function saveTemplate(): void
    {
        Auth::requirePermission('settings_update');
        CSRF::verifyOrFail();

        $id      = (int) ($_POST['id'] ?? 0);
        $smsBody = trim($_POST['sms_body'] ?? '');
        $wpBody  = trim($_POST['wp_body']  ?? '') ?: null;
        $active  = isset($_POST['is_active']) ? 1 : 0;

        if ($smsBody === '') {
            $this->flash('error', 'SMS metni boş olamaz.');
            $this->redirect('/panel/sms/sablonlar');
            return;
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("
            UPDATE sms_templates SET sms_body = ?, wp_body = ?, is_active = ? WHERE id = ?
        ")->execute([$smsBody, $wpBody, $active, $id]);

        $this->flash('success', 'Şablon güncellendi.');
        $this->redirect('/panel/sms/sablonlar');
    }
}
