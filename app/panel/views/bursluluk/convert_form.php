<?php
$base   = defined('APP_BASE') ? APP_BASE : '';
$money  = [BurslulukController::class, 'money'];
$errors = $errors ?? [];
$old    = $old ?? [];

$val = static function (string $key) use ($old, $defaults): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }
    return (string) ($defaults[$key] ?? '');
};

$fmtNum = static function (string $v): string {
    if ($v === '' || !is_numeric($v)) {
        return $v;
    }
    $f = (float) $v;
    return fmod($f, 1.0) === 0.0
        ? number_format($f, 0, ',', '.')
        : number_format($f, 2, ',', '.');
};

$selClassId = (int) $val('class_id');
$selInstCnt = max(1, min(12, (int) $val('installment_count')));
$selKayit   = $val('kayit_turu');
$selRel     = $val('guardian_relationship') ?: 'anne';
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <!-- Üst Banner -->
    <div class="burs-profile-banner">
        <div style="flex:1;min-width:240px">
            <p style="font-size:11px;opacity:.75;font-weight:700;text-transform:uppercase;letter-spacing:1px;margin:0 0 4px">
                Bursluluk &rarr; Kesin Kayıt Sihirbazı
            </p>
            <h2 style="font-size:24px;font-weight:900;margin:0;line-height:1.2;color:#FFC107">
                &#127891; <?= htmlspecialchars((string) $s['ad_soyad']) ?>
            </h2>
            <div style="display:flex;gap:8px;margin-top:10px;align-items:center;flex-wrap:wrap">
                <span style="background:rgba(255,255,255,.15);padding:4px 12px;border-radius:20px;font-size:12px;font-weight:700">
                    <?= htmlspecialchars((string) $s['sinif']) ?>
                </span>
                <span style="background:var(--card-bg);color:var(--b-dark-text);padding:4px 12px;border-radius:20px;font-size:12px;font-weight:900">
                    Sıra #<?= (int) $s['sira'] ?> &middot; Burs %<?= (int) $s['burs_orani'] ?>
                </span>
                <?php if (!empty($activeTerm['name'])): ?>
                    <span style="background:rgba(255,255,255,.12);padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600">
                        Aktif Dönem: <?= htmlspecialchars((string) $activeTerm['name']) ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>" class="burs-btn burs-btn-blue burs-btn-sm">
                &#8592; Öğrenci Profiline Dön
            </a>
        </div>
    </div>

    <?php if (!empty($s['kayit_durumu']) && (int) $s['kayit_durumu'] === 1): ?>
        <div class="burs-alert burs-a-info">
            &#9888; Bu öğrenci Bursluluk sisteminde zaten <strong>KAYITLI</strong>
            (<?= htmlspecialchars((string) ($s['kayit_turu'] ?: 'Tür belirtilmemiş')) ?> — <?= $money($s['kayit_ucreti']) ?>)
            olarak işaretlenmiş. Yinelenen kayıt oluşturmamak için ana öğrenci listesini kontrol ettiğinizden emin olun.
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="burs-alert burs-a-err">
            <div style="margin-bottom:4px">Lütfen aşağıdaki hataları düzeltin:</div>
            <ul style="margin:0;padding-left:18px;font-weight:600">
                <?php foreach ($errors as $errMsg): ?>
                    <li><?= htmlspecialchars((string) $errMsg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>/kesin-kayit" id="bursConvertForm">
        <?= CSRF::field() ?>

        <div class="burs-view-grid">
            <!-- SOL KOLON: FORM ALANLARI -->
            <div>
                <!-- 1. Öğrenci Bilgileri -->
                <div class="burs-card">
                    <div class="burs-card-head">
                        <h3>1. Öğrenci Bilgileri &amp; Şube Yerleştirme</h3>
                    </div>
                    <div class="burs-card-body">
                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg">
                                <label>Ad *</label>
                                <input type="text" name="first_name" required value="<?= htmlspecialchars($val('first_name')) ?>" placeholder="Öğrenci Adı">
                            </div>
                            <div class="burs-fg">
                                <label>Soyad *</label>
                                <input type="text" name="last_name" required value="<?= htmlspecialchars($val('last_name')) ?>" placeholder="Öğrenci Soyadı">
                            </div>
                        </div>

                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg">
                                <label>TC Kimlik No (Opsiyonel)</label>
                                <input type="text" name="tc_no" maxlength="11" inputmode="numeric" pattern="\d{11}"
                                       value="<?= htmlspecialchars($val('tc_no')) ?>" placeholder="11 haneli TC (boş bırakılabilir)">
                            </div>
                            <div class="burs-fg">
                                <label>Telefon</label>
                                <input type="tel" name="phone" value="<?= htmlspecialchars($val('phone')) ?>" placeholder="5XX XXX XX XX">
                            </div>
                        </div>

                        <div class="burs-fg">
                            <label>Şube Seçimi (Opsiyonel)</label>
                            <select name="class_id">
                                <option value="0">-- Şube Sonra Atanacak --</option>
                                <?php foreach ($classes as $cl):
                                    $cap      = (int) ($cl['capacity'] ?? 0);
                                    $enrolled = (int) ($cl['enrolled'] ?? 0);
                                    $isFull   = $cap > 0 && $enrolled >= $cap;
                                    $capLabel = $cap > 0 ? "{$enrolled}/{$cap}" : "{$enrolled}/∞";
                                ?>
                                    <option value="<?= (int) $cl['id'] ?>"
                                            <?= $selClassId === (int) $cl['id'] ? 'selected' : '' ?>
                                            <?= $isFull ? 'disabled' : '' ?>>
                                        <?= htmlspecialchars((string) $cl['name']) ?>
                                        (<?= $capLabel ?><?= $isFull ? ' — DOLU' : '' ?>)
                                        <?= !empty($cl['academic_year']) ? ' · ' . htmlspecialchars((string) $cl['academic_year']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 2. Veli Bilgileri -->
                <div class="burs-card">
                    <div class="burs-card-head">
                        <h3>2. Veli Bilgileri (Opsiyonel)</h3>
                        <span class="burs-badge b-gray">Doldurulursa veli hesabı bağlanır</span>
                    </div>
                    <div class="burs-card-body">
                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg">
                                <label>Veli Adı</label>
                                <input type="text" name="guardian_first_name" value="<?= htmlspecialchars($val('guardian_first_name')) ?>" placeholder="Örn: Ayşe">
                            </div>
                            <div class="burs-fg">
                                <label>Veli Soyadı</label>
                                <input type="text" name="guardian_last_name" value="<?= htmlspecialchars($val('guardian_last_name')) ?>" placeholder="Örn: Yılmaz">
                            </div>
                        </div>
                        <div class="burs-form-grid">
                            <div class="burs-fg">
                                <label>Veli Telefon</label>
                                <input type="tel" name="guardian_phone" value="<?= htmlspecialchars($val('guardian_phone')) ?>" placeholder="5XX XXX XX XX">
                            </div>
                            <div class="burs-fg">
                                <label>Yakınlık</label>
                                <select name="guardian_relationship">
                                    <?php
                                    $rels = [
                                        'anne'    => 'Anne',
                                        'baba'    => 'Baba',
                                        'kardes'  => 'Kardeş',
                                        '1derece' => '1. Derece Yakın',
                                        '2derece' => '2. Derece Yakın',
                                        'diger'   => 'Diğer',
                                    ];
                                    foreach ($rels as $rk => $rl):
                                    ?>
                                        <option value="<?= $rk ?>" <?= $selRel === $rk ? 'selected' : '' ?>><?= $rl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. Sözleşme & Ödeme Planı -->
                <div class="burs-card">
                    <div class="burs-card-head">
                        <h3>3. Sözleşme &amp; Ödeme Planı</h3>
                        <span class="burs-badge b-green">Net Ücret &gt; 0 ise sözleşme &amp; taksit oluşur</span>
                    </div>
                    <div class="burs-card-body">
                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg">
                                <label>Toplam Ücret (TL)</label>
                                <input type="text" name="total_amount" id="cv_total"
                                       value="<?= htmlspecialchars($fmtNum($val('total_amount'))) ?>"
                                       oninput="cvRecalc()" placeholder="0">
                            </div>
                            <div class="burs-fg">
                                <label>İndirim (TL)</label>
                                <input type="text" name="discount_amount" id="cv_discount"
                                       value="<?= htmlspecialchars($fmtNum($val('discount_amount'))) ?>"
                                       oninput="cvRecalc()" placeholder="0">
                            </div>
                            <div class="burs-fg">
                                <label>Peşinat (TL)</label>
                                <input type="text" name="down_payment" id="cv_down"
                                       value="<?= htmlspecialchars($fmtNum($val('down_payment'))) ?>"
                                       oninput="cvRecalc()" placeholder="0">
                            </div>
                        </div>

                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg">
                                <label>Taksit Sayısı (1–12)</label>
                                <select name="installment_count" id="cv_inst_count" onchange="cvRecalc()">
                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option value="<?= $i ?>" <?= $selInstCnt === $i ? 'selected' : '' ?>><?= $i ?> Taksit</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="burs-fg">
                                <label>İlk Vade Tarihi</label>
                                <input type="date" name="first_due_date" id="cv_first_due"
                                       value="<?= htmlspecialchars($val('first_due_date')) ?>" required>
                            </div>
                            <div class="burs-fg">
                                <label>Kayıt Türü</label>
                                <select name="kayit_turu">
                                    <?php foreach ($kayitTurleri as $kt): ?>
                                        <option value="<?= htmlspecialchars($kt) ?>" <?= $selKayit === $kt ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($kt) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="burs-fg" style="margin-bottom:16px">
                            <label>Not / Açıklama</label>
                            <textarea name="notes" rows="2" placeholder="Sözleşme ve öğrenci profiline eklenecek not..."><?= htmlspecialchars($val('notes')) ?></textarea>
                        </div>

                        <div style="display:flex;gap:10px;flex-wrap:wrap">
                            <button type="submit" class="burs-btn burs-btn-green" id="cvSubmitBtn" style="flex:1;padding:13px;font-size:14px">
                                &#127891; Kesin Kaydı Oluştur ve Aktar
                            </button>
                            <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>" class="burs-btn burs-btn-outline" style="padding:13px">
                                Vazgeç
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SAĞ KOLON: CANLI ÖZET -->
            <div class="burs-sticky">
                <div class="burs-card">
                    <div style="background:linear-gradient(135deg,#1B5E20,#2E7D32);padding:18px;text-align:center;color:#fff">
                        <div style="font-size:11px;font-weight:700;opacity:.85;letter-spacing:.8px">HESAPLANAN NET ÜCRET</div>
                        <div style="font-size:32px;font-weight:900;margin:4px 0" id="cv_lbl_net">0 TL</div>
                        <div style="font-size:12px;opacity:.9" id="cv_lbl_plan">Peşinat + Taksit Özeti</div>
                    </div>
                    <div style="padding:16px">
                        <div class="burs-calc-row"><span>Toplam Ücret</span> <strong id="cv_lbl_total">0 TL</strong></div>
                        <div class="burs-calc-row"><span>İndirim</span> <strong style="color:var(--b-red)" id="cv_lbl_disc">-0 TL</strong></div>
                        <div class="burs-calc-row highlight blue"><span>Net Sözleşme Tutarı</span> <strong id="cv_lbl_net_row">0 TL</strong></div>
                        <div class="burs-calc-row" style="margin-top:8px"><span>Peşinat (1. Taksit)</span> <strong id="cv_lbl_down">0 TL</strong></div>
                        <div class="burs-calc-row"><span>Taksitlendirilecek</span> <strong id="cv_lbl_rem">0 TL</strong></div>
                        <div class="burs-calc-row highlight green"><span>Aylık Taksit</span> <strong id="cv_lbl_per">0 TL</strong></div>
                    </div>
                </div>

                <div class="burs-card">
                    <div class="burs-card-head" style="background:var(--surface-2)">
                        <h3 style="font-size:13px">&#128274; Otomatik Hesap Bilgileri</h3>
                    </div>
                    <div class="burs-card-body" style="font-size:12.5px;color:var(--t-blue-fg);line-height:1.55">
                        <p style="margin:0 0 8px">Aktarım onaylandığında tek işlem (transaction) içinde:</p>
                        <ul style="margin:0;padding-left:16px">
                            <li>Benzersiz kullanıcı adı ve <strong>geçici şifre</strong> (<code>ilk girişte şifre değişimi zorunlu</code>) oluşturulur.</li>
                            <li>Öğrenci profili ve seçildiyse kontenjan kontrollü şube kaydı açılır.</li>
                            <li>Veli bilgisi girildiyse veli hesabı bağlanır.</li>
                            <li>Net ücret &gt; 0 ise sözleşme ve ödenmemiş taksit planı (<code>paid_amount = 0</code>) hazırlanır.</li>
                            <li>Bursluluk kaydı otomatik <strong>Kayıtlı</strong> olarak güncellenir.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
function cvParseMoney(str) {
    if (!str) return 0;
    var s = String(str).replace(/[\s₺TLtl]/g, '');
    if (s.indexOf('.') !== -1 && s.indexOf(',') !== -1) {
        s = s.replace(/\./g, '').replace(',', '.');
    } else if (s.indexOf(',') !== -1) {
        s = s.replace(',', '.');
    } else if (/^\d{1,3}(\.\d{3})+$/.test(s)) {
        s = s.replace(/\./g, '');
    }
    var n = parseFloat(s);
    return isNaN(n) || n < 0 ? 0 : n;
}

function cvFmt(n) {
    return Math.round(n).toLocaleString('tr-TR') + ' TL';
}

function cvRecalc() {
    var total = cvParseMoney(document.getElementById('cv_total').value);
    var disc  = cvParseMoney(document.getElementById('cv_discount').value);
    var down  = cvParseMoney(document.getElementById('cv_down').value);
    var cnt   = parseInt(document.getElementById('cv_inst_count').value, 10) || 1;

    var net = Math.max(0, total - disc);
    var effDown = Math.min(net, down);
    var rem = Math.max(0, net - effDown);
    var per = cnt > 0 ? rem / cnt : 0;

    document.getElementById('cv_lbl_total').textContent   = cvFmt(total);
    document.getElementById('cv_lbl_disc').textContent    = '-' + cvFmt(disc);
    document.getElementById('cv_lbl_net').textContent     = cvFmt(net);
    document.getElementById('cv_lbl_net_row').textContent = cvFmt(net);
    document.getElementById('cv_lbl_down').textContent    = cvFmt(effDown);
    document.getElementById('cv_lbl_rem').textContent     = cvFmt(rem);
    document.getElementById('cv_lbl_per').textContent     = rem > 0 ? cvFmt(per) + ' × ' + cnt : '—';

    var planTxt = 'Sözleşme oluşturulmayacak (Ücret 0 TL)';
    if (net > 0) {
        if (effDown >= net) {
            planTxt = 'Tek ödeme (Peşin: ' + cvFmt(net) + ')';
        } else if (effDown > 0) {
            planTxt = 'Peşinat ' + cvFmt(effDown) + ' + ' + cnt + ' taksit';
        } else {
            planTxt = cnt + ' eşit aylık taksit';
        }
    }
    document.getElementById('cv_lbl_plan').textContent = planTxt;
}

document.addEventListener('DOMContentLoaded', function () {
    cvRecalc();
    var form = document.getElementById('bursConvertForm');
    if (form) {
        form.addEventListener('submit', function () {
            var btn = document.getElementById('cvSubmitBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Aktarılıyor...';
            }
        });
    }
});
</script>
