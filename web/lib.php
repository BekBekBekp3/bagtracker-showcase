<?php
// Shared code for the inventory pages (items.php, item.php, add-items.php, forsendelser.php).
session_start();
if (!isset($_SESSION['user'])) { header('Location: login.php'); exit(); }

require_once __DIR__ . '/db.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// The server's PHP has no mbstring extension; iconv does the same for UTF-8.
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s): int {
        $n = iconv_strlen($s, 'UTF-8');
        return $n === false ? strlen($s) : $n;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $length = null): string {
        $r = iconv_substr($s, $start, $length ?? PHP_INT_MAX, 'UTF-8');
        return $r === false ? (string)substr($s, $start, $length ?? PHP_INT_MAX) : $r;
    }
}

const STATUSES = [
    'købt' => 'Købt',
    'på_vej' => 'På vej',
    'modtaget' => 'Modtaget',
    'autentificeret' => 'Autentificeret',
    'listet' => 'Listet',
    'solgt' => 'Solgt',
    'returneret' => 'Returneret',
];
const PLATFORMS = [
    'vinted' => 'Vinted',
    'vestiaire' => 'Vestiaire',
    'ebay' => 'eBay',
    'depop' => 'Depop',
    'andet' => 'Andet',
];

const CONDITIONS = [
    'ny_med_mærke' => 'Ny med mærke',
    'ny_uden_mærke' => 'Ny uden mærke',
    'meget_god' => 'Meget god',
    'god' => 'God',
    'tilfredsstillende' => 'Tilfredsstillende',
];
const LISTING_STATUSES = ['aktiv' => 'Aktiv', 'fjernet' => 'Fjernet', 'solgt' => 'Solgt'];

// Listing photos (not in git, not in /var/www/html). Served by photo.php.
const PHOTO_DIR = '/var/lib/bagtracker/photos';

function h($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

function kr($n, int $dec = 0): string {
    return $n === null ? '–' : number_format((float)$n, $dec, ',', '.') . ' kr';
}

function signed_kr($n, int $dec = 0): string {
    if ($n === null) return '–';
    return ($n >= 0 ? '+' : '') . kr($n, $dec);
}

// Everything sold minus everything spent (also on unsold bags and packages),
// and what is left after the owner's withdrawals (which are not a cost).
function business_result(mysqli $db): array {
    $r = $db->query("SELECT
        (SELECT COALESCE(SUM(sell_price), 0) FROM items WHERE status = 'solgt') AS income,
        (SELECT COALESCE(SUM(buy_price + auth_cost + other_cost + platform_fee + sale_shipping_cost), 0) FROM items)
          + (SELECT COALESCE(SUM(amount + import_amount), 0) FROM shipping) AS spent,
        (SELECT COALESCE(SUM(amount), 0) FROM withdrawals) AS withdrawn")->fetch_assoc();
    $business = (float)$r['income'] - (float)$r['spent'];
    return ['income' => (float)$r['income'], 'spent' => (float)$r['spent'], 'withdrawn' => (float)$r['withdrawn'],
            'business' => $business, 'after' => $business - (float)$r['withdrawn']];
}

function pct($n): string { return $n === null ? '–' : number_format((float)$n, 0, ',', '.') . ' %'; }

function date_dk($d): string { return $d ? date('d/m/Y', strtotime($d)) : '–'; }

// Costs on top of cost price that only apply when the bag is sold.
function sale_costs(array $r): float { return (float)$r['platform_fee'] + (float)$r['sale_shipping_cost']; }

// Profit = sale price − all costs. Only for sold bags. $r is a row from items_inventory.
function profit(array $r): ?float {
    if ($r['status'] !== 'solgt' || $r['sell_price'] === null) return null;
    return (float)$r['sell_price'] - (float)$r['cost_price'] - sale_costs($r);
}

// Profit as a percentage of all costs.
function profit_pct(array $r): ?float {
    $p = profit($r);
    if ($p === null) return null;
    $costs = (float)$r['cost_price'] + sale_costs($r);
    return $costs > 0 ? $p / $costs * 100 : null;
}

function next_sku(mysqli $db): string {
    $n = $db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(sku, 4) AS UNSIGNED)), 0) + 1 AS n FROM items")->fetch_assoc()['n'];
    return sprintf('BB-%04d', $n);
}

// Form helpers
function in_str(string $k): string { return trim((string)($_POST[$k] ?? '')); }

function in_money(string $k): float {
    return round((float)str_replace(',', '.', in_str($k)), 2);
}

function in_money_or_null(string $k): ?float { return in_str($k) === '' ? null : in_money($k); }

function in_date(string $k): ?string {
    $v = in_str($k);
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : null;
}

function status_badge(string $s): string {
    return '<span class="badge badge-' . h($s) . '">' . h(STATUSES[$s] ?? $s) . '</span>';
}

function page_header(string $title, string $active = ''): void {
    ?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=4">
    <title><?= h($title) ?> – claimedresell</title>
    <style>
        .inv h2 { font-size:15px; color:#aaa; text-transform:uppercase; letter-spacing:.05em; margin:32px 0 12px; }
        .stats { display:flex; gap:12px; flex-wrap:wrap; }
        .stat { background:#1e1e1e; border:1px solid #333; padding:16px 20px; border-radius:8px; min-width:140px; }
        .stat span { display:block; font-size:12px; color:#aaa; margin-bottom:6px; text-transform:uppercase; letter-spacing:.05em; }
        .stat strong { font-size:20px; font-weight:700; color:#fff; }
        .stat small { display:block; color:#aaa; margin-top:4px; }
        .pos { color:#4caf50 !important; }
        .neg { color:#f44336 !important; }
        .muted { color:#888; }
        .table-wrap { overflow-x:auto; }
        .inv table { width:100%; border-collapse:collapse; font-size:14px; }
        .inv th { text-align:left; padding:8px 10px; color:#aaa; font-size:12px; text-transform:uppercase; border-bottom:1px solid #333; white-space:nowrap; }
        .inv td { padding:10px; border-bottom:1px solid #222; white-space:nowrap; }
        .inv td.num, .inv th.num { text-align:right; }
        .inv tr:hover td { background:#2a2a2a; color:#fff; }
        .inv a.row-link { color:#f0ad4e; font-weight:600; text-decoration:none; }
        .toolbar { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin:16px 0; }
        .inv input, .inv select, .inv textarea { background:#222; color:#fff; border:1px solid #444; padding:8px 10px; border-radius:6px; font-size:14px; }
        .inv input[type=checkbox] { width:auto; }
        .badge { display:inline-block; padding:2px 8px; border-radius:10px; font-size:12px; font-weight:600; background:#333; color:#ddd; }
        .badge-solgt { background:#1f3d22; color:#7fd483; }
        .badge-listet { background:#3d331f; color:#f0c674; }
        .badge-returneret { background:#3d1f1f; color:#f08a8a; }
        .badge-på_vej, .badge-købt { background:#1f2b3d; color:#8ab4f0; }
        .fieldsets { display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:16px; }
        .inv fieldset { border:1px solid #333; border-radius:8px; padding:16px; margin:0; }
        .inv legend { color:#aaa; font-size:12px; text-transform:uppercase; letter-spacing:.05em; padding:0 6px; }
        .field { display:flex; flex-direction:column; gap:4px; margin-bottom:12px; }
        .field label { font-size:13px; color:#aaa; }
        .field input, .field select { width:100%; box-sizing:border-box; }
        .readonly { padding:8px 0; color:#ddd; }
        .actions { display:flex; gap:12px; align-items:center; margin-top:20px; flex-wrap:wrap; }
        .btn-danger { background:#f44336; color:#fff; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; font-weight:600; }
        .notice { background:#1f3d22; color:#7fd483; padding:10px 14px; border-radius:6px; margin-bottom:16px; }
        .error-box { background:#3d1f1f; color:#f08a8a; padding:10px 14px; border-radius:6px; margin-bottom:16px; }
    </style>
</head>
<body>
    <header class="site-header">
        <nav class="primary-navbar">
            <a class="logo" href="index.html">claimedresell</a>
            <ul class="navbar-wrapper">
                <?php require_once __DIR__ . '/nav.php'; nav_links($active); ?>
            </ul>
        </nav>
    </header>
    <main class="page-shell inv">
<?php
}

function page_footer(): void {
    ?>
    </main>
    <footer class="site-footer">
        <p>claimedresell © 2026</p>
        <p>Designer handbags • Luxury vintage • Japan to Europe</p>
    </footer>
</body>
</html>
<?php
}
