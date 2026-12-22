<?php
/**
 * BurslulukCheckin — Bursluluk Karekod Okutma & Sınav Giriş Sistemi yardımcıları.
 *
 * Saf karar mantığı (karekod/kod/TC ayrıştırma, giriş uygunluk kararı) ve
 * `bursluluk_applications` tablosu için idempotent migrasyon kartı (`bursluluk_checkin`).
 *
 * Ek kolonlar (migrasyon çalışana kadar zorunlu değil — kolonlar yokken sistem
 * mevcut `status = 'sinava_girdi'` ve `updated_at` ile eksiksiz çalışır):
 *   - checked_in_at  DATETIME NULL
 *   - checked_in_by  INT NULL
 *   - checkin_method VARCHAR(16) NULL   ('qr' | 'kod' | 'tc')
 *   - INDEX idx_ba_checkin (checked_in_at)
 */

require_once __DIR__ . '/SchemaCache.php';
require_once __DIR__ . '/../app/models/BurslulukPublicModel.php';

final class BurslulukCheckin
{
    public const TABLE = 'bursluluk_applications';

    public const COLUMNS = [
        'checked_in_at'  => 'DATETIME NULL',
        'checked_in_by'  => 'INT NULL',
        'checkin_method' => 'VARCHAR(16) NULL',
    ];

    public const INDEX_NAME = 'idx_ba_checkin';

    public const METHOD_LABELS = [
        'qr'  => 'QR',
        'kod' => 'Kod',
        'tc'  => 'TC',
    ];

    /**
     * Giriş kayıt kolonlarının üçü de mevcut mu? (SchemaCache önbellekli)
     */
    public static function has(\PDO $db): bool
    {
        return SchemaCache::columnExists($db, self::TABLE, 'checked_in_at')
            && SchemaCache::columnExists($db, self::TABLE, 'checked_in_by')
            && SchemaCache::columnExists($db, self::TABLE, 'checkin_method');
    }

    /**
     * Migrasyon durumu: tablo, kolonlar ve indeks kontrolü.
     *
     * @return array{table:bool, checked_in_at:bool, checked_in_by:bool, checkin_method:bool, idx_ba_checkin:bool}
     */
    public static function inspect(\PDO $db): array
    {
        $table          = SchemaCache::tableExists($db, self::TABLE);
        $checkedInAt    = $table && SchemaCache::columnExists($db, self::TABLE, 'checked_in_at');
        $checkedInBy    = $table && SchemaCache::columnExists($db, self::TABLE, 'checked_in_by');
        $checkinMethod  = $table && SchemaCache::columnExists($db, self::TABLE, 'checkin_method');
        $hasIndex       = false;

        if ($table) {
            try {
                $st = $db->prepare(
                    'SELECT COUNT(*) FROM information_schema.STATISTICS '
                    . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
                );
                $st->execute([self::TABLE, self::INDEX_NAME]);
                $hasIndex = (int) $st->fetchColumn() > 0;
            } catch (\Throwable $e) {
                $hasIndex = false;
            }
        }

        return [
            'table'          => $table,
            'checked_in_at'  => $checkedInAt,
            'checked_in_by'  => $checkedInBy,
            'checkin_method' => $checkinMethod,
            'idx_ba_checkin' => $hasIndex,
        ];
    }

    /** Tüm kolonlar ve indeks mevcut mu? */
    public static function isApplied(array $s): bool
    {
        return !empty($s['table'])
            && !empty($s['checked_in_at'])
            && !empty($s['checked_in_by'])
            && !empty($s['checkin_method'])
            && !empty($s['idx_ba_checkin']);
    }

    /** Migrasyon kartı özet açıklaması. */
    public static function describe(array $s): string
    {
        if (self::isApplied($s)) {
            return 'checked_in_at, checked_in_by, checkin_method kolonları ve idx_ba_checkin indeksi hazır.';
        }
        if (empty($s['table'])) {
            return 'Eksik: bursluluk_applications tablosu (önce Kart 7 çalıştırılmalı).';
        }
        $missing = [];
        foreach (array_keys(self::COLUMNS) as $col) {
            if (empty($s[$col])) {
                $missing[] = $col . ' kolonu';
            }
        }
        if (empty($s['idx_ba_checkin'])) {
            $missing[] = self::INDEX_NAME . ' indeksi';
        }
        return 'Eksik: ' . implode(', ', $missing) . '.';
    }

    /**
     * Süper Admin Migrasyon Merkezi kartı (`bursluluk_checkin`) uygulayıcısı.
     * Yalnızca Süper Admin tarafından elle tetiklenir; GET isteğinde çağrılmaz.
     *
     * @return array{ok:bool, added:list<string>, message:string}
     */
    public static function apply(\PDO $db): array
    {
        SchemaCache::forget();

        if (!SchemaCache::tableExists($db, self::TABLE)) {
            return [
                'ok'      => false,
                'added'   => [],
                'message' => 'bursluluk_applications tablosu bulunamadı. Önce Kart 7 (Online Bursluluk Başvuru Sistemi) migrasyonunu çalıştırın.',
            ];
        }

        $added = [];
        $after = 'status';
        foreach (self::COLUMNS as $col => $ddl) {
            if (!SchemaCache::columnExists($db, self::TABLE, $col)) {
                $db->exec("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `{$col}` {$ddl} AFTER `{$after}`");
                $added[] = $col . ' kolonu';
            }
            $after = $col;
        }

        $idxCheck = $db->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
        );
        $idxCheck->execute([self::TABLE, self::INDEX_NAME]);
        if ((int) $idxCheck->fetchColumn() === 0) {
            $db->exec("ALTER TABLE `" . self::TABLE . "` ADD INDEX `" . self::INDEX_NAME . "` (`checked_in_at`)");
            $added[] = self::INDEX_NAME . ' indeksi';
        }

        SchemaCache::forget();

        return [
            'ok'      => true,
            'added'   => $added,
            'message' => $added !== []
                ? 'Eklendi: ' . implode(', ', $added) . '.'
                : 'Karekod giriş kolonları ve indeksi zaten mevcut.',
        ];
    }

    /**
     * Karekod URL'si, başvuru kodu (`BTB-...`) veya 11 haneli TC Kimlik No girdisini ayrıştırır.
     * Saf fonksiyondur; veritabanı gerektirmez.
     *
     * @return array{type:string, value:string, error:?string}
     */
    public static function parseScanInput(string $raw): array
    {
        $input = trim((string) preg_replace('/[\r\n\t]+/', '', $raw));
        if ($input === '') {
            return [
                'type'  => 'invalid',
                'value' => '',
                'error' => 'Karekod, Başvuru No veya 11 haneli TC Kimlik No girin.',
            ];
        }

        // 1) URL veya query string içindeki kod=BTB-... parametresi
        if (preg_match('/(?:[?&]|^)kod=([^&#\s]+)/i', $input, $m)) {
            $code = self::asciiUpper(trim(rawurldecode($m[1])));
            if (preg_match('/^BTB-[A-Z0-9\-]{6,20}$/', $code)) {
                return [
                    'type'  => 'qr',
                    'value' => $code,
                    'error' => null,
                ];
            }
            return [
                'type'  => 'invalid',
                'value' => '',
                'error' => 'Geçersiz giriş. Karekod okutun, BTB-... başvuru no ya da 11 haneli TC Kimlik No yazın.',
            ];
        }

        // 2) Doğrudan BTB-... başvuru numarası
        $upper = self::asciiUpper($input);
        if (str_starts_with($upper, 'BTB-')) {
            if (preg_match('/^BTB-[A-Z0-9\-]{6,20}$/', $upper)) {
                return [
                    'type'  => 'kod',
                    'value' => $upper,
                    'error' => null,
                ];
            }
            return [
                'type'  => 'invalid',
                'value' => '',
                'error' => 'Geçersiz giriş. Karekod okutun, BTB-... başvuru no ya da 11 haneli TC Kimlik No yazın.',
            ];
        }

        // 3) Yalnızca rakam (boşluk/tire toleranslı) 11 hane → TC Kimlik No doğrulama
        if (preg_match('/^[\d\s\-]+$/', $input)) {
            $digits = (string) preg_replace('/\D+/', '', $input);
            if (strlen($digits) === 11) {
                if (BurslulukPublicModel::isValidTcNo($digits)) {
                    return [
                        'type'  => 'tc',
                        'value' => $digits,
                        'error' => null,
                    ];
                }
                return [
                    'type'  => 'invalid',
                    'value' => $digits,
                    'error' => 'Geçersiz TC Kimlik No. Lütfen 11 haneli numarayı kontrol edin.',
                ];
            }
        }

        return [
            'type'  => 'invalid',
            'value' => '',
            'error' => 'Geçersiz giriş. Karekod okutun, BTB-... başvuru no ya da 11 haneli TC Kimlik No yazın.',
        ];
    }

    /**
     * Başvuru kaydı ve aktif seçili seansa göre sınav giriş kararını döndürür.
     * Saf fonksiyondur; veritabanı gerektirmez.
     *
     * @param  array<string,mixed> $app
     * @return array{decision:string, can_confirm:bool, needs_force:bool, tone:string, title:string, message:string}
     */
    public static function evaluateEntry(array $app, string $selectedSession = '', bool $forceSession = false): array
    {
        $status          = (string) ($app['status'] ?? '');
        $appSeans        = trim((string) ($app['seans'] ?? ''));
        $selectedSession = trim($selectedSession);

        if ($status === 'iptal') {
            return [
                'decision'    => 'cancelled',
                'can_confirm' => false,
                'needs_force' => false,
                'tone'        => 'danger',
                'title'       => 'İptal Edilmiş Başvuru',
                'message'     => 'Bu başvuru iptal edildiği için sınava giriş yapılamaz.',
            ];
        }

        if ($status === 'sinava_girdi') {
            return [
                'decision'    => 'already',
                'can_confirm' => false,
                'needs_force' => false,
                'tone'        => 'info',
                'title'       => 'Zaten Giriş Yapıldı',
                'message'     => 'Bu öğrenci için sınava giriş kaydı daha önce oluşturulmuş.',
            ];
        }

        if (!empty($app['is_internal']) && $appSeans === '' && !$forceSession) {
            return [
                'decision'    => 'no_session',
                'can_confirm' => true,
                'needs_force' => true,
                'tone'        => 'warning',
                'title'       => 'Seans Atanmamış (Kurum Öğrencisi)',
                'message'     => 'Bu kurum içi öğrencinin henüz seans ataması yapılmamış. Yine de girişi onaylayabilirsiniz.',
            ];
        }

        if ($selectedSession !== '' && $appSeans !== $selectedSession && !$forceSession) {
            return [
                'decision'    => 'session_mismatch',
                'can_confirm' => true,
                'needs_force' => true,
                'tone'        => 'warning',
                'title'       => 'Farklı Seans Uyarısı',
                'message'     => 'Öğrencinin kayıtlı seansı seçili seanstan farklı. Yine de girişi onaylamak için onay düğmesine basın.',
            ];
        }

        return [
            'decision'    => 'allow',
            'can_confirm' => true,
            'needs_force' => false,
            'tone'        => 'success',
            'title'       => 'Girişe Hazır',
            'message'     => 'Öğrenci sınava giriş için uygundur.',
        ];
    }

    /** Giriş yöntemini insan okunur kısa etikete çevirir. */
    public static function methodLabel(?string $method): string
    {
        $m = strtolower(trim((string) ($method ?? '')));
        return self::METHOD_LABELS[$m] ?? '-';
    }

    /** ASCII kod alanları (BTB-...) için Türkçe locale'den etkilenmeyen büyük harf çevrimi. */
    private static function asciiUpper(string $value): string
    {
        return strtr($value, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }
}
