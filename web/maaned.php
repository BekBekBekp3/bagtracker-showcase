<?php
// Month-by-month overview: purchases, package costs, sales and profit.
require_once __DIR__ . '/lib.php';

$months = [];
function &month(array &$months, ?string $date): array {
    $key = substr((string)$date, 0, 7);
    if (!isset($months[$key])) {
        $months[$key] = ['bought_n' => 0, 'bought' => 0.0, 'packages' => 0.0, 'sold_n' => 0, 'income' => 0.0, 'sale_costs' => 0.0, 'profit' => 0.0];
    }
    return $months[$key];
}

// Purchases (by purchase date): buy price + auth + other costs
foreach ($db->query('SELECT purchased_at, buy_price + auth_cost + other_cost AS cost FROM items WHERE purchased_at IS NOT NULL') as $r) {
    $m = &month($months, $r['purchased_at']);
    $m['bought_n']++;
    $m['bought'] += (float)$r['cost'];
    unset($m);
}

// Packages (fragt + moms/told) by shipping date
foreach ($db->query('SELECT COALESCE(shipped_at, DATE(created_at)) AS d, amount + import_amount AS cost FROM shipping') as $r) {
    $m = &month($months, $r['d']);
    $m['packages'] += (float)$r['cost'];
    unset($m);
}

// Sales and profit (by sale date)
foreach ($db->query("SELECT * FROM items_inventory WHERE status = 'solgt' AND sell_date IS NOT NULL") as $r) {
    $m = &month($months, $r['sell_date']);
    $m['sold_n']++;
    $m['income'] += (float)$r['sell_price'];
    $m['sale_costs'] += sale_costs($r);
    $m['profit'] += profit($r) ?? 0;
    unset($m);
}

krsort($months);
$months = array_filter($months, fn($k) => $k !== '', ARRAY_FILTER_USE_KEY);

// Chart: last 12 months, oldest left, including empty months
$chart = [];
$start = new DateTime('first day of this month');
for ($i = 11; $i >= 0; $i--) {
    $key = (clone $start)->modify("-$i month")->format('Y-m');
    $chart[$key] = $months[$key]['profit'] ?? 0.0;
}
$max = max(1, max(array_map('abs', $chart)));
$has_neg = min($chart) < 0;

$MONTHS_DA = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];
function month_label(string $key, bool $year = true): string {
    global $MONTHS_DA;
    [$y, $m] = explode('-', $key);
    return $MONTHS_DA[(int)$m - 1] . ($year ? ' ' . $y : '');
}

page_header('Måneder', 'maaned.php');
?>
        <style>
            .chart { background:#1a1a19; border:1px solid #333; border-radius:8px; padding:20px 16px 12px; }
            .chart-plot { position:relative; display:flex; gap:6px; height:220px; align-items:stretch; }
            .chart-col { flex:1; display:flex; flex-direction:column; position:relative; cursor:default; }
            .chart-half { flex:1; display:flex; }
            .chart-half.up { align-items:flex-end; }
            .chart-half.down { align-items:flex-start; }
            .chart-bar { width:100%; max-width:42px; margin:0 auto; }
            .chart-bar.pos { background:#3987e5; border-radius:4px 4px 0 0; }
            .chart-bar.neg { background:#e5534b; border-radius:0 0 4px 4px; }
            .chart-col:hover .chart-bar { filter:brightness(1.25); }
            .chart-col:hover { background:rgba(255,255,255,.04); border-radius:4px; }
            .chart-zero { position:absolute; left:0; right:0; border-top:1px solid #555; pointer-events:none; }
            .chart-x { display:flex; gap:6px; margin-top:8px; }
            .chart-x span { flex:1; text-align:center; font-size:12px; color:#c3c2b7; }
            .chart-tip { position:absolute; bottom:100%; left:50%; transform:translateX(-50%); background:#2a2a28; border:1px solid #444; color:#f0efec; padding:6px 10px; border-radius:6px; font-size:12px; white-space:nowrap; display:none; z-index:2; pointer-events:none; }
            .chart-col:hover .chart-tip { display:block; }
            .chart-legend { display:flex; gap:16px; font-size:12px; color:#c3c2b7; margin-top:10px; }
            .chart-legend i { display:inline-block; width:10px; height:10px; border-radius:2px; margin-right:6px; vertical-align:-1px; }
        </style>

        <section class="page-intro">
            <div class="section-header">
                <span>Inventory</span>
                <h1>Måned for måned</h1>
                <p>Indkøb tælles i købsmåneden, pakker i afsendelsesmåneden og avance i salgsmåneden.</p>
            </div>
        </section>

        <h2>Avance pr. måned (sidste 12 måneder)</h2>
        <div class="chart">
            <div class="chart-plot">
                <?php foreach ($chart as $key => $p): $hgt = abs($p) / $max * 100; ?>
                <div class="chart-col">
                    <div class="chart-half up"><?php if ($p > 0): ?><div class="chart-bar pos" style="height:<?= round($hgt, 1) ?>%"></div><?php endif; ?></div>
                    <?php if ($has_neg): ?>
                    <div class="chart-half down"><?php if ($p < 0): ?><div class="chart-bar neg" style="height:<?= round($hgt, 1) ?>%"></div><?php endif; ?></div>
                    <?php endif; ?>
                    <div class="chart-tip"><?= h(month_label($key)) ?>: <strong><?= h(signed_kr($p)) ?></strong><br><?= (int)($months[$key]['sold_n'] ?? 0) ?> solgt · omsætning <?= h(kr($months[$key]['income'] ?? 0)) ?></div>
                </div>
                <?php endforeach; ?>
                <div class="chart-zero" style="<?= $has_neg ? 'top:50%' : 'bottom:0' ?>"></div>
            </div>
            <div class="chart-x"><?php foreach (array_keys($chart) as $key): ?><span><?= h(month_label($key, false)) ?></span><?php endforeach; ?></div>
            <?php if ($has_neg): ?>
            <div class="chart-legend"><span><i style="background:#3987e5"></i>Overskud</span><span><i style="background:#e5534b"></i>Underskud</span></div>
            <?php endif; ?>
        </div>

        <h2>Tal pr. måned</h2>
        <?php if (!$months): ?>
            <p class="muted">Ingen data endnu.</p>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <tr>
                <th>Måned</th>
                <th class="num">Købt</th><th class="num">Indkøb</th><th class="num">Fragt + moms</th>
                <th class="num">Solgt</th><th class="num">Omsætning</th><th class="num">Avance</th>
                <th class="num">Pengestrøm</th>
            </tr>
            <?php foreach ($months as $key => $m): $flow = $m['income'] - $m['sale_costs'] - $m['bought'] - $m['packages']; ?>
            <tr>
                <td><?= h(month_label($key)) ?></td>
                <td class="num"><?= $m['bought_n'] ?: '–' ?></td>
                <td class="num"><?= $m['bought'] ? kr($m['bought']) : '–' ?></td>
                <td class="num"><?= $m['packages'] ? kr($m['packages']) : '–' ?></td>
                <td class="num"><?= $m['sold_n'] ?: '–' ?></td>
                <td class="num"><?= $m['income'] ? kr($m['income']) : '–' ?></td>
                <td class="num <?= $m['sold_n'] ? ($m['profit'] >= 0 ? 'pos' : 'neg') : '' ?>"><?= $m['sold_n'] ? signed_kr($m['profit']) : '–' ?></td>
                <td class="num <?= $flow >= 0 ? 'pos' : 'neg' ?>"><?= signed_kr($flow) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
        <p class="muted" style="margin-top:8px;">Pengestrøm = omsætning − gebyrer og fragt til køber − indkøb − fragt/moms i måneden. Avance er pr. solgt taske, inkl. dens andel af fragt og moms.</p>
        <?php endif; ?>
<?php page_footer();
