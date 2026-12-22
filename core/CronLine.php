<?php
/**
 * Zamanlanmış görev (cron) kurulum bilgisi — v99.
 *
 * cPanel › Cron Jobs formunda zaman ile komut AYRI kutulardır: «Common Settings» listesi (ya da
 * Minute / Hour / Day / Month / Weekday kutuları) ve yalnız komutun yazıldığı «Command» kutusu.
 * Eskiden ekranlar «* * * * * php …» tek satırını gösteriyordu; olduğu gibi Command kutusuna
 * yapıştırılınca yıldızlar komutun parçası sayılıp görev çalışmıyordu. Bu sınıf zamanı ve
 * komutu ayrı verir (saf; veritabanı ya da oturum kullanmaz).
 *
 * Ekranda gösterim: app/panel/views/partials/_cron_box.php (PHP) ve ders-programi.js (JS),
 * kopyalama: panel.js `[data-cron-copy]`.
 */

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

final class CronLine
{
    /** Desteklenen sıklıklar: cPanel'in «Common Settings» adı + alanlar. */
    public const EVERY = [
        'minute' => [
            'label'  => 'Her dakika',
            'preset' => 'Once Per Minute (* * * * *)',
            'fields' => ['minute' => '*', 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*'],
        ],
        'hour' => [
            'label'  => 'Saatte bir',
            'preset' => 'Once Per Hour (0 * * * *)',
            'fields' => ['minute' => '0', 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*'],
        ],
    ];

    /** cPanel formundaki kutu adları (sırasıyla) ve Türkçe karşılıkları. */
    public const FIELD_LABELS = [
        'minute'  => ['Minute', 'Dakika'],
        'hour'    => ['Hour', 'Saat'],
        'day'     => ['Day', 'Gün'],
        'month'   => ['Month', 'Ay'],
        'weekday' => ['Weekday', 'Haftanın günü'],
    ];

    /** scripts/ altındaki betiğin bu kurulumdaki gerçek yolu (bulunamazsa beklenen yol). */
    public static function scriptPath(string $script): string
    {
        $script = basename($script);
        $path = APP_ROOT . '/scripts/' . $script;
        $real = realpath($path);
        return $real ?: $path;
    }

    /** Yalnız Command kutusuna yazılacak metin (zaman yıldızları YOK). */
    public static function command(string $script): string
    {
        return 'php ' . self::scriptPath($script) . ' >/dev/null 2>&1';
    }

    /**
     * Kurulum bilgisi.
     * @return array{every:string,label:string,preset:string,fields:array<string,string>,
     *               field_labels:array<string,array{0:string,1:string}>,schedule:string,command:string,line:string}
     */
    public static function build(string $script, string $every): array
    {
        $def = self::EVERY[$every] ?? null;
        if ($def === null) {
            throw new InvalidArgumentException('Bilinmeyen cron sıklığı: ' . $every);
        }
        $schedule = implode(' ', $def['fields']);
        $command = self::command($script);
        return [
            'every'        => $every,
            'label'        => $def['label'],
            'preset'       => $def['preset'],
            'fields'       => $def['fields'],
            'field_labels' => self::FIELD_LABELS,
            'schedule'     => $schedule,
            'command'      => $command,
            'line'         => $schedule . ' ' . $command,
        ];
    }
}
