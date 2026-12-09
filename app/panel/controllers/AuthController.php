<?php
/**
 * AuthController — Kimlik Doğrulama İşlemleri
 *
 * GET  /panel/giris  → showLogin()
 * POST /panel/giris  → login()
 * GET  /panel/cikis  → logout()
 */
class AuthController extends PanelController
{
    // ----------------------------------------------------------------
    // GİRİŞ FORMU GÖSTER
    // ----------------------------------------------------------------

    public function showLogin(array $params = []): void
    {
        // Flash mesajı ve eski input'u al (redirect'ten gelen)
        $error    = $_SESSION['login_error'] ?? null;
        $oldInput = $_SESSION['login_old']   ?? [];
        unset($_SESSION['login_error'], $_SESSION['login_old']);

        $this->view('auth/login', [
            'error'      => $error,
            'old'        => $oldInput,
            'csrf_field' => CSRF::field(),
            'base'       => defined('APP_BASE') ? APP_BASE : '',
        ], false); // Layout yok — login sayfası kendi layout'unu taşıyor
    }

    // ----------------------------------------------------------------
    // GİRİŞ İŞLEMİ
    // ----------------------------------------------------------------

    public function login(array $params = []): void
    {
        // 1. CSRF kontrolü
        CSRF::verifyOrFail();

        $identifier = trim($_POST['identifier'] ?? '');
        $password   = $_POST['password']        ?? '';
        $remember   = !empty($_POST['remember']);

        // 2. Basit alan kontrolü
        if ($identifier === '' || $password === '') {
            $_SESSION['login_error'] = 'TC/Kullanıcı adı ve şifre boş bırakılamaz.';
            $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
            $this->redirect('/panel/giris');
        }

        // 3. Auth denemesi
        $result = Auth::attempt($identifier, $password, $remember);

        // 4. Rate limit
        if ($result === 'rate_limited') {
            $wait = ceil(RateLimit::retryAfter($_SERVER['REMOTE_ADDR'] ?? '') / 60);
            $_SESSION['login_error'] = "Çok fazla hatalı giriş yapıldı. Lütfen $wait dakika bekleyin.";
            $this->redirect('/panel/giris');
        }

        // 5. Hatalı kimlik
        if ($result === false) {
            $left = RateLimit::remaining($_SERVER['REMOTE_ADDR'] ?? '');
            $_SESSION['login_error'] = "TC/kullanıcı adı veya şifre hatalı. (Kalan deneme: $left)";
            $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
            $this->redirect('/panel/giris');
        }

        // 6. Başarılı giriş
        // Şifre değiştirme zorunluluğu var mı?
        if (!empty(Auth::user()['must_change_password'])) {
            $this->redirect('/panel/sifre-degistir');
        }

        // intended URL veya dashboard
        $intended = $_SESSION['intended_url'] ?? '';
        unset($_SESSION['intended_url']);

        $base = defined('APP_BASE') ? APP_BASE : '';
        $panelPrefix = $base . '/panel';

        if ($intended !== '' && str_starts_with($intended, $panelPrefix)) {
            header('Location: ' . $intended);
            exit;
        }

        $destination = Auth::user()['dashboard'] ?? '/panel';
        $this->redirect($destination);
    }

    // ----------------------------------------------------------------
    // ÇIKIŞ
    // ----------------------------------------------------------------

    public function logout(array $params = []): void
    {
        Auth::logout();
        $this->redirect('/panel/giris');
    }
}
