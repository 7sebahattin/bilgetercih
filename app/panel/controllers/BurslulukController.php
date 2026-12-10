<?php
/**
 * BurslulukController — BilgeTercih Bursluluk Sonuç & Görüşme Sistemi Modülü
 *
 * Eski bilgetercih.derspros.com.tr uygulamasının tüm işlevlerini
 * bilgetercih.com paneli içinde (/panel/bursluluk/...) tek çatı altında sunar.
 *
 * Veritabanı: core/BurslulukDatabase.php → derspros_bilgetercih (mevcut canlı DB)
 */

require_once APP_ROOT . '/core/BurslulukDatabase.php';

class BurslulukController extends PanelController
{
    private const STAFF_ROLES   = ['admin', 'yonetici', 'muhasebe', 'rehberlik', 'ogretmen', 'ortak'];
    private const ACTION_ROLES  = ['admin', 'yonetici', 'rehberlik', 'ogretmen'];
    private const ADMIN_ROLES   = ['admin', 'yonetici'];
    private const CONVERT_ROLES = ['admin', 'yonetici', 'muhasebe'];

    private const KAYIT_TURLERI = [
        'YAZ+KIŞ',
        'SADECE YAZ',
        'SADECE KIŞ',
        'SADECE DENEME',
        'SADECE YAYIN',
    ];

    /** @var array<string, bool> */
    private static array $_managedPermCache = [];

    private const SINIF_DERSLER_IMPORT = [
        '9.SINIF'  => ['TURKCE', 'TARIH', 'COGRAFYA', 'DIN', 'MATEMATIK', 'FIZIK', 'KIMYA', 'BIYOLOJI'],
        '10.SINIF' => ['TURKCE', 'TARIH', 'COGRAFYA', 'FELSEFE', 'DIN', 'MATEMATIK', 'FIZIK', 'KIMYA', 'BIYOLOJI'],
        '11SAY'    => ['TURKCE', 'MATEMATIK', 'FIZIK', 'KIMYA', 'BIYOLOJI'],
        '11TM'     => ['TURKCE', 'TARIH', 'COGRAFYA', 'FELSEFE', 'DIN', 'MATEMATIK'],
        '8.SINIF'  => ['TURKCE', 'INK', 'DIN', 'ING', 'MATEMATIK', 'FEN'],
    ];

    private const SINIF_DERSLER_TEMPLATE = [
        '9.SINIF'  => ['TURKCE' => 'Türkçe', 'TARIH' => 'Tarih', 'COGRAFYA' => 'Coğrafya', 'DIN' => 'Din', 'MATEMATIK' => 'Matematik', 'FIZIK' => 'Fizik', 'KIMYA' => 'Kimya', 'BIYOLOJI' => 'Biyoloji'],
        '10.SINIF' => ['TURKCE' => 'Türkçe', 'TARIH' => 'Tarih', 'COGRAFYA' => 'Coğrafya', 'FELSEFE' => 'Felsefe', 'DIN' => 'Din', 'MATEMATIK' => 'Matematik', 'FIZIK' => 'Fizik', 'KIMYA' => 'Kimya', 'BIYOLOJI' => 'Biyoloji'],
        '11SAY'    => ['TURKCE' => 'Türkçe', 'MATEMATIK' => 'Matematik', 'FIZIK' => 'Fizik', 'KIMYA' => 'Kimya', 'BIYOLOJI' => 'Biyoloji'],
        '11TM'     => ['TURKCE' => 'Türkçe', 'TARIH' => 'Tarih', 'COGRAFYA' => 'Coğrafya', 'FELSEFE' => 'Felsefe', 'DIN' => 'Din', 'MATEMATIK' => 'Matematik'],
        '8.SINIF'  => ['TURKCE' => 'Türkçe', 'INK' => 'İnk.Dev', 'DIN' => 'Din', 'ING' => 'İngilizce', 'MATEMATIK' => 'Matematik', 'FEN' => 'Fen'],
    ];

    private const TALEP_SECENEKLERI = [
        'Sadece Yaz',
        'Sadece Kış',
        'Sadece Deneme Sınavı',
        'Sadece Yayın',
        'Yaz + Kış',
    ];

    private function db(): PDO
    {
        return BurslulukDatabase::getInstance()->getConnection();
    }

    private function isPermissionManaged(string $permission): bool
    {
        if (array_key_exists($permission, self::$_managedPermCache)) {
            return self::$_managedPermCache[$permission];
        }

        $managed = false;
        try {
            $mainDb = Database::getInstance()->getConnection();
            $stmt   = $mainDb->prepare("
                SELECT p.id,
                       (SELECT COUNT(*) FROM role_permissions rp WHERE rp.permission_id = p.id)
                     + (SELECT COUNT(*) FROM user_permissions up
                        WHERE up.permission_id = p.id
                          AND (up.expires_at IS NULL OR up.expires_at > NOW())) AS assign_cnt
                FROM permissions p
                WHERE CONCAT(p.module, '_', p.action) = ?
                LIMIT 1
            ");
            $stmt->execute([$permission]);
            $row     = $stmt->fetch();
            $managed = ($row && (int) $row['assign_cnt'] > 0);
        } catch (Throwable $e) {
            $managed = false;
        }

        self::$_managedPermCache[$permission] = $managed;
        return $managed;
    }

    private function hasBursPermission(string $permission, array $fallbackRoles): bool
    {
        if (!Auth::check()) {
            return false;
        }
        if (Auth::role() === 'admin') {
            return true;
        }
        if ($this->isPermissionManaged($permission)) {
            return Auth::can($permission);
        }
        return Auth::hasRole($fallbackRoles);
    }

    private function requireBursPermission(string $permission, array $fallbackRoles): void
    {
        Auth::require();
        if (Auth::role() === 'admin') {
            return;
        }
        if ($this->isPermissionManaged($permission)) {
            Auth::requirePermission($permission);
            return;
        }
        Auth::requireRole($fallbackRoles);
    }

    private function isBursAdmin(): bool
    {
        return $this->hasBursPermission('bursluluk_import', self::ADMIN_ROLES)
            || $this->hasBursPermission('bursluluk_delete', self::ADMIN_ROLES);
    }

    private function canModifyInterview(): bool
    {
        return $this->hasBursPermission('bursluluk_update', self::ACTION_ROLES);
    }

    private function canConvert(): bool
    {
        return $this->hasBursPermission('bursluluk_convert', self::CONVERT_ROLES);
    }

    private function extraCss(): string
    {
        $base = defined('APP_BASE') ? APP_BASE : '';
        $file = APP_ROOT . '/assets/panel/css/bursluluk.css';
        $ver  = file_exists($file) ? filemtime($file) : 1;
        return '<link rel="stylesheet" href="' . htmlspecialchars($base, ENT_QUOTES, 'UTF-8')
             . '/assets/panel/css/bursluluk.css?v=' . $ver . '">';
    }

    public static function money(float|int|string|null $n): string
    {
        return number_format((float) ($n ?? 0), 0, ',', '.') . ' TL';
    }

    /**
     * Görüşme kaydı ekler.
     * derspros_bilgetercih.interviews.user_id üzerinde FK varsa ve panel user_id
     * eski users tablosunda bulunmuyorsa ad eşleştirmesi / fallback ile güvenli kayıt yapar.
     */
    private function recordInterview(PDO $pdo, int $studentId, int $panelUserId, string $teacherName, string $note): void
    {
        $stmt = $pdo->prepare(
            "INSERT INTO interviews (student_id, user_id, teacher_name, note) VALUES (?, ?, ?, ?)"
        );
        try {
            $stmt->execute([$studentId, $panelUserId, $teacherName, $note]);
            return;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }

        // FK uyumu: eski users tablosunda isimle veya ilk kullanıcı ile eşleştir
        $fallbackId = null;
        try {
            $uStmt = $pdo->prepare("SELECT id FROM users WHERE name = ? LIMIT 1");
            $uStmt->execute([$teacherName]);
            $found = $uStmt->fetchColumn();
            if ($found !== false) {
                $fallbackId = (int) $found;
            } else {
                $first = $pdo->query("SELECT id FROM users ORDER BY id ASC LIMIT 1")->fetchColumn();
                if ($first !== false) {
                    $fallbackId = (int) $first;
                }
            }
        } catch (Throwable $ignore) {
            $fallbackId = null;
        }

        $stmt->execute([$studentId, $fallbackId, $teacherName, $note]);
    }

    private function renderDbError(Throwable $e): void
    {
        $this->view('bursluluk/db_error', [
            'page_title' => 'Bursluluk — Bağlantı Hatası',
            'extra_css'  => $this->extraCss(),
            'error_msg'  => (defined('APP_DEBUG') && APP_DEBUG) ? $e->getMessage() : 'Bursluluk veritabanına (derspros_bilgetercih) bağlanılamadı.',
            'burs_tab'   => 'index',
            'is_burs_admin' => $this->isBursAdmin(),
        ]);
    }

    // ================================================================
    // 1. DASHBOARD / ÖZET (/panel/bursluluk)
    // ================================================================
    public function index(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $user        = Auth::user();
        $userId      = (int) ($user['id'] ?? 0);
        $teacherName = trim((string) ($user['full_name'] ?? ''));

        $totalStudents      = (int) $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
        $totalInteractions  = (int) $pdo->query("SELECT COUNT(DISTINCT student_id) FROM interviews")->fetchColumn();
        $gorulduCount       = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE goruldu = 1")->fetchColumn();
        $registeredStudents = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE kayit_durumu = 1")->fetchColumn();

        $myStmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT student_id) FROM interviews WHERE user_id = ? OR (teacher_name <> '' AND teacher_name = ?)"
        );
        $myStmt->execute([$userId, $teacherName]);
        $myInteractions = (int) $myStmt->fetchColumn();

        $sinifler = $pdo->query(
            "SELECT sinif, COUNT(*) AS cnt FROM students GROUP BY sinif ORDER BY sinif"
        )->fetchAll();

        // ONLY_FULL_GROUP_BY uyumlu son 50 görüşülen öğrenci listesi
        $gorusmeler = [];
        try {
            $gorusmeler = $pdo->query("
                SELECT
                    agg.last_contact,
                    s.id,
                    s.ad_soyad,
                    s.sinif,
                    s.ucret_hepsi,
                    s.burs_orani,
                    s.toplam_net,
                    s.talep_turu,
                    s.kayit_durumu,
                    s.kayit_turu
                FROM (
                    SELECT student_id, MAX(created_at) AS last_contact
                    FROM interviews
                    GROUP BY student_id
                ) agg
                JOIN students s ON s.id = agg.student_id
                ORDER BY agg.last_contact DESC
                LIMIT 50
            ")->fetchAll();
        } catch (Throwable $e) {
            error_log('Bursluluk index gorusmeler error: ' . $e->getMessage());
        }

        $this->view('bursluluk/index', [
            'page_title'         => 'Bursluluk Özet',
            'extra_css'          => $this->extraCss(),
            'burs_tab'           => 'index',
            'is_burs_admin'      => $this->isBursAdmin(),
            'totalStudents'      => $totalStudents,
            'totalInteractions'  => $totalInteractions,
            'gorulduCount'       => $gorulduCount,
            'myInteractions'     => $myInteractions,
            'registeredStudents' => $registeredStudents,
            'sinifler'           => $sinifler,
            'gorusmeler'         => $gorusmeler,
        ]);
    }

    // ================================================================
    // 2. ÖĞRENCİ BUL (/panel/bursluluk/ara)
    // ================================================================
    public function search(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $sinif    = trim((string) ($_GET['sinif'] ?? ''));
        $q        = trim((string) ($_GET['q'] ?? ''));
        $students = [];

        if ($sinif !== '' || mb_strlen($q) >= 1) {
            $where  = '1=1';
            $qParam = [];
            if ($sinif !== '') {
                $where   .= ' AND sinif = ?';
                $qParam[] = $sinif;
            }
            if ($q !== '') {
                $where   .= ' AND ad_soyad LIKE ?';
                $qParam[] = '%' . $q . '%';
            }
            $st = $pdo->prepare("SELECT * FROM students WHERE {$where} ORDER BY sira, ad_soyad");
            $st->execute($qParam);
            $students = $st->fetchAll();
        }

        $sinifler = $pdo->query("SELECT DISTINCT sinif FROM students ORDER BY sinif")->fetchAll(PDO::FETCH_COLUMN);

        $this->view('bursluluk/search', [
            'page_title'    => 'Bursluluk — Öğrenci Bul',
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'search',
            'is_burs_admin' => $this->isBursAdmin(),
            'sinif'         => $sinif,
            'q'             => $q,
            'students'      => $students,
            'sinifler'      => $sinifler,
        ]);
    }

    // ================================================================
    // 3. ÖĞRENCİ DETAY & GÖRÜŞME CRM (/panel/bursluluk/ogrenci/{id})
    // ================================================================
    public function show(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $id = (int) ($params['id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM students WHERE id = ?");
        $st->execute([$id]);
        $student = $st->fetch();

        if (!$student) {
            $this->flash('error', 'Bursluluk öğrencisi bulunamadı.');
            $this->redirect('/panel/bursluluk/ara');
        }

        $histStmt = $pdo->prepare("SELECT * FROM interviews WHERE student_id = ? ORDER BY created_at DESC");
        $histStmt->execute([$id]);
        $allInterviews = $histStmt->fetchAll();

        $notlarListesi = [];
        $islemLoglari  = [];
        foreach ($allInterviews as $row) {
            $n = (string) ($row['note'] ?? '');
            if (
                str_contains($n, 'Değişiklikler:') ||
                str_contains($n, 'Fiyat Değişimi') ||
                str_contains($n, 'KAYDEDİLDİ') ||
                str_contains($n, 'KESİN KAYDA AKTARILDI') ||
                str_contains($n, 'İPTAL EDİLDİ')
            ) {
                $islemLoglari[] = $row;
            } else {
                $notlarListesi[] = $row;
            }
        }

        $dersler  = json_decode((string) ($student['dersler'] ?? '{}'), true) ?: [];
        $rawTotal = (float) $student['kis_ucreti'] + (float) $student['yaz_ucreti'] + (float) $student['yayin_ucreti'];

        // Eşleşmiş online bursluluk başvurusu varsa getir (ana DB)
        $matchedApp = null;
        try {
            $mainDb = Database::getInstance()->getConnection();
            if ($this->bursApplicationsTableExists($mainDb)) {
                $appStmt = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE matched_burs_student_id = ? ORDER BY id DESC LIMIT 1");
                $appStmt->execute([$id]);
                $matchedApp = $appStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        } catch (Throwable $ignore) {
            $matchedApp = null;
        }

        $this->view('bursluluk/student_view', [
            'page_title'       => 'Bursluluk — ' . $student['ad_soyad'],
            'extra_css'        => $this->extraCss(),
            'burs_tab'         => 'search',
            'is_burs_admin'    => $this->isBursAdmin(),
            'can_modify'       => $this->canModifyInterview(),
            'can_convert'      => $this->canConvert(),
            's'                => $student,
            'rawTotal'         => $rawTotal,
            'dersler'          => $dersler,
            'notlarListesi'    => $notlarListesi,
            'islemLoglari'     => $islemLoglari,
            'talepSecenekleri' => self::TALEP_SECENEKLERI,
            'matchedApp'       => $matchedApp,
        ]);
    }

    public function handleAction(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();
        if ((string) ($_POST['action'] ?? 'save') === 'unregister') {
            $this->requireBursPermission('bursluluk_delete', self::ACTION_ROLES);
        }

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $id = (int) ($params['id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM students WHERE id = ?");
        $st->execute([$id]);
        $s = $st->fetch();

        if (!$s) {
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/bursluluk/ara');
        }

        $user        = Auth::user();
        $teacherName = trim((string) ($user['full_name'] ?? 'Sistem'));
        $teacherId   = (int) ($user['id'] ?? 0);
        $action      = (string) ($_POST['action'] ?? 'save');

        $kis   = (float) str_replace(['.', ' '], '', (string) ($_POST['kis_ucreti'] ?? $s['kis_ucreti']));
        $burs  = (float) ($_POST['burs_orani'] ?? $s['burs_orani']);
        $yaz   = (float) str_replace(['.', ' '], '', (string) ($_POST['yaz_ucreti'] ?? $s['yaz_ucreti']));
        $yayin = (float) str_replace(['.', ' '], '', (string) ($_POST['yayin_ucreti'] ?? $s['yayin_ucreti']));
        $talep = trim((string) ($_POST['talep_turu'] ?? ($s['talep_turu'] ?? '')));

        $uk  = $kis - ($kis * $burs / 100);
        $uh  = $uk + $yaz + $yayin;
        $uyh = $uk + $yayin;

        if ($action === 'seen') {
            $this->recordInterview($pdo, $id, $teacherId, $teacherName, 'Görüşüldü (Bilgi Amaçlı)');
            $pdo->prepare(
                "UPDATE students
                 SET kis_ucreti=?, burs_orani=?, ucret_kis=?, yaz_ucreti=?, yayin_ucreti=?,
                     ucret_hepsi=?, ucret_yaz_haric=?, talep_turu=?, goruldu=1
                 WHERE id=?"
            )->execute([$kis, $burs, $uk, $yaz, $yayin, $uh, $uyh, $talep !== '' ? $talep : null, $id]);

            $this->flash('success', 'Görüşme kaydı eklendi.');
        } elseif ($action === 'register') {
            $kUcret = (float) str_replace(['.', ' '], '', (string) ($_POST['kayit_ucreti'] ?? '0'));
            $kTuru  = trim((string) ($_POST['kayit_turu'] ?? ''));
            $kNot   = trim((string) ($_POST['new_note'] ?? ''));

            $logNot = "🎉 ÖĞRENCİ KAYDEDİLDİ! [Tür: {$kTuru}] - [Ücret: " . number_format($kUcret, 0, '', '.') . " TL]";
            if ($kNot !== '') {
                $logNot .= " - Not: {$kNot}";
            }

            $this->recordInterview($pdo, $id, $teacherId, $teacherName, $logNot);
            $pdo->prepare("UPDATE students SET kayit_durumu=1, kayit_ucreti=?, kayit_turu=?, goruldu=1 WHERE id=?")
                ->execute([$kUcret, $kTuru, $id]);

            if (class_exists('AuditService')) {
                AuditService::log(
                    'BURSLULUK_REGISTER',
                    'bursluluk',
                    'bursluluk_student',
                    $id,
                    [
                        'kayit_durumu' => (int) ($s['kayit_durumu'] ?? 0),
                        'kayit_ucreti' => (float) ($s['kayit_ucreti'] ?? 0),
                        'kayit_turu'   => $s['kayit_turu'] ?? null,
                    ],
                    [
                        'ad_soyad'     => $s['ad_soyad'],
                        'sinif'        => $s['sinif'],
                        'kayit_durumu' => 1,
                        'kayit_ucreti' => $kUcret,
                        'kayit_turu'   => $kTuru,
                    ]
                );
            }

            $this->flash('success', 'Tebrikler! Öğrenci kaydı başarıyla oluşturuldu.');
        } elseif ($action === 'unregister') {
            $this->recordInterview($pdo, $id, $teacherId, $teacherName, '❌ ÖĞRENCİ KAYDI İPTAL EDİLDİ');
            $pdo->prepare("UPDATE students SET kayit_durumu=0, kayit_ucreti=0, kayit_turu=NULL WHERE id=?")
                ->execute([$id]);

            if (class_exists('AuditService')) {
                AuditService::log(
                    'BURSLULUK_UNREGISTER',
                    'bursluluk',
                    'bursluluk_student',
                    $id,
                    [
                        'ad_soyad'     => $s['ad_soyad'],
                        'sinif'        => $s['sinif'],
                        'kayit_durumu' => (int) ($s['kayit_durumu'] ?? 0),
                        'kayit_ucreti' => (float) ($s['kayit_ucreti'] ?? 0),
                        'kayit_turu'   => $s['kayit_turu'] ?? null,
                    ],
                    [
                        'kayit_durumu' => 0,
                        'kayit_ucreti' => 0,
                        'kayit_turu'   => null,
                    ]
                );
            }

            $this->flash('info', 'Öğrencinin kaydı başarıyla iptal edildi.');
        } elseif ($action === 'save') {
            $changes = [];
            if ((string) ($s['talep_turu'] ?? '') !== $talep) {
                $changes[] = 'Talep: ' . (($s['talep_turu'] ?? '') ?: 'Belirsiz') . ' -> ' . ($talep ?: 'Belirsiz');
            }
            $eskiKis = (float) $s['kis_ucreti'];
            if (abs($eskiKis - $kis) > 0.01) {
                $changes[] = 'Kış Ücreti: ' . number_format($eskiKis, 0, '', '.') . ' -> ' . number_format($kis, 0, '', '.');
            }
            $eskiBurs = (float) $s['burs_orani'];
            if (abs($eskiBurs - $burs) > 0.01) {
                $changes[] = 'Burs Oranı: %' . $eskiBurs . ' -> %' . $burs;
            }
            $eskiYaz = (float) $s['yaz_ucreti'];
            if (abs($eskiYaz - $yaz) > 0.01) {
                $changes[] = 'Yaz Ücreti: ' . number_format($eskiYaz, 0, '', '.') . ' -> ' . number_format($yaz, 0, '', '.');
            }
            $eskiYayin = (float) $s['yayin_ucreti'];
            if (abs($eskiYayin - $yayin) > 0.01) {
                $changes[] = 'Yayın Ücreti: ' . number_format($eskiYayin, 0, '', '.') . ' -> ' . number_format($yayin, 0, '', '.');
            }

            $yeniNot = trim((string) ($_POST['new_note'] ?? ''));

            if (empty($changes) && $yeniNot === '') {
                $this->flash('info', 'Herhangi bir değişiklik yapılmadı.');
            } else {
                if (!empty($changes)) {
                    $this->recordInterview($pdo, $id, $teacherId, $teacherName, 'Değişiklikler: ' . implode(', ', $changes));
                }
                if ($yeniNot !== '') {
                    $this->recordInterview($pdo, $id, $teacherId, $teacherName, $yeniNot);
                }
                $pdo->prepare(
                    "UPDATE students
                     SET kis_ucreti=?, burs_orani=?, ucret_kis=?, yaz_ucreti=?, yayin_ucreti=?,
                         ucret_hepsi=?, ucret_yaz_haric=?, talep_turu=?, goruldu=1
                     WHERE id=?"
                )->execute([$kis, $burs, $uk, $yaz, $yayin, $uh, $uyh, $talep !== '' ? $talep : null, $id]);

                if (class_exists('AuditService')) {
                    AuditService::log(
                        'BURSLULUK_UPDATE',
                        'bursluluk',
                        'bursluluk_student',
                        $id,
                        [
                            'kis_ucreti'   => (float) $s['kis_ucreti'],
                            'burs_orani'   => (float) $s['burs_orani'],
                            'yaz_ucreti'   => (float) $s['yaz_ucreti'],
                            'yayin_ucreti' => (float) $s['yayin_ucreti'],
                            'ucret_hepsi'  => (float) $s['ucret_hepsi'],
                            'talep_turu'   => $s['talep_turu'] ?? null,
                        ],
                        [
                            'ad_soyad'     => $s['ad_soyad'],
                            'sinif'        => $s['sinif'],
                            'kis_ucreti'   => $kis,
                            'burs_orani'   => $burs,
                            'yaz_ucreti'   => $yaz,
                            'yayin_ucreti' => $yayin,
                            'ucret_hepsi'  => $uh,
                            'talep_turu'   => $talep !== '' ? $talep : null,
                            'has_note'     => $yeniNot !== '',
                        ]
                    );
                }

                $this->flash('success', 'Değişiklikler kaydedildi.');
            }
        }

        $this->redirect('/panel/bursluluk/ogrenci/' . $id);
    }

    // ================================================================
    // 4. RAPORLAR (/panel/bursluluk/raporlar)
    // ================================================================
    public function reports(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $tab           = (string) ($_GET['tab'] ?? 'all');
        $tname         = trim((string) ($_GET['tname'] ?? ''));
        $selectedSinif = trim((string) ($_GET['sinif'] ?? ''));

        $allowedTabs = ['all', 'contacted', 'uncontacted', 'my_contacts', 'registered', 'teachers', 'teacher_detail'];
        if (!in_array($tab, $allowedTabs, true)) {
            $tab = 'all';
        }

        $sinifler = $pdo->query("SELECT DISTINCT sinif FROM students ORDER BY sinif")->fetchAll(PDO::FETCH_COLUMN);

        $students    = [];
        $teachers    = [];
        $reportTitle = 'Tüm Öğrenciler';
        $user        = Auth::user();
        $userId      = (int) ($user['id'] ?? 0);
        $teacherName = trim((string) ($user['full_name'] ?? ''));

        if ($tab === 'all') {
            $reportTitle = 'Tüm Öğrenciler';
            $sql         = "SELECT * FROM students WHERE 1=1";
            $qParams     = [];
            if ($selectedSinif !== '') {
                $sql .= " AND sinif = ?";
                $qParams[] = $selectedSinif;
                $reportTitle .= " ({$selectedSinif})";
            }
            $sql .= " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($qParams);
            $students = $stmt->fetchAll();
        } elseif ($tab === 'contacted') {
            $reportTitle = 'Görüşülen Öğrenciler';
            $sql         = "SELECT * FROM students WHERE goruldu = 1";
            $qParams     = [];
            if ($selectedSinif !== '') {
                $sql .= " AND sinif = ?";
                $qParams[] = $selectedSinif;
                $reportTitle .= " ({$selectedSinif})";
            }
            $sql .= " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($qParams);
            $students = $stmt->fetchAll();
        } elseif ($tab === 'uncontacted') {
            $reportTitle = 'Henüz Görüşülmeyen Öğrenciler';
            $sql         = "SELECT * FROM students WHERE (goruldu = 0 OR goruldu IS NULL)";
            $qParams     = [];
            if ($selectedSinif !== '') {
                $sql .= " AND sinif = ?";
                $qParams[] = $selectedSinif;
                $reportTitle .= " ({$selectedSinif})";
            }
            $sql .= " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($qParams);
            $students = $stmt->fetchAll();
        } elseif ($tab === 'registered') {
            $reportTitle = 'Kayıt Olan Öğrenciler';
            $sql         = "SELECT * FROM students WHERE kayit_durumu = 1";
            $qParams     = [];
            if ($selectedSinif !== '') {
                $sql .= " AND sinif = ?";
                $qParams[] = $selectedSinif;
                $reportTitle .= " ({$selectedSinif})";
            }
            $sql .= " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($qParams);
            $students = $stmt->fetchAll();
        } elseif ($tab === 'my_contacts') {
            $reportTitle = 'Kendi Görüştüğüm Öğrenciler';
            $sql = "
                SELECT s.*
                FROM students s
                JOIN (
                    SELECT student_id, MAX(created_at) AS last_contact
                    FROM interviews
                    WHERE user_id = ? OR (teacher_name <> '' AND teacher_name = ?)
                    GROUP BY student_id
                ) agg ON agg.student_id = s.id
                WHERE 1=1
            ";
            $qParams = [$userId, $teacherName];
            if ($selectedSinif !== '') {
                $sql .= " AND s.sinif = ?";
                $qParams[] = $selectedSinif;
                $reportTitle .= " ({$selectedSinif})";
            }
            $sql .= " ORDER BY agg.last_contact DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($qParams);
            $students = $stmt->fetchAll();
        } elseif ($tab === 'teachers') {
            $reportTitle = 'Öğretmen Görüşme Analizi';
            $sql = "
                SELECT i.teacher_name, COUNT(DISTINCT i.student_id) AS total_contact
                FROM interviews i
                JOIN students s ON i.student_id = s.id
                WHERE 1=1
            ";
            $qParams = [];
            if ($selectedSinif !== '') {
                $sql .= " AND s.sinif = ?";
                $qParams[] = $selectedSinif;
                $reportTitle .= " ({$selectedSinif})";
            }
            $sql .= " GROUP BY i.teacher_name ORDER BY total_contact DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($qParams);
            $teachers = $stmt->fetchAll();
        } elseif ($tab === 'teacher_detail') {
            $reportTitle = ($tname !== '' ? $tname : 'Sistem/İsimsiz') . ' Tarafından Görüşülen Öğrenciler';
            $sql = "
                SELECT s.*
                FROM students s
                JOIN (
                    SELECT student_id, MAX(created_at) AS last_contact
                    FROM interviews
                    WHERE teacher_name = ?
                    GROUP BY student_id
                ) agg ON agg.student_id = s.id
                WHERE 1=1
            ";
            $qParams = [$tname];
            if ($selectedSinif !== '') {
                $sql .= " AND s.sinif = ?";
                $qParams[] = $selectedSinif;
                $reportTitle .= " ({$selectedSinif})";
            }
            $sql .= " ORDER BY agg.last_contact DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($qParams);
            $students = $stmt->fetchAll();
        }

        $this->view('bursluluk/reports', [
            'page_title'    => 'Bursluluk — Raporlar',
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'reports',
            'is_burs_admin' => $this->isBursAdmin(),
            'tab'           => $tab,
            'tname'         => $tname,
            'selectedSinif' => $selectedSinif,
            'sinifler'      => $sinifler,
            'students'      => $students,
            'teachers'      => $teachers,
            'reportTitle'   => $reportTitle,
        ]);
    }

    // ================================================================
    // 5. ÖĞRENCİ LİSTESİ & TOPLU FİYAT (/panel/bursluluk/ogrenciler)
    // ================================================================
    public function students(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $sinif  = trim((string) ($_GET['sinif'] ?? ''));
        $search = trim((string) ($_GET['q'] ?? ''));

        $where   = '1=1';
        $qParams = [];
        if ($sinif !== '') {
            $where    .= ' AND sinif = ?';
            $qParams[] = $sinif;
        }
        if ($search !== '') {
            $where    .= ' AND ad_soyad LIKE ?';
            $qParams[] = '%' . $search . '%';
        }

        $st = $pdo->prepare("SELECT * FROM students WHERE {$where} ORDER BY sira, ad_soyad");
        $st->execute($qParams);
        $students = $st->fetchAll();

        $sinifler = $pdo->query("SELECT DISTINCT sinif FROM students ORDER BY sinif")->fetchAll(PDO::FETCH_COLUMN);

        $this->view('bursluluk/students', [
            'page_title'    => 'Bursluluk — Öğrenci Listesi',
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'students',
            'is_burs_admin' => $this->isBursAdmin(),
            'sinif'         => $sinif,
            'search'        => $search,
            'students'      => $students,
            'sinifler'      => $sinifler,
        ]);
    }

    public function bulkUpdatePrices(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $rawIds = $_POST['ids'] ?? [];
        $ids    = array_values(array_filter(array_map('intval', is_array($rawIds) ? $rawIds : []), fn($v) => $v > 0));
        $sinif  = trim((string) ($_POST['sinif'] ?? ''));

        if (empty($ids)) {
            $this->flash('error', 'Lütfen en az bir öğrenci seçin.');
            $this->redirect('/panel/bursluluk/ogrenciler' . ($sinif !== '' ? '?sinif=' . urlencode($sinif) : ''));
        }

        $kis   = (float) ($_POST['kis_ucreti'] ?? 0);
        $burs  = (float) ($_POST['burs_orani'] ?? 0);
        $yaz   = (float) ($_POST['yaz_ucreti'] ?? 0);
        $yayin = (float) ($_POST['yayin_ucreti'] ?? 0);
        $uk    = $kis - ($kis * $burs / 100);
        $uh    = $uk + $yaz + $yayin;
        $uyh   = $uk + $yayin;

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("
            UPDATE students
            SET kis_ucreti = ?, burs_orani = ?, ucret_kis = ?,
                yaz_ucreti = ?, yayin_ucreti = ?, ucret_hepsi = ?, ucret_yaz_haric = ?
            WHERE id IN ({$placeholders})
        ");
        $stmt->execute(array_merge([$kis, $burs, $uk, $yaz, $yayin, $uh, $uyh], $ids));

        if (class_exists('AuditService')) {
            AuditService::log(
                'BURSLULUK_BULK_PRICE',
                'bursluluk',
                'bursluluk_student',
                null,
                null,
                [
                    'student_ids'  => $ids,
                    'count'        => count($ids),
                    'sinif'        => $sinif !== '' ? $sinif : null,
                    'kis_ucreti'   => $kis,
                    'burs_orani'   => $burs,
                    'yaz_ucreti'   => $yaz,
                    'yayin_ucreti' => $yayin,
                    'ucret_hepsi'  => $uh,
                ]
            );
        }

        $this->flash('success', count($ids) . ' öğrencinin fiyatları güncellendi.');
        $this->redirect('/panel/bursluluk/ogrenciler' . ($sinif !== '' ? '?sinif=' . urlencode($sinif) : ''));
    }

    // ================================================================
    // 6. ADMİN ÖĞRENCİ DÜZENLEME (/panel/bursluluk/ogrenci/{id}/duzenle)
    // ================================================================
    public function edit(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $id = (int) ($params['id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM students WHERE id = ?");
        $st->execute([$id]);
        $student = $st->fetch();

        if (!$student) {
            $this->flash('error', 'Öğrenci bulunamadı.');
            $this->redirect('/panel/bursluluk/ogrenciler');
        }

        $dersler = json_decode((string) ($student['dersler'] ?? '{}'), true) ?: [];

        $this->view('bursluluk/student_edit', [
            'page_title'    => 'Bursluluk Düzenle — ' . $student['ad_soyad'],
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'students',
            'is_burs_admin' => $this->isBursAdmin(),
            's'             => $student,
            'dersler'       => $dersler,
        ]);
    }

    public function update(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $id = (int) ($params['id'] ?? 0);

        $kis     = (float) ($_POST['kis_ucreti'] ?? 0);
        $burs    = (float) ($_POST['burs_orani'] ?? 0);
        $yaz     = (float) ($_POST['yaz_ucreti'] ?? 0);
        $yayin   = (float) ($_POST['yayin_ucreti'] ?? 0);
        $uk      = $kis - ($kis * $burs / 100);
        $uh      = $uk + $yaz + $yayin;
        $uyh     = $uk + $yayin;
        $goruldu = isset($_POST['goruldu']) ? 1 : 0;
        $detay   = trim((string) ($_POST['detay'] ?? ''));
        $teklif  = trim((string) ($_POST['teklif'] ?? ''));

        $oldStmt = $pdo->prepare("
            SELECT ad_soyad, sinif, kis_ucreti, burs_orani, yaz_ucreti, yayin_ucreti,
                   ucret_hepsi, goruldu, detay, teklif
            FROM students WHERE id = ? LIMIT 1
        ");
        $oldStmt->execute([$id]);
        $oldStudent = $oldStmt->fetch() ?: null;

        $pdo->prepare(
            "UPDATE students
             SET kis_ucreti=?, burs_orani=?, ucret_kis=?, yaz_ucreti=?, yayin_ucreti=?,
                 ucret_hepsi=?, ucret_yaz_haric=?, goruldu=?, detay=?, teklif=?
             WHERE id=?"
        )->execute([$kis, $burs, $uk, $yaz, $yayin, $uh, $uyh, $goruldu, $detay, $teklif, $id]);

        if (class_exists('AuditService')) {
            AuditService::log(
                'BURSLULUK_ADMIN_UPDATE',
                'bursluluk',
                'bursluluk_student',
                $id,
                $oldStudent,
                [
                    'kis_ucreti'   => $kis,
                    'burs_orani'   => $burs,
                    'yaz_ucreti'   => $yaz,
                    'yayin_ucreti' => $yayin,
                    'ucret_hepsi'  => $uh,
                    'goruldu'      => $goruldu,
                    'detay'        => $detay,
                    'teklif'       => $teklif,
                ]
            );
        }

        $this->flash('success', 'Öğrenci bilgileri kaydedildi.');
        $this->redirect('/panel/bursluluk/ogrenci/' . $id . '/duzenle');
    }

    // ================================================================
    // 7. EXCEL YÜKLE (/panel/bursluluk/excel-yukle)
    // ================================================================
    public function importForm(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_import', self::ADMIN_ROLES);

        $this->view('bursluluk/import', [
            'page_title'    => 'Bursluluk — Excel Yükle',
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'import',
            'is_burs_admin' => $this->isBursAdmin(),
        ]);
    }

    public function importUpload(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_import', self::ADMIN_ROLES);
        CSRF::verifyOrFail();
        if (isset($_POST['clear_first'])) {
            $this->requireBursPermission('bursluluk_delete', self::ADMIN_ROLES);
        }

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $sinif      = trim((string) ($_POST['sinif'] ?? ''));
        $clearFirst = isset($_POST['clear_first']);
        $file       = $_FILES['excel'] ?? null;

        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            $this->flash('error', 'Dosya yükleme hatası! Kod: ' . $code);
            $this->redirect('/panel/bursluluk/excel-yukle');
        }

        if ($sinif === '') {
            $this->flash('error', 'Lütfen sınıf seçin!');
            $this->redirect('/panel/bursluluk/excel-yukle');
        }

        try {
            $allSheets = $this->readXlsx($file['tmp_name']);

            $sheetRows = null;
            foreach ($allSheets as $sName => $rows) {
                if ($this->normalizeHeader($sName) === $this->normalizeHeader($sinif)) {
                    $sheetRows = $rows;
                    break;
                }
            }
            if ($sheetRows === null && !empty($allSheets)) {
                $sheetRows = array_values($allSheets)[0];
            }
            if (empty($sheetRows)) {
                throw new RuntimeException('Excel sayfası boş.');
            }

            $headerIdx = null;
            $rawHeader = [];
            foreach ($sheetRows as $i => $row) {
                foreach ($row as $val) {
                    if (stripos((string) $val, 'AD VE SOYAD') !== false) {
                        $headerIdx = $i;
                        $rawHeader = $row;
                        break 2;
                    }
                }
            }
            if ($headerIdx === null) {
                throw new RuntimeException('"AD VE SOYAD" başlığı bulunamadı. Şablon Excel\'i kullanın.');
            }

            $maxCol = !empty($rawHeader) ? max(array_keys($rawHeader)) + 1 : 0;
            $hdr    = [];
            for ($ci = 0; $ci < $maxCol; $ci++) {
                $hdr[$ci] = $this->normalizeHeader((string) ($rawHeader[$ci] ?? ''));
            }

            $colMap = [];
            foreach ($hdr as $ci => $h) {
                if (!isset($colMap[$h])) {
                    $colMap[$h] = $ci;
                }
            }

            $dersListesi  = self::SINIF_DERSLER_IMPORT[$sinif] ?? [];
            $dersKolonlar = [];
            foreach ($dersListesi as $ders) {
                $dD = null;
                $dY = null;
                $dN = null;
                foreach ($hdr as $ci => $h) {
                    if ($dD === null && str_contains($h, $ders) && str_contains($h, 'DOGRU')) $dD = $ci;
                    if ($dY === null && str_contains($h, $ders) && str_contains($h, 'YANLIS')) $dY = $ci;
                    if ($dN === null && str_contains($h, $ders) && str_contains($h, 'NET')) $dN = $ci;
                }
                if ($dD !== null || $dY !== null || $dN !== null) {
                    $dersKolonlar[$ders] = ['dogru' => $dD, 'yanlis' => $dY, 'net' => $dN];
                }
            }

            $topDogruCol = null;
            $topYanlisCol = null;
            $topNetCol = null;
            foreach ($hdr as $ci => $h) {
                if (str_contains($h, 'TOPLAM')) {
                    if (str_contains($h, 'DOGRU')) $topDogruCol = $ci;
                    elseif (str_contains($h, 'YANLIS')) $topYanlisCol = $ci;
                    elseif (str_contains($h, 'NET')) $topNetCol = $ci;
                }
            }

            $kisCol = null;
            $bursCol = null;
            $yazCol = null;
            $yayinCol = null;
            foreach ($hdr as $ci => $h) {
                if ($h === 'KIS' || $h === 'KIS UCRETI') $kisCol = $ci;
                if ($h === 'BURS%') $bursCol = $ci;
                if ($h === 'YAZ' || $h === 'YAZ UCRETI') $yazCol = $ci;
                if ($h === 'YAYIN' || $h === 'YAYIN UCRETI') $yayinCol = $ci;
            }

            if ($clearFirst) {
                $pdo->prepare("DELETE FROM students WHERE sinif = ?")->execute([$sinif]);
            }

            $stmt = $pdo->prepare("
                INSERT INTO students
                  (sinif, sira, ad_soyad, telefon, dersler,
                   toplam_dogru, toplam_yanlis, toplam_net,
                   kis_ucreti, burs_orani, ucret_kis,
                   yaz_ucreti, yayin_ucreti, ucret_hepsi, ucret_yaz_haric,
                   teklif, detay, goruldu)
                VALUES
                  (?, ?, ?, ?, ?,
                   ?, ?, ?,
                   ?, ?, ?,
                   ?, ?, ?, ?,
                   ?, ?, ?)
            ");

            $siraNo   = 0;
            $imported = 0;
            $rowCount = count($sheetRows);

            for ($ri = $headerIdx + 1; $ri < $rowCount; $ri++) {
                $row     = $sheetRows[$ri];
                $adIdx   = $colMap['AD VE SOYAD'] ?? null;
                $adSoyad = trim((string) ($row[$adIdx] ?? ''));
                if ($adSoyad === '' || strtoupper($adSoyad) === 'AD VE SOYAD') {
                    continue;
                }
                $siraNo++;

                $sira    = $siraNo;
                $siraIdx = $colMap['SIRALAMA'] ?? $colMap['SIRA'] ?? $colMap['NO'] ?? 0;
                $sv      = $row[$siraIdx] ?? '';
                if (is_numeric($sv) && (float) $sv > 0) {
                    $sira = (int) $sv;
                }

                $telIdx = null;
                foreach (['TELEFON', 'TEL', 'TELEOFN'] as $tk) {
                    if (isset($colMap[$tk])) {
                        $telIdx = $colMap[$tk];
                        break;
                    }
                }
                $tel = $telIdx !== null ? (string) ($row[$telIdx] ?? '') : '';

                $dersData = [];
                foreach ($dersListesi as $ders) {
                    $kol = $dersKolonlar[$ders] ?? ['dogru' => null, 'yanlis' => null, 'net' => null];
                    $d   = $kol['dogru'] !== null ? (float) ($row[$kol['dogru']] ?? 0) : 0;
                    $y   = $kol['yanlis'] !== null ? (float) ($row[$kol['yanlis']] ?? 0) : 0;
                    $n   = $kol['net'] !== null ? (float) ($row[$kol['net']] ?? 0) : round($d - ($y / 3), 2);
                    $dersData[$ders] = ['dogru' => (int) $d, 'yanlis' => (int) $y, 'net' => $n];
                }

                $topD = ($topDogruCol !== null && isset($row[$topDogruCol]))
                    ? (int) $row[$topDogruCol]
                    : (int) array_sum(array_column($dersData, 'dogru'));
                $topY = ($topYanlisCol !== null && isset($row[$topYanlisCol]))
                    ? (int) $row[$topYanlisCol]
                    : (int) array_sum(array_column($dersData, 'yanlis'));
                $topN = ($topNetCol !== null && isset($row[$topNetCol]))
                    ? (float) $row[$topNetCol]
                    : (float) array_sum(array_column($dersData, 'net'));

                $kis   = $kisCol !== null ? (float) ($row[$kisCol] ?? 0) : 0;
                $burs  = $bursCol !== null ? (float) ($row[$bursCol] ?? 0) : 0;
                $yaz   = $yazCol !== null ? (float) ($row[$yazCol] ?? 0) : 0;
                $yayin = $yayinCol !== null ? (float) ($row[$yayinCol] ?? 0) : 0;
                $uk    = $kis - ($kis * $burs / 100);
                $uh    = $uk + $yaz + $yayin;
                $uyh   = $uk + $yayin;

                $teklifIdx = $colMap['TEKLIF'] ?? null;
                $detayIdx  = $colMap['DETAY'] ?? null;
                $teklif    = $teklifIdx !== null ? (string) ($row[$teklifIdx] ?? '') : '';
                $detay     = $detayIdx !== null ? (string) ($row[$detayIdx] ?? '') : '';

                $goruldu = 0;
                $aVal    = $row[0] ?? '';
                if ($aVal === '1' || strtolower((string) $aVal) === 'true') {
                    $goruldu = 1;
                }

                $stmt->execute([
                    $sinif, $sira, $adSoyad, $tel,
                    json_encode($dersData, JSON_UNESCAPED_UNICODE),
                    $topD, $topY, round($topN, 2),
                    $kis, $burs, round($uk, 2),
                    $yaz, $yayin, round($uh, 2), round($uyh, 2),
                    $teklif, $detay, $goruldu,
                ]);
                $imported++;
            }

            if (class_exists('AuditService')) {
                AuditService::log(
                    'BURSLULUK_IMPORT',
                    'bursluluk',
                    'bursluluk_import',
                    null,
                    null,
                    [
                        'sinif'       => $sinif,
                        'clear_first' => $clearFirst,
                        'imported'    => $imported,
                        'file_name'   => $file['name'] ?? null,
                    ]
                );
            }

            $this->flash('success', $imported . ' öğrenci başarıyla yüklendi.');
        } catch (Throwable $e) {
            $this->flash('error', 'Hata: ' . $e->getMessage());
        }

        $this->redirect('/panel/bursluluk/excel-yukle');
    }

    // ================================================================
    // 8. ŞABLON EXCEL İNDİR (/panel/bursluluk/sablon-indir?sinif=...)
    // ================================================================
    public function downloadTemplate(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_import', self::ADMIN_ROLES);

        $sinif   = (string) ($_GET['sinif'] ?? '9.SINIF');
        $dersler = self::SINIF_DERSLER_TEMPLATE[$sinif] ?? self::SINIF_DERSLER_TEMPLATE['9.SINIF'];
        if (!isset(self::SINIF_DERSLER_TEMPLATE[$sinif])) {
            $sinif = '9.SINIF';
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="' . htmlspecialchars($sinif, ENT_XML1, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets>
</workbook>';

        $strings = [];
        $addStr  = static function (string $str) use (&$strings): int {
            $idx = array_search($str, $strings, true);
            if ($idx === false) {
                $strings[] = $str;
                return count($strings) - 1;
            }
            return (int) $idx;
        };

        $idxSira  = $addStr('Sıralama');
        $idxAd    = $addStr('AD VE SOYAD');
        $idxSinif = $addStr('SINIF');
        $idxTel   = $addStr('TELEFON');

        $dersHeaders = [];
        foreach ($dersler as $key => $label) {
            $dersHeaders[$key] = [
                'dogru'  => $addStr($label . ' DOĞRU'),
                'yanlis' => $addStr($label . ' YANLIŞ'),
                'net'    => $addStr($label . ' Net'),
            ];
        }

        $idxTopD   = $addStr('Toplam DOĞRU');
        $idxTopY   = $addStr('Toplam YANLIŞ');
        $idxTopN   = $addStr('Toplam Net');
        $idxKis    = $addStr('KIŞ');
        $idxBurs   = $addStr('BURS%');
        $idxUcretK = $addStr('KIŞ-BURS ÜCRETİ');
        $idxYaz    = $addStr('YAZ');
        $idxYayin  = $addStr('YAYIN');
        $idxKisY   = $addStr('KIŞ+YAYIN');
        $idxTop    = $addStr('GENEL TOPLAM');
        $idxTek    = $addStr('TEKLİF');
        $idxDet    = $addStr('DETAY');
        $idxOrn1   = $addStr('ÖRNEK ÖĞRENCİ');
        $idxSinifV = $addStr($sinif);

        $ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($strings) . '" uniqueCount="' . count($strings) . '">';
        foreach ($strings as $s) {
            $ssXml .= '<si><t xml:space="preserve">' . htmlspecialchars($s, ENT_XML1, 'UTF-8') . '</t></si>';
        }
        $ssXml .= '</sst>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="4">
  <font><sz val="10"/><name val="Arial"/></font>
  <font><sz val="10"/><b/><color rgb="FFFFFFFF"/><name val="Arial"/></font>
  <font><sz val="10"/><b/><color rgb="FF1565C0"/><name val="Arial"/></font>
  <font><sz val="10"/><b/><name val="Arial"/></font>
</fonts>
<fills count="10">
  <fill><patternFill patternType="none"/></fill>
  <fill><patternFill patternType="gray125"/></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FF0D1B4B"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FF1B5E20"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FFB71C1C"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FF1565C0"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FF4A148C"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FFE65100"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FF2E7D32"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFD"/></patternFill></fill>
</fills>
<borders count="2">
  <border><left/><right/><top/><bottom/><diagonal/></border>
  <border><left style="thin"><color rgb="FFCCCCCC"/></left><right style="thin"><color rgb="FFCCCCCC"/></right><top style="thin"><color rgb="FFCCCCCC"/></top><bottom style="thin"><color rgb="FFCCCCCC"/></bottom><diagonal/></border>
</borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="10">
  <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="0" fontId="1" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="0" fontId="1" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="0" fontId="1" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="0" fontId="1" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="0" fontId="1" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  <xf numFmtId="2" fontId="3" fillId="9" borderId="1" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center"/></xf>
  <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"><alignment horizontal="left" vertical="center"/></xf>
</cellXfs>
</styleSheet>';

        $colLetter = static function (int $n): string {
            $s = '';
            $n++;
            while ($n > 0) {
                $n--;
                $s = chr(65 + ($n % 26)) . $s;
                $n = intdiv($n, 26);
            }
            return $s;
        };

        $sharedCell = static fn(int $c, int $r, int $sIdx, int $st): string =>
            '<c r="' . $colLetter($c) . $r . '" t="s" s="' . $st . '"><v>' . $sIdx . '</v></c>';
        $numCell = static fn(int $c, int $r, int|float $val, int $st = 0): string =>
            '<c r="' . $colLetter($c) . $r . '" s="' . $st . '"><v>' . $val . '</v></c>';
        $formulaCell = static fn(int $c, int $r, string $f, int $st = 0): string =>
            '<c r="' . $colLetter($c) . $r . '" s="' . $st . '"><f>' . htmlspecialchars($f, ENT_XML1, 'UTF-8') . '</f></c>';

        $cols = [
            ['hdr' => $idxSira,  'style' => 1, 'w' => 8],
            ['hdr' => $idxAd,    'style' => 1, 'w' => 22],
            ['hdr' => $idxSinif, 'style' => 1, 'w' => 10],
            ['hdr' => $idxTel,   'style' => 1, 'w' => 14],
        ];
        foreach ($dersler as $key => $label) {
            $cols[] = ['hdr' => $dersHeaders[$key]['dogru'],  'style' => 2, 'w' => 9];
            $cols[] = ['hdr' => $dersHeaders[$key]['yanlis'], 'style' => 3, 'w' => 9];
            $cols[] = ['hdr' => $dersHeaders[$key]['net'],    'style' => 4, 'w' => 9];
        }
        $cols[] = ['hdr' => $idxTopD,   'style' => 5, 'w' => 11];
        $cols[] = ['hdr' => $idxTopY,   'style' => 5, 'w' => 11];
        $cols[] = ['hdr' => $idxTopN,   'style' => 5, 'w' => 11];
        $cols[] = ['hdr' => $idxKis,    'style' => 6, 'w' => 11];
        $cols[] = ['hdr' => $idxBurs,   'style' => 7, 'w' => 8];
        $cols[] = ['hdr' => $idxUcretK, 'style' => 4, 'w' => 13];
        $cols[] = ['hdr' => $idxYaz,    'style' => 6, 'w' => 11];
        $cols[] = ['hdr' => $idxYayin,  'style' => 6, 'w' => 11];
        $cols[] = ['hdr' => $idxKisY,   'style' => 4, 'w' => 12];
        $cols[] = ['hdr' => $idxTop,    'style' => 7, 'w' => 14];
        $cols[] = ['hdr' => $idxTek,    'style' => 6, 'w' => 18];
        $cols[] = ['hdr' => $idxDet,    'style' => 6, 'w' => 22];

        $totalCols   = count($cols);
        $colWidthXml = '<cols>';
        foreach ($cols as $i => $col) {
            $colWidthXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $col['w'] . '" customWidth="1"/>';
        }
        $colWidthXml .= '</cols>';

        $row1 = '<row r="1" ht="36" customHeight="1">';
        foreach ($cols as $i => $col) {
            $row1 .= $sharedCell($i, 1, $col['hdr'], $col['style']);
        }
        $row1 .= '</row>';

        $r    = 2;
        $row2 = '<row r="2" ht="20">';
        $row2 .= $numCell(0, 2, 1, 8);
        $row2 .= $sharedCell(1, 2, $idxOrn1, 9);
        $row2 .= $sharedCell(2, 2, $idxSinifV, 8);

        $ci      = 4;
        $dogCols = [];
        $yanCols = [];
        $netCols = [];
        foreach ($dersler as $key => $label) {
            $dogCols[] = $ci;
            $row2 .= $numCell($ci, $r, 10, 8);
            $ci++;
            $yanCols[] = $ci;
            $row2 .= $numCell($ci, $r, 2, 8);
            $ci++;
            $netCols[] = $ci;
            $dL = $colLetter($ci - 2);
            $yL = $colLetter($ci - 1);
            $row2 .= $formulaCell($ci, $r, "{$dL}{$r}-({$yL}{$r}/3)", 8);
            $ci++;
        }

        $topDcols = implode('+', array_map(static fn($c) => $colLetter($c) . $r, $dogCols));
        $row2 .= $formulaCell($ci++, $r, $topDcols, 8);
        $topYcols = implode('+', array_map(static fn($c) => $colLetter($c) . $r, $yanCols));
        $row2 .= $formulaCell($ci++, $r, $topYcols, 8);
        $topNcols = implode('+', array_map(static fn($c) => $colLetter($c) . $r, $netCols));
        $row2 .= $formulaCell($ci++, $r, $topNcols, 8);

        $kisR = $ci;
        $row2 .= $numCell($ci++, $r, 60000, 8);
        $bursR = $ci;
        $row2 .= $numCell($ci++, $r, 50, 8);
        $kL = $colLetter($kisR);
        $bL = $colLetter($bursR);
        $ukR = $ci;
        $row2 .= $formulaCell($ci++, $r, "{$kL}{$r}-({$kL}{$r}/100*{$bL}{$r})", 8);
        $yazR = $ci;
        $row2 .= $numCell($ci++, $r, 30000, 8);
        $yayinR = $ci;
        $row2 .= $numCell($ci++, $r, 20000, 8);
        $ukL    = $colLetter($ukR);
        $yayinL = $colLetter($yayinR);
        $row2 .= $formulaCell($ci++, $r, "{$ukL}{$r}+{$yayinL}{$r}", 8);
        $yazL = $colLetter($yazR);
        $row2 .= $formulaCell($ci++, $r, "{$ukL}{$r}+{$yazL}{$r}+{$yayinL}{$r}", 8);
        $row2 .= '</row>';

        $row3 = '<row r="3" ht="20">' . $numCell(0, 3, 2, 8);
        for ($i = 1; $i < $totalCols; $i++) {
            $row3 .= '<c r="' . $colLetter($i) . '3" s="8"/>';
        }
        $row3 .= '</row>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<sheetViews><sheetView tabSelected="1" workbookViewId="0"><pane xSplit="4" ySplit="1" topLeftCell="E2" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>
' . $colWidthXml . '
<sheetData>
' . $row1 . '
' . $row2 . '
' . $row3 . '
</sheetData>
</worksheet>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'burs_xlsx_');
        $zip     = new ZipArchive();
        $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
        $zip->addFromString('xl/sharedStrings.xml', $ssXml);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $filename = $sinif . '_SABLON.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($tmpFile));
        header('Cache-Control: no-cache');
        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }

    // ================================================================
    // 9. SINIF ADI DÜZENLE (/panel/bursluluk/sinif-duzenle)
    // ================================================================
    public function classesForm(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $siniflar = $pdo->query("SELECT sinif, COUNT(*) AS sayi FROM students GROUP BY sinif ORDER BY sinif")->fetchAll();

        $this->view('bursluluk/classes', [
            'page_title'    => 'Bursluluk — Sınıf Adı Düzenle',
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'classes',
            'is_burs_admin' => $this->isBursAdmin(),
            'siniflar'      => $siniflar,
        ]);
    }

    public function renameClass(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $eski = trim((string) ($_POST['eski_ad'] ?? ''));
        $yeni = trim((string) ($_POST['yeni_ad'] ?? ''));

        if ($eski === '' || $yeni === '' || $eski === $yeni) {
            $this->flash('error', 'Geçerli bir eski ve yeni sınıf adı girin.');
            $this->redirect('/panel/bursluluk/sinif-duzenle');
        }

        $cStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE sinif = ?");
        $cStmt->execute([$eski]);
        $num = (int) $cStmt->fetchColumn();

        if ($num > 0) {
            $pdo->prepare("UPDATE students SET sinif = ? WHERE sinif = ?")->execute([$yeni, $eski]);
            if (class_exists('AuditService')) {
                AuditService::log(
                    'BURSLULUK_CLASS_RENAME',
                    'bursluluk',
                    'bursluluk_class',
                    null,
                    ['sinif' => $eski, 'student_count' => $num],
                    ['sinif' => $yeni, 'student_count' => $num]
                );
            }
            $this->flash('success', "{$num} öğrencinin sınıfı '{$eski}' yerine '{$yeni}' olarak güncellendi.");
        } else {
            $this->flash('error', "'{$eski}' adında bir sınıf bulunamadı.");
        }

        $this->redirect('/panel/bursluluk/sinif-duzenle');
    }

    // ================================================================
    // 10. KESİN KAYDA TEK TIK AKTARIM (/panel/bursluluk/ogrenci/{id}/kesin-kayit)
    // ================================================================
    public function convertForm(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_convert', self::CONVERT_ROLES);

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $id = (int) ($params['id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $student = $st->fetch();

        if (!$student) {
            $this->flash('error', 'Bursluluk öğrencisi bulunamadı.');
            $this->redirect('/panel/bursluluk/ara');
        }

        $mainDb = Database::getInstance()->getConnection();
        $classes = $mainDb->query("
            SELECT c.id, c.name, c.academic_year, c.capacity,
                   COUNT(ce.id) AS enrolled
            FROM classes c
            LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.left_at IS NULL
            WHERE c.is_active = 1
            GROUP BY c.id
            ORDER BY c.name
        ")->fetchAll();

        [$defaultFirstName, $defaultLastName] = $this->splitFullName((string) ($student['ad_soyad'] ?? ''));

        $rawTotal    = (float) ($student['kis_ucreti'] ?? 0)
                     + (float) ($student['yaz_ucreti'] ?? 0)
                     + (float) ($student['yayin_ucreti'] ?? 0);
        $ucretHepsi  = (float) ($student['ucret_hepsi'] ?? 0);
        $kayitUcreti = (float) ($student['kayit_ucreti'] ?? 0);

        if ($kayitUcreti > 0) {
            $defaultTotal    = $kayitUcreti;
            $defaultDiscount = 0.0;
        } elseif ($rawTotal > 0 && $ucretHepsi > 0 && $rawTotal >= $ucretHepsi) {
            $defaultTotal    = $rawTotal;
            $defaultDiscount = round($rawTotal - $ucretHepsi, 2);
        } else {
            $defaultTotal    = max(0.0, $ucretHepsi);
            $defaultDiscount = 0.0;
        }

        $defaultKayitTuru = trim((string) ($student['kayit_turu'] ?? ''));
        if ($defaultKayitTuru === '') {
            $talepMap = [
                'Yaz + Kış'            => 'YAZ+KIŞ',
                'Sadece Yaz'           => 'SADECE YAZ',
                'Sadece Kış'           => 'SADECE KIŞ',
                'Sadece Deneme Sınavı' => 'SADECE DENEME',
                'Sadece Yayın'         => 'SADECE YAYIN',
            ];
            $defaultKayitTuru = $talepMap[trim((string) ($student['talep_turu'] ?? ''))] ?? 'YAZ+KIŞ';
        }

        $defaults = [
            'first_name'            => $defaultFirstName,
            'last_name'             => $defaultLastName,
            'tc_no'                 => '',
            'phone'                 => preg_replace('/\D/', '', (string) ($student['telefon'] ?? '')),
            'class_id'              => 0,
            'guardian_first_name'   => '',
            'guardian_last_name'    => '',
            'guardian_phone'        => '',
            'guardian_relationship' => 'anne',
            'total_amount'          => $defaultTotal,
            'discount_amount'       => $defaultDiscount,
            'down_payment'          => 0,
            'installment_count'     => 1,
            'first_due_date'        => date('Y-m-d', strtotime('+1 month')),
            'kayit_turu'            => $defaultKayitTuru,
            'notes'                 => trim((string) ($student['teklif'] ?? '')),
        ];

        $this->view('bursluluk/convert_form', [
            'page_title'    => 'Kesin Kayda Aktar — ' . $student['ad_soyad'],
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'search',
            'is_burs_admin' => $this->isBursAdmin(),
            's'             => $student,
            'classes'       => $classes,
            'defaults'      => $defaults,
            'kayitTurleri'  => self::KAYIT_TURLERI,
            'activeTerm'    => TermController::activeTerm(),
            'errors'        => $_SESSION['form_errors'] ?? [],
            'old'           => $_SESSION['form_old'] ?? [],
        ]);
        unset($_SESSION['form_errors'], $_SESSION['form_old']);
    }

    public function convertSubmit(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_convert', self::CONVERT_ROLES);
        CSRF::verifyOrFail();

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $id = (int) ($params['id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $bursStudent = $st->fetch();

        if (!$bursStudent) {
            $this->flash('error', 'Bursluluk öğrencisi bulunamadı.');
            $this->redirect('/panel/bursluluk/ara');
        }

        $mainDb = Database::getInstance()->getConnection();

        $firstName        = trim((string) ($_POST['first_name'] ?? ''));
        $lastName         = trim((string) ($_POST['last_name'] ?? ''));
        $tcNo             = preg_replace('/\D/', '', trim((string) ($_POST['tc_no'] ?? '')));
        $phone            = preg_replace('/\D/', '', trim((string) ($_POST['phone'] ?? '')));
        $classId          = (int) ($_POST['class_id'] ?? 0);
        $guardianFirst    = trim((string) ($_POST['guardian_first_name'] ?? ''));
        $guardianLast     = trim((string) ($_POST['guardian_last_name'] ?? ''));
        $guardianPhone    = preg_replace('/\D/', '', trim((string) ($_POST['guardian_phone'] ?? '')));
        $guardianRelRaw   = trim((string) ($_POST['guardian_relationship'] ?? 'diger'));
        $allowedRels      = ['anne', 'baba', 'kardes', '1derece', '2derece', 'diger'];
        $guardianRel      = in_array($guardianRelRaw, $allowedRels, true) ? $guardianRelRaw : 'diger';

        $totalAmount      = $this->parseMoneyInput((string) ($_POST['total_amount'] ?? '0'));
        $discountAmount   = $this->parseMoneyInput((string) ($_POST['discount_amount'] ?? '0'));
        $downPayment      = $this->parseMoneyInput((string) ($_POST['down_payment'] ?? '0'));
        $installmentCount = (int) ($_POST['installment_count'] ?? 1);
        $firstDueDate     = trim((string) ($_POST['first_due_date'] ?? ''));
        $kayitTuru        = trim((string) ($_POST['kayit_turu'] ?? ''));
        $notes            = trim((string) ($_POST['notes'] ?? ''));

        $errors = [];
        if ($firstName === '') {
            $errors['first_name'] = 'Öğrenci adı zorunludur.';
        }
        if ($lastName === '') {
            $errors['last_name'] = 'Öğrenci soyadı zorunludur.';
        }
        if ($tcNo !== '') {
            if (!preg_match('/^\d{11}$/', $tcNo)) {
                $errors['tc_no'] = 'TC Kimlik No 11 haneli olmalıdır.';
            } else {
                $dupTc = $mainDb->prepare("SELECT id FROM users WHERE tc_no = ? LIMIT 1");
                $dupTc->execute([$tcNo]);
                if ($dupTc->fetch()) {
                    $errors['tc_no'] = 'Bu TC Kimlik No ana sistemde zaten kayıtlı.';
                }
            }
        }
        if ($totalAmount < 0) {
            $errors['total_amount'] = 'Toplam ücret negatif olamaz.';
        }
        if ($discountAmount < 0) {
            $errors['discount_amount'] = 'İndirim tutarı negatif olamaz.';
        } elseif ($discountAmount > $totalAmount) {
            $errors['discount_amount'] = 'İndirim tutarı toplam ücretten büyük olamaz.';
        }

        $netAmount = round(max(0.0, $totalAmount - $discountAmount), 2);
        if ($downPayment < 0) {
            $errors['down_payment'] = 'Peşinat tutarı negatif olamaz.';
        } elseif ($downPayment > $netAmount) {
            $errors['down_payment'] = 'Peşinat tutarı net ücretten büyük olamaz.';
        }

        if ($netAmount > 0) {
            if ($installmentCount < 1 || $installmentCount > 12) {
                $errors['installment_count'] = 'Taksit sayısı 1 ile 12 arasında olmalıdır.';
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $firstDueDate) || !strtotime($firstDueDate)) {
                $errors['first_due_date'] = 'Geçerli bir ilk vade tarihi girin.';
            }
        }

        if (!empty($errors)) {
            $_SESSION['form_errors'] = $errors;
            $_SESSION['form_old']    = $_POST;
            $this->redirect('/panel/bursluluk/ogrenci/' . $id . '/kesin-kayit');
        }

        $studentRoleId  = $this->resolveRoleId($mainDb, 'ogrenci', 7);
        $guardianRoleId = $this->resolveRoleId($mainDb, 'veli', 8);
        $termId         = TermController::activeTermId() ?: TermController::findTermByDate();

        $studentUserId           = 0;
        $studentNo               = '';
        $studentUsername         = '';
        $tempPassword            = '';
        $guardianUserId          = null;
        $guardianCreated         = false;
        $guardianUsername        = null;
        $guardianTempPass        = null;
        $contractId              = null;
        $createdInstallmentCount = 0;

        $mainDb->beginTransaction();
        try {
            // 1. Öğrenci kullanıcı hesabı
            $studentUsername = $this->generateUniqueUsername($mainDb, $firstName, $lastName, $tcNo);
            $tempPassword    = $this->generateTempPassword(8);
            $passHash        = password_hash($tempPassword, PASSWORD_DEFAULT);

            $mainDb->prepare("
                INSERT INTO users
                    (role_id, tc_no, username, first_name, last_name, phone,
                     password_hash, status, must_change_password, created_at)
                VALUES
                    (:role_id, :tc, :uname, :fn, :ln, :phone,
                     :pass, 'active', 1, NOW())
            ")->execute([
                ':role_id' => $studentRoleId,
                ':tc'      => $tcNo !== '' ? $tcNo : null,
                ':uname'   => $studentUsername,
                ':fn'      => $firstName,
                ':ln'      => $lastName,
                ':phone'   => $phone !== '' ? $phone : null,
                ':pass'    => $passHash,
            ]);
            $studentUserId = (int) $mainDb->lastInsertId();

            // 2. Öğrenci profili
            $studentNo = $this->generateStudentNo($mainDb);
            $profileNoteParts = ["Bursluluk #{$id} aktarımı"];
            if ($kayitTuru !== '') {
                $profileNoteParts[] = "Kayıt Türü: {$kayitTuru}";
            }
            if ($notes !== '') {
                $profileNoteParts[] = $notes;
            }
            $mainDb->prepare("
                INSERT INTO student_profiles (user_id, student_number, school_grade, notes)
                VALUES (:uid, :sno, :grade, :notes)
            ")->execute([
                ':uid'   => $studentUserId,
                ':sno'   => $studentNo,
                ':grade' => trim((string) ($bursStudent['sinif'] ?? '')) ?: null,
                ':notes' => implode(' | ', $profileNoteParts),
            ]);

            // 3. Veli hesabı + bağlantı (opsiyonel)
            if ($guardianPhone !== '' || $guardianFirst !== '' || $guardianLast !== '') {
                if ($guardianPhone !== '') {
                    $gStmt = $mainDb->prepare("SELECT id FROM users WHERE phone = ? AND role_id = ? LIMIT 1");
                    $gStmt->execute([$guardianPhone, $guardianRoleId]);
                    $existingGId = $gStmt->fetchColumn();
                    if ($existingGId) {
                        $guardianUserId = (int) $existingGId;
                        if ($guardianFirst !== '' || $guardianLast !== '') {
                            $mainDb->prepare("
                                UPDATE users
                                SET first_name = COALESCE(NULLIF(?, ''), first_name),
                                    last_name  = COALESCE(NULLIF(?, ''), last_name)
                                WHERE id = ?
                            ")->execute([$guardianFirst ?: null, $guardianLast ?: null, $guardianUserId]);
                        }
                    }
                }

                if ($guardianUserId === null) {
                    $guardianUsername = $this->generateUniqueUsername(
                        $mainDb,
                        $guardianFirst !== '' ? $guardianFirst : 'veli',
                        $guardianLast !== '' ? $guardianLast : $lastName,
                        $guardianPhone !== '' ? $guardianPhone : ''
                    );
                    $guardianTempPass = $this->generateTempPassword(8);
                    $gPassHash        = password_hash($guardianTempPass, PASSWORD_DEFAULT);

                    $mainDb->prepare("
                        INSERT INTO users
                            (role_id, username, first_name, last_name, phone,
                             password_hash, status, must_change_password, created_at)
                        VALUES
                            (:role_id, :uname, :fn, :ln, :phone,
                             :pass, 'active', 1, NOW())
                    ")->execute([
                        ':role_id' => $guardianRoleId,
                        ':uname'   => $guardianUsername,
                        ':fn'      => $guardianFirst !== '' ? $guardianFirst : 'Veli',
                        ':ln'      => $guardianLast !== '' ? $guardianLast : $lastName,
                        ':phone'   => $guardianPhone !== '' ? $guardianPhone : null,
                        ':pass'    => $gPassHash,
                    ]);
                    $guardianUserId  = (int) $mainDb->lastInsertId();
                    $guardianCreated = true;
                }

                $mainDb->prepare("
                    INSERT INTO student_guardian_links (student_id, guardian_id, relationship, is_primary)
                    VALUES (?, ?, ?, 1)
                ")->execute([$studentUserId, $guardianUserId, $guardianRel]);
            }

            // 4. Şube kaydı (seçildiyse kontenjan kontrollü)
            if ($classId > 0) {
                $clsStmt = $mainDb->prepare("SELECT id, name, capacity, is_active FROM classes WHERE id = ? LIMIT 1 FOR UPDATE");
                $clsStmt->execute([$classId]);
                $cls = $clsStmt->fetch();
                if (!$cls || empty($cls['is_active'])) {
                    throw new RuntimeException('Seçilen şube bulunamadı veya pasif durumda.');
                }

                $capacity = (int) ($cls['capacity'] ?? 0);
                if ($capacity > 0) {
                    $cntStmt = $mainDb->prepare("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND left_at IS NULL");
                    $cntStmt->execute([$classId]);
                    $enrolledCount = (int) $cntStmt->fetchColumn();
                    if ($enrolledCount >= $capacity) {
                        throw new RuntimeException("Seçilen şubenin (\"{$cls['name']}\") kontenjanı dolu ({$enrolledCount}/{$capacity}).");
                    }
                }

                $mainDb->prepare("
                    INSERT INTO class_enrollments (student_id, class_id, term_id, enrolled_at)
                    VALUES (?, ?, ?, CURDATE())
                ")->execute([$studentUserId, $classId, $termId ?: null]);
            }

            // 5. Sözleşme + taksit planı (net ücret > 0 ise)
            if ($netAmount > 0) {
                $plan = [];
                if ($downPayment > 0 && $downPayment >= $netAmount) {
                    $plan[] = [
                        'due_date' => date('Y-m-d'),
                        'amount'   => $netAmount,
                    ];
                } elseif ($downPayment > 0) {
                    $plan[] = [
                        'due_date' => date('Y-m-d'),
                        'amount'   => $downPayment,
                    ];
                    $remAmount  = round($netAmount - $downPayment, 2);
                    $perInstall = round($remAmount / $installmentCount, 2);
                    $lastAmount = round($remAmount - ($perInstall * ($installmentCount - 1)), 2);
                    for ($i = 0; $i < $installmentCount; $i++) {
                        $due = $i === 0
                            ? $firstDueDate
                            : date('Y-m-d', strtotime("{$firstDueDate} +{$i} month"));
                        $plan[] = [
                            'due_date' => $due,
                            'amount'   => ($i === $installmentCount - 1) ? $lastAmount : $perInstall,
                        ];
                    }
                } else {
                    $perInstall = round($netAmount / $installmentCount, 2);
                    $lastAmount = round($netAmount - ($perInstall * ($installmentCount - 1)), 2);
                    for ($i = 0; $i < $installmentCount; $i++) {
                        $due = $i === 0
                            ? $firstDueDate
                            : date('Y-m-d', strtotime("{$firstDueDate} +{$i} month"));
                        $plan[] = [
                            'due_date' => $due,
                            'amount'   => ($i === $installmentCount - 1) ? $lastAmount : $perInstall,
                        ];
                    }
                }

                $createdInstallmentCount = count($plan);
                $contractNoteParts       = ["Bursluluk #{$id}"];
                if ($kayitTuru !== '') {
                    $contractNoteParts[] = "Kayıt Türü: {$kayitTuru}";
                }
                if ($downPayment > 0) {
                    $contractNoteParts[] = 'Peşinat: ' . number_format($downPayment, 2, ',', '.') . ' TL';
                }
                if ($notes !== '') {
                    $contractNoteParts[] = $notes;
                }

                $mainDb->prepare("
                    INSERT INTO contracts
                        (student_id, class_id, term_id, total_amount, discount_amount, net_amount,
                         installment_count, start_date, end_date, notes, created_by, created_at)
                    VALUES
                        (:sid, :cid, :tid, :total, :disc, :net,
                         :cnt, :sdate, :edate, :notes, :by, NOW())
                ")->execute([
                    ':sid'   => $studentUserId,
                    ':cid'   => $classId > 0 ? $classId : null,
                    ':tid'   => $termId ?: null,
                    ':total' => $totalAmount,
                    ':disc'  => $discountAmount,
                    ':net'   => $netAmount,
                    ':cnt'   => $createdInstallmentCount,
                    ':sdate' => $plan[0]['due_date'],
                    ':edate' => $plan[$createdInstallmentCount - 1]['due_date'],
                    ':notes' => implode(' | ', $contractNoteParts),
                    ':by'    => Auth::id(),
                ]);
                $contractId = (int) $mainDb->lastInsertId();

                $instStmt = $mainDb->prepare("
                    INSERT INTO installments
                        (contract_id, student_id, installment_no, due_date, amount, paid_amount, remaining_amount, status)
                    VALUES (?, ?, ?, ?, ?, 0, ?, 'pending')
                ");
                foreach ($plan as $idx => $item) {
                    $amt = $item['amount'];
                    $instStmt->execute([
                        $contractId,
                        $studentUserId,
                        $idx + 1,
                        $item['due_date'],
                        $amt,
                        $amt,
                    ]);
                }
            }

            $mainDb->commit();
        } catch (Throwable $e) {
            if ($mainDb->inTransaction()) {
                $mainDb->rollBack();
            }
            $_SESSION['form_errors'] = ['general' => 'Kesin kayıt aktarımı başarısız: ' . $e->getMessage()];
            $_SESSION['form_old']    = $_POST;
            $this->redirect('/panel/bursluluk/ogrenci/' . $id . '/kesin-kayit');
        }

        // Commit sonrası Bursluluk DB güncelle + görüşme kaydı düş
        $user        = Auth::user();
        $staffName   = trim((string) ($user['full_name'] ?? 'Sistem'));
        $staffUserId = (int) ($user['id'] ?? 0);

        $bursUpdateWarning = '';
        try {
            $pdo->prepare(
                "UPDATE students SET kayit_durumu = 1, kayit_ucreti = ?, kayit_turu = ?, goruldu = 1 WHERE id = ?"
            )->execute([$netAmount, $kayitTuru !== '' ? $kayitTuru : null, $id]);

            $logNot = "🎓 KESİN KAYDA AKTARILDI! [Öğrenci No: {$studentNo}] [Tür: "
                . ($kayitTuru !== '' ? $kayitTuru : 'Belirtilmedi')
                . "] - [Net Ücret: " . number_format($netAmount, 0, '', '.') . " TL]";
            if ($contractId) {
                $logNot .= " [Sözleşme #{$contractId}]";
            }
            if ($notes !== '') {
                $logNot .= " - Not: {$notes}";
            }
            $this->recordInterview($pdo, $id, $staffUserId, $staffName, $logNot);
        } catch (Throwable $e) {
            error_log('Bursluluk convert post-commit sync error: ' . $e->getMessage());
            $bursUpdateWarning = ' (Uyarı: Bursluluk DB durumu güncellenirken hata oluştu, lütfen manuel kontrol edin.)';
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'BURSLULUK_CONVERT',
                'bursluluk',
                'student',
                $studentUserId,
                [
                    'bursluluk_student_id' => $id,
                    'ad_soyad'             => $bursStudent['ad_soyad'],
                    'sinif'                => $bursStudent['sinif'],
                    'kayit_durumu'         => (int) ($bursStudent['kayit_durumu'] ?? 0),
                    'kayit_ucreti'         => (float) ($bursStudent['kayit_ucreti'] ?? 0),
                ],
                [
                    'bursluluk_student_id' => $id,
                    'student_user_id'      => $studentUserId,
                    'student_number'       => $studentNo,
                    'username'             => $studentUsername,
                    'class_id'             => $classId > 0 ? $classId : null,
                    'guardian_user_id'     => $guardianUserId,
                    'contract_id'          => $contractId,
                    'total_amount'         => $totalAmount,
                    'discount_amount'      => $discountAmount,
                    'down_payment'         => $downPayment,
                    'net_amount'           => $netAmount,
                    'installment_count'    => $createdInstallmentCount,
                    'kayit_turu'           => $kayitTuru !== '' ? $kayitTuru : null,
                ]
            );
        }

        $msgParts = [
            "Kesin kayıt tamamlandı: {$firstName} {$lastName} (No: {$studentNo}).",
            "Öğrenci Giriş — Kullanıcı Adı: {$studentUsername} | Geçici Şifre: {$tempPassword} (ilk girişte şifre değişimi zorunlu).",
        ];
        if ($guardianCreated && $guardianUsername !== null && $guardianTempPass !== null) {
            $msgParts[] = "Veli Giriş — Kullanıcı Adı: {$guardianUsername} | Geçici Şifre: {$guardianTempPass}.";
        }
        if ($contractId) {
            $msgParts[] = "Sözleşme #{$contractId} ({$createdInstallmentCount} taksit) oluşturuldu.";
        }

        $this->flash('success', implode(' ', $msgParts) . $bursUpdateWarning);
        $this->redirect('/panel/ogrenci/' . $studentUserId);
    }

    // ================================================================
    // PRIVATE HELPERS (Kesin Kayıt Aktarımı)
    // ================================================================
    private function splitFullName(string $fullName): array
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $fullName));
        if ($clean === '') {
            return ['', ''];
        }
        $parts = explode(' ', $clean);
        if (count($parts) === 1) {
            return [$parts[0], ''];
        }
        $last  = array_pop($parts);
        $first = implode(' ', $parts);
        return [$first, $last];
    }

    private function parseMoneyInput(string $raw): float
    {
        $s = trim(str_replace([' ', 'TL', '₺'], '', $raw));
        if ($s === '') {
            return 0.0;
        }
        if (str_contains($s, '.') && str_contains($s, ',')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, ',')) {
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s);
        }
        return round((float) $s, 2);
    }

    private function resolveRoleId(PDO $db, string $roleName, int $fallback): int
    {
        try {
            $stmt = $db->prepare("SELECT id FROM roles WHERE name = ? LIMIT 1");
            $stmt->execute([$roleName]);
            $id = $stmt->fetchColumn();
            if ($id) {
                return (int) $id;
            }
        } catch (Throwable $ignore) {
        }
        return $fallback;
    }

    private function generateUniqueUsername(PDO $db, string $firstName, string $lastName, string $preferred = ''): string
    {
        $check = $db->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");

        if ($preferred !== '') {
            $check->execute([$preferred]);
            if (!$check->fetch()) {
                return $preferred;
            }
        }

        $trMap = [
            'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g',
            'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ö' => 'o',
            'ö' => 'o', 'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u',
        ];
        $slugify = static function (string $v) use ($trMap): string {
            $v = strtr($v, $trMap);
            $v = strtolower($v);
            return (string) preg_replace('/[^a-z0-9]/', '', $v);
        };

        $fnSlug = substr($slugify($firstName), 0, 12);
        $lnSlug = substr($slugify($lastName), 0, 12);
        $base   = trim($fnSlug . ($fnSlug !== '' && $lnSlug !== '' ? '.' : '') . $lnSlug, '.');
        if ($base === '') {
            $base = 'ogr';
        }

        $candidate = $base;
        $check->execute([$candidate]);
        if (!$check->fetch()) {
            return $candidate;
        }

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $candidate = $base . random_int(100, 9999);
            $check->execute([$candidate]);
            if (!$check->fetch()) {
                return $candidate;
            }
        }

        return $base . time();
    }

    private function generateTempPassword(int $length = 8): string
    {
        $upper  = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower  = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $all    = $upper . $lower . $digits;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
        ];
        for ($i = count($chars); $i < max(8, $length); $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j         = random_int(0, $i);
            $tmp       = $chars[$i];
            $chars[$i] = $chars[$j];
            $chars[$j] = $tmp;
        }
        return implode('', $chars);
    }

    private function generateStudentNo(PDO $db): string
    {
        $prefix = 'BT' . date('Y');
        $stmt   = $db->prepare(
            "SELECT student_number FROM student_profiles WHERE student_number LIKE ? ORDER BY student_number DESC LIMIT 1"
        );
        $stmt->execute([$prefix . '%']);
        $last = $stmt->fetchColumn();
        $num  = $last ? ((int) substr((string) $last, -4) + 1) : 1;

        $check = $db->prepare("SELECT user_id FROM student_profiles WHERE student_number = ? LIMIT 1");
        while (true) {
            $candidate = $prefix . str_pad((string) $num, 4, '0', STR_PAD_LEFT);
            $check->execute([$candidate]);
            if (!$check->fetch()) {
                return $candidate;
            }
            $num++;
        }
    }

    // ================================================================
    // ================================================================
    // 10. ONLİNE BAŞVURULAR & BURSLULUK EŞLEŞTİRME (/panel/bursluluk/basvurular)
    // ================================================================

    private function bursApplicationsTableExists(PDO $mainDb): bool
    {
        try {
            $st = $mainDb->query("SHOW TABLES LIKE 'bursluluk_applications'");
            return $st && $st->fetchColumn() !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function loadPublicBurslulukSettings(PDO $mainDb): array
    {
        $cfg = [
            'open'     => '1',
            'title'    => 'Bilge Tercih Ücretsiz Bursluluk Sınavı',
            'date'     => 'Sınav tarihi seçtiğiniz oturuma göre kurumumuz tarafından SMS/telefon ile teyit edilecektir.',
            'sessions' => "Cumartesi 10:00 (1. Oturum)\nCumartesi 14:00 (2. Oturum)\nPazar 10:00 (3. Oturum)\nPazar 14:00 (4. Oturum)",
            'note'     => 'Sınav ücretsizdir. Sınav saatinden en az 20 dakika önce kimlik belgeniz ve sınav giriş kartınızla kurumumuzda hazır bulunmanız rica olunur.',
        ];
        try {
            $rows = $mainDb->query("
                SELECT setting_key, setting_value
                FROM system_settings
                WHERE setting_key IN (
                    'bursluluk_applications_open',
                    'bursluluk_exam_title',
                    'bursluluk_exam_date',
                    'bursluluk_exam_sessions',
                    'bursluluk_exam_note'
                )
            ")->fetchAll(PDO::FETCH_KEY_PAIR);

            if (array_key_exists('bursluluk_applications_open', $rows)) {
                $cfg['open'] = (string) $rows['bursluluk_applications_open'];
            }
            if (array_key_exists('bursluluk_exam_title', $rows)) {
                $cfg['title'] = (string) $rows['bursluluk_exam_title'];
            }
            if (array_key_exists('bursluluk_exam_date', $rows)) {
                $cfg['date'] = (string) $rows['bursluluk_exam_date'];
            }
            if (array_key_exists('bursluluk_exam_sessions', $rows)) {
                $cfg['sessions'] = (string) $rows['bursluluk_exam_sessions'];
            }
            if (array_key_exists('bursluluk_exam_note', $rows)) {
                $cfg['note'] = (string) $rows['bursluluk_exam_note'];
            }
        } catch (Throwable $ignore) {
        }
        return $cfg;
    }

    private function normalizeMatchName(string $str): string
    {
        $upper = mb_strtoupper(trim($str), 'UTF-8');
        $ascii = strtr($upper, [
            'Ç' => 'C', 'Ğ' => 'G', 'İ' => 'I', 'I' => 'I',
            'Ö' => 'O', 'Ş' => 'S', 'Ü' => 'U',
        ]);
        return preg_replace('/\s+/', ' ', $ascii) ?? $ascii;
    }

    private function normalizePhoneDigits(string $raw): string
    {
        $d = preg_replace('/\D+/', '', $raw);
        if (str_starts_with($d, '90') && strlen($d) === 12) {
            $d = '0' . substr($d, 2);
        } elseif (strlen($d) === 10 && str_starts_with($d, '5')) {
            $d = '0' . $d;
        }
        return $d;
    }

    private function buildApplicationsFilterSql(array $get): array
    {
        $sinif  = trim((string) ($get['sinif'] ?? ''));
        $status = trim((string) ($get['status'] ?? ''));
        $match  = trim((string) ($get['match'] ?? ''));
        $seans  = trim((string) ($get['seans'] ?? ''));
        $q      = trim((string) ($get['q'] ?? ''));

        $where  = ['1=1'];
        $params = [];

        if ($sinif !== '') {
            $where[]  = 'sinif = ?';
            $params[] = $sinif;
        }
        if ($status !== '' && in_array($status, ['yeni', 'onaylandi', 'sinava_girdi', 'eslesti', 'iptal'], true)) {
            $where[]  = 'status = ?';
            $params[] = $status;
        }
        if ($match === 'matched') {
            $where[] = 'matched_burs_student_id IS NOT NULL';
        } elseif ($match === 'unmatched') {
            $where[] = 'matched_burs_student_id IS NULL';
        }
        if ($seans !== '') {
            $where[]  = 'seans = ?';
            $params[] = $seans;
        }
        if ($q !== '') {
            $like     = '%' . $q . '%';
            $where[]  = '(ad_soyad LIKE ? OR veli_ad_soyad LIKE ? OR veli_telefon LIKE ? OR application_no LIKE ? OR okul_adi LIKE ? OR tc_no LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        return [
            'where'  => implode(' AND ', $where),
            'params' => $params,
            'filters' => [
                'sinif'  => $sinif,
                'status' => $status,
                'match'  => $match,
                'seans'  => $seans,
                'q'      => $q,
            ],
        ];
    }

    private function enrichBursStudentFromApplication(PDO $bursPdo, int $bursStudentId, array $app, int $panelUserId, string $actorName): void
    {
        $st = $bursPdo->prepare("SELECT id, telefon, detay FROM students WHERE id = ? LIMIT 1");
        $st->execute([$bursStudentId]);
        $student = $st->fetch(PDO::FETCH_ASSOC);
        if (!$student) {
            return;
        }

        $newTel = trim((string) ($student['telefon'] ?? ''));
        if ($newTel === '') {
            $newTel = trim((string) ($app['veli_telefon'] ?? ''));
            if ($newTel === '') {
                $newTel = trim((string) ($app['ogrenci_telefon'] ?? ''));
            }
        }

        $appTag  = 'Başvuru:' . (string) ($app['application_no'] ?? '');
        $detay   = trim((string) ($student['detay'] ?? ''));
        $addInfo = [];
        if (!str_contains($detay, $appTag)) {
            $parts = [$appTag];
            if (!empty($app['veli_ad_soyad'])) {
                $parts[] = 'Veli: ' . $app['veli_ad_soyad'] . (!empty($app['veli_telefon']) ? ' (' . $app['veli_telefon'] . ')' : '');
            }
            if (!empty($app['okul_adi'])) {
                $parts[] = 'Okul: ' . $app['okul_adi'];
            }
            if (!empty($app['seans'])) {
                $parts[] = 'Oturum: ' . $app['seans'];
            }
            $addInfo[] = implode(' | ', $parts);
        }

        $newDetay = $detay;
        if (!empty($addInfo)) {
            $newDetay = $detay !== '' ? ($detay . "\n" . implode(' | ', $addInfo)) : implode(' | ', $addInfo);
        }

        $bursPdo->prepare("UPDATE students SET telefon = ?, detay = ? WHERE id = ?")
            ->execute([$newTel !== '' ? $newTel : null, $newDetay !== '' ? $newDetay : null, $bursStudentId]);

        $note = "🔗 Online Başvuru Eşleşti [{$app['application_no']}] — Veli: {$app['veli_ad_soyad']} ({$app['veli_telefon']})"
              . (!empty($app['okul_adi']) ? " | Okul: {$app['okul_adi']}" : '');
        $this->recordInterview($bursPdo, $bursStudentId, $panelUserId, $actorName, $note);
    }

    public function applications(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        $mainDb     = Database::getInstance()->getConnection();
        $tableReady = $this->bursApplicationsTableExists($mainDb);
        $settings   = $this->loadPublicBurslulukSettings($mainDb);

        $applications  = [];
        $stats         = ['total' => 0, 'yeni' => 0, 'eslesti' => 0, 'unmatched' => 0, 'today' => 0];
        $seansList     = [];
        $bursStudents  = [];
        $bursById      = [];
        $bursDbOk      = false;
        $filters       = ['sinif' => '', 'status' => '', 'match' => '', 'seans' => '', 'q' => ''];

        if ($tableReady) {
            $f       = $this->buildApplicationsFilterSql($_GET);
            $filters = $f['filters'];

            $stmt = $mainDb->prepare("
                SELECT * FROM bursluluk_applications
                WHERE {$f['where']}
                ORDER BY created_at DESC, id DESC
            ");
            $stmt->execute($f['params']);
            $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $statRow = $mainDb->query("
                SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'yeni' THEN 1 ELSE 0 END) AS yeni,
                    SUM(CASE WHEN matched_burs_student_id IS NOT NULL THEN 1 ELSE 0 END) AS eslesti,
                    SUM(CASE WHEN matched_burs_student_id IS NULL AND status <> 'iptal' THEN 1 ELSE 0 END) AS unmatched,
                    SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) AS today
                FROM bursluluk_applications
            ")->fetch(PDO::FETCH_ASSOC);

            if ($statRow) {
                $stats = [
                    'total'     => (int) ($statRow['total'] ?? 0),
                    'yeni'      => (int) ($statRow['yeni'] ?? 0),
                    'eslesti'   => (int) ($statRow['eslesti'] ?? 0),
                    'unmatched' => (int) ($statRow['unmatched'] ?? 0),
                    'today'     => (int) ($statRow['today'] ?? 0),
                ];
            }

            $seansList = $mainDb->query("
                SELECT DISTINCT seans FROM bursluluk_applications
                WHERE seans IS NOT NULL AND seans <> ''
                ORDER BY seans
            ")->fetchAll(PDO::FETCH_COLUMN);
        }

        try {
            $bursPdo      = $this->db();
            $bursDbOk     = true;
            $bursStudents = $bursPdo->query("
                SELECT id, ad_soyad, sinif, sira, telefon, toplam_net, kayit_durumu
                FROM students
                ORDER BY sinif, sira, ad_soyad
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($bursStudents as $bs) {
                $bursById[(int) $bs['id']] = $bs;
            }
        } catch (Throwable $ignore) {
            $bursDbOk = false;
        }

        $this->view('bursluluk/applications', [
            'page_title'    => 'Bursluluk — Online Başvurular',
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'applications',
            'is_burs_admin' => $this->isBursAdmin(),
            'can_modify'    => $this->canModifyInterview(),
            'tableReady'    => $tableReady,
            'bursDbOk'      => $bursDbOk,
            'settings'      => $settings,
            'applications'  => $applications,
            'stats'         => $stats,
            'filters'       => $filters,
            'seansList'     => $seansList,
            'bursStudents'  => $bursStudents,
            'bursById'      => $bursById,
            'sinifList'     => ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'],
        ]);
    }

    public function exportApplicationsCsv(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->bursApplicationsTableExists($mainDb)) {
            $this->flash('error', 'bursluluk_applications tablosu henüz oluşturulmamış.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $f    = $this->buildApplicationsFilterSql($_GET);
        $stmt = $mainDb->prepare("
            SELECT application_no, ad_soyad, tc_no, sinif, okul_adi, ogrenci_telefon,
                   veli_ad_soyad, veli_telefon, seans, status, matched_burs_student_id, notlar, created_at
            FROM bursluluk_applications
            WHERE {$f['where']}
            ORDER BY created_at DESC, id DESC
        ");
        $stmt->execute($f['params']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $filename = 'bursluluk_basvurular_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'Başvuru No', 'Öğrenci Ad Soyad', 'TC No', 'Sınıf', 'Okul', 'Öğrenci Tel',
            'Veli Ad Soyad', 'Veli Telefon', 'Sınav Oturumu', 'Durum', 'Eşleşen Bursluluk ID', 'Notlar', 'Başvuru Tarihi',
        ], ';');

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['application_no'],
                $r['ad_soyad'],
                $r['tc_no'],
                $r['sinif'],
                $r['okul_adi'],
                $r['ogrenci_telefon'],
                $r['veli_ad_soyad'],
                $r['veli_telefon'],
                $r['seans'],
                $r['status'],
                $r['matched_burs_student_id'],
                $r['notlar'],
                $r['created_at'],
            ], ';');
        }
        fclose($out);
        exit;
    }

    public function saveApplicationSettings(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $mainDb = Database::getInstance()->getConnection();
        $open   = !empty($_POST['bursluluk_applications_open']) ? '1' : '0';
        $title  = trim((string) ($_POST['bursluluk_exam_title'] ?? ''));
        $date   = trim((string) ($_POST['bursluluk_exam_date'] ?? ''));
        $seans  = trim((string) ($_POST['bursluluk_exam_sessions'] ?? ''));
        $note   = trim((string) ($_POST['bursluluk_exam_note'] ?? ''));

        $items = [
            'bursluluk_applications_open' => [$open, 'Bursluluk Başvuruları Açık', 'checkbox'],
            'bursluluk_exam_title'        => [$title !== '' ? $title : 'Bilge Tercih Ücretsiz Bursluluk Sınavı', 'Bursluluk Sınavı Başlığı', 'text'],
            'bursluluk_exam_date'         => [$date, 'Bursluluk Sınavı Tarih / Bilgilendirme', 'text'],
            'bursluluk_exam_sessions'     => [$seans, 'Sınav Oturumları', 'textarea'],
            'bursluluk_exam_note'         => [$note, 'Sınav Giriş Belgesi Notu', 'textarea'],
        ];

        try {
            $cols   = $mainDb->query("SHOW COLUMNS FROM system_settings")->fetchAll(PDO::FETCH_COLUMN);
            $chk    = $mainDb->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
            $upd    = $mainDb->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?");

            foreach ($items as $key => [$val, $label, $type]) {
                $chk->execute([$key]);
                if ((int) $chk->fetchColumn() > 0) {
                    $upd->execute([$val, $key]);
                } else {
                    $data = [
                        'setting_key'   => $key,
                        'setting_value' => $val,
                        'setting_group' => 'bursluluk',
                        'label'         => $label,
                        'input_type'    => $type,
                        'is_secret'     => 0,
                    ];
                    $insCols = [];
                    $insVals = [];
                    foreach ($data as $c => $v) {
                        if (in_array($c, $cols, true)) {
                            $insCols[] = "`{$c}`";
                            $insVals[] = $v;
                        }
                    }
                    if (!empty($insCols)) {
                        $ph = implode(', ', array_fill(0, count($insCols), '?'));
                        $mainDb->prepare('INSERT INTO system_settings (' . implode(', ', $insCols) . ") VALUES ({$ph})")->execute($insVals);
                    }
                }
            }

            if (class_exists('AuditService')) {
                AuditService::log('BURSLULUK_SETTINGS_UPDATE', 'bursluluk', 'system_settings', null, null, [
                    'open'  => $open,
                    'title' => $title,
                ]);
            }

            $this->flash('success', 'Online bursluluk başvuru ayarları güncellendi.');
        } catch (Throwable $e) {
            error_log('saveApplicationSettings error: ' . $e->getMessage());
            $this->flash('error', 'Ayarlar kaydedilirken hata oluştu: ' . $e->getMessage());
        }

        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function autoMatchApplications(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->bursApplicationsTableExists($mainDb)) {
            $this->flash('error', 'bursluluk_applications tablosu bulunamadı. Önce Migrasyon Merkezi → Kart 7 çalıştırılmalıdır.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        try {
            $bursPdo = $this->db();
        } catch (Throwable $e) {
            $this->flash('error', 'Bursluluk veritabanına bağlanılamadı: ' . $e->getMessage());
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $unmatched = $mainDb->query("
            SELECT * FROM bursluluk_applications
            WHERE matched_burs_student_id IS NULL AND status <> 'iptal'
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        if (empty($unmatched)) {
            $this->flash('info', 'Eşleştirilmeyi bekleyen yeni online başvuru bulunmuyor.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $students = $bursPdo->query("SELECT id, ad_soyad, sinif, telefon FROM students")->fetchAll(PDO::FETCH_ASSOC);

        $byNameClass = [];
        $byNameOnly  = [];
        $byPhone     = [];

        foreach ($students as $st) {
            $sid   = (int) $st['id'];
            $nKey  = $this->normalizeMatchName((string) ($st['ad_soyad'] ?? ''));
            $sKey  = strtoupper(trim((string) ($st['sinif'] ?? '')));
            $pKey  = $this->normalizePhoneDigits((string) ($st['telefon'] ?? ''));

            if ($nKey !== '') {
                $byNameClass[$nKey . '|' . $sKey][] = $sid;
                $byNameOnly[$nKey][] = $sid;
            }
            if (strlen($pKey) >= 10) {
                $byPhone[$pKey][] = $sid;
            }
        }

        $user      = Auth::user();
        $actorId   = (int) ($user['id'] ?? 0);
        $actorName = trim((string) ($user['full_name'] ?? 'Sistem'));

        $updApp = $mainDb->prepare("
            UPDATE bursluluk_applications
            SET matched_burs_student_id = ?, status = 'eslesti', matched_at = NOW(), matched_by = ?
            WHERE id = ?
        ");

        $matchedCount = 0;
        foreach ($unmatched as $app) {
            $nKey = $this->normalizeMatchName((string) ($app['ad_soyad'] ?? ''));
            $sKey = strtoupper(trim((string) ($app['sinif'] ?? '')));
            $vTel = $this->normalizePhoneDigits((string) ($app['veli_telefon'] ?? ''));
            $oTel = $this->normalizePhoneDigits((string) ($app['ogrenci_telefon'] ?? ''));

            $targetId = null;

            // 1. Öncelik: Ad Soyad + Sınıf tam eşleşmesi (tekil)
            if (isset($byNameClass[$nKey . '|' . $sKey]) && count($byNameClass[$nKey . '|' . $sKey]) === 1) {
                $targetId = $byNameClass[$nKey . '|' . $sKey][0];
            }
            // 2. Öncelik: Telefon eşleşmesi (veli veya öğrenci) + isim tekilse
            elseif ($vTel !== '' && isset($byPhone[$vTel]) && count($byPhone[$vTel]) === 1) {
                $targetId = $byPhone[$vTel][0];
            } elseif ($oTel !== '' && isset($byPhone[$oTel]) && count($byPhone[$oTel]) === 1) {
                $targetId = $byPhone[$oTel][0];
            }
            // 3. Öncelik: Sadece Ad Soyad (tüm sınıflarda tekil)
            elseif (isset($byNameOnly[$nKey]) && count($byNameOnly[$nKey]) === 1) {
                $targetId = $byNameOnly[$nKey][0];
            }

            if ($targetId !== null) {
                $updApp->execute([$targetId, $actorId ?: null, (int) $app['id']]);
                $this->enrichBursStudentFromApplication($bursPdo, $targetId, $app, $actorId, $actorName);
                $matchedCount++;
            }
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_APP_AUTOMATCH', 'bursluluk', 'bursluluk_applications', null, null, [
                'checked' => count($unmatched),
                'matched' => $matchedCount,
            ]);
        }

        if ($matchedCount > 0) {
            $this->flash('success', "{$matchedCount} online başvuru bursluluk sonuç listesiyle otomatik eşleştirildi ve veli iletişim bilgileri aktarıldı.");
        } else {
            $this->flash('warning', 'Otomatik eşleşen kayıt bulunamadı. Öğrenci listesi henüz Excel\'den yüklenmediyse manuel eşleştirebilir veya "Listeye Aktar" butonunu kullanabilirsiniz.');
        }

        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function updateApplicationStatus(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? ''));
        $valid  = ['yeni', 'onaylandi', 'sinava_girdi', 'eslesti', 'iptal'];

        if ($id <= 0 || !in_array($status, $valid, true)) {
            $this->flash('error', 'Geçersiz başvuru veya durum.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $mainDb = Database::getInstance()->getConnection();
        $st     = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $app = $st->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            $this->flash('error', 'Başvuru kaydı bulunamadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $mainDb->prepare("UPDATE bursluluk_applications SET status = ? WHERE id = ?")->execute([$status, $id]);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_APP_STATUS', 'bursluluk', 'bursluluk_applications', $id, ['status' => $app['status']], ['status' => $status]);
        }

        $this->flash('success', $app['ad_soyad'] . ' başvuru durumu güncellendi.');
        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function matchApplication(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();

        $id            = (int) ($params['id'] ?? 0);
        $bursStudentId = (int) ($_POST['burs_student_id'] ?? 0);

        $mainDb = Database::getInstance()->getConnection();
        $st     = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $app = $st->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            $this->flash('error', 'Başvuru bulunamadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        if ($bursStudentId <= 0) {
            $newStatus = ($app['status'] === 'eslesti') ? 'onaylandi' : $app['status'];
            $mainDb->prepare("
                UPDATE bursluluk_applications
                SET matched_burs_student_id = NULL, matched_at = NULL, matched_by = NULL, status = ?
                WHERE id = ?
            ")->execute([$newStatus, $id]);

            if (class_exists('AuditService')) {
                AuditService::log('BURSLULUK_APP_UNMATCH', 'bursluluk', 'bursluluk_applications', $id, ['matched_burs_student_id' => $app['matched_burs_student_id']], ['matched_burs_student_id' => null]);
            }

            $this->flash('info', $app['ad_soyad'] . ' eşleştirmesi kaldırıldı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        try {
            $bursPdo = $this->db();
            $chk = $bursPdo->prepare("SELECT id, ad_soyad, sinif FROM students WHERE id = ? LIMIT 1");
            $chk->execute([$bursStudentId]);
            $targetStudent = $chk->fetch(PDO::FETCH_ASSOC);

            if (!$targetStudent) {
                $this->flash('error', 'Seçilen bursluluk öğrencisi bulunamadı.');
                $this->redirect('/panel/bursluluk/basvurular');
            }

            $user      = Auth::user();
            $actorId   = (int) ($user['id'] ?? 0);
            $actorName = trim((string) ($user['full_name'] ?? 'Sistem'));

            $mainDb->prepare("
                UPDATE bursluluk_applications
                SET matched_burs_student_id = ?, status = 'eslesti', matched_at = NOW(), matched_by = ?
                WHERE id = ?
            ")->execute([$bursStudentId, $actorId ?: null, $id]);

            $this->enrichBursStudentFromApplication($bursPdo, $bursStudentId, $app, $actorId, $actorName);

            if (class_exists('AuditService')) {
                AuditService::log('BURSLULUK_APP_MATCH', 'bursluluk', 'bursluluk_applications', $id, ['matched_burs_student_id' => $app['matched_burs_student_id']], ['matched_burs_student_id' => $bursStudentId, 'student_name' => $targetStudent['ad_soyad']]);
            }

            $this->flash('success', $app['ad_soyad'] . ' → ' . $targetStudent['ad_soyad'] . ' (' . $targetStudent['sinif'] . ') ile eşleştirildi.');
        } catch (Throwable $e) {
            error_log('matchApplication error: ' . $e->getMessage());
            $this->flash('error', 'Eşleştirme sırasında hata oluştu: ' . $e->getMessage());
        }

        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function pushApplicationToBursluluk(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $mainDb = Database::getInstance()->getConnection();
        $st     = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $app = $st->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            $this->flash('error', 'Başvuru bulunamadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        if (!empty($app['matched_burs_student_id'])) {
            $this->flash('info', 'Bu başvuru zaten bursluluk listesinde bir öğrenciyle eşleşmiş.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        try {
            $bursPdo   = $this->db();
            $user      = Auth::user();
            $actorId   = (int) ($user['id'] ?? 0);
            $actorName = trim((string) ($user['full_name'] ?? 'Sistem'));

            $detayParts = [
                'Başvuru:' . $app['application_no'],
                'Veli: ' . $app['veli_ad_soyad'] . ' (' . $app['veli_telefon'] . ')',
            ];
            if (!empty($app['okul_adi'])) {
                $detayParts[] = 'Okul: ' . $app['okul_adi'];
            }
            if (!empty($app['seans'])) {
                $detayParts[] = 'Oturum: ' . $app['seans'];
            }
            if (!empty($app['notlar'])) {
                $detayParts[] = 'Not: ' . $app['notlar'];
            }

            $ins = $bursPdo->prepare("
                INSERT INTO students
                    (sinif, sira, ad_soyad, telefon, dersler, toplam_dogru, toplam_yanlis, toplam_net,
                     kis_ucreti, burs_orani, ucret_kis, yaz_ucreti, yayin_ucreti, ucret_hepsi, ucret_yaz_haric,
                     detay, goruldu, kayit_durumu)
                VALUES (?, 0, ?, ?, '{}', 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, ?, 0, 0)
            ");
            $ins->execute([
                $app['sinif'],
                mb_strtoupper((string) $app['ad_soyad'], 'UTF-8'),
                $app['veli_telefon'],
                implode(' | ', $detayParts),
            ]);

            $newStudentId = (int) $bursPdo->lastInsertId();

            $this->recordInterview(
                $bursPdo,
                $newStudentId,
                $actorId,
                $actorName,
                "🆕 Online Başvurudan Bursluluk Listesine Aktarıldı [{$app['application_no']}]"
            );

            $mainDb->prepare("
                UPDATE bursluluk_applications
                SET matched_burs_student_id = ?, status = 'eslesti', matched_at = NOW(), matched_by = ?
                WHERE id = ?
            ")->execute([$newStudentId, $actorId ?: null, $id]);

            if (class_exists('AuditService')) {
                AuditService::log('BURSLULUK_APP_PUSH', 'bursluluk', 'bursluluk_applications', $id, null, [
                    'new_burs_student_id' => $newStudentId,
                    'ad_soyad'            => $app['ad_soyad'],
                ]);
            }

            $this->flash('success', $app['ad_soyad'] . ' bursluluk öğrenci listesine aday olarak eklendi ve eşleştirildi.');
        } catch (Throwable $e) {
            error_log('pushApplicationToBursluluk error: ' . $e->getMessage());
            $this->flash('error', 'Aktarım sırasında hata oluştu: ' . $e->getMessage());
        }

        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function deleteApplication(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_delete', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $mainDb = Database::getInstance()->getConnection();
        $st     = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $app = $st->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            $this->flash('error', 'Başvuru kaydı bulunamadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $mainDb->prepare("DELETE FROM bursluluk_applications WHERE id = ?")->execute([$id]);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_APP_DELETE', 'bursluluk', 'bursluluk_applications', $id, [
                'application_no' => $app['application_no'],
                'ad_soyad'       => $app['ad_soyad'],
            ], null);
        }

        $this->flash('success', $app['ad_soyad'] . ' (' . $app['application_no'] . ') başvurusu silindi.');
        $this->redirect('/panel/bursluluk/basvurular');
    }

    // PRIVATE HELPERS (XLSX Reader)
    // ================================================================
    private function normalizeHeader(string $str): string
    {
        $str = mb_strtoupper(trim($str), 'UTF-8');
        return strtr($str, [
            'Ç' => 'C', 'ç' => 'c', 'Ğ' => 'G', 'ğ' => 'g',
            'İ' => 'I', 'ı' => 'i', 'Ö' => 'O', 'ö' => 'o',
            'Ş' => 'S', 'ş' => 's', 'Ü' => 'U', 'ü' => 'u',
        ]);
    }

    private function readXlsx(string $filepath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            throw new RuntimeException('Excel dosyası açılamadı.');
        }

        $shared = [];
        $ssRaw  = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssRaw) {
            $ss = new SimpleXMLElement($ssRaw);
            foreach ($ss->si as $si) {
                if (isset($si->t)) {
                    $shared[] = (string) $si->t;
                } else {
                    $t = '';
                    foreach ($si->r as $r) {
                        if (isset($r->t)) $t .= (string) $r->t;
                    }
                    $shared[] = $t;
                }
            }
        }

        $wbRaw     = $zip->getFromName('xl/workbook.xml');
        $wb        = new SimpleXMLElement($wbRaw);
        $sheetRIds = [];
        foreach ($wb->sheets->sheet as $sh) {
            $rAttr = $sh->attributes('r', true);
            $sheetRIds[(string) $sh['name']] = (string) $rAttr['id'];
        }

        $relRaw  = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $relXml  = new SimpleXMLElement($relRaw);
        $rIdPath = [];
        foreach ($relXml->Relationship as $r) {
            $t = (string) $r['Target'];
            if (str_contains($t, 'worksheets/') && !str_contains($t, 'xl/')) {
                $t = 'xl/' . $t;
            }
            $rIdPath[(string) $r['Id']] = $t;
        }

        $result = [];
        foreach ($sheetRIds as $shName => $rId) {
            $path = $rIdPath[$rId] ?? null;
            if (!$path) continue;
            $raw = $zip->getFromName($path);
            if (!$raw) continue;

            $shXml = new SimpleXMLElement($raw);
            $rows  = [];
            foreach ($shXml->sheetData->row as $rowEl) {
                $rowArr = [];
                foreach ($rowEl->c as $cell) {
                    $ref = (string) $cell['r'];
                    preg_match('/^([A-Z]+)/i', $ref, $m);
                    $colLetter = strtoupper($m[1] ?? 'A');
                    $idx       = 0;
                    for ($i = 0; $i < strlen($colLetter); $i++) {
                        $idx = $idx * 26 + (ord($colLetter[$i]) - 64);
                    }
                    $idx--;
                    $t = (string) $cell['t'];
                    $v = isset($cell->v) ? (string) $cell->v : '';
                    if ($t === 's') {
                        $v = $shared[(int) $v] ?? '';
                    }
                    $rowArr[$idx] = $v;
                }
                $rows[] = $rowArr;
            }
            $result[$shName] = $rows;
        }
        $zip->close();
        return $result;
    }
}
