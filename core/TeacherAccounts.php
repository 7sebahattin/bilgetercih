<?php
require_once __DIR__ . '/SchemaCache.php';
require_once __DIR__ . '/TrUpper.php';
require_once __DIR__ . '/Phone.php';
/**
 * TeacherAccounts — Toplu öğretmen ekleme, branş bağı ve «Şifre paylaş» yardımcıları (v23)
 *
 * - Branş = Dersler (courses) tanımı; öğretmen-branş bağı teacher_branches tablosunda
 *   (bir öğretmene birden fazla branş). Tablo «teacher_bulk» migrasyon kartıyla gelir.
 * - Öğretmenin kullanıcı adı telefon numarasıdır (05XXXXXXXXX).
 * - Şifre paylaş: tek seferlik geçici şifre üretilir, açık oturumlar kapanır, ilk girişte
 *   şifre değiştirme zorunludur; şifre API olmadan hazır mesajlı WhatsApp bağlantısıyla
 *   (wa.me / WhatsApp Web) yöneticinin kendi telefonundan elle gönderilir.
 *   Şifre hiçbir log tablosuna (sms_logs, audit_logs) yazılmaz.
 *
 * Saf fonksiyonlar DB gerektirmez (scripts/test_all.php bölüm 17 bunları dener).
 */
class TeacherAccounts
{
    /** Geçici şifrenin geçerlilik süresi (saat). */
    public const TEMP_HOURS = 24;

    /** Toplu eklemede tek seferde en fazla satır. */
    public const MAX_ROWS = 200;

    /** Excel dosya boyutu sınırı (bayt). */
    public const MAX_FILE_BYTES = 2 * 1024 * 1024;

    /** Excel şablon başlıkları. */
    public const HEADERS = ['Ad Soyad', 'Telefon', 'Branş'];

    /** Geçici şifre uzunluğu (yalnız rakam, v32). */
    public const TEMP_DIGITS = 4;

    private static ?bool $ready = null;
    private static ?bool $tempCol = null;

    public static function resetCache(): void
    {
        self::$ready = null;
        self::$tempCol = null;
        SchemaCache::forget();
    }

    // ----------------------------------------------------------------
    // MİGRASYON DURUMU
    // ----------------------------------------------------------------

    /** teacher_branches tablosu hazır mı (teacher_bulk kartı çalıştı mı)? */
    public static function ready(\PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                $db->query("SELECT 1 FROM teacher_branches LIMIT 1");
                self::$ready = true;
            } catch (\Throwable $e) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    /** users.temp_password_expires_at kolonu var mı? */
    public static function hasTempExpiry(\PDO $db): bool
    {
        if (self::$tempCol === null) {
            self::$tempCol = SchemaCache::columnExists($db, 'users', 'temp_password_expires_at');
        }
        return self::$tempCol;
    }

    /** Kullanıcı kendi şifresini belirleyince geçici şifre süresi temizlenir. */
    public static function clearTempExpiry(\PDO $db, int $userId): void
    {
        if (!self::hasTempExpiry($db)) {
            return;
        }
        try {
            $db->prepare("UPDATE users SET temp_password_expires_at = NULL WHERE id = ?")->execute([$userId]);
        } catch (\Throwable $e) {
            error_log('TeacherAccounts::clearTempExpiry: ' . $e->getMessage());
        }
    }

    /**
     * Geçici şifrenin süresi dolmuş mu? (Kullanıcı satırı Auth::attempt'ten gelir.)
     * Yalnızca şifre değiştirme zorunluluğu hâlâ açıkken anlamlıdır.
     */
    public static function tempPasswordExpired(array $userRow, ?int $now = null): bool
    {
        $exp = $userRow['temp_password_expires_at'] ?? null;
        if (empty($userRow['must_change_password']) || $exp === null || $exp === '') {
            return false;
        }
        $ts = strtotime((string) $exp);
        return $ts !== false && $ts < ($now ?? time());
    }

    // ----------------------------------------------------------------
    // TELEFON & AD
    // ----------------------------------------------------------------

    /**
     * Türkiye cep telefonunu 5XXXXXXXXX biçimine getirir (v33: baştaki 0 yok); geçersizse null.
     * Kabul: 0532 123 45 67, 5321234567, +90 532 123 45 67, 905321234567, (0532) 123-45-67
     */
    public static function normalizePhone(string $raw): ?string
    {
        return Phone::normalize($raw);
    }

    /** → 905XXXXXXXXX (wa.me biçimi); geçersizse null. */
    public static function intlPhone(?string $raw): ?string
    {
        return Phone::intl($raw);
    }

    /** Görünen telefon: 532 123 45 67 */
    public static function displayPhone(?string $raw): string
    {
        return Phone::display($raw);
    }

    /**
     * «Ad Soyad» → [ad, soyad]. Son kelime soyad, kalanlar ad; tek kelime → soyad boş (hata).
     * @return array{0:string,1:string}
     */
    public static function splitName(string $full): array
    {
        $full = trim((string) preg_replace('/\s+/u', ' ', $full));
        if ($full === '') {
            return ['', ''];
        }
        $parts = explode(' ', $full);
        if (count($parts) === 1) {
            return [$parts[0], ''];
        }
        $last = array_pop($parts);
        return [implode(' ', $parts), $last];
    }

    // ----------------------------------------------------------------
    // BRANŞ
    // ----------------------------------------------------------------

    /** Branş adı karşılaştırma anahtarı (büyük/küçük harf ve Türkçe harf farkı yok sayılır). */
    public static function key(string $s): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', $s));
        $s = strtr($s, ['I' => 'ı', 'İ' => 'i', 'Ş' => 'ş', 'Ğ' => 'ğ', 'Ü' => 'ü', 'Ö' => 'ö', 'Ç' => 'ç']);
        return mb_strtolower($s, 'UTF-8');
    }

    /**
     * Ders listesinden (id, name, code) arama sözlüğü: ad ve kod anahtarı → id.
     * @param array<int, array{id:int|string, name:string, code?:?string}> $courses
     * @return array<string,int>
     */
    public static function branchLookup(array $courses): array
    {
        $map = [];
        foreach ($courses as $c) {
            $id = (int) ($c['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $map[self::key((string) ($c['name'] ?? ''))] = $id;
            if (!empty($c['code'])) {
                $map[self::key((string) $c['code'])] ??= $id;
            }
        }
        unset($map['']);
        return $map;
    }

    /**
     * «Matematik, Geometri» → [ids], bilinmeyenler ayrı döner. Ayırıcı: virgül, noktalı virgül, «/».
     * @param array<string,int> $lookup
     * @return array{ids:int[], unknown:string[]}
     */
    public static function resolveBranches(string $text, array $lookup): array
    {
        $ids = [];
        $unknown = [];
        foreach (preg_split('/[,;\/]+/u', $text) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $id = $lookup[self::key($part)] ?? null;
            if ($id === null) {
                $unknown[] = $part;
            } elseif (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return ['ids' => $ids, 'unknown' => $unknown];
    }

    /**
     * Öğretmenlerin branş adları: [user_id => ['Matematik', ...]]
     * @param int[] $userIds
     * @return array<int, string[]>
     */
    public static function branchesFor(\PDO $db, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$userIds || !self::ready($db)) {
            return [];
        }
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $st = $db->prepare("
            SELECT tb.user_id, c.id, c.name
            FROM teacher_branches tb JOIN courses c ON c.id = tb.course_id
            WHERE tb.user_id IN ($in)
            ORDER BY c.name
        ");
        $st->execute($userIds);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['user_id']][(int) $r['id']] = (string) $r['name'];
        }
        return $out;
    }

    /** Öğretmenin branşlarını verilen listeyle değiştirir. */
    public static function setBranches(\PDO $db, int $userId, array $courseIds): void
    {
        if (!self::ready($db)) {
            return;
        }
        $db->prepare("DELETE FROM teacher_branches WHERE user_id = ?")->execute([$userId]);
        $ins = $db->prepare("INSERT IGNORE INTO teacher_branches (user_id, course_id, created_at) VALUES (?, ?, NOW())");
        foreach (array_unique(array_filter(array_map('intval', $courseIds))) as $cid) {
            $ins->execute([$userId, $cid]);
        }
    }

    // ----------------------------------------------------------------
    // SATIR DOĞRULAMA (Excel + ekran tablosu ortak)
    // ----------------------------------------------------------------

    /**
     * Excel satırlarını (ilk satır başlık) ekran satırı biçimine çevirir.
     * Başlık sırası serbesttir; tanınmayan başlıklar yok sayılır. Başlık yoksa A,B,C = ad, telefon, branş.
     * @param array<int, array<int, string>> $rows
     * @return array<int, array{name:string, phone:string, branches:string}>
     */
    public static function rowsFromSheet(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $first = array_values($rows)[0];
        $cols = ['name' => 0, 'phone' => 1, 'branches' => 2];
        $hasHeader = false;
        $found = [];
        foreach ($first as $i => $h) {
            $k = self::key((string) $h);
            if (str_contains($k, 'tel') || str_contains($k, 'gsm')) {
                $found['phone'] ??= $i;
            } elseif (str_contains($k, 'branş') || str_contains($k, 'brans') || str_contains($k, 'ders')) {
                $found['branches'] ??= $i;
            } elseif (str_contains($k, 'ad') || str_contains($k, 'isim')) {
                $found['name'] ??= $i;
            }
        }
        if (isset($found['name'], $found['phone'])) {
            $cols = array_merge($cols, $found);
            $hasHeader = true;
        }
        $out = [];
        foreach (array_values($rows) as $ri => $r) {
            if ($ri === 0 && $hasHeader) {
                continue;
            }
            $rec = [
                'name'     => trim((string) ($r[$cols['name']] ?? '')),
                'phone'    => trim((string) ($r[$cols['phone']] ?? '')),
                'branches' => trim((string) ($r[$cols['branches']] ?? '')),
            ];
            if ($rec['name'] === '' && $rec['phone'] === '' && $rec['branches'] === '') {
                continue;
            }
            $out[] = $rec;
        }
        return $out;
    }

    /**
     * Ekrandaki tablo POST'unu satırlara çevirir: name[], phone[], branches[] (branş: id dizisi veya metin).
     * @return array<int, array{name:string, phone:string, branches:string}>
     */
    public static function rowsFromPost(array $post, array $courseNames): array
    {
        $names = (array) ($post['name'] ?? []);
        $phones = (array) ($post['phone'] ?? []);
        $branches = (array) ($post['branches'] ?? []);
        $out = [];
        foreach ($names as $i => $n) {
            $b = $branches[$i] ?? '';
            if (is_array($b)) {
                $labels = [];
                foreach ($b as $cid) {
                    if (isset($courseNames[(int) $cid])) {
                        $labels[] = $courseNames[(int) $cid];
                    }
                }
                $b = implode(', ', $labels);
            }
            $rec = [
                'name'     => trim((string) $n),
                'phone'    => trim((string) ($phones[$i] ?? '')),
                'branches' => trim((string) $b),
            ];
            if ($rec['name'] === '' && $rec['phone'] === '' && $rec['branches'] === '') {
                continue;
            }
            $out[] = $rec;
        }
        return $out;
    }

    /**
     * Kullanılan telefon listesini tek biçime (5XXXXXXXXX) çevirir; eski 05… anahtarlar da eşleşir.
     * @param array<string,true> $taken
     * @return array<string,true>
     */
    private static function normalizeTaken(array $taken): array
    {
        $out = [];
        foreach ($taken as $k => $v) {
            $n = self::normalizePhone((string) $k);
            $out[$n ?? (string) $k] = true;
        }
        return $out;
    }

    /**
     * Satırları doğrular. Her satıra 'errors', 'phone_norm', 'first_name', 'last_name', 'branch_ids' eklenir.
     * @param array<int, array{name:string, phone:string, branches:string}> $rows
     * @param array<string,int> $lookup branchLookup()
     * @param array<string,true> $taken Kayıtlı (kullanılan) telefonlar (eski 05… ya da yeni 5… biçimi) => true
     * @return array{rows: array<int, array>, valid:int, invalid:int}
     */
    public static function validateRows(array $rows, array $lookup, array $taken): array
    {
        $taken = self::normalizeTaken($taken);
        $seen = [];
        $valid = 0;
        $out = [];
        foreach (array_slice(array_values($rows), 0, self::MAX_ROWS) as $r) {
            $errors = [];
            [$first, $last] = self::splitName($r['name'] ?? '');
            $first = TrUpper::text($first); // Türkçe BÜYÜK HARF kuralı (Excel + ekran tablosu)
            $last  = TrUpper::text($last);
            if ($first === '' || $last === '') {
                $errors[] = 'Ad ve soyad birlikte yazılmalı.';
            } elseif (mb_strlen($first . ' ' . $last) > 100) {
                $errors[] = 'Ad soyad çok uzun.';
            }
            $phone = self::normalizePhone((string) ($r['phone'] ?? ''));
            if ($phone === null) {
                $errors[] = 'Telefon geçersiz (05XX XXX XX XX).';
            } elseif (isset($taken[$phone])) {
                $errors[] = 'Bu telefonla kayıtlı bir kullanıcı zaten var.';
            } elseif (isset($seen[$phone])) {
                $errors[] = 'Bu telefon listede birden fazla kez geçiyor.';
            }
            $br = self::resolveBranches((string) ($r['branches'] ?? ''), $lookup);
            if ($br['unknown']) {
                $errors[] = 'Tanımlı olmayan branş: ' . implode(', ', $br['unknown']) . '. Önce Dersler\'e eklenmeli.';
            } elseif (!$br['ids']) {
                $errors[] = 'En az bir branş seçilmeli.';
            }
            if ($phone !== null) {
                $seen[$phone] = true;
            }
            if (!$errors) {
                $valid++;
            }
            $out[] = $r + [
                'first_name' => $first,
                'last_name'  => $last,
                'phone_norm' => $phone,
                'branch_ids' => $br['ids'],
                'errors'     => $errors,
            ];
        }
        return ['rows' => $out, 'valid' => $valid, 'invalid' => count($out) - $valid];
    }

    // ----------------------------------------------------------------
    // KAYITLI ÖĞRETMENİ DÜZENLE (v32)
    // ----------------------------------------------------------------

    /**
     * Düzenleme formunu doğrular (DB'siz). Girdi: name, phone, phone_username (bool), status,
     * branches (int[]). $current: düzenlenen kullanıcının username değeri.
     * $taken: başka kullanıcıların kullandığı telefonlar (düzenlenen kişi hariç).
     * @param array<string,true> $taken
     * @param int[] $validCourseIds Seçilebilir dersler (boşsa branş alanı yok sayılır)
     * @return array{errors:string[], first_name:string, last_name:string, phone:?string, username:string, status:string, branch_ids:int[]}
     */
    public static function validateEdit(array $in, string $currentUsername, array $taken, array $validCourseIds, bool $branchesRequired): array
    {
        $taken = self::normalizeTaken($taken);
        $errors = [];
        [$first, $last] = self::splitName((string) ($in['name'] ?? ''));
        $first = TrUpper::text($first);
        $last  = TrUpper::text($last);
        if ($first === '' || $last === '') {
            $errors[] = 'Ad ve soyad birlikte yazılmalı.';
        } elseif (mb_strlen($first . ' ' . $last) > 100) {
            $errors[] = 'Ad soyad çok uzun.';
        }

        $rawPhone = trim((string) ($in['phone'] ?? ''));
        $phone = null;
        if ($rawPhone !== '') {
            $phone = self::normalizePhone($rawPhone);
            if ($phone === null) {
                $errors[] = 'Telefon geçersiz (05XX XXX XX XX).';
            } elseif (isset($taken[$phone])) {
                $errors[] = 'Bu telefonla kayıtlı başka bir kullanıcı var.';
            }
        }

        $username = $currentUsername;
        if (!empty($in['phone_username'])) {
            if ($phone === null) {
                if ($rawPhone === '') {
                    $errors[] = 'Kullanıcı adı telefon olacaksa telefon yazılmalı.';
                }
            } else {
                $username = $phone;
            }
        }

        $status = (string) ($in['status'] ?? 'active');
        if (!in_array($status, ['active', 'passive'], true)) {
            $errors[] = 'Geçersiz durum.';
            $status = 'active';
        }

        $ids = [];
        if ($validCourseIds) {
            $valid = array_map('intval', $validCourseIds);
            $ids = array_values(array_unique(array_intersect(array_map('intval', (array) ($in['branches'] ?? [])), $valid)));
            if ($branchesRequired && !$ids) {
                $errors[] = 'En az bir branş seçin.';
            }
        }

        return [
            'errors'     => $errors,
            'first_name' => $first,
            'last_name'  => $last,
            'phone'      => $phone,
            'username'   => $username,
            'status'     => $status,
            'branch_ids' => $ids,
        ];
    }

    // ----------------------------------------------------------------
    // ŞİFRE PAYLAŞ
    // ----------------------------------------------------------------

    /**
     * Tek seferlik geçici şifre: 4 rakam (v32). 0000/1111 gibi aynı rakamlar ve 1234/9876 gibi
     * ardışık diziler üretilmez. Tahmin koruması: girişte matematik sorusu + IP/kullanıcı adı sınırı
     * ve hesap bazında Auth::TEMP_PASSWORD_MAX_FAILS hatalı denemede geçici şifrenin geçersiz olması.
     */
    public static function generateTempPassword(int $length = self::TEMP_DIGITS): string
    {
        $length = max(4, $length);
        do {
            $pw = '';
            for ($i = 0; $i < $length; $i++) {
                $pw .= (string) random_int(0, 9);
            }
        } while (self::weakDigits($pw));
        return $pw;
    }

    /** Aynı rakamlar (0000) ya da ardışık dizi (0123, 9876) mı? */
    public static function weakDigits(string $pw): bool
    {
        if (preg_match('/^(\d)\1+$/', $pw)) {
            return true;
        }
        $up = $down = true;
        for ($i = 1, $n = strlen($pw); $i < $n; $i++) {
            $d = (int) $pw[$i] - (int) $pw[$i - 1];
            $up   = $up && $d === 1;
            $down = $down && $d === -1;
        }
        return $up || $down;
    }

    /**
     * Rol ailesi: sistem rolü adı ya da özel rolün base_role değeri. Bilinmeyen özel rol
     * temkinli olarak 'yonetici' sayılır (yönetici paylaşamaz).
     */
    public static function roleFamily(string $roleName, ?string $baseRole): string
    {
        if (in_array($roleName, Auth::SYSTEM_ROLES, true)) {
            return $roleName;
        }
        $b = (string) $baseRole;
        return in_array($b, Auth::SYSTEM_ROLES, true) ? $b : 'yonetici';
    }

    /**
     * Şifre paylaşma kuralı. Dönüş: null = izin var, string = engel nedeni.
     * - Kendi şifreni paylaşamazsın; pasif/askıdaki hesaba paylaşılmaz.
     * - Süper Admin (admin) herkese paylaşabilir.
     * - Yönetici ve kurucu ailesi yalnızca öğretmen, rehberlik, muhasebe, öğrenci ve veli hesaplarına paylaşabilir
     *   (Süper Admin, yönetici ve kurucu hesapları hariç).
     * - Yetki verilen öteki personel (v91) yalnızca öğretmen, öğrenci ve veli hesaplarına paylaşabilir.
     */
    public static function shareDenyReason(string $actorFamily, string $targetFamily, bool $isSelf, string $targetStatus): ?string
    {
        if ($isSelf) {
            return 'Kendi şifrenizi buradan paylaşamazsınız; Profil ekranından değiştirin.';
        }
        if ($targetStatus !== 'active') {
            return 'Pasif veya askıdaki bir hesaba şifre paylaşılamaz.';
        }
        if ($actorFamily === 'admin') {
            return null;
        }
        if (!in_array($actorFamily, Auth::STAFF_FAMILIES, true)) {
            return 'Şifre paylaşma yetkiniz yok.';
        }
        $targets = in_array($actorFamily, ['yonetici', 'kurucu'], true)
            ? ['ogretmen', 'rehberlik', 'muhasebe', 'ogrenci', 'veli']
            : ['ogretmen', 'ogrenci', 'veli'];
        if (!in_array($targetFamily, $targets, true)) {
            return 'Bu hesabın şifresini yalnızca Süper Admin paylaşabilir.';
        }
        return null;
    }

    /** WhatsApp mesaj metni (şifre yalnızca bu metinde ve yöneticinin ekranında görünür). */
    public static function shareMessage(string $firstName, string $username, string $password, string $loginUrl, int $hours = self::TEMP_HOURS): string
    {
        $greet = trim($firstName) !== '' ? 'Merhaba ' . trim($firstName) . ',' : 'Merhaba,';
        return "{$greet}\n"
            . "Bilge Tercih paneline giriş bilgileriniz:\n"
            . "Adres: {$loginUrl}\n"
            . "Kullanıcı adı: {$username}\n"
            . "Geçici şifre: {$password}\n"
            . "Şifre {$hours} saat geçerlidir. İlk girişte kendi şifrenizi belirlemeniz istenecek.";
    }

    /** wa.me bağlantısı (telefonda WhatsApp, bilgisayarda WhatsApp Web/masaüstü açılır). */
    public static function whatsappUrl(?string $phone, string $message): ?string
    {
        $intl = self::intlPhone($phone);
        if ($intl === null) {
            return null;
        }
        return 'https://wa.me/' . $intl . '?text=' . rawurlencode($message);
    }

    /** Doğrudan WhatsApp Web bağlantısı. */
    public static function whatsappWebUrl(?string $phone, string $message): ?string
    {
        $intl = self::intlPhone($phone);
        if ($intl === null) {
            return null;
        }
        return 'https://web.whatsapp.com/send?phone=' . $intl . '&text=' . rawurlencode($message);
    }

    // ----------------------------------------------------------------
    // EXCEL ŞABLONU
    // ----------------------------------------------------------------

    /**
     * Şablon .xlsx: 1. sayfa doldurulacak liste, 2. sayfa tanımlı branşlar (kopyalamak için).
     * @param string[] $branchNames
     */
    public static function templateXlsx(array $branchNames): string
    {
        $ex1 = $branchNames[0] ?? 'Matematik';
        $ex2 = $branchNames[1] ?? $ex1;
        $sheet1 = [
            self::HEADERS,
            ['Ayşe Yılmaz', '0532 111 22 33', $ex1],
            ['Mehmet Demir', '0533 444 55 66', $ex1 === $ex2 ? $ex1 : $ex1 . ', ' . $ex2],
        ];
        $sheet2 = [['Tanımlı Branşlar (Dersler)']];
        foreach ($branchNames as $b) {
            $sheet2[] = [$b];
        }

        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $build = static function (array $rows) use ($esc): string {
            $xml = '';
            foreach ($rows as $ri => $cols) {
                $xml .= '<row r="' . ($ri + 1) . '">';
                foreach (array_values($cols) as $ci => $val) {
                    if ((string) $val === '') {
                        continue;
                    }
                    $xml .= '<c r="' . chr(65 + $ci) . ($ri + 1) . '" t="inlineStr"><is><t xml:space="preserve">' . $esc((string) $val) . '</t></is></c>';
                }
                $xml .= '</row>';
            }
            return $xml;
        };
        $ws = static fn(string $cols, string $data): string =>
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $cols . '<sheetData>' . $data . '</sheetData></worksheet>';

        $tmp = tempnam(sys_get_temp_dir(), 'btt');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Şablon oluşturulamadı.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Ogretmenler" sheetId="1" r:id="rId1"/><sheet name="Branslar" sheetId="2" r:id="rId2"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $ws('<cols><col min="1" max="1" width="28" customWidth="1"/><col min="2" max="2" width="18" customWidth="1"/><col min="3" max="3" width="32" customWidth="1"/></cols>', $build($sheet1)));
        $zip->addFromString('xl/worksheets/sheet2.xml', $ws('<cols><col min="1" max="1" width="32" customWidth="1"/></cols>', $build($sheet2)));
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }
}
