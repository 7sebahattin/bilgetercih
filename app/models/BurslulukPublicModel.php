<?php
/**
 * BurslulukPublicModel
 * Halka açık https://bilgetercih.com/bursluluk yeni dönem başvuru, sorgulama
 * ve tekrar bilgi girmeden sınav günü/seans değiştirme işlemleri.
 * Ana veritabanındaki (derspros_bilgetercihcom) bursluluk_applications tablosunu kullanır.
 * Asla otomatik DDL çalıştırmaz; eski öğrenci veritabanından veri çekmez.
 */

require_once __DIR__ . '/../../core/Model.php';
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

    public function isTableReady(): bool
    {
        try {
            $stmt = $this->db->query("SHOW TABLES LIKE 'bursluluk_applications'");
            return $stmt && $stmt->fetchColumn() !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function getSettings(): array
    {
        $defaults = [
            'open'              => true,
            'title'             => 'Bilge Tercih Ücretsiz Bursluluk Sınavı',
            'date'              => 'Sınav 2 gün boyunca 4 seansta yapılacaktır. Size en uygun gün ve seansı seçebilirsiniz.',
            'deadline'          => '',
            'deadline_ts'       => null,
            'is_deadline_passed'=> false,
            'can_apply'         => true,
            'sessions'          => [
                '1. Gün — Cumartesi 10:00 (1. Seans)',
                '1. Gün — Cumartesi 14:00 (2. Seans)',
                '2. Gün — Pazar 10:00 (3. Seans)',
                '2. Gün — Pazar 14:00 (4. Seans)',
            ],
            'note'              => 'Sınav ücretsizdir. Sınav saatinden en az 20 dakika önce kimlik belgeniz ve sınav giriş kartınızla kurumumuzda hazır bulunmanız rica olunur.',
        ];

        try {
            $stmt = $this->db->query("
                SELECT setting_key, setting_value
                FROM system_settings
                WHERE setting_key IN (
                    'bursluluk_applications_open',
                    'bursluluk_exam_title',
                    'bursluluk_exam_date',
                    'bursluluk_application_deadline',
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
                if (!empty($clean)) {
                    $defaults['sessions'] = $clean;
                }
            }
            if (!empty(trim($map['bursluluk_exam_note'] ?? ''))) {
                $defaults['note'] = trim($map['bursluluk_exam_note']);
            }
        } catch (Throwable $e) {
            // Varsayılanlarla devam et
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

    public static function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw);
        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    public static function formatPhone(string $digits): string
    {
        $d = self::normalizePhone($digits);
        if (strlen($d) === 11 && str_starts_with($d, '0')) {
            return substr($d, 0, 4) . ' ' . substr($d, 4, 3) . ' ' . substr($d, 7, 2) . ' ' . substr($d, 9, 2);
        }
        return $digits;
    }

    public function findActiveByTcNo(string $tcNo): ?array
    {
        $st = $this->db->prepare("
            SELECT * FROM bursluluk_applications
            WHERE tc_no = ? AND status <> 'iptal'
            ORDER BY id DESC LIMIT 1
        ");
        $st->execute([$tcNo]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function createApplication(array $data): array
    {
        $year = date('Y');
        $nextNum = 1;
        try {
            $maxId = (int) $this->db->query("SELECT COALESCE(MAX(id), 0) FROM bursluluk_applications")->fetchColumn();
            $nextNum = $maxId + 1;
        } catch (Throwable $e) {
            $nextNum = random_int(100, 999);
        }

        $sql = "
            INSERT INTO bursluluk_applications
                (application_no, ad_soyad, tc_no, sinif, okul_adi, ogrenci_telefon,
                 veli_ad_soyad, veli_telefon, seans, notlar, kvkk_onay, status, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'yeni', ?)
        ";
        $stmt = $this->db->prepare($sql);

        $appNo = '';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $suffix = $attempt === 0
                ? str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT)
                : str_pad((string) ($nextNum + random_int(1, 999)), 4, '0', STR_PAD_LEFT);
            $appNo = "BTB-{$year}-{$suffix}";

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
                if ($e->getCode() !== '23000' || $attempt === 4) {
                    throw $e;
                }
            }
        }

        $id = (int) $this->db->lastInsertId();
        TermIsolation::stamp($this->db, 'bursluluk_applications', $id, TermIsolation::termForDate($this->db));
        $row = $this->findById($id);
        return $row ?: array_merge($data, ['id' => $id, 'application_no' => $appNo, 'created_at' => date('Y-m-d H:i:s')]);
    }

    public function updateSession(int $id, string $newSession): ?array
    {
        $st = $this->db->prepare("
            UPDATE bursluluk_applications
            SET seans = ?, updated_at = NOW()
            WHERE id = ? AND status NOT IN ('iptal', 'sinava_girdi')
        ");
        $st->execute([$newSession, $id]);
        return $this->findById($id);
    }

    public function findById(int $id): ?array
    {
        $st = $this->db->prepare("SELECT * FROM bursluluk_applications WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByAppNo(string $appNo): ?array
    {
        $st = $this->db->prepare("SELECT * FROM bursluluk_applications WHERE application_no = ? LIMIT 1");
        $st->execute([strtoupper(trim($appNo))]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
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

        $phoneNorm = self::normalizePhone($digits);
        $st = $this->db->prepare("
            SELECT * FROM bursluluk_applications
            WHERE (
                tc_no = ?
                OR REPLACE(REPLACE(REPLACE(REPLACE(veli_telefon, ' ', ''), '-', ''), '(', ''), ')', '') = ?
                OR REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(ogrenci_telefon, ''), ' ', ''), '-', ''), '(', ''), ')', '') = ?
            )
            AND status <> 'iptal'
            ORDER BY id DESC
            LIMIT 10
        ");
        $st->execute([$digits, $phoneNorm, $phoneNorm]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
