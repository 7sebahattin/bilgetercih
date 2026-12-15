<?php
/**
 * AuditService — Merkezi Denetim Günlüğü (Audit Log) Servisi
 *
 * Uygulama genelindeki kritik aksiyonları `audit_logs` tablosuna kaydeder.
 * Eski/yeni veri farklarında hassas alanları maskeler ve DB migrasyonu
 * henüz çalıştırılmamış ortamlarda temel sütunlara otomatik fallback yapar.
 */
class AuditService
{
    /** Tam anahtar eşleşmesinde (case-insensitive) maskelenecek hassas alanlar */
    private const EXACT_SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'token',
        '_csrf_token',
        'secret',
        'pass',
    ];

    /** @var array<string, int>|null Request-scope audit_logs sütun önbelleği */
    private static ?array $columnsCache = null;

    /**
     * Denetim günlüğüne kayıt ekler. Hiçbir koşulda istisna fırlatıp uygulama akışını bozmaz.
     */
    public static function log(
        string  $action,
        string  $module,
        ?string $targetType = null,
        ?int    $targetId   = null,
        ?array  $oldData    = null,
        ?array  $newData    = null
    ): void {
        try {
            $db = Database::getInstance()->getConnection();

            $userId         = !empty($_SESSION['auth']['id']) ? (int) $_SESSION['auth']['id'] : null;
            $roleName       = isset($_SESSION['auth']['role_name']) ? (string) $_SESSION['auth']['role_name'] : null;
            $impersonatedBy = !empty($_SESSION['impersonator']['id']) ? (int) $_SESSION['impersonator']['id'] : null;
            $ipAddress      = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
            $userAgent      = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
            $safeTargetType = $targetType !== null ? mb_substr($targetType, 0, 100) : null;

            $cols = self::getColumns($db);

            $insertCols = ['user_id', 'role_name', 'action', 'module', 'target_type', 'ip_address', 'user_agent'];
            $insertVals = [$userId, $roleName, $action, $module, $safeTargetType, $ipAddress, $userAgent];

            $hasExtended = false;
            if (isset($cols['target_id'])) {
                $insertCols[] = 'target_id';
                $insertVals[] = $targetId;
                $hasExtended  = true;
            }
            if (isset($cols['old_values'])) {
                $insertCols[] = 'old_values';
                $insertVals[] = $oldData !== null ? self::encodePayload($oldData) : null;
                $hasExtended  = true;
            }
            if (isset($cols['new_values'])) {
                $insertCols[] = 'new_values';
                $insertVals[] = $newData !== null ? self::encodePayload($newData) : null;
                $hasExtended  = true;
            }
            if (isset($cols['impersonated_by'])) {
                $insertCols[] = 'impersonated_by';
                $insertVals[] = $impersonatedBy;
                $hasExtended  = true;
            }

            try {
                self::executeInsert($db, $insertCols, $insertVals);
            } catch (\PDOException $e) {
                // Genişletilmiş kolonlarda şema uyumsuzluğu varsa temel kolonlara fallback yap
                if ($hasExtended) {
                    self::$columnsCache = null;
                    self::executeInsert(
                        $db,
                        ['user_id', 'role_name', 'action', 'module', 'target_type', 'ip_address', 'user_agent'],
                        [$userId, $roleName, $action, $module, $safeTargetType, $ipAddress, $userAgent]
                    );
                } else {
                    throw $e;
                }
            }
        } catch (\Throwable $e) {
            error_log('AuditService::log error: ' . $e->getMessage());
        }
    }

    /**
     * Dizi içindeki hassas anahtarları özyinelemeli olarak '[MASKED]' ile değiştirir.
     */
    public static function maskSensitive(array $data): array
    {
        $masked = [];
        foreach ($data as $key => $value) {
            $lowerKey    = strtolower((string) $key);
            $isSensitive = in_array($lowerKey, self::EXACT_SENSITIVE_KEYS, true)
                || str_contains($lowerKey, 'password')
                || str_contains($lowerKey, 'secret')
                || str_ends_with($lowerKey, '_token');

            $isTcKey = in_array($lowerKey, ['tc_no', 'tc', 'tc_kimlik'], true);

            if ($isSensitive) {
                $masked[$key] = '[MASKED]';
            } elseif ($isTcKey && (is_string($value) || is_int($value))) {
                $rawTc = trim((string) $value);
                if ($rawTc === '') {
                    $masked[$key] = $value;
                } elseif (function_exists('mask_tc')) {
                    $masked[$key] = mask_tc($rawTc);
                } else {
                    $d = preg_replace('/\D+/', '', $rawTc);
                    $masked[$key] = strlen($d) >= 6
                        ? substr($d, 0, 3) . str_repeat('*', strlen($d) - 5) . substr($d, -2)
                        : str_repeat('*', strlen($d));
                }
            } elseif (is_array($value)) {
                $masked[$key] = self::maskSensitive($value);
            } else {
                $masked[$key] = $value;
            }
        }
        return $masked;
    }

    /**
     * Migrasyon sonrası sütun önbelleğini temizler.
     */
    public static function flushColumnCache(): void
    {
        self::$columnsCache = null;
    }

    private static function getColumns(\PDO $db): array
    {
        if (self::$columnsCache !== null) {
            return self::$columnsCache;
        }

        try {
            $rows = $db->query('SHOW COLUMNS FROM audit_logs')->fetchAll(\PDO::FETCH_COLUMN);
            self::$columnsCache = is_array($rows) ? array_flip($rows) : [];
        } catch (\Throwable $e) {
            self::$columnsCache = [];
        }

        return self::$columnsCache;
    }

    private static function executeInsert(\PDO $db, array $columns, array $values): void
    {
        $colSql       = implode(', ', $columns);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $stmt         = $db->prepare("INSERT INTO audit_logs ({$colSql}) VALUES ({$placeholders})");
        $stmt->execute($values);
    }

    private static function encodePayload(array $data): ?string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode(self::maskSensitive($data), $flags);
        return $json !== false ? $json : null;
    }
}
