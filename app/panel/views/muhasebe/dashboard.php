<?php /* Muhasebe Dashboard */ $limited = !empty($limited); ?>

<div class="stats-grid">
    <?php if (!$limited): ?>
    <div class="stat-card green">
        <div class="stat-card-icon green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
        <div class="stat-card-label">Bu Ay Tahsilat</div>
        <div class="stat-card-value">₺<?= number_format($monthlyIncome, 0, ',', '.') ?></div>
        <div class="stat-card-sub stat-trend-up">↑ Gelir</div>
    </div>
    <?php endif; ?>
    <div class="stat-card amber">
        <div class="stat-card-icon amber">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
        <div class="stat-card-label">Bekleyen Tahsilat</div>
        <div class="stat-card-value">₺<?= number_format($pendingTotal, 0, ',', '.') ?></div>
        <div class="stat-card-sub">Henüz ödenmedi</div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-icon red">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/></svg>
        </div>
        <div class="stat-card-label">Geciken (<?= $overdueCount ?>)</div>
        <div class="stat-card-value">₺<?= number_format($overdueTotal, 0, ',', '.') ?></div>
        <div class="stat-card-sub stat-trend-down">Acil takip</div>
    </div>
    <?php if (!$limited): ?>
    <div class="stat-card <?= $netMonth >= 0 ? 'blue' : 'red' ?>">
        <div class="stat-card-icon <?= $netMonth >= 0 ? 'blue' : 'red' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
        </div>
        <div class="stat-card-label">Bu Ay Net</div>
        <div class="stat-card-value">₺<?= number_format(abs($netMonth), 0, ',', '.') ?></div>
        <div class="stat-card-sub <?= $netMonth >= 0 ? 'stat-trend-up' : 'stat-trend-down' ?>">
            <?= $netMonth >= 0 ? '↑ Kâr' : '↓ Zarar' ?> (Gider: ₺<?= number_format($monthlyExpense, 0, ',', '.') ?>)
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="grid-21" style="gap:1rem">

    <!-- Son Ödemeler -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Son Tahsilat Kayıtları</h2>
            <a href="<?= $base ?>/panel/taksitler" class="btn btn-secondary btn-sm">Tüm Taksitler</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Öğrenci</th><th>Tutar</th><th>Yöntem</th><th>Vade</th><th>Tarih</th></tr>
                </thead>
                <tbody>
                <?php if (empty($recentPayments)): ?>
                    <tr><td colspan="5"><div class="empty-state"><p>Henüz ödeme kaydı yok.</p></div></td></tr>
                <?php else: foreach ($recentPayments as $p): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($p['student_name']) ?></strong></td>
                        <td class="fw-600" style="color:var(--success)">₺<?= number_format($p['amount_paid'], 2, ',', '.') ?></td>
                        <td><span class="badge badge-blue no-dot"><?= htmlspecialchars($p['payment_method'] ?? '—') ?></span></td>
                        <td class="text-muted"><?= date('d.m.Y', strtotime($p['due_date'])) ?></td>
                        <td class="text-muted nowrap"><?= htmlspecialchars(op_stamp((string) $p['payment_date'], (string) ($p['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Geciken Öğrenciler -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Geciken Öğrenciler</h2>
        </div>
        <?php if (empty($overdueStudents)): ?>
            <div class="empty-state"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="20 6 9 17 4 12"/></svg><h3>Gecikmiş ödeme yok!</h3></div>
        <?php else: foreach ($overdueStudents as $s): ?>
            <div class="list-item">
                <div class="avatar avatar-sm avatar-blue"><?= strtoupper(mb_substr($s['student_name'], 0, 1)) ?></div>
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($s['student_name']) ?></div>
                    <div class="list-item-sub"><?= $s['geciken_sayi'] ?> taksit · <?= $s['max_gun'] ?> gün gecikme</div>
                </div>
                <div class="list-item-right">
                    <span class="badge badge-red no-dot">₺<?= number_format($s['geciken_tutar'], 0, ',', '.') ?></span>
                </div>
            </div>
        <?php endforeach; endif; ?>
        <div class="card-footer">
            <a href="<?= $base ?>/panel/taksitler?durum=overdue" class="btn btn-danger btn-sm w-100">Gecikmişleri Görüntüle</a>
        </div>
    </div>

</div>
