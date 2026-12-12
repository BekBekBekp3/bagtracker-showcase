<?php
// Marketplace order sync: the Chrome extension (extension/) reads https://marketplace.example/en/profile/
// while the owner is logged in there, and posts the items here. Won and bought items become bags
// with status 'købt' (announced on Discord); existing bags only get their Marketplace fields updated.
// Brand, model, prices, sale data and notes typed in by hand are never overwritten.
//
// POST JSON {"paid_found": bool, "items": [{mp_order_id, mp_status, title, title_jp, store,
//   item_url, image_url, qty, price_jpy, mp_fee_jpy, domestic_shipping_jpy, stored_days}]}
// Auth: the dashboard login (session cookie) + header X-Mp-Sync: 1 (forces a CORS preflight,
// so other websites cannot post here with the owner's cookie).
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, ['error' => 'Kun POST']);
if (($_SERVER['HTTP_X_MP_SYNC'] ?? '') !== '1') reply(400, ['error' => 'Mangler X-Mp-Sync']);
if (!isset($_SESSION['user'])) reply(401, ['error' => 'Ikke logget ind på dashboardet']);
session_write_close();

const JPY_TO_DKK = 0.047; // same rate as the monitor
const ORDER_ID_RE = '/^[a-z]{2,8}\d+$/';
const STORES = ['storea', 'storeb', 'storec', 'andet'];

// Longest names first, so "Louis Vuitton" wins over shorter matches
const BRANDS = ['Louis Vuitton', 'Gucci', 'Prada', 'Fendi', 'Hermès', 'Hermes', 'Chanel', 'Dior', 'Christian Dior',
    'Celine', 'Céline', 'Bottega Veneta', 'Balenciaga', 'Saint Laurent', 'Yves Saint Laurent', 'Givenchy',
    'Loewe', 'Goyard', 'Burberry', 'Miu Miu', 'Coach', 'Bally', 'Moncler', 'Supreme', 'Off-White',
    'Palm Angels', 'Amiri', 'Fear of God', 'Stone Island', 'Chrome Hearts', 'adidas', 'Nike', 'Valentino',
    'Salvatore Ferragamo', 'Ferragamo', 'MCM', 'See by Chloé', 'Chloé', 'Chloe', 'Versace', 'Balmain'];
const BRAND_ALIASES = ['Hermes' => 'Hermès', 'Christian Dior' => 'Dior', 'Céline' => 'Celine', 'Chloe' => 'Chloé',
    'Yves Saint Laurent' => 'Saint Laurent', 'Salvatore Ferragamo' => 'Ferragamo'];

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !isset($in['items']) || !is_array($in['items'])) reply(400, ['error' => 'Ugyldig JSON']);

require_once __DIR__ . '/db.php'; // $db, $env
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function cut($v, int $n): ?string {
    if (!is_string($v)) return null;
    $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
    if ($v === '') return null;
    return function_exists('mb_substr') ? mb_substr($v, 0, $n) : (iconv_substr($v, 0, $n, 'UTF-8') ?: substr($v, 0, $n));
}

function int_or_null($v): ?int {
    return (is_int($v) || (is_string($v) && ctype_digit($v))) && (int)$v >= 0 && (int)$v < 100000000 ? (int)$v : null;
}

function https_url($v): ?string {
    $v = cut($v, 500);
    return $v !== null && preg_match('#^https://[^\s"<>]+$#', $v) ? $v : null;
}

function split_brand(string $title): array {
    $brands = BRANDS;
    usort($brands, fn($a, $b) => strlen($b) - strlen($a));
    foreach ($brands as $b) {
        if (preg_match('/(^|\W)' . preg_quote($b, '/') . '(\W|$)/iu', $title)) {
            $model = trim(preg_replace('/' . preg_quote($b, '/') . '/iu', '', $title, 1), " -\t");
            return [BRAND_ALIASES[$b] ?? $b, $model !== '' ? $model : $title];
        }
    }
    return [null, $title];
}

// Clean one item from the extension; null if it has no valid order id.
function clean_item($r): ?array {
    if (!is_array($r) || !is_string($r['mp_order_id'] ?? null) || !preg_match(ORDER_ID_RE, $r['mp_order_id'])) return null;
    $qty = int_or_null($r['qty'] ?? 1) ?: 1;
    $price = int_or_null($r['price_jpy'] ?? null);
    $stored = int_or_null($r['stored_days'] ?? null);
    return [
        'mp_order_id' => $r['mp_order_id'],
        'mp_status' => cut($r['mp_status'] ?? null, 50) ?? 'Paid',
        'title' => cut($r['title'] ?? null, 255) ?? '',
        'title_jp' => cut($r['title_jp'] ?? null, 255),
        'store' => in_array($r['store'] ?? null, STORES, true) ? $r['store'] : null,
        'item_url' => https_url($r['item_url'] ?? null),
        'image_url' => https_url($r['image_url'] ?? null),
        'price_jpy' => $price === null ? null : $price * $qty,
        'mp_fee_jpy' => int_or_null($r['mp_fee_jpy'] ?? null),
        'domestic_shipping_jpy' => int_or_null($r['domestic_shipping_jpy'] ?? null),
        'arrived' => $stored === null ? null : date('Y-m-d', strtotime("-$stored days")),
    ];
}

function next_sku(mysqli $db): string {
    $n = $db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(sku, 4) AS UNSIGNED)), 0) + 1 AS n FROM items")->fetch_assoc()['n'];
    return sprintf('BB-%04d', $n);
}

function insert_item(mysqli $db, array $it): array {
    [$brand, $model] = split_brand($it['title'] !== '' ? $it['title'] : ($it['title_jp'] ?? $it['mp_order_id']));
    $brand_db = cut($brand ?? 'Ukendt', 100);
    $model = cut($model, 100) ?? '';
    $purchased = $it['arrived'] ?? date('Y-m-d');
    $dkk = round(($it['price_jpy'] ?? 0) * JPY_TO_DKK, 2);
    for ($attempt = 0; ; $attempt++) {
        $sku = next_sku($db);
        try {
            $stmt = $db->prepare("INSERT INTO items (sku, mp_order_id, brand, type, title_jp, status, mp_status, store,
                    item_url, image_url, purchased_at, buy_price, buy_price_jpy, mp_fee_jpy, domestic_shipping_jpy, mp_synced_at)
                VALUES (?, ?, ?, ?, ?, 'købt', ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param('ssssssssssdiii', $sku, $it['mp_order_id'], $brand_db, $model, $it['title_jp'],
                $it['mp_status'], $it['store'], $it['item_url'], $it['image_url'], $purchased, $dkk,
                $it['price_jpy'], $it['mp_fee_jpy'], $it['domestic_shipping_jpy']);
            $stmt->execute();
            return [$sku, $brand];
        } catch (mysqli_sql_exception $e) {
            // Another bag took the same SKU at the same moment: try the next one
            if ($e->getCode() !== 1062 || str_contains($e->getMessage(), 'uq_items_mp_order') || $attempt >= 2) throw $e;
        }
    }
}

// Only Marketplace fields; blanks are filled, nothing typed by hand is changed.
function update_item(mysqli $db, array $it): void {
    $stmt = $db->prepare("UPDATE items SET mp_status = ?, mp_synced_at = NOW(),
            store = COALESCE(store, ?), item_url = COALESCE(item_url, ?), image_url = COALESCE(image_url, ?),
            title_jp = COALESCE(title_jp, ?), buy_price_jpy = COALESCE(buy_price_jpy, ?),
            mp_fee_jpy = COALESCE(mp_fee_jpy, ?), domestic_shipping_jpy = COALESCE(domestic_shipping_jpy, ?)
        WHERE mp_order_id = ?");
    $stmt->bind_param('sssssiiis', $it['mp_status'], $it['store'], $it['item_url'], $it['image_url'], $it['title_jp'],
        $it['price_jpy'], $it['mp_fee_jpy'], $it['domestic_shipping_jpy'], $it['mp_order_id']);
    $stmt->execute();
}

function notify_discord(?string $url, array $it, string $sku, ?string $brand): void {
    if (!$url) return;
    $jpy = $it['price_jpy'] ?? 0;
    $embed = [
        'title' => cut($it['title'] ?: ($it['title_jp'] ?? $it['mp_order_id']), 256),
        'color' => 0x4CAF50,
        'fields' => [
            ['name' => 'Pris', 'value' => '¥' . number_format($jpy) . "\n" . number_format($jpy * JPY_TO_DKK, 0, ',', '.') . ' kr', 'inline' => true],
            ['name' => 'Lager', 'value' => $sku . ' · ' . ($brand ?? 'brand ukendt'), 'inline' => true],
            ['name' => 'Marketplace', 'value' => $it['mp_order_id'] . ' · ' . $it['mp_status'], 'inline' => true],
        ],
        'footer' => ['text' => 'Marketplace ordre-sync - ny vare på lageret'],
    ];
    if ($it['item_url']) $embed['url'] = $it['item_url'];
    if ($it['image_url']) $embed['thumbnail'] = ['url' => $it['image_url']];
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'timeout' => 10, 'ignore_errors' => true,
        'header' => "Content-Type: application/json\r\n",
        'content' => json_encode(['username' => 'Marketplace Lager', 'embeds' => [$embed]], JSON_UNESCAPED_UNICODE),
    ]]);
    if (@file_get_contents($url, false, $ctx) === false) error_log('mp_sync: Discord fejlede for ' . $sku);
}

$items = [];
foreach ($in['items'] as $r) {
    $it = clean_item($r);
    if ($it) $items[$it['mp_order_id']] = $it;
}
if (count($items) > 500) reply(400, ['error' => 'For mange varer']);
$paid_found = ($in['paid_found'] ?? false) === true;

$created = [];
$updated = 0;
$shipped = [];
try {
    $db->begin_transaction();
    $existing = [];
    foreach ($db->query("SELECT mp_order_id, sku, mp_status FROM items WHERE mp_order_id IS NOT NULL") as $row) {
        $existing[$row['mp_order_id']] = $row;
    }
    foreach ($items as $oid => $it) {
        if (isset($existing[$oid])) {
            update_item($db, $it);
            $updated++;
        } else {
            [$sku, $brand] = insert_item($db, $it);
            $created[] = [$it, $sku, $brand];
        }
    }
    // Bags that were at the warehouse and are gone from the profile page have been shipped.
    if ($paid_found) {
        $stmt = $db->prepare("UPDATE items SET mp_status = 'Left warehouse', mp_synced_at = NOW(),
                status = IF(status = 'købt', 'på_vej', status) WHERE mp_order_id = ?");
        foreach ($existing as $oid => $e) {
            if (!isset($items[$oid]) && stripos((string)$e['mp_status'], 'at warehouse') === 0) {
                $stmt->bind_param('s', $oid);
                $stmt->execute();
                $shipped[] = $e['sku'];
            }
        }
    }
    $db->commit();
} catch (mysqli_sql_exception $e) {
    $db->rollback();
    error_log('mp_sync: ' . $e->getMessage());
    reply(500, ['error' => str_contains($e->getMessage(), 'mp_order_id') ? 'Kør migration 004 først' : 'Databasefejl']);
}

foreach ($created as [$it, $sku, $brand]) notify_discord($env['DISCORD_WEBHOOK_URL'] ?? null, $it, $sku, $brand);
error_log(sprintf('mp_sync: %d varer, %d nye, %d opdateret, %d sendt', count($items), count($created), $updated, count($shipped)));

reply(200, [
    'items' => count($items),
    'created' => array_map(fn($c) => ['sku' => $c[1], 'title' => $c[0]['title'] ?: $c[0]['mp_order_id']], $created),
    'updated' => $updated,
    'shipped' => $shipped,
]);
