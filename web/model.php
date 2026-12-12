<?php
// Create or edit one model in the catalog, and see which listings it catches.
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/models_lib.php';

$id = (int)($_GET['id'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete' && $id) {
        $stmt = $db->prepare('DELETE FROM models WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        header('Location: modeller.php');
        exit();
    }
    $brand = mb_substr(in_str('brand'), 0, 100);
    $name = mb_substr(in_str('name'), 0, 100);
    $keywords = trim(str_replace("\r", '', (string)($_POST['keywords'] ?? '')));
    $exclude = trim(str_replace("\r", '', (string)($_POST['exclude_keywords'] ?? '')));
    $guide = in_money_or_null('guide_sell_price');
    $min = in_money_or_null('min_profit');
    $staple = isset($_POST['is_staple']) ? 1 : 0;
    $notes = mb_substr(in_str('notes'), 0, 255);
    if (!isset(BRAND_ALIASES[$brand])) $errors[] = 'Vælg et brand fra listen.';
    if ($name === '') $errors[] = 'Skriv et navn.';
    if (!lines_of($keywords)) $errors[] = 'Skriv mindst ét søgeord.';
    if (!$errors) {
        $exclude = $exclude === '' ? null : $exclude;
        $notes = $notes === '' ? null : $notes;
        try {
            if ($id) {
                $stmt = $db->prepare('UPDATE models SET brand=?, name=?, keywords=?, exclude_keywords=?, guide_sell_price=?, min_profit=?, is_staple=?, notes=? WHERE id=?');
                $stmt->bind_param('ssssddisi', $brand, $name, $keywords, $exclude, $guide, $min, $staple, $notes, $id);
            } else {
                $stmt = $db->prepare('INSERT INTO models (brand, name, keywords, exclude_keywords, guide_sell_price, min_profit, is_staple, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('ssssddis', $brand, $name, $keywords, $exclude, $guide, $min, $staple, $notes);
            }
            $stmt->execute();
            if (!$id) $id = $db->insert_id;
            header('Location: model.php?id=' . $id . '&saved=1');
            exit();
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() !== 1062) throw $e;
            $errors[] = 'Der findes allerede en model med det navn.';
        }
    }
}

$m = ['brand' => $_GET['brand'] ?? 'Louis Vuitton', 'name' => '', 'keywords' => '', 'exclude_keywords' => '', 'guide_sell_price' => null, 'min_profit' => null, 'is_staple' => 0, 'notes' => ''];
if ($id) {
    $stmt = $db->prepare('SELECT * FROM models WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $m = $stmt->get_result()->fetch_assoc();
    if (!$m) { http_response_code(404); exit('Modellen findes ikke.'); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // show what was typed after an error
    foreach (['brand', 'name', 'keywords', 'exclude_keywords', 'notes'] as $k) $m[$k] = $_POST[$k] ?? '';
    $m['guide_sell_price'] = in_money_or_null('guide_sell_price');
    $m['min_profit'] = in_money_or_null('min_profit');
    $m['is_staple'] = isset($_POST['is_staple']) ? 1 : 0;
}

// Listings this model catches. Default: every one under the max bid that has not ended, newest first.
// Without a max bid (no price) every open listing is shown.
$target = max(0, (int)($_GET['maal'] ?? 400));
$sample = []; $count = 0; $prices = []; $max_bid = null;
$show_all = ($_GET['vis'] ?? '') === 'alle';
$hits = ['fixed' => 0, 'auction' => 0];
$sorted_out = []; $gone = []; $merged = 0;
$by = in_array($_GET['sort'] ?? '', ['slut', 'pris'], true) ? $_GET['sort'] : '';
const ROWS_MAX = 500;
$no_cap = isset($_GET['hele']);
if ($id) {
    $models = load_models($db);
    $costs = cost_params($db);
    $own = own_sales($db, $models)[$id] ?? null;
    [$sale, $source] = expected_sale($models[$id], $own);
    $profit = target_for($models[$id], $target);
    $max_bid = $sale !== null ? max_bid_jpy($sale, $profit, $costs) : null;
    $cache = model_stats($db, $models);
    model_listings($id, function ($r) use ($max_bid, &$sample, &$count, &$sorted_out, &$gone) {
        $p = yen_int($r['price_jpy']);
        $auc = is_auction((string)$r['url']);
        $left = $auc ? seconds_left($r['time_left']) : null;
        $ok = $p && ($max_bid === null || $p <= $max_bid) && is_open($left);
        $row = ['title' => $r['title'], 'price_jpy' => $r['price_jpy'], 'url' => $r['url'], 'found' => $r['found'],
            'image' => $r['image'], 'auc' => $auc, 'left' => $left, 'ok' => $ok, 'others' => [],
            'bids' => (int)($r['bids'] ?? 0), 'checked' => $r['checked'] ?? null, 'gone' => $r['gone'] ?? null];
        if (isset($r['junk'])) {
            if ($ok) $sorted_out[] = $row;
            return;
        }
        if ($row['gone']) {
            if ($ok) $gone[] = $row;
            return;
        }
        $count++;
        $k = $auc ? 'a' . $r['id'] : dup_key($r);
        if (isset($sample[$k])) { // same title and price: one line, the newest first
            [$new, $old] = strcmp($row['found'], $sample[$k]['found']) > 0 ? [$row, $sample[$k]] : [$sample[$k], $row];
            $new['others'] = array_merge($sample[$k]['others'], [$old['url']]);
            $sample[$k] = $new;
        } else {
            $sample[$k] = $row;
        }
    });
    foreach ($sample as $x) {
        if (!$x['auc'] && ($p = yen_int($x['price_jpy']))) $prices[] = $p;
        if ($x['ok']) { $hits[$x['auc'] ? 'auction' : 'fixed']++; $merged += count($x['others']); }
    }
    $sample = array_values($show_all ? $sample : array_filter($sample, fn($x) => $x['ok']));
    $sorted_out = newest($sorted_out, count($sorted_out));
    usort($sample, fn($a, $b) => strcmp((string)$b['found'], (string)$a['found']));
    // Ends first: auctions by time left, then the rest (usort is stable, so newest first among those)
    if ($by === 'slut') usort($sample, fn($a, $b) => ($a['left'] ?? PHP_INT_MAX) <=> ($b['left'] ?? PHP_INT_MAX));
    if ($by === 'pris') usort($sample, fn($a, $b) => yen_int($a['price_jpy']) <=> yen_int($b['price_jpy']));
    $gone = newest($gone, count($gone));
    $unchecked = count(array_filter($sample, fn($x) => $x['ok'] && !$x['checked']));
    $found_n = count($sample);
    if (!$no_cap) $sample = array_slice($sample, 0, ROWS_MAX); // long lists: the rest behind a link
}

page_header($id ? $m['brand'] . ' ' . $m['name'] : 'Ny model', 'modeller.php');
?>
        <p><a href="modeller.php" style="color:#f0ad4e">← Modeller</a></p>
        <h1><?= $id ? h($m['brand'] . ' ' . $m['name']) : 'Ny model' ?></h1>
        <?php if (isset($_GET['saved'])): ?><div class="notice">Gemt.</div><?php endif; ?>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

        <?php if ($id): ?>
        <div class="stats">
            <div class="stat"><span>Annoncer, 7 dage</span><strong><?= $count ?></strong><small><?= count($prices) ?> forskellige med fast pris</small></div>
            <div class="stat"><span>Typisk pris</span><strong><?= yen($prices ? round(median($prices)) : null) ?></strong><small>god pris <?= yen($prices ? round(quantile($prices, 0.25)) : null) ?></small></div>
            <div class="stat"><span>Forventet salg</span><strong><?= $sale !== null ? kr($sale) : '–' ?></strong><small><?= h($source ?: 'skriv din pris nedenfor') ?></small></div>
            <div class="stat"><span>Dine salg</span><strong><?= $own['sold'] ?? 0 ?></strong><small><?= isset($own['avg_profit']) ? 'gns. ' . signed_kr($own['avg_profit']) : 'ingen endnu' ?></small></div>
        </div>
        <?php endif; ?>

        <form method="POST">
            <div class="fieldsets">
                <fieldset>
                    <legend>Model</legend>
                    <div class="field"><label>Brand</label>
                        <select name="brand"><?php foreach (array_keys(BRAND_ALIASES) as $b): ?><option<?= $b === $m['brand'] ? ' selected' : '' ?>><?= h($b) ?></option><?php endforeach; ?></select></div>
                    <div class="field"><label>Navn</label><input name="name" maxlength="100" value="<?= h($m['name']) ?>" required placeholder="fx Speedy 30"></div>
                    <div class="field"><label>Din forventede salgspris (kr)</label>
                        <input name="guide_sell_price" type="number" step="10" min="0" value="<?= $m['guide_sell_price'] !== null ? round((float)$m['guide_sell_price']) : '' ?>" placeholder="bruges indtil du har <?= MIN_OWN_SALES ?> egne salg"></div>
                    <div class="field"><label>Mindste avance (kr)</label>
                        <input name="min_profit" type="number" step="10" min="0" value="<?= $m['min_profit'] !== null ? round((float)$m['min_profit']) : '' ?>" placeholder="tom = 400"></div>
                    <div class="field"><label><input type="checkbox" name="is_staple" value="1"<?= $m['is_staple'] ? ' checked' : '' ?>> Fast taske</label></div>
                    <div class="field"><label>Note</label><input name="notes" maxlength="255" value="<?= h($m['notes'] ?? '') ?>"></div>
                </fieldset>
                <fieldset>
                    <legend>Søgeord</legend>
                    <div class="field"><label>Én variant pr. linje. Alle ord på en linje skal stå i titlen. Japansk, engelsk og modelnumre (fx M41526).</label>
                        <textarea name="keywords" rows="7" placeholder="スピーディ 30&#10;speedy 30&#10;m41526"><?= h($m['keywords']) ?></textarea></div>
                    <div class="field"><label>Udeluk, hvis titlen indeholder (én pr. linje)</label>
                        <textarea name="exclude_keywords" rows="3" placeholder="バンドリエール"><?= h($m['exclude_keywords'] ?? '') ?></textarea></div>
                    <p class="muted" style="font-size:13px;">Brandet skal også stå i titlen. Skrald (ジャンク, 難あり), punge og tilbehør tælles aldrig med.
                       Passer en annonce til flere modeller, vinder den med det længste søgeord.</p>
                </fieldset>
            </div>
            <div class="actions">
                <button type="submit" class="btn btn-primary">Gem</button>
            </div>
        </form>
        <?php if ($id): ?>
        <form method="POST" onsubmit="return confirm('Slet modellen?');" style="margin-top:12px;">
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="btn-danger">Slet model</button>
        </form>

        <?php
        $link = fn(array $q, string $text) => '<a href="?' . h(http_build_query($q + ['id' => $id, 'maal' => $target] + ($show_all ? ['vis' => 'alle'] : []) + ($by ? ['sort' => $by] : []))) . '#annoncer" style="color:#f0ad4e">' . $text . '</a>';
        ?>
        <h2 id="annoncer"><?= $show_all ? 'Alle annoncer' : ($max_bid === null ? 'Åbne annoncer' : 'Under maks bud') ?> (<?= $found_n ?>)</h2>
        <p class="muted">
           <?php if ($max_bid === null): ?><strong style="color:#f0ad4e">Ingen pris på modellen, så alle åbne annoncer vises.</strong>
           <?php else: ?>Maks bud: <strong><?= yen($max_bid) ?></strong> for at tjene mindst <?= kr($profit) ?>.<?php endif; ?>
           <?= $hits['fixed'] ?> med fast pris og <?= $hits['auction'] ?> åbne auktioner<?= $max_bid === null ? '' : ' under' ?>.
           <?php if ($unchecked): ?><strong style="color:#f0ad4e"><?= $unchecked ?> af annoncerne er ikke tjekket siden, de blev fundet, og kan være steget i pris eller solgt.</strong><?php endif; ?>
           <?= $merged ? $merged . ' gentagelser er slået sammen.' : '' ?>
           <?php if ($max_bid !== null): ?><a href="?<?= h(http_build_query(['id' => $id, 'maal' => $target] + ($by ? ['sort' => $by] : []) + ($show_all ? [] : ['vis' => 'alle']))) ?>#annoncer" style="color:#f0ad4e"><?= $show_all ? 'Vis kun under maks bud' : 'Vis også dem over' ?></a><br><?php endif; ?>
           Sortér: <?= $link(['sort' => ''], 'nyeste') ?> · <?= $link(['sort' => 'slut'], 'slutter først') ?> · <?= $link(['sort' => 'pris'], 'billigste') ?></p>
        <?php if (count($sample) < $found_n): ?><p class="muted">Viser de første <?= count($sample) ?>. <?= $link(['hele' => 1], 'Vis alle ' . $found_n) ?></p><?php endif; ?>
        <?php cache_note($cache); ?>
        <p class="muted">Grønt tidspunkt = pris og bud er tjekket dér. "Ikke tjekket" = prisen er fra første gang, scraperen så annoncen; den kan være steget, og varen kan være solgt.</p>
        <div class="table-wrap">
        <table>
            <tr><th></th><th>Titel</th><th class="num">Pris</th><th class="num">I DK</th><th>Type</th><th>Tjekket</th><th>Set</th></tr>
            <?php foreach ($sample as $s): $p = yen_int($s['price_jpy']); ?>
            <tr>
                <td><?php if ($s['image'] && str_starts_with((string)$s['image'], 'https://')): ?><img src="<?= h($s['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" style="width:48px;height:48px;object-fit:cover;border-radius:4px;"><?php endif; ?></td>
                <td style="white-space:normal;"><a href="<?= h($s['url']) ?>" target="_blank" rel="noopener" style="color:#ddd;"><?= h(mb_substr((string)$s['title'], 0, 100)) ?></a>
                    <?php if ($s['others']): ?><details><summary style="cursor:pointer;color:#f0ad4e;">× <?= count($s['others']) + 1 ?> med samme titel og pris</summary>
                        <?php foreach ($s['others'] as $i => $u): ?><a href="<?= h($u) ?>" target="_blank" rel="noopener" style="color:#aaa;margin-right:8px;">nr. <?= $i + 2 ?></a> <?php endforeach; ?></details><?php endif; ?></td>
                <td class="num <?= $s['ok'] ? 'pos' : '' ?>"><?= h($s['price_jpy']) ?></td>
                <td class="num"><?= $p && !$s['auc'] ? kr(landed_dkk($p, $costs)) : '–' ?></td>
                <td><?php if (!$s['auc']): ?>fast pris<?php elseif ($s['left'] === null): ?>auktion<?php elseif ($s['left'] <= 0): ?>auktion, slut<?php elseif ($s['left'] < 86400): ?>auktion, <?= intdiv($s['left'], 3600) ?> t <?= intdiv($s['left'] % 3600, 60) ?> m<?php else: ?>auktion, <?= intdiv($s['left'], 86400) ?> dage<?php endif; ?></td>
                <td><?php if ($s['checked']): ?><span class="pos"><?= h(date('d/m H:i', strtotime($s['checked']))) ?></span><?php if ($s['auc']): ?><br><small class="muted"><?= $s['bids'] ?> bud</small><?php endif; ?><?php else: ?><span class="muted">ikke tjekket</span><?php endif; ?></td>
                <td><?= $s['found'] ? h(date('d/m H:i', strtotime((string)$s['found']))) : '<span class="muted">tidligere</span>' ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
        <?php if ($gone): ?>
        <details style="margin-top:20px;">
            <summary style="cursor:pointer;color:#f0ad4e;">Måske væk: solgt, fjernet eller steget over maks (<?= count($gone) ?>)</summary>
            <div class="table-wrap"><table>
                <?php foreach ($gone as $s): ?>
                <tr><td style="white-space:normal;"><a href="<?= h($s['url']) ?>" target="_blank" rel="noopener" style="color:#aaa;"><?= h(mb_substr((string)$s['title'], 0, 100)) ?></a></td>
                    <td class="num"><?= h($s['price_jpy']) ?></td><td>væk siden <?= h(date('d/m H:i', strtotime($s['gone']))) ?></td></tr>
                <?php endforeach; ?>
            </table></div>
        </details>
        <?php endif; ?>
        <?php if ($sorted_out): ?>
        <details style="margin-top:20px;">
            <summary style="cursor:pointer;color:#f0ad4e;">Sorteret fra som tilbehør eller skrald, under maks bud (<?= count($sorted_out) ?>)</summary>
            <div class="table-wrap"><table>
                <?php foreach ($sorted_out as $s): ?>
                <tr><td style="white-space:normal;"><a href="<?= h($s['url']) ?>" target="_blank" rel="noopener" style="color:#aaa;"><?= h(mb_substr((string)$s['title'], 0, 100)) ?></a></td>
                    <td class="num"><?= h($s['price_jpy']) ?></td><td><?= $s['auc'] ? 'auktion' : 'fast pris' ?></td></tr>
                <?php endforeach; ?>
            </table></div>
        </details>
        <?php endif; ?>
        <?php endif; ?>
<?php page_footer();
