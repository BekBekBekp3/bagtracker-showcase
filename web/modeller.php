<?php
// Model overview: per model, how many listings Marketplace had in the last 7 days, the typical price
// in Japan, what you can expect to sell it for, and the profit. Helps pick your staple bags.
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/models_lib.php';

$target = max(0, (int)($_GET['maal'] ?? 400)); // profit you want per bag, for "maks bud"

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'staple') {
        $stmt = $db->prepare('UPDATE models SET is_staple = 1 - is_staple WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
    }
    if (($_POST['action'] ?? '') === 'min') {
        $min = in_money_or_null('min');
        $stmt = $db->prepare('UPDATE models SET min_profit = ? WHERE id = ?');
        $stmt->bind_param('di', $min, $id);
        $stmt->execute();
    }
    if (($_POST['action'] ?? '') === 'guide') {
        $price = in_money_or_null('guide');
        $stmt = $db->prepare('UPDATE models SET guide_sell_price = ? WHERE id = ?');
        $stmt->bind_param('di', $price, $id);
        $stmt->execute();
    }
    header('Location: modeller.php?' . http_build_query(array_intersect_key($_GET, ['maal' => 1, 'sort' => 1, 'tomme' => 1])) . '#m' . $id);
    exit();
}

$models = load_models($db);
$costs = cost_params($db);
$own = own_sales($db, $models);

$max_bid = [];
foreach ($models as $id => $m) {
    [$sale] = expected_sale($m, $own[$id] ?? null);
    $max_bid[$id] = $sale !== null ? max_bid_jpy($sale, target_for($m, $target), $costs) : null;
}

$cache = model_stats($db, $models);
$stats = $cache['models'];
foreach ($stats as $mid => &$s) {
    // No price = no max bid: every open listing counts
    $max = $max_bid[$mid] ?? PHP_INT_MAX;
    $s['soon'] = count(array_filter($s['bids'] ?? [], fn($b) => $b[0] <= $max && is_open($b[1] === null ? null : $b[1] - time())));
    $s['under'] = count(array_filter($s['prices'] ?? [], fn($p) => $p <= $max));
}
unset($s);
$total = $cache['total']; $junk_n = $cache['junk']; $no_brand = $cache['no_brand']; $no_model = $cache['no_model'];
$unmatched = $cache['unmatched']; // brand known, no model: newest first, to find models worth adding

$rows = [];
foreach ($models as $id => $m) {
    $s = $stats[$id] ?? [];
    $o = $own[$id] ?? null;
    [$sale, $source] = expected_sale($m, $o);
    $typ = isset($s['prices']) ? (int)round(median($s['prices'])) : null;
    $cheap = isset($s['prices']) ? (int)round(quantile($s['prices'], 0.10)) : null;
    $rows[] = [
        'm' => $m, 'own' => $o, 'sale' => $sale, 'source' => $source,
        'fixed' => $s['fixed'] ?? 0, 'auctions' => $s['auctions'] ?? 0,
        'typ' => $typ, 'cheap' => $cheap,
        'profit_typ' => $sale !== null && $typ ? expected_profit($typ, $sale, $costs) : null,
        'max_bid' => $max_bid[$id], 'under' => $s['under'] ?? 0, 'soon' => $s['soon'] ?? 0,
    ];
}
$sort = $_GET['sort'] ?? 'udbud';
usort($rows, function ($a, $b) use ($sort) {
    if ($a['m']['is_staple'] !== $b['m']['is_staple']) return $b['m']['is_staple'] <=> $a['m']['is_staple'];
    if ($sort === 'udbud' && ($a['max_bid'] === null) !== ($b['max_bid'] === null)) return ($a['max_bid'] === null) <=> ($b['max_bid'] === null);
    return match ($sort) {
        'annoncer' => ($b['fixed'] + $b['auctions']) <=> ($a['fixed'] + $a['auctions']),
        'navn' => strcasecmp($a['m']['brand'] . $a['m']['name'], $b['m']['brand'] . $b['m']['name']),
        'avance' => ($b['profit_typ'] ?? -1e9) <=> ($a['profit_typ'] ?? -1e9),
        default => [$b['under'] + $b['soon'], $b['max_bid'] ?? 0] <=> [$a['under'] + $a['soon'], $a['max_bid'] ?? 0],
    };
});
// Staples without finds are hidden until asked for (they come back by themselves when there is a find)
$show_empty = isset($_GET['tomme']);
$is_empty = fn($r) => $r['m']['is_staple'] && $r['under'] + $r['soon'] === 0;
$empty = array_values(array_filter($rows, $is_empty));
if (!$show_empty) $rows = array_values(array_filter($rows, fn($r) => !$is_empty($r)));
$keep = ['sort' => $sort, 'maal' => $target] + ($show_empty ? ['tomme' => 1] : []);
$matched = $total - $junk_n - $no_brand - $no_model;

function sort_link(string $key, string $label, string $cur, int $target): string {
    $q = http_build_query(['sort' => $key, 'maal' => $target]);
    return $key === $cur ? '<strong>' . h($label) . '</strong>' : '<a href="?' . $q . '" style="color:#f0ad4e">' . h($label) . '</a>';
}

page_header('Modeller', 'modeller.php');
?>
        <section class="page-intro">
            <div class="section-header">
                <span>Indkøb</span>
                <h1>Modeller</h1>
                <p>Hvor mange annoncer Marketplace har haft af hver model de sidste 7 dage, hvad den typisk koster i Japan, og hvad du tjener.
                   Brug den til at vælge dine faste tasker. ★ = fast taske (vises øverst).</p>
            </div>
        </section>

        <?php cache_note($cache); ?>
        <div class="stats">
            <div class="stat"><span>Annoncer, 7 dage</span><strong><?= number_format($total, 0, ',', '.') ?></strong>
                <small><?= number_format($matched, 0, ',', '.') ?> genkendt · <?= number_format($junk_n, 0, ',', '.') ?> skrald/tilbehør</small></div>
            <div class="stat"><span>Fragt + moms</span><strong><?= pct($costs['overhead'] * 100) ?></strong><small>af købsprisen (dine pakker)</small></div>
            <div class="stat"><span>Salgsomkostninger</span><strong><?= pct($costs['sale_cost'] * 100) ?></strong><small>af salgsprisen (gebyr + fragt)</small></div>
            <div class="stat"><span>Kurs</span><strong><?= number_format($costs['rate'] * 100, 1, ',', '.') ?> kr</strong><small>pr. 100 ¥ + gebyr <?= yen(MP_FEE_JPY) ?> + fragt JP <?= yen(DOMESTIC_SHIP_JPY) ?></small></div>
        </div>

        <form method="GET" class="toolbar">
            <input type="hidden" name="sort" value="<?= h($sort) ?>">
            <label class="muted">Mindste avance, når modellen ikke har sin egen</label>
            <input name="maal" type="number" min="0" step="50" value="<?= $target ?>" style="width:100px;"> kr
            <button type="submit" class="btn btn-secondary btn-sm">Opdatér</button>
            <span class="muted">Sortér: <?= sort_link('udbud', 'under maks bud', $sort, $target) ?> · <?= sort_link('avance', 'avance', $sort, $target) ?> · <?= sort_link('annoncer', 'annoncer', $sort, $target) ?> · <?= sort_link('navn', 'navn', $sort, $target) ?></span>
            <a href="model.php" class="btn btn-primary btn-sm" style="margin-left:auto;">Ny model</a>
        </form>

        <?php if ($empty): ?>
        <p class="muted"><?= count($empty) ?> <?= count($empty) === 1 ? 'fast taske' : 'faste tasker' ?> uden fund<?= $show_empty ? '' : ' er skjult' ?>:
            <?= h(implode(', ', array_map(fn($r) => $r['m']['brand'] . ' ' . $r['m']['name'] . ($r['max_bid'] === null ? ' (intet maks bud)' : ''), $empty))) ?>.
            <a href="?<?= h(http_build_query(['sort' => $sort, 'maal' => $target] + ($show_empty ? [] : ['tomme' => 1]))) ?>" style="color:#f0ad4e"><?= $show_empty ? 'Skjul' : 'Vis' ?></a></p>
        <?php endif; ?>
        <div class="table-wrap">
        <table>
            <tr>
                <th></th><th>Model</th>
                <th class="num" title="Faste priser · auktioner, sidste 7 dage">Annoncer</th>
                <th class="num" title="Median af faste priser">Typisk pris</th>
                <th class="num" title="10 % af annoncerne er billigere end dette">Billigste 10 %</th>
                <th class="num">Forventet salg</th>
                <th class="num" title="Ved typisk pris">Avance typisk</th>
                <th class="num" title="Tom = <?= $target ?> kr">Mindste avance</th>
                <th class="num" title="Højeste pris i Japan, hvor du tjener mindste avance">Maks bud</th>
                <th class="num" title="Forskellige faste priser · åbne auktioner, fundet de sidste 7 dage">Under maks bud</th>
                <th class="num">Dine salg</th>
            </tr>
            <?php foreach ($rows as $r): $m = $r['m']; $o = $r['own']; ?>
            <tr id="m<?= $m['id'] ?>">
                <td>
                    <form method="POST" action="?<?= h(http_build_query($keep)) ?>">
                        <input type="hidden" name="action" value="staple"><input type="hidden" name="id" value="<?= $m['id'] ?>">
                        <button type="submit" title="Fast taske" style="background:none;border:0;cursor:pointer;font-size:18px;color:<?= $m['is_staple'] ? '#f0ad4e' : '#555' ?>"><?= $m['is_staple'] ? '★' : '☆' ?></button>
                    </form>
                </td>
                <td><a class="row-link" href="model.php?id=<?= $m['id'] ?>&amp;maal=<?= $target ?>"><?= h($m['brand']) ?> <?= h($m['name']) ?></a></td>
                <td class="num"><?= $r['fixed'] ?> · <?= $r['auctions'] ?></td>
                <td class="num"><?= yen($r['typ']) ?><?php if ($r['typ']): ?><br><small class="muted"><?= kr(landed_dkk($r['typ'], $costs)) ?> i DK</small><?php endif; ?></td>
                <td class="num"><?= yen($r['cheap']) ?><?php if ($r['cheap']): ?><br><small class="muted"><?= kr(landed_dkk($r['cheap'], $costs)) ?> i DK</small><?php endif; ?></td>
                <td class="num">
                    <form method="POST" action="?<?= h(http_build_query($keep)) ?>" style="display:flex;gap:4px;justify-content:flex-end;align-items:center;">
                        <input type="hidden" name="action" value="guide"><input type="hidden" name="id" value="<?= $m['id'] ?>">
                        <input name="guide" type="number" step="10" min="0" placeholder="<?= $r['sale'] !== null ? round($r['sale']) : 'din pris' ?>"
                               value="<?= $m['guide_sell_price'] !== null ? round((float)$m['guide_sell_price']) : '' ?>" style="width:80px;" title="Din forventede salgspris (kr). Tom = brug dine salg">
                        <button type="submit" class="btn btn-secondary btn-sm">Gem</button>
                    </form>
                    <small class="muted"><?= $r['sale'] !== null ? kr($r['sale']) . ' · ' . h($r['source']) : h($r['source'] ?: 'ingen pris') ?></small>
                </td>
                <td class="num <?= $r['profit_typ'] === null ? '' : ($r['profit_typ'] >= 0 ? 'pos' : 'neg') ?>"><?= $r['profit_typ'] === null ? '–' : signed_kr($r['profit_typ']) ?></td>
                <td class="num">
                    <form method="POST" action="?<?= h(http_build_query($keep)) ?>" style="display:flex;gap:4px;justify-content:flex-end;">
                        <input type="hidden" name="action" value="min"><input type="hidden" name="id" value="<?= $m['id'] ?>">
                        <input name="min" type="number" step="10" min="0" placeholder="<?= $target ?>" value="<?= $m['min_profit'] !== null ? round((float)$m['min_profit']) : '' ?>" style="width:70px;" aria-label="Mindste avance">
                        <button type="submit" class="btn btn-secondary btn-sm">Gem</button>
                    </form>
                </td>
                <td class="num"><?= yen($r['max_bid']) ?></td>
                <td class="num"><a href="model.php?id=<?= $m['id'] ?>&amp;maal=<?= $target ?>#annoncer" style="color:inherit"><strong<?= $r['max_bid'] !== null && $r['under'] + $r['soon'] ? ' class="pos"' : '' ?>><?= $r['under'] ?> · <?= $r['soon'] ?></strong></a><?php if ($r['max_bid'] === null): ?><br><small class="muted">alle, ingen pris</small><?php endif; ?></td>
                <td class="num"><?php if ($o): ?><?= $o['sold'] ?> solgt<?php if ($o['avg_profit'] !== null): ?><br><small class="<?= $o['avg_profit'] >= 0 ? 'pos' : 'neg' ?>">gns. <?= signed_kr($o['avg_profit']) ?></small><?php endif; ?><?php else: ?>–<?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
        <p class="muted">Typisk og god pris er kun faste priser (StoreB, StoreC, køb nu). Auktionernes nuværende bud siger ikke noget om slutprisen, så de tælles kun med i antallet.
           Avance = forventet salg − salgsomkostninger − pris i DK. Maks bud = højeste pris i Japan, hvor du stadig tjener modellens mindste avance.
           "Under maks bud" er faste priser · åbne auktioner fra de sidste 7 dage. Priser med egen søgning (de faste tasker) opdateres hver runde; resten er fra første gang, scraperen så annoncen, så auktioner kan være steget. Modeller uden pris viser alle åbne annoncer i stedet.</p>

        <h2>Kendt brand, ingen model (<?= number_format($no_model, 0, ',', '.') ?>)</h2>
        <p class="muted">De nyeste annoncer, der ikke passer til nogen model. Ser du den samme model mange gange, så opret den.
           <?= number_format($no_brand, 0, ',', '.') ?> annoncer har intet kendt brand og er ikke med her.</p>
        <div class="table-wrap">
        <table>
            <tr><th>Titel</th><th class="num">Pris</th><th>Type</th></tr>
            <?php foreach ($unmatched as $u): ?>
            <tr>
                <td style="white-space:normal;"><a href="<?= h($u['url']) ?>" target="_blank" rel="noopener" style="color:#ddd;"><?= h(mb_substr((string)$u['title'], 0, 90)) ?></a></td>
                <td class="num"><?= h($u['price_jpy']) ?></td>
                <td><?= is_auction((string)$u['url']) ? 'auktion' : 'fast pris' ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
<?php page_footer();
