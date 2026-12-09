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
