import requests
from bs4 import BeautifulSoup
h = {"User-Agent": "Mozilla/5.0", "Accept": "text/html", "Referer": "https://marketplace.example/"}
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", headers=h, timeout=30)
soup = BeautifulSoup(r.text, "html.parser")
for a in soup.find_all("a", href=True):
    href = a["href"]
    if "item" in href.lower() or "auction" in href.lower():
        title = a.get_text(strip=True)[:60]
        print(f"{href[:100]} | {title}")
