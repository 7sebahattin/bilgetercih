<?php
/**
 * Süper Admin — Sistem Ayarları (v32)
 * Değişkenler: $catalog, $groups, $values, $secretSet, $clock, $sms, $burs,
 *              $academicYear, $unknown, $mail, $push
 * Gizli alanların (SMTP şifresi, push özel anahtarı) değeri bu sayfaya hiç basılmaz.
 */
$e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$byGroup = [];
foreach ($catalog as $key => $meta) {
    if (($meta['type'] ?? '') === 'hidden') {
        continue;
    }
    $byGroup[$meta['group']][$key] = $meta;
}
$timezones = DateTimeZone::listIdentifiers();
$sa_tab = 'settings';
include APP_ROOT . '/app/panel/views/super_admin/_nav.php';
?>
<style>
.ss-wrap{max-width:1100px}
.ss-intro{color:var(--text-muted);font-size:.875rem;margin:.25rem 0 1rem}
.ss-chips{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1.25rem}
.ss-chips a{padding:.35rem .75rem;border:1px solid var(--border);border-radius:999px;font-size:.8125rem;color:var(--text-secondary);text-decoration:none;background:var(--card-bg)}
.ss-chips a:hover{border-color:var(--primary);color:var(--primary)}
.ss-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,460px),1fr));gap:1rem;align-items:start}
.ss-card{scroll-margin-top:80px}
.ss-card .card-head-note{font-size:.8125rem;color:var(--text-muted);margin:.25rem 0 0;font-weight:400}
.ss-field{margin-bottom:1.1rem}
.ss-field:last-child{margin-bottom:0}
.ss-help{font-size:.75rem;color:var(--text-muted);margin-top:.3rem;line-height:1.45}
.ss-suffix{display:flex;align-items:center;gap:.5rem}
.ss-suffix .form-control{max-width:140px}
.ss-suffix span{font-size:.8125rem;color:var(--text-muted)}
.ss-switch{display:flex;align-items:flex-start;gap:.75rem;cursor:pointer}
.ss-switch input{position:absolute;opacity:0;width:1px;height:1px}
.ss-switch .ss-knob{flex:0 0 auto;width:42px;height:24px;border-radius:999px;background:var(--border);position:relative;transition:background .15s;margin-top:1px}
.ss-switch .ss-knob::after{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;border-radius:50%;background:var(--card-bg);box-shadow:0 1px 2px rgba(0,0,0,.25);transition:transform .15s}
.ss-switch input:checked + .ss-knob{background:var(--success)}
.ss-switch input:checked + .ss-knob::after{transform:translateX(18px)}
.ss-switch input:focus-visible + .ss-knob{outline:2px solid var(--border-focus);outline-offset:2px}
.ss-switch .ss-label{font-weight:600;font-size:.875rem;color:var(--text-primary)}
.ss-status{display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1rem}
.ss-row{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}
.ss-row .form-control{flex:1 1 220px}
.ss-result{font-size:.8125rem;margin-top:.5rem;min-height:1em}
.ss-result.ok{color:var(--success)}
.ss-result.err{color:var(--danger)}
.ss-box{border:1px dashed var(--border);border-radius:var(--r-sm,6px);padding:.75rem;margin-top:1rem}
.ss-box h4{margin:0 0 .5rem;font-size:.875rem}
.ss-other{display:grid;gap:.75rem}
.ss-other-item{display:flex;justify-content:space-between;gap:1rem;align-items:center;padding:.65rem 0;border-bottom:1px solid var(--border)}
.ss-other-item:last-child{border-bottom:0}
.ss-other-item strong{display:block;font-size:.875rem;color:var(--text-primary)}
.ss-other-item small{color:var(--text-muted);font-size:.75rem}
.ss-save{position:sticky;bottom:.75rem;z-index:20;display:flex;justify-content:flex-end;gap:.5rem;margin-top:1rem;padding:.6rem;border-radius:12px;background:var(--card-bg);box-shadow:var(--card-shadow)}
.ss-unknown table{width:100%;font-size:.8125rem;border-collapse:collapse}
.ss-unknown td,.ss-unknown th{padding:.35rem .5rem;border-bottom:1px solid var(--border);text-align:left;vertical-align:top}
@media (max-width:767px){.ss-save{bottom:calc(84px + env(safe-area-inset-bottom,0px))}}
</style>

<div class="ss-wrap">
<h1 style="font-size:1.375rem;font-weight:700;margin:1.25rem 0 0">Sistem Ayarları</h1>
<p class="ss-intro">Buradaki her alan sistemde gerçekten kullanılır; alanın altında nerede işe yaradığı yazar.
    SMS, bursluluk ve dönem ayarları kendi ekranlarında yönetilir (en alttaki karttan açılır).</p>

<nav class="ss-chips" aria-label="Ayar bölümleri">
    <?php foreach ($groups as $g => [$title]): if (empty($byGroup[$g])) continue; ?>
    <a href="#ss-<?= $e($g) ?>"><?= $e($title) ?></a>
    <?php endforeach; ?>
    <a href="#ss-diger">Diğer ekranlar</a>
</nav>

<form id="ssForm" data-buyuk-harf="hayir" data-telefon="hayir" method="post" action="<?= $base ?>/panel/super-admin/ayarlar" autocomplete="off">
<input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">

<div class="ss-grid">
<?php foreach ($groups as $g => [$title, $note]): if (empty($byGroup[$g])) continue; ?>
<section class="card ss-card" id="ss-<?= $e($g) ?>">
    <div class="card-header" style="display:block">
        <h3 class="card-title"><?= $e($title) ?></h3>
        <p class="card-head-note"><?= $e($note) ?></p>
    </div>
    <div class="card-body">

    <?php if ($g === 'push'): ?>
        <div class="ss-status">
            <?php if (!$push['supported']): ?><span class="badge badge-red">Sunucu desteklemiyor</span><?php endif; ?>
            <?php if (!$push['table']): ?><span class="badge badge-amber">Abonelik tablosu yok</span><?php endif; ?>
            <span class="badge <?= $push['hasKeys'] ? 'badge-green' : 'badge-amber' ?>"><?= $push['hasKeys'] ? 'Anahtar hazır' : 'Anahtar yok' ?></span>
            <span class="badge <?= $push['active'] ? 'badge-green' : 'badge-gray' ?>"><?= $push['active'] ? 'Çalışıyor' : 'Kapalı' ?></span>
            <?php if ($push['table']): ?><span class="badge badge-blue"><?= (int) $push['subs'] ?> cihaz kayıtlı</span><?php endif; ?>
        </div>
        <?php if (!$push['table']): ?>
        <div class="alert alert-warning" style="margin-bottom:1rem">Cihaz aboneliklerinin tutulacağı tablo henüz yok.
            <a href="<?= $base ?>/panel/super-admin/migrasyon">Migrasyon Merkezi</a>'nde «Anlık bildirim (Web Push)» kartını çalıştırın.</div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($g === 'mail'): ?>
        <div class="ss-status">
            <span class="badge <?= $mail['configured'] ? 'badge-green' : 'badge-amber' ?>"><?= $mail['configured'] ? 'Gönderime hazır' : 'Eksik bilgi var' ?></span>
        </div>
        <?php if (!$mail['configured'] && !empty($mail['missing'])): ?>
        <p class="ss-help" style="margin:-.5rem 0 1rem">Eksik: <?= $e(implode(', ', $mail['missing'])) ?>.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php foreach ($byGroup[$g] as $key => $m):
        $type = $m['type'] ?? 'text';
        $id   = 'ss_' . $key;
        $val  = $values[$key] ?? '';
    ?>
        <div class="ss-field">
        <?php if ($type === 'toggle'): ?>
            <input type="hidden" name="<?= $e($key) ?>" value="0">
            <label class="ss-switch" for="<?= $e($id) ?>">
                <input type="checkbox" id="<?= $e($id) ?>" name="<?= $e($key) ?>" value="1" <?= $val === '1' ? 'checked' : '' ?>>
                <span class="ss-knob" aria-hidden="true"></span>
                <span><span class="ss-label"><?= $e($m['label']) ?></span>
                <?php if (!empty($m['help'])): ?><span class="ss-help" style="display:block;margin-top:.15rem"><?= $e($m['help']) ?></span><?php endif; ?></span>
            </label>
        <?php else: ?>
            <label class="form-label" for="<?= $e($id) ?>"><?= $e($m['label']) ?><?= !empty($m['required']) ? ' *' : '' ?></label>
            <?php if ($type === 'textarea'): ?>
                <textarea id="<?= $e($id) ?>" name="<?= $e($key) ?>" class="form-control" rows="2" maxlength="<?= (int) ($m['max'] ?? 500) ?>"><?= $e($val) ?></textarea>
            <?php elseif ($type === 'select'): ?>
                <select id="<?= $e($id) ?>" name="<?= $e($key) ?>" class="form-control">
                    <?php foreach ($m['options'] as $ov => $ol): ?>
                    <option value="<?= $e($ov) ?>" <?= (string) $ov === $val ? 'selected' : '' ?>><?= $e($ol) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php elseif ($type === 'timezone'): ?>
                <select id="<?= $e($id) ?>" name="<?= $e($key) ?>" class="form-control">
                    <?php foreach ($timezones as $tz): ?>
                    <option value="<?= $e($tz) ?>" <?= $tz === $val ? 'selected' : '' ?>><?= $e($tz) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php elseif ($type === 'password'): ?>
                <input type="password" id="<?= $e($id) ?>" name="<?= $e($key) ?>" class="form-control" value=""
                       autocomplete="new-password" maxlength="255"
                       placeholder="<?= !empty($secretSet[$key]) ? 'Kayıtlı — değiştirmek için yeni şifreyi yazın' : 'Henüz girilmedi' ?>">
            <?php elseif ($type === 'number'): ?>
                <div class="ss-suffix">
                    <input type="number" id="<?= $e($id) ?>" name="<?= $e($key) ?>" class="form-control" value="<?= $e($val) ?>"
                           inputmode="numeric" step="1"
                           <?= isset($m['min']) ? 'min="' . (int) $m['min'] . '"' : '' ?> <?= isset($m['max']) ? 'max="' . (int) $m['max'] . '"' : '' ?>>
                    <?php if (!empty($m['suffix'])): ?><span><?= $e($m['suffix']) ?></span><?php endif; ?>
                </div>
            <?php else: ?>
                <input type="<?= $type === 'tel' ? 'tel' : ($type === 'email' ? 'email' : 'text') ?>"
                       id="<?= $e($id) ?>" name="<?= $e($key) ?>" class="form-control" value="<?= $e($val) ?>"
                       maxlength="<?= (int) ($m['max'] ?? 255) ?>" <?= !empty($m['required']) ? 'required' : '' ?>
                       <?= !empty($m['placeholder']) ? 'placeholder="' . $e($m['placeholder']) . '"' : '' ?>>
            <?php endif; ?>
            <?php if (!empty($m['help'])): ?><div class="ss-help"><?= $e($m['help']) ?></div><?php endif; ?>
        <?php endif; ?>
        </div>

        <?php if ($key === 'timezone'): ?>
        <div class="ss-help" style="margin:-.5rem 0 1rem">
            Panel saati: <strong><?= $e($clock['php']) ?></strong>
            <?php if ($clock['db'] !== ''): ?> · Veritabanı saati: <strong><?= $e($clock['db']) ?></strong><?php endif; ?>
            <?php if (abs((int) $clock['diff']) >= 2): ?>
            <br><span style="color:var(--warning)">İki saat arasında <?= abs((int) $clock['diff']) ?> dakika fark var. Sunucu saatinin doğru olup olmadığını hosting firmasına sormanızı öneririm.</span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    <?php endforeach; ?>

    <?php if ($g === 'mail'): ?>
        <div class="ss-box">
            <h4>Deneme e-postası</h4>
            <p class="ss-help" style="margin:0 0 .5rem">Önce ayarları kaydedin. Deneme yalnız bu düğmeye bastığınızda gider.</p>
            <div class="ss-row">
                <input type="email" id="ssTestMailTo" class="form-control" placeholder="Alıcı adresi"
                       value="<?= $e($values['contact_email'] ?? '') ?>" form="ssNoSubmit">
                <button type="button" class="btn btn-secondary" id="ssTestMailBtn">Deneme gönder</button>
            </div>
            <div class="ss-result" id="ssTestMailRes" role="status"></div>
        </div>
    <?php endif; ?>

    <?php if ($g === 'push'): ?>
        <div class="ss-box">
            <h4>Anahtar</h4>
            <?php if ($push['hasKeys']): ?>
            <p class="ss-help" style="margin:0 0 .5rem">Genel anahtar: <code style="word-break:break-all"><?= $e(substr($push['publicKey'], 0, 24)) ?>…</code></p>
            <label class="ss-help" style="display:flex;gap:.4rem;align-items:center;margin-bottom:.5rem">
                <input type="checkbox" name="confirm_replace" value="1" form="ssPushKeyForm">
                Yeni anahtar üretilince kayıtlı <?= (int) $push['subs'] ?> cihazın izni silinir ve yeniden izin vermeleri gerekir.
            </label>
            <?php else: ?>
            <p class="ss-help" style="margin:0 0 .5rem">Anlık bildirim için önce bir anahtar üretin; anahtar sunucuda saklanır, kimseyle paylaşılmaz.</p>
            <?php endif; ?>
            <button type="submit" class="btn btn-secondary" form="ssPushKeyForm" <?= !$push['supported'] ? 'disabled' : '' ?>>
                <?= $push['hasKeys'] ? 'Yeni anahtar üret' : 'Anahtar üret' ?>
            </button>
        </div>
        <?php if ($push['active']): ?>
        <div class="ss-box">
            <h4>Bu cihaz</h4>
            <p class="ss-help" style="margin:0 0 .5rem" data-push-status></p>
            <div class="ss-row">
                <button type="button" class="btn btn-secondary" data-push-toggle hidden>Bu cihazda bildirimlere izin ver</button>
                <button type="button" class="btn btn-secondary" id="ssTestPushBtn">Deneme bildirimi gönder</button>
            </div>
            <div class="ss-result" id="ssTestPushRes" role="status"></div>
        </div>
        <?php elseif ($push['hasKeys'] && $push['table']): ?>
        <p class="ss-help" style="margin-top:.75rem">Anahtar hazır. Yukarıdan «Anlık bildirimleri aç»ı işaretleyip kaydedin.</p>
        <?php endif; ?>
    <?php endif; ?>

    </div>
</section>
<?php endforeach; ?>

<section class="card ss-card" id="ss-diger">
    <div class="card-header" style="display:block">
        <h3 class="card-title">Diğer ekranlarda yönetilen ayarlar</h3>
        <p class="card-head-note">Aynı ayar iki yerde olmasın diye bunlar kendi ekranlarında değişir.</p>
    </div>
    <div class="card-body ss-other">
        <div class="ss-other-item">
            <div><strong>SMS</strong>
                <small><?= $sms['enabled'] ? 'Açık' : 'Kapalı' ?><?= $sms['title'] !== '' ? ' · Başlık: ' . $e($sms['title']) : '' ?><?= $sms['user'] ? '' : ' · Hesap bilgisi girilmemiş' ?></small></div>
            <a class="btn btn-sm btn-secondary" href="<?= $base ?>/panel/sms/ayarlar">SMS Ayarları</a>
        </div>
        <div class="ss-other-item">
            <div><strong>Bursluluk sınavı</strong>
                <small><?= $burs['title'] !== '' ? $e($burs['title']) . ' · ' : '' ?>Başvuru <?= $burs['open'] ? 'açık' : 'kapalı' ?> · Salon duyurusu <?= $burs['rooms'] ? 'yayında' : 'yayında değil' ?></small></div>
            <a class="btn btn-sm btn-secondary" href="<?= $base ?>/panel/bursluluk/basvurular">Bursluluk Ayarları</a>
        </div>
        <div class="ss-other-item">
            <div><strong>Dönem</strong>
                <small><?= $academicYear !== '' ? 'Akademik yıl: ' . $e($academicYear) : 'Çalışılan dönem Dönemler ekranından seçilir' ?></small></div>
            <a class="btn btn-sm btn-secondary" href="<?= $base ?>/panel/admin/donemler">Dönemler</a>
        </div>
        <div class="ss-other-item">
            <div><strong>Para birimi</strong>
                <small>Türk Lirası (₺), tam lira. Ödeme yöntemleri ve kasalar Finans Ayarları'nda.</small></div>
            <a class="btn btn-sm btn-secondary" href="<?= $base ?>/panel/finans/ayarlar">Finans Ayarları</a>
        </div>
        <div class="ss-other-item">
            <div><strong>Bakım ve sunucu</strong>
                <small>Bakım modu, önbellek ve sunucu bilgileri.</small></div>
            <a class="btn btn-sm btn-secondary" href="<?= $base ?>/panel/super-admin/saglik">Sistem Sağlığı</a>
        </div>

        <?php if (!empty($unknown)): ?>
        <details class="ss-unknown">
            <summary class="ss-help" style="cursor:pointer">Sistemin kullanmadığı <?= count($unknown) ?> eski kayıt (salt okunur)</summary>
            <table>
                <tr><th>Anahtar</th><th>Ad</th><th>Değer</th></tr>
                <?php foreach ($unknown as $uk => $u):
                    $uSecret = !empty($u['secret']) || preg_match('/pass|parola|sifre|şifre|secret|token|api_?key|private/i', $uk . ' ' . ($u['label'] ?? '')); ?>
                <tr>
                    <td><code><?= $e($uk) ?></code></td>
                    <td><?= $e($u['label'] ?? '') ?></td>
                    <td><?= $uSecret ? (($u['value'] ?? '') !== '' ? '•••• (gizli)' : '') : $e(mb_strimwidth((string) ($u['value'] ?? ''), 0, 60, '…')) ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </details>
        <?php endif; ?>
    </div>
</section>
</div><!-- /ss-grid -->

<div class="ss-save">
    <button type="submit" class="btn btn-primary">Ayarları Kaydet</button>
</div>
</form>

<form id="ssPushKeyForm" method="post" action="<?= $base ?>/panel/super-admin/ayarlar/push-anahtar" data-buyuk-harf="hayir" hidden>
    <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">
</form>
</div>

<script>
(function () {
    var base = <?= json_encode($base) ?>;
    var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    function call(path, data, out) {
        out.className = 'ss-result';
        out.textContent = 'Gönderiliyor…';
        return fetch(base + path, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams(Object.assign({_csrf_token: token}, data || {})).toString()
        }).then(function (r) { return r.json().catch(function () { return {success: false, message: 'Sunucudan yanıt okunamadı.'}; }); })
          .then(function (j) {
              var ok = !!(j && (j.success || j.ok));
              out.className = 'ss-result ' + (ok ? 'ok' : 'err');
              out.textContent = (j && (j.message || j.error)) || (ok ? 'Tamam.' : 'İşlem yapılamadı.');
          }).catch(function () { out.className = 'ss-result err'; out.textContent = 'Bağlantı hatası.'; });
    }
    var mb = document.getElementById('ssTestMailBtn');
    if (mb) mb.addEventListener('click', function () {
        mb.disabled = true;
        call('/panel/super-admin/ayarlar/test-eposta', {to: document.getElementById('ssTestMailTo').value.trim()},
             document.getElementById('ssTestMailRes')).then(function () { mb.disabled = false; });
    });
    var pb = document.getElementById('ssTestPushBtn');
    if (pb) pb.addEventListener('click', function () {
        pb.disabled = true;
        call('/panel/super-admin/ayarlar/push-test', {}, document.getElementById('ssTestPushRes')).then(function () { pb.disabled = false; });
    });
})();
</script>
