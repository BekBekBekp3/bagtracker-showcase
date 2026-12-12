<?php
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/snipe_store.php';

// Exchange rate: DKK per 100 JPY, remembered in a cookie
$rate_cookie = (float)str_replace(',', '.', (string)($_COOKIE['jpy_rate'] ?? ''));
$default_rate = $rate_cookie > 0 ? $rate_cookie : 4.4;

// Opened from the snipe list ("Vundet → lager")
$snipe_code = preg_match('/^[a-z0-9]{1,40}$/i', (string)($_REQUEST['snipe'] ?? '')) ? (string)$_REQUEST['snipe'] : '';
$snipe_item = null;
if ($snipe_code !== '') {
    foreach (snipe_read() as $it) {
        if (($it['item_code'] ?? null) === $snipe_code) { $snipe_item = $it; break; }
    }
}

$errors = [];
$form = [
    'brand' => '',
    'type' => $snipe_item ? mb_substr((string)($snipe_item['title'] ?? ''), 0, 100) : '',
    'price_jpy' => $snipe_item['bid_placed'] ?? '',
    'rate' => $default_rate,
    'buy_price' => '',
    'purchased_at' => date('Y-m-d'),
    'status' => $snipe_item ? 'på_vej' : 'købt',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'brand' => in_str('brand'),
        'type' => in_str('type'),
        'price_jpy' => in_str('price_jpy'),
        'rate' => in_money('rate'),
        'buy_price' => in_money('buy_price'),
        'purchased_at' => in_date('purchased_at') ?? date('Y-m-d'),
        'status' => in_str('status'),
    ];
    if ($form['brand'] === '') $errors[] = 'Brand mangler.';
    if ($form['type'] === '') $errors[] = 'Model mangler.';
    if (mb_strlen($form['brand']) > 100 || mb_strlen($form['type']) > 100) $errors[] = 'Brand og model må højst være 100 tegn.';
    if (!in_array($form['status'], ['købt', 'på_vej', 'modtaget'], true)) $errors[] = 'Ugyldig status.';

    if (!$errors) {
        if ($form['rate'] > 0) setcookie('jpy_rate', (string)$form['rate'], time() + 365 * 86400, '/');

        $stmt = $db->prepare('INSERT INTO items (sku, brand, type, status, purchased_at, buy_price) VALUES (?, ?, ?, ?, ?, ?)');
        // Retry if two items get the same SKU at once (unique key)
        for ($try = 0; ; $try++) {
            $sku = next_sku($db);
            $stmt->bind_param('sssssd', $sku, $form['brand'], $form['type'], $form['status'], $form['purchased_at'], $form['buy_price']);
            try {
                $stmt->execute();
                break;
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() !== 1062 || $try >= 2) throw $e;
            }
        }
        $new_id = $db->insert_id;

        // Mark the snipe list item, so it is not added twice
        if ($snipe_item) {
            snipe_update(function (array $list) use ($snipe_code, $sku) {
                foreach ($list as $i => $it) {
                    if (($it['item_code'] ?? null) === $snipe_code) $list[$i]['inventory_sku'] = $sku;
                }
                return $list;
            });
        }

        header('Location: item.php?id=' . $new_id . '&saved=1');
        exit();
    }
}

page_header('Add item', 'add-items.php');
?>
        <section class="page-intro">
            <div class="section-header">
                <span>Inventory</span>
                <h1>Ny vare</h1>
                <p>Næste SKU: <strong><?= h(next_sku($db)) ?></strong>. Resten (pakke, auth, salg) udfyldes på varens side bagefter.</p>
            </div>
        </section>
        <?php if ($snipe_item): ?>
            <div class="notice">
                Fra snipe-listen: <a href="https://marketplace.example/item?itemCode=<?= urlencode($snipe_code) ?>" target="_blank" rel="noopener" style="color:inherit;"><?= h($snipe_item['title'] ?? $snipe_code) ?></a>
                <?php if (!empty($snipe_item['inventory_sku'])): ?><br><strong>Allerede oprettet som <?= h($snipe_item['inventory_sku']) ?>.</strong><?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
        <form method="POST" style="max-width:420px;">
            <?php if ($snipe_item): ?><input type="hidden" name="snipe" value="<?= h($snipe_code) ?>"><?php endif; ?>
            <div class="field"><label for="f_brand">Brand</label><input id="f_brand" name="brand" value="<?= h($form['brand']) ?>" placeholder="Louis Vuitton" maxlength="100" required></div>
            <div class="field"><label for="f_type">Model</label><input id="f_type" name="type" value="<?= h($form['type']) ?>" placeholder="Speedy 30" maxlength="100" required></div>
            <div style="display:flex; gap:12px;">
                <div class="field" style="flex:1;"><label for="f_jpy">Pris i JPY (valgfri)</label><input id="f_jpy" name="price_jpy" type="number" step="1" min="0" value="<?= h($form['price_jpy']) ?>"></div>
                <div class="field" style="flex:1;"><label for="f_rate">Kurs (kr pr. 100 JPY)</label><input id="f_rate" name="rate" type="number" step="0.0001" min="0" value="<?= h($form['rate']) ?>"></div>
            </div>
            <div class="field"><label for="f_buy">Købspris (DKK)</label><input id="f_buy" name="buy_price" type="number" step="0.01" min="0" value="<?= h($form['buy_price']) ?>" required><small class="muted">Udfyldes automatisk fra JPY × kurs. Læg Marketplaces gebyrer til, hvis de skal med.</small></div>
            <div class="field"><label for="f_date">Købt</label><input id="f_date" name="purchased_at" type="date" value="<?= h($form['purchased_at']) ?>"></div>
            <div class="field">
                <label for="f_status">Status</label>
                <select id="f_status" name="status">
                    <?php foreach (['købt', 'på_vej', 'modtaget'] as $s): ?>
                    <option value="<?= h($s) ?>" <?= $form['status'] === $s ? 'selected' : '' ?>><?= h(STATUSES[$s]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="actions"><button type="submit" class="btn btn-primary">Gem vare</button></div>
        </form>
        <script>
            (function () {
                const jpy = document.getElementById('f_jpy'), rate = document.getElementById('f_rate'), dkk = document.getElementById('f_buy');
                function calc() {
                    const j = parseFloat(jpy.value), r = parseFloat(rate.value);
                    if (j > 0 && r > 0) dkk.value = (j * r / 100).toFixed(2);
                }
                jpy.addEventListener('input', calc);
                rate.addEventListener('input', calc);
                if (!dkk.value) calc();
            })();
        </script>
<?php page_footer();
