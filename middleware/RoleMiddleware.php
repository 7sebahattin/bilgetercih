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

        if (!Auth::hasRole($allowedRoles)) {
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
}
