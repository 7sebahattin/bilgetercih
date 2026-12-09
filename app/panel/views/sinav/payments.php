<?php /* Sınav Başvuru Takibi — Sınav Bazlı */ ?>
<?php
$statusMap = [
    'applied'          => ['Başvurdu',    'gray'],
    'payment_notified' => ['Bildirildi',  'amber'],
    'paid'             => ['Ödendi',      'green'],
    'cancelled'        => ['İptal',       'red'],
];
$typeLabels = ['YKS'=>'YKS','LGS'=>'LGS','Arasınıf'=>'Arasınıf','Deneme'=>'Deneme','Kazanim'=>'Kazanım'];
$typeColors = ['YKS'=>'purple','LGS'=>'blue','Arasınıf'=>'green','Deneme'=>'amber','Kazanim'=>'teal'];
// Print URL: sınav seçiliyse per-exam, seçilmemişse global (fallback)
$printBase = $selectedExam
    ? $base . '/panel/sinav/' . $selectedExam . '/yazdir'
    : $base . '/panel/sinav-yazdir';

// Excel indirme için filtre değişkenleri
$examTypeFilter = $examTypeFilter ?? 'all';
$paymentFilter = $paymentFilter ?? 'all';
?>

<style>
/* ── Mali veri maskeleme ── */
.fin-masked .fin-data {
    filter: blur(7px);
    user-select: none;
    pointer-events: none;
    transition: filter .2s;
}
.fin-masked .fin-col-header { opacity: .35 }
#finToggleBtn { min-width: 130px }
</style>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <!-- Sayfa Tab Navigasyonu -->
    <div class="d-flex" style="gap:0">
        <a href="<?= $base ?>/panel/sinavlar"
           style="padding:.55rem 2rem;font-weight:600;font-size:.9rem;border:2px solid #9f1239;border-right:1px solid #9f1239;border-radius:8px 0 0 8px;background:#fff;color:#9f1239;text-decoration:none">
            Sınavlar
        </a>
        <a href="<?= $base ?>/panel/sinav-odemeleri"
           style="padding:.55rem 2rem;font-weight:600;font-size:.9rem;border:2px solid #9f1239;border-left:1px solid #9f1239;border-radius:0 8px 8px 0;background:#9f1239;color:#fff;text-decoration:none">
            Sınav Başvuru Takibi
        </a>
    </div>
    
    <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
        <?php if ($selectedExam): ?>
        <button onclick="printSelected()" class="btn btn-secondary btn-sm" id="printSelBtn" style="display:none">
            Seçilileri Yazdır
        </button>
        <a href="<?= $printBase ?>" target="_blank" class="btn btn-sm"
           style="background:#1a2b4c;color:#fff;border:none">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Tümünü Yazdır
        </a>
        <?php endif; ?>
        <button type="button" onclick="openModal('smsModal')" class="btn btn-sm"
                style="background:#7c3aed;color:#fff;border:none;gap:.35rem">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            Mesaj Gönder
        </button>
        <?php if ($selectedExam): ?>
        <button type="button" onclick="openModal('excelModal')" class="btn btn-sm" style="background:#10b981;color:#fff;border:none;gap:.35rem">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="7 10 12 15 17 10"/>
                <line x1="12" y1="15" x2="12" y2="3"/>
            </svg>
            Excel İndir
        </button>
        <?php endif; ?>
        <button id="finToggleBtn" onclick="toggleFinancial()" class="btn btn-secondary btn-sm"
                title="Mali tutarları gizle / göster">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:5px;vertical-align:middle">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                <circle cx="12" cy="12" r="3"/>
            </svg>
            <span id="finToggleLabel">Gizle</span>
        </button>
    </div>
</div>

<!-- Sınav Bilgi Kartı — yalnızca sınav seçilince -->
<?php if ($selectedExam && $examDetail): ?>
<?php
$typeLabelsDetail = ['YKS'=>'YKS','LGS'=>'LGS','Arasınıf'=>'Arasınıf','Deneme'=>'Deneme','Kazanim'=>'Kazanım'];
$typeColorsDetail = ['YKS'=>'purple','LGS'=>'blue','Arasınıf'=>'green','Deneme'=>'amber','Kazanim'=>'teal'];
$tc = $typeColorsDetail[$examDetail['exam_type']] ?? 'gray';
?>
<div class="card mb-4">
    <div class="card-body" style="padding:1rem 1.25rem">
        <div class="d-flex align-start justify-between" style="flex-wrap:wrap;gap:.75rem;margin-bottom:.875rem">
            <div>
                <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
                    <span style="font-size:1.0625rem;font-weight:700"><?= htmlspecialchars($examDetail['title']) ?></span>
                    <span class="badge badge-<?= $tc ?> no-dot"><?= htmlspecialchars($typeLabelsDetail[$examDetail['exam_type']] ?? $examDetail['exam_type']) ?></span>
                </div>
            </div>
            <div style="display:flex;flex-direction:column;gap:.5rem">
                <a href="<?= $base ?>/panel/sinav/<?= $examDetail['id'] ?>" class="btn btn-secondary btn-sm">Sınav Detayı →</a>
                <button onclick="openModal('addAppModal')" class="btn btn-sm"
                        style="background:#9f1239;color:#fff;border:none">
                    + Başvuru Ekle
                </button>
            </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:.5rem 2rem;font-size:.875rem">
            <?php if ($examDetail['date_start']): ?>
            <div>
                <span class="text-muted">📅 Sınav Tarihi:</span>
                <strong style="margin-left:.25rem">
                    <?= date('d.m.Y', strtotime($examDetail['date_start'])) ?>
                    <?php if ($examDetail['date_end'] && $examDetail['date_end'] !== $examDetail['date_start']): ?>
                    — <?= date('d.m.Y', strtotime($examDetail['date_end'])) ?>
                    <?php endif; ?>
                </strong>
            </div>
            <?php endif; ?>
            <?php if ($examDetail['registration_open_at']): ?>
            <div>
                <span class="text-muted">🟢 Başvuru Açılış:</span>
                <strong style="margin-left:.25rem"><?= date('d.m.Y H:i', strtotime($examDetail['registration_open_at'])) ?></strong>
            </div>
            <?php endif; ?>
            <?php if ($examDetail['registration_close_at']): ?>
            <?php $regClose = strtotime($examDetail['registration_close_at']); $isExpired = $regClose < time(); ?>
            <div>
                <span class="text-muted">⏰ Son Başvuru:</span>
                <strong style="margin-left:.25rem;color:<?= $isExpired ? '#dc2626' : '#f59e0b' ?>">
                    <?= date('d.m.Y H:i', $regClose) ?>
                    <?= $isExpired ? ' (kapandı)' : '' ?>
                </strong>
            </div>
            <?php endif; ?>
            <?php if ($examDetail['max_participants']): ?>
            <div>
                <span class="text-muted">👥 Kontenjan:</span>
                <strong style="margin-left:.25rem"><?= (int)$examDetail['max_participants'] ?></strong>
            </div>
            <?php endif; ?>
        </div>
        <?php if (!empty($examFields)): ?>
        <div style="margin-top:.75rem;padding-top:.75rem;border-top:1px solid var(--border)">
            <span class="text-muted" style="font-size:.8125rem;font-weight:600">Oturumlar:</span>
            <div class="d-flex" style="gap:.375rem;flex-wrap:wrap;margin-top:.375rem">
                <?php foreach ($examFields as $ef): ?>
                <span style="background:var(--content-bg);border:1px solid var(--border);border-radius:6px;padding:.25rem .625rem;font-size:.8125rem">
                    <span style="font-weight:600"><?= htmlspecialchars($ef['field_name']) ?></span>
                    <span class="text-muted"> — <?= number_format((float)$ef['price'], 2) ?> ₺</span>
                </span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Özet Kartlar — yalnızca sınav seçilince -->
<?php if ($selectedExam): ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:1rem;margin-bottom:1.5rem">
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1rem">
            <div style="font-size:1.75rem;font-weight:700"><?= (int)$summary['total'] ?></div>
            <div class="text-sm text-muted">Toplam Başvuru</div>
        </div>
    </div>
    <?php foreach ($fieldCounts as $fc): ?>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1rem">
            <div style="font-size:1.75rem;font-weight:700;color:#2563eb"><?= (int)$fc['cnt'] ?></div>
            <div class="text-sm text-muted"><?= htmlspecialchars($fc['field_name']) ?> Başvurusu</div>
        </div>
    </div>
    <?php endforeach; ?>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1rem">
            <div style="font-size:1.75rem;font-weight:700;color:#f59e0b"><?= (int)$summary['notified'] ?></div>
            <div class="text-sm text-muted">Ödeme Bildirdi</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1rem">
            <div style="font-size:1.75rem;font-weight:700;color:#10b981"><?= (int)$summary['paid'] ?></div>
            <div class="text-sm text-muted">Ödendi</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1rem">
            <div style="font-size:1.75rem;font-weight:700;color:#6b7280"><?= (int)$summary['applied'] ?></div>
            <div class="text-sm text-muted">Bekleyen</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1rem">
            <div class="fin-data" style="font-size:1.25rem;font-weight:700;color:#10b981"><?= number_format((float)$summary['collected_amount'],2) ?> ₺</div>
            <div class="text-sm text-muted">Tahsil Edilen</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:1rem">
            <div class="fin-data" style="font-size:1.25rem;font-weight:700;color:#9f1239"><?= number_format((float)$summary['total_amount'],2) ?> ₺</div>
            <div class="text-sm text-muted">Toplam Tutar</div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Filtre -->
<div class="card mb-4" style="border:2px solid #ea580c">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/sinav-odemeleri"
              class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="flex:1;min-width:180px;margin:0">
                <label class="form-label" style="font-size:.75rem;color:#ea580c;font-weight:600">Öğrenci Ara</label>
                <input type="text" name="ara" class="form-control" placeholder="Ad, soyad, numara..."
                       value="<?= htmlspecialchars($search) ?>"
                       style="border-color:#ea580c">
            </div>
            <div class="form-group" style="min-width:200px;margin:0">
                <label class="form-label" style="font-size:.75rem;color:#ea580c;font-weight:600">Sınav</label>
                <select name="sinav" class="form-control" style="border-color:#ea580c">
                    <option value="" style="color:#000">Tüm Sınavlar</option>
                    <?php foreach ($exams as $ex): ?>
                    <option value="<?= $ex['id'] ?>" <?= $selectedExam===$ex['id']?'selected':'' ?> style="color:#000">
                        <?= htmlspecialchars($ex['title']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="min-width:140px;margin:0">
                <label class="form-label" style="font-size:.75rem;color:#ea580c;font-weight:600">Durum</label>
                <select name="durum" class="form-control" style="border-color:#ea580c">
                    <option value="">Tüm Durumlar</option>
                    <?php foreach ($statusMap as $sv => [$sl]): ?>
                    <option value="<?= $sv ?>" <?= $status===$sv?'selected':'' ?>><?= $sl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="margin:0;display:flex;gap:.375rem">
                <button type="submit" class="btn btn-sm" style="background:#ea580c;color:#fff;font-weight:600;border:none">Filtrele</button>
                <?php if ($search || $status || $selectedExam): ?>
                <a href="<?= $base ?>/panel/sinav-odemeleri" class="btn btn-sm" style="background:rgba(255,255,255,.2);color:#fff;border:1px solid rgba(255,255,255,.4)">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Tablo -->
<?php if (!$selectedExam): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
    </svg>
    <h3>Sınav seçin</h3>
    <p>Ödeme takibini görmek için yukarıdan bir sınav seçin.</p>
</div></div>
<?php elseif (empty($applications)): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>
    </svg>
    <h3>Başvuru bulunamadı</h3>
    <p>Bu sınav için henüz başvuru yapılmamış veya filtreyi değiştirin.</p>
</div></div>
<?php else: ?>

<div class="card">
    <div class="table-wrap">
        <table class="table" id="payTable">
            <thead>
                <tr>
                    <th style="width:36px">
                        <input type="checkbox" id="selectAll" title="Tümünü seç"
                               style="width:16px;height:16px;cursor:pointer" onchange="toggleAll(this)">
                    </th>
                    <th>Öğrenci</th>
                    <th>Sınav</th>
                    <th>Seçilen Alanlar</th>
                    <th class="fin-col-header">Tutar</th>
                    <th>Durum</th>
                    <th class="fin-col-header">Ödeme Bilgisi</th>
                    <th>Başvuru Tarihi</th>
                    <th style="width:130px">İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($applications as $a):
                [$aLabel, $aColor] = $statusMap[$a['status']] ?? [$a['status'], 'gray'];
                $tc = $typeColors[$a['exam_type']] ?? 'gray';
                $currentFieldIds = array_filter(array_map('intval', explode(',', $a['selected_field_ids'] ?? '')));
                $aJson = json_encode([
                    'id'        => $a['id'],
                    'name'      => $a['first_name'] . ' ' . $a['last_name'],
                    'examId'    => $a['exam_id'],
                    'examTitle' => $a['exam_title'],
                    'fields'    => $a['selected_fields'] ?? '—',
                    'amount'    => number_format((float)$a['total_amount'], 2),
                    'fieldIds'  => array_values($currentFieldIds),
                ], JSON_HEX_APOS | JSON_HEX_QUOT);
            ?>
            <tr>
                <td>
                    <input type="checkbox" class="row-check" value="<?= $a['id'] ?>"
                           style="width:16px;height:16px;cursor:pointer" onchange="updatePrintBtn()">
                </td>
                <td>
                    <a href="<?= $base ?>/panel/ogrenci/<?= $a['user_id'] ?>"
                       style="font-weight:600;color:inherit">
                        <?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name']) ?>
                    </a>
                    <?php if ($a['student_number']): ?>
                    <div class="text-xs text-muted"><?= htmlspecialchars($a['student_number']) ?></div>
                    <?php endif; ?>
                    <?php if ($a['class_name']): ?>
                    <div class="text-xs text-muted"><?= htmlspecialchars($a['class_name']) ?></div>
                    <?php endif; ?>
                </td>
                <td>
                    <div style="font-weight:600;font-size:.875rem">
                        <a href="<?= $base ?>/panel/sinav/<?= $a['exam_id'] ?>/basvurular" style="color:inherit">
                            <?= htmlspecialchars($a['exam_title']) ?>
                        </a>
                    </div>
                    <span class="badge badge-<?= $tc ?> no-dot" style="margin-top:.2rem">
                        <?= htmlspecialchars($typeLabels[$a['exam_type']] ?? $a['exam_type']) ?>
                    </span>
                </td>
                <td class="text-sm text-muted"><?= htmlspecialchars($a['selected_fields'] ?? '—') ?></td>
                <td class="text-sm nowrap fw-600 fin-data"><?= number_format((float)$a['total_amount'], 2) ?> ₺</td>
                <td>
                    <span class="badge badge-<?= $aColor ?> no-dot"><?= $aLabel ?></span>
                    <?php if ($a['status'] === 'payment_notified'): ?>
                    <div class="text-xs" style="color:#f59e0b;margin-top:.2rem">● Onay bekliyor</div>
                    <?php endif; ?>
                </td>
                <td class="text-xs text-muted fin-data" style="min-width:130px">
                    <?php if ($a['payment_method']): ?>
                    <?php $pmIcons=['Nakit'=>'💵','Kart'=>'💳','Havale'=>'🏦']; ?>
                    <div class="nowrap"><?= $pmIcons[$a['payment_method']] ?? '' ?> <?= htmlspecialchars($a['payment_method']) ?>
                        <?php if ($a['payment_date']): ?>· <?= date('d.m.Y', strtotime($a['payment_date'])) ?><?php endif; ?>
                    </div>
                    <?php if (!empty($a['collector_name'])): ?>
                    <div style="color:#9f1239">👤 <?= htmlspecialchars($a['collector_name']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($a['payment_time'])): ?>
                    <div style="color:#6b7280">🕐 <?= date('H:i', strtotime($a['payment_time'])) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($a['payment_note'])): ?>
                    <div style="color:#92400e;font-style:italic" title="<?= htmlspecialchars($a['payment_note']) ?>">
                        📝 <?= htmlspecialchars(mb_strimwidth($a['payment_note'], 0, 30, '…')) ?>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td class="text-xs text-muted nowrap"><?= date('d.m.Y H:i', strtotime($a['applied_at'])) ?></td>
                <td>
                    <div class="d-flex" style="gap:.375rem;flex-wrap:wrap">
                    <?php if ($a['status'] === 'applied'): ?>
                        <button class="btn btn-primary btn-sm"
                                onclick='openPayModal(<?= $aJson ?>)'>Ödeme Yap</button>
                    <?php elseif ($a['status'] === 'payment_notified'): ?>
                        <button class="btn btn-sm"
                                style="background:#f59e0b;color:#fff;border:none"
                                onclick='openApproveModal(<?= $aJson ?>)'>Talebi İşle</button>
                    <?php endif; ?>
                    <?php if ($a['status'] !== 'cancelled'): ?>
                        <button class="btn btn-secondary btn-sm"
                                onclick='openEditModal(<?= $aJson ?>)'>✏ Düzenle</button>
                    <?php else: ?>
                        <span class="text-xs text-muted">İptal</span>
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
    <span class="text-sm text-muted">Toplam <?= $total ?> başvuru</span>
    <div class="d-flex" style="gap:.375rem">
        <?php
        $qs    = array_filter(['ara'=>$search,'durum'=>$status,'sinav'=>$selectedExam?:'']);
        $qBase = $qs ? '?'.http_build_query($qs).'&sayfa=' : '?sayfa=';
        ?>
        <?php if ($page > 1): ?>
        <a href="<?= $qBase.($page-1) ?>" class="btn btn-secondary btn-sm">‹</a>
        <?php endif; ?>
        <?php for ($i=max(1,$page-2);$i<=min($totalPages,$page+2);$i++): ?>
        <a href="<?= $qBase.$i ?>" class="btn btn-sm <?= $i===$page?'btn-primary':'btn-secondary' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
        <a href="<?= $qBase.($page+1) ?>" class="btn btn-secondary btn-sm">›</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>

<!-- ════════════════════════════════════════════════════════
     MODAL 1: Ödeme Yap (applied)
     ════════════════════════════════════════════════════════ -->
<div id="payModal" class="modal-backdrop">
    <div class="modal" style="max-width:440px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Ödeme Kaydı</h3>
            <button class="modal-close" data-modal-close="payModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <table style="width:100%;border-collapse:collapse;font-size:.9rem">
                <tr><td style="padding:.4rem 0;color:#6b7280;width:110px">Öğrenci</td><td style="font-weight:600" id="pm1Name"></td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280">Sınav</td><td id="pm1Exam"></td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280">Sınav Türü</td><td id="pm1Fields"></td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280">Kayıtlı Tutar</td><td style="font-weight:700;color:#10b981;font-size:1.05rem" id="pm1Amount"></td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280;vertical-align:middle">Ödenecek Tutar</td><td>
                    <input type="number" id="pm1PaidAmount" step="0.01" min="0"
                           style="width:100%;border:1.5px solid #d1d5db;border-radius:6px;padding:.35rem .6rem;font-size:1rem;font-weight:700;color:#10b981;outline:none"
                           placeholder="0.00">
                    <div class="text-xs text-muted mt-1">Kısmi ödeme için tutarı değiştirebilirsiniz</div>
                </td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280;vertical-align:middle">Ödeme Türü</td><td>
                    <select id="pm1Method" style="width:100%;border:1.5px solid #d1d5db;border-radius:6px;padding:.35rem .6rem;font-size:.9rem;background:#fff;outline:none">
                        <option value="Nakit">💵 Nakit</option>
                        <option value="Kart">💳 Kredi/Banka Kartı</option>
                        <option value="Havale">🏦 Havale / EFT</option>
                    </select>
                </td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280;vertical-align:middle">Ödeme Tarihi</td><td>
                    <input type="date" id="pm1Date"
                           style="width:100%;border:1.5px solid #d1d5db;border-radius:6px;padding:.35rem .6rem;font-size:.9rem;outline:none">
                </td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280;vertical-align:top;padding-top:.55rem">Not</td><td>
                    <textarea id="pm1Note" rows="2"
                              style="width:100%;border:1.5px solid #d1d5db;border-radius:6px;padding:.35rem .6rem;font-size:.875rem;resize:vertical;outline:none"
                              placeholder="İsteğe bağlı açıklama..."></textarea>
                </td></tr>
            </table>
        </div>
        <form method="POST" id="payForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="status" value="paid">
            <input type="hidden" name="paid_amount"      id="pm1PaidAmountHidden">
            <input type="hidden" name="payment_method"   id="pm1MethodHidden">
            <input type="hidden" name="payment_date"     id="pm1DateHidden">
            <input type="hidden" name="payment_note"     id="pm1NoteHidden">
            <input type="hidden" name="_redirect" value="<?= $base ?>/panel/sinav-odemeleri">
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="payModal">İptal</button>
                <button type="submit" class="btn btn-primary" onclick="syncPayFields()">Ödemeyi Onayla</button>
            </div>
        </form>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════
     MODAL 2: Ödeme Talebi İşle (payment_notified)
     ════════════════════════════════════════════════════════ -->
<div id="approveModal" class="modal-backdrop">
    <div class="modal" style="max-width:440px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Ödeme Talebi</h3>
            <button class="modal-close" data-modal-close="approveModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.75rem;margin-bottom:1rem;font-size:.8125rem;color:#92400e">
                ⚠️ Öğrenci ödeme yaptığını bildirdi. Kontrol ettikten sonra onaylayın veya reddedin.
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:.9rem">
                <tr><td style="padding:.4rem 0;color:#6b7280;width:110px">Öğrenci</td><td style="font-weight:600" id="pm2Name"></td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280">Sınav</td><td id="pm2Exam"></td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280">Sınav Türü</td><td id="pm2Fields"></td></tr>
                <tr><td style="padding:.4rem 0;color:#6b7280">Toplam Ücret</td><td style="font-weight:700;color:#f59e0b;font-size:1.1rem" id="pm2Amount"></td></tr>
            </table>
        </div>
        <div class="modal-footer" style="gap:.5rem">
            <form method="POST" id="rejectForm" style="margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="status" value="applied">
                <input type="hidden" name="_redirect" value="<?= $base ?>/panel/sinav-odemeleri">
                <button type="submit" class="btn btn-sm" style="background:#dc2626;color:#fff;border:none">Reddet</button>
            </form>
            <form method="POST" id="approveForm" style="margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="status" value="paid">
                <input type="hidden" name="_redirect" value="<?= $base ?>/panel/sinav-odemeleri">
                <button type="submit" class="btn btn-primary btn-sm">Talebi Onayla</button>
            </form>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════
     MODAL 3: Başvuru Düzenle (tüm durumlar)
     ════════════════════════════════════════════════════════ -->
<div id="editModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Başvuru Düzenle</h3>
            <button class="modal-close" data-modal-close="editModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <table style="width:100%;border-collapse:collapse;font-size:.9rem;margin-bottom:.75rem">
                <tr><td style="padding:.3rem 0;color:#6b7280;width:110px">Öğrenci</td><td style="font-weight:600" id="pm3Name"></td></tr>
                <tr><td style="padding:.3rem 0;color:#6b7280">Sınav</td><td id="pm3Exam"></td></tr>
                <tr><td style="padding:.3rem 0;color:#6b7280">Mevcut Alanlar</td><td id="pm3Fields"></td></tr>
                <tr><td style="padding:.3rem 0;color:#6b7280">Mevcut Tutar</td><td style="font-weight:700;color:#10b981" id="pm3Amount"></td></tr>
            </table>

            <?php if (!empty($examFields)): ?>
            <div style="border-top:1px solid #e5e7eb;padding-top:.75rem">
                <div class="text-xs" style="font-weight:600;color:#374151;margin-bottom:.5rem">Oturumları Değiştir:</div>
                <div id="editFieldChecks" style="display:flex;flex-direction:column;gap:.375rem">
                    <?php foreach ($examFields as $ef): ?>
                    <label style="display:flex;align-items:center;gap:.625rem;padding:.5rem .75rem;border:1px solid #e5e7eb;border-radius:7px;cursor:pointer;font-size:.875rem">
                        <input type="checkbox" class="edit-field-cb" value="<?= $ef['id'] ?>"
                               data-price="<?= $ef['price'] ?>" onchange="editCalcTotal()"
                               style="width:16px;height:16px;flex-shrink:0">
                        <span style="flex:1;font-weight:500"><?= htmlspecialchars($ef['field_name']) ?></span>
                        <span style="color:#9f1239;font-weight:600"><?= number_format($ef['price'],2) ?> ₺</span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div id="editTotal" style="margin-top:.5rem;font-size:.875rem;font-weight:700;color:#10b981"></div>
            </div>
            <?php endif; ?>
        </div>
        <div style="display:flex;gap:.5rem;padding:1rem 1.25rem;border-top:1px solid #e5e7eb;flex-wrap:wrap">
            <?php if (!empty($examFields)): ?>
            <form method="POST" id="editFieldsForm" style="flex:1;margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="_redirect" value="/panel/sinav-odemeleri?sinav=<?= $selectedExam ?>">
                <button type="submit" class="btn btn-primary btn-sm" style="width:100%"
                        onclick="return prepareEditFields()">Alanları Güncelle</button>
            </form>
            <?php endif; ?>
            <form method="POST" id="payResetForm" style="margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="status" value="applied">
                <input type="hidden" name="_redirect" value="/panel/sinav-odemeleri?sinav=<?= $selectedExam ?>">
                <button type="submit" class="btn btn-sm" style="background:#f59e0b;color:#fff;border:none"
                        onclick="return confirm('Ödeme kaydı sıfırlansın mı?')">
                    Ödemeyi Sıfırla
                </button>
            </form>
            <form method="POST" id="deleteAppForm" style="margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="_redirect" value="/panel/sinav-odemeleri?sinav=<?= $selectedExam ?>">
                <button type="submit" class="btn btn-sm" style="background:#dc2626;color:#fff;border:none"
                        onclick="return confirm('Başvuruyu tamamen silmek istediğinize emin misiniz?')">
                    Başvuruyu Sil
                </button>
            </form>
            <button type="button" class="btn btn-secondary btn-sm" data-modal-close="editModal">Kapat</button>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════
     MODAL: Başvuru Ekle
     ════════════════════════════════════════════════════════ -->
<?php if ($selectedExam): ?>
<div id="addAppModal" class="modal-backdrop">
    <div class="modal" style="max-width:560px;width:100%;max-height:90vh;overflow-y:auto">
        <div class="modal-header">
            <h3 class="modal-title">Başvuru Ekle</h3>
            <button class="modal-close" data-modal-close="addAppModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>

        <!-- Sekmeler -->
        <div style="display:flex;border-bottom:2px solid #e5e7eb;margin:0 1.25rem">
            <button id="tabExistingBtn" onclick="switchTab('existing')"
                    style="padding:.6rem 1rem;border:none;background:none;font-weight:600;color:#9f1239;border-bottom:2px solid #9f1239;margin-bottom:-2px;cursor:pointer;font-size:.875rem">
                Kayıttan Ekle
            </button>
            <button id="tabManualBtn" onclick="switchTab('manual')"
                    style="padding:.6rem 1rem;border:none;background:none;font-weight:600;color:#9ca3af;border-bottom:2px solid transparent;margin-bottom:-2px;cursor:pointer;font-size:.875rem">
                Manuel Ekle
            </button>
        </div>

        <!-- SEKME 1: Kayıttan Ekle -->
        <div id="tabExisting" style="padding:1.25rem">
            <div style="margin-bottom:.75rem">
                <label class="form-label" style="font-size:.8rem">Öğrenci Ara (Ad, TC, Telefon)</label>
                <input type="text" id="studentSearch" class="form-control"
                       placeholder="En az 2 karakter yazın..." autocomplete="off"
                       oninput="debounceSearch(this.value)">
            </div>
            <div id="searchResults" style="min-height:60px"></div>
            <div id="selectedStudentBox" style="display:none;background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:.75rem;margin-top:.75rem;font-size:.875rem">
                <div style="font-weight:600;color:#166534" id="selectedStudentName"></div>
                <div class="text-xs text-muted" id="selectedStudentInfo"></div>
                <input type="hidden" id="selectedStudentId">
            </div>
        </div>

        <!-- SEKME 2: Manuel Ekle -->
        <div id="tabManual" style="display:none;padding:1.25rem">
            <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:8px;padding:.6rem .75rem;margin-bottom:1rem;font-size:.8125rem;color:#92400e">
                💡 <strong>Giriş bilgileri:</strong> TC No = kullanıcı adı &nbsp;|&nbsp; Şifre = telefonun son 4 hanesi
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
                <div class="form-group" style="margin:0">
                    <label class="form-label" style="font-size:.8rem">Ad <span style="color:red">*</span></label>
                    <input type="text" id="mFirstName" class="form-control cap-name" placeholder="Ad" style="text-transform:uppercase">
                </div>
                <div class="form-group" style="margin:0">
                    <label class="form-label" style="font-size:.8rem">Soyad <span style="color:red">*</span></label>
                    <input type="text" id="mLastName" class="form-control cap-name" placeholder="Soyad" style="text-transform:uppercase">
                </div>
                <div class="form-group" style="margin:0">
                    <label class="form-label" style="font-size:.8rem">TC Kimlik No <span style="color:red">*</span></label>
                    <input type="text" id="mTcNo" class="form-control" placeholder="11 hane" maxlength="11">
                </div>
                <div class="form-group" style="margin:0">
                    <label class="form-label" style="font-size:.8rem">Telefon <span style="color:red">*</span></label>
                    <input type="text" id="mPhone" class="form-control" placeholder="05XX XXX XX XX">
                </div>
            </div>

            <!-- Ek Bilgiler (gizli / aç-kapat) -->
            <button type="button" onclick="toggleEkBilgiler()" id="ekBilgilerToggle"
                    style="display:flex;align-items:center;gap:.4rem;background:none;border:none;color:#9f1239;font-size:.8125rem;font-weight:600;cursor:pointer;margin-top:1rem;padding:0">
                <svg id="ekBilgilerArrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="transition:transform .2s"><polyline points="9 18 15 12 9 6"/></svg>
                Ek Bilgiler (isteğe bağlı)
            </button>
            <div id="ekBilgilerPanel" style="display:none;margin-top:.75rem;padding:.75rem;background:#f9fafb;border-radius:8px;border:1px solid #e5e7eb">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.625rem">
                    <div class="form-group" style="margin:0;grid-column:1/-1">
                        <label class="form-label" style="font-size:.75rem">E-posta</label>
                        <input type="email" id="mEmail" class="form-control" placeholder="ornek@mail.com">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label" style="font-size:.75rem">Doğum Tarihi</label>
                        <input type="date" id="mBirthDate" class="form-control">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label" style="font-size:.75rem">Cinsiyet</label>
                        <select id="mGender" class="form-control">
                            <option value="">Seçin</option>
                            <option value="male">Erkek</option>
                            <option value="female">Kız</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label" style="font-size:.75rem">Okul Adı</label>
                        <input type="text" id="mSchoolName" class="form-control cap-name" placeholder="Okul adı" style="text-transform:uppercase">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label" style="font-size:.75rem">Sınıf</label>
                        <select id="mSchoolGrade" class="form-control">
                            <option value="">Seçin</option>
                            <option value="9">9</option>
                            <option value="10">10</option>
                            <option value="11">11</option>
                            <option value="12">12</option>
                            <option value="MEZUN">Mezun</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label" style="font-size:.75rem">Şube</label>
                        <input type="text" id="mBranch" class="form-control" placeholder="A, B, C...">
                    </div>
                    <div class="form-group" style="margin:0;grid-column:1/-1">
                        <label class="form-label" style="font-size:.75rem">Adres</label>
                        <input type="text" id="mAddress" class="form-control">
                    </div>
                    <div class="form-group" style="margin:0;grid-column:1/-1">
                        <label class="form-label" style="font-size:.75rem">Not / Açıklama</label>
                        <textarea id="mNotes" class="form-control" rows="2" placeholder="İsteğe bağlı..."></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sınav Alanları (her iki sekme için ortak) -->
        <?php if (!empty($examFields)): ?>
        <div style="padding:0 1.25rem 1rem">
            <label class="form-label" style="font-size:.8rem;font-weight:600">Sınav Oturumları</label>
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.375rem">
                <?php foreach ($examFields as $ef): ?>
                <label style="display:flex;align-items:center;gap:.375rem;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:6px;padding:.4rem .75rem;cursor:pointer;font-size:.875rem">
                    <input type="checkbox" class="addapp-field" value="<?= $ef['id'] ?>"
                           data-price="<?= $ef['price'] ?>" onchange="calcTotal()">
                    <?= htmlspecialchars($ef['field_name']) ?>
                    <span style="color:#9f1239;font-weight:600"><?= number_format($ef['price'],2) ?> ₺</span>
                </label>
                <?php endforeach; ?>
            </div>
            <div id="addAppTotal" style="margin-top:.5rem;font-weight:700;color:#10b981;font-size:.9rem"></div>
        </div>
        <?php endif; ?>

        <!-- Footer -->
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close="addAppModal">İptal</button>
            <button type="button" class="btn btn-sm" onclick="submitAddApp()"
                    style="background:#9f1239;color:#fff;border:none;padding:.5rem 1.25rem;border-radius:6px;font-weight:600">
                Başvuruyu Kaydet
            </button>
        </div>
    </div>
</div>

<!-- Gizli form (submit için) -->
<form id="addAppForm" method="POST"
      action="<?= $base ?>/panel/sinav/<?= $selectedExam ?>/basvuru-ekle" style="display:none">
    <?= CSRF::field() ?>
    <input type="hidden" name="add_type"   id="addAppType">
    <input type="hidden" name="student_id" id="addAppStudentId">
    <input type="hidden" name="first_name" id="addAppFirstName">
    <input type="hidden" name="last_name"  id="addAppLastName">
    <input type="hidden" name="tc_no"      id="addAppTcNo">
    <input type="hidden" name="phone"      id="addAppPhone">
    <input type="hidden" name="email"      id="addAppEmail">
    <input type="hidden" name="birth_date" id="addAppBirthDate">
    <input type="hidden" name="gender"     id="addAppGender">
    <input type="hidden" name="school_name"  id="addAppSchoolName">
    <input type="hidden" name="school_grade" id="addAppSchoolGrade">
    <input type="hidden" name="branch"     id="addAppBranch">
    <input type="hidden" name="city"       id="addAppCity">
    <input type="hidden" name="district"   id="addAppDistrict">
    <input type="hidden" name="address"    id="addAppAddress">
    <input type="hidden" name="notes"      id="addAppNotes">
    <!-- field_ids dinamik eklenir -->
</form>
<?php endif; ?>

<script>
const BASE = '<?= $base ?>';

function getActionUrl(examId, appId) {
    return BASE + '/panel/sinav/' + examId + '/basvuru/' + appId + '/durum';
}

function setModalData(prefix, data) {
    document.getElementById(prefix + 'Name').textContent   = data.name;
    document.getElementById(prefix + 'Exam').textContent   = data.examTitle;
    document.getElementById(prefix + 'Fields').textContent = data.fields;
    document.getElementById(prefix + 'Amount').textContent = data.amount + ' ₺';
}

function openPayModal(data) {
    setModalData('pm1', data);
    document.getElementById('payForm').action = getActionUrl(data.examId, data.id);
    document.getElementById('pm1PaidAmount').value = data.amount.replace(',','.');
    document.getElementById('pm1Method').value = 'Nakit';
    document.getElementById('pm1Date').value = new Date().toISOString().slice(0,10);
    document.getElementById('pm1Note').value = '';
    openModal('payModal');
}

function syncPayFields() {
    document.getElementById('pm1PaidAmountHidden').value = document.getElementById('pm1PaidAmount').value;
    document.getElementById('pm1MethodHidden').value     = document.getElementById('pm1Method').value;
    document.getElementById('pm1DateHidden').value       = document.getElementById('pm1Date').value;
    document.getElementById('pm1NoteHidden').value       = document.getElementById('pm1Note').value;
}

function openApproveModal(data) {
    setModalData('pm2', data);
    const url = getActionUrl(data.examId, data.id);
    document.getElementById('approveForm').action = url;
    document.getElementById('rejectForm').action  = url;
    openModal('approveModal');
}

function openEditModal(data) {
    document.getElementById('pm3Name').textContent   = data.name;
    document.getElementById('pm3Exam').textContent   = data.examTitle;
    document.getElementById('pm3Fields').textContent = data.fields;
    document.getElementById('pm3Amount').textContent = data.amount + ' ₺';

    // Alan checkboxları — mevcut seçilenleri işaretle
    const selectedIds = (data.fieldIds || []).map(Number);
    document.querySelectorAll('.edit-field-cb').forEach(cb => {
        cb.checked = selectedIds.includes(Number(cb.value));
    });
    editCalcTotal();

    // Form action'ları
    const fieldUrl  = BASE + '/panel/sinav/' + data.examId + '/basvuru/' + data.id + '/alan-guncelle';
    const statusUrl = getActionUrl(data.examId, data.id);
    const deleteUrl = BASE + '/panel/sinav/' + data.examId + '/basvuru/' + data.id + '/sil';
    const ef = document.getElementById('editFieldsForm');
    if (ef) ef.action = fieldUrl;
    document.getElementById('payResetForm').action  = statusUrl;
    document.getElementById('deleteAppForm').action = deleteUrl;

    openModal('editModal');
}

function editCalcTotal() {
    let total = 0;
    document.querySelectorAll('.edit-field-cb:checked').forEach(cb => {
        total += parseFloat(cb.dataset.price || 0);
    });
    const el = document.getElementById('editTotal');
    if (el) el.textContent = total > 0 ? 'Yeni Toplam: ' + total.toFixed(2) + ' ₺' : '';
}

function prepareEditFields() {
    const form = document.getElementById('editFieldsForm');
    form.querySelectorAll('input[name="field_ids[]"]').forEach(el => el.remove());
    const checked = document.querySelectorAll('.edit-field-cb:checked');
    if (!checked.length) { alert('En az bir oturum seçmelisiniz.'); return false; }
    checked.forEach(cb => {
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = 'field_ids[]'; inp.value = cb.value;
        form.appendChild(inp);
    });
    return true;
}

// ── Checkbox / Yazdırma ──────────────────────────────────────────
function toggleAll(master) {
    document.querySelectorAll('.row-check').forEach(cb => cb.checked = master.checked);
    updatePrintBtn();
}

function updatePrintBtn() {
    const checked = document.querySelectorAll('.row-check:checked').length;
    document.getElementById('printSelBtn').style.display = checked > 0 ? 'inline-flex' : 'none';
}

function printSelected() {
    const ids = [...document.querySelectorAll('.row-check:checked')].map(cb => cb.value);
    if (!ids.length) return;
    const printUrl = '<?= $printBase ?>';
    window.open(printUrl + '?ids=' + ids.join(','), '_blank');
}

// ── Başvuru Ekle — Sekme ────────────────────────────────────────
let currentTab = 'existing';

function switchTab(tab) {
    currentTab = tab;
    document.getElementById('tabExisting').style.display = tab === 'existing' ? 'block' : 'none';
    document.getElementById('tabManual').style.display   = tab === 'manual'   ? 'block' : 'none';
    document.getElementById('tabExistingBtn').style.color        = tab === 'existing' ? '#9f1239' : '#9ca3af';
    document.getElementById('tabExistingBtn').style.borderBottomColor = tab === 'existing' ? '#9f1239' : 'transparent';
    document.getElementById('tabManualBtn').style.color          = tab === 'manual'   ? '#9f1239' : '#9ca3af';
    document.getElementById('tabManualBtn').style.borderBottomColor   = tab === 'manual'   ? '#9f1239' : 'transparent';
}

// ── Ad/Soyad otomatik büyük harf ────────────────────────────────
document.querySelectorAll('.cap-name').forEach(function(el) {
    el.addEventListener('input', function() {
        const pos = this.selectionStart;
        this.value = this.value.toLocaleUpperCase('tr-TR');
        this.setSelectionRange(pos, pos);
    });
    el.addEventListener('blur', function() {
        this.value = this.value.toLocaleUpperCase('tr-TR');
    });
});

// ── Ek Bilgiler aç/kapat ────────────────────────────────────────
function toggleEkBilgiler() {
    const panel = document.getElementById('ekBilgilerPanel');
    const arrow = document.getElementById('ekBilgilerArrow');
    const open  = panel.style.display === 'none';
    panel.style.display = open ? 'block' : 'none';
    arrow.style.transform = open ? 'rotate(90deg)' : '';
}

// ── Tutar Hesapla ───────────────────────────────────────────────
function calcTotal() {
    let total = 0;
    document.querySelectorAll('.addapp-field:checked').forEach(cb => {
        total += parseFloat(cb.dataset.price || 0);
    });
    const el = document.getElementById('addAppTotal');
    if (el) el.textContent = total > 0 ? 'Toplam: ' + total.toFixed(2) + ' ₺' : '';
}

// ── Öğrenci Arama (debounce) ────────────────────────────────────
let searchTimer;
function debounceSearch(val) {
    clearTimeout(searchTimer);
    if (val.length < 2) {
        document.getElementById('searchResults').innerHTML = '';
        return;
    }
    searchTimer = setTimeout(() => doSearch(val), 350);
}

function doSearch(q) {
    const res = document.getElementById('searchResults');
    res.innerHTML = '<div class="text-xs text-muted" style="padding:.5rem">Aranıyor...</div>';
    fetch(BASE + '/panel/sinav/ogrenci-ara?q=' + encodeURIComponent(q))
        .then(r => r.json())
        .then(data => {
            if (!data.length) {
                res.innerHTML = '<div class="text-xs text-muted" style="padding:.5rem">Sonuç bulunamadı.</div>';
                return;
            }
            res.innerHTML = data.map(s => `
                <div onclick='selectStudent(${JSON.stringify(s)})'
                     style="padding:.5rem .75rem;border-bottom:1px solid #f3f4f6;cursor:pointer;font-size:.875rem;border-radius:6px"
                     onmouseover="this.style.background='#f0f9ff'" onmouseout="this.style.background=''">
                    <span style="font-weight:600">${s.first_name} ${s.last_name}</span>
                    <span class="text-xs text-muted" style="margin-left:.5rem">TC: ${s.tc_no||'—'}</span>
                    <span class="text-xs text-muted" style="margin-left:.5rem">Tel: ${s.phone||'—'}</span>
                    ${s.class_name ? `<span class="text-xs text-muted" style="margin-left:.5rem">Sınıf: ${s.class_name}</span>` : ''}
                </div>
            `).join('');
        })
        .catch(() => { res.innerHTML = '<div class="text-xs" style="color:red;padding:.5rem">Hata oluştu.</div>'; });
}

function selectStudent(s) {
    document.getElementById('selectedStudentId').value = s.id;
    document.getElementById('selectedStudentName').textContent = s.first_name + ' ' + s.last_name;
    document.getElementById('selectedStudentInfo').textContent =
        'TC: ' + (s.tc_no||'—') + '  |  Tel: ' + (s.phone||'—') + (s.class_name ? '  |  Sınıf: '+s.class_name : '');
    document.getElementById('selectedStudentBox').style.display = 'block';
    document.getElementById('searchResults').innerHTML = '';
    document.getElementById('studentSearch').value = '';
}

// ── Form Gönder ─────────────────────────────────────────────────
function submitAddApp() {
    const form = document.getElementById('addAppForm');

    // Önceki dinamik field_ids temizle
    form.querySelectorAll('input[name="field_ids[]"]').forEach(el => el.remove());

    if (currentTab === 'existing') {
        const sid = document.getElementById('selectedStudentId').value;
        if (!sid) { alert('Lütfen listeden bir öğrenci seçin.'); return; }
        document.getElementById('addAppType').value      = 'existing';
        document.getElementById('addAppStudentId').value = sid;
    } else {
        const fn    = document.getElementById('mFirstName').value.trim();
        const ln    = document.getElementById('mLastName').value.trim();
        const tc    = document.getElementById('mTcNo').value.trim();
        const phone = document.getElementById('mPhone').value.trim();
        if (!fn || !ln || !tc || !phone) { alert('Ad, Soyad, TC No ve Telefon zorunludur.'); return; }
        document.getElementById('addAppType').value        = 'manual';
        document.getElementById('addAppFirstName').value  = fn;
        document.getElementById('addAppLastName').value   = ln;
        document.getElementById('addAppTcNo').value       = tc;
        document.getElementById('addAppPhone').value      = phone;
        document.getElementById('addAppEmail').value      = document.getElementById('mEmail').value;
        document.getElementById('addAppBirthDate').value  = document.getElementById('mBirthDate')?.value||'';
        document.getElementById('addAppGender').value     = document.getElementById('mGender')?.value||'';
        document.getElementById('addAppSchoolName').value = document.getElementById('mSchoolName')?.value||'';
        document.getElementById('addAppSchoolGrade').value= document.getElementById('mSchoolGrade')?.value||'';
        document.getElementById('addAppBranch').value     = document.getElementById('mBranch')?.value||'';
        document.getElementById('addAppCity').value       = document.getElementById('mCity')?.value||'';
        document.getElementById('addAppDistrict').value   = document.getElementById('mDistrict')?.value||'';
        document.getElementById('addAppAddress').value    = document.getElementById('mAddress')?.value||'';
        document.getElementById('addAppNotes').value      = document.getElementById('mNotes')?.value||'';
    }

    // Sınav alanları
    document.querySelectorAll('.addapp-field:checked').forEach(cb => {
        const inp = document.createElement('input');
        inp.type  = 'hidden';
        inp.name  = 'field_ids[]';
        inp.value = cb.value;
        form.appendChild(inp);
    });

    form.submit();
}

// ── Mali Veri Gizle / Göster ────────────────────────────────────
(function initFinancialToggle() {
    const LS_KEY = 'payFinMasked';
    const btn    = document.getElementById('finToggleBtn');
    const wrap   = document.querySelector('.panel-main') || document.body;

    const eyeOpen  = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
    const eyeClosed = '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>';
    const svgWrap = (paths) =>
        '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:5px;vertical-align:middle">' + paths + '</svg>';

    function apply(masked) {
        const label = document.getElementById('finToggleLabel');
        const svg   = btn.querySelector('svg');
        if (masked) {
            wrap.classList.add('fin-masked');
            if (label) label.textContent = 'Göster';
            if (svg) svg.innerHTML = eyeClosed;
            btn.style.background  = '#fef9c3';
            btn.style.borderColor = '#fbbf24';
            btn.style.color       = '#92400e';
        } else {
            wrap.classList.remove('fin-masked');
            if (label) label.textContent = 'Gizle';
            if (svg) svg.innerHTML = eyeOpen;
            btn.style.background  = '';
            btn.style.borderColor = '';
            btn.style.color       = '';
        }
    }

    // Sayfa yüklenince kaydedilmiş tercihi uygula (varsayılan: gizli)
    apply(localStorage.getItem(LS_KEY) !== '0');

    window.toggleFinancial = function () {
        const nowMasked = !wrap.classList.contains('fin-masked');
        localStorage.setItem(LS_KEY, nowMasked ? '1' : '0');
        apply(nowMasked);
    };
})();
</script>

<!-- ══════════════════════════════════════════════════════════════
     SMS / WHATSAPP MESAJ GÖNDER MODAL
══════════════════════════════════════════════════════════════ -->
<div id="smsModal" class="modal-backdrop">
<div class="modal" style="max-width:640px;width:100%">
    <div class="modal-header" style="background:#7c3aed;color:#fff;border-radius:8px 8px 0 0">
        <h3 class="modal-title" style="color:#fff">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:6px"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            SMS / WhatsApp Mesaj Gönder
        </h3>
        <button type="button" class="modal-close" data-modal-close="smsModal" style="color:#fff">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>
    <div class="modal-body" style="display:flex;flex-direction:column;gap:1.1rem">

        <!-- 1. Sınav Seç -->
        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Sınav</label>
            <select id="smsExamId" class="form-control" onchange="loadSmsFields()">
                <option value="">— Sınav Seçin —</option>
                <?php foreach ($exams as $ex): ?>
                <option value="<?= $ex['id'] ?>"
                    <?= $selectedExam == $ex['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($ex['title']) ?> (<?= htmlspecialchars($ex['exam_type']) ?>)
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- 2. Filtre -->
        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Filtre — Kimler?</label>
            <div id="smsFilterWrap" style="display:flex;flex-wrap:wrap;gap:.5rem .75rem">
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsFilter" value="all" checked> Tümü
                </label>
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsFilter" value="paid"> Ödeme Yapanlar
                </label>
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsFilter" value="pending"> Bekleyen Ödemeler
                </label>
                <!-- Alan bazlı filtreler JS ile eklenir -->
            </div>
            <div id="smsFilterCount" class="text-xs text-muted" style="margin-top:.4rem"></div>
        </div>

        <!-- 3. Kime -->
        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Kime Gönderilsin?</label>
            <div style="display:flex;gap:1.25rem;flex-wrap:wrap">
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsKime" value="ogrenci" checked> Öğrenci
                </label>
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsKime" value="veli"> Veli
                </label>
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsKime" value="her_ikisi"> Her İkisi
                </label>
            </div>
        </div>

        <!-- 4. Kanal -->
        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Kanal</label>
            <div style="display:flex;gap:1.25rem;flex-wrap:wrap">
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsKanal" value="sms" checked>
                    <span>📱 SMS</span>
                </label>
                <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="radio" name="smsKanal" value="whatsapp">
                    <span>💬 WhatsApp</span>
                </label>
            </div>
        </div>

        <!-- 5. Mesaj -->
        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Mesaj</label>

            <!-- Hazır Şablonlar -->
            <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.6rem">
                <span class="text-xs text-muted" style="align-self:center;margin-right:.2rem">Hazır:</span>
                <button type="button" class="btn btn-sm btn-secondary" style="font-size:.75rem;padding:.3rem .7rem"
                    onclick="setSmsTemplate('payment_reminder')">Ödeme Hatırlatma</button>
                <button type="button" class="btn btn-sm btn-secondary" style="font-size:.75rem;padding:.3rem .7rem"
                    onclick="setSmsTemplate('exam_registration')">Sınav Kayıt Onayı</button>
                <button type="button" class="btn btn-sm btn-secondary" style="font-size:.75rem;padding:.3rem .7rem"
                    onclick="setSmsTemplate('announcement')">Genel Duyuru</button>
                <button type="button" class="btn btn-sm btn-secondary" style="font-size:.75rem;padding:.3rem .7rem"
                    onclick="clearSmsMsg()">✏ El ile Yaz</button>
            </div>

            <textarea id="smsMsgText" class="form-control" rows="4"
                      placeholder="Mesaj metni... ({ogrenci}, {veli}, {sinav}, {tarih}, {tutar} değişkenlerini kullanabilirsiniz)"
                      oninput="updateSmsCounter(this)"></textarea>
            <div style="display:flex;justify-content:space-between;margin-top:.3rem">
                <span class="text-xs text-muted" id="smsCounterInfo">0 karakter</span>
                <span class="text-xs text-muted">Değişkenler: <code>{ogrenci}</code> <code>{sinav}</code> <code>{tarih}</code> <code>{tutar}</code> <code>{veli}</code></span>
            </div>
        </div>

        <!-- Sonuç -->
        <div id="smsResult" style="display:none;border-radius:8px;padding:.75rem 1rem;font-size:.875rem"></div>

    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-modal-close="smsModal">Kapat</button>
        <button type="button" id="smsSendBtn" class="btn"
                style="background:#7c3aed;color:#fff;border:none;min-width:130px"
                onclick="sendExamSms()">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
            Gönder
        </button>
    </div>
</div>
</div>

<script>
(function() {
    const CSRF = '<?= CSRF::token() ?>';
    const BASE  = '<?= $base ?>';

    // Sınav değiştiğinde alan bazlı filtreleri yükle
    window.loadSmsFields = function() {
        const examId = document.getElementById('smsExamId').value;
        // Eski alan radyolarını temizle
        document.querySelectorAll('[data-sms-field]').forEach(el => el.parentElement.remove());
        document.getElementById('smsFilterCount').textContent = '';

        if (!examId) return;

        fetch(BASE + '/panel/sinav/' + examId + '/alanlar-json')
            .then(r => r.json())
            .then(fields => {
                const wrap = document.getElementById('smsFilterWrap');
                fields.forEach(f => {
                    const lbl = document.createElement('label');
                    lbl.style.cssText = 'display:flex;align-items:center;gap:.35rem;cursor:pointer';
                    lbl.innerHTML = `<input type="radio" name="smsFilter" value="field_${f.id}" data-sms-field="1"> ${f.field_name} Başvuranlar`;
                    wrap.appendChild(lbl);
                });
            })
            .catch(() => {});
    };

    // Karakter sayacı
    window.updateSmsCounter = function(el) {
        const len = el.value.length;
        const sms = Math.ceil(len / 160) || 1;
        document.getElementById('smsCounterInfo').textContent =
            len + ' karakter · ~' + sms + ' SMS';
    };

    // Hazır şablon yükle
    const templates = {
        payment_reminder:   'Sayın {veli}, {ogrenci} adlı öğrencimizin {sinav} sınavına ait ödeme beklenmektedir. Tutar: {tutar}. Bilge Tercih Eğitim Kurumu',
        exam_registration:  'Sayın {veli}, {ogrenci} adlı öğrencimiz {sinav} sınavına başarıyla kaydedilmiştir. Sınav tarihi: {tarih}. Bilge Tercih Eğitim Kurumu',
        announcement:       'Bilge Tercih: {sinav} sınavına ilişkin duyurumuz için panelimizi ziyaret edebilirsiniz. Bilge Tercih Eğitim Kurumu',
    };

    window.setSmsTemplate = function(key) {
        const el = document.getElementById('smsMsgText');
        el.value = templates[key] || '';
        updateSmsCounter(el);
    };

    window.clearSmsMsg = function() {
        const el = document.getElementById('smsMsgText');
        el.value = '';
        el.focus();
        updateSmsCounter(el);
    };

    // Gönder
    window.sendExamSms = function() {
        const examId = document.getElementById('smsExamId').value;
        const filter = document.querySelector('[name="smsFilter"]:checked')?.value || 'all';
        const kime   = document.querySelector('[name="smsKime"]:checked')?.value || 'ogrenci';
        const kanal  = document.querySelector('[name="smsKanal"]:checked')?.value || 'sms';
        const msg    = document.getElementById('smsMsgText').value.trim();

        if (!examId) { alert('Lütfen bir sınav seçin.'); return; }
        if (!msg)    { alert('Lütfen bir mesaj yazın.'); return; }

        const btn = document.getElementById('smsSendBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner" style="width:14px;height:14px;border-width:2px"></span> Gönderiliyor...';
        document.getElementById('smsResult').style.display = 'none';

        const fd = new FormData();
        fd.append('exam_id', examId);
        fd.append('filter',  filter);
        fd.append('kime',    kime);
        fd.append('kanal',   kanal);
        fd.append('mesaj',   msg);
        fd.append('_csrf_token', CSRF);

        fetch(BASE + '/panel/sinav-odemeleri/mesaj-gonder', {method:'POST', body:fd})
            .then(r => r.json())
            .then(data => {
                const res = document.getElementById('smsResult');
                if (data.success) {
                    res.innerHTML = `<div style="background:#dcfce7;border:1px solid #86efac;border-radius:8px;padding:.75rem 1rem;color:#166534">
                        ✅ <strong>${data.sent}</strong> numaraya mesaj gönderildi.
                        ${data.failed > 0 ? `<br>⚠ ${data.failed} başarısız.` : ''}
                    </div>`;
                } else {
                    res.innerHTML = `<div style="background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:.75rem 1rem;color:#991b1b">❌ ${data.message}</div>`;
                }
                res.style.display = 'block';
                btn.disabled = false;
                btn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg> Gönder';
            })
            .catch(err => {
                document.getElementById('smsResult').innerHTML =
                    `<div style="background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:.75rem 1rem;color:#991b1b">❌ Hata: ${err.message}</div>`;
                document.getElementById('smsResult').style.display = 'block';
                btn.disabled = false;
                btn.innerHTML = 'Gönder';
            });
    };

    // Modal açılınca seçili sınav varsa alanları yükle
    document.addEventListener('DOMContentLoaded', function() {
        if (document.getElementById('smsExamId').value) {
            loadSmsFields();
        }
    });
})();
</script>

<!-- ══════════════════════════════════════════════════════════════
     EXCEL İNDİR MODAL
══════════════════════════════════════════════════════════════ -->
<div id="excelModal" class="modal-backdrop">
<div class="modal" style="max-width:640px;width:100%">
    <div class="modal-header" style="background:#10b981;color:#fff;border-radius:8px 8px 0 0">
        <h3 class="modal-title" style="color:#fff">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:6px">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="7 10 12 15 17 10"/>
                <line x1="12" y1="15" x2="12" y2="3"/>
            </svg>
            Excel İndir - Filtreleme
        </h3>
        <button type="button" class="modal-close" data-modal-close="excelModal" style="color:#fff">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>
    <div class="modal-body" style="display:flex;flex-direction:column;gap:1.1rem">
        
        <!-- Sınav Bilgisi -->
        <div style="background:#d1fae5;border:1px solid #a7f3d0;border-radius:8px;padding:.75rem;font-size:.875rem">
            <div style="font-weight:600;color:#065f46"><?= htmlspecialchars($examDetail['title'] ?? 'Seçili Sınav') ?></div>
            <div class="text-xs text-muted">Sınav ID: <?= $selectedExam ?></div>
        </div>

        <!-- Filtreler -->
        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Durum Filtresi</label>
            <select id="excelDurum" class="form-control">
                <option value="">Tüm Durumlar</option>
                <?php foreach ($statusMap as $sv => [$sl]): ?>
                <option value="<?= $sv ?>" <?= $status===$sv?'selected':'' ?>><?= $sl ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Sınav Türü Filtresi</label>
            <select id="excelExamType" class="form-control">
                <option value="all">Tüm Sınav Türleri</option>
                <option value="TYT">TYT</option>
                <option value="AYT">AYT</option>
                <option value="YDT">YDT</option>
            </select>
        </div>

        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Ödeme Durumu Filtresi</label>
            <select id="excelPaymentStatus" class="form-control">
                <option value="all">Tüm Ödeme Durumları</option>
                <option value="applied">Bekleyen</option>
                <option value="payment_notified">Ödeme Bildirdi</option>
                <option value="paid">Ödendi</option>
                <option value="cancelled">İptal</option>
            </select>
        </div>

        <div class="form-group" style="margin:0">
            <label class="form-label" style="font-weight:600">Öğrenci Ara</label>
            <input type="text" id="excelAra" class="form-control" placeholder="Ad, soyad, numara..." value="<?= htmlspecialchars($search) ?>">
        </div>

        <!-- Önizleme Bilgisi -->
        <div id="excelPreview" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:.75rem;font-size:.875rem">
            <div style="font-weight:600;color:#475569">Önizleme:</div>
            <div class="text-xs text-muted" id="excelPreviewText">Filtreleri seçtikten sonra önizleme burada görünecek...</div>
        </div>

    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-modal-close="excelModal">İptal</button>
        <button type="button" id="excelDownloadBtn" class="btn"
                style="background:#10b981;color:#fff;border:none;min-width:130px"
                onclick="downloadExcel()">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="7 10 12 15 17 10"/>
                <line x1="12" y1="15" x2="12" y2="3"/>
            </svg>
            Excel İndir
        </button>
    </div>
</div>
</div>

<script>
// Excel indirme modalı için fonksiyonlar
function updateExcelPreview() {
    const durum = document.getElementById('excelDurum').value;
    const examType = document.getElementById('excelExamType').value;
    const paymentStatus = document.getElementById('excelPaymentStatus').value;
    const ara = document.getElementById('excelAra').value;
    
    let previewText = 'Seçilen filtreler: ';
    const filters = [];
    
    if (durum) filters.push('Durum: ' + (document.querySelector('#excelDurum option:checked').text || durum));
    if (examType !== 'all') filters.push('Sınav Türü: ' + examType);
    if (paymentStatus !== 'all') filters.push('Ödeme Durumu: ' + (document.querySelector('#excelPaymentStatus option:checked').text || paymentStatus));
    if (ara) filters.push('Arama: "' + ara + '"');
    
    if (filters.length === 0) {
        previewText = 'Tüm başvurular indirilecek.';
    } else {
        previewText += filters.join(', ');
    }
    
    document.getElementById('excelPreviewText').textContent = previewText;
}

function downloadExcel() {
    const durum = document.getElementById('excelDurum').value;
    const examType = document.getElementById('excelExamType').value;
    const paymentStatus = document.getElementById('excelPaymentStatus').value;
    const ara = document.getElementById('excelAra').value;
    
    // Parametreleri oluştur
    const params = new URLSearchParams();
    if (durum) params.append('durum', durum);
    if (examType !== 'all') params.append('exam_type', examType);
    if (paymentStatus !== 'all') params.append('payment_status', paymentStatus);
    if (ara) params.append('ara', ara);
    
    // Excel indirme URL'si
    const url = '<?= $base ?>/panel/sinav/<?= $selectedExam ?>/excel-indir?' + params.toString();
    
    // Yeni sekmede aç
    window.open(url, '_blank');
    
    // Modal'ı kapat
    closeModal('excelModal');
}

// Filtre değişikliklerinde önizlemeyi güncelle
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('excelDurum').addEventListener('change', updateExcelPreview);
    document.getElementById('excelExamType').addEventListener('change', updateExcelPreview);
    document.getElementById('excelPaymentStatus').addEventListener('change', updateExcelPreview);
    document.getElementById('excelAra').addEventListener('input', updateExcelPreview);
    
    // İlk önizlemeyi güncelle
    updateExcelPreview();
});
</script>
