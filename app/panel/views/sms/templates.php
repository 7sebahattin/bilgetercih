<?php /* SMS Şablon Yönetimi */ ?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Mesaj Şablonları</h1>
    <a href="<?= $base ?>/panel/sms/ayarlar" class="btn btn-secondary btn-sm">Ayarlar</a>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="card-body">
        <p style="margin:0;font-size:.875rem;color:var(--text-muted)">
            Şablonlarda kullanabileceğiniz değişkenler:
            <code>{ogrenci}</code> <code>{veli}</code> <code>{sinav}</code> <code>{tarih}</code>
            <code>{tutar}</code> <code>{sonuc}</code> <code>{sinif}</code> <code>{kurum}</code>
            <code>{gun}</code> <code>{ders}</code> <code>{baslik}</code> <code>{icerik}</code>
        </p>
    </div>
</div>

<?php foreach ($templates as $t): ?>
<div class="card" style="margin-bottom:1rem">
    <form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/sms/sablon/kaydet">
        <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">
        <input type="hidden" name="id" value="<?= $t['id'] ?>">

        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center">
            <h3 class="card-title"><?= htmlspecialchars($t['label']) ?></h3>
            <label style="display:flex;align-items:center;gap:.35rem;font-size:.85rem;cursor:pointer">
                <input type="checkbox" name="is_active" value="1" <?= $t['is_active'] ? 'checked' : '' ?>>
                Aktif
            </label>
        </div>
        <div class="card-body">
            <div class="form-group" style="margin-bottom:.75rem">
                <label class="form-label">SMS Metni</label>
                <textarea name="sms_body" class="form-control" rows="3"><?= htmlspecialchars($t['sms_body']) ?></textarea>
            </div>
            <div class="form-group" style="margin-bottom:.75rem">
                <label class="form-label">WhatsApp Metni <span class="text-muted">(boşsa SMS metni kullanılır)</span></label>
                <textarea name="wp_body" class="form-control" rows="3"><?= htmlspecialchars($t['wp_body'] ?? '') ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
        </div>
    </form>
</div>
<?php endforeach; ?>
