<?php
// Dosya: /app/views/gallery.php
?>
<style>
    .galeri-sayfasi { padding: 4rem 5%; min-height: 60vh; background-color: var(--acik-gri); }
    .galeri-sayfasi h1 { text-align: center; color: var(--lacivert); font-size: 2.8rem; margin-bottom: 10px; }
    .galeri-sayfasi p { text-align: center; color: var(--koyu-gri); margin-bottom: 3rem; font-size: 1.2rem; }
    
    .galeri-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 25px; }
    
    .galeri-kart { position: relative; overflow: hidden; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); cursor: pointer; }
    .galeri-kart img { width: 100%; height: 250px; object-fit: cover; transition: transform 0.4s ease; display: block; }
    .galeri-kart:hover img { transform: scale(1.1); }
    
    /* Resmin üzerine gelince alttan çıkan açıklama yazısı */
    .galeri-aciklama {
        position: absolute; bottom: 0; left: 0; width: 100%;
        background: linear-gradient(to top, rgba(0,0,0,0.9), transparent);
        color: var(--beyaz); padding: 30px 15px 15px;
        transform: translateY(100%); transition: transform 0.3s ease;
        font-weight: 600; text-align: center;
    }
    .galeri-kart:hover .galeri-aciklama { transform: translateY(0); }
</style>

<section class="galeri-sayfasi">
    <h1>Kurumumuzdan Kareler</h1>
    <p>Bilge Tercih Eğitim Kurumu'nun fiziksel ortamını ve etkinliklerini keşfedin.</p>
    
    <div class="galeri-grid">
        <?php if(empty($data['gallery'])): ?>
            <p style="grid-column: 1 / -1; text-align: center;">Henüz galeriye fotoğraf eklenmemiş.</p>
        <?php else: ?>
            <?php foreach($data['gallery'] as $i => $img): ?>
                <div class="galeri-kart" onclick="openLightbox(<?= $i ?>)">
                    <img src="<?= htmlspecialchars($img['image_path']) ?>" alt="<?= htmlspecialchars($img['alt_text'] ?? '') ?>">
                    <?php if(!empty($img['alt_text'])): ?>
                        <div class="galeri-aciklama"><?= htmlspecialchars($img['alt_text']) ?></div>
                    <?php endif; ?>
                    <div class="galeri-zoom-icon">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<!-- Lightbox -->
<div id="lightbox" onclick="closeLightbox(event)" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:9999;align-items:center;justify-content:center">
    <button onclick="moveLightbox(-1)" style="position:absolute;left:1.5rem;top:50%;transform:translateY(-50%);background:rgba(255,255,255,.15);border:none;border-radius:50%;width:52px;height:52px;cursor:pointer;font-size:1.5rem;color:#fff;display:flex;align-items:center;justify-content:center">&#8249;</button>
    <div style="display:flex;flex-direction:column;align-items:center;max-width:90vw;max-height:90vh">
        <img id="lightboxImg" src="" alt="" style="max-width:90vw;max-height:80vh;border-radius:10px;box-shadow:0 24px 60px rgba(0,0,0,.6);object-fit:contain">
        <div id="lightboxCaption" style="color:#e5e7eb;margin-top:.75rem;font-size:1rem;text-align:center;max-width:600px"></div>
        <div id="lightboxCounter" style="color:#9ca3af;font-size:.85rem;margin-top:.25rem"></div>
    </div>
    <button onclick="moveLightbox(1)" style="position:absolute;right:1.5rem;top:50%;transform:translateY(-50%);background:rgba(255,255,255,.15);border:none;border-radius:50%;width:52px;height:52px;cursor:pointer;font-size:1.5rem;color:#fff;display:flex;align-items:center;justify-content:center">&#8250;</button>
    <button onclick="closeLightbox()" style="position:absolute;top:1.25rem;right:1.5rem;background:rgba(255,255,255,.15);border:none;border-radius:50%;width:40px;height:40px;cursor:pointer;font-size:1.25rem;color:#fff;display:flex;align-items:center;justify-content:center">&times;</button>
</div>

<style>
.galeri-kart { cursor: pointer; }
.galeri-zoom-icon {
    position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%);
    opacity: 0; transition: opacity .25s; pointer-events: none;
}
.galeri-kart:hover .galeri-zoom-icon { opacity: 1; }
</style>

<script>
var gallery = <?= json_encode(array_values($data['gallery'] ?? [])) ?>;
var current = 0;

function openLightbox(i) {
    current = i;
    showImage();
    var lb = document.getElementById('lightbox');
    lb.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function showImage() {
    var img = gallery[current];
    document.getElementById('lightboxImg').src = img.image_path;
    document.getElementById('lightboxImg').alt = img.alt_text || '';
    document.getElementById('lightboxCaption').textContent = img.alt_text || '';
    document.getElementById('lightboxCounter').textContent = (current + 1) + ' / ' + gallery.length;
}

function moveLightbox(dir) {
    current = (current + dir + gallery.length) % gallery.length;
    showImage();
}

function closeLightbox(e) {
    if (e && e.target !== document.getElementById('lightbox') && e.target.tagName === 'IMG') return;
    if (e && e.target.closest && e.target.closest('button') && e.target.tagName !== 'DIV') return;
    document.getElementById('lightbox').style.display = 'none';
    document.body.style.overflow = '';
}

document.addEventListener('keydown', function(e) {
    var lb = document.getElementById('lightbox');
    if (lb.style.display === 'none') return;
    if (e.key === 'Escape')     closeLightbox();
    if (e.key === 'ArrowRight') moveLightbox(1);
    if (e.key === 'ArrowLeft')  moveLightbox(-1);
});
</script>