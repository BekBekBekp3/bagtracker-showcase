import os
import json
os.environ['DISPLAY'] = ':0'

from playwright.sync_api import sync_playwright

with sync_playwright() as p:
    browser = p.chromium.launch(
        headless=False,
        executable_path='/usr/bin/chromium',
        args=['--no-sandbox', '--disable-dev-shm-usage', '--disable-blink-features=AutomationControlled']
    )
    print('Browser startet!')
    context = browser.new_context(
        user_agent='Mozilla/5.0 (X11; Linux aarch64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36'
    )
    page = context.new_page()
    print('Side åbnet!')
    page.goto('https://marketplace.example/en/', wait_until='domcontentloaded', timeout=120000)
    page.wait_for_timeout(3000)
    print('Title:', page.title())
    
    page.evaluate("""
        document.querySelectorAll('.modal').forEach(m => { m.classList.remove('in'); m.style.display='none'; });
        document.body.classList.remove('modal-open');
        document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
        document.getElementById('tbxLogin').value = """ + json.dumps(os.environ["MARKETPLACE_EMAIL"]) + """;
        document.getElementById('tbxPassword').value = """ + json.dumps(os.environ["MARKETPLACE_PASSWORD"]) + """;
        signin();
    """)
    page.wait_for_timeout(10000)
    
    item_code = 'u1236123654'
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
    
    page.fill('#tbxUserBid', '11')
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
    
    print('URL:', page.url)
    print('Title efter bid:', page.title())
    browser.close()
