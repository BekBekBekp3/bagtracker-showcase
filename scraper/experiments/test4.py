
import requests
h = {"User-Agent": "Mozilla/5.0", "Accept": "text/html", "Referer": "https://marketplace.example/"}
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", headers=h, timeout=30)
with open("dump.html", "w") as f:
    f.write(r.text[:5000])
print("Gemt!")
