<?php /* Yoklama Alma Formu */ ?>
<?php
$totalStudents = count($students);
$savedPresent  = count(array_filter($students, fn($s) => $s['saved_status'] === 'present'));
$savedAbsent   = count(array_filter($students, fn($s) => $s['saved_status'] === 'absent'));
?>

<!-- Başlık Kartı -->
<div class="card mb-4" style="background:linear-gradient(135deg,#1e40af,#0891b2);border:none;color:#fff">
    <div class="card-body d-flex align-center justify-between" style="flex-wrap:wrap;gap:.75rem">
        <div class="d-flex align-center" style="gap:1rem">
            <div style="width:4px;height:52px;background:<?= htmlspecialchars($schedule['color_hex'] ?? '#fff') ?>;border-radius:2px;opacity:.8"></div>
            <div>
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

<!-- Hızlı Sayım Özeti -->
<?php if ($alreadySaved): ?>
<div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1rem">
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

    <!-- Ders Konusu -->
    <div class="card mb-4">
        <div class="card-header"><h2 class="card-title">Ders Bilgisi</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Ders Konusu</label>
                    <input type="text" name="topic" class="form-control"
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
        <div class="list-item student-row" style="padding:.875rem 1.25rem;border-bottom:1px solid var(--border-color)">
            <!-- Avatar + Ad -->
            <div class="d-flex align-center" style="gap:.625rem;flex:1;min-width:0">
                <?php if ($s['photo_path']): ?>
                    <img src="<?= $base ?>/<?= htmlspecialchars(ltrim($s['photo_path'], '/')) ?>"
                         style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0" alt="">
                <?php else: ?>
                    <div class="avatar avatar-sm avatar-blue" style="flex-shrink:0">
                        <?= strtoupper(mb_substr($s['first_name'],0,1)) ?>
                    </div>
                <?php endif; ?>
                <div style="min-width:0">
                    <div class="fw-600 text-sm"><?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?></div>
                    <?php if ($stats['absent'] > 0 || $stats['late'] > 0): ?>
                    <div class="text-xs" style="color:var(--warning)">
                        <?= $stats['absent'] ?> devamsız · <?= $stats['late'] ?> geç
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Durum Butonları -->
            <div class="d-flex align-center" style="gap:.375rem;flex-shrink:0">
                <?php
                $statDef = [
                    'present' => ['Katıldı','green'],
                    'absent'  => ['Gelmedi','red'],
                    'late'    => ['Geç','amber'],
                    'excused' => ['Mazeretli','blue'],
                ];
                foreach ($statDef as $sv => [$sl, $sc]):
                ?>
                <label style="cursor:pointer">
                    <input type="radio" name="status[<?= $s['id'] ?>]" value="<?= $sv ?>"
                           class="status-radio" data-student="<?= $s['id'] ?>"
                           <?= $defaultStatus === $sv ? 'checked' : '' ?>
                           style="position:absolute;opacity:0;width:0">
                    <span class="badge badge-<?= $sc ?> no-dot status-label"
                          data-value="<?= $sv ?>"
                          style="cursor:pointer;opacity:<?= $defaultStatus === $sv ? '1' : '.3' ?>;transition:opacity .1s">
                        <?= $sl ?>
                    </span>
                </label>
                <?php endforeach; ?>

                <!-- Geç dakikası (sadece 'late' seçilince görünür) -->
                <input type="number" name="late_minutes[<?= $s['id'] ?>]"
                       class="form-control late-input"
                       data-student="<?= $s['id'] ?>"
                       placeholder="dk" min="1" max="90"
                       value="<?= (int)($s['late_minutes'] ?? 0) ?: '' ?>"
                       style="width:52px;display:<?= $defaultStatus === 'late' ? 'block' : 'none' ?>">

                <!-- Not alanı (her zaman küçük) -->
                <input type="text" name="student_note[<?= $s['id'] ?>]"
                       class="form-control" placeholder="Not..."
                       value="<?= htmlspecialchars($s['saved_note'] ?? '') ?>"
                       style="width:120px;display:<?= $defaultStatus === 'absent' || $defaultStatus === 'excused' ? 'block' : 'none' ?>"
                       data-note-for="<?= $s['id'] ?>">
            </div>
        </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Kaydet -->
    <div class="d-flex justify-between align-center">
        <a href="<?= $base ?>/panel/yoklama" class="btn btn-secondary">İptal</a>
        <button type="submit" class="btn btn-primary" id="saveBtn" <?= empty($students) ? 'disabled' : '' ?>>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
            <?= $alreadySaved ? 'Yoklamayı Güncelle' : 'Yoklamayı Kaydet' ?>
            <span id="saveCount" class="text-xs" style="opacity:.8;margin-left:.25rem"></span>
        </button>
    </div>
</form>

<script>
// Durum butonları görsel güncelleme
document.querySelectorAll('.status-radio').forEach(radio => {
    radio.addEventListener('change', function() {
        const sid     = this.dataset.student;
        const val     = this.value;
        const row     = this.closest('.student-row');

        // Badge opaklığı
        row.querySelectorAll('.status-label').forEach(lbl => {
            lbl.style.opacity = lbl.dataset.value === val ? '1' : '.3';
        });

        // Geç dakikası
        const lateInput = row.querySelector('.late-input');
        if (lateInput) {
            lateInput.style.display = val === 'late' ? 'block' : 'none';
        }

        // Not alanı (devamsız/mazeretli)
        const noteInput = row.querySelector('[data-note-for]');
        if (noteInput) {
            noteInput.style.display = (val === 'absent' || val === 'excused') ? 'block' : 'none';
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

function updateCounter() {
    const absent  = document.querySelectorAll('.status-radio[value="absent"]:checked').length;
    const present = document.querySelectorAll('.status-radio[value="present"]:checked').length;
    document.getElementById('saveCount').textContent =
        `(${present} katıldı, ${absent} gelmedi)`;
}

document.getElementById('attendanceForm').addEventListener('submit', function() {
    document.getElementById('saveBtn').disabled = true;
    document.getElementById('saveBtn').innerHTML =
        '<span class="spinner"></span> Kaydediliyor...';
});

updateCounter();
</script>
