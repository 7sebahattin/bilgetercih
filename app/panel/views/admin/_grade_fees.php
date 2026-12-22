<?php
/**
 * Öğrenci Tanımları → Okul Sınıfı ve Ücretler (v116).
 * Beklenen: $gradeReady, $gradeRows, $canSeeFees, $canEditFees, $base, $h
 */
$tl = static fn($v): string => $v === null || $v === '' ? '' : number_format((int) $v, 2, ',', '.');
?>
<div class="card card-head-color head-violet" style="margin-bottom:1rem">
    <div class="card-header">
        <div>
            <h2 class="card-title">Okul Sınıfı ve Ücretler</h2>
            <div style="font-size:.75rem;opacity:.85;margin-top:.15rem">Okul Bilgileri &middot; Finans › Ücret penceresi bu değerlerle açılır</div>
        </div>
    </div>
    <div class="card-body">
    <?php if (!$gradeReady): ?>
        <p class="text-sm text-muted" style="margin:0">
            Okul sınıflarını ve ücretleri tanımlamak için Süper Admin › Migrasyon Merkezi'nde
            «Okul Sınıfı ve Ücret Tanımları» kartı çalıştırılmalı.
        </p>
    <?php else: ?>
        <p class="text-sm text-muted" style="margin:0 0 .75rem">
            Yaz Kursu ve Yayın Ücreti sabittir; öğrenci kartında toplam ücret değiştirilince fark Kış Kursu'na yansır.
            Buradaki değişiklik daha önce girilmiş ücretleri değiştirmez.
        </p>
        <form method="POST" action="<?= $base ?>/panel/admin/ogrenci-tanimlari/siniflar">
            <?= CSRF::field() ?>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead>
                        <tr>
                            <th>Okul Sınıfı</th>
                            <?php if ($canSeeFees): ?>
                            <th>Yaz Kursu (₺)</th><th>Kış Kursu (₺)</th><th>Yayın Ücreti (₺)</th><th class="text-right">Toplam</th>
                            <?php endif; ?>
                            <th>Aktif</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($gradeRows as $g):
                        $gid     = (int) $g['id'];
                        $builtin = GradeFees::isBuiltin((string) $g['name']);
                        $total   = (int) $g['ucret_yaz'] + (int) $g['ucret_kis'] + (int) $g['ucret_yayin'];
                    ?>
                        <tr data-grade-row>
                            <td data-label="Okul Sınıfı" class="fw-600">
                                <?php if ($builtin): ?>
                                    <?= $h($g['name']) ?>
                                <?php else: ?>
                                    <input type="text" name="sinif[<?= $gid ?>][ad]" class="form-control form-control-sm" maxlength="30"
                                           value="<?= $h($g['name']) ?>" aria-label="Sınıf adı" style="min-width:8rem">
                                <?php endif; ?>
                            </td>
                            <?php if ($canSeeFees): ?>
                                <?php foreach (['yaz' => 'Yaz Kursu', 'kis' => 'Kış Kursu', 'yayin' => 'Yayın Ücreti'] as $key => $label): ?>
                                <td data-label="<?= $label ?>">
                                    <input type="text" inputmode="decimal" data-money="lira" data-grade-fee
                                           name="sinif[<?= $gid ?>][<?= $key ?>]" class="form-control form-control-sm" style="min-width:7rem"
                                           value="<?= $h($tl($g['ucret_' . $key])) ?>" aria-label="<?= $h($g['name'] . ' ' . $label) ?>"
                                           autocomplete="off"<?= $canEditFees ? '' : ' disabled' ?>>
                                </td>
                                <?php endforeach; ?>
                                <td data-label="Toplam" class="text-right fw-600 nowrap" data-grade-total><?= $total > 0 ? $h(FinanceV2::money($total)) : '—' ?></td>
                            <?php endif; ?>
                            <td data-label="Aktif">
                                <input type="checkbox" name="sinif[<?= $gid ?>][aktif]" value="1" aria-label="<?= $h($g['name']) ?> aktif"
                                       <?= (int) $g['is_active'] === 1 ? 'checked' : '' ?>>
                            </td>
                            <td style="text-align:right">
                                <?php if (!$builtin && Auth::can('students_delete')): ?>
                                <button type="submit" form="gradeDel<?= $gid ?>" class="btn btn-xs btn-danger">Sil</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="margin-top:.75rem;text-align:right">
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
        <?php foreach ($gradeRows as $g): if (GradeFees::isBuiltin((string) $g['name']) || !Auth::can('students_delete')) continue; ?>
        <form method="POST" id="gradeDel<?= (int) $g['id'] ?>" action="<?= $base ?>/panel/admin/ogrenci-tanimlari/<?= (int) $g['id'] ?>/sil"
              onsubmit="return confirm('Bu sınıf tanımını silmek istediğinize emin misiniz? Kayıtlı öğrencilerdeki sınıf bilgisi korunur.')">
            <?= CSRF::field() ?>
        </form>
        <?php endforeach; ?>

        <form method="POST" action="<?= $base ?>/panel/admin/ogrenci-tanimlari/sinif-ekle"
              style="display:flex;gap:.45rem;margin-top:1rem;max-width:420px">
            <?= CSRF::field() ?>
            <input type="text" name="grade_name" class="form-control form-control-sm" maxlength="30" required
                   placeholder="Yeni sınıf: 4. Sınıf, Hazırlık..." style="flex:1;min-width:0">
            <button type="submit" class="btn btn-secondary btn-sm" style="flex-shrink:0">+ Sınıf ekle</button>
        </form>
        <script>
        /* Satır toplamı yazarken güncellenir */
        document.querySelectorAll('[data-grade-row]').forEach(function (tr) {
            var out = tr.querySelector('[data-grade-total]');
            if (!out) return;
            tr.addEventListener('input', function (e) {
                if (!e.target.hasAttribute('data-grade-fee') || !window.btMoney) return;
                var sum = 0;
                tr.querySelectorAll('[data-grade-fee]').forEach(function (i) { sum += window.btMoney.parse(i.value); });
                out.textContent = sum > 0 ? window.btMoney.format(sum, 0) + ' ₺' : '—';
            });
        });
        </script>
    <?php endif; ?>
    </div>
</div>
