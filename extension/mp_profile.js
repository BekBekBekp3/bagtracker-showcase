// Runs on https://marketplace.example/en/profile/ (the page you see when logged in).
// Reads paid items (#bought-items-container) and unpaid items (table.shop-stripped) from the page
// itself - no extra requests to Marketplace - and sends them to the dashboard via background.js.
(() => {
  const ID_RE = /^[a-z]{2,8}\d+$/;
  const clean = (t) => (t || '').replace(/　/g, ' ').replace(/\s+/g, ' ').trim().replace(/^[\s-]+|[\s-]+$/g, '');
  const yen = (t) => { const d = (t || '').replace(/[^\d]/g, ''); return d ? parseInt(d, 10) : null; };
  // Only real https links (StoreA images that fail to load are swapped for a data: placeholder)
  const abs = (u) => {
    try { const h = u ? new URL(u, location.href).href : null; return h && h.startsWith('https://') ? h : null; } catch (e) { return null; }
  };

  function storeOf(href) {
    const u = new URL(href);
    if (u.pathname.toLowerCase().endsWith('item')) return 'storea';
    const shop = (u.searchParams.get('shop') || '').toLowerCase();
    return { storeb: 'storeb', storec: 'storec' }[shop] || 'andet';
  }

  // Titles (Japanese, English), store, link and image of one table row
  function fromLinks(tr) {
    const links = [...tr.querySelectorAll('a[href]')].filter((a) => /(item|product)/i.test(a.getAttribute('href')));
    const titles = links.map((a) => clean(a.textContent)).filter(Boolean);
    const img = tr.querySelector('img');
    const url = links.length ? abs(links[0].getAttribute('href')) : null;
    return {
      title_jp: titles[0] || null,
      title: titles[titles.length - 1] || '',
      store: url ? storeOf(url) : null,
      item_url: url,
      image_url: img ? abs(img.getAttribute('src') || img.getAttribute('data-src')) : null,
    };
  }

  function parse() {
    const items = new Map();

    // Paid items: every cell carries a label (Item ID, Status, Stored (days), Qty, Price)
    const paid = document.querySelector('#bought-items-container');
    for (const tr of paid ? paid.querySelectorAll(':scope > tr') : []) {
      const cells = {};
      for (const td of tr.querySelectorAll('td')) {
        const label = td.querySelector('.tablesaw-cell-label');
        if (!label) continue;
        const copy = td.cloneNode(true);
        copy.querySelector('.tablesaw-cell-label').remove();
        cells[clean(label.textContent)] = clean(copy.textContent);
      }
      const oid = cells['Item ID'] || '';
      if (!ID_RE.test(oid)) continue;
      items.set(oid, {
        ...fromLinks(tr),
        mp_order_id: oid,
        mp_status: cells['Status'] || 'Paid',
        qty: yen(cells['Qty']) || 1,
        price_jpy: yen(cells['Price']),
        mp_fee_jpy: null,
        domestic_shipping_jpy: null,
        stored_days: yen(cells['Stored (days)']),
      });
    }

    // Unpaid items: Price, Shipping within Japan and Marketplace fee come before the Item ID cell
    for (const tr of document.querySelectorAll('table.shop-stripped tbody tr')) {
      const texts = [...tr.querySelectorAll('td')].map((td) => clean(td.textContent));
      const idx = texts.findIndex((t) => ID_RE.test(t));
      if (idx < 0) continue;
      const oid = texts[idx];
      const amounts = texts.slice(0, idx).filter((t) => t.includes('¥')).map(yen);
      if (amounts.length < 3 || items.has(oid)) continue;
      items.set(oid, {
        ...fromLinks(tr),
        mp_order_id: oid,
        mp_status: 'Unpaid',
        qty: 1,
        price_jpy: amounts[amounts.length - 3],
        domestic_shipping_jpy: amounts[amounts.length - 2],
        mp_fee_jpy: amounts[amounts.length - 1],
        stored_days: null,
      });
    }
    return { paid_found: !!paid, items: [...items.values()] };
  }

  // Small status box in the corner
  const box = document.createElement('div');
  box.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:2147483647;max-width:320px;padding:12px 26px 12px 14px;' +
    'background:#1e1e1e;color:#eee;border:1px solid #444;border-radius:8px;font:13px/1.4 system-ui,sans-serif;' +
    'box-shadow:0 4px 16px rgba(0,0,0,.4)';
  const text = document.createElement('div');
  const btn = document.createElement('button');
  btn.textContent = 'Sync igen';
  btn.style.cssText = 'margin-top:8px;padding:4px 10px;border:0;border-radius:5px;background:#f0ad4e;color:#111;font-weight:600;cursor:pointer';
  const close = document.createElement('button');
  close.textContent = '×';
  close.title = 'Skjul';
  close.style.cssText = 'position:absolute;top:4px;right:6px;border:0;background:none;color:#aaa;font-size:16px;cursor:pointer';
  close.onclick = () => box.remove();
  box.append(close, text, btn);
  document.body.appendChild(box);

  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const show = (html) => { text.innerHTML = '<b>Lager-sync</b><br>' + html; };
  const link = (href, label) => `<a href="${href}" target="_blank" style="color:#f0ad4e">${label}</a>`;

  function sync() {
    const payload = parse();
    if (!payload.items.length && !payload.paid_found) {
      show('Fandt ingen varetabeller på siden.');
      return;
    }
    btn.disabled = true;
    show(`Sender ${payload.items.length} varer …`);
    chrome.runtime.sendMessage({ type: 'mp-sync', payload }, (res) => {
      btn.disabled = false;
      if (chrome.runtime.lastError || !res) { show('Fejl: ' + esc(chrome.runtime.lastError?.message || 'intet svar')); return; }
      const b = res.body || {};
      if (res.status === 401) {
        show('Du er ikke logget ind på dashboardet. ' + link('https://dashboard.example/login.php', 'Log ind') + ' og klik Sync igen.');
        return;
      }
      if (res.status !== 200) { show('Fejl: ' + esc(b.error || 'HTTP ' + res.status)); return; }
      const lines = [`${b.items} varer læst · ${b.created.length} nye · ${b.updated} opdateret`];
      for (const c of b.created) lines.push(`Ny: <b>${esc(c.sku)}</b> ${esc(String(c.title).slice(0, 60))}`);
      if (b.shipped.length) lines.push('Sendt fra lageret: ' + b.shipped.map(esc).join(', '));
      lines.push(link('https://dashboard.example/items.php', 'Åbn lageret'));
      show(lines.join('<br>'));
    });
  }

  btn.onclick = sync;
  sync();
})();
