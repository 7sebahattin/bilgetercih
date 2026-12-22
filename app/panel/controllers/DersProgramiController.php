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
 *   GET  /panel/ders-programi/excel    → excel()  (6. aşama: Excel'e aktar, .xlsx; core/DpExcel.php)
 */
require_once APP_ROOT . '/core/DpExcel.php';

class DersProgramiController extends PanelController
{
    /**
     * Menü ekranındaki 11 düğme, 3 satır. stage: hangi aşamada çalışır hâle gelir;
     * stage ≤ STAGE olan düğme pencere açar, ötekiler «N. aşamada gelecek» der.
     */
    public const STAGE = 6;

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
                'ders-programi'               => ['title' => 'Ders Programı',               'lines' => ['Ders Programı'],                  'icon' => 'tgrid',  'tone' => 'green',  'stage' => 3, 'key' => ''],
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
        'bolt'     => '<polygon points="13 2 4 14 12 14 11 22 20 10 12 10 13 2"/>',
        'report'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/>',
        'publish'  => '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/>',
        'print'    => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'sheet'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="16" x2="16" y2="16"/><line x1="12" y1="12" x2="12" y2="20"/>',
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

        // Uygulama tarihi gelen yayın (zamanlayıcı kurulmamışsa yedek yol)
        try {
            if (DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            $this->errorDetail($e, 'ders_programi_activate');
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

    /** GET: Bilgi Panosu sayfası (v114): penceredeki panonun aynısı, menüden doğrudan açılır. */
    public function panoPage(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        $db   = Database::getInstance()->getConnection();
        $base = ['page_title' => 'Bilgi Panosu', 'institution' => $this->institutionName(), 'extra_css' => $this->extraCss(), 'isAdmin' => Auth::role() === 'admin'];
        if (!DersProgrami::ready($db)) {
            $this->view('ders_programi/kurulum', $base + ['reason' => 'migration']);
            return;
        }
        Auth::requirePermission('dp_read');
        if (TermController::activeTermId() === null) {
            $this->view('ders_programi/kurulum', $base + ['reason' => 'term']);
            return;
        }
        try {
            if (DersProgramiYayin::ready($db)) {
                DersProgramiYayin::activateDue($db);
            }
        } catch (\Throwable $e) {
            $this->errorDetail($e, 'ders_programi_activate');
        }
        $this->view('ders_programi/pano', $base + [
            'extra_js' => '<script src="' . $this->asset('assets/panel/js/dp-cikti.js') . '"></script>'
                . '<script src="' . $this->asset('assets/panel/js/dp-pano.js') . '"></script>',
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

    /**
     * GET: Excel'e aktar (6. aşama). Seçenekler DpExcel::options(); dosya .xlsx.
     * Çalışma kopyası okunur (yayınlanmış sürüm 5. aşamadadır). Denetim DP_EXCEL
     * (yalnız seçenekler ve sayılar).
     */
    public function excel(array $params = []): void
    {
        $db = $this->guardJson();
        $termId = $this->termOrFail();
        $opt = DpExcel::options($_GET);
        if (!$opt['carsaf'] && !$opt['ogretmen'] && !$opt['sinif']) {
            $this->jsonError('En az bir liste seçin.', 422);
        }
        try {
            $data = $this->payload($db, $termId, false);
            $out  = DpExcel::build($data, $opt);
        } catch (\Throwable $e) {
            $this->jsonError('Excel dosyası oluşturulamadı.' . $this->errorDetail($e, 'ders_programi_excel'), 500);
        }
        AuditService::log('DP_EXCEL', 'ders_programi', 'dp_tables', (int) DersProgrami::table($db, $termId)['id'], null, [
            'sayfalar' => $out['sheets'], 'yon' => $opt['yon'], 'satir' => $opt['satir'], 'sutun' => $opt['sutun'], 'yazi' => $opt['font'],
        ]);
        $name = 'ders-programi-' . date('Ymd') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($out['bytes']));
        header('Cache-Control: no-store');
        echo $out['bytes'];
        exit;
    }

    /**
     * GET: Bilgi Panosu verisi (6. aşama). Yayında bir sürüm varsa onun kopyası
     * (öğretmenin gerçekte girdiği program), yoksa çalışma kopyası okunur.
     * Yanıt: kaynak bilgisi + DpExcel::model() girdisi. Yalnız okur.
     */
    public function pano(array $params = []): void
    {
        $db = $this->guardJson();
        $termId = $this->termOrFail();
        try {
            $data = $this->payload($db, $termId, false);
            $source = ['kind' => 'calisma', 'no' => 0, 'name' => '', 'applies' => ''];
            if (DersProgramiYayin::ready($db)) {
                $tid = (int) DersProgrami::table($db, $termId)['id'];
                $cur = DersProgramiYayin::current($db, $tid)['published'];
                $row = $cur ? DersProgramiYayin::getVersion($db, $tid, (int) $cur['id']) : null;
                if ($row && (string) ($row['snapshot'] ?? '') !== '') {
                    $codes = [];
                    foreach ($data['courses'] as $c) {
                        $codes[(int) $c['id']] = (string) $c['code'];
                    }
                    $snap = DersProgramiYayin::decodeSnapshot((string) $row['snapshot']);
                    $base = DpExcel::fromSnapshot($snap, $codes);
                    $base['term'] = $data['term'] ?? null;
                    $base['institution'] = $data['institution'] ?? '';
                    $data = $base;
                    $source = ['kind' => 'yayin', 'no' => (int) $cur['no'], 'name' => (string) $cur['name'], 'applies' => (string) $cur['applies']];
                }
            }
        } catch (\Throwable $e) {
            $this->jsonError('Bilgi panosu hazırlanamadı.' . $this->errorDetail($e, 'ders_programi_pano'), 500);
        }
        $this->json(['success' => true, 'source' => $source, 'data' => [
            'settings' => $data['settings'] ?? [], 'days' => $data['days'] ?? [], 'periods' => $data['periods'] ?? [],
            'courses' => $data['courses'] ?? [], 'classes' => $data['classes'] ?? [], 'teachers' => $data['teachers'] ?? [],
            'lessons' => $data['lessons'] ?? [], 'placements' => $data['placements'] ?? [],
        ]]);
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
        'bicim_uygula'   => 'opPatternBulk',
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
        // 3. aşama: program ızgarası
        'yerlestir'         => 'opPlace',
        'kaldir'            => 'opUnplace',
        'tasi'              => 'opPlaceMove',
        'kilit'             => 'opLock',
        'kapat_ac'          => 'opCloseToggle',
        'toplu_sil'         => 'opClearProgram',
        'ozel_ayar'         => 'opTeacherSettings',
        'yeni_tablo'        => 'opNewTable',
        // 4. aşama: Otomat (yerleştirme tarayıcıda; sonuç burada denetlenip tek adımda yazılır)
        'otomat_ayar'       => 'opAutoSettings',
        'otomat_uygula'     => 'opAutoApply',
        // 5. aşama: yedekten / yayından geri yükleme (tek geri alınabilir adım)
        'surum_geri_yukle'  => 'opRestoreVersion',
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
            if ($rev === null) {
                throw new DersProgramiStale();
            }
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
                    $result = ['message' => ($r['message'] ?? '') !== '' ? $r['message'] : 'Değişiklik yok.', 'select' => $r['select'] ?? null];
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

        $st = $db->prepare("SELECT COUNT(*) FROM dp_placements WHERE table_id = ? AND (day_no > ? OR period_no > ?)");
        $st->execute([$tid, $day, $period]);
        if ((int) $st->fetchColumn() > 0) {
            throw new DersProgramiInput('Programda bu gün/saat sınırının dışında yerleşmiş ders var; önce o dersleri kaldırın.', 'day_count');
        }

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
        $pat   = DersProgrami::parsePattern((string) ($_POST['pattern'] ?? ''), $hours, (int) $table['period_count'], (int) $table['day_count']);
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

    /**
     * Yerleşme biçimini toplu uygula.
     * kapsam=ders: yazılan biçim, seçili dersin haftalık saati biçime uyan bütün sınıflarına.
     * kapsam=ikili: 1'er saat dağılan bütün dersler 2'li bloklara (elle verilmiş 2'li/3'lü biçimler kalır).
     * Programdaki yerleşimlere dokunmaz.
     */
    private function opPatternBulk(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid     = (int) $table['id'];
        $periods = (int) $table['period_count'];
        $days    = (int) $table['day_count'];
        $all     = (string) ($_POST['scope'] ?? '') === 'ikili';
        $courseId = (int) ($_POST['course_id'] ?? 0);
        $changed = [];
        $skipped = [];
        $defaults = 0;

        if ($all) {
            if ($periods === 1) {
                throw new DersProgramiInput('Günde tek ders saati varken 2\'li blok yerleşemez.');
            }
            foreach ($this->lessonRows($db, $tid) as $l) {
                if ($l['hours'] < 2 || max(DersProgrami::patternBlocks($l['pattern'], $l['hours'])) > 1) {
                    continue;
                }
                $p = DersProgrami::parsePattern(DersProgrami::pairPattern($l['hours']), $l['hours'], $periods, $days);
                if (!$p['ok']) {
                    $skipped[] = "{$l['class_name']} {$l['course_name']}";
                    continue;
                }
                DersProgrami::set($db, 'dp_lessons', ['id' => $l['id']], ['pattern' => $p['value']], $ops);
                $changed[] = $l['id'];
            }
            // Ders tanımındaki biçim de güncellenir: sonraki «Ders ver» 2'li gelsin
            $st = $db->prepare("SELECT c.id, c.weekly_hours, c.placement_pattern FROM dp_courses d JOIN courses c ON c.id = d.course_id WHERE d.table_id = ? AND d.removed = 0");
            $st->execute([$tid]);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $c) {
                $h = (int) $c['weekly_hours'];
                if ($h < 2 || max(DersProgrami::patternBlocks((string) ($c['placement_pattern'] ?? ''), $h)) > 1) {
                    continue;
                }
                $p = DersProgrami::parsePattern(DersProgrami::pairPattern($h), $h, $periods, $days);
                if ($p['ok']) {
                    DersProgrami::set($db, 'courses', ['id' => (int) $c['id']], ['placement_pattern' => $p['value']], $ops);
                    $defaults++;
                }
            }
            $label = '1\'erli dersler 2\'li bloklara çevrildi';
            $done  = count($changed) . ' sınıf dersi 2\'li bloklara çevrildi';
        } else {
            $st = $db->prepare("SELECT c.id, c.name, c.weekly_hours FROM dp_courses d JOIN courses c ON c.id = d.course_id WHERE d.table_id = ? AND c.id = ? AND d.removed = 0");
            $st->execute([$tid, $courseId]);
            $course = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$course) {
                throw new DersProgramiInput('Ders bulunamadı.');
            }
            $raw = (string) preg_replace('/\s+/u', '', (string) ($_POST['pattern'] ?? ''));
            if ($raw === '') {
                throw new DersProgramiInput('Önce Yerleşme Biçimi yazın (örn. 2+2).', 'pattern');
            }
            $sum = array_sum(array_map('intval', explode('+', $raw)));
            $p   = DersProgrami::parsePattern($raw, $sum, $periods, $days);
            if (!$p['ok']) {
                throw new DersProgramiInput((string) $p['error'], 'pattern');
            }
            $matched = 0;
            foreach ($this->lessonRows($db, $tid, 'l.course_id = ?', [$courseId]) as $l) {
                if ($l['hours'] !== $sum) {
                    $skipped[] = "{$l['class_name']} ({$l['hours']} saat)";
                    continue;
                }
                $matched++;
                if ($l['pattern'] !== $p['value']) {
                    DersProgrami::set($db, 'dp_lessons', ['id' => $l['id']], ['pattern' => $p['value']], $ops);
                    $changed[] = $l['id'];
                }
            }
            if ((int) $course['weekly_hours'] === $sum) {
                DersProgrami::set($db, 'courses', ['id' => $courseId], ['placement_pattern' => $p['value']], $ops);
                $defaults++;
            } elseif (!$matched) {
                throw new DersProgramiInput("Biçimin toplamı {$sum} saat; bu derste o saatte okutan sınıf yok.", 'pattern');
            }
            $label = "Yerleşme biçimi {$p['value']}: {$course['name']}";
            $done  = count($changed) . " sınıfta yerleşme biçimi {$p['value']} yapıldı";
        }

        $parts = [$done . '.'];
        if (!$changed && $defaults) {
            $parts = ['Ders tanımındaki yerleşme biçimi güncellendi; değişen sınıf dersi yok.'];
        }
        if ($skipped) {
            $parts[] = 'Atlanan (saati uymuyor): ' . implode(', ', array_slice($skipped, 0, 6)) . (count($skipped) > 6 ? ' ve ' . (count($skipped) - 6) . ' ders daha' : '') . '.';
        }
        if ($changed) {
            $ph = implode(',', array_fill(0, count($changed), '?'));
            $st = $db->prepare("SELECT COUNT(DISTINCT lesson_id) FROM dp_placements WHERE lesson_id IN ({$ph})");
            $st->execute($changed);
            if ($placed = (int) $st->fetchColumn()) {
                $parts[] = "Programa yerleşmiş {$placed} ders eski yerinde duruyor; yeni biçim için Ders Programı › Tümünü temizle, sonra Otomat.";
            }
        }
        return ['label' => $label, 'message' => $ops ? implode(' ', $parts) : 'Değişecek ders yok.', 'select' => $courseId ?: null];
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
            $st = $db->prepare("SELECT d.id AS dp_id, d.short_name, u.first_name, u.last_name, (" . Roles::familySql($db, ['ogretmen']) . ") AS is_teacher FROM dp_teachers d JOIN users u ON u.id = d.user_id JOIN roles r ON r.id = u.role_id WHERE d.table_id = ? AND d.user_id = ?");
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
            // Rolü öğretmen olmayan personel (v107, ör. derse giren kurucu): adı buradan değişmez, branşsız kalırsa listeden düşer
            if (!(int) $cur['is_teacher']) {
                if (DersProgrami::key($full) !== DersProgrami::key($cur['first_name'] . ' ' . $cur['last_name'])) {
                    throw new DersProgramiInput('Bu kişinin adı yalnız Süper Admin › Kullanıcılar ekranından değişir.', 'name');
                }
                if ($branchesOk && isset($_POST['branches_sent']) && !$branchIds) {
                    throw new DersProgramiInput('En az bir branş seçin. Programdan çıkarmak için «Sil» düğmesini kullanın.', 'branches');
                }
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
            $off = [];
            if ($branchesOk && isset($_POST['branches_sent'])) {
                foreach ($this->lessonRows($db, $tid, 'l.teacher_id = ?', [$id]) as $r) {
                    if (!in_array($r['course'], $branchIds, true)) {
                        $off[$r['course_name']] = true;
                    }
                }
            }
            return [
                'label'   => 'Öğretmen düzenlendi: ' . $full,
                'message' => 'Öğretmen kaydedildi.' . ($off ? ' Dikkat: branşı dışında kalan dersler öğretmende duruyor: ' . implode(', ', array_keys($off)) . '.' : ''),
                'select'  => $id,
            ];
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
            // Yerleşmiş ders yeni aralığın dışında kalamaz
            $st = $db->prepare("SELECT MIN(p.period_no) AS f, MAX(p.period_no) AS l FROM dp_placements p JOIN dp_lessons l ON l.id = p.lesson_id WHERE l.table_id = ? AND l.class_id = ? AND p.day_no = ?");
            $st->execute([$tid, $cid, $d]);
            $used = $st->fetch(\PDO::FETCH_ASSOC);
            if ($used && $used['f'] !== null && ($first < 1 || (int) $used['f'] < $first || (int) $used['l'] > $last)) {
                throw new DersProgramiInput(DersProgrami::DAY_NAMES[$d][0] . ": {$used['f']}–{$used['l']}. saatlerde yerleşmiş ders var; önce programdan kaldırın.", "days[{$d}]");
            }
            DersProgrami::set($db, 'dp_class_days', ['table_id' => $tid, 'class_id' => $cid, 'day_no' => $d],
                ['first_period' => $first, 'last_period' => $last], $ops);
        }
        $warn = '';
        $newArea = $this->classArea($db, $table, $cid);
        $cTotal  = $this->classTotal($db, $tid, $cid);
        if ($cTotal > $newArea) {
            $warn = " Uyarı: açık saat ({$newArea}) sınıfın okutulan ders toplamından ({$cTotal}) az kaldı.";
        }
        return ['label' => 'Günlük ders sayıları: ' . $name, 'message' => $name . ' kaydedildi.' . $warn, 'select' => $cid];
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

        // Saatler hesaplanırken kullanılan ders süresi Ayarlar'daki değerle aynı kalsın
        if ((string) ($_POST['lesson_minutes'] ?? '') !== '') {
            $lesson = $this->intField('lesson_minutes', DersProgrami::MIN_LESSON, DersProgrami::MAX_LESSON, 'Ders süresi');
            DersProgrami::set($db, 'dp_tables', ['id' => $tid], ['lesson_minutes' => $lesson], $ops);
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

    /** Şubenin Alan değeri (açık kutu sayısı — kapalı sınıf kutuları düşülür). */
    private function classArea(\PDO $db, array $table, int $cid): int
    {
        $tid = (int) $table['id'];
        $dc  = (int) $table['day_count'];
        $pc  = (int) $table['period_count'];
        $st = $db->prepare("SELECT day_no, first_period, last_period FROM dp_class_days WHERE table_id = ? AND class_id = ?");
        $st->execute([$tid, $cid]);
        $days = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $days[(int) $r['day_no']] = [(int) $r['first_period'], (int) $r['last_period']];
        }
        $open = DersProgrami::openBoxes($days, $dc, $pc);
        $st2 = $db->prepare("SELECT day_no, period_no FROM dp_closed WHERE table_id = ? AND owner_type = 'sinif' AND owner_id = ? AND day_no <= ? AND period_no <= ?");
        $st2->execute([$tid, $cid, $dc, $pc]);
        $closedInOpen = 0;
        foreach ($st2->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            if (DersProgrami::classOpen(['range' => $days], (int) $c['day_no'], (int) $c['period_no'])) {
                $closedInOpen++;
            }
        }
        return max(0, $open - $closedInOpen);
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

    /** Öğretmenin güncellenmiş ders listesi açık kutusuna sığıyor mu denetler. */
    private function assertTeacherRoom(\PDO $db, array $table, int $uid, array $afterLessons): void
    {
        if ($uid <= 0) {
            return;
        }
        $total = DersProgrami::teacherTotals($afterLessons)[$uid] ?? 0;
        $area  = DersProgrami::teacherArea((int) $table['day_count'], (int) $table['period_count'], $this->closedCount($db, $table, 'ogretmen', $uid));
        if ($total > $area) {
            $st = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ? LIMIT 1");
            $st->execute([$uid]);
            $u = $st->fetch(\PDO::FETCH_ASSOC);
            $tname = $u ? trim($u['first_name'] . ' ' . $u['last_name']) : 'Öğretmen';
            throw new DersProgramiInput("{$tname} öğretmeninin boş yeri yok (açık {$area} saat, bu işlemle {$total} saat olur).");
        }
    }

    private function nextLessonOrder(\PDO $db, int $tid, int $cid): int
    {
        $st = $db->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM dp_lessons WHERE table_id = ? AND class_id = ?");
        $st->execute([$tid, $cid]);
        return (int) $st->fetchColumn() + 1;
    }

    /** Öğretmenin ya da şubenin programın gün/saat sınırı içindeki kapalı kutu sayısı. */
    private function closedCount(\PDO $db, array $table, string $type, int $id): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM dp_closed WHERE table_id = ? AND owner_type = ? AND owner_id = ? AND day_no <= ? AND period_no <= ?");
        $st->execute([(int) $table['id'], $type, $id, (int) $table['day_count'], (int) $table['period_count']]);
        return (int) $st->fetchColumn();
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
        $pattern = DersProgrami::parsePattern($c['pattern'], $c['hours'], (int) $table['period_count'], (int) $table['day_count']);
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
        $p      = DersProgrami::parsePattern((string) ($_POST['pattern'] ?? ''), $hours, (int) $table['period_count'], (int) $table['day_count']);
        if (!$p['ok']) {
            throw new DersProgramiInput((string) $p['error'], 'pattern');
        }
        $members = $this->lessonMembers($db, $tid, $lesson);
        $ids = array_map(static fn ($m) => $m['id'], $members);
        if ($hours !== $lesson['hours']) {
            $this->noPlacements($db, $ids);
        }
        if ($hours > $lesson['hours'] && $lesson['teacher'] > 0) {
            $mine = $this->lessonRows($db, $tid, 'l.teacher_id = ?', [$lesson['teacher']]);
            $after = array_map(static fn ($r) => in_array($r['id'], $ids, true) ? array_merge($r, ['hours' => $hours]) : $r, $mine);
            $this->assertTeacherRoom($db, $table, $lesson['teacher'], $after);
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
        if ($teacher !== null) {
            $mine = $this->lessonRows($db, $tid, 'l.teacher_id = ?', [$teacher]);
            $rowIds = array_map(static fn ($r) => $r['id'], $rows);
            $after = array_merge(
                array_values(array_filter($mine, static fn ($r) => !in_array($r['id'], $rowIds, true))),
                array_map(static fn ($r) => array_merge($r, ['group' => $gid, 'teacher' => $teacher]), $rows)
            );
            $this->assertTeacherRoom($db, $table, $teacher, $after);
        }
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
        $tUid = (int) ($rows[0]['teacher'] ?? 0);
        if ($tUid > 0) {
            $mine = $this->lessonRows($db, $tid, 'l.teacher_id = ?', [$tUid]);
            $rowIds = array_map(static fn ($r) => $r['id'], $rows);
            $after = array_map(static fn ($r) => in_array($r['id'], $rowIds, true) ? array_merge($r, ['group' => 0]) : $r, $mine);
            $this->assertTeacherRoom($db, $table, $tUid, $after);
        }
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
        // Öğretmen yalnız branşındaki dersi alır (branş tablosu kurulmadıysa kural uygulanmaz)
        if (TeacherAccounts::ready($db)) {
            $branches = TeacherAccounts::branchesFor($db, [$uid])[$uid] ?? [];
            if (!$branches) {
                throw new DersProgramiInput("{$tname} için branş seçilmemiş; önce Öğretmenler penceresinden branşını ekleyin.");
            }
            if (!isset($branches[$lesson['course']])) {
                throw new DersProgramiInput("{$lesson['course_name']} dersi {$tname} öğretmeninin branşında değil (branşı: " . implode(', ', $branches) . ').');
            }
        }
        $this->noPlacements($db, array_map(static fn ($m) => $m['id'], $members));
        // Öğretmenin boş yeri: Top. + bu ders ≤ açık kutu
        $mine = $this->lessonRows($db, $tid, 'l.teacher_id = ?', [$uid]);
        $memberIds = array_map(static fn ($m) => $m['id'], $members);
        $after = array_merge(
            array_values(array_filter($mine, static fn ($r) => !in_array($r['id'], $memberIds, true))),
            array_map(static fn ($m) => array_merge($m, ['teacher' => $uid]), $members)
        );
        $total = DersProgrami::teacherTotals($after)[$uid] ?? 0;
        $area  = DersProgrami::teacherArea((int) $table['day_count'], (int) $table['period_count'], $this->closedCount($db, $table, 'ogretmen', $uid));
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
        $this->noPlacements($db, array_map(static fn ($m) => $m['id'], $members));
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

    // ── Program ızgarası (3. aşama) ─────────────────────────────────

    /** Yerleşim satırları: lesson_id → [blok no → ['day','periods'=>[...], 'locked'=>bool]]. */
    private function blocksOf(\PDO $db, array $lessonIds): array
    {
        if (!$lessonIds) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($lessonIds), '?'));
        $st = $db->prepare("SELECT lesson_id, day_no, period_no, block_no, locked FROM dp_placements WHERE lesson_id IN ({$ph}) ORDER BY lesson_id, block_no, day_no, period_no");
        $st->execute(array_values($lessonIds));
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $b = &$out[(int) $r['lesson_id']][(int) $r['block_no']];
            $b['day'] = (int) $r['day_no'];
            $b['periods'][] = (int) $r['period_no'];
            $b['locked'] = !empty($b['locked']) || (int) $r['locked'] === 1;
            unset($b);
        }
        return $out;
    }

    /**
     * Uygunluk bağlamı (DersProgrami::cellProblem için). $exclude = [lesson ids, blok no]:
     * taşınan bloğun kendi hücreleri dolu sayılmaz.
     */
    private function placeCtx(\PDO $db, array $table, array $members, int $teacher, ?array $exclude = null): array
    {
        $tid = (int) $table['id'];
        $busy = function (string $col, int $id) use ($db, $tid, $exclude): array {
            $st = $db->prepare("SELECT p.lesson_id, p.block_no, p.day_no, p.period_no FROM dp_placements p JOIN dp_lessons l ON l.id = p.lesson_id WHERE l.table_id = ? AND l.{$col} = ?");
            $st->execute([$tid, $id]);
            $out = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                if ($exclude !== null && in_array((int) $r['lesson_id'], $exclude[0], true) && (int) $r['block_no'] === $exclude[1]) {
                    continue;
                }
                $out[$r['day_no'] . '-' . $r['period_no']] = true;
            }
            return $out;
        };
        $closed = function (string $type, int $id) use ($db, $tid): array {
            $st = $db->prepare("SELECT day_no, period_no FROM dp_closed WHERE table_id = ? AND owner_type = ? AND owner_id = ?");
            $st->execute([$tid, $type, $id]);
            $out = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $out[$r['day_no'] . '-' . $r['period_no']] = true;
            }
            return $out;
        };
        $classes = [];
        foreach ($members as $m) {
            $st = $db->prepare("SELECT day_no, first_period, last_period FROM dp_class_days WHERE table_id = ? AND class_id = ?");
            $st->execute([$tid, $m['class']]);
            $range = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $range[(int) $r['day_no']] = [(int) $r['first_period'], (int) $r['last_period']];
            }
            $classes[] = ['name' => $m['class_name'], 'range' => $range, 'closed' => $closed('sinif', $m['class']), 'busy' => $busy('class_id', $m['class'])];
        }
        return [
            'days'    => (int) $table['day_count'],
            'periods' => (int) $table['period_count'],
            'teacher' => ['closed' => $closed('ogretmen', $teacher), 'busy' => $busy('teacher_id', $teacher)],
            'classes' => $classes,
        ];
    }

    /** Yerleştirilecek dersi ve grubunu doğrular. @return array{0:array,1:list<array>} */
    private function placeableLesson(\PDO $db, int $tid, int $id): array
    {
        $lesson  = $this->lessonOrFail($db, $tid, $id);
        if ($lesson['teacher'] === 0) {
            throw new DersProgramiInput('Önce bu derse öğretmen atayın (Öğretmenlere Ders Atanması).');
        }
        $members = $this->lessonMembers($db, $tid, $lesson);
        if (count(array_unique(array_map(static fn ($m) => $m['hours'], $members))) > 1) {
            throw new DersProgramiInput('Ortak dersteki sınıfların haftalık saatleri farklı; önce Sınıflarda Okutulan Dersler\'den saatleri eşitleyin.');
        }
        return [$lesson, $members];
    }

    private function slotLabel(int $day, int $from, int $size): string
    {
        $d = DersProgrami::DAY_NAMES[$day][0] ?? ($day . '. gün');
        return $size > 1 ? "{$d} {$from}–" . ($from + $size - 1) . '. saat' : "{$d} {$from}. saat";
    }

    private function lessonTitle(array $lesson, array $members): string
    {
        return implode(', ', array_map(static fn ($m) => $m['class_name'], $members)) . ' · ' . $lesson['course_name'];
    }

    /** Öğretmenin günlük saat sınırı uyarısı (özel ayar, yoksa genel Otomat ayarı; elle yerleştirmede yalnız uyarır). */
    private function dailyWarning(\PDO $db, array $table, int $teacher, int $day): string
    {
        $st = $db->prepare("SELECT settings FROM dp_teachers WHERE table_id = ? AND user_id = ?");
        $st->execute([(int) $table['id'], $teacher]);
        $own = DersProgrami::decodeTeacherSettings((string) ($st->fetchColumn() ?: ''));
        $auto = DersProgrami::decodeAutoSettings((string) ($table['auto_settings'] ?? ''), (int) $table['period_count']);
        $max = DersProgrami::teacherDailyMax($own, $auto);
        $src = $own['gunluk_max'] > 0 ? 'özel ayardaki' : 'Otomat ayarındaki';
        if ($max < 1) {
            return '';
        }
        $st = $db->prepare("SELECT COUNT(DISTINCT p.period_no) FROM dp_placements p JOIN dp_lessons l ON l.id = p.lesson_id WHERE l.table_id = ? AND l.teacher_id = ? AND p.day_no = ?");
        $st->execute([(int) $table['id'], $teacher, $day]);
        $n = (int) $st->fetchColumn();
        return $n > $max ? " Öğretmenin bu günkü dersi {$n} saat oldu; {$src} sınır {$max} saat." : '';
    }

    /** Uygun kutuya dersin bir bloğunu yerleştirir (tıkla / Enter). */
    private function opPlace(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        [$lesson, $members] = $this->placeableLesson($db, $tid, (int) ($_POST['lesson_id'] ?? 0));
        $day    = $this->intField('day', 1, (int) $table['day_count'], 'Gün');
        $period = $this->intField('period', 1, (int) $table['period_count'], 'Saat');

        $ids    = array_map(static fn ($m) => $m['id'], $members);
        $blocks = $this->blocksOf($db, $ids);
        $mine   = $blocks[$lesson['id']] ?? [];
        $remaining = DersProgrami::remainingBlocks($lesson['pattern'], $lesson['hours'], array_map(static fn ($b) => count($b['periods']), $mine));
        if (!$remaining) {
            throw new DersProgramiInput('Bu dersin tüm saatleri yerleşmiş.');
        }
        // Yerleşme biçimi bir önceliktir: Shift ile (tek=1) bloktan yalnız bir saat konur (2 → 1+1).
        $single = !empty($_POST['tek']);
        $want   = (int) ($_POST['size'] ?? 0);
        if ($single) {
            $remaining = [1];
        } elseif ($want > 0) {
            if (!in_array($want, $remaining, true)) {
                throw new DersProgramiInput("Bu dersin yerleşmemiş {$want} saatlik bloğu yok.");
            }
            $remaining = [$want];
        }
        $ctx = $this->placeCtx($db, $table, $members, $lesson['teacher']);
        $fit = DersProgrami::fitBlock($ctx, $day, $period, $remaining);
        if ($fit['size'] === 0) {
            $hint = min($remaining) > 1 && DersProgrami::blockProblem($ctx, $day, $period, 1) === null
                ? ' Buraya tek saat koymak için Shift ile tıklayın ya da bırakın.' : '';
            throw new DersProgramiInput($fit['error'] . $hint);
        }
        $size = $fit['size'];
        $no = 0;
        foreach ($blocks as $bs) {
            $no = max($no, ...array_keys($bs));
        }
        $no++;
        $sameDay = false;
        foreach ($mine as $b) {
            $sameDay = $sameDay || $b['day'] === $day;
        }
        foreach ($members as $m) {
            for ($i = 0; $i < $size; $i++) {
                DersProgrami::set($db, 'dp_placements', ['lesson_id' => $m['id'], 'day_no' => $day, 'period_no' => $period + $i],
                    ['table_id' => $tid, 'block_no' => $no, 'locked' => 0], $ops);
            }
        }
        $title = $this->lessonTitle($lesson, $members);
        $slot  = $this->slotLabel($day, $period, $size);
        $warn  = ($sameDay ? ' Bu dersin aynı günde başka bloğu da var.' : '') . $this->dailyWarning($db, $table, $lesson['teacher'], $day);
        return ['label' => "Yerleştirildi: {$title} ({$slot})", 'message' => "{$title} → {$slot}." . $warn, 'select' => $lesson['id']];
    }

    /** Bloğu programdan kaldırır (çift tık / F7); ders listeye döner. */
    private function opUnplace(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid     = (int) $table['id'];
        $lesson  = $this->lessonOrFail($db, $tid, (int) ($_POST['lesson_id'] ?? 0));
        $members = $this->lessonMembers($db, $tid, $lesson);
        $blockNo = (int) ($_POST['block'] ?? 0);
        $blocks  = $this->blocksOf($db, array_map(static fn ($m) => $m['id'], $members));
        $b = $blocks[$lesson['id']][$blockNo] ?? null;
        if ($b === null) {
            throw new DersProgramiInput('Bu yerleşim bulunamadı; ekran yenilendi.');
        }
        foreach ($members as $m) {
            foreach ($blocks[$m['id']][$blockNo]['periods'] ?? [] as $p) {
                DersProgrami::set($db, 'dp_placements', ['lesson_id' => $m['id'], 'day_no' => $blocks[$m['id']][$blockNo]['day'], 'period_no' => $p], null, $ops);
            }
        }
        $title = $this->lessonTitle($lesson, $members);
        $slot  = $this->slotLabel($b['day'], min($b['periods']), count($b['periods']));
        return ['label' => "Programdan kaldırıldı: {$title} ({$slot})", 'message' => "{$title} ({$slot}) programdan kaldırıldı.", 'select' => $lesson['id']];
    }

    /** Bloğu başka kutuya taşır (sürükle-bırak). Kilit korunur. */
    private function opPlaceMove(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        [$lesson, $members] = $this->placeableLesson($db, $tid, (int) ($_POST['lesson_id'] ?? 0));
        $blockNo = (int) ($_POST['block'] ?? 0);
        $day     = $this->intField('day', 1, (int) $table['day_count'], 'Gün');
        $period  = $this->intField('period', 1, (int) $table['period_count'], 'Saat');
        $ids     = array_map(static fn ($m) => $m['id'], $members);
        $blocks  = $this->blocksOf($db, $ids);
        $b = $blocks[$lesson['id']][$blockNo] ?? null;
        if ($b === null) {
            throw new DersProgramiInput('Bu yerleşim bulunamadı; ekran yenilendi.');
        }
        $size = count($b['periods']);
        if ($b['day'] === $day && min($b['periods']) === $period) {
            return ['label' => '', 'message' => 'Ders aynı yerde kaldı.', 'select' => $lesson['id']];
        }
        $why = DersProgrami::blockProblem($this->placeCtx($db, $table, $members, $lesson['teacher'], [$ids, $blockNo]), $day, $period, $size);
        if ($why !== null) {
            throw new DersProgramiInput($why);
        }
        foreach ($members as $m) {
            $mb = $blocks[$m['id']][$blockNo] ?? null;
            foreach ($mb['periods'] ?? [] as $p) {
                DersProgrami::set($db, 'dp_placements', ['lesson_id' => $m['id'], 'day_no' => $mb['day'], 'period_no' => $p], null, $ops);
            }
        }
        foreach ($members as $m) {
            $locked = !empty($blocks[$m['id']][$blockNo]['locked']) ? 1 : 0;
            for ($i = 0; $i < $size; $i++) {
                DersProgrami::set($db, 'dp_placements', ['lesson_id' => $m['id'], 'day_no' => $day, 'period_no' => $period + $i],
                    ['table_id' => $tid, 'block_no' => $blockNo, 'locked' => $locked], $ops);
            }
        }
        $sameDay = false;
        foreach ($blocks[$lesson['id']] ?? [] as $bno => $ob) {
            if ((int) $bno !== $blockNo && (int) $ob['day'] === $day) {
                $sameDay = true;
                break;
            }
        }
        $title = $this->lessonTitle($lesson, $members);
        $from  = $this->slotLabel($b['day'], min($b['periods']), $size);
        $to    = $this->slotLabel($day, $period, $size);
        $warn  = ($sameDay ? ' Bu dersin aynı günde başka bloğu da var.' : '') . $this->dailyWarning($db, $table, $lesson['teacher'], $day);
        return ['label' => "Taşındı: {$title} ({$from} → {$to})", 'message' => "{$title} {$to} kutusuna taşındı." . $warn, 'select' => $lesson['id']];
    }

    /** Bloğu kilitler / kilidini açar (kilit Otomat'tan ve Öğretmen düğmesinden korur). */
    private function opLock(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid     = (int) $table['id'];
        $lesson  = $this->lessonOrFail($db, $tid, (int) ($_POST['lesson_id'] ?? 0));
        $members = $this->lessonMembers($db, $tid, $lesson);
        $blockNo = (int) ($_POST['block'] ?? 0);
        $blocks  = $this->blocksOf($db, array_map(static fn ($m) => $m['id'], $members));
        $b = $blocks[$lesson['id']][$blockNo] ?? null;
        if ($b === null) {
            throw new DersProgramiInput('Bu yerleşim bulunamadı; ekran yenilendi.');
        }
        $lock = $b['locked'] ? 0 : 1;
        foreach ($members as $m) {
            $mb = $blocks[$m['id']][$blockNo] ?? null;
            foreach ($mb['periods'] ?? [] as $p) {
                DersProgrami::set($db, 'dp_placements', ['lesson_id' => $m['id'], 'day_no' => $mb['day'], 'period_no' => $p], ['locked' => $lock], $ops);
            }
        }
        $title = $this->lessonTitle($lesson, $members);
        $slot  = $this->slotLabel($b['day'], min($b['periods']), count($b['periods']));
        return [
            'label'   => ($lock ? 'Kilitlendi: ' : 'Kilit açıldı: ') . "{$title} ({$slot})",
            'message' => $lock ? "{$title} ({$slot}) kilitlendi." : "{$title} ({$slot}) kilidi açıldı.",
            'select'  => $lesson['id'],
        ];
    }

    /** @return array{0:string,1:string,2:int} [tür, ad, id] öğretmen ya da şube */
    private function owner(\PDO $db, int $tid): array
    {
        $type = (string) ($_POST['owner_type'] ?? '');
        $id   = (int) ($_POST['owner_id'] ?? 0);
        if ($type === 'ogretmen') {
            [, $name] = $this->dpTeacher($db, $tid, $id);
            return [$type, $name, $id];
        }
        if ($type === 'sinif') {
            [, $name] = $this->dpRow($db, $tid, 'dp_classes', 'class_id', 'classes', $id, 'Şube');
            return [$type, $name, $id];
        }
        throw new DersProgramiInput('Öğretmen ya da şube seçin.');
    }

    /** F8: seçili öğretmenin ya da şubenin kutusunu kapatır / açar. */
    private function opCloseToggle(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        [$type, $name, $id] = $this->owner($db, $tid);
        $day    = $this->intField('day', 1, (int) $table['day_count'], 'Gün');
        $period = $this->intField('period', 1, (int) $table['period_count'], 'Saat');
        $key = ['table_id' => $tid, 'owner_type' => $type, 'owner_id' => $id, 'day_no' => $day, 'period_no' => $period];

        $st = $db->prepare("SELECT COUNT(*) FROM dp_closed WHERE table_id = ? AND owner_type = ? AND owner_id = ? AND day_no = ? AND period_no = ?");
        $st->execute(array_values($key));
        $isClosed = (int) $st->fetchColumn() > 0;
        $slot = $this->slotLabel($day, $period, 1);
        $who  = $type === 'ogretmen' ? "{$name} öğretmeni" : "{$name} sınıfı";

        if ($isClosed) {
            DersProgrami::set($db, 'dp_closed', $key, null, $ops);
            return ['label' => "Kutu açıldı: {$who} · {$slot}", 'message' => "{$who} için {$slot} açıldı."];
        }
        $col = $type === 'ogretmen' ? 'teacher_id' : 'class_id';
        $st = $db->prepare("SELECT COUNT(*) FROM dp_placements p JOIN dp_lessons l ON l.id = p.lesson_id WHERE l.table_id = ? AND l.{$col} = ? AND p.day_no = ? AND p.period_no = ?");
        $st->execute([$tid, $id, $day, $period]);
        if ((int) $st->fetchColumn() > 0) {
            throw new DersProgramiInput("{$slot} kutusunda ders var; kapatmak için önce dersi kaldırın.");
        }
        DersProgrami::set($db, 'dp_closed', $key, [], $ops);
        $warn = '';
        if ($type === 'ogretmen') {
            $tArea = DersProgrami::teacherArea((int) $table['day_count'], (int) $table['period_count'], $this->closedCount($db, $table, 'ogretmen', $id));
            $tTot  = DersProgrami::teacherTotals($this->lessonRows($db, $tid, 'l.teacher_id = ?', [$id]))[$id] ?? 0;
            if ($tTot > $tArea) {
                $warn = " Uyarı: öğretmenin açık saati ({$tArea}) atanan ders toplamından ({$tTot}) az kaldı.";
            }
        } else {
            $cArea = $this->classArea($db, $table, $id);
            $cTot  = $this->classTotal($db, $tid, $id);
            if ($cTot > $cArea) {
                $warn = " Uyarı: sınıfın açık saati ({$cArea}) okutulan ders toplamından ({$cTot}) az kaldı.";
            }
        }
        return ['label' => "Kutu kapatıldı: {$who} · {$slot}", 'message' => "{$who} için {$slot} kapatıldı." . $warn];
    }

    /**
     * Tümünü temizle: programdaki TÜM yerleşimleri kaldırır (kilitliler isteğe bağlı);
     * dersler, öğretmen atamaları, kapalı kutular ve ayarlar silinmez. Tek geri alınabilir adım.
     */
    private function opClearProgram(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        $withLocked = (string) ($_POST['with_locked'] ?? '') === '1';
        $st = $db->prepare("SELECT p.lesson_id, p.day_no, p.period_no, p.locked, l.group_id, p.block_no
            FROM dp_placements p JOIN dp_lessons l ON l.id = p.lesson_id
            WHERE l.table_id = ? ORDER BY p.lesson_id, p.block_no, p.day_no, p.period_no");
        $st->execute([$tid]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        // Kilit blok bazındadır: bloğun bir saati kilitliyse blok kilitli sayılır
        $lockedBlock = [];
        foreach ($rows as $r) {
            if ((int) $r['locked'] === 1) {
                $lockedBlock[(int) $r['lesson_id'] . '-' . (int) $r['block_no']] = true;
            }
        }
        $removed = 0;
        $kept    = 0;
        $seen    = [];
        foreach ($rows as $r) {
            $lid  = (int) $r['lesson_id'];
            $isLk = isset($lockedBlock[$lid . '-' . (int) $r['block_no']]);
            // Ortak derste her saat tek sayılır (grubun tüm sınıfları aynı kutuyu tutar)
            $unit = ((int) ($r['group_id'] ?? 0) > 0 ? 'g' . (int) $r['group_id'] : 'l' . $lid) . '-' . (int) $r['day_no'] . '-' . (int) $r['period_no'];
            $count = !isset($seen[$unit]);
            $seen[$unit] = true;
            if ($isLk && !$withLocked) {
                $kept += $count ? 1 : 0;
                continue;
            }
            $removed += $count ? 1 : 0;
            DersProgrami::set($db, 'dp_placements', ['lesson_id' => $lid, 'day_no' => (int) $r['day_no'], 'period_no' => (int) $r['period_no']], null, $ops);
        }
        $msg = $removed > 0 ? "Programdan {$removed} saat kaldırıldı." : 'Programda kaldırılacak ders yok.';
        if ($kept > 0) {
            $msg .= " Kilitli {$kept} saat yerinde kaldı.";
        }
        return ['label' => "Tüm program temizlendi ({$removed} saat)", 'message' => $msg];
    }

    /** Öğretmene Özel Ayarlar (Otomat kullanır; genel ayarı ezer). */
    private function opTeacherSettings(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid = (int) $table['id'];
        $uid = (int) ($_POST['teacher_id'] ?? 0);
        [$dpId, $name] = $this->dpTeacher($db, $tid, $uid);
        $pc  = (int) $table['period_count'];
        $max = $this->intField('gunluk_max', 0, $pc, 'Günde en çok ders saati');
        $in  = ['bosluk' => (string) ($_POST['bosluk'] ?? ''), 'farkli_gun' => (string) ($_POST['farkli_gun'] ?? ''), 'gunluk_max' => $max];
        foreach (['bosluk', 'farkli_gun'] as $k) {
            if (!in_array($in[$k], ['', 'E', 'H'], true)) {
                throw new DersProgramiInput('Geçersiz seçim.', $k);
            }
        }
        DersProgrami::set($db, 'dp_teachers', ['id' => $dpId], ['settings' => DersProgrami::encodeTeacherSettings($in)], $ops);
        return ['label' => 'Özel ayarlar: ' . $name, 'message' => $name . ' için özel ayarlar kaydedildi.', 'select' => $uid];
    }

    // ── Otomat (4. aşama) ───────────────────────────────────────────

    /** Otomat Ayarları (genel; öğretmene özel ayarlar bunları ezer). */
    private function opAutoSettings(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $pc = (int) $table['period_count'];
        $in = [];
        foreach (['bosluk', 'farkli_gun', 'bol', 'grup_farkli', 'gun_ara'] as $k) {
            $v = (string) ($_POST[$k] ?? '');
            if (!in_array($v, ['E', 'H'], true)) {
                throw new DersProgramiInput('Geçersiz seçim.', $k);
            }
            $in[$k] = $v;
        }
        $in['hafta_bosluk'] = $this->intField('hafta_bosluk', 0, 99, 'Haftada en çok boşluk');
        $in['ara_bosluk']   = $this->intField('ara_bosluk', 0, $pc, 'İki ders arasında en çok boşluk');
        $in['gunluk_max']   = $this->intField('gunluk_max', 0, $pc, 'Öğretmene günde en çok ders');
        DersProgrami::set($db, 'dp_tables', ['id' => (int) $table['id']], ['auto_settings' => DersProgrami::encodeAutoSettings($in, $pc)], $ops);
        return ['label' => 'Otomat ayarları değiştirildi', 'message' => 'Otomat ayarları kaydedildi.'];
    }

    /**
     * Otomat / Öğretmen sonucunu yazar. Tarayıcı programın son hâlini gönderir
     * (plan = [[ders, gün, saat, blok, kilit], ...]); sunucu kuralları yeniden denetler,
     * farkı tek geri alınabilir adım olarak yazar.
     */
    private function opAutoApply(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid  = (int) $table['id'];
        $mode = (string) ($_POST['mode'] ?? '') === 'ogretmen' ? 'ogretmen' : 'otomat';
        $plan = json_decode((string) ($_POST['plan'] ?? ''), true);
        if (!is_array($plan) || count($plan) > 20000) {
            throw new DersProgramiInput('Otomat sonucu okunamadı; ekranı yenileyip yeniden deneyin.');
        }
        $teacherName = '';
        $scopeTeacherId = 0;
        if ($mode === 'ogretmen') {
            $scopeTeacherId = (int) ($_POST['teacher_id'] ?? 0);
            [, $teacherName] = $this->dpTeacher($db, $tid, $scopeTeacherId);
        }

        $ctx = $this->autoCtx($db, $table);
        if ($mode === 'ogretmen') {
            $ctx['scope_teacher'] = $scopeTeacherId;
        }
        $st = $db->prepare("SELECT lesson_id, day_no, period_no, block_no, locked FROM dp_placements WHERE table_id = ?");
        $st->execute([$tid]);
        $before = array_map(static fn ($r) => [(int) $r['lesson_id'], (int) $r['day_no'], (int) $r['period_no'], (int) $r['block_no'], (int) $r['locked']], $st->fetchAll(\PDO::FETCH_ASSOC));
        $after = [];
        foreach ($plan as $row) {
            if (!is_array($row) || count($row) < 4) {
                throw new DersProgramiInput('Otomat sonucu bozuk; ekranı yenileyip yeniden deneyin.');
            }
            $after[] = [(int) $row[0], (int) $row[1], (int) $row[2], (int) $row[3], !empty($row[4]) ? 1 : 0];
        }
        $errs = DersProgrami::autoCheck($ctx, $before, $after);
        if ($errs) {
            throw new DersProgramiInput('Otomat sonucu kurallara uymuyor, kaydedilmedi: ' . implode(' ', array_slice($errs, 0, 3)));
        }

        $old = [];
        foreach ($before as $r) {
            $old[$r[0] . ':' . $r[1] . ':' . $r[2]] = $r;
        }
        $new = [];
        foreach ($after as $r) {
            $new[$r[0] . ':' . $r[1] . ':' . $r[2]] = $r;
        }
        $added = 0;
        $removed = 0;
        foreach ($old as $k => $r) {
            if (!isset($new[$k])) {
                DersProgrami::set($db, 'dp_placements', ['lesson_id' => $r[0], 'day_no' => $r[1], 'period_no' => $r[2]], null, $ops);
                $removed++;
            }
        }
        foreach ($new as $k => $r) {
            $o = $old[$k] ?? null;
            if ($o !== null && $o[3] === $r[3] && $o[4] === $r[4]) {
                continue;
            }
            DersProgrami::set($db, 'dp_placements', ['lesson_id' => $r[0], 'day_no' => $r[1], 'period_no' => $r[2]],
                ['table_id' => $tid, 'block_no' => $r[3], 'locked' => $r[4]], $ops);
            if ($o === null) {
                $added++;
            }
        }

        // Saat sayısı birim başına (ortak ders bir kez): yerleşen / kalan.
        $unitHours = static function (array $rows) use ($ctx): int {
            $seen = [];
            foreach ($rows as $r) {
                $g = (int) ($ctx['lessons'][$r[0]]['group'] ?? 0);
                $seen[($g > 0 ? 'g' . $g : 'l' . $r[0]) . ':' . $r[1] . ':' . $r[2]] = true;
            }
            return count($seen);
        };
        $net = $unitHours($after) - $unitHours($before);
        $who = $mode === 'ogretmen' ? $teacherName . ' öğretmeni' : 'Otomat';
        $label = $mode === 'ogretmen' ? "Öğretmen: {$teacherName} ({$net} saat yerleşti)" : "Otomat: {$net} saat yerleşti";
        $message = $ops ? "{$who}: {$net} saat yerleşti." : "{$who}: yerleştirilecek uygun ders bulunamadı.";
        return [
            'label'   => $label,
            'message' => $message,
            'audit'   => $ops ? [['DP_AUTO', 'ders_programi', 'dp_table', $tid, null, [
                'kip' => $mode, 'ogretmen' => $mode === 'ogretmen' ? (int) ($_POST['teacher_id'] ?? 0) : null,
                'yerlesen_saat' => $net, 'eklenen' => $added, 'kaldirilan' => $removed, 'donem' => $termId,
            ]]] : [],
        ];
    }

    /** autoCheck() bağlamı: programdaki dersler, sınıf saatleri, kapalı kutular, günlük sınırlar. */
    private function autoCtx(\PDO $db, array $table): array
    {
        $tid = (int) $table['id'];
        $pc  = (int) $table['period_count'];
        $lessons = [];
        $st = $db->prepare("SELECT id, class_id, teacher_id, group_id, hours FROM dp_lessons WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $lessons[(int) $l['id']] = [
                'class' => (int) $l['class_id'], 'teacher' => (int) ($l['teacher_id'] ?? 0),
                'group' => (int) ($l['group_id'] ?? 0), 'hours' => (int) $l['hours'],
            ];
        }
        $classDays = [];
        $st = $db->prepare("SELECT class_id, day_no, first_period, last_period FROM dp_class_days WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $classDays[(int) $r['class_id']][(int) $r['day_no']] = [(int) $r['first_period'], (int) $r['last_period']];
        }
        $closed = ['ogretmen' => [], 'sinif' => []];
        $st = $db->prepare("SELECT owner_type, owner_id, day_no, period_no FROM dp_closed WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            if (isset($closed[$c['owner_type']])) {
                $closed[$c['owner_type']][(int) $c['owner_id']][] = [(int) $c['day_no'], (int) $c['period_no']];
            }
        }
        $live = static function (\PDO $db, string $sql, int $tid): array {
            $st = $db->prepare($sql);
            $st->execute([$tid]);
            return array_fill_keys(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN)), true);
        };
        $auto  = DersProgrami::decodeAutoSettings((string) ($table['auto_settings'] ?? ''), $pc);
        $daily = [];
        $st = $db->prepare("SELECT user_id, settings FROM dp_teachers WHERE table_id = ?");
        $st->execute([$tid]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $t) {
            $daily[(int) $t['user_id']] = DersProgrami::teacherDailyMax(DersProgrami::decodeTeacherSettings((string) ($t['settings'] ?? '')), $auto);
        }
        return [
            'day_count'     => (int) $table['day_count'],
            'period_count'  => $pc,
            'lessons'       => $lessons,
            'class_days'    => $classDays,
            'closed'        => $closed,
            'daily_max'     => $daily,
            'live_classes'  => $live($db, "SELECT class_id FROM dp_classes WHERE table_id = ? AND removed = 0", $tid),
            'live_teachers' => $live($db, "SELECT user_id FROM dp_teachers WHERE table_id = ? AND removed = 0", $tid),
        ];
    }

    /** Yeni Tablo: işaretlenenleri siler (program, kapalı alanlar, özel ayarlar); veriyi silmez, tek adım. */
    private function opNewTable(\PDO $db, array $table, int $termId, array &$ops): array
    {
        $tid    = (int) $table['id'];
        $prog   = (string) ($_POST['sil_program'] ?? '') === '1';
        $keep   = (string) ($_POST['kilitli_kalsin'] ?? '') === '1';
        $closed = (string) ($_POST['sil_kapali'] ?? '') === '1';
        $spec   = (string) ($_POST['sil_ozel'] ?? '') === '1';
        if (!$prog && !$closed && !$spec) {
            throw new DersProgramiInput('Silinecek en az bir seçeneği işaretleyin.');
        }
        $n = ['program' => 0, 'kilitli_korunan' => 0, 'kapali' => 0, 'ozel' => 0];
        if ($prog) {
            $st = $db->prepare("SELECT lesson_id, day_no, period_no, block_no, locked FROM dp_placements WHERE table_id = ?");
            $st->execute([$tid]);
            $pRows = $st->fetchAll(\PDO::FETCH_ASSOC);
            $lockedBlock = [];
            foreach ($pRows as $r) {
                if ((int) $r['locked'] === 1) {
                    $lockedBlock[(int) $r['lesson_id'] . '-' . (int) $r['block_no']] = true;
                }
            }
            foreach ($pRows as $r) {
                $isLk = isset($lockedBlock[(int) $r['lesson_id'] . '-' . (int) $r['block_no']]);
                if ($keep && $isLk) {
                    $n['kilitli_korunan']++;
                    continue;
                }
                DersProgrami::set($db, 'dp_placements', ['lesson_id' => (int) $r['lesson_id'], 'day_no' => (int) $r['day_no'], 'period_no' => (int) $r['period_no']], null, $ops);
                $n['program']++;
            }
        }
        if ($closed) {
            $st = $db->prepare("SELECT owner_type, owner_id, day_no, period_no FROM dp_closed WHERE table_id = ?");
            $st->execute([$tid]);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                DersProgrami::set($db, 'dp_closed', [
                    'table_id' => $tid, 'owner_type' => (string) $r['owner_type'], 'owner_id' => (int) $r['owner_id'],
                    'day_no' => (int) $r['day_no'], 'period_no' => (int) $r['period_no'],
                ], null, $ops);
                $n['kapali']++;
            }
        }
        if ($spec) {
            $st = $db->prepare("SELECT id FROM dp_teachers WHERE table_id = ? AND settings IS NOT NULL");
            $st->execute([$tid]);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $dpId) {
                DersProgrami::set($db, 'dp_teachers', ['id' => (int) $dpId], ['settings' => null], $ops);
                $n['ozel']++;
            }
        }
        $parts = [];
        if ($prog) {
            $parts[] = "{$n['program']} yerleşim silindi" . ($n['kilitli_korunan'] ? " ({$n['kilitli_korunan']} kilitli kaldı)" : '');
        }
        if ($closed) {
            $parts[] = "{$n['kapali']} kapalı kutu açıldı";
        }
        if ($spec) {
            $parts[] = "{$n['ozel']} öğretmenin özel ayarı silindi";
        }
        $summary = implode(', ', $parts);
        return [
            'label'   => 'Yeni tablo: ' . $summary,
            'message' => 'Yeni tablo hazır: ' . $summary . '. Geri al ile geri dönebilirsiniz.',
            'audit'   => [['DP_NEW_TABLE', 'ders_programi', 'dp_table', $tid, null, $n + ['donem' => $termId]]],
        ];
    }


    // ────────────────────────────────────────────────────────────────
    // 5. AŞAMA: SÜRÜMLER, KAYDET VE YAYINLA, DERS ÖNCESİ BİLDİRİM
    // ────────────────────────────────────────────────────────────────

    /** Menüdeki kısa bilgi (her payload'da; ağır hesap yok). */
    private function yayinLight(\PDO $db, array $table): array
    {
        if (!DersProgramiYayin::ready($db)) {
            return ['ready' => false, 'can_publish' => false, 'published' => null, 'pending' => null];
        }
        return ['ready' => true, 'can_publish' => Auth::can('dp_publish')] + DersProgramiYayin::current($db, (int) $table['id']);
    }

    /** Sürümler penceresi + yayın penceresi verisi. */
    private function yayinInfo(\PDO $db, array $table, int $termId): array
    {
        $tid  = (int) $table['id'];
        $snap = DersProgramiYayin::snapshot($db, $table, TermController::termById($termId));
        return [
            'ready'       => true,
            'can_publish' => Auth::can('dp_publish'),
            'can_delete'  => PermissionCatalog::allows('dp_delete'),
            'can_update'  => Auth::can('dp_update'),
            'versions'    => DersProgramiYayin::listVersions($db, $tid),
            'check'       => DersProgramiYayin::checkSnapshot($snap),
            'remind'      => DersProgramiYayin::remindInfo($db, $table),
            'today'       => date('Y-m-d'),
        ] + DersProgramiYayin::current($db, $tid);
    }

    private function yayinGuard(\PDO $db): void
    {
        if (!DersProgramiYayin::ready($db)) {
            $this->jsonError('Yayınlama için Süper Admin › Migrasyon Merkezi › «Ders Programı Modülü» kartının yeniden çalıştırılması gerekiyor.', 409);
        }
    }

    /** GET: sürümler, yayın denetimi, hatırlatma ayarı. */
    public function surumler(array $params = []): void
    {
        $db = $this->guardJson();
        $this->yayinGuard($db);
        $termId = $this->termOrFail();
        $table  = DersProgrami::table($db, $termId);
        try {
            $this->json(['success' => true, 'yayin' => $this->yayinInfo($db, $table, $termId)]);
        } catch (\Throwable $e) {
            $this->jsonError('Sürümler okunamadı.' . $this->errorDetail($e, 'ders_programi_surumler'), 500);
        }
    }

    /** POST: islem = yedek_al | dosya_yukle | sil | iptal | yayinla | hatirlatma */
    public function surum(array $params = []): void
    {
        $db = $this->guardJson();
        CSRF::verifyOrFail();
        $this->yayinGuard($db);
        $termId = $this->termOrFail();
        $islem  = (string) ($_POST['islem'] ?? '');
        $need   = in_array($islem, ['yayinla', 'iptal', 'hatirlatma'], true) ? 'dp_publish' : 'dp_update';
        if (!in_array($islem, ['yedek_al', 'dosya_yukle', 'sil', 'iptal', 'yayinla', 'hatirlatma'], true)) {
            $this->jsonError('Bilinmeyen işlem.', 400);
        }
        if ($islem === 'sil') {
            PermissionCatalog::requireNew('dp_delete'); // v95: yedek silme yalnız müdürde
        } elseif (!Auth::can($need)) {
            $this->jsonError($need === 'dp_publish' ? 'Ders programını yayınlama yetkiniz yok.' : 'Ders programını düzenleme yetkiniz yok.', 403);
        }
        $table = DersProgrami::table($db, $termId);
        $tid   = (int) $table['id'];
        $uid   = (int) Auth::id();
        $message = '';
        try {
            $db->beginTransaction();
            $message = match ($islem) {
                'yedek_al'    => $this->doBackup($db, $table, $termId, $uid),
                'dosya_yukle' => $this->doUpload($db, $tid, $uid),
                'sil'         => $this->doDelete($db, $tid),
                'iptal'       => $this->doCancel($db, $tid),
                'yayinla'     => $this->doPublish($db, $table, $termId, $uid),
                'hatirlatma'  => $this->doRemind($db, $table),
            };
            $db->commit();
        } catch (DersProgramiStale $e) {
            $this->rollback($db);
            $fresh = DersProgrami::table($db, $termId);
            $this->jsonError('Program bu arada başka bir kullanıcı tarafından değiştirildi. Ekran yenilendi; yayınlamadan önce programa yeniden bakın.', 409, [
                'data'  => $this->payload($db, $termId, false),
                'yayin' => $this->yayinInfo($db, $fresh, $termId),
            ]);
        } catch (DersProgramiInput $e) {
            $this->rollback($db);
            $extra = ['field' => $e->field];
            if ($e->field === 'onay') {
                $extra['needs_confirm'] = true;
            }
            $this->jsonError($e->getMessage(), 422, $extra);
        } catch (\Throwable $e) {
            $this->rollback($db);
            $this->jsonError('İşlem yapılamadı; hiçbir şey değişmedi.' . $this->errorDetail($e, 'ders_programi_surum'), 500);
        }
        WebPush::flush();
        $table = DersProgrami::table($db, $termId);
        $this->json([
            'success' => true,
            'message' => $message,
            'yayin'   => $this->yayinInfo($db, $table, $termId),
            'data'    => $this->payload($db, $termId, false),
        ]);
    }

    /** GET: sürümü dosya olarak indir (.json). */
    public function surumIndir(array $params = []): void
    {
        $db = $this->guardJson();
        if (!DersProgramiYayin::ready($db)) {
            $this->jsonError('Yayınlama kartı çalıştırılmadı.', 409);
        }
        $termId = $this->termOrFail();
        $table  = DersProgrami::table($db, $termId);
        $v = DersProgramiYayin::getVersion($db, (int) $table['id'], (int) ($params['id'] ?? 0));
        if (!$v) {
            $this->jsonError('Sürüm bulunamadı.', 404);
        }
        try {
            $snap = DersProgramiYayin::decodeSnapshot((string) $v['snapshot']);
        } catch (\Throwable $e) {
            $this->jsonError('Bu sürümün kaydı okunamadı.', 422);
        }
        AuditService::log('DP_VERSION_DOWNLOAD', 'ders_programi', 'dp_table', (int) $table['id'], null, ['surum' => (int) $v['version_no']]);
        $name = 'ders-programi-surum-' . (int) $v['version_no'] . '-' . date('Ymd', strtotime((string) $v['created_at'])) . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    private function versionName(string $fallback): string
    {
        $name = $this->textField('ad', DersProgramiYayin::NAME_MAX, 'Sürüm adı', false);
        return $name !== '' ? $name : $fallback;
    }

    private function doBackup(\PDO $db, array $table, int $termId, int $uid): string
    {
        $snap = DersProgramiYayin::snapshot($db, $table, TermController::termById($termId));
        $name = $this->versionName('YEDEK ' . date('d.m.Y H:i'));
        $id   = DersProgramiYayin::createVersion($db, (int) $table['id'], $snap, $name, 'yedek', 'elle', $uid);
        AuditService::log('DP_BACKUP', 'ders_programi', 'dp_table', (int) $table['id'], null, ['surum_id' => $id]);
        return 'Yedek alındı: ' . $name . '.';
    }

    private function doUpload(\PDO $db, int $tid, int $uid): string
    {
        $f = $_FILES['dosya'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            throw new DersProgramiInput('Yedek dosyası seçin.', 'dosya');
        }
        if ((int) $f['size'] > DersProgramiYayin::MAX_FILE) {
            throw new DersProgramiInput('Dosya en çok 5 MB olabilir.', 'dosya');
        }
        try {
            $snap = DersProgramiYayin::normalizeSnapshot(json_decode((string) file_get_contents((string) $f['tmp_name']), true));
        } catch (\InvalidArgumentException $e) {
            throw new DersProgramiInput($e->getMessage(), 'dosya');
        }
        $name = $this->versionName('DOSYADAN ' . date('d.m.Y H:i'));
        $id   = DersProgramiYayin::createVersion($db, $tid, $snap, $name, 'yedek', 'dosya', $uid);
        AuditService::log('DP_BACKUP_UPLOAD', 'ders_programi', 'dp_table', $tid, null, ['surum_id' => $id]);
        return 'Dosya yedek olarak eklendi: ' . $name . '. Programa geçirmek için listeden «Geri yükle»yi seçin.';
    }

    private function lockedVersion(\PDO $db, int $tid): array
    {
        $id = (int) ($_POST['id'] ?? 0);
        $st = $db->prepare("SELECT * FROM dp_versions WHERE id = ? AND table_id = ? FOR UPDATE");
        $st->execute([$id, $tid]);
        $v = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$v) {
            throw new DersProgramiInput('Sürüm bulunamadı.');
        }
        return $v;
    }

    private function doDelete(\PDO $db, int $tid): string
    {
        $v = $this->lockedVersion($db, $tid);
        if (in_array((string) $v['status'], ['yayinda', 'bekliyor'], true)) {
            throw new DersProgramiInput('Yayındaki ya da tarihini bekleyen sürüm silinemez.');
        }
        $vTitle = (int) $v['version_no'] . '. SÜRÜM' . (trim((string) ($v['name'] ?? '')) !== '' ? ' — ' . trim((string) $v['name']) : '');
        TrashBin::remove($db, 'dp_surum', $vTitle, [['dp_versions', 'id = ?', [(int) $v['id']]]], [], Auth::id());
        AuditService::log('DP_VERSION_DELETE', 'ders_programi', 'dp_table', $tid, ['surum' => (int) $v['version_no'], 'durum' => (string) $v['status']], null);
        return (int) $v['version_no'] . '. sürüm silindi.';
    }

    private function doCancel(\PDO $db, int $tid): string
    {
        $v = $this->lockedVersion($db, $tid);
        if ((string) $v['status'] !== 'bekliyor') {
            throw new DersProgramiInput('Yalnız tarihini bekleyen yayın iptal edilebilir.');
        }
        $db->prepare("UPDATE dp_versions SET status = 'iptal' WHERE id = ?")->execute([(int) $v['id']]);
        AuditService::log('DP_PUBLISH_CANCEL', 'ders_programi', 'dp_table', $tid, null, ['surum' => (int) $v['version_no']]);
        return 'Bekleyen yayın iptal edildi; şu anki program geçerli kalır.';
    }

    private function doPublish(\PDO $db, array $table, int $termId, int $uid): string
    {
        $tid = (int) $table['id'];
        $rev = isset($_POST['rev']) && $_POST['rev'] !== '' ? (int) $_POST['rev'] : null;
        DersProgrami::lockRev($db, $tid, $rev);
        $table = $this->tableRow($db, $tid);

        $date = trim((string) ($_POST['tarih'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            throw new DersProgramiInput('Geçerlilik tarihini seçin.', 'tarih');
        }
        $today = date('Y-m-d');
        if ($date < $today) {
            throw new DersProgramiInput('Geçerlilik tarihi geçmiş bir gün olamaz.', 'tarih');
        }
        $snap  = DersProgramiYayin::snapshot($db, $table, TermController::termById($termId));
        $check = DersProgramiYayin::checkSnapshot($snap);
        if ($check['errors']) {
            throw new DersProgramiInput(implode(' ', $check['errors']));
        }
        if ($check['warnings'] && (string) ($_POST['onay'] ?? '') !== '1') {
            throw new DersProgramiInput('Uyarılar var: ' . implode(' ', $check['warnings']) . ' Yine de yayınlamak için onay kutusunu işaretleyin.', 'onay');
        }
        $notify = (string) ($_POST['bildirim'] ?? '') === '1';
        $name   = $this->versionName('YAYIN ' . date('d.m.Y', strtotime($date)));

        $canceled = $db->prepare("UPDATE dp_versions SET status = 'iptal' WHERE table_id = ? AND status = 'bekliyor'");
        $canceled->execute([$tid]);
        $id = DersProgramiYayin::createVersion($db, $tid, $snap, $name, 'bekliyor', 'yayin', $uid, $date, $notify);
        $audit = ['surum_id' => $id, 'tarih' => $date, 'bildirim' => $notify ? 1 : 0, 'satir' => $check['rows'], 'iptal_edilen' => $canceled->rowCount()];

        if ($date <= $today) {
            $v = DersProgramiYayin::getVersion($db, $tid, $id);
            $res = DersProgramiYayin::activate($db, $v);
            AuditService::log('DP_PUBLISH', 'ders_programi', 'dp_table', $tid, null, $audit + $res);
            $msg = "Program yayınlandı ({$check['rows']} ders saati). Öğretmen, öğrenci ve veli ekranları bu programı gösteriyor.";
            if ($notify) {
                $msg .= $res['notified'] > 0 ? " Programı değişen {$res['notified']} kişiye bildirim gitti." : ' Kimsenin programı değişmediği için bildirim gönderilmedi.';
            }
            return $msg;
        }
        AuditService::log('DP_PUBLISH', 'ders_programi', 'dp_table', $tid, null, $audit + ['bekliyor' => 1]);
        return 'Program kaydedildi; ' . date('d.m.Y', strtotime($date)) . ' sabahı yürürlüğe girer. O güne kadar şu anki program geçerli.';
    }

    private function doRemind(\PDO $db, array $table): string
    {
        $on  = (string) ($_POST['acik'] ?? '') === '1';
        $raw = trim((string) ($_POST['dakika'] ?? ''));
        if (!preg_match('/^\d{1,2}$/', $raw) || (int) $raw < DersProgramiYayin::REMIND_MIN || (int) $raw > DersProgramiYayin::REMIND_MAX) {
            throw new DersProgramiInput('Kaç dakika önce: ' . DersProgramiYayin::REMIND_MIN . ' ile ' . DersProgramiYayin::REMIND_MAX . ' arasında olmalı.', 'dakika');
        }
        $set = ['on' => $on, 'minutes' => (int) $raw];
        $db->prepare("UPDATE dp_tables SET remind_settings = ? WHERE id = ?")->execute([DersProgramiYayin::encodeRemind($set), (int) $table['id']]);
        AuditService::log('DP_REMIND_SETTINGS', 'ders_programi', 'dp_table', (int) $table['id'], null, $set);
        return $on ? "Ders öncesi bildirim açık: dersten {$raw} dakika önce." : 'Ders öncesi bildirim kapatıldı.';
    }

    /** islem: bir sürümü çalışma kopyasına geri yükler (önce o anki program otomatik yedeklenir). */
    private function opRestoreVersion(\PDO $db, array $table, int $termId, array &$ops): array
    {
        if (!DersProgramiYayin::ready($db)) {
            throw new DersProgramiInput('Yayınlama kartı çalıştırılmadı.');
        }
        $tid = (int) $table['id'];
        $v = DersProgramiYayin::getVersion($db, $tid, (int) ($_POST['id'] ?? 0));
        if (!$v) {
            throw new DersProgramiInput('Sürüm bulunamadı.');
        }
        try {
            $snap = DersProgramiYayin::decodeSnapshot((string) $v['snapshot']);
        } catch (\InvalidArgumentException $e) {
            throw new DersProgramiInput($e->getMessage());
        }
        $cur = DersProgramiYayin::snapshot($db, $table, TermController::termById($termId));
        DersProgramiYayin::createVersion($db, $tid, $cur, 'GERİ YÜKLEME ÖNCESİ ' . date('d.m.Y H:i'), 'yedek', 'otomatik', (int) Auth::id());
        $n = DersProgramiYayin::restore($db, $table, $snap, $ops);
        $label = (int) $v['version_no'] . '. sürüm geri yüklendi';
        $msg = "{$label}: {$n['ders']} ders, {$n['yerlesim']} yerleşim.";
        if ($n['atlanan_ders'] > 0) {
            $msg .= " Programda artık olmayan sınıf/derse ait {$n['atlanan_ders']} satır atlandı.";
        }
        if ($n['ogretmensiz'] > 0) {
            $msg .= " Programda olmayan öğretmenin {$n['ogretmensiz']} dersi öğretmensiz kaldı.";
        }
        $msg .= ' Önceki hâl «Geri yükleme öncesi» yedeği olarak saklandı; Geri al ile de dönebilirsiniz. Yayındaki program değişmedi.';
        return [
            'label'   => $label,
            'message' => $msg,
            'audit'   => [['DP_RESTORE', 'ders_programi', 'dp_table', $tid, null, $n + ['surum' => (int) $v['version_no']]]],
        ];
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
        $data['yayin'] = $this->yayinLight($db, $table);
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
        return '<link rel="stylesheet" href="' . $this->asset('assets/panel/css/ders-programi.css') . '">'
            . '<link rel="stylesheet" href="' . $this->asset('assets/panel/css/dp-cikti.css') . '">';
    }

    private function extraJs(): string
    {
        return '<script src="' . $this->asset('assets/panel/js/dp-otomat.js') . '"></script>'
            . '<script src="' . $this->asset('assets/panel/js/dp-cikti.js') . '"></script>'
            . '<script src="' . $this->asset('assets/panel/js/dp-saat.js') . '"></script>'
            . '<script src="' . $this->asset('assets/panel/js/ders-programi.js') . '"></script>';
    }
}
