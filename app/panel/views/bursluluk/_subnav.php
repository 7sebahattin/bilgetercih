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
