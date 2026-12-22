<?php
/**
 * Roller & Yetkiler — Tam Modül × Yetki Matrisi & Rol Oluşturma/Klonlama
 * GET  /panel/super-admin/roller
 * POST /panel/super-admin/rol/olustur
 * POST /panel/super-admin/rol/{id}/yetkiler
 */
$base       = defined('APP_BASE') ? APP_BASE : '';
$activeRole = isset($_GET['rol']) ? (int)$_GET['rol'] : ($roles[0]['id'] ?? 0);

// Ana CRUD sütunları ve tüm aksiyon etiketleri
$coreActions  = ['read', 'create', 'update', 'delete'];
$actionLabels = $actionLabels ?? (class_exists('PermissionCatalog', false) ? PermissionCatalog::ACTION_LABELS : [
    'read' => 'Gör', 'create' => 'Ekle', 'update' => 'Düzenle', 'delete' => 'Sil',
]);

// Portal seçeneklerini normalize et (Portal::allPortals() string veya array döndürebilir)
$portalList = [];
$rawPortals = $portals ?? [
    'idareci'  => 'İdareci / Yönetim Ekranı',
    'ogretmen' => 'Öğretmen Ekranı',
    'ogrenci'  => 'Öğrenci Ekranı',
    'veli'     => 'Veli Ekranı',
];
foreach ($rawPortals as $pKey => $pVal) {
    if (is_array($pVal)) {
        $key = (string) ($pVal['key'] ?? $pVal['id'] ?? $pKey);
        $lbl = (string) ($pVal['label'] ?? $pVal['title'] ?? $pVal['name'] ?? ucfirst($key));
    } else {
        $key = (string) $pKey;
        $lbl = (string) $pVal;
    }
    $portalList[$key] = $lbl;
}

$portalBadgeMeta = static function (string $portalKey) use ($portalList): array {
    $styles = [
        'super_admin' => ['bg' => 'var(--t-red-bg)', 'fg' => 'var(--t-red-fg)', 'border' => 'var(--t-red-bd)', 'short' => 'Süper Admin'],
        'idareci'     => ['bg' => 'var(--t-blue-bg)', 'fg' => 'var(--t-blue-fg)', 'border' => 'var(--t-blue-bd)', 'short' => 'İdareci'],
        'ogretmen'    => ['bg' => 'var(--t-purple-bg)', 'fg' => 'var(--t-purple-fg)', 'border' => 'var(--t-purple-bd)', 'short' => 'Öğretmen'],
        'ogrenci'     => ['bg' => 'var(--t-green-bg)', 'fg' => 'var(--t-green-fg)', 'border' => 'var(--t-green-bd)', 'short' => 'Öğrenci'],
        'veli'        => ['bg' => 'var(--t-cyan-bg)', 'fg' => 'var(--t-cyan-fg)', 'border' => 'var(--t-cyan-bd)', 'short' => 'Veli'],
    ];
    $m = $styles[$portalKey] ?? ['bg' => 'var(--surface-3)', 'fg' => 'var(--text-secondary)', 'border' => 'var(--border)', 'short' => ucfirst($portalKey)];
    $m['label'] = $portalList[$portalKey] ?? $m['short'];
    return $m;
};

$resolveRolePortal = static function (array $roleRow): string {
    if (class_exists('Portal')) {
        return Portal::forRole((string) ($roleRow['name'] ?? ''), $roleRow['portal_type'] ?? null);
    }
    if (!empty($roleRow['portal_type'])) {
        return (string) $roleRow['portal_type'];
    }
    return match ($roleRow['name'] ?? '') {
        'ogretmen' => 'ogretmen',
        'ogrenci'  => 'ogrenci',
        'veli'     => 'veli',
        default    => 'idareci',
    };
};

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

// v85: hiçbir ekranın okumadığı yetkiler matriste gösterilmez (kayıtlı ataması gizli alanla korunur);
// rol ailesinde ekranı olmayan yetki «etkisiz» işaretlenir (atanmamışsa kilitli, atanmışsa kaldırılabilir).
$roleFamily = Auth::familyOf((string) ($currentRole['name'] ?? ''), $currentRole['base_role'] ?? null, $currentRole['portal_type'] ?? null);
$hiddenKeep = [];
$idleCount  = 0; // atanmış ama etkisiz
foreach ($grouped as $mod => $perms) {
    foreach ($perms as $i => $perm) {
        $slug = $mod . '_' . $perm['action'];
        if (PermissionCatalog::isUnused($slug)) {
            if (!empty($activePerms[$perm['id']])) $hiddenKeep[] = (int) $perm['id'];
            unset($grouped[$mod][$i]);
            continue;
        }
        $grouped[$mod][$i]['idle'] = !PermissionCatalog::isEffective($slug, $roleFamily);
        if ($grouped[$mod][$i]['idle'] && !empty($activePerms[$perm['id']])) $idleCount++;
    }
    if (!$grouped[$mod]) unset($grouped[$mod]);
}
/** Kutunun ek nitelikleri: etkisiz + atanmamış → kilitli. */
$cbAttrs = static function (array $perm, string $label) use ($activePerms): string {
    $on   = !empty($activePerms[$perm['id']]);
    $idle = !empty($perm['idle']);
    $t    = $label . ($idle ? ' · Bu rolde etkisiz: bu rolün açabildiği hiçbir ekran bu yetkiyi kullanmaz' : '');
    return ' title="' . htmlspecialchars($t) . '"' . ($on ? ' checked' : '') . ($idle ? ' data-idle="1"' . ($on ? '' : ' disabled') : '');
};

$csrfToken = \CSRF::token();
?>
<?php $sa_tab = 'roles'; include APP_ROOT . '/app/panel/views/super_admin/_nav.php'; ?>
<div style="height:1.25rem"></div>


<style>
/* ── Sayfa başlığı ── */
.roles-header{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px}
.roles-header h1{font-size:1.375rem;font-weight:700;margin:0;color:var(--text-primary,#0f172a)}
.roles-header p{margin:3px 0 0;font-size:.875rem;color:var(--text-muted,#64748b)}

/* ── Rol kartları / sekmeleri ── */
.role-tabs{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px;margin-bottom:20px}
.role-tab{display:flex;flex-direction:column;gap:6px;padding:11px 14px;border-radius:10px;
          border:2px solid var(--border,#e2e8f0);background:var(--card-bg);
          color:var(--text-secondary,#475569);font-size:.875rem;font-weight:600;cursor:pointer;
          text-decoration:none;transition:all .15s}
.role-tab:hover{border-color:var(--primary,#2563eb);color:var(--primary,#2563eb);text-decoration:none;transform:translateY(-1px)}
.role-tab.active{background:var(--primary,#2563eb);border-color:var(--primary,#2563eb);color:#fff;box-shadow:0 4px 12px rgba(37,99,235,.22)}
.role-tab-top{display:flex;align-items:center;gap:8px}
.role-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
.role-tab.active .role-dot{box-shadow:0 0 0 2px rgba(255,255,255,.75)}
.role-tab-meta{display:flex;align-items:center;justify-content:space-between;gap:6px;font-size:.72rem;font-weight:500}
.role-slug{opacity:.7;font-family:monospace}
.portal-badge{display:inline-flex;align-items:center;padding:2px 7px;border-radius:999px;font-size:.68rem;font-weight:700;border:1px solid;white-space:nowrap}
.role-tab.active .portal-badge{background:rgba(255,255,255,.2)!important;color:#fff!important;border-color:rgba(255,255,255,.35)!important}

/* ── Yetki matrisi ── */
.perm-matrix{width:100%;border-collapse:collapse;font-size:.85rem}
.perm-matrix th,.perm-matrix td{padding:9px 12px;border-bottom:1px solid var(--border,#e2e8f0);text-align:center;vertical-align:middle}
.perm-matrix th{background:var(--surface-2);font-weight:600;font-size:.76rem;text-transform:uppercase;
                letter-spacing:.04em;color:var(--text-secondary,#475569);white-space:nowrap}
.perm-matrix th.mod-col,.perm-matrix th.special-col{text-align:left}
.perm-matrix th.mod-col{min-width:190px}
.perm-matrix th.special-col{min-width:210px}
.perm-matrix td.mod-name{text-align:left;font-weight:600;color:var(--text-primary,#0f172a)}
.perm-matrix td.special-cell{text-align:left}
.perm-matrix tr:last-child td{border-bottom:none}
.perm-matrix tbody tr:hover td{background:rgba(37,99,235,.04)}

/* Özel yetki pill'leri */
.special-perms-wrap{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.special-perm-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 9px;border-radius:7px;
                   border:1px solid var(--border,#e2e8f0);background:var(--surface-2);cursor:pointer;
                   font-size:.78rem;font-weight:600;color:var(--text-secondary,#334155);
                   transition:all .12s;user-select:none}
.special-perm-pill:hover{border-color:var(--primary,#2563eb);background:var(--t-blue-bg)}
.special-perm-pill .perm-cb{width:17px;height:17px;border-radius:4px}
.special-perm-pill .perm-cb:checked::after{left:4px;top:1px;width:6px;height:10px}

/* Checkbox custom toggle */
.perm-cb{
  appearance:none;-webkit-appearance:none;
  width:22px;height:22px;border-radius:6px;
  border:2px solid var(--border,#e2e8f0);background:var(--card-bg);
  cursor:pointer;position:relative;vertical-align:middle;
  transition:all .15s;display:inline-block;flex-shrink:0;
}
.perm-cb:checked{background:var(--primary,#2563eb);border-color:var(--primary,#2563eb)}
.perm-cb:checked::after{
  content:'';position:absolute;left:5px;top:2px;
  width:8px;height:12px;border:2px solid var(--border);
  border-top:none;border-left:none;
  transform:rotate(45deg)
}
.perm-cb:disabled{opacity:.35;cursor:default}
.perm-cb[data-idle]{border-style:dashed}
.perm-cb[data-idle]:disabled{opacity:.6;border-color:var(--text-faint)}
.perm-cb[data-idle]:checked{background:var(--t-amber-fg);border-color:var(--t-amber-bd)}
.special-perm-pill.is-idle{opacity:.6;border-style:dashed}
.perm-legend{display:flex;flex-wrap:wrap;gap:6px 18px;align-items:center;padding:10px 16px;font-size:.8rem;color:var(--text-secondary);border-bottom:1px solid var(--border)}
.perm-legend span{display:inline-flex;align-items:center;gap:7px}
.perm-legend .perm-cb{width:17px;height:17px;pointer-events:none}
.perm-legend .perm-cb:checked::after{left:4px;top:1px;width:5px;height:9px}
.perm-cb:not(:disabled):hover{border-color:var(--primary,#2563eb)}

/* N/A cell */
.na-cell{color:#cbd5e1;font-size:1rem;user-select:none}

/* Toplu seçim satırı */
.bulk-row td{background:var(--surface-2)!important;font-size:.78rem;color:var(--text-secondary,#475569)}

/* Kaydet butonu alanı */
.matrix-footer{margin-top:8px;display:flex;align-items:center;gap:12px;flex-wrap:wrap}

/* Bilgi bandı */
.role-info-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;
               margin-bottom:18px;padding:11px 16px;background:var(--surface-3);border-radius:10px;
               border-left:4px solid var(--primary,#2563eb);font-size:.875rem;color:var(--text-primary,#0f172a)}
.role-info-bar-left{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.role-info-bar strong{color:var(--primary,#2563eb)}

/* Toast */
#roleToast{position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:8px;
           color:#fff;font-size:.875rem;z-index:9999;opacity:0;transition:opacity .3s;pointer-events:none}
#roleToast.show{opacity:1}
#roleToast.ok{background:#10b981}
#roleToast.err{background:#ef4444}
</style>

<!-- Başlık & Yeni Özel Rol Butonu -->
<div class="roles-header">
  <div>
    <h1><?= htmlspecialchars($page_title) ?></h1>
    <p>Rol başına modül yetkilerini yönetin, mevcut rollerden şablon klonlayarak yeni özel roller oluşturun</p>
  </div>
  <button type="button" class="btn btn-primary" onclick="openCreateRoleModal()">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
      <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
    </svg>
    Yeni Özel Rol Oluştur / Şablondan Klonla
  </button>
</div>

<div class="role-info-bar" style="border-left-color:#dc2626">
  <div class="role-info-bar-left">
    <span class="portal-badge" style="background:var(--t-red-bg);color:var(--t-red-fg);border-color:var(--t-red-bd)">Süper Admin</span>
    <span>Tüm modüllerde sınırsız yetkilidir (kilitli, düzenlenemez). Diğer tüm rollere ve kullanıcılara yetkiyi <strong>yalnızca Süper Admin</strong> verir.</span>
  </div>
</div>

<!-- Rol kartları -->
<div class="role-tabs">
<?php foreach ($roles as $r):
  $rPortalKey  = $resolveRolePortal($r);
  $rPortalMeta = $portalBadgeMeta($rPortalKey);
  $isActive    = (int)$r['id'] === $activeRole;
?>
  <a href="?rol=<?= (int)$r['id'] ?>"
     class="role-tab <?= $isActive ? 'active' : '' ?>">
    <div class="role-tab-top">
      <span class="role-dot" style="background:<?= htmlspecialchars($r['color_hex'] ?? '#2563eb') ?>"></span>
      <span><?= htmlspecialchars($r['label'] ?? $r['name']) ?></span>
    </div>
    <div class="role-tab-meta">
      <span class="role-slug"><?= htmlspecialchars($r['name']) ?></span>
      <span class="portal-badge"
            style="background:<?= $rPortalMeta['bg'] ?>;color:<?= $rPortalMeta['fg'] ?>;border-color:<?= $rPortalMeta['border'] ?>">
        <?= htmlspecialchars($rPortalMeta['short']) ?>
      </span>
    </div>
  </a>
<?php endforeach; ?>
</div>

<?php if (!$currentRole): ?>
  <div class="alert alert-info">Henüz yönetilebilecek rol bulunmuyor.</div>
<?php else:
  $curPortalKey  = $resolveRolePortal($currentRole);
  $curPortalMeta = $portalBadgeMeta($curPortalKey);
?>

<!-- Aktif rol bilgi bandı -->
<div class="role-info-bar">
  <div class="role-info-bar-left">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
         style="color:var(--primary,#2563eb);flex-shrink:0">
      <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
    </svg>
    <span>Düzenleniyor: <strong><?= htmlspecialchars($currentRole['label'] ?? $currentRole['name']) ?></strong></span>
    <span class="portal-badge"
          style="background:<?= $curPortalMeta['bg'] ?>;color:<?= $curPortalMeta['fg'] ?>;border-color:<?= $curPortalMeta['border'] ?>">
      Ekran: <?= htmlspecialchars($curPortalMeta['label']) ?>
    </span>
    <span style="color:var(--text-muted,#64748b);font-size:.8125rem">
      — Bireysel kullanıcı istisnaları Kullanıcılar sayfasından verilir.
    </span>
  </div>
  <button type="button" class="btn btn-secondary btn-sm"
          onclick="openCreateRoleModal(<?= (int)$activeRole ?>, '<?= htmlspecialchars($curPortalKey, ENT_QUOTES, 'UTF-8') ?>')">
    Bu Rolü Klonla
  </button>
</div>

<!-- Rol bilgileri (ad/renk) + silme -->
<?php $isSystemRole = in_array($currentRole['name'] ?? '', Auth::SYSTEM_ROLES, true); ?>
<div class="card mb-3">
  <div class="card-body" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:flex-end">
    <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/super-admin/rol/<?= (int) $activeRole ?>/guncelle"
          style="display:flex;gap:.625rem;flex-wrap:wrap;align-items:flex-end;flex:1">
      <?= CSRF::field() ?>
      <div style="min-width:220px;flex:1">
        <label class="form-label" style="font-size:.75rem">Görünen Ad</label>
        <input type="text" name="label" class="form-control" maxlength="100" required
               value="<?= htmlspecialchars($currentRole['label'] ?? '') ?>">
      </div>
      <div>
        <label class="form-label" style="font-size:.75rem">Renk</label>
        <input type="color" name="color_hex" class="form-control" style="height:38px;padding:2px"
               value="<?= htmlspecialchars($currentRole['color_hex'] ?? '#2563eb') ?>">
      </div>
      <button type="submit" class="btn btn-secondary btn-sm">Bilgileri Kaydet</button>
    </form>
    <?php if (!$isSystemRole): ?>
    <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/super-admin/rol/<?= (int) $activeRole ?>/sil"
          onsubmit="return confirm('Bu özel rol kalıcı olarak silinsin mi? (Kullanıcısı olan roller silinemez)')">
      <?= CSRF::field() ?>
      <button type="submit" class="btn btn-sm" style="background:var(--t-red-bg);color:#dc2626;border:1px solid var(--t-red-bd)">Rolü Sil</button>
    </form>
    <?php else: ?>
    <span class="text-xs text-muted">Sistem rolü silinemez · kodu: <code><?= htmlspecialchars($currentRole['name']) ?></code></span>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($missingPerms)): ?>
<div class="alert alert-warning mb-3">
  <?= count($missingPerms) ?> yetki henüz veritabanında yok (<?= htmlspecialchars(implode(', ', array_slice($missingPerms, 0, 5)) . (count($missingPerms) > 5 ? '…' : '')) ?>).
  <a href="<?= $base ?>/panel/super-admin/migrasyon">Migrasyon Merkezi</a> › «Tam Modül × CRUD İzin Kataloğu» kartını çalıştırın; o ana kadar ilgili ekranlar eski kuralla çalışır.
</div>
<?php endif; ?>

<!-- Yetki matrisi formu -->
<div class="card">
  <div class="perm-legend">
    <span><input type="checkbox" class="perm-cb" checked tabindex="-1" aria-hidden="true"> Açık</span>
    <span><input type="checkbox" class="perm-cb" data-idle disabled tabindex="-1" aria-hidden="true"> Bu rolde ekranı yok (verilemez)</span>
    <?php if ($idleCount): ?>
    <span><input type="checkbox" class="perm-cb" data-idle checked tabindex="-1" aria-hidden="true"> Verilmiş ama etkisiz (<?= $idleCount ?>) — kaldırabilirsiniz, erişim değişmez</span>
    <?php endif; ?>
  </div>
  <div class="card-body" style="padding:0;overflow-x:auto">
  <form data-buyuk-harf="hayir" method="POST"
        action="<?= $base ?>/panel/super-admin/rol/<?= $activeRole ?>/yetkiler"
        id="rolePermForm">
    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <?php foreach ($hiddenKeep as $pid): ?><input type="hidden" name="permissions[]" value="<?= $pid ?>"><?php endforeach; ?>

    <table class="perm-matrix">
      <thead>
        <tr>
          <th class="mod-col">Modül</th>
          <?php foreach ($coreActions as $act): ?>
            <th><?= htmlspecialchars($actionLabels[$act] ?? ucfirst($act)) ?></th>
          <?php endforeach; ?>
          <th class="special-col">Özel Yetkiler</th>
          <th>Tümünü Seç</th>
        </tr>
        <!-- Toplu sütun seçimi -->
        <tr class="bulk-row">
          <td style="text-align:left;font-size:.8rem;color:var(--text-secondary)">Sütun toplu seçim</td>
          <?php foreach ($coreActions as $act): ?>
            <td>
              <input type="checkbox" class="perm-cb col-toggle"
                     data-action="<?= $act ?>"
                     title="Tüm '<?= htmlspecialchars($actionLabels[$act] ?? $act) ?>' yetkilerini aç/kapa">
            </td>
          <?php endforeach; ?>
          <td style="text-align:left">
            <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-size:.78rem">
              <input type="checkbox" class="perm-cb col-toggle"
                     data-action="special"
                     title="Tüm özel yetkileri aç/kapa">
              <span>Tüm özel yetkiler</span>
            </label>
          </td>
          <td></td>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($grouped as $module => $perms):
        $modLabel = $moduleLabels[$module] ?? ucfirst($module);
        $modActions   = [];
        $specialPerms = [];
        foreach ($perms as $perm) {
            if (in_array($perm['action'], $coreActions, true)) {
                $modActions[$perm['action']] = $perm;
            } else {
                $specialPerms[] = $perm;
            }
        }
      ?>
        <tr data-module="<?= htmlspecialchars($module) ?>">
          <td class="mod-name"><?= htmlspecialchars($modLabel) ?></td>
          <?php foreach ($coreActions as $act):
            if (!isset($modActions[$act])): ?>
              <td class="na-cell">—</td>
            <?php else:
              $perm = $modActions[$act];
              $actLbl = $actionLabels[$act] ?? ucfirst($act);
            ?>
              <td>
                <input type="checkbox"
                       class="perm-cb row-cb"
                       name="permissions[]"
                       value="<?= (int)$perm['id'] ?>"
                       data-module="<?= htmlspecialchars($module) ?>"
                       data-action="<?= htmlspecialchars($act) ?>"
                       <?= $cbAttrs($perm, (string) ($perm['label'] ?? ($modLabel . ' — ' . $actLbl))) ?>>
              </td>
            <?php endif; ?>
          <?php endforeach; ?>
          <td class="special-cell">
            <?php if (empty($specialPerms)): ?>
              <span class="na-cell">—</span>
            <?php else: ?>
              <div class="special-perms-wrap">
                <?php foreach ($specialPerms as $perm):
                  $act    = (string) $perm['action'];
                  $actLbl = $actionLabels[$act] ?? ucfirst($act);
                ?>
                  <label class="special-perm-pill<?= !empty($perm['idle']) ? ' is-idle' : '' ?>"
                         title="<?= htmlspecialchars($perm['label'] ?? ($modLabel . ' — ' . $actLbl)) ?>">
                    <input type="checkbox"
                           class="perm-cb row-cb"
                           name="permissions[]"
                           value="<?= (int)$perm['id'] ?>"
                           data-module="<?= htmlspecialchars($module) ?>"
                           data-action="<?= htmlspecialchars($act) ?>"
                           data-special="1"
                           <?= $cbAttrs($perm, (string) ($perm['label'] ?? ($modLabel . ' — ' . $actLbl))) ?>>
                    <span><?= htmlspecialchars($actLbl) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </td>
          <!-- Satır toplu seçim -->
          <td>
            <input type="checkbox" class="perm-cb row-toggle"
                   data-module="<?= htmlspecialchars($module) ?>"
                   title="<?= htmlspecialchars($modLabel) ?> — tümünü seç">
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

<!-- ══════════════════════════════════════════════════════════════
     YENİ ÖZEL ROL OLUŞTUR / ŞABLONDAN KLONLA MODAL
     ══════════════════════════════════════════════════════════════ -->
<div id="createRoleModal" class="modal-backdrop">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <div>
        <h3 class="modal-title">Yeni Özel Rol Oluştur / Şablondan Klonla</h3>
        <p style="font-size:.78rem;color:var(--text-muted);margin:3px 0 0">
          Yeni bir rol tanımlayın ve isterseniz mevcut bir rolün yetkilerini kopyalayın.
        </p>
      </div>
      <button type="button" class="modal-close" onclick="closeCreateRoleModal()">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
        </svg>
      </button>
    </div>
    <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/super-admin/rol/olustur" id="createRoleForm">
      <?= CSRF::field() ?>
      <div class="modal-body" style="display:flex;flex-direction:column;gap:.9rem">
        <div class="form-row cols-2">
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" for="newRoleLabel">Görünen Rol Adı <span class="req">*</span></label>
            <input type="text" id="newRoleLabel" name="label" class="form-control" required
                   placeholder="Örn: Kayıt Danışmanı">
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" for="newRoleSlug">Rol Kodu (Slug) <span class="req">*</span></label>
            <input type="text" id="newRoleSlug" name="name" class="form-control" required
                   pattern="[a-z0-9_]{2,50}"
                   title="Yalnızca küçük harf, rakam ve alt çizgi (_) kullanın"
                   placeholder="Örn: kayit_danismani">
            <div class="form-hint">Küçük harf, rakam ve <code>_</code></div>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" for="newRolePortal">Ekran / Portal Tipi <span class="req">*</span></label>
          <select id="newRolePortal" name="portal_type" class="form-control" required>
            <?php foreach ($portalList as $pKey => $pLbl):
              if ($pKey === 'super_admin') continue;
            ?>
              <option value="<?= htmlspecialchars($pKey) ?>">
                <?= htmlspecialchars($pLbl) ?> (<?= htmlspecialchars($pKey) ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-hint">Bu roldeki kullanıcıların giriş yaptıktan sonra göreceği ana arayüzü belirler.</div>
        </div>

        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" for="newRoleClone">Şablon Rolden Yetki Klonla (İsteğe Bağlı)</label>
          <select id="newRoleClone" name="clone_from_role_id" class="form-control">
            <option value="0">— Boş Rol (Yetkisiz Başla) —</option>
            <?php foreach ($roles as $r):
              $rpKey = $resolveRolePortal($r);
              $rpMeta = $portalBadgeMeta($rpKey);
            ?>
              <option value="<?= (int)$r['id'] ?>">
                <?= htmlspecialchars($r['label'] ?? $r['name']) ?> (<?= htmlspecialchars($r['name']) ?> — <?= htmlspecialchars($rpMeta['short']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" for="newRoleColor">Rozet Rengi</label>
          <div style="display:flex;align-items:center;gap:.625rem">
            <input type="color" id="newRoleColor" name="color_hex" value="#2563eb"
                   style="width:44px;height:36px;border:1px solid var(--border);border-radius:6px;cursor:pointer;padding:2px">
            <span class="text-xs text-muted">Kullanıcı listesi ve rol kartlarında kullanılır</span>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeCreateRoleModal()">İptal</button>
        <button type="submit" class="btn btn-primary">Rolü Oluştur</button>
      </div>
    </form>
  </div>
</div>

<!-- Toast bildirimi -->
<div id="roleToast"></div>

<script>
function openCreateRoleModal(cloneId, portalType) {
  const modal = document.getElementById('createRoleModal');
  if (!modal) return;
  const cloneSelect  = document.getElementById('newRoleClone');
  const portalSelect = document.getElementById('newRolePortal');
  if (cloneSelect) {
    cloneSelect.value = cloneId ? String(cloneId) : '0';
  }
  if (portalSelect && portalType) {
    portalSelect.value = portalType;
  }
  modal.classList.add('open');
  document.body.style.overflow = 'hidden';
  const lblInput = document.getElementById('newRoleLabel');
  if (lblInput) setTimeout(() => lblInput.focus(), 50);
}

function closeCreateRoleModal() {
  const modal = document.getElementById('createRoleModal');
  if (!modal) return;
  modal.classList.remove('open');
  document.body.style.overflow = '';
}

(function () {
  /* ── Rol modal overlay & Türkçe slug otomatik doldurma ── */
  const createModal = document.getElementById('createRoleModal');
  if (createModal) {
    createModal.addEventListener('click', function (e) {
      if (e.target === this) closeCreateRoleModal();
    });
  }

  const labelInput = document.getElementById('newRoleLabel');
  const slugInput  = document.getElementById('newRoleSlug');
  let slugManuallyEdited = false;
  if (labelInput && slugInput) {
    slugInput.addEventListener('input', function () {
      slugManuallyEdited = this.value.trim() !== '';
    });
    labelInput.addEventListener('input', function () {
      if (slugManuallyEdited) return;
      const trMap = {'ç':'c','ğ':'g','ı':'i','ö':'o','ş':'s','ü':'u','Ç':'c','Ğ':'g','İ':'i','I':'i','Ö':'o','Ş':'s','Ü':'u'};
      let slug = this.value.replace(/[çğıöşüÇĞIİÖŞÜ]/g, ch => trMap[ch] || ch)
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');
      slugInput.value = slug.slice(0, 50);
    });
  }

  /* ── Satır toplu seçim (row-toggle) ── */
  document.querySelectorAll('.row-toggle').forEach(function (tog) {
    tog.addEventListener('change', function () {
      const mod = this.dataset.module;
      document.querySelectorAll('.row-cb[data-module="' + mod + '"]')
        .forEach(function (cb) { if (!cb.disabled) cb.checked = tog.checked; });
      syncColToggles();
    });
  });

  /* ── Sütun toplu seçim (col-toggle) ── */
  document.querySelectorAll('.col-toggle').forEach(function (tog) {
    tog.addEventListener('change', function () {
      const act = this.dataset.action;
      const selector = act === 'special'
        ? '.row-cb[data-special="1"]'
        : '.row-cb[data-action="' + act + '"]';
      document.querySelectorAll(selector)
        .forEach(function (cb) { if (!cb.disabled) cb.checked = tog.checked; });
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
      const mod = tog.dataset.module;
      const all = document.querySelectorAll('.row-cb[data-module="' + mod + '"]:not(:disabled)');
      const chk = document.querySelectorAll('.row-cb[data-module="' + mod + '"]:checked');
      tog.disabled      = all.length === 0;
      tog.checked       = all.length > 0 && all.length === chk.length;
      tog.indeterminate = chk.length > 0 && chk.length < all.length;
    });
  }

  document.querySelectorAll('.row-cb').forEach(function (cb) {
    if (cb.dataset.idle && cb.checked) {
      // Etkisiz atama kaldırılınca bir daha işaretlenemez (ekranı yok)
      cb.addEventListener('change', function () { if (!cb.checked) cb.disabled = true; });
    }
  });

  function syncColToggles() {
    document.querySelectorAll('.col-toggle').forEach(function (tog) {
      const act = tog.dataset.action;
      const baseSel = act === 'special'
        ? '.row-cb[data-special="1"]'
        : '.row-cb[data-action="' + act + '"]';
      const all = document.querySelectorAll(baseSel + ':not(:disabled)');
      const chk = document.querySelectorAll(baseSel + ':checked');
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
