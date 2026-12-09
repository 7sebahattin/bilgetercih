<?php /* Admin — Pasif Kullanıcılar */ ?>

<div class="d-flex justify-between align-center mb-4" style="flex-wrap:wrap;gap:.75rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Pasif Kullanıcılar</h1>
    <a href="<?= $base ?>/panel/admin/kullanicilar" class="btn btn-secondary btn-sm">← Aktif Kullanıcılara Dön</a>
</div>

<?php if (empty($users)): ?>
<div class="card">
    <div class="card-body" style="text-align:center;padding:3rem;color:var(--text-secondary)">
        <p style="font-size:1.1rem;margin-bottom:.5rem">Pasif kullanıcı bulunmuyor.</p>
        <p style="font-size:.85rem">Tüm kullanıcılar aktif durumda.</p>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Ad Soyad</th>
                    <th>Kullanıcı Adı</th>
                    <th>Rol</th>
                    <th>Pasifize Tarihi</th>
                    <th style="width:160px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
            <tr>
                <td class="text-muted text-sm"><?= $u['id'] ?></td>
                <td style="font-weight:600"><?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></td>
                <td class="text-sm text-muted"><?= htmlspecialchars($u['username']) ?></td>
                <td>
                    <span style="display:inline-block;padding:.15rem .55rem;border-radius:999px;
                                 font-size:.7rem;font-weight:600;
                                 background:<?= htmlspecialchars($u['color_hex'] ?? '#6b7280') ?>22;
                                 color:<?= htmlspecialchars($u['color_hex'] ?? '#6b7280') ?>">
                        <?= htmlspecialchars($u['role_label'] ?? '—') ?>
                    </span>
                </td>
                <td class="text-xs text-muted nowrap"><?= date('d.m.Y H:i', strtotime($u['updated_at'])) ?></td>
                <td>
                    <form method="post" action="<?= $base ?>/panel/admin/kullanici/<?= $u['id'] ?>/aktif" style="display:inline"
                          onsubmit="return confirm('Bu kullanıcıyı tekrar aktif etmek istediğinize emin misiniz?')">
                        <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">
                        <button type="submit" class="btn btn-xs" style="background:#dcfce7;color:#16a34a;border:1px solid #86efac;font-weight:600">
                            Aktif Et
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($page['total_pages'] > 1): ?>
    <?php $currentPage = (int) ($page['page'] ?? $page['current'] ?? 1); ?>
    <div class="card-footer d-flex justify-between align-center">
        <div class="text-sm text-muted">Toplam <?= $total ?> pasif kullanıcı</div>
        <div class="d-flex" style="gap:.375rem">
            <?php if ($currentPage > 1): ?>
            <a href="?sayfa=<?= $currentPage - 1 ?>" class="btn btn-secondary btn-sm">‹ Önceki</a>
            <?php endif; ?>
            <span class="btn btn-secondary btn-sm" style="cursor:default"><?= $currentPage ?> / <?= $page['total_pages'] ?></span>
            <?php if ($currentPage < $page['total_pages']): ?>
            <a href="?sayfa=<?= $currentPage + 1 ?>" class="btn btn-secondary btn-sm">Sonraki ›</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
