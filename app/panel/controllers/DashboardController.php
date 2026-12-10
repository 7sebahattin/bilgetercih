<?php
/**
 * DashboardController — Rol Bazlı Yönlendirme Merkezi
 *
 * GET /panel  →  kullanıcının rolüne göre kendi dashboard'una yönlendirir.
 *
 * Roles tablosundaki dashboard_path değerleri:
 *   admin     → /panel/super-admin
 *   yonetici  → /panel/yonetici
 *   muhasebe  → /panel/muhasebe
 *   kurucu    → /panel/kurucu
 *   rehberlik → /panel/rehberlik
 *   ogretmen  → /panel/ogretmen
 *   ogrenci   → /panel/ogrenci-panel
 *   veli      → /panel/veli
 */
class DashboardController extends PanelController
{
    public function index(array $params = []): void
    {
        $user = Auth::user();

        if (!$user) {
            $this->redirect('/panel/giris');
        }

        if (!class_exists('Portal', false) && file_exists(APP_ROOT . '/core/Portal.php')) {
            require_once APP_ROOT . '/core/Portal.php';
        }

        // dashboard_path roles tablosundan geliyor; eksik veya /panel döngüsündeyse Portal fallback kullan
        $role        = (string) ($user['role_name'] ?? '');
        $destination = trim((string) ($user['dashboard'] ?? ''));
        if ($destination === '' || $destination === '/panel' || $destination === '/panel/') {
            $destination = Portal::defaultDashboard($role, Auth::portal());
        }

        $this->redirect($destination);
    }
}
