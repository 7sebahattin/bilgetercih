<?php
/**
 * PushController — Web Push Notification Abonelikleri
 *
 * Routes:
 *   POST /panel/push/abone  → subscribe()
 *   POST /panel/push/iptal  → unsubscribe()
 */
class PushController extends PanelController
{
    public function subscribe(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (empty($data['endpoint']) || empty($data['keys']['p256dh']) || empty($data['keys']['auth'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Eksik veri']);
            exit;
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("
            INSERT INTO push_subscriptions (user_id, endpoint, p256dh_key, auth_key, user_agent)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                p256dh_key=VALUES(p256dh_key),
                auth_key=VALUES(auth_key),
                last_used_at=NOW()
        ")->execute([
            Auth::id(),
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);

        echo json_encode(['ok' => true]);
        exit;
    }

    public function unsubscribe(array $params = []): void
    {
        Auth::requireRole(['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik',
                           'ogretmen', 'ogrenci', 'veli']);
        CSRF::verifyOrFail();
        header('Content-Type: application/json');

        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (empty($data['endpoint'])) {
            http_response_code(400);
            echo json_encode(['ok' => false]);
            exit;
        }

        $db = Database::getInstance()->getConnection();
        $db->prepare("
            DELETE FROM push_subscriptions WHERE user_id=? AND endpoint=?
        ")->execute([Auth::id(), $data['endpoint']]);

        echo json_encode(['ok' => true]);
        exit;
    }
}
