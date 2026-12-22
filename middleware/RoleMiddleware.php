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

        // Listede adı geçmeyen rol (özel rol ya da v91: yönetici kapısından geçen öteki personel) kapıdan
        // yetkisiyle geçer; modül bazlı granüler yetki burada zorunlu tutulur.
        if ($allowed && Auth::role() !== 'admin' && !in_array(Auth::role(), $allowedRoles, true)) {
            $needed = self::modulePermission(self::currentPath());
            if ($needed !== null && !Auth::can($needed)
                && !(class_exists('TeacherScope', false) && TeacherScope::ownPath(self::currentPath()) && TeacherScope::teaches())) {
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
     * Yol ön eki → gereken yetki eşlemesi (ilk eşleşen kazanır). Rotanın listesinde adı geçen yerleşik
     * rol bu tablodan etkilenmez (yetkiyi denetleyici arar).
     */
    public static function modulePermission(string $path): ?string
    {
        // Yetkisi genel ön ekten farklı olan alt sayfalar (v85)
        if ($path === '/panel/ogrenci') {
            return null; // öğrencinin kendi ana sayfası (rol kapısı yeter)
        }
        if (preg_match('#^/panel/ogrenci/[^/]+/(finans|sozlesme)(/|$)#', $path)) {
            return 'finance_read';
        }
        if (preg_match('#^/panel/ogrenci/[^/]+/gecmis$#', $path)
            || in_array($path, ['/panel/yoklama/alinmayan', '/panel/yoklama/uyar'], true)) {
            return null; // yetkiyi denetleyici arar (StudentHistory::canView / attendance_missing)
        }
        static $map = [
            '/panel/bursluluk/excel-yukle'       => 'bursluluk_import',
            '/panel/bursluluk/kurum-ogrencileri' => 'bursluluk_update',
            '/panel/bursluluk/karekod-giris'     => 'bursluluk_update',
            '/panel/bursluluk/sinif-duzenle'     => 'bursluluk_update',
            '/panel/bursluluk'                   => 'bursluluk_read',
            '/panel/sms/gonder'                  => 'sms_send',
            '/panel/sms/sablonlar'               => 'sms_templates',
            '/panel/sms/ayarlar'                 => 'sms_settings',
            '/panel/sms'                         => 'sms_read',
            '/panel/admin/donem'                 => 'settings_read',
            '/panel/admin/ogrenci-tanimlari'     => 'students_update',
            '/panel/website'                     => 'website_read',
            '/panel/rehberlik-kosem'             => 'guidance_read',
            '/panel/rehberlik'                   => 'guidance_read',
            '/panel/devamsizlik'                 => 'attendance_read',
            '/panel/yoklama'                     => 'attendance_read',
            '/panel/ogrenci-devamsizlik'         => 'attendance_read',
            '/panel/etut'                        => 'etut_read',
            '/panel/on-kayit'                    => 'on_kayit_read',
            '/panel/ogrenciler'                  => 'students_read',
            '/panel/ogrenci'                     => 'students_read',
            '/panel/siniflar'                    => 'classes_read',
            '/panel/sinif'                       => 'classes_read',
            '/panel/sinifim'                     => 'classes_read',
            '/panel/program'                     => 'schedule_read',
            '/panel/odevler'                     => 'assignments_read',
            '/panel/odev'                        => 'assignments_read',
            '/panel/duyurular'                   => 'announcements_read',
            '/panel/duyuru'                      => 'announcements_read',
            '/panel/mesajlar'                    => 'messages_read',
            '/panel/mesaj'                       => 'messages_read',
            '/panel/notlarim'                    => 'reports_read',
            '/panel/sozlesme'                    => 'finance_read',
            '/panel/taksit'                      => 'finance_read',
            '/panel/odeme'                       => 'finance_read',
            '/panel/makbuz'                      => 'finance_read',
            '/panel/finans/ayarlar'              => 'finance_settings',
            '/panel/finans'                      => 'finance_read',      // Finans (v2)
            '/panel/kasa'                        => 'finance_read',      // Kasa & gün sonu
            '/panel/hatirlatma'                  => 'finance_read',      // SMS hatırlatma yedek yolu
            '/panel/giderler'                    => 'expenses_read',
            '/panel/gider'                       => 'expenses_read',
            '/panel/maas'                        => 'salaries_read',
            '/panel/raporlar'                    => 'reports_read',
            '/panel/kurucu/istatistikler'        => 'reports_read',
            '/panel/kurucu'                      => 'finance_read',
            '/panel/ogretmenler'                 => 'teachers_read',     // toplu öğretmen
            '/panel/kullanici'                   => 'teachers_password_share', // şifre paylaş
            '/panel/ders-programi'               => 'dp_read',           // Ders Programı modülü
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
