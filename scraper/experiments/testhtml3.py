
from curl_cffi import requests
from bs4 import BeautifulSoup
r = requests.get("https://marketplace.example/en/store-a?q=gucci+boston&sort=new&order=desc", impersonate="chrome", timeout=30)
soup = BeautifulSoup(r.text, "html.parser")
item = soup.find("div", class_="storea-search-result")
if item:
    print(item.prettify()[:3000])
