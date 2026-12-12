
import cloudscraper
scraper = cloudscraper.create_scraper()
r = scraper.get("https://marketplace.example/en/search?q=louis+vuitton&p=1&searchMode=custom&stores=28")
print(r.status_code)
print(r.text[:500])
