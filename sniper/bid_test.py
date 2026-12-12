import json
from curl_cffi import requests
from bs4 import BeautifulSoup

with open('/home/bagtracker/mpsniper/session.json') as f:
    cookies_list = json.load(f)

session = requests.Session(impersonate='chrome')
for c in cookies_list:
    session.cookies.set(c['name'], c['value'], domain=c['domain'])

item_code = 'x1235165672'
url = f'https://marketplace.example/en/item?itemCode={item_code}'
r = session.get(url, timeout=30)
soup = BeautifulSoup(r.text, 'html.parser')

hidden = {}
for inp in soup.find_all('input', type='hidden'):
    if inp.get('name'):
        hidden[inp['name']] = inp.get('value', '')

price_tag = soup.find('span', class_='amount')
current_price = int(price_tag.get('data-jpy','0').replace('¥','').replace(',','').strip())
print('Pris:', current_price)

# Præcis samme felter som HAR filen
payload = {
    '__VIEWSTATE': hidden.get('__VIEWSTATE', ''),
    '__VIEWSTATEGENERATOR': hidden.get('__VIEWSTATEGENERATOR', ''),
    '__EVENTVALIDATION': hidden.get('__EVENTVALIDATION', ''),
    'header1$hfActiveTab': 'storea',
    'header1$hfAutocompleteServiceUrl': 'https://marketplace.example/autocomplete',
    'header1$hfShop': hidden.get('header1$hfShop', 'custom:28'),
    'header1$hfSiteCurrency': 'dkk',
    'header1$tbxAddProductQty': '1',
    'hfCurrentTime': hidden.get('hfCurrentTime', ''),
    'hfEndTime': hidden.get('hfEndTime', ''),
    'shopCode': hidden.get('shopCode', ''),
    'productTitle': hidden.get('productTitle', ''),
    'RestrictionsValidateControl$hfRVCItemCode': item_code,
    'RestrictionsValidateControl$ddlCountry': 'DK',
    'AddSellerToWatchList$hdnSellerId': hidden.get('AddSellerToWatchList$hdnSellerId', ''),
    'AddSellerToWatchList$hdnShop': 'yauction',
    'WatchlistControl$hfWLProductCode': item_code,
    'WatchlistControl$hfWLStore': 'StoreAAuction',
    'WatchlistControl$hfWLIsInWatchList': 'False',
    'PriceSummary$hfPSProductPrice': str(current_price),
    'PriceSummary$hfPSLocalShipping': 'True',
    'PriceSummary$hfPSZenFee': '800',
    'PriceSummary$ddlCountry': 'DK',
    'StoreABidModal$hfAuctionID': item_code,
    'StoreABidModal$hfMinimalBid': str(current_price + 1),
    'StoreABidModal$hfBuyOutPrice': '0',
    'StoreABidModal$hfBuyOut': '0',
    'StoreABidModal$tax': '0',
    'StoreABidModal$tbxUserBid': str(current_price + 1),
    'StoreABidModal$rblBidType': 'default',
    'StoreABidModal$cbxCondition': 'on',
    'StoreABidModal$btnMakeBidWithoutAgree': 'Place a bid',
    'RestrictionsMatureDialog$showAdultWarning': 'False',
}

r2 = session.post(url, data=payload, timeout=30)

r3 = session.post(
    'https://marketplace.example/en/item/GetItem',
    json={'itemCode': item_code},
    headers={'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
    timeout=30
)
data = json.loads(json.loads(r3.text)['d'])
print('Ny pris:', data['Price'])
print('Bud antal:', data['Bids'])
