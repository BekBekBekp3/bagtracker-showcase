"""Targeted searches: one per staple bag, with the max bid as the price limit.

Volume approved by the owner on 2026-11-29: at most 4 searches x 4 pages + 1 homepage = 17 calls per
round. One session, no login, no retries: the first error ends the run until the next round.
"""
import json
import re
import subprocess
import time
from datetime import datetime, timedelta
from pathlib import Path

from curl_cffi import requests

MAX_SEARCHES, MAX_PAGES, PAUSE = 4, 4, 12
MAX_CALLS = 1 + MAX_SEARCHES * MAX_PAGES
STORES = [28, 27, 25]
KEEP_DAYS = 7


def load_targets():
    out = subprocess.run(['php', str(Path(__file__).with_name('targets.php'))],
                         capture_output=True, text=True, encoding='utf-8', timeout=60, check=True).stdout
    return json.loads(out)[:MAX_SEARCHES]


def parse(text):
    """Products in a search response, or None if it holds no search data (e.g. a bot check)."""
    products, events = [], 0
    for m in re.finditer(r'data: ({.*})', text):
        try:
            d = json.loads(m.group(1))
        except ValueError:
            continue
        events += 1
        if d.get('status') == 'HAS_DATA':
            products += d.get('products', [])
    return products if events else None


def image_of(p):
    raw = (p.get('images') or [''])[0] or p.get('imageUrl') or ''
    m = re.match(r'https?://[^/]*img.store-a.example(/.*)', raw)
    return 'https://shop.marketplace.example' + m.group(1) if m else raw


def to_row(p):
    code, shop = str(p.get('sku') or p.get('id') or ''), p.get('shop')
    if not code or shop not in STORES or not p.get('price') or p.get('isOutOfStock'):
        return None
    extra = p.get('additionalData') or {}
    url = {28: f'https://marketplace.example/en/item?itemCode={code}',
           27: f'https://marketplace.example/store-b-item?itemCode={code}'}.get(shop) or p.get('url') or ''
    bids = str(extra.get('Bids') or '')
    return {'id': code, 'shop': shop, 'title': (p.get('title') or '')[:500], 'price_jpy': int(p['price']),
            'image': image_of(p), 'url': url[:500], 'bids': int(bids) if bids.isdigit() else None,
            'time_left': extra.get('EndTime') or None}


def finished_stores(counts):
    """Stores read to the end: they had products on page 1 and none on the last page read."""
    return [s for s in STORES if len(counts) > 1 and counts[0].get(s) and not counts[-1].get(s)]


def search(call, target):
    """Returns ({id: row}, finished stores), or None after an error."""
    rows, counts = {}, []
    for page in range(1, MAX_PAGES + 1):
        products = call(target, page)
        if products is None:
            return None
        counts.append({s: sum(p.get('shop') == s for p in products) for s in STORES})
        for p in products:
            row = to_row(p)
            if row and row['price_jpy'] <= target['max_price']:
                rows[row['id']] = row
        if not products:
            break
    return rows, finished_stores(counts)


def save(db, target, rows, finished, now):
    """Stores one search. Returns the rows that are new (none the first time a search runs)."""
    mid = target['model_id']
    with db.cursor() as c:
        c.execute('SELECT id, shop, missing_since FROM target_listings WHERE model_id = %s', (mid,))
        known = {i: (shop, gone) for i, shop, gone in c.fetchall()}
        new = [r for i, r in rows.items() if i not in known] if known else []
        for r in rows.values():
            c.execute("""INSERT INTO target_listings (model_id, id, shop, title, price_jpy, image, url, bids, time_left, first_seen, last_seen)
                VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
                ON DUPLICATE KEY UPDATE title = VALUES(title), price_jpy = VALUES(price_jpy), image = VALUES(image), bids = VALUES(bids),
                    time_left = VALUES(time_left), last_seen = VALUES(last_seen), missing_since = NULL""",
                      (mid, r['id'], r['shop'], r['title'], r['price_jpy'], r['image'], r['url'], r['bids'], r['time_left'],
                       now if known else None, now))
        for s in finished:
            active = [i for i, (shop, gone) in known.items() if shop == s and gone is None]
            gone = [i for i in active if i not in rows]
            # More than half gone at once is more likely a half answer than a sell-out
            if not gone or len(gone) * 2 > len(active):
                continue
            c.executemany('UPDATE target_listings SET missing_since = %s WHERE model_id = %s AND id = %s', [(now, mid, i) for i in gone])
        c.execute('DELETE FROM target_listings WHERE last_seen < %s', (now - timedelta(days=KEEP_DAYS),))
    db.commit()
    return new


def make_call():
    """Opens one session. Returns call(target, page) -> products or None; None if the homepage fails."""
    state = {'n': 1}
    session = requests.Session(impersonate='chrome120')
    if session.get('https://marketplace.example/en/', timeout=30).status_code != 200:
        return None
    session.headers.update({'Accept-Language': 'da-DK,da;q=0.9,en-US;q=0.8,en;q=0.7',
                            'Origin': 'https://marketplace.example', 'Referer': 'https://marketplace.example'})

    def call(target, page):
        if state['n'] >= MAX_CALLS:
            return None
        time.sleep(PAUSE)
        state['n'] += 1
        r = session.post('https://marketplace.example/en/search?stream=1', timeout=30,
                         headers={'Content-Type': 'application/json', 'Accept': 'text/event-stream'},
                         json={'stores': STORES, 'query': target['query'], 'page': page, 'pageSize': 40, 'minPrice': None,
                               'maxPrice': target['max_price'], 'conditions': None, 'sellerType': None, 'sortOption': 8,
                               'skipQueryProcessing': False, 'showAdultGoods': False, 'storeFilters': {}, 'recommendedCategory': None,
                               'conditionSearchType': 0, 'conditionSearchNewType': 0, 'conditionSearchUsedTypes': []})
        products = parse(r.text) if r.status_code == 200 else None
        if products is None:
            print(f"    Maalrettet: intet svar (HTTP {r.status_code}), stopper til naeste runde")
        return products
    return call


def run_round(get_db, seen):
    """One round. Returns [(row, query)] for new listings the ordinary searches have not seen. Never raises."""
    new = []
    try:
        # Everything local first: without the table or targets, nothing is sent to Marketplace
        targets = load_targets()
        db = get_db()
        try:
            with db.cursor() as c:
                c.execute('SELECT 1 FROM target_listings LIMIT 1')
        finally:
            db.close()
        if not targets:
            return new
        call = make_call()
        if call is None:
            print('    Maalrettet: forsiden svarede ikke, stopper til naeste runde')
            return new
        for t in targets:
            result = search(call, t)
            if result is None:
                break
            db = get_db()
            try:
                found = save(db, t, *result, datetime.now().replace(microsecond=0))
            finally:
                db.close()
            print(f"  [maalrettet {t['query']}] {len(result[0])} annoncer, {len(found)} nye, laest til ende: {result[1]}")
            new += [(r, t['query']) for r in found if r['id'] not in seen]
    except Exception as e:
        print(f"    Maalrettet fejl: {type(e).__name__}: {e}")
    return new
