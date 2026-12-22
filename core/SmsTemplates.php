<?php
/**
 * SmsTemplates — hazır SMS / WhatsApp şablonları ve alan düğmeleri (v95, kullanıcı kararı).
 *
 * Kullanıcı süslü parantezli kodu elle yazmaz: ekranda VARS etiketleriyle düğme görür, düğme kodu imlece ekler.
 * auto=true alanları gönderimde alıcıya göre sistem doldurur; auto=false alanlarını gönderen kişi gönderim ekranında bir kez yazar.
 */
final class SmsTemplates
{
    /** kod => [düğme adı, örnek değer, sistem doldurur mu] */
    public const VARS = [
        'veli'    => ['Veli adı', 'AYŞE YILMAZ', true],
        'ogrenci' => ['Öğrenci adı', 'ALİ YILMAZ', true],
        'sinif'   => ['Sınıf', '12-A', true],
        'kurum'   => ['Kurum adı', 'Bilge Tercih', true],
        'tarih'   => ['Bugünün tarihi', '22.12.2026', true],
        'gun'     => ['Gün', 'Cumartesi', false],
        'saat'    => ['Saat', '14:00', false],
        'ders'    => ['Ders', 'Matematik', false],
        'sinav'   => ['Sınav adı', 'TYT Deneme 3', false],
        'sonuc'   => ['Sonuç / puan', '86,25 net', false],
        'tutar'   => ['Tutar', '5.000 TL', false],
    ];

    /** Yalnız sistemin kullandığı şablonlar (silinmez) ve ek alanları. */
    public const SYSTEM = ['announcement' => ['baslik' => ['Duyuru başlığı', 'Veli toplantısı', true], 'icerik' => ['Duyuru metni', 'Cumartesi 14:00\'te toplantımız var.', true]]];

    /** Varsayılan şablonlar: slug => [ad, metin]. Kart yalnız eksik olanı ekler, var olanı değiştirmez. */
    public const DEFAULTS = [
        'announcement'       => ['Duyuru', '{baslik}: {icerik} - {kurum}'],
        'bt_devamsizlik'     => ['Devamsızlık bildirimi', 'Sayın {veli}, öğrencimiz {ogrenci} {tarih} tarihinde derse katılmamıştır. Bilginize. {kurum}'],
        'bt_gec_kalma'       => ['Geç kalma', 'Sayın {veli}, öğrencimiz {ogrenci} {tarih} tarihinde derse geç kalmıştır. Bilginize. {kurum}'],
        'bt_cok_devamsizlik' => ['Devamsızlık uyarısı', 'Sayın {veli}, öğrencimiz {ogrenci} için devamsızlık sayısı artmıştır. Görüşmek için bizi arayınız. {kurum}'],
        'bt_veli_toplantisi' => ['Veli toplantısı', 'Sayın {veli}, veli toplantımız {gun} saat {saat} kurumumuzda yapılacaktır. Katılımınızı bekleriz. {kurum}'],
        'bt_gorusme'         => ['Görüşmeye davet', 'Sayın {veli}, {ogrenci} ile ilgili görüşmek üzere sizi {gun} saat {saat} kurumumuza bekliyoruz. {kurum}'],
        'bt_odeme_hatirlat'  => ['Ödeme hatırlatma', 'Sayın {veli}, {ogrenci} için {tutar} tutarındaki taksit ödemenizi hatırlatır, iyi günler dileriz. {kurum}'],
        'bt_odeme_gecikme'   => ['Geciken ödeme', 'Sayın {veli}, {ogrenci} için ödeme tarihi geçmiş taksitiniz bulunmaktadır. Bilgi için bizi arayabilirsiniz. {kurum}'],
        'bt_odeme_tesekkur'  => ['Ödeme teşekkürü', 'Sayın {veli}, ödemeniz alınmıştır. Teşekkür ederiz. {kurum}'],
        'bt_sinav_hatirlat'  => ['Sınav hatırlatma', '{sinav} {gun} saat {saat} yapılacaktır. Öğrencimiz {ogrenci} için başarılar dileriz. {kurum}'],
        'bt_sinav_sonuc'     => ['Sınav sonucu', 'Sayın {veli}, {ogrenci} {sinav} sonucu: {sonuc}. {kurum}'],
        'bt_etut'            => ['Etüt daveti', 'Sayın {veli}, {ogrenci} için {gun} saat {saat} {ders} etüdü planlanmıştır. {kurum}'],
        'bt_ders_iptal'      => ['Ders iptali / değişikliği', '{sinif} sınıfının {gun} günkü {ders} dersi yapılmayacaktır. Yeni saat ayrıca bildirilecektir. {kurum}'],
        'bt_tatil'           => ['Tatil bilgisi', 'Sayın {veli}, kurumumuz {gun} günü kapalıdır. Dersler sonraki gün devam edecektir. {kurum}'],
        'bt_hosgeldin'       => ['Hoş geldiniz', 'Sayın {veli}, {ogrenci} aramıza katıldı. Bizi tercih ettiğiniz için teşekkür ederiz. {kurum}'],
        'bt_kayit_yenileme'  => ['Kayıt yenileme', 'Sayın {veli}, {ogrenci} için yeni dönem kayıt yenileme işlemleri başlamıştır. Bilgi için sizi bekliyoruz. {kurum}'],
        'bt_bayram'          => ['Bayram kutlaması', 'Sayın {veli}, bayramınızı en içten dileklerimizle kutlarız. {kurum}'],
        'bt_genel'           => ['Genel bilgilendirme', 'Sayın {veli}, '],
    ];

    /** @return array<string,array{0:string,1:string,2:bool}> şablonda kullanılabilen alanlar */
    public static function vars(string $slug = ''): array
    {
        return (self::SYSTEM[$slug] ?? []) + ($slug !== '' && isset(self::SYSTEM[$slug]) ? ['kurum' => self::VARS['kurum']] : self::VARS);
    }

    /** Metindeki {alan} kodları. @return string[] */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{([^{}\s]{1,30})\}/u', $text, $m);
        return array_values(array_unique($m[1]));
    }

    /** Tanınmayan kodlar (kaydederken uyarı). @return string[] */
    public static function unknown(string $text, string $slug = ''): array
    {
        return array_values(array_diff(self::placeholders($text), array_keys(self::vars($slug)), array_keys(self::VARS)));
    }

    /** Alanları doldurur; değerin içindeki süslü parantez yeniden yorumlanmaz. */
    public static function fill(string $text, array $values): string
    {
        $map = [];
        foreach ($values as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }
        return $map ? strtr($text, $map) : $text;
    }

    /** Doldurduktan sonra boş kalan alan var mı? @return string[] boş alan kodları */
    public static function missing(string $text, array $values): array
    {
        return array_values(array_filter(self::placeholders($text),
            static fn (string $p): bool => trim((string) ($values[$p] ?? '')) === ''));
    }

    public static function label(string $code): string
    {
        return self::VARS[$code][0] ?? '{' . $code . '}';
    }

    /** Eksik varsayılan şablonları ekler; var olana dokunmaz. */
    public static function seed(\PDO $db): int
    {
        $have  = array_flip(array_map('strval', $db->query('SELECT slug FROM sms_templates')->fetchAll(\PDO::FETCH_COLUMN)));
        $added = 0;
        foreach (self::DEFAULTS as $slug => [$label, $body]) {
            if (!isset($have[$slug])) {
                self::insert($db, $slug, $label, $body, null, 1);
                $added++;
            }
        }
        return $added;
    }

    public static function insert(\PDO $db, string $slug, string $label, string $body, ?string $wpBody, int $active): int
    {
        $db->prepare('INSERT INTO sms_templates (slug, label, sms_body, wp_body, is_active) VALUES (?, ?, ?, ?, ?)')
            ->execute([$slug, $label, $body, $wpBody, $active]);
        return (int) $db->lastInsertId();
    }

    /**
     * Alıcı listesi: phone, veli, ogrenci, sinif. Aynı veli iki çocuğu için iki satır olur;
     * aynı numaraya aynı metin messages() içinde teke iner.
     * @param string $target all_parents | class_{id}
     */
    public static function audience(\PDO $db, string $target): array
    {
        $class = str_starts_with($target, 'class_') ? (int) substr($target, 6) : 0;
        if ($target !== 'all_parents' && $class <= 0) {
            return [];
        }
        $enr = $class
            ? "JOIN class_enrollments ce ON ce.student_id = s.id AND ce.left_at IS NULL AND ce.class_id = {$class}"
            : 'LEFT JOIN class_enrollments ce ON ce.id = (SELECT MAX(x.id) FROM class_enrollments x WHERE x.student_id = s.id AND x.left_at IS NULL)';
        $join = $class ? 'JOIN' : 'LEFT JOIN';
        return $db->query("
            SELECT g.phone, CONCAT(g.first_name, ' ', g.last_name) AS veli,
                   CONCAT(s.first_name, ' ', s.last_name) AS ogrenci, cl.name AS sinif
            FROM users g
            JOIN roles r ON r.id = g.role_id AND r.name = 'veli'
            {$join} student_guardian_links sgl ON sgl.guardian_id = g.id
            {$join} users s ON s.id = sgl.student_id AND s.status = 'active'
            {$enr}
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE g.status = 'active' AND g.phone IS NOT NULL AND g.phone <> ''
            ORDER BY g.first_name, g.last_name, g.id")->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Alıcı başına doldurulmuş mesajlar. Alanı doldurulamayan alıcı atlanır (yarım mesaj gitmez).
     * @return array{messages:array<int,array{phone:string,message:string}>,skipped:int,blank:string[]}
     */
    public static function messages(string $text, array $audience, array $common): array
    {
        $out = $seen = $blank = [];
        $phones = $bad = [];
        foreach ($audience as $a) {
            $values = array_merge($common, array_filter(
                ['veli' => $a['veli'] ?? '', 'ogrenci' => $a['ogrenci'] ?? '', 'sinif' => $a['sinif'] ?? ''],
                static fn ($v): bool => trim((string) $v) !== ''));
            $miss = self::missing($text, $values);
            if ($miss) {
                $blank = array_merge($blank, $miss);
                $bad[$a['phone']] = true;
                continue;
            }
            $msg = self::fill($text, $values);
            $phones[$a['phone']] = true;
            if (!isset($seen[$a['phone'] . "\0" . $msg])) {
                $seen[$a['phone'] . "\0" . $msg] = true;
                $out[] = ['phone' => (string) $a['phone'], 'message' => $msg];
            }
        }
        return ['messages' => $out, 'skipped' => count(array_diff_key($bad, $phones)), 'blank' => array_values(array_unique($blank))];
    }
}
