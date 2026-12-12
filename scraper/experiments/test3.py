
import requests
from bs4 import BeautifulSoup
h = {"User-Agent": "Mozilla/5.0", "Accept": "text/html", "Referer": "https://marketplace.example/"}
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", headers=h, timeout=30)
soup = BeautifulSoup(r.text, "html.parser")
links = set()
for a in soup.find_all("a", href=True):
    links.add(a["href"][:120])
for link in sorted(links):
    print(link)
