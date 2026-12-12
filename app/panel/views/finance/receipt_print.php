<?php
/**
 * Makbuz Baskı Sayfası — Standalone HTML (layout=false)
 * window.open() ile yeni sekmede açılır, window.print() otomatik tetiklenir.
 */

$base = defined('APP_BASE') ? APP_BASE : '';

// Yardımcı — Türkçe rakamdan yazıya
function amountToWords(float $amount): string {
    $ones  = ['','bir','iki','üç','dört','beş','altı','yedi','sekiz','dokuz',
               'on','on bir','on iki','on üç','on dört','on beş','on altı',
               'on yedi','on sekiz','on dokuz'];
    $tens  = ['','on','yirmi','otuz','kırk','elli','altmış','yetmiş','seksen','doksan'];
    $bigs  = ['','bin','milyon','milyar'];

    $intPart  = (int) floor($amount);
    $fracPart = (int) round(($amount - $intPart) * 100);

    function group3(int $n, array $ones, array $tens): string {
        $s = '';
        if ($n >= 100) { $s .= ($n >= 200 ? $ones[(int)($n/100)] : '') . 'yüz'; $n %= 100; if ($n) $s .= ' '; }
        if ($n >= 20)  { $s .= $tens[(int)($n/10)]; $n %= 10; if ($n) $s .= ' '; }
        if ($n > 0)    { $s .= $ones[$n]; }
        return trim($s);
    }

    if ($intPart === 0) {
        $words = 'sıfır';
    } else {
        $parts   = [];
        $bigIdx  = 0;
        $tmp     = $intPart;
        while ($tmp > 0) {
            $g = $tmp % 1000;
            if ($g > 0) {
                $gStr = group3($g, $ones, $tens);
                // bin grubunda 'bir bin' değil 'bin'
                if ($bigIdx === 1 && $g === 1) $gStr = '';
                $parts[] = trim($gStr . ' ' . $bigs[$bigIdx]);
            }
            $tmp    = (int)($tmp / 1000);
            $bigIdx++;
        }
        $words = implode(' ', array_reverse($parts));
        $words = trim(preg_replace('/\s+/', ' ', $words));
    }

    $result = mb_strtoupper(mb_substr($words, 0, 1)) . mb_substr($words, 1) . ' Türk Lirası';
    if ($fracPart > 0) {
        $kurus = group3($fracPart, $ones, $tens);
        $result .= ' ' . $kurus . ' Kuruş';
    }
    return $result;
}

$p            = $payment;
$amountWords  = amountToWords((float)$p['amount_paid']);
$methodLabels = ['nakit'=>'Nakit','kart'=>'Kredi/Banka Kartı','havale'=>'Havale','eft'=>'EFT','diger'=>'Diğer'];
$methodLabel  = $methodLabels[$p['payment_method']] ?? $p['payment_method'];
$instNo       = (int)($p['installment_no'] ?? 0);
$remaining    = (float)($p['remaining_amount'] ?? 0);
$isPartial    = (bool)($p['is_partial'] ?? false);
$institution  = htmlspecialchars($p['institution_name'] ?? 'Bilge Tercih Eğitim Kurumu');
$studentName  = htmlspecialchars($p['first_name'] . ' ' . $p['last_name']);
$studentNo    = htmlspecialchars($p['student_number'] ?? '—');
$class        = htmlspecialchars($p['class_name'] ?? '—');
$collector    = htmlspecialchars($p['collector_name'] ?? '—');
$receiptNo    = htmlspecialchars($p['receipt_number'] ?? $p['receipt_no'] ?? '—');
$payDate      = op_stamp((string) $p['payment_date'], (string) ($p['created_at'] ?? ''));
$dueDate      = date('d.m.Y', strtotime($p['due_date']));
$instAmount   = number_format((float)$p['inst_amount'], 2, ',', '.');
$amountPaid   = number_format((float)$p['amount_paid'], 2, ',', '.');
$amountRemain = number_format($remaining, 2, ',', '.');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Makbuz <?= $receiptNo ?></title>
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  @page {
    size: A5 portrait;
    margin: 12mm 14mm;
  }

  body {
    font-family: 'Segoe UI', Arial, sans-serif;
    font-size: 11pt;
    color: #1a1a2e;
    background: #fff;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }

  /* ── RECEIPT WRAPPER ─────────────────────────── */
  .receipt {
    max-width: 148mm;
    margin: 0 auto;
    padding: 0;
    position: relative;
  }

  /* ── HEADER ──────────────────────────────────── */
  .receipt-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-bottom: 10pt;
    border-bottom: 2pt solid #0f172a;
    margin-bottom: 10pt;
    gap: 8pt;
  }
  .receipt-logo {
    height: 40pt;
    width: auto;
  }
  .receipt-logo-ph {
    font-size: 22pt;
    line-height: 1;
  }
  .receipt-header-right {
    text-align: right;
  }
  .receipt-institution {
    font-size: 13pt;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
  }
  .receipt-subtitle {
    font-size: 8.5pt;
    color: #64748b;
    margin-top: 2pt;
  }

  /* ── MAKBUZ BAŞLIĞI ──────────────────────────── */
  .receipt-title-bar {
    background: #0f172a;
    color: #fff;
    text-align: center;
    padding: 5pt 10pt;
    border-radius: 4pt;
    margin-bottom: 10pt;
    display: flex;
    align-items: center;
    justify-content: space-between;
  }
  .receipt-title-bar .title-label {
    font-size: 12pt;
    font-weight: 700;
    letter-spacing: .5pt;
  }
  .receipt-title-bar .receipt-no {
    font-size: 9pt;
    opacity: .85;
    font-family: monospace;
  }

  /* ── TABLO ───────────────────────────────────── */
  .info-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 10pt;
    font-size: 10pt;
  }
  .info-table tr:nth-child(odd) td {
    background: #f8fafc;
  }
  .info-table td {
    padding: 4pt 6pt;
    border: .5pt solid #e2e8f0;
    vertical-align: top;
  }
  .info-table td:first-child {
    font-weight: 600;
    color: #475569;
    width: 38%;
    white-space: nowrap;
  }

  /* ── TUTAR KUTUSU ────────────────────────────── */
  .amount-box {
    border: 1.5pt solid #0f172a;
    border-radius: 4pt;
    padding: 8pt 12pt;
    margin-bottom: 10pt;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6pt;
  }
  .amount-box .amount-label {
    font-size: 10pt;
    color: #475569;
    font-weight: 600;
  }
  .amount-box .amount-value {
    font-size: 18pt;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -.5pt;
  }
  .amount-words {
    font-size: 9pt;
    color: #475569;
    margin-bottom: 10pt;
    padding: 4pt 6pt;
    background: #f1f5f9;
    border-radius: 3pt;
    border-left: 3pt solid #0f172a;
    font-style: italic;
  }

  /* ── KISMİ UYARI ─────────────────────────────── */
  .partial-note {
    background: #fef3c7;
    border: 1pt solid #f59e0b;
    border-radius: 3pt;
    padding: 5pt 8pt;
    font-size: 9pt;
    color: #92400e;
    margin-bottom: 10pt;
    display: flex;
    align-items: center;
    gap: 5pt;
  }

  /* ── İMZA ALANI ──────────────────────────────── */
  .sig-row {
    display: flex;
    gap: 12pt;
    margin-top: 14pt;
    padding-top: 10pt;
    border-top: .5pt solid #e2e8f0;
  }
  .sig-box {
    flex: 1;
    text-align: center;
  }
  .sig-line {
    border-top: .75pt solid #1a1a2e;
    margin: 0 10pt 4pt;
  }
  .sig-label {
    font-size: 8.5pt;
    color: #64748b;
  }

  /* ── FOOTER ──────────────────────────────────── */
  .receipt-footer {
    margin-top: 10pt;
    text-align: center;
    font-size: 8pt;
    color: #94a3b8;
    border-top: .5pt solid #e2e8f0;
    padding-top: 6pt;
  }

  /* ── PRINT BUTTON (ekranda görünür, baskıda gizlenir) ── */
  .print-bar {
    position: fixed;
    bottom: 0; left: 0; right: 0;
    background: #0f172a;
    padding: 10px 20px;
    display: flex;
    gap: 10px;
    justify-content: center;
    z-index: 100;
  }
  .print-bar button {
    padding: 8px 24px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
  }
  .btn-print  { background: #22c55e; color: #fff; }
  .btn-close2 { background: #334155; color: #fff; }

  @media print {
    .print-bar { display: none !important; }
    body { margin: 0; }
  }
</style>
</head>
<body>

<div class="receipt">

  <!-- HEADER -->
  <div class="receipt-header">
    <?php
    $logoPath = defined('APP_ROOT') ? APP_ROOT . '/assets/Logo.png' : '';
    if ($logoPath && file_exists($logoPath)):
    ?>
      <img src="<?= $base ?>/assets/Logo.png" alt="Logo" class="receipt-logo">
    <?php else: ?>
      <div class="receipt-logo-ph">🎓</div>
    <?php endif; ?>
    <div class="receipt-header-right">
      <div class="receipt-institution"><?= $institution ?></div>
      <div class="receipt-subtitle">Tahsilat Makbuzu</div>
    </div>
  </div>

  <!-- BAŞLIK BAR -->
  <div class="receipt-title-bar">
    <span class="title-label">TAHSİLAT MAKBUZU</span>
    <span class="receipt-no"><?= $receiptNo ?></span>
  </div>

  <!-- ÖĞRENCİ & ÖDEME BİLGİLERİ -->
  <table class="info-table">
    <tr>
      <td>Öğrenci Adı</td>
      <td><strong><?= $studentName ?></strong></td>
    </tr>
    <tr>
      <td>Öğrenci No</td>
      <td><?= $studentNo ?></td>
    </tr>
    <?php if ($class !== '—'): ?>
    <tr>
      <td>Sınıf</td>
      <td><?= $class ?></td>
    </tr>
    <?php endif; ?>
    <tr>
      <td>Taksit</td>
      <td><?= $instNo ?>. Taksit &nbsp;(Vade: <?= $dueDate ?>)</td>
    </tr>
    <tr>
      <td>Taksit Tutarı</td>
      <td>₺<?= $instAmount ?></td>
    </tr>
    <tr>
      <td>Ödeme Tarihi</td>
      <td><?= $payDate ?></td>
    </tr>
    <tr>
      <td>Ödeme Yöntemi</td>
      <td><?= htmlspecialchars($methodLabel) ?></td>
    </tr>
    <tr>
      <td>Tahsil Eden</td>
      <td><?= $collector ?></td>
    </tr>
    <?php if (!empty($p['notes'])): ?>
    <tr>
      <td>Not</td>
      <td><?= htmlspecialchars($p['notes']) ?></td>
    </tr>
    <?php endif; ?>
  </table>

  <!-- TUTAR KUTUSU -->
  <div class="amount-box">
    <div class="amount-label">TAHSİL EDİLEN TUTAR</div>
    <div class="amount-value">₺<?= $amountPaid ?></div>
  </div>

  <!-- YAZI İLE TUTAR -->
  <div class="amount-words">
    Yalnız <?= htmlspecialchars($amountWords) ?>
  </div>

  <!-- KISMİ ÖDEME UYARISI -->
  <?php if ($isPartial): ?>
  <div class="partial-note">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
      <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
      <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
    </svg>
    <span>Bu bir <strong>kısmi ödeme</strong> makbuzudur. Kalan borç: <strong>₺<?= $amountRemain ?></strong></span>
  </div>
  <?php endif; ?>

  <!-- İMZA ALANI -->
  <div class="sig-row">
    <div class="sig-box">
      <div class="sig-line"></div>
      <div class="sig-label">Tahsil Eden</div>
    </div>
    <div class="sig-box">
      <div class="sig-line"></div>
      <div class="sig-label">Veli / Öğrenci İmzası</div>
    </div>
  </div>

  <!-- FOOTER -->
  <div class="receipt-footer">
    Bu makbuz bilgisayar ortamında üretilmiştir. &bull; <?= $receiptNo ?> &bull; <?= date('d.m.Y H:i') ?>
  </div>

</div><!-- /receipt -->

<!-- PRINT BAR (sadece ekranda) -->
<div class="print-bar">
  <button class="btn-print"  onclick="window.print()">🖨️ Yazdır / PDF Kaydet</button>
  <button class="btn-close2" onclick="window.close()">Kapat</button>
</div>

<script>
// Sayfa yüklenince otomatik print dialog aç (isteğe bağlı — kaldırmak için bu satırı silin)
// window.addEventListener('load', () => setTimeout(() => window.print(), 400));
</script>
</body>
</html>
