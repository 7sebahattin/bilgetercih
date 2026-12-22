<?php
/**
 * Öğrenci kartı → Sözleşme sekmesi (v68, kullanıcı kararı)
 * Kurumun «ÖĞRENCİ KAYIT SÖZLEŞMESİ» kâğıdı sistemdeki verilerle doldurulur; burada özet + eksik alanlar,
 * çıktı `/panel/ogrenci/{id}/sozlesme/yazdir` (A4 tek sayfa). İmzalı sözleşme yükleme kartı kaldırıldı
 * (uçlar ve eski yüklemeler durur, ekranda gösterilmez).
 * Beklenen: $fin (contractDoc = StudentContract::load), $student, $base, $editOpenAttr, $canUpdate
 */
$h   = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$sid = (int) $student['id'];
$cd  = $fin['contractDoc'] ?? null;
$printUrl = $base . '/panel/ogrenci/' . $sid . '/sozlesme/yazdir';
?>

<div class="card card-head-color head-burgundy fin-doc-card">
    <div class="card-header">
        <h2 class="card-title">Öğrenci Kayıt Sözleşmesi<?= $fin['termName'] ? ' · ' . $h($fin['termName']) : '' ?></h2>
    </div>
    <div class="card-body">
        <?php if (!$cd): ?>
            <p class="text-muted" style="margin:0">Sözleşme bilgileri okunamadı.</p>
        <?php else:
            $missing = StudentContract::missing($cd);
            $val = static function (string $v) use ($h): string {
                return $v !== '' ? $h($v) : '<span class="ct-miss">eksik</span>';
            };
            $season = [];
            if ($cd['season']['yaz']) $season[] = 'YAZ';
            if ($cd['season']['kis']) $season[] = 'KIŞ';
            $left = [
                'TC No'            => $cd['student']['tc'],
                'Ad Soyad'         => $cd['student']['name'],
                'Doğum Tarihi'     => $cd['student']['birth_date'],
                'Anne Adı'         => $cd['student']['anne'],
                'Baba Adı'         => $cd['student']['baba'],
                'Öğrenci Telefonu' => $cd['student']['phone'],
                'Okulu'            => $cd['student']['school'],
                'Sınıfı / Alan'    => $cd['student']['grade'],
            ];
            $right = [
                'Yakınlığı'      => $cd['guardian']['relation'],
                'Veli TC No'     => $cd['guardian']['tc'],
                'Veli Ad Soyad'  => $cd['guardian']['name'],
                'Veli Telefon'   => $cd['guardian']['phone'],
                'Veli Telefon 2' => $cd['guardian']['phone2'],
                'Adres'          => $cd['guardian']['address'],
                'Dönem'          => $season ? implode(' + ', $season) : '',
                'Tarih'          => $cd['date'],
            ];
        ?>
        <div class="ct-actions">
            <?php if (PermissionCatalog::allows('finance_contract_print')): ?>
            <a href="<?= $h($printUrl) ?>?otomatik=1" target="_blank" rel="noopener" class="btn btn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                Sözleşmeyi yazdır
            </a>
            <a href="<?= $h($printUrl) ?>" target="_blank" rel="noopener" class="btn btn-secondary">Önizle</a>
            <?php endif; ?>
            <?php if ($missing && !empty($canUpdate)): ?>
            <a href="<?= $base ?>/panel/ogrenci/<?= $sid ?>/duzenle" class="btn btn-secondary"<?= $editOpenAttr ?? '' ?>>Eksikleri tamamla</a>
            <?php endif; ?>
        </div>

        <?php if ($missing): ?>
        <div class="ct-warn">
            <strong>Boş kalacak alanlar:</strong> <?= $h(implode(', ', $missing)) ?>.
            <span class="ct-warn-hint">Çıktıda bu satırlar boş basılır, elle doldurulabilir. Öğrenci bilgileri «Düzenle», ücret ve taksitler Finans sekmesinden tamamlanır; Dönem, Kurs Tipi'nden (YAZ / KIŞ) okunur.</span>
        </div>
        <?php endif; ?>

        <div class="ct-grid">
            <dl class="ct-list">
                <?php foreach ($left as $k => $v): ?>
                <div class="ct-row"><dt><?= $h($k) ?></dt><dd><?= $val((string) $v) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <dl class="ct-list">
                <?php foreach ($right as $k => $v): ?>
                <div class="ct-row"><dt><?= $h($k) ?></dt><dd><?= ($k === 'Veli Telefon 2' && $v === '') ? '<span class="text-muted">— (2. veli yok)</span>' : $val((string) $v) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </div>

        <div class="ct-fees">
            <div class="ct-fee"><span>Kaynak Bedeli</span><strong><?= $cd['fee']['kaynak'] !== '' ? $h($cd['fee']['kaynak']) : '<span class="text-muted">—</span>' ?></strong></div>
            <div class="ct-fee"><span>Kurs Ücreti</span><strong><?= $val($cd['fee']['kurs']) ?></strong>
                <?php $yazB = $fin['contract']['yaz_bedeli'] ?? null;
                if ($yazB !== null && $cd['fee']['fee_value'] !== null):
                    $kisB = max(0, (float) $cd['fee']['fee_value'] - (float) ($cd['fee']['kaynak_value'] ?? 0) - (float) $yazB); ?>
                <small class="text-muted">Yaz <?= $h(FinanceV2::money((float) $yazB)) ?> · Kış <?= $h(FinanceV2::money($kisB)) ?></small>
                <?php endif; ?></div>
            <div class="ct-fee"><span>Taksit Sayısı</span><strong><?= $val($cd['fee']['installments']) ?></strong></div>
            <div class="ct-fee"><span>Toplam Tutar</span><strong><?= $val($cd['fee']['total']) ?></strong></div>
        </div>
        <?php
        $kSrc    = $cd['fee']['kaynak_source'];
        $kBurs   = $cd['fee']['burs_kaynak'];
        $kCanEdit = ($fin['can']['create'] || $fin['can']['update']) && !empty($fin['kaynakReady'])
                    && $cd['fee']['fee_value'] !== null && empty($fin['closed']);
        $kVal    = $cd['fee']['kaynak_value'];
        ?>
        <?php if ($cd['fee']['kaynak_problem'] !== ''): ?>
        <div class="ct-warn" style="margin-top:.75rem"><?= $h($cd['fee']['kaynak_problem']) ?></div>
        <?php endif; ?>
        <div class="ct-kaynak">
            <div class="ct-kaynak-info">
                <strong>Kaynak Bedeli</strong>
                <span class="text-muted">
                    <?php if ($kSrc === 'kayit'): ?>Kaydedilmiş değer.<?php if ($kBurs !== null): ?> Bursluluk YAYIN Ücreti: <?= $h(FinanceV2::money($kBurs)) ?>.<?php endif; ?>
                    <?php elseif ($kSrc === 'bursluluk'): ?>Bursluluk kaydındaki YAYIN Ücreti'nden geldi; değiştirip kaydedebilirsiniz.
                    <?php else: ?>Bursluluk kaydı bulunamadı; elle girin. Boş kalırsa sözleşmede boş basılır.<?php endif; ?>
                    Ücret = Kaynak + Kurs: Kurs Ücreti = Ücret − Kaynak, Toplam Tutar = Ücret. Ücret ve taksit planı değişmez.
                </span>
            </div>
            <?php if ($kCanEdit): ?>
            <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/sozlesme/kaynak" class="ct-kaynak-form">
                <?= CSRF::field() ?>
                <input type="text" inputmode="decimal" data-money="lira" name="kaynak_bedeli" class="form-control"
                       value="<?= $kVal !== null ? $h(number_format((float) $kVal, 2, ',', '.')) : '' ?>" aria-label="Kaynak Bedeli">
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </form>
            <?php elseif ($cd['fee']['fee_value'] === null): ?>
            <span class="text-muted">Önce Finans sekmesinde Ücret girin.</span>
            <?php elseif (empty($fin['kaynakReady'])): ?>
            <span class="text-muted">Kaydetmek için Migrasyon Merkezi'nde «Öğrenci Kayıt Sözleşmesi» kartı çalıştırılmalı.</span>
            <?php endif; ?>
        </div>
        <p class="form-hint" style="margin:.75rem 0 0">
            Taksit Sayısı peşinat hariç taksit satırlarıdır. Tarih, öğrencinin sisteme ilk kaydedildiği gündür.
            TC ve telefonlar imzalı evrak olduğu için maskesiz basılır; sayfa finans PIN'i ile korunur.
        </p>
        <?php endif; ?>
    </div>
</div>
