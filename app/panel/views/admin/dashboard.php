<?php /* Admin Dashboard */ ?>

<!-- KPI Kartları -->
<div class="stats-grid">
    <div class="stat-card blue">
        <div class="stat-card-icon blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
        <div class="stat-card-label">Toplam Kullanıcı</div>
        <div class="stat-card-value"><?= number_format($totalUsers) ?></div>
        <div class="stat-card-sub">Tüm aktif kullanıcılar</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-icon green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </div>
        <div class="stat-card-label">Aktif Öğrenci</div>
        <div class="stat-card-value"><?= number_format($totalStudents) ?></div>
        <div class="stat-card-sub">Kayıtlı öğrenci sayısı</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-icon amber">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
        <div class="stat-card-label">Bekleyen Taksit</div>
        <div class="stat-card-value"><?= number_format($pendingInstall) ?></div>
        <div class="stat-card-sub">Ödeme bekleyen kayıt</div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-icon red">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
        <div class="stat-card-label">Gecikmiş Taksit</div>
        <div class="stat-card-value"><?= number_format($overdueInstall) ?></div>
        <div class="stat-card-sub stat-trend-down">Acil takip gerekli</div>
    </div>
</div>

<div class="grid-21" style="gap:1rem">

    <!-- Son Loglar -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Son Sistem Aktiviteleri</h2>
            <a href="<?= $base ?>/panel/admin/loglar" class="btn btn-secondary btn-sm">Tümünü Gör</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kullanıcı</th>
                        <th>İşlem</th>
                        <th>Modül</th>
                        <th>Tarih</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="4">
                        <div class="empty-state"><p>Henüz log kaydı yok.</p></div>
                    </td></tr>
                <?php else: foreach ($logs as $log): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars(($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? $log['role_name'] ?? '—')) ?></strong></td>
                        <td>
                            <?php $actionColors = ['LOGIN'=>'green','LOGOUT'=>'gray','CREATE'=>'blue','UPDATE'=>'amber','DELETE'=>'red']; ?>
                            <span class="badge badge-<?= $actionColors[$log['action']] ?? 'gray' ?> no-dot">
                                <?= htmlspecialchars($log['action']) ?>
                            </span>
                        </td>
                        <td class="text-muted"><?= htmlspecialchars($log['module'] ?? '—') ?></td>
                        <td class="text-muted nowrap"><?= date('d.m H:i', strtotime($log['created_at'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Kullanıcı Dağılımı -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Kullanıcı Rolleri</h2>
        </div>
        <div class="card-body">
            <?php foreach ($users as $row): ?>
            <div style="margin-bottom:.875rem">
                <div class="d-flex align-center justify-between mb-1">
                    <span class="text-sm fw-600"><?= htmlspecialchars($row['label']) ?></span>
                    <span class="badge badge-blue no-dot"><?= $row['cnt'] ?></span>
                </div>
                <?php $pct = $totalUsers > 0 ? round($row['cnt']/$totalUsers*100) : 0; ?>
                <div class="progress">
                    <div class="progress-bar" style="width:<?= $pct ?>%;background:<?= htmlspecialchars($row['color_hex']) ?>"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="card-footer text-center">
            <a href="<?= $base ?>/panel/admin/kullanicilar" class="btn btn-primary btn-sm w-100">Kullanıcıları Yönet</a>
        </div>
    </div>

</div>
