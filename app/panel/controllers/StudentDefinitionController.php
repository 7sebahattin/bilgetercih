<?php
/**
 * StudentDefinitionController — Tanımlar & Ayarlar → Öğrenci Tanımları (v56)
 *
 * Referans, Kurs Tipi ve Alan Bölüm Dal seçim listelerinin yönetimi.
 */
class StudentDefinitionController extends PanelController
{
    private const ALLOWED_ROLES = ['admin', 'yonetici'];

    private function guard(): void
    {
        Auth::requireRole(self::ALLOWED_ROLES);
        if (Auth::role() !== 'admin') {
            Auth::requirePermission('students_update');
        }
    }

    public function index(array $params = []): void
    {
        $this->guard();
        $db = Database::getInstance()->getConnection();
        StudentDefinitions::ensureSchema($db);

        $grouped = StudentDefinitions::grouped($db, false);

        $this->view('admin/student_definitions', [
            'page_title' => 'Öğrenci Tanımları',
            'categories' => StudentDefinitions::CATEGORIES,
            'grouped'    => $grouped,
        ]);
    }

    public function store(array $params = []): void
    {
        $this->guard();
        CSRF::verifyOrFail();

        $category = trim((string) ($_POST['category'] ?? ''));
        $name     = StudentDefinitions::normalizeName((string) ($_POST['name'] ?? ''));

        if (!StudentDefinitions::isValidCategory($category)) {
            $this->flash('error', 'Geçersiz tanım kategorisi.');
            $this->redirect('/panel/admin/ogrenci-tanimlari');
        }
        if ($name === null) {
            $this->flash('error', 'Tanım adı boş olamaz (en fazla 150 karakter).');
            $this->redirect('/panel/admin/ogrenci-tanimlari');
        }

        $db = Database::getInstance()->getConnection();
        StudentDefinitions::ensureSchema($db);

        try {
            $dup = $db->prepare("SELECT id FROM `" . StudentDefinitions::TABLE . "` WHERE category = ? AND name = ? LIMIT 1");
            $dup->execute([$category, $name]);
            if ($dup->fetchColumn()) {
                $this->flash('error', "«{$name}» bu listede zaten kayıtlı.");
                $this->redirect('/panel/admin/ogrenci-tanimlari');
            }

            $maxSort = $db->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM `" . StudentDefinitions::TABLE . "` WHERE category = ?");
            $maxSort->execute([$category]);
            $nextSort = ((int) $maxSort->fetchColumn()) + 10;

            $db->prepare("
                INSERT INTO `" . StudentDefinitions::TABLE . "` (category, name, sort_order, is_active)
                VALUES (?, ?, ?, 1)
            ")->execute([$category, $name, $nextSort]);

            $newId = (int) $db->lastInsertId();
            AuditService::log('STUDENT_DEF_CREATE', 'student_definitions', $newId, [
                'category' => $category,
                'name'     => $name,
            ]);
            $this->flash('success', "«{$name}» eklendi.");
        } catch (\Throwable $e) {
            error_log('[StudentDefinitionController::store] ' . $e->getMessage());
            $this->flash('error', 'Tanım eklenirken hata oluştu.');
        }

        $this->redirect('/panel/admin/ogrenci-tanimlari');
    }

    public function update(array $params = []): void
    {
        $this->guard();
        CSRF::verifyOrFail();

        $id   = (int) ($params['id'] ?? 0);
        $name = StudentDefinitions::normalizeName((string) ($_POST['name'] ?? ''));
        if ($id <= 0 || $name === null) {
            $this->flash('error', 'Geçerli bir tanım adı giriniz.');
            $this->redirect('/panel/admin/ogrenci-tanimlari');
        }

        $db = Database::getInstance()->getConnection();
        StudentDefinitions::ensureSchema($db);

        try {
            $cur = $db->prepare("SELECT id, category, name FROM `" . StudentDefinitions::TABLE . "` WHERE id = ? LIMIT 1");
            $cur->execute([$id]);
            $row = $cur->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                $this->flash('error', 'Tanım bulunamadı.');
                $this->redirect('/panel/admin/ogrenci-tanimlari');
            }

            $dup = $db->prepare("SELECT id FROM `" . StudentDefinitions::TABLE . "` WHERE category = ? AND name = ? AND id != ? LIMIT 1");
            $dup->execute([$row['category'], $name, $id]);
            if ($dup->fetchColumn()) {
                $this->flash('error', "«{$name}» bu listede zaten kayıtlı.");
                $this->redirect('/panel/admin/ogrenci-tanimlari');
            }

            $db->prepare("UPDATE `" . StudentDefinitions::TABLE . "` SET name = ? WHERE id = ?")
               ->execute([$name, $id]);

            AuditService::log('STUDENT_DEF_UPDATE', 'student_definitions', $id, [
                'category' => $row['category'],
                'old_name' => $row['name'],
                'new_name' => $name,
            ]);
            $this->flash('success', "«{$name}» güncellendi.");
        } catch (\Throwable $e) {
            error_log('[StudentDefinitionController::update] ' . $e->getMessage());
            $this->flash('error', 'Tanım güncellenirken hata oluştu.');
        }

        $this->redirect('/panel/admin/ogrenci-tanimlari');
    }

    public function toggle(array $params = []): void
    {
        $this->guard();
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            $this->redirect('/panel/admin/ogrenci-tanimlari');
        }

        $db = Database::getInstance()->getConnection();
        StudentDefinitions::ensureSchema($db);

        try {
            $cur = $db->prepare("SELECT id, name, is_active FROM `" . StudentDefinitions::TABLE . "` WHERE id = ? LIMIT 1");
            $cur->execute([$id]);
            $row = $cur->fetch(\PDO::FETCH_ASSOC);
            if ($row) {
                $next = (int) $row['is_active'] === 1 ? 0 : 1;
                $db->prepare("UPDATE `" . StudentDefinitions::TABLE . "` SET is_active = ? WHERE id = ?")
                   ->execute([$next, $id]);
                AuditService::log('STUDENT_DEF_TOGGLE', 'student_definitions', $id, [
                    'name'      => $row['name'],
                    'is_active' => $next,
                ]);
                $this->flash('success', '«' . $row['name'] . '» ' . ($next ? 'aktif' : 'pasif') . ' yapıldı.');
            }
        } catch (\Throwable $e) {
            error_log('[StudentDefinitionController::toggle] ' . $e->getMessage());
            $this->flash('error', 'Durum değiştirilirken hata oluştu.');
        }

        $this->redirect('/panel/admin/ogrenci-tanimlari');
    }

    public function delete(array $params = []): void
    {
        $this->guard();
        Auth::requirePermission('students_delete'); // v95: silme yalnız müdürde
        CSRF::verifyOrFail();

        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) {
            $this->redirect('/panel/admin/ogrenci-tanimlari');
        }

        $db = Database::getInstance()->getConnection();
        StudentDefinitions::ensureSchema($db);

        try {
            $cur = $db->prepare("SELECT id, category, name FROM `" . StudentDefinitions::TABLE . "` WHERE id = ? LIMIT 1");
            $cur->execute([$id]);
            $row = $cur->fetch(\PDO::FETCH_ASSOC);
            if ($row) {
                TrashBin::remove($db, 'ogrenci_tanim', (string) $row['name'] . ' (' . (string) $row['category'] . ')',
                    [[StudentDefinitions::TABLE, 'id = ?', [$id]]], [], Auth::id());
                AuditService::log('STUDENT_DEF_DELETE', 'student_definitions', $id, [
                    'category' => $row['category'],
                    'name'     => $row['name'],
                ]);
                $this->flash('success', '«' . $row['name'] . '» silindi.');
            }
        } catch (\Throwable $e) {
            error_log('[StudentDefinitionController::delete] ' . $e->getMessage());
            $this->flash('error', 'Tanım silinirken hata oluştu.');
        }

        $this->redirect('/panel/admin/ogrenci-tanimlari');
    }
}
