<?php
/**
 * RoleMiddleware — Rol Kontrolü
 *
 * Kullanım (routes.php içinde):
 *   Router::get('/panel/muhasebe', 'MuhasebeController@index', ['auth', 'role:admin,yonetici,muhasebe']);
 *
 * NOT: Bu middleware AuthMiddleware'den sonra çalışır.
 * Rol uyuşmazlığında:
 *  - Normal istek: /panel/yetkisiz'e yönlendir
 *  - AJAX isteği: 403 JSON yanıt
 */
class RoleMiddleware
{
    /**
     * @param array $allowedRoles İzin verilen rol adları dizisi
     *                            Örn: ['admin', 'yonetici', 'muhasebe']
     */
    public static function handle(array $allowedRoles): void
    {
        // Önce giriş kontrolü
        AuthMiddleware::handle();

        $allowed = Auth::roleGate($allowedRoles);

        // Özel (Süper Admin'in oluşturduğu) roller base_role ailesi sayesinde rol kapısından geçer;
        // modül bazlı granüler yetki (role_permissions + kullanıcıya özel istisnalar) burada zorunlu tutulur.
        if ($allowed && Auth::isCustomRole() && !in_array(Auth::role(), $allowedRoles, true)) {
            $needed = self::modulePermission(self::currentPath());
            if ($needed !== null && !Auth::can($needed)) {
                $allowed = false;
            }
        }

        if (!$allowed) {
            $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

            if ($isAjax) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'error' => 'Bu işlem için yetkiniz bulunmuyor.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $base = defined('APP_BASE') ? APP_BASE : '';
            header('Location: ' . $base . '/panel/yetkisiz');
            exit;
        }
    }

    /** İstek yolu (/panel/... biçiminde, sorgu dizesiz). */
    private static function currentPath(): string
    {
        $url = trim((string) ($_GET['url'] ?? ''), '/');
        return '/panel' . ($url !== '' ? '/' . $url : '');
    }

    /**
     * Özel roller için yol ön eki → gereken yetki eşlemesi (ilk eşleşen kazanır).
     * Yerleşik roller bu tablodan etkilenmez.
     */
    private static function modulePermission(string $path): ?string
    {
        static $map = [
            '/panel/bursluluk'      => 'bursluluk_read',
            '/panel/sms/gonder'     => 'messages_create',
            '/panel/sms'            => 'settings_read',
            '/panel/admin/donem'    => 'settings_read',
            '/panel/admin/ogrenci-tanimlari' => 'students_update',
            '/panel/website'        => 'website_read',
            '/panel/rehberlik'      => 'guidance_read',
            '/panel/devamsizlik'    => 'attendance_read',
            '/panel/muhasebe'       => 'finance_read',
            '/panel/sozlesme'       => 'finance_read',
            '/panel/taksit'         => 'finance_read',
            '/panel/odeme'          => 'finance_read',
            '/panel/makbuz'         => 'finance_read',
            '/panel/finans'         => 'finance_read',      // Finans Ayarları (v25; işlem ayrıca finance_settings ister)
            '/panel/kasa'           => 'finance_read',      // Kasa & gün sonu (v27; işlemler ayrıca finance_create/cash_close… ister)
            '/panel/hatirlatma'     => 'finance_read',      // SMS hatırlatma yedek yolu (v29)
            '/panel/giderler'       => 'expenses_read',
            '/panel/gider'          => 'expenses_read',
            '/panel/maas'           => 'salaries_read',
            '/panel/raporlar'       => 'reports_read',
            '/panel/kurucu'         => 'finance_read',
            '/panel/ogretmenler'    => 'settings_update',   // toplu öğretmen (v23)
            '/panel/kullanici'      => 'settings_update',   // şifre paylaş (v23)
            '/panel/ders-programi'  => 'dp_read',           // Ders Programı modülü (v46; düzenleme ayrıca dp_update)
        ];
        foreach ($map as $prefix => $perm) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')
                || ($prefix === '/panel/maas' && str_starts_with($path, '/panel/maaslar'))
                || ($prefix === '/panel/taksit' && str_starts_with($path, '/panel/taksitler'))
                || ($prefix === '/panel/sozlesme' && str_starts_with($path, '/panel/sozlesmeler'))) {
                return $perm;
            }
        }
        return null;
    }
}
