<?php
/**
 * Mailer — Sistem Ayarları'ndaki SMTP hesabıyla düz metin e-posta gönderir (v32)
 *
 * Kütüphanesiz, küçük bir SMTP istemcisi: STARTTLS (587) / SSL (465) / şifresiz, AUTH LOGIN.
 * Şifre hiçbir log'a, denetim kaydına ya da hata mesajına yazılmaz; sunucu yanıtlarındaki
 * satırlar dışarı verilmeden önce kısaltılır.
 *
 * Bildirimler (yeni geri bildirim / bursluluk başvurusu) yanıt kullanıcıya gittikten sonra
 * gönderilir (`notifyLater`), sayfa yavaşlamaz.
 */
require_once __DIR__ . '/SystemSettings.php';

final class Mailer
{
    private const TIMEOUT = 15;

    /** @var array<int, array{0:string,1:string}> */
    private static array $queue = [];
    private static bool $shutdownRegistered = false;

    public static function config(): array
    {
        $user = SystemSettings::get('smtp_user', '');
        $from = SystemSettings::get('smtp_from_email', '');
        if ($from === '' && filter_var($user, FILTER_VALIDATE_EMAIL)) {
            $from = $user;
        }
        return [
            'host'      => SystemSettings::get('smtp_host', ''),
            'port'      => SystemSettings::int('smtp_port', 587),
            'secure'    => SystemSettings::get('smtp_secure', 'tls'),
            'user'      => $user,
            'pass'      => SystemSettings::get('smtp_pass', ''),
            'from'      => $from,
            'from_name' => SystemSettings::get('smtp_from_name', '') ?: SystemSettings::get('institution_name'),
        ];
    }

    /** Gönderim için en az sunucu ve gönderen adresi gerekir. */
    public static function configured(): bool
    {
        $c = self::config();
        return $c['host'] !== '' && filter_var($c['from'], FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Ekranda gösterilecek eksik listesi. */
    public static function missing(): array
    {
        $c = self::config();
        $m = [];
        if ($c['host'] === '') $m[] = 'SMTP sunucu';
        if (!filter_var($c['from'], FILTER_VALIDATE_EMAIL)) $m[] = 'gönderen adresi (ya da e-posta biçiminde SMTP kullanıcısı)';
        if ($c['user'] !== '' && $c['pass'] === '') $m[] = 'SMTP şifresi';
        return $m;
    }

    /** Başlık enjeksiyonuna karşı tek satır. */
    public static function oneLine(string $s): string
    {
        return trim(preg_replace('/[\r\n\0]+/', ' ', $s) ?? '');
    }

    public static function encodeHeader(string $s): string
    {
        $s = self::oneLine($s);
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    /** RFC 5322 düz metin mesajı (gövde base64). */
    public static function buildMessage(string $from, string $fromName, string $to, string $subject, string $body): string
    {
        $host = substr(strrchr($from, '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . ($fromName !== '' ? self::encodeHeader($fromName) . ' ' : '') . '<' . self::oneLine($from) . '>',
            'To: <' . self::oneLine($to) . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: BilgeTercih-Panel',
        ];
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = str_replace("\n", "\r\n", $body);
        return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
    }

    /**
     * E-posta gönderir. Dönen: ['ok'=>bool, 'error'=>string]. Hata metninde şifre bulunmaz.
     */
    public static function send(string $to, string $subject, string $body): array
    {
        $to = self::oneLine($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Alıcı e-posta adresi geçersiz.'];
        }
        if (!self::configured()) {
            return ['ok' => false, 'error' => 'E-posta ayarları eksik: ' . implode(', ', self::missing()) . '.'];
        }
        $c = self::config();
        $fp = null;
        try {
            $ctx = stream_context_create(['ssl' => [
                'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $c['host'],
            ]]);
            $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
            $errno = 0;
            $errstr = '';
            $fp = @stream_socket_client($remote, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $ctx);
            if (!$fp) {
                return ['ok' => false, 'error' => 'SMTP sunucusuna bağlanılamadı (' . $c['host'] . ':' . $c['port'] . '). ' . self::clip($errstr)];
            }
            stream_set_timeout($fp, self::TIMEOUT);
            self::expect($fp, [220], 'Sunucu karşılaması');
            $ehloName = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            $ehlo = self::cmd($fp, 'EHLO ' . $ehloName, [250], 'EHLO');

            if ($c['secure'] === 'tls') {
                if (stripos($ehlo, 'STARTTLS') === false) {
                    throw new \RuntimeException('Sunucu STARTTLS desteklemiyor; «SSL» ya da port 465 deneyin.');
                }
                self::cmd($fp, 'STARTTLS', [220], 'STARTTLS');
                $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                if (!@stream_socket_enable_crypto($fp, true, $method)) {
                    throw new \RuntimeException('TLS bağlantısı kurulamadı (sertifika ya da sunucu adı uyuşmuyor olabilir).');
                }
                self::cmd($fp, 'EHLO ' . $ehloName, [250], 'EHLO');
            }

            if ($c['user'] !== '') {
                self::cmd($fp, 'AUTH LOGIN', [334], 'AUTH');
                self::cmd($fp, base64_encode($c['user']), [334], 'Kullanıcı adı');
                self::cmd($fp, base64_encode($c['pass']), [235], 'Şifre', true);
            }

            self::cmd($fp, 'MAIL FROM:<' . self::oneLine($c['from']) . '>', [250], 'Gönderen');
            self::cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251], 'Alıcı');
            self::cmd($fp, 'DATA', [354], 'DATA');
            $msg = self::buildMessage($c['from'], $c['from_name'], $to, $subject, $body);
            // Satır başı nokta kaçışı (dot-stuffing)
            $msg = preg_replace('/^\./m', '..', $msg) ?? $msg;
            self::cmd($fp, $msg . "\r\n.", [250], 'İleti');
            @fwrite($fp, "QUIT\r\n");
            return ['ok' => true, 'error' => ''];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } finally {
            if (is_resource($fp)) {
                @fclose($fp);
            }
        }
    }

    /** Bildirim e-postası (Bildirim E-postası adresine), yanıt gittikten sonra. */
    public static function notifyLater(string $setting, string $subject, string $body): void
    {
        if (!SystemSettings::bool($setting)) return;
        $to = SystemSettings::get('contact_email', '');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !self::configured()) return;
        self::$queue[] = [$subject, $body];
        if (self::$shutdownRegistered) return;
        self::$shutdownRegistered = true;
        register_shutdown_function(static function () use ($to): void {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            foreach (self::$queue as [$s, $b]) {
                $r = self::send($to, $s, $b);
                if (!$r['ok']) {
                    error_log('[mailer] bildirim gönderilemedi: ' . $r['error']);
                }
            }
            self::$queue = [];
        });
    }

    // ----------------------------------------------------------------

    /** @param resource $fp */
    private static function cmd($fp, string $line, array $ok, string $step, bool $secret = false): string
    {
        if (@fwrite($fp, $line . "\r\n") === false) {
            throw new \RuntimeException("SMTP bağlantısı koptu ({$step}).");
        }
        return self::expect($fp, $ok, $step, $secret);
    }

    /** @param resource $fp */
    private static function expect($fp, array $ok, string $step, bool $secret = false): string
    {
        $resp = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;
        }
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, $ok, true)) {
            if ($resp === '') {
                throw new \RuntimeException("SMTP sunucusu yanıt vermedi ({$step}).");
            }
            if ($step === 'Şifre' || $code === 535) {
                throw new \RuntimeException('SMTP kullanıcı adı ya da şifresi kabul edilmedi.');
            }
            throw new \RuntimeException("SMTP hatası ({$step}): " . self::clip($resp));
        }
        return $resp;
    }

    private static function clip(string $s): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
        return mb_substr($s, 0, 200);
    }
}
