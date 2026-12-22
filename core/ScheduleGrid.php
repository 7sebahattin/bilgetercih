<?php
/**
 * ScheduleGrid — haftalık ders programı tablosu (v110): saatler üstte, günler solda.
 * Ders saatleri sabit sütundur (1–14, frame()); her gün aynı sütunları kullanır, cumadan sonra yalnız kalın çizgi vardır (v114).
 * Kutuda dersin kısa adı (courses.code) yazar; tam ad, öğretmen/sınıf ve saat aralığı üzerine gelince açılan balondadır.
 * Öğretmen, Ders Programı › Öğretmenler ekranındaki «Kısa Adı» ile; kısa adı yoksa tam adıyla yazılır (withShort()).
 *
 * /panel/program (öğretmen, öğrenci, yönetici), şube kartı ve veli program ekranı aynı tabloyu buradan çizer.
 * Yönetici ekranı şube/öğretmen değiştirince tabloyu tarayıcıda yeniden çizer: assets/panel/js/schedule-grid.js
 * içindeki `html()` bu dosyadaki `html()` ile AYNI çıktıyı vermelidir (test_all.php 91. bölüm karşılaştırır).
 * «Paylaş» düğmesi resmi bu tablonun data-* özniteliklerinden çizer.
 */
require_once __DIR__ . '/SchemaCache.php';

final class ScheduleGrid
{
    public const DAYS = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'];
    private const SHORT_DAYS = [1 => 'Pzt', 2 => 'Sal', 3 => 'Çar', 4 => 'Per', 5 => 'Cum', 6 => 'Cmt', 7 => 'Paz'];
    /** Öğretmen programında bu saatten sonrası «akşam» sayılır: üst satırdaki saat kutusu farklı tonda (v114: 16:20). */
    private const EVENING = '16:20';
    private const DEFAULT_HEX = '#0d6efd';

    /**
     * Program satırlarına dersin kısa adını (courses.code → `course_short`) ve öğretmenin «Kısa Adı»nı
     * (dp_teachers.short_name → `teacher_short`) ekler.
     * Satır yayındaki bir programdansa (dp_table_id) o programın kısa adı, değilse en son programınki.
     */
    public static function withShort(\PDO $db, array $rows): array
    {
        $rows = self::withCourseShort($db, $rows);
        $ids = array_values(array_unique(array_filter(array_map(static fn (array $r): int => (int) ($r['teacher_id'] ?? 0), $rows))));
        if (!$ids) {
            return $rows;
        }
        try {
            if (!SchemaCache::tableExists($db, 'dp_teachers')) {
                return $rows;
            }
            $st = $db->prepare('SELECT table_id, user_id, short_name FROM dp_teachers WHERE short_name IS NOT NULL AND user_id IN ('
                . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY table_id');
            $st->execute($ids);
        } catch (\Throwable $e) {
            error_log('ScheduleGrid::withShort: ' . $e->getMessage());
            return $rows;
        }
        $by = $last = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $short = trim((string) $r['short_name']);
            if ($short !== '') {
                $by[(int) $r['table_id']][(int) $r['user_id']] = $last[(int) $r['user_id']] = $short;
            }
        }
        foreach ($rows as &$r) {
            $tid = (int) ($r['teacher_id'] ?? 0);
            $r['teacher_short'] = $by[(int) ($r['dp_table_id'] ?? 0)][$tid] ?? $last[$tid] ?? '';
        }
        unset($r);
        return $rows;
    }

    private static function withCourseShort(\PDO $db, array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (array $r): int => (int) ($r['course_id'] ?? 0), $rows))));
        if (!$ids) {
            return $rows;
        }
        try {
            if (!SchemaCache::columnExists($db, 'courses', 'code')) {
                return $rows;
            }
            $st = $db->prepare('SELECT id, code FROM courses WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $st->execute($ids);
            $code = $st->fetchAll(\PDO::FETCH_KEY_PAIR);
        } catch (\Throwable $e) {
            error_log('ScheduleGrid::withCourseShort: ' . $e->getMessage());
            return $rows;
        }
        foreach ($rows as &$r) {
            $r['course_short'] = trim((string) ($code[(int) ($r['course_id'] ?? 0)] ?? ''));
        }
        unset($r);
        return $rows;
    }

    /**
     * Tablonun sabit iskeleti: yayındaki programın bütün ders saatleri (1–14) ve gün sayısı (v114).
     * Yayındaki sürümün saatleri okunur; çalışma kopyasında sonradan değişen saatler yayındaki tabloyu kaydırmaz.
     * Programdan gelmeyen (elle girilmiş) satırlarda boş döner, sütunlar satırların kendi saatlerinden kurulur.
     * @param array<int,array> $rows program satırları (dp_table_id)
     * @return array{hours:list<array{0:int,1:string,2:string}>,days:int}
     */
    public static function frame(array $rows, ?\PDO $db = null): array
    {
        $none = ['hours' => [], 'days' => 0];
        $n    = array_count_values(array_filter(array_map(static fn (array $r): int => (int) ($r['dp_table_id'] ?? 0), $rows)));
        if (!$n) {
            return $none;
        }
        arsort($n);
        $tid = (int) array_key_first($n);
        try {
            $db ??= Database::getInstance()->getConnection();
            try {
                $st = $db->prepare("SELECT JSON_EXTRACT(snapshot, '$.settings.day_count') AS d, JSON_EXTRACT(snapshot, '$.settings.period_count') AS n,
                    JSON_EXTRACT(snapshot, '$.periods') AS p FROM dp_versions WHERE table_id = ? AND status = 'yayinda' ORDER BY version_no DESC LIMIT 1");
                $st->execute([$tid]);
                $v = $st->fetch(\PDO::FETCH_ASSOC);
                if ($v && is_array($p = json_decode((string) $v['p'], true)) && ($f = self::frameOf($p, (int) $v['n'], (int) $v['d']))['hours']) {
                    return $f;
                }
            } catch (\PDOException $e) {
                error_log('ScheduleGrid::frame (sürüm): ' . $e->getMessage());
            }
            $st = $db->prepare("SELECT p.no, p.start_time AS start, p.end_time AS `end`, t.period_count, t.day_count
                FROM dp_periods p JOIN dp_tables t ON t.id = p.table_id WHERE p.table_id = ? AND p.kind = 'saat'");
            $st->execute([$tid]);
            $p = $st->fetchAll(\PDO::FETCH_ASSOC);
            return $p ? self::frameOf($p, (int) $p[0]['period_count'], (int) $p[0]['day_count']) : $none;
        } catch (\Throwable $e) {
            error_log('ScheduleGrid::frame: ' . $e->getMessage());
            return $none;
        }
    }

    /** @return array{hours:list<array{0:int,1:string,2:string}>,days:int} */
    public static function frameOf(array $periods, int $count, int $days): array
    {
        $hours = [];
        foreach ($periods as $p) {
            $no    = (int) ($p['no'] ?? 0);
            $start = substr((string) ($p['start'] ?? ''), 0, 5);
            if ($no >= 1 && $no <= $count && $start !== '') {
                $hours[$no] = [$no, $start, substr((string) ($p['end'] ?? ''), 0, 5)];
            }
        }
        ksort($hours);
        return ['hours' => array_values($hours), 'days' => max(0, min(7, $days))];
    }

    /**
     * Tablonun sütunları: iskeletteki saatler + (varsa) hiçbirine uymayan satırların kendi saati (numarasız).
     * İskelet yoksa satırların saatleri 1'den numaralanır.
     * @param array<int,array<int,array>> $days gün → row() satırları
     * @return array{0:list<array{0:string,1:string,2:string}>,1:array<string,int>} sütunlar, «başlangıç–bitiş» → sütun sırası
     */
    public static function columns(array $days, array $hours): array
    {
        $cols = [];
        foreach ($hours as [$no, $s, $e]) {
            $cols[] = [(string) $no, $s, $e];
        }
        $known = array_column($cols, 1);
        $extra = [];
        foreach ($days as $rows) {
            foreach ($rows as $r) {
                if (!in_array($r['start'], $known, true)) {
                    $extra[$r['start'] . '–' . $r['end']] = ['', $r['start'], $r['end']];
                }
            }
        }
        $cols = array_merge($cols, array_values($extra));
        usort($cols, static fn (array $a, array $b): int => strcmp($a[1], $b[1]) ?: strcmp($a[2], $b[2]));
        $at = [];
        foreach ($cols as $i => $c) {
            if (!$hours) {
                $cols[$i][0] = (string) ($i + 1);
            }
            $at[$c[1] . '–' . $c[2]] = $i;
            $at[$c[1]] ??= $i;
        }
        return [$cols, $at];
    }

    /** Koyu ders renginin üstünde yazı beyaz olur. */
    private static function isDark(string $hex): bool
    {
        [$r, $g, $b] = array_map('hexdec', str_split(substr($hex, 1), 2));
        return ($r * 299 + $g * 587 + $b * 114) / 1000 < 75;
    }

    /** Veritabanı satırını tablo hücresinin alanlarına çevirir. */
    public static function row(array $r): array
    {
        $teacher = trim((string) ($r['teacher_name'] ?? ''));
        if ($teacher === '') {
            $teacher = trim(($r['t_first'] ?? '') . ' ' . ($r['t_last'] ?? ''));
        }
        return [
            'id'      => (int) ($r['id'] ?? 0),
            'start'   => substr((string) ($r['time_start'] ?? ''), 0, 5),
            'end'     => substr((string) ($r['time_end'] ?? ''), 0, 5),
            'course'  => trim((string) ($r['course_name'] ?? '')) ?: 'Ders belirtilmemiş',
            'code'    => trim((string) ($r['course_short'] ?? '')),
            'class'   => trim((string) ($r['class_name'] ?? '')),
            'teacher' => $teacher,
            'short'   => trim((string) ($r['teacher_short'] ?? '')),
            'room'    => trim((string) ($r['classroom'] ?? '')),
            'color'   => self::hex($r['color_hex'] ?? null),
        ];
    }

    public static function hex($hex): string
    {
        $raw = trim((string) ($hex ?? ''));
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $raw)) {
            return strtolower($raw);
        }
        if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $raw, $m)) {
            return strtolower('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        }
        return self::DEFAULT_HEX;
    }

    /** @return array{0:string,1:string,2:string} üst satır, alt satır, alt satırın tam hâli (ipucu) */
    public static function lines(array $row, string $mode): array
    {
        return $mode === 'teacher'
            ? [$row['class'] !== '' ? $row['class'] : '—', $row['course'], $row['course']]
            : [$row['course'], ($row['short'] ?? '') !== '' ? $row['short'] : $row['teacher'], $row['teacher']];
    }

    /**
     * @param array<int,array<int,array>> $schedule gün (1–7) → satırlar
     * @param array{mode?:string,title?:string,sub?:string,inst?:string,today?:int,frame?:array,delete?:callable} $opt
     *        mode: teacher = sınıf üstte, ders altta; class = ders üstte, öğretmenin kısa adı altta; frame: frame()
     */
    public static function html(array $schedule, array $opt = []): string
    {
        $h     = static fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $mode  = ($opt['mode'] ?? '') === 'teacher' ? 'teacher' : 'class';
        $today = (int) ($opt['today'] ?? 0);
        $del   = $opt['delete'] ?? null;
        $frame = $opt['frame'] ?? [];

        $days = [];
        $last = 0;
        foreach (self::DAYS as $d => $_) {
            $days[$d] = array_map([self::class, 'row'], array_values($schedule[$d] ?? []));
            $last     = $days[$d] ? $d : $last;
        }
        if ($last === 0) {
            return '';
        }
        $last = max($last, (int) ($frame['days'] ?? 0) ?: 6, 5);
        [$cols, $at] = self::columns($days, $frame['hours'] ?? []);
        $n = count($cols);

        $out = '<div class="sch-desktop-grid"><div class="sg-box"><table class="sg-table" data-no-scroll-wrap data-sch-grid'
            . ' data-title="' . $h($opt['title'] ?? '') . '" data-sub="' . $h($opt['sub'] ?? '') . '" data-inst="' . $h($opt['inst'] ?? '') . '"'
            . ' style="--sg-n:' . $n . '"><thead><tr><th class="sg-corner">Gün</th>';
        foreach ($cols as [$no, $s, $e]) {
            $out .= '<th class="sg-hour' . ($mode === 'teacher' && $s >= self::EVENING ? ' sg-eve' : '') . '" data-no="' . $h($no) . '" data-start="' . $h($s) . '" data-end="' . $h($e) . '">'
                . '<div class="sg-h">' . ($no !== '' ? '<b>' . $h($no) . '</b>' : '') . '<span>' . $h($s) . '<small>' . $h($e) . '</small></span></div></th>';
        }
        $out .= '</tr></thead><tbody>';
        for ($d = 1; $d <= $last; $d++) {
            if ($d === 6) { // cuma ile cumartesi arasındaki kalın çizgi
                $out .= '<tr class="sg-split" aria-hidden="true"><td colspan="' . ($n + 1) . '"></td></tr>';
            }
            $name = self::DAYS[$d];
            $out .= '<tr' . ($d === $today ? ' class="is-today"' : '') . ' data-day="' . $h($name) . '"><th class="sg-day" scope="row"><span>' . $h($name) . '</span><abbr>' . $h(self::SHORT_DAYS[$d]) . '</abbr>'
                . ($d === $today ? '<small>Bugün</small>' : '') . '</th>';
            $cells = array_fill(0, $n, []);
            foreach ($days[$d] as $r) {
                $cells[$at[$r['start'] . '–' . $r['end']] ?? $at[$r['start']]][] = $r;
            }
            // Art arda aynı ders (aynı sınıf, öğretmen, derslik) tek blok gibi çizilir
            $sig = array_map(static fn (array $c): string => implode("\n", array_map(static fn (array $r): string => $r['course'] . '|' . $r['class'] . '|' . $r['teacher'] . '|' . $r['room'], $c)), $cells);
            for ($i = $from = 0; $i < $n; $i++) {
                if (!$cells[$i]) {
                    $out .= '<td></td>';
                    continue;
                }
                $joinL = $i > 0 && $sig[$i - 1] === $sig[$i];
                $joinR = $i + 1 < $n && $sig[$i + 1] === $sig[$i];
                $from  = $joinL ? $from : $i;
                for ($to = $i; $to + 1 < $n && $sig[$to + 1] === $sig[$i]; $to++);
                $out .= '<td class="sg-has">';
                foreach ($cells[$i] as $k => $r) {
                    [$top, $bottom, $full] = self::lines($r, $mode);
                    if ($r['code'] !== '') {
                        $mode === 'teacher' ? $bottom = $r['code'] : $top = $r['code'];
                    }
                    $tip = array_filter([
                        $r['course'],
                        $mode === 'teacher' ? ($r['class'] !== '' ? 'Sınıf: ' . $r['class'] : '') : ($full !== '' ? 'Öğretmen: ' . $full : ''),
                        $name . ' ' . $cells[$from][$k]['start'] . '–' . $cells[$to][$k]['end'] . ' · ' . ($to - $from + 1) . ' saat',
                        $r['room'] !== '' ? 'Derslik: ' . $r['room'] : '',
                    ], 'strlen');
                    $out .= '<div class="sg-slot" data-b="' . $d . '-' . $from . '-' . $k . '" data-tip="' . $h(implode("\n", $tip)) . '">'
                        . '<div class="schedule-cell' . ($joinL ? ' sg-l' : '') . ($joinR ? ' sg-r' : '') . (self::isDark($r['color']) ? ' sg-dark' : '') . '" data-top="' . $h($top) . '" data-bottom="' . $h($bottom) . '" data-room="' . $h($r['room']) . '" data-color="' . $h($r['color']) . '" style="--sg-c:' . $h($r['color']) . '">'
                        . '<div class="sg-top">' . $h($top) . '</div>'
                        . ($bottom !== '' ? '<div class="sg-bottom">' . $h($bottom) . '</div>' : '')
                        . ($r['room'] !== '' ? '<div class="sg-room">🚪 ' . $h($r['room']) . '</div>' : '')
                        . ($del ? $del($r['id']) : '')
                        . '</div></div>';
                }
                $out .= '</td>';
            }
            $out .= '</tr>';
        }
        return $out . '</tbody></table></div></div>';
    }

    /** Telefonda tablo yerine güne göre sıralı liste (şube kartı). */
    public static function listHtml(array $schedule, array $opt = []): string
    {
        $h    = static fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $mode = ($opt['mode'] ?? '') === 'teacher' ? 'teacher' : 'class';
        $del  = $opt['delete'] ?? null;
        $out  = '<div class="sg-list">';
        foreach (self::DAYS as $d => $name) {
            if (empty($schedule[$d])) {
                continue;
            }
            $out .= '<h3 class="sg-list-day">' . $h($name) . '</h3>';
            foreach ($schedule[$d] as $raw) {
                $r = self::row($raw);
                [$top, $bottom] = self::lines($r, $mode);
                $meta = implode(' · ', array_filter([$bottom, $r['room'] !== '' ? '🚪 ' . $r['room'] : ''], 'strlen'));
                $out .= '<div class="sg-list-row" style="--sg-c:' . $h($r['color']) . '"><span class="sg-list-time">' . $h($r['start']) . '–' . $h($r['end']) . '</span>'
                    . '<span class="sg-list-main"><strong>' . $h($top) . '</strong>' . ($meta !== '' ? '<small>' . $h($meta) . '</small>' : '') . '</span>'
                    . ($del ? $del($r['id']) : '') . '</div>';
            }
        }
        return $out . '</div>';
    }

    /** «Paylaş» düğmesi: tablonun resmini WhatsApp'a gönderme penceresini açar (schedule-grid.js). */
    public static function shareButton(bool $hidden = false): string
    {
        return '<button type="button" class="btn btn-success btn-sm" id="schShareBtn" data-sch-share' . ($hidden ? ' hidden' : '') . '>'
            . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>'
            . '<span>Paylaş</span></button>';
    }

    public static function script(string $base): string
    {
        $file = dirname(__DIR__) . '/assets/panel/js/schedule-grid.js';
        return '<script src="' . htmlspecialchars($base . '/assets/panel/js/schedule-grid.js?v=' . (int) @filemtime($file)) . '"></script>';
    }

    public static function institution(): string
    {
        try {
            return trim((string) (SystemSettings::institution()['name'] ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }
}
