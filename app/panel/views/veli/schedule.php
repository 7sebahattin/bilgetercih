<?php /* Veli — Çocuğun Haftalık Ders Programı */ ?>
<?php
$base           = defined('APP_BASE') ? APP_BASE : '';
$sid            = (int) $student['id'];
$linkedChildren = $linkedChildren ?? [];
$activeChildId  = (int) ($activeChildId ?? $sid);
$veliTab        = 'program';
require __DIR__ . '/_child_switcher.php';

$shortDays = [
    1 => 'Pzt',
    2 => 'Sal',
    3 => 'Çar',
    4 => 'Per',
    5 => 'Cum',
    6 => 'Cmt',
    7 => 'Paz',
];
$activeDays = range(1, 7);
$todayDay   = (int) date('N');

$safeHex = static function ($hex, string $fallback = '#2563eb'): string {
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
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">
            <?= htmlspecialchars(trim((string) ($student['first_name'] ?? '') . ' ' . (string) ($student['last_name'] ?? ''))) ?> — Ders Programı
        </h1>
        <div class="text-sm text-muted">
            <?= !empty($student['class_name']) ? 'Şube: <strong>' . htmlspecialchars((string) $student['class_name']) . '</strong>' : 'Aktif şube kaydı yok' ?>
            <?php if (!empty($academicYear)): ?>
            · <?= htmlspecialchars((string) $academicYear) ?>
            <?php endif; ?>
            <?php if ($totalLessons > 0): ?>
            · Haftalık <?= (int) $totalLessons ?> ders
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
        <?php if (!empty($student['class_id']) && !empty($schedule)): ?><?= ScheduleGrid::shareButton() ?><?php endif; ?>
        <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>" class="btn btn-secondary btn-sm">&larr; Öğrenci Özeti</a>
    </div>
</div>

<?php if (!empty($pendingVersion['applies'])): ?>
<div class="alert alert-info mb-4" role="note">
    <span>Yeni ders programı <strong><?= htmlspecialchars((string) $pendingVersion['applies']) ?></strong> tarihinden itibaren geçerli olacak.</span>
</div>
<?php endif; ?>

<?php if (empty($student['class_id']) || empty($schedule)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <h3>Ders programı bulunamadı</h3>
        <p><?= empty($student['class_id']) ? 'Öğrencinin aktif şube kaydı henüz yapılmamış.' : 'Bu şube için henüz aktif ders programı tanımlanmamış.' ?></p>
    </div>
</div>
<?php else: ?>

<!-- Haftalık tablo: saatler üstte, günler solda (telefonda yana kayar, altında gün listesi) -->
<?= ScheduleGrid::html($schedule, [
    'mode'  => 'class',
    'title' => trim((string) ($student['class_name'] ?? '')) !== '' ? (string) $student['class_name'] . ' Sınıfı' : 'Ders Programı',
    'sub'   => (string) ($academicYear ?? ''),
    'inst'  => ScheduleGrid::institution(),
    'today' => $todayDay,
    'frame' => ScheduleGrid::frame(array_merge(...array_values($schedule))),
]) ?>

<!-- Mobil Gün Sekmeleri -->
<div class="sch-day-tabs" id="veliSchDayTabs" role="tablist" aria-label="Haftanın Günleri">
    <?php foreach ($activeDays as $d):
        $dayCount = count($schedule[$d] ?? []);
        $isActive = ($d === $todayDay);
    ?>
    <button type="button"
            class="sch-day-tab<?= $isActive ? ' active' : '' ?>"
            data-day="<?= $d ?>"
            role="tab"
            aria-selected="<?= $isActive ? 'true' : 'false' ?>"
            aria-controls="veliSchDayPanel<?= $d ?>">
        <span><?= $shortDays[$d] ?></span>
        <?php if ($dayCount > 0): ?>
        <span class="veli-sch-count"><?= $dayCount ?></span>
        <?php endif; ?>
    </button>
    <?php endforeach; ?>
</div>

<!-- Mobil Günlük Ders Kartları -->
<div class="sch-mobile-list" id="veliSchMobileList">
    <?php foreach ($activeDays as $d):
        $dayLessons = $schedule[$d] ?? [];
        $isActive   = ($d === $todayDay);
    ?>
    <div id="veliSchDayPanel<?= $d ?>"
         class="veli-sch-day-panel<?= $isActive ? ' active' : '' ?>"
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
        <div class="sch-mobile-cards">
            <?php foreach ($dayLessons as $s):
                $bg          = $safeHex($s['color_hex'] ?? null, '#2563eb');
                $courseName  = trim((string) ($s['course_name'] ?? ''));
                $courseLabel = $courseName !== '' ? $courseName : 'Ders belirtilmemiş';
                $teacherName = trim((string) ($s['teacher_name'] ?? ''));
                $classroom   = trim((string) ($s['classroom'] ?? ''));
                $tStartDisp  = substr((string) ($s['time_start'] ?? ''), 0, 5);
                $tEndDisp    = substr((string) ($s['time_end'] ?? ''), 0, 5);
            ?>
            <div class="sch-mobile-card" style="border-left-color:<?= htmlspecialchars($bg) ?>">
                <div class="d-flex align-center justify-between" style="gap:.5rem;flex-wrap:wrap">
                    <span class="badge no-dot sch-time-badge" style="background:<?= htmlspecialchars($bg) ?>18;color:<?= htmlspecialchars($bg) ?>">
                        <?= htmlspecialchars($tStartDisp) ?> – <?= htmlspecialchars($tEndDisp) ?>
                    </span>
                    <?php if ($classroom !== ''): ?>
                    <span class="text-xs text-muted">Derslik: <?= htmlspecialchars($classroom) ?></span>
                    <?php endif; ?>
                </div>
                <div class="sch-course-title" style="font-size:.9375rem;font-weight:700;color:<?= htmlspecialchars($bg) ?>">
                    <?= htmlspecialchars($courseLabel) ?>
                </div>
                <?php if ($teacherName !== ''): ?>
                <div class="text-xs text-muted"><?= htmlspecialchars(($s['teacher_short'] ?? '') !== '' ? $s['teacher_short'] : $teacherName) ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<?= ScheduleGrid::script($base) ?>

<style>
.veli-sch-day-panel { display: none; }
.veli-sch-day-panel.active { display: block; }
.veli-sch-count {
    font-size: .6875rem;
    font-weight: 700;
    padding: 0 .35rem;
    border-radius: 9999px;
    background: var(--surface-3);
    line-height: 1.45;
}
.sch-day-tab.active .veli-sch-count {
    background: rgba(255, 255, 255, .25);
    color: #fff;
}
[data-theme="dark"] .sch-course-title { color: var(--text-primary) !important; }
[data-theme="dark"] .sch-time-badge {
    background: var(--surface-3) !important;
    color: var(--text-primary) !important;
}
</style>

<script>
(function() {
    var tabsWrap = document.getElementById('veliSchDayTabs');
    var listWrap = document.getElementById('veliSchMobileList');
    if (!tabsWrap || !listWrap) return;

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

<?php endif; ?>
