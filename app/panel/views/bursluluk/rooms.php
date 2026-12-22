<?php
$base            = defined('APP_BASE') ? APP_BASE : '';
$isAdmin         = Auth::can('bursluluk_update');
$canDeleteRoom   = Auth::can('bursluluk_delete');
$tableReady      = !empty($tableReady);
$roomsReady      = !empty($roomsReady);
$settings        = $settings ?? [];
$seansList       = $seansList ?? [];
$selectedSeans   = (string) ($selectedSeans ?? '');
$rooms           = $rooms ?? [];
$roomStudents    = $roomStudents ?? [];
$classSummary    = $classSummary ?? [];
$sinifList       = $sinifList ?? ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'];
$totalCapacity   = (int) ($totalCapacity ?? 0);
$totalAssigned   = (int) ($totalAssigned ?? 0);
$totalUnassigned = (int) ($totalUnassigned ?? 0);
$isPublished     = (($settings['rooms_published'] ?? '0') === '1');
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <!-- Üst Yönetim & Duyuru Bandı -->
    <div class="burs-card" style="margin-bottom:18px;background:linear-gradient(135deg,#1A2B4C 0%,#2b4270 58%,#8B1538 100%);color:#fff;border:none">
        <div class="burs-card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <div style="font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#F4C430">
                    Bursluluk Sınav Salonları &amp; Otomatik Rastgele Dağıtım
                </div>
                <h2 style="margin:4px 0 6px;font-size:22px;font-weight:900;color:#fff">
                    Salon Tanımları, Sıra Dağıtımı ve Duyuru Kontrolü
                </h2>
                <div style="font-size:13px;opacity:.92;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <?php if ($isPublished): ?>
                        <span style="background:#16a34a;color:#fff;padding:4px 12px;border-radius:999px;font-size:11.5px;font-weight:800">
                            &#128226; SALONLAR YAYINDA (Öğrenciler /bursluluk ekranında görebiliyor)
                        </span>
                    <?php else: ?>
                        <span style="background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.35);color:#F4C430;padding:4px 12px;border-radius:999px;font-size:11.5px;font-weight:800">
                            &#128274; TASLAK MOD (Salonlar henüz öğrencilere duyurulmadı)
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($tableReady && Auth::can('bursluluk_update')): ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="<?= $base ?>/panel/bursluluk/karekod-giris<?= $selectedSeans !== '' ? '?seans=' . rawurlencode($selectedSeans) : '' ?>" class="burs-btn burs-btn-blue">
                    &#128247; Karekod Giriş
                </a>
                <?php if ($roomsReady): ?>
                <form method="POST" action="<?= $base ?>/panel/bursluluk/salonlar/yayinla" style="margin:0"
                      onsubmit="return confirm('<?= $isPublished ? 'Sınav salonu duyurusunu gizlemek (taslak moda almak) istiyor musunuz?' : 'Sınav salonlarını YAYINA ALMAK istiyor musunuz? Öğrenciler /bursluluk üzerinden Kat, Salon ve Sıra numaralarını görebilecek.' ?>')">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="publish" value="<?= $isPublished ? '0' : '1' ?>">
                    <input type="hidden" name="return_seans" value="<?= htmlspecialchars($selectedSeans) ?>">
                    <button type="submit" class="burs-btn <?= $isPublished ? 'burs-btn-orange' : 'burs-btn-green' ?>">
                        <?= $isPublished ? '&#128274; Salon Duyurusunu Gizle' : '&#128226; Sınav Salonlarını Duyur (Yayınla)' ?>
                    </button>
                </form>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$tableReady || !$roomsReady): ?>
        <div class="burs-card" style="border-left:5px solid #dc2626">
            <div class="burs-card-body">
                <h3 style="margin:0 0 8px;color:var(--t-red-fg)">&#9888; Sınav Salonu Altyapısı Henüz Kurulmamış</h3>
                <p style="margin:0 0 14px;color:var(--t-blue-fg)">
                    Sınav salonları ve otomatik sıra dağıtımı için Süper Admin Migrasyon Merkezi'nden
                    <?php if (!$tableReady): ?>
                        <strong>Kart 7 (Online Bursluluk Başvuru Sistemi)</strong> ve
                    <?php endif; ?>
                    <strong>Kart 8 (Bursluluk Sınav Salonları, Otomatik Dağıtım &amp; Tarih Ayarları)</strong> migrasyonunu tek tıkla çalıştırın.
                </p>
                <a href="<?= $base ?>/panel/super-admin/migrasyon" class="burs-btn burs-btn-blue">
                    &#128640; Migrasyon Merkezine Git (Kart 8)
                </a>
            </div>
        </div>
    <?php else: ?>

        <!-- Seans Seçici & Seans İstatistikleri -->
        <div class="burs-card" style="margin-bottom:18px">
            <div class="burs-card-body" style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap">
                <form method="GET" action="<?= $base ?>/panel/bursluluk/salonlar" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;flex:1;min-width:260px">
                    <label style="font-weight:800;color:var(--brand-navy-text);white-space:nowrap">&#128197; Çalışılan Seans:</label>
                    <select name="seans" onchange="this.form.submit()" style="padding:9px 12px;border-radius:10px;border:2px solid #1A2B4C;font-weight:700;color:var(--brand-navy-text);min-width:260px;flex:1;max-width:460px">
                        <?php if (empty($seansList)): ?>
                            <option value="">-- Önce Seans Tanımlayın --</option>
                        <?php else: ?>
                            <?php foreach ($seansList as $sn): ?>
                                <option value="<?= htmlspecialchars($sn) ?>" <?= ($selectedSeans === $sn) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sn) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </form>
                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <span style="background:var(--t-blue-bg);color:var(--t-blue-fg);padding:6px 12px;border-radius:10px;font-size:12.5px;font-weight:800">
                        Kapasite: <?= $totalCapacity ?> sıra
                    </span>
                    <span style="background:var(--t-green-bg);color:var(--t-green-fg);padding:6px 12px;border-radius:10px;font-size:12.5px;font-weight:800">
                        Yerleşen: <?= $totalAssigned ?>
                    </span>
                    <span style="background:<?= $totalUnassigned > 0 ? 'var(--t-red-bg)' : 'var(--surface-3)' ?>;color:<?= $totalUnassigned > 0 ? 'var(--t-red-fg)' : 'var(--text-secondary)' ?>;padding:6px 12px;border-radius:10px;font-size:12.5px;font-weight:800">
                        Salonsuz Bekleyen: <?= $totalUnassigned ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="burs-view-grid" style="margin-bottom:20px">
            <!-- SOL: OTOMATİK RASTGELE DAĞITIM MOTORU -->
            <div class="burs-card" style="border:2px solid #1A2B4C">
                <div class="burs-card-head" style="background:var(--surface-2)">
                    <h3>&#127922; Otomatik Rastgele Salon Dağıtımı</h3>
                </div>
                <div class="burs-card-body">
                    <?php if (!$isAdmin): ?>
                        <p style="color:#64748b;margin:0">Otomatik dağıtım yetkisi sadece idareci / admin rollerindedir.</p>
                    <?php elseif (empty($rooms)): ?>
                        <div style="padding:14px;background:var(--t-amber-bg);border:1px solid var(--t-amber-bd);border-radius:10px;color:var(--t-amber-fg);font-size:13px">
                            Otomatik dağıtım yapabilmek için önce sağdaki formdan en az 1 sınav salonu (Kat, Salon, Sıra Sayısı) ekleyin.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="<?= $base ?>/panel/bursluluk/salonlar/otomatik-dagit"
                              onsubmit="return confirm('Seçili sınıflardaki öğrenciler seçili salonlara RASTGELE dağıtılacak. Devam edilsin mi?')">
                            <?= CSRF::field() ?>
                            <input type="hidden" name="seans" value="<?= htmlspecialchars($selectedSeans) ?>">

                            <div class="burs-fg" style="margin-bottom:14px">
                                <label style="display:flex;justify-content:space-between;align-items:center">
                                    <span>1. Sınıf Seç (Dağıtılacak Öğrenci Grubu)</span>
                                    <span style="font-size:11px;font-weight:600;color:#64748b">Seçili sınıflar rastgele karıştırılır</span>
                                </label>
                                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;margin-top:6px">
                                    <?php foreach ($sinifList as $snf): ?>
                                        <?php
                                            $cs = $classSummary[$snf] ?? ['total' => 0, 'assigned' => 0, 'unassigned' => 0];
                                        ?>
                                        <label style="display:flex;align-items:center;gap:8px;padding:9px 10px;border:1.5px solid <?= $cs['unassigned'] > 0 ? 'var(--brand-burgundy)' : 'var(--border)' ?>;border-radius:10px;background:<?= $cs['unassigned'] > 0 ? 'var(--t-red-bg)' : 'var(--surface-2)' ?>;cursor:pointer;font-size:12.5px">
                                            <input type="checkbox" name="sinifler[]" value="<?= htmlspecialchars($snf) ?>"
                                                   <?= $cs['unassigned'] > 0 ? 'checked' : '' ?> style="width:16px;height:16px">
                                            <div>
                                                <div style="font-weight:800;color:var(--t-blue-fg)"><?= htmlspecialchars($snf) ?></div>
                                                <div style="font-size:11px;color:var(--t-blue-fg)">
                                                    Toplam: <?= (int) $cs['total'] ?> &bull; Bekleyen: <strong style="color:<?= $cs['unassigned'] > 0 ? 'var(--t-red-fg)' : 'var(--t-green-fg)' ?>"><?= (int) $cs['unassigned'] ?></strong>
                                                </div>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="burs-fg" style="margin-bottom:14px">
                                <label>2. Hangi Salonlara Dağıtılsın?</label>
                                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;margin-top:6px">
                                    <?php foreach ($rooms as $rm): ?>
                                        <?php
                                            if ((int) $rm['is_active'] !== 1) continue;
                                            $rid  = (int) $rm['id'];
                                            $used = count($roomStudents[$rid] ?? []);
                                            $cap  = (int) $rm['capacity'];
                                            $free = max(0, $cap - $used);
                                        ?>
                                        <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1.5px solid var(--border);border-radius:10px;background:var(--card-bg);cursor:pointer;font-size:12px">
                                            <input type="checkbox" name="room_ids[]" value="<?= $rid ?>" checked style="width:16px;height:16px">
                                            <div>
                                                <div style="font-weight:800;color:var(--brand-navy-text)"><?= htmlspecialchars((string) $rm['floor']) ?> — <?= htmlspecialchars((string) $rm['name']) ?></div>
                                                <div style="font-size:11px;color:#64748b">Boş: <strong><?= $free ?></strong> / <?= $cap ?> sıra</div>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="burs-fg" style="margin-bottom:16px">
                                <label>3. Dağıtım Modu</label>
                                <select name="mode">
                                    <option value="only_unassigned">Mevcut atamaları koru — yalnızca salonsuz bekleyenleri dağıt</option>
                                    <option value="reset_scope">Seçili sınıfların mevcut atamalarını sıfırla ve baştan rastgele dağıt</option>
                                </select>
                            </div>

                            <div style="display:flex;gap:10px;flex-wrap:wrap">
                                <button type="submit" class="burs-btn burs-btn-green" style="flex:1;padding:12px;font-size:14px">
                                    &#127922; Otomatik Dağıt
                                </button>
                            </div>
                        </form>

                        <?php if ($totalAssigned > 0): ?>
                        <form method="POST" action="<?= $base ?>/panel/bursluluk/salonlar/temizle" style="margin-top:10px"
                              onsubmit="return confirm('Bu seanstaki TÜM salon/sıra atamaları sıfırlanacak. Emin misiniz?')">
                            <?= CSRF::field() ?>
                            <input type="hidden" name="seans" value="<?= htmlspecialchars($selectedSeans) ?>">
                            <button type="submit" class="burs-btn burs-btn-outline burs-btn-sm" style="width:100%;color:var(--t-red-fg);border-color:var(--t-red-bd)">
                                &#128465; Bu Seanstaki Tüm Atamaları Sıfırla
                            </button>
                        </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- SAĞ: YENİ SALON EKLEME FORMU -->
            <?php if ($isAdmin): ?>
            <div class="burs-card">
                <div class="burs-card-head">
                    <h3>&#10133; Yeni Sınav Salonu Ekle</h3>
                </div>
                <div class="burs-card-body">
                    <form method="POST" action="<?= $base ?>/panel/bursluluk/salonlar/ekle">
                        <?= CSRF::field() ?>
                        <input type="hidden" name="return_seans" value="<?= htmlspecialchars($selectedSeans) ?>">
                        <div class="burs-form-grid" style="margin-bottom:12px">
                            <div class="burs-fg">
                                <label>Kat <span style="color:#dc2626">*</span></label>
                                <input type="text" name="floor" required maxlength="60" placeholder="Örn: 1. Kat, Zemin Kat">
                            </div>
                            <div class="burs-fg">
                                <label>Salon Adı / No <span style="color:#dc2626">*</span></label>
                                <input type="text" name="name" required maxlength="100" placeholder="Örn: Salon 1 (101)">
                            </div>
                        </div>
                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg">
                                <label>Salon Sıra Sayısı (Kapasite) <span style="color:#dc2626">*</span></label>
                                <input type="number" name="capacity" required min="1" max="500" value="20">
                            </div>
                            <div class="burs-fg">
                                <label>Not (İsteğe Bağlı)</label>
                                <input type="text" name="notes" maxlength="255" placeholder="Örn: 8. Sınıflar için uygun">
                            </div>
                        </div>
                        <button type="submit" class="burs-btn burs-btn-blue" style="width:100%">
                            &#127979; Sınav Salonunu Kaydet
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- SALON KARTLARI VE YERLEŞİM LİSTELERİ -->
        <div class="burs-card">
            <div class="burs-card-head">
                <h3>&#127979; Tanımlı Sınav Salonları (<?= count($rooms) ?> salon) — <span style="color:var(--brand-burgundy-text)"><?= htmlspecialchars($selectedSeans ?: 'Seans Seçilmedi') ?></span></h3>
            </div>
            <div class="burs-card-body">
                <?php if (empty($rooms)): ?>
                    <div style="text-align:center;padding:30px;color:#64748b">
                        Henüz sınav salonu tanımlanmamış. Yukarıdaki formdan Kat, Salon ve Sıra Sayısı bilgilerini girerek başlayın.
                    </div>
                <?php else: ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%, 320px),1fr));gap:16px">
                        <?php foreach ($rooms as $rm): ?>
                            <?php
                                $rid    = (int) $rm['id'];
                                $cap    = (int) $rm['capacity'];
                                $stList = $roomStudents[$rid] ?? [];
                                $used   = count($stList);
                                $pct    = $cap > 0 ? min(100, (int) round(($used / $cap) * 100)) : 0;
                                $byCls  = [];
                                foreach ($stList as $sItem) {
                                    $c = (string) $sItem['sinif'];
                                    $byCls[$c] = ($byCls[$c] ?? 0) + 1;
                                }
                            ?>
                            <div style="border:1.5px solid <?= (int) $rm['is_active'] === 1 ? 'var(--border)' : 'var(--surface-3)' ?>;border-radius:14px;padding:16px;background:<?= (int) $rm['is_active'] === 1 ? 'var(--card-bg)' : 'var(--surface-2)' ?>;opacity:<?= (int) $rm['is_active'] === 1 ? '1' : '.65' ?>">
                                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px">
                                    <div>
                                        <span style="background:var(--t-blue-bg);color:var(--t-blue-fg);padding:2px 8px;border-radius:6px;font-size:11px;font-weight:800">
                                            <?= htmlspecialchars((string) $rm['floor']) ?>
                                        </span>
                                        <h4 style="margin:5px 0 2px;font-size:16px;font-weight:900;color:var(--t-blue-fg)">
                                            <?= htmlspecialchars((string) $rm['name']) ?>
                                        </h4>
                                        <?php if (!empty($rm['notes'])): ?>
                                            <div style="font-size:11.5px;color:#64748b"><?= htmlspecialchars((string) $rm['notes']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div style="text-align:right">
                                        <div style="font-size:18px;font-weight:900;color:<?= $used >= $cap ? 'var(--t-red-fg)' : 'var(--brand-navy-text)' ?>">
                                            <?= $used ?> / <?= $cap ?>
                                        </div>
                                        <div style="font-size:11px;color:#64748b">Sıra Doluluk</div>
                                    </div>
                                </div>

                                <!-- Doluluk Çubuğu -->
                                <div style="height:8px;background:var(--t-blue-bg);border-radius:999px;overflow:hidden;margin-bottom:10px">
                                    <div style="height:100%;width:<?= $pct ?>%;background:<?= $pct >= 100 ? '#dc2626' : ($pct >= 75 ? '#f59e0b' : '#16a34a') ?>;transition:width .3s"></div>
                                </div>

                                <!-- Sınıf Dağılımı Rozetleri -->
                                <?php if (!empty($byCls)): ?>
                                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
                                        <?php foreach ($byCls as $cName => $cCnt): ?>
                                            <span style="background:var(--surface-3);color:var(--t-blue-fg);padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700">
                                                <?= htmlspecialchars($cName) ?>: <?= (int) $cCnt ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Aksiyonlar -->
                                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">
                                    <a href="<?= $base ?>/panel/bursluluk/salonlar/<?= $rid ?>/yazdir?seans=<?= urlencode($selectedSeans) ?>" target="_blank" class="burs-btn burs-btn-blue btn-xs">
                                        &#128424; Kapı / Yoklama Listesi
                                    </a>
                                    <?php if ($isAdmin && $used > 0): ?>
                                        <form method="POST" action="<?= $base ?>/panel/bursluluk/salonlar/temizle" style="margin:0"
                                              onsubmit="return confirm('Bu salondaki öğrenci atamalarını temizlemek istiyor musunuz?')">
                                            <?= CSRF::field() ?>
                                            <input type="hidden" name="seans" value="<?= htmlspecialchars($selectedSeans) ?>">
                                            <input type="hidden" name="room_id" value="<?= $rid ?>">
                                            <button type="submit" class="burs-btn burs-btn-outline btn-xs">Boşalt</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($isAdmin): ?>
                                        <button type="button" onclick="btbToggleRoomEdit(<?= $rid ?>)" class="burs-btn burs-btn-orange btn-xs">Düzenle</button>
                                    <?php endif; ?>
                                    <?php if ($canDeleteRoom): ?>
                                        <form method="POST" action="<?= $base ?>/panel/bursluluk/salonlar/<?= $rid ?>/sil" style="margin:0"
                                              onsubmit="return confirm('Bu salonu Çöp Kutusu\'na taşımak istediğinize emin misiniz? (Sınava giriş yapmış öğrenci varsa silinmez; diğer atamalar sıfırlanır.)')">
                                            <?= CSRF::field() ?>
                                            <input type="hidden" name="return_seans" value="<?= htmlspecialchars($selectedSeans) ?>">
                                            <button type="submit" class="burs-btn burs-btn-red btn-xs">&#128465;</button>
                                        </form>
                                    <?php endif; ?>
                                </div>

                                <!-- Salon Düzenleme Formu (Gizli) -->
                                <?php if ($isAdmin): ?>
                                <form id="roomEditForm_<?= $rid ?>" method="POST" action="<?= $base ?>/panel/bursluluk/salonlar/<?= $rid ?>/guncelle"
                                      style="display:none;background:var(--surface-2);padding:10px;border-radius:10px;border:1px solid var(--border);margin-bottom:10px">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="return_seans" value="<?= htmlspecialchars($selectedSeans) ?>">
                                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px">
                                        <input type="text" name="floor" value="<?= htmlspecialchars((string) $rm['floor']) ?>" required placeholder="Kat" style="padding:6px 8px;border:1px solid var(--border);border-radius:6px;font-size:12px">
                                        <input type="text" name="name" value="<?= htmlspecialchars((string) $rm['name']) ?>" required placeholder="Salon" style="padding:6px 8px;border:1px solid var(--border);border-radius:6px;font-size:12px">
                                    </div>
                                    <div style="display:grid;grid-template-columns:90px 1fr;gap:8px;margin-bottom:8px">
                                        <input type="number" name="capacity" value="<?= $cap ?>" min="1" max="500" required style="padding:6px 8px;border:1px solid var(--border);border-radius:6px;font-size:12px">
                                        <input type="text" name="notes" value="<?= htmlspecialchars((string) ($rm['notes'] ?? '')) ?>" placeholder="Not" style="padding:6px 8px;border:1px solid var(--border);border-radius:6px;font-size:12px">
                                    </div>
                                    <div style="display:flex;justify-content:space-between;align-items:center">
                                        <label style="font-size:12px;display:flex;align-items:center;gap:5px">
                                            <input type="checkbox" name="is_active" value="1" <?= (int) $rm['is_active'] === 1 ? 'checked' : '' ?>> Aktif
                                        </label>
                                        <button type="submit" class="burs-btn burs-btn-green btn-xs">Kaydet</button>
                                    </div>
                                </form>
                                <?php endif; ?>

                                <!-- Öğrenci Sıra Listesi (Açılır) -->
                                <?php if (!empty($stList)): ?>
                                    <details>
                                        <summary style="cursor:pointer;font-size:12px;font-weight:700;color:var(--brand-navy-text)">
                                            &#128101; Yerleştirilen Öğrencileri Gör (<?= $used ?>)
                                        </summary>
                                        <div style="max-height:220px;overflow:auto;margin-top:8px;border-top:1px solid var(--border);padding-top:6px">
                                            <?php foreach ($stList as $st): ?>
                                                <div style="display:flex;justify-content:space-between;gap:8px;padding:4px 0;border-bottom:1px dashed var(--border);font-size:12px">
                                                    <span>
                                                        <strong style="color:var(--brand-burgundy-text)">#<?= (int) $st['seat_no'] ?></strong>
                                                        <?= htmlspecialchars((string) $st['ad_soyad']) ?>
                                                    </span>
                                                    <span style="color:#64748b;font-weight:700"><?= htmlspecialchars((string) $st['sinif']) ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?>
</div>

<script>
function btbToggleRoomEdit(id) {
    var el = document.getElementById('roomEditForm_' + id);
    if (!el) return;
    el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
}
</script>
