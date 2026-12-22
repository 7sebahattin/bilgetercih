<?php
/**
 * Süper Admin — Çöp Kutusu (Pasif Kullanıcılar & Silinenler)
 * GET  /panel/super-admin/cop
 * POST /panel/super-admin/cop/geri-yukle         (eski soft-delete tabloları + pasif kullanıcı)
 * POST /panel/super-admin/cop/kalici-sil
 * POST /panel/super-admin/cop/kullanici-anonim   (v83)
 * POST /panel/super-admin/cop/oge-geri-al        (v84, trash_items)
 * POST /panel/super-admin/cop/oge-sil            (v84, trash_items)
 */
$userLinks       = $userLinks ?? [];
$linkCheckFailed = !empty($linkCheckFailed);
$anonymizedCount = (int) ($anonymizedCount ?? 0);
$deletedGroups   = $deletedGroups ?? [];
$deletedTotal    = (int) ($deletedTotal ?? 0);
$trashBinReady   = !empty($trashBinReady);
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Çöp Kutusu</h1>
            <p>Sistemde silinen kayıtlar burada 30 gün tutulur, sonra kendiliğinden kalıcı olarak silinir. Bu ekranı yalnız Süper Admin görür.</p>
        </div>
        <div class="page-header-right">
            <span class="badge badge-gray" style="padding:.45rem .85rem">
                <?= count($passiveUsers) ?> pasif kullanıcı · <?= $deletedTotal ?> silinmiş kayıt
            </span>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <?php if (!$trashBinReady): ?>
    <div class="alert alert-warning mb-0" style="align-items:center;justify-content:space-between;flex-wrap:wrap">
        <div>
            <strong>Çöp kutusu henüz kurulmadı.</strong>
            Migrasyon Merkezi'nde «Çöp Kutusu — Silinenler 30 Gün» kartını çalıştırın. Kart çalışana kadar silinen kayıtlar buraya gelmez, doğrudan silinir.
        </div>
        <a href="<?= $e($base) ?>/panel/super-admin/migrasyon" class="btn btn-warning btn-sm">Migrasyon Merkezine Git →</a>
    </div>
    <?php endif; ?>

    <?php if (!empty($missingSoftTables)): ?>
    <div class="alert alert-warning mb-0" style="align-items:center;justify-content:space-between;flex-wrap:wrap">
        <div>
            <strong>Soft-Delete Sütunları Eksik:</strong>
            Şu tablolarda henüz <code>deleted_at</code> kolonu bulunmuyor:
            <code><?= $e(implode(', ', array_keys($missingSoftTables))) ?></code>.
        </div>
        <a href="<?= $e($base) ?>/panel/super-admin/migrasyon" class="btn btn-warning btn-sm">Migrasyon Merkezine Git →</a>
    </div>
    <?php endif; ?>

    <!-- Pasif Kullanıcılar -->
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Pasif / İnaktif Kullanıcılar</h2>
                <span class="text-xs text-muted">Hiçbir kayda bağlı olmayan kullanıcı kalıcı silinebilir. Bağlı kaydı (ödeme, yoklama, şube kaydı…) olan kullanıcı silinmez, anonimleştirilir: adı, telefonu, kullanıcı adı ve e-postası silinir, giriş yapamaz, kayıtlarında «SİLİNMİŞ KULLANICI» görünür. Anonimleştirme geri alınamaz.</span>
                <?php if ($anonymizedCount > 0): ?>
                <span class="text-xs text-muted" style="display:block"><?= $anonymizedCount ?> anonimleştirilmiş hesap listede gösterilmiyor.</span>
                <?php endif; ?>
            </div>
            <span class="badge badge-gray no-dot"><?= count($passiveUsers) ?> kayıt</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Ad Soyad</th>
                        <th>Kullanıcı Adı</th>
                        <th>Rol</th>
                        <th>Durum</th>
                        <th>Son Güncelleme</th>
                        <th>Bağlı Kayıtlar</th>
                        <th class="text-right">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($passiveUsers)): ?>
                    <tr><td colspan="8"><div class="empty-state"><p>Pasif veya inaktif kullanıcı bulunmuyor.</p></div></td></tr>
                <?php else: foreach ($passiveUsers as $u): ?>
                    <tr>
                        <td class="text-xs text-muted"><?= (int) $u['id'] ?></td>
                        <td class="fw-600"><?= $e(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''))) ?></td>
                        <td><code><?= $e($u['username'] ?? '') ?></code></td>
                        <td>
                            <span style="display:inline-block;padding:.15rem .55rem;border-radius:999px;font-size:.72rem;font-weight:600;background:<?= $e($u['color_hex'] ?? '#64748b') ?>22;color:<?= $e($u['color_hex'] ?? '#64748b') ?>">
                                <?= $e($u['role_label'] ?? $u['role_name'] ?? '—') ?>
                            </span>
                        </td>
                        <td><span class="badge badge-gray"><?= $e($u['status']) ?></span></td>
                        <td class="text-xs text-muted nowrap"><?= !empty($u['updated_at']) ? date('d.m.Y H:i', strtotime($u['updated_at'])) : '—' ?></td>
                        <?php
                            $uid       = (int) $u['id'];
                            $links     = $userLinks[$uid] ?? null;
                            $blocking  = $links['blocking'] ?? [];
                            $known     = !$linkCheckFailed && $links !== null;
                            $canPurge  = $known && empty($blocking);
                            $reason    = $known ? UserPurge::reasonText($blocking) : 'Bağlı kayıtlar denetlenemedi';
                            $fullName  = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
                        ?>
                        <td class="text-xs">
                            <?php if (!$known): ?>
                                <span class="text-muted">Denetlenemedi</span>
                            <?php elseif ($canPurge): ?>
                                <span class="badge badge-green no-dot">Bağlı kayıt yok</span>
                            <?php else: ?>
                                <span class="text-muted"><?= $e($reason) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right nowrap">
                            <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/cop/geri-yukle" class="sa-inline-form"
                                  onsubmit="return confirm('Bu kullanıcıyı tekrar aktif duruma getirmek istediğinize emin misiniz?')">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="table" value="users">
                                <input type="hidden" name="id" value="<?= $uid ?>">
                                <button type="submit" class="btn btn-success btn-sm sa-btn-xs">Geri Yükle (Aktif Et)</button>
                            </form>
                            <?php if ($canPurge): ?>
                            <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/cop/kalici-sil" class="sa-inline-form"
                                  onsubmit="return confirm(<?= $e(json_encode('«' . $fullName . '» kullanıcısı kalıcı olarak silinecek. Bu işlem geri alınamaz. Emin misiniz?', JSON_UNESCAPED_UNICODE)) ?>)">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="table" value="users">
                                <input type="hidden" name="id" value="<?= $uid ?>">
                                <button type="submit" class="btn btn-danger btn-sm sa-btn-xs">Kalıcı Sil</button>
                            </form>
                            <?php else: ?>
                            <button type="button" class="btn btn-danger btn-sm sa-btn-xs" disabled
                                    title="<?= $e('Silinemez: ' . $reason) ?>">Kalıcı Sil</button>
                            <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/cop/kullanici-anonim" class="sa-inline-form"
                                  onsubmit="return confirm(<?= $e(json_encode('«' . $fullName . '» kullanıcısının adı, telefonu, kullanıcı adı ve e-postası silinecek; giriş yapamayacak ve kayıtlarında «SİLİNMİŞ KULLANICI» görünecek. Bu işlem geri alınamaz. Emin misiniz?', JSON_UNESCAPED_UNICODE)) ?>)">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="id" value="<?= $uid ?>">
                                <button type="submit" class="btn btn-warning btn-sm sa-btn-xs">Anonimleştir</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Silinenler (v84): modül başına bir kart -->
    <?php if (empty($deletedGroups)): ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Silinenler</h2>
                <span class="text-xs text-muted">Son 30 günde silinen kayıtlar modüllere göre burada listelenir</span>
            </div>
            <span class="badge badge-gray no-dot">0 kayıt</span>
        </div>
        <div class="empty-state"><p>Çöp kutusunda silinmiş kayıt bulunmuyor.</p></div>
    </div>
    <?php else: foreach ($deletedGroups as $gKey => $group): ?>
    <div class="card" id="cop-<?= $e($gKey) ?>">
        <div class="card-header">
            <div>
                <h2 class="card-title"><?= $e($group['label']) ?></h2>
                <span class="text-xs text-muted">Geri alınabilir ya da kalıcı silinebilir; 30 gün dolunca kendiliğinden silinir</span>
            </div>
            <span class="badge badge-amber no-dot"><?= count($group['rows']) ?> kayıt</span>
        </div>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead>
                    <tr>
                        <th>Kayıt</th>
                        <th>Silinme</th>
                        <th>Silen</th>
                        <th>Kalan</th>
                        <th class="text-right">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($group['rows'] as $row):
                    $isTrash  = ($row['source'] ?? '') === 'trash';
                    $daysLeft = max(0, (int) ($row['days_left'] ?? 0));
                    $title    = (string) ($row['title'] ?? '') !== '' ? (string) $row['title'] : ('#' . (int) $row['id']);
                    $restoreUrl = $base . ($isTrash ? '/panel/super-admin/cop/oge-geri-al' : '/panel/super-admin/cop/geri-yukle');
                    $purgeUrl   = $base . ($isTrash ? '/panel/super-admin/cop/oge-sil' : '/panel/super-admin/cop/kalici-sil');
                ?>
                    <tr>
                        <td data-label="Kayıt">
                            <div class="fw-600 text-sm"><?= $e($title) ?></div>
                            <?php if (($row['meta'] ?? '') !== ''): ?>
                                <div class="text-xs text-muted"><?= $e($row['meta']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-label="Silinme" class="text-xs text-muted nowrap">
                            <?= ($row['deleted_at'] ?? '') !== '' ? $e(date('d.m.Y H:i', strtotime((string) $row['deleted_at']))) : '—' ?>
                        </td>
                        <td data-label="Silen" class="text-xs text-muted"><?= ($row['deleted_by_name'] ?? '') !== '' ? $e($row['deleted_by_name']) : '—' ?></td>
                        <td data-label="Kalan" class="nowrap">
                            <span class="badge <?= $daysLeft <= 3 ? 'badge-red' : 'badge-gray' ?> no-dot"><?= $daysLeft ?> gün</span>
                        </td>
                        <td data-label="İşlemler" class="text-right nowrap">
                            <div class="d-flex gap-1" style="justify-content:flex-end;flex-wrap:wrap">
                                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($restoreUrl) ?>" class="sa-inline-form"
                                      onsubmit="return confirm('Bu kayıt geri alınsın mı?')">
                                    <?= CSRF::field() ?>
                                    <?php if ($isTrash): ?>
                                        <input type="hidden" name="item" value="<?= (int) $row['id'] ?>">
                                    <?php else: ?>
                                        <input type="hidden" name="table" value="<?= $e($row['table']) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <?php endif; ?>
                                    <button type="submit" class="btn btn-success btn-sm sa-btn-xs">Geri Al</button>
                                </form>

                                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($purgeUrl) ?>" class="sa-inline-form"
                                      onsubmit="return confirm('UYARI: Bu kayıt KALICI olarak silinecek ve geri alınamaz. Devam edilsin mi?')">
                                    <?= CSRF::field() ?>
                                    <?php if ($isTrash): ?>
                                        <input type="hidden" name="item" value="<?= (int) $row['id'] ?>">
                                    <?php else: ?>
                                        <input type="hidden" name="table" value="<?= $e($row['table']) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <?php endif; ?>
                                    <button type="submit" class="btn btn-danger btn-sm sa-btn-xs">Kalıcı Sil</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; endif; ?>

</div>
