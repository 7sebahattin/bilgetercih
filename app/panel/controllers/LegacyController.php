<?php
/**
 * LegacyController — Taşınan panel adreslerinin eski yer imleri/PWA bağlantıları için 301 yönlendirmeleri.
 *
 *   /panel/admin, /panel/admin/kullanicilar … /panel/admin/ayarlar → /panel/super-admin/…
 */
class LegacyController extends PanelController
{
    /** Eski önek → yeni yol (ilk eşleşen kazanır; sıra önemlidir). */
    private const MAP = [
        'admin/pasif-kullanicilar' => 'super-admin/kullanicilar?durum=passive',
        'admin/kullanicilar'       => 'super-admin/kullanicilar',
        'admin/kullanici'          => 'super-admin/kullanici',
        'admin/roller'             => 'super-admin/roller',
        'admin/rol'                => 'super-admin/rol',
        'admin/loglar'             => 'super-admin/loglar',
        'admin/ayarlar'            => 'super-admin/ayarlar',
        'admin/geribildirimler'    => 'super-admin/geribildirimler',
        'admin/geribildirim'       => 'super-admin/geribildirim',
    ];

    public function adminRedirect(array $params = []): void
    {
        $url = trim((string) ($_GET['url'] ?? ''), '/');
        $to  = '/panel/super-admin';

        foreach (self::MAP as $old => $new) {
            if ($url === $old || str_starts_with($url, $old . '/')) {
                $to = '/panel/' . $new . substr($url, strlen($old));
                break;
            }
        }

        $query = $_GET;
        unset($query['url']);
        if ($query) {
            $to .= (str_contains($to, '?') ? '&' : '?') . http_build_query($query);
        }
        $this->redirect($to, 301);
    }
}
