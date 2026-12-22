<?php /* Önbüro «Anasayfa» (v95): tutar yok, kutular 60 sn'de bir canlı yenilenir */ ?>
<div class="fd-head">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Anasayfa</h1>
        <div class="text-sm text-muted"><?= date_tr('d F Y, l') ?></div>
    </div>
</div>

<div id="fdBoxes" data-url="<?= $base ?>/panel/muhasebe?ajax=1">
    <?php include __DIR__ . '/_boxes.php'; ?>
</div>

<script src="<?= $base ?>/assets/panel/js/front-desk.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/front-desk.js') ?>" defer></script>
