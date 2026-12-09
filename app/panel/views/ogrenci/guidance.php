<?php /* Öğrenci — Rehberlik Köşem */ ?>
<?php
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
    'bireysel'       => 'Bireysel',
    'grup'           => 'Grup',
    'veli_gorusmesi' => 'Veli Görüşmesi',
    'telefon'        => 'Telefon',
];
$todayTs = strtotime('today');
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Rehberlik Köşem</h1>
        <p>Rehber öğretmeniniz tarafından paylaşılan görüşme notları, hedefler ve takip tarihleri</p>
    </div>
    <div class="page-header-right">
        <a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-primary btn-sm">Danışmana Mesaj Yaz</a>
        <a href="<?= $base ?>/panel/ogrenci-panel" class="btn btn-secondary btn-sm">← Panele Dön</a>
    </div>
</div>

<?php if (empty($notes)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
        </svg>
        <h3>Henüz paylaşılan rehberlik notunuz yok</h3>
        <p>Rehberlik görüşmeleriniz sonrasında sizinle paylaşılan notlar ve hedefler burada listelenecektir.</p>
    </div>
</div>
<?php else: ?>

<div class="d-flex align-center justify-between mb-3">
    <span class="text-sm text-muted"><?= count($notes) ?> rehberlik kaydı</span>
</div>

<div style="display:flex;flex-direction:column;gap:1rem">
<?php foreach ($notes as $n):
    $catKey   = $n['category'] ?? 'diger';
    $catLabel = $catLabels[$catKey] ?? $catKey;
    $catColor = $catColors[$catKey] ?? 'gray';
    $typeKey  = $n['session_type'] ?? 'bireysel';
    $typeLabel = $typeLabels[$typeKey] ?? $typeKey;

    $followDate = $n['follow_up_date'] ?? null;
    $hasFollow  = !empty($followDate);
    $followTs   = $hasFollow ? strtotime($followDate) : null;
    $isUpcoming = $followTs !== null && $followTs >= $todayTs;
    $daysLeft   = $followTs !== null ? (int) round(($followTs - $todayTs) / 86400) : null;
?>
    <div class="card" style="<?= $isUpcoming ? 'border-left:4px solid var(--warning);' : '' ?>">
        <div class="card-header" style="flex-wrap:wrap;gap:.5rem">
            <div class="d-flex align-center" style="gap:.375rem;flex-wrap:wrap">
                <span class="badge badge-<?= $catColor ?> no-dot"><?= htmlspecialchars($catLabel) ?></span>
                <span class="badge badge-blue no-dot"><?= htmlspecialchars($typeLabel) ?></span>
            </div>
            <div class="text-sm text-muted nowrap">
                <?= !empty($n['session_date']) ? date('d.m.Y', strtotime($n['session_date'])) : '—' ?>
            </div>
        </div>
        <div class="card-body">
            <p class="text-sm" style="margin:0 0 .75rem;line-height:1.65;white-space:pre-line;color:var(--text-primary)"><?= htmlspecialchars($n['note'] ?? '') ?></p>

            <?php if (!empty($n['action_taken'])): ?>
            <div style="background:var(--content-bg);border-radius:var(--r-md);padding:.625rem .875rem;margin-bottom:.75rem">
                <div class="text-xs text-muted fw-600" style="margin-bottom:.2rem">Hedef / Alınan Önlem</div>
                <div class="text-sm" style="white-space:pre-line"><?= htmlspecialchars($n['action_taken']) ?></div>
            </div>
            <?php endif; ?>

            <div class="d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem;padding-top:.5rem;border-top:1px solid var(--border)">
                <span class="text-xs text-muted">
                    Danışman: <strong><?= trim((string) ($n['counselor_name'] ?? '')) !== '' ? htmlspecialchars(trim($n['counselor_name'])) : 'Rehberlik Birimi' ?></strong>
                </span>

                <?php if ($hasFollow): ?>
                    <?php if ($isUpcoming): ?>
                    <span class="badge badge-<?= $daysLeft <= 2 ? 'red' : 'amber' ?> no-dot" style="padding:.25rem .7rem">
                        Takip Tarihi: <?= date('d.m.Y', $followTs) ?>
                        <?= $daysLeft === 0 ? ' (Bugün)' : " ({$daysLeft} gün kaldı)" ?>
                    </span>
                    <?php else: ?>
                    <span class="badge badge-gray no-dot">
                        Takip Tarihi: <?= date('d.m.Y', $followTs) ?> (geçti)
                    </span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php endif; ?>
