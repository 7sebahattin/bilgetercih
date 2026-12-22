<?php
require_once __DIR__ . '/Phone.php';

/**
 * AttendanceNotify — yoklamadan veliye giden bildirim ve SMS (v82, v110).
 *
 * Kurallar (v110, kullanıcı kararı):
 *   - Mesaj yalnız «gelmedi» ve «geç» için gider; «katıldı» için hiçbir mesaj (düzeltme dahil) gitmez.
 *     Yoklamada «mazeretli» seçeneği yoktur; eski mazeretli kayıtlar durur, onlar için de mesaj gitmez.
 *   - SMS her yoklama kaydında kendiliğinden gider, formda seçenek yoktur. Metin kısadır (dakika / not yok).
 *   - Uygulama içi bildirim (+ Web Push) tüm aktif velilere, yalnız öğrencinin durumu DEĞİŞTİĞİNDE gider.
 *   - Aynı ders için aynı durum SMS'i bir kez gider (sms_logs'tan okunur; başarısız gönderim yeniden denenir).
 *   - Geçmiş günün yoklaması düzeltilirken yalnız durumu DEĞİŞEN öğrencinin velisine SMS gider: SMS'siz dönemden
 *     kalan kayıt yeniden kaydedilince haftalar öncesinin mesajı toplu gitmesin.
 */
final class AttendanceNotify
{
    /** «ALİ ŞAHİN, 22.12.2026 09:00 MATEMATİK» (ders saati, aynı günün aynı adlı iki dersini ayırır) */
    public static function subject(string $student, string $date, string $timeStart, string $course): string
    {
        $time = substr($timeStart, 0, 5);
        return $student . ', ' . date('d.m.Y', strtotime($date) ?: time()) . ($time !== '' ? ' ' . $time : '') . ' ' . $course;
    }

    /** @return array{title:string,body:string} */
    public static function message(string $student, string $subject, string $status): array
    {
        return match ($status) {
            'late'  => ['title' => "Geç Katılım Bildirimi: {$student}", 'body' => "{$subject} dersine geç katılmıştır."],
            default => ['title' => "Devamsızlık Bildirimi: {$student}", 'body' => "{$subject} dersine katılmamıştır."],
        };
    }

    public static function smsText(string $body): string
    {
        return "Sayın Veli, {$body} Bilginize sunarız.";
    }

    /** Gönderilmiş SMS metninin bildirdiği durum: absent | late | ok (v110 öncesi düzeltme mesajı). */
    public static function kindOf(string $smsText): string
    {
        return match (true) {
            str_contains($smsText, 'düzeltildi')    => 'ok',
            str_contains($smsText, 'katılmamıştır') => 'absent',
            default                                 => 'late',
        };
    }

    /** Veliye mesaj giden durumlar. */
    public static function alert(?string $status): bool
    {
        return $status === 'absent' || $status === 'late';
    }

    /** Uygulama içi bildirim: mesaj giden bir duruma YENİ mi geçti? */
    public static function needsNotice(?string $old, string $new): bool
    {
        return self::alert($new) && $old !== $new;
    }

    /** SMS: bu ders için gönderilen son SMS'in durumu ($last) ile şimdiki durum farklı mı? */
    public static function needsSms(?string $last, string $new): bool
    {
        return self::alert($new) && $last !== $new;
    }

    /**
     * Öğrenci kartı › Devamsızlık: bir ders için veliye giden SMS'ler (en yeni önce, aynı metin bir kez).
     * @param array<int,array> $logs SmsBatches::forStudent() satırları
     * @return array<int,array>
     */
    public static function forLesson(array $logs, int $studentId, string $student, string $date, string $timeStart, string $course): array
    {
        $needle = self::subject('', $date, $timeStart, $course) . ' ders';
        $out    = [];
        foreach ($logs as $l) {
            $text = (string) ($l['message'] ?? '');
            if (!str_starts_with($text, 'Sayın Veli, ') || !str_contains($text, $needle)) {
                continue;
            }
            // Kardeşler aynı veli numarasını paylaşır: öğrenci kimliği yoksa ad tutmalı
            $sid = (int) ($l['student_id'] ?? 0);
            if ($sid > 0 ? $sid !== $studentId : !str_starts_with($text, 'Sayın Veli, ' . $student . ',')) {
                continue;
            }
            $key = $text . '|' . ($l['status'] ?? '');
            $out[$key] ??= $l;
        }
        return array_values($out);
    }

    // ── Veritabanı ──────────────────────────────────────────────────

    /** Aktif veliler (birincil, sonra telefonu olan önce). @return array<int,array> öğrenci => veliler */
    public static function guardians(\PDO $db, array $studentIds): array
    {
        if (!$studentIds) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($studentIds), '?'));
        $st = $db->prepare("
            SELECT sgl.student_id, u.id, u.first_name, u.last_name, u.phone, sgl.is_primary
            FROM student_guardian_links sgl
            JOIN users u ON u.id = sgl.guardian_id
            WHERE sgl.student_id IN ({$ph}) AND u.status = 'active'
            ORDER BY sgl.is_primary DESC, (u.phone IS NOT NULL AND u.phone <> '') DESC, sgl.id ASC
        ");
        $st->execute(array_values($studentIds));
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $g) {
            $out[(int) $g['student_id']][] = $g;
        }
        return $out;
    }

    /**
     * SMS alacak veliler: öğrenci kartında «★ Öncelikli» (is_primary=1) işaretli geçerli cep telefonlu tüm veliler.
     * Hiçbir velide is_primary=1 yoksa (eski veri) geçerli cep telefonu olan ilk veliye düşer.
     * Aynı numara tekrar etmez.
     *
     * @return array<int,array>
     */
    public static function smsGuardians(array $guardians): array
    {
        $primaries = array_values(array_filter($guardians, static fn (array $g): bool => !empty($g['is_primary'])));
        $pool      = $primaries !== [] ? $primaries : $guardians;
        $single    = $primaries === [];
        $out       = [];
        $seen      = [];
        foreach ($pool as $g) {
            $norm = Phone::normalize((string) ($g['phone'] ?? ''));
            if ($norm === null || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $out[]       = $g;
            if ($single) {
                break;
            }
        }
        return $out;
    }

    /** SMS alacak ilk öncelikli veli: geçerli cep telefonu olan ilk öncelikli veli; yoksa null. */
    public static function smsGuardian(array $guardians): ?array
    {
        return self::smsGuardians($guardians)[0] ?? null;
    }

    /**
     * Ders gününden bu yana BAŞARIYLA gönderilen SMS'ler (en yeni son).
     * @return array<int,array{phone:string,message:string,created_at:string}>
     */
    public static function sentLog(\PDO $db, array $phones, string $sinceDate): array
    {
        $phones = array_values(array_unique(array_filter(array_map(static fn ($p): string => Phone::local((string) $p), $phones))));
        if (!$phones) {
            return [];
        }
        try {
            $ph = implode(',', array_fill(0, count($phones), '?'));
            $st = $db->prepare("SELECT phone, message, created_at FROM sms_logs
                WHERE created_at >= ? AND status = 'sent' AND phone IN ({$ph}) ORDER BY id");
            $st->execute(array_merge([$sinceDate . ' 00:00:00'], $phones));
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('[yoklama_sms_log] ' . get_class($e) . ': ' . $e->getMessage());
            return [];
        }
    }

    /** Bu ders ve numara için son başarılı SMS; yoksa null. */
    public static function lastSent(array $log, string $phone, string $subject): ?array
    {
        $prefix = 'Sayın Veli, ' . $subject . ' ders';
        $phone  = Phone::local($phone);
        $last   = null;
        foreach ($log as $r) {
            if ($r['phone'] === $phone && str_starts_with((string) $r['message'], $prefix)) {
                $last = $r;
            }
        }
        return $last;
    }

    /** Aynı dersin artık geçersiz, okunmamış bildirimleri okundu sayılır (rozette yanlış uyarı kalmasın). */
    private static function retire(\PDO $db, array $guardians, string $subject): void
    {
        try {
            $st = $db->prepare("UPDATE notifications SET is_read = 1
                WHERE user_id = ? AND type = 'absence' AND is_read = 0 AND LEFT(body, CHAR_LENGTH(?)) = ?");
            foreach ($guardians as $g) {
                $st->execute([(int) $g['id'], $subject . ' ders', $subject . ' ders']);
            }
        } catch (\Throwable $e) {
            error_log('[yoklama_bildirim] ' . get_class($e) . ': ' . $e->getMessage());
        }
    }

    /** Uygulama içi bildirim + Web Push. @return int bildirim sayısı */
    public static function notice(\PDO $db, array $guardians, int $studentId, array $msg, string $date): int
    {
        $url = '/panel/veli/ogrenci/' . $studentId . '/devamsizlik?ay=' . substr($date, 0, 7);
        $ins = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, 'absence', ?, ?, ?)");
        $n   = 0;
        foreach ($guardians as $g) {
            try {
                $ins->execute([(int) $g['id'], $msg['title'], $msg['body'], $url]);
                $n++;
                if (class_exists('WebPush')) {
                    WebPush::queue([(int) $g['id']], $msg['title'], $msg['body'], $url);
                }
            } catch (\Throwable $e) {
                error_log('[yoklama_bildirim] ' . get_class($e) . ': ' . $e->getMessage());
            }
        }
        return $n;
    }

    /**
     * Toplu SMS: tek API çağrısında gider; sağlayıcı yavaşken kayıt ekranı
     * öğrenci başına değil bir kez bekler.
     * @param array<int,array{phone:string,message:string}> $items
     * @return array{sent:int,reason:string}
     */
    public static function sms(array $items): array
    {
        if (!$items) {
            return ['sent' => 0, 'reason' => ''];
        }
        try {
            $sms = SmsService::getInstance();
            if (!$sms->isEnabled()) {
                return ['sent' => 0, 'reason' => 'SMS servisi devre dışı.'];
            }
            if (!$sms->isReady()) {
                return ['sent' => 0, 'reason' => 'SMS API bilgileri veya gönderici başlığı eksik.'];
            }
            $res = $sms->sendBulk($items);
            $err = is_string($res['message'] ?? null) && trim($res['message']) !== ''
                ? $res['message']
                : (is_array($res['raw'] ?? null) && is_string($res['raw']['description'] ?? ($res['raw']['message'] ?? null))
                    ? (string) ($res['raw']['description'] ?? $res['raw']['message'])
                    : 'Gönderim başarısız ya da telefon geçersiz.');
            return ['sent' => (int) $res['sent'], 'reason' => !empty($res['success']) ? '' : $err];
        } catch (\Throwable $e) {
            error_log('[yoklama_sms] ' . get_class($e) . ': ' . $e->getMessage());
            return ['sent' => 0, 'reason' => 'SMS gönderimi sırasında hata oluştu.'];
        }
    }

    /**
     * Kaydedilen yoklamanın bildirimleri. no_phone / no_guardian: mesaj gidemeyen öğrencilerin adları.
     * @param array<int,string> $old önceki durumlar (ilk kayıtta boş)
     * @param array<int,array{status:string}> $new kaydedilen durumlar
     * @return array{notified:int,sms:int,sms_wanted:int,no_phone:string[],no_guardian:string[],reason:string}
     */
    public static function dispatch(\PDO $db, array $old, array $new, string $date, string $timeStart, string $course): array
    {
        $out  = ['notified' => 0, 'sms' => 0, 'sms_wanted' => 0, 'no_phone' => [], 'no_guardian' => [], 'reason' => ''];
        $ids  = array_keys(array_filter($new, static fn (array $r, int $sid): bool =>
            self::alert($r['status']) || self::alert($old[$sid] ?? null), ARRAY_FILTER_USE_BOTH));
        if (!$ids) {
            return $out;
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("SELECT id, first_name, last_name FROM users WHERE id IN ({$ph})");
        $st->execute($ids);
        $names = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $u) {
            $names[(int) $u['id']] = trim($u['first_name'] . ' ' . $u['last_name']);
        }
        $guardians  = self::guardians($db, $ids);
        $smsTargets = array_map([self::class, 'smsGuardians'], $guardians);
        $allPhones  = array_map('strval', array_column(array_merge([], ...array_values($smsTargets)), 'phone'));
        $log        = self::sentLog($db, $allPhones, $date);
        $isToday    = $date === date('Y-m-d');
        $items      = [];
        foreach ($ids as $sid) {
            $status  = $new[$sid]['status'];
            $changed = ($old[$sid] ?? null) !== $status;
            $name    = $names[$sid] ?? 'Öğrenci';
            $subject = self::subject($name, $date, $timeStart, $course);
            if ($changed) {
                self::retire($db, $guardians[$sid] ?? [], $subject);
            }
            if (!self::alert($status)) {
                continue; // «Katıldı»: mesaj yok
            }
            $msg = self::message($name, $subject, $status);
            if (self::needsNotice($old[$sid] ?? null, $status)) {
                $out['notified'] += self::notice($db, $guardians[$sid] ?? [], $sid, $msg, $date);
            }
            if (!$changed && !$isToday) {
                continue;
            }
            if (empty($guardians[$sid])) {
                $out['no_guardian'][] = $name;
                continue;
            }
            if (empty($smsTargets[$sid])) {
                $out['no_phone'][] = $name;
                continue;
            }
            foreach ($smsTargets[$sid] as $tg) {
                $phone = (string) ($tg['phone'] ?? '');
                $last  = self::lastSent($log, $phone, $subject);
                if (self::needsSms($last ? self::kindOf($last['message']) : null, $status)) {
                    $items[] = [
                        'phone'      => $phone,
                        'message'    => self::smsText($msg['body']),
                        'student_id' => $sid,
                        'user_id'    => isset($tg['id']) ? (int) $tg['id'] : null,
                    ];
                }
            }
        }
        $out['sms_wanted'] = count($items);
        // Sağlayıcı yavaşken öğretmenin öteki sayfaları oturum kilidinde beklemesin
        $reopen = $items && session_status() === PHP_SESSION_ACTIVE;
        if ($reopen) {
            session_write_close();
        }
        $res = self::sms($items);
        if ($reopen) {
            @session_start();
        }
        $out['sms']    = $res['sent'];
        $out['reason'] = $res['reason'];
        return $out;
    }
}
