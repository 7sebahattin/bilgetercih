<?php
// Dosya: /app/controllers/HomeController.php
require_once __DIR__ . '/../../core/Phone.php';

class HomeController extends Controller {
    /** Halka açık bursluluk başvurusu: 10 dakikada oturum başına / IP başına en çok başvuru (v65). */
    public const BURS_SESSION_LIMIT = 6;
    public const BURS_IP_LIMIT      = 10;

    
    private static function siteOrigin(): string {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'bilgetercih.com');
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $scheme = $isHttps ? 'https' : 'http';
        if (str_contains(strtolower($host), 'bilgetercih.com')) {
            return 'https://bilgetercih.com';
        }
        $base = defined('BASE_URL') ? BASE_URL : '';
        return $scheme . '://' . $host . $base;
    }

    public function index() {
        $homeModel = $this->model('HomeModel');
        $bursOpen  = true;
        try {
            $bursModel = $this->model('BurslulukPublicModel');
            $bSettings = $bursModel->getSettings();
            $bursOpen  = !empty($bSettings['can_apply']);
        } catch (Throwable $e) {
            $bursOpen = true;
        }
        $data = [
            'students'     => $homeModel->getStudents(),
            'testimonials' => $homeModel->getTestimonials(),
            'bursPopup'    => [
                'enabled' => $bursOpen,
                'poster'  => 'assets/bursluluk/afis-2027.png',
            ],
        ];
        $this->view('header', ['seo' => [
            'title'       => 'Bilge Tercih Eğitim Kurumu | Manavgat YKS Hazırlık',
            'description' => 'Manavgat Bilge Tercih Eğitim Kurumu: YKS (TYT-AYT) hazırlık, birebir rehberlik, etüt takibi ve ücretsiz bursluluk sınavı.',
            'canonical'   => self::siteOrigin() . '/',
        ]]);
        $this->view('home', $data);
        $this->view('footer');
    }

    public function gallery() {
        $homeModel = $this->model('HomeModel');
        $data = ['gallery' => $homeModel->getGallery()];
        $this->view('header', ['seo' => [
            'title'       => 'Galeri | Bilge Tercih Eğitim Kurumu',
            'description' => 'Bilge Tercih Eğitim Kurumu sınıfları, etkinlikleri ve eğitim ortamından fotoğraflar.',
            'canonical'   => self::siteOrigin() . '/galeri',
        ]]);
        $this->view('gallery', $data);
        $this->view('footer');
    }

    public function yks() {
        $homeModel = $this->model('HomeModel');
        
        $data = [
            'students' => $homeModel->getStudents() 
        ];

        $this->view('header', ['seo' => [
            'title'       => 'YKS Hazırlık Programı | Bilge Tercih Eğitim Kurumu',
            'description' => 'TYT ve AYT hazırlık programı, deneme analizleri, birebir etüt ve başarı hikayeleri — Bilge Tercih Manavgat.',
            'canonical'   => self::siteOrigin() . '/yks-hazirlik',
        ]]);
        $this->view('yks', $data);
        $this->view('footer');
    }

    public function iletisim() {
        $this->view('header', ['seo' => [
            'title'       => 'İletişim | Bilge Tercih Eğitim Kurumu — Manavgat / Antalya',
            'description' => 'Bilge Tercih Eğitim Kurumu adres, telefon ve konum bilgileri: Aşağı Pazarcı Mah. 1003. Sk. No:11 Manavgat / Antalya.',
            'canonical'   => self::siteOrigin() . '/iletisim',
        ]]);
        $this->view('iletisim');
        $this->view('footer');
    }

    public function kvkk() {
        $this->view('header', ['seo' => [
            'title'       => 'KVKK Aydınlatma Metni ve Gizlilik Politikası | Bilge Tercih Eğitim Kurumu',
            'description' => 'Bilge Tercih Eğitim Kurumu 6698 sayılı KVKK kişisel verilerin korunması aydınlatma metni ve gizlilik politikası.',
            'canonical'   => self::siteOrigin() . '/kvkk',
        ]]);
        $this->view('kvkk');
        $this->view('footer');
    }

    /** Halka açık formlar için okul adı öneri listesi (v44; yalnız öneri, ekleme yok). */
    private static function publicSchoolNames(): array {
        try {
            require_once __DIR__ . '/../../config/database.php';
            require_once __DIR__ . '/../../core/TrUpper.php';
            require_once __DIR__ . '/../../core/SchoolList.php';
            return SchoolList::names(Database::getInstance()->getConnection());
        } catch (Throwable $e) {
            return [];
        }
    }

    public function bursluluk() {
        require_once __DIR__ . '/../../core/QrCodeSvg.php';
        require_once __DIR__ . '/../../core/BurslulukInternal.php';
        require_once __DIR__ . '/../../core/BurslulukSms.php';

        $model      = $this->model('BurslulukPublicModel');
        $tableReady = $model->isTableReady();
        $settings   = $model->getSettings();
        $siniflar   = BurslulukPublicModel::SINIF_SECENEKLERI;
        $canApply   = !empty($settings['can_apply']);

        if (empty($_SESSION['bursluluk_pub_csrf'])) {
            $_SESSION['bursluluk_pub_csrf'] = bin2hex(random_bytes(24));
        }
        if (!isset($_SESSION['bursluluk_verified_apps']) || !is_array($_SESSION['bursluluk_verified_apps'])) {
            $_SESSION['bursluluk_verified_apps'] = [];
        }

        $activeTab     = (($_GET['sekme'] ?? '') === 'sorgula') ? 'sorgula' : 'basvuru';
        $errors        = [];
        $successMsg    = null;
        $old           = [];
        $cardApp       = null;
        $lookupResults = null;
        $lookupQuery   = '';
        $isDuplicate   = false;
        $infoMsg       = null;
        $fromQrScan    = false;

        if (!empty($_SESSION['bursluluk_flash_success'])) {
            $successMsg = (string) $_SESSION['bursluluk_flash_success'];
            unset($_SESSION['bursluluk_flash_success']);
        }
        if (!empty($_SESSION['bursluluk_flash_info'])) {
            $infoMsg = (string) $_SESSION['bursluluk_flash_info'];
            unset($_SESSION['bursluluk_flash_info']);
        }

        // Karekod (?kod=BTB-26-XXXXXX) taraması ile doğrudan Sınav Giriş Belgesi açma (salt-okunur; telefon doğrulaması sayılmaz)
        $isCardPhoneVerified = false;
        if (!empty($_GET['kod']) && $tableReady) {
            $qrKod   = strtoupper(trim((string) $_GET['kod']));
            $nowQr   = time();
            $qrFails = array_values(array_filter(
                $_SESSION['bursluluk_qr_fail'] ?? [],
                static fn($ts) => ($nowQr - (int) $ts) < 600
            ));
            $_SESSION['bursluluk_qr_fail'] = $qrFails;

            if (count($qrFails) >= 20) {
                $activeTab = 'sorgula';
                $errors[]  = 'Çok fazla hatalı karekod denemesi yapıldı. Lütfen 10 dakika sonra tekrar deneyin.';
            } elseif (!preg_match('/^BTB-[A-Z0-9\-]{6,20}$/', $qrKod)) {
                $_SESSION['bursluluk_qr_fail'][] = $nowQr;
                $activeTab = 'sorgula';
                $errors[]  = 'Geçersiz karekod / başvuru kodu.';
            } else {
                $foundQr = $model->findByAppNo($qrKod);
                if ($foundQr && ($foundQr['status'] ?? '') !== 'iptal') {
                    $cardApp             = $foundQr;
                    $fromQrScan          = true;
                    $isCardPhoneVerified = in_array($qrKod, $_SESSION['bursluluk_verified_apps'], true);
                } else {
                    $_SESSION['bursluluk_qr_fail'][] = $nowQr;
                    $activeTab = 'sorgula';
                    $errors[]  = 'Karekod ile sorgulanan belge numarasına ait aktif bir başvuru bulunamadı.';
                }
            }
        }

        // Başvuru veya seans değişikliği sonrası yönlendirme ile gelen Sınav Giriş Kartı
        if (!$cardApp && !empty($_GET['kart']) && $tableReady) {
            $kartNo = strtoupper(trim((string) $_GET['kart']));
            if (in_array($kartNo, $_SESSION['bursluluk_verified_apps'], true)) {
                $cardApp             = $model->findByAppNo($kartNo);
                $isCardPhoneVerified = (bool) $cardApp;
                if (!empty($_SESSION['bursluluk_last_dup']) && ($_SESSION['bursluluk_last_app'] ?? '') === $kartNo) {
                    $isDuplicate = true;
                }
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tableReady) {
            $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
            $action     = (string) ($_POST['form_action'] ?? 'apply');

            if (!hash_equals((string) $_SESSION['bursluluk_pub_csrf'], $postedCsrf)) {
                $errors[] = 'Güvenlik doğrulaması başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyin.';
            } elseif ($action === 'lookup') {
                $activeTab   = 'sorgula';
                $lookupQuery = trim((string) ($_POST['lookup_query'] ?? ''));
                $lookupPhone = trim((string) ($_POST['lookup_phone'] ?? ''));
                $nowTs       = time();
                $failedTs    = array_filter(
                    $_SESSION['bursluluk_lookup_fail'] ?? [],
                    static fn($ts) => ($nowTs - (int) $ts) < 600
                );
                $_SESSION['bursluluk_lookup_fail'] = array_values($failedTs);

                if ($lookupQuery === '' || $lookupPhone === '') {
                    $errors[] = 'Lütfen TC Kimlik Numaranızı (veya Başvuru Numaranızı) ve başvuruda kayıtlı Veli/Öğrenci Cep Telefonunuzu girin.';
                } elseif (count($failedTs) >= 8) {
                    $errors[] = 'Çok fazla hatalı doğrulama denemesi yapıldı. Lütfen 10 dakika sonra tekrar deneyin veya 0553 827 51 07 numarasından bize ulaşın.';
                } else {
                    $lookupResults = $model->lookupVerified($lookupQuery, $lookupPhone);
                    if (empty($lookupResults)) {
                        $_SESSION['bursluluk_lookup_fail'][] = $nowTs;
                        if ($this->findInternalApplicant($model, $lookupQuery) !== null) {
                            // Telefon eşleşmese de kurum öğrencisine "kaydınız zaten var" bilgisi verilir (kart açılmaz)
                            $infoMsg = BurslulukInternal::EXISTS_NOTICE;
                        } else {
                            $errors[] = 'Bilgiler eşleşmedi. TC Kimlik No / Başvuru No ile başvuruda kayıtlı veli veya öğrenci telefonunu doğru girdiğinizden emin olun.';
                        }
                    } else {
                        foreach ($lookupResults as $r) {
                            $ano = strtoupper((string) ($r['application_no'] ?? ''));
                            if ($ano !== '' && !in_array($ano, $_SESSION['bursluluk_verified_apps'], true)) {
                                $_SESSION['bursluluk_verified_apps'][] = $ano;
                            }
                        }
                    }
                }
            } elseif ($action === 'change_session') {
                $activeTab  = 'sorgula';
                $targetNo   = strtoupper(trim((string) ($_POST['application_no'] ?? '')));
                $newSeans   = trim((string) ($_POST['seans'] ?? ''));
                $sessions   = is_array($settings['sessions'] ?? null) ? $settings['sessions'] : [];

                if (!$canApply) {
                    $errors[] = 'Başvuru süresi dolduğu veya başvurular kapalı olduğu için sınav günü/seans değişikliği yapılamamaktadır. Kurumumuzla iletişime geçebilirsiniz.';
                } elseif ($targetNo === '' || !in_array($targetNo, $_SESSION['bursluluk_verified_apps'], true)) {
                    $errors[] = 'Bu başvuru üzerinde değişiklik yapabilmek için lütfen önce Başvuru Sorgula ekranından kaydınızı doğrulayın.';
                } elseif ($newSeans === '' || !in_array($newSeans, $sessions, true)) {
                    $errors[] = 'Lütfen listeden geçerli bir sınav günü ve seansı seçin.';
                } else {
                    $existing        = $model->findByAppNo($targetNo);
                    $curSeans        = trim((string) ($existing['seans'] ?? ''));
                    $newSeansLimited = mb_substr($newSeans, 0, 120, 'UTF-8');
                    if (!$existing || ($existing['status'] ?? '') === 'iptal') {
                        $errors[] = 'Aktif başvuru kaydı bulunamadı.';
                    } elseif (!empty($existing['is_internal'])) {
                        $errors[] = BurslulukInternal::FIXED_NOTICE;
                    } elseif (($existing['status'] ?? '') === 'sinava_girdi') {
                        $errors[] = 'Sınava girilmiş başvurunun seansı değiştirilemez.';
                    } elseif ($curSeans === $newSeans || $curSeans === $newSeansLimited) {
                        $_SESSION['bursluluk_last_app']   = $targetNo;
                        $_SESSION['bursluluk_last_dup']   = false;
                        $_SESSION['bursluluk_flash_info'] = 'Seçtiğiniz seans zaten mevcut seansınızla aynı; salon/sıra bilginiz korundu.';
                        $base = defined('BASE_URL') ? BASE_URL : '';
                        header('Location: ' . $base . '/bursluluk?kart=' . urlencode($targetNo));
                        exit;
                    } elseif (!$model->updateSession((int) $existing['id'], $newSeansLimited)) {
                        $errors[] = 'Seans değişikliği kaydedilemedi. Lütfen başvurunuzun durumunu kontrol edip tekrar deneyin.';
                    } else {
                        $base = defined('BASE_URL') ? BASE_URL : '';
                        BurslulukSms::sendForSessionChange(
                            Database::getInstance()->getConnection(),
                            array_merge($existing, ['seans' => $newSeansLimited]),
                            null,
                            null,
                            $base
                        );
                        $_SESSION['bursluluk_last_app']      = $targetNo;
                        $_SESSION['bursluluk_last_dup']      = false;
                        $_SESSION['bursluluk_flash_success'] = 'Sınav gün ve seansınız "' . $newSeansLimited . '" olarak güncellendi. Yeni giriş belgeniz aşağıda hazırdır.';
                        header('Location: ' . $base . '/bursluluk?kart=' . urlencode($targetNo));
                        exit;
                    }
                }
            } elseif ($action === 'apply') {
                if (trim((string) ($_POST['website_url'] ?? '')) !== '') {
                    $errors[] = 'Geçersiz istek.';
                } elseif (!$canApply) {
                    $errors[] = !empty($settings['is_deadline_passed'])
                        ? 'Online bursluluk başvuru süresi dolmuştur. Mevcut kaydınızı görmek için "Başvuru Sorgula" sekmesini kullanabilir veya 0553 827 51 07 numarasından bize ulaşabilirsiniz.'
                        : 'Online bursluluk başvuruları şu an kapalıdır. Mevcut kaydınızı görmek için "Başvuru Sorgula" sekmesini kullanabilir veya 0553 827 51 07 numarasından ulaşabilirsiniz.';
                } elseif (($internalApp = $this->findInternalApplicant($model, (string) ($_POST['tc_no'] ?? ''))) !== null) {
                    // Kurum öğrencisi (Bilge Tercih'e kayıtlı): online formdan seans SEÇEMEZ; seansı kurum atar.
                    // Otomatik "Başvuru Sorgula" ekranına alınır; seans atanmışsa giriş kartı, yoksa bilgilendirme gösterilir.
                    $activeTab   = 'sorgula';
                    $lookupQuery = (string) $internalApp['tc_no'];
                    $nowTs       = time();
                    $failedTs    = array_values(array_filter(
                        $_SESSION['bursluluk_lookup_fail'] ?? [],
                        static fn($ts) => ($nowTs - (int) $ts) < 600
                    ));
                    $_SESSION['bursluluk_lookup_fail'] = $failedTs;
                    $phoneOk = BurslulukPublicModel::phoneMatches($internalApp, (string) ($_POST['veli_telefon'] ?? ''))
                        || BurslulukPublicModel::phoneMatches($internalApp, (string) ($_POST['ogrenci_telefon'] ?? ''));

                    if (count($failedTs) >= 8) {
                        $errors[] = 'Çok fazla hatalı doğrulama denemesi yapıldı. Lütfen 10 dakika sonra tekrar deneyin veya 0553 827 51 07 numarasından bize ulaşın.';
                    } elseif (!$phoneOk) {
                        // Telefon eşleşmese de kurum öğrencisine "kaydınız zaten var" bilgisi verilir (kart açılmaz)
                        $_SESSION['bursluluk_lookup_fail'][] = $nowTs;
                        $infoMsg = BurslulukInternal::EXISTS_NOTICE;
                    } else {
                        $appNo = strtoupper((string) $internalApp['application_no']);
                        if (!in_array($appNo, $_SESSION['bursluluk_verified_apps'], true)) {
                            $_SESSION['bursluluk_verified_apps'][] = $appNo;
                        }
                        if (trim((string) ($internalApp['seans'] ?? '')) !== '') {
                            $_SESSION['bursluluk_last_app'] = $appNo;
                            $_SESSION['bursluluk_last_dup'] = true;
                            $base = defined('BASE_URL') ? BASE_URL : '';
                            header('Location: ' . $base . '/bursluluk?kart=' . urlencode($appNo));
                            exit;
                        }
                        $lookupResults = [$internalApp]; // seans henüz atanmamış → bilgilendirme kartı
                    }
                } else {
                    $now = time();
                    $recent = array_filter(
                        $_SESSION['bursluluk_rate'] ?? [],
                        static fn($ts) => ($now - (int) $ts) < 600
                    );
                    // Oturum sayacı + IP sayacı (v65: çerez silinerek aşılamaz; okul/aile ağı için IP sınırı daha geniş)
                    if (count($recent) >= self::BURS_SESSION_LIMIT
                        || $model->recentCountByIp((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 10) >= self::BURS_IP_LIMIT) {
                        $errors[] = 'Kısa süre içinde çok fazla başvuru gönderildi. Lütfen birkaç dakika sonra tekrar deneyin.';
                    }

                    $old = [
                        'ad_soyad'        => TrUpper::text($_POST['ad_soyad'] ?? ''),
                        'tc_no'           => preg_replace('/\D+/', '', (string) ($_POST['tc_no'] ?? '')),
                        'sinif'           => trim((string) ($_POST['sinif'] ?? '')),
                        'okul_adi'        => TrUpper::text($_POST['okul_adi'] ?? ''),
                        'ogrenci_telefon' => trim((string) ($_POST['ogrenci_telefon'] ?? '')),
                        'veli_ad_soyad'   => TrUpper::text($_POST['veli_ad_soyad'] ?? ''),
                        'veli_telefon'    => trim((string) ($_POST['veli_telefon'] ?? '')),
                        'seans'           => trim((string) ($_POST['seans'] ?? '')),
                        'notlar'          => TrUpper::text($_POST['notlar'] ?? '', true),
                        'kvkk_onay'       => !empty($_POST['kvkk_onay']),
                    ];

                    if (mb_strlen($old['ad_soyad'], 'UTF-8') < 3) {
                        $errors[] = 'Öğrenci Adı ve Soyadı zorunludur (en az 3 karakter).';
                    }
                    if (!array_key_exists($old['sinif'], $siniflar)) {
                        $errors[] = 'Sınıf düzeyi seçimi zorunludur.';
                    }
                    if (mb_strlen($old['okul_adi'], 'UTF-8') < 2) {
                        $errors[] = 'Okuduğu Okul bilgisi zorunludur.';
                    }
                    if (!BurslulukPublicModel::isValidTcNo($old['tc_no'])) {
                        $errors[] = 'Geçerli bir 11 haneli TC Kimlik Numarası girilmesi zorunludur.';
                    }

                    $ogrDigits = Phone::normalize($old['ogrenci_telefon']);
                    if ($ogrDigits === null) {
                        $errors[] = 'Öğrenci Cep Telefonu zorunludur; başında 0 olmadan 10 rakam yazın (örn. 5XX XXX XX XX).';
                    }

                    if (mb_strlen($old['veli_ad_soyad'], 'UTF-8') < 3) {
                        $errors[] = 'Veli Adı ve Soyadı zorunludur (en az 3 karakter).';
                    }

                    $veliDigits = Phone::normalize($old['veli_telefon']);
                    if ($veliDigits === null) {
                        $errors[] = 'Veli Cep Telefonu zorunludur; başında 0 olmadan 10 rakam yazın (örn. 5XX XXX XX XX).';
                    }

                    $sessions = is_array($settings['sessions'] ?? null) ? $settings['sessions'] : [];
                    if (empty($sessions)) {
                        $errors[] = 'Aktif sınav seansı tanımlı olmadığı için şu an online başvuru alınamamaktadır.';
                    } elseif ($old['seans'] === '' || !in_array($old['seans'], $sessions, true)) {
                        $errors[] = 'Lütfen katılmak istediğiniz sınav günü ve seansını seçin.';
                    }

                    if (!$old['kvkk_onay']) {
                        $errors[] = 'Başvuruyu tamamlamak için bilgilendirme ve iletişim onay kutusunu işaretlemeniz gerekir.';
                    }

                    if (empty($errors)) {
                        $lockAcquired = false;
                        try {
                            $lockAcquired = $model->acquireTcLock($old['tc_no']);
                            if (!$lockAcquired) {
                                $errors[] = 'Başvuru işlemi şu an yoğun. Lütfen birkaç saniye sonra tekrar deneyin.';
                                throw new \DomainException('tc_lock_busy');
                            }

                            // Aynı TC Kimlik No ile aktif başvuru varsa mükerrer kayıt açmadan mevcut kartı ve seans değiştirme ekranını aç
                            $existing = $model->findActiveByTcNo($old['tc_no']);
                            if ($existing) {
                                $nowTs    = time();
                                $failedTs = array_values(array_filter(
                                    $_SESSION['bursluluk_lookup_fail'] ?? [],
                                    static fn($ts) => ($nowTs - (int) $ts) < 600
                                ));
                                $_SESSION['bursluluk_lookup_fail'] = $failedTs;

                                if (count($failedTs) >= 8) {
                                    $activeTab = 'sorgula';
                                    $errors[]  = 'Çok fazla hatalı doğrulama denemesi yapıldı. Lütfen 10 dakika sonra tekrar deneyin veya 0553 827 51 07 numarasından bize ulaşın.';
                                    throw new \DomainException('dup_rate_limited');
                                }

                                // Mevcut başvuruya erişim (kart/seans değiştirme) yalnızca kayıtlı telefonlardan biri girildiyse açılır
                                if (!BurslulukPublicModel::phoneMatches($existing, $old['veli_telefon'])
                                    && !BurslulukPublicModel::phoneMatches($existing, $old['ogrenci_telefon'])) {
                                    $_SESSION['bursluluk_lookup_fail'][] = $nowTs;
                                    $activeTab = 'sorgula';
                                    $errors[]  = 'Bu TC Kimlik Numarası ile zaten bir başvuru kayıtlı. Güvenliğiniz için başvurunuzu "Başvuru Sorgula / Seans Değiştir" sekmesinden, başvuruda kayıtlı veli veya öğrenci telefonuyla doğrulayarak görüntüleyebilirsiniz.';
                                    throw new \DomainException('dup_unverified');
                                }
                                $appNo = strtoupper((string) $existing['application_no']);
                                if (!in_array($appNo, $_SESSION['bursluluk_verified_apps'], true)) {
                                    $_SESSION['bursluluk_verified_apps'][] = $appNo;
                                }
                                $_SESSION['bursluluk_last_app'] = $appNo;
                                $_SESSION['bursluluk_last_dup'] = true;
                                $model->releaseTcLock($old['tc_no']);
                                $lockAcquired = false;
                                $base = defined('BASE_URL') ? BASE_URL : '';
                                header('Location: ' . $base . '/bursluluk?kart=' . urlencode($appNo));
                                exit;
                            }

                            $created = $model->createApplication([
                                'ad_soyad'        => mb_substr($old['ad_soyad'], 0, 150, 'UTF-8'),
                                'tc_no'           => $old['tc_no'],
                                'sinif'           => $old['sinif'],
                                'okul_adi'        => mb_substr($old['okul_adi'], 0, 150, 'UTF-8'),
                                'ogrenci_telefon' => BurslulukPublicModel::formatPhone($ogrDigits),
                                'veli_ad_soyad'   => mb_substr($old['veli_ad_soyad'], 0, 150, 'UTF-8'),
                                'veli_telefon'    => BurslulukPublicModel::formatPhone($veliDigits),
                                'seans'           => mb_substr($old['seans'], 0, 120, 'UTF-8'),
                                'notlar'          => mb_substr($old['notlar'], 0, 500, 'UTF-8'),
                                'ip_address'      => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                            ]);

                            $appNo = strtoupper((string) $created['application_no']);
                            $recent[] = $now;
                            $_SESSION['bursluluk_rate'] = array_values($recent);
                            if (!in_array($appNo, $_SESSION['bursluluk_verified_apps'], true)) {
                                $_SESSION['bursluluk_verified_apps'][] = $appNo;
                            }
                            $_SESSION['bursluluk_last_app'] = $appNo;
                            $_SESSION['bursluluk_last_dup'] = false;

                            $model->releaseTcLock($old['tc_no']);
                            $lockAcquired = false;
                            $base = defined('BASE_URL') ? BASE_URL : '';
                            BurslulukSms::sendForApplication(
                                Database::getInstance()->getConnection(),
                                $created,
                                null,
                                null,
                                $base
                            );
                            header('Location: ' . $base . '/bursluluk?kart=' . urlencode($appNo));
                            exit;
                        } catch (\DomainException $e) {
                            // Kilit yoğunluğu / hız sınırı / telefon doğrulaması geçmedi; kullanıcıya hata zaten eklendi
                        } catch (Throwable $e) {
                            error_log('Public bursluluk apply error: ' . $e->getMessage());
                            $errors[] = 'Başvuru kaydedilirken geçici bir hata oluştu. Lütfen tekrar deneyin veya 0553 827 51 07 numarasından bize ulaşın.';
                        } finally {
                            if ($lockAcquired) {
                                $model->releaseTcLock($old['tc_no']);
                            }
                        }
                    }
                }
            }
        }

        $data = [
            'tableReady'          => $tableReady,
            'settings'            => $settings,
            'siniflar'            => $siniflar,
            'csrfToken'           => $_SESSION['bursluluk_pub_csrf'],
            'activeTab'           => $activeTab,
            'errors'              => $errors,
            'successMsg'          => $successMsg,
            'infoMsg'             => $infoMsg,
            'old'                 => $old,
            'cardApp'             => $cardApp,
            'isDuplicate'         => $isDuplicate,
            'fromQrScan'          => $fromQrScan,
            'isCardPhoneVerified' => $isCardPhoneVerified,
            'verifiedApps'        => $_SESSION['bursluluk_verified_apps'],
            'lookupResults'       => $lookupResults,
            'lookupQuery'         => $lookupQuery,
            'okulListesi'         => self::publicSchoolNames(),
        ];

        $isPrivateCard = !empty($cardApp) || !empty($_GET['kart']) || !empty($_GET['kod']);
        $examSeoTitle  = trim((string) ($settings['title'] ?? ''));
        $this->view('header', ['seo' => [
            'title'       => ($examSeoTitle !== '' ? $examSeoTitle : 'Ücretsiz Bursluluk Sınavı Başvurusu') . ' | Bilge Tercih Eğitim Kurumu',
            'description' => 'Bilge Tercih Eğitim Kurumu online ücretsiz bursluluk sınavı başvurusu, seans seçimi ve sınav giriş belgesi sorgulama ekranı.',
            'canonical'   => self::siteOrigin() . '/bursluluk',
            'robots'      => $isPrivateCard ? 'noindex, nofollow' : 'index, follow',
        ]]);
        $this->view('bursluluk', $data);
        $this->view('footer');
    }


    /** Girilen TC veya BTB-... başvuru numarası, kurum öğrencisi olarak kayıtlı aktif bir başvuruya aitse o satırı döndürür; değilse null. */
    private function findInternalApplicant($model, string $rawInput): ?array
    {
        $q = trim($rawInput);
        if ($q === '') {
            return null;
        }
        $row = null;
        if (stripos($q, 'BTB-') === 0) {
            $cand = $model->findByAppNo($q);
            if ($cand && ($cand['status'] ?? '') !== 'iptal') {
                $row = $cand;
            }
        } else {
            $tc = (string) preg_replace('/\D+/', '', $q);
            if (BurslulukPublicModel::isValidTcNo($tc)) {
                $row = $model->findActiveByTcNo($tc);
            }
        }
        return ($row && !empty($row['is_internal'])) ? $row : null;
    }
} // Bütün fonksiyonlar bu kapanış parantezinin İÇİNDE yer almalıdır.