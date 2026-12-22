<?php
/**
 * GradeFees — Okul Sınıfı listesi, sınıf başına ücretler ve ücret kırılımı (v116, kullanıcı kararı).
 *
 * Tanımlar & Ayarlar → Öğrenci Tanımları → «Okul Sınıfı ve Ücretler»:
 *   - Okul Sınıfı seçenekleri `student_definitions` (category = okul_sinifi) üzerinden yönetilir.
 *   - Her sınıfa Yaz Kursu, Kış Kursu ve Yayın Ücreti tanımlanır (tam lira).
 *
 * Finans → Ücret penceresi bu değerlerle dolu açılır. Kurallar:
 *   - Toplam (contracts.agreed_amount) = Yaz + Kış + Yayın.
 *   - Yaz (contracts.yaz_bedeli) ve Yayın (contracts.kaynak_bedeli = sözleşmedeki «Kaynak Bedeli») sabittir.
 *   - Kış Kursu SAKLANMAZ: her zaman Toplam − Yaz − Yayın (toplam değişince kendiliğinden dengelenir).
 *
 * Hazır sınıflar (StudentExcel::GRADES) yeniden adlandırılamaz ve silinemez (devir, bursluluk ve Excel
 * eşleşmesi bu adlara bağlı); yalnız pasifleştirilir. Mevcut öğrenci kayıtları değiştirilmez.
 *
 * Migrasyon kartı `grade_fees` (veri silmez, tekrar çalıştırılabilir); çalışana kadar eski davranış.
 */
require_once __DIR__ . '/SchemaCache.php';
require_once __DIR__ . '/StudentExcel.php';
require_once __DIR__ . '/StudentDefinitions.php';

final class GradeFees
{
    public const CATEGORY = 'okul_sinifi';

    /** student_definitions'a eklenen kolonlar. */
    public const DEFINITION_COLUMNS = [
        'ucret_yaz'   => 'INT NULL DEFAULT NULL',
        'ucret_kis'   => 'INT NULL DEFAULT NULL',
        'ucret_yayin' => 'INT NULL DEFAULT NULL',
    ];

    /** contracts'a eklenen kolonlar (kaynak_bedeli v69'dan; yoksa burada da eklenir). */
    public const CONTRACT_COLUMNS = [
        'yaz_bedeli'    => 'DECIMAL(12,2) NULL DEFAULT NULL',
        'kaynak_bedeli' => 'DECIMAL(12,2) NULL DEFAULT NULL',
    ];

    /** Tanım tutarlarının üst sınırı. */
    public const MAX_AMOUNT = 100000000;

    /** @return list<string> eksik «tablo.kolon» */
    public static function missing(\PDO $db): array
    {
        $out = [];
        foreach (['student_definitions' => self::DEFINITION_COLUMNS, 'contracts' => self::CONTRACT_COLUMNS] as $table => $cols) {
            foreach (array_keys($cols) as $col) {
                if (!SchemaCache::columnExists($db, $table, $col)) {
                    $out[] = $table . '.' . $col;
                }
            }
        }
        return $out;
    }

    public static function ready(\PDO $db): bool
    {
        try {
            return self::missing($db) === [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Migrasyon kartı: kolonları ekler, sınıf listesi boşsa hazır sınıfları yazar. */
    public static function apply(\PDO $db): string
    {
        StudentDefinitions::apply($db);
        $added = [];
        foreach (['student_definitions' => self::DEFINITION_COLUMNS, 'contracts' => self::CONTRACT_COLUMNS] as $table => $cols) {
            foreach ($cols as $col => $ddl) {
                if (SchemaCache::tableExists($db, $table) && !SchemaCache::columnExists($db, $table, $col)) {
                    $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$ddl}");
                    $added[] = $table . '.' . $col;
                }
            }
        }
        SchemaCache::forget();
        $seeded = self::seed($db);
        $notes = [];
        if ($added) {
            $notes[] = 'Kolonlar eklendi: ' . implode(', ', $added);
        }
        if ($seeded > 0) {
            $notes[] = $seeded . ' okul sınıfı tanımlandı';
        }
        return $notes ? implode('; ', $notes) . '.' : 'Ücret tanımları zaten hazır.';
    }

    /** Liste boşsa hazır sınıfları yazar; doluysa dokunmaz. */
    public static function seed(\PDO $db): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM student_definitions WHERE category = ?");
        $st->execute([self::CATEGORY]);
        if ((int) $st->fetchColumn() > 0) {
            return 0;
        }
        $ins = $db->prepare("INSERT INTO student_definitions (category, name, sort_order, is_active) VALUES (?, ?, ?, 1)");
        foreach (StudentExcel::GRADES as $i => $g) {
            $ins->execute([self::CATEGORY, $g, ($i + 1) * 10]);
        }
        return count(StudentExcel::GRADES);
    }

    /** Tanımlı sınıflar (ücretleriyle), sıralı. */
    public static function rows(\PDO $db): array
    {
        $st = $db->prepare("
            SELECT id, name, is_active, sort_order, ucret_yaz, ucret_kis, ucret_yayin
            FROM student_definitions WHERE category = ? ORDER BY sort_order, id
        ");
        $st->execute([self::CATEGORY]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Seçim listeleri için: ['active' => [...], 'all' => [...]]; hazır değilse null. */
    public static function lists(\PDO $db): ?array
    {
        if (!self::ready($db)) {
            return null;
        }
        $active = $all = [];
        foreach (self::rows($db) as $r) {
            $all[] = (string) $r['name'];
            if ((int) $r['is_active'] === 1) {
                $active[] = (string) $r['name'];
            }
        }
        return $all ? ['active' => $active, 'all' => $all] : null;
    }

    /** Öğrencinin okul sınıfına tanımlı ücretler; yoksa boş değerler. */
    public static function forGrade(\PDO $db, ?string $grade): array
    {
        $out = ['grade' => '', 'yaz' => null, 'kis' => null, 'yayin' => null];
        $g = StudentExcel::schoolGrade((string) $grade);
        if ($g === '' || !self::ready($db)) {
            return $out;
        }
        foreach (self::rows($db) as $r) {
            if (StudentExcel::fold((string) $r['name']) === StudentExcel::fold($g)) {
                $int = static fn($v) => $v === null ? null : (int) $v;
                return ['grade' => (string) $r['name'], 'yaz' => $int($r['ucret_yaz']),
                        'kis' => $int($r['ucret_kis']), 'yayin' => $int($r['ucret_yayin'])];
            }
        }
        return $out;
    }

    /**
     * Toplam + sabit kalemler → Kış Kursu.
     * @return array{total:int, yaz:?int, yayin:?int, kis:int, problem:string}
     */
    public static function split(int $total, ?int $yaz, ?int $yayin): array
    {
        $kis = $total - (int) $yaz - (int) $yayin;
        $problem = '';
        if (($yaz !== null && $yaz < 0) || ($yayin !== null && $yayin < 0)) {
            $problem = 'Tutarlar eksi olamaz.';
        } elseif ($kis < 0) {
            $problem = 'Yaz Kursu + Yayın Ücreti toplam ücretten büyük olamaz.';
        }
        return ['total' => $total, 'yaz' => $yaz, 'yayin' => $yayin, 'kis' => max(0, $kis), 'problem' => $problem];
    }

    public static function isBuiltin(string $name): bool
    {
        return in_array($name, StudentExcel::GRADES, true);
    }

    /** Yeni / değiştirilen sınıf adı: «4» → «4. Sınıf», diğerleri Türkçe BÜYÜK HARF; boş / uzun → null. */
    public static function normalizeName(string $raw): ?string
    {
        $v = StudentExcel::schoolGrade(trim((string) preg_replace('/\s+/u', ' ', $raw)));
        if (preg_match('/^(\d{1,2})\s*\.?\s*(sınıf|sinif)?$/u', StudentExcel::fold($v), $m) && (int) $m[1] >= 1) {
            $v = (int) $m[1] . '. Sınıf';
        } elseif (!self::isBuiltin($v)) {
            $v = StudentDefinitions::normalizeName($v) ?? '';
        }
        // student_profiles.school_grade / classes.school_grade uzunluğu
        return $v === '' || mb_strlen($v, 'UTF-8') > 30 ? null : $v;
    }

    /** Sonradan eklenen bir sınıfın adı değişince kayıtlı öğrenci ve şubeler de yeni ada geçer. */
    public static function renameUsages(\PDO $db, string $old, string $new): void
    {
        foreach (['student_profiles', 'classes'] as $table) {
            if (SchemaCache::columnExists($db, $table, 'school_grade')) {
                $db->prepare("UPDATE `{$table}` SET school_grade = ? WHERE school_grade = ?")->execute([$new, $old]);
            }
        }
    }
}
