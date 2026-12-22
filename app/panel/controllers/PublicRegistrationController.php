<?php
/**
 * PublicRegistrationController — Herkese Açık Öğrenci Kaydı
 *
 * GET  /panel/kayit → showForm()
 * POST /panel/kayit → register()
 *
 * v97 (kullanıcı kararı): başvuru Ön Kayıt Taslakları'na düşer (OnKayitFormController::webShow/webSubmit) ve
 * personel onaylayınca öğrenci kaydı açılır. Aşağıdaki «pasif öğrenci» yolu yalnız «on_kayit» migrasyon kartı
 * çalışmamış kurulumlar içindir.
 */
class PublicRegistrationController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // FORM GÖSTER
    // ────────────────────────────────────────────────────────────────

    public function showForm(array $params = []): void
    {
        if ($form = self::draftForm()) {
            $form->webShow();
            return;
        }
        $error   = $_SESSION['reg_error']   ?? null;
        $success = $_SESSION['reg_success'] ?? null;
        $old     = $_SESSION['reg_old']     ?? [];
        unset($_SESSION['reg_error'], $_SESSION['reg_success'], $_SESSION['reg_old']);

        $this->view('auth/register', [
            'error'      => $error,
            'success'    => $success,
            'old'        => $old,
            'csrf_field' => CSRF::field(),
            'okulListesi' => $this->schoolNames(),
        ], false); // standalone sayfa — panel layout'u yok
    }

    /** Ön Kayıt kuruluysa başvuruyu taslağa yazan form denetleyicisi, değilse null (eski yol). */
    private static function draftForm(): ?OnKayitFormController
    {
        if (!OnKayit::ready(Database::getInstance()->getConnection())) {
            return null;
        }
        require_once __DIR__ . '/OnKayitFormController.php';
        return new OnKayitFormController();
    }

    /** Okul adı öneri listesi (v44; halka açık sayfa, yalnız öneri). */
    private function schoolNames(): array
    {
        try {
            return SchoolList::names(Database::getInstance()->getConnection());
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ────────────────────────────────────────────────────────────────
    // KAYIT İŞLE
    // ────────────────────────────────────────────────────────────────

    public function register(array $params = []): void
    {
        if ($form = self::draftForm()) {
            $form->webSubmit();
            return;
        }
        CSRF::verifyOrFail();

        // ── 1. Giriş değerlerini al ──────────────────────────────
        $firstName    = trim($_POST['first_name']    ?? '');
        $lastName     = trim($_POST['last_name']     ?? '');
        $email        = trim($_POST['email']         ?? '');
        $tcNo         = trim($_POST['tc_no']         ?? '');
        $birthDate    = trim($_POST['birth_date']    ?? '');
        $phone        = Phone::normalize($_POST['phone'] ?? '') ?? trim($_POST['phone'] ?? '');
        $schoolGrade  = trim($_POST['school_grade']  ?? '');
        $branch       = trim($_POST['branch']        ?? '');
        $schoolName   = trim($_POST['school_name']   ?? '');
        $address      = trim($_POST['address']       ?? '');
        $guardianName = trim($_POST['guardian_name'] ?? '');
        $guardianPhone= Phone::normalize($_POST['guardian_phone'] ?? '') ?? trim($_POST['guardian_phone'] ?? '');

        $old = [
            'first_name'    => $firstName,
            'last_name'     => $lastName,
            'email'         => $email,
            'tc_no'         => $tcNo,
            'birth_date'    => $birthDate,
            'phone'         => $phone,
            'school_grade'  => $schoolGrade,
            'branch'        => $branch,
            'school_name'   => $schoolName,
            'address'       => $address,
            'guardian_name' => $guardianName,
            'guardian_phone'=> $guardianPhone,
        ];

        // ── 2. Zorunlu alan doğrulaması ──────────────────────────
        $errors = [];

        if ($firstName === '')  $errors[] = 'Ad zorunludur.';
        if ($lastName === '')   $errors[] = 'Soyad zorunludur.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL))
            $errors[] = 'Geçerli bir e-posta adresi girin.';
        if (!preg_match('/^\d{11}$/', $tcNo))
            $errors[] = 'TC Kimlik No 11 haneli rakamdan oluşmalıdır.';
        if ($birthDate === '')  $errors[] = 'Doğum tarihi zorunludur.';
        if (!Phone::isValid($phone))
            $errors[] = 'Telefon numarası 0 olmadan 10 haneli olmalıdır (5xx xxx xx xx).';
        if (!in_array($schoolGrade, ['9','10','11','12','Mezun'], true))
            $errors[] = 'Sınıf seçimi zorunludur.';
        if ($guardianName === '') $errors[] = 'Veli adı soyadı zorunludur.';
        if (!Phone::isValid($guardianPhone))
            $errors[] = 'Veli telefon numarası 0 olmadan 10 haneli olmalıdır (5xx xxx xx xx).';

        if (!empty($errors)) {
            $_SESSION['reg_error'] = implode('<br>', $errors);
            $_SESSION['reg_old']   = $old;
            $this->redirect('/panel/kayit');
        }

        $db = Database::getInstance()->getConnection();

        // ── 3. TC Kimlik eşleşme kontrolü ───────────────────────
        $tcStmt = $db->prepare("SELECT id FROM users WHERE tc_no = ? LIMIT 1");
        $tcStmt->execute([$tcNo]);
        if ($tcStmt->fetch()) {
            $_SESSION['reg_error'] = 'Bu TC Kimlik No ile kayıtlı bir üyelik bulunmaktadır. Lütfen <a href="' . APP_BASE . '/panel/giris">giriş yapın</a>.';
            $_SESSION['reg_old']   = $old;
            $this->redirect('/panel/kayit');
        }

        // ── 4. E-posta eşleşme kontrolü ─────────────────────────
        $mailStmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $mailStmt->execute([$email]);
        if ($mailStmt->fetch()) {
            $_SESSION['reg_error'] = 'Bu e-posta ile kayıtlı bir üyelik bulunmaktadır.';
            $_SESSION['reg_old']   = $old;
            $this->redirect('/panel/kayit');
        }

        // ── 5. Kayıt başvurusu (v63) ─────────────────────────────
        // Herkese açık form artık hesap AÇMAZ, yalnız başvuru bırakır:
        //  - öğrenci «passive» (pasif) durumda ve kimsenin bilmediği rastgele şifreyle kaydedilir,
        //    otomatik giriş yok; kurum kaydı inceleyip etkinleştirir, giriş bilgisini «Şifre paylaş» ile verir;
        //  - veli hesabı AÇILMAZ ve telefonu eşleşen mevcut veli hesabına BAĞLANMAZ (eskiden yabancı biri
        //    başkasının telefonuyla veli hesabı açıp gerçek öğrenciye bağlanabiliyordu); veli adı ve
        //    telefonu öğrenci notuna yazılır, veliyi kurum öğrenci düzenleme ekranından ekler.
        if (self::tooManyRequests($db)) {
            $_SESSION['reg_error'] = 'Kısa sürede çok fazla kayıt başvurusu yapıldı. Lütfen daha sonra tekrar deneyin veya kurumu arayın.';
            $_SESSION['reg_old']   = $old;
            $this->redirect('/panel/kayit');
        }

        $note = self::applicationNote($guardianName, $guardianPhone, date('d.m.Y H:i'));

        $db->beginTransaction();
        try {
            // Öğrenci kullanıcısı (öğrenci rolü), pasif: kurum onaylayana kadar giriş yapamaz
            $db->prepare("
                INSERT INTO users
                    (role_id, tc_no, username, password_hash, first_name, last_name, phone, email, birth_date, status, must_change_password)
                VALUES (" . Roles::student() . ", ?, ?, ?, ?, ?, ?, ?, ?, 'passive', 1)
            ")->execute([$tcNo, $tcNo, AccountPassword::unknownHash(), TrUpper::text($firstName), TrUpper::text($lastName), $phone, $email, $birthDate]);
            $studentId = (int) $db->lastInsertId();

            // Öğrenci profili (veli bilgisi notta)
            $db->prepare("
                INSERT INTO student_profiles
                    (user_id, birth_date, school_name, school_grade, branch, address, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $studentId,
                $birthDate  ?: null,
                $schoolName !== '' ? TrUpper::text($schoolName) : null,
                $schoolGrade,
                $branch     !== '' ? TrUpper::text($branch) : null,
                $address    !== '' ? TrUpper::text($address) : null,
                $note,
            ]);

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('PublicRegistration::register: ' . $e->getMessage());
            $_SESSION['reg_error'] = 'Kayıt sırasında hata oluştu. Lütfen tekrar deneyin.';
            $_SESSION['reg_old']   = $old;
            $this->redirect('/panel/kayit');
        }

        self::recordRequest($db);
        AuditService::log('PUBLIC_REGISTRATION', 'students', 'user', $studentId, null, [
            'status' => 'passive',
            'grade'  => $schoolGrade,
        ]);
        self::notifyStaff($db, $studentId, trim(TrUpper::text($firstName) . ' ' . TrUpper::text($lastName)));

        // ── 6. Otomatik giriş YOK: başvuru alındı mesajı ─────────
        $_SESSION['reg_success'] = 'Kayıt başvurunuz alındı. Kurumumuz bilgilerinizi kontrol edip kaydınızı etkinleştirecek ve giriş bilgilerinizi telefonunuza iletecektir.';
        $this->redirect('/panel/kayit');
    }

    // ────────────────────────────────────────────────────────────────
    // YARDIMCILAR (v63)
    // ────────────────────────────────────────────────────────────────

    /** Aynı IP'den saatte en çok bu kadar başvuru. */
    public const MAX_PER_HOUR = 3;

    /** Öğrenci notuna yazılan başvuru satırı (veli hesabı açılmaz; bilgi burada durur). */
    public static function applicationNote(string $guardianName, string $guardianPhone, string $stamp): string
    {
        $phone = class_exists('Phone') ? Phone::display($guardianPhone) : $guardianPhone;
        return TrUpper::text('Web sitesinden kayıt başvurusu (' . $stamp . ') · Veli: ' . trim($guardianName) . ' · Veli tel: ' . $phone);
    }

    /** Sayaç anahtarı: giriş denemeleriyle karışmasın diye ayrı önek. */
    private static function counterKey(): string
    {
        return 'kayit|' . mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 50);
    }

    public static function tooManyRequests(\PDO $db): bool
    {
        if (LoginGuard::tableReady()) {
            try {
                $st = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL 1 HOUR)");
                $st->execute([self::counterKey()]);
                return (int) $st->fetchColumn() >= self::MAX_PER_HOUR;
            } catch (\Throwable $e) { /* oturum sayacına düş */ }
        }
        $hits = array_filter((array) ($_SESSION['_reg_hits'] ?? []), static fn($t) => (int) $t > time() - 3600);
        return count($hits) >= self::MAX_PER_HOUR;
    }

    public static function recordRequest(\PDO $db): void
    {
        $hits = array_filter((array) ($_SESSION['_reg_hits'] ?? []), static fn($t) => (int) $t > time() - 3600);
        $hits[] = time();
        $_SESSION['_reg_hits'] = array_values($hits);
        if (!LoginGuard::tableReady()) {
            return;
        }
        try {
            $db->prepare("INSERT INTO login_attempts (ip_address, identifier_hash, attempted_at) VALUES (?, ?, NOW())")
               ->execute([self::counterKey(), hash('sha256', self::counterKey())]);
        } catch (\Throwable $e) { /* sayaç yazılamadı: oturum sayacı yeter */ }
    }

    /** Yönetici ve idarecilere «yeni kayıt başvurusu» bildirimi (+ Web Push). */
    private static function notifyStaff(\PDO $db, int $studentId, string $name): void
    {
        try {
            $users = $db->query("
                SELECT u.id FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE r.name IN ('admin', 'yonetici') AND u.status = 'active'
            ")->fetchAll(\PDO::FETCH_COLUMN);
            if (!$users) {
                return;
            }
            $title = 'Yeni kayıt başvurusu: ' . $name;
            $body  = 'Web sitesindeki kayıt formundan geldi. Öğrenci pasif; bilgileri kontrol edip etkinleştirin, veliyi ekleyin ve «Şifre paylaş» ile giriş bilgisi gönderin.';
            $url   = '/panel/ogrenci/' . $studentId;
            $ins = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, 'registration', ?, ?, ?)");
            foreach ($users as $uid) {
                $ins->execute([(int) $uid, $title, $body, $url]);
            }
            if (class_exists('WebPush')) {
                WebPush::queue(array_map('intval', $users), $title, $body, $url);
            }
        } catch (\Throwable $e) {
            error_log('PublicRegistration::notifyStaff: ' . $e->getMessage());
        }
    }
}
