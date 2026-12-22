<?php /* Devamsızlık Özeti */ ?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Devamsızlık Özeti</h1>
        <div class="text-sm text-muted">
            <?= date('d.m.Y', strtotime($startDate)) ?> – <?= date('d.m.Y', strtotime($endDate)) ?>
        </div>
    </div>
    <?php if (!empty($atRisk)): ?>
    <span class="badge badge-red no-dot" style="font-size:.875rem;padding:.375rem .875rem">
        <?= count($atRisk) ?> öğrenci risk grubunda
    </span>
    <?php endif; ?>
</div>

<!-- Günlük Devamsızlık Arama Listesi -->
<div class="card mb-4">
    <div class="card-header d-flex align-center justify-between" style="flex-wrap:wrap;gap:.75rem">
        <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
            <h2 class="card-title" style="margin:0">Günlük Devamsızlık Arama Listesi</h2>
            <span class="badge <?= !empty($dailyAbsences) ? 'badge-red' : 'badge-green' ?> no-dot">
                <?= count($dailyAbsences ?? []) ?> kayıt · <?= date('d.m.Y', strtotime($selectedDay ?? date('Y-m-d'))) ?>
            </span>
        </div>
        <form method="GET" action="<?= $base ?>/panel/devamsizlik" class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
            <input type="hidden" name="baslangic" value="<?= htmlspecialchars($startDate) ?>">
            <input type="hidden" name="bitis" value="<?= htmlspecialchars($endDate) ?>">
            <input type="hidden" name="sinif" value="<?= (int) $classId ?>">
            <input type="hidden" name="esik" value="<?= (int) $threshold ?>">
            <input type="date" name="gun" value="<?= htmlspecialchars($selectedDay ?? date('Y-m-d')) ?>"
                   class="form-control" style="width:auto;min-height:34px;padding:.25rem .625rem"
                   onchange="this.form.submit()">
            <button type="submit" class="btn btn-secondary btn-sm">Göster</button>
        </form>
    </div>
    <?php if (empty($dailyAbsences)): ?>
        <div class="card-body text-sm text-muted">
            <?= date('d.m.Y', strtotime($selectedDay ?? date('Y-m-d'))) ?> tarihinde devamsız veya geç kalan öğrenci kaydı bulunmuyor.
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>Şube / Ders</th>
                    <th>Durum</th>
                    <th>Birincil Veli</th>
                    <th style="width:220px">Hızlı İletişim</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($dailyAbsences as $da):
                $isLate   = ($da['status'] === 'late');
                $phoneRaw = trim((string) ($da['guardian_phone'] ?? ''));
                $telHref  = $phoneRaw !== '' ? Phone::telHref($phoneRaw) : '';
                $timeStr  = !empty($da['time_start'])
                    ? date('H:i', strtotime($da['time_start'])) . (!empty($da['time_end']) ? '–' . date('H:i', strtotime($da['time_end'])) : '')
                    : '';
            ?>
                <tr>
                    <td data-label="Öğrenci">
                        <div class="fw-600 text-sm">
                            <a href="<?= $base ?>/panel/ogrenci/<?= (int) $da['student_id'] ?>?sekme=devamsizlik" style="color:inherit">
                                <?= htmlspecialchars($da['first_name'] . ' ' . $da['last_name']) ?>
                            </a>
                        </div>
                        <?php if (!empty($da['student_number'])): ?>
                        <div class="text-xs text-muted"><?= htmlspecialchars($da['student_number']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Şube / Ders" class="text-sm">
                        <div class="fw-600"><?= htmlspecialchars($da['class_name'] ?? '—') ?></div>
                        <div class="text-xs text-muted">
                            <?= htmlspecialchars($da['course_name'] ?? 'Ders') ?>
                            <?= $timeStr ? ' · ' . htmlspecialchars($timeStr) : '' ?>
                        </div>
                    </td>
                    <td data-label="Durum">
                        <?php if ($isLate): ?>
                        <span class="badge badge-amber no-dot">
                            Geç<?= !empty($da['late_minutes']) ? ' (' . (int) $da['late_minutes'] . ' dk)' : '' ?>
                        </span>
                        <?php else: ?>
                        <span class="badge badge-red no-dot">Gelmedi</span>
                        <?php endif; ?>
                        <?php if (!empty($da['note'])): ?>
                        <div class="text-xs text-muted" style="margin-top:.2rem"><?= htmlspecialchars($da['note']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Birincil Veli" class="text-sm">
                        <?php if (!empty($da['guardian_name'])): ?>
                            <div class="fw-600"><?= htmlspecialchars($da['guardian_name']) ?></div>
                            <div class="text-xs text-muted">
                                <?= !empty($da['guardian_relation']) ? htmlspecialchars($da['guardian_relation']) . ' · ' : '' ?>
                                <?= $phoneRaw !== '' ? htmlspecialchars(Phone::display($phoneRaw)) : 'Telefon yok' ?>
                            </div>
                        <?php else: ?>
                            <span class="text-muted text-xs">Aktif veli yok</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Hızlı İletişim">
                        <div class="d-flex align-center" style="gap:.375rem;flex-wrap:wrap">
                            <?php if ($telHref !== ''): ?>
                            <a href="tel:<?= htmlspecialchars($telHref) ?>" class="btn btn-secondary btn-sm" title="Veliyi Ara">
                                📞 Ara
                            </a>
                            <?php endif; ?>
                            <?php if (!empty($da['guardian_id']) && Auth::can('attendance_sms')): ?>
                            <form method="POST" action="<?= $base ?>/panel/devamsizlik/veli-bildir" style="margin:0"
                                  onsubmit="return confirm('<?= !empty($da['sms_at']) ? 'Bu ders için veliye SMS zaten gönderildi. Yeniden gönderilsin mi?' : 'Veliye devamsızlık SMS ve uygulama bildirimi gönderilsin mi?' ?>')">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="record_id" value="<?= (int) $da['record_id'] ?>">
                                <input type="hidden" name="baslangic" value="<?= htmlspecialchars($startDate) ?>">
                                <input type="hidden" name="bitis" value="<?= htmlspecialchars($endDate) ?>">
                                <input type="hidden" name="sinif" value="<?= (int) $classId ?>">
                                <input type="hidden" name="esik" value="<?= (int) $threshold ?>">
                                <input type="hidden" name="return_day" value="<?= htmlspecialchars($selectedDay ?? date('Y-m-d')) ?>">
                                <button type="submit" class="btn btn-<?= !empty($da['sms_at']) ? 'secondary' : 'primary' ?> btn-sm"><?= !empty($da['sms_at']) ? 'Tekrar gönder' : 'SMS Bildir' ?></button>
                            </form>
                            <?php elseif (empty($da['guardian_id'])): ?>
                            <span class="text-xs text-muted">Aktif veli yok</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($da['sms_at'])): ?>
                        <div class="text-xs text-muted" style="margin-top:.25rem">SMS gönderildi: <?= htmlspecialchars(dt_tr($da['sms_at'])) ?></div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Filtre -->
<form method="GET" action="<?= $base ?>/panel/devamsizlik" class="card mb-4" style="padding:1rem">
    <input type="hidden" name="gun" value="<?= htmlspecialchars($selectedDay ?? date('Y-m-d')) ?>">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:1;min-width:140px">
            <label class="form-label">Başlangıç</label>
            <input type="date" name="baslangic" value="<?= htmlspecialchars($startDate) ?>" class="form-control">
        </div>
        <div style="flex:1;min-width:140px">
            <label class="form-label">Bitiş</label>
            <input type="date" name="bitis" value="<?= htmlspecialchars($endDate) ?>" class="form-control">
        </div>
        <div style="flex:1;min-width:140px">
            <label class="form-label">Sınıf</label>
            <select name="sinif" class="form-control">
                <option value="0">Tüm Sınıflar</option>
                <?php foreach ($classes as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $classId == $c['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex:0;min-width:120px">
            <label class="form-label">Risk Eşiği (gün)</label>
            <input type="number" name="esik" value="<?= $threshold ?>" class="form-control"
                   min="1" max="60" style="width:80px">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filtrele</button>
        </div>
    </div>
</form>

<!-- Genel Özet Kartlar -->
<div class="stats-grid stats-grid-4" style="margin-bottom:1rem">
    <div class="stat-card green">
        <div class="stat-card-label">Toplam Katılım</div>
        <div class="stat-card-value"><?= $totals['present'] ?></div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">Toplam Devamsızlık</div>
        <div class="stat-card-value"><?= $totals['absent'] ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Geç Geliş</div>
        <div class="stat-card-value"><?= $totals['late'] ?></div>
    </div>
    <div class="stat-card blue">
        <div class="stat-card-label">Mazeretli</div>
        <div class="stat-card-value"><?= $totals['excused'] ?></div>
    </div>
</div>

<?php if (!empty($atRisk)): ?>
<!-- Risk Grubu -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Risk Grubu</h2>
        <span class="badge badge-red no-dot"><?= $threshold ?>+ gün devamsızlık</span>
    </div>
    <?php foreach (array_slice($atRisk, 0, 50) as $s):
        $total = max(1, $s['total_sessions']);
        $pct   = round($s['absent_count'] / $total * 100);
    ?>
    <div class="list-item">
        <div class="avatar avatar-sm avatar-amber"><?= strtoupper(mb_substr($s['first_name'],0,1)) ?></div>
        <div class="list-item-body">
            <div class="list-item-title">
                <a href="<?= $base ?>/panel/ogrenci/<?= $s['student_id'] ?>?sekme=devamsizlik" style="color:inherit">
                    <?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?>
                </a>
            </div>
            <div class="list-item-sub">
                <?= $s['class_name'] ? htmlspecialchars($s['class_name']).' · ' : '' ?>
                <strong class="text-danger"><?= (int) $s['absent_days'] ?> gün (<?= (int) $s['absent_count'] ?> ders)</strong>
                · devamsızlık %<?= $pct ?>
            </div>
        </div>
        <div class="list-item-right d-flex" style="gap:.375rem;align-items:center">
            <div style="width:60px">
                <div class="progress">
                    <div class="progress-bar red" style="width:<?= min(100,$pct) ?>%"></div>
                </div>
            </div>
            <a href="<?= $base ?>/panel/ogrenci/<?= $s['student_id'] ?>?sekme=devamsizlik"
               class="btn btn-secondary btn-sm">Profil</a>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if (count($atRisk) > 50): ?>
    <div class="card-body text-sm text-muted">İlk 50 öğrenci gösteriliyor; kalan <?= count($atRisk) - 50 ?> öğrenci aşağıdaki tabloda işaretli.</div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Tüm Öğrenciler Tablosu -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Öğrenci Bazlı Devamsızlık</h2>
        <span class="text-sm text-muted"><?= (int) $studentTotal ?> öğrenci</span>
    </div>
    <?php if (empty($students)): ?>
        <div class="empty-state">
            <p>Seçilen tarih aralığında yoklama verisi bulunamadı.</p>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>Sınıf</th>
                    <th class="text-center">Toplam Ders</th>
                    <th class="text-center">Katıldı</th>
                    <th class="text-center">Gelmedi</th>
                    <th class="text-center">Geç</th>
                    <th class="text-center">Mazeretli</th>
                    <th>Devam Oranı</th>
                    <th style="width:60px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($students as $s):
                $total  = max(1, $s['total_sessions']);
                $pct    = attendance_rate($s['present_count'], $s['late_count'], $total);
                $color  = $pct >= 80 ? 'green' : ($pct >= 60 ? 'amber' : 'red');
                $isRisk = $s['absent_days'] >= $threshold;
            ?>
                <tr <?= $isRisk ? 'style="background:rgba(239,68,68,.04)"' : '' ?>>
                    <td data-label="Öğrenci">
                        <div class="d-flex align-center" style="gap:.5rem">
                            <div class="avatar avatar-sm avatar-<?= $isRisk ? 'amber' : 'blue' ?>">
                                <?= strtoupper(mb_substr($s['first_name'],0,1)) ?>
                            </div>
                            <div>
                                <div class="fw-600 text-sm">
                                    <a href="<?= $base ?>/panel/ogrenci/<?= $s['student_id'] ?>?sekme=devamsizlik"
                                       style="color:inherit">
                                        <?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?>
                                    </a>
                                </div>
                                <?php if ($s['student_number']): ?>
                                <div class="text-xs text-muted"><?= htmlspecialchars($s['student_number']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td data-label="Sınıf" class="text-muted text-sm"><?= $s['class_name'] ? htmlspecialchars($s['class_name']) : '—' ?></td>
                    <td data-label="Toplam Ders" class="text-center text-muted"><?= $s['total_sessions'] ?></td>
                    <td data-label="Katıldı" class="text-center fw-600" style="color:var(--success)"><?= $s['present_count'] ?></td>
                    <td data-label="Gelmedi" class="text-center fw-700 <?= $isRisk ? 'text-danger' : '' ?>">
                        <?= $s['absent_count'] ?>
                        <?php if ($isRisk): ?>
                        <span class="badge badge-red no-dot" style="margin-left:.25rem;font-size:.65rem">!</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Geç" class="text-center text-muted"><?= $s['late_count'] ?></td>
                    <td data-label="Mazeretli" class="text-center text-muted"><?= $s['excused_count'] ?></td>
                    <td data-label="Devam Oranı">
                        <div class="d-flex align-center" style="gap:.5rem">
                            <div class="progress" style="width:60px">
                                <div class="progress-bar <?= $color ?>" style="width:<?= $pct ?>%"></div>
                            </div>
                            <span class="text-xs text-muted">%<?= $pct ?></span>
                        </div>
                    </td>
                    <td data-label="">
                        <a href="<?= $base ?>/panel/ogrenci/<?= $s['student_id'] ?>?sekme=devamsizlik"
                           class="btn btn-secondary btn-sm">Detay</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1):
        $pageUrl = static fn (int $p): string => $base . '/panel/devamsizlik?' . http_build_query(['gun' => $selectedDay, 'baslangic' => $startDate, 'bitis' => $endDate, 'sinif' => $classId, 'esik' => $threshold, 'sayfa' => $p]);
    ?>
    <div class="card-body d-flex align-center justify-between" style="gap:.5rem;flex-wrap:wrap">
        <span class="text-sm text-muted">Sayfa <?= (int) $page ?> / <?= (int) $pages ?></span>
        <div class="d-flex" style="gap:.5rem">
            <?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($pageUrl($page - 1)) ?>">← Önceki</a><?php endif; ?>
            <?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($pageUrl($page + 1)) ?>">Sonraki →</a><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
