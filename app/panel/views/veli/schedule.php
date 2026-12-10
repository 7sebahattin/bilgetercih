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

// Tüm zaman dilimlerini topla ve sırala
$allSlots = [];
foreach ($schedule as $daySlots) {
    foreach ($daySlots as $s) {
        $slot = substr($s['time_start'], 0, 5) . '–' . substr($s['time_end'], 0, 5);
        $allSlots[$slot] = [$s['time_start'], $s['time_end']];
    }
}
ksort($allSlots);
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">
            <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?> — Ders Programı
        </h1>
        <div class="text-sm text-muted">
            <?= !empty($student['class_name']) ? 'Şube: <strong>' . htmlspecialchars($student['class_name']) . '</strong>' : 'Aktif şube kaydı yok' ?>
            <?php if ($totalLessons > 0): ?>
            · Haftalık <?= (int) $totalLessons ?> ders
            <?php endif; ?>
        </div>
    </div>
    <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>" class="btn btn-secondary btn-sm">&larr; Öğrenci Özeti</a>
</div>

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
                $bg = $s['color_hex'] ?: '#2563eb';
            ?>
            <div class="sch-mobile-card" style="border-left-color:<?= htmlspecialchars($bg) ?>">
                <div class="d-flex align-center justify-between" style="gap:.5rem;flex-wrap:wrap">
                    <span class="badge no-dot" style="background:<?= htmlspecialchars($bg) ?>18;color:<?= htmlspecialchars($bg) ?>">
                        <?= substr($s['time_start'], 0, 5) ?> – <?= substr($s['time_end'], 0, 5) ?>
                    </span>
                    <?php if (!empty($s['classroom'])): ?>
                    <span class="text-xs text-muted">Derslik: <?= htmlspecialchars($s['classroom']) ?></span>
                    <?php endif; ?>
                </div>
                <div style="font-size:.9375rem;font-weight:700;color:<?= htmlspecialchars($bg) ?>">
                    <?= htmlspecialchars($s['course_name']) ?>
                </div>
                <?php if (!empty($s['teacher_name'])): ?>
                <div class="text-xs text-muted"><?= htmlspecialchars($s['teacher_name']) ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- Masaüstü 7 Günlük Haftalık Grid -->
<div class="sch-desktop-grid">
    <div class="card" style="overflow-x:auto">
        <table class="schedule-table" style="width:100%;border-collapse:collapse;min-width:780px">
            <thead>
                <tr>
                    <th style="width:92px;padding:.625rem .75rem;background:var(--content-bg);border-bottom:2px solid var(--border);font-size:.75rem;text-align:left;color:var(--text-muted)">Saat</th>
                    <?php foreach ($activeDays as $d): ?>
                    <th style="padding:.625rem .75rem;background:var(--content-bg);border-bottom:2px solid var(--border);font-size:.8125rem;font-weight:600;text-align:center;<?= $d === $todayDay ? 'color:var(--primary)' : '' ?>">
                        <?= htmlspecialchars($dayNames[$d]) ?>
                        <?php if ($d === $todayDay): ?>
                        <div style="font-size:.65rem;color:var(--primary);font-weight:500">Bugün</div>
                        <?php endif; ?>
                    </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($allSlots as [$tStart, $tEnd]): ?>
                <tr style="border-bottom:1px solid var(--border)">
                    <td style="padding:.5rem .75rem;font-size:.75rem;font-weight:600;color:var(--text-muted);white-space:nowrap;vertical-align:top">
                        <?= substr($tStart, 0, 5) ?>
                        <div style="font-size:.65rem"><?= substr($tEnd, 0, 5) ?></div>
                    </td>
                    <?php foreach ($activeDays as $d): ?>
                    <td style="padding:.375rem .5rem;vertical-align:top;border-left:1px solid var(--border)">
                        <?php
                        $found = false;
                        foreach ($schedule[$d] ?? [] as $s):
                            if ($s['time_start'] === $tStart && $s['time_end'] === $tEnd):
                                $found = true;
                                $bg = $s['color_hex'] ?: '#2563eb';
                        ?>
                        <div style="background:<?= htmlspecialchars($bg) ?>18;border-left:3px solid <?= htmlspecialchars($bg) ?>;border-radius:.375rem;padding:.375rem .5rem;font-size:.75rem;margin-bottom:.25rem">
                            <div style="font-weight:700;color:<?= htmlspecialchars($bg) ?>"><?= htmlspecialchars($s['course_name']) ?></div>
                            <?php if (!empty($s['teacher_name'])): ?>
                            <div style="color:var(--text-muted);font-size:.6875rem"><?= htmlspecialchars($s['teacher_name']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($s['classroom'])): ?>
                            <div style="color:var(--text-muted);font-size:.6875rem">Derslik: <?= htmlspecialchars($s['classroom']) ?></div>
                            <?php endif; ?>
                        </div>
                        <?php
                            endif;
                        endforeach;
                        if (!$found):
                        ?>
                        <div style="min-height:46px"></div>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Ders Listesi Tablosu -->
<div class="card mt-4">
    <div class="card-header">
        <h3 class="card-title">Tüm Haftalık Dersler</h3>
        <span class="text-sm text-muted"><?= (int) $totalLessons ?> ders</span>
    </div>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Gün</th>
                    <th>Saat</th>
                    <th>Ders</th>
                    <th>Öğretmen</th>
                    <th>Derslik</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($activeDays as $d):
                foreach ($schedule[$d] ?? [] as $s):
                    $bg = $s['color_hex'] ?: '#2563eb';
            ?>
                <tr>
                    <td data-label="Gün" style="font-weight:600"><?= htmlspecialchars($dayNames[$d]) ?></td>
                    <td data-label="Saat" class="text-sm nowrap"><?= substr($s['time_start'], 0, 5) ?> – <?= substr($s['time_end'], 0, 5) ?></td>
                    <td data-label="Ders">
                        <span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:<?= htmlspecialchars($bg) ?>;margin-right:.375rem;vertical-align:middle"></span>
                        <?= htmlspecialchars($s['course_name']) ?>
                    </td>
                    <td data-label="Öğretmen" class="text-sm text-muted"><?= htmlspecialchars($s['teacher_name'] ?: '—') ?></td>
                    <td data-label="Derslik" class="text-sm text-muted"><?= htmlspecialchars($s['classroom'] ?: '—') ?></td>
                </tr>
            <?php endforeach; endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
.veli-sch-day-panel { display: none; }
.veli-sch-day-panel.active { display: block; }
.veli-sch-count {
    font-size: .6875rem;
    font-weight: 700;
    padding: 0 .35rem;
    border-radius: 9999px;
    background: rgba(15, 23, 42, .08);
    line-height: 1.45;
}
.sch-day-tab.active .veli-sch-count {
    background: rgba(255, 255, 255, .25);
    color: #fff;
}
</style>

<script>
(function() {
    var tabsWrap = document.getElementById('veliSchDayTabs');
    var listWrap = document.getElementById('veliSchMobileList');
    if (!tabsWrap || !listWrap) return;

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
