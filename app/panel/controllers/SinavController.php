<?php
/**
 * SinavController — Sınav & Değerlendirme Yönetimi
 *
 * Routes:
 *   GET  /panel/sinavlar                        → index()
 *   GET  /panel/sinav/yeni                      → create()
 *   POST /panel/sinav/kaydet                    → store()
 *   GET  /panel/sinav/{id}                      → show()
 *   GET  /panel/sinav/{id}/duzenle              → edit()
 *   POST /panel/sinav/{id}/guncelle             → update()
 *   POST /panel/sinav/{id}/yayinla              → publish()
 *   GET  /panel/sinav/{id}/basvurular           → applications()
 *   GET  /panel/sinav/{id}/sonuclar             → results()
 *   POST /panel/sinav/{id}/sonuc/kaydet         → storeResult()
 *   GET  /panel/sinav/{id}/sonuc/{rid}/duzenle  → editResult()
 *   POST /panel/sinav/{id}/sonuc/{rid}/guncelle → updateResult()
 */
class SinavController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // LİSTE
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $db  = Database::getInstance()->getConnection();
        $pag = $this->paginate(20);

        $search   = trim($this->query('ara', ''));
        $examType = $this->query('tur', '');
        $status   = $this->query('durum', '');

        $where = [];
        $binds = [];

        if ($search !== '') {
            $where[] = 'e.title LIKE :s';
            $binds[':s'] = '%' . $search . '%';
        }
        if ($examType !== '') {
            $where[] = 'e.exam_type = :et';
            $binds[':et'] = $examType;
        }
        if ($status === 'yayinda') {
            $where[] = 'e.is_published = 1';
        } elseif ($status === 'taslak') {
            $where[] = 'e.is_published = 0';
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("SELECT COUNT(*) FROM exams e $whereStr");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT e.*,
                   COUNT(DISTINCT CASE WHEN a.status != 'cancelled' THEN a.id END) AS application_count,
                   COUNT(DISTINCT er.id) AS result_count
            FROM exams e
            LEFT JOIN applications a ON a.exam_id = e.id
            LEFT JOIN exam_results er ON er.exam_id = e.id
            $whereStr
            GROUP BY e.id
            ORDER BY e.date_start DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $exams = $stmt->fetchAll();

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('sinav/index', [
            'page_title' => 'Sınavlar',
            'exams'      => $exams,
            'total'      => $total,
            'totalPages' => $totalPages,
            'page'       => $pag['page'],
            'search'     => $search,
            'examType'   => $examType,
            'status'     => $status,
            'canCreate'  => Auth::can('exams_create'),
            'canUpdate'  => Auth::can('exams_update'),
            'canDelete'  => Auth::can('exams_delete'),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // OLUŞTUR
    // ────────────────────────────────────────────────────────────────

    public function create(array $params = []): void
    {

        Auth::requirePermission('exams_create');
        $this->view('sinav/form', [
            'page_title' => 'Yeni Sınav',
            'exam'       => null,
            'fields'     => [],
            'sessions'   => [],
        ]);
    }

    public function store(array $params = []): void
    {

        Auth::requirePermission('exams_create');
        CSRF::verifyOrFail();

        $db = Database::getInstance()->getConnection();

        $title    = trim($_POST['title'] ?? '');
        $examType = trim($_POST['exam_type'] ?? '');
        $dateStart = trim($_POST['date_start'] ?? '');
        $dateEnd   = trim($_POST['date_end'] ?? '') ?: null;
        $regOpenAt  = trim($_POST['registration_open_at'] ?? '') ?: null;
        $regCloseAt = trim($_POST['registration_close_at'] ?? '') ?: null;
        $maxPart    = (int) ($_POST['max_participants'] ?? 0) ?: null;

        $validTypes = ['YKS', 'LGS', 'Arasınıf', 'Deneme', 'Kazanim'];
        if (!$title || !$dateStart || !in_array($examType, $validTypes)) {
            $this->flash('error', 'Başlık, tür ve tarih zorunludur.');
            $this->redirect('/panel/sinav/yeni');
        }

        $db->beginTransaction();
        try {
            $db->prepare("
                INSERT INTO exams (title, exam_type, date_start, date_end,
                                   registration_open_at, registration_close_at,
                                   max_participants, is_published, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
            ")->execute([$title, $examType, $dateStart, $dateEnd,
                         $regOpenAt, $regCloseAt, $maxPart, Auth::id()]);
            $examId = (int) $db->lastInsertId();
            TermIsolation::stamp($db, 'exams', $examId, TermIsolation::termForDate($db, $dateStart));

            // Alanlar
            $fieldNames  = $_POST['field_name']  ?? [];
            $fieldPrices = $_POST['field_price']  ?? [];
            foreach ($fieldNames as $i => $fn) {
                $fn = trim($fn);
                if ($fn === '') continue;
                $db->prepare("
                    INSERT INTO exam_fields (exam_id, field_name, price, sort_order)
                    VALUES (?, ?, ?, ?)
                ")->execute([$examId, $fn, (float)($fieldPrices[$i] ?? 0), $i]);
            }

            // Oturumlar
            $sessionNos    = $_POST['session_no']    ?? [];
            $sessionLabels = $_POST['session_label'] ?? [];
            $sessionStarts = $_POST['session_start'] ?? [];
            $sessionEnds   = $_POST['session_end']   ?? [];
            foreach ($sessionNos as $i => $sno) {
                $sno = (int) $sno;
                if (!$sno) continue;
                $db->prepare("
                    INSERT INTO exam_sessions (exam_id, session_no, label, time_start, time_end)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([
                    $examId, $sno,
                    trim($sessionLabels[$i] ?? '') ?: null,
                    trim($sessionStarts[$i] ?? '09:00'),
                    trim($sessionEnds[$i]   ?? '') ?: null,
                ]);
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Kayıt sırasında hata oluştu: ' . $e->getMessage());
            $this->redirect('/panel/sinav/yeni');
        }

        // Afiş yükleme
        if (!empty($_FILES['poster']['tmp_name'])) {
            $posterPath = $this->uploadPoster($_FILES['poster'], $examId);
            if ($posterPath) {
                $db->prepare("UPDATE exams SET poster_path=? WHERE id=?")->execute([$posterPath, $examId]);
            }
        }

        $this->flash('success', 'Sınav oluşturuldu.');
        $this->redirect('/panel/sinav/' . $examId);
    }

    // ────────────────────────────────────────────────────────────────
    // DETAY
    // ────────────────────────────────────────────────────────────────

    public function show(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $examId = (int) ($params['id'] ?? 0);
        $exam   = $this->fetchExam($examId);

        $db = Database::getInstance()->getConnection();

        // İstatistikler
        $stats = $db->prepare("
            SELECT
                COUNT(DISTINCT CASE WHEN a.status != 'cancelled' THEN a.id END)  AS total_apps,
                SUM(a.status='paid')  AS paid_apps,
                COUNT(DISTINCT er.id) AS result_count,
                AVG(er.net_score)     AS avg_net,
                MAX(er.net_score)     AS max_net,
                MIN(er.net_score)     AS min_net
            FROM exams e
            LEFT JOIN applications a  ON a.exam_id = e.id
            LEFT JOIN exam_results er ON er.exam_id = e.id
            WHERE e.id = ?
        ");
        $stats->execute([$examId]);
        $stats = $stats->fetch();

        // Son başvurular (5 adet)
        $recentApps = $db->prepare("
            SELECT a.*, u.first_name, u.last_name, sp.student_number,
                   cl.name AS class_name
            FROM applications a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            LEFT JOIN class_enrollments ce ON ce.student_id = a.user_id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE a.exam_id = ?
            ORDER BY a.applied_at DESC
            LIMIT 5
        ");
        $recentApps->execute([$examId]);
        $recentApps = $recentApps->fetchAll();

        // Top 5 sonuç
        $topResults = $db->prepare("
            SELECT er.net_score, er.class_rank, er.overall_rank,
                   u.first_name, u.last_name, cl.name AS class_name
            FROM exam_results er
            JOIN applications a ON a.id = er.application_id
            JOIN users u ON u.id = er.student_id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE er.exam_id = ?
            ORDER BY er.overall_rank ASC, er.net_score DESC
            LIMIT 5
        ");
        $topResults->execute([$examId]);
        $topResults = $topResults->fetchAll();

        $canManage = Auth::hasRole(['admin', 'yonetici']);

        $this->view('sinav/show', [
            'page_title' => $exam['title'],
            'exam'       => $exam,
            'stats'      => $stats,
            'recentApps' => $recentApps,
            'topResults' => $topResults,
            'canManage'  => $canManage,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // DÜZENLE
    // ────────────────────────────────────────────────────────────────

    public function edit(array $params = []): void
    {

        Auth::requirePermission('exams_update');
        $examId = (int) ($params['id'] ?? 0);
        $exam   = $this->fetchExam($examId);
        $db     = Database::getInstance()->getConnection();

        $fields = $db->prepare("SELECT * FROM exam_fields WHERE exam_id=? ORDER BY sort_order");
        $fields->execute([$examId]);
        $fields = $fields->fetchAll();

        $sessions = $db->prepare("SELECT * FROM exam_sessions WHERE exam_id=? ORDER BY session_no");
        $sessions->execute([$examId]);
        $sessions = $sessions->fetchAll();

        $this->view('sinav/form', [
            'page_title' => 'Sınav Düzenle: ' . $exam['title'],
            'exam'       => $exam,
            'fields'     => $fields,
            'sessions'   => $sessions,
        ]);
    }

    public function update(array $params = []): void
    {

        Auth::requirePermission('exams_update');
        CSRF::verifyOrFail();
        $examId = (int) ($params['id'] ?? 0);
        $this->fetchExam($examId); // 404 check

        $db = Database::getInstance()->getConnection();

        $title    = trim($_POST['title'] ?? '');
        $examType = trim($_POST['exam_type'] ?? '');
        $dateStart = trim($_POST['date_start'] ?? '');
        $dateEnd   = trim($_POST['date_end'] ?? '') ?: null;
        $regOpenAt  = trim($_POST['registration_open_at'] ?? '') ?: null;
        $regCloseAt = trim($_POST['registration_close_at'] ?? '') ?: null;
        $maxPart    = (int) ($_POST['max_participants'] ?? 0) ?: null;

        $validTypes = ['YKS', 'LGS', 'Arasınıf', 'Deneme', 'Kazanim'];
        if (!$title || !$dateStart || !in_array($examType, $validTypes)) {
            $this->flash('error', 'Başlık, tür ve tarih zorunludur.');
            $this->redirect('/panel/sinav/' . $examId . '/duzenle');
        }

        $db->beginTransaction();
        try {
            $db->prepare("
                UPDATE exams SET title=?, exam_type=?, date_start=?, date_end=?,
                                 registration_open_at=?, registration_close_at=?,
                                 max_participants=?
                WHERE id=?
            ")->execute([$title, $examType, $dateStart, $dateEnd,
                         $regOpenAt, $regCloseAt, $maxPart, $examId]);

            // ── Sınav alanları: field_name üzerinden eşleştir ──
            $fieldNames  = $_POST['field_name']  ?? [];
            $fieldPrices = $_POST['field_price'] ?? [];

            // Mevcut alanları çek (field_name → id haritası)
            $curFields = $db->prepare("SELECT id, field_name FROM exam_fields WHERE exam_id=?");
            $curFields->execute([$examId]);
            $existingMap = []; // field_name => id
            while ($row = $curFields->fetch()) {
                $existingMap[$row['field_name']] = (int)$row['id'];
            }

            // Formdan gelen alan adlarını işle
            $processedIds = [];
            foreach ($fieldNames as $i => $fn) {
                $fn = trim($fn);
                if ($fn === '') continue;
                $price = (float)($fieldPrices[$i] ?? 0);

                if (isset($existingMap[$fn])) {
                    // Mevcut alan → sadece fiyat ve sıralama güncelle
                    $db->prepare("UPDATE exam_fields SET price=?, sort_order=? WHERE id=?")
                       ->execute([$price, $i, $existingMap[$fn]]);
                    $processedIds[] = $existingMap[$fn];
                } else {
                    // Yeni alan → ekle
                    $db->prepare("INSERT INTO exam_fields (exam_id, field_name, price, sort_order) VALUES (?, ?, ?, ?)")
                       ->execute([$examId, $fn, $price, $i]);
                    $processedIds[] = (int)$db->lastInsertId();
                }
            }

            // Formda olmayan ve başvuruda kullanılmayan alanları sil
            if ($processedIds) {
                $ph = implode(',', array_fill(0, count($processedIds), '?'));
                $db->prepare("
                    DELETE ef FROM exam_fields ef
                    LEFT JOIN application_fields af ON af.exam_field_id = ef.id
                    WHERE ef.exam_id = ? AND ef.id NOT IN ($ph) AND af.id IS NULL
                ")->execute(array_merge([$examId], $processedIds));
            } else {
                $db->prepare("
                    DELETE ef FROM exam_fields ef
                    LEFT JOIN application_fields af ON af.exam_field_id = ef.id
                    WHERE ef.exam_id = ? AND af.id IS NULL
                ")->execute([$examId]);
            }

            // Oturumları sil → yeniden ekle
            $db->prepare("DELETE FROM exam_sessions WHERE exam_id=?")->execute([$examId]);

            $sessionNos    = $_POST['session_no']    ?? [];
            $sessionLabels = $_POST['session_label'] ?? [];
            $sessionStarts = $_POST['session_start'] ?? [];
            $sessionEnds   = $_POST['session_end']   ?? [];
            foreach ($sessionNos as $i => $sno) {
                $sno = (int) $sno;
                if (!$sno) continue;
                $db->prepare("
                    INSERT INTO exam_sessions (exam_id, session_no, label, time_start, time_end)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([
                    $examId, $sno,
                    trim($sessionLabels[$i] ?? '') ?: null,
                    trim($sessionStarts[$i] ?? '09:00'),
                    trim($sessionEnds[$i]   ?? '') ?: null,
                ]);
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Güncelleme sırasında hata: ' . $e->getMessage());
            $this->redirect('/panel/sinav/' . $examId . '/duzenle');
        }

        // Afiş yönetimi
        $currentExam = $db->prepare("SELECT poster_path FROM exams WHERE id=?");
        $currentExam->execute([$examId]);
        $oldPoster = $currentExam->fetchColumn();

        if (!empty($_FILES['poster']['tmp_name'])) {
            // Yeni afiş yükle, eskiyi sil
            $posterPath = $this->uploadPoster($_FILES['poster'], $examId);
            if ($posterPath) {
                if ($oldPoster && file_exists(APP_ROOT . '/' . $oldPoster)) {
                    @unlink(APP_ROOT . '/' . $oldPoster);
                }
                $db->prepare("UPDATE exams SET poster_path=? WHERE id=?")->execute([$posterPath, $examId]);
            }
        } elseif (!empty($_POST['remove_poster'])) {
            // Afişi kaldır
            if ($oldPoster && file_exists(APP_ROOT . '/' . $oldPoster)) {
                @unlink(APP_ROOT . '/' . $oldPoster);
            }
            $db->prepare("UPDATE exams SET poster_path=NULL WHERE id=?")->execute([$examId]);
        }

        $this->flash('success', 'Sınav güncellendi.');
        $this->redirect('/panel/sinav/' . $examId);
    }

    // ────────────────────────────────────────────────────────────────
    // YAYINLA / TASLAĞA AL
    // ────────────────────────────────────────────────────────────────

    public function publish(array $params = []): void
    {

        Auth::requirePermission('exams_update');
        CSRF::verifyOrFail();
        $examId = (int) ($params['id'] ?? 0);
        $exam   = $this->fetchExam($examId);

        $db  = Database::getInstance()->getConnection();
        $new = $exam['is_published'] ? 0 : 1;
        $db->prepare("UPDATE exams SET is_published=? WHERE id=?")->execute([$new, $examId]);

        $msg = $new ? 'Sınav gizlemesi kaldırıldı, tarih gelince otomatik görünecek.' : 'Sınav gizlendi.';
        $this->flash('success', $msg);
        $this->redirect('/panel/sinav/' . $examId);
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURULAR
    // ────────────────────────────────────────────────────────────────

    public function applications(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $examId = (int) ($params['id'] ?? 0);
        $exam   = $this->fetchExam($examId);
        $db     = Database::getInstance()->getConnection();
        $pag    = $this->paginate(30);

        $status = $this->query('durum', '');
        $search = trim($this->query('ara', ''));

        $where = ['a.exam_id = :eid'];
        $binds = [':eid' => $examId];

        if ($status !== '') {
            $where[] = 'a.status = :st';
            $binds[':st'] = $status;
        }
        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR sp.student_number LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $countStmt = $db->prepare("
            SELECT COUNT(*) FROM applications a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            $whereStr
        ");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT a.*,
                   u.first_name, u.last_name, u.phone, u.tc_no,
                   sp.student_number, sp.school_grade, sp.branch,
                   cl.name AS class_name,
                   GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR ', ')  AS selected_fields,
                   GROUP_CONCAT(af.exam_field_id ORDER BY ef.sort_order SEPARATOR ',') AS selected_field_ids,
                   guard.first_name AS guardian_first,
                   guard.last_name  AS guardian_last,
                   guard.phone      AS guardian_phone,
                   CONCAT(cu.first_name, ' ', cu.last_name) AS collector_name
            FROM applications a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            LEFT JOIN class_enrollments ce ON ce.student_id = a.user_id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            LEFT JOIN application_fields af ON af.application_id = a.id
            LEFT JOIN exam_fields ef ON ef.id = af.exam_field_id
            LEFT JOIN student_guardian_links sgl ON sgl.student_id = a.user_id AND sgl.is_primary = 1
            LEFT JOIN users guard ON guard.id = sgl.guardian_id
            LEFT JOIN users cu ON cu.id = a.collected_by
            $whereStr
            GROUP BY a.id
            ORDER BY a.applied_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $applications = $stmt->fetchAll();

        // Özet istatistikler
        $summary = $db->prepare("
            SELECT
                COUNT(*)                                                        AS total,
                SUM(status='applied')                                           AS applied,
                SUM(status='payment_notified')                                  AS notified,
                SUM(status='paid')                                              AS paid,
                SUM(status='cancelled')                                         AS cancelled,
                SUM(total_amount)                                               AS total_amount,
                SUM(CASE WHEN status='paid' THEN total_amount ELSE 0 END)       AS collected_amount,
                SUM(CASE WHEN status != 'cancelled' THEN total_amount ELSE 0 END) AS expected_amount
            FROM applications WHERE exam_id=?
        ");
        $summary->execute([$examId]);
        $summary = $summary->fetch();

        $totalPages = (int) ceil($total / $pag['limit']);

        // Sınav alanları (başvuru düzenleme modalı için)
        $efStmt = $db->prepare("SELECT id, field_name, price FROM exam_fields WHERE exam_id=? ORDER BY sort_order");
        $efStmt->execute([$examId]);
        $examFields = $efStmt->fetchAll();

        $this->view('sinav/applications', [
            'page_title'   => $exam['title'] . ' — Başvurular',
            'exam'         => $exam,
            'applications' => $applications,
            'examFields'   => $examFields,
            'summary'      => $summary,
            'total'        => $total,
            'totalPages'   => $totalPages,
            'page'         => $pag['page'],
            'status'       => $status,
            'search'       => $search,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // YAZDIRMA
    // ────────────────────────────────────────────────────────────────

    public function printView(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $examId  = (int) ($params['id'] ?? 0);
        $exam    = $this->fetchExam($examId);
        $db      = Database::getInstance()->getConnection();
        $sablon  = $this->query('sablon', 'yoklama');  // yoklama | ucret | tumdata
        $idsRaw  = trim($this->query('ids', ''));

        $where  = ['a.exam_id = ?'];
        $binds  = [$examId];

        if ($idsRaw !== '') {
            $ids = array_filter(array_map('intval', explode(',', $idsRaw)));
            if (!empty($ids)) {
                $ph      = implode(',', array_fill(0, count($ids), '?'));
                $where[] = "a.id IN ($ph)";
                $binds   = array_merge($binds, $ids);
            }
        }

        // Yalnızca ödeme yapmış + bildirim yapanlar da dahil tümünü getir
        // (İptal edilenleri hariç tut)
        $where[] = "a.status != 'cancelled'";

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $stmt = $db->prepare("
            SELECT a.*,
                   u.first_name, u.last_name, u.phone, u.tc_no,
                   sp.student_number, sp.school_grade, sp.branch,
                   cl.name AS class_name,
                   GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR ', ') AS selected_fields,
                   guard.first_name AS guardian_first,
                   guard.last_name  AS guardian_last,
                   guard.phone      AS guardian_phone
            FROM applications a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            LEFT JOIN class_enrollments ce ON ce.student_id = a.user_id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            LEFT JOIN application_fields af ON af.application_id = a.id
            LEFT JOIN exam_fields ef ON ef.id = af.exam_field_id
            LEFT JOIN student_guardian_links sgl ON sgl.student_id = a.user_id AND sgl.is_primary = 1
            LEFT JOIN users guard ON guard.id = sgl.guardian_id
            $whereStr
            GROUP BY a.id
            ORDER BY u.last_name ASC, u.first_name ASC
        ");
        $stmt->execute($binds);
        $applications = $stmt->fetchAll();

        $this->view('sinav/print', [
            'page_title'   => $exam['title'] . ' — Yazdır',
            'exam'         => $exam,
            'applications' => $applications,
            'sablon'       => $sablon,
            'backUrl'      => APP_BASE . '/panel/sinav/' . $examId . '/basvurular',
        ], false);
    }

    // ────────────────────────────────────────────────────────────────
    // GLOBAL YAZDIR (Tüm sınavlar — ödeme takibi sayfasından)
    // ────────────────────────────────────────────────────────────────

    public function globalPrintView(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $db     = Database::getInstance()->getConnection();
        $sablon = $this->query('sablon', 'yoklama');
        $idsRaw = trim($this->query('ids', ''));

        $where = ["a.status != 'cancelled'"];
        $binds = [];

        if ($idsRaw !== '') {
            $ids = array_filter(array_map('intval', explode(',', $idsRaw)));
            if (!empty($ids)) {
                $ph      = implode(',', array_fill(0, count($ids), '?'));
                $where[] = "a.id IN ($ph)";
                $binds   = array_values($ids);
            }
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $stmt = $db->prepare("
            SELECT a.*,
                   e.title AS exam_title, e.exam_type, e.date_start AS exam_date_start,
                   u.first_name, u.last_name, u.phone, u.tc_no,
                   sp.student_number, sp.school_grade, sp.branch,
                   cl.name AS class_name,
                   GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR ', ') AS selected_fields,
                   guard.first_name AS guardian_first,
                   guard.last_name  AS guardian_last,
                   guard.phone      AS guardian_phone
            FROM applications a
            JOIN exams e ON e.id = a.exam_id
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            LEFT JOIN class_enrollments ce ON ce.student_id = a.user_id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            LEFT JOIN application_fields af ON af.application_id = a.id
            LEFT JOIN exam_fields ef ON ef.id = af.exam_field_id
            LEFT JOIN student_guardian_links sgl ON sgl.student_id = a.user_id AND sgl.is_primary = 1
            LEFT JOIN users guard ON guard.id = sgl.guardian_id
            $whereStr
            GROUP BY a.id
            ORDER BY e.date_start ASC, u.last_name ASC, u.first_name ASC
        ");
        $stmt->execute($binds);
        $applications = $stmt->fetchAll();

        // print.php şablonu için uyumlu exam objesi
        $exam = ['id' => 0, 'title' => 'Sınav Başvuru Takibi', 'date_start' => null];

        $this->view('sinav/print', [
            'page_title'   => 'Sınav Başvuru Takibi — Yazdır',
            'exam'         => $exam,
            'applications' => $applications,
            'sablon'       => $sablon,
            'backUrl'      => APP_BASE . '/panel/sinav-odemeleri',
        ], false);
    }

    // ────────────────────────────────────────────────────────────────
    // TÜM SINAVLARIN ÖDEME TAKİBİ
    // ────────────────────────────────────────────────────────────────

    public function payments(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $db = Database::getInstance()->getConnection();
        $pag = $this->paginate(30);

        $status   = $this->query('durum', '');
        $search   = trim($this->query('ara', ''));
        $examId   = (int) $this->query('sinav', 0);

        $where = [];
        $binds = [];

        if ($status !== '') {
            $where[] = 'a.status = :st';
            $binds[':st'] = $status;
        }
        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR sp.student_number LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }
        if ($examId > 0) {
            $where[] = 'a.exam_id = :eid';
            $binds[':eid'] = $examId;
        }

        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("
            SELECT COUNT(*) FROM applications a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            $whereStr
        ");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT a.*,
                   u.first_name, u.last_name, u.phone,
                   sp.student_number,
                   e.title AS exam_title, e.id AS exam_id, e.exam_type,
                   cl.name AS class_name,
                   GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR ', ')  AS selected_fields,
                   GROUP_CONCAT(af.exam_field_id ORDER BY ef.sort_order SEPARATOR ',') AS selected_field_ids,
                   CONCAT(cu.first_name, ' ', cu.last_name) AS collector_name
            FROM applications a
            JOIN users u ON u.id = a.user_id
            JOIN exams e ON e.id = a.exam_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            LEFT JOIN class_enrollments ce ON ce.student_id = a.user_id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            LEFT JOIN application_fields af ON af.application_id = a.id
            LEFT JOIN exam_fields ef ON ef.id = af.exam_field_id
            LEFT JOIN users cu ON cu.id = a.collected_by
            $whereStr
            GROUP BY a.id
            ORDER BY a.applied_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $applications = $stmt->fetchAll();

        // Özet — seçili sınav varsa filtreyle, yoksa genel
        if ($examId > 0) {
            $summaryStmt = $db->prepare("
                SELECT
                    COUNT(*)                         AS total,
                    SUM(status='applied')            AS applied,
                    SUM(status='payment_notified')   AS notified,
                    SUM(status='paid')               AS paid,
                    SUM(status='cancelled')          AS cancelled,
                    SUM(CASE WHEN status='paid' THEN total_amount ELSE 0 END) AS collected_amount,
                    SUM(total_amount)                AS total_amount
                FROM applications WHERE exam_id = ?
            ");
            $summaryStmt->execute([$examId]);
        } else {
            $summaryStmt = $db->query("
                SELECT
                    COUNT(*)                         AS total,
                    SUM(status='applied')            AS applied,
                    SUM(status='payment_notified')   AS notified,
                    SUM(status='paid')               AS paid,
                    SUM(status='cancelled')          AS cancelled,
                    SUM(CASE WHEN status='paid' THEN total_amount ELSE 0 END) AS collected_amount,
                    SUM(total_amount)                AS total_amount
                FROM applications
            ");
        }
        $summary = $summaryStmt->fetch();

        // Sınav seçiliyken alan (oturum) bazlı başvuru sayıları
        $fieldCounts = [];
        if ($examId > 0) {
            $fcStmt = $db->prepare("
                SELECT ef.field_name, COUNT(DISTINCT af.application_id) AS cnt
                FROM exam_fields ef
                LEFT JOIN application_fields af ON af.exam_field_id = ef.id
                LEFT JOIN applications a ON a.id = af.application_id AND a.status != 'cancelled'
                WHERE ef.exam_id = ?
                GROUP BY ef.id, ef.field_name
                ORDER BY ef.sort_order
            ");
            $fcStmt->execute([$examId]);
            $fieldCounts = $fcStmt->fetchAll();
        }

        // Sınav listesi (filtre dropdown için)
        $exams = $db->query("SELECT id, title, exam_type FROM exams ORDER BY date_start DESC")->fetchAll();

        // Seçili sınav için detay + alanlar
        $examDetail = null;
        $examFields = [];
        if ($examId > 0) {
            $edStmt = $db->prepare("SELECT id, title, exam_type, date_start, date_end, registration_open_at, registration_close_at, max_participants FROM exams WHERE id=? LIMIT 1");
            $edStmt->execute([$examId]);
            $examDetail = $edStmt->fetch() ?: null;

            $fStmt = $db->prepare("SELECT id, field_name, price FROM exam_fields WHERE exam_id=? ORDER BY sort_order");
            $fStmt->execute([$examId]);
            $examFields = $fStmt->fetchAll();
        }

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('sinav/payments', [
            'page_title'   => 'Sınav Başvuru Takibi',
            'applications' => $applications,
            'summary'      => $summary,
            'exams'        => $exams,
            'examDetail'   => $examDetail,
            'examFields'   => $examFields,
            'fieldCounts'  => $fieldCounts,
            'total'        => $total,
            'totalPages'   => $totalPages,
            'page'         => $pag['page'],
            'status'       => $status,
            'search'       => $search,
            'selectedExam' => $examId,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // ÖĞRENCİ ARA (AJAX — JSON)
    // ────────────────────────────────────────────────────────────────

    public function searchStudent(): void
    {
        Auth::requirePermission('exams_read');
        $q = trim($_GET['q'] ?? '');
        header('Content-Type: application/json; charset=utf-8');
        if (mb_strlen($q) < 2) { echo json_encode([]); exit; }

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.tc_no, u.phone,
                   sp.student_number, cl.name AS class_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            WHERE r.name = 'ogrenci' AND u.status = 'active'
              AND (u.first_name  LIKE :q OR u.last_name LIKE :q
                OR u.tc_no      LIKE :q OR u.phone     LIKE :q
                OR CONCAT(u.first_name,' ',u.last_name) LIKE :q
                OR sp.student_number LIKE :q)
            LIMIT 15
        ");
        $stmt->execute([':q' => '%' . $q . '%']);
        echo json_encode($stmt->fetchAll(\PDO::FETCH_ASSOC));
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURU EKLE (admin — kayıttan veya manuel)
    // ────────────────────────────────────────────────────────────────

    public function addApplication(array $params = []): void
    {
        Auth::requirePermission('exams_create');
        CSRF::verifyOrFail();

        $examId  = (int) ($params['id'] ?? 0);
        $addType = $_POST['add_type'] ?? 'existing';   // 'existing' | 'manual'
        $db      = Database::getInstance()->getConnection();
        $back    = '/panel/sinav-odemeleri?sinav=' . $examId;

        $exam = $this->fetchExam($examId);

        // ── 1. Kullanıcıyı belirle ───────────────────────────────────
        if ($addType === 'existing') {
            $userId = (int) ($_POST['student_id'] ?? 0);
            if (!$userId) {
                $this->flash('error', 'Lütfen bir öğrenci seçin.');
                $this->redirect($back);
            }
        } else {
            // Manuel giriş — zorunlu alanlar
            $tc        = preg_replace('/\D/', '', trim($_POST['tc_no']      ?? ''));
            $firstName = trim($_POST['first_name'] ?? '');
            $lastName  = trim($_POST['last_name']  ?? '');
            $phone     = trim($_POST['phone']      ?? '');

            if (!$tc || !$firstName || !$lastName || !$phone) {
                $this->flash('error', 'Ad, Soyad, TC No ve Telefon zorunludur.');
                $this->redirect($back);
            }

            // TC ile mevcut kullanıcı var mı?
            $chk = $db->prepare("SELECT id FROM users WHERE tc_no = ?");
            $chk->execute([$tc]);
            $existing = $chk->fetchColumn();

            if ($existing) {
                $userId = (int) $existing;
            } else {
                // Yeni kullanıcı oluştur
                $roleStmt = $db->prepare("SELECT id FROM roles WHERE name = 'ogrenci' LIMIT 1");
                $roleStmt->execute();
                $roleId = (int) $roleStmt->fetchColumn();

                // Şifre: telefonun son 4 hanesi
                $digits   = preg_replace('/\D/', '', $phone);
                $password = substr($digits, -4) ?: substr($digits, 0, 4);
                $hash     = password_hash($password, PASSWORD_DEFAULT);

                $email = trim($_POST['email'] ?? '') ?: null;

                $db->prepare("
                    INSERT INTO users
                        (role_id, tc_no, username, password_hash, first_name, last_name, phone, email, status, created_by)
                    VALUES (?,?,?,?,?,?,?,?,'active',?)
                ")->execute([
                    $roleId, $tc, $tc, $hash,
                    $firstName, $lastName, $phone, $email,
                    Auth::id(),
                ]);
                $userId = (int) $db->lastInsertId();

                // Öğrenci profili oluştur
                $db->prepare("
                    INSERT INTO student_profiles
                        (user_id, birth_date, gender, school_name, school_grade, branch, address, city, district, notes)
                    VALUES (?,?,?,?,?,?,?,?,?,?)
                ")->execute([
                    $userId,
                    ($_POST['birth_date'] ?? '') ?: null,
                    ($_POST['gender']     ?? '') ?: null,
                    ($_POST['school_name'] ?? '') ?: null,
                    ($_POST['school_grade'] ?? '') ?: null,
                    ($_POST['branch']     ?? '') ?: null,
                    ($_POST['address']    ?? '') ?: null,
                    ($_POST['city']       ?? '') ?: null,
                    ($_POST['district']   ?? '') ?: null,
                    ($_POST['notes']      ?? '') ?: null,
                ]);
            }
        }

        // ── 2. Zaten başvurmuş mu? (iptal edilenler hariç) ──────────
        $dupChk = $db->prepare("SELECT id FROM applications WHERE exam_id=? AND user_id=? AND status != 'cancelled'");
        $dupChk->execute([$examId, $userId]);
        if ($dupChk->fetchColumn()) {
            $this->flash('error', 'Bu öğrenci bu sınava zaten başvurmuş.');
            $this->redirect($back);
        }

        // ── 3. Seçilen alanlar + toplam tutar ───────────────────────
        $fieldIds = array_filter(array_map('intval', (array)($_POST['field_ids'] ?? [])));

        $totalAmount = 0.0;
        $fieldPrices = [];
        if (!empty($fieldIds)) {
            $ph       = implode(',', array_fill(0, count($fieldIds), '?'));
            $priceStmt = $db->prepare("SELECT id, price FROM exam_fields WHERE id IN ($ph) AND exam_id=?");
            $priceStmt->execute(array_merge(array_values($fieldIds), [$examId]));
            foreach ($priceStmt->fetchAll() as $row) {
                $fieldPrices[$row['id']] = (float)$row['price'];
                $totalAmount += (float)$row['price'];
            }
        }

        // ── 4. Başvuru oluştur ──────────────────────────────────────
        $db->prepare("
            INSERT INTO applications (exam_id, user_id, total_amount, status, applied_at)
            VALUES (?,?,?,'applied',NOW())
        ")->execute([$examId, $userId, $totalAmount]);
        $appId = (int) $db->lastInsertId();

        // Alan kayıtları
        foreach ($fieldPrices as $fid => $price) {
            $db->prepare("INSERT INTO application_fields (application_id, exam_field_id, price_at_time) VALUES (?,?,?)")
               ->execute([$appId, $fid, $price]);
        }

        $this->flash('success', 'Başvuru başarıyla oluşturuldu.');
        $this->redirect($back);
    }

    // ────────────────────────────────────────────────────────────────
    // SONUÇLAR
    // ────────────────────────────────────────────────────────────────

    public function results(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $examId = (int) ($params['id'] ?? 0);
        $exam   = $this->fetchExam($examId);
        $db     = Database::getInstance()->getConnection();
        $pag    = $this->paginate(30);

        $search  = trim($this->query('ara', ''));
        $classId = (int) $this->query('sinif', 0);

        $where = ['er.exam_id = :eid'];
        $binds = [':eid' => $examId];

        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR sp.student_number LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }
        if ($classId > 0) {
            $where[] = 'ce.class_id = :cid';
            $binds[':cid'] = $classId;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $countStmt = $db->prepare("
            SELECT COUNT(*) FROM exam_results er
            JOIN users u ON u.id = er.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            $whereStr
        ");
        $countStmt->execute($binds);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT er.*,
                   u.first_name, u.last_name,
                   sp.student_number,
                   cl.name AS class_name
            FROM exam_results er
            JOIN users u ON u.id = er.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN class_enrollments ce ON ce.student_id = u.id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            $whereStr
            ORDER BY er.overall_rank ASC, er.net_score DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll();

        // Sınıf filtresi için sınıf listesi
        $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll();

        // Öğrenci başvurusu olmayan → manuel sonuç girişi için öğrenci listesi
        $students = [];
        if (Auth::hasRole(['admin', 'yonetici'])) {
            $students = $db->prepare("
                SELECT u.id, CONCAT(u.first_name,' ',u.last_name) AS name,
                       sp.student_number
                FROM applications a
                JOIN users u ON u.id = a.user_id
                LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
                LEFT JOIN exam_results er2 ON er2.application_id = a.id
                WHERE a.exam_id = ? AND er2.id IS NULL
                ORDER BY u.first_name, u.last_name
            ");
            $students->execute([$examId]);
            $students = $students->fetchAll();
        }

        // Ders alanları için sütun başlıkları (varsa)
        $subjectNames = [];
        if (!empty($results)) {
            $srStmt = $db->prepare("
                SELECT DISTINCT subject_name FROM exam_subject_results
                WHERE result_id IN (
                    SELECT id FROM exam_results WHERE exam_id = ?
                )
                ORDER BY subject_name
            ");
            $srStmt->execute([$examId]);
            $subjectNames = $srStmt->fetchAll(\PDO::FETCH_COLUMN);
        }

        $avgStmt = $db->prepare("SELECT AVG(net_score) FROM exam_results WHERE exam_id=?");
        $avgStmt->execute([$examId]);
        $avgNet = $total > 0 ? (float) $avgStmt->fetchColumn() : null;

        // Ders bazlı sonuçları tek sorguda çek (N+1 yerine)
        $subjectMap = [];
        if (!empty($results)) {
            $resultIds = array_column($results, 'id');
            $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
            $srStmt = $db->prepare("
                SELECT result_id, subject_name, correct, wrong, empty, net
                FROM exam_subject_results
                WHERE result_id IN ($placeholders)
                ORDER BY result_id, subject_name
            ");
            $srStmt->execute($resultIds);
            foreach ($srStmt->fetchAll() as $sr) {
                $subjectMap[$sr['result_id']][$sr['subject_name']] = $sr;
            }
        }

        $totalPages = (int) ceil($total / $pag['limit']);
        $canManage  = Auth::hasRole(['admin', 'yonetici']);

        $this->view('sinav/results', [
            'page_title'   => $exam['title'] . ' — Sonuçlar',
            'exam'         => $exam,
            'results'      => $results,
            'students'     => $students,
            'subjectNames' => $subjectNames,
            'subjectMap'   => $subjectMap,
            'classes'      => $classes,
            'summary'      => [
                'total'   => $total,
                'avg_net' => $avgNet,
            ],
            'total'        => $total,
            'totalPages'   => $totalPages,
            'page'         => $pag['page'],
            'search'       => $search,
            'classId'      => $classId,
            'canManage'    => $canManage,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // SONUÇ KAYDET (Manuel Giriş)
    // ────────────────────────────────────────────────────────────────

    public function storeResult(array $params = []): void
    {

        Auth::requirePermission('exams_update');
        CSRF::verifyOrFail();
        $examId = (int) ($params['id'] ?? 0);
        $this->fetchExam($examId);

        $db        = Database::getInstance()->getConnection();
        $studentId = (int) ($_POST['student_id'] ?? 0);

        if (!$studentId) {
            $this->flash('error', 'Lütfen bir öğrenci seçin.');
            $this->redirect('/panel/sinav/' . $examId . '/sonuclar');
        }

        $totalCorrect = (int) ($_POST['total_correct'] ?? 0);
        $totalWrong   = (int) ($_POST['total_wrong']   ?? 0);
        $totalEmpty   = (int) ($_POST['total_empty']   ?? 0);
        $subjNets     = $_POST['subject_net'] ?? [];
        if (isset($_POST['net_score']) && $_POST['net_score'] !== '') {
            $netScore = (float) $_POST['net_score'];
        } elseif ($totalCorrect > 0 || $totalWrong > 0) {
            $netScore = max(0.0, $totalCorrect - ($totalWrong / 4));
        } else {
            $netScore = (float) array_sum(array_map('floatval', is_array($subjNets) ? $subjNets : []));
        }

        // Başvuru bul (yoksa oluştur — manuel giriş için)
        $appStmt = $db->prepare("SELECT id FROM applications WHERE exam_id=? AND user_id=? LIMIT 1");
        $appStmt->execute([$examId, $studentId]);
        $app = $appStmt->fetch();

        if (!$app) {
            $db->prepare("
                INSERT INTO applications (exam_id, user_id, total_amount, status)
                VALUES (?, ?, 0, 'paid')
            ")->execute([$examId, $studentId]);
            $appId = (int) $db->lastInsertId();
        } else {
            $appId = (int) $app['id'];
        }

        // Mevcut sonuç var mı?
        $erStmt = $db->prepare("SELECT id FROM exam_results WHERE application_id=? LIMIT 1");
        $erStmt->execute([$appId]);
        $existing = $erStmt->fetch();
        if ($existing) {
            $this->flash('error', 'Bu öğrenci için zaten sonuç girilmiş.');
            $this->redirect('/panel/sinav/' . $examId . '/sonuclar');
        }

        $db->beginTransaction();
        try {
            $db->prepare("
                INSERT INTO exam_results
                    (application_id, exam_id, student_id, total_correct, total_wrong,
                     total_empty, net_score, raw_score, percentile, class_rank, overall_rank,
                     import_source)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'manual')
            ")->execute([
                $appId, $examId, $studentId,
                $totalCorrect,
                $totalWrong,
                $totalEmpty,
                $netScore,
                (float) ($_POST['raw_score']     ?? 0) ?: null,
                (float) ($_POST['percentile']    ?? 0) ?: null,
                (int)   ($_POST['class_rank']    ?? 0) ?: null,
                (int)   ($_POST['overall_rank']  ?? 0) ?: null,
            ]);
            $resultId = (int) $db->lastInsertId();

            // Ders bazlı sonuçlar
            $subjNames   = $_POST['subject_name']    ?? [];
            $subjCorrect = $_POST['subject_correct']  ?? [];
            $subjWrong   = $_POST['subject_wrong']    ?? [];
            $subjEmpty   = $_POST['subject_empty']    ?? [];
            $subjNet     = $_POST['subject_net']      ?? [];

            foreach ($subjNames as $i => $sn) {
                $sn = trim($sn);
                if ($sn === '') continue;
                $db->prepare("
                    INSERT INTO exam_subject_results
                        (result_id, subject_name, correct, wrong, empty, net)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([
                    $resultId, $sn,
                    (int)   ($subjCorrect[$i] ?? 0),
                    (int)   ($subjWrong[$i]   ?? 0),
                    (int)   ($subjEmpty[$i]   ?? 0),
                    (float) ($subjNet[$i]     ?? 0),
                ]);
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Sonuç kaydedilemedi: ' . $e->getMessage());
            $this->redirect('/panel/sinav/' . $examId . '/sonuclar');
        }

        // Sıralama güncelle
        $this->recalcRanks($examId);

        // Veliye SMS bildirimi gönder
        $this->notifyParentExamResult($db, $studentId, $examId, $netScore);

        $this->flash('success', 'Sonuç kaydedildi.');
        $this->redirect('/panel/sinav/' . $examId . '/sonuclar');
    }

    // ────────────────────────────────────────────────────────────────
    // SONUÇ DÜZENLE / GÜNCELLE
    // ────────────────────────────────────────────────────────────────

    public function editResult(array $params = []): void
    {

        Auth::requirePermission('exams_update');
        $examId   = (int) ($params['id']  ?? 0);
        $resultId = (int) ($params['rid'] ?? 0);
        $exam     = $this->fetchExam($examId);
        $db       = Database::getInstance()->getConnection();

        $rStmt = $db->prepare("
            SELECT er.*, u.first_name, u.last_name, sp.student_number
            FROM exam_results er
            JOIN users u ON u.id = er.student_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE er.id=? AND er.exam_id=? LIMIT 1
        ");
        $rStmt->execute([$resultId, $examId]);
        $result = $rStmt->fetch();
        if (!$result) $this->redirect('/panel/sinav/' . $examId . '/sonuclar');

        $srStmt = $db->prepare("SELECT * FROM exam_subject_results WHERE result_id=? ORDER BY id");
        $srStmt->execute([$resultId]);
        $subjectResults = $srStmt->fetchAll();

        $this->view('sinav/edit_result', [
            'page_title'     => 'Sonuç Düzenle',
            'exam'           => $exam,
            'result'         => $result,
            'subjectResults' => $subjectResults,
        ]);
    }

    public function updateResult(array $params = []): void
    {

        Auth::requirePermission('exams_update');
        CSRF::verifyOrFail();
        $examId   = (int) ($params['id']  ?? 0);
        $resultId = (int) ($params['rid'] ?? 0);
        $this->fetchExam($examId);

        $db = Database::getInstance()->getConnection();

        $rStmt = $db->prepare("SELECT id FROM exam_results WHERE id=? AND exam_id=? LIMIT 1");
        $rStmt->execute([$resultId, $examId]);
        if (!$rStmt->fetch()) $this->redirect('/panel/sinav/' . $examId . '/sonuclar');

        $db->beginTransaction();
        try {
            $db->prepare("
                UPDATE exam_results SET
                    total_correct=?, total_wrong=?, total_empty=?,
                    net_score=?, raw_score=?, percentile=?,
                    class_rank=?, overall_rank=?
                WHERE id=?
            ")->execute([
                (int)   ($_POST['total_correct'] ?? 0),
                (int)   ($_POST['total_wrong']   ?? 0),
                (int)   ($_POST['total_empty']   ?? 0),
                (float) ($_POST['net_score']     ?? 0),
                (float) ($_POST['raw_score']     ?? 0) ?: null,
                (float) ($_POST['percentile']    ?? 0) ?: null,
                (int)   ($_POST['class_rank']    ?? 0) ?: null,
                (int)   ($_POST['overall_rank']  ?? 0) ?: null,
                $resultId,
            ]);

            // Ders sonuçlarını sil → yeniden ekle
            $db->prepare("DELETE FROM exam_subject_results WHERE result_id=?")->execute([$resultId]);

            $subjNames   = $_POST['subject_name']    ?? [];
            $subjCorrect = $_POST['subject_correct']  ?? [];
            $subjWrong   = $_POST['subject_wrong']    ?? [];
            $subjEmpty   = $_POST['subject_empty']    ?? [];
            $subjNet     = $_POST['subject_net']      ?? [];

            foreach ($subjNames as $i => $sn) {
                $sn = trim($sn);
                if ($sn === '') continue;
                $db->prepare("
                    INSERT INTO exam_subject_results
                        (result_id, subject_name, correct, wrong, empty, net)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([
                    $resultId, $sn,
                    (int)   ($subjCorrect[$i] ?? 0),
                    (int)   ($subjWrong[$i]   ?? 0),
                    (int)   ($subjEmpty[$i]   ?? 0),
                    (float) ($subjNet[$i]     ?? 0),
                ]);
            }

            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Güncelleme hatası: ' . $e->getMessage());
            $this->redirect('/panel/sinav/' . $examId . '/sonuclar');
        }

        $this->recalcRanks($examId);

        $this->flash('success', 'Sonuç güncellendi.');
        $this->redirect('/panel/sinav/' . $examId . '/sonuclar');
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURU DURUM GÜNCELLE
    // ────────────────────────────────────────────────────────────────

    public function updateAppStatus(array $params = []): void
    {
        Auth::requirePermission('exams_update');
        CSRF::verifyOrFail();

        $examId = (int) ($params['id']  ?? 0);
        $appId  = (int) ($params['aid'] ?? 0);
        $status = trim($_POST['status'] ?? '');

        $allowed = ['applied', 'payment_notified', 'paid', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            $this->flash('error', 'Geçersiz durum.');
            $this->redirect('/panel/sinav/' . $examId . '/basvurular');
        }

        $db = Database::getInstance()->getConnection();

        if ($status === 'paid') {
            // Kısmi ödeme tutarı
            $paidAmountRaw = $_POST['paid_amount'] ?? '';
            $paidAmount = ($paidAmountRaw !== '' && is_numeric($paidAmountRaw))
                ? max(0, (float) $paidAmountRaw)
                : null;

            // Ödeme türü ve tarihi
            $validMethods  = ['Nakit', 'Kart', 'Havale'];
            $paymentMethod = in_array($_POST['payment_method'] ?? '', $validMethods, true)
                ? $_POST['payment_method']
                : null;
            $paymentDateRaw = trim($_POST['payment_date'] ?? '');
            $paymentDate = ($paymentDateRaw && preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDateRaw))
                ? $paymentDateRaw
                : date('Y-m-d');

            // Not, ödeme alan ve ödeme saati
            $paymentNoteRaw = trim($_POST['payment_note'] ?? '');
            $paymentNote    = $paymentNoteRaw !== '' ? $paymentNoteRaw : null;
            $collectedBy    = Auth::id();
            $paymentTime    = date('Y-m-d H:i:s');

            if ($paidAmount !== null) {
                $db->prepare("UPDATE applications SET status=?, total_amount=?, payment_method=?, payment_date=?, payment_note=?, collected_by=?, payment_time=? WHERE id=? AND exam_id=?")
                   ->execute([$status, $paidAmount, $paymentMethod, $paymentDate, $paymentNote, $collectedBy, $paymentTime, $appId, $examId]);
            } else {
                $db->prepare("UPDATE applications SET status=?, payment_method=?, payment_date=?, payment_note=?, collected_by=?, payment_time=? WHERE id=? AND exam_id=?")
                   ->execute([$status, $paymentMethod, $paymentDate, $paymentNote, $collectedBy, $paymentTime, $appId, $examId]);
            }
        } else {
            $db->prepare("UPDATE applications SET status=? WHERE id=? AND exam_id=?")
               ->execute([$status, $appId, $examId]);
        }

        $this->flash('success', 'Başvuru durumu güncellendi.');

        $redirect = trim($_POST['_redirect'] ?? '');
        $allowed  = ['/panel/sinav-odemeleri'];
        if ($redirect && in_array(parse_url($redirect, PHP_URL_PATH), $allowed, true)) {
            $this->redirect($redirect);
        }
        $this->redirect('/panel/sinav/' . $examId . '/basvurular');
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURU ALAN GÜNCELLE (admin)
    // ────────────────────────────────────────────────────────────────

    public function updateApplicationFields(array $params = []): void
    {
        Auth::requirePermission('exams_update');
        CSRF::verifyOrFail();

        $examId = (int) ($params['id']  ?? 0);
        $appId  = (int) ($params['aid'] ?? 0);
        $db     = Database::getInstance()->getConnection();

        // Başvuruyu doğrula
        $chk = $db->prepare("SELECT id FROM applications WHERE id=? AND exam_id=?");
        $chk->execute([$appId, $examId]);
        if (!$chk->fetch()) {
            $this->flash('error', 'Başvuru bulunamadı.');
            $this->redirect('/panel/sinav/' . $examId . '/basvurular');
        }

        $fieldIds = array_filter(array_map('intval', (array)($_POST['field_ids'] ?? [])));

        $totalAmount = 0.0;
        $fieldPrices = [];
        if (!empty($fieldIds)) {
            $ph   = implode(',', array_fill(0, count($fieldIds), '?'));
            $fStmt = $db->prepare("SELECT id, price FROM exam_fields WHERE id IN ($ph) AND exam_id=?");
            $fStmt->execute(array_merge(array_values($fieldIds), [$examId]));
            foreach ($fStmt->fetchAll() as $row) {
                $fieldPrices[$row['id']] = (float) $row['price'];
                $totalAmount += (float) $row['price'];
            }
        }

        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM application_fields WHERE application_id=?")->execute([$appId]);
            foreach ($fieldPrices as $fid => $price) {
                $db->prepare("INSERT INTO application_fields (application_id, exam_field_id, price_at_time) VALUES (?,?,?)")
                   ->execute([$appId, $fid, $price]);
            }
            $db->prepare("UPDATE applications SET total_amount=? WHERE id=?")->execute([$totalAmount, $appId]);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Güncelleme başarısız.');
            $this->redirect('/panel/sinav/' . $examId . '/basvurular');
        }

        $this->flash('success', 'Başvuru güncellendi.');
        $redirect = trim($_POST['_redirect'] ?? '');
        $allowed  = ['/panel/sinav-odemeleri'];
        if ($redirect && in_array(parse_url($redirect, PHP_URL_PATH), $allowed, true)) {
            $this->redirect($redirect);
        }
        $this->redirect('/panel/sinav/' . $examId . '/basvurular');
    }

    // ────────────────────────────────────────────────────────────────
    // BAŞVURU SİL (admin — tam silme)
    // ────────────────────────────────────────────────────────────────

    public function deleteApplication(array $params = []): void
    {
        Auth::requirePermission('exams_delete');
        CSRF::verifyOrFail();

        $examId = (int) ($params['id']  ?? 0);
        $appId  = (int) ($params['aid'] ?? 0);
        $db     = Database::getInstance()->getConnection();

        $chk = $db->prepare("SELECT id FROM applications WHERE id=? AND exam_id=?");
        $chk->execute([$appId, $examId]);
        if (!$chk->fetch()) {
            $this->flash('error', 'Başvuru bulunamadı.');
            $this->redirect('/panel/sinav/' . $examId . '/basvurular');
        }

        $db->prepare("DELETE FROM application_fields WHERE application_id=?")->execute([$appId]);
        $db->prepare("DELETE FROM applications WHERE id=?")->execute([$appId]);

        $this->flash('success', 'Başvuru silindi.');
        $redirect = trim($_POST['_redirect'] ?? '');
        $allowed  = ['/panel/sinav-odemeleri'];
        if ($redirect && in_array(parse_url($redirect, PHP_URL_PATH), $allowed, true)) {
            $this->redirect($redirect);
        }
        $this->redirect('/panel/sinav/' . $examId . '/basvurular');
    }

    // ────────────────────────────────────────────────────────────────
    // SINAV SİL
    // ────────────────────────────────────────────────────────────────

    public function destroy(array $params = []): void
    {

        Auth::requirePermission('exams_delete');
        CSRF::verifyOrFail();

        $examId = (int) ($params['id'] ?? 0);
        $db     = Database::getInstance()->getConnection();

        // Sonuç girişi varsa silme
        $rCount = $db->prepare("SELECT COUNT(*) FROM exam_results WHERE exam_id=?");
        $rCount->execute([$examId]);
        if ((int)$rCount->fetchColumn() > 0) {
            $this->flash('error', 'Sonuç girilmiş sınavlar silinemez.');
            $this->redirect('/panel/sinav/' . $examId);
        }

        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM application_fields WHERE application_id IN (SELECT id FROM applications WHERE exam_id=?)")->execute([$examId]);
            $db->prepare("DELETE FROM applications WHERE exam_id=?")->execute([$examId]);
            $db->prepare("DELETE FROM exam_fields   WHERE exam_id=?")->execute([$examId]);
            $db->prepare("DELETE FROM exam_sessions WHERE exam_id=?")->execute([$examId]);
            $db->prepare("DELETE FROM exams         WHERE id=?")->execute([$examId]);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Silme işlemi başarısız: ' . $e->getMessage());
            $this->redirect('/panel/sinav/' . $examId);
        }

        $this->flash('success', 'Sınav silindi.');
        $this->redirect('/panel/sinavlar');
    }

    // ────────────────────────────────────────────────────────────────
    // PRIVATE HELPERS
    // ────────────────────────────────────────────────────────────────

    private function uploadPoster(array $file, int $examId): ?string
    {
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $mime    = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed)) return null;
        if ($file['size'] > 5 * 1024 * 1024) return null;

        $dir = APP_ROOT . '/uploads/exams';
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $ext      = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $fileName = time() . '_' . $examId . '.' . $ext;
        move_uploaded_file($file['tmp_name'], $dir . '/' . $fileName);
        return 'uploads/exams/' . $fileName;
    }

    private function fetchExam(int $id): array
    {
        if (!$id) $this->redirect('/panel/sinavlar');
        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            SELECT e.*,
                   CONCAT(u.first_name,' ',u.last_name) AS creator_name
            FROM exams e
            LEFT JOIN users u ON u.id = e.created_by
            WHERE e.id=? LIMIT 1
        ");
        $stmt->execute([$id]);
        $exam = $stmt->fetch();
        if (!$exam) $this->redirect('/panel/sinavlar');

        // Alan ve oturum bilgilerini de ekle
        $db2 = Database::getInstance()->getConnection();
        $fStmt = $db2->prepare("SELECT * FROM exam_fields WHERE exam_id=? ORDER BY sort_order");
        $fStmt->execute([$id]);
        $exam['fields'] = $fStmt->fetchAll();

        $sStmt = $db2->prepare("SELECT * FROM exam_sessions WHERE exam_id=? ORDER BY session_no");
        $sStmt->execute([$id]);
        $exam['sessions'] = $sStmt->fetchAll();

        return $exam;
    }

    /**
     * Sınavdaki tüm sonuçların overall_rank'ını net_score'a göre günceller.
     */
    private function recalcRanks(int $examId): void
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            SELECT id FROM exam_results WHERE exam_id=?
            ORDER BY net_score DESC
        ");
        $stmt->execute([$examId]);
        $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $upd = $db->prepare("UPDATE exam_results SET overall_rank=? WHERE id=?");
        foreach ($ids as $rank => $rid) {
            $upd->execute([$rank + 1, $rid]);
        }
    }

    /**
     * Sınav sonucu kaydedildiğinde veliye SMS/WhatsApp bildirimi gönder.
     */
    private function notifyParentExamResult(\PDO $db, int $studentId, int $examId, float $netScore): void
    {
        try {
            $sms = SmsService::getInstance();
            if (!$sms->isEnabled() && !$sms->isWpEnabled()) return;

            // Şablon al
            $tpl = $db->prepare("SELECT sms_body, wp_body FROM sms_templates WHERE slug='exam_result' AND is_active=1 LIMIT 1");
            $tpl->execute();
            $template = $tpl->fetch();
            if (!$template) return;

            // Öğrenci + sınav bilgisi
            $info = $db->prepare("
                SELECT u.first_name, u.last_name, e.title AS exam_title
                FROM users u, exams e
                WHERE u.id = ? AND e.id = ?
            ");
            $info->execute([$studentId, $examId]);
            $data = $info->fetch();
            if (!$data) return;

            // Velinin telefonu
            $phoneStmt = $db->prepare("
                SELECT gu.phone, gu.first_name, gu.last_name
                FROM student_guardian_links sgl
                JOIN users gu ON gu.id = sgl.guardian_id
                WHERE sgl.student_id = ? AND gu.phone IS NOT NULL AND gu.phone != ''
                ORDER BY sgl.is_primary DESC
                LIMIT 1
            ");
            $phoneStmt->execute([$studentId]);
            $guardian = $phoneStmt->fetch();
            if (!$guardian || !$guardian['phone']) return;

            $vars = [
                'ogrenci' => $data['first_name'] . ' ' . $data['last_name'],
                'veli'    => $guardian['first_name'] . ' ' . $guardian['last_name'],
                'sinav'   => $data['exam_title'],
                'sonuc'   => number_format($netScore, 2),
                'kurum'   => 'Bilge Tercih Eğitim Kurumu',
            ];

            if ($sms->isWpEnabled() && $template['wp_body']) {
                $msg = SmsService::template($template['wp_body'], $vars);
                $sms->sendWhatsApp($guardian['phone'], $msg);
            } elseif ($sms->isEnabled()) {
                $msg = SmsService::template($template['sms_body'], $vars);
                $sms->send($guardian['phone'], $msg);
            }
        } catch (\Exception $e) {
            error_log('notifyParentExamResult error: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────────────────────────
    // SINAV ALANLARI JSON (AJAX — modal filtre için)
    // ────────────────────────────────────────────────────────────────
    public function examFieldsJson(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        $id = (int)($params['id'] ?? 0);
        header('Content-Type: application/json; charset=utf-8');
        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT id, field_name FROM exam_fields WHERE exam_id=? ORDER BY sort_order");
        $stmt->execute([$id]);
        echo json_encode($stmt->fetchAll(\PDO::FETCH_ASSOC));
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // SINAV ÖDEMELERİ — TOPLU SMS / WHATSAPP GÖNDER (AJAX — JSON)
    // ────────────────────────────────────────────────────────────────
    public function sendExamSms(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        CSRF::verifyOrFail();
        header('Content-Type: application/json; charset=utf-8');

        $examId = (int)($_POST['exam_id'] ?? 0);
        $filter = trim($_POST['filter']   ?? 'all');
        $kime   = trim($_POST['kime']     ?? 'ogrenci');
        $kanal  = trim($_POST['kanal']    ?? 'sms');
        $mesaj  = trim($_POST['mesaj']    ?? '');

        if (!$examId) {
            echo json_encode(['success' => false, 'message' => 'Sınav seçilmedi.']);
            exit;
        }
        if (!$mesaj) {
            echo json_encode(['success' => false, 'message' => 'Mesaj boş olamaz.']);
            exit;
        }

        $db = Database::getInstance()->getConnection();

        // Sınav detayı (şablon değişkenleri için)
        $examStmt = $db->prepare("SELECT title, date_start FROM exams WHERE id=? LIMIT 1");
        $examStmt->execute([$examId]);
        $exam = $examStmt->fetch();
        if (!$exam) {
            echo json_encode(['success' => false, 'message' => 'Sınav bulunamadı.']);
            exit;
        }

        // Başvuruları filtrele
        $where  = ['a.exam_id = :eid'];
        $binds  = [':eid' => $examId];

        if ($filter === 'paid') {
            $where[] = "a.status = 'paid'";
        } elseif ($filter === 'pending') {
            $where[] = "a.status NOT IN ('paid','cancelled')";
        } elseif (str_starts_with($filter, 'field_')) {
            $fieldId = (int) substr($filter, 6);
            $where[] = "EXISTS (SELECT 1 FROM application_fields af WHERE af.application_id = a.id AND af.exam_field_id = :fid)";
            $binds[':fid'] = $fieldId;
        } else {
            // all = cancelled değiller
            $where[] = "a.status != 'cancelled'";
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        // Öğrenci bazlı kayıtları çek
        $appStmt = $db->prepare("
            SELECT a.id, a.user_id, a.total_amount,
                   u.first_name, u.last_name, u.phone AS student_phone,
                   sp.birth_date
            FROM applications a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            $whereStr
        ");
        $appStmt->execute($binds);
        $applications = $appStmt->fetchAll();

        if (empty($applications)) {
            echo json_encode(['success' => false, 'message' => 'Seçilen filtreyle eşleşen başvuru bulunamadı.']);
            exit;
        }

        // Telefon numaralarını topla (öğrenci, veli veya her ikisi)
        $phones = [];
        $userIds = array_column($applications, 'user_id');

        $varsByUserId = [];
        foreach ($applications as $app) {
            $varsByUserId[$app['user_id']] = [
                'ogrenci' => $app['first_name'] . ' ' . $app['last_name'],
                'sinav'   => $exam['title'],
                'tarih'   => $exam['date_start'] ? date('d.m.Y', strtotime($exam['date_start'])) : '',
                'tutar'   => number_format((float)$app['total_amount'], 2) . ' ₺',
                'veli'    => '',
                'kurum'   => 'Bilge Tercih Eğitim Kurumu',
            ];
        }

        if (in_array($kime, ['ogrenci', 'her_ikisi'])) {
            foreach ($applications as $app) {
                if ($app['student_phone']) {
                    $phones[$app['student_phone']] = $varsByUserId[$app['user_id']];
                }
            }
        }

        if (in_array($kime, ['veli', 'her_ikisi'])) {
            $inQ   = implode(',', array_fill(0, count($userIds), '?'));
            $gStmt = $db->prepare("
                SELECT sgl.student_id, g.phone, g.first_name AS g_first, g.last_name AS g_last
                FROM student_guardian_links sgl
                JOIN users g ON g.id = sgl.guardian_id AND g.phone IS NOT NULL AND g.phone != ''
                WHERE sgl.student_id IN ($inQ) AND sgl.is_primary = 1
            ");
            $gStmt->execute($userIds);
            $guardians = $gStmt->fetchAll();
            foreach ($guardians as $g) {
                $vars = $varsByUserId[$g['student_id']] ?? [];
                $vars['veli'] = $g['g_first'] . ' ' . $g['g_last'];
                $phones[$g['phone']] = $vars;
            }
        }

        if (empty($phones)) {
            echo json_encode(['success' => false, 'message' => 'Gönderilecek telefon numarası bulunamadı.']);
            exit;
        }

        // SmsService ile gönder
        try {
            $sms = SmsService::getInstance();
            if (!$sms->isEnabled() && $kanal === 'sms') {
                echo json_encode(['success' => false, 'message' => 'SMS gönderimi devre dışı. Lütfen SMS Ayarları\'ndan etkinleştirin.']);
                exit;
            }
            if (!$sms->isWpEnabled() && $kanal === 'whatsapp') {
                echo json_encode(['success' => false, 'message' => 'WhatsApp gönderimi devre dışı. Lütfen SMS Ayarları\'ndan etkinleştirin.']);
                exit;
            }

            $sent   = 0;
            $failed = 0;

            // Her alıcıya kişiselleştirilmiş mesaj
            $recipients = [];
            foreach ($phones as $phone => $vars) {
                $text = $sms->template($mesaj, $vars);
                $recipients[] = ['phone' => $phone, 'message' => $text];
            }

            if ($kanal === 'whatsapp') {
                foreach ($recipients as $r) {
                    try {
                        $sms->sendWhatsApp($r['phone'], $r['message']);
                        $sent++;
                    } catch (\Exception $e) {
                        $failed++;
                    }
                }
            } else {
                try {
                    $sms->sendBulk($recipients);
                    $sent = count($recipients);
                } catch (\Exception $e) {
                    $failed = count($recipients);
                    error_log('sendExamSms bulk error: ' . $e->getMessage());
                }
            }

            echo json_encode([
                'success' => true,
                'sent'    => $sent,
                'failed'  => $failed,
                'total'   => count($recipients),
            ]);
        } catch (\Exception $e) {
            error_log('sendExamSms error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Servis hatası: ' . $e->getMessage()]);
        }
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // EXCEL İNDİR - Sınav Başvuruları
    // ────────────────────────────────────────────────────────────────

    public function excelIndir(array $params = []): void
    {
        Auth::requirePermission('exams_read');
        require_once APP_ROOT . '/core/XlsxHelper.php';
        
        $examId = (int) ($params['id'] ?? 0);
        $exam   = $this->fetchExam($examId);
        $db     = Database::getInstance()->getConnection();

        // Filtre parametreleri
        $status         = $this->query('durum', '');
        $search         = trim($this->query('ara', ''));
        $examTypeFilter = $this->query('exam_type', 'all');
        $paymentFilter  = $this->query('payment_status', 'all');

        $where = ['a.exam_id = :eid'];
        $binds = [':eid' => $examId];

        if ($status !== '') {
            $where[] = 'a.status = :st';
            $binds[':st'] = $status;
        }
        if ($search !== '') {
            $where[] = "(u.first_name LIKE :s OR u.last_name LIKE :s OR sp.student_number LIKE :s OR u.tc_no LIKE :s)";
            $binds[':s'] = '%' . $search . '%';
        }

        // Sınav türü filtresi (TYT, AYT, YDT)
        if ($examTypeFilter !== 'all') {
            $where[] = "EXISTS (
                SELECT 1 FROM application_fields af2
                JOIN exam_fields ef2 ON ef2.id = af2.exam_field_id
                WHERE af2.application_id = a.id 
                AND LOWER(ef2.field_name) LIKE :exam_type
            )";
            $binds[':exam_type'] = '%' . strtolower($examTypeFilter) . '%';
        }

        // Ödeme durumu filtresi
        if ($paymentFilter !== 'all') {
            $where[] = 'a.status = :payment_status';
            $binds[':payment_status'] = $paymentFilter;
        }

        $whereStr = 'WHERE ' . implode(' AND ', $where);

        $stmt = $db->prepare("
            SELECT a.*,
                   u.first_name, u.last_name, u.phone, u.tc_no,
                   sp.student_number, sp.school_grade, sp.branch,
                   cl.name AS class_name,
                   GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR ', ')  AS selected_fields,
                   GROUP_CONCAT(af.exam_field_id ORDER BY ef.sort_order SEPARATOR ',') AS selected_field_ids,
                   guard.first_name AS guardian_first,
                   guard.last_name  AS guardian_last,
                   guard.phone      AS guardian_phone,
                   CONCAT(cu.first_name, ' ', cu.last_name) AS collector_name,
                   CASE a.status
                       WHEN 'applied' THEN 'Bekleyen'
                       WHEN 'payment_notified' THEN 'Ödeme Bildirdi'
                       WHEN 'paid' THEN 'Ödendi'
                       WHEN 'cancelled' THEN 'İptal'
                       ELSE a.status
                   END AS durum_metin,
                   CASE
                       WHEN a.payment_method IS NOT NULL THEN
                           CONCAT(a.payment_method,
                                  CASE WHEN a.payment_date IS NOT NULL THEN CONCAT(' (', DATE_FORMAT(a.payment_date, '%d.%m.%Y'), ')') ELSE '' END,
                                  CASE WHEN cu.first_name IS NOT NULL THEN CONCAT(' - ', cu.first_name, ' ', COALESCE(cu.last_name, '')) ELSE '' END)
                       ELSE ''
                   END AS odeme_bilgisi
            FROM applications a
            JOIN users u ON u.id = a.user_id
            LEFT JOIN student_profiles sp ON sp.user_id = a.user_id
            LEFT JOIN class_enrollments ce ON ce.student_id = a.user_id AND ce.left_at IS NULL
            LEFT JOIN classes cl ON cl.id = ce.class_id
            LEFT JOIN application_fields af ON af.application_id = a.id
            LEFT JOIN exam_fields ef ON ef.id = af.exam_field_id
            LEFT JOIN student_guardian_links sgl ON sgl.student_id = a.user_id AND sgl.is_primary = 1
            LEFT JOIN users guard ON guard.id = sgl.guardian_id
            LEFT JOIN users cu ON cu.id = a.collected_by
            $whereStr
            GROUP BY a.id
            ORDER BY a.applied_at DESC
        ");
        
        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        $applications = $stmt->fetchAll();

        // Başlık satırı
        $header = [
            'Öğrenci Adı',
            'Seçilen Alan',
            'Tutar',
            'Durum',
            'Ödeme Bilgisi',
            'Başvuru Tarihi',
            'Öğrenci Telefon',
            'Veli Adı Telefon',
            'TC Kimlik No',
            'Öğrenci No',
            'Sınıf',
            'Okul Sınıfı',
            'Şube'
        ];

        $rows = [$header];
        
        foreach ($applications as $app) {
            $veliAdiTelefon = '';
            if (!empty($app['guardian_first']) || !empty($app['guardian_last'])) {
                $veliAdi = trim($app['guardian_first'] . ' ' . $app['guardian_last']);
                $veliTelefon = $app['guardian_phone'] ?? '';
                $veliAdiTelefon = $veliAdi . ($veliTelefon ? ' - ' . $veliTelefon : '');
            }
            
            $rows[] = [
                trim($app['first_name'] . ' ' . $app['last_name']),
                $app['selected_fields'] ?? '—',
                number_format((float)$app['total_amount'], 2) . ' ₺',
                $app['durum_metin'],
                $app['odeme_bilgisi'],
                date('d.m.Y', strtotime($app['applied_at'])),
                $app['phone'] ?? '—',
                $veliAdiTelefon ?: '—',
                $app['tc_no'] ?? '—',
                $app['student_number'] ?? '—',
                $app['class_name'] ?? '—',
                $app['school_grade'] ?? '—',
                $app['branch'] ?? '—'
            ];
        }

        // Eğer hiç veri yoksa örnek bir satır ekle
        if (count($rows) === 1) {
            $rows[] = [
                'Örnek Öğrenci',
                'TYT, AYT',
                '500.00 ₺',
                'Ödendi',
                'Nakit (15.04.2026) - Ahmet Yılmaz',
                '15.04.2026',
                '05551234567',
                'Mehmet Yılmaz - 05559876543',
                '12345678901',
                '2024001',
                '12-A',
                '12. Sınıf',
                'Fen'
            ];
        }

        $fileName = 'sinav_basvurulari_' . preg_replace('/[^a-z0-9]/i', '_', $exam['title']) . '_' . date('Ymd') . '.xls';
        XlsxHelper::download($rows, $fileName);
    }
}
