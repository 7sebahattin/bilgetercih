<?php /* Sınavlar Listesi */ ?>
<?php
$typeLabels = ['YKS'=>'YKS','LGS'=>'LGS','Arasınıf'=>'Arasınıf','Deneme'=>'Deneme','Kazanim'=>'Kazanım'];
$typeColors = ['YKS'=>'purple','LGS'=>'blue','Arasınıf'=>'green','Deneme'=>'amber','Kazanim'=>'teal'];
?>

<!-- Sayfa Tab Navigasyonu -->
<div class="d-flex justify-center mb-4" style="gap:0">
    <a href="<?= $base ?>/panel/sinavlar"
       style="padding:.55rem 2rem;font-weight:600;font-size:.9rem;border:2px solid #9f1239;border-right:1px solid #9f1239;border-radius:8px 0 0 8px;background:#9f1239;color:#fff;text-decoration:none">
        Sınavlar
    </a>
    <a href="<?= $base ?>/panel/sinav-odemeleri"
       style="padding:.55rem 2rem;font-weight:600;font-size:.9rem;border:2px solid #9f1239;border-left:1px solid #9f1239;border-radius:0 8px 8px 0;background:#fff;color:#9f1239;text-decoration:none">
        Sınav Başvuru Takibi
    </a>
</div>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Sınavlar</h1>
        <div class="text-sm text-muted"><?= $total ?> sınav kayıtlı</div>
    </div>
    <?php if ($canCreate): ?>
    <a href="<?= $base ?>/panel/sinav/yeni" class="btn btn-primary btn-sm">+ Yeni Sınav</a>
    <?php endif; ?>
</div>

<!-- Filtreler -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/sinavlar" class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="flex:1;min-width:180px;margin:0">
                <label class="form-label" style="font-size:.75rem">Ara</label>
                <input type="text" name="ara" class="form-control" placeholder="Sınav adı..."
                       value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="form-group" style="min-width:130px;margin:0">
                <label class="form-label" style="font-size:.75rem">Tür</label>
                <select name="tur" class="form-control">
                    <option value="">Tüm Türler</option>
                    <?php foreach ($typeLabels as $tv => $tl): ?>
                    <option value="<?= $tv ?>" <?= $examType === $tv ? 'selected' : '' ?>><?= $tl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="min-width:120px;margin:0">
                <label class="form-label" style="font-size:.75rem">Durum</label>
                <select name="durum" class="form-control">
                    <option value="">Tümü</option>
                    <option value="yayinda" <?= $status==='yayinda' ? 'selected' : '' ?>>Gizlenmemiş</option>
                    <option value="taslak"  <?= $status==='taslak'  ? 'selected' : '' ?>>Gizlenmiş</option>
                </select>
            </div>
            <div style="margin:0;display:flex;gap:.375rem">
                <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
                <?php if ($search || $examType || $status): ?>
                <a href="<?= $base ?>/panel/sinavlar" class="btn btn-secondary btn-sm">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if (empty($exams)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M9 11l3 3L22 4"/>
            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
        </svg>
        <h3>Sınav bulunamadı</h3>
        <?php if ($canCreate): ?>
        <p>İlk sınavı eklemek için <a href="<?= $base ?>/panel/sinav/yeni">buraya tıklayın</a>.</p>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Sınav Adı</th>
                    <th>Tür</th>
                    <th>Tarih</th>
                    <th>Başvuru</th>
                    <th>Sonuç</th>
                    <th>Durum</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php
            $nowTs = time();
            foreach ($exams as $e):
                $tc = $typeColors[$e['exam_type']] ?? 'gray';
                $eRegOpen  = $e['registration_open_at']  ? strtotime($e['registration_open_at'])  : 0;
                $eRegClose = $e['registration_close_at'] ? strtotime($e['registration_close_at']) : PHP_INT_MAX;
                if (!$e['is_published']) {
                    $eDurum = ['Gizlendi',         'gray'];
                } elseif ($eRegOpen > 0 && $nowTs < $eRegOpen) {
                    $eDurum = ['Tarih Bekleniyor', 'amber'];
                } elseif ($nowTs <= $eRegClose) {
                    $eDurum = ['Aktif',            'green'];
                } else {
                    $eDurum = ['Kayıt Kapandı',   'red'];
                }
            ?>
                <tr>
                    <td>
                        <a href="<?= $base ?>/panel/sinav/<?= $e['id'] ?>" style="font-weight:600;color:inherit">
                            <?= htmlspecialchars($e['title']) ?>
                        </a>
                        <?php if (!empty($e['fields'])): ?>
                        <div class="text-xs text-muted" style="margin-top:2px">
                            <?= count($e['fields'] ?? []) ?> alan
                        </div>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-<?= $tc ?> no-dot"><?= htmlspecialchars($typeLabels[$e['exam_type']] ?? $e['exam_type']) ?></span></td>
                    <td class="text-sm text-muted nowrap">
                        <?= date('d.m.Y', strtotime($e['date_start'])) ?>
                        <?php if ($e['date_end']): ?>
                        <span class="text-xs">— <?= date('d.m.Y', strtotime($e['date_end'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($e['application_count'] > 0): ?>
                        <a href="<?= $base ?>/panel/sinav/<?= $e['id'] ?>/basvurular" style="font-weight:600">
                            <?= $e['application_count'] ?>
                        </a>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($e['result_count'] > 0): ?>
                        <a href="<?= $base ?>/panel/sinav/<?= $e['id'] ?>/sonuclar" style="font-weight:600">
                            <?= $e['result_count'] ?>
                        </a>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= $eDurum[1] ?> no-dot"><?= $eDurum[0] ?></span>
                    </td>
                    <td>
                        <div class="d-flex" style="gap:.25rem">
                            <a href="<?= $base ?>/panel/sinav/<?= $e['id'] ?>" class="btn btn-secondary btn-sm">Detay</a>
                            <?php if ($canUpdate): ?>
                            <a href="<?= $base ?>/panel/sinav/<?= $e['id'] ?>/duzenle" class="btn btn-secondary btn-sm">Düzenle</a>
                            <?php endif; ?>
                            <?php if ($canDelete && $e['result_count'] == 0): ?>
                            <form method="POST" action="<?= $base ?>/panel/sinav/<?= $e['id'] ?>/sil" style="display:inline"
                                  onsubmit="return confirm('<?= htmlspecialchars($e['title']) ?> sınavını silmek istediğinize emin misiniz?')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:#dc2626;border:1px solid #fecaca" title="Sil">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sayfalama -->
<?php if ($totalPages > 1): ?>
<div class="d-flex justify-between align-center mt-4">
    <span class="text-sm text-muted">Toplam <?= $total ?> kayıt</span>
    <div class="d-flex" style="gap:.375rem">
        <?php
        $qs    = array_filter(['ara'=>$search,'tur'=>$examType,'durum'=>$status]);
        $qBase = $qs ? '?'.http_build_query($qs).'&sayfa=' : '?sayfa=';
        ?>
        <?php if ($page > 1): ?>
        <a href="<?= $qBase.($page-1) ?>" class="btn btn-secondary btn-sm">‹</a>
        <?php endif; ?>
        <?php for ($i = max(1,$page-2); $i <= min($totalPages,$page+2); $i++): ?>
        <a href="<?= $qBase.$i ?>" class="btn btn-sm <?= $i===$page?'btn-primary':'btn-secondary' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
        <a href="<?= $qBase.($page+1) ?>" class="btn btn-secondary btn-sm">›</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>
