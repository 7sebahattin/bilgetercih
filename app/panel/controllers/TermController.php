<?php

class TermController extends PanelController
{
    /** GET /panel/admin/donemler — Dönem listesi */
    public function index(): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_read');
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
        Auth::requirePermission('settings_create');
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
        self::resetCache();

        $this->flash('success', "Dönem $name oluşturuldu.");
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/guncelle — Dönem bilgilerini güncelle */
    public function update(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_update');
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
        self::resetCache();

        $this->flash('success', "Dönem güncellendi.");
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/sil — Dönem sil */
    public function delete(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_delete');
        CSRF::verifyOrFail();

        $id = (int) $p['id'];
        $db = Database::getInstance()->getConnection();

        // Aktif dönem silinemez
        $term = $db->prepare("SELECT * FROM terms WHERE id=? LIMIT 1");
        $term->execute([$id]);
        $t = $term->fetch();
        if (!$t) {
            $this->flash('error', 'Dönem bulunamadı.');
        } elseif ($t['is_active']) {
            $this->flash('error', 'Aktif dönem silinemez. Önce başka bir dönemi aktif yapın.');
        } else {
            // Bağlı kayıt koruması: şube kaydı veya sözleşmesi olan dönem silinemez
            $linked = [];
            foreach (['class_enrollments' => 'öğrenci/şube kaydı', 'contracts' => 'sözleşme'] as $tbl => $label) {
                $cnt = $db->prepare("SELECT COUNT(*) FROM `$tbl` WHERE term_id = ?");
                $cnt->execute([$id]);
                $n = (int) $cnt->fetchColumn();
                if ($n > 0) {
                    $linked[] = "$n $label";
                }
            }
            if ($linked) {
                $this->flash('error', 'Bu döneme bağlı kayıtlar var (' . implode(', ', $linked) . '); dönem silinemez.');
            } else {
                TrashBin::remove($db, 'donem', (string) ($t['name'] ?? ('Dönem #' . $id)),
                    [['terms', 'id = ?', [$id]]], [], Auth::id());
                if ((int) ($_SESSION['active_term_id'] ?? 0) === $id) {
                    unset($_SESSION['active_term_id']);
                }
                self::resetCache();
                $this->flash('success', 'Dönem silindi.');
            }
        }
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/aktif — Aktif dönemi değiştir */
    public function activate(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_update');
        CSRF::verifyOrFail();

        $id = (int) $p['id'];
        $db = Database::getInstance()->getConnection();

        $chk = $db->prepare("SELECT id, name FROM terms WHERE id = ? LIMIT 1");
        $chk->execute([$id]);
        $term = $chk->fetch();
        if (!$term) {
            $this->flash('error', 'Dönem bulunamadı; aktif dönem değiştirilmedi.');
            $this->redirect('/panel/admin/donemler');
            return;
        }

        $db->beginTransaction();
        try {
            $db->exec("UPDATE terms SET is_active = 0");
            $db->prepare("UPDATE terms SET is_active = 1 WHERE id = ?")->execute([$id]);

            // Öğretmen/yoklama ekranlarının okuduğu akademik yıl ayarını eşitle
            $year = self::academicYearFromName((string) $term['name']);
            if ($year !== null) {
                $upd = $db->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'academic_year'");
                $upd->execute([$year]);
                if ($upd->rowCount() === 0) {
                    $has = $db->prepare("SELECT 1 FROM system_settings WHERE setting_key = 'academic_year' LIMIT 1");
                    $has->execute();
                    if (!$has->fetchColumn()) {
                        $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('academic_year', ?)")
                           ->execute([$year]);
                    }
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('TermController::activate: ' . $e->getMessage());
            $this->flash('error', 'Aktif dönem değiştirilemedi.');
            $this->redirect('/panel/admin/donemler');
            return;
        }

        self::resetCache();
        $_SESSION['active_term_id'] = $id;

        $this->flash('success', 'Aktif dönem değiştirildi.');
        $this->redirect('/panel/admin/donemler');
    }

    /** POST /panel/admin/donem/{id}/ogrenci-ekle — Kayıtsız öğrencileri bu döneme ekle (AJAX) */
    public function migrateStudents(array $p = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_update');
        PermissionCatalog::requireNew('settings_rollover'); // toplu öğrenci aktarma (v88)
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

        $role = Auth::family();
        if (in_array($role, ['ogrenci', 'veli'])) {
            $this->redirect('/panel');
            return;
        }

        $termId  = (int) ($_POST['term_id'] ?? 0);
        $success = false;
        if ($termId > 0 && self::termById($termId) !== null) {
            $_SESSION['active_term_id'] = $termId;
            $success = true;
        }

        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => $success]);
            exit;
        }
        if (!$success) {
            $this->flash('error', 'Geçersiz dönem seçimi.');
        }

        $this->back();
    }

    // ── Statik Yardımcılar ──────────────────────────────────────────

    /** İstek içi dönem önbelleği (id => satır). null = henüz yüklenmedi. */
    private static ?array $termCache = null;

    /** Önbelleği sıfırla (dönem ekleme/silme/aktifleştirme sonrası). */
    public static function resetCache(): void
    {
        self::$termCache = null;
    }

    /** @return array<int,array> id => dönem satırı (start_date DESC sıralı) */
    private static function loadTerms(): array
    {
        if (self::$termCache === null) {
            $db   = Database::getInstance()->getConnection();
            $rows = $db->query("SELECT id, name, start_date, end_date, is_active FROM terms ORDER BY start_date DESC")->fetchAll();
            self::$termCache = [];
            foreach ($rows as $r) {
                self::$termCache[(int) $r['id']] = $r;
            }
        }
        return self::$termCache;
    }

    /** Verilen ID'li dönem satırı; yoksa null. */
    public static function termById(int $id): ?array
    {
        return $id > 0 ? (self::loadTerms()[$id] ?? null) : null;
    }

    /** Gerçek aktif dönem (is_active=1) ID'si; yoksa null. Oturum seçimini dikkate ALMAZ. */
    public static function realActiveTermId(): ?int
    {
        foreach (self::loadTerms() as $t) {
            if (!empty($t['is_active'])) {
                return (int) $t['id'];
            }
        }
        return null;
    }

    /**
     * Çalışılan dönem ID'si — TEK DOĞRU KAYNAK.
     * Öncelik: öğrenci/veli kendi kaydı → oturumda seçilen (ve hâlâ var olan) dönem → is_active=1 dönem.
     * Dönem yoksa 0 değil NULL döner (SQL'de "(:t IS NULL OR term_id = :t2)" kalıbı bozulmaz).
     */
    public static function activeTermId(): ?int
    {
        $role = Auth::family();

        if ($role === 'ogrenci' || $role === 'veli') {
            $db = Database::getInstance()->getConnection();
            if ($role === 'ogrenci') {
                $stmt = $db->prepare("
                    SELECT ce.term_id FROM class_enrollments ce
                    WHERE ce.student_id = ? AND ce.term_id IS NOT NULL
                    ORDER BY ce.enrolled_at DESC LIMIT 1
                ");
            } else {
                $stmt = $db->prepare("
                    SELECT ce.term_id FROM student_guardian_links sgl
                    JOIN class_enrollments ce ON ce.student_id = sgl.student_id
                    WHERE sgl.guardian_id = ? AND ce.term_id IS NOT NULL
                    ORDER BY ce.enrolled_at DESC LIMIT 1
                ");
            }
            $stmt->execute([Auth::id()]);
            $termId = (int) $stmt->fetchColumn();
            if ($termId > 0) return $termId;
        }

        $sessionId = (int) ($_SESSION['active_term_id'] ?? 0);
        if ($sessionId > 0) {
            if (self::termById($sessionId) !== null) {
                return $sessionId;
            }
            unset($_SESSION['active_term_id']); // silinmiş dönem
        }

        $id = self::realActiveTermId();
        if ($id !== null) {
            $_SESSION['active_term_id'] = $id;
        }
        return $id;
    }

    /** Seçili dönem gerçek aktif dönemden farklı mı? (arşiv / gelecek dönem uyarısı için) */
    public static function viewStatus(): ?string
    {
        $cur = self::activeTermId();
        $act = self::realActiveTermId();
        if ($cur === null || $act === null || $cur === $act) {
            return null;
        }
        $t     = self::termById($cur);
        $a     = self::termById($act);
        $tDate = $t['start_date'] ?? '';
        $aDate = $a['start_date'] ?? '';
        return $tDate !== '' && $aDate !== '' && $tDate > $aDate ? 'future' : 'archive';
    }

    /**
     * Çalışılan (veya verilen) dönemin [başlangıç, bitiş] tarih aralığı (Y-m-d).
     * Tarih-bazlı tablolar (gider, maaş, kasa) için dönem filtresi; dönem yoksa null.
     * @return array{0:string,1:string}|null
     */
    public static function dateRange(?int $termId = null): ?array
    {
        $t = self::termById($termId ?? (int) self::activeTermId());
        if (!$t || empty($t['start_date']) || empty($t['end_date'])) {
            return null;
        }
        return [(string) $t['start_date'], (string) $t['end_date']];
    }

    /** "2025-2026 Bahar" → "2025-2026"; eşleşme yoksa null. */
    public static function academicYearFromName(string $name): ?string
    {
        return preg_match('/(\d{4}-\d{4})/', $name, $m) ? $m[1] : null;
    }

    /** Verilen (yoksa çalışılan) dönemin academic_year metni; türetilemezse null. */
    public static function academicYear(?int $termId = null): ?string
    {
        $t = self::termById($termId ?? (int) self::activeTermId());
        return $t ? self::academicYearFromName((string) $t['name']) : null;
    }

    /**
     * Kayıt tarihine göre uygun dönemi bul.
     * Belirtilen tarih yoksa bugünü baz alır.
     */
    public static function findTermByDate(string $date = ''): int
    {
        $chk = $date ?: date('Y-m-d');
        $best = null;
        foreach (self::loadTerms() as $t) { // start_date DESC
            if ($t['start_date'] <= $chk && $t['end_date'] >= $chk) {
                if ($best === null || (!empty($t['is_active']) && empty($best['is_active']))) {
                    $best = $t;
                }
            }
        }
        if ($best) return (int) $best['id'];

        // Tarih kapsamı dışındaysa çalışılan dönemi döndür
        return (int) self::activeTermId();
    }

    /** Çalışılan dönem bilgisini döndür */
    public static function activeTerm(): ?array
    {
        $id = self::activeTermId();
        return $id ? self::termById($id) : null;
    }

    /** Tüm dönemleri listele */
    public static function allTerms(): array
    {
        return array_values(self::loadTerms());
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
                if (class_exists('WebPush')) {
                    WebPush::queue(array_map('intval', $users), $title, '', '/panel/admin/donemler');
                }
            }
        } catch (\Exception $e) {
            error_log('TermController::checkTermEndNotifications: ' . $e->getMessage());
        }
    }
}
