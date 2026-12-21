<?php
/**
 * Koyu Tema Renk Denetimi (v45)
 *
 * Kullanım: php scripts/theme_check.php [--hepsi]
 *
 * Panelde (görünümler, panel CSS'i, panel betikleri) koyu temayı bozacak
 * SABİT renkleri yakalar:
 *   - açık zemin / kenarlık  (background, border, outline: açık renk)
 *     → koyu temada beyaz/açık kart kalır;
 *   - koyu yazı              (color, fill, stroke: koyu renk)
 *     → koyu zeminde okunmaz.
 * Bunların yerine token kullanın: var(--card-bg), var(--surface-2),
 * var(--surface-3), var(--border), var(--text-primary), var(--text-secondary),
 * var(--text-muted), var(--t-blue-bg|fg|bd) … (panel.css :root + theme.css).
 *
 * Bilerek sabit kalması gereken renk (logo zemini, sarı rozet üstünde koyu yazı)
 * aynı bildirimin sonuna yorum eklenerek işaretlenir:  background:#fff /*sabit*\/
 *
 * Bir bölgenin tamamı (ör. JS ile açılan yazdırma penceresinin HTML'i)
 * «tema-sabit-basla» … «tema-sabit-bitir» yorumları arasına alınabilir.
 *
 * Kapsam dışı: yalnız yazdırılan / kendi HTML'i olan ve temayı yüklemeyen
 * sayfalar (THEMELESS listesi), CSS'te @media print blokları ve --token
 * tanımları. Halka açık web sitesi (app/views) panel değildir.
 */

declare(strict_types=1);

final class ThemeLint
{
    /** Temayı yüklemeyen (her zaman açık) ya da yalnız yazdırılan dosyalar. */
    public const THEMELESS = [
        'app/panel/views/auth/login.php',
        'app/panel/views/auth/pin.php',
        'app/panel/views/auth/register.php',
        'app/panel/views/errors/403.php',
        'app/panel/views/errors/404.php',
        'app/panel/views/finance/cash_closing_print.php',
        'app/panel/views/finance/cash_monthly_print.php',
        'app/panel/views/finance/receipt_print.php',
        'app/panel/views/finance/receipt_v2.php',
        'app/panel/views/finance/statement.php',
        'app/panel/views/bursluluk/room_print.php',
        'app/panel/views/print/',
        'assets/panel/js/bursluluk-print.js',
    ];

    /** Zemin sayılan özellikler (açık renk = sorun). */
    private const BG_PROPS = ['background', 'background-color', 'background-image',
        'border', 'border-color', 'border-top', 'border-bottom', 'border-left', 'border-right',
        'border-top-color', 'border-bottom-color', 'border-left-color', 'border-right-color',
        'outline', 'outline-color', 'border-block', 'border-inline', 'border-inline-start', 'border-inline-end'];

    /** Yazı sayılan özellikler (koyu renk = sorun). */
    private const FG_PROPS = ['color', 'fill', 'stroke', '-webkit-text-fill-color', 'caret-color'];

    private const NAMED = [
        'white' => [255, 255, 255], 'black' => [0, 0, 0], 'whitesmoke' => [245, 245, 245],
        'lightgray' => [211, 211, 211], 'lightgrey' => [211, 211, 211], 'gainsboro' => [220, 220, 220],
        'ivory' => [255, 255, 240], 'snow' => [255, 250, 250], 'navy' => [0, 0, 128],
        'darkblue' => [0, 0, 139], 'darkred' => [139, 0, 0], 'darkgreen' => [0, 100, 0],
        'aliceblue' => [240, 248, 255], 'lightyellow' => [255, 255, 224], 'beige' => [245, 245, 220],
    ];

    /** Koyu kart zemini (#121c31) — yazı karşıtlığı buna göre ölçülür. */
    private const DARK_CARD_L = 0.0125;

    public static function files(string $root): array
    {
        $out = [];
        $add = function (string $dir, string $ext) use ($root, &$out): void {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (!$f->isFile() || $f->getExtension() !== $ext) continue;
                $rel = substr($f->getPathname(), strlen($root) + 1);
                $out[] = str_replace('\\', '/', $rel);
            }
        };
        $add('app/panel/views', 'php');
        $add('assets/panel/css', 'css');
        $add('assets/panel/js', 'js');
        sort($out);
        return array_values(array_filter($out, fn ($f) => !self::themeless($f)));
    }

    public static function themeless(string $rel): bool
    {
        foreach (self::THEMELESS as $t) {
            if ($rel === $t || (str_ends_with($t, '/') && str_starts_with($rel, $t))) return true;
        }
        return false;
    }

    /** @return list<array{line:int, prop:string, value:string, why:string}> */
    public static function scan(string $text, bool $isCss = false): array
    {
        if ($isCss) $text = self::blankPrintBlocks($text);
        // tema-sabit-basla … tema-sabit-bitir arası (ör. ayrı yazdırma penceresi) denetlenmez
        $text = preg_replace_callback('/tema-sabit-basla.*?tema-sabit-bitir/s', fn ($m) => preg_replace('/[^\n]/', ' ', $m[0]), $text) ?? $text;
        $issues = [];
        $props  = array_merge(self::BG_PROPS, self::FG_PROPS);
        $re = '/(?<![\w-])(' . implode('|', array_map(fn ($p) => preg_quote($p, '/'), $props)) . ')\s*:\s*([^;"\'{}<>\n]+)/i';
        if (preg_match_all($re, $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($m as $hit) {
                $prop  = strtolower($hit[1][0]);
                $value = $hit[2][0];
                // [style*="background:#fff"] gibi öznitelik seçicileri bildirim değildir
                if (preg_match('/[*^$|~]=\s*["\']$/', substr($text, max(0, $hit[0][1] - 4), min(4, $hit[0][1])))) continue;
                $end   = $hit[2][1] + strlen($value);
                if (preg_match('~/\*\s*sabit\s*\*/~i', $value) || self::markedConst($text, $end)) continue;
                $value = preg_replace('~/\*.*?\*/~s', '', $value) ?? $value;
                $why = self::judge($prop, $value);
                if ($why !== null) {
                    $issues[] = ['line' => substr_count($text, "\n", 0, $hit[0][1]) + 1, 'prop' => $prop, 'value' => trim($value), 'why' => $why];
                }
            }
        }
        // JS: el.style.background = '#fff'
        if (preg_match_all('/\.style\.(background(?:Color)?|color|borderColor)\s*=\s*[\'"]([^\'"]+)/', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($m as $hit) {
                $prop = $hit[1][0] === 'color' ? 'color' : 'background';
                $why  = self::judge($prop, $hit[2][0]);
                if ($why !== null && !self::markedConst($text, $hit[2][1] + strlen($hit[2][0]) + 1)) {
                    $issues[] = ['line' => substr_count($text, "\n", 0, $hit[0][1]) + 1, 'prop' => $prop, 'value' => $hit[2][0], 'why' => $why];
                }
            }
        }
        // PHP/JS ifadesi içindeki tırnaklı renk: '#fef3c7', ok ? '#dcfce7' : …
        // Hangi özelliğe gittiği bilinmez; çok açık ya da çok koyu her değer token olmalı.
        if (!$isCss && preg_match_all('/(?<![\w=])([\'"`])(#[0-9a-fA-F]{3,8})\1/', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($m as $hit) {
                $pos  = $hit[0][1];
                $line = self::lineAt($text, $pos);
                if (preg_match('~(/\*|<!--|//)\s*sabit~i', $line)) continue;
                foreach (self::colors($hit[2][0]) as [$rgb, $alpha]) {
                    $l = self::luminance($rgb);
                    if ($alpha < 0.5 || ($l <= 0.5 && $l >= 0.1375)) continue;
                    $issues[] = ['line' => substr_count($text, "\n", 0, $pos) + 1, 'prop' => 'tırnaklı renk',
                        'value' => $hit[2][0], 'why' => $l > 0.5
                            ? 'açık renk ifade içinde — zemin/kenarlıksa koyu temada beyaz kalır'
                            : 'koyu renk ifade içinde — yazıysa koyu zeminde okunmaz'];
                }
            }
        }
        return $issues;
    }

    private static function lineAt(string $text, int $pos): string
    {
        $start = strrpos(substr($text, 0, $pos), "\n");
        $start = $start === false ? 0 : $start + 1;
        $end = strpos($text, "\n", $pos);
        return substr($text, $start, ($end === false ? strlen($text) : $end) - $start);
    }

    /**
     * Tanımsız token: var(--x) kullanılıp hiçbir yerde --x: tanımlanmamışsa
     * tarayıcı yedeğe (çoğu zaman açık renk) düşer ya da rengi siler.
     * @return list<array{file:string, line:int, token:string}>
     */
    public static function undefinedTokens(string $root): array
    {
        $files = self::files($root);
        foreach (self::THEMELESS as $t) if (!str_ends_with($t, '/') && is_file($root . '/' . $t)) $files[] = $t;
        $defined = [];
        $texts = [];
        foreach ($files as $rel) {
            $texts[$rel] = (string) file_get_contents($root . '/' . $rel);
            if (preg_match_all('/(?<![\w-])(--[a-zA-Z0-9_-]+)\s*:/', $texts[$rel], $m)) {
                foreach ($m[1] as $d) $defined[$d] = true;
            }
            // JS: el.style.setProperty('--x', …)
            if (preg_match_all('/setProperty\(\s*[\'"](--[a-zA-Z0-9_-]+)/', $texts[$rel], $m)) {
                foreach ($m[1] as $d) $defined[$d] = true;
            }
        }
        $out = [];
        foreach ($texts as $rel => $text) {
            if (self::themeless($rel)) continue;
            if (!preg_match_all('/var\(\s*(--[a-zA-Z0-9_-]+)\s*(,)?/', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) continue;
            foreach ($m as $hit) {
                $tok = $hit[1][0];
                if (isset($defined[$tok])) continue;
                // Yedekli kullanım da sayılır: tanım her zaman olmalı.
                $out[] = ['file' => $rel, 'line' => substr_count($text, "\n", 0, $hit[0][1]) + 1, 'token' => $tok];
            }
        }
        return $out;
    }

    /** Bildirimin hemen ardında /*sabit*\/ işareti var mı? */
    private static function markedConst(string $text, int $end): bool
    {
        $tail = substr($text, $end, 40);
        return (bool) preg_match('~^\s*(?:!important\s*)?/\*\s*sabit\s*\*/~i', $tail);
    }

    /** @media print { … } bloklarını boşlukla değiştirir (satır sayısı korunur). */
    private static function blankPrintBlocks(string $css): string
    {
        $offset = 0;
        while (preg_match('/@media\s+print\b[^{]*\{/i', $css, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $i = $start + strlen($m[0][0]);
            $depth = 1;
            $len = strlen($css);
            while ($i < $len && $depth > 0) {
                if ($css[$i] === '{') $depth++;
                elseif ($css[$i] === '}') $depth--;
                $i++;
            }
            $block = substr($css, $start, $i - $start);
            $css = substr($css, 0, $start) . preg_replace('/[^\n]/', ' ', $block) . substr($css, $i);
            $offset = $i;
        }
        return $css;
    }

    public static function judge(string $prop, string $value): ?string
    {
        $isBg = in_array($prop, self::BG_PROPS, true);
        foreach (self::colors($value) as [$rgb, $alpha]) {
            $l = self::luminance($rgb);
            if ($isBg) {
                $limit = str_starts_with($prop, 'border') || str_starts_with($prop, 'outline') ? 0.55 : 0.5;
                if ($alpha >= 0.5 && $l > $limit) return 'açık zemin/kenarlık — koyu temada beyaz kalır';
            } else {
                $contrast = (max($l, self::DARK_CARD_L) + 0.05) / (min($l, self::DARK_CARD_L) + 0.05);
                if ($alpha >= 0.5 && $l < 0.1375) return sprintf('koyu yazı — koyu zeminde okunmaz (karşıtlık %.1f)', $contrast);
            }
        }
        return null;
    }

    /** @return list<array{0: array{int,int,int}, 1: float}> */
    public static function colors(string $value): array
    {
        $out = [];
        $v = strtolower($value);
        $v = preg_replace('/var\([^()]*\)/', ' ', $v) ?? $v;   // var(--x, #fff) yedeği tema ile ilgili değil
        $v = preg_replace('/url\([^)]*\)/', ' ', $v) ?? $v;
        if (preg_match_all('/#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{4}|[0-9a-f]{3})\b/', $v, $m)) {
            foreach ($m[1] as $h) {
                if (strlen($h) <= 4) {
                    $a = strlen($h) === 4 ? hexdec($h[3] . $h[3]) / 255 : 1.0;
                    $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
                } else {
                    $a = strlen($h) === 8 ? hexdec(substr($h, 6, 2)) / 255 : 1.0;
                }
                $out[] = [[hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))], $a];
            }
        }
        if (preg_match_all('/rgba?\(\s*(\d+)\s*[, ]\s*(\d+)\s*[, ]\s*(\d+)\s*(?:[,\/]\s*([\d.]+%?))?\s*\)/', $v, $m, PREG_SET_ORDER)) {
            foreach ($m as $c) {
                $a = isset($c[4]) && $c[4] !== '' ? (str_ends_with($c[4], '%') ? (float) $c[4] / 100 : (float) $c[4]) : 1.0;
                $out[] = [[(int) $c[1], (int) $c[2], (int) $c[3]], $a];
            }
        }
        if (preg_match_all('/(?<![\w#-])(' . implode('|', array_keys(self::NAMED)) . ')(?![\w-])/', $v, $m)) {
            foreach ($m[1] as $n) $out[] = [self::NAMED[$n], 1.0];
        }
        return $out;
    }

    public static function luminance(array $rgb): float
    {
        $f = function (int $c): float {
            $s = $c / 255;
            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $f($rgb[0]) + 0.7152 * $f($rgb[1]) + 0.0722 * $f($rgb[2]);
    }

    /** @return array<string, list<array>> dosya => sorunlar */
    public static function run(string $root): array
    {
        $all = [];
        foreach (self::files($root) as $rel) {
            $text = (string) file_get_contents($root . '/' . $rel);
            $issues = self::scan($text, str_ends_with($rel, '.css'));
            if ($issues) $all[$rel] = $issues;
        }
        return $all;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $root = dirname(__DIR__);
    $all = ThemeLint::run($root);
    $count = 0;
    foreach ($all as $file => $issues) {
        foreach ($issues as $i) {
            $count++;
            echo "{$file}:{$i['line']}  {$i['prop']}: {$i['value']}  — {$i['why']}\n";
        }
    }
    foreach (ThemeLint::undefinedTokens($root) as $u) {
        $count++;
        echo "{$u['file']}:{$u['line']}  var({$u['token']})  — tanımsız token (panel.css :root / theme.css'e ekleyin)\n";
    }
    if ($count === 0) {
        echo "Koyu tema denetimi: sabit açık zemin / koyu yazı yok.\n";
        exit(0);
    }
    fwrite(STDERR, "\n{$count} sabit renk koyu temayı bozabilir. Token kullanın (var(--card-bg), var(--text-primary) …) ya da bilerek sabitse /*sabit*/ ekleyin.\n");
    exit(1);
}
