<?php
/**
 * Süper Admin — Oturum Yönetimi & Kimliğe Bürünme (Impersonation)
 * GET  /panel/super-admin/oturumlar
 * POST /panel/super-admin/oturum/iptal
 * POST /panel/super-admin/oturum/tumunu-iptal
 * POST /panel/super-admin/impersonate/{id}
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Oturum Yönetimi &amp; Kullanıcı Görünümü (Impersonate)</h1>
            <p>Aktif Beni Hatırla oturum tokenlarını yönetin, son girişleri izleyin veya başka bir kullanıcı olarak test yapın</p>
        </div>
        <div class="page-header-right">
            <span class="badge badge-blue" style="padding:.45rem .85rem">
                <?= count($sessions) ?> aktif token
            </span>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <!-- Hızlı Kimliğe Bürünme Kartı -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Kullanıcı Olarak Gör (Impersonate)</h2>
            <span class="text-xs text-muted">İşlem denetim günlüğüne kaydedilir</span>
        </div>
        <div class="card-body">
            <?php if (empty($impersonateCandidates)): ?>
                <div class="text-sm text-muted">Geçiş yapılabilecek aktif kullanıcı bulunamadı.</div>
            <?php else: ?>
                <form data-buyuk-harf="hayir" method="POST" id="quickImpersonateForm"
                      action="<?= $e($base) ?>/panel/super-admin/impersonate/<?= (int) $impersonateCandidates[0]['id'] ?>"
                      onsubmit="return submitImpersonateForm(this)">
                    <?= CSRF::field() ?>
                    <div class="form-row cols-3" style="align-items:end">
                        <div class="form-group mb-0">
                            <label class="form-label" for="impUserSelect">Hedef Kullanıcı</label>
                            <select id="impUserSelect" class="form-control">
                                <?php foreach ($impersonateCandidates as $cand): ?>
                                    <option value="<?= (int) $cand['id'] ?>">
                                        <?= $e(trim(($cand['first_name'] ?? '') . ' ' . ($cand['last_name'] ?? ''))) ?>
                                        (<?= $e($cand['role_label'] ?: $cand['role_name']) ?> · <?= $e($cand['username']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label class="form-label" for="impReason">Gerekçe (Opsiyonel)</label>
                            <input type="text" id="impReason" name="reason" class="form-control" maxlength="200"
                                   placeholder="Örn: Veli ekranı doğrulaması">
                        </div>

                        <div class="form-group mb-0">
                            <button type="submit" class="btn btn-warning w-100">Kullanıcı Görünümüne Geç</button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Canlı (tarayıcı) oturumları -->
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Canlı Oturumlar (son 2 saat)</h2>
                <span class="text-xs text-muted">Şu an panelde aktif olan tarayıcı oturumları. İptal edilen kullanıcı bir sonraki istekte çıkış yapar.<?= isset($liveSessions) ? '' : ' (auth_hardening migrasyonu uygulanınca listelenir)' ?></span>
            </div>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kullanıcı</th><th>Rol</th><th>IP &amp; Cihaz</th><th>Giriş</th><th>Son Etkinlik</th><th class="text-right">İşlem</th></tr></thead>
                <tbody>
                <?php if (empty($liveSessions)): ?>
                    <tr><td colspan="6"><div class="empty-state"><p>Canlı oturum kaydı yok.</p></div></td></tr>
                <?php else: foreach ($liveSessions as $ls):
                    $ua = (string) ($ls['user_agent'] ?? '');
                ?>
                    <tr>
                        <td><div class="fw-600 text-sm"><?= $e(trim(($ls['first_name'] ?? '') . ' ' . ($ls['last_name'] ?? ''))) ?>
                            <?php if ((int) $ls['user_id'] === (int) $currentAdminId): ?><span class="badge badge-green no-dot">Siz</span><?php endif; ?></div>
                            <div class="text-xs text-muted"><code><?= $e($ls['username'] ?? '') ?></code></div></td>
                        <td><span style="display:inline-block;padding:.15rem .55rem;border-radius:999px;font-size:.72rem;font-weight:600;background:<?= $e($ls['color_hex'] ?? '#64748b') ?>22;color:<?= $e($ls['color_hex'] ?? '#64748b') ?>"><?= $e($ls['role_label'] ?? $ls['role_name'] ?? '—') ?></span></td>
                        <td><div class="text-xs fw-600"><?= $e($ls['ip_address'] ?? '—') ?></div><div class="text-xs text-muted" title="<?= $e($ua) ?>"><?= $e(mb_strlen($ua) > 48 ? mb_substr($ua, 0, 48) . '…' : ($ua ?: '—')) ?></div></td>
                        <td class="text-xs text-muted nowrap"><?= date('d.m.Y H:i', strtotime($ls['created_at'])) ?></td>
                        <td class="text-xs text-muted nowrap"><?= date('d.m.Y H:i', strtotime($ls['last_seen_at'])) ?></td>
                        <td class="text-right nowrap">
                            <?php if ((int) $ls['user_id'] !== (int) $currentAdminId): ?>
                            <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/oturum/iptal" class="sa-inline-form" onsubmit="return confirm('Bu canlı oturum sonlandırılsın mı?')">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="auth_session_id" value="<?= (int) $ls['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm sa-btn-xs">Sonlandır</button>
                            </form>
                            <?php else: ?><span class="text-xs text-muted">—</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Aktif Remember-Me Oturumları -->
    <div class="card">
        <div class="card-header" style="flex-wrap:wrap;gap:.75rem">
            <div>
                <h2 class="card-title">Aktif Remember-Me Tokenları (<code>user_sessions</code>)</h2>
                <span class="text-xs text-muted">Güvenlik gereği token değerleri maskelenmiş olarak gösterilir</span>
            </div>
            <?php if (!empty($sessions)): ?>
            <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/oturum/tumunu-iptal" class="sa-inline-form"
                  onsubmit="return confirm('Mevcut admin hesabınız dışındaki TÜM aktif Remember-Me oturumlarını iptal etmek istediğinize emin misiniz?')">
                <?= CSRF::field() ?>
                <button type="submit" class="btn btn-danger btn-sm">Diğer Tüm Oturumları İptal Et</button>
            </form>
            <?php endif; ?>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kullanıcı</th>
                        <th>Rol</th>
                        <th>IP &amp; Cihaz</th>
                        <th>Token</th>
                        <th>Son Kullanım</th>
                        <th>Bitiş</th>
                        <th class="text-right">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($sessions)): ?>
                    <tr><td colspan="7"><div class="empty-state"><p>Süresi dolmamış Remember-Me oturumu bulunmuyor.</p></div></td></tr>
                <?php else: foreach ($sessions as $s):
                    $ua      = (string) ($s['user_agent'] ?? '');
                    $uaShort = mb_strlen($ua) > 48 ? mb_substr($ua, 0, 48) . '…' : ($ua !== '' ? $ua : '—');
                ?>
                    <tr>
                        <td>
                            <div class="fw-600 text-sm">
                                <?= $e(trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''))) ?>
                                <?php if (!empty($s['is_current_device'])): ?>
                                    <span class="badge badge-green no-dot" style="margin-left:.25rem">Bu Cihaz</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-xs text-muted"><code><?= $e($s['username'] ?? '') ?></code></div>
                        </td>
                        <td>
                            <span style="display:inline-block;padding:.15rem .55rem;border-radius:999px;font-size:.72rem;font-weight:600;background:<?= $e($s['color_hex'] ?? '#64748b') ?>22;color:<?= $e($s['color_hex'] ?? '#64748b') ?>">
                                <?= $e($s['role_label'] ?? $s['role_name'] ?? '—') ?>
                            </span>
                        </td>
                        <td>
                            <div class="text-xs fw-600"><?= $e($s['ip_address'] ?? '—') ?></div>
                            <div class="text-xs text-muted" title="<?= $e($ua) ?>"><?= $e($uaShort) ?></div>
                        </td>
                        <td><code class="text-xs"><?= $e($s['token_prefix'] ?? '—') ?></code></td>
                        <td class="text-xs text-muted nowrap">
                            <?= !empty($s['last_used_at']) ? date('d.m.Y H:i', strtotime($s['last_used_at'])) : '—' ?>
                        </td>
                        <td class="text-xs text-muted nowrap">
                            <?= !empty($s['expires_at']) ? date('d.m.Y H:i', strtotime($s['expires_at'])) : '—' ?>
                        </td>
                        <td class="text-right nowrap">
                            <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/oturum/iptal" class="sa-inline-form"
                                  onsubmit="return confirm('Bu oturum tokenını iptal etmek istiyor musunuz?')">
                                <?= CSRF::field() ?>
                                <?php if (!empty($s['id'])): ?>
                                    <input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>">
                                <?php endif; ?>
                                <?php if (!empty($s['token_hash'])): ?>
                                    <input type="hidden" name="token_hash" value="<?= $e($s['token_hash']) ?>">
                                <?php endif; ?>
                                <button type="submit" class="btn btn-danger btn-sm sa-btn-xs">İptal Et</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Son Giriş Yapan Kullanıcılar -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Son Giriş Yapan Kullanıcılar</h2>
            <span class="text-xs text-muted">Son 25 aktif giriş</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kullanıcı</th>
                        <th>Rol</th>
                        <th>Durum</th>
                        <th>Son Giriş</th>
                        <th class="text-right">Hızlı Taklit</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recentUsers)): ?>
                    <tr><td colspan="5"><div class="empty-state"><p>Henüz giriş kaydı bulunmuyor.</p></div></td></tr>
                <?php else: foreach ($recentUsers as $ru): ?>
                    <tr>
                        <td>
                            <div class="fw-600 text-sm"><?= $e(trim(($ru['first_name'] ?? '') . ' ' . ($ru['last_name'] ?? ''))) ?></div>
                            <div class="text-xs text-muted"><code><?= $e($ru['username'] ?? '') ?></code></div>
                        </td>
                        <td>
                            <span style="display:inline-block;padding:.15rem .55rem;border-radius:999px;font-size:.72rem;font-weight:600;background:<?= $e($ru['color_hex'] ?? '#64748b') ?>22;color:<?= $e($ru['color_hex'] ?? '#64748b') ?>">
                                <?= $e($ru['role_label'] ?? $ru['role_name'] ?? '—') ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge badge-<?= ($ru['status'] ?? '') === 'active' ? 'green' : 'gray' ?>">
                                <?= $e($ru['status'] ?? '—') ?>
                            </span>
                        </td>
                        <td class="text-xs text-muted nowrap">
                            <?= !empty($ru['last_login_at']) ? date('d.m.Y H:i:s', strtotime($ru['last_login_at'])) : '—' ?>
                        </td>
                        <td class="text-right nowrap">
                            <?php if ((int) $ru['id'] !== (int) $currentAdminId && ($ru['role_name'] ?? '') !== 'admin' && ($ru['status'] ?? '') === 'active'): ?>
                                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/impersonate/<?= (int) $ru['id'] ?>" class="sa-inline-form"
                                      onsubmit="return confirm('<?= $e($ru['first_name'] . ' ' . $ru['last_name']) ?> olarak panele geçmek istiyor musunuz?')">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="reason" value="Süper Admin hızlı görünüm">
                                    <button type="submit" class="btn btn-secondary btn-sm sa-btn-xs">Olarak Gör</button>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-muted"><?= (int) $ru['id'] === (int) $currentAdminId ? 'Siz' : (($ru['role_name'] ?? '') === 'admin' ? 'Admin' : '—') ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
function submitImpersonateForm(form) {
    var sel = document.getElementById('impUserSelect');
    if (!sel || !sel.value) return false;
    var label = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text.trim() : 'seçili kullanıcı';
    form.action = '<?= $e($base) ?>/panel/super-admin/impersonate/' + encodeURIComponent(sel.value);
    return confirm('"' + label + '" görünümüne geçmek istediğinize emin misiniz?');
}
</script>
