<?php /* Öğrenci Listesi */ ?>

<!-- Başlık + Ekle Butonu -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Öğrenciler</h1>
        <div class="text-sm text-muted"><?= $total ?> kayıt</div>
    </div>
    <?php if (!empty($canImport) || !empty($canCreate)): ?>
    <div class="d-flex" style="gap:.5rem">
        <?php if (!empty($canImport)): ?>
        <a href="<?= $base ?>/panel/ogrenciler/excel-eslesme" class="btn btn-secondary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
            Excel ile Eşleştir
        </a>
        <?php endif; ?>
        <?php if (!empty($canCreate)): ?>
        <button type="button" id="openNewStudentBtn" class="btn btn-primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Yeni Öğrenci
        </button>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<!-- ── Excel Import Modal ─────────────────────────────────────── -->
<?php if (!empty($canImport)): ?>
<div id="excelImportModal" class="modal-backdrop">
<div class="modal" style="max-width:680px;width:100%">
    <div class="modal-header">
        <h3 class="modal-title">Excel ile Toplu Öğrenci Ekle</h3>
        <button type="button" class="modal-close" data-modal-close="excelImportModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>
    <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">

        <!-- Adım 1: Örnek dosya -->
        <div style="background:var(--t-blue-bg);border:1px solid var(--t-blue-bd);border-radius:8px;padding:.875rem 1rem">
            <div style="font-weight:600;margin-bottom:.375rem;color:var(--t-blue-fg)">1. Örnek dosyayı indirin</div>
            <p class="text-sm text-muted" style="margin:0 0 .625rem">
                Excel şablonunu indirip doldurun. <strong>*</strong> ile işaretli sütunlar zorunludur.
                Kullanıcı adı: TC No · Şifre: kayıttan sonra öğrenci kartında «Şifre paylaş» ile verilir · İlk girişte şifre değiştirme zorunlu.
            </p>
            <a href="<?= $base ?>/panel/ogrenciler/excel-ornek" class="btn btn-sm btn-primary" target="_blank">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:3px"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Örnek Excel İndir
            </a>
        </div>

        <!-- Adım 2: Dosya yükle -->
        <div>
            <div style="font-weight:600;margin-bottom:.625rem">2. Doldurulmuş dosyayı yükleyin</div>
            <label id="xlsxDropZone"
                   style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                          border:2px dashed var(--border);border-radius:8px;padding:1.5rem;cursor:pointer;
                          background:var(--surface-2);transition:border-color .15s,background .15s"
                   ondragover="event.preventDefault();this.style.borderColor='#2563eb';this.style.background='var(--t-blue-bg)'"
                   ondragleave="this.style.borderColor='var(--surface-3)';this.style.background='var(--surface-2)'"
                   ondrop="handleXlsxDrop(event)">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" style="margin-bottom:.5rem"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
                <span id="xlsxFileName" class="text-sm text-muted">Dosyayı buraya sürükleyin veya seçmek için tıklayın</span>
                <span class="text-xs text-muted" style="margin-top:.25rem">.xls (şablon) veya .csv formatı desteklenir</span>
                <input type="file" id="xlsxFileInput" accept=".xls,.xlsx,.csv" style="display:none"
                       onchange="xlsxFileSelected(this)">
            </label>
        </div>

        <!-- İlerleme çubuğu -->
        <div id="xlsxProgress" style="display:none">
            <div style="height:6px;background:var(--surface-3);border-radius:3px;overflow:hidden">
                <div id="xlsxProgressBar" style="height:100%;background:#2563eb;width:0;transition:width .3s"></div>
            </div>
            <div id="xlsxProgressText" class="text-xs text-muted" style="margin-top:.25rem;text-align:center">Yükleniyor...</div>
        </div>

        <!-- Özet -->
        <div id="xlsxSummary" style="display:none;border-radius:8px;padding:.75rem 1rem;font-size:.875rem"></div>

        <!-- Sonuç tablosu -->
        <div id="xlsxResultsWrap" style="display:none">
            <div style="font-weight:600;margin-bottom:.5rem">Satır Sonuçları</div>
            <div style="max-height:260px;overflow-y:auto;border:1px solid var(--border);border-radius:8px">
                <table class="table" style="margin:0;font-size:.8125rem">
                    <thead>
                        <tr>
                            <th style="width:50px">Satır</th>
                            <th>Ad Soyad</th>
                            <th style="width:90px">Durum</th>
                            <th>Mesaj</th>
                        </tr>
                    </thead>
                    <tbody id="xlsxResultsBody"></tbody>
                </table>
            </div>
        </div>

    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-modal-close="excelImportModal">Kapat</button>
        <button type="button" id="xlsxUploadBtn" class="btn btn-primary" onclick="uploadXlsx()" disabled>
            Yükle ve İşle
        </button>
    </div>
</div>
</div>

<!-- ── Excel Güncelle Modal ─────────────────────────────────────── -->
<?php if ($canUpdate): ?>
<div id="excelUpdateModal" class="modal-backdrop">
<div class="modal" style="max-width:700px;width:100%">
    <div class="modal-header">
        <h3 class="modal-title">Excel ile Öğrenci Güncelle</h3>
        <button type="button" class="modal-close" data-modal-close="excelUpdateModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>
    <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">

        <!-- Adım 1 -->
        <div style="background:var(--t-blue-bg);border:1px solid var(--t-blue-bd);border-radius:8px;padding:.875rem 1rem">
            <div style="font-weight:600;margin-bottom:.375rem;color:var(--t-blue-fg)">1. Mevcut listeyi indirin</div>
            <p class="text-sm text-muted" style="margin:0 0 .625rem">
                Tüm öğrenci verilerini Excel olarak indirin. <strong>ID sütununu silmeyin</strong> — güncelleme bu sütuna göre eşleştirilir.
            </p>
            <a href="<?= $base ?>/panel/ogrenciler/excel-export" class="btn btn-sm btn-primary" target="_blank">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:3px"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Öğrenci Listesini İndir
            </a>
        </div>

        <!-- Adım 2 -->
        <div style="background:var(--t-amber-bg);border:1px solid var(--t-amber-bd);border-radius:8px;padding:.875rem 1rem;font-size:.85rem;color:var(--t-amber-fg)">
            <strong>2. Düzenleyin:</strong> Adı, soyadı, telefonu, e-postayı, durumu vb. değiştirebilirsiniz.
            Boş bıraktığınız hücreler mevcut değerini korur. <strong>ID sütununu ve sütun başlıklarını silmeyin.</strong>
        </div>

        <!-- Adım 3: Dosya yükle -->
        <div>
            <div style="font-weight:600;margin-bottom:.625rem">3. Güncellenmiş dosyayı yükleyin</div>
            <label id="xlsxUpdateDropZone"
                   style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                          border:2px dashed var(--border);border-radius:8px;padding:1.5rem;cursor:pointer;
                          background:var(--surface-2);transition:border-color .15s,background .15s"
                   ondragover="event.preventDefault();this.style.borderColor='#2563eb';this.style.background='var(--t-blue-bg)'"
                   ondragleave="this.style.borderColor='var(--surface-3)';this.style.background='var(--surface-2)'"
                   ondrop="handleUpdateDrop(event)">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" style="margin-bottom:.5rem"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                <span id="xlsxUpdateFileName" class="text-sm text-muted">Dosyayı buraya sürükleyin veya seçmek için tıklayın</span>
                <span class="text-xs text-muted" style="margin-top:.25rem">.xls veya .csv formatı desteklenir</span>
                <input type="file" id="xlsxUpdateFileInput" accept=".xls,.xlsx,.csv" style="display:none"
                       onchange="updateFileSelected(this)">
            </label>
        </div>

        <!-- İlerleme -->
        <div id="xlsxUpdateProgress" style="display:none">
            <div style="height:6px;background:var(--surface-3);border-radius:3px;overflow:hidden">
                <div id="xlsxUpdateProgressBar" style="height:100%;background:#2563eb;width:0;transition:width .3s"></div>
            </div>
            <div id="xlsxUpdateProgressText" class="text-xs text-muted" style="margin-top:.25rem;text-align:center">Güncelleniyor...</div>
        </div>

        <!-- Özet -->
        <div id="xlsxUpdateSummary" style="display:none;border-radius:8px;padding:.75rem 1rem;font-size:.875rem"></div>

        <!-- Sonuç tablosu -->
        <div id="xlsxUpdateResultsWrap" style="display:none">
            <div style="font-weight:600;margin-bottom:.5rem">Satır Sonuçları</div>
            <div style="max-height:260px;overflow-y:auto;border:1px solid var(--border);border-radius:8px">
                <table class="table" style="margin:0;font-size:.8125rem">
                    <thead><tr><th style="width:50px">Satır</th><th>Ad Soyad</th><th style="width:90px">Durum</th><th>Mesaj</th></tr></thead>
                    <tbody id="xlsxUpdateResultsBody"></tbody>
                </table>
            </div>
        </div>

    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-modal-close="excelUpdateModal">Kapat</button>
        <button type="button" id="xlsxUpdateBtn" class="btn btn-primary" onclick="uploadUpdate()" disabled>
            Güncelle
        </button>
    </div>
</div>
</div>
<?php endif; ?>

<script>
(function() {
    const CSRF = '<?= CSRF::token() ?>';
    const BASE  = '<?= $base ?>';
    let selectedFile = null;

    window.xlsxFileSelected = function(input) {
        const file = input.files[0];
        if (!file) return;
        selectedFile = file;
        document.getElementById('xlsxFileName').textContent = file.name + ' (' + (file.size/1024).toFixed(1) + ' KB)';
        document.getElementById('xlsxUploadBtn').disabled = false;
        resetResults();
    };

    window.handleXlsxDrop = function(e) {
        e.preventDefault();
        const zone = document.getElementById('xlsxDropZone');
        zone.style.borderColor = 'var(--surface-3)';
        zone.style.background  = 'var(--surface-2)';
        const file = e.dataTransfer.files[0];
        if (!file) return;
        document.getElementById('xlsxFileInput').files; // can't set directly
        selectedFile = file;
        document.getElementById('xlsxFileName').textContent = file.name + ' (' + (file.size/1024).toFixed(1) + ' KB)';
        document.getElementById('xlsxUploadBtn').disabled = false;
        resetResults();
    };

    function resetResults() {
        document.getElementById('xlsxSummary').style.display = 'none';
        document.getElementById('xlsxResultsWrap').style.display = 'none';
        document.getElementById('xlsxProgress').style.display = 'none';
    }

    window.uploadXlsx = function() {
        if (!selectedFile) return;
        const btn = document.getElementById('xlsxUploadBtn');
        btn.disabled = true;
        btn.textContent = 'İşleniyor...';

        const prog    = document.getElementById('xlsxProgress');
        const progBar = document.getElementById('xlsxProgressBar');
        const progTxt = document.getElementById('xlsxProgressText');
        prog.style.display = 'block';
        progBar.style.width = '30%';
        progTxt.textContent = 'Dosya yükleniyor...';

        const fd = new FormData();
        fd.append('excel_file', selectedFile);
        fd.append('_csrf_token', CSRF);

        fetch(BASE + '/panel/ogrenciler/excel-import', {method:'POST', body:fd})
            .then(r => r.json())
            .then(data => {
                progBar.style.width = '100%';
                progTxt.textContent = 'Tamamlandı.';
                setTimeout(() => prog.style.display = 'none', 600);

                if (!data.success) {
                    showSummary('danger', '❌ ' + data.message);
                    btn.disabled = false;
                    btn.textContent = 'Yükle ve İşle';
                    return;
                }

                const total = (data.successCount || 0) + (data.failCount || 0);
                const sumHtml = data.failCount === 0
                    ? `<div style="background:var(--t-green-bg);border:1px solid var(--t-green-bd);border-radius:8px;padding:.75rem 1rem;color:var(--t-green-fg)">
                         ✅ <strong>${data.successCount}</strong> öğrenci başarıyla eklendi.
                       </div>`
                    : `<div style="background:var(--t-amber-bg);border:1px solid var(--t-amber-bd);border-radius:8px;padding:.75rem 1rem;color:var(--t-amber-fg)">
                         ✅ <strong>${data.successCount}</strong> eklendi &nbsp;|&nbsp;
                         ❌ <strong>${data.failCount}</strong> hata
                       </div>`;
                showSummary(null, sumHtml);

                // Satır sonuçları
                const tbody = document.getElementById('xlsxResultsBody');
                tbody.innerHTML = '';
                (data.results || []).forEach(r => {
                    const isOk  = r.status === 'success';
                    const color = isOk ? 'var(--t-green-bg)' : 'var(--t-red-bg)';
                    const icon  = isOk ? '✅' : '❌';
                    const tr    = document.createElement('tr');
                    tr.style.background = color;
                    tr.innerHTML = `<td>${r.row}</td><td>${r.name}</td>
                        <td>${icon}</td><td style="font-size:.775rem">${r.msg}</td>`;
                    tbody.appendChild(tr);
                });
                document.getElementById('xlsxResultsWrap').style.display = 'block';

                btn.textContent = 'Yükle ve İşle';
                if (data.successCount > 0) {
                    btn.disabled = true; // prevent re-upload same file
                } else {
                    btn.disabled = false;
                }
            })
            .catch(err => {
                prog.style.display = 'none';
                showSummary('danger', '❌ Sunucu hatası: ' + err.message);
                btn.disabled = false;
                btn.textContent = 'Yükle ve İşle';
            });
    };

    function showSummary(type, html) {
        const el = document.getElementById('xlsxSummary');
        el.innerHTML = html;
        el.style.display = 'block';
    }
})();

// ── Excel Güncelle ──────────────────────────────────────────────
(function() {
    const CSRF = '<?= CSRF::token() ?>';
    const BASE  = '<?= $base ?>';
    let updateFile = null;

    window.updateFileSelected = function(input) {
        const file = input.files[0];
        if (!file) return;
        updateFile = file;
        document.getElementById('xlsxUpdateFileName').textContent = file.name + ' (' + (file.size/1024).toFixed(1) + ' KB)';
        document.getElementById('xlsxUpdateBtn').disabled = false;
        resetUpdate();
    };

    window.handleUpdateDrop = function(e) {
        e.preventDefault();
        const zone = document.getElementById('xlsxUpdateDropZone');
        zone.style.borderColor = 'var(--surface-3)';
        zone.style.background  = 'var(--surface-2)';
        const file = e.dataTransfer.files[0];
        if (!file) return;
        updateFile = file;
        document.getElementById('xlsxUpdateFileName').textContent = file.name + ' (' + (file.size/1024).toFixed(1) + ' KB)';
        document.getElementById('xlsxUpdateBtn').disabled = false;
        resetUpdate();
    };

    function resetUpdate() {
        document.getElementById('xlsxUpdateSummary').style.display = 'none';
        document.getElementById('xlsxUpdateResultsWrap').style.display = 'none';
        document.getElementById('xlsxUpdateProgress').style.display = 'none';
    }

    window.uploadUpdate = function() {
        if (!updateFile) return;
        const btn = document.getElementById('xlsxUpdateBtn');
        btn.disabled = true;
        btn.textContent = 'Güncelleniyor...';

        const prog    = document.getElementById('xlsxUpdateProgress');
        const progBar = document.getElementById('xlsxUpdateProgressBar');
        const progTxt = document.getElementById('xlsxUpdateProgressText');
        prog.style.display = 'block';
        progBar.style.width = '30%';
        progTxt.textContent = 'Dosya gönderiliyor...';

        const fd = new FormData();
        fd.append('excel_file', updateFile);
        fd.append('_csrf_token', CSRF);

        fetch(BASE + '/panel/ogrenciler/excel-guncelle', {method:'POST', body:fd})
            .then(r => r.json())
            .then(data => {
                progBar.style.width = '100%';
                progTxt.textContent = 'Tamamlandı.';
                setTimeout(() => prog.style.display = 'none', 600);

                if (!data.success) {
                    const el = document.getElementById('xlsxUpdateSummary');
                    el.innerHTML = `<div style="background:var(--t-red-bg);border:1px solid #fca5a5;border-radius:8px;padding:.75rem 1rem;color:var(--t-red-fg)">❌ ${data.message}</div>`;
                    el.style.display = 'block';
                    btn.disabled = false; btn.textContent = 'Güncelle';
                    return;
                }

                const sumEl = document.getElementById('xlsxUpdateSummary');
                const color = data.failCount === 0 ? 'var(--t-green-bg)' : 'var(--t-amber-bg)';
                const bcolor = data.failCount === 0 ? 'var(--t-green-bd)' : 'var(--t-amber-bd)';
                const tcolor = data.failCount === 0 ? 'var(--t-green-fg)' : 'var(--t-amber-fg)';
                sumEl.innerHTML = `<div style="background:${color};border:1px solid ${bcolor};border-radius:8px;padding:.75rem 1rem;color:${tcolor}">
                    ✅ <strong>${data.successCount}</strong> güncellendi &nbsp;|&nbsp;
                    ❌ <strong>${data.failCount}</strong> hata &nbsp;|&nbsp;
                    ⏭ <strong>${data.skipCount||0}</strong> atlandı
                </div>`;
                sumEl.style.display = 'block';

                const tbody = document.getElementById('xlsxUpdateResultsBody');
                tbody.innerHTML = '';
                (data.results || []).forEach(r => {
                    const isOk = r.status === 'success';
                    const tr = document.createElement('tr');
                    tr.style.background = isOk ? 'var(--t-green-bg)' : 'var(--t-red-bg)';
                    tr.innerHTML = `<td>${r.row}</td><td>${r.name}</td>
                        <td>${isOk ? '✅' : '❌'}</td><td style="font-size:.775rem">${r.msg}</td>`;
                    tbody.appendChild(tr);
                });
                document.getElementById('xlsxUpdateResultsWrap').style.display = 'block';
                btn.textContent = 'Güncelle';
                if (data.successCount > 0) btn.disabled = true;
                else btn.disabled = false;
            })
            .catch(err => {
                prog.style.display = 'none';
                const el = document.getElementById('xlsxUpdateSummary');
                el.innerHTML = `<div style="background:var(--t-red-bg);border:1px solid #fca5a5;border-radius:8px;padding:.75rem 1rem;color:var(--t-red-fg)">❌ Sunucu hatası: ${err.message}</div>`;
                el.style.display = 'block';
                btn.disabled = false; btn.textContent = 'Güncelle';
            });
    };
})();
</script>
<?php endif; ?>

<!-- Filtre Formu -->
<form method="GET" action="<?= $base ?>/panel/ogrenciler" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:2;min-width:180px">
            <label class="form-label">Ara</label>
            <input type="text" name="ara" value="<?= htmlspecialchars($search) ?>"
                   class="form-control" placeholder="Ad, soyad, TC, telefon...">
        </div>
        <div style="flex:1;min-width:140px">
            <label class="form-label">Sınıf</label>
            <select name="sinif" class="form-control">
                <option value="0">Tümü</option>
                <?php foreach ($classes as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $classId == $c['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex:1;min-width:120px">
            <label class="form-label">Durum</label>
            <select name="durum" class="form-control">
                <option value="active"    <?= $status === 'active'    ? 'selected' : '' ?>>Aktif</option>
                <option value="passive"   <?= in_array($status, ['passive', 'inactive'], true) ? 'selected' : '' ?>>Pasif</option>
                <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Askıda</option>
                <option value="all"       <?= $status === 'all'       ? 'selected' : '' ?>>Tümü</option>
            </select>
        </div>
        <div style="flex:1;min-width:140px">
            <label class="form-label">Dönem</label>
            <select name="donem" class="form-control">
                <option value="0">Tüm Dönemler</option>
                <?php foreach ($terms ?? [] as $term): ?>
                <option value="<?= $term['id'] ?>" <?= ($filterTermId ?? 0) == $term['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($term['name']) ?><?= $term['is_active'] ? ' ✓' : '' ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filtrele</button>
            <a href="<?= $base ?>/panel/ogrenciler" class="btn btn-secondary">Temizle</a>
        </div>
    </div>
</form>

<!-- Tablo -->
<div class="card">
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>Öğrenci No</th>
                    <th>TC / Telefon</th>
                    <th>Doğum Tarihi</th>
                    <th>Veli Bilgileri</th>
                    <th>Kurum Şubesi</th>
                    <th>Okul / Sınıf / Şube</th>
                    <th>Durum</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($students)): ?>
                <tr>
                    <td colspan="8" class="td-empty">
                        <div class="empty-state">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                            <h3>Öğrenci bulunamadı</h3>
                            <p><?= $search ? 'Arama kriterlerinizi değiştirin.' : 'Henüz öğrenci eklenmemiş.' ?></p>
                        </div>
                    </td>
                </tr>
            <?php else:
                $relLabels = [
                    'anne'    => 'Anne',
                    'baba'    => 'Baba',
                    'kardes'  => 'Kardeş',
                    '1derece' => '1. Derece',
                    '2derece' => '2. Derece',
                    'diger'   => 'Diğer',
                ];
                foreach ($students as $s):
                $initials = strtoupper(mb_substr($s['first_name'], 0, 1) . mb_substr($s['last_name'], 0, 1));
                $statusMap = ['active' => ['Aktif','green'], 'passive' => ['Pasif','gray'], 'inactive' => ['Pasif','gray'], 'suspended' => ['Askıda','amber']];
                [$sl, $sc] = $statusMap[$s['status']] ?? ['—','gray'];

                // Doğum tarihi güvenli biçimlendirme
                $birthFormatted = '—';
                $rawBirth = trim((string) ($s['birth_date'] ?? ''));
                if ($rawBirth !== '' && !str_starts_with($rawBirth, '0000')) {
                    $ts = strtotime($rawBirth);
                    if ($ts !== false && (int) date('Y', $ts) > 1900) {
                        $birthFormatted = date('d.m.Y', $ts);
                    }
                }

                // Veli bilgileri
                $stuGuardians = $guardiansByStudent[(int) $s['id']] ?? [];
                $primaryGuard = $stuGuardians[0] ?? null;
                $extraGuardCount = max(0, count($stuGuardians) - 1);
                $extraGuardTitle = '';
                if ($extraGuardCount > 0) {
                    $parts = [];
                    foreach ($stuGuardians as $gItem) {
                        $rl = $relLabels[$gItem['relationship'] ?? ''] ?? '';
                        $gn = trim(($gItem['first_name'] ?? '') . ' ' . ($gItem['last_name'] ?? ''));
                        $parts[] = ($rl ? $rl . ': ' : '') . $gn . (!empty($gItem['phone']) ? ' (' . $gItem['phone'] . ')' : '');
                    }
                    $extraGuardTitle = implode(' | ', $parts);
                }

                // Okul / Sınıf / Şube bilgisi
                $schoolGrade = trim((string) ($s['school_grade'] ?? ''));
                if ($schoolGrade === '0') $schoolGrade = '';
                $schoolSube  = trim((string) ($s['sube'] ?? ''));
                $schoolName  = trim((string) ($s['school_name'] ?? ''));
                $gradeSubeLine = trim($schoolGrade . ($schoolSube !== '' ? ($schoolGrade !== '' ? ' / ' : '') . $schoolSube : ''));
            ?>
                <tr class="student-row-clickable"
                    data-href="<?= $base ?>/panel/ogrenci/<?= (int) $s['id'] ?>"
                    tabindex="0"
                    role="link"
                    aria-label="<?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?> profilini aç">
                    <td data-label="Öğrenci">
                        <div class="d-flex align-center" style="gap:.625rem">
                            <?php if ($s['photo_path']): ?>
                                <img src="<?= $base ?>/<?= htmlspecialchars($s['photo_path']) ?>"
                                     style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0" alt="">
                            <?php elseif (file_exists(APP_ROOT . '/assets/Logo.png')): ?>
                                <img src="<?= $base ?>/assets/Logo.png" class="sp-list-avatar-logo" alt="Bilge Tercih">
                            <?php else: ?>
                                <div class="avatar avatar-sm avatar-blue"><?= $initials ?></div>
                            <?php endif; ?>
                            <div class="fw-600" style="color:var(--text-primary)">
                                <?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?>
                            </div>
                        </div>
                    </td>
                    <td class="text-muted text-sm nowrap" data-label="Öğrenci No"><?= htmlspecialchars($s['student_number'] ?? '—') ?></td>
                    <td class="text-sm nowrap" data-label="TC / Telefon">
                        <div>
                        <?php if ($s['tc_no']): ?>
                            <div><?= htmlspecialchars(tc_display($s['tc_no'])) ?></div>
                        <?php endif; ?>
                        <?php if (($s['phone'] ?? '') !== ''): ?>
                            <div><a href="tel:<?= htmlspecialchars(Phone::telHref($s['phone'])) ?>" class="text-muted fw-500"><?= htmlspecialchars(Phone::display($s['phone'])) ?></a></div>
                        <?php else: ?>
                            <div class="text-muted">—</div>
                        <?php endif; ?>
                        </div>
                    </td>
                    <td class="text-sm text-muted nowrap" data-label="Doğum Tarihi"><?= htmlspecialchars($birthFormatted) ?></td>
                    <td class="text-sm" data-label="Veli Bilgileri" <?= $extraGuardTitle ? 'title="' . htmlspecialchars($extraGuardTitle) . '"' : '' ?>>
                        <?php if ($primaryGuard):
                            $gName = trim(($primaryGuard['first_name'] ?? '') . ' ' . ($primaryGuard['last_name'] ?? ''));
                            $gRel  = $relLabels[$primaryGuard['relationship'] ?? ''] ?? '';
                        ?>
                            <div style="line-height:1.35">
                                <div class="fw-500" style="color:var(--text-primary)">
                                    <?= htmlspecialchars($gName ?: '—') ?>
                                    <?php if ($gRel): ?>
                                        <span class="text-xs text-muted">(<?= htmlspecialchars($gRel) ?>)</span>
                                    <?php endif; ?>
                                    <?php if ($extraGuardCount > 0): ?>
                                        <span class="badge badge-gray no-dot" style="font-size:.65rem;padding:.05rem .4rem;margin-left:.2rem">+<?= $extraGuardCount ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($primaryGuard['phone'])): ?>
                                    <div class="text-xs"><a href="tel:<?= htmlspecialchars(Phone::telHref($primaryGuard['phone'])) ?>" class="text-muted"><?= htmlspecialchars(Phone::display($primaryGuard['phone'])) ?></a></div>
                                <?php endif; ?>
                            </div>
                        <?php elseif (!empty($s['anne_tlf']) || !empty($s['baba_tlf'])): ?>
                            <div class="text-xs text-muted" style="line-height:1.4">
                                <?php if (!empty($s['anne_tlf'])): ?><div>Anne: <?= htmlspecialchars(Phone::display($s['anne_tlf'])) ?></div><?php endif; ?>
                                <?php if (!empty($s['baba_tlf'])): ?><div>Baba: <?= htmlspecialchars(Phone::display($s['baba_tlf'])) ?></div><?php endif; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Kurum Şubesi"><?= $s['class_name'] ? '<span class="badge badge-blue no-dot">' . htmlspecialchars($s['class_name']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                    <td class="text-sm" data-label="Okul / Sınıf / Şube">
                        <?php if ($gradeSubeLine !== '' || $schoolName !== ''): ?>
                            <div style="line-height:1.35">
                                <?php if ($gradeSubeLine !== ''): ?>
                                    <div style="color:var(--text-primary);font-weight:500"><?= htmlspecialchars($gradeSubeLine) ?></div>
                                <?php endif; ?>
                                <?php if ($schoolName !== ''): ?>
                                    <div class="text-muted text-xs" style="max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?= htmlspecialchars($schoolName) ?>">
                                        <?= htmlspecialchars($schoolName) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Durum"><span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Sayfalama -->
    <?php if ($totalPages > 1): ?>
    <div class="card-footer d-flex align-center justify-between">
        <div class="text-sm text-muted">
            Sayfa <?= $page ?> / <?= $totalPages ?>
        </div>
        <div class="d-flex" style="gap:.375rem">
            <?php
            $qBase = http_build_query(array_filter([
                'ara'   => $search,
                'sinif' => $classId ?: null,
                'durum' => $status !== 'active' ? $status : null,
            ]) + ['donem' => (int) ($filterTermId ?? 0)]); // 0 = "Tüm Dönemler" da korunmalı
            for ($p = max(1, $page-2); $p <= min($totalPages, $page+2); $p++):
            ?>
            <a href="<?= $base ?>/panel/ogrenciler?sayfa=<?= $p ?>&<?= $qBase ?>"
               class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>">
                <?= $p ?>
            </a>
            <?php endfor; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
// Tıklanabilir öğrenci satırları
(function () {
    document.querySelectorAll('tr.student-row-clickable[data-href]').forEach(function (tr) {
        tr.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select, textarea, label')) return;
            const sel = window.getSelection && window.getSelection().toString();
            if (sel && sel.length > 0) return;
            const url = tr.dataset.href;
            if (!url) return;
            if (e.ctrlKey || e.metaKey) {
                window.open(url, '_blank', 'noopener');
            } else {
                window.location.href = url;
            }
        });
        tr.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (tr.dataset.href) window.location.href = tr.dataset.href;
            }
        });
    });
})();
</script>

<?php if ($canCreate):
    $mOld  = $modalOld ?? [];
    $mErr  = $modalErrors ?? [];
    $mVal  = static fn(string $k, string $def = '') => htmlspecialchars((string) ($mOld[$k] ?? $def));
    $mTermId = (int) ($mOld['term_id'] ?? $activeTermId ?? 0);
    $mReq  = '<span class="req">*</span>';

    $mGuardians = [];
    if (!empty($mOld['veli_phone']) && is_array($mOld['veli_phone'])) {
        foreach ($mOld['veli_phone'] as $gi => $gPhone) {
            $mGuardians[] = [
                'phone'               => $gPhone,
                'first_name'          => $mOld['veli_first_name'][$gi]          ?? '',
                'last_name'           => $mOld['veli_last_name'][$gi]           ?? '',
                'relationship'        => $mOld['veli_relationship'][$gi]        ?? 'diger',
                'is_primary'          => (int) ($mOld['veli_is_primary'][$gi]   ?? ($gi === 0 ? 1 : 0)),
                'no_payment_reminder' => !empty($mOld['veli_no_payment_reminder'][$gi]) ? 1 : 0,
            ];
        }
    }
    $nsDefs     = $studentDefs ?? ['referans' => [], 'kurs_tipi' => [], 'alan_bolum_dal' => []];
    $nsTeachers = $teachers ?? [];
    $nsRenderOpts = static function (array $list, string $selected): string {
        $html  = '<option value="">— Seçiniz —</option>';
        $found = false;
        foreach ($list as $item) {
            $n = (string) ($item['name'] ?? '');
            if ($n === '') continue;
            $sel = ($selected !== '' && $selected === $n);
            if ($sel) $found = true;
            $html .= '<option value="' . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '"' . ($sel ? ' selected' : '') . '>'
                   . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        if ($selected !== '' && !$found) {
            $html .= '<option value="' . htmlspecialchars($selected, ENT_QUOTES, 'UTF-8') . '" selected>'
                   . htmlspecialchars($selected, ENT_QUOTES, 'UTF-8') . ' (eski kayıt)</option>';
        }
        return $html;
    };
?>
<!-- ── YENİ ÖĞRENCİ EKLE — SÜRÜKLENEBİLİR & BOYUTLANDIRILABİLİR PENCERE ── -->
<div id="newStudentModal" class="modal-backdrop ns-window-backdrop" data-static-backdrop="1" aria-hidden="true">
    <div id="newStudentWindow" class="ns-window" role="dialog" aria-modal="true" aria-labelledby="nsWinTitle">

        <!-- Pencere Başlığı (sürükleme tutamacı) -->
        <div class="ns-window-header" id="nsWinHeader">
            <div class="ns-window-title-wrap">
                <h3 class="ns-window-title" id="nsWinTitle">Yeni Öğrenci Ekle</h3>
                <div class="ns-window-subtitle">Öğrenci Kayıt Formu</div>
            </div>
            <button type="button" class="modal-close" data-ns-close aria-label="Pencereyi Kapat" title="Kapat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>

        <!-- Form Gövdesi -->
        <form method="POST" action="<?= $base ?>/panel/ogrenci/kaydet" id="nsStudentForm" enctype="multipart/form-data" novalidate
              style="display:flex;flex-direction:column;flex:1;min-height:0">
            <?= CSRF::field() ?>

            <div class="ns-window-body" id="nsWinBody">
                <div id="nsGeneralError" class="alert alert-danger mb-3" style="<?= empty($mErr['general']) ? 'display:none' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    <span id="nsGeneralErrorText"><?= htmlspecialchars((string) ($mErr['general'] ?? '')) ?></span>
                </div>

                <div class="ns-form-grid">
                    <!-- SOL KOLON: Kişisel Bilgiler + Adres & Sağlık -->
                    <div class="ns-form-col">
                        <!-- Kişisel Bilgiler -->
                        <div class="ns-card">
                            <div class="ns-card-head blue">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                    Kişisel Bilgiler
                                </span>
                            </div>
                            <div class="ns-card-body">
                                <div class="form-row cols-2">
                                    <div class="form-group">
                                        <label class="form-label">Ad <?= $mReq ?></label>
                                        <input type="text" name="first_name" class="form-control cap-name <?= isset($mErr['first_name']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('first_name') ?>" required autocomplete="given-name" style="text-transform:uppercase">
                                        <div class="form-error" data-err-for="first_name"><?= htmlspecialchars((string) ($mErr['first_name'] ?? '')) ?></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Soyad <?= $mReq ?></label>
                                        <input type="text" name="last_name" class="form-control cap-name <?= isset($mErr['last_name']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('last_name') ?>" required autocomplete="family-name" style="text-transform:uppercase">
                                        <div class="form-error" data-err-for="last_name"><?= htmlspecialchars((string) ($mErr['last_name'] ?? '')) ?></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">TC Kimlik No <?= $mReq ?></label>
                                        <input type="text" name="tc_no" id="nsTcInput" class="form-control <?= isset($mErr['tc_no']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('tc_no') ?>" maxlength="11" pattern="\d{11}" inputmode="numeric" required>
                                        <div class="form-error" data-err-for="tc_no"><?= htmlspecialchars((string) ($mErr['tc_no'] ?? '')) ?></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Telefon <?= $mReq ?></label>
                                        <input type="tel" name="phone" class="form-control <?= isset($mErr['phone']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('phone') ?>" required autocomplete="tel">
                                        <div class="form-error" data-err-for="phone"><?= htmlspecialchars((string) ($mErr['phone'] ?? '')) ?></div>
                                    </div>
                                    <div class="form-group" id="nsTcRenewWrap" style="grid-column:1/-1;display:none">
                                        <div id="nsTcRenewBox" style="padding:.75rem;border:1px solid var(--t-blue-bd);background:var(--t-blue-bg);border-radius:8px;font-size:.82rem">
                                            <div id="nsTcRenewMsg" style="margin-bottom:.5rem"></div>
                                            <div class="d-flex" style="gap:.5rem;flex-wrap:wrap;align-items:center">
                                                <select name="class_id" form="nsTcRenewForm" class="form-control form-control-sm" style="max-width:190px">
                                                    <option value="0">Şube seçmeden</option>
                                                    <?php foreach ($classes as $c): ?>
                                                    <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <label style="display:flex;align-items:center;gap:.25rem;margin:0;font-size:.8rem">
                                                    <input type="checkbox" name="bump_grade" value="1" form="nsTcRenewForm" checked> Sınıf seviyesini +1 yükselt
                                                </label>
                                                <button type="submit" form="nsTcRenewForm" class="btn btn-primary btn-sm" id="nsTcRenewBtn">Bu Döneme Kaydı Yenile</button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">E-posta</label>
                                        <input type="email" name="email" class="form-control"
                                               value="<?= $mVal('email') ?>" autocomplete="email">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Doğum Tarihi <?= $mReq ?></label>
                                        <input type="date" name="birth_date" class="form-control <?= isset($mErr['birth_date']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('birth_date') ?>" required>
                                        <div class="form-error" data-err-for="birth_date"><?= htmlspecialchars((string) ($mErr['birth_date'] ?? '')) ?></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Cinsiyet</label>
                                        <select name="gender" class="form-control">
                                            <option value="">— Seçiniz —</option>
                                            <option value="male"   <?= ($mOld['gender'] ?? '') === 'male'   ? 'selected' : '' ?>>Erkek</option>
                                            <option value="female" <?= ($mOld['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Kız</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Kan Grubu</label>
                                        <select name="blood_type" class="form-control">
                                            <option value="">— Seçiniz —</option>
                                            <?php foreach (['A+','A-','B+','B-','AB+','AB-','0+','0-'] as $bt): ?>
                                            <option value="<?= $bt ?>" <?= ($mOld['blood_type'] ?? '') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Referans</label>
                                        <select name="reference_source" class="form-control">
                                            <?= $nsRenderOpts($nsDefs['referans'] ?? [], (string) ($mOld['reference_source'] ?? '')) ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Fotoğraf</label>
                                        <input type="file" name="photo" class="form-control <?= isset($mErr['photo']) ? 'is-error' : '' ?>" accept="image/jpeg,image/png,image/webp">
                                        <div class="form-error" data-err-for="photo"><?= htmlspecialchars((string) ($mErr['photo'] ?? '')) ?></div>
                                        <small class="text-muted" style="font-size:.72rem">JPG, PNG veya WebP. Maks. 2MB.</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Adres & Sağlık -->
                        <div class="ns-card">
                            <div class="ns-card-head orange">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    Adres &amp; Sağlık
                                </span>
                            </div>
                            <div class="ns-card-body">
                                <div class="form-row cols-2">
                                    <?php
                                    // İl / İlçe sabit listeden (v44); yeni kayıtta Antalya / Manavgat seçili gelir
                                    $ilIlceCity     = empty($mOld) ? IlIlce::DEFAULT_IL : (string) ($mOld['city'] ?? '');
                                    $ilIlceDistrict = empty($mOld) ? IlIlce::DEFAULT_ILCE : (string) ($mOld['district'] ?? '');
                                    $ilIlceErrors   = $mErr;
                                    $ilIlceId       = 'ns';
                                    require __DIR__ . '/_il_ilce_fields.php';
                                    ?>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Açık Adres</label>
                                        <textarea name="address" class="form-control" rows="2"><?= $mVal('address') ?></textarea>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Sağlık Notları</label>
                                        <textarea name="health_notes" class="form-control" rows="2" placeholder="Alerji, kronik hastalık vb."><?= $mVal('health_notes') ?></textarea>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Not</label>
                                        <textarea name="notes" class="form-control" rows="2" placeholder="Öğrenciye ait genel notlar..."><?= $mVal('notes') ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SAĞ KOLON: Okul Bilgileri + Veli / Vasi + Giriş Bilgileri -->
                    <div class="ns-form-col">
                        <!-- Okul Bilgileri -->
                        <div class="ns-card">
                            <div class="ns-card-head teal">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                                    Okul Bilgileri
                                </span>
                            </div>
                            <div class="ns-card-body">
                                <div class="form-row cols-2">
                                    <div class="form-group">
                                        <label class="form-label">Dönem</label>
                                        <select name="term_id" class="form-control">
                                            <option value="0">— Otomatik Belirle —</option>
                                            <?php foreach ($terms ?? [] as $term): ?>
                                            <option value="<?= (int) $term['id'] ?>" <?= $mTermId === (int) $term['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($term['name']) ?><?= !empty($term['is_active']) ? ' ✓' : '' ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted" style="font-size:.72rem">Boş bırakılırsa tarihe göre atanır.</small>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Okul Sınıfı</label>
                                        <select name="school_grade" class="form-control">
                                            <option value="">— Seçiniz —</option>
                                            <?php foreach (['5. Sınıf','6. Sınıf','7. Sınıf','8. Sınıf','9. Sınıf','10. Sınıf','11. Sınıf','12. Sınıf','Mezun'] as $g): ?>
                                            <option value="<?= $g ?>" <?= ($mOld['school_grade'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Kurum Şubesi</label>
                                        <select name="class_id" class="form-control">
                                            <option value="0">— Atanmamış —</option>
                                            <?php foreach ($classes as $c): ?>
                                            <option value="<?= (int) $c['id'] ?>" <?= (int) ($mOld['class_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($c['name']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Kurs Tipi</label>
                                        <select name="course_type" class="form-control">
                                            <?= $nsRenderOpts($nsDefs['kurs_tipi'] ?? [], (string) ($mOld['course_type'] ?? '')) ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Danışman Öğretmen</label>
                                        <select name="advisor_teacher_id" class="form-control">
                                            <option value="0">— Seçiniz —</option>
                                            <?php $nsSelAdv = (int) ($mOld['advisor_teacher_id'] ?? 0); ?>
                                            <?php foreach ($nsTeachers as $t): ?>
                                            <option value="<?= (int) $t['id'] ?>" <?= $nsSelAdv === (int) $t['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($t['name']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Alan Bölüm Dal</label>
                                        <select name="department_field" class="form-control">
                                            <?= $nsRenderOpts($nsDefs['alan_bolum_dal'] ?? [], (string) ($mOld['department_field'] ?? '')) ?>
                                        </select>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Okul Adı</label>
                                        <input type="text" name="school_name" class="form-control" value="<?= $mVal('school_name') ?>" maxlength="150" data-okul-sec>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Veli / Vasi Bilgileri -->
                        <div class="ns-card">
                            <div class="ns-card-head purple">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    Veli / Vasi Bilgileri
                                </span>
                                <button type="button" class="btn btn-xs" id="nsAddGuardianBtn"
                                        style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.35)">
                                    + Veli Ekle
                                </button>
                            </div>
                            <div class="ns-card-body">
                                <div id="nsGuardianContainer"></div>
                                <p class="text-muted" style="font-size:.72rem;margin:.35rem 0 0">
                                    En fazla 3 veli. ★ Öncelikli veli SMS ve bildirimler için kullanılır.
                                </p>
                            </div>
                        </div>

                        <!-- Giriş Bilgileri -->
                        <div class="ns-card">
                            <div class="ns-card-head slate">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                    Giriş Bilgileri
                                </span>
                                <span style="font-size:.7rem;background:rgba(255,255,255,.18);padding:.15rem .55rem;border-radius:999px">Otomatik</span>
                            </div>
                            <div class="ns-card-body">
                                <div class="alert alert-info" style="margin:0;padding:.65rem .85rem;font-size:.82rem">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                    <div style="line-height:1.5">
                                        <strong>Kullanıcı adı:</strong> TC kimlik numarası<br>
                                        <strong>Şifre:</strong> Kayıttan sonra öğrenci kartında <strong>«Şifre paylaş»</strong> ile geçici şifre gönderilir<br>
                                        <span style="font-size:.75rem;color:var(--text-muted)">Öğrenci ilk girişte kendi şifresini belirler.</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sağ Alt: Vazgeç + Yeşil Öğrenci Ekle yan yana -->
            <div class="ns-window-footer">
                <button type="button" class="btn btn-secondary" data-ns-close>Vazgeç</button>
                <button type="submit" class="btn btn-success" id="nsSubmitBtn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                    Öğrenci Ekle
                </button>
            </div>
        </form>

        <!-- 8 yönlü boyutlandırma tutamakları -->
        <div class="ns-resize-handle ns-resize-n"  data-ns-resize="n"></div>
        <div class="ns-resize-handle ns-resize-s"  data-ns-resize="s"></div>
        <div class="ns-resize-handle ns-resize-e"  data-ns-resize="e"></div>
        <div class="ns-resize-handle ns-resize-w"  data-ns-resize="w"></div>
        <div class="ns-resize-handle ns-resize-ne" data-ns-resize="ne"></div>
        <div class="ns-resize-handle ns-resize-nw" data-ns-resize="nw"></div>
        <div class="ns-resize-handle ns-resize-sw" data-ns-resize="sw"></div>
        <div class="ns-resize-handle ns-resize-se" data-ns-resize="se" title="Boyutlandırmak için sürükleyin"></div>
    </div>
</div>

<!-- TC Yenileme gizli formu -->
<form id="nsTcRenewForm" method="POST" action="" style="display:none">
    <?= CSRF::field() ?>
    <input type="hidden" name="term_id" value="<?= (int) $mTermId ?>">
</form>

<!-- Veli Kart Şablonu -->
<template id="nsGuardianCardTpl">
    <div class="guardian-card" style="border:1px solid var(--border);border-radius:8px;padding:.75rem;margin-bottom:.625rem;background:var(--surface-2)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.55rem">
            <span class="guardian-label" style="font-weight:600;font-size:.8rem;color:var(--text-muted)">1. Veli</span>
            <div style="display:flex;gap:.35rem;align-items:center">
                <button type="button" class="btn btn-xs btn-secondary priority-btn" title="Öncelikli veli olarak işaretle">☆ Öncelikli</button>
                <input type="hidden" name="veli_is_primary[]" class="is-primary-input" value="0">
                <button type="button" class="btn btn-xs btn-danger remove-guardian-btn">✕ Kaldır</button>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.55rem">
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Yakınlık</label>
                <select name="veli_relationship[]" class="form-control">
                    <option value="anne">Anne</option>
                    <option value="baba">Baba</option>
                    <option value="kardes">Kardeş</option>
                    <option value="1derece">1. Derece Yakın</option>
                    <option value="2derece">2. Derece Yakın</option>
                    <option value="diger">Diğer</option>
                </select>
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Telefon</label>
                <div style="display:flex;gap:.3rem">
                    <input type="tel" name="veli_phone[]" class="form-control veli-phone-input" placeholder="5xx xxx xx xx" autocomplete="tel">
                    <button type="button" class="btn btn-sm btn-secondary veli-lookup-btn" style="flex-shrink:0;padding:.3rem .5rem" title="Telefona göre ara">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </button>
                </div>
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Ad</label>
                <input type="text" name="veli_first_name[]" class="form-control cap-name" placeholder="AD" style="text-transform:uppercase">
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Soyad</label>
                <input type="text" name="veli_last_name[]" class="form-control cap-name" placeholder="SOYAD" style="text-transform:uppercase">
            </div>
            <div class="form-group" style="grid-column:1/-1;margin:.15rem 0 0">
                <input type="hidden" name="veli_no_payment_reminder[]" class="no-payment-reminder-input" value="0">
                <label style="display:inline-flex;align-items:center;gap:.45rem;font-size:.78rem;cursor:pointer;margin:0;color:var(--text-secondary)">
                    <input type="checkbox" class="no-payment-reminder-cb">
                    <span>Veli Ödeme ikazı gönderilmesin</span>
                </label>
            </div>
        </div>
    </div>
</template>

<script>
(function () {
    const BASE = '<?= $base ?>';
    const backdrop = document.getElementById('newStudentModal');
    const winEl    = document.getElementById('newStudentWindow');
    const headerEl = document.getElementById('nsWinHeader');
    const openBtn  = document.getElementById('openNewStudentBtn');
    const formEl   = document.getElementById('nsStudentForm');
    if (!backdrop || !winEl || !formEl) return;

    function getUiZoom() {
        const z = parseFloat(getComputedStyle(document.documentElement).zoom);
        return (!isNaN(z) && z > 0) ? z : 1;
    }

    function getViewport() {
        const z = getUiZoom();
        return { w: window.innerWidth / z, h: window.innerHeight / z };
    }

    let positioned = false;
    function centerWindow() {
        const vp = getViewport();
        const w  = Math.min(1120, Math.max(420, Math.round(vp.w * 0.88)));
        const h  = Math.min(820,  Math.max(400, Math.round(vp.h * 0.88)));
        winEl.style.width  = w + 'px';
        winEl.style.height = h + 'px';
        winEl.style.left   = Math.max(12, Math.round((vp.w - w) / 2)) + 'px';
        winEl.style.top    = Math.max(12, Math.round((vp.h - h) / 2)) + 'px';
        positioned = true;
    }

    function openWindow() {
        backdrop.classList.add('open');
        backdrop.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        if (!positioned) centerWindow();
    }

    function closeWindow() {
        backdrop.classList.remove('open');
        backdrop.setAttribute('aria-hidden', 'true');
        if (window.btModal) window.btModal.close(backdrop);
        else document.body.style.overflow = '';
    }

    openBtn?.addEventListener('click', openWindow);
    backdrop.querySelectorAll('[data-ns-close]').forEach(btn => {
        btn.addEventListener('click', closeWindow);
    });

    // ── SÜRÜKLEME (Drag) ─────────────────────────────────────────
    let dragState = null;
    headerEl.addEventListener('mousedown', function (e) {
        if (e.button !== 0 || e.target.closest('button, a, input, select')) return;
        e.preventDefault();
        const z = getUiZoom();
        dragState = {
            startX: e.clientX,
            startY: e.clientY,
            origLeft: parseFloat(winEl.style.left) || 0,
            origTop:  parseFloat(winEl.style.top)  || 0,
            zoom: z,
        };
        winEl.classList.add('is-dragging');
    });

    // ── BOYUTLANDIRMA (8-yönlü Resize) ──────────────────────────
    let resizeState = null;
    winEl.querySelectorAll('[data-ns-resize]').forEach(handle => {
        handle.addEventListener('mousedown', function (e) {
            if (e.button !== 0) return;
            e.preventDefault();
            e.stopPropagation();
            const z = getUiZoom();
            resizeState = {
                dir: handle.dataset.nsResize,
                startX: e.clientX,
                startY: e.clientY,
                origLeft:   parseFloat(winEl.style.left)   || 0,
                origTop:    parseFloat(winEl.style.top)    || 0,
                origWidth:  parseFloat(winEl.style.width)  || winEl.offsetWidth,
                origHeight: parseFloat(winEl.style.height) || winEl.offsetHeight,
                zoom: z,
            };
            winEl.classList.add('is-resizing');
        });
    });

    document.addEventListener('mousemove', function (e) {
        if (dragState) {
            const vp = getViewport();
            const dx = (e.clientX - dragState.startX) / dragState.zoom;
            const dy = (e.clientY - dragState.startY) / dragState.zoom;
            const w  = parseFloat(winEl.style.width) || winEl.offsetWidth;
            const minLeft = -(w - 120);
            const maxLeft = vp.w - 120;
            const maxTop  = vp.h - 60;
            const newLeft = Math.min(maxLeft, Math.max(minLeft, dragState.origLeft + dx));
            const newTop  = Math.min(maxTop,  Math.max(8,       dragState.origTop  + dy));
            winEl.style.left = Math.round(newLeft) + 'px';
            winEl.style.top  = Math.round(newTop)  + 'px';
            return;
        }
        if (resizeState) {
            const vp = getViewport();
            const dx = (e.clientX - resizeState.startX) / resizeState.zoom;
            const dy = (e.clientY - resizeState.startY) / resizeState.zoom;
            const minW = 420, minH = 380;
            const maxW = vp.w - 24, maxH = vp.h - 24;
            let l = resizeState.origLeft;
            let t = resizeState.origTop;
            let w = resizeState.origWidth;
            let h = resizeState.origHeight;
            const dir = resizeState.dir;

            if (dir.includes('e')) {
                w = Math.min(maxW, Math.max(minW, resizeState.origWidth + dx));
            }
            if (dir.includes('s')) {
                h = Math.min(maxH, Math.max(minH, resizeState.origHeight + dy));
            }
            if (dir.includes('w')) {
                const nextW = Math.min(maxW, Math.max(minW, resizeState.origWidth - dx));
                l = resizeState.origLeft + (resizeState.origWidth - nextW);
                w = nextW;
            }
            if (dir.includes('n')) {
                const nextH = Math.min(maxH, Math.max(minH, resizeState.origHeight - dy));
                t = Math.max(8, resizeState.origTop + (resizeState.origHeight - nextH));
                h = nextH;
            }

            winEl.style.left   = Math.round(l) + 'px';
            winEl.style.top    = Math.round(t) + 'px';
            winEl.style.width  = Math.round(w) + 'px';
            winEl.style.height = Math.round(h) + 'px';
        }
    });

    document.addEventListener('mouseup', function () {
        if (dragState) {
            dragState = null;
            winEl.classList.remove('is-dragging');
        }
        if (resizeState) {
            resizeState = null;
            winEl.classList.remove('is-resizing');
        }
    });

    // ── VELİ KARTLARI ───────────────────────────────────────────
    const gContainer = document.getElementById('nsGuardianContainer');
    const gTpl       = document.getElementById('nsGuardianCardTpl');
    const addGBtn    = document.getElementById('nsAddGuardianBtn');
    const initialGuardians = <?= json_encode(array_values($mGuardians)) ?>;
    let gCount = 0;

    function updateGControls() {
        if (addGBtn) addGBtn.disabled = gCount >= 3;
        const labels = ['1. Veli', '2. Veli', '3. Veli'];
        gContainer.querySelectorAll('.guardian-card').forEach((card, i) => {
            const lbl = card.querySelector('.guardian-label');
            if (lbl) lbl.textContent = labels[i] || 'Veli';
        });
    }

    function markGPrimary(btn) {
        gContainer.querySelectorAll('.priority-btn').forEach(b => {
            b.innerHTML = '☆ Öncelikli';
            b.style.color = '';
            b.closest('.guardian-card').querySelector('.is-primary-input').value = '0';
        });
        btn.innerHTML = '★ Öncelikli';
        btn.style.color = 'var(--warning, #d97706)';
        btn.closest('.guardian-card').querySelector('.is-primary-input').value = '1';
    }

    async function lookupG(phoneInput) {
        const phone = (phoneInput.value || '').replace(/\D/g, '');
        if (phone.length < 10) return;
        const card = phoneInput.closest('.guardian-card');
        const fnIn = card.querySelector('[name="veli_first_name[]"]');
        const lnIn = card.querySelector('[name="veli_last_name[]"]');
        try {
            const r = await fetch(BASE + '/panel/ogrenci/veli-ara?telefon=' + encodeURIComponent(phone), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await r.json();
            if (data.found) {
                if (fnIn && !fnIn.value) fnIn.value = data.first_name.toLocaleUpperCase('tr-TR');
                if (lnIn && !lnIn.value) lnIn.value = data.last_name.toLocaleUpperCase('tr-TR');
                phoneInput.style.borderColor = 'var(--success, #16a34a)';
                phoneInput.title = 'Kayıtlı veli: ' + data.first_name + ' ' + data.last_name;
            } else {
                phoneInput.style.borderColor = '';
                phoneInput.title = '';
            }
        } catch (err) {}
    }

    function addGCard(data) {
        if (gCount >= 3) return;
        const card = gTpl.content.cloneNode(true).querySelector('.guardian-card');
        const idx = gCount++;
        const priBtn   = card.querySelector('.priority-btn');
        const remBtn   = card.querySelector('.remove-guardian-btn');
        const phoneIn  = card.querySelector('.veli-phone-input');
        const lookupBt = card.querySelector('.veli-lookup-btn');

        priBtn.addEventListener('click', () => markGPrimary(priBtn));
        remBtn.addEventListener('click', () => {
            const wasPri = card.querySelector('.is-primary-input').value === '1';
            card.remove();
            gCount--;
            updateGControls();
            if (wasPri) {
                const first = gContainer.querySelector('.guardian-card .priority-btn');
                if (first) markGPrimary(first);
            }
        });
        phoneIn.addEventListener('blur', () => lookupG(phoneIn));
        lookupBt.addEventListener('click', () => lookupG(phoneIn));
        const noRemCb = card.querySelector('.no-payment-reminder-cb');
        const noRemIn = card.querySelector('.no-payment-reminder-input');
        if (noRemCb && noRemIn) {
            noRemCb.addEventListener('change', () => { noRemIn.value = noRemCb.checked ? '1' : '0'; });
        }

        if (data) {
            const relSel = card.querySelector('[name="veli_relationship[]"]');
            if (relSel && data.relationship) relSel.value = data.relationship;
            if (data.phone) phoneIn.value = data.phone;
            const fnIn = card.querySelector('[name="veli_first_name[]"]');
            if (fnIn && data.first_name) fnIn.value = data.first_name.toLocaleUpperCase('tr-TR');
            const lnIn = card.querySelector('[name="veli_last_name[]"]');
            if (lnIn && data.last_name) lnIn.value = data.last_name.toLocaleUpperCase('tr-TR');
            const noRem = data.no_payment_reminder == 1;
            if (noRemCb) noRemCb.checked = noRem;
            if (noRemIn) noRemIn.value = noRem ? '1' : '0';
        }

        gContainer.appendChild(card);
        if ((data && data.is_primary == 1) || (!data && idx === 0)) {
            markGPrimary(priBtn);
        }
        updateGControls();
    }

    addGBtn?.addEventListener('click', () => addGCard(null));
    if (initialGuardians.length > 0) {
        initialGuardians.forEach(g => addGCard(g));
    } else {
        addGCard({ is_primary: 1 });
    }

    // ── AD/SOYAD BÜYÜK HARF ─────────────────────────────────────
    formEl.addEventListener('input', function (e) {
        if (e.target.classList.contains('cap-name')) {
            const pos = e.target.selectionStart;
            e.target.value = e.target.value.toLocaleUpperCase('tr-TR');
            try { e.target.setSelectionRange(pos, pos); } catch (err) {}
        }
    });

    // ── TC İLE KAYIT YENİLEME ───────────────────────────────────
    const tcInput = document.getElementById('nsTcInput');
    const tcWrap  = document.getElementById('nsTcRenewWrap');
    const tcForm  = document.getElementById('nsTcRenewForm');
    let tcTimer = null;
    async function lookupTc() {
        if (!tcInput || !tcWrap || !tcForm) return;
        const tc = tcInput.value.replace(/\D/g, '');
        if (tc.length !== 11) { tcWrap.style.display = 'none'; return; }
        try {
            const r = await fetch(BASE + '/panel/ogrenci/tc-ara?tc=' + encodeURIComponent(tc), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const d = await r.json();
            if (!d.found) { tcWrap.style.display = 'none'; return; }
            const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
            let html = '<strong>' + esc(d.name) + '</strong> sistemde kayıtlı'
                     + (d.last_term ? ' (son kayıt: ' + esc(d.last_term) + (d.last_class ? ' · ' + esc(d.last_class) : '') + ')' : '') + '.';
            if (d.school_grade) html += ' Sınıf: ' + esc(d.school_grade) + (d.next_grade && d.next_grade !== d.school_grade ? ' → ' + esc(d.next_grade) : '') + '.';
            const btn = document.getElementById('nsTcRenewBtn');
            if (d.enrolled_in_term) {
                html += '<br><span style="color:#b45309">Bu öğrenci <strong>' + esc(d.term_name) + '</strong> döneminde zaten kayıtlı.</span>';
                btn.textContent = 'Şube / Dönem Kaydını Güncelle';
            } else {
                html += '<br>Yeni kayıt açmak yerine <strong>' + esc(d.term_name) + '</strong> dönemine kaydını yenileyin.';
                btn.textContent = 'Bu Döneme Kaydı Yenile';
            }
            document.getElementById('nsTcRenewMsg').innerHTML = html;
            tcForm.action = BASE + '/panel/ogrenci/' + d.id + '/kayit-yenile';
            tcWrap.style.display = 'block';
        } catch (err) { tcWrap.style.display = 'none'; }
    }
    tcInput?.addEventListener('input', () => { clearTimeout(tcTimer); tcTimer = setTimeout(lookupTc, 350); });
    tcInput?.addEventListener('blur', lookupTc);

    // ── AJAX FORM GÖNDERİMİ (hata olursa pencere kapanmaz) ──────
    function clearErrors() {
        const gen = document.getElementById('nsGeneralError');
        if (gen) gen.style.display = 'none';
        formEl.querySelectorAll('.form-error[data-err-for]').forEach(el => { el.textContent = ''; });
        formEl.querySelectorAll('.form-control.is-error').forEach(el => el.classList.remove('is-error'));
    }

    function showErrors(errors) {
        let firstEl = null;
        Object.keys(errors || {}).forEach(key => {
            if (key === 'general') {
                const gen = document.getElementById('nsGeneralError');
                const txt = document.getElementById('nsGeneralErrorText');
                if (gen && txt) { txt.textContent = errors[key]; gen.style.display = 'flex'; }
                if (!firstEl) firstEl = gen;
                return;
            }
            const errBox = formEl.querySelector('.form-error[data-err-for="' + key + '"]');
            const input  = formEl.querySelector('[name="' + key + '"]');
            if (errBox) errBox.textContent = errors[key];
            if (input)  input.classList.add('is-error');
            if (!firstEl && (input || errBox)) firstEl = input || errBox;
        });
        if (firstEl && typeof firstEl.scrollIntoView === 'function') {
            firstEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    formEl.addEventListener('submit', async function (e) {
        e.preventDefault();
        clearErrors();
        const btn = document.getElementById('nsSubmitBtn');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner"></span> Kaydediliyor...';

        try {
            const fd = new FormData(formEl);
            const res = await fetch(formEl.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd,
                credentials: 'same-origin',
            });
            const data = await res.json();
            if (data.success) {
                window.location.href = data.redirect || (BASE + '/panel/ogrenciler');
                return;
            }
            showErrors(data.errors || { general: data.error || 'Kayıt sırasında hata oluştu.' });
        } catch (err) {
            showErrors({ general: 'Sunucuya bağlanılamadı. Lütfen tekrar deneyin.' });
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });

    <?php if (!empty($openNewModal)): ?>
    openWindow();
    <?php endif; ?>
})();
</script>
<?php endif; ?>

