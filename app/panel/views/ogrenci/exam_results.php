<?php /* Öğrenci — Sınav Sonuçlarım */ ?>
<?php
$typeLabels = ['YKS' => 'YKS', 'LGS' => 'LGS', 'Arasınıf' => 'Arasınıf', 'Deneme' => 'Deneme', 'Kazanim' => 'Kazanım'];
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Sınav Sonuçlarım</h1>
        <p><?= count($results) ?> sınav sonucu</p>
    </div>
    <div class="page-header-right">
        <a href="<?= $base ?>/panel/sinav-basvuru" class="btn btn-secondary btn-sm">Sınav Başvurularım</a>
        <a href="<?= $base ?>/panel/ogrenci-panel" class="btn btn-secondary btn-sm">← Panele Dön</a>
    </div>
</div>

<?php if (empty($results)): ?>
<div class="card">
    <div class="empty-state">
        <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
        </svg>
        <h3>Henüz sınav sonucunuz yok</h3>
        <p class="text-muted">Sonuçlar girildiğinde burada görünecek.</p>
    </div>
</div>
<?php else: ?>

<?php if (count($results) >= 2):
    // En eskiden en yeniye kronolojik sıralama (son 12 sınav)
    $chartRows = array_reverse($results);
    if (count($chartRows) > 12) {
        $chartRows = array_slice($chartRows, -12);
    }
    $nCount   = count($chartRows);
    $nets     = array_map(static fn($row): float => (float) ($row['net_score'] ?? 0), $chartRows);
    $rawMin   = min($nets);
    $rawMax   = max($nets);
    $firstNet = $nets[0];
    $lastNet  = $nets[$nCount - 1];
    $netDiff  = $lastNet - $firstNet;

    if ($rawMax == $rawMin) {
        $yMin = $rawMin >= 0 ? max(0.0, floor($rawMin - 5)) : floor($rawMin - 5);
        $yMax = ceil($rawMax + 5);
    } else {
        $span = $rawMax - $rawMin;
        $yMin = $rawMin >= 0 ? max(0.0, floor($rawMin - $span * 0.18)) : floor($rawMin - $span * 0.18);
        $yMax = ceil($rawMax + $span * 0.18);
    }
    if ($yMax <= $yMin) {
        $yMax = $yMin + 10.0;
    }

    $svgW      = 760;
    $svgH      = 290;
    $padLeft   = 56;
    $padRight  = 34;
    $padTop    = 34;
    $padBottom = $nCount > 6 ? 78 : 64;
    $plotW     = $svgW - $padLeft - $padRight;
    $plotH     = $svgH - $padTop - $padBottom;
    $innerPadX = 28;
    $baseY     = $padTop + $plotH;

    $points       = [];
    $polylineList = [];
    for ($i = 0; $i < $nCount; $i++) {
        $row     = $chartRows[$i];
        $netVal  = (float) ($row['net_score'] ?? 0);
        $x       = $nCount > 1
            ? $padLeft + $innerPadX + (($plotW - 2 * $innerPadX) * $i / ($nCount - 1))
            : $padLeft + $plotW / 2;
        $ratio   = ($netVal - $yMin) / ($yMax - $yMin);
        $y       = $baseY - ($ratio * $plotH);
        $xRound  = round($x, 1);
        $yRound  = round($y, 1);
        $dateRaw = $row['date_start'] ?? '';
        $dateStr = $dateRaw ? date('d.m', strtotime($dateRaw)) : '';

        $points[] = [
            'x'         => $xRound,
            'y'         => $yRound,
            'net'       => $netVal,
            'title'     => (string) ($row['exam_title'] ?? 'Sınav'),
            'shortTitle'=> mb_strimwidth((string) ($row['exam_title'] ?? 'Sınav'), 0, $nCount > 6 ? 12 : 16, '…', 'UTF-8'),
            'date'      => $dateStr,
        ];
        $polylineList[] = "{$xRound},{$yRound}";
    }

    $areaPoints = $points[0]['x'] . ',' . $baseY . ' '
                . implode(' ', $polylineList) . ' '
                . $points[$nCount - 1]['x'] . ',' . $baseY;
?>
<!-- Saf SVG Net Gelişim Çizgi Grafiği -->
<div class="card mb-4">
    <div class="card-header" style="flex-wrap:wrap;gap:.5rem">
        <div>
            <h2 class="card-title">Net Gelişim Grafiği</h2>
            <div class="text-xs text-muted">Son <?= $nCount ?> sınav kronolojik değişimi</div>
        </div>
        <div class="d-flex align-center" style="gap:.5rem">
            <span class="badge badge-<?= $netDiff >= 0 ? 'green' : 'red' ?> no-dot">
                <?= ($netDiff >= 0 ? '+' : '') . number_format($netDiff, 2) ?> net (genel değişim)
            </span>
        </div>
    </div>
    <div class="card-body" style="padding:1rem 1rem .75rem">
        <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>"
             role="img"
             aria-label="Net Gelişim Çizgi Grafiği"
             style="width:100%;height:auto;display:block;overflow:visible">
            <defs>
                <linearGradient id="btNetAreaGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#2563eb" stop-opacity="0.22"/>
                    <stop offset="100%" stop-color="#2563eb" stop-opacity="0.01"/>
                </linearGradient>
            </defs>

            <!-- Y Ekseni Başlığı -->
            <text x="14" y="<?= round($padTop + $plotH / 2, 1) ?>"
                  transform="rotate(-90 14 <?= round($padTop + $plotH / 2, 1) ?>)"
                  text-anchor="middle" font-size="11" font-weight="600" fill="#64748b">Net</text>

            <!-- Yatay Izgara ve Y Ekseni Etiketleri -->
            <?php for ($t = 0; $t <= 4; $t++):
                $tickVal = $yMin + ($yMax - $yMin) * ($t / 4);
                $tickY   = round($baseY - ($plotH * ($t / 4)), 1);
            ?>
            <line x1="<?= $padLeft ?>" y1="<?= $tickY ?>" x2="<?= $padLeft + $plotW ?>" y2="<?= $tickY ?>"
                  stroke="<?= $t === 0 ? '#cbd5e1' : '#e2e8f0' ?>"
                  stroke-width="<?= $t === 0 ? '1.5' : '1' ?>"
                  <?= $t > 0 ? 'stroke-dasharray="4 4"' : '' ?> />
            <text x="<?= $padLeft - 8 ?>" y="<?= $tickY + 4 ?>" text-anchor="end" font-size="11" fill="#64748b">
                <?= number_format($tickVal, 1, '.', '') ?>
            </text>
            <?php endfor; ?>

            <!-- Y Ekseni Çizgisi -->
            <line x1="<?= $padLeft ?>" y1="<?= $padTop ?>" x2="<?= $padLeft ?>" y2="<?= $baseY ?>" stroke="#cbd5e1" stroke-width="1.5"/>

            <!-- Alan Dolgusu -->
            <polygon points="<?= $areaPoints ?>" fill="url(#btNetAreaGrad)"/>

            <!-- Çizgi -->
            <polyline fill="none" stroke="#2563eb" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                      points="<?= implode(' ', $polylineList) ?>"/>

            <!-- Noktalar, Net Değerleri ve Sınav Adları -->
            <?php foreach ($points as $pt): ?>
            <g>
                <title><?= htmlspecialchars($pt['title']) ?>: <?= number_format($pt['net'], 2) ?> net<?= $pt['date'] ? ' (' . htmlspecialchars($pt['date']) . ')' : '' ?></title>
                <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="5.5" fill="#ffffff" stroke="#2563eb" stroke-width="3"/>
                <text x="<?= $pt['x'] ?>" y="<?= round($pt['y'] - 11, 1) ?>"
                      text-anchor="middle" font-size="11" font-weight="700" fill="#1e40af">
                    <?= number_format($pt['net'], 2) ?>
                </text>
                <?php if ($nCount > 6): ?>
                <text x="<?= $pt['x'] ?>" y="<?= $baseY + 18 ?>"
                      transform="rotate(-20 <?= $pt['x'] ?> <?= $baseY + 18 ?>)"
                      text-anchor="end" font-size="10.5" font-weight="600" fill="#334155">
                    <?= htmlspecialchars($pt['shortTitle']) ?><?= $pt['date'] ? ' (' . htmlspecialchars($pt['date']) . ')' : '' ?>
                </text>
                <?php else: ?>
                <text x="<?= $pt['x'] ?>" y="<?= $baseY + 18 ?>"
                      text-anchor="middle" font-size="11" font-weight="600" fill="#334155">
                    <?= htmlspecialchars($pt['shortTitle']) ?>
                </text>
                <?php if ($pt['date']): ?>
                <text x="<?= $pt['x'] ?>" y="<?= $baseY + 33 ?>"
                      text-anchor="middle" font-size="10" fill="#64748b">
                    <?= htmlspecialchars($pt['date']) ?>
                </text>
                <?php endif; ?>
                <?php endif; ?>
            </g>
            <?php endforeach; ?>

            <!-- X Ekseni Başlığı -->
            <text x="<?= round($padLeft + $plotW / 2, 1) ?>" y="<?= $svgH - 6 ?>"
                  text-anchor="middle" font-size="11" font-weight="600" fill="#64748b">Sınavlar</text>
        </svg>
    </div>
</div>
<?php endif; ?>

<div style="display:flex;flex-direction:column;gap:1rem">
<?php foreach ($results as $r):
    $subjects = $subjectMap[$r['id']] ?? [];
    $dateStr  = !empty($r['date_start']) ? date('d.m.Y', strtotime($r['date_start'])) : '—';
?>
<div class="card">
    <div class="card-body">
        <div class="d-flex align-start justify-between mb-3" style="flex-wrap:wrap;gap:.5rem">
            <div>
                <div style="font-weight:700;font-size:1rem"><?= htmlspecialchars($r['exam_title'] ?? 'Sınav') ?></div>
                <div class="text-sm text-muted">
                    <?= $dateStr ?>
                    <?php if (!empty($r['exam_type'])): ?>
                    · <?= htmlspecialchars($typeLabels[$r['exam_type']] ?? $r['exam_type']) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div style="text-align:right">
                <div style="font-size:1.75rem;font-weight:800;color:var(--primary);line-height:1"><?= number_format((float) ($r['net_score'] ?? 0), 2) ?></div>
                <div class="text-xs text-muted">Net</div>
            </div>
        </div>

        <div class="d-flex" style="gap:1.5rem;flex-wrap:wrap;padding:.75rem;background:var(--content-bg,#f8fafc);border-radius:.5rem;margin-bottom:.75rem">
            <div style="text-align:center">
                <div style="font-weight:700;color:#10b981"><?= (int) ($r['total_correct'] ?? 0) ?></div>
                <div class="text-xs text-muted">Doğru</div>
            </div>
            <div style="text-align:center">
                <div style="font-weight:700;color:#ef4444"><?= (int) ($r['total_wrong'] ?? 0) ?></div>
                <div class="text-xs text-muted">Yanlış</div>
            </div>
            <div style="text-align:center">
                <div style="font-weight:700;color:var(--text-muted)"><?= (int) ($r['total_empty'] ?? 0) ?></div>
                <div class="text-xs text-muted">Boş</div>
            </div>
            <?php if (!empty($r['raw_score'])): ?>
            <div style="text-align:center">
                <div style="font-weight:700;color:var(--text-primary)"><?= number_format((float) $r['raw_score'], 2) ?></div>
                <div class="text-xs text-muted">Puan</div>
            </div>
            <?php endif; ?>
            <?php if (!empty($r['percentile'])): ?>
            <div style="text-align:center">
                <div style="font-weight:700;color:#0891b2">%<?= number_format((float) $r['percentile'], 2) ?></div>
                <div class="text-xs text-muted">Yüzdelik</div>
            </div>
            <?php endif; ?>
            <?php if (!empty($r['overall_rank'])): ?>
            <div style="text-align:center">
                <div style="font-weight:700;color:#f59e0b"><?= (int) $r['overall_rank'] ?></div>
                <div class="text-xs text-muted">Genel Sıra</div>
            </div>
            <?php endif; ?>
            <?php if (!empty($r['class_rank'])): ?>
            <div style="text-align:center">
                <div style="font-weight:700;color:#8b5cf6"><?= (int) $r['class_rank'] ?></div>
                <div class="text-xs text-muted">Sınıf Sırası</div>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($subjects)): ?>
        <div>
            <div class="text-xs text-muted fw-600 mb-2" style="text-transform:uppercase;letter-spacing:.03em">Ders Bazlı D / Y / Net Kırılımı</div>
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
                    <?php foreach ($subjects as $s): ?>
                        <tr>
                            <td data-label="Ders" class="fw-600"><?= htmlspecialchars($s['subject_name']) ?></td>
                            <td data-label="Doğru" class="text-center fw-600 text-success"><?= (int) ($s['correct'] ?? 0) ?></td>
                            <td data-label="Yanlış" class="text-center fw-600 text-danger"><?= (int) ($s['wrong'] ?? 0) ?></td>
                            <td data-label="Boş" class="text-center text-muted"><?= (int) ($s['empty'] ?? 0) ?></td>
                            <td data-label="Net" class="text-right fw-700" style="color:var(--primary)"><?= number_format((float) ($s['net'] ?? 0), 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
