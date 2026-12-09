<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($exam['title']) ?> — Yazdır</title>
    <link rel="icon" type="image/png" href="<?= defined('APP_BASE') ? APP_BASE : '' ?>/assets/Logo.png">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
            font-size: 13px;
            color: #111;
            background: #f5f5f5;
            padding: 16px;
        }

        /* ── Ekran Kontrolleri ──────────────────────────────── */
        .no-print {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 12px 16px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .no-print label { font-weight: 600; font-size: 12px; color: #374151; white-space: nowrap; }
        .no-print select {
            padding: 5px 8px;
            border: 1.5px solid #d1d5db;
            border-radius: 6px;
            font-size: 12px;
            outline: none;
            background: #fff;
        }
        .btn-print {
            padding: 7px 18px;
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-print:hover { background: #1d4ed8; }
        .btn-back {
            padding: 7px 14px;
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 12px;
            text-decoration: none;
        }
        .ctrl-sep { width: 1px; height: 24px; background: #e5e7eb; flex-shrink: 0; }

        /* ── Yazdırılacak Alan ──────────────────────────────── */
        .print-area {
            background: #fff;
            padding: 20px 24px;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0,0,0,.08);
        }

        /* ── Başlık ─────────────────────────────────────────── */
        .print-header {
            border-bottom: 2px solid #1a2b4c;
            padding-bottom: 10px;
            margin-bottom: 14px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
        }
        .print-header-left h1 { font-size: 14px; font-weight: 800; color: #1a2b4c; }
        .print-header-left p  { font-size: 11px; color: #6b7280; margin-top: 2px; }
        .print-header-right {
            text-align: right;
            flex-shrink: 0;
            font-size: 11px;
            line-height: 1.7;
        }
        .print-header-right .hdr-label { color: #6b7280; }
        .print-header-right .hdr-val-green { font-weight: 700; color: #16a34a; }
        .print-header-right .hdr-val-red   { font-weight: 700; color: #dc2626; }

        /* ── Şablon gizleme ──────────────────────────────────── */
        .sablon-yoklama, .sablon-ucret, .sablon-tumdata { display: none; }

        /* ── YOKLAMA ──────────────────────────────────────────── */
        #yoklamaGrid {
            column-count: 2;
            column-gap: 18px;
        }
        .yoklama-item {
            break-inside: avoid;
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 5px 4px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 11.5px;
        }
        .yoklama-name { flex: 1; font-weight: 600; }
        .yoklama-sig  { width: 55px; border-bottom: 1.5px solid #888; height: 16px; flex-shrink: 0; }

        /* ── ÜCRET LİSTESİ ────────────────────────────────────── */
        /* Tek sütun: normal tablo */
        #ucretGrid {
            column-count: 1;
            column-gap: 20px;
        }
        .ucret-item {
            break-inside: avoid;
            display: flex;
            align-items: center;
            gap: 4px;
            padding: 4px 4px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 11px;
        }
        .ucret-item-name  { flex: 2; font-weight: 600; }
        .ucret-item-type  { flex: 1.2; color: #374151; }
        .ucret-item-amt   { width: 68px; font-weight: 700; text-align: right; flex-shrink: 0; }
        .ucret-item-durum { width: 60px; flex-shrink: 0; }
        .ucret-item-sig   { width: 50px; border-bottom: 1.5px solid #888; height: 14px; flex-shrink: 0; }
        /* Ücret başlık satırı */
        .ucret-header {
            display: flex;
            align-items: center;
            gap: 4px;
            padding: 4px 4px 6px;
            border-bottom: 2px solid #1a2b4c;
            margin-bottom: 2px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: #1a2b4c;
            break-inside: avoid;
        }

        /* ── TÜM VERİ tablosu ────────────────────────────────── */
        table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        thead th {
            background: #1a2b4c;
            color: #fff;
            padding: 7px 8px;
            text-align: left;
            font-weight: 700;
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: .04em;
        }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 7px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: middle; }

        /* ── Print CSS ───────────────────────────────────────── */
        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none !important; }
            .print-area { box-shadow: none; padding: 0; border-radius: 0; }
            thead th {
                background: #1a2b4c !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            tbody tr:nth-child(even) {
                background: #f9fafb !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            @page { margin: 1.2cm; size: A4; }
        }
    </style>
</head>
<body>

<?php
$base     = defined('APP_BASE') ? APP_BASE : '';
$sablon   = $sablon ?? 'yoklama';
$count    = count($applications);
$examDate = !empty($exam['date_start']) ? date('d.m.Y', strtotime($exam['date_start'])) : '';
$backUrl  = $backUrl ?? ($exam['id'] ? $base.'/panel/sinav/'.$exam['id'].'/basvurular' : $base.'/panel/sinav-odemeleri');

// Mevcut oturumları topla
$allSessions = [];
foreach ($applications as $a) {
    if (!empty($a['selected_fields'])) {
        foreach (explode(',', $a['selected_fields']) as $f) {
            $f = trim($f);
            if ($f !== '') $allSessions[$f] = true;
        }
    }
}
$allSessions = array_keys($allSessions);
sort($allSessions);

// Ücret toplamları (PHP — başlık için başlangıç değerleri)
$toplamOdendi = 0;
$toplamBekl   = 0;
$durumMap = ['applied'=>'Bekliyor','payment_notified'=>'Bildirildi','paid'=>'Ödendi','cancelled'=>'İptal'];
foreach ($applications as $a) {
    $amount = (float)$a['total_amount'];
    if ($a['status'] === 'paid') $toplamOdendi += $amount;
    elseif ($a['status'] !== 'cancelled') $toplamBekl += $amount;
}
?>

<!-- ── Kontroller ────────────────────────────────────────────── -->
<div class="no-print">
    <label>Şablon:</label>
    <select id="sablonSec" onchange="sablonDegistir(this.value)">
        <option value="yoklama" <?= $sablon==='yoklama'?'selected':'' ?>>Yoklama Listesi</option>
        <option value="ucret"   <?= $sablon==='ucret'  ?'selected':'' ?>>Ücret Listesi</option>
        <option value="tumdata" <?= $sablon==='tumdata'?'selected':'' ?>>Tüm Veriler</option>
    </select>

    <div class="ctrl-sep"></div>

    <!-- Sütun seçici -->
    <div id="colCtrl" style="display:flex;align-items:center;gap:6px">
        <label>Sütun:</label>
        <select id="colCount" onchange="setColumns(this.value)">
            <option value="1">1</option>
            <option value="2" selected>2</option>
            <option value="3">3</option>
            <option value="4">4</option>
            <option value="5">5</option>
        </select>
    </div>

    <?php if (!empty($allSessions)): ?>
    <div class="ctrl-sep"></div>
    <label>Oturum:</label>
    <select id="sessionFilter" onchange="filterBySession(this.value)">
        <option value="">Tüm Oturumlar</option>
        <?php foreach ($allSessions as $s): ?>
        <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>

    <div class="ctrl-sep"></div>
    <label>Sıralama:</label>
    <select id="sortOrder" onchange="sortItems(this.value)">
        <option value="az">Ad A→Z</option>
        <option value="za">Ad Z→A</option>
    </select>

    <div class="ctrl-sep"></div>
    <button class="btn-print" onclick="window.print()">🖨 Yazdır</button>
    <button class="btn-back" onclick="window.close()">✕ Kapat</button>
    <span style="font-size:11px;color:#9ca3af;margin-left:auto" id="countLabel"><?= $count ?> kayıt</span>
</div>

<!-- ── Yazdırılacak Alan ─────────────────────────────────────── -->
<div class="print-area">

    <!-- Başlık: Sol bilgi + Sağ toplamlar -->
    <div class="print-header">
        <div class="print-header-left">
            <h1>Bilge Tercih Eğitim Kurumu</h1>
            <p>
                <?= htmlspecialchars($exam['title']) ?>
                <?= $examDate ? ' · Sınav: '.$examDate : '' ?>
                · <span id="sablonBaslik">Yoklama Listesi</span>
                <span id="sessionLabel"></span>
            </p>
        </div>
        <div class="print-header-right" id="hdrTotals" style="display:none">
            <div>
                <span class="hdr-label">Tahsil Edilen: </span>
                <span class="hdr-val-green" id="hdrOdendi"><?= number_format($toplamOdendi,2) ?> ₺</span>
            </div>
            <div>
                <span class="hdr-label">Ödeme Bekleyen: </span>
                <span class="hdr-val-red" id="hdrBekleyen"><?= number_format($toplamBekl,2) ?> ₺</span>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════
         ŞABLON 1: Yoklama — çok sütun, sadece isim + imza
         ══════════════════════════════════════════════════ -->
    <div class="sablon-yoklama" id="tblYoklama">
        <div id="yoklamaGrid">
            <?php foreach ($applications as $i => $a): ?>
            <div class="yoklama-item"
                 data-fields="<?= htmlspecialchars($a['selected_fields'] ?? '') ?>"
                 data-name="<?= htmlspecialchars($a['first_name'].' '.$a['last_name']) ?>">
                <span class="yoklama-name"><?= htmlspecialchars($a['first_name'].' '.$a['last_name']) ?></span>
                <div class="yoklama-sig"></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════
         ŞABLON 2: Ücret Listesi — çok sütun destekli
         ══════════════════════════════════════════════════ -->
    <div class="sablon-ucret" id="tblUcret">
        <div id="ucretGrid">
            <!-- Başlık satırı (her sütunda tekrar etmez ama görsel açıdan güzel) -->
            <div class="ucret-header">
                <span style="flex:2">Ad Soyad</span>
                <span style="flex:1.2">Oturum</span>
                <span style="width:68px;text-align:right;flex-shrink:0">Ücret (₺)</span>
                <span style="width:60px;flex-shrink:0">Durum</span>
                <span style="width:50px;flex-shrink:0">İmza</span>
            </div>
            <?php foreach ($applications as $a): ?>
            <div class="ucret-item"
                 data-fields="<?= htmlspecialchars($a['selected_fields'] ?? '') ?>"
                 data-name="<?= htmlspecialchars($a['first_name'].' '.$a['last_name']) ?>"
                 data-amount="<?= (float)$a['total_amount'] ?>"
                 data-status="<?= htmlspecialchars($a['status']) ?>">
                <span class="ucret-item-name"><?= htmlspecialchars($a['first_name'].' '.$a['last_name']) ?></span>
                <span class="ucret-item-type"><?= htmlspecialchars($a['selected_fields'] ?? '—') ?></span>
                <span class="ucret-item-amt"><?= number_format((float)$a['total_amount'],2) ?></span>
                <span class="ucret-item-durum"><?= $durumMap[$a['status']] ?? $a['status'] ?></span>
                <div class="ucret-item-sig"></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════
         ŞABLON 3: Tüm Veriler
         ══════════════════════════════════════════════════ -->
    <div class="sablon-tumdata" id="tblTumdata">
        <table>
            <thead>
                <tr>
                    <th>Ad Soyad</th>
                    <th>Telefon</th>
                    <th>Sınav Türü</th>
                    <th>Ücret</th>
                    <th>Durum</th>
                    <th>Veli</th>
                    <th>Veli Tel</th>
                    <th>Tarih</th>
                </tr>
            </thead>
            <tbody id="tumBody">
            <?php
            $durumMap2 = ['applied'=>'Bekliyor','payment_notified'=>'Bildirildi','paid'=>'Ödendi','cancelled'=>'İptal'];
            foreach ($applications as $a):
                $guardName = trim(($a['guardian_first']??'').' '.($a['guardian_last']??''));
            ?>
            <tr class="tum-row"
                data-fields="<?= htmlspecialchars($a['selected_fields'] ?? '') ?>"
                data-name="<?= htmlspecialchars($a['first_name'].' '.$a['last_name']) ?>">
                <td style="font-weight:600;white-space:nowrap"><?= htmlspecialchars($a['first_name'].' '.$a['last_name']) ?></td>
                <td style="white-space:nowrap"><?= htmlspecialchars($a['phone']??'—') ?></td>
                <td><?= htmlspecialchars($a['selected_fields']??'—') ?></td>
                <td style="white-space:nowrap;font-weight:600"><?= number_format((float)$a['total_amount'],2) ?> ₺</td>
                <td><?= $durumMap2[$a['status']] ?? $a['status'] ?></td>
                <td style="white-space:nowrap"><?= htmlspecialchars($guardName?:'—') ?></td>
                <td style="white-space:nowrap"><?= htmlspecialchars($a['guardian_phone']??'—') ?></td>
                <td style="white-space:nowrap"><?= !empty($a['applied_at']) ? date('d.m.Y', strtotime($a['applied_at'])) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</div><!-- /print-area -->

<script>
const sablonlar = {
    yoklama : { id: 'tblYoklama', baslik: 'Yoklama Listesi'  },
    ucret   : { id: 'tblUcret',   baslik: 'Ücret Listesi'    },
    tumdata : { id: 'tblTumdata', baslik: 'Tüm Veriler'      },
};
let currentSablon  = '<?= $sablon ?>';
let currentSession = '';

function sablonDegistir(sec) {
    currentSablon = sec;
    Object.entries(sablonlar).forEach(([k, v]) => {
        document.getElementById(v.id).style.display = k === sec ? 'block' : 'none';
    });
    document.getElementById('sablonBaslik').textContent = sablonlar[sec].baslik;

    // Sütun kontrolü: yoklama ve ücret için aktif
    const colCtrl = document.getElementById('colCtrl');
    colCtrl.style.display = (sec === 'yoklama' || sec === 'ucret') ? 'flex' : 'none';

    // Başlıktaki toplamlar sadece ücret şablonunda göster
    document.getElementById('hdrTotals').style.display = sec === 'ucret' ? 'block' : 'none';

    filterBySession(currentSession);
}

function setColumns(n) {
    const col = parseInt(n);
    if (currentSablon === 'ucret') {
        document.getElementById('ucretGrid').style.columnCount = col;
    } else {
        document.getElementById('yoklamaGrid').style.columnCount = col;
    }
}

function filterBySession(session) {
    currentSession = session;
    const label = session ? ' · ' + session + ' Oturumu' : '';
    document.getElementById('sessionLabel').textContent = label;

    // Yoklama
    let yokNum = 0;
    document.querySelectorAll('.yoklama-item').forEach(item => {
        const fields = item.dataset.fields || '';
        const show = !session || fields.split(',').map(f => f.trim()).includes(session);
        item.style.display = show ? '' : 'none';
        if (show) yokNum++;
    });

    // Ücret — aynı zamanda toplamları güncelle
    let ucretNum = 0, odendi = 0, bekleyen = 0;
    document.querySelectorAll('.ucret-item').forEach(item => {
        const fields = item.dataset.fields || '';
        const show = !session || fields.split(',').map(f => f.trim()).includes(session);
        item.style.display = show ? '' : 'none';
        if (show) {
            ucretNum++;
            const amt    = parseFloat(item.dataset.amount || 0);
            const status = item.dataset.status || '';
            if (status === 'paid') odendi += amt;
            else if (status !== 'cancelled') bekleyen += amt;
        }
    });
    // Başlık toplamlarını güncelle
    document.getElementById('hdrOdendi').textContent   = odendi.toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' ₺';
    document.getElementById('hdrBekleyen').textContent = bekleyen.toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' ₺';

    // Tüm veriler
    let tumNum = 0;
    document.querySelectorAll('.tum-row').forEach(row => {
        const fields = row.dataset.fields || '';
        const show = !session || fields.split(',').map(f => f.trim()).includes(session);
        row.style.display = show ? '' : 'none';
        if (show) tumNum++;
    });

    const total = currentSablon === 'yoklama' ? yokNum : currentSablon === 'ucret' ? ucretNum : tumNum;
    document.getElementById('countLabel').textContent = total + ' kayıt';
}

// ── Sıralama ────────────────────────────────────────────────────
function sortItems(order) {
    const cmp = (a, b) => order === 'az'
        ? a.localeCompare(b, 'tr')
        : b.localeCompare(a, 'tr');

    // Yoklama
    const yokGrid = document.getElementById('yoklamaGrid');
    [...yokGrid.querySelectorAll('.yoklama-item')]
        .sort((a, b) => cmp(a.dataset.name || '', b.dataset.name || ''))
        .forEach(el => yokGrid.appendChild(el));

    // Ücret (başlık hariç)
    const ucretGrid = document.getElementById('ucretGrid');
    const ucretHeader = ucretGrid.querySelector('.ucret-header');
    [...ucretGrid.querySelectorAll('.ucret-item')]
        .sort((a, b) => cmp(a.dataset.name || '', b.dataset.name || ''))
        .forEach(el => ucretGrid.appendChild(el));
    // Başlığı en üstte tut
    if (ucretHeader) ucretGrid.insertBefore(ucretHeader, ucretGrid.firstChild);

    // Tüm veriler
    const tumBody = document.getElementById('tumBody');
    [...tumBody.querySelectorAll('.tum-row')]
        .sort((a, b) => cmp(a.dataset.name || '', b.dataset.name || ''))
        .forEach(row => tumBody.appendChild(row));

    filterBySession(currentSession);
}

// Sayfa yüklenince
sablonDegistir(currentSablon);
setColumns(document.getElementById('colCount').value);
sortItems('az');
</script>
</body>
</html>
