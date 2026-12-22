<?php
/**
 * TermRolloverController — Dönem Geçiş Sihirbazı (Yıl Sonu Devir)
 *
 *   GET  /panel/admin/donem/{id}/devir            → sihirbaz ({id} = HEDEF dönem)
 *   POST /panel/admin/donem/{id}/devir/subeler    → 1. adım: şubeleri yeni döneme kopyala
 *   POST /panel/admin/donem/{id}/devir/ogrenciler → 2. adım: öğrencileri yeni döneme aktar / 12. sınıfı mezun yap
 *
 * Güvenlik/veri ilkeleri
 *  - Her yazma ucu CSRF + rol denetimli, transaction içindedir ve idempotenttir (zaten hedef dönemde kaydı
 *    olan öğrenci tekrar aktarılmaz; aynı adlı şube tekrar açılmaz).
 *  - Kaynak dönem kayıtları silinmez; yalnızca (isteğe bağlı) left_at ile kapatılır — arşiv görünümü korunur.
 *  - Öğrenci listesi sunucu tarafında yeniden doğrulanır; formdaki ID'lere güvenilmez.
 */
class TermRolloverController extends PanelController
{
    // ────────────────────────────────────────────────────────────────
    // SİHİRBAZ SAYFASI
    // ────────────────────────────────────────────────────────────────
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_read');
        PermissionCatalog::requireNew('settings_rollover');
        $db = Database::getInstance()->getConnection();

        $target = $this->requireTerm((int) ($params['id'] ?? 0));
        $source = $this->resolveSource($db, $target, (int) $this->query('kaynak', 0));

        $bump    = $this->query('seviye', '1') !== '0';
        $policy  = $this->query('mezun', 'mezun') === 'pasif' ? 'pasif' : 'mezun';
        $closeOld = $this->query('kapat', '') === '' ? (strtotime((string) ($source['end_date'] ?? 'now')) < time())
                                                      : $this->query('kapat') === '1';

        $classPlan = [];
        $students  = [];
        if ($source) {
            $classPlan = $this->buildClassPlan($db, $source, $target, $bump);
            $students  = $this->buildStudentPlan($db, $source, $target, $bump, $policy);
        }

        $this->view('admin/term_rollover', [
            'page_title' => 'Dönem Geçiş Sihirbazı',
            'target'     => $target,
            'source'     => $source,
            'terms'      => TermController::allTerms(),
            'bump'       => $bump,
            'policy'     => $policy,
            'closeOld'   => $closeOld,
            'classPlan'  => $classPlan,
            'students'   => $students,
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // 1. ADIM — ŞUBE KOPYALA
    // ────────────────────────────────────────────────────────────────
    public function copyClasses(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_read');
        PermissionCatalog::requireNew('settings_rollover');
        Auth::requirePermission('classes_create');
        CSRF::verifyOrFail();
        $db = Database::getInstance()->getConnection();

        $target = $this->requireTerm((int) ($params['id'] ?? 0));
        $source = $this->resolveSource($db, $target, (int) ($_POST['kaynak'] ?? 0));
        $back   = $this->wizardUrl($target, $source, $_POST);

        if (!$source) {
            $this->flash('error', 'Kaynak dönem seçilmedi.');
            $this->redirect($back);
        }

        $bump     = ($_POST['seviye'] ?? '1') !== '0';
        $selected = array_flip(array_map('intval', (array) ($_POST['class_ids'] ?? [])));
        $plan     = $this->buildClassPlan($db, $source, $target, $bump);

        $targetYear = TermController::academicYearFromName((string) $target['name']);
        if ($targetYear === null) {
            $y = (int) date('Y');
            $targetYear = $y . '-' . ($y + 1);
        }

        $created = 0;
        $db->beginTransaction();
        try {
            $ins = $db->prepare("
                INSERT INTO classes (name, academic_year, capacity, is_active, created_at)
                VALUES (?, ?, ?, 1, NOW())
            ");
            foreach ($plan as $row) {
                if (!$row['copyable'] || !isset($selected[$row['id']])) {
                    continue;
                }
                $ins->execute([$row['target_name'], $targetYear, (int) $row['capacity']]);
                TermIsolation::stamp($db, 'classes', (int) $db->lastInsertId(), (int) $target['id']);
                $created++;
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('TermRollover::copyClasses: ' . $e->getMessage());
            $this->flash('error', 'Şubeler kopyalanamadı: ' . $e->getMessage());
            $this->redirect($back);
        }

        if (class_exists('AuditService')) {
            AuditService::log('TERM_ROLLOVER_CLASSES', 'terms', 'term', (int) $target['id'], null, [
                'source_term_id' => (int) $source['id'],
                'created'        => $created,
                'bump_grade'     => $bump,
            ]);
        }
        $this->flash($created > 0 ? 'success' : 'info', $created > 0
            ? "{$created} şube '{$target['name']}' dönemine kopyalandı."
            : 'Kopyalanacak yeni şube bulunamadı (seçili şubeler zaten mevcut olabilir).');
        $this->redirect($back);
    }

    // ────────────────────────────────────────────────────────────────
    // 2. ADIM — ÖĞRENCİ AKTAR / MEZUN
    // ────────────────────────────────────────────────────────────────
    public function carryStudents(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici']);
        Auth::requirePermission('settings_read');
        PermissionCatalog::requireNew('settings_rollover');
        Auth::requirePermission('students_update');
        CSRF::verifyOrFail();
        $db = Database::getInstance()->getConnection();

        $target = $this->requireTerm((int) ($params['id'] ?? 0));
        $source = $this->resolveSource($db, $target, (int) ($_POST['kaynak'] ?? 0));
        $back   = $this->wizardUrl($target, $source, $_POST);

        if (!$source) {
            $this->flash('error', 'Kaynak dönem seçilmedi.');
            $this->redirect($back);
        }

        $bump     = ($_POST['seviye'] ?? '1') !== '0';
        $policy   = ($_POST['mezun'] ?? 'mezun') === 'pasif' ? 'pasif' : 'mezun';
        $closeOld = ($_POST['kapat'] ?? '0') === '1';
        $selected = array_flip(array_map('intval', (array) ($_POST['student_ids'] ?? [])));

        if (!$selected) {
            $this->flash('error', 'Aktarılacak öğrenci seçilmedi.');
            $this->redirect($back);
        }

        // Seçim sunucuda yeniden doğrulanır: yalnızca kaynak dönemde kaydı olup hedefte olmayan öğrenciler
        $plan = array_values(array_filter(
            $this->buildStudentPlan($db, $source, $target, $bump, $policy),
            static fn(array $s): bool => isset($selected[$s['id']])
        ));

        $stats = ['carried' => 0, 'no_class' => 0, 'graduated' => 0, 'deactivated' => 0, 'skipped' => 0];
        $closeDate = strtotime((string) $source['end_date']) < time() ? (string) $source['end_date'] : date('Y-m-d');

        $db->beginTransaction();
        try {
            $has = $db->prepare("SELECT 1 FROM class_enrollments WHERE student_id = ? AND term_id = ? LIMIT 1");
            $ins = $db->prepare("
                INSERT INTO class_enrollments (student_id, class_id, term_id, enrolled_at)
                VALUES (?, ?, ?, CURDATE())
            ");
            $close = $db->prepare("
                UPDATE class_enrollments SET left_at = ?
                WHERE student_id = ? AND term_id = ? AND left_at IS NULL
            ");
            $setGrade  = $db->prepare("UPDATE student_profiles SET school_grade = ? WHERE user_id = ?");
            $setStatus = $db->prepare("UPDATE users SET status = 'passive' WHERE id = ? AND role_id = " . Roles::student() . "");

            foreach ($plan as $s) {
                $d = $s['decision'];

                if ($d['carry']) {
                    $has->execute([$s['id'], (int) $target['id']]);
                    if ($has->fetchColumn()) {
                        $stats['skipped']++;
                        continue;
                    }
                    $ins->execute([$s['id'], $s['target_class_id'], (int) $target['id']]);
                    $stats['carried']++;
                    if ($s['target_class_id'] === null) {
                        $stats['no_class']++;
                    }
                }

                if ($d['new_grade'] !== null && $d['new_grade'] !== '' && $d['new_grade'] !== $s['school_grade']) {
                    $setGrade->execute([$d['new_grade'], $s['id']]);
                }
                if ($d['graduate']) {
                    $stats['graduated']++;
                }
                if ($d['deactivate']) {
                    $setStatus->execute([$s['id']]);
                    $stats['deactivated']++;
                }
                if ($closeOld || $d['deactivate']) {
                    $close->execute([$closeDate, $s['id'], (int) $source['id']]);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('TermRollover::carryStudents: ' . $e->getMessage());
            $this->flash('error', 'Öğrenci aktarımı yarım kaldı ve geri alındı: ' . $e->getMessage());
            $this->redirect($back);
        }

        if (class_exists('AuditService')) {
            AuditService::log('TERM_ROLLOVER_STUDENTS', 'terms', 'term', (int) $target['id'], null, [
                'source_term_id' => (int) $source['id'],
                'bump_grade'     => $bump,
                'final_policy'   => $policy,
                'close_old'      => $closeOld,
            ] + $stats);
        }

        $msg = "{$stats['carried']} öğrenci '{$target['name']}' dönemine aktarıldı";
        if ($stats['no_class'] > 0) {
            $msg .= " ({$stats['no_class']} öğrenci için hedef şube bulunamadı; şubesiz dönem kaydı açıldı)";
        }
        if ($stats['graduated'] > 0) {
            $msg .= ", {$stats['graduated']} öğrenci Mezun olarak işaretlendi";
        }
        if ($stats['deactivated'] > 0) {
            $msg .= ", {$stats['deactivated']} mezun öğrenci pasife alındı";
        }
        if ($stats['skipped'] > 0) {
            $msg .= ", {$stats['skipped']} öğrenci zaten hedef dönemde kayıtlı olduğundan atlandı";
        }
        $this->flash('success', $msg . '.');
        $this->redirect($back);
    }

    // ────────────────────────────────────────────────────────────────
    // YARDIMCILAR
    // ────────────────────────────────────────────────────────────────

    private function requireTerm(int $id): array
    {
        $t = TermController::termById($id);
        if (!$t) {
            $this->flash('error', 'Dönem bulunamadı.');
            $this->redirect('/panel/admin/donemler');
        }
        return $t;
    }

    /** Kaynak dönem: istekte verilen geçerli dönem; yoksa hedeften hemen önceki dönem; yoksa null. */
    private function resolveSource(\PDO $db, array $target, int $requested): ?array
    {
        if ($requested > 0 && $requested !== (int) $target['id']) {
            $t = TermController::termById($requested);
            if ($t) {
                return $t;
            }
        }
        $best = null;
        foreach (TermController::allTerms() as $t) {
            if ((int) $t['id'] === (int) $target['id'] || $t['start_date'] >= $target['start_date']) {
                continue;
            }
            if ($best === null || $t['start_date'] > $best['start_date']) {
                $best = $t;
            }
        }
        return $best;
    }

    private function wizardUrl(array $target, ?array $source, array $in): string
    {
        $q = ['seviye' => ($in['seviye'] ?? '1') === '0' ? '0' : '1'];
        if ($source) {
            $q['kaynak'] = (int) $source['id'];
        }
        if (($in['mezun'] ?? '') === 'pasif') {
            $q['mezun'] = 'pasif';
        }
        if (isset($in['kapat'])) {
            $q['kapat'] = $in['kapat'] === '1' ? '1' : '0';
        }
        return '/panel/admin/donem/' . (int) $target['id'] . '/devir?' . http_build_query($q);
    }

    /** Bir dönemin aktif şubeleri (term_id; kolon/backfill yoksa academic_year). */
    private function classesOfTerm(\PDO $db, array $term): array
    {
        [$frag, $binds] = TermIsolation::classScope(
            $db, 'classes', 'c', (int) $term['id'], TermController::academicYearFromName((string) $term['name'])
        );
        $stmt = $db->prepare("SELECT c.id, c.name, c.capacity FROM classes c WHERE c.is_active = 1 {$frag} ORDER BY c.name");
        $stmt->execute($binds);
        return $stmt->fetchAll();
    }

    /**
     * 1. adım planı: kaynak şubeler ve hedefteki karşılıkları.
     * @return array<int,array{id:int,name:string,capacity:int,target_name:?string,exists:bool,copyable:bool,reason:string}>
     */
    private function buildClassPlan(\PDO $db, array $source, array $target, bool $bump): array
    {
        $targetNames = [];
        foreach ($this->classesOfTerm($db, $target) as $c) {
            $targetNames[mb_strtolower((string) $c['name'])] = true;
        }

        $plan = [];
        foreach ($this->classesOfTerm($db, $source) as $c) {
            $tn = TermRollover::targetClassName((string) $c['name'], $bump);
            $row = [
                'id' => (int) $c['id'], 'name' => (string) $c['name'], 'capacity' => (int) $c['capacity'],
                'target_name' => $tn, 'exists' => false, 'copyable' => false, 'reason' => '',
            ];
            if ($tn === null) {
                $row['reason'] = '12. sınıf şubesi — yeni dönemde açılmaz (öğrenciler mezun olur)';
            } elseif (isset($targetNames[mb_strtolower($tn)])) {
                $row['exists'] = true;
                $row['reason'] = 'Hedef dönemde zaten var';
            } else {
                $row['copyable'] = true;
            }
            $plan[] = $row;
        }
        return $plan;
    }

    /**
     * 2. adım planı: kaynak dönemde kaydı olup hedef dönemde olmayan aktif öğrenciler, devir kararı ve devreden borç.
     * @return array<int,array<string,mixed>>
     */
    private function buildStudentPlan(\PDO $db, array $source, array $target, bool $bump, string $policy): array
    {
        $stmt = $db->prepare("
            SELECT u.id, u.first_name, u.last_name, sp.student_number, sp.school_grade,
                   ce.class_id, c.name AS class_name
            FROM users u
            JOIN class_enrollments ce ON ce.id = (
                SELECT ce2.id FROM class_enrollments ce2
                WHERE ce2.student_id = u.id AND ce2.term_id = :src
                ORDER BY (ce2.left_at IS NULL) DESC, ce2.id DESC LIMIT 1
            )
            LEFT JOIN classes c ON c.id = ce.class_id
            LEFT JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.role_id = " . Roles::student() . " AND u.status = 'active'
              AND NOT EXISTS (
                  SELECT 1 FROM class_enrollments ce3
                  WHERE ce3.student_id = u.id AND ce3.term_id = :tgt
              )
            ORDER BY c.name, u.first_name, u.last_name
        ");
        $stmt->execute([':src' => (int) $source['id'], ':tgt' => (int) $target['id']]);
        $rows = $stmt->fetchAll();
        if (!$rows) {
            return [];
        }

        $targetClassByName = [];
        foreach ($this->classesOfTerm($db, $target) as $c) {
            $targetClassByName[mb_strtolower((string) $c['name'])] = (int) $c['id'];
        }

        // Devreden borç (tek sorgu): hedef dönem dışındaki ödenmemiş taksitler
        $debt = [];
        $ids  = array_map(static fn(array $r): int => (int) $r['id'], $rows);
        $in   = implode(',', array_fill(0, count($ids), '?'));
        $dStmt = $db->prepare("
            SELECT i.student_id, COALESCE(SUM(GREATEST(0, i.amount - COALESCE(i.paid_amount, 0))), 0) AS remaining
            FROM installments i
            JOIN contracts ct ON ct.id = i.contract_id
            WHERE i.student_id IN ({$in})
              AND ct.status <> 'cancelled'
              AND i.status IN ('pending', 'overdue', 'partial')
              AND (ct.term_id IS NULL OR ct.term_id <> ?)
            GROUP BY i.student_id
        ");
        $dStmt->execute(array_merge($ids, [(int) $target['id']]));
        foreach ($dStmt->fetchAll() as $d) {
            $debt[(int) $d['student_id']] = round((float) $d['remaining'], 2);
        }

        $out = [];
        foreach ($rows as $r) {
            $decision = TermRollover::decide($r['school_grade'] ?? null, $bump, $policy);
            $targetName = $r['class_name'] !== null ? TermRollover::targetClassName((string) $r['class_name'], $bump) : null;
            $targetClassId = null;
            if ($decision['carry'] && $targetName !== null) {
                $targetClassId = $targetClassByName[mb_strtolower($targetName)] ?? null;
            }
            $out[] = [
                'id'              => (int) $r['id'],
                'name'            => trim($r['first_name'] . ' ' . $r['last_name']),
                'student_number'  => (string) ($r['student_number'] ?? ''),
                'school_grade'    => $r['school_grade'] ?? null,
                'class_name'      => (string) ($r['class_name'] ?? ''),
                'target_name'     => $targetName,
                'target_class_id' => $targetClassId,
                'decision'        => $decision,
                'debt'            => $debt[(int) $r['id']] ?? 0.0,
            ];
        }
        return $out;
    }
}
