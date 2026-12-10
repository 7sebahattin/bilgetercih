<?php
// Dosya: /app/controllers/HomeController.php

class HomeController extends Controller {
    
    public function index() {
        $homeModel = $this->model('HomeModel');
        $data = [
            'students' => $homeModel->getStudents(),
            'testimonials' => $homeModel->getTestimonials()
        ];
        $this->view('header');
        $this->view('home', $data);
        $this->view('footer');
    }

    public function gallery() {
        $homeModel = $this->model('HomeModel');
        $data = ['gallery' => $homeModel->getGallery()];
        $this->view('header');
        $this->view('gallery', $data);
        $this->view('footer');
    }

    public function yks() {
        $homeModel = $this->model('HomeModel');
        
        $data = [
            'students' => $homeModel->getStudents() 
        ];

        $this->view('header');
        $this->view('yks', $data);
        $this->view('footer');
    }

    public function iletisim() {
        $this->view('header');
        $this->view('iletisim');
        $this->view('footer');
    }

    public function sinav() {
        $homeModel = $this->model('HomeModel');
        $data = ['exams' => $homeModel->getPublishedExams()];
        $this->view('header');
        $this->view('sinav', $data);
        $this->view('footer');
    }

    public function bursluluk() {
        $model      = $this->model('BurslulukPublicModel');
        $tableReady = $model->isTableReady();
        $settings   = $model->getSettings();
        $siniflar   = BurslulukPublicModel::SINIF_SECENEKLERI;

        if (empty($_SESSION['bursluluk_pub_csrf'])) {
            $_SESSION['bursluluk_pub_csrf'] = bin2hex(random_bytes(24));
        }

        $activeTab     = (($_GET['sekme'] ?? '') === 'sorgula') ? 'sorgula' : 'basvuru';
        $errors        = [];
        $infoMessage   = null;
        $old           = [];
        $cardApp       = null;
        $lookupResults = null;
        $lookupQuery   = '';
        $isDuplicate   = false;

        // Başvuru sonrası yönlendirme ile gelen Sınav Giriş Kartı
        if (!empty($_GET['kart']) && $tableReady) {
            $kartNo = strtoupper(trim((string) $_GET['kart']));
            $allowedNo = $_SESSION['bursluluk_last_app'] ?? '';
            if ($allowedNo !== '' && $allowedNo === $kartNo) {
                $cardApp = $model->findByAppNo($kartNo);
                if (!empty($_SESSION['bursluluk_last_dup'])) {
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
                if ($lookupQuery === '') {
                    $errors[] = 'Lütfen Başvuru Numaranızı, Veli Telefon Numaranızı veya TC Kimlik Numaranızı girin.';
                } else {
                    $lookupResults = $model->lookup($lookupQuery);
                    if (empty($lookupResults)) {
                        $errors[] = 'Girilen bilgilere ait aktif bir bursluluk başvurusu bulunamadı.';
                    }
                }
            } elseif ($action === 'apply') {
                // Honeypot spam kontrolü
                if (trim((string) ($_POST['website_url'] ?? '')) !== '') {
                    $errors[] = 'Geçersiz istek.';
                } elseif (!$settings['open']) {
                    $errors[] = 'Online bursluluk başvuruları şu an kapalıdır. Bilgi için 0553 827 51 07 numarasından ulaşabilirsiniz.';
                } else {
                    // Basit oturum bazlı hız sınırlaması (10 dakikada en fazla 6 başvuru)
                    $now = time();
                    $recent = array_filter(
                        $_SESSION['bursluluk_rate'] ?? [],
                        static fn($ts) => ($now - (int) $ts) < 600
                    );
                    if (count($recent) >= 6) {
                        $errors[] = 'Kısa süre içinde çok fazla başvuru gönderildi. Lütfen birkaç dakika sonra tekrar deneyin.';
                    }

                    $old = [
                        'ad_soyad'        => trim((string) ($_POST['ad_soyad'] ?? '')),
                        'tc_no'           => preg_replace('/\D+/', '', (string) ($_POST['tc_no'] ?? '')),
                        'sinif'           => trim((string) ($_POST['sinif'] ?? '')),
                        'okul_adi'        => trim((string) ($_POST['okul_adi'] ?? '')),
                        'ogrenci_telefon' => trim((string) ($_POST['ogrenci_telefon'] ?? '')),
                        'veli_ad_soyad'   => trim((string) ($_POST['veli_ad_soyad'] ?? '')),
                        'veli_telefon'    => trim((string) ($_POST['veli_telefon'] ?? '')),
                        'seans'           => trim((string) ($_POST['seans'] ?? '')),
                        'notlar'          => trim((string) ($_POST['notlar'] ?? '')),
                        'kvkk_onay'       => !empty($_POST['kvkk_onay']),
                    ];

                    if (mb_strlen($old['ad_soyad'], 'UTF-8') < 3) {
                        $errors[] = 'Öğrenci Adı ve Soyadı en az 3 karakter olmalıdır.';
                    }
                    if ($old['tc_no'] !== '' && !preg_match('/^[1-9]\d{10}$/', $old['tc_no'])) {
                        $errors[] = 'TC Kimlik Numarası 11 haneli olmalıdır (isteğe bağlı alan).';
                    }
                    if (!array_key_exists($old['sinif'], $siniflar)) {
                        $errors[] = 'Lütfen geçerli bir sınıf düzeyi seçin.';
                    }
                    if (mb_strlen($old['veli_ad_soyad'], 'UTF-8') < 3) {
                        $errors[] = 'Veli Adı ve Soyadı en az 3 karakter olmalıdır.';
                    }

                    $veliDigits = BurslulukPublicModel::normalizePhone($old['veli_telefon']);
                    if (!preg_match('/^05\d{9}$/', $veliDigits)) {
                        $errors[] = 'Lütfen geçerli bir veli cep telefonu girin (örn. 05XX XXX XX XX).';
                    }

                    $ogrDigits = $old['ogrenci_telefon'] !== '' ? BurslulukPublicModel::normalizePhone($old['ogrenci_telefon']) : '';
                    if ($ogrDigits !== '' && !preg_match('/^05\d{9}$/', $ogrDigits)) {
                        $errors[] = 'Öğrenci telefonu geçerli bir cep numarası olmalıdır veya boş bırakılabilir.';
                    }

                    if (!empty($settings['sessions']) && $old['seans'] === '') {
                        $errors[] = 'Lütfen katılmak istediğiniz sınav oturumunu seçin.';
                    }

                    if (!$old['kvkk_onay']) {
                        $errors[] = 'Başvuruyu tamamlamak için bilgilendirme ve iletişim onay kutusunu işaretlemeniz gerekir.';
                    }

                    if (empty($errors)) {
                        try {
                            $existing = $model->findDuplicate($old['ad_soyad'], $veliDigits, $old['tc_no'] !== '' ? $old['tc_no'] : null);
                            if ($existing) {
                                $_SESSION['bursluluk_last_app'] = $existing['application_no'];
                                $_SESSION['bursluluk_last_dup'] = true;
                                $base = defined('BASE_URL') ? BASE_URL : '';
                                header('Location: ' . $base . '/bursluluk?kart=' . urlencode((string) $existing['application_no']));
                                exit;
                            }

                            $created = $model->createApplication([
                                'ad_soyad'        => mb_substr($old['ad_soyad'], 0, 150, 'UTF-8'),
                                'tc_no'           => $old['tc_no'] !== '' ? $old['tc_no'] : null,
                                'sinif'           => $old['sinif'],
                                'okul_adi'        => mb_substr($old['okul_adi'], 0, 150, 'UTF-8'),
                                'ogrenci_telefon' => $ogrDigits !== '' ? BurslulukPublicModel::formatPhone($ogrDigits) : null,
                                'veli_ad_soyad'   => mb_substr($old['veli_ad_soyad'], 0, 150, 'UTF-8'),
                                'veli_telefon'    => BurslulukPublicModel::formatPhone($veliDigits),
                                'seans'           => mb_substr($old['seans'], 0, 100, 'UTF-8'),
                                'notlar'          => mb_substr($old['notlar'], 0, 500, 'UTF-8'),
                                'ip_address'      => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                            ]);

                            $recent[] = $now;
                            $_SESSION['bursluluk_rate']     = array_values($recent);
                            $_SESSION['bursluluk_last_app'] = $created['application_no'];
                            $_SESSION['bursluluk_last_dup'] = false;

                            $base = defined('BASE_URL') ? BASE_URL : '';
                            header('Location: ' . $base . '/bursluluk?kart=' . urlencode((string) $created['application_no']));
                            exit;
                        } catch (Throwable $e) {
                            error_log('Public bursluluk apply error: ' . $e->getMessage());
                            $errors[] = 'Başvuru kaydedilirken geçici bir hata oluştu. Lütfen tekrar deneyin veya 0553 827 51 07 numarasından bize ulaşın.';
                        }
                    }
                }
            }
        }

        $data = [
            'tableReady'    => $tableReady,
            'settings'      => $settings,
            'siniflar'      => $siniflar,
            'csrfToken'     => $_SESSION['bursluluk_pub_csrf'],
            'activeTab'     => $activeTab,
            'errors'        => $errors,
            'infoMessage'   => $infoMessage,
            'old'           => $old,
            'cardApp'       => $cardApp,
            'isDuplicate'   => $isDuplicate,
            'lookupResults' => $lookupResults,
            'lookupQuery'   => $lookupQuery,
        ];

        $this->view('header');
        $this->view('bursluluk', $data);
        $this->view('footer');
    }

} // Bütün fonksiyonlar bu kapanış parantezinin İÇİNDE yer almalıdır.