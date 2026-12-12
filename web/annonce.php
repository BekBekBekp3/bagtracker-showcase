<?php
// Listing for one bag: text, photos and where it is listed (multi-poster).
require_once __DIR__ . '/lib.php';

const MAX_PHOTOS = 20;
const MAX_PHOTO_BYTES = 6 * 1024 * 1024;

// Kind of bag for the suggested texts: [Danish, English, Depop hashtag]. Guessed from the model name.
const BAG_KINDS = [
    ''          => ['', '', ''],
    'handbag'   => ['håndtaske', 'Handbag', 'handbag'],
    'shoulder'  => ['skuldertaske', 'Shoulder Bag', 'shoulderbag'],
    'crossbody' => ['crossbody taske', 'Crossbody Bag', 'crossbody'],
    'tote'      => ['tote bag', 'Tote Bag', 'totebag'],
    'bucket'    => ['bucket bag', 'Bucket Bag', 'bucketbag'],
    'boston'    => ['Boston taske', 'Boston Bag', 'bostonbag'],
    'pochette'  => ['pochette', 'Pochette Clutch', 'pochette'],
    'travel'    => ['rejsetaske', 'Travel Bag', 'travelbag'],
    'backpack'  => ['rygsæk', 'Backpack', 'backpack'],
    'wallet'    => ['pung', 'Wallet', 'wallet'],
];

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $db->prepare('SELECT * FROM items_inventory WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();
if (!$item) {
    http_response_code(404);
    page_header('Vare ikke fundet', 'items.php');
    echo '<p>Varen findes ikke. <a href="items.php">Tilbage til lageret</a></p>';
    page_footer();
    exit();
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

function in_dec_or_null(string $k): ?float { return in_str($k) === '' ? null : in_money($k); }
function in_str_or_null(string $k, int $max): ?string {
    $v = in_str($k);
    return $v === '' ? null : mb_substr($v, 0, $max);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_listing') {
        $cond = in_str('item_condition');
        $f = [
            'title' => mb_substr(in_str('title'), 0, 150),
            'description' => trim((string)($_POST['description'] ?? '')),
            'item_condition' => isset(CONDITIONS[$cond]) ? $cond : null,
            'color' => in_str_or_null('color', 50),
            'material' => in_str_or_null('material', 80),
            'width_cm' => in_dec_or_null('width_cm'),
            'height_cm' => in_dec_or_null('height_cm'),
            'depth_cm' => in_dec_or_null('depth_cm'),
            'date_code' => in_str_or_null('date_code', 50),
            'included' => in_str_or_null('included', 255),
            'price' => in_dec_or_null('price'),
        ];
        $stmt = $db->prepare('INSERT INTO item_listing (item_id, title, description, item_condition, color, material,
                width_cm, height_cm, depth_cm, date_code, included, price)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description),
                item_condition = VALUES(item_condition), color = VALUES(color), material = VALUES(material),
                width_cm = VALUES(width_cm), height_cm = VALUES(height_cm), depth_cm = VALUES(depth_cm),
                date_code = VALUES(date_code), included = VALUES(included), price = VALUES(price)');
        $stmt->bind_param('isssssdddssd', $id, $f['title'], $f['description'], $f['item_condition'], $f['color'],
            $f['material'], $f['width_cm'], $f['height_cm'], $f['depth_cm'], $f['date_code'], $f['included'], $f['price']);
        $stmt->execute();
        header("Location: annonce.php?id=$id&saved=1");
        exit();
    }

    // Photos are resized to JPEG in the browser and uploaded one at a time
    if ($action === 'upload') {
        $file = $_FILES['photo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) json_out(['error' => 'Upload fejlede'], 400);
        if ($file['size'] > MAX_PHOTO_BYTES) json_out(['error' => 'Billedet er for stort'], 400);
        $info = @getimagesize($file['tmp_name']);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) json_out(['error' => 'Kun JPEG'], 400);
        $count = (int)$db->query("SELECT COUNT(*) FROM item_photos WHERE item_id = $id")->fetch_row()[0];
        if ($count >= MAX_PHOTOS) json_out(['error' => 'Højst ' . MAX_PHOTOS . ' billeder'], 400);

        $name = $id . '_' . bin2hex(random_bytes(8)) . '.jpg';
        if (!move_uploaded_file($file['tmp_name'], PHOTO_DIR . '/' . $name)) json_out(['error' => 'Kunne ikke gemme filen'], 500);
        $stmt = $db->prepare('INSERT INTO item_photos (item_id, filename, position) VALUES (?, ?, ?)');
        $stmt->bind_param('isi', $id, $name, $count);
        $stmt->execute();
        json_out(['id' => $db->insert_id, 'filename' => $name]);
    }

    if ($action === 'reorder') {
        $order = array_map('intval', (array)($_POST['order'] ?? []));
        $stmt = $db->prepare('UPDATE item_photos SET position = ? WHERE id = ? AND item_id = ?');
        foreach ($order as $pos => $photo_id) {
            $stmt->bind_param('iii', $pos, $photo_id, $id);
            $stmt->execute();
        }
        json_out(['ok' => true]);
    }

    if ($action === 'delete_photo') {
        $photo_id = (int)($_POST['photo_id'] ?? 0);
        $stmt = $db->prepare('SELECT filename FROM item_photos WHERE id = ? AND item_id = ?');
        $stmt->bind_param('ii', $photo_id, $id);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            $stmt = $db->prepare('DELETE FROM item_photos WHERE id = ?');
            $stmt->bind_param('i', $photo_id);
            $stmt->execute();
            @unlink(PHOTO_DIR . '/' . $row['filename']);
        }
        header("Location: annonce.php?id=$id#billeder");
        exit();
    }

    if ($action === 'add_listing') {
        $platform = in_str('platform');
        $url = in_str_or_null('url', 500);
        $price = in_dec_or_null('price');
        $listed_at = in_date('listed_at') ?? date('Y-m-d');
        if (!isset(PLATFORMS[$platform])) $errors[] = 'Vælg en platform.';
        if ($url !== null && !preg_match('~^https?://~i', $url)) $errors[] = 'Linket skal starte med http:// eller https://';
        if (!$errors) {
            $stmt = $db->prepare('INSERT INTO item_listings (item_id, platform, price, url, listed_at) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('isdss', $id, $platform, $price, $url, $listed_at);
            $stmt->execute();
            // The bag is now listed (unless it is already sold)
            $stmt = $db->prepare("UPDATE items SET status = 'listet', listed_at = COALESCE(listed_at, ?)
                WHERE id = ? AND status IN ('købt','på_vej','modtaget','autentificeret','returneret')");
            $stmt->bind_param('si', $listed_at, $id);
            $stmt->execute();
            header("Location: annonce.php?id=$id#listet");
            exit();
        }
    }

    if ($action === 'listing_status') {
        $listing_id = (int)($_POST['listing_id'] ?? 0);
        $status = in_str('status');
        if (isset(LISTING_STATUSES[$status])) {
            $stmt = $db->prepare("UPDATE item_listings SET status = ?, removed_at = IF(? = 'aktiv', NULL, COALESCE(removed_at, CURDATE()))
                WHERE id = ? AND item_id = ?");
            $stmt->bind_param('ssii', $status, $status, $listing_id, $id);
            $stmt->execute();
        }
        header("Location: annonce.php?id=$id#listet");
        exit();
    }

    if ($action === 'delete_listing') {
        $listing_id = (int)($_POST['listing_id'] ?? 0);
        $stmt = $db->prepare('DELETE FROM item_listings WHERE id = ? AND item_id = ?');
        $stmt->bind_param('ii', $listing_id, $id);
        $stmt->execute();
        header("Location: annonce.php?id=$id#listet");
        exit();
    }
}

$stmt = $db->prepare('SELECT * FROM item_listing WHERE item_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$listing = $stmt->get_result()->fetch_assoc() ?: [
    'title' => '', 'description' => '', 'item_condition' => null, 'color' => null, 'material' => null,
    'width_cm' => null, 'height_cm' => null, 'depth_cm' => null, 'date_code' => null, 'included' => null, 'price' => null,
];
$photos = $db->query("SELECT * FROM item_photos WHERE item_id = $id ORDER BY position, id")->fetch_all(MYSQLI_ASSOC);
$listings = $db->query("SELECT * FROM item_listings WHERE item_id = $id ORDER BY status = 'aktiv' DESC, listed_at DESC, id DESC")->fetch_all(MYSQLI_ASSOC);
$active_platforms = array_column(array_filter($listings, fn($l) => $l['status'] === 'aktiv'), 'platform');

function num_val($v): string { return $v === null ? '' : rtrim(rtrim((string)$v, '0'), '.'); }

page_header('Annonce ' . $item['sku'], 'items.php');
?>
        <style>
            .photos { display:flex; flex-wrap:wrap; gap:10px; margin:12px 0; }
            .photo { position:relative; width:120px; height:120px; border-radius:8px; overflow:hidden; border:2px solid #333; cursor:grab; background:#111; }
            .photo img { width:100%; height:100%; object-fit:cover; display:block; pointer-events:none; }
            .photo.dragging { opacity:.4; }
            .photo .pos { position:absolute; top:4px; left:4px; background:rgba(0,0,0,.7); color:#fff; font-size:11px; padding:1px 6px; border-radius:8px; }
            .photo form { position:absolute; top:2px; right:2px; }
            .photo button { background:rgba(0,0,0,.7); color:#fff; border:none; border-radius:50%; width:24px; height:24px; cursor:pointer; }
            .dropzone { border:2px dashed #444; border-radius:8px; padding:20px; text-align:center; color:#aaa; cursor:pointer; }
            .dropzone.over { border-color:#f0ad4e; color:#fff; }
            .inv textarea { width:100%; box-sizing:border-box; min-height:220px; font-family:inherit; line-height:1.5; }
            .copy-row { display:flex; gap:8px; flex-wrap:wrap; margin-top:12px; }
            .chip { display:inline-block; padding:3px 10px; border-radius:12px; background:#1f2b3d; color:#8ab4f0; font-size:12px; font-weight:600; margin-right:4px; }
        </style>

        <section class="page-intro">
            <div class="section-header">
                <span><a href="item.php?id=<?= $id ?>" class="muted">← <?= h($item['sku']) ?></a></span>
                <h1>Annonce · <?= h($item['brand']) ?> <?= h($item['type']) ?></h1>
                <p>Skriv annoncen én gang. Chrome-udvidelsen bruger den til at udfylde Vinted og Vestiaire.
                <?php if ($active_platforms): ?><br>Listet på: <?php foreach ($active_platforms as $pl): ?><span class="chip"><?= h(PLATFORMS[$pl]) ?></span><?php endforeach; ?><?php endif; ?></p>
            </div>
        </section>

        <?php if (isset($_GET['saved'])): ?><div class="notice">Annoncen er gemt.</div><?php endif; ?>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

        <form method="POST" id="listing-form">
            <input type="hidden" name="action" value="save_listing">
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="fieldsets">
                <fieldset>
                    <legend>Detaljer</legend>
                    <div class="field">
                        <label for="f_cond">Stand</label>
                        <select id="f_cond" name="item_condition">
                            <option value="">–</option>
                            <?php foreach (CONDITIONS as $k => $label): ?><option value="<?= h($k) ?>" <?= $listing['item_condition'] === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label for="f_color">Farve</label><input id="f_color" name="color" value="<?= h($listing['color']) ?>" placeholder="Brun"></div>
                    <div class="field"><label for="f_material">Materiale</label><input id="f_material" name="material" value="<?= h($listing['material']) ?>" placeholder="Monogram canvas"></div>
                    <div class="field"><label for="f_code">Datokode</label><input id="f_code" name="date_code" value="<?= h($listing['date_code']) ?>" placeholder="AR1012"></div>
                    <div class="field"><label for="f_incl">Medfølger</label><input id="f_incl" name="included" value="<?= h($listing['included']) ?>" placeholder="Dustbag"></div>
                </fieldset>
                <fieldset>
                    <legend>Mål og pris</legend>
                    <div style="display:flex; gap:8px;">
                        <div class="field"><label for="f_w">Bredde (cm)</label><input id="f_w" name="width_cm" type="number" step="0.5" min="0" value="<?= h(num_val($listing['width_cm'])) ?>"></div>
                        <div class="field"><label for="f_h">Højde (cm)</label><input id="f_h" name="height_cm" type="number" step="0.5" min="0" value="<?= h(num_val($listing['height_cm'])) ?>"></div>
                        <div class="field"><label for="f_d">Dybde (cm)</label><input id="f_d" name="depth_cm" type="number" step="0.5" min="0" value="<?= h(num_val($listing['depth_cm'])) ?>"></div>
                    </div>
                    <div class="field"><label for="f_price">Pris (DKK)</label><input id="f_price" name="price" type="number" step="1" min="0" value="<?= h(num_val($listing['price'])) ?>"><small class="muted">Kostpris: <?= kr($item['cost_price']) ?></small></div>
                </fieldset>
            </div>

            <fieldset style="margin-top:16px;">
                <legend>Tekst</legend>
                <div class="field"><label for="f_title">Titel</label><input id="f_title" name="title" maxlength="150" value="<?= h($listing['title']) ?>"></div>
                <div class="field"><label for="f_desc">Beskrivelse</label><textarea id="f_desc" name="description"><?= h($listing['description']) ?></textarea></div>
                <div class="copy-row">
                    <label class="muted" for="f_kind">Type</label>
                    <select id="f_kind"><?php foreach (BAG_KINDS as $k => [$da]): ?><option value="<?= h($k) ?>"><?= h($da === '' ? '–' : $da) ?></option><?php endforeach; ?></select>
                    <label class="muted"><input type="checkbox" id="f_vintage" checked> Vintage</label>
                    <button type="button" class="btn btn-secondary btn-sm" id="suggest">Lav forslag til alle platforme</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="f_title">Kopiér titel</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="f_desc">Kopiér beskrivelse</button>
                </div>
                <small class="muted">Titel og beskrivelse ovenfor er til Vinted (dansk) og bliver gemt. Teksterne nedenfor laves ud fra felterne, hver gang du klikker, og gemmes ikke.</small>
            </fieldset>

            <fieldset style="margin-top:16px;" id="platform-texts" hidden>
                <legend>Til de andre platforme</legend>
                <div class="field"><label for="p_ebay_title">eBay-titel (engelsk) <span class="muted" id="p_ebay_count"></span></label><input id="p_ebay_title" maxlength="80"></div>
                <div class="field"><label for="p_ebay_specs">eBay item specifics (udfyld alle felterne på eBay)</label><textarea id="p_ebay_specs" style="min-height:120px;"></textarea></div>
                <div class="field"><label for="p_en_desc">Beskrivelse på engelsk (eBay og Vestiaire)</label><textarea id="p_en_desc"></textarea></div>
                <div class="field"><label for="p_depop">Depop (beskrivelse med 5 hashtags)</label><textarea id="p_depop"></textarea></div>
                <div class="copy-row">
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="p_ebay_title">Kopiér eBay-titel</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="p_ebay_specs">Kopiér item specifics</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="p_en_desc">Kopiér engelsk beskrivelse</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="p_depop">Kopiér Depop</button>
                </div>
                <small class="muted">Vestiaire laver selv titlen ud fra brand, model og materiale, så udfyld de felter der. Brug ikke hashtags på Vinted og eBay: Vinted har ingen hashtags, og på eBay tæller ord, der ikke beskriver tasken, som spam.</small>
            </fieldset>
            <div class="actions"><button type="submit" class="btn btn-primary">Gem annonce</button></div>
        </form>

        <h2 id="billeder">Billeder (<?= count($photos) ?>/<?= MAX_PHOTOS ?>)</h2>
        <p class="muted">Træk for at ændre rækkefølgen. Det første billede er forsiden.</p>
        <div class="photos" id="photos">
            <?php foreach ($photos as $i => $ph): ?>
            <div class="photo" draggable="true" data-id="<?= $ph['id'] ?>">
                <span class="pos"><?= $i + 1 ?></span>
                <img src="photo.php?f=<?= h($ph['filename']) ?>" alt="">
                <form method="POST" onsubmit="return confirm('Slet billedet?');">
                    <input type="hidden" name="action" value="delete_photo">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="photo_id" value="<?= $ph['id'] ?>">
                    <button type="submit" title="Slet">×</button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if (count($photos) < MAX_PHOTOS): ?>
        <label class="dropzone" id="dropzone">
            <input type="file" id="photo-input" accept="image/*" multiple hidden>
            Klik eller træk billeder hertil
            <div id="upload-status" class="muted" style="margin-top:6px;"></div>
        </label>
        <?php endif; ?>

        <h2 id="listet">Listet på</h2>
        <?php if ($listings): ?>
        <div class="table-wrap">
        <table>
            <tr><th>Platform</th><th class="num">Pris</th><th>Listet</th><th>Status</th><th>Link</th><th></th></tr>
            <?php foreach ($listings as $l): ?>
            <tr>
                <td><?= h(PLATFORMS[$l['platform']]) ?></td>
                <td class="num"><?= kr($l['price']) ?></td>
                <td><?= date_dk($l['listed_at']) ?></td>
                <td><?= h(LISTING_STATUSES[$l['status']]) ?><?= $l['removed_at'] ? ' <small class="muted">' . date_dk($l['removed_at']) . '</small>' : '' ?></td>
                <td><?php if ($l['url']): ?><a class="row-link" href="<?= h($l['url']) ?>" target="_blank" rel="noopener">Åbn ↗</a><?php else: ?>–<?php endif; ?></td>
                <td style="display:flex; gap:6px;">
                    <form method="POST">
                        <input type="hidden" name="action" value="listing_status">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="listing_id" value="<?= $l['id'] ?>">
                        <?php if ($l['status'] === 'aktiv'): ?>
                            <button type="submit" name="status" value="fjernet" class="btn btn-secondary btn-sm">Fjernet</button>
                        <?php else: ?>
                            <button type="submit" name="status" value="aktiv" class="btn btn-secondary btn-sm">Aktiv igen</button>
                        <?php endif; ?>
                    </form>
                    <form method="POST" onsubmit="return confirm('Slet linjen?');">
                        <input type="hidden" name="action" value="delete_listing">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="listing_id" value="<?= $l['id'] ?>">
                        <button type="submit" class="btn btn-secondary btn-sm">Slet</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
        <?php else: ?>
            <p class="muted">Ikke listet nogen steder endnu.</p>
        <?php endif; ?>

        <form method="POST" class="toolbar" style="background:#1e1e1e; border:1px solid #333; border-radius:8px; padding:12px;">
            <input type="hidden" name="action" value="add_listing">
            <input type="hidden" name="id" value="<?= $id ?>">
            <select name="platform" required>
                <option value="">Platform</option>
                <?php foreach (PLATFORMS as $k => $label): ?><option value="<?= h($k) ?>"><?= h($label) ?></option><?php endforeach; ?>
            </select>
            <input name="price" type="number" step="1" min="0" placeholder="Pris" value="<?= h(num_val($listing['price'])) ?>" style="width:100px;">
            <input name="url" type="url" placeholder="Link til annoncen" style="flex:1; min-width:200px;">
            <input name="listed_at" type="date" value="<?= date('Y-m-d') ?>">
            <button type="submit" class="btn btn-primary">Tilføj</button>
        </form>

        <script>
        (function () {
            const ITEM_ID = <?= $id ?>;
            const BRAND = <?= json_encode($item['brand'], JSON_UNESCAPED_UNICODE) ?>;
            const MODEL = <?= json_encode($item['type'], JSON_UNESCAPED_UNICODE) ?>;
            const CONDITIONS = <?= json_encode(CONDITIONS, JSON_UNESCAPED_UNICODE) ?>;
            const $ = id => document.getElementById(id);

            // Copy buttons
            document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
                await navigator.clipboard.writeText($(b.dataset.copy).value);
                const t = b.textContent; b.textContent = 'Kopieret ✓'; setTimeout(() => b.textContent = t, 1200);
            }));

            // --- Suggested texts per platform, from the fields ---
            // Buyers search on brand + model + size + material + kind of bag, so those go first in titles.
            // No keyword lists: Vinted has no hashtags and eBay counts unrelated words as spam.
            const KINDS = <?= json_encode(BAG_KINDS, JSON_UNESCAPED_UNICODE) ?>;
            const COND_EN = {ny_med_mærke: 'New with tags', ny_uden_mærke: 'New without tags', meget_god: 'Very good', god: 'Good', tilfredsstillende: 'Fair'};
            const COLORS = { // Danish -> English
                brun: 'Brown', sort: 'Black', hvid: 'White', beige: 'Beige', creme: 'Cream', 'rød': 'Red', 'blå': 'Blue',
                navy: 'Navy', 'grøn': 'Green', 'grå': 'Grey', pink: 'Pink', 'lyserød': 'Pink', gul: 'Yellow', orange: 'Orange',
                lilla: 'Purple', guld: 'Gold', 'sølv': 'Silver', multi: 'Multicolour', flerfarvet: 'Multicolour', camel: 'Camel', bordeaux: 'Burgundy',
            };
            const KIND_RULES = [ // first match in the model name wins
                [/keepall|travel|duffle/i, 'travel'], [/boston/i, 'boston'], [/(^|\s)no[eé](\s|$)|bucket/i, 'bucket'],
                [/tote|fourre|herbag|neverfull|cabas/i, 'tote'], [/pochette|pouch|clutch/i, 'pochette'],
                [/wallet|pung|portefeuille/i, 'wallet'], [/backpack|rygs[æa]k/i, 'backpack'],
                [/crossbody|messenger|jeune fille|musette/i, 'crossbody'],
                [/shoulder|jackie|abbey|baguette|mamma|josephine|nylon/i, 'shoulder'],
                [/speedy|alma|vanity|handbag|bag|lady|kelly|birkin/i, 'handbag'],
            ];
            // "louis vuitton" and "PRADA" get capitals; mixed spellings ("Off-White") and short ones ("AMI") are kept
            const titleCase = s => s.replace(/\S+/g, w => w === w.toLowerCase() || (w.length > 3 && w === w.toUpperCase())
                ? w[0].toUpperCase() + w.slice(1).toLowerCase() : w);
            const brandName = titleCase(BRAND.trim()).replace(/\bHermes\b/, 'Hermès').replace(/\bDe\b/, 'de');
            const modelName = MODEL.trim().replace(/\bnoe\b/i, 'Noé');
            const kindGuess = (KIND_RULES.find(([re]) => re.test(MODEL)) || [, ''])[1];
            $('f_kind').value = kindGuess;

            // Joins parts, leaving out a part that is already there or whose first word is ("Hermès Tote" + "tote bag")
            const join = parts => parts.filter(Boolean).reduce((out, p) => {
                const low = out.toLowerCase(), first = p.toLowerCase().split(/\s+/)[0];
                return low.includes(p.toLowerCase()) || low.split(/\s+/).includes(first) ? out : (out ? out + ' ' : '') + p;
            }, '');
            const fit = (parts, max) => { // drops words from the end until it fits
                parts = parts.filter(Boolean);
                let s = join(parts);
                while (s.length > max && parts.length > 2) { parts.pop(); s = join(parts); }
                return s.slice(0, max);
            };
            const tag = s => '#' + s.toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, '');

            $('suggest').addEventListener('click', () => {
                const v = id => $(id).value.trim();
                const kind = KINDS[$('f_kind').value] || ['', '', ''];
                const vintage = $('f_vintage').checked;
                const material = v('f_material');
                const color = v('f_color');
                const colorEn = COLORS[color.toLowerCase()] || titleCase(color || '');
                const condKey = $('f_cond').value;
                const dims = [v('f_w'), v('f_h'), v('f_d')].filter(Boolean).join(' x ');
                const head = join([brandName, modelName]);

                // Vinted, Danish
                // No Danish kind word when the model name already says it in English ("Handbag VIP")
                const kindDa = kind[1] && MODEL.toLowerCase().includes(kind[1].toLowerCase().split(' ')[0]) ? '' : kind[0];
                const titleDa = fit([brandName, modelName, material, vintage ? 'vintage' : '', kindDa, color.toLowerCase()], 70);
                const da = [titleDa, ''];
                if (CONDITIONS[condKey]) da.push(`Stand: ${CONDITIONS[condKey]}`);
                if (material) da.push(`Materiale: ${material}`);
                if (color) da.push(`Farve: ${color}`);
                if (dims) da.push(`Mål: ${dims} cm (B x H x D)`);
                if (v('f_code')) da.push(`Datokode: ${v('f_code')}`);
                if (v('f_incl')) da.push(`Medfølger: ${v('f_incl')}`);
                da.push('', `100% ægte ${head}${vintage ? ', vintage' : ''}. Importeret fra Japan og tjekket før salg.`,
                    'Se alle billeder for stand. Skriv gerne ved spørgsmål.');

                // English, for eBay, Vestiaire and Depop
                const en = [join([brandName, modelName, material, kind[1]]), ''];
                if (COND_EN[condKey]) en.push(`Condition: ${COND_EN[condKey]}`);
                if (material) en.push(`Material: ${material}`);
                if (colorEn) en.push(`Colour: ${colorEn}`);
                if (dims) en.push(`Size: ${dims} cm (W x H x D)`);
                if (v('f_code')) en.push(`Date code: ${v('f_code')}`);
                if (v('f_incl')) en.push(`Included: ${v('f_incl')}`);
                en.push('', `100% authentic${vintage ? ' vintage' : ''} ${head}, sourced in Japan and checked before sale.`,
                    'Please see all photos for condition. Feel free to ask any questions.');

                const ebayTitle = fit([brandName, modelName, material, kind[1], colorEn, vintage ? 'Vintage' : '', 'Authentic'], 80);
                const specs = [
                    ['Brand', brandName], ['Product Line', modelName], ['Style', kind[1]], ['Exterior Material', material],
                    ['Exterior Colour', colorEn], ['Dimensions', dims ? dims + ' cm' : ''], ['Date code', v('f_code')],
                    ['Vintage', vintage ? 'Yes' : 'No'], ['Condition', COND_EN[condKey] || ''],
                ].filter(([, x]) => x).map(([k, x]) => `${k}: ${x}`);

                const tags = [...new Set([brandName, modelName.replace(/\d+/g, ''), material.split(' ')[0], vintage ? 'vintage' : '', kind[2] || 'designerbag', 'designerbag']
                    .filter(Boolean).map(tag).filter(t => t.length > 3))].slice(0, 5);

                if (($('f_title').value.trim() || $('f_desc').value.trim()) && !confirm('Overskriv titel og beskrivelse til Vinted?')) return;
                $('f_title').value = titleDa.slice(0, 150);
                $('f_desc').value = da.join('\n');
                $('p_ebay_title').value = ebayTitle;
                $('p_ebay_count').textContent = `(${ebayTitle.length}/80 tegn)`;
                $('p_ebay_specs').value = specs.join('\n');
                $('p_en_desc').value = en.join('\n');
                $('p_depop').value = en.join('\n') + '\n\n' + tags.join(' ');
                $('platform-texts').hidden = false;
            });

            // Upload: resize to max 1600 px JPEG in the browser, then send one at a time
            const input = $('photo-input'), zone = $('dropzone'), status = $('upload-status');
            function resize(file) {
                return new Promise((resolve, reject) => {
                    const img = new Image();
                    img.onload = () => {
                        const scale = Math.min(1, 1600 / Math.max(img.width, img.height));
                        const c = document.createElement('canvas');
                        c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
                        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                        URL.revokeObjectURL(img.src);
                        c.toBlob(b => b ? resolve(b) : reject(new Error('Kunne ikke læse billedet')), 'image/jpeg', 0.88);
                    };
                    img.onerror = () => reject(new Error('Kunne ikke læse ' + file.name));
                    img.src = URL.createObjectURL(file);
                });
            }
            async function upload(files) {
                let n = 0;
                for (const file of files) {
                    status.textContent = `Uploader ${++n} af ${files.length}…`;
                    try {
                        const fd = new FormData();
                        fd.append('action', 'upload'); fd.append('id', ITEM_ID);
                        fd.append('photo', await resize(file), 'photo.jpg');
                        const r = await fetch('annonce.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                        const j = await r.json().catch(() => ({ error: 'Uventet svar fra serveren' }));
                        if (!r.ok || j.error) throw new Error(j.error || 'Upload fejlede');
                    } catch (e) {
                        status.textContent = e.message;
                        return;
                    }
                }
                location.hash = 'billeder';
                location.reload();
            }
            if (input) {
                input.addEventListener('change', () => upload(Array.from(input.files)));
                ['dragenter', 'dragover'].forEach(ev => zone.addEventListener(ev, e => { if (e.dataTransfer.types.includes('Files')) { e.preventDefault(); zone.classList.add('over'); } }));
                ['dragleave', 'drop'].forEach(ev => zone.addEventListener(ev, () => zone.classList.remove('over')));
                zone.addEventListener('drop', e => { e.preventDefault(); upload(Array.from(e.dataTransfer.files).filter(f => f.type.startsWith('image/'))); });
            }

            // Reorder photos by dragging
            const box = $('photos');
            let dragged = null;
            box.addEventListener('dragstart', e => { dragged = e.target.closest('.photo'); dragged?.classList.add('dragging'); });
            box.addEventListener('dragover', e => {
                if (!dragged) return;
                e.preventDefault();
                const over = e.target.closest('.photo');
                if (!over || over === dragged) return;
                const r = over.getBoundingClientRect();
                box.insertBefore(dragged, (e.clientX - r.left) > r.width / 2 ? over.nextSibling : over);
            });
            box.addEventListener('dragend', async () => {
                if (!dragged) return;
                dragged.classList.remove('dragging'); dragged = null;
                const ids = Array.from(box.querySelectorAll('.photo')).map(p => p.dataset.id);
                box.querySelectorAll('.pos').forEach((s, i) => s.textContent = i + 1);
                const fd = new FormData();
                fd.append('action', 'reorder'); fd.append('id', ITEM_ID);
                ids.forEach(i => fd.append('order[]', i));
                await fetch('annonce.php', { method: 'POST', body: fd, credentials: 'same-origin' });
            });
        })();
        </script>
<?php page_footer();
