<?php /* Şube Detayı */ ?>

<?php
$canClassUpdate = Auth::roleGate(['admin', 'yonetici']) && Auth::can('classes_update');
$canScheduleAdd = empty($dpLocked) && Auth::roleGate(['admin', 'yonetici']) && Auth::can('schedule_create');
$canScheduleDel = empty($dpLocked) && Auth::roleGate(['admin', 'yonetici']) && Auth::can('schedule_delete');
$classGrade     = $classGrade ?? null;
$gradeReady     = !empty($gradeReady);
$grades         = $grades ?? ClassGrade::GRADES;
$otherClasses   = $otherClasses ?? [];
?>

<!-- Başlık -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <div class="text-sm text-muted mb-1">
            <a href="<?= $base ?>/panel/siniflar" style="color:var(--text-muted)">Şubeler</a>
            <span style="margin:0 .375rem">/</span>
            <?= htmlspecialchars($class['name']) ?>
        </div>
        <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
            <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= htmlspecialchars($class['name']) ?></h1>
            <?php if ($classGrade !== null): ?>
                <span class="badge badge-purple no-dot"><?= htmlspecialchars($classGrade) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex" style="gap:.625rem;flex-wrap:wrap">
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

    <!-- Ders Programı (üstte) -->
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
                                <button type="submit" class="btn btn-sm cs-btn-danger" title="Sil">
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

    <!-- Öğrenci Listesi (altta) -->
    <div class="card cs-card" id="classStudentsCard">
        <div class="card-header" style="flex-wrap:wrap;gap:.5rem">
            <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
                <h2 class="card-title">Öğrenciler</h2>
                <span class="badge badge-blue no-dot">
                    <?= count($students) ?><?= !empty($class['capacity']) ? ' / ' . (int) $class['capacity'] : '' ?> öğrenci
                </span>
                <?php if ($classGrade !== null): ?>
                    <span class="badge badge-purple no-dot"><?= htmlspecialchars($classGrade) ?></span>
                <?php endif; ?>
            </div>
            <?php if ($canClassUpdate && !empty($students)): ?>
            <button type="button" id="toggleStudentSelectBtn" class="btn btn-secondary btn-sm" aria-pressed="false">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 11 12 14 22 4"/>
                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                </svg>
                <span id="toggleStudentSelectLabel">Şube Değiştir / Sil</span>
            </button>
            <?php endif; ?>
        </div>

        <?php if (empty($students)): ?>
            <div class="empty-state">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                <h3>Bu şubeye henüz öğrenci atanmamış</h3>
                <p>Sağ üstteki "Öğrenci Ekle" butonuyla öğrenci atayabilirsiniz.</p>
            </div>
        <?php else: ?>
        <?php if ($canClassUpdate): ?>
        <form method="POST" action="<?= $base ?>/panel/sinif/<?= (int) $class['id'] ?>/ogrenci-toplu" id="bulkStudentForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="bulk_action" id="bulkActionInput" value="">
            <div class="cs-bulk-bar" id="studentBulkBar">
                <div class="cs-bulk-left">
                    <label class="d-flex align-center" style="gap:.4rem;cursor:pointer;font-size:.8125rem;font-weight:600">
                        <input type="checkbox" id="bulkSelectAll" style="width:16px;height:16px">
                        Tümünü Seç
                    </label>
                    <span class="text-sm text-muted">
                        <strong id="bulkSelectedCount">0</strong> öğrenci seçildi
                    </span>
                </div>
                <div class="cs-bulk-right">
                    <?php if (!empty($otherClasses)): ?>
                    <select name="target_class_id" id="bulkTargetClass" class="form-control cs-bulk-select">
                        <option value="">— Hedef şube seçin —</option>
                        <?php foreach ($otherClasses as $oc):
                            $ocGrade = $gradeReady ? (ClassGrade::normalize($oc['school_grade'] ?? null) ?? '') : '';
                            $ocCap   = (int) ($oc['capacity'] ?? 0);
                            $ocOcc   = (int) ($oc['enrolled'] ?? 0) . '/' . ($ocCap > 0 ? $ocCap : '∞');
                            $ocLabel = $oc['name'] . ' (' . ($ocGrade !== '' ? $ocGrade . ' · ' : '') . $ocOcc . ')';
                        ?>
                        <option value="<?= (int) $oc['id'] ?>" data-grade="<?= htmlspecialchars($ocGrade) ?>">
                            <?= htmlspecialchars($ocLabel) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="bulkTransferBtn" class="btn btn-primary btn-sm" disabled>
                        Şube Değiştir
                    </button>
                    <?php endif; ?>
                    <button type="button" id="bulkRemoveBtn" class="btn btn-sm cs-btn-danger" disabled>
                        Şubeden Çıkar
                    </button>
                </div>
                <div id="bulkGradeWarn" class="cs-bulk-warn" hidden></div>
            </div>
        <?php endif; ?>

        <div class="table-wrap">
            <table class="table bt-responsive-table" id="classStudentsTable">
                <thead>
                    <tr>
                        <?php if ($canClassUpdate): ?>
                        <th class="cs-select-col" style="width:42px"></th>
                        <?php endif; ?>
                        <th>Ad Soyad</th>
                        <th>Öğrenci No</th>
                        <th>Telefon</th>
                        <th>Okul Sınıfı / Şubesi</th>
                        <th>Kayıt Tarihi</th>
                        <?php if ($canClassUpdate): ?>
                        <th class="cs-select-col" style="width:52px"></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($students as $s):
                    $fullName = trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''));
                    $sInitial = TrUpper::text(mb_substr((string) ($s['first_name'] ?? ''), 0, 1, 'UTF-8'));
                    $sGradeNorm = ClassGrade::normalize($s['school_grade'] ?? null) ?? '';
                ?>
                    <tr class="student-row-clickable"
                        data-href="<?= $base ?>/panel/ogrenci/<?= (int) $s['id'] ?>"
                        data-student-grade="<?= htmlspecialchars($sGradeNorm) ?>"
                        tabindex="0"
                        role="link"
                        aria-label="<?= htmlspecialchars($fullName) ?> profilini aç">
                        <?php if ($canClassUpdate): ?>
                        <td class="cs-select-col" data-label="Seç">
                            <input type="checkbox" class="cs-student-cb" name="student_ids[]" value="<?= (int) $s['id'] ?>"
                                   aria-label="<?= htmlspecialchars($fullName) ?> seç"
                                   style="width:16px;height:16px">
                        </td>
                        <?php endif; ?>
                        <td data-label="Ad Soyad">
                            <div class="d-flex align-center" style="gap:.5rem">
                                <div class="avatar avatar-sm avatar-blue">
                                    <?= htmlspecialchars($sInitial) ?>
                                </div>
                                <strong>
                                    <a href="<?= $base ?>/panel/ogrenci/<?= (int) $s['id'] ?>" style="color:inherit">
                                        <?= htmlspecialchars($fullName) ?>
                                    </a>
                                </strong>
                            </div>
                        </td>
                        <td class="text-muted text-sm" data-label="Öğrenci No"><?= htmlspecialchars($s['student_number'] ?? '—') ?></td>
                        <td class="text-muted text-sm" data-label="Telefon"><?= htmlspecialchars(($s['phone'] ?? '') !== '' ? Phone::display($s['phone']) : '—') ?></td>
                        <td class="text-muted" data-label="Okul Sınıfı / Şubesi"><?= htmlspecialchars($s['school_grade'] ?? '—') ?></td>
                        <td class="text-muted nowrap text-sm" data-label="Kayıt Tarihi"><?= date('d.m.Y', strtotime($s['enrolled_at'])) ?></td>
                        <?php if ($canClassUpdate): ?>
                        <td class="cs-select-col td-actions" data-label="">
                            <button type="button" class="btn btn-sm cs-btn-danger js-single-remove"
                                    data-url="<?= $base ?>/panel/sinif/<?= (int) $class['id'] ?>/ogrenci/<?= (int) $s['id'] ?>/cikar"
                                    data-name="<?= htmlspecialchars($fullName) ?>"
                                    title="Şubeden Çıkar">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                            </button>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($canClassUpdate): ?>
        </form>
        <form method="POST" id="singleUnenrollForm" style="display:none">
            <?= CSRF::field() ?>
        </form>
        <?php endif; ?>
        <?php endif; ?>
    </div>

</div>

<!-- Modal: Öğrenci Ekle -->
<div id="enrollModal" class="modal-backdrop">
    <div class="modal modal-enroll">
        <div class="modal-header">
            <h3 class="modal-title">Öğrenci Ekle — <?= htmlspecialchars($class['name']) ?></h3>
            <button class="modal-close" data-modal-close="enrollModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinif/<?= (int) $class['id'] ?>/ogrenci-ekle">
            <?= CSRF::field() ?>
            <div class="modal-body">
                <?php if ($classGrade !== null): ?>
                <div class="ce-filter-banner">
                    <span><strong><?= htmlspecialchars($classGrade) ?></strong> filtresi aktif — yalnızca bu sınıftaki öğrenciler listeleniyor.</span>
                    <span><?= count($unassigned) ?> uygun öğrenci</span>
                </div>
                <?php endif; ?>

                <?php if (empty($unassigned)): ?>
                    <div class="empty-state" style="padding:1.5rem 0">
                        <p class="text-muted">
                            <?php if ($classGrade !== null): ?>
                                Bu şubeye eklenebilecek <?= htmlspecialchars($classGrade) ?> öğrencisi bulunmuyor.
                            <?php else: ?>
                                Eklenebilecek aktif öğrenci bulunmuyor.
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <!-- Arama kutusu -->
                    <div class="form-group mb-3">
                        <input type="text" id="enrollSearch" class="form-control" data-buyuk-harf="hayir"
                               placeholder="Ad, soyad, öğrenci no veya şube ara..." oninput="filterEnroll(this.value)">
                    </div>
                    <div id="enrollList" class="ce-list">
                        <?php foreach ($unassigned as $u):
                            $uName    = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
                            $uInitial = TrUpper::text(mb_substr((string) ($u['first_name'] ?? ''), 0, 1, 'UTF-8'));
                            $uNo      = trim((string) ($u['student_number'] ?? ''));
                            $uGrade   = trim((string) ($u['school_grade'] ?? ''));
                            $curClass = trim((string) ($u['current_class_name'] ?? ''));
                            $subParts = array_filter([$uNo, $uGrade]);
                            $searchStr = StudentExcel::fold($uName . ' ' . $uNo . ' ' . $curClass . ' ' . $uGrade);
                        ?>
                        <label class="ce-row"
                               data-name="<?= htmlspecialchars($searchStr) ?>"
                               data-current-class="<?= htmlspecialchars($curClass) ?>">
                            <div class="ce-row-main">
                                <input type="checkbox" name="student_ids[]" value="<?= (int) $u['id'] ?>" style="width:16px;height:16px;flex-shrink:0">
                                <div class="avatar avatar-sm avatar-blue" style="flex-shrink:0">
                                    <?= htmlspecialchars($uInitial) ?>
                                </div>
                                <div class="ce-row-info">
                                    <div class="fw-600"><?= htmlspecialchars($uName) ?></div>
                                    <?php if (!empty($subParts)): ?>
                                        <div class="text-sm text-muted"><?= htmlspecialchars(implode(' · ', $subParts)) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if ($curClass !== ''): ?>
                            <div class="ce-row-meta">
                                <span class="ce-sube-badge" title="Mevcut şubesi">Şube: <?= htmlspecialchars($curClass) ?></span>
                                <span class="ce-transfer-badge" hidden>
                                    <?= htmlspecialchars($curClass) ?> → <?= htmlspecialchars($class['name']) ?> transfer edilecek
                                </span>
                            </div>
                            <?php endif; ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="text-sm text-muted mt-2">
                        <span id="enrollSelected">0</span> öğrenci seçildi<span id="enrollTransferWrap" class="ce-summary-transfer" hidden> · <span id="enrollTransferCount">0</span> öğrenci transfer edilecek</span>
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
        <form method="POST" action="<?= $base ?>/panel/sinif/<?= (int) $class['id'] ?>/program/ekle">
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
    <div class="modal" style="max-width:440px">
        <div class="modal-header">
            <h3 class="modal-title">Şube Ayarları</h3>
            <button class="modal-close" data-modal-close="classSettingsModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinif/<?= (int) $class['id'] ?>/ayarlar">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
                <div class="form-group">
                    <label class="form-label">Şube Adı <span class="req">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($class['name']) ?>" required autofocus>
                </div>
                <div class="form-group">
                    <label class="form-label">Sınıf Seviyesi</label>
                    <?php if ($gradeReady): ?>
                    <select name="school_grade" class="form-control">
                        <option value="">— Tüm Sınıflar (Sınır Yok) —</option>
                        <?php foreach ($grades as $g): ?>
                        <option value="<?= htmlspecialchars($g) ?>" <?= $classGrade === $g ? 'selected' : '' ?>>
                            <?= htmlspecialchars($g) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" style="font-size:.75rem">
                        Seçilirse bu şubeye yalnızca seçili sınıftaki öğrenciler eklenebilir.
                    </small>
                    <?php else: ?>
                    <select class="form-control" disabled>
                        <option>Migrasyon bekleniyor</option>
                    </select>
                    <small class="text-muted" style="font-size:.75rem">
                        Sınıf seçimi için Süper Admin › Migrasyon Merkezi'nden «Şube Ayarları — Sınıf Seviyesi» kartını çalıştırın.
                    </small>
                    <?php endif; ?>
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
function trFold(s) {
    return String(s || '')
        .replace(/İ/g, 'i')
        .replace(/I/g, 'ı')
        .toLowerCase()
        .replace(/\u0307/g, '')
        .replace(/\s+/g, ' ')
        .trim();
}

function filterEnroll(val) {
    var q = trFold(val);
    document.querySelectorAll('#enrollList label.ce-row').forEach(function(l) {
        l.style.display = !q || (l.dataset.name || '').indexOf(q) !== -1 ? '' : 'none';
    });
}

// Öğrenci Ekle modalı: seçim sayısı + transfer etiketi güncelleme
(function() {
    var list = document.getElementById('enrollList');
    var counter = document.getElementById('enrollSelected');
    var transferWrap = document.getElementById('enrollTransferWrap');
    var transferCountEl = document.getElementById('enrollTransferCount');
    if (!list || !counter) return;

    function syncEnrollState() {
        var total = 0;
        var transfers = 0;
        list.querySelectorAll('label.ce-row').forEach(function(row) {
            var cb = row.querySelector('input[type="checkbox"]');
            var checked = !!(cb && cb.checked);
            var hasCur = (row.dataset.currentClass || '') !== '';
            row.classList.toggle('is-selected', checked);
            row.classList.toggle('is-transfer', checked && hasCur);
            var badge = row.querySelector('.ce-transfer-badge');
            if (badge) badge.hidden = !(checked && hasCur);
            if (checked) {
                total++;
                if (hasCur) transfers++;
            }
        });
        counter.textContent = String(total);
        if (transferWrap && transferCountEl) {
            transferCountEl.textContent = String(transfers);
            transferWrap.hidden = transfers === 0;
        }
    }

    list.addEventListener('change', syncEnrollState);
})();

// Şube içi tıklanabilir öğrenci satırları + toplu seçim / taşıma / silme modu
(function() {
    var card = document.getElementById('classStudentsCard');
    var table = document.getElementById('classStudentsTable');
    var toggleBtn = document.getElementById('toggleStudentSelectBtn');
    var toggleLabel = document.getElementById('toggleStudentSelectLabel');
    var selectAll = document.getElementById('bulkSelectAll');
    var countEl = document.getElementById('bulkSelectedCount');
    var targetSel = document.getElementById('bulkTargetClass');
    var transferBtn = document.getElementById('bulkTransferBtn');
    var removeBtn = document.getElementById('bulkRemoveBtn');
    var bulkForm = document.getElementById('bulkStudentForm');
    var actionInput = document.getElementById('bulkActionInput');
    var gradeWarn = document.getElementById('bulkGradeWarn');
    var singleForm = document.getElementById('singleUnenrollForm');

    function isSelectMode() {
        return !!(card && card.classList.contains('cs-select-mode'));
    }

    function checkboxes() {
        return table ? Array.prototype.slice.call(table.querySelectorAll('input.cs-student-cb')) : [];
    }

    function syncBulkUI() {
        var cbs = checkboxes();
        var checked = cbs.filter(function(cb) { return cb.checked; });
        var n = checked.length;

        cbs.forEach(function(cb) {
            var tr = cb.closest('tr');
            if (tr) tr.classList.toggle('cs-row-selected', cb.checked);
        });

        if (countEl) countEl.textContent = String(n);
        if (selectAll) {
            selectAll.checked = n > 0 && n === cbs.length;
            selectAll.indeterminate = n > 0 && n < cbs.length;
        }
        if (removeBtn) removeBtn.disabled = n === 0;

        var targetVal = targetSel ? targetSel.value : '';
        var targetOpt = targetSel && targetSel.selectedIndex >= 0 ? targetSel.options[targetSel.selectedIndex] : null;
        var targetGrade = targetOpt ? (targetOpt.dataset.grade || '') : '';
        var mismatchCount = 0;

        if (targetGrade && n > 0) {
            checked.forEach(function(cb) {
                var tr = cb.closest('tr');
                var sg = tr ? (tr.dataset.studentGrade || '') : '';
                if (sg !== targetGrade) mismatchCount++;
            });
        }

        if (gradeWarn) {
            if (mismatchCount > 0) {
                gradeWarn.textContent = 'Seçilen hedef şube yalnızca ' + targetGrade + ' öğrencileri içindir. Seçili ' + mismatchCount + ' öğrenci farklı sınıfta.';
                gradeWarn.hidden = false;
            } else {
                gradeWarn.hidden = true;
                gradeWarn.textContent = '';
            }
        }
        if (transferBtn) {
            transferBtn.disabled = n === 0 || !targetVal || mismatchCount > 0;
        }
    }

    if (toggleBtn && card) {
        toggleBtn.addEventListener('click', function() {
            var next = !isSelectMode();
            card.classList.toggle('cs-select-mode', next);
            toggleBtn.setAttribute('aria-pressed', next ? 'true' : 'false');
            toggleBtn.classList.toggle('btn-primary', next);
            toggleBtn.classList.toggle('btn-secondary', !next);
            if (toggleLabel) toggleLabel.textContent = next ? 'Seçimi Kapat' : 'Şube Değiştir / Sil';
            if (!next) {
                checkboxes().forEach(function(cb) { cb.checked = false; });
                if (targetSel) targetSel.value = '';
            }
            syncBulkUI();
        });
    }

    if (selectAll) {
        selectAll.addEventListener('change', function() {
            var val = selectAll.checked;
            checkboxes().forEach(function(cb) { cb.checked = val; });
            syncBulkUI();
        });
    }

    if (table) {
        table.addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('cs-student-cb')) {
                syncBulkUI();
            }
        });

        table.querySelectorAll('tr.student-row-clickable[data-href]').forEach(function(tr) {
            tr.addEventListener('click', function(e) {
                if (e.target.closest('a, button, input, select, textarea, label')) return;
                var sel = window.getSelection && window.getSelection().toString();
                if (sel && sel.length > 0) return;

                if (isSelectMode()) {
                    var cb = tr.querySelector('input.cs-student-cb');
                    if (cb) {
                        cb.checked = !cb.checked;
                        syncBulkUI();
                    }
                    return;
                }

                var url = tr.dataset.href;
                if (!url) return;
                if (e.ctrlKey || e.metaKey) {
                    window.open(url, '_blank', 'noopener');
                } else {
                    window.location.href = url;
                }
            });

            tr.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    if (e.target.closest('a, button, input')) return;
                    e.preventDefault();
                    if (isSelectMode()) {
                        var cb = tr.querySelector('input.cs-student-cb');
                        if (cb) {
                            cb.checked = !cb.checked;
                            syncBulkUI();
                        }
                    } else if (tr.dataset.href) {
                        window.location.href = tr.dataset.href;
                    }
                }
            });
        });

        table.querySelectorAll('.js-single-remove').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (!singleForm) return;
                var name = btn.dataset.name || 'Bu';
                if (!confirm(name + ' adlı öğrenciyi şubeden çıkarmak istiyor musunuz?')) return;
                singleForm.action = btn.dataset.url || '';
                singleForm.submit();
            });
        });
    }

    if (targetSel) {
        targetSel.addEventListener('change', syncBulkUI);
    }

    if (removeBtn && bulkForm && actionInput) {
        removeBtn.addEventListener('click', function() {
            var n = checkboxes().filter(function(cb) { return cb.checked; }).length;
            if (n === 0) return;
            if (!confirm('Seçilen ' + n + ' öğrenciyi şubeden çıkarmak istiyor musunuz?')) return;
            actionInput.value = 'remove';
            bulkForm.submit();
        });
    }

    if (transferBtn && bulkForm && actionInput && targetSel) {
        transferBtn.addEventListener('click', function() {
            var n = checkboxes().filter(function(cb) { return cb.checked; }).length;
            if (n === 0 || !targetSel.value) return;
            var optText = targetSel.options[targetSel.selectedIndex] ? targetSel.options[targetSel.selectedIndex].text : 'seçilen şube';
            if (!confirm('Seçilen ' + n + ' öğrenciyi "' + optText + '" şubesine aktarmak istiyor musunuz?')) return;
            actionInput.value = 'transfer';
            bulkForm.submit();
        });
    }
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
