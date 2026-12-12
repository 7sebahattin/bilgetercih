<?php
/**
 * Öğrenci kartı → Sözleşme sekmesi (Finans v2, Aşama 5a)
 * Sözleşme metni sonraki aşamada eklenecek; şimdilik imzalı sözleşme (PDF/fotoğraf) yükleme ve listeleme.
 * Beklenen: $fin, $student, $base
 */
$h   = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$sid = (int) $student['id'];
$can = $fin['can'];
$sizeText = static function (int $b): string {
    return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
};
?>

<div class="card card-head-color head-burgundy fin-doc-card">
    <div class="card-header">
        <h2 class="card-title">Sözleşme<?= $fin['termName'] ? ' · ' . $h($fin['termName']) : '' ?></h2>
    </div>
    <div class="card-body">
        <div class="fin-placeholder">Sözleşme metni daha sonra eklenecek.</div>
    </div>
</div>

<div class="card card-head-color head-navy fin-doc-card">
    <div class="card-header">
        <h2 class="card-title">İmzalı sözleşmeler</h2>
    </div>
    <div class="card-body">
        <?php if ($can['create']): ?>
        <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/sozlesme/yukle" enctype="multipart/form-data" class="fin-price-row" style="margin-bottom:1rem">
            <?= CSRF::field() ?>
            <input type="hidden" name="MAX_FILE_SIZE" value="<?= FinanceV2::DOC_MAX_BYTES ?>">
            <input type="file" name="document" class="form-control" accept="application/pdf,image/jpeg,image/png,image/webp" required style="max-width:340px">
            <button type="submit" class="btn btn-primary">İmzalı sözleşmeyi yükle</button>
        </form>
        <p class="form-hint" style="margin-top:-.5rem">PDF, JPG, PNG veya WEBP; en çok 10 MB. Bir dönem için birden çok dosya yüklenebilir.</p>
        <?php endif; ?>

        <?php if (empty($fin['documents'])): ?>
            <p class="text-muted" style="margin:0">Henüz yüklenmiş imzalı sözleşme yok.</p>
        <?php else: ?>
        <ul class="fin-doc-list">
            <?php foreach ($fin['documents'] as $d): ?>
            <li>
                <div style="min-width:0">
                    <a href="<?= $base ?>/panel/ogrenci/<?= $sid ?>/sozlesme/dosya/<?= (int) $d['id'] ?>" target="_blank" rel="noopener" class="fw-600">
                        <?= $h($d['original_name'] ?: 'Sözleşme') ?>
                    </a>
                    <div class="text-xs text-muted">
                        <?= $h($d['term_name'] ?? 'Dönem yok') ?>
                        · <?= $h(date('d.m.Y H:i', strtotime((string) $d['uploaded_at']))) ?>
                        · <?= $h(trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: '—') ?>
                        · <?= $h($sizeText((int) $d['size_bytes'])) ?>
                    </div>
                </div>
                <?php if ($can['update']): ?>
                <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/sozlesme/dosya/<?= (int) $d['id'] ?>/kaldir"
                      onsubmit="return confirm('Bu dosya listeden kaldırılsın mı? (Arşivde saklanır.)')">
                    <?= CSRF::field() ?>
                    <button type="submit" class="btn btn-secondary btn-sm">Kaldır</button>
                </form>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
