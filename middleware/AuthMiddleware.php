<?php
/**
 * AuthMiddleware — Giriş Yapılmış mı Kontrolü
 *
 * Giriş yapılmamışsa:
 *  - Normal istek: /panel/giris'e yönlendir (intended_url saklanır)
 *  - AJAX isteği: 401 JSON yanıt
 */
class AuthMiddleware
{
    public static function handle(): void
    {
        if (!Auth::check()) {
            $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

            if ($isAjax) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'error'    => 'Oturum süresi doldu.',
                    'redirect' => (defined('APP_BASE') ? APP_BASE : '') . '/panel/giris',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // v52: tarayıcının önceden yükleme isteği giriş sonrası adresi değiştirmesin
            if (str_contains(strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? '')), 'prefetch')) {
                http_response_code(503);
                header('Cache-Control: no-store');
                exit;
            }
            $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '';
            $base = defined('APP_BASE') ? APP_BASE : '';
            header('Location: ' . $base . '/panel/giris');
            exit;
        }

        // Telefondan kullanım (v118): kapalı hesap çıkarılır, telefonda kapalı bölüm açılmaz
        MobileAccess::guard();

        // Zorunlu şifre değişimi: tamamlanana kadar yalnızca şifre/çıkış uçları açık
        if (!empty(Auth::user()['must_change_password'])) {
            $url  = trim((string) ($_GET['url'] ?? ''), '/');
            $path = '/panel' . ($url !== '' ? '/' . $url : '');
            if (!in_array($path, ['/panel/sifre-degistir', '/panel/cikis', '/panel/impersonate/cikis', '/panel/yetkisiz'], true)) {
                $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
                if ($isAjax) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['error' => 'Önce şifrenizi değiştirmelisiniz.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                header('Location: ' . (defined('APP_BASE') ? APP_BASE : '') . '/panel/sifre-degistir');
                exit;
            }
        }

        // Masaüstü PIN kilidi (personel; v20): PIN belirleme, boşta kilit, finans PIN'i
        PinLock::guard();
    }
}