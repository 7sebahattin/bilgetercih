<?php
/**
 * FinanceSettingsController — Finans Ayarları (Aşama 5a)
 *
 * GET  /panel/finans/ayarlar                  → index()        Ödeme yöntemleri + kasa/banka hesapları
 * POST /panel/finans/ayarlar/yontem/kaydet    → saveMethod()   Yeni / düzenle (sabit yöntemlerde yalnızca varsayılan hesap ve sıra)
 * POST /panel/finans/ayarlar/yontem/{id}/durum → toggleMethod() Özel yöntemi aktif/pasif yap (sabitler pasif olmaz)
 * POST /panel/finans/ayarlar/hesap/kaydet     → saveAccount()  Yeni / düzenle
 * POST /panel/finans/ayarlar/hesap/{id}/durum → toggleAccount() Aktif/pasif (hesaplar silinmez)
 *
 * Yetki: finance_settings (Süper Admin her zaman). Finans yolu olduğu için masaüstünde PIN ister.
 */
class FinanceSettingsController extends PanelController
{
    private const ROLES = ['admin', 'yonetici', 'muhasebe'];
    private const BACK  = '/panel/finans/ayarlar';

    public function index(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_settings');
        $db    = Database::getInstance()->getConnection();
        $ready = FinanceV2::ready($db);

        $this->view('finance/settings', [
            'page_title' => 'Finans Ayarları',
            'ready'      => $ready,
            'methods'    => $ready ? FinanceV2::paymentMethods($db) : [],
            'accounts'   => $ready ? FinanceV2::cashAccounts($db) : [],
            'types'      => FinanceV2::ACCOUNT_TYPES,
        ]);
    }

    // ----------------------------------------------------------------
    // ÖDEME YÖNTEMLERİ
    // ----------------------------------------------------------------

    public function saveMethod(array $params = []): void
    {
        $db = $this->guard();
        CSRF::verifyOrFail();
        $id        = (int) ($_POST['id'] ?? 0);
        $name      = trim((string) ($_POST['name'] ?? ''));
        $accountId = (int) ($_POST['default_account_id'] ?? 0) ?: null;
        $sort      = max(0, min(999, (int) ($_POST['sort_order'] ?? 0)));

        if ($accountId !== null && !$this->accountExists($db, $accountId)) {
            $this->fail('Seçilen hesap bulunamadı.');
        }

        if ($id > 0) {
            $row = $this->method($db, $id);
            if ((int) $row['is_system'] === 1) {
                // Sabit yöntemin adı ve durumu değişmez
                $db->prepare("UPDATE payment_methods SET default_account_id = ?, sort_order = ?, updated_at = NOW() WHERE id = ?")
                   ->execute([$accountId, $sort, $id]);
            } else {
                $this->validName($name);
                $this->uniqueMethodName($db, $name, $id);
                $db->prepare("UPDATE payment_methods SET name = ?, default_account_id = ?, sort_order = ?, updated_at = NOW() WHERE id = ?")
                   ->execute([$name, $accountId, $sort, $id]);
            }
            AuditService::log('FINANCE_METHOD_UPDATE', 'finance', 'payment_method', $id,
                ['name' => $row['name'], 'default_account_id' => $row['default_account_id'], 'sort_order' => $row['sort_order']],
                ['name' => (int) $row['is_system'] === 1 ? $row['name'] : $name, 'default_account_id' => $accountId, 'sort_order' => $sort]);
            $this->flash('success', 'Ödeme yöntemi güncellendi.');
            $this->redirect(self::BACK);
        }

        $this->validName($name);
        $this->uniqueMethodName($db, $name, 0);
        $code = 'ozel_' . bin2hex(random_bytes(4));
        $db->prepare("
            INSERT INTO payment_methods (code, name, default_account_id, sort_order, is_active, is_system, created_by, created_at)
            VALUES (?, ?, ?, ?, 1, 0, ?, NOW())
        ")->execute([$code, $name, $accountId, $sort ?: 50, Auth::id()]);
        $newId = (int) $db->lastInsertId();
        AuditService::log('FINANCE_METHOD_CREATE', 'finance', 'payment_method', $newId, null, ['name' => $name, 'default_account_id' => $accountId]);
        $this->flash('success', '«' . $name . '» ödeme yöntemi eklendi.');
        $this->redirect(self::BACK);
    }

    public function toggleMethod(array $params = []): void
    {
        $db  = $this->guard();
        CSRF::verifyOrFail();
        $id  = (int) ($params['id'] ?? 0);
        $row = $this->method($db, $id);
        if ((int) $row['is_system'] === 1) {
            $this->fail('Nakit, Kart ve Havale/EFT sabit yöntemlerdir; pasife alınamaz.');
        }
        $new = (int) $row['is_active'] === 1 ? 0 : 1;
        $db->prepare("UPDATE payment_methods SET is_active = ?, updated_at = NOW() WHERE id = ?")->execute([$new, $id]);
        AuditService::log('FINANCE_METHOD_TOGGLE', 'finance', 'payment_method', $id, ['is_active' => (int) $row['is_active']], ['is_active' => $new]);
        $this->flash('success', '«' . $row['name'] . '» ' . ($new ? 'aktif edildi.' : 'pasife alındı.'));
        $this->redirect(self::BACK);
    }

    // ----------------------------------------------------------------
    // KASA / BANKA HESAPLARI
    // ----------------------------------------------------------------

    public function saveAccount(array $params = []): void
    {
        $db   = $this->guard();
        CSRF::verifyOrFail();
        $id   = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = (string) ($_POST['type'] ?? 'kasa');
        $bank = trim((string) ($_POST['bank_name'] ?? ''));
        $iban = FinanceV2::normalizeIban((string) ($_POST['iban'] ?? ''));
        $open = FinanceV2::parseLira($_POST['opening_balance'] ?? 0);
        $date = FinanceV2::validDate((string) ($_POST['opening_date'] ?? '')) ?? date('Y-m-d');
        $sort = max(0, min(999, (int) ($_POST['sort_order'] ?? 0)));

        $this->validName($name);
        if (!isset(FinanceV2::ACCOUNT_TYPES[$type])) {
            $this->fail('Hesap türü geçersiz.');
        }
        if ($iban === null) {
            $this->fail('IBAN TR ile başlamalı ve 26 karakter olmalı (boş bırakılabilir).');
        }
        if ($open < 0 || $open > 100000000) {
            $this->fail('Açılış bakiyesi geçersiz.');
        }
        if ($type === 'kasa') {
            $bank = '';
            $iban = '';
        }
        $dup = $db->prepare("SELECT COUNT(*) FROM cash_accounts WHERE name = ? AND id <> ?");
        $dup->execute([$name, $id]);
        if ((int) $dup->fetchColumn() > 0) {
            $this->fail('Bu adla bir hesap zaten var.');
        }

        $fields = [
            'name' => $name, 'type' => $type, 'bank_name' => $bank !== '' ? mb_substr($bank, 0, 100) : null,
            'iban' => $iban !== '' ? $iban : null, 'opening_balance' => $open, 'opening_date' => $date, 'sort_order' => $sort,
        ];

        if ($id > 0) {
            $old = $this->account($db, $id);
            $db->prepare("
                UPDATE cash_accounts SET name = ?, type = ?, bank_name = ?, iban = ?, opening_balance = ?, opening_date = ?,
                       sort_order = ?, updated_at = NOW()
                WHERE id = ?
            ")->execute([...array_values($fields), $id]);
            AuditService::log('FINANCE_ACCOUNT_UPDATE', 'finance', 'cash_account', $id,
                array_intersect_key($old, $fields), $fields);
            $this->flash('success', 'Hesap güncellendi.');
            $this->redirect(self::BACK);
        }

        $db->prepare("
            INSERT INTO cash_accounts (name, type, bank_name, iban, opening_balance, opening_date, sort_order, is_active, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())
        ")->execute([...array_values($fields), Auth::id()]);
        $newId = (int) $db->lastInsertId();
        AuditService::log('FINANCE_ACCOUNT_CREATE', 'finance', 'cash_account', $newId, null, $fields);
        $this->flash('success', '«' . $name . '» hesabı eklendi.');
        $this->redirect(self::BACK);
    }

    public function toggleAccount(array $params = []): void
    {
        $db  = $this->guard();
        CSRF::verifyOrFail();
        $id  = (int) ($params['id'] ?? 0);
        $row = $this->account($db, $id);
        $new = (int) $row['is_active'] === 1 ? 0 : 1;
        if ($new === 0) {
            $st = $db->prepare("SELECT name FROM payment_methods WHERE default_account_id = ? AND is_active = 1");
            $st->execute([$id]);
            $used = $st->fetchAll(\PDO::FETCH_COLUMN);
            if ($used) {
                $this->fail('Bu hesap şu ödeme yöntemlerinin varsayılan hesabı: ' . implode(', ', $used) . '. Önce onlara başka hesap seçin.');
            }
        }
        $db->prepare("UPDATE cash_accounts SET is_active = ?, updated_at = NOW() WHERE id = ?")->execute([$new, $id]);
        AuditService::log('FINANCE_ACCOUNT_TOGGLE', 'finance', 'cash_account', $id, ['is_active' => (int) $row['is_active']], ['is_active' => $new]);
        $this->flash('success', '«' . $row['name'] . '» ' . ($new ? 'aktif edildi.' : 'pasife alındı.'));
        $this->redirect(self::BACK);
    }

    // ----------------------------------------------------------------
    // YARDIMCILAR
    // ----------------------------------------------------------------

    private function guard(): \PDO
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('finance_settings');
        $db = Database::getInstance()->getConnection();
        if (!FinanceV2::ready($db)) {
            $this->fail('Önce Süper Admin → Migrasyon Merkezi\'nde «Finans v2» kartı çalıştırılmalı.');
        }
        return $db;
    }

    private function fail(string $msg): never
    {
        $this->flash('error', $msg);
        $this->redirect(self::BACK);
        exit;
    }

    private function validName(string $name): void
    {
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            $this->fail('Ad 2–60 karakter olmalı.');
        }
    }

    private function uniqueMethodName(\PDO $db, string $name, int $exceptId): void
    {
        $st = $db->prepare("SELECT COUNT(*) FROM payment_methods WHERE name = ? AND id <> ?");
        $st->execute([$name, $exceptId]);
        if ((int) $st->fetchColumn() > 0) {
            $this->fail('Bu adla bir ödeme yöntemi zaten var.');
        }
    }

    private function method(\PDO $db, int $id): array
    {
        $st = $db->prepare("SELECT * FROM payment_methods WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            $this->fail('Ödeme yöntemi bulunamadı.');
        }
        return $row;
    }

    private function account(\PDO $db, int $id): array
    {
        $st = $db->prepare("SELECT * FROM cash_accounts WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            $this->fail('Hesap bulunamadı.');
        }
        return $row;
    }

    private function accountExists(\PDO $db, int $id): bool
    {
        $st = $db->prepare("SELECT COUNT(*) FROM cash_accounts WHERE id = ? AND is_active = 1");
        $st->execute([$id]);
        return (int) $st->fetchColumn() > 0;
    }
}
