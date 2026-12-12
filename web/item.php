<?php
require_once __DIR__ . '/lib.php';

function load_item(mysqli $db, int $id): ?array {
    $stmt = $db->prepare('SELECT * FROM items_inventory WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$item = load_item($db, $id);
if (!$item) {
    http_response_code(404);
    page_header('Vare ikke fundet', 'items.php');
    echo '<p>Varen findes ikke. <a href="items.php">Tilbage til lageret</a></p>';
    page_footer();
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $stmt = $db->prepare('DELETE FROM items WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        header('Location: items.php');
        exit();
    }

    if ($action === 'save') {
        $form = [
            'brand' => in_str('brand'),
            'type' => in_str('type'),
            'status' => in_str('status'),
            'purchased_at' => in_date('purchased_at'),
            'received_at' => in_date('received_at'),
            'listed_at' => in_date('listed_at'),
            'sell_date' => in_date('sell_date'),
            'buy_price' => in_money('buy_price'),
            'shipment_id' => in_str('shipment_id') === '' ? null : (int)in_str('shipment_id'),
            'auth_cost' => in_money('auth_cost'),
            'other_cost' => in_money('other_cost'),
            'sell_price' => in_money_or_null('sell_price'),
            'platform' => in_str('platform') === '' ? null : in_str('platform'),
            'platform_fee' => in_money('platform_fee'),
            'sale_shipping_cost' => in_money('sale_shipping_cost'),
            'auth_provider' => in_str('auth_provider') === '' ? null : in_str('auth_provider'),
            'auth_certificate_url' => in_str('auth_certificate_url') === '' ? null : in_str('auth_certificate_url'),
        ];

        if ($form['brand'] === '') $errors[] = 'Brand mangler.';
        if ($form['type'] === '') $errors[] = 'Model mangler.';
        if (!isset(STATUSES[$form['status']])) $errors[] = 'Ugyldig status.';
        if ($form['platform'] !== null && !isset(PLATFORMS[$form['platform']])) $errors[] = 'Ugyldig platform.';
        if ($form['auth_certificate_url'] !== null
            && !preg_match('~^https?://~i', $form['auth_certificate_url'])) {
            $errors[] = 'Certifikat-link skal starte med http:// eller https://';
        }
        if ($form['shipment_id'] !== null) {
            $stmt = $db->prepare('SELECT 1 FROM shipping WHERE id = ?');
            $stmt->bind_param('i', $form['shipment_id']);
            $stmt->execute();
            if (!$stmt->get_result()->fetch_row()) $errors[] = 'Pakken findes ikke.';
        }

        // Fill in today's date when the status is set and its date is empty
        $today = date('Y-m-d');
        if ($form['status'] === 'modtaget' && !$form['received_at']) $form['received_at'] = $today;
        if ($form['status'] === 'listet' && !$form['listed_at']) $form['listed_at'] = $today;
        if ($form['status'] === 'solgt') {
            if (!$form['sell_date']) $form['sell_date'] = $today;
            if ($form['sell_price'] === null) $errors[] = 'Salgspris mangler for en solgt vare.';
        }

        if (!$errors) {
            $stmt = $db->prepare('UPDATE items SET brand = ?, type = ?, status = ?, purchased_at = ?, received_at = ?,
                listed_at = ?, sell_date = ?, buy_price = ?, shipment_id = ?, auth_cost = ?, other_cost = ?,
                sell_price = ?, platform = ?, platform_fee = ?, sale_shipping_cost = ?, auth_provider = ?,
                auth_certificate_url = ? WHERE id = ?');
            $stmt->bind_param('sssssssdidddsddssi',
                $form['brand'], $form['type'], $form['status'], $form['purchased_at'], $form['received_at'],
                $form['listed_at'], $form['sell_date'], $form['buy_price'], $form['shipment_id'], $form['auth_cost'],
                $form['other_cost'], $form['sell_price'], $form['platform'], $form['platform_fee'],
                $form['sale_shipping_cost'], $form['auth_provider'], $form['auth_certificate_url'], $id);
            $stmt->execute();
            // Sold: the listing on the platform it sold on is marked sold
            if ($form['status'] === 'solgt' && $form['platform'] !== null) {
                $stmt = $db->prepare("UPDATE item_listings SET status = 'solgt', removed_at = COALESCE(removed_at, ?)
                    WHERE item_id = ? AND platform = ? AND status = 'aktiv'");
                $stmt->bind_param('sis', $form['sell_date'], $id, $form['platform']);
                $stmt->execute();
            }
            header("Location: item.php?id=$id&saved=1");
            exit();
        }
        // Show the form again with what was typed
        $item = array_merge($item, $form);
    }
}

// Listings, for the "listed on" box and the warning when sold
$listings = $db->query("SELECT * FROM item_listings WHERE item_id = $id AND status = 'aktiv' ORDER BY listed_at")->fetch_all(MYSQLI_ASSOC);
$photo_count = (int)$db->query("SELECT COUNT(*) FROM item_photos WHERE item_id = $id")->fetch_row()[0];
$has_text = (bool)$db->query("SELECT 1 FROM item_listing WHERE item_id = $id AND title <> ''")->fetch_row();

$shipments = $db->query('SELECT id, description, shipped_at FROM shipping ORDER BY COALESCE(shipped_at, created_at) DESC')->fetch_all(MYSQLI_ASSOC);
$p = profit($item);

function field(string $label, string $name, $value, string $type = 'text', string $extra = ''): void {
    $attrs = $type === 'number' ? ' step="0.01" min="0"' : '';
    echo '<div class="field"><label for="f_' . $name . '">' . h($label) . '</label>'
       . '<input id="f_' . $name . '" type="' . $type . '" name="' . $name . '" value="' . h($value) . '"' . $attrs . ' ' . $extra . '></div>';
}

page_header($item['sku'], 'items.php');
?>
        <section class="page-intro">
            <div class="section-header">
                <span><a href="items.php" class="muted">← Lager</a></span>
                <h1><?= h($item['sku']) ?> · <?= h($item['brand']) ?> <?= h($item['type']) ?></h1>
            </div>
        </section>

        <?php if (isset($_GET['saved'])): ?><div class="notice">Gemt.</div><?php endif; ?>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

        <div class="stats" style="margin-bottom:20px;">
            <div class="stat"><span>Status</span><strong><?= status_badge($item['status']) ?></strong></div>
            <div class="stat"><span>Kostpris</span><strong><?= kr($item['cost_price']) ?></strong></div>
            <div class="stat"><span>Avance</span><strong class="<?= $p === null ? '' : ($p >= 0 ? 'pos' : 'neg') ?>"><?= signed_kr($p) ?></strong><small><?= pct(profit_pct($item)) ?></small></div>
            <div class="stat"><span>Dage på lager</span><strong><?= $item['days_in_stock'] ?? '–' ?></strong></div>
        </div>

        <?php if ($item['status'] === 'solgt' && $listings): ?>
        <div class="error-box">
            <strong>Solgt, men stadig listet. Husk at fjerne annoncen på:</strong>
            <ul style="margin:8px 0 0 18px; padding:0;">
                <?php foreach ($listings as $l): ?>
                <li><?= h(PLATFORMS[$l['platform']]) ?><?php if ($l['url']): ?> – <a href="<?= h($l['url']) ?>" target="_blank" rel="noopener" style="color:inherit;">åbn annoncen ↗</a><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
            <p style="margin:8px 0 0;">Markér dem som fjernet på <a href="annonce.php?id=<?= $id ?>#listet" style="color:inherit;">annonce-siden</a>.</p>
        </div>
        <?php endif; ?>

        <div class="toolbar" style="background:#1e1e1e; border:1px solid #333; border-radius:8px; padding:12px; margin-bottom:20px;">
            <strong>Annonce</strong>
            <span class="muted"><?= $has_text ? 'Tekst skrevet' : 'Ingen tekst' ?> · <?= $photo_count ?> billeder</span>
            <span><?php foreach ($listings as $l): ?><span class="badge badge-listet" style="margin-right:4px;"><?= h(PLATFORMS[$l['platform']]) ?></span><?php endforeach; ?></span>
            <a href="annonce.php?id=<?= $id ?>" class="btn btn-primary btn-sm" style="margin-left:auto;">Åbn annonce</a>
        </div>

        <form method="POST">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="fieldsets">
                <fieldset>
                    <legend>Vare</legend>
                    <div class="field"><label>SKU</label><div class="readonly"><?= h($item['sku']) ?></div></div>
                    <?php field('Brand', 'brand', $item['brand'], 'text', 'required'); ?>
                    <?php field('Model', 'type', $item['type'], 'text', 'required'); ?>
                    <div class="field">
                        <label for="f_status">Status</label>
                        <select id="f_status" name="status">
                            <?php foreach (STATUSES as $key => $label): ?>
                            <option value="<?= h($key) ?>" <?= $item['status'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Datoer</legend>
                    <?php field('Købt', 'purchased_at', $item['purchased_at'], 'date'); ?>
                    <?php field('Modtaget', 'received_at', $item['received_at'], 'date'); ?>
                    <?php field('Listet', 'listed_at', $item['listed_at'], 'date'); ?>
                    <?php field('Solgt', 'sell_date', $item['sell_date'], 'date'); ?>
                </fieldset>

                <fieldset>
                    <legend>Omkostninger (DKK)</legend>
                    <?php field('Købspris', 'buy_price', $item['buy_price'], 'number', 'required'); ?>
                    <div class="field">
                        <label for="f_shipment">Pakke (fragt og moms/told)</label>
                        <select id="f_shipment" name="shipment_id">
                            <option value="">Ingen pakke</option>
                            <?php foreach ($shipments as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= (int)$item['shipment_id'] === (int)$s['id'] ? 'selected' : '' ?>>#<?= $s['id'] ?> <?= h($s['description']) ?> (<?= date_dk($s['shipped_at']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label>Andel af fragt</label><div class="readonly"><?= kr($item['shipping_share'], 2) ?></div></div>
                    <div class="field"><label>Andel af importmoms/told</label><div class="readonly"><?= kr($item['import_share'], 2) ?></div></div>
                    <?php field('Auth-omkostning', 'auth_cost', $item['auth_cost'], 'number'); ?>
                    <?php field('Andre omkostninger', 'other_cost', $item['other_cost'], 'number'); ?>
                </fieldset>

                <fieldset>
                    <legend>Salg</legend>
                    <?php field('Salgspris', 'sell_price', $item['sell_price'], 'number'); ?>
                    <div class="field">
                        <label for="f_platform">Platform</label>
                        <select id="f_platform" name="platform">
                            <option value="">–</option>
                            <?php foreach (PLATFORMS as $key => $label): ?>
                            <option value="<?= h($key) ?>" <?= $item['platform'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php field('Platformgebyr', 'platform_fee', $item['platform_fee'], 'number'); ?>
                    <?php field('Fragt til køber', 'sale_shipping_cost', $item['sale_shipping_cost'], 'number'); ?>
                </fieldset>

                <fieldset>
                    <legend>Autentificering</legend>
                    <?php field('Udbyder', 'auth_provider', $item['auth_provider'], 'text', 'placeholder="fx Entrupy"'); ?>
                    <?php field('Certifikat-link', 'auth_certificate_url', $item['auth_certificate_url'], 'url', 'placeholder="https://..."'); ?>
                    <?php if ($item['auth_certificate_url'] && preg_match('~^https?://~i', $item['auth_certificate_url'])): ?>
                    <a href="<?= h($item['auth_certificate_url']) ?>" target="_blank" rel="noopener" class="row-link">Åbn certifikat ↗</a>
                    <?php endif; ?>
                </fieldset>
            </div>
            <div class="actions">
                <button type="submit" class="btn btn-primary">Gem</button>
                <a href="items.php" class="muted">Annuller</a>
            </div>
        </form>

        <form method="POST" style="margin-top:40px;" onsubmit="return confirm('Slet <?= h($item['sku']) ?> permanent?');">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn-danger">Slet vare</button>
        </form>
<?php page_footer();
