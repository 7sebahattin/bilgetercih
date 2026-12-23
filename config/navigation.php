<?php
/**
 * Panel Navigasyon Tanımları
 * Her rol için sidebar menüsü ve bottom navigation.
 *
 * Öğe başına 'perm' anahtarı: Auth::can($perm) false ise öğe gizlenir.
 * Admin rolü (Süper Admin) God Mode — filtre uygulanmaz.
 */

if (!class_exists('Portal', false) && file_exists(__DIR__ . '/../core/Portal.php')) {
    require_once __DIR__ . '/../core/Portal.php';
}

/** Önbüro «Anasayfa»: başlıksız, menünün en üstünde tek düğme (v95, kullanıcı kararı). Sayfadaki her kutu kendi yetkisini arar. */
const NAV_FRONT_HOME = [
    'section' => 'Anasayfa',
    'single'  => true,
    'items'   => [['label' => 'Anasayfa', 'url' => '/panel/muhasebe', 'icon' => 'dashboard']],
];

// ── SVG İkon tanımları ──────────────────────────────────────────
function nav_icon(string $name): string {
    $icons = [
        'dashboard'   => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user'        => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'globe'       => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'clipboard'   => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><path d="M9 14l2 2 4-4"/>',
        'log'         => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
        'class'       => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
        'calendar'    => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'board'       => '<rect x="2" y="4" width="20" height="16" rx="1.5"/><rect x="5" y="7" width="6" height="4"/><rect x="13" y="7" width="6" height="6"/><rect x="5" y="13" width="6" height="4"/>',
        'finance'     => '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
        'contract'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
        'installment' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'expense'     => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'salary'      => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>',
        'chart'       => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'report'      => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/><line x1="8" y1="9" x2="10" y2="9"/>',
        'printer'     => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'guidance'    => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
        'attendance'  => '<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'missing'     => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
        'assignment'  => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'exam'        => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" fill="#f97316" stroke="#f97316"/>',
        'bell'        => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'logout'      => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'profile'     => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'grade'       => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'message'     => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'bursluluk'   => '<path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
        'shield'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'server'      => '<rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/>',
        'trash'       => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'database'    => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'activity'    => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
    ];
    $path = $icons[$name] ?? $icons['dashboard'];
    return '<svg class="sb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">'
         . $path
         . '</svg>';
}

// ── Navigasyon Yapısı ────────────────────────────────────────────
function get_navigation(string $role, ?string $portalType = null): array
{
    if ($role === 'ortak') { $role = 'kurucu'; } // geçiş uyumluluğu (merge_ortak_kurucu öncesi)
    $nav = [

        // ── ADMIN ────────────────────────────────────────────────
        // Admin = God Mode; perm anahtarı gerekmez
        'admin' => [
            [
                'section' => 'Öğrenci & Akademik',
                'items'   => [
                    ['label' => 'Öğrenciler',    'url' => '/panel/ogrenciler',          'icon' => 'users'],
                    ['label' => 'Ön Kayıt',      'url' => '/panel/on-kayit',            'icon' => 'clipboard'],
                    ['label' => 'Öğretmenler',   'url' => '/panel/ogretmenler',         'icon' => 'user'],
                    ['label' => 'Şubeler',       'url' => '/panel/siniflar',            'icon' => 'class'],
                    ['label' => 'Birebir / Etüt','url' => '/panel/etut',                'icon' => 'calendar'],
                    ['label' => 'Devamsızlık',   'url' => '/panel/devamsizlik',         'icon' => 'attendance'],
                    ['label' => 'Alınmayan Yoklamalar', 'url' => '/panel/yoklama/alinmayan', 'icon' => 'attendance'],
                    ['label' => 'Ödevler',       'url' => '/panel/odevler',             'icon' => 'assignment'],
                    ['label' => 'Rehberlik',     'url' => '/panel/rehberlik',           'icon' => 'guidance'],
                ],
            ],
            [
                'section' => 'Ders Programı',
                'items'   => [
                    ['label' => 'Ders Programı Menüsü', 'url' => '/panel/ders-programi', 'icon' => 'calendar', 'exact' => true],
                    ['label' => 'Bilgi Panosu',         'url' => '/panel/ders-programi/bilgi-panosu', 'icon' => 'board'],
                    ['label' => 'Haftalık Program',     'url' => '/panel/program',       'icon' => 'class'],
                ],
            ],
            [
                'section' => 'Finans',
                'items'   => [
                    ['label' => 'Kasa',              'url' => '/panel/kasa',                     'icon' => 'finance',     'fin' => 'v2', 'exact' => true],
                    ['label' => 'Tahsilatlar',       'url' => '/panel/finans/tahsilatlar',       'icon' => 'report',      'fin' => 'v2'],
                    ['label' => 'Kasa Raporu',       'url' => '/panel/kasa/rapor',       'icon' => 'chart',       'fin' => 'v2'],
                    ['label' => 'Aylık Döküm',       'url' => '/panel/kasa/aylik',       'icon' => 'report',      'fin' => 'v2', 'ledger' => true],
                    ['label' => 'Borçlular',         'url' => '/panel/finans/borclular',         'icon' => 'installment', 'fin' => 'v2'],
                    ['label' => 'Sözleşmeler',       'url' => '/panel/sozlesmeler',              'icon' => 'contract',    'fin' => 'legacy'],
                    ['label' => 'Taksitler',         'url' => '/panel/taksitler',                'icon' => 'installment', 'fin' => 'legacy'],
                    ['label' => 'Giderler',          'url' => '/panel/giderler',                 'icon' => 'expense'],
                    ['label' => 'Maaşlar',           'url' => '/panel/maaslar',                  'icon' => 'salary'],
                    ['label' => 'Raporlar',          'url' => '/panel/raporlar',                 'icon' => 'report'],
                    ['label' => 'Finans Ayarları',   'url' => '/panel/finans/ayarlar',           'icon' => 'settings'],
                ],
            ],
            [
                'section' => 'Bursluluk',
                'items'   => [
                    ['label' => 'Online Başvurular','url' => '/panel/bursluluk/basvurular',   'icon' => 'log'],
                    ['label' => 'Karekod Giriş',    'url' => '/panel/bursluluk/karekod-giris','icon' => 'attendance'],
                    ['label' => 'Öğrenci Bul',      'url' => '/panel/bursluluk/ara',          'icon' => 'users'],
                    ['label' => 'Öğrenci Listesi',  'url' => '/panel/bursluluk/ogrenciler',   'icon' => 'class'],
                    ['label' => 'Kurum İçi Öğrenci Ekle/Düzenle', 'url' => '/panel/bursluluk/kurum-ogrencileri', 'icon' => 'users'],
                    ['label' => 'Sınav Salonları',  'url' => '/panel/bursluluk/salonlar',     'icon' => 'class'],
                    ['label' => 'Bursluluk Raporlar','url' => '/panel/bursluluk/raporlar',    'icon' => 'report'],
                    ['label' => 'Excel Yükle',      'url' => '/panel/bursluluk/excel-yukle',  'icon' => 'assignment'],
                    ['label' => 'Bursluluk Özet',   'url' => '/panel/bursluluk',              'icon' => 'bursluluk', 'exact' => true],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',     'url' => '/panel/duyurular',   'icon' => 'bell'],
                    ['label' => 'Mesajlar',      'url' => '/panel/mesajlar',    'icon' => 'message', 'perm' => 'messages_read'],
                    ['label' => 'SMS Gönder','url' => '/panel/sms/gonder',  'icon' => 'message'],
                    ['label' => 'SMS Şablonlar', 'url' => '/panel/sms/sablonlar','icon' => 'log'],
                    ['label' => 'Gönderim Geçmişi', 'url' => '/panel/sms/loglar',  'icon' => 'report'],
                ],
            ],
            [
                'section' => 'Tanımlar & Ayarlar',
                'items'   => [
                    ['label' => 'Dönemler',          'url' => '/panel/admin/donemler',           'icon' => 'calendar'],
                    ['label' => 'Dersler',           'url' => '/panel/admin/dersler',            'icon' => 'assignment'],
                    ['label' => 'Öğrenci Tanımları', 'url' => '/panel/admin/ogrenci-tanimlari',  'icon' => 'users'],
                    ['label' => 'Gider Kategorileri','url' => '/panel/admin/gider-kategorileri', 'icon' => 'settings'],
                    ['label' => 'SMS Ayarları',      'url' => '/panel/sms/ayarlar',              'icon' => 'settings'],
                    ['label' => 'Web Sitesi',        'url' => '/panel/website',                  'icon' => 'globe'],
                    ['label' => 'Sistem Ayarları',   'url' => '/panel/super-admin/ayarlar',      'icon' => 'settings'],
                ],
            ],
            [
                'section' => 'Sistem',
                'items'   => [
                    ['label' => 'Kontrol Kulesi',       'url' => '/panel/super-admin',              'icon' => 'shield',   'exact' => true],
                    ['label' => 'Kullanıcılar',         'url' => '/panel/super-admin/kullanicilar', 'icon' => 'users'],
                    ['label' => 'Roller & Yetkiler',    'url' => '/panel/super-admin/roller',       'icon' => 'shield'],
                    ['label' => 'Oturumlar & Taklit',   'url' => '/panel/super-admin/oturumlar',    'icon' => 'activity'],
                    ['label' => 'Loglar & Denetim',     'url' => '/panel/super-admin/loglar',       'icon' => 'log'],
                    ['label' => 'Sistem Sağlığı',       'url' => '/panel/super-admin/saglik',       'icon' => 'activity'],
                    ['label' => 'Migrasyon Merkezi',    'url' => '/panel/super-admin/migrasyon',    'icon' => 'database'],
                    ['label' => 'Veritabanı Yedek',     'url' => '/panel/super-admin/yedek',        'icon' => 'server'],
                    ['label' => 'Çöp Kutusu',           'url' => '/panel/super-admin/cop',          'icon' => 'trash'],
                    ['label' => 'Geri Bildirimler',     'url' => '/panel/super-admin/geribildirimler', 'icon' => 'message'],
                ],
            ],
        ],

        // ── YÖNETİCİ ─────────────────────────────────────────────
        'yonetici' => [
            [
                'section' => 'Genel',
                'items'   => [
                    ['label' => 'Dashboard',    'url' => '/panel/yonetici',        'icon' => 'dashboard'],
                    ['label' => 'Öğrenciler',   'url' => '/panel/ogrenciler',      'icon' => 'users',    'perm' => 'students_read'],
                    ['label' => 'Ön Kayıt',     'url' => '/panel/on-kayit',        'icon' => 'clipboard','perm' => 'on_kayit_read'],
                    ['label' => 'Öğretmenler',  'url' => '/panel/ogretmenler',     'icon' => 'user',     'perm' => 'teachers_read'],
                    ['label' => 'Şubeler',      'url' => '/panel/siniflar',        'icon' => 'class',    'perm' => 'classes_read'],
                ],
            ],
            [
                'section' => 'Ders Programı',
                'items'   => [
                    ['label' => 'Ders Programı Menüsü', 'url' => '/panel/ders-programi', 'icon' => 'calendar', 'exact' => true, 'perm' => 'dp_read'],
                    ['label' => 'Bilgi Panosu',         'url' => '/panel/ders-programi/bilgi-panosu', 'icon' => 'board', 'perm' => 'dp_read'],
                    ['label' => 'Haftalık Program',     'url' => '/panel/program',       'icon' => 'class',    'perm' => 'schedule_read'],
                ],
            ],
            [
                'section' => 'Akademik',
                'items'   => [
                    ['label' => 'Devamsızlık',  'url' => '/panel/devamsizlik',     'icon' => 'attendance', 'perm' => 'attendance_read'],
                    ['label' => 'Yoklama Al',   'url' => '/panel/yoklama',         'icon' => 'attendance', 'exact' => true, 'perm' => 'attendance_create'],
                    ['label' => 'Alınmayan Yoklamalar', 'url' => '/panel/yoklama/alinmayan', 'icon' => 'attendance', 'perm' => 'attendance_missing'],
                    ['label' => 'Ödevler',      'url' => '/panel/odevler',         'icon' => 'assignment', 'perm' => 'assignments_read'],
                    ['label' => 'Birebir / Etüt','url' => '/panel/etut',           'icon' => 'calendar',   'perm' => 'etut_read'],
                    ['label' => 'Rehberlik',    'url' => '/panel/rehberlik',       'icon' => 'guidance',   'perm' => 'guidance_read'],
                ],
            ],
            [
                'section' => 'Finans',
                'items'   => [
                    ['label' => 'Kasa',        'url' => '/panel/kasa',              'icon' => 'finance',     'perm' => 'finance_read', 'fin' => 'v2', 'exact' => true],
                    ['label' => 'Tahsilatlar', 'url' => '/panel/finans/tahsilatlar', 'icon' => 'report',      'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Kasa Raporu', 'url' => '/panel/kasa/rapor', 'icon' => 'chart',       'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Aylık Döküm', 'url' => '/panel/kasa/aylik', 'icon' => 'report',      'perm' => 'finance_read', 'fin' => 'v2', 'ledger' => true],
                    ['label' => 'Borçlular',   'url' => '/panel/finans/borclular',  'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Sözleşmeler', 'url' => '/panel/sozlesmeler', 'icon' => 'contract',    'perm' => 'finance_read', 'fin' => 'legacy'],
                    ['label' => 'Taksitler',   'url' => '/panel/taksitler',   'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'legacy'],
                    ['label' => 'Giderler',    'url' => '/panel/giderler',    'icon' => 'expense',     'perm' => 'expenses_read'],
                    ['label' => 'Maaşlar',     'url' => '/panel/maaslar',     'icon' => 'salary',      'perm' => 'salaries_read'],
                    ['label' => 'Raporlar',    'url' => '/panel/raporlar',    'icon' => 'report',      'perm' => 'reports_read'],
                    ['label' => 'Finans Ayarları', 'url' => '/panel/finans/ayarlar', 'icon' => 'settings', 'perm' => 'finance_settings'],
                ],
            ],
            [
                'section' => 'Bursluluk',
                'items'   => [
                    ['label' => 'Online Başvurular','url' => '/panel/bursluluk/basvurular',   'icon' => 'log',        'perm' => 'bursluluk_read'],
                    ['label' => 'Karekod Giriş',    'url' => '/panel/bursluluk/karekod-giris','icon' => 'attendance', 'perm' => 'bursluluk_update'],
                    ['label' => 'Öğrenci Bul',      'url' => '/panel/bursluluk/ara',          'icon' => 'users',      'perm' => 'bursluluk_read'],
                    ['label' => 'Öğrenci Listesi',  'url' => '/panel/bursluluk/ogrenciler',   'icon' => 'class',      'perm' => 'bursluluk_update'],
                    ['label' => 'Kurum İçi Öğrenci Ekle/Düzenle', 'url' => '/panel/bursluluk/kurum-ogrencileri', 'icon' => 'users', 'perm' => 'bursluluk_update'],
                    ['label' => 'Sınav Salonları',  'url' => '/panel/bursluluk/salonlar',     'icon' => 'class',      'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Raporlar','url' => '/panel/bursluluk/raporlar',    'icon' => 'report',     'perm' => 'bursluluk_read'],
                    ['label' => 'Excel Yükle',      'url' => '/panel/bursluluk/excel-yukle',  'icon' => 'assignment', 'perm' => 'bursluluk_import'],
                    ['label' => 'Bursluluk Özet',   'url' => '/panel/bursluluk',              'icon' => 'bursluluk',  'exact' => true, 'perm' => 'bursluluk_read'],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',   'url' => '/panel/duyurular',     'icon' => 'bell',    'perm' => 'announcements_read'],
                    ['label' => 'SMS Gönder','url' => '/panel/sms/gonder',  'icon' => 'message', 'perm' => 'sms_send'],
                    ['label' => 'SMS Şablonlar','url' => '/panel/sms/sablonlar','icon' => 'log',     'perm' => 'sms_templates'],
                    ['label' => 'Gönderim Geçmişi', 'url' => '/panel/sms/loglar',    'icon' => 'report',  'perm' => 'sms_read'],
                ],
            ],
            [
                'section' => 'Ayarlar',
                'items'   => [
                    ['label' => 'Dönemler',    'url' => '/panel/admin/donemler', 'icon' => 'calendar', 'perm' => 'settings_read'],
                    ['label' => 'Öğrenci Tanımları', 'url' => '/panel/admin/ogrenci-tanimlari', 'icon' => 'users', 'perm' => 'students_update'],
                    ['label' => 'SMS Ayarları','url' => '/panel/sms/ayarlar',   'icon' => 'settings', 'perm' => 'sms_settings'],
                    ['label' => 'Web Sitesi',  'url' => '/panel/website',       'icon' => 'globe',    'perm' => 'website_read'],
                ],
            ],
        ],

        // ── ÖNBÜRO (rol kodu: muhasebe) ─────────────────────────────────────────────
        'muhasebe' => [
            NAV_FRONT_HOME,
            [
                'section' => 'Finans',
                'items'   => [
                    ['label' => 'Kasa',            'url' => '/panel/kasa',              'icon' => 'finance',     'perm' => 'finance_read', 'fin' => 'v2', 'exact' => true],
                    ['label' => 'Tahsilatlar',     'url' => '/panel/finans/tahsilatlar', 'icon' => 'report',      'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Kasa Raporu',     'url' => '/panel/kasa/rapor', 'icon' => 'chart',       'perm' => 'finance_read', 'fin' => 'v2', 'ledger_hide' => true],
                    ['label' => 'Borçlular',       'url' => '/panel/finans/borclular',  'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Sözleşmeler',     'url' => '/panel/sozlesmeler',    'icon' => 'contract',    'perm' => 'finance_read', 'fin' => 'legacy'],
                    ['label' => 'Taksitler',       'url' => '/panel/taksitler',      'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'legacy'],
                    ['label' => 'Giderler',        'url' => '/panel/giderler',       'icon' => 'expense',     'perm' => 'expenses_read'],
                    ['label' => 'Maaşlar',         'url' => '/panel/maaslar',        'icon' => 'salary',      'perm' => 'salaries_read'],
                    ['label' => 'Raporlar',        'url' => '/panel/raporlar',       'icon' => 'report',      'perm' => 'reports_read'],
                    ['label' => 'Finans Ayarları', 'url' => '/panel/finans/ayarlar', 'icon' => 'settings',    'perm' => 'finance_settings'],
                ],
            ],
            [
                'section' => 'Yoklama',
                'items'   => [
                    ['label' => 'Alınmayan Yoklamalar', 'url' => '/panel/yoklama/alinmayan', 'icon' => 'attendance', 'perm' => 'attendance_missing'],
                ],
            ],
            [
                'section' => 'Bursluluk',
                'items'   => [
                    ['label' => 'Online Başvurular','url' => '/panel/bursluluk/basvurular','icon' => 'log',       'perm' => 'bursluluk_read'],
                    ['label' => 'Öğrenci Bul',      'url' => '/panel/bursluluk/ara',      'icon' => 'users',     'perm' => 'bursluluk_read'],
                    ['label' => 'Sınav Salonları',  'url' => '/panel/bursluluk/salonlar',  'icon' => 'class',     'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Raporlar','url' => '/panel/bursluluk/raporlar','icon' => 'report',    'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Özet',   'url' => '/panel/bursluluk',          'icon' => 'bursluluk', 'exact' => true, 'perm' => 'bursluluk_read'],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',   'url' => '/panel/duyurular',   'icon' => 'bell',    'perm' => 'announcements_read'],
                ],
            ],
        ],

        // ── KURUCU (Ortak / Yatırımcı ile aynı rol) ───────────────
        'kurucu' => [
            // Yönetici ekranları (bu ve alttaki bölümler): yalnız kurucuya yetkisi verilenler görünür (v88)
            [
                'section' => 'Akademik',
                'items'   => [
                    ['label' => 'Öğrenciler',   'url' => '/panel/ogrenciler',      'icon' => 'users',    'perm' => 'students_read'],
                    ['label' => 'Ön Kayıt',     'url' => '/panel/on-kayit',        'icon' => 'clipboard','perm' => 'on_kayit_read'],
                    ['label' => 'Öğretmenler',  'url' => '/panel/ogretmenler',     'icon' => 'user',     'perm' => 'teachers_read'],
                    ['label' => 'Şubeler',      'url' => '/panel/siniflar',        'icon' => 'class',    'perm' => 'classes_read'],
                    ['label' => 'Devamsızlık',  'url' => '/panel/devamsizlik',     'icon' => 'attendance', 'perm' => 'attendance_read'],
                    ['label' => 'Alınmayan Yoklamalar', 'url' => '/panel/yoklama/alinmayan', 'icon' => 'attendance', 'perm' => 'attendance_missing'],
                    ['label' => 'Ödevler',      'url' => '/panel/odevler',         'icon' => 'assignment', 'perm' => 'assignments_read'],
                    ['label' => 'Birebir / Etüt','url' => '/panel/etut',           'icon' => 'calendar',   'perm' => 'etut_read'],
                    ['label' => 'Rehberlik',    'url' => '/panel/rehberlik',       'icon' => 'guidance',   'perm' => 'guidance_read'],
                ],
            ],
            [
                'section' => 'Analiz',
                'items'   => [
                    ['label' => 'Dashboard',    'url' => '/panel/kurucu',              'icon' => 'dashboard', 'perm' => 'finance_read'],
                    ['label' => 'Gelir / Gider','url' => '/panel/kurucu/gelir-gider',  'icon' => 'finance', 'perm' => 'finance_read'],
                    ['label' => 'Kasa',         'url' => '/panel/kasa',                'icon' => 'finance',     'perm' => 'finance_read', 'fin' => 'v2', 'exact' => true],
                    ['label' => 'Tahsilatlar',  'url' => '/panel/finans/tahsilatlar',  'icon' => 'report',      'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Kasa Raporu',  'url' => '/panel/kasa/rapor',  'icon' => 'chart',       'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Aylık Döküm',  'url' => '/panel/kasa/aylik',  'icon' => 'report',      'perm' => 'finance_read', 'fin' => 'v2', 'ledger' => true],
                    ['label' => 'Borçlular',    'url' => '/panel/finans/borclular',    'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'v2'],
                    ['label' => 'Giderler',     'url' => '/panel/giderler',            'icon' => 'expense',     'perm' => 'expenses_read'],
                    ['label' => 'Maaşlar',      'url' => '/panel/maaslar',             'icon' => 'salary',      'perm' => 'salaries_read'],
                    ['label' => 'İstatistikler','url' => '/panel/kurucu/istatistikler','icon' => 'chart',   'perm' => 'reports_read'],
                    ['label' => 'Raporlar',     'url' => '/panel/raporlar',           'icon' => 'report',  'perm' => 'reports_read'],
                    ['label' => 'Finans Ayarları','url' => '/panel/finans/ayarlar',    'icon' => 'settings', 'perm' => 'finance_settings'],
                ],
            ],
            [
                'section' => 'Ders Programı',
                'items'   => [
                    ['label' => 'Ders Programı Menüsü', 'url' => '/panel/ders-programi', 'icon' => 'calendar', 'exact' => true, 'perm' => 'dp_read'],
                    ['label' => 'Bilgi Panosu',         'url' => '/panel/ders-programi/bilgi-panosu', 'icon' => 'board', 'perm' => 'dp_read'],
                    ['label' => 'Haftalık Program',     'url' => '/panel/program',       'icon' => 'class',    'perm' => 'schedule_read'],
                ],
            ],
            [
                'section' => 'Bursluluk',
                'items'   => [
                    ['label' => 'Online Başvurular','url' => '/panel/bursluluk/basvurular',   'icon' => 'log',        'perm' => 'bursluluk_read'],
                    ['label' => 'Karekod Giriş',    'url' => '/panel/bursluluk/karekod-giris','icon' => 'attendance', 'perm' => 'bursluluk_update'],
                    ['label' => 'Öğrenci Bul',      'url' => '/panel/bursluluk/ara',          'icon' => 'users',      'perm' => 'bursluluk_read'],
                    ['label' => 'Öğrenci Listesi',  'url' => '/panel/bursluluk/ogrenciler',   'icon' => 'class',      'perm' => 'bursluluk_update'],
                    ['label' => 'Kurum İçi Öğrenci Ekle/Düzenle', 'url' => '/panel/bursluluk/kurum-ogrencileri', 'icon' => 'users', 'perm' => 'bursluluk_update'],
                    ['label' => 'Sınav Salonları',  'url' => '/panel/bursluluk/salonlar',     'icon' => 'class',      'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Raporlar','url' => '/panel/bursluluk/raporlar',    'icon' => 'report',     'perm' => 'bursluluk_read'],
                    ['label' => 'Excel Yükle',      'url' => '/panel/bursluluk/excel-yukle',  'icon' => 'assignment', 'perm' => 'bursluluk_import'],
                    ['label' => 'Bursluluk Özet',   'url' => '/panel/bursluluk',              'icon' => 'bursluluk',  'exact' => true, 'perm' => 'bursluluk_read'],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',   'url' => '/panel/duyurular',     'icon' => 'bell',    'perm' => 'announcements_read'],
                    ['label' => 'SMS Gönder','url' => '/panel/sms/gonder',  'icon' => 'message', 'perm' => 'sms_send'],
                    ['label' => 'SMS Şablonlar','url' => '/panel/sms/sablonlar','icon' => 'log',     'perm' => 'sms_templates'],
                    ['label' => 'Gönderim Geçmişi', 'url' => '/panel/sms/loglar',    'icon' => 'report',  'perm' => 'sms_read'],
                ],
            ],
            [
                'section' => 'Ayarlar',
                'items'   => [
                    ['label' => 'Dönemler',    'url' => '/panel/admin/donemler', 'icon' => 'calendar', 'perm' => 'settings_read'],
                    ['label' => 'Öğrenci Tanımları', 'url' => '/panel/admin/ogrenci-tanimlari', 'icon' => 'users', 'perm' => 'students_update'],
                    ['label' => 'SMS Ayarları','url' => '/panel/sms/ayarlar',   'icon' => 'settings', 'perm' => 'sms_settings'],
                    ['label' => 'Web Sitesi',  'url' => '/panel/website',       'icon' => 'globe',    'perm' => 'website_read'],
                ],
            ],
        ],

        // ── REHBERLİK ─────────────────────────────────────────────
        'rehberlik' => [
            [
                'section' => 'Rehberlik',
                'items'   => [
                    ['label' => 'Dashboard',      'url' => '/panel/rehberlik',        'icon' => 'dashboard', 'perm' => 'guidance_read'],
                    ['label' => 'Öğrenciler',     'url' => '/panel/ogrenciler',       'icon' => 'users',      'perm' => 'students_read'],
                    ['label' => 'Devamsızlık',    'url' => '/panel/devamsizlik',      'icon' => 'attendance', 'perm' => 'attendance_read'],
                    ['label' => 'Görüşme Notları','url' => '/panel/rehberlik/notlar', 'icon' => 'guidance',   'perm' => 'guidance_read'],
                    ['label' => 'Birebir / Etüt', 'url' => '/panel/etut',             'icon' => 'calendar',   'perm' => 'etut_read'],
                ],
            ],
            [
                'section' => 'Bursluluk',
                'items'   => [
                    ['label' => 'Online Başvurular','url' => '/panel/bursluluk/basvurular','icon' => 'log',       'perm' => 'bursluluk_read'],
                    ['label' => 'Öğrenci Bul',      'url' => '/panel/bursluluk/ara',      'icon' => 'users',     'perm' => 'bursluluk_read'],
                    ['label' => 'Sınav Salonları',  'url' => '/panel/bursluluk/salonlar',  'icon' => 'class',     'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Raporlar','url' => '/panel/bursluluk/raporlar','icon' => 'report',    'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Özet',   'url' => '/panel/bursluluk',          'icon' => 'bursluluk', 'exact' => true, 'perm' => 'bursluluk_read'],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',   'url' => '/panel/duyurular',   'icon' => 'bell',    'perm' => 'announcements_read'],
                ],
            ],
        ],

        // ── ÖĞRETMEN ──────────────────────────────────────────────
        'ogretmen' => [
            [
                'section' => 'Derslerim',
                'items'   => [
                    ['label' => 'Dashboard',      'url' => '/panel/ogretmen',  'icon' => 'dashboard'],
                    ['label' => 'Ders Programım', 'url' => '/panel/program',   'icon' => 'calendar',   'perm' => 'schedule_read'],
                    ['label' => 'Birebir / Etüt', 'url' => '/panel/etut',      'icon' => 'calendar',   'perm' => 'etut_read'],
                    ['label' => 'Yoklama Al',     'url' => '/panel/yoklama',   'icon' => 'attendance', 'perm' => 'attendance_read'],
                    ['label' => 'Ödevler',        'url' => '/panel/odevler',   'icon' => 'assignment', 'perm' => 'assignments_read'],
                    ['label' => 'Öğrenciler',     'url' => '/panel/ogrenciler','icon' => 'users',      'perm' => 'students_read'],
                ],
            ],
            [
                'section' => 'Bursluluk',
                'items'   => [
                    ['label' => 'Online Başvurular','url' => '/panel/bursluluk/basvurular','icon' => 'log',       'perm' => 'bursluluk_read'],
                    ['label' => 'Öğrenci Bul',      'url' => '/panel/bursluluk/ara',      'icon' => 'users',     'perm' => 'bursluluk_read'],
                    ['label' => 'Sınav Salonları',  'url' => '/panel/bursluluk/salonlar',  'icon' => 'class',     'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Raporlar','url' => '/panel/bursluluk/raporlar','icon' => 'report',    'perm' => 'bursluluk_read'],
                    ['label' => 'Bursluluk Özet',   'url' => '/panel/bursluluk',          'icon' => 'bursluluk', 'exact' => true, 'perm' => 'bursluluk_read'],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',   'url' => '/panel/duyurular',   'icon' => 'bell',    'perm' => 'announcements_read'],
                ],
            ],
        ],

        // ── ÖĞRENCİ ───────────────────────────────────────────────
        'ogrenci' => [
            [
                'section' => 'Panelim',
                'items'   => [
                    ['label' => 'Anasayfa',       'url' => '/panel/ogrenci-panel',       'icon' => 'dashboard'],
                    ['label' => 'Sınıfım',        'url' => '/panel/sinifim',             'icon' => 'class',      'perm' => 'classes_read'],
                    ['label' => 'Ders Programım', 'url' => '/panel/program',             'icon' => 'calendar',   'perm' => 'schedule_read'],
                    ['label' => 'Birebir / Etüt', 'url' => '/panel/etut',                'icon' => 'calendar',   'perm' => 'etut_read'],
                    ['label' => 'Devamsızlık',    'url' => '/panel/ogrenci-devamsizlik', 'icon' => 'attendance', 'perm' => 'attendance_read'],
                    ['label' => 'Ödevlerim',      'url' => '/panel/odevler',             'icon' => 'assignment', 'perm' => 'assignments_read'],
                    ['label' => 'Notlarım',       'url' => '/panel/notlarim',            'icon' => 'grade',      'perm' => 'reports_read'],
                    ['label' => 'Rehberlik',      'url' => '/panel/rehberlik-kosem',     'icon' => 'guidance',   'perm' => 'guidance_read'],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',   'url' => '/panel/duyurular',   'icon' => 'bell',    'perm' => 'announcements_read'],
                ],
            ],
        ],

        // ── VELİ ──────────────────────────────────────────────────
        'veli' => [
            [
                'section' => 'Panelim',
                'items'   => [
                    ['label' => 'Dashboard',     'url' => '/panel/veli',                       'icon' => 'dashboard'],
                    ['label' => 'Çocuğum',       'url' => '/panel/veli/ogrenci/0',             'icon' => 'user',       'perm' => 'students_read'],
                    ['label' => 'Ders Programı', 'url' => '/panel/veli/ogrenci/0/program',     'icon' => 'calendar',   'perm' => 'schedule_read'],
                    ['label' => 'Birebir / Etüt','url' => '/panel/etut',                       'icon' => 'calendar',   'perm' => 'etut_read'],
                    ['label' => 'Devamsızlık',   'url' => '/panel/veli/ogrenci/0/devamsizlik', 'icon' => 'attendance', 'perm' => 'attendance_read'],
                    ['label' => 'Rehberlik',     'url' => '/panel/veli/ogrenci/0/rehberlik',   'icon' => 'guidance',   'perm' => 'guidance_read'],
                    ['label' => 'Ödemelerim',    'url' => '/panel/veli/finans',                'icon' => 'finance',    'perm' => 'finance_read'],
                ],
            ],
            [
                'section' => 'İletişim',
                'items'   => [
                    ['label' => 'Duyurular',   'url' => '/panel/duyurular',   'icon' => 'bell',    'perm' => 'announcements_read'],
                ],
            ],
        ],
    ];

    if (isset($nav[$role])) {
        $sections = $nav[$role];
    } else {
        $portalType = $portalType ?? Portal::forRole($role);
        $home       = nav_role_home($role, $portalType);
        $sections = match ($portalType) {
            Portal::OGRETMEN => $nav['ogretmen'],
            Portal::OGRENCI  => $nav['ogrenci'],
            Portal::VELI     => $nav['veli'],
            default          => [
                [
                    'section' => 'Genel',
                    'items'   => [
                        ...($home === '/panel/muhasebe' ? [] : [['label' => 'Dashboard', 'url' => $home, 'icon' => 'dashboard', 'perm' => nav_home_perm($home)]]),
                        ['label' => 'Öğrenciler',        'url' => '/panel/ogrenciler',         'icon' => 'users',    'perm' => 'students_read'],
                        ['label' => 'Ön Kayıt',          'url' => '/panel/on-kayit',           'icon' => 'clipboard','perm' => 'on_kayit_read'],
                        ['label' => 'Öğretmenler',       'url' => '/panel/ogretmenler',        'icon' => 'user',     'perm' => 'teachers_read'],
                        ['label' => 'Şubeler',           'url' => '/panel/siniflar',           'icon' => 'class',    'perm' => 'classes_read'],
                    ],
                ],
                [
                    'section' => 'Ders Programı',
                    'items'   => [
                        ['label' => 'Ders Programı Menüsü', 'url' => '/panel/ders-programi', 'icon' => 'calendar', 'exact' => true, 'perm' => 'dp_read'],
                        ['label' => 'Bilgi Panosu',         'url' => '/panel/ders-programi/bilgi-panosu', 'icon' => 'board', 'perm' => 'dp_read'],
                        ['label' => 'Haftalık Program',     'url' => '/panel/program',       'icon' => 'class',    'perm' => 'schedule_read'],
                    ],
                ],
                [
                    'section' => 'Akademik',
                    'items'   => [
                        ['label' => 'Ödevler',         'url' => '/panel/odevler',          'icon' => 'assignment', 'perm' => 'assignments_read'],
                        ['label' => 'Devamsızlık',     'url' => '/panel/devamsizlik',      'icon' => 'attendance', 'perm' => 'attendance_read'],
                        ['label' => 'Alınmayan Yoklamalar', 'url' => '/panel/yoklama/alinmayan', 'icon' => 'attendance', 'perm' => 'attendance_missing'],
                        ['label' => 'Birebir / Etüt',  'url' => '/panel/etut',             'icon' => 'calendar',   'perm' => 'etut_read'],
                        ['label' => 'Rehberlik',       'url' => '/panel/rehberlik',        'icon' => 'guidance',   'perm' => 'guidance_read'],
                        ['label' => 'Görüşme Notları', 'url' => '/panel/rehberlik/notlar', 'icon' => 'guidance',   'perm' => 'guidance_read'],
                    ],
                ],
                [
                    'section' => 'Bursluluk',
                    'items'   => [
                        ['label' => 'Online Başvurular', 'url' => '/panel/bursluluk/basvurular',    'icon' => 'log',        'perm' => 'bursluluk_read'],
                        ['label' => 'Karekod Giriş',     'url' => '/panel/bursluluk/karekod-giris', 'icon' => 'attendance', 'perm' => 'bursluluk_update'],
                        ['label' => 'Öğrenci Bul',       'url' => '/panel/bursluluk/ara',           'icon' => 'users',      'perm' => 'bursluluk_read'],
                        ['label' => 'Öğrenci Listesi',   'url' => '/panel/bursluluk/ogrenciler',    'icon' => 'class',      'perm' => 'bursluluk_update'],
                        ['label' => 'Kurum İçi Öğrenci Ekle/Düzenle', 'url' => '/panel/bursluluk/kurum-ogrencileri', 'icon' => 'users', 'perm' => 'bursluluk_update'],
                        ['label' => 'Sınav Salonları',   'url' => '/panel/bursluluk/salonlar',      'icon' => 'class',      'perm' => 'bursluluk_read'],
                        ['label' => 'Bursluluk Raporlar','url' => '/panel/bursluluk/raporlar',      'icon' => 'report',     'perm' => 'bursluluk_read'],
                        ['label' => 'Excel Yükle',       'url' => '/panel/bursluluk/excel-yukle',   'icon' => 'assignment', 'perm' => 'bursluluk_import'],
                        ['label' => 'Bursluluk Özet',    'url' => '/panel/bursluluk',               'icon' => 'bursluluk',  'exact' => true, 'perm' => 'bursluluk_read'],
                    ],
                ],
                [
                    'section' => 'Finans',
                    'items'   => [
                        ['label' => 'Gelir / Gider',   'url' => '/panel/kurucu/gelir-gider',   'icon' => 'finance',     'perm' => 'finance_read', 'ledger_hide' => true],
                        ['label' => 'Kasa',            'url' => '/panel/kasa',                'icon' => 'finance',     'perm' => 'finance_read', 'fin' => 'v2', 'exact' => true],
                        ['label' => 'Tahsilatlar',     'url' => '/panel/finans/tahsilatlar',  'icon' => 'report',      'perm' => 'finance_read', 'fin' => 'v2'],
                        ['label' => 'Kasa Raporu',     'url' => '/panel/kasa/rapor',  'icon' => 'chart',       'perm' => 'finance_read', 'fin' => 'v2', 'ledger_hide' => true],
                        ['label' => 'Aylık Döküm',     'url' => '/panel/kasa/aylik',  'icon' => 'report',      'perm' => 'finance_read', 'fin' => 'v2', 'ledger' => true],
                        ['label' => 'Borçlular',       'url' => '/panel/finans/borclular',    'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'v2'],
                        ['label' => 'Sözleşmeler',     'url' => '/panel/sozlesmeler',         'icon' => 'contract',    'perm' => 'finance_read', 'fin' => 'legacy'],
                        ['label' => 'Taksitler',       'url' => '/panel/taksitler',           'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'legacy'],
                        ['label' => 'Giderler',        'url' => '/panel/giderler',            'icon' => 'expense',     'perm' => 'expenses_read'],
                        ['label' => 'Maaşlar',         'url' => '/panel/maaslar',             'icon' => 'salary',      'perm' => 'salaries_read'],
                        ['label' => 'İstatistikler',   'url' => '/panel/kurucu/istatistikler', 'icon' => 'chart',      'perm' => 'reports_read'],
                        ['label' => 'Raporlar',        'url' => '/panel/raporlar',            'icon' => 'report',      'perm' => 'reports_read'],
                        ['label' => 'Finans Ayarları', 'url' => '/panel/finans/ayarlar',      'icon' => 'settings',    'perm' => 'finance_settings'],
                    ],
                ],
                [
                    'section' => 'İletişim',
                    'items'   => [
                        ['label' => 'Duyurular',      'url' => '/panel/duyurular',     'icon' => 'bell',     'perm' => 'announcements_read'],
                        ['label' => 'SMS Gönder', 'url' => '/panel/sms/gonder',    'icon' => 'message',  'perm' => 'sms_send'],
                        ['label' => 'SMS Şablonlar',  'url' => '/panel/sms/sablonlar', 'icon' => 'log',      'perm' => 'sms_templates'],
                        ['label' => 'Gönderim Geçmişi', 'url' => '/panel/sms/loglar',    'icon' => 'report',   'perm' => 'sms_read'],
                    ],
                ],
                [
                    'section' => 'Ayarlar',
                    'items'   => [
                        ['label' => 'Dönemler',          'url' => '/panel/admin/donemler',          'icon' => 'calendar', 'perm' => 'settings_read'],
                        ['label' => 'Öğrenci Tanımları', 'url' => '/panel/admin/ogrenci-tanimlari', 'icon' => 'users',    'perm' => 'students_update'],
                        ['label' => 'SMS Ayarları',      'url' => '/panel/sms/ayarlar',             'icon' => 'settings', 'perm' => 'sms_settings'],
                        ['label' => 'Web Sitesi',        'url' => '/panel/website',                 'icon' => 'globe',    'perm' => 'website_read'],
                    ],
                ],
            ],
        };
        if ($home === '/panel/muhasebe') {
            array_unshift($sections, NAV_FRONT_HOME);
        }
    }

    // Finans v2 (5c): kasa kartı çalıştıysa Kasa/Tahsilatlar/Borçlular görünür, eski Sözleşmeler/Taksitler gizlenir
    $sections = nav_fin_filter($sections);

    // Admin God Mode — filtre uygulanmaz
    if ($role === 'admin') {
        return nav_add_teaching($sections, $role);
    }

    // Diğer roller: 'perm' anahtarı varsa Auth::can() ile filtrele
    $filtered = [];
    $seen     = [];
    $home     = [];
    foreach ($sections as $section) {
        $items = [];
        foreach ($section['items'] as $item) {
            // Aynı adres iki kez gösterilmez (ör. rehberlik tabanlı rolde Dashboard = Rehberlik)
            if (!isset($seen[$item['url']]) && nav_allowed($item, $role)) {
                $seen[$item['url']] = true;
                $items[] = $item;
            }
        }
        if (!empty($items) && !empty($section['single'])) {
            $home[] = ['section' => $section['section'], 'single' => true, 'items' => $items];
        } elseif (!empty($items)) {
            $filtered[] = ['section' => $section['section'], 'items' => $items];
        }
    }
    if ($extra = nav_extra_items($nav['yonetici'], $seen, $role)) {
        $filtered = nav_merge_extra($filtered, $extra, $nav['yonetici']);
    }
    // Hiç yetkisi olmayan rolde menü boş kalmasın
    return array_merge($home, nav_add_teaching($filtered, $role)) ?: [['section' => 'Hesabım', 'items' => [
        ['label' => 'Profilim', 'url' => '/panel/profil', 'icon' => 'profile'],
    ]]];
}

/**
 * Derse de giren kurucu/idari personel (v107): kendi programı, yoklaması ve etütleri «Akademik» başlığının en üstünde
 * (başlık yoksa açılır). Yetkiyle zaten menüde olan ekran ikinci kez eklenmez.
 */
function nav_add_teaching(array $sections, string $role): array
{
    if (!class_exists('TeacherScope', false) || !Auth::check() || Auth::role() !== $role || !TeacherScope::teaches()) {
        return $sections;
    }
    $have = $sections ? array_column(array_merge(...array_column($sections, 'items')), 'url') : [];
    $own  = array_values(array_filter([
        ['label' => 'Ders Programım', 'url' => '/panel/derslerim', 'icon' => 'calendar'],
        ['label' => 'Yoklama Al',     'url' => '/panel/yoklama',   'icon' => 'attendance', 'exact' => true],
        ['label' => 'Birebir / Etüt', 'url' => '/panel/etut',      'icon' => 'calendar', 'perm' => null], // yetki aranmaz: yalnız kendi etütleri
    ], static fn (array $i): bool => !in_array($i['url'], $have, true)
        && !(class_exists('MobileAccess', false) && MobileAccess::closesPath($i['url']))));
    if (!$own) {
        return $sections;
    }
    foreach ($sections as $k => $section) {
        if (in_array($section['section'], ['Akademik', 'Öğrenci & Akademik'], true)) {
            $sections[$k]['items'] = array_merge($own, $section['items']);
            return $sections;
        }
    }
    array_unshift($sections, ['section' => 'Akademik', 'items' => $own]);
    return $sections;
}

/**
 * Role sonradan verilen yetkilerin ekranları (v91): rolün kendi menüsünde olmayan, yetkisi işaretli yönetici ekranları.
 * Yönetici menüsündeki bölüm adına göre gruplu döner. Kasa Defteri'nde muhasebeciden gizlenen Kasa Raporu / Aylık Döküm geri gelmez.
 */
function nav_extra_items(array $source, array $seen, string $role): array
{
    if (!class_exists('Auth', false) || !Auth::check() || Auth::role() !== $role || !in_array(Auth::family(), Auth::STAFF_FAMILIES, true)) {
        return [];
    }
    $limited = nav_ledger_ready() && CashLedger::mode() === 'accountant';
    $extra   = [];
    foreach (nav_fin_filter($source) as $section) {
        foreach ($section['items'] as $item) {
            if (empty($item['perm']) || isset($seen[$item['url']]) || !nav_allowed($item, $role)
                || ($limited && in_array($item['url'], ['/panel/kasa/rapor', '/panel/kasa/aylik'], true))) {
                continue;
            }
            $seen[$item['url']] = true;
            $extra[$section['section']][] = $item;
        }
    }
    return $extra;
}

/**
 * Sonradan verilen ekranları konusuna göre yerleştirir (v92): aynı konudaki başlık varsa onun içine, yoksa yöneticideki
 * adıyla yeni başlığa. Ayrı bir «Ek Yetkiler» başlığı açılmaz (kullanıcı kararı).
 */
function nav_merge_extra(array $own, array $extra, array $source): array
{
    $itemOrder = array_flip(array_column(array_merge(...array_column($source, 'items')), 'url'));
    $names     = array_column($own, 'section');
    foreach ($extra as $title => $items) {
        // Öğrenci/öğretmen/şube ile akademik ekranlar tek «Akademik» başlığında (v93, kullanıcı kararı)
        $title = $title === 'Genel' && !in_array('Genel', $names, true) ? 'Akademik' : $title;
        // Öğretmen/rehberlikte menü uzamasın: ders programı ekranları Akademik altında
        if ($title === 'Ders Programı' && array_intersect(['Derslerim', 'Rehberlik'], $names)) {
            $title = 'Akademik';
        }
        $at = array_search($title, $names, true);
        if ($at === false && ($alias = ['Akademik' => 'Yoklama', 'Finans' => 'Analiz'][$title] ?? null) !== null) {
            $at = array_search($alias, $names, true);
            if ($at !== false && $alias === 'Yoklama') {
                $own[$at]['section'] = $names[$at] = $title; // «Yoklama» başlığı yeni ekranlarla «Akademik» olur
            }
        }
        if ($at === false) {
            $at       = count($own);
            $own[$at] = ['section' => $title, 'items' => []];
            $names[]  = $title;
        }
        // Yöneticideki sıra; orada olmayan öğe (ör. Dashboard) önündeki öğenin yanında kalır
        $rows = [];
        $last = -1;
        foreach ($own[$at]['items'] as $item) {
            $last   = $itemOrder[$item['url']] ?? $last;
            $rows[] = [$last, $item];
        }
        foreach ($items as $item) {
            $rows[] = [$itemOrder[$item['url']], $item];
        }
        usort($rows, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $own[$at]['items'] = array_column($rows, 1);
    }
    $rank  = array_flip(['Akademik', 'Ders Programı', 'Finans', 'Bursluluk', 'İletişim', 'Ayarlar']);
    $first = array_shift($own);
    usort($own, static fn(array $a, array $b): int => ($rank[$a['section']] ?? -1) <=> ($rank[$b['section']] ?? -1));
    // Akademik en üstte; yalnız öğretmen ve rehberlikte kendi ana başlığı önce gelir
    if (($own[0]['section'] ?? '') === 'Akademik' && !in_array($first['section'], ['Genel', 'Derslerim', 'Rehberlik'], true)) {
        return [array_shift($own), $first, ...$own];
    }
    return [$first, ...$own];
}

// ── Bottom Navigation (mobil) ────────────────────────────────────
function get_bottom_nav(string $role, ?string $portalType = null): array
{
    if ($role === 'ortak') { $role = 'kurucu'; } // geçiş uyumluluğu (merge_ortak_kurucu öncesi)
    $bnav = [
        'admin'     => [
            ['label' => 'Kule',       'url' => '/panel/super-admin',              'icon' => 'shield',     'exact' => true],
            ['label' => 'Öğrenci',    'url' => '/panel/ogrenciler',               'icon' => 'users'],
            ['label' => 'Kasa',       'url' => '/panel/kasa',                     'icon' => 'finance',    'fin' => 'v2', 'exact' => true],
            ['label' => 'Alınmayan',  'url' => '/panel/yoklama/alinmayan',        'icon' => 'missing',    'title' => 'Alınmayan Yoklamalar'],
            ['label' => 'SMS Gönder', 'url' => '/panel/sms/gonder',               'icon' => 'message'],
            ['label' => 'Kullanıcı',  'url' => '/panel/super-admin/kullanicilar', 'icon' => 'users'],
            ['label' => 'Sağlık',     'url' => '/panel/super-admin/saglik',       'icon' => 'activity'],
        ],
        'yonetici'  => [
            ['label' => 'Anasayfa',   'url' => '/panel/yonetici',          'icon' => 'dashboard',  'exact' => true],
            ['label' => 'Öğrenci',    'url' => '/panel/ogrenciler',        'icon' => 'users',      'perm' => 'students_read'],
            ['label' => 'Yoklama Al', 'url' => '/panel/yoklama',           'icon' => 'attendance', 'exact' => true, 'perm' => 'attendance_create'],
            ['label' => 'Alınmayan',  'url' => '/panel/yoklama/alinmayan', 'icon' => 'missing',    'perm' => 'attendance_missing', 'title' => 'Alınmayan Yoklamalar'],
            ['label' => 'SMS Gönder', 'url' => '/panel/sms/gonder',        'icon' => 'message',    'perm' => 'sms_send'],
            ['label' => 'Devamsızlık','url' => '/panel/devamsizlik',       'icon' => 'clipboard',  'perm' => 'attendance_read'],
            ['label' => 'Kasa',       'url' => '/panel/kasa',              'icon' => 'finance',    'perm' => 'finance_read', 'fin' => 'v2', 'exact' => true],
            ['label' => 'Bildirim',   'url' => '/panel/bildirimler',       'icon' => 'bell',       'badge' => true],
        ],
        'muhasebe'  => [
            ['label' => 'Anasayfa',   'url' => '/panel/muhasebe',          'icon' => 'dashboard',   'exact' => true],
            ['label' => 'Öğrenci',    'url' => '/panel/ogrenciler',        'icon' => 'users',       'perm' => 'students_read'],
            ['label' => 'Yoklama Al', 'url' => '/panel/yoklama',           'icon' => 'attendance',  'exact' => true, 'perm' => 'attendance_create'],
            ['label' => 'Alınmayan',  'url' => '/panel/yoklama/alinmayan', 'icon' => 'missing',     'perm' => 'attendance_missing', 'title' => 'Alınmayan Yoklamalar'],
            ['label' => 'SMS Gönder', 'url' => '/panel/sms/gonder',        'icon' => 'message',     'perm' => 'sms_send'],
            ['label' => 'Kasa',       'url' => '/panel/kasa',              'icon' => 'finance',     'perm' => 'finance_read', 'fin' => 'v2', 'exact' => true],
            ['label' => 'Borçlu',     'url' => '/panel/finans/borclular',  'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'v2'],
            ['label' => 'Sözleşme',   'url' => '/panel/sozlesmeler',       'icon' => 'contract',    'perm' => 'finance_read', 'fin' => 'legacy'],
            ['label' => 'Gider',      'url' => '/panel/giderler',          'icon' => 'expense',     'perm' => 'expenses_read'],
            ['label' => 'Bildirim',   'url' => '/panel/bildirimler',       'icon' => 'bell',        'badge' => true],
        ],
        'kurucu'    => [
            ['label' => 'Anasayfa',    'url' => '/panel/kurucu',               'icon' => 'dashboard',   'exact' => true, 'perm' => 'finance_read'],
            ['label' => 'Kasa',        'url' => '/panel/kasa',                 'icon' => 'finance',     'exact' => true, 'perm' => 'finance_read', 'fin' => 'v2'],
            ['label' => 'Borçlu',      'url' => '/panel/finans/borclular',     'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'v2'],
            ['label' => 'Öğrenci',     'url' => '/panel/ogrenciler',           'icon' => 'users',       'perm' => 'students_read'],
            ['label' => 'İstatistik',  'url' => '/panel/kurucu/istatistikler', 'icon' => 'chart',       'perm' => 'reports_read'],
            ['label' => 'Gelir/Gider', 'url' => '/panel/kurucu/gelir-gider',   'icon' => 'finance',     'perm' => 'finance_read'],
            ['label' => 'Gider',       'url' => '/panel/giderler',             'icon' => 'expense',     'perm' => 'expenses_read'],
            ['label' => 'Bildirim',    'url' => '/panel/bildirimler',          'icon' => 'bell',        'badge' => true],
        ],
        'rehberlik' => [
            ['label' => 'Anasayfa',    'url' => '/panel/rehberlik',        'icon' => 'dashboard',  'exact' => true, 'perm' => 'guidance_read'],
            ['label' => 'Öğrenci',     'url' => '/panel/ogrenciler',       'icon' => 'users',      'perm' => 'students_read'],
            ['label' => 'Devamsızlık', 'url' => '/panel/devamsizlik',      'icon' => 'attendance', 'perm' => 'attendance_read'],
            ['label' => 'Etüt',        'url' => '/panel/etut',             'icon' => 'clipboard',  'perm' => 'etut_read'],
            ['label' => 'Notlar',      'url' => '/panel/rehberlik/notlar', 'icon' => 'guidance',   'perm' => 'guidance_read'],
            ['label' => 'Duyuru',      'url' => '/panel/duyurular',        'icon' => 'bell',       'perm' => 'announcements_read'],
            ['label' => 'Bildirim',    'url' => '/panel/bildirimler',      'icon' => 'bell',       'badge' => true],
        ],
        'ogretmen'  => [
            ['label' => 'Anasayfa',   'url' => '/panel/ogretmen',   'icon' => 'dashboard',  'exact' => true],
            ['label' => 'Yoklama Al', 'url' => '/panel/yoklama',    'icon' => 'attendance', 'exact' => true, 'perm' => 'attendance_read'],
            ['label' => 'Program',    'url' => '/panel/program',    'icon' => 'calendar',   'perm' => 'schedule_read'],
            ['label' => 'Etüt',       'url' => '/panel/etut',       'icon' => 'clipboard',  'perm' => 'etut_read'],
            ['label' => 'Ödev',       'url' => '/panel/odevler',    'icon' => 'assignment', 'perm' => 'assignments_read'],
            ['label' => 'Öğrenci',    'url' => '/panel/ogrenciler', 'icon' => 'users',      'perm' => 'students_read'],
            ['label' => 'Duyuru',     'url' => '/panel/duyurular',  'icon' => 'bell',       'perm' => 'announcements_read'],
        ],
        'ogrenci'   => [
            ['label' => 'Anasayfa',    'url' => '/panel/ogrenci-panel',       'icon' => 'dashboard',  'exact' => true],
            ['label' => 'Program',     'url' => '/panel/program',             'icon' => 'calendar',   'perm' => 'schedule_read'],
            ['label' => 'Etüt',        'url' => '/panel/etut',                'icon' => 'clipboard',  'perm' => 'etut_read'],
            ['label' => 'Devamsızlık', 'url' => '/panel/ogrenci-devamsizlik', 'icon' => 'attendance', 'perm' => 'attendance_read'],
            ['label' => 'Ödevler',     'url' => '/panel/odevler',             'icon' => 'assignment', 'perm' => 'assignments_read'],
            ['label' => 'Notlar',      'url' => '/panel/notlarim',            'icon' => 'grade',      'perm' => 'reports_read'],
            ['label' => 'Duyuru',      'url' => '/panel/duyurular',           'icon' => 'bell',       'perm' => 'announcements_read'],
            ['label' => 'Profil',      'url' => '/panel/profil',              'icon' => 'profile'],
        ],
        'veli'      => [
            ['label' => 'Anasayfa',    'url' => '/panel/veli',                       'icon' => 'dashboard',  'exact' => true],
            ['label' => 'Devamsızlık', 'url' => '/panel/veli/ogrenci/0/devamsizlik', 'icon' => 'attendance', 'perm' => 'attendance_read'],
            ['label' => 'Program',     'url' => '/panel/veli/ogrenci/0/program',     'icon' => 'calendar',   'perm' => 'schedule_read'],
            ['label' => 'Ödemeler',    'url' => '/panel/veli/finans',                'icon' => 'finance',    'perm' => 'finance_read'],
            ['label' => 'Duyuru',      'url' => '/panel/duyurular',                  'icon' => 'bell',       'perm' => 'announcements_read'],
            ['label' => 'Çocuğum',     'url' => '/panel/veli/ogrenci/0',             'icon' => 'user',       'perm' => 'students_read'],
            ['label' => 'Etüt',        'url' => '/panel/etut',                       'icon' => 'clipboard',  'perm' => 'etut_read'],
            ['label' => 'Bildirim',    'url' => '/panel/bildirimler',                'icon' => 'bell',       'badge' => true],
        ],
    ];

    if (isset($bnav[$role])) {
        $items = $bnav[$role];
    } else {
        $portalType = $portalType ?? Portal::forRole($role);
        $home       = nav_role_home($role, $portalType);
        $items = match ($portalType) {
            Portal::OGRETMEN => $bnav['ogretmen'],
            Portal::OGRENCI  => $bnav['ogrenci'],
            Portal::VELI     => $bnav['veli'],
            default          => [
                ['label' => 'Anasayfa',   'url' => $home,                      'icon' => 'dashboard',   'exact' => true, 'perm' => nav_home_perm($home)],
                ['label' => 'Öğrenci',    'url' => '/panel/ogrenciler',        'icon' => 'users',       'perm' => 'students_read'],
                ['label' => 'Yoklama Al', 'url' => '/panel/yoklama',           'icon' => 'attendance',  'exact' => true, 'perm' => 'attendance_create'],
                ['label' => 'Alınmayan',  'url' => '/panel/yoklama/alinmayan', 'icon' => 'missing',     'perm' => 'attendance_missing', 'title' => 'Alınmayan Yoklamalar'],
                ['label' => 'SMS Gönder', 'url' => '/panel/sms/gonder',        'icon' => 'message',     'perm' => 'sms_send'],
                ['label' => 'Kasa',       'url' => '/panel/kasa',              'icon' => 'finance',     'perm' => 'finance_read', 'fin' => 'v2', 'exact' => true],
                ['label' => 'Borçlu',     'url' => '/panel/finans/borclular',  'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'v2'],
                ['label' => 'Taksit',     'url' => '/panel/taksitler',         'icon' => 'installment', 'perm' => 'finance_read', 'fin' => 'legacy'],
                ['label' => 'Profil',     'url' => '/panel/profil',            'icon' => 'profile'],
            ],
        };
    }

    $items = nav_fin_items($items);

    // Admin filtre uygulanmaz
    if ($role === 'admin') return $items;

    return array_values(array_filter(
        $items,
        fn($item) => nav_allowed($item, $role)
    ));
}

// ── Öğe açılabilir mi? (v85) ─────────────────────────────────────
// Menü, tıklayınca «yetkisiz» veren bağlantı göstermez: yetki + route'un rol kapısı birlikte aranır.
// Rol kapısı route tablosundan okunur (Router::rolesFor), menüde ayrıca yazılmaz.
function nav_allowed(array $item, string $role): bool
{
    $perm = $item['perm'] ?? null;
    if ($perm !== null) {
        $ok = class_exists('PermissionCatalog', false) ? PermissionCatalog::allows($perm) : Auth::can($perm);
        if (!$ok) {
            return false;
        }
    }
    if (!class_exists('Router', false) || !Auth::check() || Auth::role() !== $role) {
        return true;
    }
    if (class_exists('MobileAccess', false) && MobileAccess::closesPath((string) $item['url'])) {
        return false; // telefonda kapatılan bölüm (v118)
    }
    $roles = Router::rolesFor((string) $item['url']);
    return !$roles || Auth::roleGate($roles);
}

/** Özel rolün ana ekranı: klonlandığı rolün panosu (ör. muhasebe tabanlı rol → /panel/muhasebe). */
function nav_role_home(string $role, ?string $portalType): string
{
    $family = Auth::check() && Auth::role() === $role ? Auth::family() : $role;
    return Portal::defaultDashboard($family, $portalType);
}

/** Pano ekranının aradığı yetki (yoksa null). */
function nav_home_perm(string $home): ?string
{
    return match ($home) {
        '/panel/kurucu'    => 'finance_read',
        '/panel/rehberlik' => 'guidance_read',
        default            => null,
    };
}

/**
 * Girişten sonra açılacak ekran: tercih edilen pano kullanıcıya açıksa o, değilse menüsündeki ilk ekran
 * (hiç yetkisi yoksa menüde yalnız profil vardır). (Panosunun yetkisi kapatılan rol «yetkisiz» sayfasında kalmaz.)
 */
function nav_landing(string $role, ?string $portalType, string $preferred): string
{
    if ($role === 'admin') {
        return $preferred;
    }
    if (nav_allowed(['url' => $preferred, 'perm' => nav_home_perm($preferred)], $role)) {
        return $preferred;
    }
    return (string) get_navigation($role, $portalType)[0]['items'][0]['url'];
}

// ── Finans v2 menü sürümü (Aşama 5c) ────────────────────────────
// 'fin' => 'v2'     : yalnız kasa kartı (Finans v2 yeniden çalıştırma) sonrası görünür
// 'fin' => 'legacy' : kart sonrası gizlenir (eski Sözleşmeler/Taksitler; adresler açık kalır)
// Durum layout'ta FinanceCash::$navReady ile verilir; menü kodu veritabanına dokunmaz.
function nav_fin_ready(): bool
{
    return class_exists('FinanceCash', false) && FinanceCash::$navReady === true;
}

function nav_ledger_ready(): bool
{
    return class_exists('CashLedger', false) && CashLedger::$navReady === true;
}

function nav_fin_items(array $items): array
{
    $ready  = nav_fin_ready();
    $ledger = nav_ledger_ready();
    return array_values(array_filter($items, static function ($item) use ($ready, $ledger) {
        $fin = $item['fin'] ?? null;
        if ($fin !== null && ($fin === 'v2') !== $ready) {
            return false;
        }
        if (!empty($item['ledger']) && !$ledger) {
            return false;
        }
        // Kasa Defteri açıkken yalnız kısıtlı (muhasebe ailesi) görünümde gizlenir; müdür/kurucu tabanlı rol görür
        if (!empty($item['ledger_hide']) && $ledger && CashLedger::mode() === 'accountant') {
            return false;
        }
        return true;
    }));
}

function nav_fin_filter(array $sections): array
{
    $out = [];
    foreach ($sections as $section) {
        $section['items'] = nav_fin_items($section['items']);
        if ($section['items']) {
            $out[] = $section;
        }
    }
    return $out;
}
