
from curl_cffi import requests
from bs4 import BeautifulSoup
r = requests.get("https://marketplace.example/en/store-a?q=gucci+boston&sort=new&order=desc", impersonate="chrome", timeout=30)
soup = BeautifulSoup(r.text, "html.parser")
item_link = soup.find("a", href=lambda h: h and "item?itemCode=" in h)
if item_link:
    parent = item_link
    for i in range(3):
        parent = parent.parent
    print(parent.prettify()[:2000])
