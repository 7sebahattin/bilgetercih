<?php
$base = defined('APP_BASE') ? APP_BASE : '';
$activeTab = $burs_tab ?? 'index';
$isAdmin   = !empty($is_burs_admin);
?>
<?php // Sekmeler sol sidebar'da bulunur; burada yalnızca dönem rozeti ve uyarılar gösterilir. ?>
<?php
$bTermName     = (string) ($burs_term_name ?? '');
$bTermFiltered = !empty($burs_term_filtered);
$bTermMissing  = !empty($burs_term_missing);
// Aktif dönem seçiliyken rozet gösterilmez (sol alttaki dönem seçici zaten gösterir); yalnızca başka dönem seçiliyse uyarılır.
$bTermIsActive = !empty($burs_term_is_active);
$bUnassigned   = (int) ($burs_unassigned ?? 0);
$bTerms        = is_array($burs_terms ?? null) ? $burs_terms : [];
$bSuggest      = (int) ($burs_suggest_term_id ?? 0);
?>
<?php if ($bTermName !== '' && $bTermFiltered && !$bTermIsActive): ?>
<div class="no-print" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:-4px 0 14px;font-size:13px;color:var(--t-blue-fg)">
    <span style="background:var(--t-blue-bg);color:var(--t-blue-fg);border:1px solid var(--t-blue-bd);border-radius:999px;padding:3px 12px;font-weight:700">
        &#128197; Dönem: <?= htmlspecialchars($bTermName) ?>
    </span>
    <span style="color:#64748b">Şu an aktif dönemde değilsiniz; bursluluk kayıtları yalnızca seçili döneme aittir. Aktif döneme dönmek için sol alttaki dönem seçicisini kullanın.</span>
</div>
<?php endif; ?>

<?php if ($bTermMissing && $isAdmin): ?>
<div class="no-print" style="background:var(--t-amber-bg);border:1px solid var(--t-amber-bd);color:var(--t-amber-fg);border-radius:10px;padding:10px 14px;margin:0 0 14px;font-size:13px">
    &#9888;&#65039; Bursluluk kayıtlarına dönem filtresi henüz uygulanamıyor. <strong>Süper Admin &rarr; Migrasyon Merkezi</strong>'nden
    «Bursluluk Sonuç/Görüşme Kayıtları için Dönem Filtresi» ve «Dönem İzolasyonu» kartlarını çalıştırın; o zamana kadar tüm dönemlerin kayıtları birlikte görünür.
</div>
<?php endif; ?>

<?php if ($bUnassigned > 0 && $isAdmin && !empty($bTerms)): ?>
<form method="post" action="<?= $base ?>/panel/bursluluk/donemsiz-ata" class="no-print"
      onsubmit="return confirm('Dönemsiz <?= $bUnassigned ?> bursluluk kaydı seçilen döneme atanacak. Onaylıyor musunuz?');"
      style="background:var(--t-amber-bg);border:1px solid var(--t-amber-bd);color:var(--t-amber-fg);border-radius:10px;padding:10px 14px;margin:0 0 14px;font-size:13px;display:flex;flex-wrap:wrap;align-items:center;gap:10px">
    <?= CSRF::field() ?>
    <span>&#128204; <strong><?= $bUnassigned ?></strong> bursluluk kaydı henüz bir döneme bağlı değil; bu yüzden hiçbir dönemde listelenmiyor.</span>
    <select name="term_id" style="padding:5px 8px;border:1px solid var(--t-amber-bd);border-radius:6px;background:var(--card-bg)">
        <?php foreach ($bTerms as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === $bSuggest ? 'selected' : '' ?>><?= htmlspecialchars((string) $t['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" style="padding:5px 14px;border:0;border-radius:6px;background:#ea580c;color:#fff;font-weight:700;cursor:pointer">Bu Döneme Ata</button>
</form>
<?php endif; ?>
<script src="<?= $base ?>/assets/panel/js/bursluluk-print.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/bursluluk-print.js') ?>"></script>
