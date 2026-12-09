<?php /* Veli Dashboard */ ?>

<div class="card mb-4" style="background:linear-gradient(135deg,#0e7490,#0891b2);border:none;color:#fff">
    <div class="card-body d-flex align-center" style="gap:1rem">
        <div style="font-size:2.5rem">👨‍👩‍👦</div>
        <div>
            <div style="font-size:1.125rem;font-weight:700">Merhaba, <?= htmlspecialchars(Auth::user()['first_name'] ?? '') ?>!</div>
            <div style="opacity:.8;font-size:.875rem"><?= date_tr('d F Y') . ', ' . date_tr('l') ?></div>
        </div>
    </div>
</div>

<?php if (empty($students)): ?>
<div class="alert alert-warning">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
    <span>Hesabınıza bağlı öğrenci bulunamadı. Yönetici ile iletişime geçin.</span>
</div>
<?php else: ?>

<!-- Öğrenci Kartları -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.75rem;margin-bottom:1.5rem">
<?php foreach ($students as $s):
    $initials = mb_strtoupper(mb_substr($s['first_name'],0,1).mb_substr($s['last_name'],0,1));
?>
<a href="<?= $base ?>/panel/veli/ogrenci/<?= $s['id'] ?>" style="text-decoration:none">
    <div class="card" style="padding:1.125rem;cursor:pointer;transition:transform .15s;border-left:3px solid var(--primary)"
         onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform=''">
        <div class="d-flex align-center" style="gap:.75rem">
            <div style="width:44px;height:44px;border-radius:50%;background:#2563eb;color:#fff;
                        display:flex;align-items:center;justify-content:center;
                        font-weight:700;font-size:1rem;flex-shrink:0">
                <?php if (!empty($s['photo_path']) && file_exists(APP_ROOT.'/'.ltrim($s['photo_path'], '/'))): ?>
                <img src="<?= $base ?>/<?= htmlspecialchars(ltrim($s['photo_path'], '/')) ?>" alt=""
                     style="width:44px;height:44px;border-radius:50%;object-fit:cover">
                <?php else: ?>
                <?= $initials ?>
                <?php endif; ?>
            </div>
            <div>
                <div style="font-weight:700;font-size:.9375rem"><?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?></div>
                <?php if ($s['class_name']): ?>
                <div class="text-sm text-muted"><?= htmlspecialchars($s['class_name']) ?></div>
                <?php endif; ?>
                <?php if ($s['school_grade']): ?>
                <div class="text-xs text-muted"><?= htmlspecialchars($s['school_grade']) ?>. Sınıf<?= $s['school_name'] ? ' · '.htmlspecialchars($s['school_name']) : '' ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</a>
<?php endforeach; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid">

<!-- Sol: Yaklaşan Ödemeler -->
<div>
    <div class="card mb-4">
        <div class="card-header d-flex justify-between align-center">
            <h3 class="card-title">Yaklaşan Ödemeler</h3>
            <a href="<?= $base ?>/panel/veli/finans" class="btn btn-secondary btn-sm">Tümü</a>
        </div>
        <?php if (empty($upcomingPayments)): ?>
        <div class="card-body text-sm text-muted">Bekleyen ödeme yok. 🎉</div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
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
                    <td style="font-size:.8125rem;max-width:160px">
                        <?php if (!empty($p['student_name'])): ?>
                        <div class="text-xs" style="font-weight:600;color:var(--text-muted)"><?= htmlspecialchars($p['student_name']) ?></div>
                        <?php endif; ?>
                        <div><?= htmlspecialchars($p['service_description'] ?? '—') ?></div>
                    </td>
                    <td style="font-weight:700;white-space:nowrap">
                        <?= number_format($dueAmt, 2, ',', '.') ?> ₺
                        <?php if ($paidPart > 0): ?>
                        <div class="text-xs text-muted" style="font-weight:400">Toplam: <?= number_format((float)$p['amount'], 2, ',', '.') ?> ₺</div>
                        <?php endif; ?>
                    </td>
                    <td class="text-xs nowrap" style="color:<?= $isOverdue ? '#ef4444' : 'var(--text-muted)' ?>">
                        <?= date('d.m.Y', strtotime($p['due_date'])) ?>
                        <?= $isOverdue ? ' ⚠️' : '' ?>
                    </td>
                    <td>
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
<div>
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
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
</style>
