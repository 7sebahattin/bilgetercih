<?php
/**
 * SmsBatches — SMS / WhatsApp gönderim geçmişi (v97, docs/SMS_WHATSAPP_PLAN.md Aşama 2).
 *
 * Elle, duyuru ve Borçlular ekranından yapılan her toplu gönderim `sms_batches`'te tek satırdır; alıcıları `sms_logs.batch_id` ile bağlıdır.
 * Başarısızlar bir kez yeniden gönderilir (`sms_logs.retried_at`); yanıtı belirsiz (bağlantı koptu) olanlar çift mesaj olmasın diye
 * yalnız ayrıca istenirse gönderilir. Migrasyon kartı `sms_batches` çalışana kadar gönderim eskisi gibidir, geçmiş kapalıdır.
 */
require_once __DIR__ . '/Phone.php';
require_once __DIR__ . '/SchemaCache.php';
require_once __DIR__ . '/TrUpper.php';

final class SmsBatches
{
    public const SOURCES = ['elle' => 'Elle gönderim', 'duyuru' => 'Duyuru', 'taksit' => 'Ödeme SMS\'i', 'tekrar' => 'Tekrar gönderim'];
    /** Günlük takipte mesajın türü (v113). */
    public const KINDS = ['yoklama' => 'Yoklama', 'etut' => 'Etüt', 'taksit' => 'Ödeme', 'duyuru' => 'Duyuru', 'elle' => 'Elle gönderim', 'tekrar' => 'Tekrar gönderim', 'diger' => 'Diğer'];
    public const DAY_MAX = 5000;
    private const LOG_COLS = ['batch_id' => 'INT NULL', 'student_id' => 'INT NULL', 'user_id' => 'INT NULL', 'retried_at' => 'DATETIME NULL'];
    private const STALE_MIN = 30;

    // ── Şema ────────────────────────────────────────────────────────

    public static function ready(\PDO $db): bool
    {
        return SchemaCache::tableExists($db, 'sms_batches') && SchemaCache::columnExists($db, 'sms_logs', 'retried_at');
    }

    /** @return string[] eksikler (yalnız okur) */
    public static function missing(\PDO $db): array
    {
        $out = SchemaCache::tableExists($db, 'sms_batches') ? [] : ['sms_batches'];
        foreach (array_keys(self::LOG_COLS) as $c) {
            if (!SchemaCache::columnExists($db, 'sms_logs', $c)) {
                $out[] = 'sms_logs.' . $c;
            }
        }
        return $out;
    }

    /** Migrasyon kartı: tekrar çalıştırılabilir, veri silmez. */
    public static function apply(\PDO $db): string
    {
        $done = [];
        SchemaCache::forget();
        if (!SchemaCache::tableExists($db, 'sms_batches')) {
            $db->exec("CREATE TABLE sms_batches (
                id INT AUTO_INCREMENT PRIMARY KEY,
                source VARCHAR(20) NOT NULL,
                channel VARCHAR(20) NOT NULL DEFAULT 'sms',
                title VARCHAR(160) NOT NULL,
                body TEXT NULL,
                audience VARCHAR(255) NULL,
                total INT NOT NULL DEFAULT 0,
                sent INT NOT NULL DEFAULT 0,
                failed INT NOT NULL DEFAULT 0,
                skipped INT NOT NULL DEFAULT 0,
                parent_id INT NULL,
                created_by INT NULL,
                created_at DATETIME NOT NULL,
                finished_at DATETIME NULL,
                KEY idx_sms_batches_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $done[] = 'sms_batches tablosu kuruldu';
        }
        foreach (self::LOG_COLS as $c => $type) {
            if (!SchemaCache::columnExists($db, 'sms_logs', $c)) {
                $db->exec("ALTER TABLE sms_logs ADD COLUMN {$c} {$type}");
                $done[] = "sms_logs.{$c} eklendi";
            }
        }
        $has = $db->query("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sms_logs'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['idx_sms_logs_batch' => 'batch_id', 'idx_sms_logs_student' => 'student_id', 'idx_sms_logs_phone' => 'phone'] as $name => $col) {
            if (!in_array($name, $has, true)) {
                $db->exec("ALTER TABLE sms_logs ADD INDEX {$name} ({$col}" . ($col === 'phone' ? self::phonePrefix($db) : '') . ')');
                $done[] = "{$name} eklendi";
            }
        }
        // Yeniden gönderimde metnin tamamı gerekir; kısa kolon genişletilir (daraltılmaz)
        $type = strtolower((string) $db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sms_logs' AND COLUMN_NAME = 'message'")->fetchColumn());
        if (!str_contains($type, 'text')) {
            $db->exec('ALTER TABLE sms_logs MODIFY COLUMN message TEXT NULL');
            $done[] = 'sms_logs.message genişletildi';
        }
        SchemaCache::forget();
        return $done ? implode(', ', $done) . '.' : 'Gönderim geçmişi zaten hazır.';
    }

    /** TEXT türündeki telefon kolonunda index ön ek ister. */
    private static function phonePrefix(\PDO $db): string
    {
        $t = strtolower((string) $db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sms_logs' AND COLUMN_NAME = 'phone'")->fetchColumn());
        return str_contains($t, 'text') ? '(20)' : '';
    }

    // ── Gönderim ────────────────────────────────────────────────────

    /**
     * Toplu gönderim: geçmiş kaydını açar, gönderir, sonucu yazar.
     * @param array{source:string,title:string,channel?:string,body?:string,audience?:string,skipped?:int,parent_id?:?int} $info
     * @param array<int,array{phone:string,message:string,student_id?:?int,user_id?:?int}> $messages
     * @return array{id:?int,sent:int,failed:int}
     */
    public static function run(\PDO $db, array $info, array $messages): array
    {
        $channel = 'sms';
        $id      = null;
        if (self::ready($db)) {
            $db->prepare('INSERT INTO sms_batches (source, channel, title, body, audience, total, skipped, parent_id, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$info['source'], $channel, mb_substr($info['title'], 0, 160), $info['body'] ?? null, mb_substr((string) ($info['audience'] ?? ''), 0, 255),
                    count($messages), (int) ($info['skipped'] ?? 0), $info['parent_id'] ?? null, Auth::id(), date('Y-m-d H:i:s')]);
            $id = (int) $db->lastInsertId();
            $messages = array_map(static fn (array $m): array => $m + ['batch_id' => $id], $messages);
        }
        ignore_user_abort(true); // sayfa kapatılsa da başlayan gönderim yarıda kalmasın
        $sms  = SmsService::getInstance();
        $sent = (int) $sms->sendBulk($messages)['sent'];
        $failed = count($messages) - $sent;
        if ($id !== null) {
            $db->prepare('UPDATE sms_batches SET sent = ?, failed = ?, finished_at = ? WHERE id = ?')->execute([$sent, $failed, date('Y-m-d H:i:s'), $id]);
        }
        return ['id' => $id, 'sent' => $sent, 'failed' => $failed];
    }

    /** Sağlayıcının yanıtı alınamadıysa mesaj ulaşmış olabilir. */
    public static function isUncertain(array $log): bool
    {
        $r = json_decode((string) ($log['api_response'] ?? ''), true);
        return ($log['status'] ?? '') !== 'sent' && is_array($r) && !empty($r['uncertain']);
    }

    /** @return array{0:string,1:string} [etiket, rozet rengi] */
    public static function statusLabel(array $log): array
    {
        return match (true) {
            ($log['status'] ?? '') === 'sent' => ['Gönderildi', 'green'],
            !empty($log['retried_at'])        => ['Tekrar gönderildi', 'blue'],
            self::isUncertain($log)           => ['Belirsiz', 'amber'],
            default                           => ['Gönderilemedi', 'red'],
        };
    }

    // ── Günlük takip (v113) ─────────────────────────────────────────

    /** Toplu gönderimin kaynağı bellidir; otomatik mesajların türü metinden anlaşılır. */
    public static function kind(array $log): string
    {
        $src = (string) ($log['source'] ?? '');
        if ($src !== '') {
            return isset(self::KINDS[$src]) ? $src : 'diger';
        }
        $t = (string) ($log['message'] ?? '');
        return match (true) {
            str_contains($t, 'etüt')                                                                     => 'etut',
            str_starts_with($t, 'Sayın Veli, ') && preg_match('/ ders.*(katılm|geç kal|düzeltildi)/us', $t) === 1 => 'yoklama',
            preg_match('/TAKSİT|ÖDEME|BORC|BORÇ|VADE/u', TrUpper::text($t)) === 1                        => 'taksit',
            default                                                                                      => 'diger',
        };
    }

    /** Gönderilemeyen mesajda sağlayıcının verdiği neden. */
    public static function failReason(array $log): string
    {
        $r = ($log['status'] ?? '') === 'sent' ? null : json_decode((string) ($log['api_response'] ?? ''), true);
        $m = is_array($r) ? ($r['message'] ?? '') : '';
        return is_string($m) ? mb_substr(trim($m), 0, 160) : '';
    }

    /**
     * Bir günün mesajlarını sayar ve süzer. Üstteki sayılar aramaya göre, liste ayrıca durum ve türe göre daralır.
     * @return array{rows:array<int,array>,total:int,sent:int,failed:int,kinds:array<string,int>}
     */
    public static function dayView(array $logs, string $q = '', string $status = '', string $kind = ''): array
    {
        $needle = TrUpper::text(trim($q));
        $digits = (string) preg_replace('/\D+/', '', $q);
        $digits = $digits !== '' && $digits === preg_replace('/[\s()+-]+/', '', $q) ? ltrim((string) (Phone::searchDigits($digits) ?: $digits), '0') : '';
        $out    = ['rows' => [], 'total' => 0, 'sent' => 0, 'failed' => 0, 'kinds' => []];
        foreach ($logs as $l) {
            if ($digits !== '' ? !str_contains((string) ($l['phone'] ?? ''), $digits)
                : ($needle !== '' && !str_contains(TrUpper::text(($l['recipient'] ?? '') . ' | ' . ($l['student'] ?? '') . ' | ' . ($l['message'] ?? '')), $needle))) {
                continue;
            }
            $l['kind'] = self::kind($l);
            $ok        = ($l['status'] ?? '') === 'sent';
            $out['total']++;
            $out[$ok ? 'sent' : 'failed']++;
            if ($status !== '' && ($status === 'sent') !== $ok) {
                continue;
            }
            $out['kinds'][$l['kind']] = ($out['kinds'][$l['kind']] ?? 0) + 1;
            if ($kind === '' || $kind === $l['kind']) {
                $out['rows'][] = $l;
            }
        }
        $out['kinds'] = array_replace(array_intersect_key(self::KINDS, $out['kinds']), $out['kinds']);
        return $out;
    }

    /** Günün bütün mesajları, en yeni üstte. $by: yalnız bu kullanıcının gönderdikleri (öğretmen). */
    public static function dayLogs(\PDO $db, string $day, ?int $by = null): array
    {
        $ready = self::ready($db);
        $st = $db->prepare("SELECT sl.*, CONCAT(u.first_name, ' ', u.last_name) AS sender"
            . ($ready ? ", CONCAT(ru.first_name, ' ', ru.last_name) AS recipient, CONCAT(su.first_name, ' ', su.last_name) AS student, b.source" : '')
            . ' FROM sms_logs sl LEFT JOIN users u ON u.id = sl.sent_by'
            . ($ready ? ' LEFT JOIN users ru ON ru.id = sl.user_id LEFT JOIN users su ON su.id = sl.student_id LEFT JOIN sms_batches b ON b.id = sl.batch_id' : '')
            . ' WHERE sl.created_at >= ? AND sl.created_at < ?' . ($by !== null ? ' AND sl.sent_by = ?' : '')
            . ' ORDER BY sl.created_at DESC, sl.id DESC LIMIT ' . self::DAY_MAX);
        $st->execute(array_merge([$day . ' 00:00:00', date('Y-m-d', strtotime($day . ' +1 day')) . ' 00:00:00'], $by !== null ? [$by] : []));
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Ayın mesaj giden günleri, en yeni üstte. @return array<int,array{day:string,total:int,failed:int}> */
    public static function monthDays(\PDO $db, string $month, ?int $by = null): array
    {
        $st = $db->prepare("SELECT DATE(created_at) AS day, COUNT(*) AS total, SUM(CASE WHEN status = 'sent' THEN 0 ELSE 1 END) AS failed
            FROM sms_logs WHERE created_at >= ? AND created_at < ?" . ($by !== null ? ' AND sent_by = ?' : '') . ' GROUP BY DATE(created_at) ORDER BY day DESC');
        $st->execute(array_merge([$month . '-01 00:00:00', date('Y-m-d', strtotime($month . '-01 +1 month')) . ' 00:00:00'], $by !== null ? [$by] : []));
        return array_map(static fn (array $r): array => ['day' => (string) $r['day'], 'total' => (int) $r['total'], 'failed' => (int) $r['failed']], $st->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** Gönderim satırının durumu. @return array{0:string,1:string} */
    public static function batchLabel(array $b, ?int $now = null): array
    {
        if (empty($b['finished_at'])) {
            return ($now ?? time()) - (int) strtotime((string) $b['created_at']) > self::STALE_MIN * 60 ? ['Yarıda kaldı', 'red'] : ['Gönderiliyor', 'blue'];
        }
        return (int) $b['failed'] === 0 ? ['Tamam', 'green'] : ((int) $b['sent'] === 0 ? ['Gönderilemedi', 'red'] : ['Eksik gitti', 'amber']);
    }

    /** Yeniden gönderilebilecek satırlar. @return array{sure:array<int,array>,maybe:array<int,array>} */
    public static function retryable(array $logs): array
    {
        $out = ['sure' => [], 'maybe' => []];
        foreach ($logs as $l) {
            if ($l['status'] !== 'sent' && empty($l['retried_at'])) {
                $out[self::isUncertain($l) ? 'maybe' : 'sure'][] = $l;
            }
        }
        return $out;
    }

    /** Başarısızlara tekrar gönderir. @return array{id:?int,sent:int,failed:int}|null gönderilecek satır yoksa null */
    public static function retry(\PDO $db, array $batch, bool $withUncertain): ?array
    {
        $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute(['bt_sms_tekrar_' . (int) $batch['id']]);
        if ((int) $lock->fetchColumn() !== 1) {
            return null;
        }
        try {
            $r    = self::retryable(self::logs($db, (int) $batch['id']));
            $rows = $withUncertain ? array_merge($r['sure'], $r['maybe']) : $r['sure'];
            if (!$rows) {
                return null;
            }
            // Önce işaretle, sonra gönder: yarıda kesilirse aynı kişiye ikinci kez gitmez
            $db->prepare('UPDATE sms_logs SET retried_at = ? WHERE id IN (' . implode(',', array_map(static fn (array $l): int => (int) $l['id'], $rows)) . ')')
                ->execute([date('Y-m-d H:i:s')]);
            return self::run($db, [
                'source' => 'tekrar', 'channel' => $batch['channel'], 'title' => 'Tekrar: ' . preg_replace('/^Tekrar: /u', '', (string) $batch['title']),
                'body'   => $batch['body'], 'audience' => $batch['audience'], 'parent_id' => (int) $batch['id'],
            ], array_map(static fn (array $l): array => ['phone' => (string) $l['phone'], 'message' => (string) $l['message'],
                'student_id' => $l['student_id'] ? (int) $l['student_id'] : null, 'user_id' => $l['user_id'] ? (int) $l['user_id'] : null], $rows));
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute(['bt_sms_tekrar_' . (int) $batch['id']]);
        }
    }

    // ── Okuma ───────────────────────────────────────────────────────

    public static function find(\PDO $db, int $id): ?array
    {
        $st = $db->prepare("SELECT b.*, CONCAT(u.first_name, ' ', u.last_name) AS sender FROM sms_batches b LEFT JOIN users u ON u.id = b.created_by WHERE b.id = ?");
        $st->execute([$id]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /** Gönderimin alıcıları (başarısızlar üstte). */
    public static function logs(\PDO $db, int $batchId): array
    {
        $st = $db->prepare("
            SELECT sl.*, CONCAT(ru.first_name, ' ', ru.last_name) AS recipient, CONCAT(su.first_name, ' ', su.last_name) AS student
            FROM sms_logs sl LEFT JOIN users ru ON ru.id = sl.user_id LEFT JOIN users su ON su.id = sl.student_id
            WHERE sl.batch_id = ? ORDER BY (sl.status = 'sent'), sl.id");
        $st->execute([$batchId]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** sms_logs telefonu 05… biçimindedir; eski kayıtlarda öteki yazımlar da olabilir. @return string[] */
    public static function phoneForms(array $phones): array
    {
        $out = [];
        foreach ($phones as $p) {
            $n = Phone::normalize((string) $p);
            if ($n !== null) {
                array_push($out, $n, '0' . $n);
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Öğrenciyle ilgili mesajlar: öğrenciye bağlı kayıtlar + öğrencisi yazılmamış kayıtlardan ailesinin telefonlarına gidenler
     * (kardeşe ait olduğu bilinen mesaj görünmez).
     */
    public static function forStudent(\PDO $db, int $studentId, int $limit = 200): array
    {
        $st = $db->prepare('SELECT phone FROM users WHERE id = ? UNION SELECT u.phone FROM student_guardian_links l JOIN users u ON u.id = l.guardian_id WHERE l.student_id = ?');
        $st->execute([$studentId, $studentId]);
        $phones = self::phoneForms($st->fetchAll(\PDO::FETCH_COLUMN));
        $linked = self::ready($db);
        $or     = $linked ? ['sl.student_id = ?'] : [];
        $binds  = $linked ? [$studentId] : [];
        if ($phones) {
            $or[]  = ($linked ? 'sl.student_id IS NULL AND ' : '') . 'sl.phone IN (' . implode(',', array_fill(0, count($phones), '?')) . ')';
            $binds = array_merge($binds, $phones);
        }
        if (!$or) {
            return [];
        }
        $st = $db->prepare("SELECT sl.*, CONCAT(u.first_name, ' ', u.last_name) AS sender FROM sms_logs sl LEFT JOIN users u ON u.id = sl.sent_by
            WHERE (" . implode(') OR (', $or) . ') ORDER BY sl.id DESC LIMIT ' . max(1, $limit));
        $st->execute($binds);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Ad ya da numara araması için WHERE parçası. @return array{0:string,1:array} */
    public static function search(\PDO $db, string $q): array
    {
        $esc    = static fn (string $v): string => addcslashes($v, '%_\\');
        $digits = preg_replace('/\D+/', '', $q);
        if ($digits !== '' && $digits === preg_replace('/[\s()+-]+/', '', $q)) {
            return ['sl.phone LIKE ?', ['%' . $esc(Phone::searchDigits($digits) ?: $digits) . '%']];
        }
        // Ad: eşleşen kişilerin kendi telefonu + eşleşen öğrencinin velilerinin telefonu
        $name = "CONCAT(u.first_name, ' ', u.last_name)";
        $like = "({$name} LIKE ? OR {$name} LIKE ? COLLATE utf8mb4_turkish_ci)";
        $p    = '%' . $esc($q) . '%';
        $st   = $db->prepare("SELECT u.phone FROM users u WHERE {$like}
            UNION SELECT g.phone FROM users u JOIN student_guardian_links l ON l.student_id = u.id JOIN users g ON g.id = l.guardian_id WHERE {$like} LIMIT 500");
        $st->execute([$p, $p, $p, $p]);
        $phones = self::phoneForms($st->fetchAll(\PDO::FETCH_COLUMN));
        return $phones ? ['sl.phone IN (' . implode(',', array_fill(0, count($phones), '?')) . ')', $phones] : ['1 = 0', []];
    }
}
