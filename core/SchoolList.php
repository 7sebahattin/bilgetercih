<?php
/**
 * Okul listesi (v44) — «Okul Adı» kutularında yazdıkça öneri, listede yoksa «Ekle».
 *
 * Tablo `schools` (ana veritabanı) yalnızca Süper Admin → Migrasyon Merkezi → «Okul Listesi»
 * kartı (`school_list`) ile oluşturulur; kart MEB listesindeki Antalya / Manavgat okullarını
 * (SEED) ekler. Kod kendiliğinden tablo açmaz; tablo yokken öneri listesi görünmez ve okul adı
 * eskisi gibi serbest yazılır.
 *
 * Okul adı öğrenci kaydında yine serbest metin olarak tutulur (student_profiles.school_name,
 * bursluluk_applications.okul_adi); bu tablo yalnızca öneri kaynağıdır, eski kayıtlarla
 * eşleştirme yapılmaz. Adlar Türkçe BÜYÜK HARF saklanır.
 *
 * Kaynak: github.com/dalgali/MEB-okul-listesi (31.08.2026 çekimi), il = Antalya, ilçe = Manavgat.
 */

final class SchoolList
{
    public const TABLE    = 'schools';
    public const SEED_IL   = 'ANTALYA';
    public const SEED_ILCE = 'MANAVGAT';
    public const MIN_LEN  = 3;
    public const MAX_LEN  = 150;

    /** [MEB kurum kodu, okul adı, okul türü (adına göre tahmin)] — Antalya / Manavgat */
    public const SEED = [
        ['702818', 'Ali İhsan Barut İlkokulu', 'İlkokul'],
        ['702841', 'Altınkaya İlkokulu', 'İlkokul'],
        ['702804', 'Atatürk İlkokulu', 'İlkokul'],
        ['708829', 'Atatürk Ortaokulu', 'Ortaokul'],
        ['750370', 'Ayşe-Rıza Kasapoğlu Kız Anadolu İmam Hatip Lisesi', 'Anadolu İmam Hatip Lisesi'],
        ['702827', 'Belenobası İlkokulu', 'İlkokul'],
        ['708643', 'Belenobası Ortaokulu', 'Ortaokul'],
        ['753488', 'Bereket İlkokulu', 'İlkokul'],
        ['753489', 'Bereket Ortaokulu', 'Ortaokul'],
        ['705111', 'Beşkonak İlkokulu', 'İlkokul'],
        ['768776', 'Beşkonak İmam Hatip Ortaokulu', 'İmam Hatip Ortaokulu'],
        ['748143', 'Beşkonak Yatılı Bölge Ortaokulu', 'Ortaokul'],
        ['702845', 'Beydiğin İlkokulu', 'İlkokul'],
        ['702801', 'Borsa İstanbul İlkokulu', 'İlkokul'],
        ['702847', 'Bucak Şeyhler İlkokulu', 'İlkokul'],
        ['702848', 'Burmahan İlkokulu', 'İlkokul'],
        ['702849', 'Cenger İlkokulu', 'İlkokul'],
        ['970971', 'Çağlayan Anadolu Lisesi', 'Anadolu Lisesi'],
        ['772373', 'Çağlayan Anaokulu', 'Anaokulu'],
        ['702803', 'Çağlayan İlkokulu', 'İlkokul'],
        ['708742', 'Çağlayan Ortaokulu', 'Ortaokul'],
        ['702829', 'Çakış Şehit Mustafa Şen İlkokulu', 'İlkokul'],
        ['708635', 'Çakış Şehit Mustafa Şen Ortaokulu', 'Ortaokul'],
        ['702830', 'Çardak Şehit Piyade Uzman Çavuş Mustafa Uysal İlkokulu', 'İlkokul'],
        ['708627', 'Çardak Şehit Piyade Uzman Çavuş Mustafa Uysal Ortaokulu', 'Ortaokul'],
        ['702831', 'Çavuşköy İlkokulu', 'İlkokul'],
        ['708630', 'Çavuşköy Ortaokulu', 'Ortaokul'],
        ['702813', 'Çeltikci İlkokulu', 'İlkokul'],
        ['708690', 'Çeltikci Ortaokulu', 'Ortaokul'],
        ['773615', 'Çeltikçi Anaokulu', 'Anaokulu'],
        ['761961', 'Çeltikçi İmam Hatip Ortaokulu', 'İmam Hatip Ortaokulu'],
        ['746932', 'Çolaklı Anaokulu', 'Anaokulu'],
        ['702814', 'Çolaklı İlkokulu', 'İlkokul'],
        ['761962', 'Çolaklı Yahya Kurt İmam Hatip Ortaokulu', 'İmam Hatip Ortaokulu'],
        ['708681', 'Çolaklı Yahya Kurt Ortaokulu', 'Ortaokul'],
        ['758865', 'Değirmenli İlkokulu', 'İlkokul'],
        ['760020', 'Değirmenli Ortaokulu', 'Ortaokul'],
        ['702828', 'Denizyaka İlkokulu', 'İlkokul'],
        ['708640', 'Denizyaka Ortaokulu', 'Ortaokul'],
        ['702852', 'Doğançam İlkokulu', 'İlkokul'],
        ['702833', 'Dolbazlar İlkokulu', 'İlkokul'],
        ['708618', 'Dolbazlar Ortaokulu', 'Ortaokul'],
        ['748590', 'Dr.Hüseyin Vural Özel Eğitim İlkokulu', 'İlkokul'],
        ['748593', 'Dr.Hüseyin Vural Özel Eğitim Meslek Okulu', 'Özel Eğitim Kurumu'],
        ['748591', 'Dr.Hüseyin Vural Özel Eğitim Ortaokulu', 'Ortaokul'],
        ['702853', 'Düzağaç İlkokulu', 'İlkokul'],
        ['761707', 'Ertuğrul Gazi Anadolu İmam Hatip Lisesi', 'Anadolu İmam Hatip Lisesi'],
        ['702815', 'Evrenseki Ahmet Köseoğlu İlkokulu', 'İlkokul'],
        ['708679', 'Evrenseki Ahmet Köseoğlu Ortaokulu', 'Ortaokul'],
        ['762114', 'Fatih Sultan Mehmet Anadolu Lisesi', 'Anadolu Lisesi'],
        ['750328', 'Fatma Temel Turhan Anadolu Lisesi', 'Anadolu Lisesi'],
        ['702826', 'Gebece İlkokulu', 'İlkokul'],
        ['759626', 'Gevher Nesibe Özel Eğitim Uygulama Okulu II. Kademe', 'Özel Eğitim Kurumu'],
        ['759625', 'Gevher Nesibe Özel Eğitim Uygulama Okulu I. Kademe', 'Özel Eğitim Kurumu'],
        ['760141', 'Gül Salih Şenli İlkokulu', 'İlkokul'],
        ['702834', 'Gündoğdu Düriye Duran İlkokulu', 'İlkokul'],
        ['708612', 'Gündoğdu Düriye Duran Ortaokulu', 'Ortaokul'],
        ['708731', 'Hacı Sultan Mehmet Kara Ortaokulu', 'Ortaokul'],
        ['758776', 'Hacı Şayeste-Mustafa Güneş Anaokulu', 'Anaokulu'],
        ['758775', 'Hacı Şayeste-Mustafa Güneş Ortaokulu', 'Ortaokul'],
        ['702859', 'Hatıplar İlkokulu', 'İlkokul'],
        ['972446', 'Hatice Sezer Anadolu Lisesi', 'Anadolu Lisesi'],
        ['775452', 'Hatipler İstiklâl Ortaokulu', 'Ortaokul'],
        ['763609', 'Havva Bayaz Anaokulu', 'Anaokulu'],
        ['758466', 'Hayme Hatun Anaokulu', 'Anaokulu'],
        ['770470', 'Hüseyin Görkem Göksoy Anaokulu', 'Anaokulu'],
        ['767012', 'Ilıca Gülsüm-Ramazan Öz Anadolu Lisesi', 'Anadolu Lisesi'],
        ['702816', 'Ilıca İlkokulu', 'İlkokul'],
        ['702817', 'Ilıca Mehmet Ali Karamancı İlkokulu', 'İlkokul'],
        ['708672', 'Ilıca Ortaokulu', 'Ortaokul'],
        ['749271', 'Iraz-Düriye Duran Anadolu Lisesi', 'Anadolu Lisesi'],
        ['702861', 'Karabucak İlkokulu', 'İlkokul'],
        ['702863', 'Karabük İlkokulu', 'İlkokul'],
        ['702824', 'Karacalar Fatma Pakize Turhan İlkokulu', 'İlkokul'],
        ['708658', 'Karacalar Fatma Pakize Turhan Ortaokulu', 'Ortaokul'],
        ['702811', 'Kemer Turgut Şen İlkokulu', 'İlkokul'],
        ['702866', 'Kırkkavak İlkokulu', 'İlkokul'],
        ['702823', 'Kızılağaç Ünal Akpınar İlkokulu', 'İlkokul'],
        ['708664', 'Kızılağaç Ünal Akpınar Ortaokulu', 'Ortaokul'],
        ['702867', 'Kızıldağ Çorak İlkokulu', 'İlkokul'],
        ['752128', 'Kızıldağ İlkokulu', 'İlkokul'],
        ['702835', 'Kızılot Ahmet Yaşar İlkokulu', 'İlkokul'],
        ['708606', 'Kızılot Ahmet Yaşar Ortaokulu', 'Ortaokul'],
        ['702806', 'Küçük Hasan İlkokulu', 'İlkokul'],
        ['124999', 'Manavgat Anadolu İmam Hatip Lisesi', 'Anadolu İmam Hatip Lisesi'],
        ['280925', 'Manavgat Anadolu Lisesi', 'Anadolu Lisesi'],
        ['966112', 'Manavgat Anaokulu', 'Anaokulu'],
        ['766169', 'Manavgat Bilim ve Sanat Merkezi', 'Bilim ve Sanat Merkezi'],
        ['377854', 'Manavgat Borsa İstanbul Ticaret Mesleki ve Teknik Anadolu Lisesi', 'Mesleki ve Teknik Anadolu Lisesi'],
        ['824133', 'Manavgat Evliya Çelebi Turizm Mesleki ve Teknik Anadolu Lisesi', 'Mesleki ve Teknik Anadolu Lisesi'],
        ['964327', 'Manavgat F. Yılmaz Sezer Turizm Mesleki ve Teknik Anadolu Lisesi', 'Mesleki ve Teknik Anadolu Lisesi'],
        ['125011', 'Manavgat Halk Eğitimi Merkezi', 'Halk Eğitimi Merkezi'],
        ['758436', 'Manavgat Ilıca Anaokulu', 'Anaokulu'],
        ['964287', 'Manavgat Kemer Fatma Turgut Şen Anadolu Lisesi', 'Anadolu Lisesi'],
        ['124963', 'Manavgat Lisesi', 'Lise'],
        ['374671', 'Manavgat Mesleki Eğitim Merkezi', 'Mesleki Eğitim Merkezi'],
        ['124975', 'Manavgat Mesleki ve Teknik Anadolu Lisesi', 'Mesleki ve Teknik Anadolu Lisesi'],
        ['970601', 'Manavgat Rehberlik ve Araştırma Merkezi', 'Rehberlik ve Araştırma Merkezi'],
        ['758326', 'Manavgat Rukiye-Raşit Meşhur Mesleki ve Teknik Anadolu Lisesi', 'Mesleki ve Teknik Anadolu Lisesi'],
        ['974833', 'Manavgat Taşağıl Anadolu Lisesi', 'Anadolu Lisesi'],
        ['971839', 'Manavgat Ticaret ve Sanayi Odası Denizcilik Mesleki ve Teknik Anadolu Lisesi', 'Mesleki ve Teknik Anadolu Lisesi'],
        ['762091', 'Manavgat 15 Temmuz Şehitler İmam Hatip Ortaokulu', 'İmam Hatip Ortaokulu'],
        ['767157', 'Mehmet Akif Ersoy Anadolu Lisesi', 'Anadolu Lisesi'],
        ['702836', 'Mehmet Bozkurt İlkokulu', 'İlkokul'],
        ['761963', 'Mehmet Bozkurt İmam Hatip Ortaokulu', 'İmam Hatip Ortaokulu'],
        ['708598', 'Mehmet Bozkurt Ortaokulu', 'Ortaokul'],
        ['772279', 'Milli Egemenlik Anaokulu', 'Anaokulu'],
        ['745791', 'Milli Egemenlik İlkokulu', 'İlkokul'],
        ['708725', 'Milli Egemenlik Ortaokulu', 'Ortaokul'],
        ['708668', 'Mimar Sinan Ortaokulu', 'Ortaokul'],
        ['973906', 'Namık Karamancı Fen Lisesi', 'Fen Lisesi'],
        ['702837', 'Odaönü Çallıoğlu İlkokulu', 'İlkokul'],
        ['708592', 'Odaönü Çallıoğlu Ortaokulu', 'Ortaokul'],
        ['708719', 'Öğer Ortaokulu', 'Ortaokul'],
        ['702871', 'Örenşehir Yalışehir İlkokulu', 'İlkokul'],
        ['702810', 'Ramazan Tunç İlkokulu', 'İlkokul'],
        ['771266', 'Safiye Kübra Avcı Anaokulu', 'Anaokulu'],
        ['702838', 'Sağırin İlkokulu', 'İlkokul'],
        ['702873', 'Sağırin Kepez İlkokulu', 'İlkokul'],
        ['708562', 'Sağırin Ortaokulu', 'Ortaokul'],
        ['772277', 'Sarılar Anaokulu', 'Anaokulu'],
        ['702812', 'Sarılar İlkokulu', 'İlkokul'],
        ['974591', 'Seki Köseoğlu Anaokulu', 'Anaokulu'],
        ['702874', 'Sülek İlkokulu', 'İlkokul'],
        ['708694', 'Şehit Ahmet Ozan Şarlak Ortaokulu', 'Ortaokul'],
        ['714402', 'Şehit Mehmet Koparan Ortaokulu', 'Ortaokul'],
        ['760301', 'Şehit Uğur Yıldız İmam Hatip Ortaokulu', 'İmam Hatip Ortaokulu'],
        ['971737', 'Şelale Anadolu Lisesi', 'Anadolu Lisesi'],
        ['223074', 'Şule-Muzaffer Büyük Kız Mesleki ve Teknik Anadolu Lisesi', 'Mesleki ve Teknik Anadolu Lisesi'],
        ['702821', 'Taşağıl İlkokulu', 'İlkokul'],
        ['702798', 'Toros İlkokulu', 'İlkokul'],
        ['708754', 'Toros Ortaokulu', 'Ortaokul'],
        ['702877', 'Ulukapı Merkez İlkokulu', 'İlkokul'],
        ['702879', 'Ulukapı Sülek Şehit Halil İbrahim Mudul İlkokulu', 'İlkokul'],
        ['757683', 'Yavrudoğan İlkokulu', 'İlkokul'],
        ['757684', 'Yavrudoğan Ortaokulu', 'Ortaokul'],
        ['758967', 'Yavuz Sultan Selim İmam Hatip Ortaokulu', 'İmam Hatip Ortaokulu'],
        ['702884', 'Yaylaalan İlkokulu', 'İlkokul'],
        ['702839', 'Yeşilbağ Cumhuriyet İlkokulu', 'İlkokul'],
        ['708544', 'Yeşilbağ Cumhuriyet Ortaokulu', 'Ortaokul'],
        ['702795', 'Yunus Emre İlkokulu', 'İlkokul'],
        ['707995', 'Yunus Emre Ortaokulu', 'Ortaokul'],
        ['772278', '60. Yıl Anaokulu', 'Anaokulu'],
        ['702791', '60. Yıl İlkokulu', 'İlkokul'],
        ['706415', '60. Yıl Ortaokulu', 'Ortaokul'],
        ['772281', '75. Yıl Cumhuriyet Anaokulu', 'Anaokulu'],
        ['702793', '75. Yıl Cumhuriyet İlkokulu', 'İlkokul'],
        ['707000', '75. Yıl Cumhuriyet Ortaokulu', 'Ortaokul'],
    ];

    private static ?bool $ready = null;

    /** Tablo var mı? (information_schema; istek içinde bir kez) */
    public static function ready(\PDO $db): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            $st = $db->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
            $st->execute([self::TABLE]);
            return self::$ready = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            return self::$ready = false;
        }
    }

    public static function forget(): void
    {
        self::$ready = null;
    }

    /** Türkçe büyük harf, boşluklar tekleştirilir. */
    public static function upper(?string $s): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', (string) $s));
        if ($s === '') {
            return '';
        }
        if (class_exists('TrUpper')) {
            return TrUpper::text($s);
        }
        return mb_strtoupper(strtr($s, ['i' => 'İ', 'ı' => 'I']), 'UTF-8');
    }

    /** Karşılaştırma anahtarı: harf büyüklüğü ve Türkçe karakter farkı yok sayılır. */
    public static function fold(?string $s): string
    {
        $s = self::upper($s);
        $s = strtr($s, [
            'İ' => 'i', 'I' => 'i', 'Ş' => 's', 'Ğ' => 'g', 'Ü' => 'u', 'Ö' => 'o', 'Ç' => 'c',
            'Â' => 'a', 'Î' => 'i', 'Û' => 'u',
        ]);
        $s = mb_strtolower($s, 'UTF-8');
        $s = (string) preg_replace('/[^a-z0-9]+/u', ' ', $s);
        return trim((string) preg_replace('/\s+/', ' ', $s));
    }

    /** Aynı ilde/ilçede aynı adın tekrarını önleyen anahtar. */
    public static function nameHash(string $name, string $il, string $ilce): string
    {
        return sha1(self::fold($name) . '|' . self::fold($il) . '|' . self::fold($ilce));
    }

    /** Okul adı denetimi: hata metni ya da null. */
    public static function nameProblem(string $name): ?string
    {
        $len = mb_strlen($name, 'UTF-8');
        if ($len < self::MIN_LEN) {
            return 'Okul adı en az ' . self::MIN_LEN . ' karakter olmalı.';
        }
        if ($len > self::MAX_LEN) {
            return 'Okul adı en çok ' . self::MAX_LEN . ' karakter olabilir.';
        }
        if (self::fold($name) === '') {
            return 'Okul adı harf ya da rakam içermeli.';
        }
        return null;
    }

    /**
     * Öneri listesi (aktif okullar, Türkçe ada göre sıralı).
     *
     * @return list<array{n: string, i: string}> n = ad, i = ilçe
     */
    public static function names(\PDO $db): array
    {
        if (!self::ready($db)) {
            return [];
        }
        try {
            $rows = $db->query("SELECT name, ilce FROM " . self::TABLE . " WHERE is_active = 1 ORDER BY name LIMIT 5000")
                ->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['n' => (string) $r['name'], 'i' => (string) ($r['ilce'] ?? '')];
        }
        return $out;
    }

    /**
     * Elle okul ekler. Aynı il/ilçede aynı ad varsa yenisini açmaz, var olanı döndürür.
     *
     * @return array{id: int, name: string, created: bool}
     * @throws \InvalidArgumentException geçersiz ad
     * @throws \RuntimeException         tablo yok
     */
    public static function add(\PDO $db, string $name, ?string $il, ?string $ilce, ?int $userId): array
    {
        if (!self::ready($db)) {
            throw new \RuntimeException('Okul listesi henüz kurulmadı.');
        }
        $name = self::upper($name);
        if (($p = self::nameProblem($name)) !== null) {
            throw new \InvalidArgumentException($p);
        }
        $il   = self::upper($il);
        $ilce = self::upper($ilce);
        if ($il === '' && $ilce === '') {
            $il   = self::SEED_IL;
            $ilce = self::SEED_ILCE;
        }
        $hash = self::nameHash($name, $il, $ilce);

        $st = $db->prepare("SELECT id, name, is_active FROM " . self::TABLE . " WHERE name_hash = ? LIMIT 1");
        $st->execute([$hash]);
        if ($row = $st->fetch(\PDO::FETCH_ASSOC)) {
            if (empty($row['is_active'])) {
                $db->prepare("UPDATE " . self::TABLE . " SET is_active = 1 WHERE id = ?")->execute([(int) $row['id']]);
            }
            return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'created' => false];
        }

        $db->prepare("
            INSERT INTO " . self::TABLE . " (name, name_hash, il, ilce, kurum_kodu, okul_turu, source, is_active, created_by)
            VALUES (?, ?, ?, ?, NULL, NULL, 'manuel', 1, ?)
        ")->execute([$name, $hash, $il, $ilce, $userId ?: null]);
        return ['id' => (int) $db->lastInsertId(), 'name' => $name, 'created' => true];
    }

    // ── Migrasyon kartı (school_list) ─────────────────────────────

    /** @return array{table: bool, seeded: int, total: int} */
    public static function inspect(\PDO $db): array
    {
        self::forget();
        $out = ['table' => self::ready($db), 'seeded' => 0, 'total' => count(self::SEED)];
        if (!$out['table']) {
            return $out;
        }
        try {
            $codes = array_column(self::SEED, 0);
            $in    = implode(',', array_fill(0, count($codes), '?'));
            $st    = $db->prepare("SELECT COUNT(*) FROM " . self::TABLE . " WHERE kurum_kodu IN ({$in})");
            $st->execute($codes);
            $out['seeded'] = (int) $st->fetchColumn();
        } catch (\Throwable $e) {
        }
        return $out;
    }

    public static function isApplied(array $inspect): bool
    {
        return $inspect['table'] && $inspect['seeded'] >= $inspect['total'];
    }

    /** Tabloyu açar (yoksa) ve Manavgat okullarını ekler; var olanlara dokunmaz. Tekrar çalıştırılabilir. */
    public static function apply(\PDO $db): string
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
                `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name`        VARCHAR(190) NOT NULL,
                `name_hash`   CHAR(40)     NOT NULL,
                `il`          VARCHAR(60)  NOT NULL DEFAULT '',
                `ilce`        VARCHAR(60)  NOT NULL DEFAULT '',
                `kurum_kodu`  VARCHAR(10)  NULL,
                `okul_turu`   VARCHAR(80)  NULL,
                `source`      VARCHAR(10)  NOT NULL DEFAULT 'manuel',
                `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
                `created_by`  INT UNSIGNED NULL,
                `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_schools_hash` (`name_hash`),
                UNIQUE KEY `uq_schools_kurum` (`kurum_kodu`),
                KEY `idx_schools_ilce` (`il`, `ilce`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci
        ");
        self::forget();

        $ins = $db->prepare("
            INSERT IGNORE INTO `" . self::TABLE . "` (name, name_hash, il, ilce, kurum_kodu, okul_turu, source, is_active)
            VALUES (?, ?, ?, ?, ?, ?, 'meb', 1)
        ");
        $added = 0;
        foreach (self::SEED as [$code, $name, $type]) {
            $upper = self::upper($name);
            $ins->execute([$upper, self::nameHash($upper, self::SEED_IL, self::SEED_ILCE), self::SEED_IL, self::SEED_ILCE, $code, self::upper($type)]);
            $added += $ins->rowCount();
        }
        $total = (int) $db->query("SELECT COUNT(*) FROM `" . self::TABLE . "`")->fetchColumn();
        $skip  = count(self::SEED) - $added;
        return "Okul listesi hazır: Manavgat'tan {$added} okul eklendi" . ($skip > 0 ? ", {$skip} zaten vardı" : '') . "; listede toplam {$total} okul.";
    }
}
