<?php
// Set platform, platform fee and sale shipping on many sold bags at once.
require_once __DIR__ . '/lib.php';

$notice = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
    $platform = in_str('platform');
    $fee = in_str('fee');
    $fee_mode = in_str('fee_mode') === 'pct' ? 'pct' : 'kr';
    $ship = in_str('ship');

    if (!$ids) $errors[] = 'Vælg mindst én vare.';
    if ($platform !== '' && !isset(PLATFORMS[$platform])) $errors[] = 'Ugyldig platform.';
    if ($platform === '' && $fee === '' && $ship === '') $errors[] = 'Udfyld mindst ét felt.';

    if (!$errors) {
        $set = [];
        $types = '';
        $params = [];
        if ($platform !== '') { $set[] = 'platform = ?'; $types .= 's'; $params[] = $platform; }
        if ($fee !== '') {
            $v = in_money('fee');
            if ($fee_mode === 'pct') {
                $set[] = 'platform_fee = ROUND(COALESCE(sell_price, 0) * ? / 100, 2)';
            } else {
                $set[] = 'platform_fee = ?';
            }
            $types .= 'd';
            $params[] = $v;
        }
        if ($ship !== '') { $set[] = 'sale_shipping_cost = ?'; $types .= 'd'; $params[] = in_money('ship'); }

        $sql = 'UPDATE items SET ' . implode(', ', $set) . ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $stmt = $db->prepare($sql);
        $stmt->bind_param($types . str_repeat('i', count($ids)), ...array_merge($params, $ids));
        $stmt->execute();
        header('Location: bulk.php?vis=' . urlencode($_GET['vis'] ?? 'mangler') . '&saved=' . $stmt->affected_rows);
        exit();
    }
}
if (isset($_GET['saved'])) $notice = (int)$_GET['saved'] . ' varer opdateret.';

$vis = ($_GET['vis'] ?? 'mangler') === 'alle' ? 'alle' : 'mangler';
$q = trim($_GET['q'] ?? '');
$where = ["status = 'solgt'"];
$params = [];
if ($vis === 'mangler') $where[] = 'platform IS NULL';
if ($q !== '') {
    $where[] = '(sku LIKE ? OR brand LIKE ? OR type LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
$stmt = $db->prepare('SELECT * FROM items_inventory WHERE ' . implode(' AND ', $where) . ' ORDER BY sell_date DESC, sku DESC');
if ($params) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$missing = (int)$db->query("SELECT COUNT(*) AS n FROM items WHERE status = 'solgt' AND platform IS NULL")->fetch_assoc()['n'];

page_header('Ret flere', 'bulk.php');
?>
        <section class="page-intro">
            <div class="section-header">
                <span>Inventory</span>
                <h1>Ret flere solgte</h1>
                <p>Sæt platform, gebyr og fragt til køber på mange solgte tasker på én gang. Tomme felter ændres ikke. <?= $missing ?> solgte mangler platform.</p>
            </div>
        </section>
        <?php if ($notice): ?><div class="notice"><?= h($notice) ?></div><?php endif; ?>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

        <form method="GET" class="toolbar">
            <select name="vis" onchange="this.form.submit()">
                <option value="mangler" <?= $vis === 'mangler' ? 'selected' : '' ?>>Kun dem uden platform</option>
                <option value="alle" <?= $vis === 'alle' ? 'selected' : '' ?>>Alle solgte</option>
            </select>
            <input type="search" name="q" value="<?= h($q) ?>" placeholder="Søg SKU, brand, model">
            <button type="submit" class="btn btn-primary">Søg</button>
            <span class="muted"><?= count($rows) ?> varer</span>
        </form>

        <form method="POST" action="bulk.php?vis=<?= h($vis) ?>" id="bulk" onsubmit="return confirmBulk();">
            <div class="toolbar" style="background:#1e1e1e; border:1px solid #333; border-radius:8px; padding:12px;">
                <select name="platform">
                    <option value="">Platform: uændret</option>
                    <?php foreach (PLATFORMS as $k => $label): ?><option value="<?= h($k) ?>"><?= h($label) ?></option><?php endforeach; ?>
                </select>
                <input name="fee" type="number" step="0.01" min="0" placeholder="Gebyr" style="width:100px;">
                <select name="fee_mode">
                    <option value="kr">kr pr. vare</option>
                    <option value="pct">% af salgspris</option>
                </select>
                <input name="ship" type="number" step="0.01" min="0" placeholder="Fragt til køber (kr)" style="width:170px;">
                <button type="submit" id="bulk-btn" class="btn btn-primary" disabled>Gem på valgte (0)</button>
            </div>

            <div class="table-wrap">
            <table>
                <tr>
                    <th style="width:30px;"><input type="checkbox" id="select-all" title="Vælg alle"></th>
                    <th>SKU</th><th>Brand</th><th>Model</th><th>Solgt</th><th class="num">Salgspris</th><th>Platform</th><th class="num">Gebyr</th><th class="num">Fragt</th><th class="num">Avance</th>
                </tr>
                <?php foreach ($rows as $r): $p = profit($r); ?>
                <tr>
                    <td><input type="checkbox" class="row-check" name="ids[]" value="<?= $r['id'] ?>"></td>
                    <td><a class="row-link" href="item.php?id=<?= $r['id'] ?>"><?= h($r['sku']) ?></a></td>
                    <td><?= h($r['brand']) ?></td>
                    <td><?= h($r['type']) ?></td>
                    <td><?= date_dk($r['sell_date']) ?></td>
                    <td class="num"><?= kr($r['sell_price']) ?></td>
                    <td><?= h(PLATFORMS[$r['platform']] ?? '–') ?></td>
                    <td class="num"><?= kr($r['platform_fee']) ?></td>
                    <td class="num"><?= kr($r['sale_shipping_cost']) ?></td>
                    <td class="num <?= $p === null ? '' : ($p >= 0 ? 'pos' : 'neg') ?>"><?= signed_kr($p) ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
        </form>

        <script>
            (function () {
                const all = document.getElementById('select-all');
                const btn = document.getElementById('bulk-btn');
                const rows = () => Array.from(document.querySelectorAll('.row-check'));
                function update() {
                    const n = rows().filter(c => c.checked).length;
                    btn.textContent = 'Gem på valgte (' + n + ')';
                    btn.disabled = n === 0;
                    all.checked = n > 0 && n === rows().length;
                    all.indeterminate = n > 0 && n < rows().length;
                }
                all.addEventListener('change', () => { rows().forEach(c => c.checked = all.checked); update(); });
                rows().forEach(c => c.addEventListener('change', update));
                window.confirmBulk = () => {
                    const n = rows().filter(c => c.checked).length;
                    return n > 0 && confirm('Opdatér ' + n + ' varer?');
                };
                update();
            })();
        </script>
<?php page_footer();
