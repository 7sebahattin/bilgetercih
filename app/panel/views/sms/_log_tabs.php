<?php
/* Gönderim Geçmişi sekmeleri (v113): $tab gunluk | gonderimler | mesajlar */
$smsTabs = ['gunluk' => 'Günlük'] + ($ready ? ['gonderimler' => 'Gönderimler'] : []) + ['mesajlar' => 'Tüm mesajlar'];
?>
<nav class="sms-tabs" aria-label="Görünüm">
    <?php foreach ($smsTabs as $k => $l): ?>
    <a href="<?= $base ?>/panel/sms/loglar<?= $k === 'gunluk' ? '' : '?gorunum=' . $k ?>" <?= $tab === $k ? 'class="active" aria-current="page"' : '' ?>><?= $l ?></a>
    <?php endforeach; ?>
</nav>
