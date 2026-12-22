<?php
/**
 * BackupController — günlük ana veritabanı yedeği indirme penceresi (v67)
 * ─────────────────────────────────────────────────────────────
 * 17:00'dan sonra masaüstünden giren ilk Süper Admin / yönetici / muhasebe / kurucu
 * (ve bu tabanlı özel roller) panelde «Bugünkü yedeği indir» penceresini görür.
 * Biri indirip doğrulayınca o gün başkasına çıkmaz.
 *
 *   POST /panel/yedek/pencere/hazirla      → bugünkü şifreli ana yedek (yoksa şimdi alınır) bilgisi
 *   POST /panel/yedek/pencere/{id}/dosya   → dosyanın kendisi (tarayıcı klasöre ya da İndirilenler'e yazar)
 *   POST /panel/yedek/pencere/{id}/tamam   → istemci SHA-256 özetini doğrular, «indirildi» kaydı
 *   POST /panel/yedek/pencere/ertele       → 30 dakika ertele (günde en çok 2)
 *   POST /panel/yedek/oto                  → cron çalışmadıysa yedek yol (arka planda oto yedek)
 *
 * Yedek şifresi hiçbir yanıta, log'a, denetim kaydına ya da oturuma yazılmaz.
 */

declare(strict_types=1);

class BackupController extends PanelController
{
    private function guard(): PDO
    {
        Auth::requireRole(DbBackup::WINDOW_ROLES);
        if (!DbBackup::windowRole()) {
            Auth::denyAccess();
        }
        $db = Database::getInstance()->getConnection();
        if (!DbBackup::ready($db)) {
            $this->json(['success' => false, 'error' => 'Yedekleme kurulumu yapılmamış (Migrasyon › Otomatik Veritabanı Yedeği).'], 409);
        }
        return $db;
    }

    /** Pencereye verilecek dosya bilgisi (şifre yok). */
    private static function fileInfo(array $r): array
    {
        $ts = strtotime((string) $r['created_at']) ?: DbBackup::now();
        return [
            'id'      => (int) $r['id'],
            'name'    => (string) $r['file_name'],
            'bytes'   => (int) $r['bytes'],
            'size'    => self::sizeText((int) $r['bytes']),
            'sha256'  => (string) $r['sha256'],
            'created' => date('d.m.Y H:i', $ts),
            'month'   => date('Y-m', $ts),
            'kind'    => (string) $r['kind'],
            'tables'  => (int) $r['tables_count'],
            'rows'    => (int) $r['rows_count'],
        ];
    }

    private static function sizeText(int $b): string
    {
        if ($b >= 1048576) {
            return number_format($b / 1048576, 1, ',', '.') . ' MB';
        }
        return number_format(max(1, (int) round($b / 1024)), 0, ',', '.') . ' KB';
    }

    public function prepare(array $params = []): void
    {
        CSRF::verifyOrFail();
        $db = $this->guard();
        if (!DbBackup::hasPassword($db) || !DbBackup::aesSupported()) {
            $this->json(['success' => false, 'error' => 'Yedek şifresi belirlenmemiş. Süper Admin › Yedek ekranından şifre belirleyin.'], 409);
        }
        $row = DbBackup::todayMain($db);
        $fresh = false;
        if ($row === null) {
            // Bugünkü oto yedek yok (cron çalışmadı ya da hata verdi): şimdi alınır
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            ignore_user_abort(true);
            $r = DbBackup::create($db, 'main', 'pencere', (int) Auth::id());
            if (!$r['ok'] && !empty($r['busy'])) {
                // Aynı anda başka biri (ya da cron) yedek alıyor: pencere birkaç saniye sonra yeniden sorar
                $this->json(['success' => false, 'busy' => true, 'error' => 'Yedek hazırlanıyor…'], 202);
            }
            if (!$r['ok']) {
                $this->json(['success' => false, 'error' => 'Yedek alınamadı: ' . (string) $r['error']], 500);
            }
            $row = DbBackup::find($db, (int) $r['id']);
            $fresh = true;
            if ($row === null || (int) $row['encrypted'] !== 1) {
                $this->json(['success' => false, 'error' => 'Yedek alındı ama şifrelenemedi; Süper Admin › Yedek ekranına bakın.'], 500);
            }
        }
        $this->json(['success' => true, 'fresh' => $fresh, 'file' => self::fileInfo($row)]);
    }

    public function file(array $params = []): void
    {
        CSRF::verifyOrFail();
        $db = $this->guard();
        $row = DbBackup::find($db, (int) ($params['id'] ?? 0));
        // Pencereden yalnız şifreli ana yedek verilir (diğer yedekler Süper Admin ekranında)
        if ($row === null || $row['target'] !== 'main' || (int) $row['encrypted'] !== 1) {
            $this->json(['success' => false, 'error' => 'Yedek dosyası bulunamadı.'], 404);
        }
        $path = DbBackup::filePath((string) $row['file_name']);
        if ($path === null) {
            $this->json(['success' => false, 'error' => 'Yedek dosyası sunucuda yok.'], 404);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        DbBackup::stream($path, (string) $row['file_name']);
        exit;
    }

    public function done(array $params = []): void
    {
        CSRF::verifyOrFail();
        $db = $this->guard();
        $row = DbBackup::find($db, (int) ($params['id'] ?? 0));
        if ($row === null || $row['target'] !== 'main') {
            $this->json(['success' => false, 'error' => 'Yedek kaydı bulunamadı.'], 404);
        }
        $sha = strtolower(trim((string) ($_POST['sha256'] ?? '')));
        $method = ($_POST['method'] ?? '') === 'klasor' ? 'klasor' : 'indir';
        if (!preg_match('/^[a-f0-9]{64}$/', $sha) || !hash_equals((string) $row['sha256'], $sha)) {
            AuditService::log('DB_BACKUP_VERIFY_FAIL', 'yedek', 'main', (int) $row['id'], null, ['dosya' => (string) $row['file_name']]);
            $this->json(['success' => false, 'error' => 'İnen dosya sunucudakiyle aynı değil (yarım inmiş olabilir). Lütfen tekrar deneyin.'], 422);
        }
        $uid = (int) Auth::id();
        DbBackup::addEvent($db, $uid, 'indirme', (int) $row['id'], $method);
        AuditService::log('DB_BACKUP_DOWNLOAD', 'yedek', 'main', (int) $row['id'], null, [
            'target'    => 'main',
            'filename'  => (string) $row['file_name'],
            'bytes'     => (int) $row['bytes'],
            'encrypted' => true,
            'via'       => 'pencere',
            'yol'       => $method === 'klasor' ? 'SABİT KLASÖR' : 'İNDİRİLENLER',
            'dogrulandi'=> true,
        ]);
        $_SESSION['bt_dbb_done'] = DbBackup::today();
        $this->json(['success' => true]);
    }

    public function postpone(array $params = []): void
    {
        CSRF::verifyOrFail();
        $db = $this->guard();
        $uid = (int) Auth::id();
        $used = DbBackup::postponeCount($db, $uid);
        if ($used >= DbBackup::MAX_POSTPONE) {
            $this->json(['success' => false, 'error' => 'Bugünkü erteleme hakkınız bitti; yedeği şimdi indirin.'], 409);
        }
        $until = DbBackup::now() + DbBackup::POSTPONE_MIN * 60;
        DbBackup::addEvent($db, $uid, 'ertele', null, null, date('Y-m-d H:i:s', $until));
        AuditService::log('DB_BACKUP_POSTPONE', 'yedek', 'main', null, null, [
            'dakika' => DbBackup::POSTPONE_MIN,
            'kalan_hak' => DbBackup::MAX_POSTPONE - $used - 1,
        ]);
        $this->json([
            'success' => true,
            'until'   => date('H:i', $until),
            'left'    => DbBackup::MAX_POSTPONE - $used - 1,
        ]);
    }

    public function fallback(array $params = []): void
    {
        CSRF::verifyOrFail();
        $db = $this->guard();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        ignore_user_abort(true);
        @set_time_limit(600);
        try {
            if (!DbBackup::anyDue($db)) {
                $this->json(['success' => true, 'state' => 'gerek yok']);
            }
            $res = DbBackup::runAuto($db, 'yedek');
        } catch (\Throwable $e) {
            error_log('[DbBackup] yedek yol: ' . $e->getMessage());
            $this->json(['success' => false, 'state' => 'hata'], 500);
        }
        $this->json(['success' => true, 'state' => $res]);
    }
}
