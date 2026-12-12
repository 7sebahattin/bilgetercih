<?php
/**
 * PerfIndexes — Aşama 4 (500–1000 öğrenci) performans index'leri.
 *
 * Canlı şema repoda yok; bu yüzden her index için önce information_schema'ya bakılır:
 *   - tablo ya da kolonlardan biri yoksa  → atlanır (skipped)
 *   - aynı kolonlarla BAŞLAYAN bir index zaten varsa (PRIMARY / UNIQUE / FK index dahil) → present
 *   - aksi halde → missing; apply() yalnızca bunları ekler.
 * Tekrar çalıştırılabilir; hiçbir veriyi değiştirmez, yalnızca ADD INDEX yapar.
 *
 * Migrasyon kartı: Süper Admin → Migrasyon Merkezi → «performance_indexes».
 */
final class PerfIndexes
{
    /**
     * [tablo, [kolonlar], neden]
     * Sıra önemli değil.
     */
    public const CANDIDATES = [
        ['users',                  ['role_id', 'status'],        'öğrenci/veli listeleri ve sayımlar'],
        ['users',                  ['phone'],                    'veli eşleştirme, telefonla giriş'],
        ['student_profiles',       ['user_id'],                  'her öğrenci ekranındaki profil birleştirmesi'],
        ['student_profiles',       ['student_number'],           'öğrenci no arama ve numara üretimi'],
        ['class_enrollments',      ['student_id', 'left_at'],    'öğrencinin aktif şubesi'],
        ['class_enrollments',      ['class_id', 'left_at'],      'şube öğrenci listeleri'],
        ['class_enrollments',      ['term_id', 'student_id'],    'dönem filtresi'],
        ['student_guardian_links', ['student_id'],               'öğrencinin velileri'],
        ['student_guardian_links', ['guardian_id'],              'velinin çocukları'],
        ['contracts',              ['student_id'],               'öğrenci sözleşmeleri'],
        ['contracts',              ['term_id'],                  'dönem bazlı finans raporları'],
        ['installments',           ['student_id', 'status'],     'öğrenci borç durumu'],
        ['installments',           ['contract_id'],              'sözleşme taksitleri'],
        ['installments',           ['status', 'due_date'],       'gecikmiş alacaklar raporu'],
        ['payments',               ['installment_id'],           'taksit ödemeleri'],
        ['payments',               ['payment_date'],             'kasa raporu'],
        ['attendance_sessions',    ['class_id', 'session_date'], 'şube yoklama geçmişi'],
        ['attendance_sessions',    ['session_date'],             'devamsızlık raporu'],
        ['attendance_records',     ['student_id'],               'öğrenci devamsızlığı'],
        ['attendance_records',     ['session_id'],               'yoklama detayı'],
        ['guidance_notes',         ['student_id'],               'rehberlik notları'],
        ['guidance_notes',         ['follow_up_date'],           'takip listesi'],
        ['assignments',            ['class_id'],                 'şube ödevleri'],
        ['assignment_submissions', ['assignment_id'],            'ödev teslimleri'],
        ['assignment_submissions', ['student_id'],               'öğrenci ödevleri'],
        ['exam_results',           ['student_id'],               'öğrenci sınav sonuçları'],
        ['exam_subject_results',   ['result_id'],                'ders bazlı netler'],
        ['class_schedules',        ['class_id'],                 'şube ders programı'],
        ['class_schedules',        ['teacher_id'],               'öğretmen ders programı'],
        ['etut_bookings',          ['student_id'],               'öğrenci etütleri'],
        ['etut_bookings',          ['slot_id'],                  'etüt doluluk'],
        ['etut_slots',             ['slot_date'],                'etüt takvimi'],
        ['notifications',          ['user_id', 'is_read'],       'okunmamış bildirim sayacı (her sayfa)'],
        ['message_recipients',     ['recipient_id'],             'gelen kutusu'],
        ['message_recipients',     ['message_id'],               'mesaj alıcıları'],
        ['sms_logs',               ['created_at'],               'SMS kayıtları listesi'],
        ['audit_logs',             ['created_at'],               'denetim günlüğü listesi'],
        ['user_sessions',          ['user_id'],                  'oturum iptali'],
    ];

    /** index adı: idx_perf_<tablo>_<kolonlar> (MySQL sınırı 64 karakter). */
    public static function indexName(string $table, array $cols): string
    {
        $name = 'idx_perf_' . $table . '_' . implode('_', $cols);
        if (strlen($name) > 64) {
            $name = substr($name, 0, 55) . '_' . substr(md5($name), 0, 8);
        }
        return $name;
    }

    /**
     * Her aday için durum: ['table','cols','why','name','state' => present|missing|skipped,'note'].
     * information_schema'ya toplam 2 sorgu atar.
     */
    public static function inspect(\PDO $db): array
    {
        $tables = array_values(array_unique(array_column(self::CANDIDATES, 0)));
        $in     = implode(',', array_fill(0, count($tables), '?'));

        // Var olan kolonlar
        $colStmt = $db->prepare("
            SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)
        ");
        $colStmt->execute($tables);
        $columns = [];
        foreach ($colStmt->fetchAll(\PDO::FETCH_NUM) as [$t, $c]) {
            $columns[strtolower($t)][strtolower($c)] = true;
        }

        // Var olan index'ler: tablo → index → [sıra => kolon]
        $idxStmt = $db->prepare("
            SELECT TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)
            ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX
        ");
        $idxStmt->execute($tables);
        $indexes = [];
        foreach ($idxStmt->fetchAll(\PDO::FETCH_NUM) as [$t, $i, $seq, $c]) {
            $indexes[strtolower($t)][$i][(int) $seq] = strtolower((string) $c);
        }

        $out = [];
        foreach (self::CANDIDATES as [$table, $cols, $why]) {
            $row = [
                'table' => $table,
                'cols'  => $cols,
                'why'   => $why,
                'name'  => self::indexName($table, $cols),
                'state' => 'missing',
                'note'  => '',
            ];
            $t = strtolower($table);
            if (!isset($columns[$t])) {
                $row['state'] = 'skipped';
                $row['note']  = 'tablo yok';
            } else {
                $absent = array_values(array_filter($cols, static fn(string $c): bool => !isset($columns[$t][strtolower($c)])));
                if ($absent) {
                    $row['state'] = 'skipped';
                    $row['note']  = 'kolon yok: ' . implode(', ', $absent);
                } elseif (($covering = self::coveringIndex($indexes[$t] ?? [], $cols)) !== null) {
                    $row['state'] = 'present';
                    $row['note']  = $covering;
                }
            }
            $out[] = $row;
        }
        return $out;
    }

    /** $cols ile (aynı sırada) başlayan bir index varsa adını döner. */
    private static function coveringIndex(array $tableIndexes, array $cols): ?string
    {
        $want = array_map('strtolower', $cols);
        foreach ($tableIndexes as $name => $seqCols) {
            ksort($seqCols);
            $lead = array_slice(array_values($seqCols), 0, count($want));
            if ($lead === $want) {
                return (string) $name;
            }
        }
        return null;
    }

    public static function counts(array $inspect): array
    {
        $c = ['present' => 0, 'missing' => 0, 'skipped' => 0];
        foreach ($inspect as $r) {
            $c[$r['state']]++;
        }
        return $c;
    }

    /** Eklenebilecek index kalmadıysa uygulanmış sayılır (tablosu olmayanlar hesaba katılmaz). */
    public static function isApplied(array $inspect): bool
    {
        return self::counts($inspect)['missing'] === 0;
    }

    public static function describe(array $inspect): string
    {
        $c = self::counts($inspect);
        $s = "{$c['present']} index hazır";
        if ($c['missing'] > 0) {
            $missing = array_map(
                static fn(array $r): string => $r['table'] . '(' . implode(', ', $r['cols']) . ')',
                array_values(array_filter($inspect, static fn(array $r): bool => $r['state'] === 'missing'))
            );
            $s .= ", {$c['missing']} eksik: " . implode('; ', $missing);
        }
        if ($c['skipped'] > 0) {
            $s .= ", {$c['skipped']} atlanacak (tablo/kolon bu veritabanında yok)";
        }
        return $s . '.';
    }

    /**
     * Eksik index'leri ekler. Her index ayrı ALTER TABLE ile; biri hata verirse
     * diğerleri yine denenir ve hata sonuç metninde bildirilir.
     */
    public static function apply(\PDO $db): string
    {
        $inspect = self::inspect($db);
        $byTable = [];
        foreach ($inspect as $r) {
            if ($r['state'] === 'missing') {
                $byTable[$r['table']][] = $r;
            }
        }

        $added  = [];
        $errors = [];
        foreach ($byTable as $table => $rows) {
            foreach ($rows as $r) {
                $label = $table . '(' . implode(', ', $r['cols']) . ')';
                $cols  = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $r['cols']));
                try {
                    // Her index ayrı ALTER: biri hata verirse (ör. çok uzun kolon) diğerleri yine eklenir
                    $db->exec('ALTER TABLE `' . $table . '` ADD INDEX `' . $r['name'] . '` (' . $cols . ')');
                    $added[] = $label;
                } catch (\Throwable $e) {
                    $errors[] = $label . ': ' . $e->getMessage();
                }
            }
        }

        $c   = self::counts($inspect);
        $msg = count($added) . ' index eklendi'
             . ($added ? ' (' . implode('; ', $added) . ')' : '')
             . ", {$c['present']} zaten vardı";
        if ($c['skipped'] > 0) {
            $skipped = array_map(
                static fn(array $r): string => $r['table'] . '(' . implode(', ', $r['cols']) . '): ' . $r['note'],
                array_values(array_filter($inspect, static fn(array $r): bool => $r['state'] === 'skipped'))
            );
            $msg .= ", {$c['skipped']} atlandı (" . implode('; ', $skipped) . ')';
        }
        if ($errors) {
            $msg .= '. Hata: ' . implode(' | ', $errors);
        }
        return $msg . '.';
    }
}
