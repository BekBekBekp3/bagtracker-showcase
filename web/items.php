<?php
require_once __DIR__ . '/lib.php';

// --- Filters ---
$status = $_GET['status'] ?? '';
if ($status !== 'usolgt' && !isset(STATUSES[$status])) $status = '';
$q = trim($_GET['q'] ?? '');

$where = [];
$params = [];
if ($status === 'usolgt') {
    $where[] = "status <> 'solgt'";
} elseif ($status !== '') {
    $where[] = 'status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(sku LIKE ? OR brand LIKE ? OR type LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
$sql = 'SELECT * FROM items_inventory' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY sku DESC';
$stmt = $db->prepare($sql);
if ($params) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Active listings per bag
$listed_on = [];
foreach ($db->query("SELECT item_id, platform FROM item_listings WHERE status = 'aktiv' ORDER BY listed_at") as $r) {
    $listed_on[$r['item_id']][] = $r['platform'];
}
$sold_still_listed = $db->query("SELECT DISTINCT i.id, i.sku, i.brand, i.type FROM items i
    JOIN item_listings l ON l.item_id = i.id AND l.status = 'aktiv' WHERE i.status = 'solgt' ORDER BY i.sku")->fetch_all(MYSQLI_ASSOC);

// --- Overview ---
$stock = $db->query("SELECT COUNT(*) AS n, COALESCE(SUM(cost_price), 0) AS value FROM items_inventory WHERE status <> 'solgt'")->fetch_assoc();

$status_counts = array_fill_keys(array_keys(STATUSES), 0);
foreach ($db->query('SELECT status, COUNT(*) AS n FROM items GROUP BY status') as $r) {
    $status_counts[$r['status']] = (int)$r['n'];
}

// Sold in the last 90 days, overall and per brand
function summarize(array $rows): array {
    $profits = array_filter(array_map('profit', $rows), fn($p) => $p !== null);
    $pcts = array_filter(array_map('profit_pct', $rows), fn($p) => $p !== null);
    $days = array_filter(array_column($rows, 'days_in_stock'), fn($d) => $d !== null);
    return [
        'n' => count($rows),
        'profit' => $profits ? array_sum($profits) / count($profits) : null,
        'pct' => $pcts ? array_sum($pcts) / count($pcts) : null,
        'days' => $days ? array_sum($days) / count($days) : null,
    ];
}
$sold90 = $db->query("SELECT * FROM items_inventory WHERE status = 'solgt' AND sell_date >= CURDATE() - INTERVAL 90 DAY")->fetch_all(MYSQLI_ASSOC);
$overall90 = summarize($sold90);
$by_brand = [];
foreach ($sold90 as $r) $by_brand[$r['brand']][] = $r;
$brand90 = array_map('summarize', $by_brand);
uasort($brand90, fn($a, $b) => $b['n'] <=> $a['n']);

$all_sold = $db->query("SELECT * FROM items_inventory WHERE status = 'solgt'")->fetch_all(MYSQLI_ASSOC);
$total_profit = array_sum(array_map(fn($r) => profit($r) ?? 0, $all_sold));

// Overall result, and what is left after withdrawals
$money = business_result($db);
$result = $money['business'];

// Listings older than 21 days, oldest first
$old_listings = $db->query("SELECT * FROM items_inventory WHERE status = 'listet' AND listed_at <= CURDATE() - INTERVAL 21 DAY ORDER BY listed_at ASC")->fetch_all(MYSQLI_ASSOC);

function days_label($d): string { return $d === null ? '–' : number_format($d, 0, ',', '.'); }
function profit_class($p): string { return $p === null ? '' : ($p >= 0 ? 'pos' : 'neg'); }

page_header('Inventory', 'items.php');
?>
        <section class="page-intro">
            <div class="section-header">
                <span>Inventory</span>
                <h1>Lager</h1>
            </div>
        </section>

        <?php if ($sold_still_listed): ?>
        <div class="error-box" style="margin-top:16px;">
            <strong>Solgt, men stadig listet – fjern annoncerne:</strong>
            <?php foreach ($sold_still_listed as $r): ?>
                <a href="item.php?id=<?= $r['id'] ?>" style="color:inherit; margin-left:8px;"><?= h($r['sku']) ?> (<?= h(implode(', ', array_map(fn($p) => PLATFORMS[$p], $listed_on[$r['id']] ?? []))) ?>)</a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <h2>Overblik</h2>
        <div class="stats">
            <div class="stat"><span>Resultat i alt</span><strong class="<?= profit_class($result) ?>" style="font-size:26px;"><?= signed_kr($result, 2) ?></strong><small>Solgt for <?= kr($money['income'], 2) ?> · brugt <?= kr($money['spent'], 2) ?></small></div>
            <a class="stat" href="udtraek.php" style="text-decoration:none;"><span>Efter udtræk</span><strong class="<?= profit_class($money['after']) ?>" style="font-size:26px;"><?= signed_kr($money['after'], 2) ?></strong><small>Udtræk: <?= kr($money['withdrawn'], 2) ?></small></a>
            <div class="stat"><span>Lagerværdi</span><strong><?= kr($stock['value']) ?></strong><small><?= $stock['n'] ?> usolgte til kostpris</small></div>
            <div class="stat"><span>Gns. avance (90 dage)</span><strong class="<?= profit_class($overall90['profit']) ?>"><?= signed_kr($overall90['profit']) ?></strong><small><?= pct($overall90['pct']) ?> · <?= $overall90['n'] ?> solgt</small></div>
            <div class="stat"><span>Gns. dage på lager (90 dage)</span><strong><?= days_label($overall90['days']) ?></strong><small>solgte varer</small></div>
            <div class="stat"><span>Avance på solgte</span><strong class="<?= profit_class($total_profit) ?>"><?= signed_kr($total_profit) ?></strong><small><?= count($all_sold) ?> solgt i alt</small></div>
        </div>

        <div class="stats" style="margin-top:12px;">
            <?php foreach (STATUSES as $key => $label): ?>
            <a class="stat" href="?status=<?= urlencode($key) ?>" style="text-decoration:none; min-width:110px;"><span><?= h($label) ?></span><strong><?= $status_counts[$key] ?></strong></a>
            <?php endforeach; ?>
        </div>

        <?php if ($brand90): ?>
        <h2>Pr. brand (solgt sidste 90 dage)</h2>
        <div class="table-wrap">
        <table>
            <tr><th>Brand</th><th class="num">Solgt</th><th class="num">Gns. avance</th><th class="num">Gns. avance %</th><th class="num">Gns. dage</th></tr>
            <?php foreach ($brand90 as $brand => $s): ?>
            <tr>
                <td><?= h($brand) ?></td>
                <td class="num"><?= $s['n'] ?></td>
                <td class="num <?= profit_class($s['profit']) ?>"><?= signed_kr($s['profit']) ?></td>
                <td class="num"><?= pct($s['pct']) ?></td>
                <td class="num"><?= days_label($s['days']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
        <?php endif; ?>

        <h2>Gamle annoncer (listet over 21 dage)</h2>
        <?php if (!$old_listings): ?>
            <p class="muted">Ingen annoncer er ældre end 21 dage.</p>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <tr><th>SKU</th><th>Brand</th><th>Model</th><th>Listet</th><th class="num">Dage listet</th><th>Platform</th><th class="num">Kostpris</th></tr>
            <?php foreach ($old_listings as $r): ?>
            <tr>
                <td><a class="row-link" href="item.php?id=<?= $r['id'] ?>"><?= h($r['sku']) ?></a></td>
                <td><?= h($r['brand']) ?></td>
                <td><?= h($r['type']) ?></td>
                <td><?= date_dk($r['listed_at']) ?></td>
                <td class="num"><?= (new DateTime($r['listed_at']))->diff(new DateTime('today'))->days ?></td>
                <td><?= h(PLATFORMS[$r['platform']] ?? '–') ?></td>
                <td class="num"><?= kr($r['cost_price']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
        <?php endif; ?>

        <h2>Lagerliste</h2>
        <form method="GET" class="toolbar">
            <select name="status" onchange="this.form.submit()">
                <option value="">Alle statusser</option>
                <option value="usolgt" <?= $status === 'usolgt' ? 'selected' : '' ?>>Alle usolgte</option>
                <?php foreach (STATUSES as $key => $label): ?>
                <option value="<?= h($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" name="q" value="<?= h($q) ?>" placeholder="Søg SKU, brand, model">
            <button type="submit" class="btn btn-primary">Søg</button>
            <?php if ($status !== '' || $q !== ''): ?><a href="items.php" class="muted">Ryd filter</a><?php endif; ?>
            <span class="muted"><?= count($items) ?> varer</span>
            <a href="add-items.php" class="btn btn-primary" style="margin-left:auto;">+ Ny vare</a>
        </form>
        <div class="table-wrap">
        <table>
            <tr><th>SKU</th><th>Brand</th><th>Model</th><th>Status</th><th>Købt</th><th class="num">Kostpris</th><th class="num">Salgspris</th><th class="num">Avance</th><th class="num">Dage</th><th>Listet på</th></tr>
            <?php foreach ($items as $r): $p = profit($r); ?>
            <tr>
                <td><a class="row-link" href="item.php?id=<?= $r['id'] ?>"><?= h($r['sku']) ?></a></td>
                <td><?= h($r['brand']) ?></td>
                <td><?= h($r['type']) ?></td>
                <td><?= status_badge($r['status']) ?></td>
                <td><?= date_dk($r['purchased_at']) ?></td>
                <td class="num"><?= kr($r['cost_price']) ?></td>
                <td class="num"><?= kr($r['sell_price']) ?></td>
                <td class="num <?= profit_class($p) ?>"><?= signed_kr($p) ?><?= $p === null ? '' : ' <small class="muted">' . pct(profit_pct($r)) . '</small>' ?></td>
                <td class="num"><?= $r['days_in_stock'] ?? '–' ?></td>
                <td><?php foreach ($listed_on[$r['id']] ?? [] as $pl): ?><span class="badge badge-listet" style="margin-right:3px;"><?= h(PLATFORMS[$pl]) ?></span><?php endforeach; ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
<?php page_footer();
