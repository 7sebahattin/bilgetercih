<?php
/**
 * SchoolController — «Okul Adı» kutularının öneri listesi ve elle okul ekleme (v44)
 *
 * GET  /panel/okullar/liste → list()   JSON: okul adları (+ ilçe), ekleme izni
 * POST /panel/okullar/ekle  → store()  JSON: yazılan okul adını listeye ekler
 *
 * Kaynak tablo `schools` (core/SchoolList.php) «Okul Listesi» migrasyon kartıyla kurulur;
 * kurulmadan önce liste boş döner ve kutular serbest yazılmaya devam eder.
 * Ekleme: öğrenci ekleme/düzenleme ya da bursluluk güncelleme yetkisi gerekir.
 */
class SchoolController extends PanelController
{
    public const ROLES = ['admin', 'yonetici', 'muhasebe'];

    public function list(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        $db    = Database::getInstance()->getConnection();
        $ready = SchoolList::ready($db);
        $this->json([
            'success' => true,
            'ready'   => $ready,
            'can_add' => $ready && self::canAdd(),
            'schools' => SchoolList::names($db),
        ]);
    }

    public function store(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        CSRF::verifyOrFail();
        if (!self::canAdd()) {
            $this->jsonError('Okul eklemek için yetkiniz bulunmuyor.', 403);
        }

        $db   = Database::getInstance()->getConnection();
        $il   = (string) ($_POST['il'] ?? '');
        $ilce = (string) ($_POST['ilce'] ?? '');
        // İl/ilçe yalnız sabit listeden kabul edilir; değilse varsayılan (Antalya / Manavgat)
        if (!IlIlce::isDistrict($il, $ilce)) {
            $il = $ilce = '';
        }

        try {
            $res = SchoolList::add($db, (string) ($_POST['okul'] ?? ''), $il, $ilce, Auth::id());
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), 422);
        } catch (\RuntimeException $e) {
            $this->jsonError($e->getMessage(), 409);
        } catch (\Throwable $e) {
            error_log('[SchoolController] ' . get_class($e) . ': ' . $e->getMessage());
            $this->jsonError('Okul eklenemedi.', 500);
        }

        if ($res['created']) {
            AuditService::log('SCHOOL_ADD', 'schools', 'school', $res['id'], null, [
                'name' => $res['name'],
                'il'   => $il !== '' ? IlIlce::upper($il) : SchoolList::SEED_IL,
                'ilce' => $ilce !== '' ? IlIlce::upper($ilce) : SchoolList::SEED_ILCE,
            ]);
        }

        $this->json([
            'success' => true,
            'created' => $res['created'],
            'name'    => $res['name'],
            'message' => $res['created'] ? 'Okul listeye eklendi.' : 'Bu okul listede zaten var.',
        ]);
    }

    private static function canAdd(): bool
    {
        return Auth::can('students_create') || Auth::can('students_update') || Auth::can('bursluluk_update');
    }
}
