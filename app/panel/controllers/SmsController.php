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
 *   POST /panel/sms/sablon/kaydet   → saveTemplate()   (id boşsa yeni şablon, v95)
 *   POST /panel/sms/sablon/{id}/sil → deleteTemplate() (v95)
 */
class SmsController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // AYARLAR
    // ────────────────────────────────────────────────────────────────

    public function settings(): void
    {
        Auth::requirePermission('sms_settings');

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
        Auth::requirePermission('sms_settings');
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
        Auth::requirePermission('sms_read');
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
        Auth::requirePermission('sms_settings');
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
        Auth::requirePermission('sms_read');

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
        Auth::requirePermission('sms_send');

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
            'templates'  => array_values(array_filter($templates, static fn (array $t): bool => !isset(SmsTemplates::SYSTEM[$t['slug']]))),
            'old'        => is_array($_SESSION['sms_old'] ?? null) ? $_SESSION['sms_old'] : [],
            'autoValues' => self::commonValues(),
        ]);
        unset($_SESSION['sms_old']);
    }

    /** Herkes için aynı olan otomatik alanlar. */
    private static function commonValues(): array
    {
        return ['kurum' => (string) SystemSettings::get('institution_name'), 'tarih' => date('d.m.Y')];
    }

    public function send(): void
    {
        Auth::requirePermission('sms_send');
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $channel = ($_POST['channel'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms';
        $message = trim($_POST['message'] ?? '');
        $target  = is_string($_POST['target'] ?? null) ? $_POST['target'] : '';  // 'all_parents', 'class_X', 'manual'

        $db   = Database::getInstance()->getConnection();
        $fail = function (string $why): void {
            $_SESSION['sms_old'] = array_intersect_key($_POST, array_flip(['channel', 'message', 'target', 'manual_phones', 'vars']));
            $this->flash('error', $why);
            $this->redirect('/panel/sms/gonder');
        };

        if ($target === 'manual') {
            $raw      = is_string($_POST['manual_phones'] ?? null) ? $_POST['manual_phones'] : '';
            $audience = array_map(static fn (string $p): array => ['phone' => $p],
                array_values(array_unique(array_filter(array_map('trim', preg_split('/[\n,;]+/', $raw))))));
        } else {
            $audience = SmsTemplates::audience($db, $target);
        }
        if ($message === '') {
            $fail('Mesaj boş olamaz.');
        }
        if (!$audience) {
            $fail('Telefonu kayıtlı alıcı bulunamadı.');
        }

        // v95: alanlar alıcıya göre doldurulur; boş alanı kalan mesaj hiçbir zaman gönderilmez
        $typed = [];
        foreach ((is_array($_POST['vars'] ?? null) ? $_POST['vars'] : []) as $k => $v) {
            if (is_string($k) && is_string($v) && trim($v) !== '') {
                $typed[$k] = mb_substr(trim($v), 0, 120);
            }
        }
        $built = SmsTemplates::messages($message, $audience, self::commonValues() + $typed);
        if (!$built['messages']) {
            $labels = implode(', ', array_map([SmsTemplates::class, 'label'], $built['blank']));
            $fail($target === 'manual'
                ? "Elle yazılan numaralarda şu alanlar doldurulamadı: {$labels}. Mesajdan çıkarın ya da kutusuna yazın."
                : "Şu alanlar boş kaldı, mesaj gönderilmedi: {$labels}.");
        }

        $sms = SmsService::getInstance();
        if ($channel === 'whatsapp' ? !$sms->isWpEnabled() : !$sms->isReady()) {
            $fail(($channel === 'whatsapp' ? 'WhatsApp' : 'SMS') . ' servisi kapalı ya da API bilgileri eksik; hiçbir mesaj gönderilmedi (SMS Ayarları).');
        }

        if ($channel === 'whatsapp') {
            @set_time_limit(max(60, 3 * count($built['messages']))); // WhatsApp alıcı başına ayrı çağrı
            $sent = 0;
            $failed = 0;
            foreach ($built['messages'] as $m) {
                $r = $sms->sendWhatsApp($m['phone'], $m['message']);
                $r['success'] ? $sent++ : $failed++;
            }
            $result = ['sent' => $sent, 'failed' => $failed];
        } else {
            $result = $sms->sendBulk($built['messages']);
        }

        $text = "Gönderim bitti: {$result['sent']} başarılı"
            . ($result['failed'] > 0 ? ", {$result['failed']} başarısız" : '')
            . ($built['skipped'] > 0 ? ", {$built['skipped']} alıcı eksik bilgi yüzünden atlandı" : '') . '.';
        $this->flash($result['sent'] > 0 ? 'success' : 'error', $text);
        $this->redirect('/panel/sms/loglar');
    }

    // ────────────────────────────────────────────────────────────────
    // ŞABLONLAR
    // ────────────────────────────────────────────────────────────────

    public function templates(): void
    {
        Auth::requirePermission('sms_templates');
        $db = Database::getInstance()->getConnection();
        $templates = $db->query("SELECT * FROM sms_templates ORDER BY label")->fetchAll();

        $this->view('sms/templates', [
            'page_title' => 'Mesaj Şablonları',
            'templates'  => $templates,
            'canDelete'  => Auth::can('sms_delete'),
            'old'        => is_array($_SESSION['sms_tpl_old'] ?? null) ? $_SESSION['sms_tpl_old'] : [],
        ]);
        unset($_SESSION['sms_tpl_old']);
    }

    public function saveTemplate(): void
    {
        Auth::requirePermission('sms_templates');
        CSRF::verifyOrFail();

        SubmitGuard::once();

        $text    = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        $id      = (int) ($_POST['id'] ?? 0);
        $label   = mb_substr($text('label'), 0, 100);
        $smsBody = $text('sms_body');
        $wpBody  = $text('wp_body') ?: null;
        $active  = isset($_POST['is_active']) ? 1 : 0;
        $db      = Database::getInstance()->getConnection();

        $slug = '';
        if ($id > 0) {
            $st = $db->prepare('SELECT slug, label FROM sms_templates WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $row = $st->fetch();
            if (!$row) {
                $this->flash('error', 'Şablon bulunamadı.');
                $this->redirect('/panel/sms/sablonlar');
            }
            $slug  = (string) $row['slug'];
            $label = $label !== '' ? $label : (string) $row['label'];
        }
        if ($smsBody === '' || $label === '') {
            $_SESSION['sms_tpl_old'] = ['id' => $id, 'label' => $label, 'sms_body' => $smsBody];
            $this->flash('error', $label === '' ? 'Şablona bir ad verin.' : 'Mesaj metni boş olamaz.');
            $this->redirect('/panel/sms/sablonlar' . ($id ? '#s' . $id : ''));
        }

        if ($id > 0) {
            $db->prepare('UPDATE sms_templates SET label = ?, sms_body = ?, wp_body = ?, is_active = ? WHERE id = ?')
                ->execute([$label, $smsBody, $wpBody, $active, $id]);
        } else {
            $id = SmsTemplates::insert($db, 'ozel_' . bin2hex(random_bytes(6)), $label, $smsBody, $wpBody, 1);
        }

        $unknown = SmsTemplates::unknown($smsBody . ' ' . (string) $wpBody, $slug);
        $this->flash($unknown ? 'warning' : 'success', "«{$label}» kaydedildi." . ($unknown
            ? ' {' . implode('}, {', $unknown) . '} tanınan bir alan değil; gönderirken kutusuna sizin yazmanız istenir.' : ''));
        $this->redirect('/panel/sms/sablonlar#s' . $id);
    }

    public function deleteTemplate(array $params = []): void
    {
        Auth::requirePermission('sms_delete');
        CSRF::verifyOrFail();
        $db = Database::getInstance()->getConnection();
        $st = $db->prepare('SELECT id, slug, label FROM sms_templates WHERE id = ? LIMIT 1');
        $st->execute([(int) ($params['id'] ?? 0)]);
        $row = $st->fetch();
        if (!$row) {
            $this->flash('error', 'Şablon bulunamadı.');
        } elseif (isset(SmsTemplates::SYSTEM[$row['slug']])) {
            $this->flash('error', 'Bu şablonu sistem kullanıyor; silinemez. İstemiyorsanız «Kullanımda» işaretini kaldırın.');
        } else {
            TrashBin::remove($db, 'sms_sablon', (string) $row['label'], [['sms_templates', 'id = ?', [(int) $row['id']]]], [], Auth::id());
            $this->flash('success', "«{$row['label']}» şablonu silindi.");
        }
        $this->redirect('/panel/sms/sablonlar');
    }
}
