<?php
/**
 * FinanceHelper — Finansal Yardımcı İşlemler
 *
 * - Vadesi geçmiş taksitlerin otomatik 'overdue' senkronizasyonu
 * - Ödeme yöntemi kodlarının Türkçe etiket dönüşümü
 */
class FinanceHelper
{
    /**
     * Vadesi geçmiş taksitleri 'overdue' durumuna çeker ve days_overdue kolonunu günceller.
     * Request başına en fazla bir kez çalışır (idempotent).
     */
    public static function syncOverdueInstallments(\PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $db->exec("
                UPDATE installments
                SET status = 'overdue',
                    days_overdue = DATEDIFF(CURDATE(), due_date)
                WHERE status IN ('pending', 'partial')
                  AND due_date < CURDATE()
            ");
            $db->exec("
                UPDATE installments
                SET days_overdue = DATEDIFF(CURDATE(), due_date)
                WHERE status = 'overdue'
                  AND due_date < CURDATE()
            ");
        } catch (\Throwable $e) {
            // days_overdue kolonu yoksa yalnızca status güncellemesine düş
            try {
                $db->exec("
                    UPDATE installments
                    SET status = 'overdue'
                    WHERE status IN ('pending', 'partial')
                      AND due_date < CURDATE()
                ");
            } catch (\Throwable $ignored) {
                // Finans sorgularının ana akışını durdurma
            }
        }
    }

    /**
     * Ödeme yöntemi kodunu Türkçe etikete çevirir.
     * Hem Türkçe ('nakit','kart','havale','eft','diger')
     * hem de İngilizce ('cash','credit_card','bank_transfer') değerleri destekler.
     */
    public static function paymentMethodLabel(?string $method): string
    {
        if ($method === null) {
            return '—';
        }

        $trimmed = trim($method);
        if ($trimmed === '') {
            return '—';
        }

        $key = strtolower($trimmed);
        $map = [
            'nakit'         => 'Nakit',
            'cash'          => 'Nakit',
            'kart'          => 'Kart',
            'card'          => 'Kart',
            'credit_card'   => 'Kredi Kartı',
            'havale'        => 'Havale',
            'eft'           => 'EFT',
            'bank_transfer' => 'Banka Transferi',
            'havale_eft'    => 'Havale / EFT',
            'diger'         => 'Diğer',
            'other'         => 'Diğer',
        ];

        return $map[$key] ?? $trimmed;
    }

    /**
     * Önceki dönemlerden devreden (ödenmemiş) borç.
     * $termId dışındaki dönemlerin (ve dönemsiz eski sözleşmelerin) bekleyen/gecikmiş/kısmi taksitlerinin kalan tutarı.
     * $termId null ise tüm sözleşmeler "önceki" sayılmaz → boş sonuç.
     *
     * @return array{total:float,count:int,terms:array<int,array{term_id:?int,term_name:string,total:float,count:int}>}
     */
    public static function carryOverDebt(\PDO $db, int $studentId, ?int $termId): array
    {
        $empty = ['total' => 0.0, 'count' => 0, 'terms' => []];
        if ($studentId <= 0 || !$termId) {
            return $empty;
        }
        $stmt = $db->prepare("
            SELECT ct.term_id, COALESCE(t.name, 'Dönemsiz (eski kayıt)') AS term_name,
                   COUNT(i.id) AS cnt,
                   COALESCE(SUM(GREATEST(0, i.amount - COALESCE(i.paid_amount, 0))), 0) AS remaining
            FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            LEFT JOIN terms t ON t.id = ct.term_id
            WHERE i.student_id = ?
              AND ct.status <> 'cancelled'
              AND i.status IN ('pending', 'overdue', 'partial')
              AND (ct.term_id IS NULL OR ct.term_id <> ?)
            GROUP BY ct.term_id, term_name
            HAVING remaining > 0
            ORDER BY MIN(i.due_date)
        ");
        $stmt->execute([$studentId, $termId]);
        $out = $empty;
        foreach ($stmt->fetchAll() as $r) {
            $row = [
                'term_id'   => $r['term_id'] !== null ? (int) $r['term_id'] : null,
                'term_name' => (string) $r['term_name'],
                'total'     => round((float) $r['remaining'], 2),
                'count'     => (int) $r['cnt'],
            ];
            $out['terms'][] = $row;
            $out['total']  += $row['total'];
            $out['count']  += $row['count'];
        }
        $out['total'] = round($out['total'], 2);
        return $out;
    }
}
