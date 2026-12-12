
from curl_cffi import requests
import json
url = "https://marketplace.example/en/search?stream=1"
payload = {
    "stores": [28],
    "query": "louis vuitton boston",
    "page": 1,
    "pageSize": 20,
    "minPrice": None,
    "maxPrice": None,
    "conditions": None,
    "sellerType": None,
    "sortOption": None,
    "skipQueryProcessing": False,
    "showAdultGoods": False,
    "storeFilters": {},
    "recommendedCategory": None,
    "conditionSearchType": 0,
    "conditionSearchNewType": 0,
    "conditionSearchUsedTypes": []
}
r = requests.post(url, json=payload, impersonate="chrome", timeout=30)
print(f"Status: {r.status_code}")
for line in r.text.split("\n"):
    if line.startswith("data: ") and "products" in line:
        data = json.loads(line[6:])
        for p in data.get("products", []):
            print(f"  {p['price']} JPY - {p['title'][:60]}")
        print(f"Total: {len(data.get('products', []))} items")
