<?php
/**
 * Birebir / Etüt — Öğrenci Talep Ekranı (20 Dakikalık Açık Saat Seçimi)
 * GET /panel/etut (rol: ogrenci)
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

$todayStr     = date('Y-m-d');
$todayUsed    = (int) ($stats['today_used'] ?? 0);
$dailyLimit   = (int) ($stats['daily_limit'] ?? 2);
$pendingCnt   = (int) ($stats['pending'] ?? 0);
$pendingLimit = (int) ($stats['pending_limit'] ?? 3);
$cancelMins   = (int) ($settings['cancel_before_minutes'] ?? 60);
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
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr));
    gap: .75rem;
}
</style>

<div class="page-header mb-4">
    <div class="page-header-left">
        <h1>Birebir / Etüt Randevularım</h1>
        <p>Öğretmen ve tarih seçin; ders programınızda ve öğretmenin programında açık olan 20 dakikalık saatlerden talep oluşturun</p>
    </div>
</div>

<!-- İstatistik Kartları -->
<div class="stats-grid stats-grid-4 mb-4">
    <div class="stat-card <?= $todayUsed >= $dailyLimit ? 'red' : 'blue' ?>">
        <div class="stat-card-label">Bugünkü Etüt Hakkım</div>
        <div class="stat-card-value"><?= $todayUsed ?> / <?= $dailyLimit ?></div>
        <div class="stat-card-sub">Günde en fazla <?= $dailyLimit ?> etüt</div>
    </div>
    <div class="stat-card <?= $pendingCnt >= $pendingLimit ? 'red' : 'amber' ?>">
        <div class="stat-card-label">Onay Bekleyen Talep</div>
        <div class="stat-card-value"><?= $pendingCnt ?> / <?= $pendingLimit ?></div>
        <div class="stat-card-sub">Aynı anda en fazla <?= $pendingLimit ?> bekleyen</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-card-label">Yaklaşan Etütlerim</div>
        <div class="stat-card-value"><?= (int) ($stats['upcoming'] ?? 0) ?></div>
        <div class="stat-card-sub">Bekleyen ve onaylı</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Tamamlanan Etüt</div>
        <div class="stat-card-value"><?= (int) ($stats['completed'] ?? 0) ?></div>
        <div class="stat-card-sub">Katılım sağlanan görüşmeler</div>
    </div>
</div>

<?php if (!empty($canCreate)): ?>
<!-- Yeni 20 Dakikalık Etüt Talebi -->
<div class="card mb-4">
    <div class="card-header">
        <h3>Yeni Etüt Talebi Oluştur (20 dk)</h3>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= $e($base) ?>/panel/etut/talep-olustur" id="etutStudentForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="start_time" id="etutSelectedTime" value="">

            <div class="etut-form-grid mb-3">
                <div class="form-group mb-0">
                    <label class="form-label" for="etutTeacher">Öğretmen <span style="color:var(--t-red-fg)">*</span></label>
                    <select name="teacher_id" id="etutTeacher" class="form-control" required>
                        <option value="">Öğretmen seçin…</option>
                        <?php foreach ($teachers ?? [] as $t): ?>
                        <option value="<?= (int) $t['id'] ?>"><?= $e($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label class="form-label" for="etutDate">Tarih <span style="color:var(--t-red-fg)">*</span></label>
                    <input type="date" name="etut_date" id="etutDate" class="form-control"
                           min="<?= $e($todayStr) ?>" value="<?= $e($todayStr) ?>" required>
                </div>

                <div class="form-group mb-0">
                    <label class="form-label" for="etutCourse">Ders (İsteğe Bağlı)</label>
                    <select name="course_id" id="etutCourse" class="form-control">
                        <option value="">Ders seçin…</option>
                        <?php foreach ($courses ?? [] as $co): ?>
                        <option value="<?= (int) $co['id'] ?>"><?= $e($co['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Açık 20 Dakikalık Saat Kutuları -->
            <div class="form-group mb-3">
                <label class="form-label">Açık 20 Dakikalık Saatler <span style="color:var(--t-red-fg)">*</span></label>
                <div id="etutSlotsContainer" class="etut-hint-box">
                    Açık saatleri görmek için önce öğretmen ve tarih seçin.
                </div>
            </div>

            <div class="form-group mb-3">
                <label class="form-label" for="etutTopic">Konu / Soru Başlığı (İsteğe Bağlı)</label>
                <input type="text" name="topic" id="etutTopic" class="form-control" maxlength="255"
                       placeholder="Örn: TÜREV UYGULAMALARI SORU ÇÖZÜMÜ">
            </div>

            <div class="d-flex align-center" style="gap:.75rem;flex-wrap:wrap">
                <button type="submit" id="etutSubmitBtn" class="btn btn-primary" disabled>
                    Etüt Talebi Gönder
                </button>
                <span class="text-xs text-muted" id="etutSelectedLabel">Henüz saat seçilmedi.</span>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Etüt Taleplerim & Randevularım -->
<div class="card mb-4">
    <div class="card-header">
        <h3>Etüt Taleplerim &amp; Randevularım</h3>
    </div>
    <div class="card-body">
        <?php if (empty($requests)): ?>
            <div class="empty-state" style="padding:2rem 1rem">
                <p class="text-muted mb-0">Henüz etüt talebiniz bulunmuyor.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Tarih &amp; Saat</th>
                        <th>Öğretmen</th>
                        <th>Ders / Konu</th>
                        <th>Durum</th>
                        <th>Not / Açıklama</th>
                        <th>Kayıt</th>
                        <th style="width:110px">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $r):
                        $stMeta = $statusMeta[$r['status']] ?? ['label' => $r['status'], 'badge' => 'gray'];
                        $bCls   = $badgeMap[$stMeta['badge']] ?? 'badge-secondary';
                        $canCnl = in_array($r['status'], ['pending', 'approved'], true)
                            && EtutTalep::canCancel((string) $r['etut_date'], (string) $r['start_time'], $cancelMins, false)['ok'];
                    ?>
                    <tr>
                        <td>
                            <div style="font-weight:600"><?= $e($fmtDate($r['etut_date'])) ?></div>
                            <div class="text-xs text-muted"><?= $e($fmtTime($r['start_time'], $r['end_time'])) ?> (20 dk)</div>
                        </td>
                        <td><?= $e($r['teacher_name']) ?></td>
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
                            <?php if ($r['requested_by'] !== 'student'): ?>
                                <div class="text-xs text-muted mt-1">Öğretmen oluşturdu</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($r['teacher_note'])): ?>
                                <div class="text-xs"><?= nl2br($e($r['teacher_note'])) ?></div>
                            <?php elseif (!empty($r['reject_reason'])): ?>
                                <div class="text-xs" style="color:var(--t-red-fg)">Ret: <?= $e($r['reject_reason']) ?></div>
                            <?php elseif (!empty($r['cancel_reason'])): ?>
                                <div class="text-xs text-muted">İptal: <?= $e($r['cancel_reason']) ?></div>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-xs text-muted"><?= $e(dt_tr($r['created_at'] ?? null)) ?></td>
                        <td>
                            <?php if ($canCnl): ?>
                            <form method="POST" action="<?= $e($base) ?>/panel/etut/talep/<?= (int) $r['id'] ?>/iptal"
                                  onsubmit="return confirm('Bu etüt kaydını iptal etmek istediğinize emin misiniz?')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-sm btn-danger">İptal Et</button>
                            </form>
                            <?php else: ?>
                                <span class="text-xs text-muted">—</span>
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
                        <th>Öğretmen</th>
                        <th>Ders / Konu</th>
                        <th>Durum</th>
                        <th>Öğretmen Notu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($legacyBookings as $lb): ?>
                    <tr>
                        <td><?= $e($fmtDate($lb['slot_date'])) ?> · <?= $e($fmtTime($lb['start_time'], $lb['end_time'])) ?></td>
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
<script>
(function () {
    const teacherEl = document.getElementById('etutTeacher');
    const dateEl    = document.getElementById('etutDate');
    const boxEl     = document.getElementById('etutSlotsContainer');
    const hiddenEl  = document.getElementById('etutSelectedTime');
    const submitBtn = document.getElementById('etutSubmitBtn');
    const labelEl   = document.getElementById('etutSelectedLabel');
    const endpoint  = <?= json_encode($base . '/panel/etut/acik-saatler', JSON_UNESCAPED_SLASHES) ?>;

    function clearSelection() {
        hiddenEl.value = '';
        submitBtn.disabled = true;
        labelEl.textContent = 'Henüz saat seçilmedi.';
    }

    function renderMessage(msg) {
        boxEl.className = 'etut-hint-box';
        boxEl.textContent = msg;
    }

    async function loadSlots() {
        clearSelection();
        const tid = teacherEl.value;
        const dt  = dateEl.value;
        if (!tid || !dt) {
            renderMessage('Açık saatleri görmek için önce öğretmen ve tarih seçin.');
            return;
        }
        renderMessage('Açık 20 dakikalık saatler kontrol ediliyor…');
        try {
            const url = endpoint + '?teacher_id=' + encodeURIComponent(tid) + '&date=' + encodeURIComponent(dt);
            const res = await fetch(url, { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) {
                renderMessage(data.reason || 'Açık saatler alınamadı.');
                return;
            }
            const slots = Array.isArray(data.slots) ? data.slots : [];
            if (!slots.length) {
                renderMessage(data.reason || 'Bu tarih için uygun 20 dakikalık açık etüt saati yok.');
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
                    labelEl.textContent = 'Seçilen saat: ' + sl.start + ' – ' + sl.end + ' (20 dk)';
                });
                boxEl.appendChild(btn);
            });
        } catch (err) {
            renderMessage('Saatler yüklenirken bağlantı hatası oluştu.');
        }
    }

    teacherEl.addEventListener('change', loadSlots);
    dateEl.addEventListener('change', loadSlots);
})();
</script>
<?php endif; ?>
