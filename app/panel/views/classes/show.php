<?php /* Şube Detayı */ ?>

<?php
$canClassUpdate   = Auth::roleGate(['admin', 'yonetici']) && Auth::can('classes_update');
$canScheduleAdd   = empty($dpLocked) && Auth::roleGate(['admin', 'yonetici']) && Auth::can('schedule_create');
$canScheduleDel   = empty($dpLocked) && Auth::roleGate(['admin', 'yonetici']) && Auth::can('schedule_delete');
?>

<!-- Başlık -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <div class="text-sm text-muted mb-1">
            <a href="<?= $base ?>/panel/siniflar" style="color:var(--text-muted)">Şubeler</a>
            <span style="margin:0 .375rem">/</span>
            <?= htmlspecialchars($class['name']) ?>
        </div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= htmlspecialchars($class['name']) ?></h1>
    </div>
    <div class="d-flex" style="gap:.625rem">
        <?php if ($canClassUpdate): ?>
        <button class="btn btn-secondary" data-modal-open="classSettingsModal" title="Şube Ayarları">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="3"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
            </svg>
            Ayarlar
        </button>
        <?php endif; ?>
        <?php if ($canScheduleAdd): ?>
        <button class="btn btn-secondary" data-modal-open="addScheduleModal">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            Ders Ekle
        </button>
        <?php endif; ?>
        <?php if ($canClassUpdate): ?>
        <button class="btn btn-primary" data-modal-open="enrollModal">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Öğrenci Ekle
        </button>
        <?php endif; ?>
    </div>
</div>

<div style="display:grid;gap:1rem">

    <!-- Öğrenci Listesi -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Öğrenciler</h2>
            <span class="badge badge-blue no-dot"><?= count($students) ?> öğrenci</span>
        </div>
        <?php if (empty($students)): ?>
            <div class="empty-state">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                <h3>Bu şubeye henüz öğrenci atanmamış</h3>
                <p>Sağ üstteki "Öğrenci Ekle" butonuyla öğrenci atayabilirsiniz.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Ad Soyad</th>
                        <th>Öğrenci No</th>
                        <th>Telefon</th>
                        <th>Okul Sınıfı / Şubesi</th>
                        <th>Kayıt Tarihi</th>
                        <th style="width:80px"></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-center" style="gap:.5rem">
                                <div class="avatar avatar-sm avatar-blue">
                                    <?= strtoupper(mb_substr($s['first_name'], 0, 1)) ?>
                                </div>
                                <strong>
                                    <a href="<?= $base ?>/panel/ogrenci/<?= $s['id'] ?>" style="color:inherit">
                                        <?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?>
                                    </a>
                                </strong>
                            </div>
                        </td>
                        <td class="text-muted text-sm"><?= htmlspecialchars($s['student_number'] ?? '—') ?></td>
                        <td class="text-muted text-sm"><?= htmlspecialchars(($s['phone'] ?? '') !== '' ? Phone::display($s['phone']) : '—') ?></td>
                        <td class="text-muted"><?= htmlspecialchars($s['school_grade'] ?? '—') ?></td>
                        <td class="text-muted nowrap text-sm"><?= date('d.m.Y', strtotime($s['enrolled_at'])) ?></td>
                        <td>
                            <div class="d-flex" style="gap:.375rem">
                                <a href="<?= $base ?>/panel/ogrenci/<?= $s['id'] ?>" class="btn btn-secondary btn-sm" title="Profil">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/></svg>
                                </a>
                                <?php if ($canClassUpdate): ?>
                                <form method="POST" action="<?= $base ?>/panel/sinif/<?= $class['id'] ?>/ogrenci/<?= $s['id'] ?>/cikar"
                                      onsubmit="return confirm('<?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?> adlı öğrenciyi şubeden çıkarmak istiyor musunuz?')">
                                    <?= CSRF::field() ?>
                                    <button type="submit" class="btn btn-sm" style="background:var(--t-red-bg);color:#dc2626;border:1px solid var(--t-red-bd)" title="Şubeden Çıkar">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Ders Programı -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Ders Programı</h2>
            <span class="badge badge-gray no-dot"><?= count($schedule) ?> ders</span>
        </div>
        <?php if (empty($schedule)): ?>
            <div class="empty-state">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <h3>Ders programı tanımlanmamış</h3>
                <p>Sağ üstteki "Ders Ekle" butonuyla program oluşturun.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Gün</th>
                        <th>Ders</th>
                        <th>Öğretmen</th>
                        <th>Saat</th>
                        <th>Derslik</th>
                        <th style="width:60px"></th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $dayNames = [1=>'Pazartesi',2=>'Salı',3=>'Çarşamba',4=>'Perşembe',5=>'Cuma',6=>'Cumartesi',7=>'Pazar'];
                foreach ($schedule as $row): ?>
                    <tr>
                        <td class="fw-600"><?= $dayNames[(int)$row['day_of_week']] ?? $row['day_of_week'] ?></td>
                        <td>
                            <div class="d-flex align-center" style="gap:.5rem">
                                <?php if (!empty($row['color_hex'])): ?>
                                    <span style="width:4px;height:20px;background:<?= htmlspecialchars($row['color_hex']) ?>;border-radius:2px;display:inline-block;flex-shrink:0"></span>
                                <?php endif; ?>
                                <?= htmlspecialchars($row['course_name']) ?>
                            </div>
                        </td>
                        <td class="text-muted"><?= $row['t_first'] ? htmlspecialchars($row['t_first'] . ' ' . $row['t_last']) : '—' ?></td>
                        <td class="nowrap text-sm">
                            <span class="badge badge-blue no-dot">
                                <?= date('H:i', strtotime($row['time_start'])) ?>–<?= date('H:i', strtotime($row['time_end'])) ?>
                            </span>
                        </td>
                        <td class="text-muted"><?= htmlspecialchars($row['classroom'] ?? '—') ?></td>
                        <td>
                            <?php if ($canScheduleDel): ?>
                            <form method="POST" action="<?= $base ?>/panel/sinif/<?= $class['id'] ?>/program/<?= $row['id'] ?>/sil"
                                  onsubmit="return confirm('Bu dersi programdan kaldırmak istiyor musunuz?')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-sm" style="background:var(--t-red-bg);color:#dc2626;border:1px solid var(--t-red-bd)" title="Sil">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </form>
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

<!-- Modal: Öğrenci Ekle -->
<div id="enrollModal" class="modal-backdrop">
    <div class="modal" style="max-width:540px">
        <div class="modal-header">
            <h3 class="modal-title">Öğrenci Ekle</h3>
            <button class="modal-close" data-modal-close="enrollModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinif/<?= $class['id'] ?>/ogrenci-ekle">
            <?= CSRF::field() ?>
            <div class="modal-body">
                <?php if (empty($unassigned)): ?>
                    <div class="empty-state" style="padding:1.5rem 0">
                        <p class="text-muted">Eklenebilecek aktif öğrenci bulunmuyor.</p>
                    </div>
                <?php else: ?>
                    <!-- Arama kutusu -->
                    <div class="form-group mb-3">
                        <input type="text" id="enrollSearch" class="form-control" placeholder="Öğrenci ara..." oninput="filterEnroll(this.value)">
                    </div>
                    <div id="enrollList" style="max-height:320px;overflow-y:auto;border:1px solid var(--border);border-radius:8px">
                        <?php foreach ($unassigned as $u): ?>
                        <label style="display:flex;align-items:center;gap:.75rem;padding:.625rem 1rem;cursor:pointer;border-bottom:1px solid var(--border);transition:background .1s"
                               onmouseover="this.style.background='var(--content-bg)'" onmouseout="this.style.background=''"
                               data-name="<?= strtolower(htmlspecialchars($u['first_name'] . ' ' . $u['last_name'])) ?>">
                            <input type="checkbox" name="student_ids[]" value="<?= $u['id'] ?>" style="width:16px;height:16px;flex-shrink:0">
                            <div class="avatar avatar-sm avatar-blue" style="flex-shrink:0">
                                <?= strtoupper(mb_substr($u['first_name'], 0, 1)) ?>
                            </div>
                            <div>
                                <div class="fw-600"><?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?></div>
                                <?php if ($u['student_number']): ?>
                                    <div class="text-sm text-muted"><?= htmlspecialchars($u['student_number']) ?></div>
                                <?php endif; ?>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="text-sm text-muted mt-2">
                        <span id="enrollSelected">0</span> öğrenci seçildi
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="enrollModal">İptal</button>
                <?php if (!empty($unassigned)): ?>
                <button type="submit" class="btn btn-primary">Şubeye Ekle</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Ders Programına Ekle -->
<div id="addScheduleModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px">
        <div class="modal-header">
            <h3 class="modal-title">Programa Ders Ekle</h3>
            <button class="modal-close" data-modal-close="addScheduleModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinif/<?= $class['id'] ?>/program/ekle">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label required">Ders</label>
                    <select name="course_id" class="form-control" required>
                        <option value="">— Seçin —</option>
                        <?php foreach ($courses as $co): ?>
                        <option value="<?= $co['id'] ?>">
                            <?= htmlspecialchars($co['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label required">Öğretmen</label>
                    <select name="teacher_id" class="form-control" required>
                        <option value="">— Seçin —</option>
                        <?php foreach ($teachers as $t): ?>
                        <option value="<?= $t['id'] ?>">
                            <?= htmlspecialchars($t['first_name'] . ' ' . $t['last_name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="card-row">
                    <div class="form-group">
                        <label class="form-label required">Gün</label>
                        <select name="day_of_week" class="form-control" required>
                            <option value="">— Seçin —</option>
                            <option value="1">Pazartesi</option>
                            <option value="2">Salı</option>
                            <option value="3">Çarşamba</option>
                            <option value="4">Perşembe</option>
                            <option value="5">Cuma</option>
                            <option value="6">Cumartesi</option>
                            <option value="7">Pazar</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Derslik</label>
                        <input type="text" name="classroom" class="form-control" placeholder="ör: Salon A">
                    </div>
                </div>
                <div class="card-row">
                    <div class="form-group">
                        <label class="form-label required">Başlangıç</label>
                        <input type="time" name="time_start" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Bitiş</label>
                        <input type="time" name="time_end" class="form-control" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="addScheduleModal">İptal</button>
                <button type="submit" class="btn btn-primary">Ekle</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Şube Ayarları -->
<div id="classSettingsModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px">
        <div class="modal-header">
            <h3 class="modal-title">Şube Ayarları</h3>
            <button class="modal-close" data-modal-close="classSettingsModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinif/<?= $class['id'] ?>/ayarlar">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
                <div class="form-group">
                    <label class="form-label">Şube Adı <span class="req">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($class['name']) ?>" required autofocus>
                </div>
                <div class="form-group">
                    <label class="form-label">Kontenjan</label>
                    <input type="number" name="capacity" class="form-control" value="<?= (int)($class['capacity'] ?? 0) ?>" min="0" max="999" placeholder="0 = sınırsız">
                    <small class="text-muted" style="font-size:.75rem">0 girilirse kontenjan sınırı uygulanmaz.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="classSettingsModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
function filterEnroll(val) {
    val = val.toLowerCase();
    var labels = document.querySelectorAll('#enrollList label');
    labels.forEach(function(l) {
        l.style.display = l.dataset.name.includes(val) ? '' : 'none';
    });
}

(function() {
    var list = document.getElementById('enrollList');
    var counter = document.getElementById('enrollSelected');
    if (!list || !counter) return;
    list.addEventListener('change', function() {
        counter.textContent = list.querySelectorAll('input:checked').length;
    });
})();

// Modal aç/kapat
document.querySelectorAll('[data-modal-open]').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.getElementById(btn.dataset.modalOpen)?.classList.add('open');
    });
});
document.querySelectorAll('[data-modal-close]').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.getElementById(btn.dataset.modalClose)?.classList.remove('open');
    });
});
document.querySelectorAll('.modal-backdrop').forEach(function(backdrop) {
    backdrop.addEventListener('click', function(e) {
        if (e.target === backdrop) backdrop.classList.remove('open');
    });
});
</script>
