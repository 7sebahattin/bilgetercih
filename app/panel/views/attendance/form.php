<?php /* Yoklama Alma Formu */ ?>
<?php
$totalStudents = count($students);
// «Gelmedi» en sağda. Eski «mazeretli» kayıtlarda hiçbiri seçili gelmez; öğretmen seçmedikçe kayıt değişmez.
$statDef = ['present' => 'Katıldı', 'late' => 'Geç', 'absent' => 'Gelmedi'];
?>

<!-- Başlık Kartı -->
<div class="card mb-4" style="background:linear-gradient(135deg,#1e40af,#0891b2);border:none;color:#fff">
    <div class="card-body d-flex align-center justify-between" style="flex-wrap:wrap;gap:.75rem">
        <div class="d-flex align-center" style="gap:1rem;min-width:0">
            <div style="width:4px;height:52px;background:<?= htmlspecialchars($schedule['color_hex'] ?? 'var(--text-faint)') ?>;border-radius:2px;opacity:.8;flex-shrink:0"></div>
            <div style="min-width:0">
                <div style="font-size:1.125rem;font-weight:700"><?= htmlspecialchars($schedule['course_name']) ?></div>
                <div style="opacity:.85;font-size:.875rem">
                    <?= htmlspecialchars($schedule['class_name']) ?> ·
                    <?= date_tr('d F Y', strtotime($date)) ?> ·
                    <?= date('H:i', strtotime($schedule['time_start'])) ?>–<?= date('H:i', strtotime($schedule['time_end'])) ?>
                </div>
            </div>
        </div>
        <div class="d-flex" style="gap:.75rem;align-items:center">
            <?php if ($alreadySaved): ?>
            <span class="badge badge-green no-dot" style="padding:.375rem .875rem">Kaydedildi</span>
            <?php endif; ?>
            <a href="<?= $base ?>/panel/yoklama" style="color:rgba(255,255,255,.8);text-decoration:none;font-size:.875rem">← Listeye Dön</a>
        </div>
    </div>
</div>

<?php if (!empty($isSubstitute) || !empty($takenBy)): ?>
<div class="card mb-4"><div class="card-body text-sm">
    <?php if (!empty($isSubstitute)): ?>
    <strong>Geçici ders.</strong> Dersin öğretmeni: <?= htmlspecialchars($schedule['teacher_first'] . ' ' . $schedule['teacher_last']) ?>
    <?php else: ?>
    Bu dersin yoklamasını <strong><?= htmlspecialchars($takenBy) ?></strong> aldı.
    <?php endif; ?>
</div></div>
<?php endif; ?>

<form method="POST" action="<?= $base ?>/panel/yoklama/kaydet" id="attendanceForm">
    <?= CSRF::field() ?>
    <input type="hidden" name="schedule_id"   value="<?= $schedule['id'] ?>">
    <input type="hidden" name="session_date"  value="<?= htmlspecialchars($date) ?>">
    <input type="hidden" name="session_version" value="<?= htmlspecialchars($sessionVersion ?? '') ?>">

    <?php if (!empty($copyFrom)): ?>
    <!-- v75: aynı sınıfın sonraki dersinin yoklaması -->
    <div class="card mb-2" style="padding:.75rem 1.25rem">
        <div class="d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
            <span class="text-sm" id="copyInfo">Sonraki dersin yoklaması alınmış: <strong><?= htmlspecialchars($copyFrom['label']) ?></strong></span>
            <button type="button" class="btn btn-sm btn-primary" id="copyNextBtn"
                    data-rows="<?= htmlspecialchars((string) json_encode($copyFrom['rows'], JSON_UNESCAPED_UNICODE)) ?>">Aynı yoklamayı kullan</button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Hızlı Tümünü İşaretle -->
    <div class="card mb-2" style="padding:.75rem 1.25rem">
        <div class="d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
            <span class="text-sm fw-600"><?= $totalStudents ?> öğrenci</span>
            <div class="d-flex" style="gap:.375rem">
                <button type="button" class="btn btn-sm btn-secondary" onclick="setAll('present')">Tümü Katıldı</button>
                <button type="button" class="btn btn-sm btn-secondary" onclick="setAll('absent')">Tümü Gelmedi</button>
            </div>
        </div>
    </div>

    <!-- Öğrenci Listesi -->
    <div class="att-list">
        <?php if (empty($students)): ?>
            <div class="card empty-state"><p>Bu sınıfa kayıtlı öğrenci yok.</p></div>
        <?php else: foreach ($students as $idx => $s):
            $defaultStatus = $s['saved_status'] ?? 'present';
            $stats         = $statsMap[$s['id']] ?? ['absent'=>0,'late'=>0,'present'=>0];
        ?>
        <div class="student-row" data-status="<?= htmlspecialchars($defaultStatus) ?>">
            <!-- Avatar + Ad -->
            <div class="d-flex align-center att-student-info">
                <?php if ($s['photo_path']): ?>
                    <img src="<?= $base ?>/<?= htmlspecialchars(ltrim($s['photo_path'], '/')) ?>"
                         style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0" alt="">
                <?php else: ?>
                    <div class="avatar avatar-sm avatar-blue" style="flex-shrink:0">
                        <?= strtoupper(mb_substr($s['first_name'],0,1)) ?>
                    </div>
                <?php endif; ?>
                <div style="min-width:0;flex:1">
                    <div class="fw-600 text-sm" style="word-break:break-word"><?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?></div>
                    <?php if ($defaultStatus === 'excused' || $stats['absent'] > 0 || $stats['late'] > 0): ?>
                    <div class="text-xs att-past">
                        <?= $defaultStatus === 'excused' ? 'Mazeretli kayıtlı · ' : '' ?><?= (int) $stats['absent'] ?> devamsız · <?= (int) $stats['late'] ?> geç
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="att-controls" role="radiogroup" aria-label="<?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?>">
                <?php foreach ($statDef as $sv => $sl): ?>
                <label class="att-status-opt" data-value="<?= $sv ?>">
                    <input type="radio" name="status[<?= $s['id'] ?>]" value="<?= $sv ?>"
                           class="status-radio" data-student="<?= $s['id'] ?>"
                           <?= $defaultStatus === $sv ? 'checked' : '' ?>>
                    <span class="status-label"><?= $sl ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Kaydet: ekranın altında hep görünür -->
    <div class="att-savebar">
        <span class="att-savebar-count" id="saveCount" aria-live="polite"></span>
        <button type="submit" class="btn btn-primary" id="saveBtn" <?= empty($students) ? 'disabled' : '' ?>>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
            <?= $alreadySaved ? 'Yoklamayı Güncelle' : 'Yoklamayı Kaydet' ?>
        </button>
    </div>
</form>

<style>
/* Kart ve seçili düğme, seçilen duruma göre renk alır */
.att-list { display: flex; flex-direction: column; gap: .5rem; }
.student-row {
    --att-bg: var(--card-bg); --att-bd: var(--border); --att-fg: var(--text-primary);
    display: flex; align-items: center; justify-content: space-between; gap: .625rem .875rem;
    padding: .625rem 1rem; border-radius: var(--r-md);
    background: var(--att-bg); border: 1px solid var(--att-bd); border-left: 5px solid var(--att-fg);
    transition: background .15s ease, border-color .15s ease;
}
.student-row[data-status="present"] { --att-bg: var(--t-green-bg); --att-bd: var(--t-green-bd); --att-fg: var(--t-green-fg); }
.student-row[data-status="late"]    { --att-bg: var(--t-amber-bg); --att-bd: var(--t-amber-bd); --att-fg: var(--t-amber-fg); }
.student-row[data-status="absent"]  { --att-bg: var(--t-red-bg);   --att-bd: var(--t-red-bd);   --att-fg: var(--t-red-fg); }
.student-row[data-status="excused"] { --att-bg: var(--t-blue-bg);  --att-bd: var(--t-blue-bd);  --att-fg: var(--t-blue-fg); }
.att-student-info { gap: .625rem; flex: 1 1 200px; min-width: 0; }
.att-past { color: var(--text-secondary); }
.att-controls { display: grid; grid-template-columns: repeat(3, 104px); gap: .375rem; }
.att-status-opt { position: relative; display: flex; margin: 0; cursor: pointer; }
.att-status-opt .status-radio { position: absolute; inset: 0; opacity: 0; margin: 0; cursor: pointer; }
.att-controls .status-label {
    flex: 1; min-height: 44px; padding: .375rem .5rem; border-radius: 10px;
    display: inline-flex; align-items: center; justify-content: center;
    background: var(--card-bg); border: 1px solid var(--border); color: var(--text-secondary);
    font-size: .875rem; font-weight: 600; user-select: none;
}
.status-radio:checked + .status-label { background: var(--att-fg); border-color: var(--att-fg); color: var(--card-bg); }
.status-radio:focus-visible + .status-label { outline: 3px solid var(--border-focus); outline-offset: 2px; }
.att-savebar {
    position: sticky; bottom: 0; z-index: 20; margin-top: .75rem; padding: .625rem .875rem;
    display: flex; align-items: center; justify-content: space-between; gap: .75rem;
    background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--r-md);
    box-shadow: 0 -6px 18px rgba(15, 23, 42, .10);
}
.att-savebar-count { font-size: .8125rem; color: var(--text-secondary); min-width: 0; }
.att-savebar .btn { min-height: 44px; flex-shrink: 0; }
/* Yüzen alt menünün üstünde durur */
@media (max-width: 1023px) {
    .att-savebar { bottom: calc(var(--bn-height) + max(10px, env(safe-area-inset-bottom, 0px)) + 8px); }
}
@media (max-width: 640px) {
    .student-row { flex-direction: column; align-items: stretch; padding: .625rem .75rem; }
    .att-student-info { flex: none; }
    .att-controls { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
</style>

<script>
document.querySelectorAll('.status-radio').forEach(radio => {
    radio.addEventListener('change', function() {
        this.closest('.student-row').dataset.status = this.value;
        updateCounter();
    });
});

function setAll(status) {
    document.querySelectorAll(`.status-radio[value="${status}"]`).forEach(r => {
        r.checked = true;
        r.closest('.student-row').dataset.status = status;
    });
    updateCounter();
}

// v75: sonraki dersin yoklamasını forma doldurur; kaydı öğretmen kontrol edip yapar
document.getElementById('copyNextBtn')?.addEventListener('click', function() {
    for (const [sid, status] of Object.entries(JSON.parse(this.dataset.rows))) {
        const radio = document.querySelector(`.status-radio[data-student="${sid}"][value="${status}"]`);
        if (!radio) continue;
        radio.checked = true;
        radio.dispatchEvent(new Event('change'));
    }
    document.getElementById('copyInfo').textContent = 'Yoklama dolduruldu. Kontrol edin, gerekirse değiştirin ve kaydedin.';
});

function updateCounter() {
    const n = v => document.querySelectorAll(`.status-radio[value="${v}"]:checked`).length;
    document.getElementById('saveCount').textContent =
        `${n('present')}\u00a0katıldı · ${n('late')}\u00a0geç · ${n('absent')}\u00a0gelmedi`;
}

document.getElementById('attendanceForm').addEventListener('submit', function() {
    document.getElementById('saveBtn').disabled = true;
    document.getElementById('saveBtn').innerHTML =
        '<span class="spinner"></span> Kaydediliyor...';
});

// Geri tuşuyla dönülünce tarayıcı seçimleri korur: kart renkleri seçimle eşlensin
document.querySelectorAll('.status-radio:checked').forEach(r => { r.closest('.student-row').dataset.status = r.value; });
updateCounter();
</script>
