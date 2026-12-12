
from curl_cffi import requests
from bs4 import BeautifulSoup
r = requests.get("https://marketplace.example/en/store-a?q=gucci+boston&sort=new&order=desc", impersonate="chrome", timeout=30)
soup = BeautifulSoup(r.text, "html.parser")
for a in soup.find_all("a", href=True):
    if "item?itemCode=" in a["href"]:
        parent = a.parent
        for i in range(5):
            parent = parent.parent if parent.parent else parent
        print("=== ITEM ===")
        print(parent.prettify()[:1500])
        print()
        break
