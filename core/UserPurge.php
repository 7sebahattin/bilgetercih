<?php
declare(strict_types=1);

/**
 * Çöp Kutusu › Pasif kullanıcıyı kalıcı silme / anonimleştirme (v80, kullanıcı kararı).
 *
 * - Hiçbir kayda bağlı olmayan pasif kullanıcı KALICI silinir (gerçek DELETE).
 *   Yalnız kişinin kendine ait geçici/kişisel satırları (oturumlar, bildirimler,
 *   kişisel yetki istisnaları, branşlar, öğrenci profili …) onunla birlikte silinir.
 * - Bağlı kaydı olan pasif kullanıcı silinmez, ANONİMLEŞTİRİLİR: kişisel alanlar
 *   temizlenir, giriş imkânsız olur, kayıtlarda «SİLİNMİŞ KULLANICI» görünür.
 *
 * Bağlı kayıtlar şemadan bulunur (sabit liste yok): users.id'ye yabancı anahtarla
 * bağlanan kolonlar + adı kullanıcıyı gösteren tam sayı kolonları (user_id, student_id,
 * teacher_id, guardian_id, counselor_id, *_by …). Yeni tablo eklendiğinde ek iş yoktur.
 */
final class UserPurge
{
    public const ANON_FIRST = 'SİLİNMİŞ';
    public const ANON_LAST  = 'KULLANICI';
    public const ANON_PREFIX = 'silinmis_';

    /** Kullanıcıyla birlikte silinen kişisel satırlar (bağlı kayıt sayılmaz). tablo => kolon */
    public const OWN = [
        'user_sessions'      => 'user_id',
        'auth_sessions'      => 'user_id',
        'user_permissions'   => 'user_id',
        'push_subscriptions' => 'user_id',
        'notifications'      => 'user_id',
        'teacher_branches'   => 'user_id',
        'dp_reminder_log'    => 'user_id',
        'student_profiles'   => 'user_id',
    ];

    /**
     * İşlem geçmişinde (audit_logs) bu eylemler kişinin kendi oturum/şifre olaylarıdır;
     * «kim yaptı» kaydı sayılmaz, silmeyi engellemez (satırlar silinmez, geçmişte kalır).
     */
    public const AUTH_ACTION_PREFIXES = [
        'LOGIN', 'LOGOUT', 'PASSWORD', 'PIN', 'SESSION', 'REMEMBER', 'FORCE_PASSWORD', 'DOUBLE_SUBMIT',
    ];

    /** Anonimleştirmede users tablosunda temizlenen kişisel kolonlar (varsa). */
    public const USER_PERSONAL = [
        'email', 'phone', 'tc_no', 'address', 'birth_date', 'gender', 'avatar', 'photo', 'photo_path',
        'profile_photo', 'notes', 'note', 'pin_hash', 'pin_set_at', 'temp_password_expires_at', 'last_login_at',
    ];

    /** Anonimleştirmede student_profiles'ta temizlenen kişisel kolonlar (varsa). */
    public const PROFILE_PERSONAL = [
        'birth_date', 'anne_adi', 'baba_adi', 'gender', 'address', 'city', 'district', 'blood_type',
        'health_notes', 'notes', 'anne_tlf', 'baba_tlf', 'photo_path', 'school_name', 'tc_no', 'phone',
    ];

    /** Tablo adı → ekranda görünen ad. Listede olmayan tablo kendi adıyla görünür. */
    public const LABELS = [
        'payments' => 'Ödemeler', 'refunds' => 'Geri ödemeler', 'contracts' => 'Sözleşmeler',
        'installments' => 'Taksitler', 'payment_allocations' => 'Ödeme dağıtımları',
        'contract_price_history' => 'Ücret geçmişi', 'contract_documents' => 'Sözleşme belgeleri',
        'cash_movements' => 'Kasa hareketleri', 'cash_closings' => 'Gün sonu kapanışları',
        'cash_closing_lines' => 'Gün sonu satırları', 'cash_transfers' => 'Kasa transferleri',
        'cash_handovers' => 'Kasa devirleri', 'cash_month_reports' => 'Aylık kasa dökümleri',
        'expenses' => 'Giderler', 'staff_salaries' => 'Maaşlar', 'receipt_sequences' => 'Makbuz numaraları',
        'finance_share_logs' => 'Makbuz paylaşımları', 'finance_reminder_log' => 'Ödeme hatırlatma SMS kayıtları',
        'payment_reminders' => 'Ödeme hatırlatmaları', 'sms_logs' => 'SMS kayıtları', 'sms_batches' => 'SMS gönderimleri',
        'class_enrollments' => 'Şube kayıtları', 'classes' => 'Şubeler', 'class_schedules' => 'Ders programı satırları',
        'attendance_sessions' => 'Yoklamalar', 'attendance_records' => 'Yoklama kayıtları',
        'attendance_warnings' => 'Yoklama uyarıları', 'assignments' => 'Ödevler',
        'assignment_submissions' => 'Ödev teslimleri', 'exams' => 'Sınavlar', 'exam_results' => 'Sınav sonuçları',
        'exam_subject_results' => 'Ders bazlı sınav sonuçları', 'guidance_notes' => 'Rehberlik notları',
        'etut_bookings' => 'Etüt randevuları', 'etut_slots' => 'Etüt saatleri',
        'student_guardian_links' => 'Öğrenci–veli bağları', 'announcements' => 'Duyurular',
        'messages' => 'Mesajlar', 'message_recipients' => 'Mesaj alıcıları', 'feedback' => 'Geri bildirimler',
        'audit_logs' => 'İşlem geçmişi', 'db_backup_events' => 'Yedek indirme kayıtları',
        'db_backups' => 'Veritabanı yedekleri', 'dp_teachers' => 'Ders programı öğretmenleri',
        'dp_lessons' => 'Ders programı dersleri', 'dp_closed' => 'Ders programı kapalı saatler',
        'dp_changes' => 'Ders programı işlem geçmişi', 'dp_versions' => 'Ders programı sürümleri',
        'users' => 'Başka kullanıcı kayıtları', 'user_permissions' => 'Verdiği yetkiler',
        'terms' => 'Dönemler', 'courses' => 'Dersler', 'gallery' => 'Galeri', 'schools' => 'Okul listesi',
        'student_profiles' => 'Öğrenci profilleri (danışman)', 'student_admin_notes' => 'Öğrenci idareci notları',
        'bursluluk_applications' => 'Bursluluk başvuruları',
        'interviews' => 'Görüşmeler',
    ];

    private const INT_TYPES = ['int', 'bigint', 'mediumint', 'smallint', 'tinyint'];

    // ------------------------------------------------------------------
    // Saf yardımcılar
    // ------------------------------------------------------------------

    /** Kolon adı bir kullanıcı kimliğini mi gösteriyor? */
    public static function columnLooksLikeUserRef(string $column): bool
    {
        $c = strtolower($column);
        return (bool) preg_match(
            '/^(?:[a-z0-9_]*_)?(?:user|student|teacher|guardian|counselor|advisor)_id$|^(?:sender|recipient|receiver|author)_id$|^[a-z0-9]+(?:_[a-z0-9]+)*_by$/',
            $c
        );
    }

    public static function isAuthAction(string $action): bool
    {
        $a = strtoupper(trim($action));
        foreach (self::AUTH_ACTION_PREFIXES as $p) {
            if (str_starts_with($a, $p)) {
                return true;
            }
        }
        return false;
    }

    public static function anonUsername(int $id): string
    {
        return self::ANON_PREFIX . $id;
    }

    /** Kullanıcı satırı daha önce anonimleştirilmiş mi? */
    public static function isAnonymized(array $user): bool
    {
        $id = (int) ($user['id'] ?? 0);
        return $id > 0 && (string) ($user['username'] ?? '') === self::anonUsername($id);
    }

    public static function label(string $table): string
    {
        return self::LABELS[$table] ?? $table;
    }

    /** Silinecek fotoğrafın güvenli dosya yolu (yalnız uploads/students altındaki tek dosya). */
    public static function photoFile(?string $path, string $root): ?string
    {
        $p = trim((string) $path);
        if ($p === '' || !preg_match('#^uploads/students/[A-Za-z0-9_.-]+$#', $p) || str_contains($p, '..')) {
            return null;
        }
        return rtrim($root, '/') . '/' . $p;
    }

    /**
     * Temizlenen kolona yazılacak değer: boş olabiliyorsa NULL; olamıyorsa metinde '' (tekil ise
     * kullanıcıya özgü kısa işaret), sayıda 0. Yazılamayacak tür için false (kolon atlanır).
     *
     * @param array{nullable?:bool,unique?:bool,len?:?int,type?:string} $meta
     * @return mixed
     */
    public static function blankValue(array $meta, int $userId)
    {
        if (!empty($meta['nullable'])) {
            return null;
        }
        $type = strtolower((string) ($meta['type'] ?? 'varchar'));
        if (in_array($type, ['varchar', 'char', 'text', 'tinytext', 'mediumtext', 'longtext'], true)) {
            if (!empty($meta['unique'])) {
                $mark = 'x' . $userId;
                $len  = (int) ($meta['len'] ?? 0);
                return ($len > 0 && strlen($mark) > $len) ? substr($mark, -$len) : $mark;
            }
            return '';
        }
        if (in_array($type, self::INT_TYPES, true) || in_array($type, ['decimal', 'float', 'double'], true)) {
            return 0;
        }
        return false;
    }

    /**
     * Sayım sonucunu gruplar: engelleyen (bağlı kayıt) ve kendine ait (birlikte silinecek).
     *
     * @param list<array{table:string,column:string,label:string,count:int,own:bool}> $entries
     * @return array{blocking:list<array>, own:list<array>, total:int}
     */
    public static function summarize(array $entries): array
    {
        $blocking = [];
        $own      = [];
        $total    = 0;
        foreach ($entries as $e) {
            $n = (int) $e['count'];
            if ($n === 0) {
                continue;
            }
            if (!empty($e['own'])) {
                $own[] = $e;
                continue;
            }
            // Aynı tablo birden çok kolonla bağlıysa tek satırda topla.
            $key = $e['table'];
            if (isset($blocking[$key])) {
                $blocking[$key]['count'] = ($blocking[$key]['count'] < 0 || $n < 0) ? -1 : $blocking[$key]['count'] + $n;
            } else {
                $blocking[$key] = ['table' => $e['table'], 'label' => $e['label'], 'count' => $n];
            }
            $total += max(0, $n);
        }
        return ['blocking' => array_values($blocking), 'own' => $own, 'total' => $total];
    }

    /** «Ödemeler (3), Yoklama kayıtları (12)» biçiminde neden metni. */
    public static function reasonText(array $blocking): string
    {
        $parts = [];
        foreach ($blocking as $b) {
            $parts[] = $b['count'] < 0 ? $b['label'] . ' (denetlenemedi)' : $b['label'] . ' (' . (int) $b['count'] . ')';
        }
        return implode(', ', $parts);
    }

    // ------------------------------------------------------------------
    // Şema keşfi (MySQL information_schema)
    // ------------------------------------------------------------------

    /**
     * users.id'ye bağlanan kolonlar.
     *
     * @return list<array{table:string,column:string,label:string,own:bool,where:string}>
     */
    public static function discover(\PDO $db): array
    {
        $found = [];
        $add = static function (string $t, string $c) use (&$found): void {
            $found[$t . '.' . $c] = [$t, $c];
        };

        $cols = $db->query("
            SELECT c.TABLE_NAME AS t, c.COLUMN_NAME AS c
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES tb
              ON tb.TABLE_SCHEMA = c.TABLE_SCHEMA AND tb.TABLE_NAME = c.TABLE_NAME AND tb.TABLE_TYPE = 'BASE TABLE'
            WHERE c.TABLE_SCHEMA = DATABASE()
              AND c.DATA_TYPE IN ('int','bigint','mediumint','smallint')
        ")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($cols as $r) {
            if (self::columnLooksLikeUserRef((string) $r['c'])) {
                $add((string) $r['t'], (string) $r['c']);
            }
        }

        try {
            $fks = $db->query("
                SELECT TABLE_NAME AS t, COLUMN_NAME AS c
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_NAME = 'users' AND REFERENCED_COLUMN_NAME = 'id'
            ")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($fks as $r) {
                $add((string) $r['t'], (string) $r['c']);
            }
        } catch (\Throwable $e) {
            // Yabancı anahtar listesi okunamazsa ad kuralı yeterli.
        }

        $refs = [];
        foreach ($found as [$t, $c]) {
            $refs[] = self::ref($t, $c);
        }
        if (SchemaCache::tableExists($db, 'dp_closed')) {
            $refs[] = ['table' => 'dp_closed', 'column' => 'owner_id', 'label' => self::label('dp_closed'), 'own' => false, 'where' => "owner_type = 'ogretmen'"];
        }
        return $refs;
    }

    /** Tek bir bağlantı tanımı (testler de bunu kullanır). */
    public static function ref(string $table, string $column): array
    {
        $own   = (self::OWN[$table] ?? null) === $column;
        $where = '';
        if ($table === 'audit_logs' && $column === 'user_id') {
            $conds = [];
            foreach (self::AUTH_ACTION_PREFIXES as $p) {
                $conds[] = "action NOT LIKE '" . $p . "%'";
            }
            $where = implode(' AND ', $conds);
        } elseif ($table === 'users') {
            $where = "id <> `{$column}`";
        }
        return ['table' => $table, 'column' => $column, 'label' => self::label($table), 'own' => $own, 'where' => $where];
    }

    // ------------------------------------------------------------------
    // Sayım, silme, anonimleştirme
    // ------------------------------------------------------------------

    /**
     * Her kullanıcı için tablo/kolon başına kayıt sayısı (kolon başına TEK gruplu sorgu).
     * Sorgusu çalışmayan bağ -1 sayılır (silmeyi engeller).
     *
     * @param list<int> $userIds
     * @return array<int, list<array{table:string,column:string,label:string,count:int,own:bool}>>
     */
    public static function counts(\PDO $db, array $refs, array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $i): bool => $i > 0)));
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [];
        }
        if (!$ids) {
            return $out;
        }
        foreach ($refs as $ref) {
            $t = (string) $ref['table'];
            $c = (string) $ref['column'];
            if (!preg_match('/^[A-Za-z0-9_]+$/', $t) || !preg_match('/^[A-Za-z0-9_]+$/', $c)) {
                continue;
            }
            $got = [];
            $ok  = true;
            foreach (array_chunk($ids, 500) as $chunk) {
                $in  = implode(',', array_fill(0, count($chunk), '?'));
                $sql = "SELECT `{$c}` AS uid, COUNT(*) AS n FROM `{$t}` WHERE `{$c}` IN ({$in})"
                     . ($ref['where'] !== '' ? ' AND ' . $ref['where'] : '')
                     . " GROUP BY `{$c}`";
                try {
                    $st = $db->prepare($sql);
                    $st->execute($chunk);
                    foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                        $got[(int) $r['uid']] = (int) $r['n'];
                    }
                } catch (\Throwable $e) {
                    error_log("UserPurge::counts {$t}.{$c}: " . $e->getMessage());
                    $ok = false;
                }
            }
            foreach ($ids as $id) {
                $n = $ok ? ($got[$id] ?? 0) : -1;
                if ($n !== 0) {
                    $out[$id][] = ['table' => $t, 'column' => $c, 'label' => (string) $ref['label'], 'count' => $n, 'own' => (bool) $ref['own']];
                }
            }
        }
        return $out;
    }

    /**
     * Kalıcı silme. Bağlı kayıt çıkarsa hiçbir şey silinmez.
     *
     * @return array{ok:bool, blocking:list<array>, deleted_own:array<string,int>, photo:?string}
     */
    public static function purge(\PDO $db, int $userId, array $refs): array
    {
        $result = ['ok' => false, 'blocking' => [], 'deleted_own' => [], 'photo' => null];
        $own = [];
        foreach ($refs as $r) {
            if (!empty($r['own'])) {
                $own[(string) $r['table']] = (string) $r['column'];
            }
        }

        $db->beginTransaction();
        try {
            $sum = self::summarize(self::counts($db, $refs, [$userId])[$userId] ?? []);
            if ($sum['blocking']) {
                $db->rollBack();
                $result['blocking'] = $sum['blocking'];
                return $result;
            }

            if (isset($own['student_profiles'])) {
                try {
                    $st = $db->prepare('SELECT photo_path FROM student_profiles WHERE user_id = ? LIMIT 1');
                    $st->execute([$userId]);
                    $p = $st->fetchColumn();
                    $result['photo'] = $p !== false && $p !== null ? (string) $p : null;
                } catch (\Throwable $e) {
                    $result['photo'] = null;
                }
            }

            foreach ($own as $t => $c) {
                $st = $db->prepare("DELETE FROM `{$t}` WHERE `{$c}` = ?");
                $st->execute([$userId]);
                $result['deleted_own'][$t] = $st->rowCount();
            }

            $del = $db->prepare("DELETE FROM users WHERE id = ? AND status IN ('passive', 'inactive')");
            $del->execute([$userId]);
            if ($del->rowCount() < 1) {
                $db->rollBack();
                return ['ok' => false, 'blocking' => [], 'deleted_own' => [], 'photo' => null];
            }
            $db->commit();
            $result['ok'] = true;
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Kolon bilgisi: boş olabilir mi, tekil mi, uzunluk, tür.
     *
     * @return array<string, array{nullable:bool,unique:bool,len:?int,type:string}>
     */
    public static function columnMeta(\PDO $db, string $table): array
    {
        $meta = [];
        $st = $db->prepare("
            SELECT COLUMN_NAME, IS_NULLABLE, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ");
        $st->execute([$table]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $meta[(string) $r['COLUMN_NAME']] = [
                'nullable' => strtoupper((string) $r['IS_NULLABLE']) === 'YES',
                'unique'   => false,
                'len'      => $r['CHARACTER_MAXIMUM_LENGTH'] !== null ? (int) $r['CHARACTER_MAXIMUM_LENGTH'] : null,
                'type'     => strtolower((string) $r['DATA_TYPE']),
            ];
        }
        try {
            $st = $db->prepare("
                SELECT COLUMN_NAME FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0
            ");
            $st->execute([$table]);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $c) {
                if (isset($meta[$c])) {
                    $meta[$c]['unique'] = true;
                }
            }
        } catch (\Throwable $e) {
            // Tekillik okunamazsa metin alanları yine '' alır.
        }
        return $meta;
    }

    /**
     * Anonimleştirme: kişisel alanlar temizlenir, giriş kapanır, ad «SİLİNMİŞ KULLANICI» olur.
     * Kişiye ait geçici satırlar (oturum, bildirim, yetki istisnası, branş) silinir; öğrenci
     * profili silinmez, kişisel alanları temizlenir. İşlem kayıtlarına (ödeme, yoklama …) dokunulmaz.
     *
     * @param list<array>          $refs        discover() sonucu (kişiye ait satırlar buradan silinir)
     * @param array<string, array> $userMeta    columnMeta($db,'users')
     * @param array<string, array> $profileMeta columnMeta($db,'student_profiles') (tablo yoksa [])
     * @return array{photo:?string, cleared:list<string>}
     */
    public static function anonymize(\PDO $db, int $userId, array $refs, array $userMeta, array $profileMeta, string $unknownHash): array
    {
        $result = ['photo' => null, 'cleared' => []];

        $set  = ['username = ?', 'first_name = ?', 'last_name = ?'];
        $vals = [self::anonUsername($userId), self::ANON_FIRST, self::ANON_LAST];
        if (isset($userMeta['password_hash'])) {
            $set[] = 'password_hash = ?';
            $vals[] = $unknownHash;
        }
        if (isset($userMeta['status'])) {
            $set[] = "status = 'passive'";
        }
        if (isset($userMeta['must_change_password'])) {
            $set[] = 'must_change_password = 0';
        }
        if (isset($userMeta['session_version'])) {
            $set[] = 'session_version = session_version + 1';
        }
        foreach (self::USER_PERSONAL as $c) {
            if (!isset($userMeta[$c])) {
                continue;
            }
            $v = self::blankValue($userMeta[$c], $userId);
            if ($v === false) {
                continue;
            }
            $set[] = "`{$c}` = ?";
            $vals[] = $v;
            $result['cleared'][] = $c;
        }

        $db->beginTransaction();
        try {
            if ($profileMeta) {
                if (isset($profileMeta['photo_path'])) {
                    $st = $db->prepare('SELECT photo_path FROM student_profiles WHERE user_id = ? LIMIT 1');
                    $st->execute([$userId]);
                    $p = $st->fetchColumn();
                    $result['photo'] = $p !== false && $p !== null ? (string) $p : null;
                }
                $pSet  = [];
                $pVals = [];
                foreach (self::PROFILE_PERSONAL as $c) {
                    if (!isset($profileMeta[$c])) {
                        continue;
                    }
                    $v = self::blankValue($profileMeta[$c], $userId);
                    if ($v === false) {
                        continue;
                    }
                    $pSet[]  = "`{$c}` = ?";
                    $pVals[] = $v;
                }
                if ($pSet) {
                    $pVals[] = $userId;
                    $db->prepare('UPDATE student_profiles SET ' . implode(', ', $pSet) . ' WHERE user_id = ?')->execute($pVals);
                }
            }

            $vals[] = $userId;
            $up = $db->prepare('UPDATE users SET ' . implode(', ', $set) . " WHERE id = ? AND status IN ('passive', 'inactive')");
            $up->execute($vals);
            if ($up->rowCount() < 1) {
                throw new \RuntimeException('Pasif kullanıcı bulunamadı.');
            }

            foreach ($refs as $r) {
                $t = (string) $r['table'];
                if (empty($r['own']) || $t === 'student_profiles') {
                    continue;
                }
                $db->prepare("DELETE FROM `{$t}` WHERE `" . $r['column'] . "` = ?")->execute([$userId]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $result;
    }

    /** Fotoğraf dosyasını siler (başka kayıt aynı dosyayı göstermiyorsa). */
    public static function removePhoto(?string $path): void
    {
        $file = self::photoFile($path, defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__));
        if ($file !== null && is_file($file)) {
            @unlink($file);
        }
    }
}
