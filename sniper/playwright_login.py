import os
import json
from playwright.sync_api import sync_playwright

SESSION_FILE = '/home/bagtracker/mpsniper/session.json'

with sync_playwright() as p:
    browser = p.chromium.launch(headless=False, args=['--no-sandbox'])
    context = browser.new_context()
    page = context.new_page()

    print('Henter forside...')
    page.goto('https://marketplace.example/en/', wait_until='domcontentloaded', timeout=60000)

    # Luk alle modals og login via JavaScript
    page.evaluate("""
        $('.modal').modal('hide');
        $('body').removeClass('modal-open');
        $('.modal-backdrop').remove();
    """)
    page.wait_for_timeout(1000)

    page.evaluate("""
        $('#signinModal').modal('show');
    """)
    page.wait_for_timeout(2000)

    page.evaluate("""
        $('#tbxLogin').val(""" + json.dumps(os.environ["MARKETPLACE_EMAIL"]) + """);
        $('#tbxPassword').val(""" + json.dumps(os.environ["MARKETPLACE_PASSWORD"]) + """);
        $('#btnLogin').trigger('click');
    """)
    page.wait_for_timeout(8000)

    cookies = context.cookies()
    zenuauth = [c for c in cookies if '.zenuauth' in c['name']]
    print('zenuauth:', 'FUNDET' if zenuauth else 'IKKE FUNDET')

    if zenuauth:
        print('✅ Login success!')
        with open(SESSION_FILE, 'w') as f:
            json.dump(cookies, f)
        print('Cookies gemt!')
    else:
        print('❌ Login fejlede')
        print('URL:', page.url)

    browser.close()
