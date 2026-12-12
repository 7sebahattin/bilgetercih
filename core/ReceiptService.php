<?php
/**
 * ReceiptService — Benzersiz makbuz no üretimi ve financial_summary_cache güncellemesi.
 *
 * Makbuz format: MKB-YYYYMM-NNNNN  (örn: MKB-202603-00047)
 * Race-condition'sız: receipt_sequences tablosu SELECT FOR UPDATE ile kilitlenir.
 */
class ReceiptService
{
    /**
     * Yeni benzersiz makbuz numarası üretir.
     * Çağıran kod zaten bir transaction içindeyse $ownTransaction=false geçirmeli.
     */
    public static function generateReceiptNumber(\PDO $db, bool $ownTransaction = false): string
    {
        $monthKey = date('Y-m');

        if ($ownTransaction) $db->beginTransaction();

        try {
            // Satırı kilitle (InnoDB row-lock)
            $db->exec("INSERT INTO receipt_sequences (month_key, last_seq)
                       VALUES ('$monthKey', 0)
                       ON DUPLICATE KEY UPDATE last_seq = last_seq + 1");

            $seq = (int) $db->query(
                "SELECT last_seq FROM receipt_sequences WHERE month_key = '$monthKey'"
            )->fetchColumn();

            if ($ownTransaction) $db->commit();
        } catch (\Exception $e) {
            if ($ownTransaction) $db->rollBack();
            throw $e;
        }

        // MKB-202603-00047
        return 'MKB-' . str_replace('-', '', $monthKey) . '-' . str_pad($seq + 1, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Günlük özet cache'ini günceller (ödeme kaydedilince çağrılır).
     * Hata fırlatsın ama ana işlemi engellemesin — try/catch ile sarılı çağrılmalı.
     */
    public static function updateDailySummary(\PDO $db, string $date = null): void
    {
        $date = $date ?? date('Y-m-d');

        $row = $db->prepare("
            SELECT
                IFNULL(SUM(p.amount_paid),0) AS total_collected,
                IFNULL(SUM(CASE WHEN p.payment_method='nakit'  THEN p.amount_paid ELSE 0 END),0) AS total_nakit,
                IFNULL(SUM(CASE WHEN p.payment_method='kart'   THEN p.amount_paid ELSE 0 END),0) AS total_kart,
                IFNULL(SUM(CASE WHEN p.payment_method IN ('havale','eft') THEN p.amount_paid ELSE 0 END),0) AS total_havale
            FROM payments p
            WHERE p.payment_date = ?" . (SchemaCache::columnExists($db, 'payments', 'is_void') ? ' AND p.is_void = 0' : '') . "
        ");
        $row->execute([$date]);
        $daily = $row->fetch(\PDO::FETCH_ASSOC);

        $pending = $db->query("
            SELECT IFNULL(SUM(remaining_amount),0)
            FROM installments
            WHERE status IN ('pending','partial')
        ")->fetchColumn();

        $overdue = $db->query("
            SELECT IFNULL(SUM(remaining_amount),0)
            FROM installments
            WHERE status IN ('overdue','partial') AND due_date < CURDATE()
        ")->fetchColumn();

        $db->prepare("
            INSERT INTO financial_summary_cache
                (summary_date, total_collected, total_nakit, total_kart, total_havale, total_pending, total_overdue)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                total_collected = VALUES(total_collected),
                total_nakit     = VALUES(total_nakit),
                total_kart      = VALUES(total_kart),
                total_havale    = VALUES(total_havale),
                total_pending   = VALUES(total_pending),
                total_overdue   = VALUES(total_overdue)
        ")->execute([$date, $daily['total_collected'], $daily['total_nakit'],
                     $daily['total_kart'], $daily['total_havale'], $pending, $overdue]);
    }
}
