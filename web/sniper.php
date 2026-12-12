<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/snipe_store.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $code = (string)($_POST['item_code'] ?? '');

    // Items are matched on item_code (not list position), because the sniper may update the list meanwhile
    snipe_update(function (array $list) use ($action, $code) {
        $exists = in_array($code, array_column($list, 'item_code'), true);

        if ($action === 'add_from_dashboard' && $code !== '' && !$exists) {
            $list[] = ['item_code' => $code, 'title' => (string)($_POST['title'] ?? ''), 'max_price_jpy' => 0, 'done' => false];
        }

        if ($action === 'add') {
            preg_match('/itemCode=([a-z0-9]+)/i', (string)($_POST['url'] ?? ''), $m);
            $new_code = $m[1] ?? '';
            $max_price = intval($_POST['max_price'] ?? 0);
            if ($new_code && $max_price > 0 && !in_array($new_code, array_column($list, 'item_code'), true)) {
                $list[] = ['item_code' => $new_code, 'max_price_jpy' => $max_price, 'done' => false];
            }
        }

        if ($action === 'delete_many') {
            $codes = array_map('strval', (array)($_POST['item_codes'] ?? []));
            return array_filter($list, fn($item) => !in_array($item['item_code'] ?? null, $codes, true));
        }

        foreach ($list as $i => $item) {
            if (($item['item_code'] ?? null) !== $code) continue;
            if ($action === 'set_price') {
                $list[$i]['max_price_jpy'] = intval($_POST['max_price'] ?? 0);
                $list[$i]['done'] = false;
            }
            if ($action === 'delete') {
                unset($list[$i]);
            }
        }
        return $list;
    });

    header("Location: sniper.php");
    exit();
}

$snipe_list = snipe_read();
$selected_index = isset($_GET['select']) ? intval($_GET['select']) : null;
$selected_item = $selected_index !== null ? ($snipe_list[$selected_index] ?? null) : null;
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
    <title>ZenSniper | claimedresell</title>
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

    <main class="page-shell sniper-shell">
        <section class="page-intro">
            <div class="section-header">
                <span>Automation</span>
                <h1>ZenSniper Queue</h1>
                <p>Manage your watchlist and set max bid prices for each item.</p>
            </div>
            <div class="summary-pill">
                <span><?= count($snipe_list) ?> items in queue</span>
                <span>Signed in as <?= htmlspecialchars($_SESSION['user']) ?></span>
            </div>
        </section>

        <?php if ($selected_item): ?>
            <section class="sniper-panel sniper-panel-highlight">
                <h2>Sæt max pris</h2>
                <p class="sniper-panel-subtitle"><?= htmlspecialchars($selected_item['title'] ?? $selected_item['item_code']) ?></p>
                <form method="POST" class="sniper-inline-form">
                    <input type="hidden" name="action" value="set_price">
                    <input type="hidden" name="item_code" value="<?= htmlspecialchars($selected_item['item_code']) ?>">
                    <label class="sniper-field">
                        <span>Max pris i JPY</span>
                        <input type="number" name="max_price" value="<?= $selected_item['max_price_jpy'] ?>" placeholder="Max pris i JPY" required>
                    </label>
                    <div class="sniper-actions">
                        <button type="submit" class="btn btn-primary">Gem pris</button>
                        <a href="sniper.php" class="btn btn-secondary">Annuller</a>
                    </div>
                </form>
            </section>
        <?php else: ?>
            <section class="sniper-panel">
                <h2>Tilføj via URL</h2>
                <form method="POST" class="sniper-inline-form">
                    <input type="hidden" name="action" value="add">
                    <label class="sniper-field">
                        <span>Item URL</span>
                        <input type="text" name="url" placeholder="https://marketplace.example/item?itemCode=..." required>
                    </label>
                    <label class="sniper-field">
                        <span>Max pris i JPY</span>
                        <input type="number" name="max_price" placeholder="Max JPY" required>
                    </label>
                    <div class="sniper-actions">
                        <button type="submit" class="btn btn-primary">Tilføj</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <section class="sniper-panel">
            <div class="sniper-list-header">
                <h2>Snipe liste</h2>
                <p><?= count($snipe_list) ?> items</p>
            </div>

            <form method="POST" id="bulk-delete" onsubmit="return confirmBulkDelete();" style="display:flex; gap:12px; align-items:center; margin-bottom:12px;">
                <input type="hidden" name="action" value="delete_many">
                <button type="submit" id="bulk-delete-btn" class="btn btn-secondary btn-sm" disabled>Slet valgte (0)</button>
            </form>

            <div class="sniper-table-wrap">
                <table class="sniper-table">
                    <thead>
                        <tr>
                            <th style="width:36px;"><input type="checkbox" id="select-all" title="Vælg alle"></th>
                            <th>Item</th>
                            <th>Max pris</th>
                            <th>Status</th>
                            <th>Bud placeret</th>
                            <th>Lager</th>
                            <th>Handling</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($snipe_list as $i => $item): ?>
                            <tr class="item-row <?= $selected_index === $i ? 'selected' : '' ?>" onclick="window.location='sniper.php?select=<?= $i ?>'">
                                <td onclick="event.stopPropagation()">
                                    <input type="checkbox" class="row-check" name="item_codes[]" form="bulk-delete" value="<?= htmlspecialchars($item['item_code']) ?>">
                                </td>
                                <td>
                                    <a href="https://marketplace.example/item?itemCode=<?= urlencode($item['item_code']) ?>" target="_blank" rel="noopener" onclick="event.stopPropagation()">
                                        <?= htmlspecialchars($item['title'] ?? $item['item_code']) ?>
                                    </a>
                                </td>
                                <td class="<?= $item['max_price_jpy'] == 0 ? 'no-price' : '' ?>">
                                    <?= $item['max_price_jpy'] == 0 ? 'Ikke sat' : '¥' . number_format($item['max_price_jpy']) ?>
                                </td>
                                <td class="<?= $item['done'] ? 'done' : 'pending' ?>">
                                    <?= $item['done'] ? 'Bud placeret' : 'Venter' ?>
                                </td>
                                <td><?= isset($item['bid_placed']) ? '¥' . number_format($item['bid_placed']) : '-' ?></td>
                                <td onclick="event.stopPropagation()">
                                    <?php if (!empty($item['inventory_sku'])): ?>
                                        <span class="done"><?= htmlspecialchars($item['inventory_sku']) ?></span>
                                    <?php else: ?>
                                        <a href="add-items.php?snipe=<?= urlencode($item['item_code']) ?>" class="btn btn-secondary btn-sm" title="Opret den vundne taske på lageret">Vundet → lager</a>
                                    <?php endif; ?>
                                </td>
                                <td onclick="event.stopPropagation()">
                                    <form method="POST" class="sniper-delete-form">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="item_code" value="<?= htmlspecialchars($item['item_code']) ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm" onclick="return confirm('Slet?')">Slet</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <a href="index.php" class="btn btn-secondary">Tilbage til dashboard</a>

        <script>
            (function () {
                const all = document.getElementById('select-all');
                const btn = document.getElementById('bulk-delete-btn');
                const rows = () => Array.from(document.querySelectorAll('.row-check'));
                function update() {
                    const n = rows().filter(c => c.checked).length;
                    btn.textContent = 'Slet valgte (' + n + ')';
                    btn.disabled = n === 0;
                    all.checked = n > 0 && n === rows().length;
                    all.indeterminate = n > 0 && n < rows().length;
                }
                all.addEventListener('change', () => { rows().forEach(c => c.checked = all.checked); update(); });
                rows().forEach(c => c.addEventListener('change', update));
                window.confirmBulkDelete = () => {
                    const n = rows().filter(c => c.checked).length;
                    return n > 0 && confirm('Slet ' + n + ' items fra snipe-listen?');
                };
                update();
            })();
        </script>
    </main>

    <footer class="site-footer">
        <p>claimedresell © 2026</p>
    </footer>
</body>
</html>
