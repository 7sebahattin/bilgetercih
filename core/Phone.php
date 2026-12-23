<?php
/**
 * Telefon numarası kuralı (v36, kullanıcı kararı)
 * ─────────────────────────────────────────────────────────────
 * Sistemdeki tüm telefonlar baştaki 0 OLMADAN girilir, saklanır ve listelenir:
 *   Saklama : 5321234567      (10 rakam, 5 ile başlar)
 *   Ekran   : 532 123 45 67   (Phone::display)
 *   WhatsApp: 905321234567    (Phone::intl)
 *   SMS API : 05321234567     (Phone::local — ilksms bu biçimi bekler)
 *
 * Girişte her yazım kabul edilir: 0532 123 45 67, +90 532…, 90532…, (532) 123-45-67.
 * Eski kayıtlar (05XXXXXXXXX) migrasyon kartı «phone_format» çalışana kadar da okunur:
 * eşitlik aramalarında Phone::variants() iki biçimi birden arar.
 *
 * Kurum/sabit hat alanları (institution_phone vb.) bu kurala tabi değildir.
 */

declare(strict_types=1);

final class Phone
{
    /** Giriş kutusundaki biçim (HTML pattern) */
    public const PATTERN     = '5[0-9]{2} [0-9]{3} [0-9]{2} [0-9]{2}';
    public const PLACEHOLDER = '5xx xxx xx xx';
    public const HINT        = 'Telefon 0 olmadan 10 rakam olmalı: 5xx xxx xx xx';

    /**
     * Panel POST anahtarları: değer geçerliyse 10 rakama çevrilir (panel/index.php).
     * Tekil anahtarda geçersiz değer isteği reddeder; dizi anahtarında denetim controller'dadır.
     */
    public const POST_KEYS  = ['phone', 'guardian_phone', 'veli_telefon', 'ogrenci_telefon', 'test_phone', 'lookup_phone', 'anne_tlf', 'baba_tlf'];
    public const ARRAY_KEYS = ['phone', 'veli_phone'];

    /** Kural dışı yollar (giriş, şifre/PIN; telefon alanı taşımaz ama emniyet için) */
    public const SKIP_PATHS = ['#^/panel/(giris|cikis|kilit)#', '#^/panel/super-admin/ayarlar#'];

    /** Normalleştirilir ama geçersiz değer reddedilmez: bu ekranlar kendi satır/alan hatasını gösterir. */
    public const NO_REJECT_PATHS = [
        '#^/panel/kayit$#',
        '#^/panel/on-kayit#', // ön kayıt penceresi ve halka açık form alan hatasını kendisi gösterir
        '#^/panel/ogretmenler#',
        '#^/panel/bursluluk/kurum-ogrencileri#',
        '#^/panel/ogrenci/\d+/finans/paylas-kayit$#',
    ];

    /**
     * Türkiye cep numarası → 5XXXXXXXXX; geçersizse null.
     * Harf vb. içeren değer geçersizdir (kısmi rakam ayıklanmaz).
     */
    public static function normalize(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || preg_match('/[^0-9+\s().\-\/]/', $raw)) {
            return null;
        }
        $d = (string) preg_replace('/\D/', '', $raw);
        if (strlen($d) === 14 && str_starts_with($d, '0090')) {
            $d = substr($d, 4);
        } elseif (strlen($d) === 12 && str_starts_with($d, '90')) {
            $d = substr($d, 2);
        } elseif (strlen($d) === 11 && str_starts_with($d, '0')) {
            $d = substr($d, 1);
        }
        return (strlen($d) === 10 && $d[0] === '5') ? $d : null;
    }

    /** Excel/eski kod yolları için: geçerliyse 5XXXXXXXXX, değilse yalnız rakamlar (eski davranış). */
    public static function clean(?string $raw): string
    {
        return self::normalize($raw) ?? (string) preg_replace('/\D/', '', (string) $raw);
    }

    public static function isValid(?string $raw): bool
    {
        return self::normalize($raw) !== null;
    }

    /** Kayıt için: geçerliyse 5XXXXXXXXX, boşsa '', geçersizse null. */
    public static function forStore(?string $raw): ?string
    {
        if (trim((string) $raw) === '') {
            return '';
        }
        return self::normalize($raw);
    }

    /** Ekranda: 532 123 45 67; çözülemeyen değer olduğu gibi döner. */
    public static function display(?string $raw): string
    {
        $p = self::normalize($raw);
        if ($p === null) {
            return trim((string) $raw);
        }
        return substr($p, 0, 3) . ' ' . substr($p, 3, 3) . ' ' . substr($p, 6, 2) . ' ' . substr($p, 8, 2);
    }

    /** Yalnız halka açık ön kayıt sayfalarında kurum telefonu: 0532 123 45 67 (v117); çözülemeyen değer olduğu gibi. */
    public static function displayWithZero(?string $raw): string
    {
        return (self::isValid($raw) ? '0' : '') . self::display($raw);
    }

    /** WhatsApp / uluslararası: 905XXXXXXXXX; geçersizse null. */
    public static function intl(?string $raw): ?string
    {
        $p = self::normalize($raw);
        return $p === null ? null : '90' . $p;
    }

    /** SMS sağlayıcısı için yerel biçim: 05XXXXXXXXX; geçersizse ''. */
    public static function local(?string $raw): string
    {
        $p = self::normalize($raw);
        return $p === null ? '' : '0' . $p;
    }

    /** tel: bağlantısı: +905XXXXXXXXX (geçersizse ham rakamlar) */
    public static function telHref(?string $raw): string
    {
        $p = self::normalize($raw);
        return $p === null ? (string) preg_replace('/[^0-9+]/', '', (string) $raw) : '+90' . $p;
    }

    /** Maskeli gösterim: 532 *** ** 67 */
    public static function mask(?string $raw): string
    {
        $p = self::normalize($raw);
        return $p === null ? '' : substr($p, 0, 3) . ' *** ** ' . substr($p, -2);
    }

    /**
     * Eşitlik aramaları için olası saklama biçimleri (migrasyon öncesi eski «0…» kayıtlar dahil).
     * @return string[] geçersizse boş dizi
     */
    public static function variants(?string $raw): array
    {
        $p = self::normalize($raw);
        return $p === null ? [] : [$p, '0' . $p];
    }

    /**
     * «kolon IN (?, ?)» eşitlik araması için iki parametre: yeni + eski biçim.
     * Geçersiz değerde ham değer iki kez döner (eski davranış: düz eşitlik).
     * @return array{0:string,1:string}
     */
    public static function eqParams(?string $raw): array
    {
        $v = self::variants($raw);
        return $v ?: [(string) $raw, (string) $raw];
    }

    /**
     * Rakamla arama (LIKE) için: baştaki 0 / 90 atılır ki «0532…» yazan yeni biçimi de bulsun.
     * Rakam yoksa ''.
     */
    public static function searchDigits(string $q): string
    {
        $d = (string) preg_replace('/\D/', '', $q);
        if (strlen($d) >= 12 && str_starts_with($d, '90')) {
            $d = substr($d, 2);
        }
        if (str_starts_with($d, '0')) {
            $d = ltrim($d, '0');
        }
        return $d;
    }

    // ----------------------------------------------------------------
    // Panel POST normalleştirme
    // ----------------------------------------------------------------

    /**
     * Geçerli telefonları 10 rakama çevirir. Tekil telefon anahtarında geçersiz (boş olmayan)
     * değer varsa hata mesajı döner (istek kaydedilmez); yoksa null.
     */
    public static function normalizeRequest(string $path, string $method): ?string
    {
        if (strtoupper($method) === 'GET' || empty($_POST)) {
            return null;
        }
        foreach (self::SKIP_PATHS as $re) {
            if (preg_match($re, $path)) {
                return null;
            }
        }
        [$post, $error] = self::normalizePost($_POST);
        $_POST = $post;
        foreach (self::NO_REJECT_PATHS as $re) {
            if (preg_match($re, $path)) {
                return null;
            }
        }
        return $error;
    }

    /**
     * Saf: POST dizisini normalleştirir (test edilebilir).
     * @param array<int|string,mixed> $post
     * @return array{0: array<int|string,mixed>, 1: ?string}
     */
    public static function normalizePost(array $post): array
    {
        $error = null;
        foreach ($post as $k => $v) {
            if (!is_string($k)) {
                continue;
            }
            if (is_string($v) && in_array($k, self::POST_KEYS, true)) {
                if (trim($v) === '') {
                    $post[$k] = '';
                    continue;
                }
                $p = self::normalize($v);
                if ($p === null) {
                    $error ??= self::HINT . '.';
                } else {
                    $post[$k] = $p;
                }
            } elseif (is_array($v) && in_array($k, self::ARRAY_KEYS, true)) {
                foreach ($v as $i => $item) {
                    if (is_string($item)) {
                        $p = self::normalize($item);
                        if ($p !== null) {
                            $v[$i] = $p;
                        }
                    }
                }
                $post[$k] = $v;
            }
        }
        return [$post, $error];
    }

    /** Geçersiz telefonlu panel isteğini kaydetmeden geri çevirir. */
    public static function rejectRequest(string $message): void
    {
        $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
        if ($isAjax) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'ok' => false, 'error' => $message, 'message' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $_SESSION['flash'] = ['type' => 'error', 'message' => $message];
        $fallback = (defined('APP_BASE') ? APP_BASE : '') . '/panel';
        $ref      = (string) ($_SERVER['HTTP_REFERER'] ?? $fallback);
        $refHost  = parse_url($ref, PHP_URL_HOST);
        if ($refHost && $refHost !== ($_SERVER['HTTP_HOST'] ?? '')) {
            $ref = $fallback;
        }
        header('Location: ' . $ref, true, 302);
        exit;
    }

    // ----------------------------------------------------------------
    // Migrasyon kartı «phone_format»
    // ----------------------------------------------------------------

    /** Ana DB: [tablo, kolon] — yalnız geçerli cep numaraları çevrilir, diğerleri dokunulmaz. */
    public const DB_TARGETS = [
        ['users', 'phone'],
        ['student_profiles', 'anne_tlf'],
        ['student_profiles', 'baba_tlf'],
        ['bursluluk_applications', 'veli_telefon'],
        ['bursluluk_applications', 'ogrenci_telefon'],
    ];

    /** Bursluluk DB (derspros_bilgetercih) */
    public const BURS_TARGETS = [
        ['students', 'telefon'],
    ];

    /**
     * Saf: bir değerin yeni saklama biçimi; değişmeyecekse null.
     */
    public static function migratedValue(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $p = self::normalize($raw);
        return ($p === null || $p === $raw) ? null : $p;
    }

    /**
     * Bir veritabanında hedef kolonları çevirir. Tablo/kolon yoksa atlar.
     * @param array<int, array{0:string,1:string}> $targets
     * @return array{changed:int, skipped:int, invalid:int, notes:string[]}
     */
    public static function migrateDb(\PDO $db, array $targets): array
    {
        $out = ['changed' => 0, 'skipped' => 0, 'invalid' => 0, 'notes' => []];
        foreach ($targets as [$table, $col]) {
            if (!self::columnExists($db, $table, $col)) {
                $out['skipped']++;
                continue;
            }
            // Tabloların birincil anahtarı farklı olabilir (student_profiles.user_id, bursluluk
            // students…): «id» varsaymadan, farklı değerler üzerinden değerle güncellenir.
            $vals = $db->query("SELECT DISTINCT `{$col}` AS v FROM `{$table}` WHERE `{$col}` IS NOT NULL AND `{$col}` <> ''")->fetchAll(\PDO::FETCH_COLUMN);
            $upd  = $db->prepare("UPDATE `{$table}` SET `{$col}` = ? WHERE `{$col}` = ?");
            $n = 0;
            foreach ($vals as $v) {
                $v   = (string) $v;
                $new = self::migratedValue($v);
                if ($new !== null) {
                    try {
                        $upd->execute([$new, $v]);
                        $n += $upd->rowCount();
                    } catch (\PDOException $e) {
                        // Benzersiz index çakışması vb.: o değer eski hâliyle kalır.
                        $out['invalid']++;
                    }
                } elseif (self::normalize($v) === null) {
                    $out['invalid']++;
                }
            }
            $out['changed'] += $n;
            $out['notes'][] = "{$table}.{$col}: {$n}";
        }
        return $out;
    }

    /**
     * Telefon biçimli kullanıcı adlarını (05XXXXXXXXX) 5XXXXXXXXX yapar; çakışan varsa dokunmaz.
     * @return array{changed:int, conflicts:int}
     */
    public static function migrateUsernames(\PDO $db): array
    {
        $out = ['changed' => 0, 'conflicts' => 0];
        if (!self::columnExists($db, 'users', 'username')) {
            return $out;
        }
        $rows  = $db->query("SELECT id, username FROM users WHERE username REGEXP '^05[0-9]{9}$'")->fetchAll(\PDO::FETCH_ASSOC);
        $check = $db->prepare("SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1");
        $upd   = $db->prepare("UPDATE users SET username = ? WHERE id = ?");
        foreach ($rows as $r) {
            $new = substr((string) $r['username'], 1);
            $check->execute([$new, (int) $r['id']]);
            if ($check->fetchColumn()) {
                $out['conflicts']++;
                continue;
            }
            $upd->execute([$new, (int) $r['id']]);
            $out['changed']++;
        }
        return $out;
    }

    /** Çevrilmeyi bekleyen kayıt sayısı (kart durumu için). */
    public static function pendingCount(\PDO $db, array $targets): int
    {
        $n = 0;
        foreach ($targets as [$table, $col]) {
            if (!self::columnExists($db, $table, $col)) {
                continue;
            }
            try {
                $st = $db->query("SELECT `{$col}` FROM `{$table}` WHERE `{$col}` IS NOT NULL AND `{$col}` <> '' AND `{$col}` NOT REGEXP '^5[0-9]{9}$'");
                foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $v) {
                    if (self::migratedValue((string) $v) !== null) {
                        $n++;
                    }
                }
            } catch (\Throwable $e) {
                // sayılamadı
            }
        }
        return $n;
    }

    private static function columnExists(\PDO $db, string $table, string $col): bool
    {
        try {
            if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') { // test paketi
                foreach ($db->query("PRAGMA table_info(`{$table}`)")->fetchAll(\PDO::FETCH_ASSOC) as $c) {
                    if (($c['name'] ?? '') === $col) {
                        return true;
                    }
                }
                return false;
            }
            $st = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $st->execute([$table, $col]);
            return (int) $st->fetchColumn() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
