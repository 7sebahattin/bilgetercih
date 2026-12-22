<?php
/* Gönderim Geçmişi (v96): toplu gönderimler + tek tek mesajlar */
$h    = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$link = static fn (array $over): string => '?' . $h(http_build_query(array_filter($over + $f + ['gorunum' => $tab === 'mesajlar' ? 'mesajlar' : ''], static fn ($v): bool => $v !== '')));
$wa   = static fn (array $r): string => $r['channel'] === 'whatsapp' ? '<span class="badge badge-green no-dot">WhatsApp</span>' : '<span class="badge badge-blue no-dot">SMS</span>';
?>
<div class="d-flex align-center justify-between mb-4">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Gönderim Geçmişi</h1>
    <?php if (Auth::can('sms_send')): ?><a href="<?= $base ?>/panel/sms/gonder" class="btn btn-primary btn-sm">Mesaj gönder</a><?php endif; ?>
</div>

<?php if ($ready): ?>
<nav class="sms-tabs" aria-label="Görünüm">
    <a href="<?= $link(['gorunum' => '', 'ara' => '', 'durum' => '']) ?>" <?= $tab === 'gonderimler' ? 'class="active" aria-current="page"' : '' ?>>Gönderimler</a>
    <a href="<?= $link(['gorunum' => 'mesajlar', 'ara' => '']) ?>" <?= $tab === 'mesajlar' ? 'class="active" aria-current="page"' : '' ?>>Tüm mesajlar</a>
</nav>
<?php endif; ?>

<form data-anlik-filtre data-buyuk-harf="hayir" method="get" class="card card-body sms-filters">
    <?php if ($tab === 'mesajlar' && $ready): ?><input type="hidden" name="gorunum" value="mesajlar"><?php endif; ?>
    <label class="form-label"><?= $tab === 'gonderimler' ? 'Ara' : 'Ad ya da telefon' ?>
        <input type="search" name="ara" class="form-control" value="<?= $h($f['ara']) ?>"></label>
    <label class="form-label">Başlangıç <input type="date" name="baslangic" class="form-control" value="<?= $h($f['baslangic']) ?>"></label>
    <label class="form-label">Bitiş <input type="date" name="bitis" class="form-control" value="<?= $h($f['bitis']) ?>"></label>
    <label class="form-label">Kanal
        <select name="kanal" class="form-control">
            <option value="">Tümü</option>
            <option value="sms" <?= $f['kanal'] === 'sms' ? 'selected' : '' ?>>SMS</option>
            <option value="whatsapp" <?= $f['kanal'] === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
        </select></label>
    <?php if ($tab === 'mesajlar'): ?>
    <label class="form-label">Durum
        <select name="durum" class="form-control">
            <option value="">Tümü</option>
            <option value="sent" <?= $f['durum'] === 'sent' ? 'selected' : '' ?>>Gönderildi</option>
            <option value="failed" <?= $f['durum'] === 'failed' ? 'selected' : '' ?>>Gönderilemedi</option>
        </select></label>
    <a href="<?= $link(['excel' => '1']) ?>" class="btn btn-secondary">Excel'e aktar</a>
    <?php endif; ?>
</form>

<div class="card">
    <?php if (!$rows): ?>
    <div class="empty-state"><p><?= array_filter($f) ? 'Aramanıza uyan kayıt yok.' : ($tab === 'gonderimler' ? 'Henüz toplu gönderim yok. Daha önce gönderilen mesajlar «Tüm mesajlar» bölümünde.' : 'Henüz gönderilmiş mesaj yok.') ?></p></div>
    <?php elseif ($tab === 'gonderimler'): ?>
    <div class="table-wrap"><table class="table bt-responsive-table">
        <thead><tr><th>Tarih</th><th>Mesaj</th><th>Kime</th><th>Kanal</th><th>Gönderilen</th><th>Durum</th><th>Gönderen</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $b): [$bl, $bc] = SmsBatches::batchLabel($b); ?>
        <tr>
            <td data-label="Tarih" class="nowrap"><?= dt_tr($b['created_at']) ?></td>
            <td data-label="Mesaj"><a href="<?= $base ?>/panel/sms/loglar/<?= (int) $b['id'] ?>" class="sms-row-link"><?= $h(SmsTemplates::readable((string) $b['title'])) ?></a>
                <?php if ($b['source'] === 'duyuru'): ?><small class="text-muted"><?= $h(SmsBatches::SOURCES[$b['source']] ?? '') ?></small><?php endif; ?></td>
            <td data-label="Kime"><?= $h($b['audience']) ?></td>
            <td data-label="Kanal"><?= $wa($b) ?></td>
            <td data-label="Gönderilen"><?= empty($b['finished_at']) ? '—' : (int) $b['sent'] . ' / ' . (int) $b['total'] ?></td>
            <td data-label="Durum"><span class="badge badge-<?= $bc ?>"><?= $bl ?></span></td>
            <td data-label="Gönderen"><?= $h($b['sender']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table bt-responsive-table">
        <thead><tr><th>Tarih</th><th>Alıcı</th><th>Kanal</th><th>Mesaj</th><th>Durum</th><th>Gönderen</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $l): [$sl, $sc] = SmsBatches::statusLabel($l); ?>
        <tr>
            <td data-label="Tarih" class="nowrap"><?= dt_tr($l['created_at']) ?></td>
            <td data-label="Alıcı"><span><?= trim((string) ($l['recipient'] ?? '')) !== '' ? $h($l['recipient']) . '<br>' : '' ?><span class="nowrap"><?= $h(Phone::display($l['phone'])) ?></span>
                <?= trim((string) ($l['student'] ?? '')) !== '' && $l['student'] !== $l['recipient'] ? '<br><small class="text-muted">Öğrenci: ' . $h($l['student']) . '</small>' : '' ?></span></td>
            <td data-label="Kanal"><?= $wa($l) ?></td>
            <td data-label="Mesaj" class="sms-cell"><?= $h($l['message']) ?></td>
            <td data-label="Durum"><span class="badge badge-<?= $sc ?>"><?= $sl ?></span></td>
            <td data-label="Gönderen"><?= $h($l['sender']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>

<?php if ($totalPages > 1): ?>
<nav class="sms-pager" aria-label="Sayfalar">
    <?php if ($page > 1): ?><a href="<?= $link(['sayfa' => (string) ($page - 1)]) ?>" class="btn btn-secondary btn-sm">← Yeni</a><?php endif; ?>
    <span class="text-sm text-muted">Sayfa <?= $page ?> / <?= $totalPages ?> · <?= number_format($total, 0, ',', '.') ?> kayıt</span>
    <?php if ($page < $totalPages): ?><a href="<?= $link(['sayfa' => (string) ($page + 1)]) ?>" class="btn btn-secondary btn-sm">Eski →</a><?php endif; ?>
</nav>
<?php endif; ?>
