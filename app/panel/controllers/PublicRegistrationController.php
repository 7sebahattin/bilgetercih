<?php
/**
 * PublicRegistrationController — Herkese Açık Öğrenci Kaydı
 *
 * GET  /panel/kayit → showForm()
 * POST /panel/kayit → register()
 */
class PublicRegistrationController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // FORM GÖSTER
    // ────────────────────────────────────────────────────────────────

    public function showForm(array $params = []): void
    {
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

        // ── 5. Varsayılan şifre: telefonun son 4 hanesi ──────────
        $defaultPassword = substr($phone, -4);
        $passwordHash    = password_hash($defaultPassword, PASSWORD_DEFAULT);

        $db->beginTransaction();
        try {
            // Öğrenci kullanıcısı oluştur (role_id=7)
            $db->prepare("
                INSERT INTO users
                    (role_id, tc_no, username, password_hash, first_name, last_name, phone, email, birth_date, status)
                VALUES (7, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
            ")->execute([$tcNo, $tcNo, $passwordHash, $firstName, $lastName, $phone, $email, $birthDate]);
            $studentId = (int) $db->lastInsertId();

            // Öğrenci profili oluştur
            $db->prepare("
                INSERT INTO student_profiles
                    (user_id, birth_date, school_name, school_grade, branch, address)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([
                $studentId,
                $birthDate  ?: null,
                $schoolName ?: null,
                $schoolGrade,
                $branch     ?: null,
                $address    ?: null,
            ]);

            // ── Veli: Telefon eşleşmesi kontrol et ──────────────
            $gStmt = $db->prepare("SELECT id FROM users WHERE phone IN (?, ?) AND role_id = 8 LIMIT 1");
            $gStmt->execute(Phone::eqParams($guardianPhone));
            $existingGuardian = $gStmt->fetch();

            if ($existingGuardian) {
                $guardianId = $existingGuardian['id'];
            } else {
                // Yeni veli kullanıcısı oluştur
                $gParts   = explode(' ', $guardianName, 2);
                $gFirst   = $gParts[0];
                $gLast    = $gParts[1] ?? '';
                $gPasswd  = password_hash(substr($guardianPhone, -4), PASSWORD_DEFAULT);

                $db->prepare("
                    INSERT INTO users
                        (role_id, username, password_hash, first_name, last_name, phone, status)
                    VALUES (8, ?, ?, ?, ?, ?, 'active')
                ")->execute([$guardianPhone, $gPasswd, $gFirst, $gLast, $guardianPhone]);
                $guardianId = (int) $db->lastInsertId();
            }

            // Veli ↔ Öğrenci bağla
            $db->prepare("
                INSERT INTO student_guardian_links (student_id, guardian_id, relationship, is_primary)
                VALUES (?, ?, 'diger', 1)
                ON DUPLICATE KEY UPDATE is_primary = 1
            ")->execute([$studentId, $guardianId]);

            $db->commit();

        } catch (\Exception $e) {
            $db->rollBack();
            $_SESSION['reg_error'] = 'Kayıt sırasında hata oluştu. Lütfen tekrar deneyin.';
            $_SESSION['reg_old']   = $old;
            $this->redirect('/panel/kayit');
        }

        // ── 6. Otomatik giriş yap ve öğrenci paneline yönlendir ──
        Auth::attempt($tcNo, $defaultPassword);
        $this->redirect('/panel/ogrenci-panel');
    }
}
