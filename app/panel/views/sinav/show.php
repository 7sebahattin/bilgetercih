<?php /* Sınav Detay */ ?>
<?php
$typeLabels = ['YKS'=>'YKS','LGS'=>'LGS','Arasınıf'=>'Arasınıf','Deneme'=>'Deneme','Kazanim'=>'Kazanım'];
$typeColors = ['YKS'=>'purple','LGS'=>'blue','Arasınıf'=>'green','Deneme'=>'amber','Kazanim'=>'teal'];
$tc = $typeColors[$exam['exam_type']] ?? 'gray';
?>

<!-- Başlık -->
<div class="d-flex align-center justify-between mb-4">
    <div>
        <div class="d-flex align-center" style="gap:.625rem;flex-wrap:wrap">
            <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= htmlspecialchars($exam['title']) ?></h1>
            <span class="badge badge-<?= $tc ?> no-dot"><?= htmlspecialchars($typeLabels[$exam['exam_type']] ?? $exam['exam_type']) ?></span>
            <?php
            $now2       = time();
            $regOpen2   = $exam['registration_open_at']  ? strtotime($exam['registration_open_at'])  : 0;
            $regClose2  = $exam['registration_close_at'] ? strtotime($exam['registration_close_at']) : PHP_INT_MAX;
            if (!$exam['is_published']): ?>
            <span class="badge badge-gray no-dot" title="Manuel olarak gizlendi">Gizlendi</span>
            <?php elseif ($regOpen2 > 0 && $now2 < $regOpen2): ?>
            <span class="badge badge-amber no-dot" title="Başvuru tarihi henüz gelmedi">Tarih Bekleniyor</span>
            <?php elseif ($now2 <= $regClose2): ?>
            <span class="badge badge-green no-dot" title="Kamuya açık, başvurular alınıyor">Aktif</span>
            <?php else: ?>
            <span class="badge badge-red no-dot" title="Başvuru dönemi kapandı">Kayıt Kapandı</span>
            <?php endif; ?>
        </div>
        <div class="text-sm text-muted">
            <?= date('d.m.Y', strtotime($exam['date_start'])) ?>
            <?php if ($exam['date_end']): ?> — <?= date('d.m.Y', strtotime($exam['date_end'])) ?><?php endif; ?>
            <?php if ($exam['creator_name']): ?> · Oluşturan: <?= htmlspecialchars($exam['creator_name']) ?><?php endif; ?>
        </div>
    </div>
    <?php if ($canManage): ?>
    <div class="d-flex" style="gap:.375rem">
        <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/duzenle" class="btn btn-secondary btn-sm">Düzenle</a>
        <form method="POST" action="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/yayinla" style="display:inline">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-sm <?= $exam['is_published'] ? 'btn-secondary' : 'btn-primary' ?>">
                <?= $exam['is_published'] ? 'Gizle' : 'Gizlemeyi Kaldır' ?>
            </button>
        </form>
        <?php if (Auth::can('exams_delete')): ?>
        <form method="POST" action="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sil" style="display:inline"
              onsubmit="return confirm('Bu sınavı silmek istediğinize emin misiniz? Bu işlem geri alınamaz.')">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:#dc2626;border:1px solid #fecaca">Sil</button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<!-- İstatistik Kartları -->
<div class="stats-grid mb-4" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:1rem">
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1.25rem">
            <div style="font-size:2rem;font-weight:700;color:var(--primary)"><?= (int)$stats['total_apps'] ?></div>
            <div class="text-sm text-muted">Toplam Başvuru</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1.25rem">
            <div style="font-size:2rem;font-weight:700;color:#10b981"><?= (int)$stats['paid_apps'] ?></div>
            <div class="text-sm text-muted">Ödeme Yapılan</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1.25rem">
            <div style="font-size:2rem;font-weight:700;color:#8b5cf6"><?= (int)$stats['result_count'] ?></div>
            <div class="text-sm text-muted">Sonuç Girildi</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1.25rem">
            <div style="font-size:2rem;font-weight:700;color:#f59e0b"><?= $stats['avg_net'] !== null ? number_format((float)$stats['avg_net'], 2) : '—' ?></div>
            <div class="text-sm text-muted">Ort. Net</div>
        </div>
    </div>
    <?php if ($stats['max_net'] !== null): ?>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1.25rem">
            <div style="font-size:2rem;font-weight:700;color:#06b6d4"><?= number_format((float)$stats['max_net'], 2) ?></div>
            <div class="text-sm text-muted">En Yüksek Net</div>
        </div>
    </div>
    <?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid">

    <!-- Sol: Alanlar & Oturumlar -->
    <div>
        <?php if (!empty($exam['fields'])): ?>
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title">Sınav Alanları & Ücretler</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Alan</th><th>Ücret</th></tr></thead>
                    <tbody>
                    <?php foreach ($exam['fields'] as $f): ?>
                    <tr>
                        <td><?= htmlspecialchars($f['field_name']) ?></td>
                        <td class="text-muted"><?= number_format((float)$f['price'], 2) ?> ₺</td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($exam['sessions'])): ?>
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title">Oturumlar</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>No</th><th>Etiket</th><th>Saat</th></tr></thead>
                    <tbody>
                    <?php foreach ($exam['sessions'] as $s): ?>
                    <tr>
                        <td><?= $s['session_no'] ?></td>
                        <td><?= htmlspecialchars($s['label'] ?? '—') ?></td>
                        <td class="text-sm text-muted nowrap">
                            <?= substr($s['time_start'], 0, 5) ?>
                            <?php if ($s['time_end']): ?> — <?= substr($s['time_end'], 0, 5) ?><?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($exam['registration_open_at'] || $exam['registration_close_at']): ?>
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title">Başvuru Dönemi</h3></div>
            <div class="card-body">
                <div class="form-row cols-2">
                    <div>
                        <div class="text-xs text-muted mb-1">Açılış</div>
                        <div><?= $exam['registration_open_at'] ? date('d.m.Y H:i', strtotime($exam['registration_open_at'])) : '—' ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-muted mb-1">Kapanış</div>
                        <div><?= $exam['registration_close_at'] ? date('d.m.Y H:i', strtotime($exam['registration_close_at'])) : '—' ?></div>
                    </div>
                </div>
                <?php if ($exam['max_participants']): ?>
                <div class="mt-2 text-sm text-muted">Maks. katılımcı: <?= $exam['max_participants'] ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Sağ: Son başvurular + Top 5 sonuç -->
    <div>
        <div class="card mb-4">
            <div class="card-header d-flex align-center justify-between">
                <h3 class="card-title">Son Başvurular</h3>
                <?php if ((int)$stats['total_apps'] > 0): ?>
                <a href="<?= $base ?>/panel/sinav-odemeleri?sinav=<?= $exam['id'] ?>" class="btn btn-secondary btn-sm">Tümü</a>
                <?php endif; ?>
            </div>
            <?php if (empty($recentApps)): ?>
            <div class="card-body text-sm text-muted">Henüz başvuru yok.</div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Öğrenci</th><th>Durum</th><th>Tarih</th></tr></thead>
                    <tbody>
                    <?php
                    $appStatus = ['applied'=>['Başvurdu','gray'],'payment_notified'=>['Bildirildi','amber'],'paid'=>['Ödendi','green'],'cancelled'=>['İptal','red']];
                    foreach ($recentApps as $a):
                        [$aLabel,$aColor] = $appStatus[$a['status']] ?? [$a['status'],'gray'];
                    ?>
                    <tr>
                        <td>
                            <a href="<?= $base ?>/panel/ogrenci/<?= $a['user_id'] ?>" style="color:inherit;font-weight:600">
                                <?= htmlspecialchars($a['first_name'].' '.$a['last_name']) ?>
                            </a>
                            <?php if ($a['class_name']): ?>
                            <div class="text-xs text-muted"><?= htmlspecialchars($a['class_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-<?= $aColor ?> no-dot" style="font-size:.7rem"><?= $aLabel ?></span></td>
                        <td class="text-xs text-muted nowrap"><?= date('d.m.Y', strtotime($a['applied_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header d-flex align-center justify-between">
                <h3 class="card-title">İlk 5 — Net Sıralaması</h3>
                <?php if ((int)$stats['result_count'] > 0): ?>
                <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuclar" class="btn btn-secondary btn-sm">Tümü</a>
                <?php endif; ?>
            </div>
            <?php if (empty($topResults)): ?>
            <div class="card-body text-sm text-muted">Henüz sonuç girilmemiş.</div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>#</th><th>Öğrenci</th><th>Net</th></tr></thead>
                    <tbody>
                    <?php foreach ($topResults as $i => $r): ?>
                    <tr>
                        <td style="font-weight:700;color:<?= $i===0?'#f59e0b':($i===1?'#94a3b8':($i===2?'#cd7c3c':'inherit')) ?>">
                            <?= $r['overall_rank'] ?? ($i+1) ?>
                        </td>
                        <td>
                            <div style="font-weight:600"><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></div>
                            <?php if ($r['class_name']): ?>
                            <div class="text-xs text-muted"><?= htmlspecialchars($r['class_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="font-weight:700;color:var(--primary)"><?= number_format((float)$r['net_score'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
</style>
