import os
import json
from playwright.sync_api import sync_playwright

with sync_playwright() as p:
    browser = p.chromium.launch(
        headless=False,
        executable_path='/usr/bin/chromium',
        args=['--no-sandbox', '--disable-dev-shm-usage']
    )
    context = browser.new_context()
    page = context.new_page()
    page.goto('https://marketplace.example/en/', wait_until='domcontentloaded', timeout=60000)
    page.wait_for_timeout(3000)
    page.evaluate("""
        document.querySelectorAll('.modal').forEach(m => { m.classList.remove('in'); m.style.display='none'; });
        document.body.classList.remove('modal-open');
        document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
        document.getElementById('tbxLogin').value = """ + json.dumps(os.environ["MARKETPLACE_EMAIL"]) + """;
        document.getElementById('tbxPassword').value = """ + json.dumps(os.environ["MARKETPLACE_PASSWORD"]) + """;
        signin();
    """)
    page.wait_for_timeout(8000)
    cookies = context.cookies()
    zenuauth = [c for c in cookies if '.zenuauth' in c['name']]
    print('zenuauth:', 'FUNDET' if zenuauth else 'IKKE FUNDET')
    browser.close()
