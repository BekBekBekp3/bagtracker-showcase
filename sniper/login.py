import json
import os
from playwright.sync_api import sync_playwright

SESSION_FILE = os.path.expanduser('~/mpsniper/session.json')

def login(email, password):
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        context = browser.new_context(
            user_agent='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36'
        )
        page = context.new_page()

        print('Henter login side...')
        page.goto('https://marketplace.example/en/login', wait_until='domcontentloaded', timeout=60000)

        # Vent på Cloudflare challenge løses
        print('Venter på Cloudflare...')
        page.wait_for_function("() => !document.title.includes('Just a moment')", timeout=30000)
        page.wait_for_selector('input[type="password"]', timeout=15000)

        print('Udfylder formular...')
        page.fill('input[type="email"]', email)
        page.fill('input[type="password"]', password)
        page.click('input[type="submit"], button[type="submit"]')
        page.wait_for_load_state('domcontentloaded', timeout=30000)
        page.wait_for_function("() => !document.title.includes('Just a moment')", timeout=30000)

        content = page.content().lower()
        if 'logout' in content or 'sign out' in content or 'my account' in content:
            print('✅ Login success')
            cookies = context.cookies()
            with open(SESSION_FILE, 'w') as f:
                json.dump(cookies, f)
            print(f'Cookies gemt i {SESSION_FILE}')
            browser.close()
            return True
        else:
            print('❌ Login fejlede')
            browser.close()
            return False

if __name__ == '__main__':
    email = input('Marketplace email: ')
    password = input('Password: ')
    login(email, password)
