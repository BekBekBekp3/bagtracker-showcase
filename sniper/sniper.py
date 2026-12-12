"""Marketplace sniper. Runs on SniperPi (Pi 4 with a screen).

The snipe list lives on the server (ServerPi) and is read/updated through
web/snipe_api.php over the LAN.

Settings come from environment variables or a .env file (default: the repo
root's .env, override with SNIPER_ENV_FILE):
    MARKETPLACE_EMAIL, MARKETPLACE_PASSWORD   Marketplace login
    SNIPER_API_TOKEN                      same value as in the server's .env
    SNIPER_API_URL                        default http://10.0.0.2/snipe_api.php
"""
import json
import os
import time
from datetime import datetime, timezone
from pathlib import Path

from curl_cffi import requests

BASE_DIR = Path(__file__).resolve().parent
ENV_FILE = Path(os.environ.get('SNIPER_ENV_FILE', BASE_DIR.parent / '.env'))


def load_env(path):
    """Read KEY=value lines into os.environ (real environment variables win)."""
    if not path.exists():
        return
    for line in path.read_text(encoding='utf-8').splitlines():
        line = line.strip()
        if not line or line.startswith('#') or '=' not in line:
            continue
        key, value = line.split('=', 1)
        key, value = key.strip(), value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in '"\'':
            value = value[1:-1]
        os.environ.setdefault(key, value)


load_env(ENV_FILE)

missing = [k for k in ('MARKETPLACE_EMAIL', 'MARKETPLACE_PASSWORD', 'SNIPER_API_TOKEN') if not os.environ.get(k)]
if missing:
    raise SystemExit(f'Mangler i {ENV_FILE} eller miljøet: {", ".join(missing)}')

API_URL = os.environ.get('SNIPER_API_URL', 'http://10.0.0.2/snipe_api.php')
API_HEADERS = {'X-Sniper-Token': os.environ['SNIPER_API_TOKEN']}

# Bids placed but not yet saved on the server. Kept on disk so a restart
# never bids twice on the same item.
PENDING_FILE = Path(os.environ.get('SNIPER_PENDING_FILE', Path.home() / '.mpsniper_pending.json'))

os.environ.setdefault('DISPLAY', ':0')
os.environ.setdefault('XAUTHORITY', str(Path.home() / '.Xauthority'))


# --- Snipe list API (server) ---

def fetch_snipe_list():
    r = requests.get(API_URL, headers=API_HEADERS, timeout=15)
    r.raise_for_status()
    data = r.json()
    if not isinstance(data, list):
        raise ValueError('API svarede ikke med en liste')
    return data


def push_update(update):
    r = requests.post(API_URL, json=update, headers=API_HEADERS, timeout=15)
    r.raise_for_status()


def load_pending():
    try:
        return json.loads(PENDING_FILE.read_text(encoding='utf-8'))
    except (FileNotFoundError, ValueError):
        return {}


def save_pending(pending):
    PENDING_FILE.write_text(json.dumps(pending, indent=2), encoding='utf-8')


def sync_pending(pending):
    """Send bids that are not yet saved on the server."""
    for item_code, update in list(pending.items()):
        try:
            push_update(update)
            del pending[item_code]
            print(f'  Gemt på serveren: {item_code}')
        except Exception as e:
            print(f'  Kunne ikke gemme {item_code} på serveren: {e}')
    save_pending(pending)


# --- Marketplace ---

def marketplace_session():
    """Log in once; the session is reused for every item in the round."""
    session = requests.Session(impersonate='chrome')
    session.get('https://marketplace.example/en/', timeout=30)
    session.post(
        'https://marketplace.example/api/auth/login',
        json={'UserName': os.environ['MARKETPLACE_EMAIL'], 'Password': os.environ['MARKETPLACE_PASSWORD']},
        headers={'Content-Type': 'application/json'},
        timeout=30
    )
    return session


def get_auction_data(session, item_code):
    r = session.post(
        'https://marketplace.example/en/item/GetItem',
        json={'itemCode': item_code},
        headers={'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        timeout=30
    )
    try:
        return json.loads(json.loads(r.text)['d'])
    except Exception:
        return None


def minutes_until_end(end_time_str):
    try:
        # Format: "07/02/2026 13:22:16"
        end_time = datetime.strptime(end_time_str, '%m/%d/%Y %H:%M:%S')
        now = datetime.now(timezone.utc).replace(tzinfo=None)
        return (end_time - now).total_seconds() / 60
    except Exception:
        return 9999


def place_bid(item_code, bid_amount):
    from playwright.sync_api import sync_playwright

    print(f'  Åbner browser for at byde {bid_amount} JPY på {item_code}...')

    with sync_playwright() as p:
        browser = p.chromium.launch(
            headless=False,
            executable_path=os.environ.get('SNIPER_CHROMIUM', '/usr/bin/chromium'),
            args=['--no-sandbox', '--disable-dev-shm-usage', '--disable-blink-features=AutomationControlled']
        )
        context = browser.new_context(
            user_agent='Mozilla/5.0 (X11; Linux aarch64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36'
        )
        page = context.new_page()

        page.goto('https://marketplace.example/en/', wait_until='domcontentloaded', timeout=120000)
        page.wait_for_timeout(3000)

        page.evaluate("""
            document.querySelectorAll('.modal').forEach(m => { m.classList.remove('in'); m.style.display='none'; });
            document.body.classList.remove('modal-open');
            document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
            document.getElementById('tbxLogin').value = """ + json.dumps(os.environ["MARKETPLACE_EMAIL"]) + """;
            document.getElementById('tbxPassword').value = """ + json.dumps(os.environ["MARKETPLACE_PASSWORD"]) + """;
            signin();
        """)
        page.wait_for_timeout(10000)

        page.goto(f'https://marketplace.example/en/item?itemCode={item_code}', wait_until='domcontentloaded', timeout=60000)
        page.wait_for_timeout(3000)

        page.evaluate("""
            document.querySelectorAll('.modal').forEach(m => { m.classList.remove('in'); m.style.display='none'; });
            document.body.classList.remove('modal-open');
            document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
        """)
        page.wait_for_timeout(1000)

        page.click('#make_bid_logged')
        page.wait_for_timeout(2000)

        page.fill('#tbxUserBid', str(bid_amount))
        page.wait_for_timeout(500)

        page.click('a#makeBidModal')
        page.wait_for_timeout(3000)

        checkboxes = page.query_selector_all('input[type=checkbox]')
        for cb in checkboxes:
            if cb.is_visible():
                cb.click()
                page.wait_for_timeout(500)

        page.wait_for_timeout(1000)
        page.evaluate("document.getElementById('agreeButton').click()")
        page.wait_for_timeout(8000)

        browser.close()

    print('  Bud placeret!')


def run():
    print(f'=== Marketplace Sniper === (liste: {API_URL})')
    last_list = []

    while True:
        now = datetime.now().strftime('%d/%m %H:%M:%S')

        pending = load_pending()
        if pending:
            sync_pending(pending)

        try:
            snipe_list = fetch_snipe_list()
            last_list = snipe_list
        except Exception as e:
            print(f'\n--- {now} | ⚠ Kan ikke hente listen fra serveren ({e}); bruger sidste kendte liste ---')
            snipe_list = last_list

        active = [i for i in snipe_list if not i.get('done') and i.get('item_code') not in pending]
        print(f'\n--- {now} | {len(snipe_list)} items, {len(active)} aktive ---')

        session = None
        if active:
            try:
                session = marketplace_session()
            except Exception as e:
                print(f'  Fejl ved login: {e}')

        for item in (active if session else []):
            item_code = item['item_code']
            max_price = item['max_price_jpy']

            print(f'  Tjekker {item_code} (max {max_price} JPY)...')

            try:
                data = get_auction_data(session, item_code)
                if data is None:
                    print('    ❌ Kan ikke hente data (ikke StoreA Auctions?)')
                    continue
                current_price = data['Price']
                end_time_str = data.get('EndTime', '')
                mins_left = minutes_until_end(end_time_str)

                print(f'    Pris: {current_price} JPY | Tid: {mins_left:.1f} min')

                # Negative time = auction has ended; never bid on it
                if mins_left <= 0:
                    print('    ⏹ Auktionen er slut')
                    continue

                if current_price >= max_price:
                    print('    ❌ Over max pris')
                    continue

                if mins_left <= 10:
                    if current_price + 1000 <= max_price:
                        bid_amount = current_price + 1000
                    else:
                        bid_amount = max_price
                    if bid_amount <= current_price:
                        print('    ❌ Bud under current pris')
                        continue

                    print(f'    🎯 Under 10 min! Byder {bid_amount} JPY...')
                    place_bid(item_code, bid_amount)

                    # Remember locally first, then save on the server
                    pending[item_code] = {
                        'item_code': item_code,
                        'done': True,
                        'bid_placed': bid_amount,
                        'bid_time': datetime.now().isoformat(),
                    }
                    save_pending(pending)
                    sync_pending(pending)
                else:
                    print(f'    ⏳ {mins_left:.1f} min tilbage')

            except Exception as e:
                print(f'    Fejl: {e}')

            time.sleep(2)

        time.sleep(60)


if __name__ == '__main__':
    run()
