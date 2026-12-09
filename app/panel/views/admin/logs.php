<?php /* Admin — Sistem Logları */ ?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Sistem Logları</h1>

<div class="card">
    <?php if (empty($logs)): ?>
    <div class="card-body text-sm text-muted">Log kaydı bulunamadı.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Zaman</th>
                    <th>Kullanıcı</th>
                    <th>İşlem</th>
                    <th>Tablo</th>
                    <th>Kayıt ID</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $log):
                $actionColors = [
                    'create' => '#10b981',
                    'update' => '#f59e0b',
                    'delete' => '#ef4444',
                    'login'  => '#2563eb',
                    'logout' => '#6b7280',
                ];
                $color = $actionColors[strtolower($log['action'] ?? '')] ?? '#6b7280';
            ?>
            <tr>
                <td class="text-xs text-muted nowrap"><?= date('d.m.Y H:i:s', strtotime($log['created_at'])) ?></td>
                <td class="text-sm">
                    <?php if ($log['first_name']): ?>
                    <?= htmlspecialchars($log['first_name'].' '.$log['last_name']) ?>
                    <?php else: ?>
                    <span class="text-muted">Sistem</span>
                    <?php endif; ?>
                </td>
                <td>
                    <span style="display:inline-block;padding:.1rem .45rem;border-radius:999px;
                                 font-size:.7rem;font-weight:700;text-transform:uppercase;
                                 background:<?= $color ?>22;color:<?= $color ?>">
                        <?= htmlspecialchars($log['action'] ?? '—') ?>
                    </span>
                </td>
                <td class="text-xs text-muted"><?= htmlspecialchars($log['table_name'] ?? '—') ?></td>
                <td class="text-xs text-muted"><?= $log['record_id'] ?? '—' ?></td>
                <td class="text-xs text-muted"><?= htmlspecialchars($log['ip_address'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
