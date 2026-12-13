<?php $base = defined('APP_BASE') ? APP_BASE : ''; ?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>
    <div class="burs-card">
        <div class="burs-card-head">
            <h3>Bursluluk Veritabanı Bağlantısı</h3>
        </div>
        <div class="burs-card-body">
            <div class="burs-alert burs-a-err">
                &#9888; <?= htmlspecialchars($error_msg ?? 'Veritabanı bağlantısı kurulamadı.') ?>
            </div>
            <p style="font-size:13px;color:var(--t-blue-fg);line-height:1.7">
                Bursluluk modülü mevcut <code>derspros_bilgetercih</code> veritabanına
                <code>config/database.php</code> içindeki <code>DB_HOST / DB_USER / DB_PASS</code>
                bilgileriyle bağlanır. Farklı bir kullanıcı veya şifre gerekiyorsa sunucuda
                <code>config/bursluluk.local.php</code> dosyası tanımlanabilir.
            </p>
        </div>
    </div>
</div>
