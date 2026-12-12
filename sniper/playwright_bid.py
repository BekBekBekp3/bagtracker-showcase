import os
import json
from playwright.sync_api import sync_playwright

def place_bid(item_code, bid_amount):
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=False, args=['--no-sandbox'])
        context = browser.new_context()
        page = context.new_page()
        
        page.goto('https://marketplace.example/en/', wait_until='domcontentloaded', timeout=60000)
        page.wait_for_timeout(2000)
        
        # Log ind via fetch
        result = page.evaluate("""
            async () => {
                const r = await fetch('https://marketplace.example/api/auth/login', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({UserName: """ + json.dumps(os.environ["MARKETPLACE_EMAIL"]) + """, Password: """ + json.dumps(os.environ["MARKETPLACE_PASSWORD"]) + """}),
                    credentials: 'include'
                });
                return await r.text();
            }
        """)
        print('Login:', 'true' in result.lower())
        page.wait_for_timeout(2000)
        
        # Gå til auction
        url = f'https://marketplace.example/en/item?itemCode={item_code}'
        page.goto(url, wait_until='domcontentloaded', timeout=60000)
        page.wait_for_timeout(3000)
        
        print('Title:', page.title())
        
        # Hent form data og send via fetch i stedet for form submit
        result = page.evaluate(f"""
            async () => {{
                // Hent alle hidden fields
                const form = document.querySelector('form');
                const formData = new FormData(form);
                
                // Sæt bid felter
                formData.set('StoreABidModal$tbxUserBid', '{bid_amount}');
                formData.set('StoreABidModal$rblBidType', 'default');
                formData.set('StoreABidModal$cbxCondition', 'on');
                formData.set('StoreABidModal$btnMakeBidWithoutAgree', 'Place a bid');
                formData.set('StoreABidModal$hfAuctionID', '{item_code}');
                formData.set('StoreABidModal$hfMinimalBid', '{bid_amount}');
                formData.set('StoreABidModal$hfBuyOutPrice', '0');
                formData.set('StoreABidModal$hfBuyOut', '0');
                formData.set('StoreABidModal$tax', '0');
                formData.set('__EVENTTARGET', '');
                formData.set('__EVENTARGUMENT', '');
                
                const response = await fetch(window.location.href, {{
                    method: 'POST',
                    body: new URLSearchParams(formData),
                    credentials: 'include',
                    headers: {{
                        'Content-Type': 'application/x-www-form-urlencoded'
                    }}
                }});
                return response.status + ' ' + response.url;
            }}
        """)
        print('Bid result:', result)
        
        browser.close()

place_bid('g1235169910', 52)
