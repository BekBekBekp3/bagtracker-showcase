<?php
// Model catalog: which model a Marketplace listing (scraper_items) or one of your own bags belongs to,
// and what a bag costs landed in Denmark. Used by modeller.php and model.php. Needs lib.php first.

// A title must mention one of these to belong to the brand (lower case; full-width letters are normalised).
const BRAND_ALIASES = [
    'Louis Vuitton' => ['louis vuitton', 'louisvuitton', 'ルイヴィトン', 'ルイ ヴィトン', 'ルイ・ヴィトン', 'ヴィトン', 'vuitton'],
    'Hermès' => ['hermès', 'hermes', 'エルメス'],
    'Fendi' => ['fendi', 'フェンディ'],
    'Gucci' => ['gucci', 'グッチ'],
    'Prada' => ['prada', 'プラダ'],
    'Dior' => ['dior', 'ディオール'],
    'Chanel' => ['chanel', 'シャネル'],
    'Balenciaga' => ['balenciaga', 'バレンシアガ'],
    'Bottega Veneta' => ['bottega', 'ボッテガ'],
    'Bally' => ['bally', 'バリー'],
    'Moncler' => ['moncler', 'モンクレール'],
    'Canada Goose' => ['canada goose', 'カナダグース'],
    'Celine' => ['celine', 'céline', 'セリーヌ'],
    'Loewe' => ['loewe', 'ロエベ'],
    'Saint Laurent' => ['saint laurent', 'サンローラン', 'ysl'],
    'Goyard' => ['goyard', 'ゴヤール'],
    'Burberry' => ['burberry', 'バーバリー'],
    'Miu Miu' => ['miu miu', 'miumiu', 'ミュウミュウ'],
];

// Listings with these words are never counted: junk, damage, fakes, and things that are not a bag
// (wallets, small leather goods, empty boxes, dust bags only).
const JUNK_WORDS = ['ジャンク', 'junk', '難あり', '訳あり', '破れ', 'ベタ', '加水分解', 'レプリカ', 'replica', 'コピー', 'ノベルティ',
    '財布', 'ウォレット', 'wallet', '小銭入れ', 'コインケース', 'キーケース', 'カードケース', '名刺入れ', 'パスケース',
    'キーホルダー', 'チャーム', 'ストラップ', 'ショルダーストラップのみ', '保存袋のみ', '箱のみ', '空箱', '袋のみ', 'ショッパー',
    'バッグインバッグ', 'インナーバッグ', '革ひも', '革紐', '交換用', 'ラゲージタグ', 'ネームタグ', '対応用', '中敷', '底板', '保存箱', 'サンダル',
    'リメイク', 'remake', 'ハンドル交換', 'パーツ', 'サングラス', 'ネックレス', 'リング', 'ピアス', 'ブレスレット', 'ネクタイ', 'マフラー'];

const MP_FEE_JPY = 800;       // Marketplace's fee per item (as on the profile page)
const DOMESTIC_SHIP_JPY = 700; // estimate: shipping within Japan (StoreB is often free, StoreA varies)
const MIN_OWN_SALES = 3;       // own sales needed before they replace the guide price

function norm(string $s): string {
    static $map = null;
    if ($map === null) {
        $map = ['　' => ' ', '・' => ' ', '／' => '/', '－' => '-', '＆' => '&'];
        foreach (range(0x21, 0x7e) as $c) {
            $map[iconv('UTF-32BE', 'UTF-8', pack('N', 0xFF00 + $c - 0x20))] = chr($c);
        }
    }
    // Only titles with full-width characters need the (slower) mapping
    if (str_contains($s, "ï¼") || str_contains($s, "ï½") || str_contains($s, '　') || str_contains($s, '・')) $s = strtr($s, $map);
    return strtolower($s);
}

function lines_of(?string $text): array {
    $out = [];
    foreach (preg_split('/\R/u', (string)$text) as $line) {
        $words = array_values(array_filter(explode(' ', norm(trim($line))), fn($w) => $w !== ''));
        if ($words) $out[] = $words;
    }
    return $out;
}

// All models, grouped by brand, with parsed keyword lines.
function load_models(mysqli $db): array {
    $models = [];
    foreach ($db->query('SELECT * FROM models ORDER BY brand, name') as $m) {
        $m['kw'] = lines_of($m['keywords']);
        $m['ex'] = lines_of($m['exclude_keywords']);
        $models[$m['id']] = $m;
    }
    return $models;
}

function has_all(string $t, array $words): bool {
    foreach ($words as $w) if (!str_contains($t, $w)) return false;
    return true;
}

function brand_of(string $t): ?string {
    // One regex for all aliases (much faster than a str_contains per alias on 70,000 titles).
    // The brand mentioned first in the title wins.
    static $re = null, $of = [];
    if ($re === null) {
        $alts = [];
        foreach (BRAND_ALIASES as $brand => $aliases) {
            foreach ($aliases as $a) { $of[$a] = $brand; $alts[] = preg_quote($a, '/'); }
        }
        usort($alts, fn($a, $b) => strlen($b) - strlen($a));
        $re = '/' . implode('|', $alts) . '/';
    }
    return preg_match($re, $t, $m) ? $of[$m[0]] : null;
}

function is_junk(string $t): bool {
    // "strap included / no strap", "no stickiness", "D-ring" describe a real bag: ignore those phrases
    $t = preg_replace('/(?:ストラップ|チャーム|パーツ|ショッパー|中敷き?|底板|保存箱)(?:なし|無し|無|付|つき|あり|有|欠品)'
        . '|(?:破れ|ベタつき|ベタ付き|ベタ|加水分解)(?:なし|無し|無)|(?:d|カラー)リング/u', '', $t) ?? $t;
    static $re = null;
    $re ??= '/' . implode('|', array_map(fn($w) => preg_quote($w, '/'), JUNK_WORDS)) . '/';
    return preg_match($re, $t) === 1;
}

// Keyword lines per brand, longest first: [brand => [[model id, words], ...]], plus exclusions per model.
function by_brand(array $models): array {
    $idx = [];
    foreach ($models as $id => $m) {
        foreach ($m['kw'] as $words) $idx[$m['brand']][] = [$id, $words, strlen(implode(' ', $words))];
    }
    // Catch-all models ("... (andre)") only get what no specific model takes
    $generic = fn($id) => (int)str_ends_with($models[$id]['name'], '(andre)');
    foreach ($idx as &$lines) usort($lines, fn($a, $b) => [$generic($a[0]), $b[2], $a[0]] <=> [$generic($b[0]), $a[2], $b[0]]);
    unset($lines);
    return $idx;
}

// Model id for a normalised text (null = no model). The longest matching keyword line wins,
// unless that model's exclusions match. $idx comes from by_brand().
function model_for(string $t, ?string $brand, array $idx, array $models): ?int {
    if ($brand === null || !isset($idx[$brand])) return null;
    foreach ($idx[$brand] as [$id, $words]) {
        if (!has_all($t, $words)) continue;
        foreach ($models[$id]['ex'] as $ex) if (has_all($t, $ex)) continue 2;
        return $id;
    }
    return null;
}

function yen_int(?string $s): ?int {
    $d = preg_replace('/\D/', '', (string)$s);
    return $d === '' ? null : (int)$d;
}

// Fixed-price listings with the same title and price are shown as one line ("× 45").
// Auctions are never merged: two auctions with the same title are two bags.
function dup_key(array $r): string {
    return substr(md5(preg_replace('/\s+/u', '', norm((string)$r['title'])) . '|' . yen_int($r['price_jpy'])), 0, 16);
}

// Seconds until an auction ends (negative = ended), null when the end time is unknown.
function seconds_left($time_left): ?int {
    $t = $time_left ? strtotime((string)$time_left) : false;
    return $t === false ? null : $t - time();
}

// The scraper gives StoreC items (32 hex digits) an auction link too, but they have a fixed price.
function is_auction(string $url): bool { return str_contains($url, 'item') && !preg_match('/itemCode=[0-9a-f]{32}$/', $url); }

// Listings from the targeted searches, by id, with the latest price. 'gone' = no longer in the search.
function target_rows(mysqli $db): array {
    $out = [];
    try {
        $res = $db->query('SELECT id, title, price_jpy, url, image, bids, time_left, first_seen, last_seen, missing_since FROM target_listings ORDER BY last_seen');
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() !== 1146) throw $e; // migration 007 has not been run
        return [];
    }
    foreach ($res as $r) {
        $out[$r['id']] = ['id' => $r['id'], 'title' => $r['title'], 'price_jpy' => '¥' . number_format((int)$r['price_jpy']), 'url' => $r['url'],
            'image' => $r['image'], 'bids' => $r['bids'], 'time_left' => $r['time_left'], 'found' => $r['first_seen'] ?? '',
            'checked' => $r['last_seen'], 'gone' => $r['missing_since']];
    }
    return $out;
}

// Calls $fn(row, brand, model_id, junk) (junk listings get a model_id too) for every listing the scraper has kept (the last 7 days).
// Streams the rows, so the 70,000 titles are never all in memory.
function scan_listings(mysqli $db, array $models, callable $fn): void {
    $idx = by_brand($models);
    $targets = target_rows($db);
    $one = function ($r) use ($idx, $models, $fn) {
        $t = norm((string)$r['title']);
        $brand = brand_of($t);
        $junk = is_junk($t);
        $fn($r, $brand, model_for($t, $brand, $idx, $models), $junk);
    };
    $res = $db->query('SELECT id, title, price_jpy, url, image, bids, time_left, found FROM scraper_items', MYSQLI_USE_RESULT);
    while ($r = $res->fetch_assoc()) {
        if (isset($targets[$r['id']])) { // the targeted search has a newer price, bids and end time
            $id = $r['id'];
            $r = ['found' => $r['found']] + $targets[$id];
            unset($targets[$id]);
        }
        $one($r);
    }
    $res->free();
    foreach ($targets as $r) $one($r);
}

// --- Cache of the matching (a full scan takes about 4 seconds on the Pi) ---
// One stats file and one file per model (a JSON line per listing), in the temp folder. Rebuilt when
// keywords or this file change; otherwise the pages show the cache and refresh it in the background
// (models_refresh.php) when it is older than CACHE_SECONDS. Prices and staples are not cached.
const CACHE_SECONDS = 300;

function cache_file(string $name): string { return sys_get_temp_dir() . '/bagtracker_models/' . $name; }

function cache_sig(array $models): string {
    $k = array_map(fn($m) => [$m['id'], $m['brand'], $m['name'], $m['keywords'], $m['exclude_keywords']], $models);
    return md5(json_encode(array_values($k)) . md5_file(__FILE__));
}

function cache_read(string $sig): ?array {
    $s = json_decode((string)@file_get_contents(cache_file('stats.json')), true);
    return is_array($s) && ($s['sig'] ?? '') === $sig ? $s : null;
}

// Cached stats; scans only if there is no usable cache, or if $max_age is given and it is older.
function model_stats(mysqli $db, array $models, ?int $max_age = null): array {
    $sig = cache_sig($models);
    $usable = fn($s) => $s !== null && ($max_age === null || time() - $s['built'] <= $max_age);
    $s = cache_read($sig);
    if ($usable($s)) return $s;

    $dir = dirname(cache_file('x'));
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $lock = fopen(cache_file('lock'), 'c');
    if (!$lock) throw new RuntimeException('Kan ikke skrive cache i ' . $dir);
    flock($lock, LOCK_EX);
    $s = cache_read($sig); // another request may have rebuilt it while we waited
    if ($usable($s)) return $s;

    $s = ['sig' => $sig, 'built' => time(), 'total' => 0, 'junk' => 0, 'no_brand' => 0, 'no_model' => 0, 'models' => [], 'unmatched' => []];
    $fh = [];
    $seen = [];
    foreach ($models as $id => $m) $fh[$id] = fopen(cache_file("$id.tmp"), 'w');
    scan_listings($db, $models, function ($r, $brand, $mid, $junk) use (&$s, $fh, &$seen) {
        $s['total']++;
        $write = fn($row) => fwrite($fh[$mid], json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE) . "\n");
        if ($junk) {
            $s['junk']++;
            if ($mid !== null) $write($r + ['junk' => 1]); // kept, so the model page can show what was sorted out
            return;
        }
        if ($brand === null) { $s['no_brand']++; return; }
        if ($mid === null) {
            $s['no_model']++;
            $s['unmatched'][] = ['title' => $r['title'], 'price_jpy' => $r['price_jpy'], 'url' => $r['url'], 'found' => $r['found']];
            if (count($s['unmatched']) > 400) $s['unmatched'] = newest($s['unmatched'], 40);
            return;
        }
        $write($r);
        if (!empty($r['gone'])) return; // still listed on the model page, but never counted as a find
        if (is_auction((string)$r['url'])) {
            $s['models'][$mid]['auctions'] = ($s['models'][$mid]['auctions'] ?? 0) + 1;
            $left = seconds_left($r['time_left']);
            if (is_open($left) && ($p = yen_int($r['price_jpy']))) $s['models'][$mid]['bids'][] = [$p, $left === null ? null : time() + $left];
        } else {
            $s['models'][$mid]['fixed'] = ($s['models'][$mid]['fixed'] ?? 0) + 1;
            $k = $mid . dup_key($r);
            if (!isset($seen[$k]) && ($p = yen_int($r['price_jpy']))) $s['models'][$mid]['prices'][] = $p;
            $seen[$k] = true;
        }
    });
    $s['unmatched'] = newest($s['unmatched'], 40);
    foreach ($fh as $id => $f) { fclose($f); rename(cache_file("$id.tmp"), cache_file("$id.jsonl")); }
    file_put_contents(cache_file('stats.tmp'), json_encode($s, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE));
    rename(cache_file('stats.tmp'), cache_file('stats.json'));
    return $s;
}

function newest(array $rows, int $n): array {
    usort($rows, fn($a, $b) => strcmp((string)$b['found'], (string)$a['found']));
    return array_slice($rows, 0, $n);
}

// Calls $fn(row) for every cached listing of one model. Call model_stats() first.
function model_listings(int $id, callable $fn): void {
    $f = @fopen(cache_file("$id.jsonl"), 'r');
    if (!$f) return;
    while (($line = fgets($f)) !== false) if (is_array($r = json_decode($line, true))) $fn($r);
    fclose($f);
}

// "Opdateret ..." line. The page keeps itself up to date: when the cache is older than CACHE_SECONDS it
// is refreshed in the background and the page reloads, also in a tab left open, every CACHE_SECONDS.
// Open foldouts and the scroll position are kept. It waits while you type in a field (it would lose
// what you typed) and on a page that answers a form (reloading would send it again).
function cache_note(array $s): void {
    $age = max(0, time() - $s['built']);
    $old = $age > CACHE_SECONDS;
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    echo '<p class="muted" id="cache-note">Opdateret for ' . intdiv($age, 60) . ' min siden.' . ($old ? ' Henter nye annoncer …' : '') . '</p>';
    ?>
<script>
(() => {
    const note = document.getElementById('cache-note');
    const key = 'models-view:' + location.pathname + location.search;
    const details = () => [...document.querySelectorAll('details')];
    try { // restore the view from before an automatic reload
        const v = JSON.parse(sessionStorage.getItem(key) || 'null');
        sessionStorage.removeItem(key);
        if (v) {
            details().forEach((d, i) => { d.open = v.open.includes(i); });
            window.scrollTo(0, v.y);
        }
    } catch (e) {}
    let changed = <?= $post ? 'true' : 'false' ?>;
    document.addEventListener('input', () => { changed = true; });
    const busy = () => changed || !!document.activeElement?.matches('input, textarea, select');
    const reload = () => {
        try {
            sessionStorage.setItem(key, JSON.stringify({y: window.scrollY, open: details().flatMap((d, i) => d.open ? [i] : [])}));
        } catch (e) {}
        location.reload();
    };
    const reloadWhenFree = () => {
        if (!busy()) return reload();
        note.innerHTML = 'Nye annoncer er klar. Siden opdaterer, når du er færdig med at skrive. <a href="" style="color:#f0ad4e">Vis dem nu</a>';
        setTimeout(reloadWhenFree, 5000);
    };
    const refresh = () => fetch('models_refresh.php', {method: 'POST'}).then(r => {
        if (!r.ok) throw 0;
        reloadWhenFree();
    }).catch(() => {
        note.textContent = 'Kunne ikke hente nye annoncer. Prøver igen om et minut.';
        setTimeout(refresh, 60000);
    });
    setTimeout(refresh, <?= $old ? 0 : (CACHE_SECONDS - $age + 1) * 1000 ?>);
})();
</script>
<?php
}

// Cost assumptions, from your own packages and sales.
function cost_params(mysqli $db): array {
    $p = $db->query("SELECT
        (SELECT SUM(amount + import_amount) FROM shipping s WHERE EXISTS (SELECT 1 FROM items i WHERE i.shipment_id = s.id)) AS pkg,
        (SELECT SUM(buy_price) FROM items WHERE shipment_id IS NOT NULL) AS pkg_buy,
        (SELECT SUM(platform_fee + sale_shipping_cost) FROM items WHERE status = 'solgt' AND sell_price > 0) AS sale_costs,
        (SELECT SUM(sell_price) FROM items WHERE status = 'solgt' AND sell_price > 0) AS sales")->fetch_assoc();
    return [
        'rate' => 0.047, // DKK per JPY, same as the monitor
        'overhead' => $p['pkg_buy'] > 0 ? (float)$p['pkg'] / (float)$p['pkg_buy'] : 0.45,   // freight + VAT/duty share of buy price
        'sale_cost' => $p['sales'] > 0 ? (float)$p['sale_costs'] / (float)$p['sales'] : 0.0, // platform fee + shipping share of sale price
    ];
}

// What a listing at $jpy costs you once the bag is in Denmark.
function landed_dkk(int $jpy, array $c): float {
    return $jpy * $c['rate'] * (1 + $c['overhead']) + (MP_FEE_JPY + DOMESTIC_SHIP_JPY) * $c['rate'];
}

// Profit when bought at $jpy and sold at $sale.
function expected_profit(int $jpy, float $sale, array $c): float {
    return $sale * (1 - $c['sale_cost']) - landed_dkk($jpy, $c);
}

// A find = a listing at or under the max bid. Auctions count until they end, however long they have left
// (the owner wants to see new ones at once). Unknown end time counts as open.
function is_open(?int $left): bool { return $left === null || $left > 0; }

// Minimum profit for a model: its own, else the page's default.
function target_for(array $m, int $default): float {
    return $m['min_profit'] !== null ? (float)$m['min_profit'] : (float)$default;
}

// Highest price in JPY that still leaves $target kr profit.
function max_bid_jpy(float $sale, float $target, array $c): ?int {
    $v = ($sale * (1 - $c['sale_cost']) - $target - (MP_FEE_JPY + DOMESTIC_SHIP_JPY) * $c['rate']) / ($c['rate'] * (1 + $c['overhead']));
    return $v > 0 ? (int)(floor($v / 500) * 500) : null;
}

// Your own bags per model: sold count, median sale price, average profit.
function own_sales(mysqli $db, array $models): array {
    $out = [];
    $idx = by_brand($models);
    foreach ($db->query("SELECT brand, type, status, sell_price, cost_price, platform_fee, sale_shipping_cost FROM items_inventory") as $r) {
        $t = norm($r['brand'] . ' ' . $r['type']);
        $brand = null;
        foreach (BRAND_ALIASES as $b => $aliases) if (strcasecmp($b, trim($r['brand'])) === 0 || in_array(norm(trim($r['brand'])), $aliases, true)) $brand = $b;
        $id = model_for($t, $brand ?? brand_of($t), $idx, $models);
        if ($id === null) continue;
        $o = &$out[$id];
        $o['bought'] = ($o['bought'] ?? 0) + 1;
        if ($r['status'] === 'solgt' && $r['sell_price'] > 0) {
            $o['prices'][] = (float)$r['sell_price'];
            $o['profits'][] = (float)$r['sell_price'] - (float)$r['cost_price'] - (float)$r['platform_fee'] - (float)$r['sale_shipping_cost'];
        }
        unset($o);
    }
    foreach ($out as &$o) {
        $o['sold'] = count($o['prices'] ?? []);
        $o['median'] = $o['sold'] ? median($o['prices']) : null;
        $o['avg_profit'] = $o['sold'] ? array_sum($o['profits']) / $o['sold'] : null;
    }
    return $out;
}

function median(array $v): ?float { return quantile($v, 0.5); }

function quantile(array $v, float $q): ?float {
    if (!$v) return null;
    sort($v);
    $pos = (count($v) - 1) * $q;
    $lo = (int)floor($pos);
    $hi = (int)ceil($pos);
    return $v[$lo] + ($v[$hi] - $v[$lo]) * ($pos - $lo);
}

// Expected sale price for a model and where it comes from. One or two own sales are too few to base a
// max bid on: without your own price such a model has none (its pages then show every open listing).
function expected_sale(array $m, ?array $own): array {
    if ($own && $own['sold'] >= MIN_OWN_SALES) return [$own['median'], 'dine ' . $own['sold'] . ' salg'];
    if ($m['guide_sell_price'] !== null) return [(float)$m['guide_sell_price'], 'din pris'];
    if ($own && $own['sold'] > 0) return [null, 'kun ' . $own['sold'] . ' salg'];
    return [null, ''];
}

function yen($n): string { return $n === null ? '–' : '¥' . number_format((float)$n, 0, ',', '.'); }
