<?php
$base = defined('APP_BASE') ? APP_BASE : '';
$activeTab = $burs_tab ?? 'index';
$isAdmin   = !empty($is_burs_admin);
?>
<div class="burs-subnav no-print">
    <a href="<?= $base ?>/panel/bursluluk" class="burs-subnav-link <?= $activeTab === 'index' ? 'active' : '' ?>">
        &#127968; Özet
    </a>
    <a href="<?= $base ?>/panel/bursluluk/basvurular" class="burs-subnav-link <?= $activeTab === 'applications' ? 'active' : '' ?>">
        &#128221; Online Başvurular
    </a>
    <a href="<?= $base ?>/panel/bursluluk/salonlar" class="burs-subnav-link <?= $activeTab === 'rooms' ? 'active' : '' ?>">
        &#127979; Sınav Salonları
    </a>
    <a href="<?= $base ?>/panel/bursluluk/ara" class="burs-subnav-link <?= $activeTab === 'search' ? 'active' : '' ?>">
        &#128269; Öğrenci Bul
    </a>
    <a href="<?= $base ?>/panel/bursluluk/raporlar" class="burs-subnav-link <?= $activeTab === 'reports' ? 'active' : '' ?>">
        &#128202; Raporlar
    </a>
    <?php if ($isAdmin): ?>
    <a href="<?= $base ?>/panel/bursluluk/ogrenciler" class="burs-subnav-link <?= $activeTab === 'students' ? 'active' : '' ?>">
        &#128203; Öğrenci Listesi &amp; Toplu Fiyat
    </a>
    <a href="<?= $base ?>/panel/bursluluk/excel-yukle" class="burs-subnav-link <?= $activeTab === 'import' ? 'active' : '' ?>">
        &#128228; Excel Yükle
    </a>
    <a href="<?= $base ?>/panel/bursluluk/sinif-duzenle" class="burs-subnav-link <?= $activeTab === 'classes' ? 'active' : '' ?>">
        &#9998; Sınıf Adı Düzenle
    </a>
    <?php endif; ?>
</div>
<?php
$bTermName     = (string) ($burs_term_name ?? '');
$bTermFiltered = !empty($burs_term_filtered);
$bTermMissing  = !empty($burs_term_missing);
$bUnassigned   = (int) ($burs_unassigned ?? 0);
$bTerms        = is_array($burs_terms ?? null) ? $burs_terms : [];
$bSuggest      = (int) ($burs_suggest_term_id ?? 0);
?>
<?php if ($bTermName !== '' && $bTermFiltered): ?>
<div class="no-print" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:-4px 0 14px;font-size:13px;color:#334155">
    <span style="background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;border-radius:999px;padding:3px 12px;font-weight:700">
        &#128197; Dönem: <?= htmlspecialchars($bTermName) ?>
    </span>
    <span style="color:#64748b">Bursluluk kayıtları yalnızca seçili döneme aittir. Dönemi sol menüdeki dönem seçicisinden değiştirebilirsiniz.</span>
</div>
<?php endif; ?>

<?php if ($bTermMissing && $isAdmin): ?>
<div class="no-print" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:10px;padding:10px 14px;margin:0 0 14px;font-size:13px">
    &#9888;&#65039; Bursluluk kayıtlarına dönem filtresi henüz uygulanamıyor. <strong>Süper Admin &rarr; Migrasyon Merkezi</strong>'nden
    «Bursluluk Sonuç/Görüşme Kayıtları için Dönem Filtresi» ve «Dönem İzolasyonu» kartlarını çalıştırın; o zamana kadar tüm dönemlerin kayıtları birlikte görünür.
</div>
<?php endif; ?>

<?php if ($bUnassigned > 0 && $isAdmin && !empty($bTerms)): ?>
<form method="post" action="<?= $base ?>/panel/bursluluk/donemsiz-ata" class="no-print"
      onsubmit="return confirm('Dönemsiz <?= $bUnassigned ?> bursluluk kaydı seçilen döneme atanacak. Onaylıyor musunuz?');"
      style="background:#fff7ed;border:1px solid #fdba74;color:#9a3412;border-radius:10px;padding:10px 14px;margin:0 0 14px;font-size:13px;display:flex;flex-wrap:wrap;align-items:center;gap:10px">
    <?= CSRF::field() ?>
    <span>&#128204; <strong><?= $bUnassigned ?></strong> bursluluk kaydı henüz bir döneme bağlı değil; bu yüzden hiçbir dönemde listelenmiyor.</span>
    <select name="term_id" style="padding:5px 8px;border:1px solid #fdba74;border-radius:6px;background:#fff">
        <?php foreach ($bTerms as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === $bSuggest ? 'selected' : '' ?>><?= htmlspecialchars((string) $t['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" style="padding:5px 14px;border:0;border-radius:6px;background:#ea580c;color:#fff;font-weight:700;cursor:pointer">Bu Döneme Ata</button>
</form>
<?php endif; ?>
