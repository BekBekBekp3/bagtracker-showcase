<?php
// New listings since you last looked, at prices you pay (not what you sell for).
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/models_lib.php';

const TABS = ['modeller' => 'Modeller', 'oevrige' => 'Øvrige', 'auktioner' => 'Auktioner'];
const BATCH = 300;       // oldest first, so nothing is skipped when a batch is marked as seen
const NOT_BAGS = ['Moncler', 'Canada Goose'];

$tab = isset(TABS[$_GET['fane'] ?? '']) ? $_GET['fane'] : 'modeller';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'hide' || $action === 'unhide') {
        $k = substr(in_str('k'), 0, 50);
        if ($k === '') { http_response_code(400); exit(); }
        $stmt = $db->prepare($action === 'hide' ? 'INSERT IGNORE INTO nye_hidden (k) VALUES (?)' : 'DELETE FROM nye_hidden WHERE k = ?');
        $stmt->bind_param('s', $k);
        $stmt->execute();
        http_response_code(204);
        exit();
    }
    if ($action === 'seen') {
        $until = DateTime::createFromFormat('Y-m-d H:i:s', in_str('until'));
        if ($until) {
            $u = $until->format('Y-m-d H:i:s');
            // Never backwards (an old open tab), never into the future
            $stmt = $db->prepare('INSERT INTO nye_seen (tab, seen_until) VALUES (?, LEAST(?, NOW()))
                ON DUPLICATE KEY UPDATE seen_until = GREATEST(seen_until, VALUES(seen_until))');
            $stmt->bind_param('ss', $tab, $u);
            $stmt->execute();
        }
    }
    if ($action === 'limits') {
        foreach ((array)($_POST['max'] ?? []) as $brand => $v) {
            if (!isset(BRAND_ALIASES[$brand])) continue;
            $v = trim((string)$v);
            if ($v === '') {
                $stmt = $db->prepare('DELETE FROM nye_limits WHERE brand = ?');
                $stmt->bind_param('s', $brand);
            } else {
                $n = max(0, round((float)str_replace(',', '.', $v), 2));
                $stmt = $db->prepare('INSERT INTO nye_limits (brand, max_dkk) VALUES (?, ?) ON DUPLICATE KEY UPDATE max_dkk = VALUES(max_dkk)');
                $stmt->bind_param('sd', $brand, $n);
            }
            $stmt->execute();
        }
    }
    header('Location: nye.php?fane=' . $tab);
    exit();
}

page_header('Nye', 'nye.php');
try {
    $seen = array_column($db->query('SELECT tab, seen_until FROM nye_seen')->fetch_all(MYSQLI_ASSOC), 'seen_until', 'tab');
} catch (mysqli_sql_exception $e) {
    if ($e->getCode() !== 1146) throw $e;
    echo '<div class="error-box">Migration 008 er ikke kørt endnu.</div>';
    page_footer();
    exit();
}
$hidden = array_flip(array_column($db->query('SELECT k FROM nye_hidden')->fetch_all(MYSQLI_ASSOC), 'k'));
$own_limit = array_column($db->query('SELECT brand, max_dkk FROM nye_limits')->fetch_all(MYSQLI_ASSOC), 'max_dkk', 'brand');

// Price limit per brand in DKK: yours, else the most you have paid for one of its bags
$paid = [];
foreach ($db->query("SELECT brand, MAX(buy_price) AS m FROM items WHERE type NOT LIKE '%wallet%' AND type NOT LIKE '%pouch%'
        AND type NOT IN ('Belt', 'Shirt') GROUP BY brand") as $r) {
    foreach (array_keys(BRAND_ALIASES) as $b) if (strcasecmp($b, trim($r['brand'])) === 0) $paid[$b] = max($paid[$b] ?? 0, (float)$r['m']);
}
$rate = cost_params($db)['rate'];
$limit = [];
foreach (array_diff(array_keys(BRAND_ALIASES), NOT_BAGS) as $b) {
    $dkk = isset($own_limit[$b]) ? (float)$own_limit[$b] : ($paid[$b] ?? 0);
    if ($dkk > 0) $limit[$b] = (int)(ceil($dkk / $rate / 100) * 100);
}

// The database's clock, as the scraper's times. One minute back: the scraper stamps a listing a moment before it saves it.
[$now, $first] = $db->query('SELECT NOW() - INTERVAL 1 MINUTE, NOW() - INTERVAL 1 DAY')->fetch_row();
$from = [];
foreach (TABS as $t => $_) $from[$t] = $seen[$t] ?? $first;
$since = min($from);

$models = load_models($db);
$idx = by_brand($models);
$targets = target_rows($db);
$rows = ['modeller' => [], 'oevrige' => [], 'auktioner' => []];

$add = function (array $r) use (&$rows, $models, $idx, $limit, $hidden, $from, $now) {
    if (!empty($r['gone']) || $r['found'] > $now) return;
    $p = yen_int($r['price_jpy']);
    $t = norm((string)$r['title']);
    $brand = brand_of($t);
    if (!$p || !isset($limit[$brand ?? '']) || $p > $limit[$brand] || is_junk($t)) return;
    $mid = model_for($t, $brand, $idx, $models);
    $auc = is_auction((string)$r['url']);
    $left = $auc ? seconds_left($r['time_left']) : null;
    if (!is_open($left)) return;
    $name = $mid === null ? '' : $models[$mid]['name'];
    $named = $mid !== null && !preg_match('/^(Taske|Skuldertaske|Dunjakke|Nylon)/', $name);
    $tab = $auc ? 'auktioner' : ($named ? 'modeller' : 'oevrige');
    if ($r['found'] <= $from[$tab]) return;
    $k = $auc ? (string)$r['id'] : dup_key($r);
    if (isset($hidden[$k])) return;
    $x = compact('p', 'left', 'auc', 'k') + ['n' => 1, 'first' => $r['found'], 'found' => $r['found'], 'title' => $r['title'], 'url' => $r['url'],
        'image' => $r['image'], 'bids' => (int)($r['bids'] ?? 0), 'checked' => $r['checked'] ?? null, 'group' => $brand . ($name !== '' ? ' ' . $name : ', uden model')];
    $old = $rows[$tab][$k] ?? null;
    if ($old) { // same title and price: one card, showing the newest
        $x = ['n' => $old['n'] + 1, 'first' => min($old['first'], $x['first'])] + ($old['found'] > $x['found'] ? $old : $x);
    }
    $rows[$tab][$k] = $x;
};

// A listing is new from the first time any search saw it
// Streamed: after a week without "set" it is 70,000 rows
$res = $db->query("SELECT id, title, price_jpy, url, image, bids, time_left, found FROM scraper_items WHERE found > '"
    . $db->real_escape_string($since) . "'", MYSQLI_USE_RESULT);
while ($r = $res->fetch_assoc()) {
    if (isset($targets[$r['id']])) {
        $t = $targets[$r['id']];
        unset($targets[$r['id']]);
        $t['found'] = $t['found'] === '' ? $r['found'] : min($t['found'], $r['found']);
        $r = $t;
    }
    $add($r);
}
$res->free();
$left_over = array_filter($targets, fn($t) => $t['found'] !== '' && $t['found'] > $since);
if ($left_over) { // new in a targeted search, unless the ordinary searches saw it earlier
    $ids = array_map('strval', array_keys($left_over));
    $stmt = $db->prepare('SELECT id FROM scraper_items WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $stmt->bind_param(str_repeat('s', count($ids)), ...$ids);
    $stmt->execute();
    foreach ($stmt->get_result() as $r) unset($left_over[$r['id']]);
    foreach ($left_over as $r) $add($r);
}

$count = array_map('count', $rows);
$list = array_values($rows[$tab]);
usort($list, fn($a, $b) => strcmp($a['first'], $b['first']));
$until = $now;
if (count($list) > BATCH) { // keep listings from the same second together
    $n = BATCH;
    while ($n < count($list) && $list[$n]['first'] === $list[$n - 1]['first']) $n++;
    if ($n < count($list)) $until = $list[$n - 1]['first'];
    $list = array_slice($list, 0, $n);
}
$groups = [];
foreach (array_reverse($list) as $x) $groups[$x['group']][] = $x;
ksort($groups);
$q = h('nye.php?fane=' . $tab);
$done_form = function (string $label) use ($q, $until) { ?>
    <form method="POST" action="<?= $q ?>" style="display:inline"><input type="hidden" name="action" value="seen"><input type="hidden" name="until" value="<?= h($until) ?>">
        <button type="submit" class="btn btn-primary btn-sm"><?= h($label) ?></button></form>
<?php };
$label = count($list) < $count[$tab] ? 'Set – vis de næste' : 'Alt er set';
?>
<style>
    .cards { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:12px; }
    .card-n { background:#1e1e1e; border:1px solid #333; border-radius:8px; overflow:hidden; display:flex; flex-direction:column; }
    .card-n a { color:#ddd; text-decoration:none; }
    .card-n img, .card-n .noimg { width:100%; aspect-ratio:1; object-fit:cover; display:block; background:#2a2a2a; }
    .card-n .t { padding:8px 10px; font-size:13px; line-height:1.35; flex:1; overflow-wrap:anywhere; }
    .card-n strong { display:block; font-size:15px; color:#fff; }
    .card-n button { background:none; border:0; border-top:1px solid #333; color:#aaa; padding:9px; cursor:pointer; font-size:13px; }
    .card-n.off > a { opacity:.25; }
    .tabs a { color:#ddd; text-decoration:none; padding:8px 12px; border:1px solid #333; border-radius:6px; }
    .tabs a.on { background:#f0ad4e; color:#111; border-color:#f0ad4e; }
</style>
<h1>Nye</h1>
<p class="muted">Nyt, siden du sidst trykkede "set", og højst det, du betaler. Intet forsvinder, før du trykker.</p>
<div class="toolbar tabs">
    <?php foreach (TABS as $t => $name): ?><a href="nye.php?fane=<?= $t ?>"<?= $t === $tab ? ' class="on"' : '' ?>><?= h($name) ?> (<?= $count[$t] ?>)</a><?php endforeach; ?>
</div>
<p class="muted">Siden <?= h(date('d/m H:i', strtotime($from[$tab]))) ?>.
    <?php if (count($list) < $count[$tab]): ?>Viser de <?= count($list) ?> ældste af <?= $count[$tab] ?>.<?php endif; ?>
    <?php if ($tab === 'auktioner'): ?><strong style="color:#f0ad4e">Buddet er fra, da auktionen blev fundet, medmindre der står "tjekket".</strong><?php endif; ?></p>
<?php if ($list): $done_form($label); endif; ?>
<?php if (!$list): ?><p>Intet nyt.</p><?php endif; ?>

<?php foreach ($groups as $g => $xs): ?>
<h2><?= h($g) ?> (<?= count($xs) ?>)</h2>
<div class="cards">
    <?php foreach ($xs as $x): ?>
    <div class="card-n">
        <a href="<?= str_starts_with((string)$x['url'], 'https://') ? h($x['url']) : '#' ?>" target="_blank" rel="noopener">
            <?php if (str_starts_with((string)$x['image'], 'https://')): ?><img src="<?= h($x['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><div class="noimg"></div><?php endif; ?>
            <div class="t"><strong><?= yen($x['p']) ?> <small class="muted"><?= kr($x['p'] * $rate) ?></small></strong>
                <?= h(mb_substr((string)$x['title'], 0, 70)) ?>
                <div class="muted"><?php if ($x['auc']): ?><?= $x['left'] === null ? 'auktion' : ($x['left'] < 86400 ? intdiv($x['left'], 3600) . ' t ' . intdiv($x['left'] % 3600, 60) . ' m' : intdiv($x['left'], 86400) . ' dage') ?> · <?= $x['bids'] ?> bud<?= $x['checked'] ? ' · tjekket ' . h(date('H:i', strtotime($x['checked']))) : '' ?><?php else: ?><?= h(date('d/m H:i', strtotime($x['found']))) ?><?php endif; ?></div>
                <?php if ($x['n'] > 1): ?><div style="color:#f0ad4e">× <?= $x['n'] ?> med samme titel og pris, måske svindel</div><?php endif; ?></div>
        </a>
        <button type="button" data-k="<?= h($x['k']) ?>">Ikke interesseret</button>
    </div>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>
<?php if ($list): ?><div class="actions"><?php $done_form($label); ?></div><?php endif; ?>

<details style="margin-top:32px;">
    <summary style="cursor:pointer;color:#f0ad4e;">Højeste pris pr. brand</summary>
    <p class="muted">Taskens egen pris i kr, før fragt og moms. Tom = det meste, du har betalt for en taske af brandet. 0 = vis ikke brandet.</p>
    <form method="POST" action="<?= $q ?>">
        <input type="hidden" name="action" value="limits">
        <div class="fieldsets">
            <?php foreach (array_diff(array_keys(BRAND_ALIASES), NOT_BAGS) as $b): ?>
            <div class="field"><label><?= h($b) ?><?= isset($paid[$b]) ? ' (mest betalt ' . kr($paid[$b]) . ')' : ' (ingen køb, vises ikke)' ?></label>
                <input type="number" min="0" step="any" name="max[<?= h($b) ?>]" value="<?= isset($own_limit[$b]) ? h((float)$own_limit[$b]) : '' ?>"></div>
            <?php endforeach; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Gem</button>
    </form>
</details>
<script>
document.addEventListener('click', e => {
    const b = e.target.closest('button[data-k]');
    if (!b || b.disabled) return;
    const card = b.closest('.card-n'), off = card.classList.contains('off');
    b.disabled = true;
    fetch('nye.php', {method: 'POST', body: new URLSearchParams({action: off ? 'unhide' : 'hide', k: b.dataset.k})}).then(r => {
        if (r.status !== 204) throw 0;
        card.classList.toggle('off');
        b.textContent = off ? 'Ikke interesseret' : 'Fortryd';
    }).catch(() => { b.textContent = 'Kunne ikke gemme, prøv igen'; }).finally(() => { b.disabled = false; });
});
</script>
<?php page_footer();
