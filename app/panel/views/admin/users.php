<?php /* Admin — Kullanıcı Yönetimi */ ?>
<?php $sa_tab = 'users'; include APP_ROOT . '/app/panel/views/super_admin/_nav.php'; ?>
<div style="height:1.25rem"></div>

<div class="d-flex justify-between align-center mb-3" style="flex-wrap:wrap;gap:.75rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Kullanıcı Yönetimi</h1>
    <a href="<?= $base ?>/panel/super-admin/kullanici/yeni" class="btn btn-primary btn-sm">+ Yeni Kullanıcı</a>
</div>

<!-- Filtre Barı -->
<form method="GET" action="<?= $base ?>/panel/super-admin/kullanicilar" class="card mb-3" style="padding:.875rem 1rem">
    <div class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">

        <!-- Arama -->
        <div style="flex:1;min-width:200px">
            <label style="font-size:.75rem;font-weight:600;color:var(--text-muted);display:block;margin-bottom:.25rem">Ad / Kullanıcı Adı / E-posta / TC</label>
            <input type="text" name="ara" value="<?= htmlspecialchars($search) ?>"
                   placeholder="İsim, kullanıcı adı, e-posta veya TC ara..."
                   class="form-control">
        </div>

        <!-- Rol -->
        <div style="min-width:160px">
            <label style="font-size:.75rem;font-weight:600;color:var(--text-muted);display:block;margin-bottom:.25rem">Rol</label>
            <select name="rol" class="form-control">
                <option value="0">Tüm Roller</option>
                <?php foreach ($roles as $r): ?>
                <option value="<?= $r['id'] ?>" <?= $roleId == $r['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($r['label'] ?: $r['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Durum -->
        <div style="min-width:150px">
            <label style="font-size:.75rem;font-weight:600;color:var(--text-muted);display:block;margin-bottom:.25rem">Durum</label>
            <select name="durum" class="form-control">
                <option value="active"    <?= $statusFilter === 'active'    ? 'selected' : '' ?>>Aktif</option>
                <option value="passive"   <?= $statusFilter === 'passive'   ? 'selected' : '' ?>>Pasif <?= $passiveCount   ? "($passiveCount)"   : '' ?></option>
                <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Askıda <?= $suspendedCount ? "($suspendedCount)" : '' ?></option>
                <option value="all"       <?= $statusFilter === 'all'       ? 'selected' : '' ?>>Tümü</option>
            </select>
        </div>

        <!-- Butonlar -->
        <div class="d-flex" style="gap:.375rem;align-items:flex-end;flex-wrap:wrap">
            <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
            <?php if ($search !== '' || $roleId > 0 || $statusFilter !== 'active'): ?>
            <a href="<?= $base ?>/panel/super-admin/kullanicilar" class="btn btn-secondary btn-sm">Temizle</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sonuç özeti -->
    <?php if ($search !== '' || $roleId > 0 || $statusFilter !== 'active'): ?>
    <div style="margin-top:.625rem;font-size:.8rem;color:var(--text-muted)">
        <strong><?= $total ?></strong> kullanıcı bulundu
        <?php if ($search !== ''): ?> · "<em><?= htmlspecialchars($search) ?></em>" araması<?php endif; ?>
    </div>
    <?php endif; ?>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Ad Soyad</th>
                    <th>Kullanıcı Adı</th>
                    <th>E-posta</th>
                    <th>Rol</th>
                    <th>Durum</th>
                    <th>Kayıt</th>
                    <th style="width:320px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
            <tr>
                <td class="text-muted text-sm" data-label="#"><?= $u['id'] ?></td>
                <td style="font-weight:600" data-label="Ad Soyad"><?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></td>
                <td class="text-sm text-muted" data-label="Kullanıcı Adı"><?= htmlspecialchars($u['username']) ?></td>
                <td class="text-sm" data-label="E-posta"><?= htmlspecialchars($u['email'] ?? '—') ?></td>
                <td data-label="Rol">
                    <span style="display:inline-block;padding:.15rem .55rem;border-radius:999px;
                                 font-size:.7rem;font-weight:600;
                                 background:<?= htmlspecialchars($u['color_hex'] ?? '#6b7280') ?>22;
                                 color:<?= htmlspecialchars($u['color_hex'] ?? '#6b7280') ?>">
                        <?= htmlspecialchars($u['role_label'] ?? '—') ?>
                    </span>
                </td>
                <td data-label="Durum">
                    <?php if ($u['status'] === 'active'): ?>
                    <span style="color:#10b981;font-size:.75rem;font-weight:600">● Aktif</span>
                    <?php elseif ($u['status'] === 'suspended'): ?>
                    <span style="color:#ef4444;font-size:.75rem;font-weight:600">● Askıda</span>
                    <?php else: ?>
                    <span style="color:#6b7280;font-size:.75rem;font-weight:600">● Pasif</span>
                    <?php endif; ?>
                </td>
                <td class="text-xs text-muted nowrap" data-label="Kayıt"><?= date('d.m.Y', strtotime($u['created_at'])) ?></td>
                <td class="td-actions" data-label="İşlem">
                    <div class="d-flex align-center" style="gap:.3rem;flex-wrap:wrap">
                    <a href="<?= $base ?>/panel/super-admin/kullanici/<?= $u['id'] ?>" class="btn btn-secondary btn-xs">Düzenle</a>

                    <?php if (($u['status'] ?? '') === 'active' && (int) $u['id'] !== (int) Auth::id()): ?>
                    <button type="button" class="btn btn-success btn-xs" data-share-user="<?= (int) $u['id'] ?>"
                            data-share-name="<?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name'], ENT_QUOTES, 'UTF-8') ?>"
                            title="Yeni tek seferlik şifre oluştur ve WhatsApp'tan gönder">Şifre paylaş</button>
                    <?php endif; ?>

                    <?php if ($u['role_name'] !== 'admin'): ?>
                    <!-- YETKİ VER butonu — admin rolü hariç tüm kullanıcılara -->
                    <button class="btn btn-xs"
                            style="background:var(--t-amber-bg);color:var(--t-amber-fg);border:1px solid var(--t-amber-bd);font-weight:700"
                            onclick="openPermModal(<?= $u['id'] ?>,'<?= htmlspecialchars(addslashes($u['first_name'].' '.$u['last_name'])) ?>','<?= htmlspecialchars(addslashes($u['role_label'] ?? '')) ?>')">
                        🔑 Yetki Ver
                    </button>
                    <?php endif; ?>

                    <?php if (Auth::role() === 'admin' && ($u['status'] ?? '') === 'active' && ($u['role_name'] ?? '') !== 'admin'): ?>
                    <form method="post" action="<?= $base ?>/panel/super-admin/impersonate/<?= (int) $u['id'] ?>" style="display:inline"
                          onsubmit="return confirm(<?= htmlspecialchars(json_encode(($u['first_name'] . ' ' . $u['last_name']) . ' kullanıcısının gözüyle giriş yapmak istediğinize emin misiniz?', JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                        <?= CSRF::field() ?>
                        <button type="submit" class="btn btn-xs"
                                style="background:var(--t-blue-bg);color:var(--t-blue-fg);border:1px solid var(--t-blue-bd);font-weight:600"
                                title="Bu kullanıcının gözüyle paneli görüntüle">
                            👁️ Gözüyle Gör
                        </button>
                    </form>
                    <?php endif; ?>

                    <?php if ($u['status'] !== 'active'): ?>
                    <form method="post" action="<?= $base ?>/panel/super-admin/kullanici/<?= $u['id'] ?>/aktif" style="display:inline">
                        <?= CSRF::field() ?>
                        <button type="submit" class="btn btn-xs" style="background:var(--t-green-bg);color:#15803d;border:1px solid var(--t-green-bd)">Aktifleştir</button>
                    </form>
                    <?php endif; ?>

                    <?php if ($u['role_name'] !== 'admin' && $u['status'] === 'active'): ?>
                    <form method="post" action="<?= $base ?>/panel/super-admin/kullanici/<?= $u['id'] ?>" style="display:inline"
                          onsubmit="return confirm('Bu kullanıcıyı pasifize etmek istediğinize emin misiniz? Açık oturumları da kapanır.')">
                        <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">
                        <input type="hidden" name="_method"     value="DELETE">
                        <button type="submit" class="btn btn-xs" style="background:var(--t-red-bg);color:#dc2626;border:1px solid var(--t-red-bd)">Pasifize Et</button>
                    </form>
                    <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($page['total_pages'] > 1): ?>
    <?php
        $qBase = '?' . http_build_query(array_filter([
            'ara'   => $search,
            'rol'   => $roleId ?: null,
            'durum' => $statusFilter !== 'active' ? $statusFilter : null,
        ]));
        $qBase .= ($qBase === '?') ? 'sayfa=' : '&sayfa=';
    ?>
    <div class="card-footer d-flex justify-between align-center" style="flex-wrap:wrap;gap:.5rem">
        <div class="text-sm text-muted">Toplam <?= $total ?> kullanıcı</div>
        <div class="d-flex" style="gap:.375rem;flex-wrap:wrap">
            <?php if ($page['page'] > 1): ?>
            <a href="<?= $qBase . ($page['page'] - 1) ?>" class="btn btn-secondary btn-sm">‹ Önceki</a>
            <?php endif; ?>
            <?php for ($i = max(1, $page['page'] - 2); $i <= min($page['total_pages'], $page['page'] + 2); $i++): ?>
            <a href="<?= $qBase . $i ?>" class="btn btn-sm <?= $i === $page['page'] ? 'btn-primary' : 'btn-secondary' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($page['page'] < $page['total_pages']): ?>
            <a href="<?= $qBase . ($page['page'] + 1) ?>" class="btn btn-secondary btn-sm">Sonraki ›</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php include APP_ROOT . '/app/panel/views/admin/_password_share.php'; ?>

<!-- ══════════════════════════════════════════════════════════════
     🔑 YETKİ VER MODAL
     ══════════════════════════════════════════════════════════════ -->
<div id="permModal" class="modal-backdrop">
<div class="modal" style="max-width:680px;max-height:85vh;display:flex;flex-direction:column">

    <!-- Başlık -->
    <div class="modal-header" style="flex-shrink:0">
        <div>
            <h3 class="modal-title" style="display:flex;align-items:center;gap:.5rem">
                🔑 <span id="permModalTitle">Yetki Yönetimi</span>
            </h3>
            <p id="permModalRole" style="font-size:.8rem;color:var(--text-muted);margin-top:2px"></p>
        </div>
        <button class="modal-close" onclick="closePermModal()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
        </button>
    </div>

    <!-- Yükleniyor -->
    <div id="permLoading" style="padding:2.5rem;text-align:center;color:var(--text-muted)">
        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="1.5" style="animation:spin 1s linear infinite">
            <path d="M21 12a9 9 0 1 1-6.219-8.56"/>
        </svg>
        <p style="margin-top:.75rem;font-size:.9rem">Yetkiler yükleniyor…</p>
    </div>

    <!-- İçerik -->
    <div id="permContent" style="display:none;flex:1;overflow-y:auto;padding:1rem 1.25rem">
            <div style="display:flex;gap:.625rem;align-items:center;flex-wrap:wrap;margin-bottom:.75rem;font-size:.8125rem">
                <label for="permExpires" style="font-weight:600">⏱ Yeni verilen ekstra yetkilerin bitiş tarihi (isteğe bağlı):</label>
                <input type="date" id="permExpires" class="form-control" style="width:auto" min="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                <span class="text-muted">Boş bırakılırsa süresiz. Önceden verilmiş yetkilerin süresi korunur.</span>
            </div>

        <!-- Lejant -->
        <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:1rem;padding:.625rem .875rem;
                    background:var(--bg-secondary,#f8fafc);border-radius:8px;font-size:.78rem">
            <span style="display:flex;align-items:center;gap:.35rem">
                <span style="display:inline-block;width:14px;height:14px;background:var(--t-blue-bg);border:1.5px solid var(--t-cyan-bd);border-radius:3px"></span>
                Rolden geliyor
            </span>
            <span style="display:flex;align-items:center;gap:.35rem">
                <span style="display:inline-block;width:14px;height:14px;background:var(--t-green-bg);border:1.5px solid var(--t-green-bd);border-radius:3px"></span>
                Ekstra verildi (Grant)
            </span>
            <span style="display:flex;align-items:center;gap:.35rem">
                <span style="display:inline-block;width:14px;height:14px;background:var(--t-red-bg);border:1.5px solid #fca5a5;border-radius:3px"></span>
                Engellendi (Deny)
            </span>
        </div>

        <!-- Yetki Modülleri (JS tarafından doldurulur) -->
        <div id="permModules"></div>
    </div>

    <!-- Hata -->
    <div id="permError" style="display:none;padding:1.5rem;text-align:center;color:#dc2626"></div>

    <!-- Footer -->
    <div class="modal-footer" style="flex-shrink:0" id="permFooter">
        <button type="button" class="btn btn-secondary" onclick="closePermModal()">İptal</button>
        <button type="button" class="btn btn-primary" id="permSaveBtn"
                style="background:#854d0e;border-color:#854d0e;display:none"
                onclick="savePermissions()">
            💾 Yetkiler Kaydet
        </button>
    </div>
</div>
</div>

<style>
@keyframes spin { to { transform: rotate(360deg); } }

.perm-module {
    margin-bottom: 1.125rem;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 8px;
    overflow: hidden;
}
.perm-module-header {
    background: var(--bg-secondary, #f8fafc);
    padding: .5rem .875rem;
    font-size: .82rem;
    font-weight: 700;
    color: var(--text-primary, #1e293b);
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    display: flex;
    align-items: center;
    gap: .5rem;
}
.perm-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 2px;
    padding: 4px;
}
.perm-item {
    display: flex;
    align-items: center;
    gap: .5rem;
    padding: .45rem .625rem;
    border-radius: 5px;
    cursor: pointer;
    font-size: .82rem;
    transition: background .12s;
    user-select: none;
}
.perm-item.is-idle { opacity: .65; border-style: dashed; }
.perm-item:hover { background: rgba(0,0,0,.04); }
.perm-item.state-role    { background: var(--t-blue-bg); }
.perm-item.state-grant   { background: var(--t-green-bg); }
.perm-item.state-deny    { background: var(--t-red-bg); }
.perm-item input[type=checkbox] { width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb; flex-shrink: 0; }
.perm-badge {
    font-size: .65rem; font-weight: 700; padding: 1px 5px;
    border-radius: 999px; margin-left: auto; white-space: nowrap;
}
.perm-badge.rol    { background: var(--t-blue-bg); color: var(--t-blue-fg); }
.perm-badge.grant  { background: var(--t-green-bd); color: var(--t-green-fg); }
.perm-badge.deny   { background: var(--t-red-bd); color: var(--t-red-fg); }
</style>

<script>
const PERM_BASE  = '<?= $base ?>';
const CSRF_TOKEN = '<?= CSRF::token() ?>';

const MODULE_ICONS  = <?= json_encode(class_exists('PermissionCatalog', false) ? PermissionCatalog::MODULE_ICONS  : [], JSON_UNESCAPED_UNICODE) ?>;
const MODULE_LABELS = <?= json_encode(class_exists('PermissionCatalog', false) ? PermissionCatalog::MODULE_LABELS : [], JSON_UNESCAPED_UNICODE) ?>;
const ACTION_LABELS = <?= json_encode(class_exists('PermissionCatalog', false) ? PermissionCatalog::ACTION_LABELS : [], JSON_UNESCAPED_UNICODE) ?>;

let currentUserId  = null;
let permData       = null; // son fetch edilen veri

/* ── Modal aç ─────────────────────────────────────────────── */
function openPermModal(userId, userName, userRole) {
    currentUserId = userId;
    permData      = null;

    document.getElementById('permModalTitle').textContent = userName;
    document.getElementById('permModalRole').textContent  = userRole + ' rolü';
    document.getElementById('permLoading').style.display  = 'block';
    document.getElementById('permContent').style.display  = 'none';
    document.getElementById('permError').style.display    = 'none';
    document.getElementById('permSaveBtn').style.display  = 'none';
    document.getElementById('permModules').innerHTML      = '';
    document.getElementById('permModal').classList.add('open');

    fetch(PERM_BASE + '/panel/super-admin/kullanici/' + userId + '/yetkiler', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(async r => {
        const data = await r.json();
        if (!r.ok || data.error) throw new Error(data.error || 'Yetkiler yüklenemedi.');
        return data;
    })
    .then(data => {
        permData = data;
        renderPermissions(data);
        document.getElementById('permLoading').style.display = 'none';
        document.getElementById('permContent').style.display = 'block';
        document.getElementById('permSaveBtn').style.display = 'inline-flex';
    })
    .catch(err => {
        document.getElementById('permLoading').style.display = 'none';
        document.getElementById('permError').style.display   = 'block';
        document.getElementById('permError').textContent     = '⚠️ ' + err.message;
    });
}

/* ── Yetkileri render et ──────────────────────────────────── */
function renderPermissions(data) {
    const container = document.getElementById('permModules');
    let html = '';

    const roleSet  = new Set(data.role_perm_ids);
    const grantSet = new Set(data.user_grants);
    const denySet  = new Set(data.user_denies);

    for (const [module, perms] of Object.entries(data.grouped)) {
        // Hiçbir ekranın okumadığı yetki yalnız kayıtlı istisnası varsa gösterilir (kaldırılabilsin)
        const shown = perms.filter(p => !p.unused || grantSet.has(p.id) || denySet.has(p.id));
        if (!shown.length) continue;
        const icon  = MODULE_ICONS[module]  || '📋';
        const label = MODULE_LABELS[module] || module;

        html += `<div class="perm-module">
            <div class="perm-module-header">${icon} ${label}</div>
            <div class="perm-grid">`;

        for (const perm of shown) {
            const pid      = perm.id;
            const fromRole = roleSet.has(pid);
            const isGrant  = grantSet.has(pid);
            const isDeny   = denySet.has(pid);

            // Efektif durum: role var + deny yok → aktif
            const effectiveOn = (fromRole && !isDeny) || isGrant;

            let stateClass = '';
            let badge      = '';
            const exp = (data.user_expiry && data.user_expiry[pid]) ? ' ⏱ ' + data.user_expiry[pid] : '';
            if (isDeny)       { stateClass = 'state-deny';  badge = '<span class="perm-badge deny">Engel' + exp + '</span>'; }
            else if (isGrant) { stateClass = 'state-grant'; badge = '<span class="perm-badge grant">Ekstra' + exp + '</span>'; }
            else if (fromRole){ stateClass = 'state-role';  badge = '<span class="perm-badge rol">Rol</span>'; }

            const actionLbl = ACTION_LABELS[perm.action] || perm.action;
            const idle  = perm.effective === false;
            const lock  = idle && !effectiveOn && !isDeny;
            const title = perm.label + (idle ? ' · Bu kullanıcının rolünde etkisiz: açabildiği hiçbir ekran bu yetkiyi kullanmaz' : '');

            html += `<label class="perm-item ${stateClass}${idle ? ' is-idle' : ''}" title="${title}">
                <input type="checkbox"
                    class="perm-checkbox"
                    data-perm-id="${pid}"
                    data-from-role="${fromRole ? 1 : 0}"
                    data-was-grant="${isGrant ? 1 : 0}"
                    data-was-deny="${isDeny ? 1 : 0}"
                    ${effectiveOn ? 'checked' : ''} ${lock ? 'disabled' : ''}>
                <span style="flex:1">${actionLbl}${idle ? ' <small class="text-muted">(etkisiz)</small>' : ''}</span>
                ${badge}
            </label>`;
        }

        html += `</div></div>`;
    }

    container.innerHTML = html;

    // Checkbox değişince stil güncelle
    container.querySelectorAll('.perm-checkbox').forEach(cb => {
        cb.addEventListener('change', () => updateCheckboxStyle(cb));
    });
}

/* ── Checkbox değişince satır rengini güncelle ─────────────── */
function updateCheckboxStyle(cb) {
    const item     = cb.closest('.perm-item');
    const fromRole = cb.dataset.fromRole === '1';
    const checked  = cb.checked;

    item.classList.remove('state-role', 'state-grant', 'state-deny');
    const badge = item.querySelector('.perm-badge');
    if (badge) badge.remove();

    if (checked && fromRole) {
        item.classList.add('state-role');
        item.insertAdjacentHTML('beforeend', '<span class="perm-badge rol">Rol</span>');
    } else if (checked && !fromRole) {
        item.classList.add('state-grant');
        item.insertAdjacentHTML('beforeend', '<span class="perm-badge grant">Ekstra</span>');
    } else if (!checked && fromRole) {
        item.classList.add('state-deny');
        item.insertAdjacentHTML('beforeend', '<span class="perm-badge deny">Engel</span>');
    }
}

/* ── Kaydet ────────────────────────────────────────────────── */
async function savePermissions() {
    if (!permData) return;
    const btn = document.getElementById('permSaveBtn');
    btn.disabled = true;
    btn.textContent = 'Kaydediliyor…';
    const roleSet = new Set(permData.role_perm_ids);
    const grants  = [];
    const denies  = [];

    document.querySelectorAll('.perm-checkbox').forEach(cb => {
        const pid      = parseInt(cb.dataset.permId);
        const fromRole = cb.dataset.fromRole === '1';
        const checked  = cb.checked;

        if (checked && !fromRole) grants.push(pid);      // ekstra grant
        if (!checked && fromRole) denies.push(pid);      // rol deny
    });

    try {
        const res = await fetch(PERM_BASE + '/panel/super-admin/kullanici/' + currentUserId + '/yetkiler', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify({ grants, denies, expires_at: document.getElementById('permExpires').value || '' })
        });

        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.error || 'Kayıt başarısız.');

        closePermModal();

        // Toast
        const toast = document.createElement('div');
        toast.className = 'toast toast-success';
        toast.innerHTML = '✅ ' + data.message;
        document.getElementById('toastContainer').appendChild(toast);
        setTimeout(() => toast.remove(), 3500);

    } catch (err) {
        alert('Hata: ' + err.message);
    } finally {
        btn.disabled    = false;
        btn.textContent = '💾 Yetkiler Kaydet';
    }
}

/* ── Modal kapat ───────────────────────────────────────────── */
function closePermModal() {
    document.getElementById('permModal').classList.remove('open');
    currentUserId = null;
    permData      = null;
}

// Overlay tıklaması ile kapat
document.getElementById('permModal').addEventListener('click', function(e) {
    if (e.target === this) closePermModal();
});
</script>
