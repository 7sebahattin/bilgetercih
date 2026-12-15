<?php
/**
 * DersProgramiController — Ders Programı modülü (v46, menü + boş sayfalar)
 *
 * Kurumun alıştığı masaüstü ders programı uygulamasının ana menü düzeni:
 * üstte Ayarlar (pencere olarak açılır), altında 15 bölüm düğmesi.
 * Bu sürümde yalnız menü ekranı ve her bölüm için «yapım aşamasında»
 * sayfası vardır; içerik ve çalışma mantığı bölüm bölüm eklenecek.
 *
 * Mevcut tek tek ders girişi ekranı (/panel/program, ScheduleController)
 * değişmeden durur; menüde «Haftalık Program» olarak aynı bölümdedir.
 *
 * Routes:
 *   GET /panel/ders-programi           → index()   (menü ekranı + Ayarlar penceresi)
 *   GET /panel/ders-programi/{bolum}   → section() (bölüm sayfası, şimdilik boş)
 */
class DersProgramiController extends PanelController
{
    /** Menü ekranındaki bölümler — sıra ekrandaki sıradır (3 satır × 5). */
    public const SECTIONS = [
        'dersler'                     => ['title' => 'Dersler',                         'lines' => ['Dersler'],                            'icon' => 'book',     'tone' => 'blue'],
        'siniflar'                    => ['title' => 'Sınıflar',                        'lines' => ['Sınıflar'],                           'icon' => 'group',    'tone' => 'green'],
        'derslikler'                  => ['title' => 'Derslikler',                      'lines' => ['Derslikler'],                         'icon' => 'door',     'tone' => 'amber'],
        'ogretmenler'                 => ['title' => 'Öğretmenler',                     'lines' => ['Öğretmenler'],                        'icon' => 'teacher',  'tone' => 'purple'],
        'gunluk-ders-sayilari'        => ['title' => 'Günlük Ders Sayıları',            'lines' => ['Günlük', 'Ders Sayıları'],            'icon' => 'clock',    'tone' => 'red'],
        'siniflarda-okutulan-dersler' => ['title' => 'Sınıflarda Okutulan Dersler',     'lines' => ['Sınıflarda', 'Okutulan Dersler'],     'icon' => 'board',    'tone' => 'cyan'],
        'ogretmenlere-ders-atanmasi'  => ['title' => 'Öğretmenlere Ders Atanması',      'lines' => ['Öğretmenlere', 'Ders Atanması'],      'icon' => 'assign',   'tone' => 'blue'],
        'ogretmen-programlari'        => ['title' => 'Öğretmenlerin Ders Programı',     'lines' => ['Öğretmenlerin', 'Ders Programı'],     'icon' => 'tgrid',    'tone' => 'green'],
        'sinif-programlari'           => ['title' => 'Sınıfların Ders Programı',        'lines' => ['Sınıfların', 'Ders Programı'],        'icon' => 'grid',     'tone' => 'amber'],
        'derslik-programlari'         => ['title' => 'Dersliklerin Ders Programı',      'lines' => ['Dersliklerin', 'Ders Programı'],      'icon' => 'building', 'tone' => 'purple'],
        'yeni-tablo'                  => ['title' => 'Yeni Tablo Oluşturulması',        'lines' => ['Yeni Tablo', 'Oluşturulması'],        'icon' => 'newtable', 'tone' => 'red'],
        'nobet-cizelgesi'             => ['title' => 'Öğretmenlerin Nöbet Çizelgesi',   'lines' => ['Öğretmenlerin', 'Nöbet Çizelgesi'],   'icon' => 'calendar', 'tone' => 'cyan'],
        'ek-ders-hesaplama'           => ['title' => 'Ek Ders Hesaplama',               'lines' => ['Ek Ders', 'Hesaplama'],               'icon' => 'calc',     'tone' => 'blue'],
        'bilgi-panosu'                => ['title' => 'Bilgi Panosu',                    'lines' => ['Bilgi Panosu'],                       'icon' => 'pin',      'tone' => 'green'],
        'yedekleme'                   => ['title' => 'Yedekleme',                       'lines' => ['Yedekleme'],                          'icon' => 'backup',   'tone' => 'amber'],
    ];

    /** Kendi çizdiğimiz çizgi simgeler (24×24, stroke = currentColor). */
    public const ICONS = [
        'book'     => '<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 21.5A2.5 2.5 0 0 1 6.5 19H20v3H6.5"/><line x1="9" y1="7" x2="16" y2="7"/><line x1="9" y1="11" x2="14" y2="11"/>',
        'group'    => '<circle cx="12" cy="7" r="3"/><circle cx="5" cy="10" r="2.2"/><circle cx="19" cy="10" r="2.2"/><path d="M6.5 21v-2a5.5 5.5 0 0 1 11 0v2"/><path d="M1.5 20v-1a3.5 3.5 0 0 1 4.5-3.3"/><path d="M22.5 20v-1a3.5 3.5 0 0 0-4.5-3.3"/>',
        'door'     => '<path d="M4 21V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17"/><line x1="2" y1="21" x2="22" y2="21"/><circle cx="12.5" cy="12" r="1"/><path d="M16 7h3a1 1 0 0 1 1 1v13"/>',
        'teacher'  => '<circle cx="8" cy="7" r="3"/><path d="M3 21v-3a5 5 0 0 1 10 0v3"/><rect x="14" y="3" width="8" height="6" rx="1"/><line x1="11" y1="11" x2="15" y2="8"/>',
        'clock'    => '<rect x="3" y="4" width="18" height="17" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="16" y1="2" x2="16" y2="6"/><polyline points="12 12 12 15 14.5 16.5"/>',
        'board'    => '<rect x="2" y="3" width="20" height="13" rx="1.5"/><line x1="12" y1="16" x2="12" y2="21"/><line x1="8" y1="21" x2="16" y2="21"/><path d="M6 12l3-4 3 3 4-5"/>',
        'assign'   => '<circle cx="7" cy="7" r="3"/><path d="M2 20v-2a5 5 0 0 1 9-3"/><rect x="13" y="11" width="9" height="10" rx="1"/><line x1="15.5" y1="14.5" x2="19.5" y2="14.5"/><line x1="15.5" y1="17.5" x2="18" y2="17.5"/>',
        'tgrid'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="9" x2="9" y2="21"/><circle cx="15" cy="14" r="2"/><path d="M12 20a3 3 0 0 1 6 0"/>',
        'grid'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="9" y1="3" x2="9" y2="21"/><line x1="15" y1="3" x2="15" y2="21"/>',
        'building' => '<path d="M3 21V8l9-5 9 5v13"/><line x1="1" y1="21" x2="23" y2="21"/><rect x="7" y="11" width="3" height="3"/><rect x="14" y="11" width="3" height="3"/><path d="M10 21v-4h4v4"/>',
        'newtable' => '<rect x="3" y="3" width="13" height="13" rx="1.5"/><line x1="3" y1="8" x2="16" y2="8"/><line x1="8" y1="3" x2="8" y2="16"/><circle cx="18" cy="18" r="4"/><line x1="18" y1="16" x2="18" y2="20"/><line x1="16" y1="18" x2="20" y2="18"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="16" y1="2" x2="16" y2="6"/><path d="M12 13l1.2 2.4 2.6.4-1.9 1.8.5 2.6-2.4-1.3-2.4 1.3.5-2.6-1.9-1.8 2.6-.4z"/>',
        'calc'     => '<rect x="4" y="2" width="16" height="20" rx="2"/><rect x="7" y="5" width="10" height="4" rx=".5"/><line x1="8" y1="13" x2="8.01" y2="13"/><line x1="12" y1="13" x2="12.01" y2="13"/><line x1="16" y1="13" x2="16.01" y2="13"/><line x1="8" y1="17" x2="8.01" y2="17"/><line x1="12" y1="17" x2="12.01" y2="17"/><line x1="16" y1="17" x2="16.01" y2="17"/>',
        'pin'      => '<rect x="2" y="4" width="20" height="16" rx="1.5"/><rect x="5" y="7" width="6" height="4"/><rect x="13" y="7" width="6" height="6"/><rect x="5" y="13" width="6" height="4"/>',
        'backup'   => '<path d="M18 10h-1.3A6 6 0 1 0 6 15h12a4 4 0 0 0 0-8"/><polyline points="9 13 12 10 15 13"/><line x1="12" y1="10" x2="12" y2="19"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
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
    // MENÜ EKRANI
    // ────────────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        $this->guard();

        $this->view('ders_programi/menu', [
            'page_title'  => 'Ders Programı',
            'sections'    => self::SECTIONS,
            'institution' => $this->institutionName(),
            'extra_css'   => $this->extraCss(),
        ]);
    }

    // ────────────────────────────────────────────────────────────────
    // BÖLÜM SAYFASI (şimdilik «yapım aşamasında»)
    // ────────────────────────────────────────────────────────────────

    public function section(array $params = []): void
    {
        $this->guard();

        $slug = (string) ($params['bolum'] ?? '');
        if (!isset(self::SECTIONS[$slug])) {
            $this->flash('warning', 'Aradığınız Ders Programı bölümü bulunamadı.');
            $this->redirect('/panel/ders-programi');
            return;
        }

        $this->view('ders_programi/section', [
            'page_title' => self::SECTIONS[$slug]['title'] . ' · Ders Programı',
            'slug'       => $slug,
            'section'    => self::SECTIONS[$slug],
            'extra_css'  => $this->extraCss(),
        ]);
    }

    // ────────────────────────────────────────────────────────────────

    private function guard(): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requirePermission('schedule_read');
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

    private function extraCss(): string
    {
        $file = APP_ROOT . '/assets/panel/css/ders-programi.css';
        $ver  = is_file($file) ? (string) filemtime($file) : (defined('APP_VERSION') ? APP_VERSION : '1');
        return '<link rel="stylesheet" href="' . htmlspecialchars($this->basePath()) . '/assets/panel/css/ders-programi.css?v=' . $ver . '">';
    }
}
