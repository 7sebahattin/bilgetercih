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

<?php if ($canCreate) { require __DIR__ . '/_new_student_window.php'; } ?>

