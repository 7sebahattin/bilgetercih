<?php /* Ders Programı */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Ders Programı</h1>
        <?php if ($classId): ?>
        <?php foreach ($classes as $cl): if ((int)$cl['id'] === $classId): ?>
        <div class="text-sm text-muted"><?= htmlspecialchars($cl['name']) ?> · <?= htmlspecialchars($academicYear) ?></div>
        <?php endif; endforeach; ?>
        <?php endif; ?>
    </div>
    <?php if ($canManage && $classId): ?>
    <button type="button" class="btn btn-primary btn-sm" onclick="openAddModal()">+ Ders Ekle</button>
    <?php endif; ?>
</div>

<?php if ($conflicts > 0): ?>
<div class="alert alert-error mb-4" style="background:#fef2f2;border:1px solid #fca5a5;border-radius:.5rem;padding:.75rem 1rem;color:#991b1b;font-size:.875rem">
    ⚠️ <strong><?= $conflicts ?> çakışma</strong> tespit edildi. Lütfen ders programını kontrol edin.
</div>
<?php endif; ?>

<!-- Filtreler -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/program" class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="min-width:180px;margin:0">
                <label class="form-label" style="font-size:.75rem">Sınıf</label>
                <select name="sinif" class="form-control">
                    <option value="">— Sınıf Seçin —</option>
                    <?php foreach ($classes as $cl): ?>
                    <option value="<?= $cl['id'] ?>" <?= $classId===(int)$cl['id']?'selected':'' ?>>
                        <?= htmlspecialchars($cl['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!Auth::hasRole(['ogretmen']) || Auth::hasRole(['admin','yonetici'])): ?>
            <div class="form-group" style="min-width:180px;margin:0">
                <label class="form-label" style="font-size:.75rem">Öğretmen</label>
                <select name="ogretmen" class="form-control">
                    <option value="">— Öğretmen —</option>
                    <?php foreach ($teachers as $t): ?>
                    <option value="<?= $t['id'] ?>" <?= $teacherId===(int)$t['id']?'selected':'' ?>>
                        <?= htmlspecialchars($t['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="form-group" style="min-width:120px;margin:0">
                <label class="form-label" style="font-size:.75rem">Akademik Yıl</label>
                <input type="text" name="yil" class="form-control" value="<?= htmlspecialchars($academicYear) ?>" placeholder="2025-2026" style="width:110px">
            </div>
            <div style="margin:0">
                <button type="submit" class="btn btn-primary btn-sm">Göster</button>
            </div>
        </form>
    </div>
</div>

<?php if (!$classId && !$teacherId): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <h3>Sınıf veya öğretmen seçin</h3>
        <p>Program görüntülemek için yukarıdan bir sınıf ya da öğretmen seçin.</p>
    </div>
</div>

<?php else: ?>

<!-- Haftalık Program Tablosu -->
<?php
// Tüm saatleri topla → sıralı time slot listesi
$allSlots = [];
foreach ($schedule as $daySlots) {
    foreach ($daySlots as $s) {
        $slot = substr($s['time_start'], 0, 5) . '–' . substr($s['time_end'], 0, 5);
        $allSlots[$slot] = [$s['time_start'], $s['time_end']];
    }
}
ksort($allSlots);

// Aktif günleri belirle (en az 1 ders olan günler + Pazartesi–Cuma varsayılan)
$activeDays = range(1, 6); // Pazartesi–Cumartesi varsayılan
?>

<div class="card" style="overflow-x:auto">
    <table class="schedule-table" style="width:100%;border-collapse:collapse;min-width:700px">
        <thead>
            <tr>
                <th style="width:90px;padding:.625rem .75rem;background:var(--surface-2,#f8fafc);border-bottom:2px solid var(--border);font-size:.75rem;text-align:left;color:var(--text-muted)">Saat</th>
                <?php foreach ($activeDays as $d): ?>
                <th style="padding:.625rem .75rem;background:var(--surface-2,#f8fafc);border-bottom:2px solid var(--border);font-size:.8125rem;font-weight:600;text-align:center;
                    <?= $d === (int)date('N') ? 'color:var(--primary)' : '' ?>">
                    <?= $dayNames[$d] ?>
                    <?php if ($d === (int)date('N')): ?><div style="font-size:.65rem;color:var(--primary);font-weight:400">Bugün</div><?php endif; ?>
                </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($allSlots)): ?>
            <tr>
                <td colspan="<?= count($activeDays)+1 ?>" style="text-align:center;padding:2rem;color:var(--text-muted)">
                    Bu <?= $classId ? 'sınıfın' : 'öğretmenin' ?> programında henüz ders yok.
                </td>
            </tr>
        <?php else: ?>
        <?php foreach ($allSlots as $slotKey => [$tStart, $tEnd]): ?>
            <tr style="border-bottom:1px solid var(--border)">
                <td style="padding:.5rem .75rem;font-size:.75rem;font-weight:600;color:var(--text-muted);white-space:nowrap;vertical-align:top">
                    <?= substr($tStart,0,5) ?>
                    <div style="font-size:.65rem"><?= substr($tEnd,0,5) ?></div>
                </td>
                <?php foreach ($activeDays as $d): ?>
                <td style="padding:.375rem .5rem;vertical-align:top;border-left:1px solid var(--border)">
                    <?php
                    $found = false;
                    if (isset($schedule[$d])) {
                        foreach ($schedule[$d] as $s) {
                            if ($s['time_start'] === $tStart && $s['time_end'] === $tEnd):
                                $found = true;
                                $bg = $s['color_hex'] ?? '#0d6efd';
                                // Rengi açık tona çevir (hex → rgba)
                    ?>
                    <div class="schedule-cell" style="
                        background:<?= htmlspecialchars($bg) ?>18;
                        border-left:3px solid <?= htmlspecialchars($bg) ?>;
                        border-radius:.375rem;
                        padding:.375rem .5rem;
                        font-size:.75rem;
                        position:relative
                    ">
                        <div style="font-weight:700;color:<?= htmlspecialchars($bg) ?>">
                            <?= htmlspecialchars($s['course_name']) ?>
                        </div>
                        <?php if (!$classId && $s['class_name']): ?>
                        <div style="color:var(--text-muted);font-size:.65rem"><?= htmlspecialchars($s['class_name']) ?></div>
                        <?php endif; ?>
                        <?php if (!$teacherId): ?>
                        <div style="color:var(--text-muted);font-size:.65rem"><?= htmlspecialchars($s['teacher_name']) ?></div>
                        <?php endif; ?>
                        <?php if ($s['classroom']): ?>
                        <div style="color:var(--text-muted);font-size:.65rem">🚪 <?= htmlspecialchars($s['classroom']) ?></div>
                        <?php endif; ?>
                        <?php if ($canManage): ?>
                        <form method="POST" action="<?= $base ?>/panel/program/<?= $s['id'] ?>/sil" style="display:inline;position:absolute;top:2px;right:2px" onsubmit="return confirm('Bu dersi programdan çıkarmak istediğinize emin misiniz?')">
                            <?= CSRF::field() ?>
                            <button type="submit" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:.7rem;padding:2px;line-height:1" title="Dersi kaldır">✕</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <?php
                            endif;
                        }
                    }
                    if (!$found): ?>
                    <div style="min-height:52px"></div>
                    <?php endif; ?>
                </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Ders listesi (tablo görünümü — alternatif / mobil dostu) -->
<?php if (!empty($schedule)): ?>
<div class="card mt-4">
    <div class="card-header"><h3 class="card-title">Ders Listesi</h3></div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Gün</th>
                    <th>Saat</th>
                    <th>Ders</th>
                    <?php if (!$teacherId): ?><th>Öğretmen</th><?php endif; ?>
                    <?php if (!$classId): ?><th>Sınıf</th><?php endif; ?>
                    <th>Derslik</th>
                    <?php if ($canManage): ?><th></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php
            foreach ($dayNames as $d => $dName) {
                if (!isset($schedule[$d])) continue;
                foreach ($schedule[$d] as $s):
                    $bg = $s['color_hex'] ?? '#0d6efd';
            ?>
            <tr>
                <td style="font-weight:600"><?= $dName ?></td>
                <td class="text-sm nowrap"><?= substr($s['time_start'],0,5) ?> – <?= substr($s['time_end'],0,5) ?></td>
                <td>
                    <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= htmlspecialchars($bg) ?>;margin-right:.375rem;vertical-align:middle"></span>
                    <?= htmlspecialchars($s['course_name']) ?>
                </td>
                <?php if (!$teacherId): ?>
                <td class="text-sm text-muted"><?= htmlspecialchars($s['teacher_name']) ?></td>
                <?php endif; ?>
                <?php if (!$classId): ?>
                <td class="text-sm text-muted"><?= htmlspecialchars($s['class_name']) ?></td>
                <?php endif; ?>
                <td class="text-sm text-muted"><?= htmlspecialchars($s['classroom'] ?? '—') ?></td>
                <?php if ($canManage): ?>
                <td>
                    <form method="POST" action="<?= $base ?>/panel/program/<?= $s['id'] ?>/sil"
                          onsubmit="return confirm('Bu dersi programdan çıkarmak istiyor musunuz?')">
                        <?= CSRF::field() ?>
                        <button type="submit" class="btn btn-secondary btn-sm" style="color:#ef4444">Kaldır</button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; } ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php endif; // end classId/teacherId check ?>


<!-- Ders Ekle Modal -->
<?php if ($canManage && $classId): ?>
<div id="addModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Ders Ekle</h3>
            <button type="button" class="modal-close" onclick="closeAddModal()">✕</button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/program/kaydet" id="addForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="class_id"     value="<?= $classId ?>">
            <input type="hidden" name="academic_year" value="<?= htmlspecialchars($academicYear) ?>">

            <div class="modal-body">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Ders <span class="req">*</span></label>
                        <select name="course_id" class="form-control" required>
                            <option value="">— Ders Seçin —</option>
                            <?php foreach ($courses as $co): ?>
                            <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Öğretmen <span class="req">*</span></label>
                        <select name="teacher_id" class="form-control" required>
                            <option value="">— Öğretmen Seçin —</option>
                            <?php foreach ($teachers as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Gün <span class="req">*</span></label>
                        <select name="day_of_week" class="form-control" required>
                            <?php foreach ($dayNames as $dv => $dl): ?>
                            <option value="<?= $dv ?>"><?= $dl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Derslik</label>
                        <input type="text" name="classroom" class="form-control" placeholder="Örn: A-101" maxlength="50">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Başlangıç <span class="req">*</span></label>
                        <input type="time" name="time_start" class="form-control" required value="09:00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Bitiş <span class="req">*</span></label>
                        <input type="time" name="time_end" class="form-control" required value="10:30">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeAddModal()">İptal</button>
                <button type="submit" class="btn btn-primary" id="addSubmitBtn">Ekle</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal()  { document.getElementById('addModal').style.display='flex'; }
function closeAddModal() { document.getElementById('addModal').style.display='none'; }
document.getElementById('addForm').addEventListener('submit', () => {
    const btn = document.getElementById('addSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Ekleniyor...';
});
</script>
<?php endif; ?>
