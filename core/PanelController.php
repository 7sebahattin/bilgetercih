<?php
/**
 * PanelController — Panel Kontrolcülerinin Temel Sınıfı
 *
 * Tüm panel controller'ları bu sınıfı extend eder.
 * Ortak yardımcı metodları barındırır.
 */
abstract class PanelController
{
    // ----------------------------------------------------------------
    // VIEW RENDER
    // ----------------------------------------------------------------

    /**
     * Panel view'ını render et.
     * Layout parametresi false verilirse sadece view yüklenir (AJAX partial).
     *
     * @param string $view    app/panel/views/ altındaki yol, ör: 'dashboard/admin'
     * @param array  $data    View'a aktarılacak değişkenler
     * @param string|false $layout  Layout dosyası, false = layout kullanma
     */
    protected function view(string $view, array $data = [], string|false $layout = 'main'): void
    {
        // Veriler view içinde $değişken olarak kullanılabilsin
        extract($data, EXTR_SKIP);

        $viewFile = APP_ROOT . '/app/panel/views/' . $view . '.php';

        if (!file_exists($viewFile)) {
            $this->serverError("View bulunamadı: <code>$view</code>");
        }

        if ($layout === false) {
            // Layout olmadan sadece view (AJAX partial render)
            include $viewFile;
            return;
        }

        // Layout içinde $content_view değişkeni view yolunu tutar
        $content_view = $viewFile;
        $layoutFile   = APP_ROOT . '/app/panel/views/layouts/' . $layout . '.php';

        if (!file_exists($layoutFile)) {
            // Layout yoksa view'ı direkt render et
            include $viewFile;
            return;
        }

        include $layoutFile;
    }

    // ----------------------------------------------------------------
    // JSON CEVAP (AJAX)
    // ----------------------------------------------------------------

    protected function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    protected function jsonSuccess(string $message, array $extra = []): void
    {
        $this->json(array_merge(['success' => true, 'message' => $message], $extra));
    }

    protected function jsonError(string $message, int $status = 400, array $extra = []): void
    {
        $this->json(array_merge(['success' => false, 'error' => $message], $extra), $status);
    }

    // ----------------------------------------------------------------
    // REDIRECT
    // ----------------------------------------------------------------

    protected function redirect(string $url, int $code = 302): void
    {
        http_response_code($code);
        // Eğer URL / ile başlıyorsa ve APP_BASE tanımlıysa prefix ekle
        if (str_starts_with($url, '/') && defined('APP_BASE') && APP_BASE !== '') {
            $url = APP_BASE . $url;
        }
        header('Location: ' . $url);
        exit;
    }

    protected function back(): void
    {
        $fallback = (defined('APP_BASE') ? APP_BASE : '') . '/panel';
        $ref      = $_SERVER['HTTP_REFERER'] ?? $fallback;

        // Sadece aynı domain'e yönlendirmeye izin ver (open redirect koruması)
        $host    = $_SERVER['HTTP_HOST'] ?? '';
        $refHost = parse_url($ref, PHP_URL_HOST);
        if ($refHost && $refHost !== $host) {
            $ref = $fallback;
        }

        $this->redirect($ref);
    }

    // ----------------------------------------------------------------
    // FLASH MESAJLARI
    // ----------------------------------------------------------------

    protected function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    /** Flash mesajı al ve sil (tek seferlik) */
    public static function getFlash(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $flash;
    }

    // ----------------------------------------------------------------
    // INPUT HELPERS
    // ----------------------------------------------------------------

    /** POST verisi — XSS temizlenmiş */
    protected function input(string $key, mixed $default = ''): mixed
    {
        $value = $_POST[$key] ?? $default;
        return is_string($value) ? htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8') : $value;
    }

    /** GET parametresi */
    protected function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    /** Tüm POST verisini temizlenmiş dizi olarak döndür */
    protected function allInput(): array
    {
        $clean = [];
        foreach ($_POST as $key => $value) {
            $clean[$key] = is_string($value)
                ? htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8')
                : $value;
        }
        return $clean;
    }

    /** Basit doğrulama: required alanların dolu olup olmadığını kontrol eder */
    protected function validateRequired(array $fields): array
    {
        $errors = [];
        foreach ($fields as $field => $label) {
            if (empty($_POST[$field])) {
                $errors[$field] = "$label alanı zorunludur.";
            }
        }
        return $errors;
    }

    // ----------------------------------------------------------------
    // PAGINATION HELPER
    // ----------------------------------------------------------------

    /**
     * Sayfalama hesabı
     * @return array ['offset'=>int, 'limit'=>int, 'page'=>int]
     */
    protected function paginate(int $perPage = 20): array
    {
        $page   = max(1, (int) ($_GET['sayfa'] ?? 1));
        $offset = ($page - 1) * $perPage;
        return ['page' => $page, 'limit' => $perPage, 'offset' => $offset];
    }

    // ----------------------------------------------------------------
    // HATA
    // ----------------------------------------------------------------

    /**
     * Yakalanan beklenmeyen hatayı ayrıntısıyla günlüğe yazar (sınıf, mesaj, dosya:satır) ve
     * kullanıcıya gösterilecek kısa teknik ayrıntıyı döndürür: yalnızca Süper Admin görür, diğer roller boş metin alır.
     * Mesajda şifre/oturum bilgisi bulunmaz (PDO ve PHP hata metinleri bağlantı şifresi içermez).
     */
    protected function errorDetail(\Throwable $e, string $tag): string
    {
        $file = $e->getFile();
        if (defined('APP_ROOT')) {
            $file = str_replace(APP_ROOT, '', $file);
        }
        $detail = get_class($e) . ': ' . $e->getMessage() . ' @ ' . $file . ':' . $e->getLine();
        error_log('[' . $tag . '] ' . $detail);
        if (Auth::role() !== 'admin') {
            return '';
        }
        return ' (Teknik ayrıntı: ' . mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 300) . ')';
    }

    private function serverError(string $message): never
    {
        http_response_code(500);
        if (defined('APP_DEBUG') && APP_DEBUG) {
            die('<p style="font-family:sans-serif;color:red;padding:1rem">500 — ' . $message . '</p>');
        }
        die('<p style="font-family:sans-serif;padding:1rem">Bir hata oluştu. Lütfen daha sonra tekrar deneyin.</p>');
    }
}
