<?php /* Sınav Başvuruları — Admin */ ?>
<?php
$statusMap = [
    'applied'          => ['Başvurdu',    'gray'],
    'payment_notified' => ['Ödeme Bildirdi', 'amber'],
    'paid'             => ['Ödendi',      'green'],
    'cancelled'        => ['İptal',       'red'],
];
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Başvurular</h1>
        <div class="text-sm text-muted">
            <a href="<?= $base ?>/panel/sinavlar">Sınavlar</a> ›
            <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>"><?= htmlspecialchars($exam['title']) ?></a>
        </div>
    </div>
    <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
        <button onclick="printSelected()" class="btn btn-secondary btn-sm" id="printSelBtn" style="display:none">
            Seçilileri Yazdır
        </button>
        <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/yazdir" target="_blank" class="btn btn-secondary btn-sm">
            Tümünü Yazdır
        </a>
        <button onclick="openExcelFilterModal()" class="btn btn-success btn-sm">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
                <line x1="12" y1="18" x2="12" y2="12"/>
                <line x1="9" y1="15" x2="15" y2="15"/>
            </svg>
            Excel İndir
        </button>
        <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>" class="btn btn-secondary btn-sm">← Geri</a>
    </div>
</div>

<!-- Özet İstatistikler -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.875rem;margin-bottom:1.5rem">
    <div class="card"><div class="card-body" style="text-align:center;padding:.875rem">
        <div style="font-size:1.75rem;font-weight:700"><?= (int)$summary['total'] ?></div>
        <div class="text-xs text-muted">Toplam Başvuru</div>
    </div></div>
    <div class="card"><div class="card-body" style="text-align:center;padding:.875rem">
        <div style="font-size:1.5rem;font-weight:700;color:#6b7280"><?= (int)$summary['applied'] ?></div>
        <div class="text-xs text-muted">Bekleyen</div>
    </div></div>
    <div class="card"><div class="card-body" style="text-align:center;padding:.875rem">
        <div style="font-size:1.5rem;font-weight:700;color:#f59e0b"><?= (int)$summary['notified'] ?></div>
        <div class="text-xs text-muted">Bildirim Yapıldı</div>
    </div></div>
    <div class="card"><div class="card-body" style="text-align:center;padding:.875rem">
        <div style="font-size:1.5rem;font-weight:700;color:#10b981"><?= (int)$summary['paid'] ?></div>
        <div class="text-xs text-muted">Ödendi</div>
    </div></div>
    <div class="card"><div class="card-body" style="text-align:center;padding:.875rem">
        <div style="font-size:1.1rem;font-weight:700;color:#10b981"><?= number_format((float)$summary['collected_amount'],2) ?> ₺</div>
        <div class="text-xs text-muted">Tahsil Edilen</div>
    </div></div>
    <div class="card"><div class="card-body" style="text-align:center;padding:.875rem">
        <div style="font-size:1.1rem;font-weight:700;color:#6366f1"><?= number_format((float)$summary['expected_amount'],2) ?> ₺</div>
        <div class="text-xs text-muted">Beklenen Gelir</div>
    </div></div>
</div>

<!-- Filtre -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/basvurular"
              class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="flex:1;min-width:180px;margin:0">
                <label class="form-label" style="font-size:.75rem">Öğrenci Ara</label>
                <input type="text" name="ara" class="form-control" placeholder="Ad, soyad, TC, numara..."
                       value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="form-group" style="min-width:150px;margin:0">
                <label class="form-label" style="font-size:.75rem">Durum</label>
                <select name="durum" class="form-control">
                    <option value="">Tümü</option>
                    <?php foreach ($statusMap as $sv => [$sl]): ?>
                    <option value="<?= $sv ?>" <?= $status===$sv?'selected':'' ?>><?= $sl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="margin:0;display:flex;gap:.375rem">
                <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
                <?php if ($search || $status): ?>
                <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/basvurular" class="btn btn-secondary btn-sm">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if (empty($applications)): ?>
<div class="card"><div class="empty-state"><h3>Başvuru bulunamadı</h3></div></div>
<?php else: ?>

<div class="card">
    <div class="table-wrap">
        <table class="table" id="appTable">
            <thead>
                <tr>
                    <th style="width:36px">
                        <input type="checkbox" id="selectAll" title="Tümünü seç"
                               style="width:16px;height:16px;cursor:pointer" onchange="toggleAll(this)">
                    </th>
                    <th>Ad Soyad</th>
                    <th>TC No</th>
                    <th>Telefon</th>
                    <th>Veli Adı</th>
                    <th>Veli Tel</th>
                    <th>Sınav Türü</th>
                    <th>Tutar</th>
                    <th>Durum</th>
                    <th>Ödeme Bilgisi</th>
                    <th>Tarih</th>
                    <th style="width:120px">İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($applications as $a):
                [$aLabel, $aColor] = $statusMap[$a['status']] ?? [$a['status'],'gray'];
                $fullName  = htmlspecialchars($a['first_name'] . ' ' . $a['last_name']);
                $guardName = trim(($a['guardian_first'] ?? '') . ' ' . ($a['guardian_last'] ?? ''));
                $currentFieldIds = array_filter(array_map('intval', explode(',', $a['selected_field_ids'] ?? '')));
                $aJson = json_encode([
                    'id'           => $a['id'],
                    'name'         => $a['first_name'] . ' ' . $a['last_name'],
                    'fields'       => $a['selected_fields'] ?? '—',
                    'amount'       => number_format((float)$a['total_amount'], 2),
                    'examId'       => $exam['id'],
                    'fieldIds'     => array_values($currentFieldIds),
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
                        <?= $fullName ?>
                    </a>
                    <?php if ($a['student_number']): ?>
                    <div class="text-xs text-muted"><?= htmlspecialchars($a['student_number']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-sm"><?= htmlspecialchars($a['tc_no'] ?? '—') ?></td>
                <td class="text-sm nowrap"><?= htmlspecialchars($a['phone'] ?? '—') ?></td>
                <td class="text-sm"><?= htmlspecialchars($guardName ?: '—') ?></td>
                <td class="text-sm nowrap"><?= htmlspecialchars($a['guardian_phone'] ?? '—') ?></td>
                <td class="text-sm"><?= htmlspecialchars($a['selected_fields'] ?? '—') ?></td>
                <td class="text-sm nowrap fw-600"><?= number_format((float)$a['total_amount'],2) ?> ₺</td>
                <td>
                    <span class="badge badge-<?= $aColor ?> no-dot"><?= $aLabel ?></span>
                    <?php if ($a['status'] === 'payment_notified'): ?>
                    <div class="text-xs" style="color:#f59e0b;margin-top:.2rem">● Onay bekliyor</div>
                    <?php endif; ?>
                </td>
                <td class="text-xs text-muted" style="min-width:130px">
                    <?php if ($a['payment_method']): ?>
                    <?php $pmIcons=['Nakit'=>'💵','Kart'=>'💳','Havale'=>'🏦']; ?>
                    <div class="nowrap"><?= $pmIcons[$a['payment_method']] ?? '' ?> <?= htmlspecialchars($a['payment_method']) ?>
                        <?php if ($a['payment_date']): ?>· <?= date('d.m.Y', strtotime($a['payment_date'])) ?><?php endif; ?>
                    </div>
                    <?php if (!empty($a['collector_name'])): ?>
                    <div style="color:#6366f1">👤 <?= htmlspecialchars($a['collector_name']) ?></div>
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
                <td class="text-xs text-muted nowrap"><?= date('d.m.Y', strtotime($a['applied_at'])) ?></td>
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
        $qs    = array_filter(['ara'=>$search,'durum'=>$status]);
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
     MODAL 0: Excel İndir Filtreleme
     ════════════════════════════════════════════════════════ -->
<div id="excelFilterModal" class="modal-backdrop">
    <div class="modal" style="max-width:500px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Excel İndir - Filtreleme</h3>
            <button class="modal-close" data-modal-close="excelFilterModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <div style="margin-bottom:1rem">
                <div class="text-sm" style="font-weight:600;color:#374151;margin-bottom:.5rem">Sınav Türü Filtresi:</div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="exam_type_filter" value="all" checked style="width:16px;height:16px">
                        <span>Tüm Başvurular</span>
                    </label>
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="exam_type_filter" value="tyt" style="width:16px;height:16px">
                        <span>TYT Başvurusu</span>
                    </label>
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="exam_type_filter" value="ayt" style="width:16px;height:16px">
                        <span>AYT Başvurusu</span>
                    </label>
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="exam_type_filter" value="ydt" style="width:16px;height:16px">
                        <span>YDT Başvurusu</span>
                    </label>
                </div>
            </div>
            
            <div style="margin-bottom:1rem">
                <div class="text-sm" style="font-weight:600;color:#374151;margin-bottom:.5rem">Ödeme Durumu:</div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="payment_filter" value="all" checked style="width:16px;height:16px">
                        <span>Tümü</span>
                    </label>
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="payment_filter" value="payment_notified" style="width:16px;height:16px">
                        <span>Ödeme Bildirdi</span>
                    </label>
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="payment_filter" value="paid" style="width:16px;height:16px">
                        <span>Ödendi</span>
                    </label>
                    <label style="display:flex;align-items:center;gap:.375rem;cursor:pointer">
                        <input type="radio" name="payment_filter" value="applied" style="width:16px;height:16px">
                        <span>Bekleyen</span>
                    </label>
                </div>
            </div>
            
            <div style="margin-bottom:1rem">
                <div class="text-sm" style="font-weight:600;color:#374151;margin-bottom:.5rem">Ek Filtreler:</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
                    <div>
                        <label class="form-label" style="font-size:.75rem">Öğrenci Ara</label>
                        <input type="text" id="excel_search" class="form-control" placeholder="Ad, soyad, TC...">
                    </div>
                    <div>
                        <label class="form-label" style="font-size:.75rem">Durum</label>
                        <select id="excel_status" class="form-control">
                            <option value="">Tümü</option>
                            <?php foreach ($statusMap as $sv => [$sl]): ?>
                            <option value="<?= $sv ?>"><?= $sl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            
            <div style="background:#f3f4f6;border-radius:8px;padding:.75rem;font-size:.8125rem;color:#4b5563">
                <div style="display:flex;align-items:center;gap:.375rem;margin-bottom:.375rem">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <span style="font-weight:600">İndirilecek Sütunlar:</span>
                </div>
                <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:.25rem;font-size:.75rem">
                    <span>✓ Öğrenci adı</span>
                    <span>✓ Seçilen alan</span>
                    <span>✓ Tutar</span>
                    <span>✓ Durum</span>
                    <span>✓ Ödeme bilgisi</span>
                    <span>✓ Başvuru tarihi</span>
                    <span>✓ Öğrenci telefon</span>
                    <span>✓ Veli Adı Telefon</span>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close="excelFilterModal">İptal</button>
            <button type="button" class="btn btn-success" onclick="downloadExcel()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <polyline points="14 2 14 8 20 8"/>
                    <line x1="12" y1="18" x2="12" y2="12"/>
                    <line x1="9" y1="15" x2="15" y2="15"/>
                </svg>
                Excel İndir
            </button>
        </div>
    </div>
</div>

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
            <input type="hidden" name="paid_amount"    id="pm1PaidAmountHidden">
            <input type="hidden" name="payment_method" id="pm1MethodHidden">
            <input type="hidden" name="payment_date"   id="pm1DateHidden">
            <input type="hidden" name="payment_note"   id="pm1NoteHidden">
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
                <button type="submit" class="btn btn-sm" style="background:#dc2626;color:#fff;border:none">Reddet</button>
            </form>
            <form method="POST" id="approveForm" style="margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="status" value="paid">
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
                        <span style="color:#6366f1;font-weight:600"><?= number_format($ef['price'],2) ?> ₺</span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div id="editTotal" style="margin-top:.5rem;font-size:.875rem;font-weight:700;color:#10b981"></div>
            </div>
            <?php endif; ?>
        </div>
        <div style="display:flex;gap:.5rem;padding:1rem 1.25rem;border-top:1px solid #e5e7eb;flex-wrap:wrap">
            <form method="POST" id="editFieldsForm" style="flex:1;margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="_redirect" value="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/basvurular">
                <!-- field_ids dinamik eklenir -->
                <button type="submit" class="btn btn-primary btn-sm" style="width:100%"
                        onclick="return prepareEditFields()">Alanları Güncelle</button>
            </form>
            <form method="POST" id="payResetForm" style="margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="status" value="applied">
                <button type="submit" class="btn btn-sm" style="background:#f59e0b;color:#fff;border:none"
                        onclick="return confirm('Ödeme kaydı sıfırlansın mı?')">
                    Ödemeyi Sıfırla
                </button>
            </form>
            <form method="POST" id="deleteAppForm" style="margin:0">
                <?= CSRF::field() ?>
                <input type="hidden" name="_redirect" value="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/basvurular">
                <button type="submit" class="btn btn-sm" style="background:#dc2626;color:#fff;border:none"
                        onclick="return confirm('Başvuruyu tamamen silmek istediğinize emin misiniz?')">
                    Başvuruyu Sil
                </button>
            </form>
            <button type="button" class="btn btn-secondary btn-sm" data-modal-close="editModal">Kapat</button>
        </div>
    </div>
</div>

<script>
const BASE   = '<?= $base ?>';
const EXAM_ID = <?= $exam['id'] ?>;
const EXAM_TITLE = '<?= htmlspecialchars(addslashes($exam['title'])) ?>';

function setModalData(prefix, data) {
    document.getElementById(prefix + 'Name').textContent   = data.name;
    document.getElementById(prefix + 'Exam').textContent   = EXAM_TITLE;
    document.getElementById(prefix + 'Fields').textContent = data.fields;
    document.getElementById(prefix + 'Amount').textContent = data.amount + ' ₺';
}

function getActionUrl(appId) {
    return BASE + '/panel/sinav/' + EXAM_ID + '/basvuru/' + appId + '/durum';
}

function openPayModal(data) {
    setModalData('pm1', data);
    document.getElementById('payForm').action = getActionUrl(data.id);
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
    const url = getActionUrl(data.id);
    document.getElementById('approveForm').action = url;
    document.getElementById('rejectForm').action  = url;
    openModal('approveModal');
}

function openEditModal(data) {
    document.getElementById('pm3Name').textContent   = data.name;
    document.getElementById('pm3Fields').textContent = data.fields;
    document.getElementById('pm3Amount').textContent = data.amount + ' ₺';

    // Alan checkboxları — mevcut seçilenleri işaretle
    const selectedIds = (data.fieldIds || []).map(Number);
    document.querySelectorAll('.edit-field-cb').forEach(cb => {
        cb.checked = selectedIds.includes(Number(cb.value));
    });
    editCalcTotal();

    // Form action'ları
    const fieldUrl  = BASE + '/panel/sinav/' + EXAM_ID + '/basvuru/' + data.id + '/alan-guncelle';
    const statusUrl = BASE + '/panel/sinav/' + EXAM_ID + '/basvuru/' + data.id + '/durum';
    const deleteUrl = BASE + '/panel/sinav/' + EXAM_ID + '/basvuru/' + data.id + '/sil';
    document.getElementById('editFieldsForm').action = fieldUrl;
    document.getElementById('payResetForm').action   = statusUrl;
    document.getElementById('deleteAppForm').action  = deleteUrl;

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
        inp.type  = 'hidden'; inp.name = 'field_ids[]'; inp.value = cb.value;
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
    window.open(BASE + '/panel/sinav/' + EXAM_ID + '/yazdir?ids=' + ids.join(','), '_blank');
}

// ── Excel İndirme Fonksiyonları ──────────────────────────────────────────
function openExcelFilterModal() {
    // Mevcut filtre değerlerini modal'a yükle
    const urlParams = new URLSearchParams(window.location.search);
    document.getElementById('excel_search').value = urlParams.get('ara') || '';
    document.getElementById('excel_status').value = urlParams.get('durum') || '';
    
    openModal('excelFilterModal');
}

function downloadExcel() {
    // Filtre değerlerini topla
    const examTypeFilter = document.querySelector('input[name="exam_type_filter"]:checked').value;
    const paymentFilter = document.querySelector('input[name="payment_filter"]:checked').value;
    const search = document.getElementById('excel_search').value;
    const status = document.getElementById('excel_status').value;
    
    // URL oluştur
    let url = BASE + '/panel/sinav/' + EXAM_ID + '/excel-indir?';
    const params = new URLSearchParams();
    
    if (examTypeFilter !== 'all') params.append('exam_type', examTypeFilter);
    if (paymentFilter !== 'all') params.append('payment_status', paymentFilter);
    if (search) params.append('ara', search);
    if (status) params.append('durum', status);
    
    url += params.toString();
    
    // Yeni sekmede aç
    window.open(url, '_blank');
    
    // Modal'ı kapat
    closeModal('excelFilterModal');
}
</script>
