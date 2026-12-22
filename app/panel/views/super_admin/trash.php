<?php
/**
 * Süper Admin — Çöp Kutusu (Pasif Kullanıcılar & Soft-Delete Kayıtlar)
 * GET  /panel/super-admin/cop
 * POST /panel/super-admin/cop/geri-yukle
 * POST /panel/super-admin/cop/kalici-sil
 * POST /panel/super-admin/cop/kullanici-anonim   (v80)
 */
$userLinks       = $userLinks ?? [];
$linkCheckFailed = !empty($linkCheckFailed);
$anonymizedCount = (int) ($anonymizedCount ?? 0);
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Çöp Kutusu</h1>
            <p>Pasif kullanıcı hesapları ve soft-delete (deleted_at) ile kaldırılmış kayıtları geri yükleyin veya temizleyin</p>
        </div>
        <div class="page-header-right">
            <span class="badge badge-gray" style="padding:.45rem .85rem">
                <?= count($passiveUsers) ?> pasif kullanıcı · <?= count($softDeletedItems) ?> silinmiş kayıt
            </span>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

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

    <!-- Soft-Delete Kayıtlar -->
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Silinmiş Modül Kayıtları (Soft-Delete)</h2>
                <span class="text-xs text-muted">Duyurular, rehberlik notları, giderler, sınavlar ve sözleşmeler</span>
            </div>
            <span class="badge badge-amber no-dot"><?= count($softDeletedItems) ?> kayıt</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Modül / Tablo</th>
                        <th>ID</th>
                        <th>Kayıt Özeti</th>
                        <th>Silinme Tarihi</th>
                        <th>Silen</th>
                        <th class="text-right">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($softDeletedItems)): ?>
                    <tr><td colspan="6"><div class="empty-state"><p>Çöp kutusunda silinmiş modül kaydı bulunmuyor.</p></div></td></tr>
                <?php else: foreach ($softDeletedItems as $item): ?>
                    <tr>
                        <td>
                            <span class="badge badge-blue no-dot"><?= $e($item['table_label']) ?></span>
                            <div class="text-xs text-muted mt-1"><code><?= $e($item['table']) ?></code></div>
                        </td>
                        <td class="text-xs text-muted">#<?= (int) $item['id'] ?></td>
                        <td>
                            <div class="fw-600 text-sm"><?= $e($item['title']) ?></div>
                            <?php if ($item['meta'] !== ''): ?>
                                <div class="text-xs text-muted"><?= $e($item['meta']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-xs text-muted nowrap">
                            <?= $item['deleted_at'] !== '' ? date('d.m.Y H:i', strtotime($item['deleted_at'])) : '—' ?>
                        </td>
                        <td class="text-xs text-muted"><?= $item['deleted_by_name'] !== '' ? $e($item['deleted_by_name']) : '—' ?></td>
                        <td class="text-right nowrap">
                            <div class="d-flex gap-1" style="justify-content:flex-end;flex-wrap:wrap">
                                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/cop/geri-yukle" class="sa-inline-form">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="table" value="<?= $e($item['table']) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" class="btn btn-success btn-sm sa-btn-xs">Geri Yükle</button>
                                </form>

                                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/cop/kalici-sil" class="sa-inline-form"
                                      onsubmit="return confirm('UYARI: Bu kayıt veritabanından KALICI olarak silinecektir ve geri alınamaz. Devam etmek istiyor musunuz?')">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="table" value="<?= $e($item['table']) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm sa-btn-xs">Kalıcı Sil</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
