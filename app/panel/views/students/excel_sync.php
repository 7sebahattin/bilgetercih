<?php /* Excel ile Eşleştir & Güncelle */ ?>

<style>
.sync-stat-box { background:var(--surface-2); border:1px solid var(--border); border-radius:10px; padding:.875rem 1.25rem; text-align:center; }
.sync-stat-num { font-size:1.75rem; font-weight:700; line-height:1.1; }
.sync-stat-lbl { font-size:.75rem; color:var(--text-muted); margin-top:.25rem; }
.diff-badge    { display:inline-block; background:var(--t-amber-bg); border:1px solid var(--t-amber-bd); color:var(--t-amber-fg); border-radius:4px; font-size:.7rem; padding:1px 5px; margin:1px; }
.new-badge     { background:var(--t-green-bg); border-color:var(--t-green-bd); color:var(--t-green-fg); }
.row-detail td { background:var(--surface-2); padding:.5rem 1.25rem; }
.field-row     { display:flex; align-items:center; gap:.5rem; padding:.3rem 0; border-bottom:1px solid var(--border); }
.field-row:last-child { border-bottom:none; }
.field-label   { width:115px; font-size:.75rem; color:var(--text-muted); flex-shrink:0; }
.field-cur     { width:175px; font-size:.8rem; color:#94a3b8; text-decoration:line-through; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; flex-shrink:0; }
.field-new     { flex:1; }
.field-new input { width:100%; border:1px solid var(--border); border-radius:4px; padding:3px 7px; font-size:.8rem; background:var(--card-bg); }
.field-new input.changed { border-color:#2563eb; background:var(--t-blue-bg); }
.arrow-icon    { color:#cbd5e1; flex-shrink:0; }
.sync-tabs     { display:flex; gap:.375rem; flex-wrap:wrap; }
.sync-tab      { padding:.35rem .8rem; border-radius:6px; border:1px solid var(--border); background:var(--card-bg); cursor:pointer; font-size:.8rem; font-weight:500; transition:all .15s; }
.sync-tab.active { background:#1d4ed8; color:#fff; border-color:#1d4ed8; }
.row-expand-btn { background:none; border:none; cursor:pointer; padding:2px 7px; border-radius:4px; color:#6366f1; font-size:.75rem; white-space:nowrap; }
.row-expand-btn:hover { background:var(--t-blue-bg); }
.sel-row td:first-child { background:var(--t-blue-bg) !important; }
.sync-warn     { margin-top:.2rem; font-size:.75rem; font-weight:400; color:var(--t-amber-fg); line-height:1.4; }
.sync-notice   { background:var(--t-amber-bg); border:1px solid var(--t-amber-bd); color:var(--t-amber-fg); border-radius:8px; padding:.75rem 1rem; margin-bottom:1rem; font-size:.85rem; }
.sync-notice ul { margin:.375rem 0 0; padding-left:1.25rem; }
.sync-notice li { margin:.15rem 0; }
</style>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Excel ile Eşleştir &amp; Güncelle</h1>
        <div class="text-sm text-muted">TC Kimlik No baz alarak mevcut kayıtları güncelle veya yeni kayıt ekle</div>
    </div>
    <a href="<?= $base ?>/panel/ogrenciler/eslesme-ornek" class="btn btn-secondary" target="_blank">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        Şablon Excel İndir
    </a>
</div>

<!-- 1. Yükle -->
<div class="card mb-4" id="uploadCard">
    <div class="card-header"><h2 class="card-title">1. Excel Dosyasını Yükleyin</h2></div>
    <div class="card-body">
        <div class="alert alert-info" style="margin-bottom:1rem">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div><strong>Tek sistem:</strong> TC Kimlik No baz alarak mevcut kayıtları güncelle veya yeni kayıt ekle.<br>
            Desteklenen tüm sütunlar: <strong>TC Kimlik*, Öğrenci Adı*, Öğrenci Soyadı*, Öğrenci Tlf.*, Doğum Tarihi*, E-posta, Cinsiyet, Kan Grubu, Okul Sınıfı, Şube, Okul Adı, İl, İlçe, Açık Adres, Sağlık Notları, Veli 1–3 Adı / Soyadı / Telefonu / Yakınlığı</strong><br>
            * ile işaretli alanlar zorunludur. TC eşleşenler güncellenir, TC yoksa yeni kayıt eklenir. Excel'de boş bırakılan hücre mevcut bilgiyi silmez.<br>
            Veliler telefonla bulunur; yoksa açılır ve öğrenciye bağlanır. Öğrencinin mevcut velileri silinmez.</div>
        </div>
        <label id="syncDropZone"
               style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                      border:2px dashed var(--border);border-radius:10px;padding:2rem;cursor:pointer;
                      background:var(--surface-2);transition:border-color .15s,background .15s"
               ondragover="event.preventDefault();this.style.borderColor='#2563eb';this.style.background='var(--t-blue-bg)'"
               ondragleave="this.style.borderColor='var(--surface-3)';this.style.background='var(--surface-2)'"
               ondrop="syncHandleDrop(event)">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" style="margin-bottom:.75rem">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
                <line x1="12" y1="18" x2="12" y2="12"/>
                <line x1="9" y1="15" x2="15" y2="15"/>
            </svg>
            <span id="syncFileName" style="font-size:.9rem;color:#6b7280">Dosyayı buraya sürükleyin veya seçmek için tıklayın</span>
            <span style="font-size:.75rem;color:#9ca3af;margin-top:.25rem">.xls, .xlsx veya .csv • Maks. 10.000 satır</span>
            <input type="file" id="syncFileInput" accept=".xls,.xlsx,.csv" style="display:none" onchange="syncFileSelected(this)">
        </label>
        <div style="margin-top:1rem;text-align:right">
            <button type="button" id="syncPreviewBtn" class="btn btn-primary" onclick="syncPreview()" disabled>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                Karşılaştır &amp; Önizle
            </button>
        </div>
    </div>
</div>

<!-- Yükleniyor -->
<div id="syncLoading" style="display:none" class="card mb-4">
    <div class="card-body" style="text-align:center;padding:2rem">
        <div class="spinner" style="width:32px;height:32px;border-width:3px;margin:0 auto .75rem"></div>
        <div style="color:var(--text-muted)">Dosya analiz ediliyor, TC karşılaştırması yapılıyor...</div>
    </div>
</div>

<!-- 2. Önizleme -->
<div id="syncPreviewSection" style="display:none">

    <!-- İstatistikler -->
    <div class="stats-grid stats-grid-4" style="margin-bottom:1.5rem">
        <div class="sync-stat-box">
            <div class="sync-stat-num" id="statTotal" style="color:var(--t-blue-fg)">—</div>
            <div class="sync-stat-lbl">Toplam Kayıt</div>
        </div>
        <div class="sync-stat-box">
            <div class="sync-stat-num" id="statUpdate" style="color:#d97706">—</div>
            <div class="sync-stat-lbl">Güncellenecek</div>
        </div>
        <div class="sync-stat-box">
            <div class="sync-stat-num" id="statNew" style="color:#059669">—</div>
            <div class="sync-stat-lbl">Yeni Kayıt</div>
        </div>
        <div class="sync-stat-box">
            <div class="sync-stat-num" id="statUnchanged" style="color:#6b7280">—</div>
            <div class="sync-stat-lbl">Değişiklik Yok</div>
        </div>
    </div>

    <!-- Atlanan satırlar / eksik sütunlar / uyarılar -->
    <div id="syncNotices"></div>

    <!-- Araç Çubuğu -->
    <div class="card mb-3" style="padding:.75rem 1rem">
        <div class="d-flex align-center justify-between" style="gap:.75rem;flex-wrap:wrap">
            <div class="sync-tabs" id="syncTabsEl">
                <button class="sync-tab active" onclick="syncFilter('all',this)">Tümü</button>
                <button class="sync-tab" onclick="syncFilter('update',this)">
                    <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#d97706;margin-right:4px"></span>Güncellenecekler
                </button>
                <button class="sync-tab" onclick="syncFilter('new',this)">
                    <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#059669;margin-right:4px"></span>Yeni Kayıtlar
                </button>
                <button class="sync-tab" onclick="syncFilter('unchanged',this)">
                    <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#9ca3af;margin-right:4px"></span>Değişiklik Yok
                </button>
                <button class="sync-tab" onclick="syncFilter('warn',this)">
                    <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--t-amber-fg);margin-right:4px"></span>Uyarılı
                </button>
            </div>
            <div class="d-flex" style="gap:.5rem;align-items:center;flex-wrap:wrap">
                <label style="font-size:.8rem;display:flex;align-items:center;gap:.375rem;cursor:pointer">
                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)"> Tümünü Seç
                </label>
                <button class="btn btn-secondary btn-sm" onclick="selectByType('update')">Güncellenecekleri Seç</button>
                <button class="btn btn-secondary btn-sm" onclick="selectByType('new')">Yeni Kayıtları Seç</button>
            </div>
        </div>
    </div>

    <!-- Tablo -->
    <div class="card mb-4">
        <div class="table-wrap">
            <table class="table" id="syncTable">
                <thead>
                    <tr>
                        <th style="width:36px"></th>
                        <th style="width:60px">Durum</th>
                        <th style="width:56px">Satır</th>
                        <th style="width:130px">TC Kimlik</th>
                        <th>Ad Soyad</th>
                        <th>Değişen Alanlar</th>
                        <th style="width:80px"></th>
                    </tr>
                </thead>
                <tbody id="syncTbody"></tbody>
            </table>
        </div>
        <div id="syncPagination" style="padding:.75rem 1rem;border-top:1px solid var(--border);display:flex;align-items:center;gap:.5rem;flex-wrap:wrap"></div>
    </div>

    <!-- Uygula -->
    <div class="d-flex justify-between align-center" style="flex-wrap:wrap;gap:.75rem">
        <div id="syncSelCount" class="text-muted text-sm">0 satır seçili</div>
        <button type="button" id="syncApplyBtn" class="btn btn-primary" onclick="syncApply()" disabled>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><polyline points="20 6 9 17 4 12"/></svg>
            Seçilileri Uygula
        </button>
    </div>
</div>

<!-- Sonuç -->
<div id="syncResult" style="display:none;margin-top:1.5rem"></div>

<script>
(function () {
    const CSRF = '<?= CSRF::token() ?>';
    const BASE  = '<?= $base ?>';

    let syncFile       = null;
    let allRows        = [];       // sunucudan gelen tüm satırlar
    let filteredIdxs   = [];       // aktif filtreye göre allRows indeksleri
    let selectedSet    = new Set();// seçili global (allRows) indeksler — sayfa değişse de korunur
    let activeFilter   = 'all';
    let currentPage    = 1;
    const PAGE_SIZE    = 50;

    // ── Dosya seçimi ──────────────────────────────────────────────

    window.syncFileSelected = function(input) {
        const f = input.files[0]; if (!f) return;
        syncFile = f;
        document.getElementById('syncFileName').textContent = f.name + ' (' + (f.size/1024).toFixed(1) + ' KB)';
        document.getElementById('syncPreviewBtn').disabled = false;
    };

    window.syncHandleDrop = function(e) {
        e.preventDefault();
        const zone = document.getElementById('syncDropZone');
        zone.style.borderColor = 'var(--surface-3)'; zone.style.background = 'var(--surface-2)';
        const f = e.dataTransfer.files[0]; if (!f) return;
        syncFile = f;
        document.getElementById('syncFileName').textContent = f.name + ' (' + (f.size/1024).toFixed(1) + ' KB)';
        document.getElementById('syncPreviewBtn').disabled = false;
    };

    // ── Önizleme isteği ───────────────────────────────────────────

    window.syncPreview = function() {
        if (!syncFile) return;
        const btn = document.getElementById('syncPreviewBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner" style="width:14px;height:14px;border-width:2px;vertical-align:middle;margin-right:6px"></span>Analiz ediliyor...';
        document.getElementById('syncLoading').style.display = 'block';
        document.getElementById('syncPreviewSection').style.display = 'none';
        document.getElementById('syncResult').style.display = 'none';

        const fd = new FormData();
        fd.append('excel_file', syncFile);
        fd.append('_csrf_token', CSRF);

        fetch(BASE + '/panel/ogrenciler/excel-eslesme-onizle', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd,
        })
        .then(r => {
            // Sunucu HTML döndürdüyse (hata sayfası) düzgün mesaj ver
            const ct = r.headers.get('content-type') || '';
            if (!ct.includes('json')) return r.text().then(t => { throw new Error('Sunucu hatası:\n' + t.substring(0,200)); });
            return r.json();
        })
        .then(d => {
            document.getElementById('syncLoading').style.display = 'none';
            btn.disabled = false;
            btn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>Karşılaştır &amp; Önizle';

            if (!d.success) { alert('❌ ' + d.message); return; }

            allRows      = d.rows;
            selectedSet  = new Set();
            currentPage  = 1;

            document.getElementById('statTotal').textContent     = d.rows.length;
            document.getElementById('statUpdate').textContent    = d.stats.update;
            document.getElementById('statNew').textContent       = d.stats.new;
            document.getElementById('statUnchanged').textContent = d.stats.unchanged;
            renderNotices(d);

            // Filtreyi sıfırla, tabı "Tümü" yap
            document.querySelectorAll('.sync-tab').forEach(t => t.classList.remove('active'));
            document.querySelector('.sync-tab').classList.add('active');
            applyFilter('all');
            document.getElementById('syncPreviewSection').style.display = 'block';
        })
        .catch(err => {
            document.getElementById('syncLoading').style.display = 'none';
            btn.disabled = false;
            btn.innerHTML = 'Karşılaştır &amp; Önizle';
            alert('❌ ' + err.message);
        });
    };

    // ── Filtre ────────────────────────────────────────────────────

    window.syncFilter = function(type, tabEl) {
        document.querySelectorAll('.sync-tab').forEach(t => t.classList.remove('active'));
        if (tabEl) tabEl.classList.add('active');
        currentPage = 1;
        applyFilter(type);
    };

    function applyFilter(type) {
        activeFilter  = type;
        filteredIdxs  = [];
        allRows.forEach((row, i) => {
            if (type === 'all' || row.type === type || (type === 'warn' && row.warnings && row.warnings.length)) filteredIdxs.push(i);
        });
        renderTable();
    }

    // ── Tablo Render ──────────────────────────────────────────────

    function renderTable() {
        const start  = (currentPage - 1) * PAGE_SIZE;
        const end    = Math.min(start + PAGE_SIZE, filteredIdxs.length);
        const tbody  = document.getElementById('syncTbody');
        tbody.innerHTML = '';

        for (let fi = start; fi < end; fi++) {
            const globalIdx = filteredIdxs[fi];
            const row = allRows[globalIdx];
            const isSel = selectedSet.has(globalIdx);
            const isUpd = row.type === 'update';
            const isNew = row.type === 'new';

            const changedFields = Object.entries(row.fields).filter(([, f]) => f.changed);
            const badgesHtml = changedFields.length
                ? changedFields.map(([, f]) => `<span class="diff-badge${isNew ? ' new-badge' : ''}">${f.label}</span>`).join('')
                : '<span style="color:var(--text-muted);font-size:.75rem">Değişiklik yok</span>';

            const statusBadge = isUpd
                ? '<span class="badge badge-amber no-dot" style="font-size:.7rem">Güncelle</span>'
                : isNew
                    ? '<span class="badge badge-green no-dot" style="font-size:.7rem">Yeni</span>'
                    : '<span class="badge badge-secondary no-dot" style="font-size:.7rem">Aynı</span>';

            // Ana satır
            const tr = document.createElement('tr');
            tr.id = 'tr_g' + globalIdx;
            if (isSel) tr.classList.add('sel-row');
            tr.innerHTML =
                `<td><input type="checkbox" class="sync-chk" data-gidx="${globalIdx}" ${isSel ? 'checked' : ''} onchange="toggleOne(${globalIdx},this.checked,this)"></td>` +
                `<td>${statusBadge}</td>` +
                `<td class="text-muted" style="font-size:.8rem">${row.row || ''}</td>` +
                `<td style="font-family:monospace;font-size:.8rem">${row.tc}</td>` +
                `<td style="font-weight:600">${esc(row.name)}${(row.warnings || []).map(w => `<div class="sync-warn">⚠ ${esc(w)}</div>`).join('')}</td>` +
                `<td style="font-size:.8rem;line-height:1.6">${badgesHtml}</td>` +
                `<td>${(changedFields.length > 0 || isNew)
                    ? `<button class="row-expand-btn" id="expbtn_${globalIdx}" onclick="toggleDetail(${globalIdx},this)">▶ Detay</button>`
                    : ''}</td>`;
            tbody.appendChild(tr);

            // Detay satırı (gizli)
            const trD = document.createElement('tr');
            trD.id = 'det_g' + globalIdx;
            trD.style.display = 'none';
            trD.innerHTML = `<td></td><td colspan="6">${buildDetail(row, globalIdx)}</td>`;
            tbody.appendChild(trD);
        }

        renderPagination();
        syncSelCount();
    }

    function buildDetail(row, gIdx) {
        const showAll = row.type === 'new';
        const entries = Object.entries(row.fields).filter(([, f]) => showAll || f.changed);
        if (!entries.length) return '<div style="padding:.5rem;color:var(--text-muted);font-size:.8rem">Karşılaştırılacak değişen alan yok.</div>';

        let html = '<div style="padding:.375rem 0">';
        html += '<div style="display:flex;gap:.5rem;padding:0 2px;font-size:.7rem;color:var(--text-muted);margin-bottom:.25rem">'
              + '<span style="width:115px">Alan</span><span style="width:175px">Mevcut</span>'
              + '<span style="width:18px"></span><span>Yeni Değer (düzenleyebilirsiniz)</span></div>';
        entries.forEach(([field, f]) => {
            html += `<div class="field-row">
                <span class="field-label">${f.label}</span>
                <span class="field-cur" title="${esc(f.current)}">${esc(f.current) || '<em style="opacity:.5">boş</em>'}</span>
                <span class="arrow-icon">→</span>
                <span class="field-new">
                    <input type="text" class="${f.changed ? 'changed' : ''}"
                           value="${esc(f.excel)}"
                           data-gidx="${gIdx}" data-field="${field}"
                           oninput="onFieldEdit(${gIdx},'${field}',this)">
                </span>
            </div>`;
        });
        return html + '</div>';
    }

    window.onFieldEdit = function(gIdx, field, input) {
        const val = input.value;
        allRows[gIdx].fields[field].excel = val;
        // CSS feedback
        const orig = allRows[gIdx].fields[field].current;
        const changed = val.trim() !== '' && val.toLocaleUpperCase('tr-TR') !== String(orig || '').toLocaleUpperCase('tr-TR');
        input.className = changed ? 'changed' : '';
    };

    window.toggleDetail = function(gIdx, btn) {
        const det = document.getElementById('det_g' + gIdx);
        const open = det.style.display !== 'none';
        det.style.display = open ? 'none' : '';
        btn.textContent   = open ? '▶ Detay' : '▲ Kapat';
    };

    // ── Seçim — selectedSet tüm sayfalar boyunca korunur ─────────

    window.toggleOne = function(gIdx, checked, chkEl) {
        if (checked) selectedSet.add(gIdx);
        else          selectedSet.delete(gIdx);
        const tr = document.getElementById('tr_g' + gIdx);
        if (tr) tr.classList.toggle('sel-row', checked);
        syncSelCount();
        // selectAll checkbox durumunu güncelle
        const allFiltSel = filteredIdxs.every(i => selectedSet.has(i));
        document.getElementById('selectAll').checked = allFiltSel && filteredIdxs.length > 0;
    };

    window.toggleSelectAll = function(cb) {
        if (cb.checked) {
            filteredIdxs.forEach(i => selectedSet.add(i));
        } else {
            filteredIdxs.forEach(i => selectedSet.delete(i));
        }
        // Sayfadaki checkbox'ları güncelle
        document.querySelectorAll('.sync-chk').forEach(c => {
            const idx = parseInt(c.dataset.gidx);
            c.checked = selectedSet.has(idx);
            const tr = document.getElementById('tr_g' + idx);
            if (tr) tr.classList.toggle('sel-row', c.checked);
        });
        syncSelCount();
    };

    window.selectByType = function(type) {
        // Sadece bu türü seç, diğerlerini bırak
        allRows.forEach((row, i) => {
            if (row.type === type) selectedSet.add(i);
        });
        // Sayfadaki checkbox'ları güncelle
        document.querySelectorAll('.sync-chk').forEach(c => {
            const idx = parseInt(c.dataset.gidx);
            c.checked = selectedSet.has(idx);
            const tr = document.getElementById('tr_g' + idx);
            if (tr) tr.classList.toggle('sel-row', c.checked);
        });
        syncSelCount();
    };

    function syncSelCount() {
        const n = selectedSet.size;
        document.getElementById('syncSelCount').textContent = n + ' satır seçili (toplam ' + allRows.length + ' kayıttan)';
        document.getElementById('syncApplyBtn').disabled = n === 0;
    }

    // ── Sayfalama ─────────────────────────────────────────────────

    function renderPagination() {
        const total = filteredIdxs.length;
        const pages = Math.ceil(total / PAGE_SIZE);
        const el    = document.getElementById('syncPagination');
        el.innerHTML = '';

        const info = document.createElement('span');
        info.className = 'text-sm text-muted';
        info.style.marginRight = 'auto';
        info.textContent = total + ' kayıt' + (pages > 1 ? ` — Sayfa ${currentPage}/${pages}` : '');
        el.appendChild(info);

        if (pages <= 1) return;

        const mkBtn = (label, pg, disabled, active) => {
            const b = document.createElement('button');
            b.className = 'btn btn-xs btn-secondary';
            b.textContent = label;
            b.disabled = disabled;
            if (active) b.style.cssText = 'background:#1d4ed8;color:#fff;border-color:#1d4ed8';
            b.onclick = () => { currentPage = pg; renderTable(); window.scrollTo({top:0}); };
            return b;
        };
        el.appendChild(mkBtn('‹', currentPage - 1, currentPage === 1, false));
        const from = Math.max(1, currentPage - 2);
        const to   = Math.min(pages, currentPage + 2);
        if (from > 1) { el.appendChild(mkBtn('1', 1, false, false)); if (from > 2) el.appendChild(Object.assign(document.createElement('span'), {textContent:'…',className:'text-muted',style:'padding:0 4px'})); }
        for (let p = from; p <= to; p++) el.appendChild(mkBtn(p, p, false, p === currentPage));
        if (to < pages) { if (to < pages-1) el.appendChild(Object.assign(document.createElement('span'), {textContent:'…',className:'text-muted',style:'padding:0 4px'})); el.appendChild(mkBtn(pages, pages, false, false)); }
        el.appendChild(mkBtn('›', currentPage + 1, currentPage === pages, false));
    }

    // ── Uygula ────────────────────────────────────────────────────

    window.syncApply = function() {
        if (!selectedSet.size) return;
        if (!confirm(selectedSet.size + ' kayıt uygulanacak. Devam edilsin mi?')) return;

        const btn = document.getElementById('syncApplyBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner" style="width:14px;height:14px;border-width:2px;vertical-align:middle;margin-right:6px"></span>Uygulanıyor...';

        // selectedSet'teki tüm satırları topla (sayfa bağımsız)
        const rows = [];
        selectedSet.forEach(gIdx => {
            const row = allRows[gIdx];
            if (!row) return;
            const data = {};
            Object.entries(row.fields).forEach(([field, f]) => { data[field] = f.excel; });
            rows.push({ type: row.type, row: row.row, tc: row.tc, user_id: row.user_id, data });
        });

        // CSRF'i X-CSRF-Token header olarak gönder (JSON body'de değil!)
        fetch(BASE + '/panel/ogrenciler/excel-eslesme-uygula', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ rows }),
        })
        .then(r => {
            const ct = r.headers.get('content-type') || '';
            if (!ct.includes('json')) return r.text().then(t => { throw new Error('Sunucu hatası:\n' + t.substring(0,300)); });
            return r.json();
        })
        .then(d => {
            btn.disabled = false;
            btn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><polyline points="20 6 9 17 4 12"/></svg>Seçilileri Uygula';
            showResult(d);
            // Başarılı olanları selectedSet'ten çıkar ve allRows'dan işaretle
            if (d.success) selectedSet.clear();
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = 'Seçilileri Uygula';
            alert('❌ ' + err.message);
        });
    };

    function showResult(d) {
        const el = document.getElementById('syncResult');
        let html = '';
        if (d.success) {
            const parts = [];
            if (d.updated)  parts.push(`<strong>${d.updated}</strong> kayıt güncellendi`);
            if (d.inserted) parts.push(`<strong>${d.inserted}</strong> yeni kayıt eklendi`);
            if (d.failed)   parts.push(`<strong>${d.failed}</strong> hata`);
            const ok  = d.failed === 0;
            html += `<div style="background:${ok?'var(--t-green-bg)':'var(--t-amber-bg)'};border:1px solid ${ok?'var(--t-green-bd)':'var(--t-amber-bd)'};border-radius:8px;padding:.875rem 1.25rem;color:${ok?'var(--t-green-fg)':'var(--t-amber-fg)'};margin-bottom:1rem">
                ✅ İşlem tamamlandı: ${parts.join(' &nbsp;|&nbsp; ')}
            </div>`;
        } else {
            html += `<div style="background:var(--t-red-bg);border:1px solid #fca5a5;border-radius:8px;padding:.875rem 1.25rem;color:var(--t-red-fg);margin-bottom:1rem">❌ ${esc(d.message||'')}</div>`;
        }
        if (d.log && d.log.length) {
            // Önce hatalar ve notlu satırlar (ör. okunamayan veli telefonu), sonra kalanlar
            const attn  = d.log.filter(l => l.status === 'error' || /Not:/.test(l.msg || ''));
            const shown = attn.length ? attn : d.log.slice(0, 30);
            html += `<div class="card"><div style="padding:.5rem 1rem;font-size:.8rem;font-weight:600;border-bottom:1px solid var(--border)">${attn.length ? 'Hatalar ve notlar' : 'Sonuçlar'} (${shown.length}/${d.log.length})</div>
                <div class="table-wrap"><table class="table" style="font-size:.8rem">
                <thead><tr><th style="width:56px">Satır</th><th>Ad Soyad</th><th style="width:70px">Durum</th><th>Mesaj</th></tr></thead><tbody>`;
            shown.forEach(l => {
                const icon = l.status === 'updated' ? '✅' : l.status === 'inserted' ? '🆕' : '❌';
                html += `<tr><td class="text-muted">${l.row || ''}</td><td>${esc(l.name)}</td><td>${icon}</td><td style="color:var(--text-muted);font-size:.775rem">${esc(l.msg||'')}</td></tr>`;
            });
            html += '</tbody></table></div></div>';
        }
        el.innerHTML = html;
        el.style.display = 'block';
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // Atlanan satırlar, eksik sütunlar ve uyarılı satır sayısı
    function renderNotices(d) {
        const el = document.getElementById('syncNotices');
        let html = '';
        if (d.missing_cols && d.missing_cols.length) {
            html += `<div class="sync-notice"><strong>Dosyada bu sütun başlıkları bulunamadı, bu bilgiler okunmadı:</strong> ${d.missing_cols.map(esc).join(', ')}.<br>Şablondaki başlık adlarını kullanın.</div>`;
        }
        if (d.skipped && d.skipped.length) {
            html += `<div class="sync-notice"><strong>${d.skipped.length} satır işlenmeyecek:</strong><ul>`
                  + d.skipped.map(s => `<li>Satır ${s.row}${s.name ? ' · ' + esc(s.name) : ''}: ${esc(s.reason)}</li>`).join('')
                  + '</ul></div>';
        }
        const warnN = (d.stats && d.stats.warn) || 0;
        if (warnN) {
            html += `<div class="sync-notice"><strong>${warnN} satırda uyarı var.</strong> Satırın altında yazıyor; «Uyarılı» sekmesinden hepsini görebilirsiniz.</div>`;
        }
        el.innerHTML = html;
    }

    function esc(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
})();
</script>
