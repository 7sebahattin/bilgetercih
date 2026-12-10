# Bilge Tercih — Proje Hafızası (`7sebahattin/bilgetercih`)

## Özet

PHP 8+ & MySQL (PDO), çerçevesiz (Vanilla PHP + Vanilla CSS/JS), Chrome indirilebilir PWA destekli kurum web sitesi, **4+1 Portal** mimarili LMS/ERP paneli (Süper Admin + İdareci, Öğretmen, Öğrenci, Veli) ve birleştirilmiş **Bursluluk Sonuç & Görüşme Sistemi**.

- **Canlı Adres:** `https://bilgetercih.com` (Panel: `/panel`, Süper Admin: `/panel/super-admin`, Bursluluk: `/panel/bursluluk`)
- **Depo:** `https://github.com/7sebahattin/bilgetercih` (`main`)
- **Sürüm / SW Cache:** `v11` (`config/version.php` `APP_VERSION` ↔ `sw.js` `CACHE_NAME = 'bilgetercih-v11'`)

## Mimari & Dosya Haritası

| Alan | Yollar | Açıklama |
|---|---|---|
| Genel Web Sitesi | `index.php`, `app/controllers/HomeController.php`, `app/models/HomeModel.php`, `app/views/*` | Tanıtım sitesi, galeri, YKS, iletişim, sınav |
| Panel Çekirdek & 4+1 Portal | `panel/index.php`, `core/Router.php`, `core/PanelController.php`, `core/Auth.php`, `core/CSRF.php`, `core/Portal.php`, `core/AuditService.php`, `core/FinanceHelper.php` | Session `BT_PANEL`, 4+1 portal eşlemesi (`Portal.php`), 8 temel rol + özel klon roller (RBAC + süreli granüler ACL + impersonate), hassas alan maskeli merkezi denetim günlüğü (`AuditService.php`), idempotent vade senkronizasyonu ve ödeme etiketleri (`FinanceHelper.php`) |
| Panel Yapılandırma | `config/routes.php`, `config/navigation.php`, `config/database.php`, `config/version.php` | Rotalar, 4+1 rol/portal bazlı sidebar ve mobil bottom-nav, DB bağlantısı, sürüm sabiti |
| Süper Admin Kontrol Kulesi | `app/panel/controllers/SuperAdminController.php`, `app/panel/views/super_admin/*` | Kontrol Kulesi (`/panel/super-admin`), sistem sağlığı/OPcache/log, migrasyon merkezi, DB yedek indirme, çöp kutusu geri yükleme/kalıcı silme, aktif oturum iptali ve kullanıcı gözüyle gör (impersonate) |
| Akademik, Öğrenci, Veli & Etüt | `app/panel/controllers/OgrenciController.php`, `app/panel/controllers/VeliController.php`, `app/panel/controllers/EtutController.php`, `app/panel/controllers/AttendanceController.php`, `app/panel/controllers/AssignmentController.php`, `app/panel/views/{ogrenci,veli,ortak,etut}/*` | Öğrenci ve çok-çocuklu Veli ekranları (program, devamsızlık, sınav, rehberlik, finans), ödev notlama, devamsızlık veli bildirimi ve etüt/birebir ders yönetimi (`EtutController.php`) |
| Bursluluk Modülü | `core/BurslulukDatabase.php`, `app/models/BurslulukPublicModel.php`, `app/views/bursluluk.php`, `app/panel/controllers/BurslulukController.php`, `app/panel/views/bursluluk/*`, `assets/panel/css/bursluluk.css`, `assets/bursluluk/bilge.png` | Halka açık yeni dönem online başvuru & seans değiştirme ekranı (`/bursluluk`), panelde bağımsız yeni başvuru ve seans yoğunluk yönetimi (`/panel/bursluluk/basvurular`, Kart 7) ve mevcut bursluluk sonuç/görüşme modülü (`/panel/bursluluk/*`) |
| Chrome PWA & Mobil UX | `manifest.json`, `offline.html`, `sw.js`, `assets/panel/js/pwa-install.js`, `assets/panel/js/panel.js`, `assets/panel/css/panel.css`, `assets/icons/*` | İndirilebilir standalone Chrome PWA (192/512 any & maskable + Apple 180 PNG ikonları), çevrimdışı sayfa, kurulum afişi, `window.btModal`, mobil-öncelikli `.bt-responsive-table` |
| Dönem İzolasyonu (term_id) | `core/TermIsolation.php`, `app/panel/controllers/TermController.php`, `SuperAdminController.php` (migrasyon kartı `term_isolation`) | `classes`, `class_schedules`, `exams`, `expenses`, `assignments`, `attendance_sessions`, `bursluluk_applications` tablolarında nullable `term_id` + index; tarih/akademik yıl ile tekrar çalıştırılabilir backfill; yeni kayıtlar `TermIsolation::stamp()` ile damgalanır; okuma `TermIsolation::classScope()` (term_id → academic_year geri dönüşü) |
| Bursluluk Dönem Filtresi (v10) | `core/BurslulukTerm.php`, `BurslulukController` (`termWhere`, `appTermWhere`, `assignUnassignedTerm`), `app/panel/views/bursluluk/_subnav.php`, migrasyon kartı `bursluluk_students_term` | Eski bursluluk sonuç/görüşme kayıtları (`students` — ayrı DB `derspros_bilgetercih`) için nullable `students.term_id` + index; backfill PHP'de ilk görüşme tarihi → kapsayan dönem (çapraz-DB SQL yok). Tüm bursluluk listeleri/sayımları/raporları sidebar'daki çalışılan döneme göre süzülür; Excel içe aktarma döneme damgalanır; `term_id` NULL kayıtlar hiçbir dönemde görünmez ve yönetici `/panel/bursluluk/donemsiz-ata` ile döneme atar. Online başvurular (`bursluluk_applications`) `term_id` (yoksa başvuru tarihi dönem aralığı) ile süzülür. Kolon yokken (migrasyon öncesi) filtre uygulanmaz |
| Bursluluk Başvuru Güvenliği & Yazdırma (v11) | `app/controllers/HomeController.php`, `app/models/BurslulukPublicModel.php` (`lookupVerified`, `phoneMatches`), `app/views/bursluluk.php`, `assets/panel/js/bursluluk-print.js`, `app/panel/views/bursluluk/*` | Halka açık başvuru: yeni başvuru otomatik `onaylandi`; Başvuru Sorgula yalnızca TC/Başvuru No + kayıtlı veli/öğrenci telefonu ile açılır (oturum bazlı 8 hatalı deneme sınırı); mevcut TC ile tekrar başvuruda kart erişimi de telefon eşleşmesi ister; seans kartları gün/saat 2 satır. Panelde üst sekme çubuğu kaldırıldı (sidebar kullanılır); tüm bursluluk yazdırmaları `bursPrint`/`bursPrintTable` ile ayrı pencerede Excel tarzı tablo olarak üretilir (sayfa bildirimleri çıktıya girmez) |
| Dönem Geçiş Sihirbazı (Devir) | `app/panel/controllers/TermRolloverController.php`, `core/TermRollover.php`, `app/panel/views/admin/term_rollover.php`, `StudentController@lookupByTc/renewEnrollment`, `FinanceHelper::carryOverDebt()` | `/panel/admin/donem/{id}/devir`: önceki dönem şubelerini kopyalama (sınıf seviyesi +1 opsiyonu), öğrencileri toplu aktarma, 12. sınıfı Mezun yapma (taşı / pasife al); öğrenci ekranında TC ile kayıt yenileme (`/panel/ogrenci/tc-ara`, `/kayit-yenile`); yeni sözleşmede önceki dönemden devreden borç uyarısı. Kaynak dönem kayıtları silinmez |
| Test, CI & Deploy | `scripts/lint.php`, `scripts/smoke_test.php`, `scripts/test_all.php`, `.github/workflows/ci.yml`, `scripts/deploy_webhook.php`, `scripts/deploy.php`, `docs/DEPLOY_WORKFLOW.md` | DB gerektirmeyen 10 bölümlü otomatik test paketi (`test_all.php`), GitHub Actions PHP 8.3 + Node 22 CI, push webhook otomatik deploy; `scripts/` ve `docs/` web'e kapalı |

## Veritabanları (Canlıda Korunur)

1. **`derspros_bilgetercihcom`** — Ana site ve panel (`config/database.php`).
2. **`derspros_bilgetercih`** — Bursluluk modülü (`core/BurslulukDatabase.php`, `students` & `interviews` tabloları). Varsayılan olarak `config/database.php`'deki `DB_HOST / DB_USER / DB_PASS` değerlerini kullanır; istenirse `config/bursluluk.local.php` ile ezilebilir.

## Kritik Kurallar

- **DB şifreleri repoya GİRMEZ:** `config/database.php` repoda boş `DB_PASS = ''` ile durur. `deploy.php` ve `deploy_webhook.php` sunucudaki mevcut `config/database.php` dosyasını **ASLA ezmez** (`DEPLOY_SECRET = ''`).
- **Deploy öncesi lint ve test zorunlu:** `php scripts/lint.php`, `php scripts/smoke_test.php` ve `php scripts/test_all.php` tüm kontrollerden geçmeli.
- **Sürüm senkronu:** Asset/kod deploy'larında `config/version.php` (`APP_VERSION`) ve `sw.js` (`CACHE_NAME`) birlikte artırılır (`v4` → `v5` ...).
- **"Canlıya al" = `main`'e merge/push:** Ayrıntılar `docs/DEPLOY_WORKFLOW.md` ve `.claude/skills/canliya-al/SKILL.md` dosyalarındadır.
- **CSRF, ACL & Prepared Statements:** Paneldeki her POST/PUT/DELETE ucunda `CSRF::verifyOrFail()`, yetki denetimi (yönetici privilege-escalation koruması dahil) ve PDO prepared statement kullanılır.
- **Dönem (sezon) tek kaynağı:** Aktif dönem YALNIZCA `TermController::activeTermId(): ?int` (oturum seçimi → `is_active=1`; dönem yoksa `null`, asla `0`) ile okunur; `terms` tablosu/`system_settings.academic_year` doğrudan okunmaz. Gerçek aktif dönem için `realActiveTermId()`, akademik yıl için `academicYear()`, tarih-bazlı tablolar için `dateRange()`. Bir öğrencinin şube kaydı kapatılırken (`left_at`) MUTLAKA aynı `term_id` ile sınırlanır (erken kayıt mevcut dönemi bozmaz).
- **term_id kolonları (Aşama 2):** Süper Admin → Migrasyon Merkezi → `term_isolation` kartı çalıştırılana kadar kodun eski davranışa (academic_year / tarih aralığı) düşmesi zorunludur; yeni dönem-bağımlı tablo eklenirse `TermIsolation::TABLES` ve `backfillStatements()` genişletilir. Backfill yalnızca `term_id IS NULL` satırlara dokunur.
- **Bursluluk CSS izolasyonu:** Bursluluk stilleri `assets/panel/css/bursluluk.css` içinde `.burs-wrap` kapsamındadır; `panel.css`'i etkilemez.

## Planlanan Sıradaki Özel İşler
- **Dönem Mantığı — kalan işler:** (Aşama 1–3 v9'da tamamlandı.) Şubesiz/yetim öğrencilere dönem kaydı (PublicRegistration, şubesiz import, Bursluluk kesin kayıt), `OrtakController` sessiz fallback'leri, öğrenci/veli portalları ile ödev/rehberlik/iletişim modüllerinin dönem filtresi, `ScheduleController`/`OgrenciController`/`BurslulukController` içindeki `academic_year` okumalarının `term_id`'ye taşınması, devir sihirbazında kontenjan denetimi.
