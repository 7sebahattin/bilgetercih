<?php /* Ders Yönetimi */ ?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Dersler</h1>
        <div class="text-sm text-muted"><?= count($courses) ?> ders</div>
    </div>
    <button class="btn btn-primary" data-modal-open="addCourseModal">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Yeni Ders
    </button>
</div>

<?php if (empty($courses)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
        <h3>Henüz ders tanımlanmamış</h3>
        <p>Ders programı ve sınıf yönetimi için ders ekleyin.</p>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Ders Adı</th>
                    <th>Kodu</th>
                    <th>Haftalık Saat</th>
                    <th>Renk</th>
                    <th>Programda</th>
                    <th>Durum</th>
                    <th style="width:60px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($courses as $c): ?>
                <tr>
                    <td>
                        <div class="d-flex align-center" style="gap:.625rem">
                            <?php if (!empty($c['color_hex'])): ?>
                                <span style="width:12px;height:12px;background:<?= htmlspecialchars($c['color_hex']) ?>;border-radius:50%;display:inline-block;flex-shrink:0"></span>
                            <?php endif; ?>
                            <span class="fw-600"><?= htmlspecialchars($c['name']) ?></span>
                        </div>
                    </td>
                    <td class="text-muted text-sm"><?= htmlspecialchars($c['code'] ?? '—') ?></td>
                    <td class="text-muted"><?= $c['weekly_hours'] ? $c['weekly_hours'] . ' saat' : '—' ?></td>
                    <td>
                        <?php if (!empty($c['color_hex'])): ?>
                            <span style="display:inline-flex;align-items:center;gap:.375rem">
                                <span style="width:20px;height:20px;background:<?= htmlspecialchars($c['color_hex']) ?>;border-radius:4px;display:inline-block;border:1px solid rgba(0,0,0,.1)"></span>
                                <code class="text-sm text-muted"><?= htmlspecialchars($c['color_hex']) ?></code>
                            </span>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($c['schedule_count'] > 0): ?>
                            <span class="badge badge-blue no-dot"><?= $c['schedule_count'] ?> ders</span>
                        <?php else: ?>
                            <span class="text-muted text-sm">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= $c['is_active'] ? 'green' : 'gray' ?> no-dot">
                            <?= $c['is_active'] ? 'Aktif' : 'Pasif' ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($c['schedule_count'] == 0): ?>
                        <form method="POST" action="<?= $base ?>/panel/admin/ders/<?= $c['id'] ?>/sil"
                              onsubmit="return confirm('\"<?= htmlspecialchars($c['name']) ?>\" dersini silmek istiyor musunuz?')">
                            <?= CSRF::field() ?>
                            <button type="submit" class="btn btn-sm" style="background:var(--t-red-bg);color:#dc2626;border:1px solid var(--t-red-bd)" title="Sil">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                            </button>
                        </form>
                        <?php else: ?>
                            <span title="Aktif programlarda kullanılıyor">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" style="stroke:var(--text-muted)" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Yeni Ders -->
<div id="addCourseModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px">
        <div class="modal-header">
            <h3 class="modal-title">Yeni Ders Ekle</h3>
            <button class="modal-close" data-modal-close="addCourseModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/admin/ders/kaydet">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label required">Ders Adı</label>
                    <input type="text" name="name" class="form-control" required placeholder="ör: Matematik">
                </div>
                <div class="card-row">
                    <div class="form-group">
                        <label class="form-label">Ders Kodu</label>
                        <input type="text" name="code" class="form-control" placeholder="ör: MAT">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Haftalık Saat</label>
                        <input type="number" name="weekly_hours" class="form-control" min="0" max="40" placeholder="ör: 4">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Renk</label>
                    <div class="d-flex align-center" style="gap:.75rem">
                        <input type="color" name="color_hex" value="#4f46e5" id="courseColorPicker"
                               style="width:44px;height:36px;border:1px solid var(--border);border-radius:6px;cursor:pointer;padding:2px">
                        <span class="text-sm text-muted">Takvim ve program görünümünde kullanılır</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="addCourseModal">İptal</button>
                <button type="submit" class="btn btn-primary">Oluştur</button>
            </div>
        </form>
    </div>
</div>
