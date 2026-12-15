<?php
/**
 * PermissionCatalog — Merkezi Yetki Kataloğu, Türkçe Etiketler ve Varsayılan Dağıtım (v59)
 *
 * Roller & Yetkiler, Kullanıcı Yetki İstisnaları ve Migrasyon Merkezi tek kaynaktan beslenir.
 */
class PermissionCatalog
{
    public const SETTINGS_KEY = 'rbac_v59_defaults_applied';

    /** Modüllerin ekrandaki sırası ve Türkçe başlıkları */
    public const MODULE_LABELS = [
        'students'      => 'Öğrenci Yönetimi',
        'teachers'      => 'Öğretmenler',
        'classes'       => 'Sınıf / Şube Yönetimi',
        'schedule'      => 'Haftalık Ders Programı',
        'dp'            => 'Ders Programı Modülü',
        'etut'          => 'Birebir / Etüt',
        'attendance'    => 'Devamsızlık / Yoklama',
        'assignments'   => 'Ödevler',
        'exams'         => 'Sınavlar',
        'bursluluk'     => 'Bursluluk Sistemi',
        'guidance'      => 'Rehberlik',
        'finance'       => 'Finans & Tahsilat',
        'expenses'      => 'Giderler',
        'salaries'      => 'Maaşlar',
        'reports'       => 'Raporlar',
        'announcements' => 'Duyurular',
        'messages'      => 'Mesajlar',
        'sms'           => 'SMS / WhatsApp',
        'website'       => 'Web Sitesi',
        'users'         => 'Kullanıcı Yönetimi',
        'roles'         => 'Rol Yönetimi',
        'settings'      => 'Sistem Ayarları',
    ];

    /** Kullanıcı yetki istisnaları modalı için modül ikonları */
    public const MODULE_ICONS = [
        'students'      => '👤',
        'teachers'      => '👨‍🏫',
        'classes'       => '🏫',
        'schedule'      => '📅',
        'dp'            => '🗓️',
        'etut'          => '🎯',
        'attendance'    => '✅',
        'assignments'   => '📚',
        'exams'         => '📝',
        'bursluluk'     => '🎓',
        'guidance'      => '💙',
        'finance'       => '💰',
        'expenses'      => '🧾',
        'salaries'      => '💵',
        'reports'       => '📊',
        'announcements' => '📢',
        'messages'      => '✉️',
        'sms'           => '💬',
        'website'       => '🌐',
        'users'         => '👥',
        'roles'         => '🔒',
        'settings'      => '⚙️',
    ];

    /** Tüm aksiyon anahtarlarının Türkçe karşılıkları */
    public const ACTION_LABELS = [
        'read'           => 'Gör',
        'create'         => 'Ekle',
        'update'         => 'Düzenle',
        'delete'         => 'Sil',
        'export'         => 'Dışa Aktar',
        'import'         => 'Excel Yükle',
        'print'          => 'Yazdır',
        'convert'        => 'Kayda Aktar',
        'sms'            => 'SMS Gönder',
        'send'           => 'Gönder',
        'templates'      => 'Şablonlar',
        'confidential'   => 'Gizli Not',
        'receipt'        => 'Makbuz',
        'publish'        => 'Yayınla',
        'password_share' => 'Şifre Paylaş',
        'history'        => 'İşlem Geçmişi',
        'price_edit'     => 'Fiyat Değiştir',
        'payment_void'   => 'Tahsilat İptal',
        'refund'         => 'İade',
        'cash_close'     => 'Gün Sonu Kapat',
        'cash_reopen'    => 'Gün Sonu Aç',
        'close'          => 'Kayıt Kapat',
        'settings'       => 'Ayarlar',
    ];

    /** Standart 4 CRUD aksiyonlu modüller */
    private const CRUD_MODULES = [
        'students', 'teachers', 'classes', 'schedule', 'etut',
        'attendance', 'assignments', 'exams', 'bursluluk', 'guidance',
        'finance', 'expenses', 'salaries', 'reports', 'announcements',
        'messages', 'website', 'users', 'roles', 'settings',
    ];

    /** Ek / kritik sayfa içi buton yetkileri */
    private const EXTRA_PERMS = [
        ['students',   'export',         'Öğrenci Yönetimi — Excel Dışa Aktar'],
        ['students',   'import',         'Öğrenci Yönetimi — Excel İçe Aktar / Eşleştir'],
        ['teachers',   'password_share', 'Öğretmenler — Geçici Şifre Paylaş'],
        ['bursluluk',  'import',         'Bursluluk — Excel İçe Aktar'],
        ['bursluluk',  'export',         'Bursluluk — Başvuruları Dışa Aktar'],
        ['bursluluk',  'convert',        'Bursluluk — Kesin Kayda Çevir'],
        ['attendance', 'sms',            'Yoklama — Veliye SMS Gönder'],
        ['guidance',   'confidential',   'Rehberlik — Gizli Notları Gör'],
        ['finance',    'receipt',        'Finans — Makbuz Oluştur / Yazdır'],
        ['finance',    'close',          'Finans — Öğrenci Hesabı / Sözleşme Kapat'],
        ['finance',    'export',         'Finans — Kasa / Borçlu / Tahsilat Dışa Aktar'],
        ['reports',    'export',         'Raporlar — Dışa Aktar'],
        ['sms',        'read',           'SMS / WhatsApp — Logları Görüntüle'],
        ['sms',        'send',           'SMS / WhatsApp — Mesaj Gönder'],
        ['sms',        'templates',      'SMS / WhatsApp — Şablon Yönetimi'],
        ['sms',        'settings',       'SMS / WhatsApp — Sağlayıcı Ayarları'],
    ];

    /**
     * Yeni oluşturulan yetkiler için başlangıç rol atamaları.
     * Yalnızca yetki ilk kez eklendiğinde (veya v59 tek seferlik senkronizasyonunda) uygulanır.
     */
    public const NEW_PERM_DEFAULTS = [
        'students_export'         => ['yonetici'],
        'students_import'         => ['yonetici'],
        'teachers_read'           => ['yonetici'],
        'teachers_create'         => ['yonetici'],
        'teachers_update'         => ['yonetici'],
        'teachers_delete'         => ['yonetici'],
        'teachers_password_share' => ['yonetici'],
        'sms_read'                => ['yonetici'],
        'sms_send'                => ['yonetici'],
        'sms_templates'           => ['yonetici'],
        'sms_settings'            => ['yonetici'],
        'bursluluk_export'        => ['yonetici', 'kurucu', 'rehberlik'],
        'finance_receipt'         => ['yonetici', 'muhasebe'],
        'finance_close'           => ['yonetici', 'muhasebe'],
        'finance_export'          => ['yonetici', 'muhasebe', 'kurucu'],
        'reports_export'          => ['yonetici', 'muhasebe', 'kurucu'],
        'guidance_confidential'   => ['rehberlik'],
        'attendance_sms'          => ['yonetici'],
    ];

    /**
     * SQL ORDER BY FIELD(...) için sıralama listesi.
     */
    public static function actionOrderSql(): string
    {
        $ordered = array_keys(self::ACTION_LABELS);
        $quoted  = implode(',', array_map(static fn(string $a): string => "'" . $a . "'", $ordered));
        return "CASE WHEN FIELD(action,{$quoted}) = 0 THEN 999 ELSE FIELD(action,{$quoted}) END, action";
    }

    /**
     * Tüm standart + ek yetkileri [[module, action, label], ...] biçiminde döndürür.
     */
    public static function catalog(): array
    {
        $std = [
            'read'   => 'Görüntüle',
            'create' => 'Ekle',
            'update' => 'Düzenle',
            'delete' => 'Sil',
        ];
        $items = [];
        foreach (self::CRUD_MODULES as $mod) {
            $modLabel = self::MODULE_LABELS[$mod] ?? ucfirst($mod);
            foreach ($std as $act => $actLabel) {
                $items[] = [$mod, $act, "{$modLabel} — {$actLabel}"];
            }
        }
        foreach (self::EXTRA_PERMS as $extra) {
            $items[] = $extra;
        }
        return $items;
    }

    /**
     * permissions tablosundaki eksik satırları ekler (DML-only, try/catch korumalı).
     * Yeni eklenen yetkiler için varsayılan rollere atama yapar.
     *
     * @return int Eklenen yeni izin sayısı
     */
    public static function syncMissing(\PDO $db): int
    {
        $catalog = self::catalog();
        $existingSlugs = [];
        try {
            $existingSlugs = array_flip(
                $db->query("SELECT CONCAT(module, '_', action) FROM permissions")->fetchAll(\PDO::FETCH_COLUMN)
            );
        } catch (\Throwable $e) {
            return 0;
        }

        $roleIds = self::roleIdMap($db);
        $ins     = $db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES (?, ?, ?)");
        $find    = $db->prepare("SELECT id FROM permissions WHERE module = ? AND action = ? LIMIT 1");
        $grant   = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        $added   = 0;

        foreach ($catalog as [$mod, $act, $lbl]) {
            $slug = $mod . '_' . $act;
            if (isset($existingSlugs[$slug])) {
                continue;
            }
            try {
                $ins->execute([$mod, $act, $lbl]);
                if ($ins->rowCount() > 0) {
                    $added++;
                    $find->execute([$mod, $act]);
                    $pid = (int) ($find->fetchColumn() ?: 0);
                    if ($pid > 0 && !empty(self::NEW_PERM_DEFAULTS[$slug])) {
                        foreach (self::NEW_PERM_DEFAULTS[$slug] as $rName) {
                            if (!empty($roleIds[$rName])) {
                                $grant->execute([$roleIds[$rName], $pid]);
                            }
                        }
                    }
                }
                $existingSlugs[$slug] = true;
            } catch (\Throwable $e) {
                // Ön-migrasyon şemalarında ENUM uyuşmazlığı varsa atla
            }
        }

        return $added;
    }

    /**
     * Migrasyon kartı (full_permissions) tarafından çalıştırılır:
     * 1) permissions.module / action ENUM ise VARCHAR(50) yapar
     * 2) Tüm katalog izinlerini ekler (+ yeni eklenenlere varsayılan rol ataması)
     * 3) Tek seferlik v59 varsayılanlarını uygular (Etüt, Öğrenci/Veli portal, Kurucu, Öğretmen Bursluluk kapalı)
     */
    public static function applyMigration(\PDO $db): string
    {
        $notes = [];

        // 1. ENUM → VARCHAR(50) dönüşümü (eski kurulumlarla uyumluluk)
        foreach (['module', 'action'] as $colName) {
            try {
                $st = $db->prepare("
                    SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = ?
                ");
                $st->execute([$colName]);
                $col = $st->fetch(\PDO::FETCH_ASSOC);
                if ($col && strtolower((string) $col['DATA_TYPE']) === 'enum') {
                    $nullSql = ($col['IS_NULLABLE'] ?? '') === 'YES' ? 'NULL' : 'NOT NULL';
                    $db->exec("ALTER TABLE permissions MODIFY `{$colName}` VARCHAR(50) {$nullSql}");
                    $notes[] = "permissions.{$colName} VARCHAR(50) yapıldı";
                }
            } catch (\Throwable $e) {
            }
        }

        // 2. Eksik izinleri ekle
        $added = self::syncMissing($db);
        if ($added > 0) {
            $notes[] = "{$added} yeni izin kaydı eklendi";
        }

        // 3. Tek seferlik v59 rol varsayılanları
        if (!self::isV59DefaultsApplied($db)) {
            $roleIds = self::roleIdMap($db);
            $permIds = self::permIdMap($db);
            $grant   = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");

            $grantList = static function (string $roleName, array $slugs) use ($roleIds, $permIds, $grant): int {
                $rid = $roleIds[$roleName] ?? 0;
                if (!$rid) {
                    return 0;
                }
                $cnt = 0;
                foreach ($slugs as $slug) {
                    $pid = $permIds[$slug] ?? 0;
                    if ($pid) {
                        $grant->execute([$rid, $pid]);
                        if ($grant->rowCount() > 0) {
                            $cnt++;
                        }
                    }
                }
                return $cnt;
            };

            $grantedCount = 0;

            // 3a. Yeni yetkiler için varsayılan roller (izin daha önce eklenmiş ama atanmamışsa)
            foreach (self::NEW_PERM_DEFAULTS as $slug => $rolesForSlug) {
                $pid = $permIds[$slug] ?? 0;
                if (!$pid) {
                    continue;
                }
                $cntStmt = $db->prepare("SELECT COUNT(*) FROM role_permissions WHERE permission_id = ?");
                $cntStmt->execute([$pid]);
                if ((int) $cntStmt->fetchColumn() === 0) {
                    foreach ($rolesForSlug as $rName) {
                        $grantedCount += $grantList($rName, [$slug]);
                    }
                }
            }

            // 3b. Birebir / Etüt — mevcut davranışını koru (henüz kimseye atanmamışsa)
            $etutReadPid = $permIds['etut_read'] ?? 0;
            $etutAssigned = 0;
            if ($etutReadPid > 0) {
                $st = $db->prepare("SELECT COUNT(*) FROM role_permissions WHERE permission_id = ?");
                $st->execute([$etutReadPid]);
                $etutAssigned = (int) $st->fetchColumn();
            }
            if ($etutAssigned === 0) {
                $grantedCount += $grantList('yonetici',  ['etut_read', 'etut_create', 'etut_update', 'etut_delete']);
                $grantedCount += $grantList('ogretmen',  ['etut_read', 'etut_create', 'etut_update', 'etut_delete']);
                $grantedCount += $grantList('rehberlik', ['etut_read', 'etut_create', 'etut_update', 'etut_delete']);
                $grantedCount += $grantList('kurucu',    ['etut_read']);
                $grantedCount += $grantList('ogrenci',   ['etut_read', 'etut_create']);
                $grantedCount += $grantList('veli',      ['etut_read']);
            }

            // 3c. Öğrenci & Veli portal alt sayfaları (varsayılan açık)
            $grantedCount += $grantList('ogrenci', [
                'classes_read', 'schedule_read', 'attendance_read', 'assignments_read',
                'reports_read', 'guidance_read', 'announcements_read', 'messages_read', 'messages_create',
            ]);
            $grantedCount += $grantList('veli', [
                'students_read', 'schedule_read', 'attendance_read', 'guidance_read',
                'finance_read', 'announcements_read', 'messages_read', 'messages_create',
            ]);

            // 3d. Kurucu iletişim (Duyurular & Mesajlar)
            $grantedCount += $grantList('kurucu', ['announcements_read', 'messages_read', 'messages_create']);

            // 3e. Bursluluk öğretmenlerde varsayılan KAPALI
            $ogretmenRid = $roleIds['ogretmen'] ?? 0;
            if ($ogretmenRid > 0) {
                $del = $db->prepare("
                    DELETE rp FROM role_permissions rp
                    JOIN permissions p ON p.id = rp.permission_id
                    WHERE rp.role_id = ? AND p.module = 'bursluluk'
                ");
                $del->execute([$ogretmenRid]);
                if ($del->rowCount() > 0) {
                    $notes[] = 'Öğretmen rolünden varsayılan Bursluluk yetkisi kapatıldı';
                }
            }

            if ($grantedCount > 0) {
                $notes[] = "{$grantedCount} varsayılan rol-yetki eşlemesi eklendi";
            }

            self::markV59DefaultsApplied($db);
            $notes[] = 'v59 yetki senkronizasyonu işaretlendi';
        }

        if (class_exists('Auth', false)) {
            Auth::flushPermissionCache();
        }

        return !empty($notes) ? implode('; ', $notes) . '.' : 'Tüm izinler zaten güncel.';
    }

    public static function isV59DefaultsApplied(\PDO $db): bool
    {
        try {
            $st = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
            $st->execute([self::SETTINGS_KEY]);
            return $st->fetchColumn() === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function markV59DefaultsApplied(\PDO $db): void
    {
        try {
            $st = $db->prepare("
                INSERT INTO system_settings (setting_key, setting_value)
                VALUES (?, '1')
                ON DUPLICATE KEY UPDATE setting_value = '1'
            ");
            $st->execute([self::SETTINGS_KEY]);
        } catch (\Throwable $e) {
            error_log('PermissionCatalog::markV59DefaultsApplied: ' . $e->getMessage());
        }
    }

    private static function roleIdMap(\PDO $db): array
    {
        $map = [];
        try {
            foreach ($db->query("SELECT id, name FROM roles")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $map[(string) $r['name']] = (int) $r['id'];
            }
        } catch (\Throwable $e) {
        }
        return $map;
    }

    private static function permIdMap(\PDO $db): array
    {
        $map = [];
        try {
            foreach ($db->query("SELECT id, CONCAT(module, '_', action) AS slug FROM permissions")->fetchAll(\PDO::FETCH_ASSOC) as $p) {
                $map[(string) $p['slug']] = (int) $p['id'];
            }
        } catch (\Throwable $e) {
        }
        return $map;
    }
}
