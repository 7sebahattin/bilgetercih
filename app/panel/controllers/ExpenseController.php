<?php
/**
 * ExpenseController — Gider Yönetimi
 *
 * Routes:
 *   GET  /panel/giderler      → index()
 *   POST /panel/gider/kaydet  → store()
 */
class ExpenseController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'ortak']);
        Auth::requirePermission('expenses_read');
        $db  = Database::getInstance()->getConnection();
        $pag = $this->paginate(30);

        $categoryId = (int) $this->query('kategori', 0);
        $month      = $this->query('ay', '');
        $search     = trim($this->query('ara', ''));

        $where = [];
        $binds = [];

        if ($categoryId > 0) {
            $where[] = 'e.category_id = :cat';
            $binds[':cat'] = $categoryId;
        }
        if ($month !== '') {
            $where[] = 'DATE_FORMAT(e.expense_date, "%Y-%m") = :month';
            $binds[':month'] = $month;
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
        $monthlyStmt = $db->query("
            SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ay,
                   SUM(amount) AS toplam
            FROM expenses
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
            'canCreate'   => Auth::can('expenses_create'),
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
}
