<?php
/**
 * AssignmentController — Ödev Yönetimi
 *
 * Routes:
 *   GET  /panel/odevler          → index()
 *   POST /panel/odev/kaydet      → store()
 *   GET  /panel/odev/{id}        → show()
 *   POST /panel/odev/{id}/teslim → submit()
 */
class AssignmentController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'ogrenci']);
        Auth::requirePermission('assignments_read');
        $db       = Database::getInstance()->getConnection();
        $userId   = Auth::id();
        $isTeacher = Auth::hasRole(['admin', 'yonetici', 'ogretmen']);
        $pag      = $this->paginate(25);

        $classId = (int) $this->query('sinif', 0);
        $status  = $this->query('durum', '');

        if ($isTeacher) {
            // Öğretmen: kendi ödevleri
            $where = ['a.teacher_id = :tid'];
            $binds = [':tid' => $userId];
            if ($classId) { $where[] = 'a.class_id = :cid'; $binds[':cid'] = $classId; }

            $whereStr  = 'WHERE ' . implode(' AND ', $where);
            $countStmt = $db->prepare("SELECT COUNT(*) FROM assignments a $whereStr");
            $countStmt->execute($binds);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT a.*, co.name AS course_name, cl.name AS class_name,
                       COUNT(s.id) AS submitted_count,
                       (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id=a.class_id AND ce.left_at IS NULL) AS total_students
                FROM assignments a
                JOIN courses co ON co.id = a.course_id
                JOIN classes cl ON cl.id = a.class_id
                LEFT JOIN assignment_submissions s ON s.assignment_id=a.id AND s.status IN ('submitted','graded')
                $whereStr
                GROUP BY a.id
                ORDER BY a.due_date DESC
                LIMIT :limit OFFSET :offset
            ");
        } else {
            // Öğrenci: sınıfındaki ödevler
            $where = [
                'EXISTS (SELECT 1 FROM class_enrollments ce WHERE ce.class_id=a.class_id AND ce.student_id=:sid AND ce.left_at IS NULL)',
            ];
            $binds = [':sid' => $userId];
            if ($status === 'bekleyen') {
                $where[] = 'a.due_date >= CURDATE()';
                $where[] = 'NOT EXISTS (SELECT 1 FROM assignment_submissions sub WHERE sub.assignment_id=a.id AND sub.student_id=:sid2 AND sub.status IN (\'submitted\',\'graded\'))';
                $binds[':sid2'] = $userId;
            }

            $whereStr  = 'WHERE ' . implode(' AND ', $where);
            $countStmt = $db->prepare("SELECT COUNT(*) FROM assignments a $whereStr");
            $countStmt->execute($binds);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT a.*, co.name AS course_name, cl.name AS class_name,
                       sub.status AS my_status
                FROM assignments a
                JOIN courses co ON co.id = a.course_id
                JOIN classes cl ON cl.id = a.class_id
                LEFT JOIN assignment_submissions sub ON sub.assignment_id=a.id AND sub.student_id=:sid3
                $whereStr
                ORDER BY a.due_date ASC
                LIMIT :limit OFFSET :offset
            ");
            $binds[':sid3'] = $userId;
        }

        foreach ($binds as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $pag['limit'],  \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pag['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        $assignments = $stmt->fetchAll();

        // Öğretmene sınıf listesi
        $classes = [];
        if ($isTeacher) {
            $classes = $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll();
        }

        // Ders listesi (öğretmen için yeni ödev formu)
        $courses = $isTeacher
            ? $db->query("SELECT id, name FROM courses WHERE is_active=1 ORDER BY name")->fetchAll()
            : [];

        $totalPages = (int) ceil($total / $pag['limit']);

        $this->view('assignments/index', [
            'page_title'  => 'Ödevler',
            'assignments' => $assignments,
            'classes'     => $classes,
            'courses'     => $courses,
            'total'       => $total,
            'totalPages'  => $totalPages,
            'page'        => $pag['page'],
            'classId'     => $classId,
            'status'      => $status,
            'isTeacher'   => $isTeacher,
        ]);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'ogretmen']);
        Auth::requirePermission('assignments_create');
        CSRF::verifyOrFail();

        $db      = Database::getInstance()->getConnection();
        $title   = trim($_POST['title']    ?? '');
        $desc    = trim($_POST['description'] ?? '') ?: null;
        $classId = (int) ($_POST['class_id']  ?? 0);
        $courseId = (int) ($_POST['course_id'] ?? 0);
        $dueDate  = trim($_POST['due_date']   ?? '');
        $maxScore = (int) ($_POST['max_score'] ?? 100) ?: 100;

        if (!$title || !$classId || !$courseId || !$dueDate) {
            $this->flash('error', 'Başlık, sınıf, ders ve son tarih zorunludur.');
            $this->redirect('/panel/odevler');
        }

        $db->prepare("
            INSERT INTO assignments (class_id, course_id, teacher_id, title, description, due_date, max_score)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$classId, $courseId, Auth::id(), $title, $desc, $dueDate, $maxScore]);

        $this->flash('success', 'Ödev oluşturuldu.');
        $this->redirect('/panel/odevler');
    }

    public function show(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'ogretmen', 'ogrenci']);
        Auth::requirePermission('assignments_read');
        $id      = (int) ($params['id'] ?? 0);
        $db      = Database::getInstance()->getConnection();
        $userId  = Auth::id();

        $stmt = $db->prepare("
            SELECT a.*, co.name AS course_name, cl.name AS class_name,
                   CONCAT(u.first_name,' ',u.last_name) AS teacher_name
            FROM assignments a
            JOIN courses co ON co.id = a.course_id
            JOIN classes cl ON cl.id = a.class_id
            JOIN users u ON u.id = a.teacher_id
            WHERE a.id=? LIMIT 1
        ");
        $stmt->execute([$id]);
        $assignment = $stmt->fetch();
        if (!$assignment) $this->redirect('/panel/odevler');

        $isTeacher = Auth::hasRole(['admin', 'yonetici', 'ogretmen']);

        // Öğrenci rolü yalnızca aktif kayıtlı olduğu sınıfın ödevini görebilir (IDOR koruması)
        if (!$isTeacher && !$this->isStudentEnrolled($db, (int) $assignment['class_id'], $userId)) {
            $this->redirect('/panel/yetkisiz');
        }

        // Teslimler (öğretmen görür)
        $submissions = [];
        if ($isTeacher) {
            $subStmt = $db->prepare("
                SELECT s.*, CONCAT(u.first_name,' ',u.last_name) AS student_name,
                       sp.student_number
                FROM assignment_submissions s
                JOIN users u ON u.id = s.student_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id
                WHERE s.assignment_id=?
                ORDER BY s.submitted_at DESC
            ");
            $subStmt->execute([$id]);
            $submissions = array_map([$this, 'enrichSubmissionRow'], $subStmt->fetchAll());
        }

        // Kendi teslimim (öğrenci görür)
        $mySubmission = null;
        if (!$isTeacher) {
            $myStmt = $db->prepare("SELECT * FROM assignment_submissions WHERE assignment_id=? AND student_id=? LIMIT 1");
            $myStmt->execute([$id, $userId]);
            $row = $myStmt->fetch();
            $mySubmission = $row ? $this->enrichSubmissionRow($row) : null;
        }

        $this->view('assignments/show', [
            'page_title'   => $assignment['title'],
            'assignment'   => $assignment,
            'submissions'  => $submissions,
            'mySubmission' => $mySubmission,
            'isTeacher'    => $isTeacher,
        ]);
    }

    public function submit(array $params = []): void
    {
        Auth::requireRole(['ogrenci']);
        Auth::requirePermission('assignments_read');
        CSRF::verifyOrFail();

        $id     = (int) ($params['id'] ?? 0);
        $db     = Database::getInstance()->getConnection();
        $userId = Auth::id();

        $stmt = $db->prepare("SELECT id, class_id, due_date FROM assignments WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $assignment = $stmt->fetch();
        if (!$assignment) $this->redirect('/panel/odevler');

        if (!$this->isStudentEnrolled($db, (int) $assignment['class_id'], $userId)) {
            $this->redirect('/panel/yetkisiz');
        }

        // Notlandırılmış ödev tekrar teslim edilip üzerine yazılamaz
        $existingStmt = $db->prepare("SELECT status FROM assignment_submissions WHERE assignment_id=? AND student_id=? LIMIT 1");
        $existingStmt->execute([$id, $userId]);
        if ($existingStmt->fetchColumn() === 'graded') {
            $this->flash('error', 'Notlandırılmış ödev güncellenemez.');
            $this->redirect('/panel/odev/' . $id);
        }

        $isLate  = date('Y-m-d') > $assignment['due_date'];
        $status  = $isLate ? 'late' : 'submitted';
        $content = trim($_POST['content'] ?? '') ?: null;

        // İsteğe bağlı dosya / fotoğraf yüklemesi
        $attachmentPath = null;
        $attachmentAbs  = null;
        $file           = $_FILES['attachment'] ?? null;

        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = $this->handleAttachmentUpload($file, $id, $userId);
            if (!empty($upload['error'])) {
                $this->flash('error', $upload['error']);
                $this->redirect('/panel/odev/' . $id);
            }
            $attachmentPath = $upload['path'];
            $attachmentAbs  = $upload['abs'];
        }

        try {
            $this->saveSubmission($db, $id, $userId, $status, $content, $attachmentPath);
        } catch (\Throwable $e) {
            if ($attachmentAbs && is_file($attachmentAbs)) {
                @unlink($attachmentAbs);
            }
            error_log('AssignmentController::submit error: ' . $e->getMessage());
            $this->flash('error', 'Ödev teslimi kaydedilemedi.');
            $this->redirect('/panel/odev/' . $id);
        }

        $this->flash('success', $isLate ? 'Ödev geç teslim edildi.' : 'Ödev teslim edildi.');
        $this->redirect('/panel/odev/' . $id);
    }

    /**
     * Öğrencinin ilgili sınıfa aktif kaydının olup olmadığını doğrular.
     */
    private function isStudentEnrolled(\PDO $db, int $classId, int $studentId): bool
    {
        $stmt = $db->prepare("
            SELECT 1 FROM class_enrollments
            WHERE class_id = ? AND student_id = ? AND left_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([$classId, $studentId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * İsteğe bağlı ödev ek dosyasını doğrular (uzantı + finfo MIME + boyut) ve uploads/assignments/ altına kaydeder.
     *
     * @return array{path?: string, abs?: string, error?: string}
     */
    private function handleAttachmentUpload(array $file, int $assignmentId, int $studentId): array
    {
        $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            if (in_array($errCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return ['error' => 'Ek dosya boyutu en fazla 5 MB olabilir.'];
            }
            return ['error' => 'Dosya yüklenirken bir hata oluştu.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['error' => 'Geçersiz dosya yükleme isteği.'];
        }

        $maxBytes = 5 * 1024 * 1024;
        $size     = (int) ($file['size'] ?? 0);
        $diskSize = @filesize($tmpPath);
        if ($size <= 0 || $size > $maxBytes || ($diskSize !== false && $diskSize > $maxBytes)) {
            return ['error' => 'Ek dosya boyutu 5 MB sınırını aşamaz.'];
        }

        $ext = strtolower((string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowedMimes = [
            'image/jpeg'      => ['jpg', 'jpeg'],
            'image/png'       => ['png'],
            'image/webp'      => ['webp'],
            'application/pdf' => ['pdf'],
        ];
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (!in_array($ext, $allowedExts, true)) {
            return ['error' => 'Sadece JPG, JPEG, PNG, WebP veya PDF dosyaları yüklenebilir.'];
        }

        $mime = '';
        if (class_exists('\finfo')) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($tmpPath);
        } elseif (function_exists('mime_content_type')) {
            $mime = (string) mime_content_type($tmpPath);
        }

        if ($mime !== '') {
            if (!isset($allowedMimes[$mime]) || !in_array($ext, $allowedMimes[$mime], true)) {
                return ['error' => 'Dosya içeriği izin verilen türle (JPG, PNG, WebP, PDF) uyuşmuyor.'];
            }
        }

        if ($ext === 'pdf') {
            $fh   = @fopen($tmpPath, 'rb');
            $head = $fh ? (string) @fread($fh, 5) : '';
            if ($fh) @fclose($fh);
            if (!str_starts_with($head, '%PDF-')) {
                return ['error' => 'Geçerli bir PDF dosyası yükleyiniz.'];
            }
        } else {
            $imgInfo = @getimagesize($tmpPath);
            if ($imgInfo === false) {
                return ['error' => 'Geçerli bir görsel dosyası (JPG, PNG, WebP) yükleyiniz.'];
            }
            $expectedType = match ($ext) {
                'jpg', 'jpeg' => IMAGETYPE_JPEG,
                'png'         => IMAGETYPE_PNG,
                'webp'        => defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : null,
                default       => null,
            };
            if ($expectedType !== null && (int) ($imgInfo[2] ?? 0) !== $expectedType) {
                return ['error' => 'Görsel formatı dosya uzantısı ile uyuşmuyor.'];
            }
        }

        $uploadDir = APP_ROOT . '/uploads/assignments';
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
            return ['error' => 'Yükleme dizini oluşturulamadı.'];
        }

        $fileName = 'asgn_' . $assignmentId . '_stu_' . $studentId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destAbs  = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file($tmpPath, $destAbs)) {
            return ['error' => 'Dosya sunucuya kaydedilemedi.'];
        }

        return [
            'path' => 'uploads/assignments/' . $fileName,
            'abs'  => $destAbs,
        ];
    }

    /**
     * Ödev teslimini mevcut tablo şemasına göre kaydeder (file_path/attachment_path ve content/submission_text uyumlu).
     */
    private function saveSubmission(
        \PDO    $db,
        int     $assignmentId,
        int     $studentId,
        string  $status,
        ?string $content,
        ?string $attachmentPath = null
    ): void {
        $textCol   = null;
        $fileCol   = null;
        $allowNull = true;

        try {
            $cols   = $db->query("SHOW COLUMNS FROM assignment_submissions")->fetchAll(\PDO::FETCH_ASSOC);
            $colMap = [];
            foreach ($cols as $col) {
                $colMap[$col['Field']] = $col;
            }
            foreach (['content', 'submission_text'] as $candidate) {
                if (isset($colMap[$candidate])) {
                    $textCol   = $candidate;
                    $allowNull = (($colMap[$candidate]['Null'] ?? 'YES') === 'YES');
                    break;
                }
            }
            foreach (['file_path', 'attachment_path'] as $candidate) {
                if (isset($colMap[$candidate])) {
                    $fileCol = $candidate;
                    break;
                }
            }
        } catch (\Throwable $e) {
            error_log('AssignmentController::saveSubmission column inspect error: ' . $e->getMessage());
        }

        // Eğer ayrı file_path / attachment_path sütunu yoksa yolu metin alanına ekle
        if ($attachmentPath !== null && $fileCol === null) {
            $marker  = '[Ek Dosya: ' . $attachmentPath . ']';
            $content = ($content !== null && $content !== '')
                ? ($content . "\n\n" . $marker)
                : $marker;
        }

        $colsToSave   = ['assignment_id', 'student_id'];
        $valuesToSave = [$assignmentId, $studentId];
        $updates      = ['status=VALUES(status)', 'submitted_at=NOW()'];

        if ($textCol !== null) {
            $colsToSave[]   = $textCol;
            $valuesToSave[] = ($content === null && !$allowNull) ? '' : $content;
            $updates[]      = "{$textCol}=VALUES({$textCol})";
        }

        if ($fileCol !== null && $attachmentPath !== null) {
            $colsToSave[]   = $fileCol;
            $valuesToSave[] = $attachmentPath;
            $updates[]      = "{$fileCol}=VALUES({$fileCol})";
        }

        $colsToSave[]   = 'status';
        $valuesToSave[] = $status;

        $colList      = implode(', ', $colsToSave) . ', submitted_at';
        $placeholders = implode(', ', array_fill(0, count($valuesToSave), '?')) . ', NOW()';
        $updateClause = implode(', ', $updates);

        try {
            $db->prepare("
                INSERT INTO assignment_submissions ({$colList})
                VALUES ({$placeholders})
                ON DUPLICATE KEY UPDATE {$updateClause}
            ")->execute($valuesToSave);
            return;
        } catch (\PDOException $e) {
            error_log('AssignmentController::saveSubmission insert fallback: ' . $e->getMessage());
        }

        $db->prepare("
            INSERT INTO assignment_submissions (assignment_id, student_id, status, submitted_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                status=VALUES(status), submitted_at=NOW()
        ")->execute([$assignmentId, $studentId, $status]);
    }

    /**
     * Teslim satırından güvenli ek dosya yolunu ve temizlenmiş teslim metnini ayırır.
     */
    private function enrichSubmissionRow(array $row): array
    {
        $rawText = $row['content'] ?? $row['submission_text'] ?? null;
        $rawFile = $row['file_path'] ?? $row['attachment_path'] ?? null;

        $attachmentPath = $this->sanitizeAttachmentPath($rawFile);
        $cleanText      = is_string($rawText) ? $rawText : null;

        if ($cleanText !== null && preg_match('/\[Ek Dosya:\s*([^\]]+)\]/i', $cleanText, $m)) {
            $extracted = $this->sanitizeAttachmentPath($m[1]);
            if ($extracted !== null) {
                if ($attachmentPath === null) {
                    $attachmentPath = $extracted;
                }
                $cleanText = trim((string) preg_replace('/\s*\[Ek Dosya:\s*[^\]]+\]\s*/i', "\n", $cleanText));
                if ($cleanText === '') {
                    $cleanText = null;
                }
            }
        }

        $row['attachment_path_clean'] = $attachmentPath;
        $row['clean_text']            = $cleanText;
        return $row;
    }

    private function sanitizeAttachmentPath(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $norm = str_replace('\\', '/', ltrim(trim($raw), '/'));
        if ($norm === '' || str_contains($norm, '..')) {
            return null;
        }
        if (!preg_match('#^uploads/assignments/[A-Za-z0-9_.\-]+\.(jpg|jpeg|png|webp|pdf)$#i', $norm)) {
            return null;
        }
        return $norm;
    }
}
