<?php
/**
 * Roller & Yetkiler — Rol bazlı yetki matrisi
 * GET  /panel/admin/roller
 * POST /panel/admin/rol/{id}/yetkiler
 */
$base       = defined('APP_BASE') ? APP_BASE : '';
$activeRole = isset($_GET['rol']) ? (int)$_GET['rol'] : ($roles[0]['id'] ?? 0);

// Eylem sütunları (sabit sıra)
$actionCols = ['read','create','update','delete','export','print'];
$actionLabels = [
    'read'   => 'Görüntüle',
    'create' => 'Ekle',
    'update' => 'Düzenle',
    'delete' => 'Sil',
    'export' => 'Dışa Aktar',
    'print'  => 'Yazdır',
];

// Aktif rolü bul
$currentRole = null;
foreach ($roles as $r) {
    if ((int)$r['id'] === $activeRole) { $currentRole = $r; break; }
}
if (!$currentRole && !empty($roles)) {
    $currentRole = $roles[0];
    $activeRole  = (int)$currentRole['id'];
}

// Aktif rolün yetki seti: [perm_id => true]
$activePerms = $rolePermMap[$activeRole] ?? [];

// Modüldeki eylemler için perm_id hızlı erişim: ['module_action' => id]
$permIndex = [];
foreach ($grouped as $mod => $perms) {
    foreach ($perms as $p) {
        $permIndex[$p['module'] . '_' . $p['action']] = (int)$p['id'];
    }
}

$csrfToken = \CSRF::token();
?>

<style>
/* ── Rol sekmeleri ── */
.role-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:24px}
.role-tab{padding:7px 18px;border-radius:8px;border:2px solid var(--border,#e2e8f0);background:#fff;
          color:var(--text-secondary,#475569);font-size:.875rem;font-weight:500;cursor:pointer;
          text-decoration:none;transition:all .15s}
.role-tab:hover{border-color:var(--primary,#2563eb);color:var(--primary,#2563eb)}
.role-tab.active{background:var(--primary,#2563eb);border-color:var(--primary,#2563eb);color:#fff}

/* ── Yetki matrisi ── */
.perm-matrix{width:100%;border-collapse:collapse;font-size:.85rem}
.perm-matrix th,.perm-matrix td{padding:9px 12px;border-bottom:1px solid var(--border,#e2e8f0);text-align:center}
.perm-matrix th{background:#f8fafc;font-weight:600;font-size:.78rem;text-transform:uppercase;
                letter-spacing:.04em;color:var(--text-secondary,#475569);white-space:nowrap}
.perm-matrix th.mod-col{text-align:left;min-width:180px}
.perm-matrix td.mod-name{text-align:left;font-weight:600;color:var(--text-primary,#0f172a)}
.perm-matrix tr:last-child td{border-bottom:none}
.perm-matrix tbody tr:hover td{background:rgba(37,99,235,.04)}

/* Checkbox custom toggle */
.perm-cb{
  appearance:none;-webkit-appearance:none;
  width:22px;height:22px;border-radius:6px;
  border:2px solid var(--border,#e2e8f0);background:#fff;
  cursor:pointer;position:relative;vertical-align:middle;
  transition:all .15s;display:inline-block;
}
.perm-cb:checked{background:var(--primary,#2563eb);border-color:var(--primary,#2563eb)}
.perm-cb:checked::after{
  content:'';position:absolute;left:5px;top:2px;
  width:8px;height:12px;border:2px solid #fff;
  border-top:none;border-left:none;
  transform:rotate(45deg)
}
.perm-cb:disabled{opacity:.35;cursor:default}
.perm-cb:not(:disabled):hover{border-color:var(--primary,#2563eb)}

/* N/A cell */
.na-cell{color:#cbd5e1;font-size:1rem;user-select:none}

/* Toplu seçim satırı */
.bulk-row td{background:#f8fafc!important;font-size:.8rem;color:var(--text-secondary,#475569)}

/* Kaydet butonu alanı */
.matrix-footer{margin-top:20px;display:flex;align-items:center;gap:12px}

/* Bilgi bandı */
.role-info-bar{display:flex;align-items:center;gap:10px;margin-bottom:18px;
               padding:10px 16px;background:#f1f5f9;border-radius:8px;
               border-left:4px solid var(--primary,#2563eb);font-size:.875rem;color:var(--text-primary,#0f172a)}
.role-info-bar strong{color:var(--primary,#2563eb)}

/* Toast */
#roleToast{position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:8px;
           color:#fff;font-size:.875rem;z-index:9999;opacity:0;transition:opacity .3s;pointer-events:none}
#roleToast.show{opacity:1}
#roleToast.ok{background:#10b981}
#roleToast.err{background:#ef4444}
</style>

<!-- Başlık -->
<div class="page-header">
  <div>
    <h1 class="page-title"><?= htmlspecialchars($page_title) ?></h1>
    <p class="page-subtitle">Rol başına modül yetkilerini toplu olarak yönetin</p>
  </div>
</div>

<!-- Rol sekmeleri -->
<div class="role-tabs">
<?php foreach ($roles as $r): ?>
  <a href="?rol=<?= $r['id'] ?>"
     class="role-tab <?= (int)$r['id'] === $activeRole ? 'active' : '' ?>">
    <?= htmlspecialchars($r['label'] ?? $r['name']) ?>
  </a>
<?php endforeach; ?>
</div>

<?php if (!$currentRole): ?>
  <div class="alert alert-info">Henüz yönetilebilecek rol bulunmuyor.</div>
<?php else: ?>

<!-- Aktif rol bilgi bandı -->
<div class="role-info-bar">
  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
       style="color:var(--primary-color);flex-shrink:0">
    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
  </svg>
  <span>Düzenleniyor: <strong><?= htmlspecialchars($currentRole['label'] ?? $currentRole['name']) ?></strong>
  &nbsp;—&nbsp; Aşağıdaki seçimler yalnızca bu rol için geçerlidir. Bireysel kullanıcı istisnaları Kullanıcılar sayfasından verilir.</span>
</div>

<!-- Yetki matrisi formu -->
<div class="card">
  <div class="card-body" style="padding:0;overflow-x:auto">
  <form method="POST"
        action="<?= $base ?>/panel/admin/rol/<?= $activeRole ?>/yetkiler"
        id="rolePermForm">
    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

    <table class="perm-matrix">
      <thead>
        <tr>
          <th class="mod-col">Modül</th>
          <?php foreach ($actionCols as $act): ?>
            <th><?= $actionLabels[$act] ?></th>
          <?php endforeach; ?>
          <th>Tümünü Seç</th>
        </tr>
        <!-- Toplu sütun seçimi -->
        <tr class="bulk-row">
          <td style="text-align:left;font-size:.8rem;color:var(--text-secondary)">Sütun toplu seçim</td>
          <?php foreach ($actionCols as $act): ?>
            <td>
              <input type="checkbox" class="perm-cb col-toggle"
                     data-action="<?= $act ?>"
                     title="Tüm '<?= $actionLabels[$act] ?>' yetkilerini aç/kapa"
                     <?= (function() use ($act, $actionCols, $permIndex, $grouped, $activePerms) {
                           // Bu sütundaki tüm mevcut perm'lar seçili mi?
                           $total = $checked = 0;
                           foreach ($grouped as $mod => $perms) {
                               foreach ($perms as $perm) {
                                   if ($perm['action'] === $act) {
                                       $total++;
                                       if (!empty($activePerms[$perm['id']])) $checked++;
                                   }
                               }
                           }
                           return ($total > 0 && $total === $checked) ? 'checked' : '';
                         })() ?>>
            </td>
          <?php endforeach; ?>
          <td></td>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($grouped as $module => $perms):
        $modLabel = $moduleLabels[$module] ?? ucfirst($module);
        // Bu modüldeki mevcut eylemler
        $modActions = [];
        foreach ($perms as $perm) { $modActions[$perm['action']] = $perm; }
        // Modüldeki seçili sayı
        $modTotal   = count($modActions);
        $modChecked = 0;
        foreach ($modActions as $perm) {
            if (!empty($activePerms[$perm['id']])) $modChecked++;
        }
      ?>
        <tr data-module="<?= $module ?>">
          <td class="mod-name"><?= htmlspecialchars($modLabel) ?></td>
          <?php foreach ($actionCols as $act):
            if (!isset($modActions[$act])): ?>
              <td class="na-cell">—</td>
            <?php else:
              $perm = $modActions[$act]; ?>
              <td>
                <input type="checkbox"
                       class="perm-cb row-cb"
                       name="permissions[]"
                       value="<?= $perm['id'] ?>"
                       data-module="<?= $module ?>"
                       data-action="<?= $act ?>"
                       title="<?= htmlspecialchars($perm['label'] ?? ($modLabel . ' — ' . $actionLabels[$act])) ?>"
                       <?= !empty($activePerms[$perm['id']]) ? 'checked' : '' ?>>
              </td>
            <?php endif; ?>
          <?php endforeach; ?>
          <!-- Satır toplu seçim -->
          <td>
            <input type="checkbox" class="perm-cb row-toggle"
                   data-module="<?= $module ?>"
                   title="<?= htmlspecialchars($modLabel) ?> — tümünü seç"
                   <?= ($modTotal > 0 && $modTotal === $modChecked) ? 'checked' : '' ?>>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <!-- Kaydet -->
    <div class="matrix-footer" style="padding:16px 20px">
      <button type="submit" class="btn btn-primary" id="saveRoleBtn">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:6px">
          <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
          <polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
        </svg>
        Yetkileri Kaydet
      </button>
      <span id="saveStatus" style="font-size:.875rem;color:var(--text-secondary)"></span>
    </div>

  </form>
  </div><!-- card-body -->
</div><!-- card -->

<?php endif; ?>

<!-- Toast bildirimi -->
<div id="roleToast"></div>

<script>
(function () {
  /* ── Satır toplu seçim (row-toggle) ── */
  document.querySelectorAll('.row-toggle').forEach(function (tog) {
    tog.addEventListener('change', function () {
      const mod = this.dataset.module;
      document.querySelectorAll('.row-cb[data-module="' + mod + '"]')
        .forEach(function (cb) { cb.checked = tog.checked; });
      syncColToggles();
    });
  });

  /* ── Sütun toplu seçim (col-toggle) ── */
  document.querySelectorAll('.col-toggle').forEach(function (tog) {
    tog.addEventListener('change', function () {
      const act = this.dataset.action;
      document.querySelectorAll('.row-cb[data-action="' + act + '"]')
        .forEach(function (cb) { cb.checked = tog.checked; });
      syncRowToggles();
    });
  });

  /* ── Tekil checkbox → toggle'ları güncelle ── */
  document.querySelectorAll('.row-cb').forEach(function (cb) {
    cb.addEventListener('change', function () {
      syncRowToggles();
      syncColToggles();
    });
  });

  function syncRowToggles() {
    document.querySelectorAll('.row-toggle').forEach(function (tog) {
      const mod  = tog.dataset.module;
      const all  = document.querySelectorAll('.row-cb[data-module="' + mod + '"]');
      const chk  = document.querySelectorAll('.row-cb[data-module="' + mod + '"]:checked');
      tog.checked       = all.length > 0 && all.length === chk.length;
      tog.indeterminate = chk.length > 0 && chk.length < all.length;
    });
  }

  function syncColToggles() {
    document.querySelectorAll('.col-toggle').forEach(function (tog) {
      const act = tog.dataset.action;
      const all = document.querySelectorAll('.row-cb[data-action="' + act + '"]');
      const chk = document.querySelectorAll('.row-cb[data-action="' + act + '"]:checked');
      tog.checked       = all.length > 0 && all.length === chk.length;
      tog.indeterminate = chk.length > 0 && chk.length < all.length;
    });
  }

  /* İlk yüklemede indeterminate durumlarını ayarla */
  syncRowToggles();
  syncColToggles();

  /* ── Form submit: AJAX ile gönder ── */
  const roleForm = document.getElementById('rolePermForm');
  let toastTimer = null;
  if (roleForm) {
    roleForm.addEventListener('submit', function (e) {
      e.preventDefault();
      const btn    = document.getElementById('saveRoleBtn');
      const status = document.getElementById('saveStatus');
      btn.disabled = true;
      btn.textContent = 'Kaydediliyor…';

      const formData = new FormData(this);
      fetch(this.action, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': formData.get('_csrf_token') || ''
        }
      })
        .then(async function (r) {
          if (r.redirected) {
            throw new Error('Oturum süresi dolmuş veya yetkisiz yönlendirme.');
          }
          const ct = r.headers.get('content-type') || '';
          if (!ct.includes('application/json')) {
            throw new Error('Beklenmeyen sunucu yanıtı (' + r.status + ').');
          }
          const data = await r.json();
          if (!r.ok || !data || data.success !== true) {
            throw new Error((data && (data.error || data.message)) || 'Kayıt sırasında hata oluştu.');
          }
          showToast(data.message || 'Yetkiler başarıyla kaydedildi.', 'ok');
          status.textContent = '✓ Kaydedildi';
          status.style.color = '#10b981';
        })
        .catch(function (err) {
          showToast(err.message || 'Kayıt sırasında hata oluştu.', 'err');
          status.textContent = '✗ Hata';
          status.style.color = '#ef4444';
        })
        .finally(function () {
          btn.disabled = false;
          btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:6px"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>Yetkileri Kaydet';
          setTimeout(function () { status.textContent = ''; }, 4000);
        });
    });
  }

  function showToast(msg, type) {
    const t = document.getElementById('roleToast');
    t.textContent = msg;
    t.className   = 'show ' + type;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.className = ''; }, 3500);
  }
})();
</script>
