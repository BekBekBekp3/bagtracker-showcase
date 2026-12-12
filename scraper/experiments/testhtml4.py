
from curl_cffi import requests
from bs4 import BeautifulSoup
r = requests.get("https://marketplace.example/en/store-a?q=gucci+boston&sort=new&order=desc", impersonate="chrome", timeout=30)
soup = BeautifulSoup(r.text, "html.parser")
for item in soup.find_all("div", class_="storea-search-result")[:5]:
    title_tag = item.find("a", class_="auction-url")
    title = title_tag.get_text(strip=True) if title_tag else "?"
    href = title_tag["href"] if title_tag else ""
    img_tag = item.find("img", class_="shadow-s3")
    image = img_tag["src"] if img_tag else ""
    price_tag = item.find("span", class_="amount")
    price = price_tag.get_text(strip=True) if price_tag else "?"
    price_jpy = price_tag.get("data-jpy", "") if price_tag else ""
    print(f"Title: {title[:60]}")
    print(f"Code:  {href}")
    print(f"Price: {price} | JPY: {price_jpy}")
    print(f"Image: {image[:80]}")
    print()
