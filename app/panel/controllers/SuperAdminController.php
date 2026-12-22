<?php
/**
 * SuperAdminController — Süper Admin Kontrol Kulesi
 *
 * Tüm metodlar (stopImpersonate hariç) Auth::requireRole('admin') ile korunur.
 * Tüm POST aksiyonları CSRF::verifyOrFail() ve AuditService::log() kullanır.
 * DDL migrasyonları ASLA otomatik çalışmaz; yalnızca POST /panel/super-admin/migrasyon/calistir ile tetiklenir.
 */

if (!class_exists('BurslulukDatabase', false) && file_exists(APP_ROOT . '/core/BurslulukDatabase.php')) {
    require_once APP_ROOT . '/core/BurslulukDatabase.php';
}
if (!class_exists('AuditService', false) && file_exists(APP_ROOT . '/core/AuditService.php')) {
    require_once APP_ROOT . '/core/AuditService.php';
}
if (!class_exists('Portal', false) && file_exists(APP_ROOT . '/core/Portal.php')) {
    require_once APP_ROOT . '/core/Portal.php';
}
if (!class_exists('PermissionCatalog', false) && file_exists(APP_ROOT . '/core/PermissionCatalog.php')) {
    require_once APP_ROOT . '/core/PermissionCatalog.php';
}
if (!class_exists('EtutTalep', false) && file_exists(APP_ROOT . '/core/EtutTalep.php')) {
    require_once APP_ROOT . '/core/EtutTalep.php';
}

class SuperAdminController extends PanelController
{
    private const TRASH_TABLES = [
        'announcements'  => 'Duyurular',
        'guidance_notes' => 'Rehberlik Notları',
        'expenses'       => 'Giderler',
        'exams'          => 'Sınavlar',
        'contracts'      => 'Sözleşmeler',
    ];

    // ================================================================
    // 1. KONTROL KULESİ ÖZETİ
    // ================================================================

    public function index(array $params = []): void
    {
        Auth::requireRole('admin');

        $db          = Database::getInstance()->getConnection();
        $mainDb      = $this->measureMainDb($db);
        $bursDb      = $this->measureBurslulukDb();
        $opcache     = $this->opcacheInfo();
        $disk        = $this->diskStats();
        $uploads     = $this->dirSize(APP_ROOT . '/uploads');
        $maintenance = $this->maintenanceStatus();

        $activeSessions = 0;
        try {
            $activeSessions = (int) $db->query("SELECT COUNT(*) FROM user_sessions WHERE expires_at > NOW()")->fetchColumn();
        } catch (\Throwable $e) {
            $activeSessions = 0;
        }

        $errorLogTail  = $this->readLogTail(APP_ROOT . '/storage/error.log', 5);
        $deployLogTail = $this->readLogTail(APP_ROOT . '/storage/deploy.log', 5);

        $migrations        = $this->inspectMigrations($db);
        $pendingMigrations = count(array_filter($migrations, static fn(array $c): bool => empty($c['applied'])));
        $trashCount        = $this->countTrashItems($db);

        $recentLogs = [];
        try {
            $recentLogs = $db->query("
                SELECT al.*, u.first_name, u.last_name, u.username
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                ORDER BY al.created_at DESC, al.id DESC
                LIMIT 10
            ")->fetchAll();
        } catch (\Throwable $e) {
            $recentLogs = [];
        }

        $portalCards = $this->buildPortalSummary($db);
        $overview    = $this->buildOverview($db);

        $this->view('super_admin/index', [
            'overview'          => $overview,
            'page_title'        => 'Süper Admin Kontrol Kulesi',
            'sa_tab'            => 'index',
            'mainDb'            => $mainDb,
            'bursDb'            => $bursDb,
            'phpVersion'        => PHP_VERSION,
            'phpSapi'           => PHP_SAPI,
            'opcache'           => $opcache,
            'disk'              => $disk,
            'uploads'           => $uploads,
            'maintenance'       => $maintenance,
            'activeSessions'    => $activeSessions,
            'errorLogTail'      => $errorLogTail,
            'deployLogTail'     => $deployLogTail,
            'pendingMigrations' => $pendingMigrations,
            'totalMigrations'   => count($migrations),
            'trashCount'        => $trashCount,
            'recentLogs'        => $recentLogs,
            'portalCards'       => $portalCards,
        ]);
    }

    /**
     * Kontrol Kulesi iş KPI'ları (eski Admin Dashboard'dan birleştirildi): kullanıcı/öğrenci/taksit + rol dağılımı.
     * Her sorgu bağımsız korunur; bir tablo eksikse ilgili kart 0 gösterir.
     */
    private function buildOverview(PDO $db): array
    {
        $termId = TermController::activeTermId();
        $out = ['students' => 0, 'pending' => 0, 'overdue' => 0, 'roles' => [], 'users' => 0];

        try {
            $st = $db->prepare("
                SELECT COUNT(DISTINCT u.id) FROM users u
                JOIN roles r ON r.id = u.role_id AND r.name = 'ogrenci'
                JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
                WHERE u.status = 'active' AND (:tid1 IS NULL OR ce.term_id = :tid2)
            ");
            $st->execute([':tid1' => $termId, ':tid2' => $termId]);
            $out['students'] = (int) $st->fetchColumn();
        } catch (\Throwable $e) { /* tablo/kolon yok */ }

        foreach (['pending' => "i.status IN ('pending','overdue')", 'overdue' => "i.status = 'overdue'"] as $k => $cond) {
            try {
                $st = $db->prepare("
                    SELECT COUNT(*) FROM installments i JOIN contracts ct ON ct.id = i.contract_id
                    WHERE {$cond} AND (:tid1 IS NULL OR ct.term_id = :tid2)
                ");
                $st->execute([':tid1' => $termId, ':tid2' => $termId]);
                $out[$k] = (int) $st->fetchColumn();
            } catch (\Throwable $e) { /* tablo/kolon yok */ }
        }

        try {
            $out['roles'] = $db->query("
                SELECT r.label, r.color_hex, COUNT(u.id) AS cnt
                FROM roles r LEFT JOIN users u ON u.role_id = r.id AND u.status = 'active'
                GROUP BY r.id ORDER BY r.sort_order
            ")->fetchAll();
            $out['users'] = (int) array_sum(array_column($out['roles'], 'cnt'));
        } catch (\Throwable $e) { /* roles okunamadı */ }

        return $out;
    }

    // ================================================================
    // 2. SİSTEM SAĞLIĞI, LOGLAR & BAKIM
    // ================================================================

    public function health(array $params = []): void
    {
        Auth::requireRole('admin');

        $db          = Database::getInstance()->getConnection();
        $mainDb      = $this->measureMainDb($db);
        $bursDb      = $this->measureBurslulukDb();
        $mainTables  = $this->fetchTableSizes($db);
        $bursTables  = [];

        if ($bursDb['ok']) {
            try {
                $bursPdo    = BurslulukDatabase::getInstance()->getConnection();
                $bursTables = $this->fetchTableSizes($bursPdo);
            } catch (\Throwable $e) {
                $bursDb['ok']    = false;
                $bursDb['error'] = $e->getMessage();
            }
        }

        $opcache     = $this->opcacheInfo();
        $disk        = $this->diskStats();
        $uploads     = $this->dirSize(APP_ROOT . '/uploads');
        $maintenance = $this->maintenanceStatus();
        $deployLog   = $this->readLogTail(APP_ROOT . '/storage/deploy.log', 50);
        $errorLog    = $this->readLogTail(APP_ROOT . '/storage/error.log', 60);

        $phpInfo = [
            'version'             => PHP_VERSION,
            'sapi'                => PHP_SAPI,
            'memory_limit'        => (string) ini_get('memory_limit'),
            'max_execution_time'  => (string) ini_get('max_execution_time'),
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'post_max_size'       => (string) ini_get('post_max_size'),
            'opcache_enable'      => (string) ini_get('opcache.enable'),
            'opcache_memory'      => (string) ini_get('opcache.memory_consumption'),
            'opcache_validate'    => (string) ini_get('opcache.validate_timestamps'),
            'opcache_revalidate'  => (string) ini_get('opcache.revalidate_freq'),
        ];

        $this->view('super_admin/health', [
            'page_title'        => 'Sistem Sağlığı & Bakım',
            'sa_tab'            => 'health',
            'mainDb'            => $mainDb,
            'bursDb'            => $bursDb,
            'mainTables'        => $mainTables,
            'bursTables'        => $bursTables,
            'opcache'           => $opcache,
            'phpInfo'           => $phpInfo,
            'disk'              => $disk,
            'uploads'           => $uploads,
            'maintenance'       => $maintenance,
            'deployLog'         => $deployLog,
            'errorLog'          => $errorLog,
            'pendingMigrations' => $this->countPendingMigrations($db),
            'trashCount'        => $this->countTrashItems($db),
        ]);
    }

    // ================================================================
    // 2b. LOGLAR & DENETİM (denetim günlüğü + hata/deploy logu tek ekranda)
    // ================================================================

    public function logs(array $params = []): void
    {
        Auth::requireRole('admin');
        $db  = Database::getInstance()->getConnection();
        $tab = (string) ($_GET['sekme'] ?? 'audit');
        if (!in_array($tab, ['audit', 'error', 'deploy'], true)) {
            $tab = 'audit';
        }

        $fUser   = trim((string) ($_GET['kullanici'] ?? ''));
        $fAction = trim((string) ($_GET['islem'] ?? ''));
        $fModule = trim((string) ($_GET['modul'] ?? ''));
        $fFrom   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['bas'] ?? '')) ? (string) $_GET['bas'] : '';
        $fTo     = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['bit'] ?? '')) ? (string) $_GET['bit'] : '';

        $logs = [];
        $total = 0;
        $actions = [];
        $modules = [];
        $perPage = 50;
        $pageNo  = max(1, (int) ($_GET['sayfa'] ?? 1));

        if ($tab === 'audit') {
            $where = [];
            $binds = [];
            if ($fUser !== '') {
                $where[] = "(u.first_name LIKE :u OR u.last_name LIKE :u OR u.username LIKE :u OR CONCAT(u.first_name,' ',u.last_name) LIKE :u)";
                $binds[':u'] = '%' . $fUser . '%';
            }
            if ($fAction !== '') { $where[] = 'al.action = :a'; $binds[':a'] = $fAction; }
            if ($fModule !== '') { $where[] = 'al.module = :m'; $binds[':m'] = $fModule; }
            if ($fFrom !== '')   { $where[] = 'al.created_at >= :f'; $binds[':f'] = $fFrom . ' 00:00:00'; }
            if ($fTo !== '')     { $where[] = 'al.created_at <= :t'; $binds[':t'] = $fTo . ' 23:59:59'; }
            $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

            try {
                $c = $db->prepare("SELECT COUNT(*) FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id {$whereSql}");
                $c->execute($binds);
                $total = (int) $c->fetchColumn();

                $isCsv = (($_GET['export'] ?? '') === 'csv');
                $limitSql = $isCsv ? 'LIMIT 20000' : 'LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($pageNo - 1) * $perPage);
                $q = $db->prepare("
                    SELECT al.*, u.first_name, u.last_name, u.username
                    FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
                    {$whereSql}
                    ORDER BY al.created_at DESC, al.id DESC
                    {$limitSql}
                ");
                $q->execute($binds);
                $logs = $q->fetchAll();

                if ($isCsv) {
                    $this->exportAuditCsv($logs);
                    return;
                }

                $actions = $db->query("SELECT DISTINCT action FROM audit_logs ORDER BY action")->fetchAll(\PDO::FETCH_COLUMN);
                $modules = $db->query("SELECT DISTINCT module FROM audit_logs WHERE module IS NOT NULL AND module <> '' ORDER BY module")->fetchAll(\PDO::FETCH_COLUMN);
            } catch (\Throwable $e) {
                error_log('SuperAdmin logs: ' . $e->getMessage());
                $logs = [];
            }
        }

        $this->view('super_admin/logs', [
            'page_title'  => 'Loglar & Denetim',
            'sa_tab'      => 'logs',
            'tab'         => $tab,
            'logs'        => $logs,
            'total'       => $total,
            'totalPages'  => max(1, (int) ceil($total / $perPage)),
            'pageNo'      => $pageNo,
            'actions'     => $actions,
            'modules'     => $modules,
            'filters'     => ['kullanici' => $fUser, 'islem' => $fAction, 'modul' => $fModule, 'bas' => $fFrom, 'bit' => $fTo],
            'errorLog'    => $tab === 'error'  ? $this->readLogTail(APP_ROOT . '/storage/error.log', 200)  : null,
            'deployLog'   => $tab === 'deploy' ? $this->readLogTail(APP_ROOT . '/storage/deploy.log', 200) : null,
            'pendingMigrations' => $this->countPendingMigrations($db),
            'trashCount'        => $this->countTrashItems($db),
        ]);
    }

    /** Denetim günlüğü CSV dışa aktarımı (filtreli; hassas alanlar AuditService tarafından zaten maskelidir). */
    private function exportAuditCsv(array $rows): void
    {
        $this->audit('AUDIT_EXPORT', 'super_admin', 'audit_logs', null, null, ['rows' => count($rows)]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="denetim-gunlugu-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Zaman', 'Kullanıcı', 'İşlem', 'Modül', 'Hedef', 'Hedef ID', 'Eski Değer', 'Yeni Değer', 'IP'], ';');
        $safe = static fn($v): string => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : (string) $v; // CSV formül enjeksiyonu
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['created_at'] ?? '',
                $safe(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'Sistem'),
                $safe($r['action'] ?? ''), $safe($r['module'] ?? ''), $safe($r['target_type'] ?? ''), $r['target_id'] ?? '',
                $safe($r['old_values'] ?? ''), $safe($r['new_values'] ?? ''), $r['ip_address'] ?? '',
            ], ';');
        }
        fclose($out);
        exit;
    }

    public function clearOpcache(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $supported = function_exists('opcache_reset');
        $resetOk   = $supported ? (bool) @opcache_reset() : false;

        $this->audit('OPCACHE_RESET', 'super_admin', 'opcache', null, null, [
            'supported' => $supported,
            'reset'     => $resetOk,
        ]);

        if (!$supported) {
            $this->flash('warning', 'OPcache eklentisi bu sunucuda etkin değil veya opcache_reset() kapalı.');
        } elseif ($resetOk) {
            $this->flash('success', 'OPcache önbelleği temizlendi.');
        } else {
            $this->flash('warning', 'OPcache temizleme isteği çalıştırılamadı (opcache.restrict_api kısıtlaması olabilir).');
        }

        $this->redirect($this->safeReturnPath('/panel/super-admin/saglik'));
    }

    public function clearErrorLog(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $this->ensureStorageDir();
        $logPath = APP_ROOT . '/storage/error.log';
        $oldSize = file_exists($logPath) ? (int) @filesize($logPath) : 0;

        $ok = (@file_put_contents($logPath, '') !== false);

        $this->audit('ERROR_LOG_CLEAR', 'super_admin', 'error_log', null, ['size' => $oldSize], ['size' => 0]);

        if ($ok) {
            $this->flash('success', 'storage/error.log sıfırlandı.');
        } else {
            $this->flash('error', 'storage/error.log yazılamadı; dosya izinlerini kontrol edin.');
        }

        $this->redirect('/panel/super-admin/saglik');
    }

    public function toggleMaintenance(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $this->ensureStorageDir();
        $flagPath = APP_ROOT . '/storage/maintenance.flag';
        $current  = $this->maintenanceStatus();
        $mode     = trim((string) ($_POST['mode'] ?? ''));
        $enable   = match ($mode) {
            'enable'  => true,
            'disable' => false,
            default   => !$current['enabled'],
        };

        $user    = Auth::user();
        $message = trim((string) ($_POST['message'] ?? ''));

        if ($enable) {
            $payload = [
                'enabled'         => true,
                'message'         => $message !== ''
                    ? $message
                    : 'Sistem bakım çalışması nedeniyle geçici olarak durdurulmuştur. Kısa süre içinde tekrar hizmete açılacaktır.',
                'updated_by'      => Auth::id(),
                'updated_by_name' => $user['full_name'] ?? 'Admin',
                'updated_at'      => date('c'),
            ];
            $written = (@file_put_contents($flagPath, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false);

            $this->audit('MAINTENANCE_ENABLE', 'super_admin', 'maintenance', null, $current, $payload);

            if ($written) {
                $this->flash('warning', 'Bakım modu AKTİF edildi (storage/maintenance.flag oluşturuldu).');
            } else {
                $this->flash('error', 'storage/maintenance.flag oluşturulamadı.');
            }
        } else {
            if (file_exists($flagPath)) {
                @unlink($flagPath);
            }
            $this->audit('MAINTENANCE_DISABLE', 'super_admin', 'maintenance', null, $current, ['enabled' => false]);
            $this->flash('success', 'Bakım modu KAPATILDI (normal çalışma).');
        }

        $this->redirect($this->safeReturnPath('/panel/super-admin/saglik'));
    }

    // ================================================================
    // 3. KONTROLLÜ MİGRASYON MERKEZİ
    // ================================================================

    public function migrations(array $params = []): void
    {
        Auth::requireRole('admin');

        $db    = Database::getInstance()->getConnection();
        $all   = $this->inspectMigrations($db);

        $appliedCount = count(array_filter($all, static fn(array $c): bool => !empty($c['applied'])));
        $pending      = array_values(array_filter($all, static fn(array $c): bool => empty($c['applied'])));
        $pendingCount = count($pending);

        $this->view('super_admin/migrations', [
            'page_title'        => 'Kontrollü Migrasyon Merkezi',
            'sa_tab'            => 'migrations',
            'cards'             => $pending,   // yalnızca bekleyenler; uygulananlar ayrı sayfada
            'totalCount'        => count($all),
            'appliedCount'      => $appliedCount,
            'pendingCount'      => $pendingCount,
            'pendingMigrations' => $pendingCount,
            'trashCount'        => $this->countTrashItems($db),
            'maintenance'       => $this->maintenanceStatus(),
        ]);
    }

    /** Uygulanmış (tamamlanmış) migrasyon kartları — Migrasyon Merkezi'nden ayrı ekran. */
    public function appliedMigrations(array $params = []): void
    {
        Auth::requireRole('admin');

        $db    = Database::getInstance()->getConnection();
        $all   = $this->inspectMigrations($db);
        $done  = array_values(array_filter($all, static fn(array $c): bool => !empty($c['applied'])));

        $this->view('super_admin/migrations_applied', [
            'page_title'        => 'Uygulanan Migrasyonlar',
            'sa_tab'            => 'migrations_applied',
            'cards'             => $done,
            'totalCount'        => count($all),
            'appliedCount'      => count($done),
            'pendingMigrations' => count($all) - count($done),
            'trashCount'        => $this->countTrashItems($db),
            'maintenance'       => $this->maintenanceStatus(),
        ]);
    }

    public function runMigration(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $cardKey = trim((string) ($_POST['card'] ?? ''));
        $allowed = ['portal_roles', 'full_permissions', 'audit_extended', 'soft_delete', 'attendance_sms_setting', 'etut_system', 'etut_talep', 'bursluluk_applications', 'bursluluk_rooms', 'term_isolation', 'bursluluk_students_term', 'bursluluk_internal', 'bursluluk_checkin', 'auth_hardening', 'merge_ortak_kurucu', 'clear_user_exceptions', 'security_login_pin', 'teacher_bulk', 'performance_indexes', 'finance_v2', 'uppercase_data', 'web_push', 'phone_format', 'student_history', 'school_list', 'ders_programi', 'student_definitions', 'security_v65', 'db_backup', 'student_contract', 'attendance_reminders', 'cash_ledger', 'trash_bin', 'onburo', 'on_kayit', 'sms_batches', 'student_admin_notes', 'class_school_grade'];

        if (!in_array($cardKey, $allowed, true)) {
            $this->flash('error', 'Geçersiz migrasyon kartı.');
            $this->redirect('/panel/super-admin/migrasyon');
        }

        $db = Database::getInstance()->getConnection();

        try {
            $resultMsg = match ($cardKey) {
                'portal_roles'           => $this->applyPortalRolesMigration($db),
                'full_permissions'       => $this->applyFullPermissionsMigration($db),
                'audit_extended'         => $this->applyAuditExtendedMigration($db),
                'soft_delete'            => $this->applySoftDeleteMigration($db),
                'attendance_sms_setting' => $this->applyAttendanceSmsSettingMigration($db),
                'etut_system'            => $this->applyEtutSystemMigration($db),
                'etut_talep'             => EtutTalep::apply($db),
                'on_kayit'               => OnKayit::apply($db),
                'bursluluk_applications' => $this->applyBurslulukApplicationsMigration($db),
                'bursluluk_rooms'        => $this->applyBurslulukRoomsMigration($db),
                'term_isolation'         => $this->applyTermIsolationMigration($db),
                'bursluluk_students_term' => $this->applyBurslulukStudentsTermMigration($db),
                'bursluluk_internal'     => $this->applyBurslulukInternalMigration($db),
                'bursluluk_checkin'      => (static function (PDO $db): string {
                    $res = BurslulukCheckin::apply($db);
                    if (empty($res['ok'])) {
                        throw new \RuntimeException((string) ($res['message'] ?? 'Karekod giriş migrasyonu uygulanamadı.'));
                    }
                    return (string) ($res['message'] ?? 'Karekod giriş kolonları hazır.');
                })($db),
                'auth_hardening'         => $this->applyAuthHardeningMigration($db),
                'merge_ortak_kurucu'     => $this->applyMergeOrtakKurucuMigration($db),
                'clear_user_exceptions'  => $this->applyClearUserExceptionsMigration($db),
                'security_login_pin'     => $this->applySecurityLoginPinMigration($db),
                'teacher_bulk'           => $this->applyTeacherBulkMigration($db),
                'performance_indexes'    => PerfIndexes::apply($db),
                'finance_v2'             => FinanceV2::apply($db),
                'uppercase_data'         => $this->applyUppercaseDataMigration($db),
                'web_push'               => WebPush::applySchema($db),
                'phone_format'           => $this->applyPhoneFormatMigration($db),
                'student_history'        => StudentHistory::apply($db),
                'school_list'            => SchoolList::apply($db),
                'ders_programi'          => DersProgrami::apply($db),
                'student_definitions'    => StudentDefinitions::apply($db),
                'security_v65'           => SecurityV65::apply($db),
                'db_backup'              => DbBackup::apply($db),
                'student_contract'       => StudentContract::apply($db),
                'attendance_reminders'   => AttendanceReminders::apply($db),
                'cash_ledger'            => CashLedger::apply($db),
                'trash_bin'              => TrashBin::apply($db),
                'onburo'                 => OnburoSetup::apply($db),
                'sms_batches'            => SmsBatches::apply($db),
                'student_admin_notes'    => StudentNotes::apply($db),
                'class_school_grade'     => ClassGrade::apply($db),
            };

            SchemaCache::forget(); // yeni tablo/kolonlar bir sonraki istekte hemen görülsün

            $this->audit('MIGRATION_RUN', 'super_admin', $cardKey, null, null, [
                'card'   => $cardKey,
                'result' => $resultMsg,
            ]);

            $this->flash('success', "Migrasyon uygulandı ({$cardKey}): {$resultMsg}");
        } catch (\Throwable $e) {
            error_log("Migration failed [{$cardKey}]: " . $e->getMessage());
            $this->flash('error', "Migrasyon çalıştırılamadı ({$cardKey}): " . $e->getMessage());
        }

        $this->redirect('/panel/super-admin/migrasyon');
    }

    // ================================================================
    // 4. VERİTABANI YEDEKLEME (Saf PHP PDO)
    // ================================================================

    public function backups(array $params = []): void
    {
        Auth::requireRole('admin');

        $db     = Database::getInstance()->getConnection();
        $mainDb = $this->measureMainDb($db);
        $bursDb = $this->measureBurslulukDb();

        $mainSummary = $this->summarizeTables($this->fetchTableSizes($db));
        $bursSummary = ['tables' => 0, 'rows' => 0, 'bytes' => 0];

        if ($bursDb['ok']) {
            try {
                $bursPdo     = BurslulukDatabase::getInstance()->getConnection();
                $bursSummary = $this->summarizeTables($this->fetchTableSizes($bursPdo));
            } catch (\Throwable $e) {
                $bursDb['ok']    = false;
                $bursDb['error'] = $e->getMessage();
            }
        }

        $recentBackups = [];
        try {
            $recentBackups = $db->query("
                SELECT al.*, u.first_name, u.last_name
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE al.action IN ('DB_BACKUP_DOWNLOAD', 'DB_BACKUP_POSTPONE')
                ORDER BY al.created_at DESC
                LIMIT 15
            ")->fetchAll();
        } catch (\Throwable $e) {
            $recentBackups = [];
        }

        $bk = ['ready' => false];
        $stored = [];
        $events = [];
        try {
            $bk = DbBackup::status($db);
            if ($bk['ready']) {
                $stored = DbBackup::listBackups($db, 80);
                $events = DbBackup::listEvents($db, 20);
            }
        } catch (\Throwable $e) {
            $bk = ['ready' => false];
        }

        $this->view('super_admin/backups', [
            'page_title'        => 'Veritabanı Yedekleme',
            'sa_tab'            => 'backups',
            'mainDb'            => $mainDb,
            'bursDb'            => $bursDb,
            'mainSummary'       => $mainSummary,
            'bursSummary'       => $bursSummary,
            'gzipSupported'     => function_exists('gzencode'),
            'recentBackups'     => $recentBackups,
            'bk'                => $bk,
            'stored'            => $stored,
            'events'            => $events,
            'pendingMigrations' => $this->countPendingMigrations($db),
            'trashCount'        => $this->countTrashItems($db),
            'maintenance'       => $this->maintenanceStatus(),
        ]);
    }

    /**
     * «Şimdi yedek al ve indir»: kart çalıştıysa sunucuda kalıcı, şifreli yedek alınır ve indirilir
     * (son 15 gün kuralına girer); kart çalışmadıysa eski yol (bellekte .sql.gz).
     */
    public function downloadBackup(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $target = (string) ($_POST['target'] ?? 'main');
        if (!in_array($target, ['main', 'bursluluk'], true)) {
            $this->flash('error', 'Geçersiz yedek hedefi.');
            $this->redirect('/panel/super-admin/yedek');
        }

        $db = Database::getInstance()->getConnection();
        if (DbBackup::ready($db)) {
            $r = DbBackup::create($db, $target, 'elle', (int) Auth::id());
            if (!$r['ok']) {
                $this->flash('error', 'Yedek alınamadı: ' . $r['error']);
                $this->redirect('/panel/super-admin/yedek');
            }
            $row = DbBackup::find($db, (int) $r['id']);
            $path = $row ? DbBackup::filePath((string) $row['file_name']) : null;
            if ($row === null || $path === null) {
                $this->flash('error', 'Yedek alındı ama dosyası bulunamadı.');
                $this->redirect('/panel/super-admin/yedek');
            }
            $this->sendStoredBackup($row, $path, 'elle');
        }

        try {
            $pdo = $target === 'bursluluk'
                ? BurslulukDatabase::getInstance()->getConnection()
                : $db;

            @set_time_limit(300);
            $sql = $this->buildSqlDump($pdo, $target);
        } catch (\Throwable $e) {
            error_log("Backup failed [{$target}]: " . $e->getMessage());
            $this->flash('error', 'Yedek oluşturulamadı: ' . $e->getMessage());
            $this->redirect('/panel/super-admin/yedek');
        }

        $useGzip = function_exists('gzencode');
        $payload = $useGzip ? gzencode($sql, 6) : $sql;
        if ($useGzip && $payload === false) {
            $useGzip = false;
            $payload = $sql;
        }
        unset($sql);

        $ext      = $useGzip ? '.sql.gz' : '.sql';
        $filename = 'bilgetercih_' . $target . '_' . date('Y-m-d_His') . $ext;

        $this->audit('DB_BACKUP_DOWNLOAD', 'super_admin', $target, null, null, [
            'target'   => $target,
            'filename' => $filename,
            'bytes'    => strlen($payload),
            'gzip'     => $useGzip,
        ]);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: ' . ($useGzip ? 'application/gzip' : 'application/sql; charset=utf-8'));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($payload));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        echo $payload;
        exit;
    }

    /** POST /panel/super-admin/yedek/al — sunucuda yedek al (indirmeden). */
    public function takeBackup(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $db = Database::getInstance()->getConnection();
        if (!DbBackup::ready($db)) {
            $this->flash('error', 'Önce Migrasyon Merkezi\'nden «Otomatik Veritabanı Yedeği» kartını çalıştırın.');
            $this->redirect('/panel/super-admin/yedek');
        }
        $target = (string) ($_POST['target'] ?? 'main');
        $targets = $target === 'hepsi' ? array_keys(DbBackup::TARGETS) : [$target];
        $done = [];
        $errors = [];
        foreach ($targets as $t) {
            if (!isset(DbBackup::TARGETS[$t])) {
                continue;
            }
            $r = DbBackup::create($db, $t, 'elle', (int) Auth::id());
            if ($r['ok']) {
                $done[] = DbBackup::TARGETS[$t];
            } else {
                $errors[] = DbBackup::TARGETS[$t] . ': ' . $r['error'];
            }
        }
        $this->audit('DB_BACKUP_CREATE', 'super_admin', 'yedek', null, null, ['alinan' => $done, 'hata' => $errors]);
        if ($errors) {
            $this->flash('error', ($done ? 'Alınan: ' . implode(', ', $done) . '. ' : '') . 'Yedek alınamadı: ' . implode(' · ', $errors));
        } else {
            $this->flash('success', 'Yedek alındı: ' . implode(', ', $done) . '.');
        }
        $this->redirect('/panel/super-admin/yedek');
    }

    /** POST /panel/super-admin/yedek/{id}/indir — sunucudaki yedeği indir. */
    public function downloadStoredBackup(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        $row = DbBackup::ready($db) ? DbBackup::find($db, (int) ($params['id'] ?? 0)) : null;
        $path = $row ? DbBackup::filePath((string) $row['file_name']) : null;
        if ($row === null || $path === null) {
            $this->flash('error', 'Yedek dosyası bulunamadı (süresi dolup silinmiş olabilir).');
            $this->redirect('/panel/super-admin/yedek');
        }
        $this->sendStoredBackup($row, $path, 'liste');
    }

    /** POST /panel/super-admin/yedek/sifre — zip şifresini belirle / değiştir. */
    public function saveBackupPassword(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();
        if (!DbBackup::ready($db)) {
            $this->flash('error', 'Önce Migrasyon Merkezi\'nden «Otomatik Veritabanı Yedeği» kartını çalıştırın.');
            $this->redirect('/panel/super-admin/yedek');
        }
        $pass  = (string) ($_POST['backup_pass'] ?? '');
        $pass2 = (string) ($_POST['backup_pass2'] ?? '');
        $problem = DbBackup::passwordProblem($pass);
        if ($problem === null && !hash_equals($pass, $pass2)) {
            $problem = 'İki şifre aynı değil.';
        }
        if ($problem !== null) {
            $this->flash('error', $problem);
            $this->redirect('/panel/super-admin/yedek#sifre');
        }
        $had = DbBackup::hasPassword($db);
        try {
            DbBackup::setPassword($db, $pass);
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect('/panel/super-admin/yedek#sifre');
        }
        // Şifrenin kendisi hiçbir kayda yazılmaz.
        $this->audit('DB_BACKUP_PASSWORD', 'super_admin', 'yedek', null, null, ['islem' => $had ? 'degisti' : 'belirlendi']);
        $this->flash('success', $had
            ? 'Yedek şifresi değişti. Bundan sonraki yedekler yeni şifreyle açılır; eski yedekler eski şifreyle açılmaya devam eder.'
            : 'Yedek şifresi belirlendi. Şifreyi güvenli bir yere yazın: unutulursa yedekler açılamaz.');
        $this->redirect('/panel/super-admin/yedek');
    }

    /** Sunucudaki yedeği gönderir ve denetim günlüğüne yazar (24 saatlik yedek denetimleri bu kaydı arar). */
    private function sendStoredBackup(array $row, string $path, string $via): void
    {
        $this->audit('DB_BACKUP_DOWNLOAD', 'super_admin', (string) $row['target'], (int) $row['id'], null, [
            'target'    => (string) $row['target'],
            'filename'  => (string) $row['file_name'],
            'bytes'     => (int) $row['bytes'],
            'encrypted' => (bool) $row['encrypted'],
            'via'       => $via,
        ]);
        DbBackup::stream($path, (string) $row['file_name']);
        exit;
    }

    // ================================================================
    // 5. ÇÖP KUTUSU (Pasif Kullanıcılar & Soft-Delete Kayıtlar)
    // ================================================================

    public function trash(array $params = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();

        // 30 günü dolanlar açılışta kalıcı silinir (saatlik yedek cron'u da aynısını yapar).
        try {
            TrashBin::purgeExpired($db);
        } catch (\Throwable $e) {
            error_log('Trash purgeExpired failed: ' . $e->getMessage());
        }

        $passiveUsers = [];
        try {
            $passiveUsers = $db->query("
                SELECT u.id, u.username, u.first_name, u.last_name, u.email, u.status,
                       u.updated_at, u.created_at,
                       r.name AS role_name, r.label AS role_label, r.color_hex
                FROM users u
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE u.status IN ('passive', 'inactive')
                ORDER BY u.updated_at DESC, u.id DESC
            ")->fetchAll();
        } catch (\Throwable $e) {
            $passiveUsers = [];
        }

        // v80: anonimleştirilmiş hesaplar listede gösterilmez; kalanlar için bağlı kayıt sayımı.
        $anonymizedCount = 0;
        $passiveUsers = array_values(array_filter($passiveUsers, static function (array $u) use (&$anonymizedCount): bool {
            if (UserPurge::isAnonymized($u)) {
                $anonymizedCount++;
                return false;
            }
            return true;
        }));
        $userLinks = [];
        $linkCheckFailed = false;
        if ($passiveUsers) {
            try {
                $counts = UserPurge::counts($db, UserPurge::discover($db), array_map(static fn (array $u): int => (int) $u['id'], $passiveUsers));
                foreach ($counts as $uid => $entries) {
                    $userLinks[$uid] = UserPurge::summarize($entries);
                }
            } catch (\Throwable $e) {
                error_log('Trash user links failed: ' . $e->getMessage());
                $linkCheckFailed = true;
            }
        }

        $softDeletedItems  = [];
        $missingSoftTables = [];

        foreach (self::TRASH_TABLES as $table => $label) {
            if (!$this->tableExists($db, $table)) {
                continue;
            }
            if (!$this->columnExists($db, $table, 'deleted_at')) {
                $missingSoftTables[$table] = $label;
                continue;
            }

            $items = $this->fetchSoftDeletedForTable($db, $table, $label);
            foreach ($items as $item) {
                $softDeletedItems[] = $item;
            }
        }

        usort($softDeletedItems, static function (array $a, array $b): int {
            return strcmp((string) ($b['deleted_at'] ?? ''), (string) ($a['deleted_at'] ?? ''));
        });

        // v84: silinen her şey başlık başlık (modül), 30 gün; çöp kutusu (trash_items) + eski soft-delete satırları.
        $now = time();
        $deletedRows = [];
        foreach (TrashBin::items($db) as $it) {
            $deletedRows[] = [
                'source'          => 'trash',
                'id'              => (int) $it['id'],
                'module'          => (string) $it['module'],
                'title'           => (string) $it['title'],
                'meta'            => '',
                'deleted_at'      => (string) $it['deleted_at'],
                'deleted_by_name' => (string) $it['deleted_by_name'],
                'days_left'       => TrashBin::daysLeft((string) $it['expires_at'], $now),
            ];
        }
        foreach ($softDeletedItems as $it) {
            $deletedRows[] = [
                'source'          => 'legacy',
                'table'           => $it['table'],
                'id'              => (int) $it['id'],
                'module'          => TrashBin::LEGACY_TABLES[$it['table']] ?? $it['table'],
                'title'           => (string) $it['title'],
                'meta'            => (string) $it['meta'],
                'deleted_at'      => (string) $it['deleted_at'],
                'deleted_by_name' => (string) $it['deleted_by_name'],
                'days_left'       => $it['deleted_at'] !== '' ? TrashBin::daysLeft(TrashBin::expiresFrom((string) $it['deleted_at']), $now) : TrashBin::DAYS,
            ];
        }
        usort($deletedRows, static fn (array $a, array $b): int => strcmp($b['deleted_at'], $a['deleted_at']));
        $deletedGroups = TrashBin::group($deletedRows);

        $trashCount = count($passiveUsers) + count($deletedRows);

        $this->view('super_admin/trash', [
            'page_title'        => 'Çöp Kutusu',
            'sa_tab'            => 'trash',
            'passiveUsers'      => $passiveUsers,
            'userLinks'         => $userLinks,
            'linkCheckFailed'   => $linkCheckFailed,
            'anonymizedCount'   => $anonymizedCount,
            'softDeletedItems'  => $softDeletedItems,
            'deletedGroups'     => $deletedGroups,
            'deletedTotal'      => count($deletedRows),
            'trashBinReady'     => TrashBin::ready($db),
            'missingSoftTables' => $missingSoftTables,
            'trashCount'        => $trashCount,
            'pendingMigrations' => $this->countPendingMigrations($db),
            'maintenance'       => $this->maintenanceStatus(),
        ]);
    }

    public function restoreTrash(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $table = trim((string) ($_POST['table'] ?? ''));
        $id    = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('error', 'Geçersiz kayıt kimliği.');
            $this->redirect('/panel/super-admin/cop');
        }

        $db = Database::getInstance()->getConnection();

        if ($table === 'users') {
            $stmt = $db->prepare("SELECT id, username, status FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch();

            if (!$row || !in_array($row['status'], ['passive', 'inactive'], true)) {
                $this->flash('error', 'Pasif kullanıcı kaydı bulunamadı.');
                $this->redirect('/panel/super-admin/cop');
            }
            if (UserPurge::isAnonymized($row)) {
                $this->flash('error', 'Anonimleştirilmiş kullanıcı tekrar aktif edilemez.');
                $this->redirect('/panel/super-admin/cop');
            }

            $db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$id]);
            $this->audit('TRASH_RESTORE', 'super_admin', 'users', $id, ['status' => $row['status']], ['status' => 'active']);
            $this->flash('success', 'Kullanıcı tekrar aktif edildi: ' . $row['username']);
            $this->redirect('/panel/super-admin/cop');
        }

        if (!array_key_exists($table, self::TRASH_TABLES)) {
            $this->flash('error', 'Yetkisiz tablo adı.');
            $this->redirect('/panel/super-admin/cop');
        }

        if (!$this->tableExists($db, $table) || !$this->columnExists($db, $table, 'deleted_at')) {
            $this->flash('error', 'Bu tabloda çöp kutusu (deleted_at) desteği aktif değil.');
            $this->redirect('/panel/super-admin/cop');
        }

        $stmt = $db->prepare("SELECT * FROM `{$table}` WHERE id = ? AND deleted_at IS NOT NULL LIMIT 1");
        $stmt->execute([$id]);
        $old = $stmt->fetch();

        if (!$old) {
            $this->flash('error', 'Silinmiş kayıt bulunamadı.');
            $this->redirect('/panel/super-admin/cop');
        }

        $hasDeletedBy = $this->columnExists($db, $table, 'deleted_by');
        $sql = $hasDeletedBy
            ? "UPDATE `{$table}` SET deleted_at = NULL, deleted_by = NULL WHERE id = ?"
            : "UPDATE `{$table}` SET deleted_at = NULL WHERE id = ?";
        try {
            $db->beginTransaction();
            $db->prepare($sql)->execute([$id]);
            if ($table === 'expenses') {
                $this->reviveLegacyExpenseCash($db, $id);
            }
            $db->commit();
        } catch (\DomainException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Geri alınamadı: ' . $e->getMessage());
            $this->redirect('/panel/super-admin/cop');
        }

        $this->audit('TRASH_RESTORE', 'super_admin', $table, $id, [
            'deleted_at' => $old['deleted_at'] ?? null,
        ], [
            'deleted_at' => null,
        ]);

        $this->flash('success', self::TRASH_TABLES[$table] . " #{$id} geri yüklendi.");
        $this->redirect('/panel/super-admin/cop');
    }

    public function purgeTrash(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $table = trim((string) ($_POST['table'] ?? ''));
        $id    = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->flash('error', 'Geçersiz kayıt kimliği.');
            $this->redirect('/panel/super-admin/cop');
        }

        if ($table === 'users') {
            $this->purgeUser($id);
        }

        if (!array_key_exists($table, self::TRASH_TABLES)) {
            $this->flash('error', 'Yetkisiz tablo adı.');
            $this->redirect('/panel/super-admin/cop');
        }

        $db = Database::getInstance()->getConnection();
        if (!$this->tableExists($db, $table) || !$this->columnExists($db, $table, 'deleted_at')) {
            $this->flash('error', 'Bu tabloda çöp kutusu (deleted_at) desteği aktif değil.');
            $this->redirect('/panel/super-admin/cop');
        }

        $stmt = $db->prepare("SELECT * FROM `{$table}` WHERE id = ? AND deleted_at IS NOT NULL LIMIT 1");
        $stmt->execute([$id]);
        $old = $stmt->fetch();

        if (!$old) {
            $this->flash('error', 'Yalnızca çöp kutusundaki (deleted_at dolu) kayıtlar kalıcı silinebilir.');
            $this->redirect('/panel/super-admin/cop');
        }

        try {
            $del = $db->prepare("DELETE FROM `{$table}` WHERE id = ? AND deleted_at IS NOT NULL");
            $del->execute([$id]);

            if ($del->rowCount() > 0) {
                $this->audit('TRASH_PURGE', 'super_admin', $table, $id, $old, null);
                $this->flash('success', self::TRASH_TABLES[$table] . " #{$id} kalıcı olarak silindi.");
            } else {
                $this->flash('warning', 'Kayıt silinemedi veya zaten kaldırılmış.');
            }
        } catch (\PDOException $e) {
            error_log("Trash purge failed [{$table}#{$id}]: " . $e->getMessage());
            $this->flash('error', 'Bağlı kayıtlar nedeniyle kalıcı silme yapılamadı.');
        }

        $this->redirect('/panel/super-admin/cop');
    }

    /** v84: eski soft-delete gider geri alınınca silmede iptal edilen kasa hareketi yeniden etkin olur. */
    private function reviveLegacyExpenseCash(PDO $db, int $expenseId): void
    {
        if (!TrashBin::tableExists($db, 'cash_movements')) {
            return;
        }
        if (TrashBin::activeCashIds($db, 'gider', $expenseId)) {
            return; // zaten etkin hareketi var
        }
        $st = $db->prepare("SELECT id, voided_at FROM cash_movements
                            WHERE source_type = 'gider' AND source_id = ? AND is_void = 1 AND void_reason = 'GİDER SİLİNDİ'
                            ORDER BY voided_at DESC, id DESC");
        $st->execute([$expenseId]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        if (!$rows) {
            return;
        }
        $last = (string) $rows[0]['voided_at'];
        $ids  = [];
        foreach ($rows as $r) {
            if ((string) $r['voided_at'] === $last) {
                $ids[] = (int) $r['id'];
            }
        }
        TrashBin::reviveCash($db, $ids);
    }

    /** v84: çöp kutusundaki kaydı (trash_items) aynı numarayla geri alır. */
    public function restoreTrashItem(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $id = (int) ($_POST['item'] ?? 0);
        $db = Database::getInstance()->getConnection();
        if ($id <= 0 || !TrashBin::ready($db)) {
            $this->flash('error', 'Geçersiz çöp kutusu kaydı.');
            $this->redirect('/panel/super-admin/cop');
        }
        try {
            $item = TrashBin::restore($db, $id);
            SchemaCache::forget();
            $this->audit('TRASH_RESTORE', 'super_admin', 'trash_items', $id, null, [
                'module' => $item['module'], 'table' => $item['main_table'], 'record_id' => $item['main_id'], 'title' => $item['title'],
            ]);
            $this->flash('success', TrashBin::moduleLabel((string) $item['module']) . ' › «' . $item['title'] . '» geri alındı.');
        } catch (\DomainException $e) {
            $this->flash('error', 'Geri alınamadı: ' . $e->getMessage());
        } catch (\Throwable $e) {
            error_log('Trash item restore failed [' . $id . ']: ' . $e->getMessage());
            $this->flash('error', 'Kayıt geri alınamadı.');
        }
        $this->redirect('/panel/super-admin/cop');
    }

    /** v84: çöp kutusundaki kaydı kalıcı siler (geri alınamaz). */
    public function purgeTrashItem(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $id = (int) ($_POST['item'] ?? 0);
        $db = Database::getInstance()->getConnection();
        if ($id <= 0 || !TrashBin::ready($db)) {
            $this->flash('error', 'Geçersiz çöp kutusu kaydı.');
            $this->redirect('/panel/super-admin/cop');
        }
        try {
            $item = TrashBin::purge($db, $id);
            if (!$item) {
                $this->flash('warning', 'Kayıt zaten silinmiş.');
            } else {
                $this->audit('TRASH_PURGE', 'super_admin', 'trash_items', $id, [
                    'module' => $item['module'], 'table' => $item['main_table'], 'record_id' => $item['main_id'], 'title' => $item['title'],
                ], null);
                $this->flash('success', TrashBin::moduleLabel((string) $item['module']) . ' › «' . $item['title'] . '» kalıcı olarak silindi.');
            }
        } catch (\Throwable $e) {
            error_log('Trash item purge failed [' . $id . ']: ' . $e->getMessage());
            $this->flash('error', 'Kayıt kalıcı silinemedi.');
        }
        $this->redirect('/panel/super-admin/cop');
    }

    /** Pasif kullanıcıyı (hiçbir kayda bağlı değilse) kalıcı siler. */
    private function purgeUser(int $id): void
    {
        $db  = Database::getInstance()->getConnection();
        $row = $this->passiveUserRow($db, $id);
        if ($row === null) {
            $this->redirect('/panel/super-admin/cop');
        }

        try {
            $res = UserPurge::purge($db, $id, UserPurge::discover($db));
        } catch (\Throwable $e) {
            error_log("User purge failed [users#{$id}]: " . $e->getMessage());
            $this->flash('error', 'Kullanıcı silinemedi: bağlı kayıtlar denetlenemedi ya da veritabanı silmeye izin vermedi. Anonimleştirmeyi kullanabilirsiniz.');
            $this->redirect('/panel/super-admin/cop');
        }

        if (!$res['ok']) {
            if ($res['blocking']) {
                $this->flash('error', 'Kullanıcı bağlı kayıtları olduğu için silinemedi: ' . UserPurge::reasonText($res['blocking']) . '. Anonimleştirmeyi kullanabilirsiniz.');
            } else {
                $this->flash('warning', 'Kullanıcı silinemedi ya da zaten kaldırılmış.');
            }
            $this->redirect('/panel/super-admin/cop');
        }

        UserPurge::removePhoto($res['photo']);
        $this->audit('TRASH_PURGE', 'super_admin', 'users', $id, [
            'username'  => (string) $row['username'],
            'role'      => (string) ($row['role_name'] ?? ''),
            'status'    => (string) $row['status'],
        ], null);
        $this->flash('success', 'Kullanıcı kalıcı olarak silindi: ' . $row['username']);
        $this->redirect('/panel/super-admin/cop');
    }

    /** Bağlı kaydı olan pasif kullanıcının kişisel bilgilerini siler (kayıtlar «SİLİNMİŞ KULLANICI» görünür). */
    public function anonymizeUser(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->flash('error', 'Geçersiz kayıt kimliği.');
            $this->redirect('/panel/super-admin/cop');
        }

        $db  = Database::getInstance()->getConnection();
        $row = $this->passiveUserRow($db, $id);
        if ($row === null) {
            $this->redirect('/panel/super-admin/cop');
        }
        if (UserPurge::isAnonymized($row)) {
            $this->flash('warning', 'Bu kullanıcı zaten anonimleştirilmiş.');
            $this->redirect('/panel/super-admin/cop');
        }

        try {
            $profileMeta = SchemaCache::tableExists($db, 'student_profiles') ? UserPurge::columnMeta($db, 'student_profiles') : [];
            $res = UserPurge::anonymize(
                $db,
                $id,
                UserPurge::discover($db),
                UserPurge::columnMeta($db, 'users'),
                $profileMeta,
                AccountPassword::unknownHash()
            );
        } catch (\Throwable $e) {
            error_log("User anonymize failed [users#{$id}]: " . $e->getMessage());
            $this->flash('error', 'Kullanıcı anonimleştirilemedi.');
            $this->redirect('/panel/super-admin/cop');
        }

        Auth::revokeUserSessions($id);
        UserPurge::removePhoto($res['photo']);
        // Denetim kaydına kişisel bilgi yazılmaz; yalnız rol ve temizlenen alan adları.
        $this->audit('USER_ANONYMIZE', 'super_admin', 'users', $id, [
            'role' => (string) ($row['role_name'] ?? ''),
        ], [
            'username' => UserPurge::anonUsername($id),
            'cleared'  => $res['cleared'],
        ]);
        $this->flash('success', 'Kullanıcı anonimleştirildi. Kayıtlarında artık «SİLİNMİŞ KULLANICI» görünür.');
        $this->redirect('/panel/super-admin/cop');
    }

    /** Pasif kullanıcı satırı; yoksa uyarı yazıp null döner. */
    private function passiveUserRow(\PDO $db, int $id): ?array
    {
        $stmt = $db->prepare("
            SELECT u.id, u.username, u.first_name, u.last_name, u.status, r.name AS role_name
            FROM users u
            LEFT JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row || !in_array($row['status'], ['passive', 'inactive'], true)) {
            $this->flash('error', 'Pasif kullanıcı kaydı bulunamadı. Yalnız pasif kullanıcılar silinebilir ya da anonimleştirilebilir.');
            return null;
        }
        if ($id === (int) Auth::id()) {
            $this->flash('error', 'Kendi hesabınızı silemezsiniz.');
            return null;
        }
        return $row;
    }

    // ================================================================
    // 6. OTURUM YÖNETİMİ & KİMLİĞE BÜRÜNME (IMPERSONATION)
    // ================================================================

    public function sessions(array $params = []): void
    {
        Auth::requireRole('admin');
        $db = Database::getInstance()->getConnection();

        $currentToken = (string) ($_COOKIE['bt_remember'] ?? '');
        $sessions     = [];

        try {
            $rows = $db->query("
                SELECT us.*,
                       u.username, u.first_name, u.last_name, u.last_login_at,
                       r.name AS role_name, r.label AS role_label, r.color_hex
                FROM user_sessions us
                JOIN users u ON u.id = us.user_id
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE us.expires_at > NOW()
                ORDER BY COALESCE(us.last_used_at, us.expires_at) DESC
            ")->fetchAll();

            foreach ($rows as $row) {
                $token = (string) ($row['session_token'] ?? '');
                // v65: kayıtta jetonun özeti ('h$' + sha256) durur; eski kayıtlar düz metin olabilir
                $row['is_current_device'] = ($currentToken !== '' && $token !== ''
                    && (hash_equals($token, Auth::rememberDigest($currentToken)) || hash_equals($token, $currentToken)));
                $shown                    = str_starts_with($token, Auth::REMEMBER_PREFIX) ? substr($token, strlen(Auth::REMEMBER_PREFIX)) : $token;
                $row['token_prefix']      = $token !== '' ? substr($shown, 0, 8) . '…' : '—';
                $row['token_hash']        = $token !== '' ? hash('sha256', $token) : '';
                unset($row['session_token']);
                $sessions[] = $row;
            }
        } catch (\Throwable $e) {
            $sessions = [];
        }

        // Canlı (tarayıcı) oturumları: son 2 saatte görülen, iptal edilmemiş
        $liveSessions = [];
        try {
            if ($this->tableExists($db, 'auth_sessions')) {
                $liveSessions = $db->query("
                    SELECT a.id, a.user_id, a.ip_address, a.user_agent, a.created_at, a.last_seen_at,
                           u.username, u.first_name, u.last_name,
                           r.label AS role_label, r.name AS role_name, r.color_hex
                    FROM auth_sessions a
                    JOIN users u ON u.id = a.user_id
                    LEFT JOIN roles r ON r.id = u.role_id
                    WHERE a.revoked_at IS NULL AND a.last_seen_at > (NOW() - INTERVAL 2 HOUR)
                    ORDER BY a.last_seen_at DESC
                    LIMIT 300
                ")->fetchAll();
            }
        } catch (\Throwable $e) {
            $liveSessions = [];
        }

        $recentUsers = [];
        try {
            $recentUsers = $db->query("
                SELECT u.id, u.username, u.first_name, u.last_name, u.last_login_at, u.status,
                       r.name AS role_name, r.label AS role_label, r.color_hex
                FROM users u
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE u.last_login_at IS NOT NULL
                ORDER BY u.last_login_at DESC
                LIMIT 25
            ")->fetchAll();
        } catch (\Throwable $e) {
            $recentUsers = [];
        }

        $impersonateCandidates = [];
        try {
            $candStmt = $db->prepare("
                SELECT u.id, u.username, u.first_name, u.last_name,
                       r.name AS role_name, r.label AS role_label
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE u.status = 'active' AND u.id != ? AND r.name <> 'admin'
                ORDER BY r.sort_order ASC, u.first_name ASC, u.last_name ASC
                LIMIT 250
            ");
            $candStmt->execute([Auth::id()]);
            $impersonateCandidates = $candStmt->fetchAll();
        } catch (\Throwable $e) {
            $impersonateCandidates = [];
        }

        $this->view('super_admin/sessions', [
            'page_title'            => 'Oturum Yönetimi & Kimliğe Bürünme',
            'sa_tab'                => 'sessions',
            'sessions'              => $sessions,
            'liveSessions'          => $liveSessions,
            'currentSidHash'        => hash('sha256', session_id()),
            'recentUsers'           => $recentUsers,
            'impersonateCandidates' => $impersonateCandidates,
            'currentAdminId'        => Auth::id(),
            'isImpersonating'       => method_exists(Auth::class, 'isImpersonating') ? Auth::isImpersonating() : false,
            'pendingMigrations'     => $this->countPendingMigrations($db),
            'trashCount'            => $this->countTrashItems($db),
            'maintenance'           => $this->maintenanceStatus(),
        ]);
    }

    public function revokeSession(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $sessionId = (int) ($_POST['session_id'] ?? 0);
        $tokenHash = trim((string) ($_POST['token_hash'] ?? ''));
        $liveId    = (int) ($_POST['auth_session_id'] ?? 0);
        $db        = Database::getInstance()->getConnection();

        // Canlı tarayıcı oturumunu iptal et (kullanıcı bir sonraki istekte düşer)
        if ($liveId > 0 && $this->tableExists($db, 'auth_sessions')) {
            $st = $db->prepare("SELECT user_id, sid_hash FROM auth_sessions WHERE id = ? LIMIT 1");
            $st->execute([$liveId]);
            $row = $st->fetch();
            if (!$row || hash_equals((string) $row['sid_hash'], hash('sha256', session_id()))) {
                $this->flash('error', !$row ? 'Oturum kaydı bulunamadı.' : 'Kendi oturumunuzu iptal edemezsiniz (Çıkış yapın).');
                $this->redirect('/panel/super-admin/oturumlar');
            }
            $db->prepare("UPDATE auth_sessions SET revoked_at = NOW() WHERE id = ?")->execute([$liveId]);
            $this->audit('SESSION_REVOKE', 'super_admin', 'auth_sessions', $liveId, ['target_user_id' => (int) $row['user_id']], null);
            $this->flash('success', 'Canlı oturum iptal edildi; kullanıcı bir sonraki istekte çıkış yapar.');
            $this->redirect('/panel/super-admin/oturumlar');
        }

        $hasIdCol = $this->columnExists($db, 'user_sessions', 'id');

        if ($hasIdCol && $sessionId > 0) {
            $stmt = $db->prepare("SELECT id, user_id, ip_address FROM user_sessions WHERE id = ? LIMIT 1");
            $stmt->execute([$sessionId]);
            $row = $stmt->fetch();

            if (!$row) {
                $this->flash('error', 'Oturum kaydı bulunamadı.');
                $this->redirect('/panel/super-admin/oturumlar');
            }

            $db->prepare("DELETE FROM user_sessions WHERE id = ?")->execute([$sessionId]);
            $this->audit('SESSION_REVOKE', 'super_admin', 'user_sessions', $sessionId, [
                'target_user_id' => (int) $row['user_id'],
                'ip_address'     => $row['ip_address'] ?? '',
            ], null);
        } elseif ($tokenHash !== '' && preg_match('/^[a-f0-9]{64}$/i', $tokenHash)) {
            $stmt = $db->prepare("SELECT user_id, ip_address FROM user_sessions WHERE SHA2(session_token, 256) = ? LIMIT 1");
            $stmt->execute([$tokenHash]);
            $row = $stmt->fetch();

            if (!$row) {
                $this->flash('error', 'Oturum kaydı bulunamadı.');
                $this->redirect('/panel/super-admin/oturumlar');
            }

            $db->prepare("DELETE FROM user_sessions WHERE SHA2(session_token, 256) = ?")->execute([$tokenHash]);
            $this->audit('SESSION_REVOKE', 'super_admin', 'user_sessions', null, [
                'target_user_id' => (int) $row['user_id'],
                'ip_address'     => $row['ip_address'] ?? '',
            ], null);
        } else {
            $this->flash('error', 'Geçersiz oturum bilgisi.');
            $this->redirect('/panel/super-admin/oturumlar');
        }

        $this->flash('success', 'Seçili oturum token\'ı iptal edildi.');
        $this->redirect('/panel/super-admin/oturumlar');
    }

    public function revokeAllSessions(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $db      = Database::getInstance()->getConnection();
        $adminId = (int) Auth::id();

        $stmt = $db->prepare("DELETE FROM user_sessions WHERE user_id <> ?");
        $stmt->execute([$adminId]);
        $revokedCount = $stmt->rowCount();

        // Canlı oturumlar: iptal işareti + session_version artışı (kalan tüm açık oturumlar düşer)
        if ($this->tableExists($db, 'auth_sessions')) {
            $rv = $db->prepare("UPDATE auth_sessions SET revoked_at = NOW() WHERE user_id <> ? AND revoked_at IS NULL");
            $rv->execute([$adminId]);
            $revokedCount += $rv->rowCount();
        }
        if ($this->columnExists($db, 'users', 'session_version')) {
            $db->prepare("UPDATE users SET session_version = session_version + 1 WHERE id <> ?")->execute([$adminId]);
        }

        $this->audit('SESSION_REVOKE_ALL', 'super_admin', 'user_sessions', null, null, [
            'excluded_admin_id' => $adminId,
            'revoked_count'     => $revokedCount,
        ]);

        $this->flash('success', "Mevcut admin dışındaki {$revokedCount} aktif oturum iptal edildi.");
        $this->redirect('/panel/super-admin/oturumlar');
    }

    public function startImpersonate(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();

        $targetId = (int) ($params['id'] ?? $_POST['user_id'] ?? 0);
        $reason   = trim((string) ($_POST['reason'] ?? ''));

        if ($targetId <= 0) {
            $this->flash('error', 'Hedef kullanıcı seçilmedi.');
            $this->redirect('/panel/super-admin/oturumlar');
        }

        if ($targetId === (int) Auth::id()) {
            $this->flash('warning', 'Kendi hesabınızı taklit edemezsiniz.');
            $this->redirect('/panel/super-admin/oturumlar');
        }

        if (!method_exists(Auth::class, 'startImpersonation')) {
            $this->flash('error', 'Auth::startImpersonation() altyapısı henüz yüklenmemiş.');
            $this->redirect('/panel/super-admin/oturumlar');
        }

        if (Auth::startImpersonation($targetId, $reason)) {
            $targetUser = Auth::user();
            $dest       = Auth::home();
            $this->flash('info', ($targetUser['full_name'] ?? 'Kullanıcı') . ' olarak görünüm aktif edildi.');
            $this->redirect($dest);
        }

        $this->flash('error', 'Hedef kullanıcıya geçiş yapılamadı (admin hesapları taklit edilemez, hesap pasif olabilir veya zaten impersonate oturumu aktif).');
        $this->redirect('/panel/super-admin/oturumlar');
    }

    public function stopImpersonate(array $params = []): void
    {
        Auth::require();
        CSRF::verifyOrFail();

        if (!method_exists(Auth::class, 'stopImpersonation')) {
            $this->flash('error', 'Auth::stopImpersonation() altyapısı henüz yüklenmemiş.');
            $this->redirect('/panel');
        }

        if (Auth::stopImpersonation()) {
            $this->flash('success', 'Kimliğe bürünme oturumu sonlandırıldı; Süper Admin hesabınıza dönüldü.');
            $this->redirect('/panel/super-admin');
        }

        $this->flash('warning', 'Aktif bir kimliğe bürünme oturumu bulunamadı.');
        $this->redirect('/panel');
    }

    // ================================================================
    // MİGRASYON DENETİM & UYGULAMA YARDIMCILARI
    // ================================================================

    private function inspectMigrations(PDO $db): array
    {
        // 1. portal_roles
        $hasPortalCol = $this->columnExists($db, 'roles', 'portal_type');
        $hasKurucu    = false;
        $roleMismatch = 0;
        $roleCount    = 0;

        try {
            $roles     = $db->query("SELECT name" . ($hasPortalCol ? ", portal_type" : "") . " FROM roles")->fetchAll();
            $roleCount = count($roles);
            $expected  = [
                'admin'     => 'super_admin',
                'ogretmen'  => 'ogretmen',
                'ogrenci'   => 'ogrenci',
                'veli'      => 'veli',
                'yonetici'  => 'idareci',
                'muhasebe'  => 'idareci',
                'rehberlik' => 'idareci',
                'kurucu'    => 'idareci',
            ];
            foreach ($roles as $r) {
                if ($r['name'] === 'kurucu') {
                    $hasKurucu = true;
                }
                if ($hasPortalCol && isset($expected[$r['name']]) && ($r['portal_type'] ?? '') !== $expected[$r['name']]) {
                    $roleMismatch++;
                }
            }
        } catch (\Throwable $e) {
            $hasKurucu = false;
        }

        $portalApplied = $hasPortalCol && $hasKurucu && $roleMismatch === 0;
        $portalMissing = [];
        if (!$hasPortalCol) $portalMissing[] = 'roles.portal_type kolonu';
        if (!$hasKurucu)    $portalMissing[] = 'kurucu rolü';
        if ($hasPortalCol && $roleMismatch > 0) $portalMissing[] = "{$roleMismatch} rolde portal_type eşlemesi";
        $portalDetail = $portalApplied
            ? "roles.portal_type sütunu ve {$roleCount} rol (kurucu dahil) senkronize."
            : 'Eksik: ' . implode(', ', $portalMissing);

        // 2. full_permissions
        $catalog = $this->permissionCatalog();
        $existingSlugs = [];
        try {
            $existingSlugs = array_flip(
                $db->query("SELECT CONCAT(module, '_', action) FROM permissions")->fetchAll(\PDO::FETCH_COLUMN)
            );
        } catch (\Throwable $e) {
            $existingSlugs = [];
        }
        $missingPerms = [];
        foreach ($catalog as [$mod, $act, $lbl]) {
            $slug = $mod . '_' . $act;
            if (!isset($existingSlugs[$slug])) {
                $missingPerms[] = $slug;
            }
        }
        $v59DefaultsOk = class_exists('PermissionCatalog', false) ? PermissionCatalog::isV59DefaultsApplied($db) : true;
        $totalCatalog  = count($catalog);
        $presentCount  = $totalCatalog - count($missingPerms);
        $staffBaseOk   = class_exists('PermissionCatalog', false) ? PermissionCatalog::isStaffBaselineApplied($db) : true;
        $permsApplied  = count($missingPerms) === 0 && $v59DefaultsOk && $staffBaseOk;
        $permsDetail   = $permsApplied
            ? "{$presentCount} / {$totalCatalog} izin tanımı ve v59 varsayılan rol eşlemeleri güncel."
            : "{$presentCount} / {$totalCatalog} izin mevcut."
              . (!empty($missingPerms)
                  ? ' Eksik (' . count($missingPerms) . '): ' . implode(', ', array_slice($missingPerms, 0, 6)) . (count($missingPerms) > 6 ? '…' : '') . '.'
                  : '')
              . (!$v59DefaultsOk ? ' v59 rol varsayılanları (Etüt, Öğretmenler, SMS, Öğrenci/Veli portal, Öğretmen Bursluluk kapalı) henüz senkronize edilmedi.' : '')
              . (!$staffBaseOk ? ' v65 personel temel yetkileri denetlenmedi (yalnız hiç yetkisi olmayan rollere verilir; yapılandırılmış roller değişmez).' : '');

        // 3. audit_extended
        $auditCols     = $this->getTableColumns($db, 'audit_logs');
        $auditRequired = ['target_id', 'old_values', 'new_values', 'impersonated_by'];
        $auditMissing  = array_values(array_diff($auditRequired, $auditCols));
        $auditApplied  = empty($auditMissing);
        $auditDetail   = $auditApplied
            ? 'audit_logs tablosunda 4 genişletilmiş sütun mevcut.'
            : 'Eksik sütunlar: ' . implode(', ', $auditMissing);

        // 4. soft_delete
        $softChecked = 0;
        $softMissing = [];
        foreach (array_keys(self::TRASH_TABLES) as $tbl) {
            if (!$this->tableExists($db, $tbl)) {
                continue;
            }
            $softChecked++;
            $cols = $this->getTableColumns($db, $tbl);
            $miss = [];
            if (!in_array('deleted_at', $cols, true)) $miss[] = 'deleted_at';
            if (!in_array('deleted_by', $cols, true)) $miss[] = 'deleted_by';
            if (!empty($miss)) {
                $softMissing[] = $tbl . ' (' . implode(', ', $miss) . ')';
            }
        }
        $softApplied = $softChecked > 0 && empty($softMissing);
        $softDetail  = $softApplied
            ? "{$softChecked} hedef tabloda deleted_at ve deleted_by sütunları hazır."
            : ($softChecked === 0
                ? 'Hedef tablolar bulunamadı.'
                : 'Eksik sütunlar: ' . implode('; ', $softMissing));

        // 5. attendance_sms_setting
        $smsSettingVal = null;
        $smsApplied    = false;
        try {
            $sStmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'attendance_auto_sms' LIMIT 1");
            $sStmt->execute();
            $fetched = $sStmt->fetchColumn();
            if ($fetched !== false) {
                $smsApplied    = true;
                $smsSettingVal = (string) $fetched;
            }
        } catch (\Throwable $e) {
            $smsApplied = false;
        }
        $smsDetail = $smsApplied
            ? 'system_settings.attendance_auto_sms tanımlı (değer: ' . ($smsSettingVal === '1' ? '1 — Aktif' : '0 — Pasif') . ').'
            : "system_settings tablosunda 'attendance_auto_sms' kaydı henüz yok.";

        // 6. etut_system
        $hasEtutSlots    = $this->tableExists($db, 'etut_slots');
        $hasEtutBookings = $this->tableExists($db, 'etut_bookings');
        $etutApplied     = $hasEtutSlots && $hasEtutBookings;
        $etutMissing     = [];
        if (!$hasEtutSlots)    $etutMissing[] = 'etut_slots';
        if (!$hasEtutBookings) $etutMissing[] = 'etut_bookings';
        $etutDetail = $etutApplied
            ? 'etut_slots ve etut_bookings tabloları veritabanında mevcut.'
            : 'Eksik tablolar: ' . implode(', ', $etutMissing);

        // 7. bursluluk_applications
        $hasBursApps   = $this->tableExists($db, 'bursluluk_applications');
        $bursOpenKey   = false;
        try {
            $bStmt = $db->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = 'bursluluk_applications_open'");
            $bStmt->execute();
            $bursOpenKey = ((int) $bStmt->fetchColumn() > 0);
        } catch (\Throwable $e) {
            $bursOpenKey = false;
        }
        $bursAppsApplied = $hasBursApps && $bursOpenKey;
        $bursAppsMissing = [];
        if (!$hasBursApps) $bursAppsMissing[] = 'bursluluk_applications tablosu';
        if (!$bursOpenKey) $bursAppsMissing[] = 'system_settings bursluluk ayarları';
        $bursAppsDetail = $bursAppsApplied
            ? 'bursluluk_applications tablosu ve sınav başvuru ayarları hazır.'
            : 'Eksik: ' . implode(', ', $bursAppsMissing);

        // 8. bursluluk_rooms (Sınav Salonları, Sıra Dağıtımı, Tarih & Duyuru Ayarları)
        $hasRoomsTable = $this->tableExists($db, 'bursluluk_rooms');
        $hasRoomCol    = $hasBursApps && $this->columnExists($db, 'bursluluk_applications', 'room_id');
        $hasSeatCol    = $hasBursApps && $this->columnExists($db, 'bursluluk_applications', 'seat_no');
        $hasPubKey     = false;
        try {
            $rpStmt = $db->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = 'bursluluk_rooms_published'");
            $rpStmt->execute();
            $hasPubKey = ((int) $rpStmt->fetchColumn() > 0);
        } catch (\Throwable $e) {
            $hasPubKey = false;
        }
        $bursRoomsApplied = $hasRoomsTable && $hasRoomCol && $hasSeatCol && $hasPubKey;
        $bursRoomsMissing = [];
        if (!$hasRoomsTable) $bursRoomsMissing[] = 'bursluluk_rooms tablosu';
        if (!$hasRoomCol)    $bursRoomsMissing[] = 'bursluluk_applications.room_id';
        if (!$hasSeatCol)    $bursRoomsMissing[] = 'bursluluk_applications.seat_no';
        if (!$hasPubKey)     $bursRoomsMissing[] = 'sınav tarih/salon duyuru ayarları';
        $bursRoomsDetail = $bursRoomsApplied
            ? 'bursluluk_rooms tablosu, salon/sıra sütunları ve tarih/duyuru ayarları hazır.'
            : 'Eksik: ' . implode(', ', $bursRoomsMissing);

        // 9. term_isolation (Dönem İzolasyonu — Aşama 2)
        $termIso        = TermIsolation::inspect($db);
        $termIsoApplied = TermIsolation::isApplied($termIso);
        $termIsoDetail  = TermIsolation::describe($termIso);

        // 10. bursluluk_students_term (Bursluluk eski sonuç/görüşme kayıtları için dönem izolasyonu)
        $bursStuApplied = false;
        try {
            $bursStu        = BurslulukTerm::inspect(BurslulukDatabase::getInstance()->getConnection());
            $bursStuApplied = BurslulukTerm::isApplied($bursStu);
            $bursStuDetail  = BurslulukTerm::describe($bursStu);
        } catch (\Throwable $e) {
            $bursStuDetail = 'Bursluluk veritabanına bağlanılamadı: ' . $e->getMessage();
        }

        // 11. bursluluk_internal (Kurum içi öğrenci: bursluluk_applications.is_internal + sube)
        $hasBursApps2  = $this->tableExists($db, 'bursluluk_applications');
        $hasInternal   = $hasBursApps2 && $this->columnExists($db, 'bursluluk_applications', 'is_internal');
        $hasSube       = $hasBursApps2 && $this->columnExists($db, 'bursluluk_applications', 'sube');
        $bursIntApplied = $hasInternal && $hasSube;
        $bursIntMissing = [];
        if (!$hasBursApps2) $bursIntMissing[] = 'bursluluk_applications tablosu (önce Kart 7)';
        if ($hasBursApps2 && !$hasInternal) $bursIntMissing[] = 'is_internal sütunu';
        if ($hasBursApps2 && !$hasSube)     $bursIntMissing[] = 'sube sütunu';
        $bursIntDetail = $bursIntApplied
            ? 'bursluluk_applications.is_internal ve sube sütunları hazır.'
            : 'Eksik: ' . implode(', ', $bursIntMissing);

        // 12. auth_hardening
        $authMissing = [];
        if (!$this->columnExists($db, 'roles', 'base_role'))         $authMissing[] = 'roles.base_role';
        if (!$this->columnExists($db, 'users', 'session_version'))   $authMissing[] = 'users.session_version';
        if (!$this->tableExists($db, 'auth_sessions'))               $authMissing[] = 'auth_sessions tablosu';
        $authHardApplied = empty($authMissing);
        $authHardDetail  = $authHardApplied
            ? 'roles.base_role, users.session_version ve auth_sessions hazır.'
            : 'Eksik: ' . implode(', ', $authMissing);

        // 13. merge_ortak_kurucu
        $ortakRoleId = null;
        $kurucuRoleId = null;
        $ortakUsers = 0;
        try {
            foreach ($db->query("SELECT id, name FROM roles WHERE name IN ('ortak','kurucu')")->fetchAll() as $r) {
                if ($r['name'] === 'ortak')  $ortakRoleId  = (int) $r['id'];
                if ($r['name'] === 'kurucu') $kurucuRoleId = (int) $r['id'];
            }
            if ($ortakRoleId) {
                $c = $db->prepare("SELECT COUNT(*) FROM users WHERE role_id = ?");
                $c->execute([$ortakRoleId]);
                $ortakUsers = (int) $c->fetchColumn();
            }
        } catch (\Throwable $e) { /* roles tablosu okunamadı */ }
        $mergeApplied = ($ortakRoleId === null) && ($kurucuRoleId !== null);
        $mergeDetail  = $mergeApplied
            ? "«ortak» rolü yok; tek rol «kurucu» (id {$kurucuRoleId})."
            : ($ortakRoleId !== null
                ? "«ortak» rolü hâlâ mevcut ({$ortakUsers} kullanıcı) — kurucuya birleştirilecek."
                : "«kurucu» rolü tanımlı değil — migrasyon oluşturacak.");

        // 14. clear_user_exceptions
        $exTotal = $exDeny = $exGrant = $exUsers = 0;
        if ($this->tableExists($db, 'user_permissions')) {
            try {
                $row = $db->query("SELECT COUNT(*) AS t, COALESCE(SUM(type = 'deny'), 0) AS d, COALESCE(SUM(type = 'grant'), 0) AS g, COUNT(DISTINCT user_id) AS u FROM user_permissions")->fetch();
                $exTotal = (int) ($row['t'] ?? 0);
                $exDeny  = (int) ($row['d'] ?? 0);
                $exGrant = (int) ($row['g'] ?? 0);
                $exUsers = (int) ($row['u'] ?? 0);
            } catch (\Throwable $e) { /* okunamadı */ }
        }
        // security_login_pin (v20)
        $secPinMissing = [];
        if (!$this->tableExists($db, 'login_attempts')) {
            $secPinMissing[] = 'login_attempts tablosu';
        }
        foreach (['pin_hash', 'pin_set_at'] as $pinCol) {
            if (!$this->columnExists($db, 'users', $pinCol)) {
                $secPinMissing[] = 'users.' . $pinCol;
            }
        }
        $secPinApplied = empty($secPinMissing);
        $secPinDetail  = $secPinApplied
            ? 'Bot koruması ve PIN yapıları hazır.'
            : 'Eksik: ' . implode(', ', $secPinMissing) . '. (Çalıştırılana kadar eski giriş sınırı kullanılır, PIN kilidi kapalı.)';

        // teacher_bulk (v23)
        $tbMissing = [];
        if (!$this->tableExists($db, 'teacher_branches')) {
            $tbMissing[] = 'teacher_branches tablosu';
        }
        if (!$this->columnExists($db, 'users', 'temp_password_expires_at')) {
            $tbMissing[] = 'users.temp_password_expires_at';
        }
        $tbApplied = empty($tbMissing);
        $tbDetail  = $tbApplied
            ? 'Öğretmen branşları ve süreli geçici şifre yapıları hazır.'
            : 'Eksik: ' . implode(', ', $tbMissing) . '. (Çalıştırılana kadar toplu öğretmen ekleme kapalı; «Şifre paylaş» süresiz geçici şifre üretir.)';

        // performance_indexes (v24)
        try {
            $perfInspect = PerfIndexes::inspect($db);
            $perfApplied = PerfIndexes::isApplied($perfInspect);
            $perfDetail  = PerfIndexes::describe($perfInspect);
        } catch (\Throwable $e) {
            $perfApplied = false;
            $perfDetail  = 'Index durumu okunamadı: ' . $e->getMessage();
        }

        $exApplied = ($exTotal === 0);
        $exDetail  = $exApplied
            ? 'Kullanıcıya özel istisna yok; tüm kullanıcılar yalnızca rollerindeki yetkileri kullanıyor.'
            : "{$exUsers} kullanıcıda {$exTotal} kullanıcıya özel istisna var ({$exDeny} engel, {$exGrant} ekstra) — silinecek.";

        return [
            [
                'key'         => 'portal_roles',
                'title'       => '4+1 Portal & Rol Altyapısı',
                'description' => "roles.portal_type VARCHAR(30) sütununu ekler, mevcut rolleri 4+1 portal yapısına eşler ve 'kurucu' rolünü tanımlar.",
                'applied'     => $portalApplied,
                'detail'      => $portalDetail,
            ],
            [
                'key'         => 'full_permissions',
                'title'       => 'Tam Modül × CRUD İzin Kataloğu',
                'description' => 'permissions tablosuna katalogdaki eksik yetkileri (toplam ' . $totalCatalog . ' kayıt) ekler. Sonradan ayrılan yetkiler (Alınmayan Yoklamalar, Kasa Devri & Kör Sayım, Kasa Ayını Kapat / Aç) yalnız bugün o ekrana erişen rollere verilir. Temiz kurulumda hiç yetkisi olmayan personel rollerine (yönetici, öğretmen, muhasebe, rehberlik, kurucu) bir kez temel yetkileri verir; yapılandırılmış rollere dokunmaz, yetki silmez.',
                'applied'     => $permsApplied,
                'detail'      => $permsDetail,
            ],
            [
                'key'         => 'audit_extended',
                'title'       => 'Gelişmiş Audit Log Sütunları',
                'description' => 'audit_logs tablosuna target_id, old_values, new_values ve impersonated_by sütunlarını ekler.',
                'applied'     => $auditApplied,
                'detail'      => $auditDetail,
            ],
            [
                'key'         => 'soft_delete',
                'title'       => 'Çöp Kutusu / Soft-Delete Sütunları',
                'description' => 'announcements, guidance_notes, expenses, exams ve contracts tablolarına deleted_at ve deleted_by sütunlarını ekler.',
                'applied'     => $softApplied,
                'detail'      => $softDetail,
            ],
            [
                'key'         => 'attendance_sms_setting',
                'title'       => 'Yoklama Otomatik Veli SMS Ayarı',
                'description' => "system_settings tablosuna varsayılan '0' değeriyle attendance_auto_sms ayarını ekler.",
                'applied'     => $smsApplied,
                'detail'      => $smsDetail,
            ],
            [
                'key'         => 'etut_system',
                'title'       => 'Birebir / Etüt Randevu Sistemi',
                'description' => 'Birebir ve etüt randevu modülü için etut_slots ile etut_bookings tablolarını idempotent (CREATE TABLE IF NOT EXISTS) olarak oluşturur.',
                'applied'     => $etutApplied,
                'detail'      => $etutDetail,
            ],
            [
                'key'         => 'bursluluk_applications',
                'title'       => 'Online Bursluluk Başvuru Sistemi (/bursluluk)',
                'description' => 'bilgetercih.com/bursluluk halka açık başvuru ekranı ve panel eşleştirme modülü için bursluluk_applications tablosunu ve sınav ayarlarını oluşturur.',
                'applied'     => $bursAppsApplied,
                'detail'      => $bursAppsDetail,
            ],
            [
                'key'         => 'bursluluk_rooms',
                'title'       => 'Bursluluk Sınav Salonları, Otomatik Dağıtım & Tarih Ayarları',
                'description' => 'Kat/salon/sıra kapasitesi tablosunu (bursluluk_rooms), başvurulara room_id/seat_no sütunlarını ve sınav gün tarihleri ile salon duyuru ayarlarını ekler.',
                'applied'     => $bursRoomsApplied,
                'detail'      => $bursRoomsDetail,
            ],
            [
                'key'         => 'term_isolation',
                'title'       => 'Dönem İzolasyonu (term_id Standardizasyonu)',
                'description' => 'classes, class_schedules, exams, expenses, assignments, attendance_sessions ve bursluluk_applications tablolarına nullable term_id + index ekler; mevcut kayıtları tarih aralığı / akademik yıl eşleşmesiyle döneme bağlar. Tekrar çalıştırılabilir, dolu term_id değerlerini ezmez.',
                'applied'     => $termIsoApplied,
                'detail'      => $termIsoDetail,
            ],
            [
                'key'         => 'bursluluk_students_term',
                'title'       => 'Bursluluk Sonuç/Görüşme Kayıtları için Dönem Filtresi',
                'description' => 'Bursluluk veritabanındaki students tablosuna nullable term_id + index ekler ve öğrencileri ilk görüşme tarihini kapsayan döneme bağlar. Görüşmesi olmayan kayıtlar dönemsiz kalır; Bursluluk Özet sayfasından bir döneme atanır. Tekrar çalıştırılabilir, dolu term_id değerlerini ezmez.',
                'applied'     => $bursStuApplied,
                'detail'      => $bursStuDetail,
            ],
            [
                'key'         => 'bursluluk_internal',
                'title'       => 'Bursluluk Kurum İçi Öğrenci Atama (is_internal + şube)',
                'description' => 'bursluluk_applications tablosuna is_internal (kurum öğrencisi) ve sube sütunlarını ekler. «Kurum İçi Öğrenci Ekle/Düzenle» sayfası ve kurum öğrencisinin halka açık ekranda seans seçememesi bu migrasyona bağlıdır. Tekrar çalıştırılabilir; mevcut başvurulara dokunmaz.',
                'applied'     => $bursIntApplied,
                'detail'      => $bursIntDetail,
            ],
            [
                'key'         => 'auth_hardening',
                'title'       => 'Oturum & Rol Güvenliği (base_role, session_version, auth_sessions)',
                'description' => 'roles.base_role (özel rollerin rol ailesi), users.session_version (şifre/rol/durum değişince açık oturumları düşürür) ve auth_sessions (gerçek aktif oturum listesi + iptal) yapılarını ekler. Mevcut özel rollerin base_role değeri portal tipine göre doldurulur. Tekrar çalıştırılabilir.',
                'applied'     => $authHardApplied,
                'detail'      => $authHardDetail,
            ],
            [
                'key'         => 'merge_ortak_kurucu',
                'title'       => 'Ortak / Yatırımcı → Kurucu Rol Birleştirme',
                'description' => '«ortak» rolü kaldırılır, tek rol «kurucu» kalır: ortak rolünün yetkileri kurucuya birleştirilir, ortak kullanıcıları kurucu rolüne taşınır, ortak rolü silinir. Tekrar çalıştırılabilir.',
                'applied'     => $mergeApplied,
                'detail'      => $mergeDetail,
            ],
            [
                'key'         => 'clear_user_exceptions',
                'title'       => 'Kullanıcıya Özel Yetki İstisnalarını Temizle (yalnızca rol yetkileri geçerli)',
                'description' => 'user_permissions tablosundaki tüm kullanıcıya özel «Engel» ve «Ekstra» kayıtlarını siler. Böylece her kullanıcı yalnızca rolündeki (Roller & Yetkiler) yetkileri kullanır; eski kişiye özel engeller rolü ezmez. Silinen kayıtlar denetim günlüğüne yazılır. Süper Admin\'i etkilemez. Tekrar çalıştırılabilir.',
                'applied'     => $exApplied,
                'detail'      => $exDetail,
            ],
            [
                'key'         => 'security_login_pin',
                'title'       => 'Giriş Bot Koruması & Masaüstü PIN Kilidi (v20)',
                'description' => 'login_attempts tablosunu (hatalı giriş sayacı: IP ve kullanıcı adı, 15 dk pencere) ve users.pin_hash / users.pin_set_at kolonlarını ekler. Çalıştırıldıktan sonra masaüstünde personel ilk girişte PIN belirler; panel 5 dk boşta kalınca kilitlenir, finans ekranları PIN ister. Öğrenci/veli ve telefon/tablet etkilenmez. Tekrar çalıştırılabilir.',
                'applied'     => $secPinApplied,
                'detail'      => $secPinDetail,
            ],
            [
                'key'         => 'teacher_bulk',
                'title'       => 'Toplu Öğretmen & Şifre Paylaş (v23)',
                'description' => 'teacher_branches tablosunu (öğretmen ↔ Dersler tanımındaki branş, birden çok branş) ve users.temp_password_expires_at kolonunu (paylaşılan geçici şifre 24 saat geçerli) ekler. Öğretmenler ekranında Excel / tablo ile toplu ekleme bu migrasyona bağlıdır. Mevcut kullanıcılara dokunmaz. Tekrar çalıştırılabilir.',
                'applied'     => $tbApplied,
                'detail'      => $tbDetail,
            ],
            [
                'key'         => 'performance_indexes',
                'title'       => 'Performans Index\'leri — 1000 öğrenci (v24)',
                'description' => 'Öğrenci, veli, şube, finans, yoklama, ödev, sınav, etüt, bildirim ve log tablolarına sık kullanılan aramalar için index ekler (en çok ' . count(PerfIndexes::CANDIDATES) . '). Her index önce kontrol edilir: aynı kolonlarla başlayan index zaten varsa eklenmez, tablo/kolon bu veritabanında yoksa atlanır. Veriye dokunmaz, yalnızca okumayı hızlandırır; sonuçta eklenen/var olan/atlanan index\'ler listelenir. Tekrar çalıştırılabilir.',
                'applied'     => $perfApplied,
                'detail'      => $perfDetail,
            ],
            $this->financeV2Card($db),
            $this->uppercaseDataCard($db),
            $this->webPushCard($db),
            $this->phoneFormatCard($db),
            $this->studentHistoryCard($db),
            $this->schoolListCard($db),
            $this->dersProgramiCard($db),
            $this->studentDefinitionsCard($db),
            $this->securityV65Card($db),
            $this->dbBackupCard($db),
            $this->studentContractCard($db),
            $this->attendanceRemindersCard($db),
            $this->cashLedgerCard($db),
            $this->etutTalepCard($db),
            $this->onKayitCard($db),
            $this->trashBinCard($db),
            $this->onburoCard($db),
            $this->smsBatchesCard($db),
            $this->studentAdminNotesCard($db),
            $this->burslulukCheckinCard($db),
            $this->classSchoolGradeCard($db),
        ];
    }

    /** Alınmayan yoklama hatırlatmaları kartı (v75, core/AttendanceReminders.php). */
    private function attendanceRemindersCard(PDO $db): array
    {
        $missing = array_keys(array_filter(AttendanceReminders::inspect($db), static fn($v) => !$v));
        return [
            'key'         => 'attendance_reminders',
            'title'       => 'Yoklama Hatırlatmaları (v75)',
            'description' => 'attendance_reminder_log ve attendance_warnings tablolarını kurar. Ardından yoklama alınmayan ders için öğretmene 4 hatırlatma, sonra yönetici ve muhasebeye bildirim gider (ders öncesi bildirimin dakikalık cron satırıyla çalışır; Sistem Ayarları › Yoklama\'dan kapatılabilir). Mevcut veriye dokunmaz; tekrar çalıştırılabilir.',
            'applied'     => !$missing,
            'detail'      => $missing ? 'Eksik: ' . implode(', ', $missing) . '.' : 'Hazır — tablolar mevcut.',
        ];
    }

    /** Oturum jetonu özeti + yks_content kartı (v65, core/SecurityV65.php). */
    /** Veritabanı yedekleme kartı (v67, core/DbBackup.php). */
    private function dbBackupCard(PDO $db): array
    {
        $in = DbBackup::inspect($db);
        $missing = array_keys(array_filter($in, static fn($v) => !$v));
        $ready = !$missing;
        return [
            'key'         => 'db_backup',
            'title'       => 'Otomatik Veritabanı Yedeği & İndirme Penceresi (v67)',
            'description' => 'db_backups, db_backup_events ve db_backup_meta tablolarını kurar, web\'e kapalı storage/backups klasörünü hazırlar. Ardından her gün 17:00\'den sonra ana ve bursluluk veritabanının şifreli yedeği alınır, son 15 gün saklanır, idarecilerin masaüstündeki ilk girişinde «Yedeği indir» penceresi çıkar. Mevcut veriye dokunmaz; tekrar çalıştırılabilir.',
            'applied'     => $ready,
            'detail'      => $ready ? 'Hazır — yedek tabloları mevcut. Yedek şifresini ve cron satırını Süper Admin › Yedek ekranından ayarlayın.' : 'Eksik: ' . implode(', ', $missing) . '.',
        ];
    }

    private function securityV65Card(PDO $db): array
    {
        $in = SecurityV65::inspect($db);
        $missing = [];
        if ($in['legacy_tokens'] > 0) {
            $missing[] = $in['legacy_tokens'] . ' «Beni hatırla» kaydı düz metin';
        }
        if (!$in['yks_table']) {
            $missing[] = 'yks_content tablosu yok';
        }
        return [
            'key'         => 'security_v65',
            'title'       => 'Oturum Jetonu Özeti & Kurulum Tabloları (v65)',
            'description' => '«Beni hatırla» kayıtlarını (user_sessions.session_token) düz metinden SHA-256 özetine çevirir (kullanıcılar oturumda kalır, süresi dolmuş kayıtlar silinir) ve Web Sitesi › YKS Hazırlık içerik tablosunu (yks_content) kurar. Eskiden bu tablo ve web sitesi/mesaj yetkileri sayfa açılışında yazılıyordu. Tekrar çalıştırılabilir.',
            'applied'     => $in['ready'],
            'detail'      => $in['ready'] ? 'Hazır — tüm «Beni hatırla» kayıtları özet olarak saklanıyor; yks_content mevcut.' : 'Eksik: ' . implode(', ', $missing) . '.',
        ];
    }

    /** Öğrenci tanımları ve profil ek alanları kartı (v56, core/StudentDefinitions.php). */
    private function studentDefinitionsCard(PDO $db): array
    {
        $in = StudentDefinitions::inspect($db);
        $missing = [];
        if (!$in['table']) {
            $missing[] = 'student_definitions tablosu';
        }
        foreach ($in['missing_profile'] as $col) {
            $missing[] = 'student_profiles.' . $col;
        }
        if (!$in['guardian_col']) {
            $missing[] = 'student_guardian_links.' . StudentDefinitions::GUARDIAN_COL;
        }
        $detail = $in['ready']
            ? "Hazır — student_definitions tablosu ({$in['count']} tanım) ve profil/veli kolonları mevcut."
            : 'Eksik: ' . implode(', ', $missing) . '.';
        return [
            'key'         => 'student_definitions',
            'title'       => 'Öğrenci Tanımları & Profil Ek Alanları (v56)',
            'description' => 'student_definitions tablosunu (Referans, Kurs Tipi, Alan Bölüm Dal), student_profiles ek kolonlarını (reference_source, course_type, advisor_teacher_id, department_field) ve student_guardian_links.no_payment_reminder (Veli ödeme ikazı gönderilmesin) kolonunu idempotent oluşturur. Mevcut verilere dokunmaz; tekrar çalıştırılabilir.',
            'applied'     => $in['ready'],
            'detail'      => $detail,
        ];
    }

    /** Ders Programı modülü kartı (v46, core/DersProgrami.php): tablolar, ders kolonları, yetkiler. */
    private function dersProgramiCard(PDO $db): array
    {
        $in      = DersProgrami::inspect($db);
        $applied = DersProgrami::isApplied($in);
        $missing = [];
        foreach ($in['tables'] as $t => $ok) {
            if (!$ok) $missing[] = $t;
        }
        foreach ($in['columns'] as $c => $ok) {
            if (!$ok) $missing[] = 'courses.' . $c;
        }
        foreach ($in['perms'] as $a => $ok) {
            if (!$ok) $missing[] = 'dp_' . $a . ' yetkisi';
        }
        $yayinMissing = [];
        foreach ($in['yayin'] ?? [] as $y => $ok) {
            if (!$ok) $yayinMissing[] = $y;
        }
        if ($applied) {
            $detail = 'Ders Programı modülü hazır (yayınlama ve ders öncesi bildirim dahil).';
        } elseif (!$missing) {
            $detail = 'Yayınlama parçaları eksik: ' . implode(', ', $yayinMissing) . '. Kart çalışana kadar «Kaydet ve yayınla», Yedekleme ve ders öncesi bildirim kapalıdır; programın düzenlenmesi çalışır.';
        } else {
            $detail = 'Eksik: ' . implode(', ', array_merge($missing, $yayinMissing)) . '. Kart çalışana kadar Ders Programı menüsü kurulum notunu gösterir.';
        }
        return [
            'key'         => 'ders_programi',
            'title'       => 'Ders Programı Modülü — Tanımlar, Yayınlama ve Ders Öncesi Bildirim',
            'description' => 'Ders Programı modülünün tablolarını oluşturur (' . count(DersProgrami::TABLES) . ' tablo: dönem başına program, gün/saat tanımları, programdaki ders/şube/öğretmen seçimi ve sırası, şubelerin günlük ders saatleri, geri al / yinele işlem geçmişi ve sonraki aşamalar için boş ders/yerleşim tabloları). Dersler tablosuna «Yerleşme Biçimi» ve «Grubu» kolonlarını ekler. dp_read (Gör), dp_update (Düzenle), dp_publish (Yayınla) yetkilerini ekler; yalnız ilk oluşturulduğunda yönetici rolüne verilir (sonra Roller ekranından değiştirilir). 5. aşama: sürümlere durum (yedek / bekliyor / yayında / eski / iptal) kolonlarını, programa «ders öncesi bildirim» ayarını, haftalık program (class_schedules) tablosuna hangi programdan yayınlandığını gösteren dp_table_id kolonunu ve hatırlatma günlüğü (dp_reminder_log) ile dp_meta tablolarını ekler. Mevcut haftalık program kayıtlarına, derslere, şubelere ve öğretmenlere dokunmaz, veri silmez. Tekrar çalıştırılabilir.',
            'applied'     => $applied,
            'detail'      => $detail,
        ];
    }

    /** Okul listesi kartı (v44, core/SchoolList.php): «Okul Adı» önerileri + Manavgat okulları. */
    private function schoolListCard(PDO $db): array
    {
        $in      = SchoolList::inspect($db);
        $applied = SchoolList::isApplied($in);
        if (!$in['table']) {
            $detail = 'schools tablosu yok; «Okul Adı» kutularında öneri listesi görünmez, okul adı serbest yazılır.';
        } elseif (!$applied) {
            $detail = "Manavgat okullarından {$in['seeded']} / {$in['total']} ekli; kartı yeniden çalıştırın.";
        } else {
            $detail = "Okul listesi hazır; Manavgat'tan {$in['total']} okul ekli.";
        }
        return [
            'key'         => 'school_list',
            'title'       => 'Okul Listesi — Antalya / Manavgat Okulları (v44)',
            'description' => 'schools tablosunu oluşturur ve MEB okul listesindeki Antalya / Manavgat okullarını (' . count(SchoolList::SEED) . ' okul/kurum) ekler. Öğrenci ekle/düzenle ve bursluluk kurum öğrencisi ekranlarındaki «Okul Adı» kutusu yazdıkça bu listeden öneri gösterir; listede olmayan okul «Ekle» ile eklenir, okul adı yine serbest yazılabilir. Halka açık bursluluk başvurusu ve kayıt formunda yalnız öneri gösterilir (ekleme yok). Öğrenci kayıtlarındaki mevcut okul adlarına dokunmaz, eşleştirme yapmaz. Tekrar çalıştırılabilir (var olan okullar yeniden eklenmez).',
            'applied'     => $applied,
            'detail'      => $detail,
        ];
    }

    /** Öğrenci Kayıt Sözleşmesi kartı (v68, core/StudentContract.php): Anne Adı / Baba Adı kolonları. */
    private function studentContractCard(PDO $db): array
    {
        $in = StudentContract::inspect($db);
        return [
            'key'         => 'student_contract',
            'title'       => 'Öğrenci Kayıt Sözleşmesi — Anne/Baba Adı & Kaynak Bedeli (v68–v69)',
            'description' => 'student_profiles tablosuna anne_adi ve baba_adi, contracts tablosuna kaynak_bedeli kolonlarını ekler. Öğrenci «Yeni ekle» ve «Düzenle» formlarında Anne Adı / Baba Adı alanları görünür (boşsa sözleşmede yakınlığı Anne/Baba olan velinin adı yazılır); öğrenci kartı › Sözleşme sekmesinde Kaynak Bedeli kaydedilir (Ücret = Kaynak + Kurs; Ücret ve taksit planı değişmez). Kart çalışana kadar bu alanlar görünmez/kaydedilmez. Veriye dokunmaz; tekrar çalıştırılabilir (v68\'de çalıştırıldıysa v69 için yeniden çalıştırın).',
            'applied'     => $in['ready'],
            'detail'      => $in['ready'] ? 'Anne Adı / Baba Adı ve Kaynak Bedeli kolonları hazır.' : 'Eksik: ' . implode(', ', $in['missing']) . '.',
        ];
    }

    /** Kasa Defteri kartı (core/CashLedger.php): müdüre devir, kör sayım, aylık döküm, MÜDÜR KASASI. */
    private function cashLedgerCard(PDO $db): array
    {
        $missing = CashLedger::missing($db);
        $ready   = $missing === [] && FinanceCash::ready($db);
        return [
            'key'         => 'cash_ledger',
            'title'       => 'Kasa Defteri — Müdüre Devir & Aylık Döküm',
            'description' => 'cash_handovers, cash_month_reports, cash_ledger_settings tablolarını, cash_accounts.role_key kolonunu ve MÜDÜR KASASI hesabını ekler. Çalıştırıldığında muhasebe için günlük defter görünümü, müdür teslim alma/bozukluk akışı, kör sayım ayarı ve kuruculara aylık döküm etkinleşir. Kart çalışana kadar kasa bugünkü gibi çalışır; veriye dokunmaz.',
            'applied'     => $ready,
            'detail'      => $ready ? 'Kasa defteri tabloları ve MÜDÜR KASASI hazır.' : 'Eksik: ' . implode(', ', $missing ?: ['Finans v2 kasa tabloları']) . '.',
        ];
    }

    /** Çöp kutusu: silinenler 30 gün (core/TrashBin.php). */
    private function trashBinCard(PDO $db): array
    {
        $ready = TrashBin::ready($db);
        return [
            'key'         => 'trash_bin',
            'title'       => 'Çöp Kutusu — Silinenler 30 Gün',
            'description' => 'trash_items tablosunu ekler. Kart çalışınca sistemde silinen kayıtlar (duyuru, ödev, şube, ders programı satırı, ders, dönem, rol, gider, maaş, tanımlar, web sitesi içeriği…) önce bu tabloya kopyalanır, sonra silinir; kullanıcılar için silinmiş görünür, yalnız Süper Admin Çöp Kutusu\'nda başlık başlık görür, geri alır ya da kalıcı siler. 30 gün dolan kayıt kendiliğinden kalıcı silinir. Veriye dokunmaz, tekrar çalıştırılabilir. Kart çalışana kadar silme eski davranışla (doğrudan) yapılır.',
            'applied'     => $ready,
            'detail'      => $ready ? 'trash_items tablosu hazır.' : 'trash_items tablosu yok.',
        ];
    }

    /** Bursluluk karekod giriş kaydı kolonları kartı (core/BurslulukCheckin.php). */
    private function burslulukCheckinCard(PDO $db): array
    {
        $status = BurslulukCheckin::inspect($db);
        return [
            'key'         => 'bursluluk_checkin',
            'title'       => 'Bursluluk Karekod Giriş Kaydı',
            'description' => 'bursluluk_applications tablosuna checked_in_at, checked_in_by, checkin_method kolonlarını ve idx_ba_checkin indeksini ekler. Kart çalışana kadar karekod giriş ekranı mevcut status kolonuyla çalışmaya devam eder. Tekrar çalıştırılabilir; mevcut verilere dokunmaz.',
            'applied'     => BurslulukCheckin::isApplied($status),
            'detail'      => BurslulukCheckin::describe($status),
        ];
    }

    /** Ön Kayıt modülü kartı (core/OnKayit.php). */
    private function onKayitCard(PDO $db): array
    {
        $missing = OnKayit::missing($db);
        return [
            'key'         => 'on_kayit',
            'title'       => 'Ön Kayıt — Kayıt Görüşmeleri & Tek Kullanımlık Form Linki',
            'description' => 'Ön kayıt, görüşme notu ve form linki tablolarını (pre_registrations, pre_registration_notes, pre_registration_links) ve «Ön Kayıt» yetkilerini ekler. Yetkiler ilk kurulumda yönetici ve Önbüro rollerine verilir (silme yalnız yöneticide); öteki rollere Roller & Yetkiler ekranından açılır. Kayıt görüşmesi yapılan öğrenciler listelenir, süreli ve bir kez kullanılabilen form linki WhatsApp\'tan gönderilir, gelen formlar kontrol edilip tek tıkla resmi kayda çevrilir. Mevcut veriye dokunmaz, tekrar çalıştırılabilir. Kart çalışana kadar Ön Kayıt sayfası kurulum notu gösterir.',
            'applied'     => $missing === [],
            'detail'      => $missing === [] ? 'Ön kayıt tabloları ve yetkileri hazır.' : 'Eksik: ' . implode(', ', $missing) . '.',
        ];
    }

    /** Önbüro rolü, çok hedefli duyuru ve hazır SMS şablonları kartı (v95, core/OnburoSetup.php). */
    private function onburoCard(PDO $db): array
    {
        $missing = OnburoSetup::missing($db);
        return [
            'key'         => 'onburo',
            'title'       => 'Önbüro Rolü, Duyuru Hedefleri & Hazır SMS Şablonları (v95)',
            'description' => '«Muhasebe» rolünün adını «Önbüro» yapar ve bu role günlük işlerin yetkilerini verir. Silme ve tahsilat iptali yetkilerini Önbüro\'dan kaldırır, müdüre (Yönetici) verir. Maaş, ayarlar, kasa devri / kapanmış günü açma, gizli rehberlik notu ve bursluluk Excel yükleme yetkilerine dokunmaz (Roller & Yetkiler\'den siz açarsınız). Duyuruda birden çok rol ve sınıf seçilmesini sağlar, hazır SMS şablonlarını ekler. Kayıt silmez; rol ve yetki adımı bir kez uygulanır.',
            'applied'     => $missing === [],
            'detail'      => $missing ? 'Eksik: ' . implode(', ', $missing) . '.' : 'Hazır.',
        ];
    }

    /** SMS / WhatsApp gönderim geçmişi kartı (v97, core/SmsBatches.php). */
    private function smsBatchesCard(PDO $db): array
    {
        $missing = SmsBatches::missing($db);
        return [
            'key'         => 'sms_batches',
            'title'       => 'SMS / WhatsApp Gönderim Geçmişi (v97)',
            'description' => 'Her toplu gönderimi tek satır olarak tutar (kim, ne zaman, kaç kişiye, sonuç), alıcı listesini gösterir ve «Başarısızlara tekrar gönder» düğmesini açar. Mesajları öğrenci kartına bağlar. Kayıt silmez; bugüne kadar gönderilen mesajlar «Tüm mesajlar» listesinde kalır.',
            'applied'     => $missing === [],
            'detail'      => $missing ? 'Eksik: ' . implode(', ', $missing) . '.' : 'Hazır.',
        ];
    }

    /** Öğrenci kartı idareci notları kartı (v98, core/StudentNotes.php). */
    private function studentAdminNotesCard(PDO $db): array
    {
        $ready = StudentNotes::ready($db);
        return [
            'key'         => 'student_admin_notes',
            'title'       => 'Öğrenci Kartı — İdareci Notları (v98)',
            'description' => 'student_admin_notes tablosunu kurar. Öğrenci kartındaki «Genel Bilgiler» sekmesinde Kişisel Bilgiler kartının altında doğrudan eklenebilen, düzenlenebilen ve silinebilen çoklu idareci notları açılır. Yalnız Süper Admin, Müdür (Yönetici), Kurucu ve Önbüro rolleri görebilir; Rehberlik ve Öğretmen görmez. Silinen notlar Çöp Kutusu\'nda 30 gün saklanır. Mevcut verilere dokunmaz; tekrar çalıştırılabilir.',
            'applied'     => $ready,
            'detail'      => $ready ? 'student_admin_notes tablosu hazır.' : 'student_admin_notes tablosu yok.',
        ];
    }

    /** Şube ayarları sınıf seviyesi kolonu kartı (core/ClassGrade.php). */
    private function classSchoolGradeCard(PDO $db): array
    {
        $ready = ClassGrade::ready($db);
        return [
            'key'         => 'class_school_grade',
            'title'       => 'Şube Ayarları — Sınıf Seviyesi',
            'description' => 'classes tablosuna school_grade kolonunu ekler. Şube ayarlarında seçilen sınıf seviyesine göre öğrenci ekleme penceresi filtrelenir ve yalnızca o sınıftaki öğrencilerin eklenmesine/aktarılmasına izin verilir. Mevcut verilere dokunmaz; tekrar çalıştırılabilir.',
            'applied'     => $ready,
            'detail'      => $ready ? 'classes.school_grade kolonu hazır.' : 'classes.school_grade kolonu yok.',
        ];
    }

    /** Birebir / Etüt 20 dakikalık talep sistemi kartı (core/EtutTalep.php). */
    private function etutTalepCard(PDO $db): array
    {
        $missing = EtutTalep::missing($db);
        $ready   = $missing === [];
        return [
            'key'         => 'etut_talep',
            'title'       => 'Birebir / Etüt — 20 Dakikalık Talep & Randevu Sistemi',
            'description' => 'etut_requests ve etut_settings tablolarını ve «Birebir / Etüt — Ayarlar» (etut_settings) yetkisini ekler. Ders programındaki açık saatlere göre 20 dakikalık öğrenci talebi, öğretmen onayı/doğrudan randevu, etüt öncesi hatırlatma cron\'u (scripts/etut_reminders_cron.php) ve gelmeyen öğrenci için tek tıkla veliye SMS akışı etkinleşir. Eski etut_slots/etut_bookings kayıtları silinmez, geçmişte salt okunur görünür. Kart çalışana kadar mevcut slot ekranı çalışmaya devam eder.',
            'applied'     => $ready,
            'detail'      => $ready ? 'etut_requests, etut_settings tabloları ve yetkisi hazır.' : 'Eksik: ' . implode(', ', $missing) . '.',
        ];
    }

    /** Öğrenci işlem geçmişi + muhasebe öğrenci düzenleme kartı (v37, core/StudentHistory.php). */
    private function studentHistoryCard(PDO $db): array
    {
        $in      = StudentHistory::inspect($db);
        $applied = StudentHistory::isApplied($in);
        $missing = [];
        if (!$in['perm'])              $missing[] = '«İşlem geçmişini gör» yetkisi yok';
        if (!$in['index'])             $missing[] = 'audit_logs hız index\'i yok';
        if ($in['muhasebe'] === false) $missing[] = 'muhasebe rolü öğrenci düzenleyemiyor';
        return [
            'key'         => 'student_history',
            'title'       => 'Öğrenci İşlem Geçmişi & Önbüro Öğrenci Düzenleme (v37)',
            'description' => 'Önbüro rolüne «Öğrenci Yönetimi — Güncelle» yetkisini verir (öğrenciyi düzenler, Kaydı kapat düğmesini görür). «Öğrenci — İşlem Geçmişini Gör» yetkisini ekler; ilk eklenişte yönetici ve kurucu rollerine verilir (Süper Admin her zaman görür; muhasebeye Roller & Yetkiler\'den verilebilir). Denetim günlüğüne (audit_logs) öğrenci kartındaki geçmişi hızlı açan index ekler. Veriye dokunmaz, tekrar çalıştırılabilir. Kart çalışana kadar düzenleme kayıtları yine yazılır ve geçmişi yönetici/kurucu görür; muhasebe düzenleyemez.',
            'applied'     => $applied,
            'detail'      => $applied ? 'Önbüro öğrenci düzenleyebiliyor; işlem geçmişi yetkisi ve index hazır.' : implode('; ', $missing) . '.',
        ];
    }

    /** Anlık bildirim (Web Push) abonelik tablosu kartı (v32, core/WebPush.php). */
    private function webPushCard(PDO $db): array
    {
        $applied = WebPush::tableReady($db);
        return [
            'key'         => 'web_push',
            'title'       => 'Anlık Bildirim (Web Push) Cihaz Tablosu (v32)',
            'description' => 'push_subscriptions tablosunu oluşturur: kullanıcıların «bu cihazda bildirimlere izin ver» dediği tarayıcılar burada tutulur. Tablo varsa yalnız eksik kolonları ekler, veriye dokunmaz. Sonra Sistem Ayarları › Anlık Bildirim\'den anahtar üretip bildirimleri açın. Tekrar çalıştırılabilir.',
            'applied'     => $applied,
            'detail'      => $applied ? 'Cihaz abonelik tablosu hazır.' : 'push_subscriptions tablosu yok; anlık bildirimler çalışmaz.',
        ];
    }

    /** Bursluluk veritabanı bağlantısı (yoksa null). */
    private function uppercaseBursDb(): ?PDO
    {
        try {
            return class_exists('BurslulukDatabase') ? BurslulukDatabase::getInstance()->getConnection() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Türkçe BÜYÜK HARF dönüşümü kartı (core/TrUpper.php — DB_TARGETS + BURS_TARGETS). */
    private function uppercaseDataCard(PDO $db): array
    {
        $applied = false;
        try {
            $main = TrUpper::inspect($db, TrUpper::DB_TARGETS);
            $burs = ['pending' => 0, 'tables' => []];
            $bursDb = $this->uppercaseBursDb();
            if ($bursDb) {
                $burs = TrUpper::inspect($bursDb, TrUpper::BURS_TARGETS);
            }
            $total   = $main['pending'] + $burs['pending'];
            $applied = $total === 0;
            if ($applied) {
                $detail = 'Tüm uygun metin alanları büyük harf. Dönüştürülecek kayıt yok.';
            } else {
                $parts = [];
                foreach ($main['tables'] as $t => $n) {
                    $parts[] = "{$t}: {$n}";
                }
                foreach ($burs['tables'] as $t => $n) {
                    $parts[] = "bursluluk.{$t}: {$n}";
                }
                $detail = "{$total} kayıt dönüştürülecek (" . implode(', ', $parts) . ').';
                if ($main['pending'] > 0 && TrUpper::recentBackupAt($db, 'main') === null) {
                    $detail .= ' Önce Yedek ekranından ana veritabanı yedeğini indirin.';
                }
                if ($burs['pending'] > 0 && TrUpper::recentBackupAt($db, 'bursluluk') === null) {
                    $detail .= ' Önce Yedek ekranından bursluluk veritabanı yedeğini indirin.';
                }
            }
        } catch (\Throwable $e) {
            $detail = 'Durum okunamadı: ' . $e->getMessage();
        }
        return [
            'key'         => 'uppercase_data',
            'title'       => 'Mevcut Verileri Türkçe BÜYÜK HARFE Çevir (v27)',
            'description' => 'Kayıtlı ad, soyad, okul, adres, şube/sınıf adı, ders adı, not, açıklama gibi serbest metin alanlarını Türkçe kurala göre (i→İ, ı→I) büyük harfe çevirir; fazla boşlukları temizler. Kullanıcı adı, şifre, PIN, e-posta, telefon, TC, seans/sınıf gibi seçim değerleri, duyuru, mesaj, SMS ve web sitesi metinleri değişmez. Çalıştırmadan önce Yedek ekranından ana veritabanı (bursluluk kaydı da dönüşecekse bursluluk veritabanı) yedeğini indirin; son 24 saatte indirilmiş yedek yoksa çalışmaz. Geri alınamaz, yalnızca yedekten dönülebilir. Tekrar çalıştırılabilir.',
            'applied'     => $applied,
            'detail'      => $detail,
        ];
    }

    /** uppercase_data kartı: yedek koşulu sağlanmışsa ana + bursluluk verisini büyük harfe çevirir. */
    private function applyUppercaseDataMigration(PDO $db): string
    {
        $bursDb   = $this->uppercaseBursDb();
        $mainPend = TrUpper::inspect($db, TrUpper::DB_TARGETS)['pending'];
        $bursPend = $bursDb ? TrUpper::inspect($bursDb, TrUpper::BURS_TARGETS)['pending'] : 0;

        if ($mainPend === 0 && $bursPend === 0) {
            return 'Dönüştürülecek kayıt yok.';
        }
        if ($mainPend > 0 && TrUpper::recentBackupAt($db, 'main') === null) {
            throw new \RuntimeException('Önce Yedek ekranından ana veritabanı yedeğini indirin (son 24 saat içinde).');
        }
        if ($bursPend > 0 && TrUpper::recentBackupAt($db, 'bursluluk') === null) {
            throw new \RuntimeException('Önce Yedek ekranından bursluluk veritabanı yedeğini indirin (son 24 saat içinde).');
        }

        $main = TrUpper::convert($db, TrUpper::DB_TARGETS);
        $burs = $bursDb ? TrUpper::convert($bursDb, TrUpper::BURS_TARGETS) : ['updated' => 0, 'conflicts' => 0, 'tables' => []];

        $msg = ($main['updated'] + $burs['updated']) . ' kayıt büyük harfe çevrildi';
        $conf = $main['conflicts'] + $burs['conflicts'];
        if ($conf > 0) {
            $msg .= ", {$conf} kayıt çevrilemedi (benzersizlik çakışması)";
        }
        return $msg . '.';
    }

    /** Telefonları «5XXXXXXXXX» biçimine çevirme kartı (core/Phone.php, v36). */
    private function phoneFormatCard(PDO $db): array
    {
        $applied = false;
        try {
            $bursDb  = $this->uppercaseBursDb();
            $main    = Phone::pendingCount($db, Phone::DB_TARGETS);
            $burs    = $bursDb ? Phone::pendingCount($bursDb, Phone::BURS_TARGETS) : 0;
            $users   = 0;
            try {
                $users = (int) $db->query("SELECT COUNT(*) FROM users WHERE username REGEXP '^05[0-9]{9}$'")->fetchColumn();
            } catch (\Throwable $e) {
                $users = 0;
            }
            $total   = $main + $burs + $users;
            $applied = $total === 0;
            if ($applied) {
                $detail = 'Tüm cep telefonları 5XXXXXXXXX biçiminde. Çevrilecek kayıt yok.';
            } else {
                $detail = "{$total} kayıt çevrilecek (telefon: {$main}, bursluluk telefonu: {$burs}, telefon biçimli kullanıcı adı: {$users}).";
                if (($main + $users) > 0 && TrUpper::recentBackupAt($db, 'main') === null) {
                    $detail .= ' Önce Yedek ekranından ana veritabanı yedeğini indirin.';
                }
                if ($burs > 0 && TrUpper::recentBackupAt($db, 'bursluluk') === null) {
                    $detail .= ' Önce Yedek ekranından bursluluk veritabanı yedeğini indirin.';
                }
            }
        } catch (\Throwable $e) {
            $detail = 'Durum okunamadı: ' . $e->getMessage();
        }
        return [
            'key'         => 'phone_format',
            'title'       => 'Telefonları 5xx xxx xx xx Biçimine Çevir (v36)',
            'description' => 'Kayıtlı cep telefonlarını baştaki 0 (ya da +90) olmadan 10 rakam olarak saklar: kullanıcı/öğrenci/veli/personel telefonları, bursluluk başvuru ve sonuç kayıtlarındaki öğrenci ve veli telefonları. Kullanıcı adı telefon olan hesaplarda (öğretmenler) kullanıcı adı da 0 olmadan yazılır; aynı adı kullanan başka hesap varsa o hesaba dokunulmaz. Girişte numara hâlâ 0 ile de yazılabilir. Cep numarası olarak okunamayan değerler (sabit hat, eksik numara) değişmez. Çalıştırmadan önce Yedek ekranından ana veritabanı (bursluluk kaydı da çevrilecekse bursluluk veritabanı) yedeğini indirin; son 24 saatte indirilmiş yedek yoksa çalışmaz. Tekrar çalıştırılabilir.',
            'applied'     => $applied,
            'detail'      => $detail,
        ];
    }

    /** phone_format kartı: yedek koşulu sağlanmışsa telefonları 10 rakama çevirir. */
    private function applyPhoneFormatMigration(PDO $db): string
    {
        $bursDb   = $this->uppercaseBursDb();
        $mainPend = Phone::pendingCount($db, Phone::DB_TARGETS);
        try {
            $mainPend += (int) $db->query("SELECT COUNT(*) FROM users WHERE username REGEXP '^05[0-9]{9}$'")->fetchColumn();
        } catch (\Throwable $e) {
            // kolon/REGEXP yoksa yalnız telefonlar
        }
        $bursPend = $bursDb ? Phone::pendingCount($bursDb, Phone::BURS_TARGETS) : 0;

        if ($mainPend === 0 && $bursPend === 0) {
            return 'Çevrilecek kayıt yok.';
        }
        if ($mainPend > 0 && TrUpper::recentBackupAt($db, 'main') === null) {
            throw new \RuntimeException('Önce Yedek ekranından ana veritabanı yedeğini indirin (son 24 saat içinde).');
        }
        if ($bursPend > 0 && TrUpper::recentBackupAt($db, 'bursluluk') === null) {
            throw new \RuntimeException('Önce Yedek ekranından bursluluk veritabanı yedeğini indirin (son 24 saat içinde).');
        }

        $main  = Phone::migrateDb($db, Phone::DB_TARGETS);
        $users = Phone::migrateUsernames($db);
        $burs  = $bursDb ? Phone::migrateDb($bursDb, Phone::BURS_TARGETS) : ['changed' => 0, 'skipped' => 0, 'invalid' => 0, 'notes' => []];

        $msg = ($main['changed'] + $burs['changed']) . ' telefon ve ' . $users['changed'] . ' kullanıcı adı çevrildi';
        if ($users['conflicts'] > 0) {
            $msg .= ", {$users['conflicts']} kullanıcı adı çakışma yüzünden değişmedi";
        }
        $invalid = $main['invalid'] + $burs['invalid'];
        if ($invalid > 0) {
            $msg .= ", {$invalid} değer cep numarası olarak okunamadığı için olduğu gibi kaldı";
        }
        return $msg . '.';
    }

    /** Finans v2 (Aşama 5a) kartı + eski finans kayıtlarını boşaltma bilgisi. */
    private function financeV2Card(PDO $db): array
    {
        try {
            $inspect = FinanceV2::inspect($db);
            $applied = FinanceV2::isApplied($inspect);
            $detail  = FinanceV2::describe($inspect);
        } catch (\Throwable $e) {
            $applied = false;
            $detail  = 'Durum okunamadı: ' . $e->getMessage();
        }
        $card = [
            'key'         => 'finance_v2',
            'title'       => 'Finans v2 — tanımlar, taksit planı ve ödemeler (v25–v26)',
            'description' => 'payment_methods (Nakit, Kart, Havale/EFT sabit + özel yöntemler), cash_accounts (kasa/banka hesapları), contract_price_history (anlaşılan fiyat geçmişi) ve contract_documents (imzalı sözleşme dosyaları) tablolarını; contracts tablosuna anlaşılan fiyat, plan durumu ve e-Arşiv, installments tablosuna peşinat/sabit satır kolonlarını ekler. ' . count(FinanceV2::NEW_PERMS) . ' yeni finans yetkisini (fiyat değiştirme, ödeme silme, iade, kasa kapatma/açma, finans ayarları) ekleyip önerilen rollere verir. v26 ile ödeme bölümünü kurar: payment_allocations (bir ödemenin birden çok satıra dağıtımı), refunds (geri ödemeler), cash_movements (kasa/banka hareketleri), finance_share_logs (makbuz paylaşım kaydı); payments tablosuna öğrenci, plan, yöntem, hesap, iptal kolonlarını ekler, installment_id kolonunu boş bırakılabilir yapar (yöntem ENUM ise VARCHAR\'a çevirir); contracts tablosuna kayıt kapatma kolonlarını ekler. Hiçbir kaydı silmez. Tekrar çalıştırılabilir.',
            'applied'     => $applied,
            'detail'      => $detail,
        ];
        if ($applied) {
            $card['finance_wipe'] = [
                'counts'    => FinanceV2::wipeCounts($db),
                'labels'    => FinanceV2::WIPE_TABLES,
                'backup_at' => FinanceV2::recentBackupAt($db),
            ];
        }
        return $card;
    }

    /**
     * Eski finans test kayıtlarını boşaltır (finance_v2 kartındaki ayrı, onaylı düğme).
     * Koşullar: Süper Admin, CSRF, son 24 saatte ana veritabanı yedeği indirilmiş, onay kutusu ve «BOŞALT» yazısı.
     */
    public function wipeFinanceRecords(array $params = []): void
    {
        Auth::requireRole('admin');
        CSRF::verifyOrFail();
        $back = '/panel/super-admin/migrasyon/uygulanan#finance_v2';
        $db   = Database::getInstance()->getConnection();

        if (!FinanceV2::ready($db)) {
            $this->flash('error', 'Önce «finance_v2» kartını çalıştırın.');
            $this->redirect('/panel/super-admin/migrasyon');
        }
        if (FinanceV2::recentBackupAt($db) === null) {
            $this->flash('error', 'Boşaltmadan önce Yedek ekranından ana veritabanı yedeğini indirin (son 24 saat içinde).');
            $this->redirect($back);
        }
        $confirmText = mb_strtoupper(trim((string) ($_POST['confirm_text'] ?? '')), 'UTF-8');
        if (empty($_POST['confirm_backup']) || $confirmText !== 'BOŞALT') {
            $this->flash('error', 'Onay kutusunu işaretleyip kutuya BOŞALT yazın.');
            $this->redirect($back);
        }
        $before = FinanceV2::wipeCounts($db);
        try {
            $deleted = FinanceV2::wipe($db);
        } catch (\Throwable $e) {
            error_log('Finance wipe failed: ' . $e->getMessage());
            $this->flash('error', 'Kayıtlar boşaltılamadı, hiçbir şey silinmedi: ' . $e->getMessage());
            $this->redirect($back);
        }
        $this->audit('FINANCE_RECORDS_WIPE', 'super_admin', 'finance', null, ['counts' => $before], ['deleted' => $deleted]);
        $parts = [];
        foreach ($deleted as $t => $n) {
            $parts[] = (FinanceV2::WIPE_TABLES[$t] ?? $t) . ': ' . $n;
        }
        $this->flash('success', 'Eski finans kayıtları boşaltıldı (' . ($parts ? implode(', ', $parts) : 'tablo yok') . ').');
        $this->redirect($back);
    }

    /** Giriş bot koruması + masaüstü PIN kilidi yapıları (idempotent). */
    private function applySecurityLoginPinMigration(PDO $db): string
    {
        $actions = [];

        $db->exec("
            CREATE TABLE IF NOT EXISTS login_attempts (
                id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                ip_address      VARCHAR(64) NOT NULL,
                identifier_hash CHAR(64) NOT NULL,
                attempted_at    DATETIME NOT NULL,
                KEY idx_login_attempts_ip (ip_address, attempted_at),
                KEY idx_login_attempts_identifier (identifier_hash, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'login_attempts tablosu hazır';

        if (!$this->columnExists($db, 'users', 'pin_hash')) {
            $db->exec("ALTER TABLE users ADD COLUMN pin_hash VARCHAR(255) NULL DEFAULT NULL");
            $actions[] = 'users.pin_hash eklendi';
        }
        if (!$this->columnExists($db, 'users', 'pin_set_at')) {
            $db->exec("ALTER TABLE users ADD COLUMN pin_set_at DATETIME NULL DEFAULT NULL");
            $actions[] = 'users.pin_set_at eklendi';
        }

        return implode(', ', $actions) . '.';
    }

    /** Toplu öğretmen branşları + geçici şifre süresi (idempotent). */
    private function applyTeacherBulkMigration(PDO $db): string
    {
        $actions = [];
        $db->exec("
            CREATE TABLE IF NOT EXISTS teacher_branches (
                user_id    INT UNSIGNED NOT NULL,
                course_id  INT UNSIGNED NOT NULL,
                created_at DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (user_id, course_id),
                KEY idx_teacher_branches_course (course_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'teacher_branches tablosu hazır';

        if (!$this->columnExists($db, 'users', 'temp_password_expires_at')) {
            $db->exec("ALTER TABLE users ADD COLUMN temp_password_expires_at DATETIME NULL DEFAULT NULL");
            $actions[] = 'users.temp_password_expires_at eklendi';
        }
        if (class_exists('TeacherAccounts')) {
            TeacherAccounts::resetCache();
        }
        return implode(', ', $actions) . '.';
    }

    private function applyClearUserExceptionsMigration(PDO $db): string
    {
        if (!$this->tableExists($db, 'user_permissions')) {
            return 'user_permissions tablosu yok; yapılacak bir şey yok.';
        }

        $rows = $db->query("SELECT user_id, permission_id, type, expires_at FROM user_permissions ORDER BY user_id, permission_id")->fetchAll();
        if (!$rows) {
            return 'Kullanıcıya özel istisna zaten yok.';
        }

        $perUser = [];
        foreach ($rows as $r) {
            $uid = (int) $r['user_id'];
            $perUser[$uid][$r['type'] === 'deny' ? 'denies' : 'grants'][] = (int) $r['permission_id'];
        }

        $db->beginTransaction();
        try {
            $deleted = $db->exec("DELETE FROM user_permissions");
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        // Silinenleri kullanıcı bazında denetim günlüğüne yaz (geri dönüş için kayıt)
        foreach ($perUser as $uid => $set) {
            $this->audit('USER_PERMISSIONS_CLEARED', 'users', 'user', $uid, [
                'grants' => $set['grants'] ?? [],
                'denies' => $set['denies'] ?? [],
            ], null);
        }

        Auth::flushPermissionCache();

        return (int) $deleted . ' istisna kaydı silindi (' . count($perUser) . ' kullanıcı); artık yalnızca rol yetkileri geçerli.';
    }

    private function countPendingMigrations(PDO $db): int
    {
        $cards = $this->inspectMigrations($db);
        return count(array_filter($cards, static fn(array $c): bool => empty($c['applied'])));
    }

    private function applyPortalRolesMigration(PDO $db): string
    {
        $actions = [];

        if (!$this->columnExists($db, 'roles', 'portal_type')) {
            $db->exec("ALTER TABLE roles ADD COLUMN portal_type VARCHAR(30) NOT NULL DEFAULT 'idareci'");
            $actions[] = 'portal_type sütunu eklendi';
        }

        $db->exec("
            UPDATE roles SET portal_type = CASE name
                WHEN 'admin'    THEN 'super_admin'
                WHEN 'ogretmen' THEN 'ogretmen'
                WHEN 'ogrenci'  THEN 'ogrenci'
                WHEN 'veli'     THEN 'veli'
                ELSE 'idareci'
            END
            WHERE name IN ('admin','ogretmen','ogrenci','veli','yonetici','muhasebe','kurucu','rehberlik','ortak')
        ");
        $actions[] = 'sistem rolleri güncellendi (özel rollerin portal_type değeri korunur)';

        $existsStmt = $db->prepare("SELECT COUNT(*) FROM roles WHERE name = 'kurucu'");
        $existsStmt->execute();
        if ((int) $existsStmt->fetchColumn() === 0) {
            $cols   = $this->getTableColumns($db, 'roles');
            $values = [
                'name'           => 'kurucu',
                'label'          => 'Kurucu',
                'portal_type'    => 'idareci',
                'dashboard_path' => '/panel/kurucu',
                'color_hex'      => '#7c3aed',
                'sort_order'     => 5,
                'description'    => 'Kurum kurucusu / ortak / yatırımcı',
                'is_system'      => 1,
            ];
            $insertCols = [];
            $insertVals = [];
            foreach ($values as $col => $val) {
                if (in_array($col, $cols, true)) {
                    $insertCols[] = "`{$col}`";
                    $insertVals[] = $val;
                }
            }
            if (!empty($insertCols)) {
                $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
                $sql = 'INSERT IGNORE INTO roles (' . implode(', ', $insertCols) . ") VALUES ({$placeholders})";
                $db->prepare($sql)->execute($insertVals);
                $actions[] = 'kurucu rolü eklendi';
            }
        }

        return implode(', ', $actions) . '.';
    }

    private function applyAuthHardeningMigration(PDO $db): string
    {
        $actions = [];

        if (!$this->columnExists($db, 'roles', 'base_role')) {
            $db->exec("ALTER TABLE roles ADD COLUMN base_role VARCHAR(50) NULL DEFAULT NULL");
            $actions[] = 'roles.base_role eklendi';
        }
        // Özel rollerin (sistem dışı) rol ailesini portal tipine göre doldur; dolu değerlere dokunma
        $hasPortal = $this->columnExists($db, 'roles', 'portal_type');
        $sys = "'admin','yonetici','muhasebe','kurucu','ortak','rehberlik','ogretmen','ogrenci','veli'";
        $db->exec("
            UPDATE roles SET base_role = " . ($hasPortal
                ? "CASE portal_type WHEN 'ogretmen' THEN 'ogretmen' WHEN 'ogrenci' THEN 'ogrenci' WHEN 'veli' THEN 'veli' ELSE 'yonetici' END"
                : "'yonetici'") . "
            WHERE name NOT IN ({$sys}) AND (base_role IS NULL OR base_role = '')
        ");
        $actions[] = 'özel rollerin base_role değeri dolduruldu';

        if (!$this->columnExists($db, 'users', 'session_version')) {
            $db->exec("ALTER TABLE users ADD COLUMN session_version INT NOT NULL DEFAULT 0");
            $actions[] = 'users.session_version eklendi';
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS auth_sessions (
                id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                sid_hash     CHAR(64) NOT NULL,
                user_id      INT UNSIGNED NOT NULL,
                ip_address   VARCHAR(64) NULL,
                user_agent   VARCHAR(500) NULL,
                created_at   DATETIME NOT NULL,
                last_seen_at DATETIME NOT NULL,
                revoked_at   DATETIME NULL,
                UNIQUE KEY uq_auth_sessions_sid (sid_hash),
                KEY idx_auth_sessions_user (user_id),
                KEY idx_auth_sessions_seen (last_seen_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $actions[] = 'auth_sessions tablosu hazır';

        return implode(', ', $actions) . '.';
    }

    /** «ortak» rolünü «kurucu» ile birleştirir (idempotent). */
    private function applyMergeOrtakKurucuMigration(PDO $db): string
    {
        $actions = [];
        $roleCols = $this->getTableColumns($db, 'roles');

        $ids = [];
        foreach ($db->query("SELECT id, name FROM roles WHERE name IN ('ortak','kurucu')")->fetchAll() as $r) {
            $ids[$r['name']] = (int) $r['id'];
        }

        $db->beginTransaction();
        try {
            if (!isset($ids['kurucu']) && isset($ids['ortak'])) {
                // Yalnızca ortak var: aynı kayıt kurucu olarak yeniden adlandırılır (kullanıcı/yetkiler korunur)
                $db->prepare("UPDATE roles SET name = 'kurucu' WHERE id = ?")->execute([$ids['ortak']]);
                $ids['kurucu'] = $ids['ortak'];
                unset($ids['ortak']);
                $actions[] = 'ortak rolü kurucu olarak yeniden adlandırıldı';
            } elseif (!isset($ids['kurucu'])) {
                $values = [
                    'name' => 'kurucu', 'label' => 'Kurucu', 'portal_type' => 'idareci',
                    'dashboard_path' => '/panel/kurucu', 'color_hex' => '#7c3aed', 'sort_order' => 5,
                    'description' => 'Kurum kurucusu / ortak / yatırımcı', 'is_system' => 1,
                ];
                $cols = $vals = [];
                foreach ($values as $c => $v) {
                    if (in_array($c, $roleCols, true)) { $cols[] = "`{$c}`"; $vals[] = $v; }
                }
                $db->prepare('INSERT INTO roles (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute($vals);
                $ids['kurucu'] = (int) $db->lastInsertId();
                $actions[] = 'kurucu rolü oluşturuldu';
            }

            $kid = $ids['kurucu'];

            if (isset($ids['ortak'])) {
                $oid = $ids['ortak'];
                $perm = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, permission_id FROM role_permissions WHERE role_id = ?");
                $perm->execute([$kid, $oid]);
                $actions[] = $perm->rowCount() . ' yetki kurucuya birleştirildi';

                $mv = $db->prepare("UPDATE users SET role_id = ? WHERE role_id = ?");
                $mv->execute([$kid, $oid]);
                $actions[] = $mv->rowCount() . ' kullanıcı kurucu rolüne taşındı';

                if (in_array('base_role', $roleCols, true)) {
                    $db->prepare("UPDATE roles SET base_role = 'kurucu' WHERE base_role = 'ortak'")->execute();
                }
                $db->prepare("DELETE FROM role_permissions WHERE role_id = ?")->execute([$oid]);
                $db->prepare("DELETE FROM roles WHERE id = ?")->execute([$oid]);
                $actions[] = 'ortak rolü silindi';
            }

            $set = ["label = 'Kurucu'", "dashboard_path = '/panel/kurucu'"];
            if (in_array('portal_type', $roleCols, true)) $set[] = "portal_type = 'idareci'";
            if (in_array('description', $roleCols, true)) $set[] = "description = 'Kurum kurucusu / ortak / yatırımcı'";
            $db->prepare("UPDATE roles SET " . implode(', ', $set) . " WHERE id = ?")->execute([$kid]);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        return implode(', ', $actions ?: ['zaten birleşik']) . '.';
    }

    private function applyFullPermissionsMigration(PDO $db): string
    {
        return PermissionCatalog::applyMigration($db);
    }

    private function applyAuditExtendedMigration(PDO $db): string
    {
        $columns = [
            'target_id'       => 'INT NULL',
            'old_values'      => 'LONGTEXT NULL',
            'new_values'      => 'LONGTEXT NULL',
            'impersonated_by' => 'INT NULL',
        ];

        $added = [];
        foreach ($columns as $col => $ddl) {
            if (!$this->columnExists($db, 'audit_logs', $col)) {
                $db->exec("ALTER TABLE audit_logs ADD COLUMN `{$col}` {$ddl}");
                $added[] = $col;
            }
        }

        if (!empty($added) && class_exists('AuditService') && method_exists('AuditService', 'flushColumnCache')) {
            AuditService::flushColumnCache();
        }

        return !empty($added)
            ? 'Eklenen sütunlar: ' . implode(', ', $added)
            : 'Tüm genişletilmiş sütunlar zaten mevcut.';
    }

    private function applySoftDeleteMigration(PDO $db): string
    {
        $altered = [];

        foreach (array_keys(self::TRASH_TABLES) as $table) {
            if (!$this->tableExists($db, $table)) {
                continue;
            }
            $addedCols = [];
            if (!$this->columnExists($db, $table, 'deleted_at')) {
                $db->exec("ALTER TABLE `{$table}` ADD COLUMN deleted_at DATETIME NULL");
                $addedCols[] = 'deleted_at';
            }
            if (!$this->columnExists($db, $table, 'deleted_by')) {
                $db->exec("ALTER TABLE `{$table}` ADD COLUMN deleted_by INT NULL");
                $addedCols[] = 'deleted_by';
            }
            if (!empty($addedCols)) {
                $altered[] = $table . ' (' . implode(', ', $addedCols) . ')';
            }
        }

        return !empty($altered)
            ? 'Güncellenen tablolar: ' . implode('; ', $altered)
            : 'Tüm hedef tablolarda soft-delete sütunları zaten mevcut.';
    }

    private function applyTermIsolationMigration(PDO $db): string
    {
        $result = TermIsolation::apply($db);
        if (!empty($result['errors'])) {
            throw new \RuntimeException($result['summary'] . ' HATALAR: ' . implode(' | ', $result['errors']));
        }
        return $result['summary'];
    }

    private function applyBurslulukStudentsTermMigration(PDO $db): string
    {
        $bursDb = BurslulukDatabase::getInstance()->getConnection();
        $result = BurslulukTerm::apply($bursDb, $db);
        if (!empty($result['errors'])) {
            throw new \RuntimeException($result['summary'] . ' HATALAR: ' . implode(' | ', $result['errors']));
        }
        return $result['summary'];
    }

    private function applyBurslulukInternalMigration(PDO $db): string
    {
        if (!$this->tableExists($db, 'bursluluk_applications')) {
            throw new \RuntimeException('bursluluk_applications tablosu yok. Önce «Online Bursluluk Başvuru Sistemi» kartını çalıştırın.');
        }
        $actions = [];
        if (!$this->columnExists($db, 'bursluluk_applications', 'is_internal')) {
            $db->exec("ALTER TABLE bursluluk_applications ADD COLUMN is_internal TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
            $actions[] = 'is_internal sütunu eklendi';
        }
        if (!$this->columnExists($db, 'bursluluk_applications', 'sube')) {
            $db->exec("ALTER TABLE bursluluk_applications ADD COLUMN sube VARCHAR(80) NULL AFTER sinif");
            $actions[] = 'sube sütunu eklendi';
        }
        $idx = $db->prepare("
            SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bursluluk_applications' AND INDEX_NAME = 'idx_ba_internal'
        ");
        $idx->execute();
        if ((int) $idx->fetchColumn() === 0) {
            $db->exec("ALTER TABLE bursluluk_applications ADD INDEX idx_ba_internal (is_internal, sube)");
            $actions[] = 'idx_ba_internal indeksi eklendi';
        }
        if (class_exists('BurslulukInternal')) {
            BurslulukInternal::resetCache();
        }
        return !empty($actions) ? implode(', ', $actions) . '.' : 'Kurum içi öğrenci sütunları zaten mevcut.';
    }

    private function applyAttendanceSmsSettingMigration(PDO $db): string
    {
        $chk = $db->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = 'attendance_auto_sms'");
        $chk->execute();
        if ((int) $chk->fetchColumn() > 0) {
            return "'attendance_auto_sms' ayarı zaten kayıtlı.";
        }

        $cols   = $this->getTableColumns($db, 'system_settings');
        $values = [
            'setting_key'   => 'attendance_auto_sms',
            'setting_value' => '0',
            'setting_group' => 'yoklama',
            'label'         => 'Yoklama Otomatik Veli SMS',
            'description'   => 'Yoklamada gelmedi olarak işaretlenen öğrencilerin velilerine otomatik SMS gönderir (1=Açık, 0=Kapalı).',
            'input_type'    => 'checkbox',
            'is_secret'     => 0,
        ];

        $insertCols = [];
        $insertVals = [];
        foreach ($values as $col => $val) {
            if (in_array($col, $cols, true)) {
                $insertCols[] = "`{$col}`";
                $insertVals[] = $val;
            }
        }

        if (empty($insertCols)) {
            throw new \RuntimeException('system_settings tablo sütunları okunamadı.');
        }

        $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
        $sql = 'INSERT IGNORE INTO system_settings (' . implode(', ', $insertCols) . ") VALUES ({$placeholders})";
        $db->prepare($sql)->execute($insertVals);

        return "'attendance_auto_sms' = '0' kaydı eklendi.";
    }

    private function applyEtutSystemMigration(PDO $db): string
    {
        $hadSlots    = $this->tableExists($db, 'etut_slots');
        $hadBookings = $this->tableExists($db, 'etut_bookings');

        $db->exec("
            CREATE TABLE IF NOT EXISTS `etut_slots` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `teacher_id` INT NOT NULL,
                `course_id` INT NULL,
                `slot_date` DATE NOT NULL,
                `start_time` TIME NOT NULL,
                `end_time` TIME NOT NULL,
                `classroom` VARCHAR(60) NULL,
                `max_students` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `notes` VARCHAR(255) NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_etut_slot_date` (`slot_date`, `teacher_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `etut_bookings` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `slot_id` INT NOT NULL,
                `student_id` INT NOT NULL,
                `topic` VARCHAR(255) NULL,
                `status` ENUM('pending','approved','completed','cancelled','absent') NOT NULL DEFAULT 'pending',
                `teacher_note` TEXT NULL,
                `booked_by` INT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_etut_booking_slot` (`slot_id`),
                INDEX `idx_etut_booking_student` (`student_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $created = [];
        if (!$hadSlots)    $created[] = 'etut_slots';
        if (!$hadBookings) $created[] = 'etut_bookings';

        return !empty($created)
            ? 'Oluşturulan tablolar: ' . implode(', ', $created) . '.'
            : 'etut_slots ve etut_bookings tabloları zaten mevcut.';
    }

    private function applyBurslulukApplicationsMigration(PDO $db): string
    {
        $hadTable = $this->tableExists($db, 'bursluluk_applications');

        $db->exec("
            CREATE TABLE IF NOT EXISTS `bursluluk_applications` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `application_no` VARCHAR(24) NOT NULL UNIQUE,
                `ad_soyad` VARCHAR(150) NOT NULL,
                `tc_no` VARCHAR(11) NOT NULL,
                `sinif` VARCHAR(20) NOT NULL,
                `okul_adi` VARCHAR(150) NOT NULL,
                `ogrenci_telefon` VARCHAR(25) NOT NULL,
                `veli_ad_soyad` VARCHAR(150) NOT NULL,
                `veli_telefon` VARCHAR(25) NOT NULL,
                `seans` VARCHAR(120) NOT NULL,
                `notlar` TEXT NULL,
                `kvkk_onay` TINYINT(1) NOT NULL DEFAULT 1,
                `status` ENUM('yeni','onaylandi','sinava_girdi','iptal') NOT NULL DEFAULT 'yeni',
                `ip_address` VARCHAR(45) NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_ba_sinif` (`sinif`),
                INDEX `idx_ba_seans` (`seans`),
                INDEX `idx_ba_status` (`status`),
                INDEX `idx_ba_veli_tel` (`veli_telefon`),
                INDEX `idx_ba_tc` (`tc_no`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $defaults = [
            [
                'setting_key'   => 'bursluluk_applications_open',
                'setting_value' => '1',
                'setting_group' => 'bursluluk',
                'label'         => 'Bursluluk Başvuruları Açık',
                'description'   => 'bilgetercih.com/bursluluk üzerinden online başvuru alımını açar/kapatır (1=Açık, 0=Kapalı).',
                'input_type'    => 'checkbox',
                'is_secret'     => 0,
            ],
            [
                'setting_key'   => 'bursluluk_exam_title',
                'setting_value' => 'Bilge Tercih Ücretsiz Bursluluk Sınavı',
                'setting_group' => 'bursluluk',
                'label'         => 'Bursluluk Sınavı Başlığı',
                'description'   => 'Başvuru sayfası ve sınav giriş belgesinde görünen başlık.',
                'input_type'    => 'text',
                'is_secret'     => 0,
            ],
            [
                'setting_key'   => 'bursluluk_exam_date',
                'setting_value' => 'Sınav 2 gün boyunca 4 seansta yapılacaktır. Size en uygun gün ve seansı seçebilirsiniz.',
                'setting_group' => 'bursluluk',
                'label'         => 'Bursluluk Sınavı Tarih / Bilgilendirme',
                'description'   => 'Başvuru ekranında öne çıkarılan tarih veya duyuru metni.',
                'input_type'    => 'text',
                'is_secret'     => 0,
            ],
            [
                'setting_key'   => 'bursluluk_application_deadline',
                'setting_value' => '',
                'setting_group' => 'bursluluk',
                'label'         => 'Son Başvuru ve Seans Değiştirme Tarihi',
                'description'   => 'Boş bırakılırsa manuel kapatılana kadar açık kalır (YYYY-MM-DD HH:MM).',
                'input_type'    => 'text',
                'is_secret'     => 0,
            ],
            [
                'setting_key'   => 'bursluluk_exam_sessions',
                'setting_value' => "1. Gün — Cumartesi 10:00 (1. Seans)\n1. Gün — Cumartesi 14:00 (2. Seans)\n2. Gün — Pazar 10:00 (3. Seans)\n2. Gün — Pazar 14:00 (4. Seans)",
                'setting_group' => 'bursluluk',
                'label'         => 'Sınav Günleri ve Seansları (Her satır bir seans)',
                'description'   => 'Başvuru formunda ve seans değişikliğinde sunulan oturumlar. Yoğunluğa göre yeni satır ekleyerek ek seans açabilirsiniz.',
                'input_type'    => 'textarea',
                'is_secret'     => 0,
            ],
            [
                'setting_key'   => 'bursluluk_exam_note',
                'setting_value' => 'Sınav ücretsizdir. Sınav saatinden en az 20 dakika önce kimlik belgeniz ve sınav giriş kartınızla kurumumuzda hazır bulunmanız rica olunur.',
                'setting_group' => 'bursluluk',
                'label'         => 'Sınav Giriş Belgesi Notu',
                'description'   => 'Başvuru sonrası oluşan sınav giriş kartında yer alan bilgilendirme metni.',
                'input_type'    => 'textarea',
                'is_secret'     => 0,
            ],
        ];

        $cols  = $this->getTableColumns($db, 'system_settings');
        $added = 0;
        if (!empty($cols)) {
            $chkStmt = $db->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
            foreach ($defaults as $row) {
                $chkStmt->execute([$row['setting_key']]);
                if ((int) $chkStmt->fetchColumn() > 0) {
                    continue;
                }
                $insertCols = [];
                $insertVals = [];
                foreach ($row as $col => $val) {
                    if (in_array($col, $cols, true)) {
                        $insertCols[] = "`{$col}`";
                        $insertVals[] = $val;
                    }
                }
                if (!empty($insertCols)) {
                    $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
                    $sql = 'INSERT IGNORE INTO system_settings (' . implode(', ', $insertCols) . ") VALUES ({$placeholders})";
                    $db->prepare($sql)->execute($insertVals);
                    $added++;
                }
            }
        }

        $parts = [];
        if (!$hadTable) {
            $parts[] = 'bursluluk_applications tablosu oluşturuldu';
        }
        if ($added > 0) {
            $parts[] = "{$added} bursluluk ayarı eklendi";
        }

        return !empty($parts)
            ? implode(', ', $parts) . '.'
            : 'bursluluk_applications tablosu ve ayarları zaten güncel.';
    }

    private function applyBurslulukRoomsMigration(PDO $db): string
    {
        $actions = [];

        if (!$this->tableExists($db, 'bursluluk_rooms')) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS `bursluluk_rooms` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `floor` VARCHAR(60) NOT NULL,
                    `name` VARCHAR(100) NOT NULL,
                    `capacity` SMALLINT UNSIGNED NOT NULL DEFAULT 20,
                    `sort_order` INT NOT NULL DEFAULT 0,
                    `notes` VARCHAR(255) NULL,
                    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX `idx_br_active` (`is_active`, `sort_order`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $actions[] = 'bursluluk_rooms tablosu oluşturuldu';
        }

        if ($this->tableExists($db, 'bursluluk_applications')) {
            if (!$this->columnExists($db, 'bursluluk_applications', 'room_id')) {
                $db->exec("ALTER TABLE `bursluluk_applications` ADD COLUMN `room_id` INT NULL AFTER `seans`");
                $actions[] = 'room_id sütunu eklendi';
            }
            if (!$this->columnExists($db, 'bursluluk_applications', 'seat_no')) {
                $db->exec("ALTER TABLE `bursluluk_applications` ADD COLUMN `seat_no` SMALLINT UNSIGNED NULL AFTER `room_id`");
                $actions[] = 'seat_no sütunu eklendi';
            }
            try {
                $idx = $db->query("SHOW INDEX FROM `bursluluk_applications` WHERE Key_name = 'idx_ba_room'")->fetch();
                if (!$idx) {
                    $db->exec("ALTER TABLE `bursluluk_applications` ADD INDEX `idx_ba_room` (`room_id`, `seans`)");
                }
            } catch (\Throwable $ignore) {
            }
        }

        $defaults = [
            [
                'setting_key'   => 'bursluluk_exam_day1',
                'setting_value' => '',
                'setting_group' => 'bursluluk',
                'label'         => 'Bursluluk Sınavı 1. Gün Tarihi',
                'description'   => '1. sınav günü tarihi (YYYY-MM-DD).',
                'input_type'    => 'text',
                'is_secret'     => 0,
            ],
            [
                'setting_key'   => 'bursluluk_exam_day2',
                'setting_value' => '',
                'setting_group' => 'bursluluk',
                'label'         => 'Bursluluk Sınavı 2. Gün Tarihi',
                'description'   => '2. sınav günü tarihi (YYYY-MM-DD).',
                'input_type'    => 'text',
                'is_secret'     => 0,
            ],
            [
                'setting_key'   => 'bursluluk_rooms_published',
                'setting_value' => '0',
                'setting_group' => 'bursluluk',
                'label'         => 'Sınav Salonları Duyurusu Yayında',
                'description'   => '1 olduğunda öğrenciler /bursluluk sayfasında atandıkları Kat, Salon ve Sıra No bilgilerini görür.',
                'input_type'    => 'checkbox',
                'is_secret'     => 0,
            ],
        ];

        $cols  = $this->getTableColumns($db, 'system_settings');
        $added = 0;
        if (!empty($cols)) {
            $chkStmt = $db->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
            foreach ($defaults as $row) {
                $chkStmt->execute([$row['setting_key']]);
                if ((int) $chkStmt->fetchColumn() > 0) {
                    continue;
                }
                $insertCols = [];
                $insertVals = [];
                foreach ($row as $col => $val) {
                    if (in_array($col, $cols, true)) {
                        $insertCols[] = "`{$col}`";
                        $insertVals[] = $val;
                    }
                }
                if (!empty($insertCols)) {
                    $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
                    $sql = 'INSERT IGNORE INTO system_settings (' . implode(', ', $insertCols) . ") VALUES ({$placeholders})";
                    $db->prepare($sql)->execute($insertVals);
                    $added++;
                }
            }
        }
        if ($added > 0) {
            $actions[] = "{$added} sınav tarih/salon ayarı eklendi";
        }

        return !empty($actions)
            ? implode(', ', $actions) . '.'
            : 'bursluluk_rooms tablosu ve ayarları zaten güncel.';
    }

    private function permissionCatalog(): array
    {
        return PermissionCatalog::catalog();
    }

    // ================================================================
    // YARDIMCI METODLAR (DB, Dump, Trash, Dosya, Audit)
    // ================================================================

    private function buildSqlDump(PDO $pdo, string $target): string
    {
        $dbName = (string) ($pdo->query("SELECT DATABASE()")->fetchColumn() ?: $target);

        $lines   = [];
        $lines[] = '-- ================================================================';
        $lines[] = '-- Bilge Tercih Veritabanı Yedeği (Saf PHP PDO SQL Dump)';
        $lines[] = '-- Hedef      : ' . $target . ' (' . $dbName . ')';
        $lines[] = '-- Oluşturma  : ' . date('Y-m-d H:i:s T');
        $lines[] = '-- ================================================================';
        $lines[] = '';
        $lines[] = 'SET NAMES utf8mb4;';
        $lines[] = 'SET FOREIGN_KEY_CHECKS = 0;';
        $lines[] = "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';";
        $lines[] = '';

        $tables = [];
        $views  = [];
        $tblStmt = $pdo->query('SHOW FULL TABLES');
        while ($row = $tblStmt->fetch(\PDO::FETCH_NUM)) {
            $name = (string) $row[0];
            $type = strtoupper((string) ($row[1] ?? 'BASE TABLE'));
            if (str_contains($type, 'VIEW')) {
                $views[] = $name;
            } else {
                $tables[] = $name;
            }
        }

        foreach ($tables as $table) {
            $qTable = '`' . str_replace('`', '``', $table) . '`';

            $lines[] = "-- ----------------------------------------------------------------";
            $lines[] = "-- Tablo yapısı: {$table}";
            $lines[] = "-- ----------------------------------------------------------------";
            $lines[] = "DROP TABLE IF EXISTS {$qTable};";

            $createRow = $pdo->query("SHOW CREATE TABLE {$qTable}")->fetch(\PDO::FETCH_NUM);
            $createSql = (string) ($createRow[1] ?? '');
            if ($createSql !== '') {
                $lines[] = $createSql . ';';
            }
            $lines[] = '';

            // Generated olmayan sütunları belirle
            $colMetaStmt = $pdo->query("SHOW COLUMNS FROM {$qTable}");
            $colNames    = [];
            while ($col = $colMetaStmt->fetch(\PDO::FETCH_ASSOC)) {
                $extra = strtoupper((string) ($col['Extra'] ?? ''));
                if (str_contains($extra, 'GENERATED')) {
                    continue;
                }
                $colNames[] = (string) $col['Field'];
            }

            if (empty($colNames)) {
                continue;
            }

            $selectCols = implode(', ', array_map(
                static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`',
                $colNames
            ));

            $dataStmt = $pdo->query("SELECT {$selectCols} FROM {$qTable}");
            $batch    = [];
            $batchLen = 0;

            while ($r = $dataStmt->fetch(\PDO::FETCH_NUM)) {
                $vals = [];
                foreach ($r as $val) {
                    if ($val === null) {
                        $vals[] = 'NULL';
                    } elseif (is_int($val) || is_float($val)) {
                        $vals[] = (string) $val;
                    } else {
                        $quoted = $pdo->quote((string) $val);
                        $vals[] = $quoted !== false
                            ? $quoted
                            : "'" . addslashes((string) $val) . "'";
                    }
                }
                $tuple     = '(' . implode(',', $vals) . ')';
                $batch[]   = $tuple;
                $batchLen += strlen($tuple);

                if (count($batch) >= 150 || $batchLen >= 524288) {
                    $lines[]  = "INSERT INTO {$qTable} ({$selectCols}) VALUES\n" . implode(",\n", $batch) . ';';
                    $batch    = [];
                    $batchLen = 0;
                }
            }

            if (!empty($batch)) {
                $lines[] = "INSERT INTO {$qTable} ({$selectCols}) VALUES\n" . implode(",\n", $batch) . ';';
            }
            $lines[] = '';
        }

        foreach ($views as $view) {
            $qView     = '`' . str_replace('`', '``', $view) . '`';
            $lines[]   = "-- Görünüm: {$view}";
            $lines[]   = "DROP VIEW IF EXISTS {$qView};";
            $createRow = $pdo->query("SHOW CREATE VIEW {$qView}")->fetch(\PDO::FETCH_NUM);
            if (!empty($createRow[1])) {
                $lines[] = $createRow[1] . ';';
            }
            $lines[] = '';
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function fetchSoftDeletedForTable(PDO $db, string $table, string $label): array
    {
        $hasDeletedBy = $this->columnExists($db, $table, 'deleted_by');
        $delSelect    = $hasDeletedBy
            ? "CONCAT(COALESCE(du.first_name,''), ' ', COALESCE(du.last_name,'')) AS deleted_by_name"
            : "NULL AS deleted_by_name";
        $delJoin      = $hasDeletedBy ? "LEFT JOIN users du ON du.id = t.deleted_by" : "";

        try {
            $sql = match ($table) {
                'announcements' => "
                    SELECT t.id, t.title AS item_title,
                           CONCAT('Yayın: ', COALESCE(DATE_FORMAT(t.published_at,'%d.%m.%Y'), 'Taslak')) AS item_meta,
                           t.deleted_at, {$delSelect}
                    FROM announcements t {$delJoin}
                    WHERE t.deleted_at IS NOT NULL
                    ORDER BY t.deleted_at DESC
                ",
                'guidance_notes' => "
                    SELECT t.id,
                           CONCAT(COALESCE(su.first_name,''), ' ', COALESCE(su.last_name,''), ' — ', COALESCE(t.category,'Not')) AS item_title,
                           LEFT(COALESCE(t.note,''), 90) AS item_meta,
                           t.deleted_at, {$delSelect}
                    FROM guidance_notes t
                    LEFT JOIN users su ON su.id = t.student_id
                    {$delJoin}
                    WHERE t.deleted_at IS NOT NULL
                    ORDER BY t.deleted_at DESC
                ",
                'expenses' => "
                    SELECT t.id,
                           COALESCE(NULLIF(t.description,''), COALESCE(t.vendor, 'Gider Kaydı')) AS item_title,
                           CONCAT(FORMAT(COALESCE(t.amount,0), 2), ' ₺ · ', COALESCE(DATE_FORMAT(t.expense_date,'%d.%m.%Y'), '—')) AS item_meta,
                           t.deleted_at, {$delSelect}
                    FROM expenses t {$delJoin}
                    WHERE t.deleted_at IS NOT NULL
                    ORDER BY t.deleted_at DESC
                ",
                'exams' => "
                    SELECT t.id, t.title AS item_title,
                           CONCAT(COALESCE(t.exam_type,'Sınav'), ' · ', COALESCE(DATE_FORMAT(t.date_start,'%d.%m.%Y'), '—')) AS item_meta,
                           t.deleted_at, {$delSelect}
                    FROM exams t {$delJoin}
                    WHERE t.deleted_at IS NOT NULL
                    ORDER BY t.deleted_at DESC
                ",
                'contracts' => "
                    SELECT t.id,
                           CONCAT('Sözleşme #', t.id, ' — ', COALESCE(su.first_name,''), ' ', COALESCE(su.last_name,'')) AS item_title,
                           CONCAT(FORMAT(COALESCE(t.net_amount,0), 2), ' ₺ · Durum: ', COALESCE(t.status,'—')) AS item_meta,
                           t.deleted_at, {$delSelect}
                    FROM contracts t
                    LEFT JOIN users su ON su.id = t.student_id
                    {$delJoin}
                    WHERE t.deleted_at IS NOT NULL
                    ORDER BY t.deleted_at DESC
                ",
                default => null,
            };

            if ($sql === null) {
                return [];
            }

            $rows = $db->query($sql)->fetchAll();
            $out  = [];
            foreach ($rows as $row) {
                $out[] = [
                    'table'           => $table,
                    'table_label'     => $label,
                    'id'              => (int) $row['id'],
                    'title'           => trim((string) ($row['item_title'] ?? '')) ?: ($label . ' #' . $row['id']),
                    'meta'            => (string) ($row['item_meta'] ?? ''),
                    'deleted_at'      => (string) ($row['deleted_at'] ?? ''),
                    'deleted_by_name' => trim((string) ($row['deleted_by_name'] ?? '')),
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            error_log("Trash fetch failed [{$table}]: " . $e->getMessage());
            return [];
        }
    }

    private function countTrashItems(PDO $db): int
    {
        $total = 0;
        try {
            $total += (int) $db->query("SELECT COUNT(*) FROM users WHERE status IN ('passive', 'inactive')")->fetchColumn();
        } catch (\Throwable $e) {
        }

        foreach (array_keys(self::TRASH_TABLES) as $table) {
            try {
                if ($this->tableExists($db, $table) && $this->columnExists($db, $table, 'deleted_at')) {
                    $total += (int) $db->query("SELECT COUNT(*) FROM `{$table}` WHERE deleted_at IS NOT NULL")->fetchColumn();
                }
            } catch (\Throwable $e) {
            }
        }
        try {
            $total += TrashBin::count($db);
        } catch (\Throwable $e) {
        }
        return $total;
    }

    private function buildPortalSummary(PDO $db): array
    {
        if (!class_exists('Portal')) {
            return [];
        }

        $cards = [];
        try {
            foreach (Portal::allPortals() as $k => $v) {
                $portalKey = is_int($k) ? (string) $v : (string) $k;
                $cards[$portalKey] = [
                    'key'   => $portalKey,
                    'label' => Portal::label($portalKey),
                    'roles' => [],
                    'users' => 0,
                ];
            }

            $hasPortalCol = $this->columnExists($db, 'roles', 'portal_type');
            $sql = $hasPortalCol
                ? "SELECT r.name, r.label, r.portal_type, COUNT(u.id) AS cnt
                   FROM roles r LEFT JOIN users u ON u.role_id = r.id AND u.status = 'active'
                   GROUP BY r.id ORDER BY r.sort_order"
                : "SELECT r.name, r.label, NULL AS portal_type, COUNT(u.id) AS cnt
                   FROM roles r LEFT JOIN users u ON u.role_id = r.id AND u.status = 'active'
                   GROUP BY r.id ORDER BY r.sort_order";

            foreach ($db->query($sql)->fetchAll() as $row) {
                $pKey = Portal::forRole((string) $row['name'], $row['portal_type'] ?? null);
                if (!isset($cards[$pKey])) {
                    $cards[$pKey] = [
                        'key'   => $pKey,
                        'label' => Portal::label($pKey),
                        'roles' => [],
                        'users' => 0,
                    ];
                }
                $cards[$pKey]['roles'][] = (string) ($row['label'] ?: $row['name']);
                $cards[$pKey]['users']  += (int) $row['cnt'];
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $cards;
    }

    private function measureMainDb(PDO $db): array
    {
        $start = microtime(true);
        try {
            $db->query('SELECT 1')->fetchColumn();
            $latency = round((microtime(true) - $start) * 1000, 2);
            $name    = (string) ($db->query('SELECT DATABASE()')->fetchColumn() ?: (defined('DB_NAME') ? DB_NAME : 'derspros_bilgetercihcom'));
            return ['ok' => true, 'db_name' => $name, 'latency_ms' => $latency, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'db_name' => defined('DB_NAME') ? DB_NAME : 'derspros_bilgetercihcom', 'latency_ms' => null, 'error' => $e->getMessage()];
        }
    }

    private function measureBurslulukDb(): array
    {
        $start = microtime(true);
        try {
            $pdo     = BurslulukDatabase::getInstance()->getConnection();
            $pdo->query('SELECT 1')->fetchColumn();
            $latency = round((microtime(true) - $start) * 1000, 2);
            $name    = (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: 'derspros_bilgetercih');
            return ['ok' => true, 'db_name' => $name, 'latency_ms' => $latency, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'db_name' => defined('BURSLULUK_DB_NAME') ? BURSLULUK_DB_NAME : 'derspros_bilgetercih', 'latency_ms' => null, 'error' => $e->getMessage()];
        }
    }

    private function fetchTableSizes(PDO $pdo): array
    {
        try {
            $stmt = $pdo->query("
                SELECT TABLE_NAME AS table_name,
                       ENGINE AS engine,
                       COALESCE(TABLE_ROWS, 0) AS table_rows,
                       COALESCE(DATA_LENGTH, 0) AS data_length,
                       COALESCE(INDEX_LENGTH, 0) AS index_length,
                       COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0) AS total_bytes,
                       TABLE_COLLATION AS table_collation,
                       UPDATE_TIME AS update_time
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                ORDER BY total_bytes DESC, TABLE_NAME ASC
            ");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function summarizeTables(array $tables): array
    {
        $rows  = 0;
        $bytes = 0;
        foreach ($tables as $t) {
            $rows  += (int) ($t['table_rows'] ?? 0);
            $bytes += (int) ($t['total_bytes'] ?? 0);
        }
        return ['tables' => count($tables), 'rows' => $rows, 'bytes' => $bytes];
    }

    private function opcacheInfo(): array
    {
        $loaded  = extension_loaded('Zend OPcache');
        $enabled = (bool) ini_get('opcache.enable');
        $status  = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;

        if (!is_array($status)) {
            return [
                'available'          => false,
                'loaded'             => $loaded,
                'enabled'            => $enabled,
                'hit_rate'           => null,
                'used_memory'        => null,
                'free_memory'        => null,
                'wasted_memory'      => null,
                'wasted_pct'         => null,
                'num_cached_scripts' => null,
                'max_cached_keys'    => null,
                'hits'               => null,
                'misses'             => null,
                'oom_restarts'       => null,
                'manual_restarts'    => null,
            ];
        }

        $mem   = $status['memory_usage'] ?? [];
        $stats = $status['opcache_statistics'] ?? [];

        return [
            'available'          => true,
            'loaded'             => $loaded,
            'enabled'            => !empty($status['opcache_enabled']),
            'hit_rate'           => isset($stats['opcache_hit_rate']) ? round((float) $stats['opcache_hit_rate'], 2) : null,
            'used_memory'        => (int) ($mem['used_memory'] ?? 0),
            'free_memory'        => (int) ($mem['free_memory'] ?? 0),
            'wasted_memory'      => (int) ($mem['wasted_memory'] ?? 0),
            'wasted_pct'         => isset($mem['current_wasted_percentage']) ? round((float) $mem['current_wasted_percentage'], 2) : 0.0,
            'num_cached_scripts' => (int) ($stats['num_cached_scripts'] ?? 0),
            'max_cached_keys'    => (int) ($stats['max_cached_keys'] ?? 0),
            'hits'               => (int) ($stats['hits'] ?? 0),
            'misses'             => (int) ($stats['misses'] ?? 0),
            'oom_restarts'       => (int) ($stats['oom_restarts'] ?? 0),
            'manual_restarts'    => (int) ($stats['manual_restarts'] ?? 0),
        ];
    }

    private function diskStats(): array
    {
        $free  = @disk_free_space(APP_ROOT);
        $total = @disk_total_space(APP_ROOT);

        if ($free === false || $total === false || $total <= 0) {
            return ['available' => false, 'free' => 0, 'total' => 0, 'used' => 0, 'used_pct' => 0];
        }

        $used    = max(0.0, $total - $free);
        $usedPct = round(($used / $total) * 100, 1);

        return [
            'available' => true,
            'free'      => (int) $free,
            'total'     => (int) $total,
            'used'      => (int) $used,
            'used_pct'  => $usedPct,
        ];
    }

    private function dirSize(string $dir): array
    {
        if (!is_dir($dir)) {
            return ['exists' => false, 'bytes' => 0, 'files' => 0];
        }

        $bytes = 0;
        $files = 0;
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                /** @var \SplFileInfo $file */
                if ($file->isFile()) {
                    $bytes += (int) $file->getSize();
                    $files++;
                }
            }
        } catch (\Throwable $e) {
            return ['exists' => true, 'bytes' => $bytes, 'files' => $files];
        }

        return ['exists' => true, 'bytes' => $bytes, 'files' => $files];
    }

    private function readLogTail(string $path, int $maxLines = 50): array
    {
        if (!file_exists($path) || !is_readable($path)) {
            return ['exists' => false, 'size' => 0, 'mtime' => null, 'lines' => []];
        }

        $size  = (int) (@filesize($path) ?: 0);
        $mtime = @filemtime($path) ?: null;

        if ($size === 0) {
            return ['exists' => true, 'size' => 0, 'mtime' => $mtime, 'lines' => []];
        }

        $readBytes = min($size, 262144); // En fazla son 256 KB
        $fh        = @fopen($path, 'rb');
        if ($fh === false) {
            return ['exists' => true, 'size' => $size, 'mtime' => $mtime, 'lines' => []];
        }

        if ($size > $readBytes) {
            fseek($fh, -$readBytes, SEEK_END);
        }
        $chunk = (string) fread($fh, $readBytes);
        fclose($fh);

        $chunk = str_replace(["\r\n", "\r"], "\n", trim($chunk));
        $all   = $chunk === '' ? [] : explode("\n", $chunk);
        if ($size > $readBytes && count($all) > 1) {
            array_shift($all); // Kısmi ilk satırı at
        }

        $lines = array_slice($all, -$maxLines);

        return ['exists' => true, 'size' => $size, 'mtime' => $mtime, 'lines' => $lines];
    }

    private function maintenanceStatus(): array
    {
        $flagPath = APP_ROOT . '/storage/maintenance.flag';
        if (!file_exists($flagPath)) {
            return [
                'enabled'         => false,
                'message'         => '',
                'updated_by'      => null,
                'updated_by_name' => null,
                'updated_at'      => null,
            ];
        }

        $raw  = (string) (@file_get_contents($flagPath) ?: '');
        $data = json_decode($raw, true);

        if (!is_array($data)) {
            return [
                'enabled'         => true,
                'message'         => trim($raw) !== '' ? trim($raw) : 'Bakım modu etkin.',
                'updated_by'      => null,
                'updated_by_name' => null,
                'updated_at'      => ($mt = @filemtime($flagPath)) ? date('c', $mt) : null,
            ];
        }

        return [
            'enabled'         => $data['enabled'] ?? true,
            'message'         => (string) ($data['message'] ?? ''),
            'updated_by'      => $data['updated_by'] ?? null,
            'updated_by_name' => $data['updated_by_name'] ?? null,
            'updated_at'      => $data['updated_at'] ?? null,
        ];
    }

    private function ensureStorageDir(): void
    {
        $dir = APP_ROOT . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }

    private function safeReturnPath(string $default): string
    {
        $ret = trim((string) ($_POST['return_to'] ?? ''));
        $allowed = ['/panel/super-admin', '/panel/super-admin/saglik'];
        return in_array($ret, $allowed, true) ? $ret : $default;
    }

    private function tableExists(PDO $db, string $table): bool
    {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ");
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function columnExists(PDO $db, string $table, string $column): bool
    {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
        ");
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function getTableColumns(PDO $db, string $table): array
    {
        $stmt = $db->prepare("
            SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ");
        $stmt->execute([$table]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function audit(
        string $action,
        string $module,
        ?string $targetType = null,
        ?int $targetId = null,
        ?array $oldData = null,
        ?array $newData = null
    ): void {
        if (class_exists('AuditService')) {
            AuditService::log($action, $module, $targetType, $targetId, $oldData, $newData);
            return;
        }
        try {
            $db = Database::getInstance()->getConnection();
            $db->prepare("
                INSERT INTO audit_logs (user_id, role_name, action, module, target_type, ip_address, user_agent)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                Auth::id(),
                Auth::role(),
                $action,
                $module,
                $targetType !== null ? ($targetType . ($targetId !== null ? '#' . $targetId : '')) : null,
                $_SERVER['REMOTE_ADDR'] ?? '',
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            ]);
        } catch (\Throwable $e) {
            error_log('SuperAdmin audit fallback error: ' . $e->getMessage());
        }
    }

    public static function formatBytes(int|float $bytes): string
    {
        $bytes = max(0.0, (float) $bytes);
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $idx   = 0;
        while ($bytes >= 1024 && $idx < count($units) - 1) {
            $bytes /= 1024;
            $idx++;
        }
        return ($idx === 0 ? (string) (int) $bytes : number_format($bytes, 2, ',', '.')) . ' ' . $units[$idx];
    }
}
