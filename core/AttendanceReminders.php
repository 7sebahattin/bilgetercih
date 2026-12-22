<?php
require_once __DIR__ . '/SubstituteAttendance.php';

/**
 * AttendanceReminders — alınmayan yoklama hatırlatmaları ve yönetime bildirim (v75, kullanıcı kararı).
 *
 * Öğretmene: (1) ders başladıktan 20 dk sonra, (2) bitimine 2 dk kala, (3) bittikten 5 dk sonra,
 * (4) sonraki ders saati başladıktan 5 dk sonra. Yönetici + muhasebeye: (5) 4. bildirimden 10 dk sonra;
 * günün son dersinde (ya da sonraki ders MAX_GAP'ten uzaksa) ders bittikten 30 dk sonra.
 * Yoklama alındığı anda kalan adımlar gitmez. scripts/dp_reminders_cron.php her dakika çağırır.
 */
final class AttendanceReminders
{
    public const SETTING     = 'attendance_reminders';
    public const STEP_MANAGER = 5;
    /** Sonraki ders bundan uzaksa ders «günün son dersi» gibi işlenir (dk). */
    public const MAX_GAP     = 60;
    /** Zamanlayıcı kaçırırsa telafi süresi (dk): öğretmen / yönetim. */
    private const WINDOW     = 5;
    private const WINDOW_MANAGER = 15;
    private const LOG_DAYS   = 30;
    private const MANAGER_ROLES = ['yonetici', 'muhasebe'];

    // ── Saf yardımcılar ─────────────────────────────────────────────

    /** Dersten sonraki ilk ders saatinin başlangıcı (kurum geneli); yoksa / çok uzaksa null. */
    public static function nextStart(int $end, array $starts): ?int
    {
        $after = array_filter($starts, static fn (int $s): bool => $s >= $end);
        $next  = $after ? min($after) : null;
        return $next !== null && $next - $end <= self::MAX_GAP ? $next : null;
    }

    /** Adım → günün dakikası. @return array<int,int> */
    public static function steps(int $start, int $end, ?int $next): array
    {
        $out = [];
        if ($start + 20 < $end - 2) {
            $out[1] = $start + 20;
        }
        $out[2] = $end - 2;
        $out[3] = $end + 5;
        if ($next !== null) {
            $out[4] = $next + 5;
            $out[self::STEP_MANAGER] = $next + 15;
        } else {
            $out[self::STEP_MANAGER] = $end + 30;
        }
        return $out;
    }

    /** Şu an gönderilecek adım: zamanı gelmiş en son adım, telafi süresi geçmediyse. */
    public static function dueStep(array $steps, int $now): ?int
    {
        $due = null;
        foreach ($steps as $step => $at) {
            if ($at <= $now && ($due === null || $at >= $steps[$due])) {
                $due = $step;
            }
        }
        if ($due === null) {
            return null;
        }
        $window = $due === self::STEP_MANAGER ? self::WINDOW_MANAGER : self::WINDOW;
        return $now - $steps[$due] < $window ? $due : null;
    }

    /**
     * Gönderilecekler: yoklaması alınmamış dersler; ortak dersin sınıfları tek kayıtta.
     * @return array<int,array{step:int,teacher_id:int,lessons:array}>
     */
    public static function due(array $lessons, int $now): array
    {
        $starts = array_map(static fn (array $l): int => SubstituteAttendance::minutes((string) $l['time_start']), $lessons);
        $out = [];
        foreach ($lessons as $l) {
            if (!empty($l['session_id'])) {
                continue;
            }
            $end  = SubstituteAttendance::minutes((string) $l['time_end']);
            $step = self::dueStep(self::steps(SubstituteAttendance::minutes((string) $l['time_start']), $end, self::nextStart($end, $starts)), $now);
            if ($step === null) {
                continue;
            }
            $key = implode('|', [$step, $l['teacher_id'], $l['time_start'], $l['course_name']]);
            $out[$key] ??= ['step' => $step, 'teacher_id' => (int) $l['teacher_id'], 'lessons' => []];
            $out[$key]['lessons'][] = $l;
        }
        return array_values($out);
    }

    /** «09:00 · 901, 902 MATEMATİK» */
    public static function label(array $lessons): string
    {
        return substr((string) $lessons[0]['time_start'], 0, 5) . ' · '
            . implode(', ', array_column($lessons, 'class_name')) . ' ' . $lessons[0]['course_name'];
    }

    public static function teacherText(int $step, array $lessons, bool $nextTaken = false): string
    {
        $l = self::label($lessons);
        return match ($step) {
            1       => "{$l}: dersin yoklaması henüz alınmadı.",
            2       => "{$l}: dersin bitmesine 2 dakika kaldı, yoklama alınmadı.",
            3       => "{$l}: ders bitti, yoklama hâlâ alınmadı.",
            default => "{$l}: sonraki ders başladı, bu dersin yoklaması hâlâ alınmadı."
                . ($nextTaken ? ' Sonraki dersin yoklamasını kullanabilirsiniz.' : ''),
        };
    }

    /** Şubenin bu dersten hemen sonraki dersi (yoklama durumu ile); yoksa null. */
    public static function nextLesson(array $lessons, int $scheduleId): ?array
    {
        $cur = null;
        foreach ($lessons as $l) {
            if ((int) $l['schedule_id'] === $scheduleId) {
                $cur = $l;
            }
        }
        $next = null;
        foreach ($cur === null ? [] : $lessons as $l) {
            if ((int) $l['class_id'] === (int) $cur['class_id'] && (int) $l['schedule_id'] !== $scheduleId
                && SubstituteAttendance::minutes((string) $l['time_start']) >= SubstituteAttendance::minutes((string) $cur['time_end'])
                && ($next === null || $l['time_start'] < $next['time_start'])) {
                $next = $l;
            }
        }
        return $next;
    }

    /** `dates.d` günündeki `cs` dersinin yoklaması eksik mi? (:tstart = dönemin ilk günü; öğrencisi olmayan şube sayılmaz) */
    public const PENDING_SQL = "dates.d >= :tstart
              AND EXISTS (SELECT 1 FROM class_enrollments ce WHERE ce.class_id = cs.class_id AND ce.left_at IS NULL
                  AND (ce.enrolled_at IS NULL OR DATE(ce.enrolled_at) <= dates.d))
              AND NOT EXISTS (SELECT 1 FROM attendance_sessions ast WHERE ast.schedule_id = cs.id AND ast.session_date = dates.d)";

    public static function termStart(?int $termId): string
    {
        $range = $termId ? TermController::dateRange($termId) : null;
        return $range[0] ?? '1970-01-01';
    }

    /** Öğrencisi olmayan şubenin yoklaması alınamaz: hatırlatma ve eksik listesine girmez (v80). */
    public static function withStudents(\PDO $db, array $lessons): array
    {
        if (!$lessons) {
            return [];
        }
        $ids = array_values(array_unique(array_map(static fn (array $l): int => (int) $l['class_id'], $lessons)));
        $st  = $db->prepare('SELECT DISTINCT class_id FROM class_enrollments WHERE left_at IS NULL AND class_id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute($ids);
        $has = array_flip(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN)));
        return array_values(array_filter($lessons, static fn (array $l): bool => isset($has[(int) $l['class_id']])));
    }

    /** Yönetim listesi: bitmiş ve yoklaması alınmamış dersler. */
    public static function missing(array $lessons, string $date, string $today, int $now): array
    {
        return array_values(array_filter($lessons, static fn (array $l): bool =>
            empty($l['session_id'])
            && ($date < $today || ($date === $today && SubstituteAttendance::minutes((string) $l['time_end']) <= $now))));
    }

    // ── Şema (migrasyon kartı attendance_reminders) ─────────────────

    /** @return array<string,bool> */
    public static function inspect(\PDO $db): array
    {
        return [
            'attendance_reminder_log' => SchemaCache::tableExists($db, 'attendance_reminder_log'),
            'attendance_warnings'     => SchemaCache::tableExists($db, 'attendance_warnings'),
        ];
    }

    public static function ready(\PDO $db): bool
    {
        return !in_array(false, self::inspect($db), true);
    }

    public static function apply(\PDO $db): string
    {
        $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $db->exec("CREATE TABLE IF NOT EXISTS attendance_reminder_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            schedule_id INT UNSIGNED NOT NULL,
            lesson_date DATE NOT NULL,
            step TINYINT UNSIGNED NOT NULL,
            sent_at DATETIME NOT NULL,
            UNIQUE KEY uq_att_reminder (schedule_id, lesson_date, step),
            KEY idx_att_reminder_date (lesson_date)
        )" . $tail);
        $db->exec("CREATE TABLE IF NOT EXISTS attendance_warnings (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            schedule_id INT UNSIGNED NOT NULL,
            lesson_date DATE NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            warned_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_att_warning_lesson (lesson_date, schedule_id)
        )" . $tail);
        SchemaCache::forget();
        return 'attendance_reminder_log ve attendance_warnings tabloları hazır.';
    }

    // ── Gönderim ────────────────────────────────────────────────────

    /** Yönetici + muhasebe (bu rollerden klonlanan özel roller dahil). @return int[] */
    private static function managerIds(\PDO $db): array
    {
        $ph  = implode(',', array_fill(0, count(self::MANAGER_ROLES), '?'));
        $sql = "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND (r.name IN ({$ph})";
        $b   = self::MANAGER_ROLES;
        if (SchemaCache::columnExists($db, 'roles', 'base_role')) {
            $sql .= " OR r.base_role IN ({$ph})";
            $b    = array_merge($b, self::MANAGER_ROLES);
        }
        $st = $db->prepare($sql . ')');
        $st->execute($b);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function notify(\PDO $db, array $userIds, string $title, string $body, string $url): void
    {
        $ins = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, ?, ?, ?, ?)");
        foreach ($userIds as $uid) {
            $ins->execute([$uid, DersProgramiYayin::notifType($db), $title, $body, $url]);
        }
        if (class_exists('WebPush')) {
            WebPush::queue($userIds, $title, $body, $url);
        }
    }

    /** Zamanlayıcının her dakikası. @return array{state:string,sent:int} */
    public static function run(\PDO $db): array
    {
        if (!self::ready($db)) {
            return ['state' => 'kurulmamis', 'sent' => 0];
        }
        // bool() katalog varsayılanını («1») okumaz
        if (SystemSettings::get(self::SETTING) !== '1') {
            return ['state' => 'kapali', 'sent' => 0];
        }
        $today = date('Y-m-d');
        $term  = $db->query("SELECT id, name, start_date, end_date FROM terms WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch(\PDO::FETCH_ASSOC);
        if (!$term || (!empty($term['start_date']) && $today < $term['start_date']) || (!empty($term['end_date']) && $today > $term['end_date'])) {
            return ['state' => 'donem_disi', 'sent' => 0];
        }
        $year    = preg_match('/(\d{4}-\d{4})/', (string) $term['name'], $m) ? $m[1] : null;
        $lessons = self::withStudents($db, SubstituteAttendance::lessons($db, $today, (int) $term['id'], $year));

        $log  = $db->prepare("INSERT IGNORE INTO attendance_reminder_log (schedule_id, lesson_date, step, sent_at) VALUES (?, ?, ?, ?)");
        $sent = 0;
        $late = [];
        foreach (self::due($lessons, SubstituteAttendance::minutes(date('H:i'))) as $g) {
            $new = [];
            foreach ($g['lessons'] as $l) {
                $log->execute([$l['schedule_id'], $today, $g['step'], date('Y-m-d H:i:s')]);
                if ($log->rowCount() > 0) {
                    $new[] = $l;
                }
            }
            if (!$new) {
                continue;
            }
            if ($g['step'] === self::STEP_MANAGER) {
                $late[] = $new[0]['teacher_first'] . ' ' . $new[0]['teacher_last'] . ' (' . self::label($new) . ')';
                continue;
            }
            $next = self::nextLesson($lessons, (int) $new[0]['schedule_id']);
            self::notify($db, [$g['teacher_id']], 'Yoklama alınmadı', self::teacherText($g['step'], $new, !empty($next['session_id'])),
                '/panel/yoklama?program_id=' . (int) $new[0]['schedule_id'] . '&tarih=' . $today);
            $sent++;
        }
        // Aynı dakikada düşen öğretmenler yönetime tek bildirimde gider
        if ($late) {
            $more = count($late) - 3;
            $body = 'Yoklama almadı: ' . implode('; ', array_slice($late, 0, 3)) . ($more > 0 ? " ve {$more} ders daha" : '')
                . '. Öğretmeni uyarmak için dokunun.';
            self::notify($db, self::managerIds($db), 'Alınmayan yoklama', $body, '/panel/yoklama/alinmayan?tarih=' . $today);
            $sent++;
        }
        $db->prepare("DELETE FROM attendance_reminder_log WHERE lesson_date < ?")->execute([date('Y-m-d', strtotime('-' . self::LOG_DAYS . ' days'))]);
        return ['state' => 'calisti', 'sent' => $sent];
    }

    /** Günün uyarıları: schedule_id → [son uyarı zamanı, uyaran, sayı]. */
    public static function warnings(\PDO $db, string $date): array
    {
        $st = $db->prepare("SELECT w.schedule_id, w.created_at, u.first_name, u.last_name
            FROM attendance_warnings w LEFT JOIN users u ON u.id = w.warned_by WHERE w.lesson_date = ? ORDER BY w.id");
        $st->execute([$date]);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['schedule_id'];
            $out[$id] = ['at' => $r['created_at'], 'by' => trim($r['first_name'] . ' ' . $r['last_name']), 'count' => ($out[$id]['count'] ?? 0) + 1];
        }
        return $out;
    }
}
