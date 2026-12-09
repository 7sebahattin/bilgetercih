<?php /* Öğrenci — Sınav Başvurusu */ ?>
<?php
$typeLabels = ['YKS'=>'YKS','LGS'=>'LGS','Arasınıf'=>'Arasınıf','Deneme'=>'Deneme','Kazanim'=>'Kazanım'];
$typeColors = ['YKS'=>'purple','LGS'=>'blue','Arasınıf'=>'green','Deneme'=>'amber','Kazanim'=>'teal'];
$appStatus  = [
    'applied'          => ['Ödeme Yapılmadı',  'red',    'Lütfen ödeme yapıp "Ödeme Yaptım" butonuna basın'],
    'payment_notified' => ['Onay Bekleniyor',  'amber',  'Ödemeniz kontrol ediliyor, onaylandığında bilgi verilecek'],
    'paid'             => ['Ödendi',           'green',  'Ödemeniz onaylandı, kaydınız tamamlandı ✓'],
    'cancelled'        => ['İptal Edildi',     'gray',   ''],
];
?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Sınav Başvurusu</h1>

<!-- ── Mevcut başvurularım ─────────────────────────────────── -->
<?php if (!empty($myApplications)): ?>
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Başvurularım</h3></div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Sınav</th>
                    <th>Seçilen Alanlar</th>
                    <th>Tutar</th>
                    <th>Durum</th>
                    <th>Tarih</th>
                    <th style="width:170px">İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($myApplications as $app):
                [$al, $ac, $hint] = $appStatus[$app['status']] ?? [$app['status'],'gray',''];
            ?>
            <tr>
                <td>
                    <div style="font-weight:600"><?= htmlspecialchars($app['title']) ?></div>
                    <div class="text-xs text-muted"><?= date('d.m.Y', strtotime($app['date_start'])) ?></div>
                </td>
                <td class="text-sm text-muted"><?= htmlspecialchars($app['selected_fields'] ?? '—') ?></td>
                <td class="text-sm nowrap fw-600"><?= number_format((float)$app['total_amount'],2) ?> ₺</td>
                <td>
                    <span class="badge badge-<?= $ac ?> no-dot"><?= $al ?></span>
                    <?php if ($hint): ?>
                    <div class="text-xs text-muted mt-1"><?= $hint ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-xs text-muted nowrap"><?= date('d.m.Y', strtotime($app['applied_at'])) ?></td>
                <td>
                    <div class="d-flex" style="gap:.375rem;flex-wrap:wrap">
                    <?php if ($app['status'] === 'applied'): ?>
                        <?php
                        $appFieldIds    = array_filter(array_map('intval', explode(',', $app['selected_field_ids'] ?? '')));
                        $appEditJson    = json_encode([
                            'appId'    => $app['id'],
                            'title'    => $app['title'],
                            'examId'   => $app['exam_id'],
                            'fieldIds' => array_values($appFieldIds),
                        ], JSON_HEX_APOS | JSON_HEX_QUOT);
                        ?>
                        <button type="button" class="btn btn-primary btn-sm"
                                onclick="openPaymentModal(<?= $app['id'] ?>, '<?= htmlspecialchars(addslashes($app['title'])) ?>', '<?= number_format((float)$app['total_amount'],2) ?>')">
                            Ödeme Yaptım
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm"
                                onclick='openStudentEditModal(<?= $appEditJson ?>)'>
                            ✏ Düzenle
                        </button>
                        <button type="button" class="btn btn-sm" style="background:#dc2626;color:#fff;border:none"
                                onclick="openCancelModal(<?= $app['id'] ?>, '<?= htmlspecialchars(addslashes($app['title'])) ?>')">
                            İptal
                        </button>
                    <?php elseif ($app['status'] === 'payment_notified'): ?>
                        <span class="badge badge-amber no-dot">⏳ İnceleniyor</span>
                        <button type="button" class="btn btn-sm" style="background:#dc2626;color:#fff;border:none;font-size:.75rem"
                                onclick="openCancelModal(<?= $app['id'] ?>, '<?= htmlspecialchars(addslashes($app['title'])) ?>')">
                            İptal
                        </button>
                    <?php elseif ($app['status'] === 'paid'): ?>
                        <span class="badge badge-green no-dot">✓ Onaylandı</span>
                    <?php elseif ($app['status'] === 'cancelled'): ?>
                        <span class="badge badge-gray no-dot">İptal Edildi</span>
                    <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ── Başvurulabilir Sınavlar ────────────────────────────── -->
<h2 style="font-size:1rem;font-weight:700;margin:0 0 .875rem">Başvurulabilir Sınavlar</h2>

<?php if (empty($exams)): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
    <h3>Şu anda açık sınav bulunmuyor</h3>
    <p class="text-muted">Başvuru dönemleri açıldığında burada görünecek.</p>
</div></div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:.875rem">
<?php foreach ($exams as $e):
    $alreadyApplied = in_array($e['id'], $appliedExamIds);
    $fieldNames  = $e['field_names']  ? explode('|', $e['field_names'])  : [];
    $fieldIds    = $e['field_ids']    ? explode('|', $e['field_ids'])    : [];
    $fieldPrices = $e['field_prices'] ? explode('|', $e['field_prices']) : [];
    $tc = $typeColors[$e['exam_type']] ?? 'gray';
?>
<div class="card" <?= $alreadyApplied ? 'style="border: 2px solid #22c55e;"' : '' ?>>
    <div class="card-body" style="padding:1.25rem">
        <div class="d-flex align-start justify-between" style="flex-wrap:wrap;gap:.75rem">
            <div>
                <div class="d-flex align-center" style="gap:.5rem;margin-bottom:.375rem">
                    <span style="font-weight:700;font-size:1.0625rem"><?= htmlspecialchars($e['title']) ?></span>
                    <span class="badge badge-<?= $tc ?> no-dot"><?= htmlspecialchars($typeLabels[$e['exam_type']] ?? $e['exam_type']) ?></span>
                </div>
                <div class="text-sm text-muted">
                    📅 Sınav tarihi: <strong><?= date('d.m.Y', strtotime($e['date_start'])) ?></strong>
                    <?php if ($e['registration_close_at']): ?>
                    · ⏰ Son başvuru: <strong style="color:#f59e0b"><?= date('d.m.Y H:i', strtotime($e['registration_close_at'])) ?></strong>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($alreadyApplied): ?>
            <span class="badge badge-green no-dot" style="align-self:center">Başvuruldu ✓</span>
            <?php elseif (!empty($fieldNames)): ?>
            <button type="button" class="btn btn-primary"
                    onclick="openApplyModal(<?= $e['id'] ?>, '<?= htmlspecialchars(addslashes($e['title'])) ?>', <?= htmlspecialchars(json_encode($fieldNames)) ?>, <?= htmlspecialchars(json_encode($fieldIds)) ?>, <?= htmlspecialchars(json_encode(array_map('floatval', $fieldPrices))) ?>, '<?= $e['date_start'] ? date('d.m.Y', strtotime($e['date_start'])) : '' ?>', '<?= $e['date_end'] ? date('d.m.Y', strtotime($e['date_end'])) : '' ?>', '<?= $e['registration_close_at'] ? date('d.m.Y H:i', strtotime($e['registration_close_at'])) : '' ?>')">
                Başvur →
            </button>
            <?php else: ?>
            <form method="POST" action="<?= $base ?>/panel/sinav-basvuru/kaydet">
                <?= CSRF::field() ?>
                <input type="hidden" name="exam_id" value="<?= $e['id'] ?>">
                <button type="submit" class="btn btn-primary"
                        onclick="return confirm('Bu sınava başvurmak istiyor musunuz?')">Başvur →</button>
            </form>
            <?php endif; ?>
        </div>

        <?php if (!empty($fieldNames)): ?>
        <div style="border-top:1px solid var(--border);padding-top:.75rem;margin-top:.75rem">
            <div class="text-xs text-muted mb-2" style="font-weight:600;text-transform:uppercase;letter-spacing:.03em">Sınav Alanları & Ücretler</div>
            <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                <?php foreach ($fieldNames as $i => $fn): ?>
                <div style="background:var(--content-bg);border:1px solid var(--border);border-radius:8px;padding:.5rem .875rem;font-size:.875rem">
                    <span style="font-weight:600"><?= htmlspecialchars($fn) ?></span>
                    <span class="text-muted"> — <?= number_format((float)($fieldPrices[$i]??0),0,'.','.') ?> ₺</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Modal: Alan Seçimi & Başvuru ──────────────────────── -->
<div id="applyModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title" id="applyModalTitle">Sınav Başvurusu</h3>
            <button type="button" class="modal-close" data-modal-close="applyModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinav-basvuru/kaydet" id="applyForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="exam_id" id="applyExamId">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <!-- Sınav tarihleri -->
                <div id="applyModalDates" style="background:var(--content-bg);border:1px solid var(--border);border-radius:8px;padding:.625rem .875rem;font-size:.875rem;display:flex;flex-wrap:wrap;gap:.5rem 1.25rem"></div>
                <p class="text-sm text-muted" style="margin:0">Katılmak istediğiniz oturumları seçin. Birden fazla seçebilirsiniz.</p>
                <div id="applyFields"></div>
                <div style="background:var(--content-bg);border-radius:8px;padding:.875rem 1rem;border:1px solid var(--border)">
                    <div class="d-flex justify-between align-center">
                        <span class="text-sm" style="font-weight:600">Toplam Ücret</span>
                        <span style="font-size:1.25rem;font-weight:700;color:var(--primary)" id="applyTotal">0,00 ₺</span>
                    </div>
                    <div class="text-xs text-muted mt-1">Ödeme bilgisi için müdürlük ile iletişime geçin.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="applyModal">İptal</button>
                <button type="submit" class="btn btn-primary" id="applySubmitBtn">Başvuruyu Tamamla</button>
            </div>
        </form>
    </div>
</div>

<!-- ── Modal: Başvuru Düzenle (öğrenci) ───────────────────── -->
<div id="studentEditModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title" id="editModalTitle">Başvuruyu Düzenle</h3>
            <button type="button" class="modal-close" data-modal-close="studentEditModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" id="studentEditForm">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <p class="text-sm text-muted" style="margin:0">Katılmak istediğiniz oturumları güncelleyebilirsiniz.</p>
                <div id="editFieldsList"></div>
                <div style="background:var(--content-bg);border-radius:8px;padding:.875rem 1rem;border:1px solid var(--border)">
                    <div class="d-flex justify-between align-center">
                        <span class="text-sm" style="font-weight:600">Toplam Ücret</span>
                        <span style="font-size:1.25rem;font-weight:700;color:var(--primary)" id="editTotal">0,00 ₺</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="studentEditModal">İptal</button>
                <button type="submit" class="btn btn-primary" id="editSubmitBtn">Güncelle</button>
            </div>
        </form>
    </div>
</div>

<!-- ── Modal: Başvuru İptal (öğrenci) ────────────────────── -->
<div id="cancelModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Başvuruyu İptal Et</h3>
            <button type="button" class="modal-close" data-modal-close="cancelModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:.875rem;font-size:.875rem;color:#991b1b">
                ⚠️ <strong id="cancelExamTitle"></strong> sınavı için yaptığınız başvuruyu iptal etmek istediğinize emin misiniz?<br>
                <span class="text-xs" style="margin-top:.375rem;display:block">Bu işlem geri alınamaz.</span>
            </div>
        </div>
        <form method="POST" id="cancelForm">
            <?= CSRF::field() ?>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="cancelModal">Vazgeç</button>
                <button type="submit" class="btn btn-sm" style="background:#dc2626;color:#fff;border:none;padding:.5rem 1.25rem;border-radius:6px;font-weight:600">
                    Evet, İptal Et
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Sınav alanları verisi (PHP → JS) -->
<script>
const EXAM_FIELDS_MAP = <?= json_encode($examFieldsMap ?? []) ?>;
</script>

<!-- ── Modal: Ödeme Bildirimi ─────────────────────────────── -->
<div id="paymentModal" class="modal-backdrop">
    <div class="modal" style="max-width:440px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Ödeme Bildirimi</h3>
            <button type="button" class="modal-close" data-modal-close="paymentModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" id="paymentForm">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
                <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:1rem">
                    <div class="text-sm" style="font-weight:600;color:#15803d;margin-bottom:.25rem">Sınav: <span id="pmExamTitle"></span></div>
                    <div class="text-sm" style="color:#15803d">Tutar: <strong><span id="pmAmount"></span> ₺</strong></div>
                </div>
                <div class="text-sm" style="line-height:1.6;color:var(--text-secondary)">
                    Ödeme bildirimini gönderdikten sonra sorumlu personelimiz ödemenizi kontrol edecek ve hesabınızı onaylayacaktır.
                </div>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.75rem;font-size:.8125rem;color:#92400e">
                    ⚠️ Bu işlem geri alınamaz. Yalnızca ödeme yaptıysanız bildirin.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="paymentModal">İptal</button>
                <button type="submit" class="btn btn-primary">Ödeme Yaptım, Bildir</button>
            </div>
        </form>
    </div>
</div>

<script>
// ── Alan seçimi ──────────────────────────────────────────────────
function openApplyModal(examId, title, fieldNames, fieldIds, fieldPrices, dateStart, dateEnd, regClose) {
    document.getElementById('applyExamId').value = examId;
    document.getElementById('applyModalTitle').textContent = title;

    // Tarih bilgileri
    let datesHtml = '';
    if (dateStart) {
        const examDateStr = dateEnd && dateEnd !== dateStart
            ? dateStart + ' — ' + dateEnd
            : dateStart;
        datesHtml += `<span>📅 Sınav: <strong>${examDateStr}</strong></span>`;
    }
    if (regClose) {
        datesHtml += `<span>⏰ Son Başvuru: <strong style="color:#f59e0b">${regClose}</strong></span>`;
    }
    document.getElementById('applyModalDates').innerHTML = datesHtml;
    document.getElementById('applyModalDates').style.display = datesHtml ? 'flex' : 'none';

    let html = '';
    fieldNames.forEach((name, i) => {
        html += `<label style="display:flex;align-items:center;gap:.75rem;padding:.75rem 1rem;border:1px solid var(--border);border-radius:8px;cursor:pointer;transition:background .1s"
                        onmouseover="this.style.background='var(--content-bg)'" onmouseout="this.style.background=''">
            <input type="checkbox" name="field_ids[]" value="${fieldIds[i]}"
                   data-price="${fieldPrices[i]}" onchange="calcTotal()"
                   style="width:18px;height:18px;flex-shrink:0">
            <div style="flex:1">
                <div style="font-weight:600">${name}</div>
            </div>
            <div style="font-weight:700;color:var(--primary);white-space:nowrap">
                ${parseFloat(fieldPrices[i]).toLocaleString('tr-TR',{minimumFractionDigits:0})} ₺
            </div>
        </label>`;
    });
    document.getElementById('applyFields').innerHTML = html;
    calcTotal();
    openModal('applyModal');
}

function calcTotal() {
    let total = 0;
    document.querySelectorAll('#applyFields input[type=checkbox]:checked').forEach(cb => {
        total += parseFloat(cb.dataset.price) || 0;
    });
    document.getElementById('applyTotal').textContent =
        total.toLocaleString('tr-TR', {minimumFractionDigits:2, maximumFractionDigits:2}) + ' ₺';

    // Hiç alan seçilmemişse butonu devre dışı bırak
    document.getElementById('applySubmitBtn').disabled =
        document.querySelectorAll('#applyFields input:checked').length === 0;
}

document.getElementById('applyForm').addEventListener('submit', function() {
    const btn = document.getElementById('applySubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Kaydediliyor...';
});

// ── Ödeme bildirimi ──────────────────────────────────────────────
function openPaymentModal(appId, examTitle, amount) {
    const base = '<?= $base ?>';
    document.getElementById('paymentForm').action = base + '/panel/sinav-basvuru/' + appId + '/odeme-bildir';
    document.getElementById('pmExamTitle').textContent = examTitle;
    document.getElementById('pmAmount').textContent = amount;
    openModal('paymentModal');
}

// ── Başvuru düzenle ──────────────────────────────────────────────
function openStudentEditModal(data) {
    const base = '<?= $base ?>';
    document.getElementById('editModalTitle').textContent = data.title + ' — Düzenle';
    document.getElementById('studentEditForm').action = base + '/panel/sinav-basvuru/' + data.appId + '/guncelle';

    const fields   = EXAM_FIELDS_MAP[data.examId] || [];
    const selected = (data.fieldIds || []).map(Number);
    let html = '';
    fields.forEach(f => {
        const checked = selected.includes(Number(f.id)) ? 'checked' : '';
        html += `<label style="display:flex;align-items:center;gap:.75rem;padding:.75rem 1rem;border:1px solid var(--border);border-radius:8px;cursor:pointer">
            <input type="checkbox" name="field_ids[]" value="${f.id}" data-price="${f.price}" ${checked} onchange="editStudentTotal()" style="width:18px;height:18px;flex-shrink:0">
            <div style="flex:1;font-weight:600">${f.field_name}</div>
            <div style="font-weight:700;color:var(--primary)">${parseFloat(f.price).toLocaleString('tr-TR',{minimumFractionDigits:0})} ₺</div>
        </label>`;
    });
    document.getElementById('editFieldsList').innerHTML = html || '<p class="text-sm text-muted">Alan bilgisi bulunamadı.</p>';
    editStudentTotal();
    openModal('studentEditModal');
}

function editStudentTotal() {
    let total = 0;
    document.querySelectorAll('#editFieldsList input[type=checkbox]:checked').forEach(cb => {
        total += parseFloat(cb.dataset.price) || 0;
    });
    document.getElementById('editTotal').textContent =
        total.toLocaleString('tr-TR', {minimumFractionDigits:2, maximumFractionDigits:2}) + ' ₺';
    document.getElementById('editSubmitBtn').disabled =
        document.querySelectorAll('#editFieldsList input:checked').length === 0;
}

// ── Başvuru iptal ────────────────────────────────────────────────
function openCancelModal(appId, examTitle) {
    const base = '<?= $base ?>';
    document.getElementById('cancelExamTitle').textContent = examTitle;
    document.getElementById('cancelForm').action = base + '/panel/sinav-basvuru/' + appId + '/iptal';
    openModal('cancelModal');
}
</script>
