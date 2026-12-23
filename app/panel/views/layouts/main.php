<?php
/**
 * Panel Ana Layout
 * ─────────────────────────────────────────────────────────────
 * Bu dosya PanelController::view() tarafından yüklenir.
 * $content_view  → render edilecek view dosyasının tam yolu
 * $page_title    → <title> ve topbar başlığı (controller'dan gelir)
 *
 * Değişkenler view() çağrısında extract() ile açılır.
 */

require_once APP_ROOT . '/config/navigation.php';
require_once APP_ROOT . '/app/panel/controllers/TermController.php';

$user      = Auth::user();
$role      = $user['role_name'] ?? 'ogrenci';
$fullName  = $user['full_name']  ?? 'Kullanıcı';
$initials  = strtoupper(
    mb_substr($user['first_name'] ?? 'K', 0, 1) .
    mb_substr($user['last_name']  ?? '', 0, 1)
);
$roleLabel    = $user['role_label'] ?? ucfirst($role);
$portal       = Auth::portal();
// Finans v2 (5c) menü sürümü: kasa kartı çalıştıysa Kasa/Tahsilatlar/Borçlular gösterilir
if (class_exists('FinanceCash') && FinanceCash::$navReady === null && !in_array($role, ['ogrenci', 'veli', 'ogretmen'], true)) {
    try {
        $__navDb = Database::getInstance()->getConnection();
        FinanceCash::$navReady = FinanceCash::ready($__navDb);
        if (class_exists('CashLedger')) {
            CashLedger::$navReady = CashLedger::ready($__navDb);
        }
    } catch (\Throwable $e) {
        FinanceCash::$navReady = false;
        if (class_exists('CashLedger')) {
            CashLedger::$navReady = false;
        }
    }
}
$navSections  = get_navigation($role, $portal);
$bottomNav    = get_bottom_nav($role, $portal);
$currentPath  = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
$pageTitle    = $page_title ?? 'Panel';

// Flash mesajı
$flash = PanelController::getFlash();

// Okunmamış bildirim sayısı (basit sorgu)
$unreadNotif = 0;
try {
    $db   = Database::getInstance()->getConnection();
    $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0"
        . ($role === 'admin' ? '' : " AND COALESCE(type, '') <> 'message'"));
    $stmt->execute([$user['id']]);
    $unreadNotif = (int) $stmt->fetchColumn();
} catch (Exception $e) {}

// Kullanıcı profil fotoğrafı (varsa)
$userPhotoPath = null;
try {
    $spStmt = $db->prepare("SELECT photo_path FROM student_profiles WHERE user_id = ? LIMIT 1");
    $spStmt->execute([$user['id']]);
    $spRow = $spStmt->fetch();
    if ($spRow && $spRow['photo_path']) $userPhotoPath = $spRow['photo_path'];
} catch (Exception $e) {}

// Avatar arka plan rengi (role'e göre)
// tema-sabit-basla: üstünde beyaz baş harf, iki temada aynı
$avatarColors = [
    'admin'     => '#dc3545',
    'yonetici'  => '#fd7e14',
    'muhasebe'  => '#ffc107',
    'kurucu'    => '#7c3aed',
    'rehberlik' => '#20c997',
    'ogretmen'  => '#2563eb',
    'ogrenci'   => '#16a34a',
    'veli'      => '#0891b2',
];
$avatarColor = $avatarColors[$role] ?? '#2563eb';
// tema-sabit-bitir

// Subdirectory desteği — tüm URL'ler bu prefix ile başlar
$base = defined('APP_BASE') ? APP_BASE : '';

// Üst bar hızlı öğrenci arama: yalnızca öğrenci listesini görebilen roller (StudentController@quickSearch ile aynı kapı)
$quickStudentAccess = Auth::roleGate(['admin', 'yonetici', 'rehberlik', 'ogretmen']) && Auth::can('students_read');
// Finans rolleri (muhasebe, kurucu) yalnızca öğrencinin Finans sekmesine ulaşmak için arar
$showQuickSearch = ($quickStudentAccess || (Auth::roleGate(['admin', 'yonetici', 'muhasebe', 'kurucu']) && Auth::can('finance_read')))
    && !MobileAccess::closesPath('/panel/ogrenciler/hizli-ara'); // telefonda kapalıysa arama da yok (v118)
?>
<!DOCTYPE html>
<html lang="tr" data-theme="light">
<head>
    <script>
    /* Tema (v22): kayıtlı seçim → yoksa cihaz teması. Sayfa çizilmeden önce uygulanır (beyaz parlama olmaz). */
    (function () {
        try {
            var t = localStorage.getItem('bt_theme');
            if (t !== 'light' && t !== 'dark') {
                t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
            }
            document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    })();
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Bilge Tercih">
<?php if (MobileAccess::isRestricted()): /* v118: «masaüstü sitesi» ve iPad kendini bilgisayar tanıtır; dokunmatikse sunucuya bildirilir */ ?>
    <script>
    (function () {
        try {
            var touch = window.matchMedia('(pointer: coarse)').matches && (navigator.maxTouchPoints || 0) > 0;
            var has = function () { return /(^|;\s*)bt_dokunmatik=1/.test(document.cookie); };
            if (touch === has()) return;
            document.cookie = 'bt_dokunmatik=' + (touch ? '1; max-age=31536000' : '; max-age=0') + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
            if (has() === touch && touch !== <?= MobileAccess::isMobileRequest() ? 'true' : 'false' ?>) location.reload();
        } catch (e) {}
    })();
    </script>
<?php endif; ?>
    <?php /* Tutar kutuları «10.000,00» (v35): sayfa betiklerinden önce yüklenir; window.btMoney */ ?>
    <script src="<?= $base ?>/assets/panel/js/money-input.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/money-input.js') ?>"></script>
    <meta name="csrf-token" content="<?= CSRF::token() ?>">
    <meta name="bt-base" content="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>">
<?php if (class_exists('WebPush') && ($btPushKey = WebPush::publicKeyForClient()) !== ''): ?>
    <meta name="bt-push-key" content="<?= htmlspecialchars($btPushKey, ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
    <title><?= htmlspecialchars($pageTitle) ?> — Bilge Tercih</title>
    <!-- Favicon & PWA Icons -->
    <link rel="icon" type="image/png" href="<?= $base ?>/assets/icons/icon-192.png?v=2">
    <link rel="shortcut icon" type="image/png" href="<?= $base ?>/assets/icons/icon-192.png?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $base ?>/assets/icons/apple-touch-icon-180.png?v=2">
    <!-- PWA Manifest -->
    <link rel="manifest" href="<?= $base ?>/manifest.json?v=2">
    <!-- Panel CSS -->
    <link rel="stylesheet" href="<?= $base ?>/assets/panel/css/panel.css?v=<?= filemtime(APP_ROOT . '/assets/panel/css/panel.css') ?>">
    <link rel="stylesheet" href="<?= $base ?>/assets/panel/css/theme.css?v=<?= filemtime(APP_ROOT . '/assets/panel/css/theme.css') ?>">
    <!-- Sayfa özel CSS varsa -->
    <?php if (!empty($extra_css)): echo $extra_css; endif; ?>
</head>
<body>

<div class="panel-wrapper">

    <!-- ── SİDEBAR ──────────────────────────────────────────── -->
    <aside class="sidebar" id="sidebar">

        <!-- Logo / Marka -->
        <div class="sb-brand">
            <?php $logo = APP_ROOT . '/assets/Logo.png'; ?>
            <?php if (file_exists($logo)): ?>
                <img src="<?= $base ?>/assets/Logo.png" alt="Bilge Tercih" class="sb-brand-logo">
            <?php else: ?>
                <div class="sb-brand-logo-ph">🎓</div>
            <?php endif; ?>
            <div class="sb-brand-name">
                <strong>Bilge Tercih</strong>
                <span>Eğitim Kurumu</span>
            </div>
            <!-- Açık / koyu tema (v22; v94: logonun sağında) -->
            <button type="button" class="sb-theme" id="themeToggle" aria-label="Koyu temaya geç" title="Tema">
                <svg class="tb-theme-moon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <svg class="tb-theme-sun" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><line x1="12" y1="2" x2="12" y2="4"/><line x1="12" y1="20" x2="12" y2="22"/><line x1="4.93" y1="4.93" x2="6.34" y2="6.34"/><line x1="17.66" y1="17.66" x2="19.07" y2="19.07"/><line x1="2" y1="12" x2="4" y2="12"/><line x1="20" y1="12" x2="22" y2="12"/><line x1="4.93" y1="19.07" x2="6.34" y2="17.66"/><line x1="17.66" y1="6.34" x2="19.07" y2="4.93"/></svg>
            </button>
        </div>

        <!-- Navigasyon -->
        <nav class="sb-nav">
            <?php
            // Tekil ↔ çoğul URL alias eşlemesi (nav item sonu → path prefix alternatifleri)
            $navAliases = [
                'ogrenciler' => ['ogrenci'],
                'ogretmenler'=> ['ogretmen'],
                'siniflar'   => ['sinif'],
                'odevler'    => ['odev'],
                'sozlesmeler'=> ['sozlesme'],
                'giderler'   => ['gider'],
                'ara'        => ['ogrenci'],
                'rapor'      => ['farklar'],   // v72: /panel/kasa/farklar → Kasa Raporu
            ];
            function navItemIsActive(string $currentPath, string $itemUrl, string $base, bool $isExact, array $aliases): bool {
                $iUrl = $base . $itemUrl;
                if ($isExact) return $currentPath === $iUrl || $currentPath === $iUrl . '/';
                if ($currentPath === $iUrl || ($itemUrl !== '/panel' && str_starts_with($currentPath, $iUrl . '/'))) return true;
                // Alias kontrolü
                $lastSeg = basename($itemUrl);
                $alts    = $aliases[$lastSeg] ?? [];
                $baseUrl = $base . dirname($itemUrl);
                foreach ($alts as $alt) {
                    $altUrl = rtrim($baseUrl, '/') . '/' . $alt;
                    if ($currentPath === $altUrl || str_starts_with($currentPath, $altUrl . '/')) return true;
                }
                return false;
            }
            foreach ($navSections as $si => $section):
                // Başlıksız tek düğme (v95: Önbüro «Anasayfa»)
                if (!empty($section['single'])):
                    foreach ($section['items'] as $item):
                        $isActive = navItemIsActive($currentPath, $item['url'], $base, true, $navAliases);
            ?>
                <a href="<?= htmlspecialchars($base . $item['url']) ?>" class="nav-item nav-home <?= $isActive ? 'active' : '' ?>" data-has-active="<?= $isActive ? '1' : '0' ?>">
                    <?= nav_icon($item['icon']) ?>
                    <span class="sb-label"><?= htmlspecialchars($item['label']) ?></span>
                </a>
            <?php
                    endforeach;
                    continue;
                endif;
                // Section içindeki herhangi bir item aktif mi?
                $sectionHasActive = false;
                foreach ($section['items'] as $item) {
                    if (!empty($item['perm']) && !Auth::can($item['perm'])) continue;
                    $isExact = ($item['icon'] === 'dashboard') || !empty($item['exact']);
                    if (navItemIsActive($currentPath, $item['url'], $base, $isExact, $navAliases)) {
                        $sectionHasActive = true; break;
                    }
                }
            ?>
                <div class="sb-section-title <?= $sectionHasActive ? 'open' : '' ?>"
                     data-section="sec-<?= $si ?>"
                     data-section-key="<?= htmlspecialchars($section['section']) ?>"
                     data-has-active="<?= $sectionHasActive ? '1' : '0' ?>"
                     role="button" tabindex="0" aria-expanded="<?= $sectionHasActive ? 'true' : 'false' ?>"
                     onclick="btAccordion(this,'sec-<?= $si ?>')">
                    <span><?= htmlspecialchars($section['section']) ?></span>
                    <svg class="sb-section-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 12 15 18 9"/>
                    </svg>
                </div>
                <div class="sb-section-items <?= $sectionHasActive ? 'open' : '' ?>" id="sec-<?= $si ?>">
                <?php foreach ($section['items'] as $item):
                    // Yetkiye bağlı item'lar: perm tanımlıysa Auth::can() kontrolü
                    if (!empty($item['perm']) && !Auth::can($item['perm'])) continue;
                    $itemUrl = $base . $item['url'];
                    $isExact = ($item['icon'] === 'dashboard') || !empty($item['exact']);
                    $isActive = navItemIsActive($currentPath, $item['url'], $base, $isExact, $navAliases);
                ?>
                <a href="<?= htmlspecialchars($itemUrl) ?>"
                   class="nav-item <?= $isActive ? 'active' : '' ?> <?= !empty($item['sub']) ? 'nav-sub' : '' ?>">
                    <?php if (!empty($item['sub'])): ?>
                        <svg class="sb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" style="opacity:.45"><polyline points="9 18 15 12 9 6"/></svg>
                    <?php else: ?>
                        <?= nav_icon($item['icon']) ?>
                    <?php endif; ?>
                    <span class="sb-label"><?= htmlspecialchars($item['label']) ?></span>
                    <?php if (!empty($item['badge']) && $unreadNotif > 0): ?>
                        <span class="nav-badge notif-count"><?= $unreadNotif ?></span>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>

        <!-- Sidebar Footer — Dönem Seçici + Kullanıcı -->
        <div class="sb-footer">
            <?php
            $showTermSelector = !in_array($portal, ['ogrenci', 'veli'], true) && !in_array($role, ['ogrenci', 'veli'], true);
            $allTerms   = $showTermSelector ? TermController::allTerms() : [];
            $activeTerm = $showTermSelector ? TermController::activeTerm() : null;
            if (!empty($allTerms)):
            ?>
            <div class="sb-term-selector" id="termSelector">
                <button class="sb-term-btn" onclick="document.getElementById('termDropdown').classList.toggle('open')"
                        title="Dönem Değiştir">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    <span class="sb-term-name"><?= htmlspecialchars($activeTerm['name'] ?? 'Dönem Seç') ?></span>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2.5" stroke-linecap="round" style="margin-left:auto;flex-shrink:0;opacity:.5">
                        <polyline points="6 9 12 15 18 9"/>
                    </svg>
                </button>
                <div class="sb-term-dropdown" id="termDropdown">
                    <?php
                    $workingTermId = (int) ($activeTerm['id'] ?? 0);
                    foreach ($allTerms as $term):
                        $isCurrent = $workingTermId === (int) $term['id'];
                    ?>
                    <form method="POST" action="<?= $base ?>/panel/donem-degistir" style="margin:0"
                          class="term-switch-form"
                          data-term-name="<?= htmlspecialchars($term['name']) ?>"
                          data-is-current="<?= $isCurrent ? '1' : '0' ?>">
                        <?= CSRF::field() ?>
                        <input type="hidden" name="term_id" value="<?= $term['id'] ?>">
                        <button type="submit"
                                class="sb-term-option <?= $isCurrent ? 'active' : '' ?>">
                            <?= htmlspecialchars($term['name']) ?>
                            <?php if (!empty($term['is_active'])): ?>
                            <span style="font-size:.65rem;background:rgba(16,185,129,.2);color:#10b981;padding:1px 6px;border-radius:999px;margin-left:auto">Aktif</span>
                            <?php elseif ($isCurrent): ?>
                            <span style="font-size:.65rem;background:rgba(245,158,11,.2);color:#f59e0b;padding:1px 6px;border-radius:999px;margin-left:auto">Görüntüleniyor</span>
                            <?php endif; ?>
                        </button>
                    </form>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Kullanıcı (tıklanınca açılan balon menü) -->
            <div class="sb-user-wrap" id="sbUserWrap">
                <div class="sb-user-popover" id="sbUserPopover" role="menu" aria-hidden="true">
                    <div class="sb-popover-head">
                        <div class="sb-popover-name"><?= htmlspecialchars($fullName) ?></div>
                        <div class="sb-popover-role"><?= htmlspecialchars($roleLabel) ?></div>
                    </div>
                    <a class="sb-popover-item" href="<?= $base ?>/panel/profil" role="menuitem">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.75"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span>Profilim</span>
                    </a>
                    <a class="sb-popover-item" href="<?= $base ?>/panel/bildirimler" role="menuitem">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.75"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <span>Bildirimler</span>
                        <?php if ($unreadNotif > 0): ?>
                            <span class="badge badge-red no-dot ml-auto notif-count"><?= min($unreadNotif, 99) ?></span>
                        <?php endif; ?>
                    </a>
                    <button type="button" class="sb-popover-item" role="menuitem"
                            onclick="document.getElementById('sbUserPopover').classList.remove('open');document.getElementById('feedbackModal').classList.add('open')">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.75"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        <span>Hata / Öneri Bildir</span>
                    </button>
                    <button type="button" class="sb-popover-item" data-pwa-install role="menuitem">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.75"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span>Uygulamayı İndir</span>
                    </button>
                    <div class="sb-popover-divider"></div>
                    <a class="sb-popover-item danger" href="<?= $base ?>/panel/cikis" role="menuitem">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.75"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span>Çıkış Yap</span>
                    </a>
                </div>

                <button type="button" class="sb-user sb-user-trigger" id="sbUserTrigger"
                        aria-expanded="false" aria-haspopup="menu" title="<?= htmlspecialchars($fullName) ?>">
                    <span class="sb-avatar-wrap">
                        <span class="sb-avatar" style="background:<?= $avatarColor ?>;overflow:hidden;padding:0">
                            <?php if ($userPhotoPath): ?>
                                <img src="<?= $base . '/' . htmlspecialchars($userPhotoPath) ?>" alt="" style="width:100%;height:100%;object-fit:cover">
                            <?php else: ?>
                                <?= htmlspecialchars($initials) ?>
                            <?php endif; ?>
                        </span>
                        <!-- Okunmamış bildirim sayısı: profil resminin üstünde baloncuk (0 iken gizli; panel.js 60 sn'de bir günceller) -->
                        <span class="sb-avatar-badge notif-count" aria-label="Okunmamış bildirim"<?= $unreadNotif > 0 ? '' : ' style="display:none"' ?>><?= $unreadNotif > 99 ? '99+' : ($unreadNotif > 0 ? $unreadNotif : '') ?></span>
                    </span>
                    <div class="sb-user-info">
                        <div class="sb-user-name"><?= htmlspecialchars($fullName) ?></div>
                        <div class="sb-user-role">
                            <?= htmlspecialchars($roleLabel) ?>
                            <?php if (defined('APP_VERSION')): ?>
                                <span style="opacity:.6;font-size:.7rem;margin-left:4px"><?= htmlspecialchars(APP_VERSION) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <svg class="sb-user-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="18 15 12 9 6 15"/>
                    </svg>
                </button>
            </div>
        </div>

    </aside>

    <!-- Sidebar overlay (mobil) -->
    <div class="sb-overlay" id="sbOverlay"></div>

    <!-- ── ANA İÇERİK ───────────────────────────────────────── -->
    <div class="panel-main">

        <?php if (Auth::isImpersonating()):
            $impReason = trim((string) ($_SESSION['impersonate_reason'] ?? ''));
        ?>
        <div role="alert" style="position:sticky;top:0;z-index:950;background:linear-gradient(90deg,#dc2626 0%,#ea580c 100%);color:#fff;padding:.55rem 1.25rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem 1rem;box-shadow:0 2px 10px rgba(220,38,38,.3);border-bottom:1px solid rgba(0,0,0,.15);font-size:.8125rem">
            <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;min-width:0">
                <span style="display:inline-flex;align-items:center;gap:.35rem;background:rgba(0,0,0,.22);padding:.2rem .55rem;border-radius:999px;font-weight:700;letter-spacing:.02em;white-space:nowrap">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    Kullanıcı Gözüyle Gör
                </span>
                <span>
                    Şu an <strong><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></strong>
                    (<span><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></span>) olarak görüntülüyorsunuz.
                    <?php if ($impReason !== ''): ?>
                        <span style="opacity:.9">· Sebep: <?= htmlspecialchars($impReason, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </span>
            </div>
            <form method="POST" action="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>/panel/impersonate/cikis" style="margin:0;flex-shrink:0">
                <?= CSRF::field() ?>
                <button type="submit" style="background:var(--card-bg);color:var(--t-red-fg);border:none;border-radius:6px;padding:.35rem .75rem;font-size:.75rem;font-weight:700;cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.18)">
                    Süper Admin'e Geri Dön
                </button>
            </form>
        </div>
        <?php endif; ?>

        <!-- TOPBAR -->
        <header class="topbar">
            <div class="tb-left">
            <!-- Hamburger -->
            <button class="topbar-hamburger" id="hamburgerBtn" aria-label="Menüyü aç/kapat">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round">
                    <line x1="3" y1="6"  x2="21" y2="6"/>
                    <line x1="3" y1="12" x2="21" y2="12"/>
                    <line x1="3" y1="18" x2="21" y2="18"/>
                </svg>
            </button>

            <!-- Sayfa Başlığı (v94): sayfanın kendi başlığı yerine bu kullanılır,
                 başlığın alt bilgisi (ör. «513 kayıt») yanına yazılır -->
            <div class="tb-heading">
                <span class="topbar-title" id="topbarTitle"><?= htmlspecialchars($pageTitle) ?></span>
                <span class="topbar-sub" id="topbarSub" hidden></span>
            </div>
            </div>

            <div class="tb-center">
                <?php if ($showQuickSearch): ?>
                <!-- Hızlı öğrenci arama (v22): "/" kısayolu, en az 2 harf, en fazla 8 öneri -->
                <div class="tb-search" id="tbSearch" data-endpoint="<?= $base ?>/panel/ogrenciler/hizli-ara"
                     data-list-url="<?= $quickStudentAccess ? $base . '/panel/ogrenciler' : '' ?>">
                    <button type="button" class="tb-btn tb-search-open" id="tbSearchOpen" aria-label="Öğrenci ara">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </button>
                    <div class="tb-search-box" role="combobox" aria-haspopup="listbox" aria-owns="tbSearchList" aria-expanded="false">
                        <svg class="tb-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="search" id="tbSearchInput" class="tb-search-input" placeholder="Öğrenci ara (ad, no, TC, tel)"
                               autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search"
                               aria-autocomplete="list" aria-controls="tbSearchList" aria-label="Öğrenci ara">
                        <kbd class="tb-search-kbd" aria-hidden="true">/</kbd>
                        <button type="button" class="tb-search-close" id="tbSearchClose" aria-label="Aramayı kapat">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        </button>
                        <div class="tb-search-results" id="tbSearchList" role="listbox" hidden></div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Sayfanın düğmeleri (v94): sayfa başlığının yanındaki düğmeler buraya taşınır -->
            <div class="topbar-actions" id="topbarPageActions"></div>
        </header>

        <!-- İÇERİK ALANI -->
        <main class="panel-content">

            <!-- Arşiv / Gelecek Dönem Uyarı Bandı -->
            <?php
            $termView = (!in_array($portal, ['ogrenci', 'veli'], true) && !in_array($role, ['ogrenci', 'veli'], true))
                ? TermController::viewStatus() : null;
            if ($termView):
                $viewTerm = TermController::activeTerm();
                $liveTerm = TermController::termById((int) TermController::realActiveTermId());
            ?>
            <div class="alert alert-warning mb-4" id="termBanner" style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
                <span>
                    <?php if ($termView === 'future'): ?>
                        Şu an <strong><?= htmlspecialchars($viewTerm['name'] ?? '') ?></strong> <strong>gelecek dönemini</strong> görüntülüyorsunuz.
                    <?php else: ?>
                        Şu an <strong><?= htmlspecialchars($viewTerm['name'] ?? '') ?></strong> <strong>arşiv dönemini</strong> görüntülüyorsunuz.
                    <?php endif; ?>
                    Yapacağınız yeni kayıtlar bu döneme işlenir.
                </span>
                <form method="POST" action="<?= $base ?>/panel/donem-degistir" style="margin:0;margin-left:auto">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="term_id" value="<?= (int) ($liveTerm['id'] ?? 0) ?>">
                    <button type="submit" class="btn btn-sm btn-secondary">Aktif Döneme Dön (<?= htmlspecialchars($liveTerm['name'] ?? '') ?>)</button>
                </form>
            </div>
            <?php endif; ?>

            <!-- Flash Mesaj -->
            <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : $flash['type'] ?> mb-4">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <?= htmlspecialchars($flash['message']) ?>
            </div>
            <?php endif; ?>

            <!-- Sayfa İçeriği -->
            <?php include $content_view; ?>

            <!-- v94: sayfanın tekrar eden başlığını üst bara taşır (içerik çizilir çizilmez) -->
            <script src="<?= $base ?>/assets/panel/js/page-heading.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/page-heading.js') ?>"></script>

        </main>

    </div><!-- /panel-main -->

</div><!-- /panel-wrapper -->

<!-- ── BOTTOM NAV (mobile) ────────────────────────────────────── -->
<nav class="bottom-nav bn-floating" aria-label="Mobil alt menü">
    <!-- Sol: Menü (3 çizgi) — sol sidebar'ı açar/kapatır -->
    <button type="button" class="bn-item bn-menu" id="bnMenuBtn"
            aria-label="Menüyü aç" aria-controls="sidebar" aria-expanded="false">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <line x1="4" y1="6"  x2="20" y2="6"/>
            <line x1="4" y1="12" x2="20" y2="12"/>
            <line x1="4" y1="18" x2="20" y2="18"/>
        </svg>
        <span>Menü</span>
    </button>
    <?php foreach (array_slice($bottomNav, 0, 5) as $bnItem):
        $bnUrl    = $base . $bnItem['url'];
        $bnTitle  = (string) ($bnItem['title'] ?? $bnItem['label']);
        $isExact  = ($bnItem['icon'] === 'dashboard') || !empty($bnItem['exact']);
        if ($isExact) {
            $isActive = ($currentPath === $bnUrl || $currentPath === $bnUrl . '/');
        } else {
            $isActive = ($currentPath === $bnUrl)
                     || ($bnItem['url'] !== '/panel' && str_starts_with($currentPath, $bnUrl . '/'));
        }
    ?>
    <a href="<?= htmlspecialchars($bnUrl) ?>"
       title="<?= htmlspecialchars($bnTitle) ?>"
       class="bn-item <?= $isActive ? 'active' : '' ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
        <?= nav_icon($bnItem['icon']) ?>
        <span><?= htmlspecialchars($bnItem['label']) ?></span>
        <?php if (!empty($bnItem['badge']) && $unreadNotif > 0): ?>
            <span class="bn-dot"></span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</nav>

<!-- ── GERİ BİLDİRİM MODAL ────────────────────────────────── -->
<div id="feedbackModal" class="modal-backdrop">
<div class="modal" style="max-width:520px">
    <div class="modal-header">
        <h3 class="modal-title">Geri Bildirim Gönder</h3>
        <button class="modal-close" onclick="document.getElementById('feedbackModal').classList.remove('open')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
        </button>
    </div>
    <form id="feedbackForm" data-buyuk-harf="hayir">
        <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
            <div>
                <label class="form-label">Tür</label>
                <select name="type" class="form-control" required>
                    <option value="bug">Hata Bildirimi</option>
                    <option value="suggestion">Görüş / Öneri</option>
                    <option value="request">İstek / Talep</option>
                </select>
            </div>
            <div>
                <label class="form-label">Mesajınız</label>
                <textarea name="message" class="form-control" rows="5" required
                          placeholder="Lütfen detaylı açıklayın..."></textarea>
            </div>
            <input type="hidden" name="page_url" id="feedbackPageUrl">
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="document.getElementById('feedbackModal').classList.remove('open')">İptal</button>
            <button type="submit" class="btn btn-primary" id="feedbackSubmitBtn">Gönder</button>
        </div>
    </form>
</div>
</div>
<script>
(function(){
    const modal = document.getElementById('feedbackModal');
    modal.addEventListener('click', function(e){ if(e.target===this) this.classList.remove('open'); });
    document.getElementById('feedbackForm').addEventListener('submit', function(e){
        e.preventDefault();
        document.getElementById('feedbackPageUrl').value = window.location.href;
        const btn = document.getElementById('feedbackSubmitBtn');
        btn.disabled = true; btn.textContent = 'Gönderiliyor...';
        const fd = new FormData(this);
        fd.append('_csrf_token', document.querySelector('meta[name="csrf-token"]').content);
        fetch('<?= $base ?>/panel/feedback', {method:'POST', body:fd, credentials:'same-origin'})
            .then(r => r.json())
            .then(data => {
                if(data.success){
                    modal.classList.remove('open');
                    this.reset();
                    const t = document.createElement('div');
                    t.className='toast toast-success';
                    t.innerHTML='Geri bildiriminiz iletildi. Teşekkürler!';
                    document.getElementById('toastContainer').appendChild(t);
                    setTimeout(()=>t.remove(),3500);
                } else { alert(data.error || 'Bir hata oluştu.'); }
            })
            .catch(()=>alert('Bağlantı hatası.'))
            .finally(()=>{ btn.disabled=false; btn.textContent='Gönder'; });
    });
})();
</script>

<!-- Toast container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Panel JS & PWA Kurulum -->
<script src="<?= $base ?>/assets/panel/js/tr-upper.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/tr-upper.js') ?>"></script>
<script src="<?= $base ?>/assets/panel/js/phone-input.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/phone-input.js') ?>"></script>
<script src="<?= $base ?>/assets/panel/js/school-picker.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/school-picker.js') ?>"></script>
<script src="<?= $base ?>/assets/panel/js/panel.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/panel.js') ?>"></script>
<script src="<?= $base ?>/assets/panel/js/auto-filter.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/auto-filter.js') ?>"></script>
<script src="<?= $base ?>/assets/panel/js/pwa-install.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/pwa-install.js') ?>"></script>
<script src="<?= $base ?>/assets/panel/js/push.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/push.js') ?>"></script>
<script>
/* ── Dönem dropdown dışına tıkla → kapat ─────────────────────────── */
document.addEventListener('click', function(e) {
    var dd = document.getElementById('termDropdown');
    if (dd && !e.target.closest('.sb-term-selector')) dd.classList.remove('open');
});

/* ── Dönem değiştirme uyarısı ────────────────────────────────────── */
document.querySelectorAll('.term-switch-form').forEach(function(form) {
    if (form.dataset.isCurrent === '1') return; // Zaten seçili, uyarı gerekmez
    form.addEventListener('submit', function(e) {
        var name = this.dataset.termName || 'Bu dönem';
        if (!confirm('"' + name + '" dönemine geçmek istediğinizden emin misiniz?\nSayfadaki veriler bu döneme göre güncellenecektir.')) {
            e.preventDefault();
        }
    });
});

/* ── Sidebar accordion toggle (v22: açılan bölüm hatırlanır) ───────── */
function btAccordion(titleEl, secId) {
    var isOpen = titleEl.classList.contains('open');

    // Tüm section'ları kapat
    document.querySelectorAll('.sb-section-title').forEach(function(t) {
        t.classList.remove('open');
        t.setAttribute('aria-expanded', 'false');
    });
    document.querySelectorAll('.sb-section-items').forEach(function(s) {
        s.classList.remove('open');
    });

    // Tıklanan kapalıysa aç, açıksa kapalı bırak
    if (!isOpen) {
        titleEl.classList.add('open');
        titleEl.setAttribute('aria-expanded', 'true');
        var sec = document.getElementById(secId);
        if (sec) sec.classList.add('open');
    }
    try { localStorage.setItem('bt_nav_open', isOpen ? '' : (titleEl.dataset.sectionKey || '')); } catch (e) {}
}
(function () {
    // Sayfanın bölümü açık gelir; değilse en son açılan bölüm geri açılır
    var titles = document.querySelectorAll('.sb-section-title');
    var hasActive = Array.prototype.some.call(titles, function (t) { return t.dataset.hasActive === '1'; });
    if (!hasActive) {
        var key = '';
        try { key = localStorage.getItem('bt_nav_open') || ''; } catch (e) {}
        Array.prototype.forEach.call(titles, function (t) {
            if (key !== '' && t.dataset.sectionKey === key) {
                t.classList.add('open');
                t.setAttribute('aria-expanded', 'true');
                var sec = document.getElementById(t.dataset.section);
                if (sec) sec.classList.add('open');
            }
        });
    }
    Array.prototype.forEach.call(titles, function (t) {
        t.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); t.click(); }
        });
    });
})();
</script>

<?php if (PinLock::overlayActive()): ?>
<!-- Masaüstü PIN kilidi (v20): 5 dk boşta kalınca panel kilitlenir -->
<div class="pin-overlay" id="pinOverlay" hidden role="dialog" aria-modal="true" aria-labelledby="pinOverlayTitle">
    <div class="pin-overlay-card">
        <div class="pin-overlay-icon" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </div>
        <h2 id="pinOverlayTitle">Panel Kilitli</h2>
        <p><?= (int) (PinLock::clientIdleSeconds() / 60) ?> dakika boşta kaldığınız için panel kilitlendi. Devam etmek için PIN'inizi girin.</p>
        <form id="pinOverlayForm" autocomplete="off" data-buyuk-harf="hayir">
            <input type="text" id="pinOverlayInput" class="pin-overlay-input" inputmode="numeric"
                   pattern="[0-9]{4,6}" minlength="4" maxlength="6" aria-label="PIN" autocomplete="off"
                   autocorrect="off" autocapitalize="off" spellcheck="false"
                   data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" required>
            <div class="pin-overlay-error" id="pinOverlayError" role="alert"></div>
            <button type="submit" class="btn btn-primary" style="width:100%">Kilidi Aç</button>
        </form>
        <div class="pin-overlay-links">
            <a href="<?= $base ?>/panel/kilit">PIN'imi unuttum</a>
            <a href="<?= $base ?>/panel/cikis">Çıkış yap</a>
        </div>
    </div>
</div>
<script src="<?= $base ?>/assets/panel/js/pin-lock.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/pin-lock.js') ?>"
        data-base="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>"
        data-idle="<?= (int) PinLock::clientIdleSeconds() ?>"
        data-locked="<?= PinLock::isLocked() ? '1' : '0' ?>"></script>
<?php endif; ?>

<?php
// v67 — Günlük yedek: 17:00'dan sonra masaüstünden giren ilk yetkiliye «yedeği indir» penceresi,
// ayrıca cron çalışmadıysa personel panel açılışında oto yedek arka planda başlatılır (oturumda 15 dk'da bir denetim).
$__dbbWin = null;
$__dbbFallback = false;
if (class_exists('DbBackup') && !Auth::isImpersonating() && !PinLock::isLocked() && DbBackup::windowRole()) {
    try {
        $__dbbPdo = Database::getInstance()->getConnection();
        $__dbbWin = DbBackup::windowFor($__dbbPdo, (string) $currentPath);
        $__dbbFallback = DbBackup::fallbackDue($__dbbPdo);
    } catch (\Throwable $e) {
        $__dbbWin = null;
        $__dbbFallback = false;
    }
}
if (is_array($__dbbWin)) {
    include __DIR__ . '/_backup_window.php';
}
if ($__dbbFallback): ?>
<script>
(function(){
    var fd = new FormData();
    fd.append('_csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    setTimeout(function(){
        fetch('<?= $base ?>/panel/yedek/oto', {method:'POST', body:fd, credentials:'same-origin', keepalive:true,
            headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}).catch(function(){});
    }, <?= is_array($__dbbWin) ? 20000 : 2500 ?>);
})();
</script>
<?php endif; ?>

<!-- Sayfa özel JS varsa -->
<?php if (!empty($extra_js)): echo $extra_js; endif; ?>

<?php
// Finans 5d — SMS hatırlatma yedek yolu: cron çalışmadıysa gönderim saatinden 1 saat sonra finans ekibinin
// panel ziyaretinde arka planda bir kez tetiklenir (oturumda 15 dakikada en çok bir denetim, taklit oturumunda yok).
$__finRemDue = false;
if (class_exists('FinanceReminders') && in_array($role, ['admin', 'yonetici', 'muhasebe', 'kurucu'], true)
    && !Auth::isImpersonating() && !PinLock::isLocked()) {
    try {
        $__finRemDue = FinanceReminders::fallbackDue(Database::getInstance()->getConnection());
    } catch (\Throwable $e) {
        $__finRemDue = false;
    }
}
if ($__finRemDue): ?>
<script>
(function(){
    var fd = new FormData();
    fd.append('_csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    setTimeout(function(){
        fetch('<?= $base ?>/panel/hatirlatma/yedek', {method:'POST', body:fd, credentials:'same-origin', keepalive:true,
            headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}).catch(function(){});
    }, 1500);
})();
</script>
<?php endif; ?>

<!-- PWA Service Worker -->
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('<?= $base ?>/sw.js', {scope: '<?= $base ?>/'}).catch(() => {});
    });
}
</script>

</body>
</html>
