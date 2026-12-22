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

    // ── Kasa bağlantısı (Finans v2, Aşama 5c) ──

    /** Gider kasa/banka hesabına bağlanabiliyor mu (5c kartı çalıştı mı) */
    private function cashReady(\PDO $db): bool
    {
        return class_exists('FinanceCash') && FinanceCash::linkReady($db, 'expenses');
    }

    /** Formdan dönülecek adres (kasa ekranından açıldıysa kasaya) */
    private function backUrl(?string $date = null): string
    {
        if (($_POST['donus'] ?? '') === 'kasa') {
            $d = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
            return '/panel/kasa?tarih=' . $d;
        }
        return '/panel/giderler';
    }

    /**
     * Seçilen hesabı doğrular. Aktif hesap tanımlıysa seçim zorunludur; hiç hesap yoksa null.
     * @return int|null|false  false = hatalı seçim
     */
    private function pickAccount(\PDO $db, ?int $keepId = null): int|null|false
    {
        $accounts = FinanceV2::cashAccounts($db, true);
        $id = (int) ($_POST['cash_account_id'] ?? 0);
        if ($id > 0) {
            foreach ($accounts as $a) {
                if ((int) $a['id'] === $id) {
                    return $id;
                }
            }
            // Düzenlemede, sonradan pasifleşmiş eski hesap korunabilir
            return ($keepId !== null && $id === $keepId) ? $id : false;
        }
        return $accounts ? false : null;
    }

    private function cashDesc(\PDO $db, ?int $categoryId, ?string $description, ?string $vendor): string
    {
        $cat = null;
        if ($categoryId) {
            $st = $db->prepare('SELECT name FROM expense_categories WHERE id = ?');
            $st->execute([$categoryId]);
            $cat = $st->fetchColumn() ?: null;
        }
        $parts = array_filter([$cat, $vendor, $description], static fn($v) => $v !== null && $v !== '');
        return FinancePayments::upper('GİDER' . ($parts ? ' · ' . implode(' · ', $parts) : ''));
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
            'cashReady'   => $this->cashReady($db),
            'cashAccounts'=> $this->cashReady($db) ? FinanceV2::cashAccounts($db, false) : [],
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

            if ($oldCat) {
                TrashBin::remove($db, 'gider_kategori', (string) $oldCat['name'],
                    [['expense_categories', 'id = ?', [$id]]], [], Auth::id());
            }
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
        SubmitGuard::once(); // v65: çift gönderim aynı kaydı ikinci kez yazmasın

        $db   = Database::getInstance()->getConnection();
        $cash = $this->cashReady($db);

        $amount      = money_in($_POST['amount'] ?? 0);
        $expenseDate = trim((string) ($_POST['expense_date'] ?? '')) ?: date('Y-m-d');
        $categoryId  = (int) ($_POST['category_id'] ?? 0) ?: null;
        $description = FinancePayments::upper(trim((string) ($_POST['description'] ?? ''))) ?: null;
        $vendor      = FinancePayments::upper(trim((string) ($_POST['vendor'] ?? ''))) ?: null;
        $method      = trim((string) ($_POST['payment_method'] ?? '')) ?: null;
        $back        = $this->backUrl($expenseDate);

        if ($cash) {
            $amount = (float) FinanceV2::parseLira((string) ($_POST['amount'] ?? ''));
        }
        if ($amount <= 0) {
            $this->flash('error', 'Tutar sıfırdan büyük olmalıdır.');
            $this->redirect($back);
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $expenseDate, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $this->flash('error', 'Geçerli bir tarih giriniz.');
            $this->redirect($back);
        }
        $accountId = null;
        if ($cash) {
            $accountId = $this->pickAccount($db);
            if ($accountId === false) {
                $this->flash('error', 'Giderin ödendiği kasa/banka hesabını seçin.');
                $this->redirect($back);
            }
        }

        try {
            $db->beginTransaction();
            $cols = 'category_id, amount, expense_date, description, vendor, payment_method, entered_by, created_at';
            $vals = '?, ?, ?, ?, ?, ?, ?, NOW()';
            $args = [$categoryId, $amount, $expenseDate, $description, $vendor, $method, Auth::id()];
            if ($cash) {
                $cols .= ', cash_account_id';
                $vals .= ', ?';
                $args[] = $accountId;
            }
            $db->prepare("INSERT INTO expenses ({$cols}) VALUES ({$vals})")->execute($args);
            $expenseId = (int) $db->lastInsertId();
            TermIsolation::stamp($db, 'expenses', $expenseId, TermIsolation::termForDate($db, $expenseDate));
            if ($cash && $accountId) {
                FinanceCash::syncSource($db, 'gider', $expenseId, $accountId, $expenseDate, $amount, $this->cashDesc($db, $categoryId, $description, $vendor), Auth::id());
            }
            $db->commit();
        } catch (\DomainException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', $e->getMessage());
            $this->redirect($back);
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'EXPENSE_CREATE',
                'expenses',
                'expense',
                $expenseId ?: null,
                null,
                [
                    'category_id'     => $categoryId,
                    'amount'          => $amount,
                    'expense_date'    => $expenseDate,
                    'description'     => $description,
                    'vendor'          => $vendor,
                    'payment_method'  => $method,
                    'cash_account_id' => $accountId,
                ]
            );
        }

        $this->flash('success', '₺' . number_format($amount, 2, ',', '.') . ' gider kaydedildi.');
        $this->redirect($back);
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

        $cash        = $this->cashReady($db);
        $amount      = $cash
            ? (float) FinanceV2::parseLira((string) ($_POST['amount'] ?? ''))
            : money_in($_POST['amount'] ?? 0);
        $expenseDate = trim((string) ($_POST['expense_date'] ?? $expense['expense_date']));
        $categoryId  = (int) ($_POST['category_id'] ?? 0) ?: null;
        $description = FinancePayments::upper(trim((string) ($_POST['description'] ?? ''))) ?: null;
        $vendor      = FinancePayments::upper(trim((string) ($_POST['vendor'] ?? ''))) ?: null;
        $method      = trim((string) ($_POST['payment_method'] ?? '')) ?: null;

        if ($amount <= 0) {
            $this->flash('error', 'Tutar sıfırdan büyük olmalıdır.');
            $this->redirect('/panel/giderler');
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $expenseDate, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $this->flash('error', 'Geçerli bir tarih giriniz.');
            $this->redirect('/panel/giderler');
        }

        $accountId = null;
        if ($cash) {
            $oldAcc    = !empty($expense['cash_account_id']) ? (int) $expense['cash_account_id'] : null;
            $accountId = $this->pickAccount($db, $oldAcc);
            if ($accountId === false) {
                $this->flash('error', 'Giderin ödendiği kasa/banka hesabını seçin.');
                $this->redirect('/panel/giderler');
            }
        }

        try {
            $db->beginTransaction();
            $set  = 'category_id = ?, amount = ?, expense_date = ?, description = ?, vendor = ?, payment_method = ?';
            $args = [$categoryId, $amount, $expenseDate, $description, $vendor, $method];
            if ($cash) {
                $set   .= ', cash_account_id = ?';
                $args[] = $accountId;
            }
            $args[] = $id;
            $db->prepare("UPDATE expenses SET {$set} WHERE id = ?")->execute($args);
            if ($cash) {
                FinanceCash::syncSource($db, 'gider', $id, $accountId ?: null, $expenseDate, $amount, $this->cashDesc($db, $categoryId, $description, $vendor), Auth::id());
            }
            $db->commit();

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
        } catch (\DomainException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Gider güncellenemedi.');
            error_log('[ExpenseController::update] ' . $e->getMessage());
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
            $db->beginTransaction();
            $cashIds = TrashBin::activeCashIds($db, 'gider', $id);
            if ($this->cashReady($db)) {
                FinanceCash::voidSource($db, 'gider', $id, Auth::id(), 'GİDER SİLİNDİ');
            }
            if (TrashBin::ready($db)) {
                // v84: çöp kutusuna kopyası yazılır, kayıt silinir (30 gün içinde geri alınabilir).
                $expTitle = trim((string) ($expense['description'] ?: ($expense['vendor'] ?: 'GİDER KAYDI')))
                          . ' — ' . number_format((float) $expense['amount'], 2, ',', '.') . ' ₺';
                TrashBin::remove($db, 'gider', $expTitle, [['expenses', 'id = ?', [$id]]],
                    $cashIds ? ['cash' => $cashIds] : [], Auth::id());
                $softDeleted = true;
            } elseif ($hasDeletedAt) {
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
            $db->commit();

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
        } catch (\DomainException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', $e->getMessage());
        } catch (\Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Gider silinemedi.');
            error_log('[ExpenseController::destroy] ' . $e->getMessage());
        }

        $this->redirect('/panel/giderler');
    }
}
