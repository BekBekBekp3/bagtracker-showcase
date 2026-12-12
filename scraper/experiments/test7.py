
from curl_cffi import requests
from bs4 import BeautifulSoup
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", impersonate="chrome")
soup = BeautifulSoup(r.text, "html.parser")
for a in soup.find_all("a", href=True):
    href = a["href"]
    if "/p/" in href or "product" in href or "auction" in href or "item" in href:
        title = a.get_text(strip=True)[:60]
        if title:
            print(f"{href[:100]} | {title}")
