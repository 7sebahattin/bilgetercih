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

        $gradeReady = GradeFees::ready($db);

        $this->view('admin/student_definitions', [
            'gradeReady' => $gradeReady,
            'gradeRows'  => $gradeReady ? GradeFees::rows($db) : [],
            'canSeeFees' => Auth::can('finance_read'),
            'canEditFees' => Auth::can('finance_settings'),
            'page_title' => 'Öğrenci Tanımları',
            'categories' => StudentDefinitions::CATEGORIES,
            'grouped'    => $grouped,
        ]);
    }

    /** POST …/sinif-ekle — yeni okul sınıfı (v116). */
    public function addGrade(array $params = []): void
    {
        $this->guard();
        CSRF::verifyOrFail();
        SubmitGuard::once();
        $back = '/panel/admin/ogrenci-tanimlari';
        $db   = Database::getInstance()->getConnection();
        $name = GradeFees::normalizeName((string) ($_POST['grade_name'] ?? ''));
        if (!GradeFees::ready($db) || $name === null) {
            $this->flash('error', 'Geçerli bir sınıf adı yazın (en fazla 30 karakter).');
            $this->redirect($back);
        }
        foreach (GradeFees::rows($db) as $r) {
            if (StudentExcel::fold((string) $r['name']) === StudentExcel::fold($name)) {
                $this->flash('error', "«{$name}» listede zaten var.");
                $this->redirect($back);
            }
        }
        $db->prepare("
            INSERT INTO `" . StudentDefinitions::TABLE . "` (category, name, sort_order, is_active)
            SELECT ?, ?, COALESCE(MAX(sort_order), 0) + 10, 1 FROM `" . StudentDefinitions::TABLE . "` WHERE category = ?
        ")->execute([GradeFees::CATEGORY, $name, GradeFees::CATEGORY]);
        AuditService::log('STUDENT_DEF_CREATE', 'student_definitions', (int) $db->lastInsertId(), [
            'category' => GradeFees::CATEGORY, 'name' => $name,
        ]);
        $this->flash('success', "«{$name}» eklendi.");
        $this->redirect($back);
    }

    /**
     * POST …/siniflar — okul sınıfları toplu kayıt: durum (students_update), ücretler (finance_settings).
     * Hazır sınıfların adı değişmez; sonradan eklenenin adı değişirse kayıtlı öğrenciler de yeni ada geçer.
     */
    public function saveGrades(array $params = []): void
    {
        $this->guard();
        CSRF::verifyOrFail();
        $back = '/panel/admin/ogrenci-tanimlari';
        $db   = Database::getInstance()->getConnection();
        if (!GradeFees::ready($db)) {
            $this->flash('error', 'Önce Migrasyon Merkezi\'nde «Okul Sınıfı ve Ücret Tanımları» kartı çalıştırılmalı.');
            $this->redirect($back);
        }
        $editFees = Auth::can('finance_settings');
        $input    = is_array($_POST['sinif'] ?? null) ? $_POST['sinif'] : [];
        $rows     = GradeFees::rows($db);
        $names    = [];
        foreach ($rows as $r) {
            $names[(int) $r['id']] = StudentExcel::fold((string) $r['name']);
        }
        $changed = [];

        $db->beginTransaction();
        try {
            foreach ($rows as $r) {
                $id = (int) $r['id'];
                if (!is_array($input[$id] ?? null)) {
                    continue;
                }
                $in  = $input[$id];
                $set = ['is_active' => empty($in['aktif']) ? 0 : 1];

                $old = (string) $r['name'];
                if (!GradeFees::isBuiltin($old) && isset($in['ad'])) {
                    $new = GradeFees::normalizeName((string) $in['ad']);
                    if ($new !== null && $new !== $old) {
                        $others = $names;
                        unset($others[$id]);
                        if (!in_array(StudentExcel::fold($new), $others, true)) {
                            $set['name'] = $new;
                            $names[$id]  = StudentExcel::fold($new);
                        }
                    }
                }
                if ($editFees) {
                    foreach (['yaz' => 'ucret_yaz', 'kis' => 'ucret_kis', 'yayin' => 'ucret_yayin'] as $key => $col) {
                        $raw = trim((string) ($in[$key] ?? ''));
                        $set[$col] = $raw === '' ? null : max(0, min(GradeFees::MAX_AMOUNT, FinanceV2::parseLira($raw)));
                    }
                }

                $diff = [];
                foreach ($set as $col => $v) {
                    $was = $r[$col] === null ? null : (string) $r[$col];
                    if (($v === null ? null : (string) $v) !== $was) {
                        $diff[$col] = [$r[$col], $v];
                    }
                }
                if ($diff === []) {
                    continue;
                }
                $cols = implode(', ', array_map(static fn($c) => "`{$c}` = ?", array_keys($set)));
                $db->prepare("UPDATE `" . StudentDefinitions::TABLE . "` SET {$cols} WHERE id = ?")
                   ->execute(array_merge(array_values($set), [$id]));
                if (isset($set['name'])) {
                    GradeFees::renameUsages($db, $old, $set['name']);
                }
                $changed[$old] = $diff;
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[StudentDefinitionController::saveGrades] ' . $e->getMessage());
            $this->flash('error', 'Okul sınıfları kaydedilemedi.');
            $this->redirect($back);
        }
        if ($changed !== []) {
            AuditService::log('STUDENT_DEF_UPDATE', 'student_definitions', 0, ['category' => GradeFees::CATEGORY, 'changes' => $changed]);
        }
        $this->flash($changed === [] ? 'info' : 'success', $changed === [] ? 'Değişiklik yok.' : 'Okul sınıfları kaydedildi.');
        $this->redirect($back);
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
            if (!$row || $row['category'] === GradeFees::CATEGORY) {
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
            if ($row && $row['category'] === GradeFees::CATEGORY && GradeFees::isBuiltin((string) $row['name'])) {
                $this->flash('error', 'Hazır sınıflar silinemez; «Aktif» işaretini kaldırabilirsiniz.');
                $this->redirect('/panel/admin/ogrenci-tanimlari');
            }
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
