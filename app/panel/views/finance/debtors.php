<?php
/**
 * Borçlular (Finans v2, Aşama 5c) — seçili dönemde kalan borcu olan öğrenciler
 * Beklenen: $ready, $rows, $totals, $filters, $classes, $termName, $canSms, $smsText (5d: seçili velilere SMS)
 */
$canSms = !empty($canSms);
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => FinanceV2::money((float) $v);
$qs = http_build_query(array_filter([
    'gecikmis' => $filters['only_overdue'] ? '1' : null,
    'sube'     => $filters['class_id'] ?: null,
    'ara'      => $filters['search'] !== '' ? $filters['search'] : null,
]));
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Borçlular</h1>
        <div class="text-sm text-muted"><?= $termName ? '<strong>' . $h($termName) . '</strong> dönemi · ' : '' ?>kalan borcu olan öğrenciler</div>
    </div>
    <?php if ($ready && $rows && empty($limited) && Auth::can('finance_export')): ?>
    <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/finans/borclular?<?= $h($qs . ($qs ? '&' : '') . 'excel=1') ?>">Excel</a>
    <?php endif; ?>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">Borçlular listesi, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı yeniden çalıştırıldıktan sonra açılır.</div>
<?php else: ?>

<div class="kasa-sum mb-4">
    <div class="card"><span>Borçlu öğrenci</span><b><?= (int) $totals['count'] ?></b></div>
    <div class="card"><span>Toplam kalan</span><b><?= $h($money($totals['remaining'])) ?></b></div>
    <div class="card warn"><span>Geciken (<?= (int) $totals['overdue_count'] ?> öğrenci)</span><b><?= $h($money($totals['overdue'])) ?></b></div>
</div>

<form method="GET" action="<?= $base ?>/panel/finans/borclular" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:2;min-width:160px">
            <label class="form-label" for="dbAra">Ara</label>
            <input type="text" id="dbAra" name="ara" value="<?= $h($filters['search']) ?>" class="form-control" placeholder="Ad, soyad, telefon">
        </div>
        <div style="flex:1;min-width:140px">
            <label class="form-label" for="dbSube">Şube</label>
            <select id="dbSube" name="sube" class="form-control">
                <option value="0">Tüm şubeler</option>
                <?php foreach ($classes as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (int) $filters['class_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= $h($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <label class="d-flex align-center" style="gap:.4rem;cursor:pointer;padding-bottom:.55rem">
            <input type="checkbox" name="gecikmis" value="1" <?= $filters['only_overdue'] ? 'checked' : '' ?>> Yalnız gecikenler
        </label>
        <div>
            <button type="submit" class="btn btn-primary">Filtrele</button>
            <a href="<?= $base ?>/panel/finans/borclular" class="btn btn-secondary">Temizle</a>
        </div>
    </div>
</form>

<div class="card">
    <?php if ($canSms && $rows): ?>
    <div class="debt-sms-bar card-body" style="padding-bottom:0">
        <button type="button" class="btn btn-primary btn-sm" id="debtSmsBtn" data-fin-sms-open data-pick=".debt-pick" disabled>Seçili velilere SMS</button>
        <span class="text-sm text-muted"><span id="debtPickCount">0</span> öğrenci seçili · önce alıcı sayısı ve örnek mesaj gösterilir</span>
    </div>
    <?php endif; ?>
    <?php if (!$rows): ?>
    <div class="card-body text-muted">Bu filtrelere uyan borçlu öğrenci yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr>
                <?php if ($canSms): ?><th style="width:36px"><input type="checkbox" id="debtPickAll" class="debt-pick-all" aria-label="Tümünü seç" value="" style="width:18px;height:18px"></th><?php endif; ?>
                <th>Öğrenci</th><th>Şube</th><th class="text-right">Ücret</th><th class="text-right">Ödenen</th>
                <th class="text-right">Kalan</th><th class="text-right">Geciken</th><th>Gecikme</th><th>Son ödeme</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $late = (float) $r['overdue'] > 0.004; ?>
            <tr>
                <?php if ($canSms): ?><td data-label="Seç"><input type="checkbox" class="debt-pick" value="<?= (int) $r['contract_id'] ?>" aria-label="<?= $h($r['student_name']) ?> seç"></td><?php endif; ?>
                <td data-label="Öğrenci"><a class="fw-600" href="<?= $base ?>/panel/ogrenci/<?= (int) $r['student_id'] ?>/finans"><?= $h($r['student_name']) ?></a>
                    <?php if (!empty($r['phone'])): ?><div class="text-sm text-muted"><?= $h(Phone::display($r['phone'])) ?></div><?php endif; ?></td>
                <td data-label="Şube"><?= $h($r['class_name'] ?? '—') ?></td>
                <td data-label="Ücret" class="text-right"><?= $h($money($r['agreed'])) ?></td>
                <td data-label="Ödenen" class="text-right"><?= $h($money($r['paid'])) ?></td>
                <td data-label="Kalan" class="text-right fw-600"><?= $h($money($r['remaining'])) ?></td>
                <td data-label="Geciken" class="text-right<?= $late ? ' kasa-out fw-600' : '' ?>"><?= $late ? $h($money($r['overdue'])) : '—' ?></td>
                <td data-label="Gecikme"><?= $late ? '<span class="badge badge-red no-dot">' . (int) $r['overdue_days'] . ' gün</span>' : '' ?></td>
                <td data-label="Son ödeme"><?= $r['last_payment'] ? $h(date('d.m.Y', strtotime((string) $r['last_payment']))) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($ready && $canSms && $rows): ?>
<?php include APP_ROOT . '/app/panel/views/finance/_sms_modal.php'; ?>
<script src="<?= $base ?>/assets/panel/js/finance-sms.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-sms.js') ?>" defer></script>
<?php endif; ?>
