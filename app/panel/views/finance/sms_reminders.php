<?php
/**
 * SMS Hatırlatma (Finans v2, Aşama 5d): durum, genel ayarlar, kurallar, önizleme, deneme, son gönderimler
 * Beklenen: $ready, $v2ready, $missing; hazırsa $settings, $rules, $smsReady, $smsEnabled, $status, $cronCommand,
 *           $preview, $previewDay, $previewDate, $previewOff, $log, $base
 * Mesaj metinleri BÜYÜK HARF kuralından muaftır (data-buyuk-harf="hayir").
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$statusLabels = ['gonderildi' => ['Gönderildi', 'green'], 'hata' => ['Hata', 'red'], 'atlandi' => ['Atlandı', 'gray']];
$sourceLabels = ['cron' => 'Zamanlanmış', 'yedek' => 'Yedek yol', 'elle' => 'Elle'];
?>

<div class="page-header-row" style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:1rem">
    <p class="text-sm text-muted" style="margin:0">Velilere vade öncesi, vade günü ve gecikmede otomatik bilgilendirme SMS'i. Metinler yalnızca bilgilendirme içindir; kampanya ya da tanıtım cümlesi eklemeyin.</p>
    <a href="<?= $base ?>/panel/finans/ayarlar" class="btn btn-secondary btn-sm">← Finans Ayarları</a>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">
    SMS hatırlatma, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı <?= $v2ready ? 'yeniden ' : '' ?>çalıştırıldıktan sonra açılır.
    <?php if ($missing): ?><br><span class="text-sm">Eksik: <?= $h(implode(', ', $missing)) ?></span><?php endif; ?>
</div>
<?php else:
    $auto = ($settings['auto_enabled'] ?? '0') === '1';
    $activeRules = count(array_filter($rules, static fn(array $r): bool => (int) $r['is_active'] === 1));
?>

<div class="fin-set-grid" data-buyuk-harf="hayir">

<!-- DURUM -->
<div class="card card-head-color head-navy">
    <div class="card-header"><h2 class="card-title">Durum</h2></div>
    <div class="card-body">
        <div class="fin-sms-badges">
            <span class="badge badge-<?= $auto ? 'green' : 'gray' ?> no-dot">Otomatik gönderim <?= $auto ? 'açık' : 'kapalı' ?></span>
            <span class="badge badge-<?= $smsReady ? 'green' : 'red' ?> no-dot">SMS servisi <?= $smsReady ? 'hazır' : ($smsEnabled ? 'API bilgisi eksik' : 'kapalı') ?></span>
            <span class="badge badge-<?= $activeRules ? 'blue' : 'gray' ?> no-dot"><?= (int) $activeRules ?> açık kural</span>
        </div>
        <?php if (!$smsReady): ?>
        <p class="text-sm" style="margin:.75rem 0 0">SMS gönderebilmek için <a href="<?= $base ?>/panel/sms/ayarlar">SMS Ayarları</a> ekranında servisi açıp API bilgilerini girin.</p>
        <?php endif; ?>
        <?php if (!empty($status['last'])): ?><p class="text-sm" style="margin:.75rem 0 0">⏱ <?= $h($status['last']) ?></p><?php else: ?>
        <p class="text-sm text-muted" style="margin:.75rem 0 0">⏱ Henüz çalışmadı.</p><?php endif; ?>
        <?php if (!empty($status['cron'])): ?><p class="text-sm text-muted" style="margin:.25rem 0 0"><?= $h($status['cron']) ?></p><?php endif; ?>
        <?php if (!empty($status['warn'])): ?><div class="alert alert-warning text-sm" style="margin:.75rem 0 0"><?= $h($status['warn']) ?></div><?php endif; ?>

        <details class="fin-details" <?= empty($settings['cron_seen_at']) ? 'open' : '' ?>>
            <summary>Zamanlanmış görev (cron) kurulumu</summary>
            <p class="text-sm" style="margin:.5rem 0">Hosting panelinde (cPanel → Cron Jobs) <strong>saatte bir</strong> çalışacak bir görev ekleyin. Betik gönderim saati gelmeden ya da o gün zaten çalıştıysa hiçbir şey yapmaz; şifre ya da anahtar gerekmez.</p>
            <?php $cronBox = $cronBox ?? FinanceReminders::cronBox(); require APP_ROOT . '/app/panel/views/partials/_cron_box.php'; ?>
            <p class="text-sm text-muted" style="margin:.5rem 0 0">Cron kurulmazsa ya da bir gün çalışmazsa, gönderim saatinden bir saat sonra finans ekibinden birinin panele ilk girişinde gönderim arka planda bir kez yapılır.</p>
        </details>

        <form method="POST" action="<?= $base ?>/panel/finans/sms-hatirlatma/calistir" style="margin-top:1rem"
              onsubmit="return confirm('Bugünün hatırlatmaları açık kurallara göre şimdi gönderilecek. Daha önce gönderilenler tekrar gitmez. Devam edilsin mi?')">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-primary btn-sm" <?= ($smsReady && $activeRules) ? '' : 'disabled' ?>>Bugünün hatırlatmalarını şimdi gönder</button>
        </form>
    </div>
</div>

<!-- GENEL AYARLAR -->
<div class="card card-head-color head-teal">
    <div class="card-header"><h2 class="card-title">Genel ayarlar</h2></div>
    <div class="card-body">
        <form method="POST" action="<?= $base ?>/panel/finans/sms-hatirlatma/ayarlar" class="form-row cols-2">
            <?= CSRF::field() ?>
            <div class="form-group" style="grid-column:1/-1">
                <label class="form-check"><input type="checkbox" name="auto_enabled" value="1" <?= $auto ? 'checked' : '' ?>> Otomatik gönderim açık</label>
                <div class="text-sm text-muted">Kapalıyken hiçbir hatırlatma kendiliğinden gitmez.</div>
            </div>
            <div class="form-group">
                <label class="form-label" for="smsHour">Gönderim saati</label>
                <select id="smsHour" name="send_hour" class="form-select">
                    <?php for ($i = 7; $i <= 21; $i++): ?>
                    <option value="<?= $i ?>" <?= (int) $settings['send_hour'] === $i ? 'selected' : '' ?>><?= sprintf('%02d:00', $i) ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="smsMax">Veli başına günde en çok</label>
                <select id="smsMax" name="max_per_day" class="form-select">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                    <option value="<?= $i ?>" <?= (int) $settings['max_per_day'] === $i ? 'selected' : '' ?>><?= $i ?> SMS</option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="smsRec">Alıcılar</label>
                <select id="smsRec" name="recipients" class="form-select">
                    <option value="birincil" <?= $settings['recipients'] === 'birincil' ? 'selected' : '' ?>>Yalnız öncelikli işaretli veliler (önerilen)</option>
                    <option value="tum" <?= $settings['recipients'] === 'tum' ? 'selected' : '' ?>>Telefonu olan tüm veliler</option>
                </select>
                <div class="text-sm text-muted">«Veli Ödeme ikazı gönderilmesin» işaretli veliler her durumda atlanır.</div>
            </div>
            <div class="form-group">
                <label class="form-label" for="smsKurum">{kurum} adı</label>
                <input type="text" id="smsKurum" name="kurum_adi" class="form-control" maxlength="60" value="<?= $h($settings['kurum_adi']) ?>" data-buyuk-harf="evet">
            </div>
            <div class="form-group">
                <label class="form-check"><input type="checkbox" name="weekend" value="1" <?= $settings['weekend'] === '1' ? 'checked' : '' ?>> Hafta sonu da gönder</label>
            </div>
            <div class="form-group">
                <label class="form-check"><input type="checkbox" name="merge" value="1" <?= $settings['merge'] === '1' ? 'checked' : '' ?>> Birden çok çocuğu olan veliye tek mesaj</label>
            </div>
            <div class="form-group" style="grid-column:1/-1">
                <label class="form-label" for="smsManual">Elle SMS için hazır metin</label>
                <textarea id="smsManual" name="manual_text" class="form-control" rows="3" maxlength="<?= FinanceReminders::MAX_TEMPLATE ?>" data-sms-count><?= $h($settings['manual_text']) ?></textarea>
                <div class="text-sm text-muted">Öğrenci kartındaki «Veliye SMS» ve Borçlular listesindeki toplu SMS bu metinle açılır; göndermeden önce değiştirilebilir.</div>
            </div>
            <div><button type="submit" class="btn btn-primary btn-sm">Kaydet</button></div>
        </form>
    </div>
</div>

<!-- KURALLAR -->
<div class="card card-head-color head-burgundy" style="grid-column:1/-1">
    <div class="card-header"><h2 class="card-title">Hatırlatma kuralları</h2></div>
    <div class="card-body">
        <p class="text-sm text-muted" style="margin-top:0">
            Her kural, aynı taksit için yalnız bir kez SMS gönderir. Aynı gün bir satıra birden çok kural uyarsa vadeye en yakın olan gider.
            Yeni kurallar kapalı eklenir. Kullanılabilen değişkenler:
        </p>
        <div class="fin-sms-vars">
            <?php foreach (FinanceReminders::VARIABLES as $var => $desc): ?>
            <button type="button" class="badge badge-gray no-dot" data-sms-var="<?= $h($var) ?>" title="<?= $h($desc) ?>"><?= $h($var) ?></button>
            <?php endforeach; ?>
        </div>

        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead><tr><th>Kural</th><th>Ne zaman</th><th>Metin</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                <?php if (!$rules): ?>
                <tr><td colspan="5" class="text-muted">Henüz kural yok.</td></tr>
                <?php endif; ?>
                <?php foreach ($rules as $r): $act = (int) $r['is_active'] === 1; ?>
                <tr>
                    <td data-label="Kural" class="fw-600"><?= $h($r['name']) ?></td>
                    <td data-label="Ne zaman"><?= $h(FinanceReminders::ruleSummary($r)) ?></td>
                    <td data-label="Metin" class="text-sm"><?= $h($r['template']) ?></td>
                    <td data-label="Durum"><span class="badge badge-<?= $act ? 'green' : 'gray' ?> no-dot"><?= $act ? 'Açık' : 'Kapalı' ?></span></td>
                    <td data-label="">
                        <form method="POST" action="<?= $base ?>/panel/finans/sms-hatirlatma/kural/<?= (int) $r['id'] ?>/durum" style="display:inline">
                            <?= CSRF::field() ?>
                            <button type="submit" class="btn btn-<?= $act ? 'secondary' : 'primary' ?> btn-sm"><?= $act ? 'Kapat' : 'Aç' ?></button>
                        </form>
                        <details class="fin-inline-edit">
                            <summary>Düzenle</summary>
                            <form method="POST" action="<?= $base ?>/panel/finans/sms-hatirlatma/kural/kaydet">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <input type="text" name="name" class="form-control" value="<?= $h($r['name']) ?>" maxlength="60" required aria-label="Kural adı" data-buyuk-harf="evet">
                                <div class="fin-sms-trigger">
                                    <select name="trigger_type" class="form-select" aria-label="Tetik" data-sms-trigger>
                                        <?php foreach (FinanceReminders::TRIGGERS as $tk => $tl): ?>
                                        <option value="<?= $h($tk) ?>" <?= $r['trigger_type'] === $tk ? 'selected' : '' ?>><?= $h($tl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="number" name="days" class="form-control" min="1" max="90" value="<?= max(1, (int) $r['days']) ?>" aria-label="Gün" data-sms-days>
                                </div>
                                <textarea name="template" class="form-control" rows="4" maxlength="<?= FinanceReminders::MAX_TEMPLATE ?>" required aria-label="SMS metni" data-sms-count><?= $h($r['template']) ?></textarea>
                                <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
                            </form>
                            <?php if (Auth::can('finance_delete')): ?>
                            <form method="POST" action="<?= $base ?>/panel/finans/sms-hatirlatma/kural/<?= (int) $r['id'] ?>/sil"
                                  onsubmit="return confirm('Bu kural silinsin mi? Gönderim geçmişi kalır.')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                            </form>
                            <?php endif; ?>
                        </details>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <details class="fin-details">
            <summary>+ Yeni kural</summary>
            <form method="POST" action="<?= $base ?>/panel/finans/sms-hatirlatma/kural/kaydet" class="form-row cols-2">
                <?= CSRF::field() ?>
                <div class="form-group">
                    <label class="form-label" for="ruleName">Kural adı</label>
                    <input type="text" id="ruleName" name="name" class="form-control" maxlength="60" required placeholder="ör. VADEDEN 1 GÜN ÖNCE" data-buyuk-harf="evet">
                </div>
                <div class="form-group">
                    <label class="form-label" for="ruleTrigger">Ne zaman</label>
                    <div class="fin-sms-trigger">
                        <select id="ruleTrigger" name="trigger_type" class="form-select" data-sms-trigger>
                            <?php foreach (FinanceReminders::TRIGGERS as $tk => $tl): ?>
                            <option value="<?= $h($tk) ?>"><?= $h($tl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="days" class="form-control" min="1" max="90" value="3" aria-label="Gün" data-sms-days>
                    </div>
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label" for="ruleTpl">SMS metni</label>
                    <textarea id="ruleTpl" name="template" class="form-control" rows="3" maxlength="<?= FinanceReminders::MAX_TEMPLATE ?>" required data-sms-count
                              placeholder="Sayın {veli}, {ogrenci} için {vade} vadeli {tutar} tutarındaki ödemeyi hatırlatırız. {kurum}"></textarea>
                </div>
                <div><button type="submit" class="btn btn-primary btn-sm">Ekle</button></div>
            </form>
        </details>
    </div>
</div>

<!-- ÖNİZLEME -->
<div class="card card-head-color head-violet" style="grid-column:1/-1">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
        <h2 class="card-title"><?= $previewDay === 'yarin' ? 'Yarın gidecek SMS\'ler' : 'Bugün gidecek SMS\'ler' ?> (<?= $h(date('d.m.Y', strtotime($previewDate))) ?>)</h2>
        <div>
            <a href="<?= $base ?>/panel/finans/sms-hatirlatma#onizleme" class="btn btn-sm <?= $previewDay === 'bugun' ? 'btn-primary' : 'btn-secondary' ?>">Bugün</a>
            <a href="<?= $base ?>/panel/finans/sms-hatirlatma?gun=yarin#onizleme" class="btn btn-sm <?= $previewDay === 'yarin' ? 'btn-primary' : 'btn-secondary' ?>">Yarın</a>
        </div>
    </div>
    <div class="card-body" id="onizleme">
        <?php
        $pm = $preview['messages'];
        $partsTotal = 0;
        foreach ($pm as $m) { $partsTotal += FinanceReminders::smsParts($m['message'])['parts']; }
        ?>
        <?php if (!empty($preview['error'])): ?>
        <div class="alert alert-danger text-sm">Önizleme hazırlanamadı; ayrıntı teknik günlükte.</div>
        <?php elseif (!$activeRules): ?>
        <p class="text-muted text-sm" style="margin:0">Açık kural yok. Bir kuralı açtığınızda gidecek mesajlar burada görünür.</p>
        <?php else: ?>
        <p class="text-sm" style="margin-top:0">
            <strong><?= count($pm) ?></strong> veliye <strong><?= (int) $partsTotal ?></strong> SMS
            <?php if (!empty($preview['skipped'])): ?> · <?= count($preview['skipped']) ?> satırda veli telefonu yok<?php endif; ?>
            <?php if (!empty($preview['deferred'])): ?> · <?= (int) $preview['deferred'] ?> satır günlük sınır nedeniyle sonraki güne kalır<?php endif; ?>
            <?php if ($previewOff): ?><br><span class="text-muted">Yarın hafta sonu; ayarlara göre gönderim yapılmaz, mesajlar pazartesi gider.</span><?php endif; ?>
            <?php if (!$auto): ?><br><span class="text-muted">Otomatik gönderim kapalı olduğu için bunlar kendiliğinden gitmez.</span><?php endif; ?>
        </p>
        <?php if ($pm): ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead><tr><th>Telefon</th><th>Öğrenci</th><th>Kural</th><th>Mesaj</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($pm, 0, 50) as $m):
                    $studs = [];
                    foreach ($m['items'] as $x) { $studs[(string) $x['item']['student_name']] = true; }
                    $sp = FinanceReminders::smsParts($m['message']); ?>
                <tr>
                    <td data-label="Telefon"><?= $h(FinanceReminders::maskPhone($m['phone'])) ?></td>
                    <td data-label="Öğrenci"><?= $h(implode(', ', array_keys($studs))) ?></td>
                    <td data-label="Kural"><?= $h($m['items'][0]['rule']['name']) ?></td>
                    <td data-label="Mesaj" class="text-sm"><?= $h($m['message']) ?> <span class="text-muted">(<?= (int) $sp['chars'] ?> karakter, <?= (int) $sp['parts'] ?> SMS)</span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($pm) > 50): ?><p class="text-sm text-muted">İlk 50 mesaj gösteriliyor.</p><?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- DENEME -->
<div class="card card-head-color head-amber">
    <div class="card-header"><h2 class="card-title">Deneme SMS'i</h2></div>
    <div class="card-body">
        <p class="text-sm text-muted" style="margin-top:0">Seçtiğiniz metin örnek verilerle (AYŞE YILMAZ, 2.500 TL…) yalnız yazdığınız numaraya gider.</p>
        <form method="POST" action="<?= $base ?>/panel/finans/sms-hatirlatma/test" class="form-row cols-2">
            <?= CSRF::field() ?>
            <div class="form-group">
                <label class="form-label" for="testPhone">Cep telefonu</label>
                <input type="tel" id="testPhone" name="test_phone" class="form-control" inputmode="tel" maxlength="20" required placeholder="5XX XXX XX XX">
            </div>
            <div class="form-group">
                <label class="form-label" for="testRule">Metin</label>
                <select id="testRule" name="rule_id" class="form-select">
                    <?php foreach ($rules as $r): ?>
                    <option value="<?= (int) $r['id'] ?>"><?= $h($r['name']) ?></option>
                    <?php endforeach; ?>
                    <option value="0">Elle SMS hazır metni</option>
                </select>
            </div>
            <div><button type="submit" class="btn btn-primary btn-sm" <?= $smsReady ? '' : 'disabled' ?>>Deneme gönder</button></div>
        </form>
    </div>
</div>

<!-- SON GÖNDERİMLER -->
<div class="card card-head-color head-green">
    <div class="card-header"><h2 class="card-title">Son gönderimler</h2></div>
    <div class="card-body">
        <?php if (!$log): ?>
        <p class="text-muted text-sm" style="margin:0">Henüz otomatik hatırlatma gönderilmedi.</p>
        <?php else: ?>
        <div class="table-wrap" style="max-height:420px;overflow:auto">
            <table class="table bt-responsive-table">
                <thead><tr><th>Tarih</th><th>Öğrenci</th><th>Kural</th><th>Durum</th></tr></thead>
                <tbody>
                <?php foreach ($log as $l): [$sl, $sc] = $statusLabels[$l['status']] ?? [$l['status'], 'gray']; ?>
                <tr>
                    <td data-label="Tarih" class="text-sm"><?= $h(date('d.m.Y H:i', strtotime((string) ($l['updated_at'] ?: $l['created_at'])))) ?><br><span class="text-muted"><?= $h($sourceLabels[$l['source']] ?? $l['source']) ?></span></td>
                    <td data-label="Öğrenci"><?= $h($l['student_name'] ?? '—') ?></td>
                    <td data-label="Kural" class="text-sm"><?= $h($l['rule_name'] ?? 'Silinmiş kural') ?></td>
                    <td data-label="Durum"><span class="badge badge-<?= $sc ?> no-dot"><?= $h($sl) ?></span><?= $l['reason'] ? '<br><span class="text-sm text-muted">' . $h($l['reason']) . '</span>' : '' ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

</div>
<?php endif; ?>
<script src="<?= $base ?>/assets/panel/js/finance-sms.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-sms.js') ?>" defer></script>
