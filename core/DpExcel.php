<?php
/**
 * DpExcel — Ders Programı çıktıları (6. aşama): program modeli + Excel (.xlsx) üretimi.
 *
 * model(): DersProgrami::data() çıktısından öğretmen ve sınıf programlarını kurar
 *   (her gün × saat kutusunun iki satırı + alttaki ders listesi). Baskı önizleme
 *   (assets/panel/js/dp-cikti.js → model()) aynı kurala uyar; test_all.php 42. bölüm
 *   ikisini aynı örnek veriyle karşılaştırır.
 * build(): gerçek .xlsx (ZipArchive) — birleştirilmiş başlıklar, ince kenarlık, sütun
 *   genişliği, satır yüksekliği, yazı boyutu, sayfa sonları. Sayfalar:
 *   Öğretmenlerin Çarşaf Programı · Sınıfların Çarşaf Programı ·
 *   Öğretmenlerin El Programı · Sınıfların El Programı.
 *
 * Saf sınıf: veritabanına dokunmaz. Resmî yazı alanları (Sayı, Konu, imza) YOK
 * (kullanıcı kararı: baskı yalnız tablo).
 */
class DpExcel
{
    public const ROW_MIN = 12;
    public const ROW_MAX = 80;
    public const ROW_DEFAULT = 25;
    public const COL_MIN = 3;
    public const COL_MAX = 30;
    public const COL_DEFAULT = 6;
    public const FONT_MIN = 6;
    public const FONT_MAX = 14;
    public const FONT_DEFAULT = 8;

    public const SHEETS = [
        'carsaf_ogretmen' => 'Öğretmenlerin Çarşaf Programı',
        'carsaf_sinif'    => 'Sınıfların Çarşaf Programı',
        'el_ogretmen'     => 'Öğretmenlerin El Programı',
        'el_sinif'        => 'Sınıfların El Programı',
    ];

    /** GET değerlerinden seçenekler (sınırlar içinde). */
    public static function options(array $q): array
    {
        $int = static function ($v, int $min, int $max, int $def): int {
            $v = trim((string) ($v ?? ''));
            if ($v === '' || !preg_match('/^\d{1,3}$/', $v)) {
                return $def;
            }
            return max($min, min($max, (int) $v));
        };
        $on = static fn ($k) => in_array((string) ($q[$k] ?? ''), ['1', 'on', 'evet'], true);
        return [
            'carsaf'   => $on('carsaf'),
            'ogretmen' => $on('ogretmen'),
            'sinif'    => $on('sinif'),
            'yon'      => (string) ($q['yon'] ?? '') === 'dikey' ? 'dikey' : 'yatay',
            'satir'    => $int($q['satir'] ?? null, self::ROW_MIN, self::ROW_MAX, self::ROW_DEFAULT),
            'sutun'    => $int($q['sutun'] ?? null, self::COL_MIN, self::COL_MAX, self::COL_DEFAULT),
            'font'     => $int($q['font'] ?? null, self::FONT_MIN, self::FONT_MAX, self::FONT_DEFAULT),
        ];
    }

    // ================================================================
    // MODEL
    // ================================================================

    /**
     * @param array $data DersProgrami::data() (+ term, institution)
     * @return array{D:int,P:int,days:array<int,string>,periods:array<int,array{start:string,end:string}>,
     *   teachers:list<array>,classes:list<array>}
     */
    public static function model(array $data): array
    {
        $set = (array) ($data['settings'] ?? []);
        $D = max(1, (int) ($set['day_count'] ?? 6));
        $P = max(1, (int) ($set['period_count'] ?? 8));

        $days = [];
        foreach ((array) ($data['days'] ?? []) as $d) {
            $d = (array) $d;
            $days[(int) $d['no']] = (string) ($d['long'] ?? '');
        }
        $periods = [];
        foreach ((array) ($data['periods'] ?? []) as $p) {
            $p = (array) $p;
            $periods[(int) $p['no']] = ['start' => (string) ($p['start'] ?? ''), 'end' => (string) ($p['end'] ?? '')];
        }
        for ($i = 1; $i <= $D; $i++) {
            $days[$i] = $days[$i] ?? (string) $i;
        }
        for ($i = 1; $i <= $P; $i++) {
            $periods[$i] = $periods[$i] ?? ['start' => '', 'end' => ''];
        }

        $classOrder = [];
        $className = [];
        foreach ((array) ($data['classes'] ?? []) as $i => $c) {
            $c = (array) $c;
            $classOrder[(int) $c['id']] = $i;
            $className[(int) $c['id']] = (string) $c['name'];
        }
        $course = [];
        foreach ((array) ($data['courses'] ?? []) as $c) {
            $c = (array) $c;
            $course[(int) $c['id']] = ['name' => (string) $c['name'], 'code' => (string) ($c['code'] ?? '')];
        }
        $teacher = [];
        foreach ((array) ($data['teachers'] ?? []) as $t) {
            $t = (array) $t;
            $teacher[(int) $t['id']] = [
                'name'  => trim((string) $t['first'] . ' ' . (string) $t['last']),
                'short' => (string) ($t['short'] ?? ''),
            ];
        }
        $activeClass = [];
        foreach ((array) ($data['classes'] ?? []) as $c) {
            $c = (array) $c;
            if (empty($c['removed'])) {
                $activeClass[(int) $c['id']] = true;
            }
        }
        $activeCourse = [];
        foreach ((array) ($data['courses'] ?? []) as $c) {
            $c = (array) $c;
            if (empty($c['removed'])) {
                $activeCourse[(int) $c['id']] = true;
            }
        }
        $lessons = [];
        foreach ((array) ($data['lessons'] ?? []) as $l) {
            $l = (array) $l;
            $cid = (int) $l['class'];
            $crid = (int) $l['course'];
            if (!isset($activeClass[$cid]) || !isset($activeCourse[$crid])) {
                continue;
            }
            $lessons[(int) $l['id']] = [
                'id' => (int) $l['id'], 'class' => $cid, 'course' => $crid,
                'hours' => (int) $l['hours'], 'teacher' => (int) ($l['teacher'] ?? 0), 'group' => (int) ($l['group'] ?? 0),
            ];
        }
        $byClassOrder = static function (array $a, array $b) use ($classOrder): int {
            return (($classOrder[$a['class']] ?? 999) <=> ($classOrder[$b['class']] ?? 999)) ?: ($a['id'] <=> $b['id']);
        };
        $members = [];
        foreach ($lessons as $l) {
            $members[self::unitKey($l)][] = $l;
        }
        foreach ($members as &$m) {
            usort($m, $byClassOrder);
        }
        unset($m);
        $unitClasses = static function (array $l) use ($members, $className): array {
            return array_map(static fn ($x) => $className[$x['class']] ?? '?', $members[self::unitKey($l)]);
        };

        // Kutular: öğretmen → [gün][saat][birim] ; sınıf → [gün][saat][ders]
        $tCells = [];
        $cCells = [];
        foreach ((array) ($data['placements'] ?? []) as $p) {
            $p = (array) $p;
            $l = $lessons[(int) $p['lesson']] ?? null;
            $d = (int) $p['day'];
            $h = (int) $p['period'];
            if (!$l || $d < 1 || $d > $D || $h < 1 || $h > $P) {
                continue;
            }
            $code = $course[$l['course']]['code'] ?? '';
            if ($l['teacher'] && isset($teacher[$l['teacher']])) {
                $tCells[$l['teacher']][$d][$h][self::unitKey($l)] = [
                    'a' => implode(', ', $unitClasses($l)),
                    'b' => $code,
                ];
            }
            $cCells[$l['class']][$d][$h][$l['id']] = [
                'a' => $code,
                'b' => $l['teacher'] ? ($teacher[$l['teacher']]['short'] ?? '') : '',
            ];
        }
        $flatten = static function (array $cells) use ($D, $P): array {
            $out = [];
            $n = 0;
            for ($d = 1; $d <= $D; $d++) {
                for ($h = 1; $h <= $P; $h++) {
                    $list = array_values($cells[$d][$h] ?? []);
                    if (!$list) {
                        continue;
                    }
                    $n++;
                    $out[$d][$h] = [
                        'a' => implode(' / ', array_unique(array_column($list, 'a'))),
                        'b' => implode(' / ', array_unique(array_column($list, 'b'))),
                    ];
                }
            }
            return [$out, $n];
        };

        $teachers = [];
        foreach ((array) ($data['teachers'] ?? []) as $t) {
            $t = (array) $t;
            $tid = (int) $t['id'];
            if (!empty($t['removed'])) {
                continue;
            }
            $mine = array_values(array_filter($lessons, static fn ($l) => $l['teacher'] === $tid));
            if (!$mine) {
                continue;
            }
            usort($mine, $byClassOrder);
            $seen = [];
            $list = [];
            $total = 0;
            foreach ($mine as $l) {
                $k = self::unitKey($l);
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $total += $l['hours'];
                $list[] = [
                    'classes' => implode(', ', $unitClasses($l)),
                    'course'  => $course[$l['course']]['name'] ?? '',
                    'hours'   => $l['hours'],
                ];
            }
            [$cells, $placed] = $flatten($tCells[$tid] ?? []);
            $teachers[] = [
                'id' => $tid, 'name' => $teacher[$tid]['name'], 'short' => $teacher[$tid]['short'],
                'total' => $total, 'placed' => $placed, 'cells' => $cells, 'list' => $list,
            ];
        }

        $classes = [];
        foreach ((array) ($data['classes'] ?? []) as $c) {
            $c = (array) $c;
            if (!empty($c['removed'])) {
                continue;
            }
            $cid = (int) $c['id'];
            $mine = array_values(array_filter($lessons, static fn ($l) => $l['class'] === $cid));
            $list = [];
            $total = 0;
            foreach ($mine as $l) {
                $total += $l['hours'];
                $list[] = [
                    'course'  => $course[$l['course']]['name'] ?? '',
                    'hours'   => $l['hours'],
                    'teacher' => $l['teacher'] ? ($teacher[$l['teacher']]['name'] ?? '') : '',
                ];
            }
            [$cells, $placed] = $flatten($cCells[$cid] ?? []);
            $classes[] = [
                'id' => $cid, 'name' => (string) $c['name'], 'total' => $total, 'placed' => $placed,
                'cells' => $cells, 'list' => $list,
            ];
        }

        return ['D' => $D, 'P' => $P, 'days' => $days, 'periods' => $periods, 'teachers' => $teachers, 'classes' => $classes];
    }

    /**
     * Yayındaki sürümün kopyasını (DersProgramiYayin::snapshot biçimi) model()
     * girdisine çevirir. Kopyada ders kısa adı yoktur; $codes [ders id => kısa ad].
     * @param array<int,string> $codes
     */
    public static function fromSnapshot(array $snap, array $codes = []): array
    {
        $teachers = [];
        foreach ((array) ($snap['teachers'] ?? []) as $t) {
            $t = (array) $t;
            $teachers[] = [
                'id' => (int) ($t['id'] ?? 0), 'first' => (string) ($t['name'] ?? ''), 'last' => '',
                'short' => (string) ($t['short'] ?? ''), 'removed' => !empty($t['removed']),
            ];
        }
        $courses = [];
        foreach ((array) ($snap['courses'] ?? []) as $c) {
            $c = (array) $c;
            $id = (int) ($c['id'] ?? 0);
            $courses[] = ['id' => $id, 'name' => (string) ($c['name'] ?? ''), 'code' => (string) ($codes[$id] ?? ''), 'removed' => !empty($c['removed'])];
        }
        $placements = [];
        foreach ((array) ($snap['placements'] ?? []) as $p) {
            $p = array_values((array) $p);
            $placements[] = ['lesson' => (int) ($p[0] ?? 0), 'day' => (int) ($p[1] ?? 0), 'period' => (int) ($p[2] ?? 0)];
        }
        return [
            'settings'   => (array) ($snap['settings'] ?? []),
            'days'       => (array) ($snap['days'] ?? []),
            'periods'    => (array) ($snap['periods'] ?? []),
            'courses'    => $courses,
            'classes'    => array_map(static fn ($c) => ['id' => (int) ($c['id'] ?? 0), 'name' => (string) ($c['name'] ?? ''), 'removed' => !empty($c['removed'])], (array) ($snap['classes'] ?? [])),
            'teachers'   => $teachers,
            'lessons'    => (array) ($snap['lessons'] ?? []),
            'placements' => $placements,
        ];
    }

    private static function unitKey(array $l): string
    {
        return $l['group'] ? 'g' . $l['group'] : 'l' . $l['id'];
    }

    /** Kutu metni: iki satır (Excel'de satır sonu, hücre kaydırmalı). */
    private static function cellText(?array $cell): string
    {
        if (!$cell) {
            return '';
        }
        return trim($cell['a'] . "\n" . $cell['b']);
    }

    private static function periodHead(array $periods, int $no): string
    {
        $s = $periods[$no]['start'] ?? '';
        return $s !== '' ? $no . "\n" . str_replace(':', '.', $s) : (string) $no;
    }

    // ================================================================
    // EXCEL (.xlsx)
    // ================================================================

    /** Stil numaraları (styles.xml cellXfs sırası). */
    private const ST_CELL = 1;   // ortalı, kenarlıklı, kaydırmalı
    private const ST_HEAD = 2;   // kalın, gri zemin, ortalı, kenarlıklı
    private const ST_TITLE = 3;  // büyük kalın başlık
    private const ST_LEFT = 4;   // sola yaslı, kenarlıklı
    private const ST_BOLD = 5;   // kalın, kenarlıksız
    private const ST_VHEAD = 6;  // dikey yazılı başlık
    private const ST_NUM = 7;    // sağa yaslı sayı, kenarlıklı
    private const ST_HEADL = 8;  // kalın, gri zemin, sola yaslı

    /**
     * @param array $data DersProgrami::data() + term{name} + institution
     * @param array $opt  options() çıktısı
     * @return array{bytes:string,sheets:list<string>}
     */
    public static function build(array $data, array $opt, string $date = ''): array
    {
        $m = self::model($data);
        $term = (string) (((array) ($data['term'] ?? []))['name'] ?? '');
        $inst = (string) ($data['institution'] ?? '');
        $date = $date !== '' ? $date : date('d.m.Y');
        $meta = trim(implode(' · ', array_filter([$term, $inst, $date], static fn ($v) => $v !== '')));

        $sheets = [];
        if ($opt['carsaf']) {
            $sheets[] = [self::SHEETS['carsaf_ogretmen'], self::carsaf($m, 'ogretmen', $opt, 'ÖĞRETMENLERİN DERS PROGRAMI', $meta)];
            $sheets[] = [self::SHEETS['carsaf_sinif'], self::carsaf($m, 'sinif', $opt, 'SINIFLARIN DERS PROGRAMI', $meta)];
        }
        if ($opt['ogretmen']) {
            $sheets[] = [self::SHEETS['el_ogretmen'], self::el($m, 'ogretmen', $opt, $meta)];
        }
        if ($opt['sinif']) {
            $sheets[] = [self::SHEETS['el_sinif'], self::el($m, 'sinif', $opt, $meta)];
        }
        if (!$sheets) {
            throw new \InvalidArgumentException('En az bir liste seçin.');
        }
        return ['bytes' => self::zip($sheets, (int) $opt['font']), 'sheets' => array_column($sheets, 0)];
    }

    /** Çarşaf liste: herkes bir satırda (yatay) ya da bir sütunda (dikey). */
    private static function carsaf(array $m, string $kind, array $opt, string $title, string $meta): string
    {
        $isT = $kind === 'ogretmen';
        $owners = $isT ? $m['teachers'] : $m['classes'];
        $D = $m['D'];
        $P = $m['P'];
        $rows = [];
        $merges = [];
        $heights = [];
        $rowH = (float) $opt['satir'];
        $colW = (float) $opt['sutun'];

        if ($opt['yon'] === 'yatay') {
            $last = 3 + $D * $P;
            $rows[1] = [1 => [$title . ($meta !== '' ? '   ' . $meta : ''), self::ST_TITLE]];
            $merges[] = self::ref(1, 1) . ':' . self::ref(1, $last);
            $heights[1] = 22;
            $rows[2] = [1 => ['Sıra', self::ST_HEAD], 2 => [$isT ? 'Adı Soyadı' : 'Sınıfın Adı', self::ST_HEAD], 3 => ['Top', self::ST_HEAD]];
            $rows[3] = [];
            foreach ([1, 2, 3] as $c) {
                $rows[3][$c] = ['', self::ST_HEAD];
                $merges[] = self::ref(2, $c) . ':' . self::ref(3, $c);
            }
            for ($d = 1; $d <= $D; $d++) {
                $c0 = 4 + ($d - 1) * $P;
                $rows[2][$c0] = [$m['days'][$d], self::ST_HEAD];
                for ($h = 1; $h <= $P; $h++) {
                    if ($h > 1) {
                        $rows[2][$c0 + $h - 1] = ['', self::ST_HEAD];
                    }
                    $rows[3][$c0 + $h - 1] = [(string) $h, self::ST_HEAD];
                }
                if ($P > 1) {
                    $merges[] = self::ref(2, $c0) . ':' . self::ref(2, $c0 + $P - 1);
                }
            }
            $r = 4;
            foreach ($owners as $i => $o) {
                $rows[$r] = [1 => [$i + 1, self::ST_NUM], 2 => [$o['name'], self::ST_LEFT], 3 => [$o['total'], self::ST_NUM]];
                for ($d = 1; $d <= $D; $d++) {
                    for ($h = 1; $h <= $P; $h++) {
                        $rows[$r][3 + ($d - 1) * $P + $h] = [self::cellText($o['cells'][$d][$h] ?? null), self::ST_CELL];
                    }
                }
                $heights[$r] = $rowH;
                $r++;
            }
            $cols = [1 => 5, 2 => 24, 3 => 5];
            for ($c = 4; $c <= $last; $c++) {
                $cols[$c] = $colW;
            }
            return self::sheetXml($rows, $merges, $cols, $heights, ['freeze' => 'D4', 'landscape' => true, 'fitWidth' => true]);
        }

        // Dikey: günler ve saatler satırlarda, herkes bir sütunda
        $last = 2 + count($owners);
        $rows[1] = [1 => [$title . ($meta !== '' ? '   ' . $meta : ''), self::ST_TITLE]];
        $merges[] = self::ref(1, 1) . ':' . self::ref(1, max(2, $last));
        $heights[1] = 22;
        $rows[2] = [1 => ['Gün', self::ST_HEAD], 2 => ['Saat', self::ST_HEAD]];
        $rows[3] = [1 => ['', self::ST_HEAD], 2 => ['', self::ST_HEAD]];
        $merges[] = 'A2:A3';
        $merges[] = 'B2:B3';
        foreach ($owners as $i => $o) {
            $rows[2][3 + $i] = [$o['name'], self::ST_VHEAD];
            $rows[3][3 + $i] = [$o['total'], self::ST_HEAD];
        }
        $heights[2] = 90;
        $r = 4;
        for ($d = 1; $d <= $D; $d++) {
            $r0 = $r;
            for ($h = 1; $h <= $P; $h++) {
                $rows[$r] = [1 => [$h === 1 ? $m['days'][$d] : '', self::ST_VHEAD], 2 => [self::periodHead($m['periods'], $h), self::ST_HEAD]];
                foreach ($owners as $i => $o) {
                    $rows[$r][3 + $i] = [self::cellText($o['cells'][$d][$h] ?? null), self::ST_CELL];
                }
                $heights[$r] = $rowH;
                $r++;
            }
            if ($P > 1) {
                $merges[] = self::ref($r0, 1) . ':' . self::ref($r - 1, 1);
            }
        }
        $cols = [1 => 5, 2 => 7];
        for ($c = 3; $c <= $last; $c++) {
            $cols[$c] = $colW;
        }
        return self::sheetXml($rows, $merges, $cols, $heights, ['freeze' => 'C4', 'landscape' => false, 'fitWidth' => true]);
    }

    /** El programı: her öğretmen / sınıf ayrı blok, araya sayfa sonu. */
    private static function el(array $m, string $kind, array $opt, string $meta): string
    {
        $isT = $kind === 'ogretmen';
        $owners = $isT ? $m['teachers'] : $m['classes'];
        $D = $m['D'];
        $P = $m['P'];
        $last = 1 + $P;
        $rows = [];
        $merges = [];
        $heights = [];
        $breaks = [];
        $rowH = (float) $opt['satir'];
        $r = 1;
        foreach ($owners as $o) {
            $rows[$r] = [1 => [$o['name'] . ($meta !== '' ? '   ' . $meta : ''), self::ST_TITLE]];
            $merges[] = self::ref($r, 1) . ':' . self::ref($r, $last);
            $heights[$r] = 22;
            $r++;
            $rows[$r] = [1 => ['', self::ST_HEAD]];
            for ($h = 1; $h <= $P; $h++) {
                $rows[$r][1 + $h] = [self::periodHead($m['periods'], $h), self::ST_HEAD];
            }
            $heights[$r] = 26;
            $r++;
            for ($d = 1; $d <= $D; $d++) {
                $rows[$r] = [1 => [$m['days'][$d], self::ST_HEADL]];
                for ($h = 1; $h <= $P; $h++) {
                    $rows[$r][1 + $h] = [self::cellText($o['cells'][$d][$h] ?? null), self::ST_CELL];
                }
                $heights[$r] = $rowH;
                $r++;
            }
            $rows[$r] = [1 => ['Toplam Ders Saati: ' . $o['total'], self::ST_BOLD]];
            $merges[] = self::ref($r, 1) . ':' . self::ref($r, $last);
            $r++;
            $r++; // boş satır
            // Liste: sınıf/ders adı geniş sütunlara yayılır; HDS tek sütun kalır
            $span = max(1, intdiv($P, 3));
            if ($isT) {
                $c1 = 2;
                $c2 = $c1 + $span;
                $c3 = min($last, $c2 + $span);
            } else {
                // Sınıfta: Dersin Adı (1..$c1-1), HDS ($c1), Öğretmen ($c2..$last)
                $c1 = max(2, min($last - 1, 1 + $span));
                $c2 = $c1 + 1;
                $c3 = $last;
            }
            $head = $isT ? ['Sınıf', 'Dersin Adı', 'HDS'] : ['Dersin Adı', 'HDS', 'Öğretmen'];
            $rows[$r] = [1 => [$head[0], self::ST_HEADL], $c1 => [$head[1], self::ST_HEADL], $c2 => [$head[2], self::ST_HEADL]];
            self::spanRow($rows, $merges, $r, $isT, $c1, $c2, $c3, $last, self::ST_HEADL);
            $r++;
            foreach ($o['list'] as $it) {
                $vals = $isT ? [$it['classes'], $it['course'], $it['hours']] : [$it['course'], $it['hours'], $it['teacher']];
                $rows[$r] = [1 => [$vals[0], self::ST_LEFT], $c1 => [$vals[1], $isT ? self::ST_LEFT : self::ST_NUM], $c2 => [$vals[2], $isT ? self::ST_NUM : self::ST_LEFT]];
                self::spanRow($rows, $merges, $r, $isT, $c1, $c2, $c3, $last, self::ST_LEFT);
                $r++;
            }
            $breaks[] = $r - 1;
            $r += 1;
        }
        if (!$owners) {
            $rows[1] = [1 => [$isT ? 'Öğretmene atanmış ders yok.' : 'Şube yok.', self::ST_BOLD]];
        }
        array_pop($breaks);
        $maxCol = max($last, 3);
        $cols = [1 => 16];
        for ($c = 2; $c <= $maxCol; $c++) {
            $cols[$c] = max((float) $opt['sutun'], 9.0);
        }
        return self::sheetXml($rows, $merges, $cols, $heights, ['landscape' => false, 'fitWidth' => true, 'breaks' => $breaks]);
    }

    /** Listede geniş sütunların birleşimi (kalan hücreler aynı stille boş doldurulur). */
    private static function spanRow(array &$rows, array &$merges, int $r, bool $isT, int $c1, int $c2, int $c3, int $last, int $style): void
    {
        if ($isT) {
            // Öğretmen: Sınıf (1), Dersin Adı ($c1..$c2-1), HDS ($c2)
            for ($c = $c1 + 1; $c < $c2; $c++) {
                $rows[$r][$c] = ['', $style];
            }
            if ($c2 - 1 > $c1) {
                $merges[] = self::ref($r, $c1) . ':' . self::ref($r, $c2 - 1);
            }
        } else {
            // Sınıf: Dersin Adı (1..$c1-1), HDS ($c1, tek sütun), Öğretmen ($c2..$last)
            $st0 = $rows[$r][1][1] ?? $style;
            for ($c = 2; $c < $c1; $c++) {
                $rows[$r][$c] = ['', $st0];
            }
            if ($c1 - 1 > 1) {
                $merges[] = self::ref($r, 1) . ':' . self::ref($r, $c1 - 1);
            }
            $end = max($c2, $last);
            $st2 = $rows[$r][$c2][1] ?? $style;
            for ($c = $c2 + 1; $c <= $end; $c++) {
                $rows[$r][$c] = ['', $st2];
            }
            if ($end > $c2) {
                $merges[] = self::ref($r, $c2) . ':' . self::ref($r, $end);
            }
        }
        unset($c3);
    }

    // ── XML yardımcıları ─────────────────────────────────────────

    public static function colName(int $c): string
    {
        $s = '';
        while ($c > 0) {
            $m = ($c - 1) % 26;
            $s = chr(65 + $m) . $s;
            $c = intdiv($c - 1, 26);
        }
        return $s;
    }

    private static function ref(int $r, int $c): string
    {
        return self::colName($c) . $r;
    }

    private static function x(string $v): string
    {
        // XML 1.0'da geçersiz kontrol karakterlerini at
        $v = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v);
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function sheetXml(array $rows, array $merges, array $cols, array $heights, array $o): string
    {
        ksort($rows);
        $maxC = 1;
        $maxR = $rows ? max(array_keys($rows)) : 1;
        $data = '';
        foreach ($rows as $r => $cells) {
            ksort($cells);
            $attr = isset($heights[$r]) ? ' ht="' . (float) $heights[$r] . '" customHeight="1"' : '';
            $data .= '<row r="' . $r . '"' . $attr . '>';
            foreach ($cells as $c => [$val, $style]) {
                $maxC = max($maxC, $c);
                $ref = self::ref($r, $c);
                if (is_int($val) || is_float($val)) {
                    $data .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $val . '</v></c>';
                } elseif ((string) $val === '') {
                    $data .= '<c r="' . $ref . '" s="' . $style . '"/>';
                } else {
                    $data .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::x((string) $val) . '</t></is></c>';
                }
            }
            $data .= '</row>';
        }
        $colXml = '';
        if ($cols) {
            ksort($cols);
            $colXml = '<cols>';
            foreach ($cols as $c => $w) {
                $colXml .= '<col min="' . $c . '" max="' . $c . '" width="' . round((float) $w, 2) . '" customWidth="1"/>';
            }
            $colXml .= '</cols>';
        }
        $view = '<sheetViews><sheetView workbookViewId="0"';
        if (!empty($o['freeze'])) {
            preg_match('/^([A-Z]+)(\d+)$/', $o['freeze'], $fm);
            $xs = 0;
            foreach (str_split($fm[1]) as $ch) {
                $xs = $xs * 26 + (ord($ch) - 64);
            }
            $view .= '><pane xSplit="' . ($xs - 1) . '" ySplit="' . ((int) $fm[2] - 1) . '" topLeftCell="' . $o['freeze'] . '" activePane="bottomRight" state="frozen"/></sheetView>';
        } else {
            $view .= '/>';
        }
        $view .= '</sheetViews>';
        $mergeXml = '';
        if ($merges) {
            $merges = array_values(array_unique($merges));
            $mergeXml = '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $mg) {
                $mergeXml .= '<mergeCell ref="' . $mg . '"/>';
            }
            $mergeXml .= '</mergeCells>';
        }
        $breakXml = '';
        if (!empty($o['breaks'])) {
            $breakXml = '<rowBreaks count="' . count($o['breaks']) . '" manualBreakCount="' . count($o['breaks']) . '">';
            foreach ($o['breaks'] as $b) {
                $breakXml .= '<brk id="' . (int) $b . '" max="16383" man="1"/>';
            }
            $breakXml .= '</rowBreaks>';
        }
        $fit = !empty($o['fitWidth']);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . ($fit ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '')
            . '<dimension ref="A1:' . self::ref($maxR, $maxC) . '"/>'
            . $view
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . $colXml
            . '<sheetData>' . $data . '</sheetData>'
            . $mergeXml
            . '<printOptions horizontalCentered="1"/>'
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="' . (!empty($o['landscape']) ? 'landscape' : 'portrait') . '"'
            . ($fit ? ' fitToWidth="1" fitToHeight="0"' : '') . '/>'
            . $breakXml
            . '</worksheet>';
    }

    private static function stylesXml(int $font): string
    {
        $f = max(self::FONT_MIN, min(self::FONT_MAX, $font));
        $font = static fn (int $sz, bool $b) => '<font>' . ($b ? '<b/>' : '') . '<sz val="' . $sz . '"/><name val="Arial"/><family val="2"/></font>';
        $thin = '<border><left style="thin"><color rgb="FF808080"/></left><right style="thin"><color rgb="FF808080"/></right>'
              . '<top style="thin"><color rgb="FF808080"/></top><bottom style="thin"><color rgb="FF808080"/></bottom><diagonal/></border>';
        $al = static fn (string $h, int $rot = 0) => '<alignment horizontal="' . $h . '" vertical="center" wrapText="1"' . ($rot ? ' textRotation="' . $rot . '"' : '') . '/>';
        $xf = static fn (int $fontId, int $fill, int $border, string $align, bool $numAlign = false)
            => '<xf numFmtId="0" fontId="' . $fontId . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
             . ($fill ? ' applyFill="1"' : '') . ($border ? ' applyBorder="1"' : '') . ' applyFont="1" applyAlignment="1">' . $align . '</xf>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">' . $font($f, false) . $font($f, true) . $font($f + 4, true) . '</fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $thin . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="9">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . $xf(0, 0, 1, $al('center'))           // 1 kutu
            . $xf(1, 2, 1, $al('center'))           // 2 başlık
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 3 büyük başlık
            . $xf(0, 0, 1, $al('left'))             // 4 sola yaslı
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 5 kalın
            . $xf(1, 2, 1, $al('center', 90))       // 6 dikey başlık
            . $xf(0, 0, 1, $al('right'))            // 7 sayı
            . $xf(1, 2, 1, $al('left'))             // 8 sola yaslı başlık
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /** @param list<array{0:string,1:string}> $sheets */
    private static function zip(array $sheets, int $font): string
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('Sunucuda ZipArchive yok; Excel dosyası oluşturulamadı.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'dpx');
        $zip = new \ZipArchive();
        if ($tmp === false || $zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Excel dosyası oluşturulamadı.');
        }
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wb = '';
        $rels = '';
        foreach ($sheets as $i => [$name, $xml]) {
            $n = $i + 1;
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wb .= '<sheet name="' . self::x(mb_substr($name, 0, 31)) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . $n . '.xml', $xml);
        }
        $n = count($sheets) + 1;
        $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $ct .= '</Types>';
        $zip->addFromString('[Content_Types].xml', $ct);
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wb . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        $zip->addFromString('xl/styles.xml', self::stylesXml($font));
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }
}
