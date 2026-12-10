<?php
/**
 * ExpenseController — Gider Yönetimi
 *
 * Routes:
 *   GET  /panel/giderler           → index()
 *   POST /panel/gider/kaydet       → store()
 *   POST /panel/gider/{id}/guncelle → update()
 *   POST /panel/gider/{id}/sil     → destroy()
 */
class ExpenseController extends PanelController
{
    private static array $colCache = [];

    private function hasColumn(\PDO $db, string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (array_key_exists($key, self::$colCache)) {
            return self::$colCache[$key];
        }
        try {
            $stmt = $db->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
            $stmt->execute([$column]);
            self::$colCache[$key] = (bool) $stmt->fetch();
        } catch (\Throwable $e) {
            self::$colCache[$key] = false;
        }
        return self::$colCache[$key];
    }

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu']);
        Auth::requirePermission('expenses_read');
        $db           = Database::getInstance()->getConnection();
        $hasDeletedAt = $this->hasColumn($db, 'expenses', 'deleted_at');
        $pag          = $this->paginate(30);

        $categoryId = (int) $this->query('kategori', 0);
        $month      = $this->query('ay', '');
        $search     = trim($this->query('ara', ''));

        $where = [];
        $binds = [];

        if ($hasDeletedAt) {
            $where[] = 'e.deleted_at IS NULL';
        }
        if ($categoryId > 0) {
            $where[] = 'e.category_id = :cat';
            $binds[':cat'] = $categoryId;
        }
        if ($month !== '') {
            $where[] = 'DATE_FORMAT(e.expense_date, "%Y-%m") = :month';
            $binds[':month'] = $month;
        }
        // Seçili dönemin tarih aralığı (?tum=1 → tüm dönemler)
        $allTerms  = ($this->query('tum', '') === '1');
        $termRange = $allTerms ? null : TermController::dateRange();
        if ($termRange) {
            $where[] = 'e.expense_date BETWEEN :t_from AND :t_to';
            $binds[':t_from'] = $termRange[0];
            $binds[':t_to']   = $termRange[1];
        }
        if ($search !== '') {
            $where[] = "(e.description LIKE :s OR e.vendor LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("SELECT COUNT(*) FROM expenses e $whereStr");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT e.*,
                   ec.name AS category_name,
                   u.first_name AS entered_by_first, u.last_name AS entered_by_last
            FROM expenses e
            LEFT JOIN expense_categories ec ON ec.id = e.category_id
            LEFT JOIN users u ON u.id = e.entered_by
            $whereStr
            ORDER BY e.expense_date DESC, e.id DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $expenses = $stmt->fetchAll();

        $totalPages = (int) ceil($total / $pag['limit']);
        $categories = $db->query("SELECT id, name FROM expense_categories ORDER BY name")->fetchAll();

        // Aylık toplam (tüm filtreler olmadan sadece ay bazında)
        $mw = [];
        if ($hasDeletedAt) $mw[] = 'deleted_at IS NULL';
        if ($termRange)    $mw[] = "expense_date BETWEEN " . $db->quote($termRange[0]) . " AND " . $db->quote($termRange[1]);
        $monthlyWhere = $mw ? 'WHERE ' . implode(' AND ', $mw) : '';
        $monthlyStmt = $db->query("
            SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ay,
                   SUM(amount) AS toplam
            FROM expenses
            $monthlyWhere
            GROUP BY ay
            ORDER BY ay DESC
            LIMIT 12
        ");
        $monthlySums = $monthlyStmt->fetchAll(\PDO::FETCH_KEY_PAIR);

        $this->view('finance/expenses/index', [
            'page_title'  => 'Giderler',
            'expenses'    => $expenses,
            'categories'  => $categories,
            'monthlySums' => $monthlySums,
            'total'       => $total,
            'totalPages'  => $totalPages,
            'page'        => $pag['page'],
            'search'      => $search,
            'categoryId'  => $categoryId,
            'month'       => $month,
            'termRange'   => $termRange,
            'termName'    => (TermController::activeTerm()['name'] ?? ''),
            'canCreate'   => Auth::can('expenses_create'),
            'canUpdate'   => Auth::can('expenses_update'),
            'canDelete'   => Auth::can('expenses_delete'),
        ]);
    }

    // ----------------------------------------------------------------
    // KATEGORİ YÖNETİMİ (Admin)
    // ----------------------------------------------------------------

    public function categories(array $params = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();

        $categories = $db->query("
            SELECT ec.*, p.name AS parent_name,
                   (SELECT COUNT(*) FROM expenses WHERE category_id = ec.id) AS expense_count
            FROM expense_categories ec
            LEFT JOIN expense_categories p ON p.id = ec.parent_id
            ORDER BY COALESCE(ec.parent_id, ec.id), ec.parent_id IS NULL DESC, ec.name
        ")->fetchAll();

        $parents = $db->query(
            "SELECT id, name FROM expense_categories WHERE parent_id IS NULL ORDER BY name"
        )->fetchAll();

        $this->view('admin/expense_categories', [
            'page_title' => 'Gider Kategorileri',
            'categories' => $categories,
            'parents'    => $parents,
        ]);
    }

    public function storeCategory(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $name     = trim($_POST['name'] ?? '');
        $parentId = (int)($_POST['parent_id'] ?? 0) ?: null;

        if ($name === '') {
            $this->flash('error', 'Kategori adı boş olamaz.');
            $this->redirect('/panel/admin/gider-kategorileri');
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("INSERT INTO expense_categories (name, parent_id) VALUES (?, ?)")
           ->execute([$name, $parentId]);
        $categoryId = (int) $db->lastInsertId();

        if (class_exists('AuditService')) {
            AuditService::log(
                'EXPENSE_CATEGORY_CREATE',
                'expenses',
                'expense_category',
                $categoryId ?: null,
                null,
                ['name' => $name, 'parent_id' => $parentId]
            );
        }

        $this->flash('success', '"' . htmlspecialchars($name) . '" kategorisi eklendi.');
        $this->redirect('/panel/admin/gider-kategorileri');
    }

    public function deleteCategory(array $p = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $id = (int)($p['id'] ?? 0);
        $db = Database::getInstance()->getConnection();

        // Alt kategori veya bağlı gider varsa silme
        $s1 = $db->prepare("SELECT COUNT(*) FROM expense_categories WHERE parent_id = ?");
        $s1->execute([$id]);
        $subCount = (int)$s1->fetchColumn();

        $s2 = $db->prepare("SELECT COUNT(*) FROM expenses WHERE category_id = ?");
        $s2->execute([$id]);
        $expenseCount = (int)$s2->fetchColumn();

        if ($subCount > 0) {
            $this->flash('error', 'Alt kategorisi olan kategori silinemez.');
        } elseif ($expenseCount > 0) {
            $this->flash('error', 'Bu kategoriye bağlı gider kaydı var, silinemez.');
        } else {
            $oldStmt = $db->prepare("SELECT id, name, parent_id FROM expense_categories WHERE id = ? LIMIT 1");
            $oldStmt->execute([$id]);
            $oldCat = $oldStmt->fetch() ?: null;

            $db->prepare("DELETE FROM expense_categories WHERE id = ?")->execute([$id]);
            if (class_exists('AuditService') && $oldCat) {
                AuditService::log(
                    'EXPENSE_CATEGORY_DELETE',
                    'expenses',
                    'expense_category',
                    $id,
                    $oldCat,
                    null
                );
            }
            $this->flash('success', 'Kategori silindi.');
        }

        $this->redirect('/panel/admin/gider-kategorileri');
    }

    // ----------------------------------------------------------------
    // GİDER KAYDET
    // ----------------------------------------------------------------

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('expenses_create');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();

        $amount      = (float) str_replace(',', '.', $_POST['amount'] ?? 0);
        $expenseDate = trim($_POST['expense_date'] ?? date('Y-m-d'));
        $categoryId  = (int) ($_POST['category_id'] ?? 0) ?: null;
        $description = trim($_POST['description'] ?? '') ?: null;
        $vendor      = trim($_POST['vendor'] ?? '') ?: null;
        $method      = trim($_POST['payment_method'] ?? '') ?: null;

        if ($amount <= 0) {
            $this->flash('error', 'Tutar sıfırdan büyük olmalıdır.');
            $this->redirect('/panel/giderler');
        }

        $db->prepare("
            INSERT INTO expenses
                (category_id, amount, expense_date, description, vendor, payment_method, entered_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ")->execute([$categoryId, $amount, $expenseDate, $description, $vendor, $method, Auth::id()]);
        $expenseId = (int) $db->lastInsertId();
        TermIsolation::stamp($db, 'expenses', $expenseId, TermIsolation::termForDate($db, $expenseDate));

        if (class_exists('AuditService')) {
            AuditService::log(
                'EXPENSE_CREATE',
                'expenses',
                'expense',
                $expenseId ?: null,
                null,
                [
                    'category_id'    => $categoryId,
                    'amount'         => $amount,
                    'expense_date'   => $expenseDate,
                    'description'    => $description,
                    'vendor'         => $vendor,
                    'payment_method' => $method,
                ]
            );
        }

        $this->flash('success', '₺' . number_format($amount, 2, ',', '.') . ' gider kaydedildi.');
        $this->redirect('/panel/giderler');
    }

    // ----------------------------------------------------------------
    // GİDER GÜNCELLE
    // ----------------------------------------------------------------

    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('expenses_update');
        CSRF::verifyOrFail();

        $id           = (int) ($params['id'] ?? 0);
        $db           = Database::getInstance()->getConnection();
        $hasDeletedAt = $this->hasColumn($db, 'expenses', 'deleted_at');

        $sql = 'SELECT * FROM expenses WHERE id = ?' . ($hasDeletedAt ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1';
        $stmt = $db->prepare($sql);
        $stmt->execute([$id]);
        $expense = $stmt->fetch();

        if (!$expense) {
            $this->flash('error', 'Gider kaydı bulunamadı.');
            $this->redirect('/panel/giderler');
        }

        $amount      = round((float) str_replace(',', '.', (string) ($_POST['amount'] ?? 0)), 2);
        $expenseDate = trim((string) ($_POST['expense_date'] ?? $expense['expense_date']));
        $categoryId  = (int) ($_POST['category_id'] ?? 0) ?: null;
        $description = trim((string) ($_POST['description'] ?? '')) ?: null;
        $vendor      = trim((string) ($_POST['vendor'] ?? '')) ?: null;
        $method      = trim((string) ($_POST['payment_method'] ?? '')) ?: null;

        if ($amount <= 0) {
            $this->flash('error', 'Tutar sıfırdan büyük olmalıdır.');
            $this->redirect('/panel/giderler');
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $expenseDate, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $this->flash('error', 'Geçerli bir tarih giriniz.');
            $this->redirect('/panel/giderler');
        }

        try {
            $db->prepare("
                UPDATE expenses
                SET category_id = ?, amount = ?, expense_date = ?, description = ?, vendor = ?, payment_method = ?
                WHERE id = ?
            ")->execute([$categoryId, $amount, $expenseDate, $description, $vendor, $method, $id]);

            if (class_exists('AuditService')) {
                AuditService::log(
                    'EXPENSE_UPDATE',
                    'expenses',
                    'expense',
                    $id,
                    [
                        'category_id'    => $expense['category_id'] ? (int) $expense['category_id'] : null,
                        'amount'         => (float) $expense['amount'],
                        'expense_date'   => $expense['expense_date'],
                        'description'    => $expense['description'],
                        'vendor'         => $expense['vendor'],
                        'payment_method' => $expense['payment_method'],
                    ],
                    [
                        'category_id'    => $categoryId,
                        'amount'         => $amount,
                        'expense_date'   => $expenseDate,
                        'description'    => $description,
                        'vendor'         => $vendor,
                        'payment_method' => $method,
                    ]
                );
            }

            $this->flash('success', 'Gider kaydı güncellendi.');
        } catch (\Exception $e) {
            $this->flash('error', 'Gider güncellenemedi: ' . $e->getMessage());
        }

        $this->redirect('/panel/giderler');
    }

    // ----------------------------------------------------------------
    // GİDER SİL (Soft-delete varsa deleted_at, yoksa kalıcı DELETE)
    // ----------------------------------------------------------------

    public function destroy(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe']);
        Auth::requirePermission('expenses_delete');
        CSRF::verifyOrFail();

        $id           = (int) ($params['id'] ?? 0);
        $db           = Database::getInstance()->getConnection();
        $hasDeletedAt = $this->hasColumn($db, 'expenses', 'deleted_at');

        $sql = 'SELECT * FROM expenses WHERE id = ?' . ($hasDeletedAt ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1';
        $stmt = $db->prepare($sql);
        $stmt->execute([$id]);
        $expense = $stmt->fetch();

        if (!$expense) {
            $this->flash('error', 'Gider kaydı bulunamadı.');
            $this->redirect('/panel/giderler');
        }

        try {
            if ($hasDeletedAt) {
                if ($this->hasColumn($db, 'expenses', 'deleted_by')) {
                    $db->prepare("UPDATE expenses SET deleted_at = NOW(), deleted_by = ? WHERE id = ?")
                       ->execute([Auth::id(), $id]);
                } else {
                    $db->prepare("UPDATE expenses SET deleted_at = NOW() WHERE id = ?")
                       ->execute([$id]);
                }
                $softDeleted = true;
            } else {
                $db->prepare("DELETE FROM expenses WHERE id = ?")->execute([$id]);
                $softDeleted = false;
            }

            if (class_exists('AuditService')) {
                AuditService::log(
                    'EXPENSE_DELETE',
                    'expenses',
                    'expense',
                    $id,
                    [
                        'category_id'    => $expense['category_id'] ? (int) $expense['category_id'] : null,
                        'amount'         => (float) $expense['amount'],
                        'expense_date'   => $expense['expense_date'],
                        'description'    => $expense['description'],
                        'vendor'         => $expense['vendor'],
                        'payment_method' => $expense['payment_method'],
                    ],
                    [
                        'deleted'     => true,
                        'soft_delete' => $softDeleted,
                    ]
                );
            }

            $this->flash('success', 'Gider kaydı silindi.');
        } catch (\Exception $e) {
            $this->flash('error', 'Gider silinemedi: ' . $e->getMessage());
        }

        $this->redirect('/panel/giderler');
    }
}
