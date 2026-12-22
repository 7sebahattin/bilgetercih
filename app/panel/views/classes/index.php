<?php /* Şube Listesi */ ?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Şubeler</h1>
        <div class="text-sm text-muted"><?= count($classes) ?> şube &nbsp;·&nbsp; Ders programı ve öğrenci yönetimi şube bazında yapılır.</div>
    </div>
    <button class="btn btn-primary" data-modal-open="addClassModal">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Yeni Şube
    </button>
</div>

<?php if (!empty($errors['name'])): ?>
<div class="alert alert-danger mb-3">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
    <span><?= htmlspecialchars($errors['name']) ?></span>
</div>
<?php endif; ?>

<!-- Şube Kartları -->
<?php if (empty($classes)): ?>
    <div class="card">
        <div class="empty-state">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
            <h3>Henüz şube oluşturulmadı</h3>
            <p>Öğrencileri gruplandırmak için bir şube ekleyin. (Örn: 12. Sınıf TYT A Grubu)</p>
        </div>
    </div>
<?php else: ?>
<div class="stats-grid" style="grid-template-columns:repeat(auto-fill,minmax(min(100%, 260px),1fr))">
    <?php foreach ($classes as $c):
        $pct   = $c['capacity'] > 0 ? round($c['enrolled'] / $c['capacity'] * 100) : 0;
        $color = $pct >= 90 ? 'red' : ($pct >= 70 ? 'amber' : 'green');
    ?>
    <a href="<?= $base ?>/panel/sinif/<?= $c['id'] ?>" style="text-decoration:none;color:inherit">
    <div class="card" style="cursor:pointer;transition:transform .15s"
         onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform=''">
        <div style="padding:1.25rem 1.25rem .75rem">
            <div class="d-flex align-center justify-between" style="gap:.4rem;flex-wrap:wrap">
                <div class="fw-700" style="font-size:1rem"><?= htmlspecialchars($c['name']) ?></div>
                <div class="d-flex align-center" style="gap:.35rem">
                    <?php if (!empty($c['school_grade'])): ?>
                        <span class="badge badge-purple no-dot"><?= htmlspecialchars($c['school_grade']) ?></span>
                    <?php endif; ?>
                    <?php if (!$c['is_active']): ?>
                        <span class="badge badge-gray no-dot">Pasif</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div style="padding:0 1.25rem 1.25rem">
            <div class="d-flex align-center justify-between mb-1">
                <span class="text-sm text-muted">Doluluk</span>
                <span class="text-sm fw-600"><?= $c['enrolled'] ?> / <?= $c['capacity'] ?: '∞' ?></span>
            </div>
            <?php if ($c['capacity'] > 0): ?>
            <div class="progress">
                <div class="progress-bar <?= $color ?>" style="width:<?= $pct ?>%"></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Modal: Yeni Şube Ekle -->
<div id="addClassModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px">
        <div class="modal-header">
            <h3 class="modal-title">Yeni Şube Ekle</h3>
            <button class="modal-close" data-modal-close="addClassModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinif/kaydet">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label required">Şube Adı</label>
                    <input type="text" name="name" class="form-control" required
                           placeholder="ör: 12. Sınıf TYT A Grubu">
                    <small class="text-muted" style="font-size:.75rem">
                        Şubeye öğrenci ekleyebilir, ders programı oluşturabilirsiniz.
                    </small>
                </div>
                <?php if (!empty($gradeReady)): ?>
                <div class="form-group">
                    <label class="form-label">Sınıf Seviyesi</label>
                    <select name="school_grade" class="form-control">
                        <option value="">— Tüm Sınıflar (Sınır Yok) —</option>
                        <?php foreach (($grades ?? StudentExcel::grades()) as $g): ?>
                        <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" style="font-size:.75rem">
                        Seçilirse bu şubeye yalnızca seçili sınıftaki öğrenciler eklenebilir.
                    </small>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label class="form-label">Kapasite</label>
                    <input type="number" name="capacity" class="form-control" min="0" max="100" value="20">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="addClassModal">İptal</button>
                <button type="submit" class="btn btn-primary">Oluştur</button>
            </div>
        </form>
    </div>
</div>
