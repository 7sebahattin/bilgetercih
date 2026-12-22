<?php
/**
 * WebsiteController — Vitrin (Herkese Açık Sayfa) İçerik Yönetimi
 *
 * Routes:
 *   GET  /panel/website               → index()   (?tab=anasayfa|yks|yorumlar|galeri)
 *   POST /panel/website/ekle          → store()
 *   POST /panel/website/{id}/guncelle → update()
 *   POST /panel/website/{id}/sil      → destroy()
 */
class WebsiteController extends PanelController
{
    private const YKS_MISSING = 'YKS içerik tablosu henüz kurulmadı. Süper Admin → Migrasyon Merkezi\'nden «Oturum Jetonu Özeti & Kurulum Tabloları (v65)» kartını çalıştırın.';

    /**
     * yks_content tablosu «security_v65» migrasyon kartıyla kurulur (v65: sayfa açılışında DDL /
     * yetki INSERT'i çalıştırılmaz; website_* yetkileri «full_permissions» kataloğundadır).
     */
    private function yksReady(\PDO $db): bool
    {
        return SchemaCache::tableExists($db, 'yks_content');
    }

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('website_read');
        $db  = Database::getInstance()->getConnection();
        $tab = $this->query('tab', 'anasayfa');
        $yksReady = $this->yksReady($db);

        switch ($tab) {
            case 'yks':
                $items = $yksReady ? $db->query("SELECT * FROM yks_content ORDER BY sort_order, id")->fetchAll() : [];
                break;
            case 'yorumlar':
                $items = $db->query("SELECT * FROM testimonials ORDER BY id DESC")->fetchAll();
                break;
            case 'galeri':
                $items = $db->query("SELECT * FROM gallery ORDER BY sort_order, id DESC")->fetchAll();
                break;
            default:
                $tab   = 'anasayfa';
                $items = $db->query("SELECT * FROM featured_students ORDER BY id DESC")->fetchAll();
                break;
        }

        $this->view('website/index', [
            'page_title' => 'Web Sitesi',
            'activeTab'  => $tab,
            'items'      => $items,
            'yksReady'   => $yksReady,
        ]);
    }

    // ── EKLE ────────────────────────────────────────────────────
    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('website_create');
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $db      = Database::getInstance()->getConnection();
        $section = trim($_POST['section'] ?? '');

        try {
            switch ($section) {
                case 'anasayfa':
                    $name       = trim($_POST['name']       ?? '');
                    $rankText   = trim($_POST['rank_text']  ?? '');
                    $university = trim($_POST['university'] ?? '');
                    if (!$name) throw new \Exception('Ad zorunludur.');
                    $imagePath = $this->uploadImage('photo', 'uploads/website/students') ?? '';
                    $db->prepare("INSERT INTO featured_students (name, rank_text, university, image_path, is_active) VALUES (?,?,?,?,1)")
                       ->execute([$name, $rankText, $university, $imagePath]);
                    break;

                case 'yks':
                    if (!$this->yksReady($db)) throw new \Exception(self::YKS_MISSING);
                    $type  = in_array($_POST['type'] ?? '', ['blog_kart','alinti']) ? $_POST['type'] : 'blog_kart';
                    $title = trim($_POST['title'] ?? '');
                    $body  = trim($_POST['body']  ?? '');
                    $sort  = (int)($_POST['sort_order'] ?? 0);
                    if (!$title) throw new \Exception('Başlık zorunludur.');
                    $db->prepare("INSERT INTO yks_content (type, title, body, sort_order, is_active) VALUES (?,?,?,?,1)")
                       ->execute([$type, $title, $body, $sort]);
                    break;

                case 'yorumlar':
                    $author  = trim($_POST['author']  ?? '');
                    $content = trim($_POST['content'] ?? '');
                    if (!$author || !$content) throw new \Exception('Yazar ve içerik zorunludur.');
                    $db->prepare("INSERT INTO testimonials (author, content, is_active) VALUES (?,?,1)")
                       ->execute([$author, $content]);
                    break;

                case 'galeri':
                    $altText   = trim($_POST['alt_text']   ?? '');
                    $sort      = (int)($_POST['sort_order'] ?? 0);
                    $imagePath = $this->uploadImage('photo', 'uploads/website/gallery');
                    if (!$imagePath) throw new \Exception('Fotoğraf seçilmedi.');
                    $db->prepare("INSERT INTO gallery (image_path, alt_text, sort_order) VALUES (?,?,?)")
                       ->execute([$imagePath, $altText, $sort]);
                    break;

                default:
                    throw new \Exception('Geçersiz bölüm.');
            }
            echo json_encode(['success' => true]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ── GÜNCELLE ────────────────────────────────────────────────
    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('website_update');
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $db      = Database::getInstance()->getConnection();
        $id      = (int)($params['id'] ?? 0);
        $section = trim($_POST['section'] ?? '');

        try {
            switch ($section) {
                case 'anasayfa':
                    $name       = trim($_POST['name']       ?? '');
                    $rankText   = trim($_POST['rank_text']  ?? '');
                    $university = trim($_POST['university'] ?? '');
                    $isActive   = (int)($_POST['is_active'] ?? 1);
                    if (!$name) throw new \Exception('Ad zorunludur.');
                    $newPath = $this->uploadImage('photo', 'uploads/website/students');
                    if ($newPath) {
                        $this->deleteOldImage('featured_students', 'image_path', $id, $db);
                        $db->prepare("UPDATE featured_students SET name=?,rank_text=?,university=?,image_path=?,is_active=? WHERE id=?")
                           ->execute([$name, $rankText, $university, $newPath, $isActive, $id]);
                    } else {
                        $db->prepare("UPDATE featured_students SET name=?,rank_text=?,university=?,is_active=? WHERE id=?")
                           ->execute([$name, $rankText, $university, $isActive, $id]);
                    }
                    break;

                case 'yks':
                    if (!$this->yksReady($db)) throw new \Exception(self::YKS_MISSING);
                    $type     = in_array($_POST['type'] ?? '', ['blog_kart','alinti']) ? $_POST['type'] : 'blog_kart';
                    $title    = trim($_POST['title']      ?? '');
                    $body     = trim($_POST['body']       ?? '');
                    $sort     = (int)($_POST['sort_order'] ?? 0);
                    $isActive = (int)($_POST['is_active']  ?? 1);
                    if (!$title) throw new \Exception('Başlık zorunludur.');
                    $db->prepare("UPDATE yks_content SET type=?,title=?,body=?,sort_order=?,is_active=? WHERE id=?")
                       ->execute([$type, $title, $body, $sort, $isActive, $id]);
                    break;

                case 'yorumlar':
                    $author   = trim($_POST['author']   ?? '');
                    $content  = trim($_POST['content']  ?? '');
                    $isActive = (int)($_POST['is_active'] ?? 1);
                    if (!$author || !$content) throw new \Exception('Yazar ve içerik zorunludur.');
                    $db->prepare("UPDATE testimonials SET author=?,content=?,is_active=? WHERE id=?")
                       ->execute([$author, $content, $isActive, $id]);
                    break;

                case 'galeri':
                    $altText  = trim($_POST['alt_text']   ?? '');
                    $sort     = (int)($_POST['sort_order'] ?? 0);
                    $newPath  = $this->uploadImage('photo', 'uploads/website/gallery');
                    if ($newPath) {
                        $this->deleteOldImage('gallery', 'image_path', $id, $db);
                        $db->prepare("UPDATE gallery SET image_path=?,alt_text=?,sort_order=? WHERE id=?")
                           ->execute([$newPath, $altText, $sort, $id]);
                    } else {
                        $db->prepare("UPDATE gallery SET alt_text=?,sort_order=? WHERE id=?")
                           ->execute([$altText, $sort, $id]);
                    }
                    break;

                default:
                    throw new \Exception('Geçersiz bölüm.');
            }
            echo json_encode(['success' => true]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ── SİL ─────────────────────────────────────────────────────
    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('website_delete');
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $db      = Database::getInstance()->getConnection();
        $id      = (int)($params['id'] ?? 0);
        $section = trim($_POST['section'] ?? '');

        $tableMap = [
            'anasayfa' => ['featured_students', 'image_path'],
            'galeri'   => ['gallery',           'image_path'],
            'yorumlar' => ['testimonials',       null],
            'yks'      => ['yks_content',        null],
        ];

        if (!isset($tableMap[$section])) {
            echo json_encode(['success' => false, 'error' => 'Geçersiz bölüm.']);
            exit;
        }

        [$table, $imgCol] = $tableMap[$section];
        $cur = $db->prepare("SELECT * FROM {$table} WHERE id=?");
        $cur->execute([$id]);
        $row = $cur->fetch(\PDO::FETCH_ASSOC) ?: [];
        if (TrashBin::ready($db)) {
            // Resim çöp kutusu süresince durur; kalıcı silinince TrashBin siler.
            $files = ($imgCol && !empty($row[$imgCol])) ? [(string) $row[$imgCol]] : [];
            $labels = ['anasayfa' => 'BAŞARILI ÖĞRENCİ', 'galeri' => 'GALERİ', 'yorumlar' => 'YORUM', 'yks' => 'YKS İÇERİĞİ'];
            $name = (string) ($row['name'] ?? $row['title'] ?? $row['caption'] ?? $row['author_name'] ?? '');
            $title = trim(($name !== '' ? $name . ' — ' : '') . $labels[$section], ' —');
            TrashBin::remove($db, 'website', $title, [[$table, 'id = ?', [$id]]], ['files' => $files], Auth::id());
        } else {
            if ($imgCol) $this->deleteOldImage($table, $imgCol, $id, $db);
            $db->prepare("DELETE FROM {$table} WHERE id=?")->execute([$id]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    // ── Yardımcılar ─────────────────────────────────────────────
    private function uploadImage(string $field, string $dir): ?string
    {
        if (empty($_FILES[$field]['tmp_name'])) return null;
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime    = mime_content_type($_FILES[$field]['tmp_name']);
        if (!isset($allowed[$mime])) throw new \Exception('Sadece JPG, PNG veya WebP kabul edilir.');
        if ($_FILES[$field]['size'] > 3 * 1024 * 1024) throw new \Exception('Dosya 3MB\'dan büyük olamaz.');
        $absDir  = APP_ROOT . '/' . $dir;
        if (!is_dir($absDir)) mkdir($absDir, 0755, true);
        $base    = preg_replace('/[^a-z0-9]/', '_', strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_FILENAME)));
        $base    = trim($base, '_') ?: 'img';
        $fname   = $base . '_' . time() . '.' . $allowed[$mime];
        move_uploaded_file($_FILES[$field]['tmp_name'], $absDir . '/' . $fname);
        return $dir . '/' . $fname;
    }

    private function deleteOldImage(string $table, string $col, int $id, \PDO $db): void
    {
        $row = $db->prepare("SELECT {$col} FROM {$table} WHERE id=?");
        $row->execute([$id]);
        $r = $row->fetch();
        if ($r && $r[$col] && file_exists(APP_ROOT . '/' . $r[$col])) {
            @unlink(APP_ROOT . '/' . $r[$col]);
        }
    }
}
