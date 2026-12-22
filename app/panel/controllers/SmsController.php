<?php
/**
 * SmsController — SMS & WhatsApp Yönetimi
 *
 * Routes:
 *   GET  /panel/sms/ayarlar         → settings()
 *   POST /panel/sms/ayarlar         → saveSettings()
 *   GET  /panel/sms/loglar          → logs()       (günlük takip v113 / gönderimler / tüm mesajlar, v97)
 *   GET  /panel/sms/loglar/{id}     → batch()      (bir gönderimin alıcıları, v97)
 *   POST /panel/sms/loglar/{id}/tekrar → retry()   (başarısızlara tekrar gönder, v97)
 *   POST /panel/sms/test            → testSend()
 *   GET  /panel/sms/bakiye          → balance() (AJAX)
 *   GET  /panel/sms/gonder          → compose()
 *   POST /panel/sms/gonder/onizle   → preview()    (AJAX: gönderim öncesi özet, v97)
 *   GET  /panel/sms/gonder/liste    → studentList() (AJAX: hazır öğrenci listeleri, v97)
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
        $stmt = $db->query("
            SELECT * FROM system_settings
            WHERE setting_group = 'sms'
               OR setting_key IN (
                   'sms_api_username','sms_api_password','sms_sender_title','sms_enabled'
               )
            ORDER BY setting_key
        ");
        $settings = [];
        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] = $row;
        }

        $this->view('sms/settings', [
            'page_title' => 'SMS Ayarları',
            'settings'   => $settings,
        ]);
    }

    public function saveSettings(): void
    {
        Auth::requirePermission('sms_settings');
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $fields = ['sms_api_username', 'sms_api_password', 'sms_sender_title', 'sms_enabled'];

        $saved       = [];
        $passChanged = false;
        foreach ($fields as $key) {
            $val = $_POST[$key] ?? '';
            if ($key === 'sms_enabled') {
                $val = isset($_POST[$key]) ? '1' : '0';
            } elseif (is_string($val)) {
                $val = trim($val);
            } else {
                $val = '';
            }
            // v97: kayıtlı şifre ekrana basılmaz; kutu boşsa eskisi kalır
            if ($key === 'sms_api_password' && (!is_string($val) || $val === '')) {
                continue;
            }
            if ($key === 'sms_api_password') {
                $passChanged = true;
            } else {
                $saved[$key] = $val;
            }
            $db->prepare("
                INSERT INTO system_settings (setting_key, setting_value, setting_group, label)
                VALUES (?, ?, 'sms', ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = 'sms'
            ")->execute([$key, $val, $key]);
        }

        // Eski WhatsApp API ayarları varsa kapalı/sms olarak sabitlenir (İlkSMS WhatsApp API yok)
        foreach (['whatsapp_enabled' => '0', 'sms_default_channel' => 'sms'] as $legacyKey => $legacyVal) {
            $db->prepare("
                UPDATE system_settings SET setting_value = ? WHERE setting_key = ?
            ")->execute([$legacyVal, $legacyKey]);
        }

        AuditService::log('SMS_SETTINGS_UPDATE', 'sms', null, null, null, [
            'sms_enabled'      => $saved['sms_enabled'] ?? '0',
            'has_username'     => ($saved['sms_api_username'] ?? '') !== '',
            'has_title'        => ($saved['sms_sender_title'] ?? '') !== '',
            'password_changed' => $passChanged,
        ]);

        SmsService::resetInstance();
        $this->flash('success', 'SMS ayarları kaydedildi.');
        $this->redirect('/panel/sms/ayarlar');
    }

    // ────────────────────────────────────────────────────────────────
    // BAKİYE (AJAX)
    // ────────────────────────────────────────────────────────────────

    public function balance(): void
    {
        if (!Auth::can('sms_send')) {
            Auth::requirePermission('sms_read');
        }
        header('Content-Type: application/json; charset=utf-8');
        session_write_close(); // sağlayıcı yavaşken öteki istekler oturum kilidinde beklemesin

        $sms = SmsService::getInstance();
        $result = $sms->hasCredentials()
            ? $sms->getBalance()
            : ['success' => false, 'message' => 'API kullanıcı adı ve şifresi eksik.'];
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

        $phone   = trim((string) ($_POST['phone'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));

        if (!$phone || !$message) {
            echo json_encode(['success' => false, 'message' => 'Telefon ve mesaj zorunludur.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        session_write_close();
        $sms    = SmsService::getInstance();
        $result = $sms->send($phone, $message);

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // GÖNDERİM GEÇMİŞİ (v97)
    // ────────────────────────────────────────────────────────────────

    private const EXCEL_MAX = 20000;

    /** GET parametresi: yalnız beklenen değerler. */
    private function pick(string $key, array $allowed): string
    {
        $v = $this->query($key, '');
        return is_string($v) && in_array($v, $allowed, true) ? $v : '';
    }

    private function day(string $key): string
    {
        $v = $this->query($key, '');
        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;
        return $d && $d->format('Y-m-d') === $v ? $v : '';
    }

    public function logs(): void
    {
        Auth::requirePermission('sms_read');
        $db    = Database::getInstance()->getConnection();
        $ready = SmsBatches::ready($db);
        if ($this->pick('gorunum', ['gonderimler', 'mesajlar']) === '') {
            $this->daily($db, $ready);
            return;
        }
        $pag   = $this->paginate(50);
        $q     = $this->query('ara', '');
        $f     = [
            'ara'       => is_string($q) ? mb_substr(trim($q), 0, 60) : '',
            'baslangic' => $this->day('baslangic'),
            'bitis'     => $this->day('bitis'),
            'kanal'     => $this->pick('kanal', ['sms', 'whatsapp']),
            'durum'     => $this->pick('durum', ['sent', 'failed']),
        ];
        // Kişi araması yalnız tek tek mesajlarda anlamlı
        $tab = $ready && $this->query('gorunum', '') !== 'mesajlar' ? 'gonderimler' : 'mesajlar';

        $a     = $tab === 'gonderimler' ? 'b' : 'sl';
        $where = ['1 = 1'];
        $binds = [];
        $add   = static function (string $sql, array $vals) use (&$where, &$binds): void {
            $where[] = $sql;
            $binds   = array_merge($binds, $vals);
        };
        if ($f['baslangic'] !== '') {
            $add("{$a}.created_at >= ?", [$f['baslangic'] . ' 00:00:00']);
        }
        if ($f['bitis'] !== '') {
            $add("{$a}.created_at <= ?", [$f['bitis'] . ' 23:59:59']);
        }
        if ($f['kanal'] !== '') {
            $add("{$a}.channel = ?", [$f['kanal']]);
        }
        if (TeacherScope::applies()) { // öğretmen yalnız kendi gönderdiklerini görür
            $add($tab === 'gonderimler' ? 'b.created_by = ?' : 'sl.sent_by = ?', [(int) Auth::id()]);
        }

        if ($tab === 'gonderimler') {
            if ($f['ara'] !== '') {
                $p = '%' . addcslashes($f['ara'], '%_\\') . '%';
                $add('(b.title LIKE ? OR b.audience LIKE ? OR b.body LIKE ?)', [$p, $p, $p]);
            }
            $from   = 'sms_batches b LEFT JOIN users u ON u.id = b.created_by';
            $select = "b.*, CONCAT(u.first_name, ' ', u.last_name) AS sender";
        } else {
            if ($f['durum'] !== '') {
                $add($f['durum'] === 'sent' ? "sl.status = 'sent'" : "sl.status <> 'sent'", []);
            }
            if ($f['ara'] !== '') {
                $add(...SmsBatches::search($db, $f['ara']));
            }
            $from   = 'sms_logs sl LEFT JOIN users u ON u.id = sl.sent_by'
                . ($ready ? ' LEFT JOIN users ru ON ru.id = sl.user_id LEFT JOIN users su ON su.id = sl.student_id' : '');
            $select = "sl.*, CONCAT(u.first_name, ' ', u.last_name) AS sender"
                . ($ready ? ", CONCAT(ru.first_name, ' ', ru.last_name) AS recipient, CONCAT(su.first_name, ' ', su.last_name) AS student" : '');
        }
        $whereSql = implode(' AND ', $where);

        if ($tab === 'mesajlar' && $this->query('excel', '') === '1') {
            $st = $db->prepare("SELECT {$select} FROM {$from} WHERE {$whereSql} ORDER BY sl.id DESC LIMIT " . self::EXCEL_MAX);
            $st->execute($binds);
            $out = [['Tarih', 'Kanal', 'Alıcı', 'Öğrenci', 'Telefon', 'Mesaj', 'Durum', 'Gönderen']];
            foreach ($st->fetchAll() as $l) {
                $out[] = [dt_tr($l['created_at']), $l['channel'] === 'whatsapp' ? 'WhatsApp' : 'SMS', $l['recipient'] ?? '', $l['student'] ?? '',
                    Phone::display($l['phone']), $l['message'], SmsBatches::statusLabel($l)[0], $l['sender'] ?? ''];
            }
            AuditService::log('SMS_LOG_EXPORT', 'sms', null, null, null, ['rows' => count($out) - 1]);
            require_once APP_ROOT . '/core/XlsxHelper.php';
            XlsxHelper::download($out, 'gonderim_gecmisi_' . date('Y-m-d'));
            return;
        }

        $st = $db->prepare("SELECT COUNT(*) FROM {$from} WHERE {$whereSql}");
        $st->execute($binds);
        $total = (int) $st->fetchColumn();
        $st = $db->prepare("SELECT {$select} FROM {$from} WHERE {$whereSql} ORDER BY {$a}.id DESC LIMIT {$pag['limit']} OFFSET {$pag['offset']}");
        $st->execute($binds);

        $this->view('sms/logs', [
            'page_title' => 'Gönderim Geçmişi',
            'ready'      => $ready,
            'tab'        => $tab,
            'rows'       => $st->fetchAll(),
            'f'          => $f,
            'total'      => $total,
            'page'       => $pag['page'],
            'totalPages' => (int) ceil($total / $pag['limit']),
        ]);
    }

    /** Gönderim yoksa ya da öğretmene ait değilse geçmişe döner. */
    /** Gün gün takip: seçilen günde giden bütün mesajlar (elle, duyuru, yoklama, ödeme, etüt). */
    private function daily(\PDO $db, bool $ready): void
    {
        $by    = TeacherScope::applies() ? (int) Auth::id() : null; // öğretmen yalnız kendi gönderdiklerini görür
        $q     = $this->query('ara', '');
        $f     = [
            'ara'   => is_string($q) ? mb_substr(trim($q), 0, 60) : '',
            'durum' => $this->pick('durum', ['sent', 'failed']),
            'tur'   => $this->pick('tur', array_keys(SmsBatches::KINDS)),
        ];
        $day   = $this->day('gun') ?: date('Y-m-d');
        $ay    = $this->query('ay', '');
        if (is_string($ay) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ay)) {
            // Ay değişince o ayın mesaj giden son günü açılır
            $days = SmsBatches::monthDays($db, $ay, $by);
            $day  = $days[0]['day'] ?? min(date('Y-m-t', strtotime($ay . '-01')), max(date('Y-m-d'), $ay . '-01'));
        } else {
            $days = SmsBatches::monthDays($db, substr($day, 0, 7), $by);
        }
        $data  = SmsBatches::dayView(SmsBatches::dayLogs($db, $day, $by), $f['ara'], $f['durum'], $f['tur']);
        $pag   = $this->paginate(100);
        $count = count($data['rows']);
        $rows  = array_slice($data['rows'], $pag['offset'], $pag['limit']);
        unset($data['rows']);
        $this->view('sms/daily', [
            'page_title' => 'Gönderim Geçmişi',
            'ready'      => $ready,
            'tab'        => 'gunluk',
            'day'        => $day,
            'days'       => $days,
            'sum'        => $data,
            'rows'       => $rows,
            'f'          => $f,
            'count'      => $count,
            'page'       => $pag['page'],
            'totalPages' => (int) ceil($count / $pag['limit']),
        ]);
    }

    private function requireBatch(\PDO $db, array $params): array
    {
        $b = SmsBatches::ready($db) ? SmsBatches::find($db, (int) ($params['id'] ?? 0)) : null;
        if (!$b || (TeacherScope::applies() && (int) $b['created_by'] !== (int) Auth::id())) {
            $this->flash('error', 'Gönderim bulunamadı.');
            $this->redirect('/panel/sms/loglar');
        }
        return $b;
    }

    public function batch(array $params = []): void
    {
        Auth::requirePermission('sms_read');
        $db    = Database::getInstance()->getConnection();
        $batch = $this->requireBatch($db, $params);
        $logs  = SmsBatches::logs($db, (int) $batch['id']);
        $this->view('sms/batch', [
            'page_title' => 'Gönderim Ayrıntısı',
            'batch'      => $batch,
            'logs'       => $logs,
            'retry'      => Auth::can('sms_send') && !empty($batch['finished_at']) ? SmsBatches::retryable($logs) : ['sure' => [], 'maybe' => []],
            'cardLinks'  => Auth::roleGate(['admin', 'yonetici', 'rehberlik', 'ogretmen']) && Auth::can('students_read'),
        ]);
    }

    public function retry(array $params = []): void
    {
        Auth::requirePermission('sms_send');
        CSRF::verifyOrFail();
        SubmitGuard::once();
        $db    = Database::getInstance()->getConnection();
        $batch = $this->requireBatch($db, $params);
        $back  = '/panel/sms/loglar/' . (int) $batch['id'];
        if (empty($batch['finished_at'])) {
            $this->flash('error', 'Bu gönderim henüz bitmedi.');
            $this->redirect($back);
        }
        if ($why = self::closedReason((string) $batch['channel'])) {
            $this->flash('error', $why);
            $this->redirect($back);
        }
        $res = $this->withoutSessionLock(static fn (): ?array => SmsBatches::retry($db, $batch, ($_POST['belirsiz'] ?? '') === '1'));
        if ($res === null) {
            $this->flash('error', 'Tekrar gönderilecek mesaj kalmamış.');
            $this->redirect($back);
        }
        AuditService::log('SMS_RETRY', 'sms', 'sms_batch', (int) $batch['id'], null, ['sent' => $res['sent'], 'failed' => $res['failed']]);
        $this->flash($res['sent'] > 0 ? 'success' : 'error', self::resultText($res));
        $this->redirect($res['id'] ? '/panel/sms/loglar/' . $res['id'] : $back);
    }

    // ────────────────────────────────────────────────────────────────
    // MESAJ GÖNDER (v97: alıcı seçimi + gönderim öncesi özet)
    // ────────────────────────────────────────────────────────────────

    public function compose(): void
    {
        Auth::requirePermission('sms_send');
        $db  = Database::getInstance()->getConnection();
        $old = is_array($_SESSION['sms_old'] ?? null) ? $_SESSION['sms_old'] : [];
        unset($_SESSION['sms_old']);

        $sel = SmsAudience::parse($old);
        if (!$old) {
            $sel['roles'] = ['veli'];
            $one = $this->query('ogrenci', '');
            if (is_string($one) && (int) $one > 0) { // öğrenci kartındaki «Mesaj gönder»
                $sel['who'] = 'students';
                $sel['students'] = [(int) $one];
            }
        }
        $sel['primary'] = true;
        $sel['who'] = $sel['who'] ?: 'classes';
        $picked = $sel['students'] ? SmsAudience::students($db, 's.id IN (' . implode(',', $sel['students']) . ')') : [];

        $templates = $db->query("SELECT * FROM sms_templates WHERE is_active = 1 ORDER BY label")->fetchAll();
        $this->view('sms/compose', [
            'page_title' => 'SMS Gönder',
            'classes'    => AnnouncementTargets::classes($db),
            'ownClasses' => TeacherScope::applies(),
            'templates'  => array_values(array_filter($templates, static fn (array $t): bool => !isset(SmsTemplates::SYSTEM[$t['slug']]))),
            'old'        => $old,
            'sel'        => $sel,
            'picked'     => array_map(static fn (array $s): array => ['id' => (int) $s['id'], 'name' => $s['name'], 'info' => (string) $s['class_name']], $picked),
            'lists'      => SmsAudience::lists(),
            'autoValues' => self::commonValues(),
        ]);
    }

    /** GET /panel/sms/gonder/liste?liste=geciken — hazır öğrenci listesi (tutar içermez) */
    public function studentList(): void
    {
        Auth::requirePermission('sms_send');
        $key = $this->query('liste', '');
        if (!is_string($key) || !isset(SmsAudience::lists()[$key])) {
            $this->jsonError('Bu liste için yetkiniz yok.', 403);
        }
        $rows = FrontDesk::studentList(Database::getInstance()->getConnection(), $key);
        $this->json(['success' => true, 'students' => array_map(static fn (array $r): array =>
            ['id' => $r['id'], 'name' => $r['name'], 'info' => implode(' · ', array_filter([$r['class_name'], $r['info']]))], $rows)]);
    }

    /** Herkes için aynı olan otomatik alanlar. */
    private static function commonValues(): array
    {
        return ['kurum' => (string) SystemSettings::get('institution_name'), 'tarih' => date('d.m.Y')];
    }

    /** Kanal kullanılamıyorsa nedeni; kullanılabiliyorsa ''. */
    private static function closedReason(string $channel = 'sms'): string
    {
        $sms = SmsService::getInstance();
        return $sms->isReady() ? ''
            : 'SMS servisi kapalı ya da API/başlık bilgileri eksik; hiçbir mesaj gönderilmedi (SMS Ayarları).';
    }

    private static function resultText(array $r): string
    {
        return $r['failed'] === 0 ? "{$r['sent']} mesaj gönderildi." : ($r['sent'] === 0 ? 'Hiçbir mesaj gönderilemedi.' : "{$r['sent']} mesaj gönderildi, {$r['failed']} mesaj gönderilemedi.");
    }

    /** Uzun gönderim sürerken kullanıcının öteki sayfaları oturum kilidinde beklemesin. */
    private function withoutSessionLock(callable $job): mixed
    {
        session_write_close();
        try {
            return $job();
        } finally {
            @session_start();
        }
    }

    /**
     * Formdaki seçim ve metinden gönderilecek mesajlar; önizleme ve gönderim aynı hesabı kullanır.
     * @return array{error:string}|array{error:string,channel:string,message:string,target:array,built:array,key:string}
     */
    private static function plan(\PDO $db): array
    {
        $sel            = SmsAudience::parse($_POST);
        $sel['primary'] = true; // Veli mesajları daima yalnızca ★ Öncelikli işaretli velilere gider
        $message        = is_string($_POST['message'] ?? null) ? trim(str_replace("\r", '', $_POST['message'])) : '';
        $channel        = 'sms';
        $problem = SmsAudience::problem($sel) ?? ($message === '' ? 'Mesajı yazın.' : (mb_strlen($message) > 900 ? 'Mesaj en çok 900 karakter olabilir.' : null));
        if ($problem !== null) {
            return ['error' => $problem];
        }
        $typed = [];
        foreach ((is_array($_POST['vars'] ?? null) ? $_POST['vars'] : []) as $k => $v) {
            if (is_string($k) && is_string($v) && trim($v) !== '') {
                $typed[$k] = mb_substr(trim($v), 0, 120);
            }
        }
        $target = SmsAudience::build($db, $sel);
        if (!$target['rows']) {
            return ['error' => $target['no_phone'] ? 'Seçtiğiniz kişilerin kayıtlı cep telefonu yok ya da numara hatalı.' : 'Seçiminize uyan alıcı bulunamadı.'];
        }
        // Alanlar alıcıya göre doldurulur; boş alanı kalan mesaj hiçbir zaman gönderilmez (v95)
        $built = SmsTemplates::messages($message, $target['rows'], self::commonValues() + $typed);
        if (!$built['messages']) {
            $labels = implode(', ', array_map([SmsTemplates::class, 'label'], $built['blank']));
            return ['error' => $sel['who'] === 'manual'
                ? "Yazılan numaralarda şu bilgiler doldurulamaz: {$labels}. Mesajdan çıkarın."
                : "Şu bilgiler boş kaldı: {$labels}. Mesajdan çıkarın ya da kutusuna yazın."];
        }
        return ['error' => '', 'channel' => $channel, 'message' => $message, 'target' => $target, 'built' => $built,
            'key' => hash('sha256', $channel . "\0" . json_encode($built['messages'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))];
    }

    /** POST /panel/sms/gonder/onizle — göndermez, yalnız özet verir. */
    public function preview(): void
    {
        Auth::requirePermission('sms_send');
        CSRF::verifyOrFail();
        $p = self::plan(Database::getInstance()->getConnection());
        if ($p['error'] !== '') {
            $this->jsonError($p['error'], 422);
        }
        $parts = $long = 0;
        foreach ($p['built']['messages'] as $m) {
            $n      = FinanceReminders::smsParts($m['message'])['parts'];
            $parts += $n;
            $long   = max($long, $n);
        }
        $names = [];
        foreach ($p['target']['rows'] as $r) {
            $names[$r['phone']] ??= $r['ad'];
        }
        $this->json([
            'success'  => true,
            'key'      => $p['key'],
            'channel'  => $p['channel'],
            'audience' => $p['target']['text'],
            'count'    => count($p['built']['messages']),
            'parts'    => $parts,
            'long'     => $long,
            'no_phone' => $p['target']['no_phone'],
            'skipped'  => $p['built']['skipped_names'],
            'blank'    => array_map([SmsTemplates::class, 'label'], $p['built']['blank']),
            'samples'  => array_map(static fn (array $m): array => [
                'to' => trim(($names[$m['phone']] ?? '') . ' ' . Phone::display($m['phone'])), 'message' => $m['message'],
            ], array_slice($p['built']['messages'], 0, 3)),
            'closed'   => self::closedReason($p['channel']),
        ]);
    }

    public function send(): void
    {
        Auth::requirePermission('sms_send');
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $db   = Database::getInstance()->getConnection();
        $fail = function (string $why): void {
            $_SESSION['sms_old'] = array_intersect_key($_POST, array_flip(['message', 'who', 'roles', 'classes', 'students', 'primary_only', 'manual_phones', 'vars']));
            $this->flash('error', $why);
            $this->redirect('/panel/sms/gonder');
        };

        $p = self::plan($db);
        if ($p['error'] !== '') {
            $fail($p['error']);
        }
        if ($why = self::closedReason($p['channel'])) {
            $fail($why);
        }
        // Yalnız özet penceresinde görülen mesajlar gider
        if (!is_string($_POST['preview_key'] ?? null) || !hash_equals($p['key'], $_POST['preview_key'])) {
            $fail('Alıcılar ya da mesaj özetten sonra değişti. «Önizle ve gönder»e yeniden basın; hiçbir mesaj gönderilmedi.');
        }

        $tpl     = is_string($_POST['template_label'] ?? null) ? trim($_POST['template_label']) : '';
        $skipped = count($p['target']['no_phone']) + $p['built']['skipped'];
        $res     = $this->withoutSessionLock(static fn (): array => SmsBatches::run($db, [
            'source'   => 'elle', 'channel' => $p['channel'], 'body' => $p['message'], 'audience' => $p['target']['text'], 'skipped' => $skipped,
            'title'    => $tpl !== '' ? $tpl : (string) preg_replace('/\s+/u', ' ', mb_substr(SmsTemplates::readable($p['message']), 0, 60)),
        ], $p['built']['messages']));
        AuditService::log('SMS_SEND', 'sms', 'sms_batch', $res['id'], null,
            ['channel' => $p['channel'], 'audience' => $p['target']['text'], 'sent' => $res['sent'], 'failed' => $res['failed'], 'skipped' => $skipped]);

        $this->flash($res['sent'] > 0 ? 'success' : 'error', self::resultText($res) . ($skipped ? " {$skipped} kişi bilgisi eksik olduğu için atlandı." : ''));
        $this->redirect(!Auth::can('sms_read') ? '/panel/sms/gonder' : '/panel/sms/loglar' . ($res['id'] ? '/' . $res['id'] : ''));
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
            $db->prepare('UPDATE sms_templates SET label = ?, sms_body = ?, is_active = ? WHERE id = ?')
                ->execute([$label, $smsBody, $active, $id]);
        } else {
            $id = SmsTemplates::insert($db, 'ozel_' . bin2hex(random_bytes(6)), $label, $smsBody, null, 1);
        }

        $unknown = SmsTemplates::unknown($smsBody, $slug);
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
