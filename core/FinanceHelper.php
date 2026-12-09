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
}
