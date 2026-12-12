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
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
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
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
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
        $_SESSION['auth']['full_name']   = $firstName . ' ' . $lastName;
        $_SESSION['auth']['first_name']  = $firstName;
        $_SESSION['auth']['last_name']   = $lastName;

        $this->flash('success', 'Profil güncellendi.');
        $this->redirect('/panel/profil');
    }

    public function changePassword(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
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
        $stmt = $db->prepare("SELECT password_hash FROM users WHERE id=? LIMIT 1");
        $stmt->execute([$userId]);
        $row  = $stmt->fetch();

        if (!$row || !password_verify($current, $row['password_hash'])) {
            $this->flash('error', 'Mevcut şifre hatalı.');
            $this->redirect('/panel/profil');
        }

        $db->prepare("UPDATE users SET password_hash=? WHERE id=?")
           ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);

        $this->flash('success', 'Şifre başarıyla değiştirildi.');
        $this->redirect('/panel/profil');
    }

    // ----------------------------------------------------------------
    // PROFİL FOTOĞRAFI YÜKLE (öğrenci kendi fotoğrafını yükler)
    // ----------------------------------------------------------------

    public function updatePhoto(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $userId = Auth::id();
        $db     = Database::getInstance()->getConnection();

        $file = $_FILES['photo'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            $msg = in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Dosya 2MB\'dan büyük olamaz.'
                : 'Dosya seçilmedi veya yüklenemedi.';
            echo json_encode(['success' => false, 'error' => $msg]);
            exit;
        }

        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime    = function_exists('mime_content_type') ? (string) mime_content_type($file['tmp_name']) : '';
        if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
            echo json_encode(['success' => false, 'error' => 'Sadece JPG, PNG veya WebP yükleyebilirsiniz.']);
            exit;
        }
        if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
            echo json_encode(['success' => false, 'error' => 'Dosya 2MB\'dan büyük olamaz.']);
            exit;
        }

        $uploadDir = APP_ROOT . '/uploads/students';
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
            echo json_encode(['success' => false, 'error' => 'Yükleme dizini oluşturulamadı.']);
            exit;
        }

        // Dosya adı: kullanıcı adı (küçük harf, Türkçe normalize, boşluk → _) + userId
        $rawName  = Auth::user()['first_name'] ?? 'kullanici';
        $safeName = mb_strtolower(trim($rawName), 'UTF-8');
        $safeName = str_replace(['ı','ğ','ü','ş','ö','ç'], ['i','g','u','s','o','c'], $safeName);
        $safeName = preg_replace('/[^a-z0-9]+/', '_', $safeName);
        $safeName = trim($safeName, '_') ?: 'kullanici';
        $fileName  = $safeName . '_' . $userId . '_' . time() . '.' . $allowed[$mime];
        $destFile  = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file($file['tmp_name'], $destFile)) {
            echo json_encode(['success' => false, 'error' => 'Dosya kaydedilemedi.']);
            exit;
        }
        $photoPath = 'uploads/students/' . $fileName;

        // Mevcut profil satırını kontrol et (gereksiz çoklu satır oluşmasını önle)
        try {
            $old = $db->prepare("SELECT user_id, photo_path FROM student_profiles WHERE user_id = ? LIMIT 1");
            $old->execute([$userId]);
            $oldRow = $old->fetch();

            if ($oldRow) {
                $db->prepare("UPDATE student_profiles SET photo_path = ? WHERE user_id = ?")
                   ->execute([$photoPath, $userId]);
            } else {
                // layouts/main.php:43 tüm rollerin fotosunu student_profiles.photo_path üzerinden okur
                $db->prepare("INSERT INTO student_profiles (user_id, photo_path) VALUES (?, ?)")
                   ->execute([$userId, $photoPath]);
            }
        } catch (\Throwable $e) {
            @unlink($destFile);
            error_log('ProfileController::updatePhoto DB error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Fotoğraf veritabanına kaydedilemedi.']);
            exit;
        }

        // DB güncellendikten sonra eski fotoğrafı sil
        if (!empty($oldRow['photo_path']) && $oldRow['photo_path'] !== $photoPath) {
            $oldRel = ltrim((string) $oldRow['photo_path'], '/');
            if (str_starts_with($oldRel, 'uploads/') && !str_contains($oldRel, '..')) {
                $oldFile = APP_ROOT . '/' . $oldRel;
                if (is_file($oldFile)) @unlink($oldFile);
            }
        }

        $base = defined('APP_BASE') ? APP_BASE : '';
        echo json_encode(['success' => true, 'url' => $base . '/' . $photoPath]);
        exit;
    }

    public function deletePhoto(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $userId = Auth::id();
        $db     = Database::getInstance()->getConnection();

        try {
            $old = $db->prepare("SELECT photo_path FROM student_profiles WHERE user_id = ?");
            $old->execute([$userId]);
            foreach ($old->fetchAll() as $row) {
                if (!empty($row['photo_path'])) {
                    $rel = ltrim((string) $row['photo_path'], '/');
                    if (str_starts_with($rel, 'uploads/') && !str_contains($rel, '..')) {
                        $file = APP_ROOT . '/' . $rel;
                        if (is_file($file)) @unlink($file);
                    }
                }
            }

            $db->prepare("UPDATE student_profiles SET photo_path = NULL WHERE user_id = ?")
               ->execute([$userId]);
        } catch (\Throwable $e) {
            error_log('ProfileController::deletePhoto DB error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Fotoğraf silinemedi.']);
            exit;
        }

        echo json_encode(['success' => true]);
        exit;
    }

    // ----------------------------------------------------------------
    // İLK GİRİŞ — ZORUNLU ŞİFRE DEĞİŞTİRME
    // ----------------------------------------------------------------

    public function forcedChange(array $params = []): void
    {
        Auth::requireRole(['admin','yonetici','muhasebe','kurucu','rehberlik','ogretmen','ogrenci','veli']);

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
        Auth::requireRole(['admin','yonetici','muhasebe','kurucu','rehberlik','ogretmen','ogrenci','veli']);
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
        TeacherAccounts::clearTempExpiry($db, (int) $userId); // geçici şifre süresi artık geçersiz (v23)

        // Oturum bayrağını temizle
        $_SESSION['auth']['must_change_password'] = false;

        $this->flash('success', 'Şifreniz başarıyla güncellendi. Hoş geldiniz!');
        $this->redirect(Auth::user()['dashboard'] ?? '/panel');
    }
}
