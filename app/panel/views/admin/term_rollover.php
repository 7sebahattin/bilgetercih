<?php /* Dönem Geçiş Sihirbazı (Yıl Sonu Devir) */ ?>
<?php
$e        = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$tid      = (int) $target['id'];
$srcId    = $source ? (int) $source['id'] : 0;
$copyable = array_values(array_filter($classPlan, static fn($r) => $r['copyable']));
$money    = static fn($v): string => number_format((float) $v, 2, ',', '.') . ' ₺';
$debtSum  = array_sum(array_column($students, 'debt'));
$debtCnt  = count(array_filter($students, static fn($s) => $s['debt'] > 0));
?>

<div class="d-flex justify-between align-center mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <div class="text-sm text-muted mb-1">
            <a href="<?= $base ?>/panel/admin/donemler" style="color:var(--text-muted)">Dönem Yönetimi</a>
            <span style="margin:0 .375rem">/</span> Dönem Geçiş Sihirbazı
        </div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">
            Dönem Geçişi → <?= $e($target['name']) ?>
        </h1>
        <div class="text-sm text-muted">
            Önceki dönemin şubelerini ve öğrencilerini bu döneme taşıyın. Kaynak dönem kayıtları silinmez; arşivde kalır.
        </div>
    </div>
</div>

<!-- Kaynak dönem + seçenekler (GET: önizlemeyi yeniler) -->
<form method="GET" action="<?= $base ?>/panel/admin/donem/<?= $tid ?>/devir" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:1;min-width:200px">
            <label class="form-label">Kaynak (önceki) dönem</label>
            <select name="kaynak" class="form-control">
                <?php foreach ($terms as $t): if ((int) $t['id'] === $tid) continue; ?>
                <option value="<?= (int) $t['id'] ?>" <?= $srcId === (int) $t['id'] ? 'selected' : '' ?>><?= $e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex:1;min-width:200px">
            <label class="form-label">Sınıf seviyesi</label>
            <select name="seviye" class="form-control">
                <option value="1" <?= $bump ? 'selected' : '' ?>>+1 yükselt (9→10, 10→11, 11→12, 12→Mezun)</option>
                <option value="0" <?= !$bump ? 'selected' : '' ?>>Aynı kalsın (yaz kampı / tekrar dönemi)</option>
            </select>
        </div>
        <div style="flex:1;min-width:200px">
            <label class="form-label">12. sınıf öğrencileri</label>
            <select name="mezun" class="form-control">
                <option value="mezun" <?= $policy === 'mezun' ? 'selected' : '' ?>>Mezun grubu olarak yeni döneme taşı</option>
                <option value="pasif" <?= $policy === 'pasif' ? 'selected' : '' ?>>Mezun işaretle ve pasife al (taşıma)</option>
            </select>
        </div>
        <div style="flex:1;min-width:200px">
            <label class="form-label">Eski dönem kaydı</label>
            <select name="kapat" class="form-control">
                <option value="1" <?= $closeOld ? 'selected' : '' ?>>Aktarılınca kapat (left_at)</option>
                <option value="0" <?= !$closeOld ? 'selected' : '' ?>>Açık bırak (dönem hâlâ sürüyor)</option>
            </select>
        </div>
        <div><button type="submit" class="btn btn-secondary">Önizlemeyi Yenile</button></div>
    </div>
</form>

<?php if (!$source): ?>
<div class="alert alert-warning mb-4">Kaynak dönem bulunamadı. Hedef dönemden önce başlayan bir dönem yok; kaynak dönemi yukarıdan seçin.</div>
<?php else: ?>

<!-- ADIM 1: Şubeler -->
<div class="card mb-4">
    <div class="card-header d-flex justify-between align-center" style="flex-wrap:wrap;gap:.5rem">
        <h2 class="card-title">1. Şubeleri Kopyala
            <span class="badge badge-secondary no-dot" style="margin-left:.5rem"><?= count($copyable) ?> / <?= count($classPlan) ?> kopyalanabilir</span>
        </h2>
        <div class="text-sm text-muted"><?= $e($source['name']) ?> → <?= $e($target['name']) ?></div>
    </div>
    <form method="POST" action="<?= $base ?>/panel/admin/donem/<?= $tid ?>/devir/subeler">
        <?= CSRF::field() ?>
        <input type="hidden" name="kaynak" value="<?= $srcId ?>">
        <input type="hidden" name="seviye" value="<?= $bump ? '1' : '0' ?>">
        <input type="hidden" name="mezun"  value="<?= $e($policy) ?>">
        <input type="hidden" name="kapat"  value="<?= $closeOld ? '1' : '0' ?>">
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th style="width:40px"><input type="checkbox" onclick="document.querySelectorAll('.cls-cb:not(:disabled)').forEach(c=>c.checked=this.checked)" checked></th>
                    <th>Kaynak şube</th><th>Yeni şube adı</th><th>Kontenjan</th><th>Durum</th>
                </tr></thead>
                <tbody>
                <?php if (!$classPlan): ?>
                    <tr><td colspan="5" style="text-align:center;color:var(--text-muted)">Kaynak dönemde şube bulunamadı.</td></tr>
                <?php endif; ?>
                <?php foreach ($classPlan as $r): ?>
                    <tr>
                        <td><input type="checkbox" class="cls-cb" name="class_ids[]" value="<?= (int) $r['id'] ?>"
                                   <?= $r['copyable'] ? 'checked' : 'disabled' ?>></td>
                        <td style="font-weight:600"><?= $e($r['name']) ?></td>
                        <td><?= $r['target_name'] !== null ? $e($r['target_name']) : '—' ?></td>
                        <td><?= (int) $r['capacity'] ?: '—' ?></td>
                        <td>
                            <?php if ($r['copyable']): ?>
                                <span class="badge badge-green no-dot">Kopyalanacak</span>
                            <?php else: ?>
                                <span class="badge badge-secondary no-dot"><?= $e($r['reason']) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex justify-end">
            <button type="submit" class="btn btn-primary" <?= $copyable ? '' : 'disabled' ?>
                    onclick="return confirm('Seçili şubeler <?= $e(addslashes($target['name'])) ?> dönemine kopyalansın mı?')">
                Seçili Şubeleri Kopyala
            </button>
        </div>
    </form>
</div>

<!-- ADIM 2: Öğrenciler -->
<div class="card mb-4">
    <div class="card-header d-flex justify-between align-center" style="flex-wrap:wrap;gap:.5rem">
        <h2 class="card-title">2. Öğrencileri Aktar
            <span class="badge badge-secondary no-dot" style="margin-left:.5rem"><?= count($students) ?> öğrenci</span>
            <?php if ($debtCnt > 0): ?>
            <span class="badge badge-amber no-dot" style="margin-left:.375rem"><?= $debtCnt ?> öğrencide devreden borç · <?= $money($debtSum) ?></span>
            <?php endif; ?>
        </h2>
        <div class="text-sm text-muted">Yalnızca kaynak dönemde kaydı olan, hedef dönemde olmayan aktif öğrenciler listelenir.</div>
    </div>
    <form method="POST" action="<?= $base ?>/panel/admin/donem/<?= $tid ?>/devir/ogrenciler">
        <?= CSRF::field() ?>
        <input type="hidden" name="kaynak" value="<?= $srcId ?>">
        <input type="hidden" name="seviye" value="<?= $bump ? '1' : '0' ?>">
        <input type="hidden" name="mezun"  value="<?= $e($policy) ?>">
        <input type="hidden" name="kapat"  value="<?= $closeOld ? '1' : '0' ?>">
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th style="width:40px"><input type="checkbox" onclick="document.querySelectorAll('.stu-cb').forEach(c=>c.checked=this.checked)" checked></th>
                    <th>Öğrenci</th><th>Şube</th><th>Yeni şube</th><th>Sınıf</th><th>Sonuç</th><th>Devreden borç</th>
                </tr></thead>
                <tbody>
                <?php if (!$students): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--text-muted)">Aktarılacak öğrenci bulunamadı (hepsi zaten aktarılmış olabilir).</td></tr>
                <?php endif; ?>
                <?php foreach ($students as $s): $d = $s['decision']; ?>
                    <tr>
                        <td><input type="checkbox" class="stu-cb" name="student_ids[]" value="<?= (int) $s['id'] ?>" checked></td>
                        <td style="font-weight:600"><?= $e($s['name']) ?>
                            <?php if ($s['student_number'] !== ''): ?><div class="text-xs text-muted"><?= $e($s['student_number']) ?></div><?php endif; ?>
                        </td>
                        <td><?= $s['class_name'] !== '' ? $e($s['class_name']) : '—' ?></td>
                        <td>
                            <?php if (!$d['carry']): ?>—
                            <?php elseif ($s['target_class_id']): ?><?= $e($s['target_name']) ?>
                            <?php else: ?><span class="text-muted">şubesiz</span><?php endif; ?>
                        </td>
                        <td><?= $e($s['school_grade'] ?? '—') ?> → <strong><?= $e($d['new_grade'] ?? '—') ?></strong></td>
                        <td>
                            <?php if ($d['deactivate']): ?>
                                <span class="badge badge-gray no-dot">Mezun · pasife alınır</span>
                            <?php elseif ($d['graduate']): ?>
                                <span class="badge badge-blue no-dot">Mezun grubu</span>
                            <?php else: ?>
                                <span class="badge badge-green no-dot">Aktarılır</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $s['debt'] > 0 ? '<span style="color:#b45309;font-weight:600">' . $money($s['debt']) . '</span>' : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex justify-between align-center" style="flex-wrap:wrap;gap:.5rem">
            <div class="text-sm text-muted">
                Önce 1. adımı tamamlayın; hedef şubesi bulunamayan öğrenciler şubesiz dönem kaydıyla aktarılır ve sonradan şubeye atanabilir.
                Devreden borçlar silinmez; yeni sözleşme ekranında uyarı olarak görünür.
            </div>
            <button type="submit" class="btn btn-primary" <?= $students ? '' : 'disabled' ?>
                    onclick="return confirm('Seçili öğrenciler <?= $e(addslashes($target['name'])) ?> dönemine aktarılsın mı? Bu işlem denetim günlüğüne yazılır.')">
                Seçili Öğrencileri Aktar
            </button>
        </div>
    </form>
</div>

<?php endif; ?>
