<?php
/**
 * DersProgramiYayin — Ders Programı 5. aşama: sürümler (yedek), «Kaydet ve yayınla» ve ders öncesi bildirim.
 *
 * Çalışma kopyası (dp_* tabloları) taslaktır. «Kaydet ve yayınla» o anki programın değişmez kopyasını
 * (snapshot) dp_versions'a yazar; uygulama tarihi bugün ya da geçmişse hemen, ileri bir tarihse o sabah
 * class_schedules'a aktarılır (öğretmen/öğrenci/veli «Ders Programım» ekranları ve yoklama oradan okur).
 *
 * class_schedules kuralı: satır SİLİNMEZ (yoklama kayıtları schedule_id ile bağlı). Yayınlanan satırlar
 * dp_table_id ile işaretlenir; aynı ders/saat yeniden yayınlanınca aynı satır kalır, kalkan ders pasife
 * alınır. İlk yayında programdaki şubelerin elle girilmiş (eski ekran) aktif satırları pasife alınır.
 *
 * Ders öncesi bildirim: scripts/dp_reminders_cron.php her dakika çalışır; yayındaki programdan bugünün
 * derslerine «N dakika kala» panel bildirimi (+ Web Push) yazar. Art arda aynı dersin yalnız ilk saati.
 * Her ders/gün bir kez (dp_reminder_log UNIQUE).
 *
 * Saf yardımcılar test_all.php 42. bölümde denetlenir.
 */
if (!class_exists('DersProgrami', false)) {
    require_once __DIR__ . '/DersProgrami.php';   // saat biçimi (normTime) ve sınırlar buradan
}

final class DersProgramiYayin
{
    public const FORMAT       = 'bilgetercih-ders-programi';
    public const FORMAT_V     = 1;
    public const MAX_FILE     = 5242880;   // 5 MB
    public const NAME_MAX     = 120;
    public const BLOCK_GAP    = 20;        // art arda ders sayılan en çok teneffüs (dk)
    public const REMIND_DEFAULT = ['on' => true, 'minutes' => 5];
    public const REMIND_MIN   = 1;
    public const REMIND_MAX   = 60;
    public const LOG_DAYS     = 30;
    public const CRON_STALE   = 600;       // 10 dk görülmezse uyarı

    public const STATUSES = [
        'yedek'    => 'Yedek',
        'bekliyor' => 'Uygulama tarihini bekliyor',
        'yayinda'  => 'Yayında',
        'eski'     => 'Eski yayın',
        'iptal'    => 'İptal edildi',
    ];

    public const SOURCES = [
        'elle'     => 'Elle alınan yedek',
        'otomatik' => 'Geri yüklemeden önce otomatik',
        'dosya'    => 'Dosyadan yüklendi',
        'yayin'    => 'Yayın',
    ];

    // ================================================================
    // ŞEMA
    // ================================================================

    /** @return array<string,bool> eksik parça adı → var mı */
    public static function inspect(\PDO $db): array
    {
        $out = [];
        foreach (self::versionColumns() as $c => $_) {
            $out["dp_versions.{$c}"] = SchemaCache::columnExists($db, 'dp_versions', $c);
        }
        $out['dp_tables.remind_settings'] = SchemaCache::columnExists($db, 'dp_tables', 'remind_settings');
        $out['class_schedules.dp_table_id'] = SchemaCache::columnExists($db, 'class_schedules', 'dp_table_id');
        $out['dp_reminder_log'] = SchemaCache::tableExists($db, 'dp_reminder_log');
        $out['dp_meta'] = SchemaCache::tableExists($db, 'dp_meta');
        return $out;
    }

    public static function ready(\PDO $db): bool
    {
        return !in_array(false, self::inspect($db), true);
    }

    /** İstek içi önbellek: eski «Haftalık Program» girişi kapalı mı. */
    private static ?bool $legacyLocked = null;

    /**
     * Ders programı modülünden en az bir program yayınlandıysa eski tek tek ders girişi
     * (/panel/program, şube kartındaki «Ders Ekle») kapanır; görüntüleme açık kalır.
     */
    public static function legacyLocked(\PDO $db): bool
    {
        if (self::$legacyLocked !== null) {
            return self::$legacyLocked;
        }
        try {
            self::$legacyLocked = self::ready($db)
                && (bool) $db->query("SELECT 1 FROM dp_versions WHERE status IN ('yayinda', 'eski') LIMIT 1")->fetchColumn();
        } catch (\Throwable $e) {
            self::$legacyLocked = false;
        }
        return self::$legacyLocked;
    }

    public const LEGACY_LOCK_MESSAGE = 'Ders programı artık Ders Programı modülünden yayınlanıyor; tek tek ders girişi kapatıldı. Değişikliği Ders Programı ekranında yapıp yeniden yayınlayın.';

    /** @return array<string,string> */
    private static function versionColumns(): array
    {
        return [
            'status'       => "VARCHAR(12) NOT NULL DEFAULT 'yedek'",
            'source'       => 'VARCHAR(10) NULL',
            'activated_at' => 'DATETIME NULL',
            'notify'       => 'TINYINT(1) NOT NULL DEFAULT 0',
            'summary'      => 'VARCHAR(255) NULL',
        ];
    }

    /** Migrasyon kartı (DersProgrami::apply içinden): veri silmez, tekrar çalıştırılabilir. */
    public static function applySchema(\PDO $db): string
    {
        $done = [];
        $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        foreach (self::versionColumns() as $c => $def) {
            if (!self::colFresh($db, 'dp_versions', $c)) {
                $db->exec("ALTER TABLE dp_versions ADD COLUMN `{$c}` {$def}");
                $done[] = "dp_versions.{$c}";
            }
        }
        if (!self::colFresh($db, 'dp_tables', 'remind_settings')) {
            $db->exec("ALTER TABLE dp_tables ADD COLUMN remind_settings TEXT NULL");
            $done[] = 'dp_tables.remind_settings';
        }
        if (self::tableFresh($db, 'class_schedules') && !self::colFresh($db, 'class_schedules', 'dp_table_id')) {
            $db->exec("ALTER TABLE class_schedules ADD COLUMN dp_table_id INT UNSIGNED NULL, ADD INDEX idx_cs_dp_table (dp_table_id)");
            $done[] = 'class_schedules.dp_table_id';
        }
        if (!self::tableFresh($db, 'dp_reminder_log')) {
            $db->exec("CREATE TABLE IF NOT EXISTS dp_reminder_log (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                schedule_id INT UNSIGNED NOT NULL,
                lesson_date DATE NOT NULL,
                user_id INT UNSIGNED NULL,
                sent_at DATETIME NOT NULL,
                UNIQUE KEY uq_dp_reminder (schedule_id, lesson_date),
                KEY idx_dp_reminder_date (lesson_date)
            )" . $tail);
            $done[] = 'dp_reminder_log tablosu';
        }
        if (!self::tableFresh($db, 'dp_meta')) {
            $db->exec("CREATE TABLE IF NOT EXISTS dp_meta (
                k VARCHAR(40) NOT NULL PRIMARY KEY,
                v TEXT NULL
            )" . $tail);
            $done[] = 'dp_meta tablosu';
        }
        // Eski kayıtlar: yayınlanmış işaretliyse durumu «eski» (en yenisi sonra yayında olur)
        try {
            $db->exec("UPDATE dp_versions SET status = 'eski' WHERE is_published = 1 AND status = 'yedek'");
        } catch (\Throwable $e) {
        }
        SchemaCache::forget();
        return $done ? 'yayınlama: ' . implode(', ', $done) . ' eklendi' : 'yayınlama parçaları zaten vardı';
    }

    private static function colFresh(\PDO $db, string $table, string $col): bool
    {
        $st = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $st->execute([$table, $col]);
        return (int) $st->fetchColumn() > 0;
    }

    private static function tableFresh(\PDO $db, string $table): bool
    {
        $st = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $st->execute([$table]);
        return (int) $st->fetchColumn() > 0;
    }

    // ================================================================
    // SAF YARDIMCILAR (veritabanısız; test_all.php 41. bölüm)
    // ================================================================

    /** Hatırlatma ayarı: {on, minutes} (beyaz liste + sınır). */
    public static function normRemind(array $in): array
    {
        $on = $in['on'] ?? self::REMIND_DEFAULT['on'];
        $on = is_bool($on) ? $on : in_array(strtolower((string) $on), ['1', 'true', 'on', 'e', 'evet'], true);
        $min = (int) ($in['minutes'] ?? self::REMIND_DEFAULT['minutes']);
        $min = max(self::REMIND_MIN, min(self::REMIND_MAX, $min));
        return ['on' => $on, 'minutes' => $min];
    }

    public static function decodeRemind(string $json): array
    {
        $d = $json !== '' ? json_decode($json, true) : null;
        return self::normRemind(is_array($d) ? $d : []);
    }

    /** Varsayılansa null (kolon boş kalır). */
    public static function encodeRemind(array $s): ?string
    {
        $n = self::normRemind($s);
        return $n === self::REMIND_DEFAULT ? null : json_encode($n);
    }

    /** «09:00» → «09:00'da», «13:40» → «13:40'ta» (okunuşa göre Türkçe ek). */
    public static function timeSuffix(string $hhmm): string
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim($hhmm), $m)) {
            return "'de";
        }
        $h = (int) $m[1];
        $mi = (int) $m[2];
        $n = $mi > 0 ? $mi : $h;
        if ($n === 0) {
            return "'da";                                  // sıfır
        }
        $last = $n % 10;
        if ($last > 0) {
            return [1 => "'de", 2 => "'de", 3 => "'te", 4 => "'te", 5 => "'te", 6 => "'da", 7 => "'de", 8 => "'de", 9 => "'da"][$last];
        }
        return [1 => "'da", 2 => "'de", 3 => "'da", 4 => "'ta", 5 => "'de"][intdiv($n, 10) % 10 ?: 1] ?? "'de";
    }

    /** «09:00'da 12-A sınıfıyla MATEMATİK dersiniz var» (ortak derste sınıflar virgülle). */
    public static function reminderText(string $start, array $classNames, string $course): string
    {
        $classNames = array_values(array_unique(array_filter(array_map('strval', $classNames), static fn ($s) => trim($s) !== '')));
        $cls = implode(', ', $classNames);
        $word = count($classNames) > 1 ? 'sınıflarıyla' : 'sınıfıyla';
        return $start . self::timeSuffix($start) . ' ' . ($cls !== '' ? "{$cls} {$word} " : '') . trim($course) . ' dersiniz var';
    }

    /** «HH:MM» → dakika (geçersizse -1). */
    public static function mins(string $hhmm): int
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', $hhmm, $m) ? (int) $m[1] * 60 + (int) $m[2] : -1;
    }

    /**
     * Şimdi hatırlatılacak dersler: başlangıcı (şimdi, şimdi + N dk] aralığında olan; aynı öğretmen + sınıf +
     * dersin hemen önceki saatinin devamı olanlar (en çok BLOCK_GAP dk ara) atlanır.
     * @param list<array{id:int,class:int,course:int,teacher:int,start:string,end:string}> $rows bugünün satırları
     * @return list<array> hatırlatılacak satırlar
     */
    public static function dueReminders(array $rows, string $now, int $minutes): array
    {
        $nowM = self::mins($now);
        if ($nowM < 0) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $s = self::mins((string) $r['start']);
            if ($s < 0 || $s <= $nowM || $s > $nowM + $minutes) {
                continue;
            }
            $cont = false;
            foreach ($rows as $p) {
                if ($p === $r || (int) $p['teacher'] !== (int) $r['teacher'] || (int) $p['class'] !== (int) $r['class']
                    || (int) $p['course'] !== (int) $r['course']) {
                    continue;
                }
                $gap = $s - self::mins((string) $p['end']);
                if (self::mins((string) $p['end']) >= 0 && $gap >= 0 && $gap <= self::BLOCK_GAP && self::mins((string) $p['start']) < $s) {
                    $cont = true;
                    break;
                }
            }
            if (!$cont) {
                $out[] = $r;
            }
        }
        return $out;
    }

    /** Bir satırın eşleşme anahtarı (yayınlar arası aynı satırı bulmak için). */
    public static function rowKey(array $r): string
    {
        return (int) $r['class'] . '|' . (int) $r['course'] . '|' . (int) $r['teacher'] . '|' . (int) $r['day']
            . '|' . substr((string) $r['start'], 0, 5) . '|' . substr((string) $r['end'], 0, 5);
    }

    /**
     * İki satır listesinin farkı (anahtara göre, tekrarlar sayılır).
     * @return array{added:list<array>,removed:list<array>}
     */
    public static function diffRows(array $old, array $new): array
    {
        $count = [];
        foreach ($old as $r) {
            $count[self::rowKey($r)][] = $r;
        }
        $added = [];
        foreach ($new as $r) {
            $k = self::rowKey($r);
            if (!empty($count[$k])) {
                array_pop($count[$k]);
            } else {
                $added[] = $r;
            }
        }
        $removed = [];
        foreach ($count as $list) {
            foreach ($list as $r) {
                $removed[] = $r;
            }
        }
        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * Yüklenen / okunan kopyayı denetler ve sadeleştirir. Geçersizse InvalidArgumentException (Türkçe).
     */
    public static function normalizeSnapshot(mixed $in): array
    {
        if (!is_array($in) || ($in['format'] ?? '') !== self::FORMAT) {
            throw new \InvalidArgumentException('Bu dosya bir ders programı yedeği değil.');
        }
        if ((int) ($in['v'] ?? 0) !== self::FORMAT_V) {
            throw new \InvalidArgumentException('Yedeğin sürümü bu sistemle uyumlu değil.');
        }
        $int = static fn ($v, int $lo, int $hi): int => max($lo, min($hi, (int) $v));
        $str = static fn ($v, int $max): string => mb_substr(trim((string) $v), 0, $max);
        $time = static function ($v): string {
            $t = class_exists('DersProgrami') ? DersProgrami::normTime(substr(trim((string) $v), 0, 5)) : null;
            return $t ?? '';
        };
        $s = is_array($in['settings'] ?? null) ? $in['settings'] : [];
        $maxD = class_exists('DersProgrami') ? DersProgrami::MAX_DAYS : 7;
        $maxP = class_exists('DersProgrami') ? DersProgrami::MAX_PERIODS : 18;
        $out = [
            'format'   => self::FORMAT,
            'v'        => self::FORMAT_V,
            'created'  => $str($in['created'] ?? '', 20),
            'term'     => ['id' => (int) ($in['term']['id'] ?? 0), 'name' => $str($in['term']['name'] ?? '', 120)],
            'settings' => [
                'day_count'      => $int($s['day_count'] ?? 5, 1, $maxD),
                'period_count'   => $int($s['period_count'] ?? 8, 1, $maxP),
                'short_len'      => $int($s['short_len'] ?? 6, 2, 12),
                'assign_mode'    => ($s['assign_mode'] ?? '') === 'sinif' ? 'sinif' : 'ders',
                'lesson_minutes' => $int($s['lesson_minutes'] ?? 40, 20, 90),
                'auto_settings'  => isset($s['auto_settings']) && is_string($s['auto_settings']) && $s['auto_settings'] !== '' ? $s['auto_settings'] : null,
            ],
            'days' => [], 'periods' => [], 'courses' => [], 'classes' => [], 'teachers' => [],
            'class_days' => [], 'lessons' => [], 'placements' => [], 'closed' => [],
        ];
        foreach ((array) ($in['days'] ?? []) as $d) {
            if (is_array($d) && (int) ($d['no'] ?? 0) >= 1 && (int) $d['no'] <= $maxD) {
                $out['days'][] = ['no' => (int) $d['no'], 'long' => $str($d['long'] ?? '', 20), 'short' => $str($d['short'] ?? '', 4)];
            }
        }
        foreach ((array) ($in['periods'] ?? []) as $p) {
            if (is_array($p) && (int) ($p['no'] ?? 0) >= 1 && (int) $p['no'] <= $maxP) {
                $out['periods'][] = ['no' => (int) $p['no'], 'start' => $time($p['start'] ?? ''), 'end' => $time($p['end'] ?? '')];
            }
        }
        foreach (['courses', 'classes'] as $k) {
            foreach ((array) ($in[$k] ?? []) as $r) {
                if (is_array($r) && (int) ($r['id'] ?? 0) > 0) {
                    $out[$k][] = ['id' => (int) $r['id'], 'name' => $str($r['name'] ?? '', 150), 'sort' => (int) ($r['sort'] ?? 0), 'removed' => !empty($r['removed'])];
                }
            }
        }
        foreach ((array) ($in['teachers'] ?? []) as $r) {
            if (is_array($r) && (int) ($r['id'] ?? 0) > 0) {
                $out['teachers'][] = [
                    'id' => (int) $r['id'], 'name' => $str($r['name'] ?? '', 150), 'short' => $str($r['short'] ?? '', 20),
                    'sort' => (int) ($r['sort'] ?? 0), 'removed' => !empty($r['removed']),
                    'settings' => isset($r['settings']) && is_string($r['settings']) && $r['settings'] !== '' ? mb_substr($r['settings'], 0, 2000) : null,
                ];
            }
        }
        foreach ((array) ($in['class_days'] ?? []) as $r) {
            if (is_array($r) && count($r) >= 4 && (int) $r[0] > 0 && (int) $r[1] >= 1 && (int) $r[1] <= $maxD) {
                $out['class_days'][] = [(int) $r[0], (int) $r[1], $int($r[2], 0, $maxP), $int($r[3], 0, $maxP)];
            }
        }
        $lessonIds = [];
        foreach ((array) ($in['lessons'] ?? []) as $l) {
            if (!is_array($l) || (int) ($l['id'] ?? 0) < 1 || (int) ($l['class'] ?? 0) < 1 || (int) ($l['course'] ?? 0) < 1) {
                continue;
            }
            $lessonIds[(int) $l['id']] = true;
            $out['lessons'][] = [
                'id' => (int) $l['id'], 'class' => (int) $l['class'], 'course' => (int) $l['course'],
                'hours' => $int($l['hours'] ?? 0, 0, 40), 'pattern' => $str($l['pattern'] ?? '', 20),
                'teacher' => max(0, (int) ($l['teacher'] ?? 0)), 'group' => max(0, (int) ($l['group'] ?? 0)), 'sort' => (int) ($l['sort'] ?? 0),
            ];
        }
        foreach ((array) ($in['placements'] ?? []) as $p) {
            if (is_array($p) && count($p) >= 3 && isset($lessonIds[(int) $p[0]]) && (int) $p[1] >= 1 && (int) $p[1] <= $maxD && (int) $p[2] >= 1 && (int) $p[2] <= $maxP) {
                $out['placements'][] = [(int) $p[0], (int) $p[1], (int) $p[2], $int($p[3] ?? 0, 0, 255), !empty($p[4]) ? 1 : 0];
            }
        }
        foreach ((array) ($in['closed'] ?? []) as $c) {
            if (is_array($c) && count($c) >= 4 && in_array($c[0], ['ogretmen', 'sinif'], true) && (int) $c[1] > 0
                && (int) $c[2] >= 1 && (int) $c[2] <= $maxD && (int) $c[3] >= 1 && (int) $c[3] <= $maxP) {
                $out['closed'][] = [(string) $c[0], (int) $c[1], (int) $c[2], (int) $c[3]];
            }
        }
        return $out;
    }

    /**
     * Yayınlanacak satırlar: her yerleşim için bir satır (sınıf, ders, öğretmen, gün, başlangıç, bitiş).
     * Öğretmensiz, saati tanımsız, tablo dışı ya da programdan çıkarılmış sınıf/derse ait yerleşim atlanır.
     * @return list<array{class:int,course:int,teacher:int,day:int,period:int,start:string,end:string,lesson:int,group:int}>
     */
    public static function scheduleRows(array $snap): array
    {
        $dayCount = (int) $snap['settings']['day_count'];
        $perCount = (int) $snap['settings']['period_count'];
        $times = [];
        foreach ($snap['periods'] as $p) {
            $times[(int) $p['no']] = [(string) $p['start'], (string) $p['end']];
        }
        $removedClass = $removedCourse = $removedTeacher = [];
        foreach ($snap['classes'] as $c) {
            if ($c['removed']) $removedClass[$c['id']] = true;
        }
        foreach ($snap['courses'] as $c) {
            if ($c['removed']) $removedCourse[$c['id']] = true;
        }
        foreach ($snap['teachers'] as $t) {
            if ($t['removed']) $removedTeacher[$t['id']] = true;
        }
        $lessons = [];
        foreach ($snap['lessons'] as $l) {
            $lessons[$l['id']] = $l;
        }
        $rows = [];
        foreach ($snap['placements'] as [$lid, $day, $period]) {
            $l = $lessons[$lid] ?? null;
            if (!$l || $day > $dayCount || $period > $perCount || isset($removedClass[$l['class']]) || isset($removedCourse[$l['course']])) {
                continue;
            }
            $teacher = (int) $l['teacher'];
            [$start, $end] = $times[$period] ?? ['', ''];
            if ($teacher < 1 || isset($removedTeacher[$teacher]) || $start === '' || $end === '') {
                continue;
            }
            $rows[] = [
                'class' => (int) $l['class'], 'course' => (int) $l['course'], 'teacher' => $teacher,
                'day' => (int) $day, 'period' => (int) $period, 'start' => $start, 'end' => $end,
                'lesson' => (int) $lid, 'group' => (int) $l['group'],
            ];
        }
        usort($rows, static fn ($a, $b) => [$a['class'], $a['day'], $a['period']] <=> [$b['class'], $b['day'], $b['period']]);
        return $rows;
    }

    /**
     * Yayın öncesi denetim. errors: yayın engellenir; warnings: onayla yayınlanabilir.
     * @return array{errors:list<string>,warnings:list<string>,rows:int,classes:int,teachers:int,hours:int,placed:int}
     */
    public static function checkSnapshot(array $snap): array
    {
        $errors = [];
        $warn = [];
        $dayCount = (int) $snap['settings']['day_count'];
        $perCount = (int) $snap['settings']['period_count'];
        $times = [];
        foreach ($snap['periods'] as $p) {
            $times[(int) $p['no']] = [(string) $p['start'], (string) $p['end']];
        }
        $removedClass = $removedCourse = $removedTeacher = [];
        foreach ($snap['classes'] as $c) if ($c['removed']) $removedClass[$c['id']] = true;
        foreach ($snap['courses'] as $c) if ($c['removed']) $removedCourse[$c['id']] = true;
        foreach ($snap['teachers'] as $t) if ($t['removed']) $removedTeacher[$t['id']] = true;
        $lessons = [];
        $hours = 0;
        foreach ($snap['lessons'] as $l) {
            $lessons[$l['id']] = $l;
            if (!isset($removedClass[$l['class']]) && !isset($removedCourse[$l['course']])) {
                $hours += (int) $l['hours'];
            }
        }
        $placedBy = [];
        $missingTime = [];
        $outside = 0;
        $noTeacher = 0;
        $tCell = [];
        $cCell = [];
        foreach ($snap['placements'] as [$lid, $day, $period]) {
            $l = $lessons[$lid] ?? null;
            if (!$l || isset($removedClass[$l['class']]) || isset($removedCourse[$l['course']])) {
                continue;
            }
            if ($day > $dayCount || $period > $perCount) {
                $outside++;
                continue;
            }
            $placedBy[$lid] = ($placedBy[$lid] ?? 0) + 1;
            [$start, $end] = $times[$period] ?? ['', ''];
            if ($start === '' || $end === '') {
                $missingTime[$period] = true;
            }
            $t = (int) $l['teacher'];
            if ($t < 1 || isset($removedTeacher[$t])) {
                $noTeacher++;
            } else {
                $unit = $l['group'] > 0 ? 'g' . $l['group'] : 'l' . $lid;
                $tCell["{$t}|{$day}|{$period}"][$unit] = true;
            }
            $cCell["{$l['class']}|{$day}|{$period}"][$lid] = true;
        }
        $placed = array_sum($placedBy);
        if ($placed === 0) {
            $errors[] = 'Programda yerleşmiş ders yok; önce dersleri programa yerleştirin.';
        }
        if ($missingTime) {
            ksort($missingTime);
            $errors[] = implode(', ', array_map(static fn ($n) => "{$n}. saat", array_keys($missingTime)))
                . ' için başlangıç/bitiş saati yok; Günler ve Saatler penceresinden yazın.';
        }
        $unplaced = 0;
        foreach ($lessons as $lid => $l) {
            if (isset($removedClass[$l['class']]) || isset($removedCourse[$l['course']])) {
                continue;
            }
            $unplaced += max(0, (int) $l['hours'] - ($placedBy[$lid] ?? 0));
        }
        if ($unplaced > 0) {
            $warn[] = "{$unplaced} ders saati henüz yerleşmedi; bu saatler yayına girmez.";
        }
        if ($noTeacher > 0) {
            $warn[] = "Öğretmeni olmayan {$noTeacher} ders saati var; bunlar yayına girmez.";
        }
        if ($outside > 0) {
            $warn[] = "Gün/saat sınırı dışında {$outside} yerleşim var; bunlar yayına girmez.";
        }
        $tc = 0;
        foreach ($tCell as $units) if (count($units) > 1) $tc++;
        if ($tc > 0) {
            $warn[] = "{$tc} saatte bir öğretmenin aynı anda iki dersi var.";
        }
        $cc = 0;
        foreach ($cCell as $ls) if (count($ls) > 1) $cc++;
        if ($cc > 0) {
            $warn[] = "{$cc} saatte bir sınıfın aynı anda iki dersi var.";
        }
        $rows = self::scheduleRows($snap);
        if ($placed > 0 && count($rows) === 0 && !$errors) {
            $errors[] = 'Yayına girecek geçerli ders saati yok; yerleşmiş derslere öğretmen atayın veya gün/saat sınırlarını kontrol edin.';
        }
        return [
            'errors' => $errors, 'warnings' => $warn, 'rows' => count($rows),
            'classes' => count(array_unique(array_column($rows, 'class'))),
            'teachers' => count(array_unique(array_column($rows, 'teacher'))),
            'hours' => $hours, 'placed' => $placed,
        ];
    }

    /** Sürüm listesinde görünen kısa özet. */
    public static function summaryText(array $check): string
    {
        return "{$check['rows']} ders saati · {$check['classes']} sınıf · {$check['teachers']} öğretmen";
    }

    // ================================================================
    // KOPYA (snapshot) — veritabanından
    // ================================================================

    public static function snapshot(\PDO $db, array $table, ?array $term): array
    {
        $tid = (int) $table['id'];
        $q = static function (string $sql) use ($db, $tid): array {
            $st = $db->prepare($sql);
            $st->execute([$tid]);
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        };
        $snap = [
            'format'  => self::FORMAT,
            'v'       => self::FORMAT_V,
            'created' => date('Y-m-d H:i'),
            'term'    => ['id' => (int) ($term['id'] ?? $table['term_id'] ?? 0), 'name' => (string) ($term['name'] ?? '')],
            'settings' => [
                'day_count'      => (int) $table['day_count'],
                'period_count'   => (int) $table['period_count'],
                'short_len'      => (int) $table['short_len'],
                'assign_mode'    => (string) $table['assign_mode'],
                'lesson_minutes' => (int) ($table['lesson_minutes'] ?? 40),
                'auto_settings'  => ($table['auto_settings'] ?? null) !== null && (string) $table['auto_settings'] !== '' ? (string) $table['auto_settings'] : null,
            ],
            'days' => [], 'periods' => [], 'courses' => [], 'classes' => [], 'teachers' => [],
            'class_days' => [], 'lessons' => [], 'placements' => [], 'closed' => [],
        ];
        foreach ($q("SELECT kind, no, start_time, end_time, long_name, short_name FROM dp_periods WHERE table_id = ? ORDER BY kind, no") as $p) {
            if ($p['kind'] === 'gun') {
                $snap['days'][] = ['no' => (int) $p['no'], 'long' => (string) $p['long_name'], 'short' => (string) $p['short_name']];
            } else {
                $snap['periods'][] = ['no' => (int) $p['no'], 'start' => substr((string) ($p['start_time'] ?? ''), 0, 5), 'end' => substr((string) ($p['end_time'] ?? ''), 0, 5)];
            }
        }
        foreach ($q("SELECT d.course_id, d.sort_order, d.removed, c.name FROM dp_courses d LEFT JOIN courses c ON c.id = d.course_id WHERE d.table_id = ? ORDER BY d.sort_order, d.id") as $r) {
            $snap['courses'][] = ['id' => (int) $r['course_id'], 'name' => (string) ($r['name'] ?? ''), 'sort' => (int) $r['sort_order'], 'removed' => (int) $r['removed'] === 1];
        }
        foreach ($q("SELECT d.class_id, d.sort_order, d.removed, c.name FROM dp_classes d LEFT JOIN classes c ON c.id = d.class_id WHERE d.table_id = ? ORDER BY d.sort_order, d.id") as $r) {
            $snap['classes'][] = ['id' => (int) $r['class_id'], 'name' => (string) ($r['name'] ?? ''), 'sort' => (int) $r['sort_order'], 'removed' => (int) $r['removed'] === 1];
        }
        foreach ($q("SELECT d.user_id, d.short_name, d.sort_order, d.removed, d.settings, u.first_name, u.last_name FROM dp_teachers d LEFT JOIN users u ON u.id = d.user_id WHERE d.table_id = ? ORDER BY d.sort_order, d.id") as $r) {
            $snap['teachers'][] = [
                'id' => (int) $r['user_id'], 'name' => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
                'short' => (string) ($r['short_name'] ?? ''), 'sort' => (int) $r['sort_order'], 'removed' => (int) $r['removed'] === 1,
                'settings' => ($r['settings'] ?? null) !== null && (string) $r['settings'] !== '' ? (string) $r['settings'] : null,
            ];
        }
        foreach ($q("SELECT class_id, day_no, first_period, last_period FROM dp_class_days WHERE table_id = ? ORDER BY class_id, day_no") as $r) {
            $snap['class_days'][] = [(int) $r['class_id'], (int) $r['day_no'], (int) $r['first_period'], (int) $r['last_period']];
        }
        foreach ($q("SELECT id, class_id, course_id, hours, pattern, teacher_id, group_id, sort_order FROM dp_lessons WHERE table_id = ? ORDER BY id") as $l) {
            $snap['lessons'][] = [
                'id' => (int) $l['id'], 'class' => (int) $l['class_id'], 'course' => (int) $l['course_id'], 'hours' => (int) $l['hours'],
                'pattern' => (string) ($l['pattern'] ?? ''), 'teacher' => (int) ($l['teacher_id'] ?? 0), 'group' => (int) ($l['group_id'] ?? 0),
                'sort' => (int) $l['sort_order'],
            ];
        }
        foreach ($q("SELECT lesson_id, day_no, period_no, block_no, locked FROM dp_placements WHERE table_id = ? ORDER BY lesson_id, day_no, period_no") as $p) {
            $snap['placements'][] = [(int) $p['lesson_id'], (int) $p['day_no'], (int) $p['period_no'], (int) $p['block_no'], (int) $p['locked']];
        }
        foreach ($q("SELECT owner_type, owner_id, day_no, period_no FROM dp_closed WHERE table_id = ? ORDER BY owner_type, owner_id, day_no, period_no") as $c) {
            $snap['closed'][] = [(string) $c['owner_type'], (int) $c['owner_id'], (int) $c['day_no'], (int) $c['period_no']];
        }
        return $snap;
    }

    // ================================================================
    // SÜRÜMLER
    // ================================================================

    public static function listVersions(\PDO $db, int $tid): array
    {
        $st = $db->prepare("
            SELECT v.id, v.version_no, v.name, v.created_at, v.status, v.source, v.applies_from, v.activated_at, v.notify, v.summary,
                   u.first_name, u.last_name
            FROM dp_versions v LEFT JOIN users u ON u.id = v.created_by
            WHERE v.table_id = ?
            ORDER BY v.version_no DESC
            LIMIT 200
        ");
        $st->execute([$tid]);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $status = (string) ($r['status'] ?? 'yedek');
            $out[] = [
                'id'      => (int) $r['id'],
                'no'      => (int) $r['version_no'],
                'name'    => (string) ($r['name'] ?? ''),
                'at'      => function_exists('dt_tr') ? dt_tr((string) $r['created_at']) : (string) $r['created_at'],
                'user'    => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
                'status'  => $status,
                'status_label' => self::STATUSES[$status] ?? $status,
                'source'  => (string) ($r['source'] ?? ''),
                'source_label' => self::SOURCES[(string) ($r['source'] ?? '')] ?? '',
                'applies' => $r['applies_from'] ? date('d.m.Y', strtotime((string) $r['applies_from'])) : '',
                'applies_iso' => (string) ($r['applies_from'] ?? ''),
                'activated' => $r['activated_at'] && function_exists('dt_tr') ? dt_tr((string) $r['activated_at']) : (string) ($r['activated_at'] ?? ''),
                'notify'  => (int) $r['notify'] === 1,
                'summary' => (string) ($r['summary'] ?? ''),
            ];
        }
        return $out;
    }

    /** Yeni sürüm satırı. @return int id */
    public static function createVersion(\PDO $db, int $tid, array $snap, string $name, string $status, string $source, ?int $userId, ?string $appliesFrom = null, bool $notify = false): int
    {
        if (!isset(self::STATUSES[$status]) || !isset(self::SOURCES[$source])) {
            throw new \InvalidArgumentException('Geçersiz sürüm durumu.');
        }
        $check = self::checkSnapshot($snap);
        $st = $db->prepare("SELECT COALESCE(MAX(version_no), 0) FROM dp_versions WHERE table_id = ? FOR UPDATE");
        $st->execute([$tid]);
        $no = (int) $st->fetchColumn() + 1;
        $published = in_array($status, ['bekliyor', 'yayinda', 'eski'], true) ? 1 : 0;
        $db->prepare("
            INSERT INTO dp_versions (table_id, version_no, name, created_at, created_by, is_published, applies_from, snapshot, status, source, notify, summary)
            VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $tid, $no, mb_substr($name, 0, self::NAME_MAX), $userId ?: null, $published, $appliesFrom,
            json_encode($snap, JSON_UNESCAPED_UNICODE), $status, $source, $notify ? 1 : 0,
            mb_substr(self::summaryText($check), 0, 255),
        ]);
        return (int) $db->lastInsertId();
    }

    public static function getVersion(\PDO $db, int $tid, int $id): ?array
    {
        $st = $db->prepare("SELECT * FROM dp_versions WHERE id = ? AND table_id = ? LIMIT 1");
        $st->execute([$id, $tid]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public static function decodeSnapshot(string $json): array
    {
        return self::normalizeSnapshot(json_decode($json, true));
    }

    /** Yayındaki ve bekleyen sürüm (kısa bilgi). */
    public static function current(\PDO $db, int $tid): array
    {
        $st = $db->prepare("SELECT id, version_no, name, applies_from, activated_at, status FROM dp_versions WHERE table_id = ? AND status IN ('yayinda', 'bekliyor') ORDER BY version_no DESC");
        $st->execute([$tid]);
        $out = ['published' => null, 'pending' => null];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $info = [
                'id' => (int) $r['id'], 'no' => (int) $r['version_no'], 'name' => (string) ($r['name'] ?? ''),
                'applies' => $r['applies_from'] ? date('d.m.Y', strtotime((string) $r['applies_from'])) : '',
            ];
            $key = $r['status'] === 'yayinda' ? 'published' : 'pending';
            if ($out[$key] === null) {
                $out[$key] = $info;
            }
        }
        return $out;
    }

    /**
     * Bir dönem için uygulama tarihini bekleyen (ileri tarihli) yayın sürümü (yalnız okuma).
     * Tablolar hazır değilse veya bekleyen sürüm yoksa null döner.
     * @return array{id:int,no:int,name:string,applies:string,applies_iso:string}|null
     */
    public static function pendingForTerm(\PDO $db, ?int $termId): ?array
    {
        if (!$termId || $termId < 1) {
            return null;
        }
        try {
            if (!self::ready($db)) {
                return null;
            }
            $st = $db->prepare("
                SELECT v.id, v.version_no, v.name, v.applies_from
                FROM dp_versions v
                JOIN dp_tables t ON t.id = v.table_id
                WHERE t.term_id = ?
                  AND v.status = 'bekliyor'
                  AND v.applies_from IS NOT NULL
                ORDER BY v.version_no DESC
                LIMIT 1
            ");
            $st->execute([$termId]);
            $r = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$r || empty($r['applies_from'])) {
                return null;
            }
            $iso = (string) $r['applies_from'];
            $ts  = strtotime($iso);
            return [
                'id'          => (int) $r['id'],
                'no'          => (int) $r['version_no'],
                'name'        => (string) ($r['name'] ?? ''),
                'applies'     => $ts ? date('d.m.Y', $ts) : $iso,
                'applies_iso' => $iso,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ================================================================
    // GERİ YÜKLEME (çalışma kopyasına; tek geri alınabilir adım)
    // ================================================================

    /**
     * Kopyayı çalışma kopyasına yazar (DersProgrami::set ile; op'lar $ops'a eklenir).
     * Kopyada olup bugün programda olmayan ders/sınıf/öğretmen atlanır ve sayılır.
     * @return array<string,int>
     */
    public static function restore(\PDO $db, array $table, array $snap, array &$ops): array
    {
        $tid = (int) $table['id'];
        $n = ['ders' => 0, 'yerlesim' => 0, 'atlanan_ders' => 0, 'atlanan_yerlesim' => 0, 'ogretmensiz' => 0];

        DersProgrami::set($db, 'dp_tables', ['id' => $tid], [
            'day_count' => $snap['settings']['day_count'], 'period_count' => $snap['settings']['period_count'],
            'short_len' => $snap['settings']['short_len'], 'assign_mode' => $snap['settings']['assign_mode'],
            'lesson_minutes' => $snap['settings']['lesson_minutes'], 'auto_settings' => $snap['settings']['auto_settings'],
        ], $ops);

        $pid = [];
        $st = $db->prepare("SELECT id, kind, no FROM dp_periods WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $pid[$r['kind'] . (int) $r['no']] = (int) $r['id'];
        }
        foreach ($snap['days'] as $d) {
            if (isset($pid['gun' . $d['no']])) {
                DersProgrami::set($db, 'dp_periods', ['id' => $pid['gun' . $d['no']]], ['long_name' => $d['long'] !== '' ? $d['long'] : null, 'short_name' => $d['short'] !== '' ? $d['short'] : null], $ops);
            }
        }
        foreach ($snap['periods'] as $p) {
            if (isset($pid['saat' . $p['no']])) {
                DersProgrami::set($db, 'dp_periods', ['id' => $pid['saat' . $p['no']]], ['start_time' => $p['start'] !== '' ? $p['start'] : null, 'end_time' => $p['end'] !== '' ? $p['end'] : null], $ops);
            }
        }

        // Ders / sınıf / öğretmen sırası ve «programdan çıkarıldı» işareti
        $have = ['course' => [], 'class' => [], 'teacher' => []];
        foreach ([['dp_courses', 'course_id', 'courses', 'course'], ['dp_classes', 'class_id', 'classes', 'class']] as [$dpT, $col, $key, $h]) {
            $snapBy = [];
            foreach ($snap[$key] as $r) {
                $snapBy[$r['id']] = $r;
            }
            $st = $db->prepare("SELECT id, {$col} AS ref FROM {$dpT} WHERE table_id = ?");
            $st->execute([$tid]);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $ref = (int) $r['ref'];
                $s = $snapBy[$ref] ?? null;
                $have[$h][$ref] = true;
                DersProgrami::set($db, $dpT, ['id' => (int) $r['id']], $s
                    ? ['sort_order' => $s['sort'], 'removed' => $s['removed'] ? 1 : 0]
                    : ['removed' => 1], $ops);
            }
        }
        $snapT = [];
        foreach ($snap['teachers'] as $r) {
            $snapT[$r['id']] = $r;
        }
        $st = $db->prepare("SELECT id, user_id FROM dp_teachers WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $uid = (int) $r['user_id'];
            $s = $snapT[$uid] ?? null;
            $have['teacher'][$uid] = true;
            DersProgrami::set($db, 'dp_teachers', ['id' => (int) $r['id']], $s
                ? ['short_name' => $s['short'] !== '' ? $s['short'] : null, 'sort_order' => $s['sort'], 'removed' => $s['removed'] ? 1 : 0, 'settings' => $s['settings']]
                : ['removed' => 1], $ops);
        }

        // Bugünkü program: yerleşim, kapalı saat, günlük saat ve dersler silinir
        $st = $db->prepare("SELECT lesson_id, day_no, period_no FROM dp_placements WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            DersProgrami::set($db, 'dp_placements', ['lesson_id' => (int) $r['lesson_id'], 'day_no' => (int) $r['day_no'], 'period_no' => (int) $r['period_no']], null, $ops);
        }
        $st = $db->prepare("SELECT owner_type, owner_id, day_no, period_no FROM dp_closed WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            DersProgrami::set($db, 'dp_closed', ['table_id' => $tid, 'owner_type' => (string) $r['owner_type'], 'owner_id' => (int) $r['owner_id'], 'day_no' => (int) $r['day_no'], 'period_no' => (int) $r['period_no']], null, $ops);
        }
        $st = $db->prepare("SELECT class_id, day_no FROM dp_class_days WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            DersProgrami::set($db, 'dp_class_days', ['table_id' => $tid, 'class_id' => (int) $r['class_id'], 'day_no' => (int) $r['day_no']], null, $ops);
        }
        $st = $db->prepare("SELECT id FROM dp_lessons WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $lid) {
            DersProgrami::set($db, 'dp_lessons', ['id' => (int) $lid], null, $ops);
        }

        // Kopyadaki program
        foreach ($snap['class_days'] as [$cid, $day, $first, $last]) {
            if (isset($have['class'][$cid])) {
                DersProgrami::set($db, 'dp_class_days', ['table_id' => $tid, 'class_id' => $cid, 'day_no' => $day], ['first_period' => $first, 'last_period' => $last], $ops);
            }
        }
        $groupSurviving = [];
        foreach ($snap['lessons'] as $l) {
            if (!isset($have['class'][$l['class']]) || !isset($have['course'][$l['course']])) {
                continue;
            }
            if ($l['group'] > 0) {
                $groupSurviving[$l['group']] = ($groupSurviving[$l['group']] ?? 0) + 1;
            }
        }
        $map = [];
        foreach ($snap['lessons'] as $l) {
            if (!isset($have['class'][$l['class']]) || !isset($have['course'][$l['course']])) {
                $n['atlanan_ders']++;
                continue;
            }
            $teacher = $l['teacher'] > 0 && isset($have['teacher'][$l['teacher']]) ? $l['teacher'] : null;
            if ($l['teacher'] > 0 && $teacher === null) {
                $n['ogretmensiz']++;
            }
            $gid = ($l['group'] > 0 && ($groupSurviving[$l['group']] ?? 0) >= 2) ? $l['group'] : null;
            $map[$l['id']] = DersProgrami::insertLesson($db, [
                'table_id' => $tid, 'class_id' => $l['class'], 'course_id' => $l['course'], 'hours' => $l['hours'],
                'pattern' => $l['pattern'] !== '' ? $l['pattern'] : null, 'teacher_id' => $teacher,
                'group_id' => $gid, 'sort_order' => $l['sort'],
            ], $ops);
            $n['ders']++;
        }
        foreach ($snap['placements'] as [$lid, $day, $period, $block, $locked]) {
            if (!isset($map[$lid])) {
                $n['atlanan_yerlesim']++;
                continue;
            }
            DersProgrami::set($db, 'dp_placements', ['lesson_id' => $map[$lid], 'day_no' => $day, 'period_no' => $period], ['table_id' => $tid, 'block_no' => $block, 'locked' => $locked], $ops);
            $n['yerlesim']++;
        }
        foreach ($snap['closed'] as [$type, $owner, $day, $period]) {
            if (($type === 'ogretmen' && isset($have['teacher'][$owner])) || ($type === 'sinif' && isset($have['class'][$owner]))) {
                DersProgrami::set($db, 'dp_closed', ['table_id' => $tid, 'owner_type' => $type, 'owner_id' => $owner, 'day_no' => $day, 'period_no' => $period], [], $ops);
            }
        }
        return $n;
    }

    // ================================================================
    // YAYIN: class_schedules'a aktarma
    // ================================================================

    /** dp_tables satırının dönemi + akademik yılı (TermController'sız; cron'da da çalışır). */
    private static function termOf(\PDO $db, int $termId): array
    {
        $st = $db->prepare("SELECT id, name, start_date, end_date, is_active FROM terms WHERE id = ? LIMIT 1");
        $st->execute([$termId]);
        $t = $st->fetch(\PDO::FETCH_ASSOC) ?: ['id' => $termId, 'name' => ''];
        $name = trim((string) ($t['name'] ?? ''));
        $year = preg_match('/(\d{4}-\d{4})/', $name, $m) ? $m[1] : ($name !== '' ? $name : date('Y') . '-' . (date('Y') + 1));
        return $t + ['year' => $year];
    }

    /**
     * Sürümü yürürlüğe koyar (çağıran transaction açar). class_schedules satırı SİLİNMEZ.
     * @return array{added:int,kept:int,closed:int,legacy:int,notified:int}
     */
    public static function activate(\PDO $db, array $version): array
    {
        $tid = (int) $version['table_id'];
        $st = $db->prepare("SELECT term_id FROM dp_tables WHERE id = ?");
        $st->execute([$tid]);
        $termId = (int) $st->fetchColumn();
        $term = self::termOf($db, $termId);
        $snap = self::decodeSnapshot((string) $version['snapshot']);
        $rows = self::scheduleRows($snap);

        // Bugünkü aktif satırlar (yayınla gelen + programdaki şubelerin elle girilmişleri)
        $st = $db->prepare("SELECT id, class_id, course_id, teacher_id, day_of_week, time_start, time_end, is_active FROM class_schedules WHERE dp_table_id = ?");
        $st->execute([$tid]);
        $own = $st->fetchAll(\PDO::FETCH_ASSOC);
        $st = $db->prepare("
            SELECT cs.id, cs.class_id, cs.course_id, cs.teacher_id, cs.day_of_week, cs.time_start, cs.time_end
            FROM class_schedules cs
            WHERE cs.dp_table_id IS NULL AND cs.is_active = 1
              AND cs.class_id IN (SELECT class_id FROM dp_classes WHERE table_id = ?)
        ");
        $st->execute([$tid]);
        $legacy = $st->fetchAll(\PDO::FETCH_ASSOC);
        $asRow = static fn (array $r): array => [
            'id' => (int) $r['id'], 'class' => (int) $r['class_id'], 'course' => (int) $r['course_id'], 'teacher' => (int) $r['teacher_id'],
            'day' => (int) $r['day_of_week'], 'start' => substr((string) $r['time_start'], 0, 5), 'end' => substr((string) $r['time_end'], 0, 5),
        ];
        $before = [];
        foreach ($own as $r) {
            if ((int) $r['is_active'] === 1) $before[] = $asRow($r);
        }
        foreach ($legacy as $r) {
            $before[] = $asRow($r);
        }

        $byKey = [];
        foreach ($own as $r) {
            $byKey[self::rowKey($asRow($r))][] = $r;
        }
        foreach ($byKey as &$list) {
            usort($list, static fn ($a, $b) => (int) $b['is_active'] <=> (int) $a['is_active']);
        }
        unset($list);

        $n = ['added' => 0, 'kept' => 0, 'closed' => 0, 'legacy' => 0, 'notified' => 0];
        $used = [];
        $activate = $db->prepare("UPDATE class_schedules SET is_active = 1 WHERE id = ?");
        $ins = $db->prepare("
            INSERT INTO class_schedules (class_id, course_id, teacher_id, day_of_week, time_start, time_end, classroom, academic_year, is_active, dp_table_id)
            VALUES (?, ?, ?, ?, ?, ?, NULL, ?, 1, ?)
        ");
        foreach ($rows as $r) {
            $k = self::rowKey($r);
            $hit = null;
            while (!empty($byKey[$k])) {
                $cand = array_shift($byKey[$k]);
                if (!isset($used[(int) $cand['id']])) {
                    $hit = $cand;
                    break;
                }
            }
            if ($hit) {
                $used[(int) $hit['id']] = true;
                if ((int) $hit['is_active'] !== 1) {
                    $activate->execute([(int) $hit['id']]);
                }
                $n['kept']++;
                continue;
            }
            $ins->execute([$r['class'], $r['course'], $r['teacher'], $r['day'], $r['start'] . ':00', $r['end'] . ':00', $term['year'], $tid]);
            $newId = (int) $db->lastInsertId();
            $used[$newId] = true;
            if (class_exists('TermIsolation')) {
                TermIsolation::stamp($db, 'class_schedules', $newId, $termId ?: null);
            }
            $n['added']++;
        }
        $off = $db->prepare("UPDATE class_schedules SET is_active = 0 WHERE id = ?");
        foreach ($own as $r) {
            if ((int) $r['is_active'] === 1 && !isset($used[(int) $r['id']])) {
                $off->execute([(int) $r['id']]);
                $n['closed']++;
            }
        }
        foreach ($legacy as $r) {
            $off->execute([(int) $r['id']]);
            $n['legacy']++;
        }

        $db->prepare("UPDATE dp_versions SET status = 'eski' WHERE table_id = ? AND status = 'yayinda' AND id <> ?")->execute([$tid, (int) $version['id']]);
        $db->prepare("UPDATE dp_versions SET status = 'yayinda', is_published = 1, activated_at = NOW() WHERE id = ?")->execute([(int) $version['id']]);

        if ((int) ($version['notify'] ?? 0) === 1) {
            $diff = self::diffRows($before, $rows);
            $n['notified'] = self::notifyChanged($db, array_merge($diff['added'], $diff['removed']), (string) ($version['applies_from'] ?? ''));
        }
        return $n;
    }

    /** Uygulama tarihi gelen bekleyen sürümleri yürürlüğe koyar (cron + sayfa açılışı; kilitli). */
    public static function activateDue(\PDO $db): int
    {
        if (!self::ready($db)) {
            return 0;
        }
        $st = $db->prepare("SELECT id FROM dp_versions WHERE status = 'bekliyor' AND applies_from IS NOT NULL AND applies_from <= CURDATE() ORDER BY table_id, version_no");
        $st->execute();
        $ids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        if (!$ids) {
            return 0;
        }
        $got = (int) $db->query("SELECT GET_LOCK('bt_dp_activate', 5)")->fetchColumn();
        if ($got !== 1) {
            return 0;
        }
        $done = 0;
        try {
            foreach ($ids as $id) {
                try {
                    $db->beginTransaction();
                    $sel = $db->prepare("SELECT * FROM dp_versions WHERE id = ? AND status = 'bekliyor' FOR UPDATE");
                    $sel->execute([$id]);
                    $v = $sel->fetch(\PDO::FETCH_ASSOC);
                    if ($v) {
                        $res = self::activate($db, $v);
                        if (class_exists('AuditService')) {
                            AuditService::log('DP_ACTIVATE', 'ders_programi', 'dp_table', (int) $v['table_id'], null, $res + ['surum' => (int) $v['version_no']]);
                        }
                        $done++;
                    }
                    $db->commit();
                } catch (\Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('[dp_activate] ' . get_class($e) . ': ' . $e->getMessage());
                }
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('bt_dp_activate')");
        }
        return $done;
    }

    /** «Ders programınız güncellendi»: değişen satırların öğretmenleri, öğrencileri ve velileri. @return int kişi */
    public static function notifyChanged(\PDO $db, array $rows, string $appliesFrom): int
    {
        if (!$rows) {
            return 0;
        }
        $rawTeachers = array_values(array_unique(array_filter(array_map(static fn ($r) => (int) $r['teacher'], $rows), static fn ($id) => $id > 0)));
        $teachers = [];
        if ($rawTeachers) {
            $ph = implode(',', array_fill(0, count($rawTeachers), '?'));
            $st = $db->prepare("SELECT id FROM users WHERE id IN ({$ph}) AND status = 'active'");
            $st->execute($rawTeachers);
            $teachers = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        }
        $classes = array_values(array_unique(array_map(static fn ($r) => (int) $r['class'], $rows)));
        $students = [];
        if ($classes) {
            $ph = implode(',', array_fill(0, count($classes), '?'));
            $st = $db->prepare("SELECT DISTINCT ce.student_id FROM class_enrollments ce JOIN users u ON u.id = ce.student_id WHERE ce.class_id IN ({$ph}) AND ce.left_at IS NULL AND u.status = 'active'");
            $st->execute($classes);
            $students = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        }
        $parents = [];
        foreach (array_chunk($students, 300) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $st = $db->prepare("SELECT l.guardian_id, l.student_id FROM student_guardian_links l JOIN users u ON u.id = l.guardian_id WHERE l.student_id IN ({$ph}) AND u.status = 'active'");
            $st->execute($chunk);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $parents[(int) $r['guardian_id']] ??= (int) $r['student_id'];
            }
        }
        $date = $appliesFrom !== '' ? date('d.m.Y', strtotime($appliesFrom)) : date('d.m.Y');
        $title = 'Ders programınız güncellendi';
        $body = "Yeni ders programı {$date} tarihinden itibaren geçerli.";
        $type = self::notifType($db);
        $ins = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, ?, ?, ?, ?)");
        $sent = 0;
        // Öğretmende /panel/derslerim kendi programına yönlenir; derse giren kurucu vb. kendi derslerini görür (v107)
        foreach ($teachers as $uid) {
            $ins->execute([$uid, $type, $title, $body, '/panel/derslerim']);
            $sent++;
        }
        foreach (array_diff($students, $teachers) as $uid) {
            $ins->execute([$uid, $type, $title, $body, '/panel/program']);
            $sent++;
        }
        foreach ($parents as $gid => $sid) {
            $ins->execute([$gid, $type, $title, $body, "/panel/veli/ogrenci/{$sid}/program"]);
            $sent++;
        }
        if (class_exists('WebPush')) {
            WebPush::queue($teachers, $title, $body, '/panel/derslerim');
            WebPush::queue($students, $title, $body, '/panel/program');
            WebPush::queue(array_keys($parents), $title, $body, '/panel/bildirimler');
        }
        return $sent;
    }

    /** notifications.type ENUM ise listede olan bir değer; değilse 'ders_programi'. */
    public static function notifType(\PDO $db): string
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $st = $db->prepare("SELECT DATA_TYPE, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'type'");
            $st->execute();
            $c = $st->fetch(\PDO::FETCH_ASSOC);
            if ($c && strtolower((string) $c['DATA_TYPE']) === 'enum') {
                $col = (string) $c['COLUMN_TYPE'];
                foreach (['ders_programi', 'schedule', 'announcement', 'system', 'info'] as $want) {
                    if (str_contains($col, "'{$want}'")) {
                        return $cache = $want;
                    }
                }
                return $cache = preg_match("/'([^']+)'/", $col, $m) ? $m[1] : 'announcement';
            }
        } catch (\Throwable $e) {
        }
        return $cache = 'ders_programi';
    }

    // ================================================================
    // DERS ÖNCESİ BİLDİRİM
    // ================================================================

    public static function metaGet(\PDO $db, string $k): ?string
    {
        $st = $db->prepare("SELECT v FROM dp_meta WHERE k = ? LIMIT 1");
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public static function metaSet(\PDO $db, string $k, string $v): void
    {
        $db->prepare("INSERT INTO dp_meta (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([$k, $v]);
    }

    public static function cronCommand(): string
    {
        return self::cronBox()['line'];
    }

    /** cPanel formuna uygun ayrı zaman + komut (v99, CronLine). */
    public static function cronBox(): array
    {
        require_once __DIR__ . '/CronLine.php';
        return \CronLine::build('dp_reminders_cron.php', 'minute');
    }

    /** Ayarlar ekranı için hatırlatma durumu. */
    public static function remindInfo(\PDO $db, array $table): array
    {
        $seen = self::metaGet($db, 'cron_seen_at');
        $ts = $seen ? strtotime($seen) : false;
        return [
            'settings'  => self::decodeRemind((string) ($table['remind_settings'] ?? '')),
            'cron'      => self::cronBox(),
            'cron_cmd'  => self::cronBox()['command'],
            'cron_seen' => $ts ? (function_exists('dt_tr') ? dt_tr($seen) : $seen) : '',
            'cron_ok'   => $ts !== false && $ts >= time() - self::CRON_STALE,
        ];
    }

    /**
     * Cron'un her dakikası: bekleyen yayınları açar, sonra bugünün yaklaşan dersleri için öğretmene bildirim yazar.
     * @return array{state:string,sent:int,activated:int}
     */
    public static function runReminders(\PDO $db): array
    {
        if (!self::ready($db) || !class_exists('DersProgrami') || !DersProgrami::ready($db)) {
            return ['state' => 'kurulmamis', 'sent' => 0, 'activated' => 0];
        }
        self::metaSet($db, 'cron_seen_at', date('Y-m-d H:i:s'));
        $activated = self::activateDue($db);

        $termId = (int) ($db->query("SELECT id FROM terms WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetchColumn() ?: 0);
        if ($termId < 1) {
            return ['state' => 'donem_yok', 'sent' => 0, 'activated' => $activated];
        }
        $term = self::termOf($db, $termId);
        $today = date('Y-m-d');
        if (!empty($term['start_date']) && !empty($term['end_date']) && ($today < (string) $term['start_date'] || $today > (string) $term['end_date'])) {
            return ['state' => 'donem_disi', 'sent' => 0, 'activated' => $activated];
        }
        $st = $db->prepare("SELECT id, remind_settings FROM dp_tables WHERE term_id = ? LIMIT 1");
        $st->execute([$termId]);
        $table = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$table) {
            return ['state' => 'tablo_yok', 'sent' => 0, 'activated' => $activated];
        }
        $set = self::decodeRemind((string) ($table['remind_settings'] ?? ''));
        if (!$set['on']) {
            return ['state' => 'kapali', 'sent' => 0, 'activated' => $activated];
        }
        $tid = (int) $table['id'];
        $st = $db->prepare("SELECT COUNT(*) FROM dp_versions WHERE table_id = ? AND status = 'yayinda'");
        $st->execute([$tid]);
        if (!(int) $st->fetchColumn()) {
            return ['state' => 'yayin_yok', 'sent' => 0, 'activated' => $activated];
        }

        $st = $db->prepare("
            SELECT cs.id, cs.class_id, cs.course_id, cs.teacher_id, cs.time_start, cs.time_end, cl.name AS class_name, co.name AS course_name
            FROM class_schedules cs
            JOIN users u ON u.id = cs.teacher_id AND u.status = 'active'
            JOIN classes cl ON cl.id = cs.class_id
            JOIN courses co ON co.id = cs.course_id
            WHERE cs.dp_table_id = ? AND cs.is_active = 1 AND cs.day_of_week = ?
        ");
        $st->execute([$tid, (int) date('N')]);
        $rows = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $rows[] = [
                'id' => (int) $r['id'], 'class' => (int) $r['class_id'], 'course' => (int) $r['course_id'], 'teacher' => (int) $r['teacher_id'],
                'start' => substr((string) $r['time_start'], 0, 5), 'end' => substr((string) $r['time_end'], 0, 5),
                'class_name' => (string) $r['class_name'], 'course_name' => (string) $r['course_name'],
            ];
        }
        $due = self::dueReminders($rows, date('H:i'), $set['minutes']);
        // Ortak ders: aynı öğretmen + saat + ders tek bildirim
        $groups = [];
        foreach ($due as $r) {
            $groups[$r['teacher'] . '|' . $r['start'] . '|' . $r['course']][] = $r;
        }
        $log = $db->prepare("INSERT IGNORE INTO dp_reminder_log (schedule_id, lesson_date, user_id, sent_at) VALUES (?, ?, ?, NOW())");
        $ins = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, ?, ?, ?, ?)");
        $type = self::notifType($db);
        $sent = 0;
        foreach ($groups as $list) {
            $new = [];
            foreach ($list as $r) {
                $log->execute([$r['id'], $today, $r['teacher']]);
                if ($log->rowCount() > 0) {
                    $new[] = $r;
                }
            }
            if (!$new) {
                continue;
            }
            $first = $new[0];
            $text = self::reminderText($first['start'], array_column($new, 'class_name'), $first['course_name']);
            $url = '/panel/yoklama?program_id=' . $first['id'] . '&tarih=' . $today;
            $ins->execute([$first['teacher'], $type, 'Ders hatırlatması', $text, $url]);
            if (class_exists('WebPush')) {
                WebPush::queue([$first['teacher']], 'Ders hatırlatması', $text, $url);
            }
            $sent++;
        }
        $db->prepare("DELETE FROM dp_reminder_log WHERE lesson_date < (CURDATE() - INTERVAL " . self::LOG_DAYS . " DAY)")->execute();
        return ['state' => 'calisti', 'sent' => $sent, 'activated' => $activated];
    }
}
