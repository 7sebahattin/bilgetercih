<?php
/**
 * Veli — Çoklu Çocuk Seçici & Hızlı Alt-Sekme Çubuğu
 *
 * Beklenen değişkenler:
 *   array  $linkedChildren
 *   int    $activeChildId
 *   string $veliTab  ('dashboard'|'ozet'|'program'|'devamsizlik'|'sinavlar'|'rehberlik'|'finans')
 */

$base           = defined('APP_BASE') ? APP_BASE : '';
$linkedChildren = $linkedChildren ?? [];
$activeChildId  = (int) ($activeChildId ?? ($student['id'] ?? 0));
$veliTab        = $veliTab ?? 'ozet';

if (empty($linkedChildren)) {
    return;
}

if ($activeChildId <= 0) {
    $activeChildId = (int) $linkedChildren[0]['id'];
}

$activeChild = null;
foreach ($linkedChildren as $ch) {
    if ((int) $ch['id'] === $activeChildId) {
        $activeChild = $ch;
        break;
    }
}
if ($activeChild === null) {
    $activeChild   = $linkedChildren[0];
    $activeChildId = (int) $activeChild['id'];
}

$childPillUrl = static function (int $cid) use ($base, $veliTab): string {
    return match ($veliTab) {
        'program'     => $base . '/panel/veli/ogrenci/' . $cid . '/program',
        'devamsizlik' => $base . '/panel/veli/ogrenci/' . $cid . '/devamsizlik',
        'sinavlar'    => $base . '/panel/veli/ogrenci/' . $cid . '/sinavlar',
        'rehberlik'   => $base . '/panel/veli/ogrenci/' . $cid . '/rehberlik',
        'finans'      => $base . '/panel/veli/finans?cocuk=' . $cid,
        'dashboard'   => $base . '/panel/veli?cocuk=' . $cid,
        default       => $base . '/panel/veli/ogrenci/' . $cid,
    };
};

$subTabs = [
    ['key' => 'ozet',        'label' => 'Özet',          'url' => $base . '/panel/veli/ogrenci/' . $activeChildId],
    ['key' => 'program',     'label' => 'Ders Programı', 'url' => $base . '/panel/veli/ogrenci/' . $activeChildId . '/program'],
    ['key' => 'devamsizlik', 'label' => 'Devamsızlık',   'url' => $base . '/panel/veli/ogrenci/' . $activeChildId . '/devamsizlik'],
    ['key' => 'sinavlar',    'label' => 'Sınavlar',      'url' => $base . '/panel/veli/ogrenci/' . $activeChildId . '/sinavlar'],
    ['key' => 'rehberlik',   'label' => 'Rehberlik',     'url' => $base . '/panel/veli/ogrenci/' . $activeChildId . '/rehberlik'],
    ['key' => 'finans',      'label' => 'Ödemeler',      'url' => $base . '/panel/veli/finans?cocuk=' . $activeChildId],
];
?>

<?php if (!defined('BT_VELI_SWITCHER_STYLES')): define('BT_VELI_SWITCHER_STYLES', true); ?>
<style>
.veli-switcher-wrap {
    margin-bottom: 1.25rem;
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border, #e5e7eb);
    border-radius: var(--card-radius, 12px);
    padding: .75rem .875rem;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .05);
}
.veli-child-pills {
    display: flex;
    align-items: center;
    gap: .5rem;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    padding-bottom: .125rem;
}
.veli-child-pills::-webkit-scrollbar { display: none; }
.veli-child-pill {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: .55rem;
    padding: .45rem .75rem;
    border-radius: 9999px;
    border: 1px solid var(--border, #e5e7eb);
    background: var(--content-bg, #f8fafc);
    color: var(--text-primary, #111827);
    text-decoration: none;
    font-size: .8125rem;
    font-weight: 600;
    transition: background .15s ease, color .15s ease, border-color .15s ease, box-shadow .15s ease;
    white-space: nowrap;
}
.veli-child-pill:hover {
    text-decoration: none;
    border-color: var(--primary, #2563eb);
    background: #eff6ff;
}
.veli-child-pill.active {
    background: linear-gradient(135deg, #0f172a, #1d4ed8);
    border-color: #1d4ed8;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(29, 78, 216, .22);
}
.veli-pill-avatar {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: var(--primary, #2563eb);
    color: #fff;
    font-size: .7rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
}
.veli-child-pill.active .veli-pill-avatar {
    background: rgba(255, 255, 255, .2);
}
.veli-pill-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.veli-pill-meta {
    display: inline-flex;
    flex-direction: column;
    line-height: 1.15;
}
.veli-pill-class {
    font-size: .6875rem;
    font-weight: 500;
    opacity: .72;
}
.veli-pill-dots {
    display: inline-flex;
    align-items: center;
    gap: .25rem;
    margin-left: .125rem;
}
.veli-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
    flex-shrink: 0;
}
.veli-dot-red {
    background: #ef4444;
    box-shadow: 0 0 0 2px rgba(255, 255, 255, .85);
}
.veli-dot-amber {
    background: #f59e0b;
    box-shadow: 0 0 0 2px rgba(255, 255, 255, .85);
}
.veli-subtabs {
    display: flex;
    align-items: center;
    gap: .375rem;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    margin-top: .625rem;
    padding-top: .625rem;
    border-top: 1px solid var(--border, #e5e7eb);
}
.veli-subtabs::-webkit-scrollbar { display: none; }
.veli-subtab {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    padding: .4rem .75rem;
    border-radius: var(--r-md, 10px);
    font-size: .8125rem;
    font-weight: 600;
    color: var(--text-secondary, #374151);
    background: transparent;
    border: 1px solid transparent;
    text-decoration: none;
    white-space: nowrap;
    transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.veli-subtab:hover {
    text-decoration: none;
    background: var(--content-bg, #f1f5f9);
    color: var(--text-primary, #111827);
}
.veli-subtab.active {
    background: #eff6ff;
    color: var(--primary, #2563eb);
    border-color: #bfdbfe;
}
.veli-subtab-badge {
    font-size: .6875rem;
    font-weight: 700;
    padding: 0 .375rem;
    border-radius: 9999px;
    background: #fef2f2;
    color: #dc2626;
    line-height: 1.45;
}
</style>
<?php endif; ?>

<div class="veli-switcher-wrap" aria-label="Çocuk ve Alt Ekran Seçici">
    <div class="veli-child-pills" role="navigation" aria-label="Bağlı Çocuklar">
        <?php foreach ($linkedChildren as $child):
            $cid      = (int) $child['id'];
            $isActive = ($cid === $activeChildId);
            $cFirst   = (string) ($child['first_name'] ?? '');
            $cLast    = (string) ($child['last_name'] ?? '');
            $cName    = trim($cFirst . ' ' . $cLast) ?: (string) ($child['name'] ?? 'Öğrenci');
            $cInit    = mb_strtoupper(mb_substr($cFirst ?: $cName, 0, 1) . mb_substr($cLast, 0, 1));
            $cPhoto   = !empty($child['photo_path']) && file_exists(APP_ROOT . '/' . ltrim($child['photo_path'], '/'))
                ? $base . '/' . ltrim($child['photo_path'], '/')
                : null;

            $absCnt = (int) ($child['recent_absence_count'] ?? 0);
            $ovdCnt = (int) ($child['overdue_installment_count'] ?? 0);
            $asgCnt = (int) ($child['pending_assignment_count'] ?? 0);

            $redParts = [];
            if ($absCnt > 0) $redParts[] = "Son 7 gün {$absCnt} devamsızlık/geç";
            if ($ovdCnt > 0) $redParts[] = "{$ovdCnt} geciken taksit";
            $redTitle = implode(' · ', $redParts);
        ?>
        <a href="<?= htmlspecialchars($childPillUrl($cid)) ?>"
           class="veli-child-pill <?= $isActive ? 'active' : '' ?>"
           aria-current="<?= $isActive ? 'page' : 'false' ?>">
            <span class="veli-pill-avatar">
                <?php if ($cPhoto): ?>
                    <img src="<?= htmlspecialchars($cPhoto) ?>" alt="">
                <?php else: ?>
                    <?= htmlspecialchars($cInit) ?>
                <?php endif; ?>
            </span>
            <span class="veli-pill-meta">
                <span><?= htmlspecialchars($cName) ?></span>
                <?php if (!empty($child['class_name'])): ?>
                <span class="veli-pill-class"><?= htmlspecialchars($child['class_name']) ?></span>
                <?php endif; ?>
            </span>
            <?php if ($redTitle !== '' || $asgCnt > 0): ?>
            <span class="veli-pill-dots">
                <?php if ($redTitle !== ''): ?>
                <span class="veli-dot veli-dot-red" title="<?= htmlspecialchars($redTitle) ?>" aria-label="<?= htmlspecialchars($redTitle) ?>"></span>
                <?php endif; ?>
                <?php if ($asgCnt > 0): ?>
                <span class="veli-dot veli-dot-amber" title="<?= $asgCnt ?> bekleyen ödev" aria-label="<?= $asgCnt ?> bekleyen ödev"></span>
                <?php endif; ?>
            </span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>

    <div class="veli-subtabs" role="navigation" aria-label="Öğrenci Alt Sekmeleri">
        <?php
        $activeAbs = (int) ($activeChild['recent_absence_count'] ?? 0);
        $activeOvd = (int) ($activeChild['overdue_installment_count'] ?? 0);
        foreach ($subTabs as $st):
            $isSubActive = ($veliTab === $st['key']);
            $badgeCount  = 0;
            if ($st['key'] === 'devamsizlik') $badgeCount = $activeAbs;
            if ($st['key'] === 'finans')      $badgeCount = $activeOvd;
        ?>
        <a href="<?= htmlspecialchars($st['url']) ?>"
           class="veli-subtab <?= $isSubActive ? 'active' : '' ?>"
           aria-current="<?= $isSubActive ? 'page' : 'false' ?>">
            <span><?= htmlspecialchars($st['label']) ?></span>
            <?php if ($badgeCount > 0): ?>
            <span class="veli-subtab-badge"><?= $badgeCount ?></span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>
