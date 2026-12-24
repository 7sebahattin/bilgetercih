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

        // PIN kilidinden gelen bilgilendirme (v20)
        $info = null;
        $pinFlag = (string) ($_GET['pin'] ?? '');
        if ($error === null && $pinFlag === 'reset') {
            $info = 'PIN sıfırlandı. Şifrenizle giriş yapın, ardından yeni PIN belirleyin.';
        } elseif ($error === null && $pinFlag === 'cok') {
            $error = 'PIN 5 kez hatalı girildiği için oturum kapatıldı. Şifrenizle yeniden giriş yapın.';
        } elseif ($error === null && ($_GET['mobil'] ?? '') === '1') {
            $error = MobileAccess::LOGIN_MESSAGE; // açık telefon oturumu kapatıldı (v118)
        }

        // Bot koruması: ilk hatalı girişten sonra basit matematik sorusu (v20)
        $ip       = $_SERVER['REMOTE_ADDR'] ?? '';
        $question = LoginGuard::challengeRequired($ip) ? LoginGuard::currentQuestion() : null;

        $this->view('auth/login', [
            'error'      => $error,
            'info'       => $info,
            'question'   => $question,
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

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';

        // 3. Bot koruması: hatalı girişten sonra matematik sorusu (şifre denenmeden önce)
        if (LoginGuard::isBlocked($ip, $identifier)) {
            $wait = (int) ceil(LoginGuard::retryAfter($ip, $identifier) / 60);
            $_SESSION['login_error'] = "Çok fazla hatalı giriş yapıldı. Lütfen $wait dakika bekleyin.";
            $this->redirect('/panel/giris');
        }
        if (LoginGuard::challengeRequired($ip, $identifier)) {
            $answer = $_POST['bt_check'] ?? null;
            if ($answer === null) {
                // Form soruyu göstermemişti (ör. bu kullanıcı adında başka cihazdan hata var)
                LoginGuard::markRequired();
                $_SESSION['login_error'] = 'Güvenlik için lütfen aşağıdaki soruyu da cevaplayın.';
                $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
                $this->redirect('/panel/giris');
            }
            if (!LoginGuard::verifyAndConsume((string) $answer)) {
                $_SESSION['login_error'] = 'Doğrulama sorusunun cevabı hatalı. Lütfen yeni soruyu cevaplayın.';
                $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
                $this->redirect('/panel/giris');
            }
        }

        // 4. Auth denemesi
        $result = Auth::attempt($identifier, $password, $remember);

        // 5. Rate limit
        if ($result === 'rate_limited') {
            $wait = (int) ceil(LoginGuard::retryAfter($ip, $identifier) / 60);
            $_SESSION['login_error'] = "Çok fazla hatalı giriş yapıldı. Lütfen $wait dakika bekleyin.";
            $this->redirect('/panel/giris');
        }

        // 5a. Eski varsayılan şifre (telefonun son 4 hanesi) artık kabul edilmiyor (v63)
        if ($result === 'weak_default') {
            $_SESSION['login_error'] = 'Güvenlik nedeniyle telefon numarasının son 4 hanesiyle giriş kapatıldı. Kurumdan yeni giriş bilgisi (geçici şifre) isteyin.';
            $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
            $this->redirect('/panel/giris');
        }

        // 5b. «Şifre paylaş» geçici şifresinin süresi dolmuş (v23)
        if ($result === 'temp_expired') {
            $_SESSION['login_error'] = 'Geçici şifrenizin süresi dolmuş. Yöneticinizden «Şifre paylaş» ile yeni şifre isteyin.';
            $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
            $this->redirect('/panel/giris');
        }

        // 5c. Hesap yalnız bilgisayardan kullanılabilir (v118)
        if ($result === 'mobile_blocked') {
            $_SESSION['login_error'] = MobileAccess::LOGIN_MESSAGE;
            $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
            $this->redirect('/panel/giris');
        }

        // 6. Hatalı kimlik
        if ($result === false) {
            $left = LoginGuard::remaining($ip);
            $_SESSION['login_error'] = "TC/kullanıcı adı veya şifre hatalı. (Kalan deneme: $left)";
            $_SESSION['login_old']   = ['identifier' => htmlspecialchars($identifier, ENT_QUOTES)];
            $this->redirect('/panel/giris');
        }

        // 7. Başarılı giriş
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

        $destination = Auth::home();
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
