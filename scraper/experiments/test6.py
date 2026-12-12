
from curl_cffi import requests
r = requests.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28", impersonate="chrome")
print(r.status_code)
print(r.text[:500])
