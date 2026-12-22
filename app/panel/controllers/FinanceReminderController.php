<?php
/**
 * FinanceReminderController — Finans v2, Aşama 5d: SMS ödeme hatırlatmaları
 *
 * GET  /panel/finans/sms-hatirlatma                   → index()       Durum, genel ayarlar, kurallar, önizleme, son gönderimler
 * POST /panel/finans/sms-hatirlatma/ayarlar           → saveSettings()
 * POST /panel/finans/sms-hatirlatma/kural/kaydet      → saveRule()    Yeni / düzenle
 * POST /panel/finans/sms-hatirlatma/kural/{id}/durum  → toggleRule()
 * POST /panel/finans/sms-hatirlatma/kural/{id}/sil    → deleteRule()
 * POST /panel/finans/sms-hatirlatma/test              → testSend()    Tek numaraya deneme SMS'i
 * POST /panel/finans/sms-hatirlatma/calistir          → runNow()      Bugünün hatırlatmalarını şimdi gönder
 * POST /panel/finans/sms/hazirla                      → manualPreview() JSON: elle/toplu SMS alıcı sayısı + örnek (göndermez)
 * POST /panel/finans/sms/gonder                       → manualSend()    JSON: elle/toplu SMS gönder
 * POST /panel/hatirlatma/yedek                        → fallback()      JSON: cron çalışmadıysa günün gönderimini bir kez yapar
 *
 * Yetki: ayar ekranı finance_settings; elle SMS finance_sms (Süper Admin her zaman).
 * Yedek yol finans PIN'i istemesin diye /panel/finans dışındadır; yalnızca zamanı gelmiş otomatik gönderimi tetikler.
 * Mesaj metinleri BÜYÜK HARF kuralından muaftır (TrUpper::SKIP_PATHS '/panel/finans/sms').
 * Telefon numaraları ve mesaj metinleri denetim günlüğüne yazılmaz; yalnız sayılar yazılır.
 */
class FinanceReminderController extends PanelController
{
    private const ROLES        = ['admin', 'yonetici', 'muhasebe'];
    private const MANUAL_ROLES = ['admin', 'yonetici', 'muhasebe', 'kurucu'];
    private const BACK         = '/panel/finans/sms-hatirlatma';
    private const MANUAL_MAX   = 500;

    public function index(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_settings');
        $db    = Database::getInstance()->getConnection();
        $ready = FinanceReminders::ready($db);

        $data = [
            'page_title' => 'SMS Hatırlatma',
            'ready'      => $ready,
            'v2ready'    => FinanceV2::ready($db),
            'missing'    => $ready ? [] : FinanceReminders::missing($db),
        ];
        if ($ready) {
            $sms = SmsService::getInstance();
            $s   = FinanceReminders::settings($db);
            $day = ($_GET['gun'] ?? '') === 'yarin' ? 'yarin' : 'bugun';
            $date = $day === 'yarin' ? date('Y-m-d', strtotime('+1 day')) : date('Y-m-d');
            try {
                $preview = FinanceReminders::preview($db, $date);
            } catch (\Throwable $e) {
                error_log('[FinanceReminder] önizleme: ' . $e->getMessage());
                $preview = ['messages' => [], 'skipped' => [], 'deferred' => 0, 'superseded' => [], 'error' => true];
            }
            $data += [
                'settings'    => $s,
                'rules'       => FinanceReminders::rules($db),
                'smsReady'    => $sms->isReady(),
                'smsEnabled'  => $sms->isEnabled(),
                'status'      => FinanceReminders::statusLines($s, time()),
                'cronCommand' => FinanceReminders::cronCommand(),
                'cronBox'     => FinanceReminders::cronBox(),
                'preview'     => $preview,
                'previewDay'  => $day,
                'previewDate' => $date,
                'previewOff'  => $day === 'yarin' ? (($s['weekend'] ?? '0') !== '1' && FinanceReminders::isWeekend(new \DateTimeImmutable($date))) : false,
                'log'         => FinanceReminders::recentLog($db, 50),
            ];
        }
        $this->view('finance/sms_reminders', $data);
    }

    // ----------------------------------------------------------------
    // AYARLAR & KURALLAR
    // ----------------------------------------------------------------

    public function saveSettings(array $params = []): void
    {
        $db = $this->guard();
        CSRF::verifyOrFail();
        [$vals, $err] = FinanceReminders::validateSettings($_POST);
        if ($err !== null) {
            $this->fail($err);
        }
        $vals['kurum_adi'] = TrUpper::text($vals['kurum_adi']);
        $old = array_intersect_key(FinanceReminders::settings($db), $vals);
        FinanceReminders::saveSettings($db, $vals, Auth::id());
        AuditService::log('FINANCE_SMS_SETTINGS', 'finance', 'sms_reminder', null,
            array_diff_key($old, ['manual_text' => 1]), array_diff_key($vals, ['manual_text' => 1]));
        $this->flash('success', 'SMS hatırlatma ayarları kaydedildi.' . ($vals['auto_enabled'] === '1' && $old['auto_enabled'] !== '1' ? ' Otomatik gönderim açıldı.' : ''));
        $this->redirect(self::BACK);
    }

    public function saveRule(array $params = []): void
    {
        $db = $this->guard();
        CSRF::verifyOrFail();
        [$vals, $err] = FinanceReminders::validateRule($_POST);
        if ($err !== null) {
            $this->fail($err);
        }
        $vals['name'] = TrUpper::text($vals['name']);
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $old = $this->rule($db, $id);
            $db->prepare("UPDATE finance_reminder_rules SET name = ?, trigger_type = ?, days = ?, template = ?, updated_at = NOW() WHERE id = ?")
               ->execute([$vals['name'], $vals['trigger_type'], $vals['days'], $vals['template'], $id]);
            AuditService::log('FINANCE_SMS_RULE_UPDATE', 'finance', 'sms_rule', $id,
                ['name' => $old['name'], 'trigger_type' => $old['trigger_type'], 'days' => (int) $old['days']],
                ['name' => $vals['name'], 'trigger_type' => $vals['trigger_type'], 'days' => $vals['days']]);
            $this->flash('success', '«' . $vals['name'] . '» kuralı güncellendi.');
            $this->redirect(self::BACK);
        }
        $sort = (int) $db->query("SELECT COALESCE(MAX(sort_order), 0) + 10 FROM finance_reminder_rules")->fetchColumn();
        $db->prepare("INSERT INTO finance_reminder_rules (name, trigger_type, days, template, is_active, sort_order, created_by, created_at) VALUES (?, ?, ?, ?, 0, ?, ?, NOW())")
           ->execute([$vals['name'], $vals['trigger_type'], $vals['days'], $vals['template'], $sort, Auth::id()]);
        $newId = (int) $db->lastInsertId();
        AuditService::log('FINANCE_SMS_RULE_CREATE', 'finance', 'sms_rule', $newId, null,
            ['name' => $vals['name'], 'trigger_type' => $vals['trigger_type'], 'days' => $vals['days']]);
        $this->flash('success', '«' . $vals['name'] . '» kuralı eklendi (kapalı). Açtığınızda gönderime girer.');
        $this->redirect(self::BACK);
    }

    public function toggleRule(array $params = []): void
    {
        $db  = $this->guard();
        CSRF::verifyOrFail();
        $id  = (int) ($params['id'] ?? 0);
        $row = $this->rule($db, $id);
        $new = (int) $row['is_active'] === 1 ? 0 : 1;
        $db->prepare("UPDATE finance_reminder_rules SET is_active = ?, updated_at = NOW() WHERE id = ?")->execute([$new, $id]);
        AuditService::log('FINANCE_SMS_RULE_TOGGLE', 'finance', 'sms_rule', $id, ['is_active' => (int) $row['is_active']], ['is_active' => $new]);
        $this->flash('success', '«' . $row['name'] . '» ' . ($new ? 'açıldı.' : 'kapatıldı.'));
        $this->redirect(self::BACK);
    }

    public function deleteRule(array $params = []): void
    {
        $db  = $this->guard();
        Auth::requirePermission('finance_delete'); // v95: silme yalnız müdürde
        CSRF::verifyOrFail();
        $id  = (int) ($params['id'] ?? 0);
        $row = $this->rule($db, $id);
        // Gönderim geçmişi (finance_reminder_log) kalır; kural adı listede boş görünür.
        TrashBin::remove($db, 'sms_kural', (string) $row['name'], [['finance_reminder_rules', 'id = ?', [$id]]], [], Auth::id());
        AuditService::log('FINANCE_SMS_RULE_DELETE', 'finance', 'sms_rule', $id,
            ['name' => $row['name'], 'trigger_type' => $row['trigger_type'], 'days' => (int) $row['days']], null);
        $this->flash('success', '«' . $row['name'] . '» kuralı silindi.');
        $this->redirect(self::BACK);
    }

    // ----------------------------------------------------------------
    // DENEME & ŞİMDİ GÖNDER
    // ----------------------------------------------------------------

    public function testSend(array $params = []): void
    {
        $db = $this->guard();
        CSRF::verifyOrFail();
        $phone = FinanceReminders::normalizePhone((string) ($_POST['test_phone'] ?? ''));
        if ($phone === '') {
            $this->fail('Deneme için geçerli bir cep telefonu yazın (5XX XXX XX XX).');
        }
        $ruleId = (int) ($_POST['rule_id'] ?? 0);
        $tpl = $ruleId > 0 ? (string) $this->rule($db, $ruleId)['template'] : (string) FinanceReminders::settings($db)['manual_text'];
        $s = FinanceReminders::settings($db);
        $text = FinanceReminders::render($tpl, [
            'veli' => 'AYŞE YILMAZ', 'ogrenci' => 'ALİ YILMAZ', 'taksit' => '3. Taksit',
            'tutar' => FinanceReminders::smsMoney(2500), 'vade' => date('d.m.Y', strtotime('+3 days')),
            'gecikme_gun' => 3, 'kalan_borc' => FinanceReminders::smsMoney(12500), 'kurum' => $s['kurum_adi'] ?? '',
        ]);
        $sms = SmsService::getInstance();
        if (!$sms->isReady()) {
            $this->fail('SMS servisi kapalı ya da API bilgileri eksik. Önce SMS Ayarları ekranından açın.');
        }
        $r = $sms->send($phone, $text);
        AuditService::log('FINANCE_SMS_TEST', 'finance', 'sms_reminder', $ruleId ?: null, null, ['success' => (bool) $r['success']]);
        if (!$r['success']) {
            $this->fail('Deneme SMS\'i gönderilemedi: ' . ($r['message'] ?? 'bilinmeyen hata'));
        }
        $this->flash('success', 'Deneme SMS\'i ' . FinanceReminders::maskPhone($phone) . ' numarasına gönderildi (örnek verilerle).');
        $this->redirect(self::BACK);
    }

    public function runNow(array $params = []): void
    {
        $db = $this->guard();
        CSRF::verifyOrFail();
        @set_time_limit(300);
        $res = FinanceReminders::run($db, 'elle', null, null, true);
        $r = $res['result'] ?? [];
        AuditService::log('FINANCE_SMS_RUN', 'finance', 'sms_reminder', null, null, ['state' => $res['state']] + $r);
        if ($res['state'] !== 'tamam') {
            $this->fail('Gönderim yapılmadı: ' . $res['message']);
        }
        $msg = (int) ($r['sent'] ?? 0) . ' SMS gönderildi';
        if ((int) ($r['failed'] ?? 0) > 0) {
            $msg .= ', ' . (int) $r['failed'] . ' gönderim hata aldı';
        }
        if ((int) ($r['skipped'] ?? 0) > 0) {
            $msg .= ', ' . (int) $r['skipped'] . ' satırda veli telefonu yoktu';
        }
        $this->flash((int) ($r['failed'] ?? 0) > 0 ? 'warning' : 'success', $msg . '.');
        $this->redirect(self::BACK);
    }

    // ----------------------------------------------------------------
    // ELLE / TOPLU SMS (JSON)
    // ----------------------------------------------------------------

    public function manualPreview(array $params = []): void
    {
        CSRF::verifyOrFail();
        [$db, $ids, $text] = $this->manualInput();
        $plan = FinanceReminders::manualPlan($db, $ids, $text, FinanceReminders::settings($db));
        $first = $plan['messages'][0] ?? null;
        $parts = 0;
        foreach ($plan['messages'] as $m) {
            $parts += FinanceReminders::smsParts($m['message'])['parts'];
        }
        $this->json([
            'success'    => true,
            'recipients' => count($plan['messages']),
            'sms_parts'  => $parts,
            'no_phone'   => $plan['no_phone'],
            'opted_out'  => $plan['opted_out'] ?? [],
            'sample'     => $first ? ['to' => FinanceReminders::maskPhone($first['phone']), 'students' => $first['students'], 'message' => $first['message']] : null,
            'sms_ready'  => SmsService::getInstance()->isReady(),
        ]);
    }

    public function manualSend(array $params = []): void
    {
        CSRF::verifyOrFail();
        [$db, $ids, $text] = $this->manualInput();
        $sms = SmsService::getInstance();
        if (!$sms->isReady()) {
            $this->jsonError('SMS servisi kapalı ya da API bilgileri eksik.', 409);
        }
        $plan = FinanceReminders::manualPlan($db, $ids, $text, FinanceReminders::settings($db));
        $expected = (int) ($_POST['expected'] ?? -1);
        if ($expected !== count($plan['messages'])) {
            $this->jsonError('Alıcı sayısı önizlemeden sonra değişti. Lütfen yeniden önizleyin.', 409);
        }
        if (!$plan['messages']) {
            $msg = !empty($plan['opted_out'])
                ? 'Seçili öğrencilerin öncelikli velilerinde «Ödeme ikazı gönderilmesin» işaretli olduğu için SMS gönderilmedi.'
                : 'Gönderilecek öncelikli veli telefonu bulunamadı.';
            $this->jsonError($msg, 422);
        }
        @set_time_limit(300);
        $skipped = count($plan['no_phone']) + count($plan['opted_out'] ?? []);
        $res = SmsBatches::run($db, ['source' => 'taksit', 'title' => 'Ödeme SMS\'i', 'body' => $text, 'audience' => 'Veli · ' . count($ids) . ' seçili öğrenci', 'skipped' => $skipped],
            array_map(static fn(array $m): array => ['phone' => $m['phone'], 'message' => $m['message'], 'student_id' => $m['student_id'] ?? null], $plan['messages']));
        AuditService::log('FINANCE_SMS_MANUAL', 'finance', 'contract', count($ids) === 1 ? $ids[0] : null, null,
            ['contracts' => count($ids), 'recipients' => count($plan['messages']), 'sent' => (int) ($res['sent'] ?? 0), 'failed' => (int) ($res['failed'] ?? 0)]);
        if ($res['sent'] === 0) {
            $this->jsonError('SMS servisi gönderimi kabul etmedi.', 502);
        }
        $this->jsonSuccess((int) $res['sent'] . ' veliye SMS gönderildi.', ['sent' => (int) $res['sent'], 'failed' => (int) ($res['failed'] ?? 0)]);
    }

    /** @return array{0:\PDO,1:int[],2:string} */
    private function manualInput(): array
    {
        Auth::requireRole(self::MANUAL_ROLES);
        Auth::requirePermission('finance_sms');
        $db = Database::getInstance()->getConnection();
        if (!FinanceReminders::ready($db)) {
            $this->jsonError('Önce Migrasyon Merkezi\'nde «Finans v2» kartı yeniden çalıştırılmalı.', 409);
        }
        $raw = $_POST['contract_ids'] ?? [];
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw)))));
        if (!$ids) {
            $this->jsonError('Öğrenci seçilmedi.', 422);
        }
        if (count($ids) > self::MANUAL_MAX) {
            $this->jsonError('Tek seferde en çok ' . self::MANUAL_MAX . ' öğrenci seçilebilir.', 422);
        }
        $text = trim(str_replace("\r", '', (string) ($_POST['text'] ?? '')));
        if (mb_strlen($text) < 10 || mb_strlen($text) > FinanceReminders::MAX_TEMPLATE) {
            $this->jsonError('SMS metni 10–' . FinanceReminders::MAX_TEMPLATE . ' karakter olmalı.', 422);
        }
        return [$db, $ids, $text];
    }

    // ----------------------------------------------------------------
    // YEDEK YOL (cron çalışmadıysa)
    // ----------------------------------------------------------------

    public function fallback(array $params = []): void
    {
        Auth::requireRole(self::MANUAL_ROLES);
        CSRF::verifyOrFail();
        $db = Database::getInstance()->getConnection();
        // Oturum kilidini bırak: kullanıcının diğer istekleri bu gönderimi beklemesin
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        ignore_user_abort(true);
        @set_time_limit(300);
        try {
            $res = FinanceReminders::runScheduled($db, 'yedek');
        } catch (\Throwable $e) {
            error_log('[FinanceReminder] yedek yol: ' . $e->getMessage());
            $this->json(['success' => false, 'state' => 'hata'], 500);
        }
        if ($res['state'] === 'tamam') {
            AuditService::log('FINANCE_SMS_RUN', 'finance', 'sms_reminder', null, null, ['state' => 'yedek'] + ($res['result'] ?? []));
        }
        $this->json(['success' => true, 'state' => $res['state']]);
    }

    // ----------------------------------------------------------------
    // YARDIMCILAR
    // ----------------------------------------------------------------

    private function guard(): \PDO
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_settings');
        $db = Database::getInstance()->getConnection();
        if (!FinanceReminders::ready($db)) {
            $this->fail('Önce Süper Admin → Migrasyon Merkezi\'nde «Finans v2» kartı yeniden çalıştırılmalı.');
        }
        return $db;
    }

    private function rule(\PDO $db, int $id): array
    {
        $st = $db->prepare("SELECT * FROM finance_reminder_rules WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            $this->fail('Kural bulunamadı.');
        }
        return $row;
    }

    private function fail(string $msg): never
    {
        $this->flash('error', $msg);
        $this->redirect(self::BACK);
        exit;
    }
}
