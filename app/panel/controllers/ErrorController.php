<?php
/**
 * ErrorController — Hata Sayfaları
 */
class ErrorController extends PanelController
{
    public function forbidden(array $params = []): void
    {
        http_response_code(403);
        $this->view('errors/403', ['mobile' => ($_GET['neden'] ?? '') === 'mobil'], false);
    }
}
