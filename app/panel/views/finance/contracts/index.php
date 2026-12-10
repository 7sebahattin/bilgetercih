<?php /* Sözleşme Listesi */ ?>

<!-- Başlık -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Sözleşmeler</h1>
        <div class="text-sm text-muted"><?= $total ?> kayıt</div>
    </div>
</div>

<!-- Özet Kartlar -->
<div class="stats-grid stats-grid-3" style="margin-bottom:1rem">
    <div class="stat-card blue">
        <div class="stat-card-label">Toplam Sözleşme</div>
        <div class="stat-card-value">₺<?= number_format($summary['toplam'] ?? 0, 0, ',', '.') ?></div>
        <div class="stat-card-sub">Tüm zamanlar</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Aktif Sözleşme Tutarı</div>
        <div class="stat-card-value">₺<?= number_format($summary['aktif'] ?? 0, 0, ',', '.') ?></div>
        <div class="stat-card-sub"><?= (int)($summary['aktif_adet'] ?? 0) ?> sözleşme</div>
    </div>
    <a href="<?= $base ?>/panel/ogrenciler" class="stat-card purple"
       style="text-decoration:none;cursor:pointer;transition:opacity .15s"
       onmouseover="this.style.opacity='.85'" onmouseout="this.style.opacity='1'">
        <div class="stat-card-label">Yeni Sözleşme</div>
        <div class="stat-card-value" style="font-size:1.1rem;display:flex;align-items:center;gap:.5rem">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
                <line x1="12" y1="11" x2="12" y2="17"/>
                <line x1="9" y1="14" x2="15" y2="14"/>
            </svg>
            Oluştur
        </div>
        <div class="stat-card-sub">Öğrenci seçerek devam edin →</div>
    </a>
</div>

<!-- Filtre -->
<form method="GET" action="<?= $base ?>/panel/sozlesmeler" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:2;min-width:180px">
            <label class="form-label">Öğrenci Ara</label>
            <input type="text" name="ara" value="<?= htmlspecialchars($search) ?>"
                   class="form-control" placeholder="Ad soyad, öğrenci no...">
        </div>
        <div style="flex:1;min-width:120px">
            <label class="form-label">Durum</label>
            <select name="durum" class="form-control">
                <option value="active"    <?= $status === 'active'    ? 'selected' : '' ?>>Aktif</option>
                <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Tamamlandı</option>
                <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>İptal</option>
                <option value="all"       <?= $status === 'all'       ? 'selected' : '' ?>>Tümü</option>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filtrele</button>
            <a href="<?= $base ?>/panel/sozlesmeler" class="btn btn-secondary">Temizle</a>
        </div>
    </div>
</form>

<!-- Tablo -->
<div class="card">
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Öğrenci</th>
                    <th>Sınıf</th>
                    <th>Toplam</th>
                    <th>İndirim</th>
                    <th>Net</th>
                    <th>Ödenen</th>
                    <th>Taksit</th>
                    <th>Durum</th>
                    <th style="width:60px"></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($contracts)): ?>
                <tr><td colspan="10" class="td-empty">
                    <div class="empty-state">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        <h3>Sözleşme bulunamadı</h3>
                    </div>
                </td></tr>
            <?php else: ?>
            <?php
            $statusMap = [
                'active'    => ['Aktif','green'],
                'completed' => ['Tamamlandı','blue'],
                'cancelled' => ['İptal','gray'],
            ];
            foreach ($contracts as $c):
                [$sl, $sc] = $statusMap[$c['status']] ?? ['—','gray'];
                $paid    = (float) ($c['total_paid'] ?? 0);
                $pct     = $c['net_amount'] > 0 ? round($paid / $c['net_amount'] * 100) : 0;
                $pctColor = $pct >= 100 ? 'green' : ($pct >= 50 ? 'amber' : 'red');
            ?>
                <tr>
                    <td class="text-muted text-sm" data-label="#"><?= $c['id'] ?></td>
                    <td data-label="Öğrenci">
                        <div>
                            <div class="fw-600">
                                <a href="<?= $base ?>/panel/ogrenci/<?= $c['student_id'] ?>" style="color:inherit">
                                    <?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name']) ?>
                                </a>
                            </div>
                            <?php if ($c['student_number']): ?>
                            <div class="text-xs text-muted"><?= htmlspecialchars($c['student_number']) ?></div>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="text-muted text-sm" data-label="Sınıf"><?= $c['class_name'] ? htmlspecialchars($c['class_name']) : '—' ?></td>
                    <td class="text-sm" data-label="Toplam">₺<?= number_format($c['total_amount'], 0, ',', '.') ?></td>
                    <td class="text-sm <?= $c['discount_amount'] > 0 ? 'text-danger' : 'text-muted' ?>" data-label="İndirim">
                        <?= $c['discount_amount'] > 0 ? '-₺' . number_format($c['discount_amount'], 0, ',', '.') : '—' ?>
                    </td>
                    <td class="fw-700" data-label="Net">₺<?= number_format($c['net_amount'], 0, ',', '.') ?></td>
                    <td data-label="Ödenen">
                        <div class="d-flex align-center" style="gap:.375rem">
                            <div class="progress" style="width:50px">
                                <div class="progress-bar <?= $pctColor ?>" style="width:<?= $pct ?>%"></div>
                            </div>
                            <span class="text-xs text-muted">%<?= $pct ?></span>
                        </div>
                    </td>
                    <td class="text-muted text-sm text-center" data-label="Taksit"><?= $c['installment_count'] ?></td>
                    <td data-label="Durum"><span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span></td>
                    <td class="td-actions" data-label="İşlem">
                        <a href="<?= $base ?>/panel/sozlesme/<?= $c['id'] ?>" class="btn btn-secondary btn-sm">Detay</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Sayfalama -->
    <?php if ($totalPages > 1): ?>
    <div class="card-footer d-flex align-center justify-between">
        <div class="text-sm text-muted">Sayfa <?= $page ?> / <?= $totalPages ?></div>
        <div class="d-flex" style="gap:.375rem">
            <?php for ($p = max(1,$page-2); $p <= min($totalPages,$page+2); $p++): ?>
            <a href="<?= $base ?>/panel/sozlesmeler?sayfa=<?= $p ?>&ara=<?= urlencode($search) ?>&durum=<?= $status ?>"
               class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
