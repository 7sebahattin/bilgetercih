<?php /* Veli — Çocuğun Sınav Sonuçları & Net Gelişim Grafiği */ ?>
<?php
$base           = defined('APP_BASE') ? APP_BASE : '';
$sid            = (int) $student['id'];
$linkedChildren = $linkedChildren ?? [];
$activeChildId  = (int) ($activeChildId ?? $sid);
$veliTab        = 'sinavlar';
require __DIR__ . '/_child_switcher.php';

$typeLabels = [
    'YKS'      => 'YKS',
    'LGS'      => 'LGS',
    'Arasınıf' => 'Arasınıf',
    'Deneme'   => 'Deneme',
    'Kazanim'  => 'Kazanım',
];
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">
            <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?> — Sınav Sonuçları
        </h1>
        <div class="text-sm text-muted">
            <?= !empty($student['class_name']) ? htmlspecialchars($student['class_name']) . ' · ' : '' ?>
            <?= (int) $examStats['count'] ?> sınav sonucu
        </div>
    </div>
    <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>" class="btn btn-secondary btn-sm">&larr; Öğrenci Özeti</a>
</div>

<?php if (empty($results)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
        </svg>
        <h3>Henüz sınav sonucu yok</h3>
        <p>Öğrenciye ait sınav sonuçları girildiğinde burada görüntülenecektir.</p>
    </div>
</div>
<?php else: ?>

<!-- Özet KPI Kartları -->
<div class="stats-grid stats-grid-4">
    <div class="stat-card blue">
        <div class="stat-card-label">Katılınan Sınav</div>
        <div class="stat-card-value"><?= (int) $examStats['count'] ?></div>
    </div>
    <div class="stat-card cyan">
        <div class="stat-card-label">Son Net</div>
        <div class="stat-card-value" style="color:var(--info)"><?= number_format((float) $examStats['lastNet'], 2, ',', '.') ?></div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">En Yüksek Net</div>
        <div class="stat-card-value" style="color:var(--success)"><?= number_format((float) $examStats['bestNet'], 2, ',', '.') ?></div>
    </div>
    <div class="stat-card purple">
        <div class="stat-card-label">Ortalama Net</div>
        <div class="stat-card-value" style="color:var(--purple)"><?= number_format((float) $examStats['avgNet'], 2, ',', '.') ?></div>
    </div>
</div>

<!-- Saf SVG Net Gelişim Grafiği (En az 2 sınav varsa) -->
<?php if (count($results) >= 2):
    $chartData = array_reverse($results); // Kronolojik sıra (eski → yeni)
    $ptsCount  = count($chartData);
    $nets      = array_map(static fn(array $r): float => (float) ($r['net_score'] ?? 0), $chartData);
    $rawMin    = min($nets);
    $rawMax    = max($nets);
    $span      = $rawMax - $rawMin;

    if ($span < 1.0) {
        $yMin = max(0.0, floor($rawMin - 5.0));
        $yMax = ceil($rawMax + 5.0);
        if ($yMax <= $yMin) {
            $yMax = $yMin + 10.0;
        }
    } else {
        $padVal = max(1.0, $span * 0.18);
        $yMin   = max(0.0, floor($rawMin - $padVal));
        $yMax   = ceil($rawMax + $padVal);
    }
    $yRange = max(1.0, $yMax - $yMin);

    $svgW  = 720;
    $svgH  = 240;
    $padL  = 46;
    $padR  = 24;
    $padT  = 26;
    $padB  = 52;
    $plotW = $svgW - $padL - $padR;
    $plotH = $svgH - $padT - $padB;
    $baseY = $padT + $plotH;

    $points = [];
    foreach ($chartData as $idx => $item) {
        $netVal = (float) ($item['net_score'] ?? 0);
        $px = $ptsCount > 1 ? $padL + ($idx / ($ptsCount - 1)) * $plotW : $padL + $plotW / 2;
        $py = $padT + $plotH - (($netVal - $yMin) / $yRange) * $plotH;
        $points[] = [
            'x'     => round($px, 2),
            'y'     => round($py, 2),
            'net'   => $netVal,
            'title' => (string) ($item['exam_title'] ?? ''),
            'date'  => !empty($item['date_start']) ? date('d.m.Y', strtotime($item['date_start'])) : '',
            'short' => !empty($item['date_start']) ? date('d.m', strtotime($item['date_start'])) : ('#' . ($idx + 1)),
        ];
    }

    $lineCoords = array_map(static fn(array $p): string => $p['x'] . ',' . $p['y'], $points);
    $polyline   = implode(' ', $lineCoords);
    $areaPoints = $points[0]['x'] . ',' . $baseY . ' ' . $polyline . ' ' . $points[$ptsCount - 1]['x'] . ',' . $baseY;

    $delta = $nets[$ptsCount - 1] - $nets[0];
    $labelStep = $ptsCount > 8 ? (int) ceil($ptsCount / 7) : 1;
?>
<div class="card mb-4">
    <div class="card-header d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
        <h3 class="card-title" style="margin:0">Net Gelişim Grafiği</h3>
        <span class="badge no-dot <?= $delta >= 0 ? 'badge-green' : 'badge-red' ?>">
            <?= $delta >= 0 ? '+' : '' ?><?= number_format($delta, 2, ',', '.') ?> Net Değişim
        </span>
    </div>
    <div class="card-body">
        <div style="width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch">
            <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" style="width:100%;min-width:320px;height:auto;display:block" role="img" aria-label="Sınav Net Gelişim Grafiği">
                <defs>
                    <linearGradient id="veliNetAreaGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#2563eb" stop-opacity="0.26"/>
                        <stop offset="100%" stop-color="#2563eb" stop-opacity="0.02"/>
                    </linearGradient>
                </defs>

                <!-- Yatay Kılavuz Çizgileri ve Y Eksen Etiketleri -->
                <?php for ($g = 0; $g <= 4; $g++):
                    $ratio = $g / 4;
                    $gy    = round($padT + $plotH * (1 - $ratio), 2);
                    $gVal  = $yMin + $yRange * $ratio;
                ?>
                <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $svgW - $padR ?>" y2="<?= $gy ?>"
                      stroke="#e5e7eb" stroke-width="1" stroke-dasharray="<?= $g === 0 ? 'none' : '4 4' ?>"/>
                <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end"
                      font-size="11" fill="#6b7280" font-weight="500"><?= number_format($gVal, 0) ?></text>
                <?php endfor; ?>

                <!-- Alan Dolgusu -->
                <polygon points="<?= $areaPoints ?>" fill="url(#veliNetAreaGrad)"/>

                <!-- Gelişim Çizgisi -->
                <polyline points="<?= $polyline ?>" fill="none" stroke="#2563eb" stroke-width="2.75"
                          stroke-linecap="round" stroke-linejoin="round"/>

                <!-- Veri Noktaları ve Etiketler -->
                <?php foreach ($points as $idx => $pt):
                    $showX = ($idx === 0 || $idx === $ptsCount - 1 || ($idx % $labelStep === 0));
                    $shortTitle = mb_strlen($pt['title']) > 12 ? mb_substr($pt['title'], 0, 11) . '…' : $pt['title'];
                ?>
                <g>
                    <title><?= htmlspecialchars($pt['title'] . ' (' . $pt['date'] . '): ' . number_format($pt['net'], 2, ',', '.') . ' Net') ?></title>
                    <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="4.8" fill="#ffffff" stroke="#2563eb" stroke-width="2.5"/>
                    <text x="<?= $pt['x'] ?>" y="<?= max(14, $pt['y'] - 10) ?>" text-anchor="middle"
                          font-size="11" font-weight="700" fill="#1e3a8a"><?= number_format($pt['net'], 1) ?></text>
                    <?php if ($showX): ?>
                    <text x="<?= $pt['x'] ?>" y="<?= $baseY + 18 ?>" text-anchor="middle"
                          font-size="10.5" font-weight="600" fill="#374151"><?= htmlspecialchars($pt['short']) ?></text>
                    <text x="<?= $pt['x'] ?>" y="<?= $baseY + 33 ?>" text-anchor="middle"
                          font-size="9.5" fill="#6b7280"><?= htmlspecialchars($shortTitle) ?></text>
                    <?php endif; ?>
                </g>
                <?php endforeach; ?>
            </svg>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Sınav Sonuç Kartları & Ders Bazlı D/Y/Net Kırılımı -->
<div style="display:flex;flex-direction:column;gap:1rem">
<?php foreach ($results as $r):
    $rid      = (int) $r['id'];
    $subjects = $subjectMap[$rid] ?? [];
?>
    <div class="card">
        <div class="card-body">
            <div class="d-flex align-start justify-between mb-3" style="flex-wrap:wrap;gap:.75rem">
                <div style="min-width:0">
                    <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
                        <h3 style="font-size:1.0625rem;font-weight:700;margin:0"><?= htmlspecialchars($r['exam_title']) ?></h3>
                        <?php if (!empty($r['exam_type'])): ?>
                        <span class="badge badge-blue no-dot"><?= htmlspecialchars($typeLabels[$r['exam_type']] ?? $r['exam_type']) ?></span>
                        <?php endif; ?>
                        <?php if (($r['import_source'] ?? '') === 'manual'): ?>
                        <span class="badge badge-gray no-dot">Manuel Giriş</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-sm text-muted mt-1">
                        <?= !empty($r['date_start']) ? date('d.m.Y', strtotime($r['date_start'])) : '—' ?>
                    </div>
                </div>
                <div style="text-align:right">
                    <div style="font-size:1.75rem;font-weight:800;color:var(--primary);line-height:1">
                        <?= number_format((float) $r['net_score'], 2, ',', '.') ?>
                    </div>
                    <div class="text-xs text-muted">Toplam Net</div>
                </div>
            </div>

            <div class="d-flex" style="gap:1.5rem;flex-wrap:wrap;padding:.75rem 1rem;background:var(--content-bg);border-radius:var(--r-md);margin-bottom:<?= !empty($subjects) ? '1rem' : '0' ?>">
                <div style="text-align:center">
                    <div class="fw-700" style="color:var(--success)"><?= (int) $r['total_correct'] ?></div>
                    <div class="text-xs text-muted">Doğru</div>
                </div>
                <div style="text-align:center">
                    <div class="fw-700" style="color:var(--danger)"><?= (int) $r['total_wrong'] ?></div>
                    <div class="text-xs text-muted">Yanlış</div>
                </div>
                <div style="text-align:center">
                    <div class="fw-700 text-muted"><?= (int) $r['total_empty'] ?></div>
                    <div class="text-xs text-muted">Boş</div>
                </div>
                <?php if ($r['raw_score'] !== null): ?>
                <div style="text-align:center">
                    <div class="fw-700" style="color:var(--info)"><?= number_format((float) $r['raw_score'], 2, ',', '.') ?></div>
                    <div class="text-xs text-muted">Puan</div>
                </div>
                <?php endif; ?>
                <?php if ($r['percentile'] !== null): ?>
                <div style="text-align:center">
                    <div class="fw-700" style="color:var(--primary)">%<?= number_format((float) $r['percentile'], 1, ',', '.') ?></div>
                    <div class="text-xs text-muted">Yüzdelik</div>
                </div>
                <?php endif; ?>
                <?php if (!empty($r['class_rank'])): ?>
                <div style="text-align:center">
                    <div class="fw-700" style="color:var(--purple)"><?= (int) $r['class_rank'] ?></div>
                    <div class="text-xs text-muted">Sınıf Sırası</div>
                </div>
                <?php endif; ?>
                <?php if (!empty($r['overall_rank'])): ?>
                <div style="text-align:center">
                    <div class="fw-700" style="color:var(--warning)"><?= (int) $r['overall_rank'] ?></div>
                    <div class="text-xs text-muted">Genel Sıra</div>
                </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($subjects)): ?>
            <div class="text-xs fw-600 text-muted mb-2">Ders Bazlı D / Y / Net Kırılımı</div>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead>
                        <tr>
                            <th>Ders</th>
                            <th class="text-center">Doğru</th>
                            <th class="text-center">Yanlış</th>
                            <th class="text-center">Boş</th>
                            <th class="text-right">Net</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($subjects as $sr): ?>
                        <tr>
                            <td data-label="Ders" class="fw-600"><?= htmlspecialchars($sr['subject_name']) ?></td>
                            <td data-label="Doğru" class="text-center" style="color:var(--success);font-weight:600"><?= (int) $sr['correct'] ?></td>
                            <td data-label="Yanlış" class="text-center" style="color:var(--danger);font-weight:600"><?= (int) $sr['wrong'] ?></td>
                            <td data-label="Boş" class="text-center text-muted"><?= (int) $sr['empty'] ?></td>
                            <td data-label="Net" class="text-right fw-700" style="color:var(--primary)"><?= number_format((float) $sr['net'], 2, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php endif; ?>
