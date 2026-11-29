<?php
/* This file is part of Jeedom.
 *
 * Webhook endpoint receiving detection notifications from an external bridge
 * (Blink does not push directly to plugins; a relay must POST here).
 *
 * Security: shared token, regenerable from the plugin configuration.
 *
 * Expected request:
 *   POST /plugins/blink_camera/core/php/notification.php?token=<shared-token>
 *   Content-Type: application/json
 *   { "network_id": "...", "camera_id": "...", "source": "pir|button_press", "timestamp": "YYYY-MM-DD_HHMMSS" }
 *
 * Token can also be passed via the X-Blink-Token header instead of the URL.
 */
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../class/blink_camera.class.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$expected = blink_camera::getWebhookToken();
$provided = '';
if (isset($_SERVER['HTTP_X_BLINK_TOKEN'])) {
    $provided = (string)$_SERVER['HTTP_X_BLINK_TOKEN'];
}
if ($provided === '' && isset($_GET['token']) && is_string($_GET['token'])) {
    // Le jeton dans l'URL reste accepté (compatibilité) mais il apparaît dans les journaux des serveurs web
    // et des proxies : préférer l'en-tête X-Blink-Token.
    $provided = $_GET['token'];
}
if ($provided === '' || !hash_equals($expected, $provided)) {
    // Limitation des essais invalides (par adresse source) : au-delà de 10 échecs en 5 minutes, on répond 429
    // sans écrire dans le journal. Un appel avec le bon jeton n'est jamais bloqué.
    $failKey  = 'blink_camera::webhook_fail::' . md5(isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '');
    $failures = (int) cache::byKey($failKey)->getValue(0);
    cache::set($failKey, $failures + 1, 300);
    if ($failures >= 10) {
        http_response_code(429);
        header('Retry-After: 300');
        echo json_encode(['ok' => false, 'error' => 'too_many_requests']);
        exit;
    }
    blink_camera::logwarn('notification.php: invalid or missing token');
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

// Taille maximale du corps : 16 Kio.
$maxBody = 16384;
if (isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > $maxBody) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'error' => 'payload_too_large']);
    exit;
}
$raw = file_get_contents('php://input', false, null, 0, $maxBody + 1);
if ($raw === false || strlen($raw) > $maxBody) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'error' => 'payload_too_large']);
    exit;
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_json']);
    exit;
}

try {
    $matched = blink_camera::handleDetectionNotification($payload);
    if (!$matched) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'no_matching_camera']);
        exit;
    }
    echo json_encode(['ok' => true]);
} catch (Exception $e) {
    blink_camera::logerror('notification.php exception: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'internal_error']);
}
