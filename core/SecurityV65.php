<?php
/**
 * SecurityV65 — migrasyon kartı «security_v65» (Süper Admin → Migrasyon Merkezi).
 *
 * 1) «Beni hatırla» kayıtları (user_sessions.session_token) düz metinden özete çevrilir:
 *    'h$' + SHA-256(jeton). Çerezdeki jeton değişmez, kullanıcılar oturumda kalır.
 *    Önekli kayıtlara dokunulmaz → tekrar çalıştırılabilir. Süresi dolmuş kayıtlar silinir.
 * 2) Eskiden sayfa açılışında (GET) oluşturulan yks_content tablosu burada kurulur
 *    (WebsiteController artık DDL çalıştırmaz).
 *
 * Kod kendiliğinden veri değiştirmez: kart çalışana kadar eski düz kayıtlar girişte okunur ve
 * ilk kullanımda özete çevrilir (Auth::rememberLookup).
 */
final class SecurityV65
{
    public static function yksTableSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS yks_content (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            type       ENUM('blog_kart','alinti') NOT NULL DEFAULT 'blog_kart',
            title      VARCHAR(300) NOT NULL DEFAULT '',
            body       TEXT NOT NULL,
            sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            is_active  TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    /** Özete çevrilmemiş «Beni hatırla» kaydı WHERE parçası (önek LIKE'ta özel karakter içermez). */
    public static function legacyTokenWhere(): string
    {
        return "session_token IS NOT NULL AND session_token <> '' AND session_token NOT LIKE '" . Auth::REMEMBER_PREFIX . "%'";
    }

    /** @return array{sessions_table:bool, legacy_tokens:int, yks_table:bool, ready:bool} */
    public static function inspect(\PDO $db): array
    {
        $sessions = SchemaCache::tableExists($db, 'user_sessions');
        $legacy   = 0;
        if ($sessions) {
            try {
                $legacy = (int) $db->query("SELECT COUNT(*) FROM user_sessions WHERE " . self::legacyTokenWhere())->fetchColumn();
            } catch (\Throwable $e) {
                $legacy = 0;
            }
        }
        $yks = SchemaCache::tableExists($db, 'yks_content');
        return [
            'sessions_table' => $sessions,
            'legacy_tokens'  => $legacy,
            'yks_table'      => $yks,
            'ready'          => $legacy === 0 && $yks,
        ];
    }

    public static function apply(\PDO $db): string
    {
        $notes = [];
        if (SchemaCache::tableExists($db, 'user_sessions')) {
            $expired = $db->exec("DELETE FROM user_sessions WHERE expires_at IS NOT NULL AND expires_at < NOW()");
            $hashed  = $db->exec(
                "UPDATE user_sessions SET session_token = CONCAT('" . Auth::REMEMBER_PREFIX . "', SHA2(session_token, 256)) WHERE "
                . self::legacyTokenWhere()
            );
            $notes[] = (int) $hashed . ' «Beni hatırla» kaydı özete çevrildi';
            if ((int) $expired > 0) {
                $notes[] = (int) $expired . ' süresi dolmuş kayıt silindi';
            }
        } else {
            $notes[] = 'user_sessions tablosu yok (atlandı)';
        }

        $hadYks = SchemaCache::tableExists($db, 'yks_content');
        $db->exec(self::yksTableSql());
        $notes[] = $hadYks ? 'yks_content tablosu zaten vardı' : 'yks_content tablosu oluşturuldu';

        if (method_exists('SchemaCache', 'forget')) {
            SchemaCache::forget();
        }
        return implode('; ', $notes) . '.';
    }
}
