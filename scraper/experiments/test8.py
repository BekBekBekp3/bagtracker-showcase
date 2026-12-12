
from curl_cffi import requests
from bs4 import BeautifulSoup
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", impersonate="chrome")
soup = BeautifulSoup(r.text, "html.parser")
links = set()
for a in soup.find_all("a", href=True):
    href = a["href"]
    if "marketplace" in href or href.startswith("/"):
        links.add(href[:120])
for link in sorted(links):
    print(link)
