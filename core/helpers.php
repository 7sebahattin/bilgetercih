<?php
/**
 * Global Yardımcı Fonksiyonlar
 */

/**
 * PHP'nin date() fonksiyonu gibi çalışır ama ay ve gün adlarını Türkçe verir.
 *
 * Desteklenen format karakterleri:
 *   F  → Ocak, Şubat, Mart ...
 *   M  → Oca, Şub, Mar ...
 *   l  → Pazartesi, Salı, Çarşamba ...
 *   D  → Pzt, Sal, Çar ...
 *
 * Diğer tüm karakterler PHP date() ile işlenir.
 *
 * Kullanım:
 *   date_tr('M Y')           → "Nis 2026"
 *   date_tr('F Y', $ts)      → "Nisan 2026"
 *   date_tr('d F Y')         → "01 Nisan 2026"
 */
function date_tr(string $format, ?int $timestamp = null): string
{
    $ts = $timestamp ?? time();

    $ayTam  = ['', 'Ocak','Şubat','Mart','Nisan','Mayıs','Haziran',
                   'Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
    $ayKisa = ['', 'Oca','Şub','Mar','Nis','May','Haz',
                   'Tem','Ağu','Eyl','Eki','Kas','Ara'];
    $gunTam  = ['Pazar','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi'];
    $gunKisa = ['Paz','Pzt','Sal','Çar','Per','Cum','Cmt'];

    $ay  = (int) date('n', $ts);
    $gun = (int) date('w', $ts);

    // Önce PHP date() ile işle, sonra İngilizce ay/gün adlarını Türkçeyle değiştir
    $result = date($format, $ts);

    // F → Tam ay adı
    if (str_contains($format, 'F')) {
        $result = str_replace(date('F', $ts), $ayTam[$ay], $result);
    }
    // M → Kısa ay adı
    if (str_contains($format, 'M')) {
        $result = str_replace(date('M', $ts), $ayKisa[$ay], $result);
    }
    // l → Tam gün adı
    if (str_contains($format, 'l')) {
        $result = str_replace(date('l', $ts), $gunTam[$gun], $result);
    }
    // D → Kısa gün adı
    if (str_contains($format, 'D')) {
        $result = str_replace(date('D', $ts), $gunKisa[$gun], $result);
    }

    return $result;
}

/**
 * İşlem zamanı: «12.12.2026 17:28» (v33, kullanıcı kararı).
 * Boş / sıfır / okunamayan değer için '' döner. Saat dilimi panelin dilimidir
 * (panel/index.php → Europe/Istanbul; MySQL oturumu da aynı farka çekilir).
 */
function dt_tr(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '' || str_starts_with($value, '0000-00-00')) {
        return '';
    }
    $ts = strtotime($value);
    return $ts === false ? '' : date('d.m.Y H:i', $ts);
}

/**
 * Bir işlemin tarih + saati. $date işlemin iş tarihi (DATE kolonu: ödeme/iade/kasa günü),
 * $createdAt kaydın oluşturulma anı (DATETIME). İş tarihi kayıt günüyle aynıysa ya da
 * iş tarihi yoksa «12.12.2026 17:28»; işlem geçmiş/ileri bir güne girildiyse
 * «10.12.2026 (kayıt 12.12.2026 17:28)». Saat bilgisi yoksa yalnız tarih.
 */
function op_stamp(?string $date, ?string $createdAt): string
{
    $date = trim((string) $date);
    $at   = dt_tr($createdAt);
    if ($date === '' || str_starts_with($date, '0000-00-00')) {
        return $at;
    }
    $dts = strtotime($date);
    if ($dts === false) {
        return $at;
    }
    $day = date('d.m.Y', $dts);
    if ($at === '') {
        return $day;
    }
    // İş tarihinin kendisi saat taşıyorsa (DATETIME) onu göster
    if (preg_match('/\d{2}:\d{2}/', $date) && date('H:i', $dts) !== '00:00') {
        return date('d.m.Y H:i', $dts);
    }
    return substr($at, 0, 10) === $day ? $at : $day . ' (kayıt ' . $at . ')';
}

/**
 * Tutar kutusundan gelen metni sayıya çevirir (v35). Tutar kutuları yazarken
 * «10.000,00» biçimindedir; eski biçimler de okunur:
 *   «10.000,00» · «10.000» · «10000» · «10000,5» · «10,000.50» · «₺ 1.500» → float
 * Nokta binlik, virgül kuruş ayırıcısıdır. Okunamayan / boş değer 0 olur.
 * Sonuç 2 haneye yuvarlanır; tam lira kuralı olan finans v2 alanları
 * FinanceV2::parseLira() kullanır (aynı biçimleri okur, tam liraya yuvarlar).
 */
function money_in(mixed $value): float
{
    if (is_int($value) || is_float($value)) {
        return round((float) $value, 2);
    }
    $s = str_replace([' ', "\u{00A0}", '₺', 'TL', 'tl'], '', trim((string) $value));
    if ($s === '') {
        return 0.0;
    }
    $neg = str_starts_with($s, '-');
    $s   = ltrim($s, '-');
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d*)?$/', $s)) {          // 10.000 / 10.000,50
        $s = str_replace(['.', ','], ['', '.'], $s);
    } elseif (preg_match('/^\d+,\d*$/', $s)) {                      // 10000,5
        $s = str_replace(',', '.', $s);
    } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {    // 10,000.50
        $s = str_replace(',', '', $s);
    }
    $s = rtrim($s, '.');
    if (!is_numeric($s)) {
        return 0.0;
    }
    return round(($neg ? -1 : 1) * (float) $s, 2);
}

/**
 * 11 haneli TC Kimlik Numarasını KVKK uyumlu maskeler (v59): 12345678901 → 123******01
 */
function mask_tc(?string $tc): string
{
    $raw = trim((string) $tc);
    if ($raw === '') {
        return '';
    }
    $d = preg_replace('/\D+/', '', $raw);
    if ($d === '') {
        return '';
    }
    if (strlen($d) < 6) {
        return str_repeat('*', strlen($d));
    }
    return substr($d, 0, 3) . str_repeat('*', strlen($d) - 5) . substr($d, -2);
}

/**
 * TC Kimlik No görüntüleme (v59): öğrenci ekleme/düzenleme yetkisi varsa tam, yoksa 123******45 maskeli.
 */
function tc_display(?string $tc, ?bool $allowFull = null): string
{
    $raw = trim((string) $tc);
    if ($raw === '') {
        return '';
    }
    $full = $allowFull ?? (class_exists('Auth', false) && Auth::canViewFullTc());
    return $full ? $raw : mask_tc($raw);
}

/**
 * Devam oranı (v82, tek formül): geç gelen öğrenci derstedir, katılmış sayılır. Kayıt yoksa null.
 */
function attendance_rate(int|string|null $present, int|string|null $late, int|string|null $total, int $decimals = 0): int|float|null
{
    if ((int) $total <= 0) {
        return null;
    }
    $r = round(((int) $present + (int) $late) / (int) $total * 100, $decimals);
    return $decimals === 0 ? (int) $r : $r;
}
