<?php /* Veli Dashboard */ ?>
<?php
$base           = defined('APP_BASE') ? APP_BASE : '';
$linkedChildren = $linkedChildren ?? $students ?? [];
$activeChildId  = (int) ($activeChildId ?? ($linkedChildren[0]['id'] ?? 0));
?>

<div class="card mb-4" style="background:linear-gradient(135deg,#0e7490,#0891b2);border:none;color:#fff">
    <div class="card-body d-flex align-center justify-between" style="gap:1rem;flex-wrap:wrap">
        <div class="d-flex align-center" style="gap:1rem">
            <div style="font-size:2.5rem">👨‍👩‍👦</div>
            <div>
                <div style="font-size:1.125rem;font-weight:700">Merhaba, <?= htmlspecialchars(Auth::user()['first_name'] ?? '') ?>!</div>
                <div style="opacity:.85;font-size:.875rem"><?= date_tr('d F Y') . ', ' . date_tr('l') ?></div>
            </div>
        </div>
        <a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-sm" style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.32)">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            Kuruma / Öğretmene Mesaj
        </a>
    </div>
</div>

<?php if (empty($students)): ?>
<div class="alert alert-warning">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
    <span>Hesabınıza bağlı öğrenci bulunamadı. Yönetici ile iletişime geçin.</span>
</div>
<?php else: ?>

<?php
$veliTab = 'dashboard';
require __DIR__ . '/_child_switcher.php';
?>

<!-- Öğrenci Kartları -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:.75rem;margin-bottom:1.25rem">
<?php foreach ($students as $s):
    $sid      = (int) $s['id'];
    $initials = mb_strtoupper(mb_substr($s['first_name'], 0, 1) . mb_substr($s['last_name'], 0, 1));
    $absCnt   = (int) ($s['recent_absence_count'] ?? 0);
    $ovdCnt   = (int) ($s['overdue_installment_count'] ?? 0);
    $asgCnt   = (int) ($s['pending_assignment_count'] ?? 0);
?>
<a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>" style="text-decoration:none;color:inherit">
    <div class="card" style="padding:1.125rem;cursor:pointer;transition:transform .15s;border-left:3px solid <?= $sid === $activeChildId ? 'var(--primary)' : '#0891b2' ?>"
         onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform=''">
        <div class="d-flex align-center" style="gap:.75rem">
            <div style="width:44px;height:44px;border-radius:50%;background:#2563eb;color:#fff;
                        display:flex;align-items:center;justify-content:center;
                        font-weight:700;font-size:1rem;flex-shrink:0">
                <?php if (!empty($s['photo_path']) && file_exists(APP_ROOT . '/' . ltrim($s['photo_path'], '/'))): ?>
                <img src="<?= $base ?>/<?= htmlspecialchars(ltrim($s['photo_path'], '/')) ?>" alt=""
                     style="width:44px;height:44px;border-radius:50%;object-fit:cover">
                <?php else: ?>
                <?= htmlspecialchars($initials) ?>
                <?php endif; ?>
            </div>
            <div style="min-width:0;flex:1">
                <div style="font-weight:700;font-size:.9375rem" class="truncate"><?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?></div>
                <?php if (!empty($s['class_name'])): ?>
                <div class="text-sm text-muted"><?= htmlspecialchars($s['class_name']) ?></div>
                <?php endif; ?>
                <?php if (!empty($s['school_grade'])): ?>
                <div class="text-xs text-muted"><?= htmlspecialchars($s['school_grade']) ?>. Sınıf<?= !empty($s['school_name']) ? ' · ' . htmlspecialchars($s['school_name']) : '' ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($absCnt > 0 || $ovdCnt > 0 || $asgCnt > 0): ?>
        <div class="d-flex" style="gap:.375rem;flex-wrap:wrap;margin-top:.625rem;padding-top:.625rem;border-top:1px solid var(--border)">
            <?php if ($absCnt > 0): ?>
            <span class="badge badge-red no-dot" style="font-size:.6875rem"><?= $absCnt ?> Devamsızlık/Geç</span>
            <?php endif; ?>
            <?php if ($ovdCnt > 0): ?>
            <span class="badge badge-red no-dot" style="font-size:.6875rem"><?= $ovdCnt ?> Geciken Taksit</span>
            <?php endif; ?>
            <?php if ($asgCnt > 0): ?>
            <span class="badge badge-amber no-dot" style="font-size:.6875rem"><?= $asgCnt ?> Bekleyen Ödev</span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</a>
<?php endforeach; ?>
</div>

<!-- Hızlı Erişim Kartları -->
<?php
$quickLinks = [
    [
        'title' => 'Ders Programı',
        'sub'   => 'Haftalık ders saatleri',
        'url'   => $base . '/panel/veli/ogrenci/' . $activeChildId . '/program',
        'color' => 'blue',
        'icon'  => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    ],
    [
        'title' => 'Devamsızlık',
        'sub'   => 'Aylık yoklama detayları',
        'url'   => $base . '/panel/veli/ogrenci/' . $activeChildId . '/devamsizlik',
        'color' => 'red',
        'icon'  => '<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
    ],
    [
        'title' => 'Sınavlar',
        'sub'   => 'Net gelişim ve ders kırılımı',
        'url'   => $base . '/panel/veli/ogrenci/' . $activeChildId . '/sinavlar',
        'color' => 'amber',
        'icon'  => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
    ],
    [
        'title' => 'Rehberlik',
        'sub'   => 'Görüşme özetleri & takip',
        'url'   => $base . '/panel/veli/ogrenci/' . $activeChildId . '/rehberlik',
        'color' => 'purple',
        'icon'  => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
    ],
    [
        'title' => 'Kuruma / Öğretmene Mesaj',
        'sub'   => 'Öğretmen ve idare ile iletişim',
        'url'   => $base . '/panel/mesaj/yeni',
        'color' => 'cyan',
        'icon'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    ],
];
?>
<div class="veli-quick-grid mb-4">
    <?php foreach ($quickLinks as $ql): ?>
    <a href="<?= htmlspecialchars($ql['url']) ?>" class="veli-quick-card">
        <div class="stat-card-icon <?= $ql['color'] ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><?= $ql['icon'] ?></svg>
        </div>
        <div style="min-width:0">
            <div style="font-weight:700;font-size:.875rem;color:var(--text-primary)"><?= htmlspecialchars($ql['title']) ?></div>
            <div class="text-xs text-muted"><?= htmlspecialchars($ql['sub']) ?></div>
        </div>
    </a>
    <?php endforeach; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid">

<!-- Sol: Yaklaşan Ödemeler -->
<div style="min-width:0">
    <div class="card mb-4">
        <div class="card-header d-flex justify-between align-center">
            <h3 class="card-title">Yaklaşan Ödemeler</h3>
            <a href="<?= $base ?>/panel/veli/finans?cocuk=<?= $activeChildId ?>" class="btn btn-secondary btn-sm">Tümü</a>
        </div>
        <?php if (empty($upcomingPayments)): ?>
        <div class="card-body text-sm text-muted">Bekleyen ödeme yok. 🎉</div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead><tr><th>Hizmet</th><th>Tutar</th><th>Son Tarih</th><th>Durum</th></tr></thead>
                <tbody>
                <?php foreach ($upcomingPayments as $p):
                    $isOverdue = $p['status'] === 'overdue';
                    $paidPart  = (float) ($p['paid_amount'] ?? 0);
                    $dueAmt    = isset($p['remaining_due'])
                        ? (float) $p['remaining_due']
                        : max(0.0, (float) $p['amount'] - $paidPart);
                    $statusLabels = [
                        'pending' => ['Bekliyor', '#f59e0b', '#fffbeb'],
                        'partial' => ['Kısmi',    '#2563eb', '#eff6ff'],
                        'overdue' => ['Gecikmiş', '#ef4444', '#fef2f2'],
                    ];
                    [$label, $color, $bg] = $statusLabels[$p['status']] ?? ['—', '#6b7280', '#f9fafb'];
                ?>
                <tr style="<?= $isOverdue ? 'background:#fef2f2' : '' ?>">
                    <td data-label="Hizmet" style="font-size:.8125rem;max-width:180px">
                        <?php if (!empty($p['student_name'])): ?>
                        <div class="text-xs" style="font-weight:600;color:var(--text-muted)"><?= htmlspecialchars($p['student_name']) ?></div>
                        <?php endif; ?>
                        <div><?= htmlspecialchars($p['service_description'] ?? '—') ?></div>
                    </td>
                    <td data-label="Tutar" style="font-weight:700;white-space:nowrap">
                        <?= number_format($dueAmt, 2, ',', '.') ?> ₺
                        <?php if ($paidPart > 0): ?>
                        <div class="text-xs text-muted" style="font-weight:400">Toplam: <?= number_format((float)$p['amount'], 2, ',', '.') ?> ₺</div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Son Tarih" class="text-xs nowrap" style="color:<?= $isOverdue ? '#ef4444' : 'var(--text-muted)' ?>">
                        <?= date('d.m.Y', strtotime($p['due_date'])) ?>
                        <?= $isOverdue ? ' ⚠️' : '' ?>
                    </td>
                    <td data-label="Durum">
                        <span style="display:inline-block;padding:.15rem .5rem;border-radius:999px;
                                     font-size:.7rem;font-weight:600;color:<?= $color ?>;background:<?= $bg ?>">
                            <?= $label ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Bildirimler -->
    <?php if (!empty($notifications)): ?>
    <div class="card">
        <div class="card-header d-flex justify-between align-center">
            <h3 class="card-title">Yeni Bildirimler</h3>
            <span style="background:#ef4444;color:#fff;border-radius:999px;padding:.1rem .5rem;font-size:.75rem;font-weight:700">
                <?= count($notifications) ?>
            </span>
        </div>
        <?php foreach ($notifications as $n): ?>
        <div style="padding:.75rem 1.25rem;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem">
            <div>
                <div style="font-weight:600;font-size:.875rem"><?= htmlspecialchars($n['title']) ?></div>
                <?php if ($n['body']): ?>
                <div class="text-xs text-muted" style="margin-top:.125rem"><?= htmlspecialchars(mb_substr($n['body'], 0, 80)) ?><?= mb_strlen($n['body']) > 80 ? '…' : '' ?></div>
                <?php endif; ?>
            </div>
            <div class="text-xs text-muted nowrap"><?= date('d.m H:i', strtotime($n['created_at'])) ?></div>
        </div>
        <?php endforeach; ?>
        <div style="padding:.75rem 1.25rem">
            <a href="<?= $base ?>/panel/bildirimler" class="btn btn-secondary btn-sm" style="width:100%;text-align:center">Tüm Bildirimleri Gör</a>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Sağ: Son Duyurular -->
<div style="min-width:0">
    <div class="card">
        <div class="card-header d-flex justify-between align-center">
            <h3 class="card-title">Son Duyurular</h3>
            <a href="<?= $base ?>/panel/duyurular" class="btn btn-secondary btn-sm">Tümü</a>
        </div>
        <?php if (empty($announcements)): ?>
        <div class="card-body text-sm text-muted">Henüz duyuru yok.</div>
        <?php else: ?>
        <?php foreach ($announcements as $ann): ?>
        <a href="<?= $base ?>/panel/duyuru/<?= $ann['id'] ?>" style="text-decoration:none;color:inherit">
            <div style="padding:.875rem 1.25rem;border-bottom:1px solid var(--border);
                        transition:background .12s" onmouseover="this.style.background='var(--surface-2,#f8fafc)'" onmouseout="this.style.background=''">
                <div style="font-weight:600;font-size:.875rem;margin-bottom:.125rem"><?= htmlspecialchars($ann['title']) ?></div>
                <div class="text-xs text-muted"><?= date('d.m.Y', strtotime($ann['published_at'])) ?></div>
            </div>
        </a>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

</div><!-- /two-col-grid -->

<?php endif; ?>

<style>
.veli-quick-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(195px, 1fr));
    gap: .75rem;
}
.veli-quick-card {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .875rem 1rem;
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
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
</style>
