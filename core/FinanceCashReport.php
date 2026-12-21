<?php
/**
 * FinanceCashReport — Kasa raporları (Finans v2, Kasa Faz 1, v72)
 *
 * Yeni tablo/kolon YOK: her şey mevcut kasa defterinden (cash_movements) ve gün sonu
 * kapanışlarından (cash_closings / cash_closing_lines) okunur. Bu sınıf veri yazmaz.
 *
 *  - annotate()      : hareketlere ödeme yöntemi (tahsilat/iade) ve gider kategorisi ekler
 *  - breakdown()     : saf — yönteme ve kaynağa göre giriş/çıkış özeti (iptaller hariç)
 *  - report()        : tarih aralığı + hesap/kaynak/yöntem/kategori süzgeçli hareket listesi
 *  - closingDiffs()  : gün sonu sayım farkları (açık / fazla geçmişi)
 *  - diffTotals()    : saf — fark toplamları (yeniden açılan kapanışlar toplama girmez)
 *
 * Yöntem bilgisi: tahsilat (odeme / odeme_iptal) → payments.payment_method_id,
 * geri ödeme (iade / iade_iptal) → refunds.payment_method_id. Diğer kaynakların yöntemi yoktur.
 * İptal edilen hareketler (is_void=1) listede «İptal» olarak görünür, toplamlara girmez.
 */
class FinanceCashReport
{
    /** Yöntemi olan (ödeme yöntemi taşıyan) kaynaklar ve yönteme göre yönü */
    public const METHOD_SOURCES = ['odeme', 'odeme_iptal', 'iade', 'iade_iptal'];

    /** Kaynak sırası (özet tablolarında) */
    public const SOURCE_ORDER = ['odeme', 'odeme_iptal', 'iade', 'iade_iptal', 'gider', 'maas', 'transfer', 'manuel', 'kapanis_farki'];

    /** Raporda en çok bu kadar satır ekranda (Excel her zaman tümü) */
    public const PAGE_SIZE = 200;

    /** Farkın sayılması için en küçük tutar */
    private const EPS = 0.005;

    // ----------------------------------------------------------------
    // HAREKET AÇIKLAMA (yöntem + kategori)
    // ----------------------------------------------------------------

    /**
     * Hareketlere method_id, method_name, category_id, category_name ekler (toplu sorgu).
     * @param array<int,array<string,mixed>> $moves
     * @return array<int,array<string,mixed>>
     */
    public static function annotate(\PDO $db, array $moves): array
    {
        $payIds = $refIds = $expIds = [];
        foreach ($moves as $m) {
            $src = (string) ($m['source_type'] ?? '');
            $sid = (int) ($m['source_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            if ($src === 'odeme' || $src === 'odeme_iptal') {
                $payIds[$sid] = true;
            } elseif ($src === 'iade' || $src === 'iade_iptal') {
                $refIds[$sid] = true;
            } elseif ($src === 'gider') {
                $expIds[$sid] = true;
            }
        }

        $pay = self::methodMap($db, 'payments', array_keys($payIds));
        $ref = self::methodMap($db, 'refunds', array_keys($refIds));
        $exp = self::categoryMap($db, array_keys($expIds));

        foreach ($moves as &$m) {
            $src = (string) ($m['source_type'] ?? '');
            $sid = (int) ($m['source_id'] ?? 0);
            $m['method_id'] = null;
            $m['method_name'] = null;
            $m['category_id'] = null;
            $m['category_name'] = null;
            if ($src === 'odeme' || $src === 'odeme_iptal') {
                $m['method_id']   = $pay[$sid]['id'] ?? null;
                $m['method_name'] = $pay[$sid]['name'] ?? 'Belirsiz';
            } elseif ($src === 'iade' || $src === 'iade_iptal') {
                $m['method_id']   = $ref[$sid]['id'] ?? null;
                $m['method_name'] = $ref[$sid]['name'] ?? 'Belirsiz';
            } elseif ($src === 'gider') {
                $m['category_id']   = $exp[$sid]['id'] ?? null;
                $m['category_name'] = $exp[$sid]['name'] ?? 'Kategorisiz';
            }
        }
        unset($m);
        return $moves;
    }

    /** @return array<int,array{id:?int,name:string}> */
    private static function methodMap(\PDO $db, string $table, array $ids): array
    {
        if (!$ids || !SchemaCache::tableExists($db, $table)) {
            return [];
        }
        $hasId     = SchemaCache::columnExists($db, $table, 'payment_method_id');
        $hasLegacy = $table === 'payments' && SchemaCache::columnExists($db, 'payments', 'payment_method');
        $out = [];
        foreach (array_chunk(array_map('intval', $ids), 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $sql = "SELECT t.id, " . ($hasId ? 't.payment_method_id AS mid, pm.name AS mname' : 'NULL AS mid, NULL AS mname')
                 . ($hasLegacy ? ', t.payment_method AS legacy' : ', NULL AS legacy')
                 . " FROM {$table} t"
                 . ($hasId ? ' LEFT JOIN payment_methods pm ON pm.id = t.payment_method_id' : '')
                 . " WHERE t.id IN ({$in})";
            $st = $db->prepare($sql);
            $st->execute($chunk);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $name = trim((string) ($r['mname'] ?? ''));
                if ($name === '' && ($r['legacy'] ?? null) !== null && class_exists('FinanceHelper')) {
                    $name = FinanceHelper::paymentMethodLabel((string) $r['legacy']);
                }
                $out[(int) $r['id']] = [
                    'id'   => $r['mid'] !== null ? (int) $r['mid'] : null,
                    'name' => $name !== '' && $name !== '—' ? $name : 'Belirsiz',
                ];
            }
        }
        return $out;
    }

    /** @return array<int,array{id:?int,name:string}> */
    private static function categoryMap(\PDO $db, array $ids): array
    {
        if (!$ids || !SchemaCache::tableExists($db, 'expenses')) {
            return [];
        }
        $hasCat = SchemaCache::columnExists($db, 'expenses', 'category_id') && SchemaCache::tableExists($db, 'expense_categories');
        $out = [];
        foreach (array_chunk(array_map('intval', $ids), 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $sql = $hasCat
                ? "SELECT e.id, e.category_id AS cid, ec.name AS cname FROM expenses e LEFT JOIN expense_categories ec ON ec.id = e.category_id WHERE e.id IN ({$in})"
                : "SELECT e.id, NULL AS cid, NULL AS cname FROM expenses e WHERE e.id IN ({$in})";
            $st = $db->prepare($sql);
            $st->execute($chunk);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $name = trim((string) ($r['cname'] ?? ''));
                $out[(int) $r['id']] = [
                    'id'   => $r['cid'] !== null ? (int) $r['cid'] : null,
                    'name' => $name !== '' ? $name : 'Kategorisiz',
                ];
            }
        }
        return $out;
    }

    // ----------------------------------------------------------------
    // ÖZET (saf)
    // ----------------------------------------------------------------

    /**
     * Yönteme ve kaynağa göre giriş/çıkış özeti. İptal edilen hareketler toplama girmez, ayrı sayılır.
     * @param array<int,array<string,mixed>> $moves annotate() edilmiş hareketler
     * @return array{methods:array<string,array{in:float,out:float,net:float,count:int}>,
     *               sources:array<string,array{label:string,in:float,out:float,net:float,count:int}>,
     *               categories:array<string,array{out:float,in:float,count:int}>,
     *               totals:array{in:float,out:float,net:float,count:int,void_count:int,void_amount:float}}
     */
    public static function breakdown(array $moves): array
    {
        $methods = $sources = $categories = [];
        $tin = $tout = $vamt = 0.0;
        $count = $vcount = 0;
        foreach ($moves as $m) {
            $amount = (float) ($m['amount'] ?? 0);
            if ((int) ($m['is_void'] ?? 0) === 1) {
                $vcount++;
                $vamt += $amount;
                continue;
            }
            $in  = ($m['direction'] ?? '') === 'giris' ? $amount : 0.0;
            $out = ($m['direction'] ?? '') === 'cikis' ? $amount : 0.0;
            $tin += $in;
            $tout += $out;
            $count++;

            $src = (string) ($m['source_type'] ?? '');
            if (!isset($sources[$src])) {
                $sources[$src] = ['label' => self::sourceLabel($src), 'in' => 0.0, 'out' => 0.0, 'net' => 0.0, 'count' => 0];
            }
            $sources[$src]['in'] += $in;
            $sources[$src]['out'] += $out;
            $sources[$src]['count']++;

            if (in_array($src, self::METHOD_SOURCES, true)) {
                $name = (string) ($m['method_name'] ?? '') !== '' ? (string) $m['method_name'] : 'Belirsiz';
                if (!isset($methods[$name])) {
                    $methods[$name] = ['in' => 0.0, 'out' => 0.0, 'net' => 0.0, 'count' => 0];
                }
                $methods[$name]['in'] += $in;
                $methods[$name]['out'] += $out;
                $methods[$name]['count']++;
            }
            if ($src === 'gider') {
                $cat = (string) ($m['category_name'] ?? '') !== '' ? (string) $m['category_name'] : 'Kategorisiz';
                if (!isset($categories[$cat])) {
                    $categories[$cat] = ['in' => 0.0, 'out' => 0.0, 'count' => 0];
                }
                $categories[$cat]['in'] += $in;
                $categories[$cat]['out'] += $out;
                $categories[$cat]['count']++;
            }
        }
        foreach ($methods as &$v) {
            $v['net'] = $v['in'] - $v['out'];
        }
        unset($v);
        foreach ($sources as &$v) {
            $v['net'] = $v['in'] - $v['out'];
        }
        unset($v);
        // Yöntemler: en büyük net tahsilat üstte; kaynaklar sabit sırada
        uasort($methods, static fn(array $a, array $b): int => [$b['net'], $b['count']] <=> [$a['net'], $a['count']]);
        $ordered = [];
        foreach (self::SOURCE_ORDER as $s) {
            if (isset($sources[$s])) {
                $ordered[$s] = $sources[$s];
            }
        }
        foreach ($sources as $s => $v) {
            if (!isset($ordered[$s])) {
                $ordered[$s] = $v;
            }
        }
        uasort($categories, static fn(array $a, array $b): int => $b['out'] <=> $a['out']);

        return [
            'methods'    => $methods,
            'sources'    => $ordered,
            'categories' => $categories,
            'totals'     => [
                'in'          => $tin,
                'out'         => $tout,
                'net'         => $tin - $tout,
                'count'       => $count,
                'void_count'  => $vcount,
                'void_amount' => $vamt,
            ],
        ];
    }

    public static function sourceLabel(string $src): string
    {
        return FinanceCash::SOURCE_LABELS[$src] ?? ($src !== '' ? $src : '—');
    }

    // ----------------------------------------------------------------
    // KASA RAPORU (tarih aralığı)
    // ----------------------------------------------------------------

    /**
     * Süzgeçleri normalleştirir (saf).
     * @return array{account_id:int,source:string,method_id:int,category_id:int,iptal:string}
     */
    public static function normFilters(array $q): array
    {
        $source = (string) ($q['source'] ?? '');
        if ($source !== '' && !isset(FinanceCash::SOURCE_LABELS[$source])) {
            $source = '';
        }
        $iptal = (string) ($q['iptal'] ?? '');
        if (!in_array($iptal, ['', 'haric', 'yalniz'], true)) {
            $iptal = '';
        }
        return [
            'account_id'  => max(0, (int) ($q['account_id'] ?? 0)),
            'source'      => $source,
            'method_id'   => max(0, (int) ($q['method_id'] ?? 0)),
            'category_id' => max(0, (int) ($q['category_id'] ?? 0)),
            'iptal'       => $iptal,
        ];
    }

    /**
     * Tarih aralığındaki hareketler (iptaller dahil, işaretli), süzgeçlenmiş.
     * @return array{rows:array<int,array<string,mixed>>,breakdown:array}
     */
    public static function report(\PDO $db, string $from, string $to, array $f): array
    {
        $f = self::normFilters($f);
        $sql = "
            SELECT m.*, a.name AS account_name, a.type AS account_type,
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   CONCAT(v.first_name, ' ', v.last_name) AS voided_by_name
            FROM cash_movements m
            JOIN cash_accounts a ON a.id = m.account_id
            LEFT JOIN users u ON u.id = m.created_by
            LEFT JOIN users s ON s.id = m.student_id
            LEFT JOIN users v ON v.id = m.voided_by
            WHERE m.movement_date BETWEEN ? AND ?";
        $args = [$from, $to];
        if ($f['account_id'] > 0) {
            $sql .= " AND m.account_id = ?";
            $args[] = $f['account_id'];
        }
        if ($f['source'] !== '') {
            $sql .= " AND m.source_type = ?";
            $args[] = $f['source'];
        } elseif ($f['method_id'] > 0) {
            $sql .= " AND m.source_type IN ('odeme','odeme_iptal','iade','iade_iptal')";
        } elseif ($f['category_id'] > 0) {
            $sql .= " AND m.source_type = 'gider'";
        }
        if ($f['iptal'] === 'haric') {
            $sql .= " AND m.is_void = 0";
        } elseif ($f['iptal'] === 'yalniz') {
            $sql .= " AND m.is_void = 1";
        }
        $sql .= " ORDER BY m.movement_date ASC, m.created_at ASC, m.id ASC";
        $st = $db->prepare($sql);
        $st->execute($args);
        $rows = self::annotate($db, $st->fetchAll(\PDO::FETCH_ASSOC));
        $rows = self::filterRows($rows, $f);
        return ['rows' => $rows, 'breakdown' => self::breakdown($rows)];
    }

    /** Yöntem / kategori süzgeci (saf; annotate() sonrası) */
    public static function filterRows(array $rows, array $f): array
    {
        $f = self::normFilters($f);
        return array_values(array_filter($rows, static function (array $m) use ($f): bool {
            if ($f['method_id'] > 0 && (int) ($m['method_id'] ?? 0) !== $f['method_id']) {
                return false;
            }
            if ($f['category_id'] > 0 && (int) ($m['category_id'] ?? 0) !== $f['category_id']) {
                return false;
            }
            return true;
        }));
    }

    /**
     * Excel satırları (saf). Tutar giriş artı, çıkış eksi; iptal edilen satır «İPTAL» durumunda, tutarı yine yazılır.
     * @return array<int,array<int,mixed>>
     */
    public static function excelRows(array $rows): array
    {
        $out = [['Tarih', 'Hesap', 'Kaynak', 'Yöntem', 'Gider kategorisi', 'Açıklama', 'Öğrenci', 'Giriş', 'Çıkış', 'Durum', 'İptal gerekçesi', 'İşlemi yapan']];
        foreach ($rows as $m) {
            $void = (int) ($m['is_void'] ?? 0) === 1;
            $amt  = round((float) ($m['amount'] ?? 0), 2);
            $in   = ($m['direction'] ?? '') === 'giris';
            $out[] = [
                op_stamp((string) ($m['movement_date'] ?? ''), (string) ($m['created_at'] ?? '')),
                (string) ($m['account_name'] ?? ''),
                self::sourceLabel((string) ($m['source_type'] ?? '')),
                (string) ($m['method_name'] ?? ''),
                (string) ($m['category_name'] ?? ''),
                (string) ($m['description'] ?? ''),
                trim((string) ($m['student_name'] ?? '')),
                $in ? $amt : '',
                $in ? '' : $amt,
                $void ? 'İPTAL' : '',
                $void ? (string) ($m['void_reason'] ?? '') : '',
                trim((string) ($m['user_name'] ?? '')),
            ];
        }
        return $out;
    }

    // ----------------------------------------------------------------
    // AÇIK / FAZLA GEÇMİŞİ
    // ----------------------------------------------------------------

    /**
     * Gün sonu sayım farkları: fark sıfır olmayan kapanış satırları (yeniden açılanlar işaretli).
     * difference = sayılan − beklenen; eksi = açık, artı = fazla.
     */
    public static function closingDiffs(\PDO $db, string $from, string $to, int $accountId = 0, bool $withReopened = true): array
    {
        $sql = "
            SELECT l.id AS line_id, l.closing_id, l.account_id, l.expected, l.counted, l.difference,
                   c.close_date, c.note, c.closed_at, c.reopened_at, c.reopen_reason,
                   a.name AS account_name, a.type AS account_type,
                   CONCAT(u.first_name, ' ', u.last_name) AS closed_by_name,
                   CONCAT(r.first_name, ' ', r.last_name) AS reopened_by_name
            FROM cash_closing_lines l
            JOIN cash_closings c ON c.id = l.closing_id
            JOIN cash_accounts a ON a.id = l.account_id
            LEFT JOIN users u ON u.id = c.closed_by
            LEFT JOIN users r ON r.id = c.reopened_by
            WHERE c.close_date BETWEEN ? AND ? AND ABS(l.difference) >= ?";
        $args = [$from, $to, self::EPS];
        if ($accountId > 0) {
            $sql .= " AND l.account_id = ?";
            $args[] = $accountId;
        }
        if (!$withReopened) {
            $sql .= " AND c.reopened_at IS NULL";
        }
        $sql .= " ORDER BY c.close_date DESC, c.closed_at DESC, a.sort_order, a.name";
        $st = $db->prepare($sql);
        $st->execute($args);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Fark toplamları (saf). Yeniden açılan kapanışın farkı geri alınmıştır: toplama girmez, ayrı sayılır.
     * @return array{short:float,over:float,net:float,short_count:int,over_count:int,reopened_count:int,days:int,by_account:array<string,array{short:float,over:float,net:float,count:int}>}
     */
    public static function diffTotals(array $rows): array
    {
        $short = $over = 0.0;
        $sc = $oc = $rc = 0;
        $days = $byAcc = [];
        foreach ($rows as $r) {
            if (!empty($r['reopened_at'])) {
                $rc++;
                continue;
            }
            $d = (float) ($r['difference'] ?? 0);
            if (abs($d) < self::EPS) {
                continue;
            }
            $acc = (string) ($r['account_name'] ?? '—');
            if (!isset($byAcc[$acc])) {
                $byAcc[$acc] = ['short' => 0.0, 'over' => 0.0, 'net' => 0.0, 'count' => 0];
            }
            if ($d < 0) {
                $short += -$d;
                $sc++;
                $byAcc[$acc]['short'] += -$d;
            } else {
                $over += $d;
                $oc++;
                $byAcc[$acc]['over'] += $d;
            }
            $byAcc[$acc]['net'] += $d;
            $byAcc[$acc]['count']++;
            $days[(string) ($r['close_date'] ?? '')] = true;
        }
        ksort($byAcc);
        return [
            'short'          => $short,
            'over'           => $over,
            'net'            => $over - $short,
            'short_count'    => $sc,
            'over_count'     => $oc,
            'reopened_count' => $rc,
            'days'           => count($days),
            'by_account'     => $byAcc,
        ];
    }

    /** @return array<int,array<int,mixed>> Fark geçmişi Excel satırları (saf) */
    public static function diffExcelRows(array $rows): array
    {
        $out = [['Gün', 'Hesap', 'Beklenen', 'Sayılan', 'Fark', 'Tür', 'Kapatan', 'Kapanış zamanı', 'Not', 'Durum']];
        foreach ($rows as $r) {
            $d = round((float) ($r['difference'] ?? 0), 2);
            $reopened = !empty($r['reopened_at']);
            $out[] = [
                date('d.m.Y', strtotime((string) $r['close_date'])),
                (string) ($r['account_name'] ?? ''),
                round((float) ($r['expected'] ?? 0), 2),
                round((float) ($r['counted'] ?? 0), 2),
                $d,
                $d < 0 ? 'Açık' : 'Fazla',
                trim((string) ($r['closed_by_name'] ?? '')),
                dt_tr((string) ($r['closed_at'] ?? '')),
                (string) ($r['note'] ?? ''),
                $reopened ? 'YENİDEN AÇILDI' : '',
            ];
        }
        return $out;
    }
}
