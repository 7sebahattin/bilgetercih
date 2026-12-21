<?php
/**
 * CSRF — Cross-Site Request Forgery Koruması
 *
 * Kullanım (view içinde):
 *   <?= CSRF::field() ?>         → <input type="hidden" ...>
 *   <?= CSRF::token() ?>         → sadece token string
 *
 * Kullanım (controller POST başında):
 *   CSRF::verifyOrFail();        → geçersizse 419 + mesaj
 *   CSRF::verify()               → bool döndürür
 *
 * AJAX için:
 *   Header: X-CSRF-Token: <?= CSRF::token() ?>
 */
class CSRF
{
    private const SESSION_KEY = '_csrf_token';

    // ----------------------------------------------------------------

    /** Token yoksa üret, varsa döndür */
    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /** Form için gizli input alanı (+ v65: tek kullanımlık çift gönderim jetonu, panelde) */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="'
            . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">'
            . (class_exists('SubmitGuard', false) ? SubmitGuard::field() : '');
    }

    /** Token doğrula (bool) */
    public static function verify(): bool
    {
        $submitted = $_POST['_csrf_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? '';

        $stored = $_SESSION[self::SESSION_KEY] ?? '';

        // Dizi biçimli jeton (_csrf_token[]=x) hash_equals'ta TypeError → 500 veriyordu (v65)
        if (!is_string($submitted) || !is_string($stored)) {
            return false;
        }

        return $stored !== '' && hash_equals($stored, $submitted);
    }

    /**
     * Doğrulama başarısız olursa isteği sonlandır.
     * Normal istek: 419 HTML hata sayfası
     * AJAX isteği:  419 JSON
     */
    public static function verifyOrFail(): void
    {
        if (!self::verify()) {
            http_response_code(419);

            $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Güvenlik token\'ı geçersiz. Sayfayı yenileyip tekrar deneyin.']);
            } else {
                echo '<!DOCTYPE html><html lang="tr"><body style="font-family:sans-serif;padding:2rem">
                    <h2>⚠️ Güvenlik Hatası</h2>
                    <p>Form oturumu süresi dolmuş veya geçersiz. Lütfen <a href="javascript:history.back()">geri dönün</a> ve tekrar deneyin.</p>
                    </body></html>';
            }
            exit;
        }
    }

    /** Token'ı yenile (hassas işlem sonrası çağrılabilir) */
    public static function regenerate(): string
    {
        $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        return $_SESSION[self::SESSION_KEY];
    }
}
