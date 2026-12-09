<?php /* Veli — Çocuğun Rehberlik Görüşme Özetleri (Gizli Olmayanlar) */ ?>
<?php
$base           = defined('APP_BASE') ? APP_BASE : '';
$sid            = (int) $student['id'];
$linkedChildren = $linkedChildren ?? [];
$activeChildId  = (int) ($activeChildId ?? $sid);
$veliTab        = 'rehberlik';
require __DIR__ . '/_child_switcher.php';

$catLabels = [
    'akademik'    => 'Akademik',
    'psikolojik'  => 'Psikolojik',
    'kariyer'     => 'Kariyer',
    'devamsizlik' => 'Devamsızlık',
    'diger'       => 'Diğer',
];
$catColors = [
    'akademik'    => 'blue',
    'psikolojik'  => 'purple',
    'kariyer'     => 'green',
    'devamsizlik' => 'amber',
    'diger'       => 'gray',
];
$typeLabels = [
    'bireysel'       => 'Bireysel Görüşme',
    'grup'           => 'Grup Görüşmesi',
    'veli_gorusmesi' => 'Veli Görüşmesi',
    'telefon'        => 'Telefon Görüşmesi',
];
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">
            <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?> — Rehberlik Özetleri
        </h1>
        <div class="text-sm text-muted">
            <?= !empty($student['class_name']) ? htmlspecialchars($student['class_name']) . ' · ' : '' ?>
            <?= count($notes) ?> paylaşılan görüşme özeti
        </div>
    </div>
    <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
        <a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-primary btn-sm">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            Rehberliğe Mesaj Gönder
        </a>
        <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>" class="btn btn-secondary btn-sm">&larr; Öğrenci Özeti</a>
    </div>
</div>

<div class="alert alert-info mb-4">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
    <span>Yalnızca veli paylaşımına açık rehberlik görüşme özetleri ve planlanan takip tarihleri görüntülenmektedir. Gizli danışman notları gizlilik ilkesi gereği burada yer almaz.</span>
</div>

<?php if (!empty($upcomingFollowups)): ?>
<div class="card mb-4" style="border-left:4px solid var(--info)">
    <div class="card-header">
        <h3 class="card-title">Yaklaşan Takip Tarihleri</h3>
        <span class="badge badge-cyan no-dot"><?= count($upcomingFollowups) ?> planlı takip</span>
    </div>
    <?php foreach ($upcomingFollowups as $fu):
        $cc = $catColors[$fu['category']] ?? 'gray';
    ?>
    <div class="list-item">
        <div class="list-item-body">
            <div class="list-item-title">
                <span class="badge badge-<?= $cc ?> no-dot"><?= htmlspecialchars($catLabels[$fu['category']] ?? $fu['category']) ?></span>
                <?php if (!empty($fu['counselor_name'])): ?>
                <span class="text-sm text-muted" style="font-weight:500;margin-left:.375rem">Danışman: <?= htmlspecialchars($fu['counselor_name']) ?></span>
                <?php endif; ?>
            </div>
            <?php if (!empty($fu['action_taken'])): ?>
            <div class="list-item-sub"><?= htmlspecialchars($fu['action_taken']) ?></div>
            <?php endif; ?>
        </div>
        <div class="list-item-right">
            <span class="badge badge-blue no-dot"><?= date('d.m.Y', strtotime($fu['follow_up_date'])) ?></span>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (empty($notes)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
        </svg>
        <h3>Paylaşılan rehberlik görüşmesi yok</h3>
        <p>Veli paylaşımına açık rehberlik görüşme kaydı eklendiğinde burada görüntülenecektir.</p>
    </div>
</div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:1rem">
<?php foreach ($notes as $n):
    $cc         = $catColors[$n['category']] ?? 'gray';
    $hasFollow  = !empty($n['follow_up_date']);
    $isUpcoming = $hasFollow && $n['follow_up_date'] >= date('Y-m-d');
?>
    <div class="card">
        <div class="card-header" style="flex-wrap:wrap;gap:.5rem">
            <div class="d-flex align-center" style="gap:.375rem;flex-wrap:wrap">
                <span class="badge badge-<?= $cc ?> no-dot"><?= htmlspecialchars($catLabels[$n['category']] ?? $n['category']) ?></span>
                <span class="badge badge-blue no-dot"><?= htmlspecialchars($typeLabels[$n['session_type']] ?? $n['session_type']) ?></span>
            </div>
            <div class="text-sm text-muted nowrap">
                Görüşme: <strong><?= date('d.m.Y', strtotime($n['session_date'])) ?></strong>
            </div>
        </div>
        <div class="card-body">
            <div style="font-size:.9375rem;color:var(--text-primary);white-space:pre-line;line-height:1.6">
                <?= htmlspecialchars($n['note']) ?>
            </div>

            <?php if (!empty($n['action_taken'])): ?>
            <div style="margin-top:.875rem;padding:.75rem 1rem;background:var(--content-bg);border-left:3px solid var(--primary);border-radius:.375rem">
                <div class="text-xs fw-700 text-muted mb-1">Alınan Önlem / Önerilen Adımlar</div>
                <div class="text-sm" style="white-space:pre-line"><?= htmlspecialchars($n['action_taken']) ?></div>
            </div>
            <?php endif; ?>
        </div>
        <div class="card-footer d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem;font-size:.8125rem;color:var(--text-muted)">
            <span>
                Danışman: <strong><?= htmlspecialchars($n['counselor_name'] ?: 'Rehberlik Birimi') ?></strong>
            </span>
            <?php if ($hasFollow): ?>
            <span class="badge no-dot <?= $isUpcoming ? 'badge-amber' : 'badge-gray' ?>">
                Takip Tarihi: <?= date('d.m.Y', strtotime($n['follow_up_date'])) ?>
            </span>
            <?php else: ?>
            <span class="text-xs text-muted">Takip tarihi planlanmadı</span>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
