<?php
/**
 * DashboardController — Rol Bazlı Yönlendirme Merkezi
 *
 * GET /panel  →  kullanıcının rolüne göre kendi dashboard'una yönlendirir.
 *
 * Roles tablosundaki dashboard_path değerleri:
 *   admin     → /panel/admin
 *   yonetici  → /panel/yonetici
 *   muhasebe  → /panel/muhasebe
 *   ortak     → /panel/ortak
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

        // dashboard_path roles tablosundan geliyor (Auth::attempt sırasında session'a yazılır)
        $destination = $user['dashboard'] ?? '/panel/giris';
        $this->redirect($destination);
    }
}
