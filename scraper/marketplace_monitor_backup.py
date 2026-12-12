import os
from curl_cffi import requests
from bs4 import BeautifulSoup
import json
import time
from datetime import datetime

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
]

# === SEEN ITEMS ===
def load_seen():
    try:
        with open(SEEN_FILE, "r") as f:
            return json.load(f)
    except:
        return {}

def save_seen(seen):
    with open(SEEN_FILE, "w") as f:
        json.dump(seen, f)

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
def fetch_items(query):
    url = f"https://marketplace.example/en/search?q={query.replace(' ', '+')}&sort=new&order=desc"
    try:
        r = requests.get(url, impersonate="chrome", timeout=30)
        if r.status_code != 200:
            print(f"    HTTP {r.status_code}")
            return []
    except Exception as e:
        print(f"    Fejl: {e}")
        return []

    soup = BeautifulSoup(r.text, "html.parser")
    items = []

    for div in soup.find_all("div", class_="storea-search-result"):
        link = div.find("a", class_="auction-url")
        if not link:
            continue
        title = link.get_text(strip=True)
        href = link.get("href", "")
        if "itemCode=" not in href:
            continue
        item_code = href.split("itemCode=")[1]

        price_tag = div.find("span", class_="amount")
        price_jpy = ""
        price_dkk = ""
        if price_tag:
            price_jpy = price_tag.get("data-jpy", "")
            price_dkk = price_tag.get_text(strip=True)

        img_tag = div.find("img", class_="shadow-s3")
        image = img_tag["src"] if img_tag else ""

        bids = "0"
        for span in div.find_all("span", class_="auction-label"):
            text = span.get_text(strip=True)
            if "Bids:" in text:
                bids = text.replace("Bids:", "").strip()

        time_left = ""
        time_span = div.find("span", class_="glyphicon-time")
        if time_span and time_span.parent:
            time_left = time_span.parent.get_text(strip=True)

        items.append({
            "id": item_code,
            "title": title,
            "price_jpy": price_jpy,
            "price_dkk": price_dkk,
            "image": image,
            "bids": bids,
            "time_left": time_left,
            "url": f"https://marketplace.example/en/item?itemCode={item_code}",
        })

    return items

# === DISCORD ===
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
        r = requests.post(WEBHOOK_URL, json=payload, timeout=10, impersonate="chrome")
        if r.status_code == 204:
            tag = profit_info["emoji"] if profit_info else "📦"
            print(f"    {tag} {item['title'][:45]}")
        elif r.status_code == 429:
            time.sleep(10)
            requests.post(WEBHOOK_URL, json=payload, timeout=10, impersonate="chrome")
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

    while True:
        print(f"\n--- Tjekker {datetime.now().strftime('%d/%m %H:%M:%S')} ---")
        new_count = 0

        for term in SEARCH_TERMS:
            print(f"  [{term}]")
            items = fetch_items(term)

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
                    send_discord(item, term)
                    new_count += 1

            time.sleep(2)

        save_seen(seen)

        if len(seen) > 10000:
            sorted_keys = sorted(seen.keys(), key=lambda k: seen[k].get("found", ""))
            seen = {k: seen[k] for k in sorted_keys[-8000:]}
            save_seen(seen)

        print(f"\n--- {new_count} nye items. Naeste check om {CHECK_INTERVAL}s ---")
        time.sleep(CHECK_INTERVAL)

run()
