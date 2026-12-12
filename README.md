# BagTracker

Et system, jeg har bygget til min egen forretning med køb og videresalg af brugte designertasker.
Det kører på to Raspberry Pi'er.

**Bemærk:** Dette er en renset kopi til fremvisning. Navne på sider, domæner, IP-adresser og andre
interne detaljer er skiftet ud med pladsholdere (fx `marketplace.example`, `StoreA`), og der er ingen
nøgler eller passwords. Koden kan derfor ikke køres, som den står. Se `LICENSE`: kun til at kigge på.

## Hvad det gør

- **Scraper** (`scraper/`, Python): søger løbende efter nye annoncer på en markedsplads, gemmer dem i
  MariaDB og sender besked på Discord. Ekstra søgninger på udvalgte modeller holder priser og bud opdaterede.
- **Dashboard** (`web/`, PHP på lighttpd): lager med SKU og status fra køb til salg, fragt og moms fordelt
  pr. taske, avance og månedsoverblik, et modelkatalog med maksbud ud fra egne salg, en side med nye fund,
  og annoncetekster til hver salgsplatform.
- **Ordresync** (`extension/`, Chrome-udvidelse): læser mine egne ordrer og opretter dem som varer.
- **Sniper** (`sniper/`, Python + Playwright): byder automatisk på auktioner fra en liste i dashboardet.
  Kører på sin egen Pi og henter listen over et API på det lokale netværk.
- **Drift** (`deploy/`, `db/`): deploy med ét script, systemd-services, Cloudflare-tunnel og
  databaseændringer som nummererede migrationer.
