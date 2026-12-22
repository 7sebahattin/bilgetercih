<?php
/**
 * BurslulukPublicModel
 * Halka açık https://bilgetercih.com/bursluluk yeni dönem başvuru, sorgulama,
 * tekrar bilgi girmeden sınav günü/seans değiştirme ve sınav salonu duyurusu.
 * Ana veritabanındaki (derspros_bilgetercihcom) bursluluk_applications ve
 * bursluluk_rooms tablolarını kullanır. Asla otomatik DDL çalıştırmaz.
 */

require_once __DIR__ . '/../../core/Model.php';
require_once __DIR__ . '/../../core/Phone.php';
require_once __DIR__ . '/../../core/TermIsolation.php';

class BurslulukPublicModel extends Model
{
    public const SINIF_SECENEKLERI = [
        '8.SINIF'  => '8. Sınıf (LGS / 9. Sınıfa Geçiş)',
        '9.SINIF'  => '9. Sınıf',
        '10.SINIF' => '10. Sınıf',
        '11SAY'    => '11. Sınıf — Sayısal (SAY)',
        '11TM'     => '11. Sınıf — Eşit Ağırlık (TM)',
    ];

    private ?bool $roomsReadyCache = null;

    public function isTableReady(): bool
    {
        try {
            $stmt = $this->db->query("SHOW TABLES LIKE 'bursluluk_applications'");
            return $stmt && $stmt->fetchColumn() !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function isRoomsReady(): bool
    {
        if ($this->roomsReadyCache !== null) {
            return $this->roomsReadyCache;
        }
        try {
            $t = $this->db->query("SHOW TABLES LIKE 'bursluluk_rooms'");
            if (!$t || $t->fetchColumn() === false) {
                return $this->roomsReadyCache = false;
            }
            $cols = $this->db->query("SHOW COLUMNS FROM bursluluk_applications")->fetchAll(PDO::FETCH_COLUMN);
            return $this->roomsReadyCache = (in_array('room_id', $cols, true) && in_array('seat_no', $cols, true));
        } catch (Throwable $e) {
            return $this->roomsReadyCache = false;
        }
    }

    public static function formatTurkishDate(string $isoDate): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $isoDate)) {
            return '';
        }
        $ts = strtotime($isoDate);
        if ($ts === false) {
            return '';
        }
        $months = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
        $days   = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
        return (int) date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts) . ' ' . $days[(int) date('w', $ts)];
    }

    public function getSettings(): array
    {
        $defaults = [
            'open'               => true,
            'title'              => 'Bilge Tercih Ücretsiz Bursluluk Sınavı',
            'date'               => 'Sınav 2 gün boyunca 4 seansta yapılacaktır. Size en uygun gün ve seansı seçebilirsiniz.',
            'exam_day1'          => '',
            'exam_day2'          => '',
            'exam_dates_label'   => '',
            'deadline'           => '',
            'deadline_ts'        => null,
            'is_deadline_passed' => false,
            'can_apply'          => true,
            'rooms_published'    => false,
            'sessions'           => [
                '1. Gün — Cumartesi 10:00 (1. Seans)',
                '1. Gün — Cumartesi 14:00 (2. Seans)',
                '2. Gün — Pazar 10:00 (3. Seans)',
                '2. Gün — Pazar 14:00 (4. Seans)',
            ],
            'note'               => 'Sınav ücretsizdir. Sınav saatinden en az 20 dakika önce kimlik belgeniz ve sınav giriş kartınızla kurumumuzda hazır bulunmanız rica olunur.',
        ];

        try {
            $stmt = $this->db->query("
                SELECT setting_key, setting_value
                FROM system_settings
                WHERE setting_key IN (
                    'bursluluk_applications_open',
                    'bursluluk_exam_title',
                    'bursluluk_exam_date',
                    'bursluluk_exam_day1',
                    'bursluluk_exam_day2',
                    'bursluluk_application_deadline',
                    'bursluluk_rooms_published',
                    'bursluluk_exam_sessions',
                    'bursluluk_exam_note'
                )
            ");
            $map = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $map[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }

            if (array_key_exists('bursluluk_applications_open', $map)) {
                $defaults['open'] = ($map['bursluluk_applications_open'] === '1');
            }
            if (!empty(trim($map['bursluluk_exam_title'] ?? ''))) {
                $defaults['title'] = trim($map['bursluluk_exam_title']);
            }
            if (array_key_exists('bursluluk_exam_date', $map) && trim($map['bursluluk_exam_date']) !== '') {
                $defaults['date'] = trim($map['bursluluk_exam_date']);
            }
            if (array_key_exists('bursluluk_exam_day1', $map)) {
                $defaults['exam_day1'] = trim($map['bursluluk_exam_day1']);
            }
            if (array_key_exists('bursluluk_exam_day2', $map)) {
                $defaults['exam_day2'] = trim($map['bursluluk_exam_day2']);
            }
            if (array_key_exists('bursluluk_rooms_published', $map)) {
                $defaults['rooms_published'] = ($map['bursluluk_rooms_published'] === '1');
            }
            if (array_key_exists('bursluluk_application_deadline', $map)) {
                $rawDeadline = trim($map['bursluluk_application_deadline']);
                $defaults['deadline'] = $rawDeadline;
                if ($rawDeadline !== '') {
                    $ts = strtotime(str_replace('T', ' ', $rawDeadline));
                    if ($ts !== false) {
                        $defaults['deadline_ts'] = $ts;
                        if (time() > $ts) {
                            $defaults['is_deadline_passed'] = true;
                        }
                    }
                }
            }
            if (array_key_exists('bursluluk_exam_sessions', $map)) {
                $lines = preg_split('/\r\n|\r|\n/', $map['bursluluk_exam_sessions']);
                $clean = array_values(array_filter(array_map('trim', is_array($lines) ? $lines : []), fn($v) => $v !== ''));
                $defaults['sessions'] = $clean;
            }
            if (!empty(trim($map['bursluluk_exam_note'] ?? ''))) {
                $defaults['note'] = trim($map['bursluluk_exam_note']);
            }
        } catch (Throwable $e) {
            // Varsayılanlarla devam et
        }

        $d1 = self::formatTurkishDate($defaults['exam_day1']);
        $d2 = self::formatTurkishDate($defaults['exam_day2']);
        if ($d1 !== '' && $d2 !== '') {
            $defaults['exam_dates_label'] = $d1 . ' & ' . $d2;
        } elseif ($d1 !== '' || $d2 !== '') {
            $defaults['exam_dates_label'] = $d1 !== '' ? $d1 : $d2;
        }

        $defaults['can_apply'] = $defaults['open'] && !$defaults['is_deadline_passed'];

        return $defaults;
    }

    public static function isValidTcNo(string $tc): bool
    {
        if (!preg_match('/^[1-9]\d{10}$/', $tc)) {
            return false;
        }
        $d = array_map('intval', str_split($tc));
        $oddSum  = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $evenSum = $d[1] + $d[3] + $d[5] + $d[7];
        $digit10 = (($oddSum * 7) - $evenSum) % 10;
        if ($digit10 < 0) {
            $digit10 += 10;
        }
        if ($digit10 !== $d[9]) {
            return false;
        }
        $sumFirst10 = array_sum(array_slice($d, 0, 10));
        return ($sumFirst10 % 10) === $d[10];
    }

    /** Cep numarası → 5XXXXXXXXX (v33, core/Phone.php); geçersizse yalnız rakamlar. */
    public static function normalizePhone(string $raw): string
    {
        return Phone::clean($raw);
    }

    /** Geçerli cep numarası mı (5XXXXXXXXX)? */
    public static function isValidPhone(string $raw): bool
    {
        return Phone::isValid($raw);
    }

    /** Saklama biçimi: 5XXXXXXXXX (ekranda Phone::display ile 532 123 45 67 gösterilir). */
    public static function formatPhone(string $digits): string
    {
        return Phone::normalize($digits) ?? $digits;
    }

    private function baseSelectSql(): string
    {
        if ($this->isRoomsReady()) {
            return "
                SELECT a.*, r.floor AS room_floor, r.name AS room_name
                FROM bursluluk_applications a
                LEFT JOIN bursluluk_rooms r ON r.id = a.room_id
            ";
        }
        return "SELECT a.*, NULL AS room_floor, NULL AS room_name FROM bursluluk_applications a";
    }

    /**
     * Aktif dönem WHERE koşulu (K1: önceki dönem kayıtları yeni yıl başvurusunu kilitlemesin).
     * term_id kolonu yoksa (migrasyon öncesi) veya aktif dönem bulunamazsa ['', []] döner.
     *
     * @return array{0:string,1:array<int,int|string>}
     */
    private function activeTermWhere(string $alias = 'a'): array
    {
        if (!class_exists('TermIsolation', false)) {
            require_once __DIR__ . '/../../core/TermIsolation.php';
        }
        if (!TermIsolation::has($this->db, 'bursluluk_applications')) {
            return ['', []];
        }
        try {
            $stmt = $this->db->query("SELECT id, start_date, end_date FROM terms WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
            $term = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        } catch (Throwable $e) {
            return ['', []];
        }
        if (!$term || (int) ($term['id'] ?? 0) <= 0) {
            return ['', []];
        }
        $p     = ($alias !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) ? ($alias . '.') : '';
        $tid   = (int) $term['id'];
        $start = trim((string) ($term['start_date'] ?? ''));
        $end   = trim((string) ($term['end_date'] ?? ''));
        if ($start !== '' && $end !== '') {
            return [" AND ({$p}term_id = ? OR ({$p}term_id IS NULL AND DATE({$p}created_at) BETWEEN ? AND ?))", [$tid, $start, $end]];
        }
        return [" AND {$p}term_id = ?", [$tid]];
    }

    private function tcLockKey(string $tc): string
    {
        return 'bt_burs_tc_' . substr(hash('sha256', $tc), 0, 32);
    }

    /** Aynı TC için eşzamanlı başvuru yarış durumunu önler (MySQL GET_LOCK). */
    public function acquireTcLock(string $tc): bool
    {
        try {
            if ((string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return true;
            }
            $st = $this->db->prepare('SELECT GET_LOCK(?, 5)');
            $st->execute([$this->tcLockKey($tc)]);
            return (int) $st->fetchColumn() === 1;
        } catch (Throwable $e) {
            error_log('BurslulukPublicModel::acquireTcLock error: ' . $e->getMessage());
            return false;
        }
    }

    /** acquireTcLock ile alınan MySQL kilidini serbest bırakır. */
    public function releaseTcLock(string $tc): void
    {
        try {
            if ((string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return;
            }
            $st = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $st->execute([$this->tcLockKey($tc)]);
        } catch (Throwable $e) {
            // Bağlantı kapanınca MySQL kilidi otomatik bırakır
        }
    }

    public function findActiveByTcNo(string $tcNo): ?array
    {
        [$termWhere, $termParams] = $this->activeTermWhere('a');
        $st = $this->db->prepare($this->baseSelectSql() . " WHERE a.tc_no = ? AND a.status <> 'iptal'{$termWhere} ORDER BY a.id DESC LIMIT 1");
        $st->execute(array_merge([$tcNo], $termParams));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function generateApplicationNo(): string
    {
        // Karışmayan karakter kümesi (0/O ve 1/I/L hariç) — başvuru sayısını belli etmez
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIdx   = strlen($alphabet) - 1;
        $code     = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, $maxIdx)];
        }
        return 'BTB-' . date('y') . '-' . $code;
    }

    public function createApplication(array $data): array
    {
        $sql = "
            INSERT INTO bursluluk_applications
                (application_no, ad_soyad, tc_no, sinif, okul_adi, ogrenci_telefon,
                 veli_ad_soyad, veli_telefon, seans, notlar, kvkk_onay, status, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'onaylandi', ?)
        ";
        $stmt = $this->db->prepare($sql);

        $appNo = '';
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $appNo = self::generateApplicationNo();

            try {
                $stmt->execute([
                    $appNo,
                    $data['ad_soyad'],
                    $data['tc_no'],
                    $data['sinif'],
                    $data['okul_adi'],
                    $data['ogrenci_telefon'],
                    $data['veli_ad_soyad'],
                    $data['veli_telefon'],
                    $data['seans'],
                    $data['notlar'] ?: null,
                    $data['ip_address'] ?: null,
                ]);
                break;
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000' || $attempt === 9) {
                    throw $e;
                }
            }
        }

        $id = (int) $this->db->lastInsertId();
        TermIsolation::stamp($this->db, 'bursluluk_applications', $id, TermIsolation::termForDate($this->db));
        self::notifyStaff($appNo, (string) $data['ad_soyad'], (string) $data['sinif'], (string) $data['seans']);
        $row = $this->findById($id);
        return $row ?: array_merge($data, ['id' => $id, 'application_no' => $appNo, 'created_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Sistem Ayarları › E-posta › «Yeni bursluluk başvurusunu e-postayla bildir» açıksa
     * bildirim adresine kısa bilgi gider (v32). TC ve telefon yazılmaz. Hata başvuruyu bozmaz.
     */
    private static function notifyStaff(string $appNo, string $name, string $grade, string $session): void
    {
        try {
            require_once __DIR__ . '/../../core/SystemSettings.php';
            require_once __DIR__ . '/../../core/Mailer.php';
            Mailer::notifyLater(
                'mail_notify_bursluluk',
                'Yeni bursluluk başvurusu: ' . $appNo,
                "Yeni bir bursluluk başvurusu alındı.\n\n"
                . "Başvuru no: {$appNo}\n"
                . "Öğrenci: {$name}\n"
                . "Sınıf: {$grade}\n"
                . 'Seans: ' . ($session !== '' ? $session : '-') . "\n\n"
                . 'Ayrıntılar panelde: Bursluluk › Başvurular.'
            );
        } catch (\Throwable $e) {
            error_log('[bursluluk] e-posta bildirimi hazırlanamadı: ' . $e->getMessage());
        }
    }

    /** Aynı IP adresinden son N dakikada gelen online başvuru sayısı (v65: hız sınırı çerez silinerek aşılamasın). */
    public function recentCountByIp(string $ip, int $minutes = 10): int
    {
        $ip = substr(trim($ip), 0, 45);
        if ($ip === '') {
            return 0;
        }
        try {
            $st = $this->db->prepare("
                SELECT COUNT(*) FROM bursluluk_applications
                WHERE ip_address = ? AND created_at > (NOW() - INTERVAL " . max(1, $minutes) . " MINUTE)
            ");
            $st->execute([$ip]);
            return (int) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function updateSession(int $id, string $newSession): bool
    {
        $newSession = mb_substr(trim($newSession), 0, 120, 'UTF-8');
        if ($newSession === '') {
            return false;
        }
        if ($this->isRoomsReady()) {
            $st = $this->db->prepare("
                UPDATE bursluluk_applications
                SET seans = ?, room_id = NULL, seat_no = NULL, updated_at = NOW()
                WHERE id = ? AND status NOT IN ('iptal', 'sinava_girdi') AND COALESCE(seans, '') <> ?
            ");
        } else {
            $st = $this->db->prepare("
                UPDATE bursluluk_applications
                SET seans = ?, updated_at = NOW()
                WHERE id = ? AND status NOT IN ('iptal', 'sinava_girdi') AND COALESCE(seans, '') <> ?
            ");
        }
        $st->execute([$newSession, $id, $newSession]);
        return $st->rowCount() > 0;
    }

    public function findById(int $id): ?array
    {
        $st = $this->db->prepare($this->baseSelectSql() . " WHERE a.id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByAppNo(string $appNo): ?array
    {
        $st = $this->db->prepare($this->baseSelectSql() . " WHERE a.application_no = ? LIMIT 1");
        $st->execute([strtoupper(trim($appNo))]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Kayıtlı veli veya öğrenci telefonu verilen telefonla eşleşiyor mu? (rakam bazlı) */
    public static function phoneMatches(array $app, string $rawPhone): bool
    {
        $in = Phone::normalize($rawPhone);
        if ($in === null) {
            return false;
        }
        foreach (['veli_telefon', 'ogrenci_telefon'] as $col) {
            $stored = (string) Phone::normalize((string) ($app[$col] ?? ''));
            if ($stored !== '' && hash_equals($stored, $in)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Doğrulamalı sorgu: yalnızca TC Kimlik No veya Başvuru No (BTB-...) ile bulunur ve kayıtlı
     * veli/öğrenci telefonu eşleşmezse HİÇBİR sonuç dönmez (kayıt varlığı sızdırılmaz).
     */
    public function lookupVerified(string $query, string $phone): array
    {
        $q = trim($query);
        if ($q === '') {
            return [];
        }
        $row = null;
        if (stripos($q, 'BTB-') === 0) {
            $row = $this->findByAppNo($q);
        } else {
            $digits = preg_replace('/\D+/', '', $q);
            if (self::isValidTcNo($digits)) {
                $row = $this->findActiveByTcNo($digits);
            }
        }
        if (!$row || ($row['status'] ?? '') === 'iptal' || !self::phoneMatches($row, $phone)) {
            return [];
        }
        return [$row];
    }

    public function lookup(string $query): array
    {
        $q = trim($query);
        if ($q === '') {
            return [];
        }

        if (stripos($q, 'BTB-') === 0) {
            $row = $this->findByAppNo($q);
            return ($row && $row['status'] !== 'iptal') ? [$row] : [];
        }

        $digits = preg_replace('/\D+/', '', $q);
        if (strlen($digits) < 10) {
            return [];
        }

        $pv = Phone::eqParams($digits); // yeni (5XXXXXXXXX) + eski (05XXXXXXXXX) saklama biçimi
        $st = $this->db->prepare($this->baseSelectSql() . "
            WHERE (
                a.tc_no = ?
                OR REPLACE(REPLACE(REPLACE(REPLACE(a.veli_telefon, ' ', ''), '-', ''), '(', ''), ')', '') IN (?, ?)
                OR REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(a.ogrenci_telefon, ''), ' ', ''), '-', ''), '(', ''), ')', '') IN (?, ?)
            )
            AND a.status <> 'iptal'
            ORDER BY a.id DESC
            LIMIT 10
        ");
        $st->execute([$digits, $pv[0], $pv[1], $pv[0], $pv[1]]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
