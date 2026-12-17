# Aurora Taxi Kiruna – website

A fast website: HTML, CSS and plain JavaScript, with no framework and no cookies for visitors. On PHP hosting (for example Hostinger) it also has an **admin dashboard** at `/admin/` for prices, coupons, text and booking requests. Without PHP (Netlify, Cloudflare Pages, GitHub Pages) the site still works as a static site and uses `js/config.js`.

## What's on the site
- **3-step booking wizard** (Route → Time → Contact). Step 1 has a live route map that zooms to fit the trip, an approximate distance and time, and quick-pick buttons for KRN, Kiruna C, ICEHOTEL, Kiruna and Abisko. The finished request goes to you through **WhatsApp** or **e-mail**, and the site stores nothing.
- **Interactive region map**, drawn in-house with no Google Maps or tracking. It has 12 areas; tapping one filters the list of 28 hotels, sights and destinations.
- **Five destination landing pages** under `taxi/`, so the site can rank for these searches: Kiruna Airport, ICEHOTEL/Jukkasjärvi, Abisko/Riksgränsen, northern lights tours, and Nikkaluokta/Kebnekaise. Each one opens the booking form already filled in for that trip.
- **Three languages**: English, Swedish and German. The site picks one from the browser language or `?lang=sv` / `?lang=de`, and visitors can switch with the language picker.
- **Light and dark themes**: they follow the visitor's system setting, and the toggle cycles auto → light → dark. The hero always stays "night".
- **Live northern-lights Kp index** from NOAA.
- **Installable and offline-capable** (PWA). The call button keeps working with no signal, which matters in the mountains.
- **Modern browser features**, each with a fallback for older browsers: scroll-driven reveal animations, View Transitions when changing step, language or theme, a popover mobile menu, `light-dark()` colours, and an exclusive FAQ accordion that animates open.

## Editing
The HTML pages are **generated**. Don't edit `index.html` or `taxi/*/index.html` by hand.

| What | Where |
|---|---|
| Page layout, texts, landing-page content (EN/SV/DE) | `scripts/build.mjs`, then run `node scripts/build.mjs` |
| Phone, WhatsApp, e-mail, fixed prices | Dashboard (`/admin/`) on PHP hosting, otherwise `js/config.js` |
| Places, map areas, road distances, popular routes | `js/places.js` |
| Swedish and German interface text | `js/i18n.js` |
| Design | `css/styles.css` |

**Fixed prices:** add them under `fixedFares` in `js/config.js`, for example `"krn>icehotel": 600`. Without one, the site shows "Price on booking".

**Distances:** trips to or from Kiruna use the `roadKm` values in `js/places.js`. Everything else is a rough estimate from coordinates, and the site always labels it "approx.".

**Releasing changes:** after changing any CSS or JS, bump `VERSION` in **both** `scripts/build.mjs` and `sw.js`, then rebuild. Browsers cache CSS and JS for a year, so a new version number is what makes visitors download the update.

## Admin dashboard (`/admin/`)
Needs PHP 8.1 or newer (Hostinger, any Apache/LiteSpeed host with PHP). No database and no Composer: data is stored as JSON files.

| Page | What you can do |
|---|---|
| Overview | New and today's requests, active prices and coupons, 2FA warning |
| Bookings | Every request sent from the booking form: confirm, mark done, cancel, add an internal note, delete, download CSV. Auto-deleted after the retention period (default 90 days) |
| Prices | Add, change, hide or remove **fixed prices** between any two places (both directions). Optional **tariff** (start fee + per km + minimum) shown as "approx." for other routes |
| Coupons | Percent or fixed SEK off, minimum price, start/end date, max uses, on/off, use counter. Customers enter the code in step 3 of the booking form; the discount shows in the price and in the WhatsApp/e-mail message |
| Site text & banner | Edit every heading, button and label in EN/SV/DE (search, "only changed", reset to original). Announcement banner on top of every page |
| Business settings | Phone, WhatsApp, e-mail, address shown on the site; coupon field on/off; save booking requests on/off; retention days |
| Users | Superadmin only. Roles: **Superadmin** (everything), **Admin** (everything except users and the log), **Editor** (text and banner only). Disable, reset password, reset 2FA. The last superadmin can't be removed |
| Activity log | Superadmin only. Logins, failed logins and every change, with IP |
| My account & 2FA | Change password, turn on two-factor login (any authenticator app) |

**First start:** open `/admin/`. It asks for a one-time setup code, which it writes to `aurora-taxi-data/setup-token.txt` next to the website folder (on Hostinger: `domains/<domain>/aurora-taxi-data/`). Open that file in File Manager, copy the code, create the superadmin, then turn on 2FA under *My account*. The code file is deleted after setup.

**Where data lives:** `aurora-taxi-data/` next to the web root, outside public access. If that folder can't be created it falls back to `app/data/`, which `.htaccess` blocks. Set the `AURORA_DATA_DIR` environment variable to choose another folder. Back up this folder; it holds the accounts, prices, coupons, texts and requests.

**How the site uses it:** `js/main.js` loads `api/public.php` (prices, tariff, texts, banner, contact details) and, when it exists, the dashboard values replace `js/config.js`. The coupon field and saving of requests appear only when the API answers, so the static version is unaffected. After the dashboard is in use, set prices there, not in `config.js`.

**Security:** Argon2id password hashes, 12+ character passwords, optional TOTP 2FA, lockout after 5 failed logins for 15 minutes, session cookies `HttpOnly` + `SameSite=Strict` (+ `__Host-`/`Secure` on HTTPS), 30-minute idle and 12-hour absolute session timeout, CSRF tokens on every form, password change logs out other devices, all output escaped, strict CSP without inline script, rate limits on the coupon and booking endpoints, same-origin check on API posts, CSV export protected against formula injection.

**Privacy:** while "Save booking requests" is on, names and phone numbers are stored for the retention period, and the booking form says so in all three languages. Mention it in your privacy policy too.

**Code layout:** `admin/index.php` is the front controller (security headers, session, login gate, CSRF check, permission check). `app/admin/gate.php` handles first-run setup, login, 2FA and logout; `app/admin/pages/*.php` holds one file per screen; `app/admin/helpers.php` the layout and shared view pieces; `app/lib/core.php` storage, validation and coupons; `app/lib/auth.php` accounts, sessions, TOTP and the activity log. Public endpoints are in `api/`. JSON files are written atomically (temp file + rename under an exclusive lock).

**Tests:** `php tests/unit.php` (storage, coupons, TOTP against the RFC 6238 vectors, passwords, retention) and `bash tests/e2e.sh` (setup, CSRF, prices, coupons, bookings, escaping, texts, roles, 2FA, lockout against PHP's built-in server). GitHub Actions runs both, plus syntax checks and a check that the generated pages are up to date.

**Text list:** `node scripts/build.mjs` also writes `app/defaults/texts.json` and `app/defaults/places.json`, which the dashboard reads. Rebuild after adding texts or places.

## Security
- A strict **Content-Security-Policy** with no inline JavaScript, no `eval` and no third-party scripts. The only external request goes to NOAA, which you can switch off with `auroraWidget: false`.
- HSTS, `X-Frame-Options: DENY`, `nosniff`, Referrer-Policy, Permissions-Policy and COOP. These are set in `_headers` (Netlify/Cloudflare) and `.htaccess` (Apache); for Nginx, copy them into `add_header … always;` lines.
- Visitors get no cookies or trackers, so the site needs no cookie banner. The only cookie is the admin login session. Booking requests are stored only if "Save booking requests" is on in the dashboard.
- Booking input is cleaned and length-limited, with a hidden honeypot field and timing checks against bots.
- All dynamic text, the map included, is written with `textContent` and never `innerHTML`.
- The service worker caches only same-origin GET requests.

## Hero video
Put the clip at `assets/video/hero.mp4` (with an optional `hero.webm`): 1280×720, 8–15 seconds, no sound, under about 6 MB. Film your own driver in your own car, with their written consent. Visitors who have reduced motion or data-saver turned on see the animated sky instead.

```
ffmpeg -i raw.mov -vf "scale=1280:-2,fps=25" -an -c:v libx264 -crf 26 -preset slow -movflags +faststart assets/video/hero.mp4
ffmpeg -i raw.mov -vf "scale=1280:-2,fps=25" -an -c:v libvpx-vp9 -crf 36 -b:v 0 assets/video/hero.webm
```

## Run locally
```
node scripts/build.mjs        # regenerate pages
python3 -m http.server 8000   # open http://localhost:8000
```
The service worker only registers over HTTPS, so it's inactive on localhost.
