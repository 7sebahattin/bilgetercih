<?php
/**
 * SubstituteAttendance — geçici (yerine) derse giren öğretmenin yoklaması (v74).
 *
 * Kurallar (kullanıcı kararı):
 *   - Öğretmenin o anda kendi dersi varsa «Geçici Derse Gir» düğmesi görünmez.
 *   - Yalnız bugünün, başka öğretmene ait ve şu an işlenen dersleri seçilir (başlamadan / bittikten
 *     sonra GRACE dakika pay vardır). Kendi dersiyle saati çakışan ders seçilemez.
 *   - Başkasının aldığı yoklama açılmaz; öğretmen kendi aldığını o gün içinde düzeltebilir.
 */
final class SubstituteAttendance
{
    /** Ders başlamadan önce ve bittikten sonra listede kalma payı (dk). */
    public const GRACE = 10;
    /** Form açıkken süre dolarsa kayıt için tanınan ek pay (dk). */
    public const SAVE_GRACE = 30;

    /** «09:40:00» → 580 */
    public static function minutes(string $time): int
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', $time, $m) ? (int) $m[1] * 60 + (int) $m[2] : 0;
    }

    /** Dersin şu ana göre durumu: simdi | birazdan | bitti; pay dışındaysa null. */
    public static function phase(string $start, string $end, int $now, int $extra = 0): ?string
    {
        $s = self::minutes($start);
        $e = self::minutes($end);
        if ($now >= $s && $now < $e) {
            return 'simdi';
        }
        if ($now < $s) {
            return $s - $now <= self::GRACE ? 'birazdan' : null;
        }
        return $now - $e <= self::GRACE + $extra ? 'bitti' : null;
    }

    /** Öğretmenin şu anda kendi dersi var mı? */
    public static function busyNow(array $own, int $now): bool
    {
        foreach ($own as $o) {
            if ($now >= self::minutes((string) $o['time_start']) && $now < self::minutes((string) $o['time_end'])) {
                return true;
            }
        }
        return false;
    }

    private static function clashes(array $lesson, array $own): bool
    {
        foreach ($own as $o) {
            if (self::minutes((string) $lesson['time_start']) < self::minutes((string) $o['time_end'])
                && self::minutes((string) $o['time_start']) < self::minutes((string) $lesson['time_end'])) {
                return true;
            }
        }
        return false;
    }

    /** Günün tüm dersleri içinden öğretmenin kendi dersleri. */
    public static function own(array $lessons, int $teacherId): array
    {
        return array_values(array_filter($lessons, static fn (array $l): bool => (int) $l['teacher_id'] === $teacherId));
    }

    /**
     * Seçilebilir dersler + öğretmenin bugün geçici olarak aldıkları. Satıra eklenir:
     * phase, mine (yoklamayı ben aldım), taken (başkası aldı). Şu an işlenen dersler önce gelir.
     */
    public static function candidates(array $lessons, int $teacherId, int $now, int $extra = 0): array
    {
        $own = self::own($lessons, $teacherId);
        $out = [];
        foreach ($lessons as $l) {
            if ((int) $l['teacher_id'] === $teacherId) {
                continue;
            }
            $l['mine']  = !empty($l['session_id']) && (int) $l['session_teacher_id'] === $teacherId;
            $l['taken'] = !empty($l['session_id']) && !$l['mine'];
            $l['phase'] = self::phase((string) $l['time_start'], (string) $l['time_end'], $now, $extra);
            if ($l['mine'] || ($l['phase'] !== null && !self::clashes($l, $own))) {
                $out[] = $l;
            }
        }
        $order = ['simdi' => 0, 'birazdan' => 1, 'bitti' => 2];
        usort($out, static fn (array $a, array $b): int =>
            [$order[$a['phase'] ?? ''] ?? 3, $a['time_start'], $a['class_name']]
            <=> [$order[$b['phase'] ?? ''] ?? 3, $b['time_start'], $b['class_name']]);
        return $out;
    }

    /** Dersi geçici öğretmen açabilir mi? Sorun yoksa null. */
    public static function problem(array $lessons, int $teacherId, int $scheduleId, int $now, bool $saving = false): ?string
    {
        foreach (self::candidates($lessons, $teacherId, $now, $saving ? self::SAVE_GRACE : 0) as $l) {
            if ((int) $l['schedule_id'] === $scheduleId) {
                return $l['taken'] ? 'Bu dersin yoklaması zaten alınmış.' : null;
            }
        }
        return 'Bu ders için şu anda geçici yoklama alınamaz.';
    }

    /** Aktif dönemin o gündeki tüm dersleri (yoklama durumu ile). */
    public static function lessons(\PDO $db, string $date, ?int $termId, ?string $academicYear): array
    {
        [$frag, $binds] = TermIsolation::classScope($db, 'class_schedules', 'cs', $termId, $academicYear);
        $st = $db->prepare("
            SELECT cs.id AS schedule_id, cs.class_id, cs.teacher_id, cs.time_start, cs.time_end,
                   cl.name AS class_name, co.name AS course_name, co.color_hex,
                   u.first_name AS teacher_first, u.last_name AS teacher_last,
                   ast.id AS session_id, ast.teacher_id AS session_teacher_id
            FROM class_schedules cs
            JOIN classes cl ON cl.id = cs.class_id AND cl.is_active = 1
            JOIN courses co ON co.id = cs.course_id
            JOIN users u    ON u.id  = cs.teacher_id
            LEFT JOIN attendance_sessions ast ON ast.schedule_id = cs.id AND ast.session_date = :date
            WHERE cs.is_active = 1 AND cs.day_of_week = :dow {$frag}
            ORDER BY cs.time_start, cl.name
        ");
        $st->execute([':date' => $date, ':dow' => (int) date('N', strtotime($date) ?: time())] + $binds);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }
}
