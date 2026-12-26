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
require_once APP_ROOT . '/core/BurslulukCheckin.php';
require_once APP_ROOT . '/core/BurslulukSms.php';

class BurslulukController extends PanelController
{
    private const STAFF_ROLES   = ['admin', 'yonetici', 'muhasebe', 'rehberlik', 'ogretmen', 'kurucu'];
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

    /** Çalışılan (sidebar'da seçili) dönem; dönem yoksa null. */
    private function workingTermId(): ?int
    {
        return TermController::activeTermId();
    }

    /**
     * students sorgularına eklenecek dönem filtresi (konumsal parametre).
     * Kolon yoksa (migrasyon uygulanmadıysa) filtre uygulanmaz.
     *
     * @return array{0:string,1:array<int,int>}
     */
    private function termWhere(PDO $pdo, string $alias = ''): array
    {
        return BurslulukTerm::where($pdo, $this->workingTermId(), $alias);
    }

    /** Görünümlere geçirilecek dönem bilgisi (başlık rozeti, dönemsiz kayıt uyarısı, migrasyon uyarısı). */
    private function termViewData(PDO $pdo): array
    {
        $termId = $this->workingTermId();
        $term   = $termId ? TermController::termById($termId) : null;
        $active = BurslulukTerm::active($pdo, $termId);
        $unassigned = $active ? BurslulukTerm::countUnassigned($pdo) : 0;
        return [
            'burs_term_name'       => $term ? (string) ($term['name'] ?? '') : '',
            'burs_term_filtered'   => $active,
            'burs_term_is_active'  => $termId !== null && $termId === TermController::realActiveTermId(),
            'burs_term_missing'    => $termId !== null && !BurslulukTerm::has($pdo),
            'burs_unassigned'      => $unassigned,
            'burs_terms'           => ($unassigned > 0 && $this->isBursAdmin()) ? TermController::allTerms() : [],
            'burs_suggest_term_id' => ($unassigned > 0 && $this->isBursAdmin()) ? $this->suggestTermForUnassigned($pdo) : null,
        ];
    }

    /**
     * bursluluk_applications (ana DB) için dönem filtresi (konumsal parametre).
     * term_id kolonu varsa: (term_id = ? OR (term_id IS NULL AND başvuru tarihi dönem aralığında)).
     * Kolon yoksa veya dönem yoksa filtre uygulanmaz.
     *
     * @return array{0:string,1:array<int,mixed>}
     */
    private function appTermWhere(PDO $mainDb, string $alias = ''): array
    {
        $termId = $this->workingTermId();
        if (!$termId || !TermIsolation::has($mainDb, 'bursluluk_applications')) {
            return ['', []];
        }
        if ($alias !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            return ['', []];
        }
        $p    = $alias !== '' ? $alias . '.' : '';
        $term = TermController::termById($termId);
        if ($term && !empty($term['start_date']) && !empty($term['end_date'])) {
            return [
                " AND ({$p}term_id = ? OR ({$p}term_id IS NULL AND DATE({$p}created_at) BETWEEN ? AND ?))",
                [$termId, (string) $term['start_date'], (string) $term['end_date']],
            ];
        }
        return [" AND {$p}term_id = ?", [$termId]];
    }

    /** Başvuru ekranları için dönem bilgisi (başlık rozeti). */
    private function appTermViewData(PDO $mainDb): array
    {
        $termId = $this->workingTermId();
        $term   = $termId ? TermController::termById($termId) : null;
        return [
            'burs_term_name'     => $term ? (string) ($term['name'] ?? '') : '',
            'burs_term_filtered' => $termId !== null && TermIsolation::has($mainDb, 'bursluluk_applications'),
            'burs_term_is_active' => $termId !== null && $termId === TermController::realActiveTermId(),
            'burs_term_missing'  => $termId !== null && !TermIsolation::has($mainDb, 'bursluluk_applications'),
            'burs_unassigned'    => 0,
            'burs_terms'         => [],
            'burs_suggest_term_id' => null,
        ];
    }

    private function suggestTermForUnassigned(PDO $pdo): ?int
    {
        $date = BurslulukTerm::earliestUnassignedDate($pdo);
        try {
            return TermIsolation::termForDate(Database::getInstance()->getConnection(), $date);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function hasBursPermission(string $permission, array $fallbackRoles = []): bool
    {
        if (!Auth::check()) {
            return false;
        }
        return Auth::can($permission);
    }

    private function requireBursPermission(string $permission, array $fallbackRoles = []): void
    {
        Auth::require();
        Auth::requirePermission($permission);
    }

    private function isBursAdmin(): bool
    {
        return Auth::can('bursluluk_import') || Auth::can('bursluluk_delete');
    }

    private function canModifyInterview(): bool
    {
        return Auth::can('bursluluk_update');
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

        [$tw, $twp]   = $this->termWhere($pdo);       // students (alias yok)
        [$twS, $twpS] = $this->termWhere($pdo, 's');  // alias s

        $cnt = function (string $sql, array $args = []) use ($pdo): int {
            $st = $pdo->prepare($sql);
            $st->execute($args);
            return (int) $st->fetchColumn();
        };

        $totalStudents      = $cnt("SELECT COUNT(*) FROM students WHERE 1=1{$tw}", $twp);
        $totalInteractions  = $cnt("SELECT COUNT(DISTINCT i.student_id) FROM interviews i JOIN students s ON s.id = i.student_id WHERE 1=1{$twS}", $twpS);
        $gorulduCount       = $cnt("SELECT COUNT(*) FROM students WHERE goruldu = 1{$tw}", $twp);
        $registeredStudents = $cnt("SELECT COUNT(*) FROM students WHERE kayit_durumu = 1{$tw}", $twp);

        $myInteractions = $cnt(
            "SELECT COUNT(DISTINCT i.student_id) FROM interviews i JOIN students s ON s.id = i.student_id
             WHERE (i.user_id = ? OR (i.teacher_name <> '' AND i.teacher_name = ?)){$twS}",
            array_merge([$userId, $teacherName], $twpS)
        );

        $sinStmt = $pdo->prepare("SELECT sinif, COUNT(*) AS cnt FROM students WHERE 1=1{$tw} GROUP BY sinif ORDER BY sinif");
        $sinStmt->execute($twp);
        $sinifler = $sinStmt->fetchAll();

        // ONLY_FULL_GROUP_BY uyumlu son 50 görüşülen öğrenci listesi
        $gorusmeler = [];
        try {
            $gStmt = $pdo->prepare("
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
                WHERE 1=1{$twS}
                ORDER BY agg.last_contact DESC
                LIMIT 50
            ");
            $gStmt->execute($twpS);
            $gorusmeler = $gStmt->fetchAll();
        } catch (Throwable $e) {
            error_log('Bursluluk index gorusmeler error: ' . $e->getMessage());
        }

        $this->view('bursluluk/index', $this->termViewData($pdo) + [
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
            [$tw, $twp] = $this->termWhere($pdo);
            $where  = '1=1';
            $qParam = [];
            if ($sinif !== '') {
                $where   .= ' AND sinif = ?';
                $qParam[] = $sinif;
            }
            if ($q !== '') {
                $where   .= ' AND ad_soyad LIKE ?';
                $qParam[] = '%' . addcslashes($q, '\\%_') . '%';
            }
            $st = $pdo->prepare("SELECT * FROM students WHERE {$where}{$tw} ORDER BY sira, ad_soyad");
            $st->execute(array_merge($qParam, $twp));
            $students = $st->fetchAll();
        }

        [$tw, $twp] = $this->termWhere($pdo);
        $sfSt = $pdo->prepare("SELECT DISTINCT sinif FROM students WHERE 1=1{$tw} ORDER BY sinif");
        $sfSt->execute($twp);
        $sinifler = $sfSt->fetchAll(PDO::FETCH_COLUMN);

        $this->view('bursluluk/search', $this->termViewData($pdo) + [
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

        $kis   = money_in($_POST['kis_ucreti'] ?? $s['kis_ucreti']);
        $burs  = money_in($_POST['burs_orani'] ?? $s['burs_orani']);
        $yaz   = money_in($_POST['yaz_ucreti'] ?? $s['yaz_ucreti']);
        $yayin = money_in($_POST['yayin_ucreti'] ?? $s['yayin_ucreti']);
        $talep = trim((string) ($_POST['talep_turu'] ?? ($s['talep_turu'] ?? '')));

        if ($kis < 0 || $yaz < 0 || $yayin < 0 || $burs < 0 || $burs > 100) {
            $this->flash('error', 'Ücretler negatif olamaz ve burs oranı 0–100 arasında olmalıdır.');
            $this->redirect('/panel/bursluluk/ogrenci/' . $id);
        }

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
            $kUcret = money_in($_POST['kayit_ucreti'] ?? 0);
            if ($kUcret < 0) {
                $this->flash('error', 'Kayıt ücreti negatif olamaz.');
                $this->redirect('/panel/bursluluk/ogrenci/' . $id);
            }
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

        [$tw, $twp]   = $this->termWhere($pdo);
        [$twS, $twpS] = $this->termWhere($pdo, 's');

        $sfSt = $pdo->prepare("SELECT DISTINCT sinif FROM students WHERE 1=1{$tw} ORDER BY sinif");
        $sfSt->execute($twp);
        $sinifler = $sfSt->fetchAll(PDO::FETCH_COLUMN);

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
            $sql .= $tw . " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($qParams, $twp));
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
            $sql .= $tw . " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($qParams, $twp));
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
            $sql .= $tw . " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($qParams, $twp));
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
            $sql .= $tw . " ORDER BY ad_soyad";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($qParams, $twp));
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
            $sql .= $twS . " ORDER BY agg.last_contact DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($qParams, $twpS));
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
            $sql .= $twS . " GROUP BY i.teacher_name ORDER BY total_contact DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($qParams, $twpS));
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
            $sql .= $twS . " ORDER BY agg.last_contact DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($qParams, $twpS));
            $students = $stmt->fetchAll();
        }

        $this->view('bursluluk/reports', $this->termViewData($pdo) + [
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
            $qParams[] = '%' . addcslashes($search, '\\%_') . '%';
        }

        [$tw, $twp] = $this->termWhere($pdo);
        $st = $pdo->prepare("SELECT * FROM students WHERE {$where}{$tw} ORDER BY sira, ad_soyad");
        $st->execute(array_merge($qParams, $twp));
        $students = $st->fetchAll();

        $sfSt = $pdo->prepare("SELECT DISTINCT sinif FROM students WHERE 1=1{$tw} ORDER BY sinif");
        $sfSt->execute($twp);
        $sinifler = $sfSt->fetchAll(PDO::FETCH_COLUMN);

        $this->view('bursluluk/students', $this->termViewData($pdo) + [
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

        $kis   = money_in($_POST['kis_ucreti'] ?? 0);
        $burs  = money_in($_POST['burs_orani'] ?? 0);
        $yaz   = money_in($_POST['yaz_ucreti'] ?? 0);
        $yayin = money_in($_POST['yayin_ucreti'] ?? 0);
        if ($kis < 0 || $yaz < 0 || $yayin < 0 || $burs < 0 || $burs > 100) {
            $this->flash('error', 'Ücretler negatif olamaz ve burs oranı 0–100 arasında olmalıdır.');
            $this->redirect('/panel/bursluluk/ogrenciler' . ($sinif !== '' ? '?sinif=' . urlencode($sinif) : ''));
        }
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

        $kis     = money_in($_POST['kis_ucreti'] ?? 0);
        $burs    = money_in($_POST['burs_orani'] ?? 0);
        $yaz     = money_in($_POST['yaz_ucreti'] ?? 0);
        $yayin   = money_in($_POST['yayin_ucreti'] ?? 0);
        if ($kis < 0 || $yaz < 0 || $yayin < 0 || $burs < 0 || $burs > 100) {
            $this->flash('error', 'Ücretler negatif olamaz ve burs oranı 0–100 arasında olmalıdır.');
            $this->redirect('/panel/bursluluk/ogrenci/' . $id . '/duzenle');
        }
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

        $this->view('bursluluk/import', $this->termViewData($this->db()) + [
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
            if ($sheetRows === null && count($allSheets) === 1) {
                // Tek sayfalı eski şablon: sayfa adı ne olursa olsun onu oku.
                $sheetRows = array_values($allSheets)[0];
            }
            if ($sheetRows === null && count($allSheets) > 1) {
                // Çok sayfalı şablonda yanlış sınıfın sayfasını yüklememek için.
                throw new RuntimeException('Excel dosyasında «' . $sinif . '» adlı sayfa bulunamadı. '
                    . 'Şablondaki sınıf sayfasını doldurup aynı sınıfı seçerek yükleyin.');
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

            // Dönem izolasyonu: temizleme yalnızca çalışılan dönemin sınıfını siler; yeni kayıtlar döneme damgalanır.
            $termStamp = BurslulukTerm::stampValue($pdo, $this->workingTermId());
            $termOn    = BurslulukTerm::has($pdo);

            if ($clearFirst) {
                [$twDel, $twpDel] = $this->termWhere($pdo);
                $pdo->prepare("DELETE FROM students WHERE sinif = ?{$twDel}")->execute(array_merge([$sinif], $twpDel));
            }

            $stmt = $pdo->prepare("
                INSERT INTO students
                  (sinif, sira, ad_soyad, telefon, dersler,
                   toplam_dogru, toplam_yanlis, toplam_net,
                   kis_ucreti, burs_orani, ucret_kis,
                   yaz_ucreti, yayin_ucreti, ucret_hepsi, ucret_yaz_haric,
                   teklif, detay, goruldu" . ($termOn ? ", term_id" : "") . ")
                VALUES
                  (?, ?, ?, ?, ?,
                   ?, ?, ?,
                   ?, ?, ?,
                   ?, ?, ?, ?,
                   ?, ?, ?" . ($termOn ? ", ?" : "") . ")
            ");

            $siraNo   = 0;
            $imported = 0;
            $rowCount = count($sheetRows);

            for ($ri = $headerIdx + 1; $ri < $rowCount; $ri++) {
                $row     = $sheetRows[$ri];
                $adIdx   = $colMap['AD VE SOYAD'] ?? null;
                $adSoyad = trim((string) ($row[$adIdx] ?? ''));
                if ($adSoyad === '' || in_array(TrUpper::text($adSoyad), ['AD VE SOYAD', 'ÖRNEK ÖĞRENCİ'], true)) {
                    continue;
                }
                $adSoyad = TrUpper::text($adSoyad); // Türkçe BÜYÜK HARF kuralı
                $siraNo++;

                $sira    = $siraNo;
                $siraCol = $colMap['SIRALAMA'] ?? $colMap['SIRA'] ?? $colMap['NO'] ?? null;
                $siraIdx = $siraCol ?? 0;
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
                $tel = $telIdx !== null ? trim((string) ($row[$telIdx] ?? '')) : '';
                $tel = Phone::normalize($tel) ?? $tel; // cep numarası 0 olmadan saklanır (v33)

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
                $teklif    = $teklifIdx !== null ? TrUpper::text($row[$teklifIdx] ?? '', true) : '';
                $detay     = $detayIdx !== null ? TrUpper::text($row[$detayIdx] ?? '', true) : '';

                $goruldu    = 0;
                $gorulduCol = $colMap['GORULDU'] ?? $colMap['GORUSULDU'] ?? null;
                if ($gorulduCol !== null) {
                    $gv = strtolower(trim((string) ($row[$gorulduCol] ?? '')));
                    if (in_array($gv, ['1', 'true', 'evet', 'e', 'x'], true)) {
                        $goruldu = 1;
                    }
                } elseif ($siraCol !== 0 && $adIdx !== 0 && !str_contains((string) ($hdr[0] ?? ''), 'SIRA')) {
                    $aVal = trim((string) ($row[0] ?? ''));
                    if ($aVal === '1' || strtolower($aVal) === 'true') {
                        $goruldu = 1;
                    }
                }

                $stmt->execute([
                    $sinif, $sira, $adSoyad, $tel,
                    json_encode($dersData, JSON_UNESCAPED_UNICODE),
                    $topD, $topY, round($topN, 2),
                    $kis, $burs, round($uk, 2),
                    $yaz, $yayin, round($uh, 2), round($uyh, 2),
                    $teklif, $detay, $goruldu,
                ] + ($termOn ? [18 => $termStamp] : []));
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
                        'term_id'     => $termStamp,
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
    /** Şablondaki sınıf sayfalarının sırası (tek dosyada her sınıf ayrı sayfa). */
    private const TEMPLATE_SHEET_ORDER = ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'];

    public function downloadTemplate(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_import', self::ADMIN_ROLES);

        // ?sinif= verilirse yalnız o sınıfın sayfası (eski bağlantılar), verilmezse
        // tek dosyada her sınıf ayrı sayfa olarak gelir.
        $istenen = trim((string) ($_GET['sinif'] ?? ''));
        if ($istenen !== '' && isset(self::SINIF_DERSLER_TEMPLATE[$istenen])) {
            $siniflar = [$istenen];
            $filename = $istenen . '_SABLON.xlsx';
        } else {
            $siniflar = array_values(array_filter(
                self::TEMPLATE_SHEET_ORDER,
                static fn(string $s): bool => isset(self::SINIF_DERSLER_TEMPLATE[$s])
            ));
            $filename = 'BURSLULUK_SABLON.xlsx';
        }

        $xlsx = self::buildTemplateXlsx($siniflar);

        $tmpFile = tempnam(sys_get_temp_dir(), 'burs_xlsx_');
        file_put_contents($tmpFile, $xlsx);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($tmpFile));
        header('Cache-Control: no-cache');
        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }

    /**
     * Bursluluk sonuç şablonunu (.xlsx baytları) üretir; her sınıf ayrı sayfa.
     * Sayfa adı sınıf kodudur (8.SINIF, 9.SINIF, 10.SINIF, 11SAY, 11TM): içe
     * aktarma seçilen sınıfla aynı adlı sayfayı okur. Saf: DB'ye dokunmaz.
     *
     * @param string[] $siniflar
     */
    public static function buildTemplateXlsx(array $siniflar): string
    {
        $siniflar = array_values(array_filter(
            $siniflar,
            static fn($s): bool => is_string($s) && isset(self::SINIF_DERSLER_TEMPLATE[$s])
        ));
        if ($siniflar === []) {
            $siniflar = ['9.SINIF'];
        }

        $strings = [];
        $addStr  = static function (string $str) use (&$strings): int {
            $idx = array_search($str, $strings, true);
            if ($idx === false) {
                $strings[] = $str;
                return count($strings) - 1;
            }
            return (int) $idx;
        };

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

        $sheets = [];
        foreach ($siniflar as $no => $sinif) {
            $sheets[] = self::templateSheetXml(
                $sinif,
                self::SINIF_DERSLER_TEMPLATE[$sinif],
                $addStr,
                $colLetter,
                $no === 0
            );
        }

        $n = count($siniflar);
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
';
        for ($i = 1; $i <= $n; $i++) {
            $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
';
        }
        $contentTypes .= '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
';
        $sheetTags = '';
        for ($i = 1; $i <= $n; $i++) {
            $wbRels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>
';
            $sheetTags .= '<sheet name="' . htmlspecialchars($siniflar[$i - 1], ENT_XML1, 'UTF-8')
                . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        }
        $wbRels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
<Relationship Id="rId' . ($n + 2) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets>' . $sheetTags . '</sheets>
</workbook>';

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

        $tmpFile = tempnam(sys_get_temp_dir(), 'burs_xlsx_');
        $zip     = new ZipArchive();
        $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
        $zip->addFromString('xl/sharedStrings.xml', $ssXml);
        $zip->addFromString('xl/styles.xml', $styles);
        foreach ($sheets as $i => $sheetXml) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $sheetXml);
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);
        return $bytes;
    }

    /** Bir sınıfın şablon sayfası (başlık + örnek satır + boş satır). */
    private static function templateSheetXml(string $sinif, array $dersler, callable $addStr, callable $colLetter, bool $selected): string
    {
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
<sheetViews><sheetView' . ($selected ? ' tabSelected="1"' : '') . ' workbookViewId="0"><pane xSplit="4" ySplit="1" topLeftCell="E2" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>
' . $colWidthXml . '
<sheetData>
' . $row1 . '
' . $row2 . '
' . $row3 . '
</sheetData>
</worksheet>';

        return $sheetXml;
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

        [$tw, $twp] = $this->termWhere($pdo);
        $clsSt = $pdo->prepare("SELECT sinif, COUNT(*) AS sayi FROM students WHERE 1=1{$tw} GROUP BY sinif ORDER BY sinif");
        $clsSt->execute($twp);
        $siniflar = $clsSt->fetchAll();

        $this->view('bursluluk/classes', $this->termViewData($pdo) + [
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

        [$tw, $twp] = $this->termWhere($pdo);
        $cStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE sinif = ?{$tw}");
        $cStmt->execute(array_merge([$eski], $twp));
        $num = (int) $cStmt->fetchColumn();

        if ($num > 0) {
            $pdo->prepare("UPDATE students SET sinif = ? WHERE sinif = ?{$tw}")->execute(array_merge([$yeni, $eski], $twp));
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
    // DÖNEMSİZ KAYITLARI BİR DÖNEME ATA (/panel/bursluluk/donemsiz-ata)
    // ================================================================
    public function assignUnassignedTerm(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        try {
            $pdo = $this->db();
        } catch (Throwable $e) {
            $this->renderDbError($e);
            return;
        }

        $back   = '/panel/bursluluk';
        $termId = (int) ($_POST['term_id'] ?? 0);
        $term   = $termId > 0 ? TermController::termById($termId) : null;

        if (!$term) {
            $this->flash('error', 'Geçerli bir dönem seçin.');
            $this->redirect($back);
        }
        if (!BurslulukTerm::has($pdo)) {
            $this->flash('error', 'Önce Süper Admin > Migrasyon Merkezi\'nden Bursluluk dönem filtresi migrasyonunu çalıştırın.');
            $this->redirect($back);
        }

        $count = BurslulukTerm::assignUnassigned($pdo, $termId);

        if (class_exists('AuditService')) {
            AuditService::log(
                'BURSLULUK_TERM_ASSIGN',
                'bursluluk',
                'bursluluk_students',
                null,
                ['term_id' => null],
                ['term_id' => $termId, 'student_count' => $count]
            );
        }

        $this->flash('success', "{$count} dönemsiz bursluluk kaydı '" . (string) ($term['name'] ?? $termId) . "' dönemine atandı.");
        $this->redirect($back);
    }

    // ================================================================
    // 10. KESİN KAYDA AKTARIM (/panel/bursluluk/ogrenci/{id}/kesin-kayit)
    //     Öğrenci listesindeki «Yeni Öğrenci Ekle» penceresinin aynısı
    //     bursluluk bilgileriyle doldurulmuş açılır; kayıt aynı yoldan
    //     (StudentController::storeFromBursluluk) yapılır. Ücret, öğrenci
    //     kartının Finans sekmesinde onaylanır.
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

        $modalErrors = $_SESSION['form_errors'] ?? [];
        $sessionOld  = $_SESSION['form_old'] ?? [];
        unset($_SESSION['form_errors'], $_SESSION['form_old']);

        $application = $this->findOnlineApplication($mainDb, $student);
        $kayitTuru   = trim((string) ($sessionOld['kayit_turu'] ?? ''));
        if (!in_array($kayitTuru, self::KAYIT_TURLERI, true)) {
            $kayitTuru = $this->defaultKayitTuru($student);
        }

        $modalOld = $sessionOld ?: $this->convertPrefill($student, $application);

        StudentDefinitions::ensureSchema($mainDb);

        $fees = [];
        foreach (self::KAYIT_TURLERI as $tur) {
            $fees[$tur] = $this->kesinKayitUcreti($student, $tur);
        }

        $this->view('bursluluk/convert_form', [
            'page_title'    => 'Kesin Kayda Aktar — ' . $student['ad_soyad'],
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'search',
            'is_burs_admin' => $this->isBursAdmin(),
            's'             => $student,
            'application'   => $application,
            'kayitTurleri'  => self::KAYIT_TURLERI,
            'kayitTuru'     => $kayitTuru,
            'fees'          => $fees,
            'activeTerm'    => TermController::activeTerm(),
            'classes'       => TermIsolation::classFormOptions($mainDb, TermController::allTerms()),
            'terms'         => TermController::allTerms(),
            'studentDefs'   => StudentDefinitions::grouped($mainDb, true),
            'parentNamesReady' => StudentContract::ready($mainDb),
            'teachers'      => StudentDefinitions::teachers($mainDb),
            'activeTermId'  => TermController::activeTermId(),
            'modalErrors'   => $modalErrors,
            'modalOld'      => $modalOld,
            'openNewModal'  => true,
        ]);
    }

    public function convertSubmit(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_convert', self::CONVERT_ROLES);
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $id       = (int) ($params['id'] ?? 0);
        $formPath = '/panel/bursluluk/ogrenci/' . $id . '/kesin-kayit';
        $isAjax   = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

        try {
            $pdo = $this->db();
            $st  = $pdo->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
            $st->execute([$id]);
            $bursStudent = $st->fetch();
        } catch (Throwable $e) {
            error_log('Bursluluk kesin kayıt: ' . $e->getMessage());
            $bursStudent = false;
        }

        if (!$bursStudent) {
            if ($isAjax) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'errors' => ['general' => 'Bursluluk öğrencisi bulunamadı.']], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $this->flash('error', 'Bursluluk öğrencisi bulunamadı.');
            $this->redirect('/panel/bursluluk/ara');
        }

        $kayitTuru = trim((string) ($_POST['kayit_turu'] ?? ''));
        if (!in_array($kayitTuru, self::KAYIT_TURLERI, true)) {
            if ($isAjax) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'errors' => ['kayit_turu' => 'Kayıt türünü seçin.']], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $_SESSION['form_errors'] = ['kayit_turu' => 'Kayıt türünü seçin.'];
            $_SESSION['form_old']    = $_POST;
            $this->redirect($formPath);
        }

        $fee = $this->kesinKayitUcreti($bursStudent, $kayitTuru);

        require_once APP_ROOT . '/app/panel/controllers/StudentController.php';

        (new StudentController())->storeFromBursluluk([
            'error_redirect' => $formPath,
            'after_commit'   => function (int $userId, string $studentNo) use ($pdo, $id, $bursStudent, $kayitTuru, $fee): string {
                $pdo->prepare(
                    "UPDATE students SET kayit_durumu = 1, kayit_ucreti = ?, kayit_turu = ?, goruldu = 1 WHERE id = ?"
                )->execute([$fee, $kayitTuru, $id]);

                $user = Auth::user();
                $logNot = '🎓 KESİN KAYDA AKTARILDI! [Öğrenci No: ' . $studentNo . '] [Tür: ' . $kayitTuru . ']'
                    . ' - [Ücret: ' . number_format($fee, 0, '', '.') . ' TL]';
                $this->recordInterview(
                    $pdo,
                    $id,
                    (int) ($user['id'] ?? 0),
                    trim((string) ($user['full_name'] ?? 'Sistem')),
                    $logNot
                );

                if (class_exists('AuditService')) {
                    AuditService::log(
                        'BURSLULUK_CONVERT',
                        'bursluluk',
                        'student',
                        $userId,
                        [
                            'bursluluk_student_id' => $id,
                            'kayit_durumu'         => (int) ($bursStudent['kayit_durumu'] ?? 0),
                            'kayit_ucreti'         => (float) ($bursStudent['kayit_ucreti'] ?? 0),
                            'kayit_turu'           => $bursStudent['kayit_turu'] ?? null,
                        ],
                        [
                            'bursluluk_student_id' => $id,
                            'student_user_id'      => $userId,
                            'student_number'       => $studentNo,
                            'kayit_turu'           => $kayitTuru,
                            'kayit_ucreti'         => $fee,
                        ]
                    );
                }
                return 'Bursluluk kaydı «Kayıtlı» olarak işaretlendi.';
            },
            'success_url'    => static function (int $userId) use ($fee): string {
                $url = APP_BASE . '/panel/ogrenci/' . $userId . '/finans';
                if ($fee > 0) {
                    $url .= '?ucret=' . (int) round($fee);
                }
                return $url . '#ucret';
            },
        ]);
    }

    // ================================================================
    // PRIVATE HELPERS (Kesin Kayıt Aktarımı)
    // ================================================================

    /** Bursluluk talep türünden kayıt türü önerisi (kayıtlı tür varsa o). */
    private function defaultKayitTuru(array $s): string
    {
        $stored = trim((string) ($s['kayit_turu'] ?? ''));
        if (in_array($stored, self::KAYIT_TURLERI, true)) {
            return $stored;
        }
        $talepMap = [
            'Yaz + Kış'            => 'YAZ+KIŞ',
            'Sadece Yaz'           => 'SADECE YAZ',
            'Sadece Kış'           => 'SADECE KIŞ',
            'Sadece Deneme Sınavı' => 'SADECE DENEME',
            'Sadece Yayın'         => 'SADECE YAYIN',
        ];
        return $talepMap[trim((string) ($s['talep_turu'] ?? ''))] ?? 'YAZ+KIŞ';
    }

    /**
     * Kayıt türüne göre Finans sekmesine önerilecek ücret.
     * Daha önce elle girilmiş kayıt ücreti varsa o; yoksa bursluluk tablosundaki
     * burs sonrası tutar (Yaz+Kış = genel toplam).
     */
    public static function kesinKayitUcreti(array $s, string $kayitTuru): float
    {
        $kayitUcreti = (float) ($s['kayit_ucreti'] ?? 0);
        if ($kayitUcreti > 0 && trim((string) ($s['kayit_turu'] ?? '')) === $kayitTuru) {
            return round($kayitUcreti);
        }
        $fee = match ($kayitTuru) {
            'YAZ+KIŞ'      => (float) ($s['ucret_hepsi'] ?? 0),
            'SADECE KIŞ'   => (float) ($s['ucret_kis'] ?? 0),
            'SADECE YAZ'   => (float) ($s['yaz_ucreti'] ?? 0),
            'SADECE YAYIN' => (float) ($s['yayin_ucreti'] ?? 0),
            default        => 0.0,
        };
        return max(0.0, round($fee));
    }

    /** «9.SINIF» → «10. Sınıf» (bursluluk yeni dönem için: bir üst sınıf). */
    public static function nextSchoolGrade(string $sinif): string
    {
        if (!preg_match('/\d+/', $sinif, $m)) {
            return '';
        }
        $n = (int) $m[0] + 1;
        if ($n < 5) {
            return '';
        }
        return $n > 12 ? 'Mezun' : $n . '. Sınıf';
    }

    /**
     * Aynı ad soyad + telefonla yapılmış online bursluluk başvurusu (ana DB).
     * Telefon veli ya da öğrenci telefonuyla eşleşebilir; iptal edilenler hariç.
     */
    private function findOnlineApplication(PDO $mainDb, array $s): ?array
    {
        $phone = Phone::normalize((string) ($s['telefon'] ?? ''));
        $name  = self::foldName((string) ($s['ad_soyad'] ?? ''));
        if ($phone === null || $name === '') {
            return null;
        }
        try {
            if (!SchemaCache::tableExists($mainDb, 'bursluluk_applications')) {
                return null;
            }
            $pv = Phone::eqParams($phone);
            $st = $mainDb->prepare("
                SELECT ad_soyad, tc_no, okul_adi, ogrenci_telefon, veli_ad_soyad, veli_telefon
                FROM bursluluk_applications
                WHERE status <> 'iptal'
                  AND (
                    REPLACE(REPLACE(REPLACE(REPLACE(veli_telefon, ' ', ''), '-', ''), '(', ''), ')', '') IN (?, ?)
                    OR REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(ogrenci_telefon, ''), ' ', ''), '-', ''), '(', ''), ')', '') IN (?, ?)
                  )
                ORDER BY id DESC
                LIMIT 20
            ");
            $st->execute([$pv[0], $pv[1], $pv[0], $pv[1]]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (self::foldName((string) ($row['ad_soyad'] ?? '')) === $name) {
                    return $row;
                }
            }
        } catch (Throwable $e) {
            error_log('Bursluluk kesin kayıt başvuru eşleştirme: ' . $e->getMessage());
        }
        return null;
    }

    private static function foldName(string $v): string
    {
        return TrUpper::text(trim((string) preg_replace('/\s+/u', ' ', $v)));
    }

    /** Yeni Öğrenci Ekle penceresinin ön doldurma değerleri. */
    private function convertPrefill(array $s, ?array $app): array
    {
        [$first, $last] = $this->splitFullName((string) ($s['ad_soyad'] ?? ''));

        $veliPhone  = Phone::normalize((string) ($s['telefon'] ?? '')) ?? '';
        $veliFirst  = '';
        $veliLast   = '';
        $tc         = '';
        $school     = '';
        $studentTel = '';
        if ($app) {
            $tc         = preg_replace('/\D/', '', (string) ($app['tc_no'] ?? '')) ?? '';
            $school     = TrUpper::text((string) ($app['okul_adi'] ?? ''));
            $studentTel = Phone::normalize((string) ($app['ogrenci_telefon'] ?? '')) ?? '';
            [$veliFirst, $veliLast] = $this->splitFullName(TrUpper::text((string) ($app['veli_ad_soyad'] ?? '')));
            $appVeliTel = Phone::normalize((string) ($app['veli_telefon'] ?? ''));
            if ($appVeliTel !== null) {
                $veliPhone = $appVeliTel;
            }
        }

        $notes = 'BURSLULUK AKTARIMI';
        $burs  = (int) ($s['burs_orani'] ?? 0);
        if ($burs > 0) {
            $notes .= ' · BURS %' . $burs;
        }
        $teklif = TrUpper::text((string) ($s['teklif'] ?? ''));
        if ($teklif !== '') {
            $notes .= ' · ' . $teklif;
        }

        $old = [
            'first_name'   => TrUpper::text($first),
            'last_name'    => TrUpper::text($last),
            'tc_no'        => $tc,
            'phone'        => $studentTel,
            'school_name'  => $school,
            'school_grade' => self::nextSchoolGrade((string) ($s['sinif'] ?? '')),
            'city'         => IlIlce::DEFAULT_IL,
            'district'     => IlIlce::DEFAULT_ILCE,
            'term_id'      => TermController::activeTermId() ?? 0,
            'notes'        => $notes,
        ];
        if ($veliPhone !== '') {
            $old['veli_phone']        = [$veliPhone];
            $old['veli_first_name']   = [$veliFirst];
            $old['veli_last_name']    = [$veliLast];
            $old['veli_relationship'] = ['anne'];
            $old['veli_is_primary']   = [1];
        }
        return $old;
    }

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

    // ================================================================
    // ================================================================
    // 10. ONLİNE BURSLULUK BAŞVURULARI (/panel/bursluluk/basvurular)
    //     Eski bursluluk DB'sinden veri çekmez; tamamen yeni dönem
    //     bursluluk başvuru ve seans yoğunluk yönetimidir.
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

    private function bursRoomsReady(PDO $mainDb): bool
    {
        try {
            $t = $mainDb->query("SHOW TABLES LIKE 'bursluluk_rooms'");
            if (!$t || $t->fetchColumn() === false) {
                return false;
            }
            $cols = $mainDb->query("SHOW COLUMNS FROM bursluluk_applications")->fetchAll(PDO::FETCH_COLUMN);
            return in_array('room_id', $cols, true) && in_array('seat_no', $cols, true);
        } catch (Throwable $e) {
            return false;
        }
    }

    private function loadPublicBurslulukSettings(PDO $mainDb): array
    {
        $cfg = [
            'open'            => '1',
            'title'           => 'Bilge Tercih Ücretsiz Bursluluk Sınavı',
            'date'            => 'Sınav 2 gün boyunca 4 seansta yapılacaktır. Size en uygun gün ve seansı seçebilirsiniz.',
            'exam_day1'       => '',
            'exam_day2'       => '',
            'deadline'        => '',
            'rooms_published' => '0',
            'sessions'        => "1. Gün — Cumartesi 10:00 (1. Seans)\n1. Gün — Cumartesi 14:00 (2. Seans)\n2. Gün — Pazar 10:00 (3. Seans)\n2. Gün — Pazar 14:00 (4. Seans)",
            'note'            => 'Sınav ücretsizdir. Sınav saatinden en az 20 dakika önce kimlik belgeniz ve sınav giriş kartınızla kurumumuzda hazır bulunmanız rica olunur.',
        ];
        try {
            $rows = $mainDb->query("
                SELECT setting_key, setting_value
                FROM system_settings
                WHERE setting_key IN (
                    'bursluluk_applications_open',
                    'bursluluk_exam_title',
                    'bursluluk_exam_date',
                    'bursluluk_exam_day1',
                    'bursluluk_exam_day2',
                    'bursluluk_application_deadline',
                    'bursluluk_rooms_published',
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
            if (array_key_exists('bursluluk_exam_day1', $rows)) {
                $cfg['exam_day1'] = (string) $rows['bursluluk_exam_day1'];
            }
            if (array_key_exists('bursluluk_exam_day2', $rows)) {
                $cfg['exam_day2'] = (string) $rows['bursluluk_exam_day2'];
            }
            if (array_key_exists('bursluluk_application_deadline', $rows)) {
                $cfg['deadline'] = (string) $rows['bursluluk_application_deadline'];
            }
            if (array_key_exists('bursluluk_rooms_published', $rows)) {
                $cfg['rooms_published'] = (string) $rows['bursluluk_rooms_published'];
            }
            if (array_key_exists('bursluluk_exam_sessions', $rows)) {
                $cfg['sessions'] = (string) $rows['bursluluk_exam_sessions'];
            }
            if (array_key_exists('bursluluk_exam_note', $rows)) {
                $cfg['note'] = (string) $rows['bursluluk_exam_note'];
            }
        } catch (Throwable $ignore) {
        }
        return array_merge($cfg, BurslulukSms::loadSettings($mainDb));
    }

    private function upsertSystemSettings(PDO $mainDb, array $items): void
    {
        $cols = $mainDb->query("SHOW COLUMNS FROM system_settings")->fetchAll(PDO::FETCH_COLUMN);
        $chk  = $mainDb->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
        $upd  = $mainDb->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?");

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
    }

    private function parseSessionLines(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        return array_values(array_filter(array_map('trim', is_array($lines) ? $lines : []), fn($v) => $v !== ''));
    }

    /** Başvuru aramasında bakılan kolonlar (v64). */
    private const SEARCH_COLUMNS = ['ad_soyad', 'veli_ad_soyad', 'veli_telefon', 'ogrenci_telefon', 'application_no', 'okul_adi', 'tc_no'];

    /**
     * Süzgeç kolonlarının (takma adlı) SQL adları. Takma ad yalnız harf/rakam olabilir.
     * @return array<string,string>
     */
    public static function filterColumns(string $alias): array
    {
        $prefix = preg_match('/^[a-z][a-z0-9_]*$/i', $alias) ? $alias . '.' : '';
        $out = [];
        foreach (array_merge(['sinif', 'status', 'seans'], self::SEARCH_COLUMNS) as $col) {
            $out[$col] = $prefix . $col;
        }
        return $out;
    }

    private function buildApplicationsFilterSql(array $get, ?PDO $mainDb = null, string $alias = ''): array
    {
        $sinif  = trim((string) ($get['sinif'] ?? ''));
        $status = trim((string) ($get['status'] ?? ''));
        $seans  = trim((string) ($get['seans'] ?? ''));
        $q      = trim((string) ($get['q'] ?? ''));

        $where  = ['1=1'];
        $params = [];

        if ($mainDb !== null) {
            [$twA, $twpA] = $this->appTermWhere($mainDb, $alias);
            if ($twA !== '') {
                $where[] = ltrim(substr($twA, 5)); // baştaki " AND " atılır
                $params  = array_merge($params, $twpA);
            }
        }

        // v64: kolonlar takma adla burada yazılır (eski str_replace «veli_ad_soyad» içindeki
        // «ad_soyad LIKE ?» parçasını da değiştirip geçersiz bir «veli_» + «a.» kolon adı üretiyordu → arama 500 veriyordu)
        $c = self::filterColumns($alias);
        if ($sinif !== '') {
            $where[]  = $c['sinif'] . ' = ?';
            $params[] = $sinif;
        }
        if ($status !== '' && in_array($status, ['yeni', 'onaylandi', 'sinava_girdi', 'iptal'], true)) {
            $where[]  = $c['status'] . ' = ?';
            $params[] = $status;
        }
        if ($seans !== '') {
            $where[]  = $c['seans'] . ' = ?';
            $params[] = $seans;
        }
        if ($q !== '') {
            $like  = '%' . addcslashes(mb_substr($q, 0, 100), '\\%_') . '%';
            $parts = [];
            foreach (self::SEARCH_COLUMNS as $col) {
                $parts[]  = $c[$col] . ' LIKE ?';
                $params[] = $like;
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }

        return [
            'where'  => implode(' AND ', $where),
            'params' => $params,
            'filters' => [
                'sinif'  => $sinif,
                'status' => $status,
                'seans'  => $seans,
                'q'      => $q,
            ],
        ];
    }

    public function applications(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        $mainDb         = Database::getInstance()->getConnection();
        $tableReady     = $this->bursApplicationsTableExists($mainDb);
        $roomsReady     = $tableReady && $this->bursRoomsReady($mainDb);
        $settings       = $this->loadPublicBurslulukSettings($mainDb);
        $activeSessions = $this->parseSessionLines((string) ($settings['sessions'] ?? ''));

        $applications  = [];
        $stats         = ['total' => 0, 'aktif' => 0, 'external_aktif' => 0, 'internal_aktif' => 0, 'today' => 0, 'sinava_girdi' => 0];
        $sessionCounts = [];
        $classCounts   = [];
        $seansList     = $activeSessions;
        $filters       = ['sinif' => '', 'status' => '', 'seans' => '', 'q' => ''];

        foreach ($activeSessions as $sn) {
            $sessionCounts[$sn] = 0;
        }

        if ($tableReady) {
            $f       = $this->buildApplicationsFilterSql($_GET, $mainDb, $roomsReady ? 'a' : '');
            $filters = $f['filters'];

            if ($roomsReady) {
                $whereA = $f['where']; // takma ad buildApplicationsFilterSql içinde (v64)
                $stmt = $mainDb->prepare("
                    SELECT a.*, r.floor AS room_floor, r.name AS room_name
                    FROM bursluluk_applications a
                    LEFT JOIN bursluluk_rooms r ON r.id = a.room_id
                    WHERE {$whereA}
                    ORDER BY a.created_at DESC, a.id DESC
                ");
            } else {
                $stmt = $mainDb->prepare("
                    SELECT * FROM bursluluk_applications
                    WHERE {$f['where']}
                    ORDER BY created_at DESC, id DESC
                ");
            }
            $stmt->execute($f['params']);
            $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

            [$twA, $twpA]   = $this->appTermWhere($mainDb);
            $hasInternalCol = SchemaCache::columnExists($mainDb, 'bursluluk_applications', 'is_internal');
            $internalSelect = $hasInternalCol
                ? ",
                    SUM(CASE WHEN status <> 'iptal' AND COALESCE(is_internal, 0) = 0 THEN 1 ELSE 0 END) AS external_aktif,
                    SUM(CASE WHEN status <> 'iptal' AND COALESCE(is_internal, 0) = 1 THEN 1 ELSE 0 END) AS internal_aktif"
                : '';

            $statStmt = $mainDb->prepare("
                SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status <> 'iptal' THEN 1 ELSE 0 END) AS aktif,
                    SUM(CASE WHEN DATE(created_at) = CURDATE() AND status <> 'iptal' THEN 1 ELSE 0 END) AS today,
                    SUM(CASE WHEN status = 'sinava_girdi' THEN 1 ELSE 0 END) AS sinava_girdi{$internalSelect}
                FROM bursluluk_applications
                WHERE 1=1{$twA}
            ");
            $statStmt->execute($twpA);
            $statRow = $statStmt->fetch(PDO::FETCH_ASSOC);

            if ($statRow) {
                $aktifCnt = (int) ($statRow['aktif'] ?? 0);
                $stats = [
                    'total'          => (int) ($statRow['total'] ?? 0),
                    'aktif'          => $aktifCnt,
                    'external_aktif' => $hasInternalCol ? (int) ($statRow['external_aktif'] ?? 0) : $aktifCnt,
                    'internal_aktif' => $hasInternalCol ? (int) ($statRow['internal_aktif'] ?? 0) : 0,
                    'today'          => (int) ($statRow['today'] ?? 0),
                    'sinava_girdi'   => (int) ($statRow['sinava_girdi'] ?? 0),
                ];
            }

            $sStmt = $mainDb->prepare("
                SELECT seans, COUNT(*) AS cnt
                FROM bursluluk_applications
                WHERE status <> 'iptal' AND seans IS NOT NULL AND seans <> ''{$twA}
                GROUP BY seans
            ");
            $sStmt->execute($twpA);
            $sRows = $sStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($sRows as $sr) {
                $sn = (string) $sr['seans'];
                $sessionCounts[$sn] = (int) $sr['cnt'];
                if (!in_array($sn, $seansList, true)) {
                    $seansList[] = $sn;
                }
            }

            $cStmt = $mainDb->prepare("
                SELECT sinif, COUNT(*) AS cnt
                FROM bursluluk_applications
                WHERE status <> 'iptal'{$twA}
                GROUP BY sinif
            ");
            $cStmt->execute($twpA);
            $cRows = $cStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($cRows as $cr) {
                $classCounts[(string) $cr['sinif']] = (int) $cr['cnt'];
            }
        }

        $smsReady = false;
        try {
            if (!class_exists('SmsService', false)) {
                require_once APP_ROOT . '/core/SmsService.php';
            }
            $smsReady = SmsService::getInstance()->isReady();
        } catch (Throwable $ignore) {
        }

        $this->view('bursluluk/applications', $this->appTermViewData($mainDb) + [
            'page_title'     => 'Bursluluk — Online Başvurular',
            'extra_css'      => $this->extraCss(),
            'burs_tab'       => 'applications',
            'is_burs_admin'  => $this->isBursAdmin(),
            'can_modify'     => $this->canModifyInterview(),
            'tableReady'     => $tableReady,
            'roomsReady'     => $roomsReady,
            'smsReady'       => $smsReady,
            'settings'       => $settings,
            'activeSessions' => $activeSessions,
            'sessionCounts'  => $sessionCounts,
            'classCounts'    => $classCounts,
            'applications'   => $applications,
            'stats'          => $stats,
            'filters'        => $filters,
            'seansList'      => $seansList,
            'sinifList'      => ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'],
        ]);
    }

    public function exportApplicationsCsv(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_export', self::STAFF_ROLES);

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->bursApplicationsTableExists($mainDb)) {
            $this->flash('error', 'bursluluk_applications tablosu henüz oluşturulmamış.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $roomsReady = $this->bursRoomsReady($mainDb);
        $f          = $this->buildApplicationsFilterSql($_GET, $mainDb, $roomsReady ? 'a' : '');

        if ($roomsReady) {
            $whereA = $f['where']; // takma ad buildApplicationsFilterSql içinde (v64)
            $stmt = $mainDb->prepare("
                SELECT a.application_no, a.ad_soyad, a.tc_no, a.sinif, a.okul_adi, a.ogrenci_telefon,
                       a.veli_ad_soyad, a.veli_telefon, a.seans, r.floor AS room_floor, r.name AS room_name, a.seat_no,
                       a.status, a.notlar, a.created_at, a.updated_at
                FROM bursluluk_applications a
                LEFT JOIN bursluluk_rooms r ON r.id = a.room_id
                WHERE {$whereA}
                ORDER BY a.seans ASC, r.sort_order ASC, r.name ASC, a.seat_no ASC, a.sinif ASC, a.ad_soyad ASC
            ");
        } else {
            $stmt = $mainDb->prepare("
                SELECT application_no, ad_soyad, tc_no, sinif, okul_adi, ogrenci_telefon,
                       veli_ad_soyad, veli_telefon, seans, NULL AS room_floor, NULL AS room_name, NULL AS seat_no,
                       status, notlar, created_at, updated_at
                FROM bursluluk_applications
                WHERE {$f['where']}
                ORDER BY seans ASC, sinif ASC, ad_soyad ASC
            ");
        }
        $stmt->execute($f['params']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_EXPORT', 'bursluluk', 'applications', null, null, [
                'count'  => count($rows),
                'seans'  => (string) ($f['filters']['seans'] ?? ''),
                'sinif'  => (string) ($f['filters']['sinif'] ?? ''),
                'status' => (string) ($f['filters']['status'] ?? ''),
            ]);
        }

        $filename = 'bursluluk_yeni_basvurular_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'Başvuru No', 'Öğrenci Ad Soyad', 'TC Kimlik No', 'Sınıf', 'Okuduğu Okul',
            'Öğrenci Telefon', 'Veli Ad Soyad', 'Veli Telefon', 'Sınav Günü & Seansı',
            'Kat', 'Salon', 'Sıra No', 'Durum', 'Notlar', 'Başvuru Tarihi', 'Son Güncelleme',
        ], ';', '"', '\\');

        foreach ($rows as $r) {
            fputcsv($out, [
                self::csvSafe($r['application_no'] ?? ''),
                self::csvSafe($r['ad_soyad'] ?? ''),
                tc_display((string) ($r['tc_no'] ?? '')),
                self::csvSafe($r['sinif'] ?? ''),
                self::csvSafe($r['okul_adi'] ?? ''),
                Phone::display((string) ($r['ogrenci_telefon'] ?? '')),
                self::csvSafe($r['veli_ad_soyad'] ?? ''),
                Phone::display((string) ($r['veli_telefon'] ?? '')),
                self::csvSafe($r['seans'] ?? ''),
                self::csvSafe($r['room_floor'] ?? ''),
                self::csvSafe($r['room_name'] ?? ''),
                self::csvSafe($r['seat_no'] ?? ''),
                self::csvSafe($r['status'] ?? ''),
                self::csvSafe($r['notlar'] ?? ''),
                self::csvSafe($r['created_at'] ?? ''),
                self::csvSafe($r['updated_at'] ?? ''),
            ], ';', '"', '\\');
        }
        fclose($out);
        exit;
    }

    /** CSV formül enjeksiyonuna karşı hücre metnini korur (=, +, -, @, TAB, CR). */
    private static function csvSafe(mixed $v): string
    {
        $s = (string) ($v ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }

    public function saveApplicationSettings(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $mainDb         = Database::getInstance()->getConnection();
        $open           = !empty($_POST['bursluluk_applications_open']) ? '1' : '0';
        $roomsPublished = !empty($_POST['bursluluk_rooms_published']) ? '1' : '0';
        $title          = trim((string) ($_POST['bursluluk_exam_title'] ?? ''));
        $date           = trim((string) ($_POST['bursluluk_exam_date'] ?? ''));
        $day1           = trim((string) ($_POST['bursluluk_exam_day1'] ?? ''));
        $day2           = trim((string) ($_POST['bursluluk_exam_day2'] ?? ''));
        $deadline       = trim((string) ($_POST['bursluluk_application_deadline'] ?? ''));
        $seans          = trim((string) ($_POST['bursluluk_exam_sessions'] ?? ''));
        $note           = trim((string) ($_POST['bursluluk_exam_note'] ?? ''));

        if ($day1 !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day1)) {
            $day1 = '';
        }
        if ($day2 !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day2)) {
            $day2 = '';
        }
        if ($deadline !== '') {
            $deadline = str_replace('T', ' ', $deadline);
            if (strlen($deadline) === 16) {
                $deadline .= ':00';
            }
        }

        $smsItems = BurslulukSms::settingsForSave($_POST);
        $items    = array_merge([
            'bursluluk_applications_open'    => [$open, 'Bursluluk Başvuruları Açık', 'checkbox'],
            'bursluluk_rooms_published'      => [$roomsPublished, 'Sınav Salonları Duyurusu Yayında', 'checkbox'],
            'bursluluk_exam_title'           => [$title !== '' ? $title : 'Bilge Tercih Ücretsiz Bursluluk Sınavı', 'Bursluluk Sınavı Başlığı', 'text'],
            'bursluluk_exam_date'            => [$date, 'Bursluluk Sınavı Tarih / Bilgilendirme', 'text'],
            'bursluluk_exam_day1'            => [$day1, 'Bursluluk Sınavı 1. Gün Tarihi', 'text'],
            'bursluluk_exam_day2'            => [$day2, 'Bursluluk Sınavı 2. Gün Tarihi', 'text'],
            'bursluluk_application_deadline' => [$deadline, 'Son Başvuru ve Seans Değiştirme Tarihi', 'text'],
            'bursluluk_exam_sessions'        => [$seans, 'Sınav Günleri ve Seansları', 'textarea'],
            'bursluluk_exam_note'            => [$note, 'Sınav Giriş Belgesi Notu', 'textarea'],
        ], $smsItems);

        try {
            $this->upsertSystemSettings($mainDb, $items);

            if (class_exists('AuditService')) {
                AuditService::log('BURSLULUK_SETTINGS_UPDATE', 'bursluluk', 'system_settings', null, null, [
                    'open'                => $open,
                    'rooms_published'     => $roomsPublished,
                    'exam_day1'           => $day1,
                    'exam_day2'           => $day2,
                    'deadline'            => $deadline,
                    'sms_veli_enabled'    => $smsItems['bursluluk_sms_veli_enabled'][0],
                    'sms_ogrenci_enabled' => $smsItems['bursluluk_sms_ogrenci_enabled'][0],
                    'sms_seans_enabled'   => $smsItems['bursluluk_sms_seans_enabled'][0],
                ]);
            }

            $this->flash('success', 'Online bursluluk tarih, seans, duyuru ve otomatik SMS ayarları güncellendi.');
        } catch (Throwable $e) {
            error_log('saveApplicationSettings error: ' . $e->getMessage());
            $this->flash('error', 'Ayarlar kaydedilirken hata oluştu: ' . $e->getMessage());
        }

        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function updateApplicationStatus(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? ''));
        $valid  = ['yeni', 'onaylandi', 'sinava_girdi', 'iptal'];

        if ($id <= 0 || !in_array($status, $valid, true)) {
            $this->flash('error', 'Geçersiz başvuru veya durum.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $mainDb       = Database::getInstance()->getConnection();
        [$twA, $twpA] = $this->appTermWhere($mainDb);
        $st           = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ?{$twA} LIMIT 1");
        $st->execute(array_merge([$id], $twpA));
        $app = $st->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            $this->flash('error', 'Başvuru kaydı bu çalışma döneminde bulunamadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $roomsReady   = $this->bursRoomsReady($mainDb);
        $checkinReady = BurslulukCheckin::has($mainDb);
        $prevStatus   = (string) ($app['status'] ?? '');

        $sets   = ['status = ?', 'updated_at = NOW()'];
        $qArgs  = [$status];
        $notes  = [];

        if ($status === 'iptal') {
            if ($roomsReady) {
                $sets[] = 'room_id = NULL';
                $sets[] = 'seat_no = NULL';
                if (!empty($app['room_id'])) {
                    $notes[] = 'salon/sıra ataması temizlendi';
                }
            }
            if ($checkinReady) {
                $sets[] = 'checked_in_at = NULL';
                $sets[] = 'checked_in_by = NULL';
                $sets[] = 'checkin_method = NULL';
            }
        } elseif (in_array($status, ['onaylandi', 'yeni'], true)) {
            if ($checkinReady) {
                $sets[] = 'checked_in_at = NULL';
                $sets[] = 'checked_in_by = NULL';
                $sets[] = 'checkin_method = NULL';
            }
        } elseif ($status === 'sinava_girdi' && $prevStatus !== 'sinava_girdi' && $checkinReady) {
            $sets[]  = 'checked_in_at = NOW()';
            $sets[]  = 'checked_in_by = ?';
            $sets[]  = 'checkin_method = ?';
            $qArgs[] = Auth::id() ?: null;
            $qArgs[] = 'manuel';
        }

        $qArgs[] = $id;
        $mainDb->prepare('UPDATE bursluluk_applications SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($qArgs);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_APP_STATUS', 'bursluluk', 'bursluluk_applications', $id, ['status' => $prevStatus], ['status' => $status]);
        }

        $suffix = !empty($notes) ? ' (' . implode(', ', $notes) . ')' : '';
        $this->flash('success', $app['ad_soyad'] . ' başvuru durumu güncellendi' . $suffix . '.');
        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function updateApplicationSession(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();

        $id       = (int) ($params['id'] ?? 0);
        $newSeans = trim((string) ($_POST['seans'] ?? ''));

        if ($id <= 0 || $newSeans === '') {
            $this->flash('error', 'Geçersiz başvuru veya seans.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $mainDb       = Database::getInstance()->getConnection();
        [$twA, $twpA] = $this->appTermWhere($mainDb);
        $st           = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ?{$twA} LIMIT 1");
        $st->execute(array_merge([$id], $twpA));
        $app = $st->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            $this->flash('error', 'Başvuru kaydı bu çalışma döneminde bulunamadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        if (in_array((string) ($app['status'] ?? ''), ['iptal', 'sinava_girdi'], true)) {
            $this->flash('error', 'İptal edilmiş veya sınava giriş yapmış başvurunun seansı değiştirilemez.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $settings      = $this->loadPublicBurslulukSettings($mainDb);
        $validSessions = $this->parseSessionLines((string) ($settings['sessions'] ?? ''));
        if (!empty($validSessions) && !in_array($newSeans, $validSessions, true)) {
            $this->flash('error', 'Lütfen tanımlı seans listesinden geçerli bir seans seçin.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $newSeans = mb_substr($newSeans, 0, 120, 'UTF-8');
        $oldSeans = trim((string) ($app['seans'] ?? ''));
        if ($oldSeans === $newSeans) {
            $this->flash('info', $app['ad_soyad'] . ' zaten "' . $newSeans . '" seansında; değişiklik yapılmadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $roomsReady = $this->bursRoomsReady($mainDb);
        $hadRoom    = $roomsReady && !empty($app['room_id']);
        if ($roomsReady) {
            $mainDb->prepare("UPDATE bursluluk_applications SET seans = ?, room_id = NULL, seat_no = NULL, updated_at = NOW() WHERE id = ?")
                ->execute([$newSeans, $id]);
        } else {
            $mainDb->prepare("UPDATE bursluluk_applications SET seans = ?, updated_at = NOW() WHERE id = ?")
                ->execute([$newSeans, $id]);
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_APP_SESSION', 'bursluluk', 'bursluluk_applications', $id, ['seans' => $oldSeans], ['seans' => $newSeans]);
        }

        $msg = $app['ad_soyad'] . ' sınav seansı "' . $newSeans . '" olarak güncellendi';
        if ($hadRoom) {
            $msg .= ' (önceki salon/sıra ataması sıfırlandı)';
        }
        $this->flash('success', $msg . '.');
        $this->redirect('/panel/bursluluk/basvurular');
    }

    public function deleteApplication(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_delete', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $id           = (int) ($params['id'] ?? 0);
        $mainDb       = Database::getInstance()->getConnection();
        [$twA, $twpA] = $this->appTermWhere($mainDb);
        $st           = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ?{$twA} LIMIT 1");
        $st->execute(array_merge([$id], $twpA));
        $app = $st->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            $this->flash('error', 'Başvuru kaydı bu çalışma döneminde bulunamadı.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        if ((string) ($app['status'] ?? '') === 'sinava_girdi') {
            $this->flash('error', 'Sınava giriş yapmış başvuru silinemez.');
            $this->redirect('/panel/bursluluk/basvurular');
        }

        $adSoyad = trim((string) ($app['ad_soyad'] ?? ''));
        $appNo   = trim((string) ($app['application_no'] ?? ''));
        $baslik  = $adSoyad !== '' ? $adSoyad : ('Başvuru #' . $id);
        if ($appNo !== '') {
            $baslik .= ' — BAŞVURU NO ' . $appNo;
        }
        TrashBin::remove($mainDb, 'bursluluk_basvuru', $baslik, [['bursluluk_applications', 'id = ?', [$id]]], [], Auth::id());

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_APP_DELETE', 'bursluluk', 'bursluluk_applications', $id, [
                'application_no' => $app['application_no'],
                'ad_soyad'       => $app['ad_soyad'],
            ], null);
        }

        $this->flash('success', $app['ad_soyad'] . ' (' . $app['application_no'] . ') başvurusu Çöp Kutusu\'na taşındı.');
        $this->redirect('/panel/bursluluk/basvurular');
    }

    // ================================================================
    // 11. SINAV SALONLARI & OTOMATİK RASTGELE DAĞITIM (/panel/bursluluk/salonlar)
    // ================================================================

    public function rooms(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        $mainDb         = Database::getInstance()->getConnection();
        $tableReady     = $this->bursApplicationsTableExists($mainDb);
        $roomsReady     = $tableReady && $this->bursRoomsReady($mainDb);
        $settings       = $this->loadPublicBurslulukSettings($mainDb);
        $activeSessions = $this->parseSessionLines((string) ($settings['sessions'] ?? ''));

        $seansList = $activeSessions;
        if ($tableReady) {
            [$twA, $twpA] = $this->appTermWhere($mainDb);
            $dbsStmt = $mainDb->prepare("
                SELECT DISTINCT seans FROM bursluluk_applications
                WHERE status <> 'iptal' AND seans IS NOT NULL AND seans <> ''{$twA}
                ORDER BY seans
            ");
            $dbsStmt->execute($twpA);
            $dbSeans = $dbsStmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($dbSeans as $s) {
                if (!in_array((string) $s, $seansList, true)) {
                    $seansList[] = (string) $s;
                }
            }
        }

        $selectedSeans = trim((string) ($_GET['seans'] ?? ''));
        if ($selectedSeans === '' && !empty($seansList)) {
            $selectedSeans = $seansList[0];
        }

        $rooms           = [];
        $roomStudents    = [];
        $classSummary    = [];
        $totalCapacity   = 0;
        $totalAssigned   = 0;
        $totalUnassigned = 0;
        $sinifList       = ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'];

        foreach ($sinifList as $snf) {
            $classSummary[$snf] = ['total' => 0, 'assigned' => 0, 'unassigned' => 0];
        }

        if ($roomsReady) {
            $rooms = $mainDb->query("
                SELECT * FROM bursluluk_rooms
                ORDER BY is_active DESC, sort_order ASC, floor ASC, name ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rooms as $r) {
                if ((int) $r['is_active'] === 1) {
                    $totalCapacity += (int) $r['capacity'];
                }
            }

            if ($selectedSeans !== '') {
                $cStmt = $mainDb->prepare("
                    SELECT sinif,
                           COUNT(*) AS total_cnt,
                           SUM(CASE WHEN room_id IS NOT NULL THEN 1 ELSE 0 END) AS assigned_cnt
                    FROM bursluluk_applications
                    WHERE seans = ? AND status <> 'iptal'{$twA}
                    GROUP BY sinif
                ");
                $cStmt->execute(array_merge([$selectedSeans], $twpA));
                foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $snf  = (string) $row['sinif'];
                    $tot  = (int) $row['total_cnt'];
                    $asgn = (int) $row['assigned_cnt'];
                    $un   = $tot - $asgn;
                    $classSummary[$snf] = ['total' => $tot, 'assigned' => $asgn, 'unassigned' => $un];
                    $totalAssigned   += $asgn;
                    $totalUnassigned += $un;
                }

                $aStmt = $mainDb->prepare("
                    SELECT id, application_no, ad_soyad, tc_no, sinif, okul_adi, veli_telefon, room_id, seat_no
                    FROM bursluluk_applications
                    WHERE seans = ? AND status <> 'iptal' AND room_id IS NOT NULL{$twA}
                    ORDER BY room_id ASC, seat_no ASC, ad_soyad ASC
                ");
                $aStmt->execute(array_merge([$selectedSeans], $twpA));
                foreach ($aStmt->fetchAll(PDO::FETCH_ASSOC) as $stRow) {
                    $rid = (int) $stRow['room_id'];
                    $roomStudents[$rid][] = $stRow;
                }
            }
        }

        $this->view('bursluluk/rooms', $this->appTermViewData($mainDb) + [
            'page_title'      => 'Bursluluk — Sınav Salonları & Dağıtım',
            'extra_css'       => $this->extraCss(),
            'burs_tab'        => 'rooms',
            'is_burs_admin'   => $this->isBursAdmin(),
            'tableReady'      => $tableReady,
            'roomsReady'      => $roomsReady,
            'settings'        => $settings,
            'seansList'       => $seansList,
            'selectedSeans'   => $selectedSeans,
            'rooms'           => $rooms,
            'roomStudents'    => $roomStudents,
            'classSummary'    => $classSummary,
            'sinifList'       => $sinifList,
            'totalCapacity'   => $totalCapacity,
            'totalAssigned'   => $totalAssigned,
            'totalUnassigned' => $totalUnassigned,
        ]);
    }

    public function storeRoom(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $mainDb   = Database::getInstance()->getConnection();
        $floor    = trim((string) ($_POST['floor'] ?? ''));
        $name     = trim((string) ($_POST['name'] ?? ''));
        $capacity = max(1, min(500, (int) ($_POST['capacity'] ?? 20)));
        $notes    = trim((string) ($_POST['notes'] ?? ''));
        $seans    = trim((string) ($_POST['return_seans'] ?? ''));

        if ($floor === '' || $name === '') {
            $this->flash('error', 'Kat ve Salon adı zorunludur.');
            $this->redirect('/panel/bursluluk/salonlar' . ($seans !== '' ? '?seans=' . urlencode($seans) : ''));
        }

        $maxOrder = (int) $mainDb->query("SELECT COALESCE(MAX(sort_order), 0) FROM bursluluk_rooms")->fetchColumn();
        $mainDb->prepare("
            INSERT INTO bursluluk_rooms (floor, name, capacity, sort_order, notes, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
        ")->execute([
            mb_substr($floor, 0, 60, 'UTF-8'),
            mb_substr($name, 0, 100, 'UTF-8'),
            $capacity,
            $maxOrder + 1,
            $notes !== '' ? mb_substr($notes, 0, 255, 'UTF-8') : null,
        ]);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_ROOM_CREATE', 'bursluluk', 'bursluluk_rooms', (int) $mainDb->lastInsertId(), null, [
                'floor' => $floor, 'name' => $name, 'capacity' => $capacity,
            ]);
        }

        $this->flash('success', "{$floor} — {$name} ({$capacity} sıra) salonu eklendi.");
        $this->redirect('/panel/bursluluk/salonlar' . ($seans !== '' ? '?seans=' . urlencode($seans) : ''));
    }

    public function updateRoom(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $id       = (int) ($params['id'] ?? 0);
        $mainDb   = Database::getInstance()->getConnection();
        $floor    = trim((string) ($_POST['floor'] ?? ''));
        $name     = trim((string) ($_POST['name'] ?? ''));
        $capacity = max(1, min(500, (int) ($_POST['capacity'] ?? 20)));
        $notes    = trim((string) ($_POST['notes'] ?? ''));
        $isActive = !empty($_POST['is_active']) ? 1 : 0;
        $seans    = trim((string) ($_POST['return_seans'] ?? ''));
        $retUrl   = '/panel/bursluluk/salonlar' . ($seans !== '' ? '?seans=' . urlencode($seans) : '');

        if ($id <= 0 || $floor === '' || $name === '') {
            $this->flash('error', 'Geçersiz salon bilgisi.');
            $this->redirect($retUrl);
        }

        $oldSt = $mainDb->prepare("SELECT * FROM bursluluk_rooms WHERE id = ? LIMIT 1");
        $oldSt->execute([$id]);
        $oldRoom = $oldSt->fetch(PDO::FETCH_ASSOC);
        if (!$oldRoom) {
            $this->flash('error', 'Salon kaydı bulunamadı.');
            $this->redirect($retUrl);
        }

        if ($this->bursRoomsReady($mainDb)) {
            $occSt = $mainDb->prepare("
                SELECT seans, COUNT(*) AS cnt
                FROM bursluluk_applications
                WHERE room_id = ? AND status <> 'iptal'
                GROUP BY seans
            ");
            $occSt->execute([$id]);
            $maxOcc   = 0;
            $totalOcc = 0;
            foreach ($occSt->fetchAll(PDO::FETCH_ASSOC) as $or) {
                $c = (int) ($or['cnt'] ?? 0);
                $totalOcc += $c;
                if ($c > $maxOcc) {
                    $maxOcc = $c;
                }
            }
            if ($capacity < $maxOcc) {
                $this->flash('error', "Bu salonda aktif bir seansta {$maxOcc} öğrenci kayıtlı; kapasite {$maxOcc} altına düşürülemez.");
                $this->redirect($retUrl);
            }
            if ($isActive === 0 && $totalOcc > 0) {
                $this->flash('error', "Bu salona atanmış {$totalOcc} aktif öğrenci var. Pasife almadan önce salon dağıtımını temizleyin.");
                $this->redirect($retUrl);
            }
        }

        $mainDb->prepare("
            UPDATE bursluluk_rooms
            SET floor = ?, name = ?, capacity = ?, notes = ?, is_active = ?
            WHERE id = ?
        ")->execute([
            mb_substr($floor, 0, 60, 'UTF-8'),
            mb_substr($name, 0, 100, 'UTF-8'),
            $capacity,
            $notes !== '' ? mb_substr($notes, 0, 255, 'UTF-8') : null,
            $isActive,
            $id,
        ]);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_ROOM_UPDATE', 'bursluluk', 'bursluluk_rooms', $id, [
                'floor' => $oldRoom['floor'] ?? null, 'name' => $oldRoom['name'] ?? null,
                'capacity' => (int) ($oldRoom['capacity'] ?? 0), 'is_active' => (int) ($oldRoom['is_active'] ?? 0),
            ], [
                'floor' => $floor, 'name' => $name, 'capacity' => $capacity, 'is_active' => $isActive,
            ]);
        }

        $this->flash('success', "{$floor} — {$name} güncellendi.");
        $this->redirect($retUrl);
    }

    public function deleteRoom(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_delete', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $seans  = trim((string) ($_POST['return_seans'] ?? ''));
        $retUrl = '/panel/bursluluk/salonlar' . ($seans !== '' ? '?seans=' . urlencode($seans) : '');
        $mainDb = Database::getInstance()->getConnection();

        if ($id <= 0) {
            $this->redirect('/panel/bursluluk/salonlar');
        }

        $st = $mainDb->prepare("SELECT * FROM bursluluk_rooms WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $room = $st->fetch(PDO::FETCH_ASSOC);
        if (!$room) {
            $this->flash('error', 'Salon kaydı bulunamadı.');
            $this->redirect($retUrl);
        }

        $roomsReady = $this->bursRoomsReady($mainDb);
        if ($roomsReady) {
            $enteredSt = $mainDb->prepare("SELECT COUNT(*) FROM bursluluk_applications WHERE room_id = ? AND status = 'sinava_girdi'");
            $enteredSt->execute([$id]);
            $enteredCnt = (int) $enteredSt->fetchColumn();
            if ($enteredCnt > 0) {
                $this->flash('error', "Bu salonda sınava giriş yapmış {$enteredCnt} öğrenci bulunduğu için salon silinemez.");
                $this->redirect($retUrl);
            }
        }

        $roomName  = trim((string) ($room['name'] ?? ''));
        $roomFloor = trim((string) ($room['floor'] ?? ''));
        $baslik    = $roomName !== '' ? ($roomFloor !== '' ? $roomFloor . ' — ' . $roomName : $roomName) : ('Salon #' . $id);

        try {
            $mainDb->beginTransaction();
            if ($roomsReady) {
                $mainDb->prepare("UPDATE bursluluk_applications SET room_id = NULL, seat_no = NULL WHERE room_id = ? AND status <> 'sinava_girdi'")->execute([$id]);
            }
            TrashBin::remove($mainDb, 'bursluluk_salon', $baslik, [['bursluluk_rooms', 'id = ?', [$id]]], [], Auth::id());
            $mainDb->commit();
        } catch (Throwable $e) {
            if ($mainDb->inTransaction()) {
                $mainDb->rollBack();
            }
            error_log('deleteRoom error: ' . $e->getMessage());
            $this->flash('error', 'Salon silinirken hata oluştu; hiçbir değişiklik yapılmadı.');
            $this->redirect($retUrl);
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_ROOM_DELETE', 'bursluluk', 'bursluluk_rooms', $id, null, null);
        }

        $this->flash('success', 'Salon Çöp Kutusu\'na taşındı ve o salondaki atamalar sıfırlandı.');
        $this->redirect($retUrl);
    }

    public function autoAssignRooms(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $mainDb = Database::getInstance()->getConnection();
        $seans  = trim((string) ($_POST['seans'] ?? ''));
        $mode   = trim((string) ($_POST['mode'] ?? 'only_unassigned'));
        $rawSiniflar = $_POST['sinifler'] ?? [];
        $rawRoomIds  = $_POST['room_ids'] ?? [];

        $allowedSiniflar = ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'];
        $sinifler = array_values(array_intersect(
            $allowedSiniflar,
            is_array($rawSiniflar) ? array_map('strval', $rawSiniflar) : [$rawSiniflar]
        ));
        $roomIds = array_values(array_filter(
            array_map('intval', is_array($rawRoomIds) ? $rawRoomIds : []),
            fn($v) => $v > 0
        ));

        $retUrl = '/panel/bursluluk/salonlar' . ($seans !== '' ? '?seans=' . urlencode($seans) : '');

        if (!$this->bursRoomsReady($mainDb)) {
            $this->flash('error', 'Sınav salonu tablosu hazır değil. Önce Migrasyon Merkezi → Kart 8 çalıştırılmalıdır.');
            $this->redirect($retUrl);
        }
        if ($seans === '') {
            $this->flash('error', 'Lütfen dağıtım yapılacak sınav seansını seçin.');
            $this->redirect($retUrl);
        }
        if (empty($sinifler)) {
            $this->flash('error', 'Lütfen en az bir sınıf düzeyi seçin.');
            $this->redirect($retUrl);
        }
        if (empty($roomIds)) {
            $this->flash('error', 'Lütfen dağıtım yapılacak en az bir sınav salonu seçin.');
            $this->redirect($retUrl);
        }

        $lockAcquired  = false;
        $lockSupported = true;
        try {
            $lk  = $mainDb->query("SELECT GET_LOCK('bt_burs_rooms_assign', 10)");
            $res = $lk ? $lk->fetchColumn() : null;
            if ($res === 0 || $res === '0') {
                $this->flash('warning', 'Başka bir yönetici şu an salon dağıtımı yapıyor, lütfen birkaç saniye sonra tekrar deneyin.');
                $this->redirect($retUrl);
            }
            $lockAcquired = ($res === 1 || $res === '1');
        } catch (Throwable $ignore) {
            $lockSupported = false; // MySQL dışı sürücülerde (ör. SQLite) danışma kilidi yok
        }

        try {
            $mainDb->beginTransaction();

            // 1. Seçili sınıfların eski atamalarını sıfırlama modu seçildiyse temizle (sinava_girdi korunur!)
            $sinifPh = implode(',', array_fill(0, count($sinifler), '?'));
            [$twA, $twpA] = $this->appTermWhere($mainDb);
            if ($mode === 'reset_scope') {
                $clrSql = "UPDATE bursluluk_applications SET room_id = NULL, seat_no = NULL WHERE seans = ? AND sinif IN ({$sinifPh}) AND status NOT IN ('iptal', 'sinava_girdi'){$twA}";
                $mainDb->prepare($clrSql)->execute(array_merge([$seans], $sinifler, $twpA));
            }

            // 2. Dağıtılacak (atanmamış ve henüz sınava girmemiş) öğrencileri çek
            $appSql = "
                SELECT id, ad_soyad, sinif
                FROM bursluluk_applications
                WHERE seans = ? AND sinif IN ({$sinifPh}) AND status NOT IN ('iptal', 'sinava_girdi') AND room_id IS NULL{$twA}
            ";
            $appStmt = $mainDb->prepare($appSql);
            $appStmt->execute(array_merge([$seans], $sinifler, $twpA));
            $candidates = $appStmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($candidates)) {
                $mainDb->rollBack();
                $this->flash('info', 'Seçili seans ve sınıflarda dağıtılmayı bekleyen (salonsuz) aktif başvuru bulunmuyor.');
                $this->redirect($retUrl);
            }

            // 3. Kriptografik güvenli Fisher-Yates rastgele karıştırma
            $cnt = count($candidates);
            for ($i = $cnt - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$candidates[$i], $candidates[$j]] = [$candidates[$j], $candidates[$i]];
            }

            // 4. Seçili aktif salonları çek
            $roomPh = implode(',', array_fill(0, count($roomIds), '?'));
            $rStmt  = $mainDb->prepare("
                SELECT id, floor, name, capacity
                FROM bursluluk_rooms
                WHERE id IN ({$roomPh}) AND is_active = 1
                ORDER BY sort_order ASC, floor ASC, name ASC
            ");
            $rStmt->execute($roomIds);
            $targetRooms = $rStmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($targetRooms)) {
                $mainDb->rollBack();
                $this->flash('error', 'Seçilen salonlardan hiçbiri aktif değil.');
                $this->redirect($retUrl);
            }

            // 5. Her hedef salondaki boş koltuk havuzunu oluştur (sinava_girdi koltukları dolu sayılır!)
            $occStmt = $mainDb->prepare("
                SELECT seat_no FROM bursluluk_applications
                WHERE seans = ? AND room_id = ? AND status <> 'iptal' AND seat_no IS NOT NULL{$twA}
            ");
            $freeSlots = [];
            foreach ($targetRooms as $rm) {
                $rid = (int) $rm['id'];
                $cap = (int) $rm['capacity'];
                $occStmt->execute(array_merge([$seans, $rid], $twpA));
                $taken = array_flip(array_map('intval', $occStmt->fetchAll(PDO::FETCH_COLUMN)));
                for ($seat = 1; $seat <= $cap; $seat++) {
                    if (!isset($taken[$seat])) {
                        $freeSlots[] = ['room_id' => $rid, 'seat_no' => $seat];
                    }
                }
            }

            // 6. Karıştırılmış öğrencileri boş koltuklara yerleştir
            $updStmt   = $mainDb->prepare("UPDATE bursluluk_applications SET room_id = ?, seat_no = ? WHERE id = ? AND status NOT IN ('iptal', 'sinava_girdi') AND room_id IS NULL");
            $assigned  = 0;
            $overflow  = 0;
            $usedRooms = [];

            foreach ($candidates as $idx => $cand) {
                if (!isset($freeSlots[$idx])) {
                    $overflow++;
                    continue;
                }
                $slot = $freeSlots[$idx];
                $updStmt->execute([$slot['room_id'], $slot['seat_no'], (int) $cand['id']]);
                if ($updStmt->rowCount() > 0) {
                    $usedRooms[$slot['room_id']] = true;
                    $assigned++;
                }
            }

            $mainDb->commit();

            if (class_exists('AuditService')) {
                AuditService::log('BURSLULUK_ROOM_AUTOASSIGN', 'bursluluk', 'bursluluk_applications', null, null, [
                    'seans'      => $seans,
                    'sinifler'   => $sinifler,
                    'mode'       => $mode,
                    'assigned'   => $assigned,
                    'overflow'   => $overflow,
                    'room_count' => count($usedRooms),
                ]);
            }

            $sinifText = implode(', ', $sinifler);
            if ($overflow > 0) {
                $this->flash('warning', "{$assigned} öğrenci ({$sinifText}) " . count($usedRooms) . " salona rastgele dağıtıldı; ancak {$overflow} öğrenci için boş sıra kalmadı! Lütfen yeni salon ekleyin veya sıra kapasitesini artırın.");
            } else {
                $this->flash('success', "{$assigned} öğrenci ({$sinifText}) " . count($usedRooms) . " salona rastgele dağıtıldı.");
            }
        } catch (Throwable $e) {
            if ($mainDb->inTransaction()) {
                $mainDb->rollBack();
            }
            error_log('autoAssignRooms error: ' . $e->getMessage());
            $this->flash('error', 'Otomatik dağıtım sırasında hata oluştu: ' . $e->getMessage());
        } finally {
            if ($lockSupported && $lockAcquired) {
                try {
                    $mainDb->query("SELECT RELEASE_LOCK('bt_burs_rooms_assign')");
                } catch (Throwable $ignore) {
                }
            }
        }

        $this->redirect($retUrl);
    }

    public function clearRoomAssignments(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $mainDb = Database::getInstance()->getConnection();
        $seans  = trim((string) ($_POST['seans'] ?? ''));
        $roomId = (int) ($_POST['room_id'] ?? 0);
        $retUrl = '/panel/bursluluk/salonlar' . ($seans !== '' ? '?seans=' . urlencode($seans) : '');

        if (!$this->bursRoomsReady($mainDb) || $seans === '') {
            $this->redirect($retUrl);
        }

        [$twA, $twpA] = $this->appTermWhere($mainDb);
        if ($roomId > 0) {
            $sk = $mainDb->prepare("SELECT COUNT(*) FROM bursluluk_applications WHERE seans = ? AND room_id = ? AND status = 'sinava_girdi'{$twA}");
            $sk->execute(array_merge([$seans, $roomId], $twpA));
            $skipped = (int) $sk->fetchColumn();

            $st = $mainDb->prepare("UPDATE bursluluk_applications SET room_id = NULL, seat_no = NULL WHERE seans = ? AND room_id = ? AND status <> 'sinava_girdi'{$twA}");
            $st->execute(array_merge([$seans, $roomId], $twpA));
            $cnt = $st->rowCount();
            $note = $skipped > 0 ? " (Sınava giriş yapmış {$skipped} öğrencinin salon/sıra kaydı korundu.)" : '';
            $this->flash('info', "Seçili salondaki {$cnt} öğrencinin ataması temizlendi." . $note);
        } else {
            $sk = $mainDb->prepare("SELECT COUNT(*) FROM bursluluk_applications WHERE seans = ? AND room_id IS NOT NULL AND status = 'sinava_girdi'{$twA}");
            $sk->execute(array_merge([$seans], $twpA));
            $skipped = (int) $sk->fetchColumn();

            $st = $mainDb->prepare("UPDATE bursluluk_applications SET room_id = NULL, seat_no = NULL WHERE seans = ? AND status <> 'sinava_girdi'{$twA}");
            $st->execute(array_merge([$seans], $twpA));
            $cnt = $st->rowCount();
            $note = $skipped > 0 ? " (Sınava giriş yapmış {$skipped} öğrencinin salon/sıra kaydı korundu.)" : '';
            $this->flash('info', "Bu seanstaki tüm ({$cnt}) salon atamaları sıfırlandı." . $note);
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_ROOM_CLEAR', 'bursluluk', 'bursluluk_applications', $roomId ?: null, null, [
                'seans' => $seans, 'cleared' => $cnt, 'skipped_entered' => $skipped,
            ]);
        }

        $this->redirect($retUrl);
    }

    public function toggleRoomsPublish(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $mainDb = Database::getInstance()->getConnection();
        $pub    = ((string) ($_POST['publish'] ?? '0') === '1') ? '1' : '0';
        $seans  = trim((string) ($_POST['return_seans'] ?? ''));

        $this->upsertSystemSettings($mainDb, [
            'bursluluk_rooms_published' => [$pub, 'Sınav Salonları Duyurusu Yayında', 'checkbox'],
        ]);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_ROOMS_PUBLISH', 'bursluluk', 'system_settings', null, null, ['published' => $pub]);
        }

        if ($pub === '1') {
            $this->flash('success', 'Sınav salonları YAYINA ALINDI! Öğrenciler artık bilgetercih.com/bursluluk üzerinden Kat, Salon ve Sıra numaralarını görebilir.');
        } else {
            $this->flash('info', 'Sınav salonu duyurusu gizlendi (taslak mod).');
        }

        $this->redirect('/panel/bursluluk/salonlar' . ($seans !== '' ? '?seans=' . urlencode($seans) : ''));
    }

    public function printRoomList(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_read', self::STAFF_ROLES);

        $id     = (int) ($params['id'] ?? 0);
        $seans  = trim((string) ($_GET['seans'] ?? ''));
        $mainDb = Database::getInstance()->getConnection();

        if (!$this->bursRoomsReady($mainDb) || $id <= 0) {
            $this->flash('error', 'Salon bulunamadı.');
            $this->redirect('/panel/bursluluk/salonlar');
        }

        $rStmt = $mainDb->prepare("SELECT * FROM bursluluk_rooms WHERE id = ? LIMIT 1");
        $rStmt->execute([$id]);
        $room = $rStmt->fetch(PDO::FETCH_ASSOC);

        if (!$room) {
            $this->flash('error', 'Salon bulunamadı.');
            $this->redirect('/panel/bursluluk/salonlar');
        }

        [$twA, $twpA] = $this->appTermWhere($mainDb);
        $rsStmt = $mainDb->prepare("
            SELECT DISTINCT seans
            FROM bursluluk_applications
            WHERE room_id = ? AND status <> 'iptal' AND seans <> ''{$twA}
            ORDER BY seans ASC
        ");
        $rsStmt->execute(array_merge([$id], $twpA));
        $roomSessions = array_values(array_filter(array_map('strval', $rsStmt->fetchAll(PDO::FETCH_COLUMN))));

        if ($seans === '' && !empty($roomSessions)) {
            $seans = $roomSessions[0];
        }

        $settings = $this->loadPublicBurslulukSettings($mainDb);
        $sql      = "SELECT * FROM bursluluk_applications WHERE room_id = ? AND status <> 'iptal'";
        $qParams  = [$id];
        if ($seans !== '') {
            $sql .= " AND seans = ?";
            $qParams[] = $seans;
        }
        $sql    .= $twA . " ORDER BY seat_no ASC, ad_soyad ASC";
        $qParams = array_merge($qParams, $twpA);

        $aStmt = $mainDb->prepare($sql);
        $aStmt->execute($qParams);
        $students = $aStmt->fetchAll(PDO::FETCH_ASSOC);

        $this->view('bursluluk/room_print', [
            'page_title'    => 'Salon Kapı Listesi — ' . $room['floor'] . ' / ' . $room['name'],
            'extra_css'     => $this->extraCss(),
            'burs_tab'      => 'rooms',
            'is_burs_admin' => $this->isBursAdmin(),
            'room'          => $room,
            'seans'         => $seans,
            'roomSessions'  => $roomSessions,
            'settings'      => $settings,
            'students'      => $students,
        ]);
    }

    // ================================================================
    // KURUM İÇİ ÖĞRENCİ EKLE/DÜZENLE (/panel/bursluluk/kurum-ogrencileri)
    // Bilge Tercih'e kayıtlı öğrenciler bursluluğa girmek zorundadır; seansı kurum belirler.
    // Veri: bursluluk_applications (is_internal=1, sube) — bkz. core/BurslulukInternal.php
    // ================================================================

    private const INTERNAL_URL = '/panel/bursluluk/kurum-ogrencileri';

    /** Kurum öğrencisi ekranlarının dönem + ortak süzgeci (her zaman is_internal=1, iptaller hariç). */
    private function internalFilterSql(PDO $mainDb, array $src): array
    {
        $where  = ['is_internal = 1', "status <> 'iptal'"];
        $params = [];

        [$tw, $twp] = $this->appTermWhere($mainDb);
        if ($tw !== '') {
            $where[] = ltrim(substr($tw, 5));
            $params  = array_merge($params, $twp);
        }

        $q     = trim((string) ($src['q'] ?? ''));
        $sinif = trim((string) ($src['sinif'] ?? ''));
        $sube  = trim((string) ($src['sube'] ?? ''));
        $durum = trim((string) ($src['durum'] ?? ''));
        $seans = trim((string) ($src['seans'] ?? ''));

        if ($q !== '') {
            $like     = '%' . addcslashes($q, '\\%_') . '%';
            $where[]  = '(ad_soyad LIKE ? OR tc_no LIKE ? OR veli_ad_soyad LIKE ? OR veli_telefon LIKE ? OR ogrenci_telefon LIKE ? OR application_no LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        if ($sinif !== '' && isset(BurslulukInternal::SINIFLAR[$sinif])) {
            $where[]  = 'sinif = ?';
            $params[] = $sinif;
        }
        if ($sube !== '') {
            $where[]  = 'sube = ?';
            $params[] = BurslulukInternal::normalizeSube($sube);
        }
        if ($durum === 'atanmis') {
            $where[] = "seans <> ''";
        } elseif ($durum === 'atanmamis') {
            $where[] = "(seans IS NULL OR seans = '')";
        }
        if ($seans !== '') {
            $where[]  = 'seans = ?';
            $params[] = $seans;
        }

        return [implode(' AND ', $where), $params, ['q' => $q, 'sinif' => $sinif, 'sube' => $sube, 'durum' => $durum, 'seans' => $seans]];
    }

    private function internalReady(PDO $mainDb): bool
    {
        return $this->bursApplicationsTableExists($mainDb) && BurslulukInternal::has($mainDb);
    }

    public function internalStudents(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);

        $mainDb     = Database::getInstance()->getConnection();
        $tableReady = $this->bursApplicationsTableExists($mainDb);
        $ready      = $tableReady && BurslulukInternal::has($mainDb);
        $roomsReady = $tableReady && $this->bursRoomsReady($mainDb);
        $settings   = $this->loadPublicBurslulukSettings($mainDb);
        $sessions   = $this->parseSessionLines((string) ($settings['sessions'] ?? ''));

        $rows = $stats = $subeList = $sessionTotals = [];
        $filters = ['q' => '', 'sinif' => '', 'sube' => '', 'durum' => '', 'seans' => ''];
        $stats = ['total' => 0, 'atanmis' => 0, 'atanmamis' => 0];
        $limited = false;

        if ($ready) {
            [$where, $qp, $filters] = $this->internalFilterSql($mainDb, $_GET);
            $st = $mainDb->prepare("
                SELECT * FROM bursluluk_applications
                WHERE {$where}
                ORDER BY sinif ASC, sube ASC, ad_soyad ASC
                LIMIT 1001
            ");
            $st->execute($qp);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) > 1000) {
                $rows    = array_slice($rows, 0, 1000);
                $limited = true;
            }

            [$baseWhere, $bp] = $this->internalFilterSql($mainDb, []);
            $sst = $mainDb->prepare("
                SELECT COUNT(*) AS total,
                       SUM(CASE WHEN seans <> '' THEN 1 ELSE 0 END) AS atanmis
                FROM bursluluk_applications WHERE {$baseWhere}
            ");
            $sst->execute($bp);
            $sr = $sst->fetch(PDO::FETCH_ASSOC) ?: [];
            $stats = [
                'total'     => (int) ($sr['total'] ?? 0),
                'atanmis'   => (int) ($sr['atanmis'] ?? 0),
                'atanmamis' => (int) ($sr['total'] ?? 0) - (int) ($sr['atanmis'] ?? 0),
            ];

            $sbq = $mainDb->prepare("
                SELECT DISTINCT sube FROM bursluluk_applications
                WHERE {$baseWhere} AND sube IS NOT NULL AND sube <> ''
                ORDER BY sube ASC
            ");
            $sbq->execute($bp);
            $subeList = $sbq->fetchAll(PDO::FETCH_COLUMN);

            // Seans doluluğu: tüm aktif başvurular (online + kurum) birlikte — boş seansları görmek için
            [$twA, $twpA] = $this->appTermWhere($mainDb);
            $tq = $mainDb->prepare("
                SELECT seans, COUNT(*) AS cnt, SUM(CASE WHEN is_internal = 1 THEN 1 ELSE 0 END) AS kurum
                FROM bursluluk_applications
                WHERE status <> 'iptal' AND seans <> ''{$twA}
                GROUP BY seans
            ");
            $tq->execute($twpA);
            foreach ($tq->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                $sessionTotals[(string) $tr['seans']] = ['total' => (int) $tr['cnt'], 'kurum' => (int) $tr['kurum']];
            }
        }

        $importErrors = [];
        if (!empty($_SESSION['burs_internal_import_errors']) && is_array($_SESSION['burs_internal_import_errors'])) {
            $importErrors = $_SESSION['burs_internal_import_errors'];
            unset($_SESSION['burs_internal_import_errors']);
        }

        $this->view('bursluluk/kurum_ogrencileri', $this->appTermViewData($mainDb) + [
            'page_title'      => 'Bursluluk — Kurum İçi Öğrenci Ekle/Düzenle',
            'extra_css'       => $this->extraCss(),
            'burs_tab'        => 'internal',
            'is_burs_admin'   => $this->isBursAdmin(),
            'tableReady'      => $tableReady,
            'ready'           => $ready,
            'roomsReady'      => $roomsReady,
            'sessions'        => $sessions,
            'sessionTotals'   => $sessionTotals,
            'rows'            => $rows,
            'limited'         => $limited,
            'stats'           => $stats,
            'filters'         => $filters,
            'subeList'        => $subeList,
            'sinifOptions'    => BurslulukInternal::SINIFLAR,
            'importErrors'    => $importErrors,
            'canDelete'       => $this->hasBursPermission('bursluluk_delete', self::ADMIN_ROLES),
            'canImport'       => $this->hasBursPermission('bursluluk_import', self::ADMIN_ROLES),
        ]);
    }

    /** Yeni kurum öğrencisi kaydı oluşturur (seans boş). Başvuru numarası çakışırsa yeniden dener. */
    private function insertInternalStudent(PDO $mainDb, array $rec): int
    {
        $sql = "
            INSERT INTO bursluluk_applications
                (application_no, ad_soyad, tc_no, sinif, sube, okul_adi, ogrenci_telefon,
                 veli_ad_soyad, veli_telefon, seans, notlar, kvkk_onay, status, is_internal)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', NULL, 1, 'onaylandi', 1)
        ";
        $stmt = $mainDb->prepare($sql);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            try {
                $stmt->execute([
                    BurslulukPublicModel::generateApplicationNo(),
                    $rec['ad_soyad'], $rec['tc_no'], $rec['sinif'], $rec['sube'] !== '' ? $rec['sube'] : null,
                    $rec['okul_adi'], $rec['ogrenci_telefon'], $rec['veli_ad_soyad'], $rec['veli_telefon'],
                ]);
                $id = (int) $mainDb->lastInsertId();
                TermIsolation::stamp($mainDb, 'bursluluk_applications', $id, $this->workingTermId() ?? TermIsolation::termForDate($mainDb));
                return $id;
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000' || $attempt === 9) {
                    throw $e;
                }
            }
        }
        throw new RuntimeException('Başvuru numarası üretilemedi.');
    }

    /** Aynı TC ile çalışılan dönemdeki aktif (iptal olmayan) başvuru; yoksa null. */
    private function findActiveByTc(PDO $mainDb, string $tc, int $exceptId = 0): ?array
    {
        [$tw, $twp] = $this->appTermWhere($mainDb);
        $st = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE tc_no = ? AND status <> 'iptal' AND id <> ?{$tw} ORDER BY id DESC LIMIT 1");
        $st->execute(array_merge([$tc, $exceptId], $twp));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function internalStore(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->internalReady($mainDb)) {
            $this->flash('error', 'Önce Süper Admin > Migrasyon Merkezi\'nden «Bursluluk Kurum İçi Öğrenci Atama» kartını çalıştırın.');
            $this->redirect(self::INTERNAL_URL);
        }

        [$rec, $err] = BurslulukInternal::validateRecord($_POST);
        if ($err !== null || $rec === null) {
            $this->flash('error', (string) $err);
            $this->redirect(self::INTERNAL_URL);
        }

        $existing = $this->findActiveByTc($mainDb, $rec['tc_no']);
        if ($existing && !empty($existing['is_internal'])) {
            $this->flash('error', $rec['tc_no'] . ' TC numarası zaten kurum öğrencisi olarak kayıtlı (' . $existing['ad_soyad'] . '). Listeden düzenleyebilirsiniz.');
            $this->redirect(self::INTERNAL_URL);
        }

        if ($existing) {
            // Online başvurusu var: kayıt ve seansı korunur, kurum öğrencisi olarak işaretlenir (boş şube mevcut şubeyi silmez)
            $mainDb->prepare("UPDATE bursluluk_applications SET is_internal = 1, sube = COALESCE(NULLIF(?, ''), sube) WHERE id = ? AND status <> 'iptal'")
                ->execute([$rec['sube'], (int) $existing['id']]);
            $id  = (int) $existing['id'];
            $msg = $existing['ad_soyad'] . ' için online başvuru zaten vardı; kurum öğrencisi olarak işaretlendi (mevcut seansı korundu).';
        } else {
            $id  = $this->insertInternalStudent($mainDb, $rec);
            $msg = $rec['ad_soyad'] . ' kurum öğrencisi olarak eklendi. Seansı daha sonra atayabilirsiniz.';
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_INTERNAL_ADD', 'bursluluk', 'bursluluk_applications', $id, null, [
                'ad_soyad' => $rec['ad_soyad'], 'sinif' => $rec['sinif'], 'sube' => $rec['sube'],
            ]);
        }
        $this->flash('success', $msg);
        $this->redirect(self::INTERNAL_URL);
    }

    public function internalUpdate(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $mainDb = Database::getInstance()->getConnection();
        if (!$this->internalReady($mainDb)) {
            $this->flash('error', 'Kurum içi öğrenci migrasyonu henüz uygulanmamış.');
            $this->redirect(self::INTERNAL_URL);
        }

        [$tw, $twp] = $this->appTermWhere($mainDb);
        $st = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ? AND is_internal = 1{$tw} LIMIT 1");
        $st->execute(array_merge([$id], $twp));
        $old = $st->fetch(PDO::FETCH_ASSOC);
        if (!$old) {
            $this->flash('error', 'Kurum öğrencisi kaydı bu çalışma döneminde bulunamadı.');
            $this->redirect(self::INTERNAL_URL);
        }

        [$rec, $err] = BurslulukInternal::validateRecord($_POST);
        if ($err !== null || $rec === null) {
            $this->flash('error', (string) $err);
            $this->redirect(self::INTERNAL_URL);
        }
        if ($this->findActiveByTc($mainDb, $rec['tc_no'], $id)) {
            $this->flash('error', $rec['tc_no'] . ' TC numarası başka bir başvuruda kayıtlı.');
            $this->redirect(self::INTERNAL_URL);
        }

        $mainDb->prepare("
            UPDATE bursluluk_applications
            SET ad_soyad = ?, tc_no = ?, sinif = ?, sube = ?, okul_adi = ?, ogrenci_telefon = ?, veli_ad_soyad = ?, veli_telefon = ?
            WHERE id = ? AND is_internal = 1
        ")->execute([
            $rec['ad_soyad'], $rec['tc_no'], $rec['sinif'], $rec['sube'] !== '' ? $rec['sube'] : null,
            $rec['okul_adi'], $rec['ogrenci_telefon'], $rec['veli_ad_soyad'], $rec['veli_telefon'], $id,
        ]);

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_INTERNAL_UPDATE', 'bursluluk', 'bursluluk_applications', $id,
                ['ad_soyad' => $old['ad_soyad'], 'sinif' => $old['sinif'], 'sube' => $old['sube'] ?? null],
                ['ad_soyad' => $rec['ad_soyad'], 'sinif' => $rec['sinif'], 'sube' => $rec['sube']]);
        }
        $this->flash('success', $rec['ad_soyad'] . ' bilgileri güncellendi.');
        $this->redirect(self::INTERNAL_URL);
    }

    public function internalDelete(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_delete', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $mainDb = Database::getInstance()->getConnection();
        if (!$this->internalReady($mainDb)) {
            $this->flash('error', 'Kurum içi öğrenci migrasyonu henüz uygulanmamış.');
            $this->redirect(self::INTERNAL_URL);
        }
        [$tw, $twp] = $this->appTermWhere($mainDb);
        $st = $mainDb->prepare("SELECT * FROM bursluluk_applications WHERE id = ? AND is_internal = 1{$tw} LIMIT 1");
        $st->execute(array_merge([$id], $twp));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $this->flash('error', 'Kurum öğrencisi kaydı bu çalışma döneminde bulunamadı.');
            $this->redirect(self::INTERNAL_URL);
        }
        if (($row['status'] ?? '') === 'sinava_girdi') {
            $this->flash('error', 'Sınava girmiş öğrenci kaydı silinemez.');
            $this->redirect(self::INTERNAL_URL);
        }

        $adSoyad = trim((string) ($row['ad_soyad'] ?? ''));
        $appNo   = trim((string) ($row['application_no'] ?? ''));
        $baslik  = $adSoyad !== '' ? $adSoyad : ('Kurum Öğrencisi #' . $id);
        if ($appNo !== '') {
            $baslik .= ' — BAŞVURU NO ' . $appNo;
        }
        TrashBin::remove($mainDb, 'bursluluk_kurum', $baslik, [['bursluluk_applications', 'id = ? AND is_internal = 1', [$id]]], [], Auth::id());
        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_INTERNAL_DELETE', 'bursluluk', 'bursluluk_applications', $id,
                ['application_no' => $row['application_no'], 'ad_soyad' => $row['ad_soyad']], null);
        }
        $this->flash('success', $row['ad_soyad'] . ' kurum öğrenci listesinden silindi.');
        $this->redirect(self::INTERNAL_URL);
    }

    public function internalTemplate(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_import', self::ADMIN_ROLES);
        $bytes = BurslulukInternal::templateXlsx();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="kurum_ogrenci_sablon.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    public function internalImport(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_import', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->internalReady($mainDb)) {
            $this->flash('error', 'Önce Süper Admin > Migrasyon Merkezi\'nden «Bursluluk Kurum İçi Öğrenci Atama» kartını çalıştırın.');
            $this->redirect(self::INTERNAL_URL);
        }

        $file = $_FILES['excel'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Dosya yükleme hatası! Kod: ' . (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE));
            $this->redirect(self::INTERNAL_URL);
        }
        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            $this->flash('error', 'Dosya en fazla 5 MB olabilir.');
            $this->redirect(self::INTERNAL_URL);
        }

        if (strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'xlsx') {
            $this->flash('error', 'Yalnızca .xlsx (Excel) dosyası yükleyebilirsiniz. Şablonu indirip doldurun.');
            $this->redirect(self::INTERNAL_URL);
        }
        try {
            $rows = BurslulukInternal::readXlsxFirstSheet((string) $file['tmp_name']);
        } catch (Throwable $e) {
            $this->flash('error', 'Dosya okunamadı: ' . $e->getMessage());
            $this->redirect(self::INTERNAL_URL);
        }

        $parsed = BurslulukInternal::parseRows($rows);
        if (empty($parsed['records'])) {
            $_SESSION['burs_internal_import_errors'] = array_slice($parsed['errors'], 0, 30);
            $this->flash('error', 'Dosyada eklenebilecek geçerli öğrenci satırı bulunamadı.');
            $this->redirect(self::INTERNAL_URL);
        }

        $added = $updated = $converted = 0;
        try {
            $mainDb->beginTransaction();
            foreach ($parsed['records'] as $rec) {
                $existing = $this->findActiveByTc($mainDb, $rec['tc_no']);
                if (!$existing) {
                    $this->insertInternalStudent($mainDb, $rec);
                    $added++;
                } elseif (empty($existing['is_internal'])) {
                    $mainDb->prepare("UPDATE bursluluk_applications SET is_internal = 1, sube = COALESCE(NULLIF(?, ''), sube) WHERE id = ?")
                        ->execute([$rec['sube'], (int) $existing['id']]);
                    $converted++;
                } else {
                    $mainDb->prepare("
                        UPDATE bursluluk_applications
                        SET ad_soyad = ?, sinif = ?, sube = COALESCE(NULLIF(?, ''), sube),
                            okul_adi = COALESCE(NULLIF(?, ''), okul_adi),
                            ogrenci_telefon = COALESCE(NULLIF(?, ''), ogrenci_telefon),
                            veli_ad_soyad = COALESCE(NULLIF(?, ''), veli_ad_soyad),
                            veli_telefon = COALESCE(NULLIF(?, ''), veli_telefon)
                        WHERE id = ? AND status <> 'iptal'
                    ")->execute([
                        $rec['ad_soyad'], $rec['sinif'], $rec['sube'], $rec['okul_adi'],
                        $rec['ogrenci_telefon'], $rec['veli_ad_soyad'], $rec['veli_telefon'], (int) $existing['id'],
                    ]);
                    $updated++;
                }
            }
            $mainDb->commit();
        } catch (Throwable $e) {
            if ($mainDb->inTransaction()) {
                $mainDb->rollBack();
            }
            error_log('Bursluluk internal import error: ' . $e->getMessage());
            $this->flash('error', 'İçe aktarma sırasında hata oluştu, hiçbir kayıt eklenmedi: ' . $e->getMessage());
            $this->redirect(self::INTERNAL_URL);
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_INTERNAL_IMPORT', 'bursluluk', 'bursluluk_applications', null, null, [
                'added' => $added, 'updated' => $updated, 'converted' => $converted, 'errors' => count($parsed['errors']),
            ]);
        }
        $_SESSION['burs_internal_import_errors'] = array_slice($parsed['errors'], 0, 30);
        $this->flash('success', "Excel aktarımı tamamlandı: {$added} yeni, {$updated} güncellenen"
            . ($converted > 0 ? ", {$converted} online başvurusu kurum öğrencisi olarak işaretlenen" : '')
            . (count($parsed['errors']) > 0 ? ', ' . count($parsed['errors']) . ' satır atlandı (aşağıda).' : '.'));
        $this->redirect(self::INTERNAL_URL);
    }

    public function internalAssign(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->internalReady($mainDb)) {
            $this->flash('error', 'Kurum içi öğrenci migrasyonu henüz uygulanmamış.');
            $this->redirect(self::INTERNAL_URL);
        }

        $settings  = $this->loadPublicBurslulukSettings($mainDb);
        $sessions  = $this->parseSessionLines((string) ($settings['sessions'] ?? ''));
        $scope     = (string) ($_POST['scope'] ?? 'selected');
        $mode      = (string) ($_POST['mode'] ?? 'single');
        $onlyEmpty = !empty($_POST['only_empty']);
        $roomsOk   = $this->bursRoomsReady($mainDb);

        if (!in_array($mode, ['single', 'random', 'clear'], true)) {
            $this->flash('error', 'Geçersiz atama yöntemi.');
            $this->redirect(self::INTERNAL_URL);
        }

        // 1) Önce seçim doğrulaması (transaction açmadan)
        $where  = ["is_internal = 1", "status NOT IN ('iptal', 'sinava_girdi')"];
        $qp     = [];
        [$tw, $twp] = $this->appTermWhere($mainDb);
        if ($tw !== '') {
            $where[] = ltrim(substr($tw, 5));
            $qp      = array_merge($qp, $twp);
        }
        if ($scope === 'filter') {
            $fs = trim((string) ($_POST['f_sinif'] ?? ''));
            $fb = trim((string) ($_POST['f_sube'] ?? ''));
            if ($fs !== '') {
                if (!isset(BurslulukInternal::SINIFLAR[$fs])) {
                    $this->flash('error', 'Geçersiz sınıf seçimi.');
                    $this->redirect(self::INTERNAL_URL);
                }
                $where[] = 'sinif = ?';
                $qp[]    = $fs;
            }
            if ($fb !== '') {
                $where[] = 'sube = ?';
                $qp[]    = BurslulukInternal::normalizeSube($fb);
            }
        } else {
            $ids = array_values(array_unique(array_filter(
                array_map('intval', is_array($_POST['ids'] ?? null) ? $_POST['ids'] : []),
                static fn($v) => $v > 0
            )));
            if (empty($ids)) {
                $this->flash('error', 'Önce tabloda en az bir öğrenci seçin (veya şube/sınıfa göre atama yapın).');
                $this->redirect(self::INTERNAL_URL);
            }
            $where[] = 'id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $qp      = array_merge($qp, $ids);
        }
        if ($onlyEmpty && $mode !== 'clear') {
            $where[] = "(seans IS NULL OR seans = '')";
        }

        if ($mode === 'single') {
            $singleSeans = trim((string) ($_POST['seans'] ?? ''));
            if ($singleSeans === '' || !in_array($singleSeans, $sessions, true)) {
                $this->flash('error', 'Lütfen listeden geçerli bir gün/seans seçin.');
                $this->redirect(self::INTERNAL_URL);
            }
        } elseif ($mode === 'random') {
            $chosen = array_values(array_intersect(
                $sessions,
                is_array($_POST['seanslar'] ?? null) ? array_map('strval', $_POST['seanslar']) : []
            ));
            if (empty($chosen)) {
                $this->flash('error', 'Rastgele dağıtım için en az bir seans işaretleyin.');
                $this->redirect(self::INTERNAL_URL);
            }
        }

        // 2) Hedef okuma + doluluk hesabı + güncelleme tek transaction içinde
        $summary       = [];
        $actualUpdated = 0;
        try {
            $mainDb->beginTransaction();

            $tq = $mainDb->prepare("SELECT id, seans FROM bursluluk_applications WHERE " . implode(' AND ', $where));
            $tq->execute($qp);
            $targets = $tq->fetchAll(PDO::FETCH_ASSOC);
            if (empty($targets)) {
                $mainDb->rollBack();
                $this->flash('info', 'Kriterlere uyan (seansı atanabilir) kurum öğrencisi bulunamadı.');
                $this->redirect(self::INTERNAL_URL);
            }

            $plan = [];
            if ($mode === 'clear') {
                foreach ($targets as $t) {
                    $plan[(int) $t['id']] = '';
                }
            } elseif ($mode === 'single') {
                foreach ($targets as $t) {
                    $plan[(int) $t['id']] = $singleSeans;
                }
            } else {
                // Mevcut doluluk (online + kurum); yeniden dağıtılacak öğrencilerin eski seansı sayımdan düşülür
                $counts = array_fill_keys($chosen, 0);
                [$twA, $twpA] = $this->appTermWhere($mainDb);
                $cq = $mainDb->prepare("SELECT seans, COUNT(*) AS cnt FROM bursluluk_applications WHERE status <> 'iptal' AND seans <> ''{$twA} GROUP BY seans");
                $cq->execute($twpA);
                foreach ($cq->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                    if (isset($counts[(string) $cr['seans']])) {
                        $counts[(string) $cr['seans']] = (int) $cr['cnt'];
                    }
                }
                foreach ($targets as $t) {
                    $cur = (string) ($t['seans'] ?? '');
                    if ($cur !== '' && isset($counts[$cur]) && $counts[$cur] > 0) {
                        $counts[$cur]--;
                    }
                }
                $plan = BurslulukInternal::distribute(array_map(static fn($t) => (int) $t['id'], $targets), $counts);
            }

            $bySeans = [];
            foreach ($plan as $sid => $sn) {
                $bySeans[$sn][] = $sid;
            }
            foreach ($bySeans as $sn => $idList) {
                $snUpdated = 0;
                foreach (array_chunk($idList, 400) as $chunk) {
                    $ph  = implode(',', array_fill(0, count($chunk), '?'));
                    $set = $roomsOk ? 'seans = ?, room_id = NULL, seat_no = NULL' : 'seans = ?';
                    $uSt = $mainDb->prepare("UPDATE bursluluk_applications SET {$set} WHERE id IN ({$ph}) AND is_internal = 1 AND status NOT IN ('iptal', 'sinava_girdi') AND (seans IS NULL OR seans <> ?)");
                    $uSt->execute(array_merge([(string) $sn], $chunk, [(string) $sn]));
                    $snUpdated += $uSt->rowCount();
                }
                if ($snUpdated > 0) {
                    $summary[(string) $sn] = $snUpdated;
                    $actualUpdated += $snUpdated;
                }
            }
            $mainDb->commit();
        } catch (Throwable $e) {
            if ($mainDb->inTransaction()) {
                $mainDb->rollBack();
            }
            error_log('Bursluluk internal assign error: ' . $e->getMessage());
            $this->flash('error', 'Seans ataması sırasında hata oluştu; değişiklik yapılmadı.');
            $this->redirect(self::INTERNAL_URL);
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_INTERNAL_ASSIGN', 'bursluluk', 'bursluluk_applications', null, null, [
                'mode' => $mode, 'scope' => $scope, 'count' => $actualUpdated, 'dagilim' => $summary,
            ]);
        }

        if ($actualUpdated === 0) {
            $this->flash('info', 'Seçili öğrencilerin seansı zaten güncel olduğu için değişiklik yapılmadı.');
        } elseif ($mode === 'clear') {
            $this->flash('success', $actualUpdated . ' kurum öğrencisinin seans ataması kaldırıldı.');
        } else {
            $parts = [];
            foreach ($summary as $sn => $c) {
                $parts[] = $sn . ': ' . $c;
            }
            $this->flash('success', $actualUpdated . ' kurum öğrencisine seans atandı → ' . implode(' | ', $parts));
        }
        $this->redirect(self::INTERNAL_URL);
    }

    /**
     * Çalışılan dönemdeki aktif kurum öğrencilerini (users + student_profiles + class_enrollments + classes + veliler)
     * okuyup mevcut dönem bursluluk kayıtlarıyla karşılaştırarak eşitleme planı üretir.
     */
    private function buildInternalSyncPlan(PDO $mainDb): array
    {
        $studentRoleId = Roles::student($mainDb);
        $termId        = $this->workingTermId();
        $binds         = [':student_role' => $studentRoleId];

        if ($termId !== null) {
            $enrollJoin = "JOIN (
                    SELECT student_id,
                           COALESCE(MAX(CASE WHEN left_at IS NULL THEN id END), MAX(id)) AS pick_id
                    FROM class_enrollments
                    WHERE term_id = :term_id
                    GROUP BY student_id
                ) tpick ON tpick.student_id = u.id
                JOIN class_enrollments ce ON ce.id = tpick.pick_id";
            $binds[':term_id'] = $termId;
        } else {
            $enrollJoin = "LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL";
        }

        $hasDept    = SchemaCache::columnExists($mainDb, 'student_profiles', 'department_field');
        $hasSchool  = SchemaCache::columnExists($mainDb, 'student_profiles', 'school_name');
        $hasGrade   = SchemaCache::columnExists($mainDb, 'student_profiles', 'school_grade');
        $hasAnneAd  = SchemaCache::columnExists($mainDb, 'student_profiles', 'anne_adi');
        $hasBabaAd  = SchemaCache::columnExists($mainDb, 'student_profiles', 'baba_adi');
        $hasAnneTlf = SchemaCache::columnExists($mainDb, 'student_profiles', 'anne_tlf');
        $hasBabaTlf = SchemaCache::columnExists($mainDb, 'student_profiles', 'baba_tlf');

        $selectCols = [
            'u.id AS user_id',
            'u.first_name',
            'u.last_name',
            'u.tc_no',
            'u.phone',
            $hasGrade   ? 'MAX(sp.school_grade) AS school_grade'         : 'NULL AS school_grade',
            $hasSchool  ? 'MAX(sp.school_name) AS school_name'           : 'NULL AS school_name',
            $hasDept    ? 'MAX(sp.department_field) AS department_field' : 'NULL AS department_field',
            $hasAnneAd  ? 'MAX(sp.anne_adi) AS anne_adi'                 : 'NULL AS anne_adi',
            $hasBabaAd  ? 'MAX(sp.baba_adi) AS baba_adi'                 : 'NULL AS baba_adi',
            $hasAnneTlf ? 'MAX(sp.anne_tlf) AS anne_tlf'                 : 'NULL AS anne_tlf',
            $hasBabaTlf ? 'MAX(sp.baba_tlf) AS baba_tlf'                 : 'NULL AS baba_tlf',
            'MAX(c.name) AS class_name',
        ];

        $sql = "SELECT " . implode(', ', $selectCols) . "
                FROM users u
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                {$enrollJoin}
                LEFT JOIN classes c ON c.id = ce.class_id
                WHERE u.role_id = :student_role AND u.status = 'active'
                GROUP BY u.id
                ORDER BY class_name ASC, u.first_name ASC, u.last_name ASC";
        $st = $mainDb->prepare($sql);
        $st->execute($binds);
        $systemRows = $st->fetchAll(PDO::FETCH_ASSOC);

        // Velileri toplu çek (öncelikli ve aktif veli ilk sırada)
        $guardiansByStudent = [];
        if (!empty($systemRows) && SchemaCache::tableExists($mainDb, 'student_guardian_links')) {
            $studentIds = array_map(static fn($r) => (int) $r['user_id'], $systemRows);
            foreach (array_chunk($studentIds, 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '?'));
                $gSt = $mainDb->prepare("
                    SELECT sgl.student_id, g.first_name, g.last_name, g.phone, sgl.is_primary
                    FROM student_guardian_links sgl
                    JOIN users g ON g.id = sgl.guardian_id
                    WHERE sgl.student_id IN ({$ph}) AND g.status = 'active'
                    ORDER BY sgl.is_primary DESC, sgl.id ASC
                ");
                $gSt->execute($chunk);
                foreach ($gSt->fetchAll(PDO::FETCH_ASSOC) as $gRow) {
                    $guardiansByStudent[(int) $gRow['student_id']][] = $gRow;
                }
            }
        }
        foreach ($systemRows as &$sRow) {
            $sRow['guardians'] = $guardiansByStudent[(int) $sRow['user_id']] ?? [];
        }
        unset($sRow);

        // Mevcut dönemdeki aktif (iptal olmayan) bursluluk kayıtları (TC -> son kayıt)
        [$tw, $twp] = $this->appTermWhere($mainDb);
        $exSt = $mainDb->prepare("
            SELECT id, tc_no, ad_soyad, sinif, sube, okul_adi, ogrenci_telefon,
                   veli_ad_soyad, veli_telefon, seans, is_internal, status
            FROM bursluluk_applications
            WHERE status <> 'iptal'{$tw}
            ORDER BY id ASC
        ");
        $exSt->execute($twp);
        $existingByTc = [];
        foreach ($exSt->fetchAll(PDO::FETCH_ASSOC) as $er) {
            $tc = (string) ($er['tc_no'] ?? '');
            if ($tc !== '') {
                $existingByTc[$tc] = $er;
            }
        }

        return BurslulukInternal::buildSyncPlan($systemRows, $existingByTc);
    }

    /** Sistemdeki aktif kurum öğrencileriyle eşitleme önizlemesi (JSON, salt okunur). */
    public function internalSyncPreview(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        header('Content-Type: application/json; charset=utf-8');

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->internalReady($mainDb)) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'error'   => 'Önce Süper Admin > Migrasyon Merkezi\'nden «Bursluluk Kurum İçi Öğrenci Atama» kartını çalıştırın.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            $plan    = $this->buildInternalSyncPlan($mainDb);
            $termId  = $this->workingTermId();
            $term    = $termId ? TermController::termById($termId) : null;
            $limit   = 300;
            $fmtCh   = static function (array $changes): array {
                $out = [];
                foreach ($changes as $ch) {
                    $out[] = $ch['label'] . ': ' . $ch['old'] . ' → ' . $ch['new'];
                }
                return $out;
            };

            $addList = [];
            foreach (array_slice($plan['add'], 0, $limit) as $item) {
                $r = $item['record'];
                $addList[] = [
                    'ad_soyad'        => $r['ad_soyad'],
                    'tc_no'           => tc_display($r['tc_no']),
                    'sinif'           => $r['sinif'],
                    'sube'            => $r['sube'],
                    'ogrenci_telefon' => Phone::display($r['ogrenci_telefon']),
                    'veli_ad_soyad'   => $r['veli_ad_soyad'],
                    'veli_telefon'    => Phone::display($r['veli_telefon']),
                ];
            }

            $convertList = [];
            foreach (array_slice($plan['convert'], 0, $limit) as $item) {
                $m = $item['merged'];
                $convertList[] = [
                    'ad_soyad' => $m['ad_soyad'],
                    'tc_no'    => tc_display((string) $item['record']['tc_no']),
                    'sinif'    => $m['sinif'],
                    'sube'     => $m['sube'],
                    'seans'    => (string) ($item['seans'] ?? ''),
                    'changes'  => $fmtCh($item['changes']),
                ];
            }

            $updateList = [];
            foreach (array_slice($plan['update'], 0, $limit) as $item) {
                $m = $item['merged'];
                $updateList[] = [
                    'ad_soyad' => $m['ad_soyad'],
                    'tc_no'    => tc_display((string) $item['record']['tc_no']),
                    'sinif'    => $m['sinif'],
                    'sube'     => $m['sube'],
                    'changes'  => $fmtCh($item['changes']),
                ];
            }

            $skippedList = [];
            foreach (array_slice($plan['skipped'], 0, $limit) as $sk) {
                $skippedList[] = [
                    'ad_soyad' => (string) $sk['ad_soyad'],
                    'tc_no'    => $sk['tc_no'] !== '' ? tc_display((string) $sk['tc_no']) : '—',
                    'sube'     => (string) $sk['sube'],
                    'reason'   => (string) $sk['reason'],
                ];
            }

            echo json_encode([
                'success'   => true,
                'term_name' => $term ? (string) ($term['name'] ?? '') : '',
                'limit'     => $limit,
                'counts'    => [
                    'total_system' => (int) $plan['total_system'],
                    'add'          => count($plan['add']),
                    'convert'      => count($plan['convert']),
                    'update'       => count($plan['update']),
                    'unchanged'    => (int) $plan['unchanged'],
                    'excluded'     => (int) $plan['excluded'],
                    'skipped'      => count($plan['skipped']),
                ],
                'add'     => $addList,
                'convert' => $convertList,
                'update'  => $updateList,
                'skipped' => $skippedList,
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            error_log('Bursluluk internal sync preview error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error'   => 'Önizleme hazırlanırken bir hata oluştu.',
            ], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /** Önizlemesi onaylanan kurum öğrenci eşitlemesini uygular (mevcut seanslar korunur, silme yapılmaz). */
    public function internalSyncApply(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ADMIN_ROLES);
        CSRF::verifyOrFail();
        SubmitGuard::once();

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->internalReady($mainDb)) {
            $this->flash('error', 'Önce Süper Admin > Migrasyon Merkezi\'nden «Bursluluk Kurum İçi Öğrenci Atama» kartını çalıştırın.');
            $this->redirect(self::INTERNAL_URL);
        }

        @set_time_limit(300);

        try {
            $plan = $this->buildInternalSyncPlan($mainDb);
        } catch (Throwable $e) {
            error_log('Bursluluk internal sync plan error: ' . $e->getMessage());
            $this->flash('error', 'Kurum öğrencileri okunurken bir hata oluştu.');
            $this->redirect(self::INTERNAL_URL);
        }

        $skipMessages = [];
        foreach (array_slice($plan['skipped'], 0, 30) as $sk) {
            $label = trim((string) ($sk['ad_soyad'] ?? '')) ?: 'İsimsiz öğrenci';
            if (!empty($sk['sube'])) {
                $label .= ' (' . $sk['sube'] . ')';
            }
            $skipMessages[] = $label . ': ' . (string) ($sk['reason'] ?? 'Atlandı.');
        }

        $totalChanges = count($plan['add']) + count($plan['convert']) + count($plan['update']);
        if ($totalChanges === 0) {
            if (!empty($skipMessages)) {
                $_SESSION['burs_internal_import_errors'] = $skipMessages;
            }
            $info = 'Tüm uygun kurum öğrencileri zaten güncel (' . (int) $plan['unchanged'] . ' kayıt).';
            if (count($plan['skipped']) > 0) {
                $info .= ' ' . count($plan['skipped']) . ' öğrenci eksik/hatalı bilgi nedeniyle atlandı (aşağıda).';
            }
            $this->flash('info', $info);
            $this->redirect(self::INTERNAL_URL);
        }

        $added = $updated = $converted = 0;
        try {
            $mainDb->beginTransaction();

            $convertStmt = $mainDb->prepare("
                UPDATE bursluluk_applications
                SET is_internal = 1, ad_soyad = ?, sinif = ?, sube = ?, okul_adi = ?,
                    ogrenci_telefon = ?, veli_ad_soyad = ?, veli_telefon = ?
                WHERE id = ? AND status <> 'iptal'
            ");
            $updateStmt = $mainDb->prepare("
                UPDATE bursluluk_applications
                SET ad_soyad = ?, sinif = ?, sube = ?, okul_adi = ?,
                    ogrenci_telefon = ?, veli_ad_soyad = ?, veli_telefon = ?
                WHERE id = ? AND is_internal = 1 AND status <> 'iptal'
            ");

            foreach ($plan['add'] as $item) {
                $this->insertInternalStudent($mainDb, $item['record']);
                $added++;
            }

            foreach ($plan['convert'] as $item) {
                $m = $item['merged'];
                $convertStmt->execute([
                    $m['ad_soyad'], $m['sinif'], $m['sube'] !== '' ? $m['sube'] : null,
                    $m['okul_adi'], $m['ogrenci_telefon'], $m['veli_ad_soyad'], $m['veli_telefon'],
                    (int) $item['id'],
                ]);
                $converted++;
            }

            foreach ($plan['update'] as $item) {
                $m = $item['merged'];
                $updateStmt->execute([
                    $m['ad_soyad'], $m['sinif'], $m['sube'] !== '' ? $m['sube'] : null,
                    $m['okul_adi'], $m['ogrenci_telefon'], $m['veli_ad_soyad'], $m['veli_telefon'],
                    (int) $item['id'],
                ]);
                $updated++;
            }

            $mainDb->commit();
        } catch (Throwable $e) {
            if ($mainDb->inTransaction()) {
                $mainDb->rollBack();
            }
            error_log('Bursluluk internal sync apply error: ' . $e->getMessage());
            $this->flash('error', 'Eşitleme sırasında hata oluştu; hiçbir değişiklik yapılmadı.');
            $this->redirect(self::INTERNAL_URL);
        }

        if (class_exists('AuditService')) {
            AuditService::log('BURSLULUK_INTERNAL_SYNC', 'bursluluk', 'bursluluk_applications', null, null, [
                'term_id'   => $this->workingTermId(),
                'added'     => $added,
                'updated'   => $updated,
                'converted' => $converted,
                'unchanged' => (int) $plan['unchanged'],
                'excluded'  => (int) $plan['excluded'],
                'skipped'   => count($plan['skipped']),
            ]);
        }

        if (!empty($skipMessages)) {
            $_SESSION['burs_internal_import_errors'] = $skipMessages;
        }

        $parts = [];
        if ($added > 0) {
            $parts[] = "{$added} yeni eklendi";
        }
        if ($updated > 0) {
            $parts[] = "{$updated} güncellendi";
        }
        if ($converted > 0) {
            $parts[] = "{$converted} online başvuru kurum öğrencisi olarak işaretlendi (seansları korundu)";
        }
        $msg = 'Kurum öğrencileri eşitlendi: ' . implode(', ', $parts) . '.';
        if ((int) $plan['unchanged'] > 0) {
            $msg .= ' ' . (int) $plan['unchanged'] . ' kayıt zaten günceldi.';
        }
        if (count($plan['skipped']) > 0) {
            $msg .= ' ' . count($plan['skipped']) . ' öğrenci eksik/hatalı bilgi nedeniyle atlandı (aşağıda).';
        }
        $this->flash('success', $msg);
        $this->redirect(self::INTERNAL_URL);
    }

    // ================================================================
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

        try {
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
                $t = ltrim((string) $r['Target'], '/');
                if (str_contains($t, 'worksheets/') && !str_starts_with($t, 'xl/')) {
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
                        } elseif ($t === 'inlineStr' && isset($cell->is)) {
                            if (isset($cell->is->t)) {
                                $v = (string) $cell->is->t;
                            } else {
                                $v = '';
                                foreach ($cell->is->r as $rEl) {
                                    if (isset($rEl->t)) {
                                        $v .= (string) $rEl->t;
                                    }
                                }
                            }
                        }
                        $rowArr[$idx] = $v;
                    }
                    $rows[] = $rowArr;
                }
                $result[$shName] = $rows;
            }
            return $result;
        } finally {
            $zip->close();
        }
    }

    // ================================================================
    // KAREKOD OKUTMA & SINAV GİRİŞ SİSTEMİ (/panel/bursluluk/karekod-giris)
    // ================================================================

    public function qrCheckin(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);

        $mainDb           = Database::getInstance()->getConnection();
        $tableReady       = $this->bursApplicationsTableExists($mainDb);
        $roomsReady       = $tableReady && $this->bursRoomsReady($mainDb);
        $checkinColsReady = $tableReady && BurslulukCheckin::has($mainDb);
        $settings         = $this->loadPublicBurslulukSettings($mainDb);
        $activeSessions   = $this->parseSessionLines((string) ($settings['sessions'] ?? ''));
        $seansList        = $activeSessions;
        $selectedSeans    = trim((string) ($_GET['seans'] ?? ''));
        $stats            = ['total' => 0, 'entered' => 0, 'waiting' => 0, 'rate' => 0.0];
        $recent           = [];

        if ($tableReady) {
            [$tw, $twp] = $this->appTermWhere($mainDb);
            try {
                $sStmt = $mainDb->prepare(
                    "SELECT DISTINCT seans FROM bursluluk_applications WHERE seans <> ''{$tw} ORDER BY seans ASC"
                );
                $sStmt->execute($twp);
                foreach ($sStmt->fetchAll(PDO::FETCH_COLUMN) as $sn) {
                    $sn = trim((string) $sn);
                    if ($sn !== '' && !in_array($sn, $seansList, true)) {
                        $seansList[] = $sn;
                    }
                }
            } catch (Throwable $ignore) {
            }

            if ($selectedSeans !== '' && !in_array($selectedSeans, $seansList, true)) {
                $selectedSeans = '';
            }

            $stats  = $this->qrCheckinStats($mainDb, $selectedSeans);
            $recent = $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30);
        } else {
            $selectedSeans = '';
        }

        $this->view('bursluluk/karekod_giris', array_merge([
            'page_title'       => 'Karekod ile Sınav Girişi',
            'extra_css'        => $this->extraCss(),
            'burs_tab'         => 'karekod_giris',
            'is_burs_admin'    => $this->isBursAdmin(),
            'tableReady'       => $tableReady,
            'roomsReady'       => $roomsReady,
            'checkinColsReady' => $checkinColsReady,
            'settings'         => $settings,
            'seansList'        => $seansList,
            'selectedSeans'    => $selectedSeans,
            'stats'            => $stats,
            'recent'           => $recent,
        ], $this->appTermViewData($mainDb)));
    }

    public function qrCheckinLookup(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();
        if (class_exists('PinLock')) {
            PinLock::touch();
        }

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->bursApplicationsTableExists($mainDb)) {
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'danger',
                'title'   => 'Sistem Hazır Değil',
                'message' => 'bursluluk_applications tablosu henüz oluşturulmamış.',
            ], 503);
        }

        $roomsReady       = $this->bursRoomsReady($mainDb);
        $checkinColsReady = BurslulukCheckin::has($mainDb);
        $scanInput        = (string) ($_POST['scan_input'] ?? '');
        $selectedSeans    = trim((string) ($_POST['seans'] ?? ''));
        $autoConfirm      = ((string) ($_POST['auto_confirm'] ?? '0')) === '1';
        $inputSource      = strtolower(trim((string) ($_POST['input_source'] ?? 'manual')));

        $parsed = BurslulukCheckin::parseScanInput($scanInput);
        if ($parsed['type'] === 'invalid') {
            $this->qrCheckinJson([
                'success'  => false,
                'decision' => 'invalid',
                'tone'     => 'danger',
                'title'    => 'Geçersiz Giriş',
                'message'  => (string) $parsed['error'],
                'stats'    => $this->qrCheckinStats($mainDb, $selectedSeans),
            ], 422);
        }

        $method = $parsed['type'];
        if ($inputSource === 'camera' && $method === 'kod') {
            $method = 'qr';
        }

        $app = $this->qrCheckinFindByParsed($mainDb, $parsed, true, $roomsReady, $checkinColsReady);
        if (!$app) {
            $otherTermApp = $this->qrCheckinFindByParsed($mainDb, $parsed, false, $roomsReady, $checkinColsReady);
            if ($otherTermApp) {
                $this->qrCheckinJson([
                    'success'  => false,
                    'decision' => 'other_term',
                    'tone'     => 'warning',
                    'title'    => 'Başka Çalışma Dönemine Ait Kayıt',
                    'message'  => 'Bu kayıt başka bir çalışma dönemine ait (sol alttan çalışma dönemini değiştirin).',
                    'stats'    => $this->qrCheckinStats($mainDb, $selectedSeans),
                ], 404);
            }
            $this->qrCheckinJson([
                'success'  => false,
                'decision' => 'not_found',
                'tone'     => 'danger',
                'title'    => 'Başvuru Bulunamadı',
                'message'  => 'Bu karekod / TC Kimlik No ile eşleşen başvuru bulunamadı.',
                'stats'    => $this->qrCheckinStats($mainDb, $selectedSeans),
            ], 404);
        }

        $eval = BurslulukCheckin::evaluateEntry($app, $selectedSeans, false);

        if ($eval['decision'] === 'allow' && $autoConfirm) {
            $result = $this->qrCheckinPerform($mainDb, $app, $method, $roomsReady, $checkinColsReady, $selectedSeans);
            $this->qrCheckinJson($result, 200);
        }

        $this->qrCheckinJson([
            'success'     => true,
            'checked_in'  => false,
            'decision'    => $eval['decision'],
            'can_confirm' => $eval['can_confirm'],
            'needs_force' => !empty($eval['needs_force']),
            'tone'        => $eval['tone'],
            'title'       => $eval['title'],
            'message'     => $eval['message'],
            'method'      => $method,
            'student'     => $this->qrCheckinFormatRow($app, $checkinColsReady),
            'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
            'recent'      => $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30),
        ], 200);
    }

    public function qrCheckinConfirm(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();
        if (class_exists('PinLock')) {
            PinLock::touch();
        }

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->bursApplicationsTableExists($mainDb)) {
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'danger',
                'title'   => 'Sistem Hazır Değil',
                'message' => 'bursluluk_applications tablosu henüz oluşturulmamış.',
            ], 503);
        }

        $roomsReady       = $this->bursRoomsReady($mainDb);
        $checkinColsReady = BurslulukCheckin::has($mainDb);
        $appId            = (int) ($_POST['app_id'] ?? 0);
        $selectedSeans    = trim((string) ($_POST['seans'] ?? ''));
        $forceSession     = ((string) ($_POST['force_session'] ?? '0')) === '1';
        $method           = strtolower(trim((string) ($_POST['method'] ?? 'kod')));
        if (!in_array($method, ['qr', 'kod', 'tc'], true)) {
            $method = 'kod';
        }

        if ($appId <= 0) {
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'danger',
                'title'   => 'Geçersiz Kayıt',
                'message' => 'Geçerli bir başvuru seçilmedi.',
            ], 422);
        }

        $app = $this->qrCheckinFindById($mainDb, $appId, $roomsReady, $checkinColsReady, true);
        if (!$app) {
            if ($this->qrCheckinFindById($mainDb, $appId, $roomsReady, $checkinColsReady, false)) {
                $this->qrCheckinJson([
                    'success'  => false,
                    'decision' => 'other_term',
                    'tone'     => 'warning',
                    'title'    => 'Başka Çalışma Dönemine Ait Kayıt',
                    'message'  => 'Bu kayıt aktif çalışma dönemine ait değil (sol alttan çalışma dönemini kontrol edin).',
                    'stats'    => $this->qrCheckinStats($mainDb, $selectedSeans),
                ], 404);
            }
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'danger',
                'title'   => 'Kayıt Bulunamadı',
                'message' => 'Başvuru kaydı bulunamadı.',
            ], 404);
        }

        $eval = BurslulukCheckin::evaluateEntry($app, $selectedSeans, $forceSession);
        if ($eval['decision'] === 'cancelled') {
            $this->qrCheckinJson([
                'success'     => false,
                'checked_in'  => false,
                'decision'    => 'cancelled',
                'can_confirm' => false,
                'needs_force' => false,
                'tone'        => $eval['tone'],
                'title'       => $eval['title'],
                'message'     => $eval['message'],
                'student'     => $this->qrCheckinFormatRow($app, $checkinColsReady),
                'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
            ], 422);
        }

        if ($eval['decision'] === 'already') {
            $this->qrCheckinJson([
                'success'     => true,
                'checked_in'  => false,
                'decision'    => 'already',
                'can_confirm' => false,
                'needs_force' => false,
                'tone'        => $eval['tone'],
                'title'       => $eval['title'],
                'message'     => $eval['message'],
                'student'     => $this->qrCheckinFormatRow($app, $checkinColsReady),
                'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
                'recent'      => $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30),
            ], 200);
        }

        if ($eval['decision'] !== 'allow') {
            $this->qrCheckinJson([
                'success'     => false,
                'checked_in'  => false,
                'decision'    => $eval['decision'],
                'can_confirm' => true,
                'needs_force' => true,
                'tone'        => $eval['tone'],
                'title'       => $eval['title'],
                'message'     => $eval['message'],
                'method'      => $method,
                'student'     => $this->qrCheckinFormatRow($app, $checkinColsReady),
                'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
            ], 200);
        }

        $result = $this->qrCheckinPerform($mainDb, $app, $method, $roomsReady, $checkinColsReady, $selectedSeans);
        $studentSeans = trim((string) ($app['seans'] ?? ''));
        if ($forceSession && !empty($result['checked_in']) && ($studentSeans === '' || ($selectedSeans !== '' && $studentSeans !== $selectedSeans))) {
            $name = (string) ($result['student']['ad_soyad'] ?? ($app['ad_soyad'] ?? ''));
            $result['message'] = $studentSeans !== ''
                ? "Giriş onaylandı ({$name} — öğrenci kendi seansı olan \"{$studentSeans}\" kaydına işlendi)."
                : "Giriş onaylandı ({$name} — seans ataması olmadığı için seanssız kayda işlendi).";
        }
        $this->qrCheckinJson($result, 200);
    }

    public function qrCheckinUndo(array $params = []): void
    {
        $this->requireBursPermission('bursluluk_update', self::ACTION_ROLES);
        CSRF::verifyOrFail();
        if (class_exists('PinLock')) {
            PinLock::touch();
        }

        $mainDb = Database::getInstance()->getConnection();
        if (!$this->bursApplicationsTableExists($mainDb)) {
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'danger',
                'title'   => 'Sistem Hazır Değil',
                'message' => 'bursluluk_applications tablosu henüz oluşturulmamış.',
            ], 503);
        }

        $roomsReady       = $this->bursRoomsReady($mainDb);
        $checkinColsReady = BurslulukCheckin::has($mainDb);
        $appId            = (int) ($_POST['app_id'] ?? 0);
        $selectedSeans    = trim((string) ($_POST['seans'] ?? ''));

        if ($appId <= 0) {
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'danger',
                'title'   => 'Geçersiz Kayıt',
                'message' => 'Geçerli bir başvuru seçilmedi.',
            ], 422);
        }

        $app = $this->qrCheckinFindById($mainDb, $appId, $roomsReady, $checkinColsReady, true);
        if (!$app) {
            if ($this->qrCheckinFindById($mainDb, $appId, $roomsReady, $checkinColsReady, false)) {
                $this->qrCheckinJson([
                    'success'  => false,
                    'decision' => 'other_term',
                    'tone'     => 'warning',
                    'title'    => 'Başka Çalışma Dönemine Ait Kayıt',
                    'message'  => 'Bu kayıt aktif çalışma dönemine ait değil (sol alttan çalışma dönemini kontrol edin).',
                    'stats'    => $this->qrCheckinStats($mainDb, $selectedSeans),
                ], 404);
            }
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'danger',
                'title'   => 'Kayıt Bulunamadı',
                'message' => 'Başvuru kaydı bulunamadı.',
            ], 404);
        }

        if ((string) ($app['status'] ?? '') !== 'sinava_girdi') {
            $this->qrCheckinJson([
                'success' => false,
                'tone'    => 'warning',
                'title'   => 'İşlem Gerekmiyor',
                'message' => 'Bu öğrenci zaten giriş yapmış durumda değil.',
                'stats'   => $this->qrCheckinStats($mainDb, $selectedSeans),
                'recent'  => $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30),
            ], 422);
        }

        if ($checkinColsReady) {
            $upd = $mainDb->prepare(
                "UPDATE bursluluk_applications
                 SET status = 'onaylandi', checked_in_at = NULL, checked_in_by = NULL, checkin_method = NULL, updated_at = NOW()
                 WHERE id = ? AND status = 'sinava_girdi'"
            );
            $upd->execute([$appId]);
        } else {
            $upd = $mainDb->prepare(
                "UPDATE bursluluk_applications
                 SET status = 'onaylandi', updated_at = NOW()
                 WHERE id = ? AND status = 'sinava_girdi'"
            );
            $upd->execute([$appId]);
        }

        if ($upd->rowCount() === 0) {
            $fresh = $this->qrCheckinFindById($mainDb, $appId, $roomsReady, $checkinColsReady, false) ?: $app;
            $this->qrCheckinJson([
                'success'     => true,
                'checked_in'  => false,
                'decision'    => 'already_undone',
                'can_confirm' => true,
                'needs_force' => false,
                'tone'        => 'info',
                'title'       => 'Zaten Geri Alındı',
                'message'     => 'Bu öğrencinin giriş kaydı az önce başka bir görevli tarafından zaten geri alınmış.',
                'student'     => $this->qrCheckinFormatRow($fresh, $checkinColsReady),
                'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
                'recent'      => $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30),
            ], 200);
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'BURSLULUK_CHECKIN_UNDO',
                'bursluluk',
                'bursluluk_applications',
                $appId,
                [
                    'status' => 'sinava_girdi',
                    'method' => $checkinColsReady ? (string) ($app['checkin_method'] ?? '') : '',
                ],
                [
                    'status'         => 'onaylandi',
                    'app_id'         => $appId,
                    'application_no' => (string) ($app['application_no'] ?? ''),
                    'seans'          => (string) ($app['seans'] ?? ''),
                ]
            );
        }

        $updated = $this->qrCheckinFindById($mainDb, $appId, $roomsReady, $checkinColsReady) ?: $app;

        $this->qrCheckinJson([
            'success'     => true,
            'checked_in'  => false,
            'decision'    => 'undone',
            'can_confirm' => true,
            'needs_force' => false,
            'tone'        => 'info',
            'title'       => 'Giriş Geri Alındı',
            'message'     => (string) ($updated['ad_soyad'] ?? '') . ' için sınava giriş kaydı geri alındı.',
            'student'     => $this->qrCheckinFormatRow($updated, $checkinColsReady),
            'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
            'recent'      => $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30),
        ], 200);
    }

    private function qrCheckinJson(array $payload, int $status = 200): never
    {
        if (!array_key_exists('csrf_token', $payload)) {
            $payload['csrf_token'] = CSRF::token();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** @return array{total:int, entered:int, waiting:int, rate:float} */
    private function qrCheckinStats(PDO $mainDb, string $selectedSeans): array
    {
        [$tw, $twp] = $this->appTermWhere($mainDb);
        $sql        = "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'sinava_girdi' THEN 1 ELSE 0 END) AS entered
            FROM bursluluk_applications
            WHERE status <> 'iptal'{$tw}";
        $params = $twp;

        if ($selectedSeans !== '') {
            $sql .= ' AND seans = ?';
            $params[] = $selectedSeans;
        }

        $st = $mainDb->prepare($sql);
        $st->execute($params);
        $row     = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $total   = (int) ($row['total'] ?? 0);
        $entered = (int) ($row['entered'] ?? 0);
        $waiting = max(0, $total - $entered);
        $rate    = $total > 0 ? round(($entered / $total) * 100, 1) : 0.0;

        return [
            'total'   => $total,
            'entered' => $entered,
            'waiting' => $waiting,
            'rate'    => $rate,
        ];
    }

    private function qrCheckinSelectParts(PDO $mainDb, bool $roomsReady, bool $checkinColsReady): array
    {
        $hasInternal = BurslulukInternal::has($mainDb);
        $cols        = 'a.id, a.application_no, a.ad_soyad, a.sinif, a.okul_adi, a.ogrenci_telefon, '
                     . 'a.veli_ad_soyad, a.veli_telefon, a.seans, a.status, a.created_at, a.updated_at';
        if ($hasInternal) {
            $cols .= ', a.is_internal, a.sube';
        }
        $joins = '';
        if ($roomsReady) {
            $cols  .= ', a.seat_no, r.floor AS room_floor, r.name AS room_name';
            $joins .= ' LEFT JOIN bursluluk_rooms r ON r.id = a.room_id';
        }
        if ($checkinColsReady) {
            $cols  .= ', a.checked_in_at, a.checked_in_by, a.checkin_method, u.first_name AS checker_first, u.last_name AS checker_last';
            $joins .= ' LEFT JOIN users u ON u.id = a.checked_in_by';
        }
        return [$cols, $joins];
    }

    private function qrCheckinFindByParsed(PDO $mainDb, array $parsed, bool $withTerm, bool $roomsReady, bool $checkinColsReady): ?array
    {
        [$cols, $joins] = $this->qrCheckinSelectParts($mainDb, $roomsReady, $checkinColsReady);
        $where          = $parsed['type'] === 'tc' ? 'a.tc_no = ?' : 'a.application_no = ?';
        $params         = [$parsed['value']];

        if ($withTerm) {
            [$tw, $twp] = $this->appTermWhere($mainDb, 'a');
            $where     .= $tw;
            $params     = array_merge($params, $twp);
        }

        $st = $mainDb->prepare(
            "SELECT {$cols}
             FROM bursluluk_applications a{$joins}
             WHERE {$where}
             ORDER BY (a.status = 'iptal') ASC, a.id DESC
             LIMIT 1"
        );
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function qrCheckinFindById(PDO $mainDb, int $appId, bool $roomsReady, bool $checkinColsReady, bool $withTerm = false): ?array
    {
        [$cols, $joins] = $this->qrCheckinSelectParts($mainDb, $roomsReady, $checkinColsReady);
        $where          = 'a.id = ?';
        $params         = [$appId];

        if ($withTerm) {
            [$tw, $twp] = $this->appTermWhere($mainDb, 'a');
            $where     .= $tw;
            $params     = array_merge($params, $twp);
        }

        $st = $mainDb->prepare(
            "SELECT {$cols}
             FROM bursluluk_applications a{$joins}
             WHERE {$where}
             LIMIT 1"
        );
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    private function qrCheckinRecent(PDO $mainDb, string $selectedSeans, bool $roomsReady, bool $checkinColsReady, int $limit = 30): array
    {
        $limit          = max(1, min(100, $limit));
        [$cols, $joins] = $this->qrCheckinSelectParts($mainDb, $roomsReady, $checkinColsReady);
        [$tw, $twp]     = $this->appTermWhere($mainDb, 'a');

        $where  = "a.status = 'sinava_girdi'{$tw}";
        $params = $twp;
        if ($selectedSeans !== '') {
            $where   .= ' AND a.seans = ?';
            $params[] = $selectedSeans;
        }

        $orderBy = $checkinColsReady
            ? 'COALESCE(a.checked_in_at, a.updated_at) DESC, a.id DESC'
            : 'a.updated_at DESC, a.id DESC';

        $st = $mainDb->prepare(
            "SELECT {$cols}
             FROM bursluluk_applications a{$joins}
             WHERE {$where}
             ORDER BY {$orderBy}
             LIMIT {$limit}"
        );
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(
            fn(array $row): array => $this->qrCheckinFormatRow($row, $checkinColsReady),
            $rows
        );
    }

    /** @return array<string,mixed> */
    private function qrCheckinFormatRow(array $row, bool $checkinColsReady): array
    {
        $rawAt = '';
        if ($checkinColsReady && !empty($row['checked_in_at'])) {
            $rawAt = (string) $row['checked_in_at'];
        } elseif ((string) ($row['status'] ?? '') === 'sinava_girdi' && !empty($row['updated_at'])) {
            $rawAt = (string) $row['updated_at'];
        }

        $ts            = $rawAt !== '' ? strtotime($rawAt) : false;
        $checkedInTime = $ts !== false ? date('H:i', $ts) : '';
        $checkerName   = $checkinColsReady
            ? trim((string) (($row['checker_first'] ?? '') . ' ' . ($row['checker_last'] ?? '')))
            : '';
        $method        = $checkinColsReady ? (string) ($row['checkin_method'] ?? '') : '';

        return [
            'id'                   => (int) ($row['id'] ?? 0),
            'application_no'       => (string) ($row['application_no'] ?? ''),
            'ad_soyad'             => (string) ($row['ad_soyad'] ?? ''),
            'sinif'                => (string) ($row['sinif'] ?? ''),
            'sube'                 => (string) ($row['sube'] ?? ''),
            'is_internal'          => !empty($row['is_internal']),
            'okul_adi'             => (string) ($row['okul_adi'] ?? ''),
            'ogrenci_telefon'      => Phone::display((string) ($row['ogrenci_telefon'] ?? '')),
            'veli_ad_soyad'        => (string) ($row['veli_ad_soyad'] ?? ''),
            'veli_telefon'         => Phone::display((string) ($row['veli_telefon'] ?? '')),
            'seans'                => (string) ($row['seans'] ?? ''),
            'status'               => (string) ($row['status'] ?? ''),
            'room_floor'           => (string) ($row['room_floor'] ?? ''),
            'room_name'            => (string) ($row['room_name'] ?? ''),
            'seat_no'              => (int) ($row['seat_no'] ?? 0),
            'checked_in_at'        => $rawAt,
            'checked_in_label'     => dt_tr($rawAt),
            'checked_in_time'      => $checkedInTime,
            'checkin_method'       => $method,
            'checkin_method_label' => $checkinColsReady ? BurslulukCheckin::methodLabel($method) : '-',
            'checked_in_by_name'   => $checkerName,
        ];
    }

    /** @return array<string,mixed> */
    private function qrCheckinPerform(PDO $mainDb, array $app, string $method, bool $roomsReady, bool $checkinColsReady, string $selectedSeans): array
    {
        $appId      = (int) ($app['id'] ?? 0);
        $safeMethod = in_array($method, ['qr', 'kod', 'tc'], true) ? $method : 'kod';
        $userId     = Auth::id();

        if ($checkinColsReady) {
            $upd = $mainDb->prepare(
                "UPDATE bursluluk_applications
                 SET status = 'sinava_girdi', checked_in_at = NOW(), checked_in_by = ?, checkin_method = ?, updated_at = NOW()
                 WHERE id = ? AND status <> 'iptal' AND status <> 'sinava_girdi'"
            );
            $upd->execute([$userId ?: null, $safeMethod, $appId]);
        } else {
            $upd = $mainDb->prepare(
                "UPDATE bursluluk_applications
                 SET status = 'sinava_girdi', updated_at = NOW()
                 WHERE id = ? AND status <> 'iptal' AND status <> 'sinava_girdi'"
            );
            $upd->execute([$appId]);
        }

        $fresh = $this->qrCheckinFindById($mainDb, $appId, $roomsReady, $checkinColsReady) ?: $app;

        if ($upd->rowCount() === 0) {
            return [
                'success'     => true,
                'checked_in'  => false,
                'decision'    => 'already',
                'can_confirm' => false,
                'needs_force' => false,
                'tone'        => 'info',
                'title'       => 'Zaten Giriş Yapıldı',
                'message'     => 'Bu öğrenci için sınava giriş kaydı az önce başka bir görevli tarafından oluşturulmuş.',
                'method'      => $safeMethod,
                'student'     => $this->qrCheckinFormatRow($fresh, $checkinColsReady),
                'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
                'recent'      => $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30),
            ];
        }

        if (class_exists('AuditService')) {
            AuditService::log(
                'BURSLULUK_CHECKIN',
                'bursluluk',
                'bursluluk_applications',
                $appId,
                ['status' => (string) ($app['status'] ?? '')],
                [
                    'status'         => 'sinava_girdi',
                    'app_id'         => $appId,
                    'application_no' => (string) ($app['application_no'] ?? ''),
                    'method'         => $safeMethod,
                    'seans'          => (string) ($app['seans'] ?? ''),
                ]
            );
        }

        return [
            'success'     => true,
            'checked_in'  => true,
            'decision'    => 'checked_in',
            'can_confirm' => false,
            'needs_force' => false,
            'tone'        => 'success',
            'title'       => 'Giriş Onaylandı',
            'message'     => (string) ($fresh['ad_soyad'] ?? '') . ' sınava giriş olarak kaydedildi.',
            'method'      => $safeMethod,
            'student'     => $this->qrCheckinFormatRow($fresh, $checkinColsReady),
            'stats'       => $this->qrCheckinStats($mainDb, $selectedSeans),
            'recent'      => $this->qrCheckinRecent($mainDb, $selectedSeans, $roomsReady, $checkinColsReady, 30),
        ];
    }
}
