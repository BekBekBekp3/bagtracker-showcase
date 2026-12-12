import os
from datetime import datetime, timedelta
import random

import random

def get_proxy():
    proxies = [
        f"9.142.11.16:5172:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"82.25.225.100:5748:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"82.21.33.5:7756:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"45.58.228.148:5820:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"46.203.76.246:6746:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"136.143.252.154:6303:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"209.166.17.16:6177:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"150.241.112.34:6038:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"195.40.142.48:5268:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"130.180.234.128:7351:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"82.21.51.31:7794:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"31.98.9.68:5246:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"9.142.194.95:6763:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"166.0.42.143:6151:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"45.56.183.13:8335:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"5.59.251.227:6266:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"82.29.124.85:7850:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"104.252.59.236:7708:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"82.23.103.252:7979:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
        f"87.86.10.204:5851:{os.environ['PROXY_USER']}:{os.environ['PROXY_PASS']}",
    ]
    p = random.choice(proxies)
    ip, port, user, pw = p.split(":")
    return f"http://{user}:{pw}@{ip}:{port}"

from curl_cffi import requests
from bs4 import BeautifulSoup
import json
import time
from datetime import datetime

import targeted

# === CONFIG ===
WEBHOOK_URL = os.environ["DISCORD_WEBHOOK_URL"]
SEEN_FILE = "seen_items.json"
CHECK_INTERVAL = 120

# === PRISLISTE ===
# Baseret paa dine 50+ salg.
# "keywords": ord der skal matche i titlen (japansk + engelsk)
# "avg_sale": gennemsnitlig salgspris i DKK
# "margin": gennemsnitlig profit margin i %
# "emoji": viser hvor god dealen er
PRICE_GUIDE = [
    {
        "name": "LV Keepall",
        "keywords": ["keepall", "キーポル"],
        "avg_sale": 2500,
        "avg_cost": 920,
    },
    {
        "name": "LV Speedy",
        "keywords": ["speedy", "スピーディ"],
        "avg_sale": 1615,
        "avg_cost": 784,
    },
    {
        "name": "LV Pochette",
        "keywords": ["pochette", "ポシェット"],
        "avg_sale": 1557,
        "avg_cost": 780,
    },
    {
        "name": "LV Boston",
        "keywords": ["boston", "ボストン"],
        "avg_sale": 2001,
        "avg_cost": 1371,
        "brand_filter": ["louis", "vuitton", "ルイ", "ヴィトン", "lv"],
    },
    {
        "name": "LV Tote",
        "keywords": ["tote", "トート"],
        "avg_sale": 1802,
        "avg_cost": 980,
        "brand_filter": ["louis", "vuitton", "ルイ", "ヴィトン", "lv"],
    },
    {
        "name": "LV Shoulder",
        "keywords": ["shoulder", "ショルダー"],
        "avg_sale": 2100,
        "avg_cost": 758,
        "brand_filter": ["louis", "vuitton", "ルイ", "ヴィトン", "lv"],
    },
    {
        "name": "Hermes Tote",
        "keywords": ["hermes", "エルメス"],
        "avg_sale": 729,
        "avg_cost": 226,
    },
    {
        "name": "Fendi Boston",
        "keywords": ["boston", "ボストン"],
        "avg_sale": 1228,
        "avg_cost": 643,
        "brand_filter": ["fendi", "フェンディ"],
    },
    {
        "name": "Fendi Bag",
        "keywords": ["fendi", "フェンディ"],
        "avg_sale": 1140,
        "avg_cost": 614,
    },
    {
        "name": "Gucci Shoulder",
        "keywords": ["shoulder", "ショルダー"],
        "avg_sale": 671,
        "avg_cost": 357,
        "brand_filter": ["gucci", "グッチ"],
    },
    {
        "name": "Gucci Bag",
        "keywords": ["gucci", "グッチ"],
        "avg_sale": 1151,
        "avg_cost": 797,
    },
    {
        "name": "Prada Bag",
        "keywords": ["prada", "プラダ"],
        "avg_sale": 980,
        "avg_cost": 682,
    },
    {
        "name": "Canada Goose Jacket",
        "keywords": ["canada goose", "カナダグース"],
        "avg_sale": 1263,
        "avg_cost": 1044,
    },
    {
        "name": "Moncler Jacket",
        "keywords": ["moncler", "モンクレール"],
        "avg_sale": 1285,
        "avg_cost": 1026,
    },
    {
        "name": "Balenciaga Bag",
        "keywords": ["balenciaga", "バレンシアガ"],
        "avg_sale": 800,
        "avg_cost": 743,
    },
]

# === SOGEORD ===
# Fokuseret paa de brands/modeller der giver bedst profit
SEARCH_TERMS = [
    "ルイヴィトン ボストン",
    "ルイヴィトン スピーディ",
    "ルイヴィトン キーポル",
    "ルイヴィトン ポシェット",
    "ルイヴィトン トート",
    "ルイヴィトン ショルダー",
    "louis vuitton speedy",
    "louis vuitton keepall",
    "louis vuitton boston",
    "エルメス トート",
    "エルメス バッグ",
    "hermes tote",
    "フェンディ ボストン",
    "フェンディ バッグ",
    "fendi boston",
    "グッチ ボストン",
    "グッチ バッグ",
    "gucci boston",
    "プラダ バッグ",
    "プラダ ボストン",
    "prada boston",
    "カナダグース ジャケット",
    "canada goose jacket",
    "カナダグース ダウン",
    "モンクレール ジャケット",
    "モンクレール ダウン",
    "moncler jacket",
    "バレンシアガ バッグ",
    "balenciaga bag",
    "louis vuitton usa",
    "ルイヴィトン USA",
    "ディオール ボストン",
    "dior boston",
    "シャネル バッグ",
    "chanel bag",
    "ボッテガヴェネタ バッグ",
    "bottega veneta bag",
    "バリー ボストン",
    "bally boston",
]

# === SEEN ITEMS ===
import pymysql

def get_db():
    return pymysql.connect(host='localhost', user=os.environ['DB_USER'], password=os.environ['DB_PASS'], database='mp_dashboard', charset='utf8mb4')

def load_seen():
    try:
        db = get_db()
        cursor = db.cursor()
        cursor.execute("SELECT id FROM scraper_items")
        rows = cursor.fetchall()
        db.close()
        return {row[0]: True for row in rows}
    except:
        try:
            with open(SEEN_FILE, "r") as f:
                return json.load(f)
        except:
            return {}

def save_seen(seen):
    with open(SEEN_FILE, "w") as f:
        json.dump(seen, f)

def save_item_to_db(item_id, item):
    try:
        db = get_db()
        cursor = db.cursor()
        cursor.execute("""
            INSERT IGNORE INTO scraper_items (id, title, price_jpy, price_dkk, image, url, bids, time_left, found)
            VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
        """, (item_id, item.get('title',''), item.get('price_jpy',''), item.get('price_dkk',''),
              item.get('image',''), item.get('url',''), item.get('bids','0'),
              item.get('time_left',''), item.get('found','')))
        db.commit()
        db.close()
    except Exception as e:
        pass

# === PROFIT BEREGNING ===
# Matcher item-titel mod prislisten og beregner estimeret profit.
# DKK-prisen fra Marketplace inkluderer IKKE fees/shipping,
# saa vi lagger 20% oveni som estimat for totale omkostninger.
FEE_ESTIMATE = 1.20  # 20% ekstra for fees + shipping

def estimate_profit(title, price_dkk_str):
    title_lower = title.lower()
    try:
        price_dkk = float(price_dkk_str.replace(".", "").replace(",", ".").replace("kr", "").replace(" ", "").strip())
    except:
        return None

    estimated_total_cost = price_dkk * FEE_ESTIMATE

    for guide in PRICE_GUIDE:
        # Tjek om brand_filter matcher (hvis defineret)
        if "brand_filter" in guide:
            brand_match = any(b in title_lower for b in guide["brand_filter"])
            if not brand_match:
                continue

        # Tjek om keywords matcher
        keyword_match = any(k.lower() in title_lower for k in guide["keywords"])
        if keyword_match:
            profit = guide["avg_sale"] - estimated_total_cost
            margin = (profit / estimated_total_cost) * 100 if estimated_total_cost > 0 else 0

            if profit > 500:
                emoji = "🟢🔥"
                rating = "MEGA DEAL"
            elif profit > 200:
                emoji = "🟢"
                rating = "God deal"
            elif profit > 0:
                emoji = "🟡"
                rating = "OK deal"
            else:
                emoji = "🔴"
                rating = "Skip"

            return {
                "model": guide["name"],
                "avg_sale": guide["avg_sale"],
                "est_cost": round(estimated_total_cost),
                "est_profit": round(profit),
                "margin": round(margin),
                "emoji": emoji,
                "rating": rating,
            }

    return None

# === FETCH & PARSE ===
def get_session():
    session = requests.Session(impersonate='chrome120')
    session.get('https://marketplace.example/en/', timeout=30)
    session.post(
        'https://marketplace.example/api/auth/login',
        json={'UserName': os.environ['MARKETPLACE_EMAIL'], 'Password': os.environ['MARKETPLACE_PASSWORD']},
        headers={'Content-Type': 'application/json'},
        timeout=30
    )
    session.headers.update({
        'Accept-Language': 'da-DK,da;q=0.9,en-US;q=0.8,en;q=0.7',
        'Cache-Control': 'no-cache',
        'Origin': 'https://marketplace.example',
        'Referer': 'https://marketplace.example',
        'Sec-Fetch-Dest': 'empty',
        'Sec-Fetch-Mode': 'cors',
        'Sec-Fetch-Site': 'same-origin'
    })
    return session

def fetch_items(query, seen=None):
    import re as _re
    from urllib.parse import urlparse
    if seen is None:
        seen = {}

    STOREC_MIN_JPY = int(200 / 0.047)
    STOREC_MAX_JPY = int(2000 / 0.047)
    all_items = []

    max_pages = 2 if len(seen) == 0 else 10
    for page in range(1, max_pages):  # Max 10 sider
        payload = {
            "stores": [28, 27, 25],
            "query": query,
            "page": page,
            "pageSize": 40,
            "minPrice": None,
            "maxPrice": None,
            "conditions": None,
            "sellerType": None,
            "sortOption": 8,
            "skipQueryProcessing": False,
            "showAdultGoods": False,
            "storeFilters": {},
            "recommendedCategory": None,
            "conditionSearchType": 0,
            "conditionSearchNewType": 0,
            "conditionSearchUsedTypes": []
        }
        try:
            session = get_session()
            r = session.post(
                "https://marketplace.example/en/search?stream=1",
                json=payload,
                headers={"Content-Type": "application/json", "Accept": "text/event-stream"},
                timeout=30
            )
            if r.status_code != 200:
                print(f"    HTTP {r.status_code}")
                break
        except Exception as e:
            print(f"    Fejl: {e}")
            break

        products = []
        for match in _re.finditer(r"data: ({.*})", r.text):
            try:
                data = json.loads(match.group(1))
                if data.get("status") == "HAS_DATA":
                    products.extend(data.get("products", []))
            except:
                pass

        if not products:
            break

        found_known = False
        for p in products:
            item_code = str(p.get("sku") or p.get("id") or "")
            if not item_code:
                continue

            if item_code in seen:
                found_known = True
                continue

            shop_id = p.get("shop", 0)
            price_jpy_raw = p.get("price", 0) or 0

            if shop_id == 25:
                if price_jpy_raw < STOREC_MIN_JPY or price_jpy_raw > STOREC_MAX_JPY:
                    continue

            title = p.get("title", "")
            price_jpy = f"¥{price_jpy_raw:,}"
            price_dkk = ""
            if p.get("localPrice"):
                price_dkk = p["localPrice"].get("formatted", "")
            raw_image = (p.get("images") or [""])[0] or p.get("imageUrl") or ""
            if raw_image and "img.store-a.example" in raw_image:
                try:
                    parsed = urlparse(raw_image)
                    image = "https://shop.marketplace.example" + parsed.path + ("?" + parsed.query if parsed.query else "")
                except:
                    image = raw_image
            else:
                image = raw_image

            bids = str(p.get("additionalData", {}).get("Bids", "0") or "0")
            time_left = p.get("additionalData", {}).get("EndTime", "") or ""
            all_items.append({
                "id": item_code,
                "title": title,
                "price_jpy": price_jpy,
                "price_dkk": price_dkk,
                "image": image,
                "bids": bids,
                "time_left": time_left,
                "url": f"https://marketplace.example/en/item?itemCode={item_code}" if shop_id == 28 else f"https://marketplace.example/store-b-item?itemCode={item_code}" if shop_id == 27 else f"https://marketplace.example/en/item?itemCode={item_code}",
            })

        if found_known:
            break  # Stop når vi rammer et known item

    return all_items

def send_discord(item, search_term):
    profit_info = estimate_profit(item["title"], item["price_dkk"])

    fields = [
        {"name": "Pris", "value": f"{item['price_jpy']}\n{item['price_dkk']}", "inline": True},
        {"name": "Soegning", "value": search_term, "inline": True},
    ]

    if item["bids"] != "0":
        fields.append({"name": "Bud", "value": item["bids"], "inline": True})
    if item["time_left"]:
        fields.append({"name": "Tid", "value": item["time_left"], "inline": True})

    color = 0xFF4500

    if profit_info:
        fields.append({
            "name": f"{profit_info['emoji']} {profit_info['rating']}",
            "value": (
                f"Model: **{profit_info['model']}**\n"
                f"Est. total kost: ~{profit_info['est_cost']} kr\n"
                f"Saelger for: ~{profit_info['avg_sale']} kr\n"
                f"**Est. profit: ~{profit_info['est_profit']} kr ({profit_info['margin']}%)**"
            ),
            "inline": False,
        })
        if profit_info["est_profit"] > 500:
            color = 0x00FF00
        elif profit_info["est_profit"] > 200:
            color = 0x90EE90
        elif profit_info["est_profit"] > 0:
            color = 0xFFFF00
        else:
            color = 0xFF0000

    embed = {
        "title": item["title"][:256],
        "url": item["url"],
        "color": color,
        "fields": fields,
        "footer": {"text": f"Marketplace Monitor - {datetime.now().strftime('%d/%m %H:%M')}"},
    }
    if item["image"]:
        embed["thumbnail"] = {"url": item["image"]}

    payload = {"username": "Marketplace Monitor", "embeds": [embed]}
    try:
        r = requests.post(WEBHOOK_URL, json=payload, timeout=10, impersonate="edge101")
        if r.status_code == 204:
            tag = profit_info["emoji"] if profit_info else "📦"
            print(f"    {tag} {item['title'][:45]}")
        elif r.status_code == 429:
            time.sleep(10)
            requests.post(WEBHOOK_URL, json=payload, timeout=10, impersonate="edge101")
        else:
            print(f"    Discord {r.status_code}: {r.text[:100]}")
        time.sleep(1)
    except:
        print("    Discord fejlede")

# === MAIN LOOP ===
def run():
    print("=== Marketplace Profit Monitor ===")
    print(f"{len(SEARCH_TERMS)} sogeord | Check hvert {CHECK_INTERVAL}s")
    seen = load_seen()
    print(f"Tracker {len(seen)} tidligere items")
    target_posted = set()  # already on Discord from a targeted search

    while True:
        print(f"\n--- Tjekker {datetime.now().strftime('%d/%m %H:%M:%S')} ---")
        new_count = 0

        for term in SEARCH_TERMS:
            print(f"  [{term}]")
            time.sleep(random.uniform(8, 20))
            items = fetch_items(term, seen)

            for item in items:
                if item["id"] not in seen:
                    seen[item["id"]] = {
                        "title": item["title"][:80],
                        "found": datetime.now().isoformat(),
                        "image": item["image"],
                        "price_jpy": item["price_jpy"],
                        "price_dkk": item["price_dkk"],
                        "url": item["url"],
                        "bids": item["bids"],
			"time_left": item["time_left"],
                    }
                    if item["id"] not in target_posted:
                        send_discord(item, term)
                    save_item_to_db(item["id"], seen[item["id"]])
                    new_count += 1

            time.sleep(2)

        save_seen(seen)

        for row, query in targeted.run_round(get_db, seen):
            if row["id"] in target_posted:
                continue
            target_posted.add(row["id"])
            send_discord({**row, "price_jpy": f"¥{row['price_jpy']:,}", "price_dkk": "",
                          "bids": str(row["bids"] or 0), "time_left": row["time_left"] or ""}, query)

        try:
            cutoff = (datetime.now() - timedelta(days=7)).strftime("%Y-%m-%d %H:%M:%S")
            db = get_db()
            cursor = db.cursor()
            cursor.execute("DELETE FROM scraper_items WHERE found < %s", (cutoff,))
            db.commit()
            db.close()
            seen = load_seen()
        except Exception as e:
            print(f"Cleanup fejl: {e}")
        print(f"\n--- {new_count} nye items. Naeste check om {CHECK_INTERVAL}s ---")
        time.sleep(CHECK_INTERVAL)

run()
