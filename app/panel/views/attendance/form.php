<?php /* Yoklama Alma Formu */ ?>
<?php
$totalStudents = count($students);
$savedPresent  = count(array_filter($students, fn($s) => $s['saved_status'] === 'present'));
$savedAbsent   = count(array_filter($students, fn($s) => $s['saved_status'] === 'absent'));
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

<!-- Hızlı Sayım Özeti -->
<?php if ($alreadySaved): ?>
<div class="stats-grid stats-grid-4" style="margin-bottom:1rem">
    <?php
    $statusCounts = ['present'=>0,'absent'=>0,'late'=>0,'excused'=>0];
    foreach ($students as $s) {
        if (isset($statusCounts[$s['saved_status']])) {
            $statusCounts[$s['saved_status']]++;
        }
    }
    ?>
    <div class="stat-card green"><div class="stat-card-label">Katıldı</div><div class="stat-card-value"><?= $statusCounts['present'] ?></div></div>
    <div class="stat-card red"><div class="stat-card-label">Gelmedi</div><div class="stat-card-value"><?= $statusCounts['absent'] ?></div></div>
    <div class="stat-card amber"><div class="stat-card-label">Geç Geldi</div><div class="stat-card-value"><?= $statusCounts['late'] ?></div></div>
    <div class="stat-card blue"><div class="stat-card-label">Mazeretli</div><div class="stat-card-value"><?= $statusCounts['excused'] ?></div></div>
</div>
<?php endif; ?>

<form method="POST" action="<?= $base ?>/panel/yoklama/kaydet" id="attendanceForm">
    <?= CSRF::field() ?>
    <input type="hidden" name="schedule_id"   value="<?= $schedule['id'] ?>">
    <input type="hidden" name="session_date"  value="<?= htmlspecialchars($date) ?>">
    <input type="hidden" name="session_version" value="<?= htmlspecialchars($sessionVersion ?? '') ?>">

    <!-- Ders Konusu -->
    <div class="card mb-4">
        <div class="card-header"><h2 class="card-title">Ders Bilgisi</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Ders Konusu</label>
                    <input type="text" name="topic" class="form-control" maxlength="255"
                           value="<?= htmlspecialchars($session['topic'] ?? '') ?>"
                           placeholder="Bu derste işlenen konu...">
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Notlar</label>
                    <textarea name="notes" class="form-control" rows="2"
                              placeholder="Öğretmen notu..."><?= htmlspecialchars($session['notes'] ?? '') ?></textarea>
                </div>
            </div>
        </div>
    </div>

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
    <div class="card mb-4">
        <?php if (empty($students)): ?>
            <div class="empty-state"><p>Bu sınıfa kayıtlı öğrenci yok.</p></div>
        <?php else: foreach ($students as $idx => $s):
            $defaultStatus = $s['saved_status'] ?? 'present';
            $stats         = $statsMap[$s['id']] ?? ['absent'=>0,'late'=>0,'present'=>0];
        ?>
        <div class="list-item student-row">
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
                    <?php if ($stats['absent'] > 0 || $stats['late'] > 0): ?>
                    <div class="text-xs" style="color:var(--warning)">
                        <?= $stats['absent'] ?> devamsız · <?= $stats['late'] ?> geç
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Durum Butonları -->
            <div class="att-controls">
                <?php
                $statDef = [
                    'present' => ['Katıldı','green'],
                    'absent'  => ['Gelmedi','red'],
                    'late'    => ['Geç','amber'],
                    'excused' => ['Mazeretli','blue'],
                ];
                foreach ($statDef as $sv => [$sl, $sc]):
                ?>
                <label class="att-status-opt">
                    <input type="radio" name="status[<?= $s['id'] ?>]" value="<?= $sv ?>"
                           class="status-radio" data-student="<?= $s['id'] ?>"
                           <?= $defaultStatus === $sv ? 'checked' : '' ?>>
                    <span class="badge badge-<?= $sc ?> no-dot status-label"
                          data-value="<?= $sv ?>"
                          style="opacity:<?= $defaultStatus === $sv ? '1' : '.35' ?>">
                        <?= $sl ?>
                    </span>
                </label>
                <?php endforeach; ?>

                <!-- Geç dakikası (sadece 'late' seçilince görünür) -->
                <input type="number" name="late_minutes[<?= $s['id'] ?>]"
                       class="form-control late-input"
                       data-student="<?= $s['id'] ?>"
                       placeholder="dk" min="1" max="<?= AttendanceController::MAX_LATE_MINUTES ?>"
                       <?= $defaultStatus === 'late' ? '' : 'disabled' ?>
                       value="<?= (int)($s['late_minutes'] ?? 0) ?: '' ?>"
                       style="display:<?= $defaultStatus === 'late' ? 'block' : 'none' ?>">

                <!-- Not alanı -->
                <input type="text" name="student_note[<?= $s['id'] ?>]"
                       class="form-control att-note-input" maxlength="500" placeholder="Not (veli görür)" title="Bu notu veli ve öğrenci de görür"
                       value="<?= htmlspecialchars($s['saved_note'] ?? '') ?>"
                       style="display:<?= $defaultStatus !== 'present' ? 'block' : 'none' ?>"
                       data-note-for="<?= $s['id'] ?>">
            </div>
        </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Veli SMS Onay Kutusu -->
    <div class="card mb-3" style="padding:.875rem 1.25rem">
        <label class="d-flex align-center" style="gap:.625rem;cursor:pointer;margin:0">
            <input type="checkbox" name="send_parent_sms" value="1" <?= !empty($autoSmsDefault) ? 'checked' : '' ?>
                   style="width:18px;height:18px;accent-color:var(--primary);flex-shrink:0">
            <span>
                <span class="fw-600 text-sm">Devamsız / geç kalan öğrencilerin öncelikli velilerine SMS gönder</span>
                <span class="text-xs text-muted" style="display:block;margin-top:.125rem">
                    Aynı ders için aynı SMS ikinci kez gitmez. Uygulama içi veli bildirimi kutudan bağımsız, durum değiştiğinde gider.
                </span>
            </span>
        </label>
    </div>

    <!-- Kaydet -->
    <div class="d-flex justify-between align-center" style="flex-wrap:wrap;gap:.75rem">
        <a href="<?= $base ?>/panel/yoklama" class="btn btn-secondary">İptal</a>
        <button type="submit" class="btn btn-primary" id="saveBtn" <?= empty($students) ? 'disabled' : '' ?>>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
            <?= $alreadySaved ? 'Yoklamayı Güncelle' : 'Yoklamayı Kaydet' ?>
            <span id="saveCount" class="text-xs" style="opacity:.8;margin-left:.25rem"></span>
        </button>
    </div>
</form>

<style>
.student-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: .625rem .875rem;
    padding: .875rem 1.25rem;
    border-bottom: 1px solid var(--border);
}
.student-row:last-child { border-bottom: none; }
.att-student-info {
    gap: .625rem;
    flex: 1 1 200px;
    min-width: 0;
}
.att-controls {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .375rem;
    max-width: 100%;
}
.att-status-opt {
    position: relative;
    display: inline-flex;
    cursor: pointer;
    margin: 0;
}
.att-status-opt .status-radio {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
    pointer-events: none;
}
.att-controls .status-label {
    min-height: 38px;
    padding: .375rem .75rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: .8125rem;
    cursor: pointer;
    user-select: none;
    transition: opacity .12s ease;
}
.att-controls .late-input {
    width: 76px;
    min-height: 38px;
    padding: .375rem .5rem;
    font-size: .875rem;
}
.att-controls .att-note-input {
    width: 150px;
    min-height: 38px;
    padding: .375rem .625rem;
    font-size: .875rem;
}
@media (max-width: 768px) {
    .student-row {
        padding: .875rem 1rem;
    }
    .att-student-info {
        flex: 1 1 100%;
    }
    .att-controls {
        flex: 1 1 100%;
        width: 100%;
    }
    .att-controls .att-note-input {
        flex: 1 1 140px;
        width: auto;
        max-width: 100%;
    }
}
</style>

<script>
// Durum butonları görsel güncelleme
document.querySelectorAll('.status-radio').forEach(radio => {
    radio.addEventListener('change', function() {
        const sid     = this.dataset.student;
        const val     = this.value;
        const row     = this.closest('.student-row');

        // Badge opaklığı
        row.querySelectorAll('.status-label').forEach(lbl => {
            lbl.style.opacity = lbl.dataset.value === val ? '1' : '.35';
        });

        // Geç dakikası
        const lateInput = row.querySelector('.late-input');
        if (lateInput) {
            lateInput.style.display = val === 'late' ? 'block' : 'none';
            lateInput.disabled = val !== 'late'; // gizli kutudaki değer tarayıcı denetimine takılıp kaydı engellemesin
        }

        // Not alanı (katıldı dışındaki durumlar)
        const noteInput = row.querySelector('[data-note-for]');
        if (noteInput) {
            noteInput.style.display = val !== 'present' ? 'block' : 'none';
        }

        updateCounter();
    });
});

function setAll(status) {
    document.querySelectorAll(`.status-radio[value="${status}"]`).forEach(r => {
        r.checked = true;
        r.dispatchEvent(new Event('change'));
    });
}

// v75: sonraki dersin yoklamasını forma doldurur; kaydı öğretmen kontrol edip yapar
document.getElementById('copyNextBtn')?.addEventListener('click', function() {
    for (const [sid, r] of Object.entries(JSON.parse(this.dataset.rows))) {
        const radio = document.querySelector(`.status-radio[data-student="${sid}"][value="${r.status}"]`);
        if (!radio) continue;
        const row = radio.closest('.student-row');
        row.querySelector('.late-input').value = r.late || '';
        row.querySelector('.att-note-input').value = r.note;
        radio.checked = true;
        radio.dispatchEvent(new Event('change'));
    }
    document.getElementById('copyInfo').textContent = 'Yoklama dolduruldu. Kontrol edin, gerekirse değiştirin ve kaydedin.';
});

function updateCounter() {
    const absent  = document.querySelectorAll('.status-radio[value="absent"]:checked').length;
    const present = document.querySelectorAll('.status-radio[value="present"]:checked').length;
    const late    = document.querySelectorAll('.status-radio[value="late"]:checked').length;
    const excused = document.querySelectorAll('.status-radio[value="excused"]:checked').length;
    document.getElementById('saveCount').textContent =
        `(${present} katıldı, ${absent} gelmedi${late ? `, ${late} geç` : ''}${excused ? `, ${excused} mazeretli` : ''})`;
}

document.getElementById('attendanceForm').addEventListener('submit', function() {
    document.getElementById('saveBtn').disabled = true;
    document.getElementById('saveBtn').innerHTML =
        '<span class="spinner"></span> Kaydediliyor...';
});

updateCounter();
</script>
