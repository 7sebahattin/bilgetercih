<?php
/**
 * MuhasebeController — Önbüro «Anasayfa» (v95; rol kodu `muhasebe`).
 *
 * GET /panel/muhasebe          → sayfa
 * GET /panel/muhasebe?ajax=1   → yalnız kutular (60 sn'de bir canlı yenileme)
 *
 * Tutar gösterilmez. Sayfa ayrı yetki istemez: her kutu kendi yetkisini arar (FrontDesk::BOXES).
 */
class MuhasebeController extends PanelController
{
    public function index(array $params = []): void
    {
        Auth::requireRole(['admin', 'muhasebe']);
        $ajax = (string) $this->query('ajax', '') === '1';
        if ($ajax && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close(); // arka plan yenilemesi aynı anda açılan sayfayı bekletmesin
        }
        $data = [
            'page_title' => 'Anasayfa',
            'boxes'      => FrontDesk::boxes(Database::getInstance()->getConnection()),
            'updatedAt'  => date('H:i'),
        ];
        $this->view($ajax ? 'muhasebe/_boxes' : 'muhasebe/dashboard', $data, $ajax ? false : 'main');
    }
}
