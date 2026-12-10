<?php
/**
 * BurslulukPublicModel
 * Halka açık https://bilgetercih.com/bursluluk başvuru ve sorgulama işlemleri.
 * Ana veritabanındaki (derspros_bilgetercihcom) bursluluk_applications tablosunu kullanır.
 * Asla otomatik DDL çalıştırmaz; tablo yoksa güvenli fallback döner.
 */

require_once __DIR__ . '/../../core/Model.php';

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
            'open'     => true,
            'title'    => 'Bilge Tercih Ücretsiz Bursluluk Sınavı',
            'date'     => 'Sınav tarihi seçtiğiniz oturuma göre kurumumuz tarafından SMS/telefon ile teyit edilecektir.',
            'sessions' => [
                'Cumartesi 10:00 (1. Oturum)',
                'Cumartesi 14:00 (2. Oturum)',
                'Pazar 10:00 (3. Oturum)',
                'Pazar 14:00 (4. Oturum)',
            ],
            'note'     => 'Sınav ücretsizdir. Sınav saatinden en az 20 dakika önce kimlik belgeniz ve sınav giriş kartınızla kurumumuzda hazır bulunmanız rica olunur.',
        ];

        try {
            $stmt = $this->db->query("
                SELECT setting_key, setting_value
                FROM system_settings
                WHERE setting_key IN (
                    'bursluluk_applications_open',
                    'bursluluk_exam_title',
                    'bursluluk_exam_date',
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

        return $defaults;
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

    public static function normalizeNameKey(string $name): string
    {
        $upper = mb_strtoupper(trim($name), 'UTF-8');
        $ascii = strtr($upper, [
            'Ç' => 'C', 'Ğ' => 'G', 'İ' => 'I', 'I' => 'I',
            'Ö' => 'O', 'Ş' => 'S', 'Ü' => 'U',
        ]);
        return preg_replace('/\s+/', ' ', $ascii) ?? $ascii;
    }

    public function findDuplicate(string $adSoyad, string $veliTelNormalized, ?string $tcNo): ?array
    {
        if ($tcNo !== null && $tcNo !== '') {
            $st = $this->db->prepare("
                SELECT * FROM bursluluk_applications
                WHERE tc_no = ? AND status <> 'iptal'
                ORDER BY id DESC LIMIT 1
            ");
            $st->execute([$tcNo]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
        }

        if ($veliTelNormalized !== '') {
            $targetKey = self::normalizeNameKey($adSoyad);
            $st = $this->db->prepare("
                SELECT * FROM bursluluk_applications
                WHERE REPLACE(REPLACE(REPLACE(REPLACE(veli_telefon, ' ', ''), '-', ''), '(', ''), ')', '') = ?
                  AND status <> 'iptal'
                ORDER BY id DESC
                LIMIT 10
            ");
            $st->execute([$veliTelNormalized]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (self::normalizeNameKey((string) $row['ad_soyad']) === $targetKey) {
                    return $row;
                }
            }
        }

        return null;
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
                    $data['tc_no'] ?: null,
                    $data['sinif'],
                    $data['okul_adi'] ?: null,
                    $data['ogrenci_telefon'] ?: null,
                    $data['veli_ad_soyad'],
                    $data['veli_telefon'],
                    $data['seans'] ?: null,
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
        $row = $this->findById($id);
        return $row ?: array_merge($data, ['id' => $id, 'application_no' => $appNo, 'created_at' => date('Y-m-d H:i:s')]);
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

        // Başvuru numarası (BTB-...)
        if (stripos($q, 'BTB-') === 0) {
            $row = $this->findByAppNo($q);
            return $row ? [$row] : [];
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
