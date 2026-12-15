<?php
/**
 * DersProgramiController — Ders Programı modülü (1. aşama: temel ve tanımlar)
 *
 * Tek sayfa: menü ekranı + pencereler (Ayarlar, Dersler, Sınıflar, Öğretmenler,
 * Günlük Ders Sayıları, Günler ve Saatler, İşlem geçmişi). Pencereler
 * assets/panel/js/ders-programi.js ile çizilir; her değişiklik /islem ucuna gider,
 * işlem geçmişine (geri al / yinele) yazılır ve güncel veri geri döner.
 *
 * Mevcut tek tek ders girişi ekranı (/panel/program, ScheduleController) değişmeden durur.
 *
 * Routes:
 *   GET  /panel/ders-programi          → index()  (menü + pencereler; veri sayfaya gömülü)
 *   GET  /panel/ders-programi/veri     → veri()   (güncel veri, JSON)
 *   POST /panel/ders-programi/islem    → islem()  (değişiklik / geri al / yinele, JSON)
 *   POST /panel/ders-programi/nabiz    → nabiz()  («şu an düzenliyor» işareti, JSON)
 */
class DersProgramiController extends PanelController
{
    /**
     * Menü ekranındaki 11 düğme, 3 satır. stage: hangi aşamada çalışır hâle gelir;
     * stage ≤ STAGE olan düğme pencere açar, ötekiler «N. aşamada gelecek» der.
     */
    public const STAGE = 2;

    public const SECTIONS = [
        'tanimlar' => [
            'title' => 'Tanımlar',
            'items' => [
                'dersler'              => ['title' => 'Dersler',              'lines' => ['Dersler'],                        'icon' => 'book',    'tone' => 'blue',   'stage' => 1, 'key' => 'F2'],
                'siniflar'             => ['title' => 'Sınıflar',             'lines' => ['Sınıflar'],                       'icon' => 'group',   'tone' => 'green',  'stage' => 1, 'key' => ''],
                'ogretmenler'          => ['title' => 'Öğretmenler',          'lines' => ['Öğretmenler'],                    'icon' => 'teacher', 'tone' => 'purple', 'stage' => 1, 'key' => ''],
                'gunluk-ders-sayilari' => ['title' => 'Günlük Ders Sayıları', 'lines' => ['Günlük', 'Ders Sayıları'],        'icon' => 'clock',   'tone' => 'amber',  'stage' => 1, 'key' => ''],
            ],
        ],
        'dagitim' => [
            'title' => 'Dağıtım ve program',
            'items' => [
                'siniflarda-okutulan-dersler' => ['title' => 'Sınıflarda Okutulan Dersler', 'lines' => ['Sınıflarda', 'Okutulan Dersler'], 'icon' => 'board',  'tone' => 'cyan',   'stage' => 2, 'key' => ''],
                'ogretmenlere-ders-atanmasi'  => ['title' => 'Öğretmenlere Ders Atanması',  'lines' => ['Öğretmenlere', 'Ders Atanması'],  'icon' => 'assign', 'tone' => 'blue',   'stage' => 2, 'key' => ''],
                'ogretmen-programlari'        => ['title' => 'Öğretmenlerin Ders Programı', 'lines' => ['Öğretmenlerin', 'Ders Programı'], 'icon' => 'tgrid',  'tone' => 'green',  'stage' => 3, 'key' => ''],
                'sinif-programlari'           => ['title' => 'Sınıfların Ders Programı',    'lines' => ['Sınıfların', 'Ders Programı'],    'icon' => 'grid',   'tone' => 'amber',  'stage' => 3, 'key' => ''],
            ],
        ],
        'araclar' => [
            'title' => 'Araçlar',
            'items' => [
                'yeni-tablo'   => ['title' => 'Yeni Tablo Oluşturulması', 'lines' => ['Yeni Tablo', 'Oluşturulması'], 'icon' => 'newtable', 'tone' => 'red',    'stage' => 3, 'key' => ''],
                'bilgi-panosu' => ['title' => 'Bilgi Panosu',             'lines' => ['Bilgi Panosu'],                 'icon' => 'pin',      'tone' => 'purple', 'stage' => 6, 'key' => ''],
                'yedekleme'    => ['title' => 'Yedekleme',                'lines' => ['Yedekleme'],                    'icon' => 'backup',   'tone' => 'cyan',   'stage' => 5, 'key' => ''],
            ],
        ],
    ];

    /** Kendi çizdiğimiz çizgi simgeler (24×24, stroke = currentColor). */
    public const ICONS = [
        'book'     => '<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 21.5A2.5 2.5 0 0 1 6.5 19H20v3H6.5"/><line x1="9" y1="7" x2="16" y2="7"/><line x1="9" y1="11" x2="14" y2="11"/>',
        'group'    => '<circle cx="12" cy="7" r="3"/><circle cx="5" cy="10" r="2.2"/><circle cx="19" cy="10" r="2.2"/><path d="M6.5 21v-2a5.5 5.5 0 0 1 11 0v2"/><path d="M1.5 20v-1a3.5 3.5 0 0 1 4.5-3.3"/><path d="M22.5 20v-1a3.5 3.5 0 0 0-4.5-3.3"/>',
        'teacher'  => '<circle cx="8" cy="7" r="3"/><path d="M3 21v-3a5 5 0 0 1 10 0v3"/><rect x="14" y="3" width="8" height="6" rx="1"/><line x1="11" y1="11" x2="15" y2="8"/>',
        'clock'    => '<rect x="3" y="4" width="18" height="17" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="16" y1="2" x2="16" y2="6"/><polyline points="12 12 12 15 14.5 16.5"/>',
        'board'    => '<rect x="2" y="3" width="20" height="13" rx="1.5"/><line x1="12" y1="16" x2="12" y2="21"/><line x1="8" y1="21" x2="16" y2="21"/><path d="M6 12l3-4 3 3 4-5"/>',
        'assign'   => '<circle cx="7" cy="7" r="3"/><path d="M2 20v-2a5 5 0 0 1 9-3"/><rect x="13" y="11" width="9" height="10" rx="1"/><line x1="15.5" y1="14.5" x2="19.5" y2="14.5"/><line x1="15.5" y1="17.5" x2="18" y2="17.5"/>',
        'tgrid'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="9" x2="9" y2="21"/><circle cx="15" cy="14" r="2"/><path d="M12 20a3 3 0 0 1 6 0"/>',
        'grid'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="9" y1="3" x2="9" y2="21"/><line x1="15" y1="3" x2="15" y2="21"/>',
        'newtable' => '<rect x="3" y="3" width="13" height="13" rx="1.5"/><line x1="3" y1="8" x2="16" y2="8"/><line x1="8" y1="3" x2="8" y2="16"/><circle cx="18" cy="18" r="4"/><line x1="18" y1="16" x2="18" y2="20"/><line x1="16" y1="18" x2="20" y2="18"/>',
        'pin'      => '<rect x="2" y="4" width="20" height="16" rx="1.5"/><rect x="5" y="7" width="6" height="4"/><rect x="13" y="7" width="6" height="6"/><rect x="5" y="13" width="6" height="4"/>',
        'backup'   => '<path d="M18 10h-1.3A6 6 0 1 0 6 15h12a4 4 0 0 0 0-8"/><polyline points="9 13 12 10 15 13"/><line x1="12" y1="10" x2="12" y2="19"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'undo'     => '<polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/>',
        'redo'     => '<polyline points="15 14 20 9 15 4"/><path d="M4 20v-7a4 4 0 0 1 4-4h12"/>',
        'history'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><polyline points="3 3 3 8 8 8"/><polyline points="12 7 12 12 15 14"/>',
        'bell'     => '<rect x="3" y="4" width="18" height="17" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/>',
    ];

    /** Kimler girer: yönetim personeli (özel roller base_role ile geçer). */
    private const ROLES = ['admin', 'yonetici'];

    public static function icon(string $name, int $size = 24): string
    {
        $path = self::ICONS[$name] ?? self::ICONS['grid'];
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
             . ' stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
    }

    // ────────────────────────────────────────────────────────────────
    // SAYFA
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        $db = Database::getInstance()->getConnection();

        $base = [
            'page_title'  => 'Ders Programı',
            'sections'    => self::SECTIONS,
            'institution' => $this->institutionName(),
            'extra_css'   => $this->extraCss(),
        ];

        if (!DersProgrami::ready($db)) {
            $this->view('ders_programi/kurulum', $base + ['reason' => 'migration', 'isAdmin' => Auth::role() === 'admin']);
            return;
        }
        Auth::requirePermission('dp_read');

        $termId = TermController::activeTermId();
        if ($termId === null) {
            $this->view('ders_programi/kurulum', $base + ['reason' => 'term', 'isAdmin' => Auth::role() === 'admin']);
            return;
        }

        try {
            $payload = $this->payload($db, $termId, true);
        } catch (\Throwable $e) {
            $detail = $this->errorDetail($e, 'ders_programi_index');
            $this->view('ders_programi/kurulum', $base + ['reason' => 'error', 'detail' => $detail, 'isAdmin' => Auth::role() === 'admin']);
            return;
        }

        $this->view('ders_programi/menu', $base + [
            'boot'     => $payload,
            'extra_js' => $this->extraJs(),
        ]);
    }

    /** GET: güncel veri. */
    public function veri(array $params = []): void
    {
        $db = $this->guardJson();
        $termId = $this->termOrFail();
        $this->json(['success' => true, 'data' => $this->payload($db, $termId, false)]);
    }

    /** POST: «şu an düzenliyor» işareti (dakikada bir). */
    public function nabiz(array $params = []): void
    {
        $db = $this->guardJson();
        CSRF::verifyOrFail();
        $termId = $this->termOrFail();
        $table  = DersProgrami::table($db, $termId);
        $uid    = (int) Auth::id();
        $other  = DersProgrami::otherEditor($db, $table, $uid);
        if (Auth::can('dp_update')) {
            DersProgrami::touchPresence($db, (int) $table['id'], $uid);
        }
        $this->json(['success' => true, 'rev' => (int) $table['rev'], 'editor' => $other]);
    }

    // ────────────────────────────────────────────────────────────────
    // DEĞİŞİKLİK UCU
    // ────────────────────────────────────────────────────────────────

    /** İşlem adı → metot. */
    private const OPS = [
        'ayarlar'        => 'opSettings',
        'ders_kaydet'    => 'opCourseSave',
        'ders_sil'       => 'opCourseRemove',
        'ders_geri'      => 'opCourseRestore',
        'sinif_kaydet'   => 'opClassSave',
        'sinif_sil'      => 'opClassRemove',
        'sinif_geri'     => 'opClassRestore',
        'sinif_sira'     => 'opClassMove',
        'ogretmen_kaydet'=> 'opTeacherSave',
        'ogretmen_sil'   => 'opTeacherRemove',
        'ogretmen_geri'  => 'opTeacherRestore',
        'ogretmen_sira'  => 'opTeacherMove',
        'gunler_kaydet'  => 'opClassDays',
        'saatler_kaydet' => 'opPeriods',
        'ders_ver'          => 'opLessonAdd',
        'ders_satir_kaydet' => 'opLessonSave',
        'ders_cikar'        => 'opLessonRemove',
        'ders_kopyala'      => 'opLessonCopy',
        'ortak_birlestir'   => 'opGroupMerge',
        'ortak_coz'         => 'opGroupSplit',
        'ogretmen_ver'      => 'opAssign',
        'ogretmen_birak'    => 'opUnassign',
        'atama_bicimi'      => 'opAssignMode',
    ];

    public function islem(array $params = []): void
    {
        $db = $this->guardJson();
        CSRF::verifyOrFail();
        if (!Auth::can('dp_update')) {
            $this->jsonError('Ders programını düzenleme yetkiniz yok.', 403);
        }
        $termId = $this->termOrFail();
        $op     = (string) ($_POST['op'] ?? '');
        $rev    = isset($_POST['rev']) && $_POST['rev'] !== '' ? (int) $_POST['rev'] : null;
        $uid    = (int) Auth::id();

        $history = in_array($op, ['geri_al', 'yinele', 'geri_don'], true);
        if (!$history && !isset(self::OPS[$op])) {
            $this->jsonError('Bilinmeyen işlem.', 400);
        }

        $table = DersProgrami::table($db, $termId);
        $tid   = (int) $table['id'];
        $result = ['message' => 'Değişiklik yok.', 'select' => null];

        try {
            $db->beginTransaction();
            DersProgrami::lockRev($db, $tid, $rev);
            $table = $this->tableRow($db, $tid);

            if ($history) {
                $result = $this->historyOp($db, $tid, $op);
                DersProgrami::bumpRev($db, $tid, $uid);
            } else {
                $ops = [];
                $method = self::OPS[$op];
                $r = $this->{$method}($db, $table, $termId, $ops);
                if ($ops) {
                    DersProgrami::record($db, $tid, $uid, $r['label'], $ops);
                    DersProgrami::bumpRev($db, $tid, $uid);
                    $result = ['message' => $r['message'], 'select' => $r['select'] ?? null];
                } else {
                    $result = ['message' => 'Değişiklik yok.', 'select' => $r['select'] ?? null];
                }
                foreach ($r['audit'] ?? [] as $a) {
                    AuditService::log(...$a);
                }
            }
            $db->commit();
        } catch (DersProgramiStale $e) {
            $this->rollback($db);
            $this->jsonError('Program bu arada başka bir kullanıcı tarafından değiştirildi. Ekran yenilendi; değişikliğinizi yeniden yapın.', 409, [
                'data' => $this->payload($db, $termId, false),
            ]);
        } catch (DersProgramiInput $e) {
            $this->rollback($db);
            $this->jsonError($e->getMessage(), 422, ['field' => $e->field]);
        } catch (\Throwable $e) {
            $this->rollback($db);
            $msg = $history ? 'Bu adım geri alınamadı; program değişmedi.' : 'Değişiklik kaydedilemedi; program değişmedi.';
            $this->jsonError($msg . $this->errorDetail($e, 'ders_programi_islem'), 500);
        }

        $this->json([
            'success' => true,
            'message' => $result['message'],
            'select'  => $result['select'],
            'data'    => $this->payload($db, $termId, false),
        ]);
    }

    private function historyOp(\PDO $db, int $tid, string $op): array
    {
        if ($op === 'geri_al') {
            $label = DersProgrami::undo($db, $tid);
            if ($label === null) {
                throw new DersProgramiInput('Geri alınacak adım yok.');
            }
            return ['message' => 'Geri alındı: ' . $label, 'select' => null];
        }
        if ($op === 'yinele') {
            $label = DersProgrami::redo($db, $tid);
            if ($label === null) {
                throw new DersProgramiInput('Yinelenecek adım yok.');
            }
            return ['message' => 'Yinelendi: ' . $label, 'select' => null];
        }
        $seq = (int) ($_POST['seq'] ?? 0);
        $st  = $db->prepare("SELECT COUNT(*) FROM dp_changes WHERE table_id = ? AND seq = ?");
        $st->execute([$tid, $seq]);
        if ($seq < 1 || !(int) $st->fetchColumn()) {
            throw new DersProgramiInput('Bu adım işlem geçmişinde yok.');
        }
        $n = DersProgrami::goTo($db, $tid, $seq);
        if ($n === 0) {
            throw new DersProgramiInput('Program zaten bu adımda.');
        }
        return ['message' => "{$seq}. adıma dönüldü ({$n} adım).", 'select' => null];
    }

    // ── Ayarlar ─────────────────────────────────────────────────────

    private function opSettings(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $day    = $this->intField('day_count', 1, DersProgrami::MAX_DAYS, 'Haftadaki gün sayısı');
        $period = $this->intField('period_count', 1, DersProgrami::MAX_PERIODS, 'Gündeki ders saati sayısı');
        $short  = $this->intField('short_len', DersProgrami::MIN_SHORTLEN, DersProgrami::MAX_SHORTLEN, 'Kısa ad uzunluğu');
        $mode   = (string) ($_POST['assign_mode'] ?? 'ders') === 'sinif' ? 'sinif' : 'ders';
        $lesson = $this->intField('lesson_minutes', DersProgrami::MIN_LESSON, DersProgrami::MAX_LESSON, 'Ders süresi');
        $tid    = (int) $table['id'];

        DersProgrami::set($db, 'dp_tables', ['id' => $tid], [
            'day_count' => $day, 'period_count' => $period, 'short_len' => $short, 'assign_mode' => $mode,
            'lesson_minutes' => $lesson,
        ], $ops);

        $msg = 'Ayarlar kaydedildi.';
        if ($lesson !== (int) ($table['lesson_minutes'] ?? DersProgrami::DEFAULT_LESSON)) {
            // Ders süresi değişince bitiş saatleri yeni süreyle yeniden yazılır (aynı adımda; geri alınabilir).
            $st = $db->prepare("SELECT id, no, start_time FROM dp_periods WHERE table_id = ? AND kind = 'saat'");
            $st->execute([$tid]);
            $rows = [];
            $starts = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $no = (int) $r['no'];
                $rows[$no] = (int) $r['id'];
                $starts[$no] = DersProgrami::normTime(substr((string) ($r['start_time'] ?? ''), 0, 5)) ?? '';
            }
            foreach (DersProgrami::fillEnds($starts, $lesson) as $no => $end) {
                DersProgrami::set($db, 'dp_periods', ['id' => $rows[$no]], ['end_time' => $end !== '' ? $end : null], $ops);
            }
            $msg = "Ayarlar kaydedildi; bitiş saatleri {$lesson} dakikalık derse göre güncellendi.";
        }
        return ['label' => 'Ayarlar değiştirildi', 'message' => $msg];
    }

    // ── Dersler ─────────────────────────────────────────────────────

    private function opCourseSave(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid  = (int) $table['id'];
        $id   = (int) ($_POST['id'] ?? 0);
        $name = $this->textField('name', 100, 'Dersin adı', true);
        $code = $this->textField('code', 20, 'Kısa adı', true);
        $code = (string) preg_replace('/\s+/u', '', $code);
        $hours = $this->intField('hours', 0, DersProgrami::MAX_HOURS, 'Haftalık ders saati');
        $group = $this->textField('group', 40, 'Grubu', false);
        $pat   = DersProgrami::parsePattern((string) ($_POST['pattern'] ?? ''), $hours, (int) $table['period_count']);
        if (!$pat['ok']) {
            throw new DersProgramiInput((string) $pat['error'], 'pattern');
        }

        $current = null;
        if ($id > 0) {
            $st = $db->prepare("SELECT c.id, c.name, c.code FROM dp_courses d JOIN courses c ON c.id = d.course_id WHERE d.table_id = ? AND c.id = ?");
            $st->execute([$tid, $id]);
            $current = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$current) {
                throw new DersProgramiInput('Ders bulunamadı.');
            }
        }

        // Ad tekrarı (Türkçe harf duyarsız): yalnız yeni derste ya da ad değişince denetlenir;
        // eski kayıtlarda aynı adlı dersler olabilir, onların öteki alanları yine düzenlenir.
        // Kısa ad tekrar edebilir (ör. BİYO, BİYO 1, BİYO 2 dersleri «BİYO»).
        $nameChanged = !$current || DersProgrami::key((string) $current['name']) !== DersProgrami::key($name);
        if ($nameChanged) {
            $all = $db->query("SELECT id, name FROM courses")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($all as $c) {
                if ((int) $c['id'] !== $id && DersProgrami::key((string) $c['name']) === DersProgrami::key($name)) {
                    throw new DersProgramiInput('Bu adla bir ders zaten var' . $this->removedHint($db, $tid, 'dp_courses', 'course_id', (int) $c['id']), 'name');
                }
            }
        }
        $codeChanged = !$current || DersProgrami::key((string) $current['code']) !== DersProgrami::key($code);
        if ($codeChanged && mb_strlen($code) > (int) $table['short_len']) {
            throw new DersProgramiInput('Kısa ad en çok ' . (int) $table['short_len'] . ' karakter olur (Ayarlar).', 'code');
        }

        $fields = [
            'name' => $name, 'code' => $code, 'weekly_hours' => $hours,
            'placement_pattern' => $pat['value'] !== '' ? $pat['value'] : null,
            'group_name' => $group !== '' ? $group : null,
        ];

        if ($current) {
            DersProgrami::set($db, 'courses', ['id' => $id], $fields, $ops);
            return ['label' => 'Ders düzenlendi: ' . $name, 'message' => 'Ders kaydedildi.', 'select' => $id];
        }

        $count = (int) $db->query("SELECT COUNT(*) FROM courses")->fetchColumn();
        $color = DersProgrami::COURSE_COLORS[$count % count(DersProgrami::COURSE_COLORS)];
        $db->prepare("
            INSERT INTO courses (name, code, color_hex, weekly_hours, is_active, placement_pattern, group_name)
            VALUES (?, ?, ?, ?, 1, ?, ?)
        ")->execute([$name, $code, $color, $hours, $fields['placement_pattern'], $fields['group_name']]);
        $newId = (int) $db->lastInsertId();
        $dpId  = $this->insertHidden($db, 'dp_courses', 'course_id', $tid, $newId);
        DersProgrami::set($db, 'dp_courses', ['id' => $dpId], ['removed' => 0], $ops);
        return [
            'label' => 'Ders eklendi: ' . $name, 'message' => 'Ders eklendi.', 'select' => $newId,
            'audit' => [['COURSE_CREATE', 'settings', 'course', $newId, null, ['name' => $name, 'code' => $code, 'weekly_hours' => $hours, 'kaynak' => 'ders_programi']]],
        ];
    }

    private function opCourseRemove(\PDO $db, array $table, int $termId, array &$ops): array
    {
        [$dpId, $name] = $this->dpRow($db, (int) $table['id'], 'dp_courses', 'course_id', 'courses', (int) ($_POST['id'] ?? 0), 'Ders');
        $st = $db->prepare("SELECT COUNT(*) FROM dp_lessons WHERE table_id = ? AND course_id = ?");
        $st->execute([(int) $table['id'], (int) $_POST['id']]);
        if ((int) $st->fetchColumn() > 0) {
            throw new DersProgramiInput('Bu ders sınıflarda okutuluyor; önce sınıflardan çıkarın.');
        }
        DersProgrami::set($db, 'dp_courses', ['id' => $dpId], ['removed' => 1], $ops);
        return ['label' => 'Ders programdan çıkarıldı: ' . $name, 'message' => 'Ders programdan çıkarıldı. Geri al ile geri getirebilirsiniz.'];
    }

    private function opCourseRestore(\PDO $db, array $table, int $termId, array &$ops): array
    {
        [$dpId, $name] = $this->dpRow($db, (int) $table['id'], 'dp_courses', 'course_id', 'courses', (int) ($_POST['id'] ?? 0), 'Ders');
        DersProgrami::set($db, 'dp_courses', ['id' => $dpId], ['removed' => 0], $ops);
        return ['label' => 'Ders programa geri alındı: ' . $name, 'message' => 'Ders programa geri alındı.', 'select' => (int) $_POST['id']];
    }

    // ── Sınıflar ────────────────────────────────────────────────────

    private function opClassSave(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid  = (int) $table['id'];
        $id   = (int) ($_POST['id'] ?? 0);
        $name = $this->textField('name', 50, 'Şube adı', true);

        $st = $db->prepare("SELECT c.id, c.name FROM dp_classes d JOIN classes c ON c.id = d.class_id WHERE d.table_id = ? AND c.is_active = 1");
        $st->execute([$tid]);
        $found = false;
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            if ((int) $c['id'] === $id) {
                $found = true;
                continue;
            }
            if (DersProgrami::key((string) $c['name']) === DersProgrami::key($name)) {
                throw new DersProgramiInput('Bu adla bir şube zaten var' . $this->removedHint($db, $tid, 'dp_classes', 'class_id', (int) $c['id']), 'name');
            }
        }

        if ($id > 0) {
            if (!$found) {
                throw new DersProgramiInput('Şube bulunamadı.');
            }
            DersProgrami::set($db, 'classes', ['id' => $id], ['name' => $name], $ops);
            return ['label' => 'Şube adı değişti: ' . $name, 'message' => 'Şube kaydedildi.', 'select' => $id];
        }

        $ay = TermController::academicYear($termId);
        if ($ay === null) {
            $y  = (int) date('Y');
            $ay = $y . '-' . ($y + 1);
        }
        $db->prepare("INSERT INTO classes (name, academic_year, capacity, is_active, created_at) VALUES (?, ?, 0, 1, NOW())")
           ->execute([$name, $ay]);
        $newId = (int) $db->lastInsertId();
        TermIsolation::stamp($db, 'classes', $newId, $termId);
        $dpId = $this->insertHidden($db, 'dp_classes', 'class_id', $tid, $newId);
        DersProgrami::set($db, 'dp_classes', ['id' => $dpId], ['removed' => 0], $ops);
        return [
            'label' => 'Şube eklendi: ' . $name, 'message' => 'Şube eklendi.', 'select' => $newId,
            'audit' => [['CLASS_CREATE', 'classes', 'class', $newId, null, ['name' => $name, 'kaynak' => 'ders_programi']]],
        ];
    }

    private function opClassRemove(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $id = (int) ($_POST['id'] ?? 0);
        [$dpId, $name] = $this->dpRow($db, (int) $table['id'], 'dp_classes', 'class_id', 'classes', $id, 'Şube');
        $st = $db->prepare("SELECT COUNT(*) FROM dp_lessons WHERE table_id = ? AND class_id = ?");
        $st->execute([(int) $table['id'], $id]);
        if ((int) $st->fetchColumn() > 0) {
            throw new DersProgramiInput('Bu şubeye ders verilmiş; önce dersleri çıkarın.');
        }
        DersProgrami::set($db, 'dp_classes', ['id' => $dpId], ['removed' => 1], $ops);
        return ['label' => 'Şube programdan çıkarıldı: ' . $name, 'message' => 'Şube programdan çıkarıldı. Geri al ile geri getirebilirsiniz.'];
    }

    private function opClassRestore(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $id = (int) ($_POST['id'] ?? 0);
        [$dpId, $name] = $this->dpRow($db, (int) $table['id'], 'dp_classes', 'class_id', 'classes', $id, 'Şube');
        $next = DersProgrami::nextOrder($db, 'dp_classes', (int) $table['id']);
        DersProgrami::set($db, 'dp_classes', ['id' => $dpId], ['removed' => 0, 'sort_order' => $next], $ops);
        return ['label' => 'Şube programa geri alındı: ' . $name, 'message' => 'Şube programa geri alındı.', 'select' => $id];
    }

    private function opClassMove(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $name = $this->move($db, (int) $table['id'], 'dp_classes', 'class_id', 'classes', 'name', $ops);
        return ['label' => 'Şube sırası değişti: ' . $name, 'message' => 'Sıra değişti.', 'select' => (int) $_POST['id']];
    }

    // ── Öğretmenler ─────────────────────────────────────────────────

    private function opTeacherSave(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid   = (int) $table['id'];
        $len   = (int) $table['short_len'];
        $id    = (int) ($_POST['id'] ?? 0);
        $full  = $this->textField('name', 100, 'Adı soyadı', true);
        [$first, $last] = TeacherAccounts::splitName($full);
        if ($last === '') {
            throw new DersProgramiInput('Adı ve soyadını birlikte yazın.', 'name');
        }
        $short = (string) preg_replace('/\s+/u', '', $this->textField('short_name', 20, 'Kısa adı', false));
        $branchIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['branches'] ?? [])))));
        $branchesOk = class_exists('TeacherAccounts') && TeacherAccounts::ready($db);
        if ($branchIds) {
            $in = implode(',', array_fill(0, count($branchIds), '?'));
            $st = $db->prepare("SELECT COUNT(*) FROM courses WHERE id IN ({$in})");
            $st->execute($branchIds);
            if ((int) $st->fetchColumn() !== count($branchIds)) {
                throw new DersProgramiInput('Seçilen branşlardan biri bulunamadı.', 'branches');
            }
        }

        if ($id > 0) {
            $st = $db->prepare("SELECT d.id AS dp_id, d.short_name, u.first_name, u.last_name FROM dp_teachers d JOIN users u ON u.id = d.user_id WHERE d.table_id = ? AND d.user_id = ?");
            $st->execute([$tid, $id]);
            $cur = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$cur) {
                throw new DersProgramiInput('Öğretmen bulunamadı.');
            }
            if ($short === '') {
                throw new DersProgramiInput('Kısa adı yazın.', 'short_name');
            }
            if (DersProgrami::key($short) !== DersProgrami::key((string) $cur['short_name']) && mb_strlen($short) > $len) {
                throw new DersProgramiInput("Kısa ad en çok {$len} karakter olur (Ayarlar).", 'short_name');
            }
            if (isset(DersProgrami::takenTeacherShorts($db, $tid, $id)[DersProgrami::key($short)])) {
                throw new DersProgramiInput("«{$short}» kısa adını başka bir öğretmen kullanıyor.", 'short_name');
            }
            if (DersProgrami::key($full) !== DersProgrami::key($cur['first_name'] . ' ' . $cur['last_name'])) {
                DersProgrami::set($db, 'users', ['id' => $id], ['first_name' => $first, 'last_name' => $last], $ops);
            }
            DersProgrami::set($db, 'dp_teachers', ['id' => (int) $cur['dp_id']], ['short_name' => $short], $ops);
            if ($branchesOk && isset($_POST['branches_sent'])) {
                $have = array_map('intval', array_keys(TeacherAccounts::branchesFor($db, [$id])[$id] ?? []));
                foreach (array_diff($have, $branchIds) as $cid) {
                    DersProgrami::set($db, 'teacher_branches', ['user_id' => $id, 'course_id' => (int) $cid], null, $ops);
                }
                foreach (array_diff($branchIds, $have) as $cid) {
                    DersProgrami::set($db, 'teacher_branches', ['user_id' => $id, 'course_id' => (int) $cid], [], $ops);
                }
            }
            return ['label' => 'Öğretmen düzenlendi: ' . $full, 'message' => 'Öğretmen kaydedildi.', 'select' => $id];
        }

        // Yeni öğretmen hesabı (Öğretmenler sayfasıyla aynı kurallar)
        if (!$branchesOk) {
            throw new DersProgramiInput('Yeni öğretmen eklemek için önce «Toplu Öğretmen» migrasyon kartı çalıştırılmalı.');
        }
        $phone = Phone::normalize((string) ($_POST['phone'] ?? ''));
        if ($phone === null) {
            throw new DersProgramiInput('Cep telefonunu 0 olmadan 10 rakam yazın (kullanıcı adı olur).', 'phone');
        }
        if (isset($this->takenPhones($db)[$phone])) {
            throw new DersProgramiInput('Bu telefon başka bir kullanıcıda kayıtlı.', 'phone');
        }
        if (!$branchIds) {
            throw new DersProgramiInput('En az bir branş seçin.', 'branches');
        }
        $taken = DersProgrami::takenTeacherShorts($db, $tid);
        if ($short === '') {
            $short = DersProgrami::uniqueShort(DersProgrami::suggestShort($full, $len, true), $taken, $len);
        } elseif (mb_strlen($short) > $len) {
            throw new DersProgramiInput("Kısa ad en çok {$len} karakter olur (Ayarlar).", 'short_name');
        } elseif (isset($taken[DersProgrami::key($short)])) {
            throw new DersProgramiInput("«{$short}» kısa adını başka bir öğretmen kullanıyor.", 'short_name');
        }
        $roleId = (int) ($db->query("SELECT id FROM roles WHERE name = 'ogretmen' LIMIT 1")->fetchColumn() ?: 0);
        if ($roleId < 1) {
            throw new DersProgramiInput('Sistemde «ogretmen» rolü bulunamadı.');
        }
        // Kimsenin bilmediği rastgele şifre; giriş bilgisi Öğretmenler sayfasındaki «Şifre paylaş» ile gönderilir.
        $db->prepare("
            INSERT INTO users (username, password_hash, email, first_name, last_name, phone, tc_no, role_id, status, must_change_password, created_at)
            VALUES (?, ?, NULL, ?, ?, ?, NULL, ?, 'active', 1, NOW())
        ")->execute([$phone, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $first, $last, $phone, $roleId]);
        $uid = (int) $db->lastInsertId();
        TeacherAccounts::setBranches($db, $uid, $branchIds);
        $next = DersProgrami::nextOrder($db, 'dp_teachers', $tid);
        $db->prepare("INSERT INTO dp_teachers (table_id, user_id, short_name, sort_order, removed) VALUES (?, ?, ?, ?, 1)")
           ->execute([$tid, $uid, $short, $next]);
        $dpId = (int) $db->lastInsertId();
        DersProgrami::set($db, 'dp_teachers', ['id' => $dpId], ['removed' => 0], $ops);
        return [
            'label'   => 'Öğretmen eklendi: ' . $full,
            'message' => 'Öğretmen eklendi. Giriş bilgisini Öğretmenler sayfasındaki «Şifre paylaş» ile gönderebilirsiniz.',
            'select'  => $uid,
            'audit'   => [['TEACHER_BULK_CREATE', 'users', 'user', null, null, ['count' => 1, 'user_ids' => [$uid], 'skipped' => 0, 'kaynak' => 'ders_programi']]],
        ];
    }

    private function opTeacherRemove(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $id = (int) ($_POST['id'] ?? 0);
        [$dpId, $name] = $this->dpTeacher($db, (int) $table['id'], $id);
        $st = $db->prepare("SELECT COUNT(*) FROM dp_lessons WHERE table_id = ? AND teacher_id = ?");
        $st->execute([(int) $table['id'], $id]);
        if ((int) $st->fetchColumn() > 0) {
            throw new DersProgramiInput('Bu öğretmene ders atanmış; önce atamaları kaldırın.');
        }
        DersProgrami::set($db, 'dp_teachers', ['id' => $dpId], ['removed' => 1], $ops);
        return ['label' => 'Öğretmen programdan çıkarıldı: ' . $name, 'message' => 'Öğretmen programdan çıkarıldı (hesabı açık kalır). Geri al ile geri getirebilirsiniz.'];
    }

    private function opTeacherRestore(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $id = (int) ($_POST['id'] ?? 0);
        [$dpId, $name] = $this->dpTeacher($db, (int) $table['id'], $id);
        $next = DersProgrami::nextOrder($db, 'dp_teachers', (int) $table['id']);
        DersProgrami::set($db, 'dp_teachers', ['id' => $dpId], ['removed' => 0, 'sort_order' => $next], $ops);
        return ['label' => 'Öğretmen programa geri alındı: ' . $name, 'message' => 'Öğretmen programa geri alındı.', 'select' => $id];
    }

    private function opTeacherMove(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $name = $this->move($db, (int) $table['id'], 'dp_teachers', 'user_id', 'users', "CONCAT(first_name, ' ', last_name)", $ops);
        return ['label' => 'Öğretmen sırası değişti: ' . $name, 'message' => 'Sıra değişti.', 'select' => (int) $_POST['id']];
    }

    // ── Günlük ders sayıları ────────────────────────────────────────

    private function opClassDays(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        $cid = (int) ($_POST['class_id'] ?? 0);
        [, $name] = $this->dpRow($db, $tid, 'dp_classes', 'class_id', 'classes', $cid, 'Şube');
        $pc   = (int) $table['period_count'];
        $days = (array) ($_POST['days'] ?? []);

        $st = $db->prepare("SELECT day_no, first_period, last_period FROM dp_class_days WHERE table_id = ? AND class_id = ?");
        $st->execute([$tid, $cid]);
        $have = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $have[(int) $r['day_no']] = [(int) $r['first_period'], (int) $r['last_period']];
        }

        for ($d = 1; $d <= (int) $table['day_count']; $d++) {
            $row   = (array) ($days[$d] ?? []);
            $first = $this->dayInt($row['first'] ?? '0', $d);
            $last  = $this->dayInt($row['last'] ?? '0', $d);
            $err   = DersProgrami::dayRangeError($first, $last, $pc);
            if ($err !== null) {
                throw new DersProgramiInput(DersProgrami::DAY_NAMES[$d][0] . ': ' . $err, "days[{$d}]");
            }
            $cur = $have[$d] ?? [1, $pc]; // satırı olmayan gün tam açık
            if ($cur === [$first, $last]) {
                continue;
            }
            DersProgrami::set($db, 'dp_class_days', ['table_id' => $tid, 'class_id' => $cid, 'day_no' => $d],
                ['first_period' => $first, 'last_period' => $last], $ops);
        }
        return ['label' => 'Günlük ders sayıları: ' . $name, 'message' => $name . ' kaydedildi.', 'select' => $cid];
    }

    // ── Günler ve saatler ───────────────────────────────────────────

    private function opPeriods(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        $st  = $db->prepare("SELECT id, kind, no FROM dp_periods WHERE table_id = ?");
        $st->execute([$tid]);
        $ids = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $ids[$r['kind']][(int) $r['no']] = (int) $r['id'];
        }

        $daysIn = (array) ($_POST['days'] ?? []);
        $dayVals = [];
        foreach (DersProgrami::DAY_NAMES as $no => $_) {
            $row   = (array) ($daysIn[$no] ?? []);
            $long  = DersProgrami::upper(trim((string) ($row['long'] ?? '')));
            $short = DersProgrami::upper(trim((string) ($row['short'] ?? '')));
            if ($long === '' || $short === '') {
                throw new DersProgramiInput("{$no}. günün uzun ve kısa adını yazın.", "days[{$no}]");
            }
            if (mb_strlen($long) > 20 || mb_strlen($short) > 4) {
                throw new DersProgramiInput("{$no}. günün adı çok uzun (uzun ad en çok 20, kısa ad en çok 4 karakter).", "days[{$no}]");
            }
            $dayVals[$no] = ['long_name' => $long, 'short_name' => $short];
        }

        $perIn = (array) ($_POST['periods'] ?? []);
        $perVals = [];
        for ($no = 1; $no <= DersProgrami::MAX_PERIODS; $no++) {
            $row = (array) ($perIn[$no] ?? []);
            $s = DersProgrami::normTime((string) ($row['start'] ?? ''));
            $e = DersProgrami::normTime((string) ($row['end'] ?? ''));
            if ($s === null || $e === null) {
                throw new DersProgramiInput("{$no}. saat okunamadı; saati 09:00 biçiminde yazın.", "periods[{$no}]");
            }
            $perVals[$no] = ['start' => $s, 'end' => $e];
        }
        $errs = DersProgrami::periodErrors($perVals);
        if ($errs) {
            $no = (int) array_key_first($errs);
            throw new DersProgramiInput($errs[$no], "periods[{$no}]");
        }

        foreach ($dayVals as $no => $v) {
            if (isset($ids['gun'][$no])) {
                DersProgrami::set($db, 'dp_periods', ['id' => $ids['gun'][$no]], $v, $ops);
            }
        }
        foreach ($perVals as $no => $v) {
            if (isset($ids['saat'][$no])) {
                DersProgrami::set($db, 'dp_periods', ['id' => $ids['saat'][$no]], [
                    'start_time' => $v['start'] !== '' ? $v['start'] : null,
                    'end_time'   => $v['end'] !== '' ? $v['end'] : null,
                ], $ops);
            }
        }
        return ['label' => 'Günler ve saatler değiştirildi', 'message' => 'Günler ve saatler kaydedildi.'];
    }

    // ── Ders dağıtımı (2. aşama) ────────────────────────────────────

    /** Programdaki (çıkarılmamış) şube adı; yoksa hata. */
    private function activeClass(\PDO $db, int $tid, int $cid): string
    {
        $st = $db->prepare("SELECT c.name, d.removed FROM dp_classes d JOIN classes c ON c.id = d.class_id WHERE d.table_id = ? AND d.class_id = ?");
        $st->execute([$tid, $cid]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$r) {
            throw new DersProgramiInput('Şube bulunamadı.');
        }
        if ((int) $r['removed'] === 1) {
            throw new DersProgramiInput('Bu şube programdan çıkarılmış.');
        }
        return (string) $r['name'];
    }

    /** Programdaki (çıkarılmamış) ders; yoksa hata. @return array{name:string,code:string,hours:int,pattern:string} */
    private function activeCourse(\PDO $db, int $tid, int $courseId): array
    {
        $st = $db->prepare("SELECT c.name, c.code, c.weekly_hours, c.placement_pattern, d.removed FROM dp_courses d JOIN courses c ON c.id = d.course_id WHERE d.table_id = ? AND d.course_id = ?");
        $st->execute([$tid, $courseId]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$r) {
            throw new DersProgramiInput('Ders bulunamadı.');
        }
        if ((int) $r['removed'] === 1) {
            throw new DersProgramiInput('Bu ders programdan çıkarılmış.');
        }
        return [
            'name' => (string) $r['name'], 'code' => (string) ($r['code'] ?? ''),
            'hours' => (int) ($r['weekly_hours'] ?? 0), 'pattern' => (string) ($r['placement_pattern'] ?? ''),
        ];
    }

    /** dp_lessons satırları (sınıf ve ders adıyla). @return list<array> */
    private function lessonRows(\PDO $db, int $tid, string $where = '', array $args = []): array
    {
        $st = $db->prepare("
            SELECT l.id, l.class_id, l.course_id, l.hours, l.pattern, l.teacher_id, l.group_id, l.sort_order,
                   c.name AS class_name, k.name AS course_name
            FROM dp_lessons l
            JOIN classes c ON c.id = l.class_id
            JOIN courses k ON k.id = l.course_id
            WHERE l.table_id = ? " . ($where !== '' ? "AND {$where}" : '') . "
            ORDER BY l.class_id, l.sort_order, l.id
        ");
        $st->execute(array_merge([$tid], $args));
        return array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'class' => (int) $r['class_id'], 'course' => (int) $r['course_id'],
            'hours' => (int) $r['hours'], 'pattern' => (string) ($r['pattern'] ?? ''),
            'teacher' => (int) ($r['teacher_id'] ?? 0), 'group' => (int) ($r['group_id'] ?? 0),
            'sort' => (int) $r['sort_order'], 'class_name' => (string) $r['class_name'], 'course_name' => (string) $r['course_name'],
        ], $st->fetchAll(\PDO::FETCH_ASSOC));
    }

    private function lessonOrFail(\PDO $db, int $tid, int $id): array
    {
        $rows = $this->lessonRows($db, $tid, 'l.id = ?', [$id]);
        if (!$rows) {
            throw new DersProgramiInput('Sınıftaki ders bulunamadı; ekran yenilendi.');
        }
        return $rows[0];
    }

    /** Satır ve (ortak dersse) grubun tüm satırları. */
    private function lessonMembers(\PDO $db, int $tid, array $lesson): array
    {
        return $lesson['group'] > 0 ? $this->lessonRows($db, $tid, 'l.group_id = ?', [$lesson['group']]) : [$lesson];
    }

    /** Şubenin Alan değeri (açık kutu sayısı). */
    private function classArea(\PDO $db, array $table, int $cid): int
    {
        $st = $db->prepare("SELECT day_no, first_period, last_period FROM dp_class_days WHERE table_id = ? AND class_id = ?");
        $st->execute([(int) $table['id'], $cid]);
        $days = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $days[(int) $r['day_no']] = [(int) $r['first_period'], (int) $r['last_period']];
        }
        return DersProgrami::openBoxes($days, (int) $table['day_count'], (int) $table['period_count']);
    }

    private function classTotal(\PDO $db, int $tid, int $cid): int
    {
        $st = $db->prepare("SELECT COALESCE(SUM(hours), 0) FROM dp_lessons WHERE table_id = ? AND class_id = ?");
        $st->execute([$tid, $cid]);
        return (int) $st->fetchColumn();
    }

    /** Şubeye $add saat sığar mı (Alan = eklenebilecek en çok saat). */
    private function assertClassRoom(\PDO $db, array $table, int $cid, string $name, int $add): void
    {
        $area  = $this->classArea($db, $table, $cid);
        $total = $this->classTotal($db, (int) $table['id'], $cid);
        if ($total + $add > $area) {
            throw new DersProgramiInput("{$name}: açık saat yetmiyor (Alan {$area}, okutulan {$total} saat, eklenecek {$add} saat). Günlük Ders Sayıları'ndan açık saatleri artırabilirsiniz.");
        }
    }

    private function nextLessonOrder(\PDO $db, int $tid, int $cid): int
    {
        $st = $db->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM dp_lessons WHERE table_id = ? AND class_id = ?");
        $st->execute([$tid, $cid]);
        return (int) $st->fetchColumn() + 1;
    }

    private function noPlacements(\PDO $db, array $ids): void
    {
        if (!$ids) {
            return;
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("SELECT COUNT(*) FROM dp_placements WHERE lesson_id IN ({$ph})");
        $st->execute(array_values($ids));
        if ((int) $st->fetchColumn() > 0) {
            throw new DersProgramiInput('Bu ders programa yerleştirilmiş; önce programdan kaldırın.');
        }
    }

    /** Sınıfa ders ver (Enter). */
    private function opLessonAdd(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid    = (int) $table['id'];
        $cid    = (int) ($_POST['class_id'] ?? 0);
        $course = (int) ($_POST['course_id'] ?? 0);
        $cname  = $this->activeClass($db, $tid, $cid);
        $c      = $this->activeCourse($db, $tid, $course);
        if ($c['hours'] < 1) {
            throw new DersProgramiInput($c['name'] . ' dersinin haftalık saati (HDS) 0; önce Dersler penceresinden saat girin.');
        }
        $pattern = DersProgrami::parsePattern($c['pattern'], $c['hours'], (int) $table['period_count']);
        $this->assertClassRoom($db, $table, $cid, $cname, $c['hours']);
        $id = DersProgrami::insertLesson($db, [
            'table_id' => $tid, 'class_id' => $cid, 'course_id' => $course, 'hours' => $c['hours'],
            'pattern' => $pattern['ok'] && $pattern['value'] !== '' ? $pattern['value'] : null,
            'teacher_id' => null, 'group_id' => null, 'sort_order' => $this->nextLessonOrder($db, $tid, $cid),
        ], $ops);
        return ['label' => "Ders verildi: {$cname} · {$c['name']}", 'message' => "{$cname} sınıfına {$c['name']} ({$c['hours']} saat) verildi.", 'select' => $id];
    }

    /** Sınıftaki dersin saatini / yerleşme biçimini düzelt (ortak dersse tüm sınıflarında). */
    private function opLessonSave(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid    = (int) $table['id'];
        $lesson = $this->lessonOrFail($db, $tid, (int) ($_POST['id'] ?? 0));
        $hours  = $this->intField('hours', 1, DersProgrami::MAX_HOURS, 'Haftalık ders saati');
        $p      = DersProgrami::parsePattern((string) ($_POST['pattern'] ?? ''), $hours, (int) $table['period_count']);
        if (!$p['ok']) {
            throw new DersProgramiInput((string) $p['error'], 'pattern');
        }
        $members = $this->lessonMembers($db, $tid, $lesson);
        $ids = array_map(static fn ($m) => $m['id'], $members);
        if ($hours !== $lesson['hours']) {
            $this->noPlacements($db, $ids);
        }
        foreach ($members as $m) {
            if ($hours > $m['hours']) {
                $this->assertClassRoom($db, $table, $m['class'], $m['class_name'], $hours - $m['hours']);
            }
            DersProgrami::set($db, 'dp_lessons', ['id' => $m['id']], ['hours' => $hours, 'pattern' => $p['value'] !== '' ? $p['value'] : null], $ops);
        }
        $where = count($members) > 1 ? ' (ortak dersin ' . count($members) . ' sınıfında)' : '';
        return ['label' => "Ders düzeltildi: {$lesson['class_name']} · {$lesson['course_name']}", 'message' => 'Kaydedildi' . $where . '.', 'select' => $lesson['id']];
    }

    /** Sınıftan dersi kaldır (F7). */
    private function opLessonRemove(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid    = (int) $table['id'];
        $lesson = $this->lessonOrFail($db, $tid, (int) ($_POST['id'] ?? 0));
        $this->noPlacements($db, [$lesson['id']]);
        if ($lesson['group'] > 0) {
            $rest = array_values(array_filter($this->lessonMembers($db, $tid, $lesson), static fn ($m) => $m['id'] !== $lesson['id']));
            if (count($rest) === 1) {
                DersProgrami::set($db, 'dp_lessons', ['id' => $rest[0]['id']], ['group_id' => null], $ops);
            }
        }
        DersProgrami::set($db, 'dp_lessons', ['id' => $lesson['id']], null, $ops);
        return ['label' => "Ders sınıftan kaldırıldı: {$lesson['class_name']} · {$lesson['course_name']}", 'message' => "{$lesson['course_name']} {$lesson['class_name']} sınıfından kaldırıldı."];
    }

    /** Bir sınıfın derslerini başka sınıflara kopyala (F4). Öğretmen ve ortak ders kopyalanmaz. */
    private function opLessonCopy(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid  = (int) $table['id'];
        $from = (int) ($_POST['from'] ?? 0);
        $fromName = $this->activeClass($db, $tid, $from);
        $targets = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['to'] ?? [])), static fn ($v) => $v > 0 && $v !== $from)));
        if (!$targets) {
            throw new DersProgramiInput('Derslerin kopyalanacağı sınıfı seçin.', 'to');
        }
        $source = $this->lessonRows($db, $tid, 'l.class_id = ?', [$from]);
        if (!$source) {
            throw new DersProgramiInput($fromName . ' sınıfında kopyalanacak ders yok.');
        }
        $added = 0;
        $skipped = 0;
        $names = [];
        foreach ($targets as $cid) {
            $name = $this->activeClass($db, $tid, $cid);
            $plan = DersProgrami::copyPlan($source, $this->lessonRows($db, $tid, 'l.class_id = ?', [$cid]));
            $skipped += count($source) - count($plan);
            if (!$plan) {
                continue;
            }
            $this->assertClassRoom($db, $table, $cid, $name, array_sum(array_map(static fn ($l) => $l['hours'], $plan)));
            $order = $this->nextLessonOrder($db, $tid, $cid);
            foreach ($plan as $l) {
                DersProgrami::insertLesson($db, [
                    'table_id' => $tid, 'class_id' => $cid, 'course_id' => $l['course'], 'hours' => $l['hours'],
                    'pattern' => $l['pattern'] !== '' ? $l['pattern'] : null, 'teacher_id' => null, 'group_id' => null,
                    'sort_order' => $order++,
                ], $ops);
                $added++;
            }
            $names[] = $name;
        }
        if ($added === 0) {
            return ['label' => '', 'message' => 'Seçilen sınıflarda bu dersler zaten var; kopyalanacak ders kalmadı.'];
        }
        $msg = "{$added} ders kopyalandı" . ($skipped ? " ({$skipped} ders hedefte zaten vardı)" : '') . '. Öğretmenleri ayrıca atanır.';
        return ['label' => "Dersler kopyalandı: {$fromName} → " . implode(', ', $names), 'message' => $msg];
    }

    /** Ortak ders: seçili sınıf-ders satırlarını birleştir. */
    private function opGroupMerge(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (count($ids) < 2) {
            throw new DersProgramiInput('Birleştirmek için en az iki sınıf seçin.');
        }
        $ph   = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->lessonRows($db, $tid, "l.id IN ({$ph})", $ids);
        if (count($rows) !== count($ids)) {
            throw new DersProgramiInput('Seçilen derslerden biri bulunamadı; ekran yenilendi.');
        }
        // Seçilen satırlardan biri zaten bir ortak dersteyse grubun öteki satırları da birleşmeye katılır.
        $chk = DersProgrami::mergeCheck($rows);
        if ($chk['error'] !== null) {
            throw new DersProgramiInput($chk['error']);
        }
        if ($chk['group'] > 0) {
            $all = $this->lessonRows($db, $tid, 'l.group_id = ?', [$chk['group']]);
            $byId = [];
            foreach (array_merge($all, $rows) as $r) {
                $byId[$r['id']] = $r;
            }
            $rows = array_values($byId);
            $chk = DersProgrami::mergeCheck($rows);
            if ($chk['error'] !== null) {
                throw new DersProgramiInput($chk['error']);
            }
        }
        $this->noPlacements($db, array_map(static fn ($r) => $r['id'], $rows));
        $gid = $chk['group'] ?: DersProgrami::nextGroup($db, $tid);
        $teacher = $chk['teacher'] ?: null;
        foreach ($rows as $r) {
            DersProgrami::set($db, 'dp_lessons', ['id' => $r['id']], ['group_id' => $gid, 'teacher_id' => $teacher], $ops);
        }
        $classes = implode(', ', array_map(static fn ($r) => $r['class_name'], $rows));
        $msg = "Ortak ders oluştu: {$rows[0]['course_name']} ({$classes}).";
        if ($chk['hours_differ']) {
            $msg .= ' Uyarı: sınıflardaki haftalık saatler farklı; programda birlikte yerleşmesi için saatleri eşitleyin.';
        }
        return ['label' => "Ortak ders: {$rows[0]['course_name']} ({$classes})", 'message' => $msg, 'select' => $rows[0]['id']];
    }

    /** Ortak dersi çöz (sınıflar ayrılır, öğretmen kalır). */
    private function opGroupSplit(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        $gid = (int) ($_POST['group'] ?? 0);
        $rows = $gid > 0 ? $this->lessonRows($db, $tid, 'l.group_id = ?', [$gid]) : [];
        if (!$rows) {
            throw new DersProgramiInput('Ortak ders bulunamadı; ekran yenilendi.');
        }
        $this->noPlacements($db, array_map(static fn ($r) => $r['id'], $rows));
        foreach ($rows as $r) {
            DersProgrami::set($db, 'dp_lessons', ['id' => $r['id']], ['group_id' => null], $ops);
        }
        $classes = implode(', ', array_map(static fn ($r) => $r['class_name'], $rows));
        return ['label' => "Ortak ders çözüldü: {$rows[0]['course_name']} ({$classes})", 'message' => 'Ortak ders çözüldü; sınıflar ayrı ders oldu.'];
    }

    /** Öğretmene ders ver (Enter): seçili sınıf-dersine öğretmen atar (ortak dersse tüm sınıflarına). */
    private function opAssign(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid    = (int) $table['id'];
        $uid    = (int) ($_POST['teacher_id'] ?? 0);
        $lesson = $this->lessonOrFail($db, $tid, (int) ($_POST['lesson_id'] ?? 0));
        $st = $db->prepare("SELECT d.removed, d.short_name, u.first_name, u.last_name FROM dp_teachers d JOIN users u ON u.id = d.user_id WHERE d.table_id = ? AND d.user_id = ? AND u.status = 'active'");
        $st->execute([$tid, $uid]);
        $t = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$t) {
            throw new DersProgramiInput('Öğretmen bulunamadı.');
        }
        if ((int) $t['removed'] === 1) {
            throw new DersProgramiInput('Bu öğretmen programdan çıkarılmış.');
        }
        $tname   = trim($t['first_name'] . ' ' . $t['last_name']);
        $members = $this->lessonMembers($db, $tid, $lesson);
        if ($lesson['teacher'] === $uid) {
            return ['label' => '', 'message' => 'Bu ders zaten ' . $tname . ' öğretmeninde.', 'select' => $lesson['id']];
        }
        // Öğretmenin boş yeri: Top. + bu ders ≤ açık kutu
        $mine = $this->lessonRows($db, $tid, 'l.teacher_id = ?', [$uid]);
        $memberIds = array_map(static fn ($m) => $m['id'], $members);
        $after = array_merge(
            array_values(array_filter($mine, static fn ($r) => !in_array($r['id'], $memberIds, true))),
            array_map(static fn ($m) => array_merge($m, ['teacher' => $uid]), $members)
        );
        $total = DersProgrami::teacherTotals($after)[$uid] ?? 0;
        $area  = DersProgrami::teacherArea((int) $table['day_count'], (int) $table['period_count']);
        if ($total > $area) {
            throw new DersProgramiInput("{$tname} öğretmeninin boş yeri yok (açık {$area} saat, bu dersle {$total} saat olur).");
        }
        foreach ($members as $m) {
            DersProgrami::set($db, 'dp_lessons', ['id' => $m['id']], ['teacher_id' => $uid], $ops);
        }
        $classes = implode(', ', array_map(static fn ($m) => $m['class_name'], $members));
        return [
            'label'   => "Öğretmen atandı: {$tname} → {$classes} · {$lesson['course_name']}",
            'message' => "{$classes} · {$lesson['course_name']} dersi {$tname} öğretmenine verildi.",
            'select'  => $lesson['id'],
        ];
    }

    /** Öğretmenden dersi al (F7): ders öğretmensiz kalır. */
    private function opUnassign(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid    = (int) $table['id'];
        $lesson = $this->lessonOrFail($db, $tid, (int) ($_POST['lesson_id'] ?? 0));
        if ($lesson['teacher'] === 0) {
            return ['label' => '', 'message' => 'Bu dersin öğretmeni yok.'];
        }
        $members = $this->lessonMembers($db, $tid, $lesson);
        foreach ($members as $m) {
            DersProgrami::set($db, 'dp_lessons', ['id' => $m['id']], ['teacher_id' => null], $ops);
        }
        $classes = implode(', ', array_map(static fn ($m) => $m['class_name'], $members));
        return ['label' => "Öğretmen ataması kaldırıldı: {$classes} · {$lesson['course_name']}", 'message' => "{$classes} · {$lesson['course_name']} dersi öğretmensiz kaldı."];
    }

    /** Öğretmenlere Ders Atanması ekranının biçimi (Derslere göre / Sınıflara göre). */
    private function opAssignMode(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $mode = (string) ($_POST['assign_mode'] ?? '') === 'sinif' ? 'sinif' : 'ders';
        DersProgrami::set($db, 'dp_tables', ['id' => (int) $table['id']], ['assign_mode' => $mode], $ops);
        return ['label' => 'Atama biçimi: ' . ($mode === 'sinif' ? 'Sınıflara göre' : 'Derslere göre'), 'message' => 'Ekran ' . ($mode === 'sinif' ? 'sınıflara' : 'derslere') . ' göre gösteriliyor.'];
    }


    // ────────────────────────────────────────────────────────────────
    // YARDIMCILAR
    // ────────────────────────────────────────────────────────────────

    private function payload(\PDO $db, int $termId, bool $sync): array
    {
        $table = DersProgrami::table($db, $termId);
        if ($sync) {
            DersProgrami::sync($db, $table, $termId, TermController::academicYear($termId));
        }
        $data = DersProgrami::data($db, $table, (int) Auth::id());
        $term = TermController::termById($termId);
        $data['term'] = ['id' => $termId, 'name' => (string) ($term['name'] ?? '')];
        $data['institution'] = $this->institutionName();
        $data['can'] = ['update' => Auth::can('dp_update')];
        $data['branches_ready'] = class_exists('TeacherAccounts') && TeacherAccounts::ready($db);
        return $data;
    }

    private function tableRow(\PDO $db, int $tid): array
    {
        $st = $db->prepare("SELECT * FROM dp_tables WHERE id = ?");
        $st->execute([$tid]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    /** JSON uçlarının kapısı. */
    private function guardJson(): \PDO
    {
        Auth::requireRole(self::ROLES);
        $db = Database::getInstance()->getConnection();
        if (!DersProgrami::ready($db)) {
            $this->jsonError('Ders Programı için migrasyon kartı henüz çalıştırılmadı.', 409);
        }
        Auth::requirePermission('dp_read');
        return $db;
    }

    private function termOrFail(): int
    {
        $termId = TermController::activeTermId();
        if ($termId === null) {
            $this->jsonError('Çalışılan dönem yok; önce bir dönem açın.', 409);
        }
        return (int) $termId;
    }

    private function rollback(\PDO $db): void
    {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }

    private function intField(string $key, int $min, int $max, string $label): int
    {
        $raw = trim((string) ($_POST[$key] ?? ''));
        if ($raw === '' || !preg_match('/^\d+$/', $raw) || (int) $raw < $min || (int) $raw > $max) {
            throw new DersProgramiInput("{$label} {$min} ile {$max} arasında olmalı.", $key);
        }
        return (int) $raw;
    }

    private function dayInt(mixed $raw, int $day): int
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return 0;
        }
        if (!preg_match('/^\d{1,2}$/', $raw)) {
            throw new DersProgramiInput(DersProgrami::DAY_NAMES[$day][0] . ': saatleri rakamla yazın.', "days[{$day}]");
        }
        return (int) $raw;
    }

    private function textField(string $key, int $max, string $label, bool $required): string
    {
        $v = DersProgrami::upper(trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST[$key] ?? ''))));
        if ($required && $v === '') {
            throw new DersProgramiInput("{$label} boş olamaz.", $key);
        }
        if (mb_strlen($v) > $max) {
            throw new DersProgramiInput("{$label} en çok {$max} karakter olur.", $key);
        }
        return $v;
    }

    /** Programdan çıkarılmış kayıt için ek ipucu. */
    private function removedHint(\PDO $db, int $tid, string $dpTable, string $col, int $id): string
    {
        $st = $db->prepare("SELECT removed FROM {$dpTable} WHERE table_id = ? AND {$col} = ?");
        $st->execute([$tid, $id]);
        $r = $st->fetchColumn();
        return $r !== false && (int) $r === 1
            ? '; programdan çıkarılmış, «Çıkarılanları göster» ile geri alabilirsiniz.'
            : '.';
    }

    /** Yeni kaydın program satırını «çıkarılmış» olarak ekler (görünür olması işlem geçmişine yazılır). */
    private function insertHidden(\PDO $db, string $dpTable, string $col, int $tid, int $id): int
    {
        $next = DersProgrami::nextOrder($db, $dpTable, $tid);
        $db->prepare("INSERT INTO {$dpTable} (table_id, {$col}, sort_order, removed) VALUES (?, ?, ?, 1)")->execute([$tid, $id, $next]);
        return (int) $db->lastInsertId();
    }

    /** @return array{0:int,1:string} [dp satır id, ad] */
    private function dpRow(\PDO $db, int $tid, string $dpTable, string $col, string $base, int $id, string $what): array
    {
        $st = $db->prepare("SELECT d.id, b.name FROM {$dpTable} d JOIN {$base} b ON b.id = d.{$col} WHERE d.table_id = ? AND d.{$col} = ?");
        $st->execute([$tid, $id]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$r) {
            throw new DersProgramiInput("{$what} bulunamadı.");
        }
        return [(int) $r['id'], (string) $r['name']];
    }

    /** @return array{0:int,1:string} */
    private function dpTeacher(\PDO $db, int $tid, int $uid): array
    {
        $st = $db->prepare("SELECT d.id, u.first_name, u.last_name FROM dp_teachers d JOIN users u ON u.id = d.user_id WHERE d.table_id = ? AND d.user_id = ?");
        $st->execute([$tid, $uid]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$r) {
            throw new DersProgramiInput('Öğretmen bulunamadı.');
        }
        return [(int) $r['id'], trim($r['first_name'] . ' ' . $r['last_name'])];
    }

    /** Bir satırı listede bir yukarı/aşağı taşır (görünen, çıkarılmamış satırlar arasında). */
    private function move(\PDO $db, int $tid, string $dpTable, string $col, string $base, string $nameExpr, array &$ops): string
    {
        $id  = (int) ($_POST['id'] ?? 0);
        $dir = (int) ($_POST['dir'] ?? 0) < 0 ? -1 : 1;
        $st  = $db->prepare("SELECT d.id, d.{$col} AS ref, d.sort_order, {$nameExpr} AS name FROM {$dpTable} d JOIN {$base} b ON b.id = d.{$col} WHERE d.table_id = ? AND d.removed = 0 ORDER BY d.sort_order, d.id");
        $st->execute([$tid]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        $pos = null;
        foreach ($rows as $i => $r) {
            if ((int) $r['ref'] === $id) {
                $pos = $i;
            }
        }
        if ($pos === null) {
            throw new DersProgramiInput('Kayıt bulunamadı.');
        }
        $to = $pos + $dir;
        if (!isset($rows[$to])) {
            return (string) $rows[$pos]['name'];
        }
        // Sıra numaralarını 1..n yap, sonra iki satırı yer değiştir
        $order = array_keys($rows);
        [$order[$pos], $order[$to]] = [$order[$to], $order[$pos]];
        foreach ($order as $newPos => $i) {
            DersProgrami::set($db, $dpTable, ['id' => (int) $rows[$i]['id']], ['sort_order' => $newPos + 1], $ops);
        }
        return (string) $rows[$pos]['name'];
    }

    /** Kullanıcı adı ya da öğretmen telefonu olarak kullanılan numaralar (Öğretmenler sayfasıyla aynı kural). */
    private function takenPhones(\PDO $db): array
    {
        $base = SchemaCache::columnExists($db, 'roles', 'base_role') ? 'r.base_role' : 'NULL';
        $taken = [];
        $st = $db->query("SELECT u.username, u.phone, r.name AS role_name, {$base} AS role_base FROM users u JOIN roles r ON r.id = u.role_id");
        foreach ($st as $row) {
            $u = TeacherAccounts::normalizePhone((string) $row['username']);
            if ($u !== null) {
                $taken[$u] = true;
            }
            if (TeacherAccounts::roleFamily((string) $row['role_name'], $row['role_base']) === 'ogretmen') {
                $p = TeacherAccounts::normalizePhone((string) ($row['phone'] ?? ''));
                if ($p !== null) {
                    $taken[$p] = true;
                }
            }
        }
        return $taken;
    }

    private function institutionName(): string
    {
        try {
            $name = trim((string) (SystemSettings::institution()['name'] ?? ''));
        } catch (\Throwable $e) {
            $name = '';
        }
        return $name !== '' ? $name : SystemSettings::DEFAULT_INSTITUTION;
    }

    private function basePath(): string
    {
        return defined('APP_BASE') ? (string) APP_BASE : '';
    }

    private function asset(string $rel): string
    {
        $file = APP_ROOT . '/' . $rel;
        $ver  = is_file($file) ? (string) filemtime($file) : (defined('APP_VERSION') ? APP_VERSION : '1');
        return htmlspecialchars($this->basePath() . '/' . $rel . '?v=' . $ver);
    }

    private function extraCss(): string
    {
        return '<link rel="stylesheet" href="' . $this->asset('assets/panel/css/ders-programi.css') . '">';
    }

    private function extraJs(): string
    {
        return '<script src="' . $this->asset('assets/panel/js/ders-programi.js') . '"></script>';
    }
}
