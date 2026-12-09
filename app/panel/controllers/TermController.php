<?php

class TermController extends PanelController
{
    /** GET /panel/admin/donemler — Dönem listesi */
    public function index(): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        $db = Database::getInstance()->getConnection();

        $terms = $db->query("
            SELECT t.*,
                   COUNT(DISTINCT ce.student_id) AS student_count
            FROM terms t
            LEFT JOIN class_enrollments ce ON ce.term_id = t.id
            GROUP BY t.id
            ORDER BY t.start_date DESC
        ")->fetchAll();

        // Dönem sonu yaklaşıyor mu? → Bildirim gönder
        $this->checkTermEndNotifications($db, $terms);

        $this->view('admin/terms', [
            'page_title' => 'Dönem Yönetimi',
            'terms'      => $terms,
        ]);
    }

    /** POST /panel/admin/donem/kaydet — Yeni dönem oluştur */
    public function store(): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        CSRF::verifyOrFail();

        $name      = trim($_POST['name'] ?? '');
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate   = trim($_POST['end_date'] ?? '');

        if (!$name || !$startDate || !$endDate) {
            $this->flash('error', 'Tüm alanlar zorunludur.');
            $this->redirect('/panel/admin/donemler');
            return;
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("INSERT INTO terms (name, start_date, end_date) VALUES (?, ?, ?)")
           ->execute([$name, $startDate, $endDate]);

        $this->flash('success', "Dönem $name oluşturuldu.");
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/guncelle — Dönem bilgilerini güncelle */
    public function update(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        CSRF::verifyOrFail();

        $id        = (int) $p['id'];
        $name      = trim($_POST['name'] ?? '');
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate   = trim($_POST['end_date'] ?? '');

        if (!$name || !$startDate || !$endDate) {
            $this->flash('error', 'Tüm alanlar zorunludur.');
            $this->redirect('/panel/admin/donemler');
            return;
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("UPDATE terms SET name=?, start_date=?, end_date=? WHERE id=?")
           ->execute([$name, $startDate, $endDate, $id]);

        $this->flash('success', "Dönem güncellendi.");
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/sil — Dönem sil */
    public function delete(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        CSRF::verifyOrFail();

        $id = (int) $p['id'];
        $db = Database::getInstance()->getConnection();

        // Aktif dönem silinemez
        $term = $db->prepare("SELECT is_active FROM terms WHERE id=? LIMIT 1");
        $term->execute([$id]);
        $t = $term->fetch();
        if (!$t) {
            $this->flash('error', 'Dönem bulunamadı.');
        } elseif ($t['is_active']) {
            $this->flash('error', 'Aktif dönem silinemez. Önce başka bir dönemi aktif yapın.');
        } else {
            $db->prepare("DELETE FROM terms WHERE id=?")->execute([$id]);
            $this->flash('success', 'Dönem silindi.');
        }
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/aktif — Aktif dönemi değiştir */
    public function activate(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        CSRF::verifyOrFail();

        $id = (int) $p['id'];
        $db = Database::getInstance()->getConnection();

        $db->exec("UPDATE terms SET is_active = 0");
        $db->prepare("UPDATE terms SET is_active = 1 WHERE id = ?")->execute([$id]);

        $_SESSION['active_term_id'] = $id;

        $this->flash('success', 'Aktif dönem değiştirildi.');
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/ogrenci-ekle — Kayıtsız öğrencileri bu döneme ekle (AJAX) */
    public function migrateStudents(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        CSRF::verifyOrFail();

        header('Content-Type: application/json; charset=utf-8');
        $id = (int) $p['id'];
        $db = Database::getInstance()->getConnection();

        // Dönem var mı?
        $termCheck = $db->prepare("SELECT id, name FROM terms WHERE id=? LIMIT 1");
        $termCheck->execute([$id]);
        $term = $termCheck->fetch();
        if (!$term) {
            echo json_encode(['success' => false, 'message' => 'Dönem bulunamadı.']);
            exit;
        }

        // term_id = NULL olan tüm kayıtları bu döneme ata
        $stmt = $db->prepare("UPDATE class_enrollments SET term_id = ? WHERE term_id IS NULL");
        $stmt->execute([$id]);
        $updated = $stmt->rowCount();

        // term_id olmayan öğrenciler için aktif kayıt var ama class_enrollments yoksa bu döneme bağla
        // (Bazı öğrenciler sınıfa atanmamış olabilir — sadece class_enrollments kayıtlarına dokunuyoruz)

        echo json_encode([
            'success' => true,
            'updated' => $updated,
            'message' => "$updated kayıt '{$term['name']}' dönemine bağlandı.",
        ]);
        exit;
    }

    /** POST /panel/donem-degistir — AJAX veya form ile dönem değiştir */
    public function switchTerm(): void
    {
        Auth::require();
        CSRF::verifyOrFail();

        $role = Auth::user()['role_name'] ?? '';
        if (in_array($role, ['ogrenci', 'veli'])) {
            $this->redirect('/panel');
            return;
        }

        $termId = (int) ($_POST['term_id'] ?? 0);
        if ($termId > 0) {
            $_SESSION['active_term_id'] = $termId;
        }

        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }

        $this->back();
    }

    // ── Statik Yardımcılar ──────────────────────────────────────────

    /** Aktif dönem ID'sini döndür */
    public static function activeTermId(): int
    {
        $db   = Database::getInstance()->getConnection();
        $user = Auth::user();
        $role = $user['role_name'] ?? '';

        if ($role === 'ogrenci') {
            $stmt = $db->prepare("
                SELECT ce.term_id FROM class_enrollments ce
                WHERE ce.student_id = ? AND ce.term_id IS NOT NULL
                ORDER BY ce.enrolled_at DESC LIMIT 1
            ");
            $stmt->execute([Auth::id()]);
            $termId = $stmt->fetchColumn();
            if ($termId) return (int) $termId;
        }

        if ($role === 'veli') {
            $stmt = $db->prepare("
                SELECT ce.term_id FROM student_guardian_links sgl
                JOIN class_enrollments ce ON ce.student_id = sgl.student_id
                WHERE sgl.guardian_id = ? AND ce.term_id IS NOT NULL
                ORDER BY ce.enrolled_at DESC LIMIT 1
            ");
            $stmt->execute([Auth::id()]);
            $termId = $stmt->fetchColumn();
            if ($termId) return (int) $termId;
        }

        if (!empty($_SESSION['active_term_id'])) {
            return (int) $_SESSION['active_term_id'];
        }
        $id = $db->query("SELECT id FROM terms WHERE is_active = 1 LIMIT 1")->fetchColumn();
        if ($id) {
            $_SESSION['active_term_id'] = (int) $id;
            return (int) $id;
        }
        return 0;
    }

    /**
     * Kayıt tarihine göre uygun dönemi bul.
     * Belirtilen tarih yoksa bugünü baz alır.
     */
    public static function findTermByDate(string $date = ''): int
    {
        $db  = Database::getInstance()->getConnection();
        $chk = $date ?: date('Y-m-d');
        $stmt = $db->prepare("
            SELECT id FROM terms
            WHERE start_date <= ? AND end_date >= ?
            ORDER BY is_active DESC, start_date DESC
            LIMIT 1
        ");
        $stmt->execute([$chk, $chk]);
        $id = $stmt->fetchColumn();
        if ($id) return (int) $id;

        // Tarih kapsamı dışındaysa aktif dönemi döndür
        return self::activeTermId();
    }

    /** Aktif dönem bilgisini döndür */
    public static function activeTerm(): ?array
    {
        $id = self::activeTermId();
        if (!$id) return null;
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT * FROM terms WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** Tüm dönemleri listele */
    public static function allTerms(): array
    {
        $db = Database::getInstance()->getConnection();
        return $db->query("SELECT id, name, is_active FROM terms ORDER BY start_date DESC")->fetchAll();
    }

    // ── Özel Yardımcılar ───────────────────────────────────────────

    /**
     * Dönemi biten/yaklaşan dönemler için bildirim gönder.
     * 30 gün içinde bitecek aktif dönem varsa admin/yönetici/muhasebe'ye bildirim yazar.
     * Günde bir kez çalışır (son bildirim tarihi kontrolü ile).
     */
    private function checkTermEndNotifications(\PDO $db, array $terms): void
    {
        try {
            foreach ($terms as $t) {
                if (!$t['is_active']) continue;

                $daysLeft = (int) ceil((strtotime($t['end_date']) - time()) / 86400);
                if ($daysLeft > 30 || $daysLeft < 0) continue;

                // Bu dönem için son 24 saatte bildirim gönderilmiş mi?
                $chk = $db->prepare("
                    SELECT id FROM notifications
                    WHERE type = 'term_ending'
                      AND body = ?
                      AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                    LIMIT 1
                ");
                $chk->execute(["term_{$t['id']}"]);
                if ($chk->fetchColumn()) continue; // Zaten gönderilmiş

                // Hedef kullanıcıları bul (admin, yönetici, muhasebe)
                $users = $db->query("
                    SELECT u.id FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE r.name IN ('admin','yonetici','muhasebe') AND u.status='active'
                ")->fetchAll(\PDO::FETCH_COLUMN);

                $ins = $db->prepare("
                    INSERT INTO notifications (user_id, type, title, body, action_url)
                    VALUES (?, 'term_ending', ?, ?, '/panel/admin/donemler')
                ");
                $title = "⚠ Dönem Bitiyor: {$t['name']} — $daysLeft gün kaldı";
                foreach ($users as $uid) {
                    $ins->execute([$uid, $title, "term_{$t['id']}"]);
                }
            }
        } catch (\Exception $e) {
            error_log('TermController::checkTermEndNotifications: ' . $e->getMessage());
        }
    }
}
