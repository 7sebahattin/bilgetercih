<?php
/**
 * GuestMiddleware — Ziyaretçi Kontrolü
 *
 * Giriş yapmış kullanıcıyı login sayfasından uzak tutar.
 * Zaten giriş yapmışsa kullanıcının dashboard'una yönlendirir.
 *
 * Kullanım: ['guest'] middleware — login/register sayfalarında
 */
class GuestMiddleware
{
    public static function handle(): void
    {
        if (Auth::check()) {
            $user      = Auth::user();
            $dashboard = $user['dashboard'] ?? '/panel';
            $base = defined('APP_BASE') ? APP_BASE : '';
            header('Location: ' . $base . $dashboard);
            exit;
        }
    }
}
