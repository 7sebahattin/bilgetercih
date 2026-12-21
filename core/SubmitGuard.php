<?php
/**
 * SubmitGuard — çift gönderim (double-submit) koruması (v65).
 *
 * Her form CSRF::field() ile birlikte tek kullanımlık `_submit_id` alır (form çiziminde üretilir).
 * Kayıt oluşturan uçlar CSRF denetiminden sonra SubmitGuard::once() çağırır: aynı jeton ikinci kez
 * gelirse (çift tıklama, yenilemede yeniden gönderim, paralel istek) işlem YAPILMAZ.
 *
 * Jetonlar oturumda tutulur. PHP oturum dosyası istek boyunca kilitli olduğundan aynı oturumun
 * paralel istekleri sıraya girer; ikinci istek birincinin yazdığı jetonu görür.
 * Jetonsuz istek (eski açık sayfa, betikle doldurulan JSON uçları) engellenmez.
 */
final class SubmitGuard
{
    public const FIELD    = '_submit_id';
    public const HEADER   = 'HTTP_X_SUBMIT_ID';
    private const KEY     = '_bt_submit_ids';
    private const TTL     = 7200;   // 2 saat
    private const MAX_IDS = 300;

    /** Form çiziminde yeni jeton. */
    public static function newId(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . self::newId() . '">';
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{16,64}$/', $id) === 1;
    }

    /** İstekteki jeton (form alanı ya da X-Submit-Id başlığı); yoksa/bozuksa null. */
    public static function requestId(): ?string
    {
        $id = $_POST[self::FIELD] ?? ($_SERVER[self::HEADER] ?? null);
        return self::validId($id) ? $id : null;
    }

    /**
     * Saf çekirdek (test edilir): jeton $seen içinde ve süresi dolmamışsa true (= tekrar).
     * Değilse jetonu ekler; eski ve fazla kayıtları atar.
     * @param array<string,int> $seen
     */
    public static function claim(array &$seen, string $id, int $now): bool
    {
        foreach ($seen as $k => $t) {
            if ($now - (int) $t > self::TTL) {
                unset($seen[$k]);
            }
        }
        if (isset($seen[$id])) {
            return true;
        }
        $seen[$id] = $now;
        if (count($seen) > self::MAX_IDS) {
            asort($seen);
            $seen = array_slice($seen, -self::MAX_IDS, null, true);
        }
        return false;
    }

    /** Jeton tekrar mı? (oturuma yazar). Jetonsuz istek için false. */
    public static function isDuplicate(): bool
    {
        $id = self::requestId();
        if ($id === null) {
            return false;
        }
        $seen = is_array($_SESSION[self::KEY] ?? null) ? $_SESSION[self::KEY] : [];
        $dup  = self::claim($seen, $id, time());
        $_SESSION[self::KEY] = $seen;
        return $dup;
    }

    /**
     * Kayıt oluşturan uçta CSRF'ten sonra çağrılır. Tekrar ise işlemi durdurur:
     * AJAX → 409 JSON, normal istek → bilgi mesajı + geldiği sayfaya dönüş.
     */
    public static function once(string $fallback = '/panel'): void
    {
        if (!self::isDuplicate()) {
            return;
        }
        $msg = 'Bu form zaten gönderildi; işlem ikinci kez yapılmadı.';
        if (class_exists('AuditService')) {
            AuditService::log('DOUBLE_SUBMIT_BLOCKED', 'system', null, null, null, [
                'path' => (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH),
            ]);
        }
        $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        if ($isAjax) {
            http_response_code(409);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $_SESSION['flash'] = ['type' => 'warning', 'message' => $msg];
        header('Location: ' . self::backUrl($fallback), true, 303);
        exit;
    }

    /** Aynı siteden gelinen sayfa (Referer), yoksa $fallback. Dış adrese yönlendirmez. */
    public static function backUrl(string $fallback): string
    {
        $base = defined('APP_BASE') ? APP_BASE : '';
        $ref  = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($ref !== '' && $host !== '') {
            $p = parse_url($ref);
            if (is_array($p) && ($p['host'] ?? '') === preg_replace('/:\d+$/', '', $host) && isset($p['path'])
                && str_starts_with($p['path'], '/')) {
                return $p['path'] . (isset($p['query']) ? '?' . $p['query'] : '');
            }
        }
        return str_starts_with($fallback, '/') ? $base . $fallback : $base . '/panel';
    }
}
