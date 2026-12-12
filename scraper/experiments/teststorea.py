
from curl_cffi import requests
from bs4 import BeautifulSoup
r = requests.get("https://marketplace.example/en/store-a?q=gucci+boston&sort=new&order=desc", impersonate="chrome", timeout=30)
print(f"Status: {r.status_code}")
soup = BeautifulSoup(r.text, "html.parser")
links = []
for a in soup.find_all("a", href=True):
    href = a["href"]
    if "item" in href:
        title = a.get_text(strip=True)[:60]
        if title:
            links.append(f"{href[:80]} | {title}")
print(f"Found: {len(links)} items")
for l in links[:10]:
    print(f"  {l}")
