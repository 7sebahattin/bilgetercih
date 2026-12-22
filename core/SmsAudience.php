<?php
/**
 * SmsAudience — elle SMS / WhatsApp gönderiminde alıcı seçimi (v97, docs/SMS_WHATSAPP_PLAN.md Aşama 1).
 *
 * Seçim biçimi: classes (işaretli sınıflar) | all (aktif öğrencilerin tümü) | students (tek tek / hazır liste) | manual (yazılan numaralar).
 * Öğretmen (TeacherScope) yalnız kendi şubelerini ve öğrencilerini seçebilir. Yalnız okur.
 */
require_once __DIR__ . '/Phone.php';
require_once __DIR__ . '/AnnouncementTargets.php';
require_once __DIR__ . '/AttendanceNotify.php';
require_once __DIR__ . '/FrontDesk.php';

final class SmsAudience
{
    public const WHO          = ['classes', 'all', 'students', 'manual'];
    public const MAX_STUDENTS = 2000;

    /** Hazır listeler: anahtar => [düğme adı, yetki] (Anasayfa kutularıyla aynı kaynak: FrontDesk::studentList) */
    public const LISTS = [
        'geciken'      => ['Ödemesi gecikenler', 'finance_read'],
        'gelmeyen'     => ['Bugün gelmeyenler', 'attendance_read'],
        'cok_devamsiz' => ['Çok devamsızlık yapanlar', 'attendance_read'],
    ];

    /** Formdan gelen seçim (tür güvenli). Öğrenciler tek alanda virgüllü gelir: PHP max_input_vars (1000) uzun listeyi kesmesin. */
    public static function parse(array $post): array
    {
        $who = is_string($post['who'] ?? null) && in_array($post['who'], self::WHO, true) ? $post['who'] : '';
        $ids = static fn (string $k): array => array_values(array_unique(array_filter(array_map(
            static fn ($v): int => is_scalar($v) ? (int) $v : 0, is_string($post[$k] ?? null) ? explode(',', $post[$k]) : (is_array($post[$k] ?? null) ? $post[$k] : [])), static fn (int $v): bool => $v > 0)));
        $roles = AnnouncementTargets::parseRoles($post['roles'] ?? []);
        if ($who === 'students') {
            $roles = array_values(array_diff($roles, ['ogretmen'])); // tek tek öğrenci seçerken öğretmen anlamsız
        }
        return [
            'who'      => $who,
            'roles'    => $roles,
            'classes'  => $ids('classes'),
            'students' => array_slice($ids('students'), 0, self::MAX_STUDENTS),
            'manual'   => is_string($post['manual_phones'] ?? null) ? $post['manual_phones'] : '',
            'primary'  => !empty($post['primary_only']),
        ];
    }

    /** Seçim eksikse kullanıcıya gösterilecek cümle; tamamsa null. */
    public static function problem(array $sel): ?string
    {
        return match (true) {
            $sel['who'] === ''                                      => 'Kime gideceğini seçin.',
            $sel['who'] === 'manual'                                => trim($sel['manual']) === '' ? 'En az bir telefon numarası yazın.' : null,
            $sel['who'] === 'classes' && !$sel['classes']           => 'En az bir sınıf işaretleyin.',
            $sel['who'] === 'students' && !$sel['students']         => 'En az bir öğrenci seçin.',
            $sel['roles'] === []                                    => $sel['who'] === 'students' ? 'Veli ya da öğrenciden en az birini işaretleyin.' : 'Veli, öğrenci ya da öğretmenden en az birini işaretleyin.',
            default                                                 => null,
        };
    }

    /** Elle yazılan numaralar. @return array{rows:array<int,array>,bad:string[]} */
    public static function manual(string $raw): array
    {
        $rows = $bad = [];
        foreach (preg_split('/[\n,;]+/', str_replace("\r", '', $raw)) ?: [] as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            $n = Phone::normalize($p);
            if ($n === null) {
                $bad[] = $p;
            } else {
                $rows[$n] = self::row($n);
            }
        }
        return ['rows' => array_values($rows), 'bad' => array_values(array_unique($bad))];
    }

    private static function row(string $phone, string $ad = '', string $veli = '', string $ogrenci = '', ?string $sinif = null, ?int $userId = null, ?int $studentId = null): array
    {
        return ['phone' => $phone, 'ad' => $ad, 'veli' => $veli, 'ogrenci' => $ogrenci, 'sinif' => $sinif, 'user_id' => $userId, 'student_id' => $studentId];
    }

    /**
     * Öğrenci + veli listesinden alıcı satırları (saf).
     * @param array<int,array{id:int,name:string,phone:?string,class_name:?string}> $students
     * @param array<int,array<int,array>> $guardians öğrenci => veliler (öncelikli önce)
     * @return array{rows:array<int,array>,no_phone:string[]}
     */
    public static function fromStudents(array $students, array $guardians, array $roles, bool $primaryOnly): array
    {
        $rows = $none = [];
        foreach ($students as $s) {
            $sid  = (int) $s['id'];
            $name = (string) $s['name'];
            if (in_array('veli', $roles, true)) {
                $list = $guardians[$sid] ?? [];
                if ($primaryOnly) {
                    $list = array_filter([AttendanceNotify::smsGuardian($list)]);
                }
                $found = false;
                foreach ($list as $g) {
                    $phone = Phone::normalize((string) ($g['phone'] ?? ''));
                    if ($phone === null) {
                        continue;
                    }
                    $found = true;
                    $veli  = trim($g['first_name'] . ' ' . $g['last_name']);
                    $rows[] = self::row($phone, $veli, $veli, $name, $s['class_name'] ?? null, (int) $g['id'], $sid);
                }
                if (!$found) {
                    $none[] = $name . ' (veli)';
                }
            }
            if (in_array('ogrenci', $roles, true)) {
                $phone = Phone::normalize((string) ($s['phone'] ?? ''));
                if ($phone === null) {
                    $none[] = $name;
                } else {
                    $rows[] = self::row($phone, $name, '', $name, $s['class_name'] ?? null, $sid, $sid);
                }
            }
        }
        return ['rows' => $rows, 'no_phone' => $none];
    }

    /** @return array{rows:array<int,array>,no_phone:string[],text:string} */
    public static function build(\PDO $db, array $sel): array
    {
        if ($sel['who'] === 'manual') {
            $m = self::manual($sel['manual']);
            return ['rows' => $m['rows'], 'no_phone' => $m['bad'], 'text' => 'Yazılan numaralar'];
        }
        $names   = array_column(AnnouncementTargets::classes($db), 'name', 'id');
        if ($sel['who'] === 'all' && TeacherScope::applies()) { // öğretmenin «herkes»i kendi sınıflarıdır
            $sel = ['who' => 'classes', 'classes' => array_map('intval', array_keys($names))] + $sel;
        }
        $classes = $sel['who'] === 'classes' ? array_values(array_intersect($sel['classes'], array_map('intval', array_keys($names)))) : [];
        $where   = match ($sel['who']) {
            'classes'  => $classes ? "s.status = 'active' AND ce.class_id IN (" . implode(',', $classes) . ')' : '1 = 0',
            'students' => $sel['students'] ? 's.id IN (' . implode(',', array_map('intval', $sel['students'])) . ')' : '1 = 0',
            'all'      => "s.status = 'active'",
            default    => '1 = 0',
        };
        $out = ['rows' => [], 'no_phone' => []];
        if (array_intersect(['veli', 'ogrenci'], $sel['roles'])) {
            $students  = self::students($db, $where);
            $guardians = [];
            if (in_array('veli', $sel['roles'], true)) {
                foreach (array_chunk(array_column($students, 'id'), 500) as $chunk) {
                    $guardians += AttendanceNotify::guardians($db, array_map('intval', $chunk));
                }
            }
            $out = self::fromStudents($students, $guardians, $sel['roles'], $sel['primary']);
        }
        if (in_array('ogretmen', $sel['roles'], true) && ($sel['who'] === 'all' || $classes)) {
            $ids = AnnouncementTargets::recipients($db, ['ogretmen'], $classes, 0);
            foreach ($ids ? $db->query('SELECT id, first_name, last_name, phone FROM users WHERE id IN (' . implode(',', $ids) . ') ORDER BY first_name, last_name')->fetchAll(\PDO::FETCH_ASSOC) : [] as $t) {
                $name  = trim($t['first_name'] . ' ' . $t['last_name']);
                $phone = Phone::normalize((string) $t['phone']);
                if ($phone === null) {
                    $out['no_phone'][] = $name . ' (öğretmen)';
                } else {
                    $out['rows'][] = self::row($phone, $name, '', '', null, (int) $t['id']);
                }
            }
        }
        $who = match ($sel['who']) {
            'classes'  => implode(', ', array_map(static fn (int $c): string => (string) $names[$c], $classes)),
            'students' => count($sel['students']) . ' seçili öğrenci',
            default    => 'Herkes',
        };
        $out['text'] = implode(', ', array_map(static fn (string $r): string => AnnouncementTargets::ROLES[$r], $sel['roles'])) . ' · ' . $who;
        return $out;
    }

    /** Öğrenci başına tek satır (öğretmende yalnız kendi öğrencileri). Seçilerek eklenen pasif öğrenci de olabilir: ayrılanın borcu sürebilir. */
    public static function students(\PDO $db, string $where): array
    {
        return $db->query("
            SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) AS name, s.phone, MIN(cl.name) AS class_name
            FROM users s
            LEFT JOIN class_enrollments ce ON ce.student_id = s.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE s.role_id = " . Roles::student() . " AND {$where}" . TeacherScope::andStudents($db, 's.id') . '
            GROUP BY s.id, s.first_name, s.last_name, s.phone
            ORDER BY s.first_name, s.last_name, s.id')->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Kullanıcının açabildiği hazır listeler. @return array<string,string> anahtar => düğme adı */
    public static function lists(): array
    {
        return array_map(static fn (array $l): string => $l[0], array_filter(self::LISTS, static fn (array $l): bool => PermissionCatalog::allows($l[1])));
    }
}
