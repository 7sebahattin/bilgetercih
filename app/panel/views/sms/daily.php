<?php
/* Günlük SMS takibi (v113): solda ayın günleri, sağda seçilen günde giden bütün mesajlar */
$h     = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$link  = static fn (array $over): string => '?' . $h(http_build_query(array_filter($over + ['gun' => $day] + $f, static fn ($v): bool => $v !== '')));
$ts    = strtotime($day);
$today = date('Y-m-d');
$month = substr($day, 0, 7);
$move  = static fn (string $by): string => date('Y-m-d', strtotime($day . ' ' . $by));
$kinds = ['yoklama' => 'amber', 'etut' => 'cyan', 'taksit' => 'green', 'duyuru' => 'purple'];
?>
<div class="d-flex align-center justify-between mb-4">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Gönderim Geçmişi</h1>
    <?php if (Auth::can('sms_send')): ?><a href="<?= $base ?>/panel/sms/gonder" class="btn btn-primary btn-sm">Mesaj gönder</a><?php endif; ?>
</div>

<?php require __DIR__ . '/_log_tabs.php'; ?>

<form data-anlik-filtre data-buyuk-harf="hayir" method="get" class="sms-daynav">
    <a href="<?= $link(['gun' => $move('-1 day')]) ?>" class="btn btn-secondary" aria-label="Önceki gün">‹</a>
    <label class="form-label">Gün <input type="date" name="gun" class="form-control" value="<?= $h($day) ?>" max="<?= $today ?>"></label>
    <?php if ($day < $today): ?>
    <a href="<?= $link(['gun' => $move('+1 day')]) ?>" class="btn btn-secondary" aria-label="Sonraki gün">›</a>
    <a href="<?= $link(['gun' => $today]) ?>" class="btn btn-secondary">Bugün</a>
    <?php endif; ?>
    <label class="form-label sms-dayfind">Ad, telefon ya da mesaj
        <input type="search" name="ara" class="form-control" value="<?= $h($f['ara']) ?>"></label>
    <?php foreach (['durum', 'tur'] as $k): if ($f[$k] !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= $h($f[$k]) ?>"><?php endif; endforeach; ?>
    <?php if ($sum['total']): ?><a href="?<?= $h(http_build_query(['gorunum' => 'mesajlar', 'baslangic' => $day, 'bitis' => $day, 'excel' => '1'])) ?>" class="btn btn-secondary">Excel'e aktar</a><?php endif; ?>
</form>

<div class="sms-daily">
    <aside class="card" aria-label="Günler">
        <div class="sms-days-head">
            <a href="<?= $link(['gun' => '', 'ay' => date('Y-m', strtotime($month . '-01 -1 month'))]) ?>" aria-label="Önceki ay">‹</a>
            <span><?= date_tr('F Y', $ts) ?></span>
            <?php if ($month < substr($today, 0, 7)): ?><a href="<?= $link(['gun' => '', 'ay' => date('Y-m', strtotime($month . '-01 +1 month'))]) ?>" aria-label="Sonraki ay">›</a><?php else: ?><span style="width:32px"></span><?php endif; ?>
        </div>
        <?php if ($days): ?>
        <div class="sms-days-list">
            <?php foreach ($days as $d): $dts = strtotime($d['day']); ?>
            <a href="<?= $link(['gun' => $d['day']]) ?>" <?= $d['day'] === $day ? 'class="active" aria-current="date"' : '' ?>>
                <span><?= date('d.m.Y', $dts) ?><small><?= $d['day'] === $today ? 'Bugün' : date_tr('l', $dts) ?></small></span>
                <span class="sms-days-count"><i title="Giden mesaj"><?= $d['total'] - $d['failed'] ?></i><?php if ($d['failed']): ?><i class="is-bad" title="Gönderilemeyen"><?= $d['failed'] ?></i><?php endif; ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="sms-days-empty">Bu ay mesaj gönderilmedi.</p>
        <?php endif; ?>
    </aside>

    <section>
        <h2 style="font-size:1rem;font-weight:700;margin:0 0 .625rem;color:var(--text-primary)"><?= date_tr('d F Y l', $ts) ?></h2>
        <div class="sms-stats">
            <?php foreach (['' => ['Toplam', 'total', ''], 'sent' => ['Gönderildi', 'sent', 'is-ok'], 'failed' => ['Gönderilemedi', 'failed', $sum['failed'] ? 'is-bad' : '']] as $k => [$l, $n, $c]): ?>
            <a href="<?= $link(['durum' => $k, 'tur' => '']) ?>" class="<?= $c ?><?= $f['durum'] === $k ? ' active' : '' ?>"><?= $l ?><b><?= number_format($sum[$n], 0, ',', '.') ?></b></a>
            <?php endforeach; ?>
        </div>
        <?php if (count($sum['kinds']) > 1 || $f['tur'] !== ''): ?>
        <nav class="sms-kinds" aria-label="Mesaj türü">
            <a href="<?= $link(['tur' => '']) ?>" <?= $f['tur'] === '' ? 'class="active"' : '' ?>>Hepsi</a>
            <?php foreach ($sum['kinds'] + ($f['tur'] !== '' ? [$f['tur'] => 0] : []) as $k => $n): ?>
            <a href="<?= $link(['tur' => $k]) ?>" <?= $f['tur'] === $k ? 'class="active"' : '' ?>><?= SmsBatches::KINDS[$k] ?> · <?= $n ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <div class="card">
            <?php if (!$rows): ?>
            <div class="empty-state"><p><?= array_filter($f) ? 'Seçiminize uyan mesaj yok.' : ($day === $today ? 'Bugün henüz mesaj gönderilmedi.' : 'Bu günde mesaj gönderilmedi.') ?></p></div>
            <?php else: ?>
            <div class="table-wrap"><table class="table bt-responsive-table">
                <thead><tr><th>Saat</th><th>Alıcı</th><th>Tür</th><th>Mesaj</th><th>Durum</th><th>Gönderen</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $l): [$sl, $sc] = SmsBatches::statusLabel($l); $why = SmsBatches::failReason($l); ?>
                <tr>
                    <td data-label="Saat" class="nowrap"><?= date('H:i', strtotime((string) $l['created_at'])) ?></td>
                    <td data-label="Alıcı"><span><?= trim((string) ($l['recipient'] ?? '')) !== '' ? $h($l['recipient']) . '<br>' : '' ?><span class="nowrap"><?= $h(Phone::display($l['phone'])) ?></span>
                        <?= trim((string) ($l['student'] ?? '')) !== '' && $l['student'] !== ($l['recipient'] ?? '') ? '<br><small class="text-muted">Öğrenci: ' . $h($l['student']) . '</small>' : '' ?></span></td>
                    <td data-label="Tür"><span class="badge no-dot badge-<?= $kinds[$l['kind']] ?? 'blue' ?>"><?= SmsBatches::KINDS[$l['kind']] ?></span></td>
                    <td data-label="Mesaj" class="sms-cell"><?= $h($l['message']) ?></td>
                    <td data-label="Durum"><span><span class="badge badge-<?= $sc ?>"><?= $sl ?></span><?php if ($why !== ''): ?><small class="sms-why"><?= $h($why) ?></small><?php endif; ?></span></td>
                    <td data-label="Gönderen"><?= trim((string) $l['sender']) !== '' ? $h($l['sender']) : 'Otomatik' ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>

        <?php if ($totalPages > 1): ?>
        <nav class="sms-pager" aria-label="Sayfalar">
            <?php if ($page > 1): ?><a href="<?= $link(['sayfa' => (string) ($page - 1)]) ?>" class="btn btn-secondary btn-sm">← Yeni</a><?php endif; ?>
            <span class="text-sm text-muted">Sayfa <?= $page ?> / <?= $totalPages ?> · <?= number_format($count, 0, ',', '.') ?> mesaj</span>
            <?php if ($page < $totalPages): ?><a href="<?= $link(['sayfa' => (string) ($page + 1)]) ?>" class="btn btn-secondary btn-sm">Eski →</a><?php endif; ?>
        </nav>
        <?php endif; ?>
    </section>
</div>
