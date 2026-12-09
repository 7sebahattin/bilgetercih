<?php /* Tüm Görüşme Notları Listesi */ ?>
<?php
$catLabels  = ['akademik'=>'Akademik','psikolojik'=>'Psikolojik','kariyer'=>'Kariyer','devamsizlik'=>'Devamsızlık','diger'=>'Diğer'];
$catColors  = ['akademik'=>'blue','psikolojik'=>'purple','kariyer'=>'green','devamsizlik'=>'amber','diger'=>'gray'];
$typeLabels = ['bireysel'=>'Bireysel','grup'=>'Grup','veli_gorusmesi'=>'Veli Görüşmesi','telefon'=>'Telefon'];
?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Görüşme Notları</h1>
        <div class="text-sm text-muted">Tüm öğrencilerin görüşme kayıtları</div>
    </div>
    <a href="<?= $base ?>/panel/rehberlik" class="btn btn-secondary btn-sm">← Rehberlik Paneli</a>
</div>

<!-- Filtreler -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/rehberlik/notlar" class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">

            <div class="form-group" style="flex:1;min-width:180px;margin:0">
                <label class="form-label" style="font-size:.75rem">Ara</label>
                <input type="text" name="ara" class="form-control" placeholder="Öğrenci adı veya not içeriği..."
                       value="<?= htmlspecialchars($search) ?>">
            </div>

            <div class="form-group" style="min-width:130px;margin:0">
                <label class="form-label" style="font-size:.75rem">Kategori</label>
                <select name="kategori" class="form-control">
                    <option value="">Tümü</option>
                    <?php foreach ($catLabels as $cv => $cl): ?>
                    <option value="<?= $cv ?>" <?= $category === $cv ? 'selected' : '' ?>><?= $cl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="min-width:150px;margin:0">
                <label class="form-label" style="font-size:.75rem">Görüşme Türü</label>
                <select name="tur" class="form-control">
                    <option value="">Tümü</option>
                    <?php foreach ($typeLabels as $tv => $tl): ?>
                    <option value="<?= $tv ?>" <?= $sessionType === $tv ? 'selected' : '' ?>><?= $tl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="min-width:140px;margin:0">
                <label class="form-label" style="font-size:.75rem">Takip</label>
                <select name="takip" class="form-control">
                    <option value="">Tümü</option>
                    <option value="bekleyen" <?= $followUp === 'bekleyen' ? 'selected' : '' ?>>Takip Bekliyor</option>
                    <option value="gecmis"   <?= $followUp === 'gecmis'   ? 'selected' : '' ?>>Takip Geçti</option>
                </select>
            </div>

            <?php if (!empty($classes)): ?>
            <div class="form-group" style="min-width:120px;margin:0">
                <label class="form-label" style="font-size:.75rem">Sınıf</label>
                <select name="sinif" class="form-control">
                    <option value="">Tüm Sınıflar</option>
                    <?php foreach ($classes as $cl): ?>
                    <option value="<?= $cl['id'] ?>" <?= $classId === (int)$cl['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cl['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div style="margin:0;display:flex;gap:.375rem">
                <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
                <?php if ($search || $category || $sessionType || $followUp || $classId): ?>
                <a href="<?= $base ?>/panel/rehberlik/notlar" class="btn btn-secondary btn-sm">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Sonuç sayısı -->
<div class="d-flex align-center justify-between mb-3">
    <span class="text-sm text-muted"><?= $total ?> görüşme notu bulundu</span>
    <?php if ($totalPages > 1): ?>
    <span class="text-sm text-muted"><?= $page ?> / <?= $totalPages ?> sayfa</span>
    <?php endif; ?>
</div>

<!-- Tablo -->
<?php if (empty($notes)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
            <polyline points="14 2 14 8 20 8"/>
            <line x1="16" y1="13" x2="8" y2="13"/>
            <line x1="16" y1="17" x2="8" y2="17"/>
        </svg>
        <h3>Görüşme notu bulunamadı</h3>
        <p>Seçili filtrelere uygun görüşme kaydı yok.</p>
    </div>
</div>
<?php else: ?>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>Kategori</th>
                    <th>Tür</th>
                    <th>Not</th>
                    <th>Danışman</th>
                    <th>Tarih</th>
                    <th>Takip</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($notes as $n):
                $cc = $catColors[$n['category']] ?? 'gray';
                $followUpDate = $n['follow_up_date'];
                $daysLeft = $followUpDate ? (int) ceil((strtotime($followUpDate) - time()) / 86400) : null;
            ?>
                <tr>
                    <td>
                        <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $n['student_id'] ?>" style="color:inherit;font-weight:600">
                            <?= htmlspecialchars($n['student_name']) ?>
                        </a>
                        <?php if ($n['class_name']): ?>
                        <div class="text-xs text-muted"><?= htmlspecialchars($n['class_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= $cc ?> no-dot"><?= htmlspecialchars($catLabels[$n['category']] ?? $n['category']) ?></span>
                        <?php if ($n['is_confidential']): ?>
                        <span class="badge badge-red no-dot" style="font-size:.6rem">Gizli</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-sm text-muted nowrap"><?= htmlspecialchars($typeLabels[$n['session_type']] ?? $n['session_type']) ?></td>
                    <td style="max-width:280px">
                        <div class="text-sm" style="white-space:pre-line;line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">
                            <?= htmlspecialchars($n['note']) ?>
                        </div>
                    </td>
                    <td class="text-sm text-muted nowrap"><?= htmlspecialchars($n['counselor_name']) ?></td>
                    <td class="text-muted nowrap"><?= date('d.m.Y', strtotime($n['session_date'])) ?></td>
                    <td>
                        <?php if ($followUpDate): ?>
                        <?php $isPast = $daysLeft < 0; ?>
                        <span class="badge badge-<?= $isPast ? 'gray' : ($daysLeft <= 2 ? 'red' : 'amber') ?> no-dot" style="font-size:.7rem">
                            <?= date('d.m.Y', strtotime($followUpDate)) ?>
                            <?= $isPast ? ' (geçti)' : " ($daysLeft g)" ?>
                        </span>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $n['student_id'] ?>"
                           class="btn btn-secondary btn-sm" title="Öğrenci Sayfası">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                        </a>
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
    <div class="text-sm text-muted">
        Toplam <?= $total ?> kayıt, <?= $totalPages ?> sayfa
    </div>
    <div class="d-flex" style="gap:.375rem">
        <?php
        $qs = array_filter([
            'ara'     => $search,
            'kategori'=> $category,
            'tur'     => $sessionType,
            'takip'   => $followUp,
            'sinif'   => $classId ?: '',
        ]);
        $qBase = $qs ? '?' . http_build_query($qs) . '&sayfa=' : '?sayfa=';
        ?>
        <?php if ($page > 1): ?>
        <a href="<?= $qBase . ($page - 1) ?>" class="btn btn-secondary btn-sm">‹ Önceki</a>
        <?php endif; ?>

        <?php
        $start = max(1, $page - 2);
        $end   = min($totalPages, $page + 2);
        for ($i = $start; $i <= $end; $i++):
        ?>
        <a href="<?= $qBase . $i ?>"
           class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-secondary' ?>">
            <?= $i ?>
        </a>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
        <a href="<?= $qBase . ($page + 1) ?>" class="btn btn-secondary btn-sm">Sonraki ›</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>
