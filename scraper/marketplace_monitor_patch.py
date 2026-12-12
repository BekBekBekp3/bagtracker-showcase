import json, re
from curl_cffi import requests

session = requests.Session(impersonate='chrome')

payload = {
    "stores": [28],
    "query": "ルイヴィトン スピーディ",
    "page": 1,
    "pageSize": 20,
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

r = session.post(
    'https://marketplace.example/en/search?stream=1',
    json=payload,
    headers={'Content-Type': 'application/json', 'Accept': 'text/event-stream'},
    timeout=30
)

print('Status:', r.status_code)

products = []
for match in re.finditer(r'data: ({.*})', r.text):
    try:
        data = json.loads(match.group(1))
        if data.get('status') == 'HAS_DATA':
            products.extend(data.get('products', []))
    except:
        pass

print('Items fundet:', len(products))
if products:
    p = products[0]
    print('Første item:', p.get('title', '')[:50])
    print('ID:', p.get('sku'))
    print('Pris:', p.get('price'))
