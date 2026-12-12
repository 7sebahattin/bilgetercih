<?php
/** Migrasyon kartı (bekleyen / uygulanan listelerinde ortak). Beklenen değişkenler: $card, $e, $base */
$isApplied = !empty($card['applied']);
?>
<div class="card" id="<?= $e($card['key']) ?>" style="display:flex;flex-direction:column;border-left:4px solid <?= $isApplied ? 'var(--success)' : 'var(--warning)' ?>">
            <div class="card-header">
                <div>
                    <div class="text-xs text-muted mb-1"><code><?= $e($card['key']) ?></code></div>
                    <h2 class="card-title"><?= $e($card['title']) ?></h2>
                </div>
                <span class="badge badge-<?= $isApplied ? 'green' : 'amber' ?>">
                    <?= $isApplied ? 'Uygulandı' : 'Bekliyor' ?>
                </span>
            </div>

            <div class="card-body" style="flex:1;display:flex;flex-direction:column;gap:.75rem">
                <p class="text-sm text-muted" style="margin:0">
                    <?= $e($card['description']) ?>
                </p>

                <div style="padding:.65rem .8rem;border-radius:var(--r-sm);background:var(--content-bg);border:1px solid var(--border);font-size:.82rem">
                    <div class="text-xs fw-600 text-muted mb-1">Canlı INFORMATION_SCHEMA Durumu</div>
                    <div class="<?= $isApplied ? 'text-success' : 'text-warning' ?> fw-600">
                        <?= $e($card['detail']) ?>
                    </div>
                </div>

                <?php if (!empty($card['finance_wipe'])):
                    $fw = $card['finance_wipe'];
                    $fwTotal = array_sum($fw['counts']); ?>
                <details style="padding:.65rem .8rem;border-radius:var(--r-sm);border:1px solid var(--border);font-size:.82rem">
                    <summary class="fw-600" style="cursor:pointer">Eski finans test kayıtlarını boşalt (isteğe bağlı)</summary>
                    <p class="text-sm text-muted" style="margin:.5rem 0">
                        Temiz başlangıç için eski sözleşme, taksit ve ödeme kayıtlarını siler. Gider, maaş, ödeme yöntemi,
                        kasa/banka tanımları ve yüklenen sözleşme dosyaları silinmez. Bu işlem geri alınamaz; yalnızca yedekten dönülebilir.
                    </p>
                    <ul class="text-sm" style="margin:.25rem 0 .6rem 1.1rem">
                        <?php foreach ($fw['counts'] as $t => $n): ?>
                        <li><?= $e($fw['labels'][$t] ?? $t) ?>: <strong><?= (int) $n ?></strong> kayıt</li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($fwTotal === 0): ?>
                        <div class="text-success fw-600">Boşaltılacak kayıt yok.</div>
                    <?php elseif (empty($fw['backup_at'])): ?>
                        <div class="alert alert-warning" style="margin:0">
                            Önce <a href="<?= $e($base) ?>/panel/super-admin/yedek">Yedek</a> ekranından ana veritabanı yedeğini indirin.
                            Son 24 saatte indirilmiş bir yedek olmadan bu düğme çalışmaz.
                        </div>
                    <?php else: ?>
                        <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/migrasyon/finans-temizle"
                              style="display:flex;flex-direction:column;gap:.5rem"
                              onsubmit="return confirm('<?= (int) $fwTotal ?> eski finans kaydı kalıcı olarak silinecek. Emin misiniz?')">
                            <?= CSRF::field() ?>
                            <span class="text-xs text-muted">Son yedek: <?= $e(date('d.m.Y H:i', strtotime((string) $fw['backup_at']))) ?></span>
                            <label class="text-sm" style="display:flex;gap:.4rem;align-items:flex-start">
                                <input type="checkbox" name="confirm_backup" value="1" required>
                                Yedeği indirdim, eski finans kayıtlarının silinmesini onaylıyorum.
                            </label>
                            <input type="text" name="confirm_text" class="form-control" placeholder="Onay için BOŞALT yazın" required autocomplete="off" style="max-width:240px">
                            <div><button type="submit" class="btn btn-danger btn-sm">Eski finans kayıtlarını boşalt</button></div>
                        </form>
                    <?php endif; ?>
                </details>
                <?php endif; ?>
            </div>

            <div class="card-footer d-flex justify-between align-center" style="flex-wrap:wrap;gap:.5rem">
                <span class="text-xs text-muted">Idempotent (tekrar çalıştırılabilir)</span>
                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/migrasyon/calistir" class="sa-inline-form"
                      onsubmit="return confirm('<?= $e($card['title']) ?> (<?= $e($card['key']) ?>) migrasyon kartını çalıştırmak istediğinize emin misiniz?')">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="card" value="<?= $e($card['key']) ?>">
                    <button type="submit" class="btn <?= $isApplied ? 'btn-secondary' : 'btn-primary' ?> btn-sm">
                        <?= $isApplied ? 'Tekrar Doğrula / Uygula' : 'Uygula' ?>
                    </button>
                </form>
            </div>
        </div>
