<?php
// Snipe list API for the sniper Pi (SniperPi) on the LAN.
//   GET  -> the whole list as JSON
//   POST -> JSON object with item_code; its other fields are merged into that item
// Access: only from 10.0.0.* (Cloudflare tunnel traffic comes from localhost and is refused)
// and with the token SNIPER_API_TOKEN from .env, sent as header "X-Sniper-Token" (or ?token=).
require_once __DIR__ . '/snipe_store.php';

header('Content-Type: application/json');

function reply(int $code, $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (strpos($ip, '10.0.0.') !== 0) reply(403, ['error' => 'forbidden']);

$env = parse_ini_file('/home/bagtracker/bagtracker/.env') ?: [];
$expected = (string)($env['SNIPER_API_TOKEN'] ?? '');
$given = (string)($_SERVER['HTTP_X_SNIPER_TOKEN'] ?? $_GET['token'] ?? '');
if ($expected === '' || !hash_equals($expected, $given)) reply(403, ['error' => 'forbidden']);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    reply(200, snipe_read());
}

if ($method === 'POST') {
    $update = json_decode(file_get_contents('php://input'), true);
    if (!is_array($update) || !is_string($update['item_code'] ?? null) || $update['item_code'] === '') {
        reply(400, ['error' => 'item_code missing']);
    }
    foreach ($update as $key => $value) {
        if (!is_string($key) || (!is_scalar($value) && $value !== null)) {
            reply(400, ['error' => "field $key must be a scalar"]);
        }
    }
    $found = null;
    snipe_update(function (array $list) use ($update, &$found) {
        foreach ($list as &$item) {
            if (($item['item_code'] ?? null) === $update['item_code']) {
                $item = array_merge($item, $update);
                $found = $item;
                break;
            }
        }
        unset($item);
        return $list;
    });
    if ($found === null) reply(404, ['error' => 'item not found']);
    reply(200, ['ok' => true, 'item' => $found]);
}

reply(405, ['error' => 'method not allowed']);
