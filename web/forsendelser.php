<?php
// Packages (rows in `shipping`): freight + import VAT/duty, split over the bags in the package by buy price.
require_once __DIR__ . '/lib.php';

$errors = [];
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

function package_form(): array {
    return [
        'description' => in_str('description'),
        'shipped_at' => in_date('shipped_at'),
        'amount' => in_money('amount'),
        'import_amount' => in_money('import_amount'),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'save') {
        $f = package_form();
        if ($f['description'] === '') $errors[] = 'Beskrivelse mangler.';
    }

    if ($action === 'create' && !$errors) {
        $stmt = $db->prepare('INSERT INTO shipping (description, shipped_at, amount, import_amount) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('ssdd', $f['description'], $f['shipped_at'], $f['amount'], $f['import_amount']);
        $stmt->execute();
        header('Location: forsendelser.php?id=' . $db->insert_id);
        exit();
    }

    if ($action === 'save' && $id && !$errors) {
        $item_ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['items'] ?? [])))));
        $db->begin_transaction();
        $stmt = $db->prepare('UPDATE shipping SET description = ?, shipped_at = ?, amount = ?, import_amount = ? WHERE id = ?');
        $stmt->bind_param('ssddi', $f['description'], $f['shipped_at'], $f['amount'], $f['import_amount'], $id);
        $stmt->execute();
        $stmt = $db->prepare('UPDATE items SET shipment_id = NULL WHERE shipment_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        if ($item_ids) {
            // Only bags that are not in another package
            $in = implode(',', array_fill(0, count($item_ids), '?'));
            $stmt = $db->prepare("UPDATE items SET shipment_id = ? WHERE shipment_id IS NULL AND id IN ($in)");
            $stmt->bind_param('i' . str_repeat('i', count($item_ids)), $id, ...$item_ids);
            $stmt->execute();
        }
        $db->commit();
        header("Location: forsendelser.php?id=$id&saved=1");
        exit();
    }

    if ($action === 'delete' && $id) {
        // Bags in the package are kept; their shipment_id becomes NULL (foreign key)
        $stmt = $db->prepare('DELETE FROM shipping WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        header('Location: forsendelser.php');
        exit();
    }
}

// --- One package ---
if ($id) {
    $stmt = $db->prepare('SELECT * FROM shipping WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $pkg = $stmt->get_result()->fetch_assoc();
    if (!$pkg) { header('Location: forsendelser.php'); exit(); }
    if ($errors) $pkg = array_merge($pkg, $f);

    $stmt = $db->prepare("SELECT * FROM items_inventory WHERE shipment_id = ? OR shipment_id IS NULL
                          ORDER BY shipment_id IS NULL, status = 'solgt', sku DESC");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $members = array_filter($rows, fn($r) => (int)$r['shipment_id'] === $id);
    $buy_total = array_sum(array_column($members, 'buy_price'));

    page_header('Pakke #' . $id, 'forsendelser.php');
    ?>
        <section class="page-intro">
            <div class="section-header">
                <span><a href="forsendelser.php" class="muted">← Pakker</a></span>
                <h1>Pakke #<?= $id ?> · <?= h($pkg['description']) ?></h1>
            </div>
        </section>
        <?php if (isset($_GET['saved'])): ?><div class="notice">Gemt.</div><?php endif; ?>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

        <div class="stats" style="margin-bottom:20px;">
            <div class="stat"><span>Tasker</span><strong><?= count($members) ?></strong></div>
            <div class="stat"><span>Samlet købspris</span><strong><?= kr($buy_total) ?></strong></div>
            <div class="stat"><span>Fragt</span><strong><?= kr($pkg['amount']) ?></strong></div>
            <div class="stat"><span>Moms/told</span><strong><?= kr($pkg['import_amount']) ?></strong></div>
        </div>

        <form method="POST">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="fieldsets">
                <fieldset>
                    <legend>Pakke</legend>
                    <div class="field"><label for="f_desc">Beskrivelse</label><input id="f_desc" name="description" value="<?= h($pkg['description']) ?>" required></div>
                    <div class="field"><label for="f_date">Dato</label><input id="f_date" type="date" name="shipped_at" value="<?= h($pkg['shipped_at']) ?>"></div>
                    <div class="field"><label for="f_amount">Fragt (DKK)</label><input id="f_amount" type="number" step="0.01" min="0" name="amount" value="<?= h($pkg['amount']) ?>"></div>
                    <div class="field"><label for="f_import">Moms/told (DKK)</label><input id="f_import" type="number" step="0.01" min="0" name="import_amount" value="<?= h($pkg['import_amount']) ?>"></div>
                </fieldset>
            </div>

            <h2>Tasker i pakken</h2>
            <p class="muted">Fragt og moms/told fordeles efter købspris. Tasker i en anden pakke vises ikke her; flyt dem fra varens egen side.</p>
            <div class="table-wrap">
            <table>
                <tr><th></th><th>SKU</th><th>Brand</th><th>Model</th><th>Status</th><th class="num">Købspris</th><th class="num">Andel fragt</th><th class="num">Andel moms/told</th></tr>
                <?php foreach ($rows as $r): $in = (int)$r['shipment_id'] === $id; ?>
                <tr>
                    <td><input type="checkbox" name="items[]" value="<?= $r['id'] ?>" <?= $in ? 'checked' : '' ?>></td>
                    <td><a class="row-link" href="item.php?id=<?= $r['id'] ?>"><?= h($r['sku']) ?></a></td>
                    <td><?= h($r['brand']) ?></td>
                    <td><?= h($r['type']) ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td class="num"><?= kr($r['buy_price']) ?></td>
                    <td class="num"><?= $in ? kr($r['shipping_share'], 2) : '' ?></td>
                    <td class="num"><?= $in ? kr($r['import_share'], 2) : '' ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <div class="actions"><button type="submit" class="btn btn-primary">Gem pakke</button></div>
        </form>

        <form method="POST" style="margin-top:40px;" onsubmit="return confirm('Slet pakken? Taskerne bliver liggende, men uden fragt og moms fra pakken.');">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn-danger">Slet pakke</button>
        </form>
    <?php
    page_footer();
    exit();
}

// --- List of packages ---
$packages = $db->query('SELECT s.*, COUNT(i.id) AS n, COALESCE(SUM(i.buy_price), 0) AS buy
                        FROM shipping s LEFT JOIN items i ON i.shipment_id = s.id
                        GROUP BY s.id ORDER BY COALESCE(s.shipped_at, DATE(s.created_at)) DESC, s.id DESC')->fetch_all(MYSQLI_ASSOC);
$f = $f ?? ['description' => '', 'shipped_at' => date('Y-m-d'), 'amount' => '', 'import_amount' => ''];

page_header('Pakker', 'forsendelser.php');
?>
        <section class="page-intro">
            <div class="section-header">
                <span>Inventory</span>
                <h1>Pakker</h1>
                <p>En pakke samler tasker, der blev sendt hjem sammen. Fragt og moms/told fordeles på taskerne efter købspris.</p>
            </div>
        </section>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

        <div class="table-wrap">
        <table>
            <tr><th>#</th><th>Beskrivelse</th><th>Dato</th><th class="num">Tasker</th><th class="num">Købspris</th><th class="num">Fragt</th><th class="num">Moms/told</th></tr>
            <?php foreach ($packages as $s): ?>
            <tr>
                <td><a class="row-link" href="?id=<?= $s['id'] ?>">#<?= $s['id'] ?></a></td>
                <td><?= h($s['description']) ?></td>
                <td><?= date_dk($s['shipped_at']) ?></td>
                <td class="num"><?= $s['n'] ?></td>
                <td class="num"><?= kr($s['buy']) ?></td>
                <td class="num"><?= kr($s['amount']) ?></td>
                <td class="num"><?= kr($s['import_amount']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>

        <h2>Ny pakke</h2>
        <form method="POST" style="max-width:420px;">
            <input type="hidden" name="action" value="create">
            <div class="field"><label for="n_desc">Beskrivelse</label><input id="n_desc" name="description" value="<?= h($f['description']) ?>" placeholder="Marketplace pakke 12/11" required></div>
            <div class="field"><label for="n_date">Dato</label><input id="n_date" type="date" name="shipped_at" value="<?= h($f['shipped_at']) ?>"></div>
            <div class="field"><label for="n_amount">Fragt (DKK)</label><input id="n_amount" type="number" step="0.01" min="0" name="amount" value="<?= h($f['amount']) ?>"></div>
            <div class="field"><label for="n_import">Moms/told (DKK)</label><input id="n_import" type="number" step="0.01" min="0" name="import_amount" value="<?= h($f['import_amount']) ?>"></div>
            <div class="actions"><button type="submit" class="btn btn-primary">Opret og vælg tasker</button></div>
        </form>
<?php page_footer();
