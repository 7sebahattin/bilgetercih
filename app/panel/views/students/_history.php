<?php
/**
 * Öğrenci kartı → İşlem Geçmişi (v37). $history: StudentHistory::entries() çıktısı.
 * Düzenlemeler alan bazında «eski → yeni», finans işlemleri tutar/gerekçe ile; en yeni üstte.
 */
$history = $history ?? [];
$hFilter = [
    'all'     => 'Tümü',
    'student' => 'Öğrenci bilgileri',
    'finance' => 'Finans',
];
?>
<div class="card card-head-color head-navy sh-card">
    <div class="card-header">
        <h2 class="card-title">İşlem Geçmişi</h2>
        <div class="sh-filter" role="group" aria-label="Süzgeç">
            <?php foreach ($hFilter as $fk => $fl): ?>
            <button type="button" class="sh-chip<?= $fk === 'all' ? ' active' : '' ?>" data-sh-filter="<?= $fk ?>"><?= htmlspecialchars($fl) ?></button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (!$history): ?>
        <div class="empty-state"><p>Bu öğrenci için henüz kayıtlı işlem yok. Bundan sonraki düzenlemeler ve finans işlemleri burada görünür.</p></div>
    <?php else: ?>
    <ol class="sh-list" id="shList">
        <?php foreach ($history as $h):
            $kind = str_starts_with($h['action'], 'FINANCE_') ? 'finance' : 'student';
        ?>
        <li class="sh-item sh-<?= htmlspecialchars($h['tone']) ?>" data-sh-kind="<?= $kind ?>">
            <span class="sh-dot" aria-hidden="true"></span>
            <div class="sh-main">
                <div class="sh-head">
                    <strong class="sh-title"><?= htmlspecialchars($h['label']) ?></strong>
                    <span class="sh-meta"><?= htmlspecialchars($h['at']) ?> · <?= htmlspecialchars($h['user']) ?><?= $h['role'] !== '' ? ' (' . htmlspecialchars($h['role']) . ')' : '' ?></span>
                </div>
                <?php if ($h['lines']): ?>
                <ul class="sh-lines">
                    <?php foreach ($h['lines'] as $ln): ?>
                    <li><?= htmlspecialchars($ln) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>
    <div class="sh-empty-filter text-muted" id="shEmpty" hidden>Bu süzgeçte kayıt yok.</div>
    <?php if (count($history) >= 300): ?>
    <div class="card-footer text-sm text-muted">Son 300 işlem gösteriliyor.</div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<script>
(function () {
    var chips = document.querySelectorAll('[data-sh-filter]');
    var items = document.querySelectorAll('#shList .sh-item');
    var empty = document.getElementById('shEmpty');
    chips.forEach(function (c) {
        c.addEventListener('click', function () {
            var f = c.getAttribute('data-sh-filter'), shown = 0;
            chips.forEach(function (x) { x.classList.toggle('active', x === c); });
            items.forEach(function (it) {
                var ok = f === 'all' || it.getAttribute('data-sh-kind') === f;
                it.hidden = !ok;
                if (ok) shown++;
            });
            if (empty) empty.hidden = shown > 0;
        });
    });
})();
</script>
