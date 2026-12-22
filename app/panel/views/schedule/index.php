<?php /* Ders Programı */
$studentView      = !empty($studentView);
$isPersonalView   = !empty($ownView) || $studentView;
$activeTab        = (($activeTab ?? ($teacherId && !$classId ? 'teacher' : 'class')) === 'teacher') ? 'teacher' : 'class';
$hasExplicitQuery = !empty($hasExplicitQuery);
$totalLessons     = array_sum(array_map('count', $schedule));
$selectedItemName = '';
if (!$isPersonalView) {
    $selList = $activeTab === 'teacher' ? $teachers : $classes;
    $selId   = $activeTab === 'teacher' ? (int) $teacherId : (int) $classId;
    foreach ($selList as $it) {
        if ((int) ($it['id'] ?? 0) === $selId) {
            $selectedItemName = (string) ($it['name'] ?? '');
            break;
        }
    }
}
$safeHex = static function ($hex, string $fallback = '#0d6efd'): string {
    if (class_exists('ScheduleController')) {
        return ScheduleController::normalizeHex(is_string($hex) ? $hex : null, $fallback);
    }
    $raw = trim((string) ($hex ?? ''));
    if (preg_match('/^#([0-9a-fA-F]{6})$/', $raw)) {
        return strtolower($raw);
    }
    if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $raw, $m)) {
        return strtolower('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
    }
    return $fallback;
};
$assetVer = defined('APP_VERSION') ? APP_VERSION : '1';
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= $isPersonalView ? 'Ders Programım' : 'Ders Programı' ?></h1>
        <?php if (!empty($ownView)): ?>
        <div class="text-sm text-muted"><?= htmlspecialchars((string) $academicYear) ?> · Haftada <?= $totalLessons ?> ders</div>
        <?php elseif ($studentView): ?>
        <div class="text-sm text-muted">
            <?php if ($classId && !empty($studentClassName)): ?>
            Şube: <strong><?= htmlspecialchars((string) $studentClassName) ?></strong> · <?= htmlspecialchars((string) $academicYear) ?><?php if ($totalLessons > 0): ?> · Haftada <?= $totalLessons ?> ders<?php endif; ?>
            <?php else: ?>
            <?= htmlspecialchars((string) $academicYear) ?>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="text-sm text-muted" id="schSubtitle">
            <?php if ($selectedItemName !== ''): ?>
            <?= htmlspecialchars($selectedItemName) ?> · <?= htmlspecialchars((string) $academicYear) ?><?php if ($totalLessons > 0): ?> · Haftada <?= $totalLessons ?> ders<?php endif; ?>
            <?php else: ?>
            <?= htmlspecialchars((string) $academicYear) ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php if (!empty($canCreate) && !$isPersonalView): ?>
    <button type="button" class="btn btn-primary btn-sm" id="schAddBtn" onclick="openAddModal()"<?= ($activeTab === 'class' && $classId > 0) ? '' : ' hidden' ?>>+ Ders Ekle</button>
    <?php endif; ?>
</div>

<?php if ($studentView && !empty($pendingVersion['applies'])): ?>
<div class="alert alert-info mb-4" role="note">
    <span>Yeni ders programı <strong><?= htmlspecialchars((string) $pendingVersion['applies']) ?></strong> tarihinden itibaren geçerli olacak.</span>
</div>
<?php endif; ?>

<?php if (!empty($dpLocked) && !$isPersonalView): ?>
<div class="alert alert-info mb-4" role="note">
    <span>Ders programı artık <strong>Ders Programı</strong> modülünden hazırlanıp yayınlanıyor; bu ekranda yalnız yayındaki program görünür.<?php if (!empty($dpCanOpen)): ?> Değişiklik için <a href="<?= htmlspecialchars((defined('APP_BASE') ? APP_BASE : '') . '/panel/ders-programi') ?>">Ders Programı</a> ekranını açın.<?php endif; ?></span>
</div>
<?php endif; ?>

<?php if ($conflicts > 0): ?>
<div class="alert alert-danger mb-4">
    <span>⚠️ <strong><?= $conflicts ?> çakışma</strong> tespit edildi. Lütfen ders programını kontrol edin.</span>
</div>
<?php endif; ?>

<!-- Filtreler / Sekmeler -->
<?php if (!empty($ownView)): ?>
<?php if (count($classes) > 1): ?>
<form method="GET" action="<?= $base . ($ownUrl ?? '/panel/program') ?>" class="mb-4" style="max-width:360px">
    <label class="form-label" for="schOwnClass">Sınıf</label>
    <select name="sinif" id="schOwnClass" class="form-control" onchange="this.form.submit()">
        <option value="">Tüm sınıflarım</option>
        <?php foreach ($classes as $cl): ?>
        <option value="<?= $cl['id'] ?>" <?= $classId === $cl['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $cl['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <noscript><button type="submit" class="btn btn-primary btn-sm mt-2">Göster</button></noscript>
</form>
<?php endif; ?>
<?php elseif (!$studentView): ?>
<link rel="stylesheet" href="<?= htmlspecialchars($base . '/assets/panel/css/schedule-tabs.css?v=' . urlencode($assetVer)) ?>">
<?php
$sidebarItems = $activeTab === 'teacher' ? $teachers : $classes;
$selectedId   = $activeTab === 'teacher' ? (int) $teacherId : (int) $classId;
$selectedCnt  = $totalLessons;
?>
<div class="sch-admin-wrap">
    <div class="sch-tabs-bar" id="schTabsBar" role="tablist" aria-label="Program görünümü">
        <button type="button"
                class="sch-tab-btn<?= $activeTab === 'class' ? ' active' : '' ?>"
                data-sch-tab="class"
                role="tab"
                aria-selected="<?= $activeTab === 'class' ? 'true' : 'false' ?>">
            <span>Sınıf</span>
            <span class="sch-tab-count"><?= count($classes) ?></span>
        </button>
        <button type="button"
                class="sch-tab-btn<?= $activeTab === 'teacher' ? ' active' : '' ?>"
                data-sch-tab="teacher"
                role="tab"
                aria-selected="<?= $activeTab === 'teacher' ? 'true' : 'false' ?>">
            <span>Öğretmen</span>
            <span class="sch-tab-count"><?= count($teachers) ?></span>
        </button>
    </div>

    <!-- Mobil aranabilir açılır kutu -->
    <div class="sch-mobile-picker" id="schMobilePicker">
        <button type="button"
                class="sch-picker-trigger"
                id="schPickerTrigger"
                aria-haspopup="listbox"
                aria-expanded="false"
                aria-controls="schPickerMenu">
            <span class="sch-picker-trigger-main">
                <span class="sch-picker-trigger-label" id="schPickerLabel"><?= htmlspecialchars($selectedItemName !== '' ? $selectedItemName : ($activeTab === 'teacher' ? 'Öğretmen seçin' : 'Şube seçin')) ?></span>
                <span class="sch-item-count" id="schPickerCount"<?= $selectedItemName === '' ? ' hidden' : '' ?>><?= $selectedCnt ?></span>
            </span>
            <svg class="sch-picker-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </button>
        <div class="sch-picker-menu" id="schPickerMenu" hidden>
            <div class="sch-sidebar-search">
                <input type="search"
                       id="schPickerSearch"
                       class="sch-search-input"
                       placeholder="<?= $activeTab === 'teacher' ? 'Öğretmen ara...' : 'Şube ara...' ?>"
                       autocomplete="off"
                       aria-label="Listede ara">
            </div>
            <div class="sch-picker-list" id="schPickerList" role="listbox"></div>
        </div>
    </div>

    <div class="sch-workspace">
        <!-- Masaüstü sol liste -->
        <aside class="sch-sidebar" aria-label="<?= $activeTab === 'teacher' ? 'Öğretmen listesi' : 'Şube listesi' ?>">
            <div class="sch-sidebar-search">
                <input type="search"
                       id="schSidebarSearch"
                       class="sch-search-input"
                       placeholder="<?= $activeTab === 'teacher' ? 'Öğretmen ara...' : 'Şube ara...' ?>"
                       autocomplete="off"
                       aria-label="Listede ara">
            </div>
            <div class="sch-sidebar-list" id="schSidebarList">
                <?php if (empty($sidebarItems)): ?>
                <div class="sch-list-empty"><?= $activeTab === 'teacher' ? 'Aktif öğretmen bulunmuyor.' : 'Bu dönemde aktif şube bulunmuyor.' ?></div>
                <?php else: ?>
                <?php foreach ($sidebarItems as $it):
                    $itId    = (int) ($it['id'] ?? 0);
                    $itCnt   = (int) ($it['lesson_count'] ?? 0);
                    $itEmpty = !isset($it['has_schedule']) ? ($itCnt === 0) : empty($it['has_schedule']);
                    $itAct   = ($itId === $selectedId);
                ?>
                <button type="button"
                        class="sch-list-item<?= $itAct ? ' active' : '' ?><?= $itEmpty ? ' is-empty' : '' ?>"
                        data-sch-id="<?= $itId ?>"
                        aria-pressed="<?= $itAct ? 'true' : 'false' ?>">
                    <span class="sch-item-name"><?= htmlspecialchars((string) ($it['name'] ?? '')) ?></span>
                    <span class="sch-item-count" title="<?= $itEmpty ? 'Yayında program yok' : ($itCnt . ' ders') ?>"><?= $itCnt ?></span>
                </button>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </aside>

        <div class="sch-main" id="schContent">
<?php endif; ?>

<?php if (!empty($ownView) && !$classes): ?>
<div class="card">
    <div class="empty-state">
        <h3>Programda dersiniz yok</h3>
        <p>Bu dönemin yayındaki ders programında adınıza tanımlı ders bulunmuyor.</p>
    </div>
</div>

<?php elseif ($studentView && !$classId): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <h3>Aktif şube kaydı bulunamadı</h3>
        <p>Henüz bir şubeye yerleştirilmemiş görünüyorsunuz. Ders programınız şube atamanız yapıldığında burada görünecektir.</p>
    </div>
</div>

<?php elseif ($studentView && empty($schedule)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <h3>Ders programı bulunamadı</h3>
        <p>Bu şube için henüz aktif ders programı tanımlanmamış.</p>
    </div>
</div>

<?php elseif (!$isPersonalView && !$classId && !$teacherId): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <h3><?= $activeTab === 'teacher' ? 'Aktif öğretmen bulunamadı' : 'Aktif şube bulunamadı' ?></h3>
        <p><?= $activeTab === 'teacher' ? 'Sistemde aktif öğretmen kaydı bulunmuyor.' : 'Seçili çalışma döneminde aktif şube bulunmuyor.' ?></p>
    </div>
</div>

<?php elseif (!$isPersonalView && empty($schedule)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <h3><?= $activeTab === 'teacher' ? 'Bu öğretmenin yayında programı yok' : 'Bu şubenin yayında programı yok' ?></h3>
        <p><strong><?= htmlspecialchars($selectedItemName) ?></strong> için <?= htmlspecialchars((string) $academicYear) ?> döneminde yayında ders bulunmuyor.</p>
    </div>
</div>

<?php else: ?>

<!-- Haftalık Program Tablosu -->
<?php
// Tüm saatleri topla → sıralı HH:MM time slot listesi
$allSlots = [];
foreach ($schedule as $daySlots) {
    foreach ($daySlots as $s) {
        $tStartKey = substr((string) ($s['time_start'] ?? ''), 0, 5);
        $tEndKey   = substr((string) ($s['time_end'] ?? ''), 0, 5);
        $slot = $tStartKey . '–' . $tEndKey;
        $allSlots[$slot] = [$tStartKey, $tEndKey];
    }
}
ksort($allSlots);

// Tüm günler (Pazartesi–Pazar)
$activeDays = range(1, 7);
$shortDays = [
    1 => 'Pzt',
    2 => 'Sal',
    3 => 'Çar',
    4 => 'Per',
    5 => 'Cum',
    6 => 'Cmt',
    7 => 'Paz',
];
$todayDay = (int) date('N');
if (!in_array($todayDay, $activeDays, true)) {
    $todayDay = $activeDays[0];
}
?>

<!-- Mobil Gün Sekmeleri -->
<div class="sch-day-tabs" id="schDayTabs" role="tablist" aria-label="Haftanın Günleri">
    <?php foreach ($activeDays as $d):
        $dayCount = count($schedule[$d] ?? []);
        $isActive = ($d === $todayDay);
    ?>
    <button type="button"
            class="sch-day-tab<?= $isActive ? ' active' : '' ?>"
            data-day="<?= $d ?>"
            role="tab"
            aria-selected="<?= $isActive ? 'true' : 'false' ?>"
            aria-controls="schDayPanel<?= $d ?>">
        <span class="sch-day-tab-label"><?= $shortDays[$d] ?? $dayNames[$d] ?></span>
        <?php if ($dayCount > 0): ?>
        <span class="sch-day-tab-count"><?= $dayCount ?></span>
        <?php endif; ?>
    </button>
    <?php endforeach; ?>
</div>

<!-- Mobil Günlük Ders Kartları -->
<div class="sch-mobile-list" id="schMobileList">
    <?php foreach ($activeDays as $d):
        $dayLessons = $schedule[$d] ?? [];
        $isActive   = ($d === $todayDay);
    ?>
    <div id="schDayPanel<?= $d ?>"
         class="sch-day-panel<?= $isActive ? ' active' : '' ?>"
         data-day-panel="<?= $d ?>"
         role="tabpanel"
         <?= $isActive ? '' : 'hidden' ?>>
        <?php if (empty($dayLessons)): ?>
        <div class="card">
            <div class="empty-state" style="padding:2rem 1rem">
                <p class="mb-0"><?= htmlspecialchars($dayNames[$d]) ?> günü için ders bulunmuyor.</p>
            </div>
        </div>
        <?php else: ?>
            <?php foreach ($dayLessons as $s):
                $bg          = $safeHex($s['color_hex'] ?? null, '#0d6efd');
                $courseName  = trim((string) ($s['course_name'] ?? ''));
                $courseLabel = $courseName !== '' ? $courseName : 'Ders belirtilmemiş';
                $teacherName = trim((string) ($s['teacher_name'] ?? ''));
                $className   = trim((string) ($s['class_name'] ?? ''));
                $classroom   = trim((string) ($s['classroom'] ?? ''));
                $tStartDisp  = substr((string) ($s['time_start'] ?? ''), 0, 5);
                $tEndDisp    = substr((string) ($s['time_end'] ?? ''), 0, 5);
                $metaParts   = [];
                if (!$classId && $className !== '') {
                    $metaParts[] = $className;
                }
                if (!$teacherId && $teacherName !== '') {
                    $metaParts[] = $teacherName;
                }
                if (empty($metaParts) && !$studentView) {
                    if ($className !== '')   $metaParts[] = $className;
                    if ($teacherName !== '') $metaParts[] = $teacherName;
                }
            ?>
            <div class="card sch-mobile-card mb-2" style="border-left:4px solid <?= htmlspecialchars($bg) ?>">
                <div class="sch-mobile-card-inner">
                    <div class="sch-mobile-card-main">
                        <div class="sch-mobile-time">
                            <span class="badge no-dot sch-time-badge" style="background:<?= htmlspecialchars($bg) ?>18;color:<?= htmlspecialchars($bg) ?>">
                                <?= htmlspecialchars($tStartDisp) ?> – <?= htmlspecialchars($tEndDisp) ?>
                            </span>
                            <?php if ($classroom !== ''): ?>
                            <span class="text-xs text-muted">🚪 <?= htmlspecialchars($classroom) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="sch-mobile-course sch-course-title" style="color:<?= htmlspecialchars($bg) ?>">
                            <?= htmlspecialchars($courseLabel) ?>
                        </div>
                        <?php if (!empty($metaParts)): ?>
                        <div class="text-xs text-muted">
                            <?= htmlspecialchars(implode(' · ', $metaParts)) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($canDelete)): ?>
                    <form method="POST" action="<?= $base ?>/panel/program/<?= $s['id'] ?>/sil"
                          class="sch-mobile-delete-form"
                          onsubmit="return confirm('Bu dersi programdan çıkarmak istediğinize emin misiniz?')">
                        <?= CSRF::field() ?>
                        <button type="submit" class="btn btn-secondary btn-sm sch-mobile-delete-btn" title="Dersi kaldır" aria-label="Dersi kaldır">✕</button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<div class="sch-desktop-grid">
<div class="card" style="overflow-x:auto">
    <table class="schedule-table" style="width:100%;border-collapse:collapse;min-width:780px">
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
                    <?= htmlspecialchars(substr((string) $tStart, 0, 5)) ?>
                    <div style="font-size:.65rem"><?= htmlspecialchars(substr((string) $tEnd, 0, 5)) ?></div>
                </td>
                <?php foreach ($activeDays as $d): ?>
                <td style="padding:.375rem .5rem;vertical-align:top;border-left:1px solid var(--border)">
                    <?php
                    $found = false;
                    if (isset($schedule[$d])) {
                        foreach ($schedule[$d] as $s) {
                            $sStart = substr((string) ($s['time_start'] ?? ''), 0, 5);
                            $sEnd   = substr((string) ($s['time_end'] ?? ''), 0, 5);
                            if ($sStart === $tStart && $sEnd === $tEnd):
                                $found       = true;
                                $bg          = $safeHex($s['color_hex'] ?? null, '#0d6efd');
                                $courseName  = trim((string) ($s['course_name'] ?? ''));
                                $courseLabel = $courseName !== '' ? $courseName : 'Ders belirtilmemiş';
                                $teacherName = trim((string) ($s['teacher_name'] ?? ''));
                                $className   = trim((string) ($s['class_name'] ?? ''));
                                $classroom   = trim((string) ($s['classroom'] ?? ''));
                    ?>
                    <div class="schedule-cell" style="
                        background:<?= htmlspecialchars($bg) ?>18;
                        border-left:3px solid <?= htmlspecialchars($bg) ?>;
                        border-radius:.375rem;
                        padding:.375rem .5rem;
                        font-size:.75rem;
                        position:relative
                    ">
                        <div class="sch-course-title" style="font-weight:700;color:<?= htmlspecialchars($bg) ?>">
                            <?= htmlspecialchars($courseLabel) ?>
                        </div>
                        <?php if (!$classId && $className !== ''): ?>
                        <div style="color:var(--text-muted);font-size:.65rem"><?= htmlspecialchars($className) ?></div>
                        <?php endif; ?>
                        <?php if (!$teacherId && $teacherName !== ''): ?>
                        <div style="color:var(--text-muted);font-size:.65rem"><?= htmlspecialchars($teacherName) ?></div>
                        <?php endif; ?>
                        <?php if ($classroom !== ''): ?>
                        <div style="color:var(--text-muted);font-size:.65rem">🚪 <?= htmlspecialchars($classroom) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($canDelete)): ?>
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
</div>

<!-- Ders listesi (masaüstü tablo görünümü — telefonda üstte gün sekmeleri olduğu için gizli) -->
<?php if (!empty($schedule)): ?>
<div class="card mt-4 sch-desktop-list">
    <div class="card-header"><h3 class="card-title">Ders Listesi</h3></div>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Gün</th>
                    <th>Saat</th>
                    <th>Ders</th>
                    <?php if (!$teacherId): ?><th>Öğretmen</th><?php endif; ?>
                    <?php if (!$classId): ?><th>Sınıf</th><?php endif; ?>
                    <th>Derslik</th>
                    <?php if (!empty($canDelete)): ?><th></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php
            foreach ($dayNames as $d => $dName) {
                if (!isset($schedule[$d])) continue;
                foreach ($schedule[$d] as $s):
                    $bg          = $safeHex($s['color_hex'] ?? null, '#0d6efd');
                    $courseName  = trim((string) ($s['course_name'] ?? ''));
                    $courseLabel = $courseName !== '' ? $courseName : 'Ders belirtilmemiş';
                    $teacherName = trim((string) ($s['teacher_name'] ?? ''));
                    $className   = trim((string) ($s['class_name'] ?? ''));
                    $classroom   = trim((string) ($s['classroom'] ?? ''));
                    $tStartDisp  = substr((string) ($s['time_start'] ?? ''), 0, 5);
                    $tEndDisp    = substr((string) ($s['time_end'] ?? ''), 0, 5);
            ?>
            <tr>
                <td data-label="Gün" style="font-weight:600"><?= $dName ?></td>
                <td data-label="Saat" class="text-sm nowrap"><?= htmlspecialchars($tStartDisp) ?> – <?= htmlspecialchars($tEndDisp) ?></td>
                <td data-label="Ders">
                    <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= htmlspecialchars($bg) ?>;margin-right:.375rem;vertical-align:middle"></span>
                    <?= htmlspecialchars($courseLabel) ?>
                </td>
                <?php if (!$teacherId): ?>
                <td data-label="Öğretmen" class="text-sm text-muted"><?= htmlspecialchars($teacherName !== '' ? $teacherName : '—') ?></td>
                <?php endif; ?>
                <?php if (!$classId): ?>
                <td data-label="Sınıf" class="text-sm text-muted"><?= htmlspecialchars($className !== '' ? $className : '—') ?></td>
                <?php endif; ?>
                <td data-label="Derslik" class="text-sm text-muted"><?= htmlspecialchars($classroom !== '' ? $classroom : '—') ?></td>
                <?php if (!empty($canDelete)): ?>
                <td data-label="">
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

<?php endif; // end schedule/empty-state branch ?>

<?php if (!$isPersonalView): ?>
        </div><!-- .sch-main -->
    </div><!-- .sch-workspace -->
</div><!-- .sch-admin-wrap -->
<?php endif; ?>

<style>
:where(.sch-day-tabs) {
    display: none;
    gap: .375rem;
    margin-bottom: .875rem;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    padding-bottom: 2px;
}
:where(.sch-day-tabs)::-webkit-scrollbar { display: none; }
:where(.sch-mobile-list) { display: none; }
:where(.sch-desktop-grid) { display: block; }
@media (max-width: 767px) {
    :where(.sch-day-tabs) { display: flex; }
    :where(.sch-mobile-list) { display: block; }
    :where(.sch-desktop-grid) { display: none; }
    .sch-desktop-list { display: none; }
}
:where(.sch-day-tab) {
    flex: 1 0 auto;
    min-width: 44px;
    min-height: 40px;
    padding: .375rem .5rem;
    border-radius: var(--r-md, 10px);
    border: 1px solid var(--border);
    background: var(--card-bg, #fff);
    color: var(--text-secondary);
    font-size: .8125rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .25rem;
    cursor: pointer;
    transition: background .15s ease, color .15s ease, border-color .15s ease;
}
:where(.sch-day-tab.active) {
    background: var(--primary);
    border-color: var(--primary);
    color: #fff;
}
:where(.sch-day-tab-count) {
    font-size: .6875rem;
    font-weight: 700;
    padding: 0 .325rem;
    border-radius: 9999px;
    background: var(--surface-3);
    line-height: 1.4;
}
:where(.sch-day-tab.active) :where(.sch-day-tab-count) {
    background: rgba(255, 255, 255, .24);
    color: #fff;
}
.schedule-cell + .schedule-cell { margin-top: .25rem; }
[data-theme="dark"] .sch-course-title { color: var(--text-primary) !important; }
[data-theme="dark"] .sch-time-badge {
    background: var(--surface-3) !important;
    color: var(--text-primary) !important;
}
.sch-day-panel { display: none; }
.sch-day-panel.active { display: block; }
.sch-mobile-card { padding: .875rem 1rem; }
.sch-mobile-card-inner {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: .75rem;
}
.sch-mobile-card-main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: .25rem;
}
.sch-mobile-time {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .5rem;
}
.sch-mobile-course {
    font-size: .9375rem;
    font-weight: 700;
    line-height: 1.3;
    word-break: break-word;
}
.sch-mobile-delete-form { flex-shrink: 0; }
.sch-mobile-delete-btn {
    min-width: 36px;
    min-height: 36px;
    padding: .25rem .5rem;
    color: #ef4444;
}
</style>

<?php if ($isPersonalView): ?>
<script>
(function() {
    var tabsWrap = document.getElementById('schDayTabs');
    var listWrap = document.getElementById('schMobileList');
    if (!tabsWrap || !listWrap) return;

    // Bugünün sekmesi dar ekranda kenarda kesik kalmasın
    var current = tabsWrap.querySelector('.sch-day-tab.active');
    if (current) {
        tabsWrap.scrollLeft = current.offsetLeft - tabsWrap.offsetLeft - (tabsWrap.clientWidth - current.offsetWidth) / 2;
    }

    tabsWrap.addEventListener('click', function(e) {
        var btn = e.target.closest('.sch-day-tab');
        if (!btn) return;
        var day = btn.dataset.day;

        tabsWrap.querySelectorAll('.sch-day-tab').forEach(function(tab) {
            var active = tab.dataset.day === day;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        listWrap.querySelectorAll('[data-day-panel]').forEach(function(panel) {
            var active = panel.dataset.dayPanel === day;
            panel.classList.toggle('active', active);
            if (active) {
                panel.removeAttribute('hidden');
            } else {
                panel.setAttribute('hidden', '');
            }
        });
    });
})();
</script>
<?php else: ?>
<?php
$adminPayload = [
    'base'             => (string) ($base ?? ''),
    'termKey'          => (string) (($workingTermId ?? '') . ':' . $academicYear),
    'academicYear'     => (string) $academicYear,
    'activeTab'        => $activeTab,
    'selectedId'       => $activeTab === 'teacher' ? (int) $teacherId : (int) $classId,
    'hasExplicitQuery' => $hasExplicitQuery,
    'todayDay'         => (int) date('N'),
    'canCreate'        => !empty($canCreate),
    'canDelete'        => !empty($canDelete),
    'csrfToken'        => (!empty($canDelete) && class_exists('CSRF')) ? CSRF::token() : '',
    'dayNames'         => $dayNames,
    'shortDays'        => [1 => 'Pzt', 2 => 'Sal', 3 => 'Çar', 4 => 'Per', 5 => 'Cum', 6 => 'Cmt', 7 => 'Paz'],
    'classes'          => $adminCatalog['classes']  ?? $classes,
    'teachers'         => $adminCatalog['teachers'] ?? $teachers,
    'rows'             => $adminCatalog['rows']     ?? [],
];
?>
<script id="schAdminData" type="application/json"><?= json_encode($adminPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= htmlspecialchars($base . '/assets/panel/js/schedule-tabs.js?v=' . urlencode($assetVer)) ?>"></script>
<?php endif; ?>


<!-- Ders Ekle Modal -->
<?php if (!empty($canCreate) && !$isPersonalView): ?>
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
function openAddModal() {
    var el = document.getElementById('addModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.open === 'function') {
        window.btModal.open('addModal');
    } else if (typeof openModal === 'function') {
        openModal('addModal');
    } else {
        el.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}
function closeAddModal() {
    var el = document.getElementById('addModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.close === 'function') {
        window.btModal.close('addModal');
    } else if (typeof closeModal === 'function') {
        closeModal('addModal');
    } else {
        el.classList.remove('open');
        document.body.style.overflow = '';
    }
}
document.getElementById('addForm').addEventListener('submit', function() {
    var btn = document.getElementById('addSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Ekleniyor...';
});
</script>
<?php endif; ?>
