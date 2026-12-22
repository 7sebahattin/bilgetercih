<?php
/**
 * Panel Route Tanımları
 *
 * Format  : Router::{method}('{path}', '{Controller@method}', [{middleware}]);
 * Middleware listesi:
 *   'auth'              → giriş zorunlu
 *   'guest'             → sadece misafirler (giriş yapmışsa dashboard'a yönlendir)
 *   'role:rol1,rol2'    → belirtilen rollere izin ver (auth içerir)
 *
 * Rol adları: admin | yonetici | muhasebe | kurucu | rehberlik | ogretmen | ogrenci | veli
 */

// ================================================================
// KİMLİK DOĞRULAMA
// ================================================================
Router::get( '/panel/giris', 'AuthController@showLogin', ['guest']);
Router::post('/panel/giris', 'AuthController@login',     ['guest']);
Router::get( '/panel/cikis', 'AuthController@logout',    ['auth']);
Router::get( '/panel/kayit', 'PublicRegistrationController@showForm',   ['guest']);
Router::post('/panel/kayit', 'PublicRegistrationController@register',   ['guest']);

// Halka açık ön kayıt formu: /on-kayit/{jeton} (kök index.php buraya devreder; süreli, tek kullanımlık link)
Router::get( '/panel/on-kayit-formu',         'OnKayitFormController@show',   []);
Router::get( '/panel/on-kayit-formu/{token}', 'OnKayitFormController@show',   []);
Router::post('/panel/on-kayit-formu/{token}', 'OnKayitFormController@submit', []);

// ================================================================
// ANA PANEL (rol bazlı otomatik yönlendirme)
// ================================================================
Router::get('/panel',  'DashboardController@index', ['auth']);
Router::get('/panel/', 'DashboardController@index', ['auth']);

// ================================================================
// SÜPER ADMIN — Kontrol Kulesi, Sistem, Kullanıcı & Erişim
// (Süper Admin her şeye yetkilidir; diğer rollere tüm yetkiyi yalnızca Süper Admin verir)
// ================================================================
Router::get( '/panel/super-admin',                      'SuperAdminController@index',             ['auth', 'role:admin']);
Router::get( '/panel/super-admin/saglik',               'SuperAdminController@health',            ['auth', 'role:admin']);
Router::get( '/panel/super-admin/loglar',               'SuperAdminController@logs',              ['auth', 'role:admin']);
Router::post('/panel/super-admin/opcache-temizle',      'SuperAdminController@clearOpcache',      ['auth', 'role:admin']);
Router::post('/panel/super-admin/error-log-temizle',    'SuperAdminController@clearErrorLog',     ['auth', 'role:admin']);
Router::post('/panel/super-admin/bakim-modu',           'SuperAdminController@toggleMaintenance', ['auth', 'role:admin']);
Router::get( '/panel/super-admin/migrasyon',            'SuperAdminController@migrations',        ['auth', 'role:admin']);
Router::get( '/panel/super-admin/migrasyon/uygulanan',   'SuperAdminController@appliedMigrations', ['auth', 'role:admin']);
Router::post('/panel/super-admin/migrasyon/calistir',   'SuperAdminController@runMigration',      ['auth', 'role:admin']);
Router::post('/panel/super-admin/migrasyon/finans-temizle', 'SuperAdminController@wipeFinanceRecords', ['auth', 'role:admin']);
Router::get( '/panel/super-admin/yedek',                'SuperAdminController@backups',           ['auth', 'role:admin']);
Router::post('/panel/super-admin/yedek/indir',          'SuperAdminController@downloadBackup',    ['auth', 'role:admin']);
Router::post('/panel/super-admin/yedek/al',             'SuperAdminController@takeBackup',        ['auth', 'role:admin']);
Router::post('/panel/super-admin/yedek/sifre',          'SuperAdminController@saveBackupPassword', ['auth', 'role:admin']);
Router::post('/panel/super-admin/yedek/{id}/indir',     'SuperAdminController@downloadStoredBackup', ['auth', 'role:admin']);
// v67: günlük yedek indirme penceresi (masaüstü; Süper Admin, yönetici, muhasebe, kurucu) + oto yedek yedek yolu
Router::post('/panel/yedek/pencere/hazirla',            'BackupController@prepare',               ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/yedek/pencere/ertele',             'BackupController@postpone',              ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/yedek/pencere/{id}/dosya',         'BackupController@file',                  ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/yedek/pencere/{id}/tamam',         'BackupController@done',                  ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/yedek/oto',                        'BackupController@fallback',              ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/super-admin/cop',                  'SuperAdminController@trash',             ['auth', 'role:admin']);
Router::post('/panel/super-admin/cop/geri-yukle',       'SuperAdminController@restoreTrash',      ['auth', 'role:admin']);
Router::post('/panel/super-admin/cop/kalici-sil',       'SuperAdminController@purgeTrash',        ['auth', 'role:admin']);
Router::post('/panel/super-admin/cop/kullanici-anonim',  'SuperAdminController@anonymizeUser',     ['auth', 'role:admin']);
Router::post('/panel/super-admin/cop/oge-geri-al',      'SuperAdminController@restoreTrashItem',  ['auth', 'role:admin']);
Router::post('/panel/super-admin/cop/oge-sil',          'SuperAdminController@purgeTrashItem',    ['auth', 'role:admin']);
Router::get( '/panel/super-admin/oturumlar',            'SuperAdminController@sessions',          ['auth', 'role:admin']);
Router::post('/panel/super-admin/oturum/iptal',         'SuperAdminController@revokeSession',     ['auth', 'role:admin']);
Router::post('/panel/super-admin/oturum/tumunu-iptal',  'SuperAdminController@revokeAllSessions', ['auth', 'role:admin']);
Router::post('/panel/super-admin/impersonate/{id}',     'SuperAdminController@startImpersonate',  ['auth', 'role:admin']);
Router::post('/panel/impersonate/cikis',                'SuperAdminController@stopImpersonate',   ['auth']);

// Kullanıcı & Erişim
Router::get( '/panel/super-admin/kullanicilar',          'AdminController@users',                  ['auth', 'role:admin']);
Router::get( '/panel/super-admin/kullanici/yeni',        'AdminController@createUser',             ['auth', 'role:admin']);
Router::post('/panel/super-admin/kullanici/kaydet',      'AdminController@storeUser',              ['auth', 'role:admin']);
Router::get( '/panel/super-admin/kullanici/{id}',        'AdminController@editUser',               ['auth', 'role:admin']);
Router::post('/panel/super-admin/kullanici/{id}',        'AdminController@updateUser',             ['auth', 'role:admin']);
Router::delete('/panel/super-admin/kullanici/{id}',      'AdminController@deleteUser',             ['auth', 'role:admin']);
Router::post('/panel/super-admin/kullanici/{id}/aktif',  'AdminController@activateUser',           ['auth', 'role:admin']);
// ACL — Kullanıcıya özel yetki (yalnızca Süper Admin)
Router::get( '/panel/super-admin/kullanici/{id}/yetkiler', 'AdminController@userPermissionsJson',  ['auth', 'role:admin']);
Router::post('/panel/super-admin/kullanici/{id}/yetkiler', 'AdminController@saveUserPermissions',  ['auth', 'role:admin']);
// ACL — Rol yetki yönetimi (yalnızca Süper Admin)
Router::get( '/panel/super-admin/roller',                'AdminController@roles',                  ['auth', 'role:admin']);
Router::post('/panel/super-admin/rol/olustur',           'AdminController@createRole',             ['auth', 'role:admin']);
Router::post('/panel/super-admin/rol/{id}/yetkiler',     'AdminController@updateRolePermissions',  ['auth', 'role:admin']);
Router::post('/panel/super-admin/rol/{id}/guncelle',     'AdminController@updateRole',             ['auth', 'role:admin']);
Router::post('/panel/super-admin/rol/{id}/sil',          'AdminController@deleteRole',             ['auth', 'role:admin']);
// Sistem ayarları
Router::get( '/panel/super-admin/ayarlar',               'AdminController@settings',               ['auth', 'role:admin']);
Router::post('/panel/super-admin/ayarlar',               'AdminController@updateSettings',         ['auth', 'role:admin']);
Router::post('/panel/super-admin/ayarlar/test-eposta',   'AdminController@testMail',               ['auth', 'role:admin']);
Router::post('/panel/super-admin/ayarlar/push-anahtar',  'AdminController@generatePushKeys',       ['auth', 'role:admin']);
Router::post('/panel/super-admin/ayarlar/push-test',     'AdminController@testPush',               ['auth', 'role:admin']);
// Geri bildirimler (tüm kullanıcılar gönderir, Süper Admin yönetir)
Router::get( '/panel/super-admin/geribildirimler',       'FeedbackController@index',               ['auth', 'role:admin']);
Router::post('/panel/super-admin/geribildirim/{id}',     'FeedbackController@update',              ['auth', 'role:admin']);

// Eski /panel/admin/* adresleri → 301 (yer imleri / PWA)
Router::get('/panel/admin',                    'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/kullanicilar',       'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/kullanici/yeni',     'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/kullanici/{id}',     'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/pasif-kullanicilar', 'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/roller',             'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/loglar',             'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/ayarlar',            'LegacyController@adminRedirect', ['auth']);
Router::get('/panel/admin/geribildirimler',    'LegacyController@adminRedirect', ['auth']);

// ================================================================
// DÖNEM YÖNETİMİ
// ================================================================
Router::get( '/panel/admin/donemler',                    'TermController@index',           ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/donem/kaydet',                'TermController@store',           ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/donem/{id}/guncelle',         'TermController@update',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/donem/{id}/sil',              'TermController@delete',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/donem/{id}/aktif',            'TermController@activate',        ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/donem/{id}/ogrenci-ekle',     'TermController@migrateStudents', ['auth', 'role:admin,yonetici']);
Router::get( '/panel/admin/donem/{id}/devir',             'TermRolloverController@index',         ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/donem/{id}/devir/subeler',     'TermRolloverController@copyClasses',   ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/donem/{id}/devir/ogrenciler',  'TermRolloverController@carryStudents', ['auth', 'role:admin,yonetici']);
Router::post('/panel/donem-degistir',                    'TermController@switchTerm',      ['auth']);

// ================================================================
// GERİ BİLDİRİM (Tüm kullanıcılar)
// ================================================================
Router::post('/panel/feedback',                  'FeedbackController@store',         ['auth']);

// ================================================================
// YÖNETİCİ — Kurum Müdürü
// ================================================================
Router::get('/panel/yonetici',                  'YoneticiController@index',         ['auth', 'role:admin,yonetici']);

// Öğrenci Yönetimi
Router::get( '/panel/ogrenciler',               'StudentController@index',          ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
// Ön Kayıt (core/OnKayit.php): kayıt görüşmeleri, link ile gelen taslaklar, resmi kayda çevirme
Router::get( '/panel/on-kayit',                      'OnKayitController@index',        ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/kaydet',               'OnKayitController@store',        ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/link',                 'OnKayitController@createLink',   ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/link/{id}/sure',       'OnKayitController@linkDuration', ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/link/{id}/paylasildi', 'OnKayitController@linkShared',   ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/link/{id}/iptal',      'OnKayitController@linkRevoke',   ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/{id}/guncelle',        'OnKayitController@update',       ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/{id}/resmi-kayit',     'OnKayitController@convert',      ['auth', 'role:admin,yonetici']);
Router::post('/panel/on-kayit/{id}/sil',             'OnKayitController@delete',       ['auth', 'role:admin,yonetici']);
Router::get( '/panel/on-kayit/{id}/foto',            'OnKayitController@photo',        ['auth', 'role:admin,yonetici']);
// Okul listesi: «Okul Adı» kutularında öneri + elle ekleme (v44, core/SchoolList.php)
Router::get( '/panel/okullar/liste',          'SchoolController@list',            ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/okullar/ekle',           'SchoolController@store',           ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/ogrenciler/hizli-ara',     'StudentController@quickSearch',    ['auth', 'role:admin,yonetici,rehberlik,ogretmen,muhasebe,kurucu']);

// Öğretmenler: toplu ekleme (Excel / tablo) + şifre paylaş (v23)
Router::get( '/panel/ogretmenler',               'TeacherController@index',          ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ogretmenler/sablon',        'TeacherController@template',       ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogretmenler/excel',         'TeacherController@excel',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogretmenler/onizle',        'TeacherController@preview',        ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogretmenler/kaydet',        'TeacherController@store',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogretmenler/{id}/brans',    'TeacherController@updateBranches', ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogretmenler/{id}/duzenle',  'TeacherController@update',         ['auth', 'role:admin,yonetici']);
Router::post('/panel/kullanici/{id}/sifre-paylas', 'TeacherController@sharePassword', ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ogrenci/yeni',             'StudentController@create',         ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogrenci/kaydet',           'StudentController@store',          ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ogrenci/veli-ara',         'StudentController@lookupGuardian', ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/ogrenci/tc-ara',           'StudentController@lookupByTc',     ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogrenci/{id}/kayit-yenile','StudentController@renewEnrollment',['auth', 'role:admin,yonetici']);
Router::get( '/panel/ogrenci/{id}',             'StudentController@show',           ['auth', 'role:admin,yonetici,rehberlik,ogretmen,muhasebe,kurucu']);
// Öğrenci kartı: Finans & Sözleşme sekmeleri (Finans v2, Aşama 5a — masaüstünde finans PIN'i)
Router::get( '/panel/ogrenci/{id}/finans',      'StudentController@finance',        ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/ogrenci/{id}/finans/fiyat', 'FinanceCardController@savePrice',  ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/finans/plan',  'FinanceCardController@savePlan',   ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/finans/earsiv','FinanceCardController@toggleEarsiv',['auth', 'role:admin,yonetici,muhasebe']);
// Finans v2, Aşama 5b — ödeme, makbuz, geri ödeme, kaydı kapat, ekstre
Router::post('/panel/ogrenci/{id}/finans/odeme',                 'FinancePaymentController@storePayment',  ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/finans/odeme/{pid}/iptal',     'FinancePaymentController@voidPayment',   ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/finans/iade',                  'FinancePaymentController@storeRefund',   ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/finans/iade/{rid}/iptal',      'FinancePaymentController@voidRefund',    ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/finans/kapat',                 'FinancePaymentController@close',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/ogrenci/{id}/finans/makbuz/{pid}',          'FinancePaymentController@receipt',       ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/ogrenci/{id}/finans/makbuz/{pid}/veri',     'FinancePaymentController@receiptData',   ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/ogrenci/{id}/finans/iade-makbuz/{rid}',     'FinancePaymentController@refundReceipt', ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/ogrenci/{id}/finans/iade-makbuz/{rid}/veri','FinancePaymentController@refundData',    ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/ogrenci/{id}/finans/paylas-kayit',          'FinancePaymentController@logShare',      ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/ogrenci/{id}/finans/ekstre',                'FinancePaymentController@statement',     ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/ogrenci/{id}/sozlesme',    'StudentController@contract',       ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/ogrenci/{id}/sozlesme/yazdir', 'StudentController@contractPrint', ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/ogrenci/{id}/sozlesme/kaynak', 'StudentController@saveKaynak', ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/sozlesme/yukle', 'FinanceCardController@uploadDocument', ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/ogrenci/{id}/sozlesme/dosya/{doc}', 'FinanceCardController@document', ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/ogrenci/{id}/sozlesme/dosya/{doc}/kaldir', 'FinanceCardController@removeDocument', ['auth', 'role:admin,yonetici,muhasebe']);
// v37: muhasebe de öğrenci düzenler (yine students_update yetkisi gerekir); düzenlemeler İşlem Geçmişi'ne yazılır
Router::get( '/panel/ogrenci/{id}/duzenle',     'StudentController@edit',           ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/guncelle',    'StudentController@update',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/foto',        'StudentController@updatePhoto',     ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/ogrenci/{id}/foto-sil',   'StudentController@deletePhoto',     ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/ogrenci/{id}/gecmis',      'StudentController@history',         ['auth', 'role:admin,yonetici,kurucu,muhasebe']);
// Öğrenci kartı: İdareci Notları (yalnız Süper Admin, Müdür, Kurucu, Önbüro)
Router::post('/panel/ogrenci/{id}/not/ekle',               'StudentController@storeAdminNote',  ['auth', 'role:admin,yonetici,kurucu,muhasebe']);
Router::post('/panel/ogrenci/{id}/not/{nid}/guncelle',     'StudentController@updateAdminNote', ['auth', 'role:admin,yonetici,kurucu,muhasebe']);
Router::post('/panel/ogrenci/{id}/not/{nid}/sil',          'StudentController@deleteAdminNote', ['auth', 'role:admin,yonetici,kurucu,muhasebe']);
Router::get( '/panel/ogrenciler/excel-ornek',         'StudentController@downloadSample',     ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogrenciler/excel-import',        'StudentController@importExcel',        ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ogrenciler/excel-export',        'StudentController@exportExcel',        ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogrenciler/excel-guncelle',      'StudentController@updateFromExcel',    ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ogrenciler/excel-eslesme',       'StudentController@excelSyncPage',      ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ogrenciler/eslesme-ornek',       'StudentController@downloadSyncSample', ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogrenciler/excel-eslesme-onizle','StudentController@excelSyncPreview',   ['auth', 'role:admin,yonetici']);
Router::post('/panel/ogrenciler/excel-eslesme-uygula','StudentController@excelSyncApply',     ['auth', 'role:admin,yonetici']);

// Şube Yönetimi (classes tablosu şubeleri temsil eder)
// NOT: BranchController kaldırıldı, classes tablosu şubeleri temsil ediyor

// Sınıf Yönetimi (aslında şube yönetimi)
Router::get( '/panel/siniflar',                      'ClassController@index',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/sinif/kaydet',                  'ClassController@store',          ['auth', 'role:admin,yonetici']);
Router::get( '/panel/sinif/{id}',                    'ClassController@show',           ['auth', 'role:admin,yonetici,ogretmen']);
Router::post('/panel/sinif/{id}/ayarlar',             'ClassController@updateSettings', ['auth', 'role:admin,yonetici']);
Router::post('/panel/sinif/{id}/sil',                 'ClassController@destroy',        ['auth', 'role:admin,yonetici']);
Router::post('/panel/sinif/{id}/ogrenci-ekle',       'ClassController@enroll',         ['auth', 'role:admin,yonetici']);
Router::post('/panel/sinif/{id}/ogrenci-toplu',      'ClassController@bulkAction',     ['auth', 'role:admin,yonetici']);
Router::post('/panel/sinif/{id}/ogrenci/{sid}/cikar','ClassController@unenroll',       ['auth', 'role:admin,yonetici']);
Router::post('/panel/sinif/{id}/program/ekle',       'ClassController@addSchedule',    ['auth', 'role:admin,yonetici']);
Router::post('/panel/sinif/{id}/program/{pid}/sil',  'ClassController@deleteSchedule', ['auth', 'role:admin,yonetici']);

// Ders Yönetimi (Admin)
Router::get( '/panel/admin/dersler',                 'AdminController@courses',        ['auth', 'role:admin']);
Router::post('/panel/admin/ders/kaydet',             'AdminController@storeCourse',    ['auth', 'role:admin']);
Router::post('/panel/admin/ders/{id}/sil',           'AdminController@deleteCourse',   ['auth', 'role:admin']);

// Ders Programı
Router::get( '/panel/program',                  'ScheduleController@index',         ['auth', 'role:admin,yonetici,ogretmen,ogrenci']);
Router::get( '/panel/derslerim',                'ScheduleController@mine',          ['auth', 'role:admin,yonetici,ogretmen']);
Router::post('/panel/program/kaydet',           'ScheduleController@store',         ['auth', 'role:admin,yonetici']);
Router::post('/panel/program/{id}/sil',         'ScheduleController@destroy',       ['auth', 'role:admin,yonetici']);

// Ders Programı modülü (v46, 1. aşama): menü + pencereler (veri JSON, tek kayıt ucu, «şu an çalışıyor» nabzı)
Router::get( '/panel/ders-programi',            'DersProgramiController@index',     ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ders-programi/veri',       'DersProgramiController@veri',      ['auth', 'role:admin,yonetici']);
Router::post('/panel/ders-programi/islem',      'DersProgramiController@islem',     ['auth', 'role:admin,yonetici']);
Router::post('/panel/ders-programi/nabiz',      'DersProgramiController@nabiz',     ['auth', 'role:admin,yonetici']);
// 5. aşama: sürümler (yedek), «Kaydet ve yayınla», ders öncesi bildirim ayarı
Router::get( '/panel/ders-programi/surumler',          'DersProgramiController@surumler',   ['auth', 'role:admin,yonetici']);
Router::post('/panel/ders-programi/surum',             'DersProgramiController@surum',      ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ders-programi/surum/{id}/indir',  'DersProgramiController@surumIndir', ['auth', 'role:admin,yonetici']);
// 6. aşama: Excel'e aktar
Router::get( '/panel/ders-programi/excel',            'DersProgramiController@excel',      ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ders-programi/pano',             'DersProgramiController@pano',       ['auth', 'role:admin,yonetici']);
Router::get( '/panel/ders-programi/bilgi-panosu',     'DersProgramiController@panoPage',   ['auth', 'role:admin,yonetici']);

// ================================================================
// BİREBİR / ETÜT RANDEVU SİSTEMİ
// ================================================================
Router::get( '/panel/etut',                     'EtutController@index',         ['auth', 'role:admin,yonetici,rehberlik,ogretmen,ogrenci,veli,kurucu']);
Router::get( '/panel/etut/acik-saatler',        'EtutController@availableSlots',['auth', 'role:admin,yonetici,rehberlik,ogretmen,ogrenci']);
Router::post('/panel/etut/talep-olustur',       'EtutController@createRequest', ['auth', 'role:admin,yonetici,rehberlik,ogretmen,ogrenci']);
Router::post('/panel/etut/talep/{id}/onayla',   'EtutController@approveRequest',['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::post('/panel/etut/talep/{id}/reddet',   'EtutController@rejectRequest', ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::post('/panel/etut/talep/{id}/durum',    'EtutController@updateRequestStatus', ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::post('/panel/etut/talep/{id}/gelmedi-sms', 'EtutController@absentSms',  ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::post('/panel/etut/talep/{id}/iptal',    'EtutController@cancelRequest', ['auth', 'role:admin,yonetici,rehberlik,ogretmen,ogrenci']);
Router::post('/panel/etut/ayarlar',             'EtutController@saveSettings',  ['auth', 'role:admin,yonetici']);
Router::post('/panel/etut/slot-ekle',           'EtutController@createSlot',    ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::post('/panel/etut/slot/{id}/sil',       'EtutController@deleteSlot',    ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::post('/panel/etut/randevu-al',          'EtutController@book',          ['auth', 'role:admin,yonetici,rehberlik,ogretmen,ogrenci']);
Router::post('/panel/etut/randevu/{id}/durum',  'EtutController@updateStatus',  ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::post('/panel/etut/randevu/{id}/iptal',  'EtutController@cancelBooking', ['auth', 'role:admin,yonetici,rehberlik,ogretmen,ogrenci']);

// ================================================================
// MUHASEBE
// ================================================================
Router::get( '/panel/muhasebe',                 'MuhasebeController@index',         ['auth', 'role:admin,muhasebe']); // Önbüro anasayfası (v95)
Router::get( '/panel/sozlesmeler',              'ContractController@index',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/sozlesme/yeni/{id}',       'ContractController@create',        ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/sozlesme/kaydet',          'ContractController@store',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/sozlesme/{id}',            'ContractController@show',          ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/sozlesme/{id}/guncelle',   'ContractController@update',        ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/sozlesme/{id}/iptal',      'ContractController@cancel',        ['auth', 'role:admin,yonetici']);
Router::get( '/panel/taksitler',                'InstallmentController@index',      ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/taksit/{id}/guncelle',     'ContractController@updateInstallment', ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/odeme/kaydet',             'PaymentController@store',          ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/odeme/{id}/guncelle',      'PaymentController@update',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/odeme/{id}/sil',           'PaymentController@destroy',        ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/makbuz/{id}',              'PaymentController@receipt',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/odeme/hatirlatma',         'PaymentController@reminder',        ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/giderler',                 'ExpenseController@index',          ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/gider/kaydet',             'ExpenseController@store',          ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/gider/{id}/guncelle',      'ExpenseController@update',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/gider/{id}/sil',           'ExpenseController@destroy',        ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/admin/gider-kategorileri', 'ExpenseController@categories',     ['auth', 'role:admin']);
Router::post('/panel/admin/gider-kategori/kaydet', 'ExpenseController@storeCategory', ['auth', 'role:admin']);
Router::post('/panel/admin/gider-kategori/{id}/sil', 'ExpenseController@deleteCategory', ['auth', 'role:admin']);
// Öğrenci Tanımları (v56): Referans, Kurs Tipi, Alan Bölüm Dal
Router::get( '/panel/admin/ogrenci-tanimlari',              'StudentDefinitionController@index',  ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/ogrenci-tanimlari/sinif-ekle',   'StudentDefinitionController@addGrade',  ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/ogrenci-tanimlari/siniflar',     'StudentDefinitionController@saveGrades', ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/ogrenci-tanimlari/kaydet',       'StudentDefinitionController@store',  ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/ogrenci-tanimlari/{id}/guncelle','StudentDefinitionController@update', ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/ogrenci-tanimlari/{id}/durum',   'StudentDefinitionController@toggle', ['auth', 'role:admin,yonetici']);
Router::post('/panel/admin/ogrenci-tanimlari/{id}/sil',     'StudentDefinitionController@delete', ['auth', 'role:admin,yonetici']);
// Finans Ayarları (Finans v2, Aşama 5a): ödeme yöntemleri + kasa/banka hesapları
Router::get( '/panel/finans/ayarlar',                  'FinanceSettingsController@index',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/ayarlar/yontem/kaydet',     'FinanceSettingsController@saveMethod',    ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/ayarlar/yontem/{id}/durum', 'FinanceSettingsController@toggleMethod',  ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/ayarlar/hesap/kaydet',      'FinanceSettingsController@saveAccount',   ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/ayarlar/hesap/{id}/durum',  'FinanceSettingsController@toggleAccount', ['auth', 'role:admin,yonetici,muhasebe']);
// Finans v2 — 5d: SMS ödeme hatırlatmaları (ayar ekranı finance_settings; elle SMS finance_sms; yedek yol /panel/finans dışında, PIN istemez)
Router::get( '/panel/finans/sms-hatirlatma',                  'FinanceReminderController@index',        ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/sms-hatirlatma/ayarlar',          'FinanceReminderController@saveSettings', ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/sms-hatirlatma/kural/kaydet',     'FinanceReminderController@saveRule',     ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/sms-hatirlatma/kural/{id}/durum', 'FinanceReminderController@toggleRule',   ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/sms-hatirlatma/kural/{id}/sil',   'FinanceReminderController@deleteRule',   ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/sms-hatirlatma/test',             'FinanceReminderController@testSend',     ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/sms-hatirlatma/calistir',         'FinanceReminderController@runNow',       ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/finans/sms/hazirla',                     'FinanceReminderController@manualPreview', ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/finans/sms/gonder',                      'FinanceReminderController@manualSend',   ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/hatirlatma/yedek',                       'FinanceReminderController@fallback',     ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
// Kasa, gün sonu, borçlular, tahsilatlar (Finans v2, Aşama 5c)
Router::get( '/panel/kasa',                        'FinanceCashController@index',          ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/kasa/hareket',                'FinanceCashController@storeManual',    ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/kasa/hareket/{id}/iptal',     'FinanceCashController@voidManual',     ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/kasa/transfer',               'FinanceCashController@storeTransfer',  ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/kasa/transfer/{id}/iptal',    'FinanceCashController@voidTransfer',   ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/kasa/kapat',                  'FinanceCashController@close',          ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/kasa/kapanis/{id}/ac',        'FinanceCashController@reopen',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/kasa/kapanis/{id}',           'FinanceCashController@closingPrint',   ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/kasa/rapor',                  'FinanceCashController@report',         ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/kasa/farklar',                'FinanceCashController@diffs',          ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::post('/panel/kasa/devir',                  'FinanceCashController@receiveHandover',['auth', 'role:admin,yonetici']);
Router::post('/panel/kasa/kor-sayim',              'FinanceCashController@setBlind',       ['auth', 'role:admin,yonetici']);
Router::get( '/panel/kasa/aylik',                  'FinanceCashController@monthly',        ['auth', 'role:admin,yonetici,kurucu']);
Router::get( '/panel/kasa/aylik/{ym}',             'FinanceCashController@monthlyShow',    ['auth', 'role:admin,yonetici,kurucu']);
Router::post('/panel/kasa/aylik/{ym}/kapat',       'FinanceCashController@monthlyClose',   ['auth', 'role:admin,yonetici']);
Router::post('/panel/kasa/aylik/{ym}/ac',          'FinanceCashController@monthlyReopen',  ['auth', 'role:admin,yonetici']);
Router::get( '/panel/kasa/aylik/{ym}/yazdir',      'FinanceCashController@monthlyPrint',   ['auth', 'role:admin,yonetici,kurucu']);
Router::get( '/panel/finans/borclular',            'FinanceCashController@debtors',        ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/finans/tahsilatlar',          'FinanceCashController@collections',    ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/maaslar',                  'SalaryController@index',           ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/maas/kaydet',              'SalaryController@store',            ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/maas/{id}/ode',            'SalaryController@markPaid',         ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/maas/{id}/guncelle',       'SalaryController@update',           ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/maas/{id}/sil',            'SalaryController@destroy',          ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/raporlar',                 'ReportController@index',           ['auth', 'role:admin,yonetici,muhasebe,kurucu']);
Router::get( '/panel/yazdir',                   'PrintController@render',           ['auth', 'role:admin,yonetici,muhasebe,kurucu,ogretmen,rehberlik']);

// ================================================================
// KURUCU / ORTAK / YATIRIMCI — Salt Okuma + Dashboard (tek rol: kurucu)
// ================================================================
Router::get('/panel/kurucu',                    'KurucuController@index',            ['auth', 'role:admin,kurucu,yonetici,muhasebe']);
Router::get('/panel/kurucu/gelir-gider',        'KurucuController@financials',       ['auth', 'role:admin,kurucu,yonetici,muhasebe']);
Router::get('/panel/kurucu/istatistikler',      'KurucuController@statistics',       ['auth', 'role:admin,kurucu,yonetici,muhasebe']);
// Eski /panel/ortak* adresleri → 301
Router::get('/panel/ortak',                     'KurucuController@legacyRedirect',   ['auth']);
Router::get('/panel/ortak/gelir-gider',         'KurucuController@legacyRedirect',   ['auth']);
Router::get('/panel/ortak/istatistikler',       'KurucuController@legacyRedirect',   ['auth']);

// ================================================================
// REHBERLİK
// ================================================================
Router::get( '/panel/rehberlik',                    'RehberlikController@index',        ['auth', 'role:admin,yonetici,rehberlik']);
Router::get( '/panel/rehberlik/notlar',             'RehberlikController@notesList',    ['auth', 'role:admin,yonetici,rehberlik']);
Router::get( '/panel/rehberlik/ogrenci/{id}',       'RehberlikController@student',      ['auth', 'role:admin,yonetici,rehberlik']);
Router::post('/panel/rehberlik/not/kaydet',         'RehberlikController@storeNote',    ['auth', 'role:admin,yonetici,rehberlik,ogretmen']);
Router::get( '/panel/rehberlik/not/{id}/duzenle',   'RehberlikController@editNote',     ['auth', 'role:admin,yonetici,rehberlik']);
Router::post('/panel/rehberlik/not/{id}/guncelle',  'RehberlikController@updateNote',   ['auth', 'role:admin,yonetici,rehberlik']);
Router::post('/panel/rehberlik/not/{id}/sil',       'RehberlikController@deleteNote',   ['auth', 'role:admin,yonetici,rehberlik']);
Router::get( '/panel/devamsizlik',                  'AttendanceController@summary',     ['auth', 'role:admin,yonetici,rehberlik']);
Router::post('/panel/devamsizlik/veli-bildir',      'AttendanceController@notifyParent',['auth', 'role:admin,yonetici,rehberlik']);

// ================================================================
// BURSLULUK SONUÇ & GÖRÜŞME SİSTEMİ (eski bilgetercih.derspros.com.tr)
// ================================================================
$bursStaff  = ['auth', 'role:admin,yonetici,muhasebe,rehberlik,ogretmen,kurucu'];
$bursAction = ['auth', 'role:admin,yonetici,rehberlik,ogretmen'];
$bursAdmin  = ['auth', 'role:admin,yonetici'];

Router::get( '/panel/bursluluk',                        'BurslulukController@index',            $bursStaff);
Router::get( '/panel/bursluluk/basvurular',             'BurslulukController@applications',     $bursStaff);
Router::get( '/panel/bursluluk/basvurular/excel',       'BurslulukController@exportApplicationsCsv', $bursStaff);
Router::post('/panel/bursluluk/basvurular/ayarlar',     'BurslulukController@saveApplicationSettings', $bursAdmin);
Router::post('/panel/bursluluk/basvuru/{id}/durum',     'BurslulukController@updateApplicationStatus', $bursAction);
Router::post('/panel/bursluluk/basvuru/{id}/seans',     'BurslulukController@updateApplicationSession', $bursAction);
Router::post('/panel/bursluluk/basvuru/{id}/sil',       'BurslulukController@deleteApplication',$bursAdmin);
Router::get( '/panel/bursluluk/karekod-giris',           'BurslulukController@qrCheckin',        $bursAction);
Router::post('/panel/bursluluk/karekod-giris/sorgula',   'BurslulukController@qrCheckinLookup',  $bursAction);
Router::post('/panel/bursluluk/karekod-giris/onayla',    'BurslulukController@qrCheckinConfirm', $bursAction);
Router::post('/panel/bursluluk/karekod-giris/geri-al',   'BurslulukController@qrCheckinUndo',    $bursAction);
Router::get( '/panel/bursluluk/kurum-ogrencileri',                    'BurslulukController@internalStudents', $bursAdmin);
Router::post('/panel/bursluluk/kurum-ogrencileri/ekle',               'BurslulukController@internalStore',    $bursAdmin);
Router::post('/panel/bursluluk/kurum-ogrencileri/excel-yukle',        'BurslulukController@internalImport',   $bursAdmin);
Router::get( '/panel/bursluluk/kurum-ogrencileri/sablon',             'BurslulukController@internalTemplate', $bursAdmin);
Router::post('/panel/bursluluk/kurum-ogrencileri/seans-ata',          'BurslulukController@internalAssign',   $bursAdmin);
Router::get( '/panel/bursluluk/kurum-ogrencileri/esitle-onizle',      'BurslulukController@internalSyncPreview', $bursAdmin);
Router::post('/panel/bursluluk/kurum-ogrencileri/esitle',             'BurslulukController@internalSyncApply',   $bursAdmin);
Router::post('/panel/bursluluk/kurum-ogrencileri/{id}/guncelle',      'BurslulukController@internalUpdate',   $bursAdmin);
Router::post('/panel/bursluluk/kurum-ogrencileri/{id}/sil',           'BurslulukController@internalDelete',   $bursAdmin);
Router::get( '/panel/bursluluk/salonlar',               'BurslulukController@rooms',            $bursStaff);
Router::post('/panel/bursluluk/salonlar/ekle',          'BurslulukController@storeRoom',        $bursAdmin);
Router::post('/panel/bursluluk/salonlar/{id}/guncelle', 'BurslulukController@updateRoom',       $bursAdmin);
Router::post('/panel/bursluluk/salonlar/{id}/sil',      'BurslulukController@deleteRoom',       $bursAdmin);
Router::post('/panel/bursluluk/salonlar/otomatik-dagit','BurslulukController@autoAssignRooms',  $bursAdmin);
Router::post('/panel/bursluluk/salonlar/temizle',       'BurslulukController@clearRoomAssignments', $bursAdmin);
Router::post('/panel/bursluluk/salonlar/yayinla',       'BurslulukController@toggleRoomsPublish',   $bursAdmin);
Router::get( '/panel/bursluluk/salonlar/{id}/yazdir',   'BurslulukController@printRoomList',    $bursStaff);
Router::get( '/panel/bursluluk/ara',                    'BurslulukController@search',           $bursStaff);
Router::get( '/panel/bursluluk/raporlar',               'BurslulukController@reports',          $bursStaff);
Router::get( '/panel/bursluluk/ogrenciler',             'BurslulukController@students',         $bursAdmin);
Router::post('/panel/bursluluk/ogrenciler/toplu-fiyat', 'BurslulukController@bulkUpdatePrices', $bursAdmin);
Router::get( '/panel/bursluluk/excel-yukle',            'BurslulukController@importForm',       $bursAdmin);
Router::post('/panel/bursluluk/excel-yukle',            'BurslulukController@importUpload',     $bursAdmin);
Router::get( '/panel/bursluluk/sablon-indir',           'BurslulukController@downloadTemplate', $bursAdmin);
Router::get( '/panel/bursluluk/sinif-duzenle',          'BurslulukController@classesForm',      $bursAdmin);
Router::post('/panel/bursluluk/sinif-duzenle',          'BurslulukController@renameClass',      $bursAdmin);
Router::post('/panel/bursluluk/donemsiz-ata',           'BurslulukController@assignUnassignedTerm', $bursAdmin);
Router::get( '/panel/bursluluk/ogrenci/{id}/duzenle',    'BurslulukController@edit',             $bursAdmin);
Router::post('/panel/bursluluk/ogrenci/{id}/duzenle',    'BurslulukController@update',           $bursAdmin);
Router::get( '/panel/bursluluk/ogrenci/{id}/kesin-kayit','BurslulukController@convertForm',      ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/bursluluk/ogrenci/{id}/kesin-kayit','BurslulukController@convertSubmit',    ['auth', 'role:admin,yonetici,muhasebe']);
Router::get( '/panel/bursluluk/ogrenci/{id}',            'BurslulukController@show',             $bursStaff);
Router::post('/panel/bursluluk/ogrenci/{id}',           'BurslulukController@handleAction',     $bursAction);

// ================================================================
// ÖĞRETMEN
// ================================================================
Router::get( '/panel/ogretmen',                 'OgretmenController@index',         ['auth', 'role:admin,yonetici,ogretmen']);
Router::get( '/panel/yoklama',                  'AttendanceController@index',       ['auth', 'role:admin,yonetici,ogretmen']);
Router::get( '/panel/yoklama/gecici',           'AttendanceController@substitute',  ['auth', 'role:admin,yonetici,ogretmen']);
Router::get( '/panel/yoklama/alinmayan',        'AttendanceController@missing',     ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/yoklama/uyar',             'AttendanceController@warnTeacher', ['auth', 'role:admin,yonetici,muhasebe']);
Router::post('/panel/yoklama/kaydet',           'AttendanceController@store',       ['auth', 'role:admin,yonetici,ogretmen']);
Router::get( '/panel/odevler',                  'AssignmentController@index',       ['auth', 'role:admin,yonetici,ogretmen,ogrenci']);
Router::post('/panel/odev/kaydet',              'AssignmentController@store',       ['auth', 'role:admin,yonetici,ogretmen']);
Router::get( '/panel/odev/{id}',                'AssignmentController@show',        ['auth', 'role:admin,yonetici,ogretmen,ogrenci']);
Router::post('/panel/odev/{id}/teslim',         'AssignmentController@submit',      ['auth', 'role:ogrenci']);
Router::post('/panel/odev/{id}/notla',          'AssignmentController@gradeSubmission', ['auth', 'role:admin,yonetici,ogretmen']);
Router::post('/panel/odev/{id}/guncelle',       'AssignmentController@update',      ['auth', 'role:admin,yonetici,ogretmen']);
Router::post('/panel/odev/{id}/sil',            'AssignmentController@destroy',     ['auth', 'role:admin,yonetici,ogretmen']);

// ================================================================
// ÖĞRENCİ
// ================================================================
Router::get('/panel/ogrenci-panel',             'OgrenciController@index',          ['auth', 'role:admin,ogrenci']);
Router::get('/panel/ogrenci',                   'OgrenciController@index',          ['auth', 'role:admin,ogrenci']);
Router::get('/panel/sinifim',                   'OgrenciController@myClass',        ['auth', 'role:admin,ogrenci']);
Router::get('/panel/ogrenci-devamsizlik',       'OgrenciController@attendance',     ['auth', 'role:admin,ogrenci']);
Router::get('/panel/rehberlik-kosem',           'OgrenciController@guidance',       ['auth', 'role:admin,ogrenci']);
Router::get('/panel/notlarim',                  'GradeController@index',            ['auth', 'role:admin,ogrenci']);

// ================================================================
// VELİ
// ================================================================
Router::get('/panel/veli',                           'VeliController@index',      ['auth', 'role:admin,veli']);
Router::get('/panel/veli/ogrenci/{id}/program',      'VeliController@schedule',   ['auth', 'role:admin,veli']);
Router::get('/panel/veli/ogrenci/{id}/devamsizlik',  'VeliController@attendance', ['auth', 'role:admin,veli']);
Router::get('/panel/veli/ogrenci/{id}/rehberlik',    'VeliController@guidance',   ['auth', 'role:admin,veli']);
Router::get('/panel/veli/ogrenci/{id}',              'VeliController@student',    ['auth', 'role:admin,veli']);
Router::get('/panel/veli/finans',                    'VeliController@finance',    ['auth', 'role:admin,veli']);

// ================================================================
// İLETİŞİM — Duyurular & Mesajlaşma
// ================================================================
$allRoles = ['auth', 'role:admin,yonetici,kurucu,ogretmen,rehberlik,muhasebe,ogrenci,veli'];
$staffRoles = ['auth', 'role:admin,yonetici,ogretmen'];

Router::get( '/panel/duyurular',                 'AnnouncementController@index',   $allRoles);
Router::get( '/panel/duyuru/yeni',               'AnnouncementController@create',  $staffRoles);
Router::post('/panel/duyuru/kaydet',             'AnnouncementController@store',   $staffRoles);
Router::get( '/panel/duyuru/{id}',               'AnnouncementController@show',    $allRoles);
Router::get( '/panel/duyuru/{id}/duzenle',       'AnnouncementController@edit',    $staffRoles);
Router::post('/panel/duyuru/{id}/guncelle',      'AnnouncementController@update',  $staffRoles);
Router::post('/panel/duyuru/{id}/sil',           'AnnouncementController@destroy', ['auth', 'role:admin,yonetici']);

// Mesajlar yalnız Süper Admin'e açık (v95, kullanıcı kararı)
$messageRoles = ['auth', 'role:admin'];
Router::get( '/panel/mesajlar',                  'MessageController@index',        $messageRoles);
Router::get( '/panel/mesaj/yeni',                'MessageController@create',       $messageRoles);
Router::post('/panel/mesaj/gonder',              'MessageController@send',         $messageRoles);
Router::get( '/panel/mesaj/{id}',                'MessageController@show',         $messageRoles);
Router::post('/panel/mesaj/{id}/yanitla',        'MessageController@reply',        $messageRoles);
Router::post('/panel/mesaj/{id}/sil',            'MessageController@destroy',      $messageRoles);

// ================================================================
// ORTAK — Tüm Giriş Yapmış Kullanıcılar
// ================================================================
Router::get( '/panel/profil',                   'ProfileController@index',          ['auth']);
Router::post('/panel/profil/guncelle',          'ProfileController@update',         ['auth']);
Router::post('/panel/profil/sifre',             'ProfileController@changePassword', ['auth']);
Router::post('/panel/profil/foto',              'ProfileController@updatePhoto',     ['auth']);
Router::post('/panel/profil/foto-sil',          'ProfileController@deletePhoto',     ['auth']);
Router::get( '/panel/sifre-degistir',           'ProfileController@forcedChange',       ['auth']);
Router::post('/panel/sifre-degistir',           'ProfileController@forcedChangeSubmit', ['auth']);
// Masaüstü PIN kilidi (personel; v20)
Router::get( '/panel/kilit',                    'PinController@lockScreen',         ['auth']);
Router::post('/panel/kilit/ac',                 'PinController@unlock',             ['auth']);
Router::post('/panel/kilit/kilitle',            'PinController@lockNow',            ['auth']);
Router::post('/panel/kilit/nabiz',              'PinController@heartbeat',          ['auth']);
Router::post('/panel/kilit/unuttum',            'PinController@forgot',             ['auth']);
Router::get( '/panel/pin-belirle',              'PinController@setupForm',          ['auth']);
Router::post('/panel/pin-belirle',              'PinController@setup',              ['auth']);
Router::post('/panel/profil/pin',               'PinController@change',             ['auth']);
// Web Sitesi İçerik Yönetimi
Router::get( '/panel/website',                  'WebsiteController@index',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/website/ekle',             'WebsiteController@store',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/website/{id}/guncelle',    'WebsiteController@update',         ['auth', 'role:admin,yonetici']);
Router::post('/panel/website/{id}/sil',         'WebsiteController@destroy',        ['auth', 'role:admin,yonetici']);

// ================================================================
// SMS & WHATSAPP
// ================================================================
Router::get( '/panel/sms/ayarlar',           'SmsController@settings',      ['auth', 'role:admin,yonetici']);
Router::post('/panel/sms/ayarlar',           'SmsController@saveSettings',  ['auth', 'role:admin,yonetici']);
Router::get( '/panel/sms/loglar',            'SmsController@logs',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/sms/test',              'SmsController@testSend',      ['auth', 'role:admin,yonetici']);
Router::get( '/panel/sms/bakiye',            'SmsController@balance',       ['auth', 'role:admin,yonetici']);
Router::get( '/panel/sms/gonder',            'SmsController@compose',       ['auth', 'role:admin,yonetici']);
Router::post('/panel/sms/gonder',            'SmsController@send',          ['auth', 'role:admin,yonetici']);
Router::post('/panel/sms/gonder/onizle',     'SmsController@preview',       ['auth', 'role:admin,yonetici']);
Router::get( '/panel/sms/gonder/liste',      'SmsController@studentList',   ['auth', 'role:admin,yonetici']);
Router::get( '/panel/sms/loglar/{id}',       'SmsController@batch',         ['auth', 'role:admin,yonetici']);
Router::post('/panel/sms/loglar/{id}/tekrar', 'SmsController@retry',        ['auth', 'role:admin,yonetici']);
Router::get( '/panel/sms/sablonlar',         'SmsController@templates',     ['auth', 'role:admin,yonetici']);
Router::post('/panel/sms/sablon/kaydet',     'SmsController@saveTemplate',  ['auth', 'role:admin,yonetici']);
Router::post('/panel/sms/sablon/{id}/sil',   'SmsController@deleteTemplate', ['auth', 'role:admin,yonetici']);

Router::get( '/panel/bildirimler',              'NotificationController@index',     ['auth']);
Router::post('/panel/bildirim/{id}/oku',        'NotificationController@markRead',  ['auth']);
Router::post('/panel/bildirimler/tumunu-oku',   'NotificationController@markAll',   ['auth']);
Router::post('/panel/bildirim/{id}/sil',        'NotificationController@destroy',   ['auth']);
Router::post('/panel/bildirimler/sil',          'NotificationController@destroyMany', ['auth']);

// AJAX — Push Notification aboneliği
Router::post('/panel/push/abone',               'PushController@subscribe',         ['auth']);
Router::post('/panel/push/iptal',               'PushController@unsubscribe',       ['auth']);

// ================================================================
// HATA SAYFALARI
// ================================================================
Router::get('/panel/yetkisiz',                  'ErrorController@forbidden',        []);
