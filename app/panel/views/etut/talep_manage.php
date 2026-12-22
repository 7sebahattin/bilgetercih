<?php
/**
 * Birebir / Etüt — Öğretmen, Rehberlik, Yönetici, Admin ve Kurucu Görünümü
 * GET /panel/etut
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
if (!class_exists('EtutTalep', false) && defined('APP_ROOT') && file_exists(APP_ROOT . '/core/EtutTalep.php')) {
    require_once APP_ROOT . '/core/EtutTalep.php';
}

$trDays = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'];
$fmtDate = static function (?string $dateStr) use ($trDays): string {
    if (!$dateStr) return '—';
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d.m.Y', $ts) . ' · ' . ($trDays[(int) date('N', $ts)] ?? '');
};
$fmtTime = static fn(?string $s, ?string $end): string =>
    substr((string) ($s ?? ''), 0, 5) . '–' . substr((string) ($end ?? ''), 0, 5);

$badgeMap = [
    'amber' => 'badge-warning',
    'blue'  => 'badge-info',
    'green' => 'badge-success',
    'red'   => 'badge-danger',
    'gray'  => 'badge-secondary',
];

$todayStr   = date('Y-m-d');
$cancelMins = (int) ($settings['cancel_before_minutes'] ?? 60);
$cronPath   = (defined('APP_ROOT') ? APP_ROOT : '') . '/scripts/etut_reminders_cron.php';
?>

<style>
.etut-slot-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 118px), 1fr));
    gap: .5rem;
    margin-top: .5rem;
}
.etut-slot-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: .6rem .5rem;
    border-radius: var(--r-md);
    border: 1px solid var(--border);
    background: var(--surface-2);
    color: var(--text-primary);
    font-weight: 600;
    font-size: .875rem;
    cursor: pointer;
    transition: background var(--tr-fast), border-color var(--tr-fast), color var(--tr-fast);
}
.etut-slot-btn:hover {
    border-color: var(--primary);
    background: var(--primary-faint);
    color: var(--t-blue-fg);
}
.etut-slot-btn.is-selected {
    background: var(--primary);
    border-color: var(--primary);
    color: var(--on-accent);
}
.etut-slot-sub {
    font-size: .72rem;
    font-weight: 500;
    opacity: .8;
    margin-top: .15rem;
}
.etut-hint-box {
    padding: .75rem 1rem;
    border-radius: var(--r-md);
    border: 1px dashed var(--border);
    background: var(--surface-2);
    color: var(--text-muted);
    font-size: .875rem;
}
.etut-form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
    gap: .75rem;
}
.etut-actions {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
    align-items: center;
}
.etut-inline-form {
    display: inline-flex;
    flex-wrap: wrap;
    gap: .35rem;
    align-items: center;
}
.etut-wa-banner {
    border: 1px solid var(--t-green-bd);
    background: var(--t-green-bg);
    color: var(--text-primary);
    border-radius: var(--card-radius);
}
.etut-wa-preview {
    padding: .65rem .85rem;
    border-radius: var(--r-md);
    border: 1px solid var(--border);
    background: var(--card-bg);
    color: var(--text-secondary);
    font-size: .85rem;
    line-height: 1.45;
}
.etut-wa-btn {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    background: var(--t-green-fg);
    border: 1px solid var(--t-green-fg);
    color: var(--on-accent);
    text-decoration: none;
    font-weight: 600;
}
.etut-wa-btn:hover {
    opacity: .92;
    color: var(--on-accent);
}
.etut-wa-nophone {
    display: inline-flex;
    align-items: center;
    padding: .3rem .6rem;
    border-radius: var(--r-sm);
    border: 1px dashed var(--border);
    background: var(--surface-2);
    color: var(--text-muted);
    font-size: .78rem;
}
</style>

<div class="page-header mb-4">
    <div class="page-header-left">
        <h1><?= $e($page_title ?? 'Birebir / Etüt Yönetimi') ?></h1>
        <p>20 dakikalık birebir etüt taleplerini onaylayın, öğrenci için doğrudan etüt planlayın ve katılımı takip edin</p>
    </div>
</div>

<?php if (!empty($absentBanner)):
    $abReq = $absentBanner['req'];
    $abGuards = $absentBanner['guardians'] ?? [];
?>
<!-- Gelmedi — Hazır Metinli Veli WhatsApp Bildirim Kartı (Yönlendirme Sonrası Açık Kalır) -->
<div class="card etut-wa-banner mb-4" id="etutAbsentWaCard">
    <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
        <div>
            <h3 style="margin:0;color:var(--t-green-fg)">Veliye Gelmedi WhatsApp Mesajı</h3>
            <div class="text-xs text-muted mt-1">
                <?= $e($abReq['student_name']) ?> · <?= $e($fmtDate($abReq['etut_date'])) ?> · <?= $e($fmtTime($abReq['start_time'], $abReq['end_time'])) ?>
            </div>
        </div>
        <a href="<?= $e($base) ?>/panel/etut" class="btn btn-sm btn-secondary">Kapat</a>
    </div>
    <div class="card-body">
        <div class="etut-wa-preview mb-3"><?= $e($absentBanner['message']) ?></div>
        <div class="etut-actions">
            <?php if (empty($abGuards)): ?>
                <span class="etut-wa-nophone">Velinin telefonu kayıtlı değil</span>
            <?php else: ?>
                <?php foreach ($abGuards as $g): ?>
                    <?php if (!empty($g['wa_url'])): ?>
                        <a href="<?= $e($g['wa_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm etut-wa-btn">
                            WhatsApp Gönder · <?= $e($g['name']) ?> (<?= $e($g['phone_display']) ?>)
                        </a>
                    <?php else: ?>
                        <span class="etut-wa-nophone"><?= $e($g['name']) ?>: Velinin telefonu kayıtlı değil</span>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- İstatistik Kartları -->
<div class="stats-grid stats-grid-4 mb-4">
    <div class="stat-card amber">
        <div class="stat-card-label">Onay Bekleyen</div>
        <div class="stat-card-value"><?= (int) ($stats['pending'] ?? 0) ?></div>
        <div class="stat-card-sub">Yanıt bekleyen öğrenci talepleri</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-card-label">Yaklaşan Onaylı</div>
        <div class="stat-card-value"><?= (int) ($stats['approved_upcoming'] ?? 0) ?></div>
        <div class="stat-card-sub">Planlı birebir etütler</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Tamamlanan</div>
        <div class="stat-card-value"><?= (int) ($stats['completed'] ?? 0) ?></div>
        <div class="stat-card-sub">Gerçekleşen etütler</div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">Gelmedi</div>
        <div class="stat-card-value"><?= (int) ($stats['absent'] ?? 0) ?></div>
        <div class="stat-card-sub">Katılım olmayan kayıtlar</div>
    </div>
</div>

<?php if (!empty($canCreate)): ?>
<!-- Öğrenci İçin Doğrudan Etüt Oluştur (Onaylı) -->
<div class="card mb-4">
    <div class="card-header">
        <h3>Öğrenci İçin Etüt Oluştur (Doğrudan Onaylı · 20 dk)</h3>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= $e($base) ?>/panel/etut/talep-olustur" id="etutManageForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="start_time" id="etutMgrSelectedTime" value="">
            <?php if (!empty($isTeacherOnly)): ?>
            <input type="hidden" name="teacher_id" id="etutMgrTeacher" value="<?= (int) $currentUserId ?>">
            <?php endif; ?>

            <div class="etut-form-grid mb-3">
                <?php if (empty($isTeacherOnly)): ?>
                <div class="form-group mb-0">
                    <label class="form-label" for="etutMgrTeacher">Öğretmen <span style="color:var(--t-red-fg)">*</span></label>
                    <select name="teacher_id" id="etutMgrTeacher" class="form-control" data-aranabilir required>
                        <option value="">Ad yazın ya da listeden seçin…</option>
                        <?php foreach ($teachers ?? [] as $t): ?>
                        <option value="<?= (int) $t['id'] ?>"><?= $e($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-group mb-0">
                    <label class="form-label" for="etutMgrStudent">Öğrenci <span style="color:var(--t-red-fg)">*</span></label>
                    <select name="student_id" id="etutMgrStudent" class="form-control" data-aranabilir required>
                        <option value="">Ad yazın ya da listeden seçin…</option>
                        <?php foreach ($students ?? [] as $s): ?>
                        <option value="<?= (int) $s['id'] ?>">
                            <?= $e($s['name']) ?><?= !empty($s['class_name']) ? ' (' . $e($s['class_name']) . ')' : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label class="form-label" for="etutMgrDate">Tarih <span style="color:var(--t-red-fg)">*</span></label>
                    <input type="date" name="etut_date" id="etutMgrDate" class="form-control"
                           min="<?= $e($todayStr) ?>" value="<?= $e($todayStr) ?>" required>
                </div>

                <div class="form-group mb-0">
                    <label class="form-label" for="etutMgrCourse">Ders (İsteğe Bağlı)</label>
                    <select name="course_id" id="etutMgrCourse" class="form-control">
                        <option value="">Ders seçin…</option>
                        <?php foreach ($courses ?? [] as $co): ?>
                        <option value="<?= (int) $co['id'] ?>"><?= $e($co['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-3">
                <label class="form-label">Açık 20 Dakikalık Saatler <span style="color:var(--t-red-fg)">*</span></label>
                <div id="etutMgrSlots" class="etut-hint-box">
                    Açık saatleri görmek için öğrenci<?= empty($isTeacherOnly) ? ', öğretmen' : '' ?> ve tarih seçin.
                </div>
            </div>

            <div class="etut-form-grid mb-3">
                <div class="form-group mb-0">
                    <label class="form-label" for="etutMgrTopic">Konu (İsteğe Bağlı)</label>
                    <input type="text" name="topic" id="etutMgrTopic" class="form-control" maxlength="255"
                           placeholder="Örn: PARAGRAF HIZ ÇALIŞMASI">
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="etutMgrNote">Öğretmen Notu (İsteğe Bağlı)</label>
                    <input type="text" name="teacher_note" id="etutMgrNote" class="form-control" maxlength="500"
                           placeholder="Örn: DENEME KİTAPÇIĞINI GETİRSİN">
                </div>
            </div>

            <div class="d-flex align-center" style="gap:.75rem;flex-wrap:wrap">
                <button type="submit" id="etutMgrSubmit" class="btn btn-primary" disabled>
                    Onaylı Etüt Oluştur
                </button>
                <span class="text-xs text-muted" id="etutMgrLabel">Öğretmen oluşturduğunda öğrenci onayı aranmaz, doğrudan onaylı açılır.</span>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($canSettings)): ?>
<!-- Etüt Ayarları (Yönetici / Admin) -->
<details class="card mb-4">
    <summary class="card-header" style="cursor:pointer;list-style:none">
        <h3 style="margin:0">Etüt Ayarları &amp; Hatırlatma Zamanlayıcısı</h3>
    </summary>
    <div class="card-body">
        <form method="POST" action="<?= $e($base) ?>/panel/etut/ayarlar">
            <?= CSRF::field() ?>
            <div class="etut-form-grid mb-3">
                <div class="form-group mb-0">
                    <label class="form-label">Etüt Öncesi Hatırlatma</label>
                    <label style="display:flex;align-items:center;gap:.5rem;margin-top:.35rem;cursor:pointer">
                        <input type="checkbox" name="remind_enabled" value="1" <?= !empty($settings['remind_enabled']) ? 'checked' : '' ?>>
                        <span>İki tarafa da panel/push bildirimi gönder</span>
                    </label>
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="etutSetRemindMin">Hatırlatma Süresi (dk önce)</label>
                    <input type="number" name="remind_minutes" id="etutSetRemindMin" class="form-control"
                           min="5" max="120" value="<?= (int) ($settings['remind_minutes'] ?? 15) ?>">
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="etutSetDaily">Öğrenci Günlük Sınır</label>
                    <input type="number" name="daily_limit" id="etutSetDaily" class="form-control"
                           min="1" max="10" value="<?= (int) ($settings['daily_limit'] ?? 2) ?>">
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="etutSetPending">Öğrenci Bekleyen Talep Sınırı</label>
                    <input type="number" name="pending_limit" id="etutSetPending" class="form-control"
                           min="1" max="10" value="<?= (int) ($settings['pending_limit'] ?? 3) ?>">
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="etutSetCancel">İptal Sınırı (dk önce)</label>
                    <input type="number" name="cancel_before_minutes" id="etutSetCancel" class="form-control"
                           min="0" max="1440" value="<?= (int) ($settings['cancel_before_minutes'] ?? 60) ?>">
                </div>
            </div>
            <div class="d-flex align-center" style="gap:.75rem;flex-wrap:wrap">
                <button type="submit" class="btn btn-primary btn-sm">Ayarları Kaydet</button>
                <span class="text-xs text-muted">
                    Son cron çalışması:
                    <strong><?= !empty($settings['cron_last_seen']) ? $e(dt_tr($settings['cron_last_seen'])) : 'Henüz çalışmadı' ?></strong>
                </span>
            </div>
        </form>
        <div class="etut-hint-box mt-3 text-xs">
            <strong>cPanel Cron Satırı (her dakika):</strong><br>
            <code>* * * * * php <?= $e($cronPath) ?> &gt;/dev/null 2&gt;&amp;1</code>
        </div>
    </div>
</details>
<?php endif; ?>

<!-- Filtreler -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $e($base) ?>/panel/etut" class="etut-form-grid" style="align-items:flex-end">
            <div class="form-group mb-0">
                <label class="form-label text-xs">Tarih Aralığı</label>
                <select name="aralik" class="form-control">
                    <option value="upcoming" <?= ($filterRange ?? '') === 'upcoming' ? 'selected' : '' ?>>Yaklaşan &amp; Bekleyen</option>
                    <option value="today" <?= ($filterRange ?? '') === 'today' ? 'selected' : '' ?>>Bugün</option>
                    <option value="week" <?= ($filterRange ?? '') === 'week' ? 'selected' : '' ?>>Önümüzdeki 7 Gün</option>
                    <option value="all" <?= ($filterRange ?? '') === 'all' ? 'selected' : '' ?>>Tümü</option>
                </select>
            </div>
            <div class="form-group mb-0">
                <label class="form-label text-xs">Durum</label>
                <select name="durum" class="form-control">
                    <option value="">Tüm Durumlar</option>
                    <?php foreach ($statusMeta ?? [] as $sk => $sm): ?>
                    <option value="<?= $e($sk) ?>" <?= ($filterStatus ?? '') === $sk ? 'selected' : '' ?>><?= $e($sm['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (empty($isTeacherOnly)): ?>
            <div class="form-group mb-0">
                <label class="form-label text-xs">Öğretmen</label>
                <select name="ogretmen" class="form-control">
                    <option value="">Tüm Öğretmenler</option>
                    <?php foreach ($teachers ?? [] as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= (int) ($filterTeacher ?? 0) === (int) $t['id'] ? 'selected' : '' ?>>
                        <?= $e($t['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="form-group mb-0">
                <button type="submit" class="btn btn-primary">Filtrele</button>
                <a href="<?= $e($base) ?>/panel/etut" class="btn btn-secondary">Temizle</a>
            </div>
        </form>
    </div>
</div>

<!-- Etüt Listesi -->
<div class="card mb-4">
    <div class="card-header">
        <h3>Etüt Talepleri &amp; Randevular (<?= count($requests ?? []) ?>)</h3>
    </div>
    <div class="card-body">
        <?php if (empty($requests)): ?>
            <div class="empty-state" style="padding:2rem 1rem">
                <p class="text-muted mb-0">Seçilen filtrelere uygun etüt kaydı bulunamadı.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Tarih &amp; Saat</th>
                        <th>Öğrenci</th>
                        <?php if (empty($isTeacherOnly)): ?><th>Öğretmen</th><?php endif; ?>
                        <th>Ders / Konu</th>
                        <th>Durum</th>
                        <th>Not / SMS</th>
                        <th>İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $r):
                        $stMeta = $statusMeta[$r['status']] ?? ['label' => $r['status'], 'badge' => 'gray'];
                        $bCls   = $badgeMap[$stMeta['badge']] ?? 'badge-secondary';
                        $canCnl = in_array($r['status'], ['pending', 'approved'], true)
                            && EtutTalep::canCancel((string) $r['etut_date'], (string) $r['start_time'], $cancelMins, !empty($isAdminOrManager))['ok'];
                    ?>
                    <tr>
                        <td>
                            <div style="font-weight:600"><?= $e($fmtDate($r['etut_date'])) ?></div>
                            <div class="text-xs text-muted"><?= $e($fmtTime($r['start_time'], $r['end_time'])) ?> (20 dk)</div>
                            <div class="text-xs text-muted">Kayıt: <?= $e(dt_tr($r['created_at'] ?? null)) ?></div>
                        </td>
                        <td>
                            <div style="font-weight:600"><?= $e($r['student_name']) ?></div>
                            <?php if (!empty($r['class_name'])): ?>
                                <div class="text-xs text-muted"><?= $e($r['class_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <?php if (empty($isTeacherOnly)): ?>
                        <td><?= $e($r['teacher_name']) ?></td>
                        <?php endif; ?>
                        <td>
                            <?php if (!empty($r['course_name'])): ?>
                                <div style="font-weight:600"><?= $e($r['course_name']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($r['topic'])): ?>
                                <div class="text-xs text-muted"><?= $e($r['topic']) ?></div>
                            <?php elseif (empty($r['course_name'])): ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $bCls ?>"><?= $e($stMeta['label']) ?></span>
                            <div class="text-xs text-muted mt-1">
                                <?= $r['requested_by'] === 'student' ? 'Öğrenci talebi' : 'Öğretmen/Yönetim' ?>
                            </div>
                        </td>
                        <td class="text-xs">
                            <?php if (!empty($r['teacher_note'])): ?>
                                <div><?= nl2br($e($r['teacher_note'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($r['reject_reason'])): ?>
                                <div style="color:var(--t-red-fg)">Ret: <?= $e($r['reject_reason']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($r['cancel_reason'])): ?>
                                <div class="text-muted">İptal: <?= $e($r['cancel_reason']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($r['absent_sms_sent_at'])): ?>
                                <div style="color:var(--t-green-fg)">Veli SMS: <?= $e(dt_tr($r['absent_sms_sent_at'])) ?></div>
                            <?php elseif (!empty($r['absent_sms_status'])): ?>
                                <div style="color:var(--t-amber-fg)">SMS: <?= $e($r['absent_sms_status']) ?></div>
                            <?php endif; ?>
                            <?php if (empty($r['teacher_note']) && empty($r['reject_reason']) && empty($r['cancel_reason']) && empty($r['absent_sms_sent_at']) && empty($r['absent_sms_status'])): ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($canUpdate)): ?>
                            <div class="etut-actions">
                                <?php if ($r['status'] === 'pending'): ?>
                                    <form method="POST" action="<?= $e($base) ?>/panel/etut/talep/<?= (int) $r['id'] ?>/onayla" class="etut-inline-form">
                                        <?= CSRF::field() ?>
                                        <button type="submit" class="btn btn-sm btn-success">Kabul Et</button>
                                    </form>
                                    <form method="POST" action="<?= $e($base) ?>/panel/etut/talep/<?= (int) $r['id'] ?>/reddet" class="etut-inline-form">
                                        <?= CSRF::field() ?>
                                        <input type="text" name="reason" class="form-control form-control-sm" style="max-width:140px"
                                               placeholder="Ret gerekçesi (ops.)" maxlength="255">
                                        <button type="submit" class="btn btn-sm btn-danger">Reddet</button>
                                    </form>
                                <?php elseif ($r['status'] === 'approved'): ?>
                                    <form method="POST" action="<?= $e($base) ?>/panel/etut/talep/<?= (int) $r['id'] ?>/durum" class="etut-inline-form">
                                        <?= CSRF::field() ?>
                                        <input type="hidden" name="status" value="completed">
                                        <button type="submit" class="btn btn-sm btn-success">Tamamlandı</button>
                                    </form>
                                    <form method="POST" action="<?= $e($base) ?>/panel/etut/talep/<?= (int) $r['id'] ?>/gelmedi-sms" class="etut-inline-form"
                                          onsubmit="return confirm('Öğrenci gelmedi olarak işaretlensin mi?')">
                                        <?= CSRF::field() ?>
                                        <button type="submit" class="btn btn-sm btn-danger"><?= !empty($smsReady) ? 'Gelmedi + SMS' : 'Gelmedi' ?></button>
                                    </form>
                                    <?php if ($canCnl): ?>
                                    <form method="POST" action="<?= $e($base) ?>/panel/etut/talep/<?= (int) $r['id'] ?>/iptal" class="etut-inline-form"
                                          onsubmit="return confirm('Bu etütü iptal etmek istediğinize emin misiniz?')">
                                        <?= CSRF::field() ?>
                                        <button type="submit" class="btn btn-sm btn-secondary">İptal</button>
                                    </form>
                                    <?php endif; ?>
                                <?php elseif ($r['status'] === 'absent'):
                                    $rowGuards = $absentWaMap[(int) $r['id']] ?? [];
                                ?>
                                    <?php if (empty($rowGuards)): ?>
                                        <span class="etut-wa-nophone">Velinin telefonu kayıtlı değil</span>
                                    <?php else: ?>
                                        <?php foreach ($rowGuards as $g): ?>
                                            <?php if (!empty($g['wa_url'])): ?>
                                                <a href="<?= $e($g['wa_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm etut-wa-btn">
                                                    WhatsApp · <?= $e($g['name']) ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="etut-wa-nophone"><?= $e($g['name']) ?>: Velinin telefonu kayıtlı değil</span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <?php if (!empty($smsReady)): ?>
                                    <form method="POST" action="<?= $e($base) ?>/panel/etut/talep/<?= (int) $r['id'] ?>/gelmedi-sms" class="etut-inline-form"
                                          onsubmit="return confirm('Veliye gelmedi SMS\'i gönderilsin mi?')">
                                        <?= CSRF::field() ?>
                                        <button type="submit" class="btn btn-sm btn-warning">
                                            <?= !empty($r['absent_sms_sent_at']) ? 'Veliye SMS Tekrar' : 'Veliye SMS' ?>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-xs text-muted">—</span>
                                <?php endif; ?>
                            </div>
                            <?php else: ?>
                                <span class="text-xs text-muted">Salt okunur</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($legacyBookings)): ?>
<details class="card mb-4">
    <summary class="card-header" style="cursor:pointer;list-style:none">
        <h3 style="margin:0">Geçmiş Slot Kayıtları (Salt Okunur · <?= count($legacyBookings) ?>)</h3>
    </summary>
    <div class="card-body">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Tarih &amp; Saat</th>
                        <th>Öğrenci</th>
                        <th>Öğretmen</th>
                        <th>Ders / Konu</th>
                        <th>Durum</th>
                        <th>Not</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($legacyBookings as $lb): ?>
                    <tr>
                        <td><?= $e($fmtDate($lb['slot_date'])) ?> · <?= $e($fmtTime($lb['start_time'], $lb['end_time'])) ?></td>
                        <td><?= $e($lb['student_name']) ?></td>
                        <td><?= $e($lb['teacher_name']) ?></td>
                        <td><?= $e($lb['course_name'] ?: '—') ?><?= !empty($lb['topic']) ? ' · ' . $e($lb['topic']) : '' ?></td>
                        <td><span class="badge badge-secondary"><?= $e($statusMeta[$lb['status']]['label'] ?? $lb['status']) ?></span></td>
                        <td class="text-xs"><?= $e($lb['teacher_note'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</details>
<?php endif; ?>

<?php if (!empty($canCreate)): ?>
<script src="<?= $e($base) ?>/assets/panel/js/searchable-select.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/searchable-select.js') ?>"></script>
<script>
(function () {
    const teacherEl = document.getElementById('etutMgrTeacher');
    const studentEl = document.getElementById('etutMgrStudent');
    const dateEl    = document.getElementById('etutMgrDate');
    const boxEl     = document.getElementById('etutMgrSlots');
    const hiddenEl  = document.getElementById('etutMgrSelectedTime');
    const submitBtn = document.getElementById('etutMgrSubmit');
    const labelEl   = document.getElementById('etutMgrLabel');
    const endpoint  = <?= json_encode($base . '/panel/etut/acik-saatler', JSON_UNESCAPED_SLASHES) ?>;

    function clearSelection() {
        hiddenEl.value = '';
        submitBtn.disabled = true;
        labelEl.textContent = 'Öğretmen oluşturduğunda öğrenci onayı aranmaz, doğrudan onaylı açılır.';
    }

    function renderMessage(msg) {
        boxEl.className = 'etut-hint-box';
        boxEl.textContent = msg;
    }

    async function loadSlots() {
        clearSelection();
        const tid = teacherEl ? teacherEl.value : '';
        const sid = studentEl ? studentEl.value : '';
        const dt  = dateEl ? dateEl.value : '';
        if (!tid || !sid || !dt) {
            renderMessage('Açık saatleri görmek için öğrenci, öğretmen ve tarih seçin.');
            return;
        }
        renderMessage('Açık 20 dakikalık saatler kontrol ediliyor…');
        try {
            const url = endpoint
                + '?teacher_id=' + encodeURIComponent(tid)
                + '&student_id=' + encodeURIComponent(sid)
                + '&date=' + encodeURIComponent(dt);
            const res = await fetch(url, { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) {
                renderMessage(data.reason || 'Açık saatler alınamadı.');
                return;
            }
            const slots = Array.isArray(data.slots) ? data.slots : [];
            if (!slots.length) {
                renderMessage(data.reason || 'Bu tarih için ortak açık 20 dakikalık saat bulunmuyor.');
                return;
            }
            boxEl.className = 'etut-slot-grid';
            boxEl.innerHTML = '';
            slots.forEach(function (sl) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'etut-slot-btn';
                btn.innerHTML = '<span>' + sl.start + ' – ' + sl.end + '</span><span class="etut-slot-sub">' + sl.period_no + '. Ders</span>';
                btn.addEventListener('click', function () {
                    boxEl.querySelectorAll('.etut-slot-btn').forEach(function (b) { b.classList.remove('is-selected'); });
                    btn.classList.add('is-selected');
                    hiddenEl.value = sl.start;
                    submitBtn.disabled = false;
                    labelEl.textContent = 'Seçilen saat: ' + sl.start + ' – ' + sl.end + ' (20 dk · Doğrudan Onaylı)';
                });
                boxEl.appendChild(btn);
            });
        } catch (err) {
            renderMessage('Saatler yüklenirken bağlantı hatası oluştu.');
        }
    }

    if (teacherEl && teacherEl.tagName === 'SELECT') teacherEl.addEventListener('change', loadSlots);
    if (studentEl) studentEl.addEventListener('change', loadSlots);
    if (dateEl) dateEl.addEventListener('change', loadSlots);
})();
</script>
<?php endif; ?>
