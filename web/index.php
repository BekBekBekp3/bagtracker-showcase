<?php
session_start();
ini_set("session.gc_maxlifetime", 86400);
session_set_cookie_params(86400);
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$env = parse_ini_file('/home/bagtracker/bagtracker/.env');
$db = new mysqli('localhost', $env['DB_USER'], $env['DB_PASS'], 'mp_dashboard');

$search = $_GET['search'] ?? '';
$min_price = $_GET['min_price'] ?? '';
$max_price = $_GET['max_price'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$sort = $_GET['sort'] ?? 'newest';
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;

$where = ["1=1"];
$params = [];
$types = '';

if ($search) {
    $keywords = [
        'speedy' => ['スピーディ', 'SPEEDY', 'Speedy'],
        'keepall' => ['キーポル', 'KEEPALL', 'Keepall'],
        'tote' => ['トート', 'TOTE', 'Tote'],
        'boston' => ['ボストン', 'BOSTON', 'Boston'],
        'pochette' => ['ポシェット', 'POCHETTE', 'Pochette'],
        'shoulder' => ['ショルダー', 'SHOULDER', 'Shoulder'],
        'gucci' => ['グッチ', 'GUCCI', 'Gucci'],
        'fendi' => ['フェンディ', 'FENDI', 'Fendi'],
        'hermes' => ['エルメス', 'HERMES', 'Hermes'],
        'prada' => ['プラダ', 'PRADA', 'Prada'],
        'chanel' => ['シャネル', 'CHANEL', 'Chanel'],
        'lv' => ['ルイ', 'LOUIS', 'Louis', 'ヴィトン'],
    ];
    $search_terms = [$search];
    $search_lower = strtolower(trim($search));
    foreach ($keywords as $key => $terms) {
        if (strpos($search_lower, $key) !== false) {
            $search_terms = array_merge($search_terms, $terms);
        }
    }
    $like_parts = array_map(fn($t) => "title LIKE ?", $search_terms);
    $where[] = '(' . implode(' OR ', $like_parts) . ')';
    foreach ($search_terms as $t) {
        $params[] = "%$t%";
        $types .= 's';
    }
}

if ($min_price) {
    $min_jpy = intval($min_price / 0.047);
    $where[] = "CAST(REPLACE(REPLACE(price_jpy, '¥', ''), ',', '') AS UNSIGNED) >= ?";
    $params[] = $min_jpy;
    $types .= 'i';
}

if ($max_price) {
    $max_jpy = intval($max_price / 0.047);
    $where[] = "CAST(REPLACE(REPLACE(price_jpy, '¥', ''), ',', '') AS UNSIGNED) <= ?";
    $params[] = $max_jpy;
    $types .= 'i';
}

if ($date_from) {
    $where[] = "found >= ?";
    $params[] = $date_from . ' 00:00:00';
    $types .= 's';
}

if ($date_to) {
    $where[] = "found <= ?";
    $params[] = $date_to . ' 23:59:59';
    $types .= 's';
}

$order = match($sort) {
    'oldest' => 'found ASC',
    'price_low' => 'CAST(REPLACE(REPLACE(price_jpy, "¥", ""), ",", "") AS UNSIGNED) ASC',
    'price_high' => 'CAST(REPLACE(REPLACE(price_jpy, "¥", ""), ",", "") AS UNSIGNED) DESC',
    default => 'found DESC',
};

$where_sql = implode(' AND ', $where);

$count_stmt = $db->prepare("SELECT COUNT(*) FROM scraper_items WHERE $where_sql");
if ($types) $count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$count_stmt->bind_result($total_items);
$count_stmt->fetch();
$count_stmt->close();

$total_pages = ceil($total_items / $per_page);
$offset = ($page - 1) * $per_page;

$stmt = $db->prepare("SELECT id, title, price_jpy, price_dkk, image, url, bids, found FROM scraper_items WHERE $where_sql ORDER BY $order LIMIT ? OFFSET ?");
$params[] = $per_page;
$params[] = $offset;
$types .= 'ii';
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$paged_items = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=4">
    <title>claimedresell Dashboard</title>
</head>
<body>
    <header class="site-header">
        <nav class="primary-navbar">
            <a class="logo" href="index.html">claimedresell</a>
            <ul class="navbar-wrapper">
                <?php require_once __DIR__ . '/nav.php'; nav_links(); ?>
            </ul>
        </nav>
    </header>
    <main class="page-shell">
        <section class="page-intro">
            <div class="section-header">
                <span>Dashboard</span>
                <h1>New designer bag finds from Japan.</h1>
                <p>Browse authenticated Japanese designer handbags and vintage pieces curated for European resale.</p>
            </div>
            <div class="summary-pill">
                <span><?= $total_items ?> items found</span>
                <span>Welcome, <?= htmlspecialchars($_SESSION['user']) ?></span>
            </div>
        </section>
        <section class="filters">
            <form method="GET" class="filter-form">
                <div class="form-group">
                    <label>Søg</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="LV Speedy...">
                </div>
                <div class="form-group">
                    <label>Min pris (DKK)</label>
                    <input type="number" name="min_price" value="<?= $min_price ?>" placeholder="0">
                </div>
                <div class="form-group">
                    <label>Max pris (DKK)</label>
                    <input type="number" name="max_price" value="<?= $max_price ?>" placeholder="10000">
                </div>
                <div class="form-group">
                    <label>Sorter</label>
                    <select name="sort">
                        <option value="newest" <?= $sort=='newest'?'selected':'' ?>>Nyeste først</option>
                        <option value="oldest" <?= $sort=='oldest'?'selected':'' ?>>Ældste først</option>
                        <option value="price_low" <?= $sort=='price_low'?'selected':'' ?>>Billigste først</option>
                        <option value="price_high" <?= $sort=='price_high'?'selected':'' ?>>Dyreste først</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Fra dato</label>
                    <input type="date" name="date_from" value="<?= $date_from ?>">
                </div>
                <div class="form-group">
                    <label>Til dato</label>
                    <input type="date" name="date_to" value="<?= $date_to ?>">
                </div>
                <div class="form-group form-action">
                    <button type="submit" class="btn btn-primary">Filtrer</button>
                </div>
            </form>
        </section>
        <section class="items-grid">
            <?php foreach ($paged_items as $item): ?>
                <div class="item-card-wrapper">
                <a href="<?= htmlspecialchars($item['url'] ?? '#') ?>" target="_blank" class="item-link">
                    <div class="item-card">
                        <img src="<?= htmlspecialchars($item['image'] ?? '') ?>" alt="<?= htmlspecialchars($item['title'] ?? 'Bag') ?>">
                        <div class="items">
                            <h3><?= htmlspecialchars($item['title'] ?? 'Untitled bag') ?></h3>
                            <p class="price"><?= htmlspecialchars($item['price_dkk'] ?? '') ?></p>
                            <p class="price-jpy"><?= htmlspecialchars($item['price_jpy'] ?? '') ?></p>
                            <small>Bud: <?= htmlspecialchars($item['bids'] ?? '0') ?></small>
                            <small>Fundet: <?= date('d/m H:i', strtotime($item['found'] ?? '')) ?></small>
                        </div>
                    </div>
                </a>
                <form method="POST" action="sniper.php">
                    <input type="hidden" name="action" value="add_from_dashboard">
                    <input type="hidden" name="item_code" value="<?= htmlspecialchars($item['id']) ?>">
                    <input type="hidden" name="title" value="<?= htmlspecialchars($item['title'] ?? '') ?>">
                    <button type="submit" class="btn btn-primary btn-snipe">Snipe</button>
                </form>
                </div>
            <?php endforeach ?>
        </section>
        <section class="pagination">
            <?php if ($page > 1): ?>
                <a href="?page=<?= $page-1 ?>&sort=<?= urlencode($sort) ?>&min_price=<?= urlencode($min_price) ?>&max_price=<?= urlencode($max_price) ?>&date_from=<?= urlencode($date_from) ?>&date_to=<?= urlencode($date_to) ?>&search=<?= urlencode($search) ?>">Forrige</a>
            <?php endif ?>
            <span>Side <?= $page ?> af <?= $total_pages ?></span>
            <?php if ($page < $total_pages): ?>
                <a href="?page=<?= $page+1 ?>&sort=<?= urlencode($sort) ?>&min_price=<?= urlencode($min_price) ?>&max_price=<?= urlencode($max_price) ?>&date_from=<?= urlencode($date_from) ?>&date_to=<?= urlencode($date_to) ?>&search=<?= urlencode($search) ?>">Næste</a>
            <?php endif ?>
        </section>
    </main>
    <footer class="site-footer">
        <p>claimedresell © 2026</p>
        <p>Designer handbags • Luxury vintage • Japan to Europe</p>
    </footer>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.filters input[type="date"]').forEach(function(dateInput) {
                dateInput.addEventListener('click', function() {
                    if (typeof this.showPicker === 'function') this.showPicker();
                });
                dateInput.addEventListener('focus', function() {
                    if (typeof this.showPicker === 'function') this.showPicker();
                });
            });
        });
    </script>
</body>
</html>
