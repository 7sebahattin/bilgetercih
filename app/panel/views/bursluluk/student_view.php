<?php
$base     = defined('APP_BASE') ? APP_BASE : '';
$logoUrl  = $base . '/assets/bursluluk/bilge.png';
$money    = [BurslulukController::class, 'money'];
$canMod     = !empty($can_modify);
$isAdmin    = !empty($is_burs_admin);
$canConvert = !empty($can_convert);
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <!-- Profil Banner -->
    <div class="burs-profile-banner">
        <div style="display:flex;align-items:center;gap:18px;flex:1;min-width:240px">
            <div style="background:#fff;padding:6px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Bilge Tercih" style="width:66px;height:auto;display:block">
            </div>
            <div style="flex:1;min-width:0">
                <p style="font-size:11px;opacity:.7;font-weight:700;text-transform:uppercase;letter-spacing:1px;margin-bottom:4px">
                    Bursluluk Öğrenci Profili
                </p>
                <h2 style="font-size:26px;font-weight:900;margin:0;line-height:1.15;color:#FFC107">
                    <?= htmlspecialchars($s['ad_soyad']) ?>
                </h2>
                <div style="display:flex;gap:8px;margin-top:10px;align-items:center;flex-wrap:wrap">
                    <span style="background:rgba(255,255,255,.15);padding:4px 12px;border-radius:20px;font-size:12px;font-weight:700">
                        <?= htmlspecialchars($s['sinif']) ?>
                    </span>
                    <span style="background:#fff;color:var(--b-dark);padding:4px 12px;border-radius:20px;font-size:13px;font-weight:900">
                        Sıralama #<?= (int) $s['sira'] ?>
                    </span>
                    <?php if (!empty($s['telefon'])): ?>
                        <span style="background:rgba(255,255,255,.12);padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600">
                            &#128222; <?= htmlspecialchars($s['telefon']) ?>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($s['kayit_durumu']) && (int) $s['kayit_durumu'] === 1): ?>
                        <span style="background:#1B5E20;color:#fff;padding:4px 14px;border-radius:20px;font-size:13px;font-weight:900">
                            &#9989; KAYITLI (<?= htmlspecialchars((string) $s['kayit_turu']) ?>)
                        </span>
                    <?php elseif (!empty($s['talep_turu'])): ?>
                        <span style="background:#E65100;color:#fff;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:700">
                            <?= htmlspecialchars((string) $s['talep_turu']) ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($canConvert): ?>
                <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>/kesin-kayit" class="burs-btn burs-btn-green burs-btn-sm">&#127891; Kesin Kayda Aktar</a>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>/duzenle" class="burs-btn burs-btn-orange burs-btn-sm">&#9998; Admin Düzenle</a>
            <?php endif; ?>
            <a href="<?= $base ?>/panel/bursluluk/ara?sinif=<?= urlencode($s['sinif']) ?>" class="burs-btn burs-btn-blue burs-btn-sm">&#8592; Aramaya Dön</a>
        </div>
    </div>

    <?php if (!empty($matchedApp)): ?>
    <?php
        $mDigits = preg_replace('/\D+/', '', (string) ($matchedApp['veli_telefon'] ?? ''));
        if (str_starts_with($mDigits, '0')) {
            $mWa = '9' . $mDigits;
        } elseif (strlen($mDigits) === 10) {
            $mWa = '90' . $mDigits;
        } else {
            $mWa = $mDigits;
        }
    ?>
    <div class="burs-card no-print" style="margin-bottom:18px;border-left:5px solid #6d28d9;background:#faf5ff">
        <div class="burs-card-body" style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:14px 18px">
            <div style="display:flex;flex-direction:column;gap:4px">
                <div style="font-size:12px;font-weight:800;color:#6d28d9;text-transform:uppercase;letter-spacing:.5px">
                    &#128221; Eşleşen Online Başvuru (<?= htmlspecialchars((string) $matchedApp['application_no']) ?>)
                </div>
                <div style="font-size:14px;color:#1e293b;display:flex;gap:14px;flex-wrap:wrap">
                    <span><strong>Veli:</strong> <?= htmlspecialchars((string) $matchedApp['veli_ad_soyad']) ?></span>
                    <span><strong>Veli Tel:</strong> <?= htmlspecialchars((string) $matchedApp['veli_telefon']) ?></span>
                    <?php if (!empty($matchedApp['okul_adi'])): ?>
                        <span><strong>Okul:</strong> <?= htmlspecialchars((string) $matchedApp['okul_adi']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($matchedApp['seans'])): ?>
                        <span><strong>Oturum:</strong> <?= htmlspecialchars((string) $matchedApp['seans']) ?></span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($matchedApp['notlar'])): ?>
                    <div style="font-size:12.5px;color:#475569">
                        <strong>Başvuru Notu:</strong> <?= htmlspecialchars((string) $matchedApp['notlar']) ?>
                    </div>
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php if ($mDigits !== ''): ?>
                    <a href="tel:<?= htmlspecialchars($mDigits) ?>" class="burs-btn burs-btn-blue burs-btn-sm">&#128222; Veliyi Ara</a>
                    <a href="https://wa.me/<?= htmlspecialchars($mWa) ?>" target="_blank" rel="noopener" class="burs-btn burs-btn-green burs-btn-sm">&#128172; WhatsApp</a>
                <?php endif; ?>
                <a href="<?= $base ?>/panel/bursluluk/basvurular?q=<?= urlencode((string) $matchedApp['application_no']) ?>" class="burs-btn burs-btn-outline burs-btn-sm">Başvuruya Git</a>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="burs-view-grid">
        <!-- SOL KOLON -->
        <div>
            <!-- Sınav Sonuçları -->
            <div class="burs-card" id="burs-exam-card">
                <div class="burs-card-head">
                    <h3>Sınav Sonuçları</h3>
                    <button type="button" onclick="bursPrintExamResult()" class="burs-btn burs-btn-blue burs-btn-sm no-print">
                        &#128424; Sonuç Belgesi Yazdır
                    </button>
                </div>
                <div class="burs-card-body" id="burs-exam-body">
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:16px">
                        <div class="burs-stat-box" style="background:var(--b-light);color:var(--b-dark)">
                            <div class="n"><?= (int) ($s['toplam_dogru'] ?? 0) ?></div>
                            <div class="l">DOĞRU</div>
                        </div>
                        <div class="burs-stat-box" style="background:#FFEBEE;color:var(--b-red)">
                            <div class="n"><?= (int) ($s['toplam_yanlis'] ?? 0) ?></div>
                            <div class="l">YANLIŞ</div>
                        </div>
                        <div class="burs-stat-box" style="background:#E8F5E9;color:var(--b-green)">
                            <div class="n"><?= number_format((float) ($s['toplam_net'] ?? 0), 2) ?></div>
                            <div class="l">NET</div>
                        </div>
                    </div>

                    <?php if (!empty($dersler)): ?>
                    <div class="burs-tbl-wrap">
                        <table class="burs-table">
                            <thead>
                                <tr>
                                    <th>Ders</th>
                                    <th style="color:var(--b-green)">D</th>
                                    <th style="color:var(--b-red)">Y</th>
                                    <th style="color:var(--b-blue)">Net</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dersler as $ders => $dv): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $ders) ?></strong></td>
                                    <td style="color:var(--b-green);font-weight:700"><?= (int) ($dv['dogru'] ?? 0) ?></td>
                                    <td style="color:var(--b-red);font-weight:700"><?= (int) ($dv['yanlis'] ?? 0) ?></td>
                                    <td style="color:var(--b-blue);font-weight:700"><?= number_format((float) ($dv['net'] ?? 0), 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Burs & Ücret & Not Düzenleme -->
            <?php if ($canMod): ?>
            <div class="burs-card no-print" style="background:#F8FAFC">
                <div class="burs-card-head">
                    <div>
                        <h3>Burs &amp; Ücret &amp; Not Düzenlemesi</h3>
                        <div style="font-size:12px;color:#64748b;margin-top:3px">
                            Bu alana anlaşılan fiyat ve görüşme notu girişi yapabilirsiniz.
                        </div>
                    </div>
                </div>
                <div class="burs-card-body">
                    <form method="POST" action="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>">
                        <?= CSRF::field() ?>
                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg">
                                <label>KIŞ Ücreti (TL)</label>
                                <input type="text" name="kis_ucreti" value="<?= number_format((float) $s['kis_ucreti'], 0, '', '.') ?>" id="burs_kis" onkeyup="bursFormatMoney(this); bursCalc()">
                            </div>
                            <div class="burs-fg">
                                <label>BURS % Oranı</label>
                                <input type="number" name="burs_orani" value="<?= (float) $s['burs_orani'] ?>" min="0" max="100" id="burs_burs" oninput="bursCalc()">
                            </div>
                            <div class="burs-fg">
                                <label>YAZ Ücreti (TL)</label>
                                <input type="text" name="yaz_ucreti" value="<?= number_format((float) $s['yaz_ucreti'], 0, '', '.') ?>" id="burs_yaz" onkeyup="bursFormatMoney(this); bursCalc()">
                            </div>
                            <div class="burs-fg">
                                <label>YAYIN Ücreti (TL)</label>
                                <input type="text" name="yayin_ucreti" value="<?= number_format((float) $s['yayin_ucreti'], 0, '', '.') ?>" id="burs_yayin" onkeyup="bursFormatMoney(this); bursCalc()">
                            </div>
                        </div>

                        <div class="burs-fg" style="margin-bottom:14px">
                            <label style="color:var(--b-orange)">&#9733; Öğrenci Talebi (Seçiniz)</label>
                            <select name="talep_turu" style="border:2px solid var(--b-orange);color:var(--b-orange)">
                                <option value="">-- Seçim Yapılmadı --</option>
                                <?php foreach ($talepSecenekleri as $opt): ?>
                                    <option value="<?= htmlspecialchars($opt) ?>" <?= ($s['talep_turu'] ?? '') === $opt ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="burs-fg" style="margin-bottom:16px">
                            <label style="color:var(--b-dark)">&#9997; Görüşme Notu</label>
                            <textarea name="new_note" rows="2" placeholder="Örn: Veli görüşmeye tekrar gelecek..."></textarea>
                        </div>

                        <div style="display:flex;gap:10px;flex-wrap:wrap">
                            <button type="submit" name="action" value="save" class="burs-btn burs-btn-dark" style="flex:1;padding:13px;min-width:140px">
                                Düzenlemeyi Kaydet
                            </button>
                            <button type="submit" name="action" value="seen" class="burs-btn burs-btn-orange" style="flex:1;padding:13px;min-width:140px">
                                &#128172; Sadece Görüşüldü
                            </button>
                            <?php if (!empty($s['kayit_durumu']) && (int) $s['kayit_durumu'] === 1): ?>
                                <button type="submit" name="action" value="unregister" class="burs-btn burs-btn-red" style="flex:1;padding:13px;min-width:140px"
                                        onclick="return confirm('Öğrenci kaydını iptal etmek istediğinize emin misiniz?');">
                                    &#10060; Kaydı İptal Et
                                </button>
                            <?php else: ?>
                                <button type="button" onclick="bursOpenRegisterModal()" class="burs-btn burs-btn-green" style="flex:1;padding:13px;min-width:140px">
                                    &#9989; Kayıt Oldu
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- SAĞ KOLON (ÖZET & GEÇMİŞ) -->
        <div class="burs-sticky">
            <div class="burs-card">
                <div style="background:linear-gradient(135deg,var(--b-blue),var(--b-dark));padding:18px;text-align:center;color:#fff">
                    <div style="font-size:11px;font-weight:700;opacity:.8">BURS ORANI</div>
                    <div style="font-size:38px;font-weight:900;margin:2px 0" id="lbl_burs">%<?= (int) $s['burs_orani'] ?></div>
                    <div style="font-size:12px;font-weight:600;background:rgba(255,255,255,.2);display:inline-block;padding:3px 10px;border-radius:12px">
                        Net: <?= number_format((float) $s['toplam_net'], 2) ?>
                    </div>
                </div>
                <div style="padding:16px">
                    <div class="burs-calc-row"><span>KIŞ Ücreti</span> <strong id="lbl_kis"><?= $money($s['kis_ucreti']) ?></strong></div>
                    <div class="burs-calc-row"><span>Burs İndirimi</span> <strong style="color:var(--b-red)" id="lbl_ind">-<?= $money((float) $s['kis_ucreti'] * (float) $s['burs_orani'] / 100) ?></strong></div>
                    <div class="burs-calc-row highlight blue"><span>KIŞ İndirimli</span> <strong id="lbl_uk"><?= $money($s['ucret_kis']) ?></strong></div>
                    <div class="burs-calc-row" style="margin-top:8px"><span>YAZ Ücreti</span> <strong id="lbl_yaz">+<?= $money($s['yaz_ucreti']) ?></strong></div>
                    <div class="burs-calc-row"><span>YAYIN Ücreti</span> <strong id="lbl_yayin">+<?= $money($s['yayin_ucreti']) ?></strong></div>
                    <hr style="margin:10px 0;border:0;border-top:1px solid #e2e8f0">
                    <div class="burs-calc-row highlight orange"><span>KIŞ + YAYIN</span> <strong id="lbl_uyh"><?= $money($s['ucret_yaz_haric']) ?></strong></div>
                    <div class="burs-calc-row highlight green">
                        <span>GENEL TOPLAM</span>
                        <div style="text-align:right">
                            <div style="text-decoration:line-through;color:#64748b;font-size:11px" id="lbl_raw">
                                <?= $money($rawTotal) ?>
                            </div>
                            <strong id="lbl_uh"><?= $money($s['ucret_hepsi']) ?></strong>
                        </div>
                    </div>
                    <?php if (!empty($s['teklif'])): ?>
                        <div style="margin-top:10px;background:#FFF3E0;padding:10px 12px;border-radius:9px;font-size:12px;font-weight:600;color:var(--b-orange)">
                            &#128204; Teklif: <?= htmlspecialchars((string) $s['teklif']) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($s['detay'])): ?>
                        <div style="margin-top:8px;background:#F1F5F9;padding:10px 12px;border-radius:9px;font-size:12px;color:#334155">
                            <?= nl2br(htmlspecialchars((string) $s['detay'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Görüşme Notları -->
            <div class="burs-card">
                <div class="burs-card-head" style="background:#FFF8E1;padding:11px 16px">
                    <h3 style="color:#F57F17;font-size:14px">&#128172; Görüşme Notları</h3>
                </div>
                <?php if (empty($notlarListesi)): ?>
                    <div style="padding:15px;text-align:center;color:#94a3b8;font-size:12px">Henüz not yok.</div>
                <?php else: ?>
                    <div class="burs-history-list">
                        <?php foreach ($notlarListesi as $int): ?>
                            <div class="burs-history-item">
                                <div class="burs-h-meta">
                                    <span style="color:#F57F17"><?= date('d.m H:i', strtotime($int['created_at'])) ?></span>
                                    <strong><?= htmlspecialchars((string) $int['teacher_name']) ?></strong>
                                </div>
                                <div class="burs-h-note"><?= htmlspecialchars((string) $int['note']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- İşlem Geçmişi -->
            <div class="burs-card">
                <div class="burs-card-head" style="background:#F1F8E9;padding:11px 16px">
                    <h3 style="color:#33691E;font-size:14px">&#9889; İşlem Geçmişi</h3>
                </div>
                <?php if (empty($islemLoglari)): ?>
                    <div style="padding:15px;text-align:center;color:#94a3b8;font-size:12px">Henüz işlem yok.</div>
                <?php else: ?>
                    <div class="burs-history-list">
                        <?php foreach ($islemLoglari as $int): ?>
                            <div class="burs-history-item" style="border-left:3px solid #33691E;background:#FAFAFA">
                                <div class="burs-h-meta">
                                    <span><?= date('d.m H:i', strtotime($int['created_at'])) ?></span>
                                    <span style="font-size:10px;opacity:.75"><?= htmlspecialchars((string) $int['teacher_name']) ?></span>
                                </div>
                                <div class="burs-h-note" style="font-size:11.5px;color:#475569">
                                    <?php
                                    $noteTxt = (string) $int['note'];
                                    if (str_contains($noteTxt, 'KAYDEDİLDİ') || str_contains($noteTxt, 'KESİN KAYDA AKTARILDI')) {
                                        echo '<strong style="color:#1B5E20">' . htmlspecialchars($noteTxt) . '</strong>';
                                    } elseif (str_contains($noteTxt, 'İPTAL EDİLDİ')) {
                                        echo '<strong style="color:#C62828">' . htmlspecialchars($noteTxt) . '</strong>';
                                    } else {
                                        echo htmlspecialchars($noteTxt);
                                    }
                                    ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canMod): ?>
<!-- Kayıt Modalı -->
<div id="bursRegModal" class="burs-modal-overlay" onclick="if(event.target===this)bursCloseRegisterModal()">
    <div class="burs-modal-box">
        <h3 style="margin:0 0 10px;color:#1B5E20;font-size:19px;display:flex;align-items:center;gap:10px">
            <span style="background:#E8F5E9;padding:6px 10px;border-radius:10px">&#9989;</span> Öğrenci Kaydı
        </h3>
        <p style="font-size:12px;color:#64748b;margin-bottom:18px">Öğrencinin kesin kayıt bilgilerini girerek sisteme işleyin.</p>

        <form method="POST" action="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>">
            <?= CSRF::field() ?>
            <input type="hidden" name="action" value="register">

            <div class="burs-fg" style="margin-bottom:14px">
                <label>Anlaşılan Toplam Ücret (TL)</label>
                <input type="text" name="kayit_ucreti" required onkeyup="bursFormatMoney(this)"
                       value="<?= number_format((float) $s['ucret_hepsi'], 0, '', '.') ?>"
                       style="font-size:19px;font-weight:900;color:#1B5E20;text-align:center">
            </div>

            <div class="burs-fg" style="margin-bottom:14px">
                <label>Kayıt Türü</label>
                <select name="kayit_turu" required>
                    <option value="">-- Lütfen Tür Seçin --</option>
                    <option value="YAZ+KIŞ">YAZ+KIŞ</option>
                    <option value="SADECE YAZ">SADECE YAZ</option>
                    <option value="SADECE KIŞ">SADECE KIŞ</option>
                    <option value="SADECE DENEME">SADECE DENEME</option>
                    <option value="SADECE YAYIN">SADECE YAYIN</option>
                </select>
            </div>

            <div class="burs-fg" style="margin-bottom:20px">
                <label>Not / Açıklama (İsteğe Bağlı)</label>
                <textarea name="new_note" rows="2" placeholder="Örn: Nakit ödendi, 5 taksit yapıldı..."></textarea>
            </div>

            <div style="display:flex;gap:10px">
                <button type="submit" class="burs-btn burs-btn-green" style="flex:1;padding:12px">Kaydı Tamamla</button>
                <button type="button" onclick="bursCloseRegisterModal()" class="burs-btn burs-btn-outline" style="flex:1;padding:12px">Vazgeç</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function bursOpenRegisterModal()  { var m = document.getElementById('bursRegModal'); if (m) m.classList.add('open'); }
function bursCloseRegisterModal() { var m = document.getElementById('bursRegModal'); if (m) m.classList.remove('open'); }

function bursFormatMoney(input) {
    var val = input.value.replace(/\D/g, '');
    if (val !== '') {
        val = val.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }
    input.value = val;
}

function bursCalc() {
    var getVal = function (id) {
        var el = document.getElementById(id);
        if (!el) return 0;
        return parseFloat(el.value.replace(/\./g, '').replace(/\s/g, '')) || 0;
    };
    var k = getVal('burs_kis');
    var b = parseFloat((document.getElementById('burs_burs') || {}).value) || 0;
    var y = getVal('burs_yaz');
    var p = getVal('burs_yayin');

    var ind = k * b / 100;
    var raw = k + y + p;
    var uk  = k - ind;
    var uh  = uk + y + p;
    var uyh = uk + p;
    var fmt = function (n) { return Math.round(n).toLocaleString('tr-TR') + ' TL'; };

    document.getElementById('lbl_burs').innerText  = '%' + b;
    document.getElementById('lbl_kis').innerText   = fmt(k);
    document.getElementById('lbl_ind').innerText   = '-' + fmt(ind);
    document.getElementById('lbl_uk').innerText    = fmt(uk);
    document.getElementById('lbl_yaz').innerText   = '+' + fmt(y);
    document.getElementById('lbl_yayin').innerText = '+' + fmt(p);
    document.getElementById('lbl_uh').innerText    = fmt(uh);
    document.getElementById('lbl_uyh').innerText   = fmt(uyh);
    document.getElementById('lbl_raw').innerText   = fmt(raw);
}

function bursPrintExamResult() {
    var content = document.getElementById('burs-exam-body').innerHTML;
    var name  = <?= json_encode((string) $s['ad_soyad'], JSON_UNESCAPED_UNICODE) ?>;
    var sinif = <?= json_encode((string) $s['sinif'], JSON_UNESCAPED_UNICODE) ?>;
    var sira  = <?= json_encode((string) $s['sira'], JSON_UNESCAPED_UNICODE) ?>;
    var logo  = "<img src='<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>' style='height:80px;filter:grayscale(100%);'>";

    var win = window.open('', '', 'width=900,height=800');
    win.document.write('<html><head><title>' + name + ' - Sonuç</title><style>');
    win.document.write('body{font-family:"Segoe UI",Arial,sans-serif;padding:40px;color:#000;filter:grayscale(100%);}');
    win.document.write('.header{display:flex;justify-content:space-between;align-items:center;border-bottom:3px solid #000;padding-bottom:20px;margin-bottom:30px;}');
    win.document.write('.header .left{flex:1;}.header .center{flex:2;text-align:center;}.header .right{flex:1;text-align:right;}');
    win.document.write('h1{margin:0;font-size:26px;text-transform:uppercase;}.sub-info{font-size:15px;color:#444;margin-top:5px;font-weight:600;}');
    win.document.write('.rank-box{border:2px solid #000;padding:5px 15px;font-size:26px;font-weight:bold;border-radius:6px;display:inline-block;}');
    win.document.write('table{width:100%;border-collapse:collapse;margin-top:20px;font-size:14px;}');
    win.document.write('th{background:#333;color:#fff;padding:10px;text-align:left;}td{padding:10px;border-bottom:1px solid #ccc;}');
    win.document.write('tr:nth-child(even){background:#f0f0f0;}');
    win.document.write('.burs-stat-box{border:1px solid #000;padding:14px;border-radius:8px;text-align:center;background:#fff!important;color:#000!important;}');
    win.document.write('.n{font-size:24px;font-weight:bold;}.l{font-size:11px;color:#555;font-weight:bold;margin-top:4px;}');
    win.document.write('</style></head><body>');
    win.document.write('<div class="header"><div class="left">' + logo + '</div><div class="center"><h1>' + name + '</h1><div class="sub-info">' + sinif + '</div></div><div class="right"><div style="font-size:10px;color:#777;letter-spacing:1px">SIRALAMA</div><div class="rank-box">' + sira + '</div></div></div>');
    win.document.write(content);
    win.document.write('<div style="margin-top:36px;text-align:center;font-size:12px;color:#777;">Bu belge Bilge Tercih sistemi tarafından ' + new Date().toLocaleDateString('tr-TR') + ' tarihinde oluşturulmuştur.</div>');
    win.document.write('</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function () { win.print(); }, 450);
}
</script>
