import requests
headers = {
    "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36",
    "Accept": "text/html",
    "Accept-Language": "en-US,en;q=0.9",
    "Referer": "https://marketplace.example/",
}
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", headers=headers, timeout=30)
print(r.status_code)
print(len(r.text))
