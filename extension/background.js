// Posts the items read on Marketplace to the dashboard. Runs here (not in the page) so the request
// carries the dashboard login cookie and is not blocked by the page's CORS rules.
const API = 'https://dashboard.example/mp_sync_api.php';

chrome.runtime.onMessage.addListener((msg, sender, sendResponse) => {
  if (msg?.type !== 'mp-sync') return;
  fetch(API, {
    method: 'POST',
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'X-Mp-Sync': '1' },
    body: JSON.stringify(msg.payload),
  })
    .then(async (r) => {
      let body;
      try { body = await r.json(); } catch (e) { body = { error: 'Svar var ikke JSON (HTTP ' + r.status + ')' }; }
      sendResponse({ status: r.status, body });
    })
    .catch((e) => sendResponse({ status: 0, body: { error: 'Kunne ikke nå dashboard.example: ' + e.message } }));
  return true; // answer asynchronously
});
