<?php
/**
 * ScheduleGrid — haftalık ders programı tablosu (v110): saatler üstte, günler solda.
 * Hafta sonu saatleri hafta içinden farklıysa o gün kendi saat başlığıyla ayrı blokta çizilir (v111, blocks()).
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
    /** Öğretmen programında hafta içi bu saatten sonrası «akşam» sayılır: sütun başlığı farklı tonda (v113). */
    private const EVENING = '15:00';
    private const DEFAULT_HEX = '#0d6efd';

    /**
     * Program satırlarına öğretmenin «Kısa Adı»nı (dp_teachers.short_name) ekler: `teacher_short`.
     * Satır yayındaki bir programdansa (dp_table_id) o programın kısa adı, değilse en son programınki.
     */
    public static function withShort(\PDO $db, array $rows): array
    {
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

    /**
     * Günleri saat başlığı ortak olan bloklara ayırır. Hafta içi tek bloktur; cumartesi (ve pazar) saatleri
     * önceki blokta yoksa kendi başlığıyla yeni blok açılır, böylece saatler birbirine karışmaz.
     * @param array<int,array<int,array>> $days gün → row() satırları
     * @return array<int,array{days:array<int,int>,slots:array<string,array{0:string,1:string}>}>
     */
    public static function blocks(array $days): array
    {
        $blocks = [['days' => [], 'slots' => []]];
        foreach (self::DAYS as $d => $_) {
            $slots = [];
            foreach ($days[$d] ?? [] as $r) {
                $slots[$r['start'] . '–' . $r['end']] = [$r['start'], $r['end']];
            }
            $i = count($blocks) - 1;
            if ($d >= 6 && $blocks[$i]['slots'] && array_diff_key($slots, $blocks[$i]['slots'])) {
                $blocks[++$i] = ['days' => [], 'slots' => []];
            }
            $blocks[$i]['days'][] = $d;
            $blocks[$i]['slots'] += $slots;
        }
        foreach ($blocks as &$b) {
            ksort($b['slots'], SORT_STRING);
        }
        unset($b);
        return $blocks;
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
     * @param array{mode?:string,title?:string,sub?:string,inst?:string,today?:int,delete?:callable} $opt
     *        mode: teacher = sınıf üstte, ders altta; class = ders üstte, öğretmenin kısa adı altta
     */
    public static function html(array $schedule, array $opt = []): string
    {
        $h     = static fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $mode  = ($opt['mode'] ?? '') === 'teacher' ? 'teacher' : 'class';
        $today = (int) ($opt['today'] ?? 0);
        $del   = $opt['delete'] ?? null;

        $days  = [];
        foreach (self::DAYS as $d => $_) {
            $days[$d] = array_map([self::class, 'row'], array_values($schedule[$d] ?? []));
        }
        $blocks = self::blocks($days);
        $cols   = max(array_map(static fn (array $b): int => count($b['slots']), $blocks));
        if ($cols === 0) {
            return '';
        }
        $eve = [];
        for ($d = 1; $mode === 'teacher' && $d <= 5; $d++) {
            foreach ($days[$d] as $r) {
                if ($r['start'] >= self::EVENING) {
                    $eve[$r['start'] . '–' . $r['end']] = true;
                }
            }
        }
        $hours = static function (array $slots, bool $first) use ($h, $cols, $eve): string {
            $o = '<th class="sg-corner">Gün</th>';
            foreach ($slots as [$s, $e]) {
                $o .= '<th class="sg-hour' . ($first && isset($eve[$s . '–' . $e]) ? ' sg-eve' : '') . '" data-start="' . $h($s) . '" data-end="' . $h($e) . '">' . $h($s) . '<small>' . $h($e) . '</small></th>';
            }
            return $o . str_repeat('<th class="sg-none"></th>', $cols - count($slots));
        };

        $out = '<div class="sch-desktop-grid"><div class="card sg-card"><table class="sg-table" data-no-scroll-wrap data-sch-grid'
            . ' data-title="' . $h($opt['title'] ?? '') . '" data-sub="' . $h($opt['sub'] ?? '') . '" data-inst="' . $h($opt['inst'] ?? '') . '"'
            . ' style="min-width:' . (92 + $cols * 84) . 'px"><thead><tr>' . $hours($blocks[0]['slots'], true) . '</tr></thead><tbody>';
        foreach ($blocks as $bi => $b) {
            if ($bi > 0) {
                $out .= '<tr class="sg-hours sg-split">' . $hours($b['slots'], false) . '</tr>';
            }
            foreach ($b['days'] as $di => $d) {
                // Cuma ile cumartesi arasındaki kalın çizgi; ayrı saat başlığı varsa çizgi başlığın üstündedir
                $cls  = trim(($d === $today ? 'is-today' : '') . ($d === 6 && $di > 0 ? ' sg-split' : ''));
                $out .= '<tr' . ($cls !== '' ? ' class="' . $cls . '"' : '') . ' data-day="' . $h(self::DAYS[$d]) . '"><th class="sg-day" scope="row">'
                    . $h(self::DAYS[$d]) . ($d === $today ? '<small>Bugün</small>' : '') . '</th>';
                foreach ($b['slots'] as [$s, $e]) {
                    $out .= '<td>';
                    foreach ($days[$d] as $r) {
                        if ($r['start'] !== $s || $r['end'] !== $e) {
                            continue;
                        }
                        [$top, $bottom, $full] = self::lines($r, $mode);
                        $out .= '<div class="schedule-cell" data-top="' . $h($top) . '" data-bottom="' . $h($bottom) . '" data-room="' . $h($r['room']) . '" data-color="' . $h($r['color']) . '"'
                            . ' title="' . $h(trim($top . ' · ' . $full, ' ·')) . '" style="--sg-c:' . $h($r['color']) . '">'
                            . '<div class="sg-top sch-course-title">' . $h($top) . '</div>'
                            . ($bottom !== '' ? '<div class="sg-bottom">' . $h($bottom) . '</div>' : '')
                            . ($r['room'] !== '' ? '<div class="sg-room">🚪 ' . $h($r['room']) . '</div>' : '')
                            . ($del ? $del($r['id']) : '')
                            . '</div>';
                    }
                    $out .= '</td>';
                }
                $out .= str_repeat('<td class="sg-none"></td>', $cols - count($b['slots'])) . '</tr>';
            }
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
