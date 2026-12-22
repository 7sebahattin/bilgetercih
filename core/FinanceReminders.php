<?php
/**
 * FinanceReminders — Finans v2, Aşama 5d: velilere otomatik SMS ödeme hatırlatması
 *
 * - Kurallar (finance_reminder_rules) koda gömülü değildir: tetik (vadeden X gün önce / vade günü / vadeden X gün sonra),
 *   gün sayısı ve SMS metni Finans Ayarları → SMS Hatırlatma ekranından yönetilir. Örnek kurallar KAPALI gelir.
 * - Genel ayarlar (finance_reminder_settings, anahtar-değer): otomatik gönderim (varsayılan KAPALI), gönderim saati,
 *   veli başına günde en çok SMS, hafta sonu, çok çocuklu veliye tek mesaj, alıcılar, {kurum} adı.
 * - Çalışma: günde bir. Hosting cron'u saatte bir scripts/finance_reminders_cron.php'yi çalıştırır; betik gönderim saati
 *   gelmeden ya da o gün zaten çalışmışsa hiçbir şey yapmaz. Cron çalışmazsa yedek yol: gönderim saatinden 1 saat sonra
 *   finans personelinin ilk panel ziyaretinde arka planda bir kez çalışır (layout → /panel/hatirlatma/yedek).
 * - Aynı taksit için aynı kural ikinci kez SMS göndermez (finance_reminder_log, UNIQUE rule_id + installment_id).
 *   Hata alan gönderim pencere içinde en çok 3 kez denenir. Günlük sınıra takılan mesaj kayda yazılmaz, ertesi gün dener.
 * - Gönderim SmsService (ilksms) ile yapılır; genel SMS servisi kapalıysa ya da API bilgisi yoksa hiçbir şey gönderilmez.
 * - Şema yalnızca Migrasyon Merkezi'ndeki «Finans v2» kartıyla kurulur (FinanceV2::apply → applySchema). Kart yeniden
 *   çalıştırılana kadar ready() false döner; ayar ekranı kurulum notu gösterir, cron ve yedek yol hiçbir şey yapmaz.
 * - Mesaj metinleri BÜYÜK HARF kuralından muaftır (TrUpper::SKIP_PATHS '/panel/finans/sms').
 */
require_once __DIR__ . '/Phone.php';

class FinanceReminders
{
    public const TABLES = ['finance_reminder_settings', 'finance_reminder_rules', 'finance_reminder_log'];

    /** Tetik türleri */
    public const TRIGGERS = [
        'once'  => 'Vadeden önce',
        'gun'   => 'Vade günü',
        'sonra' => 'Vadeden sonra',
    ];

    /** Şablon değişkenleri → açıklama */
    public const VARIABLES = [
        '{veli}'        => 'Veli adı soyadı',
        '{ogrenci}'     => 'Öğrenci adı soyadı (çok çocukta virgülle)',
        '{taksit}'      => 'Satır adı (Peşinat, 3. Taksit)',
        '{tutar}'       => 'Bu satırın kalan tutarı',
        '{vade}'        => 'Vade tarihi (gg.aa.yyyy)',
        '{gecikme_gun}' => 'Gecikme gün sayısı',
        '{kalan_borc}'  => 'Öğrencinin toplam kalan borcu',
        '{kurum}'       => 'Kurum adı (ayarlardan)',
    ];

    /** Varsayılan genel ayarlar (otomatik gönderim KAPALI) */
    public const DEFAULTS = [
        'auto_enabled'  => '0',
        'send_hour'     => '10',
        'max_per_day'   => '1',
        'weekend'       => '0',
        'merge'         => '1',
        'recipients'    => 'birincil',
        'kurum_adi'     => 'BİLGE TERCİH',
        'manual_text'   => 'Sayın {veli}, {ogrenci} için kalan ödemeniz {kalan_borc} tutarındadır. Bilgilerinize sunarız. {kurum}',
    ];

    /** Örnek kurallar: ilk kurulumda KAPALI eklenir (sonradan silinirse tekrar eklenmez) */
    public const SAMPLE_RULES = [
        ['VADEDEN 3 GÜN ÖNCE', 'once', 3, 'Sayın {veli}, {ogrenci} için {vade} vadeli {tutar} tutarındaki ödemeyi hatırlatırız. {kurum}'],
        ['VADE GÜNÜ', 'gun', 0, 'Sayın {veli}, {ogrenci} için {tutar} tutarındaki ödemenin son günü bugündür ({vade}). {kurum}'],
        ['VADEDEN 3 GÜN SONRA', 'sonra', 3, 'Sayın {veli}, {ogrenci} için {vade} vadeli {tutar} tutarındaki ödeme {gecikme_gun} gündür gecikmededir. Toplam kalan: {kalan_borc}. Ödeme yaptıysanız bu mesajı dikkate almayınız. {kurum}'],
    ];

    /** Kaçan günü telafi penceresi (gün): cron bir gün çalışmazsa ertesi gün gönderilebilir */
    public const CATCHUP_DAYS = 2;

    /** Hata alan gönderim en çok kaç kez denenir */
    public const MAX_ATTEMPTS = 3;

    /** Yedek yol: gönderim saatinden bu kadar dakika sonra panel ziyareti çalıştırır (önce cron'a fırsat) */
    public const FALLBACK_GRACE_MIN = 60;

    /** Cron bu kadar saattir görünmüyorsa ekranda uyarı */
    public const CRON_STALE_HOURS = 26;

    /** Tek API çağrısında en çok mesaj */
    public const CHUNK = 250;

    /** Şablon üst sınırı (karakter) */
    public const MAX_TEMPLATE = 600;

    /** Kilit adı (cron ve yedek yol aynı anda çalışmasın) */
    private const LOCK = 'bilgetercih_fin_reminders';

    private static ?bool $ready = null;
    private static ?array $settings = null;

    // ----------------------------------------------------------------
    // ŞEMA
    // ----------------------------------------------------------------

    /** Eksik 5d şema parçaları (boşsa hazır). */
    public static function missing(\PDO $db): array
    {
        $missing = [];
        foreach (self::TABLES as $t) {
            if (!SchemaCache::tableExists($db, $t)) {
                $missing[] = $t . ' tablosu';
            }
        }
        try {
            $q = $db->query("SELECT COUNT(*) FROM permissions WHERE module = 'finance' AND action = 'sms'");
            if ($q && (int) $q->fetchColumn() === 0) {
                $missing[] = 'finance_sms yetkisi';
            }
        } catch (\Throwable $e) {
            // yetki tablosu okunamazsa yetki eksik sayılmaz
        }
        return $missing;
    }

    /** 5a hazır ve 5d şeması tamam mı? (istek içi önbellekli) */
    public static function ready(\PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = FinanceV2::ready($db) && self::missing($db) === [];
            } catch (\Throwable $e) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    public static function resetCache(): void
    {
        self::$ready    = null;
        self::$settings = null;
    }

    /**
     * 5d şemasını kurar (idempotent, veri silmez). FinanceV2::apply() içinden çağrılır.
     * @return string[] yapılanlar
     */
    public static function applySchema(\PDO $db): array
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS finance_reminder_settings (
                setting_key   VARCHAR(60) NOT NULL PRIMARY KEY,
                setting_value TEXT NULL,
                updated_by    INT UNSIGNED NULL DEFAULT NULL,
                updated_at    DATETIME NULL DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $db->exec("
            CREATE TABLE IF NOT EXISTS finance_reminder_rules (
                id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name         VARCHAR(60)  NOT NULL,
                trigger_type VARCHAR(10)  NOT NULL DEFAULT 'once',
                days         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                template     TEXT NOT NULL,
                is_active    TINYINT(1) NOT NULL DEFAULT 0,
                sort_order   INT NOT NULL DEFAULT 0,
                created_by   INT UNSIGNED NULL DEFAULT NULL,
                created_at   DATETIME NULL DEFAULT NULL,
                updated_at   DATETIME NULL DEFAULT NULL,
                KEY idx_frr_active (is_active, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $db->exec("
            CREATE TABLE IF NOT EXISTS finance_reminder_log (
                id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                rule_id        INT UNSIGNED NOT NULL,
                installment_id INT UNSIGNED NOT NULL,
                contract_id    INT UNSIGNED NULL DEFAULT NULL,
                student_id     INT UNSIGNED NULL DEFAULT NULL,
                phone          VARCHAR(20)  NULL DEFAULT NULL,
                message        VARCHAR(700) NULL DEFAULT NULL,
                status         VARCHAR(12)  NOT NULL DEFAULT 'gonderildi',
                reason         VARCHAR(120) NULL DEFAULT NULL,
                attempts       TINYINT UNSIGNED NOT NULL DEFAULT 1,
                source         VARCHAR(10)  NOT NULL DEFAULT 'cron',
                run_date       DATE NOT NULL,
                created_at     DATETIME NOT NULL,
                updated_at     DATETIME NULL DEFAULT NULL,
                UNIQUE KEY uq_frl_rule_inst (rule_id, installment_id),
                KEY idx_frl_run (run_date, status),
                KEY idx_frl_student (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions = ['finance_reminder_settings, finance_reminder_rules, finance_reminder_log'];

        // Örnek kurallar: yalnız bir kez (kurallar sonradan silinirse geri gelmez), KAPALI
        $seeded = $db->query("SELECT setting_value FROM finance_reminder_settings WHERE setting_key = 'rules_seeded'")->fetchColumn();
        if ($seeded === false) {
            $count = (int) $db->query("SELECT COUNT(*) FROM finance_reminder_rules")->fetchColumn();
            if ($count === 0) {
                $ins = $db->prepare("INSERT INTO finance_reminder_rules (name, trigger_type, days, template, is_active, sort_order, created_at) VALUES (?, ?, ?, ?, 0, ?, ?)");
                $order = 0;
                foreach (self::SAMPLE_RULES as [$name, $trigger, $days, $tpl]) {
                    $ins->execute([$name, $trigger, $days, $tpl, ++$order * 10, date('Y-m-d H:i:s')]);
                }
                $actions[] = count(self::SAMPLE_RULES) . ' örnek hatırlatma kuralı (kapalı)';
            }
            $db->prepare("INSERT IGNORE INTO finance_reminder_settings (setting_key, setting_value, updated_at) VALUES ('rules_seeded', '1', ?)")
               ->execute([date('Y-m-d H:i:s')]);
        }

        // Elle SMS yetkisi (yalnız ilk oluşturulduğunda önerilen rollere dağıtılır)
        try {
            $find = $db->prepare("SELECT id FROM permissions WHERE module = 'finance' AND action = 'sms' LIMIT 1");
            $find->execute();
            if (!$find->fetchColumn()) {
                $db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES ('finance', 'sms', ?)")
                   ->execute(['Finans — Veliye SMS gönder (elle / toplu)']);
                $find->execute();
                $pid = (int) ($find->fetchColumn() ?: 0);
                if ($pid > 0) {
                    $grant = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT id, ? FROM roles WHERE name IN ('yonetici', 'muhasebe')");
                    $grant->execute([$pid]);
                }
                $actions[] = 'finance_sms yetkisi';
            }
        } catch (\Throwable $e) {
            // Yetki tablosu farklıysa elle SMS yalnız Süper Admin'e açık kalır
        }

        SchemaCache::forget();
        self::resetCache();
        return $actions;
    }

    // ----------------------------------------------------------------
    // AYARLAR
    // ----------------------------------------------------------------

    /** @return array<string,string> varsayılanlarla birleşmiş ayarlar */
    public static function settings(\PDO $db): array
    {
        if (self::$settings === null) {
            $s = self::DEFAULTS;
            try {
                foreach ($db->query("SELECT setting_key, setting_value FROM finance_reminder_settings")->fetchAll(\PDO::FETCH_KEY_PAIR) as $k => $v) {
                    $s[(string) $k] = (string) $v;
                }
            } catch (\Throwable $e) {
                // tablo yok → varsayılanlar
            }
            self::$settings = $s;
        }
        return self::$settings;
    }

    /** @param array<string,string|int|null> $pairs */
    public static function saveSettings(\PDO $db, array $pairs, ?int $userId): void
    {
        $st = $db->prepare("
            INSERT INTO finance_reminder_settings (setting_key, setting_value, updated_by, updated_at) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)
        ");
        $now = date('Y-m-d H:i:s');
        foreach ($pairs as $k => $v) {
            $st->execute([(string) $k, $v === null ? null : (string) $v, $userId, $now]);
        }
        self::$settings = null;
    }

    /**
     * Genel ayar formunu doğrular. @return array{0:array<string,string>,1:?string} [değerler, hata]
     * @param array<string,mixed> $in
     */
    public static function validateSettings(array $in): array
    {
        $hour = (int) ($in['send_hour'] ?? 10);
        $max  = (int) ($in['max_per_day'] ?? 1);
        $rec  = (string) ($in['recipients'] ?? 'birincil');
        $kurum = trim((string) ($in['kurum_adi'] ?? ''));
        $manual = trim(str_replace("\r", '', (string) ($in['manual_text'] ?? '')));
        if ($hour < 7 || $hour > 21) {
            return [[], 'Gönderim saati 07:00 ile 21:00 arasında olmalı.'];
        }
        if ($max < 1 || $max > 5) {
            return [[], 'Veli başına günlük sınır 1 ile 5 arasında olmalı.'];
        }
        if (!in_array($rec, ['birincil', 'tum'], true)) {
            return [[], 'Alıcı seçimi geçersiz.'];
        }
        if (mb_strlen($kurum) > 60) {
            return [[], 'Kurum adı en çok 60 karakter olabilir.'];
        }
        if ($manual !== '' && mb_strlen($manual) > self::MAX_TEMPLATE) {
            return [[], 'Elle SMS metni en çok ' . self::MAX_TEMPLATE . ' karakter olabilir.'];
        }
        return [[
            'auto_enabled' => !empty($in['auto_enabled']) ? '1' : '0',
            'send_hour'    => (string) $hour,
            'max_per_day'  => (string) $max,
            'weekend'      => !empty($in['weekend']) ? '1' : '0',
            'merge'        => !empty($in['merge']) ? '1' : '0',
            'recipients'   => $rec,
            'kurum_adi'    => $kurum,
            'manual_text'  => $manual !== '' ? $manual : self::DEFAULTS['manual_text'],
        ], null];
    }

    /**
     * Kural formunu doğrular. @return array{0:array,1:?string}
     * @param array<string,mixed> $in
     */
    public static function validateRule(array $in): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        $trig = (string) ($in['trigger_type'] ?? '');
        $days = (int) ($in['days'] ?? 0);
        $tpl  = trim(str_replace("\r", '', (string) ($in['template'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            return [[], 'Kural adı 2–60 karakter olmalı.'];
        }
        if (!isset(self::TRIGGERS[$trig])) {
            return [[], 'Tetik türü geçersiz.'];
        }
        if ($trig === 'gun') {
            $days = 0;
        } elseif ($days < 1 || $days > 90) {
            return [[], 'Gün sayısı 1 ile 90 arasında olmalı.'];
        }
        if (mb_strlen($tpl) < 10 || mb_strlen($tpl) > self::MAX_TEMPLATE) {
            return [[], 'SMS metni 10–' . self::MAX_TEMPLATE . ' karakter olmalı.'];
        }
        return [['name' => $name, 'trigger_type' => $trig, 'days' => $days, 'template' => $tpl], null];
    }

    /** @return array<int,array<string,mixed>> */
    public static function rules(\PDO $db, bool $activeOnly = false): array
    {
        return $db->query("SELECT * FROM finance_reminder_rules" . ($activeOnly ? ' WHERE is_active = 1' : '') . " ORDER BY sort_order, id")
                  ->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function ruleSummary(array $rule): string
    {
        $d = (int) $rule['days'];
        return match ((string) $rule['trigger_type']) {
            'once'  => "Vadeden {$d} gün önce",
            'sonra' => "Vadeden {$d} gün sonra",
            default => 'Vade günü',
        };
    }

    // ----------------------------------------------------------------
    // SAF YARDIMCILAR (test edilebilir)
    // ----------------------------------------------------------------

    /** Türk cep numarası → 05XXXXXXXXX (geçersizse ''). SmsService ile aynı kural. */
    public static function normalizePhone(string $phone): string
    {
        return Phone::local($phone);
    }

    /** SMS için tutar: «1.250 TL» (₺ işareti SMS'te bozulabileceği için TL) */
    public static function smsMoney(float $v): string
    {
        return number_format(round($v), 0, ',', '.') . ' TL';
    }

    /** Şablonu doldurur; bilinmeyen değişken olduğu gibi kalır. */
    public static function render(string $template, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }
        $out = strtr($template, $map);
        return trim((string) preg_replace('/[ \t]{2,}/', ' ', $out));
    }

    /**
     * Tahmini SMS adedi: Türkçe karakter varsa tek SMS 155, uzun mesaj parça başı 149; yoksa 160 / 153.
     * @return array{chars:int,parts:int,turkish:bool}
     */
    public static function smsParts(string $text): array
    {
        $n  = mb_strlen($text);
        $tr = (bool) preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $text);
        $single = $tr ? 155 : 160;
        $multi  = $tr ? 149 : 153;
        $parts  = $n === 0 ? 0 : ($n <= $single ? 1 : (int) ceil($n / $multi));
        return ['chars' => $n, 'parts' => $parts, 'turkish' => $tr];
    }

    /** Kuralın bir vade için hedef günü */
    public static function targetDate(string $trigger, int $days, string $due): string
    {
        $t = strtotime($due . ' 12:00:00');
        return match ($trigger) {
            'once'  => date('Y-m-d', strtotime("-{$days} days", $t)),
            'sonra' => date('Y-m-d', strtotime("+{$days} days", $t)),
            default => date('Y-m-d', $t),
        };
    }

    /**
     * Kural bugün bu vade için gönderilmeli mi? Hedef gün ile CATCHUP_DAYS gün sonrası arası.
     * «Önce» kuralı vade gününe ulaşınca, «vade günü» kuralı ertesi gün geçerliliğini yitirir.
     */
    public static function ruleMatches(string $trigger, int $days, string $due, string $today): bool
    {
        $target = self::targetDate($trigger, $days, $due);
        if ($today < $target) {
            return false;
        }
        $last = date('Y-m-d', strtotime('+' . self::CATCHUP_DAYS . ' days', strtotime($target . ' 12:00:00')));
        if ($today > $last) {
            return false;
        }
        return match ($trigger) {
            'once'  => $today < $due,
            'gun'   => $today === $due,
            default => true,
        };
    }

    /** Kural önceliği: aynı satıra aynı gün birden çok kural uyarsa en geç hedefli olan kalır. */
    public static function ruleRank(string $trigger, int $days): int
    {
        return match ($trigger) {
            'once'  => 1000 - $days,
            'gun'   => 2000,
            default => 3000 + $days,
        };
    }

    /** Bu an için otomatik çalışma zamanı geldi mi? (auto, saat, hafta sonu, bugün çalıştı mı) */
    public static function isDue(array $s, \DateTimeInterface $now, int $graceMinutes = 0): bool
    {
        if (($s['auto_enabled'] ?? '0') !== '1') {
            return false;
        }
        if (($s['last_run_date'] ?? '') === $now->format('Y-m-d')) {
            return false;
        }
        $minutes = (int) $now->format('H') * 60 + (int) $now->format('i');
        return $minutes >= (int) ($s['send_hour'] ?? 10) * 60 + $graceMinutes;
    }

    public static function isWeekend(\DateTimeInterface $d): bool
    {
        return (int) $d->format('N') >= 6;
    }

    /**
     * Ödeme hatırlatması alıcı velilerini seçer:
     * - $all=false (varsayılan): yalnız is_primary=1 işaretli veliler (birden fazlaysa hepsi).
     *   Hiç is_primary=1 yoksa (eski veri/test) ilk geçerli telefona düşer.
     * - no_payment_reminder=1 («Veli Ödeme ikazı gönderilmesin») işaretli veliler daima elenir;
     *   öncelikli veli ikazı kapattıysa önceliksiz diğer veliye ASLA taşmaz.
     *
     * @param array<int,array{name?:string,phone?:string,is_primary?:mixed,no_payment_reminder?:mixed}> $guardians
     * @return array{phones:array<string,string>,opted_out:bool}
     */
    public static function pickGuardians(array $guardians, bool $all = false): array
    {
        $primaries = array_values(array_filter($guardians, static fn (array $g): bool => !empty($g['is_primary'])));
        if ($all) {
            $pool   = $guardians;
            $single = false;
        } elseif ($primaries !== []) {
            $pool   = $primaries;
            $single = false;
        } else {
            $pool   = $guardians;
            $single = true;
        }

        $phones   = [];
        $optedOut = false;
        foreach ($pool as $g) {
            if (!empty($g['no_payment_reminder'])) {
                $optedOut = true;
                continue;
            }
            $p = self::normalizePhone((string) ($g['phone'] ?? ''));
            if ($p !== '' && !isset($phones[$p])) {
                $phones[$p] = (string) ($g['name'] ?? '');
                if ($single) {
                    break;
                }
            }
        }
        return ['phones' => $phones, 'opted_out' => $optedOut && $phones === []];
    }

    /**
     * Adayları mesajlara dönüştürür: kural seçimi (satır başına en geç hedefli), alıcı telefonları,
     * aynı numaraya aynı kuralın satırlarını birleştirme ve günlük sınır (en geç hedefli kural önce gider).
     *
     * $candidates: [installment_id, contract_id, student_id, student_name, due_date, remaining, kind, installment_no,
     *               contract_remaining, guardians => [[name, phone, is_primary?, no_payment_reminder?], ...], rules => [rule satırları (uyanlar)]]
     * $sentToday: [telefon => bugün gönderilen mesaj sayısı]
     *
     * @return array{messages:array<int,array{phone:string,message:string,items:array}>,skipped:array<int,array>,deferred:int,superseded:array<int,array>}
     */
    public static function plan(array $candidates, array $s, string $today, array $sentToday = []): array
    {
        $merge = ($s['merge'] ?? '1') === '1';
        $all   = ($s['recipients'] ?? 'birincil') === 'tum';
        $max   = max(1, (int) ($s['max_per_day'] ?? 1));
        $kurum = (string) ($s['kurum_adi'] ?? '');

        $skipped = [];
        $superseded = [];
        $byPhone = [];
        foreach ($candidates as $c) {
            $rules = $c['rules'] ?? [];
            if (!$rules) {
                continue;
            }
            usort($rules, static fn(array $a, array $b): int =>
                self::ruleRank((string) $b['trigger_type'], (int) $b['days']) <=> self::ruleRank((string) $a['trigger_type'], (int) $a['days']));
            $rule = array_shift($rules);
            foreach ($rules as $other) {
                $superseded[] = ['rule_id' => (int) $other['id'], 'item' => $c, 'reason' => 'aynı gün başka kural gönderildi'];
            }
            $picked = self::pickGuardians($c['guardians'] ?? [], $all);
            $phones = $picked['phones'];
            if (!$phones) {
                $skipped[] = [
                    'rule_id' => (int) $rule['id'],
                    'item'    => $c,
                    'reason'  => $picked['opted_out'] ? 'ödeme ikazı kapalı' : 'veli telefonu yok',
                ];
                continue;
            }
            $gecikme = max(0, (int) round((strtotime($today . ' 12:00:00') - strtotime((string) $c['due_date'] . ' 12:00:00')) / 86400));
            foreach ($phones as $phone => $gname) {
                $byPhone[$phone][] = [
                    'rule'    => $rule,
                    'rank'    => self::ruleRank((string) $rule['trigger_type'], (int) $rule['days']),
                    'item'    => $c,
                    'veli'    => $gname,
                    'gecikme' => $gecikme,
                ];
            }
        }

        $messages = [];
        $deferred = 0;
        foreach ($byPhone as $phone => $list) {
            usort($list, static fn(array $a, array $b): int => [$b['rank'], $b['gecikme']] <=> [$a['rank'], $a['gecikme']]);
            // Birleştirme yalnız AYNI kuralın satırları arasında: farklı şablonlar (ör. «gecikti» ile «yaklaşıyor») tek mesajda karışmaz
            if ($merge) {
                $groups = [];
                foreach ($list as $x) {
                    $groups[(int) $x['rule']['id']][] = $x;
                }
                $groups = array_values($groups);
            } else {
                $groups = array_map(static fn(array $x): array => [$x], $list);
            }
            $room = $max - (int) ($sentToday[$phone] ?? 0);
            foreach ($groups as $g) {
                if ($room <= 0) {
                    $deferred += count($g);
                    continue;
                }
                $room--;
                $head = $g[0];
                $names = [];
                $labels = [];
                $contracts = [];
                $tutar = 0.0;
                $vade = (string) $head['item']['due_date'];
                $gecikme = 0;
                foreach ($g as $x) {
                    $it = $x['item'];
                    $names[(string) $it['student_name']] = true;
                    $labels[] = FinanceV2::rowLabel((string) ($it['kind'] ?? 'taksit'), (int) ($it['installment_no'] ?? 0));
                    $contracts[(int) $it['contract_id']] = (float) ($it['contract_remaining'] ?? 0);
                    $tutar += (float) $it['remaining'];
                    if ((string) $it['due_date'] < $vade) {
                        $vade = (string) $it['due_date'];
                    }
                    $gecikme = max($gecikme, (int) $x['gecikme']);
                }
                $text = self::render((string) $head['rule']['template'], [
                    'veli'        => $head['veli'] !== '' ? $head['veli'] : 'Veli',
                    'ogrenci'     => implode(', ', array_keys($names)),
                    'taksit'      => implode(', ', array_unique($labels)),
                    'tutar'       => self::smsMoney($tutar),
                    'vade'        => date('d.m.Y', strtotime($vade)),
                    'gecikme_gun' => $gecikme,
                    'kalan_borc'  => self::smsMoney(array_sum($contracts)),
                    'kurum'       => $kurum,
                ]);
                $messages[] = ['phone' => $phone, 'message' => $text, 'items' => $g];
            }
        }
        return ['messages' => $messages, 'skipped' => $skipped, 'deferred' => $deferred, 'superseded' => $superseded];
    }

    // ----------------------------------------------------------------
    // VERİ
    // ----------------------------------------------------------------

    /** Kesin planlardaki açık satırlar, bugün uyan kurallarla (gönderilmiş/atlanmışlar hariç). */
    public static function candidates(\PDO $db, string $today, ?array $rules = null): array
    {
        $rules = $rules ?? self::rules($db, true);
        if (!$rules) {
            return [];
        }
        $before = 0;
        $after  = 0;
        foreach ($rules as $r) {
            if ($r['trigger_type'] === 'once') {
                $before = max($before, (int) $r['days']);
            } elseif ($r['trigger_type'] === 'sonra') {
                $after = max($after, (int) $r['days']);
            }
        }
        $from = date('Y-m-d', strtotime($today . ' -' . ($after + self::CATCHUP_DAYS) . ' days'));
        $to   = date('Y-m-d', strtotime($today . ' +' . $before . ' days'));

        $del = SchemaCache::columnExists($db, 'contracts', 'deleted_at') ? 'AND c.deleted_at IS NULL' : '';
        $st = $db->prepare("
            SELECT i.id AS installment_id, i.contract_id, i.kind, i.installment_no, i.due_date,
                   GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) AS remaining,
                   c.student_id, CONCAT(u.first_name, ' ', u.last_name) AS student_name
            FROM installments i
            JOIN contracts c ON c.id = i.contract_id
            JOIN users u ON u.id = c.student_id
            WHERE c.plan_status = 'kesin' AND (c.status IS NULL OR c.status <> 'cancelled') {$del}
              AND i.status <> 'cancelled' AND i.amount - COALESCE(i.paid_amount, 0) > 0.004
              AND i.due_date BETWEEN ? AND ?
            ORDER BY i.due_date, i.id
        ");
        $st->execute([$from, $to]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        if (!$rows) {
            return [];
        }

        // Bloklayan kayıtlar: gönderildi, atlandı ya da hata sayısı doldu
        $instIds = array_values(array_unique(array_map(static fn($r) => (int) $r['installment_id'], $rows)));
        $blocked = [];
        foreach (array_chunk($instIds, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $b = $db->prepare("SELECT rule_id, installment_id FROM finance_reminder_log
                               WHERE installment_id IN ({$ph}) AND (status IN ('gonderildi', 'atlandi') OR attempts >= " . self::MAX_ATTEMPTS . ")");
            $b->execute($chunk);
            foreach ($b->fetchAll(\PDO::FETCH_ASSOC) as $x) {
                $blocked[(int) $x['rule_id'] . ':' . (int) $x['installment_id']] = true;
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $match = [];
            foreach ($rules as $rule) {
                if (isset($blocked[(int) $rule['id'] . ':' . (int) $r['installment_id']])) {
                    continue;
                }
                if (self::ruleMatches((string) $rule['trigger_type'], (int) $rule['days'], (string) $r['due_date'], $today)) {
                    $match[] = $rule;
                }
            }
            if ($match) {
                $r['rules'] = $match;
                $out[] = $r;
            }
        }
        if (!$out) {
            return [];
        }

        // Sözleşme kalanı ve veli telefonları
        $cids = array_values(array_unique(array_map(static fn($r) => (int) $r['contract_id'], $out)));
        $sids = array_values(array_unique(array_map(static fn($r) => (int) $r['student_id'], $out)));
        $remain = [];
        foreach (array_chunk($cids, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $q = $db->prepare("SELECT contract_id, SUM(GREATEST(0, amount - COALESCE(paid_amount, 0))) FROM installments
                               WHERE contract_id IN ({$ph}) AND status <> 'cancelled' GROUP BY contract_id");
            $q->execute($chunk);
            foreach ($q->fetchAll(\PDO::FETCH_NUM) as [$cid, $sum]) {
                $remain[(int) $cid] = (float) $sum;
            }
        }
        $guardians = self::guardians($db, $sids);
        foreach ($out as &$r) {
            $r['contract_remaining'] = $remain[(int) $r['contract_id']] ?? (float) $r['remaining'];
            $r['guardians'] = $guardians[(int) $r['student_id']] ?? [];
        }
        unset($r);
        return $out;
    }

    /** @return array<int,array<int,array{name:string,phone:string,is_primary:int,no_payment_reminder:int}>> öğrenci → aktif veliler (birincil önce; no_payment_reminder pickGuardians'ta denetlenir) */
    public static function guardians(\PDO $db, array $studentIds): array
    {
        $out = [];
        if (!$studentIds || !SchemaCache::tableExists($db, 'student_guardian_links')) {
            return $out;
        }
        $hasSkipCol = SchemaCache::columnExists($db, 'student_guardian_links', 'no_payment_reminder');
        $skipColSql = $hasSkipCol ? 'COALESCE(sgl.no_payment_reminder, 0) AS no_payment_reminder' : '0 AS no_payment_reminder';
        foreach (array_chunk(array_values($studentIds), 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $q = $db->prepare("
                SELECT sgl.student_id, CONCAT(u.first_name, ' ', u.last_name) AS name, u.phone,
                       COALESCE(sgl.is_primary, 0) AS is_primary, {$skipColSql}
                FROM student_guardian_links sgl
                JOIN users u ON u.id = sgl.guardian_id
                WHERE sgl.student_id IN ({$ph}) AND u.status = 'active' AND u.phone IS NOT NULL AND u.phone <> ''
                ORDER BY sgl.student_id, sgl.is_primary DESC, sgl.id ASC
            ");
            $q->execute($chunk);
            foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $g) {
                $out[(int) $g['student_id']][] = [
                    'name'                => trim((string) $g['name']),
                    'phone'               => (string) $g['phone'],
                    'is_primary'          => (int) ($g['is_primary'] ?? 0),
                    'no_payment_reminder' => (int) ($g['no_payment_reminder'] ?? 0),
                ];
            }
        }
        return $out;
    }

    /** @return array<string,int> bugün gönderilen farklı mesaj sayısı (telefon başına) */
    public static function sentToday(\PDO $db, string $today): array
    {
        $q = $db->prepare("SELECT phone, COUNT(DISTINCT message) FROM finance_reminder_log WHERE run_date = ? AND status = 'gonderildi' GROUP BY phone");
        $q->execute([$today]);
        $out = [];
        foreach ($q->fetchAll(\PDO::FETCH_NUM) as [$p, $n]) {
            $out[(string) $p] = (int) $n;
        }
        return $out;
    }

    /** Önizleme: o gün gidecek mesajlar (hiçbir şey göndermez, yazmaz). */
    public static function preview(\PDO $db, string $date): array
    {
        $s = self::settings($db);
        $sent = $date === date('Y-m-d') ? self::sentToday($db, $date) : [];
        return self::plan(self::candidates($db, $date), $s, $date, $sent);
    }

    /** Son gönderim kayıtları (ekran için) */
    public static function recentLog(\PDO $db, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        return $db->query("
            SELECT l.*, r.name AS rule_name, CONCAT(u.first_name, ' ', u.last_name) AS student_name
            FROM finance_reminder_log l
            LEFT JOIN finance_reminder_rules r ON r.id = l.rule_id
            LEFT JOIN users u ON u.id = l.student_id
            ORDER BY COALESCE(l.updated_at, l.created_at) DESC, l.id DESC
            LIMIT {$limit}
        ")->fetchAll(\PDO::FETCH_ASSOC);
    }

    // ----------------------------------------------------------------
    // ÇALIŞTIRMA
    // ----------------------------------------------------------------

    /** Cron betiğinin çalıştığını işaretler (ayar ekranındaki «cron görüldü» satırı) */
    public static function heartbeat(\PDO $db): void
    {
        try {
            self::saveSettings($db, ['cron_seen_at' => date('Y-m-d H:i:s')], null);
        } catch (\Throwable $e) {
            // tablo yoksa sessiz
        }
    }

    /**
     * Zamanlanmış çalışma (cron / yedek yol). Saat, hafta sonu ve «bugün çalıştı mı» denetimi burada.
     * @return array{state:string,message:string,result?:array}
     */
    public static function runScheduled(\PDO $db, string $source, ?callable $sender = null, ?\DateTimeImmutable $now = null): array
    {
        if (!self::ready($db)) {
            return ['state' => 'kurulmadi', 'message' => 'Finans v2 kartı yeniden çalıştırılmalı.'];
        }
        $now = $now ?? new \DateTimeImmutable('now');
        $s = self::settings($db);
        if (($s['auto_enabled'] ?? '0') !== '1') {
            return ['state' => 'kapali', 'message' => 'Otomatik gönderim kapalı.'];
        }
        $grace = $source === 'yedek' ? self::FALLBACK_GRACE_MIN : 0;
        if (!self::isDue($s, $now, $grace)) {
            return ['state' => 'bekle', 'message' => 'Gönderim saati gelmedi ya da bugün çalıştı.'];
        }
        return self::run($db, $source, $sender, $now, false);
    }

    /**
     * Bugünün hatırlatmalarını gönderir. Kilit + bugün çalıştı denetimi kilit içinde (cron ile yedek yol çakışmaz).
     * $force: «Şimdi gönder» düğmesi (saat/otomatik/hafta sonu ve «bugün çalıştı» denetimlerini atlar;
     * kayıt tablosu aynı mesajın ikinci kez gitmesini yine engeller).
     *
     * $sender: fn(array $chunk [['phone','message']...]): bool — testte sahte gönderici verilir.
     * @return array{state:string,message:string,result?:array}
     */
    public static function run(\PDO $db, string $source, ?callable $sender = null, ?\DateTimeImmutable $now = null, bool $force = false): array
    {
        $now   = $now ?? new \DateTimeImmutable('now');
        $today = $now->format('Y-m-d');

        if (!self::lock($db)) {
            return ['state' => 'mesgul', 'message' => 'Başka bir gönderim sürüyor.'];
        }
        try {
            self::$settings = null;
            $s = self::settings($db);
            if (!$force && (($s['last_run_date'] ?? '') === $today)) {
                return ['state' => 'bekle', 'message' => 'Bugün zaten çalıştı.'];
            }
            if (!$force && ($s['weekend'] ?? '0') !== '1' && self::isWeekend($now)) {
                $r = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'deferred' => 0, 'note' => 'hafta sonu gönderilmez'];
                self::finish($db, $today, $source, $r, $now);
                return ['state' => 'hafta_sonu', 'message' => 'Hafta sonu gönderim kapalı.', 'result' => $r];
            }
            if ($sender === null) {
                $sms = SmsService::getInstance();
                if (!$sms->isReady()) {
                    $r = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'deferred' => 0, 'note' => 'SMS servisi kapalı ya da API bilgileri eksik'];
                    self::finish($db, $today, $source, $r, $now);
                    return ['state' => 'sms_kapali', 'message' => $r['note'], 'result' => $r];
                }
                $sender = static fn(array $chunk): bool => (bool) ($sms->sendBulk($chunk)['success'] ?? false);
            }

            $plan = self::plan(self::candidates($db, $today), $s, $today, self::sentToday($db, $today));
            $stamp = $now->format('Y-m-d H:i:s');
            $sent = 0;
            $failed = 0;

            foreach (array_chunk($plan['messages'], self::CHUNK) as $chunk) {
                $payload = array_map(static fn(array $m): array => ['phone' => $m['phone'], 'message' => $m['message']], $chunk);
                $ok = false;
                try {
                    $ok = (bool) $sender($payload);
                } catch (\Throwable $e) {
                    error_log('[FinanceReminders] gönderim hatası: ' . get_class($e));
                }
                foreach ($chunk as $m) {
                    foreach ($m['items'] as $x) {
                        self::record($db, (int) $x['rule']['id'], $x['item'], $m['phone'], $m['message'],
                            $ok ? 'gonderildi' : 'hata', $ok ? null : 'SMS servisi gönderimi kabul etmedi', $source, $today, $stamp);
                    }
                    $ok ? $sent++ : $failed++;
                }
            }
            foreach ($plan['skipped'] as $x) {
                self::record($db, $x['rule_id'], $x['item'], null, null, 'atlandi', $x['reason'], $source, $today, $stamp);
            }
            foreach ($plan['superseded'] as $x) {
                self::record($db, $x['rule_id'], $x['item'], null, null, 'atlandi', $x['reason'], $source, $today, $stamp);
            }

            $r = ['sent' => $sent, 'failed' => $failed, 'skipped' => count($plan['skipped']), 'deferred' => $plan['deferred']];
            self::finish($db, $today, $source, $r, $now);
            return ['state' => 'tamam', 'message' => "{$sent} SMS gönderildi.", 'result' => $r];
        } finally {
            self::unlock($db);
        }
    }

    private static function record(\PDO $db, int $ruleId, array $item, ?string $phone, ?string $message, string $status,
                                   ?string $reason, string $source, string $today, string $stamp): void
    {
        $db->prepare("
            INSERT INTO finance_reminder_log (rule_id, installment_id, contract_id, student_id, phone, message, status, reason, attempts, source, run_date, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE phone = VALUES(phone), message = VALUES(message), status = VALUES(status), reason = VALUES(reason),
                attempts = attempts + 1, source = VALUES(source), run_date = VALUES(run_date), updated_at = VALUES(updated_at)
        ")->execute([
            $ruleId, (int) $item['installment_id'], (int) ($item['contract_id'] ?? 0) ?: null, (int) ($item['student_id'] ?? 0) ?: null,
            $phone, $message !== null ? mb_substr($message, 0, 700) : null, $status, $reason, $source, $today, $stamp, $stamp,
        ]);
    }

    private static function finish(\PDO $db, string $today, string $source, array $result, \DateTimeImmutable $now): void
    {
        self::saveSettings($db, [
            'last_run_date'   => $today,
            'last_run_at'     => $now->format('Y-m-d H:i:s'),
            'last_run_source' => $source,
            'last_run_result' => json_encode($result, JSON_UNESCAPED_UNICODE),
        ], null);
    }

    private static function lock(\PDO $db): bool
    {
        try {
            $st = $db->prepare("SELECT GET_LOCK(?, 0)");
            $st->execute([self::LOCK]);
            return (int) $st->fetchColumn() === 1;
        } catch (\Throwable $e) {
            return true; // kilit desteklenmiyorsa «bugün çalıştı» denetimi ve UNIQUE kayıt korur
        }
    }

    private static function unlock(\PDO $db): void
    {
        try {
            $db->prepare("SELECT RELEASE_LOCK(?)")->execute([self::LOCK]);
        } catch (\Throwable $e) {
        }
    }

    /** Yedek yol: layout bu isteğin arka planda tetik atması gerekip gerekmediğini sorar (ucuz, oturumda 15 dk önbellekli). */
    public static function fallbackDue(\PDO $db): bool
    {
        $key = 'fin_rem_checked_at';
        if (isset($_SESSION[$key]) && time() - (int) $_SESSION[$key] < 900) {
            return false;
        }
        $_SESSION[$key] = time();
        try {
            if (!SchemaCache::tableExists($db, 'finance_reminder_settings')) {
                return false;
            }
            return self::isDue(self::settings($db), new \DateTimeImmutable('now'), self::FALLBACK_GRACE_MIN);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Tek satır «zaman + komut» (eski biçim; ekranda cronBox() kullanılır) */
    public static function cronCommand(): string
    {
        return self::cronBox()['line'];
    }

    /** cPanel formuna uygun ayrı zaman + komut (v99, CronLine). */
    public static function cronBox(): array
    {
        require_once __DIR__ . '/CronLine.php';
        return \CronLine::build('finance_reminders_cron.php', 'hour');
    }

    /**
     * Son çalışma + cron canlılığı satırları (ekran için, kişisel veri yok).
     * @return array{last:?string,cron:?string,warn:?string}
     */
    public static function statusLines(array $s, int $nowTs): array
    {
        $last = null;
        if (!empty($s['last_run_at'])) {
            $r = json_decode((string) ($s['last_run_result'] ?? ''), true) ?: [];
            $src = ['cron' => 'zamanlanmış görev', 'yedek' => 'yedek yol (panel ziyareti)', 'elle' => 'elle'][(string) ($s['last_run_source'] ?? '')] ?? '';
            $parts = ['Son çalışma: ' . date('d.m.Y H:i', strtotime((string) $s['last_run_at'])) . ($src !== '' ? ' (' . $src . ')' : '')];
            if (!empty($r['note'])) {
                $parts[] = (string) $r['note'];
            } else {
                $parts[] = (int) ($r['sent'] ?? 0) . ' SMS gönderildi';
                if ((int) ($r['failed'] ?? 0) > 0) {
                    $parts[] = (int) $r['failed'] . ' hata';
                }
                if ((int) ($r['skipped'] ?? 0) > 0) {
                    $parts[] = (int) $r['skipped'] . ' atlandı';
                }
                if ((int) ($r['deferred'] ?? 0) > 0) {
                    $parts[] = (int) $r['deferred'] . ' günlük sınır nedeniyle ertelendi';
                }
            }
            $last = implode(' · ', $parts);
        }
        $cron = null;
        $warn = null;
        if (!empty($s['cron_seen_at'])) {
            $age = $nowTs - (int) strtotime((string) $s['cron_seen_at']);
            $cron = 'Zamanlanmış görev en son ' . date('d.m.Y H:i', strtotime((string) $s['cron_seen_at'])) . ' saatinde çalıştı.';
            if ($age > self::CRON_STALE_HOURS * 3600) {
                $warn = 'Zamanlanmış görev ' . (int) floor($age / 3600) . ' saattir çalışmadı. Hosting panelindeki cron ayarını kontrol edin; bu arada yedek yol devrede.';
            }
        } elseif (($s['auto_enabled'] ?? '0') === '1') {
            $warn = 'Zamanlanmış görevin çalıştığına dair kayıt yok. Aşağıdaki zaman ve komutla hosting panelinde Cron Jobs bölümüne bir görev ekleyin; eklenene kadar gönderim yedek yolla yapılır.';
        }
        return ['last' => $last, 'cron' => $cron, 'warn' => $warn];
    }

    // ----------------------------------------------------------------
    // ELLE / TOPLU SMS (öğrenci kartı ve borçlular listesi)
    // ----------------------------------------------------------------

    /**
     * Seçilen sözleşmeler için elle SMS mesajlarını hazırlar (göndermez).
     * Aynı numaraya giden öğrenciler tek mesajda birleşir.
     * @return array{messages:array<int,array{phone:string,message:string,students:string[]}>,no_phone:string[],opted_out:string[]}
     */
    public static function manualPlan(\PDO $db, array $contractIds, string $template, array $s, ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $contractIds = array_values(array_unique(array_filter(array_map('intval', $contractIds))));
        $out = ['messages' => [], 'no_phone' => [], 'opted_out' => []];
        if (!$contractIds) {
            return $out;
        }
        $rows = [];
        foreach (array_chunk($contractIds, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $q = $db->prepare("
                SELECT c.id AS contract_id, c.student_id, CONCAT(u.first_name, ' ', u.last_name) AS student_name,
                       COALESCE(SUM(CASE WHEN i.status <> 'cancelled' THEN GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) ELSE 0 END), 0) AS remaining,
                       COALESCE(SUM(CASE WHEN i.status <> 'cancelled' AND i.due_date < ? THEN GREATEST(0, i.amount - COALESCE(i.paid_amount, 0)) ELSE 0 END), 0) AS overdue,
                       MIN(CASE WHEN i.status <> 'cancelled' AND i.amount - COALESCE(i.paid_amount, 0) > 0.004 THEN i.due_date END) AS next_due
                FROM contracts c
                JOIN users u ON u.id = c.student_id
                LEFT JOIN installments i ON i.contract_id = c.id
                WHERE c.id IN ({$ph})
                GROUP BY c.id
            ");
            $q->execute([$today, ...$chunk]);
            foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $rows[] = $r;
            }
        }
        $guardians = self::guardians($db, array_map(static fn($r) => (int) $r['student_id'], $rows));
        $all = ($s['recipients'] ?? 'birincil') === 'tum';
        $byPhone = [];
        foreach ($rows as $r) {
            $picked = self::pickGuardians($guardians[(int) $r['student_id']] ?? [], $all);
            $phones = $picked['phones'];
            if (!$phones) {
                if ($picked['opted_out']) {
                    $out['opted_out'][] = (string) $r['student_name'];
                } else {
                    $out['no_phone'][] = (string) $r['student_name'];
                }
                continue;
            }
            foreach ($phones as $p => $name) {
                $byPhone[$p]['veli'] = $byPhone[$p]['veli'] ?? $name;
                $byPhone[$p]['rows'][] = $r;
            }
        }
        foreach ($byPhone as $phone => $g) {
            $names = [];
            $remaining = 0.0;
            $overdue = 0.0;
            $due = null;
            foreach ($g['rows'] as $r) {
                $names[(string) $r['student_name']] = true;
                $remaining += (float) $r['remaining'];
                $overdue += (float) $r['overdue'];
                if ($r['next_due'] && ($due === null || $r['next_due'] < $due)) {
                    $due = (string) $r['next_due'];
                }
            }
            $gecikme = $due && $due < $today ? (int) round((strtotime($today . ' 12:00:00') - strtotime($due . ' 12:00:00')) / 86400) : 0;
            $out['messages'][] = [
                'phone'    => $phone,
                'students' => array_keys($names),
                'student_id' => count(array_unique(array_column($g['rows'], 'student_id'))) === 1 ? (int) $g['rows'][0]['student_id'] : null,
                'message'  => self::render($template, [
                    'veli'        => $g['veli'] !== '' ? $g['veli'] : 'Veli',
                    'ogrenci'     => implode(', ', array_keys($names)),
                    'taksit'      => '',
                    'tutar'       => self::smsMoney($overdue > 0 ? $overdue : $remaining),
                    'vade'        => $due ? date('d.m.Y', strtotime($due)) : '',
                    'gecikme_gun' => $gecikme,
                    'kalan_borc'  => self::smsMoney($remaining),
                    'kurum'       => (string) ($s['kurum_adi'] ?? ''),
                ]),
            ];
        }
        return $out;
    }

    /** Telefonu ekranda maskeler: 532 *** ** 12 */
    public static function maskPhone(string $phone): string
    {
        return Phone::mask($phone);
    }
}
