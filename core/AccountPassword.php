<?php
/**
 * AccountPassword — öğrenci / veli hesap şifresi güvenliği (v63).
 *
 * Eski kod yeni öğrenci ve veli hesaplarına tahmin edilebilir bir şifre veriyordu: telefon
 * numarasının son 4 hanesi (telefon yoksa «1234»). Veli kullanıcı adı telefon olduğu için yalnız
 * telefonu bilen herkes veli paneline girebiliyordu.
 *
 *  - Yeni hesap: kimsenin bilmediği rastgele şifre (`unknownHash()`) + ilk girişte değişim zorunlu.
 *    Giriş bilgisi yetkili personelce «Şifre paylaş» (öğrenci kartı / Kullanıcılar) ile verilir.
 *  - Eski hesap: girişte eski varsayılan şifre (`legacyDefaults()`) doğru olsa bile kabul edilmez
 *    (`blocksLogin()`); kullanıcı kurumdan yeni giriş bilgisi ister. Veri değiştirilmez.
 *
 * Saf yardımcılar (DB yok) — `scripts/test_all.php` 51. bölüm denetler.
 */
final class AccountPassword
{
    /** Eski kodun telefonsuz hesaba verdiği şifre. */
    public const LEGACY_FALLBACK = '1234';

    /** Kimsenin bilmediği rastgele bir şifrenin özeti (yeni öğrenci/veli hesabı). */
    public static function unknownHash(): string
    {
        return password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    }

    /**
     * Eski kodun bu telefona verdiği varsayılan şifreler: telefonun son 4 rakamı + «1234».
     * Telefonun yazılışı (0532…, 532…, +90 …) son 4 rakamı değiştirmez.
     * @return list<string>
     */
    public static function legacyDefaults(?string $phone): array
    {
        $out = [self::LEGACY_FALLBACK];
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) >= 4) {
            $out[] = substr($digits, -4);
        }
        return array_values(array_unique($out));
    }

    /** Girilen şifre eski varsayılanlardan biri mi? (sabit zamanlı karşılaştırma) */
    public static function isLegacyDefault(string $password, ?string $phone): bool
    {
        $hit = false;
        foreach (self::legacyDefaults($phone) as $candidate) {
            if (hash_equals($candidate, $password)) {
                $hit = true;
            }
        }
        return $hit;
    }

    /**
     * Doğru şifreyle gelen girişin yine de reddedilmesi gerekir mi?
     * Evet: şifre eski varsayılanlardan biri ve hesapta süresi işleyen bir «Şifre paylaş» geçici
     * şifresi yok. (Paylaşılan geçici şifre 4 rakamdır; tesadüfen telefonun son 4 hanesine denk
     * gelmesin diye paylaşım tarafı da `isLegacyDefault()` ile yeniden üretir.)
     *
     * @param array $user users satırı: phone, must_change_password, temp_password_expires_at
     * @param bool  $hasExpiryCol users.temp_password_expires_at kolonu var mı (teacher_bulk kartı)
     */
    public static function blocksLogin(array $user, string $password, bool $hasExpiryCol, ?int $now = null): bool
    {
        if (!self::isLegacyDefault($password, isset($user['phone']) ? (string) $user['phone'] : null)) {
            return false;
        }
        if (!empty($user['must_change_password'])) {
            if (!$hasExpiryCol) {
                return false; // süre kolonu yok: paylaşılmış geçici şifre ayırt edilemez
            }
            $exp = $user['temp_password_expires_at'] ?? null;
            if ($exp !== null && $exp !== '' && strtotime((string) $exp) > ($now ?? time())) {
                return false; // süresi işleyen paylaşılmış geçici şifre
            }
        }
        return true;
    }

    /** Bir telefon için eski varsayılanlara denk gelmeyen 4 rakamlı geçici şifre. */
    public static function tempPasswordFor(?string $phone, callable $generate): string
    {
        for ($i = 0; $i < 20; $i++) {
            $password = (string) $generate();
            if (!self::isLegacyDefault($password, $phone)) {
                return $password;
            }
        }
        return (string) $generate();
    }
}
