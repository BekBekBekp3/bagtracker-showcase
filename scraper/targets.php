<?php
// Prints the targeted searches as JSON: [{model_id, query, max_price}]. Run by targeted.py.
// Max price = the max bid on the Modeller page, so both always agree.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../web/db.php';
require __DIR__ . '/../web/models_lib.php';
const QUERIES = [
    'Louis Vuitton|Speedy' => 'ルイヴィトン スピーディ',
    'Louis Vuitton|Noé' => 'ルイヴィトン ノエ',
    'Hermès|Fourre Tout' => 'エルメス フールトゥ',
    'Hermès|Tote (andre)' => 'エルメス トート',
];
$models = load_models($db);
$costs = cost_params($db);
$own = own_sales($db, $models);
$out = [];
foreach ($models as $id => $m) {
    $q = QUERIES[$m['brand'] . '|' . $m['name']] ?? null;
    if ($q === null || !$m['is_staple']) continue;
    [$sale] = expected_sale($m, $own[$id] ?? null);
    $max = $sale === null ? null : max_bid_jpy($sale, target_for($m, 400), $costs);
    if ($max !== null) $out[] = ['model_id' => (int)$id, 'query' => $q, 'max_price' => $max];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
