
from curl_cffi import requests
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", impersonate="chrome")
text = r.text
for keyword in ["api", "ajax", "fetch", "/json", "getProducts", "searchResult", "loadItems", "XMLHttp", "endpoint"]:
    pos = text.lower().find(keyword.lower())
    if pos != -1:
        start = max(0, pos - 50)
        end = min(len(text), pos + 100)
        print(f"--- {keyword} ---")
        print(text[start:end])
        print()
