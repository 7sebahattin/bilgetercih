<?php
require_once __DIR__ . '/AnnouncementTargets.php';
require_once __DIR__ . '/SmsTemplates.php';

/**
 * OnburoSetup — migrasyon kartı `onburo` (v95, kullanıcı kararı).
 *
 * «Muhasebe» rolünün görünen adı «Önbüro» olur (kod adı roles.name = 'muhasebe' DEĞİŞMEZ), Önbüro günlük işlerin
 * hepsine yetkili olur, SİLME ve İPTAL yetkileri Önbüro'dan alınır, müdürde (yonetici) bulunur. Ayrıca çok hedefli duyuru
 * kolonları ve hazır SMS şablonları eklenir. Kayıt silmez, tekrar çalıştırılabilir.
 */
final class OnburoSetup
{
    public const ROLE  = 'muhasebe';
    public const LABEL = 'Önbüro';

    /**
     * Kendiliğinden AÇILMAYAN yetkiler: maaş, ayarlar, kasa denetimi (kendi kasasını teslim alma, kapanmış günü açma),
     * gizli rehberlik notu ve önce temizleyip yükleyebilen bursluluk Excel'i. Var olan ataması da kaldırılmaz.
     */
    public const LEAVE_AS_IS = [
        'salaries_read', 'salaries_create', 'salaries_update',
        'settings_read', 'settings_create', 'settings_update', 'settings_rollover',
        'finance_settings', 'sms_settings', 'guidance_confidential', 'bursluluk_import',
        'finance_cash_handover', 'finance_cash_month', 'finance_cash_reopen',
    ];

    /** Silme sayılan yetki mi? Tahsilat iptali de geri alınmaz bir silme sayılır. */
    public static function isDelete(string $slug): bool
    {
        return str_ends_with($slug, '_delete') || $slug === 'finance_payment_void';
    }

    /** Müdürde olması gereken silme yetkileri (ekranı olanlar). @return string[] */
    public static function deleteList(): array
    {
        return array_values(array_filter(self::staffSlugs(), [self::class, 'isDelete']));
    }

    /** Önbüro'ya verilecek yetkiler. @return string[] */
    public static function grantList(): array
    {
        return array_values(array_filter(self::staffSlugs(),
            static fn (string $s): bool => !self::isDelete($s) && !in_array($s, self::LEAVE_AS_IS, true)));
    }

    /** Personel ekranında gerçekten iş yapan yetkiler. @return string[] */
    private static function staffSlugs(): array
    {
        return array_keys(array_filter(PermissionCatalog::EFFECTIVE, static fn (array $l): bool => in_array('yonetici', $l, true)));
    }

    /** Rol adı, yetki dağıtımı ve hazır şablonlar BİR KEZ uygulanır: Süper Admin sonradan değiştirirse kart geri almaz. */
    public const DONE_KEY = 'rbac_v95_onburo';
    public const SMS_KEY  = 'sms_v95_templates';

    private static function done(\PDO $db, string $key): bool
    {
        $st = $db->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
        $st->execute([$key]);
        return $st->fetchColumn() === '1';
    }

    private static function markDone(\PDO $db, string $key): void
    {
        $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, '1') ON DUPLICATE KEY UPDATE setting_value = '1'")
            ->execute([$key]);
    }

    /** @return string[] eksik adımlar (yalnız okur) */
    public static function missing(\PDO $db): array
    {
        $out = [];
        try {
            if (!self::done($db, self::DONE_KEY)) {
                $out[] = 'rol adı ve yetkiler';
            }
            if (!self::done($db, self::SMS_KEY)) {
                $out[] = 'hazır SMS şablonları';
            }
            if (array_intersect(PermissionCatalog::missing($db), ['dp_delete', 'sms_delete'])) {
                $out[] = 'yeni silme yetkileri';
            }
            if (!AnnouncementTargets::ready($db)) {
                $out[] = 'duyuru hedefleri';
            }
        } catch (\Throwable $e) {
            $out[] = 'durum okunamadı';
        }
        return $out;
    }

    public static function apply(\PDO $db): string
    {
        $cols  = AnnouncementTargets::applySchema($db); // DDL önce: transaction'ı keser
        $perms = PermissionCatalog::syncMissing($db);
        $msg   = ["{$perms} yeni yetki, {$cols} duyuru kolonu eklendi"];

        if (self::done($db, self::SMS_KEY)) {
            $msg[] = 'hazır SMS şablonları daha önce eklenmişti';
        } else {
            $n = SmsTemplates::seed($db);
            self::markDone($db, self::SMS_KEY);
            $msg[] = "{$n} hazır SMS şablonu eklendi";
        }

        if (self::done($db, self::DONE_KEY)) {
            $msg[] = 'rol ve yetkiler daha önce ayarlanmıştı, değiştirilmedi';
            return implode('; ', $msg) . '.';
        }

        $db->beginTransaction();
        try {
            $db->prepare('UPDATE roles SET label = ? WHERE name = ?')->execute([self::LABEL, self::ROLE]);

            $grant = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r JOIN permissions p ON CONCAT(p.module, '_', p.action) = ? WHERE r.name = ?");
            $given = 0;
            foreach (self::grantList() as $slug) {
                $grant->execute([$slug, self::ROLE]);
                $given += $grant->rowCount();
            }
            foreach (self::deleteList() as $slug) {
                $grant->execute([$slug, 'yonetici']);
            }
            $rm = $db->prepare("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
                WHERE r.name = ? AND (p.action = 'delete' OR (p.module = 'finance' AND p.action = 'payment_void'))");
            $rm->execute([self::ROLE]);
            $removed = $rm->rowCount();
            self::markDone($db, self::DONE_KEY);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        $msg[] = 'rol adı «' . self::LABEL . "» oldu, Önbüro'ya {$given} yetki verildi, {$removed} silme/iptal yetkisi kaldırıldı ve müdüre verildi";
        return implode('; ', $msg) . '.';
    }
}
