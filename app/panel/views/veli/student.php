<?php /* Veli — Çocuğumun Bilgileri (Özet) */ ?>
<?php
$base           = defined('APP_BASE') ? APP_BASE : '';
$sid            = (int) $student['id'];
$linkedChildren = $linkedChildren ?? ($siblings ?? []);
$activeChildId  = (int) ($activeChildId ?? $sid);
$veliTab        = 'ozet';
require __DIR__ . '/_child_switcher.php';
?>

<!-- Üst Bilgi -->
<div class="card mb-4">
    <div class="card-body d-flex align-center justify-between" style="gap:1.25rem;flex-wrap:wrap">
        <div class="d-flex align-center" style="gap:1.25rem;flex-wrap:wrap">
            <?php
            $initials = mb_strtoupper(mb_substr($student['first_name'], 0, 1) . mb_substr($student['last_name'], 0, 1));
            ?>
            <div style="width:64px;height:64px;border-radius:50%;background:#2563eb;
                        color:#fff;display:flex;align-items:center;justify-content:center;
                        font-size:1.5rem;font-weight:700;flex-shrink:0;overflow:hidden">
                <?php if (!empty($student['photo_path']) && file_exists(APP_ROOT . '/' . ltrim($student['photo_path'], '/'))): ?>
                <img src="<?= $base ?>/<?= htmlspecialchars(ltrim($student['photo_path'], '/')) ?>" alt=""
                     style="width:64px;height:64px;border-radius:50%;object-fit:cover">
                <?php else: ?>
                <?= htmlspecialchars($initials) ?>
                <?php endif; ?>
            </div>
            <div style="flex:1;min-width:0">
                <h1 style="font-size:1.25rem;font-weight:700;margin:0 0 .25rem">
                    <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>
                </h1>
                <div class="text-sm text-muted d-flex" style="gap:1rem;flex-wrap:wrap">
                    <?php if (!empty($student['student_number'])): ?>
                    <span>No: <strong><?= htmlspecialchars($student['student_number']) ?></strong></span>
                    <?php endif; ?>
                    <?php if (!empty($student['class_name'])): ?>
                    <span>Sınıf: <strong><?= htmlspecialchars($student['class_name']) ?></strong></span>
                    <?php endif; ?>
                    <?php if (!empty($student['school_grade'])): ?>
                    <span><?= htmlspecialchars(is_numeric($student['school_grade']) ? $student['school_grade'] . '. Sınıf' : $student['school_grade']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($relationship)): ?>
                    <span>Yakınlık: <?= htmlspecialchars($relationship) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-primary btn-sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            Kuruma / Öğretmene Mesaj
        </a>
    </div>
</div>

<!-- Hızlı Erişim Kartları -->
<div class="veli-quick-grid mb-4">
    <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>/program" class="veli-quick-card">
        <div class="stat-card-icon blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </div>
        <div>
            <div style="font-weight:700;font-size:.875rem;color:var(--text-primary)">Ders Programı</div>
            <div class="text-xs text-muted">7 günlük haftalık akış</div>
        </div>
    </a>
    <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>/devamsizlik" class="veli-quick-card">
        <div class="stat-card-icon red">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
        </div>
        <div>
            <div style="font-weight:700;font-size:.875rem;color:var(--text-primary)">Devamsızlık</div>
            <div class="text-xs text-muted">Aylık yoklama geçmişi</div>
        </div>
    </a>
    <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>/rehberlik" class="veli-quick-card">
        <div class="stat-card-icon purple">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
        </div>
        <div>
            <div style="font-weight:700;font-size:.875rem;color:var(--text-primary)">Rehberlik</div>
            <div class="text-xs text-muted">Görüşme özetleri &amp; takip</div>
        </div>
    </a>
    <a href="<?= $base ?>/panel/veli/finans?cocuk=<?= $sid ?>" class="veli-quick-card">
        <div class="stat-card-icon green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
        </div>
        <div>
            <div style="font-weight:700;font-size:.875rem;color:var(--text-primary)">Ödemeler</div>
            <div class="text-xs text-muted">Taksit ve ödeme planı</div>
        </div>
    </a>
    <a href="<?= $base ?>/panel/mesaj/yeni" class="veli-quick-card">
        <div class="stat-card-icon cyan">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </div>
        <div>
            <div style="font-weight:700;font-size:.875rem;color:var(--text-primary)">Kuruma Mesaj</div>
            <div class="text-xs text-muted">Öğretmen / danışman iletişimi</div>
        </div>
    </a>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid">

    <!-- Sol Kolon -->
    <div style="min-width:0">
        <!-- Devamsızlık (Son 30 gün) -->
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title">Devamsızlık (Son 30 Gün)</h3>
                <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>/devamsizlik" class="btn btn-secondary btn-xs">Detay &rarr;</a>
            </div>
            <div class="card-body">
                <?php
                $total   = (int)($attendance['total'] ?? 0);
                $absent  = (int)($attendance['absent'] ?? 0);
                $present = (int)($attendance['present'] ?? 0);
                $late    = (int)($attendance['late'] ?? 0);
                $rate    = attendance_rate($present, $late, $total) ?? 100;
                ?>
                <?php if ($total === 0): ?>
                <div class="text-sm text-muted">Son 30 günde yoklama kaydı yok.</div>
                <?php else: ?>
                <div class="stats-grid stats-grid-4" style="gap:.5rem;text-align:center;margin-bottom:.875rem">
                    <div><div style="font-size:1.5rem;font-weight:700;color:#10b981"><?= $present ?></div><div class="text-xs text-muted">Katıldı</div></div>
                    <div><div style="font-size:1.5rem;font-weight:700;color:#ef4444"><?= $absent ?></div><div class="text-xs text-muted">Gelmedi</div></div>
                    <div><div style="font-size:1.5rem;font-weight:700;color:#f59e0b"><?= $late ?></div><div class="text-xs text-muted">Geç</div></div>
                    <div><div style="font-size:1.5rem;font-weight:700;color:var(--primary)"><?= $rate ?>%</div><div class="text-xs text-muted">Katılım</div></div>
                </div>
                <div style="background:var(--border);border-radius:999px;height:8px;overflow:hidden">
                    <div style="height:8px;border-radius:999px;width:<?= $rate ?>%;
                                background:<?= $rate>=90?'#10b981':($rate>=75?'#f59e0b':'#ef4444') ?>"></div>
                </div>
                <?php if ($absent >= 3): ?>
                <div class="text-xs" style="color:#ef4444;margin-top:.5rem">⚠️ Devamsızlık sınırına dikkat edin.</div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bekleyen Ödevler -->
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title">Bekleyen Ödevler</h3></div>
            <?php if (empty($pendingAssignments)): ?>
            <div class="card-body text-sm text-muted">Bekleyen ödev yok. 🎉</div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead><tr><th>Ödev</th><th>Ders</th><th>Son Tarih</th></tr></thead>
                    <tbody>
                    <?php foreach ($pendingAssignments as $a):
                        $isOverdue = date('Y-m-d') > $a['due_date'];
                    ?>
                    <tr>
                        <td data-label="Ödev" style="font-size:.875rem"><?= htmlspecialchars($a['title']) ?></td>
                        <td data-label="Ders" class="text-xs text-muted"><?= htmlspecialchars($a['course_name']) ?></td>
                        <td data-label="Son Tarih" class="text-xs nowrap" style="color:<?= $isOverdue?'#ef4444':'var(--text-muted)' ?>">
                            <?= date('d.m.Y', strtotime($a['due_date'])) ?>
                            <?= $isOverdue ? ' ⚠️' : '' ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sağ Kolon -->
    <div style="min-width:0">
        <!-- Bugünkü Ders Programı -->
        <div class="card mb-4">
            <?php $dayNames = ['','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar']; ?>
            <div class="card-header">
                <h3 class="card-title">Bugünkü Dersler (<?= $dayNames[(int)date('N')] ?>)</h3>
                <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>/program" class="btn btn-secondary btn-xs">Haftalık &rarr;</a>
            </div>
            <?php if (empty($todaySchedule)): ?>
            <div class="card-body text-sm text-muted">Bugün ders yok.</div>
            <?php else: ?>
            <div class="card-body" style="padding:.5rem">
                <?php foreach ($todaySchedule as $cs):
                    $bg          = class_exists('ScheduleController') ? ScheduleController::normalizeHex(is_string($cs['color_hex'] ?? null) ? $cs['color_hex'] : null, '#2563eb') : '#2563eb';
                    $courseName  = trim((string) ($cs['course_name'] ?? ''));
                    $courseLabel = $courseName !== '' ? $courseName : 'Ders belirtilmemiş';
                    $teacherName = trim((string) ($cs['teacher_name'] ?? ''));
                    $classroom   = trim((string) ($cs['classroom'] ?? ''));
                    $meta        = array_filter([$teacherName, $classroom], static fn (string $v): bool => $v !== '');
                ?>
                <div style="display:flex;align-items:center;gap:.625rem;padding:.5rem .625rem;
                            border-left:3px solid <?= htmlspecialchars($bg) ?>;
                            background:<?= htmlspecialchars($bg) ?>10;
                            border-radius:.375rem;margin-bottom:.375rem">
                    <div style="font-size:.7rem;color:var(--text-muted);white-space:nowrap;min-width:72px">
                        <?= htmlspecialchars(substr((string) ($cs['time_start'] ?? ''), 0, 5)) ?> – <?= htmlspecialchars(substr((string) ($cs['time_end'] ?? ''), 0, 5)) ?>
                    </div>
                    <div>
                        <div class="veli-today-course" style="font-weight:600;font-size:.875rem;color:<?= htmlspecialchars($bg) ?>"><?= htmlspecialchars($courseLabel) ?></div>
                        <?php if ($meta): ?>
                        <div class="text-xs text-muted"><?= htmlspecialchars(implode(' · ', $meta)) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Son Sınav Sonuçları -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Son Sınav Sonuçları</h3>
            </div>
            <?php if (empty($recentResults)): ?>
            <div class="card-body text-sm text-muted">Henüz sınav sonucu yok.</div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead><tr><th>Sınav</th><th>Net</th><th>Sıra</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentResults as $r): ?>
                    <tr>
                        <td data-label="Sınav">
                            <div style="font-weight:600;font-size:.875rem"><?= htmlspecialchars($r['exam_title']) ?></div>
                            <div class="text-xs text-muted"><?= date('d.m.Y', strtotime($r['date_start'])) ?></div>
                        </td>
                        <td data-label="Net" style="font-weight:700;color:var(--primary)"><?= number_format((float)$r['net_score'],2) ?></td>
                        <td data-label="Sıra" class="text-sm text-muted"><?= $r['overall_rank'] ?? '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.veli-quick-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(185px, 1fr));
    gap: .75rem;
}
.veli-quick-card {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .8rem .95rem;
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border, #e5e7eb);
    border-radius: var(--card-radius, 12px);
    box-shadow: 0 1px 3px rgba(0, 0, 0, .04);
    text-decoration: none;
    transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
}
.veli-quick-card:hover {
    text-decoration: none;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(0, 0, 0, .07);
    border-color: var(--primary, #2563eb);
}
@media(min-width:641px){:where(.stats-grid-4){grid-template-columns:repeat(4,1fr)}}
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
[data-theme="dark"] .veli-today-course { color: var(--text-primary) !important; }
</style>
