<?php
/**
 * TermRollover — Dönem Geçiş (Yıl Sonu Devir) saf mantığı.
 *
 * DB'ye bağlı olmayan yardımcılar (sınıf seviyesi, şube adı, mezuniyet kararı) burada tutulur;
 * böylece DB gerektirmeyen test paketinde doğrulanabilir. DB işlemleri TermRolloverController'dadır.
 */
final class TermRollover
{
    /** Mezun grubu için kullanılan school_grade değeri (öğrenci formu / kayıt formu ile aynı). */
    public const GRADUATE = 'Mezun';

    /** Son lise sınıfı: bu sınıftan sonra öğrenci "Mezun" olur. */
    public const LAST_GRADE = 12;

    /**
     * Öğrencinin bir sonraki sınıf seviyesi.
     *   "9" → "10", "11. Sınıf" → "12. Sınıf", "12" / "12. Sınıf" → "Mezun", "Mezun" → "Mezun".
     * Tanınmayan değerler aynen döner.
     */
    public static function nextGrade(?string $grade): ?string
    {
        $g = trim((string) $grade);
        if ($g === '') {
            return $grade === null ? null : '';
        }
        if (mb_strtolower($g) === 'mezun') {
            return self::GRADUATE;
        }
        if (preg_match('/^(\d{1,2})(\D*)$/u', $g, $m)) {
            $n = (int) $m[1];
            if ($n >= self::LAST_GRADE) {
                return self::GRADUATE;
            }
            if ($n >= 1) {
                return ($n + 1) . $m[2];
            }
        }
        return $g;
    }

    /** Öğrenci 12. sınıf (veya bunun biçimlerinden biri) mi? → devirde mezun olur. */
    public static function isFinalGrade(?string $grade): bool
    {
        $g = trim((string) $grade);
        return $g !== '' && preg_match('/^(\d{1,2})\D*$/u', $g, $m) === 1 && (int) $m[1] >= self::LAST_GRADE;
    }

    public static function isGraduate(?string $grade): bool
    {
        return mb_strtolower(trim((string) $grade)) === 'mezun';
    }

    /**
     * Şube adının yeni dönemdeki karşılığı.
     *   $bump = true  → baştaki sınıf seviyesi +1 ("9-A" → "10-A"); 12'den sonrası null (şube kopyalanmaz).
     *   $bump = false → ad aynen kalır.
     * Baştaki sayı yoksa ad değişmez.
     */
    public static function targetClassName(string $name, bool $bump): ?string
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        if (!$bump) {
            return $name;
        }
        if (preg_match('/^(\d{1,2})(?!\d)(.*)$/su', $name, $m)) {
            $n = (int) $m[1];
            if ($n >= self::LAST_GRADE) {
                return null; // 12. sınıf şubesi yeni dönemde açılmaz (öğrenciler mezun olur)
            }
            if ($n >= 1) {
                return ($n + 1) . $m[2];
            }
        }
        return $name;
    }

    /**
     * Bir öğrenci için devir kararı.
     *
     * @param string $finalPolicy 'mezun' (12. sınıf → Mezun grubu olarak yeni döneme taşı)
     *                            | 'pasif' (12. sınıf → mezun işaretle, pasife al, taşıma)
     * @return array{carry:bool, new_grade:?string, graduate:bool, deactivate:bool}
     */
    public static function decide(?string $grade, bool $bumpGrade, string $finalPolicy): array
    {
        $final = self::isFinalGrade($grade);
        if ($final && $finalPolicy === 'pasif') {
            return ['carry' => false, 'new_grade' => self::GRADUATE, 'graduate' => true, 'deactivate' => true];
        }
        $new = $bumpGrade ? self::nextGrade($grade) : $grade;
        return [
            'carry'      => true,
            'new_grade'  => $new,
            'graduate'   => $final || self::isGraduate($new),
            'deactivate' => false,
        ];
    }
}
