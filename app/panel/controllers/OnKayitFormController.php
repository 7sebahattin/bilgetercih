<?php
/**
 * OnKayitFormController — halka açık «Ön Kayıt Formu» (süreli, tek kullanımlık link).
 *
 * Adres /on-kayit/{jeton}; kök index.php isteği buraya devreder (rota: /panel/on-kayit-formu/{jeton}).
 *  - Sayfayı açmak linki tüketmez (WhatsApp önizleme robotu da açar); link yalnız başarılı kayıtta kapanır.
 *  - Yanıt, yazılan TC ya da telefonun sistemde kayıtlı olup olmadığını söylemez.
 *  - Jeton, TC ve telefon denetim kaydına, bildirime ve log'a yazılmaz.
 */
class OnKayitFormController extends PanelController
{
    /** Gönderimi bu oturumda tamamlanan linkler (özet => öğrencinin adı); teşekkür ekranı bir kez gösterilir. */
    private const DONE_KEY = '_on_kayit_tamam';

    private const BOT_UA = '/bot|crawl|spider|preview|slurp|fetch|curl|wget|python|headless|whatsapp|facebookexternalhit|facebot|telegram|slack|discord|skype|viber|embedly/i';

    private const OG_IMAGE = '/assets/on-kayit/og.png';

    private const STATE_TEXT = [
        'yok'          => 'Bu bağlantı geçerli değil.',
        'suresi_doldu' => 'Bu bağlantının süresi doldu. Kurumdan yeni bağlantı isteyin.',
        'kullanildi'   => 'Bu bağlantı daha önce kullanılmış.',
        'iptal'        => 'Bu bağlantı iptal edildi. Kurumdan yeni bağlantı isteyin.',
    ];

    public function show(array $params = []): void
    {
        $this->headers();
        $db    = Database::getInstance()->getConnection();
        $token = (string) ($params['token'] ?? '');
        $link  = $this->link($db, $token);

        $hash = OnKayit::hashToken($token);
        if (isset($_SESSION[self::DONE_KEY][$hash])) {
            $first = (string) $_SESSION[self::DONE_KEY][$hash];
            unset($_SESSION[self::DONE_KEY][$hash]);
            $this->state('tesekkur', $first);
        }
        $state = OnKayit::linkState($link);
        if ($state !== 'ok') {
            $this->state($state);
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (empty($link['opened_at']) && $ua !== '' && !preg_match(self::BOT_UA, $ua)) {
            $db->prepare("UPDATE pre_registration_links SET opened_at = ? WHERE id = ? AND opened_at IS NULL")
               ->execute([date('Y-m-d H:i:s'), (int) $link['id']]);
        }
        $this->form($db, $token, $link);
    }

    public function submit(array $params = []): void
    {
        $this->headers();
        $db    = Database::getInstance()->getConnection();
        $token = (string) ($params['token'] ?? '');
        $hash  = OnKayit::hashToken($token);
        $done  = APP_BASE . '/on-kayit/' . $token;

        // Dosya sunucu sınırını aşınca PHP bütün POST'u boş verir; «güvenlik hatası» yerine gerçek neden söylenir
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $error = 'Fotoğraf çok büyük. En çok 2 MB fotoğraf seçin ya da fotoğrafsız gönderin.';
            $this->reply($db, $token, ['photo' => $error]);
        }
        CSRF::verifyOrFail();

        $link  = $this->link($db, $token);
        $state = OnKayit::linkState($link, null, true);
        if ($state === 'kullanildi' && isset($_SESSION[self::DONE_KEY][$hash])) {
            $this->finish($done); // çift tıklama ya da kesilen yanıtın tekrarı: kayıt zaten alındı
        }
        // once() yerine doğrudan denetim: once() istek yolunu (jetonu) denetim günlüğüne yazar
        if (SubmitGuard::isDuplicate()) {
            $this->wantsJson()
                ? $this->jsonError('Bu form zaten gönderildi. Sayfayı yenileyip tekrar deneyin.', 409)
                : $this->redirect('/on-kayit/' . $token, 303);
        }
        if ($state !== 'ok') {
            $this->closed($state);
        }

        $data   = OnKayit::collect($_POST, true);
        $errors = OnKayit::validate($data, true, $_POST, StudentDefinitions::grouped($db, true));
        $photo  = OnKayit::checkPhoto($_FILES['photo'] ?? null);
        if ($photo['error'] !== null) {
            $errors['photo'] = $photo['error'];
        }
        if ($errors) {
            $this->reply($db, $token, $errors, $link);
        }

        $path = null;
        try {
            $now  = date('Y-m-d H:i:s');
            $path = $photo['ext'] !== null ? OnKayit::storePhoto($_FILES['photo'], $photo['ext']) : null;
            $db->beginTransaction();
            if (!OnKayit::consumeLink($db, (int) $link['id'])) {
                $db->rollBack();
                OnKayit::deletePhoto($path);
                $state = OnKayit::linkState($this->link($db, $token), null, true);
                $this->closed($state === 'ok' ? 'kullanildi' : $state);
            }
            $id = OnKayit::insert($db, $data, [
                'status'            => 'taslak',
                'source'            => 'link',
                'link_id'           => (int) $link['id'],
                'photo_path'        => $path,
                'kvkk_at'           => $now,
                'health_consent_at' => ($data['health_notes'] ?? '') !== '' ? $now : null,
            ]);
            $db->prepare("UPDATE pre_registration_links SET pre_registration_id = ? WHERE id = ?")->execute([$id, (int) $link['id']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            OnKayit::deletePhoto($path);
            error_log('[OnKayitForm::submit] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            $this->reply($db, $token, ['general' => 'Bilgileriniz şu anda kaydedilemedi. Lütfen biraz sonra tekrar deneyin.'], $link, 500);
        }

        $_SESSION[self::DONE_KEY][$hash] = $data['first_name'];
        AuditService::log('ON_KAYIT_FORM', 'on_kayit', 'on_kayit', $id, null, ['link_id' => (int) $link['id'], 'status' => 'taslak']);
        $this->notifyStaff($db, $id, trim($data['first_name'] . ' ' . $data['last_name']), (int) ($link['created_by'] ?? 0));
        $this->finish($done);
    }

    // ================================================================
    // YARDIMCILAR
    // ================================================================

    private function headers(): void
    {
        header('Cache-Control: no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
    }

    private function link(\PDO $db, string $token): ?array
    {
        return OnKayit::ready($db) ? OnKayit::findLink($db, $token) : null;
    }

    private function wantsJson(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    private function finish(string $url): never
    {
        if ($this->wantsJson()) {
            $this->json(['success' => true, 'redirect' => $url]);
        }
        header('Location: ' . $url, true, 303);
        exit;
    }

    private function closed(string $state): never
    {
        if ($this->wantsJson()) {
            $this->jsonError(self::STATE_TEXT[$state] ?? self::STATE_TEXT['yok'], 410, ['state' => $state]);
        }
        $this->state($state);
    }

    /** Hata yanıtı: AJAX'ta alan hataları, betiksiz gönderimde form aynı bilgilerle yeniden çizilir. Link açık kalır. */
    private function reply(\PDO $db, string $token, array $errors, ?array $link = null, int $status = 422): never
    {
        if ($this->wantsJson()) {
            $this->json(['success' => false, 'errors' => $errors, 'error' => (string) reset($errors)], $status);
        }
        $link ??= $this->link($db, $token);
        $state  = OnKayit::linkState($link, null, true);
        if ($state !== 'ok') {
            $this->state($state);
        }
        http_response_code($status);
        $this->form($db, $token, $link, OnKayit::collect($_POST, true) + [
            'kvkk_onay'   => OnKayit::accepted($_POST['kvkk_onay'] ?? null) ? '1' : '',
            'saglik_onay' => OnKayit::accepted($_POST['saglik_onay'] ?? null) ? '1' : '',
        ], $errors);
        exit;
    }

    private function form(\PDO $db, string $token, array $link, array $old = [], array $errors = []): void
    {
        $inst   = SystemSettings::institution();
        $origin = OnKayit::siteOrigin();
        try {
            $schools = SchoolList::names($db);
        } catch (\Throwable $e) {
            $schools = [];
        }
        $this->view('on_kayit/form', [
            'base'             => APP_BASE,
            'token'            => $token,
            'formAction'       => APP_BASE . '/on-kayit/' . $token,
            'institution'      => $inst,
            'studentDefs'      => StudentDefinitions::grouped($db, true),
            'okulListesi'      => $schools,
            'parentNamesReady' => StudentContract::ready($db),
            'expiresText'      => OnKayit::expiresText((string) $link['expires_at']),
            'ogUrl'            => $origin . '/on-kayit/' . $token,
            'ogImage'          => $origin . self::OG_IMAGE,
            'ogTitle'          => 'Ön Kayıt Formu | ' . $inst['name'],
            'ogDescription'    => 'Ön kayıt bilgilerinizi birkaç dakikada doldurun; sizi arayalım.',
            'old'              => $old,
            'errors'           => $errors,
        ], false);
    }

    /** Form yerine durum sayfası (süresi doldu / kullanıldı / iptal / yok / teşekkür). */
    private function state(string $state, string $firstName = ''): never
    {
        http_response_code(match ($state) {
            'tesekkur' => 200,
            'yok'      => 404,
            default    => 410,
        });
        $this->view('on_kayit/state', [
            'base'        => APP_BASE,
            'state'       => $state,
            'institution' => SystemSettings::institution(),
            'firstName'   => $firstName,
            'ogImage'     => OnKayit::siteOrigin() . self::OG_IMAGE,
        ], false);
        exit;
    }

    /** Linki gönderen + Süper Admin ve yöneticiler: «Yeni ön kayıt formu» bildirimi (+ Web Push). */
    private function notifyStaff(\PDO $db, int $id, string $name, int $ownerId): void
    {
        try {
            $st = $db->prepare("
                SELECT u.id FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE u.status = 'active' AND (u.id = ? OR " . Roles::familySql($db, ['admin', 'yonetici']) . ")");
            $st->execute([$ownerId]);
            $users = array_values(array_unique(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN))));
            $title = mb_substr('Yeni ön kayıt formu: ' . $name, 0, 190);
            $body  = 'Paylaşılan linkle dolduruldu. Bilgileri kontrol edip ön kayda alın.';
            $url   = '/panel/on-kayit?ac=' . $id;
            $ins   = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, 'registration', ?, ?, ?)");
            foreach ($users as $uid) {
                $ins->execute([$uid, $title, $body, $url]);
            }
            WebPush::queue($users, $title, $body, $url);
        } catch (\Throwable $e) {
            error_log('[OnKayitForm::notifyStaff] ' . $e->getMessage());
        }
    }
}
