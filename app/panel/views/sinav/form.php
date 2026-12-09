<?php /* Sınav Oluştur / Düzenle Formu */ ?>
<?php $isEdit = !empty($exam); ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= $page_title ?></h1>
        <?php if ($isEdit): ?>
        <div class="text-sm text-muted">
            <a href="<?= $base ?>/panel/sinavlar">Sınavlar</a> › <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>"><?= htmlspecialchars($exam['title']) ?></a>
        </div>
        <?php endif; ?>
    </div>
    <a href="<?= $isEdit ? $base.'/panel/sinav/'.$exam['id'] : $base.'/panel/sinavlar' ?>" class="btn btn-secondary btn-sm">← Geri</a>
</div>

<form method="POST"
      action="<?= $isEdit ? $base.'/panel/sinav/'.$exam['id'].'/guncelle' : $base.'/panel/sinav/kaydet' ?>"
      id="examForm"
      enctype="multipart/form-data">
    <?= CSRF::field() ?>

    <!-- Temel Bilgiler -->
    <div class="card mb-4">
        <div class="card-header"><h3 class="card-title">Temel Bilgiler</h3></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Sınav Adı <span class="req">*</span></label>
                    <input type="text" name="title" class="form-control" required maxlength="300"
                           value="<?= htmlspecialchars($exam['title'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Sınav Türü <span class="req">*</span></label>
                    <select name="exam_type" class="form-control" required>
                        <?php
                        $types = ['YKS'=>'YKS','LGS'=>'LGS','Arasınıf'=>'Arasınıf','Deneme'=>'Deneme','Kazanim'=>'Kazanım'];
                        foreach ($types as $v => $l):
                            $sel = ($exam['exam_type'] ?? '') === $v ? 'selected' : '';
                        ?>
                        <option value="<?= $v ?>" <?= $sel ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Başlangıç Tarihi <span class="req">*</span></label>
                    <input type="date" name="date_start" class="form-control" required
                           value="<?= htmlspecialchars($exam['date_start'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Bitiş Tarihi <span class="text-muted text-xs">(çok günlü ise)</span></label>
                    <input type="date" name="date_end" class="form-control"
                           value="<?= htmlspecialchars($exam['date_end'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Başvuru Açılışı</label>
                    <input type="datetime-local" name="registration_open_at" class="form-control"
                           value="<?= htmlspecialchars(isset($exam['registration_open_at']) && $exam['registration_open_at'] ? date('Y-m-d\TH:i', strtotime($exam['registration_open_at'])) : '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Başvuru Kapanışı</label>
                    <input type="datetime-local" name="registration_close_at" class="form-control"
                           value="<?= htmlspecialchars(isset($exam['registration_close_at']) && $exam['registration_close_at'] ? date('Y-m-d\TH:i', strtotime($exam['registration_close_at'])) : '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Maks. Katılımcı</label>
                    <input type="number" name="max_participants" class="form-control" min="1"
                           value="<?= htmlspecialchars($exam['max_participants'] ?? '') ?>">
                </div>
            </div>
        </div>
    </div>

    <!-- Afiş Yükleme -->
    <div class="card mb-4">
        <div class="card-header"><h3 class="card-title">Sınav Afişi <span class="text-muted text-xs">(isteğe bağlı)</span></h3></div>
        <div class="card-body">
            <div class="d-flex" style="gap:1.5rem;flex-wrap:wrap;align-items:flex-start">

                <?php if ($isEdit && !empty($exam['poster_path'])): ?>
                <!-- Mevcut afiş -->
                <div id="currentPosterWrap" style="flex-shrink:0">
                    <div class="text-sm text-muted" style="margin-bottom:.4rem">Mevcut Afiş</div>
                    <img id="currentPosterImg"
                         src="<?= $base ?>/<?= htmlspecialchars($exam['poster_path']) ?>"
                         alt="Afiş"
                         style="height:160px;width:auto;border-radius:8px;border:1px solid var(--border);object-fit:cover;display:block">
                    <label style="display:flex;align-items:center;gap:.4rem;margin-top:.5rem;cursor:pointer;font-size:.85rem">
                        <input type="checkbox" name="remove_poster" value="1" id="removePosterChk"
                               onchange="toggleRemovePoster(this)">
                        Afişi kaldır
                    </label>
                </div>
                <?php endif; ?>

                <!-- Yeni afiş yükleme alanı -->
                <div style="flex:1;min-width:220px">
                    <div class="text-sm text-muted" style="margin-bottom:.4rem">
                        <?= ($isEdit && !empty($exam['poster_path'])) ? 'Yeni Afiş Yükle (değiştirmek için)' : 'Afiş Yükle' ?>
                    </div>
                    <label id="posterDropZone"
                           style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                                  border:2px dashed var(--border);border-radius:8px;padding:1.25rem;cursor:pointer;
                                  background:var(--content-bg);transition:border-color .15s,background .15s;min-height:120px"
                           ondragover="event.preventDefault();this.style.borderColor='var(--primary)'"
                           ondragleave="this.style.borderColor='var(--border)'"
                           ondrop="handlePosterDrop(event)">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" style="margin-bottom:.5rem">
                            <rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/>
                            <polyline points="21 15 16 10 5 21"/>
                        </svg>
                        <span id="posterFileName" class="text-sm text-muted">JPG, PNG veya WebP — maks. 5 MB</span>
                        <input type="file" name="poster" id="posterInput" accept="image/jpeg,image/png,image/webp"
                               style="display:none" onchange="previewPoster(this)">
                    </label>
                    <!-- Önizleme -->
                    <img id="posterPreview" src="" alt=""
                         style="display:none;margin-top:.75rem;max-height:160px;border-radius:8px;
                                border:1px solid var(--border);object-fit:cover">
                </div>

            </div>
        </div>
    </div>

    <!-- Sınav Alanları & Ücretler + Oturumlar (yan yana) -->
    <div class="card-row">

    <!-- Sınav Alanları & Ücretler -->
    <div class="card">
        <div class="card-header d-flex align-center justify-between">
            <h3 class="card-title">Sınav Alanları & Ücretler</h3>
            <button type="button" class="btn btn-secondary btn-sm" id="addField">+ Alan Ekle</button>
        </div>
        <div class="card-body">
            <div id="fieldsWrap">
                <?php
                $currentType = $exam['exam_type'] ?? 'YKS';
                $selectTypes = ['YKS','LGS'];
                $fieldOpts   = ['YKS' => ['TYT','AYT','YDT'], 'LGS' => ['LGS']];
                $useSelect   = in_array($currentType, $selectTypes);
                $opts        = $fieldOpts[$currentType] ?? [];

                $renderFieldRow = function(string $selected = '', string $price = '', int $fieldId = 0) use ($useSelect, $opts) {
                    if ($useSelect) {
                        $fieldHtml = '<select name="field_name[]" class="form-control field-select" style="flex:2">';
                        foreach ($opts as $o) {
                            $s = ($selected === $o) ? ' selected' : '';
                            $fieldHtml .= '<option value="' . htmlspecialchars($o) . '"' . $s . '>' . htmlspecialchars($o) . '</option>';
                        }
                        $fieldHtml .= '</select>';
                    } else {
                        $fieldHtml = '<input type="text" name="field_name[]" class="form-control field-text" placeholder="Alan adı" maxlength="100"'
                                   . ($selected !== '' ? ' value="' . htmlspecialchars($selected) . '"' : '')
                                   . ' style="flex:2">';
                    }
                    $priceVal = $price !== '' ? ' value="' . htmlspecialchars($price) . '"' : '';
                    return '<div class="field-row d-flex" style="gap:.5rem;margin-bottom:.5rem">'
                         . '<input type="hidden" name="field_id[]" value="' . $fieldId . '">'
                         . $fieldHtml
                         . '<input type="number" name="field_price[]" class="form-control"' . $priceVal . ' placeholder="Ücret (₺)" min="0" step="0.01" style="flex:1">'
                         . '<button type="button" class="btn btn-secondary btn-sm remove-field" title="Kaldır">✕</button>'
                         . '</div>';
                };

                if (empty($fields)):
                    echo $renderFieldRow();
                else:
                    foreach ($fields as $f):
                        echo $renderFieldRow($f['field_name'], (string)$f['price'], (int)$f['id']);
                    endforeach;
                endif;
                ?>
            </div>
        </div>
    </div>

    <!-- Oturum Saatleri -->
    <div class="card">
        <div class="card-header d-flex align-center justify-between">
            <h3 class="card-title">Sınav Oturumları</h3>
            <button type="button" class="btn btn-secondary btn-sm" id="addSession">+ Oturum Ekle</button>
        </div>
        <div class="card-body">
            <div id="sessionsWrap">
                <?php if (empty($sessions)): ?>
                <div class="session-row d-flex align-center" style="gap:.5rem;margin-bottom:.5rem">
                    <input type="number" name="session_no[]"    class="form-control" placeholder="No" min="1" style="width:60px;flex-shrink:0" value="1">
                    <input type="text"   name="session_label[]" class="form-control" placeholder="Etiket (örn: TYT Oturumu)" style="flex:2">
                    <input type="time"   name="session_start[]" class="form-control" value="09:00" style="width:110px;flex-shrink:0">
                    <span class="text-muted text-sm">—</span>
                    <input type="time"   name="session_end[]"   class="form-control" style="width:110px;flex-shrink:0">
                    <button type="button" class="btn btn-secondary btn-sm remove-session" title="Kaldır">✕</button>
                </div>
                <?php else: ?>
                <?php foreach ($sessions as $s): ?>
                <div class="session-row d-flex align-center" style="gap:.5rem;margin-bottom:.5rem">
                    <input type="number" name="session_no[]"    class="form-control" value="<?= $s['session_no'] ?>"    placeholder="No"  min="1" style="width:60px;flex-shrink:0">
                    <input type="text"   name="session_label[]" class="form-control" value="<?= htmlspecialchars($s['label'] ?? '') ?>" placeholder="Etiket" style="flex:2">
                    <input type="time"   name="session_start[]" class="form-control" value="<?= $s['time_start'] ?>" style="width:110px;flex-shrink:0">
                    <span class="text-muted text-sm">—</span>
                    <input type="time"   name="session_end[]"   class="form-control" value="<?= $s['time_end'] ?? '' ?>" style="width:110px;flex-shrink:0">
                    <button type="button" class="btn btn-secondary btn-sm remove-session" title="Kaldır">✕</button>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    </div><!-- /card-row -->

    <div class="d-flex justify-end" style="gap:.5rem">
        <a href="<?= $isEdit ? $base.'/panel/sinav/'.$exam['id'] : $base.'/panel/sinavlar' ?>" class="btn btn-secondary">İptal</a>
        <button type="submit" class="btn btn-primary" id="submitBtn">
            <?= $isEdit ? 'Güncelle' : 'Oluştur' ?>
        </button>
    </div>
</form>

<script>
// Dropdown türleri ve seçenekleri
const SELECT_TYPES   = ['YKS','LGS'];
const FIELD_OPTIONS  = { 'YKS': ['TYT','AYT','YDT'], 'LGS': ['LGS'] };
// Dropdown türleri için varsayılan alanlar
const DEFAULT_FIELDS = { 'YKS': ['TYT','AYT','YDT'], 'LGS': ['LGS'] };

function currentType() { return document.querySelector('[name="exam_type"]').value; }
function isSelectType(t) { return SELECT_TYPES.includes(t || currentType()); }

function buildOptions(type, selected) {
    return (FIELD_OPTIONS[type] || []).map(o =>
        `<option value="${o}"${o === selected ? ' selected' : ''}>${o}</option>`
    ).join('');
}

function fieldRowHtml(selected = '', price = '') {
    const type = currentType();
    const priceAttr = price ? ` value="${price}"` : '';
    const fieldEl = isSelectType(type)
        ? `<select name="field_name[]" class="form-control field-select" style="flex:2">${buildOptions(type, selected)}</select>`
        : `<input type="text" name="field_name[]" class="form-control field-text" placeholder="Alan adı" maxlength="100"${selected ? ` value="${selected}"` : ''} style="flex:2">`;
    return `<div class="field-row d-flex" style="gap:.5rem;margin-bottom:.5rem">
        <input type="hidden" name="field_id[]" value="0">
        ${fieldEl}
        <input type="number" name="field_price[]" class="form-control"${priceAttr} placeholder="Ücret (₺)" min="0" step="0.01" style="flex:1">
        <button type="button" class="btn btn-secondary btn-sm remove-field" title="Kaldır">✕</button>
    </div>`;
}

document.getElementById('addField').addEventListener('click', () => {
    document.getElementById('fieldsWrap').insertAdjacentHTML('beforeend', fieldRowHtml());
});

// Sınav türü değişince alanları yeniden oluştur
document.querySelector('[name="exam_type"]').addEventListener('change', function () {
    const type = this.value;
    const wrap = document.getElementById('fieldsWrap');
    const rows = wrap.querySelectorAll('.field-row');
    const hasPrice = [...rows].some(r => (r.querySelector('[name="field_price[]"]')?.value || '').trim() !== '');

    if (hasPrice) {
        // Fiyat girilmişse sadece input tipini güncelle, değerleri koru
        rows.forEach(row => {
            const oldEl   = row.querySelector('.field-select, .field-text');
            const oldVal  = oldEl ? oldEl.value : '';
            let newEl;
            if (isSelectType(type)) {
                newEl = document.createElement('select');
                newEl.name = 'field_name[]';
                newEl.className = 'form-control field-select';
                newEl.style.flex = '2';
                newEl.innerHTML = buildOptions(type, oldVal);
            } else {
                newEl = document.createElement('input');
                newEl.type = 'text';
                newEl.name = 'field_name[]';
                newEl.className = 'form-control field-text';
                newEl.placeholder = 'Alan adı';
                newEl.maxLength = 100;
                newEl.style.flex = '2';
                newEl.value = oldVal;
            }
            if (oldEl) oldEl.replaceWith(newEl);
        });
    } else {
        // Fiyat girilmemişse varsayılan alanlarla sıfırla
        wrap.innerHTML = '';
        const defaults = DEFAULT_FIELDS[type] || [''];
        defaults.forEach(d => wrap.insertAdjacentHTML('beforeend', fieldRowHtml(d)));
    }
});

// Oturum satırı şablonu
const sessionCount = () => document.querySelectorAll('.session-row').length + 1;
const sessionTpl = () => `
<div class="session-row d-flex align-center" style="gap:.5rem;margin-bottom:.5rem">
    <input type="number" name="session_no[]"    class="form-control" value="${sessionCount()}" placeholder="No" min="1" style="width:60px;flex-shrink:0">
    <input type="text"   name="session_label[]" class="form-control" placeholder="Etiket" style="flex:2">
    <input type="time"   name="session_start[]" class="form-control" value="09:00" style="width:110px;flex-shrink:0">
    <span class="text-muted text-sm">—</span>
    <input type="time"   name="session_end[]"   class="form-control" style="width:110px;flex-shrink:0">
    <button type="button" class="btn btn-secondary btn-sm remove-session" title="Kaldır">✕</button>
</div>`;

document.getElementById('addSession').addEventListener('click', () => {
    document.getElementById('sessionsWrap').insertAdjacentHTML('beforeend', sessionTpl());
});

document.addEventListener('click', e => {
    if (e.target.classList.contains('remove-field')) {
        const rows = document.querySelectorAll('.field-row');
        if (rows.length > 1) e.target.closest('.field-row').remove();
    }
    if (e.target.classList.contains('remove-session')) {
        e.target.closest('.session-row').remove();
    }
});

document.getElementById('examForm').addEventListener('submit', () => {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.textContent = 'Kaydediliyor...';
});

// Afiş önizleme
function previewPoster(input) {
    const file = input.files[0];
    if (!file) return;
    document.getElementById('posterFileName').textContent = file.name + ' (' + (file.size / 1024).toFixed(0) + ' KB)';
    const reader = new FileReader();
    reader.onload = e => {
        const img = document.getElementById('posterPreview');
        img.src = e.target.result;
        img.style.display = 'block';
    };
    reader.readAsDataURL(file);
}

function handlePosterDrop(e) {
    e.preventDefault();
    document.getElementById('posterDropZone').style.borderColor = 'var(--border)';
    const file = e.dataTransfer.files[0];
    if (!file) return;
    const dt = new DataTransfer();
    dt.items.add(file);
    const input = document.getElementById('posterInput');
    input.files = dt.files;
    previewPoster(input);
}

function toggleRemovePoster(chk) {
    const img = document.getElementById('currentPosterImg');
    if (img) img.style.opacity = chk.checked ? '.3' : '1';
}
</script>
