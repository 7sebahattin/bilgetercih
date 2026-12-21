<?php
/**
 * Süper Admin — Veritabanı Yedekleme (v67)
 * GET  /panel/super-admin/yedek
 * POST /panel/super-admin/yedek/indir        → şimdi al ve indir (kurulum yoksa eski bellek içi döküm)
 * POST /panel/super-admin/yedek/al           → şimdi al (sunucuda saklanır)
 * POST /panel/super-admin/yedek/{id}/indir   → sunucudaki yedeği indir
 * POST /panel/super-admin/yedek/sifre        → yedek şifresi
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$bk     = $bk ?? ['ready' => false];
$stored = $stored ?? [];
$events = $events ?? [];
$ready  = !empty($bk['ready']);
$kindLabel = ['auto' => 'Otomatik', 'elle' => 'Elle', 'pencere' => 'Pencere'];
$dt = static fn($v): string => $v ? date('d.m.Y H:i', strtotime((string) $v)) : '—';
$size = static fn($b): string => SuperAdminController::formatBytes((int) $b);
$autoTime = sprintf('%02d:00', DbBackup::AUTO_HOUR);
$afterAuto = DbBackup::afterAutoHour();
?>
<div class="sa-wrap dbb-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Veritabanı Yedekleme</h1>
            <p>Her gün <?= $e($autoTime) ?>'da otomatik yedek; son <?= (int) DbBackup::KEEP_DAYS ?> günün yedekleri sunucuda (web'e kapalı) saklanır.</p>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <?php if (!$ready): ?>
    <div class="alert alert-warning mb-0">
        <div>
            Otomatik yedek henüz kurulmadı. <a href="<?= $e($base) ?>/panel/super-admin/migrasyon">Migrasyon Merkezi</a>'nden
            <strong>«Otomatik Veritabanı Yedeği &amp; İndirme Penceresi»</strong> kartını çalıştırın. Kurulana kadar aşağıdaki
            düğmeler yedeği eski yöntemle doğrudan indirir.
        </div>
    </div>
    <?php else: ?>

    <?php if (empty($bk['password'])): ?>
    <div class="alert alert-danger mb-0">
        <div><strong>Yedek şifresi belirlenmedi.</strong> Şifre belirlenene kadar yedekler şifresiz alınır ve yöneticilere indirme penceresi çıkmaz. Aşağıdan bir şifre belirleyip bir yere yazın.</div>
    </div>
    <?php endif; ?>
    <?php if (!empty($bk['cron_stale'])): ?>
    <div class="alert alert-warning mb-0">
        <div>
            <?= empty($bk['cron_seen_at']) ? 'Zamanlanmış görev (cron) henüz hiç çalışmadı.' : 'Zamanlanmış görev (cron) ' . $e($dt($bk['cron_seen_at'])) . "'dan beri çalışmadı." ?>
            Kurulana kadar <?= $e($autoTime) ?>'dan sonra panele giren ilk yönetici yedeği arka planda başlatır.
        </div>
    </div>
    <?php endif; ?>

    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Bugünün durumu</h2></div>
            <div class="card-body">
                <div class="sa-kv-list">
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Ana veritabanı oto yedeği</span>
                        <span class="sa-kv-val"><?php if (!empty($bk['today_main'])): ?><span class="badge badge-green">Alındı</span><?php elseif ($afterAuto): ?><span class="badge badge-amber">Bekliyor</span><?php else: ?><span class="badge badge-blue"><?= $e($autoTime) ?>'da alınacak</span><?php endif; ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Bursluluk oto yedeği</span>
                        <span class="sa-kv-val"><?php if (!empty($bk['today_burs'])): ?><span class="badge badge-green">Alındı</span><?php elseif ($afterAuto): ?><span class="badge badge-amber">Bekliyor</span><?php else: ?><span class="badge badge-blue"><?= $e($autoTime) ?>'da alınacak</span><?php endif; ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Bilgisayara indirildi</span>
                        <span class="sa-kv-val"><?= !empty($bk['downloaded']) ? '<span class="badge badge-green">Evet</span>' : '<span class="badge badge-amber">Henüz değil</span>' ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Yedek şifresi</span>
                        <span class="sa-kv-val"><?= !empty($bk['password']) ? '<span class="badge badge-green">Belirlendi</span> <span class="text-xs text-muted">' . $e($dt($bk['password_at'])) . '</span>' : '<span class="badge badge-red">Yok</span>' ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Şifreleme (AES-256 zip)</span>
                        <span class="sa-kv-val"><?= !empty($bk['aes']) ? '<span class="badge badge-green">Destekleniyor</span>' : '<span class="badge badge-red">Sunucuda yok</span>' ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Yedek klasörü</span>
                        <span class="sa-kv-val"><?= !empty($bk['dir_ok']) ? '<span class="badge badge-green">Yazılabilir</span>' : '<span class="badge badge-red">Yazılamıyor</span>' ?> <code class="text-xs">storage/backups</code></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Zamanlayıcı son çalışma</span>
                        <span class="sa-kv-val"><?= $e($dt($bk['cron_seen_at'] ?? null)) ?></span>
                    </div>
                </div>
                <details class="dbb-details" <?= empty($bk['cron_seen_at']) ? 'open' : '' ?>>
                    <summary>Zamanlanmış görev (cron) kurulumu</summary>
                    <p class="text-sm">cPanel → Cron Jobs'a <strong>saatte bir</strong> çalışacak şekilde ekleyin. Betik <?= $e($autoTime) ?>'dan önce ya da o gün yedek alındıysa hiçbir şey yapmaz.</p>
                    <div class="dbb-cron">
                        <code id="dbbCron"><?= $e($bk['cron_line']) ?></code>
                        <button type="button" class="btn btn-secondary btn-sm" data-dbb-copy="#dbbCron">Kopyala</button>
                    </div>
                </details>
            </div>
        </div>

        <div class="card" id="sifre">
            <div class="card-header"><h2 class="card-title"><?= !empty($bk['password']) ? 'Yedek şifresini değiştir' : 'Yedek şifresi belirle' ?></h2></div>
            <div class="card-body">
                <p class="text-sm" style="margin-top:0">Ana veritabanı yedeği bu şifreyle kilitli <strong>.zip</strong> olarak alınır. Geri yüklerken 7-Zip bu şifreyi sorar. Şifreyi kâğıda yazıp güvenli bir yerde saklayın: <strong>şifre unutulursa yedekler açılamaz.</strong> Değiştirince yalnız yeni yedekler yeni şifreyle alınır.</p>
                <form method="POST" action="<?= $e($base) ?>/panel/super-admin/yedek/sifre" autocomplete="off" data-buyuk-harf="hayir">
                    <?= CSRF::field() ?>
                    <div class="form-group">
                        <label class="form-label" for="dbbPass">Yeni şifre (en az <?= (int) DbBackup::PASS_MIN ?> karakter, harf ve rakam)</label>
                        <input type="password" class="form-control" id="dbbPass" name="backup_pass" minlength="<?= (int) DbBackup::PASS_MIN ?>" maxlength="64" autocomplete="new-password" required data-lpignore="true" data-1p-ignore="true">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="dbbPass2">Şifre (tekrar)</label>
                        <input type="password" class="form-control" id="dbbPass2" name="backup_pass2" minlength="<?= (int) DbBackup::PASS_MIN ?>" maxlength="64" autocomplete="new-password" required data-lpignore="true" data-1p-ignore="true">
                    </div>
                    <button type="submit" class="btn btn-primary"><?= !empty($bk['password']) ? 'Şifreyi değiştir' : 'Şifreyi kaydet' ?></button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Şimdi yedek al</h2></div>
        <div class="card-body">
            <div class="dbb-actions">
                <?php if ($ready): ?>
                <form method="POST" action="<?= $e($base) ?>/panel/super-admin/yedek/al" data-buyuk-harf="hayir">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="target" value="hepsi">
                    <button type="submit" class="btn btn-secondary">İki veritabanının yedeğini al (sunucuda sakla)</button>
                </form>
                <?php endif; ?>
                <form method="POST" action="<?= $e($base) ?>/panel/super-admin/yedek/indir" data-buyuk-harf="hayir" data-tekrar-gonder>
                    <?= CSRF::field() ?>
                    <input type="hidden" name="target" value="main">
                    <button type="submit" class="btn btn-primary" <?= empty($mainDb['ok']) ? 'disabled' : '' ?>>Ana veritabanı: al ve indir</button>
                </form>
                <form method="POST" action="<?= $e($base) ?>/panel/super-admin/yedek/indir" data-buyuk-harf="hayir" data-tekrar-gonder>
                    <?= CSRF::field() ?>
                    <input type="hidden" name="target" value="bursluluk">
                    <button type="submit" class="btn btn-success" <?= empty($bursDb['ok']) ? 'disabled' : '' ?>>Bursluluk: al ve indir</button>
                </form>
            </div>
            <p class="text-xs text-muted" style="margin:.75rem 0 0">
                Ana veritabanı: <?= number_format((int) ($mainSummary['tables'] ?? 0), 0, ',', '.') ?> tablo, yaklaşık <?= number_format((int) ($mainSummary['rows'] ?? 0), 0, ',', '.') ?> kayıt, <?= $e($size($mainSummary['bytes'] ?? 0)) ?>
                <?= empty($mainDb['ok']) ? ' · bağlantı hatası' : '' ?>.
                Bursluluk: <?= !empty($bursDb['ok']) ? number_format((int) ($bursSummary['tables'] ?? 0), 0, ',', '.') . ' tablo, ' . $e($size($bursSummary['bytes'] ?? 0)) : 'bağlantı yok' ?>.
                Yedek her zaman o anki tüm tabloları ve yapılarını içerir; dosyanın başında uygulama sürümü ve uygulanan migrasyonlar yazar.
            </p>
        </div>
    </div>

    <?php if ($ready): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Sunucudaki yedekler</h2>
            <span class="text-xs text-muted">Son <?= (int) DbBackup::KEEP_DAYS ?> gün tutulur, eskileri kendiliğinden silinir</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Tarih</th><th>Veritabanı</th><th>Tür</th><th>Boyut</th><th>Tablo / Kayıt</th><th>Şifreli</th><th>Durum</th><th></th></tr>
                </thead>
                <tbody>
                <?php if (!$stored): ?>
                    <tr><td colspan="8"><div class="empty-state"><p>Henüz sunucuda yedek yok.</p></div></td></tr>
                <?php else: foreach ($stored as $b): ?>
                    <tr>
                        <td class="text-sm nowrap"><?= $e($dt($b['created_at'])) ?></td>
                        <td><?= $e(DbBackup::TARGETS[$b['target']] ?? $b['target']) ?></td>
                        <td><?= $e($kindLabel[$b['kind']] ?? $b['kind']) ?><?= trim((string) $b['user_name']) !== '' ? '<div class="text-xs text-muted">' . $e(trim((string) $b['user_name'])) . '</div>' : '' ?></td>
                        <td class="nowrap"><?= $b['status'] === 'ok' ? $e($size($b['bytes'])) : '—' ?></td>
                        <td class="nowrap"><?= $b['status'] === 'ok' ? (int) $b['tables_count'] . ' / ' . number_format((int) $b['rows_count'], 0, ',', '.') : '—' ?></td>
                        <td><?= (int) $b['encrypted'] === 1 ? '<span class="badge badge-green">Evet</span>' : ($b['status'] === 'ok' ? '<span class="badge badge-amber">Hayır</span>' : '—') ?></td>
                        <td>
                            <?php if ($b['status'] !== 'ok'): ?>
                                <span class="badge badge-red">Hata</span><div class="text-xs text-muted dbb-err"><?= $e($b['error']) ?></div>
                            <?php elseif (!$b['file_ok']): ?>
                                <span class="badge badge-amber">Dosya yok</span>
                            <?php else: ?>
                                <span class="badge badge-green">Doğrulandı</span>
                            <?php endif; ?>
                        </td>
                        <td class="nowrap">
                            <?php if ($b['status'] === 'ok' && $b['file_ok']): ?>
                            <form method="POST" action="<?= $e($base) ?>/panel/super-admin/yedek/<?= (int) $b['id'] ?>/indir" data-buyuk-harf="hayir" data-tekrar-gonder>
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm">İndir</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">İndirme penceresi geçmişi</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tarih</th><th>Kişi</th><th>İşlem</th><th>Nereye</th></tr></thead>
                    <tbody>
                    <?php if (!$events): ?>
                        <tr><td colspan="4"><div class="empty-state"><p>Henüz kayıt yok.</p></div></td></tr>
                    <?php else: foreach ($events as $ev): ?>
                        <tr>
                            <td class="text-sm nowrap"><?= $e($dt($ev['created_at'])) ?></td>
                            <td><?= $e(trim((string) $ev['user_name']) ?: '—') ?></td>
                            <td><?= $ev['event'] === 'indirme' ? '<span class="badge badge-green">İndirdi</span>' : '<span class="badge badge-amber">Erteledi</span>' . ($ev['until_at'] ? ' <span class="text-xs text-muted">' . $e(date('H:i', strtotime((string) $ev['until_at']))) . "'a</span>" : '') ?></td>
                            <td class="text-sm"><?= $ev['event'] === 'indirme' ? ($ev['method'] === 'klasor' ? $e(DbBackup::FOLDER_HINT) : 'İndirilenler klasörü') : '—' ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Geri yükleme (tatbikat)</h2></div>
            <div class="card-body text-sm">
                <ol class="dbb-steps">
                    <li>Yedeği <strong><?= $e(DbBackup::FOLDER_HINT) ?></strong> klasöründen (ya da yukarıdaki «İndir» ile) alın.</li>
                    <li><strong>7-Zip</strong> ile .zip'e sağ tıklayın → «Buraya çıkar», yedek şifresini girin. İçinden <code>.sql</code> dosyası çıkar.</li>
                    <li>cPanel → <strong>phpMyAdmin</strong>'de geri yüklenecek veritabanını seçin → <strong>İçe Aktar</strong> → <code>.sql</code> dosyasını seçin → Git.</li>
                    <li>Dosya her tabloyu silip yeniden kurar; önce o anki veritabanının yedeğini alın. Deneme için boş bir veritabanına yüklemek en güvenlisidir.</li>
                </ol>
                <p class="text-xs text-muted" style="margin:0">Windows'un kendi «Tümünü ayıkla» aracı AES şifreli zip'i açamaz; 7-Zip ücretsizdir. Dosya phpMyAdmin'in yükleme sınırını aşarsa .sql'i yeniden zip'leyip (şifresiz) yükleyebilirsiniz.</p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Son indirme ve erteleme kayıtları</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Tarih</th><th>Kişi</th><th>İşlem</th><th>Hedef</th><th>IP Adresi</th></tr></thead>
                <tbody>
                <?php if (empty($recentBackups)): ?>
                    <tr><td colspan="5"><div class="empty-state"><p>Henüz kayıt yok.</p></div></td></tr>
                <?php else: foreach ($recentBackups as $b):
                    $name = trim((string) (($b['first_name'] ?? '') . ' ' . ($b['last_name'] ?? '')));
                ?>
                    <tr>
                        <td class="text-sm nowrap"><?= $b['created_at'] ? date('d.m.Y H:i:s', strtotime($b['created_at'])) : '—' ?></td>
                        <td class="fw-600"><?= $name !== '' ? $e($name) : '—' ?></td>
                        <td><?= ($b['action'] ?? '') === 'DB_BACKUP_POSTPONE' ? 'Erteleme' : 'İndirme' ?></td>
                        <td><span class="badge badge-purple no-dot"><?= $e($b['target_type'] ?? 'main') ?></span></td>
                        <td class="text-xs text-muted"><?= $e($b['ip_address'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
<style>
.dbb-actions { display: flex; flex-wrap: wrap; gap: .6rem; }
.dbb-actions form { margin: 0; }
.dbb-details { margin-top: 1rem; }
.dbb-details summary { cursor: pointer; font-weight: 600; font-size: .85rem; }
.dbb-cron { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
.dbb-cron code { flex: 1 1 260px; min-width: 0; padding: .5rem .65rem; border-radius: 8px; background: var(--surface-2); border: 1px solid var(--border); font-size: .75rem; word-break: break-all; }
.dbb-steps { margin: 0 0 .75rem; padding-left: 1.2rem; display: grid; gap: .4rem; }
.dbb-err { max-width: 320px; white-space: normal; }
</style>
<script>
document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-dbb-copy]');
    if (!b) return;
    var t = document.querySelector(b.getAttribute('data-dbb-copy'));
    if (!t || !navigator.clipboard) return;
    navigator.clipboard.writeText(t.textContent.trim()).then(function () {
        var old = b.textContent; b.textContent = 'Kopyalandı'; setTimeout(function () { b.textContent = old; }, 1500);
    });
});
</script>
