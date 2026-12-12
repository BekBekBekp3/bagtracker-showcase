# bagtracker

Marketplace scraper + dashboard on one Raspberry Pi (ServerPi), and an auction sniper on a second Pi (SniperPi).

## Rules

- **Answer in Danish.**
- **Never put secrets in code or commits.** Secrets live only in `.env` (gitignored). Use `.env.example` for new keys, with placeholder values.
- **Never change request rates or volume against Marketplace** (intervals, concurrency, number of searches, retries) unless explicitly asked.
- **Do not touch `sniper/`** without explicit approval.
- **Database schema changes** go in `db/migrations/NNN_name.sql` (e.g. `003_add_sold_flag.sql`). Never run them before they are approved. `db/schema.sql` is the current schema (read from the server).

## The Pis

Both: Raspberry Pi 4 Model B, 8 GB, Raspberry Pi OS 64-bit (Debian Trixie), user `bagtracker`, key auth from the PC.

| | ServerPi (server) | SniperPi |
|---|---|---|
| IP | 10.0.0.2 (eth0; also .65 on wlan0) | 10.0.0.4 |
| SSH | `ssh serverpi` (passwordless sudo) | `ssh sniperpi` |
| Runs | scraper, dashboard, MariaDB, tunnel | `sniper/sniper.py` (needs the screen: bids via a visible Chromium) |
| Repo | `/home/bagtracker/bagtracker`, venv `.venv`, secrets `.env` | `~/bagtracker/sniper/sniper.py` copied with `scp` (repo is private, no clone) + `~/bagtracker/.env` |
| Service | system units, see below | user unit `~/.config/systemd/user/mpsniper.service` (from `sniper/mpsniper.service`) |

The SSH aliases are in `~/.ssh/config` on the PC (`serverpi.local` no longer resolves).

### ServerPi

| Part | Details |
|---|---|
| `marketplace.service` | `scraper/marketplace_monitor.py` via `.venv`, `EnvironmentFile=/home/bagtracker/bagtracker/.env` |
| lighttpd + php-cgi | serves `/var/www/html` (rsync'd from `web/`); PHP reads `.env` with `parse_ini_file`. Runs with systemd hardening (`ProtectHome=read-only`); the drop-in `deploy/systemd/lighttpd.service.d/mpsniper.conf` makes `/var/lib/mpsniper` and `/var/lib/bagtracker/photos` writable |
| Snipe list | `/var/lib/mpsniper/snipe_list.json` (owner `www-data`, **not in git**). Edited in `web/sniper.php`; served to the sniper by `web/snipe_api.php`. Both use `web/snipe_store.php` (file lock) |
| MariaDB 11.8 | database `mp_dashboard`: `items` (purchased bags), `item_listing` (listing text), `item_photos`, `item_listings` (where a bag is listed), `withdrawals` (money taken out by the owner, not a cost), `scraper_items` (listings from the last 7 days), `target_listings` (listings from the targeted searches for staple bags, `scraper/targeted.py`: max 17 calls per round, price/bids updated every round), `nye_seen`/`nye_limits`/`nye_hidden` (state of `web/nye.php`: new listings at prices the owner pays), `models` (model catalog for `web/modeller.php`: keywords, your expected sale price, staple flag), `shipping` (packages), `users` |
| Listing photos | `/var/lib/bagtracker/photos` (owner `www-data`, **not in git**, not in the backups of the database). Uploaded in `web/annonce.php`, served by `web/photo.php` (login required) |
| `cloudflared.service` | tunnel `dashboard.example` -> `localhost:80` |
| Marketplace order sync | `web/mp_sync_api.php` (dashboard login + header `X-Mp-Sync: 1`). Fed by the Chrome extension in `extension/`, which reads `marketplace.example/en/profile/` in the owner's own Chrome. New orders become bags (status `købt`, dedupe on `items.mp_order_id`) + Discord message; existing bags only get Marketplace fields filled. Marketplace login is behind Cloudflare Turnstile, so the server cannot log in itself (never try to bypass it) |

### SniperPi and the snipe API

- `sniper/sniper.py` fetches the list with `GET http://10.0.0.2/snipe_api.php` and saves bids with `POST` (JSON with `item_code` + fields to merge into that item). It logs in to Marketplace once per round.
- The API only answers `10.0.0.*` (tunnel traffic comes from localhost and gets 403) and needs header `X-Sniper-Token: <SNIPER_API_TOKEN>`. The token is in `.env` on both Pis.
- SniperPi's `.env`: `MARKETPLACE_EMAIL`, `MARKETPLACE_PASSWORD`, `SNIPER_API_TOKEN`, optional `SNIPER_API_URL`.
- Bids placed but not yet saved on the server are kept in `~/.mpsniper_pending.json` on SniperPi, so the sniper never bids twice on the same item.
- Ended auctions (negative time left) are skipped. Before 2026-11-11 the sniper tried to bid on them.
- Update the sniper: `scp sniper/sniper.py sniperpi:bagtracker/sniper/` then `ssh sniperpi "systemctl --user restart mpsniper"`.
- Log: `ssh sniperpi "journalctl _SYSTEMD_USER_UNIT=mpsniper.service -n 50 --no-pager"`. The sniper places real bids: never start or enable it without approval.

## Layout

- `scraper/` – scraper (`marketplace_monitor.py`); `experiments/` holds old test scripts
- `web/` – dashboard (PHP/HTML), deployed to `/var/www/html`
- `db/` – `schema.sql`, `migrations/`
- `deploy/` – `deploy.sh`, systemd units and drop-ins, lighttpd and cloudflared config
- `sniper/` – sniper, runs on SniperPi (not deployed by `deploy.sh`)
- `extension/` – Chrome extension (load unpacked in `chrome://extensions`; not deployed). Reload it there after changes

## Deploy (server)

Push to `main`, then:

```bash
ssh serverpi "~/bagtracker/deploy/deploy.sh"
```

`deploy.sh` refuses to run if the server's clone has local changes, then: `git pull --ff-only`, reinstalls `requirements.txt` into `.venv` if it changed, `rsync -a --delete web/ /var/www/html/`, makes sure `/var/lib/mpsniper` and `/var/lib/bagtracker/photos` exist, installs changed units (only `marketplace`, `cloudflared`, `cloudflared-update`; other files in `deploy/systemd/` are OS-unit backups and are never installed) and drop-ins (`lighttpd.service.d/mpsniper.conf`) + `daemon-reload`, installs `deploy/lighttpd/` if changed, restarts marketplace only if `scraper/`, its unit or requirements changed, restarts lighttpd only if its config or drop-in changed, prints status, and appends `date old->new` to `deploy.log`.

Never edit files directly on the server – the next deploy will refuse to run. `rsync --delete` also removes any file put in `/var/www/html` by hand.

## Logs

```bash
ssh serverpi "journalctl -u marketplace -n 50 --no-pager"
```

Deploy history: `ssh serverpi "tail ~/bagtracker/deploy.log"`

## Database

```bash
ssh serverpi "sudo mariadb mp_dashboard -e 'SELECT COUNT(*) FROM items'"
```

Read-only queries are fine. Writes and schema changes need approval.

Backups: `~/backups/` on the server.
