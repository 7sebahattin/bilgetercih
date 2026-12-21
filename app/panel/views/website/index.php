<?php
/**
 * Web Sitesi İçerik Yönetimi
 * $activeTab : 'anasayfa' | 'yks' | 'yorumlar' | 'galeri'
 * $items     : aktif sekmenin verileri
 */
$csrf = htmlspecialchars(CSRF::token());
$canWebCreate = Auth::can('website_create');
$canWebUpdate = Auth::can('website_update');
$canWebDelete = Auth::can('website_delete');
$tabs = [
    'anasayfa' => 'Anasayfa',
    'yks'      => 'YKS Hazırlık',
    'yorumlar' => 'Yorumlar',
    'galeri'   => 'Galeri',
];
?>

<!-- Sekme Çubuğu -->
<div style="display:flex;justify-content:center;margin-bottom:1.5rem;gap:0">
<?php foreach ($tabs as $key => $label):
    $active = ($activeTab === $key);
    $isFirst = ($key === 'anasayfa');
    $isLast  = ($key === 'galeri');
    $borderR = array_key_last($tabs) !== $key ? 'border-right:none;' : '';
    $radius  = ($isFirst ? 'border-radius:8px 0 0 8px;' : '') . ($isLast ? 'border-radius:0 8px 8px 0;' : '');
?>
    <a href="<?= $base ?>/panel/website?tab=<?= $key ?>"
       style="padding:.55rem 1.75rem;font-weight:600;font-size:.875rem;text-decoration:none;border:2px solid #9f1239;<?= $borderR . $radius ?>
              <?= $active ? 'background:#9f1239;color:#fff;' : 'background:var(--card-bg);color:var(--t-red-fg);' ?>">
        <?= $label ?>
    </a>
<?php endforeach; ?>
</div>

<?php /* ═══════════════════════════════════════════════════════
         ANASAYFA — featured_students
       ═══════════════════════════════════════════════════════ */
if ($activeTab === 'anasayfa'): ?>

<?php if ($canWebCreate): ?>
<!-- Ekle Formu -->
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Derece Öğrencisi Ekle</h3></div>
    <div class="card-body">
        <form data-buyuk-harf="hayir" id="addForm" enctype="multipart/form-data">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="anasayfa">
            <div class="form-row cols-3">
                <div class="form-group">
                    <label class="form-label">Ad Soyad <span class="req">*</span></label>
                    <input type="text" name="name" class="form-control" required placeholder="Ayşe Yılmaz">
                </div>
                <div class="form-group">
                    <label class="form-label">Derece / Sıralama</label>
                    <input type="text" name="rank_text" class="form-control" placeholder="TYT'de 1. sıra">
                </div>
                <div class="form-group">
                    <label class="form-label">Üniversite</label>
                    <input type="text" name="university" class="form-control" placeholder="İTÜ Mimarlık">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Fotoğraf (JPG/PNG/WebP, max 3MB)</label>
                <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
            </div>
            <div class="d-flex justify-end align-center gap-2">
                <span id="addMsg" style="font-size:.85rem"></span>
                <button type="submit" class="btn btn-primary">Ekle</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Liste -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Eklenenler (<?= count($items) ?>)</h3></div>
    <?php if (empty($items)): ?>
        <div class="empty-state"><h3>Henüz kayıt yok</h3></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="table">
            <thead><tr><th>Fotoğraf</th><th>Ad Soyad</th><th>Derece</th><th>Üniversite</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($items as $row): ?>
            <tr id="row-<?= $row['id'] ?>">
                <td>
                    <?php if ($row['image_path']): ?>
                        <img src="<?= $base . '/' . htmlspecialchars($row['image_path']) ?>" style="width:48px;height:48px;object-fit:cover;border-radius:8px">
                    <?php else: ?>
                        <div style="width:48px;height:48px;background:var(--surface-3);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.75rem;color:#9ca3af">Yok</div>
                    <?php endif; ?>
                </td>
                <td style="font-weight:600"><?= htmlspecialchars($row['name']) ?></td>
                <td><?= htmlspecialchars($row['rank_text'] ?? '—') ?></td>
                <td><?= htmlspecialchars($row['university'] ?? '—') ?></td>
                <td><span class="badge <?= $row['is_active'] ? 'badge-green' : 'badge-gray' ?> no-dot"><?= $row['is_active'] ? 'Yayında' : 'Gizli' ?></span></td>
                <td style="text-align:right;white-space:nowrap">
                    <?php if ($canWebUpdate): ?>
                    <button class="btn btn-secondary btn-sm" onclick='openEdit(<?= json_encode($row) ?>)'>Düzenle</button>
                    <?php endif; ?>
                    <?php if ($canWebDelete): ?>
                    <button class="btn btn-sm" style="background:var(--t-red-bg);color:#dc2626" onclick="delItem(<?= $row['id'] ?>,'anasayfa')">Sil</button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Düzenle Modalı -->
<div id="editModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center">
    <div style="background:var(--card-bg);border-radius:12px;padding:1.5rem;width:min(520px,95vw);max-height:90vh;overflow-y:auto">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
            <h3 style="margin:0">Düzenle</h3>
            <button onclick="closeEdit()" style="border:none;background:none;font-size:1.5rem;cursor:pointer;color:#6b7280">&times;</button>
        </div>
        <form data-buyuk-harf="hayir" id="editForm" enctype="multipart/form-data">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="anasayfa">
            <input type="hidden" name="_id" id="editId">
            <div class="form-group mb-3">
                <label class="form-label">Ad Soyad <span class="req">*</span></label>
                <input type="text" name="name" id="editName" class="form-control" required>
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Derece / Sıralama</label>
                <input type="text" name="rank_text" id="editRank" class="form-control">
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Üniversite</label>
                <input type="text" name="university" id="editUniversity" class="form-control">
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Yeni Fotoğraf (boş bırakılırsa değişmez)</label>
                <div id="editCurrentPhoto" style="margin-bottom:.5rem"></div>
                <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
            </div>
            <div class="form-group mb-4">
                <label class="form-label">Durum</label>
                <select name="is_active" id="editActive" class="form-control">
                    <option value="1">Yayında</option>
                    <option value="0">Gizli</option>
                </select>
            </div>
            <div class="d-flex justify-end gap-2">
                <span id="editMsg" style="font-size:.85rem"></span>
                <button type="button" class="btn btn-secondary" onclick="closeEdit()">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
var BASE = '<?= $base ?>';
var CSRF = '<?= $csrf ?>';

function openEdit(row) {
    document.getElementById('editId').value         = row.id;
    document.getElementById('editName').value        = row.name || '';
    document.getElementById('editRank').value        = row.rank_text || '';
    document.getElementById('editUniversity').value  = row.university || '';
    document.getElementById('editActive').value      = row.is_active;
    var cp = document.getElementById('editCurrentPhoto');
    cp.innerHTML = row.image_path
        ? '<img src="'+BASE+'/'+row.image_path+'" style="width:60px;height:60px;object-fit:cover;border-radius:6px">'
        : '<span style="font-size:.8rem;color:#9ca3af">Fotoğraf yok</span>';
    document.getElementById('editModal').style.display = 'flex';
}
function closeEdit() { document.getElementById('editModal').style.display = 'none'; }

document.getElementById('addForm')?.addEventListener('submit', function(e){
    e.preventDefault();
    var msg = document.getElementById('addMsg');
    msg.textContent = 'Kaydediliyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/ekle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Eklendi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        }).catch(()=>{ msg.style.color='#dc2626'; msg.textContent='Bağlantı hatası.'; });
});

document.getElementById('editForm').addEventListener('submit', function(e){
    e.preventDefault();
    var id  = document.getElementById('editId').value;
    var msg = document.getElementById('editMsg');
    msg.textContent = 'Kaydediliyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/'+id+'/guncelle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Kaydedildi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        }).catch(()=>{ msg.style.color='#dc2626'; msg.textContent='Bağlantı hatası.'; });
});

function delItem(id, section) {
    if (!confirm('Silinecek. Emin misiniz?')) return;
    var fd = new FormData();
    fd.append('_csrf_token', CSRF);
    fd.append('section', section);
    fetch(BASE+'/panel/website/'+id+'/sil', { method:'POST', body:fd, credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { var row = document.getElementById('row-'+id); if(row) row.remove(); }
            else alert(d.error||'Hata.');
        });
}
document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeEdit(); });
</script>

<?php /* ═══════════════════════════════════════════════════════
         YKS HAZIRLIK — yks_content
       ═══════════════════════════════════════════════════════ */
elseif ($activeTab === 'yks'): ?>

<?php if (isset($yksReady) && !$yksReady): ?>
<div class="alert alert-warning mb-4">YKS içerik tablosu henüz kurulmadı. Süper Admin → Migrasyon Merkezi'nden «Oturum Jetonu Özeti &amp; Kurulum Tabloları (v65)» kartını çalıştırın.</div>
<?php endif; ?>

<?php if ($canWebCreate): ?>
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">İçerik Bloğu Ekle</h3></div>
    <div class="card-body">
        <form data-buyuk-harf="hayir" id="addForm">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="yks">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Tür</label>
                    <select name="type" class="form-control">
                        <option value="blog_kart">Blog Kartı</option>
                        <option value="alinti">Alıntı / Slogan</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Sıra</label>
                    <input type="number" name="sort_order" class="form-control" value="0" min="0">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Başlık <span class="req">*</span></label>
                <input type="text" name="title" class="form-control" required placeholder="Kişiye Özel Rehberlik">
            </div>
            <div class="form-group">
                <label class="form-label">İçerik</label>
                <textarea name="body" class="form-control" rows="3" placeholder="Açıklama metni…"></textarea>
            </div>
            <div class="d-flex justify-end align-center gap-2">
                <span id="addMsg" style="font-size:.85rem"></span>
                <button type="submit" class="btn btn-primary">Ekle</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3 class="card-title">İçerik Blokları (<?= count($items) ?>)</h3></div>
    <?php if (empty($items)): ?>
        <div class="empty-state"><h3>Henüz içerik yok</h3></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="table">
            <thead><tr><th>Tür</th><th>Başlık</th><th>İçerik</th><th>Sıra</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($items as $row): ?>
            <tr id="row-<?= $row['id'] ?>">
                <td><span class="badge <?= $row['type']==='alinti' ? 'badge-amber' : 'badge-blue' ?> no-dot"><?= $row['type']==='alinti' ? 'Alıntı' : 'Blog' ?></span></td>
                <td style="font-weight:600"><?= htmlspecialchars($row['title']) ?></td>
                <td style="max-width:260px;color:#6b7280;font-size:.85rem"><?= htmlspecialchars(mb_substr($row['body'],0,80)) ?><?= mb_strlen($row['body'])>80 ? '…' : '' ?></td>
                <td><?= $row['sort_order'] ?></td>
                <td><span class="badge <?= $row['is_active'] ? 'badge-green' : 'badge-gray' ?> no-dot"><?= $row['is_active'] ? 'Yayında' : 'Gizli' ?></span></td>
                <td style="text-align:right;white-space:nowrap">
                    <?php if ($canWebUpdate): ?>
                    <button class="btn btn-secondary btn-sm" onclick='openEdit(<?= json_encode($row) ?>)'>Düzenle</button>
                    <?php endif; ?>
                    <?php if ($canWebDelete): ?>
                    <button class="btn btn-sm" style="background:var(--t-red-bg);color:#dc2626" onclick="delItem(<?= $row['id'] ?>,'yks')">Sil</button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div id="editModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center">
    <div style="background:var(--card-bg);border-radius:12px;padding:1.5rem;width:min(520px,95vw);max-height:90vh;overflow-y:auto">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
            <h3 style="margin:0">Düzenle</h3>
            <button onclick="closeEdit()" style="border:none;background:none;font-size:1.5rem;cursor:pointer;color:#6b7280">&times;</button>
        </div>
        <form data-buyuk-harf="hayir" id="editForm">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="yks">
            <input type="hidden" name="_id" id="editId">
            <div class="form-row cols-2 mb-3">
                <div class="form-group">
                    <label class="form-label">Tür</label>
                    <select name="type" id="editType" class="form-control">
                        <option value="blog_kart">Blog Kartı</option>
                        <option value="alinti">Alıntı / Slogan</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Sıra</label>
                    <input type="number" name="sort_order" id="editSort" class="form-control" min="0">
                </div>
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Başlık <span class="req">*</span></label>
                <input type="text" name="title" id="editTitle" class="form-control" required>
            </div>
            <div class="form-group mb-3">
                <label class="form-label">İçerik</label>
                <textarea name="body" id="editBody" class="form-control" rows="4"></textarea>
            </div>
            <div class="form-group mb-4">
                <label class="form-label">Durum</label>
                <select name="is_active" id="editActive" class="form-control">
                    <option value="1">Yayında</option>
                    <option value="0">Gizli</option>
                </select>
            </div>
            <div class="d-flex justify-end gap-2">
                <span id="editMsg" style="font-size:.85rem"></span>
                <button type="button" class="btn btn-secondary" onclick="closeEdit()">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
var BASE = '<?= $base ?>';
var CSRF = '<?= $csrf ?>';

function openEdit(row) {
    document.getElementById('editId').value    = row.id;
    document.getElementById('editType').value  = row.type;
    document.getElementById('editTitle').value = row.title || '';
    document.getElementById('editBody').value  = row.body  || '';
    document.getElementById('editSort').value  = row.sort_order;
    document.getElementById('editActive').value= row.is_active;
    document.getElementById('editModal').style.display = 'flex';
}
function closeEdit() { document.getElementById('editModal').style.display = 'none'; }

document.getElementById('addForm')?.addEventListener('submit', function(e){
    e.preventDefault();
    var msg = document.getElementById('addMsg');
    msg.textContent = 'Kaydediliyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/ekle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Eklendi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        });
});

document.getElementById('editForm').addEventListener('submit', function(e){
    e.preventDefault();
    var id  = document.getElementById('editId').value;
    var msg = document.getElementById('editMsg');
    msg.textContent = 'Kaydediliyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/'+id+'/guncelle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Kaydedildi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        });
});

function delItem(id, section) {
    if (!confirm('Silinecek. Emin misiniz?')) return;
    var fd = new FormData(); fd.append('_csrf_token',CSRF); fd.append('section',section);
    fetch(BASE+'/panel/website/'+id+'/sil', { method:'POST', body:fd, credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { var row=document.getElementById('row-'+id); if(row) row.remove(); }
            else alert(d.error||'Hata.');
        });
}
document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeEdit(); });
</script>

<?php /* ═══════════════════════════════════════════════════════
         YORUMLAR — testimonials
       ═══════════════════════════════════════════════════════ */
elseif ($activeTab === 'yorumlar'): ?>

<?php if ($canWebCreate): ?>
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Yorum Ekle</h3></div>
    <div class="card-body">
        <form data-buyuk-harf="hayir" id="addForm">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="yorumlar">
            <div class="form-group">
                <label class="form-label">Yazar <span class="req">*</span></label>
                <input type="text" name="author" class="form-control" required placeholder="Ahmet Yılmaz">
            </div>
            <div class="form-group">
                <label class="form-label">İçerik <span class="req">*</span></label>
                <textarea name="content" class="form-control" rows="3" required placeholder="Kurumdan memnuniyetini paylaş…"></textarea>
            </div>
            <div class="d-flex justify-end align-center gap-2">
                <span id="addMsg" style="font-size:.85rem"></span>
                <button type="submit" class="btn btn-primary">Ekle</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3 class="card-title">Yorumlar (<?= count($items) ?>)</h3></div>
    <?php if (empty($items)): ?>
        <div class="empty-state"><h3>Henüz yorum yok</h3></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="table">
            <thead><tr><th>Yazar</th><th>İçerik</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($items as $row): ?>
            <tr id="row-<?= $row['id'] ?>">
                <td style="font-weight:600;white-space:nowrap"><?= htmlspecialchars($row['author']) ?></td>
                <td style="color:var(--t-blue-fg)"><?= htmlspecialchars(mb_substr($row['content'],0,120)) ?><?= mb_strlen($row['content'])>120?'…':'' ?></td>
                <td><span class="badge <?= $row['is_active'] ? 'badge-green' : 'badge-gray' ?> no-dot"><?= $row['is_active'] ? 'Yayında' : 'Gizli' ?></span></td>
                <td style="text-align:right;white-space:nowrap">
                    <?php if ($canWebUpdate): ?>
                    <button class="btn btn-secondary btn-sm" onclick='openEdit(<?= json_encode($row) ?>)'>Düzenle</button>
                    <?php endif; ?>
                    <?php if ($canWebDelete): ?>
                    <button class="btn btn-sm" style="background:var(--t-red-bg);color:#dc2626" onclick="delItem(<?= $row['id'] ?>,'yorumlar')">Sil</button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div id="editModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center">
    <div style="background:var(--card-bg);border-radius:12px;padding:1.5rem;width:min(520px,95vw);max-height:90vh;overflow-y:auto">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
            <h3 style="margin:0">Yorum Düzenle</h3>
            <button onclick="closeEdit()" style="border:none;background:none;font-size:1.5rem;cursor:pointer;color:#6b7280">&times;</button>
        </div>
        <form data-buyuk-harf="hayir" id="editForm">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="yorumlar">
            <input type="hidden" name="_id" id="editId">
            <div class="form-group mb-3">
                <label class="form-label">Yazar <span class="req">*</span></label>
                <input type="text" name="author" id="editAuthor" class="form-control" required>
            </div>
            <div class="form-group mb-3">
                <label class="form-label">İçerik <span class="req">*</span></label>
                <textarea name="content" id="editContent" class="form-control" rows="4" required></textarea>
            </div>
            <div class="form-group mb-4">
                <label class="form-label">Durum</label>
                <select name="is_active" id="editActive" class="form-control">
                    <option value="1">Yayında</option>
                    <option value="0">Gizli</option>
                </select>
            </div>
            <div class="d-flex justify-end gap-2">
                <span id="editMsg" style="font-size:.85rem"></span>
                <button type="button" class="btn btn-secondary" onclick="closeEdit()">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
var BASE = '<?= $base ?>';
var CSRF = '<?= $csrf ?>';

function openEdit(row) {
    document.getElementById('editId').value      = row.id;
    document.getElementById('editAuthor').value  = row.author  || '';
    document.getElementById('editContent').value = row.content || '';
    document.getElementById('editActive').value  = row.is_active;
    document.getElementById('editModal').style.display = 'flex';
}
function closeEdit() { document.getElementById('editModal').style.display = 'none'; }

document.getElementById('addForm')?.addEventListener('submit', function(e){
    e.preventDefault();
    var msg = document.getElementById('addMsg');
    msg.textContent = 'Kaydediliyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/ekle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Eklendi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        });
});

document.getElementById('editForm').addEventListener('submit', function(e){
    e.preventDefault();
    var id  = document.getElementById('editId').value;
    var msg = document.getElementById('editMsg');
    msg.textContent = 'Kaydediliyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/'+id+'/guncelle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Kaydedildi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        });
});

function delItem(id, section) {
    if (!confirm('Silinecek. Emin misiniz?')) return;
    var fd = new FormData(); fd.append('_csrf_token',CSRF); fd.append('section',section);
    fetch(BASE+'/panel/website/'+id+'/sil', { method:'POST', body:fd, credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { var row=document.getElementById('row-'+id); if(row) row.remove(); }
            else alert(d.error||'Hata.');
        });
}
document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeEdit(); });
</script>

<?php /* ═══════════════════════════════════════════════════════
         GALERİ — gallery
       ═══════════════════════════════════════════════════════ */
elseif ($activeTab === 'galeri'): ?>

<?php if ($canWebCreate): ?>
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Fotoğraf Yükle</h3></div>
    <div class="card-body">
        <form data-buyuk-harf="hayir" id="addForm" enctype="multipart/form-data">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="galeri">
            <div class="form-row cols-3">
                <div class="form-group" style="grid-column:span 2">
                    <label class="form-label">Fotoğraf <span class="req">*</span> (JPG/PNG/WebP, max 3MB)</label>
                    <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Sıra</label>
                    <input type="number" name="sort_order" class="form-control" value="0" min="0">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Açıklama (Alt Metin)</label>
                <input type="text" name="alt_text" class="form-control" placeholder="Sınıf etkinliği, Ekim 2024">
            </div>
            <div class="d-flex justify-end align-center gap-2">
                <span id="addMsg" style="font-size:.85rem"></span>
                <button type="submit" class="btn btn-primary">Yükle</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3 class="card-title">Galeri (<?= count($items) ?> fotoğraf)</h3></div>
    <?php if (empty($items)): ?>
        <div class="empty-state"><h3>Henüz fotoğraf yok</h3></div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:1rem;padding:1rem">
        <?php foreach ($items as $row): ?>
        <div id="row-<?= $row['id'] ?>" style="border:1px solid var(--border);border-radius:10px;overflow:hidden;background:var(--surface-2)">
            <div style="position:relative">
                <img src="<?= $base . '/' . htmlspecialchars($row['image_path']) ?>"
                     style="width:100%;height:160px;object-fit:cover;display:block"
                     alt="<?= htmlspecialchars($row['alt_text'] ?? '') ?>">
                <?php if ($canWebUpdate || $canWebDelete): ?>
                <div style="position:absolute;top:.4rem;right:.4rem;display:flex;gap:.25rem">
                    <?php if ($canWebUpdate): ?>
                    <button onclick='openEdit(<?= json_encode($row) ?>)'
                            style="background:var(--card-bg);border:none;border-radius:6px;padding:.3rem .6rem;cursor:pointer;font-size:.75rem;font-weight:600">✎</button>
                    <?php endif; ?>
                    <?php if ($canWebDelete): ?>
                    <button onclick="delItem(<?= $row['id'] ?>,'galeri')"
                            style="background:rgba(220,38,38,.85);color:#fff;border:none;border-radius:6px;padding:.3rem .6rem;cursor:pointer;font-size:.75rem;font-weight:600">✕</button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div style="padding:.6rem;font-size:.8rem">
                <div style="color:var(--t-blue-fg);font-weight:500"><?= htmlspecialchars($row['alt_text'] ?: '—') ?></div>
                <div style="color:#9ca3af">Sıra: <?= $row['sort_order'] ?></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Düzenle Modalı (galeri — sadece alt metin + sıra + isteğe bağlı yeni resim) -->
<div id="editModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center">
    <div style="background:var(--card-bg);border-radius:12px;padding:1.5rem;width:min(460px,95vw)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
            <h3 style="margin:0">Fotoğraf Düzenle</h3>
            <button onclick="closeEdit()" style="border:none;background:none;font-size:1.5rem;cursor:pointer;color:#6b7280">&times;</button>
        </div>
        <form data-buyuk-harf="hayir" id="editForm" enctype="multipart/form-data">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="section" value="galeri">
            <input type="hidden" name="_id" id="editId">
            <div class="form-group mb-3">
                <div id="editThumb" style="margin-bottom:.75rem"></div>
                <label class="form-label">Yeni Fotoğraf (boş bırakılırsa değişmez)</label>
                <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Açıklama</label>
                <input type="text" name="alt_text" id="editAlt" class="form-control">
            </div>
            <div class="form-group mb-4">
                <label class="form-label">Sıra</label>
                <input type="number" name="sort_order" id="editSort" class="form-control" min="0">
            </div>
            <div class="d-flex justify-end gap-2">
                <span id="editMsg" style="font-size:.85rem"></span>
                <button type="button" class="btn btn-secondary" onclick="closeEdit()">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
var BASE = '<?= $base ?>';
var CSRF = '<?= $csrf ?>';

function openEdit(row) {
    document.getElementById('editId').value   = row.id;
    document.getElementById('editAlt').value  = row.alt_text   || '';
    document.getElementById('editSort').value = row.sort_order || 0;
    document.getElementById('editThumb').innerHTML =
        '<img src="'+BASE+'/'+row.image_path+'" style="width:100%;height:120px;object-fit:cover;border-radius:8px;margin-bottom:.5rem">';
    document.getElementById('editModal').style.display = 'flex';
}
function closeEdit() { document.getElementById('editModal').style.display = 'none'; }

document.getElementById('addForm')?.addEventListener('submit', function(e){
    e.preventDefault();
    var msg = document.getElementById('addMsg');
    msg.textContent = 'Yükleniyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/ekle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Yüklendi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        });
});

document.getElementById('editForm').addEventListener('submit', function(e){
    e.preventDefault();
    var id  = document.getElementById('editId').value;
    var msg = document.getElementById('editMsg');
    msg.textContent = 'Kaydediliyor…'; msg.style.color = '#6b7280';
    fetch(BASE+'/panel/website/'+id+'/guncelle', { method:'POST', body:new FormData(this), credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { msg.style.color='#10b981'; msg.textContent='Kaydedildi!'; setTimeout(()=>location.reload(),800); }
            else { msg.style.color='#dc2626'; msg.textContent=d.error||'Hata.'; }
        });
});

function delItem(id, section) {
    if (!confirm('Fotoğraf silinecek. Emin misiniz?')) return;
    var fd = new FormData(); fd.append('_csrf_token',CSRF); fd.append('section',section);
    fetch(BASE+'/panel/website/'+id+'/sil', { method:'POST', body:fd, credentials:'same-origin' })
        .then(r=>r.json()).then(d=>{
            if (d.success) { var row=document.getElementById('row-'+id); if(row) row.remove(); }
            else alert(d.error||'Hata.');
        });
}
document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeEdit(); });
</script>

<?php endif; ?>
