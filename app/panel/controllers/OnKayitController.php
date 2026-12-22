<?php
/**
 * OnKayitController — Ön Kayıt ekranı (liste, taslak onayı, link paylaşma, resmi kayda çevirme).
 *
 * Yetkiler: on_kayit_read / create (yeni + link) / update (düzenle, taslak onaylama) / delete / convert.
 * İş kuralları core/OnKayit.php'dedir; resmi kayıt StudentController::storeFromOnKayit ile açılır.
 */
class OnKayitController extends PanelController
{
    private const PER_PAGE  = 30;
    private const LIST_PATH = '/panel/on-kayit';

    // ================================================================
    // LİSTE
    // ================================================================

    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_read');
        $db = Database::getInstance()->getConnection();

        if (!OnKayit::ready($db)) {
            $this->view('on_kayit/index', ['page_title' => 'Ön Kayıt', 'ready' => false]);
            return;
        }

        $q = fn (string $k): string => OnKayit::str($this->query($k, ''));
        $filters = [
            'ara'   => mb_substr($q('ara'), 0, 100),
            'durum' => $q('durum') === 'hepsi' || isset(OnKayit::STATUSES[$q('durum')]) ? $q('durum') : '',
            'sinif' => in_array($q('sinif'), OnKayit::GRADES, true) ? $q('sinif') : '',
            'donem' => max(0, (int) $q('donem')),
            'takip' => in_array($q('takip'), ['bugun', 'gecikti', 'ileri'], true) ? $q('takip') : '',
        ];
        $page   = max(1, (int) $q('sayfa'));
        $result = OnKayit::search($db, $filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        $current = null;
        $openId  = (int) $q('ac');
        if ($openId > 0) {
            $current = OnKayit::find($db, $openId);
            if (!$current) {
                $this->flash('error', 'Ön kayıt bulunamadı; silinmiş olabilir.');
                $this->redirect(self::LIST_PATH);
            }
        }

        $modalErrors = $_SESSION['form_errors'] ?? [];
        $modalOld    = is_array($_SESSION['form_old'] ?? null) ? $_SESSION['form_old'] : [];
        unset($_SESSION['form_errors'], $_SESSION['form_old']);
        if ($current) {
            $modalOld += OnKayit::decode($current['form_data'] ?? null);
        }

        $warnings = $current ? OnKayit::warnings($db, $current) : [];
        foreach ($warnings as &$w) {
            if (isset($w['url'])) {
                $w['url'] = APP_BASE . $w['url'];
            }
        }
        unset($w);

        $canCreate = Auth::can('on_kayit_create');
        $this->view('on_kayit/index', [
            'page_title'       => 'Ön Kayıt',
            'ready'            => true,
            'rows'             => $result['rows'],
            'drafts'           => OnKayit::drafts($db),
            'links'            => $canCreate ? OnKayit::sentLinks($db) : [],
            'counts'           => OnKayit::counts($db),
            'filters'          => ['donem' => $filters['donem'] ?: ''] + $filters,
            'total'            => $result['total'],
            'totalPages'       => (int) ceil($result['total'] / self::PER_PAGE),
            'page'             => $page,
            'perPage'          => self::PER_PAGE,
            'terms'            => TermController::allTerms(),
            'classes'          => $db->query("SELECT id, name FROM classes WHERE is_active=1 ORDER BY name")->fetchAll(),
            'studentDefs'      => StudentDefinitions::grouped($db, true),
            'teachers'         => StudentDefinitions::teachers($db),
            'parentNamesReady' => StudentContract::ready($db),
            'activeTermId'     => TermController::activeTermId(),
            'modalOld'         => $modalOld,
            'modalErrors'      => $modalErrors,
            'openNewModal'     => $canCreate && !$current && ($q('yeni') !== '' || $modalErrors),
            'current'          => $current,
            'currentNotes'     => $current ? OnKayit::notes($db, $openId) : [],
            'currentWarnings'  => $warnings,
            'canCreate'        => $canCreate,
            'canUpdate'        => Auth::can('on_kayit_update'),
            'canDelete'        => Auth::can('on_kayit_delete'),
            'canConvert'       => Auth::can('on_kayit_convert'),
        ]);
    }

    // ================================================================
    // KAYDET / GÜNCELLE
    // ================================================================

    public function store(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(self::LIST_PATH);
        $db    = $this->db();
        $back  = self::LIST_PATH . '?yeni=1';
        $form  = $this->readForm(null, $back);
        $photo = null;
        try {
            $db->beginTransaction();
            $photo = $form['photoExt'] !== null ? OnKayit::storePhoto($_FILES['photo'], $form['photoExt']) : null;
            $id    = OnKayit::insert($db, $form['data'], $form['staff'] + [
                'source' => 'panel', 'photo_path' => $photo, 'created_by' => Auth::id(),
            ]);
            OnKayit::addNote($db, $id, $form['note'], Auth::id());
            $db->commit();
        } catch (\Throwable $e) {
            $this->saveFailed($db, $e, $photo, $back);
        }
        AuditService::log('ON_KAYIT_CREATE', 'on_kayit', 'on_kayit', $id, null, ['status' => $form['staff']['status']]);
        $this->saved(self::fullName($form['data']) . ' ön kaydı oluşturuldu.');
    }

    /** Taslakta «Kaydet» onaydır: kayıt ön kayıt listesine geçer. */
    public function update(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_update');
        CSRF::verifyOrFail();
        SubmitGuard::once(self::LIST_PATH);
        $db   = $this->db();
        $row  = $this->rowOrFail($db, $params);
        $id   = (int) $row['id'];
        $back = self::LIST_PATH . '?ac=' . $id;
        $this->rejectConverted($row);
        $form  = $this->readForm($row, $back);
        $draft = $row['status'] === 'taslak';
        $extra = $form['staff'] + ($draft ? ['approved_by' => Auth::id(), 'approved_at' => date('Y-m-d H:i:s')] : []);
        $photo = null;
        try {
            $db->beginTransaction();
            if ($form['photoExt'] !== null) {
                $extra['photo_path'] = $photo = OnKayit::storePhoto($_FILES['photo'], $form['photoExt']);
            }
            if (!OnKayit::update($db, $id, $form['data'], $extra)) {
                throw new \DomainException('Bu kayıt bu sırada silinmiş ya da resmi kayda dönüşmüş. Sayfayı yenileyin.');
            }
            OnKayit::addNote($db, $id, $form['note'], Auth::id());
            $db->commit();
        } catch (\Throwable $e) {
            $this->saveFailed($db, $e, $photo, $back);
        }
        if ($photo !== null) {
            OnKayit::deletePhoto($row['photo_path']);
        }
        AuditService::log($draft ? 'ON_KAYIT_APPROVE' : 'ON_KAYIT_UPDATE', 'on_kayit', 'on_kayit', $id,
            ['status' => $row['status']], ['status' => $form['staff']['status']]);
        $this->saved(self::fullName($form['data']) . ($draft ? ' ön kayıt listesine eklendi.' : ' ön kaydı güncellendi.'));
    }

    // ================================================================
    // RESMİ KAYIT
    // ================================================================

    /**
     * Ön kaydı gerçek öğrenci kaydına çevirir. Penceredeki son hâl (durum, ücret, not dahil) ve «resmi» işareti
     * öğrenci kaydıyla AYNI transaction'da yazılır: biri olmazsa hiçbiri olmaz.
     */
    public function convert(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_convert');
        CSRF::verifyOrFail();
        SubmitGuard::once(self::LIST_PATH);
        $db   = $this->db();
        // İki kullanıcı aynı anda açarsa ikincisi bekler ve «zaten açılmış» yanıtı alır (kilit istek bitince bırakılır)
        $db->prepare('SELECT GET_LOCK(?, 10)')->execute(['bt_on_kayit_' . (int) ($params['id'] ?? 0)]);
        $row  = $this->rowOrFail($db, $params);
        $id   = (int) $row['id'];
        $back = self::LIST_PATH . '?ac=' . $id;
        $this->rejectConverted($row);
        $form  = $this->readForm($row, $back, true);
        $staff = $form['staff'];
        $fee   = (int) round((float) (array_key_exists('quoted_fee', $staff) ? $staff['quoted_fee'] : $row['quoted_fee']));

        // Öğrenci kaydı doğrulanmış ve temizlenmiş form verisinden açılır (formda olmayan alan ön kayıttan gelir)
        $_POST = $form['data'] + $_POST;

        require_once APP_ROOT . '/app/panel/controllers/StudentController.php';
        (new StudentController())->storeFromOnKayit([
            'error_redirect' => $back,
            'photo_source'   => OnKayit::photoFile($row['photo_path'] ?? null),
            'before_commit'  => static function (int $userId, string $studentNo, \PDO $db) use ($id, $row, $form, $staff): void {
                $now   = date('Y-m-d H:i:s');
                $extra = ['status' => 'resmi', 'converted_user_id' => $userId, 'converted_by' => Auth::id(), 'converted_at' => $now]
                    + ($row['status'] === 'taslak' ? ['approved_by' => Auth::id(), 'approved_at' => $now] : []) + $staff;
                if (!OnKayit::update($db, $id, $form['data'], $extra)) {
                    throw new \DomainException('Bu ön kayıt silinmiş ya da resmi kaydı zaten açılmış. Sayfayı yenileyin.');
                }
                OnKayit::addNote($db, $id, $form['note'], Auth::id());
            },
            'after_commit'   => static function (int $userId, string $studentNo) use ($id, $row): string {
                AuditService::log('ON_KAYIT_CONVERT', 'on_kayit', 'on_kayit', $id, ['status' => $row['status']],
                    ['status' => 'resmi', 'student_user_id' => $userId, 'student_number' => $studentNo]);
                return '';
            },
            'success_url'    => static function (int $userId) use ($fee, $db): string {
                $card = APP_BASE . '/panel/ogrenci/' . $userId;
                return $fee > 0 && FinanceV2::ready($db) && Auth::can('finance_read') && Auth::can('finance_create')
                    ? $card . '/finans?ucret=' . $fee . '#ucret'
                    : $card;
            },
        ]);
    }

    // ================================================================
    // SİL / FOTOĞRAF
    // ================================================================

    public function delete(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_delete');
        CSRF::verifyOrFail();
        $db   = $this->db();
        $row  = $this->rowOrFail($db, $params);
        $id   = (int) $row['id'];
        $file = OnKayit::photoFile($row['photo_path'] ?? null) !== null ? (string) $row['photo_path'] : null;
        try {
            $trashId = TrashBin::remove($db, 'on_kayit', self::fullName($row) . ' (' . OnKayit::statusLabel($row['status']) . ')', [
                ['pre_registrations', 'id = ?', [$id]],
                ['pre_registration_notes', 'pre_registration_id = ?', [$id]],
            ], $file !== null ? ['files' => [$file]] : [], Auth::id());
        } catch (\Throwable $e) {
            $this->fail('Ön kayıt silinemedi.' . $this->errorDetail($e, 'OnKayit::delete'), 500, self::LIST_PATH);
        }
        if ($trashId === null) {
            OnKayit::deletePhoto($file); // çöp kutusu kurulu değilse kayıt doğrudan silinir, fotoğraf geride kalmasın
        }
        AuditService::log('ON_KAYIT_DELETE', 'on_kayit', 'on_kayit', $id, ['status' => $row['status']], null);
        $this->saved(self::fullName($row) . ' ön kaydı silindi.');
    }

    public function photo(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_read');
        $db   = Database::getInstance()->getConnection();
        $row  = OnKayit::ready($db) ? OnKayit::find($db, (int) ($params['id'] ?? 0)) : null;
        $file = OnKayit::photoFile($row['photo_path'] ?? null);
        if ($file === null) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)]);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, no-store');
        readfile($file);
        exit;
    }

    // ================================================================
    // LİNK
    // ================================================================

    public function createLink(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_create');
        CSRF::verifyOrFail();
        SubmitGuard::once(self::LIST_PATH);
        $db    = $this->db();
        $hours = OnKayit::normHours($_POST['saat'] ?? null);
        try {
            $link = OnKayit::createLink($db, $hours, Auth::id());
        } catch (\Throwable $e) {
            $this->jsonError('Link oluşturulamadı.' . $this->errorDetail($e, 'OnKayit::createLink'), 500);
        }
        AuditService::log('ON_KAYIT_LINK', 'on_kayit', 'on_kayit_link', $link['id'], null, ['hours' => $hours]);
        header('Cache-Control: no-store');
        $this->json([
            'success' => true,
            'id'      => $link['id'],
            'url'     => OnKayit::siteOrigin() . '/on-kayit/' . $link['token'],
        ] + self::linkTexts($link['expires_at']));
    }

    /** Süreyi değiştirir: seçilen süre şimdiden başlar. */
    public function linkDuration(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_create');
        CSRF::verifyOrFail();
        $db      = $this->db();
        $expires = date('Y-m-d H:i:s', time() + OnKayit::normHours($_POST['saat'] ?? null) * 3600);
        $id      = $this->openLinkOrFail($db, $params);
        $db->prepare("UPDATE pre_registration_links SET expires_at = ? WHERE id = ? AND used_at IS NULL AND revoked_at IS NULL")
           ->execute([$expires, $id]);
        $this->json(['success' => true] + self::linkTexts($expires));
    }

    /** «Gönderilen linkler» listesi için: hangi numaraya, ne zaman paylaşıldı / kopyalandı. */
    public function linkShared(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_create');
        CSRF::verifyOrFail();
        $db    = $this->db();
        $id    = $this->openLinkOrFail($db, $params);
        $phone = Phone::normalize(OnKayit::str($_POST['phone'] ?? ''));
        $col   = OnKayit::str($_POST['tur'] ?? '') === 'kopyala' ? 'copied_at' : 'shared_at';
        $db->prepare("UPDATE pre_registration_links SET {$col} = ?, phone = COALESCE(?, phone) WHERE id = ?")
           ->execute([date('Y-m-d H:i:s'), $phone, $id]);
        $this->json(['success' => true]);
    }

    public function linkRevoke(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('on_kayit_create');
        CSRF::verifyOrFail();
        $db = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $st = $db->prepare("UPDATE pre_registration_links SET revoked_at = ?, revoked_by = ? WHERE id = ? AND used_at IS NULL AND revoked_at IS NULL");
        $st->execute([date('Y-m-d H:i:s'), Auth::id(), $id]);
        if ($st->rowCount() !== 1) {
            $this->fail('Link bulunamadı ya da artık açık değil.', 409, self::LIST_PATH);
        }
        AuditService::log('ON_KAYIT_LINK_REVOKE', 'on_kayit', 'on_kayit_link', $id);
        $this->saved('Link iptal edildi; artık açılmaz.');
    }

    // ================================================================
    // YARDIMCILAR
    // ================================================================

    /** @return array{expires_text:string,message:string} mesajda adres yerine {link} yer tutucusu */
    private static function linkTexts(string $expires): array
    {
        $text = OnKayit::expiresText($expires);
        return ['expires_text' => $text, 'message' => OnKayit::shareMessage(SystemSettings::institution()['name'], '{link}', $text)];
    }

    private function openLinkOrFail(\PDO $db, array $params): int
    {
        $link = OnKayit::findLinkById($db, (int) ($params['id'] ?? 0));
        if (!$link || !empty($link['used_at']) || !empty($link['revoked_at'])) {
            $this->jsonError('Link bulunamadı ya da artık açık değil.', 409);
        }
        return (int) $link['id'];
    }

    /** Yazma uçlarının bağlantısı: kart çalışmadıysa işlem yapılmaz. */
    private function db(): \PDO
    {
        $db = Database::getInstance()->getConnection();
        if (!OnKayit::ready($db)) {
            $this->fail('Ön Kayıt henüz kurulmadı (Süper Admin › Migrasyon Merkezi).', 503, self::LIST_PATH);
        }
        return $db;
    }

    /** @return array<string,mixed> */
    private function rowOrFail(\PDO $db, array $params): array
    {
        $row = OnKayit::find($db, (int) ($params['id'] ?? 0));
        if (!$row) {
            $this->fail('Ön kayıt bulunamadı; silinmiş olabilir.', 404, self::LIST_PATH);
        }
        return $row;
    }

    private function rejectConverted(array $row): void
    {
        if ($row['status'] === 'resmi') {
            $this->fail('Resmi kaydı açılmış ön kayıt değiştirilemez; öğrenci kartından düzenleyin.', 409, self::LIST_PATH . '?ac=' . (int) $row['id']);
        }
    }

    /**
     * Pencere formu: form_data (gönderilmeyen alanlar eski değerini korur) + görüşme alanları. Hata varsa 422 ile biter.
     * $full: resmi kayıt; TC, doğum tarihi ve veli bilgileri de zorunlu (ön kayıtta ad, soyad, telefon, sınıf yeter).
     * @return array{data:array<string,mixed>,staff:array<string,mixed>,note:string,photoExt:?string}
     */
    private function readForm(?array $row, string $back, bool $full = false): array
    {
        $data   = OnKayit::collect($_POST, false) + OnKayit::decode($row['form_data'] ?? null);
        $errors = OnKayit::validate($data, false, $_POST, null, $full);
        $photo  = OnKayit::checkPhoto($_FILES['photo'] ?? null);
        if ($photo['error'] !== null) {
            $errors['photo'] = $photo['error'];
        }

        // Görüşme alanları; formda gönderilmeyen alan değişmez
        $post   = static fn (string $k): ?string => array_key_exists($k, $_POST) ? OnKayit::str($_POST[$k]) : null;
        $status = $post('durum') ?: (in_array($row['status'] ?? '', OnKayit::EDITABLE_STATUSES, true) ? $row['status'] : 'yeni');
        if (!in_array($status, OnKayit::EDITABLE_STATUSES, true)) {
            $errors['durum'] = 'Durum listeden seçilmeli.';
        }
        $staff = ['status' => $status];
        if (($d = $post('takip_tarihi')) !== null) {
            if ($d !== '' && !OnKayit::isDate($d)) {
                $errors['takip_tarihi'] = 'Takip tarihi geçerli değil.';
            }
            $staff['follow_up_date'] = $d ?: null;
        }
        if (($f = $post('gorusulen_ucret')) !== null) {
            $fee = FinanceV2::parseLira($f);
            if ($fee < 0 || $fee > 100000000 || ($fee === 0 && preg_match('/[1-9]/', $f))) {
                $errors['gorusulen_ucret'] = 'Ücret geçerli değil.';
            }
            $staff['quoted_fee'] = $fee > 0 ? $fee : null;
        }
        if ($status !== 'olumsuz') {
            $staff['lost_reason'] = null;
        } elseif (($l = $post('olumsuz_neden')) !== null) {
            $staff['lost_reason'] = mb_substr(TrUpper::text($l), 0, 255) ?: null;
        }

        if ($errors) {
            if ($full) {
                $errors['general'] = 'Resmi kayıt için işaretli bilgileri tamamlayın.';
            }
            if ($this->wantsJson()) {
                $this->json(['success' => false, 'errors' => $errors], 422);
            }
            $_SESSION['form_errors'] = $errors;
            $_SESSION['form_old']    = $data + ['durum' => $status, 'new_note' => (string) $post('new_note')]
                + array_filter(['takip_tarihi' => $d, 'gorusulen_ucret' => $f, 'olumsuz_neden' => $post('olumsuz_neden')], 'is_string');
            $this->redirect($back);
        }
        return ['data' => $data, 'staff' => $staff, 'note' => (string) $post('new_note'), 'photoExt' => $photo['ext']];
    }

    private static function fullName(array $r): string
    {
        return trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
    }

    private function wantsJson(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    /** Başarı: uyarı mesajı + liste (AJAX'ta JSON yönlendirme). */
    private function saved(string $message): never
    {
        $this->flash('success', $message);
        if ($this->wantsJson()) {
            $this->json(['success' => true, 'message' => $message, 'redirect' => APP_BASE . self::LIST_PATH]);
        }
        $this->redirect(self::LIST_PATH, 303);
        exit;
    }

    private function fail(string $message, int $status, string $back): never
    {
        if ($this->wantsJson()) {
            $this->json(['success' => false, 'error' => $message, 'errors' => ['general' => $message]], $status);
        }
        $this->flash('error', $message);
        $this->redirect($back, 303);
        exit;
    }

    private function saveFailed(\PDO $db, \Throwable $e, ?string $photo, string $back): never
    {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        OnKayit::deletePhoto($photo);
        if ($e instanceof \DomainException) {
            $this->fail($e->getMessage(), 409, $back);
        }
        $this->fail('Ön kayıt kaydedilemedi.' . $this->errorDetail($e, 'OnKayit'), 500, $back);
    }
}
