<?php
/**
 * Raporlar Dashboard
 * /panel/raporlar?tab=kasa|alacaklar|ogrenciler|devamsizlik
 */
$tabLabels = [
    'kasa'        => ['icon' => 'finance',     'label' => 'Kasa Raporu'],
    'alacaklar'   => ['icon' => 'installment', 'label' => 'Gecikmiş Alacaklar'],
    'ogrenciler'  => ['icon' => 'users',       'label' => 'Öğrenci Listesi'],
    'devamsizlik' => ['icon' => 'attendance',  'label' => 'Devamsızlık'],
];
$tabs = array_intersect_key($tabLabels, array_flip($tabs ?? array_keys($tabLabels)));
$canPrintAttendance = Auth::roleGate(['admin', 'yonetici', 'ogretmen', 'rehberlik']) && Auth::can('attendance_read');
$methodLabels = ['nakit'=>'Nakit','kart'=>'Kart','havale'=>'Havale/EFT','diger'=>'Diğer'];

// Mevcut filtre params'larını URL string'e dönüştür (export / print için)
$qp = $_GET;
unset($qp['export']);
$filterQuery = http_build_query($qp);

function fmt(float $n, int $dec = 2): string {
    return '₺' . number_format($n, $dec, ',', '.');
}

// Sayfalama (Aşama 4): uzun raporlar ekranda 100'er satır; Excel İndir tümünü verir
$rowOffset    = (int) ($report_offset ?? 0);
$report_page  = (int) ($report_page ?? 1);
$report_pages = (int) ($report_pages ?? 1);
$report_total = (int) ($report_total ?? 0);
$reportPager  = static function () use ($report_page, $report_pages, $report_total, $rowOffset): void {
    $pages = (int) ($report_pages ?? 1);
    if ($pages <= 1) {
        return;
    }
    $page = (int) ($report_page ?? 1);
    $qs   = $_GET;
    unset($qs['export'], $qs['sayfa']);
    $link = static fn(int $p): string => '?' . htmlspecialchars(http_build_query($qs + ['sayfa' => $p]), ENT_QUOTES);
    $last = min((int) $report_total, $rowOffset + 100);
    ?>
    <div class="card-footer d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
        <div class="text-sm text-muted">
            <?= (int) $report_total ?> kayıttan <?= $rowOffset + 1 ?>–<?= $last ?> gösteriliyor · Sayfa <?= $page ?> / <?= $pages ?>
        </div>
        <div class="d-flex" style="gap:.375rem;flex-wrap:wrap">
            <?php if ($page > 1): ?>
            <a href="<?= $link($page - 1) ?>" class="btn btn-sm btn-secondary">‹ Önceki</a>
            <?php endif; ?>
            <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
            <a href="<?= $link($p) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($page < $pages): ?>
            <a href="<?= $link($page + 1) ?>" class="btn btn-sm btn-secondary">Sonraki ›</a>
            <?php endif; ?>
        </div>
    </div>
    <?php
};
?>

<!-- SAYFA BAŞLIĞI -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Raporlar</h1>
        <p class="text-sm text-muted" style="margin-top:2px">Finansal, akademik ve operasyonel raporlar</p>
    </div>
    <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
        <?php if (Auth::can('reports_export')): ?>
        <a href="?<?= $filterQuery ?>&export=csv"
           class="btn btn-secondary btn-sm">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 style="margin-right:4px"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            Excel İndir
        </a>
        <?php endif; ?>
        <?php if (in_array($tab, ['kasa']) && Auth::can('finance_read')): ?>
        <a href="<?= $base ?>/panel/yazdir?type=kasa&<?= $filterQuery ?>" target="_blank"
           class="btn btn-secondary btn-sm">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 style="margin-right:4px"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Yazdır
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- TAB NAVİGASYON -->
<div style="display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:1.5rem;overflow-x:auto">
    <?php foreach ($tabs as $key => $t): ?>
    <a href="?tab=<?= $key ?>"
       style="display:flex;align-items:center;gap:6px;padding:.625rem 1.125rem;
              text-decoration:none;font-size:.875rem;font-weight:600;white-space:nowrap;
              border-bottom:2px solid <?= $tab === $key ? 'var(--primary,#2563eb)' : 'transparent' ?>;
              margin-bottom:-2px;
              color:<?= $tab === $key ? 'var(--primary,#2563eb)' : 'var(--text-muted,#64748b)' ?>;
              transition:color .15s">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <?php
            $icons = [
                'finance'     => '<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
                'installment' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
                'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
                'attendance'  => '<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
            ];
            echo $icons[$t['icon']] ?? '';
            ?>
        </svg>
        <?= $t['label'] ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- ══════════════════════════════════════════════════════════ -->
<!-- TAB: KASA RAPORU                                          -->
<!-- ══════════════════════════════════════════════════════════ -->
<?php if ($tab === 'kasa'): ?>

<form method="GET" class="card" style="padding:1rem;margin-bottom:1.25rem">
    <input type="hidden" name="tab" value="kasa">
    <div class="d-flex align-center" style="gap:.75rem;flex-wrap:wrap">
        <div class="form-group" style="margin:0;min-width:150px">
            <label class="form-label" style="font-size:.75rem">Başlangıç</label>
            <input type="date" name="baslangic" class="form-control form-control-sm"
                   value="<?= htmlspecialchars($baslangic) ?>">
        </div>
        <div class="form-group" style="margin:0;min-width:150px">
            <label class="form-label" style="font-size:.75rem">Bitiş</label>
            <input type="date" name="bitis" class="form-control form-control-sm"
                   value="<?= htmlspecialchars($bitis) ?>">
        </div>
        <div style="margin-top:auto">
            <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
        </div>
    </div>
</form>

<!-- Özet Stat Kartları -->
<div class="stats-grid stats-grid-5" style="margin-bottom:1rem">
    <?php
    $statCards = [
        ['Toplam Tahsilat', fmt($kasa_totals['toplam']), 'blue',  $kasa_totals['islem'] . ' işlem'],
        ['Nakit',           fmt($kasa_totals['nakit']),  'green', ''],
        ['Kart',            fmt($kasa_totals['kart']),   'blue',  ''],
        ['Havale / EFT',    fmt($kasa_totals['havale']), 'amber', ''],
        ['Diğer',           fmt($kasa_totals['diger']),  'gray',  ''],
    ];
    foreach ($statCards as [$lbl,$val,$clr,$sub]): ?>
    <div class="stat-card <?= $clr ?>">
        <div class="stat-card-label"><?= $lbl ?></div>
        <div class="stat-card-value" style="font-size:1.1rem"><?= $val ?></div>
        <?php if ($sub): ?><div class="stat-card-change neutral"><?= $sub ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- Aylık Trend Özeti -->
<?php if (!empty($trend)): ?>
<div class="card" style="padding:1rem;margin-bottom:1rem">
    <div class="d-flex align-center justify-between mb-3">
        <span class="fw-600 text-sm">Son 12 Ay Trendi</span>
    </div>
    <div style="display:flex;align-items:flex-end;gap:4px;height:60px">
        <?php
        $maxVal = max(array_column($trend, 'toplam') ?: [1]);
        foreach ($trend as $tr):
            $h = $maxVal > 0 ? round($tr['toplam'] / $maxVal * 100) : 0;
        ?>
        <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:2px" title="<?= $tr['ay'] ?>: ₺<?= number_format($tr['toplam'],0,',','.') ?>">
            <div style="width:100%;background:var(--primary,#2563eb);border-radius:2px 2px 0 0;height:<?= $h ?>%;min-height:2px;opacity:.8"></div>
            <div style="font-size:.55rem;color:var(--text-muted,#64748b)"><?= substr($tr['ay'], 5) ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Günlük Tablo -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Günlük Tahsilat Kırılımı</h2>
        <span class="text-sm text-muted"><?= date('d.m.Y', strtotime($baslangic)) ?> – <?= date('d.m.Y', strtotime($bitis)) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Tarih</th>
                    <th class="text-center">İşlem</th>
                    <th class="text-right">Toplam</th>
                    <th class="text-right">Nakit</th>
                    <th class="text-right">Kart</th>
                    <th class="text-right">Havale/EFT</th>
                    <th class="text-right">Diğer</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td class="nowrap">
                    <?= date('d.m.Y', strtotime($r['payment_date'])) ?>
                    <span class="text-xs text-muted">
                        <?php $dn=['','Pzt','Sal','Çar','Per','Cum','Cmt','Paz'];
                              echo $dn[(int)date('N', strtotime($r['payment_date']))]; ?>
                    </span>
                </td>
                <td class="text-center text-sm"><?= $r['islem'] ?></td>
                <td class="text-right fw-700">₺<?= number_format($r['toplam'],2,',','.') ?></td>
                <td class="text-right text-sm">₺<?= number_format($r['nakit'],2,',','.') ?></td>
                <td class="text-right text-sm">₺<?= number_format($r['kart'],2,',','.') ?></td>
                <td class="text-right text-sm">₺<?= number_format($r['havale'],2,',','.') ?></td>
                <td class="text-right text-sm">₺<?= number_format($r['diger'],2,',','.') ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($rows)): ?>
            <tr><td colspan="7" class="text-center text-muted" style="padding:2rem">Bu tarih aralığında tahsilat kaydı yok.</td></tr>
            <?php endif; ?>
            </tbody>
            <?php if (!empty($rows)): ?>
            <tfoot style="background:var(--bg-secondary,#f8fafc);font-weight:700">
                <tr>
                    <td>Toplam</td>
                    <td class="text-center"><?= $kasa_totals['islem'] ?></td>
                    <td class="text-right">₺<?= number_format($kasa_totals['toplam'],2,',','.') ?></td>
                    <td class="text-right">₺<?= number_format($kasa_totals['nakit'],2,',','.') ?></td>
                    <td class="text-right">₺<?= number_format($kasa_totals['kart'],2,',','.') ?></td>
                    <td class="text-right">₺<?= number_format($kasa_totals['havale'],2,',','.') ?></td>
                    <td class="text-right">₺<?= number_format($kasa_totals['diger'],2,',','.') ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════ -->
<!-- TAB: GECİKMİŞ ALACAKLAR                                   -->
<!-- ══════════════════════════════════════════════════════════ -->
<?php if ($tab === 'alacaklar'): ?>

<div class="text-sm text-muted" style="margin-bottom:.75rem">
    <?php if (!empty($alacak_term_scoped)): ?>
        <strong><?= htmlspecialchars($alacak_term_name) ?></strong> dönemi sözleşmeleri ·
        <a href="<?= $base ?>/panel/raporlar?tab=alacaklar&tum=1">Önceki dönemlerden devreden borçlar dahil tümünü göster</a>
    <?php else: ?>
        Tüm dönemler (devreden borçlar dahil) ·
        <a href="<?= $base ?>/panel/raporlar?tab=alacaklar">Yalnızca seçili dönemi göster</a>
    <?php endif; ?>
</div>

<div class="stats-grid stats-grid-3" style="margin-bottom:1rem">
    <div class="stat-card red">
        <div class="stat-card-label">Toplam Gecikmiş Borç</div>
        <div class="stat-card-value" style="font-size:1.2rem"><?= fmt($alacak_totals['toplam_borc']) ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Etkilenen Öğrenci</div>
        <div class="stat-card-value" style="font-size:1.2rem"><?= $alacak_totals['toplam_ogrenci'] ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Toplam Gecikmiş Taksit</div>
        <div class="stat-card-value" style="font-size:1.2rem"><?= $alacak_totals['toplam_taksit'] ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Gecikmiş Alacaklar Listesi</h2>
        <span class="badge badge-red no-dot" style="font-size:.8rem"><?= $alacak_totals['toplam_ogrenci'] ?> öğrenci</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Öğrenci</th>
                    <th>Öğr. No</th>
                    <th>Sınıf</th>
                    <th>Telefon</th>
                    <th class="text-center">Geciken Taksit</th>
                    <th class="text-right">Kalan Borç</th>
                    <th class="text-center">En Eski Vade</th>
                    <th class="text-center">Gecikme (Gün)</th>
                    <th>İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($alacaklar as $i => $r): ?>
            <tr>
                <td class="text-muted"><?= $rowOffset + $i + 1 ?></td>
                <td class="fw-600">
                    <a href="<?= $base ?>/panel/ogrenci/<?= $r['student_id'] ?>" class="link">
                        <?= htmlspecialchars($r['ogrenci_adi']) ?>
                    </a>
                </td>
                <td class="text-sm text-muted"><?= htmlspecialchars($r['student_number'] ?? '—') ?></td>
                <td class="text-sm"><?= htmlspecialchars($r['sinif'] ?? '—') ?></td>
                <td class="text-sm"><?= htmlspecialchars(($r['phone'] ?? '') !== '' ? Phone::display($r['phone']) : '—') ?></td>
                <td class="text-center">
                    <span class="badge badge-amber no-dot"><?= $r['geciken_taksit'] ?></span>
                </td>
                <td class="text-right fw-700" style="color:var(--danger,#dc2626)">
                    ₺<?= number_format($r['kalan_borc'],2,',','.') ?>
                </td>
                <td class="text-center text-sm nowrap"><?= date('d.m.Y', strtotime($r['en_eski_vade'])) ?></td>
                <td class="text-center">
                    <span class="badge <?= $r['max_gecikme_gun'] > 60 ? 'badge-red' : 'badge-amber' ?> no-dot">
                        <?= $r['max_gecikme_gun'] ?> gün
                    </span>
                </td>
                <td style="white-space:nowrap">
                    <a href="<?= $base ?>/panel/yazdir?type=ekstre&student_id=<?= $r['student_id'] ?>"
                       target="_blank" class="btn btn-sm"
                       style="background:rgba(37,99,235,.1);color:#2563eb;border:1px solid rgba(37,99,235,.2)">
                        Ekstre
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($alacaklar)): ?>
            <tr>
                <td colspan="10" class="text-center text-muted" style="padding:2rem">
                    🎉 Gecikmiş alacak kaydı yok.
                </td>
            </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $reportPager(); ?>
</div>

<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════ -->
<!-- TAB: ÖĞRENCİ LİSTESİ                                      -->
<!-- ══════════════════════════════════════════════════════════ -->
<?php if ($tab === 'ogrenciler'): ?>

<form method="GET" class="card" style="padding:1rem;margin-bottom:1.25rem">
    <input type="hidden" name="tab" value="ogrenciler">
    <div class="d-flex align-center" style="gap:.75rem;flex-wrap:wrap">
        <div class="form-group" style="margin:0;min-width:180px">
            <label class="form-label" style="font-size:.75rem">Sınıf</label>
            <select name="class_id" class="form-control form-control-sm">
                <option value="0">Tüm Sınıflar</option>
                <?php foreach ($classes as $cl): ?>
                <option value="<?= $cl['id'] ?>" <?= ($filterClass ?? 0) == $cl['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cl['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0;min-width:140px">
            <label class="form-label" style="font-size:.75rem">Durum</label>
            <select name="ostatus" class="form-control form-control-sm">
                <option value="">Tümü</option>
                <option value="active"  <?= ($filterStatus ?? '') === 'active'  ? 'selected' : '' ?>>Aktif</option>
                <option value="passive" <?= ($filterStatus ?? '') === 'passive' ? 'selected' : '' ?>>Pasif</option>
            </select>
        </div>
        <div style="margin-top:auto">
            <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
        </div>
    </div>
</form>

<div class="stats-grid stats-grid-3" style="margin-bottom:1rem">
    <div class="stat-card blue">
        <div class="stat-card-label">Toplam Öğrenci</div>
        <div class="stat-card-value"><?= $ogr_summary['toplam'] ?></div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Aktif</div>
        <div class="stat-card-value"><?= $ogr_summary['aktif'] ?></div>
    </div>
    <div class="stat-card gray">
        <div class="stat-card-label">Pasif</div>
        <div class="stat-card-value"><?= $ogr_summary['pasif'] ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Öğrenci Listesi</h2>
        <div class="d-flex" style="gap:.5rem">
            <?php if ($filterClass > 0 && $canPrintAttendance): ?>
            <a href="<?= $base ?>/panel/yazdir?type=yoklama&class_id=<?= $filterClass ?>&tarih=<?= date('Y-m') ?>&mode=blank"
               target="_blank" class="btn btn-sm btn-secondary">
                Yoklama Listesi (Boş)
            </a>
            <a href="<?= $base ?>/panel/yazdir?type=yoklama&class_id=<?= $filterClass ?>&tarih=<?= date('Y-m') ?>&mode=filled"
               target="_blank" class="btn btn-sm btn-secondary">
                Yoklama Listesi (Dolu)
            </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Ad Soyad</th>
                    <th>Öğr. No</th>
                    <th>Sınıf</th>
                    <th>Okul / Sınıf Düz.</th>
                    <th>Telefon</th>
                    <th>Durum</th>
                    <th>Kayıt</th>
                    <th>İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($ogr_rows as $i => $r): ?>
            <tr>
                <td class="text-muted"><?= $rowOffset + $i + 1 ?></td>
                <td class="fw-600">
                    <a href="<?= $base ?>/panel/ogrenci/<?= $r['id'] ?>" class="link">
                        <?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?>
                    </a>
                </td>
                <td class="text-sm text-muted"><?= htmlspecialchars($r['student_number'] ?? '—') ?></td>
                <td class="text-sm"><?= htmlspecialchars($r['sinif_adi'] ?? '—') ?></td>
                <td class="text-sm text-muted">
                    <?= $r['school_grade'] ? $r['school_grade'] . '. Sınıf' : '—' ?>
                </td>
                <td class="text-sm"><?= htmlspecialchars(($r['phone'] ?? '') !== '' ? Phone::display($r['phone']) : '—') ?></td>
                <td>
                    <span class="badge <?= $r['status'] === 'active' ? 'badge-green' : 'badge-gray' ?> no-dot">
                        <?= $r['status'] === 'active' ? 'Aktif' : 'Pasif' ?>
                    </span>
                </td>
                <td class="text-sm text-muted nowrap">
                    <?= date('d.m.Y', strtotime($r['kayit_tarihi'])) ?>
                </td>
                <td>
                    <a href="<?= $base ?>/panel/yazdir?type=ekstre&student_id=<?= $r['id'] ?>"
                       target="_blank" class="btn btn-sm"
                       style="background:rgba(37,99,235,.1);color:#2563eb;border:1px solid rgba(37,99,235,.2)">
                        Ekstre
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($ogr_rows)): ?>
            <tr><td colspan="9" class="text-center text-muted" style="padding:2rem">Öğrenci bulunamadı.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $reportPager(); ?>
</div>

<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════ -->
<!-- TAB: DEVAMSIZLIK                                           -->
<!-- ══════════════════════════════════════════════════════════ -->
<?php if ($tab === 'devamsizlik'): ?>

<form method="GET" class="card" style="padding:1rem;margin-bottom:1.25rem">
    <input type="hidden" name="tab" value="devamsizlik">
    <div class="d-flex align-center" style="gap:.75rem;flex-wrap:wrap">
        <div class="form-group" style="margin:0;min-width:180px">
            <label class="form-label" style="font-size:.75rem">Sınıf</label>
            <select name="class_id" class="form-control form-control-sm">
                <option value="0">Tüm Sınıflar</option>
                <?php foreach ($classes as $cl): ?>
                <option value="<?= $cl['id'] ?>" <?= ($filterClass ?? 0) == $cl['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cl['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0;min-width:150px">
            <label class="form-label" style="font-size:.75rem">Başlangıç</label>
            <input type="date" name="dbaslangic" class="form-control form-control-sm"
                   value="<?= htmlspecialchars($filterBaslangic ?? date('Y-m-01')) ?>">
        </div>
        <div class="form-group" style="margin:0;min-width:150px">
            <label class="form-label" style="font-size:.75rem">Bitiş</label>
            <input type="date" name="dbitis" class="form-control form-control-sm"
                   value="<?= htmlspecialchars($filterBitis ?? date('Y-m-d')) ?>">
        </div>
        <div class="form-group" style="margin:0;min-width:130px">
            <label class="form-label" style="font-size:.75rem">Min. Devamsızlık %</label>
            <input type="number" name="min_yuzde" class="form-control form-control-sm"
                   min="0" max="100" value="<?= (int)($filterMinYuzde ?? 0) ?>" placeholder="0">
        </div>
        <div style="margin-top:auto">
            <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
        </div>
    </div>
</form>

<?php if (($filterClass ?? 0) > 0 && $canPrintAttendance): ?>
<div class="d-flex" style="gap:.5rem;margin-bottom:1rem">
    <a href="<?= $base ?>/panel/yazdir?type=yoklama&class_id=<?= $filterClass ?>&tarih=<?= date('Y-m', strtotime($filterBaslangic ?? 'now')) ?>&mode=filled"
       target="_blank" class="btn btn-secondary btn-sm">
        Yoklama Çizelgesi Yazdır
    </a>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Devamsızlık Raporu</h2>
        <span class="text-sm text-muted"><?= (int) ($dev_total ?? count($dev_rows)) ?> öğrenci</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Öğrenci</th>
                    <th>Öğr. No</th>
                    <th>Sınıf</th>
                    <th class="text-center">Toplam Ders</th>
                    <th class="text-center">Katıldı</th>
                    <th class="text-center">Devamsız</th>
                    <th class="text-center">Geç</th>
                    <th class="text-center">Mazeret</th>
                    <th class="text-center">Dev. %</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($dev_rows as $i => $r): ?>
            <?php $pct = (float)$r['devamsizlik_yuzde']; ?>
            <tr <?= $pct >= 30 ? 'style="background:rgba(239,68,68,.04)"' : '' ?>>
                <td class="text-muted"><?= $rowOffset + $i + 1 ?></td>
                <td class="fw-600">
                    <a href="<?= $base ?>/panel/ogrenci/<?= $r['student_id'] ?>" class="link">
                        <?= htmlspecialchars($r['ogrenci_adi']) ?>
                    </a>
                </td>
                <td class="text-sm text-muted"><?= htmlspecialchars($r['student_number'] ?? '—') ?></td>
                <td class="text-sm"><?= htmlspecialchars($r['sinif'] ?? '—') ?></td>
                <td class="text-center text-sm"><?= $r['toplam_ders'] ?></td>
                <td class="text-center text-sm" style="color:var(--success,#16a34a)"><?= $r['katildi'] ?></td>
                <td class="text-center fw-700" style="color:var(--danger,#dc2626)"><?= $r['devamsiz'] ?></td>
                <td class="text-center text-sm" style="color:#d97706"><?= $r['gec_geldi'] ?></td>
                <td class="text-center text-sm" style="color:var(--t-purple-fg)"><?= $r['mazeret'] ?></td>
                <td class="text-center">
                    <span class="badge <?= $pct >= 30 ? 'badge-red' : ($pct >= 20 ? 'badge-amber' : 'badge-green') ?> no-dot">
                        %<?= $pct ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($dev_rows)): ?>
            <tr><td colspan="10" class="text-center text-muted" style="padding:2rem">
                Bu kriterlere uyan devamsızlık kaydı yok.
            </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $reportPager(); ?>
</div>

<?php endif; ?>
