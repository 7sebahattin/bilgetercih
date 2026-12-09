<?php
/**
 * ProfileController — Kullanıcı Profili
 *
 * Routes:
 *   GET  /panel/profil           → index()
 *   POST /panel/profil/guncelle  → update()
 *   POST /panel/profil/sifre     → changePassword()
 */
class ProfileController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'ortak', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        $db   = Database::getInstance()->getConnection();
        $user = Auth::user();

        // Tam kullanıcı verisini çek
        $stmt = $db->prepare("
            SELECT u.*, r.name AS role_name, sp.photo_path
            FROM users u
            JOIN roles r ON r.id = u.role_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.id = ? LIMIT 1
        ");
        $stmt->execute([$user['id']]);
        $profile = $stmt->fetch();

        $this->view('profile/index', [
            'page_title' => 'Profilim',
            'profile'    => $profile,
        ]);
    }

    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'ortak', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $userId = Auth::id();

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name']  ?? '');
        $phone     = trim($_POST['phone']      ?? '') ?: null;
        $email     = trim($_POST['email']      ?? '') ?: null;

        if (!$firstName || !$lastName) {
            $this->flash('error', 'Ad ve soyad zorunludur.');
            $this->redirect('/panel/profil');
        }

        // Email benzersizlik kontrolü (kendi email'i hariç)
        if ($email) {
            $eStmt = $db->prepare("SELECT id FROM users WHERE email=? AND id!=? LIMIT 1");
            $eStmt->execute([$email, $userId]);
            if ($eStmt->fetch()) {
                $this->flash('error', 'Bu e-posta adresi başka bir hesapta kullanılıyor.');
                $this->redirect('/panel/profil');
            }
        }

        $db->prepare("
            UPDATE users SET first_name=?, last_name=?, phone=?, email=?
            WHERE id=?
        ")->execute([$firstName, $lastName, $phone, $email, $userId]);

        // Session'daki full_name güncelle
        $_SESSION['BT_PANEL']['full_name']   = $firstName . ' ' . $lastName;
        $_SESSION['BT_PANEL']['first_name']  = $firstName;
        $_SESSION['BT_PANEL']['last_name']   = $lastName;

        $this->flash('success', 'Profil güncellendi.');
        $this->redirect('/panel/profil');
    }

    public function changePassword(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'ortak', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();

        $db     = Database::getInstance()->getConnection();
        $userId = Auth::id();

        $current  = $_POST['current_password']  ?? '';
        $new      = $_POST['new_password']       ?? '';
        $confirm  = $_POST['confirm_password']   ?? '';

        if (!$current || !$new || !$confirm) {
            $this->flash('error', 'Tüm şifre alanları doldurulmalıdır.');
            $this->redirect('/panel/profil');
        }

        if ($new !== $confirm) {
            $this->flash('error', 'Yeni şifreler eşleşmiyor.');
            $this->redirect('/panel/profil');
        }

        if (strlen($new) < 4) {
            $this->flash('error', 'Yeni şifre en az 4 karakter olmalıdır.');
            $this->redirect('/panel/profil');
        }

        // Mevcut şifreyi doğrula
        $stmt = $db->prepare("SELECT password FROM users WHERE id=? LIMIT 1");
        $stmt->execute([$userId]);
        $row  = $stmt->fetch();

        if (!$row || !password_verify($current, $row['password'])) {
            $this->flash('error', 'Mevcut şifre hatalı.');
            $this->redirect('/panel/profil');
        }

        $db->prepare("UPDATE users SET password=? WHERE id=?")
           ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);

        $this->flash('success', 'Şifre başarıyla değiştirildi.');
        $this->redirect('/panel/profil');
    }

    // ----------------------------------------------------------------
    // PROFİL FOTOĞRAFI YÜKLE (öğrenci kendi fotoğrafını yükler)
    // ----------------------------------------------------------------

    public function updatePhoto(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'ortak', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $userId = Auth::id();
        $db     = Database::getInstance()->getConnection();

        if (empty($_FILES['photo']['tmp_name'])) {
            echo json_encode(['success' => false, 'error' => 'Dosya seçilmedi.']);
            exit;
        }

        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime    = mime_content_type($_FILES['photo']['tmp_name']);
        if (!isset($allowed[$mime])) {
            echo json_encode(['success' => false, 'error' => 'Sadece JPG, PNG veya WebP yükleyebilirsiniz.']);
            exit;
        }
        if ($_FILES['photo']['size'] > 2 * 1024 * 1024) {
            echo json_encode(['success' => false, 'error' => 'Dosya 2MB\'dan büyük olamaz.']);
            exit;
        }

        // Eski fotoğrafı sil
        $old = $db->prepare("SELECT photo_path FROM student_profiles WHERE user_id = ?");
        $old->execute([$userId]);
        $oldRow = $old->fetch();
        if ($oldRow && $oldRow['photo_path']) {
            $oldFile = APP_ROOT . '/' . $oldRow['photo_path'];
            if (file_exists($oldFile)) @unlink($oldFile);
        }

        $uploadDir = APP_ROOT . '/uploads/students';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        // Dosya adı: öğrenci adı (küçük harf, Türkçe normalize, boşluk → _)
        $rawName  = Auth::user()['first_name'] ?? 'ogrenci';
        $safeName = mb_strtolower(trim($rawName), 'UTF-8');
        $safeName = str_replace(['ı','ğ','ü','ş','ö','ç'], ['i','g','u','s','o','c'], $safeName);
        $safeName = preg_replace('/[^a-z0-9]+/', '_', $safeName);
        $safeName = trim($safeName, '_') ?: 'ogrenci';
        $fileName  = $safeName . '_' . time() . '.' . $allowed[$mime];
        move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . '/' . $fileName);
        $photoPath = 'uploads/students/' . $fileName;

        // student_profiles satırı yoksa oluştur
        $db->prepare("
            INSERT INTO student_profiles (user_id, photo_path)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE photo_path = VALUES(photo_path)
        ")->execute([$userId, $photoPath]);

        $base = defined('APP_BASE') ? APP_BASE : '';
        echo json_encode(['success' => true, 'url' => $base . '/' . $photoPath]);
        exit;
    }

    public function deletePhoto(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'ortak', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $userId = Auth::id();
        $db     = Database::getInstance()->getConnection();

        $old = $db->prepare("SELECT photo_path FROM student_profiles WHERE user_id = ?");
        $old->execute([$userId]);
        $row = $old->fetch();
        if ($row && $row['photo_path']) {
            $file = APP_ROOT . '/' . $row['photo_path'];
            if (file_exists($file)) @unlink($file);
        }

        $db->prepare("UPDATE student_profiles SET photo_path = NULL WHERE user_id = ?")
           ->execute([$userId]);

        echo json_encode(['success' => true]);
        exit;
    }

    // ----------------------------------------------------------------
    // İLK GİRİŞ — ZORUNLU ŞİFRE DEĞİŞTİRME
    // ----------------------------------------------------------------

    public function forcedChange(array $params = []): void
    {
        Auth::requireRole(['admin','yonetici','muhasebe','ortak','rehberlik','ogretmen','ogrenci','veli']);

        // Zorunluluk yoksa dashboard'a yönlendir
        if (empty(Auth::user()['must_change_password'])) {
            $this->redirect(Auth::user()['dashboard'] ?? '/panel');
        }

        $this->view('auth/forced_password_change', [
            'page_title' => 'Şifrenizi Değiştirin',
        ]);
    }

    public function forcedChangeSubmit(array $params = []): void
    {
        Auth::requireRole(['admin','yonetici','muhasebe','ortak','rehberlik','ogretmen','ogrenci','veli']);
        CSRF::verifyOrFail();

        if (empty(Auth::user()['must_change_password'])) {
            $this->redirect(Auth::user()['dashboard'] ?? '/panel');
        }

        $db     = Database::getInstance()->getConnection();
        $userId = Auth::id();
        $new    = $_POST['new_password']     ?? '';
        $confirm= $_POST['confirm_password'] ?? '';

        if (strlen($new) < 4) {
            $this->flash('error', 'Şifre en az 4 karakter olmalıdır.');
            $this->redirect('/panel/sifre-degistir');
        }
        if ($new !== $confirm) {
            $this->flash('error', 'Şifreler eşleşmiyor.');
            $this->redirect('/panel/sifre-degistir');
        }

        $db->prepare("UPDATE users SET password_hash=?, must_change_password=0 WHERE id=?")
           ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);

        // Oturum bayrağını temizle
        $_SESSION['auth']['must_change_password'] = false;

        $this->flash('success', 'Şifreniz başarıyla güncellendi. Hoş geldiniz!');
        $this->redirect(Auth::user()['dashboard'] ?? '/panel');
    }
}
