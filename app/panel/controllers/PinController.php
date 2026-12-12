<?php
/**
 * PinController — Masaüstü PIN Kilidi Uçları (v20)
 *
 * GET  /panel/kilit           → lockScreen()  Kilit / finans PIN ekranı
 * POST /panel/kilit/ac        → unlock()      PIN ile kilidi aç
 * POST /panel/kilit/kilitle   → lockNow()     İstemci 5 dk boşta kaldığını bildirir (AJAX)
 * POST /panel/kilit/nabiz     → heartbeat()   Kullanıcı etkin (AJAX)
 * POST /panel/kilit/unuttum   → forgot()      PIN'i sıfırla + çıkış (şifreyle girip yenisini belirler)
 * GET  /panel/pin-belirle     → setupForm()   İlk PIN belirleme
 * POST /panel/pin-belirle     → setup()
 * POST /panel/profil/pin      → change()      Profil: mevcut şifre + yeni PIN
 */
class PinController extends PanelController
{
    public function lockScreen(array $params = []): void
    {
        if (!PinLock::applies()) {
            $this->redirect(Auth::user()['dashboard'] ?? '/panel');
        }
        if (!PinLock::hasPin()) {
            $this->redirect('/panel/pin-belirle');
        }
        $finance = (string) ($_GET['neden'] ?? '') === 'finans' && !PinLock::isLocked();
        if (!$finance && !PinLock::isLocked()) {
            $this->redirect(PinLock::takeIntended(Auth::user()['dashboard'] ?? '/panel'));
        }

        $this->renderPinPage('lock', [
            'finance' => $finance,
            'left'    => PinLock::MAX_FAILS - PinLock::failedCount(),
        ]);
    }

    public function unlock(array $params = []): void
    {
        CSRF::verifyOrFail();
        $isAjax = $this->isAjax();

        if (!PinLock::applies() || !PinLock::hasPin()) {
            $isAjax ? $this->jsonSuccess('Kilit yok.') : $this->redirect(Auth::user()['dashboard'] ?? '/panel');
            return;
        }

        $pin    = preg_replace('/\D/', '', (string) ($_POST['pin'] ?? '')) ?? '';
        $result = PinLock::verify($pin);

        if ($result === 'ok') {
            AuditService::log('PIN_UNLOCK', 'auth', 'user', (int) Auth::id());
            if ($isAjax) {
                $this->jsonSuccess('Kilit açıldı.');
                return;
            }
            $this->redirect(PinLock::takeIntended(Auth::user()['dashboard'] ?? '/panel'));
        }

        if ($result === 'too_many') {
            AuditService::log('PIN_LOCKOUT', 'auth', 'user', (int) Auth::id());
            Auth::logout();
            if ($isAjax) {
                $this->jsonError('PIN 5 kez hatalı girildi, oturum kapatıldı.', 401, ['redirect' => $this->url('/panel/giris?pin=cok')]);
                return;
            }
            $this->redirect('/panel/giris?pin=cok');
        }

        $left = PinLock::MAX_FAILS - PinLock::failedCount();
        if ($isAjax) {
            $this->jsonError("PIN hatalı. Kalan deneme: {$left}", 422, ['left' => $left]);
            return;
        }
        $this->flash('error', "PIN hatalı. Kalan deneme: {$left}");
        $finance = (string) ($_POST['neden'] ?? '') === 'finans' ? '?neden=finans' : '';
        $this->redirect('/panel/kilit' . $finance);
    }

    public function lockNow(array $params = []): void
    {
        CSRF::verifyOrFail();
        if (PinLock::applies() && PinLock::hasPin()) {
            PinLock::lock();
        }
        $this->jsonSuccess('Kilitlendi.');
    }

    public function heartbeat(array $params = []): void
    {
        CSRF::verifyOrFail();
        if (PinLock::applies() && PinLock::isLocked()) {
            $this->json(['success' => false, 'locked' => true], 423);
            return;
        }
        PinLock::touch();
        $this->jsonSuccess('ok');
    }

    public function forgot(array $params = []): void
    {
        CSRF::verifyOrFail();
        $userId = (int) Auth::id();
        if (PinLock::applies()) {
            PinLock::clearPin($userId);
            AuditService::log('PIN_RESET', 'auth', 'user', $userId);
        }
        Auth::logout();
        $this->redirect('/panel/giris?pin=reset');
    }

    public function setupForm(array $params = []): void
    {
        if (!PinLock::applies() || PinLock::hasPin()) {
            $this->redirect(Auth::user()['dashboard'] ?? '/panel');
        }
        $this->renderPinPage('setup');
    }

    public function setup(array $params = []): void
    {
        CSRF::verifyOrFail();
        if (!PinLock::applies() || PinLock::hasPin()) {
            $this->redirect(Auth::user()['dashboard'] ?? '/panel');
        }

        $pin     = (string) ($_POST['pin'] ?? '');
        $confirm = (string) ($_POST['pin_confirm'] ?? '');
        $error   = self::pinError($pin, $confirm);
        if ($error !== null) {
            $this->flash('error', $error);
            $this->redirect('/panel/pin-belirle');
        }

        if (!PinLock::save((int) Auth::id(), $pin)) {
            $this->flash('error', 'PIN kaydedilemedi. Lütfen tekrar deneyin.');
            $this->redirect('/panel/pin-belirle');
        }
        AuditService::log('PIN_SET', 'auth', 'user', (int) Auth::id());
        $this->flash('success', 'PIN belirlendi. Bilgisayar 5 dakika boşta kalınca panel bu PIN ile açılacak.');
        $this->redirect(PinLock::takeIntended(Auth::user()['dashboard'] ?? '/panel'));
    }

    public function change(array $params = []): void
    {
        CSRF::verifyOrFail();
        if (!PinLock::schemaReady() || !PinLock::isStaffPortal(Auth::portal()) || Auth::isImpersonating()) {
            $this->flash('error', 'PIN yalnızca personel hesapları için kullanılır.');
            $this->redirect('/panel/profil');
        }

        $current = (string) ($_POST['current_password'] ?? '');
        $pin     = (string) ($_POST['pin'] ?? '');
        $confirm = (string) ($_POST['pin_confirm'] ?? '');

        $db = Database::getInstance()->getConnection();
        $st = $db->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
        $st->execute([(int) Auth::id()]);
        $hash = (string) ($st->fetchColumn() ?: '');
        if ($current === '' || $hash === '' || !password_verify($current, $hash)) {
            $this->flash('error', 'Mevcut şifre hatalı.');
            $this->redirect('/panel/profil');
        }

        $error = self::pinError($pin, $confirm);
        if ($error !== null) {
            $this->flash('error', $error);
            $this->redirect('/panel/profil');
        }

        if (!PinLock::save((int) Auth::id(), $pin)) {
            $this->flash('error', 'PIN kaydedilemedi. Lütfen tekrar deneyin.');
            $this->redirect('/panel/profil');
        }
        AuditService::log('PIN_CHANGE', 'auth', 'user', (int) Auth::id());
        $this->flash('success', 'PIN güncellendi.');
        $this->redirect('/panel/profil');
    }

    // ----------------------------------------------------------------

    /** PIN alan doğrulaması; geçerliyse null. */
    public static function pinError(string $pin, string $confirm): ?string
    {
        if (!PinLock::isValidPinFormat($pin)) {
            return 'PIN 4-6 haneli ve yalnızca rakamlardan oluşmalıdır.';
        }
        if ($pin !== $confirm) {
            return 'PIN tekrarı eşleşmiyor.';
        }
        if (PinLock::isWeakPin($pin)) {
            return 'Bu PIN çok kolay tahmin edilir (ör. 1111, 1234). Başka bir PIN seçin.';
        }
        return null;
    }

    private function renderPinPage(string $mode, array $extra = []): void
    {
        $flash = PanelController::getFlash();
        $user  = Auth::user();
        $this->view('auth/pin', $extra + [
            'mode'       => $mode,
            'flash'      => $flash,
            'full_name'  => (string) ($user['full_name'] ?? ''),
            'csrf_field' => CSRF::field(),
            'base'       => defined('APP_BASE') ? APP_BASE : '',
        ], false);
    }

    private function isAjax(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    private function url(string $path): string
    {
        return (defined('APP_BASE') ? APP_BASE : '') . $path;
    }
}
