<?php
/**
 * Evrensel Yazdırma Motoru — Ortak Başlık
 * Her print template bu dosyayı include eder.
 *
 * Gerekli değişkenler (PrintController'dan gelir):
 *   $settings   — system_settings key=>value dizisi
 *   $base       — APP_BASE
 *   $docType    — Belge başlığı (ör: "TAHSİLAT MAKBUZU")
 *   $docRef     — Referans/numara (ör: "MKB-202603-00047")
 *   $printOrient — 'portrait' | 'landscape'  (varsayılan: portrait)
 */

$printOrient = $printOrient ?? 'portrait';

$instName    = $settings['institution_name']    ?? (class_exists('SystemSettings') ? SystemSettings::get('institution_name') : 'Bilge Tercih Eğitim Kurumu');
$instPhone   = $settings['institution_phone']   ?? '';
$instEmail   = $settings['institution_email']   ?? '';
$instAddress = $settings['institution_address'] ?? '';
$instWeb     = $settings['institution_website'] ?? 'bilgetercih.com';

// Türkçe rakamdan yazıya çeviri (tüm print template'leri kullanabilir)
if (!function_exists('amountToWords')) {
    function amountToWords(float $amount): string {
        $ones = [
            '', 'bir', 'iki', 'üç', 'dört', 'beş', 'altı', 'yedi', 'sekiz', 'dokuz',
            'on','on bir','on iki','on üç','on dört','on beş','on altı',
            'on yedi','on sekiz','on dokuz',
        ];
        $tens  = ['','on','yirmi','otuz','kırk','elli','altmış','yetmiş','seksen','doksan'];
        $bigs  = ['', 'bin', 'milyon', 'milyar'];

        $g3 = function(int $n) use ($ones, $tens): string {
            $s = '';
            if ($n >= 100) {
                $s .= ($n >= 200 ? $ones[(int)($n / 100)] . ' ' : '') . 'yüz';
                $n %= 100;
                if ($n) $s .= ' ';
            }
            if ($n >= 20) { $s .= $tens[(int)($n / 10)]; $n %= 10; if ($n) $s .= ' '; }
            if ($n > 0)   { $s .= $ones[$n]; }
            return trim($s);
        };

        $intPart  = (int) floor($amount);
        $fracPart = (int) round(($amount - $intPart) * 100);

        if ($intPart === 0) {
            $words = 'sıfır';
        } else {
            $parts  = [];
            $bigIdx = 0;
            $tmp    = $intPart;
            while ($tmp > 0) {
                $grp = $tmp % 1000;
                if ($grp > 0) {
                    $gStr = $g3($grp);
                    if ($bigIdx === 1 && $grp === 1) $gStr = '';
                    $parts[] = trim($gStr . ($bigs[$bigIdx] ? ' ' . $bigs[$bigIdx] : ''));
                }
                $tmp    = (int)($tmp / 1000);
                $bigIdx++;
            }
            $words = implode(' ', array_reverse($parts));
            $words = trim(preg_replace('/\s+/', ' ', $words));
        }

        $result = mb_strtoupper(mb_substr($words, 0, 1)) . mb_substr($words, 1) . ' Türk Lirası';
        if ($fracPart > 0) {
            $kStr   = $g3($fracPart);
            $result .= ' ' . $kStr . ' Kuruş';
        }
        return $result;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars(($docType ?? 'Belge') . ($docRef ? ' · ' . $docRef : '')) ?></title>
<style>
/* ── RESET ─────────────────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

/* ── SAYFA ─────────────────────────────────────────────────── */
@page {
    size: A4 <?= $printOrient ?>;
    margin: 1.2cm 1.4cm 1.8cm 1.4cm;
}

body {
    font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
    font-size: 10.5pt;
    color: #1a1a2e;
    background: #fff;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

.pw { max-width: <?= $printOrient === 'landscape' ? '270mm' : '180mm' ?>; margin: 0 auto; }

/* ── LETTERHEAD ─────────────────────────────────────────────── */
.lh {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    padding-bottom: 9pt;
    border-bottom: 2.5pt solid #0f172a;
    margin-bottom: 14pt;
    gap: 12pt;
}
.lh-logo { height: 46pt; width: auto; flex-shrink: 0; }
.lh-logo-ph { font-size: 28pt; line-height: 1; flex-shrink: 0; }
.lh-center { flex: 1; }
.lh-name   { font-size: 14pt; font-weight: 800; color: #0f172a; line-height: 1.2; }
.lh-sub    { font-size: 8pt; color: #64748b; margin-top: 2pt; }
.lh-right  { text-align: right; font-size: 8pt; color: #475569; line-height: 1.8; flex-shrink: 0; }
.lh-right strong { color: #0f172a; font-size: 8.5pt; }

/* ── BELGE BAŞLIK BANDI ─────────────────────────────────────── */
.doc-band {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #0f172a;
    color: #fff;
    padding: 5pt 10pt;
    border-radius: 3pt;
    margin-bottom: 14pt;
}
.doc-band .doc-type  { font-size: 12pt; font-weight: 700; letter-spacing: .5pt; }
.doc-band .doc-refno { font-size: 9pt; font-family: 'Courier New', monospace; opacity: .85; }

/* ── BİLGİ TABLOLARI ────────────────────────────────────────── */
.pt {
    width: 100%;
    border-collapse: collapse;
    font-size: 9.5pt;
    margin-bottom: 12pt;
}
.pt th {
    background: #f1f5f9;
    font-weight: 700;
    text-align: left;
    padding: 5pt 6pt;
    border: .5pt solid #cbd5e1;
    color: #334155;
    white-space: nowrap;
}
.pt th.r { text-align: right; }
.pt td {
    padding: 4pt 6pt;
    border: .5pt solid #e2e8f0;
    vertical-align: top;
}
.pt tr:nth-child(even) td { background: #f8fafc; }
.pt td.r  { text-align: right; font-variant-numeric: tabular-nums; }
.pt td.c  { text-align: center; }
.pt td.b  { font-weight: 700; }
.pt td.sm { font-size: 8.5pt; color: #64748b; }
.pt tfoot td {
    font-weight: 700;
    background: #e2e8f0 !important;
    border-top: 1.5pt solid #0f172a;
}
.pt tfoot td.r { font-size: 11pt; }

/* ── TUTAR VURGU ────────────────────────────────────────────── */
.amt-box {
    display: flex;
    align-items: center;
    justify-content: space-between;
    border: 1.5pt solid #0f172a;
    border-radius: 3pt;
    padding: 7pt 12pt;
    margin-bottom: 8pt;
}
.amt-box .lbl   { font-size: 10pt; font-weight: 700; color: #475569; }
.amt-box .val   { font-size: 20pt; font-weight: 800; letter-spacing: -.5pt; }
.amt-words {
    font-size: 9pt; font-style: italic; color: #475569;
    padding: 4pt 8pt;
    background: #f1f5f9;
    border-left: 3pt solid #0f172a;
    border-radius: 2pt;
    margin-bottom: 12pt;
}

/* ── BİLGİ SÜTUNLARI ────────────────────────────────────────── */
.info-grid {
    display: grid;
    grid-template-columns: 140pt 1fr;
    gap: 3pt 12pt;
    margin-bottom: 12pt;
    font-size: 9.5pt;
}
.info-grid .k { font-weight: 600; color: #475569; }
.info-grid .v { color: #1a1a2e; }

/* ── DURUM BADGE ────────────────────────────────────────────── */
.badge-ok      { color: #16a34a; font-weight: 700; }
.badge-warn    { color: #d97706; font-weight: 700; }
.badge-danger  { color: #dc2626; font-weight: 700; }

/* ── SAYFA SONU ─────────────────────────────────────────────── */
.page-break { page-break-before: always; }
.no-break   { page-break-inside: avoid; }

/* ── EKRAN ÇUBUĞU ───────────────────────────────────────────── */
.screen-bar {
    position: fixed; bottom: 0; left: 0; right: 0;
    background: #0f172a; padding: 10px 20px;
    display: flex; gap: 10px; justify-content: center; z-index: 999;
    box-shadow: 0 -2px 12px rgba(0,0,0,.35);
}
.screen-bar button {
    padding: 8px 22px; border: none; border-radius: 6px;
    cursor: pointer; font-size: 14px; font-weight: 600; letter-spacing: .2px;
}
.btn-p { background: #22c55e; color: #fff; }
.btn-c { background: #475569; color: #fff; }

/* ── PRINT KURALLAR ─────────────────────────────────────────── */
@media print {
    .screen-bar { display: none !important; }
    .no-print   { display: none !important; }
    body { margin: 0; }
}
</style>
</head>
<body>
<div class="pw">

<!-- LETTERHEAD -->
<div class="lh">
    <?php
    $logoFile = defined('APP_ROOT') ? APP_ROOT . '/assets/Logo.png' : '';
    if ($logoFile && file_exists($logoFile)):
    ?>
        <img src="<?= $base ?>/assets/Logo.png" alt="Logo" class="lh-logo">
    <?php else: ?>
        <div class="lh-logo-ph">🎓</div>
    <?php endif; ?>
    <div class="lh-center">
        <div class="lh-name"><?= htmlspecialchars($instName) ?></div>
        <?php if ($instAddress): ?>
            <div class="lh-sub"><?= htmlspecialchars($instAddress) ?></div>
        <?php endif; ?>
    </div>
    <div class="lh-right">
        <?php if ($instPhone): ?><div><strong>Tel:</strong> <?= htmlspecialchars($instPhone) ?></div><?php endif; ?>
        <?php if ($instEmail): ?><div><strong>E-posta:</strong> <?= htmlspecialchars($instEmail) ?></div><?php endif; ?>
        <div><strong>Web:</strong> <?= htmlspecialchars($instWeb) ?></div>
        <div><strong>Tarih:</strong> <?= date('d.m.Y') ?> &nbsp; <strong>Saat:</strong> <?= date('H:i') ?></div>
    </div>
</div>

<!-- BELGE BAŞLIK BANDI -->
<div class="doc-band">
    <span class="doc-type"><?= htmlspecialchars($docType ?? '') ?></span>
    <?php if (!empty($docRef)): ?>
        <span class="doc-refno"><?= htmlspecialchars($docRef) ?></span>
    <?php endif; ?>
</div>
