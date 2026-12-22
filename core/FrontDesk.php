<?php
require_once __DIR__ . '/EtutTalep.php';
require_once __DIR__ . '/OnKayit.php';

/**
 * FrontDesk — Önbüro «Anasayfa» kutuları (v95, kullanıcı kararı).
 *
 * Ekran danışmada açık durur: hiçbir kutuda TUTAR yoktur. Her kutu yalnız kendi yetkisi olan kullanıcıya görünür;
 * verisi okunamayan kutu «boş» değil «okunamadı» der. Yalnız okur, veri yazmaz.
 */
final class FrontDesk
{
    public const LIMIT        = 8;  // kutu başına satır
    public const ABSENT_DAYS  = 3;  // «çok devamsız»: son ABSENT_SPAN günde bu kadar farklı gün
    public const ABSENT_SPAN  = 30;

    /** Kutu tanımları: anahtar => [başlık, yetki, sayı rengi, boş mesajı] (ekrandaki sıra) */
    public const BOXES = [
        'geciken'      => ['Ödemesi Gecikenler', 'finance_read', 'red', 'Ödemesi geciken öğrenci yok.'],
        'tahsilat'     => ['Son Tahsilat Kayıtları', 'finance_read', 'green', 'Henüz tahsilat kaydı yok.'],
        'gelmeyen'     => ['Bugünkü Devamsızlık', 'attendance_read', 'amber', 'Bugün devamsız ya da geç kalan öğrenci yok.'],
        'alinmayan'    => ['Yoklama Alınmayan Sınıflar', 'attendance_missing', 'red', 'Bugün yoklaması eksik biten ders yok.'],
        'cok_devamsiz' => ['Çok Devamsızlık Yapanlar', 'attendance_read', 'amber', 'Bu sınırı aşan öğrenci yok.'],
        'basvuru'      => ['Kayıt Bekleyen Başvurular', 'students_read', 'blue', 'Onay bekleyen başvuru yok.'],
        'bursluluk'    => ['Yeni Bursluluk Başvuruları', 'bursluluk_read', 'purple', 'Son 7 günde başvuru yok.'],
        'etut'         => ['Bugünkü Etütler', 'etut_read', 'cyan', 'Bugün etüt yok.'],
    ];

    /** @return array<string,array<string,mixed>> kullanıcının görebildiği kutular */
    public static function boxes(\PDO $db): array
    {
        $termId = TermController::activeTermId();
        $out    = [];
        foreach (self::BOXES as $key => [$title, $perm, $tone, $empty]) {
            if (!PermissionCatalog::allows($perm)) {
                continue;
            }
            $box = ['title' => $title, 'tone' => $tone, 'empty' => $empty, 'count' => 0, 'rows' => [], 'more' => null, 'sub' => '', 'error' => false];
            try {
                $box = array_merge($box, match ($key) {
                    'geciken'      => self::overdue($db, $termId),
                    'tahsilat'     => self::payments($db, $termId),
                    'gelmeyen'     => self::absentToday($db),
                    'alinmayan'    => self::missing($db),
                    'cok_devamsiz' => self::highAbsence($db),
                    'basvuru'      => self::registrations($db),
                    'bursluluk'    => self::scholarship($db),
                    'etut'         => self::tutoring($db),
                });
            } catch (\Throwable $e) {
                error_log('FrontDesk::' . $key . ': ' . $e->getMessage());
                $box['error'] = true;
            }
            $out[$key] = $box;
        }
        return $out;
    }

    // ── Saf yardımcılar ─────────────────────────────────────────────

    /** Gelmedi / geç sayıları: öğrenci başına tek satır, en ağır durum geçerli. */
    public static function absenceRows(array $records): array
    {
        $by = [];
        foreach ($records as $r) {
            $id = (int) $r['student_id'];
            $by[$id] ??= ['student_id' => $id, 'name' => $r['name'], 'class_name' => $r['class_name'], 'absent' => 0, 'late' => 0, 'excused' => 0];
            if (isset($by[$id][$r['status']])) {
                $by[$id][$r['status']]++;
            }
        }
        $rows = array_values($by);
        usort($rows, static fn (array $a, array $b): int => [$b['absent'], $b['late'], $a['name']] <=> [$a['absent'], $a['late'], $b['name']]);
        return $rows;
    }

    /** Yoklaması alınmayan dersler sınıfa göre. */
    public static function missingByClass(array $lessons): array
    {
        $by = [];
        foreach ($lessons as $l) {
            $id = (int) $l['class_id'];
            $by[$id] ??= ['name' => $l['class_name'], 'count' => 0, 'items' => []];
            $by[$id]['count']++;
            $by[$id]['items'][] = substr((string) $l['time_start'], 0, 5) . ' ' . $l['course_name'] . ' (' . trim($l['teacher_first'] . ' ' . $l['teacher_last']) . ')';
        }
        $rows = array_values($by);
        usort($rows, static fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);
        return $rows;
    }

    /** Gelmedi: 3 ders · Geç: 1 ders */
    public static function absenceText(array $r): string
    {
        $parts = [];
        foreach (['absent' => 'Gelmedi', 'late' => 'Geç', 'excused' => 'Mazeretli'] as $k => $label) {
            if ($r[$k] > 0) {
                $parts[] = "{$label}: {$r[$k]} ders";
            }
        }
        return implode(' · ', $parts);
    }

    // ── Kutular ─────────────────────────────────────────────────────

    /**
     * SMS alıcı seçimindeki hazır listeler (SmsAudience::LISTS; yetkiyi çağıran denetler). Tutar içermez.
     * @return array<int,array{id:int,name:string,class_name:?string,info:string}>
     */
    public static function studentList(\PDO $db, string $key): array
    {
        $row = static fn (int $id, string $name, ?string $class, string $info): array => ['id' => $id, 'name' => $name, 'class_name' => $class, 'info' => $info];
        return match ($key) {
            'geciken'      => array_map(static fn (array $r): array => $row((int) $r['student_id'], (string) $r['student_name'], $r['class_name'], $r['overdue_days'] . ' gün gecikti'),
                self::overdueRows($db, TermController::activeTermId())),
            'gelmeyen'     => array_map(static fn (array $r): array => $row($r['student_id'], (string) $r['name'], $r['class_name'], self::absenceText($r)),
                array_values(array_filter(self::absentRows($db), static fn (array $r): bool => $r['absent'] > 0))),
            'cok_devamsiz' => array_map(static fn (array $r): array => $row((int) $r['student_id'], (string) $r['name'], $r['class_name'], $r['days'] . ' gün gelmedi'),
                self::highAbsenceRows($db)),
            default        => [],
        };
    }

    private static function overdueRows(\PDO $db, ?int $termId): array
    {
        $all = FinanceCash::debtors($db, $termId, ['only_overdue' => true]);
        usort($all, static fn (array $a, array $b): int => $b['overdue_days'] <=> $a['overdue_days']);
        return $all;
    }

    private static function overdue(\PDO $db, ?int $termId): array
    {
        $all = self::overdueRows($db, $termId);
        return [
            'count' => count($all), 'more' => '/panel/finans/borclular', 'sub' => 'En çok gecikenler üstte',
            'rows'  => array_map(static fn (array $r): array => [
                'title' => $r['student_name'],
                'sub'   => implode(' · ', array_filter([$r['class_name'], 'Vadesi ' . date('d.m.Y', (int) strtotime((string) $r['oldest_due']))])),
                'badge' => $r['overdue_days'] . ' gün', 'tone' => $r['overdue_days'] >= 30 ? 'red' : 'amber',
                'url'   => '/panel/ogrenci/' . (int) $r['student_id'] . '/finans',
            ], array_slice($all, 0, self::LIMIT)),
        ];
    }

    private static function payments(\PDO $db, ?int $termId): array
    {
        $pq   = FinanceCash::paySql($db, 'p');
        $term = $termId ? " AND {$pq['contract']} IN (SELECT id FROM contracts WHERE term_id = " . (int) $termId . ')' : '';
        $rows = $db->query("
            SELECT p.payment_date, p.created_at, {$pq['student']} AS student_id, CONCAT(u.first_name, ' ', u.last_name) AS name,
                   (SELECT cl.name FROM class_enrollments ce JOIN classes cl ON cl.id = ce.class_id
                    WHERE ce.student_id = u.id AND ce.left_at IS NULL ORDER BY ce.id DESC LIMIT 1) AS class_name
            FROM payments p {$pq['join']}
            JOIN users u ON u.id = {$pq['student']}
            WHERE {$pq['active']}{$term}
            ORDER BY p.created_at DESC, p.id DESC LIMIT " . self::LIMIT . "
        ")->fetchAll(\PDO::FETCH_ASSOC);
        $today = (int) $db->query("SELECT COUNT(*) FROM payments p {$pq['join']} WHERE {$pq['active']}{$term} AND p.payment_date = CURDATE()")->fetchColumn();
        return [
            'count' => $today, 'more' => FinanceCash::ready($db) ? '/panel/finans/tahsilatlar' : null, 'sub' => 'Bugün ' . $today . ' tahsilat',
            'rows'  => array_map(static fn (array $r): array => [
                'title' => $r['name'],
                'sub'   => implode(' · ', array_filter([$r['class_name'], date_tr('l', (int) strtotime((string) $r['payment_date'])), op_stamp($r['payment_date'], $r['created_at'])])),
                'url'   => '/panel/ogrenci/' . (int) $r['student_id'] . '/finans',
            ], $rows),
        ];
    }

    private static function absentRows(\PDO $db): array
    {
        $st = $db->prepare("
            SELECT ar.student_id, ar.status, CONCAT(u.first_name, ' ', u.last_name) AS name, cl.name AS class_name
            FROM attendance_records ar
            JOIN attendance_sessions ast ON ast.id = ar.session_id
            JOIN users u ON u.id = ar.student_id
            LEFT JOIN classes cl ON cl.id = ast.class_id
            WHERE ast.session_date = ? AND ar.status IN ('absent', 'late', 'excused')" . TeacherScope::andClasses('ast.class_id'));
        $st->execute([date('Y-m-d')]);
        return self::absenceRows($st->fetchAll(\PDO::FETCH_ASSOC));
    }

    private static function absentToday(\PDO $db): array
    {
        $rows  = self::absentRows($db);
        $count = static fn (string $k): int => count(array_filter($rows, static fn (array $r): bool => $r[$k] > 0));
        return [
            'count' => $count('absent'), 'more' => '/panel/devamsizlik?gun=' . date('Y-m-d'),
            'sub'   => "Gelmeyen {$count('absent')} · Geç kalan {$count('late')}" . ($count('excused') > 0 ? " · Mazeretli {$count('excused')}" : '') . ' öğrenci',
            'rows'  => array_map(static fn (array $r): array => [
                'title' => $r['name'], 'sub' => implode(' · ', array_filter([$r['class_name'], self::absenceText($r)])),
                'badge' => $r['absent'] > 0 ? 'Gelmedi' : ($r['late'] > 0 ? 'Geç' : 'Mazeretli'),
                'tone'  => $r['absent'] > 0 ? 'red' : ($r['late'] > 0 ? 'amber' : 'blue'),
                'url'   => '/panel/ogrenci/' . $r['student_id'] . '?sekme=devamsizlik',
            ], array_slice($rows, 0, self::LIMIT)),
        ];
    }

    private static function missing(\PDO $db): array
    {
        $today  = date('Y-m-d');
        $termId = TermIsolation::termForDate($db, $today);
        $lessons = $termId === null ? [] : AttendanceReminders::missing(
            AttendanceReminders::withStudents($db, SubstituteAttendance::lessons($db, $today, $termId, TermController::academicYear($termId))),
            $today, $today, SubstituteAttendance::minutes(date('H:i')));
        $rows = self::missingByClass($lessons);
        $url  = '/panel/yoklama/alinmayan?tarih=' . $today;
        return [
            'count' => count($rows), 'more' => $url, 'sub' => 'Bugün biten ' . count($lessons) . ' derste yoklama yok',
            'rows'  => array_map(static fn (array $r): array => [
                'title' => $r['name'], 'sub' => implode(' · ', $r['items']), 'badge' => $r['count'] . ' ders', 'tone' => 'red', 'url' => $url,
            ], array_slice($rows, 0, self::LIMIT)),
        ];
    }

    private static function absentFrom(): string
    {
        return date('Y-m-d', strtotime('-' . self::ABSENT_SPAN . ' days'));
    }

    private static function highAbsenceRows(\PDO $db): array
    {
        $st = $db->prepare("
            SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS name,
                   (SELECT cl.name FROM class_enrollments ce JOIN classes cl ON cl.id = ce.class_id
                    WHERE ce.student_id = u.id AND ce.left_at IS NULL ORDER BY ce.id DESC LIMIT 1) AS class_name
            FROM (
                SELECT ar.student_id, COUNT(DISTINCT ast.session_date) AS days, COUNT(*) AS lessons, MAX(ast.session_date) AS last_day
                FROM attendance_records ar JOIN attendance_sessions ast ON ast.id = ar.session_id
                WHERE ar.status = 'absent' AND ast.session_date BETWEEN ? AND ?" . TeacherScope::andClasses('ast.class_id') . "
                GROUP BY ar.student_id HAVING days >= " . self::ABSENT_DAYS . "
            ) a JOIN users u ON u.id = a.student_id AND u.status = 'active'
            ORDER BY a.days DESC, a.lessons DESC, name");
        $st->execute([self::absentFrom(), date('Y-m-d')]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    private static function highAbsence(\PDO $db): array
    {
        $from = self::absentFrom();
        $all  = self::highAbsenceRows($db);
        return [
            'count' => count($all), 'more' => '/panel/devamsizlik?baslangic=' . $from . '&bitis=' . date('Y-m-d') . '&esik=' . self::ABSENT_DAYS,
            'sub'   => 'Son ' . self::ABSENT_SPAN . ' günde ' . self::ABSENT_DAYS . ' gün ve üzeri',
            'rows'  => array_map(static fn (array $r): array => [
                'title' => $r['name'],
                'sub'   => implode(' · ', array_filter([$r['class_name'], $r['lessons'] . ' ders', 'son: ' . date('d.m.Y', (int) strtotime((string) $r['last_day']))])),
                'badge' => $r['days'] . ' gün', 'tone' => $r['days'] >= 2 * self::ABSENT_DAYS ? 'red' : 'amber',
                'url'   => '/panel/ogrenci/' . (int) $r['student_id'] . '?sekme=devamsizlik',
            ], array_slice($all, 0, self::LIMIT)),
        ];
    }

    /**
     * Onay bekleyen kayıtlar: Ön Kayıt Taslakları (web formu + paylaşılan link, v98) ve v98 öncesinin henüz
     * etkinleştirilmemiş pasif başvuruları (PublicRegistrationController::applicationNote).
     */
    private static function registrations(\PDO $db): array
    {
        $where = "u.role_id = " . Roles::student() . " AND u.status = 'passive' AND sp.notes LIKE 'WEB SİTESİNDEN KAYIT BAŞVURUSU%'" . TeacherScope::andStudents($db, 'u.id');
        $all = $db->query("
            SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name, u.created_at, sp.school_grade
            FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE {$where} ORDER BY u.created_at DESC
        ")->fetchAll(\PDO::FETCH_ASSOC);
        $drafts = OnKayit::ready($db) && Auth::can('on_kayit_read') ? OnKayit::drafts($db) : [];
        $row = static fn (array $r, string $name, string $url): array => [
            'title' => $name, 'sub' => implode(' · ', array_filter([$r['school_grade'], dt_tr($r['created_at'])])), 'url' => $url . (int) $r['id'],
        ];
        return [
            'count' => count($drafts) + count($all),
            'more'  => $drafts ? '/panel/on-kayit' : ($all ? '/panel/ogrenciler?durum=passive' : null),
            'sub'   => 'Web sitesinden ve paylaşılan linkten gelen, onay bekleyen kayıtlar',
            'rows'  => array_slice(array_merge(
                array_map(static fn (array $r): array => $row($r, trim($r['first_name'] . ' ' . $r['last_name']), '/panel/on-kayit?ac='), $drafts),
                array_map(static fn (array $r): array => $row($r, $r['name'], '/panel/ogrenci/'), $all)
            ), 0, self::LIMIT),
        ];
    }

    private static function scholarship(\PDO $db): array
    {
        if (!SchemaCache::tableExists($db, 'bursluluk_applications')) {
            return [];
        }
        $internal = SchemaCache::columnExists($db, 'bursluluk_applications', 'is_internal') ? ' AND COALESCE(is_internal, 0) = 0' : '';
        $where = "created_at >= CURDATE() - INTERVAL 7 DAY AND COALESCE(status, '') NOT IN ('iptal', 'reddedildi'){$internal}";
        $rows = $db->query("SELECT ad_soyad, sinif, seans, created_at FROM bursluluk_applications WHERE {$where} ORDER BY created_at DESC LIMIT " . self::LIMIT)
            ->fetchAll(\PDO::FETCH_ASSOC);
        return [
            'count' => (int) $db->query("SELECT COUNT(*) FROM bursluluk_applications WHERE {$where}")->fetchColumn(),
            'more'  => '/panel/bursluluk/basvurular', 'sub' => 'Son 7 gün',
            'rows'  => array_map(static fn (array $r): array => [
                'title' => $r['ad_soyad'], 'sub' => implode(' · ', array_filter([$r['sinif'], dt_tr($r['created_at'])])), 'url' => '/panel/bursluluk/basvurular',
            ], $rows),
        ];
    }

    private static function tutoring(\PDO $db): array
    {
        if (!SchemaCache::tableExists($db, 'etut_requests')) {
            return [];
        }
        $st = $db->prepare("
            SELECT er.start_time, er.status, CONCAT(s.first_name, ' ', s.last_name) AS student, CONCAT(t.first_name, ' ', t.last_name) AS teacher
            FROM etut_requests er JOIN users s ON s.id = er.student_id JOIN users t ON t.id = er.teacher_id
            WHERE er.etut_date = ? AND er.status IN ('pending', 'approved', 'completed', 'absent')"
            . (TeacherScope::applies() ? ' AND er.teacher_id = ' . (int) Auth::id() : '') . ' ORDER BY er.start_time');
        $st->execute([date('Y-m-d')]);
        $all = $st->fetchAll(\PDO::FETCH_ASSOC);
        $now = date('H:i:s');
        // Yer sınırlıysa önce henüz başlamamış olanlar
        usort($all, static fn (array $a, array $b): int => [$a['start_time'] < $now, $a['start_time']] <=> [$b['start_time'] < $now, $b['start_time']]);
        return [
            'count' => count($all), 'more' => '/panel/etut', 'sub' => 'Sıradaki etütler üstte',
            'rows'  => array_map(static fn (array $r): array => [
                'title' => $r['student'], 'sub' => substr((string) $r['start_time'], 0, 5) . ' · ' . $r['teacher'],
                'badge' => EtutTalep::STATUS_META[$r['status']]['label'] ?? '', 'tone' => EtutTalep::STATUS_META[$r['status']]['badge'] ?? 'blue', 'url' => '/panel/etut',
            ], array_slice($all, 0, self::LIMIT)),
        ];
    }
}
