<?php
// Dosya: /app/views/bursluluk.php — Halka Açık Online Bursluluk Sınavı Başvuru & Seans Değiştirme Ekranı
$b             = defined('BASE_URL') ? BASE_URL : '';
$tableReady    = !empty($data['tableReady']);
$settings      = $data['settings'] ?? [];
$siniflar      = $data['siniflar'] ?? [];
$csrfToken     = (string) ($data['csrfToken'] ?? '');
$activeTab     = (string) ($data['activeTab'] ?? 'basvuru');
$okulListesi   = is_array($data['okulListesi'] ?? null) ? $data['okulListesi'] : [];
$errors        = $data['errors'] ?? [];
$successMsg    = $data['successMsg'] ?? null;
$infoMsg       = $data['infoMsg'] ?? null;
$old           = $data['old'] ?? [];
$cardApp       = $data['cardApp'] ?? null;
$isDuplicate   = !empty($data['isDuplicate']);
$fromQrScan    = !empty($data['fromQrScan']);
$lookupResults = $data['lookupResults'] ?? null;
$lookupQuery   = (string) ($data['lookupQuery'] ?? '');

$examTitle        = (string) ($settings['title'] ?? 'Bilge Tercih Ücretsiz Bursluluk Sınavı');
$examDate         = (string) ($settings['date'] ?? '');
$examDatesLabel   = (string) ($settings['exam_dates_label'] ?? '');
$deadlineTs       = $settings['deadline_ts'] ?? null;
$isDeadlinePassed = !empty($settings['is_deadline_passed']);
$canApply         = !empty($settings['can_apply']);
$roomsPublished   = !empty($settings['rooms_published']);
$sessions         = is_array($settings['sessions'] ?? null) ? $settings['sessions'] : [];
$examNote         = (string) ($settings['note'] ?? '');

/** Seans etiketini iki satıra böler: "20 Şubat 2027 Cumartesi — 10:00 (1. Seans)" → [gün, saat (seans)] */
$btbSeansLines = static function (string $label): array {
    if (preg_match('/^(.*?)[\s—–-]*(\d{1,2}:\d{2}.*)$/u', $label, $m) && trim($m[1]) !== '') {
        return [trim($m[1]), trim($m[2])];
    }
    return [$label, ''];
};
$btbSeansHtml = static function (string $label) use ($btbSeansLines): string {
    [$l1, $l2] = $btbSeansLines($label);
    $h = '<span class="btb-sl1">' . htmlspecialchars($l1) . '</span>';
    if ($l2 !== '') {
        $h .= '<span class="btb-sl2">' . htmlspecialchars($l2) . '</span>';
    }
    return '<span class="btb-sl">' . $h . '</span>';
};

$sinifLabel = static function (string $code) use ($siniflar): string {
    return $siniflar[$code] ?? $code;
};

$statusBadge = static function (string $status): array {
    return match ($status) {
        'onaylandi'    => ['Onaylandı', '#15803d', '#dcfce7'],
        'sinava_girdi' => ['Sınava Girdi', '#1d4ed8', '#dbeafe'],
        'iptal'        => ['İptal', '#b91c1c', '#fee2e2'],
        default        => ['Başvuru Alındı', '#b45309', '#fef3c7'],
    };
};
?>
<style>
    .btb-hero {
        background: linear-gradient(135deg, #1A2B4C 0%, #243b67 52%, #8B1538 100%);
        color: #ffffff;
        padding: 4.5rem 5% 3.5rem;
        text-align: center;
        position: relative;
        overflow: hidden;
    }
    .btb-hero::after {
        content: "";
        position: absolute;
        inset: 0;
        background: radial-gradient(circle at 85% 20%, rgba(244, 196, 48, 0.16), transparent 45%);
        pointer-events: none;
    }
    .btb-hero-inner {
        position: relative;
        z-index: 1;
        max-width: 860px;
        margin: 0 auto;
    }
    .btb-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: rgba(244, 196, 48, 0.18);
        border: 1px solid rgba(244, 196, 48, 0.55);
        color: #F4C430;
        padding: 6px 16px;
        border-radius: 999px;
        font-size: 0.85rem;
        font-weight: 800;
        letter-spacing: 0.6px;
        text-transform: uppercase;
        margin-bottom: 16px;
    }
    .btb-hero h1 {
        font-size: 2.45rem;
        font-weight: 900;
        line-height: 1.18;
        margin-bottom: 14px;
        text-shadow: 0 2px 10px rgba(0,0,0,0.28);
    }
    .btb-hero-sub {
        font-size: 1.06rem;
        color: rgba(255,255,255,0.9);
        max-width: 680px;
        margin: 0 auto 22px;
    }
    .btb-pills {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 10px;
    }
    .btb-pill {
        background: rgba(255,255,255,0.12);
        border: 1px solid rgba(255,255,255,0.22);
        backdrop-filter: blur(4px);
        color: #fff;
        padding: 8px 15px;
        border-radius: 10px;
        font-size: 0.9rem;
        font-weight: 600;
    }
    .btb-pill-warn {
        background: rgba(244, 196, 48, 0.22);
        border-color: rgba(244, 196, 48, 0.65);
        color: #F4C430;
        font-weight: 800;
    }

    .btb-shell {
        max-width: 1120px;
        margin: -28px auto 4rem;
        padding: 0 20px;
        position: relative;
        z-index: 2;
    }

    .btb-tabs {
        display: inline-flex;
        background: #ffffff;
        padding: 6px;
        border-radius: 14px;
        box-shadow: 0 8px 24px rgba(26, 43, 76, 0.14);
        margin-bottom: 22px;
        gap: 6px;
        flex-wrap: wrap;
    }
    .btb-tab-btn {
        border: none;
        background: transparent;
        color: #334155;
        font-weight: 700;
        font-size: 0.95rem;
        padding: 11px 20px;
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .btb-tab-btn.active {
        background: #1A2B4C;
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(26, 43, 76, 0.28);
    }
    .btb-tab-btn:not(.active):hover {
        background: #f1f5f9;
        color: #1A2B4C;
    }

    .btb-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.55fr) minmax(290px, 0.9fr);
        gap: 24px;
        align-items: start;
    }
    .btb-card {
        background: #ffffff;
        border-radius: 18px;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
        border: 1px solid #e2e8f0;
        overflow: hidden;
    }
    .btb-card-head {
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 18px 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }
    .btb-card-head h2 {
        font-size: 1.25rem;
        color: #1A2B4C;
        margin: 0;
        font-weight: 800;
    }
    .btb-card-body {
        padding: 24px;
    }

    .btb-alert {
        border-radius: 12px;
        padding: 14px 18px;
        margin-bottom: 20px;
        font-size: 0.94rem;
    }
    .btb-alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
    }
    .btb-alert-error ul {
        margin: 6px 0 0 18px;
    }
    .btb-alert-success {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #166534;
    }
    .btb-alert-info {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1e40af;
    }

    .btb-section-label {
        font-size: 0.82rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.8px;
        color: #8B1538;
        margin: 4px 0 14px;
        padding-bottom: 6px;
        border-bottom: 2px solid #f1f5f9;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .btb-form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        margin-bottom: 16px;
    }
    .btb-fg {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin-bottom: 16px;
    }
    .btb-form-row .btb-fg {
        margin-bottom: 0;
    }
    .btb-fg label {
        font-size: 0.9rem;
        font-weight: 700;
        color: #1e293b;
    }
    .btb-req {
        color: #8B1538;
    }
    .btb-opt {
        color: #64748b;
        font-weight: 500;
        font-size: 0.8rem;
    }
    .btb-fg input,
    .btb-fg select,
    .btb-fg textarea {
        width: 100%;
        padding: 12px 14px;
        border: 1.5px solid #cbd5e1;
        border-radius: 10px;
        font-size: 1rem;
        color: #0f172a;
        background: #ffffff;
        transition: border-color 0.2s, box-shadow 0.2s;
    }
    .btb-fg input:focus,
    .btb-fg select:focus,
    .btb-fg textarea:focus {
        outline: none;
        border-color: #1A2B4C;
        box-shadow: 0 0 0 3px rgba(26, 43, 76, 0.14);
    }

    .btb-sessions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }
    .btb-session-opt {
        position: relative;
    }
    .btb-session-opt input {
        position: absolute;
        opacity: 0;
        width: 1px;
        height: 1px;
    }
    .btb-session-opt label {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 14px;
        border: 1.5px solid #cbd5e1;
        border-radius: 11px;
        cursor: pointer;
        font-weight: 600;
        font-size: 0.92rem;
        color: #1e293b;
        background: #f8fafc;
        transition: all 0.2s ease;
    }
    .btb-sl { display: block; line-height: 1.35; }
    .btb-sl .btb-sl1 { display: block; font-weight: 700; }
    .btb-sl .btb-sl2 { display: block; font-weight: 600; font-size: 0.86rem; opacity: 0.85; }
    .btb-session-opt input:checked + label {
        border-color: #8B1538;
        background: #fff1f5;
        color: #8B1538;
        box-shadow: 0 0 0 2px rgba(139, 21, 56, 0.15);
    }

    .btb-kvkk {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 11px;
        padding: 13px 15px;
        margin: 18px 0 22px;
        font-size: 0.87rem;
        color: #334155;
        cursor: pointer;
    }
    .btb-kvkk input {
        width: 18px;
        height: 18px;
        margin-top: 2px;
        flex-shrink: 0;
        accent-color: #8B1538;
    }

    .btb-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: none;
        border-radius: 12px;
        padding: 13px 22px;
        font-size: 1rem;
        font-weight: 800;
        cursor: pointer;
        text-decoration: none;
        transition: transform 0.15s ease, box-shadow 0.2s ease, background 0.2s ease;
    }
    .btb-btn:hover {
        transform: translateY(-1px);
    }
    .btb-btn-primary {
        background: linear-gradient(135deg, #8B1538 0%, #b11d49 100%);
        color: #ffffff;
        box-shadow: 0 6px 18px rgba(139, 21, 56, 0.32);
        width: 100%;
    }
    .btb-btn-navy {
        background: #1A2B4C;
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(26, 43, 76, 0.24);
    }
    .btb-btn-whatsapp {
        background: #16a34a;
        color: #ffffff;
    }
    .btb-btn-outline {
        background: #ffffff;
        color: #1A2B4C;
        border: 1.5px solid #cbd5e1;
    }

    .btb-side-list {
        list-style: none;
        display: flex;
        flex-direction: column;
        gap: 14px;
    }
    .btb-side-list li {
        display: flex;
        gap: 12px;
        align-items: flex-start;
        font-size: 0.93rem;
        color: #334155;
    }
    .btb-side-icon {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #eff6ff;
        color: #1A2B4C;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        font-size: 1.05rem;
    }

    /* Sınav Giriş Kartı */
    .btb-ticket {
        border: 2px solid #1A2B4C;
        border-radius: 18px;
        background: #ffffff;
        overflow: hidden;
        box-shadow: 0 12px 32px rgba(26, 43, 76, 0.14);
        margin-bottom: 22px;
    }
    .btb-ticket-head {
        background: linear-gradient(135deg, #1A2B4C 0%, #8B1538 100%);
        color: #ffffff;
        padding: 20px 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }
    .btb-ticket-brand {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .btb-ticket-brand img {
        width: 58px;
        height: 58px;
        border-radius: 50%;
        background: #ffffff;
        padding: 3px;
        object-fit: contain;
    }
    .btb-ticket-no {
        background: #F4C430;
        color: #1A2B4C;
        padding: 8px 16px;
        border-radius: 10px;
        font-weight: 900;
        font-size: 1.08rem;
        letter-spacing: 0.8px;
    }
    .btb-ticket-qr-wrap {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 20px;
        flex-wrap: wrap;
    }
    .btb-ticket-info-col {
        flex: 1;
        min-width: 260px;
    }
    .btb-qr-box {
        width: 138px;
        flex-shrink: 0;
        background: #ffffff;
        border: 1.5px solid #cbd5e1;
        border-radius: 14px;
        padding: 10px;
        text-align: center;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
    }
    .btb-qr-box svg {
        display: block;
        width: 116px;
        height: 116px;
        margin: 0 auto 6px;
    }
    .btb-qr-code-txt {
        font-size: 0.72rem;
        font-weight: 900;
        color: #1A2B4C;
        letter-spacing: 0.5px;
    }
    .btb-qr-caption {
        font-size: 0.67rem;
        color: #64748b;
        line-height: 1.25;
        margin-top: 2px;
    }
    .btb-ticket-body {
        padding: 22px 24px;
    }
    .btb-ticket-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 16px;
    }
    .btb-ticket-table td {
        padding: 10px 8px;
        border-bottom: 1px dashed #cbd5e1;
        font-size: 0.96rem;
    }
    .btb-ticket-table td:first-child {
        width: 38%;
        color: #64748b;
        font-weight: 700;
    }
    .btb-ticket-table td:last-child {
        color: #0f172a;
        font-weight: 700;
    }
    .btb-ticket-foot {
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        padding: 14px 24px;
        font-size: 0.86rem;
        color: #475569;
        display: flex;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }
    .btb-ticket-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 18px;
    }
    .btb-change-box {
        margin-top: 18px;
        background: #f8fafc;
        border: 1.5px solid #cbd5e1;
        border-radius: 14px;
        padding: 16px 18px;
    }
    .btb-change-box h4 {
        margin: 0 0 6px;
        color: #1A2B4C;
        font-size: 1rem;
        font-weight: 800;
    }
    .btb-change-box p {
        margin: 0 0 12px;
        font-size: 0.86rem;
        color: #475569;
    }

    @media (max-width: 900px) {
        .btb-hero {
            padding: 2.6rem 5% 3rem;
        }
        .btb-hero h1 {
            font-size: 1.7rem;
        }
        .btb-grid {
            grid-template-columns: 1fr;
        }
        .btb-form-row,
        .btb-sessions {
            grid-template-columns: 1fr;
        }
        .btb-tabs {
            width: 100%;
        }
        .btb-tab-btn {
            flex: 1;
            justify-content: center;
            font-size: 0.88rem;
            padding: 10px 12px;
        }
        .btb-card-body {
            padding: 18px;
        }
        .btb-qr-box {
            margin: 0 auto;
        }
    }

    @media print {
        .top-header,
        .mobile-bottom-bar,
        .mobil-acilir-menu,
        footer,
        .btb-hero,
        .btb-no-print {
            display: none !important;
        }
        body {
            background: #ffffff !important;
            padding-bottom: 0 !important;
        }
        .btb-shell {
            margin: 0 !important;
            padding: 0 !important;
            max-width: 100% !important;
        }
        .btb-ticket {
            box-shadow: none !important;
            border: 2px solid #000 !important;
            page-break-inside: avoid;
        }
        .btb-ticket-head {
            background: #1A2B4C !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .btb-ticket-no {
            background: #F4C430 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    }
</style>

<section class="btb-hero">
    <div class="btb-hero-inner">
        <div class="btb-badge">🎓 Ücretsiz Bursluluk Sınavı</div>
        <h1><?= htmlspecialchars($examTitle) ?></h1>
        <p class="btb-hero-sub">
            <?= htmlspecialchars($examDate) ?>
        </p>
        <div class="btb-pills">
            <?php if ($examDatesLabel !== ''): ?>
                <span class="btb-pill btb-pill-warn">📅 Sınav Tarihleri: <?= htmlspecialchars($examDatesLabel) ?></span>
            <?php endif; ?>
            <span class="btb-pill">🏆 %100'e Varan Eğitim Bursu</span>
            <span class="btb-pill">🗓️ <?= count($sessions) ?> Seans Seçeneği</span>
            <?php if ($deadlineTs): ?>
                <span class="btb-pill btb-pill-warn">
                    ⏳ Son Başvuru: <?= date('d.m.Y H:i', (int) $deadlineTs) ?>
                </span>
            <?php endif; ?>
        </div>
        <?php if ($roomsPublished): ?>
            <div style="margin-top:18px">
                <button type="button" onclick="btbSwitchTab('sorgula'); document.getElementById('f_lookup') && document.getElementById('f_lookup').focus();"
                        class="btb-btn" style="background:#F4C430;color:#1A2B4C;box-shadow:0 6px 20px rgba(244,196,48,.45)">
                    📢 Sınav Salonları Açıklandı! Sınav Yerinizi &amp; Sıra Numaranızı Sorgulayın →
                </button>
            </div>
        <?php endif; ?>
    </div>
</section>

<main class="btb-shell">
    <?php if (!$tableReady): ?>
        <div class="btb-card" style="max-width:720px;margin:24px auto">
            <div class="btb-card-body" style="text-align:center;padding:38px 24px">
                <div style="font-size:3rem;margin-bottom:12px">🎓</div>
                <h2 style="color:#1A2B4C;margin-bottom:10px">Online Bursluluk Başvuru Sistemi Hazırlanıyor</h2>
                <p style="color:#475569;margin-bottom:22px">
                    Başvuru formu kısa süre içinde aktif olacaktır. Hemen ön kayıt yaptırmak veya bilgi almak için bizi arayabilirsiniz.
                </p>
                <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
                    <a href="tel:05538275107" class="btb-btn btb-btn-navy">📞 0553 827 51 07</a>
                    <a href="https://wa.me/905538275107?text=Merhaba%2C%20bursluluk%20s%C4%B1nav%C4%B1%20hakk%C4%B1nda%20bilgi%20almak%20istiyorum." target="_blank" rel="noopener" class="btb-btn btb-btn-whatsapp">💬 WhatsApp Bilgi</a>
                </div>
            </div>
        </div>
    <?php else: ?>

        <?php
        $renderTicket = static function (array $app) use ($b, $examTitle, $examNote, $sinifLabel, $statusBadge, $sessions, $canApply, $roomsPublished, $csrfToken, $deadlineTs, $btbSeansHtml): void {
            [$stLabel, $stColor, $stBg] = $statusBadge((string) ($app['status'] ?? 'yeni'));
            $appNo    = (string) ($app['application_no'] ?? '');
            $curSeans = (string) ($app['seans'] ?? '');
            $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $host     = $_SERVER['HTTP_HOST'] ?? 'bilgetercih.com';
            $qrTarget = $scheme . $host . $b . '/bursluluk?kod=' . rawurlencode($appNo);
            $qrSvg    = '';
            if (class_exists('QrCodeSvg') && $appNo !== '') {
                try {
                    $qrSvg = QrCodeSvg::render($qrTarget, 116, '#0f172a', '#ffffff');
                } catch (Throwable $ignore) {
                    $qrSvg = '';
                }
            }
            $waText   = rawurlencode(
                "Merhaba, Bilge Tercih Bursluluk Sınavı başvurum hakkında bilgi almak istiyorum.\n"
                . "Başvuru No: " . $appNo . "\n"
                . "Öğrenci: " . ($app['ad_soyad'] ?? '') . " (" . ($app['sinif'] ?? '') . ")\n"
                . "Seans: " . $curSeans
            );
            $isInternal = !empty($app['is_internal']);
            // Kurum öğrencisi: seansı kurum atar. Henüz atanmadıysa giriş kartı yerine bilgilendirme gösterilir.
            if ($isInternal && trim($curSeans) === '') {
                ?>
                <div class="btb-alert btb-alert-info btb-no-print" style="margin:0 0 18px;padding:22px;text-align:center">
                    <div style="font-size:2rem;margin-bottom:6px">🎓</div>
                    <strong style="font-size:1.05rem"><?= htmlspecialchars((string) ($app['ad_soyad'] ?? '')) ?></strong>
                    <p style="margin:10px 0 0;color:#334155;line-height:1.6"><?= htmlspecialchars(BurslulukInternal::PENDING_NOTICE) ?></p>
                    <div style="margin-top:14px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
                        <a href="tel:05538275107" class="btb-btn btb-btn-navy">📞 0553 827 51 07</a>
                    </div>
                </div>
                <?php
                return;
            }
            $canChangeSession = !$isInternal && $canApply && !in_array((string) ($app['status'] ?? ''), ['iptal', 'sinava_girdi'], true) && !empty($sessions);
            $uid = preg_replace('/[^A-Za-z0-9]/', '', $appNo);
            ?>
            <div class="btb-ticket">
                <div class="btb-ticket-head">
                    <div class="btb-ticket-brand">
                        <img src="<?= htmlspecialchars($b) ?>/assets/Logo.png" alt="Bilge Tercih">
                        <div>
                            <div style="font-size:0.78rem;letter-spacing:1px;opacity:0.85;text-transform:uppercase;font-weight:700">
                                Sınav Giriş &amp; Başvuru Belgesi
                            </div>
                            <div style="font-size:1.15rem;font-weight:900">
                                <?= htmlspecialchars($examTitle) ?>
                            </div>
                        </div>
                    </div>
                    <div class="btb-ticket-no">
                        <?= htmlspecialchars($appNo) ?>
                    </div>
                </div>
                <div class="btb-ticket-body">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">
                        <span style="font-size:0.86rem;color:#64748b">
                            Başvuru Tarihi: <strong><?= !empty($app['created_at']) ? date('d.m.Y H:i', strtotime((string) $app['created_at'])) : date('d.m.Y H:i') ?></strong>
                        </span>
                        <span style="background:<?= $stBg ?>;color:<?= $stColor ?>;padding:4px 12px;border-radius:999px;font-size:0.82rem;font-weight:800">
                            <?= htmlspecialchars($stLabel) ?>
                        </span>
                    </div>
                    <div class="btb-ticket-qr-wrap">
                        <div class="btb-ticket-info-col">
                    <table class="btb-ticket-table">
                        <tr>
                            <td>Öğrenci Adı Soyadı</td>
                            <td><?= htmlspecialchars((string) ($app['ad_soyad'] ?? '')) ?></td>
                        </tr>
                        <tr>
                            <td>TC Kimlik No</td>
                            <td><?= htmlspecialchars((string) ($app['tc_no'] ?? '')) ?></td>
                        </tr>
                        <tr>
                            <td>Sınıf Düzeyi</td>
                            <td><?= htmlspecialchars($sinifLabel((string) ($app['sinif'] ?? ''))) ?></td>
                        </tr>
                        <tr>
                            <td>Okuduğu Okul</td>
                            <td><?= htmlspecialchars((string) ($app['okul_adi'] ?? '')) ?></td>
                        </tr>
                        <tr>
                            <td>Öğrenci Telefonu</td>
                            <td><?= htmlspecialchars(Phone::display((string) ($app['ogrenci_telefon'] ?? ''))) ?></td>
                        </tr>
                        <tr>
                            <td>Seçilen Sınav Günü &amp; Seansı</td>
                            <td style="color:#8B1538;font-size:1.02rem"><?= htmlspecialchars($curSeans) ?></td>
                        </tr>
                        <?php if ($roomsPublished && !empty($app['room_name'])): ?>
                        <tr>
                            <td>Sınav Salonu &amp; Sıra No</td>
                            <td>
                                <div style="display:inline-flex;gap:8px;flex-wrap:wrap;align-items:center">
                                    <span style="background:#1A2B4C;color:#F4C430;padding:4px 11px;border-radius:8px;font-weight:900">
                                        📍 <?= htmlspecialchars((string) ($app['room_floor'] ?? '')) ?>
                                    </span>
                                    <span style="background:#8B1538;color:#fff;padding:4px 11px;border-radius:8px;font-weight:900">
                                        🏫 <?= htmlspecialchars((string) $app['room_name']) ?>
                                    </span>
                                    <span style="background:#F4C430;color:#1A2B4C;padding:4px 11px;border-radius:8px;font-weight:900">
                                        💺 Sıra No: #<?= (int) ($app['seat_no'] ?? 0) ?>
                                    </span>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <tr>
                            <td>Sınav Salonu &amp; Sıra No</td>
                            <td style="color:#64748b;font-weight:600;font-size:0.9rem">
                                Başvurular tamamlandıktan sonra bu ekran üzerinden duyurulacaktır.
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <td>Veli Adı Soyadı</td>
                            <td><?= htmlspecialchars((string) ($app['veli_ad_soyad'] ?? '')) ?></td>
                        </tr>
                        <tr>
                            <td>Veli Telefonu</td>
                            <td><?= htmlspecialchars(Phone::display((string) ($app['veli_telefon'] ?? ''))) ?></td>
                        </tr>
                        <tr>
                            <td>Sınav Yeri</td>
                            <td>Bilge Tercih Eğitim Kurumu — Aşağı Pazarcı Mah. 1003. Sk. No:11 Manavgat / Antalya</td>
                        </tr>
                    </table>
                        </div>
                        <?php if ($qrSvg !== ''): ?>
                        <div class="btb-qr-box">
                            <?= $qrSvg ?>
                            <div class="btb-qr-code-txt"><?= htmlspecialchars($appNo) ?></div>
                            <div class="btb-qr-caption">Karekodu okutarak belge &amp; salon bilgisini doğrulayın</div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($examNote !== ''): ?>
                        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:11px 14px;font-size:0.86rem;color:#92400e">
                            <strong>📌 Hatırlatma:</strong> <?= htmlspecialchars($examNote) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Tekrar bilgi girmeden Sınav Günü / Seans Değiştirme -->
                    <?php if ($canChangeSession): ?>
                        <div class="btb-change-box btb-no-print">
                            <h4>🔄 Sınav Günü / Seansını Değiştir</h4>
                            <p>
                                Tekrar bilgi girmenize gerek kalmadan aşağıdan yeni sınav gün ve seansınızı seçip anında güncelleyebilirsiniz.
                                <?php if ($deadlineTs): ?>
                                    <br><strong>Son değişiklik tarihi:</strong> <?= date('d.m.Y H:i', (int) $deadlineTs) ?>
                                <?php endif; ?>
                            </p>
                            <form method="POST" action="<?= htmlspecialchars($b) ?>/bursluluk?sekme=sorgula">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="form_action" value="change_session">
                                <input type="hidden" name="application_no" value="<?= htmlspecialchars($appNo) ?>">
                                <div class="btb-sessions" style="margin-bottom:12px">
                                    <?php foreach ($sessions as $sIdx => $seansItem): ?>
                                        <div class="btb-session-opt">
                                            <input type="radio" id="chg_<?= $uid ?>_<?= $sIdx ?>" name="seans"
                                                   value="<?= htmlspecialchars($seansItem) ?>" <?= ($curSeans === $seansItem) ? 'checked' : '' ?> required>
                                            <label for="chg_<?= $uid ?>_<?= $sIdx ?>">
                                                <span>🗓️</span>
                                                <?= $btbSeansHtml((string) $seansItem) ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="submit" class="btb-btn btb-btn-navy" style="padding:10px 18px;font-size:0.92rem">
                                    🔄 Yeni Seansı Kaydet &amp; Giriş Kartını Güncelle
                                </button>
                            </form>
                        </div>
                    <?php elseif ($isInternal): ?>
                        <div class="btb-alert btb-alert-info btb-no-print" style="margin-top:16px;margin-bottom:0;font-size:0.86rem">
                            🎓 <?= htmlspecialchars(BurslulukInternal::FIXED_NOTICE) ?>
                        </div>
                    <?php elseif (!$canApply): ?>
                        <div class="btb-alert btb-alert-info btb-no-print" style="margin-top:16px;margin-bottom:0;font-size:0.86rem">
                            🔒 Başvuru süresi sona erdiği için online seans değişikliği kapanmıştır. Acil seans değişikliği için <strong>0553 827 51 07</strong> numarasından bize ulaşabilirsiniz.
                        </div>
                    <?php endif; ?>

                    <div class="btb-ticket-actions btb-no-print">
                        <button type="button" onclick="window.print()" class="btb-btn btb-btn-navy">
                            🖨️ Giriş Belgesini Yazdır / PDF
                        </button>
                        <a href="https://wa.me/905538275107?text=<?= $waText ?>" target="_blank" rel="noopener" class="btb-btn btb-btn-whatsapp">
                            💬 WhatsApp'tan Bilgi Al
                        </a>
                        <a href="<?= htmlspecialchars($b) ?>/bursluluk" class="btb-btn btb-btn-outline">
                            ➕ Yeni Öğrenci Başvurusu
                        </a>
                    </div>
                </div>
                <div class="btb-ticket-foot">
                    <span>📍 Aşağı Pazarcı Mah. 1003. Sk. No:11 Manavgat / Antalya</span>
                    <span>📞 0553 827 51 07 &bull; bilgetercih.com</span>
                </div>
            </div>
            <?php
        };
        ?>

        <!-- Sekmeler -->
        <div class="btb-no-print" style="display:flex;justify-content:center">
            <div class="btb-tabs">
                <button type="button" class="btb-tab-btn <?= ($activeTab === 'basvuru' && !$cardApp) ? 'active' : '' ?>" id="btnTabBasvuru" onclick="btbSwitchTab('basvuru')">
                    📝 Yeni Başvuru Formu
                </button>
                <button type="button" class="btb-tab-btn <?= ($activeTab === 'sorgula') ? 'active' : '' ?>" id="btnTabSorgula" onclick="btbSwitchTab('sorgula')">
                    🔍 Başvuru Sorgula / Seans Değiştir
                </button>
            </div>
        </div>

        <?php if ($successMsg): ?>
            <div class="btb-alert btb-alert-success btb-no-print" style="max-width:820px;margin:0 auto 18px">
                <strong>✅ <?= htmlspecialchars($successMsg) ?></strong>
            </div>
        <?php endif; ?>

        <?php if ($cardApp): ?>
            <?php if (!$successMsg): ?>
            <div class="btb-alert <?= ($isDuplicate || $fromQrScan) ? 'btb-alert-info' : 'btb-alert-success' ?> btb-no-print" style="max-width:820px;margin:0 auto 18px">
                <?php if ($fromQrScan): ?>
                    <strong>📱 Karekod Doğrulaması Başarılı:</strong> Belge numarasına ait güncel Sınav Giriş Belgesi ve salon bilgisi aşağıda görüntülenmektedir.
                <?php elseif ($isDuplicate): ?>
                    <strong>ℹ️ Kayıtlı Başvurunuz Bulundu:</strong> Bu TC Kimlik Numarası ile daha önce oluşturulmuş aktif başvurunuz aşağıda görüntülenmektedir. Dilerseniz tekrar bilgi girmeden sınav gün ve seansınızı aşağıdan değiştirebilirsiniz.
                <?php else: ?>
                    <strong>🎉 Başvurunuz Başarıyla Alındı!</strong> Aşağıdaki <strong>Sınav Giriş Belgesini</strong> yazdırabilir veya ekran görüntüsü olarak saklayabilirsiniz.
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div style="max-width:820px;margin:0 auto">
                <?php $renderTicket($cardApp); ?>
            </div>
        <?php endif; ?>

        <!-- SEKME 1: BAŞVURU FORMU -->
        <div id="paneBasvuru" class="btb-no-print" style="<?= ($activeTab === 'sorgula' || $cardApp) ? 'display:none' : '' ?>">
            <div class="btb-grid">
                <div class="btb-card">
                    <div class="btb-card-head">
                        <h2>📝 Bursluluk Sınavı Başvuru Formu</h2>
                        <span style="font-size:0.82rem;color:#8B1538;font-weight:700">
                            <span class="btb-req">*</span> Tüm öğrenci ve veli bilgileri zorunludur
                        </span>
                    </div>
                    <div class="btb-card-body">
                        <?php if (!empty($errors) && $activeTab === 'basvuru'): ?>
                            <div class="btb-alert btb-alert-error">
                                <strong>Lütfen aşağıdaki bilgileri kontrol edin:</strong>
                                <ul>
                                    <?php foreach ($errors as $err): ?>
                                        <li><?= htmlspecialchars($err) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if (!$canApply): ?>
                            <div class="btb-alert btb-alert-info" style="text-align:center;padding:24px">
                                <div style="font-size:2rem;margin-bottom:8px">🔒</div>
                                <strong><?= $isDeadlinePassed ? 'Online bursluluk başvuru süresi dolmuştur.' : 'Online bursluluk başvuruları şu an kapalıdır.' ?></strong>
                                <p style="margin-top:8px;color:#334155">
                                    Mevcut başvurunuzun giriş kartını görüntülemek için sorgulama sekmesini kullanabilir veya kurumumuzla iletişime geçebilirsiniz.
                                </p>
                                <div style="margin-top:14px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
                                    <a href="tel:05538275107" class="btb-btn btb-btn-navy">📞 0553 827 51 07</a>
                                    <button type="button" onclick="btbSwitchTab('sorgula')" class="btb-btn btb-btn-outline">🔍 Başvurumu Sorgula</button>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="btb-alert btb-alert-info" style="font-size:0.86rem;margin-bottom:14px">
                                🎓 <strong>Bilge Tercih öğrencisi misiniz?</strong> Kurum öğrencilerinin gün ve seansı kurumumuz tarafından belirlenir; bu formu doldurmanız gerekmez.
                                «Başvuru Sorgula» sekmesinden TC Kimlik No ve kayıtlı telefonunuzla giriş kartınızı alabilirsiniz.
                            </div>
                            <form method="POST" action="<?= htmlspecialchars($b) ?>/bursluluk" id="btbApplyForm">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="form_action" value="apply">
                                <!-- Honeypot spam koruması -->
                                <div style="position:absolute;left:-9999px;top:-9999px;opacity:0" aria-hidden="true">
                                    <label>Web sitesi <input type="text" name="website_url" tabindex="-1" autocomplete="off"></label>
                                </div>

                                <div class="btb-section-label">1. Öğrenci Bilgileri</div>

                                <div class="btb-form-row">
                                    <div class="btb-fg">
                                        <label for="f_ad_soyad">Öğrenci Adı Soyadı <span class="btb-req">*</span></label>
                                        <input type="text" id="f_ad_soyad" name="ad_soyad" required minlength="3" maxlength="150"
                                               placeholder="Örn: Ahmet Yılmaz"
                                               value="<?= htmlspecialchars((string) ($old['ad_soyad'] ?? '')) ?>">
                                    </div>
                                    <div class="btb-fg">
                                        <label for="f_sinif">Okuduğu Sınıf Düzeyi <span class="btb-req">*</span></label>
                                        <select id="f_sinif" name="sinif" required>
                                            <option value="">-- Sınıf Seçiniz --</option>
                                            <?php foreach ($siniflar as $code => $lbl): ?>
                                                <option value="<?= htmlspecialchars($code) ?>" <?= (($old['sinif'] ?? '') === $code) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($lbl) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="btb-form-row">
                                    <div class="btb-fg">
                                        <label for="f_okul">Okuduğu Okul <span class="btb-req">*</span></label>
                                        <input type="text" id="f_okul" name="okul_adi" required minlength="2" maxlength="150" data-okul-sec autocomplete="off"
                                               placeholder="Örn: Manavgat Anadolu Lisesi"
                                               value="<?= htmlspecialchars((string) ($old['okul_adi'] ?? '')) ?>">
                                    </div>
                                    <div class="btb-fg">
                                        <label for="f_tc">TC Kimlik No <span class="btb-req">*</span></label>
                                        <input type="text" id="f_tc" name="tc_no" required minlength="11" maxlength="11"
                                               pattern="[1-9][0-9]{10}" inputmode="numeric"
                                               placeholder="11 haneli TC Kimlik No"
                                               value="<?= htmlspecialchars((string) ($old['tc_no'] ?? '')) ?>"
                                               oninput="this.value=this.value.replace(/\D/g,'').slice(0,11)">
                                    </div>
                                </div>

                                <div class="btb-fg">
                                    <label for="f_ogr_tel">Öğrenci Cep Telefonu <span style="font-weight:500;color:#64748b;font-size:0.85em">(Yoksa Veli Telefonu yazınız)</span> <span class="btb-req">*</span></label>
                                    <input type="tel" id="f_ogr_tel" name="ogrenci_telefon" required maxlength="13" inputmode="numeric"
                                           placeholder="5XX XXX XX XX"
                                           value="<?= htmlspecialchars((string) ($old['ogrenci_telefon'] ?? '')) ?>">
                                </div>

                                <div class="btb-section-label" style="margin-top:22px">2. Veli İletişim Bilgileri</div>

                                <div class="btb-form-row">
                                    <div class="btb-fg">
                                        <label for="f_veli_ad">Veli Adı Soyadı <span class="btb-req">*</span></label>
                                        <input type="text" id="f_veli_ad" name="veli_ad_soyad" required minlength="3" maxlength="150"
                                               placeholder="Örn: Mehmet Yılmaz"
                                               value="<?= htmlspecialchars((string) ($old['veli_ad_soyad'] ?? '')) ?>">
                                    </div>
                                    <div class="btb-fg">
                                        <label for="f_veli_tel">Veli Cep Telefonu <span class="btb-req">*</span></label>
                                        <input type="tel" id="f_veli_tel" name="veli_telefon" required maxlength="13" inputmode="numeric"
                                               placeholder="5XX XXX XX XX"
                                               value="<?= htmlspecialchars((string) ($old['veli_telefon'] ?? '')) ?>">
                                    </div>
                                </div>

                                <?php if (!empty($sessions)): ?>
                                    <div class="btb-section-label" style="margin-top:22px">3. Sınav Günü ve Seansı Seçimi <span class="btb-req">*</span></div>
                                    <p style="font-size:0.85rem;color:#475569;margin:-6px 0 12px">
                                        Size en uygun gün ve seansı seçiniz. Başvuru süresi dolana kadar <strong>"Başvuru Sorgula / Seans Değiştir"</strong> sekmesinden tekrar bilgi girmeden seansınızı değiştirebilirsiniz.
                                    </p>
                                    <div class="btb-sessions">
                                        <?php foreach ($sessions as $idx => $seans): ?>
                                            <?php
                                            $checked = (($old['seans'] ?? '') === $seans) || (empty($old['seans']) && $idx === 0);
                                            ?>
                                            <div class="btb-session-opt">
                                                <input type="radio" id="seans_<?= $idx ?>" name="seans"
                                                       value="<?= htmlspecialchars($seans) ?>" <?= $checked ? 'checked' : '' ?> required>
                                                <label for="seans_<?= $idx ?>">
                                                    <span>🗓️</span>
                                                    <?= $btbSeansHtml((string) $seans) ?>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="btb-fg" style="margin-top:18px">
                                    <label for="f_notlar">Eklemek İstediğiniz Not <span class="btb-opt">(İsteğe bağlı)</span></label>
                                    <textarea id="f_notlar" name="notlar" rows="2" maxlength="500"
                                              placeholder="Örn: Kardeş başvurusu, özel durum veya sormak istedikleriniz..."><?= htmlspecialchars((string) ($old['notlar'] ?? '')) ?></textarea>
                                </div>

                                <label class="btb-kvkk">
                                    <input type="checkbox" name="kvkk_onay" value="1" required <?= !empty($old['kvkk_onay']) ? 'checked' : '' ?>>
                                    <span>
                                        <a href="<?= $b ?>/kvkk" target="_blank" rel="noopener" style="color:#8B1538;font-weight:700;text-decoration:underline">KVKK Aydınlatma Metni</a>’ni okudum;
                                        bursluluk sınavı başvurusu, burs kazanımı ve sonuç bilgilendirmesi amacıyla girdiğim bilgilerin
                                        <strong>Bilge Tercih Eğitim Kurumu</strong> tarafından kaydedilmesine ve tarafımla telefon/SMS yoluyla iletişime geçilmesine onay veriyorum. <span class="btb-req">*</span>
                                    </span>
                                </label>

                                <button type="submit" class="btb-btn btb-btn-primary">
                                    🎓 Başvuruyu Tamamla &amp; Giriş Kartı Oluştur
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sağ Bilgi Paneli -->
                <aside style="display:flex;flex-direction:column;gap:20px">
                    <div class="btb-card">
                        <div class="btb-card-head">
                            <h2>📌 Sınav Hakkında</h2>
                        </div>
                        <div class="btb-card-body">
                            <ul class="btb-side-list">
                                <li>
                                    <span class="btb-side-icon">🗓️</span>
                                    <div>
                                        <strong>2 Gün &bull; Esnek Seanslar</strong><br>
                                        Sınav 2 güne yayılmış 4 ana seansta (yoğunluğa göre ek seanslarla) düzenlenir.
                                    </div>
                                </li>
                                <li>
                                    <span class="btb-side-icon">🔄</span>
                                    <div>
                                        <strong>Kolay Seans Değişikliği</strong><br>
                                        Başvuru süresi dolmadan <strong>TC Kimlik No / Başvuru No</strong> ve kayıtlı <strong>veli veya öğrenci telefonu</strong> ile doğrulama yapıp tekrar bilgi girmeden seansınızı değiştirebilirsiniz.
                                    </div>
                                </li>
                                <li>
                                    <span class="btb-side-icon">🏆</span>
                                    <div>
                                        <strong>%100'e Varan Burs Fırsatı</strong><br>
                                        Burs kazanım süreçlerinin sağlıklı yürütülebilmesi için tüm öğrenci ve veli iletişim bilgileri eksiksiz alınmaktadır.
                                    </div>
                                </li>
                                <li>
                                    <span class="btb-side-icon">🪪</span>
                                    <div>
                                        <strong>Sınava Gelirken</strong><br>
                                        Başvuru sonrası oluşan Giriş Belgeniz (veya ekran görüntüsü) ve kimliğinizle sınav saatinden 20 dk önce kurumumuzda olunuz.
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="btb-card" style="background:linear-gradient(135deg,#1A2B4C 0%,#263d6b 100%);color:#fff;border:none">
                        <div class="btb-card-body">
                            <h3 style="color:#F4C430;margin-bottom:10px;font-size:1.1rem">📍 Kurum İletişim</h3>
                            <p style="font-size:0.9rem;opacity:0.92;margin-bottom:14px">
                                Aşağı Pazarcı Mahallesi 1003. Sk. No:11<br>
                                Manavgat / Antalya
                            </p>
                            <div style="display:flex;flex-direction:column;gap:10px">
                                <a href="tel:05538275107" class="btb-btn" style="background:#F4C430;color:#1A2B4C">
                                    📞 0553 827 51 07
                                </a>
                                <a href="https://wa.me/905538275107?text=Merhaba%2C%20bursluluk%20s%C4%B1nav%C4%B1%20hakk%C4%B1nda%20bilgi%20almak%20istiyorum." target="_blank" rel="noopener" class="btb-btn btb-btn-whatsapp">
                                    💬 WhatsApp Destek
                                </a>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>

        <!-- SEKME 2: BAŞVURU SORGULA & SEANS DEĞİŞTİR -->
        <div id="paneSorgula" style="<?= ($activeTab === 'sorgula') ? '' : 'display:none' ?>">
            <div class="btb-card btb-no-print" style="max-width:760px;margin:0 auto 24px">
                <div class="btb-card-head">
                    <h2>🔍 Başvuru Sorgula / Seans Değiştir</h2>
                </div>
                <div class="btb-card-body">
                    <p style="font-size:0.9rem;color:#475569;margin-bottom:14px">
                        Daha önce yaptığınız başvuruyu görüntüleyip <strong>Sınav Giriş Belgenizi</strong> yazdırabilir veya başvuru süresi dolmadan <strong>tekrar bilgi girmeden sınav gün ve seansınızı değiştirebilirsiniz.</strong>
                    </p>
                    <?php if (!empty($infoMsg)): ?>
                        <div class="btb-alert btb-alert-info">🎓 <?= htmlspecialchars((string) $infoMsg) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($errors) && $activeTab === 'sorgula'): ?>
                        <div class="btb-alert btb-alert-error">
                            <?php foreach ($errors as $err): ?>
                                <div><?= htmlspecialchars($err) ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= htmlspecialchars($b) ?>/bursluluk?sekme=sorgula">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="form_action" value="lookup">
                        <div class="btb-fg">
                            <label for="f_lookup">TC Kimlik No veya Başvuru No (BTB-...)</label>
                            <input type="text" id="f_lookup" name="lookup_query" required
                                   placeholder="Örn: 12345678901 veya BTB-26-7K4M9P"
                                   value="<?= htmlspecialchars($lookupQuery) ?>">
                        </div>
                        <div class="btb-fg">
                            <label for="f_lookup_tel">Doğrulama: Veli veya Öğrenci Cep Telefonu <span class="btb-req">*</span></label>
                            <input type="tel" id="f_lookup_tel" name="lookup_phone" required maxlength="13" inputmode="numeric"
                                   placeholder="Başvuruda yazdığınız 5XX XXX XX XX">
                            <small style="display:block;margin-top:5px;color:#64748b;font-size:0.8rem">Güvenliğiniz için başvuruda kayıtlı veli veya öğrenci telefonunu girmeniz gerekir.</small>
                        </div>
                        <button type="submit" class="btb-btn btb-btn-navy" style="width:100%">
                            🔍 Başvurumu Bul
                        </button>
                    </form>
                </div>
            </div>

            <?php if (is_array($lookupResults) && !empty($lookupResults)): ?>
                <div style="max-width:820px;margin:0 auto">
                    <?php foreach ($lookupResults as $appRow): ?>
                        <?php $renderTicket($appRow); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>
</main>

<script src="<?= htmlspecialchars($b) ?>/assets/panel/js/tr-upper.js?v=<?= (int) @filemtime(__DIR__ . '/../../assets/panel/js/tr-upper.js') ?>"></script>
<script src="<?= htmlspecialchars($b) ?>/assets/panel/js/phone-input.js?v=<?= (int) @filemtime(__DIR__ . '/../../assets/panel/js/phone-input.js') ?>"></script>
<?php if (!empty($okulListesi)): ?>
<script type="application/json" id="btOkulListe"><?= json_encode(['schools' => $okulListesi, 'can_add' => false], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= htmlspecialchars($b) ?>/assets/panel/js/school-picker.js?v=<?= (int) @filemtime(__DIR__ . '/../../assets/panel/js/school-picker.js') ?>"></script>
<?php endif; ?>
<script>
function btbSwitchTab(tab) {
    var pBas = document.getElementById('paneBasvuru');
    var pSor = document.getElementById('paneSorgula');
    var bBas = document.getElementById('btnTabBasvuru');
    var bSor = document.getElementById('btnTabSorgula');
    if (!pBas || !pSor) return;

    if (tab === 'sorgula') {
        pBas.style.display = 'none';
        pSor.style.display = '';
        if (bBas) bBas.classList.remove('active');
        if (bSor) bSor.classList.add('active');
    } else {
        pBas.style.display = '';
        pSor.style.display = 'none';
        if (bBas) bBas.classList.add('active');
        if (bSor) bSor.classList.remove('active');
    }
}

</script>
