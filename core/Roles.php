<?php
/**
 * Roles — sistem rolünün kimliği (roles.id) her zaman ADINDAN okunur (v65).
 *
 * Kodda sabit `role_id = 7` yazılmaz (CLAUDE.md «Sabit role_id yerine rol adı»). Kimlik istek
 * başına bir kez `roles` tablosundan okunur; tablo okunamazsa (kurulum öncesi) bilinen
 * varsayılan sıraya düşer. Dönen değer her zaman int'tir; SQL'e `(int)` olarak gömülebilir.
 *
 *   Roles::id('ogrenci')   → 7 (kurulumdaki gerçek kimlik)
 *   Roles::student()       → Roles::id('ogrenci')
 */
final class Roles
{
    /** Tablo okunamazsa kullanılan varsayılan kimlikler (ilk kurulum sırası). */
    public const FALLBACK = [
        'admin'     => 1,
        'yonetici'  => 2,
        'muhasebe'  => 3,
        'kurucu'    => 4,
        'rehberlik' => 5,
        'ogretmen'  => 6,
        'ogrenci'   => 7,
        'veli'      => 8,
    ];

    /** @var array<string,int>|null */
    private static ?array $map = null;

    public static function id(string $name, ?\PDO $db = null): int
    {
        // Tablodaki ad yoksa 0 (hiçbir kullanıcıyla eşleşmez; başka rolün kimliği tahmin edilmez)
        return self::map($db)[$name] ?? 0;
    }

    public static function student(?\PDO $db = null): int
    {
        return self::id('ogrenci', $db);
    }

    public static function teacher(?\PDO $db = null): int
    {
        return self::id('ogretmen', $db);
    }

    public static function guardian(?\PDO $db = null): int
    {
        return self::id('veli', $db);
    }

    /**
     * Rol süzgeci (SQL): sistem rolleri + bu rollerden klonlanan özel roller (roles.base_role, kolon varsa).
     * «Öğretmen listesi» gibi sorgular `r.name = 'ogretmen'` yerine bunu kullanır (v85).
     * @param string[] $names yalnız sistem rol adları (sabit); dışarıdan gelen değer verilmez
     */
    public static function familySql(\PDO $db, array $names, string $alias = 'r'): string
    {
        foreach ([$alias, ...$names] as $n) {
            if (!preg_match('/^[a-z_]+$/', $n)) {
                throw new \InvalidArgumentException('Roles: geçersiz ad');
            }
        }
        $in = "'" . implode("','", $names) . "'";
        return SchemaCache::columnExists($db, 'roles', 'base_role')
            ? "({$alias}.name IN ({$in}) OR {$alias}.base_role IN ({$in}))"
            : "{$alias}.name IN ({$in})";
    }

    /**
     * «Derse giren herkes» süzgeci (v107): öğretmen ailesi + rolü başka olup branşı tanımlı personel (ör. derse giren
     * kurucu; Kullanıcılar › «Derse de giriyor»). Öğretmen seçilen her liste bunu kullanır. Öğrenci/veli asla girmez.
     * @param string[] $families öğretmenle birlikte listelenecek öteki aileler (ör. ['rehberlik'])
     */
    public static function teacherSql(\PDO $db, array $families = [], string $alias = 'r', string $user = 'u'): string
    {
        $base = self::familySql($db, ['ogretmen', ...$families], $alias);
        if (!preg_match('/^[a-z_]+$/', $user)) {
            throw new \InvalidArgumentException('Roles: geçersiz ad');
        }
        if (!SchemaCache::tableExists($db, 'teacher_branches')) {
            return $base;
        }
        $clone = SchemaCache::columnExists($db, 'roles', 'base_role')
            ? " AND COALESCE({$alias}.base_role, '') NOT IN ('ogrenci','veli')" : '';
        return "({$base} OR ({$alias}.name NOT IN ('ogrenci','veli'){$clone}"
            . " AND EXISTS (SELECT 1 FROM teacher_branches tbx WHERE tbx.user_id = {$user}.id)))";
    }

    /** Test ve migrasyon sonrası için önbelleği boşaltır (ya da elle eşleme verir). */
    public static function reset(?array $map = null): void
    {
        self::$map = $map;
    }

    /** @return array<string,int> */
    private static function map(?\PDO $db): array
    {
        if (self::$map !== null) {
            return self::$map;
        }
        $map = [];
        try {
            $db = $db ?? Database::getInstance()->getConnection();
            foreach ($db->query("SELECT id, name FROM roles")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $map[(string) $r['name']] = (int) $r['id'];
            }
        } catch (\Throwable $e) {
            return self::FALLBACK; // önbelleğe alınmaz: bağlantı sonra kurulabilir
        }
        self::$map = $map !== [] ? $map : self::FALLBACK;
        return self::$map;
    }
}
