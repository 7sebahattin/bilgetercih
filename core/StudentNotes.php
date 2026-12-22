<?php
declare(strict_types=1);

if (!class_exists('SchemaCache', false) && file_exists(__DIR__ . '/SchemaCache.php')) {
    require_once __DIR__ . '/SchemaCache.php';
}
if (!class_exists('TrUpper', false) && file_exists(__DIR__ . '/TrUpper.php')) {
    require_once __DIR__ . '/TrUpper.php';
}
if (!class_exists('TrashBin', false) && file_exists(__DIR__ . '/TrashBin.php')) {
    require_once __DIR__ . '/TrashBin.php';
}

/**
 * StudentNotes — Öğrenci Kartı İdareci Notları
 *
 * Öğrenci profilinin «Genel Bilgiler» sekmesinde Kişisel Bilgiler kartının altında
 * doğrudan eklenebilen, düzenlenebilen ve silinebilen çoklu idareci notları.
 *
 * Erişim kuralı (kullanıcı kararı):
 *  - Yalnızca Süper Admin (`admin`), Müdür (`yonetici`), Kurucu (`kurucu`) ve Önbüro (`muhasebe`)
 *    rol aileleri (bu ailelerden klonlanan özel roller dahil) görebilir/işlem yapabilir.
 *  - Rehberlik, Öğretmen, Öğrenci ve Veli (ve bunların özel rolleri) asla göremez/ekleyemez.
 *  - Görme: `students_read`, Ekleme & Düzenleme: `students_update`, Silme: `students_delete`
 *    (v95 kuralı gereği Önbüro'da silme yetkisi varsayılan kapalıdır).
 *  - Silinen notlar TrashBin üzerinden 30 gün Çöp Kutusu'nda tutulur.
 */
final class StudentNotes
{
    public const TABLE        = 'student_admin_notes';
    public const TRASH_MODULE = 'ogrenci_idareci_not';
    public const MAX_LENGTH   = 2000;

    /** Notları görebilen ve yetkisi dahilinde yönetebilen rol aileleri. */
    public const ALLOWED_FAMILIES = ['admin', 'yonetici', 'kurucu', 'muhasebe'];

    // ================================================================
    // ŞEMA & MİGRASYON
    // ================================================================

    public static function schemaSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS student_admin_notes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            student_id INT UNSIGNED NOT NULL,
            note TEXT NOT NULL,
            created_by INT UNSIGNED NULL DEFAULT NULL,
            updated_by INT UNSIGNED NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL,
            KEY idx_san_student (student_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    public static function ready(\PDO $db): bool
    {
        return SchemaCache::tableExists($db, self::TABLE);
    }

    public static function apply(\PDO $db): string
    {
        $existed = SchemaCache::tableExists($db, self::TABLE);
        $db->exec(self::schemaSql());
        SchemaCache::forget();
        return $existed
            ? 'student_admin_notes tablosu zaten vardı.'
            : 'student_admin_notes tablosu kuruldu; öğrenci kartında İdareci Notları kullanıma açıldı.';
    }

    // ================================================================
    // ERİŞİM DENETİMİ
    // ================================================================

    /** Verilen rol ailesi idareci notlarına erişebilir mi? (saf; test edilir) */
    public static function isAllowedFamily(string $family): bool
    {
        return in_array($family, self::ALLOWED_FAMILIES, true);
    }

    /** Oturumdaki kullanıcı idareci rol ailesinde mi? */
    public static function isManagerFamily(): bool
    {
        return class_exists('Auth', false) && Auth::check() && self::isAllowedFamily(Auth::family());
    }

    public static function canView(): bool
    {
        return self::isManagerFamily() && Auth::can('students_read');
    }

    public static function canCreate(): bool
    {
        return self::isManagerFamily() && Auth::can('students_update');
    }

    public static function canUpdate(): bool
    {
        return self::isManagerFamily() && Auth::can('students_update');
    }

    public static function canDelete(): bool
    {
        return self::isManagerFamily() && Auth::can('students_delete');
    }

    /** İdareci ailesinde değilse 403 / yetkisiz ile durdurur. */
    public static function requireManager(): void
    {
        if (!self::isManagerFamily()) {
            Auth::denyAccess();
        }
    }

    // ================================================================
    // SAF YARDIMCILAR
    // ================================================================

    /** Not metnini Türkçe BÜYÜK HARF kuralıyla normalize eder (satır sonları korunur). */
    public static function normalize(string $raw): string
    {
        return TrUpper::text($raw, true);
    }

    /** Normalize edilmiş not metnini doğrular. Sorun yoksa null, varsa hata mesajı döner. */
    public static function validate(string $note): ?string
    {
        if ($note === '') {
            return 'Not metni boş olamaz.';
        }
        if (mb_strlen($note, 'UTF-8') > self::MAX_LENGTH) {
            return 'Not en fazla ' . self::MAX_LENGTH . ' karakter olabilir.';
        }
        return null;
    }

    /** Çöp Kutusu başlığı (TC içermez, kısa önizleme). */
    public static function trashTitle(string $studentName, string $note): string
    {
        $studentName = trim($studentName);
        $flat        = trim((string) preg_replace('/\s+/u', ' ', $note));
        if (mb_strlen($flat, 'UTF-8') > 70) {
            $flat = mb_substr($flat, 0, 70, 'UTF-8') . '…';
        }
        return $studentName !== '' ? "{$studentName} — {$flat}" : $flat;
    }

    /**
     * Veritabanı satırını görünüm ve JSON yanıtı için standart diziye çevirir.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function formatRow(array $row): array
    {
        $author = trim((string) ($row['author_first'] ?? '') . ' ' . (string) ($row['author_last'] ?? ''));
        if ($author === '') {
            $author = !empty($row['created_by']) ? 'Kullanıcı #' . (int) $row['created_by'] : 'Sistem';
        }
        $editor = trim((string) ($row['editor_first'] ?? '') . ' ' . (string) ($row['editor_last'] ?? ''));
        if ($editor === '' && !empty($row['updated_by'])) {
            $editor = 'Kullanıcı #' . (int) $row['updated_by'];
        }
        $createdAt = (string) ($row['created_at'] ?? '');
        $updatedAt = !empty($row['updated_at']) ? (string) $row['updated_at'] : null;

        return [
            'id'            => (int) ($row['id'] ?? 0),
            'student_id'    => (int) ($row['student_id'] ?? 0),
            'note'          => (string) ($row['note'] ?? ''),
            'created_by'    => isset($row['created_by']) && $row['created_by'] !== null ? (int) $row['created_by'] : null,
            'updated_by'    => isset($row['updated_by']) && $row['updated_by'] !== null ? (int) $row['updated_by'] : null,
            'author_name'   => $author,
            'editor_name'   => $editor !== '' ? $editor : null,
            'created_at'    => $createdAt,
            'updated_at'    => $updatedAt,
            'created_at_tr' => function_exists('dt_tr') ? dt_tr($createdAt) : $createdAt,
            'updated_at_tr' => $updatedAt !== null ? (function_exists('dt_tr') ? dt_tr($updatedAt) : $updatedAt) : '',
            'is_edited'     => $updatedAt !== null,
        ];
    }

    // ================================================================
    // VERİTABANI İŞLEMLERİ
    // ================================================================

    /** Öğrencinin idareci notlarını en yeniden eskiye listeler. @return array<int,array<string,mixed>> */
    public static function listForStudent(\PDO $db, int $studentId): array
    {
        if ($studentId <= 0 || !self::ready($db)) {
            return [];
        }
        $stmt = $db->prepare("
            SELECT n.id, n.student_id, n.note, n.created_by, n.updated_by, n.created_at, n.updated_at,
                   cu.first_name AS author_first, cu.last_name AS author_last,
                   uu.first_name AS editor_first, uu.last_name AS editor_last
            FROM student_admin_notes n
            LEFT JOIN users cu ON cu.id = n.created_by
            LEFT JOIN users uu ON uu.id = n.updated_by
            WHERE n.student_id = ?
            ORDER BY n.id DESC
        ");
        $stmt->execute([$studentId]);
        return array_map([self::class, 'formatRow'], $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** Belirli öğrencinin belirli notunu getirir. @return ?array<string,mixed> */
    public static function findForStudent(\PDO $db, int $studentId, int $noteId): ?array
    {
        if ($studentId <= 0 || $noteId <= 0 || !self::ready($db)) {
            return null;
        }
        $stmt = $db->prepare("
            SELECT n.id, n.student_id, n.note, n.created_by, n.updated_by, n.created_at, n.updated_at,
                   cu.first_name AS author_first, cu.last_name AS author_last,
                   uu.first_name AS editor_first, uu.last_name AS editor_last
            FROM student_admin_notes n
            LEFT JOIN users cu ON cu.id = n.created_by
            LEFT JOIN users uu ON uu.id = n.updated_by
            WHERE n.id = ? AND n.student_id = ?
            LIMIT 1
        ");
        $stmt->execute([$noteId, $studentId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ? self::formatRow($row) : null;
    }

    /** Yeni idareci notu ekler ve biçimlendirilmiş satırı döner. @return array<string,mixed> */
    public static function create(\PDO $db, int $studentId, string $note, int $actorId): array
    {
        $stmt = $db->prepare("
            INSERT INTO student_admin_notes (student_id, note, created_by, created_at)
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$studentId, $note, $actorId > 0 ? $actorId : null]);
        $id = (int) $db->lastInsertId();
        return self::findForStudent($db, $studentId, $id) ?? self::formatRow([
            'id'         => $id,
            'student_id' => $studentId,
            'note'       => $note,
            'created_by' => $actorId > 0 ? $actorId : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Mevcut idareci notunu günceller; kayıt yoksa null döner. @return ?array<string,mixed> */
    public static function update(\PDO $db, int $studentId, int $noteId, string $note, int $actorId): ?array
    {
        $existing = self::findForStudent($db, $studentId, $noteId);
        if (!$existing) {
            return null;
        }
        $stmt = $db->prepare("
            UPDATE student_admin_notes
            SET note = ?, updated_by = ?, updated_at = NOW()
            WHERE id = ? AND student_id = ?
        ");
        $stmt->execute([$note, $actorId > 0 ? $actorId : null, $noteId, $studentId]);
        return self::findForStudent($db, $studentId, $noteId);
    }

    /**
     * İdareci notunu Çöp Kutusu'na taşır (TrashBin) ve siler; kayıt yoksa null döner.
     *
     * @return ?array<string,mixed>
     */
    public static function delete(\PDO $db, int $studentId, int $noteId, string $studentName, int $actorId): ?array
    {
        $existing = self::findForStudent($db, $studentId, $noteId);
        if (!$existing) {
            return null;
        }
        TrashBin::remove(
            $db,
            self::TRASH_MODULE,
            self::trashTitle($studentName, (string) $existing['note']),
            [[self::TABLE, 'id = ? AND student_id = ?', [$noteId, $studentId]]],
            ['student_id' => $studentId],
            $actorId > 0 ? $actorId : null
        );
        return $existing;
    }
}
